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
