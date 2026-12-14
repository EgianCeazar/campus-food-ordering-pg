<?php
/** @var string $title  @var ?array $user  @var array $flashes  @var array $opts */
$appName = $GLOBALS['CONFIG']['app']['name'] ?? 'Campus Food';
$path = current_path();
$role = $user['role'] ?? 'guest';
$shell = $opts['shell'] ?? (in_array($role, ['vendor', 'admin'], true) ? 'portal' : 'customer');
$cartCount = $role === 'customer' ? cart_count() : 0;
$GLOBALS['UI'] = ['shell' => $shell, 'role' => $role, 'cart' => $cartCount, 'path' => $path, 'flashes' => $flashes];
$q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 60) : '';

$classes = 'shell-' . $shell . ($role === 'customer' && $shell === 'customer' ? ' has-tabbar' : '');
$bodyAttrs = ' class="' . $classes . '"';
if (!empty($opts['poll'])) {
    $bodyAttrs .= ' data-poll-url="' . e(url($opts['poll'])) . '" data-poll-every="' . (int) ($opts['poll_every'] ?? 10) . '"';
}
$homeHref = url($user ? home_for($role) : '/index.php');
$brand = '<a class="brand" href="' . e($homeHref) . '">' . brand_mark()
    . '<span class="brand-text"><span class="brand-name">' . e($appName) . '</span><span class="brand-sub">'
    . ($role === 'vendor' ? 'Stall partner' : ($role === 'admin' ? 'Cafeteria office' : 'PUP campus pickup')) . '</span></span></a>';
$brand = brand_with_demo($brand);
$active = fn (string $href) => $path === $href ? ' class="active" aria-current="page"' : '';
$searchForm = function (string $cls) use ($q): string {
    return '<form class="' . $cls . '" method="get" action="' . e(url('/index.php')) . '" role="search">'
        . '<label class="sr-only" for="q-' . $cls . '">Search dishes and stalls</label>'
        . '<div class="input-icon">' . icon('search') . '<input type="search" id="q-' . $cls . '" name="q" value="' . e($q) . '" placeholder="Search silog, pancit, iced coffee…" autocomplete="off"></div></form>';
};
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#8a1538">
<meta name="description" content="Order ahead from PUP campus food stalls. Pick a pickup time, pay with GCash or cash, and skip the line.">
<title><?= e($title) ?> · <?= e($appName) ?></title>
<link rel="stylesheet" href="<?= e(asset_url('/assets/style.css')) ?>">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Crect width='24' height='24' rx='6' fill='%238a1538'/%3E%3Cpath d='M4.5 12.5h15a7.5 7.5 0 0 1-15 0z' fill='none' stroke='white' stroke-width='1.8' stroke-linejoin='round'/%3E%3C/svg%3E">
<script src="<?= e(asset_url('/assets/app.js')) ?>" defer></script>
</head>
<body<?= $bodyAttrs ?>>
<a class="skip" href="#main">Skip to content</a>
<?php if ($shell === 'portal'):
    if ($role === 'vendor') {
        $nav = [['/vendor/index.php', 'Order queue', 'list', 'Queue'], ['/vendor/history.php', 'Order history', 'history', 'History'], ['/vendor/menu.php', 'Menu & servings', 'utensils', 'Menu'], ['/vendor/sales.php', 'Sales', 'chart', 'Sales'], ['/vendor/settings.php', 'Stall settings', 'store', 'Settings']];
        $store = !empty($user['vendor_id']) ? db_row('SELECT stall_name, location, is_open, is_open_now, paused_until FROM vw_stalls WHERE vendor_id = ?', [$user['vendor_id']]) : null;
    } else {
        $nav = [['/admin/index.php', 'Dashboard', 'grid', 'Home'], ['/admin/orders.php', 'Live orders', 'bolt', 'Orders'], ['/admin/stalls.php', 'Stalls', 'store', 'Stalls'], ['/admin/customers.php', 'Customers', 'users', 'Customers'], ['/admin/audit.php', 'Audit log', 'history', 'Audit']];
        $store = null;
    }
    $tabs = $nav;   // the phone tab bar: the five main pages (Account sits in the top bar)
    $nav[] = ['/account.php', 'Account', 'user', 'Account'];
    $storeBadge = !$store ? '' : ($store['is_open_now'] ? '<span class="badge badge-open">Taking orders</span>'
        : (!empty($store['paused_until']) ? '<span class="badge badge-low">Busy until ' . e(fmt_time($store['paused_until'])) . '</span>'
        : '<span class="badge badge-closed">' . ($store['is_open'] ? 'Outside hours' : 'Closed') . '</span>'));
    $logout = '<form method="post" action="' . e(url('/logout.php')) . '">' . csrf_field()
        . '<button type="submit" class="btn btn-ghost btn-icon" title="Log out" aria-label="Log out">' . icon('logout') . '</button></form>';
