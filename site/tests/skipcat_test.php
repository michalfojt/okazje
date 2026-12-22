<?php
// php skipcat_test.php <katalog_site> <katalog_danych> : pomijane kategorie przy imporcie gazetek.
declare(strict_types=1);
[, $site, $data] = $argv;
define('OKZ', 1);
require "$site/lib.php";
require_once "$site/lib3.php";

$n = 0; $fail = 0;
$ok = function (bool $c, string $m) use (&$n, &$fail) { $n++; if (!$c) { $fail++; echo "BŁĄD: $m\n"; } };

$m = fn(string $s) => skipcat_match($s);
$ok($m('Karma dla kotów Whiskas 85 g') === 'Karma dla zwierząt', 'whiskas');
$ok($m('KARMA MOKRA DLA PSA 400G') === 'Karma dla zwierząt', 'wielkie litery, dla psa');
$ok($m('Żwirek dla kota 10 l') === 'Karma dla zwierząt', 'żwirek');
$ok($m('Pedigree Adult 2,8 kg') === 'Karma dla zwierząt', 'marka');
$ok($m('Kotlet schabowy 500 g') === '', 'kotlet to nie kot');
$ok($m('Szynka wiejska 100 g') === '', 'zwykły produkt');
$ok($m('Bułki z kofeliksem 6 szt') === '', 'felix tylko jako początek słowa');

[$list, $err] = skipcat_save('', 'Alkohol', 'piwo, wódka, wo', null);
$ok($err === null && count($list) === 2, 'dodanie kategorii');
$ok(in_array('piwo', $list[1]['words'], true) && !in_array('wo', $list[1]['words'], true), 'za krótkie słowo odrzucone');
$ok($m('Piwo Żywiec 0,5 l') === 'Alkohol', 'nowa kategoria działa');
$id = $list[1]['id'];
$ok(skipcat_toggle($id, false) !== null && $m('Piwo Żywiec 0,5 l') === '', 'wyłączona nie działa');
[$l2] = skipcat_save($id, 'Alkohol i piwo', 'piwo, cydr', true);
$ok($l2[1]['name'] === 'Alkohol i piwo' && $m('Cydr 0,5 l') === 'Alkohol i piwo', 'edycja');
$ok(skipcat_save('', '', 'x')[1] !== null && skipcat_save('', 'A', '')[1] !== null, 'walidacja');
$ok(skipcat_remove($id) !== null && $m('Cydr 0,5 l') === '', 'usunięcie');
$ok(skipcat_remove('nie-ma') === null, 'usunięcie nieistniejącej');
$ok(skipcat_mask(['Karma Felix', 'Masło']) === ['Karma dla zwierząt', ''], 'maska dla listy');
skipcat_remove('karma');
$ok($m('Karma dla psa') === '' && skipcat_list() === [], 'usunięcie domyślnej zostaje');

echo $fail ? "skipcat_test: $fail z $n BŁĘDÓW\n" : "skipcat_test: wszystko OK ($n)\n";
exit($fail ? 1 : 0);
