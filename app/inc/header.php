<?php
/** Shared page header. Expects $page (nav key) and $title. */
heartbeat();
$node = node_info();
$nav = [
    'menu'    => ['index.php', 'Menu'],
    'track'   => ['track.php', 'Track order'],
    'kitchen' => ['kitchen.php', 'Kitchen'],
    'infra'   => ['infra.php', 'Behind the scenes'],
];
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> · <?= h(full_name()) ?></title>
<meta name="description" content="<?= h(full_name() . ' - ' . APP_TAGLINE) ?>">
<meta name="theme-color" content="#1b2160">
<link rel="icon" type="image/png" href="assets/favicon.png">
<link rel="apple-touch-icon" href="assets/favicon.png">
<link rel="stylesheet" href="assets/style.css?v=<?= (int) @filemtime(APP_ROOT . '/assets/style.css') ?>">
</head>
<body data-page="<?= h($page) ?>">
<header class="topbar">
  <div class="wrap topbar-inner">
    <a class="brand" href="index.php" aria-label="<?= h(full_name()) ?> - home">
      <img class="brand-mark" src="assets/aviz-cloud.png" alt="" width="64" height="40">
      <span class="brand-text">
        <span class="brand-name"><?= h(APP_NAME) ?></span>
        <span class="brand-by">by <?= h(BRAND_NAME) ?></span>
      </span>
    </a>
    <nav class="nav" aria-label="Main">
      <?php foreach ($nav as $key => [$href, $label]): ?>
        <a href="<?= $href ?>"<?= $page === $key ? ' class="active" aria-current="page"' : '' ?>><?= h($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <a class="cart-btn" href="cart.php" aria-label="Cart">
      <span aria-hidden="true">🛒</span><span class="cart-btn-label">Cart</span>
      <span class="cart-count" data-cart-count>0</span>
    </a>
  </div>
</header>
<main class="wrap main">
