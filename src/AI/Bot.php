<?php
declare(strict_types=1);

namespace App\AI;

use App\Poker\Board;
use App\Poker\HandEvaluator;
use App\Poker\StartingHand;

/**
 * Decision engine. Bots only see their own hole cards, the board and public betting history.
 * Difficulty changes decision quality only; it never touches the cards.
 *
 *  1-3  heuristic hand strength, noise, frequent mistakes
 *  4-6  Monte Carlo equity, pot odds, position, light bluffing
 *  10   "no mercy": Solver.php (Bayesian range tracking, EV maximisation, zero mistakes, identical robot profile)
 *  7-9  "expert": position-based opening/3-bet/4-bet ranges, push/fold under 12bb, range-narrowed equity from
 *       opponents' actions, board texture, c-betting, semi-bluffs, traps, bluff/value balance, blocker bluffs,
 *       SPR and commitment, MDF-style defence, bet sizing, opponent modelling and exploitation.
 *       Level 9 uses all of it at full strength; 7 and 8 use less simulation and fewer adjustments.
 */
final class Bot
{
    public static int $errors = 0;
    public static string $lastError = '';

    /**
     * Difficulty gradient: [probability of a plain mistake (random legal action), noise added to every strength estimate].
     * 1 = beginner, 5 = regular casino player, 9 = athlete, 10 = no mistakes at all.
     */
    private const LV = [1 => [0.28, 0.32], 2 => [0.21, 0.26], 3 => [0.15, 0.20], 4 => [0.11, 0.16], 5 => [0.08, 0.12],
        6 => [0.05, 0.09], 7 => [0.03, 0.06], 8 => [0.015, 0.04], 9 => [0.006, 0.02], 10 => [0.0, 0.0]];

    private static function lv(int $d): array
    {
        return self::LV[max(1, min(10, $d))];
    }

    private static function r(): float
    {
        return mt_rand() / mt_getrandmax();
    }

    /** @return array{type:string,amount?:int,tag:string} */
    public static function decide(array $v, array $pf, int $d): array
    {
        $d = max(1, min(10, $d));
        if ($d >= 10) {
            $pf = Profiles::robot();      // every level-10 bot plays the same way: no personality, no tilt
        }
        $t = max(0.0, min(1.0, ($v['tilt'] ?? 0.0) * $pf['tilt']));
        if ($t > 0) {
            $pf['tight'] = max(0.0, $pf['tight'] - 0.35 * $t);
            $pf['aggr'] = min(1.0, $pf['aggr'] + 0.30 * $t);
            $pf['bluff'] = min(1.0, $pf['bluff'] + 0.25 * $t);
            $pf['risk'] = min(1.0, $pf['risk'] + 0.30 * $t);
        }
        $mist = self::lv($d)[0] + $pf['sloppy'] * ($d <= 5 ? 1.0 : 0.3);
        if ($mist > 0 && self::r() < $mist) {
            return self::legalize(self::blunder($v), $v);
        }
        if ($d >= 10) {
            if ($v['street'] === 0) {
                $raw = self::xPre($v, $pf, 10);
            } else {
                try {
                    $raw = Solver::decide($v) ?? self::xPost($v, $pf, 10);
                } catch (\Throwable $e) {
                    self::$errors++;
                    self::$lastError = $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine();
                    $raw = self::xPost($v, $pf, 9);
                }
            }
        } elseif ($d >= 7) {
            $raw = $v['street'] === 0 ? self::xPre($v, $pf, $d) : self::xPost($v, $pf, $d);
        } else {
            $raw = $v['street'] === 0 ? self::preflop($v, $pf, $d) : self::postflop($v, $pf, $d);
        }
        return self::legalize($raw, $v);
    }

    /** A genuine mistake: a random legal action, including folding good hands and calling too much. */
    private static function blunder(array $v): array
    {
        $L = $v['legal'];
        $r = self::r();
        if ($L['canRaise'] && $r < 0.25) {
            $pot = max($v['bb'], $v['pot']);
            return self::raiseTo($v, $v['currentBet'] + max($v['minRaise'], (0.3 + self::r() * 0.9) * $pot), 'weak');
        }
        if ($L['canCheck']) {
            return ['type' => 'check', 'tag' => 'check'];
        }
        return $r < 0.55 ? ['type' => 'call', 'tag' => 'weakcall'] : ['type' => 'fold', 'tag' => 'fold'];
    }

