<?php
declare(strict_types=1);
// Promocje i grupy towarowe na liście zakupów: php listpromo_test.php <site> <data>
define('OKZ', 1);
[, $site, $data] = $argv;
require "$site/lib.php";
require "$site/lib18.php";
$n = 0;
function ok(bool $c, string $m): void { global $n; $n++; if (!$c) { echo "BŁĄD: $m\n"; print_r(list_items('michal')); exit(1); } }
$d = fn(int $k) => date('Y-m-d', strtotime(date('Y-m-d') . " $k days"));
$dm = fn(int $k) => date('d.m', strtotime(date('Y-m-d') . " $k days"));
function leaf(string $shop, string $from, string $to, array $items): array {
    $url = "https://example.com/$shop-$from-$to";
    return ['id' => leaflet_id($url, $from), 'shop' => $shop, 'title' => $shop, 'url' => $url, 'valid_from' => $from, 'valid_to' => $to, 'first_seen' => date('c'), 'items' => array_map('norm_leaflet_item', $items)];
}
function put(array ...$ls): void {
    $db = ['leaflets' => [], 'files' => []];
    foreach ($ls as $l) $db['leaflets'][$l['id']] = $l;
    jwrite('leaflets', $db);
    $x = jread('shoplist', []); // nowe dane: przeliczenie bez czekania na zmianę czasu pliku
    foreach ($x as &$rows) foreach ($rows as &$r) $r['chk'] = '';
    unset($rows, $r);
    jwrite('shoplist', $x);
}
function item(string $name): array { list_refresh('michal'); foreach (list_items('michal') as $x) if ($x['name'] === $name) return $x; return []; }

$bied = leaf('Biedronka', $d(-3), $d(1), [['name' => 'Brokuł 500 g', 'price' => '3,99 zł', 'deal' => '1+1 GRATIS'], ['name' => 'Masło extra 200 g', 'brand' => 'Mleczna Dolina', 'price' => '4,99 zł'], ['name' => 'Kiwi 500 g', 'price' => '5,99 zł']]);
put($bied);
list_add('michal', ['name' => 'Brokuł 500 g', 'shop' => 'Biedronka', 'price' => '3.99', 'note' => '1+1 GRATIS', 'ends' => $d(1)]);
ok(list_desc(item('Brokuł 500 g')) === 'Biedronka, 3,99 zł, 1+1 GRATIS, do ' . $dm(1), 'jedna promocja jak dotąd');

// drugi sklep: ta sama nazwa i gramatura
$lidl = leaf('Lidl', $d(-1), $d(5), [['name' => 'Brokuł 500 g', 'brand' => 'Lidl', 'price' => '4,49 zł', 'old_price' => '6,99 zł'], ['name' => 'Masło extra 200 g', 'brand' => 'Pilos', 'price' => '3,99 zł'], ['name' => 'Kiwi 1 kg', 'price' => '9,99 zł']]);
put($bied, $lidl);
$x = item('Brokuł 500 g');
ok(list_desc($x) === 'Biedronka, 3,99 zł, 1+1 GRATIS, do ' . $dm(1) . ' • Lidl, 4,49 zł (zamiast 6,99 zł), do ' . $dm(5), 'dwa sklepy, sklep dodania pierwszy');
ok($x['shop'] === 'Biedronka' && count($x['more']) === 1, 'pozycja dalej w Biedronce');
list_add('michal', ['name' => 'Masło extra 200 g', 'shop' => 'Biedronka', 'price' => '4,99 zł', 'ends' => $d(1)]);
ok(empty(item('Masło extra 200 g')['more']), 'inna marka to inny produkt');
list_add('michal', ['name' => 'Kiwi 500 g', 'shop' => 'Biedronka', 'price' => '5,99 zł', 'ends' => $d(1)]);
ok(empty(item('Kiwi 500 g')['more']), 'inna gramatura bez połączenia to inna oferta');

// koniec w Biedronce, w Lidlu trwa
$end = function () use ($d) {
    $db = jread('shoplist', []);
    foreach ($db['michal'] as &$r) { foreach ($r['own'] ?? [] as $i => $_) $r['own'][$i]['ends'] = $d(-1); $r['chk'] = ''; }
    unset($r); jwrite('shoplist', $db);
};
$old = leaf('Biedronka', $d(-8), $d(-1), [['name' => 'Brokuł 500 g', 'price' => '3,99 zł', 'deal' => '1+1 GRATIS']]);
put($old, $lidl); $end();
$x = item('Brokuł 500 g');
ok(list_desc($x) === 'Lidl, 4,49 zł (zamiast 6,99 zł), do ' . $dm(5) . ' • Biedronka' && $x['shop'] === 'Lidl', 'promocja została tylko w Lidlu');
put($old);
$x = item('Brokuł 500 g');
ok(list_desc($x) === 'Biedronka' && $x['name'] === 'Brokuł 500 g' && $x['price'] === null && $x['ends'] === null && $x['shop'] === 'Biedronka', 'po końcu promocji sama nazwa sklepu');
// przyszła gazetka nie liczy się przed startem, nowa w sklepie dodania wraca
put($old, leaf('Biedronka', $d(2), $d(8), [['name' => 'Brokuł 500 g', 'price' => '2,99 zł']]));
ok(list_desc(item('Brokuł 500 g')) === 'Biedronka', 'przyszła promocja jeszcze nie');
put($old, leaf('Biedronka', $d(0), $d(8), [['name' => 'Brokuł 500 g', 'price' => '2,99 zł']]));
ok(list_desc(item('Brokuł 500 g')) === 'Biedronka, 2,99 zł, do ' . $dm(8), 'nowa promocja w tym samym sklepie');

