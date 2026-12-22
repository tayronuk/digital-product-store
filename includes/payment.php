<?php
/**
 * Stripe Checkout entegrasyonu.
 *
 * Kural: lisans anahtarı YALNIZCA ödeme sunucu tarafında doğrulandıktan sonra
 * verilir. Doğrulama iki yoldan gelir:
 *   1) Alıcı dönüş sayfasına geldiğinde oturum Stripe API'sinden sunucu
 *      tarafında yeniden okunur (tarayıcının söylediğine güvenilmez).
 *   2) İmzası doğrulanmış Stripe webhook olayı.
 * Her iki yol da aynı verify_checkout_session() + fulfill_order() adımlarından geçer.
 */

declare(strict_types=1);

final class PaymentError extends RuntimeException {}

function payment_configured(): bool
{
    if (STRIPE_SECRET_KEY === '') {
        return false;
    }
    if (PAYMENT_MODE === 'test') {
        return str_starts_with(STRIPE_SECRET_KEY, 'sk_test_');
    }
    return PAYMENT_MODE === 'live' && str_starts_with(STRIPE_SECRET_KEY, 'sk_live_');
}

function stripe_request(string $method, string $path, array $params = [], array $headers = []): array
{
    if (!payment_configured()) {
        throw new PaymentError('Ödeme yapılandırılmamış ya da mod/anahtar uyuşmuyor.');
    }
    $url = STRIPE_API_BASE . $path;
    $ch  = curl_init();
    $hdr = array_merge(['Authorization: Bearer ' . STRIPE_SECRET_KEY], $headers);
    $opt = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_HTTPHEADER     => $hdr,
    ];
    if ($method === 'POST') {
        $opt[CURLOPT_URL]        = $url;
        $opt[CURLOPT_POST]       = true;
        $opt[CURLOPT_POSTFIELDS] = http_build_query($params);
    } else {
        $opt[CURLOPT_URL] = $params ? $url . '?' . http_build_query($params) : $url;
    }
    curl_setopt_array($ch, $opt);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        throw new PaymentError('Ödeme sağlayıcısına ulaşılamadı: ' . $err);
    }
    $data = json_decode((string) $body, true);
    if (!is_array($data) || $code >= 400) {
        $msg = is_array($data) ? ($data['error']['message'] ?? 'bilinmeyen hata') : 'geçersiz yanıt';
        throw new PaymentError("Stripe hatası ($code): $msg");
    }
    return $data;
}

/** Bekleyen sipariş için Stripe Checkout oturumu açar ve ödeme sayfası adresini döndürür. */
function create_checkout_session(array $order, string $productName, string $tierLabel): string
{
    $session = stripe_request('POST', '/v1/checkout/sessions', [
        'mode'                => 'payment',
        'customer_email'      => $order['email'],
        'client_reference_id' => $order['order_ref'],
        'metadata'            => ['order_ref' => $order['order_ref']],
        'line_items'          => [[
            'quantity'   => 1,
            'price_data' => [
                'currency'     => strtolower($order['currency']),
                'unit_amount'  => to_minor_units($order['total_amount']),
                'product_data' => ['name' => $productName . ' — ' . $tierLabel],
            ],
        ]],
        'success_url' => APP_URL . '/order.php?ref=' . rawurlencode($order['order_ref']) . '&session_id={CHECKOUT_SESSION_ID}',
        'cancel_url'  => APP_URL . '/order.php?ref=' . rawurlencode($order['order_ref']) . '&cancelled=1',
    ], ['Idempotency-Key: checkout-' . $order['order_ref']]);

    if (empty($session['id']) || empty($session['url'])) {
        throw new PaymentError('Stripe oturumu eksik döndü.');
    }
    DB::execute('UPDATE orders SET payment_session_id = ? WHERE id = ? AND status = ?', [$session['id'], $order['id'], 'pending']);
    return (string) $session['url'];
}

/**
 * Stripe oturumunun bu siparişe ait ve tamamen ödenmiş olduğunu doğrular.
 * Tutar, para birimi, sipariş referansı ve oturum kimliği birebir eşleşmelidir.
 */
