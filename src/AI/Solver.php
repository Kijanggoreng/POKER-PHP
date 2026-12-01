<?php
declare(strict_types=1);

namespace App\AI;

use App\Poker\HandEvaluator;
use App\Poker\StartingHand;

/**
 * Level-10 postflop engine ("no mercy"). It only ever uses public information plus the bot's own cards: it never reads
 * hidden hole cards or the deck order.
 *
 *  1. Bayesian range tracking. Every opponent starts with every possible two-card combo. Each public action multiplies a
 *     combo's weight by the likelihood that a rational player holds it when acting that way (hand strength on that
 *     street's board, bet size, position, draws). After the last action we hold a probability for every combo.
 *  2. Equity against those weighted ranges: exact on the river heads-up, importance-sampled Monte Carlo otherwise.
 *  3. Expected-value maximisation over fold / call / check / several raise sizes. Fold equity comes from the opponent's
 *     calling range (minimum defence frequency blended with their observed fold rate); equity when called is measured
 *     against only that calling range.
 * The result is deterministic apart from sampling noise: the highest-EV action wins, with no personality and no mistakes.
 */
final class Solver
{
    private static function sig(float $x): float
    {
        return 1.0 / (1.0 + exp(-max(-30.0, min(30.0, $x))));
    }

    /** First index whose cumulative weight is >= $r. */
    private static function bsearch(array $cum, float $r): int
    {
        $lo = 0;
        $hi = count($cum) - 1;
        while ($lo < $hi) {
            $mid = ($lo + $hi) >> 1;
            if ($cum[$mid] >= $r) {
                $hi = $mid;
            } else {
                $lo = $mid + 1;
            }
        }
        return $lo;
    }

    /** Number of elements strictly below $x in a sorted array, and number equal to it. @return array{0:int,1:int} */
    private static function rankIn(array $sorted, int $x): array
    {
        $n = count($sorted);
        $lo = 0;
        $hi = $n;
        while ($lo < $hi) {
            $m = ($lo + $hi) >> 1;
            if ($sorted[$m] < $x) {
                $lo = $m + 1;
            } else {
                $hi = $m;
            }
        }
        $lower = $lo;
        $hi = $n;
        while ($lo < $hi) {
            $m = ($lo + $hi) >> 1;
            if ($sorted[$m] <= $x) {
                $lo = $m + 1;
            } else {
                $hi = $m;
            }
        }
        return [$lower, $lo - $lower];
    }

    /** Small bonus for flush / straight draws so drawing hands are not mistaken for air. */
    private static function drawBonus(int $a, int $b, array $bs): float
    {
        $cnt = [0, 0, 0, 0];
        $mask = 0;
        foreach ([$a, $b] as $c) {
            $cnt[intdiv($c, 13)]++;
            $mask |= 1 << ($c % 13 + 2);
        }
        $hs = [intdiv($a, 13), intdiv($b, 13)];
        foreach ($bs as $c) {
            $cnt[intdiv($c, 13)]++;
            $mask |= 1 << ($c % 13 + 2);
        }
        $bonus = 0.0;
        foreach ($hs as $su) {
            if ($cnt[$su] >= 4) {
                $bonus = 0.14;
                break;
            }
        }
        if ($mask & (1 << 14)) {
            $mask |= 2;
        }
        for ($h = 5; $h <= 14; $h++) {
            $bits = $mask & (0x1F << ($h - 4));
            $c = 0;
            for ($x = $bits; $x; $x &= $x - 1) {
                $c++;
            }
            if ($c >= 4) {
                $bonus = max($bonus, 0.10);
                break;
            }
        }
        return $bonus;
    }

