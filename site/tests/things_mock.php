<?php
// Atrapa OpenRouter dla things_test.php.
$path = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');
if (str_ends_with($path, '/models')) {
    echo json_encode(['data' => [['id' => 'mock/vision:free', 'pricing' => ['prompt' => '0', 'completion' => '0'], 'context_length' => 100000,
        'architecture' => ['input_modalities' => ['text', 'image'], 'output_modalities' => ['text']]]]]);
    exit;
}
$raw = (string)file_get_contents('php://input');
file_put_contents(__DIR__ . '/things_mock.log', $raw . "\n", FILE_APPEND);
$body = json_decode($raw, true);
$c = $body['messages'][0]['content'] ?? '';
$prompt = is_array($c) ? (string)$c[0]['text'] : (string)$c;
if (str_contains($prompt, '"claims"')) {
    preg_match_all('/"id":"([a-f0-9]{10})"/', $prompt, $m);
    $out = ['claims' => [['kind' => 'interest', 'text' => 'Prowadzisz domowy serwer.', 'items' => [$m[1][0]]],
        ['kind' => 'unused', 'text' => 'Zmyślony wniosek.', 'items' => ['0000000000']]]];
} elseif (str_contains($prompt, 'results')) {
    preg_match_all('/^\{"i":(\d+),"nazwa":"([^"]*)"/m', $prompt, $m, PREG_SET_ORDER);
    $out = ['results' => array_map(fn($x) => ['i' => (int)$x[1], 'uses' => ['kopie'], 'topics' => ['homelab'], 'acc' => ['dysk nvme'], 'q' => 'Jak używasz?'], $m)];
} elseif (str_contains($prompt, 'max_zl')) {
    $out = ['items' => [['name' => 'Mini PC', 'want' => 'na Proxmoxa | 32 GB', 'avoid' => 'używane', 'max_zl' => 1500, 'queries' => ['mini pc 32 gb']],
        ['name' => 'mini pc'], ['name' => '']]];
    if (str_contains($prompt, 'siedem rzeczy')) $out = ['items' => array_map(fn($i) => ['name' => "Rzecz $i"], range(1, 12))];
} else $out = ['name' => 'Logitech MX Master 3S', 'brand' => 'Logitech', 'model' => 'MX Master 3S', 'cat' => 'komputery'];
echo json_encode(['choices' => [['message' => ['content' => json_encode($out, JSON_UNESCAPED_UNICODE)]]]], JSON_UNESCAPED_UNICODE);
