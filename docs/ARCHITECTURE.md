# Architecture

```
Browser (vanilla JS)                         PHP 8.2+
┌──────────────────────┐   POST main.php?api=…   ┌─────────────────────────────┐
│ ui.js   menus, setup │ ───────────────────────▶ │ Api      validation, session │
│ game.js table, events│ ◀─────────────────────── │ Game     rules, betting      │
│ kit.js  controls     │   { state, events[] }    │ Bot/Solver  AI decisions     │
│ i18n + lang-*.js     │                          │ HandEvaluator, SidePots      │
└──────────────────────┘                          └─────────────────────────────┘
```

## Principles
- **The server is authoritative.** The browser never decides anything: it sends `{type, amount}` and renders what comes back. Every action is validated against `Game::legal()`.
- **State lives in the PHP session** (one game per session). No database, nothing to migrate.
- **Hidden information stays hidden.** `Game::view()` only includes opponents' hole cards after a showdown reveal. Bots receive `Game::botView()`: their own cards, the board and public history only.
- **Events drive animation.** Each response carries an ordered `events[]` stream (`hand`, `blind`, `action`, `street`, `showdown`, `award`), each with a `snap` of public state. The client plays them back with delays, then resyncs from the final `state`.

## API (`POST main.php?api=NAME`, header `X-Poker: 1`)
| NAME | Body | Result |
|---|---|---|
| `new` | `sb, bb, level, opponents[{char,level}], blindEvery, coach, name, avatar` | `{state, events}` |
| `action` | `type: fold/check/call/raise/allin, amount` | `{state, events}` |
| `next` | | next hand `{state, events}` |
| `state` | | current `{state}` (resume) |
| `coach` / `profile` / `quit` | `on` / `name, avatar` / | `{state}` / `{ok}` |
| `health` (GET) | | `{ok, php}` |

Errors are `4xx {error: code}`; the UI maps codes to translated messages (`e_<code>`).

## Game flow (`src/Game/Game.php`)
`startHand` → deal two rounds from the small blind → blinds → `runBots` until the human must act → `act` validates and applies → `advance` finds the next actor, or `endStreet` (deal the next street, or run out the board when everyone is all-in) → `showdown` (side pots via `SidePots::build`) or `finishByFold` → `finishHand` builds the review and tilt updates.

## Evaluating hands
`HandEvaluator::score()` packs category and kickers into one integer (higher wins) from 5–7 cards in a single pass (rank counts, suit masks, straight bitmask). `descData()` returns a language-neutral description that the client turns into text.

## Frontend modules
`i18n.js` (`t()`, RTL), `lang-*.js` (packs), `lines.js` (dialogue per language / character / mood), `audio.js` (WebAudio synthesis), `kit.js` (custom dropdown / slider / switch / segmented), `art.js` (menu SVG), `game.js` (table, events, effects, controls), `ui.js` (menus, setup, settings, guide, tutorial, achievements). All user-visible text goes through `t('key')`.

## Security model
See [DEPLOY.md](DEPLOY.md). No secrets, no external requests, no user-generated HTML (names are sanitised server-side and inserted as text), CSP with a per-request nonce.
