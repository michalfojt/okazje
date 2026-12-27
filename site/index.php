<?php
declare(strict_types=1);
define('OKZ', 1);
require __DIR__ . '/lib.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https://i.ytimg.com; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");

$err = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $act = (string)($_POST['act'] ?? '');
    if (!csrf_ok($_POST['csrf'] ?? null)) {
        $err = 'Sesja formularza wygasła. Spróbuj jeszcze raz.';
    } elseif ($act === 'login') {
        [$ok, $msg] = login_try(trim((string)($_POST['user'] ?? '')), (string)($_POST['pass'] ?? ''));
        if ($ok) { header('Location: ./'); exit; }
        $err = $msg;
    } elseif ($act === 'logout') {
        logout();
        header('Location: ./');
        exit;
    }
}

$user = auth_user();
$owner = $user !== null && is_owner();
$guest = $user !== null && is_guest();
$v = fn(string $f) => (string)(@filemtime(__DIR__ . "/assets/$f") ?: 1);
$e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$tag = '<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r=".5" fill="currentColor"/></svg>';
?>
<!doctype html>
<html lang="pl" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="color-scheme" content="dark light">
<meta name="csrf" content="<?= $e(csrf()) ?>">
<title>okazje</title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%238aa4ff' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z'/%3E%3C/svg%3E">
<script>
(function () {
  var t = null;
  try { t = localStorage.getItem('okz-theme'); } catch (e) {}
  if (t !== 'light' && t !== 'dark') t = window.matchMedia && matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
  document.documentElement.setAttribute('data-theme', t);
})();
</script>
<link rel="stylesheet" href="assets/app.css?v=<?= $v('app.css') ?>">
<link rel="stylesheet" href="assets/app3.css?v=<?= $v('app3.css') ?>">
<link rel="stylesheet" href="assets/gaz.css?v=<?= $v('gaz.css') ?>">
<link rel="stylesheet" href="assets/arch.css?v=<?= $v('arch.css') ?>">
<link rel="stylesheet" href="assets/groups.css?v=<?= $v('groups.css') ?>">
<link rel="stylesheet" href="assets/ui.css?v=<?= $v('ui.css') ?>">
<link rel="stylesheet" href="assets/things.css?v=<?= $v('things.css') ?>">
<link rel="stylesheet" href="assets/yt.css?v=<?= $v('yt.css') ?>">
</head>
<?php if (!$user): ?>
<body class="login-page">
<main class="login">
  <div class="brand big"><?= $tag ?><span>okazje</span></div>
  <form method="post" class="login-card" autocomplete="on">
    <input type="hidden" name="act" value="login">
    <input type="hidden" name="csrf" value="<?= $e(csrf()) ?>">
    <label for="u">Login</label>
    <input id="u" name="user" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus>
    <label for="p">Hasło</label>
    <input id="p" name="pass" type="password" autocomplete="current-password" required>
    <?php if ($err): ?><p class="form-err" role="alert"><?= $e($err) ?></p><?php endif; ?>
    <button type="submit" class="btn primary">Zaloguj</button>
  </form>
</main>
</body>
<?php else: ?>
<body<?= $owner ? '' : ($guest ? ' data-guest' : ' data-limited') ?>>
<header class="top">
  <a class="brand" href="<?= $owner || $guest ? '#/oferty' : '#/produkty' ?>"><?= $tag ?><span>okazje</span></a>
  <nav class="tabs" aria-label="Menu">
