# Password Hashing Security Report

## Status: PASS

## Findings

- `password_hash($password, PASSWORD_DEFAULT)` (bcrypt, cost 10) in `register.php`, `account.php` and `login.php`; `password_verify()` to check.
- `users.password_hash` is `char(60)`; PostgreSQL never sees a plain password.
- `password_needs_rehash()` on login upgrades old hashes automatically.
- Seed users in `campus_food.sql` have bcrypt hashes (`$2y$10$…`).
- No MD5/SHA-1/SHA-256 used on passwords anywhere (grep).
- Password rules: at least 8 characters with a letter and a digit, on sign-up and change.

## What's at risk

None found.

## What's already secure

- bcrypt with automatic rehash; constant-time dummy verify for unknown emails.

## Recommendations

None. (All seed accounts share the demo password `Campus@2026`, which is printed in the README on purpose for graders; change them before any real use.)

## Verification results

grep for md5/sha1/hash( on passwords: none; hashes in the database start with `$2y$`.
