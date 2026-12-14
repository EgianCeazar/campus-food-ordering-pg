<?php
require __DIR__ . '/../../app/bootstrap.php';
require APP_DIR . '/vendor.php';
[$me, $stall] = require_vendor();
$vid = (int) $stall['vendor_id'];

$price = function (): string {
    $p = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
    if ($p === false) {
        throw new UserError('Enter a valid price.');
    }
    return number_format($p, 2, '.', '');
};

if (is_post()) {
    handle(function () use ($vid, $price) {
        $item = post_int('item_id') ?? 0;
        $name = $item ? (db_value('SELECT item_name FROM vw_vendor_menu WHERE item_id = ? AND vendor_id = ?', [$item, $vid]) ?? 'Item') : '';
        switch (post_str('action', 20)) {
            case 'add':
                db_call('sp_add_menu_item', [$vid, user_id(), post_int('category_id'), post_str('item_name', 80),
                    post_str('description', 255), $price(), post_int('daily_servings') ?? 0], ['item_id']);
                return post_str('item_name', 80) . ' is on your menu.';
            case 'edit':
                $p = $price();   // check the price before changing anything
                if ((float) $p <= 0 || (float) $p > 9999) {
                    throw new UserError('Enter a price between 1 and 9,999 pesos.');
                }
                db_call('sp_edit_menu_item', [$item, user_id(), post_int('category_id'), post_str('item_name', 80), post_str('description', 255)]);
                db_call('sp_update_menu_item', [$item, user_id(), $p, null]);
                return 'Saved ' . post_str('item_name', 80) . '.';
            case 'remove':
                db_call('sp_remove_menu_item', [$item, user_id()]);
                return "{$name} was removed from your menu. Past orders still show it.";
            case 'price':
                db_call('sp_update_menu_item', [$item, user_id(), $price(), null]);
                return "{$name} now costs " . peso($_POST['price']) . '.';
            case 'hide':
                db_call('sp_update_menu_item', [$item, user_id(), null, 0]);
                return "{$name} is hidden from the menu.";
            case 'show':
                db_call('sp_update_menu_item', [$item, user_id(), null, 1]);
                return "{$name} is back on the menu.";
            case 'stock':
                $left = post_int('stock_qty');
                db_call('sp_set_stock', [$item, user_id(), $left, post_int('daily_servings')]);
                return $left === 0 ? "{$name} is marked sold out for today." : "{$name}: {$left} servings left today.";
            case 'soldout':
                db_call('sp_set_stock', [$item, user_id(), 0, null]);
                return "{$name} is marked sold out for today.";
            case 'restock':
                $qty = post_int('qty');
                db_call('sp_restock_item', [$item, user_id(), $qty]);
                return "Added {$qty} servings of {$name}.";
        }
        throw new UserError('Unknown action.');
    }, '/vendor/menu.php');
}

$items = db_rows('SELECT * FROM vw_vendor_menu WHERE vendor_id = ? ORDER BY category_name, item_name', [$vid]);
$categories = db_rows('SELECT category_id, category_name FROM vw_categories ORDER BY category_name');
$editId = get_int('edit');
$editing = null;
foreach ($items as $it) {
    if ((int) $it['item_id'] === $editId) {
        $editing = $it;
    }
}

