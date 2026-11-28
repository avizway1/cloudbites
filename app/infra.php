<?php
require __DIR__ . '/inc/lib.php';

$page = 'infra';
$title = 'Behind the scenes';
$me = node_info();

include __DIR__ . '/inc/header.php';
?>
<section class="page-head row">
  <div>
    <h1>Behind the scenes</h1>
    <p class="muted">How <?= h(APP_NAME) ?> runs on AWS: Application Load Balancer → Auto Scaling group of EC2 → shared Amazon EFS.</p>
  </div>
  <span class="live-pill"><span class="pulse" aria-hidden="true"></span> Updates every 2 s</span>
</section>

<section class="brand-banner" aria-label="About this project">
  <?= brand_logo(230) ?>
  <div>
    <p class="eyebrow"><?= h(BRAND_NAME) ?> · AWS hands-on lab</p>
    <p><?= h(APP_NAME) ?> is a real-looking app you deploy yourself, to see how EC2, EFS, an Application Load Balancer and Auto Scaling work together.</p>
    <div class="svc-chips"><span>Amazon EC2</span><span>Amazon EFS</span><span>Application Load Balancer</span><span>Auto Scaling</span><span>Amazon CloudWatch</span></div>
  </div>
</section>

<div class="infra-top">
  <section class="card you-card" id="you" style="--hue:<?= node_hue($me['id']) ?>">
    <p class="eyebrow">Your last request was answered by</p>
    <div class="you-id"><span class="dot" aria-hidden="true"></span><span id="you-id"><?= h($me['id']) ?></span></div>
    <dl class="kv" id="you-kv">
      <div><dt>Availability Zone</dt><dd><?= h($me['az']) ?></dd></div>
      <div><dt>Private IP</dt><dd><?= h($me['ip']) ?></dd></div>
      <div><dt>Instance type</dt><dd><?= h($me['type']) ?></dd></div>
      <div><dt>AMI</dt><dd><?= h($me['ami']) ?></dd></div>
    </dl>
  </section>

  <section class="card">
    <h2 class="card-title">Who answered? <span class="muted small">(last 40 requests from this page)</span></h2>
    <div class="dots" id="dots" aria-label="Recent responses, one dot per request"></div>
    <div class="legend" id="legend"></div>
    <p class="hint">The load balancer spreads requests across healthy instances. Each dot is one request; its colour is the instance that answered.</p>
  </section>
</div>

<section class="section">
  <div class="section-head">
    <h2>Instances in the fleet</h2>
    <span class="muted" id="fleet-summary"></span>
  </div>
  <div class="fleet" id="fleet"></div>
  <p class="hint">Each instance writes a small heartbeat file to EFS (<code>data/nodes/</code>) on every request and ALB health check. New Auto Scaling instances show up here by themselves.</p>
</section>

<div class="infra-cols">
  <section class="card" id="stress-card">
    <h2 class="card-title">🔥 Load test: trigger Auto Scaling</h2>
    <div id="stress-body"></div>
  </section>

  <section class="card" id="storage-card">
    <h2 class="card-title">🗂️ Shared storage</h2>
    <div id="storage-body"></div>
  </section>
</div>

<div class="infra-cols">
  <section class="card">
    <h2 class="card-title">🌐 Your request</h2>
    <dl class="kv" id="request-kv"></dl>
    <p class="hint">Behind an ALB, <code>REMOTE_ADDR</code> is the load balancer's private IP. Your real IP arrives in the <code>X-Forwarded-For</code> header.</p>
  </section>

  <section class="card">
    <h2 class="card-title">🧠 Why this design works</h2>
    <ul class="why">
      <li><b>Stateless web servers.</b> No PHP sessions: your cart lives in your browser, so any instance can answer any request. No sticky sessions needed.</li>
      <li><b>Shared state on EFS.</b> Code, menu, orders and photos are on one EFS file system mounted at <code>/var/www/html</code> on every instance.</li>
      <li><b>File locking.</b> When two servers save orders at the same moment, NFS locks make them take turns, so order numbers never clash.</li>
      <li><b>Smart health check.</b> <code>/health.php</code> returns 200 only if EFS is writable, so a broken instance is taken out and replaced.</li>
      <li><b>Elastic.</b> More load → higher average CPU → the scaling policy adds instances → they mount the same EFS and serve right away.</li>
    </ul>
  </section>
</div>

<section class="section">
  <div class="section-head"><h2>Architecture</h2></div>
  <div class="arch card">
    <div class="arch-node"><span class="arch-icon" aria-hidden="true">🧑‍💻</span><b>Customers</b><small>browser</small></div>
    <div class="arch-arrow" aria-hidden="true">→</div>
    <div class="arch-node alb"><span class="arch-icon" aria-hidden="true">⚖️</span><b>Application Load Balancer</b><small>health check: /health.php</small></div>
    <div class="arch-arrow" aria-hidden="true">→</div>
    <div class="arch-group">
      <span class="arch-label">Auto Scaling group · min 2</span>
      <div class="arch-node ec2"><span aria-hidden="true">🖥️</span> EC2 · AZ a</div>
      <div class="arch-node ec2"><span aria-hidden="true">🖥️</span> EC2 · AZ b</div>
      <div class="arch-node ec2 ghost">＋ more when busy</div>
    </div>
    <div class="arch-arrow" aria-hidden="true">→</div>
    <div class="arch-node efs"><span class="arch-icon" aria-hidden="true">🗂️</span><b>Amazon EFS</b><small>code · orders · photos</small></div>
  </div>
</section>
<?php include __DIR__ . '/inc/footer.php'; ?>
