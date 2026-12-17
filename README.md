<p align="center"><img src="docs/banner.png" alt="POKER: free play-money Texas Hold'em" width="100%"></p>

<h1 align="center">POKER</h1>
<p align="center"><b>Free, play-money Texas Hold'em in PHP + vanilla JavaScript.</b><br>
14 AI characters · difficulty 1&ndash;10 (level 10 is a no-mercy solver) · a coach that teaches · 10 languages · installable PWA</p>

<p align="center">
<a href="https://github.com/Kijanggoreng/POKER-PHP/actions/workflows/ci.yml">
<img alt="CI" src="https://github.com/Kijanggoreng/POKER-PHP/actions/workflows/ci.yml/badge.svg"></a>
<img alt="PHP 8.2+" src="https://img.shields.io/badge/PHP-8.2%2B-777bb4?logo=php&logoColor=white">
<img alt="Vanilla JS" src="https://img.shields.io/badge/JavaScript-vanilla-f7df1e?logo=javascript&logoColor=black">
<img alt="No dependencies" src="https://img.shields.io/badge/runtime%20dependencies-0-2ea44f">
<img alt="Languages" src="https://img.shields.io/badge/languages-10-blue">
<img alt="PWA" src="https://img.shields.io/badge/PWA-installable-5a0fc8">
<a href="LICENSE"><img alt="License" src="https://img.shields.io/badge/license-Apache%202.0-d4af37"></a>
<img alt="Play money only" src="https://img.shields.io/badge/play%20money-only-b3202a">
</p>

> ### Play money only
> POKER is made to be **played for fun and to learn**: poker, game programming, probability and AI. It has **no real-money features** (no payments, wagering, prizes or cash-outs) and none are intended.
> If you modify this code, or use it to run, promote or build a **real-money gambling** game, that is entirely **your own risk and responsibility**. The author is not involved and accepts no liability for any money lost or any claim. See [LICENSE](LICENSE) and [NOTICE](NOTICE).

## Screenshots

<table>
<tr>
<td width="50%"><img src="docs/screenshots/table-desktop.png" alt="Six-player table on desktop"><br><sub><b>The table.</b> Coach strip, three big action buttons, speech bubbles and live stacks.</sub></td>
<td width="50%"><img src="docs/screenshots/gameplay-showdown.png" alt="Showdown with the winning hand highlighted"><br><sub><b>Showdown.</b> Winning cards glow, hand names appear, chips fly to the winner.</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/menu.png" alt="Main menu"><br><sub><b>Main menu.</b> Animated artwork under the title.</sub></td>
<td><img src="docs/screenshots/difficulty-impossible.png" alt="Difficulty slider at level 10, IMPOSSIBLE"><br><sub><b>Setup.</b> Stakes, difficulty 1&ndash;10, up to 8 hand-picked opponents.</sub></td>
</tr>
</table>

<table>
<tr>
<td width="25%"><img src="docs/screenshots/table-mobile.png" alt="Nine-player table on a phone"><br><sub>Phone, 9 players</sub></td>
<td width="25%"><img src="docs/screenshots/raise-panel.png" alt="Raise sizing panel"><br><sub>Raise panel</sub></td>
<td width="25%"><img src="docs/screenshots/guide.png" alt="In-game hand-ranking guide"><br><sub>Hand guide</sub></td>
<td width="25%"><img src="docs/screenshots/settings-sound.png" alt="Settings with four tabs"><br><sub>Settings (4 tabs)</sub></td>
</tr>
</table>
<p><img src="docs/screenshots/table-landscape.png" alt="Phone in landscape" width="60%"></p>

<sub>All screenshots are real captures of the game running in Chromium (`npm run screenshots`).</sub>

## Highlights

