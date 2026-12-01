<?php
declare(strict_types=1);

namespace App\AI;

/**
 * Character roster. tight/aggr/bluff/callBias/risk/trap/tilt/liar/sloppy are 0..1 tendencies.
 * liar = how often the character's table talk is misleading, tilt = how much losses wreck them,
 * sloppy = extra mistakes on top of the difficulty level (a personality flaw, not a card advantage).
 */
final class Profiles
{
    private const P = [
        'rock' => ['name' => 'Marcus', 'title' => 'The Rock', 'avatar' => '🗿', 'color' => '#7f8c9b', 'pitch' => 0.6, 'rate' => 0.85,
            'tight' => 0.92, 'aggr' => 0.22, 'bluff' => 0.02, 'callBias' => 0.15, 'risk' => 0.12, 'adapt' => false, 'trap' => 0.3, 'tilt' => 0.1, 'liar' => 0.0, 'sloppy' => 0.0,
            'style' => 'Tight and patient', 'desc' => 'Folds nearly everything and only enters pots with premium hands. When Marcus raises, believe him.'],
        'aggressor' => ['name' => 'Viktor', 'title' => 'The Aggressor', 'avatar' => '🦈', 'color' => '#c0392b', 'pitch' => 0.7, 'rate' => 1.05,
            'tight' => 0.35, 'aggr' => 0.90, 'bluff' => 0.30, 'callBias' => 0.30, 'risk' => 0.75, 'adapt' => false, 'trap' => 0.1, 'tilt' => 0.3, 'liar' => 0.2, 'sloppy' => 0.0,
            'style' => 'Loose and relentless', 'desc' => 'Raises constantly, attacks from late position and keeps the pressure on with well-timed bluffs.'],
        'bluffer' => ['name' => 'Lola', 'title' => 'The Bluffer', 'avatar' => '🎭', 'color' => '#9b59b6', 'pitch' => 1.5, 'rate' => 1.1,
            'tight' => 0.40, 'aggr' => 0.60, 'bluff' => 0.60, 'callBias' => 0.30, 'risk' => 0.60, 'adapt' => false, 'trap' => 0.2, 'tilt' => 0.2, 'liar' => 0.9, 'sloppy' => 0.0,
            'style' => 'Deceptive', 'desc' => 'Represents hands she does not have, and her table talk is part of the act. Backs off when a bluff gets too expensive.'],
        'math' => ['name' => 'Dr. Ada', 'title' => 'The Mathematician', 'avatar' => '🧮', 'color' => '#2e86c1', 'pitch' => 1.3, 'rate' => 1.0,
            'tight' => 0.50, 'aggr' => 0.50, 'bluff' => 0.12, 'callBias' => 0.40, 'risk' => 0.40, 'adapt' => false, 'trap' => 0.2, 'tilt' => 0.0, 'liar' => 0.0, 'sloppy' => 0.0,
            'style' => 'Pot odds and equity', 'desc' => 'Prices every decision against pot odds and hand equity. Rarely makes a call the numbers do not support.'],
        'station' => ['name' => 'Big Tony', 'title' => 'The Calling Station', 'avatar' => '🐟', 'color' => '#27ae60', 'pitch' => 0.8, 'rate' => 0.95,
            'tight' => 0.15, 'aggr' => 0.10, 'bluff' => 0.00, 'callBias' => 0.95, 'risk' => 0.50, 'adapt' => false, 'trap' => 0.0, 'tilt' => 0.1, 'liar' => 0.0, 'sloppy' => 0.05,
            'style' => 'Loose and passive', 'desc' => 'Hates folding. Calls with any pair, any draw, any hunch. Value-bet him, never bluff him.'],
        'adaptive' => ['name' => 'Kai', 'title' => 'The Adaptive', 'avatar' => '🦎', 'color' => '#e67e22', 'pitch' => 1.1, 'rate' => 1.0,
            'tight' => 0.50, 'aggr' => 0.50, 'bluff' => 0.20, 'callBias' => 0.40, 'risk' => 0.50, 'adapt' => true, 'trap' => 0.3, 'tilt' => 0.1, 'liar' => 0.3, 'sloppy' => 0.0,
            'style' => 'Reads and adjusts', 'desc' => 'Tracks how everyone plays and exploits it. Fold too much and Kai will run you over.'],
        'maniac' => ['name' => 'Crazy Jo', 'title' => 'The Maniac', 'avatar' => '🤪', 'color' => '#f1c40f', 'pitch' => 1.6, 'rate' => 1.3,
            'tight' => 0.05, 'aggr' => 1.00, 'bluff' => 0.55, 'callBias' => 0.50, 'risk' => 1.00, 'adapt' => false, 'trap' => 0.0, 'tilt' => 0.5, 'liar' => 0.5, 'sloppy' => 0.08,
            'style' => 'Chaos incarnate', 'desc' => 'Raises with anything and fires barrel after barrel. Stay patient, let the wild swings come to you.'],
        'shark' => ['name' => 'Nova', 'title' => 'The Shark', 'avatar' => '🐺', 'color' => '#34495e', 'pitch' => 1.0, 'rate' => 1.0,
            'tight' => 0.60, 'aggr' => 0.70, 'bluff' => 0.25, 'callBias' => 0.30, 'risk' => 0.45, 'adapt' => true, 'trap' => 0.35, 'tilt' => 0.0, 'liar' => 0.4, 'sloppy' => 0.0,
            'style' => 'Tight-aggressive pro', 'desc' => 'Disciplined ranges, sharp aggression and merciless exploitation of weak habits. The player you do not want on your left.'],
        'fox' => ['name' => 'Renard', 'title' => 'The Trapper', 'avatar' => '🦊', 'color' => '#d35400', 'pitch' => 1.2, 'rate' => 0.9,
            'tight' => 0.55, 'aggr' => 0.40, 'bluff' => 0.10, 'callBias' => 0.40, 'risk' => 0.50, 'adapt' => true, 'trap' => 0.9, 'tilt' => 0.1, 'liar' => 0.7, 'sloppy' => 0.0,
            'style' => 'Slow-plays monsters', 'desc' => 'Checks and calls with huge hands, then springs the trap on the river. A sudden raise from Renard hurts.'],
        'hothead' => ['name' => 'Dante', 'title' => 'The Hothead', 'avatar' => '😤', 'color' => '#e74c3c', 'pitch' => 0.9, 'rate' => 1.2,
            'tight' => 0.45, 'aggr' => 0.55, 'bluff' => 0.25, 'callBias' => 0.40, 'risk' => 0.55, 'adapt' => false, 'trap' => 0.1, 'tilt' => 1.0, 'liar' => 0.0, 'sloppy' => 0.03,
            'style' => 'Tilts after losses', 'desc' => 'Solid when winning. Take a big pot off Dante and he starts gambling wildly. Make him angry, then punish him.'],
        'rookie' => ['name' => 'Timmy', 'title' => 'The Rookie', 'avatar' => '🐣', 'color' => '#48c9b0', 'pitch' => 1.7, 'rate' => 1.1,
            'tight' => 0.30, 'aggr' => 0.30, 'bluff' => 0.05, 'callBias' => 0.60, 'risk' => 0.40, 'adapt' => false, 'trap' => 0.0, 'tilt' => 0.6, 'liar' => 0.0, 'sloppy' => 0.12,
            'style' => 'Nervous newcomer', 'desc' => 'Still learning the game and wears his heart on his sleeve. Makes odd decisions at any difficulty.'],
        'professor' => ['name' => 'Prof. Hale', 'title' => 'The Professor', 'avatar' => '🎓', 'color' => '#5d6d7e', 'pitch' => 0.75, 'rate' => 0.9,
            'tight' => 0.55, 'aggr' => 0.60, 'bluff' => 0.30, 'callBias' => 0.30, 'risk' => 0.45, 'adapt' => true, 'trap' => 0.25, 'tilt' => 0.0, 'liar' => 0.2, 'sloppy' => 0.0,
            'style' => 'Balanced and theoretical', 'desc' => 'Mixes value bets and bluffs in textbook proportions. Hard to read, harder to exploit.'],
        'iceman' => ['name' => 'Ice', 'title' => 'The Iceman', 'avatar' => '🧊', 'color' => '#85c1e9', 'pitch' => 0.5, 'rate' => 0.8,
            'tight' => 0.60, 'aggr' => 0.55, 'bluff' => 0.22, 'callBias' => 0.30, 'risk' => 0.50, 'adapt' => true, 'trap' => 0.4, 'tilt' => 0.0, 'liar' => 1.0, 'sloppy' => 0.0,
            'style' => 'Perfect poker face', 'desc' => 'Reveals nothing. His table talk is mostly noise, so trust the betting, not the words.'],
        'nana' => ['name' => 'Nana Rose', 'title' => 'The Sweet Grandma', 'avatar' => '👵', 'color' => '#f1948a', 'pitch' => 1.4, 'rate' => 0.85,
            'tight' => 0.65, 'aggr' => 0.15, 'bluff' => 0.03, 'callBias' => 0.65, 'risk' => 0.30, 'adapt' => false, 'trap' => 0.5, 'tilt' => 0.0, 'liar' => 0.6, 'sloppy' => 0.02,
            'style' => 'Sweet but sneaky', 'desc' => 'Plays few hands, smiles a lot, and somehow always seems to hold the nuts when she finally raises.'],
    ];

