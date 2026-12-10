<?php
declare(strict_types=1);

namespace App\Tests\Http;

use App\Http\Request;
use App\Http\TaskRunner;
use Generator;
use PHPUnit\Framework\TestCase;

final class TaskRunnerTest extends TestCase
{
    /** @var list<list<?string>> URLs of each batch the runner fetched */
    private array $batches = [];

    public function testRequestsOfAllTasksInOneRoundGoOutTogether(): void
    {
        $results = $this->runner()->runAll([
            'a' => $this->twoRounds('a'),
            'b' => $this->twoRounds('b'),
        ]);

        self::assertSame(['a' => 'a1+a2+a3', 'b' => 'b1+b2+b3'], $results);
        self::assertSame([['a1', 'a2', 'b1', 'b2'], ['a3', 'b3']], $this->batches);
    }

    public function testResultsKeepTheCallersOrderWhateverFinishesFirst(): void
    {
        $results = $this->runner()->runAll(['slow' => $this->twoRounds('s'), 'none' => $this->noRequests()]);

        self::assertSame(['slow', 'none'], array_keys($results));
        self::assertSame('nothing to fetch', $results['none']);
    }

    public function testNestedTasksJoinTheSameRounds(): void
    {
        $outer = (function (): Generator {
            [$x] = yield [new Request('x')];
            $inner = yield from $this->twoRounds('i');
            return "$x then $inner";
        })();

        self::assertSame('x then i1+i2+i3', $this->runner()->runAll(['outer' => $outer, 'other' => $this->twoRounds('o')])['outer']);
        self::assertSame([['x', 'o1', 'o2'], ['i1', 'i2', 'o3'], ['i3']], $this->batches);
    }

    public function testNullRequestsAreAnsweredWithNullWithoutFetching(): void
    {
        $task = (function (): Generator {
            [$a, $b] = yield [null, new Request('b')];
            return [$a, $b];
        })();

        self::assertSame([null, 'b'], $this->runner()->run($task));
    }

    private function runner(): TaskRunner
    {
        return new TaskRunner(function (array $requests): array {
            $this->batches[] = array_values(array_map(fn(?Request $r) => $r?->url, array_filter($requests)));
            return array_map(fn(?Request $r) => $r?->url, $requests); // answer each request with its URL
        });
    }

    private function twoRounds(string $name): Generator
    {
        [$first, $second] = yield [new Request("{$name}1"), new Request("{$name}2")];
        [$third] = yield [new Request("{$name}3")];
        return "$first+$second+$third";
    }

    private function noRequests(): Generator
    {
        return 'nothing to fetch';
        yield; // @phpstan-ignore deadCode.unreachable (makes this a generator)
    }
}
