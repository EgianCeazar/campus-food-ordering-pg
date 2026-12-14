<?php
require __DIR__ . '/../../app/bootstrap.php';
require APP_DIR . '/reports.php';
require_role('admin');

$days = in_array(get_int('days'), [7, 14, 30], true) ? get_int('days') : 7;

$revenue = db_rows(
    'SELECT sales_date, vendor_id, stall_name, completed_orders, gcash_sales, cash_sales, total_sales
       FROM vw_report_stall_revenue
      WHERE sales_date >= CURRENT_DATE - CAST(? AS integer)
      ORDER BY sales_date DESC, total_sales DESC',
    [$days - 1]
);
if (($_GET['export'] ?? '') === 'csv') {
    send_csv("stall_revenue_last{$days}days_" . date('Ymd') . '.csv',
        ['sales_date', 'stall_name', 'completed_orders', 'gcash_sales', 'cash_sales', 'total_sales'], $revenue);
}

// Totals per stall over the period, and per day for the chart.
$perStall = [];
$perDay = [];
foreach ($revenue as $r) {
    $s = &$perStall[$r['stall_name']];
    $s['stall_name'] = $r['stall_name'];
    $s['orders'] = ($s['orders'] ?? 0) + $r['completed_orders'];
    $s['gcash'] = ($s['gcash'] ?? 0) + $r['gcash_sales'];
    $s['cash'] = ($s['cash'] ?? 0) + $r['cash_sales'];
    $s['total'] = ($s['total'] ?? 0) + $r['total_sales'];
    unset($s);
    $perDay[$r['sales_date']] = ($perDay[$r['sales_date']] ?? 0) + $r['total_sales'];
}
usort($perStall, fn ($a, $b) => $b['total'] <=> $a['total']);
ksort($perDay);
$dayRows = array_map(fn ($d, $v) => ['d' => $d, 'v' => $v], array_keys($perDay), $perDay);

$total = array_sum(array_column($perStall, 'total'));
$gcash = array_sum(array_column($perStall, 'gcash'));
$orders = array_sum(array_column($perStall, 'orders'));
$today = (float) db_value('SELECT COALESCE(SUM(total_sales), 0) FROM vw_report_stall_revenue WHERE sales_date = CURRENT_DATE');
$live = (int) db_value('SELECT COUNT(*) FROM vw_vendor_order_queue');

$peak = db_rows('SELECT hour_of_day, total_orders, avg_orders_per_day FROM vw_report_peak_hours ORDER BY hour_of_day');
$best = db_rows('SELECT stall_name, item_name, servings_sold, revenue FROM vw_report_best_sellers ORDER BY servings_sold DESC LIMIT 10');
$noshow = db_rows('SELECT * FROM vw_report_no_show_rate ORDER BY no_show_rate_pct DESC NULLS LAST');

page_header('Dashboard');
?>
<div class="spread page-head">
  <div><h1>Cafeteria dashboard</h1><p>Completed, paid orders · <?= e(date('l, F j, Y')) ?></p></div>
  <form method="get" class="row">
    <label class="sr-only" for="days">Period</label>
    <select id="days" name="days" class="w-auto">
      <?php foreach ([7, 14, 30] as $d): ?><option value="<?= $d ?>"<?= $d === $days ? ' selected' : '' ?>>Last <?= $d ?> days</option><?php endforeach; ?>
    </select>
    <button class="btn btn-secondary btn-small" type="submit">Show</button>
    <a class="btn btn-secondary btn-small" href="<?= e(url('/admin/index.php', ['days' => $days, 'export' => 'csv'])) ?>"><?= icon('download', 'icon-sm') ?>Export CSV</a>
  </form>
</div>

<div class="grid grid-stats">
  <div class="stat s-brand"><div class="stat-label"><?= icon('chart') ?>Sales, last <?= $days ?> days</div><div class="stat-value"><?= peso($total) ?></div></div>
  <div class="stat s-blue"><div class="stat-label"><?= icon('receipt') ?>Completed orders</div><div class="stat-value"><?= number_format($orders) ?></div></div>
  <div class="stat"><div class="stat-label"><?= icon('wallet') ?>Paid by GCash</div><div class="stat-value"><?= $total > 0 ? round(100 * $gcash / $total) : 0 ?>%</div></div>
  <div class="stat s-green"><div class="stat-label"><?= icon('bolt') ?>Today so far</div><div class="stat-value"><?= peso($today) ?></div><div class="small muted"><a href="<?= e(url('/admin/orders.php')) ?>"><?= $live ?> live orders</a></div></div>
</div>

<div class="grid grid-2 mt">
  <section class="card">
    <h2>Sales per day</h2>
    <?= bar_rows($dayRows, 'd', 'v', fn ($d) => date('M j', strtotime($d)), fn ($v) => '₱' . number_format((float) $v)) ?>
  </section>
  <section class="card">
    <h2>Peak ordering hours <span class="small muted">(avg orders per day, all time)</span></h2>
    <?= bar_rows($peak, 'hour_of_day', 'avg_orders_per_day', fn ($h) => date('g A', mktime((int) $h, 0)), fn ($v) => (string) $v) ?>
  </section>
</div>

<section class="card mt">
  <h2>Sales per stall</h2>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Stall</th><th class="num">Orders</th><th class="num">GCash</th><th class="num">Cash</th><th class="num">Total</th></tr></thead>
      <tbody>
      <?php foreach ($perStall as $s): ?>
        <tr><td><?= e($s['stall_name']) ?></td><td class="num"><?= (int) $s['orders'] ?></td><td class="num"><?= peso($s['gcash']) ?></td><td class="num"><?= peso($s['cash']) ?></td><td class="num"><strong><?= peso($s['total']) ?></strong></td></tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot><tr><td>All stalls</td><td class="num"><?= (int) $orders ?></td><td class="num"><?= peso($gcash) ?></td><td class="num"><?= peso($total - $gcash) ?></td><td class="num"><?= peso($total) ?></td></tr></tfoot>
    </table>
  </div>
</section>

<div class="grid grid-2 mt">
  <section class="card">
    <h2>Top 10 items <span class="small muted">(all time)</span></h2>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Item</th><th>Stall</th><th class="num">Sold</th><th class="num">Revenue</th></tr></thead>
        <tbody>
        <?php foreach ($best as $b): ?>
          <tr><td><?= e($b['item_name']) ?></td><td class="small"><?= e($b['stall_name']) ?></td><td class="num"><?= (int) $b['servings_sold'] ?></td><td class="num"><?= peso($b['revenue']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
  <section class="card">
    <h2>No-shows per stall <span class="small muted">(all time)</span></h2>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Stall</th><th class="num">Due</th><th class="num">Unclaimed</th><th class="num">Rate</th><th class="num">Unpaid food</th></tr></thead>
        <tbody>
        <?php foreach ($noshow as $n): ?>
          <tr><td><?= e($n['stall_name']) ?></td><td class="num"><?= (int) $n['orders_due_for_pickup'] ?></td><td class="num"><?= (int) $n['unclaimed_orders'] ?></td><td class="num"><?= e($n['no_show_rate_pct'] ?? '0.00') ?>%</td><td class="num"><?= peso($n['unpaid_food_value']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>
<?php page_footer();