    /** @param array<int,float[]> $ws weights per opponent @return float our equity against those ranges */
    private static function mcEquity(array $hole, array $board, array $ca, array $cb, array $ws, int $sims, float $deadline): float
    {
        $cum = [];
        $tot = [];
        foreach ($ws as $o => $w) {
            $acc = 0.0;
            $cu = [];
            foreach ($w as $x) {
                $acc += $x;
                $cu[] = $acc;
            }
            if ($acc <= 0.0) {
                return 0.5;
            }
            $cum[$o] = $cu;
            $tot[$o] = $acc;
        }
        $dead = array_flip(array_merge($hole, $board));
        $deck = [];
        for ($i = 0; $i < 52; $i++) {
            if (!isset($dead[$i])) {
                $deck[] = $i;
            }
        }
        $nd = count($deck);
        $need = 5 - count($board);
        $share = 0.0;
        $done = 0;
        for ($s = 0; $s < $sims; $s++) {
            if ($s >= 100 && ($s & 31) === 0 && microtime(true) > $deadline) {
                break;
            }
            $full = $board;
            $used = [];
            for ($b = 0; $b < $need; $b++) {
                do {
                    $c = $deck[mt_rand(0, $nd - 1)];
                } while (isset($used[$c]));
                $used[$c] = true;
                $full[] = $c;
            }
            $heroSc = HandEvaluator::score(array_merge($hole, $full));
            $lost = false;
            $ties = 0;
            $ok = true;
            foreach ($cum as $o => $cu) {
                $tries = 0;
                do {
                    $r = (mt_rand() / mt_getrandmax()) * $tot[$o];
                    $idx = self::bsearch($cu, $r);
                    $x = $ca[$idx];
                    $y = $cb[$idx];
                    $tries++;
                } while ((isset($used[$x]) || isset($used[$y])) && $tries < 8);
                if (isset($used[$x]) || isset($used[$y])) {
                    $ok = false;
                    break;
                }
                $used[$x] = true;
                $used[$y] = true;
                $os = HandEvaluator::score(array_merge([$x, $y], $full));
                if ($os > $heroSc) {
                    $lost = true;
                } elseif ($os === $heroSc) {
                    $ties++;
                }
            }
            if (!$ok) {
                continue;
            }
            $share += $lost ? 0.0 : 1.0 / ($ties + 1);
            $done++;
        }
        return $done > 0 ? $share / $done : 0.5;
    }

    /** Equity vs ranges; exact on the river heads-up using the already computed river scores. */
    private static function equity(array $hole, array $board, int $street, array $ca, array $cb, array $ws, ?array $riverScores, int $heroSc, int $sims, float $deadline): float
    {
        if ($street === 3 && count($ws) === 1 && $riverScores !== null) {
            $w = reset($ws);
            $tot = 0.0;
            $win = 0.0;
            foreach ($w as $i => $wi) {
                if ($wi <= 0.0) {
                    continue;
                }
                $tot += $wi;
                $s = $riverScores[$i];
                $win += $wi * ($heroSc > $s ? 1.0 : ($heroSc === $s ? 0.5 : 0.0));
            }
            return $tot > 0.0 ? $win / $tot : 0.5;
        }
        return self::mcEquity($hole, $board, $ca, $cb, $ws, $sims, $deadline);
    }

    /** Keep only the strongest $mdf share (by weight) of a range, ordered by current strength. */
    private static function topShare(array $w, array $order, float $mdf): array
    {
        $total = array_sum($w);
        $out = array_fill(0, count($w), 0.0);
        $target = $mdf * $total;
        $acc = 0.0;
        foreach ($order as $i) {
            $out[$i] = $w[$i];
            $acc += $w[$i];
            if ($acc >= $target) {
                break;
            }
        }
        return $out;
    }

