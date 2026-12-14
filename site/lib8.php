<?php
declare(strict_types=1);
if (!defined('OKZ')) { http_response_code(403); exit; }

// Historia cen ofert z zakładki Oferty i wykrywanie powrotów produktu.
//
// data/ohist-RRRR-MM.json (miesiąc wystąpienia), nigdy nie kasowane. Rekord = adres + cena,
// z listą dni, w których oferta w tej cenie się pojawiła.
//
// Ten sam produkt: ten sam adres i zbliżona nazwa, albo inny adres, identyczne liczby, oznaczenia
// i warianty modelu w nazwie oraz co najmniej 60% wspólnych słów. Sprzęt używany nie jest porównywany z nowym.

const HIST_LOOKBACK_DAYS = 365;
const HIST_EPISODE_GAP = 3;   // przerwa do 3 dni to wciąż to samo wystąpienie
const HIST_TOLERANCE = 0.02;  // różnica do 2% to ta sama cena
const HIST_LIST_MAX = 6;

/** Cena w złotych do historii; "od ..." i waluty obce pomijamy. */
function hist_price(array $o): ?float {
    $text = (string)($o['price'] ?? '');
    if (preg_match('/^\s*od\b|€|\$|£|\b(eur|usd|gbp)\b/iu', $text)) return null;
    $p = $o['price_num'] ?? null;
    return is_numeric($p) && $p > 0 ? (float)$p : null;
}

/** @return array{all:list<string>,sig:string,used:bool} słowa nazwy, liczby i oznaczenia modelu, stan */
function hist_tokens(string $title): array {
    static $memo = [];
    if (isset($memo[$title])) return $memo[$title];
    static $stop = null;
    $stop ??= array_flip(['za', 'z', 'ze', 'w', 'we', 'na', 'do', 'i', 'oraz', 'lub', 'dla', 'od', 'po', 'przy', 'zl', 'pln',
        'promocja', 'promocji', 'okazja', 'taniej', 'cena', 'cenie', 'kod', 'kodem', 'rabat', 'darmowa', 'dostawa', 'nowy', 'nowa', 'nowe']);
    $t = mb_strtolower($title, 'UTF-8');
    $t = strtr($t, ['ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z']);
    $used = (bool)preg_match('/uzywan|poleasing|odnowion|refurb|powystawow|outlet/', $t);
    $t = (string)preg_replace('/\d+(?:[ .,]\d+)*\s*(?:zl|pln)\b|-\s*\d+\s*%/', ' ', $t);
    $t = (string)preg_replace('/(?<=\d)[.,](?=\d)/', 'p', $t);
    $t = (string)preg_replace('/(\d)\s+(gb|tb|mb|mah|wh|w|cali|cal|mm|cm|m|hz|ghz|ml|l|kg|g|szt)\b/', '$1$2', $t);
    $all = []; $num = [];
    foreach (preg_split('/[^a-z0-9]+/', $t) ?: [] as $w) {
        if ($w === '' || isset($stop[$w])) continue;
        $all[$w] = true;
        if (preg_match('/\d/', $w)) $num[$w] = true;
    }
    $all = array_map('strval', array_keys($all));
    $num = array_map('strval', array_keys($num));
    sort($num, SORT_STRING);
    // warianty modelu muszą się zgadzać: "Pro" to nie "Pro Max", "TKL" to nie pełna klawiatura
    $var = array_values(array_intersect(['air', 'fe', 'lite', 'max', 'mini', 'plus', 'pro', 'se', 'tkl', 'ultra', 'xl'], $all));
    return $memo[$title] = ['all' => $all, 'sig' => implode(' ', $num) . '|' . implode(' ', $var), 'used' => $used];
}

function hist_similarity(array $a, array $b): float {
    $common = count(array_intersect($a['all'], $b['all']));
    $union = count($a['all']) + count($b['all']) - $common;
    return $union ? $common / $union : 0.0;
}

/**
 * Dopisuje oferty widziane danego dnia. Wywoływać pod locked().
 * @return int liczba nowych wpisów (oferta, cena, dzień)
 */