/** Name, category, description and price fields, shared by the add and edit forms. */
$itemFields = function (?array $it, string $p) use ($categories): void { ?>
  <div class="field-row">
    <div class="field">
      <label for="<?= $p ?>name">Name</label>
      <input id="<?= $p ?>name" name="item_name" type="text" maxlength="80" required value="<?= e($it['item_name'] ?? '') ?>" placeholder="e.g. Tapsilog">
    </div>
    <div class="field">
      <label for="<?= $p ?>cat">Category</label>
      <select id="<?= $p ?>cat" name="category_id" required>
        <?php if (!$it): ?><option value="">Choose…</option><?php endif; ?>
        <?php foreach ($categories as $c): ?>
          <option value="<?= (int) $c['category_id'] ?>"<?= (int) ($it['category_id'] ?? 0) === (int) $c['category_id'] ? ' selected' : '' ?>><?= e($c['category_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>
  <div class="field">
    <label for="<?= $p ?>desc">Description <span class="hint">(optional)</span></label>
    <input id="<?= $p ?>desc" name="description" type="text" maxlength="255" value="<?= e($it['description'] ?? '') ?>" placeholder="What comes with it">
  </div>
  <div class="field">
    <label for="<?= $p ?>price">Price (₱)</label>
    <input id="<?= $p ?>price" name="price" type="number" step="0.25" min="1" max="9999" required value="<?= e($it['price'] ?? '') ?>">
  </div>
<?php };

page_header('Menu & servings');
?>
<div class="spread page-head">
  <div>
    <h1>Menu &amp; servings</h1>
    <p>Servings go back to each item's daily amount every morning at 5:00 AM. Menu changes are recorded in the audit log.</p>
  </div>
  <?php if (!$editing): ?><a class="btn" href="#add-item"><?= icon('plus', 'icon-sm') ?>Add an item</a><?php endif; ?>
</div>

<?php if ($editing): $iid = (int) $editing['item_id']; ?>
  <section class="card edit-panel mb" id="edit">
    <h2>Edit <?= e($editing['item_name']) ?></h2>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="edit"><input type="hidden" name="item_id" value="<?= $iid ?>">
      <?php $itemFields($editing, 'e'); ?>
      <div class="row">
        <button class="btn" type="submit">Save changes</button>
        <a class="btn btn-secondary" href="<?= e(url('/vendor/menu.php')) ?>">Cancel</a>
      </div>
    </form>
    <form method="post" class="mt" data-confirm="Remove <?= e($editing['item_name']) ?> from your menu? Past orders and reports keep it.">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="remove"><input type="hidden" name="item_id" value="<?= $iid ?>">
      <button class="btn btn-danger btn-small" type="submit"><?= icon('x', 'icon-sm') ?>Remove from menu</button>
      <span class="hint">Removed items leave customers' carts. Old receipts and sales reports still show them.</span>
    </form>
  </section>
<?php endif; ?>

<div class="table-wrap">
  <table>
    <thead><tr><th>Item</th><th>Price</th><th>Servings today</th><th>On menu</th></tr></thead>
    <tbody>
    <?php foreach ($items as $it): $iid = (int) $it['item_id']; $left = (int) $it['stock_qty']; ?>
      <tr<?= $iid === $editId ? ' class="editing"' : '' ?>>
        <td>
          <div class="menu-cell"><?= item_image($it['image_path'], $it['category_name'], $it['item_name']) ?>
            <div>
              <strong><?= e($it['item_name']) ?></strong> <span class="small muted">· <?= e($it['category_name']) ?></span><br>
              <span class="small muted"><?= e($it['description']) ?></span><br>
              <a class="small" href="<?= e(url('/vendor/menu.php', ['edit' => $iid])) ?>#edit">Edit or remove</a>
            </div>
          </div>
        </td>
        <td>
          <form method="post" class="row">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="price"><input type="hidden" name="item_id" value="<?= $iid ?>">
            <label class="sr-only" for="p<?= $iid ?>">Price of <?= e($it['item_name']) ?></label>
            <input class="cash-input" type="number" step="0.25" min="1" id="p<?= $iid ?>" name="price" value="<?= e($it['price']) ?>">
            <button class="btn btn-secondary btn-small" type="submit">Save</button>
          </form>
        </td>
        <td>
          <form method="post" class="stock-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="stock"><input type="hidden" name="item_id" value="<?= $iid ?>">
            <label class="sr-only" for="s<?= $iid ?>">Servings left today</label>
            <input type="number" min="0" max="999" id="s<?= $iid ?>" name="stock_qty" value="<?= $left ?>">
            <span class="per">left ·</span>
            <label class="sr-only" for="d<?= $iid ?>">Servings per day</label>
            <input type="number" min="0" max="999" id="d<?= $iid ?>" name="daily_servings" value="<?= (int) $it['daily_servings'] ?>" title="Servings per day (restored at 5 AM)">
            <span class="per">a day</span>
            <button class="btn btn-secondary btn-small" type="submit">Set</button>
          </form>
          <div class="row mt-xs">
            <?php if ($left === 0): ?>
              <span class="badge badge-soldout">Sold out</span>
            <?php else: ?>
              <?php if ($left <= 5): ?><span class="badge badge-low">Low</span><?php endif; ?>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="soldout"><input type="hidden" name="item_id" value="<?= $iid ?>">
                <button class="btn btn-ghost btn-small" type="submit">Sold out</button>
              </form>
            <?php endif; ?>
            <form method="post" class="row">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="restock"><input type="hidden" name="item_id" value="<?= $iid ?>">
              <label class="sr-only" for="r<?= $iid ?>">Servings to add</label>
              <select class="qty" id="r<?= $iid ?>" name="qty">
                <?php foreach ([5, 10, 15, 20, 30] as $n): ?><option value="<?= $n ?>">+<?= $n ?></option><?php endforeach; ?>
              </select>
              <button class="btn btn-secondary btn-small" type="submit" title="Add a new batch to today's servings">Add</button>
            </form>
          </div>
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
    <?php if (!$items): ?><tr><td colspan="4" class="muted">Your menu is empty. Add your first item below.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>

<?php if (!$editing): ?>
<section class="card mt" id="add-item">
  <h2>Add an item</h2>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add">
    <?php $itemFields(null, 'a'); ?>
    <div class="field">
      <label for="adaily">Servings per day</label>
      <input id="adaily" name="daily_servings" type="number" min="0" max="999" required value="20">
      <p class="hint">Today's servings start at this number, and it is restored every morning at 5:00 AM.</p>
    </div>
    <button class="btn" type="submit">Add to menu</button>
  </form>
  <p class="small muted mt">New items show their category's picture. Food photos are added by the cafeteria office.</p>
</section>
<?php endif; ?>
<?php page_footer();
