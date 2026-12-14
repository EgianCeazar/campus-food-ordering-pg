<?php
require __DIR__ . '/../../app/bootstrap.php';
require APP_DIR . '/vendor.php';
require APP_DIR . '/reports.php';
[$me, $stall] = require_vendor();
$vid = (int) $stall['vendor_id'];

// Date range: a preset (today, 7, 30 or 90 days) or any from/to dates.
$today = date('Y-m-d');
$presets = ['today' => ['Today', 0], '7' => ['Last 7 days', 6], '30' => ['Last 30 days', 29], '90' => ['Last 90 days', 89]];
$validDate = fn (?string $d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) ? $d : null;
$range = $_GET['range'] ?? (isset($_GET['from']) ? 'custom' : '7');
if (isset($presets[$range])) {
    $to = $today;
    $from = date('Y-m-d', strtotime("-{$presets[$range][1]} days"));
} else {
    $range = 'custom';
    $to = $validDate($_GET['to'] ?? null) ?? $today;
    $from = $validDate($_GET['from'] ?? null) ?? date('Y-m-d', strtotime($to . ' -6 days'));
    if ($from > $to) {
        [$from, $to] = [$to, $from];
    }
}
$args = [$vid, $from, $to];
$inRange = 'vendor_id = ? AND sales_date BETWEEN ?::date AND ?::date';

