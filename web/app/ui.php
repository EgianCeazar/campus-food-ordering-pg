<?php
declare(strict_types=1);

/*
 * Visual building blocks: line icons, food illustrations and small page parts.
 * Everything is inline SVG, so it needs no image files, works offline and is
 * allowed by the Content-Security-Policy (no inline styles are used).
 */

// ---------------------------------------------------------------- icons

function icon(string $name, string $class = ''): string
{
    static $paths = [
        'search'   => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
        'bag'      => '<path d="M5.5 8h13l-1.2 12.1a1 1 0 0 1-1 .9H7.7a1 1 0 0 1-1-.9L5.5 8z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/>',
        'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'pin'      => '<path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
        'right'    => '<path d="m9 6 6 6-6 6"/>',
        'left'     => '<path d="m15 6-6 6 6 6"/>',
        'down'     => '<path d="m6 9 6 6 6-6"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'minus'    => '<path d="M5 12h14"/>',
        'check'    => '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
        'x'        => '<path d="M6 6l12 12M18 6 6 18"/>',
        'receipt'  => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3z"/><path d="M9 8h6M9 12h6"/>',
        'store'    => '<path d="M4 10v10h16V10"/><path d="M3 4h18l-1.5 6h-15L3 4z"/><path d="M10 20v-5h4v5"/>',
        'chart'    => '<path d="M3 20h18"/><path d="M6 16v-5M11 16V6M16 16v-8"/>',
        'list'     => '<path d="M9 6h12M9 12h12M9 18h12"/><path d="M4 6h.01M4 12h.01M4 18h.01"/>',
        'shield'   => '<path d="M12 3 4 6v6c0 4.5 3.4 8.2 8 9 4.6-.8 8-4.5 8-9V6l-8-3z"/><path d="m9 12 2 2 4-4"/>',
        'logout'   => '<path d="M15 4h4v16h-4"/><path d="M10 8l-4 4 4 4M6 12h10"/>',
        'wallet'   => '<rect x="3" y="6" width="18" height="13" rx="2.5"/><path d="M3 10h18M16 14.5h2"/>',
        'cash'     => '<rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 9.5v.01M18 14.5v.01"/>',
        'home'     => '<path d="M4 11 12 4l8 7v9h-5v-6H9v6H4v-9z"/>',
        'flame'    => '<path d="M12 3c1 3 5 5 5 10a5 5 0 0 1-10 0c0-2 1-3.5 2-4.5 0 2 1 3 2 3 0-3-1-5 1-8.5z"/>',
        'info'     => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.5v.01"/>',
        'alert'    => '<path d="M12 3.5 2.5 20h19L12 3.5z"/><path d="M12 10v4M12 17v.01"/>',
        'users'    => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14a6.5 6.5 0 0 1 3.5 6"/>',
        'download' => '<path d="M12 4v11M7 10l5 5 5-5M4 20h16"/>',
        'power'    => '<path d="M12 3v8"/><path d="M6.3 7a8 8 0 1 0 11.4 0"/>',
        'bolt'     => '<path d="M13 2 4 14h7l-1 8 9-12h-7l1-8z"/>',
        'bell'     => '<path d="M6 16v-5a6 6 0 0 1 12 0v5l2 2H4l2-2z"/><path d="M10 21h4"/>',
        'grid'     => '<rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/>',
        'history'  => '<path d="M3.5 12a8.5 8.5 0 1 0 2.6-6.1L3.5 8.5"/><path d="M3.5 3.5v5h5"/><path d="M12 7.5V12l3 2"/>',
        'image'    => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 8"/>',
        'arrow'    => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'utensils' => '<path d="M7 3v8M4.5 3v5a2.5 2.5 0 0 0 5 0V3M7 11v10"/><path d="M17.5 3C15.5 4.5 14.5 7 14.5 10h3v11"/>',
        'chef'     => '<path d="M7 14a4 4 0 0 1-.5-8 5 5 0 0 1 11 0A4 4 0 0 1 17 14"/><path d="M7 14h10v6H7z"/><path d="M10 17h4"/>',
        'box'      => '<path d="M3.5 7.5 12 3l8.5 4.5v9L12 21l-8.5-4.5v-9z"/><path d="m3.5 7.5 8.5 4.5 8.5-4.5M12 12v9"/>',
        'phone'    => '<rect x="6.5" y="2.5" width="11" height="19" rx="2.5"/><path d="M11 18h2"/>',
        'calendar' => '<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
        'star'     => '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9L12 3z"/>',
        'key'      => '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M17 6l2 2M15 8l2 2"/>',
        'eye'      => '<path d="M2.5 12S6 5 12 5s9.5 7 9.5 7-3.5 7-9.5 7-9.5-7-9.5-7z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off'  => '<path d="M3 3l18 18"/><path d="M10.6 5.1A9.7 9.7 0 0 1 12 5c6 0 9.5 7 9.5 7a17 17 0 0 1-3 3.8M6.6 6.6C4 8.4 2.5 12 2.5 12s3.5 7 9.5 7a9 9 0 0 0 4.3-1.1"/>',
        'refresh'  => '<path d="M20 11a8 8 0 0 0-14.6-4.5L3.5 9"/><path d="M3.5 4v5h5"/><path d="M4 13a8 8 0 0 0 14.6 4.5l1.9-2.5"/><path d="M20.5 20v-5h-5"/>',
        'sparkle'  => '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5 18 18M6 18l2.5-2.5M15.5 8.5 18 6"/>',
        'logo'     => '<path d="M3.5 12.5h17a8.5 8.5 0 0 1-17 0z"/><path d="M7.5 12.5c.3-2.4 2.2-4.2 4.5-4.2s4.2 1.8 4.5 4.2"/><path d="M9 3.5c-.8 1 .8 1.8 0 3M12.5 3c-.8 1 .8 1.8 0 3M16 3.5c-.8 1 .8 1.8 0 3"/>',
    ];
    $p = $paths[$name] ?? $paths['info'];
    return '<svg class="icon' . ($class ? ' ' . e($class) : '') . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $p . '</svg>';
}

