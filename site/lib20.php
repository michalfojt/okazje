<?php
declare(strict_types=1);
if (!defined('OKZ')) { http_response_code(403); exit; }

// Lista zakupów <-> Todoist (ekran Więcej, „Integracje”). Każde konto ma własny token i własną listę.
//
// data/todoist.json: {konto: {token, project, section, label, last, msg, del: [{id, op, at}]}}
//   del: pozycje usunięte z listy na stronie; op: delete | close | none, at: kiedy wysłano (0 = jeszcze nie)
// Pozycja listy (data/shoplist.json) połączona z zadaniem ma pole td:
//   id, name (treść zadania widziana ostatnio), done (stan znany Todoist), src (true = zadanie powstało w Todoist),
//   at (kiedy coś ostatnio wysłano), desc (opis wysłany ostatnio; null = opis użytkownika, nie ruszamy)
//   Opis zmieniony ręcznie w Todoist nie jest nadpisywany.
// Kolejność: zadania ze strony tworzą blok ułożony jak list_sort(); ord = kolejność ostatnio wysłana,
//   więc ręczne przestawienie w Todoist zostaje do następnej zmiany na liście.
//
// Zapytania sieciowe idą poza locked(), bo ta blokada wstrzymuje całą stronę.

require_once __DIR__ . '/lib18.php';

const TD_GRACE = 60;        // tyle sekund po wysłaniu zmiany odczyt z Todoist może być jeszcze nieaktualny
const TD_MAX_PAGES = 10;    // 10 x 200 zadań
const TD_BATCH = 100;       // limit poleceń w jednym zapytaniu /sync

class TdError extends RuntimeException {}

function td_all(): array { $d = jread('todoist', []); return is_array($d) ? $d : []; }

function td_settings(string $user): array {
    $s = td_all()[$user] ?? [];
    return (is_array($s) ? $s : []) + ['token' => '', 'project' => '', 'section' => '', 'label' => '', 'last' => null, 'msg' => null, 'del' => [], 'ord' => '', 'rec' => []];
}

/** Zapis ustawień konta. Wołać wewnątrz locked(). */
function td_put(string $user, ?array $s): void {
    $d = td_all();
    if ($s === null) unset($d[$user]); else $d[$user] = $s;
    jwrite('todoist', $d);
    @chmod(data_dir() . '/todoist.json', 0600);
}

function td_on(string $user): bool { if (list_user($user) !== $user) return false; $s = td_settings($user); return $s['token'] !== '' && $s['project'] !== ''; }

/** To, co wolno pokazać w przeglądarce (bez tokenu). */
function td_status(string $user): array {
    $s = td_settings($user);
    return [
        'has_token' => $s['token'] !== '', 'on' => td_on($user), 'label' => $s['label'], 'last' => $s['last'], 'msg' => $s['msg'],
        'list' => $s['project'] . ($s['section'] !== '' ? ':' . $s['section'] : ''),
        'url' => $s['project'] === '' ? null : 'https://app.todoist.com/app/' . ($s['section'] !== '' ? 'section/' . $s['section'] : 'project/' . $s['project']),
    ];
}

/** @return array odpowiedź JSON; błąd = TdError z komunikatem dla użytkownika */
function td_http(string $token, string $path, array $query = [], ?array $form = null): array {
    $url = rtrim((string)cfg('todoist_base', 'https://api.todoist.com/api/v1'), '/') . $path . ($query ? '?' . http_build_query($query) : '');
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token],
    ]);
    if ($form !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($form));
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $j = is_string($raw) ? json_decode($raw, true) : null;
    if ($code === 200 && is_array($j)) return $j;
    throw new TdError(match (true) {
        $code === 0 => 'Brak połączenia z Todoist.',
        $code === 401 || $code === 403 => 'Todoist odrzucił token. Wklej aktualny token w Więcej, „Integracje”.',
        $code === 404 => 'Nie ma już tej listy w Todoist. Wybierz inną w Więcej, „Integracje”.',
        $code === 429 => 'Todoist chwilowo ogranicza liczbę zapytań. Kolejna próba nastąpi automatycznie.',
        default => 'Todoist odpowiedział błędem ' . $code . '.',
    }, $code);
}

