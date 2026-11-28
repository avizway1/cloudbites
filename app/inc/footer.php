<?php
/** Shared page footer. Optional: $embedMenu = true to send the menu to the browser. */
$client = [
    'currency'    => CURRENCY,
    'deliveryFee' => DELIVERY_FEE,
    'freeAbove'   => FREE_DELIVERY_ABOVE,
    'steps'       => array_map(null, array_keys(ORDER_STEPS), array_values(ORDER_STEPS)),
    'node'        => served_by(),
];
if (!empty($embedMenu)) $client['menu'] = menu_public();
?>
</main>
<footer class="site-footer">
  <div class="wrap footer-inner">
    <div class="footer-brand">
      <?= brand_logo(137) ?>
      <div>
        <b><?= h(full_name()) ?></b><br>
        <span class="muted">A hands-on AWS project: EC2 · EFS · Application Load Balancer · Auto Scaling</span>
      </div>
    </div>
    <div class="footer-meta muted"><?= h(APP_TAGLINE) ?><br>No sign-up needed · Pay on delivery · <?= h(APP_VERSION) ?></div>
  </div>
</footer>

<a class="served-by" href="infra.php" style="--hue:<?= node_hue($node['id']) ?>" title="The EC2 instance that built this page. Click to see behind the scenes.">
  <span class="dot" aria-hidden="true"></span>
  <span>Served by <b><?= h($node['id']) ?></b></span>
  <span class="sb-extra">· <?= h($node['az']) ?> · <?= h($node['ip']) ?></span>
</a>
<div class="toast" id="toast" role="status" aria-live="polite"></div>

<script>window.CB = <?= js_json($client) ?>;</script>
<script src="assets/app.js?v=<?= (int) @filemtime(APP_ROOT . '/assets/app.js') ?>"></script>
</body>
</html>