function hist_put(array $offers, string $day): int {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) return 0;
    $name = 'ohist-' . substr($day, 0, 7);
    $cur = jread($name, null);
    if ($cur === null) {
        // uszkodzony plik czyta się jako brak: nie nadpisujemy go, żeby nie stracić historii
        $file = data_dir() . "/$name.json";
        if (is_file($file) && filesize($file) > 2) throw new RuntimeException("Uszkodzona historia $name.json");
        $cur = [];
    }
    $added = 0;
    foreach ($offers as $o) {
        $p = hist_price($o);
        $url = (string)($o['url'] ?? '');
        if ($p === null || $url === '') continue;
        $id = oid($url);
        $key = $id . ':' . (int)round($p * 100);
        $rec = $cur[$key] ?? ['id' => $id, 'p' => $p, 'days' => []];
        if (in_array($day, $rec['days'], true)) continue;
        $rec['days'][] = $day;
        sort($rec['days'], SORT_STRING);
        foreach (['title', 'url', 'shop', 'category', 'price', 'confidence'] as $k) {
            if (($o[$k] ?? null) !== null) $rec[$k] = $o[$k];
        }
        $cur[$key] = $rec;
        $added++;
    }
    if ($added) jwrite($name, $cur);
    return $added;
}

/** Wszystkie rekordy z ostatniego roku. */
function hist_records(): array {
    $floor = date('Y-m', time() - HIST_LOOKBACK_DAYS * 86400);
    $out = [];
    foreach (glob(data_dir() . '/ohist-*.json') ?: [] as $f) {
        if (!preg_match('/ohist-(\d{4}-\d{2})\.json$/', $f, $m) || $m[1] < $floor) continue;
        foreach (jread('ohist-' . $m[1], []) as $r) $out[] = $r;
    }
    return $out;
}

/**
 * Dokłada do ofert pole 'hist', gdy ten produkt był już wcześniej:
 * state: best (teraz taniej niż kiedykolwiek), same (jak najtaniej), worse (bywało taniej).
 * @param array<int,array> $offers
 * @param list<string> $hide kategorie, których historii nie wolno pokazać
 */
function hist_annotate(array $offers, array $hide = []): array {
    $byId = []; $bySig = [];
    foreach (hist_records() as $r) {
        if (in_array($r['category'] ?? '', $hide, true)) continue;
        $r['tok'] = hist_tokens((string)($r['title'] ?? ''));
        $byId[$r['id']][] = $r;
        $bySig[$r['tok']['sig']][] = $r;
    }
    foreach ($offers as $i => $o) {
        $p = hist_price($o);
        if ($p === null) continue;
        $id = (string)($o['id'] ?? oid((string)($o['url'] ?? '')));
        $tok = hist_tokens((string)($o['title'] ?? ''));
        $seen = substr((string)($o['last_seen'] ?? date('c')), 0, 10);

        // początek bieżącego wystąpienia: cofamy się po dniach tej samej oferty w tej samej cenie
        $days = [];
        foreach ($byId[$id] ?? [] as $r) if (abs($r['p'] - $p) <= $p * HIST_TOLERANCE) $days = array_merge($days, $r['days']);
        rsort($days, SORT_STRING);
        $start = $seen;
        foreach ($days as $d) {
            if ($d >= $start) continue;
            if (strtotime($start) - strtotime($d) > HIST_EPISODE_GAP * 86400 + 3600) break;
            $start = $d;
        }

        $cands = [];
        foreach ($byId[$id] ?? [] as $r) if (hist_similarity($tok, $r['tok']) >= 0.3) $cands[] = [$r, true];
        foreach ($bySig[$tok['sig']] ?? [] as $r) {
            if ($r['id'] === $id || $r['tok']['used'] !== $tok['used']) continue;
            if (count(array_intersect($tok['all'], $r['tok']['all'])) < 2 || hist_similarity($tok, $r['tok']) < 0.6) continue;
            $cands[] = [$r, false];
        }

        $prior = [];
        foreach ($cands as [$r, $exact]) {
            if (($r['confidence'] ?? '') === 'low') continue;
            $before = array_values(array_filter($r['days'], fn($d) => $d < $start));
            if (!$before) continue;
            $prior[] = ['day' => end($before), 'p' => (float)$r['p'], 'price' => $r['price'] ?? null, 'shop' => $r['shop'] ?? null,
                        'title' => $r['title'] ?? '', 'url' => $r['url'] ?? '', 'exact' => $exact];
        }
        if (!$prior) continue;
        usort($prior, fn($a, $b) => ($a['p'] <=> $b['p']) ?: strcmp($b['day'], $a['day']));
        $min = $prior[0]['p'];
        $state = $p < $min * (1 - HIST_TOLERANCE) ? 'best' : ($p <= $min * (1 + HIST_TOLERANCE) ? 'same' : 'worse');
        $last = max(array_column($prior, 'day'));
        usort($prior, fn($a, $b) => strcmp($b['day'], $a['day']));
        $offers[$i]['hist'] = [
            'state' => $state, 'min' => $min, 'diff' => round($p - $min, 2), 'last' => $last, 'n' => count($prior),
            'list' => array_slice($prior, 0, HIST_LIST_MAX),
        ];
    }
    return $offers;
}