/** Wszystkie strony wyniku. $complete = false, gdy zadań jest więcej niż limit stron. */
function td_pages(string $token, string $path, array $query, bool &$complete = true): array {
    $out = []; $cursor = null; $complete = true;
    for ($i = 0; $i < TD_MAX_PAGES; $i++) {
        $j = td_http($token, $path, $query + ['limit' => 200] + ($cursor ? ['cursor' => $cursor] : []));
        $rows = $j['results'] ?? $j['items'] ?? null;
        if (!is_array($rows)) throw new TdError('Todoist zwrócił nieznaną odpowiedź.');
        array_push($out, ...array_values(array_filter($rows, 'is_array')));
        $cursor = $j['next_cursor'] ?? null;
        if (!$cursor) return $out;
    }
    $complete = false;
    return $out;
}

/** Listy (projekty) i ich sekcje do wyboru. @return list<array{id:string,name:string}> */
function td_lists(string $token): array {
    $sections = [];
    foreach (td_pages($token, '/sections', []) as $x) {
        if (empty($x['is_deleted']) && empty($x['is_archived'])) $sections[(string)($x['project_id'] ?? '')][] = $x;
    }
    $out = [];
    foreach (td_pages($token, '/projects', []) as $p) {
        if (!empty($p['is_deleted']) || !empty($p['is_archived'])) continue;
        $id = (string)($p['id'] ?? '');
        $name = !empty($p['inbox_project']) ? 'Skrzynka spraw (Inbox)' : mb_substr((string)($p['name'] ?? ''), 0, 120);
        $out[] = ['id' => $id, 'name' => $name];
        foreach ($sections[$id] ?? [] as $x) $out[] = ['id' => $id . ':' . $x['id'], 'name' => $name . ' / ' . mb_substr((string)($x['name'] ?? ''), 0, 120)];
    }
    return $out;
}

/** Sprawdza token zapytaniem o listy i dopiero wtedy go zapisuje. @return array{lists:list<array>} */
function td_save_token(string $user, string $token): array {
    if (!preg_match('/^[A-Za-z0-9_-]{20,200}$/D', $token)) throw new TdError('To nie wygląda na token API Todoist (ciąg liter i cyfr bez spacji).');
    try { $lists = td_lists($token); }
    catch (TdError $e) { throw in_array($e->getCode(), [401, 403], true) ? new TdError('Todoist nie przyjął tego tokenu. Skopiuj go jeszcze raz.') : $e; }
    locked(function () use ($user, $token, $lists) {
        $s = td_settings($user);
        $cur = $s['project'] . ($s['section'] !== '' ? ':' . $s['section'] : '');
        // token innego konta: poprzednio wybranej listy tam nie ma
        if ($s['project'] !== '' && !in_array($cur, array_column($lists, 'id'), true)) {
            td_unlink_items($user);
            $s = ['project' => '', 'section' => '', 'label' => '', 'last' => null, 'del' => [], 'ord' => '', 'rec' => []] + $s;
        }
        td_put($user, ['token' => $token, 'msg' => null] + $s);
    });
    return ['lists' => $lists];
}

/** Zrywa powiązania: zadania utworzone w Todoist znikają ze strony (zostają w Todoist). Wewnątrz locked(). */
function td_unlink_items(string $user): void {
    $d = jread('shoplist', []);
    $rows = [];
    foreach (is_array($d[$user] ?? null) ? $d[$user] : [] as $x) {
        if (!empty($x['td']['src'])) continue;
        unset($x['td']);
        $rows[] = $x;
    }
    $d[$user] = $rows;
    jwrite('shoplist', $d);
}

function td_split(string $list): ?array {
    return preg_match('/^([A-Za-z0-9_-]{1,64})(?::([A-Za-z0-9_-]{1,64}))?$/D', $list, $m) ? [$m[1], $m[2] ?? ''] : null;
}

function td_select(string $user, string $list): void {
    $s = td_settings($user);
    if ($s['token'] === '') throw new TdError('Najpierw zapisz token.');
    $row = null;
    foreach (td_lists($s['token']) as $x) if ($x['id'] === $list) $row = $x;
    if (!$row) throw new TdError('Nie ma takiej listy w Todoist.');
    [$project, $section] = td_split($list) ?? throw new TdError('Nieprawidłowa lista.');
    locked(function () use ($user, $project, $section, $row) {
        $s = td_settings($user);
        if ([$s['project'], $s['section']] !== [$project, $section]) { td_unlink_items($user); $s['del'] = []; $s['last'] = null; $s['ord'] = ''; $s['rec'] = []; }
        td_put($user, ['project' => $project, 'section' => $section, 'label' => $row['name'], 'msg' => null] + $s);
    });
}

