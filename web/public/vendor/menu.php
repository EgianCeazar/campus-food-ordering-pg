<?php
require __DIR__ . '/../../app/bootstrap.php';
require APP_DIR . '/vendor.php';
[$me, $stall] = require_vendor();
$vid = (int) $stall['vendor_id'];

$price = function (): string {
    $p = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
    if ($p === false || $p <= 0 || $p > 9999) {
        throw new UserError('Enter a price between 1 and 9,999 pesos.');
    }
    return number_format($p, 2, '.', '');
};

/**
 * Read an uploaded food photo, checked to be a real JPG, PNG or WebP image
 * (by its content, not its name) of at most 2 MB.
 */
$readPhoto = function (): array {
    $f = $_FILES['photo'] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        throw new UserError('Choose a photo to upload.');
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        throw new UserError('The photo could not be uploaded. Try a smaller image (up to 2 MB).');
    }
    if ($f['size'] > 2 * 1024 * 1024) {
        throw new UserError('The photo is too large (up to 2 MB).');
    }
    $info = @getimagesize($f['tmp_name']);
    $mime = match ($info[2] ?? null) {
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG  => 'image/png',
        IMAGETYPE_WEBP => 'image/webp',
        default        => null,
    };
    if ($mime === null) {
        throw new UserError('The photo must be a JPG, PNG or WebP image.');
    }
    $bytes = file_get_contents($f['tmp_name']);
    if ($bytes === false) {
        throw new UserError('The photo could not be read.');
    }
    return [$mime, base64_encode($bytes)];
};

if (is_post()) {
    $action = post_str('action', 20);
    $item = post_int('item_id') ?? 0;
    // Where to go back to when something goes wrong: the open editor.
    $back = match ($action) {
        'add' => ['add' => 1],
        'edit', 'photo', 'unphoto', 'picture', 'remove' => ['edit' => $item],
        default => [],
    };
    handle(function () use ($vid, $item, $action, $price, $readPhoto) {
        $name = $item ? (db_value('SELECT item_name FROM vw_vendor_menu WHERE item_id = ? AND vendor_id = ?', [$item, $vid]) ?? 'Item') : '';
        switch ($action) {
            case 'add':
                $res = db_call('sp_add_menu_item', [$vid, user_id(), post_int('category_id'), post_str('item_name', 80),
                    post_str('description', 255), $price(), post_int('daily_servings') ?? 0], ['item_id']);
                flash('success', post_str('item_name', 80) . ' is on your menu. Give it a photo so customers can see it.');
                redirect('/vendor/menu.php', ['edit' => (int) $res['out']['item_id']]);
            case 'edit':
                $p = $price();   // check the price before changing anything
                db_call('sp_edit_menu_item', [$item, user_id(), post_int('category_id'), post_str('item_name', 80), post_str('description', 255)]);
                db_call('sp_update_menu_item', [$item, user_id(), $p, null]);
                db_call('sp_set_stock', [$item, user_id(), null, post_int('daily_servings')]);
                flash('success', 'Saved ' . post_str('item_name', 80) . '.');
                redirect('/vendor/menu.php');
            case 'remove':
                db_call('sp_remove_menu_item', [$item, user_id()]);
                flash('success', "{$name} was removed from your menu. Past orders still show it.");
                redirect('/vendor/menu.php');
            case 'photo':
                if (is_demo()) {
                    throw new UserError('Uploading photos is turned off in the public demo. Pick one of the pictures instead.');
                }
                [$mime, $b64] = $readPhoto();
                db_call('sp_set_item_photo', [$item, user_id(), $mime, $b64]);
                return "New photo saved for {$name}.";
            case 'unphoto':
                db_call('sp_remove_item_photo', [$item, user_id()]);
                return "Your photo of {$name} was removed.";
            case 'picture':
                $pic = post_str('image_path', 120);
                if ($pic !== '' && !isset(photo_library()[$pic])) {
                    throw new UserError('Choose one of the pictures shown.');
                }
                db_call('sp_set_item_picture', [$item, user_id(), $pic === '' ? null : $pic]);
                return $pic === '' ? "{$name} now shows its category drawing." : "Picture changed for {$name}.";
            case 'hide':
                db_call('sp_update_menu_item', [$item, user_id(), null, 0]);
                return "{$name} is hidden from customers.";
            case 'show':
                db_call('sp_update_menu_item', [$item, user_id(), null, 1]);
                return "{$name} is back on the menu.";
            case 'stock':
                $left = post_int('stock_qty');
                db_call('sp_set_stock', [$item, user_id(), $left ?? -1, null]);
                return $left === 0 ? "{$name} is marked sold out for today." : "{$name}: {$left} servings left today.";
            case 'soldout':
                db_call('sp_set_stock', [$item, user_id(), 0, null]);
                return "{$name} is marked sold out for today.";
        }
        throw new UserError('Unknown action.');
    }, '/vendor/menu.php', $back);
}

