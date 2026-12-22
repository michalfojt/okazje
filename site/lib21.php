<?php
declare(strict_types=1);
if (!defined('OKZ')) { http_response_code(403); exit; }

<<<<<<< HEAD
// Archiwum: wiarygodność zapisów i statystyki cen. Dołączany z lib3.php.
//
// 1. Zapis z gazetki -> obserwacja: ile się płaci za opakowanie i za kg/l/szt., pod jakim warunkiem.
// 2. Kontrola: grosze z kuponu, kaucja, zgubiony przecinek, cena jednej butelki przy wielopaku, cena oderwana
//    od reszty zapisów tego produktu albo podobnych produktów. Wynik: ok, est (poprawiona automatycznie), bad (pominięta).
// 3. Produkt: te same słowa i to samo opakowanie (4×1 l to nie 2×2 l). Inne opakowania łączy pole fam, porównywalne ceną za jednostkę.
// 4. Statystyki liczone z promocji, a nie z zapisów: ta sama cena w tym samym sklepie w stykających się terminach to jedna promocja.
//
// Surowe archiwum (arch-*.json) nie jest zmieniane. Decyzje właściciela: data/arch_fix.json (id zapisu => a, v).
// data/arch_quality.json: wynik kontroli dla oceny 1-10 (id => cena po poprawce albo null = pomijać).

const AR_FAR = 2.5;          // tyle razy cena może odbiegać od innych zapisów tego samego produktu
const AR_FAR_KIND = 4.0;     // i od podobnych produktów
const AR_NEAR = 1.7;         // poprawka jest przyjmowana, gdy trafia tak blisko ceny odniesienia
const AR_KIND_MIN = 6;       // tyle różnych produktów potrzeba do ceny odniesienia rodzaju
const AR_FIX_MAX = 3000;

/* ---------- decyzje właściciela ---------- */

/** @return array<string,array{a:string,v?:float}> */
function ar_fixes(): array {
    $f = jread('arch_fix', []);
    return is_array($f) ? $f : [];
}

/** ok = cena dobra, set = właściwa cena za opakowanie, drop = nie licz, reset = cofnij decyzję. */
function ar_fix_set(string $id, string $action, mixed $price = null): bool {
    if (!preg_match('/^[a-f0-9]{16}$/', $id) || !in_array($action, ['ok', 'set', 'drop', 'reset'], true)) return false;
    $v = null;
    if ($action === 'set') {
        $v = money_num(is_string($price) ? $price : (string)$price);
        if ($v === null || $v <= 0 || $v > 100000) return false;
    }
    locked(function () use ($id, $action, $v) {
        $file = data_dir() . '/arch_fix.json';
        if (is_file($file) && filesize($file) > 2 && jread('arch_fix', null) === null) throw new RuntimeException('Uszkodzony plik arch_fix.json');
        $f = ar_fixes();
        unset($f[$id]);
        if ($action !== 'reset') $f[$id] = ['a' => $action] + ($v !== null ? ['v' => $v] : []);
        jwrite('arch_fix', array_slice($f, -AR_FIX_MAX, null, true));
    });
    ar_quality_save();
    return true;
}

/* ---------- zapis -> obserwacja ---------- */

/** Warunki, bez których tej ceny nie ma. @return list<string> */
function ar_conditions(array $r): array {
    $t = deal_fold(($r['price'] ?? '') . ' ' . ($r['deal'] ?? ''));
    $out = [];
    $d = deal_parse($r['deal'] ?? null);
    $n = 0;
    if (preg_match('/(?<!\d)(\d{1,2})\s*\+\s*(\d{1,2})(?!\d)/', $t, $m)) $n = (int)$m[1] + (int)$m[2];
    elseif (in_array($d['type'], ['nth_zl', 'nth_pct'], true)) $n = $d['n'];
    elseif (preg_match('/(?:przy zakupie|kup|kazda z|za)\s*(?:min\.?\s*)?(\d{1,2})(?![\d.]|\s*(?:zl|gr|%|x|-pak|kg|g\b))/', $t, $m)) $n = (int)$m[1];
    if ($n > 1) $out[] = "przy $n szt.";
    if (preg_match('/kupon/', $t)) $out[] = 'kupon';
    elseif (preg_match('/aplikac|lidl plus/', $t)) $out[] = 'aplikacja';
    if (preg_match('/\bkart(?:a|y)\b/', $t)) $out[] = 'karta';
    if (preg_match('/\bkod(?:em)?\b/', $t)) $out[] = 'kod';
    return $out;
}

