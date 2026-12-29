<?php
declare(strict_types=1);
if (!defined('OKZ')) { http_response_code(403); exit; }
require_once __DIR__ . '/lib3.php';
require_once __DIR__ . '/lib7.php';

// Akcje v3 (Moje produkty, Gazetki). Dołączany z api.php w gałęzi default:; korzysta z out(), fail(), text() z api.php.
// Nieznana akcja: funkcja po prostu wraca, a api.php zwraca 404.

function api3(string $a, string $method, array $body): void {
    $post = function () use ($method): void {
        if ($method !== 'POST') fail('Metoda niedozwolona.', 405);
    };
    $res = function (array $r, array $extra = []): never {
        if (isset($r['err'])) fail((string)$r['err'], (int)($r['code'] ?? 400));
        out(['ok' => true] + $extra);
    };

    // „Moje rzeczy” (tylko właściciel, pilnuje tego api.php)
    if (str_starts_with($a, 'thing')) { things_api($a, $method, $body, $post); return; }
    if (str_starts_with($a, 'wish')) { wish_api($a, $body, $post); return; }

    if (($a === 'yt' || str_starts_with($a, 'yt_')) && is_file(__DIR__ . '/lib30.php')) {
        if (!is_owner()) fail('Brak dostępu.', 403);
        require_once __DIR__ . '/lib30.php';
        yt_api_action($a, $body, $post);
        return;
    }

    switch ($a) {

        // „notatki iPhone” (tylko właściciel, pilnuje tego api.php)
        case 'notes': {
            require_once __DIR__ . '/lib13.php';
            require_once __DIR__ . '/lib16.php';
            out(['notes' => notes_list(), 'token' => notes_token(), 'names' => name_status(), 'lfnames' => lfn_status(), 'dups' => merge_status()]);
        }

        // łączenie duplikatów
        case 'note_merge': {
            $post();
            require_once __DIR__ . '/lib16.php';
            $ids = array_values(array_filter(array_map(fn($x) => text($x, 20), is_array($body['ids'] ?? null) ? array_slice($body['ids'], 0, 12) : [])));
            $r = merge_manual($ids);
            if (!$r) fail('Zaznacz co najmniej dwie pozycje z listy.');
            out(['ok' => true] + $r);
        }

        case 'note_unmerge': {
            $post();
            require_once __DIR__ . '/lib16.php';
            if (!merge_unmerge(text($body['id'] ?? '', 20))) fail('Nic do rozdzielenia.', 404);
            out(['ok' => true]);
        }

        case 'note_dups_decide': {
            $post();
            require_once __DIR__ . '/lib16.php';
            if (!merge_decide(text($body['id'] ?? '', 20), text($body['action'] ?? '', 10))) fail('Nie ma takiej propozycji.', 404);
            out(['ok' => true]);
        }

        case 'note_dups_save': {
            $post();
            require_once __DIR__ . '/lib16.php';
            merge_settings((bool)($body['on'] ?? true));
            out(['ok' => true]);
        }

        case 'note_dups_run': {
            $post();
            require_once __DIR__ . '/lib16.php';
            session_write_close();
            set_time_limit(200);
            out(['ok' => true, 'result' => merge_run(60, true)]);
        }

        case 'note_rename': {
            $post();
            require_once __DIR__ . '/lib13.php';
            if (!name_manual(text($body['id'] ?? '', 20), text($body['name'] ?? '', 160))) fail('Podaj nazwę dla istniejącej pozycji.');
            out(['ok' => true]);
        }

        case 'note_names_save': {
            $post();
            require_once __DIR__ . '/lib13.php';
            $err = name_settings_save(text($body['email'] ?? '', 120), (bool)($body['on'] ?? true));
            if ($err !== null) fail($err);
            out(['ok' => true]);
        }

        case 'note_names_run': {
            $post();
            require_once __DIR__ . '/lib13.php';
            session_write_close();
            set_time_limit(200);
            out(['ok' => true, 'result' => name_run(45)]);
        }

        // nazwy pozycji gazetek (reguły, słownik marek, model)
        case 'lf_names_save': {
            $post();
            if (!is_owner()) fail('Brak dostępu.', 403);
            lfn_settings_set(['on' => (bool)($body['on'] ?? true)]);
            out(['ok' => true]);
        }

        case 'lf_names_run': {
            $post();
            if (!is_owner()) fail('Brak dostępu.', 403);
            require_once __DIR__ . '/lib13.php';
            session_write_close();
            set_time_limit(200);
            $result = ['rules' => lfn_sweep()] + lfn_run(45);
            lfn_list_push();
            out(['ok' => true, 'result' => $result]);
        }

        case 'lf_names_decide': {
            $post();
            if (!is_owner()) fail('Brak dostępu.', 403);
            if (!lfn_decide(text($body['key'] ?? '', 300), (bool)($body['accept'] ?? false), text($body['name'] ?? '', 200))) fail('Nie można zmienić tej nazwy (kolizja z inną pozycją albo pozycji już nie ma).');
            session_write_close();
            lfn_list_push();
            out(['ok' => true]);
        }

        case 'lf_brands_save': {
            $post();
            if (!is_owner()) fail('Brak dostępu.', 403);
            [$n, $err] = lfn_brands_save(text($body['text'] ?? '', 20000));
            if ($err !== null) fail($err);
            out(['ok' => true, 'count' => $n]);
        }

        case 'skipcats': {
            if (!is_owner()) fail('Brak dostępu.', 403);
            out(['cats' => skipcat_list()]);
        }

        case 'skipcat_save': {
            $post();
            if (!is_owner()) fail('Brak dostępu.', 403);
            [$list, $err] = skipcat_save(text($body['id'] ?? '', 20), text($body['name'] ?? '', 60), text($body['words'] ?? '', 3000), isset($body['on']) ? (bool)$body['on'] : null);
            if ($err !== null || $list === null) fail($err ?? 'Nie udało się zapisać.');
            out(['ok' => true, 'cats' => $list]);
        }

        case 'skipcat_toggle': {
            $post();
            if (!is_owner()) fail('Brak dostępu.', 403);
            $list = skipcat_toggle(text($body['id'] ?? '', 20), !empty($body['on']));
            if ($list === null) fail('Nie ma takiej kategorii.', 404);
            out(['ok' => true, 'cats' => $list]);
        }

        case 'skipcat_remove': {
            $post();
            if (!is_owner()) fail('Brak dostępu.', 403);
            $list = skipcat_remove(text($body['id'] ?? '', 20));
            if ($list === null) fail('Nie ma takiej kategorii.', 404);
            out(['ok' => true, 'cats' => $list]);
        }

        case 'daycats': case 'daycat_order': case 'daycat_add': case 'daycat_remove': {
            if (!is_owner()) fail('Brak dostępu.', 403);
            require_once __DIR__ . '/lib24.php';
            if ($a === 'daycats') out(['cats' => daycat_list()]);
            $post();
            if ($a === 'daycat_order') out(['ok' => true, 'cats' => daycat_order((array)($body['order'] ?? []), (array)($body['off'] ?? []))]);
            if ($a === 'daycat_add') {
                [$list, $err] = daycat_add(text($body['name'] ?? '', 40), text($body['words'] ?? '', 2000));
                if ($list === null) fail($err ?? 'Nie udało się zapisać.');
                out(['ok' => true, 'cats' => $list]);
            }
            $list = daycat_remove(text($body['id'] ?? '', 20));
            if ($list === null) fail('Nie ma takiej kategorii.', 404);
            out(['ok' => true, 'cats' => $list]);
        }

        case 'brands': {
            if (!is_owner()) fail('Brak dostępu.', 403);
            out(lfn_brand_list());
        }

        case 'brand_add': {
            $post();
            if (!is_owner()) fail('Brak dostępu.', 403);
            $err = lfn_brand_add(text($body['name'] ?? '', 80), text($body['shop'] ?? '', 60), text($body['alias'] ?? '', 800), text($body['cat'] ?? '', 80));
            if ($err !== null) fail($err);
            out(['ok' => true] + lfn_brand_list());
        }

        case 'brand_remove':
        case 'brand_restore': {
            $post();
            if (!is_owner()) fail('Brak dostępu.', 403);
            $name = text($body['name'] ?? '', 80);
            if (!($a === 'brand_remove' ? lfn_brand_remove($name) : lfn_brand_restore($name))) fail('Nie ma takiej marki.', 404);
            out(['ok' => true] + lfn_brand_list());
        }

        case 'note_add': {
            $post();
            $r = notes_add(text($body['text'] ?? '', 4000));
            if ($r['found'] === 0) fail('Wklej adres zaczynający się od http.');
            out(['ok' => true] + $r);
        }

        case 'note_delete': {
            $post();
            if (!notes_remove(text($body['id'] ?? '', 20))) fail('Nie ma takiej pozycji.', 404);
            out(['ok' => true]);
        }

        case 'note_cat': {
            $post();
            if (!notes_set_category(text($body['id'] ?? '', 20), text($body['cat'] ?? '', 60))) fail('Nie ma takiej pozycji lub kategorii.', 404);
            out(['ok' => true]);
        }

        case 'note_token': {
            $post();
            out(['ok' => true, 'token' => notes_token(true)]);
        }

        // tryb płatny dla wszystkich funkcji AI (tylko właściciel); lista modeli dopiero na życzenie
        case 'paid_state': case 'paid_models': case 'paid_set': case 'paid_off': {
            if (!is_owner()) fail('Brak dostępu.', 403);
            require_once __DIR__ . '/lib9.php';
            if ($a === 'paid_set') {
                $post();
                $err = paid_consent_set(text($body['model'] ?? '', 100), (float)($body['hours'] ?? 0), (float)($body['budget'] ?? 0));
                if ($err !== null) fail($err);
            } elseif ($a === 'paid_off') {
                $post();
                paid_consent_off();
            }
            $c = paid_consent();
            $s = gaz_settings();
            $o = ['consent' => $c, 'ended' => $c ? null : paid_last(), 'has_key' => $s['key'] !== '', 'now' => time()];
            if ($a === 'paid_models') {
                @set_time_limit(60);
                $o += ['models' => gaz_paid_models(), 'balance' => $s['key'] !== '' ? gaz_balance($s['key']) : null, 'usd_pln' => fx_rates()['USD'] ?? null, 'est_in' => GAZ_EST_IN, 'est_out' => GAZ_EST_OUT];
            }
            out($o);
        }

        case 'imgai': case 'imgai_run': case 'imgai_on': {
            if (!is_owner()) fail('Brak dostępu.', 403);
            require_once __DIR__ . '/lib14.php';
            if ($a === 'imgai') out(imgai_status());
            $post();
            if ($a === 'imgai_on') {
                imgai_patch(function (array $s) use ($body) { $s['on'] = v3_bool($body['on'] ?? null, true); return $s; });
                out(['ok' => true]);
            }
            session_write_close();
            ignore_user_abort(true);
            @set_time_limit(150);
            out(['ok' => true, 'run' => imgai_run(60, true)]);
        }

        case 'reports': case 'reports_save': case 'reports_send': {
            if (!is_owner()) fail('Brak dostępu.', 403);
            require_once __DIR__ . '/lib15.php';
            if ($a === 'reports') out(rep_status());
            $post();
            if ($a === 'reports_save') {
                $err = rep_settings_save(text($body['email'] ?? '', 120), v3_bool($body['on'] ?? null, true));
                if ($err !== null) fail($err);
                out(['ok' => true]);
            }
            session_write_close();
            ignore_user_abort(true);
            @set_time_limit(280);
            if (!rep_now()) fail('Serwer nie przyjął maila.', 502);
            out(['ok' => true]);
        }

        case 'products': {
            out(['products' => products_view()]);
        }

        case 'prod_save': {
            $post();
            $r = product_save($body);
            if (!empty($r['ok'])) rematch_hits();
            $res($r, ['product' => $r['product'] ?? null]);
        }

        case 'receipt_import': {
            $post();
            $r = receipt_import($body['receipts'] ?? null, (bool)($body['restore'] ?? false));
            if (!empty($r['ok']) && $r['added'] > 0) rematch_hits();
            $res($r, ['result' => array_diff_key($r, ['ok' => 1])]);
        }

        case 'prod_from_promo': {
            $post();
            $r = product_from_promo($body);
            if (!empty($r['ok']) && empty($r['existed'])) rematch_hits();
            $res($r, ['product' => $r['product'] ?? null, 'existed' => !empty($r['existed'])]);
        }

        case 'prod_toggle': {
            $post();
            if (!product_set_active(text($body['id'] ?? '', 20), (bool)($body['active'] ?? false))) fail('Nie ma takiego produktu.', 404);
            out(['ok' => true]);
        }

        case 'prod_delete': {
            $post();
            product_delete(text($body['id'] ?? '', 20));
            out(['ok' => true]);
        }

        case 'shops': {
            out(shops_view());
        }

        case 'shop_save': {
            $post();
            $r = shop_save($body);
            $res($r, ['shop' => $r['shop'] ?? null]);
        }

        case 'shop_toggle': {
            $post();
            if (!shop_set_active(text($body['id'] ?? '', 20), (bool)($body['active'] ?? false))) fail('Nie ma takiego sklepu.', 404);
            out(['ok' => true]);
        }

        case 'shop_delete': {
            $post();
            shop_delete(text($body['id'] ?? '', 20));
            out(['ok' => true]);
        }

        case 'leaflet': {
            $id = text($_GET['id'] ?? '', 20);
            if (!preg_match('/^[a-f0-9]{12}$/', $id)) fail('Nieprawidłowe id gazetki.');
            $v = leaflet_view($id);
            if ($v === null) fail('Tej gazetki nie ma już na liście.', 404);
            out($v);
        }

        case 'today': {
            require_once __DIR__ . '/lib18.php';
            out(today_view(is_owner()));
        }

        case 'list_get': {
            require_once __DIR__ . '/lib18.php';
            require_once __DIR__ . '/lib20.php';
            $u = list_user((string)auth_user());
            list_refresh($u);
            out(['items' => list_view(list_items($u)), 'todoist' => td_status($u)]);
        }

        // Todoist: token i lista należą do właściciela listy zakupów (gość tu nie dociera, bo guest.php ma zamkniętą listę akcji)
        case 'td_state': case 'td_lists': case 'td_token': case 'td_preview': case 'td_select': case 'td_off': case 'td_sync': {
            require_once __DIR__ . '/lib20.php';
            $u = list_user((string)auth_user());
            if ($a !== 'td_state' && $a !== 'td_lists') $post();
            // konto ze wspólną listą może ją synchronizować, ale nie zmienia cudzego tokenu ani listy
            if ($u !== (string)auth_user() && $a !== 'td_state' && $a !== 'td_sync') fail('Lista jest wspólna. Todoist ustawia właściciel.');
            session_write_close(); // zapytania do Todoist nie mogą blokować reszty strony
            @set_time_limit(120);
            $list = text($body['list'] ?? '', 130);
            try {
                if ($a === 'td_state') out(td_status($u));
                if ($a === 'td_token') $r = td_save_token($u, text($body['token'] ?? '', 300));
                elseif ($a === 'td_off') { td_off($u); $r = []; }
                elseif (td_settings($u)['token'] === '') fail('Najpierw zapisz token Todoist.');
                elseif ($a === 'td_lists') $r = ['lists' => td_lists(td_settings($u)['token'])];
                elseif ($a === 'td_preview') out(td_preview($u, $list));
                elseif ($a === 'td_select') { td_select($u, $list); td_sync($u); $r = []; }
                else { td_sync($u); $r = ['items' => list_view(list_items($u))]; }
            } catch (TdError $e) { fail($e->getMessage()); }
            out(['ok' => true, 'todoist' => td_status($u)] + $r);
        }

        case 'list_add': {
            $post();
            require_once __DIR__ . '/lib18.php';
            $u = list_user((string)auth_user());
            $r = list_add($u, $body);
            if (isset($r['err'])) fail($r['err']);
            require_once __DIR__ . '/lib20.php';
            $r['items'] = list_view($r['items']);
            out(['ok' => true, 'sync' => td_on($u)] + $r);
        }

        case 'list_done': case 'list_remove': case 'list_clear': {
            $post();
            require_once __DIR__ . '/lib18.php';
            $id = text($body['id'] ?? '', 20);
            $done = (bool)($body['done'] ?? false);
            $rec = text($body['rec'] ?? '', 20);
            $u = list_user((string)auth_user());
            $items = list_change($u, function (array $items) use ($a, $id, $done, $rec) {
                if ($a === 'list_remove' && $rec !== '') return array_filter($items, fn($x) => ($x['rec']['id'] ?? '') !== $rec);
                if ($a === 'list_clear') return array_filter($items, fn($x) => empty($x['done']));
                if ($a === 'list_remove') return array_filter($items, fn($x) => ($x['id'] ?? '') !== $id);
                return array_map(fn($x) => ($x['id'] ?? '') === $id ? ['done' => $done] + $x : $x, $items);
            });
            require_once __DIR__ . '/lib20.php';
            out(['ok' => true, 'items' => list_view($items), 'sync' => td_on($u)]);
        }

        case 'promos': {
            out(['promos' => leaflet_promos()]);
        }

        // „nie interesuje mnie”: flaga na produkcie (wspólna dla kont z edycją; gość nie dociera tu, bo guest.php odrzuca POST)
        case 'promo_skip': {
            $post();
            $names = is_array($body['names'] ?? null) ? array_map(fn($x) => text($x, 200), array_slice($body['names'], 0, 500)) : [];
            if (!$names) fail('Brak nazw produktów.');
            out(['ok' => true, 'changed' => skip_set($names, (bool)($body['skip'] ?? true))]);
        }

        // „nie interesuje mnie” przy ofertach (lib31.php)
        case 'noint': case 'noint_add': case 'noint_remove': case 'noint_never': {
            if (!is_owner()) fail('Brak dostępu.', 403);
            require_once __DIR__ . '/lib31.php';
            if ($a === 'noint') out(ni_view());
            $post();
            $id = text($body['id'] ?? '', 20);
            if ($a === 'noint_add') {
                $err = ni_add($id, is_array($body['offer'] ?? null) ? array_filter($body['offer'], 'is_string') : []);
                if ($err !== null) fail($err);
                out(['ok' => true, 'hide' => ni_mask(is_array($body['shown'] ?? null) ? $body['shown'] : [])]);
            }
            if (!ni_change($id, $a === 'noint_remove' ? null : (bool)($body['never'] ?? true))) fail('Nie ma takiej pozycji.', 404);
            out(['ok' => true] + ni_view());
        }

        case 'hist_split': {
            $post();
            if (!arch_split_set(text($body['pair'] ?? '', 40), (bool)($body['split'] ?? true))) fail('Nieprawidłowe porównanie.');
            out(['ok' => true]);
        }

        // decyzja o cenie w archiwum: ok, set (właściwa cena opakowania), drop, reset
        case 'arch_fix': {
            $post();
            if (!is_owner()) fail('Brak dostępu.', 403);
            if (!ar_fix_set(text($body['id'] ?? '', 20), text($body['action'] ?? '', 10), $body['price'] ?? null)) fail('Podaj prawidłową cenę.');
            out(['ok' => true]);
        }

        case 'groups': case 'group_merge': case 'group_update': case 'group_member': case 'group_delete': case 'group_item': case 'group_run': case 'group_status': case 'group_proposal': case 'group_suggest': {
            if (!is_owner()) fail('Brak dostępu.', 403);
            if ($a === 'groups') out(groups_report());
            if ($a === 'group_status') { session_write_close(); out(group_status()); }
            $post();
            $gid = text($body['id'] ?? '', 20);
            if ($a === 'group_merge') { $r = group_merge($body); $res($r, ['id' => $r['id'] ?? null]); }
            if ($a === 'group_update' && !group_update($gid, $body)) fail('Nie ma takiego produktu.', 404);
            if ($a === 'group_member' && !group_member_action($gid, (string)($body['key'] ?? ''), text($body['action'] ?? '', 10))) fail('Nie ma takiej pozycji.', 404);
            if ($a === 'group_item' && !group_item_action($gid, (string)($body['key'] ?? ''), text($body['action'] ?? '', 10), text($body['var'] ?? '', 20))) {
                fail('Nie udało się: sprawdź gramaturę (np. 500 g).');
            }
            if ($a === 'group_delete' && !group_delete($gid)) fail('Nie ma takiego produktu.', 404);
            if ($a === 'group_proposal') {
                require_once __DIR__ . '/lib12.php';
                $r = proposal_action(text($body['id'] ?? '', 40), text($body['action'] ?? '', 10), (array)($body['keys'] ?? []), text($body['name'] ?? '', 160));
                $res($r, ['id' => $r['id'] ?? null]);
            }
            if ($a === 'group_suggest') {
                locked(function () use ($body) { $db = groups_db(); $db['suggest'] = v3_bool($body['on'] ?? null, true); groups_write($db); });
            }
            if ($a === 'group_run') {
                session_write_close(); // zapytania do modelu trwają i nie mogą blokować reszty strony
                ignore_user_abort(true); // zamknięcie strony nie przerywa przebiegu
                @set_time_limit(150);
                out(['ok' => true, 'run' => group_run(90, 'button')]);
            }
            out(['ok' => true]);
        }

        case 'group_eval': {
            if (!is_owner()) fail('Brak dostępu.', 403);
            $post();
            require_once __DIR__ . '/lib11.php';
            session_write_close();
            $op = text($body['op'] ?? '', 10);
            if ($op === 'models') out(['models' => geval_models()]);
            if ($op === 'set') {
                $err = geval_set_save((array)($body['items'] ?? []), (array)($body['gold'] ?? []), (array)($body['soft'] ?? []));
                if ($err !== null) fail($err);
                out(['ok' => true]);
            }
            if ($op === 'run') {
                @set_time_limit(150);
                $r = geval_run(text($body['model'] ?? '', 120), max(0, (int)($body['batch'] ?? 0)),
                    (int)($body['size'] ?? 25), text($body['reasoning'] ?? 'off', 5));
                if (isset($r['err'])) fail($r['err']);
                out($r);
            }
            out(geval_report());
        }

        case 'leaflet_search': {
            out(['results' => leaflet_search(text($_GET['q'] ?? '', 80))]);
        }

        default:
            return;
    }
}

