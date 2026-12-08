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
<?php if (!str_starts_with($meta['robots'], 'noindex') && $meta['description'] !== ''): ?>
<meta property="og:type" content="website">
<meta property="og:locale" content="ru_RU">
<meta property="og:site_name" content="Согласование учебных закупок">
<meta property="og:title" content="<?= e($meta['title']) ?>">
<meta property="og:description" content="<?= e($meta['description']) ?>">
<meta property="og:url" content="<?= e(rtrim(Config::get('APP_URL'), '/') . (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/')) ?>">
<?php endif; ?>
<link rel="stylesheet" href="/assets/style.css">
</head>
<body>
<a class="skip" href="#main">К основному содержимому</a>
<header class="top">
  <div class="wrap bar">
    <a class="brand" href="/">Согласование закупок</a>
    <nav aria-label="Основное меню" class="menu">
      <?php $nav = Auth::user(); ?>
      <?php if ($nav): ?>
        <a href="/requests">Заявки</a>
        <?php if ($nav['role'] === 'requester'): ?><a href="/requests/new">Новая заявка</a><?php endif; ?>
      <?php endif; ?>
      <a href="/about">О проекте</a>
      <?php if ($nav): ?>
        <form method="post" action="/logout" class="inline"><?= Csrf::field() ?><button class="link" type="submit">Выйти (<?= e($nav['full_name']) ?>)</button></form>
      <?php else: ?>
        <a href="/login">Вход</a>
      <?php endif; ?>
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
