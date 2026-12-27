<?php
// Atrapa OpenRouter, YouTube Data API i sklepów dla yt_test.php.
$path = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$self = 'http://' . $_SERVER['HTTP_HOST'];
$brand = 'http://localhost:' . $_SERVER['SERVER_PORT'];
$j = function (array $d, int $code = 200): never { http_response_code($code); header('Content-Type: application/json'); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; };
$mode = @file_get_contents(__DIR__ . '/yt_mode') ?: '';

if ($path === '/models') $j(['data' => [
    ['id' => 'mock/free:free', 'pricing' => ['prompt' => '0', 'completion' => '0'], 'context_length' => 100000, 'architecture' => ['input_modalities' => ['text'], 'output_modalities' => ['text']]],
    ['id' => 'google/gemini-3.1-flash-lite', 'name' => 'FL', 'pricing' => ['prompt' => '0.00000025', 'completion' => '0.0000015', 'audio' => '0.0000005'], 'architecture' => ['input_modalities' => ['text', 'video'], 'output_modalities' => ['text']]],
    ['id' => 'google/gemini-3.8-flash', 'name' => 'F', 'pricing' => ['prompt' => '0.00000075', 'completion' => '0.00000375'], 'architecture' => ['input_modalities' => ['text', 'video'], 'output_modalities' => ['text']]],
    ['id' => 'google/gemini-text', 'pricing' => ['prompt' => '0.000001', 'completion' => '0.000001'], 'architecture' => ['input_modalities' => ['text']]],
]]);

if ($path === '/chat/completions') {
    $raw = (string)file_get_contents('php://input');
    file_put_contents(__DIR__ . '/yt_mock.log', $raw . "\n", FILE_APPEND);
    $body = json_decode($raw, true);
    $c = $body['messages'][0]['content'];
    $prompt = is_array($c) ? $c[0]['text'] : $c;
    $answer = fn(mixed $text, array $extra = [], array $usage = []) => $j(['choices' => [['message' => ['content' => is_string($text) ? $text : json_encode($text, JSON_UNESCAPED_UNICODE)] + $extra]], 'usage' => $usage + ['cost' => 0.02, 'prompt_tokens' => 100]]);
    if (!empty($body['tools'])) {
        $cite = fn(string $u, string $t, string $s = '') => ['type' => 'url_citation', 'url_citation' => ['url' => $u, 'title' => $t, 'content' => $s]];
        if (str_contains($prompt, 'XB-200')) $ann = [$cite("$self/shop/inny", 'Blender Acme XB-900'), $cite("$self/shop/xb200", 'Blender Acme XB-200')];
        elseif (str_contains($prompt, 'ZZ-1')) $ann = [$cite("$brand/maker/zz1", 'Zupownik ZZ-1')];
        elseif (str_contains($prompt, 'QQ-7')) $ann = [$cite("$self/blocked/qq7", 'Czajnik QQ-7', 'Czajnik QQ-7 w cenie 129,99 zł')];
        else $ann = [];
        $answer('ok', ['annotations' => $ann]);
    }
    if (is_array($c) && ($c[1]['type'] ?? '') === 'video_url') {
        if ($mode === 'blind') $answer(['summary' => 'zmyślone', 'products' => []], [], ['prompt_tokens' => 800, 'prompt_tokens_details' => ['video_tokens' => 0]]);
        $answer("```json\n" . json_encode(['summary' => 'Test blenderów. Jeden w promocji.', 'type' => 'test', 'topics' => ['agd'], 'usefulness' => 8, 'sponsored' => true, 'products' => [
            ['name' => 'Blender', 'brand' => 'Acme', 'model' => 'XB-200', 'price' => '199 zł', 'time' => '2:05', 'verdict' => 'poleca', 'link_no' => null],
            ['name' => 'Toster', 'brand' => 'Acme', 'model' => 'T-55', 'link_no' => 1],
            ['name' => 'Zupownik', 'brand' => 'localhost', 'model' => 'ZZ-1', 'link_no' => 99, 'url' => 'https://zmyslony.example/'],
            ['name' => 'Czajnik', 'brand' => 'Acme', 'model' => 'QQ-7'],
            ['name' => 'Widmo', 'brand' => 'Nic', 'model' => 'N-000'],
        ]], JSON_UNESCAPED_UNICODE) . "\n```", [], ['prompt_tokens' => 90000, 'prompt_tokens_details' => ['video_tokens' => 80000]]);
    }
    if (str_contains($prompt, '"results"')) {
        preg_match_all('/^\{"i":(\d+),"tytul":"([^"]*)"/m', $prompt, $m, PREG_SET_ORDER);
        $answer(['results' => array_map(fn($x) => ['i' => (int)$x[1], 'score' => str_contains($x[2], 'vlog') ? 2 : 8, 'why' => 'pasuje'], $m)]);
    }
    if (str_contains($prompt, '"phrases"')) $answer(['profile' => 'Testy AGD z cenami.', 'avoid' => 'vlogi', 'phrases' => ['test blenderów', 'tanie agd'], 'explore' => ['promocje ogród']]);
    $j(['error' => ['message' => 'nieznane']], 400);
}

