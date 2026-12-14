<?php
// Tiny JSON endpoint for live refresh. Returns {"v": "<version>"}; the page
// reloads itself when the version changes (see assets/app.js).
require __DIR__ . '/../../app/bootstrap.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

$me = current_user();
if ($me === null) {
    http_response_code(401);
    exit('{"error":"login"}');
}

$rows = [];
$orderId = get_int('order');
$scope = $_GET['scope'] ?? '';

try {
    if ($orderId) {
        $o = db_row('SELECT user_id, stall_name, order_status, payment_status, gcash_ref_no FROM vw_customer_orders WHERE order_id = ?', [$orderId]);
        $ok = $o && (
            ($me['role'] === 'customer' && (int) $o['user_id'] === $me['user_id']) ||
            ($me['role'] === 'vendor' && $o['stall_name'] === db_value('SELECT stall_name FROM vw_stalls WHERE vendor_id = ?', [$me['vendor_id']])) ||
            $me['role'] === 'admin'
        );
        if (!$ok) {
            http_response_code(404);
            exit('{"error":"not found"}');
        }
        unset($o['user_id'], $o['stall_name']);
        $rows = [$o];
    } elseif ($scope === 'customer' && $me['role'] === 'customer') {
        $rows = db_rows("SELECT order_id, order_status, payment_status FROM vw_customer_orders WHERE user_id = ? AND (order_status IN ('Pending','Preparing','Ready') OR created_at >= CURRENT_DATE) ORDER BY order_id", [$me['user_id']]);
    } elseif ($scope === 'vendor' && $me['role'] === 'vendor') {
        $rows = db_rows('SELECT order_id, order_status, payment_status, gcash_ref_no FROM vw_vendor_order_queue WHERE vendor_id = ? ORDER BY order_id', [$me['vendor_id']]);
    } elseif ($scope === 'admin' && $me['role'] === 'admin') {
        $rows = db_rows('SELECT order_id, order_status, payment_status, gcash_ref_no FROM vw_vendor_order_queue ORDER BY order_id');
    } else {
        http_response_code(400);
        exit('{"error":"bad request"}');
    }
} catch (UserError $e) {
    http_response_code(500);
    exit('{"error":"db"}');
}

$out = ['v' => md5(json_encode($rows))];
if ($scope === 'vendor') {
    // Highest order number in the queue: the page plays the new-order alert when it grows.
    $out['latest'] = $rows ? max(array_map(fn ($r) => (int) $r['order_id'], $rows)) : 0;
}
echo json_encode($out);
