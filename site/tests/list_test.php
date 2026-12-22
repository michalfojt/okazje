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

if ($err) { echo "BŁĘDY:\n - ", implode("\n - ", $err), "\n"; exit(1); }
echo "list_test: OK ($n sprawdzeń)\n";
