<?php
declare(strict_types=1);
if (!defined('OKZ')) { http_response_code(403); exit; }

// Baza marek własnych marketów (ekran Więcej, „Marki własne marketów”). Dołączany z lib17.php.
//
// LFN_BRANDS (lib17) to marki o jednoznacznej pisowni: reguły same poprawiają ich zapis.
// LFN_BRANDS_MORE to marki o nazwach będących zwykłymi słowami (np. „Idealna”, „Queen”): trafiają tylko
// do podpowiedzi dla modelu i do sprawdzeń, reguły nie ruszają na ich podstawie nazw.
// data/lfbrands.json: {brands: wpisy właściciela, hidden: marki z listy wbudowanej usunięte przez właściciela}.

const LFN_SHOPS = ['Biedronka', 'Lidl', 'Aldi', 'Kaufland', 'Netto', 'Dino', 'Carrefour', 'Auchan'];

const LFN_BRANDS_MORE = [
    'Delikate' => ['Biedronka', []], 'Eden' => ['Biedronka', []], 'Elly' => ['Biedronka', []], 'Femina' => ['Biedronka', []], 'Kitty' => ['Biedronka', []],
    'Kraft' => ['Biedronka', []], 'Linda' => ['Biedronka', []], 'Madero' => ['Biedronka', []], 'Magnetic' => ['Biedronka', []], 'Maxi Natural' => ['Biedronka', []],
    'Queen' => ['Biedronka', []], 'Ultra' => ['Biedronka', []], 'activpet' => ['Biedronka', ['active pet']], 'Dla Pupila' => ['Biedronka', []],
    'Piratki' => ['Lidl', []],
    'Sereno' => ['Netto', []], 'La Campagna' => ['Netto', []], 'Sztuka Mięsa' => ['Netto', []], 'Adventure' => ['Netto', []], 'Bergio' => ['Netto', []], 'Maduko' => ['Netto', []],
    'Brewer' => ['Dino', []], 'Browarne' => ['Dino', []], 'Idealna' => ['Dino', []], 'Jazz' => ['Dino', []], 'Krasula' => ['Dino', []], 'Koźlak' => ['Dino', []], 'Liff' => ['Dino', []],
    'Cucina' => ['Aldi', []], 'River' => ['Aldi', []],
];