- **Real Texas Hold'em engine** in PHP: shuffled 52-card deck (CSPRNG Fisher-Yates), burn cards, blinds, min-raise rules, short all-ins, **side pots**, split pots, odd chips, 2&ndash;9 players. PHP is authoritative; the browser only renders.
- **14 AI characters** with their own style, table talk and tells (the Rock, the Aggressor, the Bluffer, the Mathematician, the Calling Station, the Trapper, the Hothead who tilts, ...). Pick any character per seat, even five identical ones, and give each bot its own level.
- **Difficulty 1&ndash;10** that you can *feel*: a beginner makes mistakes constantly, level 5 plays like a regular casino player, level 9 is an athlete who rarely errs, and **level 10 never makes a mistake** (see below). Difficulty changes decisions only; **bots never see hidden cards or the deck.**
- **A coach that teaches**: your hand, win chance, pot odds, outs and a plain-language tip, plus a "what if" review after you fold (*Good fold!* / *You might have won!* / *Great bluff!*).
- **Custom-built interface**: dropdowns, sliders, switches and tabs are hand-made (no native `select` / `range` / `checkbox`), a clean three-button action bar, pre-moves (Check/Fold, Check, Bet Any), keyboard shortcuts.
- **10 languages**: English (default), Bahasa Indonesia, Espa&ntilde;ol, Portugu&ecirc;s, Fran&ccedil;ais, Deutsch, Русский, 日本語, 简体中文, العربية (right-to-left).
- **Polish**: synthesised jazz-lounge music and effects (no audio files), confetti, animated dealer button, speech bubbles, 38 achievements, stack chart, replay of the last hand, interactive tutorial, themes, accessibility options (four-colour deck, large cards, reduce motion, text size).
- **Installable PWA**, zero runtime dependencies, no database: game state lives in the PHP session.

## The AI: difficulty 1&ndash;10

| Level | Feels like | Plain mistakes | What it does |
|:--:|---|:--:|---|
| 1 | Total beginner | 28% | Hand-category guesswork, no pot odds, bets at random, folds good hands |
| 2 | Beginner | 21% | Same, slightly steadier |
| 3 | Casual | 15% | Starting-hand strength (Chen), still ignores price |
| 4 | Improving | 11% | Monte Carlo equity, position, pot odds |
| **5** | **Regular casino player** | **8%** | Sensible fundamentals, reads raisers a little, light bluffs, still leaks chips |
| 6 | Solid | 5% | Narrows your range from your actions, semi-bluffs, implied odds |
| 7 | Serious | 3% | Position-based open / 3-bet / 4-bet ranges, push/fold, board texture, c-bets, traps |
| 8 | Strong | 1.5% | More simulations, opponent modelling, exploitation |
| **9** | **Athlete** | **0.6%** | Everything above at full strength |
| **10** | **No mercy** | **0%** | A solver: Bayesian range tracking + expected-value maximisation. Every level-10 bot plays identically |