function verify_checkout_session(array $session, array $order): bool
{
    $checks = [
        ($session['object'] ?? '') === 'checkout.session',
        ($session['id'] ?? '') !== '' && hash_equals((string) $order['payment_session_id'], (string) $session['id']),
        ($session['client_reference_id'] ?? '') === $order['order_ref'],
        ($session['metadata']['order_ref'] ?? '') === $order['order_ref'],
        ($session['status'] ?? '') === 'complete',
        ($session['payment_status'] ?? '') === 'paid',
        (int) ($session['amount_total'] ?? -1) === to_minor_units($order['total_amount']),
        strtolower((string) ($session['currency'] ?? '')) === strtolower($order['currency']),
        // Test modunda canlı ödeme kabul edilmez; canlı modda test ödemesi kabul edilmez.
        (bool) ($session['livemode'] ?? true) === (PAYMENT_MODE === 'live'),
    ];
    return !in_array(false, $checks, true);
}

/** Dönüş sayfasından: oturumu Stripe'tan sunucu tarafında okuyup doğrular, sonra teslim eder. */
function confirm_order_payment(array $order): bool
{
    if ($order['status'] === 'delivered' || $order['status'] === 'paid') {
        return true;
    }
    if ($order['status'] !== 'pending' || empty($order['payment_session_id'])) {
        return false;
    }
    $session = stripe_request('GET', '/v1/checkout/sessions/' . rawurlencode($order['payment_session_id']));
    if (!verify_checkout_session($session, $order)) {
        return false;
    }
    fulfill_order((int) $order['id'], (string) ($session['payment_intent'] ?? ''));
    return true;
}

/**
 * Ödenmiş siparişe anahtar atar. Satır kilidiyle çalışır ve tekrar çağrılması
 * güvenlidir (webhook ve dönüş sayfası aynı anda gelse de tek anahtar verilir).
 * Dönüş: 'delivered' | 'paid' (stok yok, yönetici ataması bekliyor) | 'skipped'
 */
function fulfill_order(int $orderId, string $paymentIntent = ''): string
{
    DB::beginTransaction();
    try {
        $order = DB::fetchOne('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
        if (!$order || !in_array($order['status'], ['pending', 'paid'], true)) {
            DB::commit();
            return 'skipped';
        }
        if ($order['status'] === 'pending') {
            DB::execute(
                "UPDATE orders SET status = 'paid', paid_at = NOW(), payment_intent = NULLIF(?, '') WHERE id = ?",
                [$paymentIntent, $orderId]
            );
        }
        $result = assign_key_locked($order);
        DB::commit();
        return $result;
    } catch (Throwable $e) {
        DB::rollBack();
        throw $e;
    }
}

/** Açık bir işlem içinde, ödenmiş siparişe stoktan bir anahtar bağlar. */
function assign_key_locked(array $order): string
{
    $key = DB::fetchOne(
        "SELECT id FROM license_keys WHERE product_id = ? AND tier_id = ? AND status = 'available' ORDER BY id LIMIT 1 FOR UPDATE",
        [$order['product_id'], $order['tier_id']]
    );
    if (!$key) {
        return 'paid';
    }
    DB::execute("UPDATE license_keys SET status = 'sold', order_id = ?, sold_at = NOW() WHERE id = ?", [$order['id'], $key['id']]);
    DB::execute('INSERT INTO order_keys (order_id, key_id) VALUES (?, ?)', [$order['id'], $key['id']]);
    DB::execute("UPDATE orders SET status = 'delivered', delivered_at = NOW() WHERE id = ?", [$order['id']]);
    DB::execute('UPDATE products SET total_sales = total_sales + 1 WHERE id = ?', [$order['product_id']]);
    return 'delivered';
}

/**
 * Stripe-Signature başlığını doğrular (t=..., v1=HMAC-SHA256("t.payload")).
 * 5 dakikadan eski imzalar tekrar oynatmaya karşı reddedilir.
 */
function verify_stripe_signature(string $payload, string $header, string $secret, int $tolerance = 300, ?int $now = null): bool
{
    if ($secret === '' || $header === '') {
        return false;
    }
    $ts = null;
    $sigs = [];
    foreach (explode(',', $header) as $part) {
        [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
        if ($k === 't' && ctype_digit($v)) {
            $ts = (int) $v;
        } elseif ($k === 'v1') {
            $sigs[] = $v;
        }
    }
    if ($ts === null || !$sigs || abs(($now ?? time()) - $ts) > $tolerance) {
        return false;
    }
    $expected = hash_hmac('sha256', $ts . '.' . $payload, $secret);
    foreach ($sigs as $s) {
        if (hash_equals($expected, $s)) {
            return true;
        }
    }
    return false;
}
