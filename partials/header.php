<?php
// Общая шапка. Перед подключением можно задать $title и $scripts (список файлов из js/).
$title = $title ?? 'Bloom Salon';
$me    = null;
try {
    $me = current_user();
} catch (Throwable $e) {
    // при недоступной базе показываем меню гостя
}
$cur = basename($_SERVER['SCRIPT_NAME']);
// у вложенных страниц подсвечиваем родительский пункт меню
$parents = ['details.php' => 'services.php', 'confirm.php' => 'booking.php'];
foreach (['admin_services.php', 'admin_categories.php', 'admin_masters.php', 'admin_bookings.php', 'admin_users.php', 'reports.php'] as $p) {
    $parents[$p] = 'admin.php';
}
$cur = $parents[$cur] ?? $cur;

$items = [
    'index.php'    => 'Home',
    'services.php' => 'Services',
    'masters.php'  => 'Stylists',
    'booking.php'  => 'Booking',
    'about.php'    => 'About',
];
if ($me) {
    $items['profile.php'] = 'Profile';
    if ($me['role'] === 'admin') {
        $items['admin.php'] = 'Admin';
    }
} else {
    $items['login.php'] = 'Log in';
    $items['register.php'] = 'Sign up';
}
$flash = take_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= csrf_token() ?>">
  <title><?= h($title) ?> — Bloom Salon</title>
  <link rel="stylesheet" href="css/style.css">
  <script src="js/app.js" defer></script>
  <script src="js/validation.js" defer></script>
<?php foreach ($scripts ?? [] as $script): ?>
  <script src="js/<?= h($script) ?>" defer></script>
<?php endforeach; ?>
</head>
<body>
  <a class="skip-link" href="#content">Skip to content</a>
  <header>
    <div class="container">
      <a href="index.php" class="logo">Bloom<span>.</span></a>
      <input type="checkbox" id="menu-toggle" aria-label="Open menu">
      <label for="menu-toggle" class="burger" aria-hidden="true">☰</label>
      <nav aria-label="Main">
        <ul>
<?php foreach ($items as $file => $label): ?>
          <li><a href="<?= h($file) ?>"<?= $file === $cur ? ' class="active" aria-current="page"' : '' ?>><?= h($label) ?></a></li>
<?php endforeach; ?>
<?php if ($me): ?>
          <li>
            <form action="logout.php" method="post"><?= csrf_field() ?><button class="nav-logout">Log out</button></form>
          </li>
<?php endif; ?>
        </ul>
      </nav>
    </div>
  </header>
  <div id="content"></div>
<?php if ($flash): ?>
  <p class="flash <?= h($flash['type']) ?>" role="status"><?= h($flash['message']) ?></p>
<?php endif; ?>
