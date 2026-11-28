<?php
require __DIR__ . '/inc/lib.php';

$page = 'cart';
$title = 'Your cart';
$embedMenu = true;

include __DIR__ . '/inc/header.php';
?>
<section class="page-head">
  <h1>Your cart</h1>
  <p class="muted">Review your items, add your details and we'll start cooking.</p>
</section>

<div class="cart-layout" id="cart-root" hidden>
  <section class="card">
    <h2 class="card-title">Items</h2>
    <div id="cart-items"></div>
    <a class="btn-link" href="index.php">+ Add more items</a>
  </section>

  <aside class="card checkout">
    <h2 class="card-title">Bill details</h2>
    <div id="bill"></div>

    <form id="checkout-form" novalidate>
      <h2 class="card-title">Delivery details</h2>
      <label class="field">Name
        <input name="name" required minlength="2" maxlength="40" autocomplete="name" placeholder="Your name">
      </label>
      <label class="field">Phone
        <input name="phone" required inputmode="tel" maxlength="15" autocomplete="tel" placeholder="10-digit mobile number">
      </label>
      <label class="field">Delivery address
        <textarea name="address" required maxlength="200" rows="2" autocomplete="street-address" placeholder="Room / hostel / building, area"></textarea>
      </label>
      <label class="field">Note for the kitchen <span class="muted">(optional)</span>
        <input name="note" maxlength="140" placeholder="e.g. less spicy, no onion">
      </label>
      <fieldset class="pay">
        <legend>Payment</legend>
        <?php foreach (PAYMENT_METHODS as $key => $label): ?>
          <label class="radio"><input type="radio" name="payment" value="<?= h($key) ?>"<?= $key === 'cod' ? ' checked' : '' ?>> <?= $key === 'cod' ? '💵' : '📱' ?> <?= h($label) ?></label>
        <?php endforeach; ?>
      </fieldset>
      <button class="btn btn-primary btn-block" type="submit" id="place-btn">Place order</button>
    </form>
  </aside>
</div>

<div class="card empty-state" id="cart-empty" hidden>
  <div class="big" aria-hidden="true">🛒</div>
  <h2>Your cart is empty</h2>
  <p class="muted">Good food is always cooking. Go ahead and order some yummy items from the menu.</p>
  <a class="btn btn-primary" href="index.php">Browse the menu</a>
</div>
<?php include __DIR__ . '/inc/footer.php'; ?>
