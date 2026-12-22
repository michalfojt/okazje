<?php
// php lfn_test.php <katalog_site> <katalog_danych> : poprawianie nazw pozycji gazetek (reguły, słownik marek, model).
declare(strict_types=1);
[, $site, $data] = $argv;
$port = 8797;
$cfg = require "$site/config.php";
file_put_contents("$site/config.php", "<?php\nreturn " . var_export(['openrouter_base' => "http://127.0.0.1:$port"] + $cfg, true) . ";\n");
copy(__DIR__ . '/lfn_mock.php', "$site/lfn_mock.php");
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$site/lfn_mock.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $p);
usleep(500000);
define('OKZ', 1);
require "$site/lib.php";
require_once "$site/lib3.php";
require_once "$site/lib13.php";

$n = 0; $fail = 0;
$ok = function (bool $c, string $m) use (&$n, &$fail) { $n++; if (!$c) { $fail++; echo "BŁĄD: $m\n"; } };
$eq = function (string $exp, string $got, string $m) use ($ok) { $ok($exp === $got, "$m: oczekiwano „{$exp}”, jest „{$got}”"); };

// reguły
$eq('Masło extra 200 g', lfn_rules('MASŁO EXTRA 200G'), 'kapitaliki i jednostka');
$eq('Masło 200 g', lfn_rules('maslo  200g .'), 'ogonki, spacje, kropka');
$eq('Mleko 1 l', lfn_rules('Mleko 1L'), 'litr');
$eq('Woda 0,5 l', lfn_rules('Woda 0.5l'), 'przecinek dziesiętny');
$eq('Telefon 5G', lfn_rules('Telefon 5G'), '5G zostaje');
$eq('Kawa Jacobs, mielona', lfn_rules('Kawa Jacobs ,mielona'), 'przecinek');
$eq('Szynka 100 g', lfn_rules('Szynka szynka 100g'), 'powtórzone słowo');
$eq('Naczynia - drugi tańszy', lfn_rules('Naczynia – drugi tańszy'), 'półpauza');
$eq('Cena 4,99 zł', lfn_rules('Cena 4,99 zł zł'), 'zł zł');
foreach (['MASŁO EXTRA 200G', 'Silver Crest ŻELAZKO 2400W', 'wedliny  świeże ,mrozone', 'x'] as $s) $ok(lfn_rules(lfn_rules($s)) === lfn_rules($s), "idempotencja: $s");

// słownik marek: różne zapisy tej samej marki
foreach (['Silver Crest', 'SILVERCREST', 'silver-crest', 'Sliver Crest', 'Silvercrest'] as $v) $eq('SilverCrest Czajnik 1,7 l', lfn_rules("$v Czajnik 1,7 l"), "marka z zapisu {$v}");
$eq('K-Classic Mleko', lfn_rules('K classic Mleko'), 'K-Classic');
$eq('Parkside Performance wkrętarka', lfn_rules('PARKSIDE PERFORMANCE wkrętarka'), 'dłuższa marka przed krótszą');
$eq('Max & Mila\'s World Karma', lfn_rules('Max and Milas World Karma'), 'marka z &');
$eq('Parkside', (string)lfn_brand_canon('PARKSIDE'), 'marka w polu brand');
$eq('Lidl', (string)lfn_brands_fix('Cien szampon')[2], 'sklep marki własnej');
$it = norm_leaflet_item(['name' => 'Silver Crest toster', 'price' => '99 zł']);
$ok($it['brand'] === 'SilverCrest' && $it['name'] === 'SilverCrest toster' && $it['name_raw'] === 'Silver Crest toster', 'import uzupełnia markę i zapamiętuje oryginał');
$ok(!array_key_exists('name_raw', norm_leaflet_item(['name' => 'Mleko 1 l'])), 'bez zmiany nie ma name_raw');
lfn_brands_save("Moja Marka | Biedronka | mojamarka x, m marka\n");
$eq('Moja Marka ser', lfn_rules('MOJAMARKA X ser'), 'własny wpis i wariant');
$ok(lfn_brands_save("a\n")[1] !== null, 'za krótka nazwa marki odrzucona');
lfn_brands_save('');

