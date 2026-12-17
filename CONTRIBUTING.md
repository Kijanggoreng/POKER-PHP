# Contributing

Thanks for helping! POKER is a learning-friendly project, so small, clear changes are best.

## Setup
```bash
git clone https://github.com/Kijanggoreng/POKER-PHP.git && cd POKER-PHP
php -S localhost:8000                 # play
npm run mock                          # or: UI work without PHP (simulated backend)
npm test                              # lint + JS + PHP + reference models
npm run test:e2e                      # browser tests (pip install playwright && playwright install chromium)
```

## Guidelines
- **Keep it dependency-free** (no frameworks, no build step) unless there is a strong reason.
- **The server is authoritative**: game rules and AI belong in PHP; the browser renders.
- **AI must not cheat**: never pass other players' hole cards or the deck order into `botView`.
- **Text goes through `t('key')`** and must exist in `lang-en.js` (and `lang-id.js` if you can). `node tests/js/i18n.test.js` enforces this.
- Add or update tests with behaviour changes. UI changes: run `npm run test:e2e` and attach a screenshot to the PR.
- Commit messages: [Conventional Commits](https://www.conventionalcommits.org/) (`feat:`, `fix:`, `docs:`, `test:` ...).

## Translations
See [docs/I18N.md](docs/I18N.md). Partial packs are welcome.

## Please don't
Add real-money, payment, wagering or cash-out features. This project is play money only.
