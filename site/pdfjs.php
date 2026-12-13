<?php
declare(strict_types=1);
define('OKZ', 1);
require __DIR__ . '/lib.php';

// Biblioteka pdf.js (zamiana stron PDF na obrazy w przeglądarce). Jak w ocr.php: hosting
// pobiera każdy plik raz, w ustalonej wersji, sprawdza sha256 i trzyma w data/pdfjs/.

const PDFJS_VER = 'pdfjs-dist@6.5.438/';
const PDFJS_FILES = [
    'pdf.min.mjs' => ['legacy/build/pdf.min.mjs', '522ad2c83bc8a0010e7f0cc60d0892b77c8d2bf2c9702dc12288311d94270f42', 'text/javascript'],
    'pdf.worker.min.mjs' => ['legacy/build/pdf.worker.min.mjs', 'b4c8353ded0d88d2e2009574a29eb4e0c3ff7e942ecdf51ef5f71566a9667f31', 'text/javascript'],
    'wasm/jbig2.wasm' => ['wasm/jbig2.wasm', '466f45c2a61a698152fb5400c27e56ff2ceb73dcb71fde3fc366a502308eaab0', 'application/wasm'],
    'wasm/openjpeg.wasm' => ['wasm/openjpeg.wasm', '7ea4b2b04613370ad4e9c1162da750cc88b4b176eac0d0c164b3caff23fc0a46', 'application/wasm'],
    'wasm/qcms_bg.wasm' => ['wasm/qcms_bg.wasm', '663d86126d5f5fcb1c61490f94353e2a8375660b8c5498ab3ebab5a34b08800e', 'application/wasm'],
    'wasm/jbig2_nowasm_fallback.js' => ['wasm/jbig2_nowasm_fallback.js', '70150223396487e1ccfef7eac61fc780074ad7fcc9e843b702a8a3bc23107494', 'text/javascript'],
    'wasm/openjpeg_nowasm_fallback.js' => ['wasm/openjpeg_nowasm_fallback.js', '2855f1590e7fd7abbbf204cd13a5c09d30c92fe2c9313fb72b64aa763fe8b4f3', 'text/javascript'],
];

function pdfjs_stop(int $code, string $msg): never {
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    echo $msg;
    exit;
}

if (!auth_user()) pdfjs_stop(401, 'Zaloguj się.');
if (!is_owner()) pdfjs_stop(403, 'Brak dostępu.');
session_write_close();

$name = (string)($_GET['f'] ?? '');
if (!isset(PDFJS_FILES[$name])) pdfjs_stop(404, 'Nie ma takiego pliku.');
[$src, $sha, $type] = PDFJS_FILES[$name];

$dir = data_dir() . '/pdfjs';
if (!is_dir($dir)) @mkdir($dir, 0750, true);
$file = $dir . '/' . $sha;
if (!is_file($file)) {
    @set_time_limit(120);
    $body = null;
    foreach (['https://cdn.jsdelivr.net/npm/', 'https://unpkg.com/'] as $base) {
        $b = http_get((string)cfg('pdfjs_base', $base) . PDFJS_VER . $src, 3000000, 60);
        if ($b !== null && hash_equals($sha, hash('sha256', $b))) { $body = $b; break; }
    }
    if ($body === null) pdfjs_stop(502, 'Nie udało się pobrać biblioteki do PDF.');
    $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $body) !== strlen($body) || !@rename($tmp, $file)) { @unlink($tmp); pdfjs_stop(500, 'Nie można zapisać pliku w data/pdfjs.'); }
}

header('Content-Type: ' . $type);
header('Content-Length: ' . filesize($file));
header('Cache-Control: private, max-age=31536000, immutable');
header('X-Content-Type-Options: nosniff');
// worker potrzebuje zgody na WebAssembly; dotyczy tylko odpowiedzi tego pliku
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'wasm-unsafe-eval'");
readfile($file);
