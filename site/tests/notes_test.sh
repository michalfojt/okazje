#!/usr/bin/env bash
# bash notes_test.sh <katalog_site> <katalog_danych> : „notatki iPhone” przez prawdziwe HTTP i funkcje.
set -u
SITE="$1"; DATA="$2"; PORT=8793; URL="http://127.0.0.1:$PORT"; fail=0; n=0
ok() { n=$((n+1)); if ! eval "$1"; then fail=$((fail+1)); echo "BŁĄD: $2"; fi; }
lib() { php -r 'define("OKZ",1); require $argv[1]."/lib.php"; require $argv[1]."/lib3.php"; require $argv[1]."/lib4.php"; require_once $argv[1]."/lib7.php"; eval($argv[2]);' "$SITE" "$1"; }

T="$(lib 'echo notes_token();')"
php -S 127.0.0.1:$PORT -t "$SITE" >/dev/null 2>&1 & PID=$!
trap 'kill $PID 2>/dev/null' EXIT
sleep 1
send() { curl -s --data-urlencode "token=$1" --data-urlencode "text=$2" "$URL/add.php"; }
A="https://sklep.invalid/oferta/wkretarka-akumulatorowa-18v-123456789"
B="https://sklep.invalid/p/mikrofon-bezprzewodowy.html"

ok '[[ $(send zly "$A") == "Zły token"* ]]' "zły token"
ok '[[ $(curl -s -o /dev/null -w "%{http_code}" "$URL/add.php?token=$T") == 405 ]]' "GET odrzucony"
ok '[[ $(send "$T" "$A") == "Dodano: 1." ]]' "pojedynczy link"
ok '[[ $(send "$T" "Lista:
$A
drugi: $B, i tyle") == "Dodano: 1. Już na liście: 1." ]]' "cała notatka"
ok '[[ $(send "$T" "bez linku") == "Nie znalazłem"*"odebrane znaki: 9"* ]]' "brak linku"
ok '[[ $(lib "echo implode(\" \", notes_urls(\"<!DOCTYPE html PUBLIC \\\"-//W3C\\\" \\\"http://www.w3.org/TR/html4/strict.dtd\\\"><p>kup <a href=\\\"https://sklep.invalid/x?a=1&amp;b=2\\\">to</a></p>\"));") == "https://sklep.invalid/x?a=1&b=2" ]]' "linki z HTML"
ok '[[ $(lib "echo notes_list()[1][\"title\"].\"|\".count(notes_list());") == *"|2" ]]' "dwie pozycje"
ok '[[ $(lib "echo notes_title_from_url(\"$A\");") == "wkretarka akumulatorowa 18v" ]]' "nazwa z adresu"
feed="$(lib 'echo json_encode(feed_payload(), JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);')"
ok '[[ $feed == *notatki-iphone* && $feed == *"$A"* && $feed == *"$B"* ]]' "linki w feedzie"
ID="$(lib "foreach(notes_list() as \$x) if(\$x[\"url\"]===\"$A\") echo \$x[\"id\"];")"
lib "notes_remove(\"$ID\");"
ok '[[ $(send "$T" "$A $B") == "Nic nowego. Już na liście: 1. Pominięte"* ]]' "usunięta nie wraca z notatki"
ok '[[ $(send "$T" "$A") == "Dodano: 1." ]]' "pojedynczy link przywraca"
lib 'foreach(notes_list() as $x) notes_remove($x["id"]);'
feed="$(lib 'echo json_encode(feed_payload());')"
ok '[[ $feed != *notatki-iphone* ]]' "pusta lista nie trafia do feedu"
lib 'for($i=0;$i<10;$i++) notes_add("https://sklep.invalid/p/rzecz-numer-$i", false);'
lib '$a=notes_all(); foreach($a as &$x) $x["added"]=date("c", time()-86400*3); jwrite("notes",$a);'
ok '[[ $(lib "\$s=[]; \$t=strtotime(\"2026-12-20 06:00\"); foreach(range(0,3) as \$d) foreach([0,8,14] as \$h) foreach(notes_for_run(\$t+\$d*86400+\$h*3600) as \$x) \$s[\$x[\"id\"]]=1; echo count(\$s);") == 10 ]]' "kolejka obejmuje wszystkie"
J="$(mktemp)"
tok() { curl -s -b "$J" -c "$J" "$URL/index.php" | grep -o 'name="csrf" content="[a-f0-9]*"' | grep -o '[a-f0-9]\{32\}'; }
curl -s -b "$J" -c "$J" -o /dev/null --data "act=login&user=michal&pass=testtesttest&csrf=$(tok)" "$URL/index.php"
ok '[[ $(curl -s -b "$J" "$URL/api.php?a=notes") == *\"token\":\"$T\"* ]]' "api notes dla właściciela"
rm -f "$J"
[ "$fail" -eq 0 ] && echo "notes_test: OK ($n sprawdzeń)" || echo "notes_test: $fail błędów"
exit $((fail>0))