function things_api(string $a, string $method, array $body, callable $post): void {
    require_once __DIR__ . '/lib27.php';
    $id = text($body['id'] ?? '', 20);
    $image = function () use ($body): ?string {
        $u = (string)($body['image'] ?? '');
        if ($u === '') return null;
        $bin = str_starts_with($u, 'data:image/jpeg;base64,') ? base64_decode(substr($u, 23), true) : false;
        $i = $bin !== false && strlen($bin) <= TH_IMG_MAX ? @getimagesizefromstring($bin) : false;
        return $i && $i[2] === IMAGETYPE_JPEG ? $u : fail('Zdjęcie musi być w formacie JPEG i mieć do 2,5 MB.');
    };
    $done = fn(array $extra = []) => out(['ok' => true] + $extra + ['unwished' => $GLOBALS['wish_removed'] ?? [], 'state' => things_state()]);
    $long = function (): void { session_write_close(); set_time_limit(200); };

    if ($a === 'things') out(things_state());
    if ($a === 'things_marks') { $gone = things_sweep_wish(); out(['marks' => things_marks(), 'unwished' => $gone]); }
    if ($a === 'thing_img') {
        $f = th_img_path((string)($_GET['id'] ?? ''));
        if (!$f) fail('Brak zdjęcia.', 404);
        $type = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'][pathinfo($f, PATHINFO_EXTENSION)];
        header('Content-Type: ' . $type);
        header('Cache-Control: private, max-age=86400');
        header('Content-Length: ' . filesize($f));
        readfile($f);
        exit;
    }
    if ($a === 'things_export') {
        $fmt = ($_GET['format'] ?? '') === 'json' ? 'json' : 'csv';
        header('Content-Type: ' . ($fmt === 'json' ? 'application/json' : 'text/csv') . '; charset=utf-8');
        header('Content-Disposition: attachment; filename="moje-rzeczy-' . date('Y-m-d') . '.' . $fmt . '"');
        echo things_export($fmt);
        exit;
    }

    $post();
    switch ($a) {
        case 'thing_save': {
            $in = is_array($body['item'] ?? null) ? $body['item'] : [];
            $img = $image();
            if (!empty($in['newcat'])) { $k = things_cat_add((string)$in['newcat']); if ($k !== null) $in['cat'] = $k; }
            $r = things_save($in, !empty($body['force']));
            if (isset($r['err'])) fail($r['err'], (int)($r['code'] ?? 400));
            if (isset($r['dup'])) out(['dup' => $r['dup'], 'unwished' => $GLOBALS['wish_removed'] ?? []]);
            if ($img !== null) th_img_store($r['id'], (string)base64_decode(substr($img, 23), true));
            elseif (!empty($body['image_from'])) th_img_from($r['id'], (string)$body['image_from']);
            elseif (!empty($body['image_remove'])) {
                th_img_delete($r['id']);
                things_patch(function (array &$d) use ($r) { foreach ($d['items'] as &$it) if ($it['id'] === $r['id']) $it['img'] = ''; return null; });
            }
            $done(['id' => $r['id']]);
        }
        case 'things_bulk': $done(things_bulk(mb_substr((string)($body['text'] ?? ''), 0, 20000)));
        case 'thing_remove': if (!things_remove($id)) fail('Nie ma takiego przedmiotu.', 404); $done();
        case 'thing_inbox': things_inbox_take(text($body['name'] ?? '', 160), !empty($body['add'])); $done();
        case 'thing_suggest': {
            $img = $image();
            $name = text($body['name'] ?? '', 160);
            if ($img === null && $name === '') fail('Podaj nazwę albo zdjęcie.');
            $long();
            $r = things_suggest($name, $img);
            if (isset($r['err'])) fail($r['err'], 502);
            out(['ok' => true, 'suggest' => $r]);
        }
        case 'things_enrich': $long(); $done(things_enrich(90));
        case 'things_profile': {
            $long();
            things_enrich(40);
            $r = things_profile_build();
            if (isset($r['err'])) fail($r['err'], 502);
            $done($r);
        }
        case 'things_claim': if (!things_claim($id, text($body['action'] ?? '', 5), text($body['text'] ?? '', 300))) fail('Nie ma takiego wniosku.', 404); $done();
        case 'thing_seek': {
            require_once __DIR__ . '/lib32.php';
            $long();
            seek_save((string)($body['text'] ?? ''));
            $done();
        }
        case 'thing_seek_drop': { require_once __DIR__ . '/lib32.php'; if (!seek_drop($id)) fail('Nie ma takiej pozycji.', 404); $done(); }
        case 'things_feed': things_patch(function (array &$d) use ($body) { $d['feed'] = !empty($body['on']); return null; }); $done();
    }
    fail('Nieznana akcja.', 404);
}

