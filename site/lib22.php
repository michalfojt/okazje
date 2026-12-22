<?php
declare(strict_types=1);
if (!defined('OKZ')) { http_response_code(403); exit; }

// Lista zakupów: aktualne promocje przy pozycjach dodanych z gazetek oraz kolejność wg sklepu i grupy towarowej.
//
// Pola pozycji:
//   own   promocje wskazane przez użytkownika: [{shop, price, old_price, note, ends}], pierwsza wyznacza sklep „macierzysty”
//   it    dane pozycji z gazetki (nazwa, marka, gramatura) do porównań, zapamiętane, bo gazetka z czasem znika
//   shop, price, old_price, note, ends   promocja do pokazania jako główna (wyliczana)
//   more  promocje w innych sklepach (wyliczane), size = gramatura, gdy inna niż dodana
//   cat   grupa towarowa, chk = na jakich danych wyliczono
//
// Ten sam produkt w innym sklepie to: ten sam „połączony produkt” (lib10) albo ta sama nazwa i gramatura.
// Propozycji AI, których właściciel nie zatwierdził, lista nie używa.

require_once __DIR__ . '/lib3.php';
require_once __DIR__ . '/lib10.php';
require_once __DIR__ . '/lib12.php';

const LIST_VER = 1;
const LIST_MORE_MAX = 5;

/** Grupy towarowe w kolejności na liście. Klucze jak „kategoria” z opisu modelu (lib11). */
const LIST_CATS = [
    'warzywa_owoce' => 'Warzywa i owoce', 'pieczywo' => 'Pieczywo', 'nabial' => 'Nabiał i jajka', 'mieso_ryby' => 'Mięso, wędliny i ryby',
    'mrozonki' => 'Mrożonki', 'spozywcze_suche' => 'Produkty spożywcze', 'slodycze_przekaski' => 'Słodycze i przekąski', 'napoje' => 'Napoje, kawa i herbata',
    'alkohol' => 'Alkohol', 'dla_dzieci' => 'Dla dzieci', 'dla_zwierzat' => 'Dla zwierząt', 'chemia' => 'Chemia domowa', 'kosmetyki' => 'Kosmetyki i higiena',
    'przemyslowe' => 'Dom i przemysłowe', 'inne' => 'Inne',
];

