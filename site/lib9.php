<?php
declare(strict_types=1);
if (!defined('OKZ')) { http_response_code(404); exit; }
require_once __DIR__ . '/lib3.php';

// Gazetki z PDF przez OpenRouter. Przeglądarka zamienia strony na obrazy, hosting wysyła
// po jednej stronie do modelu, a wynik importuje jak partię zadania wyszukującego.

const GAZ_IMG_MAX = 3145728;   // 3 MB na obraz strony (po zdekodowaniu)
const GAZ_ATTEMPTS = 3;        // tyle modeli próbujemy dla jednej strony
const GAZ_TIME_BUDGET = 100;   // s na jedno żądanie przeglądarki
const GAZ_FREE_PREF = [        // kolejność prób; reszta darmowych z obsługą obrazów po nich
    'nvidia/nemotron-3.5-super-vl:free',
    'google/gemma-4-31b-it:free',
    'google/gemma-4-26b-a4b-it:free',
    'meta/muse-ember-1.1:free',
];

function gaz_base(): string { return rtrim((string)cfg('openrouter_base', 'https://openrouter.ai/api/v1'), '/'); }

/** Ustawienia w data/openrouter.json (pliki .json są zablokowane w .htaccess). */
function gaz_settings(): array {
    $s = jread('openrouter', []);
    $s = is_array($s) ? $s : [];
    return ['key' => (string)($s['key'] ?? ''), 'paid_model' => (string)($s['paid_model'] ?? '')];
}

function gaz_valid_model(string $m): bool { return (bool)preg_match('#^[a-z0-9~._-]+/[a-z0-9._:-]+$#iD', $m) && strlen($m) <= 100; }

/** Zapis klucza i płatnego modelu. Pusty klucz = bez zmian. @return ?string błąd */
function gaz_save(string $key, string $paid): ?string {
    if ($key !== '' && !preg_match('/^sk-or-[A-Za-z0-9_-]{20,200}$/D', $key)) return 'To nie wygląda na klucz OpenRouter (zaczyna się od sk-or-).';
    if ($paid !== '' && !gaz_valid_model($paid)) return 'Niepoprawna nazwa modelu (np. google/gemini-3.8-flash).';
    locked(function () use ($key, $paid) {
        $s = gaz_settings();
        if ($key !== '') $s['key'] = $key;
        $s['paid_model'] = $paid;
        jwrite('openrouter', $s);
        @chmod(data_dir() . '/openrouter.json', 0600);
    });
    return null;
}

/** Darmowe modele czytające obrazy, w kolejności prób. Lista z API, w pamięci na 6 h. */
function gaz_free_models(): array {
    $c = jread('or_models', []);
    if (!empty($c['list']) && time() - (int)($c['at'] ?? 0) < 21600) return $c['list'];
    $raw = http_get(gaz_base() . '/models', 6000000, 25);
    $j = $raw ? json_decode($raw, true) : null;
    $found = [];
    foreach ((is_array($j['data'] ?? null) ? $j['data'] : []) as $m) {
        $id = (string)($m['id'] ?? '');
        if (str_ends_with($id, ':free') && gaz_valid_model($id) && in_array('image', (array)($m['architecture']['input_modalities'] ?? []), true)) $found[$id] = true;
    }
    if (!$found) return $c['list'] ?? GAZ_FREE_PREF;
    $pref = array_values(array_filter(GAZ_FREE_PREF, fn($id) => isset($found[$id])));
    $list = array_merge($pref, array_values(array_diff(array_keys($found), $pref)));
    locked(fn() => jwrite('or_models', ['at' => time(), 'list' => $list]));
    return $list;
}

// Szacunek kosztu jednej strony gazetki (obraz 2000 px + polecenie, odpowiedź z listą pozycji).
// To rząd wielkości: obrazy liczą się u różnych modeli różnie, a modele z „myśleniem” kosztują więcej.
const GAZ_EST_IN = 2700;       // tokenów wejścia na stronę
const GAZ_EST_OUT = 3000;      // tokenów odpowiedzi na stronę
const GAZ_PAID_SHOW = 4;       // ile płatnych modeli pokazać
const GAZ_PAID_MAX100 = 3.0;   // USD za 100 stron: droższych nie proponujemy
const GAZ_PAID_VENDORS = ['google', 'openai', 'anthropic', 'qwen', 'mistralai', 'x-ai', 'meta-llama', 'meta'];

