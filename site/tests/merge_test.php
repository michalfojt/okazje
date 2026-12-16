<?php
// php merge_test.php <katalog_site> <katalog_danych> : łączenie duplikatów w „notatki iPhone”.
declare(strict_types=1);
[, $site, $data] = $argv;
$port = 8797;
$cfg = require "$site/config.php";
file_put_contents("$site/config.php", "<?php\nreturn " . var_export(['openrouter_base' => "http://127.0.0.1:$port"] + $cfg, true) . ";\n");
copy(__DIR__ . '/merge_mock.php', "$site/merge_mock.php");
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$site/merge_mock.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $p);
usleep(500000);
define('OKZ', 1);
require "$site/lib.php";
require_once "$site/lib3.php";
require_once "$site/lib16.php";

$n = 0; $fail = 0;
$ok = function (bool $c, string $m) use (&$n, &$fail) { $n++; if (!$c) { $fail++; echo "BŁĄD: $m\n"; } };
$by = function (string $part) { foreach (notes_all() as $x) if (str_contains($x['url'], $part)) return $x; return null; };
$active = fn() => count(notes_list());

jwrite('openrouter', ['key' => 'sk-or-' . str_repeat('a', 30)]);
notes_add(implode("\n", [
    'Ricoh GR IV aparat cyfrowy | 5499 zł | Foto | https://foto.invalid/ricoh-gr-iv',
    'aparat cyfrowy ricoh gr iv | https://oleole.invalid/p/ricoh-gr-iv-2573',
    'Apple HomePod mini | 449 zł | Sklep | https://a.invalid/homepod-mini',
    'Samsung T7 SSD 500 GB | 300 zł | A | https://a.invalid/t7-500',
    'Samsung T7 SSD 1000 GB | 500 zł | B | https://b.invalid/t7-1000',
    'Wuben G5 latarka | 98 zł | A | https://a.invalid/wuben-g5',
    'Latarka Wuben G5 biała | https://b.invalid/wuben-g5-biala',
    'Niepewny Kabel USB-C 2 m | 20 zł | A | https://a.invalid/kabel',
    'Kabel USB-C 2 m Niepewny | https://b.invalid/kabel2',
    'Osobny Lampa Biurkowa LED | 50 zł | A | https://a.invalid/lampa',
    'Lampa Biurkowa LED Osobny | https://b.invalid/lampa2',
]), false);
$ok($active() === 11, 'jedenaście pozycji');

// kandydaci: podobne nazwy, ale nie Samsung 500 i 1000 razem z czymś obcym
$cl = merge_clusters();
$names = array_map(fn($c) => implode('+', array_map(fn($i) => notes_all()[array_search($i, array_column(notes_all(), 'id'))]['title'], $c)), $cl);
$ok(count(array_filter($cl, fn($c) => count($c) === 2)) >= 4, 'klastry par ' . json_encode($names, JSON_UNESCAPED_UNICODE));
$ok(merge_conflict($by('t7-500'), $by('t7-1000')) !== null, 'różna pojemność to sprzeczność');
$ok(merge_conflict($by('ricoh-gr-iv'), $by('2573')) === null, 'ten sam aparat bez sprzeczności');
$ok(merge_conflict(['title' => 'X 5', 'price' => '10 zł'], ['title' => 'X 5', 'price' => '100 zł']) !== null, 'ceny różne ponad 2x');

$r = merge_run(30, true);
$ok($r['error'] === '', 'bez błędu ' . json_encode($r));
$ok($by('ricoh-gr-iv')['removed'] === false && !empty($by('2573')['removed']) && $by('2573')['merged_into'] === $by('ricoh-gr-iv')['id'], 'aparat połączony, główna z ceną');
$main = $by('ricoh-gr-iv');
$ok(count($main['aliases']) === 1 && $main['aliases'][0]['url'] === 'https://oleole.invalid/p/ricoh-gr-iv-2573', 'link w aliasach');
$ok(empty($by('wuben-g5')['removed']) !== empty($by('wuben-g5-biala')['removed']), 'wuben połączony');
$ok(empty($by('t7-500')['removed']) && empty($by('t7-1000')['removed']), 'różne pojemności zostają osobno');
$ok(empty($by('kabel')['removed']) && empty($by('kabel2')['removed']), 'ocena 70% nie łączy');
$st = merge_status();
$sc = array_column($st['proposals'], 'score');
$ok(count($st['proposals']) === 2 && in_array(70, $sc, true), 'ocena 70% i sprzeczność liczb trafiają do sprawdzenia');
$ok(!array_filter($st['proposals'], fn($p) => $p['score'] === 95 && !str_contains($p['reason'], 'liczby')), 'wysoka ocena ze sprzecznością nie łączy sama');
$ok(empty($by('lampa')['removed']) && empty($by('lampa2')['removed']), 'model rozdzielił pozycje');
$ok(merge_run(30, false)['skipped'] === true, 'raz na dobę');

