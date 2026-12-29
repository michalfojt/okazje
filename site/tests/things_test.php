<?php
// php things_test.php <katalog_site> <katalog_danych> : „Moje rzeczy” (dane, model, dostęp przez HTTP).
declare(strict_types=1);
[, $site, $data] = $argv;
$port = 8871; $web = 8872;
$cfg = require "$site/config.php";
$orig = (string)file_get_contents("$site/config.php");
file_put_contents("$site/config.php", "<?php\nreturn " . var_export(['openrouter_base' => "http://127.0.0.1:$port"] + $cfg, true) . ";\n");
copy(__DIR__ . '/things_mock.php', "$site/things_mock.php");
$null = [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']];
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$site/things_mock.php"], $null, $p1);
$app = proc_open([PHP_BINARY, '-S', "127.0.0.1:$web", '-t', $site], $null, $p2);
usleep(600000);
define('OKZ', 1);
require "$site/lib.php";
require_once "$site/lib27.php";

$n = 0; $fail = 0;
$ok = function (bool $c, string $m) use (&$n, &$fail) { $n++; if (!$c) { $fail++; echo "BŁĄD: $m\n"; } };
$item = function (string $id) { foreach (things_all()['items'] as $it) if ($it['id'] === $id) return $it; return null; };
jwrite('openrouter', ['key' => 'sk-or-' . str_repeat('a', 30)]);

// zapis i duplikaty
$a = things_save(['name' => 'QNAP TS-864eU', 'usage' => 'kopie zapasowe', 'price' => '4999 zł', 'year' => 2024]);
$ok(isset($a['ok']), 'dodanie');
$ok(isset(things_save(['name' => 'ts-864eu  QNAP'])['dup']), 'duplikat w innej kolejności słów');
$ok(isset(things_save(['name' => 'QNAP TS-864eU'], true)['ok']), 'wymuszony duplikat');
$ok(things_save(['name' => '  '])['err'] === 'Podaj nazwę.', 'pusta nazwa');
$ok(isset(things_save(['name' => 'Dysk WD Red 4TB'])['ok']) && isset(things_save(['name' => 'Dysk WD Red 8TB'])['ok']), 'różne pojemności to różne rzeczy');
things_save(['id' => $a['id'], 'usage' => 'Nextcloud i kopie']);
$it = $item($a['id']);
$ok($it['usage'] === 'Nextcloud i kopie' && $it['hist'][0]['usage'] === 'kopie zapasowe' && $it['price'] === '4999 zł', 'zmiana i historia opisu');
$ok(things_save(['id' => 'ffffffffff', 'name' => 'x'])['code'] === 404, 'nieznany przedmiot');
$ok(things_save(['id' => $a['id'], 'url' => 'javascript:alert(1)', 'status' => 'zly']) && $item($a['id'])['url'] === '' && $item($a['id'])['status'] === 'use', 'odrzucone wartości');

$r = things_bulk("- Vespa GTS 300 | dojazdy\n2. Czujnik Aqara https://example.com/aqara\n\nhttps://example.com/p/kamera-sony-zv1.html");
$ok($r['added'] === 3, 'lista: ' . json_encode($r));
$names = array_column(things_all()['items'], 'name');
$ok(in_array('Vespa GTS 300', $names, true) && in_array('Czujnik Aqara', $names, true) && in_array('kamera sony zv1', $names, true), 'nazwy z listy');

// kategorie: nowa ze spisu nie jest szukana w okazjach
$k = things_cat_add('Kuchnia');
$ok($k === 'kuchnia' && things_cat_add('kuchnia') === 'kuchnia', 'nowa kategoria raz');
$ok(things_cat_add('notatki iPhone') === null, 'kategoria notatek nie dla spisu');
require_once "$site/lib4.php";
$fk = array_column(feed_payload()['categories'], 'key');
$ok(!in_array('kuchnia', $fk, true) && in_array('komputery', $fk, true), 'kategoria bez szukania poza feedem');

// propozycje z paragonów
things_inbox_add(['Wiertarka Parkside', 'Wiertarka Parkside', 'QNAP TS-864eU']);
$ok(things_all()['inbox'] === ['Wiertarka Parkside'], 'propozycje bez powtórek i posiadanych');
things_inbox_take('Wiertarka Parkside', true);
$ok(things_all()['inbox'] === [] && in_array('Wiertarka Parkside', array_column(things_all()['items'], 'name'), true), 'dodanie z propozycji');

// model
$s = things_suggest('mysz mx', null);
$ok(($s['cat'] ?? '') === 'komputery' && $s['brand'] === 'Logitech', 'propozycja z nazwy: ' . json_encode($s));
$secret = things_save(['name' => 'Tajny gadżet', 'noai' => true, 'usage' => 'SEKRET'])['id'];
@unlink("$site/things_mock.log");
$e = things_enrich(60);
$ok($e['done'] > 0 && $e['left'] === 0 && $item($a['id'])['ai']['acc'] === ['dysk nvme'], 'opisy modelu ' . json_encode($e));
$ok(!isset($item($secret)['ai']), 'nie dla AI bez opisu');
$pr = things_profile_build();
$ok(($pr['new'] ?? 0) === 1, 'profil odrzuca wniosek bez pokrycia: ' . json_encode($pr));
$log = (string)file_get_contents("$site/things_mock.log");
$ok(!str_contains($log, 'SEKRET') && !str_contains($log, 'Tajny') && !str_contains($log, '4999'), 'do modelu nie idą ceny ani „nie dla AI”');
$c = things_all()['claims'][0];
$ok(things_feed_note() === '', 'profil domyślnie nie idzie do feedu');
things_patch(function (array &$d) { $d['feed'] = true; return null; });
$ok(str_contains(things_feed_note(), 'domowy serwer'), 'po włączeniu idzie');
$ok(str_contains(json_encode(feed_payload(), JSON_UNESCAPED_UNICODE), 'domowy serwer'), 'w feedzie');
things_claim($c['id'], 'no');
$ok(things_all()['claims'] === [] && things_all()['rejected'] === ['Prowadzisz domowy serwer.'], 'odrzucenie');
$ok(isset(things_profile_build()['err']), 'odrzucony nie wraca');

// rzecz posiadana a „Chcę to mieć”
require_once "$site/lib28.php";
$w = wish_add('Ekspres kolbowy Sage Bambino', '')['id'];
things_patch(function (array &$d) { $d['items'][] = ['id' => '1234567890', 'name' => 'Sage Bambino ekspres kolbowy', 'brand' => '', 'model' => '', 'cat' => 'inne', 'usage' => '', 'status' => 'replace', 'freq' => '', 'again' => '', 'tags' => [], 'year' => null, 'price' => '', 'url' => '', 'img' => '', 'noai' => false, 'added' => date('c'), 'updated' => date('c'), 'hist' => []]; return null; });
$ok(things_sweep_wish() === [], '„chcę wymienić” zostaje na liście życzeń');
things_patch(function (array &$d) { foreach ($d['items'] as &$x) if ($x['id'] === '1234567890') $x['status'] = 'use'; return null; });
$ok(things_sweep_wish() === [$w] && !in_array($w, array_column(wish_items(), 'id'), true), 'posiadana rzecz schodzi z listy');
$m = array_column(things_marks(), null, 'id')['1234567890'];
$ok(in_array($w, $m['ids'], true) && in_array('Ekspres kolbowy Sage Bambino', $m['names'], true), 'karta pozna ją po id i nazwie');
things_save(['name' => 'Sage Bambino ekspres kolbowy', 'url' => 'https://example.com/sklep/bambino']);
$m = array_column(things_marks(), null, 'id')['1234567890'];
$ok(in_array(oid('https://example.com/sklep/bambino'), $m['ids'], true), 'duplikat z oferty zapamiętuje jej adres');

$long = wish_add('Ekspres kolbowy De Longhi Dedica stalowy EC885 nowy', '')['id'];
$case = wish_add('Etui do De Longhi Dedica EC885 czarne', '')['id'];
things_save(['name' => 'De Longhi Dedica EC885']);
$left = array_column(wish_items(), 'id');
$ok(!in_array($long, $left, true) && in_array($case, $left, true), 'długi tytuł schodzi z listy, dodatek zostaje');

// znaczniki i eksport
$marks = array_column(things_marks(), null, 'id');
$ok(in_array(['ts', '864eu'], $marks[$a['id']]['own'], true), 'kod modelu w znacznikach');
$m8 = things_save(['name' => 'QNAP TS-464-8G'])['id'];
$ok(in_array(['ts', '464'], array_column(things_marks(), null, 'id')[$m8]['own'], true), 'kod modelu bez końcówki pamięci');
things_save(['name' => '=HYPERLINK("x")'], true);
$csv = things_export('csv');
$ok(str_contains($csv, "'=HYPERLINK") && str_contains($csv, 'Vespa GTS 300'), 'eksport CSV bez formuł');

// HTTP: właściciel, gość, telefon
$jar = [];
$http = function (string $path, ?array $json = null, array $headers = [], ?array $form = null) use ($web, &$jar) {
    $h = curl_init("http://127.0.0.1:$web/$path");
    if ($jar) $headers[] = 'Cookie: ' . implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($jar), $jar));
    curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$jar) {
        if (preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)/i', $l, $m)) $jar[$m[1]] = $m[2]; return strlen($l); }]);
    if ($json !== null) { curl_setopt($h, CURLOPT_POSTFIELDS, json_encode($json)); $headers[] = 'Content-Type: application/json'; }
    if ($form !== null) curl_setopt($h, CURLOPT_POSTFIELDS, http_build_query($form));
    curl_setopt($h, CURLOPT_HTTPHEADER, $headers);
    $body = (string)curl_exec($h);
    return [(int)curl_getinfo($h, CURLINFO_RESPONSE_CODE), $body, (string)curl_getinfo($h, CURLINFO_CONTENT_TYPE)];
};
$csrf = function () use ($http) { preg_match('/name="csrf" content="([a-f0-9]{32})"/', $http('index.php')[1], $m); return $m[1] ?? ''; };
$login = function (string $u, string $pw) use ($http, $csrf, &$jar) { $jar = []; $t = $csrf(); $http('index.php', null, [], ['act' => 'login', 'user' => $u, 'pass' => $pw, 'csrf' => $t]); return $csrf(); };

