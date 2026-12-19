<?php
// php imgai_test.php <katalog_site> <katalog_danych> : brakujące zdjęcia z wyszukiwarki, wybierane przez model.
declare(strict_types=1);
[, $site, $data] = $argv;
$port = 8797;
$base = "http://127.0.0.1:$port";
$cfg = require "$site/config.php";
file_put_contents("$site/config.php", "<?php\nreturn " . var_export(['openrouter_base' => $base, 'bing_base' => $base, 'ddg_base' => $base, 'allow_private_hosts' => true, 'imgai_gap' => 0] + $cfg, true) . ";\n");
copy(__DIR__ . '/imgai_mock.php', "$site/imgai_mock.php");
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$site/imgai_mock.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $p);
usleep(500000);
define('OKZ', 1);
require "$site/lib.php";
require_once "$site/lib14.php";

$n = 0; $fail = 0;
$ok = function (bool $c, string $m) use (&$n, &$fail) { $n++; if (!$c) { $fail++; echo "BŁĄD: $m\n"; } };

jwrite('openrouter', ['key' => 'sk-or-' . str_repeat('a', 30)]);
$mk = fn(string $id, string $title) => ['id' => $id, 'title' => $title, 'url' => "https://sklep.invalid/$id", 'shop' => 'Sklep', 'price' => '10 zł', 'image' => null, 'category' => 'inne'];
$a = str_repeat('a', 12); $b = str_repeat('b', 12);
jwrite('offers', ['offers' => [$a => $mk($a, 'Prosty produkt X1'), $b => $mk($b, 'trudny produkt Y2')], 'batches' => [['id' => '1', 'ts' => date('c'), 'offer_ids' => [$a, $b]]]]);
notes_add('Pozycja z notatki | https://sklep.invalid/n', false);

$r = imgai_run(60);
$offers = jread('offers', [])['offers'];
$ok($r['tried'] === 3 && $r['found'] === 2 && !$r['skipped'], 'pierwszy przebieg ' . json_encode($r));
$ok($offers[$a]['image'] === "img/$a.png" && $offers[$a]['image_via'] === 'ai', 'zdjęcie oferty');
$ok(!empty(notes_all()[0]['image']), 'zdjęcie pozycji z notatki');
$ok(empty($offers[$b]['image']) && imgai_state()['items']["of:$b"]['q'] === 'trudny lepsze hasło', 'trudny czeka z lepszym hasłem');
$ok(imgai_run(60)['skipped'] === true, 'częściej niż co godzinę się nie uruchamia');
imgai_patch(function (array $s) use ($b) { $s['at'] = 0; $s['items']["of:$b"]['t'] = 0; return $s; });
$r = imgai_run(60);
$t = imgai_state()['items']["of:$b"];
$ok($r['found'] === 1 && $t['model'] === 'b/two:free' && $t['n'] === 2, 'drugi przebieg innym modelem ' . json_encode($t));

$url = $t['img'];
$ok(imgai_reject($b) && empty(jread('offers', [])['offers'][$b]['image']) && !is_file("$site/img/$b.png"), 'odrzucone zdjęcie znika');
$ok(in_array($url, imgai_state()['items']["of:$b"]['bad'], true), 'odrzucony adres zapamiętany');
$ok(!imgai_reject($b), 'bez zdjęcia nie ma czego odrzucać');
// model niedostępny (429) i model z błędnym JSON: próbujemy następnych, próba się nie marnuje, oba dostają godzinę przerwy
imgai_patch(function (array $s) use ($b) { $s['at'] = 0; $s['items']["of:$b"]['m'] = 2; return $s; });
file_put_contents("$site/imgai_models.log", '');
$r = imgai_run(60);
$used = file("$site/imgai_models.log", FILE_IGNORE_NEW_LINES);
$ok($used[0] === 'c/down:free' && $used[1] === 'd/badjson:free' && count($used) >= 3, 'po 429 i złym JSON następny model ' . json_encode($used));
$cool = imgai_cool();
$ok(isset($cool['c/down:free'], $cool['d/badjson:free']) && !isset($cool['a/one:free']) && $cool['c/down:free'] - time() > 3500, 'przerwa godzinna po 429 i złym JSON ' . json_encode($cool));
$st = imgai_state()['stats'][date('Y-m-d')];
$ok($st['c/down:free']['rate'] === 1 && $st['d/badjson:free']['json'] === 1 && $st['a/one:free']['ok'] >= 3 && $st['a/one:free']['found'] === 2, 'statystyki modeli ' . json_encode($st));
$ok(imgai_state()['stats'][date('Y-m-d')]['b/two:free']['bad'] === 1, 'odrzucone zdjęcie obciąża model, który je wybrał');