// połączony produkt: inna nazwa i gramatura z podaną ilością
$l2 = leaf('Lidl', $d(0), $d(3), [['name' => 'Brokuły', 'size' => '1 szt.', 'price' => '3,99 zł']]);
put($old, $l2);
ok(list_desc(item('Brokuł 500 g')) === 'Biedronka', 'niepołączone nazwy zostają osobno');
put($bied, $l2);
$r = group_merge(['name' => 'Brokuł', 'auto' => false, 'rows' => [['leaflet_id' => $bied['id'], 'name' => 'Brokuł 500 g'], ['leaflet_id' => $l2['id'], 'name' => 'Brokuły']]]);
ok(!empty($r['ok']), 'połączenie: ' . json_encode($r, JSON_UNESCAPED_UNICODE));
put($old, $l2);
ok(list_desc(item('Brokuł 500 g')) === 'Lidl, 3,99 zł (1 szt.), do ' . $dm(3) . ' • Biedronka', 'produkt połączony w Gazetkach');
put();
ok(list_desc(item('Brokuł 500 g')) === 'Biedronka', 'gazetka usunięta z bazy');

// dodanie tej samej nazwy z drugiego sklepu: jedna pozycja
list_add('michal', ['name' => 'Ser gouda', 'shop' => 'Netto', 'price' => '9,99', 'ends' => $d(2)]);
$r = list_add('michal', ['name' => 'Ser gouda', 'shop' => 'Aldi', 'price' => '8,99', 'ends' => $d(3)]);
ok($r['existed'] && count(array_filter($r['items'], fn($x) => $x['name'] === 'Ser gouda')) === 1, 'jedna pozycja');
ok(list_desc(item('Ser gouda')) === 'Netto, 9,99 zł, do ' . $dm(2) . ' • Aldi, 8,99 zł, do ' . $dm(3), 'oba wskazane sklepy');
list_add('michal', ['name' => 'Ręcznie wpisane']);
ok(list_desc(item('Ręcznie wpisane')) === '' && item('Ręcznie wpisane')['shop'] === null, 'pozycja wpisana ręcznie bez zmian');

// grupy towarowe
$cat = fn(string $s) => list_cat(['name' => $s], []);
foreach (['Mleko UHT 3,2% 1 l' => 'nabial', 'Masło orzechowe' => 'spozywcze_suche', 'Dove żel pod prysznic' => 'kosmetyki', 'Cukier 1kg' => 'spozywcze_suche', 'Brokuł 500 g' => 'warzywa_owoce', 'Woda mineralna' => 'napoje',
    'Szynka konserwowa' => 'mieso_ryby', 'Papryka konserwowa' => 'spozywcze_suche', 'Chleb na święta (jasny)' => 'pieczywo', 'Kapsułki do prania Persil' => 'chemia', 'Lody śmietankowe' => 'mrozonki', 'Papier toaletowy' => 'kosmetyki',
    'Czekolada mleczna' => 'slodycze_przekaski', 'Karma dla ptaków' => 'dla_zwierzat', 'Ubezpieczenie' => 'inne', 'Serek wiejski' => 'nabial', 'Pampers Premium Care' => 'dla_dzieci'] as $name => $want) {
    ok($cat($name) === $want, "grupa: $name to $want, jest " . $cat($name));
}
ok(list_cat(['name' => 'Tola 1,5%'], ['1p5 tola' => ['r' => ['kategoria' => 'nabial']]]) === 'nabial', 'grupa z opisu modelu');
$s = list_sort([['id' => '1', 'name' => 'Cukier', 'shop' => 'Lidl', 'cat' => 'spozywcze_suche'], ['id' => '2', 'name' => 'Notes', 'shop' => null, 'cat' => 'inne'], ['id' => '3', 'name' => 'Ser', 'shop' => 'Lidl', 'cat' => 'nabial'],
    ['id' => '4', 'name' => 'Dove', 'shop' => 'Biedronka', 'cat' => 'kosmetyki'], ['id' => '5', 'name' => 'Jogurt', 'shop' => 'Lidl', 'cat' => 'nabial']]);
ok(array_column($s, 'name') === ['Dove', 'Jogurt', 'Ser', 'Cukier', 'Notes'], 'sklep, potem grupa, potem nazwa');
$v = list_view(list_items('michal'));
ok(!isset($v[0]['own'], $v[0]['it']) && isset($v[0]['group']), 'dane dla strony');
echo "listpromo_test: OK ($n sprawdzeń)\n";
