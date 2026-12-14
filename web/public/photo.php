<?php
// Serves a food photo a stall uploaded. The photos are kept in the database
// (table menu_item_photos) because the free web host wipes its disk on every
// restart. Menu photos are public, like the menu. The URL carries the upload
// time (?v=...), so a new photo gets a new URL and browsers may cache freely.
require __DIR__ . '/../app/bootstrap.php';

$id = get_int('item') ?? 0;
$row = $id > 0 ? db_row('SELECT mime_type, image_base64, uploaded_at FROM vw_menu_item_photos WHERE item_id = ?', [$id]) : null;
$bytes = $row ? base64_decode((string) $row['image_base64'], true) : false;
if (!$row || $bytes === false || !in_array($row['mime_type'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(404);
    exit('Photo not found.');
}
// The session code sends no-cache headers; a photo can be cached.
header_remove('Expires');
header_remove('Pragma');
header('Content-Type: ' . $row['mime_type']);
header('Content-Length: ' . strlen($bytes));
header('Cache-Control: public, max-age=' . (isset($_GET['v']) ? '31536000, immutable' : '300'));
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', strtotime($row['uploaded_at'])) . ' GMT');
echo $bytes;
