#!/usr/bin/env bash
# bash guest_test.sh <katalog_site> <katalog_danych> : konto gościa przez prawdziwe HTTP (serwer wbudowany PHP).
set -u
SITE="$1"; DATA="$2"; PORT=8791; URL="http://127.0.0.1:$PORT"; J="$(mktemp)"; fail=0; n=0
ok() { n=$((n+1)); if ! eval "$1"; then fail=$((fail+1)); echo "BŁĄD: $2"; fi; }

php -r '
define("OKZ",1); require $argv[1]."/lib.php"; require $argv[1]."/lib3.php";
user_save("guest","haslogoscia1","guest");
$d=date("Y-m-d"); $to=date("Y-m-d",time()+86400*5);
jwrite("products",[["id"=>"p1","name"=>"SEKRETNY-PRODUKT","active"=>true]]);
jwrite("shops",[["id"=>"s1","name"=>"Biedronka","url"=>"https://example.com","note"=>"SEKRETNY-ADRES","active"=>true]]);
jwrite("leaflets",["leaflets"=>["aaaaaaaaaaaa"=>["id"=>"aaaaaaaaaaaa","shop"=>"Biedronka","url"=>"https://example.com/g","valid_from"=>$d,"valid_to"=>$to,"items"=>[["name"=>"Kawa","price"=>"10 zł"]]]]]);
jwrite("hits",["hits"=>["h1"=>["id"=>"h1","product_id"=>"p1","leaflet_id"=>"aaaaaaaaaaaa","leaflet_url"=>"https://example.com/g","item_name"=>"Kawa","valid_to"=>$to]]]);
jwrite("offers",["offers"=>["bbbbbbbbbbbb"=>["id"=>"bbbbbbbbbbbb","title"=>"Oferta","url"=>"https://example.com/o","category"=>"inne"]],"batches"=>[["id"=>"b1","ts"=>date("c"),"offer_ids"=>["bbbbbbbbbbbb"]]]]);
jwrite("favorites",["bbbbbbbbbbbb"=>["added"=>date("c"),"offer"=>["title"=>"Oferta","category"=>"inne"]]]);
' "$SITE" || exit 1

php -S 127.0.0.1:$PORT -t "$SITE" >/dev/null 2>&1 & PID=$!
trap 'kill $PID 2>/dev/null; rm -f "$J"' EXIT
sleep 1
tok() { curl -s -b "$J" -c "$J" "$URL/index.php" | grep -o 'name="csrf" content="[a-f0-9]*"' | grep -o '[a-f0-9]\{32\}'; }
T="$(tok)"
curl -s -b "$J" -c "$J" -o /dev/null --data "act=login&user=guest&pass=haslogoscia1&csrf=$T" "$URL/index.php"
T="$(tok)"
code() { curl -s -b "$J" -c "$J" -o /dev/null -w '%{http_code}' "$@"; }
get() { curl -s -b "$J" -c "$J" "$URL/api.php?a=$1"; }
snap() { cat "$DATA"/{products,shops,leaflets,hits,offers,favorites,users}.json | sha256sum; }

page="$(curl -s -b "$J" "$URL/index.php")"
ok '[[ $page == *data-guest* && $page == *"#/gazetki"* && $page == *"#/oferty"* ]]' "strona gościa"
ok '[[ $page != *"#/produkty"* && $page != *"#/wybrane"* && $page != *"#/kategorie"* && $page != *users.php* ]]' "brak zakładek właściciela"
for a in state offers shops promos "leaflet&id=aaaaaaaaaaaa"; do
    r="$(get "$a")"
    ok '[[ $(code "$URL/api.php?a=$a") == 200 ]]' "odczyt $a"
    ok '[[ $r != *SEKRETNY* && $r != *p1\"* && $r != *product_id* && $r != *\"fav\":true* ]]' "brak danych właściciela w $a"
done
ok '[[ $(get state) == *\"fav_ids\":\[\]* ]]' "bez ulubionych"
before="$(snap)"
for a in products favorites sources leaflet_search fav img_find cat_save cat_add cat_delete src_add src_toggle src_delete prod_save prod_toggle prod_delete receipt_import groups group_merge group_update group_member group_delete group_item group_run group_status group_eval group_proposal group_suggest shop_save shop_toggle shop_delete hist_split nowa_akcja; do
    ok '[[ $(code "$URL/api.php?a=$a") == 403 ]]' "GET $a zabronione"
    ok '[[ $(code -X POST -H "X-CSRF: $T" -d "{}" "$URL/api.php?a=$a") == 403 ]]' "POST $a zabronione"
done
ok '[[ $(code -X POST -H "X-CSRF: $T" -d "{}" "$URL/api.php?a=offers") == 403 ]]' "POST na odczyt zabroniony"
for p in users.php deploy.php snapshot.php; do ok '[[ $(code "$URL/$p") == 302 ]]' "$p niedostępne"; done
ok '[[ $(code "$URL/ocr.php?f=tesseract.min.js") == 403 ]]' "ocr niedostępne"
ok '[[ "$(snap)" == "$before" ]]' "dane bez zmian"
[ "$fail" -eq 0 ] && echo "guest_test: OK ($n sprawdzeń)" || echo "guest_test: $fail błędów"
exit $((fail>0))
