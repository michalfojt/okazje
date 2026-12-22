<?php
// Atrapa OpenRouter dla lfn_test.php: pisarz poprawia nazwy, kontroler ocenia.
$body = json_decode((string)file_get_contents('php://input'), true);
$prompt = (string)($body['messages'][0]['content'] ?? '');
preg_match('/^WEJŚCIE:\n(.*)$/mu', $prompt, $w);
$res = [];
if (str_contains($prompt, 'warunki promocji')) {
    $map = ['Tylko z kartom klubową' => 'Tylko z kartą klubową', '2+1 gratis' => '3+1 gratis', 'Rabat z kuponen' => 'Rabat z kuponem'];
    foreach (json_decode($w[1] ?? '[]', true) ?: [] as $c) $res[] = ['i' => $c['i'], 'text' => $map[$c['tekst']] ?? $c['tekst']];
    header('Content-Type: application/json');
    echo json_encode(['choices' => [['message' => ['content' => json_encode(['results' => $res], JSON_UNESCAPED_UNICODE)]]]], JSON_UNESCAPED_UNICODE);
    exit;
}
$judge = str_contains($prompt, 'kontrolerem');
foreach (json_decode($w[1] ?? '[]', true) ?: [] as $c) {
    $n = $c['obecna'];
    if ($judge) $res[] = ['i' => $c['i'], 'score' => str_contains($n, 'Niepewny') ? 70 : 96, 'reason' => 'atrapa'];
    else {
        $map = ['Mleko zageszczone 400 g' => 'Mleko zagęszczone 400 g', 'Kawa Jakobs 500 g' => 'Kawa Jacobs 500 g', 'Niepewny Serek 150 g' => 'Niepewny Serek Waniliowy 150 g',
            'Jogurt 150 g' => 'Jogurt 999 g', 'Czekolada 100 g' => 'Wafelek Zupełnie Inny 100 g'];
        $res[] = ['i' => $c['i'], 'name' => $map[$n] ?? $n];
    }
}
header('Content-Type: application/json');
echo json_encode(['choices' => [['message' => ['content' => json_encode(['results' => $res], JSON_UNESCAPED_UNICODE)]]]], JSON_UNESCAPED_UNICODE);
