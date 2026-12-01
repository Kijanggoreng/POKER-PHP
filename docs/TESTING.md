# Testing

| Command | Needs | Runs |
|---|---|---|
| `npm run lint` | Node (PHP optional) | `node --check` on all JS, `php -l` on all PHP when PHP exists |
| `npm run test:js` | Node | i18n integrity, dialogue coverage, UI smoke test on a stub DOM |
| `npm run test:php` | PHP 8.2+ | `tests/run.php`: evaluator, deck, side pots, analysis helpers, simulated games at levels 1–10 |
| `npm run test:ref` | Python 3 | independent models of the evaluator, the betting engine and the level-10 solver |
| `npm run test:e2e` | Python + Playwright | browser tests (mock backend, or `E2E_BASE_URL` for real PHP) |
| `npm run screenshots` | same | writes `docs/screenshots/*.png`; then `python3 tools/make_banner.py` |

`tests/e2e/mock_server.py` is a PHP-free simulator that serves the front end and implements the same API and event stream, handy for UI work. It tests the UI, not the PHP AI.

CI (`.github/workflows/ci.yml`) runs PHP lint + tests on 8.2 / 8.3 / 8.4, the JS and reference tests, and the browser tests against `php -S`.
