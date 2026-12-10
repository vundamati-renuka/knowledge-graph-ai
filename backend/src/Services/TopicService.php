<?php
declare(strict_types=1);

namespace GraphMind\Services;

use GraphMind\Domain\RelationType;
use GraphMind\Domain\TopicStatus;
use GraphMind\Exceptions\HttpException;
use GraphMind\Repositories\GraphRepository;

/** Business rules for topics and relations: validation, recommendations, AI context. */
final class TopicService
{
    public const MAX_NAME_LENGTH        = 100;
    public const MAX_CATEGORY_LENGTH    = 50;
    public const MAX_DESCRIPTION_LENGTH = 500;
    public const MAX_NOTES_LENGTH       = 5000;
    public const MAX_IMPORT_TOPICS      = 50;
    public const MAX_IMPORT_RELATIONS   = 100;

    public function __construct(private readonly GraphRepository $graph)
    {
    }

    public function graph(): array
    {
        return $this->graph->graph();
    }

    /** One topic with all its connections. */
    public function show(mixed $id): array
    {
        $topic = $this->requireTopic($id);
        return $topic + ['connections' => $this->graph->connections($topic['id'])];
    }

    /** @param array<string, mixed> $input  name (required), category, difficulty, description */
    public function add(array $input): array
    {
        $name  = self::cleanName($input['name'] ?? null);
        $props = self::cleanProps(array_intersect_key($input, array_flip(['category', 'difficulty', 'description'])));
        return $this->graph->addTopic($name, $props);
    }

    /** @param array<string, mixed> $input  any of: name, category, difficulty, status, description, notes */
    public function update(mixed $id, array $input): array
    {
        $topic = $this->requireTopic($id);
        $props = self::cleanProps($input);
        if ($props === []) {
            throw HttpException::badRequest('Nothing to update');
        }
        return $this->graph->updateTopic($topic['id'], $props);
    }

    public function delete(mixed $id): void
    {
        $this->graph->deleteTopic($this->requireTopic($id)['id']);
    }

    /** @return array{from: array, to: array, type: string} */
    public function connect(mixed $fromId, mixed $toId, mixed $type): array
    {
        $from = $this->requireTopic($fromId, 'From topic');
        $to   = $this->requireTopic($toId, 'To topic');
        $type = self::relationType($type);

        if ($from['id'] === $to['id']) {
            throw HttpException::badRequest('A topic cannot be connected to itself');
        }
        if ($type === RelationType::PREREQUISITE_OF && $this->graph->isPrerequisiteChain($to['id'], $from['id'])) {
            throw new HttpException(
                "\"{$to['name']}\" is already needed before \"{$from['name']}\", so this would create a loop",
                422,
            );
        }
        if ($type->isSymmetric() && $this->graph->relationExists($from['id'], $to['id'], $type)) {
            return ['from' => $from, 'to' => $to, 'type' => $type->value]; // already linked the other way
        }

        $this->graph->relate($from['id'], $to['id'], $type);
        return ['from' => $from, 'to' => $to, 'type' => $type->value];
    }

    public function disconnect(mixed $fromId, mixed $toId, mixed $type): void
    {
        $from = self::cleanId($fromId, 'From topic');
        $to   = self::cleanId($toId, 'To topic');
        if (!$this->graph->unrelate($from, $to, self::relationType($type))) {
            throw HttpException::notFound('Connection not found');
        }
    }

    /**
     * What to learn after this topic: topics it unlocks first, then other connected
     * topics. Mastered topics are left out.
     *
     * @return list<array{topic: array, reason: string}>
     */
    public function recommend(mixed $id): array
    {
        $topic = $this->requireTopic($id);
        $result = [];
        $seen   = [];

        $priority = [
            'PREREQUISITE_OF:out' => 'unlocked by ' . $topic['name'],
            'PART_OF:in'          => 'part of ' . $topic['name'],
            'USES:in'             => 'uses ' . $topic['name'],
            'USES:out'            => 'used by ' . $topic['name'],
            'RELATED_TO:out'      => 'related',
            'RELATED_TO:in'       => 'related',
            'ALTERNATIVE_TO:out'  => 'alternative to ' . $topic['name'],
            'ALTERNATIVE_TO:in'   => 'alternative to ' . $topic['name'],
        ];

        $connections = $this->graph->connections($topic['id']);
        foreach ($priority as $key => $reason) {
            foreach ($connections as $c) {
                $other = $c['topic'];
                if ("{$c['type']}:{$c['direction']}" !== $key
                    || isset($seen[$other['id']])
                    || $other['status'] === TopicStatus::MASTERED->value) {
                    continue;
                }
                $seen[$other['id']] = true;
                $result[] = ['topic' => $other, 'reason' => $reason];
            }
        }
        return $result;
    }