/** Szacunkowy koszt jednej strony w USD wg cennika modelu z API. Null, gdy brak ceny. */
function gaz_page_cost(array $m): ?float {
    $pr = (array)($m['pricing'] ?? []);
    if (!is_numeric($pr['prompt'] ?? null) || !is_numeric($pr['completion'] ?? null)) return null;
    $in = (float)$pr['prompt']; $out = (float)$pr['completion'];
    $img = is_numeric($pr['image'] ?? null) ? (float)$pr['image'] : 0.0;
    // cena „za obraz” zastępuje tokeny obrazu; wolimy wyższy z dwóch szacunków
    $byTokens = GAZ_EST_IN * $in + GAZ_EST_OUT * $out;
    $byImage = $img > 0 ? 700 * $in + $img + GAZ_EST_OUT * $out : 0.0;
    return max($byTokens, $byImage);
}

/**
 * Z listy modeli API wybiera kilka tanich płatnych modeli czytających obrazy.
 * Po jednym z każdego znanego dostawcy (najtańszy), od najtańszego; model Google jest zawsze w wyborze.
 * @return list<array{id:string,name:string,in_m:float,out_m:float,page:float,est100:float}>
 */
function gaz_paid_pick(array $data, int $max = GAZ_PAID_SHOW): array {
    $best = [];
    foreach ($data as $m) {
        if (!is_array($m)) continue;
        $id = (string)($m['id'] ?? '');
        if (!gaz_valid_model($id) || str_contains($id, ':')) continue;
        if (preg_match('/thinking|reason|deep-research|audio|search|online|guard|safety|moderation|embed|tts|whisper|image-gen|-r1|\/o\d/i', $id)) continue;
        $arch = (array)($m['architecture'] ?? []);
        $mods = (array)($arch['input_modalities'] ?? []);
        $outm = (array)($arch['output_modalities'] ?? ['text']);
        if (!in_array('image', $mods, true) || !in_array('text', $outm, true) || in_array('image', $outm, true)) continue;
        if ((int)($m['context_length'] ?? 0) < 32000) continue;
        $pr = (array)($m['pricing'] ?? []);
        if ((float)($pr['prompt'] ?? 0) <= 0 || (float)($pr['completion'] ?? 0) <= 0) continue;
        $cost = gaz_page_cost($m);
        if ($cost === null || $cost * 100 > GAZ_PAID_MAX100) continue;
        $vendor = strtolower(explode('/', $id)[0]);
        if (!in_array($vendor, GAZ_PAID_VENDORS, true)) continue;
        if (!isset($best[$vendor]) || $cost < $best[$vendor]['page']) {
            $best[$vendor] = ['id' => $id, 'name' => (string)($m['name'] ?? $id), 'in_m' => (float)$pr['prompt'] * 1e6,
                'out_m' => (float)$pr['completion'] * 1e6, 'page' => $cost, 'est100' => $cost * 100];
        }
    }
    uasort($best, fn($a, $b) => $a['page'] <=> $b['page']);
    $list = array_values($best);
    $g = $best['google'] ?? null;
    $list = array_slice($list, 0, $max);
    if ($g && !in_array($g['id'], array_column($list, 'id'), true)) $list[count($list) - 1] = $g;
    return $list;
}