// ---------------------------------------------------------------- food illustrations

function cat_slug(string $category): string
{
    return match ($category) {
        'Silog Meals'     => 'silog',
        'Rice Meals'      => 'rice',
        'Noodles & Pasta' => 'noodles',
        'Snacks'          => 'snacks',
        'Drinks'          => 'drinks',
        'Desserts'        => 'desserts',
        default           => 'other',
    };
}

/** A flat illustration for a menu category (120 x 120). */
function food_art(string $category, string $class = 'art'): string
{
    $svg = match (cat_slug($category)) {
        'silog' => '<ellipse cx="60" cy="106" rx="40" ry="5" fill="#000" opacity=".07"/>'
            . '<ellipse cx="60" cy="64" rx="48" ry="42" fill="#fff"/><ellipse cx="60" cy="64" rx="40" ry="34" fill="#f5f1ea"/>'
            . '<path d="M26 68c0-13 10-22 23-22s21 9 21 19c0 9-8 13-21 13s-23-2-23-10z" fill="#fff" stroke="#e8e1d5" stroke-width="1.5"/>'
            . '<path d="M36 58h.01M44 54h.01M52 58h.01M40 66h.01M56 64h.01M48 70h.01" stroke="#e2d9cb" stroke-width="2.5" stroke-linecap="round"/>'
            . '<path d="M64 40c7-7 20-6 25 2 5 9 1 20-9 22-10 2-21-2-22-11-1-5 2-10 6-13z" fill="#fff" stroke="#efe6d8" stroke-width="1.5"/>'
            . '<circle cx="75" cy="51" r="8" fill="#f7b500"/><circle cx="72.5" cy="48.5" r="2.2" fill="#ffe08a"/>'
            . '<rect x="60" y="70" width="30" height="10" rx="5" fill="#8a4b2a" transform="rotate(-14 75 75)"/>'
            . '<rect x="56" y="81" width="27" height="9" rx="4.5" fill="#a65a30" transform="rotate(-6 69 85)"/>'
            . '<path d="M64 73l20-5" stroke="#6f381e" stroke-width="1.5" stroke-linecap="round" opacity=".6"/>'
            . '<circle cx="38" cy="86" r="7" fill="#e8483b"/><circle cx="38" cy="86" r="4" fill="#f27a6e"/>'
            . '<path d="M30 46c4-3 8-3 10 0" stroke="#4caf50" stroke-width="3" stroke-linecap="round" fill="none"/>',
        'rice' => '<ellipse cx="60" cy="104" rx="36" ry="5" fill="#000" opacity=".08"/>'
            . '<path d="M28 58c2-17 16-28 32-28s30 11 32 28z" fill="#fff"/>'
            . '<path d="M40 44h.01M50 38h.01M62 36h.01M74 40h.01M82 48h.01M36 52h.01" stroke="#e7e2d8" stroke-width="2.5" stroke-linecap="round"/>'
            . '<path d="M42 50c2-7 11-9 15-4 3 5-1 10-8 10s-9-2-7-6z" fill="#6b3a1f"/>'
            . '<path d="M60 46c4-6 13-5 15 1 2 6-3 10-9 9s-8-6-6-10z" fill="#7d4524"/>'
            . '<path d="M54 54c2-3 7-3 8 0" stroke="#4a2612" stroke-width="2" fill="none" stroke-linecap="round"/>'
            . '<path d="M70 34c6-7 15-5 18 0-7 3-11 5-18 0z" fill="#43a047"/>'
            . '<path d="M20 58h80c0 23-18 40-40 40S20 81 20 58z" fill="#8a1538"/>'
            . '<path d="M20 58h80" stroke="#6d0f2b" stroke-width="4" stroke-linecap="round"/>'
            . '<path d="M32 70c6 12 16 18 28 18" stroke="#fff" stroke-width="3.5" stroke-linecap="round" fill="none" opacity=".22"/>'
            . '<path d="M44 76h32" stroke="#f5b301" stroke-width="3" stroke-linecap="round" opacity=".8"/>',
        'noodles' => '<ellipse cx="60" cy="104" rx="36" ry="5" fill="#000" opacity=".08"/>'
            . '<path d="M80 14 60 58M92 18 68 59" stroke="#8a4b2a" stroke-width="4" stroke-linecap="round"/>'
            . '<path d="M24 60c4-13 19-22 36-22s32 9 36 22z" fill="#f3c74a"/>'
            . '<path d="M32 56c4-6 8 6 12 0s8 6 12 0 8 6 12 0 8 6 12 0 6 4 8 0" stroke="#d9a21b" stroke-width="2.5" fill="none" stroke-linecap="round"/>'
            . '<path d="M40 48c4-6 8 6 12 0s8 6 12 0 8 6 12 0" stroke="#d9a21b" stroke-width="2.5" fill="none" stroke-linecap="round"/>'
            . '<circle cx="46" cy="44" r="7" fill="#fff"/><circle cx="46" cy="44" r="3.6" fill="#f7a400"/>'
            . '<path d="M68 42h.01M74 48h.01M58 40h.01M80 52h.01" stroke="#43a047" stroke-width="4" stroke-linecap="round"/>'
            . '<rect x="62" y="44" width="10" height="7" rx="2" fill="#e8655a" transform="rotate(-10 67 47)"/>'
            . '<path d="M20 60h80c0 22-18 38-40 38S20 82 20 60z" fill="#2f6fb3"/>'
            . '<path d="M20 60h80" stroke="#255a94" stroke-width="4" stroke-linecap="round"/>'
            . '<path d="M30 74c2 4 4 6 7 8M83 82c3-2 5-5 7-8" stroke="#fff" stroke-width="3" stroke-linecap="round" opacity=".35"/>'
            . '<path d="M50 76l4 4 4-4 4 4 4-4 4 4" stroke="#fff" stroke-width="2.5" fill="none" stroke-linecap="round" stroke-linejoin="round" opacity=".7"/>',
        'snacks' => '<ellipse cx="60" cy="104" rx="38" ry="5" fill="#000" opacity=".08"/>'
            . '<path d="M22 92 60 26l38 66z" fill="#f2c27b"/>'
            . '<path d="M29 88 60 34l31 54z" fill="#fff3d6"/>'
            . '<path d="M36 70c5-4 9 4 14 0s9 4 14 0 9 4 14 0 5 3 6 0" stroke="#4cae4f" stroke-width="6" fill="none" stroke-linecap="round"/>'
            . '<path d="M42 60h36" stroke="#f7c531" stroke-width="6" stroke-linecap="round"/>'
            . '<path d="M32 80h56" stroke="#e8655a" stroke-width="7" stroke-linecap="round"/>'
            . '<path d="M22 92 60 26l38 66z" fill="none" stroke="#d99b4c" stroke-width="6" stroke-linejoin="round"/>'
            . '<path d="M52 44h.01M64 50h.01M56 54h.01" stroke="#e9d3a9" stroke-width="3" stroke-linecap="round"/>',
        'drinks' => '<ellipse cx="60" cy="108" rx="26" ry="4" fill="#000" opacity=".08"/>'
            . '<path d="M64 32 74 8" stroke="#f5b301" stroke-width="6" stroke-linecap="round"/>'
            . '<path d="M64 32 74 8" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-dasharray="3 5" opacity=".8"/>'
            . '<path d="M36 38h48l-5.5 60a6 6 0 0 1-6 5.5H47.5a6 6 0 0 1-6-5.5z" fill="#fff" opacity=".95"/>'
            . '<path d="M38.4 54h43.2l-4 44a5 5 0 0 1-5 4.5H47.4a5 5 0 0 1-5-4.5z" fill="#8b5a3c"/>'
            . '<path d="M39 62c11 7 28-6 41 2l-.7 8c-13-7-29 6-40-1z" fill="#d9b48f"/>'
            . '<rect x="46" y="46" width="12" height="12" rx="2.5" fill="#eaf4ff" opacity=".9" transform="rotate(-12 52 52)"/>'
            . '<rect x="61" y="44" width="12" height="12" rx="2.5" fill="#eaf4ff" opacity=".85" transform="rotate(14 67 50)"/>'
            . '<rect x="32" y="30" width="56" height="10" rx="5" fill="#8a1538"/>'
            . '<path d="M46 80v14" stroke="#fff" stroke-width="3" stroke-linecap="round" opacity=".25"/>',
        'desserts' => '<ellipse cx="60" cy="108" rx="26" ry="4" fill="#000" opacity=".08"/>'
            . '<path d="M86 10 72 40" stroke="#c9ced8" stroke-width="3.5" stroke-linecap="round"/>'
            . '<path d="M32 34c4-15 52-15 56 0z" fill="#eef3fb"/>'
            . '<path d="M36 34h48l-6.2 64a6 6 0 0 1-6 5.4H48.2a6 6 0 0 1-6-5.4z" fill="#fff" opacity=".9"/>'
            . '<path d="M37 44h46l-1.5 16H38.5z" fill="#eef3fb"/>'
            . '<path d="M38.5 60h43l-1.8 20H40.3z" fill="#8e5bb5"/>'
            . '<path d="M40.3 80h39.4l-1.6 17.5a5 5 0 0 1-5 4.5H46.9a5 5 0 0 1-5-4.5z" fill="#b0413e"/>'
            . '<path d="M46 88h.01M56 92h.01M66 87h.01M72 94h.01" stroke="#7e2724" stroke-width="4" stroke-linecap="round"/>'
            . '<path d="M44 68h.01M60 72h.01M72 66h.01" stroke="#f5b301" stroke-width="4" stroke-linecap="round"/>'
            . '<rect x="44" y="18" width="22" height="13" rx="3.5" fill="#f6c343"/><rect x="44" y="18" width="22" height="5" rx="2.5" fill="#c97a1e"/>'
            . '<circle cx="72" cy="27" r="8" fill="#8e5bb5"/><circle cx="69.5" cy="24.5" r="2" fill="#b48ad6"/>',
        default => '<circle cx="60" cy="62" r="40" fill="#fff"/><circle cx="60" cy="62" r="30" fill="#f3f3f6"/>'
            . '<path d="M22 30v20M17 30v12a5 5 0 0 0 10 0V30M22 50v50" stroke="#9a9caa" stroke-width="4" stroke-linecap="round" fill="none"/>'
            . '<path d="M100 30c-5 4-7 10-7 18h7v52" stroke="#9a9caa" stroke-width="4" stroke-linecap="round" fill="none"/>',
    };
    return '<svg class="' . e($class) . '" viewBox="0 0 120 120" aria-hidden="true" focusable="false">' . $svg . '</svg>';
}