    // ------------------------------------------------------------------ shared helpers

    /** Opponent tendencies from public stats, with priors so small samples stay sane. */
    public static function rates(array $st): array
    {
        $h = $st['hands'];
        return [
            'hands' => $h,
            'vpip' => ($st['vpip'] + 3.5) / ($h + 10),
            'pfr' => ($st['pfr'] + 1.2) / ($h + 10),
            'af' => ($st['bets'] + 1.5) / ($st['calls'] + 1),
            'fold' => ($st['folds'] + 1.5) / ($st['faced'] + 3),
        ];
    }

    private static function exploit(array $pf, int $d): float
    {
        if ($d >= 7) return 1.0;
        if ($pf['adapt'] && $d >= 4) return 0.7;
        return $d >= 5 ? 0.25 : 0.0;
    }

    private static function activeOpps(array $v): array
    {
        return array_values(array_filter($v['opps'], fn($o) => !$o['folded'] && !$o['out']));
    }

    private static function target(array $v): ?array
    {
        $best = null;
        $bs = -1;
        foreach (self::activeOpps($v) as $o) {
            $s = $o['aggrStreet'] * 2 + $o['aggrPost'] + ($o['preRaised'] ? 1 : 0);
            if ($s > $bs) {
                $bs = $s;
                $best = $o;
            }
        }
        return $best;
    }

    private static function raiseTo(array $v, float $to, string $tag = 'value'): array
    {
        $L = $v['legal'];
        $t = (int)round(min($to, (float)$L['raiseMax']));
        $t = max($L['raiseMin'], min($L['raiseMax'], $t));
        if ($t >= 0.55 * ($v['bet'] + $v['chips'])) {
            $t = $L['raiseMax'];
        }
        return ['type' => 'raise', 'amount' => $t, 'tag' => $tag];
    }

    private static function legalize(array $a, array $v): array
    {
        $L = $v['legal'];
        $t = $a['type'];
        $tag = $a['tag'] ?? 'check';
        if ($t === 'raise' && !$L['canRaise']) {
            $t = $L['call'] > 0 ? 'call' : 'check';
        }
        if ($t === 'call' && $L['call'] <= 0) {
            $t = 'check';
        }
        if ($t === 'check' && !$L['canCheck']) {
            $t = 'fold';
            $tag = 'fold';
        }
        if ($t === 'fold' && !$L['canFold']) {
            $t = 'check';
        }
        if ($t === 'raise') {
            $amt = max($L['raiseMin'], min($L['raiseMax'], (int)($a['amount'] ?? $L['raiseMin'])));
            return ['type' => 'raise', 'amount' => $amt, 'tag' => $tag];
        }
        return ['type' => $t, 'tag' => $tag];
    }

    /** Equity ranges per active opponent: raisers get $rp, everyone else is treated as random. */
    private static function rangesVs(array $v, float $rp): array
    {
        $out = [];
        foreach (self::activeOpps($v) as $o) {
            $out[] = ['pct' => $o['preRaised'] ? $rp : 1.0, 'acc' => null];
        }
        return $out;
    }

    // ------------------------------------------------------------------ levels 1-6

