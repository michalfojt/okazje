<?php
declare(strict_types=1);
// Ceny w obcych walutach: przy zapisie przeliczamy je na złote po średnim kursie NBP (tabela A)
// obowiązującym w chwili dodania (dzisiejsza tabela, a przed jej publikacją i w dni wolne - ostatnia).
// Zapis: "855,70 zł (199 €)". Kurs nie jest później zmieniany.
if (!defined('OKZ')) { http_response_code(404); exit; }

const FX_URL = 'https://api.nbp.pl/api/exchangerates/tables/A/?format=json';
const FX_TTL = 3 * 3600;      // co ile sprawdzamy, czy jest nowsza tabela
const FX_RETRY = 600;         // odstęp po nieudanym pobraniu
const FX_MAX_AGE = 7 * 86400; // starszego kursu nie używamy (cena zostaje w oryginale)

const FX_CUR = 'EUR|USD|GBP|CHF|CZK|SEK|NOK|DKK|HUF|CNY';
const FX_NUM = '\d{1,3}(?:[ \x{00A0}\x{202F}.,]\d{3})+(?:[.,]\d{1,2})?(?!\d)|\d+(?:[.,]\d{1,2})?(?!\d)';

/** @return array<string,float> kurs w zł za 1 jednostkę waluty; pusta tablica, gdy kursu brak */
function fx_rates(): array {
    static $memo = null;
    if ($memo !== null) return $memo;
    $c = jread('fx', []);
    $now = time();
    if ($now - (int)($c['checked'] ?? 0) >= FX_TTL && $now - (int)($c['failed'] ?? 0) >= FX_RETRY) {
        $raw = http_get((string)cfg('fx_url', FX_URL), 200000, 8, ['Accept: application/json']);
        $t = $raw ? (json_decode($raw, true)[0] ?? null) : null;
        $rates = [];
        foreach ((is_array($t) ? (array)($t['rates'] ?? []) : []) as $r) {
            if (is_numeric($r['mid'] ?? null) && $r['mid'] > 0) $rates[(string)($r['code'] ?? '')] = (float)$r['mid'];
        }
        if ($rates) $c = ['checked' => $now, 'date' => (string)($t['effectiveDate'] ?? ''), 'rates' => $rates];
        else $c['failed'] = $now;
        jwrite('fx', $c);
    }
    $age = $now - (int)strtotime((string)($c['date'] ?? '1970-01-01'));
    return $memo = $age <= FX_MAX_AGE ? (array)($c['rates'] ?? []) : [];
}

function fx_code(string $mark): string {
    $m = mb_strtoupper($mark, 'UTF-8');
    return ['€' => 'EUR', 'EURO' => 'EUR', '$' => 'USD', 'US$' => 'USD', '£' => 'GBP', 'KČ' => 'CZK'][$m] ?? $m;
}

function fx_number(string $s): float {
    $s = (string)preg_replace('/[ \x{00A0}\x{202F}]/u', '', $s);
    // separator z jedną lub dwiema cyframi na końcu to część dziesiętna, pozostałe to tysiące
    $dec = '';
    if (preg_match('/[.,](\d{1,2})$/', $s, $m)) { $dec = $m[1]; $s = substr($s, 0, -strlen($m[0])); }
    return (float)(preg_replace('/\D/', '', $s) . ($dec !== '' ? '.' . $dec : ''));
}

function fx_money(float $v): string { return number_format($v, 2, ',', ' ') . ' zł'; }

/** Cena z obcą walutą -> "X zł (oryginał)". Bez obcej waluty lub bez kursu zwraca tekst bez zmian. */
function fx_price(?string $price): ?string {
    if ($price === null || !preg_match('/€|\$|£|Kč|\b(?:euro|' . FX_CUR . ')\b/iu', $price)) return $price;
    // już przeliczone
    if (preg_match('/zł(?:\/\S+)? \([^()]*\)$/u', $price)) return $price;
    // orientacyjne przeliczenie podane w źródle ("199 € (ok. 850 zł)") zastępujemy kursem NBP
    $approx = '(?:ok\.?|około|~|≈)?\s*(?:' . FX_NUM . ')\s*(?:zł|PLN)';
    $orig = trim((string)preg_replace('#\s*\(\s*' . $approx . '\s*\)|\s*(?:[/=]\s*' . $approx . '|[,;]?\s*(?:ok\.|około|~|≈)\s*(?:' . FX_NUM . ')\s*(?:zł|PLN))#iu', '', $price));
    if ($orig === '' || preg_match('/\d\s*(?:zł|PLN)\b|\bPLN\b/iu', $orig)) return $price;

    $mark = '€|US\$|(?<![A-Za-z])\$|£|Kč|\b(?:euro|' . FX_CUR . ')\b';
    $rates = fx_rates();
    $ok = true; $n = 0;
    $out = preg_replace_callback(
        '~(?:(?<c1>' . $mark . ')\s*(?<n1>' . FX_NUM . ')|(?<n2>' . FX_NUM . ')\s*(?<c2>' . $mark . '))~iu',
        function (array $m) use ($rates, &$ok, &$n): string {
            $code = fx_code(($m['c1'] ?? '') !== '' ? $m['c1'] : $m['c2']);
            if (!isset($rates[$code])) { $ok = false; return $m[0]; }
            $n++;
            return fx_money(fx_number(($m['n1'] ?? '') !== '' ? $m['n1'] : $m['n2']) * $rates[$code]);
        },
        $orig
    );
    return ($ok && $n > 0 && $out !== null) ? "$out ($orig)" : $price;
}

/** Czy zapisana cena powstała z przeliczenia podanego tekstu (kurs z pierwszego zapisu zostaje). */
function fx_same(string $stored, string $raw): bool {
    return $stored === $raw || str_ends_with($stored, " ($raw)");
}

/** Jednorazowo przelicza ceny zapisane przed wprowadzeniem przeliczania (kurs z chwili przeliczenia). */
function fx_backfill(callable $log): void {
    if (jread('fx_backfill', null) !== null || !fx_rates()) return;
    $n = locked(function () {
        $n = 0;
        $fix = function (array &$row, array $keys) use (&$n): void {
            foreach ($keys as $k) {
                if (!is_string($row[$k] ?? null)) continue;
                $new = fx_price($row[$k]);
                if ($new === $row[$k]) continue;
                $row[$k] = $new; $n++;
                if (array_key_exists($k . '_num', $row)) $row[$k . '_num'] = parse_price($new);
                if ($k === 'original_price' && array_key_exists('original_num', $row)) $row['original_num'] = parse_price($new);
            }
        };
        foreach (['offers' => 'offers', 'favorites' => null, 'prodoffers' => 'offers', 'hits' => 'hits', 'notes' => null] as $name => $sub) {
            $db = jread($name, null);
            if (!is_array($db)) continue;
            $before = $n;
            if ($sub === null) { foreach ($db as &$row) if (is_array($row)) $fix($row, ['price', 'original_price']); }
            else { foreach ($db[$sub] ?? [] as $i => $unused) $fix($db[$sub][$i], ['price', 'original_price', 'old_price']); }
            unset($row);
            if ($n > $before) jwrite($name, $db);
        }
        jwrite('fx_backfill', ['done' => date('c'), 'changed' => $n]);
        return $n;
    });
    if ($n > 0) $log("ceny w walutach przeliczone na zł: $n");
}
