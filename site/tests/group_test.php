<?php
declare(strict_types=1);
// Łączenie produktów: ręczne grupy, historia cen, filtr i automat (z atrapą modelu). Bez internetu.
define('OKZ', 1);
[, $site, $data] = $argv;
$port = 8793;
$cfg = require "$site/config.php";
file_put_contents("$site/config.php", "<?php\nreturn " . var_export(['openrouter_base' => "http://127.0.0.1:$port"] + $cfg, true) . ";\n");
require "$site/lib.php";
require "$site/lib3.php";
require "$site/lib8.php";
require "$site/lib9.php";
$n = 0;
function ok(bool $c, string $m): void { global $n; $n++; if (!$c) { echo "BŁĄD: $m\n"; exit(1); } }
function leaflet(string $shop, string $from, string $to, array $items): array {
    $url = "https://example.com/$shop-$from";
    return ['id' => leaflet_id($url, $from), 'shop' => $shop, 'title' => $shop, 'url' => $url, 'valid_from' => $from, 'valid_to' => $to,
            'items' => array_map('norm_leaflet_item', $items)];
}
function put(array ...$ls): void {
    $db = leaflets_db();
    foreach ($ls as $l) $db['leaflets'][$l['id']] = $l;
    jwrite('leaflets', $db);
}
function row(array $l, string $name): array { return ['leaflet_id' => $l['id'], 'name' => $name]; }
function promo(string $name): array { foreach (leaflet_promos() as $p) if ($p['name'] === $name) return $p; return []; }
function only(): array { $g = groups_db()['groups']; return [(string)array_key_first($g), reset($g)]; }

$d = fn(int $days) => date('Y-m-d', time() + 86400 * $days);
// historia: te same produkty pod dwiema nazwami
arch_put([leaflet('Biedronka', $d(-30), $d(-24), [['name' => 'Awokado Hass', 'price' => '3,99 zł']]),
          leaflet('Lidl', $d(-20), $d(-14), [['name' => 'Awokado', 'price' => '4,49 zł']])]);
$b = leaflet('Biedronka', $d(0), $d(6), [['name' => 'Awokado Hass', 'price' => '2,49 zł'], ['name' => 'Brokuł 500 g', 'price' => '3,99 zł'], ['name' => 'Mleko 2% 1 l', 'price' => '3 zł']]);
$l = leaflet('Lidl', $d(0), $d(6), [['name' => 'Awokado', 'price' => '2,99 zł'], ['name' => 'Wszystkie warzywa', 'scope' => 'category', 'applies_to' => 'warzywa', 'deal' => '-20%']]);
put($b, $l);

ok(promo('Awokado Hass')['score']['n'] === 1, 'przed połączeniem tylko historia własnej nazwy');

ok(isset(group_merge(['name' => 'X', 'rows' => [row($b, 'Awokado Hass')]])['err']), 'jedna pozycja to za mało');
ok(isset(group_merge(['name' => '', 'rows' => [row($b, 'Awokado Hass'), row($l, 'Awokado')]])['err']), 'brak nazwy');
ok(isset(group_merge(['name' => 'X', 'rows' => [row($b, 'Awokado Hass'), row($l, 'Wszystkie warzywa')]])['err']), 'promocji na kategorię nie łączymy');
$r = group_merge(['name' => 'Awokado', 'auto' => false, 'rows' => [row($b, 'Awokado Hass'), row($l, 'Awokado')]]);
ok(!empty($r['ok']), 'ręczne połączenie');
[$gid, $g] = only();
ok(count($g['members']) === 2 && array_column($g['members'], 'method') === ['manual', 'manual'], 'dwie nazwy, ręcznie');
ok(promo('Awokado')['group']['id'] === $gid && promo('Brokuł 500 g')['group'] === null, 'grupa przy pozycji');
ok(promo('Awokado Hass')['score']['n'] === 2 && promo('Awokado')['score']['n'] === 2, 'wspólna historia obu nazw');
arch_sync();
$a = archive_view('leaflets')['items'];
$merged = array_values(array_filter($a, fn($x) => str_contains($x['name'], 'połączony')));
ok(count($merged) === 1 && count($merged[0]['pts']) >= 4, 'Archiwum: jeden produkt z całą historią');

// kolejna gazetka z tą samą nazwą trafia do grupy sama
$k = leaflet('Kaufland', $d(1), $d(7), [['name' => 'AWOKADO HASS', 'price' => '3 zł']]);
put($k);
ok(promo('AWOKADO HASS')['group']['id'] === $gid, 'ta sama nazwa w nowej gazetce');

