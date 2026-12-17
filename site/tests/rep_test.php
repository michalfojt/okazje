<?php
// php rep_test.php <katalog_site> <katalog_danych> : raporty e-mail.
declare(strict_types=1);
[, $site, $data] = $argv;
$port = 8798;
$cfg = require "$site/config.php";
file_put_contents("$site/config.php", "<?php\nreturn " . var_export(['openrouter_base' => "http://127.0.0.1:$port", 'ingest_log' => "$data/ingest-test.log"] + $cfg, true) . ";\n");
file_put_contents("$site/rep_mock.php", <<<'PHP'
<?php
$p = json_decode((string)file_get_contents('php://input'), true)['messages'][0]['content'] ?? '';
header('Content-Type: application/json');
$a = ['summary' => 'Podsumowanie <b>z atrapy</b>', 'worked' => ['nazwy'], 'failed' => ['zdjęcia'],
    'proposals' => [['problem' => 'P1', 'change' => 'C1', 'effect' => 'E1']], 'thoughts' => str_contains($p, 'ostatni raport dnia') ? ['MYSL'] : []];
echo json_encode(['choices' => [['message' => ['content' => json_encode($a, JSON_UNESCAPED_UNICODE)]]]], JSON_UNESCAPED_UNICODE);
PHP);
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$site/rep_mock.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $p);
usleep(500000);
define('OKZ', 1);
require "$site/lib.php";
require_once "$site/lib15.php";

$n = 0; $fail = 0;
$ok = function (bool $c, string $m) use (&$n, &$fail) { $n++; if (!$c) { $fail++; echo "BŁĄD: $m\n"; } };
$mails = [];
foreach (glob("$data/events-*.log") ?: [] as $f) unlink($f);
$send = function (string $to, string $s, string $h) use (&$mails) { $mails[] = [$to, $s, $h]; return true; };
jwrite('openrouter', ['key' => 'sk-or-' . str_repeat('a', 30)]);
jwrite('notes', [['id' => 'a', 'url' => 'https://x.invalid/a', 'title' => 'Nowa nazwa', 'title_old' => ['stara nazwa'],
    'nm' => ['st' => 'applied', 'score' => 91, 'at' => '2026-12-14T11:00:00+01:00', 'writer' => 'w']]]);
jwrite('imgai', ['on' => true, 'at' => 0, 'last' => null, 'items' => ['no:a' => ['n' => 1, 't' => strtotime('2026-12-14 14:00'), 'title' => 'Rzecz', 'last' => 'żaden obraz nie pasuje', 'model' => 'm1']],
    'stats' => ['2026-12-14' => ['m1' => ['calls' => 6, 'ok' => 5, 'found' => 2, 'bad' => 0, 'rate' => 1, 'json' => 0, 'http' => 0]]]]);
file_put_contents("$data/ingest-test.log", "2026-12-14 07:00:00 zdjęcia AI: HTTP 429\n2026-12-14 07:15:00 ok\n");

$at = fn(string $t) => (int)strtotime($t);
// pierwsze uruchomienie o 15:00: odtworzone 08:30 i 12:30
$ok(rep_run($at('2026-12-14 15:00'), $send) === 2, 'dwa odtworzone: ' . count($mails));
$ok($mails[0][0] === 'michal@fojt.pl' && str_contains($mails[0][1], '(odtworzony)'), 'adres i temat');
$ok(str_contains($mails[0][2], 'zdjęcia AI: HTTP 429') && !str_contains($mails[0][2], 'stara nazwa'), 'okno 00:00-08:30');
$ok(str_contains($mails[1][2], 'stara nazwa') && str_contains($mails[1][2], 'Nowa nazwa'), 'nazwy w oknie 08:30-12:30');
$ok(str_contains($mails[1][2], '&lt;b&gt;z atrapy') && !str_contains($mails[1][2], 'MYSL'), 'tekst modelu zabezpieczony, bez przemyśleń');
$ok(rep_run($at('2026-12-14 15:15'), $send) === 0, 'bez powtórek');
$ok(rep_run($at('2026-12-14 16:30'), $send) === 1 && str_contains($mails[2][2], 'żaden obraz nie pasował') && !str_contains($mails[2][1], 'odtworzony'), 'raport 16:30');
$ok(str_contains($mails[2][2], 'Test modeli do zdjęć') && str_contains($mails[2][2], '>m1<') && str_contains($mails[2][2], 'Za mało danych'), 'tabela testu modeli w raporcie');
$ok(rep_run($at('2026-12-14 21:20'), $send) === 1 && str_contains($mails[3][1], 'raport dnia') && str_contains($mails[3][2], 'MYSL'), 'raport dnia z przemyśleniami');
$ok(isset(rep_state()['history']['2026-12-14']), 'historia dnia');
$d = rep_due(rep_state(), $at('2026-12-15 08:31'));
$ok(count($d) === 1 && reset($d)[0] === $at('2026-12-14 21:15'), 'poranny obejmuje noc');
$d = rep_due(rep_state(), $at('2026-12-15 21:16'));
$ok(count($d) === 2, 'po przerwie tylko ostatni zwykły i dzienny: ' . count($d));
// nieudana wysyłka: ponawiana, najwyżej 3 razy
$bad = fn() => false;
for ($i = 0; $i < 5; $i++) rep_run($at('2026-12-15 08:31'), $bad);
$ok((rep_state()['tries']['2026-12-15 08:30'] ?? 0) === 3, 'limit ponowień');
ev_log('img', ['key' => 'x', 'title' => 'Z dziennika', 'status' => 'found', 'model' => 'm2', 'err' => '']);
$ok(rep_collect(time() - 60, time())['images']['counts']['found'] === 1, 'dziennik zdarzeń');
jwrite('openrouter', ['key' => '']);
$ok(rep_now($send) && str_contains(end($mails)[2], 'Poniżej same dane'), 'bez modelu idą same dane');
$ok(rep_settings_save("a@b.pl\r\nBcc: c@d.pl", true) !== null, 'zły adres');

proc_terminate($srv);
echo "rep_test: $n sprawdzeń, błędów: $fail\n";
exit($fail ? 1 : 0);