/** Płatne modele do wyboru (lista z API, w pamięci 6 h) oraz ręcznie zapisany płatny model z ustawień. */
function gaz_paid_models(): array {
    $c = jread('or_paid', []);
    $list = null;
    if (is_array($c['list'] ?? null) && time() - (int)($c['at'] ?? 0) < 21600) $list = $c['list'];
    $all = [];
    if ($list === null) {
        $raw = http_get(gaz_base() . '/models', 6000000, 25);
        $j = $raw ? json_decode($raw, true) : null;
        $all = is_array($j['data'] ?? null) ? $j['data'] : [];
        $list = $all ? gaz_paid_pick($all) : (is_array($c['list'] ?? null) ? $c['list'] : []);
        if ($all) locked(fn() => jwrite('or_paid', ['at' => time(), 'list' => $list]));
    }
    $pin = gaz_settings()['paid_model'];
    if ($pin !== '' && !in_array($pin, array_column($list, 'id'), true)) {
        $row = null;
        foreach ($all as $m) if (($m['id'] ?? '') === $pin) { $cost = gaz_page_cost($m); $pr = (array)$m['pricing'];
            $row = ['id' => $pin, 'name' => (string)($m['name'] ?? $pin), 'in_m' => (float)($pr['prompt'] ?? 0) * 1e6, 'out_m' => (float)($pr['completion'] ?? 0) * 1e6,
                'page' => $cost ?? 0.0, 'est100' => ($cost ?? 0.0) * 100]; }
        array_unshift($list, $row ?? ['id' => $pin, 'name' => $pin, 'in_m' => 0.0, 'out_m' => 0.0, 'page' => 0.0, 'est100' => 0.0]);
    }
    return $list;
}

/** Saldo konta OpenRouter w USD (kredyty minus zużycie). Null, gdy API nie odpowie. */
function gaz_balance(string $key): ?float {
    $raw = http_get(gaz_base() . '/credits', 20000, 10, ['Authorization: Bearer ' . $key]);
    $j = $raw ? json_decode($raw, true) : null;
    $d = is_array($j['data'] ?? null) ? $j['data'] : null;
    return ($d && is_numeric($d['total_credits'] ?? null) && is_numeric($d['total_usage'] ?? null)) ? round((float)$d['total_credits'] - (float)$d['total_usage'], 2) : null;
}

/** Darmowe modele tekstowe z listy API (w pamięci 6 h): spore okno kontekstu, największe najpierw. */
function or_text_models(): array {
    $c = jread('or_text_models', []);
    if (!empty($c['list']) && time() - (int)($c['at'] ?? 0) < 21600) return $c['list'];
    $raw = http_get(gaz_base() . '/models', 6000000, 25);
    $j = $raw ? json_decode($raw, true) : null;
    $found = [];
    foreach ((is_array($j['data'] ?? null) ? $j['data'] : []) as $m) {
        $id = (string)($m['id'] ?? '');
        $pr = $m['pricing'] ?? [];
        $arch = $m['architecture'] ?? [];
        if (!str_ends_with($id, ':free') || !gaz_valid_model($id) || preg_match('/guard|embed|safety|moderation|rerank|whisper|tts|image-gen/i', $id)) continue;
        if ((float)($pr['prompt'] ?? 1) !== 0.0 || (float)($pr['completion'] ?? 1) !== 0.0) continue;
        if (!in_array('text', (array)($arch['output_modalities'] ?? ['text']), true) || (int)($m['context_length'] ?? 0) < 16000) continue;
        $found[$id] = (int)($m['context_length'] ?? 0);
    }
    if (!$found) return $c['list'] ?? [];
    arsort($found);
    $list = array_keys($found);
    locked(fn() => jwrite('or_text_models', ['at' => time(), 'list' => $list]));
    return $list;
}

/* ---------- tryb płatny (na czas albo do kwoty, wspólny dla wszystkich funkcji AI) ---------- */

const PAID_MIN_HOURS = 0.25;
const PAID_MAX_HOURS = 168;
const PAID_MIN_BUDGET = 0.05;
const PAID_MAX_BUDGET = 50.0;

/** Ostatnio włączony tryb płatny, także już zakończony (wtedy active=false), albo null. */
function paid_last(): ?array {
    $c = jread('paid_consent', []);
    if (!is_array($c) || !is_string($c['model'] ?? null) || !gaz_valid_model($c['model']) || str_ends_with($c['model'], ':free')) return null;
    $from = (int)($c['from'] ?? 0); $until = (int)($c['until'] ?? 0); $budget = (float)($c['budget'] ?? 0);
    $spent = paid_spent($from);
    $active = $budget > 0 ? $spent < $budget : $until > time();
    return ['model' => $c['model'], 'from' => $from, 'until' => $until, 'hours' => (float)($c['hours'] ?? 0),
        'budget' => $budget, 'spent' => $spent, 'active' => $active];
}

