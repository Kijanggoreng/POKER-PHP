<?php
declare(strict_types=1);

namespace App\Game;

use App\AI\Bot;
use App\AI\Equity;
use App\AI\Profiles;
use App\Poker\Board;
use App\Poker\Deck;
use App\Poker\HandEvaluator;
use App\Poker\SidePots;
use App\Poker\StartingHand;

/** Authoritative Texas Hold'em table for 2-9 players. Seat 0 is the human (unless autoplay). */
final class Game
{
    public const START = 1000;
    private const BLIND_STEPS = [1, 2, 3, 4, 6, 8, 12, 16];

    public array $players = [];
    public array $board = [];
    public int $dealer = -1;
    public int $street = 0;          // 0 preflop, 1 flop, 2 turn, 3 river, 4 showdown
    public int $currentBet = 0;
    public int $minRaise = 0;
    public int $toAct = -1;
    public bool $handOver = true;
    public bool $gameOver = false;
    public int $handNo = 0;
    public int $sbSeat = -1;
    public int $bbSeat = -1;
    public array $stats = [];
    public array $results = [];
    public array $revealed = [];
    public int $botErrors = 0;
    public string $lastBotError = '';
    public bool $coach = true;
    public int $blindEvery = 0;
    public int $blindIdx = 0;
    public int $placement = 0;
    private string $playerName = '';
    private string $playerAvatar = '';

    private Deck $deck;
    private array $events = [];
    private array $hist = [];
    private int $baseSb;
    private int $baseBb;
    private bool $autoplay;

    /**
     * @param array{autoplay?:bool,blindEvery?:int,coach?:bool,opponents?:array<int,array{char?:string,level?:?int}>} $opts
     */
    public function __construct(public int $sb, public int $bb, public int $level, array $opts = [])
    {
        $this->baseSb = $sb;
        $this->baseBb = $bb;
        $this->autoplay = !empty($opts['autoplay']);
        $this->blindEvery = max(0, (int)($opts['blindEvery'] ?? 0));
        $this->coach = (bool)($opts['coach'] ?? true);
        $this->playerName = (string)($opts['playerName'] ?? '');
        $this->playerAvatar = (string)($opts['playerAvatar'] ?? '');
        $this->deck = new Deck();
        $slots = $opts['opponents'] ?? array_fill(0, 5, ['char' => 'random', 'level' => null]);

        $this->players[] = $this->makePlayer(0, $this->autoplay ? 'shark' : null, null);
        $used = [];
        foreach (array_values($slots) as $i => $sl) {
            $key = (string)($sl['char'] ?? 'random');
            if ($key === 'random' || !Profiles::exists($key)) {
                $key = Profiles::randomUnused($used);
            }
            $used[] = $key;
            $lv = isset($sl['level']) && $sl['level'] ? max(1, min(10, (int)$sl['level'])) : null;
            $this->players[] = $this->makePlayer($i + 1, $key, $lv);
        }
        // Number duplicates so identical characters can be told apart.
        $total = array_count_values(array_column($this->players, 'profile'));
        $seen = [];
        foreach ($this->players as $i => $p) {
            if ($p['profile'] !== '' && $total[$p['profile']] > 1) {
                $seen[$p['profile']] = ($seen[$p['profile']] ?? 0) + 1;
                $this->players[$i]['name'] .= ' ' . $seen[$p['profile']];
            }
        }
        $robots = 0;
        foreach ($this->players as $i => $p) {
            if (!$p['human'] && $p['level'] >= 10) {          // level 10 bots are identical machines
                $robots++;
                $this->players[$i]['name'] = 'Unit-' . str_pad((string)$robots, 2, '0', STR_PAD_LEFT);
                $this->players[$i]['title'] = 'The Machine';
                $this->players[$i]['avatar'] = '🤖';
                $this->players[$i]['color'] = '#7f8c9b';
                $this->players[$i]['style'] = 'Calculating';
                $this->players[$i]['desc'] = '';
            }
        }
        foreach ($this->players as $p) {
            $this->stats[$p['seat']] = ['hands' => 0, 'vpip' => 0, 'pfr' => 0, 'bets' => 0, 'calls' => 0, 'folds' => 0, 'faced' => 0, 'tilt' => 0.0];
        }
    }

