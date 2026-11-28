<?php
/**
 * CloudBites JSON API:  api.php?action=<name>
 * Every response includes "served_by" - the EC2 instance that answered.
 */
require __DIR__ . '/inc/lib.php';

heartbeat();

$action = $_GET['action'] ?? '';
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$body = [];
if ($isPost) {
    $isJson = stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false;
    $body = $isJson ? (json_decode((string) file_get_contents('php://input'), true) ?: []) : $_POST;
}

function need_post($isPost)
{
    if (!$isPost) json_out(['error' => 'Use POST for this action.'], 405);
}

function need_admin()
{
    if (!is_admin()) json_out(['error' => 'Kitchen PIN required. Unlock it on the Kitchen page first.'], 403);
}

try {
    switch ($action) {
        /* ---------- customer ---------- */
        case 'menu':
            json_out(['menu' => menu_public()]);

        case 'place_order':
            need_post($isPost);
            $order = order_create($body);
            json_out(['ok' => true, 'order' => order_public($order)], 201);

        case 'order':
            $order = order_find($_GET['id'] ?? '');
            if (!$order) json_out(['error' => 'We could not find that order ID.'], 404);
            json_out(['order' => order_public($order)]);

        /* ---------- kitchen ---------- */
        case 'orders':
            need_admin();
            json_out(orders_dashboard());

        case 'order_status':
            need_post($isPost);
            need_admin();
            $order = order_set_status((string) ($body['id'] ?? ''), (string) ($body['status'] ?? ''));
            json_out(['ok' => true, 'order' => order_public($order, true)]);

        case 'dish_add':
            need_post($isPost);
            need_admin();
            json_out(['ok' => true, 'dish' => dish_add($body, $_FILES['image'] ?? null)], 201);

        case 'dish_toggle':
            need_post($isPost);
            need_admin();
            json_out(['ok' => true, 'dish' => dish_toggle((string) ($body['id'] ?? ''))]);

        case 'dish_delete':
            need_post($isPost);
            need_admin();
            dish_delete((string) ($body['id'] ?? ''));
            json_out(['ok' => true]);

        case 'reset':
            need_post($isPost);
            need_admin();
            demo_reset();
            json_out(['ok' => true]);

        /* ---------- behind the scenes ---------- */
        case 'cluster':
            json_out(cluster_status());

        case 'stress':
            need_post($isPost);
            need_admin();
            // {"mode":"full","minutes":10} · {"mode":"step","step_minutes":3} · {"minutes":0} = stop
            stress_set((string) ($body['mode'] ?? 'full'), (int) ($body['minutes'] ?? 0), (int) ($body['step_minutes'] ?? 3));
            json_out(['ok' => true, 'stress' => stress_status()]);

        case 'stress_next':
            need_post($isPost);
            need_admin();
            stress_next();
            json_out(['ok' => true, 'stress' => stress_status()]);

        default:
            json_out(['error' => 'Unknown action.'], 404);
    }
} catch (InvalidArgumentException $e) {
    json_out(['error' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('CloudBites API: ' . $e);
    json_out(['error' => 'Server error: ' . $e->getMessage()], 500);
}