/** Menu photo when the file exists, else the category illustration. */
function item_visual(?string $path, string $category, string $name): string
{
    $src = photo_url($path);
    if ($src !== null) {
        return '<img class="photo" src="' . e($src) . '" alt="' . e($name) . '" loading="lazy">';
    }
    return food_art($category);
}

/** Back-compat for pages that still call item_image(). */
function item_image(?string $path, string $category, string $name): string
{
    return '<div class="menu-thumb tint-' . cat_slug($category) . '">' . item_visual($path, $category, $name) . '</div>';
}

function brand_mark(): string
{
    return '<span class="brand-mark" aria-hidden="true">' . icon('logo') . '</span>';
}

/** The logo link, plus a small "Demo" chip beside it when the public demo is on. */
function brand_with_demo(string $brandLink): string
{
    if (!is_demo()) {
        return $brandLink;
    }
    $reset = $GLOBALS['CONFIG']['app']['demo_reset_at'] ?? '3:00 AM';
    return '<span class="brand-wrap">' . $brandLink
        . '<details class="demo-chip"><summary title="About this demo">Demo</summary>'
        . '<div class="demo-chip__panel" role="note"><strong>Demo of a school project.</strong> '
        . 'No real food, orders or payments. Everything resets every night at ' . e($reset)
        . ', so don&#39;t enter a real password or personal details.</div></details></span>';
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $first = mb_substr($parts[0] ?? '', 0, 1);
    $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';
    return mb_strtoupper($first . $last);
}

