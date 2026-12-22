<?php
declare(strict_types=1);
// Wiarygodność i statystyki archiwum gazetek, na przykładach z prawdziwych gazetek. php arch_test.php <site> <data>
define('OKZ', 1);
require $argv[1] . '/lib.php';
require $argv[1] . '/lib8.php';

$fail = 0; $n = 0;
function ok(bool $c, string $m): void { global $fail, $n; $n++; if (!$c) { echo "BŁĄD: $m\n"; $fail++; } }
$d = fn(int $ago) => date('Y-m-d', strtotime(date('Y-m-d') . ' 12:00 ' . ($ago < 0 ? '+' . -$ago : '-' . $ago) . ' days'));
$lid = 0;
$put = function (string $shop, int $from, int $to, array $items) use (&$lid, $d) {
    $rows = [];
    foreach ($items as $i) $rows[] = array_filter(['name' => $i[0], 'price' => $i[1], 'deal' => $i[2] ?? null, 'old_price' => $i[3] ?? null, 'size' => $i[4] ?? null, 'brand' => $i[5] ?? null], fn($v) => $v !== null)
        + ['valid_from' => $d($from), 'valid_to' => $d($to)];
    arch_put([['id' => 'l' . ++$lid, 'shop' => $shop, 'valid_from' => $d($from), 'valid_to' => $d($to), 'items' => $rows]]);
};
$put('Biedronka', 29, 24, [['Kawa ziarnista MK Café 1 kg (Premium, Crema)', '49,95 zł', 'teraz taniej'], ['Awokado Hass 500 g', '6,99 zł', '-46%', '12,99 zł'], ['Banany na wagę', '2,99 zł/kg'],
    ['Czekolada Nussbeisser 100 g', '5,00 zł', '1+1 gratis', '9,99 zł'], ['Ser Gouda 300 g', '7,99 zł']]);
$put('Lidl', 26, 24, [['MUSZYNIANKA Woda mineralna magnezowo-wapniowa Sześciosztuk, 6 x 1,5 L', '2,19 zł'], ['Banany luzem', '3,49 zł/kg']]);
$put('Lidl', 22, 16, [['Coca-Cola 2 x 2 l', '15,98 zł', 'dwusztuk'], ['MUSZYNIANKA Woda mineralna magnezowo-wapniowa Sześciosztuk, 6 x 1,5 L', '13,14 zł']]);
$put('Kaufland', 26, 20, [['COCA-COLA Napój gazowany 2 x 2 l opakowanie', '15,98 zł'], ['NAPÓJ Coca-Cola 1 l', '4,49 zł']]);
$put('Lidl', 15, 9, [['MUSZYNIANKA Woda mineralna magnezowo-wapniowa 6 x 1,5 l', '13,14 zł'], ['Coca-Cola 2 l', '7,99 zł']]);
$put('Kaufland', 12, 6, [['Nussbeisser Czekolada', '6,99 zł', '-12%', null, '100 g'], ['Nussbeisser Czekolada różne rodzaje (100 g)', '0,01 zł', 'TYLKO Z KARTĄ XTRA, AKTYWUJ KUPON W APLIKACJI']]);
$put('Netto', 9, 2, [['Kawa ziarnista MK Café', '63,99 zł', null, null, '1 kg'], ['Coca-Cola 1 l', '4,99 zł']]);
$put('Biedronka', 8, 5, [['Banany na wagę', '2,99 zł/kg'], ['Ser Gouda 300 g', '7,99 zł']]);
$put('Biedronka', 4, 0, [['Banany na wagę', '29,99', '57% taniej'], ['Ser Gouda 300 g', '8,05 zł']]);
$put('Biedronka', 2, -3, [['Kawa ziarnista różne rodzaje 1 kg', '1', '-40% z kodem', null, null, 'MK Café'], ['Kiełbasa śląska z szynki Kraina Wędzin, 100 g', '799'],
    ['Garnki ze stali nierdzewnej', '299', '-40% przy zakupie 2'], ['Pilos Ricotta 250 g', '250 g'], ['Woda Polaris 1,5 l', '5,99', 'Przy zakupie 12 każda 1,99']]);
