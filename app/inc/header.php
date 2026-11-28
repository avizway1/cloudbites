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
<title><?= h($title) ?> · <?= h(APP_NAME) ?></title>
<meta name="description" content="<?= h(APP_NAME . ' - ' . APP_TAGLINE) ?>">
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🍲</text></svg>">
<link rel="stylesheet" href="assets/style.css?v=<?= (int) @filemtime(APP_ROOT . '/assets/style.css') ?>">
</head>
<body data-page="<?= h($page) ?>">
<header class="topbar">
  <div class="wrap topbar-inner">
    <a class="brand" href="index.php"><span class="brand-logo" aria-hidden="true">🍲</span><span><?= h(APP_NAME) ?></span></a>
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
