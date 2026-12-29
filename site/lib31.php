<?php
declare(strict_types=1);
if (!defined('OKZ')) { http_response_code(403); exit; }

// „Nie interesuje mnie” przy ofertach z zakładki Okazje (data/noint.json).
//
// Oznaczona oferta (i ta sama z innego sklepu) znika z listy. Przez NI_DAYS dni oferty tego samego
// rodzaju (np. „słuchawki”) są pokazywane o połowę rzadziej, a po dwóch i więcej oznaczeniach
// co czwarta. „Nie proponuj więcej” (tylko na liście ukrytych) wycina cały rodzaj na stałe.
// Oferty z „notatek iPhone” też można ukryć, ale oznaczenia zwykłych ofert ich nie przerzedzają
// (to rzeczy, które sam dodałeś). „Chcę to mieć” nic z tego nie dotyczy.

require_once __DIR__ . '/lib3.php';
require_once __DIR__ . '/lib8.php';

const NI_DAYS = 30;
const NI_MAX = 2000;
const NI_KEEP = ['chce-to'];       // WISH_CAT
const NI_OWN = 'notatki-iphone';   // NOTES_CAT

/** Rodzaje: nazwa => początki słów (tekst po fold_text). W tytule wygrywa trafienie najbliżej początku. */
const NI_TYPES = [
    'etui i pokrowce' => 'etui|pokrow|case|futeral',
    'uchwyty i podstawki' => 'uchwyt|podstawk|stojak|mount|stand',
    'kable i adaptery' => 'kabel|kabl|przewod|adapter|przejsciow|hub',
    'ładowarki i zasilanie' => 'ladowar|zasilacz|powerbank|charger|ups ',
    'akumulatory i baterie' => 'akumulator|bateri',
    'słuchawki' => 'sluchawk|airpods|earbuds|buds |headset|headphone',
    'głośniki' => 'glosnik|soundbar|homepod|speaker',
    'zegarki i opaski' => 'zegarek|smartwatch|watch|smartband|opaska sport',
    'telefony' => 'telefon|smartfon|iphone',
    'tablety i czytniki' => 'tablet|ipad|czytnik e|kindle',
    'laptopy' => 'laptop|notebook|macbook|ultrabook',
    'komputery' => 'komputer|mini pc|minipc|mac mini|mac studio|imac|nuc ',
    'monitory' => 'monitor',
    'telewizory' => 'telewizor|tv ',
    'klawiatury' => 'klawiatur|keyboard',
    'myszy' => 'mysz|myszk|mouse|trackpad|gladzik',
    'dyski i pamięci' => 'dysk|ssd|hdd|pendrive|karta pamieci|microsd|pamiec ram|ram ',
    'serwery NAS' => 'nas |serwer',
    'sprzęt sieciowy' => 'router|switch|przelacznik|access point|punkt dostepu|mesh|firewall',
    'karty graficzne i podzespoły' => 'karta graficzna|geforce|radeon|procesor|plyta glowna|obudowa',
    'drukarki' => 'drukark|filament|toner|tusz',
    'kamery i monitoring' => 'kamer|wideodomofon|dzwonek',
    'aparaty i obiektywy' => 'aparat|obiektyw|gimbal|statyw|gopro|dron',
    'oświetlenie' => 'zarowk|lampa|lampk|tasma led|oswietl|naswietlacz',
    'czujniki i sterowanie domem' => 'czujnik|gniazdk|przekaznik|termostat|glowica|zamek',
    'odkurzacze' => 'odkurzacz|robot sprzatajacy',
    'oczyszczacze i klimat' => 'oczyszczacz|nawilzacz|wentylator|klimatyzator|grzejnik',
    'wiertarki i wkrętarki' => 'wiertark|wkretark|mlotowiertark|klucz udarowy',
    'piły i szlifierki' => 'pila |pily |pilark|szlifierk|frezark|strug',
    'kosiarki i sprzęt do trawy' => 'kosiark|podkaszark|wertykulator|aerator',
    'sprzęt ogrodowy' => 'dmuchaw|sekator|nozyce|glebogryzark|rebak|opryskiwacz|waz ogrodowy|nawadnia',
    'myjki' => 'myjk',
    'narzędzia ręczne i zestawy' => 'zestaw narzedzi|zestaw kluczy|klucz|wkretak|skrzynka narzedziowa|multitool',
];

function ni_all(): array {
    $d = jread('noint', []);
    return is_array($d['items'] ?? null) ? $d['items'] : [];
}

/** Rodzaj oferty po tytule albo '' gdy nieznany. */
function ni_type(string $title): string {
    $t = fold_text($title);
    $best = ''; $at = PHP_INT_MAX;
    foreach (NI_TYPES as $name => $stems) {
        if (preg_match('/ (?:' . $stems . ')/', $t, $m, PREG_OFFSET_CAPTURE) && $m[0][1] < $at) { $at = $m[0][1]; $best = $name; }
    }
    return $best;
}

/** Ta sama rzecz, choć inny adres: te same liczby i warianty w nazwie oraz większość słów. */
function ni_same(array $mark, array $o): bool {
    if (($mark['id'] ?? '') === ($o['id'] ?? '')) return true;
    $a = hist_tokens((string)($mark['title'] ?? ''));
    $b = hist_tokens((string)($o['title'] ?? ''));
    return $a['sig'] === $b['sig'] && hist_similarity($a, $b) >= 0.6;
}