// Lista marek własnych od właściciela (sieć => marka => kategoria), w jego kolejności.
const LFN_BRAND_CATS = [
    'Biedronka' => [
        'Mleczna Dolina' => 'Nabiał',
        'Tola' => 'Nabiał',
        'Tolonis' => 'Nabiał',
        'Musline' => 'Nabiał',
        'Desella' => 'Desery',
        'Bon Crème' => 'Nabiał',
        'Delikate' => 'Sery/nabiał',
        'Światowid' => 'Sery',
        'Kraina Wędlin' => 'Wędliny',
        'Kraina Mięs' => 'Mięso',
        'Marinero' => 'Ryby',
        'Kraina Mroźna' => 'Mrożonki',
        'Fruvita' => 'Owoce, warzywa, soki',
        'BakaD\'Or' => 'Bakalie',
        'Magnetic' => 'Słodycze',
        'Madero' => 'Sosy',
        'Pieczywo' => 'Pieczywo',
        'Donatello' => 'Pizza',
        'Zupy z Naszej Kuchni' => 'Dania gotowe',
        'Cafe d\'Or' => 'Kawa',
        'Remsey' => 'Herbata',
        'Green Hills' => 'Herbata',
        'Polaris' => 'Woda',
        'Be Power' => 'Energetyki',
        'goBIO' => 'Bio',
        'Go Active' => 'Proteinowe',
        'Go Vege' => 'Wegańskie',
        'Vital Fresh' => 'Zdrowa żywność',
        'Ultra' => 'Inne',
        'Maxi Natural' => 'Inne',
        'Meltie' => 'Inne',
        'Marletto' => 'Inne spożywcze',
        'Kraft' => 'Inne spożywcze',
        'Tom & Rose' => 'Inne spożywcze',
        'Eden' => 'Inne spożywcze',
        'Elly' => 'Inne spożywcze',
        'Baitz' => 'Inne',
        'Delta Q' => 'Inne',
        'Linda' => 'Inne',
        'BiedroNOWE' => 'Inne',
        'tuBiedronka' => 'Inne',
        'UltraVital' => 'Inne',
        'Dada' => 'Dziecko',
        'Queen' => 'Papier, higiena',
        'Femina' => 'Higiena',
        'Be Beauty Care' => 'Kosmetyki',
        'Niuqi' => 'Włosy',
        'Dla pupila' => 'Zwierzęta',
        'Active Pet' => 'Zwierzęta',
        'Kitty' => 'Zwierzęta',
        'Hoffen' => 'Małe AGD',
        'Niteo' => 'Narzędzia',
        'Smukee' => 'Tekstylia',
        'MG Home' => 'Garnki',
    ],
    'Lidl' => [
        'Pilos' => 'Nabiał',
        'Pilos Pure' => 'Nabiał',
        'Pikok' => 'Wędliny',
        'Ryneczek Lidla' => 'Owoce i warzywa',
        'Piekarnia Lidla' => 'Pieczywo',
        'Cukiernia Lidla' => 'Ciasta',
        'Kuchnia Lidla' => 'Dania gotowe',
        'Deska Serów Lidla' => 'Sery',
        'Regionalne Szlaki' => 'Produkty regionalne',
        'Alesto' => 'Bakalie',
        'Crownfield' => 'Płatki',
        'Freshona' => 'Mrożonki',
        'Solevita' => 'Soki',
        'Fin Carre' => 'Słodycze',
        'J.D. Gross' => 'Słodycze',
        'Bon Gelati' => 'Lody',
        'Gelatelli' => 'Lody',
        'Bellarom Barista' => 'Kawa',
        'Lord Nelson' => 'Herbata',
        'Argus' => 'Piwo',
        'Perlenbacher' => 'Piwo',
        'Vemondo' => 'Wegańskie',
        'Piratki' => 'Dziecko spożywcze',
        'Orlando Pure Taste' => 'Spożywcze',
        'Saguaro' => 'Spożywcze',
        'Cien' => 'Kosmetyki',
        'W5' => 'Chemia',
        'Formil' => 'Chemia',
        'AquaPur' => 'Dom',
        'Lupilu' => 'Dziecko',
        'Pepperts' => 'Dziecko',
        'Playtive' => 'Zabawki',
        'Esmara' => 'Odzież damska',
        'Livergy' => 'Odzież męska',
        'Crivit' => 'Sport',
        'Rocktrail' => 'Outdoor',
        'Topmove' => 'Sport',
        'Parkside' => 'Narzędzia',
        'Ernesto' => 'Kuchnia',
        'Grillmester' => 'Grill',
        'Crelando' => 'Dom',
        'Livarno Home' => 'Dom',
        'Livarno Lux' => 'Oświetlenie',
        'SilverCrest' => 'AGD',
        'Monsieur Cuisine' => 'AGD',
        'Tronic' => 'Elektronika',
    ],
    'Aldi' => [
        'Milsani' => 'Nabiał',
        'Lyttos' => 'Sery greckie',
        'Wędliniarnia' => 'Wędliny',
        'Mięsne Specjały' => 'Mięso',
        'Hofburger' => 'Mięso',
        'Wesoły Kurnik' => 'Jajka',
        'Golden Seafood' => 'Ryby',
        'All Seasons' => 'Owoce i warzywa',
        'La Finesse' => 'Dania gotowe',
        'Daylicious' => 'Sałatki',
        'Back Family' => 'Pieczenie',
        'Albona' => 'Pieczenie',
        'Dobre Plony' => 'Mąki, kasze',
        'Bellasan' => 'Oleje',
        'Delikato' => 'Sosy',
        'Le Gusto' => 'Przyprawy',
        'Cucina' => 'Kuchnia włoska',
        'Asia Green Garden' => 'Kuchnia azjatycka',
        'Golden Bridge' => 'Śniadania',
        'Grandessa' => 'Dżemy, miody',
        'Choceur' => 'Czekolada',
        'Moser Roth' => 'Czekolada',
        'Biscotto' => 'Słodycze',
        'Sweet Land' => 'Słodycze',
        'Sun Snacks' => 'Przekąski',
        'Trader Joe\'s' => 'Orzechy',
        'Mucci' => 'Lody',
        'Barissimo' => 'Kawa',
        'Westminster' => 'Herbata',
        'rio d\'oro' => 'Soki',
        'River' => 'Napoje',
        'Santa Marta' => 'Woda',
        'My Vay' => 'Wegańskie',
        'Bio' => 'Bio',
        'Gourmet Finest Cuisine' => 'Delikatesy',
        'BBQ' => 'Grill',
        'Cachet' => 'Zwierzęta',
        'Romeo' => 'Zwierzęta',
        'Mamia' => 'Dziecko',
        'Lacura' => 'Kosmetyki',
        'Kokett' => 'Higiena',
        'Satessa' => 'Higiena',
        'Tandil' => 'Pranie',
        'Putzmeister' => 'Sprzątanie',
        'Clinair' => 'Sprzątanie',
        'Mister Fresh' => 'Odświeżacze',
        'Alio' => 'Zmywanie',
        'Calix' => 'Znicze',
        'Folia' => 'Dom',
        'Ferrex' => 'Narzędzia',
        'Toylino' => 'Zabawki',
    ],
    'Kaufland' => [
        'K-Classic' => 'Główna marka (2000+ produktów)',
        'K-Favourites' => 'Przyjemności',
        'K-Gold Edition' => 'Premium',
        'K-Bio Organic' => 'Bio',
        'K-Plant Based' => 'Wegańskie',
        'K-Free' => 'Bez glutenu i laktozy',
        'K-Stąd Takie Dobre' => 'Polskie dania',
        'K-Stoisko Mięsne' => 'Mięso',
        'K-to go' => 'Dania na wynos',
        'K-Blue Bay' => 'Ryby',
        'Countryside' => 'Spożywcze',
        'Crazy Wolf' => 'Energetyki',
        'K-Carinura' => 'Zwierzęta',
        'Bevola' => 'Kosmetyki',
        'Kuniboo' => 'Odzież dziecięca',
    ],
    'Netto' => [
        'Doceń polskie' => 'Linia polska',
        'Rajski skład' => 'Spożywcze',
        'Miletto' => 'Nabiał',
        'Maduro' => 'Sery',
        'Bergio' => 'Wędliny',
        'Prosto z zagrody' => 'Spożywcze',
    ],
];

