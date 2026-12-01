<?php
declare(strict_types=1);

namespace App\Poker;

/** Evaluates 5-7 cards into a single comparable integer (higher = better). */
final class HandEvaluator
{
    public const NAMES = ['High Card', 'One Pair', 'Two Pair', 'Three of a Kind', 'Straight',
        'Flush', 'Full House', 'Four of a Kind', 'Straight Flush'];

    /** @param int[] $cards */
    public static function score(array $cards): int
    {
        $rc = array_fill(0, 15, 0);
        $sc = [0, 0, 0, 0];
        $sm = [0, 0, 0, 0];
        $mask = 0;
        foreach ($cards as $c) {
            $r = $c % 13 + 2;
            $s = intdiv($c, 13);
            $rc[$r]++;
            $sc[$s]++;
            $sm[$s] |= (1 << $r);
            $mask |= (1 << $r);
        }

        $fs = -1;
        for ($s = 0; $s < 4; $s++) {
            if ($sc[$s] >= 5) {
                $fs = $s;
                break;
            }
        }
        if ($fs >= 0) {
            $h = self::straightHigh($sm[$fs]);
            if ($h > 0) {
                return self::pack(8, [$h]);
            }
        }

        $all = [];
        $quads = [];
        $trips = [];
        $pairs = [];
        for ($r = 14; $r >= 2; $r--) {
            if ($rc[$r] > 0) {
                $all[] = $r;
            }
            if ($rc[$r] === 4) {
                $quads[] = $r;
            } elseif ($rc[$r] === 3) {
                $trips[] = $r;
            } elseif ($rc[$r] === 2) {
                $pairs[] = $r;
            }
        }

        if ($quads) {
            return self::pack(7, [$quads[0], self::kickers($all, [$quads[0]], 1)[0] ?? 0]);
        }
        if ($trips && (count($trips) > 1 || $pairs)) {
            $second = max($trips[1] ?? 0, $pairs[0] ?? 0);
            return self::pack(6, [$trips[0], $second]);
        }
        if ($fs >= 0) {
            $top = [];
            for ($r = 14; $r >= 2 && count($top) < 5; $r--) {
                if ($sm[$fs] & (1 << $r)) {
                    $top[] = $r;
                }
            }
            return self::pack(5, $top);
        }
        $h = self::straightHigh($mask);
        if ($h > 0) {
            return self::pack(4, [$h]);
        }
        if ($trips) {
            return self::pack(3, array_merge([$trips[0]], self::kickers($all, [$trips[0]], 2)));
        }
        if (count($pairs) >= 2) {
            return self::pack(2, array_merge([$pairs[0], $pairs[1]], self::kickers($all, [$pairs[0], $pairs[1]], 1)));
        }
        if (count($pairs) === 1) {
            return self::pack(1, array_merge([$pairs[0]], self::kickers($all, [$pairs[0]], 3)));
        }
        return self::pack(0, array_slice($all, 0, 5));
    }

    public static function category(int $score): int
    {
        return $score >> 20;
    }

    public static function name(int $score): string
    {
        $cat = $score >> 20;
        if ($cat === 8 && (($score >> 16) & 15) === 14) {
            return 'Royal Flush';
        }
        return self::NAMES[$cat];
    }

    private const SING = [2 => 'Two', 3 => 'Three', 4 => 'Four', 5 => 'Five', 6 => 'Six', 7 => 'Seven', 8 => 'Eight', 9 => 'Nine',
        10 => 'Ten', 11 => 'Jack', 12 => 'Queen', 13 => 'King', 14 => 'Ace'];
    private const PLUR = [2 => 'Twos', 3 => 'Threes', 4 => 'Fours', 5 => 'Fives', 6 => 'Sixes', 7 => 'Sevens', 8 => 'Eights', 9 => 'Nines',
        10 => 'Tens', 11 => 'Jacks', 12 => 'Queens', 13 => 'Kings', 14 => 'Aces'];

    public static function rankName(int $r): string
    {
        return self::SING[$r] ?? '?';
    }

    /** Language-neutral description: category 0-9 (9 = royal flush) plus the two key ranks. @return array{c:int,k:int[]} */
    public static function descData(int $score): array
    {
        $cat = $score >> 20;
        $k = [($score >> 16) & 15, ($score >> 12) & 15];
        if ($cat === 8 && $k[0] === 14) {
            $cat = 9;
        }
        return ['c' => $cat, 'k' => $k];
    }

    /** Human friendly description, e.g. "Two Pair, Kings and Fours". */
    public static function describe(int $score): string
    {
        $cat = $score >> 20;
        $k = [($score >> 16) & 15, ($score >> 12) & 15];
        switch ($cat) {
            case 0: return self::SING[$k[0]] . ' High';
            case 1: return 'Pair of ' . self::PLUR[$k[0]];
            case 2: return 'Two Pair, ' . self::PLUR[$k[0]] . ' and ' . self::PLUR[$k[1]];
            case 3: return 'Three ' . self::PLUR[$k[0]];
            case 4: return self::SING[$k[0]] . '-high Straight';
            case 5: return self::SING[$k[0]] . '-high Flush';
            case 6: return 'Full House, ' . self::PLUR[$k[0]] . ' over ' . self::PLUR[$k[1]];
            case 7: return 'Four ' . self::PLUR[$k[0]];
            default: return $k[0] === 14 ? 'Royal Flush' : self::SING[$k[0]] . '-high Straight Flush';
        }
    }

    /** The five cards that make the best hand. @param int[] $cards @return int[] */
    public static function bestFive(array $cards): array
    {
        $cards = array_values($cards);
        if (count($cards) <= 5) {
            return $cards;
        }
        $best = -1;
        $bestSet = [];
        foreach (self::combos($cards, 5) as $set) {
            $s = self::score($set);
            if ($s > $best) {
                $best = $s;
                $bestSet = $set;
            }
        }
        return $bestSet;
    }

    /** @return \Generator<int[]> */
    private static function combos(array $items, int $k, int $start = 0, array $cur = []): \Generator
    {
        if (count($cur) === $k) {
            yield $cur;
            return;
        }
        for ($i = $start; $i <= count($items) - ($k - count($cur)); $i++) {
            yield from self::combos($items, $k, $i + 1, array_merge($cur, [$items[$i]]));
        }
    }

    private static function straightHigh(int $mask): int
    {
        if ($mask & (1 << 14)) {
            $mask |= 2; // ace plays low
        }
        for ($h = 14; $h >= 5; $h--) {
            $need = 0x1F << ($h - 4);
            if (($mask & $need) === $need) {
                return $h;
            }
        }
        return 0;
    }

    /** @param int[] $all ranks descending @param int[] $exclude @return int[] */
    private static function kickers(array $all, array $exclude, int $n): array
    {
        $out = [];
        foreach ($all as $r) {
            if (!in_array($r, $exclude, true)) {
                $out[] = $r;
                if (count($out) === $n) {
                    break;
                }
            }
        }
        return $out;
    }

    /** @param int[] $ks */
    private static function pack(int $cat, array $ks): int
    {
        $s = $cat << 20;
        for ($i = 0; $i < 5; $i++) {
            $s |= (($ks[$i] ?? 0) & 15) << (16 - 4 * $i);
        }
        return $s;
    }
}