/** Słowa produktu bez opisów opakowania, których nie zna product_tokens(). */
function ar_tokens(string $tk): string {
    $words = explode(' ', $tk);
    if (count($words) > 2 && !array_diff(['napoj', 'gazowany'], $words)) $words = array_diff($words, ['napoj', 'gazowany']); // „Napój gazowany Coca-Cola” to „Coca-Cola”
    $out = array_filter($words, fn($t) => !preg_match('/^(?:\w*sztuk|supercena|wariant|promocja|taniej|str|\d+pak|pak|xxl|opak)$/', $t));
    return $out ? implode(' ', $out) : $tk;
}

/**
 * @param ?array $place miejsce w połączonym produkcie (group_place)
 * val = cena za jednostkę u, pack = cena za opakowanie, q = ilość w opakowaniu, n = sztuk w wielopaku
 */
function ar_observe(string $id, array $r, ?array $place, ?array $fix): array {
    $txt = trim(implode(' · ', array_filter([(string)($r['price'] ?? ''), (string)($r['deal'] ?? '')], fn($s) => $s !== '')));
    $r = item_sane($r);
    $f = $place ? group_value($r, $place) : item_features($r);
    $name = (string)($r['name'] ?? '');
    $sig = $place ? $place['var'] : qty_sig($r);
    $luz = (bool)preg_match('/(?<!\p{L})(?:na wagę|luz|luzem)(?!\p{L})/iu', $name);
    if ($luz && $sig === '1000g') $sig = 'kg';
    if ($sig === 'kg' && $f['u'] === 'item') { $f['u'] = 'kg'; $f['q'] = null; }
    $eff = effective_price($r);
    $deal = deal_fold($r['deal'] ?? null);
    // „przy zakupie 12 każda 1,99”: liczy się cena po spełnieniu warunku
    if ($eff !== null && preg_match('/kazd\w*\s+(?:za\s+)?(\d+\.\d{2})(?!\d)/', $deal, $m) && (float)$m[1] < $eff) {
        if ($f['val'] !== null) $f['val'] *= (float)$m[1] / $eff;
        $eff = (float)$m[1];
    }
    $pq = qty_read($name) ?? qty_read((string)($r['size'] ?? ''));
    if ($place && $place['fixed']) $pq = qty_read($place['var']) ?? $pq;
    $pak = preg_match('/(?<!\d)(\d{1,2})\s*-?\s*pak\b/', deal_fold($name . ' ' . $deal), $m) ? (int)$m[1] : 0;
    $price = trim((string)($r['price'] ?? ''));
    $o = ['id' => $id, 'from' => (string)($r['from'] ?? ''), 'to' => (string)($r['to'] ?? ''), 'shop' => $r['shop'] ?? null, 'name' => $name, 'txt' => $txt,
          'tk' => ar_tokens($f['tk']), 'u' => $f['u'], 'q' => $f['q'], 'n' => $pq !== null && $f['u'] !== 'szt' ? $pq[0] : 1, 'pak' => $pak, 'sig' => $sig,
          'val' => $f['val'], 'eff' => $eff, 'cond' => ar_conditions($r), 'old' => null, 'st' => 'ok', 'why' => '', 'sug' => null,
          'bare' => $price !== '' && !preg_match('/zł|pln/iu', $price), 'int' => (bool)preg_match('/^\d{3,4}$/', $price), 'fix' => $fix['a'] ?? null];
    $old = money_num($r['old_price'] ?? null);
    if ($old !== null && $eff !== null && $old > $eff && price_suffix($r['price'] ?? null) === price_suffix($r['old_price'] ?? null)) $o['old'] = $old;
    if ($o['to'] === '' || $o['to'] < $o['from']) $o['to'] = $o['from'];

    if ($fix) {
        if ($fix['a'] === 'drop') { $o['st'] = 'bad'; $o['why'] = 'Pominięte przez Ciebie.'; }
        elseif ($fix['a'] === 'set') ar_set_price($o, (float)$fix['v'], 'Cena poprawiona przez Ciebie.');
        return $o;
    }
    if ($eff === null) return $o;
    if ($eff <= 0.05) return ar_bad($o, 'Cena groszowa z kuponu albo za inne zakupy, nie cena produktu.');
    if ($eff <= 0.5 && preg_match('/za\s*\d+\s*gr|przy zakupie jednego|grosz/', deal_fold($name . ' ' . $deal))) return ar_bad($o, 'Cena groszowa przy zakupie innego produktu.');
    if ($eff <= 2 && str_contains($deal, 'kaucj')) return ar_bad($o, 'To wygląda na kwotę kaucji, nie cenę.');
    return $o;
}