/** Aktywny tryb płatny albo null (= darmowe modele). Bez klucza OpenRouter tryb płatny nie działa. */
function paid_consent(): ?array {
    $c = paid_last();
    return ($c && $c['active'] && gaz_settings()['key'] !== '') ? $c : null;
}

/** Włącza tryb płatny na $hours godzin albo do wydania $budget USD (dokładnie jedno z dwóch większe od zera). @return ?string błąd */
function paid_consent_set(string $model, float $hours, float $budget = 0.0): ?string {
    if (($hours > 0) === ($budget > 0)) return 'Podaj liczbę godzin albo budżet w USD.';
    if ($budget > 0 && ($budget < PAID_MIN_BUDGET || $budget > PAID_MAX_BUDGET)) return 'Budżet: od 0,05 do 50 USD.';
    if ($budget <= 0 && ($hours < PAID_MIN_HOURS || $hours > PAID_MAX_HOURS)) return 'Czas: od 0,25 do 168 godzin.';
    if (gaz_settings()['key'] === '') return 'Najpierw zapisz klucz OpenRouter (Gazetki, „Ustawienia OpenRouter”).';
    if (!in_array($model, array_column(gaz_paid_models(), 'id'), true)) return 'Tego modelu nie ma na liście płatnych.';
    $now = time();
    $c = ['model' => $model, 'from' => $now, 'until' => $budget > 0 ? 0 : $now + (int)round($hours * 3600),
        'hours' => $budget > 0 ? 0 : $hours, 'budget' => max(0.0, $budget)];
    locked(fn() => jwrite('paid_consent', $c));
    @chmod(data_dir() . '/paid_consent.json', 0600);
    ev_log('paid', ['on' => true, 'model' => $model, 'hours' => $c['hours'], 'budget' => $c['budget']]);
    return null;
}

function paid_consent_off(): void {
    if (paid_consent()) ev_log('paid', ['on' => false]);
    locked(fn() => jwrite('paid_consent', []));
}

/** Koszt (USD) zapłacony od chwili $from, wg odpowiedzi OpenRoutera (data/or_spend.log). */
function paid_spent(int $from): float {
    $f = data_dir() . '/or_spend.log';
    if (!is_file($f)) return 0.0;
    $sum = 0.0;
    foreach (@file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $r = json_decode($line, true);
        if (is_array($r) && (int)($r['t'] ?? 0) >= $from) $sum += (float)($r['cost'] ?? 0);
    }
    return round($sum, 4);
}

/** Dopisuje koszt płatnego zapytania. Bez locked(), bo gaz_post bywa wołany z różnych miejsc. */
function paid_log_cost(string $model, mixed $cost): void {
    if (!is_numeric($cost) || (float)$cost <= 0 || str_ends_with($model, ':free')) return;
    $f = data_dir() . '/or_spend.log';
    // stary dziennik kasujemy tylko, gdy nie ma w nim kosztów liczonych do bieżącego budżetu
    $since = (int)(jread('paid_consent', [])['from'] ?? PHP_INT_MAX);
    if (is_file($f) && filemtime($f) < min($since, time() - 40 * 86400)) @unlink($f);
    @file_put_contents($f, json_encode(['t' => time(), 'model' => $model, 'cost' => (float)$cost]) . "\n", FILE_APPEND | LOCK_EX);
}

/** Modele, które niedawno odmówiły (404 „niedostępny za darmo”, limit): pomijamy je przez jakiś czas. */
function or_dead(): array {
    $d = jread('or_dead', []);
    return array_filter(is_array($d) ? $d : [], fn($t) => (int)$t > time());
}

function or_mark_dead(string $model, int $code, string $msg): void {
    $secs = match (true) {
        $code === 404 || ($code === 400 && preg_match('/no endpoints|not a valid model|unavailable/i', $msg)) => 43200,
        $code === 429 => 1800,
        default => 0,
    };
    if ($secs) locked(fn() => jwrite('or_dead', or_dead() + [$model => time() + $secs]));
}

/**
 * Plan prób: najpierw wybrane modele (bez tych, które niedawno odmówiły), potem do $extra innych darmowych modeli z listy API.
 * @param list<array{0:string,1:string}> $fixed @return list<array{0:string,1:string}> [model, tryb rozumowania; '' = nie przekazuj]
 */
