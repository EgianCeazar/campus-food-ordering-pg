<?php
require __DIR__ . '/../../app/bootstrap.php';
require_role('admin');

$tables = ['orders', 'payments', 'menu_items', 'users', 'vendors'];
$table = in_array($_GET['table'] ?? '', $tables, true) ? $_GET['table'] : '';
$record = get_int('record');
$page = max(1, get_int('page') ?? 1);
$per = 50;

$where = [];
$params = [];
if ($table !== '') {
    $where[] = 'table_name = ?';
    $params[] = $table;
}
if ($record) {
    $where[] = 'record_id = ?';
    $params[] = $record;
}
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$total = (int) db_value("SELECT COUNT(*) FROM vw_audit_trail $sqlWhere", $params);
$rows = db_rows("SELECT * FROM vw_audit_trail $sqlWhere ORDER BY log_id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $params);
$pages = max(1, (int) ceil($total / $per));
$keep = array_filter(['table' => $table, 'record' => $record]);

page_header('Audit log');
?>
<div class="page-head">
  <h1>Audit log</h1>
  <p>Written by database triggers and cannot be edited or deleted. "SYSTEM" means a scheduled job (for example the 15-minute GCash auto-cancel).</p>
</div>

<form method="get" class="toolbar">
  <div class="field">
    <label for="table">Table</label>
    <select id="table" name="table">
      <option value="">All</option>
      <?php foreach ($tables as $t): ?><option<?= $t === $table ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="field">
    <label for="record">Record ID</label>
    <input type="number" id="record" name="record" value="<?= e($record) ?>" min="1" placeholder="e.g. order no.">
  </div>
  <button class="btn" type="submit">Filter</button>
  <span class="muted small"><?= number_format($total) ?> entries</span>
</form>

<div class="table-wrap">
  <table>
    <thead><tr><th>When</th><th>Table</th><th class="num">Record</th><th>Action</th><th>Before</th><th>After</th><th>By</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="nowrap"><?= e(fmt_datetime($r['changed_at'])) ?></td>
        <td><?= e($r['table_name']) ?></td>
        <td class="num"><?= $r['table_name'] === 'orders' ? '<a href="' . e(url('/order.php', ['id' => $r['record_id']])) . '">' . (int) $r['record_id'] . '</a>' : (int) $r['record_id'] ?></td>
        <td><code><?= e($r['action']) ?></code></td>
        <td><?= e($r['old_value']) ?></td>
        <td><?= e($r['new_value']) ?></td>
        <td><?= e($r['changed_by_name']) ?><?= $r['changed_by_role'] ? ' <span class="small muted">(' . e($r['changed_by_role']) . ')</span>' : '' ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="muted">No entries yet. Changes made through the site appear here.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php if ($pages > 1): ?>
  <nav class="pager" aria-label="Pages">
    <?php if ($page > 1): ?><a class="btn btn-secondary btn-small" href="<?= e(url('/admin/audit.php', $keep + ['page' => $page - 1])) ?>">← Newer</a><?php endif; ?>
    <span class="muted small">Page <?= $page ?> of <?= $pages ?></span>
    <?php if ($page < $pages): ?><a class="btn btn-secondary btn-small" href="<?= e(url('/admin/audit.php', $keep + ['page' => $page + 1])) ?>">Older →</a><?php endif; ?>
  </nav>
<?php endif; ?>
<?php page_footer();