// ponowne wysłanie notatki ani samego linku nie przywraca połączonej pozycji
$r = notes_add("aparat cyfrowy ricoh gr iv | https://oleole.invalid/p/ricoh-gr-iv-2573", false);
$ok($r['known'] === 1 && !empty($by('2573')['removed']), 'pojedynczy link połączonej pozycji nie wraca');
notes_add("Ricoh GR IV aparat cyfrowy | https://foto.invalid/ricoh-gr-iv\nInna rzecz | https://x.invalid/inna", false);
$ok(!empty($by('2573')['removed']) && $active() === 10, 'cała notatka nie przywraca');

// cena z wyniku wyszukiwania dla aliasu trafia do głównej pozycji
$ok(in_array('https://oleole.invalid/p/ricoh-gr-iv-2573', array_column($by('ricoh-gr-iv')['aliases'], 'url'), true), 'alias zachowany po ponownej notatce');

// decyzje właściciela
$pid = array_values(array_filter($st['proposals'], fn($p) => $p['score'] === 70))[0]['id'];
$ok(merge_decide($pid, 'accept') && count(array_filter(notes_all(), fn($x) => !empty($x['merged_into'])) ) === 3, 'ręczne przyjęcie');
$ok(!array_filter(merge_status()['proposals'], fn($p) => $p['score'] === 70), 'propozycja znika');

// rozdzielenie i brak ponownego łączenia
$ok(merge_unmerge($main['id']) === 1 && empty($by('2573')['removed']) && !isset($by('ricoh-gr-iv')['aliases']), 'rozdzielenie');
merge_run(30, true);
$ok(empty($by('2573')['removed']), 'rozdzielone nie łączy się z powrotem');

// łączenie ręczne zaznaczonych
$ids = [$by('t7-500')['id'], $by('t7-1000')['id']];
$m = merge_manual($ids);
$ok($m !== null && $m['merged'] === 1, 'ręczne połączenie wskazanych');
$ok(merge_manual([$ids[0]]) === null, 'jedna pozycja to za mało');

// odrzucenie propozycji zapamiętuje podział
notes_add("Zestaw Alfa Beta 7 | https://a.invalid/ab\nAlfa Beta 7 zestaw Niepewny | https://b.invalid/ab2", false);
merge_run(30, true);
$pr = merge_status()['proposals'];
$ok(count($pr) >= 1, 'nowa propozycja');
if ($pr) { $last = end($pr); merge_decide($last['id'], 'reject'); }
$ok(!array_filter(merge_clusters(), fn($c) => in_array($by('/ab')['id'], $c, true) && in_array($by('ab2')['id'], $c, true)), 'odrzucona para nie wraca do kandydatów');

// zapasowe darmowe modele: odmówiony model wypada, w jego miejsce wchodzą inne z listy API
jwrite('or_text_models', ['at' => time(), 'list' => ['x/a:free', 'meta/muse-ember-1.1:free', 'x/b:free', 'x/c:free', 'x/d:free', 'x/e:free']]);
$plan = array_column(or_plan(NAME_WRITERS), 0);
$ok($plan === ['meta/muse-ember-1.1:free', 'nvidia/nemotron-3.5-super-vl:free', 'x/a:free', 'x/b:free', 'x/c:free'], 'plan: wybrane, potem 3 zapasowe ' . json_encode($plan));
or_mark_dead('meta/muse-ember-1.1:free', 404, 'This model is unavailable for free');
$plan = array_column(or_plan(NAME_WRITERS), 0);
$ok(!in_array('meta/muse-ember-1.1:free', array_slice($plan, 0, 4), true) && $plan[0] === 'nvidia/nemotron-3.5-super-vl:free' && end($plan) === 'meta/muse-ember-1.1:free', 'odmówiony model na końcu');
or_mark_dead('x/z:free', 500, 'boom');
$ok(!isset(or_dead()['x/z:free']), 'błąd 500 nie wyklucza modelu');

proc_terminate($srv);
unlink("$site/merge_mock.php");
echo $fail ? "merge_test: $fail błędów\n" : "merge_test: OK ($n sprawdzeń)\n";
exit($fail ? 1 : 0);
