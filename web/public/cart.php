<?php
require __DIR__ . '/../app/bootstrap.php';
require_role('customer');

/** Where to go after a cart action: a local menu/cart page, never another site. */
function cart_back(): string
{
    $back = post_str('back', 200);
    return preg_match('#^/(index|stall|cart)\.php(\?[A-Za-z0-9=&%+._~-]*)?$#', $back) ? $back : '/cart.php';
}

function go_back(string $back): never
{
    header('Location: ' . base_path() . $back);
    exit;
}

if (is_post()) {
    $action = post_str('action', 20);
    $back = cart_back();
    $item = post_int('item_id') ?? 0;

    try {
        if ($action === 'add') {
            // The procedure enforces the 10-per-item limit and the servings left.
            db_call('sp_add_to_cart', [user_id(), $item, 1]);
            $name = db_value('SELECT item_name FROM vw_public_menu WHERE item_id = ?', [$item]);
            flash('success', "Added {$name} to your order.");
            if (str_starts_with($back, '/stall.php')) {
                $back .= '#item-' . $item;   // land back on the dish that was tapped
            }
        } elseif ($action === 'remove') {
            db_call('sp_remove_from_cart', [user_id(), $item]);
        } elseif ($action === 'update') {
            $qty = post_int('qty') ?? 0;
            $old = (int) db_value('SELECT quantity FROM vw_customer_cart WHERE user_id = ? AND item_id = ?', [user_id(), $item]);
            if ($old > 0 && $qty !== $old) {
                db_call('sp_remove_from_cart', [user_id(), $item]);
                if ($qty > 0) {
                    try {
                        db_call('sp_add_to_cart', [user_id(), $item, $qty]);
                    } catch (UserError $e) {
                        db_call('sp_add_to_cart', [user_id(), $item, $old]);   // put the old quantity back
                        throw $e;
                    }
                }
            }
        } elseif ($action === 'checkout') {
            $vendor = post_int('vendor_id') ?? 0;
            $method = post_str('method', 5);
            $pickup = post_str('pickup', 19);
            if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $pickup)) {
                throw new UserError('Choose a pickup time.');
            }
            // The whole checkout (locks, stock, limits, penalty) runs in one
            // database transaction inside sp_checkout.
            $res = db_call('sp_checkout', [user_id(), $vendor, $method, $pickup], ['order_id']);
            $orderId = (int) $res['out']['order_id'];
            flash('success', $method === 'gcash'
                ? "Order #{$orderId} placed. Send your GCash payment within 15 minutes to keep it."
                : "Order #{$orderId} placed. Pay in cash when you pick it up.");
            redirect('/order.php', ['id' => $orderId]);
        }
    } catch (UserError $e) {
        flash('error', $e->getMessage());
    }
    go_back($back);
}

$lines = db_rows('SELECT * FROM vw_customer_cart WHERE user_id = ? ORDER BY stall_name, item_name', [user_id()]);
$profile = db_row('SELECT cash_allowed, unclaimed_cash_30d FROM vw_user_profile WHERE user_id = ?', [user_id()]);
$activeCount = (int) db_value(
    "SELECT COUNT(*) FROM vw_customer_orders WHERE user_id = ? AND order_status IN ('Pending','Preparing','Ready')",
    [user_id()]
);

$groups = [];
foreach ($lines as $l) {
    $groups[(int) $l['vendor_id']][] = $l;
}
$stalls = [];
if ($groups) {
    $ids = implode(',', array_map('intval', array_keys($groups)));
    foreach (db_rows("SELECT * FROM vw_stalls WHERE vendor_id IN ($ids)") as $s) {
        $stalls[(int) $s['vendor_id']] = $s;
    }
}
$catOf = item_categories(array_column($lines, 'item_id'));
$cashOk = (int) $profile['cash_allowed'] === 1;

page_header('Checkout');
?>
<div class="page-head">
  <h1><?= $groups ? 'Checkout' : 'Your cart' ?></h1>
  <?php if (count($groups) > 1): ?><p>You have items from <?= count($groups) ?> stalls. Each stall is a separate order with its own pickup time and payment.</p><?php endif; ?>
</div>

<?php if (!$groups): ?>
  <section class="empty">
    <div class="empty-art tint-rice"><?= food_art('Rice Meals', '') ?></div>
    <h2>Your cart is empty</h2>
    <p>Find something good from the stalls on campus.</p>
    <p><a class="btn btn-lg" href="<?= e(url('/index.php')) ?>">Browse stalls</a></p>
  </section>
<?php endif; ?>

<?php if ($groups && $activeCount >= 3): ?>
  <?= flash_html('info', 'You already have 3 active orders. You can place another one when one of them is finished.') ?>
<?php endif; ?>

<?php foreach ($groups as $vendorId => $items):
    $stall = $stalls[$vendorId];
    $sum = stall_summary($vendorId);
    $total = array_sum(array_map(fn ($l) => (float) $l['line_total'], $items));
    $count = array_sum(array_map(fn ($l) => (int) $l['quantity'], $items));
    $allInStock = !in_array(0, array_map(fn ($l) => (int) $l['in_stock'], $items), true);
    $slots = $stall['is_open_now'] ? pickup_slots($stall) : [];
    $canCheckout = $stall['is_open_now'] && $allInStock && $slots && $activeCount < 3;
    $fid = 'co' . $vendorId;
