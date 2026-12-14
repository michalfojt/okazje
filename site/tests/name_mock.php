<?php
// Atrapa OpenRouter dla name_test.php: pisarz i kontroler nazw.
$body = json_decode((string)file_get_contents('php://input'), true);
$prompt = (string)($body['messages'][0]['content'] ?? '');
preg_match('/^WEJŚCIE:\n(.*)$/mu', $prompt, $w);
$res = [];
$judge = str_contains($prompt, 'kontrolerem');
foreach (json_decode($w[1] ?? '[]', true) ?: [] as $c) {
    $n = $c['obecna'];
    if ($judge) $res[] = ['i' => $c['i'], 'score' => str_contains($n, 'niepewn') ? 80 : (str_contains($n, 'dnp') ? 85 : 97), 'reason' => 'atrapa'];
    else $res[] = ['i' => $c['i'], 'name' => str_contains($n, 'dnp') ? 'DNP WCM Plus - bezprzewodowy Print Server' : (str_contains($n, 'zmysl') ? 'Zmyślony Model 9000' : mb_strtoupper($n))];
}
header('Content-Type: application/json');
echo json_encode(['choices' => [['message' => ['content' => json_encode(['results' => $res], JSON_UNESCAPED_UNICODE)]]]], JSON_UNESCAPED_UNICODE);