    /** Neutral profile used by every level-10 bot: no personality, no tilt, no tells. */
    public static function robot(): array
    {
        return ['name' => 'Unit', 'title' => 'The Machine', 'avatar' => '🤖', 'color' => '#7f8c9b', 'pitch' => 0.5, 'rate' => 0.9,
            'tight' => 0.55, 'aggr' => 0.65, 'bluff' => 0.25, 'callBias' => 0.30, 'risk' => 0.50, 'adapt' => true, 'trap' => 0.30,
            'tilt' => 0.0, 'liar' => 0.0, 'sloppy' => 0.0, 'style' => 'Calculating', 'desc' => ''];
    }

    public static function get(string $key): array
    {
        return self::P[$key];
    }

    public static function exists(string $key): bool
    {
        return isset(self::P[$key]);
    }

    /** @return string[] */
    public static function keys(): array
    {
        return array_keys(self::P);
    }

    /** Random character, preferring ones not yet at the table. */
    public static function randomUnused(array $used): string
    {
        $free = array_values(array_diff(self::keys(), $used));
        $pool = $free ?: self::keys();
        return $pool[random_int(0, count($pool) - 1)];
    }

    public static function publicList(): array
    {
        $out = [];
        foreach (self::P as $k => $p) {
            $out[] = ['key' => $k, 'name' => $p['name'], 'title' => $p['title'], 'avatar' => $p['avatar'], 'color' => $p['color'],
                'style' => $p['style'], 'desc' => $p['desc'], 'pitch' => $p['pitch'], 'rate' => $p['rate']];
        }
        return $out;
    }
}
