<?php
declare(strict_types=1);
// Przepis -> lista zakupów (i Todoist na atrapie): php recipe_test.php <site> <data>
define('OKZ', 1);
[, $site, $data] = $argv;
$port = 8798;
$state = "$data/td_mock.state";
$cfg = require "$site/config.php";
file_put_contents("$site/config.php", "<?php\nreturn " . var_export(['todoist_base' => "http://127.0.0.1:$port"] + $cfg, true) . ";\n");
require "$site/lib.php";
require "$site/lib20.php";
require "$site/lib25.php";
$n = 0;
function ok(bool $c, string $m): void { global $n; $n++; if (!$c) { echo "BŁĄD: $m\n"; print_r(jread('shoplist', [])); global $state; @print(file_get_contents($state)); exit(1); } }

$r = fn(string $l) => array_values(rc_line($l));
ok($r('1 kg twarogu sernikowego') === ['twarogu sernikowego', 1000.0, 'g'], 'kilogramy');
ok($r('1 i 1/2 szklanki cukru') === ['cukru', 1.5, 'szklanka'], 'ułamek');
ok($r('2-3 łyżki mąki') === ['mąki', 3.0, 'łyżka'], 'zakres bierze większą');
ok($r('pół kostki (100 g) masła') === ['masła', 100.0, 'g'], 'gramatura z nawiasu');
ok($r('5 jajek') === ['jajek', 5.0, 'szt'], 'sztuki');
ok($r('masło - 20 dag') === ['masło', 200.0, 'g'], 'ilość po nazwie');
ok($r('szczypta soli') === ['soli', 1.0, 'szczypta'], 'sama jednostka');

$html = '<html><head><meta property="og:title" content="x"><script type="application/ld+json">{"@graph":[{"@type":"WebPage"},{"@type":["Recipe"],"name":"Sernik nowojorski - przepis","recipeIngredient":["1 kg twarogu sernikowego","200 g cukru","50 g cukru","5 jajek"]}]}</script></head></html>';
$p = rc_from_html($html);
ok(count($p['lines']) === 4 && $p['title'] === 'Sernik nowojorski - przepis', 'JSON-LD');
ok(rc_from_html('<ul><li itemprop="recipeIngredient">2 jajka</li></ul><h1>Omlet</h1>')['lines'] === ['2 jajka'], 'mikrodane');

ok(rc_amount(2, 'łyżka') === '2 łyżki' && rc_amount(5, 'łyżka') === '5 łyżek' && rc_amount(0.5, 'szklanka') === '0,5 szklanki' && rc_amount(1500, 'g') === '1,5 kg', 'zapis ilości');

// bez klucza OpenRouter: same reguły; zaznaczony tekst z nazwą w pierwszej linii
$msg = rc_add('michal', "Sernik\n200 g cukru\n50 g cukru\n2 łyżki cukru\n5 jajek\nwoda");
$rows = list_items('michal');
ok(array_column($rows, 'name') === ['Cukru – 280 g', 'Jajek – 5 szt.'], 'suma w jednostkach');
ok($rows[0]['rec']['title'] === 'Sernik' && str_contains($msg, 'Sernik: 2 pozycje') && str_contains($msg, 'Bez modelu AI'), 'komunikat');
rc_add('michal', "Sernik\n300 g cukru\n5 jajek\n1 cytryna");
ok(count(list_items('michal')) === 3, 'ponowne wysłanie zastępuje grupę');
list_add('michal', ['name' => 'Kawa', 'shop' => 'Lidl', 'price' => '10 zł', 'ends' => '2099-01-01']);
$v = list_view(list_items('michal'));
ok(isset($v[0]['rec']) && $v[3]['name'] === 'Kawa' && !isset($v[0]['rcat']), 'przepisy przed resztą');
ok(rc_add('michal', 'http://127.0.0.1/x') !== '' && count(list_items('michal')) === 4, 'adres lokalny niczego nie dodaje');