// ---------------------------------------------------------------- stall summaries

/**
 * Per-stall facts for the cards: categories (most items first), lowest price,
 * main category. Read from vw_vendor_menu (shown items only).
 */
function stall_summaries(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $rows = db_rows(
        'SELECT vendor_id, category_name, COUNT(*) AS n, MIN(price) AS min_price
           FROM vw_vendor_menu WHERE is_available
          GROUP BY vendor_id, category_name
          ORDER BY vendor_id, n DESC, category_name'
    );
    $out = [];
    foreach ($rows as $r) {
        $v = (int) $r['vendor_id'];
        $out[$v]['cats'][] = $r['category_name'];
        $out[$v]['min'] = min($out[$v]['min'] ?? PHP_FLOAT_MAX, (float) $r['min_price']);
    }
    foreach (db_rows('SELECT vendor_id, image_path FROM vw_vendor_menu WHERE is_available AND image_path IS NOT NULL ORDER BY vendor_id, item_id') as $r) {
        $v = (int) $r['vendor_id'];
        if (isset($out[$v]) && !isset($out[$v]['photo']) && photo_url($r['image_path'])) {
            $out[$v]['photo'] = photo_url($r['image_path']);
        }
    }
    foreach ($out as &$s) {
        $s['main'] = $s['cats'][0];
        $s['second'] = $s['cats'][1] ?? $s['cats'][0];
    }
    return $cache = $out;
}

