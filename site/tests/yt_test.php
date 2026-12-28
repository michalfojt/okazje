<?php
// php yt_test.php <katalog_site> <katalog_danych> : YouTube (źródła, sito, analiza, linki, budżet, profil, dostęp przez HTTP).
declare(strict_types=1);
[, $site, $data] = $argv;
$port = 8881; $web = 8882;
$mock = "http://127.0.0.1:$port";
$cfg = require "$site/config.php";
$orig = (string)file_get_contents("$site/config.php");
file_put_contents("$site/config.php", "<?php\nreturn " . var_export(['openrouter_base' => $mock, 'youtube_base' => "$mock/yt", 'youtube_oembed' => "$mock/oembed", 'allow_private_hosts' => true] + $cfg, true) . ";\n");
copy(__DIR__ . '/yt_mock.php', "$site/yt_mock.php");
$null = [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']];
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$site/yt_mock.php"], $null, $p1, null, ['PHP_CLI_SERVER_WORKERS' => '2'] + getenv());
$app = proc_open([PHP_BINARY, '-S', "127.0.0.1:$web", '-t', $site], $null, $p2);
usleep(600000);
define('OKZ', 1);
require "$site/lib.php";
require_once "$site/lib30.php";

$n = 0; $fail = 0;
$ok = function (bool $c, string $m) use (&$n, &$fail) { $n++; if (!$c) { $fail++; echo "BŁĄD: $m\n"; } };
$video = fn(string $id) => yt_data()['videos'][$id] ?? null;

// identyfikatory i pomocnicze
$ok(yt_video_id('https://www.youtube.com/watch?list=x&v=abcdefghijk&t=2') === 'abcdefghijk' && yt_video_id('https://youtu.be/abcdefghijk?si=1') === 'abcdefghijk' && yt_video_id('https://youtube.com/shorts/abcdefghijk') === 'abcdefghijk' && yt_video_id('https://example.com') === null, 'id filmu');
$ok(yt_duration('PT1H5M') === 3900 && yt_duration('PT45S') === 45, 'czas trwania');
$ok(yt_snippet_price('cena 129,99 zł') === 129.99 && yt_snippet_price('od 99 zł do 199 zł') === null && yt_snippet_price('rata 12 zł/mies.') === null, 'cena z fragmentu');
$ok(!yt_matches(['name' => 'Blender', 'brand' => 'Acme', 'model' => 'XB-200'], 'Blender Acme XB-900') && !yt_matches(['name' => 'Blender', 'brand' => 'Acme', 'model' => 'XB-200'], 'Etui do Acme XB200'), 'dopasowanie');

// ustawienia
jwrite('openrouter', ['key' => 'sk-or-' . str_repeat('a', 30)]);
$ok(yt_settings_save(['key' => 'zle']) !== null && yt_settings_save(['model' => 'openai/gpt-5']) !== null, 'złe wartości');
$ok(yt_settings_save(['key' => 'AIza' . str_repeat('b', 35), 'budget' => '2,5', 'per_run' => 1]) === null && yt_data()['settings']['budget'] === 2.5, 'zapis');
$ok(array_column(yt_models(), 'id') === ['google/gemini-3.1-flash-lite', 'google/gemini-3.8-flash'], 'modele z wideo');
$ok(yt_run(60)['found'] === 0 && !is_file("$data/yt_spend.log"), 'automat wyłączony nic nie robi');

// źródła, sito, selekcja, analiza, linki
$ok(isset(yt_channel_add('https://www.youtube.com/@agd')['ok']) && isset(yt_phrase_add('promocje blender')['ok']), 'kanał i fraza');
yt_settings_save(['on' => true]);
$r = yt_run(300);
$ok($r['found'] === 4 && $r['analyzed'] === 1, 'przebieg: ' . json_encode($r));
$ok($video('AAAAAAAAAA3')['status'] === 'skipped' && str_contains($video('AAAAAAAAAA3')['reason'], 'dłuższy'), 'za długi odrzucony');
$ok($video('AAAAAAAAAA2')['status'] === 'skipped' && $video('AAAAAAAAAA2')['score'] === 2, 'vlog poniżej progu');
$done = array_key_first(array_filter(yt_data()['videos'], fn($v) => $v['status'] === 'done'));
$ok($done !== null && count($video($done)['links']) === 1, 'jeden gotowy, link z opisu bez instagrama');
$P = $video($done)['a']['products'];
$ok($P[0]['sec'] === 125 && $P[0]['link']['kind'] === 'sklep' && $P[0]['link']['price'] === '179,90 zł' && str_ends_with($P[0]['link']['url'], '/shop/xb200') && $P[0]['link']['sure'], 'oferta z wyszukiwarki: ' . json_encode($P[0]['link']));
$ok($P[1]['link']['kind'] === 'opis' && $P[1]['link']['price'] === '89,00 zł' && str_ends_with($P[1]['link']['url'], '/shop/t55'), 'link z opisu po przekierowaniu: ' . json_encode($P[1]['link']));
$ok($P[2]['desc_link'] === null && $P[2]['link']['kind'] === 'producent' && $P[2]['link']['price'] === null, 'strona producenta: ' . json_encode($P[2]['link']));
$ok($P[3]['link']['price'] === '129,99 zł' && !$P[3]['link']['sure'], 'sklep blokuje: cena niepotwierdzona: ' . json_encode($P[3]['link']));
$ok($P[4]['link']['kind'] === 'none' && $P[4]['link']['url'] === null, 'nie znaleziono');
$ok(!str_contains(json_encode($video($done)), 'zmyslony'), 'adres od modelu pominięty');
$req = array_values(array_filter(file("$site/yt_mock.log"), fn($l) => str_contains($l, 'video_url')))[0];
$body = json_decode($req, true);
$ok($body['provider'] === ['only' => ['google-ai-studio'], 'allow_fallbacks' => false] && str_contains($body['messages'][0]['content'][1]['video_url']['url'], 'youtube.com/watch?v='), 'format zapytania o film');
$ok(yt_spent() > 0.1, 'koszty zapisane: ' . yt_spent());

// zły link: ten sam adres nie wraca
$ok(yt_bad_link($done, 0), 'zły link');
$l = yt_link_product($done, 0, true)['link'];
$ok(!str_ends_with((string)$l['url'], '/shop/xb200'), 'odrzucony adres pominięty: ' . json_encode($l));

// budżet
$before = yt_spent();
yt_settings_save(['budget' => $before + 0.001]);
$r = yt_analyze('BBBBBBBBBB1');
$ok(!$r['ok'] && !empty($r['stop']) && yt_spent() === $before && $video('BBBBBBBBBB1')['tries'] === 0, 'po budżecie nic nie idzie do płatnego modelu');
yt_settings_save(['budget' => 20]);

// model bez dostępu do filmu
file_put_contents("$site/yt_mode", 'blind');
$r = yt_analyze('BBBBBBBBBB1');
$ok(!$r['ok'] && $video('BBBBBBBBBB1')['status'] === 'queued' && !isset($video('BBBBBBBBBB1')['a']), 'zmyślona analiza odrzucona');
yt_analyze('BBBBBBBBBB1');
$ok($video('BBBBBBBBBB1')['status'] === 'error', 'po dwóch próbach błąd');
unlink("$site/yt_mode");

// wzorce i profil
$ok(yt_add_video('https://youtu.be/CCCCCCCCCC1', 'lubię testy z cenami', true)['vid'] === 'CCCCCCCCCC1' && $video('CCCCCCCCCC1')['example'], 'dodany wzorzec');
$ok(yt_analyze('CCCCCCCCCC1')['ok'] && yt_data()['profile']['dirty'], 'analiza wzorca');
$ok(yt_mark($done, 'bad') && yt_profile_update() && count(yt_data()['profile']['phrases']) === 2 && !yt_data()['profile']['dirty'], 'profil');
yt_profile_save('Mój opis', '', "fraza jeden\n\nfraza dwa");
$ok(yt_data()['profile']['edited'] && array_column(yt_data()['profile']['phrases'], 'text') === ['fraza jeden', 'fraza dwa'], 'poprawki profilu');

// test modeli
$t = yt_test('CCCCCCCCCC1', 'google/gemini-3.8-flash');
$ok(isset($t['row']) && count($t['row']['products']) === 5 && $video('CCCCCCCCCC1')['model'] === 'google/gemini-3.1-flash-lite', 'porównanie nie zmienia wyniku filmu');

// HTTP: tylko właściciel
$http = function (string $url, ?array $post, array &$jar, array $headers = []) use ($web): array {
    $ch = curl_init("http://127.0.0.1:$web/$url");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_PROXY => '', CURLOPT_COOKIE => implode('; ', $jar), CURLOPT_HTTPHEADER => $headers]);
    if ($post !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, isset($post['act']) ? http_build_query($post) : json_encode($post));
    $raw = (string)curl_exec($ch);
    if (preg_match_all('/^Set-Cookie: ([^;]+)/mi', $raw, $m)) $jar = [end($m[1])];
    return [(int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE), substr($raw, (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE))];
};
$login = function (string $u, string $p) use ($http): array {
    $jar = [];
    preg_match('/name="csrf" value="([0-9a-f]+)"/', $http('index.php', null, $jar)[1], $m);
    $http('index.php', ['act' => 'login', 'user' => $u, 'pass' => $p, 'csrf' => $m[1]], $jar);
    $page = $http('index.php', null, $jar)[1];
    preg_match('/meta name="csrf" content="([0-9a-f]+)"/', $page, $m);
    return [$jar, $m[1] ?? '', $page];
};
[$jar, $csrf, $page] = $login('michal', 'testtesttest');
$ok(str_contains($page, 'assets/yt.js') && !str_contains($page, 'data-tab="youtube"') && str_contains((string)file_get_contents($site . '/assets/ui.js'), "'#/youtube'"), 'YouTube u właściciela w „Więcej”');
[$code, $body] = $http('api.php?a=yt', null, $jar);
$o = json_decode($body, true);
$ok($code === 200 && count($o['videos']) >= 5 && $o['has_key'] && !str_contains($body, 'AIza') && !str_contains($body, 'sk-or-'), "podgląd bez kluczy ($code)");
[$code, $body] = $http("api.php?a=yt_video&id=$done", null, $jar);
$ok($code === 200 && count(json_decode($body, true)['video']['a']['products']) === 5, 'film');
[$code] = $http('api.php?a=yt_phrase_add', ['text' => 'x'], $jar);
$ok($code === 403, 'POST bez CSRF');
[$code] = $http('api.php?a=yt_phrase_add', ['text' => 'nowa fraza'], $jar, ["X-CSRF: $csrf"]);
$ok($code === 200 && in_array('nowa fraza', array_column(yt_data()['phrases'], 'text'), true), 'POST z CSRF');
[$code] = $http('api.php?a=yt_link', ['id' => $done, 'i' => 1, 'fresh' => true], $jar, ["X-CSRF: $csrf"]);
$ok($code === 200, "link przez API ($code)");
// produkty z filmów na stronie „Okazje”
$ok(!empty($video($done)['bad']) && !array_filter(yt_offers([], 'latest'), fn($o) => $o['yt']['id'] === $done), 'film oznaczony „Nie to” nie daje okazji');
yt_patch(function (array &$d) use ($done) { unset($d['videos'][$done]['bad']); });
$Y = yt_offers([], 'latest');
$ok(count($Y) >= 1 && !array_filter($Y, fn($o) => !$o['virtual'] || empty($o['price']) || !is_int($o['yt']['sec'])), 'produkty z ceną jako oferty');
$ok(yt_offers([], 'day:2026-01-01') === [], 'w widoku dnia nic nie dokładamy');
$p0 = ['name' => 'Blender', 'brand' => 'Acme', 'model' => 'XB-200'];
$ok(yt_same_offer($p0, 'Blender Acme XB200 800 W') && !yt_same_offer($p0, 'Blender XB200') && !yt_same_offer($p0, 'Blender Acme XB900'), 'ta sama oferta');
$a = yt_data()['videos'][$done]['a']['products'][1];
$M = yt_offers([['id' => 'x', 'title' => trim($a['brand'] . ' ' . $a['model'] . ' ' . $a['name'])]], 'all');
$ok(isset($M[0]['yt']) && $M[0]['yt']['id'] === $done && count($M) === count($Y), 'istniejąca oferta oznaczona, bez duplikatu');
$ok(!array_filter($Y, fn($o) => str_contains((string)$o['image'], 'ytimg')), 'bez miniatur filmów');
[$code, $body] = $http('api.php?a=yt_img', ['id' => $done, 'i' => 1], $jar, ["X-CSRF: $csrf"]);
$ok($code === 200 && array_key_exists('image', json_decode($body, true) ?? []) && preg_match('#^img/yt-[a-f0-9]{12}\.png$#', json_decode($body, true)['image'] ?? '') === 1, "zdjęcie produktu ($code $body)");
[$code, $body] = $http('api.php?a=offers&run=latest', null, $jar);
$j = json_decode($body, true);
$ok($code === 200 && array_filter($j['offers'] ?? [], fn($o) => !empty($o['yt'])), "oferty z filmów w API ($code)");
// serduszko na karcie z filmu
$fid = $Y[array_key_first($Y)]['fav_id'];
[$code] = $http('api.php?a=fav', ['id' => $fid, 'on' => true], $jar, ["X-CSRF: $csrf"]);
$favs = json_decode($http('api.php?a=favorites', null, $jar)[1], true)['offers'] ?? [];
$ok($code === 200 && count($favs) === 1 && $favs[0]['id'] === $fid && !empty($favs[0]['yt']) && empty($favs[0]['virtual']), "serduszko na produkcie z filmu ($code)");
[$code] = $http('api.php?a=fav', ['id' => $fid, 'on' => false], $jar, ["X-CSRF: $csrf"]);
$ok($code === 200 && json_decode($http('api.php?a=favorites', null, $jar)[1], true)['offers'] === [], "zdjęcie serduszka ($code)");
// playlista właściciela
[$code] = $http('api.php?a=yt_playlist_add', ['text' => 'https://youtube.com/playlist?list=WL'], $jar, ["X-CSRF: $csrf"]);
$ok($code === 400, "„Do obejrzenia” odrzucone ($code)");
[$code] = $http('api.php?a=yt_playlist_add', ['text' => 'https://youtube.com/playlist?list=PLprywatna001'], $jar, ["X-CSRF: $csrf"]);
$ok($code === 400, "prywatna odrzucona ($code)");
[$code, $body] = $http('api.php?a=yt_playlist_add', ['text' => 'https://www.youtube.com/playlist?list=PLmojalista01&si=x'], $jar, ["X-CSRF: $csrf"]);
$pv = $video('DDDDDDDDDD2');
$ok($code === 200 && $pv && $pv['status'] === 'queued' && $pv['origin'] === 'playlist' && !empty($pv['example']) && !empty($video('DDDDDDDDDD1')['manual']), "filmy z obu stron playlisty w kolejce ($code $body)");
yt_patch(function (array &$d) { unset($d['videos']['DDDDDDDDDD1']['example']); $d['videos']['DDDDDDDDDD1']['bad'] = true; });
$r = yt_playlists_sync(true);
$ok($r['found'] === 0 && !empty($video('DDDDDDDDDD1')['bad']), 'ten sam film nie jest brany drugi raz');
// newsletter
$mails = [];
$spy = function (string $to, string $subject, string $html) use (&$mails) { $mails[] = [$to, $subject, $html]; return true; };
yt_patch(function (array &$d) { $d['news']['day'] = ''; $d['news']['last'] = ''; $d['news']['sent'] = []; });
$ok(yt_news_run(strtotime('today 08:00'), $spy) === null, 'przed godziną nie wysyła');
$nl = yt_news_run(strtotime('today 15:01'), $spy);
$ok($nl && $nl['ok'] && $nl['count'] > 0 && $mails[0][0] === 'michal@fojt.pl' && str_contains($mails[0][2], 'youtube.com/watch?v=') && str_contains($mails[0][2], 'Toster'), 'newsletter wysłany: ' . json_encode($nl));
$ok(yt_news_run(strtotime('today 16:00'), $spy) === null && count($mails) === 1, 'raz dziennie');
yt_patch(function (array &$d) { $d['news']['day'] = ''; });
$nl = yt_news_run(strtotime('today 15:30'), $spy);
$ok($nl && $nl['count'] === 0 && count($mails) === 1, 'bez powtórek i bez pustych maili');
$ok(yt_news_save(['to' => 'zle']) !== null && yt_news_save(['to' => 'a@b.pl', 'hour' => 30, 'on' => true]) === null && yt_data()['news']['hour'] === 23, 'ustawienia newslettera');
user_save('dom', 'haslohaslo12');
user_save('gosc', 'haslohaslo12', 'guest');
foreach (['dom', 'gosc'] as $u) {
    [$j2, $c2, $page] = $login($u, 'haslohaslo12');
    [$code] = $http('api.php?a=yt', null, $j2);
    [$code2] = $http('api.php?a=yt_settings', ['budget' => 50], $j2, ["X-CSRF: $c2"]);
    $ok($code >= 400 && $code2 >= 400 && !str_contains($page, 'yt.js'), "brak dostępu: $u ($code, $code2)");
}

proc_terminate($srv); proc_terminate($app);
file_put_contents("$site/config.php", $orig);
@unlink("$site/yt_mock.php"); @unlink("$site/yt_mock.log");
echo $fail ? "yt: $fail błędów z $n\n" : "yt OK ($n)\n";
exit($fail ? 1 : 0);
