<?php
// php name_test.php <katalog_site> <katalog_danych> : czytelne nazwy pozycji „notatki iPhone”.
declare(strict_types=1);
[, $site, $data] = $argv;
$port = 8796;
$cfg = require "$site/config.php";
file_put_contents("$site/config.php", "<?php\nreturn " . var_export(['openrouter_base' => "http://127.0.0.1:$port"] + $cfg, true) . ";\n");
copy(__DIR__ . '/name_mock.php', "$site/name_mock.php");
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$site/name_mock.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $p);
usleep(500000);
define('OKZ', 1);
require "$site/lib.php";
require_once "$site/lib3.php";
require_once "$site/lib13.php";

$n = 0; $fail = 0;
$ok = function (bool $c, string $m) use (&$n, &$fail) { $n++; if (!$c) { $fail++; echo "BŁĄD: $m\n"; } };
$by = function (string $part) { foreach (notes_all() as $x) if (str_contains($x['url'], $part)) return $x; return null; };

jwrite('openrouter', ['key' => 'sk-or-' . str_repeat('a', 30)]);
$old = '2573 dnp wcm plus bezprzewodowy print server';
$text = "$old | 500 zł | Sklep | https://sklep.invalid/a-dnp\nrzecz niepewna | https://sklep.invalid/b\ncos zmyslonego zmysl | https://sklep.invalid/c";
notes_add($text, false);
$ok(name_settings_save("zle\r\nBcc: x@y.pl", true) !== null, 'zły adres odrzucony');
name_settings_save('test@example.com', true);
$mails = [];
$send = function (string $to, string $s, string $b) use (&$mails) { $mails[] = [$to, $s, $b]; return true; };
$r = name_run(30, false, $send);
$ok($r['applied'] === 1 && $r['review'] === 2 && $r['error'] === '', 'wynik przebiegu ' . json_encode($r));
$a = $by('a-dnp');
$ok($a['title'] === 'DNP WCM Plus - bezprzewodowy Print Server', 'nazwa poprawiona');
$ok($a['title_old'] === [$old] && $a['title_src'] === $old, 'stara nazwa zapamiętana');
$ok($a['nm']['writer'] !== $a['nm']['judge'], 'dwa różne modele');
$ok($by('/b')['title'] === 'rzecz niepewna' && $by('/b')['nm']['st'] === 'review', 'ocena 90 to za mało');
$ok($by('/c')['nm']['st'] === 'review' && str_contains($by('/c')['nm']['reason'], '9000'), 'zmyślona liczba mimo wysokiej oceny');
$ok(count($mails) === 1 && str_contains($mails[0][1], '(2)') && str_contains($mails[0][2], 'RZECZ NIEPEWNA'), 'jeden mail z dwiema pozycjami');
name_run(30, false, $send);
$ok(count($mails) === 1, 'bez powtórnego maila');
$r = notes_add($text, false);
$ok($r['updated'] === 0 && $by('a-dnp')['title'] === 'DNP WCM Plus - bezprzewodowy Print Server', 'ponowna notatka nie cofa nazwy');
notes_add("Zupełnie nowa nazwa | https://sklep.invalid/a-dnp", false);
$ok($by('a-dnp')['title'] === 'Zupełnie nowa nazwa' && name_waiting($by('a-dnp')) && in_array($old, $by('a-dnp')['title_old'], true), 'zmiana w notatce wraca do kolejki');
$ok(name_manual($by('/b')['id'], '  Moja   nazwa ') && $by('/b')['title'] === 'Moja nazwa' && $by('/b')['nm']['st'] === 'manual', 'ręczna poprawka');
$ok(!name_manual($by('/b')['id'], '   '), 'pusta nazwa odrzucona');
$ok(name_status()['review'] === 1, 'licznik do sprawdzenia');

proc_terminate($srv);
unlink("$site/name_mock.php");
echo $fail ? "name_test: $fail błędów\n" : "name_test: OK ($n sprawdzeń)\n";
exit($fail ? 1 : 0);
