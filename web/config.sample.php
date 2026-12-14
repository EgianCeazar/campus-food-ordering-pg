<?php
// Copy this file to config.php and fill in your own values.
// config.php is private: never commit it or put it inside public/.
//
// On a host without files of your own (Render), skip config.php and set
// environment variables instead; app/config_env.php reads them:
//   DB_HOST  DB_PORT  DB_NAME  DB_USER  DB_PASSWORD  DB_SSLMODE
//   APP_HTTPS  APP_TRUST_PROXY  APP_DEMO  APP_DEBUG  APP_DEMO_RESET_AT
return [
    'db' => [
        'host'     => '127.0.0.1',
        'port'     => 5432,
        'name'     => 'postgres',        // the database that holds the campus_food schema
        // The restricted role created by section 8 of campus_food.sql.
        // It can only CALL the API procedures and SELECT the views.
        'user'     => 'app_web',
        'password' => 'CHANGE_ME',
        // 'require' for a cloud database such as Supabase; 'prefer' locally.
        'sslmode'  => 'prefer',
    ],
    'app' => [
        'name'          => 'Campus Food',
        'timezone'      => 'Asia/Manila',
        // Set to true when the site is served over HTTPS (secure session cookie).
        'https'         => false,
        // Behind a host's proxy (Render): take the visitor's IP from Cloudflare's
        // CF-Connecting-IP header, else the last X-Forwarded-For entry. Leave
        // false when nothing sits in front of the site (anyone could fake them).
        'trust_proxy'   => false,
        // GCash receipts: max upload size in bytes (the database allows 3 MB).
        'max_upload'    => 3 * 1024 * 1024,
        // Show full database errors on screen (development only!).
        'debug'         => false,
        // Public demo: shows a banner and the sample logins, turns off password
        // changes and receipt uploads. Pair it with the nightly reset job:
        //   CALL campus_food.sp_schedule_demo_reset(true);
        'demo'          => false,
        'demo_reset_at' => '3:00 AM',
    ],
];
