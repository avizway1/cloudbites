<?php
/**
 * CloudBites core library
 *
 *  - JSON "database" files on the shared EFS mount (with file locking)
 *  - EC2 instance metadata (IMDSv2), so every page shows which server answered
 *  - a per-instance heartbeat, used by the "Behind the scenes" page
 *  - a cluster-wide CPU stress switch, used to trigger Auto Scaling
 *
 * No database, no framework, no extensions beyond a stock PHP install.
 */
require_once __DIR__ . '/config.php';

date_default_timezone_set(APP_TIMEZONE);

const ORDER_STEPS = [
    'placed'           => 'Order placed',
    'preparing'        => 'Preparing',
    'out_for_delivery' => 'Out for delivery',
    'delivered'        => 'Delivered',
];
const PAYMENT_METHODS = ['cod' => 'Cash on delivery', 'upi' => 'UPI on delivery'];

/* ======================================================================
 *  Small helpers
 * ==================================================================== */

function h($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money($n)
{
    return CURRENCY . number_format((float) $n);
}

/** "CloudBites by Aviz Academy" */
function full_name()
{
    return APP_NAME . ' by ' . BRAND_NAME;
}

/** The Aviz Academy logo, linked to BRAND_URL when one is set in config.php. */
function brand_logo($width = 240)
{
    $img = '<img src="assets/aviz-academy-logo.png" alt="' . h(BRAND_NAME) . '" width="' . (int) $width . '" height="' . round($width * 242 / 720) . '">';
    return BRAND_URL !== '' ? '<a href="' . h(BRAND_URL) . '" target="_blank" rel="noopener">' . $img . '</a>' : $img;
}

/** Number of characters in a UTF-8 string (works without the mbstring extension). */
function ulen($s)
{
    $n = preg_match_all('/./us', (string) $s);
    return $n === false ? -1 : $n;
}

/** A shared file on EFS: every instance sees the same copy. */
function data_file($name)
{
    return DATA_DIR . '/' . $name;
}

/** A file on the instance's own disk: NOT shared, one copy per server. */
function local_file($name)
{
    return sys_get_temp_dir() . '/cloudbites_' . $name;
}

function client_ip()
{
    // Behind an ALB, REMOTE_ADDR is the load balancer; the real visitor is in X-Forwarded-For.
    $xff = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    return $xff !== '' ? trim(explode(',', $xff)[0]) : ($_SERVER['REMOTE_ADDR'] ?? '');
}

/**
 * Colour (hue 0-359) per instance, so students can spot servers at a glance.
 * Each new instance takes the next colour from a palette of clearly different
 * hues; the assignment is saved on EFS (data/colors.json) so all servers agree.
 */
const NODE_PALETTE = [212, 24, 142, 280, 350, 186, 45, 318];

function node_hue($id)
{
    static $map = null;
    $id = (string) $id;
    if ($id === '') return 0;
    if ($map === null) $map = json_read(data_file('colors.json'), []);
    if (!isset($map[$id])) {
        try {
            ensure_storage();
            $map = json_update(data_file('colors.json'), [], function (&$m) use ($id) {
                if (!isset($m[$id])) $m[$id] = NODE_PALETTE[count($m) % count(NODE_PALETTE)];
                return $m;
            });
        } catch (Throwable $e) {
            return crc32($id) % 360; // storage not ready: still give a stable colour
        }
    }
    return (int) $map[$id];
}

function dish_hue($dish)
{
    return crc32((string) ($dish['category'] ?? '')) % 360;
}

function served_by()
{
    $n = node_info();
    return ['id' => $n['id'], 'az' => $n['az'], 'ip' => $n['ip'], 'type' => $n['type'], 'hue' => node_hue($n['id'])];
}

function json_out($data, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $data['served_by'] = served_by();
    $data['now'] = time();
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** JSON for embedding inside a <script> tag. */
function js_json($data)
{
    return json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
}

function format_bytes($bytes)
{
    if (!is_numeric($bytes) || $bytes < 0) return '?';
    $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB', 'PiB', 'EiB'];
    $i = 0;
    while ($bytes >= 1024 && $i < count($units) - 1) {
        $bytes /= 1024;
        $i++;
    }
    return round($bytes, $i ? 1 : 0) . ' ' . $units[$i];
}

/* ======================================================================
 *  Storage: JSON files with locking (EFS speaks NFSv4, which supports locks)
 * ==================================================================== */

function ensure_storage()
{
    static $done = false;
    if ($done) return;
    $done = true;
    foreach ([DATA_DIR, DATA_DIR . '/nodes', UPLOAD_DIR] as $dir) {
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
    }
}

function json_read($path, $default = [])
{
    if (!is_file($path)) return $default;
    $fp = @fopen($path, 'r');
    if (!$fp) return $default;
    flock($fp, LOCK_SH);
    $raw = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    $data = json_decode((string) $raw, true);
    return is_array($data) ? $data : $default;
}

/**
 * Read-modify-write a JSON file while holding an exclusive lock, so two
 * servers saving at the same moment can't overwrite each other.
 * $fn receives the data by reference; its return value is passed back.
 * If $fn throws, nothing is written.
 */
function json_update($path, $default, callable $fn)
{
    $fp = @fopen($path, 'c+');
    if (!$fp) {
        throw new RuntimeException('Cannot write ' . basename($path) . ' - is EFS mounted and writable by the web server?');
    }
    try {
        flock($fp, LOCK_EX);
        $data = json_decode((string) stream_get_contents($fp), true);
        if (!is_array($data)) $data = $default;
        $result = $fn($data);
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fflush($fp);
        return $result;
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

/** Write a whole file in one step (temp file + rename), for files with a single writer. */
function json_write_atomic($path, $data)
{
    $tmp = $path . '.tmp' . getmypid() . mt_rand(1000, 9999);
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (@file_put_contents($tmp, $json) === false) return false;
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

/* ======================================================================
 *  EC2 instance metadata (IMDSv2)
 * ==================================================================== */

function imds_request($method, $url, array $headers)
{
    $ctx = stream_context_create(['http' => [
        'method'  => $method,
        'timeout' => 1,
        'header'  => implode("\r\n", $headers),
    ]]);
    $body = @file_get_contents($url, false, $ctx); // false on timeout or non-2xx
    return ($body === false || $body === '') ? null : trim($body);
}

function fetch_metadata()
{
    $base  = 'http://169.254.169.254/latest/';
    $token = imds_request('PUT', $base . 'api/token', ['X-aws-ec2-metadata-token-ttl-seconds: 60']);
    $hdr   = $token ? ['X-aws-ec2-metadata-token: ' . $token] : [];
    $get   = function ($path) use ($base, $hdr) {
        return imds_request('GET', $base . 'meta-data/' . $path, $hdr);
    };

    $id = $get('instance-id');
    if (!$id) {
        // Not on EC2 (e.g. testing on a laptop or in Docker).
        $host = gethostname() ?: 'localhost';
        return ['id' => 'local-' . $host, 'az' => 'local', 'region' => 'local', 'ip' => '127.0.0.1',
                'type' => 'dev machine', 'ami' => '-', 'hostname' => $host, 'ec2' => false];
    }
    return [
        'id'       => $id,
        'az'       => $get('placement/availability-zone') ?: '?',
        'region'   => $get('placement/region') ?: '?',
        'ip'       => $get('local-ipv4') ?: '?',
        'type'     => $get('instance-type') ?: '?',
        'ami'      => $get('ami-id') ?: '?',
        'hostname' => gethostname() ?: '',
        'ec2'      => true,
    ];
}

/** Metadata of THIS server, cached on local disk (refreshed after every reboot). */
function node_info()
{
    static $info = null;
    if ($info !== null) return $info;

    $boot  = trim((string) @file_get_contents('/proc/sys/kernel/random/boot_id')) ?: 'no-boot-id';
    $cache = json_read(local_file('meta.json'), []);
    if ($cache && ($cache['boot'] ?? '') === $boot) {
        return $info = $cache;
    }
    $info = fetch_metadata();
    $info['boot'] = $boot;
    @file_put_contents(local_file('meta.json'), json_encode($info));
    return $info;
}

/* ======================================================================
 *  Heartbeat: each instance keeps data/nodes/<instance-id>.json fresh on EFS
 * ==================================================================== */

function node_file($id)
{
    return DATA_DIR . '/nodes/' . preg_replace('/[^A-Za-z0-9._-]/', '_', $id) . '.json';
}

function cpu_count()
{
    static $n = null;
    if ($n === null) {
        $info = @file_get_contents('/proc/cpuinfo');
        $n = max(1, $info ? preg_match_all('/^processor\s*:/m', $info) : 1);
    }
    return $n;
}

/** [idle, total] jiffies from /proc/stat, or null when not on Linux. */
function cpu_sample()
{
    $lines = @file('/proc/stat');
    if (!$lines) return null;
    $p = preg_split('/\s+/', trim($lines[0]));
    if (($p[0] ?? '') !== 'cpu') return null;
    $v = array_map('intval', array_slice($p, 1, 8));
    return [$v[3] + ($v[4] ?? 0), array_sum($v)];
}

/**
 * Called on every request. Counts the hit locally and, at most every
 * HEARTBEAT_SECONDS, publishes this instance's stats to EFS and checks the
 * cluster-wide stress switch. ALB health checks call it too, so idle
 * instances still check in.
 */
function heartbeat($countHit = true, $force = false)
{
    ensure_storage();
    $node = node_info();
    $now  = time();
    try {
        json_update(local_file('state.json'), [], function (&$s) use ($countHit, $force, $now, $node) {
            $s += ['hits' => 0, 'started' => $now, 'last_flush' => 0, 'cpu_prev' => null, 'cpu' => 0, 'burn_until' => 0];
            if ($countHit) $s['hits']++;
            if (!$force && $now - $s['last_flush'] < HEARTBEAT_SECONDS) return;
            $s['last_flush'] = $now;

            // CPU % since the previous heartbeat.
            $sample = cpu_sample();
            if ($sample && $s['cpu_prev']) {
                $dTotal = $sample[1] - $s['cpu_prev'][1];
                if ($dTotal > 0) {
                    $s['cpu'] = max(0, min(100, round(100 * (1 - ($sample[0] - $s['cpu_prev'][0]) / $dTotal), 1)));
                }
            }
            $s['cpu_prev'] = $sample;

            stress_sync($s, $now);

            $load = function_exists('sys_getloadavg') ? sys_getloadavg() : false;
            $doc  = $node;
            unset($doc['boot']);
            json_write_atomic(node_file($node['id']), $doc + [
                'cpus'      => cpu_count(),
                'started'   => $s['started'],
                'last_seen' => $now,
                'hits'      => $s['hits'],
                'cpu'       => $s['cpu'],
                'load'      => $load ? round($load[0], 2) : null,
                'burning'   => $s['burn_until'] > $now,
                'version'   => APP_VERSION,
            ]);
        });
    } catch (Throwable $e) {
        // A heartbeat problem must never break the page itself.
        error_log('CloudBites heartbeat: ' . $e->getMessage());
    }
}

function cluster_nodes()
{
    $nodes = [];
    $now = time();
    foreach (glob(DATA_DIR . '/nodes/*.json') ?: [] as $file) {
        $n = json_read($file, []);
        if (!$n || empty($n['id'])) continue;
        $age = $now - (int) ($n['last_seen'] ?? 0);
        if ($age > 3600) { // instance gone for an hour: forget it
            @unlink($file);
            continue;
        }
        $n['age']    = $age;
        $n['online'] = $age <= NODE_TIMEOUT;
        $n['hue']    = node_hue($n['id']);
        $nodes[] = $n;
    }
    usort($nodes, function ($a, $b) {
        return [$b['online'], $a['started'] ?? 0] <=> [$a['online'], $b['started'] ?? 0];
    });
    return $nodes;
}

/* ======================================================================
 *  Cluster-wide CPU stress (to demo Auto Scaling)
 *
 *  The switch is one file on EFS (data/stress.json). Every instance reads it
 *  on its heartbeat and starts/stops "busy loop" processes on all its vCPUs.
 * ==================================================================== */

function burn_start($seconds)
{
    burn_stop();
    if (!function_exists('exec')) return false;
    $seconds = max(1, (int) $seconds);
    for ($i = 0; $i < cpu_count(); $i++) {
        // 'cloudburn' is just a label ($0) so we can find these processes again.
        exec("nohup timeout {$seconds} sh -c 'while :; do :; done' cloudburn > /dev/null 2>&1 &");
    }
    return true;
}

function burn_stop()
{
    // Find our busy loops in /proc (no extra tools needed) and end them with the shell's built-in kill.
    $pids = [];
    foreach (glob('/proc/[0-9]*/cmdline') ?: [] as $file) {
        $cmd = @file_get_contents($file);
        if ($cmd !== false && strpos($cmd, 'cloudburn') !== false) $pids[] = (int) basename(dirname($file));
    }
    $pids = array_diff($pids, [getmypid()]);
    if ($pids && function_exists('exec')) exec('kill ' . implode(' ', $pids) . ' > /dev/null 2>&1');
}

function stress_sync(array &$s, $now)
{
    $until = (int) (json_read(data_file('stress.json'), [])['until'] ?? 0);
    if ($until > $now && (int) $s['burn_until'] !== $until) {
        burn_start($until - $now);
        $s['burn_until'] = $until;
    } elseif ($until <= $now && $s['burn_until'] > $now) {
        burn_stop();
        $s['burn_until'] = 0;
    }
}

function stress_set($minutes)
{
    $node = node_info();
    $minutes = max(0, min(MAX_STRESS_MINUTES, (int) $minutes));
    json_write_atomic(data_file('stress.json'), [
        'until'      => $minutes ? time() + $minutes * 60 : 0,
        'minutes'    => $minutes,
        'changed_at' => time(),
        'changed_by' => $node['id'],
    ]);
    heartbeat(false, true); // apply on this instance right away
}

function stress_status()
{
    $s = json_read(data_file('stress.json'), []);
    $until = (int) ($s['until'] ?? 0);
    return [
        'active'     => $until > time(),
        'until'      => $until,
        'remaining'  => max(0, $until - time()),
        'minutes'    => (int) ($s['minutes'] ?? 0),
        'changed_by' => $s['changed_by'] ?? null,
        'changed_at' => $s['changed_at'] ?? null,
    ];
}

/* ======================================================================
 *  Menu
 * ==================================================================== */

function default_menu()
{
    return array_map(function ($d) {
        return $d + ['available' => true, 'image' => '', 'bestseller' => false];
    }, require __DIR__ . '/seed.php');
}

function menu_all()
{
    ensure_storage();
    $path = data_file('menu.json');
    if (!is_file($path)) {
        json_update($path, [], function (&$m) {
            if (!$m) $m = default_menu();
        });
    }
    return array_map(function ($d) {
        return $d + ['desc' => '', 'emoji' => '🍽️', 'veg' => true, 'available' => true, 'image' => '', 'bestseller' => false, 'category' => 'Other'];
    }, json_read($path, []));
}

/** Menu plus display colour, for the browser. */
function menu_public()
{
    return array_map(function ($d) {
        $d['hue'] = dish_hue($d);
        return $d;
    }, menu_all());
}

function menu_by_id()
{
    $out = [];
    foreach (menu_all() as $d) $out[$d['id']] = $d;
    return $out;
}

function menu_categories(array $menu)
{
    return array_values(array_unique(array_column($menu, 'category')));
}

function dish_visual(array $d, $class = 'dish-img')
{
    $style = 'style="--hue:' . dish_hue($d) . '"';
    if (!empty($d['image'])) {
        return '<div class="' . $class . '" ' . $style . '><img src="' . h($d['image']) . '" alt="' . h($d['name']) . '" loading="lazy"></div>';
    }
    return '<div class="' . $class . '" ' . $style . '><span aria-hidden="true">' . h($d['emoji'] ?: '🍽️') . '</span></div>';
}

function save_upload($file)
{
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return '';
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('Image upload failed (max size ' . ini_get('upload_max_filesize') . ').');
    }
    if ($file['size'] > 5 * 1024 * 1024) throw new InvalidArgumentException('Please upload an image under 5 MB.');
    $info = @getimagesize($file['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
    $ext = $types[$info[2] ?? 0] ?? null;
    if (!$ext) throw new InvalidArgumentException('Please upload a JPG, PNG, GIF or WEBP image.');

    $name = 'dish_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . '/' . $name)) {
        throw new RuntimeException('Could not save the image to shared storage.');
    }
    @chmod(UPLOAD_DIR . '/' . $name, 0664);
    return 'uploads/' . $name;
}

function dish_add(array $in, $file)
{
    $name     = trim((string) ($in['name'] ?? ''));
    $category = trim((string) ($in['category'] ?? ''));
    $desc     = trim((string) ($in['desc'] ?? ''));
    $emoji    = trim((string) ($in['emoji'] ?? '')) ?: '🍽️';
    $price    = (int) ($in['price'] ?? 0);

    if (ulen($name) < 2 || ulen($name) > 50) throw new InvalidArgumentException('Dish name must be 2-50 characters.');
    if ($price < 1 || $price > 10000) throw new InvalidArgumentException('Price must be between 1 and 10000.');
    if (ulen($category) < 2 || ulen($category) > 30) throw new InvalidArgumentException('Category must be 2-30 characters.');
    if (ulen($desc) > 160) throw new InvalidArgumentException('Description can be at most 160 characters.');
    if (ulen($emoji) > 8) $emoji = '🍽️';

    $dish = [
        'id'         => 'd' . bin2hex(random_bytes(4)),
        'name'       => $name,
        'category'   => $category,
        'price'      => $price,
        'emoji'      => $emoji,
        'veg'        => ($in['veg'] ?? '1') !== '0',
        'bestseller' => false,
        'desc'       => $desc,
        'available'  => true,
        'image'      => save_upload($file),
        'added_by'   => node_info()['id'],
    ];
    menu_all(); // make sure the menu file exists
    json_update(data_file('menu.json'), [], function (&$m) use ($dish) {
        $m[] = $dish;
    });
    return $dish;
}

function dish_toggle($id)
{
    return json_update(data_file('menu.json'), [], function (&$m) use ($id) {
        foreach ($m as &$d) {
            if ($d['id'] === $id) {
                $d['available'] = empty($d['available']);
                return $d;
            }
        }
        throw new InvalidArgumentException('Dish not found.');
    });
}

function dish_delete($id)
{
    $removed = json_update(data_file('menu.json'), [], function (&$m) use ($id) {
        foreach ($m as $i => $d) {
            if ($d['id'] === $id) {
                array_splice($m, $i, 1);
                return $d;
            }
        }
        throw new InvalidArgumentException('Dish not found.');
    });
    if (!empty($removed['image']) && strpos($removed['image'], 'uploads/dish_') === 0) {
        @unlink(APP_ROOT . '/' . $removed['image']);
    }
}

/* ======================================================================
 *  Orders  (data/orders.json = {"seq": 1003, "orders": [newest first]})
 * ==================================================================== */

function orders_default()
{
    return ['seq' => 1000, 'orders' => []];
}

function order_create(array $in)
{
    $name    = trim((string) ($in['name'] ?? ''));
    $phone   = preg_replace('/\D+/', '', (string) ($in['phone'] ?? ''));
    $address = trim((string) ($in['address'] ?? ''));
    $note    = trim((string) ($in['note'] ?? ''));
    $payment = (string) ($in['payment'] ?? 'cod');

    if (ulen($name) < 2 || ulen($name) > 40) throw new InvalidArgumentException('Please enter your name (2-40 characters).');
    if (strlen($phone) < 10 || strlen($phone) > 13) throw new InvalidArgumentException('Please enter a valid 10-digit phone number.');
    if (ulen($address) < 5 || ulen($address) > 200) throw new InvalidArgumentException('Please enter your delivery address.');
    if (ulen($note) > 140) throw new InvalidArgumentException('The kitchen note can be at most 140 characters.');
    if (!isset(PAYMENT_METHODS[$payment])) $payment = 'cod';

    // Prices always come from the server-side menu, never from the browser.
    $menu = menu_by_id();
    $items = [];
    $subtotal = 0;
    foreach ((array) ($in['items'] ?? []) as $line) {
        $id  = (string) ($line['id'] ?? '');
        $qty = min(20, (int) ($line['qty'] ?? 0));
        if ($qty < 1 || !isset($menu[$id])) continue;
        $dish = $menu[$id];
        if (empty($dish['available'])) {
            throw new InvalidArgumentException($dish['name'] . ' just sold out. Please remove it from your cart.');
        }
        $items[] = ['id' => $id, 'name' => $dish['name'], 'emoji' => $dish['emoji'], 'price' => (int) $dish['price'], 'qty' => $qty];
        $subtotal += (int) $dish['price'] * $qty;
    }
    if (!$items) throw new InvalidArgumentException('Your cart is empty.');
    $delivery = $subtotal >= FREE_DELIVERY_ABOVE ? 0 : DELIVERY_FEE;

    $node = node_info();
    $now  = time();
    return json_update(data_file('orders.json'), orders_default(),
        function (&$db) use ($name, $phone, $address, $note, $payment, $items, $subtotal, $delivery, $node, $now) {
            $db += orders_default();
            $db['seq']++;
            $order = [
                'id'       => ORDER_PREFIX . $db['seq'],
                'created'  => $now,
                'name'     => $name,
                'phone'    => $phone,
                'address'  => $address,
                'note'     => $note,
                'payment'  => $payment,
                'items'    => $items,
                'subtotal' => $subtotal,
                'delivery' => $delivery,
                'total'    => $subtotal + $delivery,
                'status'   => 'placed',
                'history'  => [['status' => 'placed', 'at' => $now, 'by' => $node['id'], 'az' => $node['az']]],
            ];
            array_unshift($db['orders'], $order);
            $db['orders'] = array_slice($db['orders'], 0, MAX_ORDERS);
            return $order;
        });
}

function order_find($id)
{
    $id = strtoupper(trim((string) $id));
    if ($id === '') return null;
    foreach (json_read(data_file('orders.json'), orders_default())['orders'] ?? [] as $o) {
        if ($o['id'] === $id) return $o;
    }
    return null;
}

/** Order as shown to the browser: adds colours, hides most of the phone number. */
function order_public(array $o, $fullPhone = false)
{
    if (!$fullPhone) {
        $p = (string) $o['phone'];
        $o['phone'] = substr($p, 0, 2) . str_repeat('•', max(0, strlen($p) - 4)) . substr($p, -2);
    }
    foreach ($o['history'] as &$step) {
        $step['hue'] = node_hue($step['by']);
    }
    unset($step);
    $o['payment_label'] = PAYMENT_METHODS[$o['payment']] ?? $o['payment'];
    return $o;
}

function order_set_status($id, $status)
{
    if (!isset(ORDER_STEPS[$status]) && $status !== 'cancelled') throw new InvalidArgumentException('Unknown status.');
    $node = node_info();
    return json_update(data_file('orders.json'), orders_default(), function (&$db) use ($id, $status, $node) {
        foreach ($db['orders'] as &$o) {
            if ($o['id'] !== $id) continue;
            if (in_array($o['status'], ['delivered', 'cancelled'], true)) {
                throw new InvalidArgumentException("Order $id is already {$o['status']}.");
            }
            $o['status'] = $status;
            $o['history'][] = ['status' => $status, 'at' => time(), 'by' => $node['id'], 'az' => $node['az']];
            return $o;
        }
        throw new InvalidArgumentException('Order not found.');
    });
}

function orders_dashboard()
{
    $orders = json_read(data_file('orders.json'), orders_default())['orders'] ?? [];
    $today = strtotime('today');
    $stats = ['today' => 0, 'revenue' => 0, 'active' => 0, 'total' => count($orders)];
    foreach ($orders as $o) {
        if (!in_array($o['status'], ['delivered', 'cancelled'], true)) $stats['active']++;
        if ($o['created'] >= $today) {
            $stats['today']++;
            if ($o['status'] !== 'cancelled') $stats['revenue'] += $o['total'];
        }
    }
    return [
        'stats'  => $stats,
        'orders' => array_map(function ($o) { return order_public($o, true); }, array_slice($orders, 0, 150)),
    ];
}

function demo_reset()
{
    json_update(data_file('orders.json'), orders_default(), function (&$db) {
        $db = orders_default();
    });
    json_update(data_file('menu.json'), [], function (&$m) {
        $m = default_menu();
    });
    foreach (glob(UPLOAD_DIR . '/dish_*') ?: [] as $f) @unlink($f);
}

/* ======================================================================
 *  Kitchen PIN (optional, see ADMIN_PIN in config.php)
 *  A cookie, not a PHP session, so it works on every instance.
 * ==================================================================== */

function admin_cookie_value()
{
    return hash('sha256', 'cloudbites-admin|' . ADMIN_PIN);
}

function is_admin()
{
    return ADMIN_PIN === '' || hash_equals(admin_cookie_value(), (string) ($_COOKIE['cb_admin'] ?? ''));
}

/* ======================================================================
 *  "Behind the scenes" data
 * ==================================================================== */

function storage_info()
{
    $root = realpath(APP_ROOT) ?: APP_ROOT;
    $best = ['mount' => '/', 'type' => 'unknown', 'source' => 'unknown'];
    $bestLen = -1;
    foreach (@file('/proc/mounts', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $p = explode(' ', $line);
        if (count($p) < 3) continue;
        $mp = str_replace('\040', ' ', $p[1]);
        $prefix = rtrim($mp, '/') . '/';
        if (strpos($root . '/', $prefix) === 0 && strlen($mp) > $bestLen) {
            $bestLen = strlen($mp);
            $best = ['mount' => $mp, 'type' => $p[2], 'source' => $p[0]];
        }
    }
    $total  = @disk_total_space(DATA_DIR);
    $free   = @disk_free_space(DATA_DIR);
    $shared = strpos($best['type'], 'nfs') === 0;
    return $best + [
        'shared' => $shared,
        'label'  => $shared ? 'Amazon EFS (NFS v4)' : 'Local disk - NOT shared between servers',
        'app_root' => $root,
        'size'   => format_bytes($total),
        'used'   => ($total !== false && $free !== false) ? format_bytes($total - $free) : '?',
        'orders' => count(json_read(data_file('orders.json'), orders_default())['orders'] ?? []),
        'dishes' => count(menu_all()),
        'photos' => count(glob(UPLOAD_DIR . '/dish_*') ?: []),
        'files'  => array_map('basename', glob(DATA_DIR . '/*.json') ?: []),
    ];
}

function cluster_status()
{
    $me = node_info();
    unset($me['boot']);
    return [
        'me'       => $me + ['cpus' => cpu_count()],
        'nodes'    => cluster_nodes(),
        'stress'   => stress_status(),
        'storage'  => storage_info(),
        'request'  => [
            'client_ip'   => client_ip(),
            'remote_addr' => $_SERVER['REMOTE_ADDR'] ?? '',
            'via_lb'      => !empty($_SERVER['HTTP_X_FORWARDED_FOR']),
            'proto'       => $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? (empty($_SERVER['HTTPS']) ? 'http' : 'https'),
            'host'        => $_SERVER['HTTP_HOST'] ?? '',
        ],
        'is_admin'   => is_admin(),
        'max_stress' => MAX_STRESS_MINUTES,
    ];
}
