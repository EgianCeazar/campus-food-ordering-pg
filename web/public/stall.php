<?php
require __DIR__ . '/../app/bootstrap.php';

$id = get_int('id');
$stall = $id ? db_row('SELECT * FROM vw_stalls WHERE vendor_id = ?', [$id]) : null;
if (!$stall) {
    not_found('That stall does not exist.');
}

// Items the vendor has hidden (is_available is false) are not shown at all.
$items = db_rows(
    'SELECT p.*
       FROM vw_public_menu p
       JOIN vw_vendor_menu v ON v.item_id = p.item_id
      WHERE p.vendor_id = ? AND v.is_available
      ORDER BY p.category_name, p.item_name',
    [$id]
);
$byCategory = [];
$catOf = [];
foreach ($items as $it) {
    $byCategory[$it['category_name']][] = $it;
    $catOf[(int) $it['item_id']] = $it['category_name'];
}
// Show the stall's biggest category first.
uksort($byCategory, fn ($a, $b) => count($byCategory[$b]) <=> count($byCategory[$a]) ?: strcmp($a, $b));

$isCustomer = has_role('customer');
$lines = [];
$inCart = [];
if ($isCustomer) {
    $lines = db_rows('SELECT * FROM vw_customer_cart WHERE user_id = ? AND vendor_id = ? ORDER BY item_name', [user_id(), $id]);
    foreach ($lines as $l) {
        $inCart[(int) $l['item_id']] = (int) $l['quantity'];
    }
}
$cartTotal = array_sum(array_column($lines, 'line_total'));
$cartQty = array_sum($inCart);

$sum = stall_summary($id);
$cats = array_keys($byCategory);
$open = (bool) $stall['is_open_now'];
$pickup = earliest_pickup($stall);
$back = here();

page_header($stall['stall_name']);
?>
<nav class="crumbs" aria-label="Breadcrumb">
  <a href="<?= e(url('/index.php')) ?>">Home</a><?= icon('right') ?><span><?= e($stall['stall_name']) ?></span>
</nav>

<div class="stall-hero tint-<?= cat_slug($sum['main']) ?><?= !empty($sum['photo']) ? ' has-photo' : '' ?>" aria-hidden="true">
  <?php if (!empty($sum['photo'])): ?>
    <img class="cover-photo" src="<?= e($sum['photo']) ?>" alt="">
  <?php else: ?>
    <?= food_art($cats[2] ?? $sum['second'], 'art a3') ?>
    <?= food_art($sum['second'], 'art a2') ?>
    <?= food_art($sum['main'], 'art') ?>
  <?php endif; ?>
</div>

<div class="stall-head">
  <div>
    <h1><?= e($stall['stall_name']) ?></h1>
    <div class="meta">
      <span><?= e(implode(', ', $sum['cats']) ?: 'Menu coming soon') ?></span>
      <?php if ($sum['min']): ?><span>From <?= e(peso($sum['min'])) ?></span><?php endif; ?>
      <span><?= count($items) ?> items</span>
    </div>
    <div class="stall-facts">
      <span class="chip"><?= icon('pin') ?><?= e($stall['location']) ?></span>
      <span class="chip"><?= icon('clock') ?><?= e(fmt_hours($stall['opens_at'], $stall['closes_at'])) ?></span>
      <span class="chip"><?= icon('wallet') ?>GCash or cash</span>
      <span class="chip"><?= icon('bag') ?>Pickup only</span>
    </div>
  </div>
  <div class="stall-status">
    <span class="big-status<?= $open ? '' : ' off' ?>"><span class="dot"></span><?= e(open_label($stall)) ?></span>
    <?php if ($pickup): ?><span class="small muted">Earliest pickup today: <strong><?= e($pickup) ?></strong></span><?php endif; ?>
  </div>
</div>

<div class="mt">
<?php if (!$open): ?>
  <?= flash_html('info', 'This stall is not taking orders right now. You can still look at the menu.') ?>
<?php elseif (!current_user()): ?>
  <div class="flash flash-info" role="status"><?= icon('info') ?><div><a href="<?= e(url('/login.php')) ?>">Log in</a> or <a href="<?= e(url('/register.php')) ?>">create an account</a> to order from this stall.</div></div>
<?php elseif ($open && !$pickup): ?>
  <?= flash_html('info', 'No pickup times are left at this stall today: it is close to closing time, or every pickup time is full.') ?>
<?php endif; ?>
</div>

<?php if ($byCategory): ?>
<div class="cat-tabs">
  <nav aria-label="Menu sections" data-spy>
    <?php foreach ($cats as $i => $c): ?>
      <a href="#sec-<?= cat_slug($c) ?>"<?= $i === 0 ? ' class="active"' : '' ?>><?= e($c) ?></a>
    <?php endforeach; ?>
  </nav>
