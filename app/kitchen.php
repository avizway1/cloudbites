<?php
require __DIR__ . '/inc/lib.php';

// Optional PIN (ADMIN_PIN in inc/config.php). Stored as a cookie, so it works on every instance.
$pinError = '';
if (ADMIN_PIN !== '' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['pin'])) {
    if (hash_equals(ADMIN_PIN, (string) $_POST['pin'])) {
        setcookie('cb_admin', admin_cookie_value(), ['expires' => time() + 43200, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        header('Location: kitchen.php');
        exit;
    }
    $pinError = 'That PIN is not correct.';
}

$page = 'kitchen';
$title = 'Kitchen dashboard';
$menu = menu_all();

include __DIR__ . '/inc/header.php';

if (!is_admin()): ?>
  <form class="card pin-card" method="post">
    <div class="big" aria-hidden="true">👩‍🍳</div>
    <h1>Kitchen staff only</h1>
    <p class="muted">Enter the kitchen PIN to manage orders and the menu.</p>
    <?php if ($pinError): ?><p class="form-error"><?= h($pinError) ?></p><?php endif; ?>
    <input name="pin" type="password" inputmode="numeric" placeholder="PIN" required autofocus aria-label="Kitchen PIN">
    <button class="btn btn-primary btn-block" type="submit">Unlock</button>
  </form>
<?php else: ?>
  <section class="page-head row">
    <div>
      <h1>Kitchen dashboard</h1>
      <p class="muted">Orders from every server appear here, because they're all saved on the same shared storage.</p>
    </div>
    <span class="live-pill"><span class="pulse" aria-hidden="true"></span> Live</span>
  </section>

  <div class="stats" id="stats"></div>

  <div class="board" id="board" aria-live="polite"></div>

  <section class="menu-manager" aria-labelledby="mm-title">
    <div class="section-head">
      <h2 id="mm-title">Menu manager</h2>
      <span class="muted">Changes show up for every customer right away</span>
    </div>
    <div class="mm-layout">
      <form class="card" id="dish-form" enctype="multipart/form-data">
        <h3 class="card-title">Add a dish</h3>
        <label class="field">Dish name<input name="name" required maxlength="50" placeholder="e.g. Rava Kesari"></label>
        <div class="field-row">
          <label class="field">Price (<?= h(CURRENCY) ?>)<input name="price" type="number" min="1" max="10000" required placeholder="99"></label>
          <label class="field">Emoji<input name="emoji" maxlength="8" placeholder="🍮"></label>
        </div>
        <label class="field">Category
          <input name="category" list="cat-list" required maxlength="30" placeholder="Desserts">
          <datalist id="cat-list">
            <?php foreach (menu_categories($menu) as $cat): ?><option value="<?= h($cat) ?>"><?php endforeach; ?>
          </datalist>
        </label>
        <label class="field">Description<textarea name="desc" maxlength="160" rows="2" placeholder="One line that makes people hungry"></textarea></label>
        <div class="field-row">
          <label class="field">Type
            <select name="veg"><option value="1">🟢 Veg</option><option value="0">🔴 Non-veg</option></select>
          </label>
          <label class="field">Photo <span class="muted">(optional)</span><input name="image" type="file" accept="image/jpeg,image/png,image/webp,image/gif"></label>
        </div>
        <button class="btn btn-primary btn-block" type="submit">Add to menu</button>
        <p class="hint">Photos are saved to <code>uploads/</code> on EFS, so every server can show them.</p>
      </form>

      <div class="card table-card">
        <table class="table" id="dish-table">
          <thead><tr><th>Dish</th><th>Price</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </section>

  <section class="card danger-zone">
    <div>
      <h3>Reset demo data</h3>
      <p class="muted">Deletes all orders and uploaded photos and restores the default menu, for every server.</p>
    </div>
    <button class="btn btn-danger" id="reset-btn" type="button">Reset demo</button>
  </section>
<?php endif;

include __DIR__ . '/inc/footer.php';
