<?php
declare(strict_types=1);
if (!defined('OKZ')) { http_response_code(403); exit; }

// Ekran „Dziś” i lista zakupów. Dołączany z api3.php.
// Lista zakupów: data/shoplist.json. Konta domowe korzystają z listy właściciela (list_user w lib.php).

require_once __DIR__ . '/lib3.php';
require_once __DIR__ . '/lib22.php';

const LIST_MAX = 300;
const TODAY_ROWS = 8;

/** Cena do pokazania: sama liczba z gazetki („2,49”, „3.99”) to złote. */
function price_show(mixed $v): ?string {
    $t = price_clean($v);
    if ($t !== null && preg_match('/^(\d{1,6})(?:[.,](\d{1,2}))?$/', trim($t), $m)) return $m[1] . (isset($m[2]) ? ',' . str_pad($m[2], 2, '0') : '') . ' zł';
    return $t;
}

function list_items(string $user): array {
    $d = jread('shoplist', []);
    return is_array($d[$user] ?? null) ? array_values($d[$user]) : [];
}

/** Zmiana listy jednego konta pod blokadą; $fn dostaje pozycje i zwraca nowe. */
function list_change(string $user, callable $fn): array {
    return locked(function () use ($user, $fn) {
        $d = jread('shoplist', []);
        $was = is_array($d[$user] ?? null) ? array_values($d[$user]) : [];
        $items = array_values($fn($was));
        $d[$user] = array_slice($items, -LIST_MAX);
        jwrite('shoplist', $d);
        // zadania w Todoist połączone z usuniętymi pozycjami (lib20.php)
        $gone = array_filter($was, fn($x) => isset($x['td']) && !in_array($x['id'], array_column($items, 'id'), true));
        if ($gone) { require_once __DIR__ . '/lib20.php'; td_removed($user, $gone); }
        return $d[$user];
    });
}

function list_add(string $user, array $in): array {
    $name = v3_str($in['name'] ?? null, 200);
    if ($name === null) return ['err' => 'Wpisz nazwę.'];
    $row = [
        'id'        => bin2hex(random_bytes(4)),
        'name'      => $name,
        'shop'      => v3_str($in['shop'] ?? null, 80),
        'price'     => price_show(v3_str($in['price'] ?? null, 40)),
        'old_price' => price_show(v3_str($in['old_price'] ?? null, 40)),
        'note'      => v3_str($in['note'] ?? null, 200),
        'ends'      => norm_date($in['ends'] ?? null),
        'done'      => false,
        'added'     => date('c'),
    ];
    $offer = array_flip(['shop', 'price', 'old_price', 'note', 'ends']);
    $existed = false;
    $items = list_change($user, function (array $items) use ($row, $offer, &$existed) {
        foreach ($items as $i => $x) {
            if (!empty($x['done']) || isset($x['rec']) || slug((string)$x['name']) !== slug($row['name'])) continue;
            // wpis z Todoist zostaje bez zmian; ten sam produkt z gazetki dostaje własną pozycję
            if (!empty($x['td']['src'])) { if ($row['shop'] !== null) continue; $existed = true; return $items; }
            $existed = true;
            if ($row['shop'] === null) return $items;
            // ta sama nazwa: jedna pozycja z promocjami wszystkich wskazanych sklepów
            $own = $x['own'] ?? (empty($x['shop']) ? [] : [array_intersect_key($x, $offer)]);
            $new = array_intersect_key($row, $offer);
            $at = array_search(slug($row['shop']), array_map(fn($o) => slug((string)$o['shop']), $own), true);
            if ($at === false) $own[] = $new; else $own[$at] = $new;
            $items[$i] = ['own' => $own, 'added' => $row['added'], 'chk' => ''] + $x;
            if (empty($x['shop'])) $items[$i] = $new + $items[$i];
            return $items;
        }
        $items[] = $row;
        return $items;
    });
    list_refresh($user);
    return ['items' => list_items($user), 'existed' => $existed];
}

/** Ile połączeń w „Połączonych produktach” czeka na sprawdzenie (liczone jak na tamtej zakładce). */
function matches_to_check(): int {
    require_once __DIR__ . '/lib10.php';
    $db = groups_db();
    $n = 0;
    foreach ($db['groups'] as $g) {
        $n += count($g['pending'] ?? []);
        foreach ($g['members'] ?? [] as $m) if (($m['method'] ?? 'manual') === 'ai' && empty($m['checked'])) $n++;
    }
    foreach (group_offers($db) as $rows) foreach ($rows as $o) if (!empty($o['warn'])) $n++;
    return $n;
}

