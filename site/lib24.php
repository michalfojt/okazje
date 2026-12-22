<?php
declare(strict_types=1);
if (!defined('OKZ')) { http_response_code(403); exit; }

// Profil zakupowy i „Warto dodać do listy” na ekranie „Dziś”. Bez modelu AI: liczy z tego, co już jest
// w bazie (produkty z paragonów z liczbą zakupów, lista zakupów, „nie interesuje mnie”).

require_once __DIR__ . '/lib3.php';
require_once __DIR__ . '/lib22.php';

const PROF_STOP = ['swiez', 'natur', 'polsk', 'luzem', 'myt', 'premi', 'mini', 'czerw', 'zielon', 'klas', 'smak', 'duz', 'wybran', 'rozn', 'rodzaj',
    'opak', 'zestaw', 'mix', 'bio', 'extr', 'extra', 'classic', 'origin', 'tradycyjn', 'kupowan', 'produkt', 'wszystk', 'nasz', 'now', 'super', 'xxl', 'luz', 'opa'];
const PROF_MINE_PER_PRODUCT = 2;
const PROF_MINE_MAX = 30;
const PROF_SUGGEST_MAX = 10;
const PROF_SUGGEST_PER_TYPE = 2;
const PROF_MIN_SCORE = 3;

/** Rdzeń słowa bez odmiany: „banany” i „banan”, „borówka” i „borówki”. Tekst po fold_text(). */
function prof_stem(string $w): string {
    if (strlen($w) >= 4) $w = rtrim($w, 'aeiouy');
    return substr($w, 0, 6);
}

/** Słowa rzeczowe nazwy po kolei (bez liczb, jednostek i przymiotników z PROF_STOP). @return array<string,string> rdzeń => słowo */
function prof_words(string $name, string $brand = ''): array {
    $skip = array_flip(array_filter(explode(' ', trim(fold_text($brand)))));
    $out = [];
    foreach (preg_split('/[^\p{L}]+/u', mb_strtolower($name, 'UTF-8')) ?: [] as $word) {
        $f = trim(fold_text($word));
        if (strlen($f) < 3 || isset($skip[$f])) continue;
        $s = prof_stem($f);
        if ($s === '' || in_array($s, PROF_STOP, true) || in_array($f, PROF_STOP, true)) continue;
        $out[$s] ??= $word;
    }
    return $out;
}

function prof_count(array $p): int { return count($p['receipt']['bought'] ?? []); }

/**
 * @return array{types:array<string,array{w:int,label:string}>,brands:array<string,array{w:int,label:string}>,cats:array<string,float>,
 *   products:int,receipts:int,top:list<array{name:string,n:int}>}
 */
function prof_build(array $products, array $listed): array {
    $types = []; $brands = []; $cats = []; $receipts = []; $top = []; $n = 0;
    $cache = class_cache();
    $add = function (string $name, string $keywords, string $brand, int $w) use (&$types, &$brands, &$cats, $cache) {
        // rodzaj towaru to pierwsze słowo nazwy i każdej frazy ze słów kluczowych
        $heads = [];
        foreach (array_merge([$name], explode(',', $keywords)) as $phrase) {
            $words = prof_words($phrase, $brand);
            if ($words) { $s = array_key_first($words); $heads[$s] ??= $words[$s]; }
        }
        foreach ($heads as $s => $word) {
            $types[$s] ??= ['w' => 0, 'label' => $word];
            $types[$s]['w'] += $w;
            // paragony skracają słowa („pomarań”), więc do opisu bierzemy najdłuższy zapis
            if (mb_strlen($word) > mb_strlen($types[$s]['label'])) $types[$s]['label'] = $word;
        }
        if ($brand !== '') { $b = slug($brand); $brands[$b] ??= ['w' => 0, 'label' => $brand]; $brands[$b]['w'] += $w; }
        $cat = list_cat(['name' => $name, 'it' => ['name' => $name, 'brand' => $brand]], $cache);
        if ($cat !== 'inne') $cats[$cat] = ($cats[$cat] ?? 0) + $w;
    };
    foreach ($products as $p) {
        $c = prof_count($p);
        foreach ($p['receipt']['bought'] ?? [] as $r) $receipts[(string)$r] = true;
        if ($c > 0) { $n++; $top[] = ['name' => (string)$p['name'], 'n' => $c]; }
        $add((string)$p['name'], (string)($p['keywords'] ?? ''), (string)($p['brand'] ?? ''), max(1, $c));
    }
    // rzeczy z listy zakupów też mówią, co Cię interesuje
    foreach ($listed as $x) $add((string)($x['name'] ?? ''), '', (string)($x['it']['brand'] ?? ''), 1);
    usort($top, fn($a, $b) => $b['n'] <=> $a['n'] ?: strcmp($a['name'], $b['name']));
    $sum = array_sum($cats) ?: 1;
    foreach ($cats as $k => $v) $cats[$k] = $v / $sum;
    arsort($cats);
    return ['types' => $types, 'brands' => $brands, 'cats' => $cats, 'products' => $n, 'receipts' => count($receipts), 'top' => array_slice($top, 0, 8)];
}

