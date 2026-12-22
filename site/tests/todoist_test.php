<?php
declare(strict_types=1);
// Synchronizacja listy zakupów z Todoist na atrapie API: php todoist_test.php <site> <data>
define('OKZ', 1);
[, $site, $data] = $argv;
$port = 8797;
$state = "$data/td_mock.state";
$cfg = require "$site/config.php";
file_put_contents("$site/config.php", "<?php\nreturn " . var_export(['todoist_base' => "http://127.0.0.1:$port"] + $cfg, true) . ";\n");
require "$site/lib.php";
require "$site/lib20.php";
$n = 0;
function ok(bool $c, string $m): void { global $n; $n++; if (!$c) { echo "BŁĄD: $m\n"; print_r(jread('shoplist', [])); print_r(td_settings('michal')); exit(1); } }
function st(?callable $fn = null): array {
    global $state;
    $s = json_decode((string)file_get_contents($state), true);
    if ($fn) { $fn($s); file_put_contents($state, json_encode($s, JSON_UNESCAPED_UNICODE)); }
    return $s;
}
/** Cofa znaczniki czasu, jakby od ostatniej zmiany minęło kilka minut. */
function later(): void {
    $d = jread('shoplist', []);
    foreach ($d as &$rows) foreach ($rows as &$x) if (isset($x['td'])) $x['td']['at'] = 0;
    unset($rows, $x);
    jwrite('shoplist', $d);
}
function sync(): array { later(); return td_sync('michal'); }
function names(string $u = 'michal'): array { $a = array_column(list_items($u), 'name'); sort($a); return $a; }
function remote(bool $checked = false): array { $a = array_column(array_filter(st()['tasks'], fn($t) => $t['checked'] === $checked && $t['project_id'] === 'p2'), 'content'); sort($a); return $a; }
function item(string $name): array { foreach (list_items('michal') as $x) if ($x['name'] === $name) return $x; return []; }
function mark(string $name, bool $done): void { $id = item($name)['id']; list_change('michal', fn($i) => array_map(fn($x) => $x['id'] === $id ? ['done' => $done] + $x : $x, $i)); }
function drop(string $name): void { $id = item($name)['id']; list_change('michal', fn($i) => array_filter($i, fn($x) => $x['id'] !== $id)); }
function err(callable $fn): string { try { $fn(); } catch (TdError $e) { return $e->getMessage(); } return ''; }

$task = fn(string $id, string $c, string $p = 'p2', ?string $sec = null, string $d = '') => ['id' => $id, 'content' => $c, 'description' => $d, 'project_id' => $p, 'section_id' => $sec, 'checked' => false, 'parent_id' => null, 'order_key' => 'a' . substr($id, 1), 'child_order' => (int)substr($id, 1)];
file_put_contents($state, json_encode(['tasks' => ['x1' => $task('x1', 'Mleko'), 'x2' => $task('x2', '[Chleb](https://x.pl) **żytni**', 'p2', null, 'z ziarnem'), 'x3' => $task('x3', 'Raport', 'p1'), 'x4' => $task('x4', 'masło')],
    'projects' => [['id' => 'p0', 'name' => 'Inbox', 'inbox_project' => true], ['id' => 'p1', 'name' => 'Praca'], ['id' => 'p2', 'name' => 'Zakupy'], ['id' => 'p3', 'name' => 'Dom'], ['id' => 'p4', 'name' => 'Stare', 'is_archived' => true]],
    'sections' => [['id' => 's1', 'project_id' => 'p3', 'name' => 'Do kupienia']]]));