// Pozycje z listy, które są zwykłymi słowami: widać je w tabeli, ale nie biorą udziału w sprawdzaniu nazw.
const LFN_BRANDS_GENERIC = ['Pieczywo', 'Bio', 'BBQ', 'Folia'];

/** @return array{brands:list<array{name:string,shop:string,alias:list<string>}>,hidden:list<string>} */
function lfn_brand_store(): array {
    $d = jread('lfbrands', []);
    $d = is_array($d) ? $d : [];
    return ['brands' => array_values(array_filter((array)($d['brands'] ?? []), fn($b) => is_array($b) && !empty($b['name']))),
        'hidden' => array_values(array_filter((array)($d['hidden'] ?? []), 'is_string'))];
}

function lfn_brand_id(string $name): string { return trim(fold_text($name)); }

/** Cała baza: lista z kategoriami, marki wbudowane i wpisy właściciela. Klucz: nazwa. @return array<string,array{shop:string,cat:string,alias:list<string>,custom:bool,generic:bool}> */
function lfn_brand_db(): array {
    $s = lfn_brand_store();
    $hidden = array_fill_keys(array_map('lfn_brand_id', $s['hidden']), true);
    $code = [];
    foreach (LFN_BRANDS + LFN_BRANDS_MORE as $name => [$shop, $alias]) $code[lfn_brand_id((string)$name)] = [(string)$name, $shop, $alias];
    // inne zapisy tej samej marki w kodzie i na liście
    foreach (['be beauty care' => 'be beauty', 'active pet' => 'activpet'] as $listed => $known) {
        if (isset($code[$known])) { $code[$listed] = [null, $code[$known][1], array_merge([$code[$known][0]], $code[$known][2])]; unset($code[$known]); }
    }
    $out = [];
    $ids = [];
    $put = function (string $name, string $shop, string $cat, array $alias, bool $custom) use (&$out, &$ids) {
        $id = lfn_brand_id($name);
        if (isset($ids[$id])) { $cat = $cat !== '' ? $cat : $out[$ids[$id]]['cat']; unset($out[$ids[$id]]); }
        $out[$name] = ['shop' => $shop, 'cat' => $cat, 'alias' => $alias, 'custom' => $custom,
            'generic' => !$custom && in_array($name, LFN_BRANDS_GENERIC, true)];
        $ids[$id] = $name;
    };
    foreach (LFN_BRAND_CATS as $shop => $list) foreach ($list as $name => $cat) {
        $id = lfn_brand_id((string)$name);
        [$canon, , $alias] = $code[$id] ?? [null, '', []];
        unset($code[$id]);
        if (!isset($hidden[$id])) $put($canon ?? (string)$name, $shop, $cat, $alias, false);
    }
    foreach ($code as $id => [$canon, $shop, $alias]) if ($canon !== null && !isset($hidden[$id])) $put($canon, $shop, '', $alias, false);
    foreach (lfn_brand_store()['brands'] as $b) {
        $put((string)$b['name'], (string)($b['shop'] ?? ''), (string)($b['cat'] ?? ''), array_values((array)($b['alias'] ?? [])), true);
    }
    return $out;
}

