<?php
declare(strict_types=1);
if (!defined('OKZ')) { http_response_code(403); exit; }
require_once __DIR__ . '/lib11.php';

// Etap 3: propozycje rodzin. Model tylko opisuje towar (data/groups-class.json, raz na nazwę),
// o przypisaniu decyduje kod (family_key). Tryb próbny: nic nie łączy się bez zatwierdzenia.

const CLS_BATCH = 12;
const CLS_MODELS = [['meta/muse-ember-1.1:free', 'low'], ['nvidia/nemotron-3.5-super-vl:free', 'off']];
const CLS_REQUESTS_MAX = 10;   // paczek w jednym przebiegu
const CLS_TRIES_MAX = 3;
const CLS_CACHE_MAX = 6000;

/** Tekst bez polskich znaków, ze spacjami na brzegach. */
function fam_text(string $s): string {
    return ' ' . str_replace('-', ' ', slug($s)) . ' ';
}

function fam_fat(string $name, array $r): ?string {
    $src = $name . ' ' . implode(' ', array_filter((array)($r['cechy'] ?? []), 'is_string'));
    if (!preg_match('/(\d{1,2}(?:[.,]\d)?)\s*%/u', $src, $m)) return null;
    return str_replace('.', ',', (string)(float)str_replace(',', '.', $m[1]));
}

/**
 * Rodzina, do której należy pozycja, albo null (zostaje sama). Zasady Michała mają pierwszeństwo przed opisem modelu.
 * @param array{name:string,brand?:string} $item
 * @return ?array{key:string,name:string,per:bool}
 */