    private static function preflop(array $v, array $pf, int $d): array
    {
        $L = $v['legal'];
        $c = StartingHand::score($v['hole'][0], $v['hole'][1]);
        $noise = self::lv($d)[1] * 0.9;
        $c = max(0.0, min(1.0, $c + (self::r() - 0.5) * 2 * $noise));
        $bb = $v['bb'];
        $toCall = $L['toCall'];
        $pos = $v['pos'];
        $ex = self::exploit($pf, $d);
        $agg = $pf['aggr'];
        $open = 0.36 + $pf['tight'] * 0.22 - ($d >= 4 ? $pos * 0.07 : 0.0);

        if ($v['raisesPre'] === 0) {
            if ($c >= 0.60 - $agg * 0.14 && $L['canRaise'] && self::r() < 0.55 + 0.45 * $agg) {
                return self::raiseTo($v, (2.5 + $v['limpers'] + self::r()) * $bb, 'value');
            }
            if ($toCall === 0) {
                if ($L['canRaise'] && $c >= $open + 0.10 && self::r() < $agg * 0.5) {
                    return self::raiseTo($v, 3 * $bb, 'value');
                }
                return ['type' => 'check', 'tag' => 'check'];
            }
            if ($c >= $open - $pf['callBias'] * 0.10) {
                return ['type' => 'call', 'tag' => 'call'];
            }
            if ($pos >= 0.7 && $d >= 3 && $L['canRaise'] && self::r() < $pf['bluff'] * 0.6 * (1 + $ex * 0.5)) {
                return self::raiseTo($v, 2.5 * $bb, 'steal');
            }
            return ['type' => 'fold', 'tag' => 'fold'];
        }

        $r = $toCall / $bb;
        $need = $open + 0.08 + min(0.28, max(0.0, $r - 2) * 0.045) + max(0, $v['raisesPre'] - 1) * 0.08;
        $tgt = self::target($v);
        if ($tgt !== null && $ex > 0) {
            $rt = self::rates($tgt['stats']);
            if ($rt['pfr'] > 0.30) {
                $need -= 0.06 * $ex;
            } elseif ($rt['pfr'] < 0.10 && $tgt['preRaised']) {
                $need += 0.07 * $ex;
            }
        }
        if ($toCall > 0.35 * $v['chips']) {
            $need += 0.12 * (1 - $pf['risk']);
        }
        if ($c >= 0.78 - $agg * 0.10 && $L['canRaise'] && self::r() < 0.6 + 0.3 * $agg) {
            return self::raiseTo($v, $v['currentBet'] * 3, 'value');
        }
        if ($c >= $need - $pf['callBias'] * 0.12) {
            return ['type' => 'call', 'tag' => $c < $need ? 'weakcall' : 'call'];
        }
        if ($d >= 6 && $L['canRaise'] && $pos >= 0.5 && self::r() < $pf['bluff'] * 0.15 * (1 + $ex)) {
            return self::raiseTo($v, $v['currentBet'] * 3, 'bluff');
        }
        return ['type' => 'fold', 'tag' => 'fold'];
    }

    private static function heuristic(array $v): float
    {
        $sc = HandEvaluator::score(array_merge($v['hole'], $v['board']));
        $cat = $sc >> 20;
        $base = [0 => 0.14, 1 => 0.42, 2 => 0.70, 3 => 0.78, 4 => 0.86, 5 => 0.88, 6 => 0.95, 7 => 0.98, 8 => 1.0][$cat];
        $h0 = $v['hole'][0] % 13 + 2;
        $h1 = $v['hole'][1] % 13 + 2;
        if ($cat === 0) {
            $base += (max($h0, $h1) - 8) * 0.01;
        } elseif ($cat === 1) {
            $pr = ($sc >> 16) & 15;
            $bm = 0;
            foreach ($v['board'] as $b) {
                $bm = max($bm, $b % 13 + 2);
            }
            if ($h0 !== $pr && $h1 !== $pr) {
                $base = 0.17;
            } elseif ($pr >= $bm) {
                $base = 0.55;
            }
        }
        return $base;
    }

