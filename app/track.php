<?php
require __DIR__ . '/inc/lib.php';

$page = 'track';
$title = 'Track your order';
$orderId = strtoupper(trim((string) ($_GET['id'] ?? '')));

include __DIR__ . '/inc/header.php';
?>
<section class="page-head">
  <h1>Track your order</h1>
  <p class="muted">Enter your order ID to see live status. This page refreshes on its own.</p>
</section>

<form class="card track-form" method="get" action="track.php">
  <input name="id" value="<?= h($orderId) ?>" placeholder="Order ID, e.g. <?= h(ORDER_PREFIX) ?>1001" required aria-label="Order ID" autocomplete="off">
  <button class="btn btn-primary" type="submit">Track</button>
</form>
<div id="recent-orders" class="recent"></div>

<div id="order-view" data-order-id="<?= h($orderId) ?>"></div>
<?php include __DIR__ . '/inc/footer.php'; ?>