/** Dane ekranu „Dziś”. Konto bez Ofert dostaje tylko gazetki. */
function today_view(bool $owner): array {
    $today = date('Y-m-d');
    $tomorrow = date('Y-m-d', strtotime($today . ' +1 day'));

    $all = leaflet_promos();
    $ending = array_values(array_filter($all, fn($r) => !$r['skip'] && $r['ends'] !== null && $r['ends'] <= $tomorrow
        && ($r['valid_from'] ?? $today) <= $today && $r['price'] !== null));
    // najpierw Twoje produkty, potem pewne oceny od najwyższej
    usort($ending, fn($a, $b) => (int)!empty($b['mine']) <=> (int)!empty($a['mine'])
        ?: (int)$a['score']['unsure'] <=> (int)$b['score']['unsure']
        ?: $b['score']['v'] <=> $a['score']['v']);

    // właściciel: w każdym sklepie najpierw to, co kupuje najczęściej, potem pasujące do profilu
    $mineRank = []; $profile = null;
    if ($owner) {
        require_once __DIR__ . '/lib24.php';
        $products = products();
        $listed = list_items(list_user((string)auth_user()));
        $prof = prof_build($products, $listed);
        $cache = class_cache();
        $byId = array_column($products, null, 'id');
        foreach ($ending as $i => $r) $mineRank[$i] = prof_mine($r, $byId)['rank'] ?? (empty($r['mine']) && ($m = prof_match($r, $prof, $cache)) ? $m['score'] / 1000 : 0);
        $order = array_keys($ending);
        usort($order, fn($a, $b) => $mineRank[$b] <=> $mineRank[$a] ?: $a <=> $b);
        $ending = array_map(fn($i) => $ending[$i], $order);
        $cats = daycat_list();

        $on = array_values(array_filter($all, fn($r) => !$r['skip'] && ($r['valid_from'] ?? $today) <= $today && $r['price'] !== null));
        $have = [];
        foreach ($listed as $x) if (empty($x['done'])) $have[slug((string)($x['shop'] ?? '')) . '|' . slug((string)$x['name'])] = true;
        $pick = fn($r) => ['name' => $r['name'], 'shop' => $r['shop'], 'price' => price_show($r['price']), 'old_price' => price_show($r['old_price']),
            'deal' => $r['deal'], 'notes' => $r['notes'], 'ends' => $r['ends'], 'why' => $r['why'], 'check' => $r['check'], 'cat' => daycat_of($r, $cats, $cache),
            'listed' => isset($have[slug((string)$r['shop']) . '|' . slug((string)$r['name'])])];
        $profile = ['worth' => array_map(fn($g) => ['shop' => $g['shop'], 'mine' => array_map($pick, $g['mine']), 'suggest' => array_map($pick, $g['suggest'])],
            prof_pick($on, $products, $prof)), 'profile' => prof_view($prof), 'cats' => daycat_shown($cats)];
    }

    // po sklepach: najpierw sklepy z największą liczbą Twoich produktów; kolejność w sklepie jak wyżej
    $by = [];
    foreach ($ending as $r) $by[(string)($r['shop'] ?: 'Inny sklep')][] = $r;
    uasort($by, fn($a, $b) => count(array_filter($b, fn($r) => !empty($r['mine']))) <=> count(array_filter($a, fn($r) => !empty($r['mine']))) ?: count($b) <=> count($a));
    $row = fn($r) => ['name' => $r['name'], 'shop' => $r['shop'], 'price' => price_show($r['price']), 'old_price' => price_show($r['old_price']),
            'deal' => $r['deal'], 'notes' => $r['notes'], 'ends' => $r['ends'], 'mine' => !empty($r['mine']), 'check' => $r['check']]
        + ($owner ? ['cat' => daycat_of($r, $cats, $cache)] : []);
    $out = [
        'today' => $today,
        'ending' => array_map(fn($shop, $rows) => ['shop' => (string)$shop, 'total' => count($rows), 'rows' => array_map($row, $rows)], array_keys($by), array_values($by)),
        'ending_total' => count($ending),
        'list_open' => count(array_filter(list_items(list_user((string)auth_user())), fn($x) => empty($x['done']))),
    ];
    if (!$owner) return $out;
    $out += $profile;

    require_once __DIR__ . '/lib8.php';
    $v = offers_view('all');
    $offers = hist_annotate($v['offers']);
    $last = '';
    foreach ($offers as $o) $last = max($last, substr((string)($o['last_seen'] ?? ''), 0, 10));
    $drops = [];
    foreach ($offers as $o) {
        $h = $o['hist'] ?? null;
        if (!$h || $h['state'] !== 'best' || substr((string)($o['last_seen'] ?? ''), 0, 10) !== $last) continue;
        $before = (float)$h['min'];
        if ($before <= 0 || -$h['diff'] <= 0) continue;
        $drops[] = ['title' => $o['title'], 'url' => $o['url'], 'shop' => $o['shop'] ?? null, 'price' => $o['price'] ?? null,
            'pct' => round(-100 * (float)$h['diff'] / $before, 1)];
    }
    usort($drops, fn($a, $b) => $b['pct'] <=> $a['pct']);
    $out['drops'] = array_slice($drops, 0, TODAY_ROWS);
    $out['drops_total'] = count($drops);
    $out['offers_day'] = $last;

    require_once __DIR__ . '/lib13.php';
    require_once __DIR__ . '/lib16.php';
    $out['decide'] = ['leaflet_names' => (int)lfn_status()['review'], 'note_names' => (int)name_status()['review'], 'merges' => count(merge_status()['proposals']), 'matches' => matches_to_check()];
    return $out;
}
