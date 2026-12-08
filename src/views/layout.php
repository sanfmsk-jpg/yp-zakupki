<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($meta['title']) ?></title>
<?php if ($meta['description'] !== ''): ?><meta name="description" content="<?= e($meta['description']) ?>">
<?php endif; ?>
<meta name="robots" content="<?= e($meta['robots']) ?>">
<?php if (!str_starts_with($meta['robots'], 'noindex')): ?><link rel="canonical" href="<?= e(rtrim(Config::get('APP_URL'), '/') . (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/')) ?>">
<?php endif; ?>
<link rel="stylesheet" href="/assets/style.css">
</head>
<body>
<a class="skip" href="#main">К основному содержимому</a>
<header class="top">
  <div class="wrap bar">
    <a class="brand" href="/">Согласование закупок</a>
    <nav aria-label="Основное меню" class="menu">
      <a href="/requests">Заявки</a>
      <a href="/requests/new">Новая заявка</a>
      <a href="/about">О проекте</a>
    </nav>
  </div>
</header>
<main id="main" class="wrap">
<?php if ($flash = Csrf::flash()): ?><p class="flash" role="status"><?= e($flash) ?></p><?php endif; ?>
<?= $content ?>
</main>
<footer class="foot"><div class="wrap">Учебный проект УП.09.01. Данные вымышленные, цены условные.</div></footer>
</body>
</html>