    private function makePlayer(int $seat, ?string $profile, ?int $level): array
    {
        $base = ['seat' => $seat, 'chips' => self::START, 'hole' => [], 'bet' => 0, 'total' => 0,
            'folded' => false, 'allIn' => false, 'out' => false, 'acted' => false, 'act' => '', 'vpip' => false,
            'level' => $level ?? $this->level];
        if ($profile === null) {
            return $base + ['name' => $this->playerName !== '' ? $this->playerName : 'You', 'title' => 'Player', 'avatar' => $this->playerAvatar !== '' ? $this->playerAvatar : '😎', 'color' => '#d4af37',
                'style' => '', 'desc' => '', 'profile' => '', 'human' => true];
        }
        $p = Profiles::get($profile);
        return $base + ['name' => $p['name'], 'title' => $p['title'], 'avatar' => $p['avatar'], 'color' => $p['color'],
            'style' => $p['style'], 'desc' => $p['desc'], 'profile' => $profile, 'human' => false];
    }

    /** Change the human's display name/avatar (already validated by the API). */
    public function setProfile(string $name, string $avatar): void
    {
        $h = $this->humanSeat();
        if ($h < 0) {
            return;
        }
        if ($name !== '') {
            $this->players[$h]['name'] = $name;
        }
        if ($avatar !== '') {
            $this->players[$h]['avatar'] = $avatar;
        }
    }

    public function humanSeat(): int
    {
        foreach ($this->players as $p) {
            if ($p['human']) {
                return $p['seat'];
            }
        }
        return -1;
    }

    // ------------------------------------------------------------------ helpers

    public function pot(): int
    {
        $t = 0;
        foreach ($this->players as $p) {
            $t += $p['total'];
        }
        return $t;
    }

    /** @return int[] */
    private function live(): array
    {
        $o = [];
        foreach ($this->players as $p) {
            if (!$p['out'] && !$p['folded']) {
                $o[] = $p['seat'];
            }
        }
        return $o;
    }

    private function inGameCount(): int
    {
        $n = 0;
        foreach ($this->players as $p) {
            if (!$p['out']) {
                $n++;
            }
        }
        return $n;
    }

    private function countCanAct(): int
    {
        $n = 0;
        foreach ($this->players as $p) {
            if (!$p['out'] && !$p['folded'] && !$p['allIn']) {
                $n++;
            }
        }
        return $n;
    }

    private function nextInGame(int $from): int
    {
        $n = count($this->players);
        for ($i = 1; $i <= $n; $i++) {
            $s = ($from + $i + $n) % $n;
            if (!$this->players[$s]['out']) {
                return $s;
            }
        }
        return -1;
    }

    private function nextToAct(int $from): int
    {
        $n = count($this->players);
        for ($i = 1; $i <= $n; $i++) {
            $s = ($from + $i) % $n;
            $p = $this->players[$s];
            if (!$p['out'] && !$p['folded'] && !$p['allIn'] && (!$p['acted'] || $p['bet'] < $this->currentBet)) {
                return $s;
            }
        }
        return -1;
    }

    private function snap(): array
    {
        $bets = 0;
        $o = ['chips' => [], 'bets' => [], 'folded' => [], 'allIn' => [], 'out' => [], 'acts' => []];
        foreach ($this->players as $p) {
            $bets += $p['bet'];
            $o['chips'][] = $p['chips'];
            $o['bets'][] = $p['bet'];
            $o['folded'][] = $p['folded'];
            $o['allIn'][] = $p['allIn'];
            $o['out'][] = $p['out'];
            $o['acts'][] = $p['act'];
        }
        $o['pot'] = $this->pot() - $bets;
        $o['dealer'] = $this->dealer;
        $o['turn'] = $this->toAct;
        return $o;
    }

    private function ev(string $t, array $d = []): void
    {
        $this->events[] = ['t' => $t] + $d + ['snap' => $this->snap()];
    }

    private function takeEvents(): array
    {
        $e = $this->events;
        $this->events = [];
        return $e;
    }

    private function put(int $seat, int $amt): void
    {
        $amt = min($amt, $this->players[$seat]['chips']);
        $this->players[$seat]['chips'] -= $amt;
        $this->players[$seat]['bet'] += $amt;
        $this->players[$seat]['total'] += $amt;
        if ($this->players[$seat]['chips'] === 0) {
            $this->players[$seat]['allIn'] = true;
        }
    }

    // ------------------------------------------------------------------ hand flow