</div>
<?php endif; ?>

<div class="menu-layout">
  <div>
    <?php if (!$byCategory): ?>
      <div class="empty"><div class="empty-art tint-other"><?= food_art('Other', '') ?></div><h2>No items yet</h2><p>This stall has not put anything on its menu.</p></div>
    <?php endif; ?>

    <?php foreach ($byCategory as $category => $list): ?>
      <section class="menu-section" id="sec-<?= cat_slug($category) ?>">
        <h2><?= e($category) ?> <span class="count"><?= count($list) ?> item<?= count($list) === 1 ? '' : 's' ?></span></h2>
        <div class="menu-grid">
          <?php foreach ($list as $it):
              $iid = (int) $it['item_id'];
              $left = (int) $it['servings_left'];
              $orderable = (bool) $it['is_orderable'];
              $canAdd = $isCustomer && $orderable && $pickup && ($inCart[$iid] ?? 0) < 10;
          ?>
            <article class="item<?= $orderable ? '' : ' unavailable' ?>" id="item-<?= $iid ?>">
              <?php if (isset($inCart[$iid])): ?><span class="in-cart" title="In your cart"><?= $inCart[$iid] ?>×</span><?php endif; ?>
              <div class="item-text">
                <div class="item-name"><?= e($it['item_name']) ?></div>
                <div class="item-desc clamp-2"><?= e($it['description']) ?></div>
                <div class="item-foot">
                  <span class="price"><?= peso($it['price']) ?></span>
                  <?php if ($left === 0): ?>
                    <span class="badge badge-soldout">Sold out today</span>
                  <?php elseif ($left <= 5): ?>
                    <span class="badge badge-low">Only <?= $left ?> left</span>
                  <?php else: ?>
                    <span class="stock"><?= $left ?> left today</span>
                  <?php endif; ?>
                </div>
              </div>
              <div class="item-media tint-<?= cat_slug($category) ?>">
                <?= item_visual($it['image_path'], $category, $it['item_name']) ?>
                <?php if ($left === 0): ?><span class="soldout-tag">Sold out</span><?php endif; ?>
                <?php if ($canAdd): ?>
                  <?= add_button($iid, $it['item_name'], $back) ?>
                <?php elseif (!current_user() && $orderable): ?>
                  <a class="add-btn add-pos" href="<?= e(url('/login.php')) ?>" aria-label="Log in to add <?= e($it['item_name']) ?>"><?= icon('plus') ?></a>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>
  </div>

  <aside class="order-panel" aria-label="Your order">
    <div class="order-panel-head">
      <h2>Your order</h2>
      <p>From <?= e($stall['stall_name']) ?> · pickup only</p>
    </div>
    <?php if (!$isCustomer): ?>
      <div class="order-panel-body">
        <div class="panel-empty">
          <div class="empty-art tint-<?= cat_slug($sum['main']) ?>"><?= food_art($sum['main'], '') ?></div>
          <strong>Hungry?</strong>
          <?php if (current_user()): ?>Only customer accounts can order.<?php else: ?>Log in to start your order.<?php endif; ?>
        </div>
      </div>
      <?php if (!current_user()): ?>
        <div class="order-panel-foot"><a class="btn btn-block" href="<?= e(url('/login.php')) ?>">Log in to order</a></div>
      <?php endif; ?>
    <?php elseif (!$lines): ?>
      <div class="order-panel-body">
        <div class="panel-empty">
          <div class="empty-art tint-<?= cat_slug($sum['main']) ?>"><?= food_art($sum['main'], '') ?></div>
          <strong>Your order is empty</strong>
          Tap <strong class="inline">+</strong> on any dish to add it.
        </div>
      </div>
    <?php else: ?>
      <div class="order-panel-body">
        <?php foreach ($lines as $l) { echo cart_line($l, $catOf[(int) $l['item_id']] ?? 'Other', $back); } ?>
      </div>
      <div class="order-panel-foot">
        <div class="sum-row"><span><?= $cartQty ?> item<?= $cartQty === 1 ? '' : 's' ?></span><span><?= peso($cartTotal) ?></span></div>
        <div class="sum-row total"><span>Total</span><span><?= peso($cartTotal) ?></span></div>
        <a class="btn btn-block btn-lg mt" href="<?= e(url('/cart.php')) ?>#stall-<?= $id ?>">Go to checkout <?= icon('arrow') ?></a>
      </div>
    <?php endif; ?>
  </aside>
</div>

<?php if ($lines): ?>
  <a class="cart-bar" href="<?= e(url('/cart.php')) ?>#stall-<?= $id ?>"><span class="n"><?= $cartQty ?></span><span>View order</span><span><?= peso($cartTotal) ?></span></a>
<?php endif; ?>
<?php page_footer();