function or_plan(array $fixed, int $extra = 3): array {
    $dead = or_dead();
    $plan = array_values(array_filter($fixed, fn($m) => !isset($dead[$m[0]])));
    $have = array_column($fixed, 0);
    if ($paid = paid_consent()) array_unshift($plan, [$paid['model'], '']); // zgoda na płatny model: najpierw on, darmowe jako zapas
    $n = 0;
    foreach (or_text_models() as $id) {
        if ($n >= $extra) break;
        if (in_array($id, $have, true) || isset($dead[$id])) continue;
        $plan[] = [$id, '']; $n++;
    }
    // gdy wszystkie wybrane są chwilowo wykluczone, próbujemy ich mimo to na końcu
    foreach ($fixed as $m) if (isset($dead[$m[0]])) $plan[] = $m;
    return $plan;
}

function gaz_prompt(int $page): string {
    $today = date('Y-m-d');
    return <<<TXT
Czytasz jedną stronę (nr $page) polskiej gazetki promocyjnej. Dzisiaj jest $today.
Zwróć WYŁĄCZNIE obiekt JSON, bez komentarza i bez znaczników kodu:
{"shop":"Biedronka|Lidl|Kaufland|Carrefour|inna nazwa|null","valid_from":"RRRR-MM-DD|null","valid_to":"RRRR-MM-DD|null",
 "items":[{"name":"","brand":null,"price":null,"old_price":null,"deal":null,"size":null,"unit_price":null,"scope":"item","applies_to":null,"notes":null,"valid_from":null,"valid_to":null}]}
Zasady:
- Każda promocja na stronie to osobna pozycja. Nie pomijaj małych kafelków.
- Przepisuj tylko to, co widać. Czego nie widać lub jest nieczytelne, daj null. Nigdy nie zgaduj cen.
- name: pełna nazwa produktu z marką i wariantem. brand: sama marka (nie rodzaj produktu).
- name i brand muszą być spójne i po polsku. Nie twórz nieistniejących słów: gdy litery są niewyraźne, wybierz istniejące słowo pasujące do produktu (np. „dorsza”, nie „dorsu”).
- price: cena za sztukę (lub kg) PO spełnieniu warunku, np. "3,99 zł". old_price: cena regularna.
- deal: warunek lub mechanika, np. "drugi za 1 zł", "-40% przy zakupie 2", "z aplikacją".
- size: gramatura lub pojemność, np. "500 g". unit_price: np. "7,98 zł/kg".
- Promocja na całą markę: scope "brand", applies_to = marka. Na całą kategorię: scope "category", applies_to = kategoria.
- valid_from i valid_to przy pozycji tylko wtedy, gdy różnią się od dat gazetki (np. oferta weekendowa).
- Strona bez promocji: "items": [].
TXT;
}

/** Wyciąga obiekt JSON z odpowiedzi modelu. Null, gdy to nie jest wynik strony. */
function gaz_parse(string $text): ?array {
    $a = strpos($text, '{'); $b = strrpos($text, '}');
    if ($a === false || $b === false || $b < $a) return null;
    $j = json_decode(substr($text, $a, $b - $a + 1), true);
    if (!is_array($j) || !is_array($j['items'] ?? null)) return null;
    $items = [];
    foreach (array_slice($j['items'], 0, 80) as $it) {
        $n = norm_leaflet_item($it);
        if ($n === null || ($n['price'] === null && $n['deal'] === null)) continue;
        $n['page'] = null;
        $items[] = $n;
    }
    return [
        'shop' => v3_str($j['shop'] ?? null, 80) === 'null' ? null : v3_str($j['shop'] ?? null, 80),
        'valid_from' => norm_date($j['valid_from'] ?? null),
        'valid_to' => norm_date($j['valid_to'] ?? null),
        'items' => $items,
    ];
}