$told = [];
rc_add('michal', "Owsianka\n100 g płatków owsianych\n200 ml mleka", function (string $m) use (&$told) { $told[] = [$m, count(list_items('michal'))]; });
ok(count($told) === 1 && str_contains($told[0][0], 'Owsianka: odczytane linie składników: 2') && $told[0][1] === 4 && count(list_items('michal')) === 6, 'odpowiedź przed dopisaniem do listy');
list_change('michal', fn($i) => array_filter($i, fn($x) => ($x['rec']['title'] ?? '') !== 'Owsianka'));

ok(rc_meta('<script type="application/ld+json">{"recipeYield":"12 porcji"}</script><p>Tortownica o średnicy 25 cm.</p>') === ['servings' => 12.0, 'pan' => '25'], 'porcje i blacha ze strony');
ok(rc_meta('Forma 24 x 30 cm')['pan'] === '24x30', 'blacha prostokątna');
ok(rc_factor('x|2|', [])[0] === 2.0 && rc_factor('', [])[0] === 1.0, 'mnożnik');
ok(rc_factor('porcje|18|0', ['servings' => 12.0])[0] === 1.5 && rc_factor('porcje|8|', ['servings' => null])[2] !== null, 'porcje');
ok(abs(rc_factor('blacha|20|0', ['pan' => '25'])[0] - 0.64) < 0.001 && rc_factor('blacha|abc|25', [])[2] !== null && rc_factor('x|500|', [])[2] !== null, 'blacha i zakres');
$sc = array_column(rc_scale([['qty' => 1250.0, 'unit' => 'g'], ['qty' => 5.0, 'unit' => 'szt'], ['qty' => 3.0, 'unit' => 'łyżeczka'], ['qty' => null, 'unit' => '']], 0.64), 'qty');
ok($sc === [800.0, 4.0, 2.0, null], 'zaokrąglenia: ' . json_encode($sc));
rc_add('michal', "Babka\n200 g cukru\n3 jajka", null, 'x|2|');
$b = array_values(array_filter(list_items('michal'), fn($x) => isset($x['rec']) && str_starts_with($x['rec']['title'], 'Babka')));
ok($b[0]['rec']['title'] === 'Babka (×2)' && $b[0]['name'] === 'Cukru – 400 g' && $b[1]['name'] === 'Jajka – 6 szt.' && str_starts_with($b[0]['note'], 'oryginał (×2):'), 'przeliczony przepis');
rc_add('michal', "Babka\n200 g cukru\n3 jajka");
ok(count(array_filter(list_items('michal'), fn($x) => str_starts_with($x['rec']['title'] ?? '', 'Babka'))) === 2, 'inne przeliczenie zastępuje blok');
list_change('michal', fn($i) => array_filter($i, fn($x) => !str_starts_with($x['rec']['title'] ?? '', 'Babka')));
ok(str_contains(rc_info("Babka na 8 porcji\n200 g cukru"), 'porcje: 8'), 'pytanie nad menu');