    /** @return list<string> Every topic name in the graph. */
    public function names(): array
    {
        return array_column($this->graph->graph()['topics'], 'name');
    }

    /**
     * Mark which draft topics are already in the graph, so the user sees what is new.
     *
     * @param array{topics: list<array>, relations: list<array>} $draft
     */
    public function annotateDraft(array $draft): array
    {
        foreach ($draft['topics'] as &$topic) {
            $existing = $this->graph->findByName($topic['name']);
            $topic['existingId'] = $existing['id'] ?? null;
            $topic['status']     = $existing['status'] ?? TopicStatus::NOT_STARTED->value;
        }
        return $draft;
    }

    /**
     * Add a reviewed draft to the graph. Topics that already exist are reused, not duplicated.
     * Each connection goes through the normal rules (no self-links, no prerequisite loops);
     * ones that break a rule are skipped and reported instead of failing the whole import.
     *
     * @return array{created: list<array>, reused: list<array>, connected: list<array>, skipped: list<array>}
     */
    public function importDraft(mixed $topics, mixed $relations): array
    {
        if (!is_array($topics) || !array_is_list($topics) || $topics === []) {
            throw HttpException::badRequest('topics must be a non-empty list');
        }
        $relations ??= [];
        if (!is_array($relations) || !array_is_list($relations)) {
            throw HttpException::badRequest('relations must be a list');
        }
        if (count($topics) > self::MAX_IMPORT_TOPICS || count($relations) > self::MAX_IMPORT_RELATIONS) {
            throw HttpException::badRequest(
                'You can import at most ' . self::MAX_IMPORT_TOPICS . ' topics and ' . self::MAX_IMPORT_RELATIONS . ' connections at once',
            );
        }

        // Validate everything before writing anything.
        $clean = [];
        foreach ($topics as $t) {
            if (!is_array($t)) {
                throw HttpException::badRequest('Each topic must be an object with a name');
            }
            $name = self::cleanName($t['name'] ?? null);
            $clean[mb_strtolower($name)] ??= [$name, self::cleanProps(array_intersect_key($t, array_flip(['category', 'difficulty', 'description'])))];
        }

        $byName  = [];
        $created = [];
        $reused  = [];
        foreach ($clean as $key => [$name, $props]) {
            $existing = $this->graph->findByName($name);
            if ($existing !== null) {
                $reused[] = $byName[$key] = $existing;
            } else {
                $created[] = $byName[$key] = $this->graph->addTopic($name, $props);
            }
        }

        $connected = [];
        $skipped   = [];
        foreach ($relations as $r) {
            $fromName = is_array($r) && is_string($r['from'] ?? null) ? trim($r['from']) : '';
            $toName   = is_array($r) && is_string($r['to'] ?? null) ? trim($r['to']) : '';
            $typeIn   = is_array($r) ? ($r['type'] ?? null) : null;
            $entry    = ['from' => $fromName, 'to' => $toName, 'type' => is_string($typeIn) ? strtoupper($typeIn) : ''];

            $from = $byName[mb_strtolower($fromName)] ?? ($fromName !== '' ? $this->graph->findByName($fromName) : null);
            $to   = $byName[mb_strtolower($toName)] ?? ($toName !== '' ? $this->graph->findByName($toName) : null);
            if ($from === null || $to === null) {
                $skipped[] = $entry + ['reason' => 'Topic not found'];
                continue;
            }
            try {
                $link = $this->connect($from['id'], $to['id'], $typeIn);
                $connected[] = ['from' => $link['from']['name'], 'to' => $link['to']['name'], 'type' => $link['type']];
            } catch (HttpException $e) {
                $skipped[] = $entry + ['reason' => $e->getMessage()];
            }
        }

        return compact('created', 'reused', 'connected', 'skipped');
    }

