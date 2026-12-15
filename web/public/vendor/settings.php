<?php
require __DIR__ . '/../../app/bootstrap.php';
require APP_DIR . '/vendor.php';
[$me, $stall] = require_vendor();
$vid = (int) $stall['vendor_id'];

if (is_post()) {
    handle(function () use ($vid) {
        switch (post_str('action', 20)) {
            case 'pause':
                $min = post_int('minutes') ?? 0;
                db_call('sp_pause_stall', [$vid, user_id(), $min]);
                return $min > 0 ? "New orders are paused for {$min} minutes. Orders already placed are not affected." : 'Your stall is taking new orders again.';
            case 'limits':
                $cap = post_int('slot_capacity');
                db_call('sp_set_order_limits', [$vid, user_id(), post_int('prep_minutes'), $cap ?: null]);
                return 'Order limits saved.';
            case 'details':
                $closes = post_str('closes_at', 5);
                db_call('sp_update_stall', [
                    $vid, user_id(), post_str('location', 100),
                    post_str('opens_at', 5) ?: null,
                    // "23:59" means until the end of the day
                    $closes === '23:59' ? '23:59:59' : ($closes ?: null),
                    post_str('gcash_number', 20), post_str('gcash_name', 100),
                ]);
                return 'Stall details saved. Customers see the changes right away.';
            case 'qr':
                if (is_demo()) {
                    throw new UserError('Uploading a QR code is turned off in the public demo. The sample QR stays.');
                }
                [$mime, $b64] = read_image_upload('qr', 1048576, 'QR code');
                db_call('sp_set_gcash_qr', [$vid, user_id(), $mime, $b64]);
                return 'GCash QR code saved. Customers see it when they pay with GCash.';
            case 'unqr':
                if (is_demo()) {
                    throw new UserError('The sample QR codes cannot be removed in the public demo.');
                }
                db_call('sp_remove_gcash_qr', [$vid, user_id()]);
                return 'GCash QR code removed. Customers pay with your GCash number only.';
        }
        throw new UserError('Unknown action.');
    }, '/vendor/settings.php');
}

$hm = fn (string $t) => substr($t, 0, 5);
$waitingGcash = (int) db_value(
    "SELECT count(*) FROM vw_vendor_order_queue WHERE vendor_id = ? AND order_status = 'Pending' AND method = 'gcash' AND payment_status = 'Pending'",
    [$vid]
);

page_header('Stall settings');
?>
<div class="page-head">
  <div>
    <h1>Stall settings</h1>
    <p><?= e($stall['stall_name']) ?> · every change here is recorded in the cafeteria office's audit log.</p>
  </div>
</div>

<div class="grid grid-2">
  <section class="card">
    <h2>Pause new orders</h2>
    <?php if (!empty($stall['paused_until'])): ?>
      <p><span class="badge badge-low">Paused</span> No new orders until <strong><?= e(fmt_time($stall['paused_until'])) ?></strong>. Orders already placed stay in your queue.</p>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="pause"><input type="hidden" name="minutes" value="0">
        <button class="btn btn-green" type="submit"><?= icon('power', 'icon-sm') ?>Take orders again now</button>
      </form>
    <?php else: ?>
      <p class="muted">Busy with a rush? Stop new orders for a while without closing the stall. Ordering starts again by itself.</p>
      <form method="post" class="pause-options">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="pause">
        <?php foreach ([15 => '15 min', 30 => '30 min', 60 => '1 hour'] as $m => $txt): ?>
          <button class="btn btn-secondary" type="submit" name="minutes" value="<?= $m ?>"><?= e($txt) ?></button>
        <?php endforeach; ?>
      </form>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>Order limits</h2>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="limits">
      <div class="field">
      <label for="prep">Preparation time</label>
      <select id="prep" name="prep_minutes">
        <?php foreach ([5, 10, 15, 20, 25, 30, 45, 60, 90, 120] as $m): ?>
          <option value="<?= $m ?>"<?= (int) $stall['prep_minutes'] === $m ? ' selected' : '' ?>><?= $m ?> minutes</option>
        <?php endforeach; ?>
      </select>
      <p class="hint">The earliest pickup time customers can pick is this long from now.</p>
      </div>
      <div class="field">
      <label for="cap">Orders per pickup time</label>
      <select id="cap" name="slot_capacity">
        <option value="0"<?= empty($stall['slot_capacity']) ? ' selected' : '' ?>>No limit</option>
        <?php foreach ([1, 2, 3, 4, 5, 6, 8, 10, 15, 20] as $n): ?>
          <option value="<?= $n ?>"<?= (int) $stall['slot_capacity'] === $n ? ' selected' : '' ?>>At most <?= $n ?> order<?= $n > 1 ? 's' : '' ?> per 10 minutes</option>
        <?php endforeach; ?>
      </select>
      <p class="hint">When a 10-minute pickup time is full, customers are offered the next one.</p>
      </div>
      <button class="btn" type="submit">Save limits</button>
    </form>
  </section>
