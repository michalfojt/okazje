<?php
// php imgai_test.php <katalog_site> <katalog_danych> : brakujące zdjęcia z wyszukiwarki, wybierane przez model.
declare(strict_types=1);
[, $site, $data] = $argv;
$port = 8797;
$base = "http://127.0.0.1:$port";
$cfg = require "$site/config.php";
file_put_contents("$site/config.php", "<?php\nreturn " . var_export(['openrouter_base' => $base, 'bing_base' => $base, 'ddg_base' => $base, 'allow_private_hosts' => true] + $cfg, true) . ";\n");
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
// model niedostępny (429): próbujemy następnego i próba się nie marnuje
imgai_patch(function (array $s) use ($b) { $s['at'] = 0; $s['items']["of:$b"]['m'] = 2; return $s; });
file_put_contents("$site/imgai_models.log", '');
$r = imgai_run(60);
$used = file("$site/imgai_models.log", FILE_IGNORE_NEW_LINES);
$ok($used[0] === 'c/down:free' && count($used) >= 2, 'po 429 następny model ' . json_encode($used));

$ok(!imgai_due(['n' => 8, 't' => time() - 7200], time()) && imgai_due(['n' => 8, 't' => time() - 90000], time()) && !imgai_due(['n' => 20, 't' => 0], time()), 'po 8 próbach raz na dobę, po 20 koniec');
$ok(imgai_status()['last']['tried'] >= 1, 'stan dla panelu');

proc_terminate($srv);
unlink("$site/imgai_mock.php");
echo $fail ? "imgai_test: $fail błędów\n" : "imgai_test: OK ($n sprawdzeń)\n";
exit($fail ? 1 : 0);
