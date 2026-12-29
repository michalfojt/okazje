<?php
declare(strict_types=1);
if (!defined('OKZ')) { http_response_code(403); exit; }
require_once __DIR__ . '/lib3.php';
require_once __DIR__ . '/lib28.php';

// Cała obsługa API dla konta gościa. Dołączany z api.php, korzysta z out() i fail().
// Zamknięta lista: tylko odczyt Ofert i Gazetek. Każda inna akcja (także dodana w przyszłości) kończy się 403.
// Odpowiedzi nie zawierają niczego, co pochodzi z ulubionych, Moich produktów ani listy sklepów właściciela.

function guest_api(string $a, string $method): never {
    if ($method !== 'GET') fail('Konto tylko do odczytu.', 403);
    require_once __DIR__ . '/lib32.php'; // SEEK_CAT
    switch ($a) {
        case 'state': {
            $db = jread('offers', ['offers' => [], 'batches' => []]);
            $cut = date('c', time() - retention_days() * 86400);
            $db['batches'] = array_values(array_filter($db['batches'], fn($b) => $b['ts'] >= $cut));
            $cats = array_map(fn($c) => ['key' => $c['key'], 'name' => $c['name']], array_values(array_filter(categories(), fn($c) => !in_array($c['key'], [NOTES_CAT, WISH_CAT, SEEK_CAT], true))));
            foreach ($db['batches'] as &$b) $b['offer_ids'] = array_values(array_filter($b['offer_ids'], fn($id) => !in_array($db['offers'][$id]['category'] ?? '', [NOTES_CAT, WISH_CAT, SEEK_CAT], true)));
            unset($b);
            $db['batches'] = array_values(array_filter($db['batches'], fn($b) => $b['offer_ids'] !== []));
            $cats[] = ['key' => 'inne', 'name' => 'Inne', 'virtual' => true];
            out(['user' => auth_user(), 'today' => date('Y-m-d'), 'retention' => retention_days(),
                 'runs' => runs_list($db), 'categories' => $cats, 'fav_ids' => []]);
        }
        case 'offers': {
            $v = offers_view((string)($_GET['run'] ?? 'latest'));
            require_once __DIR__ . '/lib7.php';
            $v['offers'] = array_values(array_filter($v['offers'], fn($o) => !in_array($o['category'] ?? '', [NOTES_CAT, WISH_CAT, SEEK_CAT], true)));
            $v['offers'] = array_map(fn($o) => ['fav' => false] + $o, $v['offers']);
            require_once __DIR__ . '/lib8.php';
            $v['offers'] = hist_annotate($v['offers'], [NOTES_CAT, WISH_CAT, SEEK_CAT]);
            out($v);
        }
        case 'shops': {
            $v = shops_view();
            out(['shops' => [], 'leaflets' => array_map(fn($l) => ['hits_count' => 0] + $l, $v['leaflets'])]);
        }
        case 'promos': {
            out(['promos' => array_map(fn($r) => ['mine' => [], 'skip' => false] + $r, leaflet_promos())]);
        }
        case 'leaflet': {
            $id = (string)($_GET['id'] ?? '');
            $v = preg_match('/^[a-f0-9]{12}$/', $id) ? leaflet_view($id) : null;
            if ($v === null) fail('Tej gazetki nie ma już na liście.', 404);
            out(['leaflet' => $v['leaflet'], 'hits' => []]);
        }
        default:
            fail('Brak dostępu.', 403);
    }
}
