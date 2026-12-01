#!/usr/bin/env bash
# Sets the GitHub "About" box, topics and first release using the GitHub CLI (https://cli.github.com).
# Usage: tools/github-setup.sh OWNER/REPO      e.g. tools/github-setup.sh Kijanggorreng/poker
set -euo pipefail
REPO="${1:?usage: $0 OWNER/REPO}"
DESC="Free play-money Texas Hold'em in PHP + vanilla JS: 14 AI characters, difficulty 1-10 (level 10 = no-mercy solver), coach, 10 languages, installable PWA."
gh repo edit "$REPO" --description "$DESC" --enable-issues --enable-discussions \
  --add-topic poker --add-topic texas-holdem --add-topic poker-ai --add-topic card-game --add-topic game --add-topic php \
  --add-topic javascript --add-topic vanilla-js --add-topic pwa --add-topic i18n --add-topic monte-carlo --add-topic game-ai \
  --add-topic range-estimation --add-topic bayesian-inference --add-topic educational --add-topic play-money
git push origin main --follow-tags
gh release create v1.0.0 --repo "$REPO" --title "POKER 1.0.0" --notes-file docs/releases/v1.0.0.md
echo "Done. Upload docs/social-preview.png under Settings > General > Social preview."
