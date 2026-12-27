<?php
declare(strict_types=1);
// Import partii ofert. Uruchamiany z crona (CLI), nie z przeglądarki.
//
//   php ingest.php            partie z inbox/ oraz z GitHub (jeśli skonfigurowany)
//   php ingest.php --local    tylko inbox/
//   php ingest.php --prune    tylko czyszczenie starych ofert
//   php ingest.php --images   tylko szukanie zdjęć dla ofert bez zdjęcia (ignoruje odstępy między próbami)
//
// Format pliku partii: patrz README.md. Nazwa: RRRR-MM-DD-GGMM.json

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('OKZ', 1);
require __DIR__ . '/lib.php';
require_once __DIR__ . '/lib3.php';
require_once __DIR__ . '/lib4.php';
require_once __DIR__ . '/lib7.php';

$args = array_slice($argv, 1);
$localOnly = in_array('--local', $args, true);
$pruneOnly = in_array('--prune', $args, true);
$imagesOnly = in_array('--images', $args, true);
$log = fn(string $m) => print(date('Y-m-d H:i:s') . " $m\n");
$namePat = '/^\d{4}-\d{2}-\d{2}-\d{4}\.json$/';
// Nowe pola partii (produkty, gazetki, trafienia). Statusów none i duplicate nie logujemy.
$logExtras = function (string $prefix, array $x, array $r) use ($log): void {
    if (in_array($x['status'], ['none', 'duplicate'], true)) return;
    if ($x['status'] === 'too_old' && $r['status'] === 'too_old') return; // ten sam powód jest już w logu partii ofert
    $line = "$prefix: extras " . $x['status'];
    if ($x['status'] === 'ok') {
        $line .= ", produkty: {$x['products']}, gazetki: {$x['leaflets']}, pozycji: {$x['items']}, trafień: {$x['hits']}";
        if (($x['rejected'] ?? 0) > 0) $line .= ", odrzuconych: {$x['rejected']}";
    }
    $log($line);
};
if (($n = purge_search_images()) > 0) $log("usunięto zdjęcia z wyszukiwarki: $n");

// lista zakupów <-> Todoist: na początku, bo dalsze kroki potrafią trwać kilka minut
if (!$pruneOnly && !$imagesOnly && !$localOnly) {
    try {
        require_once __DIR__ . '/lib20.php';
        list_refresh_all();
        td_sync_all($log);
    } catch (Throwable $ex) { $log('lista zakupów: ' . $ex->getMessage()); }
}