$pg = rc_from_html('<ul class="recipe-ing-list"><li><span></span><span><span class="ingredient-text" itemprop="recipeIngredient">mąka pszenna np. tortowa lub uniwersalna</span><br>do 500 g - 3 szklanki</span></li><li><span></span><span><span class="ingredient-text" itemprop="recipeIngredient">prawdziwe masło</span><br>150 g - 3/4 kostki</span></li><li><span></span><span><span class="ingredient-text" itemprop="recipeIngredient">cukier drobny lub cukier puder</span><br>około 150 g</span></li><li><span></span><span><span class="ingredient-text" itemprop="recipeIngredient">ulubiony miód płynny</span><br>200 g</span></li><li><span></span><span><span class="ingredient-text" itemprop="recipeIngredient">śmietana kwaśna 18 %</span><br>150 g - około pół szklanki</span></li><li><span></span><span><span class="ingredient-text" itemprop="recipeIngredient">żółtka jajek średniej wielkości jajek</span><br>4 zółtka</span></li><li><span></span><span><span class="ingredient-text" itemprop="recipeIngredient">soda oczyszczona</span><br>2 łyżeczki</span></li><li><span></span><span><span class="ingredient-text" itemprop="recipeIngredient">kakao i mielony imbir</span><br>po 1 łyżeczce</span></li><li><span></span><span><span class="ingredient-text" itemprop="recipeIngredient">cynamon</span><br>1 łyżka</span></li><li><span></span><span><span class="ingredient-text" itemprop="recipeIngredient">mielone goździki, gałka muszkatołowa, czarny pieprz, kolendra</span><br>po pół łyżeczki</span></li></ul>')['lines'];
ok(count($pg) === 10 && $pg[0] === 'mąka pszenna np. tortowa lub uniwersalna do 500 g - 3 szklanki', 'ilość obok nazwy: ' . ($pg[0] ?? ''));
$got = array_map(function ($l) { $p = rc_line($l); return $p['qty'] . ' ' . $p['unit']; }, $pg);
ok($got === ['500 g', '150 g', '150 g', '200 g', '150 g', '4 szt', '2 łyżeczka', '1 łyżeczka', '1 łyżka', '0.5 łyżeczka'], 'ilości z linii: ' . json_encode($got, JSON_UNESCAPED_UNICODE));
ok(rc_line('śmietana kwaśna 18 % 150 g - około pół szklanki')['name'] === 'śmietana kwaśna 18 %', 'procent zostaje w nazwie');
ok(rc_from_html('<li><b itemprop="ingredients">2 jajka</b></li>')['lines'] === ['2 jajka'], 'zwykłe mikrodane');

$w = function (string $line) { $p = rc_weigh([rc_line($line)])[0]; return $p['qty'] . ' ' . $p['unit']; };
foreach (['6 szklanek mąki pszennej' => '1020 g', 'szklanka cukru' => '220 g', 'pół szklanki cukru pudru' => '75 g', '1 szklanka mąki ziemniaczanej' => '200 g',
    '1 szklanka mleka' => '250 ml', '3 łyżki oleju' => '45 ml', '4 łyżki kakao' => '32 g', '2 łyżeczki sody' => '10 g', '1 kostka masła' => '200 g',
    '1 szklanka maślanki' => '250 ml', '2 łyżki masła' => '30 g', '1 łyżka miodu' => '25 g', '1 szklanka maku' => '150 g', 'szczypta soli' => '1 g',
    '2 jajka' => '2 szt', '1 szklanka jagód' => '1 szklanka'] as $line => $want) ok($w($line) === $want, "$line: " . $w($line));

