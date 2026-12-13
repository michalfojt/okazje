<?php
declare(strict_types=1);
// Gazetki z PDF: odczyt odpowiedzi modelu, wybór modelu, klucz i import. Bez internetu.
define('OKZ', 1);
[, $site, $data] = $argv;
require "$site/lib.php";
require "$site/lib9.php";
$n = 0;
function ok(bool $c, string $m): void { global $n; $n++; if (!$c) { echo "BŁĄD: $m\n"; exit(1); } }

$r = gaz_parse("Oto wynik:\n```json\n{\"shop\":\"Lidl\",\"valid_from\":\"2026-12-14\",\"valid_to\":\"null\",\"items\":[{\"name\":\"Masło\",\"price\":\"3,99 zł\"},{\"name\":\"bez ceny\"}]}\n```");
ok($r !== null && $r['shop'] === 'Lidl' && $r['valid_from'] === '2026-12-14' && $r['valid_to'] === null && count($r['items']) === 1, 'odpowiedź w bloku kodu');
ok(gaz_parse('nie wiem') === null && gaz_parse('{"a":1}') === null, 'odpowiedź bez pozycji');
ok(gaz_page('data:image/jpeg;base64,AAAA', 1, 'auto')['status'] === 'stop', 'bez klucza');
ok(gaz_save('zly-klucz', '') !== null && gaz_save('', 'zła nazwa') !== null, 'walidacja ustawień');
ok(gaz_save('sk-or-v1-' . str_repeat('a', 40), '') === null && gaz_settings()['key'] !== '', 'zapis klucza');
jwrite('or_models', ['at' => time(), 'list' => ['a/b:free']]);
ok(gaz_page('data:image/jpeg;base64,AAAA', 1, 'drogi/model')['status'] === 'stop', 'płatny model spoza ustawień');

$u = gaz_unique_names([['name' => 'Sok', 'price' => '3 zł', 'size' => '1 l'], ['name' => 'Sok', 'price' => '2 zł', 'size' => '0,5 l'], ['name' => 'Sok', 'price' => '3 zł', 'size' => '1 l']]);
ok(count($u) === 2 && $u[1]['name'] === 'Sok (0,5 l)', 'te same nazwy');

$in = ['hash' => str_repeat('a', 16), 'shop' => 'Lidl', 'valid_from' => date('Y-m-d'), 'valid_to' => date('Y-m-d', time() + 86400 * 5),
    'items' => [['name' => 'Masło', 'price' => '3,99 zł']]];
ok(isset(gaz_import(['shop' => ''] + $in)['error']) && isset(gaz_import(['valid_to' => ''] + $in)['error']), 'braki w formularzu');
$r = gaz_import($in);
ok(($r['ok'] ?? false) === true && $r['items'] === 1, 'import');
$l = array_values(leaflets_db()['leaflets']);
ok(count($l) === 1 && str_starts_with($l[0]['url'], 'https://iulotka.pl/') && $l[0]['shop_id'] !== null, 'zapisana gazetka');
gaz_import($in);
ok(count(leaflets_db()['leaflets']) === 1, 'ten sam plik drugi raz');
echo "OK ($n sprawdzeń)\n";
