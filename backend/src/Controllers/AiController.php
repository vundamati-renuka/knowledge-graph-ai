<?php
declare(strict_types=1);

namespace GraphMind\Controllers;

use GraphMind\Http\Request;
use GraphMind\Http\Response;
use GraphMind\Services\AiService;
use GraphMind\Services\TopicService;

final class AiController
{
    public function __construct(
        private readonly AiService $ai,
        private readonly TopicService $topics,
    ) {
    }

    /** GET /api/ai/suggestion?topic=Vue  → {"suggestion": "..."} */
    public function suggestion(Request $r): Response
    {
        $topic = TopicService::cleanName($r->input('topic'));
        return Response::json(['suggestion' => $this->ai->learningSuggestion($topic)]);
    }

    /** GET /api/ai/related?topic=Vue  → ["Pinia", "Vue Router", ...] */
    public function related(Request $r): Response
    {
        $topic = TopicService::cleanName($r->input('topic'));
        return Response::json($this->ai->relatedTopics($topic));
    }

    /**
     * POST /api/ai/notes-to-graph  {"notes": "..."}
     * → {"topics": [{name, category, difficulty, description, existingId, status}], "relations": [{from, to, type}]}
     * A draft only: nothing is saved until the user imports it.
     */
    public function notesToGraph(Request $r): Response
    {
        $draft = $this->ai->notesToGraph($r->input('notes'), $this->topics->names());
        return Response::json($this->topics->annotateDraft($draft));
    }

    /** POST /api/ai/chat {"messages": [...], "selectedTopic": "Vue"}  → {"reply": "..."} */
    public function chat(Request $r): Response
    {
        $selected = $r->input('selectedTopic', '');
        $selected = is_string($selected) && trim($selected) !== '' ? TopicService::cleanName($selected) : '';
        $context  = $selected !== '' ? $this->topics->contextFor($selected) : '';

        return Response::json(['reply' => $this->ai->chat($r->input('messages', []), $selected, $context)]);
    }
}
