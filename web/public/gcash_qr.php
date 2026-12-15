<?php
// Serves a stall's GCash QR code, kept in the database (table vendor_gcash_qr)
// like the menu photos. It is public, like the stall's GCash number, which
// customers see when they pay. ?download=1 makes the browser save the file,
// so a student can open it from GCash's "Upload QR" on the same phone.
require __DIR__ . '/../app/bootstrap.php';

$id = get_int('stall') ?? 0;
$row = $id > 0 ? db_row('SELECT stall_name, mime_type, image_base64, uploaded_at FROM vw_gcash_qr WHERE vendor_id = ?', [$id]) : null;
$bytes = $row ? base64_decode((string) $row['image_base64'], true) : false;
$ext = $row ? (['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$row['mime_type']] ?? null) : null;
if (!$row || $bytes === false || $ext === null) {
    http_response_code(404);
    exit('QR code not found.');
}
// The session code sends no-cache headers; a QR code can be cached.
header_remove('Expires');
header_remove('Pragma');
header('Content-Type: ' . $row['mime_type']);
header('Content-Length: ' . strlen($bytes));
header('Cache-Control: public, max-age=' . (isset($_GET['v']) ? '31536000, immutable' : '300'));
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', strtotime($row['uploaded_at'])) . ' GMT');
if (isset($_GET['download'])) {
    $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $row['stall_name'])), '-') ?: 'stall';
    header('Content-Disposition: attachment; filename="gcash-qr-' . $slug . '.' . $ext . '"');
}
echo $bytes;
