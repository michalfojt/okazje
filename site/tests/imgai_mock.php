<?php
// Atrapa dla imgai_test.php: wyszukiwarka obrazów (Bing i DuckDuckGo), pliki zdjęć i OpenRouter.
$path = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$self = 'http://' . $_SERVER['HTTP_HOST'];
if ($path === '/models') {
    header('Content-Type: application/json');
    $m = fn($id) => ['id' => $id, 'architecture' => ['input_modalities' => ['text', 'image']]];
    echo json_encode(['data' => [$m('a/one:free'), $m('b/two:free'), $m('c/down:free'), $m('d/badjson:free')]]);
} elseif ($path === '/images/search') {
    if (str_contains((string)$_GET['q'], 'pustka')) exit('<html></html>');
    echo "<a m='{&quot;murl&quot;:&quot;$self/p1.png&quot;}'></a><a m='{&quot;murl&quot;:&quot;$self/p2.png&quot;}'></a>";
} elseif (preg_match('#^/p[12]\.png$#', $path)) {
    $im = imagecreatetruecolor(300, 300);
    for ($i = 0; $i < 300; $i += 3) imageline($im, 0, $i, 299, 299 - $i, imagecolorallocate($im, $i % 255, 90, $path === '/p2.png' ? 200 : 20));
    header('Content-Type: image/png'); imagepng($im);
} elseif ($path === '/chat/completions') {
    $b = json_decode((string)file_get_contents('php://input'), true);
    $text = (string)($b['messages'][0]['content'][0]['text'] ?? '');
    file_put_contents(__DIR__ . '/imgai_models.log', $b['model'] . "\n", FILE_APPEND);
    header('Content-Type: application/json');
    if ($b['model'] === 'c/down:free') { http_response_code(429); exit('{"error":{"message":"provider busy"}}'); }
    if ($b['model'] === 'd/badjson:free') exit(json_encode(['choices' => [['message' => ['content' => 'Wybieram obraz drugi, bo ładniejszy.']]]]));
    // model „one” nie rozpoznaje trudnego produktu, „two” tak
    $hard = str_contains($text, 'trudny') && $b['model'] === 'a/one:free';
    $ans = $hard ? ['pick' => 0, 'score' => 10, 'query' => 'trudny lepsze hasło'] : ['pick' => 2, 'score' => 95, 'query' => ''];
    echo json_encode(['choices' => [['message' => ['content' => json_encode($ans, JSON_UNESCAPED_UNICODE)]]]]);
} else {
    http_response_code(404);
}
