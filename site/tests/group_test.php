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
$merged = array_values(array_filter($a, fn($x) => $x['merged']));
ok(count($merged) === 1 && count($merged[0]['pts']) >= 4, 'Archiwum: jeden produkt z całą historią');

// kolejna gazetka z tą samą nazwą trafia do grupy sama
$k = leaflet('Kaufland', $d(1), $d(7), [['name' => 'AWOKADO HASS', 'price' => '3 zł']]);
put($k);
$kp = array_values(array_filter(leaflet_promos(), fn($p) => $p['shop'] === 'Kaufland' && $p['name'] === 'Awokado hass')); // nazwa kapitalikami jest czyszczona przy imporcie
ok($kp && $kp[0]['group']['id'] === $gid, 'ta sama nazwa w nowej gazetce');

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
$s = groups_db(); $s['suggest'] = false; jwrite('groups', $s); // tu sprawdzamy samo porównywanie nazw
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

// warianty i gramatury
ok(count(merge_leaflet_items([['name' => 'Jogurt', 'size' => '150 g']], [['name' => 'Jogurt', 'size' => '500 g'], ['name' => 'Jogurt']])) === 2
    && count(merge_leaflet_items([['name' => 'Jogurt']], [['name' => 'Jogurt', 'size' => '150 g']])) === 1, 'dwie gramatury tej samej nazwy zostają');
jwrite('groups', ['v' => 2, 'groups' => [], 'log' => []]);
jwrite('leaflets', ['leaflets' => []]);
foreach (glob(data_dir() . '/arch-*.json') ?: [] as $f) unlink($f);
$sig = fn(array $i) => qty_sig(norm_leaflet_item($i));
ok($sig(['name' => 'Borówki 400 g']) === '400g' && $sig(['name' => 'Jogurt 4x125 g']) === '4x125g' && $sig(['name' => 'Mleko', 'size' => '1,5 l']) === '1500ml', 'ilość: g, wielopak, litry');
ok($sig(['name' => 'Ananas', 'size' => '340/565 g']) === 'zakres' && $sig(['name' => 'Brokuł, szt.']) === '1szt' && $sig(['name' => 'Banany', 'price' => '4,99 zł/kg']) === 'kg' && $sig(['name' => 'Awokado']) === '', 'ilość: zakres, sztuka, na wagę, brak');
ok(qty_same('124.2g', '125g') && !qty_same('250g', '300g') && !qty_same('4x125g', '500g') && qty_same('kg', '1000g'), 'tolerancja 2%');
ok(group_family_name('Borówki amerykańskie (400 g)') === 'Borówki amerykańskie' && group_family_name('Brokuł, szt.') === 'Brokuł' && group_family_name('Mleko 2%') === 'Mleko 2%', 'nazwa rodziny bez gramatury');
$c = fn(array $i) => qty_check(norm_leaflet_item($i), qty_sig(norm_leaflet_item($i)));
ok($c(['name' => 'Borówki', 'size' => '300 g', 'price' => '14,99 zł', 'unit_price' => '49,97 zł/kg']) === null, 'cena zgodna z jednostkową');
ok(($c(['name' => 'Borówki', 'size' => '400 g', 'price' => '14,99 zł', 'unit_price' => '49,97 zł/kg'])['var'] ?? '') === '300g', 'cena jednostkowa wskazuje 300 g');
ok(($c(['name' => 'Borówki 400 g', 'size' => '300 g'])['var'] ?? '') === '300g', 'nazwa i pole gramatury różne');

