<?php
declare(strict_types=1);
define('OKZ', 1);
require __DIR__ . '/lib.php';
require_once __DIR__ . '/lib28.php';

// Lista życzeń dla bliskich: anonimowy link (?k=token), hasłem jest nazwa listy. Bez cen.

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer'); // sklep nie może dostać linku do listy
header("Content-Security-Policy: default-src 'none'; img-src 'self' https:; style-src 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");

$h = fn(mixed $v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$token = is_string($_GET['k'] ?? null) ? $_GET['k'] : '';
$list = wl_by_token($token);
$err = '';
$open = false;

if (!$list) {
    http_response_code(404);
} else {
    boot_session();
    $pass = hash('sha256', wl_norm($list['name']));
    $open = ($_SESSION['wl'][$token] ?? null) === $pass;
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $act = (string)($_POST['act'] ?? '');
        $back = 'zyczenia.php?k=' . $token;
        if (!csrf_ok($_POST['csrf'] ?? null)) {
            $err = 'Strona była długo otwarta. Spróbuj jeszcze raz.';
        } elseif ($act === 'pass') {
            [$ok, $msg] = wl_login($list, (string)($_POST['pass'] ?? ''));
            if ($ok) { $_SESSION['wl'][$token] = $pass; header('Location: ' . $back); exit; }
            $err = $msg;
        } elseif ($open && ($act === 'reserve' || $act === 'cancel')) {
            $item = (string)($_POST['item'] ?? '');
            if (!wl_reserve($list['id'], $item, $act === 'reserve')) $_SESSION['wl_msg'] = 'Nie udało się: ktoś zdążył to zarezerwować albo pozycja zniknęła z listy.';
            header('Location: ' . $back . '#p-' . preg_replace('/[^a-z0-9]/', '', $item));
            exit;
        }
    }
    $err = $err ?: (string)($_SESSION['wl_msg'] ?? '');
    unset($_SESSION['wl_msg']);
}
$ceneo = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 102 28" width="58" height="16" aria-hidden="true" focusable="false"><path fill="#FF6400" d="M18.2,25.1c0,0.9-3.1,2.6-7.1,2.6l0,0c-7.4,0-11-4.5-11-13.7c0-9,3.9-14,11-14l0,0c1.4,0,3.1,0.4,4.7,1.2 c1.1,0.5,2.4,1.3,2.4,1.8c0,0.2,0,0.4-0.3,0.7l-1.6,2.1c-0.1,0.2-0.4,0.4-0.6,0.4c-0.3,0-0.6-0.2-1.1-0.6 c-0.8-0.5-1.8-1.2-3.2-1.2c-3.6,0-5.1,2.4-5.1,8.6c0,3.6,0.3,6,1,7.5c0.8,1.8,2.1,2.7,4.1,2.7c1.4,0,2.6-0.5,3.4-0.9 c0.5-0.3,1-0.5,1.3-0.5s0.6,0.5,0.6,0.5l1.3,2.2C18.1,24.7,18.2,24.9,18.2,25.1z M27.4,5.1v6h7c0.4,0,0.7,0,0.8,0.2c0.2,0.2,0.2,0.4,0.2,0.8v2.5c0,0.8-0.3,1-1,1h-7v7.2h8.8c0.8,0,1,0.2,1,1 v2.5c0,0.8-0.2,1-1,1H22.4c-0.4,0-0.7,0-0.8-0.2s-0.2-0.4-0.2-0.8l0.1-24.5c0-0.8,0.3-1,1-1h13.8c0.7,0,1.2,0.1,1.2,0.6 c0,0.2-1,3.1-1,3.1c-0.2,0.7-0.9,0.7-1.1,0.7l0,0L27.4,5.1z M60.2,1.7l-0.1,24.5c0,0.8-0.2,1-1,1h-2.8c-0.6,0-0.8-0.1-1.1-0.6l-7.6-13c-1.1-1.8-1.7-3-2.1-4.3l0,0 c0,0.9,0.1,2.1,0.1,3.2v13.7c0,0.8-0.3,1-1,1h-3c-0.8,0-1-0.2-1-1l0.1-24.5c0-0.8,0.3-0.9,1-0.9h3.5c0.7,0,0.8,0.1,1.1,0.6 l6.9,11.8c1.1,1.9,1.7,3.6,2.1,4.9c0-0.6-0.1-3.8-0.1-4.3V1.7c0-0.8,0.3-0.9,1-0.9h3.1C60,0.8,60.2,0.9,60.2,1.7z M69.8,5.2v6h7c0.4,0,0.7,0,0.8,0.2c0.2,0.2,0.2,0.4,0.2,0.8v2.5c0,0.7-0.2,1-1,1h-7v7.2h8.8c0.8,0,1,0.2,1,1 v2.5c0,0.8-0.2,0.9-1,0.9H64.8c-0.8,0-1-0.2-1-1l0.1-24.5c0-0.8,0.3-1,1-1h13.8c0.7,0,1.2,0,1.2,0.6c0,0.2-1,3.1-1,3.1 c-0.2,0.7-0.8,0.7-1.1,0.7L69.8,5.2z M99.1,3.7c-1.8-2.3-4.4-3.5-7.8-3.5c-6.8,0-10.6,4.9-10.6,13.9c0,4.5,0.9,8,2.8,10.4c1.8,2.3,4.4,3.5,7.8,3.5 l0,0c6.8,0,10.6-4.9,10.6-13.8C101.8,9.6,100.9,6,99.1,3.7z M91.3,4.5c0.9,0,1.6,0.3,2.3,0.9c1.4,1.4,2.1,4.3,2.1,8.6 s-0.8,9.5-4.4,9.5S87,18.3,87,14C86.9,9.7,87.8,4.5,91.3,4.5L91.3,4.5z"/></svg>';
$rows = $open ? wl_view($list) : [];
$csrf = $list ? csrf() : '';
?><!doctype html>
<html lang="pl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="light dark">
<title>Lista życzeń</title>
<style>
:root { --bg:#f6f5f2; --card:#fff; --ink:#1c1b1a; --mut:#66625c; --line:#e3e0da; --acc:#0f5e54; --acc-ink:#fff; }
@media (prefers-color-scheme: dark) { :root { --bg:#141413; --card:#1e1e1c; --ink:#eeece8; --mut:#a6a29b; --line:#33322f; --acc:#5cc3b3; --acc-ink:#08201c; } }
* { box-sizing: border-box; }
body { margin:0; background:var(--bg); color:var(--ink); font:16px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; }
main { max-width:640px; margin:0 auto; padding:24px 16px 48px; }
h1 { font-size:24px; margin:0 0 16px; }
.card { background:var(--card); border:1px solid var(--line); border-radius:14px; padding:14px; margin-bottom:12px; display:flex; gap:14px; }
.card img, .noimg { width:96px; height:96px; flex:none; border-radius:10px; object-fit:contain; background:#fff; }
.noimg { background:var(--line); }
.body { min-width:0; flex:1; overflow-wrap:anywhere; }
.body h2 { font-size:17px; margin:0 0 4px; }
.body p { margin:0 0 8px; color:var(--mut); font-size:14px; white-space:pre-line; }
.acts { display:flex; flex-wrap:wrap; gap:8px; align-items:center; }
.btn { font:inherit; font-size:15px; min-height:44px; padding:9px 16px; border-radius:10px; border:1px solid var(--line); background:transparent; color:var(--ink); text-decoration:none; display:inline-flex; align-items:center; cursor:pointer; }
.btn.main { background:var(--acc); border-color:var(--acc); color:var(--acc-ink); font-weight:600; }
.btn.ceneo { background:#fff; border-color:var(--line); padding:9px 14px; }
.taken { opacity:.45; filter:grayscale(1); }
.tag { font-size:14px; font-weight:600; }
.err { border:1px solid #b3261e; border-radius:10px; padding:10px 12px; margin-bottom:12px; }
input { font:inherit; width:100%; min-height:44px; padding:10px 12px; border-radius:10px; border:1px solid var(--line); background:var(--card); color:var(--ink); margin:6px 0 12px; }
@media (max-width:420px) { .card img, .noimg { width:72px; height:72px; } }
</style>
</head>
<body>
<main>
<?php if (!$list): ?>
<h1>Nie ma takiej listy</h1>
<p>Link jest niepełny albo lista została usunięta.</p>
<?php elseif (!$open): ?>
<h1>Lista życzeń</h1>
<?php if ($err !== ''): ?><div class="err" role="alert"><?= $h($err) ?></div><?php endif ?>
<form method="post" action="zyczenia.php?k=<?= $h($token) ?>">
  <input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="act" value="pass">
  <label for="pass">Hasło</label>
  <input id="pass" type="password" name="pass" required autocomplete="current-password">
  <button class="btn main">Otwórz listę</button>
</form>
<?php else: ?>
<h1>Lista życzeń</h1>
<?php if ($err !== ''): ?><div class="err" role="alert"><?= $h($err) ?></div><?php endif ?>
<?php if (!$rows): ?><p>Na razie nic tu nie ma.</p><?php endif ?>
<?php foreach ($rows as $r): ?>
<article class="card<?= $r['state'] === 'taken' ? ' taken' : '' ?>" id="p-<?= $h($r['id']) ?>">
  <?php if ($r['image']): ?><img src="<?= $h($r['image']) ?>" alt="" loading="lazy"><?php else: ?><span class="noimg"></span><?php endif ?>
  <div class="body">
    <h2><?= $h($r['title']) ?></h2>
    <?php if ($r['desc'] !== ''): ?><p><?= $h($r['desc']) ?></p><?php endif ?>
    <div class="acts">
    <?php if ($r['state'] === 'taken'): ?>
      <span class="tag">Już zarezerwowane</span>
    <?php else: ?>
      <?php if ($r['url'] !== ''): ?><a class="btn" href="<?= $h($r['url']) ?>" target="_blank" rel="noopener noreferrer">Zobacz w sklepie</a><?php endif ?>
      <a class="btn ceneo" href="<?= $h($r['ceneo']) ?>" target="_blank" rel="noopener noreferrer" aria-label="Szukaj w Ceneo (nowe okno)" title="Szukaj w Ceneo"><?= $ceneo ?></a>
      <form method="post" action="zyczenia.php?k=<?= $h($token) ?>">
        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="item" value="<?= $h($r['id']) ?>">
        <?php if ($r['state'] === 'mine'): ?>
          <span class="tag">Zarezerwowane przez Ciebie</span> <button class="btn" name="act" value="cancel">Odwołaj rezerwację</button>
        <?php else: ?>
          <button class="btn main" name="act" value="reserve">Rezerwuję to</button>
        <?php endif ?>
      </form>
    <?php endif ?>
    </div>
  </div>
</article>
<?php endforeach ?>
<?php endif ?>
</main>
</body>
</html>