/**
 * Public URL of a menu photo, or null when there is none. The views give
 * either a file in the photo library (uploads/menu/...) or, for a photo the
 * stall uploaded, "photo.php?item=ID&v=TIME" (served from the database).
 */
function photo_url(?string $path): ?string
{
    if (!$path) {
        return null;
    }
    if (preg_match('/^photo\.php\?item=(\d+)&v=(\d+)$/', $path, $m)) {
        return url('/photo.php', ['item' => $m[1], 'v' => $m[2]]);
    }
    return (!str_contains($path, '..') && is_file(PUBLIC_DIR . '/' . $path)) ? url($path) : null;
}

/**
 * URL of a stall's GCash QR code (gcash_qr.php). The upload time goes in the
 * URL, so a new QR gets a new address. With $download the browser saves it.
 */
function gcash_qr_url(int $vendorId, ?string $uploadedAt, bool $download = false): ?string
{
    if (!$uploadedAt) {
        return null;
    }
    $q = ['stall' => $vendorId, 'v' => (string) strtotime($uploadedAt)];
    if ($download) {
        $q['download'] = '1';
    }
    return url('/gcash_qr.php', $q);
}

/**
 * Read an uploaded image, checked to be a real JPG, PNG or WebP by its
 * content (not its name) and at most $maxBytes. $what names it in messages
 * ("photo", "QR code"). Returns [mime type, base64 data] for a procedure.
 */
function read_image_upload(string $field, int $maxBytes, string $what): array
{
    $mb = (int) round($maxBytes / 1048576);
    $f = $_FILES[$field] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        throw new UserError("Choose a {$what} image to upload.");
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        throw new UserError("The {$what} could not be uploaded. Try a smaller image (up to {$mb} MB).");
    }
    if ($f['size'] > $maxBytes) {
        throw new UserError("The {$what} is too large (up to {$mb} MB).");
    }
    $info = @getimagesize($f['tmp_name']);
    $mime = match ($info[2] ?? null) {
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG  => 'image/png',
        IMAGETYPE_WEBP => 'image/webp',
        default        => null,
    };
    if ($mime === null) {
        throw new UserError("The {$what} must be a JPG, PNG or WebP image.");
    }
    $bytes = file_get_contents($f['tmp_name']);
    if ($bytes === false) {
        throw new UserError("The {$what} could not be read.");
    }
    return [$mime, base64_encode($bytes)];
}

