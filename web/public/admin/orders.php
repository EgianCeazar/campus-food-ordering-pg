<?php
require __DIR__ . '/../../app/bootstrap.php';
require APP_DIR . '/vendor.php';
require_role('admin');

// Admins can step in on any stall's orders (e.g. cancel a stuck order).
if (is_post()) {
    handle(fn () => run_order_action(post_str('action', 20), post_int('order_id') ?? 0), '/admin/orders.php');
}

$queue = db_rows(
    'SELECT q.*, s.stall_name
       FROM vw_vendor_order_queue q
       JOIN vw_stalls s ON s.vendor_id = q.vendor_id
      ORDER BY q.pickup_time, q.order_id'
);
$cols = ['Pending' => [], 'Preparing' => [], 'Ready' => []];
foreach ($queue as $o) {
    $cols[$o['order_status']][] = $o;
}

page_header('Live orders', ['poll' => '/api/status.php?scope=admin', 'poll_every' => 10]);
?>
<div class="page-head">
  <h1>Live orders, all stalls</h1>
  <p>Admins can confirm, move or cancel any order. Every action is recorded in the audit log under your name.</p>
</div>
<div class="queue">
  <?php foreach (['Pending' => 'Pending', 'Preparing' => 'Preparing', 'Ready' => 'Ready for pickup'] as $key => $label): ?>
    <section class="queue-col q-<?= strtolower($key) ?>" aria-label="<?= e($label) ?>">
      <h2><?= e($label) ?> <span class="count"><?= count($cols[$key]) ?></span></h2>
      <?php if (!$cols[$key]): ?><div class="queue-empty">No orders here right now.</div><?php endif; ?>
      <?php foreach ($cols[$key] as $o) { render_ticket($o, true); } ?>
    </section>
  <?php endforeach; ?>
</div>
<?php page_footer();
