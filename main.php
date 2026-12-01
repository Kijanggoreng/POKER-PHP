<?php
declare(strict_types=1);

require __DIR__ . '/config/bootstrap.php';

if (isset($_GET['api'])) {
    \App\Game\Api::handle((string)$_GET['api']);
    exit;
}
$cfg = require __DIR__ . '/config/game.php';
$nonce = base64_encode(random_bytes(16));
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-$nonce'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; "
    . "connect-src 'self'; worker-src 'self'; manifest-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
$boot = json_encode(['start' => $cfg['start_chips'], 'stakes' => $cfg['stakes'], 'avatars' => $cfg['avatars'], 'version' => $cfg['version'],
    'profiles' => \App\AI\Profiles::publicList()], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
$v = rawurlencode($cfg['version']);
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0b1d17">
<meta name="description" content="POKER: a free play-money Texas Hold'em game with 14 AI characters.">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<title>POKER</title>
<link rel="manifest" href="manifest.webmanifest">
<link rel="icon" href="public/icons/icon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="public/icons/icon-192.png">
<link rel="stylesheet" href="public/css/game.css?v=<?= $v ?>">
</head>
<body data-theme="emerald">
<div id="app">
  <div id="splash" aria-hidden="true"><b>♠</b><i></i></div>

  <section id="menu" class="screen on">
    <div class="drift" aria-hidden="true"></div>
    <h1 class="logo" aria-label="Poker"><span>P</span><span>O</span><span>K</span><span>E</span><span>R</span></h1>
    <div class="art" id="art" aria-hidden="true"></div>
    <nav class="menu-nav">
      <button class="btn big" id="m-continue" data-i18n="cont" hidden>CONTINUE</button>
      <button class="btn big gold" id="m-play" data-i18n="play">PLAY</button>
      <button class="btn big" id="m-opps" data-i18n="chars">CHARACTERS</button>
      <button class="btn big" id="m-stats" data-i18n="stats">STATS</button>
      <button class="btn big" id="m-howto" data-i18n="howto">HOW TO PLAY</button>
      <button class="btn big" id="m-settings" data-i18n="settings">SETTINGS</button>
      <button class="btn big ghost" id="m-about" data-i18n="about">ABOUT</button>
    </nav>
    <p class="foot18">18+ · Play money only · No real gambling · v<?= htmlspecialchars($cfg['version']) ?></p>
  </section>

  <section id="config" class="screen">
    <div class="drift" aria-hidden="true"></div>
    <div class="cfg-wrap">
      <h2 data-i18n="cTitle">Set up your table</h2>
      <div class="cfg-grid">
        <div class="col">
          <div class="panel"><h3 data-i18n="cS4">Your player</h3>
            <div class="me-row"><button class="avbtn" id="c-av" aria-label="Avatar">😎</button><input id="c-name" class="ktext" maxlength="14" autocomplete="off" spellcheck="false"></div>
            <div id="av-grid" class="av-grid" hidden></div>
          </div>
          <div class="panel"><h3 data-i18n="cS1">1 · Table stakes</h3><p class="muted" data-i18n="cStart">You always start with $1,000.</p><div id="stakes" class="stakes"></div></div>
          <div class="panel"><h3 data-i18n="cRules">Match rules</h3><div id="rules"></div></div>
        </div>
        <div class="col">
          <div class="panel"><h3 data-i18n="cS2">2 · AI difficulty</h3>
            <div class="lvl-read"><span id="lvl-num">5</span><span id="lvl-name">MEDIUM</span></div>
            <div id="lvl"></div>
            <div class="presets"><button class="btn" data-lvl="2" data-i18n="dEasy">EASY</button><button class="btn" data-lvl="5" data-i18n="dMed">MEDIUM</button><button class="btn" data-lvl="8" data-i18n="dHard">HARD</button><button class="btn danger" data-lvl="10" data-i18n="dImp">IMPOSSIBLE</button></div>
            <p id="lvl-desc" class="muted"></p>
          </div>
          <div class="panel"><h3><span data-i18n="cS3">3 · Opponents</span> <span class="muted" id="cnt-note"></span></h3>
            <div class="stepper"><button class="btn" id="cnt-minus" aria-label="-">−</button><b id="cnt">5</b><button class="btn" id="cnt-plus" aria-label="+">+</button></div>
            <div class="spre"><button class="btn sp" data-p="random" data-i18n="pMix">Mix</button><button class="btn sp" data-p="clones" data-i18n="pClones">Clones</button><button class="btn sp" data-p="sharks" data-i18n="pSharks">Sharks</button><button class="btn sp" data-p="fish" data-i18n="pFish">Fish</button><button class="btn sp" data-p="chaos" data-i18n="pChaos">Chaos</button></div>
            <div id="slots" class="slots"></div><p class="muted" data-i18n="cOppNote"></p>
          </div>
        </div>
      </div>
      <div class="cfg-foot"><button class="btn" id="c-back" data-i18n="back">BACK</button><p id="c-err" class="err" role="alert"></p><button class="btn big gold" id="c-play" data-i18n="play">PLAY</button></div>
    </div>
  </section>

  <section id="game" class="screen">
    <header class="hud">
      <button class="icon" id="g-pause" aria-label="Pause">☰</button>
      <div class="hud-mid"><b id="g-hand">Hand 1</b><span id="g-blinds">$10 / $20</span></div>
      <div class="hud-r"><button class="icon" id="g-emote" aria-label="Emotes">😎</button><button class="icon" id="g-sound" aria-label="Sound">🔊</button></div>
    </header>
    <div id="ticker" class="ticker" aria-live="polite"></div>
    <div class="felt-area" id="area">
      <div class="table" id="table"><div class="table-ring"></div><div class="light"></div></div>
      <div class="deck" id="deck"><div class="card back-only"><div class="inner"><div class="face back"></div></div></div></div>
      <div class="pot" id="pot"><div class="chip" style="--c:#b3202a"></div><div><small data-i18n="pot">POT</small><b id="pot-amt">$0</b></div></div>
      <div class="board" id="board"></div>
      <div class="dbtn" id="dbtn">D</div>
      <div class="banner" id="banner"></div>
      <div class="review" id="review"></div>
      <div class="emotes" id="emotes"><button>😎</button><button>😂</button><button>😡</button><button>👏</button><button>😭</button><button>🤔</button></div>
    </div>
    <footer class="ctl" id="ctl"></footer>
  </section>

  <div id="flash"></div>
  <div id="curtain"></div>
  <div id="modal" class="modal" hidden><div class="sheet" id="sheet"></div></div>
  <div id="tour" class="tour" hidden><div class="spot" id="spot"></div><div class="tip" id="tip"></div></div>
  <div id="kit-layer"></div>
  <div id="toast" class="toast"></div>
</div>
<script nonce="<?= $nonce ?>">window.POKER_BOOT = <?= $boot ?>;</script>
<?php foreach (['i18n', 'lang-en', 'lang-id', 'lang-more', 'audio', 'lines', 'kit', 'art', 'game', 'ui'] as $js): ?>
<script src="public/js/<?= $js ?>.js?v=<?= $v ?>"></script>
<?php endforeach; ?>
</body>
</html>