    public function startHand(): array
    {
        $this->events = [];
        $this->hist = [];
        $this->results = [];
        $this->revealed = [];
        foreach ($this->players as $i => $p) {
            if ($p['chips'] <= 0) {
                $this->players[$i]['out'] = true;
            }
        }
        $h = $this->humanSeat();
        if ($this->inGameCount() < 2 || ($h >= 0 && $this->players[$h]['out'])) {
            $this->gameOver = true;
            $this->handOver = true;
            return [];
        }
        $blindUp = false;
        if ($this->blindEvery > 0) {
            $idx = min(count(self::BLIND_STEPS) - 1, intdiv($this->handNo, $this->blindEvery));
            $blindUp = $idx > $this->blindIdx;
            $this->blindIdx = $idx;
            $this->sb = $this->baseSb * self::BLIND_STEPS[$idx];
            $this->bb = $this->baseBb * self::BLIND_STEPS[$idx];
        }
        $this->handNo++;
        $this->handOver = false;
        $this->street = 0;
        $this->board = [];
        $this->currentBet = 0;
        foreach ($this->players as $i => $p) {
            $this->players[$i]['hole'] = [];
            $this->players[$i]['bet'] = 0;
            $this->players[$i]['total'] = 0;
            $this->players[$i]['folded'] = $p['out'];
            $this->players[$i]['allIn'] = false;
            $this->players[$i]['acted'] = false;
            $this->players[$i]['act'] = '';
            $this->players[$i]['vpip'] = false;
            if (!$p['out']) {
                $this->stats[$i]['hands']++;
            }
        }
        $this->dealer = $this->nextInGame($this->dealer < 0 ? -1 : $this->dealer);
        if ($this->inGameCount() === 2) {
            $this->sbSeat = $this->dealer;
            $this->bbSeat = $this->nextInGame($this->dealer);
        } else {
            $this->sbSeat = $this->nextInGame($this->dealer);
            $this->bbSeat = $this->nextInGame($this->sbSeat);
        }
        $this->deck = new Deck();
        $this->deck->shuffle();

        $n = count($this->players);
        $order = [];
        for ($i = 0; $i < $n; $i++) {
            $x = ($this->sbSeat + $i) % $n;
            if (!$this->players[$x]['out']) {
                $order[] = $x;
            }
        }
        for ($r = 0; $r < 2; $r++) {
            foreach ($order as $x) {
                $this->players[$x]['hole'][] = $this->deck->deal();
            }
        }
        $this->ev('hand', ['handNo' => $this->handNo, 'dealer' => $this->dealer, 'sb' => $this->sbSeat, 'bb' => $this->bbSeat,
            'sbAmt' => $this->sb, 'bbAmt' => $this->bb, 'blindUp' => $blindUp, 'order' => $order,
            'hole' => $h >= 0 ? $this->players[$h]['hole'] : []]);

        $this->postBlind($this->sbSeat, $this->sb, 'SB');
        $this->postBlind($this->bbSeat, $this->bb, 'BB');
        $this->currentBet = $this->bb;
        $this->minRaise = $this->bb;
        $this->toAct = $this->nextToAct($this->bbSeat);
        if ($this->toAct < 0) {
            $this->endStreet();
        }
        $this->runBots();
        return $this->takeEvents();
    }

    private function postBlind(int $seat, int $amt, string $tag): void
    {
        $this->put($seat, $amt);
        $this->players[$seat]['act'] = $tag . ' ' . $this->players[$seat]['bet'];
        $this->ev('blind', ['seat' => $seat, 'label' => $this->players[$seat]['act']]);
    }

    /** Player action from the human seat. Returns the animation events. */
    public function humanAct(string $type, int $amount = 0): array
    {
        $this->events = [];
        $this->act($this->humanSeat(), $type, $amount);
        $this->runBots();
        return $this->takeEvents();
    }

    private function runBots(): void
    {
        $guard = 0;
        while (!$this->handOver && $this->toAct >= 0 && !$this->players[$this->toAct]['human']) {
            if (++$guard > 1200) {
                throw new \RuntimeException('Bot loop guard tripped');
            }
            $seat = $this->toAct;
            try {
                $lvl = $this->players[$seat]['level'];
                $d = Bot::decide($this->botView($seat), $lvl >= 10 ? Profiles::robot() : Profiles::get($this->players[$seat]['profile']), $lvl);
                $this->act($seat, $d['type'], $d['amount'] ?? 0, $d['tag'] ?? '');
            } catch (\Throwable $e) {
                $this->botErrors++;
                $this->lastBotError = $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine();
                $L = $this->legal($seat);
                $this->act($seat, $L['canCheck'] ? 'check' : 'fold');
            }
        }
    }