/** Zapisuje partię (plik z inbox/) do historii, bez dodawania jej do ofert. */
function hist_put_batch(array $batch): int {
    $ts = isset($batch['run']) ? strtotime((string)$batch['run']) : false;
    if ($ts === false) return 0;
    $cats = categories();
    $offers = [];
    foreach (($batch['offers'] ?? []) as $o) {
        if (is_array($o) && ($n = norm_offer($o, $cats))) $offers[] = $n;
    }
    return (int)locked(fn() => hist_put($offers, date('Y-m-d', $ts)));
}

/**
 * Jednorazowe uzupełnienie historii po wdrożeniu: wszystkie partie z GitHub i inbox/, także starsze niż 14 dni.
 * Gdy którejś nie da się pobrać, próbuje ponownie przy następnym uruchomieniu.
 */
function hist_backfill(?callable $log = null): void {
    if (jread('ohist_backfill', null) !== null) return;
    $added = 0; $ok = true;
    foreach (glob(__DIR__ . '/inbox/*.json') ?: [] as $f) {
        $j = json_decode((string)file_get_contents($f), true);
        if (is_array($j)) $added += hist_put_batch($j);
    }
    $gh = cfg('github_inbox');
    if (is_array($gh) && !empty($gh['repo'])) {
        $api = 'https://api.github.com/repos/' . $gh['repo'] . '/contents/' . trim((string)$gh['path'], '/') . '?ref=' . rawurlencode((string)($gh['ref'] ?? 'main'));
        $raw = http_get($api, 1000000, 15, ['Accept: application/vnd.github+json']);
        $list = $raw ? json_decode($raw, true) : null;
        if (!is_array($list)) $ok = false;
        else foreach ($list as $it) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}-\d{4}\.json$/', (string)($it['name'] ?? ''))) continue;
            $body = http_get((string)($it['download_url'] ?? ''), 2000000);
            $j = $body ? json_decode($body, true) : null;
            if (is_array($j)) $added += hist_put_batch($j); else $ok = false;
        }
    }
    // ulubione sprzed limitu 14 dni też są historią
    foreach (jread('favorites', []) as $f) {
        $day = substr((string)($f['offer']['last_seen'] ?? ''), 0, 10);
        if ($day !== '') $added += (int)locked(fn() => hist_put([$f['offer']], $day));
    }
    if ($ok) jwrite('ohist_backfill', ['done' => date('c')]);
    if ($log) $log("historia cen: uzupełniono $added wpisów" . ($ok ? '' : ', część partii niedostępna, ponowię'));
}

/* ---------- podstrona Archiwum ---------- */

/** Ostatnia cena, skrajne i poprzednia z punktów [dzień, wartość|null, ...] posortowanych rosnąco po dniu. */
function arch_item(array $head, array $pts, bool $higherIsBetter = false): array {
    usort($pts, fn($a, $b) => strcmp($a[0], $b[0]));
    $byDay = [];
    foreach ($pts as $p) {
        if ($p[1] === null) continue;
        $d = $p[0];
        if (!isset($byDay[$d])) $byDay[$d] = $p[1];
        else $byDay[$d] = $higherIsBetter ? max($byDay[$d], $p[1]) : min($byDay[$d], $p[1]);
    }
    $vals = array_values($byDay);
    $n = count($vals);
    return $head + [
        'days' => count(array_unique(array_column($pts, 0))),
        'first' => $pts[0][0], 'last' => $pts[count($pts) - 1][0],
        'cur' => $n ? $vals[$n - 1] : null, 'prev' => $n > 1 ? $vals[$n - 2] : null,
        'min' => $n ? min($vals) : null, 'max' => $n ? max($vals) : null,
        'series' => array_map(null, array_keys($byDay), $vals),
        'pts' => $pts,
    ];
}

