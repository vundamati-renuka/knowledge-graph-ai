<?php
declare(strict_types=1);

namespace GraphMind;

use GraphMind\Config\Env;
use GraphMind\Config\Neo4jClient;
use GraphMind\Controllers\AiController;
use GraphMind\Controllers\TopicController;
use GraphMind\Exceptions\HttpException;
use GraphMind\Http\RateLimiter;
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

    /**
     * @param RateLimiter|null $aiLimit     Per-visitor limit for /api/ai/* (protects the AI quota).
     * @param RateLimiter|null $writeLimit  Per-visitor limit for changes (POST, PATCH, DELETE).
     */
    public function __construct(
        GraphRepository $graph,
        LlmClient $llm,
        private readonly ?RateLimiter $aiLimit = null,
        private readonly ?RateLimiter $writeLimit = null,
    ) {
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

        $limits = Env::get('RATE_LIMIT_DIR', sys_get_temp_dir() . '/graphmind-rate-limits');

        return new self(
            new Neo4jGraphRepository(Neo4jClient::fromEnv()),
            GroqClient::fromEnv(dirname($backendDir) . '/cacert.pem'),
            RateLimiter::fromSetting(Env::get('RATE_LIMIT_AI', ''), $limits . '/ai'),
            RateLimiter::fromSetting(Env::get('RATE_LIMIT_WRITE', ''), $limits . '/write'),
        );
    }

    public function handle(Request $request): Response
    {
        try {
            $this->checkRateLimit($request);
            return $this->router->dispatch($request);
        } catch (HttpException $e) {
            return Response::error($e->getMessage(), $e->status());
        } catch (Throwable $e) {
            // Log details on the server; never leak internals to the client.
            error_log('[GraphMind] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            return Response::error('Internal server error', 500);
        }
    }

    private function checkRateLimit(Request $request): void
    {
        $limiter = str_starts_with($request->path, '/api/ai/') ? $this->aiLimit
            : (in_array($request->method, ['POST', 'PATCH', 'DELETE'], true) ? $this->writeLimit : null);
        if ($limiter === null) {
            return;
        }
        $wait = $limiter->hit($request->ip);
        if ($wait > 0) {
            $minutes = (int) ceil($wait / 60);
            throw new HttpException(
                'This is a public demo, so requests are limited. Please try again in ' . $minutes . ' minute' . ($minutes === 1 ? '' : 's') . '.',
                429,
            );
        }
    }
}
