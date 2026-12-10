<?php
declare(strict_types=1);

namespace GraphMind\Repositories;

use GraphMind\Config\Neo4jClient;
use GraphMind\Domain\RelationType;
use GraphMind\Domain\TopicStatus;
use GraphMind\Exceptions\HttpException;

/**
 * Graph model:
 *   (:Topic {id, name, nameKey, category, difficulty, status, description, notes, createdAt, updatedAt})
 *   (:Topic)-[:PREREQUISITE_OF | PART_OF | USES | ALTERNATIVE_TO | RELATED_TO]->(:Topic)
 *
 * nameKey = lower-case name, with a uniqueness constraint, so "React" and "react" cannot both exist.
 */
final class Neo4jGraphRepository implements GraphRepository
{
    /** Cypher map projection that turns a node `t` into our topic array. */
    private const TOPIC = 't{.id, .name, .category, .difficulty, .status, .description, .notes}';

    public function __construct(private readonly Neo4jClient $db)
    {
    }

    /** Create constraints/indexes. Safe to run many times. */
    public function ensureSchema(): void
    {
        $this->db->transaction([
            ['CREATE CONSTRAINT topic_id IF NOT EXISTS FOR (t:Topic) REQUIRE t.id IS UNIQUE'],
            ['CREATE CONSTRAINT topic_name_key IF NOT EXISTS FOR (t:Topic) REQUIRE t.nameKey IS UNIQUE'],
        ]);
    }

    public function graph(): array
    {
        [$topics, $relations] = $this->db->transaction([
            ['MATCH (t:Topic) RETURN ' . self::TOPIC . ' AS topic ORDER BY t.nameKey'],
            ['MATCH (a:Topic)-[r]->(b:Topic) RETURN a.id AS from, b.id AS to, type(r) AS type ORDER BY a.nameKey, b.nameKey'],
        ]);

        return [
            'topics'    => array_map(fn ($row) => $this->normalize($row['topic']), $topics),
            'relations' => $relations,
        ];
    }

    public function findById(string $id): ?array
    {
        $rows = $this->db->run('MATCH (t:Topic {id: $id}) RETURN ' . self::TOPIC . ' AS topic', ['id' => $id]);
        return $rows ? $this->normalize($rows[0]['topic']) : null;
    }

    public function findByName(string $name): ?array
    {
        $rows = $this->db->run(
            'MATCH (t:Topic {nameKey: $key}) RETURN ' . self::TOPIC . ' AS topic',
            ['key' => mb_strtolower($name)],
        );
        return $rows ? $this->normalize($rows[0]['topic']) : null;
    }