/** Zapas, gdy model nie opisał jeszcze pozycji. Tekst po fold_text(); wygrywa pierwsza pasująca reguła. */
const LIST_CAT_RULES = [
    'dla_zwierzat' => ' karm[ay] | dla (psa|psow|kota|kotow|ptakow) | zwirek | whiskas | pedigree | felix ',
    'dla_dzieci' => ' pielu(ch|sz)| pampers| dla niemowl| mleko (modyfikowane|nastepne|poczatkowe) | kaszka ',
    'chemia' => ' (kapsulk\S*|proszek|zel|plyn) (do|\S+ do) (prania|zmywa|plukan|naczyn|wc|podlog|szyb|toalet)| do (prania|zmywarki|zmywania|plukania|naczyn|wc|podlog|szyb|czyszczenia) | odplamiacz| wybielacz| zmywark| worki na smieci | gabki | domestos | cif | vizir | ariel | persil | lenor | finish | ludwik | fairy ',
    'kosmetyki' => ' (szampon|odzywka|dezodorant|antyperspirant|mydlo|balsam|perfum\S*|szminka|tusz do rzes|podklad|maszynk\S* do golenia|patyczki|podpaski|tampony|wkladki)| (zel|zelu) (pod|do) | (krem|maslo|mleczko|pianka|maska|olejek) do (rak|twarzy|ciala|wlosow|golenia|stop)| do (twarzy|ciala|wlosow|rak|demakijazu) | papier toaletowy | reczniki? papierow| chusteczki | pasta do zebow | szczoteczk| plyn do (kapieli|plukania ust) | dove | nivea | oral b | colgate | rexona | pantene ',
    'mrozonki' => ' mrozon| lody | lod | mroznia ',
    'alkohol' => ' piwo | wino | wodka | whisky | whiskey | rum | gin | likier | prosecco | szampan | nalewka | brandy | cydr ',
    'slodycze_przekaski' => ' czekolad| baton| cukierk| ciast(k|o |a )| wafl| herbatnik| pralin| zelki | chipsy | chrupki | paluszki | krakersy | orzeszki | piernik| delicje | popcorn | guma do zucia | sernik ',
    'spozywcze_suche' => ' maka | cukier | sol | kasza | ryz | makaron| platki | musli | olej | oliwa | ocet | majonez | ketchup | musztarda | sos | przyprawa | pieprz | dzem | miod | konserw[ay] | (papryka|ogorki|kukurydza|pieczarki) konserwow| puszce | groszek | kukurydza | fasola | koncentrat | passata | bulion | zupa | barszcz | drozdze | bakalie | rodzynki | orzechy | maslo orzechowe | mleko kokosowe | budyn | kisiel | galaretka ',
    'napoje' => ' woda | sok | napoj | nektar | kawa | herbata | cola | coca | pepsi | fanta | sprite | lemoniada | syrop | kakao | energetyk ',
    'nabial' => ' mleko | maslo | ser | sery | serek | serki | jogurt| kefir | maslanka | smietan| twarog| jaja | jajka | jajko | skyr | mozzarella | gouda | feta | parmezan | margaryna | camembert | mascarpone ',
    'mieso_ryby' => ' szynka | kielbas| boczek | kurczak| indyk| schab | karkowk| zeberka | mieso | mielone | wolow| wieprz| filet | parowki | kabanos| salami | pasztet | wedlin| poledwic| lopatka | udziec | kaczka | losos| dorsz| sledz| karp| pstrag| tunczyk | ryba | ryby | krewetki | makrela ',
    'pieczywo' => ' chleb| bulk| bagiet| kajzerk| rogal| paczek | paczki | toster| tostowy | tortilla | ciabatta | drozdzowka | chalka ',
    'warzywa_owoce' => ' brokul| kalafior| marchew| ziemniak| cebula | czosnek | pomidor| ogorek | ogorki | papryka | salata | rukola | szpinak | kapusta | pieczark| por | seler | burak| cukinia | baklazan | dynia | rzodkiewk| awokado | jablk| gruszk| banan| pomarancz| mandaryn| klementynk| cytryn| limonk| winogron| borowk| malin| truskawk| kiwi | mango | ananas | granat | sliwk| grejpfrut| koperek | pietruszka | bazylia | szczypiorek | imbir | batat',
    'przemyslowe' => ' parkside | silvercrest | zarowk| bateri[ea] | akumulator| wiertark| garnek | patelni| posciel | recznik | swiec[ae] | znicz | lampk| choink| skarpet| koszulk| spodnie | papier ksero ',
];

/* ---------- grupa towarowa ---------- */

/** @param array<string,array> $cache opisy modelu (class_cache) */
function list_cat(array $x, array $cache): string {
    if (isset(LIST_CATS[$x['rcat'] ?? ''])) return $x['rcat']; // grupa z przepisu (lib25)
    $it = $x['it'] ?? ['name' => (string)$x['name']];
    $cat = $cache[group_key($it)]['r']['kategoria'] ?? null;
    if (is_string($cat) && $cat !== 'inne' && isset(LIST_CATS[$cat])) return $cat;
    $text = fold_text((string)$x['name']);
    foreach (LIST_CAT_RULES as $k => $re) if (preg_match('/' . $re . '/', $text)) return $k;
    return 'inne';
}

/** Kolejność: sklep (bez sklepu na końcu), grupa towarowa, nazwa. */
function list_sort(array $items): array {
    $rank = array_flip(array_keys(LIST_CATS));
    // przepisy na początku, każdy w swoim bloku
    $key = fn(array $x) => [isset($x['rec']) ? 0 : 1, (string)($x['rec']['title'] ?? ''), (string)($x['rec']['id'] ?? ''), empty($x['shop']) ? 1 : 0, slug((string)($x['shop'] ?? '')), $rank[$x['cat'] ?? 'inne'] ?? 99, slug((string)$x['name']), (string)$x['id']];
    usort($items, fn($a, $b) => $key($a) <=> $key($b));
    return $items;
}

