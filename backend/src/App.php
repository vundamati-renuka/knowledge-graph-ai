<?php
declare(strict_types=1);

namespace GraphMind;

use GraphMind\Config\Env;
use GraphMind\Config\Neo4jClient;
use GraphMind\Controllers\AiController;
use GraphMind\Controllers\TopicController;
use GraphMind\Exceptions\HttpException;
use GraphMind\Http\Request;
use GraphMind\Http\Response;
use GraphMind\Http\Router;
use GraphMind\Repositories\GraphRepository;
use GraphMind\Repositories\Neo4jGraphRepository;
use GraphMind\Services\AiService;
use GraphMind\Services\GroqClient;
use GraphMind\Services\LearningPathService;
use GraphMind\Services\LlmClient;
use GraphMind\Services\TopicService;
use Throwable;

/** Wires dependencies together and maps URLs to controllers. */
final class App
{
    private readonly Router $router;

    public function __construct(GraphRepository $graph, LlmClient $llm)
    {
        $topicService = new TopicService($graph);
        $topics = new TopicController($topicService, new LearningPathService($graph));
        $ai     = new AiController(new AiService($llm), $topicService);

        $this->router = $r = new Router();

        $r->get('/api/health', fn () => Response::json(['status' => 'ok']));

        // Graph and topics
        $r->get('/api/graph',                          [$topics, 'graph']);
        $r->get('/api/relation-types',                 [$topics, 'relationTypes']);
        $r->post('/api/graph/import',                  [$topics, 'import']);
        $r->post('/api/topics',                        [$topics, 'store']);
        $r->get('/api/topics/{id}',                    [$topics, 'show']);
        $r->patch('/api/topics/{id}',                  [$topics, 'update']);
        $r->delete('/api/topics/{id}',                 [$topics, 'destroy']);
        $r->get('/api/topics/{id}/learning-path',      [$topics, 'learningPath']);
        $r->get('/api/topics/{id}/recommendations',    [$topics, 'recommendations']);

        // Relations
        $r->post('/api/relations',                     [$topics, 'relate']);
        $r->delete('/api/relations',                   [$topics, 'unrelate']);

        // AI
        $r->get('/api/ai/suggestion',                  [$ai, 'suggestion']);
        $r->get('/api/ai/related',                     [$ai, 'related']);
        $r->post('/api/ai/chat',                       [$ai, 'chat']);
        $r->post('/api/ai/notes-to-graph',             [$ai, 'notesToGraph']);
    }

    /** Build the app from backend/.env settings. */
    public static function fromEnv(string $backendDir): self
    {
        Env::load($backendDir . '/.env');

        return new self(
            new Neo4jGraphRepository(Neo4jClient::fromEnv()),
            GroqClient::fromEnv(dirname($backendDir) . '/cacert.pem'),
        );
    }

    public function handle(Request $request): Response
    {
        try {
            return $this->router->dispatch($request);
        } catch (HttpException $e) {
            return Response::error($e->getMessage(), $e->status());
        } catch (Throwable $e) {
            // Log details on the server; never leak internals to the client.
            error_log('[GraphMind] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            return Response::error('Internal server error', 500);
        }
    }
}
