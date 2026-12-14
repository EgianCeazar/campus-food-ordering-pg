<?php
declare(strict_types=1);

// Settings from environment variables, used when web/config.php does not
// exist (on a host such as Render, where secrets are set in its dashboard).
// The names and meanings match web/config.sample.php.

$env = static function (string $name, ?string $default = null): ?string {
    $v = getenv($name);
    return ($v === false || $v === '') ? $default : $v;
};
$flag = static fn (string $name): bool => in_array(strtolower((string) $env($name, '')), ['1', 'true', 'yes', 'on'], true);

return [
    'db' => [
        'host'     => $env('DB_HOST', '127.0.0.1'),
        'port'     => (int) $env('DB_PORT', '5432'),
        'name'     => $env('DB_NAME', 'postgres'),
        'user'     => $env('DB_USER', 'app_web'),
        'password' => $env('DB_PASSWORD'),
        'sslmode'  => $env('DB_SSLMODE', 'require'),
    ],
    'app' => [
        'name'          => 'Campus Food',
        'timezone'      => 'Asia/Manila',
        'https'         => $flag('APP_HTTPS'),
        'trust_proxy'   => $flag('APP_TRUST_PROXY'),
        'max_upload'    => 3 * 1024 * 1024,
        'debug'         => $flag('APP_DEBUG'),
        'demo'          => $flag('APP_DEMO'),
        'demo_reset_at' => $env('APP_DEMO_RESET_AT', '3:00 AM'),
    ],
];