$jar = [];
$ok($http('api.php?a=things')[0] === 401, 'bez logowania 401');
$t = $login('michal', 'testtesttest');
$page = $http('index.php')[1];
preg_match_all('/data-tab="([a-z]+)"/', $page, $tabs);
$ok($tabs[1] === ['oferty', 'gazetki', 'lista', 'produkty', 'wiecej'] && str_contains($page, 'assets/things.js'), 'menu właściciela: pięć pozycji, Moje rzeczy w „Więcej”');
$ok($http('api.php?a=things')[0] === 200, 'stan dla właściciela');
$jpeg = (function () { $im = imagecreatetruecolor(40, 30); ob_start(); imagejpeg($im); return (string)ob_get_clean(); })();
[$code, $body] = $http('api.php?a=thing_save', ['item' => ['name' => 'Aparat testowy'], 'image' => 'data:image/jpeg;base64,' . base64_encode($jpeg)], ["X-CSRF: $t"]);
$r = json_decode($body, true);
$ok($code === 200 && !empty($r['id']), "zapis przez API: $code $body");
[$code, $body, $type] = $http('api.php?a=thing_img&id=' . $r['id']);
$ok($code === 200 && $type === 'image/jpeg' && $body === $jpeg, 'zdjęcie po zalogowaniu');
$ok(is_file("$data/things/.htaccess"), 'blokada katalogu zdjęć');
$ok($http('api.php?a=thing_save', ['item' => ['name' => 'bez tokenu']])[0] >= 400, 'POST wymaga CSRF');
$ok($http('api.php?a=thing_save', ['item' => ['name' => 'zły obraz'], 'image' => 'data:image/jpeg;base64,' . base64_encode('<?php')], ["X-CSRF: $t"])[0] === 400, 'zły obraz odrzucony');
$ok($http('api.php?a=thing_remove', ['id' => $r['id']], ["X-CSRF: $t"])[0] === 200 && th_img_path($r['id']) === null, 'usunięcie ze zdjęciem');

