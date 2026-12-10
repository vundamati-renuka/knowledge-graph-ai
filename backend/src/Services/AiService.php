<?php
declare(strict_types=1);

namespace GraphMind\Services;

use GraphMind\Domain\RelationType;
use GraphMind\Exceptions\HttpException;

/** All prompts sent to the LLM live here. */
final class AiService
{
    public const MAX_CHAT_MESSAGES   = 20;
    public const MAX_MESSAGE_LENGTH  = 4000;
    public const RELATED_TOPIC_COUNT = 5;

    public const MIN_NOTES_LENGTH    = 2;
    /** Input this short (and on one or two lines) is a subject to plan, e.g. "JavaScript", not notes. */
    public const MAX_SUBJECT_LENGTH  = 150;
    public const ROADMAP_TOPICS      = '12-20';
    public const MAX_NOTES_LENGTH    = 8000;
    public const MAX_DRAFT_TOPICS    = 25;
    public const MAX_DRAFT_RELATIONS = 40;
    /** How many existing topic names we show the AI so it reuses their exact spelling. */
    private const MAX_KNOWN_NAMES    = 150;

    public function __construct(private readonly LlmClient $llm)
    {
    }

    public function learningSuggestion(string $topic): string
    {
        return $this->llm->chat([
            ['role' => 'system', 'content' => 'You are a concise learning coach. Reply in plain text, at most 3 short numbered steps.'],
            ['role' => 'user',   'content' => "Give a simple 3-step learning path for \"$topic\"."],
        ]);
    }

    /** @return list<string> */
    public function relatedTopics(string $topic): array
    {
        $reply = $this->llm->chat([
            [
                'role'    => 'system',
                'content' => 'You suggest technical learning topics. Reply only with JSON in the form '
                    . '{"topics": ["Topic A", "Topic B"]}. Use short names (1-4 words).',
            ],
            [
                'role'    => 'user',
                'content' => 'Suggest ' . self::RELATED_TOPIC_COUNT . " topics closely related to \"$topic\" that are worth learning next.",
            ],
        ], json: true);

        return self::parseTopicList($reply, $topic);
    }

    /**
     * @param mixed $messages  Raw chat history from the client.
     */
    public function chat(mixed $messages, string $selectedTopic = '', string $graphContext = ''): string
    {
        $history = self::cleanHistory($messages);

        $system = 'You are a concise learning assistant for a personal knowledge graph of technical topics.';
        if ($selectedTopic !== '') {
            $system .= " The user selected \"$selectedTopic\" in the graph.";
        }
        if ($graphContext !== '') {
            $system .= "\n$graphContext";
        }
        $system .= "\nUse plain text; prefer short paragraphs or bullet lists.";

        return $this->llm->chat([['role' => 'system', 'content' => $system], ...$history]);
    }

    /**
     * Read free-form notes (a course outline, a roadmap, lecture notes…) and turn them
     * into a draft graph: topics plus typed, directed connections between them.
     * Nothing is saved here — the user reviews the draft first.
     *
     * @param list<string> $knownNames  Topics already in the user's graph.
     * @return array{topics: list<array>, relations: list<array{from: string, to: string, type: string}>}
     */
    public function notesToGraph(mixed $notes, array $knownNames = []): array
    {
        $notes = self::cleanNotes($notes);

        $types = implode("\n", array_map(
            fn (RelationType $t) => "- {$t->value}: A {$t->label()} B",
            RelationType::cases(),
        ));
        $known = array_slice($knownNames, 0, self::MAX_KNOWN_NAMES);
        $max   = self::MAX_DRAFT_TOPICS;

        $system = <<<PROMPT
            You turn study notes into a knowledge graph of technical learning topics.
            Reply only with JSON in exactly this form:
            {"topics": [{"name": "React", "category": "Frontend", "difficulty": 3, "description": "One short sentence."}],
             "relations": [{"from": "JavaScript", "to": "React", "type": "PREREQUISITE_OF"}]}

            Rules:
            - At most $max topics: the important concepts, tools and skills in the notes. Short names (1-4 words), no duplicates.
            - difficulty is a whole number 1 (beginner) to 5 (expert). category is one or two words.
            - Relation types, read as "from <type> to":
            $types
            - Prefer PREREQUISITE_OF when one topic should be learned before another. Never create loops of PREREQUISITE_OF.
            - Every relation must use topic names from your "topics" list or from the user's existing topics.
            PROMPT;
        if ($known !== []) {
            $system .= "\n- The user already has these topics: " . implode(', ', $known) . '.'
                . "\n- If one of your topics means the same as an existing topic, use the existing name exactly"
                . ' (e.g. "TypeScript", not "TypeScript Basics"; "Node.js", not "Node.js Runtime"), so it links into their graph.';
        }

        $reply = $this->llm->chat([
            ['role' => 'system', 'content' => $system],
            ['role' => 'user',   'content' => self::isSubject($notes)
                ? "I want to learn: \"$notes\"\n"
                  . 'This is a subject, not notes. Design a complete learning roadmap for it: ' . self::ROADMAP_TOPICS
                  . ' important topics from beginner to advanced, with prerequisites in the right order. '
                  . 'Ignore filler words such as "course", "details", "notes" or "roadmap" - they are not topics.'
                : "My notes:\n\"\"\"\n$notes\n\"\"\""],
        ], json: true);

        $draft = self::parseGraphDraft($reply, $knownNames);
        if ($draft['topics'] === []) {
            throw new HttpException('The AI could not find any topics in these notes. Try adding more detail.', 422);
        }
        return $draft;
    }

