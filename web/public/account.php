<?php
require __DIR__ . '/../app/bootstrap.php';
$me = require_role();

$profile = db_row('SELECT * FROM vw_user_profile WHERE user_id = ?', [user_id()]);
if (!$profile) {
    logout_user();
    redirect('/login.php');
}

if (is_post()) {
    handle(function () use ($profile) {
        if (is_demo()) {
            throw new UserError('Password changes are turned off in the demo, so the sample accounts keep working for everyone.');
        }
        $current = (string) ($_POST['current'] ?? '');
        $new     = (string) ($_POST['new'] ?? '');
        $confirm = (string) ($_POST['confirm'] ?? '');
        if ($wait = throttle_wait('password', (string) user_id())) {
            throw new UserError(throttle_message($wait));
        }
        if (check_credentials($profile['email'], $current) === null) {
            throttle_hit('password', (string) user_id());
            throw new UserError('Your current password is wrong.');
        }
        if (strlen($new) < 8 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) {
            throw new UserError('New password must be at least 8 characters with a letter and a number.');
        }
        if ($new !== $confirm) {
            throw new UserError('The two new passwords do not match.');
        }
        db_call('sp_change_password', [user_id(), password_hash($new, PASSWORD_DEFAULT)]);
        session_regenerate_id(true);
        return 'Password changed.';
    }, '/account.php');
}

page_header('My account');
?>
<div class="page-head row">
  <span class="avatar avatar-lg"><?= e(initials($profile['full_name'])) ?></span>
  <div><h1><?= e($profile['full_name']) ?></h1><p><?= e(ucfirst($profile['role'])) ?> account · member since <?= e(date('F Y', strtotime($profile['created_at']))) ?></p></div>
</div>
<div class="grid grid-2">
  <section class="card">
    <h2>Profile</h2>
    <dl class="kv">
      <dt>Name</dt><dd><?= e($profile['full_name']) ?></dd>
      <dt>Email</dt><dd><?= e($profile['email']) ?></dd>
      <?php if ($profile['student_no']): ?><dt>Student no.</dt><dd><?= e($profile['student_no']) ?></dd><?php endif; ?>
      <dt>Mobile</dt><dd><?= e($profile['mobile_no'] ?: '—') ?></dd>
      <dt>Account type</dt><dd><?= e(ucfirst($profile['role'])) ?></dd>
      <dt>Member since</dt><dd><?= e(date('F j, Y', strtotime($profile['created_at']))) ?></dd>
    </dl>
    <?php if ($profile['role'] === 'customer'): ?>
      <hr class="sep">
      <h3>Cash ordering</h3>
      <?php if ((int) $profile['cash_allowed'] === 1): ?>
        <p class="row"><span class="badge badge-open">Allowed</span>
        <span class="muted small">Unclaimed cash orders in the last 30 days: <?= (int) $profile['unclaimed_cash_30d'] ?> of 3.</span></p>
      <?php else: ?>
        <?= flash_html('error', 'Cash ordering is suspended: you had ' . (int) $profile['unclaimed_cash_30d'] . ' unclaimed cash orders in 30 days. You can still order with GCash. Ask the cafeteria office to lift the penalty.') ?>
      <?php endif; ?>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>Change password</h2>
    <?php if (is_demo()): ?>
    <p>Password changes are turned off in this demo, so the sample accounts keep working for everyone.</p>
    <?php else: ?>
    <form method="post" novalidate>
      <?= csrf_field() ?>
      <div class="field">
        <label for="current">Current password</label>
        <input type="password" id="current" name="current" autocomplete="current-password" required>
      </div>
      <div class="field">
        <label for="new">New password <span class="hint">(8+ characters, a letter and a number)</span></label>
        <input type="password" id="new" name="new" autocomplete="new-password" required minlength="8">
      </div>
      <div class="field">
        <label for="confirm">Confirm new password</label>
        <input type="password" id="confirm" name="confirm" autocomplete="new-password" required minlength="8">
      </div>
      <button class="btn" type="submit">Change password</button>
    </form>
    <?php endif; ?>
  </section>
</div>
<?php page_footer();
