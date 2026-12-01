#!/usr/bin/env bash
# Rewrites the author/committer of every commit and moves the tag. Run ONCE before the first push.
# Usage: tools/set-author.sh "Your Name" "you@users.noreply.github.com"
set -euo pipefail
NAME="${1:?name}"; EMAIL="${2:?email}"
git rebase --root --exec "git commit --amend --no-edit --reset-author" -q 2>/dev/null || true
git -c user.name="$NAME" -c user.email="$EMAIL" filter-branch -f --env-filter "
export GIT_AUTHOR_NAME='$NAME'; export GIT_AUTHOR_EMAIL='$EMAIL'; export GIT_COMMITTER_NAME='$NAME'; export GIT_COMMITTER_EMAIL='$EMAIL'" --tag-name-filter cat -- --all
echo "Authors rewritten. Verify with: git log --format='%an <%ae> %s'"