?>
  <div class="checkout" id="stall-<?= (int) $vendorId ?>">
    <div>
      <div class="checkout-stall">
        <span class="thumb tint-<?= cat_slug($sum['main']) ?>"><?= food_art($sum['main'], '') ?></span>
        <div>
          <h2><a href="<?= e(url('/stall.php', ['id' => $vendorId])) ?>"><?= e($stall['stall_name']) ?></a></h2>
          <div class="meta"><span><?= icon('pin') ?><?= e($stall['location']) ?></span><span><?= e(open_label($stall)) ?></span></div>
        </div>
      </div>

      <form id="<?= $fid ?>" method="post" data-confirm="Place this order for <?= e(peso($total)) ?>?">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="checkout">
        <input type="hidden" name="vendor_id" value="<?= (int) $vendorId ?>">
      </form>

      <section class="step-card">
        <h3><span class="n">1</span>Your items</h3>
        <?php foreach ($items as $l) { echo cart_line($l, $catOf[(int) $l['item_id']] ?? 'Other', '/cart.php'); } ?>
        <p class="small mt mb-0"><a href="<?= e(url('/stall.php', ['id' => $vendorId])) ?>">+ Add more from <?= e($stall['stall_name']) ?></a></p>
      </section>

      <?php if (!$stall['is_open_now']): ?>
        <?= flash_html('info', !empty($stall['paused_until'])
            ? 'This stall is busy and takes new orders again at ' . fmt_time($stall['paused_until']) . '. Your cart is kept.'
            : 'This stall is closed right now, so these items cannot be ordered yet.') ?>
      <?php elseif (!$slots): ?>
        <?= flash_html('info', 'No pickup times are left at this stall today: it is close to closing time, or every pickup time is full.') ?>
      <?php else: ?>
        <section class="step-card">
          <h3><span class="n">2</span>Pickup time</h3>
          <label class="sr-only" for="pickup<?= (int) $vendorId ?>">Pickup time today</label>
          <select id="pickup<?= (int) $vendorId ?>" name="pickup" form="<?= $fid ?>">
            <?php foreach ($slots as $i => $slot): ?>
              <option value="<?= e($slot) ?>"><?= $i === 0 ? 'As soon as possible · ' : 'Today · ' ?><?= e(fmt_time($slot)) ?></option>
            <?php endforeach; ?>
          </select>
          <p class="hint mt mb-0">Pickup is today only, at least <?= (int) $stall['prep_minutes'] ?> minutes from now and before the stall closes at <?= e(fmt_time(date('Y-m-d ') . $stall['closes_at'])) ?>.</p>
        </section>

        <section class="step-card">
          <h3><span class="n">3</span>Payment</h3>
          <fieldset class="plain mb-0">
            <legend class="sr-only">Payment method</legend>
            <label class="choice">
              <input type="radio" name="method" value="gcash" form="<?= $fid ?>" checked>
              <span class="choice-mark"></span>
              <span class="choice-body">
                <span class="choice-title"><span class="pay-logo gcash"><?= icon('wallet') ?></span>GCash</span>
                <span class="hint">Send the payment within 15 minutes. The stall starts cooking once it is confirmed.</span>
              </span>
            </label>
            <label class="choice<?= $cashOk ? '' : ' disabled' ?>">
              <input type="radio" name="method" value="cash" form="<?= $fid ?>"<?= $cashOk ? '' : ' disabled' ?>>
              <span class="choice-mark"></span>
              <span class="choice-body">
                <span class="choice-title"><span class="pay-logo cash"><?= icon('cash') ?></span>Cash at pickup</span>
                <span class="hint"><?= $cashOk
                    ? 'Pay at the stall when you collect. Please pick up on time: unclaimed orders count against you.'
                    : 'Not available: you had ' . (int) $profile['unclaimed_cash_30d'] . ' unclaimed cash orders in the last 30 days.' ?></span>
              </span>
            </label>
          </fieldset>
        </section>
      <?php endif; ?>
    </div>

    <aside class="summary" aria-label="Order summary">
      <h3>Order summary</h3>
      <?php foreach ($items as $l): ?>
        <div class="sum-row"><span><?= (int) $l['quantity'] ?> × <?= e($l['item_name']) ?></span><span><?= peso($l['line_total']) ?></span></div>
      <?php endforeach; ?>
      <div class="sum-row total"><span>Total</span><span><?= peso($total) ?></span></div>
      <button class="btn btn-block btn-lg mt" type="submit" form="<?= $fid ?>"<?= $canCheckout ? '' : ' disabled' ?>>Place order · <?= peso($total) ?></button>
      <p class="fine"><?= $count ?> item<?= $count === 1 ? '' : 's' ?> · pickup at <?= e($stall['location']) ?> · same-day only</p>
    </aside>
  </div>
<?php endforeach; ?>
<?php page_footer();
