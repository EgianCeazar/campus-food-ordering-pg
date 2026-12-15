<?php
require __DIR__ . '/../app/bootstrap.php';

if ($u = current_user()) {
    redirect(home_for($u['role']));
}

$email = '';
if (is_post()) {
    $email = post_str('email', 100);
    $password = (string) ($_POST['password'] ?? '');

    if ($email !== '' && ($wait = login_locked($email))) {
        http_response_code(429);
        flash('error', throttle_message($wait));
    } elseif ($email === '' || $password === '') {
        flash('error', 'Enter your email and password.');
    } else {
        try {
            $row = check_credentials($email, $password);
            if ($row === null) {
                login_failed($email);
                flash('error', 'Wrong email or password.');
            } elseif ((int) $row['is_active'] !== 1) {
                flash('error', 'This account is disabled. Please contact the cafeteria office.');
            } else {
                // Upgrade old hashes automatically when PHP's default cost changes.
                if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
                    db_call('sp_change_password', [(int) $row['user_id'], password_hash($password, PASSWORD_DEFAULT)]);
                }
                login_succeeded($email);
                login_user($row);
                $next = $_SESSION['after_login'] ?? null;
                unset($_SESSION['after_login']);
                flash('success', 'Welcome, ' . $row['full_name'] . '!');
                // only follow local paths
                if (is_string($next) && str_starts_with($next, '/') && !str_starts_with($next, '//')) {
                    header('Location: ' . $next);
                    exit;
                }
                redirect(home_for($row['role']));
            }
        } catch (UserError $e) {
            flash('error', $e->getMessage());
        }
    }
    // fall through and show the form again (keeps the typed email)
}

page_header('Log in', ['shell' => 'auth']);
auth_start('Welcome back', 'Log in to order ahead and track your food.');
?>
<form method="post" novalidate>
  <?= csrf_field() ?>
  <div class="field">
    <label for="email">Email</label>
    <div class="input-icon"><?= icon('user') ?><input type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="username" placeholder="you@email.com" required autofocus></div>
  </div>
  <div class="field">
    <label for="password">Password</label>
    <div class="input-icon"><?= icon('key') ?><input type="password" id="password" name="password" autocomplete="current-password" placeholder="Your password" required></div>
  </div>
  <button class="btn btn-block btn-lg" type="submit">Log in</button>
</form>
<?php if (is_demo()): ?>
<div class="demo-logins">
  <h2>Try a sample account</h2>
  <p>All use the password <code><?= e(DEMO_PASSWORD) ?></code>. Tap one to fill in the form.</p>
  <?php $groups = ['customer' => 'Customers', 'vendor' => 'Stall owners', 'admin' => 'Admin']; ?>
  <div class="demo-filter">
    <label class="sr-only" for="demo-search">Search sample accounts</label>
    <input type="search" id="demo-search" placeholder="Search by name or stall" autocomplete="off" data-demo-search>
    <div class="demo-tabs" role="group" aria-label="Show accounts">
      <button type="button" data-demo-role="" aria-pressed="true">All</button>
      <?php foreach ($groups as $g => $txt): ?>
        <button type="button" data-demo-role="<?= e($g) ?>" aria-pressed="false"><?= e($txt) ?></button>
      <?php endforeach; ?>
    </div>
  </div>
  <ul class="demo-list" data-demo-list>
    <?php foreach (demo_accounts() as [$group, $label, $name, $mail]): ?>
      <li data-role="<?= e($group) ?>" data-text="<?= e(strtolower("{$name} {$label} {$mail}")) ?>"><button type="button" class="demo-fill" data-email="<?= e($mail) ?>" data-password="<?= e(DEMO_PASSWORD) ?>"><strong><?= e($name) ?></strong><span><?= e($group === 'vendor' ? 'Stall owner · ' . $label : $label) ?></span></button></li>
    <?php endforeach; ?>
  </ul>
  <p class="demo-none" data-demo-none hidden>No sample account matches.</p>
</div>
<?php endif; ?>
<p class="auth-alt">New here? <a href="<?= e(url('/register.php')) ?>"><strong>Create an account</strong></a></p>
<div class="demo-note"><?= icon('store', 'icon-sm inline') ?> <strong>Stall owners and cafeteria staff</strong> log in here too. Vendor accounts are created by the cafeteria office.</div>
<?php auth_end();
page_footer();