function family_key(array $item, array $r): ?array {
    $name = (string)$item['name'];
    $n = fam_text($name);
    $typ = fam_text((string)($r['typ'] ?? ''));
    $set = !empty($r['zestaw']) || str_contains($n, ' lub ');
    $has = fn(string $re) => (bool)preg_match($re, $n);
    $is = fn(string $re) => (bool)preg_match($re, $typ);
    $fam = fn(string $key, string $label, bool $per = false) => ['key' => $key, 'name' => $label, 'per' => $per];

    // mleko: procent tłuszczu i UHT albo świeże, marka bez znaczenia
    if ($is('/^ mleko /') || $has('/(^| )mleko /')) {
        if (!$set && !$has('/ (proszku|zageszczone|skondensowane|kokosowe|sojowe|owsiane|migdalowe|ryzowe|roslinne|czekoladowe|smakowe|modyfikowane|nastepne|poczatkowe|ptasie|do ciala) /') && !$has('/czekolad|mleczko|jogurt|kefir|ser |deser/')) {
            $fat = fam_fat($name, $r);
            $cechy = fam_text(implode(' ', array_filter((array)($r['cechy'] ?? []), 'is_string')));
            $kind = str_contains($n . $cechy, ' uht ') ? 'UHT' : (preg_match('/ (swieze|swiezy|pasteryzowane|mikrofiltrowane) /', $n . $cechy) ? 'świeże' : null);
            if ($fat === null || $kind === null) return null;
            $extra = ($has('/ (bez laktozy|bezlaktozowe) /') || str_contains($cechy, ' bez laktozy ') ? ' bez laktozy' : '')
                . ($has('/ kozie /') ? ' kozie' : '') . ($has('/ (bio|eko|ekologiczne) /') ? ' bio' : '');
            return $fam("mleko|$fat|$kind|" . slug($extra), "Mleko $kind $fat%$extra");
        }
    }
    // masło 82% (w tym "ekstra"): jedna rodzina dla wszystkich marek
    if ($has('/ maslo /') && !$set && !$has('/ (klarowane|orzechowe|czosnkowe|ziolowe|kakaowe|shea|roslinne|miks|mix|margaryna|arachidowe|migdalowe|ciala) /')) {
        $fat = fam_fat($name, $r);
        if ($fat === '82' || ($fat === null && $has('/ (ekstra|extra) /'))) return $fam('maslo|82', 'Masło 82%');
    }
    // mięso mielone: tylko pochodzenie
    if (($has('/ mielon/') && ($has('/ mieso /') || $has('/ mielone z /') || $is('/mielone/'))) && !$set && !$has('/ (kawa|pieprz|kotlet|kotlety|pulpety|klopsiki|cynamon|papryka|siemie) /')) {
        $pork = $has('/wieprz/'); $beef = $has('/wolow/'); $poultry = $has('/drobi|indyk|indycz|kurczak|kurze/');
        $o = $pork && $beef ? 'wieprzowo-wołowe' : ($poultry ? ($pork || $beef ? null : 'drobiowe') : ($beef ? 'wołowe' : ($pork || $has('/ (lopatki|szynki|karkowki) /') ? 'wieprzowe' : null)));
        return $o === null ? null : $fam('mielone|' . slug($o), "Mięso mielone $o", true);
    }
    // cebula luzem i "cebula" to cebula żółta
    if ($is('/^ cebula /') && !$set && !$has('/ (czerwona|biala|dymka|szalotka|cukrowa|prazona|marynowana|suszona) /')
        && ($has('/ cebula (zolta |luz |luzem )/') || preg_match('/^ (polska )?cebula (\d[\d ]*(kg|g) |zolta )?$/', $n) || $has('/ cebula zolta /'))) {
        $bio = $has('/ (bio|eko|ekologiczna) /');
        return $fam('cebula|zolta' . ($bio ? '|bio' : ''), 'Cebula żółta' . ($bio ? ' bio' : ''), true);
    }
    // pomarańcze (deserowe i zwykłe, luzem i w siatce)
    if ($is('/^ pomarancz/') && !$set && !$has('/ (sok|napoj|suszona|suszone|syrop|dzem|galaretka) /') && ($r['postac'] ?? '') !== 'suszony') {
        $bio = preg_match('/(^| |-)(bio|eko|ekologiczne) /', $n) || str_contains($typ . fam_text(implode(' ', array_filter((array)($r['cechy'] ?? []), 'is_string'))), ' bio ');
        return $fam('pomarancza' . ($bio ? '|bio' : ''), 'Pomarańcze' . ($bio ? ' bio' : ''), true);
    }

    // pozostałe: według opisu modelu; dla owoców, warzyw i surowego mięsa marka nie ma znaczenia
    $cat = (string)($r['kategoria'] ?? '');
    $fresh = in_array($r['postac'] ?? '', ['', 'swiezy'], true);
    $veg = $cat === 'warzywa_owoce' && $fresh;
    if ($veg || ($cat === 'mieso_ryby' && $fresh)) $r['marka_istotna'] = false;
    if ($set) return null;
    // rzeczy przemysłowe i zabawki: warianty to zwykle inne towary, rodzin nie proponujemy
    if (in_array($cat, ['przemyslowe', 'inne'], true) || ($cat === 'dla_dzieci' && !$is('/pieluch|chusteczk|mleko|kaszk|deser|obiad|sok/'))) return null;
    $key = classify_key($r);
    if ($key === null) return null;
    $parts = [(string)$r['typ'], (string)($r['odmiana'] ?? ''), ...array_filter((array)($r['cechy'] ?? []), 'is_string')];
    if (($r['marka_istotna'] ?? true) !== false && !empty($r['marka'])) $parts[] = (string)$r['marka'];
    $label = trim((string)preg_replace('/\s+/u', ' ', implode(' ', $parts)));
    return $fam($key, mb_strtoupper(mb_substr($label, 0, 1)) . mb_substr($label, 1), $veg);
}

/* ---------- opisy od modelu ---------- */

function class_cache(): array {
    $d = jread('groups-class', []);
    return is_array($d) ? $d : [];
}

/** Aktualne pozycje bez opisu; najpierw te, po których rodziny są najbardziej prawdopodobne. */
function class_todo(array $current, array $cache): array {
    $todo = [];
    foreach ($current as $k => $c) {
        $e = $cache[(string)$k] ?? null;
        if ($e === null || (($e['r'] ?? null) === null && ($e['tries'] ?? 0) < CLS_TRIES_MAX)) $todo[] = $c;
    }
    $prio = fn(array $c) => preg_match('/borowk|brokul|awokado|banan|pomidor|pomarancz|mandary|jablk|ziemniak|cebul|ogor|papryk|winogr|mleko|maslo|mielon|filet|jogurt|smietan|twarog| ser /', fam_text($c['name'])) ? 0 : 1;
    usort($todo, fn($a, $b) => ($prio($a) <=> $prio($b)) ?: strcmp(fam_text($a['name']), fam_text($b['name'])));
    return $todo;
}

