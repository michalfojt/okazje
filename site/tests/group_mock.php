<?php
// Atrapa OpenRouter dla group_test.php i przeglądarki: ocenia kandydatów po słowach w nazwie.
$body = json_decode((string)file_get_contents('php://input'), true);
$prompt = (string)($body['messages'][0]['content'] ?? '');
if (preg_match('/^WEJŚCIE:\n(.*)$/mu', $prompt, $w)) {
    $res = [];
    foreach (json_decode($w[1], true) ?: [] as $c) {
        $n = mb_strtolower($c['nazwa']);
        $typ = preg_match('/borówk/u', $n) ? 'borówka amerykańska' : explode(' ', preg_replace('/[^\p{L} ]/u', '', $n))[0];
        $res[] = ['i' => $c['i'], 'kategoria' => preg_match('/borów|pomarańcz|cebul/u', $n) ? 'warzywa_owoce' : 'inne', 'typ' => $typ, 'marka_istotna' => true, 'pewnosc' => 'wysoka'];
    }
    header('Content-Type: application/json');
    echo json_encode(['choices' => [['message' => ['content' => json_encode(['results' => $res], JSON_UNESCAPED_UNICODE)]]]], JSON_UNESCAPED_UNICODE);
    exit;
}
preg_match('/^Kandydaci: (.*)$/m', $prompt, $m);
$res = [];
foreach (json_decode($m[1] ?? '[]', true) ?: [] as $c) {
    $n = mb_strtolower($c['nazwa']);
    $match = preg_match('/guacamole|sok|pasta/u', $n) ? 'no' : (str_contains($n, 'mini') ? 'unsure' : 'yes');
    $res[] = ['i' => $c['i'], 'match' => $match, 'reason' => 'atrapa: ' . $match];
}
usleep((int)getenv('MOCK_DELAY') * 1000); // podgląd paska postępu w przeglądarce
header('Content-Type: application/json');
echo json_encode(['choices' => [['message' => ['content' => json_encode(['results' => $res], JSON_UNESCAPED_UNICODE)]]]], JSON_UNESCAPED_UNICODE);
