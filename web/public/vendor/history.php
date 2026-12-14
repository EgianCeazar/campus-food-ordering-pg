<?php
require __DIR__ . '/../../app/bootstrap.php';
require APP_DIR . '/vendor.php';
[$me, $stall] = require_vendor();
$vid = (int) $stall['vendor_id'];

// Filters (all optional): status, date range, order number or customer name.
$statuses = ['all' => 'All', 'Completed' => 'Picked up', 'Cancelled' => 'Cancelled', 'Unclaimed' => 'Not picked up', 'active' => 'In the queue'];
$status = $_GET['status'] ?? 'all';
if (!isset($statuses[$status])) {
    $status = 'all';
}
$validDate = fn (?string $d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) ? $d : null;
$to = $validDate($_GET['to'] ?? null) ?? date('Y-m-d');
$from = $validDate($_GET['from'] ?? null) ?? date('Y-m-d', strtotime($to . ' -6 days'));
if ($from > $to) {
    [$from, $to] = [$to, $from];
}
$q = trim(mb_substr((string) ($_GET['q'] ?? ''), 0, 60));
$page = max(1, get_int('page') ?? 1);
$per = 50;

$where = ['vendor_id = ?', 'created_at >= ?::date', "created_at < ?::date + 1"];
$args = [$vid, $from, $to];
if ($status === 'active') {
    $where[] = "order_status IN ('Pending', 'Preparing', 'Ready')";
} elseif ($status !== 'all') {
    $where[] = 'order_status = ?';
    $args[] = $status;
}
if ($q !== '') {
    if (preg_match('/^#?(\d{1,9})$/', $q, $m)) {
        $where[] = 'order_id = ?';
        $args[] = (int) $m[1];
    } else {
        $where[] = 'customer ILIKE ?';
        $args[] = '%' . addcslashes($q, '%_\\') . '%';
    }
}
$sqlWhere = implode(' AND ', $where);

$summary = db_row(
    "SELECT count(*) AS n,
            count(*) FILTER (WHERE order_status = 'Completed') AS done,
            count(*) FILTER (WHERE order_status = 'Cancelled') AS cancelled,
            count(*) FILTER (WHERE order_status = 'Unclaimed') AS unclaimed,
            COALESCE(sum(total_amount) FILTER (WHERE order_status = 'Completed'), 0) AS sales
       FROM vw_vendor_order_history WHERE $sqlWhere",
    $args
);
$total = (int) $summary['n'];
$pages = max(1, (int) ceil($total / $per));
$page = min($page, $pages);
$rows = db_rows(
    "SELECT * FROM vw_vendor_order_history WHERE $sqlWhere ORDER BY created_at DESC, order_id DESC LIMIT $per OFFSET " . (($page - 1) * $per),
    $args
);

if (($_GET['export'] ?? '') === 'csv') {
    require APP_DIR . '/reports.php';
    $cols = ['order_id', 'created_at', 'pickup_time', 'customer', 'items', 'total_amount', 'order_status', 'method', 'payment_status', 'gcash_ref_no', 'cancelled_by', 'cancel_reason'];
    $all = db_rows('SELECT ' . implode(', ', $cols) . " FROM vw_vendor_order_history WHERE $sqlWhere ORDER BY created_at, order_id", $args);
    send_csv("orders_{$from}_to_{$to}.csv", $cols, $all);
}

$filters = ['status' => $status, 'from' => $from, 'to' => $to, 'q' => $q];
$link = fn (array $over) => url('/vendor/history.php', array_filter(array_merge($filters, $over), fn ($v) => $v !== '' && $v !== null));
$ended = fn (array $o) => match ($o['order_status']) {
    'Completed' => 'Picked up ' . fmt_time($o['last_change_at']),
    'Cancelled' => 'Cancelled by ' . ($o['cancelled_by'] === 'system' ? 'the system (GCash not paid in time)' : $o['cancelled_by']) . ($o['cancel_reason'] && $o['cancelled_by'] !== 'system' ? ': ' . $o['cancel_reason'] : ''),
    'Unclaimed' => 'Not picked up',
    default => 'In the queue',
};