    private static function postflop(array $v, array $pf, int $d): array
    {
        $L = $v['legal'];
        $opps = self::activeOpps($v);
        $nOpp = count($opps);
        $ex = self::exploit($pf, $d);
        $pot = $v['pot'];
        $toCall = $L['toCall'];
        $pos = $v['pos'];
        $agg = $pf['aggr'];

        $sims = [4 => 70, 5 => 100, 6 => 150][$d] ?? 0;
        if ($sims > 0) {
            $ranges = [];
            if ($d >= 5) {        // from level 5 the bot reads opponents' ranges from their actions
                foreach ($opps as $o) {
                    $ranges[] = $d >= 6 ? self::oppRange($o) : ['pct' => $o['preRaised'] ? 0.25 : ($o['preCalled'] ? 0.5 : 1.0), 'acc' => null];
                }
            }
            $e = Equity::estimate($v['hole'], $v['board'], max(1, $nOpp), $sims, $ranges, 60);
        } else {
            $e = self::heuristic($v);
        }
        $e = max(0.0, min(1.0, $e + (self::r() - 0.5) * 2 * self::lv($d)[1]));

        if ($sims > 0) {
            $fair = 1 / (max(1, $nOpp) + 1);
            $s = $e >= $fair ? 0.5 + ($e - $fair) / (2 * (1 - $fair)) : 0.5 * $e / $fair;
        } else {
            $s = $e;
        }

        $tgt = self::target($v);
        $rt = ($tgt !== null && $ex > 0) ? self::rates($tgt['stats']) : null;
        $bluff = $pf['bluff'];
        if ($d < 4) {
            $bluff *= 0.6;
        }
        if ($rt !== null && $nOpp === 1) {
            $bluff *= max(0.3, 1 + $ex * ($rt['fold'] - 0.4) * 2.5);
        }
        $isDraw = $v['street'] < 3 && $sims > 0 && $e >= 0.22 && $e < 0.42 && $s < 0.6;

        if ($toCall === 0) {
            $valueTh = 0.60 - $agg * 0.16 - $pos * 0.04;
            if ($L['canRaise'] && $s >= $valueTh && self::r() < 0.55 + 0.45 * $agg) {
                $frac = 0.40 + self::r() * 0.40;
                return self::raiseTo($v, $v['currentBet'] + max($v['bb'], $frac * $pot), 'value');
            }
            $spot = $nOpp <= 2 && $pos >= 0.4;
            if ($L['canRaise'] && $spot && self::r() < $bluff * ($isDraw ? 1.0 : 0.5)) {
                return self::raiseTo($v, $v['currentBet'] + max($v['bb'], 0.55 * $pot), $isDraw ? 'semibluff' : 'bluff');
            }
            return ['type' => 'check', 'tag' => 'check'];
        }

        $potOdds = $toCall / ($pot + $toCall);
        $margin = $pf['tight'] * 0.07 - $pf['callBias'] * 0.09;
        $risk = max(0.0, $toCall / max(1, $v['chips']) - 0.35) * 0.30 * (1 - $pf['risk'] * 0.6);
        $need = $potOdds + $margin + $risk;
        if ($rt !== null) {
            if ($rt['af'] > 2.5) $need -= 0.04 * $ex;
            if ($rt['vpip'] < 0.22 && $rt['af'] < 1.2) $need += 0.05 * $ex;
        }
        if ($L['canRaise'] && $s >= 0.80 - $agg * 0.14 && self::r() < 0.45 + 0.5 * $agg) {
            $frac = 0.6 + self::r() * 0.4;
            return self::raiseTo($v, $v['currentBet'] + max($v['minRaise'], $frac * ($pot + $toCall)), 'value');
        }
        if ($e >= $need) {
            return ['type' => 'call', 'tag' => $e < $need + 0.05 ? 'weakcall' : 'call'];
        }
        if ($L['canRaise'] && $d >= 5 && $isDraw && self::r() < $bluff * 0.6 * (1 + $ex)) {
            return self::raiseTo($v, $v['currentBet'] + max($v['minRaise'], 0.7 * ($pot + $toCall)), 'semibluff');
        }
        if ($L['canRaise'] && $d >= 4 && $nOpp === 1 && self::r() < $bluff * 0.12) {
            return self::raiseTo($v, $v['currentBet'] + max($v['minRaise'], 0.8 * ($pot + $toCall)), 'bluff');
        }
        return ['type' => 'fold', 'tag' => 'fold'];
    }

    // ------------------------------------------------------------------ levels 7-9 (expert)