require_once "$site/lib3.php";
user_save('guest', 'haslogoscia1', 'guest');
// „Szukam teraz”: opis, opracowanie przez model, feed, import, usuwanie
require_once "$site/lib4.php";
require_once "$site/lib32.php";
$ok(!in_array(SEEK_CAT, array_column(categories(), 'key'), true), 'bez opisu nie ma kategorii');
seek_save('Cichy mini PC na Proxmoxa, do 1500 zł');
$sk = seek_data();
$ok(count($sk['items']) === 1 && $sk['items'][0]['max'] === 1500 && $sk['items'][0]['want'] === 'na Proxmoxa 32 GB' && $sk['err'] === '', 'pozycje z modelu ' . json_encode($sk));
$f = feed_payload()['categories'];
$sid = $sk['items'][0]['id'];
$ok($f[0]['key'] === SEEK_CAT && str_contains($f[0]['how'], "$sid | Mini PC") && str_contains($f[0]['how'], 'budżet do 1500 zł') && str_contains($f[0]['how'], 'Cichy mini PC'), 'pierwsza w feedzie');
$ok(!str_contains($f[1]['how'], 'domowy serwer') || $f[1]['key'] !== SEEK_CAT, 'profil nie trafia do „Szukam”');
$ok(!str_contains($f[0]['how'], 'domowy serwer'), 'profil zostaje przy zwykłych kategoriach');
$ok(!in_array(SEEK_CAT, array_column(things_cats(), 'key'), true), 'nie jest kategorią spisu');
ingest_batch(['run' => date('c'), 'offers' => [['category' => 'szukam', 'title' => 'Mini PC X', 'url' => 'https://s.example/x', 'price' => '1400 zł']]], 's1.json');
$ok(jread('offers', [])['offers'][oid('https://s.example/x')]['category'] === SEEK_CAT, 'import zachowuje kategorię');
$ok(!seek_drop('ffffff') && seek_drop($sid) && seek_data()['text'] === '', 'usunięcie ostatniej pozycji czyści opis');
$ok(!in_array(SEEK_CAT, array_column(feed_payload()['categories'], 'key'), true) && in_array(SEEK_CAT, array_column(categories(), 'key'), true), 'bez opisu poza feedem, etykieta zostaje');
seek_save('siedem rzeczy');
$ok(count(seek_data()['items']) === 12, 'liczba pozycji bez limitu');
jwrite('openrouter', []);
seek_save('robot koszący');
$ok(seek_data()['err'] !== '' && str_contains(feed_payload()['categories'][0]['how'], 'robot koszący'), 'bez modelu idzie sam opis');
seek_save('  ');
$ok(seek_data()['text'] === '', 'puste pole wyłącza');
jwrite('openrouter', ['key' => 'sk-or-' . str_repeat('a', 30)]);