</div>

<section class="card mt">
  <h2>Stall details</h2>
  <p class="small muted">The stall name is set by the cafeteria office.</p>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="details">
    <div class="field">
      <label for="location">Location</label>
      <input id="location" name="location" type="text" maxlength="100" required value="<?= e($stall['location']) ?>">
    </div>
    <div class="field-row">
      <div class="field">
        <label for="opens">Opens at</label>
        <input id="opens" name="opens_at" type="time" required value="<?= e($hm($stall['opens_at'])) ?>">
      </div>
      <div class="field">
        <label for="closes">Closes at</label>
        <input id="closes" name="closes_at" type="time" required value="<?= e($hm($stall['closes_at'])) ?>">
        <p class="hint">Open all day? Use 12:00 AM to 11:59 PM.</p>
      </div>
    </div>
    <div class="field-row">
      <div class="field">
        <label for="gnum">GCash number</label>
        <input id="gnum" name="gcash_number" type="tel" inputmode="numeric" maxlength="13" required placeholder="09XXXXXXXXX" value="<?= e($stall['gcash_number']) ?>">
      </div>
      <div class="field">
        <label for="gname">Name on the GCash account</label>
        <input id="gname" name="gcash_name" type="text" maxlength="100" required value="<?= e($stall['gcash_name']) ?>">
      </div>
    </div>
    <?php if ($waitingGcash > 0): ?>
      <?= flash_html('info', "{$waitingGcash} GCash order(s) are waiting for payment to the current number. The GCash account can be changed once they are confirmed or cancelled.") ?>
    <?php else: ?>
      <p class="hint">Customers send GCash payments to this number, so check it carefully. The cafeteria office sees every change.</p>
    <?php endif; ?>
    <button class="btn" type="submit">Save details</button>
  </form>
</section>

<section class="card mt" id="gcash-qr">
  <h2>GCash QR code</h2>
  <div class="qr-setting">
    <?php $qrSrc = gcash_qr_url($vid, $stall['gcash_qr_at'] ?? null); ?>
    <div class="qr-frame">
      <?php if ($qrSrc): ?>
        <img src="<?= e($qrSrc) ?>" alt="GCash QR code of <?= e($stall['stall_name']) ?>">
      <?php else: ?>
        <div class="qr-empty"><?= icon('wallet') ?><span>No QR code yet</span></div>
      <?php endif; ?>
    </div>
    <div class="qr-side">
      <p class="muted">Customers paying with GCash see this QR code. They can scan it, or save it and choose <strong>Upload QR</strong> in the GCash app. Use the QR code the GCash app gives you for receiving money, saved as an image.</p>
      <?php if (is_demo()): ?>
        <?= flash_html('info', 'Uploading is turned off in the public demo. Every sample stall has a QR marked SAMPLE that pays no one.') ?>
      <?php else: ?>
        <form method="post" enctype="multipart/form-data" class="qr-upload">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="qr">
          <div class="field">
            <label for="qr">Upload <?= $qrSrc ? 'a new' : 'your' ?> QR code <span class="hint">JPG, PNG or WebP · up to 1 MB</span></label>
            <input id="qr" name="qr" type="file" accept="image/jpeg,image/png,image/webp" required>
          </div>
          <button class="btn" type="submit"><?= icon('check', 'icon-sm') ?>Save QR code</button>
        </form>
      <?php endif; ?>
      <?php if ($qrSrc && !is_demo()): ?>
        <form method="post" class="mt" data-confirm="Remove your GCash QR code? Customers will only see your GCash number.">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="unqr">
          <button class="btn btn-danger btn-small" type="submit"><?= icon('x', 'icon-sm') ?>Remove QR code</button>
        </form>
      <?php endif; ?>
      <p class="hint">Make sure the QR code is for the same GCash account as the number above. The cafeteria office sees every change.</p>
    </div>
  </div>
</section>
<?php page_footer();
