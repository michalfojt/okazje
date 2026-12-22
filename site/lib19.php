<?php
declare(strict_types=1);
if (!defined('OKZ')) { http_response_code(403); exit; }

// Baza marek własnych marketów (ekran Więcej, „Marki własne marketów”). Dołączany z lib17.php.
//
// LFN_BRANDS (lib17) to marki o jednoznacznej pisowni: reguły same poprawiają ich zapis.
// LFN_BRANDS_MORE to marki o nazwach będących zwykłymi słowami (np. „Idealna”, „Queen”): trafiają tylko
// do podpowiedzi dla modelu i do sprawdzeń, reguły nie ruszają na ich podstawie nazw.
// data/lfbrands.json: {brands: wpisy właściciela, hidden: marki z listy wbudowanej usunięte przez właściciela}.

const LFN_SHOPS = ['Biedronka', 'Lidl', 'Kaufland', 'Netto', 'Dino', 'Aldi', 'Carrefour', 'Auchan'];

const LFN_BRANDS_MORE = [
    'Delikate' => ['Biedronka', []], 'Eden' => ['Biedronka', []], 'Elly' => ['Biedronka', []], 'Femina' => ['Biedronka', []], 'Kitty' => ['Biedronka', []],
    'Kraft' => ['Biedronka', []], 'Linda' => ['Biedronka', []], 'Madero' => ['Biedronka', []], 'Magnetic' => ['Biedronka', []], 'Maxi Natural' => ['Biedronka', []],
    'Queen' => ['Biedronka', []], 'Ultra' => ['Biedronka', []], 'activpet' => ['Biedronka', ['active pet']], 'Dla Pupila' => ['Biedronka', []],
    'Piratki' => ['Lidl', []],
    'Sereno' => ['Netto', []], 'La Campagna' => ['Netto', []], 'Sztuka Mięsa' => ['Netto', []], 'Adventure' => ['Netto', []], 'Bergio' => ['Netto', []], 'Maduko' => ['Netto', []],
    'Brewer' => ['Dino', []], 'Browarne' => ['Dino', []], 'Idealna' => ['Dino', []], 'Jazz' => ['Dino', []], 'Krasula' => ['Dino', []], 'Koźlak' => ['Dino', []], 'Liff' => ['Dino', []],
    'Cucina' => ['Aldi', []], 'River' => ['Aldi', []],
];

/** @return array{brands:list<array{name:string,shop:string,alias:list<string>}>,hidden:list<string>} */
function lfn_brand_store(): array {
    $d = jread('lfbrands', []);
    $d = is_array($d) ? $d : [];
    return ['brands' => array_values(array_filter((array)($d['brands'] ?? []), fn($b) => is_array($b) && !empty($b['name']))),
        'hidden' => array_values(array_filter((array)($d['hidden'] ?? []), 'is_string'))];
}

function lfn_brand_id(string $name): string { return trim(fold_text($name)); }

/** Cała baza: wpisy właściciela nadpisują wbudowane. @return array<string,array{shop:string,alias:list<string>,custom:bool}> klucz: nazwa */
function lfn_brand_db(): array {
    $s = lfn_brand_store();
    $hidden = array_fill_keys(array_map('lfn_brand_id', $s['hidden']), true);
    $out = [];
    $ids = [];
    foreach (LFN_BRANDS + LFN_BRANDS_MORE as $name => [$shop, $alias]) {
        $id = lfn_brand_id((string)$name);
        if (isset($hidden[$id])) continue;
        $out[(string)$name] = ['shop' => $shop, 'alias' => $alias, 'custom' => false];
        $ids[$id] = (string)$name;
    }
    foreach (lfn_brands_custom() as $name => [$shop, $alias]) {
        $id = lfn_brand_id((string)$name);
        if (isset($ids[$id])) unset($out[$ids[$id]]);
        $out[(string)$name] = ['shop' => $shop, 'alias' => $alias, 'custom' => true];
        $ids[$id] = (string)$name;
    }
    return $out;
}

/** Dodaje markę albo zmienia istniejącą o tej nazwie. @return ?string błąd */
function lfn_brand_add(string $name, string $shop, string $alias): ?string {
    $clean = fn(string $s) => trim((string)preg_replace('/[\s|]+/u', ' ', $s));
    $name = $clean($name);
    $shop = $clean($shop);
    if (mb_strlen($name) < 2 || mb_strlen($name) > 60) return 'Nazwa marki: od 2 do 60 znaków.';
    if (mb_strlen($shop) > 40) return 'Nazwa marketu jest za długa.';
    $variants = array_slice(array_values(array_filter(array_map($clean, explode(',', $alias)), fn($x) => mb_strlen($x) >= 2 && mb_strlen($x) <= 60)), 0, 12);
    $err = locked(function () use ($name, $shop, $variants): ?string {
        $s = lfn_brand_store();
        $id = lfn_brand_id($name);
        $s['brands'] = array_values(array_filter($s['brands'], fn($b) => lfn_brand_id((string)$b['name']) !== $id));
        if (count($s['brands']) >= 300) return 'Najwyżej 300 własnych wpisów.';
        $s['brands'][] = ['name' => $name, 'shop' => $shop, 'alias' => $variants];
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
        foreach (array_keys(LFN_BRANDS + LFN_BRANDS_MORE) as $base) {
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

/** Marki sklepów z paczki, do promptu modelu. @param list<string> $shops @return array<string,list<string>> */
function lfn_brands_for(array $shops): array {
    $want = [];
    foreach ($shops as $s) $want[lfn_brand_id($s)] = $s;
    $out = [];
    foreach (lfn_brand_db() as $name => $b) {
        if (isset($want[lfn_brand_id($b['shop'])])) $out[$b['shop']][] = (string)$name;
        elseif ($b['shop'] === '' && $b['custom']) $out['inne'][] = (string)$name;
    }
    return $out;
}