/** Pozycje dla strony: po kolei, z nazwą grupy, bez danych pomocniczych. */
function list_view(array $items): array {
    return array_map(function (array $x) {
        $x['group'] = LIST_CATS[$x['cat'] ?? 'inne'] ?? LIST_CATS['inne'];
        unset($x['own'], $x['it'], $x['chk'], $x['td_n'], $x['rcat']);
        return $x;
    }, list_sort($items));
}

/* ---------- promocje ---------- */

/** Słowa nazwy bez nazwy sklepu: odczyt gazetki wpisuje ją czasem jako markę. */
function list_words(string $tk, string $shop): string {
    return implode(' ', array_diff(explode(' ', $tk), explode(' ', trim(fold_text($shop)))));
}

/** Trwające dziś promocje na konkretne produkty. */
function list_promos(): array {
    $today = date('Y-m-d');
    $db = groups_db(); $index = group_index($db);
    $out = ['tk' => [], 'gid' => [], 'name' => [], 'db' => $db, 'index' => $index];
    foreach (leaflets_db()['leaflets'] as $l) {
        $shop = (string)($l['shop'] ?? '');
        if ($shop === '') continue;
        foreach ($l['items'] ?? [] as $it) {
            $name = (string)($it['name'] ?? '');
            if ($name === '' || ($it['scope'] ?? 'item') !== 'item') continue;
            $out['name'][slug($shop) . '|' . slug($name)] = list_item($it);
            $from = $it['valid_from'] ?? ($l['valid_from'] ?? null);
            $ends = v3_ends($it['valid_to'] ?? ($l['valid_to'] ?? null), $from, $l['first_seen'] ?? null);
            if (!v3_current($ends, $today) || ($from ?? $today) > $today) continue;
            $sane = item_sane($it);
            if (($sane['price'] ?? null) === null) continue;
            $place = group_place($db, $index, $it);
            $row = ['shop' => $shop, 'price' => price_show($sane['price']), 'old_price' => price_show($sane['old_price'] ?? null),
                'note' => v3_str(implode(', ', array_filter([$it['deal'] ?? null, $it['notes'] ?? null])), 200), 'ends' => $ends,
                'sig' => $place['var'] ?? qty_sig($it), 'name' => $name, 'eff' => effective_price($sane),
                // im mniej wątpliwości, tym wcześniej pozycja jest wybierana w swoim sklepie
                'bad' => (int)!empty($sane['check']) + (int)(($place['warn'] ?? null) !== null)];
            if ($place) $out['gid'][$place['gid']][] = $row;
            $tk = list_words(group_key($it), $shop);
            if ($tk !== '') $out['tk'][$tk][] = $row;
        }
    }
    return $out;
}

function list_item(array $it): array {
    return array_filter(['name' => (string)$it['name'], 'brand' => $it['brand'] ?? null, 'size' => $it['size'] ?? null, 'price' => $it['price'] ?? null], fn($v) => $v !== null && $v !== '');
}

/** Najlepsza promocja na ten produkt w każdym sklepie. @return array<string,array> slug sklepu => promocja */
function list_matches(array $x, array $p): array {
    $it = $x['it'];
    $place = group_place($p['db'], $p['index'], $it);
    $sig = $place['var'] ?? qty_sig($it);
    $found = [];
    foreach ($place ? $p['gid'][$place['gid']] ?? [] : [] as $r) $found[] = $r + ['same' => qty_same($r['sig'], $sig)];
    foreach ($p['tk'][list_words(group_key($it), (string)($x['own'][0]['shop'] ?? ''))] ?? [] as $r) if (qty_same($r['sig'], $sig)) $found[] = $r + ['same' => true];
    usort($found, fn($a, $b) => $b['same'] <=> $a['same'] ?: $a['bad'] <=> $b['bad'] ?: ($a['eff'] ?? INF) <=> ($b['eff'] ?? INF));
    $out = [];
    foreach ($found as $r) {
        $out[slug($r['shop'])] ??= ['shop' => $r['shop'], 'price' => $r['price'], 'old_price' => $r['old_price'], 'note' => $r['note'], 'ends' => $r['ends'], 'eff' => $r['eff']]
            + ($r['same'] ? [] : ['size' => pack_label($r['name'], $r['sig'])]);
    }
    return $out;
}

