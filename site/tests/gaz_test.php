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

// płatne modele: wybór z cennika API, koszt strony, brak płatnego modelu bez wyboru
$mk = fn(string $id, float $in, float $out, array $mods = ['text', 'image'], array $outm = ['text'], int $ctx = 128000) => ['id' => $id, 'name' => "N $id", 'context_length' => $ctx,
    'architecture' => ['input_modalities' => $mods, 'output_modalities' => $outm], 'pricing' => ['prompt' => (string)$in, 'completion' => (string)$out]];
$api = [
    $mk('google/gemini-x-flash-lite', 1e-7, 4e-7), $mk('google/gemini-x-pro', 2e-6, 1.2e-5), $mk('openai/gpt-x-mini', 4e-7, 1.6e-6),
    $mk('qwen/qwen-x-vl', 2e-7, 8e-7), $mk('anthropic/claude-x-haiku', 1e-6, 5e-6), $mk('mistralai/mistral-x-small', 2e-7, 6e-7),
    $mk('google/gemini-x-flash:free', 0, 0), $mk('google/gemini-x-flash:thinking', 1e-7, 4e-7), $mk('openai/gpt-x-image', 1e-7, 4e-7, ['text', 'image'], ['image']),
    $mk('obcy/tani-model', 1e-9, 1e-9), $mk('openai/gpt-x-text', 1e-7, 1e-7, ['text']), $mk('openai/gpt-x-krotki', 1e-7, 1e-7, ['text', 'image'], ['text'], 8000),
    $mk('qwen/qwen-x-r1', 1e-7, 1e-7), $mk('openai/gpt-x-drogi', 5e-5, 5e-5),
];
$pick = gaz_paid_pick($api);
$ids = array_column($pick, 'id');
ok(count($pick) === 4 && $ids[0] === 'google/gemini-x-flash-lite', 'płatne: 4 pozycje, najtańszy pierwszy');
ok(!array_intersect($ids, ['google/gemini-x-pro', 'google/gemini-x-flash:free', 'google/gemini-x-flash:thinking', 'openai/gpt-x-image', 'obcy/tani-model', 'openai/gpt-x-text', 'openai/gpt-x-krotki', 'qwen/qwen-x-r1', 'openai/gpt-x-drogi']), 'płatne: odrzucone warianty');
ok(abs($pick[0]['est100'] - 100 * (GAZ_EST_IN * 1e-7 + GAZ_EST_OUT * 4e-7)) < 1e-9 && $pick[0]['est100'] > 0.1 && $pick[0]['est100'] < 0.2, 'płatne: koszt 100 stron');
ok(in_array('google/gemini-x-flash-lite', array_column(gaz_paid_pick($api, 2), 'id'), true), 'płatne: Google zawsze w wyborze');
jwrite('or_paid', ['at' => time(), 'list' => $pick]);
ok(array_column(gaz_paid_models(), 'id') === $ids, 'płatne: lista z pamięci');
$r = gaz_page('data:image/jpeg;base64,AAAA', 1, 'drogi/model');
ok($r['status'] === 'stop' && str_contains($r['error'], 'nie ma na liście'), 'płatny model spoza listy');
$r = gaz_page('data:image/jpeg;base64,AAAA', 1, 'google/gemini-x-flash-lite');
ok($r['status'] === 'stop', 'płatny model bez włączonego trybu płatnego odrzucony');
ok(gaz_page('data:image/jpeg;base64,AAAA', 1, 'auto')['status'] !== 'ok', 'auto nie używa płatnych');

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