Range reading starts at level 5 and gets sharper every level. **Level 10** (the "Unit-NN" robots) keeps a probability for every hand you could hold, updates it after every public action (strength on that street's board, bet size, position, draws), computes equity against that weighted range (exact on the river), and picks the action with the highest expected value, including fold equity from your calling range. No personality, no tilt, no tells, no mistakes. It still **cannot see hidden cards**: it just calculates better than anyone. Details: [docs/AI.md](docs/AI.md).

## The characters

| | Name | Title | Style |
|:--:|---|---|---|
| 🗿 | **Marcus** | The Rock | Tight and patient |
| 🦈 | **Viktor** | The Aggressor | Loose and relentless |
| 🎭 | **Lola** | The Bluffer | Deceptive |
| 🧮 | **Dr. Ada** | The Mathematician | Pot odds and equity |
| 🐟 | **Big Tony** | The Calling Station | Loose and passive |
| 🦎 | **Kai** | The Adaptive | Reads and adjusts |
| 🤪 | **Crazy Jo** | The Maniac | Chaos incarnate |
| 🐺 | **Nova** | The Shark | Tight-aggressive pro |
| 🦊 | **Renard** | The Trapper | Slow-plays monsters |
| 😤 | **Dante** | The Hothead | Tilts after losses |
| 🐣 | **Timmy** | The Rookie | Nervous newcomer |
| 🎓 | **Prof. Hale** | The Professor | Balanced and theoretical |
| 🧊 | **Ice** | The Iceman | Perfect poker face |
| 👵 | **Nana Rose** | The Sweet Grandma | Sweet but sneaky |

## Quick start

```bash
git clone https://github.com/Kijanggoreng/POKER-PHP.git
cd POKER-PHP
php -S localhost:8000          # PHP 8.2+, nothing to install
```
Open <http://localhost:8000/main.php>.

**No PHP?** `docker compose up --build` then open <http://localhost:8080/main.php>. For frontend work without PHP, `npm run mock` starts a simulated backend.

## Controls

| Key | Action | Key | Action |
|:--:|---|:--:|---|
| `F` | Fold | `G` | Guide |
| `C` | Check / Call | `L` | Hand log |
| `R` | Raise / Bet | `?` | Shortcut list |
| `A` | All-in | `Space` / `Enter` | Next hand / confirm |

## Languages

English is the default; change it in **Settings → Language**. English and Indonesian are complete. The other eight cover the whole in-game UI, coach and review, and fall back to English for long help text, the tutorial and achievement descriptions. Adding a language is one file, see [docs/I18N.md](docs/I18N.md).

## Tests

```bash
npm test             # lint + JS/i18n/dialogue tests + PHP tests + reference models
npm run test:e2e     # real-browser tests (Playwright + Chromium), mock backend by default
E2E_BASE_URL=http://localhost:8000/main.php npm run test:e2e   # ... or against the real PHP server
```

| Layer | What it checks |
|---|---|
| `tests/run.php` | Hand ranking, kickers, ties, deck, side pots, percentiles, draws, and full simulated games at every level 1&ndash;10 (2&ndash;9 players): chips conserved, no duplicate cards, no stuck hands, no bot errors |
| `tests/js/*` | Translation key parity and placeholders, every `t('key')` exists, every language can speak every dialogue category, UI smoke run |
| `tests/reference/*` | Independent Python models of the evaluator, side pots, betting engine and the level-10 solver |
| `tests/e2e/run.py` | 62 browser checks: no console errors, no native form controls, layout margins on phone / tablet / desktop, RTL, a multi-hand play-through |

GitHub Actions runs all of it on PHP 8.2, 8.3 and 8.4. More in [docs/TESTING.md](docs/TESTING.md).

## Deploy

Docker, Apache and nginx recipes are in [docs/DEPLOY.md](docs/DEPLOY.md). Built-in hardening: nonce-based Content-Security-Policy, security headers, HttpOnly + SameSite cookies, CSRF guard, request-size cap, per-session rate limit and server-side validation of every action.

## Project layout

```
main.php              entry point + JSON API router
src/Poker/            Deck, HandEvaluator, SidePots, StartingHand, Board
src/Game/             Game (authoritative rules, review, coach) and Api
src/AI/               Profiles, Equity (Monte Carlo), Bot (levels 1-9), Solver (level 10)
public/js/            i18n + lang-*.js, audio, lines (dialogue), kit (controls), art, game, ui
public/css/           one stylesheet
tests/                php, js, reference (python), e2e (playwright)
docs/                 architecture, AI, i18n, testing, deploy, screenshots
```

## Contributing

Bug reports, translations and ideas are welcome: see [CONTRIBUTING.md](CONTRIBUTING.md). Security issues: [SECURITY.md](SECURITY.md).

## Repository topics

`poker` `texas-holdem` `poker-ai` `card-game` `game` `php` `javascript` `vanilla-js` `pwa` `i18n` `monte-carlo` `game-ai` `bayesian-inference` `educational` `play-money`

## Donation

This project is free to use (play and code) and modify. If you would like to donate:

**BTC** (native Bitcoin network only, **not** BEP-20 / ERC-20 / TRC-20)

```
bc1q9p4yswx3zu2tl3mhq45p3y9kdt6vrrdsw54mv6
```

## License

[Apache License 2.0](LICENSE). © 2026 Kijanggoreng. Disclaimer: see [NOTICE](NOTICE).