if (!$pruneOnly && !$imagesOnly) {
    // 1. pliki lokalne
    $files = glob(__DIR__ . '/inbox/*.json') ?: [];
    sort($files);
    foreach ($files as $f) {
        $name = basename($f);
        $j = json_decode((string)file_get_contents($f), true);
        if (!is_array($j)) { $log("pominięto $name: niepoprawny JSON"); continue; }
        $r = ingest_batch($j, $name);
        if ($r['status'] !== 'duplicate') $log("$name: " . $r['status'] . (isset($r['count']) ? ", ofert: {$r['count']}" : ''));
        foreach ($GLOBALS['img_hint_errs'] ?? [] as $e) $log("  zdjęcie z paczki odrzucone, $e");
        $logExtras($name, ingest_extras($j, $name), $r);
    }

    // 2. GitHub (publiczne repo, API bez tokena: limit 60 zapytań/h, cron co 15 min wystarcza)
    $gh = cfg('github_inbox');
    if (!$localOnly && is_array($gh) && !empty($gh['repo'])) {
        $db = jread('offers', ['offers' => [], 'batches' => []]);
        $done = array_merge(array_column($db['batches'], 'file'), $db['img_files'] ?? []);
        $extrasDone = extras_files();
        $api = 'https://api.github.com/repos/' . $gh['repo'] . '/contents/' . trim((string)$gh['path'], '/') . '?ref=' . rawurlencode((string)($gh['ref'] ?? 'main'));
        $raw = http_get($api, 1000000, 15, ['Accept: application/vnd.github+json']);
        $list = $raw ? json_decode($raw, true) : null;
        if (!is_array($list)) {
            $log('GitHub: brak listy plików (katalog nie istnieje albo brak połączenia)');
        } else {
            $cutName = date('Y-m-d', time() - retention_days() * 86400);
            usort($list, fn($a, $b) => strcmp($a['name'] ?? '', $b['name'] ?? ''));
            foreach ($list as $it) {
                $name = (string)($it['name'] ?? '');
                if (!preg_match($namePat, $name) || substr($name, 0, 10) < $cutName || (in_array($name, $done, true) && in_array($name, $extrasDone, true))) continue;
                $url = (string)($it['download_url'] ?? '');
                $body = $url ? http_get($url, 2000000) : null;
                $j = $body ? json_decode($body, true) : null;
                if (!is_array($j)) { $log("GitHub $name: nie udało się pobrać"); continue; }
                $r = ingest_batch($j, $name);
                if ($r['status'] !== 'duplicate') $log("GitHub $name: " . $r['status'] . (isset($r['count']) ? ", ofert: {$r['count']}" : ''));
                foreach ($GLOBALS['img_hint_errs'] ?? [] as $e) $log("  zdjęcie z paczki odrzucone, $e");
                $x = ingest_extras($j, $name);
                $logExtras("GitHub $name", $x, $r);
                // plik obsłużony w całości trafia na obie listy, żeby nie pobierać go co 15 min
                if ($x['status'] === 'none') extras_mark_file($name);
                if ($r['status'] === 'empty' && in_array($x['status'], ['none', 'ok', 'duplicate'], true)) offers_mark_file($name);
            }
        }
    }
}

if (!$pruneOnly && !$imagesOnly && !$localOnly) {
    require_once __DIR__ . '/lib8.php';
    try { hist_backfill($log); } catch (Throwable $ex) { $log('historia cen: ' . $ex->getMessage()); }
    try { fx_backfill($log); } catch (Throwable $ex) { $log('kursy walut: ' . $ex->getMessage()); }
}

// 3. zdjęcia dla ofert, którym brakuje (strona oferty, potem wyszukiwarka obrazów)
// ceny pozycji „notatki iPhone” bez ceny: z wyników wyszukiwania, a gdy ich brak, ze strony sklepu
if (!$pruneOnly) {
    $np = notes_sync_prices();
    if (!$localOnly && !$imagesOnly) $np += notes_resolve_prices(10, $log);
    if ($np > 0) $log("ceny z listy: uzupełnione $np");
}

if (!$pruneOnly) {
    $found = resolve_missing_images($imagesOnly ? 40 : 8, $imagesOnly, $log);
    if ($found > 0 || $imagesOnly) $log("zdjęcia: znaleziono $found");
    notes_resolve_images($imagesOnly ? 40 : 8, $log);
}

// 4. czyszczenie
$removed = locked(function () {
    $db = jread('offers', ['offers' => [], 'batches' => []]);
    $n = prune_db($db);
    jwrite('offers', $db);
    return $n;
});
if ($removed > 0) $log("usunięto starych ofert: $removed");

// lista „Chcę to mieć”: ALERT, gdy w zaimportowanych ofertach jest dobra cena
if (!$localOnly && !$pruneOnly && !$imagesOnly) {
    try {
        require_once __DIR__ . '/lib28.php';
        if (($wa = wish_alert()) > 0) $log("chcę to mieć: wysłany ALERT, pozycji $wa");
    } catch (Throwable $ex) {
        $log('chcę to mieć: ' . $ex->getMessage());
        ev_log('err', ['task' => 'chcę to mieć', 'msg' => $ex->getMessage()]);
    }
}

// nazwy pozycji gazetek: reguły i słownik marek na tym, co już zapisane (przed dopasowaniem trafień i archiwum)
if (!$pruneOnly && !$imagesOnly) {
    try {
        if (($sw = lfn_sweep()) > 0) $log("nazwy z gazetek (reguły): poprawione $sw");
    } catch (Throwable $ex) {
        $log('nazwy z gazetek (reguły): ' . $ex->getMessage());
    }
}

