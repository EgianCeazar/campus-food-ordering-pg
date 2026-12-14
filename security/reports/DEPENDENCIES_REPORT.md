# Dependencies Security Report

## Status: PASS

## Findings

No package manager: no `composer.json`, `package.json`, `requirements.txt` or vendored libraries. The app uses only PHP 8.4's bundled extensions (`pdo_pgsql`, `mbstring`, `fileinfo`) and PostgreSQL 15+ with the `pg_cron` extension. The Docker image starts from the official `php:8.4-apache` image and adds only `libpq` for `pdo_pgsql`. The README's badges are images from shields.io and are not loaded by the site.

## What's at risk

Only the runtime itself: an unpatched PHP, Apache or PostgreSQL.

## What's already secure

- Zero third-party code; nothing to typosquat or audit.
- On Render the image is rebuilt from the latest `php:8.4-apache` on every deploy; Supabase patches PostgreSQL itself.

## Recommendations

For a local copy, keep PHP 8.4 and PostgreSQL on current patch releases (`winget upgrade PHP.PHP.8.4`, the PostgreSQL installer). Redeploy on Render now and then to pick up a fresh base image.

## Verification results

`git ls-files` contains no lock files or vendor folders.
