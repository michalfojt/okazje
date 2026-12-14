<?php
declare(strict_types=1);
// Użycie przez run.sh: php fx_test.php <site> <data>. Kurs z pliku data/fx.json, bez internetu.
[, $site, $data] = $argv;
define('OKZ', 1);
require "$site/lib.php";
require_once "$site/lib3.php";
require_once "$site/lib7.php";

$fail = 0;
function eq(mixed $got, mixed $want, string $what): void {
    global $fail;
    if ($got === $want) return;
    $fail++;
    echo "BŁĄD $what: jest " . var_export($got, true) . ", ma być " . var_export($want, true) . "\n";
}

jwrite('fx', ['checked' => time(), 'date' => date('Y-m-d'), 'rates' => ['EUR' => 4.2, 'USD' => 3.6, 'GBP' => 5.0]]);
$cases = [
    '199 €'               => '835,80 zł (199 €)',
    '€199,99'             => '839,96 zł (€199,99)',
    '1 299,00 EUR'        => '5 455,80 zł (1 299,00 EUR)',
    '$1,299.50'           => '4 678,20 zł ($1,299.50)',
    'US$ 10'              => '36,00 zł (US$ 10)',
    '£10'                 => '50,00 zł (£10)',
    '10 €/szt'            => '42,00 zł/szt (10 €/szt)',
    'od 49 €'             => 'od 205,80 zł (od 49 €)',
    '199 € (ok. 850 zł)'  => '835,80 zł (199 €)',
    '199 € / 850 zł'      => '835,80 zł (199 €)',
    '49,90 zł'            => '49,90 zł',
    '850 zł (199 €)'      => '850 zł (199 €)',
    '100 CZK'             => '100 CZK', // brak kursu: zostaje oryginał
];
foreach ($cases as $in => $want) {
    eq(fx_price($in), $want, $in);
    eq(fx_price($want), $want, "drugi przebieg: $in");
}
eq(fx_price(null), null, 'null');
eq(parse_price('5 455,80 zł (1 299,00 EUR)'), 5455.8, 'parse_price');

$o = norm_offer(['title' => 'x', 'url' => 'https://example.com/a', 'price' => '199 €', 'original_price' => '249 €'], []);
eq($o['price'], '835,80 zł (199 €)', 'oferta');
eq($o['price_num'], 835.8, 'oferta price_num');
eq($o['original_num'], 1045.8, 'oferta original_num');
eq(norm_leaflet_item(['name' => 'y', 'price' => '2 €'])['price'], '8,40 zł (2 €)', 'gazetka');

notes_add('Rzecz testowa | 100 € | Sklep | https://example.com/r', false);
eq(notes_all()[0]['price'], '420,00 zł (100 €)', 'notatka');
// kurs się zmienia, a ponowne wysłanie tej samej ceny zostawia pierwszy przelicznik
jwrite('notes_probe', 1);
$r = notes_add('Rzecz testowa | 100 € | Sklep | https://example.com/r', false);
eq($r['known'], 1, 'notatka bez zmian');

jwrite('offers', ['offers' => ['a' => ['price' => '10 €', 'price_num' => 10.0, 'original_price' => null, 'original_num' => null]], 'batches' => []]);
fx_backfill(fn(string $m) => null);
$a = jread('offers', [])['offers']['a'];
eq($a['price'], '42,00 zł (10 €)', 'stare oferty');
eq((float)$a['price_num'], 42.0, 'stare oferty price_num');

echo $fail ? "fx_test: błędy: $fail\n" : "fx_test: OK\n";
exit($fail ? 1 : 0);
