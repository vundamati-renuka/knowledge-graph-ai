<?php
declare(strict_types=1);

namespace GraphMind\Tests\Support;

use GraphMind\Domain\RelationType;
use GraphMind\Exceptions\HttpException;
use GraphMind\Repositories\GraphRepository;

/** A GraphRepository kept in PHP arrays — lets tests run without Neo4j. */
final class InMemoryGraphRepository implements GraphRepository
{
    /** @var array<string, array> id => topic */
    private array $topics = [];
    /** @var list<array{from: string, to: string, type: string}> */
    private array $relations = [];
    private int $next = 1;

    // ── Test helpers ─────────────────────────────────────────────────────

    /** seed('HTML', 'CSS') — ids become "t1", "t2", ... */
    public function seed(string ...$names): self
    {
        foreach ($names as $name) {
            $this->addTopic($name);
        }
        return $this;
    }

    /** link('HTML', 'CSS', 'PREREQUISITE_OF') — by name. */
    public function link(string $from, string $to, string $type = 'PREREQUISITE_OF'): self
    {
        $this->relate($this->idOf($from), $this->idOf($to), RelationType::from($type));
        return $this;
    }

    public function set(string $name, array $props): self
    {
        $this->updateTopic($this->idOf($name), $props);
        return $this;
    }

    public function idOf(string $name): string
    {
        return $this->findByName($name)['id'] ?? throw new \LogicException("No topic $name");
    }

    // ── GraphRepository ──────────────────────────────────────────────────

    public function graph(): array
    {
        $topics = array_values($this->topics);
        usort($topics, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
        return ['topics' => $topics, 'relations' => $this->relations];
    }

    public function findById(string $id): ?array
    {
        return $this->topics[$id] ?? null;
    }

    public function findByName(string $name): ?array
    {
        foreach ($this->topics as $t) {
            if (mb_strtolower($t['name']) === mb_strtolower($name)) {
                return $t;
            }
        }
        return null;
    }

    public function addTopic(string $name, array $props = []): array
    {
        if ($this->findByName($name) !== null) {
            throw HttpException::conflict("Topic \"$name\" already exists");
        }
        $id = 't' . $this->next++;
        return $this->topics[$id] = [
            'id'          => $id,
            'name'        => $name,
            'category'    => $props['category'] ?? null,
            'difficulty'  => $props['difficulty'] ?? null,
            'status'      => 'not_started',
            'description' => $props['description'] ?? null,
            'notes'       => null,
        ];
    }

    public function updateTopic(string $id, array $props): array
    {
        if (!isset($this->topics[$id])) {
            throw HttpException::notFound('Topic not found');
        }
        if (isset($props['name'])) {
            $existing = $this->findByName($props['name']);
            if ($existing !== null && $existing['id'] !== $id) {
                throw HttpException::conflict("Topic \"{$props['name']}\" already exists");
            }
        }
        $this->topics[$id] = array_merge($this->topics[$id], array_intersect_key($props, $this->topics[$id]));
        return $this->topics[$id];
    }

    public function deleteTopic(string $id): void
    {
        unset($this->topics[$id]);
        $this->relations = array_values(array_filter(
            $this->relations,
            fn ($r) => $r['from'] !== $id && $r['to'] !== $id,
        ));
    }

    public function relate(string $fromId, string $toId, RelationType $type): void
    {
        $rel = ['from' => $fromId, 'to' => $toId, 'type' => $type->value];
        if (!in_array($rel, $this->relations, true)) {
            $this->relations[] = $rel;
        }
    }

    public function unrelate(string $fromId, string $toId, RelationType $type): bool
    {
        $before = count($this->relations);
        $rel = ['from' => $fromId, 'to' => $toId, 'type' => $type->value];
        $this->relations = array_values(array_filter($this->relations, fn ($r) => $r !== $rel));
        return count($this->relations) < $before;
    }

    public function relationExists(string $aId, string $bId, RelationType $type): bool
    {
        foreach ($this->relations as $r) {
            if ($r['type'] === $type->value
                && (($r['from'] === $aId && $r['to'] === $bId) || ($r['from'] === $bId && $r['to'] === $aId))) {
                return true;
            }
        }
        return false;
    }

    public function isPrerequisiteChain(string $fromId, string $toId): bool
    {
        $stack = [$fromId];
        $seen  = [];
        while ($stack) {
            $current = array_pop($stack);
            foreach ($this->relations as $r) {
                if ($r['type'] === 'PREREQUISITE_OF' && $r['from'] === $current && !isset($seen[$r['to']])) {
                    if ($r['to'] === $toId) {
                        return true;
                    }
                    $seen[$r['to']] = true;
                    $stack[] = $r['to'];
                }
            }
        }
        return false;
    }

    public function connections(string $id): array
    {
        $result = [];
        foreach ($this->relations as $r) {
            if ($r['from'] === $id) {
                $result[] = ['topic' => $this->topics[$r['to']], 'type' => $r['type'], 'direction' => 'out'];
            } elseif ($r['to'] === $id) {
                $result[] = ['topic' => $this->topics[$r['from']], 'type' => $r['type'], 'direction' => 'in'];
            }
        }
        usort($result, fn ($a, $b) => [$a['type'], $a['topic']['name']] <=> [$b['type'], $b['topic']['name']]);
        return $result;
    }

    public function prerequisiteTree(string $id): array
    {
        if (!isset($this->topics[$id])) {
            return [];
        }
        // Collect the target and all its ancestors via PREREQUISITE_OF.
        $set   = [$id => true];
        $stack = [$id];
        while ($stack) {
            $current = array_pop($stack);
            foreach ($this->relations as $r) {
                if ($r['type'] === 'PREREQUISITE_OF' && $r['to'] === $current && !isset($set[$r['from']])) {
                    $set[$r['from']] = true;
                    $stack[] = $r['from'];
                }
            }
        }

        $result = [];
        foreach (array_keys($set) as $nodeId) {
            $requires = [];
            foreach ($this->relations as $r) {
                if ($r['type'] === 'PREREQUISITE_OF' && $r['to'] === $nodeId && isset($set[$r['from']])) {
                    $requires[] = $r['from'];
                }
            }
            $result[] = ['topic' => $this->topics[$nodeId], 'requires' => $requires];
        }
        return $result;
    }
}