$srv = proc_open(['php', '-S', "127.0.0.1:$port", __DIR__ . '/todoist_mock.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp, null, ['TD_STATE' => $state] + getenv());
register_shutdown_function(function () use ($srv) { proc_terminate($srv); });
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);

// token i wybór listy
ok(str_contains(err(fn() => td_save_token('michal', 'krótki')), 'nie wygląda'), 'zły format tokenu');
ok(str_contains(err(fn() => td_save_token('michal', str_repeat('b', 40))), 'nie przyjął') && !td_status('michal')['has_token'], 'odrzucony token nie jest zapisywany');
$l = td_save_token('michal', str_repeat('a', 40))['lists'];
ok(array_column($l, 'id') === ['p0', 'p1', 'p2', 'p3', 'p3:s1'], 'listy ze wszystkich stron, z sekcjami, bez archiwalnych');
ok(end($l)['name'] === 'Dom / Do kupienia', 'nazwa sekcji');
ok(!str_contains(json_encode(td_status('michal')), 'aaaa'), 'status nie zawiera tokenu');
ok((fileperms("$data/todoist.json") & 0777) === 0600, 'prawa pliku z tokenem');
ok(!td_on('michal') && !td_on('klaudia'), 'bez listy integracja nie działa');

list_add('michal', ['name' => 'Masło', 'shop' => 'Lidl', 'price' => '4,99 zł', 'old_price' => '6,99 zł', 'ends' => '2099-12-24']);
list_add('michal', ['name' => 'Jabłka']);
list_add('klaudia', ['name' => 'Kawa']);
ok(td_preview('michal', 'p2') === ['in' => 2, 'out' => 1, 'same' => 1], 'podgląd przed połączeniem');
ok(err(fn() => td_select('michal', 'p9')) !== '', 'nieznana lista');
td_select('michal', 'p2');
$r = sync();
ok($r['msg'] === null && $r['last'] !== null, 'pierwsza synchronizacja');
ok(names() === ['Chleb żytni', 'Jabłka', 'Masło', 'Mleko'], 'zadania z Todoist na stronie, bez dubla masła');
ok(count(remote()) === 4 && in_array('Jabłka', remote(), true), 'pozycje ze strony w Todoist, bez dubla');
ok(item('Chleb żytni')['note'] === 'z ziarnem', 'opis zadania jako notatka');
ok(names('klaudia') === ['Kawa'], 'inne konto bez zmian');
sync(); // opis przy zadaniu połączonym po nazwie
ok(st()['tasks']['x4']['description'] === 'Lidl, 4,99 zł (zamiast 6,99 zł), do 24.12', 'pusty opis połączonego zadania uzupełniony');
$log = count(st()['uuids']); sync();
ok(count(st()['uuids']) === $log, 'bez zmian nic nie jest wysyłane');

// dodanie z gazetki i aktualizacja opisu
list_add('michal', ['name' => 'Ser', 'shop' => 'Lidl', 'price' => '9,99', 'old_price' => '14,99', 'note' => '2+1', 'ends' => '2099-12-24']); sync();
$desc = fn($name) => array_column(st()['tasks'], 'description', 'content')[$name] ?? null;
ok($desc('Ser') === 'Lidl, 9,99 zł (zamiast 14,99 zł), 2+1, do 24.12', 'opis zadania');
list_add('michal', ['name' => 'Ser', 'shop' => 'Lidl', 'price' => '7,99']);
ok(isset(item('Ser')['td']), 'ponowne dodanie nie zrywa połączenia');
sync();
ok($desc('Ser') === 'Lidl, 7,99 zł' && count(array_keys(remote(), 'Ser')) === 1, 'nowa cena w opisie, bez dubla');

// opis zmieniony ręcznie w Todoist zostaje
$sid = item('Ser')['td']['id'];
st(function (&$s) use ($sid) { $s['tasks'][$sid]['description'] = 'dla babci'; });
list_add('michal', ['name' => 'Ser', 'shop' => 'Lidl', 'price' => '6,99']); sync();
ok($desc('Ser') === 'dla babci', 'opis użytkownika nie jest nadpisywany');
// koniec promocji: w opisie zostaje sklep
st(function (&$s) use ($sid) { $s['tasks'][$sid]['description'] = 'Lidl, 7,99 zł'; });
sync();
ok($desc('Ser') === 'Lidl, 6,99 zł', 'po przywróceniu opisu znów aktualizowany');
$db = jread('shoplist', []);
foreach ($db['michal'] as &$q) if ($q['name'] === 'Ser') { $q['own'][0]['ends'] = '2020-01-01'; $q['chk'] = ''; }
unset($q); jwrite('shoplist', $db); sync();
ok($desc('Ser') === 'Lidl' && in_array('Ser', remote(), true), 'po końcu promocji sama nazwa sklepu');

// kolejność: zadania ze strony obok siebie wg sklepu i grupy, wpisane w Todoist na swoich miejscach
$order = function (string $by = 'order_key', ?string $sec = null): array {
    $t = array_filter(st()['tasks'], fn($t) => !$t['checked'] && $t['project_id'] === ($sec ? 'p3' : 'p2') && $t['section_id'] === $sec);
    usort($t, fn($a, $b) => is_int($a[$by]) ? $a[$by] <=> $b[$by] : strcmp($a[$by], $b[$by]));
    return array_column($t, 'content');
};
foreach ([['Cukier', 'Lidl'], ['Dove szampon', 'Biedronka'], ['Jogurt naturalny', 'Lidl'], ['Chleb', 'Lidl']] as [$nm, $sh]) list_add('michal', ['name' => $nm, 'shop' => $sh, 'price' => '1,99']);
sync();
$want = ['Mleko', '[Chleb](https://x.pl) **żytni**', 'Dove szampon', 'Chleb', 'Jogurt naturalny', 'masło', 'Ser', 'Cukier', 'Jabłka'];
ok($order() === $want, 'kolejność: ' . implode(' | ', $order()));
$c = count(st()['uuids']); sync();
ok(count(st()['uuids']) === $c, 'ułożona lista nie jest wysyłana ponownie');
$jog = item('Jogurt naturalny')['td']['id'];
st(function (&$s) use ($jog) { $s['tasks'][$jog]['order_key'] = 'a0'; }); sync();
ok($order()[0] === 'Jogurt naturalny', 'ręczne przestawienie zostaje');
list_add('michal', ['name' => 'Kefir', 'shop' => 'Lidl', 'price' => '2,99']); sync();
array_splice($want, 5, 0, ['Kefir']);
ok($order() === $want, 'po dodaniu pozycji znów po kolei: ' . implode(' | ', $order()));
foreach (['Dove szampon', 'Jogurt naturalny', 'Chleb', 'Cukier', 'Kefir'] as $nm) drop($nm);
sync();

// odhaczanie w obie strony
mark('Mleko', true); sync();
ok(in_array('Mleko', remote(true), true), 'kupione na stronie');
mark('Mleko', false); sync();
ok(in_array('Mleko', remote(), true) && !item('Mleko')['done'], 'cofnięte na stronie');
st(function (&$s) { $s['tasks']['x1']['checked'] = true; }); sync();
ok(item('Mleko')['done'] === true, 'kupione w Todoist');
st(function (&$s) { $s['tasks']['x1']['checked'] = false; }); sync();
ok(item('Mleko')['done'] === false, 'przywrócone w Todoist');

// zmiana nazwy i skasowanie w Todoist
st(function (&$s) { $s['tasks']['x1']['content'] = 'Mleko 2%'; }); sync();
ok(item('Mleko 2%') !== [], 'nowa nazwa z Todoist');
st(function (&$s) { unset($s['tasks']['x1']); }); sync();
ok(item('Mleko 2%') === [], 'skasowane w Todoist znika ze strony');

// usuwanie na stronie
drop('Jabłka'); drop('Chleb żytni'); sync();
ok(!in_array('Jabłka', array_column(st()['tasks'], 'content'), true), 'pozycja ze strony skasowana w Todoist');
ok(st()['tasks']['x2']['checked'] === true, 'zadanie wpisane w Todoist jest odhaczone, nie skasowane');
sync();
ok(names() === ['Masło', 'Ser'], 'usunięte nie wracają');
mark('Ser', true); list_change('michal', fn($i) => array_filter($i, fn($x) => empty($x['done']))); sync();
ok(names() === ['Masło'] && in_array('Ser', remote(true), true), '„Usuń kupione” zostawia zadanie w historii');

// nieaktualny odczyt tuż po wysłaniu: zadania jeszcze nie widać
list_add('michal', ['name' => 'Kasza']); td_sync('michal');
$k = item('Kasza')['td']['id'];
$keep = st()['tasks'][$k];
st(function (&$s) use ($k) { unset($s['tasks'][$k]); }); td_sync('michal');
ok(item('Kasza') !== [], 'świeżo dodana pozycja nie znika');
st(function (&$s) use ($k, $keep) { $s['tasks'][$k] = $keep; });
drop('Kasza'); td_sync('michal');
st(function (&$s) use ($k, $keep) { $s['tasks'][$k] = $keep; }); td_sync('michal');
ok(item('Kasza') === [], 'świeżo usunięta pozycja nie wraca');
st(function (&$s) use ($k) { unset($s['tasks'][$k]); });

// zerwana odpowiedź: zadanie powstało, strona o tym nie wie
st(function (&$s) { $s['drop_reply'] = true; });
list_add('michal', ['name' => 'Ryż']); $r = sync();
ok($r['msg'] === 'Todoist odpowiedział błędem 502.' && item('Ryż') !== [], 'błąd widoczny, pozycja zostaje');
$r = sync();
ok($r['msg'] === null && count(array_keys(remote(), 'Ryż')) === 1 && isset(item('Ryż')['td']), 'po błędzie bez dubla');

// zadanie odhaczone, potem skasowane w Todoist, a na stronie cofnięte
mark('Ryż', true); sync(); $t = item('Ryż')['td']['id'];
st(function (&$s) use ($t) { unset($s['tasks'][$t]); });
mark('Ryż', false); sync(); $r = sync();
ok(in_array('Ryż', remote(), true) && $r['msg'] === null && item('Ryż')['td']['id'] !== $t, 'zadanie utworzone od nowa');

// znikająca lista i błędy nie czyszczą strony
$before = names();
foreach ([401, 500, 429] as $code) { st(function (&$s) use ($code) { $s['fail'] = $code; }); $r = sync(); ok($r['msg'] !== null && names() === $before, "błąd $code"); }
st(function (&$s) { $s['fail'] = 0; $s['bak'] = [$s['projects'], $s['tasks']]; $s['projects'] = []; $s['tasks'] = []; }); $r = sync();
ok(str_contains((string)$r['msg'], 'Nie ma już tej listy') && names() === $before, 'skasowana lista nie czyści strony');
st(function (&$s) { [$s['projects'], $s['tasks']] = $s['bak']; }); $r = sync();
ok($r['msg'] === null && names() === $before, 'po przywróceniu działa dalej');

// zmiana listy: cudze zadania zostają w Todoist
st(function (&$s) { $s['tasks']['x9'] = ['id' => 'x9', 'content' => 'Z telefonu', 'description' => '', 'project_id' => 'p2', 'section_id' => null, 'checked' => false, 'parent_id' => null, 'order_key' => 'a9', 'child_order' => 9]; }); sync();
ok(item('Z telefonu') !== [], 'zadanie z telefonu');
td_select('michal', 'p3:s1'); sync();
ok(item('Z telefonu') === [] && in_array('Z telefonu', remote(), true), 'nie jest przenoszone na nową listę');
ok(count(array_filter(st()['tasks'], fn($x) => $x['section_id'] === 's1')) === count($before), 'pozycje ze strony w wybranej sekcji');

// zadania bez order_key: przez item_reorder
st(function (&$s) { $s['nokeys'] = true; foreach ($s['tasks'] as &$t) $t['order_key'] = null; });
list_add('michal', ['name' => 'Żel do prania', 'shop' => 'Aldi', 'price' => '9']); list_add('michal', ['name' => 'Banany', 'shop' => 'Aldi', 'price' => '3']);
sync(); sync();
ok(array_slice($order('child_order', 's1'), 0, 2) === ['Banany', 'Żel do prania'], 'item_reorder: ' . implode(' | ', $order('child_order', 's1')));
drop('Banany'); drop('Żel do prania'); sync();
ok(td_key_next('a0') === 'a1' && td_key_next('az') === 'b00' && td_key_next('a1V') === 'a2' && td_key_next('Zz') === 'a0' && td_key_next('bzz') === 'c000' && td_key_next('Yzz') === 'Z0' && td_key_next('x!') === null, 'klucze kolejności');

// nazwa poprawiona w gazetce: trafia na listę i do zadania w Todoist
require_once "$site/lib17.php";
list_add('michal', ['name' => 'Filet z dorsu', 'shop' => 'Lidl', 'price' => '9']); sync();
list_add('michal', ['name' => 'Chleb z orkami', 'shop' => 'Lidl', 'price' => '5']); sync();
$tid = item('Filet z dorsu')['td']['id'];
$tid2 = item('Chleb z orkami')['td']['id'];
st(function (&$s) use ($tid2) { $s['tasks'][$tid2]['content'] = 'Chleb dla mamy'; }); // zmienione ręcznie w Todoist
ok(locked(fn() => lfn_list_rename(['lidl|' . slug('Filet z dorsu') => 'Filet z dorsza', 'lidl|' . slug('Chleb z orkami') => 'Chleb z orkiszem'])) === 2, 'nowe nazwy na liście');
sync();
ok(st()['tasks'][$tid]['content'] === 'Filet z dorsza' && item('Filet z dorsza')['td']['name'] === 'Filet z dorsza' && empty(item('Filet z dorsza')['ren']), 'nazwa zadania poprawiona w Todoist');
ok(st()['tasks'][$tid2]['content'] === 'Chleb dla mamy' && item('Chleb dla mamy') !== [] && empty(item('Chleb dla mamy')['ren']), 'ręczna nazwa z Todoist wygrywa');
$log = count(st()['uuids']); sync();
ok(count(st()['uuids']) === $log, 'po poprawce nic więcej nie jest wysyłane');
ok(locked(fn() => lfn_list_sync(['leaflets' => ['g' => ['shop' => 'Lidl', 'items' => [['name' => 'Filet z mintaja', 'name_raw' => 'Filet z dorsza']]]]])) === 1 && item('Filet z mintaja') !== [], 'wcześniejsze poprawki z name_raw');
later(); lfn_list_push();
ok(st()['tasks'][$tid]['content'] === 'Filet z mintaja', 'wysłane od razu, bez crona');
drop('Filet z mintaja'); drop('Chleb dla mamy'); sync();

// więcej niż jedna paczka poleceń i limit strony
list_change('michal', fn($i) => array_merge($i, array_map(fn($k) => ['id' => sprintf('%08x', $k), 'name' => "Poz $k", 'done' => false, 'added' => date('c')], range(1, 130))));
$r = td_sync('michal');
ok($r['msg'] === null && count(array_filter(list_items('michal'), fn($x) => isset($x['td']))) === 130 + count($before), 'dwie paczki poleceń');

// rozłączenie
$c = count(st()['tasks']);
td_off('michal');
ok(!td_status('michal')['has_token'] && !isset(list_items('michal')[0]['td']) && count(st()['tasks']) === $c, 'rozłączenie nie rusza zadań');
ok(!str_contains((string)file_get_contents("$data/todoist.json"), 'aaaa'), 'token skasowany');
unlink($state);
echo "todoist_test: OK ($n sprawdzeń)\n";