function td_off(string $user): void {
    locked(function () use ($user) { td_unlink_items($user); td_put($user, null); });
}

/** Otwarte zadania wybranej listy. @return array<string,array> id => zadanie */
function td_active(string $token, string $project, string $section, bool &$complete = true): array {
    $q = $section !== '' ? ['section_id' => $section] : ['project_id' => $project];
    $out = [];
    foreach (td_pages($token, '/tasks', $q, $complete) as $t) {
        if (empty($t['id']) || !empty($t['checked']) || !empty($t['is_deleted'])) continue;
        $out[(string)$t['id']] = $t;
    }
    return $out;
}

/** Treść zadania bez znaczników Markdown. */
function td_name(string $content): string {
    $t = preg_replace('/\[([^\]]+)\]\([^)\s]*\)/u', '$1', $content) ?? $content;
    return mb_substr(trim(str_replace(['**', '__', '`'], '', $t)), 0, 200);
}

/** Następny klucz kolejności (fractional indexing: litera = długość części całkowitej, cyfry w systemie 62). null = nieznany format. */
function td_key_next(string $key): ?string {
    if (!preg_match('/^[A-Za-z][0-9A-Za-z]+$/D', $key)) return null;
    $h = $key[0];
    $len = $h >= 'a' ? ord($h) - ord('a') + 2 : ord('Z') - ord($h) + 2;
    if (strlen($key) < $len) return null;
    $abc = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
    $d = substr($key, 1, $len - 1);
    for ($i = strlen($d) - 1; $i >= 0; $i--) {
        $v = strpos($abc, $d[$i]) + 1;
        if ($v < 62) { $d[$i] = $abc[$v]; return $h . $d; }
        $d[$i] = '0';
    }
    if ($h === 'Z') return 'a0';
    if ($h === 'z') return null;
    $h = chr(ord($h) + 1);
    return $h . ($h > 'a' ? $d . '0' : substr($d, 0, -1));
}

/**
 * Kolejność zadań ze strony: sklep, grupa towarowa, nazwa. Zadania wpisane w Todoist nie są ruszane.
 * @param list<array> $rows otwarte pozycje w docelowej kolejności, z polem tid ('' = dopiero dodawana)
 * @param array<string,array> $remote zadania brane pod uwagę
 * @return ?array{keys:array<string,string>,reorder:list<array>} klucze wg id pozycji albo pełna lista dla item_reorder; null = spróbować przy następnej synchronizacji
 */
function td_order(array $rows, array $remote, string $section): ?array {
    $where = fn(array $t) => ($t['section_id'] ?? '') . '|' . ($t['parent_id'] ?? '');
    $sets = [];
    foreach ($rows as $x) $sets[$x['tid'] === '' ? $section . '|' : $where($remote[$x['tid']])][] = $x;
    $out = ['keys' => [], 'reorder' => []];
    foreach ($sets as $w => $set) {
        $sib = array_filter($remote, fn($t) => $where($t) === (string)$w);
        $keyed = !array_filter($sib, fn($t) => !is_string($t['order_key'] ?? null) || td_key_next($t['order_key']) === null);
        uasort($sib, fn($a, $b) => $keyed ? strcmp($a['order_key'], $b['order_key']) : ($a['child_order'] ?? 0) <=> ($b['child_order'] ?? 0));
        $now = array_map('strval', array_keys($sib));
        $want = array_column($set, 'tid');
        $new = in_array('', $want, true);
        // już obok siebie i po kolei
        if (!$new && array_slice($now, (int)array_search($want[0], $now, true), count($want)) === $want) continue;
        if ($keyed) {
            $k = $sib ? end($sib)['order_key'] : 'Zz';
            foreach ($set as $x) { $k = td_key_next($k); if ($k === null) return null; $out['keys'][$x['id']] = $k; }
        } elseif ($new) return null;
        else foreach (array_merge(array_values(array_diff($now, $want)), $want) as $i => $id) $out['reorder'][] = ['id' => $id, 'child_order' => $i + 1];
    }
    return $out;
}