function ar_bad(array $o, string $why, ?float $sug = null): array {
    $o['st'] = 'bad'; $o['why'] = $why; $o['sug'] = $sug === null ? null : round($sug, 2);
    return $o;
}

/** Zmienia cenę opakowania i proporcjonalnie cenę za jednostkę. */
function ar_set_price(array &$o, float $pack, string $why): void {
    $o['val'] = $o['eff'] ? $o['val'] * $pack / $o['eff'] : ($o['q'] ? $pack / $o['q'] : $pack);
    $o['eff'] = $pack;
    $o['st'] = 'est'; $o['why'] = $why;
    if ($o['old'] !== null && $o['old'] <= $pack) $o['old'] = null;
}

/* ---------- kontrola cen ---------- */

/** Wielkość jednej sztuki: małe opakowania są droższe w przeliczeniu na kg i litr. */
function ar_piece(array $o): ?float { return $o['q'] ? $o['q'] / max(1, $o['n']) : null; }

/** Dopuszczalna różnica rośnie z różnicą wielkości opakowań. */
function ar_slack(?float $a, ?float $b): float {
    if (!$a || !$b) return 1.0;
    return min(2.5, (max($a, $b) / min($a, $b)) ** 0.25);
}

/** Mediana, gdy większość wartości leży blisko niej; inaczej null (nie ma się do czego odnieść). */
function ar_center(array $vals): ?float {
    if (!$vals) return null;
    $m = median($vals);
    if ($m <= 0) return null;
    $near = count(array_filter($vals, fn($v) => max($v, $m) / max(0.0001, min($v, $m)) <= 1.8));
    return $near >= 0.6 * count($vals) ? $m : null;
}

