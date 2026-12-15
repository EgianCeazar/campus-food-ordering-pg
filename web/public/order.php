<?php
require __DIR__ . '/../app/bootstrap.php';
$me = require_role('customer', 'vendor', 'admin');

$id = get_int('id') ?? 0;
$order = db_row('SELECT * FROM vw_customer_orders WHERE order_id = ?', [$id]);

// Who may see this order: its customer, the stall that received it, or an admin.
$allowed = false;
if ($order) {
    if ($me['role'] === 'customer') {
        $allowed = (int) $order['user_id'] === user_id();
    } elseif ($me['role'] === 'vendor') {
        $allowed = $order['stall_name'] === db_value('SELECT stall_name FROM vw_stalls WHERE vendor_id = ?', [$me['vendor_id']]);
    } else {
        $allowed = true;
    }
}
if (!$allowed) {
    not_found('Order not found.');
}
$isOwner = $me['role'] === 'customer';

if (is_post() && $isOwner) {
    $action = post_str('action', 20);

    if ($action === 'cancel') {
        handle(function () use ($id) {
            $reason = post_str('reason', 200) ?: 'Cancelled by customer';
            db_call('sp_cancel_order', [$id, user_id(), $reason]);
            return "Order #{$id} cancelled. Reserved items were returned to the stall.";
        }, '/order.php', ['id' => $id]);
    }

    if ($action === 'gcash') {
        handle(function () use ($id) {
            $ref = preg_replace('/\D/', '', post_str('ref_no', 30));
            $mobile = preg_replace('/\D/', '', post_str('payer_mobile', 20));
            [$mime, $b64] = read_receipt_upload() ?? [null, null];
            db_call('sp_submit_gcash', [$id, user_id(), $ref, $mobile, $mime, $b64]);
            return 'Payment details sent. The stall will confirm your GCash payment shortly.';
        }, '/order.php', ['id' => $id]);
    }
    redirect('/order.php', ['id' => $id]);
}

/**
 * Read an optional GCash receipt screenshot, checked to be a real JPG, PNG or
 * WebP image. Returns [mime type, base64 data] for sp_submit_gcash, which
 * stores it in the database; null when nothing was uploaded.
 */
function read_receipt_upload(): ?array
{
    global $CONFIG;
    if (is_demo()) {
        return null;   // demo: never store visitors' images (other visitors would see them)
    }
    $f = $_FILES['receipt'] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        throw new UserError('The screenshot could not be uploaded. Try a smaller image.');
    }
    if ($f['size'] > ($CONFIG['app']['max_upload'] ?? 3145728)) {
        throw new UserError('The screenshot is too large (max 3 MB).');
    }
    $info = @getimagesize($f['tmp_name']);
    $mime = match ($info[2] ?? null) {
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG  => 'image/png',
        IMAGETYPE_WEBP => 'image/webp',
        default        => null,
    };
    if ($mime === null) {
        throw new UserError('The screenshot must be a JPG, PNG or WebP image.');
    }
    $bytes = file_get_contents($f['tmp_name']);
    if ($bytes === false) {
        throw new UserError('The screenshot could not be read.');
    }
    return [$mime, base64_encode($bytes)];
}

$lines = db_rows('SELECT * FROM vw_order_receipt WHERE order_id = ? ORDER BY item_name', [$id]);
$head = $lines[0];
$stall = db_row('SELECT * FROM vw_stalls WHERE stall_name = ?', [$order['stall_name']]);
$catByName = [];
foreach (db_rows('SELECT item_name, category_name FROM vw_public_menu WHERE stall_name = ?', [$order['stall_name']]) as $r) {
    $catByName[$r['item_name']] = $r['category_name'];
}

$status = $order['order_status'];
$reached = order_step_index($status);
$deadline = strtotime($order['created_at']) + 15 * 60;
$awaitingGcash = $order['method'] === 'gcash' && $order['payment_status'] === 'Pending' && $status === 'Pending';
$windowClosed = $awaitingGcash && !$order['gcash_ref_no'] && time() >= $deadline;
[$headline, $lead] = order_headline($order);
if ($status === 'Cancelled') {
    $lead = 'Cancelled by the ' . $order['cancelled_by'] . ($order['cancel_reason'] ? ': ' . $order['cancel_reason'] : '') . '.'
        . ($order['payment_status'] === 'Refunded' ? ' Your GCash payment will be refunded by the stall.' : '');
} elseif ($status === 'Unclaimed' && $order['method'] === 'cash') {
    $lead .= ' Three unclaimed cash orders within 30 days suspend cash ordering.';
} elseif ($windowClosed) {
    [$headline, $lead] = ['Payment window closed', 'The 15 minutes to pay have passed, so this order is being cancelled automatically. Please do not send money for it.'];
}
$heroClass = match (true) {
    $status === 'Ready' => ' is-ready',
    in_array($status, ['Cancelled', 'Unclaimed'], true) || $windowClosed => ' is-bad',
    $status === 'Completed' => ' is-done',
    default => '',
};

