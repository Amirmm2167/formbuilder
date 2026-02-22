<?php
// includes/config.php — Core configuration

// ─── DATABASE ────────────────────────────────────────────────
define('DB_HOST',    'localhost');
define('DB_NAME',    'formbuilder');
define('DB_USER',    'root');
define('DB_PASS',    '');
define('DB_CHARSET', 'utf8mb4');

// ─── APP ─────────────────────────────────────────────────────
define('APP_NAME',   'فرم‌ساز پیشرفته');
define('APP_URL',    'http://localhost/formbuilder');
define('APP_DIR',    __DIR__ . '/..');
define('UPLOAD_DIR', APP_DIR . '/uploads');
define('UPLOAD_URL', APP_URL . '/uploads');

// ─── SECURITY ────────────────────────────────────────────────
define('SESSION_NAME',    'fb_session');
define('CSRF_TOKEN_NAME', 'fb_csrf');
define('COOKIE_RESPONSE', 'fb_responded_');
define('FINGERPRINT_SALT','fb_fp_salt_2025');

// ─── ANTI-SPAM ───────────────────────────────────────────────
define('RATE_LIMIT_SUBMISSIONS', 10);   // per IP per hour
define('RATE_LIMIT_WINDOW',      3600);

// ─── BOT ─────────────────────────────────────────────────────
define('TELEGRAM_API', 'https://api.telegram.org/bot');
define('BALE_API',     'https://tapi.bale.ai/bot');

// ─── HCAPTCHA (works in Iran) ─────────────────────────────────
define('HCAPTCHA_SITE_KEY',   'YOUR_HCAPTCHA_SITE_KEY');
define('HCAPTCHA_SECRET_KEY', 'YOUR_HCAPTCHA_SECRET_KEY');

// ─── Start session ────────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    session_name(SESSION_NAME);
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
    ]);
}
