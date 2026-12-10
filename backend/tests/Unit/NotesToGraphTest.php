<?php
declare(strict_types=1);

namespace GraphMind\Tests\Unit;

use GraphMind\App;
use GraphMind\Exceptions\HttpException;
use GraphMind\Http\Request;
use GraphMind\Http\Response;
use GraphMind\Services\AiService;
use GraphMind\Tests\Support\FakeLlmClient;
use GraphMind\Tests\Support\InMemoryGraphRepository;
use PHPUnit\Framework\TestCase;

/** Notes → graph: the AI draft parser, the prompt, and the import endpoint. */
final class NotesToGraphTest extends TestCase
{
    private const NOTES = 'Learn JavaScript first, then React. React uses JSX. Redux is often used with React.';

    private InMemoryGraphRepository $graph;
    private FakeLlmClient $llm;
    private App $app;

    protected function setUp(): void
    {
        $this->graph = new InMemoryGraphRepository();
        $this->llm   = new FakeLlmClient();
        $this->app   = new App($this->graph, $this->llm);
    }

    private function call(string $method, string $path, array $body = []): Response
    {
        return $this->app->handle(new Request($method, $path, [], $body));
    }

    // ── Parser ────────────────────────────────────────────────────────────

    public function testParseGraphDraftCleansTopicsAndRelations(): void
    {
        $reply = json_encode([
            'topics' => [
                ['name' => '  React  ', 'category' => 'Frontend', 'difficulty' => 3.4, 'description' => 'UI library'],
                ['name' => 'react'],                       // duplicate
                'JSX',                                     // bare string is fine
                ['name' => ''],                            // empty
                ['name' => str_repeat('x', 200)],          // too long
                ['name' => 'Redux', 'difficulty' => 99],   // clamped to 5
                42,
            ],
            'relations' => [
                ['from' => 'javascript', 'to' => 'React', 'type' => 'prerequisite_of'], // known topic, case fixed
                ['from' => 'React', 'to' => 'JSX', 'type' => 'USES'],
                ['from' => 'React', 'to' => 'React', 'type' => 'RELATED_TO'],          // self-link
                ['from' => 'React', 'to' => 'Angular', 'type' => 'ALTERNATIVE_TO'],    // unknown topic
                ['from' => 'React', 'to' => 'Redux', 'type' => 'LIKES'],               // bad type
                ['from' => 'Redux', 'to' => 'React', 'type' => 'RELATED_TO'],
                ['from' => 'React', 'to' => 'Redux', 'type' => 'RELATED_TO'],          // symmetric duplicate
            ],
        ]);

        $draft = AiService::parseGraphDraft((string) $reply, ['JavaScript']);

        $this->assertSame(['React', 'JSX', 'Redux'], array_column($draft['topics'], 'name'));
        $this->assertSame(3, $draft['topics'][0]['difficulty']);
        $this->assertSame('Frontend', $draft['topics'][0]['category']);
        $this->assertSame(5, $draft['topics'][2]['difficulty']);
        $this->assertNull($draft['topics'][1]['category']);
        $this->assertSame([
            ['from' => 'JavaScript', 'to' => 'React', 'type' => 'PREREQUISITE_OF'],
            ['from' => 'React', 'to' => 'JSX', 'type' => 'USES'],
            ['from' => 'Redux', 'to' => 'React', 'type' => 'RELATED_TO'],
        ], $draft['relations']);
    }

    public function testParseGraphDraftReusesExistingSpellingAndSkipsLinksBetweenOldTopics(): void
    {
        $reply = '{"topics": [{"name": "html"}, {"name": "Tailwind"}],
                   "relations": [{"from": "HTML", "to": "CSS", "type": "PREREQUISITE_OF"},
                                 {"from": "css", "to": "tailwind", "type": "PREREQUISITE_OF"}]}';

        $draft = AiService::parseGraphDraft($reply, ['HTML', 'CSS']);