// import: ponowny import ze starym zapisem nie dubluje pozycji po poprawieniu nazwy
$batch = fn(array $items) => ['run' => date('c'), 'leaflets' => [['shop' => 'Lidl', 'title' => 'T', 'url' => 'https://iulotka.pl/lidl', 'valid_from' => date('Y-m-d'), 'valid_to' => date('Y-m-d', time() + 5 * 86400), 'items' => $items]]];
ingest_extras($batch([
    ['name' => 'Mleko zageszczone 400 g', 'price' => '4,99 zł'],
    ['name' => 'Kawa Jakobs 500 g', 'brand' => 'Jacobs', 'price' => '19,99 zł'],
    ['name' => 'Niepewny Serek 150 g', 'price' => '2,99 zł'],
    ['name' => 'Jogurt 150 g', 'price' => '1,99 zł'],
    ['name' => 'Czekolada 100 g', 'price' => '3,99 zł'],
    ['name' => 'CHLEB ŻYTNI 500G', 'price' => '4,50 zł'],
]), '2099-01-01-0001.json');
$lid = array_key_first(leaflets_db()['leaflets']);
$items = fn() => leaflets_db()['leaflets'][$lid]['items'];
$find = function (string $part) use ($items) { foreach ($items() as $i) if (str_contains($i['name'], $part)) return $i; return null; };
$ok($find('Chleb')['name'] === 'Chleb żytni 500 g', 'reguły przy imporcie');

// trafienia, „nie interesuje mnie” i archiwum przed zmianą nazwy
$pid = 'p12345678';
jwrite('hits', ['hits' => ['h1' => ['id' => 'h1', 'product_id' => $pid, 'leaflet_id' => $lid, 'leaflet_url' => 'https://iulotka.pl/lidl', 'item_name' => 'Mleko zageszczone 400 g', 'alerted' => true]], 'files' => []]);
skip_set(['Mleko zageszczone 400 g'], true);
arch_sync();
$month = substr(date('Y-m-d'), 0, 7);
$arch = fn() => jread("arch-$month", []);
$ok(count(array_filter($arch(), fn($r) => $r['name'] === 'Mleko zageszczone 400 g')) === 1, 'rekord w archiwum pod starą nazwą');

// model
jwrite('openrouter', ['key' => 'sk-or-' . str_repeat('a', 30)]);
$r = lfn_run(30);
$ok($r['error'] === '', 'bez błędu: ' . $r['error']);
$m = $find('Mleko');
$ok($m['name'] === 'Mleko zagęszczone 400 g' && $m['name_raw'] === 'Mleko zageszczone 400 g' && $m['nm']['st'] === 'applied', 'zmiana nazwy przy wysokiej ocenie');
$k = $find('Kawa');
$ok($k['name'] === 'Kawa Jacobs 500 g' && $k['nm']['st'] === 'applied', 'literówka w marce poprawiona');
$ok($find('Niepewny')['name'] === 'Niepewny Serek 150 g' && $find('Niepewny')['nm']['st'] === 'review', 'ocena 70 czeka na decyzję');
$ok($find('Jogurt')['name'] === 'Jogurt 150 g' && str_contains((string)$find('Jogurt')['nm']['reason'], '999'), 'zmyślona liczba wstrzymana mimo wysokiej oceny');
$ok($find('Czekolada')['name'] === 'Czekolada 100 g' && $find('Czekolada')['nm']['st'] === 'review', 'inny produkt wstrzymany');
$ok(!$find('Chleb') || $find('Chleb')['nm']['st'] === 'applied', 'bez zmian = sprawdzone');

$hits = jread('hits', [])['hits'];
$ok($hits['h1']['item_name'] === 'Mleko zagęszczone 400 g' && $hits['h1']['alerted'] === true, 'trafienie przeniesione na nową nazwę');
$ok(isset(skip_all()[skip_key('Mleko zagęszczone 400 g')]) && isset(skip_all()[skip_key('Mleko zageszczone 400 g')]), 'lista „nie interesuje mnie” obejmuje nową nazwę');
$names = array_column($arch(), 'name');
$ok(in_array('Mleko zagęszczone 400 g', $names, true) && !in_array('Mleko zageszczone 400 g', $names, true), 'archiwum pod nową nazwą, bez starej');
$ok(count(array_filter($names, fn($x) => str_starts_with($x, 'Mleko'))) === 1, 'jeden rekord archiwum');

// ponowny import tej samej gazetki ze starym zapisem nie dubluje i nie cofa nazwy
$before = count($items());
ingest_extras($batch([['name' => 'Mleko zageszczone 400 g', 'price' => '4,79 zł']]), '2099-01-01-0002.json');
$ok(count($items()) === $before, 'bez duplikatu po ponownym imporcie: ' . count($items()) . " / $before");
$m = $find('Mleko');
$ok($m['name'] === 'Mleko zagęszczone 400 g' && $m['price'] === '4,79 zł' && $m['nm']['st'] === 'applied', 'nowa cena, poprawiona nazwa i stan zostają');
$ok(lfn_run(30)['applied'] === 0, 'kolejny przebieg nie pyta ponownie o sprawdzone pozycje');

