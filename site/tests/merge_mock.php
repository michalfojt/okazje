<?php
// Atrapa OpenRouter dla merge_test.php: grupowanie i kontrola grup duplikatów.
$body = json_decode((string)file_get_contents('php://input'), true);
$prompt = (string)($body['messages'][0]['content'] ?? '');
preg_match('/^WEJŚCIE:\n(.*)$/mu', $prompt, $w);
$in = json_decode($w[1] ?? '[]', true) ?: [];
$res = [];
$judge = str_contains($prompt, 'kontrolerem grup');
foreach ($in as $c) {
    if ($judge) {
        $names = implode(' ', array_column($c['pozycje'], 'nazwa'));
        $res[] = ['i' => $c['i'], 'score' => str_contains($names, 'Niepewny') ? 70 : (str_contains($names, 'Rozny') ? 30 : 95), 'reason' => 'atrapa'];
    } else {
        // jedna grupa ze wszystkich pozycji, chyba że nazwa zawiera „Osobny”
        $g = []; $solo = [];
        foreach ($c['pozycje'] as $p) { if (str_contains($p['nazwa'], 'Osobny')) $solo[] = [$p['n']]; else $g[] = $p['n']; }
        $res[] = ['i' => $c['i'], 'groups' => array_merge([$g], $solo)];
    }
}
header('Content-Type: application/json');
echo json_encode(['choices' => [['message' => ['content' => json_encode(['results' => $res], JSON_UNESCAPED_UNICODE)]]]], JSON_UNESCAPED_UNICODE);