        $this->assertSame(['HTML', 'Tailwind'], array_column($draft['topics'], 'name'));
        $this->assertSame([
            ['from' => 'HTML', 'to' => 'CSS', 'type' => 'PREREQUISITE_OF'],   // HTML is part of this draft
            ['from' => 'CSS', 'to' => 'Tailwind', 'type' => 'PREREQUISITE_OF'],
        ], $draft['relations']);
    }

    public function testParseGraphDraftHandlesTextAroundJsonAndGarbage(): void
    {
        $draft = AiService::parseGraphDraft("Here it is:\n{\"topics\": [\"Docker\"]}\nDone.");
        $this->assertSame('Docker', $draft['topics'][0]['name']);

        $this->assertSame(['topics' => [], 'relations' => []], AiService::parseGraphDraft('no json here'));
    }

    public function testParseGraphDraftLimitsTopicCount(): void
    {
        $names = array_map(fn ($i) => "Topic $i", range(1, 40));
        $draft = AiService::parseGraphDraft((string) json_encode(['topics' => $names]));

        $this->assertCount(AiService::MAX_DRAFT_TOPICS, $draft['topics']);
    }

    public function testNotesMustBeText(): void
    {
        $this->expectException(HttpException::class);
        AiService::cleanNotes('   x   ');
    }

    public function testMatchKnownMapsGenericVariantsToExistingTopics(): void
    {
        $known = ['javascript' => 'JavaScript', 'node.js' => 'Node.js', 'react' => 'React'];

        $this->assertSame('JavaScript', AiService::matchKnown('javascript', $known));
        $this->assertSame('JavaScript', AiService::matchKnown('JavaScript Basics', $known));
        $this->assertSame('Node.js', AiService::matchKnown('Node.js Runtime', $known));
        $this->assertSame('React', AiService::matchKnown('Introduction to React', $known));
        $this->assertNull(AiService::matchKnown('Advanced JavaScript', $known), 'different topic');
        $this->assertNull(AiService::matchKnown('Basics', $known));
        $this->assertNull(AiService::matchKnown('Vue', $known));
    }

    public function testParseGraphDraftMergesVariantNamesIntoExistingTopics(): void
    {
        $reply = '{"topics": [{"name": "JavaScript Basics"}, {"name": "Closures"}, {"name": "javascript"}],
                   "relations": [{"from": "JavaScript Basics", "to": "Closures", "type": "PREREQUISITE_OF"},
                                 {"from": "Node.js Runtime", "to": "Closures", "type": "RELATED_TO"}]}';

        $draft = AiService::parseGraphDraft($reply, ['JavaScript', 'Node.js']);

        $this->assertSame(['JavaScript', 'Closures'], array_column($draft['topics'], 'name'));
        $this->assertSame([
            ['from' => 'JavaScript', 'to' => 'Closures', 'type' => 'PREREQUISITE_OF'],
            ['from' => 'Node.js', 'to' => 'Closures', 'type' => 'RELATED_TO'],
        ], $draft['relations']);
    }

    public function testShortInputIsTreatedAsASubjectToPlan(): void
    {
        $this->assertTrue(AiService::isSubject('Javascript course details'));
        $this->assertFalse(AiService::isSubject(self::NOTES . "\n" . self::NOTES . "\nMore"));

        $this->llm->willReply('{"topics": ["Python", "Pandas"]}');
        $this->call('POST', '/api/ai/notes-to-graph', ['notes' => 'Python']);
        $prompt = $this->llm->calls[0]['messages'][1]['content'];
        $this->assertStringContainsString('learning roadmap', $prompt);
        $this->assertStringContainsString('"Python"', $prompt);
    }

    // ── Endpoint: notes → draft ──────────────────────────────────────────

    public function testNotesToGraphEndpointReturnsAnnotatedDraft(): void
    {
        $this->graph->seed('JavaScript')->set('JavaScript', ['status' => 'mastered']);
        $this->llm->willReply('{"topics": [{"name": "JavaScript"}, {"name": "React", "difficulty": 3}],
                               "relations": [{"from": "JavaScript", "to": "React", "type": "PREREQUISITE_OF"}]}');

        $res = $this->call('POST', '/api/ai/notes-to-graph', ['notes' => self::NOTES]);

        $this->assertSame(200, $res->status);
        [$js, $react] = $res->data['topics'];
        $this->assertSame('t1', $js['existingId']);
        $this->assertSame('mastered', $js['status']);
        $this->assertNull($react['existingId']);
        $this->assertCount(1, $res->data['relations']);

        // The prompt asks for JSON, includes the notes, and lists existing topics.
        $this->assertTrue($this->llm->calls[0]['json']);
        $this->assertStringContainsString('JavaScript', $this->llm->lastSystemPrompt());
        $this->assertStringContainsString(self::NOTES, $this->llm->calls[0]['messages'][1]['content']);
        $this->assertCount(1, $this->graph->graph()['topics'], 'Nothing is saved by the preview');
    }

    public function testNotesToGraphErrors(): void
    {
        $this->assertSame(400, $this->call('POST', '/api/ai/notes-to-graph', ['notes' => ' '])->status);
        $this->assertSame(400, $this->call('POST', '/api/ai/notes-to-graph', ['notes' => ['x']])->status);

        $this->llm->willReply('{"topics": []}');
        $this->assertSame(422, $this->call('POST', '/api/ai/notes-to-graph', ['notes' => self::NOTES])->status);
    }

    // ── Endpoint: import ─────────────────────────────────────────────────

    public function testImportCreatesNewTopicsReusesExistingAndConnects(): void
    {
        $this->graph->seed('JavaScript');

        $res = $this->call('POST', '/api/graph/import', [
            'topics' => [
                ['name' => 'javascript'],
                ['name' => 'React', 'category' => 'Frontend', 'difficulty' => 3, 'description' => 'UI library'],
                ['name' => 'JSX'],
            ],
            'relations' => [
                ['from' => 'JavaScript', 'to' => 'React', 'type' => 'PREREQUISITE_OF'],
                ['from' => 'react', 'to' => 'JSX', 'type' => 'uses'],
            ],
        ]);

        $this->assertSame(201, $res->status);
        $this->assertSame(['React', 'JSX'], array_column($res->data['created'], 'name'));
        $this->assertSame(['JavaScript'], array_column($res->data['reused'], 'name'));
        $this->assertSame([
            ['from' => 'JavaScript', 'to' => 'React', 'type' => 'PREREQUISITE_OF'],
            ['from' => 'React', 'to' => 'JSX', 'type' => 'USES'],
        ], $res->data['connected']);
        $this->assertSame([], $res->data['skipped']);

        $react = $this->graph->findByName('React');
        $this->assertSame('Frontend', $react['category']);
        $this->assertSame(3, $react['difficulty']);
        $this->assertCount(3, $this->graph->graph()['topics']);
        $this->assertCount(2, $this->graph->graph()['relations']);
    }

    public function testImportSkipsLoopsAndUnknownTopicsButKeepsTheRest(): void
    {
        $this->graph->seed('HTML', 'CSS')->link('HTML', 'CSS');

        $res = $this->call('POST', '/api/graph/import', [
            'topics'    => [['name' => 'Sass']],
            'relations' => [
                ['from' => 'CSS', 'to' => 'Sass', 'type' => 'PREREQUISITE_OF'],
                ['from' => 'CSS', 'to' => 'HTML', 'type' => 'PREREQUISITE_OF'],  // loop
                ['from' => 'Sass', 'to' => 'Nowhere', 'type' => 'USES'],         // unknown
                ['from' => 'Sass', 'to' => 'CSS', 'type' => 'BAD'],              // bad type
            ],
        ]);

        $this->assertSame(201, $res->status);
        $this->assertCount(1, $res->data['connected']);
        $this->assertCount(3, $res->data['skipped']);
        $this->assertStringContainsString('loop', $res->data['skipped'][0]['reason']);
        $this->assertSame('Topic not found', $res->data['skipped'][1]['reason']);
    }

    public function testImportValidatesBeforeWritingAnything(): void
    {
        $this->assertSame(400, $this->call('POST', '/api/graph/import', ['topics' => []])->status);
        $this->assertSame(400, $this->call('POST', '/api/graph/import', ['topics' => 'React'])->status);

        $res = $this->call('POST', '/api/graph/import', [
            'topics' => [['name' => 'Good'], ['name' => 'Bad', 'difficulty' => 9]],
        ]);
        $this->assertSame(400, $res->status);
        $this->assertCount(0, $this->graph->graph()['topics'], 'No partial import');

        $tooMany = array_map(fn ($i) => ['name' => "T$i"], range(1, 51));
        $this->assertSame(400, $this->call('POST', '/api/graph/import', ['topics' => $tooMany])->status);
    }
}
