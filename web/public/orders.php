<?php
require __DIR__ . '/../app/bootstrap.php';
require_role('customer');

$show = ($_GET['show'] ?? '') === 'past' ? 'past' : 'active';
$activeSet = "('Pending','Preparing','Ready')";
$where = 'user_id = ? AND order_status ' . ($show === 'past' ? 'NOT ' : '') . 'IN ' . $activeSet;

$page = max(1, get_int('page') ?? 1);
$per = 15;
$total = (int) db_value("SELECT COUNT(*) FROM vw_customer_orders WHERE $where", [user_id()]);
$activeTotal = (int) db_value("SELECT COUNT(*) FROM vw_customer_orders WHERE user_id = ? AND order_status IN $activeSet", [user_id()]);
$orders = db_rows(
    "SELECT * FROM vw_customer_orders WHERE $where ORDER BY created_at DESC, order_id DESC LIMIT $per OFFSET " . (($page - 1) * $per),
    [user_id()]
);
$pages = max(1, (int) ceil($total / $per));
$stallCat = [];
foreach (db_rows('SELECT vendor_id, stall_name FROM vw_stalls') as $s) {
    $stallCat[$s['stall_name']] = stall_summary((int) $s['vendor_id'])['main'];
}

page_header('My orders', ['poll' => '/api/status.php?scope=customer', 'poll_every' => 15]);
?>
<div class="page-head"><h1>My orders</h1></div>

<nav class="tabs" aria-label="Order filter">
  <a href="<?= e(url('/orders.php')) ?>"<?= $show === 'active' ? ' class="active" aria-current="page"' : '' ?>>Active<?= $activeTotal ? " ($activeTotal)" : '' ?></a>
  <a href="<?= e(url('/orders.php', ['show' => 'past'])) ?>"<?= $show === 'past' ? ' class="active" aria-current="page"' : '' ?>>Past orders</a>
</nav>

<?php if (!$orders): ?>
  <section class="empty">
    <div class="empty-art tint-silog"><?= food_art('Silog Meals', '') ?></div>
    <h2><?= $show === 'active' ? 'No active orders' : 'No past orders yet' ?></h2>
    <p><?= $show === 'active' ? 'Orders you place show up here until you pick them up.' : 'Finished and cancelled orders will be listed here.' ?></p>
    <p><a class="btn btn-lg" href="<?= e(url('/index.php')) ?>">Order something</a></p>
  </section>
<?php else: ?>
  <div class="order-list">
    <?php foreach ($orders as $o): $c = $stallCat[$o['stall_name']] ?? 'Other'; [$headline] = order_headline($o); ?>
      <a class="order-row" href="<?= e(url('/order.php', ['id' => $o['order_id']])) ?>">
        <span class="thumb tint-<?= cat_slug($c) ?>"><?= food_art($c, '') ?></span>
        <span>
          <span class="title"><?= e($o['stall_name']) ?></span><br>
          <span class="sub">#<?= (int) $o['order_id'] ?> · <?= e(fmt_datetime($o['created_at'])) ?><?= $show === 'active' ? ' · pickup ' . e(fmt_time($o['pickup_time'])) : '' ?></span>
          <?php if ($show === 'active'): ?><br><span class="sub strong"><?= e($headline) ?></span><?php endif; ?>
        </span>
        <span class="badge-col"><?= status_badge($o['order_status']) ?></span>
        <span class="amt"><?= peso($o['total_amount']) ?><br><span class="tiny faint"><?= $o['method'] === 'gcash' ? 'GCash' : 'Cash' ?></span></span>
        <span class="go"><?= icon('right') ?></span>
      </a>
    <?php endforeach; ?>
  </div>
  <?php if ($pages > 1): ?>
    <nav class="pager" aria-label="Pages">
      <?php if ($page > 1): ?><a class="btn btn-secondary btn-small" href="<?= e(url('/orders.php', ['show' => $show, 'page' => $page - 1])) ?>"><?= icon('left', 'icon-sm') ?>Newer</a><?php endif; ?>
      <span class="muted small">Page <?= $page ?> of <?= $pages ?></span>
      <?php if ($page < $pages): ?><a class="btn btn-secondary btn-small" href="<?= e(url('/orders.php', ['show' => $show, 'page' => $page + 1])) ?>">Older<?= icon('right', 'icon-sm') ?></a><?php endif; ?>
    </nav>
  <?php endif; ?>
<?php endif; ?>
<?php page_footer();