<?php
$menu = [];
if ($owner || $guest) $menu[] = ['oferty', 'Okazje', '<path d="M12.6 2.6A2 2 0 0 0 11.2 2H4a2 2 0 0 0-2 2v7.2a2 2 0 0 0 .6 1.4l8.7 8.7a2.4 2.4 0 0 0 3.4 0l6.6-6.6a2.4 2.4 0 0 0 0-3.4z"/><circle cx="7.5" cy="7.5" r="1"/>'];
if ($owner) $menu[] = ['dzis', 'Dziś', '<circle cx="12" cy="12" r="4"/><path d="M12 3v2M12 19v2M3 12h2M19 12h2M5.6 5.6 7 7M17 17l1.4 1.4M18.4 5.6 17 7M7 17l-1.4 1.4"/>'];
if (!$guest) $menu[] = ['lista', 'Lista zakupów', '<circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/><path d="M2 3h3l2.6 11.4a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.6L21 7H6"/>', 'Lista'];
$menu[] = ['gazetki', 'Gazetki', '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>'];
if (!$guest) $menu[] = ['produkty', 'Śledzone', '<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>'];
if ($owner) $menu[] = ['rzeczy', 'Rzeczy', '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/>'];
if ($owner) $menu[] = ['archiwum', 'Archiwum', '<rect x="3" y="4" width="18" height="4" rx="1"/><path d="M5 8v11a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8M10 12h4"/>'];
if ($owner && is_file(__DIR__ . '/lib30.php')) $menu[] = ['youtube', 'YouTube', '<rect x="2" y="5" width="20" height="14" rx="4"/><path d="m10 9 5 3-5 3z"/>'];
$menu[] = ['wiecej', 'Więcej', '<path d="M4 6h16M4 12h16M4 18h16"/>'];
foreach ($menu as $m): [$key, $label, $path] = $m; ?>
    <a href="#/<?= $key ?>" data-tab="<?= $key ?>"><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><?= $path ?></svg><?php if (isset($m[3])): ?><span class="l-long"><?= $label ?></span><span class="l-short"><?= $m[3] ?></span><?php else: ?><?= $label ?><?php endif; ?></a>
<?php endforeach; ?>
  </nav>
  <?php if ($owner): ?><form class="top-search" id="topSearch" role="search"><input type="search" name="q" maxlength="80" placeholder="Szukaj w okazjach, śledzonych i gazetkach" aria-label="Szukaj wszędzie"></form><?php endif; ?>
  <div class="tools">
    <?php if ($owner): ?><button class="btn ghost ai-mode" id="aiMode" type="button" aria-haspopup="dialog">AI</button><?php endif; ?>
    <button class="icon-btn" id="theme" type="button" aria-label="Przełącz motyw"></button>
    <form method="post" class="logout">
      <input type="hidden" name="act" value="logout">
      <input type="hidden" name="csrf" value="<?= $e(csrf()) ?>">
      <?php if ($owner): ?><a class="btn ghost" href="users.php">Użytkownicy</a><?php endif; ?>
      <span class="who"><?= $e($user) ?></span>
      <button class="btn ghost" type="submit">Wyloguj</button>
    </form>
  </div>
</header>
<main id="view" aria-live="polite"></main>
<div id="toasts" role="status"></div>
<script src="assets/app.js?v=<?= $v('app.js') ?>"></script>
<script src="assets/ui.js?v=<?= $v('ui.js') ?>"></script>
<?php if ($owner): ?><script src="assets/gaz.js?v=<?= $v('gaz.js') ?>"></script><?php endif; ?>
<?php if ($owner): ?><script src="assets/paid.js?v=<?= $v('paid.js') ?>"></script><?php endif; ?>
<?php if ($owner): ?><script src="assets/groups.js?v=<?= $v('groups.js') ?>"></script><?php endif; ?>
<script src="assets/app3.js?v=<?= $v('app3.js') ?>"></script>
<?php if ($owner): ?><script src="assets/things.js?v=<?= $v('things.js') ?>"></script><?php endif; ?>
<?php if ($owner): ?><script src="assets/yt.js?v=<?= $v('yt.js') ?>"></script><?php endif; ?>
<?php if ($owner): ?><script src="assets/arch.js?v=<?= $v('arch.js') ?>"></script><?php endif; ?>
</body>
<?php endif; ?>
</html>