// „Chcę to mieć” (tylko właściciel, pilnuje tego api.php)
function wish_api(string $a, array $body, callable $post): void {
    require_once __DIR__ . '/lib28.php';
    $done = fn() => out(['ok' => true, 'state' => wish_state()]);
    if ($a === 'wish') { require_once __DIR__ . '/lib27.php'; things_sweep_wish(); out(wish_state()); }
    $post();
    $id = text($body['id'] ?? '', 20);
    switch ($a) {
        case 'wish_add': {
            $r = wish_add(mb_substr((string)($body['text'] ?? ''), 0, 1200), $body['target'] ?? null);
            if (isset($r['err'])) fail($r['err']);
            $done();
        }
        case 'wish_save': if (!wish_save($id, (string)($body['name'] ?? ''), $body['target'] ?? null)) fail('Nie ma takiej pozycji.', 404); $done();
        case 'wish_list_new': { $r = wl_new((string)($body['name'] ?? '')); if (isset($r['err'])) fail($r['err']); $done(); }
        case 'wish_list_all': if (!wl_add_all($id)) fail('Nie ma takiej listy.', 404); $done();
        case 'wish_list_pass': if (!wl_gen_pass($id)) fail('Nie ma takiej listy.', 404); $done();
        case 'wish_list_del': wl_delete($id); $done();
        case 'wish_list_item': if (!wl_toggle($id, text($body['item'] ?? '', 20), !empty($body['on']))) fail('Nie ma takiej listy albo pozycji.', 404); $done();
        case 'wish_card': if (!wl_card_save($id, (string)($body['title'] ?? ''), (string)($body['desc'] ?? ''), (string)($body['url'] ?? ''))) fail('Nie ma takiej pozycji.', 404); $done();
        // pozycja z serduszkiem: najpierw api fav (on=false), potem to czyści dopiski
        case 'wish_remove': wish_forget($id); $done();
    }
    fail('Nieznana akcja.', 404);
}