// tryb płatny: na czas albo do kwoty
const M = 'google/gemini-x-flash-lite';
ok(paid_consent() === null, 'tryb: domyślnie darmowe');
ok(paid_consent_set(M, 0, 0) !== null && paid_consent_set(M, 1, 1) !== null, 'tryb: czas albo budżet, nie oba');
ok(paid_consent_set(M, 500) !== null && paid_consent_set(M, 0, 100) !== null, 'tryb: granice');
ok(paid_consent_set('drogi/model', 1) !== null, 'tryb: model spoza listy płatnych');
ok(gaz_post('/chat/completions', 'x', ['model' => M], 1) === [0, null], 'bramka: bez trybu płatne zapytanie nie wychodzi');
ok(paid_consent_set(M, 2.5) === null, 'tryb: ręczna liczba godzin');
$c = paid_consent();
ok($c !== null && $c['model'] === M && $c['until'] - $c['from'] === 9000, 'tryb: model i czas');
$plan = or_plan([['meta/muse-ember-1.1:free', 'low']]);
ok($plan[0][0] === M && $plan[1][0] === 'meta/muse-ember-1.1:free', 'tryb: płatny model pierwszy, darmowe zapasem');
jwrite('paid_consent', ['model' => M, 'from' => time() - 8000, 'until' => time() - 800, 'hours' => 2]);
ok(paid_consent() === null && or_plan([['meta/muse-ember-1.1:free', 'low']])[0][0] === 'meta/muse-ember-1.1:free', 'tryb: po czasie wraca do darmowych');
@unlink(data_dir() . '/or_spend.log');
ok(paid_consent_set(M, 0, 1) === null && paid_consent()['budget'] === 1.0, 'budżet: włączony');
paid_log_cost(M, 0.6);
paid_log_cost('meta/muse-ember-1.1:free', 5);
ok(abs(paid_consent()['spent'] - 0.6) < 1e-9, 'budżet: liczone tylko płatne');
paid_log_cost(M, 0.4);
ok(paid_consent() === null && paid_last()['active'] === false, 'budżet: wyczerpany, wracają darmowe');
ok(gaz_post('/chat/completions', 'x', ['model' => M], 1) === [0, null], 'budżet: bramka blokuje');
paid_consent_off();
ok(paid_consent() === null && paid_last() === null, 'tryb: wyłączenie');
@unlink(data_dir() . '/or_spend.log');

// „nie interesuje mnie”
ok(skip_key('Masło Łaciate (wariant 2)') === skip_key('masło łaciate'), 'klucz bez sufiksu wariantu');
ok(skip_set(['Karma dla psa Pedigree 1 kg'], true) === 1 && skip_set(['karma dla psa pedigree 1 kg'], true) === 0, 'oznaczenie jest idempotentne (wielkość liter)');
ok(skip_mask(['Karma dla psa Pedigree 1 kg (wariant 2)', 'Masło', '']) === [true, false, false], 'maska nazw');
$p = leaflet_promos();
ok(count($p) === 1 && $p[0]['skip'] === false, 'promocja bez flagi');
skip_set(['Masło'], true);
$p = leaflet_promos();
ok($p[0]['skip'] === true, 'promocja z flagą ma skip=true');
ok(skip_set(['MASŁO'], false) === 1 && leaflet_promos()[0]['skip'] === false, 'przywrócenie');

// import 1000 pozycji naraz
$big = ['hash' => str_repeat('b', 16), 'shop' => 'Lidl', 'valid_from' => date('Y-m-d'), 'valid_to' => date('Y-m-d', time() + 86400 * 5),
    'items' => array_map(fn($i) => ['name' => "Towar numer $i", 'price' => '1,' . ($i % 90 + 10) . ' zł'], range(1, 800))];
$r = gaz_import($big);
ok(($r['ok'] ?? false) === true && $r['items'] === 800, 'import 800 pozycji');
$big['items'][] = ['name' => 'Za dużo', 'price' => '1 zł'];
ok(isset(gaz_import(['hash' => str_repeat('c', 16)] + $big)['error']), 'powyżej 800 pozycji odrzucone');
// z gazetki do „Moich produktów”: pozycja, cała marka, kategoria, brak duplikatów
require_once "$site/lib3.php";
$before = count(products());
$r = product_from_promo(['name' => 'Dove żel pod prysznic 250 ml', 'brand' => 'Dove', 'scope' => 'item']);
ok(!empty($r['ok']) && empty($r['existed']) && $r['product']['name'] === 'Dove żel pod prysznic 250 ml' && $r['product']['brand'] === 'Dove', 'z gazetki: pozycja trafia do produktów');
$r = product_from_promo(['name' => 'dove żel POD prysznic 250 ml', 'scope' => 'item']);
ok(!empty($r['existed']) && count(products()) === $before + 1, 'z gazetki: ta sama nazwa nie dubluje');
$r = product_from_promo(['name' => 'Nivea - wszystkie produkty', 'scope' => 'brand', 'applies_to' => 'Nivea']);
ok($r['product']['name'] === 'Nivea' && $r['product']['brand'] === 'Nivea', 'z gazetki: cała marka → produkt o nazwie marki');
$r = product_from_promo(['name' => '-30% na kosmetyki', 'scope' => 'category', 'applies_to' => 'żele pod prysznic']);
ok($r['product']['name'] === 'żele pod prysznic' && $r['product']['brand'] === '' && $r['product']['keywords'] === 'żele pod prysznic', 'z gazetki: kategoria → słowa kluczowe');
ok(isset(product_from_promo(['name' => ''])['err']), 'z gazetki: pusta nazwa odrzucona');
ok(product_delete($r['product']['id']) && count(products()) === $before + 2, 'usunięcie produktu z listy');

echo "OK ($n sprawdzeń)\n";
