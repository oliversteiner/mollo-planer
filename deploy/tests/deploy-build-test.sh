#!/usr/bin/env bash
# Local test of deploy/deploy.sh and BUILD.json (Auftrag 96 B). Runs on the Mac or in the CI, never on the server.
# Builds a throwaway origin and app folder in a temporary folder, with stubs for artisan and db-backup.sh, and checks:
#   no BUILD.json, an invalid sha, a commit that is not on the branch -> abort, nothing changed (HEAD, docroot, backups);
#   a valid sha -> the code is reset to exactly that commit (not the tip of the branch) and storage/app/build.json is written.
# Usage: bash deploy/tests/deploy-build-test.sh
set -euo pipefail

REPO="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
failures=0

check() {
    if eval "$2"; then
        echo "ok   $1"
    else
        echo "FAIL $1"
        failures=$((failures + 1))
    fi
}

git_quiet() { git -c user.name=test -c user.email=test@example.invalid "$@" >/dev/null; }

# Origin with two commits on dev (the build is the first one, the second came in later) and one commit on another branch.
mkdir -p "$WORK/src/deploy" "$WORK/src/backend/storage/app"
cp "$REPO/deploy/deploy.sh" "$WORK/src/deploy/deploy.sh"
cat > "$WORK/src/deploy/db-backup.sh" <<'EOF'
#!/usr/bin/env bash
echo "$2" >> "$(dirname "$0")/../../backups.log"
EOF
cat > "$WORK/src/backend/artisan" <<'EOF'
<?php
file_put_contents(__DIR__.'/../../artisan.log', implode(' ', array_slice($argv, 1)).PHP_EOL, FILE_APPEND);
if (($argv[1] ?? '') === 'config:show') { echo "  fortify.passkeys.relying_party_id  planer.test\n"; }
EOF
printf '*\n!.gitignore\n' > "$WORK/src/backend/storage/app/.gitignore"
printf '.env\n' > "$WORK/src/backend/.gitignore"
git_quiet init -q -b dev "$WORK/src"
git_quiet -C "$WORK/src" add -A
git_quiet -C "$WORK/src" commit -q -m build
BUILT=$(git -C "$WORK/src" rev-parse HEAD)
echo later > "$WORK/src/later.txt"
git_quiet -C "$WORK/src" add -A
git_quiet -C "$WORK/src" commit -q -m later
TIP=$(git -C "$WORK/src" rev-parse HEAD)
git_quiet -C "$WORK/src" switch -q -c other
echo other > "$WORK/src/other.txt"
git_quiet -C "$WORK/src" add -A
git_quiet -C "$WORK/src" commit -q -m other
OTHER=$(git -C "$WORK/src" rev-parse HEAD)
git_quiet -C "$WORK/src" switch -q dev
git_quiet clone -q --bare "$WORK/src" "$WORK/origin.git"

# The app folder runs the old state (the first commit), its docroot holds the old frontend.
git_quiet clone -q -b dev "$WORK/origin.git" "$WORK/app"
git_quiet -C "$WORK/app" reset -q --hard "$BUILT"
mkdir -p "$WORK/www/planer.test" "$WORK/backups"
echo old > "$WORK/www/planer.test/index.html"
cat > "$WORK/app/backend/.env" <<EOF
APP_ENV=testing
APP_URL=http://127.0.0.1:9
DEPLOY_BRANCH=dev
DEPLOY_WEB_ROOT=$WORK/www/planer.test
DEPLOY_BACKUP_DIR=$WORK/backups
FRONTEND_URL=https://planer.test
DEPLOY_PHP=$(command -v php)
PASSPORT_PRIVATE_KEY=test
PASSPORT_PUBLIC_KEY=test
EOF

# An archive like the one of the CI: the frontend plus BUILD.json at the root (none when the sha is empty).
archive() {
    local dir="$WORK/archive"
    rm -rf "$dir" && mkdir -p "$dir"
    echo new > "$dir/index.html"
    # The frontend's own build.json is left out: on a case-insensitive disk (the Mac) it would be the same file as
    # BUILD.json. The server and the CI run Linux, where they are two files.
    mkdir -p "$dir/_nuxt" && echo 'x' > "$dir/_nuxt/app.js"
    if [ -n "$1" ]; then
        printf '{"version":"1.1","build":"412","sha":"%s","shortSha":"%s","builtAt":"2026-12-10T08:00:00Z","ref":"dev","environment":"test"}\n' "$1" "${1:0:7}" > "$dir/BUILD.json"
    fi
    tar -C "$dir" -czf - .
}

