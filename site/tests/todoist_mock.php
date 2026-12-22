<?php
// Atrapa API Todoist dla todoist_test.php i podglądu w przeglądarce. Stan w pliku z TD_STATE.
$f = getenv('TD_STATE');
$s = json_decode((string)@file_get_contents($f), true) ?: [];
$s += ['tasks' => [], 'projects' => [], 'sections' => [], 'uuids' => [], 'next' => 1, 'fail' => 0, 'log' => []];
$reply = function (array $d, int $code = 200) use (&$s, $f): never {
    file_put_contents($f, json_encode($s, JSON_UNESCAPED_UNICODE));
    http_response_code($code); header('Content-Type: application/json');
    echo json_encode($d, JSON_UNESCAPED_UNICODE); exit;
};
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$s['log'][] = $path;
if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer ' . str_repeat('a', 40)) $reply(['error' => 'Forbidden'], 401);
if ($s['fail']) $reply(['error' => 'x'], $s['fail']);
$page = function (array $rows, string $key = 'results') use ($reply): never { // małe strony, żeby sprawdzić stronicowanie
    $c = (int)substr((string)($_GET['cursor'] ?? ''), 1);
    $reply([$key => array_slice(array_values($rows), $c, 3), 'next_cursor' => $c + 3 < count($rows) ? 'c' . ($c + 3) : null]);
};
if ($path === '/projects') $page($s['projects']);
if ($path === '/sections') $page($s['sections']);
if (preg_match('#^/(projects|sections)/(\w+)$#', $path, $m)) {
    foreach ($s[$m[1]] as $p) if ($p['id'] === $m[2]) $reply($p);
    $reply(['error' => 'Not found'], 404);
}
$in = fn($t) => !isset($_GET['section_id']) ? $t['project_id'] === ($_GET['project_id'] ?? '') : $t['section_id'] === $_GET['section_id'];
if ($path === '/tasks') $page(array_filter($s['tasks'], fn($t) => !$t['checked'] && $in($t)));
if ($path === '/tasks/completed/by_completion_date') {
    if (strtotime($_GET['until']) - strtotime($_GET['since']) > 90 * 86400) $reply(['error' => 'range'], 400);
    $page(array_filter($s['tasks'], fn($t) => $t['checked'] && $in($t)), 'items');
}
if ($path === '/sync') {
    $st = []; $map = [];
    foreach (json_decode($_POST['commands'], true) as $c) {
        $a = $c['args']; $u = $c['uuid']; $id = (string)($a['id'] ?? '');
        if (isset($s['uuids'][$u])) { $st[$u] = 'ok'; continue; }
        if ($c['type'] === 'item_reorder') { foreach ($a['items'] as $o) $s['tasks'][$o['id']]['child_order'] = $o['child_order']; }
        elseif ($c['type'] === 'item_add') {
            $id = 't' . $s['next']++;
            $s['tasks'][$id] = ['id' => $id, 'content' => $a['content'], 'description' => $a['description'] ?? '', 'project_id' => $a['project_id'], 'section_id' => $a['section_id'] ?? null, 'checked' => false, 'parent_id' => isset($a['parent_id']) ? ($map[$a['parent_id']] ?? $a['parent_id']) : null,
                'order_key' => !empty($s['nokeys']) ? null : ($a['order_key'] ?? 'b' . sprintf('%02d', $s['next'])), 'child_order' => 1000 + $s['next']];
            $map[$c['temp_id']] = $id;
        } elseif (!isset($s['tasks'][$id])) { $st[$u] = ['error' => 'Item not found', 'error_code' => 22, 'http_code' => 404]; continue; }
        elseif ($c['type'] === 'item_close') { $s['tasks'][$id]['checked'] = true; foreach ($s['tasks'] as &$t) if (($t['parent_id'] ?? null) === $id) $t['checked'] = true; unset($t); }
        elseif ($c['type'] === 'item_uncomplete') $s['tasks'][$id]['checked'] = false;
        elseif ($c['type'] === 'item_delete') unset($s['tasks'][$id]);
        elseif ($c['type'] === 'item_update') $s['tasks'][$id] = array_diff_key($a, ['id' => 1]) + $s['tasks'][$id];
        $s['uuids'][$u] = 1; $st[$u] = 'ok';
    }
    if (!empty($s['drop_reply'])) { $s['drop_reply'] = false; $reply(['error' => 'x'], 502); } // wykonane, ale odpowiedź przepadła
    $reply(['sync_status' => $st, 'temp_id_mapping' => $map]);
}
$reply(['error' => 'Not found'], 404);