/** Czy promocja spoza Twoich produktów pasuje do profilu. @return ?array{score:float,why:string,type:string} */
function prof_match(array $r, array $prof, array $cache): ?array {
    $v = (int)($r['score']['v'] ?? 0);
    if ($v < PROF_MIN_SCORE) return null;
    $brand = (string)($r['brand'] ?? '');
    $type = null; $typeKey = '';
    foreach (array_slice(prof_words((string)$r['name'], $brand), 0, 2, true) as $s => $w) {
        if (isset($prof['types'][$s]) && (!$type || $prof['types'][$s]['w'] > $type['w'])) { $type = $prof['types'][$s]; $typeKey = (string)$s; }
    }
    $mark = $brand !== '' ? ($prof['brands'][slug($brand)] ?? null) : null;
    if (!$type && (!$mark || $mark['w'] < 2)) return null;
    $cat = list_cat(['name' => (string)$r['name'], 'it' => $r], $cache);
    $share = $prof['cats'][$cat] ?? 0.0;
    // sama marka albo samo słowo to za mało, gdy z tej grupy nic nie kupujesz
    if ($cat !== 'inne' && $share <= 0 && !($type && $mark)) return null;
    $score = ($type ? 1 + log(1 + $type['w'], 2) : 0) + ($mark ? 0.6 * log(1 + $mark['w'], 2) : 0) + 1.5 * $share + $v / 4;
    $why = [];
    if ($type) $why[] = 'kupujesz: ' . $type['label'];
    if ($mark) $why[] = 'marka ' . $mark['label'];
    return ['score' => $score, 'why' => 'Bo ' . ($type ? '' : 'kupujesz ') . implode(', ', $why), 'type' => $typeKey !== '' ? $typeKey : 'm:' . slug($brand)];
}

/**
 * Jak mocno promocja dotyczy rzeczy, które kupujesz: liczba zakupów ważona pewnością dopasowania.
 * @param array<string,array> $byId produkty wg id
 * @return ?array{rank:float,why:string,pid:string}
 */
function prof_mine(array $r, array $byId): ?array {
    $best = null;
    foreach ($r['mine'] ?? [] as $m) {
        $p = $byId[(string)($m['product_id'] ?? '')] ?? null;
        if (!$p) continue;
        $c = prof_count($p);
        $f = ['item' => 1.0, 'brand' => 0.7][$m['match'] ?? 'item'] ?? 0.6;
        $rank = ($c ?: 0.3) * $f;
        if ($best && $best['rank'] >= $rank) continue;
        $name = (string)$p['name'];
        $why = $c > 1 ? "Kupione $c razy: $name"
            : ($c === 1 ? "Kupione raz: $name" : "Twój produkt: $name");
        $best = ['rank' => $rank, 'why' => $why, 'pid' => (string)$p['id']];
    }
    return $best;
}

/**
 * Dzieli aktualne promocje na: Twoje (wg częstości zakupów) i podpowiedzi z profilu, osobno dla sklepów.
 * @param list<array> $rows z leaflet_promos(), tylko trwające i niepominięte
 * @return list<array{shop:string,mine:list<array>,suggest:list<array>}> pozycje z polami rank/why
 */
