#!/usr/bin/env bash
# Test CLI v3: kopiuje site/ do katalogu tymczasowego, tworzy config.php i uruchamia v3_test.php.
# Nie wymaga internetu. Użycie: bash site/tests/run.sh
set -u
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SRC="$(dirname "$HERE")"
TMP="$(mktemp -d)"
SITE="$TMP/site"
DATA="$TMP/data"
cleanup() {
    pkill -f -- "-t $SITE" 2>/dev/null || true
    rm -rf "$TMP"
}
trap cleanup EXIT

mkdir -p "$SITE" "$DATA"
cp -a "$SRC/." "$SITE/"
rm -rf "$SITE/tests" "$SITE/data" "$SITE/config.php" "$SITE/img" "$SITE/inbox"
mkdir -p "$SITE/inbox"

php -r '
echo "<?php\nreturn ", var_export([
    "user" => "michal",
    "pass_hash" => password_hash("testtesttest", PASSWORD_DEFAULT),
    "feed_token" => "tok",
    "data_dir" => $argv[1],
    "retention_days" => 14,
    "github_inbox" => null,
    "fx_url" => "http://127.0.0.1:9/",
    "allow_private_hosts" => false,
], true), ";\n";
' "$DATA" > "$SITE/config.php"

rc=0
for f in ext lib lib3 lib4 lib5 lib6 lib7 lib8 lib9 lib10 lib13 lib14 lib15 lib16 lib17 lib18 lib19 lib20 lib21 lib22 lib23 lib24 lib25 lib26 lib27 lib28 lib29 lib30 lib31 lib32 lib33 fx gaz pdfjs add api api3 guest ocr ingest feed index snapshot users deploy; do
    out="$(php -l "$SITE/$f.php" 2>&1)" || { echo "BŁĄD składni $f.php: $out"; rc=1; }
done
[ "$rc" -eq 0 ] || exit 1

timeout 60 php -d error_reporting=-1 "$HERE/core_test.php" "$SITE" "$DATA" || exit 1
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/users_test.php" "$SITE" "$DATA" || exit 1
rm -f "$DATA"/*.json
bash "$HERE/guest_test.sh" "$SITE" "$DATA" || exit 1
rm -f "$DATA"/*.json
bash "$HERE/notes_test.sh" "$SITE" "$DATA" || exit 1
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/snap_test.php" "$SITE" "$DATA" || exit 1
php -d error_reporting=-1 "$HERE/match_test.php" "$SITE" "$DATA" || exit 1
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/deal_test.php" "$SITE" "$DATA" || exit 1
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/gaz_test.php" "$SITE" "$DATA" || exit 1
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/score_test.php" "$SITE" "$DATA" || exit 1
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/hist_test.php" "$SITE" "$DATA" || exit 1
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/arch_test.php" "$SITE" "$DATA" || exit 1
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/receipt_test.php" "$SITE" "$DATA" || exit 1
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/fx_test.php" "$SITE" "$DATA" || exit 1
rm -f "$DATA"/*.json
cp "$SITE/config.php" "$TMP/config.bak"
php -d error_reporting=-1 "$HERE/name_test.php" "$SITE" "$DATA" || exit 1
cp "$TMP/config.bak" "$SITE/config.php"
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/lfn_test.php" "$SITE" "$DATA" || exit 1
cp "$TMP/config.bak" "$SITE/config.php"
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/merge_test.php" "$SITE" "$DATA" || exit 1
cp "$TMP/config.bak" "$SITE/config.php"
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/imgai_test.php" "$SITE" "$DATA" || exit 1
cp "$TMP/config.bak" "$SITE/config.php"
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/rep_test.php" "$SITE" "$DATA" || exit 1
cp "$TMP/config.bak" "$SITE/config.php"
rm -f "$DATA"/*.json "$DATA"/*.log
php -d error_reporting=-1 "$HERE/group_test.php" "$SITE" "$DATA" || exit 1
cp "$TMP/config.bak" "$SITE/config.php"
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/sane_test.php" "$SITE" "$DATA" || exit 1
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/list_test.php" "$SITE" "$DATA" || exit 1
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/listpromo_test.php" "$SITE" "$DATA" || exit 1
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/todoist_test.php" "$SITE" "$DATA" || exit 1
cp "$TMP/config.bak" "$SITE/config.php"
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/recipe_test.php" "$SITE" "$DATA" || exit 1
cp "$TMP/config.bak" "$SITE/config.php"
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/skipcat_test.php" "$SITE" "$DATA" || exit 1
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/things_test.php" "$SITE" "$DATA" || exit 1
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/wish_test.php" "$SITE" "$DATA" || exit 1
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/noint_test.php" "$SITE" "$DATA" || exit 1
rm -f "$DATA"/*.json
php -d error_reporting=-1 "$HERE/desc_test.php" "$SITE" "$DATA" || exit 1
cp "$TMP/config.bak" "$SITE/config.php"
rm -f "$DATA"/*.json "$DATA"/*.log
php -d error_reporting=-1 "$HERE/yt_test.php" "$SITE" "$DATA" || exit 1
cp "$TMP/config.bak" "$SITE/config.php"
rm -f "$DATA"/*.json "$DATA"/*.log
php -d error_reporting=-1 "$HERE/v3_test.php" "$SITE" "$DATA" "$TMP"
exit $?
