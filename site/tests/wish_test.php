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

// listy życzeń dla bliskich
$a = wl_new('Marta'); $b = wl_new('Tata');
$ok(isset($a['ok'], $b['ok']) && isset(wl_new(' marta ')['err']) && isset(wl_new('  ')['err']), 'tworzenie list');
[$la, $lb] = array_values(wl_data()['lists']);
$ok(preg_match('/^[a-f0-9]{24}$/', $la['token']) === 1 && !str_contains($la['token'], 'marta') && $la['token'] !== $lb['token'], 'anonimowy token');
$ok(wl_by_token($la['token'])['id'] === $la['id'] && wl_by_token('x') === null, 'lista po tokenie');
$ok(wl_toggle($la['id'], $id, true) && wl_toggle($lb['id'], $id, true) && !wl_toggle($la['id'], 'brak', true), 'ta sama rzecz na dwóch listach');
$va = fn() => wl_view(wl_data()['lists'][$la['id']]);
$vb = fn() => wl_view(wl_data()['lists'][$lb['id']]);
$ok($va()[0]['state'] === 'free' && $va()[0]['url'] === 'https://sklep.example/dysk' && !isset($va()[0]['price']), 'pozycja bez ceny, z linkiem');
$ok(wl_add_all($lb['id']) && wl_add_all($lb['id']) && !wl_add_all('brak') && count(wl_data()['lists'][$lb['id']]['items']) === count(wish_items()), 'dodaj wszystkie');
foreach (wl_data()['lists'][$lb['id']]['items'] as $x) if ($x !== $id) wl_toggle($lb['id'], $x, false);
$ok(wl_reserve($la['id'], $id, true) && $va()[0]['state'] === 'mine' && $vb()[0]['state'] === 'taken', 'rezerwacja widoczna u innych');
$ok(!wl_reserve($lb['id'], $id, true) && !wl_reserve($lb['id'], $id, false) && $va()[0]['state'] === 'mine', 'cudzej rezerwacji nie ruszy');
$ok(wl_reserve($la['id'], $id, false) && $vb()[0]['state'] === 'free', 'odwołanie zwalnia');
wl_reserve($la['id'], $id, true); wl_toggle($la['id'], $id, false);
$ok($va() === [] && $vb()[0]['state'] === 'free', 'zdjęcie z listy zwalnia rezerwację');
wl_reserve($lb['id'], $id, true); wl_toggle($la['id'], $id, true); wl_delete($lb['id']);
$ok($va()[0]['state'] === 'free' && wl_by_token($lb['token']) === null, 'usunięcie listy');
$ok(wl_card_save($id, 'Dysk za 999 zł -20%', 'Czerwony, ok. 1 000 PLN. 100% nowy', 'javascript:alert(1)'), 'karta');
$c = $va()[0];
$ok($c['title'] === 'Dysk' && !str_contains($c['desc'], 'PLN') && str_contains($c['desc'], '100% nowy') && $c['url'] === 'https://sklep.example/dysk', 'bez cen i złych linków');
$st = wish_state();
$ok(array_column($st['items'], 'reserved', 'id')[$id] === null, 'bez rezerwacji: brak etykiety');
wl_reserve($la['id'], $id, true);
$ok((array_column(wish_state()['items'], 'reserved', 'id')[$id]['name'] ?? '') === 'Marta', 'właściciel widzi, która lista rezerwuje');
wl_reserve($la['id'], $id, false);
$ok(wl_login($la, 'mArta ')[0] && !wl_login($la, 'Tata')[0], 'hasło to nazwa listy');
$ok(wl_gen_pass($la['id']) && !wl_gen_pass('brak'), 'generowanie hasła');
$lp = wl_data()['lists'][$la['id']];
$ok(preg_match('/^([a-z2-9]{4}-){3}[a-z2-9]{4}$/', $lp['pass']) === 1 && wish_state()['lists'][0]['pass'] === $lp['pass'], 'postać hasła');
$ok(wl_login($lp, ucfirst($lp['pass']))[0] && wl_login($lp, str_replace('-', '', $lp['pass']))[0] && !wl_login($lp, 'Marta')[0], 'nowe hasło zastępuje nazwę');
wl_gen_pass($la['id']);
$ok(wl_data()['lists'][$la['id']]['pass'] !== $lp['pass'] && !wl_login(wl_data()['lists'][$la['id']], $lp['pass'])[0], 'stare hasło nie działa');
$la = wl_data()['lists'][$la['id']]; $la['pass'] = '';
for ($i = 0; $i < 10; $i++) wl_login($la, "zle$i");
$ok(!wl_login($la, 'Marta')[0], 'limit prób');
$ok(wish_ceneo('Sony WH-1000XM6 (czarne) używany') === 'https://www.ceneo.pl/;szukaj-Sony+WH-1000XM6', 'link Ceneo');
$ok(str_starts_with($va()[0]['ceneo'], 'https://www.ceneo.pl/;szukaj-Dysk+WD') && str_starts_with(wish_state()['items'][0]['ceneo'], 'https://www.ceneo.pl/;szukaj-'), 'Ceneo na listach');
wish_forget($id);
$ok(wl_data()['lists'][$la['id']]['items'] === [] && wl_data()['res'] === [], 'usunięta rzecz znika z list');

// „Mam to” zdejmuje rzecz z listy, z Wybranych i z list życzeń
require_once "$site/lib27.php";
$uid = oid('https://sklep.example/mysz');
jwrite('favorites', [$uid => ['added' => date('c'), 'offer' => ['id' => $uid, 'title' => 'Mysz Logitech MX Master 3S', 'url' => 'https://sklep.example/mysz']]]);
$k = wish_add('Kindle Paperwhite 12', null);
wl_toggle($la['id'], $uid, true); wl_toggle($la['id'], $k['id'], true); wl_reserve($la['id'], $uid, true);
things_save(['name' => 'Mysz Logitech MX Master 3S', 'url' => 'https://sklep.example/mysz']);
$ok(!isset(jread('favorites', [])[$uid]) && wl_data()['lists'][$la['id']]['items'] === [$k['id']] && wl_data()['res'] === [], 'Mam to: z oferty');
things_save(['name' => 'Kindle Paperwhite 12']);
$ok(wish_items() === [] && wl_data()['lists'][$la['id']]['items'] === [], 'Mam to: po nazwie');
$ok(count($GLOBALS['wish_removed']) === 2, 'usunięte id dla ekranu');

function things_cats_of(string $site): array { require_once "$site/lib27.php"; return things_cats(); }

echo $fail ? "wish_test: $fail błędów z $n\n" : "wish_test: OK ($n sprawdzeń)\n";
exit($fail ? 1 : 0);