# HEAD of the app is moved to the old state again before every run.
run() {
    git_quiet -C "$WORK/app" reset -q --hard "$BUILT"
    git -C "$WORK/app" checkout -q --detach "$BUILT" 2>/dev/null || true
    rm -f "$WORK/backups.log" "$WORK/artisan.log" "$WORK/app/backend/storage/app/build.json"
    archive "$1" | bash "$WORK/app/deploy/deploy.sh" > "$WORK/out.log" 2>&1
}

unchanged() {
    [ "$(git -C "$WORK/app" rev-parse HEAD)" = "$BUILT" ] \
        && [ "$(cat "$WORK/www/planer.test/index.html")" = old ] \
        && [ ! -f "$WORK/backups.log" ] && [ ! -f "$WORK/artisan.log" ] \
        && [ ! -f "$WORK/app/backend/storage/app/build.json" ] \
        && [ ! -d "$WORK/.planer-stage" ]
}

run "" && status=0 || status=$?
check "ohne BUILD.json: Abbruch" '[ "$status" -ne 0 ] && grep -q "BUILD.json fehlt" "$WORK/out.log"'
check "ohne BUILD.json: nichts geändert" unchanged

run 'not-a-sha' && status=0 || status=$?
check "falscher SHA: Abbruch" '[ "$status" -ne 0 ] && grep -q "keinen gültigen Commit" "$WORK/out.log"'
check "falscher SHA: nichts geändert" unchanged

run "$OTHER" && status=0 || status=$?
check "SHA nicht auf dem Branch: Abbruch" '[ "$status" -ne 0 ] && grep -q "gehört nicht zu dev" "$WORK/out.log"'
check "SHA nicht auf dem Branch: nichts geändert" unchanged

run 0000000000000000000000000000000000000000 && status=0 || status=$?
check "unbekannter SHA: Abbruch" '[ "$status" -ne 0 ] && grep -q "gehört nicht zu dev" "$WORK/out.log"'
check "unbekannter SHA: nichts geändert" unchanged

# A valid sha: the run goes past the reset (composer fails later in this stub app, which does not matter here).
run "$BUILT" || true
check "gültiger SHA: Sicherung mit dem Kurz-SHA" '[ "$(cat "$WORK/backups.log")" = "${BUILT:0:7}" ]'
check "gültiger SHA: reset auf genau diesen Commit, nicht auf die Spitze" '[ "$(git -C "$WORK/app" rev-parse HEAD)" = "$BUILT" ] && [ "$BUILT" != "$TIP" ] && [ ! -f "$WORK/app/later.txt" ]'
check "gültiger SHA: storage/app/build.json mit deployedAt" 'grep -q "\"sha\": \"$BUILT\"" "$WORK/app/backend/storage/app/build.json" && grep -q deployedAt "$WORK/app/backend/storage/app/build.json"'

run "$TIP" || true
check "Spitze des Branches: reset auf die Spitze" '[ "$(git -C "$WORK/app" rev-parse HEAD)" = "$TIP" ]'

# The stub app never gets as far as publishing, so the line of the script runs here by itself: the Pro icons of the operator
# stay (Auftrag 160), everything else that is not in the build goes.
STAGE="$WORK/publish/stage" WEB_ROOT="$WORK/publish/web"
mkdir -p "$STAGE/icons" "$STAGE/icons-pro" "$WEB_ROOT/icons-pro/7.3.1" "$WEB_ROOT/icons/old" "$WEB_ROOT/sub/icons-pro"
echo new > "$STAGE/index.html"
echo build > "$STAGE/icons-pro/from-build.svg"
echo pro > "$WEB_ROOT/icons-pro/7.3.1/catalog.json"
echo old > "$WEB_ROOT/old.html"
PUBLISH=$(grep -E '^rsync ' "$REPO/deploy/deploy.sh")
check "veröffentlichen: genau eine Zeile mit rsync" '[ "$(printf "%s\n" "$PUBLISH" | wc -l | tr -d " ")" = 1 ]'
eval "$PUBLISH"
check "veröffentlichen: icons-pro/ bleibt" '[ "$(cat "$WEB_ROOT/icons-pro/7.3.1/catalog.json")" = pro ]'
check "veröffentlichen: ein Build bringt nichts nach icons-pro/" '[ ! -e "$WEB_ROOT/icons-pro/from-build.svg" ]'
check "veröffentlichen: alles andere wie im Build" '[ "$(cat "$WEB_ROOT/index.html")" = new ] && [ ! -e "$WEB_ROOT/old.html" ] && [ ! -e "$WEB_ROOT/icons/old" ] && [ ! -e "$WEB_ROOT/sub" ]'

if [ "$failures" -gt 0 ]; then
    echo "$failures Prüfung(en) fehlgeschlagen. Letzte Ausgabe:"
    cat "$WORK/out.log"
    exit 1
fi
echo "Alle Prüfungen bestanden."