    /** Describe the topic's place in the graph for the AI prompt. */
    public function contextFor(string $name): string
    {
        $topic = $this->graph->findByName($name);
        if ($topic === null) {
            return "\"$name\" is not in the user's graph yet.";
        }

        $lines = ["Topic \"{$topic['name']}\" — user's status: " . str_replace('_', ' ', $topic['status']) . '.'];
        $groups = [];
        foreach ($this->graph->connections($topic['id']) as $c) {
            $label = RelationType::from($c['type'])->label();
            $text  = $c['direction'] === 'out'
                ? "{$topic['name']} $label {$c['topic']['name']}"
                : "{$c['topic']['name']} $label {$topic['name']}";
            $groups[] = "$text ({$c['topic']['name']}: " . str_replace('_', ' ', $c['topic']['status']) . ')';
        }
        $lines[] = $groups === [] ? 'It has no connections yet.' : "Connections in the user's graph:\n- " . implode("\n- ", $groups);
        return implode("\n", $lines);
    }

    // ── Validation helpers ────────────────────────────────────────────────

    public static function cleanName(mixed $name): string
    {
        if (!is_string($name)) {
            throw HttpException::badRequest('Topic name is required');
        }
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        if ($name === '') {
            throw HttpException::badRequest('Topic name is required');
        }
        if (mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw HttpException::badRequest('Topic name must be at most ' . self::MAX_NAME_LENGTH . ' characters');
        }
        return $name;
    }

    public static function cleanId(mixed $id, string $label = 'Topic'): string
    {
        if (!is_scalar($id) || !preg_match('/^[A-Za-z0-9-]{1,64}$/', (string) $id)) {
            throw HttpException::badRequest("$label: a valid id is required");
        }
        return (string) $id;
    }

    public static function relationType(mixed $type): RelationType
    {
        $type = is_string($type) ? strtoupper(trim($type)) : '';
        return RelationType::tryFrom($type) ?? throw HttpException::badRequest(
            'type must be one of: ' . implode(', ', array_column(RelationType::cases(), 'value')),
        );
    }

    /**
     * Validate the optional fields. Unknown keys are ignored. Empty strings become null (cleared).
     *
     * @return array<string, mixed>
     */
    public static function cleanProps(array $input): array
    {
        $props = [];

        if (array_key_exists('name', $input)) {
            $props['name'] = self::cleanName($input['name']);
        }
        if (array_key_exists('status', $input)) {
            $status = TopicStatus::tryFrom((string) $input['status'])
                ?? throw HttpException::badRequest('status must be one of: not_started, learning, mastered');
            $props['status'] = $status->value;
        }
        if (array_key_exists('difficulty', $input)) {
            $d = $input['difficulty'];
            if ($d === null || $d === '') {
                $props['difficulty'] = null;
            } elseif (is_numeric($d) && (int) $d == $d && $d >= 1 && $d <= 5) {
                $props['difficulty'] = (int) $d;
            } else {
                throw HttpException::badRequest('difficulty must be a whole number from 1 to 5');
            }
        }

        $texts = [
            'category'    => self::MAX_CATEGORY_LENGTH,
            'description' => self::MAX_DESCRIPTION_LENGTH,
            'notes'       => self::MAX_NOTES_LENGTH,
        ];
        foreach ($texts as $key => $max) {
            if (!array_key_exists($key, $input)) {
                continue;
            }
            $value = $input[$key];
            if ($value !== null && !is_string($value)) {
                throw HttpException::badRequest("$key must be text");
            }
            $value = $value === null ? '' : trim($value);
            if (mb_strlen($value) > $max) {
                throw HttpException::badRequest("$key must be at most $max characters");
            }
            $props[$key] = $value === '' ? null : $value;
        }

        return $props;
    }

    private function requireTopic(mixed $id, string $label = 'Topic'): array
    {
        return $this->graph->findById(self::cleanId($id, $label))
            ?? throw HttpException::notFound("$label not found");
    }
}
