<?php
// php wish_test.php <katalog_site> <katalog_danych> : „Chcę to mieć” (lista, dopasowanie, ALERT, feed).
declare(strict_types=1);
[, $site, $data] = $argv;
define('OKZ', 1);
require "$site/lib.php";
require_once "$site/lib3.php";
require_once "$site/lib4.php";
require_once "$site/lib28.php";

$n = 0; $fail = 0;
$ok = function (bool $c, string $m) use (&$n, &$fail) { $n++; if (!$c) { $fail++; echo "BŁĄD: $m\n"; } };
$mails = [];
$send = function (string $to, string $s, string $h) use (&$mails) { $mails[] = [$to, $s, $h]; return true; };
$keys = fn() => array_column(categories(), 'key');
$batch = function (array $offers) { static $i = 0; $i++; return ingest_batch(['run' => date('c', time() + $i * 60), 'offers' => $offers], "w$i.json"); };
$offer = fn(string $url, string $title, string $price, array $x = []) => ['category' => 'chce-to', 'title' => $title, 'url' => $url, 'price' => $price, 'confidence' => 'high'] + $x;

$ok(!in_array(WISH_CAT, $keys(), true) && wish_alert($send) === 0, 'pusta lista: brak kategorii i alertu');

// serduszko przy ofercie = pozycja na liście
$id = oid('https://sklep.example/dysk');
jwrite('favorites', [$id => ['added' => date('c', time() - 3600), 'offer' => ['id' => $id, 'title' => 'Dysk WD Red Plus 8TB', 'url' => 'https://sklep.example/dysk',
    'price' => '1000 zł', 'price_num' => 1000.0, 'shop' => 'Sklep', 'category' => 'komputery']]]);
$ok(in_array(WISH_CAT, $keys(), true), 'kategoria po dodaniu pozycji');
$m = wish_add('Sony WH-1000XM6', '1200 zł');
$ok(isset($m['ok']) && isset(wish_add('sony wh-1000xm6', null)['err']), 'dopisanie i duplikat');
$ok(count(wish_items()) === 2, 'dwie pozycje');

$feed = array_column(feed_payload()['categories'], null, 'key')[WISH_CAT] ?? null;
$ok($feed && str_contains($feed['how'], "$id | Dysk WD Red Plus 8TB | przy zapisaniu: 1000 zł") && str_contains($feed['how'], 'cel: 1 200 zł'), 'feed z pozycjami');

// za mała obniżka, akcesorium, inny wariant, używany, zamiennik: bez alertu
$r = $batch([
    $offer('https://a.example/1', 'Dysk WD Red Plus 8TB', '950 zł', ['notes' => "Chcę to [$id]."]),
    $offer('https://a.example/2', 'Etui do Dysk WD Red Plus 8TB', '500 zł'),
    $offer('https://a.example/3', 'Dysk WD Red Plus 4TB', '500 zł'),
    $offer('https://a.example/4', 'Dysk WD Red Plus 8TB używany', '500 zł'),
    $offer('https://a.example/5', 'Seagate IronWolf 8TB', '500 zł', ['notes' => 'Zamiennik dla: Dysk WD Red Plus 8TB.']),
    $offer('https://a.example/6', 'Słuchawki Sony WH-1000XM6', '1299 zł', ['notes' => "Chcę to [{$m['id']}]."]),
]);
$ok($r['status'] === 'ok', 'import kategorii chce-to');
$ok(jread('offers', [])['offers'][oid('https://a.example/1')]['category'] === WISH_CAT, 'kategoria zachowana');
$ok(wish_alert($send) === 0 && !$mails, 'brak okazji: brak maila');

// dobra cena po nazwie i cena docelowa
$batch([$offer('https://b.example/1', 'Dysk WD Red Plus 8TB CMR', '849 zł', ['shop' => 'Morele']),
    $offer('https://b.example/2', 'Sony WH-1000XM6 czarne', '1199 zł', ['notes' => "Chcę to [{$m['id']}]. Nowe, z polskiej dystrybucji."])]);
$ok(wish_alert($send) === 2 && count($mails) === 1, 'jeden mail z dwiema okazjami');
$ok($mails[0][0] === 'michal@fojt.pl' && str_starts_with($mails[0][1], 'ALERT: 2'), 'adres i temat');
$ok(str_contains($mails[0][2], '849 zł') && str_contains($mails[0][2], '15% taniej') && !str_contains($mails[0][2], 'Chcę to ['), 'treść bez znacznika');
$ok(wish_alert($send) === 0, 'bez powtórek');
$batch([$offer('https://c.example/1', 'Dysk WD Red Plus 8TB', '839 zł')]);
$ok(wish_alert($send) === 0, 'spadek o 1% to za mało');
$batch([$offer('https://c.example/2', 'Dysk WD Red Plus 8TB', '799 zł')]);
$ok(wish_alert($send) === 1 && str_starts_with(end($mails)[1], 'ALERT: Dysk WD Red Plus 8TB - 799 zł'), 'kolejny spadek');

// nieudana wysyłka nie oznacza alertu jako wysłanego
wish_save($id, 'Dysk WD Red Plus 8TB', '800');
try { wish_alert(fn() => false); $ok(false, 'brak wyjątku'); } catch (RuntimeException) { $ok(true, ''); }
$ok(wish_alert($send) === 1, 'ponowienie po błędzie i po zmianie ceny docelowej');

$st = wish_state();
$ok(count($st['items']) === 2 && $st['items'][1]['best'] !== null, 'stan dla ekranu');
wish_forget($m['id']);
$ok(count(wish_items()) === 1, 'usunięcie ręcznej');
$ok(!in_array(WISH_CAT, array_column(things_cats_of($site), 'key'), true), 'kategorii nie ma w słowniku spisu');

function things_cats_of(string $site): array { require_once "$site/lib27.php"; return things_cats(); }

echo $fail ? "wish_test: $fail błędów z $n\n" : "wish_test: OK ($n sprawdzeń)\n";
exit($fail ? 1 : 0);