// filtr
$it = fn(string $name, string $size = '') => ['key' => group_key(['name' => $name]), 'u' => parse_qty("$name $size")[1] ?? '', 'q' => null];
ok(group_prefilter($g, $it('Awokado dojrzałe')) === 'auto', 'filtr: wspólne słowo');
ok(group_prefilter($g, $it('Pomidory')) === null, 'filtr: brak wspólnego słowa');
ok(group_prefilter($g, $it('Awokado bio')) === null, 'filtr: bio i nie-bio');
ok(group_prefilter($g, $it('Awokado 2% kremowe')) === 'ask', 'filtr: liczba tylko po jednej stronie');
$milk = ['name' => 'Mleko', 'members' => [group_key(['name' => 'Mleko 2%']) => ['u' => 'l']]];
ok(group_prefilter($milk, $it('Mleko 3,2%', '1 l')) === null, 'filtr: 2% i 3,2%');
ok(group_prefilter($milk, $it('Mleko 2%', '500 g')) === null, 'filtr: litry i kilogramy');

// automat: bez klucza, potem z atrapą
$new = leaflet('Carrefour', $d(0), $d(6), [['name' => 'Awokado dojrzałe', 'price' => '3 zł'], ['name' => 'Awokado mini', 'price' => '2 zł'],
    ['name' => 'Guacamole z awokado', 'price' => '6 zł'], ['name' => 'Banan', 'price' => '5 zł/kg']]);
put($new);
ok(group_run()['left'] === 0, 'automat wyłączony: nic do zrobienia');
ok(group_update($gid, ['auto' => true]), 'włączenie automatu');
ok(group_run()['error'] === 'Brak klucza OpenRouter.', 'brak klucza');
gaz_save('sk-or-v1-' . str_repeat('a', 40), '');
jwrite('or_models', ['at' => time(), 'list' => ['a/b:free']]);
$pipes = [];
$p = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . "/group_mock.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
register_shutdown_function(fn() => proc_terminate($p));
usleep(700000);
$r = group_run();
ok($r['added'] === 1 && $r['pending'] === 1 && $r['error'] === null, 'automat: 1 pewny, 1 do sprawdzenia: ' . json_encode($r));
[$gid, $g] = only();
$ai = $g['members'][group_key(['name' => 'Awokado dojrzałe'])] ?? [];
ok(($ai['method'] ?? '') === 'ai' && ($ai['checked'] ?? true) === false && $ai['model'] === 'a/b:free', 'oznaczenie AI');
ok(isset($g['pending'][group_key(['name' => 'Awokado mini'])]) && !isset($g['members'][group_key(['name' => 'Guacamole z awokado'])]), 'niepewne czeka, inne odrzucone');
ok(group_run()['left'] === 0, 'te same pozycje nie są oceniane drugi raz');
$s = group_status();
$p = $s['progress'] ?? [];
ok($s['running'] === false && ($p['ended'] ?? null) !== null && $p['done'] === $p['total'] && $p['added'] === 1 && $p['pending'] === 1 && $p['model'] === 'a/b:free', 'postęp po przebiegu: ' . json_encode($s));
$h = fopen(data_dir() . '/groups-run.lock', 'c'); flock($h, LOCK_EX);
ok(group_status()['running'] === true, 'trwający przebieg widoczny w stanie');
flock($h, LOCK_UN); fclose($h);
$rep = groups_report();
ok(count($rep['groups'][0]['members']) === 3 && count($rep['groups'][0]['pending']) === 1 && $rep['log'] !== [], 'raport');

$dk = group_key(['name' => 'Awokado dojrzałe']);
ok(group_member_action($gid, $dk, 'remove'), 'usunięcie dopisku AI');
group_update($gid, ['auto' => true]);
$db = groups_db(); $db['groups'][$gid]['seen'] = []; jwrite('groups', $db);
ok(group_run()['added'] === 0 && !isset(groups_db()['groups'][$gid]['members'][$dk]), 'odrzucone nie wraca');
$mk = group_key(['name' => 'Awokado mini']);
ok(group_member_action($gid, $mk, 'approve'), 'zatwierdzenie propozycji');
$m = groups_db()['groups'][$gid]['members'][$mk];
ok($m['method'] === 'ai' && $m['checked'] === true && groups_db()['groups'][$gid]['pending'] === [], 'po zatwierdzeniu nadal AI');

// scalenie dwóch grup
group_merge(['name' => 'Warzywa', 'rows' => [row($b, 'Brokuł 500 g'), row($b, 'Mleko 2% 1 l')]]);
ok(count(groups_db()['groups']) === 2, 'druga grupa');
$ids = array_map('strval', array_keys(groups_db()['groups']));
group_merge(['name' => 'Wszystko', 'rows' => [], 'groups' => $ids]);
[$gid, $g] = only();
ok(count(groups_db()['groups']) === 1 && $g['name'] === 'Wszystko' && count($g['members']) === 5, 'scalone: ' . count($g['members']));
ok(group_delete($gid) && groups_db()['groups'] === [] && promo('Awokado')['group'] === null, 'rozłączenie');
file_put_contents("$data/groups.json", '{uszkodzony');
try { group_merge(['name' => 'X', 'rows' => [row($b, 'Awokado Hass'), row($l, 'Awokado')]]); ok(false, 'uszkodzony plik'); }
catch (RuntimeException $e) { ok(file_get_contents("$data/groups.json") === '{uszkodzony', 'uszkodzonego pliku nie nadpisujemy'); }
echo "group_test: OK ($n sprawdzeń)\n";