/** Stały identyfikator polecenia: powtórzone po zerwanym połączeniu nie doda zadania drugi raz. */
function td_uuid(string ...$parts): string {
    $h = sha1(implode('|', $parts));
    return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-5' . substr($h, 13, 3) . '-a' . substr($h, 17, 3) . '-' . substr($h, 20, 12);
}

/** Pozycja znika z listy na stronie: co zrobić z zadaniem. Wołane z list_change(), wewnątrz locked(). */
function td_removed(string $user, array $rows): void {
    $s = td_settings($user);
    if ($s['project'] === '') return;
    foreach ($rows as $x) {
        $td = $x['td'] ?? null;
        if (!$td) continue;
        // zadanie wpisane w Todoist jest odhaczane, nie kasowane: da się je tam przywrócić
        $op = !empty($td['done']) ? 'none' : (!empty($x['done']) || !empty($td['src']) ? 'close' : 'delete');
        $s['del'][] = ['id' => $td['id'], 'op' => $op, 'at' => $op === 'none' ? time() : 0];
    }
    td_put($user, $s);
}

/** Ile pozycji doszłoby po każdej stronie przy wyborze tej listy. */
function td_preview(string $user, string $list): array {
    [$project, $section] = td_split($list) ?? throw new TdError('Nieprawidłowa lista.');
    $remote = td_active(td_settings($user)['token'], $project, $section);
    $names = array_map(fn($t) => slug(td_name((string)$t['content'])), $remote);
    $out = $same = 0;
    foreach (list_items($user) as $x) {
        if (!empty($x['done']) || !empty($x['td']['src'])) continue;
        $k = array_search(slug((string)$x['name']), $names, true);
        if ($k === false) $out++; else { $same++; unset($names[$k]); }
    }
    return ['in' => count($names), 'out' => $out, 'same' => $same];
}

/** Synchronizacja jednego konta w obie strony. @return array status jak td_status() */
function td_sync(string $user): array {
    if (!td_on($user)) return td_status($user);
    $lk = fopen(data_dir() . '/.todoist-' . substr(sha1($user), 0, 12) . '.lock', 'c');
    for ($i = 0; !flock($lk, LOCK_EX | LOCK_NB); $i++) {
        if ($i >= 40) return td_status($user); // inna synchronizacja trwa, ta zmiana pójdzie w następnej
        usleep(200000);
    }
    $s = td_settings($user);
    $msg = null; $ok = false;
    try { $msg = td_sync_run($user, $s); $ok = true; }
    catch (TdError $e) { $msg = $e->getMessage(); }
    finally { flock($lk, LOCK_UN); fclose($lk); }
    locked(function () use ($user, $s, $msg, $ok) {
        $now = td_settings($user);
        if ($now['token'] !== $s['token'] || $now['project'] !== $s['project']) return;
        $now['msg'] = $msg;
        if ($ok) $now['last'] = date('c');
        td_put($user, $now);
    });
    return td_status($user);
}

