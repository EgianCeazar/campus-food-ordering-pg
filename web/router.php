<?php
declare(strict_types=1);

// ---------------------------------------------------------------------------
// Router for PHP's built-in web server:
//     php -S localhost:8000 -t web/public web/router.php
//
// Without it the built-in server
//   - sends CSS, JS and photos with none of the security headers, and
//   - answers EVERY unknown URL (/config.php, /.git/config, /backup.sql) with
//     the home page and "200 OK", which hides mistakes and confuses scanners.
// With it: same headers on every response, and a real 404 for anything that
// is not a file inside public/ (dot-files and folder listings included).
//
// Apache and nginx do not use this file; see public/.htaccess.
// ---------------------------------------------------------------------------

require_once __DIR__ . '/app/headers.php';

$config = is_file(__DIR__ . '/config.php') ? (require __DIR__ . '/config.php') : [];
send_security_headers(!empty($config['app']['https']));

$public = (string) realpath(__DIR__ . '/public');
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
$target = realpath($public . $path);

if ($target !== false && is_dir($target)) {
    $target = is_file($target . DIRECTORY_SEPARATOR . 'index.php') ? $target . DIRECTORY_SEPARATOR . 'index.php' : false;
}

$hidden = (bool) preg_match('#(^|/)\.#', $path);   // .htaccess, .git, .env ...
if ($hidden || $target === false || !str_starts_with($target, $public . DIRECTORY_SEPARATOR)) {
    http_response_code(404);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Not found · Campus Food</title>'
       . '<link rel="stylesheet" href="/assets/style.css"></head><body><section class="empty">'
       . '<h1>Not found</h1><p>There is no page at this address.</p>'
       . '<p><a class="btn" href="/">Back to home</a></p></section></body></html>';
    return true;
}

if (str_ends_with(strtolower($target), '.php')) {
    return false;   // a page: let the built-in server run it (bootstrap.php sends the headers again)
}

// A static file. Send it here: when a router returns false for a static file,
// the built-in server drops the headers set above.
$types = [
    'css' => 'text/css; charset=UTF-8', 'js' => 'text/javascript; charset=UTF-8',
    'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp',
    'gif' => 'image/gif', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon',
    'woff2' => 'font/woff2', 'txt' => 'text/plain; charset=UTF-8', 'html' => 'text/html; charset=UTF-8',
];
$ext = strtolower(pathinfo($target, PATHINFO_EXTENSION));
$mtime = (int) filemtime($target);
header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
header('Cache-Control: public, max-age=300');
$since = strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? '') ?: 0;
if ($since >= $mtime) {
    http_response_code(304);
    return true;
}
header('Content-Length: ' . filesize($target));
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
    readfile($target);
}
return true;