function prof_pick(array $rows, array $products, array $prof): array {
    $byId = array_column($products, null, 'id');
    $cache = class_cache();
    $by = []; $seen = [];
    foreach ($rows as $r) {
        $shop = (string)($r['shop'] ?: 'Inny sklep');
        $key = slug($shop) . '|' . slug((string)$r['name']);
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        if ($m = prof_mine($r, $byId)) $by[$shop]['mine'][] = $r + $m;
        elseif (empty($r['mine']) && ($s = prof_match($r, $prof, $cache))) $by[$shop]['suggest'][] = $r + ['rank' => $s['score'], 'why' => $s['why'], 'type' => $s['type']];
    }
    $cmp = fn($a, $b) => $b['rank'] <=> $a['rank'] ?: ($b['score']['v'] ?? 0) <=> ($a['score']['v'] ?? 0) ?: strcmp((string)$a['name'], (string)$b['name']);
    $out = [];
    foreach ($by as $shop => $g) {
        $mine = $g['mine'] ?? []; $sug = $g['suggest'] ?? [];
        usort($mine, $cmp); usort($sug, $cmp);
        // ten sam produkt nie zajmuje całej góry: trzecia i dalsze pozycje idą na koniec
        $count = []; $head = []; $tail = [];
        foreach ($mine as $r) {
            $count[$r['pid']] = ($count[$r['pid']] ?? 0) + 1;
            if ($count[$r['pid']] <= PROF_MINE_PER_PRODUCT) $head[] = $r; else $tail[] = $r;
        }
        $types = []; $pick = [];
        foreach ($sug as $r) {
            $types[$r['type']] = ($types[$r['type']] ?? 0) + 1;
            if ($types[$r['type']] <= PROF_SUGGEST_PER_TYPE && count($pick) < PROF_SUGGEST_MAX) $pick[] = $r;
        }
        $out[] = ['shop' => (string)$shop, 'mine' => array_slice(array_merge($head, $tail), 0, PROF_MINE_MAX), 'suggest' => $pick,
            'weight' => array_sum(array_column($head, 'rank'))];
    }
    usort($out, fn($a, $b) => $b['weight'] <=> $a['weight'] ?: count($b['suggest']) <=> count($a['suggest']) ?: strcmp($a['shop'], $b['shop']));
    return array_map(function ($g) { unset($g['weight']); return $g; }, $out);
}

/** Profil w formie do pokazania na stronie. */
function prof_view(array $prof): array {
    $top = fn(array $a, int $n) => (function () use ($a, $n) { uasort($a, fn($x, $y) => $y['w'] <=> $x['w']); return array_column(array_slice($a, 0, $n), 'label'); })();
    return ['receipts' => $prof['receipts'], 'products' => $prof['products'], 'top' => $prof['top'],
        'types' => $top($prof['types'], 10), 'brands' => $top($prof['brands'], 6),
        'cats' => array_map(fn($k) => LIST_CATS[$k], array_slice(array_keys($prof['cats']), 0, 4))];
}

/* ---------- kategorie na ekranie „Dziś” (data/daycats.json: order, off, custom) ---------- */

const DAYCAT_OTHER = 'inne';
const DAYCAT_CUSTOM_MAX = 20;
const DAYCAT_VEG = ' pomidor| ogork| ogorek | papryk| ziemniak| marchew| cebul| salat| kapust| brokul| kalafior| pieczark| czosnek | por | seler| burak| cukini| dyni| rzodkiew| szpinak| rukol| batat| imbir | pietruszk| koperek | szczypior| bazyli| baklazan| warzyw';
const DAYCAT_FRUIT = ' jablk| gruszk| banan| pomarancz| mandaryn| klementynk| cytryn| limonk| winogron| borowk| maliny | malina | truskawk| kiwi | mango | ananas | granat| sliwk| grejpfrut| awokado | arbuz| melon| nektaryn| brzoskwin| wisni| czeresn| jagod| zurawin| figi | owoc';

/** Grupy do wyboru: jak na liście zakupów, z warzywami i owocami osobno; „Pozostałe” jest zawsze ostatnie. */
function daycat_base(): array {
    $b = ['warzywa' => 'Warzywa', 'owoce' => 'Owoce'] + LIST_CATS;
    unset($b['warzywa_owoce'], $b[DAYCAT_OTHER]);
    return $b;
}