// w czasie przerwy model nie dostaje zapytań
imgai_patch(function (array $s) use ($b) { $s['at'] = 0; $s['items']["of:$b"]['t'] = 0; $s['items']["of:$b"]['m'] = 2; return $s; });
file_put_contents("$site/imgai_models.log", '');
imgai_run(60);
$used = file("$site/imgai_models.log", FILE_IGNORE_NEW_LINES);
$ok($used && !in_array('c/down:free', $used, true) && !in_array('d/badjson:free', $used, true), 'modele po przerwie pominięte ' . json_encode($used));
// po godzinie model znów dostaje jedną próbę
imgai_patch(function (array $s) { $s['cool']['c/down:free'] = time() - 1; return $s; });
$ok(in_array('c/down:free', imgai_available(), true) && !in_array('d/badjson:free', imgai_available(), true), 'po godzinie model wraca');
// wszystkie modele w przerwie: przebieg nic nie rusza
imgai_patch(function (array $s) use ($b) { foreach (['a/one:free', 'b/two:free', 'c/down:free', 'd/badjson:free'] as $m) $s['cool'][$m] = time() + 600; $s['at'] = 0; $s['items']["of:$b"]['t'] = 0; return $s; });
$before = imgai_state()['items']["of:$b"]['n'];
$r = imgai_run(60);
$ok($r['tried'] === 0 && $r['error'] !== '' && imgai_state()['at'] === 0 && imgai_state()['items']["of:$b"]['n'] === $before, 'bez dostępnych modeli przebieg nic nie liczy ' . json_encode($r));
imgai_patch(function (array $s) { $s['cool'] = []; return $s; });

// model dnia: w teście biorą udział dwa pierwsze modele, kolejny dzień zaczyna od drugiego, reszta idzie za nim jako zapas
$ex = imgai_state()['exp'];
$ok($ex['start'] === date('Y-m-d') && $ex['order'] === ['a/one:free', 'b/two:free'] && imgai_order()[0] === 'a/one:free', 'dzień 1 zaczyna od pierwszego modelu ' . json_encode($ex));
imgai_patch(function (array $s) { $s['exp']['start'] = date('Y-m-d', strtotime('-1 day')); return $s; });
$o = imgai_order();
$ok($o[0] === 'b/two:free' && count($o) === 4 && count(array_unique($o)) === 4, 'dzień 2 zaczyna od drugiego modelu ' . json_encode($o));
imgai_patch(function (array $s) { $s['exp']['start'] = date('Y-m-d'); return $s; });

// wniosek z testu: poprawne zdjęcia na zapytanie, za mało zapytań = brak wniosku
$rows = imgai_model_stats();
$ok(str_starts_with(imgai_verdict($rows), 'Za mało danych'), 'bez danych brak wniosku ' . imgai_verdict($rows));
imgai_patch(function (array $s) {
    $d = date('Y-m-d');
    $s['stats'] = [$d => [
        'a/one:free' => ['calls' => 10, 'ok' => 10, 'found' => 3] + imgai_blank(),
        'b/two:free' => ['calls' => 10, 'ok' => 9, 'found' => 6, 'bad' => 1, 'json' => 1] + imgai_blank(),
        'c/down:free' => ['calls' => 10, 'ok' => 2, 'found' => 2, 'rate' => 8] + imgai_blank(),
        'd/badjson:free' => ['calls' => 2, 'ok' => 2, 'found' => 2] + imgai_blank()]];
    return $s;
});
$rows = imgai_model_stats();
$v = imgai_verdict($rows);
$ok($rows[0]['model'] === 'b/two:free' && $rows[0]['good'] === 5 && $rows[0]['rate_pct'] === 50 && $rows[0]['err_pct'] === 10, 'ranking modeli ' . json_encode($rows[0]));
$ok(str_contains($v, 'b/two:free') && str_contains($v, '5 dobrych zdjęć w 10 zapytaniach (50%)') && $rows[3]['model'] === 'd/badjson:free', 'wniosek ' . $v);
$ok(imgai_status()['verdict'] === $v && imgai_status()['model_today'] === 'a/one:free', 'stan dla panelu zawiera model dnia i wniosek');

