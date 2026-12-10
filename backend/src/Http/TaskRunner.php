<?php
declare(strict_types=1);

namespace App\Http;

use Generator;

/**
 * Runs several multi-step lookups side by side. A task is a generator: it yields a list of requests and gets back
 * their answers in the same order, as many rounds as it needs, and finally returns its result. What all tasks yield
 * in one round is fetched together, so independent lookups do not wait for each other.
 *
 *     function buildings(): Generator {
 *         [$found] = yield [$buildingsRequest];
 *         [$addresses, $streets] = yield [$addressesRequest, $streetsRequest];
 *         return ...;
 *     }
 */
final readonly class TaskRunner
{
    /** @param \Closure(array<array-key, ?Request>): array<array-key, mixed> $fetchAll answers under the same keys */
    public function __construct(private \Closure $fetchAll)
    {
    }

    /**
     * @param array<array-key, Generator> $tasks
     * @return array<array-key, mixed> each task's result, keys kept
     */
    public function runAll(array $tasks): array
    {
        $results = array_fill_keys(array_keys($tasks), null); // keeps the callers' order
        while ($tasks) {
            $batch = [];
            foreach ($tasks as $name => $task) {
                if (!$task->valid()) {
                    $results[$name] = $task->getReturn();
                    unset($tasks[$name]);
                    continue;
                }
                foreach ($task->current() as $i => $request) {
                    $batch["$name/$i"] = $request;
                }
            }
            if (!$tasks) {
                break;
            }
            $answers = ($this->fetchAll)($batch);
            foreach ($tasks as $name => $task) {
                $task->send(array_map(fn($i) => $answers["$name/$i"], array_keys($task->current())));
            }
        }
        return $results;
    }

    public function run(Generator $task): mixed
    {
        return $this->runAll([$task])[0];
    }
}