    private static function xPre(array $v, array $pf, int $d): array
    {
        $L = $v['legal'];
        $bb = $v['bb'];
        $toCall = $L['toCall'];
        $pos = $v['pos'];
        $h0 = $v['hole'][0];
        $h1 = $v['hole'][1];
        $pct = StartingHand::percentile($h0, $h1);
        $hi = max($h0 % 13 + 2, $h1 % 13 + 2);
        $lo = min($h0 % 13 + 2, $h1 % 13 + 2);
        $suited = intdiv($h0, 13) === intdiv($h1, 13);
        $nIn = $v['nLive'];
        $eff = $v['eff'] / $bb;
        $pot = $v['pot'];
        $sk = min(1.0, ($d - 6) / 3);
        $scale = 1.4 - 0.8 * $pf['tight'];
        $tp = $nIn > 6 ? sqrt(6 / $nIn) : 1.0;
        $tgt = self::target($v);
        $rt = $tgt !== null ? self::rates($tgt['stats']) : null;

        if ($nIn === 2) {
            $open = ($v['isSB'] ? 0.82 : 0.55) * $scale;
        } elseif ($v['isSB']) {
            $open = 0.36 * $scale * $tp;
        } else {
            $open = (0.10 + 0.34 * pow($pos, 1.3)) * $scale * $tp;
        }
        $open = min(0.92, $open);
        $raises = $v['raisesPre'];

        // ---- short stack: push / fold
        if ($eff <= 12.0) {
            if ($raises === 0) {
                $push = min(0.92, 5.0 / max(2.0, $eff)) * (0.6 + 0.4 * $pos) * (0.8 + 0.3 * $scale);
                if ($pct <= $push && $L['canRaise']) {
                    return ['type' => 'raise', 'amount' => $L['raiseMax'], 'tag' => $pct < 0.1 ? 'value' : 'steal'];
                }
                return $toCall === 0 ? ['type' => 'check', 'tag' => 'check'] : ['type' => 'fold', 'tag' => 'fold'];
            }
            $jam = $toCall >= 0.35 * ($v['chips'] + $v['bet']);
            $rp = $jam ? min(0.55, 4.5 / max(2.0, $eff)) : 0.22;
            $e = Equity::estimate($v['hole'], [], max(1, count(self::activeOpps($v))), 220, self::rangesVs($v, $rp), 120);
            if ($e >= $toCall / ($pot + $toCall) + 0.01) {
                if ($L['canRaise'] && $pct <= 0.06) {
                    return ['type' => 'raise', 'amount' => $L['raiseMax'], 'tag' => 'value'];
                }
                return ['type' => 'call', 'tag' => 'call'];
            }
            return ['type' => 'fold', 'tag' => 'fold'];
        }

        // ---- unraised pot
        if ($raises === 0) {
            if ($toCall === 0) {
                if ($L['canRaise'] && $v['limpers'] > 0 && $pct <= $open * 0.6 && self::r() < 0.7) {
                    return self::raiseTo($v, (3.5 + $v['limpers']) * $bb, 'value');
                }
                return ['type' => 'check', 'tag' => 'check'];
            }
            if ($L['canRaise'] && $v['limpers'] > 0 && $pct <= $open * 0.85) {
                return self::raiseTo($v, (3.5 + $v['limpers']) * $bb, 'value');
            }
            $inOpen = $pct <= $open * 0.8 || ($pct <= $open && self::r() < 0.65);
            if ($inOpen && $L['canRaise']) {
                $mult = $v['isSB'] ? 3.2 : ($pos > 0.8 ? 2.3 : 2.8);
                return self::raiseTo($v, ($mult + $v['limpers']) * $bb, $pct <= 0.12 ? 'value' : 'steal');
            }
            return ['type' => 'fold', 'tag' => 'fold'];
        }

        // ---- facing a raise (not yet a 3-bet)
        if ($raises === 1) {
            if ($rt !== null && $rt['hands'] >= 15) {
                $rp = max(0.07, min(0.35, 0.8 * $rt['pfr'] + 0.05));
            } else {
                $rp = 0.10 + 0.25 * ($tgt['pos'] ?? 0.5);
            }
            $v3 = 0.035 + ($rp > 0.2 ? 0.02 : 0.0);
            if ($pct <= $v3 && $L['canRaise']) {
                if ($pct <= 0.012 && self::r() < $pf['trap'] * 0.3) {
                    return ['type' => 'call', 'tag' => 'trap'];
                }
                return self::raiseTo($v, $v['currentBet'] * ($v['ip'] ? 3.0 : 3.6), 'value');
            }
            $bluff3 = $suited && ($hi === 14 || ($hi - $lo) <= 1) && $pct <= 0.30;
            if ($bluff3 && $L['canRaise'] && self::r() < (0.12 + 0.25 * $pf['bluff']) * $sk) {
                return self::raiseTo($v, $v['currentBet'] * ($v['ip'] ? 3.0 : 3.6), 'bluff');
            }
            $e = Equity::estimate($v['hole'], [], max(1, count(self::activeOpps($v))), 240, self::rangesVs($v, $rp), 130);
            $need = $toCall / ($pot + $toCall) + (1 - $pos) * 0.03 + 0.01 * $v['behind'] - ($eff > 40 ? 0.015 : 0.0);
            if ($e >= $need) {
                return ['type' => 'call', 'tag' => $e < $need + 0.04 ? 'weakcall' : 'call'];
            }
            return ['type' => 'fold', 'tag' => 'fold'];
        }

        // ---- facing a 3-bet or more
        $rp = $rt !== null ? max(0.03, min(0.15, 0.5 * $rt['pfr'])) : 0.06;
        if ($pct <= 0.02 && $L['canRaise']) {
            return self::raiseTo($v, $eff <= 45 ? (float)$L['raiseMax'] : $v['currentBet'] * 2.3, 'value');
        }
        if ($suited && $hi === 14 && $lo <= 5 && $L['canRaise'] && self::r() < 0.14 * $sk) {
            return self::raiseTo($v, $v['currentBet'] * 2.3, 'bluff');
        }
        $e = Equity::estimate($v['hole'], [], max(1, count(self::activeOpps($v))), 240, self::rangesVs($v, $rp), 130);
        if ($e >= $toCall / ($pot + $toCall) + 0.02) {
            return ['type' => 'call', 'tag' => 'call'];
        }
        return ['type' => 'fold', 'tag' => 'fold'];
    }

