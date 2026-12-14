<?php
require __DIR__ . '/../../app/bootstrap.php';
require_role('admin');

if (is_post()) {
    handle(function () {
        $vid = post_int('vendor_id') ?? 0;
        $open = post_int('open') === 1 ? 1 : 0;
        // Waits for running checkouts at this stall to finish (FOR SHARE vs exclusive lock).
        db_call('sp_set_stall_open', [$vid, user_id(), $open]);
        $name = db_value('SELECT stall_name FROM vw_stalls WHERE vendor_id = ?', [$vid]);
        return $open ? "{$name} is open for orders." : "{$name} is closed for new orders.";
    }, '/admin/stalls.php');
}

$stalls = db_rows('SELECT * FROM vw_stalls ORDER BY stall_name');
$queueCounts = [];
foreach (db_rows('SELECT vendor_id, COUNT(*) AS n FROM vw_vendor_order_queue GROUP BY vendor_id') as $r) {
    $queueCounts[(int) $r['vendor_id']] = (int) $r['n'];
}

page_header('Stalls');
?>
<div class="page-head">
  <h1>Stalls</h1>
  <p>Close a stall for the day (for example during an inspection or an event). Existing orders are not affected.</p>
</div>
<div class="table-wrap">
  <table>
    <thead><tr><th>Stall</th><th>Location</th><th>Hours</th><th>GCash</th><th class="num">Items</th><th class="num">Live orders</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($stalls as $s): $vid = (int) $s['vendor_id']; ?>
      <tr>
        <td><div class="menu-cell"><?php $m = stall_summary($vid)['main']; ?><span class="menu-thumb tint-<?= cat_slug($m) ?>"><?= food_art($m, '') ?></span><a href="<?= e(url('/stall.php', ['id' => $vid])) ?>"><strong><?= e($s['stall_name']) ?></strong></a></div></td>
        <td><?= e($s['location']) ?></td>
        <td class="nowrap"><?= e(fmt_hours($s['opens_at'], $s['closes_at'])) ?></td>
        <td class="nowrap small"><?= e($s['gcash_number']) ?><br><?= e($s['gcash_name']) ?></td>
        <td class="num"><?= (int) $s['items_on_menu'] ?></td>
        <td class="num"><?= $queueCounts[$vid] ?? 0 ?></td>
        <td><?= $s['is_open_now'] ? '<span class="badge badge-open">Open now</span>' : ($s['is_open'] ? '<span class="badge badge-closed">Outside hours</span>' : '<span class="badge badge-cancelled">Closed by switch</span>') ?></td>
        <td>
          <form method="post"<?= $s['is_open'] ? ' data-confirm="Close ' . e($s['stall_name']) . ' for new orders?"' : '' ?>>
            <?= csrf_field() ?>
            <input type="hidden" name="vendor_id" value="<?= $vid ?>">
            <input type="hidden" name="open" value="<?= $s['is_open'] ? 0 : 1 ?>">
            <button class="btn btn-small <?= $s['is_open'] ? 'btn-danger' : 'btn-green' ?>" type="submit"><?= $s['is_open'] ? 'Close' : 'Open' ?></button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php page_footer();
