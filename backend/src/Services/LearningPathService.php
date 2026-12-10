<?php
declare(strict_types=1);

namespace GraphMind\Services;

use GraphMind\Domain\TopicStatus;
use GraphMind\Exceptions\HttpException;
use GraphMind\Repositories\GraphRepository;

/**
 * Builds a learning plan for a target topic: every prerequisite, in an order where
 * each topic comes after everything it requires (a topological sort, Kahn's algorithm).
 */
final class LearningPathService
{
    public function __construct(private readonly GraphRepository $graph)
    {
    }

    /**
     * @return array{
     *   target: array,
     *   steps: list<array{topic: array, requires: list<string>, ready: bool}>,
     *   total: int, mastered: int
     * }
     */
    public function planFor(string $topicId): array
    {
        $tree = $this->graph->prerequisiteTree($topicId);
        if ($tree === []) {
            throw HttpException::notFound('Topic not found');
        }

        $ordered = self::topologicalOrder($tree);

        // A step is "ready" when everything it requires is mastered.
        $statusById = [];
        foreach ($tree as $node) {
            $statusById[$node['topic']['id']] = $node['topic']['status'];
        }
        $mastered = TopicStatus::MASTERED->value;

        $steps = array_map(function (array $node) use ($statusById, $mastered) {
            $ready = true;
            foreach ($node['requires'] as $reqId) {
                $ready = $ready && ($statusById[$reqId] ?? null) === $mastered;
            }
            return $node + ['ready' => $ready];
        }, $ordered);

        $target = current(array_filter($tree, fn ($n) => $n['topic']['id'] === $topicId))['topic'];

        return [
            'target'   => $target,
            'steps'    => $steps,
            'total'    => count($steps),
            'mastered' => count(array_filter($steps, fn ($s) => $s['topic']['status'] === $mastered)),
        ];
    }

    /**
     * Kahn's algorithm. Among topics that are available at the same time, easier ones
     * (lower difficulty) come first, then alphabetical — so the order is stable.
     *
     * @param list<array{topic: array, requires: list<string>}> $nodes
     * @return list<array{topic: array, requires: list<string>}>
     * @throws HttpException 422 if the prerequisites form a loop
     */
    public static function topologicalOrder(array $nodes): array
    {
        $byId       = [];
        $remaining  = [];   // id => number of prerequisites not placed yet
        $dependents = [];   // id => ids that require it

        foreach ($nodes as $node) {
            $id = $node['topic']['id'];
            $byId[$id] = $node;
            $remaining[$id] = 0;
        }
        foreach ($nodes as $node) {
            foreach ($node['requires'] as $req) {
                if (isset($byId[$req])) {
                    $remaining[$node['topic']['id']]++;
                    $dependents[$req][] = $node['topic']['id'];
                }
            }
        }

        $available = array_keys(array_filter($remaining, fn ($n) => $n === 0));
        $ordered   = [];

        while ($available !== []) {
            usort($available, fn ($a, $b) => self::compare($byId[$a]['topic'], $byId[$b]['topic']));
            $id = array_shift($available);
            $ordered[] = $byId[$id];

            foreach ($dependents[$id] ?? [] as $dep) {
                if (--$remaining[$dep] === 0) {
                    $available[] = $dep;
                }
            }
        }

        if (count($ordered) !== count($nodes)) {
            $stuck = array_map(fn ($id) => $byId[$id]['topic']['name'], array_keys(array_filter($remaining, fn ($n) => $n > 0)));
            sort($stuck);
            throw new HttpException('These prerequisites form a loop: ' . implode(', ', $stuck), 422);
        }
        return $ordered;
    }

    private static function compare(array $a, array $b): int
    {
        return [($a['difficulty'] ?? 3), mb_strtolower($a['name'])]
           <=> [($b['difficulty'] ?? 3), mb_strtolower($b['name'])];
    }
}