    public function legal(int $seat): array
    {
        $p = $this->players[$seat];
        $toCall = max(0, $this->currentBet - $p['bet']);
        $max = $p['bet'] + $p['chips'];
        $canRaise = !$p['acted'] && $max > $this->currentBet;
        return [
            'canFold' => $toCall > 0,
            'canCheck' => $toCall === 0,
            'toCall' => $toCall,
            'call' => min($toCall, $p['chips']),
            'canRaise' => $canRaise,
            'raiseMin' => min($this->currentBet + $this->minRaise, $max),
            'raiseMax' => $max,
            'isBet' => $this->currentBet === 0,
        ];
    }

    /** What a bot's table talk should suggest. Real signal at low levels, poker face at high levels. */
    private function moodFor(string $tag, int $seat): string
    {
        $p = $this->players[$seat];
        if ($p['human'] || $p['profile'] === '') {
            return 'neutral';
        }
        if ($p['level'] >= 10) {
            return 'neutral';
        }
        $prof = Profiles::get($p['profile']);
        if (in_array($tag, ['value', 'nuts'], true)) {
            $real = 'confident';
        } elseif (in_array($tag, ['bluff', 'semibluff', 'cbet', 'weakcall', 'weak', 'steal', 'trap', 'fold'], true)) {
            $real = 'nervous';
        } else {
            $real = 'neutral';
        }
        $r = mt_rand() / mt_getrandmax();
        if ($r < 0.12 + 0.07 * ($p['level'] - 1)) {
            return 'neutral';
        }
        if ((mt_rand() / mt_getrandmax()) < $prof['liar'] * 0.6) {
            return $real === 'confident' ? 'nervous' : ($real === 'nervous' ? 'confident' : 'neutral');
        }
        return $real;
    }

    public function act(int $seat, string $type, int $amount = 0, string $tag = ''): void
    {
        if ($this->handOver || $seat !== $this->toAct) {
            throw new \DomainException('not_turn');
        }
        $L = $this->legal($seat);
        if ($type === 'allin') {
            if ($L['canRaise']) {
                $type = 'raise';
                $amount = $L['raiseMax'];
            } elseif ($L['call'] > 0) {
                $type = 'call';
            } else {
                throw new \DomainException('nothing_allin');
            }
        }
        if ($L['toCall'] > 0) {
            $this->stats[$seat]['faced']++;
        }
        $potBefore = $this->pot();
        $label = '';
        switch ($type) {
            case 'fold':
                if (!$L['canFold']) {
                    throw new \DomainException('cant_fold');
                }
                $this->players[$seat]['folded'] = true;
                $this->stats[$seat]['folds']++;
                $label = 'FOLD';
                break;
            case 'check':
                if (!$L['canCheck']) {
                    throw new \DomainException('cant_check');
                }
                $label = 'CHECK';
                break;
            case 'call':
                if ($L['call'] <= 0) {
                    throw new \DomainException('nothing_call');
                }
                $this->put($seat, $L['call']);
                $this->stats[$seat]['calls']++;
                $this->markVpip($seat);
                $label = $this->players[$seat]['allIn'] ? 'ALL-IN ' . $this->players[$seat]['bet'] : 'CALL ' . $this->players[$seat]['bet'];
                break;
            case 'raise':
                if (!$L['canRaise']) {
                    throw new \DomainException('cant_raise');
                }
                if ($amount > $L['raiseMax'] || $amount <= $this->currentBet) {
                    throw new \DomainException('bad_raise');
                }
                if ($amount < $L['raiseMin'] && $amount !== $L['raiseMax']) {
                    throw new \DomainException('raise_min');
                }
                $this->put($seat, $amount - $this->players[$seat]['bet']);
                $size = $amount - $this->currentBet;
                if ($size >= $this->minRaise) {
                    $this->minRaise = $size;
                    foreach ($this->players as $i => $q) {
                        if ($i !== $seat && !$q['out'] && !$q['folded'] && !$q['allIn']) {
                            $this->players[$i]['acted'] = false;
                        }
                    }
                }
                $prefix = $L['isBet'] ? 'BET ' : 'RAISE ';
                $this->currentBet = $amount;
                $label = $this->players[$seat]['allIn'] ? 'ALL-IN ' . $amount : $prefix . $amount;
                $this->stats[$seat]['bets']++;
                if ($this->street === 0) {
                    $this->stats[$seat]['pfr']++;
                }
                $this->markVpip($seat);
                break;
            default:
                throw new \DomainException('bad_action');
        }
        $this->players[$seat]['acted'] = true;
        $this->players[$seat]['act'] = $label;
        $this->hist[] = ['seat' => $seat, 'type' => $type, 'street' => $this->street, 'amt' => $this->players[$seat]['bet'], 'pot' => $potBefore, 'to' => $L['toCall']];
        $this->ev('action', ['seat' => $seat, 'type' => $type, 'label' => $label, 'mood' => $this->moodFor($tag, $seat),
            'allIn' => $this->players[$seat]['allIn']]);
        $this->advance();
    }

