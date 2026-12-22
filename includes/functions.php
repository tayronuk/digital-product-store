<?php
/**
 * Genel yardımcılar: ayarlar, para birimi, ürün/sipariş sorguları, yorumlar.
 */

declare(strict_types=1);

function get_setting(string $key, string $default = ''): string
{
    static $cache = [];
    if (!array_key_exists($key, $cache)) {
        $v = DB::fetchValue('SELECT `value` FROM settings WHERE `key` = ?', [$key]);
        $cache[$key] = ($v === false || $v === null) ? $default : (string) $v;
    }
    return $cache[$key];
}

// ── Para ─────────────────────────────────────────────────────────────────────
function format_money(float|string $amount, string $currency = CURRENCY): string
{
    $n = (float) $amount;
    return match ($currency) {
        'TRY'   => number_format($n, 2, ',', '.') . ' ₺',
        'USD'   => '$' . number_format($n, 2),
        'EUR'   => '€' . number_format($n, 2, ',', '.'),
        default => number_format($n, 2) . ' ' . $currency,
    };
}

/** Stripe en küçük birim ister (kuruş/sent). Ondalık hatası olmaması için string üzerinden çevrilir. */
function to_minor_units(string|float $amount): int
{
    return (int) round(((float) $amount) * 100);
}

// ── Ürün durumu ──────────────────────────────────────────────────────────────
const PRODUCT_STATUSES = ['available' => 'Satışta', 'coming_soon' => 'Yakında', 'unavailable' => 'Satışa kapalı'];

function status_label(string $status): string
{
    return PRODUCT_STATUSES[$status] ?? $status;
}

function status_badge(string $status): string
{
    $s = array_key_exists($status, PRODUCT_STATUSES) ? $status : 'unavailable';
    return '<span class="badge badge-' . $s . '">' . e(status_label($s)) . '</span>';
}

const ORDER_STATUSES = [
    'pending'   => 'Ödeme bekleniyor',
    'paid'      => 'Ödendi, teslim bekliyor',
    'delivered' => 'Teslim edildi',
    'refunded'  => 'İade edildi',
    'cancelled' => 'İptal',
];

function order_status_label(string $s): string
{
    return ORDER_STATUSES[$s] ?? $s;
}

// ── Ürünler ──────────────────────────────────────────────────────────────────
function product_list(array $where = [], array $params = [], int $limit = 0): array
{
    $where[] = 'p.is_active = 1';
    $sql = 'SELECT p.*, c.name AS category_name, c.slug AS category_slug, MIN(pt.price) AS min_price
            FROM products p
            JOIN categories c ON c.id = p.category_id
            LEFT JOIN product_tiers pt ON pt.product_id = p.id
            WHERE ' . implode(' AND ', $where) . '
            GROUP BY p.id
            ORDER BY p.sort_order, p.id';
    if ($limit > 0) {
        $sql .= ' LIMIT ' . $limit;
    }
    return DB::fetchAll($sql, $params);
}

function get_product_by_slug(string $slug): array|false
{
    return DB::fetchOne(
        'SELECT p.*, c.name AS category_name, c.slug AS category_slug
         FROM products p JOIN categories c ON c.id = p.category_id
         WHERE p.slug = ? AND p.is_active = 1 LIMIT 1',
        [$slug]
    );
}

function get_product_tiers(int $productId): array
{
    return DB::fetchAll('SELECT * FROM product_tiers WHERE product_id = ? ORDER BY sort_order, id', [$productId]);
}

function available_key_count(int $productId, int $tierId): int
{
    return (int) DB::fetchValue(
        "SELECT COUNT(*) FROM license_keys WHERE product_id = ? AND tier_id = ? AND status = 'available'",
        [$productId, $tierId]
    );
}

// ── Sipariş erişim anahtarı ──────────────────────────────────────────────────
// Ham değer yalnızca alıcıya gösterilir (oturum + özel bağlantı); veritabanında
// SHA-256 özeti tutulur.
function new_order_ref(): string
{
    return 'ORD-' . strtoupper(bin2hex(random_bytes(5)));
}

function new_access_token(): string
{
    return bin2hex(random_bytes(24));
}

function token_hash(string $token): string
{
    return hash('sha256', $token);
}

function remember_order_token(string $ref, string $token): void
{
    $_SESSION['order_tokens'][$ref] = $token;
}

/** Siparişi yalnızca doğru erişim anahtarıyla döndürür. */
function order_for_buyer(string $ref, string $token): array|false
{
    if ($ref === '' || $token === '') {
        return false;
    }
    $order = DB::fetchOne(
        'SELECT o.*, p.name AS product_name, p.slug AS product_slug, pt.label AS tier_label
         FROM orders o
         JOIN products p ON p.id = o.product_id
         JOIN product_tiers pt ON pt.id = o.tier_id
         WHERE o.order_ref = ? LIMIT 1',
        [$ref]
    );
    if (!$order || !hash_equals($order['access_token_hash'], token_hash($token))) {
        return false;
    }
    return $order;
}

function order_keys(int $orderId): array
{
    return DB::fetchAll(
        'SELECT lk.key_value FROM order_keys ok JOIN license_keys lk ON lk.id = ok.key_id WHERE ok.order_id = ? ORDER BY ok.id',
        [$orderId]
    );
}

// ── Yorumlar ─────────────────────────────────────────────────────────────────
function product_reviews(int $productId): array
{
    return DB::fetchAll(
        'SELECT * FROM reviews WHERE product_id = ? AND is_visible = 1 ORDER BY is_demo ASC, created_at DESC LIMIT 50',
        [$productId]
    );
}

/** Ortalama puan yalnızca doğrulanmış (demo olmayan) yorumlardan hesaplanır. */
function verified_rating(int $productId): array
{
    $row = DB::fetchOne(
        'SELECT COUNT(*) AS n, AVG(rating) AS avg FROM reviews WHERE product_id = ? AND is_visible = 1 AND is_demo = 0',
        [$productId]
    );
    return ['count' => (int) ($row['n'] ?? 0), 'avg' => $row['avg'] !== null ? round((float) $row['avg'], 1) : null];
}

function stars(int $rating): string
{
    $rating = max(0, min(5, $rating));
    return '<span class="stars" aria-label="5 üzerinden ' . $rating . '">' . str_repeat('★', $rating) . str_repeat('☆', 5 - $rating) . '</span>';
}

// ── Görsel yükleme ───────────────────────────────────────────────────────────
function upload_product_image(array $file): string|false
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024) {
        return false;
    }
    // Tarayıcının bildirdiği türe değil, dosya içeriğine bakılır.
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if ($ext === null) {
        return false;
    }
    $name = bin2hex(random_bytes(12)) . '.' . $ext;
    return move_uploaded_file($file['tmp_name'], UPLOADS_PATH . '/' . $name) ? $name : false;
}

// ── Diğer ────────────────────────────────────────────────────────────────────
function redirect(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function take_flash(): array
{
    $m = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $m;
}

function make_slug(string $text): string
{
    $tr   = ['ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u', 'İ' => 'i'];
    $text = strtr(mb_strtolower(trim($text)), $tr);
    $text = preg_replace('/[^a-z0-9\s-]/', '', $text);
    return trim((string) preg_replace('/[\s-]+/', '-', $text), '-');
}