page_header('Order #' . $id, ['poll' => '/api/status.php?order=' . $id, 'poll_every' => 10]);
?>
<nav class="crumbs" aria-label="Breadcrumb">
  <?php if ($isOwner): ?><a href="<?= e(url('/orders.php')) ?>">My orders</a><?php else: ?><a href="<?= e(url(home_for($me['role']))) ?>">Back to queue</a><?php endif; ?>
  <?= icon('right') ?><span>Order #<?= (int) $id ?></span>
</nav>

<div class="track">
  <div>
    <section class="track-hero<?= $heroClass ?>">
      <div class="status-eyebrow"><?= e($order['stall_name']) ?> · <?= status_badge($status) ?></div>
      <h1><?= e($headline) ?></h1>
      <?php if ($lead): ?><p class="lead"><?= e($lead) ?></p><?php endif; ?>

      <?php if ($reached >= 0): ?>
        <div class="tracker" aria-label="Order progress">
          <?php $i = 0; foreach (order_steps() as [$label, $ic]): ?>
            <div class="tracker-step<?= $i <= $reached ? ' done' : '' ?><?= $i === $reached && $status !== 'Completed' ? ' current' : '' ?>"<?= $i === $reached ? ' aria-current="step"' : '' ?>>
              <span class="bubble"><?= icon($ic) ?></span><?= e($label) ?>
            </div>
          <?php $i++; endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if (in_array($status, ['Pending', 'Preparing', 'Ready'], true)): ?>
        <div class="pickup-code">
          <div>
            <div class="label">Your order number</div>
            <div class="code">#<?= (int) $id ?></div>
            <div class="small muted mt"><?= $order['method'] === 'cash' ? 'Show this and pay ' . e(peso($order['total_amount'])) . ' in cash at pickup.' : 'Show this at the counter.' ?></div>
          </div>
          <div class="where">
            <div class="label">Pickup</div>
            <strong><?= e(fmt_datetime($order['pickup_time'])) ?></strong>
            <?= e($stall['location'] ?? '') ?>
          </div>
        </div>
      <?php endif; ?>
    </section>

    <?php if ($isOwner && $awaitingGcash && !$order['gcash_ref_no'] && !$windowClosed): ?>
      <section class="paybox" aria-label="Pay with GCash">
        <div class="paybox-head">
          <h2><span class="pay-logo"><?= icon('wallet') ?></span>Pay with GCash</h2>
          <span class="timer"><?= icon('clock', 'icon-sm') ?>Time left <span class="countdown" data-deadline="<?= $deadline ?>"><?= e(max(0, (int) ceil(($deadline - time()) / 60))) ?> min</span></span>
        </div>
        <div class="paybox-body">
          <?php $qrSrc = gcash_qr_url((int) $order['vendor_id'], $order['stall_gcash_qr_at'] ?? null); ?>
          <?php if (is_demo()): ?>
            <div class="demo-pay">
              <p><strong>Demo:</strong> don't send real money. The QR code is a sample that pays no one. Fill in made-up details, then log in as the stall owner to confirm the payment.</p>
              <button class="btn btn-secondary btn-small" type="button" data-demo-fill><?= icon('check', 'icon-sm') ?>Fill in sample details</button>
            </div>
          <?php endif; ?>
          <?php if ($qrSrc): ?>
            <div class="pay-qr">
              <img src="<?= e($qrSrc) ?>" alt="GCash QR code of <?= e($order['stall_name']) ?>">
              <div class="pay-qr-text">
                <h3>Scan to pay</h3>
                <p>In GCash, tap <strong>Pay QR</strong>, scan this code and send exactly <strong><?= peso($order['total_amount']) ?></strong>.</p>
                <p class="small muted">Paying on this phone? Download the QR code, then in GCash tap <strong>Pay QR</strong>, <strong>Upload QR</strong> and choose the saved image.</p>
                <a class="btn btn-secondary btn-small" href="<?= e(gcash_qr_url((int) $order['vendor_id'], $order['stall_gcash_qr_at'], true)) ?>" download><?= icon('download', 'icon-sm') ?>Download QR code</a>
              </div>
            </div>
          <?php endif; ?>
          <div class="pay-steps">
            <div class="pay-step"><div class="n">Step 1 · Send</div><strong><?= peso($order['total_amount']) ?></strong><span>exact amount</span></div>
            <div class="pay-step"><div class="n">Step 2 · <?= $qrSrc ? 'Scan or send to' : 'To' ?></div><strong><?= e($order['stall_gcash_number']) ?></strong><span><?= e($order['stall_gcash_name']) ?></span></div>
            <div class="pay-step"><div class="n">Step 3 · Enter</div><strong>Reference no.</strong><span>from your GCash receipt</span></div>
          </div>
          <form method="post" enctype="multipart/form-data" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="gcash">
            <div class="field-row">
              <div class="field">
                <label for="ref_no">GCash reference no. <span class="hint">13 digits</span></label>
                <input type="text" id="ref_no" name="ref_no" inputmode="numeric" maxlength="16" placeholder="1234567890123" required>
              </div>
              <div class="field">
                <label for="payer_mobile">Your GCash number</label>
                <input type="tel" id="payer_mobile" name="payer_mobile" inputmode="numeric" maxlength="11" placeholder="09xxxxxxxxx" required>
              </div>
            </div>
            <?php if (!is_demo()): ?>
            <div class="field">
              <label for="receipt">Receipt screenshot <span class="hint">optional · JPG, PNG or WebP up to 3 MB</span></label>
              <input type="file" id="receipt" name="receipt" accept="image/jpeg,image/png,image/webp">
            </div>
            <?php endif; ?>
            <button class="btn btn-blue btn-lg btn-block" type="submit"><?= icon('check') ?>I have paid · send details</button>
            <p class="fine">Unpaid orders are cancelled automatically after 15 minutes.</p>
          </form>
        </div>
      </section>
    <?php elseif ($isOwner && $awaitingGcash && $order['gcash_ref_no']): ?>
      <div class="mt"><?= flash_html('info', 'Payment details sent (ref. ' . $order['gcash_ref_no'] . '). Waiting for the stall to confirm. This page updates by itself.') ?></div>
    <?php endif; ?>

    <?php if ($isOwner && $status === 'Pending'): ?>
      <section class="card mt">
        <h3>Need to cancel?</h3>
        <p class="muted small">You can cancel while the order is still Pending. Once the stall starts preparing, it can no longer be cancelled.<?= $order['payment_status'] === 'Paid' ? ' Your GCash payment will be refunded.' : '' ?></p>
        <form method="post" class="row" data-confirm="Cancel order #<?= (int) $id ?>?">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="cancel">
          <label class="sr-only" for="reason">Reason</label>
          <select id="reason" name="reason" class="w-auto">
            <option>Changed my mind</option>
            <option>Ordered the wrong item</option>
            <option>Cannot pick up today</option>
          </select>
          <button class="btn btn-danger" type="submit">Cancel order</button>
        </form>
      </section>
    <?php endif; ?>
  </div>

  <aside class="summary" aria-label="Receipt">
    <div class="spread"><h3 class="mb-0">Receipt</h3><span class="small muted">#<?= (int) $id ?></span></div>
    <div class="receipt-lines mt">
      <?php foreach ($lines as $l): $c = $catByName[$l['item_name']] ?? 'Other'; ?>
        <div class="line">
          <span class="qty"><?= (int) $l['quantity'] ?>×</span>
          <div class="line-name"><?= e($l['item_name']) ?><span class="small"><?= peso($l['unit_price']) ?> each</span></div>
          <span class="price"><?= peso($l['line_total']) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="sum-row total"><span>Total</span><span><?= peso($head['total_amount']) ?></span></div>
    <?php if ($head['amount_tendered'] !== null): ?>
      <div class="sum-row"><span>Cash received</span><span><?= peso($head['amount_tendered']) ?></span></div>
      <div class="sum-row"><span>Change</span><span><?= peso($head['change_given']) ?></span></div>
    <?php endif; ?>
    <hr class="sep">
    <dl class="kv small">
      <dt>Payment</dt><dd><?= payment_badge($head['method'], $head['payment_status']) ?></dd>
      <?php if ($head['gcash_ref_no']): ?><dt>GCash ref.</dt><dd><?= e($head['gcash_ref_no']) ?></dd><?php endif; ?>
      <dt>Customer</dt><dd><?= e($head['customer']) ?><?= $head['student_no'] ? '<br><span class="faint">' . e($head['student_no']) . '</span>' : '' ?></dd>
      <dt>Placed</dt><dd><?= e(date('M j, Y · g:i A', strtotime($head['ordered_at']))) ?></dd>
      <dt>Stall</dt><dd><?= e($order['stall_name']) ?><br><span class="faint"><?= e($stall['location'] ?? '') ?></span></dd>
    </dl>
  </aside>
</div>
<?php page_footer();
