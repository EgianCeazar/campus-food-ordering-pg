<?php
declare(strict_types=1);

// ---------------------------------------------------------------- output

/** Escape for HTML. Use on EVERY value printed into a page. */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function peso(mixed $amount): string
{
    return '₱' . number_format((float) $amount, 2);
}

function fmt_time(?string $datetime): string
{
    return $datetime ? date('g:i A', strtotime($datetime)) : '';
}

function fmt_datetime(?string $datetime): string
{
    if (!$datetime) {
        return '';
    }
    $ts = strtotime($datetime);
    return date('Y-m-d') === date('Y-m-d', $ts) ? 'Today ' . date('g:i A', $ts) : date('M j, g:i A', $ts);
}

function fmt_hours(string $opens, string $closes): string
{
    if ($opens === '00:00:00' && $closes >= '23:59:00') {
        return 'Open 24 hours';
    }
    return date('g:i A', strtotime($opens)) . ' – ' . date('g:i A', strtotime($closes));
}

// ---------------------------------------------------------------- URLs

/**
 * Base path of the public/ folder as seen by the browser, so the site works at
 * http://localhost:8000/ and at http://localhost/campus_food/public/ alike.
 */
function base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $script = str_replace('\\', '/', (string) realpath($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $public = str_replace('\\', '/', (string) realpath(PUBLIC_DIR));
    $relative = str_starts_with($script, $public) ? substr($script, strlen($public)) : '';
    $name = $_SERVER['SCRIPT_NAME'] ?? '';
    $base = ($relative !== '' && str_ends_with($name, $relative)) ? substr($name, 0, -strlen($relative)) : '';
    return rtrim($base, '/');
}

function url(string $path = '/', array $query = []): string
{
    $u = base_path() . '/' . ltrim($path, '/');
    return $query ? $u . '?' . http_build_query($query) : $u;
}

/** URL of a file in public/, with ?v=<last modified> so browsers fetch it again after each change. */
function asset_url(string $path): string
{
    $file = dirname(__DIR__) . '/public/' . ltrim($path, '/');
    $v = is_file($file) ? (string) filemtime($file) : '';
    return $v === '' ? url($path) : url($path, ['v' => $v]);
}

function redirect(string $path, array $query = []): never
{
    header('Location: ' . url($path, $query));
    exit;
}

function is_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

function current_path(): string
{
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    return substr($script, strlen(base_path())) ?: '/';
}

// ---------------------------------------------------------------- input

function post_str(string $key, int $max = 255): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}

function post_int(string $key): ?int
{
    $v = filter_var($_POST[$key] ?? null, FILTER_VALIDATE_INT);
    return $v === false ? null : $v;
}

function get_int(string $key): ?int
{
    $v = filter_var($_GET[$key] ?? null, FILTER_VALIDATE_INT);
    return $v === false ? null : $v;
}

// ---------------------------------------------------------------- flash messages

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

// ---------------------------------------------------------------- CSRF

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        http_response_code(400);
        exit('Your session expired. Please go back, reload the page and try again.');
    }
}

// ---------------------------------------------------------------- run a form action

/**
 * Run a POST action, flash its result and redirect (Post/Redirect/Get).
 * Business-rule errors from the database are shown to the user as they are.
 */
function handle(callable $action, string $back, array $query = []): never
{
    try {
        $msg = $action();
        if (is_string($msg) && $msg !== '') {
            flash('success', $msg);
        }
    } catch (UserError $e) {
        flash('error', $e->getMessage());
    }
    redirect($back, $query);
}

// ---------------------------------------------------------------- display helpers

function status_badge(string $status): string
{
    $cls = strtolower($status);
    return '<span class="badge badge-' . e($cls) . '">' . e($status) . '</span>';
}

function payment_badge(string $method, string $status): string
{
    $label = ($method === 'gcash' ? 'GCash' : 'Cash') . ' · ' . $status;
    return '<span class="badge pay-' . e(strtolower($status)) . '">' . e($label) . '</span>';
}