$items = db_rows('SELECT * FROM vw_vendor_menu WHERE vendor_id = ? ORDER BY category_name, item_name', [$vid]);
$categories = db_rows('SELECT category_id, category_name FROM vw_categories ORDER BY category_name');
$editId = get_int('edit');
$adding = !empty($_GET['add']);
$editing = null;
foreach ($items as $it) {
    if ((int) $it['item_id'] === $editId) {
        $editing = $it;
    }
}
$self = fn (array $q = []) => url('/vendor/menu.php', $q);
$shown = count(array_filter($items, fn ($i) => $i['is_available']));
$soldOut = count(array_filter($items, fn ($i) => $i['is_available'] && (int) $i['stock_qty'] === 0));

page_header('Menu & servings');
?>
<div class="page-head">
  <div>
    <h1>Menu &amp; servings</h1>
    <p><?= count($items) ?> items · <?= $shown ?> on the menu<?= $soldOut ? " · {$soldOut} sold out" : '' ?>. Servings go back to each item's daily amount at 5:00 AM.</p>
  </div>
  <?php if (!$editing && !$adding): ?>
    <div class="page-actions"><a class="btn" href="<?= e($self(['add' => 1])) ?>#editor"><?= icon('plus', 'icon-sm') ?>Add an item</a></div>
  <?php endif; ?>
</div>

<?php if ($editing || $adding):
    $it = $editing;
    $iid = $it ? (int) $it['item_id'] : 0;
    $cat = $it['category_name'] ?? 'Other';