    public function addTopic(string $name, array $props = []): array
    {
        if ($this->findByName($name) !== null) {
            throw HttpException::conflict("Topic \"$name\" already exists");
        }

        $rows = $this->db->run(
            'CREATE (t:Topic {
                id: randomUUID(), name: $name, nameKey: $key, status: $status,
                category: $category, difficulty: $difficulty, description: $description,
                createdAt: datetime(), updatedAt: datetime()
             })
             RETURN ' . self::TOPIC . ' AS topic',
            [
                'name'        => $name,
                'key'         => mb_strtolower($name),
                'status'      => TopicStatus::NOT_STARTED->value,
                'category'    => $props['category'] ?? null,
                'difficulty'  => $props['difficulty'] ?? null,
                'description' => $props['description'] ?? null,
            ],
        );
        return $this->normalize($rows[0]['topic']);
    }

    public function updateTopic(string $id, array $props): array
    {
        if (isset($props['name'])) {
            $existing = $this->findByName($props['name']);
            if ($existing !== null && $existing['id'] !== $id) {
                throw HttpException::conflict("Topic \"{$props['name']}\" already exists");
            }
            $props['nameKey'] = mb_strtolower($props['name']);
        }

        $rows = $this->db->run(
            'MATCH (t:Topic {id: $id})
             SET t += $props, t.updatedAt = datetime()
             RETURN ' . self::TOPIC . ' AS topic',
            ['id' => $id, 'props' => (object) $props],
        );
        if (!$rows) {
            throw HttpException::notFound('Topic not found');
        }
        return $this->normalize($rows[0]['topic']);
    }

    public function deleteTopic(string $id): void
    {
        $this->db->run('MATCH (t:Topic {id: $id}) DETACH DELETE t', ['id' => $id]);
    }

    public function relate(string $fromId, string $toId, RelationType $type): void
    {
        // Relationship types cannot be query parameters; $type comes from a fixed enum, so this is safe.
        $this->db->run(
            "MATCH (a:Topic {id: \$from}), (b:Topic {id: \$to}) MERGE (a)-[:{$type->value}]->(b)",
            ['from' => $fromId, 'to' => $toId],
        );
    }

    public function unrelate(string $fromId, string $toId, RelationType $type): bool
    {
        $rows = $this->db->run(
            "MATCH (:Topic {id: \$from})-[r:{$type->value}]->(:Topic {id: \$to}) DELETE r RETURN count(r) AS n",
            ['from' => $fromId, 'to' => $toId],
        );
        return ($rows[0]['n'] ?? 0) > 0;
    }

    public function relationExists(string $aId, string $bId, RelationType $type): bool
    {
        $rows = $this->db->run(
            "RETURN EXISTS { MATCH (:Topic {id: \$a})-[:{$type->value}]-(:Topic {id: \$b}) } AS found",
            ['a' => $aId, 'b' => $bId],
        );
        return (bool) ($rows[0]['found'] ?? false);
    }

    public function isPrerequisiteChain(string $fromId, string $toId): bool
    {
        $rows = $this->db->run(
            'RETURN EXISTS { MATCH (:Topic {id: $from})-[:PREREQUISITE_OF*1..]->(:Topic {id: $to}) } AS found',
            ['from' => $fromId, 'to' => $toId],
        );
        return (bool) ($rows[0]['found'] ?? false);
    }

    public function connections(string $id): array
    {
        $rows = $this->db->run(
            'MATCH (me:Topic {id: $id})-[r]-(t:Topic)
             RETURN ' . self::TOPIC . ' AS topic, type(r) AS type,
                    CASE WHEN startNode(r) = me THEN "out" ELSE "in" END AS direction
             ORDER BY type(r), t.nameKey',
            ['id' => $id],
        );
        return array_map(fn ($r) => ['topic' => $this->normalize($r['topic'])] + $r, $rows);
    }

    public function prerequisiteTree(string $id): array
    {
        // 1. the target + all its prerequisites (any depth)
        // 2. for each of them, which of the others it directly requires
        $rows = $this->db->run(
            'MATCH (target:Topic {id: $id})
             OPTIONAL MATCH (p:Topic)-[:PREREQUISITE_OF*1..25]->(target)
             WITH target, collect(DISTINCT p) AS prereqs
             WITH prereqs + target AS nodes
             UNWIND nodes AS t
             OPTIONAL MATCH (req:Topic)-[:PREREQUISITE_OF]->(t)
             WHERE req IN nodes
             RETURN ' . self::TOPIC . ' AS topic, collect(DISTINCT req.id) AS requires',
            ['id' => $id],
        );
        return array_map(fn ($r) => ['topic' => $this->normalize($r['topic']), 'requires' => $r['requires']], $rows);
    }

    /** Fill defaults for older nodes that may miss some properties. */
    private function normalize(array $t): array
    {
        return [
            'id'          => (string) $t['id'],
            'name'        => (string) $t['name'],
            'category'    => $t['category'] ?? null,
            'difficulty'  => isset($t['difficulty']) ? (int) $t['difficulty'] : null,
            'status'      => $t['status'] ?? TopicStatus::NOT_STARTED->value,
            'description' => $t['description'] ?? null,
            'notes'       => $t['notes'] ?? null,
        ];
    }
}
