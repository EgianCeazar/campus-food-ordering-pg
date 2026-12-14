<?php
require __DIR__ . '/../../app/bootstrap.php';
require APP_DIR . '/vendor.php';
[$me, $stall] = require_vendor();

if (is_post()) {
    handle(function () use ($stall) {
        if (post_str('action', 20) === 'toggle_open') {
            $open = post_int('open') === 1 ? 1 : 0;
            db_call('sp_set_stall_open', [(int) $stall['vendor_id'], user_id(), $open]);
            return $open ? 'Your stall is open for orders.' : 'Your stall is closed. Customers cannot place new orders.';
        }
        return run_order_action(post_str('action', 20), post_int('order_id') ?? 0);
    }, '/vendor/index.php');
}

$queue = db_rows('SELECT * FROM vw_vendor_order_queue WHERE vendor_id = ? ORDER BY pickup_time, order_id', [(int) $stall['vendor_id']]);
$cols = ['Pending' => [], 'Preparing' => [], 'Ready' => []];
foreach ($queue as $o) {
    $cols[$o['order_status']][] = $o;
}
$today = db_row('SELECT completed_orders, total_sales, gcash_sales, cash_sales FROM vw_report_stall_revenue WHERE vendor_id = ? AND sales_date = CURRENT_DATE', [(int) $stall['vendor_id']]);

page_header('Order queue', ['poll' => '/api/status.php?scope=vendor', 'poll_every' => 8]);
?>
<div class="page-head">
  <div>
    <h1>Order queue</h1>
    <p><?= e(date('l, F j')) ?> · <?= e(fmt_hours($stall['opens_at'], $stall['closes_at'])) ?> · updates by itself</p>
  </div>
  <form method="post" class="store-switch"<?= $stall['is_open'] ? ' data-confirm="Close the stall for new orders?"' : '' ?>>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="toggle_open">
    <?php if ($stall['is_open']): ?>
      <span class="state<?= $stall['is_open_now'] ? '' : ' off' ?>"><span class="dot"></span><?= $stall['is_open_now'] ? 'Taking orders' : 'Outside opening hours' ?></span>
      <input type="hidden" name="open" value="0">
      <button class="btn btn-danger btn-small" type="submit"><?= icon('power', 'icon-sm') ?>Close stall</button>
    <?php else: ?>
      <span class="state off"><span class="dot"></span>Closed</span>
      <input type="hidden" name="open" value="1">
      <button class="btn btn-green btn-small" type="submit"><?= icon('power', 'icon-sm') ?>Open stall</button>
    <?php endif; ?>
  </form>
</div>

<div class="grid grid-stats">
  <div class="stat s-amber"><div class="stat-label"><?= icon('receipt') ?>New &amp; waiting</div><div class="stat-value"><?= count($cols['Pending']) ?></div></div>
  <div class="stat s-blue"><div class="stat-label"><?= icon('chef') ?>Preparing</div><div class="stat-value"><?= count($cols['Preparing']) ?></div></div>
  <div class="stat s-green"><div class="stat-label"><?= icon('bell') ?>Ready for pickup</div><div class="stat-value"><?= count($cols['Ready']) ?></div></div>
  <div class="stat s-brand"><div class="stat-label"><?= icon('chart') ?>Sales today</div><div class="stat-value"><?= peso($today['total_sales'] ?? 0) ?></div><div class="small muted"><?= (int) ($today['completed_orders'] ?? 0) ?> completed orders</div></div>
</div>

<div class="queue mt">
  <?php foreach (['Pending' => 'New & awaiting payment', 'Preparing' => 'Preparing', 'Ready' => 'Ready for pickup'] as $key => $label): ?>
    <section class="queue-col q-<?= strtolower($key) ?>" aria-label="<?= e($label) ?>">
      <h2><?= e($label) ?> <span class="count"><?= count($cols[$key]) ?></span></h2>
      <?php if (!$cols[$key]): ?><div class="queue-empty">No orders here right now.</div><?php endif; ?>
      <?php foreach ($cols[$key] as $o) { render_ticket($o); } ?>
    </section>
  <?php endforeach; ?>
</div>
<?php page_footer();