$t = $login('guest', 'haslogoscia1');
$codes = [];
foreach (['things', 'things_marks', 'things_export', 'thing_img&id=' . $a['id']] as $x) $codes[] = $http("api.php?a=$x")[0];
$codes[] = $http('api.php?a=thing_save', ['item' => ['name' => 'od gościa']], ["X-CSRF: $t"])[0];
$codes[] = $http('api.php?a=thing_seek', ['text' => 'od gościa'], ["X-CSRF: $t"])[0];
$ok(array_unique($codes) === [403], 'gość bez dostępu: ' . implode(',', $codes));
$ok(!str_contains($http('index.php')[1], '#/rzeczy'), 'gość bez menu');

// skrót na iPhonie
require_once "$site/lib7.php";
$jar = [];
$tok = notes_token();
[$code, $body] = $http('add.php', ['token' => $tok, 'text' => 'Słuchawki Sony WH-1000XM5', 'mode' => 'thing']);
$ok($code === 200 && str_contains($body, 'Dodano do Moich rzeczy'), "skrót: $code $body");
$ok(str_contains($http('add.php', ['token' => $tok, 'text' => 'Słuchawki Sony WH-1000XM5', 'mode' => 'thing'])[1], 'Już jest'), 'skrót: duplikat');
$ok($http('add.php', ['token' => 'zly', 'text' => 'x', 'mode' => 'thing'])[0] >= 400, 'skrót: zły token');

proc_terminate($srv); proc_terminate($app);
file_put_contents("$site/config.php", $orig);
@unlink("$site/things_mock.php"); @unlink("$site/things_mock.log");
foreach (glob("$data/things/{,.}*", GLOB_BRACE) ?: [] as $f) if (is_file($f)) unlink($f);
@rmdir("$data/things");
echo $fail ? "things_test: $fail z $n BŁĘDÓW\n" : "things_test: wszystko OK ($n)\n";
exit($fail ? 1 : 0);