/** @return list<array{id:string,name:string,on:bool,words:?list<string>}> w kolejności od najważniejszej */
function daycat_list(): array {
    $d = jread('daycats', null);
    $d = is_array($d) ? $d : [];
    $all = [];
    foreach (daycat_base() as $id => $name) $all[$id] = ['id' => $id, 'name' => $name, 'words' => null];
    foreach ($d['custom'] ?? [] as $c) $all[$c['id']] = ['id' => $c['id'], 'name' => $c['name'], 'words' => $c['words']];
    $off = array_flip($d['off'] ?? []);
    $out = [];
    foreach (array_merge($d['order'] ?? [], array_keys($all)) as $id) {
        if (!is_string($id) || !isset($all[$id]) || isset($out[$id])) continue;
        $out[$id] = $all[$id] + ['on' => !isset($off[$id])];
    }
    return array_values($out);
}

/** Zapisuje kolejność i wyłączone grupy. */
function daycat_order(array $order, array $off): array {
    return locked(function () use ($order, $off) {
        $d = jread('daycats', null);
        $d = is_array($d) ? $d : [];
        $known = array_column(daycat_list(), 'id');
        $d['order'] = array_values(array_unique(array_intersect(array_filter($order, 'is_string'), $known)));
        $d['off'] = array_values(array_unique(array_intersect(array_filter($off, 'is_string'), $known)));
        jwrite('daycats', $d);
        return daycat_list();
    });
}

/** Własna grupa: nazwa i słowa, po których ją rozpoznać. Zwraca [lista, błąd]. */
function daycat_add(string $name, string $words): array {
    $name = mb_substr(trim((string)preg_replace('/\s+/u', ' ', $name)), 0, 40);
    $w = skipcat_words($words);
    if ($name === '') return [null, 'Wpisz nazwę kategorii.'];
    if (!$w) return [null, 'Wpisz co najmniej jedno słowo (min. 3 litery), po przecinku.'];
    return locked(function () use ($name, $w) {
        $d = jread('daycats', null);
        $d = is_array($d) ? $d : [];
        if (count($d['custom'] ?? []) >= DAYCAT_CUSTOM_MAX) return [null, 'Za dużo własnych kategorii.'];
        $id = 'c' . bin2hex(random_bytes(3));
        $order = array_column(daycat_list(), 'id');
        $d['custom'][] = ['id' => $id, 'name' => $name, 'words' => $w];
        $d['order'] = array_merge([$id], $order); // nowa ląduje na górze
        jwrite('daycats', $d);
        return [daycat_list(), null];
    });
}

function daycat_remove(string $id): ?array {
    return locked(function () use ($id) {
        $d = jread('daycats', null);
        $new = array_values(array_filter($d['custom'] ?? [], fn($c) => $c['id'] !== $id));
        if (count($new) === count($d['custom'] ?? [])) return null;
        $d['custom'] = $new;
        jwrite('daycats', $d);
        return daycat_list();
    });
}

/** Grupa pozycji: najpierw własne (po słowach), potem rozpoznana; wyłączona trafia do „Pozostałych”. */
function daycat_of(array $r, array $cats, array $cache): string {
    $text = fold_text((string)$r['name']);
    foreach ($cats as $c) {
        if (!$c['on'] || $c['words'] === null) continue;
        foreach ($c['words'] as $w) if (str_contains($text, ' ' . trim(fold_text($w)))) return $c['id'];
    }
    $id = list_cat(['name' => (string)$r['name'], 'it' => $r], $cache);
    if ($id === 'warzywa_owoce') $id = !preg_match('/' . DAYCAT_VEG . '/', $text) && preg_match('/' . DAYCAT_FRUIT . '/', $text) ? 'owoce' : 'warzywa';
    if ($id === 'slodycze_przekaski' && preg_match('/ filet| dorsz| ryb| losos| mintaj/', $text)) $id = 'mieso_ryby'; // paluszki rybne
    foreach ($cats as $c) if ($c['id'] === $id) return $c['on'] ? $id : DAYCAT_OTHER;
    return DAYCAT_OTHER;
}

/** Włączone grupy po kolei, na końcu „Pozostałe” — dla ekranu „Dziś”. */
function daycat_shown(array $cats): array {
    $out = [];
    foreach ($cats as $c) if ($c['on']) $out[] = ['id' => $c['id'], 'name' => $c['name']];
    $out[] = ['id' => DAYCAT_OTHER, 'name' => 'Pozostałe'];
    return $out;
}
