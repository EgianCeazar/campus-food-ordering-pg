<?php
require __DIR__ . '/../app/bootstrap.php';

// Vendors and admins have their own home pages.
if (has_role('vendor', 'admin')) {
    redirect(home_for(current_user()['role']));
}

$categories = [
    'Silog Meals' => 'Silog', 'Rice Meals' => 'Rice meals', 'Noodles & Pasta' => 'Noodles',
    'Snacks' => 'Snacks', 'Drinks' => 'Drinks', 'Desserts' => 'Desserts',
];
$q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 60) : '';
$cat = is_string($_GET['cat'] ?? null) && isset($categories[$_GET['cat']]) ? $_GET['cat'] : '';
$searching = $q !== '' || $cat !== '';
$isCustomer = has_role('customer');

$stalls = db_rows('SELECT * FROM vw_stalls ORDER BY is_open_now DESC, stall_name');
$openStalls = array_values(array_filter($stalls, fn ($s) => (bool) $s['is_open_now']));
$closedStalls = array_values(array_filter($stalls, fn ($s) => !$s['is_open_now']));

$active = [];
if ($isCustomer) {
    $active = db_rows(
        "SELECT order_id, stall_name, order_status, pickup_time, method, payment_status, gcash_ref_no, total_amount
           FROM vw_customer_orders
          WHERE user_id = ? AND order_status IN ('Pending', 'Preparing', 'Ready')
          ORDER BY created_at DESC",
        [user_id()]
    );
}

$visibleMenu = 'SELECT p.* FROM vw_public_menu p JOIN vw_vendor_menu v ON v.item_id = p.item_id WHERE v.is_available';
if ($searching) {
    $sql = $visibleMenu;
    $params = [];
    if ($cat !== '') {
        $sql .= ' AND p.category_name = ?';
        $params[] = $cat;
    }
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $sql .= ' AND (p.item_name ILIKE ? OR p.stall_name ILIKE ? OR p.category_name ILIKE ? OR p.description ILIKE ?)';
        array_push($params, $like, $like, $like, $like);
    }
    $results = db_rows($sql . ' ORDER BY p.is_orderable DESC, p.item_name', $params);
    $stallHits = $q === '' ? [] : array_values(array_filter($stalls, fn ($s) => mb_stripos($s['stall_name'], $q) !== false || mb_stripos($s['location'], $q) !== false));
} else {
    $popular = db_rows(
        "SELECT p.* FROM vw_report_best_sellers b
           JOIN vw_public_menu p ON p.item_id = b.item_id
           JOIN vw_vendor_menu v ON v.item_id = b.item_id
          WHERE v.is_available
          ORDER BY b.servings_sold DESC LIMIT 10"
    );
}
$firstPickup = null;
foreach ($openStalls as $s) {
    if ($firstPickup = earliest_pickup($s)) {
        break;
    }
}

page_header($searching ? ($q !== '' ? "“{$q}”" : $categories[$cat]) : 'Order ahead from campus stalls', ['poll' => $active ? '/api/status.php?scope=customer' : null, 'poll_every' => 15, 'mobile_search' => true]);
?>

<?php if ($active): ?>
  <section class="live-orders" aria-label="Your active orders">
    <?php foreach ($active as $o):
        [$headline, , $ic] = order_headline($o);
        $step = order_step_index($o['order_status']);
    ?>
      <a class="live-order<?= $o['order_status'] === 'Ready' ? ' is-ready' : '' ?>" href="<?= e(url('/order.php', ['id' => $o['order_id']])) ?>">
        <span class="lo-icon"><?= icon($ic, 'icon-lg') ?></span>
        <span class="lo-main">
          <span class="lo-title"><?= e($headline) ?></span>
          <span class="lo-sub"><?= e($o['stall_name']) ?> · pickup <?= e(fmt_time($o['pickup_time'])) ?> · <?= e(peso($o['total_amount'])) ?></span>
          <span class="mini-steps" aria-hidden="true"><?php for ($i = 0; $i < 4; $i++): ?><span<?= $i <= $step ? ' class="on"' : '' ?>></span><?php endfor; ?></span>
        </span>
        <span class="go"><?= icon('right') ?></span>
      </a>
    <?php endforeach; ?>
  </section>
<?php endif; ?>

