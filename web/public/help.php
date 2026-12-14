<?php
require __DIR__ . '/../app/bootstrap.php';

page_header('Help & ordering rules');
?>
<div class="medium">
  <div class="page-head">
    <h1>How ordering works</h1>
    <p>Everything you need to know about ordering ahead from the stalls on campus.</p>
  </div>

  <div class="grid grid-3 mb-0">
    <div class="card"><span class="pay-logo gcash"><?= icon('search') ?></span><h3 class="mt">1. Choose your food</h3><p class="muted small mb-0">Open a stall that is taking orders and tap + on the dishes you want.</p></div>
    <div class="card"><span class="pay-logo cash"><?= icon('clock') ?></span><h3 class="mt">2. Pick a pickup time</h3><p class="muted small mb-0">Any time today, at least 10 minutes from now and before the stall closes.</p></div>
    <div class="card"><span class="pay-logo gcash"><?= icon('bag') ?></span><h3 class="mt">3. Pay &amp; pick up</h3><p class="muted small mb-0">Show your order number at the stall when the order says Ready.</p></div>
  </div>

  <section class="section" id="payment">
    <h2>Paying with GCash</h2>
    <p>After you place a GCash order, send the exact amount to the stall's GCash number shown on your order page, then enter the 13-digit reference number from your GCash receipt. You can also attach a screenshot.</p>
    <p>You have <strong>15 minutes</strong> to send your payment details. Orders that are not paid in time are cancelled automatically and the food goes back on the menu. The stall starts cooking only after it confirms your payment.</p>
  </section>

  <section class="section" id="cash">
    <h2>Paying in cash</h2>
    <p>Choose “Cash at pickup” and pay at the stall when you collect your order. The stall enters the amount you hand over and gives you your change.</p>
  </section>

  <section class="section" id="cancel">
    <h2>Cancelling an order</h2>
    <p>You can cancel an order yourself while it is still <strong>Pending</strong>. Once the stall starts preparing it, it can no longer be cancelled. If you already paid by GCash, the stall refunds you.</p>
  </section>

  <section class="section" id="unclaimed">
    <h2>Unclaimed orders</h2>
    <p>If you do not pick up an order, the stall can mark it <strong>Unclaimed</strong>. Three unclaimed <em>cash</em> orders within 30 days turn off cash ordering for your account. You can still order with GCash, and the cafeteria office can lift the restriction.</p>
  </section>

  <section class="section" id="limits">
    <h2>Limits</h2>
    <ul class="muted">
      <li>Up to 10 of the same item per order.</li>
      <li>Up to 3 active orders at a time.</li>
      <li>Same-day pickup only. Each stall's servings reset every morning.</li>
    </ul>
  </section>

  <section class="section" id="partners">
    <div class="card">
      <h2>Run a stall on campus?</h2>
      <p class="muted">Stall partners get a live order queue, menu and servings controls, and daily sales reports. Vendor accounts are created by the cafeteria office.</p>
      <a class="btn" href="<?= e(url('/login.php')) ?>"><?= icon('store') ?>Vendor log in</a>
    </div>
  </section>
</div>
<?php page_footer();