/** The food photo library: file name => URL path, for the stall's picture picker. */
function photo_library(): array
{
    $out = [];
    foreach (glob(PUBLIC_DIR . '/uploads/menu/*') ?: [] as $file) {
        $name = basename($file);
        if (preg_match('/^[a-z0-9-]{1,60}\.(jpg|png|webp)$/', $name)) {
            $out['uploads/menu/' . $name] = ucwords(str_replace('-', ' ', pathinfo($name, PATHINFO_FILENAME)));
        }
    }
    return $out;
}

/** item_id => image_path for every menu item (one query per request). */
function menu_photos(): array
{
    static $map = null;
    return $map ??= array_column(db_rows('SELECT item_id, image_path FROM vw_vendor_menu WHERE image_path IS NOT NULL'), 'image_path', 'item_id');
}

function stall_summary(int $vendorId): array
{
    return stall_summaries()[$vendorId] ?? ['cats' => [], 'min' => 0, 'main' => 'Other', 'second' => 'Other', 'photo' => null];
}

/** "Open · until 7:00 PM", "Opens 7:00 AM", "Closed today". */
function open_label(array $s): string
{
    if (!empty($s['paused_until'])) {
        return 'Busy · orders resume ' . fmt_time($s['paused_until']);
    }
    if ($s['is_open_now']) {
        return ($s['opens_at'] === '00:00:00' && $s['closes_at'] >= '23:59:00') ? 'Open 24 hours' : 'Open until ' . fmt_time(date('Y-m-d ') . $s['closes_at']);
    }
    if (!$s['is_open']) {
        return 'Closed today';
    }
    return date('H:i:s') < $s['opens_at'] ? 'Opens ' . fmt_time(date('Y-m-d ') . $s['opens_at']) : 'Closed for today';
}

/** Earliest pickup time today, or null. */
function earliest_pickup(array $s): ?string
{
    if (!$s['is_open_now']) {
        return null;
    }
    $slots = pickup_slots($s);
    return $slots ? fmt_time($slots[0]) : null;
}

/** Stall card used on the home page. */
function stall_card(array $s): string
{
    $sum = stall_summary((int) $s['vendor_id']);
    $open = (bool) $s['is_open_now'];
    $pickup = earliest_pickup($s);
    $html = '<a class="stall-card' . ($open ? '' : ' closed') . '" href="' . e(url('/stall.php', ['id' => $s['vendor_id']])) . '">'
        . '<div class="stall-cover tint-' . cat_slug($sum['main']) . (!empty($sum['photo']) ? ' has-photo' : '') . '">'
        . '<span class="pill' . ($open ? '' : ' off') . '"><span class="dot"></span>' . e(open_label($s)) . '</span>'
        . (!empty($sum['photo']) ? '<img class="cover-photo" src="' . e($sum['photo']) . '" alt="" loading="lazy">' : food_art($sum['second'], 'art-2') . food_art($sum['main']))
        . '<span class="loc">' . icon('pin') . e($s['location']) . '</span>'
        . '</div><div class="stall-info"><h3>' . e($s['stall_name']) . '</h3>'
        . '<div class="meta"><span>' . e(implode(', ', array_slice($sum['cats'], 0, 2)) ?: 'Menu coming soon') . '</span>'
        . ($sum['min'] ? '<span>From ' . e(peso($sum['min'])) . '</span>' : '') . '</div>'
        . '<div class="meta">'
        . ($pickup ? '<span class="ok">' . icon('clock') . 'Pickup from ' . e($pickup) . '</span>' : '<span>' . icon('clock') . e(fmt_hours($s['opens_at'], $s['closes_at'])) . '</span>')
        . '<span>' . (int) $s['items_on_menu'] . ' items</span></div>'
        . '</div></a>';
    return $html;
}

/** Flash message with an icon. */
function flash_html(string $type, string $message): string
{
    $ic = ['success' => 'check', 'error' => 'alert', 'info' => 'info'][$type] ?? 'info';
    return '<div class="flash flash-' . e($type) . '" role="' . ($type === 'error' ? 'alert' : 'status') . '">' . icon($ic) . '<div>' . e($message) . '</div></div>';
}

