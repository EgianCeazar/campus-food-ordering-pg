<?php
// Serves a GCash receipt screenshot. The images are kept in the database
// (table payment_receipts), so they can only be seen through this permission
// check: the stall that received the order, or an administrator.
require __DIR__ . '/../app/bootstrap.php';
$me = require_role('vendor', 'admin');

$id = get_int('order') ?? 0;
$row = $me['role'] === 'admin'
    ? db_row('SELECT mime_type, image_base64 FROM vw_payment_receipts WHERE order_id = ?', [$id])
    : db_row('SELECT mime_type, image_base64 FROM vw_payment_receipts WHERE order_id = ? AND vendor_id = ?', [$id, $me['vendor_id']]);

$bytes = $row ? base64_decode((string) $row['image_base64'], true) : false;
if (!$row || $bytes === false || !in_array($row['mime_type'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(404);
    exit('Receipt not found.');
}
header('Content-Type: ' . $row['mime_type']);
header('Content-Length: ' . strlen($bytes));
header('Cache-Control: private, max-age=600');
echo $bytes;