?>
<div class="portal">
  <aside class="sidebar" aria-label="Sidebar">
    <?= $brand ?>
    <?php if ($store): ?>
      <div class="side-store">
        <strong><?= e($store['stall_name']) ?></strong>
        <span class="row small"><?= $storeBadge ?></span>
      </div>
    <?php endif; ?>
    <div class="side-label">Menu</div>
    <nav class="side-nav" aria-label="Main">
      <?php foreach ($nav as [$href, $label, $ic, $short]): ?>
        <a href="<?= e(url($href)) ?>"<?= $active($href) ?>><?= icon($ic) ?><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="side-foot">
      <span class="avatar"><?= e(initials($user['full_name'])) ?></span>
      <div class="who"><strong><?= e($user['full_name']) ?></strong><?= e(ucfirst($role)) ?></div>
      <?= $logout ?>
    </div>
  </aside>
  <div class="portal-main">
    <header class="portal-top">
      <div class="bar1"><?= $brand ?>
        <div class="top-right">
          <?php if ($store): ?><span class="top-status"><?= $storeBadge ?></span><?php endif; ?>
          <a href="<?= e(url('/account.php')) ?>" class="avatar" title="Account" aria-label="Account"><?= e(initials($user['full_name'])) ?></a>
          <?= $logout ?>
        </div>
      </div>
      <nav aria-label="Main">
        <?php foreach ($nav as [$href, $label]): ?><a href="<?= e(url($href)) ?>"<?= $active($href) ?>><?= e($label) ?></a><?php endforeach; ?>
      </nav>
    </header>
    <nav class="portal-tabbar" aria-label="Main (phone)">
      <?php foreach ($tabs as [$href, $label, $ic, $short]): ?>
        <a href="<?= e(url($href)) ?>"<?= $active($href) ?> aria-label="<?= e($label) ?>"><?= icon($ic) ?><?= e($short) ?></a>
      <?php endforeach; ?>
    </nav>
    <main id="main" class="portal-content">
<?php foreach ($flashes as $f) { echo flash_html($f['type'], $f['message']); } ?>
<?php elseif ($shell === 'auth'): ?>
<main id="main" class="auth">
<?php else: ?>
<header class="site-header">
  <div class="container header-row">
    <?= $brand ?>
    <?php if ($role !== 'guest' || $path === '/index.php'): ?><?= $searchForm('header-search') ?><?php endif; ?>
    <nav class="header-actions" aria-label="Main">
      <?php if ($role === 'guest'): ?>
        <a class="header-link hide-m" href="<?= e(url('/help.php')) ?>"<?= $active('/help.php') ?>>How it works</a>
        <a class="btn btn-ghost btn-small" href="<?= e(url('/login.php')) ?>">Log in</a>
        <a class="btn btn-small" href="<?= e(url('/register.php')) ?>">Sign up</a>
      <?php else: ?>
        <a class="header-link hide-m" href="<?= e(url('/orders.php')) ?>"<?= $active('/orders.php') ?>><?= icon('receipt') ?>Orders</a>
        <a class="header-link" href="<?= e(url('/cart.php')) ?>"<?= $active('/cart.php') ?> aria-label="Cart, <?= $cartCount ?> items">
          <?= icon('bag') ?><span class="hide-m">Cart</span><?php if ($cartCount): ?><span class="cart-count"><?= $cartCount ?></span><?php endif; ?>
        </a>
        <details class="menu">
          <summary aria-label="Account menu"><span class="avatar"><?= e(initials($user['full_name'])) ?></span></summary>
          <div class="menu-pop">
            <div class="menu-who"><strong><?= e($user['full_name']) ?></strong>Customer account</div>
            <a href="<?= e(url('/orders.php')) ?>"><?= icon('receipt') ?>My orders</a>
            <a href="<?= e(url('/account.php')) ?>"><?= icon('user') ?>Account &amp; security</a>
            <a href="<?= e(url('/help.php')) ?>"><?= icon('info') ?>Help &amp; ordering rules</a>
            <form method="post" action="<?= e(url('/logout.php')) ?>"><?= csrf_field() ?><button type="submit"><?= icon('logout') ?>Log out</button></form>
          </div>
        </details>
      <?php endif; ?>
    </nav>
  </div>
  <?php if (!empty($opts['mobile_search'])): ?><div class="container mobile-search"><?= $searchForm('m-search') ?></div><?php endif; ?>
</header>
<main id="main" class="page container">
<?php foreach ($flashes as $f) { echo flash_html($f['type'], $f['message']); } ?>
<?php endif; ?>
