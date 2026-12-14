<?php
require __DIR__ . '/../../app/bootstrap.php';
require_role('admin');

if (is_post()) {
    handle(function () {
        $cid = post_int('user_id') ?? 0;
        db_call('sp_lift_penalty', [$cid, user_id()]);
        $name = db_value('SELECT full_name FROM vw_user_profile WHERE user_id = ?', [$cid]);
        return "Penalty lifted. {$name} can order with cash again.";
    }, '/admin/customers.php', array_filter(['q' => $_GET['q'] ?? null, 'show' => $_GET['show'] ?? null]));
}

$q = trim((string) ($_GET['q'] ?? ''));
$show = ($_GET['show'] ?? 'watch') === 'all' ? 'all' : 'watch';

$where = ["role = 'customer'"];
$params = [];
if ($q !== '') {
    $where[] = '(full_name ILIKE ? OR email ILIKE ? OR student_no ILIKE ?)';
    $like = '%' . addcslashes(mb_substr($q, 0, 60), '%_\\') . '%';
    array_push($params, $like, $like, $like);
}
if ($show === 'watch') {
    $where[] = 'unclaimed_cash_30d > 0';
}
$customers = db_rows(
    'SELECT user_id, student_no, full_name, email, mobile_no, is_active, created_at, unclaimed_cash_30d, cash_allowed
       FROM vw_user_profile WHERE ' . implode(' AND ', $where) . '
      ORDER BY unclaimed_cash_30d DESC, full_name LIMIT 200',
    $params
);

page_header('Customers');
?>
<div class="page-head">
  <h1>Customers</h1>
  <p>Three unclaimed cash orders within 30 days suspend cash ordering. Lifting the penalty forgives the unclaimed orders up to now.</p>
</div>

<form method="get" class="toolbar">
  <div class="field">
    <label for="q">Search</label>
    <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Name, email or student no.">
  </div>
  <div class="field">
    <label for="show">Show</label>
    <select id="show" name="show">
      <option value="watch"<?= $show === 'watch' ? ' selected' : '' ?>>Watch list (unclaimed orders)</option>
      <option value="all"<?= $show === 'all' ? ' selected' : '' ?>>All customers</option>
    </select>
  </div>
  <button class="btn" type="submit">Filter</button>
</form>

<div class="table-wrap">
  <table>
    <thead><tr><th>Name</th><th>Student no.</th><th>Email</th><th class="num">Unclaimed (30 days)</th><th>Cash ordering</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($customers as $c): ?>
      <tr>
        <td><?= e($c['full_name']) ?><?= $c['is_active'] ? '' : ' <span class="badge badge-closed">disabled</span>' ?></td>
        <td class="nowrap"><?= e($c['student_no'] ?? '—') ?></td>
        <td><?= e($c['email']) ?></td>
        <td class="num"><?= (int) $c['unclaimed_cash_30d'] ?></td>
        <td><?= $c['cash_allowed'] ? '<span class="badge badge-open">Allowed</span>' : '<span class="badge badge-cancelled">Suspended</span>' ?></td>
        <td>
          <?php if ((int) $c['unclaimed_cash_30d'] > 0): ?>
            <form method="post" data-confirm="Lift the cash penalty for <?= e($c['full_name']) ?>?">
              <?= csrf_field() ?>
              <input type="hidden" name="user_id" value="<?= (int) $c['user_id'] ?>">
              <button class="btn btn-secondary btn-small" type="submit">Lift penalty</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$customers): ?><tr><td colspan="6" class="muted">No customers found.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php page_footer();