arch_put([leaflet('Lidl', $d(-20), $d(-14), [['name' => 'Borówki', 'size' => '400 g', 'price' => '24 zł'], ['name' => 'Borówki', 'size' => '250 g', 'price' => '10 zł']])]);
$v = leaflet('Lidl', $d(0), $d(6), [['name' => 'Borówki', 'size' => '400 g', 'price' => '20 zł'], ['name' => 'Borówki', 'size' => '250 g', 'price' => '8 zł']]);
$w = leaflet('Netto', $d(0), $d(6), [['name' => 'Borówka', 'size' => '300 g', 'price' => '18 zł'], ['name' => 'Borówka extra', 'size' => '400 g', 'price' => '14,99 zł', 'unit_price' => '49,97 zł/kg']]);
put($v, $w);
$r = group_merge(['name' => 'Borówki (400 g)', 'rows' => [row($v, 'Borówki'), row($w, 'Borówka'), row($w, 'Borówka extra')]]);
ok(!empty($r['ok']), 'rodzina z trzech nazw');
[$gid, $g] = only();
ok($g['name'] === 'Borówki' && count($g['members']) === 3, 'nazwa bez wagi');
$rows = array_values(array_filter(leaflet_promos(), fn($p) => $p['group'] !== null));
$by = [];
foreach ($rows as $p) $by[$p['name'] . ' ' . $p['variant']['label']] = $p;
ok(count($rows) === 4 || count($rows) === 5, 'pozycje w rodzinie: ' . count($rows));
ok($by['Borówki 400 g']['score']['n'] === 1 && $by['Borówki 250 g']['score']['n'] === 1, 'historia osobno dla wariantu');
ok($by['Borówka 300 g']['score']['n'] === 0 && $by['Borówka 300 g']['variant']['value'] === 60.0, 'nowy wariant bez historii, cena za kg');
ok($by['Borówka extra 400 g']['variant']['warn'] === true, 'podejrzana gramatura oznaczona');
$of = groups_report()['groups'][0]['offers'];
$bad = array_values(array_filter($of, fn($o) => $o['warn']))[0];
ok($bad['warn']['var'] === '300g' && $bad['warn']['label'] === '300 g', 'propozycja przeniesienia');
ok(group_item_action($gid, $bad['key'], 'move', '300 g'), 'przeniesienie');
$of = array_column(groups_report()['groups'][0]['offers'], null, 'name');
ok($of['Borówka extra']['var'] === '300g' && $of['Borówka extra']['warn'] === null && $of['Borówka extra']['fixed'], 'po przeniesieniu');
ok(!group_item_action($gid, $bad['key'], 'move', 'dużo'), 'zła gramatura odrzucona');
ok(group_item_action($gid, $of['Borówka']['key'], 'out'), 'wypięcie wariantu');
ok(array_values(array_filter(leaflet_promos(), fn($p) => $p['name'] === 'Borówka'))[0]['group'] === null, 'wypięta pozycja poza rodziną');
ok(group_item_action($gid, $of['Borówka']['key'], 'reset'), 'przywrócenie');
arch_sync();
$names = array_map(fn($x) => $x['name'] . ' · ' . $x['pack'], array_filter(archive_view('leaflets')['items'], fn($x) => $x['merged']));
ok(count(preg_grep('/^Borówki · 400 g$/u', $names)) === 1 && count(preg_grep('/^Borówki · 250 g$/u', $names)) === 1, 'Archiwum: szereg na wariant: ' . implode('; ', $names));
jwrite('groups', ['groups' => ['gold' => ['name' => 'Borówki amerykańskie (400 g)', 'auto' => true, 'members' => []]], 'log' => []]);
ok(groups_db()['groups']['gold']['name'] === 'Borówki amerykańskie', 'migracja nazwy');

require_once "$site/lib11.php";
$a = ['typ' => 'brokuł', 'postac' => 'swiezy', 'marka_istotna' => false, 'pewnosc' => 'wysoka'];
$b = ['typ' => 'Brokuł', 'postac' => '', 'marka' => 'X', 'marka_istotna' => false];
ok(classify_key($a) === classify_key($b), 'klucz: świeży = brak postaci, marka pomijana');
ok(classify_key(['zestaw' => true] + $a) === null && classify_key(['pewnosc' => 'niska'] + $a) === null, 'klucz: zestaw i niska pewność zostają same');
ok(classify_key(['cechy' => ['bio']] + $a) !== classify_key($a), 'klucz: cechy rozróżniają');
$s = geval_score(['br', 'br', '', '?br', '*', '!'], [0 => $a, 1 => ['typ' => 'kalafior'], 2 => $a, 3 => $a, 4 => $a, 5 => ['typ' => 'x', 'zestaw' => true]]);
ok($s['ok'] === 0 && $s['missed'] === [[0, 1]] && $s['false'] === [[0, 2], [2, 3]] && $s['sets_ok'] === 1, 'ocena par: ' . json_encode($s));
$s = geval_score(['p', 'q'], [0 => $a, 1 => $a], [['p', 'q']]);
ok($s['false'] === [], 'para rodzin, które można połączyć');
ok(count(classify_parse('```json {"results":[{"i":1,"typ":"a"},{"i":9,"typ":"b"},{"i":2}]} ```', 2)) === 1, 'odpowiedź modelu: tylko poprawne pozycje');