?>
<section class="card editor mb" id="editor" aria-label="<?= $it ? 'Edit ' . e($it['item_name']) : 'Add an item' ?>">
  <div class="editor-pic">
    <h2><?= $it ? 'Photo' : 'New item' ?></h2>
    <?php if ($it): ?>
      <div class="preview tint-<?= e(cat_slug($cat)) ?>"><?= item_visual($it['image_path'], $cat, $it['item_name']) ?></div>

      <?php if (!is_demo()): ?>
        <form method="post" enctype="multipart/form-data">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="photo"><input type="hidden" name="item_id" value="<?= $iid ?>">
          <label class="label" for="photo">Upload your own photo <span class="hint">JPG, PNG or WebP · up to 2 MB</span></label>
          <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" required>
          <button class="btn btn-secondary btn-small mt-xs" type="submit"><?= icon('image', 'icon-sm') ?>Upload photo</button>
        </form>
      <?php else: ?>
        <p class="hint">Uploading your own photo is turned off in this public demo. Pick one of the pictures below.</p>
      <?php endif; ?>
      <?php if ($it['has_own_photo']): ?>
        <form method="post" data-confirm="Remove your photo of <?= e($it['item_name']) ?>?">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="unphoto"><input type="hidden" name="item_id" value="<?= $iid ?>">
          <button class="btn btn-ghost btn-small" type="submit"><?= icon('x', 'icon-sm') ?>Remove my photo</button>
        </form>
      <?php endif; ?>

      <details class="pic-more mt"<?= is_demo() ? ' open' : '' ?>>
        <summary>Or pick a picture from the library</summary>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="picture"><input type="hidden" name="item_id" value="<?= $iid ?>">
          <div class="pic-grid" role="radiogroup" aria-label="Pictures">
            <?php foreach (photo_library() as $path => $label): ?>
              <label class="pic" title="<?= e($label) ?>">
                <input type="radio" name="image_path" value="<?= e($path) ?>"<?= !$it['has_own_photo'] && $it['image_path'] === $path ? ' checked' : '' ?>>
                <img src="<?= e(url($path)) ?>" alt="<?= e($label) ?>" loading="lazy">
              </label>
            <?php endforeach; ?>
            <label class="pic tint-<?= e(cat_slug($cat)) ?>" title="Category drawing (no photo)">
              <input type="radio" name="image_path" value=""<?= !$it['has_own_photo'] && !$it['image_path'] ? ' checked' : '' ?>>
              <?= food_art($cat) ?>
            </label>
          </div>
          <button class="btn btn-secondary btn-small" type="submit">Use this picture</button>
        </form>
      </details>
    <?php else: ?>
      <p class="muted small">Fill in the details first. After you add the item you can upload a photo or pick one from the library.</p>
    <?php endif; ?>
  </div>

  <div>
    <h2><?= $it ? 'Edit ' . e($it['item_name']) : 'Add an item' ?></h2>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $it ? 'edit' : 'add' ?>">
      <?php if ($it): ?><input type="hidden" name="item_id" value="<?= $iid ?>"><?php endif; ?>
      <div class="field-row">
        <div class="field">
          <label for="name">Name</label>
          <input id="name" name="item_name" type="text" maxlength="80" required value="<?= e($it['item_name'] ?? '') ?>" placeholder="e.g. Tapsilog">
        </div>
        <div class="field">
          <label for="cat">Category</label>
          <select id="cat" name="category_id" required>
            <?php if (!$it): ?><option value="">Choose…</option><?php endif; ?>
            <?php foreach ($categories as $c): ?>
              <option value="<?= (int) $c['category_id'] ?>"<?= (int) ($it['category_id'] ?? 0) === (int) $c['category_id'] ? ' selected' : '' ?>><?= e($c['category_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="field">
        <label for="desc">Description <span class="hint">(optional)</span></label>
        <input id="desc" name="description" type="text" maxlength="255" value="<?= e($it['description'] ?? '') ?>" placeholder="What comes with it">
      </div>
      <div class="field-row">
        <div class="field">
          <label for="price">Price (₱)</label>
          <input id="price" name="price" type="number" step="0.25" min="1" max="9999" required value="<?= e($it['price'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="daily">Servings per day</label>
          <input id="daily" name="daily_servings" type="number" min="0" max="999" required value="<?= (int) ($it['daily_servings'] ?? 20) ?>">
          <p class="hint"><?= $it ? "Today's servings reset to this at 5:00 AM." : "Today's servings start at this number." ?></p>
        </div>
      </div>
      <div class="row">
        <button class="btn" type="submit"><?= $it ? 'Save changes' : 'Add to menu' ?></button>
        <a class="btn btn-secondary" href="<?= e($self()) ?>">Cancel</a>
      </div>
    </form>
    <?php if ($it): ?>
      <form method="post" class="editor-foot mt" data-confirm="Remove <?= e($it['item_name']) ?> from your menu? Past orders and reports keep it.">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="remove"><input type="hidden" name="item_id" value="<?= $iid ?>">
        <span class="hint">Removing takes it off the menu and out of customers' carts. Old receipts and sales reports still show it.</span>
        <button class="btn btn-danger btn-small" type="submit"><?= icon('x', 'icon-sm') ?>Remove item</button>
      </form>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<section class="card menu-list" aria-label="Your menu">
  <?php foreach ($items as $it):
      $iid = (int) $it['item_id'];
      $left = (int) $it['stock_qty'];
      $on = (bool) $it['is_available'];
  ?>
    <div class="menu-row<?= $on ? '' : ' is-hidden' ?><?= $iid === $editId ? ' editing' : '' ?>">
      <?= item_image($it['image_path'], $it['category_name'], $it['item_name']) ?>
      <div>
        <div class="mr-name"><?= e($it['item_name']) ?></div>
        <div class="mr-meta"><span class="price"><?= peso($it['price']) ?></span> · <?= e($it['category_name']) ?></div>
        <?php if ($it['description']): ?><div class="mr-desc clamp-2"><?= e($it['description']) ?></div><?php endif; ?>
      </div>
      <div class="mr-stock">
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="stock"><input type="hidden" name="item_id" value="<?= $iid ?>">
          <label class="sr-only" for="s<?= $iid ?>">Servings left today of <?= e($it['item_name']) ?></label>
          <input type="number" min="0" max="999" id="s<?= $iid ?>" name="stock_qty" value="<?= $left ?>">
          <span class="of">left of <?= (int) $it['daily_servings'] ?> a day</span>
          <button class="btn btn-secondary btn-small" type="submit">Update</button>
        </form>
      </div>
      <div class="mr-side">
        <?php if (!$on): ?>
          <span class="badge badge-closed">Hidden</span>
        <?php elseif ($left === 0): ?>
          <span class="badge badge-soldout">Sold out</span>
        <?php elseif ($left <= 5): ?>
          <span class="badge badge-low"><?= $left ?> left</span>
        <?php else: ?>
          <span class="badge badge-open">On menu</span>
        <?php endif; ?>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="item_id" value="<?= $iid ?>">
          <?php if ($on && $left > 0): ?>
            <button class="btn btn-ghost btn-small" type="submit" name="action" value="soldout">Sold out</button>
          <?php endif; ?>
          <button class="btn btn-ghost btn-small" type="submit" name="action" value="<?= $on ? 'hide' : 'show' ?>"><?= $on ? 'Hide' : 'Show' ?></button>
        </form>
        <a class="btn btn-secondary btn-small" href="<?= e($self(['edit' => $iid])) ?>#editor"><?= icon('image', 'icon-sm') ?>Edit</a>
      </div>
    </div>
  <?php endforeach; ?>
  <?php if (!$items): ?>
    <div class="menu-empty">Your menu is empty. <a href="<?= e($self(['add' => 1])) ?>#editor">Add your first item</a>.</div>
  <?php endif; ?>
</section>
<?php page_footer();
