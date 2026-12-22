<?php
/**
 * Stripe webhook uç noktası. Stripe panelinde şu olaylar için ekleyin:
 *   checkout.session.completed, checkout.session.async_payment_succeeded
 * İmza doğrulanmadan hiçbir işlem yapılmaz.
 */
declare(strict_types=1);
require_once __DIR__ . '/config.php';

header('Content-Type: application/json');

$payload = (string) file_get_contents('php://input');
$sig     = (string) ($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '');

if (!verify_stripe_signature($payload, $sig, STRIPE_WEBHOOK_SECRET)) {
    http_response_code(400);
    exit('{"error":"invalid signature"}');
}

$event = json_decode($payload, true);
if (!is_array($event) || empty($event['id']) || empty($event['type'])) {
    http_response_code(400);
    exit('{"error":"invalid payload"}');
}

// Aynı olay birden fazla gelebilir; ilk kayıttan sonrakiler yok sayılır.
try {
    DB::execute('INSERT INTO payment_events (event_id, type) VALUES (?, ?)', [$event['id'], $event['type']]);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        exit('{"ok":true,"duplicate":true}');
    }
    throw $e;
}

$handled = ['checkout.session.completed', 'checkout.session.async_payment_succeeded'];
$result  = 'ignored';
try {
    if (in_array($event['type'], $handled, true)) {
        $session = $event['data']['object'] ?? [];
        $order   = DB::fetchOne('SELECT * FROM orders WHERE payment_session_id = ? LIMIT 1', [(string) ($session['id'] ?? '')]);
        // Ödenmemiş (ör. async ödeme bekleniyor) ya da eşleşmeyen oturum: teslim yok.
        $result = ($order && verify_checkout_session($session, $order))
            ? fulfill_order((int) $order['id'], (string) ($session['payment_intent'] ?? ''))
            : 'not_fulfilled';
    }
} catch (Throwable $e) {
    // Kaydı geri al ki Stripe'ın yeniden denemesi işlensin.
    DB::execute('DELETE FROM payment_events WHERE event_id = ?', [$event['id']]);
    error_log('[webhook] ' . $e->getMessage());
    http_response_code(500);
    exit('{"error":"processing failed"}');
}

echo json_encode(['ok' => true, 'result' => $result]);