/** Ordered list of tracker steps for an order status (index reached, or false). */
function order_steps(): array
{
    return ['Pending' => ['Order placed', 'receipt'], 'Preparing' => ['Preparing', 'chef'], 'Ready' => ['Ready', 'bell'], 'Completed' => ['Picked up', 'check']];
}

/**
 * Plain-language status for an order: [headline, explanation, icon].
 * $o needs order_id, order_status, method, payment_status, gcash_ref_no.
 */
function order_headline(array $o): array
{
    $id = (int) $o['order_id'];
    $gcashDue = $o['method'] === 'gcash' && $o['payment_status'] === 'Pending';
    return match ($o['order_status']) {
        'Pending' => $gcashDue && empty($o['gcash_ref_no'])
            ? ["Pay with GCash to confirm order #{$id}", 'The stall starts cooking once your payment is confirmed.', 'wallet']
            : ($gcashDue
                ? ['Checking your GCash payment', 'The stall is confirming your payment. This page updates by itself.', 'refresh']
                : ["Order #{$id} sent to the stall", 'The stall will start preparing it soon.', 'receipt']),
        'Preparing' => ['Your food is being prepared', 'We will let you know here as soon as it is ready.', 'chef'],
        'Ready'     => ["Order #{$id} is ready for pickup!", $o['method'] === 'cash' && $o['payment_status'] !== 'Paid' ? 'Head to the stall and pay in cash when you collect.' : 'Head to the stall and show your order number.', 'bell'],
        'Completed' => ['Picked up. Enjoy your meal!', 'Thanks for ordering ahead.', 'check'],
        'Cancelled' => ["Order #{$id} was cancelled", '', 'x'],
        'Unclaimed' => ["Order #{$id} was not picked up", 'It was marked Unclaimed by the stall.', 'alert'],
        default     => ["Order #{$id}", '', 'receipt'],
    };
}

/** Index of the status on the 4-step tracker, or -1 when the order left the normal flow. */
function order_step_index(string $status): int
{
    $i = array_search($status, array_keys(order_steps()), true);
    return $i === false ? -1 : (int) $i;
}

/** Dish card (home page rails and search results). */
function dish_card(array $d, ?int $rank, bool $canAdd, string $back): string
{
    $href = e(url('/stall.php', ['id' => $d['vendor_id']])) . '#item-' . (int) $d['item_id'];
    $orderable = (bool) $d['is_orderable'];
    $html = '<div class="dish' . ($orderable ? '' : ' off') . '"><div class="dish-media">'
        . '<a class="dish-img tint-' . cat_slug($d['category_name']) . '" href="' . $href . '" tabindex="-1" aria-hidden="true">'
        . ($rank ? '<span class="rank">' . icon('flame') . '#' . $rank . ' on campus</span>' : '')
        . item_visual($d['image_path'] ?? null, $d['category_name'], $d['item_name']) . '</a>';
    if ($orderable && $canAdd) {
        $html .= add_button((int) $d['item_id'], $d['item_name'], $back);
    }
    $left = (int) $d['servings_left'];
    $html .= '</div><a class="dish-text" href="' . $href . '">'
        . '<div class="dish-name"><span>' . e($d['item_name']) . '</span><span class="price">' . e(peso($d['price'])) . '</span></div>'
        . '<div class="dish-sub">' . e($d['stall_name']) . ' · '
        . ($orderable ? ($left <= 5 ? 'Only ' . $left . ' left' : $left . ' left today') : ($left === 0 ? 'Sold out today' : 'Stall closed now'))
        . '</div></a></div>';
    return $html;
}

/** The round + button that adds one serving to the cart. */
function add_button(int $itemId, string $name, string $back): string
{
    return '<form class="add-pos" method="post" action="' . e(url('/cart.php')) . '">' . csrf_field()
        . '<input type="hidden" name="action" value="add"><input type="hidden" name="item_id" value="' . $itemId . '">'
        . '<input type="hidden" name="back" value="' . e($back) . '">'
        . '<button class="add-btn" type="submit" title="Add ' . e($name) . '" aria-label="Add ' . e($name) . ' to cart">' . icon('plus') . '</button></form>';
}

/** Local path + query of the current request, for "back" redirects. */
function here(array $extra = []): string
{
    $q = array_merge(array_intersect_key($_GET, array_flip(['id', 'q', 'cat'])), $extra);
    $q = array_filter($q, fn ($v) => is_string($v) || is_int($v));
    return current_path() . ($q ? '?' . http_build_query($q) : '');
}