require_once "$site/lib12.php";
$fk = fn(string $name, array $r = []) => family_key(['name' => $name], $r + ['typ' => explode(' ', mb_strtolower($name))[0], 'pewnosc' => 'wysoka'])['key'] ?? null;
ok($fk('Mleko UHT 3,2% Łaciate') === $fk('MLEKOVITA Mleko 3.2% UHT 1 l', ['typ' => 'mleko']), 'mleko: procent i UHT, marka bez znaczenia');
ok($fk('Mleko świeże 3,2% Piątnica') !== $fk('Mleko UHT 3,2%') && $fk('Mleko UHT 2%') !== $fk('Mleko UHT 3,2%'), 'mleko: świeże i inny procent osobno');
ok($fk('Mleko 3,2% Wypasione') === null, 'mleko bez informacji UHT/świeże zostaje samo');
ok($fk('Masło Ekstra 200 g') === 'maslo|82' && $fk('PILOS Masło 82% Mleczna Krowa') === 'maslo|82', 'masło 82% i ekstra razem');
ok($fk('MLEKOVITA Masło klarowane 82%') !== 'maslo|82' && $fk('Masło orzechowe') !== 'maslo|82', 'klarowane i orzechowe osobno');
ok($fk('Mięso mielone wieprzowe z szynki') === $fk('RZEŹNIK Mięso mielone z łopatki wieprzowej, XXL'), 'mielone: tylko pochodzenie');
ok($fk('Mięso mielone drobiowe z indyka') === 'mielone|drobiowe' && $fk('Mięso mielone wołowe') === 'mielone|wolowe' && $fk('Mięso mielone wieprzowo-wołowe') === 'mielone|wieprzowo-wolowe', 'mielone: rodzaje');
ok($fk('Kawa mielona') === null || !str_starts_with((string)$fk('Kawa mielona'), 'mielone'), 'kawa mielona to nie mięso');
ok($fk('Cebula luz', ['typ' => 'cebula']) === 'cebula|zolta' && $fk('K-STĄD Polska cebula żółta', ['typ' => 'cebula']) === 'cebula|zolta' && $fk('Cebula czerwona', ['typ' => 'cebula']) !== 'cebula|zolta', 'cebula luz = żółta');
ok($fk('Pomarańcze deserowe, luzem', ['typ' => 'pomarańcza', 'odmiana' => 'deserowa']) === $fk('Pomarańcze 2 kg', ['typ' => 'pomarańcza']), 'pomarańcze razem');
ok(family_key(['name' => 'Pomarańcze 2 kg'], ['typ' => 'pomarańcza'])['per'], 'pomarańcze za kg');
ok($fk('K-BIO Pomarańcze', ['typ' => 'pomarańcza']) === 'pomarancza|bio' && $fk('BIO Pomarańcze', ['typ' => 'pomarańcza', 'cechy' => ['bio']]) === 'pomarancza|bio', 'pomarańcze bio osobno');
ok($fk('Dywan 140 x 80 cm', ['kategoria' => 'przemyslowe']) === null, 'rzeczy przemysłowe bez rodzin');
ok(pack_label('Pomarańcze siatka 2 kg', '2000g') === 'siatka 2 kg' && pack_label('Pomarańcze luzem', 'kg') === 'na wagę', 'opis opakowania');

// propozycje od opisów do rodziny i porównanie za kg
$item = fn(string $n, string $price, array $x = []) => ['name' => $n, 'price' => $price, 'scope' => 'item'] + $x;
jwrite('groups', ['v' => 2, 'groups' => [], 'log' => []]);
jwrite('groups-class', []);
jwrite('leaflets', ['leaflets' => ['aaaaaaaaaaaa' => ['id' => 'aaaaaaaaaaaa', 'shop' => 'Lidl', 'url' => 'https://x.test/a', 'valid_to' => date('Y-m-d', time() + 5 * 86400),
    'items' => [$item('Pomarańcze 2 kg', '9,98 zł'), $item('Pomarańcze deserowe, luzem', '6,99 zł/kg'), $item('Kapusta', '3 zł')]]]]);
$run = group_run(120, 'button');
ok($run['error'] === null && $run['checked'] === 3, 'opisy z atrapy: ' . json_encode($run));
$pr = groups_report();
ok(count($pr['proposals']) === 1 && $pr['proposals'][0]['name'] === 'Pomarańcze' && count($pr['proposals'][0]['items']) === 2 && $pr['unread'] === 0, 'propozycja: ' . json_encode($pr['proposals'], JSON_UNESCAPED_UNICODE));
ok($pr['groups'] === [], 'bez zatwierdzenia nic się nie łączy');
$p0 = $pr['proposals'][0];
ok(isset(proposal_action($p0['id'], 'accept', array_column($p0['items'], 'key'))['ok']), 'zatwierdzenie propozycji');
$g = groups_report()['groups'][0];
ok($g['per'] && count($g['members']) === 2 && $g['members'][0]['method'] === 'ai', 'rodzina za kg');
$vals = array_column($g['offers'], 'value', 'name');
ok($vals['Pomarańcze 2 kg'] == 4.99 && $vals['Pomarańcze deserowe, luzem'] == 6.99, 'ceny za kg: ' . json_encode($vals));
$db = jread('leaflets', []); $db['leaflets']['aaaaaaaaaaaa']['items'][] = $item('Pomarańcze siatka 1 kg', '5,99 zł'); jwrite('leaflets', $db);
$run = group_run(120, 'button');
$g = groups_report()['groups'][0];
ok($run['pending'] === 1 && count($g['pending']) === 1 && count($g['members']) === 2, 'nowa pozycja czeka na zatwierdzenie');
jwrite('groups', ['v' => 2, 'groups' => [], 'log' => []]);
$p0 = groups_report()['proposals'][0];
ok(isset(proposal_action($p0['id'], 'reject')['ok']) && groups_report()['proposals'] === [], 'odrzucona propozycja nie wraca');

echo "group_test: OK ($n sprawdzeń)\n";