/** Jedna paczka. @return array{0:?array,1:string,2:bool} [opisy, model lub błąd, czy przerwać przebieg] */
function class_ask(array $chunk, string $key, int $timeout, ?callable $onModel = null): array {
    $errors = [];
    foreach (or_plan(CLS_MODELS) as [$model, $reasoning]) {
        if ($onModel) $onModel($model);
        $req = ['model' => $model, 'temperature' => 0, 'max_tokens' => 16000, 'messages' => [['role' => 'user', 'content' => classify_prompt($chunk)]],
            ] + ($reasoning === '' ? [] : ['reasoning' => $reasoning === 'off' ? ['enabled' => false] : ['effort' => $reasoning]]);
        [$code, $j] = gaz_post('/chat/completions', $key, $req, $timeout);
        $msg = mb_substr((string)($j['error']['message'] ?? ''), 0, 150);
        if ($code === 200 && isset($j['error'])) $code = (int)($j['error']['code'] ?? 500);
        if ($code === 401) return [null, 'OpenRouter odrzucił klucz (401).', true];
        if ($code === 402) return [null, 'Brak środków albo wyczerpany limit klucza (402).', true];
        if ($code === 429 && str_contains($msg . (string)($j['error']['metadata']['raw'] ?? ''), 'per-day')) return [null, 'Wyczerpany dzienny limit darmowych modeli.', true];
        if ($code !== 200) { or_mark_dead($model, $code, $msg); $errors[] = "$model: " . ($code === 0 ? 'brak odpowiedzi' : "HTTP $code $msg"); continue; }
        $r = classify_parse((string)($j['choices'][0]['message']['content'] ?? ''), count($chunk));
        if (!$r) { $errors[] = "$model: odpowiedź bez poprawnego JSON"; continue; }
        return [$r, $model, false];
    }
    return [null, mb_substr(implode(' | ', $errors), 0, 300), false];
}

function class_save(array $chunk, array $r, string $model): void {
    locked(function () use ($chunk, $r, $model) {
        $cache = class_cache();
        foreach (array_values($chunk) as $i => $c) {
            $k = (string)$c['key'];
            $cache[$k] = ['r' => $r[$i] ?? null, 'model' => $model, 'at' => date('Y-m-d'), 'tries' => ($cache[$k]['tries'] ?? 0) + 1];
        }
        if (count($cache) > CLS_CACHE_MAX) $cache = array_slice($cache, -CLS_CACHE_MAX, null, true);
        jwrite('groups-class', $cache);
    });
}

/* ---------- propozycje ---------- */

/** Klucz rodziny istniejącej grupy: zapamiętany albo najczęstszy wśród jej nazw. */
function group_ckey(array $g, array $cache): ?string {
    if (!empty($g['ckey'])) return (string)$g['ckey'];
    $count = [];
    foreach ($g['members'] ?? [] as $k => $m) {
        $r = $cache[(string)$k]['r'] ?? null;
        $f = $r ? family_key($m, $r) : null;
        if ($f) $count[$f['key']] = ($count[$f['key']] ?? 0) + 1;
    }
    arsort($count);
    return $count ? (string)array_key_first($count) : null;
}

/** Oferty (nazwa#ilość) każdej aktualnej pozycji: klucz => [ilość => [sklep, cena]]. */
function class_offers(): array {
    $today = date('Y-m-d');
    $out = [];
    foreach (leaflets_db()['leaflets'] as $l) {
        if (!v3_current($l['valid_to'] ?? null, $today)) continue;
        foreach ($l['items'] ?? [] as $it) {
            if (!v3_current($it['valid_to'] ?? ($l['valid_to'] ?? null), $today)) continue;
            $k = group_key($it);
            if ($k !== '') $out[$k][qty_sig($it)] = ['shop' => (string)($l['shop'] ?? ''), 'price' => (string)($it['price'] ?? ''), 'name' => (string)$it['name']];
        }
    }
    return $out;
}

/**
 * Porównuje opisy z grupami: nowe pozycje dla istniejących rodzin i propozycje nowych.
 * @return array{join:array<string,list<array>>,new:array<string,array>}
 */
