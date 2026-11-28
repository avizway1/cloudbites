<?php
require __DIR__ . '/inc/lib.php';

$page = 'menu';
$title = 'Order food online';
$menu = menu_all();
$categories = menu_categories($menu);
$embedMenu = true;

include __DIR__ . '/inc/header.php';
?>
<section class="hero">
  <div class="hero-text">
    <p class="eyebrow">📍 Delivering across the <?= h(BRAND_NAME) ?> cloud campus · 30-40 min</p>
    <h1>Hungry? Your next meal is <span class="accent">one request</span> away.</h1>
    <p class="lead"><?= h(APP_TAGLINE) ?>. Fresh dishes, quick delivery, no sign-up.</p>
    <label class="search">
      <span aria-hidden="true">🔍</span>
      <input type="search" id="search" placeholder="Search for dosa, biryani, coffee…" autocomplete="off" aria-label="Search the menu">
    </label>
    <ul class="perks">
      <li>🛵 Free delivery above <?= money(FREE_DELIVERY_ABOVE) ?></li>
      <li>💵 Pay on delivery</li>
      <li>📦 Live order tracking</li>
    </ul>
  </div>
  <div class="hero-art" aria-hidden="true">
    <span>🍛</span><span>🫓</span><span>🥭</span><span>🍡</span>
  </div>
  <div class="hero-badge"><img src="assets/aviz-cloud.png" alt="" width="32" height="20"> An <?= h(BRAND_NAME) ?> cloud project</div>
</section>

<section class="menu-section" aria-labelledby="menu-title">
  <div class="section-head">
    <h2 id="menu-title">Today's menu</h2>
    <span class="muted"><?= count($menu) ?> dishes</span>
  </div>

  <div class="chips" id="chips" role="toolbar" aria-label="Filter by category">
    <button class="chip active" data-cat="">All</button>
    <?php foreach ($categories as $cat): ?>
      <button class="chip" data-cat="<?= h($cat) ?>"><?= h($cat) ?></button>
    <?php endforeach; ?>
  </div>

  <div class="grid" id="menu-grid">
    <?php foreach ($menu as $d): ?>
      <article class="dish<?= empty($d['available']) ? ' soldout' : '' ?>"
               data-cat="<?= h($d['category']) ?>"
               data-search="<?= h(strtolower($d['name'] . ' ' . $d['desc'] . ' ' . $d['category'])) ?>">
        <?= dish_visual($d) ?>
        <div class="dish-body">
          <div class="dish-tags">
            <span class="veg-mark <?= $d['veg'] ? 'veg' : 'nonveg' ?>" title="<?= $d['veg'] ? 'Vegetarian' : 'Non-vegetarian' ?>"></span>
            <?php if (!empty($d['bestseller'])): ?><span class="tag">★ Bestseller</span><?php endif; ?>
          </div>
          <h3><?= h($d['name']) ?></h3>
          <p class="dish-desc"><?= h($d['desc']) ?></p>
          <div class="dish-foot">
            <span class="price"><?= money($d['price']) ?></span>
            <div class="qty-ctl" data-qty-for="<?= h($d['id']) ?>"></div>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
  <p class="empty-note" id="no-results" hidden>No dishes match your search. Try “biryani” or “coffee”.</p>
</section>

<a class="cart-bar" id="cart-bar" href="cart.php" hidden>
  <span id="cart-bar-text"></span>
  <b>View cart →</b>
</a>
<?php include __DIR__ . '/inc/footer.php'; ?>
