<?php
require __DIR__ . '/../../app/bootstrap.php';
require APP_DIR . '/vendor.php';
[$me, $stall] = require_vendor();

if (is_post()) {
    handle(function () use ($stall) {
        if (post_str('action', 20) === 'pause') {
            $min = post_int('minutes') ?? 0;
            db_call('sp_pause_stall', [(int) $stall['vendor_id'], user_id(), $min]);
            return $min > 0 ? "New orders are paused for {$min} minutes." : 'Your stall is taking new orders again.';
        }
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
<?php
$paused = !empty($stall['paused_until']);
[$stateCls, $stateText, $stateSub] = match (true) {
    !$stall['is_open']    => ['off', 'Closed', 'Customers cannot order. Open the stall when you are ready.'],
    $paused               => ['busy', 'Busy · new orders resume ' . fmt_time($stall['paused_until']), 'Orders already placed stay in your queue.'],
    !$stall['is_open_now'] => ['off', 'Outside opening hours', 'Ordering starts again at ' . fmt_time(date('Y-m-d ') . $stall['opens_at']) . '.'],
    default               => ['', 'Taking orders', 'Customers can order now.'],
};
?>
<div class="page-head">
  <div>
    <h1>Order queue</h1>
    <p><?= e(date('l, F j')) ?> · <?= e(fmt_hours($stall['opens_at'], $stall['closes_at'])) ?> · updates by itself</p>
  </div>
  <div class="page-actions">
    <button type="button" class="btn btn-secondary btn-small alerts-toggle" data-alerts-toggle aria-pressed="false" hidden><?= icon('bell', 'icon-sm') ?><span>Sound alerts</span></button>
  </div>
</div>

<section class="card status-bar" aria-label="Stall status">
  <div>
    <div class="big-status<?= $stateCls ? ' ' . $stateCls : '' ?>"><span class="dot"></span><?= e($stateText) ?></div>
    <div class="status-sub"><?= e($stateSub) ?></div>
  </div>
  <div class="page-actions">
    <?php if ($stall['is_open'] && $paused): ?>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="pause"><input type="hidden" name="minutes" value="0">
        <button class="btn btn-green btn-small" type="submit"><?= icon('bolt', 'icon-sm') ?>Take orders now</button>
      </form>
    <?php elseif ($stall['is_open']): ?>
      <details class="dropdown">
        <summary class="btn btn-secondary btn-small"><?= icon('clock', 'icon-sm') ?>Pause new orders<?= icon('down', 'icon-sm') ?></summary>
        <form method="post" class="dropdown-pop">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="pause">
          <div class="pop-note">Stop new orders for a while, then take them again by itself.</div>
          <?php foreach ([15 => '15 minutes', 30 => '30 minutes', 60 => '1 hour'] as $m => $txt): ?>
            <button type="submit" name="minutes" value="<?= $m ?>">For <?= e($txt) ?></button>
          <?php endforeach; ?>
        </form>
      </details>
    <?php endif; ?>
    <form method="post"<?= $stall['is_open'] ? ' data-confirm="Close the stall? Customers will not be able to order until you open it again."' : '' ?>>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="toggle_open">
      <?php if ($stall['is_open']): ?>
        <input type="hidden" name="open" value="0">
        <button class="btn btn-danger btn-small" type="submit"><?= icon('power', 'icon-sm') ?>Close stall</button>
      <?php else: ?>
        <input type="hidden" name="open" value="1">
        <button class="btn btn-green btn-small" type="submit"><?= icon('power', 'icon-sm') ?>Open stall</button>
      <?php endif; ?>
    </form>
  </div>
</section>

<div id="live-queue" data-live>
<div class="grid grid-stats">
  <div class="stat s-amber"><div class="stat-label"><?= icon('receipt') ?>New &amp; waiting</div><div class="stat-value"><?= count($cols['Pending']) ?></div></div>
  <div class="stat s-blue"><div class="stat-label"><?= icon('chef') ?>Preparing</div><div class="stat-value"><?= count($cols['Preparing']) ?></div></div>
  <div class="stat s-green"><div class="stat-label"><?= icon('bell') ?>Ready for pickup</div><div class="stat-value"><?= count($cols['Ready']) ?></div></div>
  <div class="stat s-brand"><div class="stat-label"><?= icon('chart') ?>Sales today</div><div class="stat-value"><?= peso($today['total_sales'] ?? 0) ?></div><div class="small muted"><?= (int) ($today['completed_orders'] ?? 0) ?> picked up</div></div>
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
</div>
<?php page_footer();
