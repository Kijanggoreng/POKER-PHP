<?php
declare(strict_types=1);

require dirname(__DIR__) . '/config/bootstrap.php';

use App\Game\Game;
use App\Poker\Deck;
use App\Poker\HandEvaluator as H;
use App\Poker\SidePots;

$fail = 0;
$count = 0;
function check(bool $ok, string $msg): void
{
    global $fail, $count;
    $count++;
    if (!$ok) {
        $fail++;
        echo "FAIL: $msg\n";
    }
}
/** "As Kh" => card ids */
function c(string $s): array
{
    $r = ['2' => 2, '3' => 3, '4' => 4, '5' => 5, '6' => 6, '7' => 7, '8' => 8, '9' => 9, 'T' => 10, 'J' => 11, 'Q' => 12, 'K' => 13, 'A' => 14];
    $su = ['s' => 0, 'h' => 1, 'd' => 2, 'c' => 3];
    $o = [];
    foreach (explode(' ', $s) as $t) {
        $o[] = $su[$t[1]] * 13 + $r[$t[0]] - 2;
    }
    return $o;
}
function sc(string $s): int
{
    return H::score(c($s));
}

// --- hand ranking order
check(H::name(sc('As Ks Qs Js Ts 2d 3c')) === 'Royal Flush', 'royal flush');
check(H::name(sc('9s 8s 7s 6s 5s Ad Ac')) === 'Straight Flush', 'straight flush');
check(H::name(sc('As 2s 3s 4s 5s Kd Kc')) === 'Straight Flush', 'steel wheel is a straight flush');
check(H::name(sc('9s 9h 9d 9c 2s 3d 4c')) === 'Four of a Kind', 'quads');
check(H::name(sc('9s 9h 9d 4c 4s 3d 2c')) === 'Full House', 'full house');
check(H::name(sc('9s 9h 9d 4c 4s 4d 2c')) === 'Full House', 'two trips = full house');
check(H::name(sc('As 9s 7s 4s 2s Kd Kc')) === 'Flush', 'flush');
check(H::name(sc('As 2d 3c 4h 5s Kd 9c')) === 'Straight', 'wheel straight');
check(H::name(sc('9s 9h 9d 4c 5s Kd 2c')) === 'Three of a Kind', 'trips');
check(H::name(sc('9s 9h 4d 4c 5s Kd 2c')) === 'Two Pair', 'two pair');
check(H::name(sc('9s 9h 4d 3c 5s Kd 2c')) === 'One Pair', 'pair');
check(H::name(sc('As Th 4d 3c 8s Kd 2c')) === 'High Card', 'high card');
$order = ['2s 3d 5c 7h 9s Jd Kc', '9s 9h 4d 3c 5s Kd 2c', '9s 9h 4d 4c 5s Kd 2c', '9s 9h 9d 4c 5s Kd 2c', '5s 6d 7c 8h 9s Kd Ac',
    'As 9s 7s 4s 2s Kd Kc', '9s 9h 9d 4c 4s 3d 2c', '9s 9h 9d 9c 2s 3d 4c', '9s 8s 7s 6s 5s Ad Ac'];
for ($i = 1; $i < count($order); $i++) {
    check(sc($order[$i]) > sc($order[$i - 1]), "category order $i");
}
// --- kickers and ties
check(sc('As Ah Kd 7c 5s 3d 2c') > sc('As Ah Qd 7c 5s 3d 2c'), 'pair kicker');
check(sc('As Ks Qd Jc 9s 3d 2c') > sc('As Ks Qd Jc 8s 3d 2c'), 'high card fifth kicker');
check(sc('As Ah Kd Kc 5s 3d 2c') > sc('As Ah Qd Qc 5s 3d 2c'), 'two pair rank');
check(sc('As Ah Kd Kc Qs 3d 2c') === sc('As Ah Kd Kc Qd 3s 2h'), 'ties are equal');
check(sc('Ts 9d 8c 7h 6s 2d 3c') > sc('9s 8d 7c 6h 5s 2d 3c'), 'higher straight wins');
check(H::name(sc('6s 5d 4c 3h 2s Ad Kc')) === 'Straight', 'six-high straight');
check(sc('Ad 2s 3c 4h 5s 9d Kc') < sc('2s 3c 4h 5s 6d 9d Kc'), 'wheel loses to six-high');
check(count(H::bestFive(c('As Ah Kd Kc 5s 3d 2c'))) === 5, 'bestFive size');