    private function markVpip(int $seat): void
    {
        if ($this->street === 0 && !$this->players[$seat]['vpip']) {
            $this->players[$seat]['vpip'] = true;
            $this->stats[$seat]['vpip']++;
        }
    }

    private function advance(): void
    {
        if (count($this->live()) === 1) {
            $this->finishByFold();
            return;
        }
        $n = $this->nextToAct($this->toAct);
        if ($n >= 0) {
            $this->toAct = $n;
            return;
        }
        $this->endStreet();
    }

    private function endStreet(): void
    {
        $this->toAct = -1;
        while (true) {
            if ($this->street >= 3) {
                $this->showdown();
                return;
            }
            $this->dealStreet();
            if ($this->countCanAct() >= 2) {
                $this->toAct = $this->nextToAct($this->dealer);
                return;
            }
        }
    }

    private function dealStreet(): void
    {
        $this->street++;
        foreach ($this->players as $i => $p) {
            $this->players[$i]['bet'] = 0;
            $this->players[$i]['acted'] = false;
            if (!$p['folded']) {
                $this->players[$i]['act'] = '';
            }
        }
        $this->currentBet = 0;
        $this->minRaise = $this->bb;
        $this->deck->burn();
        $new = [];
        $count = $this->street === 1 ? 3 : 1;
        for ($i = 0; $i < $count; $i++) {
            $c = $this->deck->deal();
            $this->board[] = $c;
            $new[] = $c;
        }
        $this->ev('street', ['street' => $this->street, 'cards' => $new]);
    }

    private function showdown(): void
    {
        $this->street = 4;
        $live = $this->live();
        $scores = [];
        $reveal = [];
        $hands = [];
        $descs = [];
        $best = [];
        foreach ($live as $s) {
            $cards = array_merge($this->players[$s]['hole'], $this->board);
            $scores[$s] = HandEvaluator::score($cards);
            $reveal[$s] = $this->players[$s]['hole'];
            $descs[$s] = HandEvaluator::descData($scores[$s]);
            $hands[$s] = $descs[$s]['c'];
            $best[$s] = HandEvaluator::bestFive($cards);
        }
        $this->revealed = $live;
        $this->ev('showdown', ['reveal' => $reveal, 'hands' => $hands, 'descs' => $descs, 'best' => $best]);

        $totals = [];
        $folded = [];
        foreach ($this->players as $p) {
            $totals[$p['seat']] = $p['total'];
            $folded[$p['seat']] = $p['folded'];
        }
        $n = count($this->players);
        $gains = array_fill(0, $n, 0);
        $potsOut = [];
        foreach (SidePots::build($totals, $folded) as $pot) {
            $elig = array_values(array_filter($pot['eligible'], fn($s) => isset($scores[$s])));
            if (!$elig) {
                continue;
            }
            $top = max(array_map(fn($s) => $scores[$s], $elig));
            $winners = array_values(array_filter($elig, fn($s) => $scores[$s] === $top));
            usort($winners, fn($a, $b) => (($a - $this->dealer + $n - 1) % $n) <=> (($b - $this->dealer + $n - 1) % $n));
            $share = intdiv($pot['amount'], count($winners));
            $rem = $pot['amount'] % count($winners);
            foreach ($winners as $i => $w) {
                $gains[$w] += $share + ($i < $rem ? 1 : 0);
            }
            $potsOut[] = ['amount' => $pot['amount'], 'winners' => $winners, 'hand' => $hands[$winners[0]], 'desc' => $descs[$winners[0]]];
        }
        $this->finishHand($gains, $potsOut, false);
    }

    private function finishByFold(): void
    {
        $w = $this->live()[0];
        $gains = array_fill(0, count($this->players), 0);
        $gains[$w] = $this->pot();
        $this->finishHand($gains, [['amount' => $this->pot(), 'winners' => [$w], 'hand' => null, 'desc' => null]], true);
    }