    /**
     * Validate an LLM reply into a clean draft graph. Bad items are dropped, not fatal.
     * Relations may point at draft topics or at topics already in the graph.
     *
     * @param list<string> $knownNames
     * @return array{topics: list<array>, relations: list<array{from: string, to: string, type: string}>}
     */
    public static function parseGraphDraft(string $reply, array $knownNames = []): array
    {
        $data = self::decodeJson($reply);

        $topics = [];
        $names  = []; // lower-case name => display name, for draft topics and known topics
        $known  = []; // lower-case name => the user's spelling
        foreach ($knownNames as $k) {
            $names[mb_strtolower($k)] = $known[mb_strtolower($k)] = $k;
        }
        $draftKeys = [];

        foreach ((array) ($data['topics'] ?? []) as $item) {
            if (count($topics) >= self::MAX_DRAFT_TOPICS) {
                break;
            }
            $item = is_string($item) ? ['name' => $item] : $item;
            $name = is_array($item) ? self::cleanText($item['name'] ?? null, TopicService::MAX_NAME_LENGTH, cut: false) : null;
            if ($name === null) {
                continue;
            }
            // Reuse the user's topic when it is the same thing: "javascript" or
            // "JavaScript Basics" → "JavaScript". Relations may still use the AI's name.
            $original = $name;
            $name     = self::matchKnown($name, $known) ?? $name;
            $names[mb_strtolower($original)] ??= $name;
            if (isset($draftKeys[mb_strtolower($name)])) {
                continue;
            }
            $draftKeys[mb_strtolower($name)] = true;
            $names[mb_strtolower($name)]     = $name;

            $difficulty = $item['difficulty'] ?? null;
            $topics[] = [
                'name'        => $name,
                'category'    => self::cleanText($item['category'] ?? null, TopicService::MAX_CATEGORY_LENGTH),
                'difficulty'  => is_numeric($difficulty) ? max(1, min(5, (int) round((float) $difficulty))) : null,
                'description' => self::cleanText($item['description'] ?? null, TopicService::MAX_DESCRIPTION_LENGTH),
            ];
        }

        $relations = [];
        $seen      = [];
        foreach ((array) ($data['relations'] ?? []) as $item) {
            if (count($relations) >= self::MAX_DRAFT_RELATIONS) {
                break;
            }
            if (!is_array($item)) {
                continue;
            }
            $from = self::cleanText($item['from'] ?? null, TopicService::MAX_NAME_LENGTH) ?? '';
            $to   = self::cleanText($item['to'] ?? null, TopicService::MAX_NAME_LENGTH) ?? '';
            $from = $names[mb_strtolower($from)] ?? self::matchKnown($from, $known);
            $to   = $names[mb_strtolower($to)] ?? self::matchKnown($to, $known);
            $type = RelationType::tryFrom(strtoupper(trim((string) (is_string($item['type'] ?? null) ? $item['type'] : ''))));
            if ($from === null || $to === null || $type === null || mb_strtolower($from) === mb_strtolower($to)) {
                continue;
            }
            // At least one end must be new, otherwise it's not from these notes' topics.
            if (!isset($draftKeys[mb_strtolower($from)]) && !isset($draftKeys[mb_strtolower($to)])) {
                continue;
            }
            $pair = [mb_strtolower($from), mb_strtolower($to)];
            if ($type->isSymmetric()) {
                sort($pair);
            }
            $key = $type->value . ':' . implode('>', $pair);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key]  = true;
            $relations[] = ['from' => $from, 'to' => $to, 'type' => $type->value];
        }

