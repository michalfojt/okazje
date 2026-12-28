<?php
// php noint_test.php <katalog_site> <katalog_danych> : „Nie interesuje mnie” przy ofertach.
declare(strict_types=1);
[, $site, $data] = $argv;
define('OKZ', 1);
require "$site/lib.php";
require_once "$site/lib31.php";

$n = 0; $fail = 0;
$ok = function (bool $c, string $m) use (&$n, &$fail) { $n++; if (!$c) { $fail++; echo "BŁĄD: $m\n"; } };
$o = fn(string $url, string $title, string $cat = 'komputery') => ['id' => oid($url), 'url' => $url, 'title' => $title, 'category' => $cat, 'price' => '100 zł', 'shop' => 'S'];

$ok(ni_type('Słuchawki Sony WH-1000XM6') === 'słuchawki', 'rodzaj');
$ok(ni_type('Etui do iPhone 17') === 'etui i pokrowce', 'akcesorium przed urządzeniem');
$ok(ni_type('Apple MacBook Air M4') === 'laptopy' && ni_type('Coś bez nazwy') === '', 'laptop i nieznane');

$mine = $o('https://a.example/1', 'Słuchawki Sony WH-1000XM6');
$twin = $o('https://b.example/1', 'Słuchawki Sony WH-1000XM6 czarne');
$other = $o('https://a.example/m', 'Monitor Dell 27 cali');
$similar = [];
for ($i = 0; $i < 400; $i++) $similar[] = $o("https://c.example/$i", "Słuchawki JBL model $i");
jwrite('offers', ['offers' => [$mine['id'] => $mine], 'batches' => []]);
$left = fn() => count(ni_filter($similar));

$ok(ni_add('zle') !== null && ni_add(oid('https://x.example/brak')) !== null, 'złe id i brak oferty');
$ok(count(ni_filter([$mine, $twin, $other])) === 3, 'bez oznaczeń nic nie ginie');
$ok(ni_add($mine['id']) === null, 'oznaczenie');
$ok(array_column(ni_filter([$mine, $twin, $other]), 'id') === [$other['id']], 'ukryta ta sama rzecz, monitor zostaje');
$one = $left();
$ok($one > 150 && $one < 250, "o połowę rzadziej ($one z 400)");
$ok($left() === $one, 'stały wynik');
$notes = array_map(fn($x) => ['category' => 'notatki-iphone'] + $x, $similar);
$ok(count(ni_filter($notes)) === 400, 'oznaczenie zwykłej oferty nie przerzedza notatek');
$note = $o('https://n.example/1', 'Kosiarka Bosch Rotak 37', 'notatki-iphone');
jwrite('offers', ['offers' => [$mine['id'] => $mine, $note['id'] => $note], 'batches' => []]);
$ok(ni_add($note['id']) === null && ni_filter([$note]) === [], 'ofertę z notatek można ukryć');
$ok(ni_change($note['id'], null) && count(ni_filter([$note])) === 1, 'i przywrócić');

$ok(ni_add('yt-0123456789ab', ['title' => 'Słuchawki nauszne X', 'url' => 'https://e.example/x', 'category' => 'inne']) === null, 'produkt z filmu');
$two = $left();
$ok($two > 60 && $two < 140, "po dwóch co czwarta ($two z 400)");

// po 30 dniach wraca normalna częstość, sama rzecz dalej ukryta
$marks = ni_all();
foreach ($marks as &$m) $m['t'] = date('c', time() - 31 * 86400);
unset($m);
jwrite('noint', ['items' => $marks]);
$ok($left() === 400 && count(ni_filter([$mine])) === 0, 'po miesiącu');
$ok(ni_view()['items'][0]['days_left'] === 0, 'licznik dni');

$ok(ni_change($mine['id'], true) && $left() === 0 && count(ni_filter([$other])) === 1, 'nie proponuj więcej');
$ok(ni_mask([$similar[0], $other]) === [$similar[0]['id']], 'maska dla strony');
$ok(ni_change($mine['id'], false) && $left() === 400, 'zdjęcie blokady');
$ok(ni_change($mine['id'], null) && count(ni_filter([$mine])) === 1, 'przywrócenie');
$ok(!ni_change($mine['id'], null), 'drugi raz nie ma czego');

echo $fail ? "noint_test: $fail błędów z $n\n" : "noint_test: OK ($n)\n";
exit($fail ? 1 : 0);
