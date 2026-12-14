<?php
require __DIR__ . '/../../app/bootstrap.php';
require APP_DIR . '/vendor.php';
[$me, $stall] = require_vendor();

if (is_post()) {
    handle(function () {
        $item = post_int('item_id') ?? 0;
        $name = db_value('SELECT item_name FROM vw_vendor_menu WHERE item_id = ?', [$item]) ?? 'Item';
        switch (post_str('action', 20)) {
            case 'price':
                $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
                if ($price === false) {
                    throw new UserError('Enter a valid price.');
                }
                db_call('sp_update_menu_item', [$item, user_id(), number_format($price, 2, '.', ''), null]);
                return "{$name} now costs " . peso($price) . '.';
            case 'hide':
                db_call('sp_update_menu_item', [$item, user_id(), null, 0]);
                return "{$name} is hidden from the menu.";
            case 'show':
                db_call('sp_update_menu_item', [$item, user_id(), null, 1]);
                return "{$name} is back on the menu.";
            case 'restock':
                $qty = post_int('qty');
                db_call('sp_restock_item', [$item, user_id(), $qty]);
                return "Added {$qty} servings of {$name}.";
        }
        throw new UserError('Unknown action.');
    }, '/vendor/menu.php');
}

$items = db_rows('SELECT * FROM vw_vendor_menu WHERE vendor_id = ? ORDER BY category_name, item_name', [(int) $stall['vendor_id']]);

page_header('Menu & servings');
?>
<div class="page-head">
  <h1>Menu &amp; servings</h1>
  <p>Servings reset to the daily amount every morning at 5:00 AM. Price and availability changes are recorded in the audit log.</p>
</div>

<div class="table-wrap">
  <table>
    <thead><tr><th>Item</th><th>Category</th><th>Price</th><th class="num">Left today</th><th>Add servings</th><th>On menu</th></tr></thead>
    <tbody>
    <?php foreach ($items as $it): $iid = (int) $it['item_id']; ?>
      <tr>
        <td><div class="menu-cell"><?= item_image($it['image_path'], $it['category_name'], $it['item_name']) ?><div><strong><?= e($it['item_name']) ?></strong><br><span class="small muted"><?= e($it['description']) ?></span></div></div></td>
        <td class="nowrap"><?= e($it['category_name']) ?></td>
        <td>
          <form method="post" class="row">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="price"><input type="hidden" name="item_id" value="<?= $iid ?>">
            <label class="sr-only" for="p<?= $iid ?>">Price</label>
            <input class="cash-input" type="number" step="0.25" min="1" id="p<?= $iid ?>" name="price" value="<?= e($it['price']) ?>">
            <button class="btn btn-secondary btn-small" type="submit">Save</button>
          </form>
        </td>
        <td class="num">
          <?php $left = (int) $it['stock_qty']; ?>
          <?= $left === 0 ? '<span class="badge badge-soldout">0</span>' : ($left <= 5 ? '<span class="badge badge-low">' . $left . '</span>' : $left) ?>
          <span class="small muted">/ <?= (int) $it['daily_servings'] ?></span>
        </td>
        <td>
          <form method="post" class="row">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="restock"><input type="hidden" name="item_id" value="<?= $iid ?>">
            <label class="sr-only" for="r<?= $iid ?>">Servings to add</label>
            <select class="qty" id="r<?= $iid ?>" name="qty">
              <?php foreach ([5, 10, 15, 20, 30] as $n): ?><option><?= $n ?></option><?php endforeach; ?>
            </select>
            <button class="btn btn-secondary btn-small" type="submit">Add</button>
          </form>
        </td>
        <td>
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="item_id" value="<?= $iid ?>">
            <?php if ($it['is_available']): ?>
              <input type="hidden" name="action" value="hide">
              <span class="badge badge-open">Shown</span> <button class="btn btn-danger btn-small" type="submit">Hide</button>
            <?php else: ?>
              <input type="hidden" name="action" value="show">
              <span class="badge badge-closed">Hidden</span> <button class="btn btn-green btn-small" type="submit">Show</button>
            <?php endif; ?>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<section class="card mt">
  <h2>Stall details</h2>
  <dl class="kv">
    <dt>Location</dt><dd><?= e($stall['location']) ?></dd>
    <dt>Hours</dt><dd><?= e(fmt_hours($stall['opens_at'], $stall['closes_at'])) ?></dd>
    <dt>GCash for payments</dt><dd><?= e($stall['gcash_number']) ?> · <?= e($stall['gcash_name']) ?></dd>
  </dl>
  <p class="small muted mt">To change these details or add new menu items, contact the cafeteria office (new items are imported from CSV).</p>
</section>
<?php page_footer();