if (str_starts_with($path, '/yt/')) {
    if (($_SERVER['HTTP_X_GOOG_API_KEY'] ?? '') === '') $j(['error' => ['message' => 'no key']], 403);
    $now = gmdate('Y-m-d\TH:i:s\Z', time() - 86400);
    $what = substr($path, 4);
    if ($what === 'channels') $j(['items' => [['id' => 'UC' . str_repeat('a', 22), 'snippet' => ['title' => 'Kanał AGD'], 'contentDetails' => ['relatedPlaylists' => ['uploads' => 'UUx']]]]]);
    if ($what === 'playlists') $j(['items' => $_GET['id'] === 'PLmojalista01' ? [['id' => 'PLmojalista01', 'snippet' => ['title' => 'Okazje']]] : []]);
    if ($what === 'playlistItems' && ($_GET['playlistId'] ?? '') === 'PLmojalista01') {
        $second = ($_GET['pageToken'] ?? '') === 'p2';
        $j(['items' => [['contentDetails' => ['videoId' => $second ? 'DDDDDDDDDD2' : 'DDDDDDDDDD1']]]] + ($second ? [] : ['nextPageToken' => 'p2']));
    }
    if ($what === 'playlistItems') $j(['items' => array_map(fn($id) => ['contentDetails' => ['videoId' => $id, 'videoPublishedAt' => $now]], ['AAAAAAAAAA1', 'AAAAAAAAAA2', 'AAAAAAAAAA3'])]);
    if ($what === 'search') $j(['items' => [['id' => ['videoId' => 'BBBBBBBBBB1'], 'snippet' => ['channelId' => 'UCz']]]]);
    if ($what === 'videos') {
        $items = [];
        foreach (explode(',', (string)$_GET['id']) as $id) $items[] = ['id' => $id, 'snippet' => ['title' => $id === 'AAAAAAAAAA2' ? 'Mój vlog' : "Test blenderów $id", 'channelTitle' => 'Kanał AGD', 'channelId' => 'UC' . str_repeat('a', 22),
            'publishedAt' => $now, 'description' => "Toster: $self/go/t55\nhttps://instagram.com/x"], 'contentDetails' => ['duration' => $id === 'AAAAAAAAAA3' ? 'PT1H5M' : 'PT12M3S']];
        $j(['items' => $items]);
    }
}

if ($path === '/go/t55') { header("Location: $self/shop/t55", true, 302); exit; }
$page = fn(string $title, string $price = '') => print("<html><head><title>$title</title>" . ($price !== '' ? "<meta property=\"product:price:amount\" content=\"$price\"><meta property=\"product:price:currency\" content=\"PLN\">" : '') . '</head></html>');
if ($path === '/foto.png') {
    $chunk = fn(string $t, string $d) => pack('N', strlen($d)) . $t . $d . pack('N', crc32($t . $d));
    $rows = str_repeat("\0" . str_repeat("\x80\x40\x20", 200), 200);
    header('Content-Type: image/png');
    echo "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', 200, 200, 8, 2, 0, 0, 0)) . $chunk('IDAT', gzcompress($rows, 0)) . $chunk('IEND', '');
    exit;
}
if ($path === '/shop/t55') { echo "<meta property=\"og:image\" content=\"$self/foto.png\">"; $page('Toster Acme T-55', '89.00'); exit; }
if ($path === '/shop/xb200') { $page('Blender Acme XB-200 sklep', '179.90'); exit; }
if ($path === '/shop/inny') { $page('Blender Acme XB-900', '1.00'); exit; }
if ($path === '/maker/zz1') { $page('Zupownik ZZ-1 localhost'); exit; }
http_response_code(403);