/** Dodaje markę albo zmienia istniejącą o tej nazwie. @return ?string błąd */
function lfn_brand_add(string $name, string $shop, string $alias, string $cat = ''): ?string {
    $clean = fn(string $s) => trim((string)preg_replace('/[\s|]+/u', ' ', $s));
    $name = $clean($name);
    $shop = $clean($shop);
    $cat = mb_substr($clean($cat), 0, 60);
    if (mb_strlen($name) < 2 || mb_strlen($name) > 60) return 'Nazwa marki: od 2 do 60 znaków.';
    if (mb_strlen($shop) > 40) return 'Nazwa marketu jest za długa.';
    $variants = array_slice(array_values(array_filter(array_map($clean, explode(',', $alias)), fn($x) => mb_strlen($x) >= 2 && mb_strlen($x) <= 60)), 0, 12);
    $err = locked(function () use ($name, $shop, $variants, $cat): ?string {
        $s = lfn_brand_store();
        $id = lfn_brand_id($name);
        $s['brands'] = array_values(array_filter($s['brands'], fn($b) => lfn_brand_id((string)$b['name']) !== $id));
        if (count($s['brands']) >= 300) return 'Najwyżej 300 własnych wpisów.';
        $s['brands'][] = ['name' => $name, 'shop' => $shop, 'cat' => $cat, 'alias' => $variants];
        $s['hidden'] = array_values(array_filter($s['hidden'], fn($h) => lfn_brand_id($h) !== $id));
        jwrite('lfbrands', $s);
        return null;
    });
    lfn_brand_patterns(true);
    return $err;
}

/** Usuwa wpis właściciela; markę z listy wbudowanej ukrywa. */
function lfn_brand_remove(string $name): bool {
    $id = lfn_brand_id($name);
    $ok = (bool)locked(function () use ($id): bool {
        $s = lfn_brand_store();
        $n = count($s['brands']);
        $s['brands'] = array_values(array_filter($s['brands'], fn($b) => lfn_brand_id((string)$b['name']) !== $id));
        $found = count($s['brands']) !== $n;
        $base_names = array_keys(LFN_BRANDS + LFN_BRANDS_MORE);
        foreach (LFN_BRAND_CATS as $list) $base_names = array_merge($base_names, array_keys($list));
        foreach ($base_names as $base) {
            if (lfn_brand_id((string)$base) === $id && !in_array((string)$base, $s['hidden'], true)) { $s['hidden'][] = (string)$base; $found = true; }
        }
        if ($found) jwrite('lfbrands', $s);
        return $found;
    });
    lfn_brand_patterns(true);
    return $ok;
}

