<?php
declare(strict_types=1);

// Offline checks of runTasks: null requests never reach ČÚZK, so the round logic runs without network.
// Run: php -d zend.assertions=1 backend/tests/tasks_test.php
require __DIR__ . '/../src/ruian.php';

function twoRounds(string $name): Generator
{
    [$a, $b] = yield [null, null];
    assert($a === null && $b === null);
    [$c] = yield [null];
    assert($c === null);
    return "$name done";
}

function noCalls(): Generator
{
    if (true) {
        return 'early';
    }
    yield [];
}

function nested(): Generator
{
    $inner = yield from twoRounds('inner');
    return "outer of $inner";
}

assert(runTasks(['x' => twoRounds('x'), 'y' => noCalls(), 'z' => nested()]) === [
    'y' => 'early', 'x' => 'x done', 'z' => 'outer of inner done',
]);
assert(run(noCalls()) === 'early');
assert(fetchAll(['a' => null, 'b' => null]) === ['a' => null, 'b' => null]);
assert(fetchAll([]) === []);
assert(namesQuery(4, [0, null]) === null);
assert(namesOf(['features' => [['attributes' => ['kod' => 7, 'nazev' => 'Ondříčkova']]]]) === [7 => 'Ondříčkova']);

echo "OK\n";