    private function finishHand(array $gains, array $pots, bool $byFold): void
    {
        $net = [];
        $startPot = $this->pot();
        // Review needs the final totals and the hole cards, so build it before chips move.
        $review = $this->buildReview($gains, $byFold, $pots);
        foreach ($this->players as $i => $p) {
            $net[$i] = $gains[$i] - $p['total'];
            $this->players[$i]['chips'] += $gains[$i];
            $this->players[$i]['bet'] = 0;
            $this->players[$i]['total'] = 0;
            $this->players[$i]['act'] = $p['folded'] ? 'FOLD' : '';
            if (!$p['out'] && !$p['human']) {
                $t = $this->stats[$i]['tilt'];
                $this->stats[$i]['tilt'] = $net[$i] < -0.12 * self::START ? min(1.0, $t + 0.35) : ($net[$i] > 0 ? $t * 0.8 : $t * 0.92);
            }
        }
        $this->toAct = -1;
        $this->handOver = true;
        $this->results = ['pots' => $pots, 'gains' => $gains, 'net' => $net, 'byFold' => $byFold, 'review' => $review, 'potSize' => $startPot];
        $h = $this->humanSeat();
        $alive = 0;
        foreach ($this->players as $p) {
            if ($p['chips'] > 0) {
                $alive++;
            }
        }
        if ($alive < 2 || ($h >= 0 && $this->players[$h]['chips'] <= 0)) {
            $this->gameOver = true;
            if ($h >= 0) {
                $this->placement = $this->players[$h]['chips'] > 0 ? 1 : $alive + 1;
            }
        }
        $this->ev('award', ['pots' => $pots, 'gains' => $gains, 'net' => $net, 'byFold' => $byFold, 'review' => $review, 'gameOver' => $this->gameOver]);
    }

    // ------------------------------------------------------------------ post-hand review ("what if")

    /** Board as it would have been completed from the (unseen) deck, used for "what if" commentary only. */
    private function runout(): array
    {
        $b = $this->board;
        $plan = [0 => [3, 1, 1], 3 => [1, 1], 4 => [1]][count($b)] ?? [];
        $peek = $this->deck->peek(10);
        $i = 0;
        foreach ($plan as $cnt) {
            $i++;                          // burn card
            for ($k = 0; $k < $cnt; $k++) {
                $b[] = $peek[$i++];
            }
        }
        return $b;
    }