function lfn_brand_restore(string $name): bool {
    $ok = (bool)locked(function () use ($name): bool {
        $s = lfn_brand_store();
        $n = count($s['hidden']);
        $s['hidden'] = array_values(array_filter($s['hidden'], fn($h) => $h !== $name));
        if (count($s['hidden']) === $n) return false;
        jwrite('lfbrands', $s);
        return true;
    });
    lfn_brand_patterns(true);
    return $ok;
}

/** Dane dla ekranu z markami. */
function lfn_brand_list(): array {
    $rows = [];
    foreach (lfn_brand_db() as $name => $b) $rows[] = ['name' => (string)$name] + $b;
    return ['brands' => $rows, 'hidden' => lfn_brand_store()['hidden'], 'shops' => LFN_SHOPS];
}

/** Marki z bazy występujące w tekście (całe słowa, bez względu na wielkość liter i ogonki). @return list<string> */
function lfn_brands_in(string $text): array {
    static $db = null, $stamp = null;
    $now = json_encode(lfn_brand_store());
    if ($stamp !== $now) { $stamp = $now; $db = lfn_brand_db(); }
    $hay = ' ' . trim(fold_text($text)) . ' ';
    $out = [];
    foreach ($db as $name => $b) {
        if ($b['generic']) continue;
        foreach (array_merge([(string)$name], $b['alias']) as $sp) {
            $needle = trim(fold_text((string)$sp));
            if ($needle !== '' && str_contains($hay, " $needle ")) { $out[] = (string)$name; break; }
        }
    }
    return $out;
}

/** Czy propozycja gubi markę własną obecną w starej nazwie. @return ?string nazwa zgubionej marki */
function lfn_brand_lost(string $old, string $new): ?string {
    $have = lfn_brands_in($new);
    foreach (lfn_brands_in($old) as $b) if (!in_array($b, $have, true)) return $b;
    return null;
}

/** Usuwa z propozycji markę z bazy, której nie ma ani w starej nazwie, ani w polu „marka” (także w przekręconej formie). */
function lfn_brand_unadd(array $it, string $new): string {
    $have = lfn_brands_in((string)$it['name'] . ' ' . (string)($it['brand'] ?? ''));
    $db = null;
    $out = $new;
    foreach (lfn_brands_in($new) as $b) {
        if (in_array($b, $have, true)) continue;
        preg_match_all('/\p{L}{3,}/u', $b, $m);
        if (!$m[0] || count(lfn_added($it, $b)) !== count($m[0])) continue; // część słów marki była w starej nazwie: to poprawka pisowni
        $db ??= lfn_brand_db();
        foreach (array_merge([$b], $db[$b]['alias'] ?? []) as $sp) {
            $out = (string)preg_replace('/(?<![\p{L}\p{N}])' . preg_quote((string)$sp, '/') . '(?![\p{L}\p{N}])/iu', '', $out);
        }
    }
    if ($out === $new) return $new;
    $out = trim((string)preg_replace('/\s+/u', ' ', $out), " \t-,");
    return $out === '' ? $new : $out;
}

/** Marki sklepów z paczki, do promptu modelu. @param list<string> $shops @return array<string,array<string,list<string>>> sklep => kategoria => marki */
function lfn_brands_for(array $shops): array {
    $want = [];
    foreach ($shops as $s) $want[lfn_brand_id($s)] = $s;
    $out = [];
    foreach (lfn_brand_db() as $name => $b) {
        if ($b['generic']) continue;
        $cat = $b['cat'] !== '' ? $b['cat'] : 'inne';
        if (isset($want[lfn_brand_id($b['shop'])])) $out[$b['shop']][$cat][] = (string)$name;
        elseif ($b['shop'] === '' && $b['custom']) $out['bez sieci'][$cat][] = (string)$name;
    }
    return $out;
}