    /** @return array{type:string,amount?:int,tag:string,ev?:float}|null null = not applicable (preflop) */
    public static function decide(array $v, int $budgetMs = 450): ?array
    {
        $street = $v['street'];
        if ($street < 1) {
            return null;
        }
        $deadline = microtime(true) + $budgetMs / 1000.0;
        $hole = $v['hole'];
        $board = $v['board'];
        $L = $v['legal'];
        $dead = array_flip(array_merge($hole, $board));
        $cards = [];
        for ($i = 0; $i < 52; $i++) {
            if (!isset($dead[$i])) {
                $cards[] = $i;
            }
        }
        $ca = [];
        $cb = [];
        $n = count($cards);
        for ($i = 0; $i < $n - 1; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $ca[] = $cards[$i];
                $cb[] = $cards[$j];
            }
        }
        $C = count($ca);

        // ---- strength of every combo on every street played so far (percentile among all combos + draw bonus)
        $hsb = [];
        $scores = [];
        $len = [1 => 3, 2 => 4, 3 => 5];
        for ($s = 1; $s <= $street; $s++) {
            $bs = array_slice($board, 0, $len[$s]);
            $sc = [];
            for ($i = 0; $i < $C; $i++) {
                $sc[] = HandEvaluator::score(array_merge([$ca[$i], $cb[$i]], $bs));
            }
            $sorted = $sc;
            sort($sorted);
            $h = [];
            for ($i = 0; $i < $C; $i++) {
                [$lower, $equal] = self::rankIn($sorted, $sc[$i]);
                $p = ($lower + 0.5 * $equal) / $C;
                $h[] = min(1.0, $p + ($s < 3 ? self::drawBonus($ca[$i], $cb[$i], $bs) : 0.0));
            }
            $scores[$s] = $sc;
            $hsb[$s] = $h;
        }

        // ---- Bayesian range tracking from the public action history
        $active = [];
        foreach ($v['opps'] as $seat => $o) {
            if (!$o['folded'] && !$o['out']) {
                $active[$seat] = array_fill(0, $C, 1.0);
            }
        }
        if (!$active) {
            return null;
        }
        $pre = null;
        $raisesBefore = 0;
        foreach ($v['acts'] as $act) {
            $seat = $act['seat'];
            if ($act['street'] === 0 && $act['type'] === 'raise') {
                $isThreeBet = $raisesBefore >= 1;
                $raisesBefore++;
            } else {
                $isThreeBet = false;
            }
            if (!isset($active[$seat])) {
                continue;
            }
            $w = &$active[$seat];
            $pos = $v['opps'][$seat]['pos'];
            $type = $act['type'];
            if ($act['street'] === 0) {
                if ($pre === null) {
                    $pre = [];
                    for ($i = 0; $i < $C; $i++) {
                        $pre[] = 1.0 - StartingHand::percentile($ca[$i], $cb[$i]);
                    }
                }
                for ($i = 0; $i < $C; $i++) {
                    $s0 = $pre[$i];
                    if ($type === 'raise') {
                        if ($isThreeBet) {
                            $l = 0.02 + 0.98 * self::sig(($s0 - 0.90) * 30);
                        } else {
                            $t = max(0.35, min(0.75, 0.62 - 0.22 * $pos));
                            $l = 0.03 + 0.97 * self::sig(($s0 - $t) * 14);
                        }
                    } elseif ($type === 'call') {
                        $l = $raisesBefore > 0 ? self::sig(($s0 - 0.45) * 14) * (1 - 0.85 * self::sig(($s0 - 0.93) * 40)) + 0.02
                            : self::sig(($s0 - 0.30) * 10) * (1 - 0.8 * self::sig(($s0 - 0.80) * 14)) + 0.05;
                    } else {
                        $l = 1 - 0.9 * self::sig(($s0 - 0.80) * 14);
                    }
                    $w[$i] *= max(1e-6, $l);
                }
            } else {
                $h = $hsb[$act['street']];
                $r = min(2.0, max(0.2, $act['amt'] / max(1, $act['pot'])));
                $thr = 0.50 + 0.22 * min(1.0, $r) + ($act['to'] > 0 ? 0.12 : 0.0);
                for ($i = 0; $i < $C; $i++) {
                    $x = $h[$i];
                    if ($type === 'raise') {
                        $l = self::sig(($x - $thr) * 14) + 0.12 * self::sig((0.30 - $x) * 12);
                    } elseif ($type === 'call') {
                        $l = self::sig(($x - 0.28) * 9) * (1 - 0.75 * self::sig(($x - 0.92) * 30)) + 0.03;
                    } else {
                        $l = 1 - 0.5 * self::sig(($x - 0.78) * 12);
                    }
                    $w[$i] *= max(1e-6, $l);
                }
            }
            unset($w);
        }