// decyzje właściciela
$st = lfn_status();
$ok($st['review'] === 3 && count($st['review_rows']) === 3, 'kolejka do sprawdzenia');
$key = array_values(array_filter($st['review_rows'], fn($x) => str_contains($x['name'], 'Niepewny')))[0]['key'];
$ok(lfn_decide($key, true) && $find('Niepewny')['name'] === 'Niepewny Serek Waniliowy 150 g' && $find('Niepewny')['nm']['st'] === 'manual', 'przyjęcie propozycji');
$key = array_values(array_filter(lfn_status()['review_rows'], fn($x) => str_contains($x['name'], 'Czekolada')))[0]['key'];
$ok(lfn_decide($key, false) && $find('Czekolada')['name'] === 'Czekolada 100 g' && $find('Czekolada')['nm']['st'] === 'manual', 'zostawienie obecnej nazwy');
$ok(!lfn_decide('brak|klucza|', true), 'nieistniejąca pozycja');
$ok(lfn_rules('Filet dorsu atlantyckiego Marino') === 'Filet dorsza atlantyckiego Marino', 'wymyślone słowo z odczytu');
$fish = ['name' => 'Filet dorsza atlantyckiego Marino', 'brand' => 'Mąka', 'size' => '100 g'];
$ok(lfn_added($fish, 'Filet dorsza atlantyckiego Marino Mąka 100 g') === ['Mąka'], 'marka-zwykłe słowo nie może być dopisana');
$ok(lfn_added(['name' => 'Kawa Jakobs 500 g'], 'Kawa Jacobs 500 g') === [], 'poprawka literówki to nie nowe słowo');
$ok(isset(lfn_odd('Filet dorzsa', ['dorsza' => 10, 'filet' => 10])['dorzsa']) || isset(lfn_odd('Filet dorszą', ['dorsza' => 10, 'filet' => 10])['dorszą']), 'rzadkie słowo obok częstego jest podejrzane');
$ok(lfn_waiting(['name' => 'X', 'nm' => ['st' => 'review', 'redo' => true]]), 'ponowne sprawdzenie po zmianie reguł');

// przegląd reguł na pozycjach zapisanych wcześniej (bez name_raw)
$ld = leaflets_db();
$ld['leaflets'][$lid]['items'][] = ['name' => 'PŁYN DO NACZYŃ 500ML', 'price' => '5,99 zł', 'brand' => null, 'scope' => 'item'];
jwrite('leaflets', $ld);
$ok(lfn_sweep() === 1 && $find('Płyn')['name'] === 'Płyn do naczyń 500 ml' && $find('Płyn')['name_raw'] === 'PŁYN DO NACZYŃ 500ML', 'przegląd reguł na zapisanych pozycjach');
$ok(lfn_sweep() === 0, 'przegląd jest idempotentny');
$ok(lfn_settings()['on'] === true, 'domyślnie włączone');

// baza marek własnych marketów
$ok(lfn_brand_db()['Mleczna Dolina']['shop'] === 'Biedronka', 'marka wbudowana z marketem');
$ok(lfn_brand_add('Mleczna Kraina', 'Biedronka', 'ml. kraina') === null && lfn_brand_db()['Mleczna Kraina']['custom'], 'dodanie marki');
$ok(lfn_brand_add('x', '', '') !== null, 'za krótka nazwa marki');
$ok(in_array('Mleczna Kraina', lfn_brands_in('Masło MLECZNA KRAINA 200 g'), true), 'marka rozpoznana w nazwie');
$ok(lfn_brand_lost('Ser Mleczna Kraina', 'Ser mleczny') === 'Mleczna Kraina', 'zgubiona marka');
$ok(str_contains(json_encode(lfn_brands_for(['Biedronka'])['Biedronka'], JSON_UNESCAPED_UNICODE), 'Mleczna Kraina') && !isset(lfn_brands_for(['Biedronka'])['Lidl']), 'marki tylko sklepów z paczki');
$ok(str_contains(lfn_prompt_write([], lfn_brands_for(['Biedronka'])), 'Mleczna Kraina'), 'marki w podpowiedzi dla modelu');
$ok(isset(lfn_vocab([])['kraina']), 'słowa z marek są znane');
$ok(lfn_brand_remove('Marinero') && !isset(lfn_brand_db()['Marinero']) && in_array('Marinero', lfn_brand_list()['hidden'], true), 'usunięcie wbudowanej');
$ok(lfn_brand_restore('Marinero') && isset(lfn_brand_db()['Marinero']), 'przywrócenie');
$ok(lfn_brand_remove('Mleczna Kraina') && !isset(lfn_brand_db()['Mleczna Kraina']) && !lfn_brand_remove('Nie ma takiej'), 'usunięcie własnej');