/** Ceny odniesienia rodzaju: słowo z nazwy, przy którym ceny za jednostkę różnych produktów są podobne. */
function ar_kinds(array $obs): array {
    $fam = [];
    foreach ($obs as $o) {
        if ($o['st'] === 'bad' || !$o['val'] || !in_array($o['u'], ['kg', 'l'], true) || $o['int']) continue;
        $fam[$o['u'] . '|' . $o['tk']][] = [$o['val'], ar_piece($o) ?? 1.0];
    }
    $by = [];
    foreach ($fam as $key => $list) {
        [$u, $tk] = explode('|', $key, 2);
        $v = log(median(array_column($list, 0))); $s = median(array_column($list, 1));
        foreach (explode(' ', $tk) as $t) if (strlen($t) >= 3 && !preg_match('/\d/', $t)) $by["$u|$t"][] = [$v, $s];
    }
    $out = [];
    foreach ($by as $key => $list) {
        if (count($list) < AR_KIND_MIN) continue;
        $vals = array_column($list, 0);
        $m = median($vals);
        $spread = 1.48 * median(array_map(fn($v) => abs($v - $m), $vals));
        if ($spread > 0.5) continue;
        $out[$key] = ['val' => exp($m), 'size' => median(array_column($list, 1)), 'rank' => $spread + 0.4 / sqrt(count($list)), 'n' => count($list), 'word' => explode('|', $key, 2)[1]];
=======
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
    $key = fn(array $x) => [empty($x['shop']) ? 1 : 0, slug((string)($x['shop'] ?? '')), $rank[$x['cat'] ?? 'inne'] ?? 99, slug((string)$x['name']), (string)$x['id']];
    usort($items, fn($a, $b) => $key($a) <=> $key($b));
    return $items;
}

/** Pozycje dla strony: po kolei, z nazwą grupy, bez danych pomocniczych. */
function list_view(array $items): array {
    return array_map(function (array $x) {
        $x['group'] = LIST_CATS[$x['cat'] ?? 'inne'] ?? LIST_CATS['inne'];
        unset($x['own'], $x['it'], $x['chk'], $x['td_n']);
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
>>>>>>> 4bfc744 (Lista zakupów: aktualne promocje z kilku sklepów w opisie, kolejność wg sklepu i grupy towarowej)
    }
    return $out;
}

<<<<<<< HEAD
function ar_kind_of(array $o, array $kinds): ?array {
    $best = null;
    foreach (explode(' ', $o['tk']) as $t) {
        $k = $kinds[$o['u'] . '|' . $t] ?? null;
        if ($k && ($best === null || $k['rank'] < $best['rank'])) $best = $k;
    }
    return $best;
}

/** Inne odczytania tej samej liczby: [cena opakowania, wyjaśnienie]. */
function ar_readings(array $o): array {
    $p = $o['eff'];
    $out = [];
    if ($o['int']) $out[] = [$p / 100, 'zgubiony przecinek'];
    if ($o['n'] > 1) $out[] = [$p * $o['n'], 'to cena jednej z ' . $o['n'] . ' sztuk'];
    if ($o['pak'] > 1 && $o['n'] === 1) $out[] = [$p / $o['pak'], 'to cena całego ' . $o['pak'] . '-paku'];
    return $out;
}

function ar_money(float $v): string { return number_format($v, 2, ',', ' ') . ' zł'; }

/** Oznacza ceny, które nie pasują do reszty archiwum. */
function ar_check(array $obs): array {
    $kinds = ar_kinds($obs);
    $fam = [];
    foreach ($obs as $i => $o) if ($o['st'] !== 'bad' && $o['val']) $fam[$o['fam']][] = $i;
    $flag = [];
    foreach ($obs as $i => $o) {
        if ($o['st'] !== 'ok' || $o['fix'] !== null || !$o['val'] || !$o['eff']) continue;
        // inne promocje tego produktu: po jednej na sklep, termin i cenę; to samo opakowanie ma pierwszeństwo
        $same = []; $any = []; $sizes = [];
        foreach ($fam[$o['fam']] as $j) {
            $x = $obs[$j];
            if ($j === $i || ($x['shop'] === $o['shop'] && $x['from'] === $o['from'] && abs($x['val'] - $o['val']) < 0.01)) continue;
            $k = $x['shop'] . '|' . $x['from'] . '|' . round($x['val'], 2);
            $any[$k] = $x['val'];
            if ($p = ar_piece($x)) $sizes[$k] = $p;
            if ($x['sig'] === $o['sig']) $same[$k] = $x['val'];
        }
        $kind = ar_kind_of($o, $kinds);
        $size = ar_piece($o);
        $ref = null; $limit = 0.0; $slack = 1.0; $src = '';
        if (count($same) >= 2 && ($ref = ar_center(array_values($same))) !== null) { $limit = AR_FAR; $src = 'inne promocje tego produktu'; }
        elseif (count($any) >= 2 && ($ref = ar_center(array_values($any))) !== null) {
            $slack = ar_slack($size, $sizes ? median(array_values($sizes)) : null);
            $limit = AR_FAR * $slack; $src = 'inne promocje tego produktu';
        } elseif ($kind) { $ref = $kind['val']; $slack = ar_slack($size, $kind['size']); $limit = ($o['bare'] ? 3.0 : AR_FAR_KIND) * $slack; $src = 'podobne produkty'; }
        $unit = in_array($o['u'], ['kg', 'l', 'szt'], true) ? '/' . $o['u'] : '';
        if ($ref !== null) {
            $x = $o['val'] / $ref;
            // wielopak z ceną ponad dwa razy za niską: wystarczy, że cena jednej sztuki razy ich liczba trafia w cenę odniesienia
            $multi = $o['n'] > 1 && $x < 0.5 && max($x * $o['n'], 1 / ($x * $o['n'])) <= 1.35;
            if ($x <= $limit && $x >= 1 / $limit && !$multi) continue;
            $pick = null;
            foreach (ar_readings($o) as [$pack, $why]) {
                $y = $o['val'] * $pack / $o['eff'] / $ref;
                $d = abs(log($y));
                if ($d <= log(AR_NEAR * $slack) && ($pick === null || $d < $pick[2])) $pick = [$pack, $why, $d];
            }
            $head = $o['u'] === 'item' ? ar_money($o['val']) : ar_money($o['val']) . $unit;
            $base = "$head przy ok. " . ar_money($ref) . "$unit ($src)";
            if ($pick) $flag[$i] = ['est', "$base: {$pick[1]}. Liczę " . ar_money($pick[0]) . '.', $pick[0]];
            else $flag[$i] = ['bad', "$base.", null];
            continue;
        }
        if ($o['int']) {
            // „799” bez przecinka i bez odniesienia: pewne tylko wtedy, gdy cena za kg lub litr byłaby absurdalna
            $sure = in_array($o['u'], ['kg', 'l'], true) && $o['val'] > 300 && $o['val'] < 30000;
            $flag[$i] = $sure ? ['est', 'Zgubiony przecinek: ' . $o['txt'] . '. Liczę ' . ar_money($o['eff'] / 100) . '.', $o['eff'] / 100]
                : ['bad', 'Liczba bez przecinka i „zł”, nie wiadomo, czy to ' . ar_money($o['eff']) . ', czy ' . ar_money($o['eff'] / 100) . '.', $o['eff'] / 100];
            continue;
        }
        // tylko jeden inny zapis i duża rozbieżność: nie wiadomo, który jest błędny
        if (count($any) === 1) {
            $y = $o['val'] / reset($any);
            $lim = AR_FAR * ar_slack($size, $sizes ? reset($sizes) : null);
            if ($y > $lim || $y < 1 / $lim) $flag[$i] = ['bad', 'Dwa zapisy tego produktu różnią się ' . number_format(max($y, 1 / $y), 1, ',', '') . ' raza i nie wiadomo, który jest dobry.', null];
        }
    }
    foreach ($flag as $i => [$st, $why, $pack]) {
        if ($st === 'est') ar_set_price($obs[$i], $pack, $why);
        else $obs[$i] = ar_bad($obs[$i], $why, $pack);
    }
    return $obs;
}

/** Wszystkie zapisy produktów po kontroli i zapisy promocji na marki. @return array{items:list<array>,brands:list<array>,groups:array} */
function ar_load(bool $fresh = false): array {
    static $memo = null;
    clearstatcache();
    $stamp = '';
    foreach (['groups', 'arch_fix', ...array_map(fn($m) => "arch-$m", arch_months())] as $f) $stamp .= @filemtime(data_dir() . "/$f.json") . '/' . @filesize(data_dir() . "/$f.json") . ' ';
    if (!$fresh && $memo !== null && $memo[0] === $stamp) return $memo[1];
    $db = groups_db();
    $index = group_index($db);
    $fixes = ar_fixes();
    $obs = []; $brands = []; $vars = [];
    foreach (arch_months() as $month) {
        foreach (jread("arch-$month", []) as $id => $r) {
            $id = (string)$id;
            if (($r['scope'] ?? 'item') !== 'item') { $brands[] = ['id' => $id] + $r; continue; }
            $place = group_place($db, $index, $r);
            $o = ar_observe($id, $r, $place, $fixes[$id] ?? null);
            if ($o['tk'] === '') $o['tk'] = trim(fold_text($o['name']));
            $o['gid'] = $place['gid'] ?? null;
            $o['per'] = !empty($place['per']);
            if ($place) {
                foreach ($vars[$o['gid']] ?? [] as $known) if (qty_same($known, $o['sig'])) { $o['sig'] = $known; break; }
                $vars[$o['gid']][$o['sig']] = $o['sig'];
                if ($place['warn'] && $o['st'] === 'ok' && $o['fix'] === null) $o = ar_bad($o, 'Niepewna gramatura: ' . $place['warn']['why'] . '.');
            }
            $obs[] = $o;
        }
    }
    // zapis bez gramatury dołącza do produktu o tych samych słowach, gdy ten ma tylko jedno opakowanie i cena pasuje
    $sizes = [];
    foreach ($obs as $o) if (!$o['gid'] && $o['q'] && $o['eff'] && $o['st'] === 'ok' && $o['sig'] !== 'zakres') $sizes[$o['tk']][$o['sig']][] = [$o['eff'], $o['q'], $o['u'], $o['n']];
    foreach ($obs as &$o) {
        if (!$o['gid'] && $o['u'] === 'item' && $o['sig'] === '' && $o['eff'] && $o['fix'] !== 'set' && count($sizes[$o['tk']] ?? []) === 1) {
            $sig = (string)array_key_first($sizes[$o['tk']]);
            $x = $o['eff'] / median(array_column($sizes[$o['tk']][$sig], 0));
            if ($x >= 0.4 && $x <= AR_FAR) {
                [, $q, $u, $n] = $sizes[$o['tk']][$sig][0];
                $o = ['sig' => $sig, 'u' => $u, 'q' => $q, 'n' => $n, 'val' => $o['eff'] / $q] + $o;
            }
        }
        $o['fam'] = $o['gid'] ? 'g:' . $o['gid'] . '|' . $o['u'] : $o['u'] . '|' . $o['tk'];
        $o['key'] = $o['fam'] . '|' . ($o['per'] ? '*' : $o['sig']);
    }
    unset($o);
    $memo = [$stamp, ['items' => ar_check($obs), 'brands' => $brands, 'groups' => $db['groups']]];
    return $memo[1];
}

/** Wynik kontroli dla oceny 1-10: zapisy pominięte i poprawione. Zapis tylko przy zmianie. */
function ar_quality_save(): int {
    $out = [];
    foreach (ar_load(true)['items'] as $o) {
        if ($o['st'] === 'bad') $out[$o['id']] = null;
        elseif ($o['st'] === 'est') $out[$o['id']] = round((float)$o['eff'], 2);
    }
    if (jread('arch_quality', null) != $out) locked(fn() => jwrite('arch_quality', $out));
    return count($out);
}

/** Zapis do porównania w ocenie 1-10 po kontroli; null = pominąć. */
function ar_quality_apply(array $r, string $id, array $quality): ?array {
    if (!array_key_exists($id, $quality)) return $r;
    if ($quality[$id] === null) return null;
    $suffix = price_suffix($r['price'] ?? null);
    unset($r['old_price'], $r['deal']);
    $r['price'] = ar_money((float)$quality[$id]) . ($suffix !== '' ? "/$suffix" : '');
    return $r;
}

/* ---------- statystyki ---------- */

/**
 * Zapisy -> promocje. Ta sama cena (do 2%) w tym samym sklepie, w terminach stykających się lub zachodzących na siebie,
 * to jedna promocja; przy kilku cenach od tego samego dnia liczy się najlepsza.
 * @param list<array{from:string,to:string,shop:?string,v:float,cond?:list<string>}> $rows
 */
function ar_terms(array $rows, bool $high = false, int $gap = 1): array {
    usort($rows, fn($a, $b) => strcmp($a['from'], $b['from']) ?: ($high ? $b['v'] <=> $a['v'] : $a['v'] <=> $b['v']));
    $out = []; $by = [];
    foreach ($rows as $r) {
        $s = (string)$r['shop'];
        $hit = null;
        foreach (array_reverse($by[$s] ?? []) as $i) {
            $t = $out[$i];
            $near = $r['from'] <= date('Y-m-d', strtotime($t['to'] . ' 12:00 +' . $gap . ' days'));
            if ($t['from'] === $r['from'] || ($near && abs($t['v'] - $r['v']) <= 0.02 * $t['v'])) { $hit = $i; break; }
        }
        if ($hit === null) { $by[$s][] = count($out); $out[] = ['from' => $r['from'], 'to' => $r['to'], 'shop' => $r['shop'], 'v' => round($r['v'], 4), 'cond' => $r['cond'] ?? []]; }
        elseif (abs($out[$hit]['v'] - $r['v']) <= 0.02 * $out[$hit]['v']) {
            $out[$hit]['to'] = max($out[$hit]['to'], $r['to']);
            if (count($r['cond'] ?? []) < count($out[$hit]['cond'])) $out[$hit]['cond'] = $r['cond'];
        }
    }
    return $out;
}

/**
 * Bieżąca promocja na tle pozostałych. „Zwykle” = mediana pozostałych promocji, bez bieżącej.
 * rel: 0 brak pewnej ceny, 1 jedna promocja, 2 dwie-trzy, 3 co najmniej cztery z trzech tygodni.
 */
function ar_stats(array $terms, string $today, bool $high = false, int $fresh = 0): array {
    $n = count($terms);
    if (!$n) return ['n' => 0, 'rel' => 0, 'state' => 'none', 'cur' => null, 'curT' => null, 'typ' => null, 'min' => null, 'max' => null, 'minT' => null, 'vs' => null, 'verdict' => ''];
    $better = fn($a, $b) => $high ? $b['v'] <=> $a['v'] : $a['v'] <=> $b['v'];
    $alive = date('Y-m-d', strtotime("$today 12:00 -$fresh days")); // oferta ze sklepu jest bieżąca jeszcze przez kilka dni od znalezienia
    $now = array_filter($terms, fn($t) => $t['from'] <= $today && $t['to'] >= $alive);
    $soon = array_filter($terms, fn($t) => $t['from'] > $today);
    $state = $now ? 'now' : ($soon ? 'soon' : 'past');
    $pool = $now ?: ($soon ?: $terms);
    if ($now) uasort($pool, fn($a, $b) => $better($a, $b) ?: strcmp($b['to'], $a['to']));
    elseif ($soon) uasort($pool, fn($a, $b) => strcmp($a['from'], $b['from']) ?: $better($a, $b));
    else uasort($pool, fn($a, $b) => strcmp($b['to'], $a['to']) ?: $better($a, $b));
    $ci = array_key_first($pool);
    $cur = $terms[$ci]['v'];
    $vals = array_column($terms, 'v');
    $rest = $terms; unset($rest[$ci]);
    $typ = $rest ? median(array_column($rest, 'v')) : null;
    $best = $high ? max($vals) : min($vals);
    $bi = null;
    foreach ($terms as $i => $t) if (abs($t['v'] - $best) < 0.0001) $bi = $i;
    $vs = $typ ? round(($cur - $typ) / $typ * 100, 1) : null;
    $gain = $vs === null ? 0 : ($high ? $vs : -$vs);
    $verdict = $vs === null ? '' : ($gain >= 3 ? (abs($cur - $best) <= 0.005 * $best ? 'best' : 'good') : ($gain > -3 ? 'same' : 'worse'));
    $first = min(array_column($terms, 'from')); $last = max(array_column($terms, 'from'));
    $span = (int)round((strtotime($last) - strtotime($first)) / 86400);
    return ['n' => $n, 'rel' => $n === 1 ? 1 : ($n >= 4 && $span >= 21 ? 3 : 2), 'state' => $state, 'cur' => $cur, 'curT' => $ci, 'typ' => $typ === null ? null : round($typ, 4),
        'min' => min($vals), 'max' => max($vals), 'minT' => $bi, 'vs' => $vs, 'verdict' => $verdict, 'first' => $first, 'last' => $last,
        'every' => $n >= 3 ? (int)round($span / max(1, count(array_unique(array_column($terms, 'from'))) - 1)) : null];
}

/** Nazwa bez gramatury, nawiasów i dopisków o opakowaniu. */
function ar_name(string $name): string {
    $s = (string)preg_replace('/\([^)]*\)?/u', ' ', $name);
    $s = (string)preg_replace(QTY_RE, ' ', $s);
    $s = (string)preg_replace('/(?<!\p{L})(?:różne rodzaje|opakowanie|opak\.?|\p{L}+osztuk|dwusztuk|sześciosztuk|butelka|puszka)(?!\p{L})/iu', ' ', $s);
    $s = trim((string)preg_replace(['/\s*,(?:\s*,)+/u', '/\s+/u', '/\s+,/u'], [',', ' ', ','], $s), " ,;:–-/");
    return mb_strlen($s) >= 3 ? $s : $name;
}

/** Produkty z gazetek ze statystykami. */
function archive_leaflets(): array {
    $today = date('Y-m-d');
    $db = ar_load();
    $by = [];
    foreach ($db['items'] as $o) $by[$o['key']][] = $o;
    $out = [];
    foreach ($by as $key => $list) {
        $grouped = $list[0]['gid'] !== null;
        // cena za kg lub litr, gdy tak się ten produkt sprzedaje albo gdy właściciel połączył różne opakowania
        $sig = $list[0]['per'] ? '*' : $list[0]['sig'];
        $u = $list[0]['u'];
        $byUnit = in_array($sig, ['*', 'kg', 'l'], true) || $list[0]['q'] === null && in_array($u, ['kg', 'l'], true);
        $rows = []; $pts = []; $shops = []; $regs = []; $names = []; $q = null; $fixed = 0; $bad = 0;
        foreach ($list as $o) {
            if (!empty($o['shop'])) $shops[(string)$o['shop']] = true;
            $v = $o['val'] === null ? null : ($byUnit || !$o['q'] ? $o['val'] : $o['val'] * $o['q']);
            if ($v !== null && $o['st'] !== 'bad') {
                $rows[] = ['from' => $o['from'], 'to' => $o['to'], 'shop' => $o['shop'], 'v' => $v, 'cond' => $o['cond']];
                $q ??= $o['q'];
                if ($o['old'] !== null && $o['eff']) $regs[] = $v * $o['old'] / $o['eff'];
            }
            if ($o['st'] === 'est') $fixed++; elseif ($o['st'] === 'bad') $bad++;
            $clean = ar_name($o['name']);
            $names[$clean] = max($names[$clean] ?? 0, count(array_intersect(explode(' ', $o['tk']), explode(' ', trim(fold_text($clean))))) * 1000 - mb_strlen($clean));
            $pts[] = [$o['id'], $o['from'], $o['to'], $o['shop'], $v === null ? null : round($v, 2), $o['txt'], $o['name'], $o['st'], $o['why'], $o['sug'], $o['fix'], $o['cond']];
        }
        usort($pts, fn($a, $b) => strcmp($a[1], $b[1]));
        arsort($names);
        $terms = ar_terms($rows);
        $label = $sig === '*' ? 'różne opakowania' : ($sig === '' ? '' : qty_label($sig));
        $out[] = ['key' => substr(sha1($key), 0, 12), 'fam' => substr(sha1($list[0]['fam']), 0, 12),
            'name' => $grouped ? (string)$db['groups'][$list[0]['gid']]['name'] : (string)array_key_first($names), 'pack' => $label, 'merged' => $grouped,
            'group' => (string)(array_key_first($shops) ?? 'sklep'), 'shops' => array_keys($shops), 'unit' => $byUnit ? "zł/$u" : 'zł',
            'pu' => !$byUnit && $q && in_array($u, ['kg', 'l', 'szt'], true) && $q != 1.0 ? ['q' => $q, 'u' => $u] : null,
            'reg' => $regs ? round(median($regs), 2) : null, 'fixed' => $fixed, 'bad' => $bad, 'terms' => $terms, 'pts' => $pts] + ar_stats($terms, $today)
            + ['first' => $pts[0][1], 'last' => $pts[count($pts) - 1][1]];
    }
    return $out;
}

/** Promocje na całe marki i kategorie: głębokość rabatu, osobno od cen produktów. */
function archive_brands(): array {
    $today = date('Y-m-d');
    $by = [];
    foreach (ar_load()['brands'] as $r) {
        $f = item_features($r);
        $k = $f['tk'] !== '' ? $f['tk'] : trim(fold_text((string)($r['name'] ?? '')));
        $by[$k][] = [$r, $f['val']];
    }
    $out = [];
    foreach ($by as $k => $list) {
        $rows = []; $pts = []; $shops = []; $name = '';
        foreach ($list as [$r, $v]) {
            if (!empty($r['shop'])) $shops[(string)$r['shop']] = true;
            $to = (string)($r['to'] ?? $r['from']);
            $cond = ar_conditions($r);
            if ($v !== null) $rows[] = ['from' => (string)$r['from'], 'to' => $to, 'shop' => $r['shop'] ?? null, 'v' => (float)$v, 'cond' => $cond];
            $txt = trim(implode(' · ', array_filter([(string)($r['price'] ?? ''), (string)($r['deal'] ?? '')], fn($s) => $s !== '')));
            $pts[] = [$r['id'], (string)$r['from'], $to, $r['shop'] ?? null, $v, $txt, (string)($r['name'] ?? ''), 'ok', '', null, null, $cond];
            $name = (string)(($r['applies_to'] ?? '') ?: ($r['name'] ?? ''));
        }
        usort($pts, fn($a, $b) => strcmp($a[1], $b[1]));
        $terms = ar_terms($rows, true);
        $out[] = ['key' => substr(sha1("m|$k"), 0, 12), 'fam' => '', 'name' => mb_strtoupper(mb_substr($name, 0, 1)) . mb_substr($name, 1), 'pack' => '', 'merged' => false,
            'group' => (string)(array_key_first($shops) ?? 'sklep'), 'shops' => array_keys($shops), 'unit' => '%', 'pu' => null, 'reg' => null, 'fixed' => 0, 'bad' => 0,
            'terms' => $terms, 'pts' => $pts] + ar_stats($terms, $today, true) + ['first' => $pts[0][1], 'last' => $pts[count($pts) - 1][1]];
    }
    return $out;
=======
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
>>>>>>> 4bfc744 (Lista zakupów: aktualne promocje z kilku sklepów w opisie, kolejność wg sklepu i grupy towarowej)
}