/** One cart line with a − / + stepper (posts to cart.php and comes back to $back). */
function cart_line(array $l, string $category, string $back, bool $removeLink = false): string
{
    $id = (int) $l['item_id'];
    $qty = (int) $l['quantity'];
    $f = fn (string $action, int $q, string $ic, string $label, bool $disabled = false) =>
        '<form method="post" action="' . e(url('/cart.php')) . '">' . csrf_field()
        . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="item_id" value="' . $id . '">'
        . '<input type="hidden" name="qty" value="' . $q . '"><input type="hidden" name="back" value="' . e($back) . '">'
        . '<button type="submit" aria-label="' . e($label) . '"' . ($disabled ? ' disabled' : '') . '>' . icon($ic) . '</button></form>';
    return '<div class="line">'
        . '<div class="line-thumb tint-' . cat_slug($category) . '">' . item_visual(menu_photos()[$id] ?? null, $category, $l['item_name']) . '</div>'
        . '<div class="line-name">' . e($l['item_name'])
        . '<span class="small">' . e(peso($l['price'])) . ' each' . ((int) $l['in_stock'] ? '' : ' · <strong class="faint">not enough left</strong>') . '</span></div>'
        . '<div class="stepper">'
        . ($qty <= 1 ? $f('remove', 0, 'x', 'Remove ' . $l['item_name']) : $f('update', $qty - 1, 'minus', 'One less ' . $l['item_name']))
        . '<span class="q" aria-label="Quantity">' . $qty . '</span>'
        . $f('update', $qty + 1, 'plus', 'One more ' . $l['item_name'], $qty >= 10)
        . '</div><div class="price num">' . e(peso($l['line_total'])) . '</div></div>';
}

/** Category of each menu item, for thumbnails of cart lines. */
function item_categories(array $itemIds): array
{
    $itemIds = array_values(array_unique(array_map('intval', $itemIds)));
    if (!$itemIds) {
        return [];
    }
    $rows = db_rows('SELECT item_id, category_name FROM vw_vendor_menu WHERE item_id IN (' . implode(',', $itemIds) . ')');
    return array_column($rows, 'category_name', 'item_id');
}

/** Split-screen layout for log in / sign up. Call between page_header(.., ['shell' => 'auth']) and page_footer(). */
function auth_start(string $heading, string $sub): void
{
    $app = $GLOBALS['CONFIG']['app']['name'] ?? 'Campus Food';
    $brand = '<a class="brand" href="' . e(url('/index.php')) . '">' . brand_mark()
        . '<span class="brand-text"><span class="brand-name">' . e($app) . '</span><span class="brand-sub">PUP campus pickup</span></span></a>';
    $brand = brand_with_demo($brand);
    echo '<section class="auth-art"><div>' . $brand . '</div><div>'
        . '<div class="auth-food" aria-hidden="true"><span class="bubble">' . food_art('Silog Meals', '') . '</span><span class="bubble">'
        . food_art('Drinks', '') . '</span><span class="bubble">' . food_art('Noodles & Pasta', '') . '</span></div>'
        . '<h2 class="mt-lg">Your campus food, ready when you are.</h2>'
        . '<p>Order from the stalls on campus between classes and pick up without the queue.</p>'
        . '<ul class="auth-points">'
        . '<li>' . icon('clock') . 'Choose a pickup time today</li>'
        . '<li>' . icon('wallet') . 'Pay with GCash or cash at pickup</li>'
        . '<li>' . icon('bell') . 'See live when your order is ready</li>'
        . '</ul></div><div class="small">© ' . date('Y') . ' ' . e($app) . ' · Polytechnic University of the Philippines</div></section>';
    echo '<section class="auth-form"><div class="auth-box">'
        . '<div class="auth-mobile-brand">' . $brand . '</div>'
        . '<a class="auth-home" href="' . e(url('/index.php')) . '">' . icon('left', 'icon-sm') . 'Back to stalls</a>'
        . '<h1>' . e($heading) . '</h1><p class="sub">' . e($sub) . '</p>';
    foreach ($GLOBALS['UI']['flashes'] ?? [] as $f) {
        echo flash_html($f['type'], $f['message']);
    }
}

function auth_end(): void
{
    echo '</div></section>';
}