        return ['topics' => $topics, 'relations' => $relations];
    }

    /** A short one- or two-line input is a subject to plan a roadmap for, not notes to read. */
    public static function isSubject(string $notes): bool
    {
        return mb_strlen($notes) <= self::MAX_SUBJECT_LENGTH && substr_count($notes, "\n") < 2;
    }

    /**
     * The user's existing topic that this name means, if any: an exact (case-insensitive)
     * match, or the same name with a generic word like "Basics" or "Introduction to" around it.
     *
     * @param array<string, string> $known  lower-case name => the user's spelling
     */
    public static function matchKnown(string $name, array $known): ?string
    {
        $key = mb_strtolower(trim($name));
        if (isset($known[$key])) {
            return $known[$key];
        }
        $core = trim((string) preg_replace(
            ['/^(introduction to|intro to|basics of|fundamentals of|getting started with|learn)\s+/u',
             '/\s+(basics|fundamentals|essentials|introduction|intro|runtime|framework|library|language|programming)$/u'],
            '',
            $key,
        ));
        return $core !== $key ? ($known[$core] ?? null) : null;
    }

    public static function cleanNotes(mixed $notes): string
    {
        if (!is_string($notes) || mb_strlen(trim($notes)) < self::MIN_NOTES_LENGTH) {
            throw HttpException::badRequest('Type a subject (e.g. JavaScript) or paste some notes first');
        }
        $notes = trim($notes);
        if (mb_strlen($notes) > self::MAX_NOTES_LENGTH) {
            throw HttpException::badRequest('Notes must be at most ' . self::MAX_NOTES_LENGTH . ' characters');
        }
        return $notes;
    }

    /** Collapse whitespace; null when empty. Long text is cut (or rejected when $cut is false). */
    private static function cleanText(mixed $value, int $max, bool $cut = true): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));
        if ($value === '' || (!$cut && mb_strlen($value) > $max)) {
            return null;
        }
        return mb_substr($value, 0, $max);
    }

    /** Decode JSON, also when the model wrapped it in extra text. */
    private static function decodeJson(string $reply): array
    {
        $decoded = json_decode($reply, true);
        if (!is_array($decoded) && preg_match('/[\[{][\s\S]*[\]}]/', $reply, $m)) {
            $decoded = json_decode($m[0], true);
        }
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Extract a clean list of topic names from an LLM reply.
     * Accepts {"topics": [...]}, a bare [...] array, or JSON wrapped in extra text.
     *
     * @return list<string>
     */
    public static function parseTopicList(string $reply, string $exclude = ''): array
    {
        $decoded = json_decode($reply, true);
        if (!is_array($decoded) && preg_match('/[\[{][\s\S]*[\]}]/', $reply, $m)) {
            $decoded = json_decode($m[0], true);
        }
        if (!is_array($decoded)) {
            return [];
        }
        $items = $decoded['topics'] ?? $decoded;

        $clean = [];
        $seen  = [mb_strtolower(trim($exclude)) => true];
        foreach ((array) $items as $item) {
            if (!is_string($item)) {
                continue;
            }
            $name = trim((string) preg_replace('/\s+/u', ' ', $item));
            $key  = mb_strtolower($name);
            if ($name === '' || mb_strlen($name) > TopicService::MAX_NAME_LENGTH || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $clean[]    = $name;
        }
        return array_slice($clean, 0, self::RELATED_TOPIC_COUNT);
    }

    /**
     * Keep only valid user/assistant messages, most recent last, with length limits.
     *
     * @return list<array{role: string, content: string}>
     */
    public static function cleanHistory(mixed $messages): array
    {
        if (!is_array($messages)) {
            throw HttpException::badRequest('messages must be an array');
        }

        $history = [];
        foreach ($messages as $m) {
            $role    = is_array($m) ? ($m['role'] ?? '') : '';
            $content = is_array($m) ? ($m['content'] ?? '') : '';
            if (!in_array($role, ['user', 'assistant'], true) || !is_string($content) || trim($content) === '') {
                continue;
            }
            $history[] = ['role' => $role, 'content' => mb_substr($content, 0, self::MAX_MESSAGE_LENGTH)];
        }

        $history = array_slice($history, -self::MAX_CHAT_MESSAGES);
        if ($history === [] || end($history)['role'] !== 'user') {
            throw HttpException::badRequest('Send at least one user message');
        }
        return $history;
    }
}
