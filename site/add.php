<?php
declare(strict_types=1);
// Odbiornik linków ze skrótu na iPhonie. Bez sesji: POST z polami token i text (sam link albo cała notatka).
// Token jest w panelu: Kategorie, „notatki iPhone”, „Połącz iPhone”. Odpowiedź to zwykły tekst dla powiadomienia.
define('OKZ', 1);
require __DIR__ . '/lib.php';
require_once __DIR__ . '/lib7.php';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');

function say(string $m, int $code = 200): never { http_response_code($code); echo $m; exit; }

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') say('Ten adres przyjmuje tylko wysyłkę ze skrótu (POST).', 405);
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 3000000) say('Za dużo tekstu naraz.', 413);
$in = $_POST;
if (!$in) { $j = json_decode((string)file_get_contents('php://input', false, null, 0, 3000000), true); $in = is_array($j) ? $j : []; }

$saved = (string)(jread('notes_token', [])['token'] ?? '');
$given = is_string($in['token'] ?? null) ? trim($in['token']) : '';
if ($saved === '' || !hash_equals($saved, $given)) { usleep(400000); say('Zły token. Skopiuj go ze strony: Kategorie, „notatki iPhone”, „Połącz iPhone”.', 403); }

try {
    $text = $in['text'] ?? '';
    $text = is_array($text) ? implode("\n", array_filter($text, 'is_string')) : (string)$text;
    // skrót „Do moich rzeczy”: link albo nazwa trafia do spisu właściciela
    if (($in['mode'] ?? '') === 'thing') {
        require_once __DIR__ . '/lib27.php';
        say(things_from_phone(mb_substr($text, 0, 2000)));
    }
    // skrót „Przepis do zakupów”: ten sam adres i token, grupa na liście zakupów właściciela
    if (($in['mode'] ?? '') === 'recipe_info') {
        require_once __DIR__ . '/lib25.php';
        say(rc_info($text));
    }
    if (($in['mode'] ?? '') === 'recipe') {
        require_once __DIR__ . '/lib25.php';
        set_time_limit(180);
        ignore_user_abort(true);
        $sent = false;
        $msg = rc_add((string)cfg('user'), $text, function (string $m) use (&$sent): void {
            $sent = true;
            header('Content-Length: ' . strlen($m));
            header('Content-Encoding: identity');
            header('Connection: close');
            echo $m;
            while (ob_get_level()) ob_end_flush();
            flush();
            // zamyka połączenie z telefonem; skrypt działa dalej
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
        }, is_string($in['scale'] ?? null) ? mb_substr($in['scale'], 0, 60) : '');
        if (!$sent) say($msg);
        exit;
    }
    $r = notes_add($text);
    if ($r['found'] === 0) say('Nie znalazłem żadnego linku w przesłanej treści (odebrane znaki: ' . mb_strlen(trim($text)) . ').');
    $msg = $r['added'] ? "Dodano: {$r['added']}." : ($r['updated'] ? 'Bez nowych.' : 'Nic nowego.');
    if ($r['updated']) $msg .= " Uzupełnione opisy: {$r['updated']}.";
    if ($r['known']) $msg .= " Już na liście: {$r['known']}.";
    if ($r['skipped']) $msg .= " Pominięte (usunięte wcześniej lub limit): {$r['skipped']}.";

    // od razu odświeżamy migawkę feedu, żeby najbliższe wyszukiwanie widziało nowe linki
    if ($r['added'] || $r['updated']) {
        try {
            require_once __DIR__ . '/lib3.php';
            require_once __DIR__ . '/lib4.php';
            if (snap_settings()['token'] !== '') snap_push();
        } catch (Throwable $e) { error_log('okazje add, migawka: ' . $e->getMessage()); }
    }
    say($msg);
} catch (Throwable $e) {
    error_log('okazje add: ' . $e->getMessage());
    say('Błąd serwera. Spróbuj ponownie.', 500);
}