$daily = db_rows("SELECT sales_date, completed_orders, gcash_sales, cash_sales, total_sales
                    FROM vw_report_stall_revenue WHERE $inRange ORDER BY sales_date DESC", $args);
$items = db_rows("SELECT item_name, category_name, sum(servings_sold)::integer AS servings_sold, sum(revenue) AS revenue
                    FROM vw_report_item_sales_daily WHERE $inRange
                   GROUP BY item_id, item_name, category_name ORDER BY servings_sold DESC, revenue DESC", $args);
$hours = db_rows("SELECT hour_of_day, sum(completed_orders)::integer AS orders
                    FROM vw_report_stall_hourly WHERE $inRange GROUP BY hour_of_day ORDER BY hour_of_day", $args);

$export = $_GET['export'] ?? '';
if ($export === 'daily') {
    send_csv("sales_daily_{$from}_to_{$to}.csv", ['sales_date', 'completed_orders', 'gcash_sales', 'cash_sales', 'total_sales'], array_reverse($daily));
}
if ($export === 'items') {
    send_csv("sales_items_{$from}_to_{$to}.csv", ['item_name', 'category_name', 'servings_sold', 'revenue'], $items);
}

$sum = fn (string $k) => array_sum(array_map(fn ($r) => (float) $r[$k], $daily));
$orders = (int) $sum('completed_orders');
$sales = $sum('total_sales');
$gcash = $sum('gcash_sales');
$days = (int) ((strtotime($to) - strtotime($from)) / 86400) + 1;
$noshow = db_row('SELECT * FROM vw_report_no_show_rate WHERE vendor_id = ?', [$vid]);
$link = fn (array $q) => url('/vendor/sales.php', $q);
$here = $range === 'custom' ? ['from' => $from, 'to' => $to] : ['range' => $range];
$label = $range === 'custom'
    ? date('M j', strtotime($from)) . ($from === $to ? '' : ' – ' . date('M j', strtotime($to)))
    : $presets[$range][0];

page_header('Sales');
?>
<div class="page-head">
  <div>
    <h1>Sales</h1>
    <p><?= e($stall['stall_name']) ?> · <?= e($label) ?> · picked-up, paid orders only</p>
  </div>
</div>

<nav class="tabs" aria-label="Date range">
  <?php foreach ($presets as $key => [$name]): ?>
    <a href="<?= e($link(['range' => $key])) ?>"<?= $range === (string) $key ? ' class="active" aria-current="page"' : '' ?>><?= e($name) ?></a>
  <?php endforeach; ?>
  <a href="#range-from"<?= $range === 'custom' ? ' class="active" aria-current="page"' : '' ?>>Custom</a>
</nav>

<form method="get" class="card filter-bar">
  <div class="field">
    <label for="range-from">From</label>
    <input id="range-from" name="from" type="date" value="<?= e($from) ?>" max="<?= e($today) ?>">
  </div>
  <div class="field">
    <label for="to">To</label>
    <input id="to" name="to" type="date" value="<?= e($to) ?>" max="<?= e($today) ?>">
  </div>
  <div class="field span-2"><button class="btn" type="submit"><?= icon('calendar', 'icon-sm') ?>Apply</button></div>
</form>

<div class="grid grid-stats">
  <div class="stat s-brand"><div class="stat-label"><?= icon('chart') ?>Sales</div><div class="stat-value"><?= peso($sales) ?></div><div class="small muted"><?= peso($days ? $sales / $days : 0) ?> a day on average</div></div>
  <div class="stat s-blue"><div class="stat-label"><?= icon('receipt') ?>Orders picked up</div><div class="stat-value"><?= $orders ?></div><div class="small muted"><?= peso($orders ? $sales / $orders : 0) ?> per order on average</div></div>
  <div class="stat s-green"><div class="stat-label"><?= icon('wallet') ?>GCash / cash</div><div class="stat-value"><?= $sales > 0 ? round(100 * $gcash / $sales) : 0 ?>%</div><div class="small muted">GCash <?= peso($gcash) ?> · cash <?= peso($sales - $gcash) ?></div></div>
  <div class="stat s-amber"><div class="stat-label"><?= icon('alert') ?>No-show rate</div><div class="stat-value"><?= e($noshow['no_show_rate_pct'] ?? '0.00') ?>%</div><div class="small muted"><?= (int) ($noshow['unclaimed_orders'] ?? 0) ?> not picked up · <?= peso($noshow['unpaid_food_value'] ?? 0) ?> uncollected cash (all time)</div></div>
</div>

<div class="grid grid-2 mt">
  <section class="card">
    <div class="card-head"><h2>Best sellers</h2><a class="btn btn-secondary btn-small" href="<?= e($link($here + ['export' => 'items'])) ?>"><?= icon('download', 'icon-sm') ?>CSV</a></div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>#</th><th>Item</th><th class="num">Sold</th><th class="num">Revenue</th></tr></thead>
        <tbody>
        <?php foreach ($items as $i => $b): ?>
          <tr><td><?= $i + 1 ?></td><td><?= e($b['item_name']) ?> <span class="small muted">· <?= e($b['category_name']) ?></span></td><td class="num"><?= (int) $b['servings_sold'] ?></td><td class="num"><?= peso($b['revenue']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$items): ?><tr><td colspan="4" class="muted">Nothing sold in this period.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
  <section class="card">
    <div class="card-head"><h2>Busiest hours</h2></div>
    <p class="small muted">Picked-up orders by the hour they were placed.</p>
    <?= $hours
        ? bar_rows($hours, 'hour_of_day', 'orders', fn ($h) => date('g A', mktime((int) $h, 0)), fn ($v) => $v . ' order' . ((int) $v === 1 ? '' : 's'))
        : '<p class="muted">No orders in this period.</p>' ?>
  </section>
</div>

<section class="card mt">
  <div class="card-head"><h2>Daily sales</h2><a class="btn btn-secondary btn-small" href="<?= e($link($here + ['export' => 'daily'])) ?>"><?= icon('download', 'icon-sm') ?>CSV</a></div>
  <div class="table-wrap table-stack">
    <table>
      <thead><tr><th>Date</th><th class="num">Orders</th><th class="num">GCash</th><th class="num">Cash</th><th class="num">Total</th></tr></thead>
      <tbody>
      <?php foreach ($daily as $r): ?>
        <tr><td class="nowrap ts-main"><?= e(date('D, M j', strtotime($r['sales_date']))) ?></td><td class="num ts-meta" data-label="Orders"><?= (int) $r['completed_orders'] ?></td><td class="num ts-meta" data-label="GCash"><?= peso($r['gcash_sales']) ?></td><td class="num ts-meta" data-label="Cash"><?= peso($r['cash_sales']) ?></td><td class="num ts-end"><strong><?= peso($r['total_sales']) ?></strong></td></tr>
      <?php endforeach; ?>
      <?php if (!$daily): ?><tr><td colspan="5" class="muted">No sales in this period.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<?php page_footer();
