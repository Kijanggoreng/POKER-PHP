<?php
declare(strict_types=1);

namespace App\Poker;

/** Board texture, made-hand classification and draw/outs analysis. */
final class Board
{
    /** @return array{wet:float,paired:bool,flushy:bool,high:int,connected:float} */
    public static function texture(array $board): array
    {
        $n = count($board);
        if ($n < 3) {
            return ['wet' => 0.0, 'paired' => false, 'flushy' => false, 'high' => 0, 'connected' => 0.0];
        }
        $suits = [0, 0, 0, 0];
        $ranks = [];
        foreach ($board as $c) {
            $suits[intdiv($c, 13)]++;
            $ranks[] = $c % 13 + 2;
        }
        $u = array_values(array_unique($ranks));
        sort($u);
        $paired = count($u) < $n;
        $pairs = 0;
        $conn = 0;
        $cnt = count($u);
        for ($i = 0; $i < $cnt; $i++) {
            for ($j = $i + 1; $j < $cnt; $j++) {
                $pairs++;
                if ($u[$j] - $u[$i] <= 3 || ($u[$j] === 14 && $u[$i] <= 4)) {
                    $conn++;
                }
            }
        }
        $connected = $pairs > 0 ? $conn / $pairs : 0.0;
        $maxSuit = max($suits);
        $wet = 0.4 * $connected;
        if ($maxSuit >= 3) {
            $wet += 0.45 + ($maxSuit >= 4 ? 0.2 : 0.0);
        } elseif ($maxSuit === 2) {
            $wet += 0.12;
        }
        if ($paired) {
            $wet -= 0.1;
        }
        return ['wet' => max(0.0, min(1.0, $wet)), 'paired' => $paired, 'flushy' => $maxSuit >= 3,
            'high' => max($ranks), 'connected' => $connected];
    }

    /** 0 = air, 1 = weak pair / draw, 2 = good pair, 3 = strong made hand. */
    public static function handClass(array $hole, array $board): int
    {
        if (count($board) < 3) {
            return 2;
        }
        $sc = HandEvaluator::score(array_merge($hole, $board));
        $cat = $sc >> 20;
        $bcat = HandEvaluator::score($board) >> 20;
        if ($cat >= 2 && $cat > $bcat) {
            return 3;
        }
        $h0 = $hole[0] % 13 + 2;
        $h1 = $hole[1] % 13 + 2;
        if ($cat === 1) {
            $pr = ($sc >> 16) & 15;
            if ($h0 === $pr || $h1 === $pr) {
                $bm = 0;
                foreach ($board as $b) {
                    $bm = max($bm, $b % 13 + 2);
                }
                return $pr >= $bm ? 2 : 1;
            }
        }
        if (count($board) < 5) {
            $suits = array_fill(0, 4, 0);
            foreach (array_merge($hole, $board) as $c) {
                $suits[intdiv($c, 13)]++;
            }
            $hs = [intdiv($hole[0], 13), intdiv($hole[1], 13)];
            foreach ($hs as $s) {
                if ($suits[$s] >= 4) {
                    return 1;
                }
            }
        }
        return 0;
    }

    /**
     * Cards that complete a flush or straight (or better) when drawing on flop/turn.
     * @return array{outs:int,flushOuts:int,straightOuts:int,draw:?string}
     */
    public static function outs(array $hole, array $board): array
    {
        $n = count($board);
        $none = ['outs' => 0, 'flushOuts' => 0, 'straightOuts' => 0, 'draw' => null];
        if ($n < 3 || $n > 4) {
            return $none;
        }
        $cur = HandEvaluator::score(array_merge($hole, $board)) >> 20;
        $known = array_flip(array_merge($hole, $board));
        $fo = 0;
        $so = 0;
        $any = 0;
        for ($c = 0; $c < 52; $c++) {
            if (isset($known[$c])) {
                continue;
            }
            $c2 = HandEvaluator::score(array_merge($hole, $board, [$c])) >> 20;
            $isF = $cur < 5 && ($c2 === 5 || $c2 === 8);
            $isS = $cur < 4 && $c2 === 4;
            if ($isF) $fo++;
            if ($isS) $so++;
            if ($isF || $isS) $any++;
        }
        $label = null;
        if ($fo >= 8 && $so >= 6) {
            $label = 'combo';
        } elseif ($fo >= 8) {
            $label = 'flush';
        } elseif ($so >= 8) {
            $label = 'oesd';
        } elseif ($so >= 3) {
            $label = 'gut';
        }
        return ['outs' => $any, 'flushOuts' => $fo, 'straightOuts' => $so, 'draw' => $label];
    }
}