// Todoist
$st = function () use ($state) { return json_decode((string)file_get_contents($state), true); };
file_put_contents($state, json_encode(['tasks' => [], 'projects' => [['id' => 'p2', 'name' => 'Zakupy']], 'sections' => []]));
$srv = proc_open(['php', '-S', "127.0.0.1:$port", __DIR__ . '/todoist_mock.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp, null, ['TD_STATE' => $state] + getenv());
register_shutdown_function(function () use ($srv) { proc_terminate($srv); });
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
$later = function (): void {
    $d = jread('shoplist', []);
    foreach ($d as &$rows) foreach ($rows as &$x) if (isset($x['td'])) $x['td']['at'] = 0;
    unset($rows, $x); jwrite('shoplist', $d);
};
$sync = function () use ($later) { $later(); return td_sync('michal'); };
$open = fn() => array_values(array_filter($st()['tasks'], fn($t) => !$t['checked']));
td_save_token('michal', str_repeat('a', 40));
td_select('michal', 'p2');
ok($sync()['msg'] === null, 'synchronizacja');
$parent = array_values(array_filter($open(), fn($t) => $t['content'] === 'Sernik'));
ok(count($parent) === 1, 'jedno zadanie nadrzędne');
$pid = $parent[0]['id'];
ok(count(array_filter($open(), fn($t) => $t['parent_id'] === $pid)) === 3 && count($open()) === 5, 'trzy podzadania i kawa osobno');
$sync();
ok(count($open()) === 5 && count(list_items('michal')) === 4, 'druga synchronizacja niczego nie dubluje');
// dopisane w Todoist pod przepisem
$s = $st(); $s['tasks']['z1'] = ['id' => 'z1', 'content' => 'Wanilia', 'description' => '', 'project_id' => 'p2', 'section_id' => null, 'checked' => false, 'parent_id' => $pid, 'order_key' => 'c1', 'child_order' => 1];
file_put_contents($state, json_encode($s));
$sync();
$w = array_values(array_filter(list_items('michal'), fn($x) => $x['name'] === 'Wanilia'));
ok($w && ($w[0]['rec']['title'] ?? '') === 'Sernik', 'dopisek z Todoist w grupie');
// ponowne wysłanie przepisu: to samo zadanie nadrzędne, nowe podzadania
rc_add('michal', "Sernik\n100 g cukru\n2 jajka\n1 limonka");
$sync();
ok(count(array_filter($open(), fn($t) => $t['content'] === 'Sernik')) === 1 && count(array_filter($open(), fn($t) => $t['parent_id'] === $pid)) === 3, 'zastąpienie w Todoist');
// wszystko kupione: zadanie przepisu się zamyka
list_change('michal', fn($i) => array_map(fn($x) => isset($x['rec']) ? ['done' => true] + $x : $x, $i));
$sync(); $sync();
ok(array_column($open(), 'content') === ['Kawa'], 'pusty przepis zamknięty');
ok(!array_filter(list_items('michal'), fn($x) => $x['name'] === 'Sernik'), 'zadanie nadrzędne nie wraca jako pozycja');

// model: przyjmowane tylko to, co wynika z przepisu
$aiPort = 8799;
file_put_contents("$data/ai_mock.php", '<?php header("Content-Type: application/json"); $items=[["i"=>1,"items"=>[["name"=>"Twaróg sernikowy","qty"=>1,"unit"=>"kg","cat"=>"nabial"]]],["i"=>2,"items"=>[["name"=>"Cukier","qty"=>999,"unit"=>"g","cat"=>"spozywcze_suche"]]],["i"=>3,"items"=>[["name"=>"Szafran","qty"=>1,"unit"=>"szt"]]],["i"=>4,"items"=>[]]]; echo json_encode(str_ends_with($_SERVER["REQUEST_URI"],"/chat/completions") ? ["choices"=>[["message"=>["content"=>json_encode(["results"=>$items])]]]] : ["data"=>[]]);');
$cfg2 = require "$site/config.php";
file_put_contents("$site/config.php", "<?php\nreturn " . var_export(['openrouter_base' => "http://127.0.0.1:$aiPort"] + $cfg2, true) . ";\n");
file_put_contents("$data/run.php", '<?php define("OKZ",1); require $argv[1]."/lib.php"; require $argv[1]."/lib25.php"; gaz_save("sk-or-v1-".str_repeat("a",40), ""); echo json_encode(rc_parts(["1 kg twarogu sernikowego","200 g cukru","5 jajek","Na spód:"]), JSON_UNESCAPED_UNICODE);');
$ai = proc_open(['php', '-S', "127.0.0.1:$aiPort", "$data/ai_mock.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp2);
register_shutdown_function(function () use ($ai) { proc_terminate($ai); });
usleep(500000);
[$parts, $plain] = json_decode((string)shell_exec('php ' . escapeshellarg("$data/run.php") . ' ' . escapeshellarg($site)), true);
$got = array_map(fn($x) => [$x['name'], (float)$x['qty'], $x['unit']], $parts);
ok($got === [['Twaróg sernikowy', 1000.0, 'g'], ['Cukier', 200.0, 'g'], ['jajek', 5.0, 'szt']] && $plain === 1, 'kontrola odpowiedzi modelu: ' . json_encode($got, JSON_UNESCAPED_UNICODE));
echo "recipe_test: $n sprawdzeń OK\n";