/** @return ?string ostrzeżenie do pokazania (nie wszystko się udało) */
function td_sync_run(string $user, array $s): ?string {
    [$token, $project, $section] = [$s['token'], $s['project'], $s['section']];
    list_refresh($user);
    $items = list_items($user); // migawka; wynik nakładany jest na aktualny stan pod blokadą
    $start = time();
    $complete = true;
    $remote = td_active($token, $project, $section, $complete);
    $warn = $complete ? null : 'Lista w Todoist jest za długa, pobrano tylko część zadań.';

    // zadania, których nie ma wśród otwartych: kupione czy usunięte
    $fresh = fn(array $td) => $start - (int)($td['at'] ?? 0) < TD_GRACE;
    $gone = array_filter($items, fn($x) => isset($x['td']) && empty($x['done']) && empty($x['td']['done']) && !isset($remote[$x['td']['id']]) && !$fresh($x['td']));
    $bought = [];
    if (!$complete) $gone = [];
    if ($gone) {
        // pusta odpowiedź po skasowaniu lub zarchiwizowaniu listy nie może wyczyścić listy na stronie
        foreach (array_filter(['/projects/' . $project, $section !== '' ? '/sections/' . $section : null]) as $path) {
            $c = td_http($token, $path);
            if (!empty($c['is_archived']) || !empty($c['is_deleted'])) throw new TdError('Nie ma już tej listy w Todoist. Wybierz inną w Więcej, „Integracje”.', 404);
        }
        $since = max($start - 85 * 86400, $s['last'] ? strtotime($s['last']) - 86400 : 0);
        $full = true;
        foreach (td_pages($token, '/tasks/completed/by_completion_date', ['since' => gmdate('Y-m-d\TH:i:s\Z', $since), 'until' => gmdate('Y-m-d\TH:i:s\Z', $start + 86400), 'project_id' => $project], $full) as $t) {
            $bought[(string)($t['id'] ?? '')] = true;
        }
        if (!$full) $gone = array_filter($gone, fn($x) => isset($bought[$x['td']['id']]));
    }

    $patch = []; $drop = []; $cmd = []; $on = []; $adds = []; $rows = [];
    $flat = fn(?string $t) => trim((string)preg_replace('/\s+/u', ' ', (string)$t));
    $add = function (string $type, array $args, callable $done, ?string $uuid = null, ?string $temp = null) use (&$cmd, &$on): void {
        $uuid ??= td_uuid($type, json_encode($args), bin2hex(random_bytes(8)));
        $cmd[] = ['type' => $type, 'uuid' => $uuid, 'args' => $args] + ($temp ? ['temp_id' => $temp] : []);
        $on[$uuid] = $done;
    };
    $linked = array_flip(array_filter(array_map(fn($x) => $x['td']['id'] ?? null, $items)));
    $blocked = array_flip(array_column($s['del'], 'id'));
    $parents = td_recipes($user, $s, $items, $remote, $complete);
    $free = array_diff_key($remote, $linked, $blocked, array_flip($parents));
    $freeNames = array_filter(array_map(fn($t) => slug(td_name((string)$t['content'])), $free));

    foreach ($items as $ix => $x) {
        $id = $x['id']; $done = !empty($x['done']);
        if (!isset($x['td'])) {
            if ($done) continue;
            $rec = $x['rec']['id'] ?? null;
            if ($rec !== null && !isset($parents[$rec])) continue; // zadanie przepisu nie powstało, następnym razem
            $k = $rec !== null ? false : array_search(slug((string)$x['name']), $freeNames, true);
            if ($k !== false) {
                $patch[$id]['td'] = ['id' => (string)$k, 'name' => (string)$free[$k]['content'], 'done' => false, 'src' => false, 'at' => 0,
                    'desc' => $flat($free[$k]['description'] ?? '') === '' ? '' : null];
                $rows[] = ['tid' => (string)$k] + $x;
                unset($free[$k], $freeNames[$k]);
                continue;
            }
            $try = (int)($x['td_n'] ?? 0);
            $uuid = td_uuid('add', $user, $id, $project, $section, (string)$try);
            $temp = td_uuid('temp', $uuid);
            $args = ['content' => $x['name'], 'description' => list_desc($x), 'project_id' => $project] + ($section !== '' ? ['section_id' => $section] : [])
                + ($rec !== null ? ['parent_id' => $parents[$rec]] : []);
            $add('item_add', $args, function (bool $ok, array $map) use (&$patch, $id, $temp, $x, $try, $start) {
                if (isset($map[$temp])) $patch[$id]['td'] = ['id' => (string)$map[$temp], 'name' => $x['name'], 'done' => false, 'src' => false, 'at' => $start, 'desc' => list_desc($x)];
                // polecenie wykonane już wcześniej: następna synchronizacja połączy po nazwie albo doda od nowa
                elseif ($ok) $patch[$id]['td_n'] = $try + 1;
            }, $uuid, $temp);
            $adds[$id] = count($cmd) - 1;
            $rows[] = ['tid' => ''] + $x;
            continue;
        }
        $td = $x['td']; $tid = (string)$td['id']; $was = !empty($td['done']); $r = $remote[$tid] ?? null;
        if ($done !== $was) {
            // zmiana na stronie, o której Todoist jeszcze nie wie
            if (($done && $r) || (!$done && !$r) || $fresh($td)) {
                $add($done ? 'item_close' : 'item_uncomplete', ['id' => $tid], function (bool $ok) use (&$patch, $id, $td, $done, $x, $start) {
                    if ($ok) $patch[$id]['td'] = ['done' => $done, 'at' => $start] + $td;
                    // zadania nie da się przywrócić (skasowane w Todoist): powstanie nowe
                    elseif (!$done) { $patch[$id]['td'] = null; $patch[$id]['td_n'] = (int)($x['td_n'] ?? 0) + 1; return true; }
                    return false;
                });
            } else $patch[$id]['td'] = ['done' => $done] + $td;
            continue;
        }
        if ($r && !$done && empty($td['src'])) {
            $rows[] = ['tid' => $tid] + $x;
            // nazwa poprawiona na stronie (lib17.php): idzie do Todoist, o ile nikt jej tam nie zmienił
            if (!empty($x['ren'])) {
                $name = (string)$x['name'];
                if ((string)$r['content'] !== (string)$td['name'] || (string)$r['content'] === $name) $patch[$id]['ren'] = false;
                else $add('item_update', ['id' => $tid, 'content' => $name], function (bool $ok) use (&$patch, $id, $td, $name, $start) {
                    if (!$ok) return;
                    $patch[$id]['ren'] = false;
                    $patch[$id]['td'] = ['name' => $name, 'at' => $start] + ($patch[$id]['td'] ?? $td);
                });
            }
            $want = list_desc($x);
            $theirs = $flat($r['description'] ?? '');
            // starsze pozycje nie mają zapamiętanego opisu: ten w Todoist pochodzi ze strony
            $last = array_key_exists('desc', $td) ? $td['desc'] : $theirs;
            if ($last !== null && $theirs === $flat($last) && $flat($want) !== $theirs) {
                $add('item_update', ['id' => $tid, 'description' => $want], function (bool $ok) use (&$patch, $id, $td, $want, $start) {
                    if ($ok) $patch[$id]['td'] = ['desc' => $want, 'at' => $start] + ($patch[$id]['td'] ?? $td);
                });
            }
        }
        if ($fresh($td)) continue;
        if (!$r) {
            if (!$done && isset($gone[$ix])) {
                if (isset($bought[$tid])) { $patch[$id]['done'] = true; $patch[$id]['td'] = ['done' => true] + $td; }
                else $drop[$id] = true;
            }
            continue;
        }
        if ($done) { $patch[$id]['done'] = false; $patch[$id]['td'] = ['done' => false] + $td; continue; } // przywrócone w Todoist
        $content = (string)$r['content'];
        if ($content !== (string)$td['name'] && td_name($content) !== '') {
            $patch[$id]['name'] = td_name($content);
            $patch[$id]['td'] = $td = ['name' => $content] + $td;
        }
        if (!empty($td['src'])) {
            $note = v3_str($r['description'] ?? null, 200);
            if ($note !== ($x['note'] ?? null)) $patch[$id]['note'] = $note;
        }
    }

    // kolejność: tylko gdy zmienił się skład listy, sklepy albo grupy
    $rows = list_sort(array_filter($rows, fn($x) => !isset($x['rec']))); // podzadania przepisu trzymają własną kolejność
    $ord = sha1(implode(',', array_column($rows, 'id')));
    if ($rows && $ord !== $s['ord']) {
        // zadania właśnie zamykane lub kasowane nie liczą się jako sąsiedzi
        $leaving = array_flip(array_column($s['del'], 'id'));
        foreach ($items as $x) if (!empty($x['done']) && isset($x['td'])) $leaving[$x['td']['id']] = true;
        $o = td_order($rows, array_diff_key($remote, $leaving), $section);
        if ($o === null) $ord = $s['ord'];
        $none = function () { return null; };
        $tids = array_column($rows, 'tid', 'id');
        foreach ($o['keys'] ?? [] as $id => $k) {
            if (isset($adds[$id])) $cmd[$adds[$id]]['args']['order_key'] = $k;
            else $add('item_update', ['id' => $tids[$id], 'order_key' => $k], $none);
        }
        if (!empty($o['reorder'])) $add('item_reorder', ['items' => $o['reorder']], $none);
    }

    // usunięte na stronie
    $sent = [];
    foreach ($s['del'] as $d) {
        if ($d['at']) continue;
        $add($d['op'] === 'delete' ? 'item_delete' : 'item_close', ['id' => (string)$d['id']], function () use (&$sent, $d, $remote) {
            $sent[$d['id']] = true;
            return !isset($remote[$d['id']]); // zadania i tak już nie ma: to nie błąd
        });
    }

    $err = td_commands($token, $cmd, $on);

    // nowe zadania z Todoist
    $import = [];
    $titles = [];
    foreach ($items as $x) if (isset($x['rec'])) $titles[$x['rec']['id']] = $x['rec'];
    foreach ($free as $tid => $t) {
        // dopisane w Todoist pod przepisem trafia do tej samej grupy na stronie
        $rec = array_search((string)($t['parent_id'] ?? ''), $parents, true);
        $name = td_name((string)($t['content'] ?? ''));
        if ($name === '') continue;
        $import[] = ['id' => bin2hex(random_bytes(4)), 'name' => $name, 'shop' => null, 'price' => null, 'old_price' => null, 'note' => v3_str($t['description'] ?? null, 200),
            'ends' => null, 'done' => false, 'added' => date('c'), 'td' => ['id' => (string)$tid, 'name' => (string)$t['content'], 'done' => false, 'src' => true, 'at' => 0]]
            + ($rec !== false && isset($titles[$rec]) ? ['rec' => $titles[$rec]] : []);
    }

    $skipped = locked(function () use ($user, $s, $items, $patch, $drop, $import, $sent, $start, $ord) {
        $now = td_settings($user);
        if ([$now['token'], $now['project'], $now['section']] !== [$s['token'], $s['project'], $s['section']]) return 0; // w trakcie zmieniono listę
        $snap = array_column($items, null, 'id');
        $db = jread('shoplist', []);
        $rows = []; $seen = [];
        foreach (is_array($db[$user] ?? null) ? $db[$user] : [] as $x) {
            $id = $x['id']; $old = $snap[$id] ?? null; $seen[$id] = true;
            $same = $old !== null && !empty($old['done']) === !empty($x['done']);
            if (isset($drop[$id]) && $same) continue;
            $p = $patch[$id] ?? [];
            if (!$same) unset($p['done']); // odhaczone w międzyczasie: wygrywa nowszy stan ze strony
            if ($old !== null && ($old['name'] ?? null) !== ($x['name'] ?? null)) unset($p['ren']); // nazwa poprawiona w międzyczasie: pójdzie następnym razem
            if (array_key_exists('td', $p) && $p['td'] === null) { unset($x['td'], $p['td']); }
            $rows[] = $p + $x;
        }
        // pozycja usunięta, zanim Todoist zdążył potwierdzić jej dodanie
        foreach ($patch as $id => $p) {
            if (!isset($seen[$id]) && isset($p['td']) && !isset($snap[$id]['td'])) $now['del'][] = ['id' => $p['td']['id'], 'op' => 'delete', 'at' => 0];
        }
        $room = max(0, LIST_MAX - count($rows));
        $db[$user] = array_merge($rows, array_slice($import, 0, $room));
        jwrite('shoplist', $db);
        $del = [];
        foreach ($now['del'] as $d) {
            if (!$d['at'] && isset($sent[$d['id']])) $d['at'] = $start;
            if (!$d['at'] || time() - $d['at'] < 2 * TD_GRACE) $del[] = $d;
        }
        $now['del'] = $del;
        $now['ord'] = $ord;
        td_put($user, $now);
        return max(0, count($import) - $room);
    });
    if ($skipped) $warn = 'Lista na stronie mieści ' . LIST_MAX . ' pozycji. Pominięte zadania z Todoist: ' . $skipped . '.';
    return $err ?? $warn;
}