    /** Range of one opponent from public actions: preflop role + postflop aggression narrows it. */
    private static function oppRange(array $o): array
    {
        $st = self::rates($o['stats']);
        $pct = 0.55;
        if ($o['preRaised']) {
            $pct = $o['threeBet'] ? 0.07 : max(0.08, min(0.30, 0.10 + 0.5 * ($st['pfr'] - 0.1) + ($o['pos'] > 0.7 ? 0.05 : 0.0)));
        } elseif ($o['preCalled']) {
            $pct = 0.38;
        }
        $n = $o['aggrPost'];
        $acc = $n === 0 ? null : ($n === 1 ? [0.25, 0.85, 1.0, 1.0] : [0.07, 0.45, 1.0, 1.0]);
        return ['pct' => $pct, 'acc' => $acc];
    }

    private static function blockerFactor(array $v): float
    {
        $suits = [0, 0, 0, 0];
        $bh = 0;
        foreach ($v['board'] as $c) {
            $suits[intdiv($c, 13)]++;
            $bh = max($bh, $c % 13 + 2);
        }
        $ds = array_search(max($suits), $suits, true);
        foreach ($v['hole'] as $c) {
            if (max($suits) >= 3 && intdiv($c, 13) === $ds && $c % 13 + 2 >= 12) return 1.5;
            if ($c % 13 + 2 === $bh) return 1.25;
        }
        return 0.6;
    }

