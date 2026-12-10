<?php
declare(strict_types=1);

namespace GraphMind\Tests\Unit;

use GraphMind\Exceptions\HttpException;
use GraphMind\Services\TopicService;
use GraphMind\Tests\Support\InMemoryGraphRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TopicServiceTest extends TestCase
{
    private InMemoryGraphRepository $graph;
    private TopicService $service;

    protected function setUp(): void
    {
        $this->graph   = new InMemoryGraphRepository();
        $this->service = new TopicService($this->graph);
    }

    private function assertHttpError(int $status, callable $fn): void
    {
        try {
            $fn();
            $this->fail("Expected HTTP $status");
        } catch (HttpException $e) {
            $this->assertSame($status, $e->status(), $e->getMessage());
        }
    }

    // ── Topics ───────────────────────────────────────────────────────────

    public function testAddCleansNameAndStartsAsNotStarted(): void
    {
        $topic = $this->service->add(['name' => "  Node   js \n", 'category' => ' Backend ', 'difficulty' => '3']);

        $this->assertSame('Node js', $topic['name']);
        $this->assertSame('Backend', $topic['category']);
        $this->assertSame(3, $topic['difficulty']);
        $this->assertSame('not_started', $topic['status']);
    }

    public function testAddRejectsDuplicatesIgnoringCase(): void
    {
        $this->service->add(['name' => 'React']);
        $this->assertHttpError(409, fn () => $this->service->add(['name' => 'react']));
    }

    #[DataProvider('invalidNames')]
    public function testAddRejectsInvalidNames(mixed $name): void
    {
        $this->assertHttpError(400, fn () => $this->service->add(['name' => $name]));
    }

    public static function invalidNames(): array
    {
        return [
            'empty'    => [''],
            'spaces'   => ['   '],
            'not text' => [['array']],
            'null'     => [null],
            'too long' => [str_repeat('a', TopicService::MAX_NAME_LENGTH + 1)],
        ];
    }

    public function testUpdateSavesProgressAndNotes(): void
    {
        $this->graph->seed('Vue');
        $updated = $this->service->update('t1', ['status' => 'mastered', 'notes' => ' Finished the course ', 'ignored' => 'x']);

        $this->assertSame('mastered', $updated['status']);
        $this->assertSame('Finished the course', $updated['notes']);
        $this->assertSame('mastered', $this->graph->findById('t1')['status']);
    }

    public function testUpdateEmptyTextClearsTheField(): void
    {
        $this->graph->seed('Vue')->set('Vue', ['category' => 'Frontend']);
        $this->assertNull($this->service->update('t1', ['category' => ''])['category']);
    }

    #[DataProvider('invalidUpdates')]
    public function testUpdateRejectsInvalidValues(array $input): void
    {
        $this->graph->seed('Vue');
        $this->assertHttpError(400, fn () => $this->service->update('t1', $input));
    }

    public static function invalidUpdates(): array
    {
        return [
            'unknown status'   => [['status' => 'done']],
            'difficulty 0'     => [['difficulty' => 0]],
            'difficulty 6'     => [['difficulty' => 6]],
            'difficulty 2.5'   => [['difficulty' => 2.5]],
            'category not txt' => [['category' => ['x']]],
            'notes too long'   => [['notes' => str_repeat('a', TopicService::MAX_NOTES_LENGTH + 1)]],
            'nothing to save'  => [['unknown' => 1]],
        ];
    }

    public function testRenameToAnExistingNameIsRejected(): void
    {
        $this->graph->seed('Vue', 'React');
        $this->assertHttpError(409, fn () => $this->service->update('t2', ['name' => 'VUE']));
    }

    public function testShowIncludesConnections(): void
    {
        $this->graph->seed('JavaScript', 'React')->link('JavaScript', 'React');
        $topic = $this->service->show('t2');

        $this->assertSame('React', $topic['name']);
        $this->assertSame('JavaScript', $topic['connections'][0]['topic']['name']);
        $this->assertSame('in', $topic['connections'][0]['direction']);
    }

    public function testDeleteRemovesTopicAndItsConnections(): void
    {
        $this->graph->seed('JavaScript', 'React')->link('JavaScript', 'React');
        $this->service->delete('t2');

        $this->assertSame([], $this->graph->graph()['relations']);
        $this->assertHttpError(404, fn () => $this->service->delete('t2'));
    }

    public function testIdsAreValidated(): void
    {
        $this->assertHttpError(400, fn () => $this->service->show("t1' OR 1=1"));
        $this->assertHttpError(404, fn () => $this->service->show('t999'));
    }

    // ── Relations ────────────────────────────────────────────────────────

    public function testConnectWithType(): void
    {
        $this->graph->seed('JavaScript', 'React');
        $result = $this->service->connect('t1', 't2', 'prerequisite_of');

        $this->assertSame('PREREQUISITE_OF', $result['type']);
        $this->assertSame([['from' => 't1', 'to' => 't2', 'type' => 'PREREQUISITE_OF']], $this->graph->graph()['relations']);
    }

    public function testConnectRejectsUnknownTypeAndSelfLinks(): void
    {
        $this->graph->seed('JavaScript', 'React');
        $this->assertHttpError(400, fn () => $this->service->connect('t1', 't2', 'LIKES'));
        $this->assertHttpError(400, fn () => $this->service->connect('t1', 't1', 'RELATED_TO'));
        $this->assertHttpError(404, fn () => $this->service->connect('t1', 't9', 'RELATED_TO'));
    }

    public function testConnectRejectsPrerequisiteLoops(): void
    {
        $this->graph->seed('HTML', 'CSS', 'Tailwind')
            ->link('HTML', 'CSS')
            ->link('CSS', 'Tailwind');

        // Tailwind -> HTML would make HTML -> CSS -> Tailwind -> HTML
        $this->assertHttpError(422, fn () => $this->service->connect('t3', 't1', 'PREREQUISITE_OF'));
        // Other types are allowed in any direction.
        $this->service->connect('t3', 't1', 'RELATED_TO');
        $this->assertCount(3, $this->graph->graph()['relations']);
    }

    public function testSymmetricRelationIsNotDuplicatedInReverse(): void
    {
        $this->graph->seed('Vue', 'React')->link('Vue', 'React', 'ALTERNATIVE_TO');
        $this->service->connect('t2', 't1', 'ALTERNATIVE_TO');

        $this->assertCount(1, $this->graph->graph()['relations']);
    }

    public function testDisconnect(): void
    {
        $this->graph->seed('Vue', 'React')->link('Vue', 'React', 'ALTERNATIVE_TO');
        $this->service->disconnect('t1', 't2', 'ALTERNATIVE_TO');

        $this->assertSame([], $this->graph->graph()['relations']);
        $this->assertHttpError(404, fn () => $this->service->disconnect('t1', 't2', 'ALTERNATIVE_TO'));
    }

    // ── Recommendations & AI context ─────────────────────────────────────

    public function testRecommendPutsUnlockedTopicsFirstAndSkipsMastered(): void
    {
        $this->graph->seed('JavaScript', 'React', 'Vue', 'TypeScript', 'HTML', 'Svelte')
            ->link('JavaScript', 'React')
            ->link('JavaScript', 'Vue')
            ->link('JavaScript', 'TypeScript')
            ->link('HTML', 'JavaScript')                 // incoming prerequisite: not a "next" topic
            ->link('Svelte', 'JavaScript', 'USES')
            ->set('Vue', ['status' => 'mastered']);

        $recs = $this->service->recommend('t1');

        $this->assertSame(['React', 'TypeScript', 'Svelte'], array_map(fn ($r) => $r['topic']['name'], $recs));
        $this->assertSame('unlocked by JavaScript', $recs[0]['reason']);
        $this->assertSame('uses JavaScript', $recs[2]['reason']);
    }

    public function testContextForDescribesTypedConnectionsAndProgress(): void
    {
        $this->graph->seed('JavaScript', 'Vue', 'Pinia')
            ->link('JavaScript', 'Vue')
            ->link('Vue', 'Pinia')
            ->set('JavaScript', ['status' => 'mastered'])
            ->set('Vue', ['status' => 'learning']);

        $context = $this->service->contextFor('vue');

        $this->assertStringContainsString('status: learning', $context);
        $this->assertStringContainsString('JavaScript must be learned before Vue (JavaScript: mastered)', $context);
        $this->assertStringContainsString('Vue must be learned before Pinia', $context);
        $this->assertStringContainsString('not in the user', $this->service->contextFor('Rust'));
    }
}
