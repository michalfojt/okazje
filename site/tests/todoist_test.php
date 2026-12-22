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

$task = fn(string $id, string $c, string $p = 'p2', ?string $sec = null, string $d = '') => ['id' => $id, 'content' => $c, 'description' => $d, 'project_id' => $p, 'section_id' => $sec, 'checked' => false];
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

list_add('michal', ['name' => 'Masło', 'shop' => 'Lidl', 'price' => '4,99 zł', 'old_price' => '6,99 zł', 'ends' => '2026-12-24']);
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
$log = count(st()['uuids']); sync();
ok(count(st()['uuids']) === $log, 'bez zmian nic nie jest wysyłane');

// dodanie z gazetki i aktualizacja opisu
list_add('michal', ['name' => 'Ser', 'shop' => 'Lidl', 'price' => '9,99', 'old_price' => '14,99', 'note' => '2+1', 'ends' => '2026-12-24']); sync();
$desc = fn($name) => array_column(st()['tasks'], 'description', 'content')[$name] ?? null;
ok($desc('Ser') === 'Lidl, 9,99 zł (zamiast 14,99 zł), 2+1, do 24.12', 'opis zadania');
list_add('michal', ['name' => 'Ser', 'shop' => 'Lidl', 'price' => '7,99']);
ok(isset(item('Ser')['td']), 'ponowne dodanie nie zrywa połączenia');
sync();
ok($desc('Ser') === 'Lidl, 7,99 zł' && count(array_keys(remote(), 'Ser')) === 1, 'nowa cena w opisie, bez dubla');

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
st(function (&$s) { $s['tasks']['x9'] = ['id' => 'x9', 'content' => 'Z telefonu', 'description' => '', 'project_id' => 'p2', 'section_id' => null, 'checked' => false]; }); sync();
ok(item('Z telefonu') !== [], 'zadanie z telefonu');
td_select('michal', 'p3:s1'); sync();
ok(item('Z telefonu') === [] && in_array('Z telefonu', remote(), true), 'nie jest przenoszone na nową listę');
ok(count(array_filter(st()['tasks'], fn($x) => $x['section_id'] === 's1')) === count($before), 'pozycje ze strony w wybranej sekcji');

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