/** @return array{0:int,1:?array} kod HTTP (0 = brak połączenia) i odpowiedź */
function gaz_post(string $path, string $key, ?array $body, int $timeout): array {
    // jedyna bramka wydatków: płatny model tylko w aktywnym trybie płatnym (czas i budżet sprawdzane przed każdym zapytaniem)
    $want = is_array($body) ? (string)($body['model'] ?? '') : '';
    if ($want !== '' && !str_ends_with($want, ':free') && (paid_consent()['model'] ?? null) !== $want) return [0, null];
    $ch = curl_init(gaz_base() . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Content-Type: application/json', 'X-Title: okazje'],
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES));
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $j = is_string($raw) ? json_decode($raw, true) : null;
    if ($code === 200 && is_array($j) && is_array($body) && is_string($body['model'] ?? null)) paid_log_cost($body['model'], $j['usage']['cost'] ?? null);
    return [$code, is_array($j) ? $j : null];
}

/**
 * Jedna strona: próbuje kolejnych modeli. Płatny model tylko wtedy, gdy wybrany wprost.
 * status: ok | retry (spróbuj za `wait` s) | stop (nie ma sensu próbować dalej)
 */
function gaz_page(string $dataUrl, int $page, string $model, string $prefer = ''): array {
    $s = gaz_settings();
    if ($s['key'] === '') return ['status' => 'stop', 'error' => 'Najpierw zapisz klucz OpenRouter.'];
    $free = gaz_free_models();
    $paid = paid_consent();
    if ($paid && $model === $paid['model']) $model = 'auto';
    if ($model === 'auto') {
        // zaczynamy od modelu, który odczytał poprzednią stronę: nieudane próby też liczą się do limitu
        if (in_array($prefer, $free, true)) $free = array_values(array_unique(array_merge([$prefer], $free)));
        $chain = array_slice($free, 0, GAZ_ATTEMPTS);
        if ($paid) array_unshift($chain, $paid['model']); // tryb płatny: najpierw on, darmowe zapasem
    } elseif (in_array($model, $free, true)) {
        $chain = [$model];
    } else {
        return ['status' => 'stop', 'error' => 'Tego modelu nie ma na liście.'];
    }
    if (!$chain) return ['status' => 'stop', 'error' => 'OpenRouter nie ma teraz darmowego modelu czytającego obrazy.'];

    $start = time();
    $errors = [];
    foreach ($chain as $m) {
        $left = GAZ_TIME_BUDGET - (time() - $start);
        if ($left < 20) break;
        [$code, $j] = gaz_post('/chat/completions', $s['key'], [
            'model' => $m, 'temperature' => 0, 'max_tokens' => 12000,
            'messages' => [['role' => 'user', 'content' => [
                ['type' => 'text', 'text' => gaz_prompt($page)],
                ['type' => 'image_url', 'image_url' => ['url' => $dataUrl]],
            ]]],
        ], min(90, $left));
        $msg = mb_substr((string)($j['error']['message'] ?? ''), 0, 200);
        $raw = (string)($j['error']['metadata']['raw'] ?? '');
        // błąd dostawcy bywa zwracany z kodem 200
        if ($code === 200 && isset($j['error']['code'])) $code = (int)$j['error']['code'];
        if ($code === 401) return ['status' => 'stop', 'error' => 'OpenRouter odrzucił klucz (401). Zapisz poprawny klucz.'];
        if ($code === 402 && !str_ends_with($m, ':free')) { $errors[] = "$m: brak środków (402)"; continue; }
        if ($code === 402) return ['status' => 'stop', 'error' => 'Brak środków albo wyczerpany limit klucza (402).'];
        if ($code === 429 && str_contains($msg . $raw, 'per-day')) return ['status' => 'stop', 'error' => 'Wyczerpany dzienny limit darmowych modeli. Dokończ po północy UTC.'];
        if ($code !== 200) {
            $errors[] = "$m: " . ($code === 0 ? 'brak odpowiedzi' : "HTTP $code" . ($msg !== '' ? " $msg" : ''));
            continue;
        }
        $r = gaz_parse((string)($j['choices'][0]['message']['content'] ?? ''));
        if ($r === null) { $errors[] = "$m: odpowiedź bez poprawnego JSON"; continue; }
        foreach ($r['items'] as &$it) $it['page'] = $page;
        unset($it);
        $cost = is_numeric($j['usage']['cost'] ?? null) ? (float)$j['usage']['cost'] : null;
        return ['status' => 'ok', 'model' => $m, 'cost' => $cost] + $r;
    }
    return ['status' => 'retry', 'wait' => 20, 'error' => implode(' | ', $errors) ?: 'Przekroczony czas.'];
}