if (!$pruneOnly && !$imagesOnly && ($nh = rematch_hits()) > 0) $log("nowe trafienia w gazetkach (dopasowanie po marce i słowach): $nh");

if (!$pruneOnly && ($na = arch_sync()) > 0) $log("archiwum gazetek: nowych pozycji $na");
if (!$pruneOnly && !$imagesOnly) {
    try {
        ar_quality_save();
    } catch (Throwable $ex) {
        $log('kontrola cen w archiwum: ' . $ex->getMessage());
    }
}

// łączenie produktów: model dopasowuje nowe pozycje (tylko grupy z włączonym automatem)
if (!$localOnly && !$pruneOnly && !$imagesOnly) {
    try {
        $gr = group_run(150);
        if ($gr['added'] || $gr['pending']) $log("łączenie produktów: dodano {$gr['added']}, do sprawdzenia {$gr['pending']}");
        elseif ($gr['error']) $log('łączenie produktów: ' . $gr['error']);
        if ($gr['error']) ev_log('err', ['task' => 'łączenie produktów', 'msg' => $gr['error']]);
    } catch (Throwable $ex) {
        $log('łączenie produktów: ' . $ex->getMessage());
        ev_log('err', ['task' => 'łączenie produktów', 'msg' => $ex->getMessage()]);
    }
}

// czytelne nazwy pozycji „notatki iPhone”: jeden model proponuje, drugi ocenia
if (!$localOnly && !$pruneOnly && !$imagesOnly) {
    try {
        require_once __DIR__ . '/lib13.php';
        $nr = name_run(120);
        if ($nr['applied'] || $nr['review']) $log("nazwy z notatek: poprawione {$nr['applied']}, do sprawdzenia {$nr['review']}");
        if ($nr['error']) { $log('nazwy z notatek: ' . $nr['error']); ev_log('err', ['task' => 'nazwy', 'msg' => $nr['error']]); }
    } catch (Throwable $ex) {
        $log('nazwy z notatek: ' . $ex->getMessage());
        ev_log('err', ['task' => 'nazwy z notatek', 'msg' => $ex->getMessage()]);
    }
}

// nazwy pozycji gazetek: model proponuje poprawną polszczyznę, drugi ocenia
if (!$localOnly && !$pruneOnly && !$imagesOnly) {
    try {
        $lr = lfn_run(100);
        if ($lr['applied'] || $lr['review']) $log("nazwy z gazetek (model): poprawione {$lr['applied']}, do sprawdzenia {$lr['review']}");
        if ($lr['error']) { $log('nazwy z gazetek (model): ' . $lr['error']); ev_log('err', ['task' => 'nazwy z gazetek', 'msg' => $lr['error']]); }
    } catch (Throwable $ex) {
        $log('nazwy z gazetek (model): ' . $ex->getMessage());
        ev_log('err', ['task' => 'nazwy z gazetek', 'msg' => $ex->getMessage()]);
    }
}

// nazwy poprawione w tym przebiegu od razu do Todoist
if (!$localOnly && !$pruneOnly && !$imagesOnly) {
    try { lfn_list_push(); } catch (Throwable $ex) { $log('lista zakupów: ' . $ex->getMessage()); }
}

// duplikaty w „notatki iPhone”: raz na dobę model grupuje podobne pozycje, drugi ocenia
if (!$localOnly && !$pruneOnly && !$imagesOnly) {
    try {
        require_once __DIR__ . '/lib16.php';
        $mr = merge_run(90);
        if ($mr['merged'] || $mr['proposed']) $log("duplikaty z notatek: połączone {$mr['merged']}, do sprawdzenia {$mr['proposed']}");
        if ($mr['error']) $log('duplikaty z notatek: ' . $mr['error']);
    } catch (Throwable $ex) {
        $log('duplikaty z notatek: ' . $ex->getMessage());
    }
}

