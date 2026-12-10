<?php
declare(strict_types=1);

namespace GraphMind\Controllers;

use GraphMind\Domain\RelationType;
use GraphMind\Http\Request;
use GraphMind\Http\Response;
use GraphMind\Services\LearningPathService;
use GraphMind\Services\TopicService;

final class TopicController
{
    public function __construct(
        private readonly TopicService $topics,
        private readonly LearningPathService $paths,
    ) {
    }

    /** GET /api/graph → {topics: [...], relations: [{from, to, type}]} */
    public function graph(Request $r): Response
    {
        return Response::json($this->topics->graph());
    }

    /** GET /api/relation-types */
    public function relationTypes(Request $r): Response
    {
        return Response::json(RelationType::catalog());
    }

    /** POST /api/topics  {"name": "Vue", "category"?, "difficulty"?, "description"?} */
    public function store(Request $r): Response
    {
        return Response::json($this->topics->add($r->body), 201);
    }

    /**
     * POST /api/graph/import  {"topics": [{"name", ...}], "relations": [{"from", "to", "type"}]}
     * Relations use topic names. → {created, reused, connected, skipped}
     */
    public function import(Request $r): Response
    {
        return Response::json($this->topics->importDraft($r->input('topics'), $r->input('relations', [])), 201);
    }

    /** GET /api/topics/{id} → topic + connections */
    public function show(Request $r): Response
    {
        return Response::json($this->topics->show($r->params['id']));
    }

    /** PATCH /api/topics/{id}  {"status": "mastered", "notes": "...", ...} */
    public function update(Request $r): Response
    {
        return Response::json($this->topics->update($r->params['id'], $r->body));
    }

    /** DELETE /api/topics/{id} */
    public function destroy(Request $r): Response
    {
        $this->topics->delete($r->params['id']);
        return Response::noContent();
    }

    /** GET /api/topics/{id}/learning-path */
    public function learningPath(Request $r): Response
    {
        return Response::json($this->paths->planFor(TopicService::cleanId($r->params['id'])));
    }

    /** GET /api/topics/{id}/recommendations */
    public function recommendations(Request $r): Response
    {
        return Response::json($this->topics->recommend($r->params['id']));
    }

    /** POST /api/relations  {"from": id, "to": id, "type": "PREREQUISITE_OF"} */
    public function relate(Request $r): Response
    {
        return Response::json($this->topics->connect($r->input('from'), $r->input('to'), $r->input('type')), 201);
    }

    /** DELETE /api/relations?from=&to=&type= */
    public function unrelate(Request $r): Response
    {
        $this->topics->disconnect($r->input('from'), $r->input('to'), $r->input('type'));
        return Response::noContent();
    }
}
