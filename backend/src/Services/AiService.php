<?php
declare(strict_types=1);

namespace GraphMind\Services;

use GraphMind\Exceptions\HttpException;

/** All prompts sent to the LLM live here. */
final class AiService
{
    public const MAX_CHAT_MESSAGES   = 20;
    public const MAX_MESSAGE_LENGTH  = 4000;
    public const RELATED_TOPIC_COUNT = 5;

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
