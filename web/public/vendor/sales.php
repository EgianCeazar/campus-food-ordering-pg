<?php
require __DIR__ . '/../../app/bootstrap.php';
require APP_DIR . '/vendor.php';
require APP_DIR . '/reports.php';
[$me, $stall] = require_vendor();
$vid = (int) $stall['vendor_id'];

$revenue = db_rows(
    'SELECT sales_date, completed_orders, gcash_sales, cash_sales, total_sales
       FROM vw_report_stall_revenue
      WHERE vendor_id = ? AND sales_date >= CURRENT_DATE - 13
      ORDER BY sales_date DESC',
    [$vid]
);

if (($_GET['export'] ?? '') === 'csv') {
    send_csv('sales_' . date('Ymd') . '.csv', ['sales_date', 'completed_orders', 'gcash_sales', 'cash_sales', 'total_sales'], $revenue);
}

$best = db_rows('SELECT item_name, servings_sold, revenue, rank_in_stall FROM vw_report_best_sellers WHERE vendor_id = ? ORDER BY rank_in_stall, item_name', [$vid]);
$noshow = db_row('SELECT * FROM vw_report_no_show_rate WHERE vendor_id = ?', [$vid]);
$sum14 = array_sum(array_column($revenue, 'total_sales'));

page_header('Sales');
?>
<div class="spread page-head">
  <div><h1>Sales</h1><p><?= e($stall['stall_name']) ?> · completed and paid orders only</p></div>
  <a class="btn btn-secondary" href="<?= e(url('/vendor/sales.php', ['export' => 'csv'])) ?>"><?= icon('download', 'icon-sm') ?>Download CSV</a>
</div>

<div class="grid grid-stats">
  <div class="stat s-brand"><div class="stat-label"><?= icon('chart') ?>Sales, last 14 days</div><div class="stat-value"><?= peso($sum14) ?></div></div>
  <div class="stat s-blue"><div class="stat-label"><?= icon('receipt') ?>Orders, last 14 days</div><div class="stat-value"><?= (int) array_sum(array_column($revenue, 'completed_orders')) ?></div></div>
  <div class="stat s-amber"><div class="stat-label"><?= icon('alert') ?>No-show rate</div><div class="stat-value"><?= e($noshow['no_show_rate_pct'] ?? '0.00') ?>%</div><div class="small muted"><?= (int) ($noshow['unclaimed_orders'] ?? 0) ?> unclaimed (all time)</div></div>
  <div class="stat"><div class="stat-label"><?= icon('cash') ?>Uncollected cash</div><div class="stat-value"><?= peso($noshow['unpaid_food_value'] ?? 0) ?></div></div>
</div>

<div class="grid grid-2 mt">
  <section class="card">
    <h2>Daily sales</h2>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Date</th><th class="num">Orders</th><th class="num">GCash</th><th class="num">Cash</th><th class="num">Total</th></tr></thead>
        <tbody>
        <?php foreach ($revenue as $r): ?>
          <tr><td class="nowrap"><?= e(date('D, M j', strtotime($r['sales_date']))) ?></td><td class="num"><?= (int) $r['completed_orders'] ?></td><td class="num"><?= peso($r['gcash_sales']) ?></td><td class="num"><?= peso($r['cash_sales']) ?></td><td class="num"><strong><?= peso($r['total_sales']) ?></strong></td></tr>
        <?php endforeach; ?>
        <?php if (!$revenue): ?><tr><td colspan="5" class="muted">No sales in the last 14 days.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
  <section class="card">
    <h2>Best sellers <span class="small muted">(all time)</span></h2>
    <div class="table-wrap">
      <table>
        <thead><tr><th>#</th><th>Item</th><th class="num">Sold</th><th class="num">Revenue</th></tr></thead>
        <tbody>
        <?php foreach ($best as $b): ?>
          <tr><td><?= (int) $b['rank_in_stall'] ?></td><td><?= e($b['item_name']) ?></td><td class="num"><?= (int) $b['servings_sold'] ?></td><td class="num"><?= peso($b['revenue']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>
<?php page_footer();