// brak wyników: przyczyna zapisana przy pozycji i w dzienniku (Bing: pusta strona, DuckDuckGo: brak odpowiedzi)
imgai_patch(function (array $s) { $s['cool'] = []; return $s; });
$c = str_repeat('c', 12);
$db = jread('offers', []); $db['offers'][$c] = $mk($c, 'pustka produkt Z9'); $db['batches'][0]['offer_ids'][] = $c; jwrite('offers', $db);
$r = imgai_one("of:$c", imgai_targets()["of:$c"], gaz_settings()['key'], time() + 30);
$it = imgai_state()['items']["of:$c"] ?? [];
$ok($r['status'] === 'nocand' && str_contains((string)($it['diag'] ?? ''), 'bing: strona bez wyników') && str_contains((string)($it['diag'] ?? ''), 'duckduckgo: brak odpowiedzi HTTP'), 'przyczyna braku kandydatów ' . json_encode($it, JSON_UNESCAPED_UNICODE));
$ev = array_values(array_filter(ev_read('img', time() - 60, time() + 60), fn($e) => ($e['key'] ?? '') === "of:$c"));
$ok(count($ev) === 1 && str_contains((string)$ev[0]['err'], 'bing:'), 'przyczyna w dzienniku zdarzeń');
$db = jread('offers', []); unset($db['offers'][$c]); $db['batches'][0]['offer_ids'] = array_values(array_diff($db['batches'][0]['offer_ids'], [$c])); jwrite('offers', $db);
imgai_patch(function (array $s) use ($c) { unset($s['items']["of:$c"]); return $s; });

$ok(!imgai_due(['n' => 8, 't' => time() - 7200], time()) && imgai_due(['n' => 8, 't' => time() - 90000], time()) && !imgai_due(['n' => 20, 't' => 0], time()), 'po 8 próbach raz na dobę, po 20 koniec');
$ok(imgai_status()['last']['tried'] >= 1, 'stan dla panelu');

// parser odpowiedzi modelu: ogrodzenia, tekst wokół, klamry w query, same liczby, śmieci
$pa = fn(string $t) => imgai_parse_answer($t);
$ok($pa('{"pick":2,"score":90,"query":""}') === ['pick' => 2, 'score' => 90, 'query' => ''], 'parser: czysty JSON');
$ok(($pa("```json\n{\"pick\": 3, \"score\": 85, \"query\": \"\"}\n```")['pick'] ?? 0) === 3, 'parser: ogrodzenie ```json');
$ok(($pa('Myślę... {"pick":1,"score":40,"query":"a"} Ostatecznie: {"pick":2,"score":88,"query":"x {y} z"}')['pick'] ?? 0) === 2, 'parser: ostatni obiekt i klamry w query');
$x = $pa('Wybieram: pick: 2, score: 91, query: "lepsze hasło"');
$ok($x !== null && $x['pick'] === 2 && $x['score'] === 91 && $x['query'] === 'lepsze hasło', 'parser: same liczby ' . json_encode($x));
$ok($pa('{"pick":0,"score":150}')['score'] === 100 && $pa('{"pick":"2"}')['pick'] === 2, 'parser: zakres score i pick jako tekst');
$ok($pa('') === null && $pa('Wybieram obraz drugi, bo ładniejszy.') === null && $pa('{"score":90}') === null, 'parser: brak pick to błąd');

// kolejność z prób: Nemotron, Muse Ember, Gemma; nieznane modele za nimi
jwrite('or_models', ['at' => time(), 'list' => ['x/other:free', 'google/gemma-4-31b-it:free', 'meta/muse-ember-1.1:free', 'nvidia/nemotron-3.5-super-vl:free']]);
$ok(imgai_models() === ['nvidia/nemotron-3.5-super-vl:free', 'meta/muse-ember-1.1:free', 'google/gemma-4-31b-it:free', 'x/other:free'], 'kolejność modeli ' . json_encode(imgai_models()));

proc_terminate($srv);
unlink("$site/imgai_mock.php");
echo $fail ? "imgai_test: $fail błędów\n" : "imgai_test: OK ($n sprawdzeń)\n";
exit($fail ? 1 : 0);