/**
 * Przepis na liście to w Todoist zadanie z podzadaniami. Zakłada brakujące zadania nadrzędne, zamyka te,
 * pod którymi nie ma już nic do kupienia. Mapa przepis => zadanie zostaje w ustawieniach ('rec').
 * @return array<string,string> id przepisu => id zadania
 */
function td_recipes(string $user, array $s, array $items, array $remote, bool $complete): array {
    $map = is_array($s['rec'] ?? null) ? array_map('strval', $s['rec']) : [];
    $open = []; $new = []; $known = [];
    foreach ($items as $x) {
        if (!isset($x['rec'])) continue;
        $known[$x['rec']['id']] = true;
        if (!empty($x['done'])) continue;
        $open[$x['rec']['id']] = true;
        if (!isset($x['td'])) $new[$x['rec']['id']] = $x['rec'];
    }
    $cmd = []; $on = [];
    foreach ($new as $id => $rec) {
        if (isset($map[$id]) && (isset($remote[$map[$id]]) || !$complete)) {
            // ten sam przepis wysłany z innym przeliczeniem: zadanie dostaje nową nazwę
            if (isset($remote[$map[$id]]) && (string)$remote[$map[$id]]['content'] !== $rec['title']) {
                $uuid = td_uuid('recname', $map[$id], (string)$rec['title'], bin2hex(random_bytes(8)));
                $cmd[] = ['type' => 'item_update', 'uuid' => $uuid, 'args' => ['id' => $map[$id], 'content' => $rec['title']]];
                $on[$uuid] = function () { return true; };
            }
            continue;
        }
        unset($map[$id]);
        $uuid = td_uuid('rec', $user, (string)$id, $s['project'], $s['section'], bin2hex(random_bytes(8)));
        $temp = td_uuid('temp', $uuid);
        $args = ['content' => $rec['title'], 'description' => (string)$rec['url'], 'project_id' => $s['project']] + ($s['section'] !== '' ? ['section_id' => $s['section']] : []);
        $cmd[] = ['type' => 'item_add', 'uuid' => $uuid, 'temp_id' => $temp, 'args' => $args];
        $on[$uuid] = function (bool $ok, array $ids) use (&$map, $id, $temp) { if (isset($ids[$temp])) $map[$id] = (string)$ids[$temp]; };
    }
    foreach ($map as $id => $tid) {
        if (isset($open[$id])) continue;
        if (!isset($remote[$tid])) { if (!isset($known[$id])) unset($map[$id]); continue; }
        // coś dopisanego w Todoist pod przepisem, czego strona jeszcze nie zna: zadania nie zamykamy
        $ours = array_column($s['del'], 'id');
        foreach ($items as $x) if (isset($x['td'])) $ours[] = $x['td']['id'];
        if (array_filter($remote, fn($t) => (string)($t['parent_id'] ?? '') === $tid && !in_array((string)$t['id'], $ours, true))) continue;
        $uuid = td_uuid('recclose', $tid, bin2hex(random_bytes(8)));
        $cmd[] = ['type' => 'item_close', 'uuid' => $uuid, 'args' => ['id' => $tid]];
        $on[$uuid] = function () { return true; };
    }
    if ($cmd) td_commands($s['token'], $cmd, $on);
    if ($map !== ($s['rec'] ?? [])) locked(function () use ($user, $s, $map) {
        $now = td_settings($user);
        if ($now['token'] !== $s['token'] || $now['project'] !== $s['project']) return;
        $now['rec'] = $map;
        td_put($user, $now);
    });
    return $map;
}

