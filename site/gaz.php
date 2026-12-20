<?php
declare(strict_types=1);
define('OKZ', 1);
require __DIR__ . '/lib.php';

// Obsługa okna „Wgraj PDF” (tylko właściciel).
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function gaz_out(mixed $d, int $code = 200): never {
    http_response_code($code);
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!auth_user()) gaz_out(['error' => 'Sesja wygasła. Zaloguj się ponownie.'], 401);
if (!is_owner()) gaz_out(['error' => 'Brak dostępu.'], 403);

$a = (string)($_GET['a'] ?? '');
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$body = [];
if ($post) {
    if (!csrf_ok($_SERVER['HTTP_X_CSRF'] ?? null)) gaz_out(['error' => 'Nieprawidłowy token. Odśwież stronę.'], 403);
    $body = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($body)) gaz_out(['error' => 'Nieprawidłowe dane.'], 400);
}
session_write_close(); // zapytanie do modelu trwa długo i nie może blokować reszty strony

try {
    require_once __DIR__ . '/lib9.php';
    if ($a === 'state' && !$post) {
        $s = gaz_settings();
        gaz_out([
            'has_key' => $s['key'] !== '', 'paid_model' => $s['paid_model'], 'free' => gaz_free_models(),
            'shops' => array_values(array_map(fn($x) => (string)$x['name'], shops())),
        ]);
    }
    if ($a === 'paid' && !$post) {
        // lista płatnych modeli i saldo: tylko na wyraźne życzenie (zaznaczenie pola w oknie)
        $s = gaz_settings();
        gaz_out(['models' => gaz_paid_models(), 'balance' => $s['key'] !== '' ? gaz_balance($s['key']) : null,
            'usd_pln' => fx_rates()['USD'] ?? null, 'est_in' => GAZ_EST_IN, 'est_out' => GAZ_EST_OUT]);
    }
    if (!$post) gaz_out(['error' => 'Metoda niedozwolona.'], 405);
    if ($a === 'save') {
        $err = gaz_save(trim((string)($body['key'] ?? '')), trim((string)($body['paid_model'] ?? '')));
        if ($err !== null) gaz_out(['error' => $err], 400);
        gaz_out(['ok' => true]);
    }
    if ($a === 'page') {
        @set_time_limit(150);
        $img = (string)($body['image'] ?? '');
        if (gaz_image($img) === null) gaz_out(['error' => 'Zły obraz strony.'], 400);
        gaz_out(gaz_page($img, max(1, min(999, (int)($body['page'] ?? 1))), (string)($body['model'] ?? 'auto'), (string)($body['prefer'] ?? '')));
    }
    if ($a === 'skipmask') {
        // które pozycje z odczytanej gazetki są oznaczone jako „nie interesuje mnie”
        $names = is_array($body['names'] ?? null) ? $body['names'] : [];
        gaz_out(['mask' => skip_mask($names)]);
    }
    if ($a === 'import') {
        @set_time_limit(120);
        $r = gaz_import($body);
        gaz_out($r, isset($r['error']) ? 400 : 200);
    }
    gaz_out(['error' => 'Nieznana akcja.'], 404);
} catch (Throwable $e) {
    error_log('okazje gaz: ' . $e->getMessage());
    gaz_out(['error' => 'Błąd serwera. Spróbuj ponownie.'], 500);
}
