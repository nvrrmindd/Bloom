<?php
require __DIR__ . '/lib/bootstrap.php';
// <base> нужен, чтобы стили и ссылки работали при любом неверном адресе
$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/';
http_response_code(404);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <base href="<?= h($base) ?>">
  <title>Page not found — Bloom Salon</title>
  <link rel="stylesheet" href="css/style.css">
</head>
<body>
  <main class="form-page">
    <div class="form-box success">
      <h1>Page not found</h1>
      <p>The page you are looking for does not exist.</p>
      <a href="index.php" class="btn">Home</a>
    </div>
  </main>
</body>
</html>
