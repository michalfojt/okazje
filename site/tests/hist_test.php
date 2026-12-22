<?php
declare(strict_types=1);
// Historia cen ofert. Użycie: php hist_test.php <katalog_strony> <katalog_danych>
define('OKZ', 1);
require $argv[1] . '/lib.php';
require $argv[1] . '/lib8.php';

$fail = 0;
function ok(bool $c, string $m): void { global $fail; if (!$c) { echo "BŁĄD: $m\n"; $fail++; } }
$day = fn(int $ago) => date('Y-m-d', time() - $ago * 86400);
$offer = fn(string $title, float $p, string $url, array $x = []) => $x + ['title' => $title, 'url' => $url, 'price' => "$p zł", 'price_num' => $p, 'shop' => 'S', 'category' => 'apple'];
$view = function (array $o) use ($day) {
    hist_put([$o], $day(0));
    return hist_annotate([$o + ['id' => oid($o['url']), 'last_seen' => date('c')]])[0]['hist'] ?? null;
};

hist_put([$offer('Dysk Samsung T7 1 TB USB-C', 400, 'https://a.pl/t7')], $day(30));
hist_put([$offer('Apple AirPods Pro 2 USB-C', 900, 'https://a.pl/air')], $day(20));
hist_put([$offer('Lampka biurkowa LED', 50, 'https://a.pl/lamp')], $day(1));
hist_put([$offer('Lampka biurkowa LED', 50, 'https://a.pl/lamp')], $day(2));

$h = $view($offer('Dysk Samsung T7 1TB USB-C za 349 zł', 349, 'https://b.pl/t7'));
ok($h !== null && $h['state'] === 'best' && !$h['list'][0]['exact'], 'ten sam dysk taniej w innym sklepie');
ok($view($offer('Dysk Samsung T7 2TB USB-C', 500, 'https://b.pl/t7-2')) === null, 'inna pojemność to inny produkt');
ok($view($offer('Apple AirPods Pro 2 USB-C używane', 600, 'https://c.pl/air')) === null, 'używane nie porównujemy z nowymi');
$h = $view($offer('Apple AirPods Pro 2 USB-C', 905, 'https://a.pl/air'));
ok($h !== null && $h['state'] === 'same', 'różnica poniżej 2% to ta sama cena');
$h = $view($offer('Apple AirPods Pro 2 USB-C', 999, 'https://a.pl/air'));
ok($h !== null && $h['state'] === 'worse' && $h['min'] === 900.0, 'drożej niż było');
ok($view($offer('Lampka biurkowa LED', 50, 'https://a.pl/lamp')) === null, 'trwająca oferta nie jest powrotem');
ok((hist_annotate([['id' => 'x', 'title' => 'Dysk Samsung T7 1TB USB-C', 'url' => 'https://d.pl/x', 'price' => '300 zł', 'price_num' => 300.0]], ['apple'])[0]['hist'] ?? null) === null, 'ukryta kategoria nie przecieka do gościa');
ok(hist_price(['price' => 'do 10 zł', 'price_num' => 10.0]) === null && hist_price(['price' => 'od 10 zł', 'price_num' => 10.0]) === null && hist_price(['price' => '10 €', 'price_num' => 10.0]) === null, 'ceny "od" i obce waluty pomijane');
ok(hist_put([$offer('Lampka biurkowa LED', 50, 'https://a.pl/lamp')], $day(1)) === 0, 'powtórzony dzień nie dubluje wpisu');

hist_put([$offer('iPhone 18 Pro 256 GB', 6139, 'https://a.pl/ip')], $day(10));
ok($view($offer('iPhone 18 Pro Max 256 GB', 6595, 'https://b.pl/ip')) === null, 'Pro Max to nie Pro');
hist_put([$offer('Zegarek Ultra 3', 2599, 'https://a.pl/ultra')], $day(9));
ok($view($offer('Zegarek Ultra 4', 3299, 'https://a.pl/ultra')) === null, 'inny model pod tym samym adresem to inny produkt');
hist_put([$offer('Czujnik Sonoff SNZB-02D', 63.15, 'https://a.pl/sn')], $day(1));
ok($view($offer('Czujnik Sonoff SNZB-02D', 63.20, 'https://a.pl/sn')) === null, 'groszowa zmiana to nie powrót');

require_once $argv[1] . '/lib3.php';
$v = archive_view('offers');
$by = []; foreach ($v['items'] as $it) $by[$it['name']] = $it;
$t7 = $by['Dysk Samsung T7 1TB USB-C za 349 zł'] ?? null;
ok($t7 !== null && $t7['min'] === 349.0 && $t7['max'] === 400.0 && $t7['cur'] === 349.0 && $t7['n'] === 2, 'archiwum: dwa zapisy jednego dysku w jednej pozycji');
ok(isset($by['Dysk Samsung T7 2TB USB-C']), 'archiwum: inna pojemność osobno');
arch_put([['id' => 'l1', 'shop' => 'Lidl', 'valid_from' => $day(14), 'items' => [['name' => 'Masło 200 g', 'price' => '6,99 zł']]]]);
arch_put([['id' => 'l2', 'shop' => 'Biedronka', 'valid_from' => $day(3), 'items' => [['name' => 'Masło 200 g', 'price' => '4,99 zł']]]]);
$lv = archive_view('leaflets')['items'];
ok(count($lv) === 1 && $lv[0]['min'] === 4.99 && $lv[0]['max'] === 6.99 && $lv[0]['shops'] === ['Lidl', 'Biedronka'], 'archiwum gazetek: to samo masło w dwóch sklepach');

echo $fail ? "hist_test: błędów $fail\n" : "hist_test: OK\n";
exit($fail ? 1 : 0);
