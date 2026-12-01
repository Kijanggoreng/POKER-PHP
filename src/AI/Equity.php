<?php
declare(strict_types=1);

namespace App\AI;

use App\Poker\Board;
use App\Poker\HandEvaluator;
use App\Poker\StartingHand;

/** Monte Carlo equity. Uses only information the caller is allowed to know. */
final class Equity
{
    /**
     * @param int[] $hole
     * @param int[] $board
     * @param array<int,array{pct:float,acc:?array}> $ranges per-opponent range: pct = starting-hand percentile cutoff (1 = any),
     *        acc = acceptance probability per board hand-class (0..3) modelling postflop aggression, or null
     * @param int $deadlineMs stop early (after at least 80 sims) once this many ms have elapsed; 0 = no limit
     */
    public static function estimate(array $hole, array $board, int $nOpp, int $sims, array $ranges = [], int $deadlineMs = 0): float
    {
        if ($nOpp < 1) {
            return 1.0;
        }
        $known = array_flip(array_merge($hole, $board));
        $pool = [];
        for ($i = 0; $i < 52; $i++) {
            if (!isset($known[$i])) {
                $pool[] = $i;
            }
        }
        $needBoard = 5 - count($board);
        $share = 0.0;
        $done = 0;
        $t0 = microtime(true);
        $hasBoard = count($board) >= 3;

        for ($s = 0; $s < $sims; $s++) {
            if ($deadlineMs > 0 && $s >= 80 && ($s & 31) === 0 && (microtime(true) - $t0) * 1000 > $deadlineMs) {
                break;
            }
            $p = $pool;
            $k = count($p);
            $opps = [];
            for ($o = 0; $o < $nOpp; $o++) {
                $rg = $ranges[$o] ?? null;
                $filter = $rg !== null && ($rg['pct'] < 1.0 || ($hasBoard && $rg['acc'] !== null));
                $tries = $filter ? 10 : 1;
                $i = 0;
                $j = 1;
                for ($t = 0; $t < $tries; $t++) {
                    $i = mt_rand(0, $k - 1);
                    do {
                        $j = mt_rand(0, $k - 1);
                    } while ($j === $i);
                    if (!$filter) {
                        break;
                    }
                    $ok = $rg['pct'] >= 1.0 || StartingHand::percentile($p[$i], $p[$j]) <= $rg['pct'];
                    if ($ok && $hasBoard && $rg['acc'] !== null) {
                        $cl = Board::handClass([$p[$i], $p[$j]], $board);
                        $ok = (mt_rand() / mt_getrandmax()) <= $rg['acc'][$cl];
                    }
                    if ($ok) {
                        break;
                    }
                }
                $opps[] = [$p[$i], $p[$j]];
                $hi = max($i, $j);
                $lo = min($i, $j);
                $p[$hi] = $p[$k - 1];
                $k--;
                $p[$lo] = $p[$k - 1];
                $k--;
            }
            $full = $board;
            for ($b = 0; $b < $needBoard; $b++) {
                $i = mt_rand(0, $k - 1);
                $full[] = $p[$i];
                $p[$i] = $p[$k - 1];
                $k--;
            }
            $mine = HandEvaluator::score(array_merge($hole, $full));
            $lost = false;
            $ties = 0;
            foreach ($opps as $oh) {
                $os = HandEvaluator::score(array_merge($oh, $full));
                if ($os > $mine) {
                    $lost = true;
                    break;
                }
                if ($os === $mine) {
                    $ties++;
                }
            }
            if (!$lost) {
                $share += 1.0 / ($ties + 1);
            }
            $done++;
        }
        return $done > 0 ? $share / $done : 0.5;
    }
}