page_header('Order history');
?>
<div class="page-head">
  <div><h1>Order history</h1><p>Every order your stall received, including finished and cancelled ones.</p></div>
  <div class="page-actions"><a class="btn btn-secondary btn-small" href="<?= e($link(['export' => 'csv'])) ?>"><?= icon('download', 'icon-sm') ?>Download CSV</a></div>
</div>

<nav class="tabs" aria-label="Order status">
  <?php foreach ($statuses as $key => $label): ?>
    <a href="<?= e($link(['status' => $key, 'page' => null])) ?>"<?= $status === $key ? ' class="active" aria-current="page"' : '' ?>><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>

<form method="get" class="card filter-bar">
  <input type="hidden" name="status" value="<?= e($status) ?>">
  <div class="field">
    <label for="from">From</label>
    <input id="from" name="from" type="date" value="<?= e($from) ?>" max="<?= e(date('Y-m-d')) ?>">
  </div>
  <div class="field">
    <label for="to">To</label>
    <input id="to" name="to" type="date" value="<?= e($to) ?>" max="<?= e(date('Y-m-d')) ?>">
  </div>
  <div class="field grow">
    <label for="q">Order number or customer</label>
    <input id="q" name="q" type="search" value="<?= e($q) ?>" placeholder="e.g. 4021 or Ana">
  </div>
  <div class="field span-2"><button class="btn" type="submit"><?= icon('search', 'icon-sm') ?>Apply</button></div>
</form>

<div class="grid grid-stats">
  <div class="stat"><div class="stat-label"><?= icon('receipt') ?>Orders</div><div class="stat-value"><?= $total ?></div></div>
  <div class="stat s-green"><div class="stat-label"><?= icon('check') ?>Picked up</div><div class="stat-value"><?= (int) $summary['done'] ?></div><div class="small muted"><?= peso($summary['sales']) ?></div></div>
  <div class="stat s-amber"><div class="stat-label"><?= icon('x') ?>Cancelled</div><div class="stat-value"><?= (int) $summary['cancelled'] ?></div></div>
  <div class="stat s-brand"><div class="stat-label"><?= icon('alert') ?>Not picked up</div><div class="stat-value"><?= (int) $summary['unclaimed'] ?></div></div>
</div>

<div class="table-wrap table-stack mt">
  <table>
    <thead><tr><th>Order</th><th>Placed</th><th>Customer</th><th>Items</th><th class="num">Total</th><th>Payment</th><th>Outcome</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $o): ?>
      <tr>
        <td class="ts-main"><a href="<?= e(url('/order.php', ['id' => $o['order_id']])) ?>">#<?= (int) $o['order_id'] ?></a> <span class="small muted hide-desktop">· <?= e($o['customer']) ?></span></td>
        <td class="nowrap ts-full small muted-m"><?= e(date('M j', strtotime($o['created_at']))) ?> · <?= e(fmt_time($o['created_at'])) ?></td>
        <td class="hide-sm"><?= e($o['customer']) ?></td>
        <td class="small ts-full"><?= e($o['items']) ?></td>
        <td class="num ts-end"><strong><?= peso($o['total_amount']) ?></strong></td>
        <td class="nowrap ts-pay"><?= payment_badge($o['method'], $o['payment_status']) ?><?= $o['gcash_ref_no'] ? '<div class="small muted">ref ' . e($o['gcash_ref_no']) . '</div>' : '' ?></td>
        <td class="ts-pay"><?= status_badge($o['order_status']) ?> <span class="small muted"><?= e($ended($o)) ?></span></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="muted">No orders match these filters.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>

<?php if ($pages > 1): ?>
  <nav class="row mt" aria-label="Pages">
    <?php if ($page > 1): ?><a class="btn btn-secondary btn-small" href="<?= e($link(['page' => $page - 1])) ?>"><?= icon('left', 'icon-sm') ?>Newer</a><?php endif; ?>
    <span class="small muted">Page <?= $page ?> of <?= $pages ?></span>
    <?php if ($page < $pages): ?><a class="btn btn-secondary btn-small" href="<?= e($link(['page' => $page + 1])) ?>">Older<?= icon('right', 'icon-sm') ?></a><?php endif; ?>
  </nav>
<?php endif; ?>
<?php page_footer();
