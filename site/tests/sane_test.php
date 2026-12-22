<?php
declare(strict_types=1);
// Błędy odczytu gazetek, "null" i wygasanie: php sane_test.php <site> <data>
if (PHP_SAPI !== 'cli') { exit(1); }
error_reporting(E_ALL);
ini_set('display_errors', '1');
[$site, $data] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];
$err = []; $n = 0;
function eqv(mixed $exp, mixed $act, string $m): void { global $err, $n; $n++; if ($exp !== $act) $err[] = $m . ' (oczekiwano ' . json_encode($exp, JSON_UNESCAPED_UNICODE) . ', jest ' . json_encode($act, JSON_UNESCAPED_UNICODE) . ')'; }
define('OKZ', 1);
chdir($site);
require $site . '/lib.php';
require $site . '/lib3.php';

foreach (['null', 'brak', '', '400 ml', '40 g', '18-30 g', '100 g = 9,22 zł', '100 g x 15,54', '50% taniej', '11 zł - 16,13 zł'] as $v) eqv(null, price_clean($v), "nie cena: $v");
foreach (['21,99', '2,00 zł', '12,99 zł/kg', '4,99/pok.', '1 299,00 zł', 'od 9,99 zł', '99 gr'] as $v) eqv($v, price_clean($v), "cena: $v");

$s = item_sane(['deal' => '-46% przy zakupie 2', 'price' => '7,99', 'old_price' => '29,89']);
eqv(null, $s['old_price'], 'rabat z cen niezgodny z gazetką: stara cena pominięta');
eqv(46, deal_score($s['deal'], $s['price'], $s['old_price'])['pct'] ?? null, 'liczy się rabat z gazetki');
eqv(null, item_sane(['deal' => '-30%', 'price' => '6,99 zł', 'old_price' => '9,99 zł'])['check'], 'zgodny rabat bez uwag');
eqv(true, item_sane(['price' => '1,99', 'old_price' => '39,98'])['cap'] ?? false, 'duży rabat bez potwierdzenia');
$sc = score_items([['name' => 'Piernik 43 g', 'price' => '1,99', 'old_price' => '39,98', 'valid_from' => date('Y-m-d')]])[0];
eqv(true, $sc['v'] <= 5 && $sc['unsure'], 'niepotwierdzony rabat najwyżej 5 ze znakiem zapytania');
$sc = score_items([['name' => 'Żel 500 ml', 'deal' => '60% taniej', 'price' => '21,99', 'old_price' => '400 ml', 'valid_from' => date('Y-m-d')]])[0];
eqv(60, $sc['pct'], 'gramatura jako stara cena nie psuje rabatu z warunku');

eqv('2026-12-07', v3_ends(null, '2026-12-01'), 'bez daty końcowej 7 dni');
eqv('2026-12-31', v3_ends('2026-12-31', '2026-12-01'), 'data końcowa ma pierwszeństwo');
$old = date('Y-m-d', strtotime('-10 days'));
jwrite('leaflets', ['leaflets' => ['aaaaaaaaaaaa' => ['id' => 'aaaaaaaaaaaa', 'shop' => 'X', 'url' => 'https://x.pl/g', 'valid_from' => $old, 'valid_to' => null, 'first_seen' => $old . 'T10:00:00+01:00',
    'items' => [['name' => 'Stara', 'price' => '1,00 zł'], ['name' => 'Nowa', 'price' => 'null', 'valid_from' => date('Y-m-d')]]]], 'files' => []]);
$p = leaflet_promos();
eqv(['Nowa'], array_column($p, 'name'), 'wygasła pozycja bez daty końcowej znika');
eqv(null, $p[0]['price'] ?? null, 'zapisane "null" to brak ceny');

jwrite('categories', [['key' => 'apple', 'name' => 'Apple', 'custom' => false, 'what' => 'x', 'how' => 'Opis. Kategoria działa do 31.12.2026. Szukaj']]);
eqv('Opis. Szukaj', categories()[0]['how'], 'data końcowa usunięta z zapisanego opisu');

if ($err) { echo "BŁĘDY:\n - ", implode("\n - ", $err), "\n"; exit(1); }
echo "sane_test: OK ($n sprawdzeń)\n";