/** Czy promocja wskazana przez użytkownika jeszcze trwa. Bez daty końca: 7 dni od dodania. */
function list_running(array $o, string $added): bool {
    return (!empty($o['price']) || !empty($o['note'])) && v3_current(v3_ends($o['ends'] ?? null, null, $added), date('Y-m-d'));
}

/** Pozycja z gazetki z aktualnymi promocjami: sklep macierzysty pierwszy, po końcu wszystkich zostaje sama jego nazwa. */
function list_reprice(array $x, array $p): array {
    $x['own'] ??= [array_intersect_key($x, array_flip(['shop', 'price', 'old_price', 'note', 'ends']))];
    $home = (string)$x['own'][0]['shop'];
    $x['it'] ??= $p['name'][slug($home) . '|' . slug((string)$x['name'])] ?? ['name' => (string)$x['name']];
    $on = [];
    foreach ($x['own'] as $o) if (list_running($o, (string)($x['added'] ?? ''))) $on[slug((string)$o['shop'])] = $o;
    $on += list_matches($x, $p);
    $h = slug($home);
    $cost = fn(array $o) => $o['eff'] ?? money_num($o['price'] ?? null) ?? INF;
    uksort($on, fn($a, $b) => ($b === $h) <=> ($a === $h) ?: $cost($on[$a]) <=> $cost($on[$b]) ?: strcmp((string)$a, (string)$b));
    $on = array_map(function (array $o) { unset($o['eff']); return $o; }, array_values($on));
    $main = array_shift($on) ?? ['shop' => $home];
    unset($x['size'], $x['more']);
    $x = $main + ['price' => null, 'old_price' => null, 'note' => null, 'ends' => null] + $x;
    if ($on) $x['more'] = array_slice($on, 0, LIST_MORE_MAX);
    return $x;
}

/** Odświeża promocje i grupy towarowe jednej listy, gdy zmienił się dzień albo dane gazetek. */
function list_refresh(string $user): void {
    $mt = fn(string $f) => (int)@filemtime(data_dir() . "/$f.json");
    clearstatcache();
    $chk = implode('.', [LIST_VER, date('Ymd'), $mt('leaflets'), $mt('groups'), $mt('groups-class')]);
    $stale = fn(array $x) => empty($x['done']) && ($x['chk'] ?? '') !== $chk;
    if (!array_filter(list_items($user), $stale)) return;
    $p = list_promos();
    $cache = class_cache();
    list_change($user, fn(array $items) => array_map(function (array $x) use ($stale, $chk, $p, $cache) {
        if (!$stale($x)) return $x;
        if (empty($x['td']['src']) && !empty($x['own'][0]['shop'] ?? $x['shop'] ?? null)) $x = list_reprice($x, $p);
        return ['cat' => list_cat($x, $cache), 'chk' => $chk] + $x;
    }, $items));
}

/** Z crona: listy wszystkich kont. */
function list_refresh_all(): void {
    foreach (array_keys(jread('shoplist', [])) as $user) list_refresh((string)$user);
}

/* ---------- opis zadania w Todoist ---------- */

/** „Biedronka, 3,99 zł, 1+1 GRATIS, do 23.12 • Lidl, 3,99 zł (1 szt.), do 27.12”; bez promocji sama nazwa sklepu. */
function list_desc(array $x): string {
    $one = function (array $o): string {
        $price = $o['price'] ?? null;
        if ($price && !empty($o['size'])) $price .= ' (' . $o['size'] . ')';
        if ($price && !empty($o['old_price'])) $price .= ' (zamiast ' . $o['old_price'] . ')';
        $ends = !empty($o['ends']) ? 'do ' . substr($o['ends'], 8, 2) . '.' . substr($o['ends'], 5, 2) : null;
        return implode(', ', array_filter([$o['shop'] ?? null, $price, $o['note'] ?? null, $ends]));
    };
    $all = [$x, ...($x['more'] ?? [])];
    $home = $x['own'][0]['shop'] ?? null;
    // promocja jest już tylko gdzie indziej: sklep, z którego dodano pozycję, zostaje na końcu
    if ($home && !in_array(slug($home), array_map(fn($o) => slug((string)($o['shop'] ?? '')), $all), true)) $all[] = ['shop' => $home];
    return implode(' • ', array_filter(array_map($one, $all)));
}
