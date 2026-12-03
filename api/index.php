<?php

// Vercel serverless entry point for Laravel.
// The deployment filesystem is read-only except /tmp, so:
//  - the sqlite database lives in /tmp (migrated + seeded on cold start;
//    /tmp is per-instance and ephemeral, so demo data resets)
//  - the bootstrap cache and compiled views are written to /tmp

require __DIR__ . '/../vendor/autoload.php';

// Serverless defaults. Set here (not only in vercel.json) so the app boots the
// same way however it is deployed: CLI, git push or dashboard.
foreach ([
    'APP_ENV' => 'production',
    'APP_DEBUG' => 'false',
    'LOG_CHANNEL' => 'stderr',
    'SESSION_DRIVER' => 'cookie',
    'SESSION_SECURE_COOKIE' => 'true',
    'CACHE_STORE' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'APP_MAINTENANCE_DRIVER' => 'file',
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => '/tmp/database.sqlite',
    'VIEW_COMPILED_PATH' => '/tmp/storage/framework/views',
    'APP_SERVICES_CACHE' => '/tmp/vercel-bootstrap/cache/services.php',
    'APP_PACKAGES_CACHE' => '/tmp/vercel-bootstrap/cache/packages.php',
    'APP_CONFIG_CACHE' => '/tmp/vercel-bootstrap/cache/config.php',
    'APP_ROUTES_CACHE' => '/tmp/vercel-bootstrap/cache/routes.php',
    'APP_EVENTS_CACHE' => '/tmp/vercel-bootstrap/cache/events.php',
    'MAIL_MAILER' => 'log',
] as $key => $value) {
    if (getenv($key) === false) {
        putenv("$key=$value");
        $_ENV[$key] = $_SERVER[$key] = $value;
    }
}
if (getenv('APP_URL') === false && !empty($_SERVER['HTTP_HOST'])) {
    $url = 'https://' . $_SERVER['HTTP_HOST'];
    putenv("APP_URL=$url");
    $_ENV['APP_URL'] = $_SERVER['APP_URL'] = $url;
}

// Vercel sits behind a proxy; mark the request as HTTPS so Laravel
// generates https URLs without changing the app's trust config.
if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') {
    $_SERVER['HTTPS'] = 'on';
    $_SERVER['SERVER_PORT'] = 443;
}

@mkdir('/tmp/vercel-bootstrap/cache', 0755, true);
@mkdir('/tmp/storage/framework/views', 0755, true);
@mkdir('/tmp/storage/framework/cache', 0755, true);
@mkdir('/tmp/storage/framework/sessions', 0755, true);
@mkdir('/tmp/storage/logs', 0755, true);
@mkdir('/tmp/storage/app/private', 0755, true);
@mkdir('/tmp/storage/app/public', 0755, true);

$app = require __DIR__ . '/../bootstrap/app.php';
$app->useBootstrapPath('/tmp/vercel-bootstrap');
$app->useStoragePath('/tmp/storage');

$dbPath = $_SERVER['DB_DATABASE'] ?? getenv('DB_DATABASE') ?: '/tmp/database.sqlite';

if (!file_exists($dbPath)) {
    $lock = fopen('/tmp/db-migrate.lock', 'c');
    flock($lock, LOCK_EX);
    if (!file_exists($dbPath)) {
        touch($dbPath);
        $console = $app->make(Illuminate\Contracts\Console\Kernel::class);
        $console->bootstrap();
        $console->call('migrate', ['--seed' => true, '--force' => true]);
    }
    flock($lock, LOCK_UN);
    fclose($lock);
}

$app->handleRequest(Illuminate\Http\Request::capture());
