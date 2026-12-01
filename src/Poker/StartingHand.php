<?php
declare(strict_types=1);

namespace App\Poker;

/** Chen-formula preflop strength, normalised to 0..1. */
final class StartingHand
{
    public static function score(int $a, int $b): float
    {
        $ra = $a % 13 + 2;
        $rb = $b % 13 + 2;
        $hi = max($ra, $rb);
        $lo = min($ra, $rb);
        $suited = intdiv($a, 13) === intdiv($b, 13);
        $c = self::pts($hi);
        if ($hi === $lo) {
            $c = max(5.0, $c * 2);
        } else {
            if ($suited) {
                $c += 2;
            }
            $gap = $hi - $lo - 1;
            if ($gap === 1) {
                $c -= 1;
            } elseif ($gap === 2) {
                $c -= 2;
            } elseif ($gap === 3) {
                $c -= 4;
            } elseif ($gap >= 4) {
                $c -= 5;
            }
            if ($gap <= 1 && $hi < 12) {
                $c += 1;
            }
        }
        return max(0.0, min(1.0, ($c + 1) / 21));
    }

    /** Fraction of all 1326 starting hands that are stronger (0 = best hand, 1 = worst). */
    public static function percentile(int $a, int $b): float
    {
        static $table = null;
        static $cache = [];
        $ra = $a % 13 + 2;
        $rb = $b % 13 + 2;
        $hi = max($ra, $rb);
        $lo = min($ra, $rb);
        $suited = intdiv($a, 13) === intdiv($b, 13);
        $key = $hi * 30 + $lo * 2 + ($suited ? 1 : 0);
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        if ($table === null) {
            $table = [];
            for ($h = 14; $h >= 2; $h--) {
                for ($l = $h; $l >= 2; $l--) {
                    if ($h === $l) {
                        $table[] = [self::score($h - 2, 13 + $h - 2), 6];
                    } else {
                        $table[] = [self::score($h - 2, $l - 2), 4];
                        $table[] = [self::score($h - 2, 13 + $l - 2), 12];
                    }
                }
            }
        }
        $s = self::score($a, $b);
        $better = 0.0;
        $equal = 0.0;
        foreach ($table as [$sc, $w]) {
            if ($sc > $s + 1e-9) {
                $better += $w;
            } elseif (abs($sc - $s) <= 1e-9) {
                $equal += $w;
            }
        }
        return $cache[$key] = ($better + $equal / 2) / 1326;
    }

    private static function pts(int $r): float
    {
        if ($r === 14) return 10.0;
        if ($r === 13) return 8.0;
        if ($r === 12) return 7.0;
        if ($r === 11) return 6.0;
        return $r / 2;
    }
}
