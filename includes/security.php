<?php
/**
 * CSRF, çıktı kaçışı, giriş kilidi, yönetici oturumu, güvenlik başlıkları.
 */

declare(strict_types=1);

// ── CSRF ─────────────────────────────────────────────────────────────────────
function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . csrf_token() . '">';
}

function csrf_protect(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }
    $sent   = (string) ($_POST['_csrf'] ?? '');
    $stored = (string) ($_SESSION['_csrf'] ?? '');
    if ($sent === '' || $stored === '' || !hash_equals($stored, $sent)) {
        http_response_code(403);
        exit('Oturum doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.');
    }
}

// ── Kaçış ve temizleme ───────────────────────────────────────────────────────
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function clean_text(mixed $value, int $maxLen = 255): string
{
    $s = trim(strip_tags(is_string($value) ? $value : ''));
    return mb_substr($s, 0, $maxLen);
}

function clean_int(mixed $value): int
{
    return is_scalar($value) && preg_match('/^\d+$/', (string) $value) ? (int) $value : 0;
}

function clean_email(mixed $value): string|false
{
    return is_string($value) ? filter_var(trim($value), FILTER_VALIDATE_EMAIL) : false;
}

// ── İstemci IP ───────────────────────────────────────────────────────────────
// Başlıklar istemci tarafından değiştirilebildiği için yalnızca TRUST_PROXY
// açıkken dikkate alınır; aksi halde kilit mekanizması atlatılabilir.
function client_ip(): string
{
    if (TRUST_PROXY) {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR'] as $h) {
            $ip = trim(explode(',', (string) ($_SERVER[$h] ?? ''))[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

// ── Giriş denemesi kilidi ────────────────────────────────────────────────────
function record_login_attempt(string $username, bool $success): void
{
    DB::execute(
        'INSERT INTO login_attempts (ip_address, username, success) VALUES (?, ?, ?)',
        [client_ip(), mb_strtolower($username), $success ? 1 : 0]
    );
}

function failed_attempts_since(string $column, string $value): int
{
    $col = $column === 'username' ? 'username' : 'ip_address';
    return (int) DB::fetchValue(
        "SELECT COUNT(*) FROM login_attempts WHERE $col = ? AND success = 0 AND attempted_at >= ?",
        [$value, date('Y-m-d H:i:s', time() - LOCKOUT_WINDOW)]
    );
}

function is_locked_out(string $username): bool
{
    return failed_attempts_since('ip', client_ip()) >= MAX_LOGIN_ATTEMPTS
        || failed_attempts_since('username', mb_strtolower($username)) >= MAX_LOGIN_ATTEMPTS;
}

// ── Yönetici oturumu ─────────────────────────────────────────────────────────
function admin_login(array $admin): void
{
    session_regenerate_id(true);
    $_SESSION[ADMIN_SESSION_KEY] = [
        'id'       => (int) $admin['id'],
        'username' => $admin['username'],
        'ua'       => hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? ''),
        'at'       => time(),
    ];
    DB::execute('UPDATE admins SET last_login_at = NOW() WHERE id = ?', [$admin['id']]);
}

function admin_logout(): void
{
    unset($_SESSION[ADMIN_SESSION_KEY]);
    session_regenerate_id(true);
}

function current_admin(): ?array
{
    $s = $_SESSION[ADMIN_SESSION_KEY] ?? null;
    if (!$s) {
        return null;
    }
    if (!hash_equals($s['ua'], hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? ''))
        || time() - $s['at'] > SESSION_LIFETIME) {
        admin_logout();
        return null;
    }
    $_SESSION[ADMIN_SESSION_KEY]['at'] = time();
    return $s;
}

function require_admin(): array
{
    $a = current_admin();
    if (!$a) {
        redirect('/admin/login.php');
    }
    return $a;
}

// ── Güvenlik başlıkları ──────────────────────────────────────────────────────
function send_security_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; form-action 'self' https://checkout.stripe.com; frame-ancestors 'none'; base-uri 'self'");
}

// ── Denetim kaydı (yönetici işlemleri) ───────────────────────────────────────
function audit(string $action, string $entityType = '', int $entityId = 0, array $meta = []): void
{
    DB::execute(
        'INSERT INTO audit_log (admin_id, action, entity_type, entity_id, meta) VALUES (?, ?, ?, ?, ?)',
        [
            current_admin()['id'] ?? null,
            $action,
            $entityType ?: null,
            $entityId ?: null,
            $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
        ]
    );
}
