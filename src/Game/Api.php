<?php
declare(strict_types=1);

namespace App\Game;

final class Api
{
    public static function handle(string $name): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        if ($name === 'health') {
            echo json_encode(['ok' => true, 'php' => PHP_VERSION]);
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'method']);
            return;
        }
        if (($_SERVER['HTTP_X_POKER'] ?? '') !== '1') {      // CSRF guard: browsers will not add this header cross-site
            http_response_code(403);
            echo json_encode(['error' => 'forbidden']);
            return;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        session_name('POKERSESS');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
        session_start();
        try {
            $now = microtime(true);
            $rl = array_values(array_filter($_SESSION['rl'] ?? [], fn($t) => $now - $t < 10));
            if (count($rl) >= 60) {
                $_SESSION['rl'] = $rl;
                session_write_close();
                http_response_code(429);
                echo json_encode(['error' => 'rate']);
                return;
            }
            $rl[] = $now;
            $_SESSION['rl'] = $rl;
            $raw = file_get_contents('php://input', false, null, 0, 20001);
            if ($raw !== false && strlen($raw) > 20000) {
                throw new \DomainException('too_big');
            }
            $in = json_decode($raw === false || $raw === '' ? '{}' : $raw, true);
            $in = is_array($in) ? $in : [];
            $cfg = require dirname(__DIR__, 2) . '/config/game.php';
            /** @var Game|null $g */
            $g = $_SESSION['game'] ?? null;

            switch ($name) {
                case 'new':
                    $level = (int)($in['level'] ?? 0);
                    $sb = (int)($in['sb'] ?? 0);
                    $bb = (int)($in['bb'] ?? 0);
                    $slots = $in['opponents'] ?? array_fill(0, 5, ['char' => 'random', 'level' => null]);
                    if (!is_array($slots) || count($slots) < 1 || count($slots) > 8) {
                        throw new \DomainException('bad_opps');
                    }
                    $clean = [];
                    foreach ($slots as $sl) {
                        if (!is_array($sl)) {
                            throw new \DomainException('bad_opp');
                        }
                        $ch = (string)($sl['char'] ?? 'random');
                        if ($ch !== 'random' && !\App\AI\Profiles::exists($ch)) {
                            throw new \DomainException('bad_opp');
                        }
                        $lv = isset($sl['level']) && $sl['level'] !== null && $sl['level'] !== '' ? (int)$sl['level'] : null;
                        if ($lv !== null && ($lv < 1 || $lv > 10)) {
                            throw new \DomainException('bad_level');
                        }
                        $clean[] = ['char' => $ch, 'level' => $lv];
                    }
                    $every = (int)($in['blindEvery'] ?? 0);
                    if (!in_array($every, [0, 5, 10, 15], true)) {
                        throw new \DomainException('bad_blind');
                    }
                    $ok = false;
                    foreach ($cfg['stakes'] as $s) {
                        if ($s['sb'] === $sb && $s['bb'] === $bb && $bb * 10 <= $cfg['start_chips']) {
                            $ok = true;
                        }
                    }
                    if (!$ok || $level < 1 || $level > 10) {
                        throw new \DomainException('bad_config');
                    }
                    [$nm, $av] = self::cleanProfile($in, $cfg);
                    $g = new Game($sb, $bb, $level, ['opponents' => $clean, 'blindEvery' => $every, 'coach' => !empty($in['coach']), 'playerName' => $nm, 'playerAvatar' => $av]);
                    $events = $g->startHand();
                    $out = ['state' => $g->view(), 'events' => $events];
                    break;
                case 'state':
                    $out = ['state' => $g ? $g->view() : null, 'events' => []];
                    break;
                case 'next':
                    if (!$g || !$g->handOver || $g->gameOver) {
                        throw new \DomainException('no_next');
                    }
                    $events = $g->startHand();
                    $out = ['state' => $g->view(), 'events' => $events];
                    break;
                case 'action':
                    if (!$g) {
                        throw new \DomainException('no_game');
                    }
                    $type = (string)($in['type'] ?? '');
                    $events = $g->humanAct($type, (int)($in['amount'] ?? 0));
                    $out = ['state' => $g->view(), 'events' => $events];
                    break;
                case 'profile':
                    if (!$g) {
                        throw new \DomainException('no_game');
                    }
                    [$nm, $av] = self::cleanProfile($in, $cfg);
                    $g->setProfile($nm, $av);
                    $out = ['state' => $g->view(), 'events' => []];
                    break;
                case 'coach':
                    if (!$g) {
                        throw new \DomainException('no_game');
                    }
                    $g->coach = !empty($in['on']);
                    $out = ['state' => $g->view(), 'events' => []];
                    break;
                case 'quit':
                    $g = null;
                    $out = ['ok' => true];
                    break;
                default:
                    throw new \DomainException('bad_endpoint');
            }
            $_SESSION['game'] = $g;
            session_write_close();
            echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (\DomainException $e) {
            http_response_code(400);
            echo json_encode(['error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            error_log('[poker] ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
            http_response_code(500);
            echo json_encode(['error' => 'server']);
        }
    }

    /** @return array{0:string,1:string} sanitised [name, avatar] */
    private static function cleanProfile(array $in, array $cfg): array
    {
        $nm = preg_replace('/[^\p{L}\p{N} _.\-]/u', '', (string)($in['name'] ?? '')) ?? '';
        $chars = preg_split('//u', trim($nm), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $nm = implode('', array_slice($chars, 0, 14));
        $av = (string)($in['avatar'] ?? '');
        return [$nm, in_array($av, $cfg['avatars'], true) ? $av : ''];
    }
}