// --- deck
$d = new Deck();
$d->shuffle();
$seen = [];
for ($i = 0; $i < 52; $i++) {
    $seen[$d->deal()] = true;
}
check(count($seen) === 52 && $d->count() === 0, 'deck deals 52 unique cards');
$threw = false;
try {
    $d->deal();
} catch (\RuntimeException $e) {
    $threw = true;
}
check($threw, 'empty deck throws');

// --- side pots
$p = SidePots::build([0 => 100, 1 => 300, 2 => 300, 3 => 50], [3 => true]);
check(count($p) === 2 && $p[0]['amount'] === 350 && $p[1]['amount'] === 400, 'side pot amounts');
check($p[0]['eligible'] === [0, 1, 2] && $p[1]['eligible'] === [1, 2], 'side pot eligibility');
$p = SidePots::build([0 => 50, 1 => 200, 2 => 500], []);
check(array_sum(array_column($p, 'amount')) === 750 && count($p) === 3 && $p[2]['eligible'] === [2], 'three-level pots, uncalled bet returned');

// --- percentile / board analysis
use App\Poker\StartingHand as SH;
use App\Poker\Board;
check(SH::percentile(...c('As Ah')) < 0.01, 'AA is the top percentile');
check(SH::percentile(...c('7s 2h')) > 0.9, '72o is near the bottom');
check(SH::percentile(...c('Ks Qs')) < SH::percentile(...c('Kh Qd')), 'suited beats offsuit');
$o = Board::outs(c('As Ks'), c('2s 7s 9d'));
check($o['flushOuts'] === 9 && $o['draw'] === 'flush', 'flush draw has 9 outs');
$o = Board::outs(c('9s 8h'), c('7d 6c Kd'));
check($o['straightOuts'] === 8 && $o['draw'] === 'oesd', 'open-ended straight draw has 8 outs');
check(Board::handClass(c('As Ah'), c('2c 7d 9h')) === 2, 'overpair is a good pair');
check(Board::handClass(c('7s 2h'), c('Kc Qd 9h')) === 0, 'air is air');
check(H::describe(sc('Ks Kh 4d 4c 5s 3d 2c')) === 'Two Pair, Kings and Fours', 'describe two pair');

// --- full simulated games: every seat played by bots, 2-9 players, mixed levels, blind clock
$chars = \App\AI\Profiles::keys();
for ($level = 1; $level <= 10; $level++) {
    $hands = $level >= 10 ? 12 : ($level >= 7 ? 25 : 80);
    $n = 2 + ($level % 8);                               // 2..9 seats, varies per level
    $opps = [];
    for ($i = 0; $i < $n - 1; $i++) {
        $opps[] = ['char' => $i % 3 === 0 ? 'random' : $chars[($i + $level) % count($chars)], 'level' => $i % 4 === 0 ? 1 + ($i + $level) % 9 : null];
    }
    $g = new Game(10, 20, $level, ['autoplay' => true, 'opponents' => $opps, 'blindEvery' => $level % 2 ? 5 : 0]);
    for ($h = 0; $h < $hands && !$g->gameOver; $h++) {
        $g->startHand();
        check($g->handOver, "level $level hand $h finished");
        $sum = 0;
        $cards = $g->board;
        foreach ($g->players as $pl) {
            $sum += $pl['chips'];
            check($pl['chips'] >= 0, 'no negative stacks');
            if (!$pl['out']) {
                $cards = array_merge($cards, $pl['hole']);
            }
        }
        check($sum === 1000 * $n, "level $level chips conserved (got $sum, expected " . 1000 * $n . ')');
        check(count($cards) === count(array_unique($cards)), 'no duplicate cards in a hand');
    }
    check($g->botErrors === 0, "level $level bots raised no errors: " . $g->lastBotError);
    check(\App\AI\Bot::$errors === 0, "level $level solver raised no errors: " . \App\AI\Bot::$lastError);
}
echo $fail === 0 ? "ALL $count CHECKS PASSED\n" : "$fail of $count CHECKS FAILED\n";
exit($fail === 0 ? 0 : 1);