    private static function xPost(array $v, array $pf, int $d): array
    {
        $L = $v['legal'];
        $sk = min(1.0, ($d - 6) / 3);
        $dd = min(9, $d);
        $opps = self::activeOpps($v);
        $nOpp = count($opps);
        $street = $v['street'];
        $pot = $v['pot'];
        $toCall = $L['toCall'];
        $chips = $v['chips'];
        $ip = $v['ip'];

        $ranges = [];
        foreach ($opps as $o) {
            $ranges[] = self::oppRange($o);
        }
        $sims = $nOpp <= 1 ? [7 => 350, 8 => 550, 9 => 900][$dd] : ($nOpp <= 3 ? [7 => 250, 8 => 400, 9 => 600][$dd] : [7 => 160, 8 => 260, 9 => 380][$dd]);
        $e = Equity::estimate($v['hole'], $v['board'], max(1, $nOpp), $sims, $ranges, [7 => 90, 8 => 140, 9 => 220][$dd]);

        $tex = Board::texture($v['board']);
        $outs = $street < 3 ? Board::outs($v['hole'], $v['board']) : ['outs' => 0, 'draw' => null];
        $draw = $outs['outs'] >= 8;
        $spr = $v['eff'] / max(1, $pot);
        $tgt = self::target($v);
        $rt = $tgt !== null ? self::rates($tgt['stats']) : null;
        $bluffScale = 0.35 + 0.9 * $pf['bluff'];
        if ($rt !== null && $nOpp === 1) {
            $bluffScale *= 1 + ($rt['fold'] - 0.45) * 2.2;
            if ($rt['vpip'] > 0.5 && $rt['fold'] < 0.35) {
                $bluffScale *= 0.4;     // calling stations do not fold
            }
        }
        $bluffScale = max(0.25, min(2.2, $bluffScale));

        // ---------------- no bet to face
        if ($toCall === 0) {
            if (!$L['canRaise']) {
                return ['type' => 'check', 'tag' => 'check'];
            }
            $valueTh = max(0.5, 0.64 - 0.045 * ($nOpp - 1));
            if ($e >= 0.92 && $nOpp === 1 && $tex['wet'] < 0.45 && $street < 3 && self::r() < $pf['trap'] * 0.55) {
                return ['type' => 'check', 'tag' => 'trap'];
            }
            if ($e >= $valueTh && self::r() < 0.9) {
                if ($street === 3) {
                    $frac = ($e >= 0.9 && self::r() < 0.25) ? 1.2 : 0.8;
                } else {
                    $frac = $tex['wet'] > 0.45 ? 0.72 : 0.5;
                }
                return self::raiseTo($v, $frac * $pot, 'value');
            }
            if ($draw && $street < 3 && self::r() < 0.55 * $bluffScale * ($ip ? 1.0 : 0.8) * ($nOpp > 1 ? 0.6 : 1.0)) {
                return self::raiseTo($v, 0.6 * $pot, 'semibluff');
            }
            if ($v['iRaisedPre'] && $street === 1 && $e >= 0.12) {
                $freq = ((1 - $tex['wet']) * 0.6 + 0.15) * ($nOpp === 1 ? 1.0 : ($nOpp === 2 ? 0.45 : 0.15)) * $bluffScale * (0.7 + 0.3 * $sk);
                if (self::r() < $freq) {
                    return self::raiseTo($v, ($tex['wet'] > 0.45 ? 0.5 : 0.33) * $pot, 'cbet');
                }
            }
            if ($street === 2 && $v['iRaisedPre'] && $nOpp === 1 && $e >= 0.15 && $e < 0.45 && self::r() < 0.30 * $bluffScale) {
                return self::raiseTo($v, 0.6 * $pot, 'bluff');
            }
            if ($street === 3 && $nOpp === 1 && $e < 0.20 && self::r() < 0.22 * $bluffScale * ($ip ? 1.0 : 0.8) * self::blockerFactor($v)) {
                return self::raiseTo($v, 0.66 * $pot, 'bluff');
            }
            return ['type' => 'check', 'tag' => 'check'];
        }

        // ---------------- facing a bet
        $potOdds = $toCall / ($pot + $toCall);
        $betFrac = $toCall / max(1, $pot - $toCall);
        $need = $potOdds;
        if ($street < 3 && $spr > 2.5 && $draw) {
            $need -= 0.04;                                  // implied odds
        }
        $need += max(0.0, $toCall / max(1, $chips) - 0.4) * 0.25 * (1 - $pf['risk'] * 0.5);   // commitment caution
        if ($street === 3 && $betFrac > 1.0) {
            $need += 0.03;                                  // polarised overbets
        }
        if ($rt !== null && $nOpp === 1) {
            if ($rt['af'] > 2.8 && $rt['vpip'] > 0.4) $need -= 0.035 * $sk;      // wide aggressor: call lighter
            if ($rt['vpip'] < 0.2 && $rt['af'] < 1.5 && $betFrac > 0.5) $need += 0.05 * $sk;   // tight and passive: respect
        }

        if ($L['canRaise'] && $e >= 0.82 && self::r() < 0.9) {
            if ($e >= 0.93 && $nOpp === 1 && $street < 3 && self::r() < $pf['trap'] * 0.5) {
                return ['type' => 'call', 'tag' => 'trap'];
            }
            $jam = $spr < 2.5;
            return self::raiseTo($v, $jam ? (float)$L['raiseMax'] : $v['currentBet'] + max($v['minRaise'], 0.85 * ($pot + $toCall)), 'value');
        }
        if ($L['canRaise'] && $draw && $street < 3 && $e >= $need - 0.12 && self::r() < 0.28 * $bluffScale * ($ip ? 1.0 : 0.75) * (0.5 + 0.5 * $sk)) {
            return self::raiseTo($v, $v['currentBet'] + max($v['minRaise'], 0.9 * ($pot + $toCall)), 'semibluff');
        }
        if ($L['canRaise'] && $street < 3 && $nOpp === 1 && $e < 0.2 && self::r() < 0.03 * $bluffScale * $sk) {
            return self::raiseTo($v, $v['currentBet'] + max($v['minRaise'], 0.9 * ($pot + $toCall)), 'bluff');
        }
        if ($e >= $need) {
            return ['type' => 'call', 'tag' => $e < $need + 0.05 ? 'weakcall' : 'call'];
        }
        return ['type' => 'fold', 'tag' => 'fold'];
    }
}