function category_icon(string $category): string
{
    return match ($category) {
        'Silog Meals'     => '🍳',
        'Rice Meals'      => '🍛',
        'Noodles & Pasta' => '🍜',
        'Snacks'          => '🥪',
        'Drinks'          => '🥤',
        'Desserts'        => '🍧',
        default           => '🍽️',
    };
}

/**
 * Pickup slots for today: every 10 minutes from (now + the stall's prep
 * time, rounded up) until the stall closes, leaving out slots that already
 * have as many orders as the stall accepts. Takes a vw_stalls row.
 * The database checks the same rules again at checkout.
 */
function pickup_slots(array $stall): array
{
    $prep = (int) ($stall['prep_minutes'] ?? 10);
    $start = time() + ($prep + 1) * 60;
    $start = (int) (ceil($start / 600) * 600);
    $end = strtotime(date('Y-m-d') . ' ' . $stall['closes_at']);
    $full = [];
    if (!empty($stall['slot_capacity'])) {
        foreach (db_rows('SELECT slot_start, orders FROM vw_pickup_slot_load WHERE vendor_id = ?', [(int) $stall['vendor_id']]) as $r) {
            if ((int) $r['orders'] >= (int) $stall['slot_capacity']) {
                $full[date('Y-m-d H:i:00', strtotime($r['slot_start']))] = true;
            }
        }
    }
    $slots = [];
    for ($t = $start; $t <= $end && date('Y-m-d', $t) === date('Y-m-d'); $t += 600) {
        $slot = date('Y-m-d H:i:00', $t);
        if (!isset($full[$slot])) {
            $slots[] = $slot;
        }
    }
    return $slots;
}

// ---------------------------------------------------------------- layout

function page_header(string $title, array $opts = []): void
{
    $user = current_user();
    $flashes = take_flashes();
    require APP_DIR . '/views/header.php';
}

function page_footer(): void
{
    require APP_DIR . '/views/footer.php';
}

function not_found(string $message = 'Page not found.'): never
{
    http_response_code(404);
    page_header('Not found');
    echo '<section class="empty"><div class="empty-art tint-other">' . food_art('Other') . '</div><h1>Not found</h1><p>' . e($message) . '</p><p><a class="btn" href="' . e(url('/')) . '">Back to home</a></p></section>';
    page_footer();
    exit;
}

// ---------------------------------------------------------------- public demo

/** True when config.php has 'demo' => true (see docs/DEPLOY.md). */
function is_demo(): bool
{
    return !empty($GLOBALS['CONFIG']['app']['demo']);
}

/**
 * Sample accounts shown on the login page in demo mode (from campus_food.sql):
 * [group, label, name, email]. Every stall owner is listed.
 */
function demo_accounts(): array
{
    return [
        ['customer', 'Customer', 'Ana Reyes', 'ana.reyes@email.com'],
        ['customer', 'Customer, cash suspended', 'Juan Dela Cruz', 'juan.delacruz@email.com'],
        ['vendor', 'Night Owl 24/7 Kiosk · open all day', 'Marco Garcia', 'marco.garcia@email.com'],
        ['vendor', 'Kuya Ben\'s Silogan', 'Benjamin Cruz', 'ben.cruz@email.com'],
        ['vendor', 'Lola Nena\'s Lutong Bahay', 'Nena Villanueva', 'nena.villanueva@email.com'],
        ['vendor', 'Mang Tonyo\'s Pancitan', 'Antonio Ramos', 'tonyo.ramos@email.com'],
        ['vendor', 'Sip & Snack Kiosk', 'Carla Mendoza', 'carla.mendoza@email.com'],
        ['vendor', 'Halo-Halo Corner', 'Rosario Bautista', 'rosario.bautista@email.com'],
        ['admin', 'Cafeteria admin', 'Elena Navarro', 'admin.elena@email.com'],
    ];
}
const DEMO_PASSWORD = 'Campus@2026';
