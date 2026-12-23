<?php
declare(strict_types=1);
// Lista zakupów i ekran „Dziś”: php list_test.php <site> <data>
if (PHP_SAPI !== 'cli') { exit(1); }
error_reporting(E_ALL);
ini_set('display_errors', '1');
[$site, $data] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];
$err = []; $n = 0;
function eqv(mixed $exp, mixed $act, string $m): void { global $err, $n; $n++; if ($exp !== $act) $err[] = $m . ' (oczekiwano ' . json_encode($exp, JSON_UNESCAPED_UNICODE) . ', jest ' . json_encode($act, JSON_UNESCAPED_UNICODE) . ')'; }
define('OKZ', 1);
chdir($site);
require $site . '/lib.php';
require $site . '/lib18.php';

$a = list_add('michal', ['name' => 'Masło', 'shop' => 'Lidl', 'price' => '4,99 zł', 'old_price' => '400 g']);
eqv(1, count($a['items']), 'dodanie pozycji');
eqv(null, $a['items'][0]['old_price'], 'gramatura nie jest starą ceną');
$b = list_add('michal', ['name' => 'masło', 'shop' => 'Lidl', 'price' => '3,99 zł']);
eqv(true, $b['existed'], 'ta sama pozycja nie dubluje się');
eqv('3,99 zł', $b['items'][0]['price'], 'cena zaktualizowana');
eqv([], list_items('klaudia'), 'listy kont są osobne');
jwrite('users', ['Klaudia' => ['hash' => 'x'], 'piotr' => ['hash' => 'x', 'role' => 'guest']]);
eqv(['michal', 'piotr', 'michal', 'obcy'], array_map('list_user', ['Klaudia', 'piotr', 'michal', 'obcy']), 'konto domowe ma listę właściciela, gość i inni nie');
jwrite('users', []);
eqv('Wpisz nazwę.', list_add('michal', ['name' => ' '])['err'] ?? null, 'pusta nazwa');

$today = date('Y-m-d');
jwrite('leaflets', ['leaflets' => ['aaaaaaaaaaaa' => ['id' => 'aaaaaaaaaaaa', 'shop' => 'Lidl', 'url' => 'https://x.pl/g', 'valid_from' => $today, 'valid_to' => $today, 'first_seen' => date('c'),
    'items' => [['name' => 'Jabłka', 'price' => '4,99 zł'], ['name' => 'Bez ceny', 'deal' => '2+1']]]], 'files' => []]);
$t = today_view(false);
eqv(['Jabłka'], array_column(array_merge(...array_column($t['ending'], 'rows')), 'name'), 'kończące się dziś z ceną');
eqv(false, isset($t['drops']), 'konto bez Ofert nie dostaje spadków cen');
$t = today_view(true);
eqv([], $t['drops'], 'bez historii nie ma spadków');
eqv(0, array_sum($t['decide']), 'nic do decyzji');

eqv('2,49 zł', price_show('2,49'), 'sama liczba to złote');
eqv('3,90 zł', price_show('3.9'), 'kropka dziesiętna');
eqv(null, item_sane(['price' => '19,90', 'old_price' => '3,49'])['old_price'], 'stara cena niższa od nowej znika');

// profil zakupowy: częściej kupowane wyżej, podpowiedzi z profilu
require_once $site . '/lib24.php';
$prod = fn($id, $name, $kw, $brand, $n) => ['id' => $id, 'name' => $name, 'keywords' => $kw, 'brand' => $brand, 'receipt' => ['bought' => array_map(fn($k) => "$id$k", range(1, $n))]];
$products = [$prod('p1', 'Banan', 'banany', '', 6), $prod('p2', 'Jogurt pitny Skyr', 'jogurt pitny', 'Piątnica', 2)];
$prof = prof_build($products, []);
eqv(8, $prof['receipts'], 'liczba paragonów');
$row = fn($name, $mine = [], $brand = null) => ['name' => $name, 'shop' => 'Lidl', 'brand' => $brand, 'mine' => $mine, 'score' => ['v' => 6]];
$pick = prof_pick([$row('Skyr pitny', [['product_id' => 'p2', 'match' => 'item']]), $row('Banany luzem', [['product_id' => 'p1', 'match' => 'item']]),
    $row('Jogurt naturalny 400 g'), $row('Wiertarka udarowa'), $row('Czekolada z bananem')], $products, $prof);
eqv(['Banany luzem', 'Skyr pitny'], array_column($pick[0]['mine'], 'name'), 'częściej kupowane wyżej');
eqv('Kupione 6 razy: Banan', $pick[0]['mine'][0]['why'], 'uzasadnienie');
eqv(['Jogurt naturalny 400 g'], array_column($pick[0]['suggest'], 'name'), 'podpowiedź tylko pasująca do profilu');
eqv('Bo kupujesz: jogurt', $pick[0]['suggest'][0]['why'], 'skąd podpowiedź');
eqv(prof_stem('banany'), prof_stem('banan'), 'odmiana słowa');
$t = today_view(true);
eqv([true, true], [isset($t['worth']), isset($t['profile'])], 'Dziś właściciela ma profil');
eqv(false, isset(today_view(false)['worth']), 'inne konto bez profilu');
$of = fn($name) => daycat_of(['name' => $name], daycat_list(), []);
eqv(['owoce', 'warzywa', 'warzywa', 'nabial'], array_map($of, ['Banany luzem', 'Pomidory malinowe', 'Ogórki', 'Jogurt naturalny']), 'grupa pozycji, warzywa i owoce osobno');
eqv('mieso_ryby', $of('Paluszki z fileta z dorsza'), 'paluszki rybne to nie słodycze');
$ids = array_column(daycat_list(), 'id');
daycat_order(array_merge(['slodycze_przekaski'], $ids), ['chemia']);
eqv('slodycze_przekaski', daycat_list()[0]['id'], 'własna kolejność');
eqv('inne', $of('Płyn do prania'), 'wyłączona grupa trafia do Pozostałych');
[$list] = daycat_add('Kawa', 'kawa, espresso');
eqv([$list[0]['id'], 'Kawa'], [$of('Kawa mielona'), $list[0]['name']], 'własna grupa na górze i po słowach');
eqv('inne', daycat_shown($list)[count(daycat_shown($list)) - 1]['id'], 'Pozostałe na końcu');
eqv(true, daycat_remove($list[0]['id']) !== null, 'usunięcie własnej grupy');

if ($err) { echo "BŁĘDY:\n - ", implode("\n - ", $err), "\n"; exit(1); }
echo "list_test: OK ($n sprawdzeń)\n";
