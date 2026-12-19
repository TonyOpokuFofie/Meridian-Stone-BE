<?php
// api/config.php — reads from environment. Secrets never live in this file.
// Locally: copy .env.example to .env (gitignored).
// On your host: set the same keys via the environment panel.

function ms_load_env(string $file): void {
    if (!is_readable($file)) return;
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        $eq = strpos($line, '=');
        if ($eq === false) continue;
        $k = trim(substr($line, 0, $eq));
        $v = trim(substr($line, $eq + 1));
        $v = trim($v, "\"'");
        if ($k !== '' && getenv($k) === false) putenv("$k=$v");
    }
}
ms_load_env(__DIR__ . '/.env');

function env_req(string $key, ?int $minLen = null): string {
    $v = getenv($key);
    if ($v === false || $v === '') {
        throw new RuntimeException("Missing env var: $key");
    }
    if ($minLen !== null && strlen($v) < $minLen) {
        throw new RuntimeException("Env var $key must be at least $minLen chars");
    }
    return $v;
}

$jwtSecret = env_req('JWT_SECRET', 32);

return [
    'db_host'    => getenv('DB_HOST') ?: 'localhost',
    'db_name'    => getenv('DB_NAME') ?: 'meridian',
    'db_user'    => getenv('DB_USER') ?: 'ms_app',
    'db_pass'    => getenv('DB_PASS') ?: '',
    'jwt_secret' => $jwtSecret,
    'allowed_origins' => array_values(array_filter(array_map('trim',
        explode(',', getenv('ALLOWED_ORIGINS') ?: 'http://localhost:8080,http://localhost:8081')))),
    'timezone'   => getenv('TIMEZONE') ?: 'Europe/London',
    'site_url'   => getenv('SITE_URL') ?: 'http://localhost:8080',
    'admin_url'  => getenv('ADMIN_URL') ?: 'http://localhost:8081/admin.html',
    'public_api_url' => getenv('PUBLIC_API_URL') ?: 'http://localhost:8000',
    'office_address' => getenv('OFFICE_ADDRESS') ?: '',
    'notify_email' => getenv('NOTIFY_EMAIL') ?: '',
    'mail' => [
        'resend_key' => getenv('RESEND_KEY') ?: '',
        'from'       => getenv('MAIL_FROM') ?: 'Meridian & Stone <no-reply@localhost>',
        'reply_to'   => getenv('MAIL_REPLY_TO') ?: '',
    ],
];