// brakujące zdjęcia: wyszukiwarka obrazów i darmowy model (najwyżej raz na godzinę)
if (!$localOnly && !$pruneOnly) {
    try {
        require_once __DIR__ . '/lib14.php';
        $ir = imgai_run(150, $imagesOnly, $log);
        if ($ir['found']) $log("zdjęcia AI: znaleziono {$ir['found']} z {$ir['tried']}");
        if ($ir['error']) { $log('zdjęcia AI: ' . $ir['error']); ev_log('err', ['task' => 'zdjęcia', 'msg' => $ir['error']]); }
    } catch (Throwable $ex) {
        $log('zdjęcia AI: ' . $ex->getMessage());
        ev_log('err', ['task' => 'zdjęcia AI', 'msg' => $ex->getMessage()]);
    }
}

$pr = prune_extras();
if (array_sum($pr) > 0) $log("usunięto: gazetek {$pr['leaflets']}, ofert produktów {$pr['offers']}, trafień {$pr['hits']}");

foreach (glob(__DIR__ . '/inbox/*.json') ?: [] as $f) {
    if (filemtime($f) < time() - (retention_days() + 2) * 86400) @unlink($f);
}

// 5. migawka feedu w GitHub (tylko gdy w panelu zapisano token)
if (!$localOnly && !$pruneOnly && !$imagesOnly && snap_settings()['token'] !== '') {
    try {
        $r = snap_push();
        if ($r['pushed'] || !$r['ok']) $log('migawka feedu: ' . $r['msg']);
    } catch (Throwable $ex) {
        $log('migawka feedu: ' . $ex->getMessage());
    }
}

// YouTube: szukanie filmów, selekcja i analiza (tylko gdy włączone w zakładce YouTube)
if (!$localOnly && !$pruneOnly && !$imagesOnly && is_file(__DIR__ . '/lib29.php')) {
    try {
        require_once __DIR__ . '/lib29.php';
        $yr = yt_run(240);
        if ($yr['found'] || $yr['analyzed'] || $yr['links']) $log("youtube: znalezione {$yr['found']}, przeanalizowane {$yr['analyzed']}, linki {$yr['links']}");
        if ($yr['err'] !== '') { $log('youtube: ' . $yr['err']); ev_log('err', ['task' => 'youtube', 'msg' => $yr['err']]); }
    } catch (Throwable $ex) {
        $log('youtube: ' . $ex->getMessage());
        ev_log('err', ['task' => 'youtube', 'msg' => $ex->getMessage()]);
    }
}

// newsletter z filmów YouTube, raz dziennie o ustawionej godzinie
if (!$localOnly && !$pruneOnly && !$imagesOnly && is_file(__DIR__ . '/lib30.php')) {
    try {
        require_once __DIR__ . '/lib30.php';
        if (($nl = yt_news_run()) !== null) $log('newsletter YouTube: ' . $nl['msg']);
    } catch (Throwable $ex) {
        $log('newsletter YouTube: ' . $ex->getMessage());
        ev_log('err', ['task' => 'youtube', 'msg' => $ex->getMessage()]);
    }
}

// 6. raporty e-mail: trzy w ciągu dnia i wieczorem raport dnia
if (!$localOnly && !$pruneOnly && !$imagesOnly) {
    try {
        require_once __DIR__ . '/lib27.php';
        if (gaz_settings()['key'] !== '' && things_pending(things_all()['items'])) {
            $tr = things_enrich(60);
            $log("moje rzeczy: opisane {$tr['done']}, czeka {$tr['left']}" . ($tr['err'] !== '' ? ', ' . $tr['err'] : ''));
        }
    } catch (Throwable $e) { error_log('okazje moje rzeczy: ' . $e->getMessage()); }

    try {
        require_once __DIR__ . '/lib15.php';
        if (($nr = rep_run()) > 0) $log("raporty e-mail: wysłane $nr");
    } catch (Throwable $ex) {
        $log('raporty e-mail: ' . $ex->getMessage());
    }
}