$put('Lidl', 2, -1, [['Coca-Cola 4x 1 l', '4,99 zł', 'z zakupem 2,00 zł Plus nie obejmuje wartości kaucji opakowania'], ['Coca-Cola 4x 2 l', '2,00 zł', 'Kaucja 2,00 zł']]);

// słowo „słodki” łączy produkty o cenie ok. 40 zł/kg; cukier za 1,19 zł to mimo to dobra cena, a odczyt bez „zł” już nie
$put('Netto', 40, 35, array_map(fn($i) => ["Słodki batonik nr{$i}abc 100 g", (3 + $i / 10) . '0 zł'], range(1, 8)));
$put('Lidl', 40, 35, [['Słodki cukier biały 1 kg', '1,19 zł'], ['Słodki krem luksusowy 100 g', '0,20']]);
$put('Netto', 30, 28, [['Winogrona różowe 500 g', '6,99 zł']]);
$put('Lidl', 20, 18, [['Winogrona różowe 500 g', '69,90']]);

$items = archive_leaflets();
$find = function (string $re, ?string $pack = null) use (&$items) { foreach ($items as $i) if (preg_match($re, $i['name']) && ($pack === null || $i['pack'] === $pack)) return $i; return null; };
$pt = function (array $i, string $txt) { foreach ($i['pts'] as $p) if (str_starts_with($p[5], $txt)) return $p; return null; };

$k = $find('/kawa ziarnista/i');
ok($k && $k['min'] === 49.95 && $k['n'] === 2 && $pt($k, '1 ·')[7] === 'bad', 'kawa za 1 zł nie jest najniższą ceną');
ok($k['pack'] === '1 kg' && $k['name'] === 'Kawa ziarnista MK Café', 'nazwa i opakowanie kawy: ' . $k['name'] . ' / ' . $k['pack']);
$c4 = $find('/coca-cola/i', '4×1 l');
ok($c4 && $c4['cur'] === 19.96 && $c4['pts'][0][7] === 'est' && $c4['vs'] === null, 'Coca-Cola 4×1 l: cena jednej butelki przeliczona na cały wielopak');
ok($find('/coca-cola/i', '2×2 l')['key'] !== $c4['key'] && $find('/coca-cola/i', '2×2 l')['n'] === 2, '4×1 l i 2×2 l to osobne produkty');
ok($find('/coca-cola/i', '2×2 l')['fam'] === $c4['fam'], 'ale ta sama rodzina, porównywalna za litr');
ok($find('/coca-cola/i', '4×2 l')['cur'] === null, 'kaucja to nie cena');
$m = $find('/muszynianka/i');
ok($m && $m['min'] === 13.14 && $m['max'] === 13.14 && $m['fixed'] === 1, 'Muszynianka: 2,19 to cena jednej z 6 butelek');
ok($m['n'] === 2, 'stykające się promocje w tej samej cenie to jedna: ' . $m['n']);
$nb = $find('/nussbeisser/i');
ok($nb && $nb['min'] === 5.0 && $nb['n'] === 2, 'czekolada za 1 gr z kuponem pominięta');
ok($nb['terms'][0]['cond'] === ['przy 2 szt.'], 'warunek 1+1 widoczny');
$b = $find('/banany/i');
ok($b && $b['unit'] === 'zł/kg' && $b['max'] === 3.49 && $b['bad'] === 1, 'banany po 29,99 pominięte');
ok($find('/cukier/i')['cur'] === 1.19 && $find('/luksusowy/i')['cur'] === null, 'podobne produkty podważają tylko niepewny odczyt');
ok($find('/winogrona/i')['cur'] === 6.99 && $find('/winogrona/i')['bad'] === 1, 'z dwóch sprzecznych cen zostaje ta z „zł”');
$ki = $find('/kiełbasa/iu');
ok($ki['cur'] === 7.99 && $ki['pts'][0][7] === 'est', '799 za 100 g kiełbasy to 7,99 zł');
$g = $find('/garnki/i');
ok($g['cur'] === null && $g['pts'][0][9] === 2.99, 'garnki 299: nie zgadujemy');
ok($find('/ricotta/i')['pts'][0][4] === null, 'gramatura to nie cena');
ok($find('/polaris/i')['cur'] === 1.99, 'cena przy zakupie 12');
$s = $find('/gouda/i');
ok($s['n'] === 2 && $s['state'] === 'now' && $s['verdict'] === 'same', 'ser: te same ceny w stykających się terminach, bez zmian');