/** Produkty z historii ofert: te same zasady łączenia co przy oznaczaniu powrotów, porównanie z pierwszym w grupie. */
function archive_offers(): array {
    $recs = hist_records();
    usort($recs, fn($a, $b) => strcmp($a['days'][0] ?? '', $b['days'][0] ?? '') ?: strcmp($a['id'], $b['id']));
    $groups = []; $byId = []; $bySig = [];
    foreach ($recs as $r) {
        $tok = hist_tokens((string)($r['title'] ?? ''));
        $g = null;
        foreach ($byId[$r['id']] ?? [] as $i) if (hist_similarity($tok, $groups[$i]['tok']) >= 0.3) { $g = $i; break; }
        if ($g === null) foreach ($bySig[$tok['sig']] ?? [] as $i) {
            $t = $groups[$i]['tok'];
            if ($t['used'] !== $tok['used'] || count(array_intersect($tok['all'], $t['all'])) < 2 || hist_similarity($tok, $t) < 0.6) continue;
            $g = $i; break;
        }
        if ($g === null) { $g = count($groups); $groups[] = ['tok' => $tok, 'recs' => []]; $bySig[$tok['sig']][] = $g; }
        if (!in_array($g, $byId[$r['id']] ?? [], true)) $byId[$r['id']][] = $g;
        $groups[$g]['recs'][] = $r;
    }
    $out = [];
    foreach ($groups as $g) {
        $pts = []; $shops = []; $latest = null;
        foreach ($g['recs'] as $r) {
            $low = ($r['confidence'] ?? '') === 'low';
            if (!empty($r['shop'])) $shops[(string)$r['shop']] = true;
            foreach ($r['days'] as $d) {
                // niepewne ceny są widoczne na liście wpisów, ale nie liczą się do minimum i wykresu
                $pts[] = [$d, $low ? null : (float)$r['p'], $r['shop'] ?? null, ($r['price'] ?? '') . ($low ? ' (niepewna)' : ''), $r['url'] ?? '', $r['title'] ?? ''];
            }
            if ($latest === null || end($r['days']) >= end($latest['days'])) $latest = $r;
        }
        $out[] = arch_item(['name' => $latest['title'] ?? '', 'group' => $latest['category'] ?? 'inne', 'shops' => array_keys($shops), 'unit' => 'zł'], $pts);
    }
    return $out;
}

/** Produkty z archiwum gazetek: ta sama nazwa i gramatura. Dzień = początek promocji. */
function archive_leaflets(): array {
    require_once __DIR__ . '/lib3.php';
    $groups = [];
    $merged = groups_db();
    $index = group_index($merged);
    $variants = [];
    foreach (arch_months() as $month) {
        foreach (jread("arch-$month", []) as $r) {
            $f = item_features($r);
            $pct = $f['u'] === 'pct';
            $place = group_place($merged, $index, $r);
            if ($place && $place['warn']) continue; // podejrzana ilość nie wchodzi do historii
            $gid = $place['gid'] ?? null;
            $var = '';
            if ($place) {
                $f = group_value($r, $place);
                // jeden szereg na wariant; różnice do 2% to ten sam wariant
                $var = $place['per'] ? '*' : $place['var'];
                foreach ($variants[$gid] ?? [] as $known) if (qty_same($known, $var)) { $var = $known; break; }
                $variants[$gid][$var] = $var;
            }
            // w grupie porównujemy ceny za jednostkę, bo gramatury się różnią
            $val = $pct || $gid !== null ? $f['val'] : effective_price($r);
            $key = $gid !== null ? 'g|' . $gid . '|' . $var . '|' . $f['u']
                : $f['u'] . '|' . ($f['tk'] !== '' ? $f['tk'] : slug((string)($r['name'] ?? ''))) . '|' . ($f['q'] === null ? '' : round($f['q'], 3));
            $groups[$key]['pct'] = $pct;
            $groups[$key]['name'] = $gid !== null ? $merged['groups'][$gid]['name'] . ($var === '*' ? '' : ' · ' . qty_label((string)$var)) . ' (połączony, zł/' . $f['u'] . ')' : ($r['name'] ?? '');
            if (!empty($r['shop'])) $groups[$key]['shops'][(string)$r['shop']] = true;
            $text = trim(implode(' · ', array_filter([(string)($r['price'] ?? ''), (string)($r['deal'] ?? '')], fn($s) => $s !== '')));
            $unit = (!$pct && $gid === null && $f['q'] !== null && $f['val'] !== null) ? fmt_val((float)$f['val'], $f['u']) : '';
            $groups[$key]['pts'][] = [(string)$r['from'], $val === null ? null : round((float)$val, 2), $r['shop'] ?? null, $text, '',
                ($r['name'] ?? '') . ($unit !== '' ? " ($unit)" : ''), (string)($r['to'] ?? '')];
        }
    }
    $out = [];
    foreach ($groups as $g) {
        $shops = array_keys($g['shops'] ?? []);
        $out[] = arch_item(['name' => $g['name'], 'group' => $shops[0] ?? 'sklep', 'shops' => $shops, 'unit' => $g['pct'] ? '%' : 'zł'], $g['pts'], $g['pct']);
    }
    return $out;
}

function archive_view(string $src): array {
    if ($src === 'leaflets') return ['src' => 'leaflets', 'items' => archive_leaflets(), 'groups' => new stdClass()];
    $names = [];
    foreach (categories() as $c) $names[$c['key']] = $c['name'];
    $names['inne'] ??= 'Inne';
    return ['src' => 'offers', 'items' => archive_offers(), 'groups' => (object)$names];
}
