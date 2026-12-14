<?php
declare(strict_types=1);
// Odbiornik dla rozszerzenia Chrome „Okazje: uzupełnianie” (katalog extension/). Bez sesji:
// POST z JSON-em {token, action}. Token ten sam co dla iPhone'a: Kategorie, „notatki iPhone”, „Połącz iPhone”.
//   action=list  -> pozycje bez zdjęcia lub ceny
//   action=save  -> {key, price, currency, image_b64, status}
// Strony sklepów otwiera przeglądarka użytkownika, bo serwer hostingu bywa przez nie blokowany.
define('OKZ', 1);
require __DIR__ . '/lib.php';
require_once __DIR__ . '/lib3.php';
require_once __DIR__ . '/lib7.php';
require_once __DIR__ . '/lib14.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');

const EXT_TRIES_MAX = 4;          // prób na pozycję
const EXT_RETRY = 72000;          // s między próbami (20 h)
const EXT_PER_HOST = 2;           // pozycji z jednego sklepu w paczce
const EXT_IMAGE_MAX = 3000000;    // bajtów zdjęcia po zdekodowaniu

function ext_out(array $d, int $code = 200): never {
    http_response_code($code);
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Wszystko, czemu czegoś brakuje: klucz => {url, title, need_image, need_price, file, apply}. Listy iPhone'a najpierw. */
function ext_targets(): array {
    $out = [];
    foreach (notes_list() as $n) {
        $nid = (string)$n['id'];
        $needImage = empty($n['image']);
        $needPrice = empty($n['price']) && empty($n['found']);
        if (!$needImage && !$needPrice) continue;
        $out["no:$nid"] = ['url' => (string)$n['url'], 'title' => (string)$n['title'], 'need_image' => $needImage, 'need_price' => $needPrice,
            'file' => substr(sha1('note:' . $nid), 0, 12), 'apply' => null];
    }
    // oferty: tylko zdjęcia (cenę mają z wyszukiwania)
    foreach (imgai_targets() as $key => $t) {
        if (str_starts_with($key, 'no:')) continue;
        $out[$key] = ['url' => $t['url'], 'title' => $t['title'], 'need_image' => true, 'need_price' => false, 'file' => $t['file'], 'apply' => $t['apply']];
    }
    return array_filter($out, fn($t) => is_http_url($t['url']));
}

function ext_batch(int $limit): array {
    $state = jread('ext', [])['items'] ?? [];
    $hosts = []; $due = [];
    foreach (ext_targets() as $key => $t) {
        $s = $state[$key] ?? ['n' => 0, 't' => 0];
        if ($s['n'] >= EXT_TRIES_MAX || time() - (int)$s['t'] < EXT_RETRY) continue;
        $due[] = ['key' => (string)$key, 'url' => $t['url'], 'title' => $t['title'], 'need_image' => $t['need_image'], 'need_price' => $t['need_price'], 'n' => (int)$s['n']];
    }
    usort($due, fn($a, $b) => $a['n'] <=> $b['n']); // stabilne: kolejność list zostaje
    $out = [];
    foreach ($due as $d) {
        if (count($out) >= $limit) break;
        $h = strtolower((string)parse_url($d['url'], PHP_URL_HOST));
        if (($hosts[$h] = ($hosts[$h] ?? 0) + 1) > EXT_PER_HOST) continue;
        unset($d['n']);
        $out[] = $d;
    }
    return ['items' => $out, 'left' => count($due)];
}

function ext_image(string $b64, string $file): ?string {
    if ($b64 === '' || strlen($b64) > (int)(EXT_IMAGE_MAX * 1.4)) return null;
    $bin = base64_decode($b64, true);
    if ($bin === false || strlen($bin) < 500 || strlen($bin) > EXT_IMAGE_MAX) return null;
    $info = @getimagesizefromstring($bin);
    if (!$info) return null;
    $ext = match ($info[2] ?? 0) { IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif', default => null };
    [$w, $h] = [(int)$info[0], (int)$info[1]];
    if ($ext === null || $w < 140 || $h < 100 || $w / max(1, $h) > 2.6 || $w / max(1, $h) < 0.38) return null;
    return save_image(['bin' => $bin, 'ext' => $ext], $file);
}

/** Cena do pola found; obca waluta po kursie NBP, a bez kursu nic. @return array{price:string,num:float}|null */
function ext_price(string $price, string $currency): ?array {
    if (!preg_match('/^\d{1,7}(\.\d{1,4})?$/', $price) || (float)$price < 1) return null;
    $currency = strtoupper($currency);
    if ($currency === 'PLN') return ['price' => number_format((float)$price, 2, ',', ' ') . ' zł', 'num' => round((float)$price, 2)];
    if (!preg_match('/^(' . FX_CUR . ')$/', $currency)) return null;
    $orig = str_replace('.', ',', number_format((float)$price, 2, '.', '')) . ' ' . $currency;
    $text = fx_price($orig);
    return $text !== $orig && ($num = parse_price($text)) ? ['price' => $text, 'num' => (float)$num] : null;
}

function ext_save(array $in): array {
    $key = is_string($in['key'] ?? null) ? $in['key'] : '';
    $t = ext_targets()[$key] ?? null;
    if (!$t) return ['image' => false, 'price' => false];
    $str = fn(string $k) => is_string($in[$k] ?? null) ? $in[$k] : '';
    $path = $t['need_image'] ? ext_image($str('image_b64'), $t['file']) : null;
    $price = $t['need_price'] ? ext_price($str('price'), $str('currency')) : null;
    locked(function () use ($key, $t, $path, $price) {
        if (str_starts_with($key, 'no:')) {
            if ($path === null && $price === null) return;
            $all = notes_all();
            foreach ($all as &$y) {
                if ('no:' . $y['id'] !== $key) continue;
                if ($path !== null && empty($y['image'])) $y['image'] = $path;
                if ($price !== null && empty($y['found'])) {
                    $y['found'] = $price + ['at' => date('c'), 'via' => 'page', 'url' => $y['url'],
                        'shop' => (string)preg_replace('/^www\./i', '', (string)parse_url($y['url'], PHP_URL_HOST))];
                }
            }
            unset($y);
            jwrite('notes', $all);
        } elseif ($path !== null) {
            if (str_starts_with($key, 'of:')) apply_image(substr($key, 3), $path, 'ext');
            else $t['apply']($path);
        }
    });
    locked(function () use ($key) {
        $s = jread('ext', []);
        $s['items'][$key] = ['n' => (int)($s['items'][$key]['n'] ?? 0) + 1, 't' => time()];
        jwrite('ext', $s);
    });
    $status = in_array($str('status'), ['ok', 'blocked', 'nodata', 'error'], true) ? $str('status') : 'error';
    ev_log('ext', ['key' => $key, 'title' => $t['title'], 'status' => $status, 'image' => $path !== null, 'price' => $price !== null]);
    return ['image' => $path !== null, 'price' => $price !== null];
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ext_out(['error' => 'Tylko POST.'], 405);
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 4500000) ext_out(['error' => 'Za duża paczka.'], 413);
$in = json_decode((string)file_get_contents('php://input', false, null, 0, 4500000), true);
if (!is_array($in)) ext_out(['error' => 'Zła treść.'], 400);

$saved = (string)(jread('notes_token', [])['token'] ?? '');
$given = is_string($in['token'] ?? null) ? trim($in['token']) : '';
if ($saved === '' || !hash_equals($saved, $given)) { usleep(400000); ext_out(['error' => 'Zły token.'], 403); }

try {
    switch ($in['action'] ?? '') {
        case 'list': ext_out(ext_batch(max(1, min(10, (int)($in['limit'] ?? 4)))));
        case 'save': ext_out(ext_save($in));
        default: ext_out(['error' => 'Nieznana akcja.'], 400);
    }
} catch (Throwable $e) {
    error_log('okazje ext: ' . $e->getMessage());
    ext_out(['error' => 'Błąd serwera.'], 500);
}
