<?php
/**
 * Uygulama ayarları. Gizli değerler .env dosyasından veya sunucu ortam
 * değişkenlerinden okunur; bu dosyada hiçbir gerçek anahtar ya da şifre yoktur.
 */

declare(strict_types=1);

date_default_timezone_set('UTC');

// ── .env yükleyici (basit KEY=VALUE) ─────────────────────────────────────────
(function (string $file): void {
    if (!is_file($file) || !is_readable($file)) {
        return;
    }
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = array_map('trim', explode('=', $line, 2));
        if ($v !== '' && ($v[0] === '"' || $v[0] === "'") && substr($v, -1) === $v[0]) {
            $v = substr($v, 1, -1);
        }
        if (getenv($k) === false) {
            putenv("$k=$v");
        }
    }
})(getenv('APP_ENV_FILE') ?: __DIR__ . '/.env');

function env(string $key, string $default = ''): string
{
    $v = getenv($key);
    return ($v === false || $v === '') ? $default : $v;
}

// ── Uygulama ─────────────────────────────────────────────────────────────────
define('APP_ENV',  env('APP_ENV', 'production'));
define('APP_NAME', env('APP_NAME', 'Dijital Mağaza'));
define('APP_URL',  rtrim(env('APP_URL', 'http://localhost:8000'), '/'));
define('SUPPORT_EMAIL', env('SUPPORT_EMAIL', 'destek@example.com'));
define('CURRENCY', strtoupper(env('CURRENCY', 'TRY')));

if (APP_ENV === 'development') {
    ini_set('display_errors', '1');
} else {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', __DIR__ . '/storage/logs/php_errors.log');
}
error_reporting(E_ALL);

// ── Veritabanı ───────────────────────────────────────────────────────────────
define('DB_HOST', env('DB_HOST', '127.0.0.1'));
define('DB_PORT', (int) env('DB_PORT', '3306'));
define('DB_NAME', env('DB_NAME', 'dijital_magaza'));
define('DB_USER', env('DB_USER', 'magaza'));
define('DB_PASS', env('DB_PASS', ''));

// ── Güvenlik ─────────────────────────────────────────────────────────────────
define('SESSION_LIFETIME',   (int) env('SESSION_LIFETIME', '7200'));
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOCKOUT_WINDOW',     900);
define('ADMIN_SESSION_KEY',  '_admin');
// Yalnızca güvenilir bir ters vekil (Cloudflare, nginx) arkasındaysanız 1 yapın.
define('TRUST_PROXY', env('TRUST_PROXY', '0') === '1');

// ── Ödeme (Stripe) ───────────────────────────────────────────────────────────
// PAYMENT_MODE=test iken yalnızca sk_test_ anahtarları kabul edilir ve canlı
// (livemode=true) ödemeler reddedilir.
define('PAYMENT_MODE',          env('PAYMENT_MODE', 'test'));
define('STRIPE_SECRET_KEY',     env('STRIPE_SECRET_KEY', ''));
define('STRIPE_WEBHOOK_SECRET', env('STRIPE_WEBHOOK_SECRET', ''));
define('STRIPE_API_BASE',       rtrim(env('STRIPE_API_BASE', 'https://api.stripe.com'), '/'));

// ── Yollar ───────────────────────────────────────────────────────────────────
define('ROOT_PATH',    __DIR__);
define('INCLUDES',     __DIR__ . '/includes');
define('UPLOADS_PATH', __DIR__ . '/uploads');
define('UPLOADS_URL',  '/uploads');

// ── Oturum ───────────────────────────────────────────────────────────────────
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path'     => '/',
        'secure'   => str_starts_with(APP_URL, 'https://'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string) SESSION_LIFETIME);
    session_name('MAGAZA_SESS');
    session_start();
}

require_once INCLUDES . '/db.php';
require_once INCLUDES . '/security.php';
require_once INCLUDES . '/functions.php';
require_once INCLUDES . '/payment.php';
require_once INCLUDES . '/layout.php';