/** @return ?array{bin:string,ext:string} obraz z data: URL (tylko JPEG) */
function gaz_image(string $dataUrl): ?array {
    if (!str_starts_with($dataUrl, 'data:image/jpeg;base64,')) return null;
    $bin = base64_decode(substr($dataUrl, 23), true);
    if ($bin === false || strlen($bin) > GAZ_IMG_MAX) return null;
    $i = @getimagesizefromstring($bin);
    return ($i && $i[2] === IMAGETYPE_JPEG) ? ['bin' => $bin, 'ext' => 'jpg'] : null;
}

/** Import łączy pozycje po nazwie, więc różne oferty o tej samej nazwie dostają dopisek. */
function gaz_unique_names(array $items): array {
    $seen = []; $out = [];
    foreach ($items as $it) {
        if (!is_array($it) || ($name = v3_str($it['name'] ?? null, 180)) === null) continue;
        $sig = json_encode([$it['price'] ?? null, $it['old_price'] ?? null, $it['deal'] ?? null, $it['size'] ?? null]);
        $try = $name;
        for ($i = 2; isset($seen[slug($try)]) && $seen[slug($try)] !== $sig; $i++) {
            $size = v3_str($it['size'] ?? null, 15);
            $try = $name . ' (' . ($i === 2 && $size !== null ? $size : "wariant $i") . ')';
        }
        if (isset($seen[slug($try)])) continue; // identyczna oferta powtórzona na innej stronie
        $seen[slug($try)] = $sig;
        $it['name'] = $try;
        $out[] = $it;
    }
    return $out;
}

/** Import sprawdzonej gazetki. */
function gaz_import(array $in): array {
    $hash = (string)($in['hash'] ?? '');
    if (!preg_match('/^[a-f0-9]{16}$/D', $hash)) return ['error' => 'Brak identyfikatora pliku.'];
    $shop = v3_str($in['shop'] ?? null, 80);
    $vf = norm_date($in['valid_from'] ?? null);
    $vt = norm_date($in['valid_to'] ?? null);
    if ($shop === null) return ['error' => 'Podaj sklep.'];
    if ($vf === null || $vt === null) return ['error' => 'Podaj datę początku i końca gazetki.'];
    if ($vt < $vf) return ['error' => 'Data końca jest przed datą początku.'];
    if ($vt < date('Y-m-d', time() - 30 * 86400)) return ['error' => 'Ta gazetka skończyła się ponad 30 dni temu.'];
    $items = is_array($in['items'] ?? null) ? $in['items'] : [];
    if (!$items) return ['error' => 'Brak pozycji do importu.'];
    if (count($items) > LEAFLET_ITEMS_MAX) return ['error' => 'Za dużo pozycji (limit ' . LEAFLET_ITEMS_MAX . '). Usuń część.'];

    $items = gaz_unique_names($items);
    $url = v3_str($in['url'] ?? null, 1000);
    if ($url !== null && !is_http_url($url)) return ['error' => 'Niepoprawny adres gazetki.'];
    // bez adresu: źródłem jest iulotka.pl, a skrót pliku odróżnia gazetki
    $url ??= 'https://iulotka.pl/?gazetka=' . $hash;
    $lid = leaflet_id($url, $vf);
    $cover = gaz_image((string)($in['cover'] ?? ''));
    if ($cover !== null) save_image($cover, 'lf-' . $lid);

    $r = ingest_extras(['run' => date('c'), 'leaflets' => [[
        'shop' => $shop, 'url' => $url, 'valid_from' => $vf, 'valid_to' => $vt,
        'title' => v3_str($in['title'] ?? null, 200) ?? "Gazetka $shop",
        'items' => $items,
    ]]], 'upload-' . $hash . '-' . bin2hex(random_bytes(4)) . '.json');
    if (($r['status'] ?? '') !== 'ok' || !($r['leaflets'] ?? 0)) return ['error' => 'Import się nie udał.'];
    return ['ok' => true, 'items' => $r['items'], 'hits' => rematch_hits()];
}