<?php if (!$searching): ?>
  <section class="hero">
    <div>
      <span class="eyebrow"><span class="live-dot"></span><?= count($openStalls) ?> of <?= count($stalls) ?> stalls taking orders now</span>
      <h1>Skip the canteen line. <em>Order ahead.</em></h1>
      <p>Choose your food, pick a pickup time today, and pay with GCash or cash. It will be ready when you get to the stall.</p>
      <div class="hero-actions">
        <?php if (current_user()): ?>
          <a class="btn btn-lg" href="#stalls">Browse stalls <?= icon('arrow') ?></a>
          <a class="btn btn-lg btn-outline" href="<?= e(url('/orders.php')) ?>">My orders</a>
        <?php else: ?>
          <a class="btn btn-lg" href="<?= e(url('/register.php')) ?>">Create free account <?= icon('arrow') ?></a>
          <a class="btn btn-lg btn-outline" href="#stalls">Browse stalls</a>
        <?php endif; ?>
      </div>
      <div class="hero-steps" aria-label="How it works">
        <span class="hero-step"><span class="n">1</span>Choose your food</span>
        <span class="hero-step"><span class="n">2</span>Pick a pickup time</span>
        <span class="hero-step"><span class="n">3</span>Pay &amp; pick up</span>
      </div>
    </div>
    <div class="hero-art" aria-hidden="true">
      <span class="bubble b1"><?= food_art('Silog Meals', '') ?></span>
      <span class="bubble b2"><?= food_art('Drinks', '') ?></span>
      <span class="bubble b3"><?= food_art('Noodles & Pasta', '') ?></span>
      <span class="bubble b4"><?= food_art('Desserts', '') ?></span>
      <?php if ($firstPickup): ?>
        <span class="tag"><?= icon('clock') ?><span>Earliest pickup<strong>Today, <?= e($firstPickup) ?></strong></span></span>
      <?php endif; ?>
    </div>
  </section>
<?php endif; ?>

<section class="<?= $searching ? '' : 'section' ?>" aria-label="Categories">
  <?php if (!$searching): ?><div class="section-head"><div><h2>What are you craving?</h2></div></div><?php endif; ?>
  <nav class="cat-rail">
    <?php foreach ($categories as $name => $label): ?>
      <a class="cat<?= $cat === $name ? ' active' : '' ?>" href="<?= e(url('/index.php', $cat === $name ? [] : ['cat' => $name])) ?>"<?= $cat === $name ? ' aria-current="page"' : '' ?>>
        <span class="cat-img tint-<?= cat_slug($name) ?>"><?= food_art($name, '') ?></span><?= e($label) ?>
      </a>
    <?php endforeach; ?>
  </nav>
</section>

<?php if ($searching): ?>
  <section class="section">
    <div class="section-head">
      <div>
        <h2><?= $q !== '' ? 'Results for “' . e($q) . '”' : e($categories[$cat]) ?><?= $q !== '' && $cat !== '' ? ' in ' . e($categories[$cat]) : '' ?></h2>
        <p><?= count($results) ?> dish<?= count($results) === 1 ? '' : 'es' ?><?= $stallHits ? ' and ' . count($stallHits) . ' stall' . (count($stallHits) === 1 ? '' : 's') : '' ?></p>
      </div>
      <a class="btn btn-secondary btn-small" href="<?= e(url('/index.php')) ?>"><?= icon('x', 'icon-sm') ?>Clear</a>
    </div>
    <?php if ($stallHits): ?>
      <div class="grid grid-3"><?php foreach ($stallHits as $s) { echo stall_card($s); } ?></div>
      <div class="mt-lg"></div>
    <?php endif; ?>
    <?php if ($results): ?>
      <div class="dish-grid">
        <?php foreach ($results as $d) { echo dish_card($d, null, $isCustomer, here()); } ?>
      </div>
    <?php elseif (!$stallHits): ?>
      <div class="empty">
        <div class="empty-art tint-other"><?= food_art('Other', '') ?></div>
        <h2>No matches</h2>
        <p>Try another word, like “adobo”, “pancit” or “coffee”.</p>
      </div>
    <?php endif; ?>
  </section>
<?php else: ?>
  <section class="section" id="stalls">
    <div class="section-head">
      <div><h2>Open now</h2><p><?= $openStalls ? 'Order now and pick up today.' : 'No stall is taking orders right now.' ?></p></div>
      <span class="chip"><?= icon('clock') ?><?= e(date('g:i A')) ?></span>
    </div>
    <?php if ($openStalls): ?>
      <div class="grid grid-3"><?php foreach ($openStalls as $s) { echo stall_card($s); } ?></div>
    <?php else: ?>
      <div class="empty card"><div class="empty-art tint-other"><?= food_art('Other', '') ?></div><h2>Everything is closed</h2><p>Stalls usually open from 7:00 AM. Check back later.</p></div>
    <?php endif; ?>
  </section>

  <?php if ($popular): ?>
    <section class="section">
      <div class="section-head"><div><h2>Most ordered on campus</h2><p>The dishes students order the most.</p></div></div>
      <div class="dish-rail">
        <?php foreach ($popular as $i => $d) { echo dish_card($d, $i + 1, $isCustomer, here()); } ?>
      </div>
    </section>
  <?php endif; ?>

  <?php if ($closedStalls): ?>
    <section class="section">
      <div class="section-head"><div><h2>Closed right now</h2><p>You can look at their menus and order when they open.</p></div></div>
      <div class="grid grid-3"><?php foreach ($closedStalls as $s) { echo stall_card($s); } ?></div>
    </section>
  <?php endif; ?>
<?php endif; ?>
<?php page_footer();
