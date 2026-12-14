<?php
require __DIR__ . '/../app/bootstrap.php';

if ($u = current_user()) {
    redirect(home_for($u['role']));
}

$form = ['student_no' => '', 'full_name' => '', 'email' => '', 'mobile_no' => ''];
$errors = [];

if (is_post()) {
    foreach ($form as $k => $_) {
        $form[$k] = post_str($k, $k === 'full_name' || $k === 'email' ? 100 : 20);
    }
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['confirm'] ?? '');

    // Friendly checks first; the database checks the same rules again.
    if ($form['full_name'] === '') {
        $errors[] = 'Enter your full name.';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }
    if ($form['mobile_no'] !== '' && !preg_match('/^09\d{9}$/', $form['mobile_no'])) {
        $errors[] = 'Mobile number must be 11 digits and start with 09.';
    }
    if ($form['student_no'] !== '' && !preg_match('/^[0-9A-Za-z-]{4,20}$/', $form['student_no'])) {
        $errors[] = 'Student number may only contain letters, digits and dashes.';
    }
    if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        $errors[] = 'Password must be at least 8 characters with at least one letter and one number.';
    }
    if ($password !== $confirm) {
        $errors[] = 'The two passwords do not match.';
    }

    $wait = throttle_wait('register_ip', client_ip());
    if (!$errors && $wait) {
        http_response_code(429);
        $errors[] = throttle_message($wait);
    }

    if (!$errors) {
        try {
            $res = db_call('sp_register_user', [
                $form['student_no'], $form['full_name'], $form['email'], $form['mobile_no'],
                password_hash($password, PASSWORD_DEFAULT),
            ], ['user_id']);
            throttle_hit('register_ip', client_ip());
            $row = check_credentials($form['email'], $password);
            if ($row) {
                login_user($row);
            }
            flash('success', 'Account created. Welcome, ' . $form['full_name'] . '!');
            redirect('/index.php');
        } catch (UserError $e) {
            $errors[] = $e->getMessage();
        }
    }
}

page_header('Sign up', ['shell' => 'auth']);
auth_start('Create your account', 'For PUP students and staff. It takes a minute.');
foreach ($errors as $err) {
    echo flash_html('error', $err);
}
?>
<form method="post" novalidate>
      <?= csrf_field() ?>
      <div class="field">
        <label for="full_name">Full name</label>
        <input type="text" id="full_name" name="full_name" value="<?= e($form['full_name']) ?>" autocomplete="name" required maxlength="100">
      </div>
      <div class="field">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="<?= e($form['email']) ?>" autocomplete="email" required maxlength="100">
      </div>
      <div class="field-row">
        <div class="field">
          <label for="student_no">Student number <span class="hint">(optional for staff)</span></label>
          <input type="text" id="student_no" name="student_no" value="<?= e($form['student_no']) ?>" placeholder="2024-00001-MN-0" maxlength="20">
        </div>
        <div class="field">
          <label for="mobile_no">Mobile number <span class="hint">(optional)</span></label>
          <input type="tel" id="mobile_no" name="mobile_no" value="<?= e($form['mobile_no']) ?>" placeholder="09xxxxxxxxx" inputmode="numeric" maxlength="11" autocomplete="tel">
        </div>
      </div>
      <div class="field">
        <label for="password">Password <span class="hint">(8+ characters, a letter and a number)</span></label>
        <input type="password" id="password" name="password" autocomplete="new-password" required minlength="8">
      </div>
      <div class="field">
        <label for="confirm">Confirm password</label>
        <input type="password" id="confirm" name="confirm" autocomplete="new-password" required minlength="8">
      </div>
      <button class="btn btn-block btn-lg" type="submit">Create account</button>
      <p class="fine">Pickup only. GCash or cash. Same-day orders.</p>
    </form>
<p class="auth-alt">Already have an account? <a href="<?= e(url('/login.php')) ?>"><strong>Log in</strong></a></p>
<?php auth_end();
page_footer();
