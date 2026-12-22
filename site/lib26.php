<?php
declare(strict_types=1);
if (!defined('OKZ')) { http_response_code(403); exit; }

// Pomijane kategorie: produkty z gazetek, których nie chcesz zbierać (np. karma dla zwierząt).
// Przy imporcie PDF takie pozycje są na starcie odznaczone. Kategoria to nazwa i lista słów (data/skipcats.json).
// Słowo pasuje do początku słowa w nazwie, bez względu na ogonki i wielkość liter: „karm” łapie karma, karmy, karmę.

const SKIPCAT_MAX = 40;
const SKIPCAT_WORDS_MAX = 80;

const SKIPCAT_DEFAULT = [[
    'id' => 'karma', 'name' => 'Karma dla zwierząt', 'on' => true,
    'words' => ['karma', 'karmy', 'karmę', 'dla kota', 'dla kotów', 'dla psa', 'dla psów', 'dla zwierząt', 'dla szczeniąt', 'dla kociąt',
        'żwirek', 'whiskas', 'pedigree', 'felix', 'sheba', 'kitekat', 'friskies', 'purina', 'chappi', 'saszetki dla'],
]];

/** @return list<array{id:string,name:string,on:bool,words:list<string>}> */
function skipcat_list(): array {
    $d = jread('skipcats', null);
    if (!is_array($d)) return SKIPCAT_DEFAULT;
    $out = [];
    foreach ($d as $c) {
        if (!is_array($c) || !is_string($c['name'] ?? null) || !is_array($c['words'] ?? null)) continue;
        $out[] = ['id' => (string)($c['id'] ?? ''), 'name' => $c['name'], 'on' => ($c['on'] ?? true) !== false,
            'words' => array_values(array_filter($c['words'], 'is_string'))];
    }
    return $out;
}

/** Słowa z tekstu: po przecinku lub w osobnych wierszach; bez pustych i powtórzeń. */
function skipcat_words(string $t): array {
    $seen = [];
    foreach (preg_split('/[,;\n]+/u', $t) ?: [] as $w) {
        $w = trim((string)preg_replace('/\s+/u', ' ', $w));
        $k = trim(fold_text($w));
        if ($k === '' || mb_strlen($k) < 3 || isset($seen[$k])) continue;
        $seen[$k] = mb_substr($w, 0, 40);
        if (count($seen) >= SKIPCAT_WORDS_MAX) break;
    }
    return array_values($seen);
}

/** Dodaje (bez id) albo zmienia kategorię. Zwraca [lista, błąd]. */
function skipcat_save(string $id, string $name, string $words, ?bool $on = null): array {
    $name = trim((string)preg_replace('/\s+/u', ' ', $name));
    $w = skipcat_words($words);
    if ($name === '') return [null, 'Wpisz nazwę kategorii.'];
    if (!$w) return [null, 'Wpisz co najmniej jedno słowo (min. 3 litery), po przecinku.'];
    return [locked(function () use ($id, $name, $w, $on) {
        $list = skipcat_list();
        $at = null;
        foreach ($list as $i => $c) if ($id !== '' && $c['id'] === $id) $at = $i;
        if ($at === null) {
            if (count($list) >= SKIPCAT_MAX) return [null, 'Za dużo kategorii.'];
            $list[] = ['id' => 'c' . bin2hex(random_bytes(3)), 'name' => mb_substr($name, 0, 60), 'on' => $on ?? true, 'words' => $w];
        } else {
            $list[$at] = ['name' => mb_substr($name, 0, 60), 'words' => $w, 'on' => $on ?? $list[$at]['on']] + $list[$at];
        }
        jwrite('skipcats', $list);
        return $list;
    }), null];
}

function skipcat_toggle(string $id, bool $on): ?array {
    return locked(function () use ($id, $on) {
        $list = skipcat_list(); $hit = false;
        foreach ($list as &$c) if ($c['id'] === $id) { $c['on'] = $on; $hit = true; }
        unset($c);
        if (!$hit) return null;
        jwrite('skipcats', $list);
        return $list;
    });
}

function skipcat_remove(string $id): ?array {
    return locked(function () use ($id) {
        $list = skipcat_list();
        $new = array_values(array_filter($list, fn($c) => $c['id'] !== $id));
        if (count($new) === count($list)) return null;
        jwrite('skipcats', $new);
        return $new;
    });
}

/** Nazwa pierwszej włączonej kategorii, do której pasuje nazwa produktu, albo ''. */
function skipcat_match(string $name, ?array $cats = null): string {
    $text = fold_text($name);
    foreach ($cats ?? skipcat_list() as $c) {
        if (!$c['on']) continue;
        foreach ($c['words'] as $w) {
            $k = trim(fold_text($w));
            if ($k !== '' && str_contains($text, ' ' . $k)) return $c['name'];
        }
    }
    return '';
}

/** Dla listy nazw: nazwa kategorii albo '' na każdą pozycję. */
function skipcat_mask(array $names): array {
    $cats = skipcat_list();
    return array_map(fn($n) => skipcat_match((string)$n, $cats), array_values($names));
}