// decyzje właściciela
$gid = $g['pts'][0][0];
ok(!ar_fix_set($gid, 'set', 'abc') && !ar_fix_set('zz', 'ok'), 'błędne dane odrzucone');
ok(ar_fix_set($gid, 'ok'), 'cena potwierdzona');
$items = archive_leaflets();
ok($find('/garnki/i')['cur'] === 299.0, 'potwierdzona cena liczy się');
ar_fix_set($pt($k, '1 ·')[0], 'set', '39,99');
$items = archive_leaflets(); $k = $find('/kawa ziarnista/i');
ok($k['cur'] === 39.99 && $k['state'] === 'now' && $k['verdict'] === 'best' && $k['typ'] === 56.97, 'poprawiona cena: najlepsza, na tle mediany pozostałych');
ar_fix_set($k['pts'][0][0], 'drop');
$items = archive_leaflets();
ok($find('/kawa ziarnista/i')['n'] === 2, 'pominięty zapis nie liczy się');
ar_fix_set($k['pts'][0][0], 'reset'); ar_fix_set($pt($k, '1 ·')[0], 'reset');

// ocena 1-10 korzysta z tej samej kontroli
$q = jread('arch_quality', []);
ok(array_key_exists($pt($k, '1 ·')[0], $q) && $q[$pt($k, '1 ·')[0]] === null && in_array(19.96, $q, false), 'wynik kontroli zapisany dla oceny');
$sc = score_items([['name' => 'Nussbeisser Czekolada', 'size' => '100 g', 'price' => '4,99 zł', 'valid_from' => $d(0)]])[0];
ok($sc['n'] === 2 && !preg_match('/najniżej 0,/', implode(' ', $sc['why'])), 'ocena nie widzi ceny 1 gr: ' . implode(' | ', $sc['why']));
$sc = score_items([['name' => 'Kawa ziarnista', 'brand' => 'MK Café', 'size' => '1 kg', 'price' => '1 zł', 'valid_from' => $d(0)]])[0];
ok($sc['unsure'] && !$sc['turbo'] && $sc['v'] <= 5, 'kawa za 1 zł nie jest turbo okazją');

// marki osobno
arch_put([['id' => 'm1', 'shop' => 'Biedronka', 'valid_from' => $d(20), 'valid_to' => $d(15), 'items' => [['name' => 'Wszystkie artykuły marki Somat', 'scope' => 'brand', 'applies_to' => 'Somat', 'deal' => '1+1 gratis']]]]);
arch_put([['id' => 'm2', 'shop' => 'Kaufland', 'valid_from' => $d(3), 'valid_to' => $d(-3), 'items' => [['name' => 'Somat', 'scope' => 'brand', 'applies_to' => 'Somat', 'deal' => 'drugi 50% taniej']]]]);
$br = archive_brands();
ok(count($br) === 1 && $br[0]['unit'] === '%' && $br[0]['cur'] === 25.0 && $br[0]['max'] === 50.0 && $br[0]['verdict'] === 'worse', 'Somat: 25% teraz, 50% wcześniej to gorzej');
ok(!array_filter(archive_leaflets(), fn($i) => $i['unit'] === '%'), 'promocje na marki nie mieszają się z cenami');

if (getenv('DBG')) foreach ($items as $i) { echo $i['name'],' [',$i['pack'],'] n=',$i['n'],' cur=',$i['cur'],' typ=',$i['typ'],' ',$i['verdict'],"\n"; foreach ($i['pts'] as $p) echo '    ',json_encode($p, 320),"\n"; }
echo $fail ? "arch_test: błędów $fail z $n\n" : "arch_test: OK ($n sprawdzeń)\n";
exit($fail ? 1 : 0);
