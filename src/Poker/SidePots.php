<?php
declare(strict_types=1);

namespace App\Poker;

final class SidePots
{
    /**
     * @param array<int,int>  $totals seat => total chips committed this hand
     * @param array<int,bool> $folded seat => folded
     * @return array<int,array{amount:int,eligible:int[]}>
     */
    public static function build(array $totals, array $folded): array
    {
        $levels = [];
        foreach ($totals as $seat => $t) {
            if (empty($folded[$seat]) && $t > 0) {
                $levels[$t] = true;
            }
        }
        $levels = array_keys($levels);
        sort($levels);

        $pots = [];
        $prev = 0;
        foreach ($levels as $lvl) {
            $amt = 0;
            $eligible = [];
            foreach ($totals as $seat => $t) {
                $amt += max(0, min($t, $lvl) - $prev);
                if (empty($folded[$seat]) && $t >= $lvl) {
                    $eligible[] = $seat;
                }
            }
            if ($amt > 0) {
                $pots[] = ['amount' => $amt, 'eligible' => $eligible];
            }
            $prev = $lvl;
        }
        // Chips above the highest live commitment (only possible from folded players) join the last pot.
        $extra = 0;
        foreach ($totals as $t) {
            $extra += max(0, $t - $prev);
        }
        if ($extra > 0 && $pots) {
            $pots[count($pots) - 1]['amount'] += $extra;
        }
        return $pots;
    }
}