/** Wysyła polecenia paczkami; wynik każdego trafia do jego funkcji z $on. @return ?string komunikat o odrzuconych */
function td_commands(string $token, array $cmd, array $on): ?string {
    $bad = 0; $why = '';
    foreach (array_chunk($cmd, TD_BATCH) as $i => $part) {
        try { $j = td_http($token, '/sync', [], ['commands' => json_encode($part, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)]); }
        catch (TdError $e) {
            if ($i === 0) throw $e;
            return $e->getMessage(); // wyniki wcześniejszych paczek trzeba zapisać
        }
        $map = is_array($j['temp_id_mapping'] ?? null) ? $j['temp_id_mapping'] : [];
        foreach ($part as $c) {
            $st = $j['sync_status'][$c['uuid']] ?? null;
            if ($st === null) continue;
            $handled = ($on[$c['uuid']])($st === 'ok', $map); // true: odmowa jest już obsłużona
            if ($st !== 'ok' && $handled !== true) { $bad++; $why = mb_substr((string)($st['error'] ?? ''), 0, 120); }
        }
    }
    return $bad ? 'Todoist nie przyjął części zmian (' . $bad . ')' . ($why !== '' ? ': ' . $why : '') . '.' : null;
}

/** Z crona: wszystkie konta z wybraną listą. */
function td_sync_all(callable $log): void {
    foreach (array_keys(td_all()) as $user) {
        $user = (string)$user;
        if (!td_on($user)) continue;
        $r = td_sync($user);
        if ($r['msg']) $log("Todoist ($user): " . $r['msg']);
    }
}
