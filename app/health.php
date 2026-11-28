<?php
/**
 * Load balancer health check:  /health.php
 *
 * Returns 200 only when this instance can write to the shared EFS storage.
 * If EFS is not mounted (or not writable) it returns 503, the ALB stops
 * sending traffic here and the Auto Scaling group replaces the instance.
 */
require __DIR__ . '/inc/lib.php';

heartbeat(false); // keep this instance visible on "Behind the scenes", without counting a page view

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

$ok = is_dir(DATA_DIR) && is_writable(DATA_DIR);
http_response_code($ok ? 200 : 503);
echo ($ok ? 'OK' : 'FAIL: shared storage is not writable') . ' - ' . node_info()['id'] . "\n";
