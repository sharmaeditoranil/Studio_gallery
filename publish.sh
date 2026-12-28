#!/bin/bash
# Puts the website live. Hostinger copies the branch "main" of GitHub (origin) into public_html by itself.
#   source = the complete project (website, tests, mobile app). Work and commit here.
#   main   = only the files inside studio_gallery/, at the top level. Never commit on it by hand.
# Use:  commit on source, then  ./publish.sh
set -e
cd "$(dirname "$0")"
[ "$(git branch --show-current)" = source ] || { echo "Go to the branch source first"; exit 1; }
[ -z "$(git status --porcelain -- studio_gallery)" ] || { echo "Commit the changes in studio_gallery first"; exit 1; }
git fetch -q origin main
# .htaccess stays out: the website writes it by itself from lib/htaccess.txt, so lines added by Hostinger never block an update
export GIT_INDEX_FILE="$(mktemp -u)"; trap 'rm -f "$GIT_INDEX_FILE"' EXIT
git read-tree source:studio_gallery
git rm -q --cached .htaccess
T=$(git write-tree)
if git ls-tree -r --name-only "$T" | grep -iE 'SETUP_CODE|RESET_ADMIN|\.sqlite|\.env|^data/|keystore'; then echo "Private file found, stopped"; exit 1; fi
unset GIT_INDEX_FILE
git push -q origin source
[ "$T" = "$(git rev-parse origin/main^{tree})" ] && { echo "Nothing new to publish"; exit; }
C=$(printf 'Website: %s\n\nCo-Authored-By: Claude Opus 5.6 <noreply@anthropic.com>\n' "$(git log -1 --format=%s source)" | git commit-tree "$T" -p origin/main)
git push -q origin "$C:refs/heads/main"   # always on top of the last one, never forced, so the pull on the server works
# Wait for the server. Visiting the home page also makes the website write its .htaccess again (clean addresses need it).
V=$(grep -oE "SITE_V = '[0-9]+" studio_gallery/lib/site.php | grep -oE '[0-9]+$')
for i in $(seq 1 45); do curl -s -m 8 https://studiogallery.in/index.php -L | grep -q "site.css?v=$V" && { echo "Live: $V"; exit; }; sleep 2; done
echo "Sent to GitHub, but the live site does not show $V yet"; exit 1
