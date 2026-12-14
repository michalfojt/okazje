<?php
// Atrapa OpenRouter dla group_test.php i przeglądarki: ocenia kandydatów po słowach w nazwie.
$body = json_decode((string)file_get_contents('php://input'), true);
$prompt = (string)($body['messages'][0]['content'] ?? '');
preg_match('/^Kandydaci: (.*)$/m', $prompt, $m);
$res = [];
foreach (json_decode($m[1] ?? '[]', true) ?: [] as $c) {
    $n = mb_strtolower($c['nazwa']);
    $match = preg_match('/guacamole|sok|pasta/u', $n) ? 'no' : (str_contains($n, 'mini') ? 'unsure' : 'yes');
    $res[] = ['i' => $c['i'], 'match' => $match, 'reason' => 'atrapa: ' . $match];
}
header('Content-Type: application/json');
echo json_encode(['choices' => [['message' => ['content' => json_encode(['results' => $res], JSON_UNESCAPED_UNICODE)]]]], JSON_UNESCAPED_UNICODE);
