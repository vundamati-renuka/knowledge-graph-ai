<?php
declare(strict_types=1);

namespace GraphMind\Tests\Unit;

use GraphMind\Exceptions\HttpException;
use GraphMind\Services\LearningPathService;
use GraphMind\Tests\Support\InMemoryGraphRepository;
use PHPUnit\Framework\TestCase;

final class LearningPathServiceTest extends TestCase
{
    private InMemoryGraphRepository $graph;
    private LearningPathService $paths;

    protected function setUp(): void
    {
        $this->graph = new InMemoryGraphRepository();
        $this->paths = new LearningPathService($this->graph);
    }

    private function names(array $plan): array
    {
        return array_map(fn ($s) => $s['topic']['name'], $plan['steps']);
    }

    public function testEveryTopicComesAfterItsPrerequisites(): void
    {
        //  HTML → CSS ──────┐
        //  HTML → JavaScript → React ← (also needs CSS)
        //  Git  (unrelated, must not appear)
        $this->graph->seed('React', 'CSS', 'JavaScript', 'HTML', 'Git')
            ->link('HTML', 'CSS')
            ->link('HTML', 'JavaScript')
            ->link('JavaScript', 'React')
            ->link('CSS', 'React')
            ->set('JavaScript', ['difficulty' => 2])
            ->set('CSS', ['difficulty' => 1]);

        $plan = $this->paths->planFor($this->graph->idOf('React'));

        // CSS before JavaScript because it is easier (difficulty 1 < 2).
        $this->assertSame(['HTML', 'CSS', 'JavaScript', 'React'], $this->names($plan));
        $this->assertSame('React', $plan['target']['name']);
        $this->assertSame(4, $plan['total']);
    }

    public function testDiamondPrerequisiteAppearsOnce(): void
    {
        $this->graph->seed('A', 'B', 'C', 'D')
            ->link('A', 'B')->link('A', 'C')->link('B', 'D')->link('C', 'D');

        $this->assertSame(['A', 'B', 'C', 'D'], $this->names($this->paths->planFor($this->graph->idOf('D'))));
    }

    public function testReadyAndMasteredFlags(): void
    {
        $this->graph->seed('HTML', 'CSS', 'Tailwind')
            ->link('HTML', 'CSS')
            ->link('CSS', 'Tailwind')
            ->set('HTML', ['status' => 'mastered']);

        $plan = $this->paths->planFor($this->graph->idOf('Tailwind'));

        $this->assertSame(1, $plan['mastered']);
        $this->assertSame([true, true, false], array_column($plan['steps'], 'ready'));
        //                 HTML  CSS   Tailwind (CSS not mastered yet)
    }

    public function testTopicWithoutPrerequisitesIsItsOwnPath(): void
    {
        $this->graph->seed('Git');
        $this->assertSame(['Git'], $this->names($this->paths->planFor('t1')));
    }

    public function testOnlyPrerequisiteLinksCount(): void
    {
        $this->graph->seed('Vue', 'React', 'Vite')
            ->link('Vue', 'React', 'ALTERNATIVE_TO')
            ->link('Vue', 'Vite', 'USES');

        $this->assertSame(['React'], $this->names($this->paths->planFor($this->graph->idOf('React'))));
    }

    public function testUnknownTopicIs404(): void
    {
        $this->expectExceptionObject(HttpException::notFound('Topic not found'));
        $this->paths->planFor('t42');
    }

    public function testLoopsAreReportedClearly(): void
    {
        $nodes = [
            ['topic' => ['id' => 'a', 'name' => 'A', 'difficulty' => null], 'requires' => ['b']],
            ['topic' => ['id' => 'b', 'name' => 'B', 'difficulty' => null], 'requires' => ['a']],
            ['topic' => ['id' => 'c', 'name' => 'C', 'difficulty' => null], 'requires' => []],
        ];

        try {
            LearningPathService::topologicalOrder($nodes);
            $this->fail('Expected a loop error');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->status());
            $this->assertStringContainsString('A, B', $e->getMessage());
        }
    }
}