$ok(lfn_brand_db()['Tola']['cat'] === 'Nabiał' && lfn_brand_db()['Tola']['shop'] === 'Biedronka', 'lista z kategoriami');
$ok(lfn_brand_db()['Fin Carré']['cat'] === 'Słodycze' && !isset(lfn_brand_db()['Fin Carre']), 'jeden wpis na markę');
$ok(isset(lfn_brand_db()['Pieczywo']) && lfn_brands_in('Pieczywo pszenne BIO') === [], 'zwykłe słowa nie są sprawdzane');
$ok(lfn_brand_unadd(['name' => 'Tuńczyki w oleju'], 'Tuńczyk w oleju Kraina Mięsa') === 'Tuńczyk w oleju', 'dopisana marka jest usuwana');
$ok(lfn_brand_unadd(['name' => 'Ser Mleczna Dolna'], 'Ser Mleczna Dolina') === 'Ser Mleczna Dolina', 'poprawka pisowni marki zostaje');
$ok(lfn_brand_unadd(['name' => 'Parówki', 'brand' => 'Kraina Wędlin'], 'Parówki Kraina Wędlin') === 'Parówki Kraina Wędlin', 'marka z pola zostaje');
$ok(lfn_brand_add('Tola', 'Biedronka', '') === null && lfn_brand_db()['Tola']['cat'] === 'Nabiał', 'edycja bez kategorii zachowuje ją');
$ok(lfn_brand_remove('Tola') && !isset(lfn_brand_db()['Tola']), 'usunięcie marki z listy');

// „N-elementowy” z danych „N elementów”
$ez = ['name' => 'Parkside Zestaw kluczy nasadowych 13 elementów', 'brand' => 'Parkside'];
$ok(lfn_guard($ez, 'Parkside Zestaw kluczy nasadowych 13-elementowy') === null, '13-elementowy przechodzi');
$ok(lfn_guard($ez, 'Parkside Zestaw kluczy nasadowych 3-elementowy') !== null, 'inna liczba elementów odrzucona');
$ld = leaflets_db(); $lid = array_key_first($ld['leaflets']);
$ld['leaflets'][$lid]['items'][] = $ez + ['nm' => ['v' => LFN_VER, 'st' => 'review', 'score' => 95, 'suggest' => 'Parkside Zestaw kluczy nasadowych 13-elementowy', 'reason' => 'w danych nie ma „13-elementowy”']];
jwrite('leaflets', $ld);
$ok(lfn_sweep() === 1 && $find('13-elementowy')['nm']['st'] === 'applied', 'wcześniej odrzucona propozycja przyjęta bez modelu');

// warunki promocji: reguły i model
$ok(ltx_fix('60% TANIEL przy zakupie 2 szt.') === '60% TANIEJ przy zakupie 2 szt.', 'TANIEL to TANIEJ');
$ok(ltx_guard('2+1 gratis', '3+1 gratis') !== null && ltx_guard('Rabat z kuponen', 'Rabat z kuponem') === null, 'liczby zostają, literówka przechodzi');
$ok(ltx_guard('drugi produkt tańszy', 'drugi produkt droższy') !== null, 'inne słowo odrzucone');
$ld = leaflets_db(); $lid = array_key_first($ld['leaflets']);
$ld['leaflets'][$lid]['items'][] = ['name' => 'Ser testowy', 'deal' => '50% TANIEL przy zakupie 2 szt.', 'notes' => 'Tylko z kartom klubową'];
jwrite('leaflets', $ld);
$rr = lfn_run(20); $x = $find('Ser testowy');
$ok($x['deal'] === '50% TANIEJ przy zakupie 2 szt.' && $x['notes'] === 'Tylko z kartą klubową', 'opisy poprawione w gazetce');

proc_terminate($srv);
unlink("$site/lfn_mock.php");
echo $fail ? "lfn_test: $fail błędów\n" : "lfn_test: OK ($n sprawdzeń)\n";
exit($fail ? 1 : 0);
