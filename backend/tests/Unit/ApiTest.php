<?php
declare(strict_types=1);

namespace GraphMind\Tests\Unit;

use GraphMind\App;
use GraphMind\Http\Request;
use GraphMind\Http\Response;
use GraphMind\Services\LlmClient;
use GraphMind\Tests\Support\FakeLlmClient;
use GraphMind\Tests\Support\InMemoryGraphRepository;
use PHPUnit\Framework\TestCase;

/** End-to-end API tests: real router + controllers, in-memory graph, fake AI. */
final class ApiTest extends TestCase
{
    private InMemoryGraphRepository $graph;
    private FakeLlmClient $llm;
    private App $app;

    protected function setUp(): void
    {
        $this->graph = new InMemoryGraphRepository();
        $this->llm   = new FakeLlmClient();
        $this->app   = new App($this->graph, $this->llm);
    }

    private function call(string $method, string $path, array $query = [], array $body = []): Response
    {
        return $this->app->handle(new Request($method, $path, $query, $body));
    }

    public function testHealthAndRelationTypes(): void
    {
        $this->assertSame(['status' => 'ok'], $this->call('GET', '/api/health')->data);

        $types = array_column($this->call('GET', '/api/relation-types')->data, 'type');
        $this->assertContains('PREREQUISITE_OF', $types);
        $this->assertContains('ALTERNATIVE_TO', $types);
    }

    public function testFullLifecycle(): void
    {
        $html  = $this->call('POST', '/api/topics', body: ['name' => 'HTML', 'difficulty' => 1]);
        $react = $this->call('POST', '/api/topics', body: ['name' => 'React']);
        $this->assertSame(201, $html->status);

        $rel = $this->call('POST', '/api/relations', body: [
            'from' => $html->data['id'], 'to' => $react->data['id'], 'type' => 'PREREQUISITE_OF',
        ]);
        $this->assertSame(201, $rel->status);

        $graph = $this->call('GET', '/api/graph')->data;
        $this->assertCount(2, $graph['topics']);
        $this->assertSame('PREREQUISITE_OF', $graph['relations'][0]['type']);

        $updated = $this->call('PATCH', "/api/topics/{$html->data['id']}", body: ['status' => 'mastered']);
        $this->assertSame('mastered', $updated->data['status']);

        $path = $this->call('GET', "/api/topics/{$react->data['id']}/learning-path")->data;
        $this->assertSame(['HTML', 'React'], array_map(fn ($s) => $s['topic']['name'], $path['steps']));
        $this->assertTrue($path['steps'][1]['ready']);

        $recs = $this->call('GET', "/api/topics/{$html->data['id']}/recommendations")->data;
        $this->assertSame('React', $recs[0]['topic']['name']);

        $del = $this->call('DELETE', '/api/relations', ['from' => $html->data['id'], 'to' => $react->data['id'], 'type' => 'PREREQUISITE_OF']);
        $this->assertSame(204, $del->status);

        $this->assertSame(204, $this->call('DELETE', "/api/topics/{$react->data['id']}")->status);
        $this->assertCount(1, $this->call('GET', '/api/graph')->data['topics']);
    }

    public function testShowTopic(): void
    {
        $this->graph->seed('Vue', 'Vite')->link('Vue', 'Vite', 'USES');
        $vue = $this->call('GET', '/api/topics/t1')->data;

        $this->assertSame('Vue', $vue['name']);
        $this->assertSame('USES', $vue['connections'][0]['type']);
    }

    public function testErrorsAreJsonWithCorrectStatus(): void
    {
        $this->graph->seed('Vue', 'React')->link('Vue', 'React');

        $this->assertSame(409, $this->call('POST', '/api/topics', body: ['name' => 'vue'])->status);
        $this->assertSame(400, $this->call('POST', '/api/topics', body: [])->status);
        $this->assertSame(404, $this->call('DELETE', '/api/topics/t99')->status);
        $this->assertSame(400, $this->call('PATCH', '/api/topics/t1', body: ['status' => 'finished'])->status);
        $this->assertSame(422, $this->call('POST', '/api/relations', body: ['from' => 't2', 'to' => 't1', 'type' => 'PREREQUISITE_OF'])->status);
        $this->assertSame(404, $this->call('GET', '/api/nope')->status);
        $this->assertSame(405, $this->call('PUT', '/api/graph')->status);
        $this->assertArrayHasKey('error', $this->call('GET', '/api/nope')->data);
    }

    public function testAiSuggestionAndRelated(): void
    {
        $this->llm->willReply("1. Basics\n2. Components\n3. Project");
        $this->assertSame(
            ['suggestion' => "1. Basics\n2. Components\n3. Project"],
            $this->call('GET', '/api/ai/suggestion', ['topic' => 'Vue'])->data,
        );

        $this->llm->willReply('{"topics": ["Pinia", "Vue Router"]}');
        $this->assertSame(['Pinia', 'Vue Router'], $this->call('GET', '/api/ai/related', ['topic' => 'Vue'])->data);
    }

    public function testChatIncludesTypedGraphContext(): void
    {
        $this->graph->seed('Vue', 'Pinia')->link('Vue', 'Pinia');
        $this->llm->willReply('Try Pinia.');

        $res = $this->call('POST', '/api/ai/chat', body: [
            'messages'      => [['role' => 'user', 'content' => 'What next?']],
            'selectedTopic' => 'Vue',
        ]);

        $this->assertSame(['reply' => 'Try Pinia.'], $res->data);
        $this->assertStringContainsString('Vue must be learned before Pinia', $this->llm->lastSystemPrompt());
    }

    public function testUnexpectedErrorsDoNotLeakDetails(): void
    {
        $broken = new class implements LlmClient {
            public function chat(array $messages, bool $json = false): string
            {
                throw new \LogicException('secret internal detail');
            }
        };
        $app = new App($this->graph, $broken);

        ini_set('error_log', \PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
        $res = $app->handle(new Request('GET', '/api/ai/suggestion', ['topic' => 'Vue']));

        $this->assertSame(500, $res->status);
        $this->assertSame(['error' => 'Internal server error'], $res->data);
    }
}
