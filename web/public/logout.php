<?php
require __DIR__ . '/../app/bootstrap.php';

// Logging out is a POST (with CSRF token) so other sites cannot log you out.
if (is_post()) {
    logout_user();
    session_start();
    flash('success', 'You have been logged out.');
}
redirect('/index.php');
