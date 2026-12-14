<?php
declare(strict_types=1);

/** Vendor pages: the logged-in vendor and their stall. */
function require_vendor(): array
{
    $me = require_role('vendor');
    if (empty($me['vendor_id'])) {
        page_header('No stall');
        echo '<section class="empty"><h1>No stall yet</h1><p>Your vendor account is not linked to a stall. Please contact the cafeteria office.</p></section>';
        page_footer();
        exit;
    }
    $stall = db_row('SELECT * FROM vw_stalls WHERE vendor_id = ?', [$me['vendor_id']]);
    return [$me, $stall];
}

/**
 * Order actions shared by the vendor queue and the admin live-orders page.
 * Every rule (who may do what, which status may follow which) is checked
 * again by the stored procedures and the trg_orders_bu trigger.
 */
function run_order_action(string $action, int $orderId): string
{
    $actor = user_id();
    switch ($action) {
        case 'confirm_gcash':
            db_call('sp_confirm_gcash', [$orderId, $actor]);
            return "Payment for order #{$orderId} confirmed. You can start preparing it.";
        case 'prepare':
            db_call('sp_update_order_status', [$orderId, $actor, 'Preparing']);
            return "Order #{$orderId} is now being prepared.";
        case 'ready':
            db_call('sp_update_order_status', [$orderId, $actor, 'Ready']);
            return "Order #{$orderId} is ready for pickup. The customer can see it now.";
        case 'complete':
            db_call('sp_update_order_status', [$orderId, $actor, 'Completed']);
            return "Order #{$orderId} completed.";
        case 'unclaimed':
            db_call('sp_update_order_status', [$orderId, $actor, 'Unclaimed']);
            return "Order #{$orderId} marked Unclaimed.";
        case 'collect_cash':
            $given = filter_var($_POST['amount'] ?? null, FILTER_VALIDATE_FLOAT);
            if ($given === false || $given <= 0) {
                throw new UserError('Enter the amount of cash the customer handed over.');
            }
            $res = db_call('sp_collect_cash', [$orderId, $actor, number_format($given, 2, '.', '')], ['change']);
            return "Order #{$orderId} paid and completed. Cash received " . peso($given) . ' · give change ' . peso($res['out']['change']) . '.';
        case 'cancel':
            $reason = post_str('reason', 200) ?: 'Cancelled by the stall';
            db_call('sp_cancel_order', [$orderId, $actor, $reason]);
            return "Order #{$orderId} cancelled. Its items were returned to your stock.";
    }
    throw new UserError('Unknown action.');
}

/** One order ticket with the buttons that make sense for its state. */
function render_ticket(array $o, bool $showStall = false): void
{
    $id = (int) $o['order_id'];
    $status = $o['order_status'];
    $gcash = $o['method'] === 'gcash';
    $paid = $o['payment_status'] === 'Paid';
    $pickupPassed = strtotime($o['pickup_time']) < time();
    $late = $pickupPassed && $status !== 'Ready';
    $deadline = strtotime($o['created_at']) + 15 * 60;

    $form = function (string $action, string $label, string $cls = 'btn btn-small', string $confirm = '', string $extra = '') use ($id): string {
        return '<form method="post"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field()
            . '<input type="hidden" name="order_id" value="' . $id . '">'
            . '<input type="hidden" name="action" value="' . e($action) . '">' . $extra
            . '<button class="' . e($cls) . '" type="submit">' . e($label) . '</button></form>';
    };
    $cancel = fn (string $reason, string $label = 'Cancel') => $form('cancel', $label, 'btn btn-danger btn-small',
        "Cancel order #{$id}?", '<input type="hidden" name="reason" value="' . e($reason) . '">');
    ?>
    <article class="ticket<?= $late ? ' late' : '' ?>" data-order-id="<?= $id ?>">
      <div class="ticket-head">
        <a class="ticket-no" href="<?= e(url('/order.php', ['id' => $id])) ?>">#<?= $id ?></a>
        <span class="price"><?= peso($o['total_amount']) ?></span>
      </div>
      <div class="ticket-items"><?= e($o['items']) ?></div>
      <div class="ticket-meta">
        <span><?= icon('user') ?><?= e($o['customer']) ?></span>
        <?php if ($showStall): ?><span><?= icon('store') ?><?= e($o['stall_name'] ?? '') ?></span><?php endif; ?>
        <span><?= icon('clock') ?>pickup <?= e(fmt_time($o['pickup_time'])) ?><?= $late ? ' <span class="late-tag">late</span>' : '' ?></span>
        <span><?= payment_badge($o['method'], $o['payment_status']) ?></span>
      </div>

      <?php if ($status === 'Pending' && $gcash && !$paid && !$o['gcash_ref_no']): ?>
        <div class="note">Waiting for the customer's GCash payment. Auto-cancels in <span class="countdown" data-deadline="<?= $deadline ?>"></span>.</div>
      <?php elseif ($status === 'Pending' && $gcash && !$paid): ?>
        <div class="note">
          Check your GCash app for <strong><?= peso($o['total_amount']) ?></strong>
          · ref <strong><?= e($o['gcash_ref_no']) ?></strong> from <?= e($o['payer_mobile']) ?>.
          <?php if ($o['has_receipt']): ?><a href="<?= e(url('/receipt.php', ['order' => $id])) ?>" target="_blank" rel="noopener">View screenshot</a>.<?php endif; ?>
          Auto-cancels in <span class="countdown" data-deadline="<?= $deadline ?>"></span>.
        </div>
      <?php endif; ?>

      <div class="ticket-actions">
        <?php
        if ($status === 'Pending') {
            if ($gcash && !$paid) {
                if ($o['gcash_ref_no']) {
                    echo $form('confirm_gcash', 'Payment received', 'btn btn-green btn-small', "Confirm you received " . peso($o['total_amount']) . " with ref {$o['gcash_ref_no']}?");
                    echo $cancel('GCash payment not received', 'Not received · cancel');
                } else {
                    echo $cancel('Cancelled by the stall');
                }
            } else {
                echo $form('prepare', 'Start preparing', 'btn btn-small');
                echo $cancel($paid ? 'Cancelled by the stall (refund due)' : 'Cancelled by the stall');
            }
        } elseif ($status === 'Preparing') {
            echo $form('ready', 'Ready for pickup', 'btn btn-green btn-small');
        } elseif ($status === 'Ready') {
            if ($gcash || $paid) {
                echo $form('complete', 'Picked up', 'btn btn-green btn-small');
            } else {
                $fid = 'cash' . $id;
                echo '<form method="post">' . csrf_field()
                    . '<input type="hidden" name="order_id" value="' . $id . '"><input type="hidden" name="action" value="collect_cash">'
                    . '<label class="sr-only" for="' . $fid . '">Cash received</label>'
                    . '<input class="cash-input" type="number" step="0.01" min="' . e($o['total_amount']) . '" id="' . $fid . '" name="amount" placeholder="Cash ₱" data-total="' . e($o['total_amount']) . '" required>'
                    . '<button class="btn btn-green btn-small" type="submit">Collect &amp; complete</button>'
                    . '<span class="small muted" data-change-for="' . $fid . '"></span></form>';
            }
            if ($pickupPassed) {
                echo $form('unclaimed', 'Not picked up', 'btn btn-danger btn-small', "Mark order #{$id} as Unclaimed? This counts against the customer.");
            }
        }
        ?>
      </div>
    </article>
    <?php
}