/** Ten sam rodzaj; gdy rodzaju nie da się nazwać, liczy się podobna nazwa w tej samej kategorii. */
function ni_kin(array $mark, array $o, string $type): bool {
    if (($mark['type'] ?? '') !== '') return $mark['type'] === $type;
    return ($mark['category'] ?? '') === ($o['category'] ?? '')
        && hist_similarity(hist_tokens((string)($mark['title'] ?? '')), hist_tokens((string)($o['title'] ?? ''))) >= 0.4;
}

function ni_hidden(array $o, array $marks, ?int $now = null): bool {
    if (in_array($o['category'] ?? '', NI_KEEP, true)) return false;
    $now ??= time();
    $type = ni_type((string)($o['title'] ?? ''));
    $fresh = 0;
    foreach ($marks as $m) {
        if (ni_same($m, $o)) return true;
        if (in_array($o['category'] ?? '', [NI_OWN, 'szukam'], true) && ($m['category'] ?? '') !== $o['category']) continue;
        if (!ni_kin($m, $o, $type)) continue;
        if (!empty($m['never'])) return true;
        if (strtotime((string)($m['t'] ?? '')) > $now - NI_DAYS * 86400) $fresh++;
    }
    if (!$fresh) return false;
    // stały wybór po id oferty: ta sama oferta nie pojawia się i nie znika przy odświeżaniu
    return hexdec(substr(sha1('ni|' . ($o['id'] ?? '')), 0, 6)) % ($fresh > 1 ? 4 : 2) !== 0;
}

/** @param list<array> $offers @return list<array> */
function ni_filter(array $offers): array {
    $marks = ni_all();
    if (!$marks) return $offers;
    return array_values(array_filter($offers, fn($o) => !ni_hidden($o, $marks)));
}

/**
 * Oznacza ofertę. Zwykłą bierze z bazy; produktu z filmu (yt-...) w bazie nie ma, więc dane podaje strona.
 * @return ?string komunikat błędu
 */
function ni_add(string $id, array $in = []): ?string {
    if (!preg_match('/^(?:yt-)?[a-f0-9]{12}$/', $id)) return 'Nieprawidłowe id oferty.';
    return locked(function () use ($id, $in) {
        $o = jread('offers', ['offers' => []])['offers'][$id] ?? (str_starts_with($id, 'yt-') ? $in : null);
        $title = mb_substr(trim((string)($o['title'] ?? '')), 0, 300);
        if ($title === '') return 'Tej oferty nie ma już na liście.';
        if (in_array($o['category'] ?? '', NI_KEEP, true)) return 'To pozycja z Twojej listy, usuń ją tam.';
        $items = ni_all();
        $url = (string)($o['url'] ?? '');
        $image = (string)($o['image'] ?? '');
        $items[$id] = ['id' => $id, 'title' => $title, 'url' => preg_match('#^https?://#i', $url) ? mb_substr($url, 0, 2000) : '',
            'shop' => mb_substr((string)($o['shop'] ?? ''), 0, 120), 'price' => mb_substr((string)($o['price'] ?? ''), 0, 80),
            'category' => mb_substr((string)($o['category'] ?? 'inne'), 0, 40),
            'image' => preg_match('#^(?:https?://|img/)#i', $image) ? mb_substr($image, 0, 2000) : '',
            'type' => ni_type($title), 't' => date('c'), 'never' => !empty($items[$id]['never'])];
        if (count($items) > NI_MAX) {
            // najstarsze bez blokady wypadają pierwsze
            foreach ($items as $k => $m) { if (count($items) <= NI_MAX) break; if (empty($m['never'])) unset($items[$k]); }
        }
        jwrite('noint', ['items' => $items]);
        return null;
    });
}

/** Zdejmuje oznaczenie (never = null) albo ustawia „nie proponuj więcej”. */
function ni_change(string $id, ?bool $never): bool {
    return (bool)locked(function () use ($id, $never) {
        $items = ni_all();
        if (!isset($items[$id])) return false;
        if ($never === null) unset($items[$id]);
        else $items[$id]['never'] = $never;
        jwrite('noint', ['items' => $items]);
        return true;
    });
}

/** Lista ukrytych, od najnowszych. */
function ni_view(): array {
    $rows = array_values(ni_all());
    usort($rows, fn($a, $b) => strcmp((string)($b['t'] ?? ''), (string)($a['t'] ?? '')));
    $now = time();
    foreach ($rows as &$r) $r['days_left'] = max(0, (int)ceil((strtotime((string)$r['t']) + NI_DAYS * 86400 - $now) / 86400));
    return ['items' => $rows, 'days' => NI_DAYS];
}

/** Które z pokazanych ofert mają teraz zniknąć (strona podaje ich id, tytuły i kategorie). @return list<string> */
function ni_mask(array $rows): array {
    $marks = ni_all();
    $out = [];
    foreach (array_slice($rows, 0, 3000) as $o) {
        if (!is_array($o) || !is_string($o['id'] ?? null) || !is_string($o['title'] ?? null)) continue;
        if (ni_hidden($o, $marks)) $out[] = $o['id'];
    }
    return $out;
}