    private function buildReview(array $gains, bool $byFold, array $pots): array
    {
        $h = $this->humanSeat();
        if ($h < 0 || $this->autoplay || $this->players[$h]['hole'] === []) {
            return [];
        }
        $me = $this->players[$h];
        $full = $this->runout();
        $mySc = HandEvaluator::score(array_merge($me['hole'], $full));
        $myDesc = HandEvaluator::describe($mySc);
        $liveBest = ['sc' => -1, 'name' => '', 'desc' => ''];
        $foldBest = ['sc' => -1, 'name' => '', 'desc' => ''];
        foreach ($this->players as $p) {
            if ($p['seat'] === $h || $p['hole'] === []) {
                continue;
            }
            $sc = HandEvaluator::score(array_merge($p['hole'], $full));
            $info = ['sc' => $sc, 'name' => $p['name'], 'desc' => HandEvaluator::describe($sc)];
            if ($p['folded']) {
                if ($sc > $foldBest['sc']) {
                    $foldBest = $info;
                }
            } elseif ($sc > $liveBest['sc']) {
                $liveBest = $info;
            }
        }
        $out = [];
        $won = $gains[$h] > 0;
        $md = HandEvaluator::descData($mySc);
        $ld = $liveBest['sc'] >= 0 ? HandEvaluator::descData($liveBest['sc']) : null;
        if ($me['folded']) {
            if ($ld !== null) {
                $p = ['n' => $liveBest['name'], 'm' => $md, 't' => $ld];
                $out[] = ['kind' => $mySc > $liveBest['sc'] ? 'regret' : ($mySc === $liveBest['sc'] ? 'info' : 'good'),
                    'key' => $mySc > $liveBest['sc'] ? 'regret' : ($mySc === $liveBest['sc'] ? 'split' : 'good'), 'p' => $p];
            }
        } elseif ($won) {
            if ($byFold) {
                if ($foldBest['sc'] > $mySc) {
                    $out[] = ['kind' => 'bluff', 'key' => 'bluff', 'p' => ['n' => $foldBest['name'], 'm' => $md, 't' => HandEvaluator::descData($foldBest['sc'])]];
                } else {
                    $out[] = ['kind' => 'info', 'key' => 'free', 'p' => []];
                }
            } elseif ($md['c'] >= 6) {
                $out[] = ['kind' => 'good', 'key' => 'monster', 'p' => ['m' => $md]];
            }
        } elseif (!$byFold) {
            $wn = $this->players[$pots[0]['winners'][0]]['name'];
            $p = ['n' => $wn, 'm' => $md, 't' => $pots[0]['desc']];
            if ($md['c'] >= 4) {
                $out[] = ['kind' => 'regret', 'key' => 'beat', 'p' => $p];
            } elseif ($me['total'] >= 0.4 * self::START) {
                $out[] = ['kind' => 'info', 'key' => 'expensive', 'p' => $p];
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------ coach

    private function coachInfo(): ?array
    {
        $h = $this->humanSeat();
        if (!$this->coach || $h < 0 || $this->handOver || $this->autoplay) {
            return null;
        }
        $p = $this->players[$h];
        if ($p['folded'] || $p['hole'] === []) {
            return null;
        }
        $board = $this->board;
        $nOpp = max(1, count($this->live()) - 1);
        $eq = Equity::estimate($p['hole'], $board, $nOpp, 260, [], 80);
        $pct = StartingHand::percentile($p['hole'][0], $p['hole'][1]);
        if (count($board) >= 3) {
            $sc = HandEvaluator::score(array_merge($p['hole'], $board));
            $d = HandEvaluator::descData($sc);
            $cat = min(8, $d['c']);
            $hand = ['d' => $d];
        } else {
            $a = $p['hole'][0] % 13 + 2;
            $b = $p['hole'][1] % 13 + 2;
            $cat = $a === $b ? 1 : 0;
            $hand = ['pre' => $a === $b ? ['pair' => $a] : ['hi' => max($a, $b), 'lo' => min($a, $b), 'suited' => intdiv($p['hole'][0], 13) === intdiv($p['hole'][1], 13)]];
        }
        $tier = $pct <= 0.03 ? 'premium' : ($pct <= 0.10 ? 'strong' : ($pct <= 0.30 ? 'playable' : ($pct <= 0.55 ? 'marginal' : 'weak')));
        $outs = Board::outs($p['hole'], $board);
        $toCall = max(0, $this->currentBet - $p['bet']);
        $need = $toCall > 0 ? $toCall / ($this->pot() + $toCall) : null;
        $e = (int)round($eq * 100);
        $n = $need !== null ? (int)round($need * 100) : null;
        if ($need !== null) {
            $tip = $eq >= $need + 0.10 ? 'good' : ($eq >= $need ? 'close' : ($outs['draw'] ? 'baddraw' : 'bad'));
        } else {
            $tip = $eq >= 0.65 ? 'strong' : ($eq >= 0.40 ? 'decent' : 'weak');
        }
        return ['hand' => $hand, 'cat' => $cat, 'equity' => $e, 'need' => $n, 'tier' => count($board) < 3 ? $tier : null,
            'draw' => $outs['draw'], 'outs' => $outs['outs'], 'tip' => $tip, 'tp' => ['eq' => $e, 'need' => $n], 'nOpp' => $nOpp];
    }

    // ------------------------------------------------------------------ views

    /** Only what a bot at $seat is allowed to know. */
    public function botView(int $seat): array
    {
        $p = $this->players[$seat];
        $n = count($this->players);
        $opps = [];
        $raisesPre = 0;
        $limpers = 0;
        $raisers = [];
        $lastRaiser = -1;
        foreach ($this->hist as $h) {
            if ($h['street'] === 0) {
                if ($h['type'] === 'raise') {
                    $raisesPre++;
                    $raisers[] = $h['seat'];
                    $lastRaiser = $h['seat'];
                } elseif ($h['type'] === 'call' && $raisesPre === 0) {
                    $limpers++;
                }
            }
        }
        $order = [];
        for ($i = 0; $i < $n; $i++) {
            $x = ($this->sbSeat + $i) % $n;
            if (!$this->players[$x]['out']) {
                $order[] = $x;
            }
        }
        $posOf = function (int $s) use ($order): float {
            if (count($order) === 2) {
                return $s === $this->dealer ? 1.0 : 0.0;
            }
            $idx = array_search($s, $order, true);
            return $idx === false ? 0.5 : $idx / (count($order) - 1);
        };
        $maxOpp = 0;
        foreach ($this->players as $q) {
            if ($q['seat'] === $seat) {
                continue;
            }
            $pre = false;
            $call = false;
            $as = 0;
            $ap = 0;
            $myRaises = 0;
            foreach ($this->hist as $h) {
                if ($h['seat'] !== $q['seat']) {
                    continue;
                }
                if ($h['type'] === 'raise') {
                    if ($h['street'] === 0) {
                        $pre = true;
                        $myRaises++;
                    } else {
                        $ap++;
                    }
                    if ($h['street'] === $this->street) {
                        $as++;
                    }
                } elseif ($h['type'] === 'call' && $h['street'] === 0) {
                    $call = true;
                }
            }
            if (!$q['out'] && !$q['folded']) {
                $maxOpp = max($maxOpp, $q['chips'] + $q['bet']);
            }
            $opps[$q['seat']] = ['chips' => $q['chips'], 'bet' => $q['bet'], 'folded' => $q['folded'], 'allIn' => $q['allIn'],
                'out' => $q['out'], 'stats' => $this->stats[$q['seat']], 'preRaised' => $pre, 'preCalled' => $call,
                'aggrStreet' => $as, 'aggrPost' => $ap, 'pos' => $posOf($q['seat']),
                'threeBet' => $pre && isset($raisers[0]) && $raisers[0] !== $q['seat']];
        }
        // In position postflop = acts last among live players (first to act is left of the dealer).
        $liveOrder = [];
        for ($i = 1; $i <= $n; $i++) {
            $x = ($this->dealer + $i) % $n;
            if (!$this->players[$x]['out'] && !$this->players[$x]['folded']) {
                $liveOrder[] = $x;
            }
        }
        $behind = 0;
        foreach ($this->players as $q) {
            if ($q['seat'] !== $seat && !$q['out'] && !$q['folded'] && !$q['allIn'] && !$q['acted']) {
                $behind++;
            }
        }
        $stackMine = $p['chips'] + $p['bet'];
        return ['seat' => $seat, 'hole' => $p['hole'], 'board' => $this->board, 'street' => $this->street,
            'pot' => $this->pot(), 'chips' => $p['chips'], 'bet' => $p['bet'], 'currentBet' => $this->currentBet,
            'minRaise' => $this->minRaise, 'bb' => $this->bb, 'pos' => $posOf($seat), 'legal' => $this->legal($seat),
            'opps' => $opps, 'raisesPre' => $raisesPre, 'limpers' => $limpers, 'nLive' => count($this->live()),
            'eff' => $maxOpp > 0 ? min($stackMine, $maxOpp) : $stackMine,
            'isSB' => $seat === $this->sbSeat, 'isBB' => $seat === $this->bbSeat, 'behind' => $behind,
            'ip' => $liveOrder !== [] && end($liveOrder) === $seat, 'iRaisedPre' => $lastRaiser === $seat,
            'tilt' => $this->stats[$seat]['tilt'], 'acts' => $this->hist];
    }

    /** Client-safe state: opponents' hole cards are only included if revealed at showdown. */
    public function view(): array
    {
        $h = $this->humanSeat();
        $players = [];
        foreach ($this->players as $p) {
            $show = $p['human'] || in_array($p['seat'], $this->revealed, true);
            $rt = Bot::rates($this->stats[$p['seat']]);
            $players[] = ['seat' => $p['seat'], 'key' => (!$p['human'] && $p['level'] >= 10) ? 'robot' : $p['profile'], 'name' => $p['name'], 'title' => $p['title'],
                'avatar' => $p['avatar'], 'color' => $p['color'], 'style' => $p['style'], 'desc' => $p['desc'],
                'human' => $p['human'], 'level' => $p['level'], 'chips' => $p['chips'], 'bet' => $p['bet'],
                'folded' => $p['folded'], 'allIn' => $p['allIn'], 'out' => $p['out'], 'act' => $p['act'],
                'hole' => $show ? $p['hole'] : null, 'inHand' => !$p['out'] && !$p['folded'],
                'stat' => ['hands' => $rt['hands'], 'vpip' => round($rt['vpip'], 2), 'pfr' => round($rt['pfr'], 2), 'af' => round($rt['af'], 1)]];
        }
        $every = $this->blindEvery;
        return ['handNo' => $this->handNo, 'street' => $this->street, 'board' => $this->board, 'pot' => $this->pot(),
            'dealer' => $this->dealer, 'sbSeat' => $this->sbSeat, 'bbSeat' => $this->bbSeat, 'toAct' => $this->toAct,
            'handOver' => $this->handOver, 'gameOver' => $this->gameOver, 'sb' => $this->sb, 'bb' => $this->bb,
            'level' => $this->level, 'players' => $players,
            'legal' => ($h >= 0 && $this->toAct === $h && !$this->handOver) ? $this->legal($h) : null,
            'currentBet' => $this->currentBet, 'results' => $this->results, 'bets' => array_sum(array_column($this->players, 'bet')),
            'blindEvery' => $every, 'blindIdx' => $this->blindIdx,
            'handsToBlindUp' => $every > 0 && $this->blindIdx < count(self::BLIND_STEPS) - 1 ? $every - ($this->handNo % $every) : null,
            'coachOn' => $this->coach, 'coach' => $this->coachInfo(), 'placement' => $this->placement, 'total' => count($this->players)];
    }
}
