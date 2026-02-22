<?php
// includes/db.php — PDO singleton + all helper functions
require_once __DIR__ . '/config.php';

// ═══════════════════════════════════════════════════════════
// DATABASE
// ═══════════════════════════════════════════════════════════
function db(): PDO {
    static $pdo = null;
    if (!$pdo) {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

function dbq(string $sql, array $params = []): PDOStatement {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function dbRow(string $sql, array $params = []): ?array {
    $r = dbq($sql, $params)->fetch();
    return $r ?: null;
}

function dbAll(string $sql, array $params = []): array {
    return dbq($sql, $params)->fetchAll();
}

function dbInsert(string $table, array $data): int {
    $cols = implode(',', array_keys($data));
    $vals = implode(',', array_fill(0, count($data), '?'));
    dbq("INSERT INTO `$table` ($cols) VALUES ($vals)", array_values($data));
    return (int) db()->lastInsertId();
}

function dbUpdate(string $table, array $data, string $where, array $whereParams = []): int {
    $set = implode(',', array_map(fn($k) => "`$k`=?", array_keys($data)));
    $st  = dbq("UPDATE `$table` SET $set WHERE $where", [...array_values($data), ...$whereParams]);
    return $st->rowCount();
}

// ═══════════════════════════════════════════════════════════
// CSRF
// ═══════════════════════════════════════════════════════════
function csrfToken(): string {
    if (empty($_SESSION[CSRF_TOKEN_NAME])) {
        $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
    }
    return $_SESSION[CSRF_TOKEN_NAME];
}

function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . csrfToken() . '">';
}

function csrfCheck(): void {
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals(csrfToken(), $token)) {
        jsonError('خطای امنیتی CSRF.', 403);
    }
}

// ═══════════════════════════════════════════════════════════
// AUTH
// ═══════════════════════════════════════════════════════════
function currentAdmin(): ?array {
    return $_SESSION['admin'] ?? null;
}

function requireAdmin(): array {
    $admin = currentAdmin();
    if (!$admin) {
        if (isAjax()) jsonError('دسترسی نیاز به ورود دارد.', 401);
        header('Location: ' . APP_URL . '/admin/login.php'); exit;
    }
    return $admin;
}

function requireSuperAdmin(): array {
    $admin = requireAdmin();
    if ($admin['role'] !== 'superadmin') {
        if (isAjax()) jsonError('دسترسی محدود.', 403);
        die('دسترسی محدود.');
    }
    return $admin;
}

// ═══════════════════════════════════════════════════════════
// RESPONSES / JSON
// ═══════════════════════════════════════════════════════════
function jsonOut(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function jsonOk(array $data = [], string $msg = ''): void {
    jsonOut(['success' => true, 'message' => $msg] + $data);
}

function jsonError(string $msg, int $code = 400): void {
    jsonOut(['success' => false, 'message' => $msg], $code);
}

function isAjax(): bool {
    return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest'
        || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
}

// ═══════════════════════════════════════════════════════════
// SANITIZE / VALIDATE
// ═══════════════════════════════════════════════════════════
function clean(string $v): string {
    return trim(htmlspecialchars($v, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

function slug(string $s): string {
    $s = mb_strtolower(trim($s));
    $s = preg_replace('/[\s_]+/', '-', $s);
    $s = preg_replace('/[^a-z0-9\-\x{0600}-\x{06FF}]/u', '', $s);
    return trim($s, '-') ?: 'form-' . substr(uniqid(), -6);
}

function uuid(): string {
    return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000, mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff));
}

function browserFingerprint(): string {
    $ua  = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $lang= $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '';
    $ip  = clientIp();
    return hash('sha256', FINGERPRINT_SALT . $ua . $lang . substr($ip, 0, 16));
}

function clientIp(): string {
    foreach (['HTTP_X_FORWARDED_FOR','HTTP_CLIENT_IP','REMOTE_ADDR'] as $k) {
        if (!empty($_SERVER[$k])) {
            $ip = trim(explode(',', $_SERVER[$k])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
        }
    }
    return '0.0.0.0';
}

// ═══════════════════════════════════════════════════════════
// ANTI-SPAM
// ═══════════════════════════════════════════════════════════
function checkSpam(array $form): ?string {
    $ip = clientIp();
    $fp = browserFingerprint();

    // IP block list
    $blocked = dbRow('SELECT id FROM spam_log WHERE ip_address=? AND form_id IS NULL LIMIT 1', [$ip]);
    if ($blocked) return 'آی‌پی شما مسدود شده است.';

    if ($form['limit_per_ip']) {
        $exists = dbRow(
            'SELECT id FROM responses WHERE form_id=? AND ip_address=? AND status != ?',
            [$form['id'], $ip, 'partial']
        );
        if ($exists) return 'شما قبلاً این فرم را پر کرده‌اید (IP).';
    }

    if ($form['limit_per_cookie']) {
        $cookieKey = COOKIE_RESPONSE . $form['id'];
        if (!empty($_COOKIE[$cookieKey])) return 'شما قبلاً این فرم را پر کرده‌اید.';
        // Check fingerprint in DB
        $exists = dbRow(
            'SELECT id FROM responses WHERE form_id=? AND fingerprint=? AND status != ?',
            [$form['id'], $fp, 'partial']
        );
        if ($exists) return 'شما قبلاً این فرم را پر کرده‌اید (مرورگر).';
    }

    // Rate limit
    $recent = dbRow(
        'SELECT COUNT(*) cnt FROM responses WHERE form_id=? AND ip_address=? AND started_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)',
        [$form['id'], $ip]
    );
    if (($recent['cnt'] ?? 0) >= RATE_LIMIT_SUBMISSIONS) {
        return 'تعداد درخواست‌های شما بیش از حد مجاز است.';
    }

    return null;
}

function verifyCaptcha(string $token): bool {
    $resp = file_get_contents('https://hcaptcha.com/siteverify', false, stream_context_create([
        'http' => [
            'method'  => 'POST',
            'header'  => 'Content-Type: application/x-www-form-urlencoded',
            'content' => http_build_query(['secret' => HCAPTCHA_SECRET_KEY, 'response' => $token]),
        ]
    ]));
    $data = json_decode($resp, true);
    return !empty($data['success']);
}

// ═══════════════════════════════════════════════════════════
// BOT NOTIFICATIONS
// ═══════════════════════════════════════════════════════════
function sendBotNotification(array $form, array $response, array $answers): void {
    $tpl = $form['notify_message_tpl'] ?: "📋 پاسخ جدید در فرم: {form_title}\n🆔 کد: {response_id}\n⏰ زمان: {time}";
    $msg = str_replace(
        ['{form_title}', '{response_id}', '{time}'],
        [$form['title'], $response['uuid'], date('Y-m-d H:i:s')],
        $tpl
    );

    if ($form['telegram_bot_token'] && $form['telegram_chat_id']) {
        @file_get_contents(TELEGRAM_API . $form['telegram_bot_token'] . '/sendMessage?' . http_build_query([
            'chat_id' => $form['telegram_chat_id'],
            'text'    => $msg,
            'parse_mode' => 'HTML',
        ]));
    }

    if ($form['bale_bot_token'] && $form['bale_chat_id']) {
        @file_get_contents(BALE_API . $form['bale_bot_token'] . '/sendMessage?' . http_build_query([
            'chat_id' => $form['bale_chat_id'],
            'text'    => $msg,
        ]));
    }
}

// ═══════════════════════════════════════════════════════════
// FORM HELPERS
// ═══════════════════════════════════════════════════════════
function getForm(string $slugOrId): ?array {
    if (is_numeric($slugOrId)) {
        return dbRow('SELECT * FROM forms WHERE id=?', [(int)$slugOrId]);
    }
    return dbRow('SELECT * FROM forms WHERE slug=? OR uuid=?', [$slugOrId, $slugOrId]);
}

function getFormQuestions(int $formId): array {
    $questions = dbAll(
        'SELECT * FROM questions WHERE form_id=? ORDER BY page, sort_order',
        [$formId]
    );
    foreach ($questions as &$q) {
        $q['options'] = dbAll('SELECT * FROM question_options WHERE question_id=? ORDER BY sort_order', [$q['id']]);
        $q['conditions'] = $q['conditions'] ? json_decode($q['conditions'], true) : [];
    }
    return $questions;
}

function saveFormVersion(int $formId, int $adminId, string $note = ''): void {
    $form      = getForm((string)$formId);
    $questions = getFormQuestions($formId);
    $snapshot  = json_encode(['form' => $form, 'questions' => $questions], JSON_UNESCAPED_UNICODE);
    dbInsert('form_versions', [
        'form_id'    => $formId,
        'version'    => $form['version'],
        'snapshot'   => $snapshot,
        'changed_by' => $adminId,
        'note'       => $note,
    ]);
}

function questionTypeLabel(string $type): string {
    return [
        'short_text'   => 'متن کوتاه',    'long_text'   => 'متن بلند',
        'email'        => 'ایمیل',         'phone'       => 'تلفن',
        'number'       => 'عدد',           'url'         => 'لینک',
        'radio'        => 'تک‌انتخابی',    'checkbox'    => 'چندانتخابی',
        'dropdown'     => 'منوی کشویی',    'likert'      => 'لیکرت',
        'rating'       => 'امتیاز ستاره',  'linear_scale'=> 'مقیاس خطی',
        'matrix'       => 'ماتریس',        'date'        => 'تاریخ',
        'time'         => 'ساعت',          'datetime'    => 'تاریخ و ساعت',
        'file_upload'  => 'آپلود فایل',    'signature'   => 'امضا',
        'section_break'=> 'جداکننده',      'statement'   => 'متن توضیحی',
    ][$type] ?? $type;
}

function questionTypeIcon(string $type): string {
    return [
        'short_text'   => '✏️', 'long_text'    => '📝', 'email'        => '📧',
        'phone'        => '📱', 'number'       => '🔢', 'url'          => '🔗',
        'radio'        => '🔘', 'checkbox'     => '☑️', 'dropdown'     => '📋',
        'likert'       => '📊', 'rating'       => '⭐', 'linear_scale' => '📏',
        'matrix'       => '🔲', 'date'         => '📅', 'time'         => '🕐',
        'datetime'     => '🗓️', 'file_upload'  => '📎', 'signature'    => '✍️',
        'section_break'=> '➖', 'statement'    => '💬',
    ][$type] ?? '❓';
}

// Answer piping: replace {{Q_key}} with previous answers
function pipingReplace(string $text, array $previousAnswers): string {
    return preg_replace_callback('/\{\{([^}]+)\}\}/', function($m) use ($previousAnswers) {
        return $previousAnswers[$m[1]] ?? $m[0];
    }, $text);
}

// ═══════════════════════════════════════════════════════════
// DATE / TIME
// ═══════════════════════════════════════════════════════════
function persianDate(string $date = null): string {
    // Simple Gregorian → Jalali for display
    $ts = $date ? strtotime($date) : time();
    return date('Y-m-d H:i', $ts); // Placeholder: replace with a Jalali library if needed
}
