<?php
declare(strict_types=1);
// Test podstaw: czytanie cen, zakres „Nowe” (ostatnia doba) i blokada danych. php core_test.php <site> <data>
define('OKZ', 1);
require $argv[1] . '/lib.php';
require_once $argv[1] . '/lib5.php';
$n = 0;
$ok = function (bool $c, string $m) use (&$n): void { $n++; if (!$c) { fwrite(STDERR, "BŁĄD: $m\n"); exit(1); } };

foreach (['1.299,00 zł' => 1299.0, '1 299,00 zł' => 1299.0, "1\u{00A0}299 zł" => 1299.0, "1\u{202F}299 zł" => 1299.0, '12.999 zł' => 12999.0,
    '1.234.567,89 zł' => 1234567.89, '2,499.00 zł' => 2499.0, '49,90 zł' => 49.9, '3.99 zł' => 3.99, '1299.99 zł' => 1299.99, 'od 199 zł' => 199.0,
    '0,99 zł' => 0.99, '855,70 zł (199 €)' => 855.7, '4299 zł' => 4299.0] as $s => $v) {
    $ok(parse_price((string)$s) === $v, "parse_price($s) = " . var_export(parse_price((string)$s), true));
    $ok(money_num((string)$s) === $v, "money_num($s) = " . var_export(money_num((string)$s), true));
}
$ok(parse_price('brak') === null && parse_price(null) === null && parse_price('0 zł') === null, 'brak ceny');
$ok(money_num('0.250') === 0.25 && money_num('11,996 zł/kg') === 11.996, 'ułamki zostają ułamkami');

$b = function (string $ago, string $u): array {
    return ['run' => date('c', strtotime($ago)), 'offers' => [['category' => 'apple', 'title' => "Oferta $u", 'url' => "https://sklep.pl/$u", 'price' => '10 zł'],
        ['category' => 'apple', 'title' => 'Stała oferta', 'url' => 'https://sklep.pl/stala', 'price' => '20 zł']]];
};
foreach (['-40 hours' => 'a', '-24 hours' => 'b', '-16 hours' => 'c', '-8 hours' => 'd', '-1 minute' => 'e'] as $ago => $u) ingest_batch($b($ago, $u), "2026-01-01-000$u.json");
$titles = fn(array $v): array => array_column($v['offers'], 'title');
$r = offers_view('recent');
$ok($r['meta']['batches'] === 4, '„Nowe” obejmuje partie z doby przed najnowszą: ' . $r['meta']['batches']);
$ok(!in_array('Oferta a', $titles($r), true) && in_array('Oferta c', $titles($r), true), 'starsza partia poza zakresem');
$new = array_column($r['offers'], 'new', 'title');
$ok($new['Oferta e'] === true && $new['Stała oferta'] === false, '„nowa” tylko przy ofercie pierwszy raz widzianej w tym zakresie');
$ok(offers_view('latest')['meta']['batches'] === 1, 'latest bez zmian');

$ok(locked(fn() => locked(fn() => 7)) === 7, 'blokada w blokadzie nie zawiesza');
try { locked(function () { throw new RuntimeException('x'); }); } catch (RuntimeException $e) { }
$ok(locked(fn() => 1) === 1, 'blokada zwalniana po wyjątku');
echo "core_test: OK ($n sprawdzeń)\n";