        // ---- equity and EV
        $heroSc = HandEvaluator::score(array_merge($hole, $board));
        $river = $street === 3 ? $scores[3] : null;
        $eq = self::equity($hole, $board, $street, $ca, $cb, $active, $river, $heroSc, 700, $deadline);
        $order = range(0, $C - 1);
        $hcur = $hsb[$street];
        usort($order, fn($a, $b) => $hcur[$b] <=> $hcur[$a]);

        $P = $v['pot'];
        $c = $L['toCall'];
        $S = $v['chips'];
        $R = $v['ip'] ? 0.95 : 0.90;
        $cands = [];
        if ($c > 0) {
            $cands[] = [0.0, ['type' => 'fold', 'tag' => 'fold']];
            $call = min($c, $S);
            $rr = $call >= $S ? 1.0 : $R;
            $cands[] = [$rr * $eq * ($P + $call) - $call, ['type' => 'call', 'tag' => $eq >= 0.5 ? 'value' : 'call']];
        } else {
            $cands[] = [$R * $eq * $P, ['type' => 'check', 'tag' => 'check']];
        }

        if ($L['canRaise']) {
            $base = $c > 0 ? $P + $c : max(1, $P);
            $fracs = [0.33, 0.66, 1.0, 1.5];
            $eff = $v['eff'];
            if ($eff <= 2.5 * max(1, $P)) {
                $fracs[] = 99.0;       // shove candidate
            }
            $seen = [];
            foreach ($fracs as $f) {
                $T = $f >= 99.0 ? $L['raiseMax'] : (int)round($v['currentBet'] + max($v['minRaise'], $f * $base));
                $T = max($L['raiseMin'], min($L['raiseMax'], $T));
                if (isset($seen[$T])) {
                    continue;
                }
                $seen[$T] = true;
                $a = $T - $v['bet'];
                if ($a >= $S) {
                    $a = $S;
                    $T = $L['raiseMax'];
                }
                $b = max(1, $a - $c);
                $ratio = $b / max(1.0, $P + $c);
                $mdf = 1.0 / (1.0 + $ratio);
                $foldAll = 1.0;
                $callRanges = [];
                foreach ($active as $seat => $w) {
                    $fr = 1.0 - $mdf;
                    $st = Bot::rates($v['opps'][$seat]['stats']);
                    if ($st['hands'] >= 15) {
                        $fr = 0.6 * $fr + 0.4 * max(0.1, min(0.9, $st['fold']));
                    }
                    $foldAll *= max(0.0, min(1.0, $fr));
                    $callRanges[$seat] = self::topShare($w, $order, $mdf);
                }
                $eqCalled = self::equity($hole, $board, $street, $ca, $cb, $callRanges, $river, $heroSc, 260, $deadline);
                $rr = $a >= $S ? 1.0 : $R;
                $ev = $foldAll * $P + (1.0 - $foldAll) * ($rr * $eqCalled * ($P + $a + $b) - $a);
                $cands[] = [$ev, ['type' => 'raise', 'amount' => $T, 'tag' => $eqCalled >= 0.5 ? 'value' : 'bluff']];
            }
        }
        $best = $cands[0];
        foreach ($cands as $cand) {
            if ($cand[0] > $best[0] + 1e-9) {
                $best = $cand;
            }
        }
        return $best[1] + ['ev' => $best[0]];
    }
}