function family_proposals(array $db, array $current, array $cache): array {
    $index = group_index($db);
    $byKey = [];
    foreach ($db['groups'] as $gid => $g) {
        $ck = group_ckey($g, $cache);
        if ($ck !== null) $byKey[$ck] ??= (string)$gid;
    }
    $join = []; $new = [];
    foreach ($current as $k => $item) {
        $k = (string)$k;
        $r = $cache[$k]['r'] ?? null;
        if (isset($index[$k]) || !$r) continue;
        $f = family_key($item, $r);
        if (!$f) continue;
        $entry = $item + ['model' => (string)($cache[$k]['model'] ?? '')];
        if (isset($byKey[$f['key']])) {
            $gid = $byKey[$f['key']];
            $g = $db['groups'][$gid];
            if (!isset($g['pending'][$k]) && !in_array($k, $g['rejected'] ?? [], true)) $join[$gid][] = $entry;
        } elseif (empty($db['dismissed'][$f['key']])) {
            $new[$f['key']] ??= $f + ['items' => []];
            $new[$f['key']]['items'][$k] = $entry;
        }
    }
    // rodzina ma sens od dwóch różnych ofert (różne nazwy albo gramatury)
    $offers = class_offers();
    $new = array_filter($new, fn($p) => array_sum(array_map(fn($k) => count($offers[(string)$k] ?? []), array_keys($p['items']))) >= 2);
    return ['join' => $join, 'new' => $new];
}

/** Dopisuje nowe pozycje do „do sprawdzenia” w istniejących rodzinach. @return int ile */
function family_join(): int {
    return (int)locked(function () {
        $db = groups_db();
        $join = family_proposals($db, group_current_items(), class_cache())['join'];
        $n = 0;
        foreach ($join as $gid => $items) {
            foreach ($items as $c) {
                if (count($db['groups'][$gid]['pending'] ?? []) >= GRP_MEMBERS_MAX) break;
                $db['groups'][$gid]['pending'][(string)$c['key']] = group_member($c, 'ai', ['model' => $c['model'], 'reason' => 'ta sama cecha produktu']);
                $n++;
            }
        }
        if ($n) groups_write($db);
        return $n;
    });
}

/** Lista propozycji dla strony. */
function proposals_report(array $db, array $current): array {
    $new = family_proposals($db, $current, class_cache())['new'];
    $offers = class_offers();
    $out = [];
    foreach ($new as $key => $p) {
        $items = [];
        foreach ($p['items'] as $k => $c) {
            $of = [];
            foreach ($offers[(string)$k] ?? [] as $sig => $o) $of[] = ['label' => qty_label((string)$sig), 'shop' => $o['shop'], 'price' => $o['price']];
            $items[] = ['key' => (string)$k, 'name' => $c['name'], 'offers' => $of];
        }
        $out[] = ['id' => md5((string)$key), 'name' => $p['name'], 'per' => $p['per'], 'items' => $items];
    }
    usort($out, fn($a, $b) => (count($b['items']) <=> count($a['items'])) ?: strcoll($a['name'], $b['name']));
    return $out;
}

/**
 * accept: tworzy rodzinę z zaznaczonych nazw; reject: nie proponuj więcej.
 * @return array{ok?:true,err?:string,code?:int}
 */
function proposal_action(string $id, string $action, array $keys = [], ?string $name = null): array {
    return locked(function () use ($id, $action, $keys, $name) {
        $db = groups_db();
        $current = group_current_items();
        foreach (family_proposals($db, $current, class_cache())['new'] as $ck => $p) {
            if (md5((string)$ck) !== $id) continue;
            if ($action === 'reject') { $db['dismissed'][(string)$ck] = true; groups_write($db); return ['ok' => true]; }
            $all = array_map('strval', array_keys($p['items']));
            $pick = array_values(array_intersect($all, array_map('strval', $keys)));
            if (!$pick) return ['err' => 'Zaznacz co najmniej jedną nazwę.', 'code' => 400];
            if (count($db['groups']) >= GRP_LIMIT) return ['err' => 'Limit ' . GRP_LIMIT . ' połączonych produktów.', 'code' => 409];
            $gid = v3_new_id('g', array_map('strval', array_keys($db['groups'])));
            $g = ['name' => group_family_name(v3_str($name, 160) ?? $p['name']), 'auto' => true, 'per' => $p['per'], 'ckey' => (string)$ck,
                'created' => date('c'), 'members' => [], 'pending' => [], 'rejected' => array_values(array_diff($all, $pick)), 'seen' => []];
            foreach (array_slice($pick, 0, GRP_MEMBERS_MAX) as $k) {
                $c = $p['items'][$k];
                $g['members'][$k] = ['checked' => true] + group_member($c, 'ai', ['model' => $c['model'], 'reason' => 'propozycja zatwierdzona']);
                $g['members'][$k]['checked'] = true;
            }
            $db['groups'][$gid] = $g;
            groups_write($db);
            return ['ok' => true, 'id' => $gid];
        }
        return ['err' => 'Ta propozycja jest już nieaktualna. Odśwież listę.', 'code' => 409];
    });
}
