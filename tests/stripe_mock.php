<?php
/**
 * Testler için en küçük Stripe API taklidi (php -S ile router olarak çalışır).
 * Gerçek Stripe'a hiçbir istek gitmez.
 *   POST /v1/checkout/sessions          oturum oluşturur (ödenmemiş)
 *   GET  /v1/checkout/sessions/{id}     oturumu döndürür
 *   POST /_mock/pay/{id}                test: oturumu ödenmiş yapar (amount/livemode ezilebilir)
 */
declare(strict_types=1);

$dir = __DIR__ . '/.tmp';
@mkdir($dir, 0777, true);
$db = $dir . '/stripe_sessions.json';
$sessions = is_file($db) ? json_decode((string) file_get_contents($db), true) : [];
$save = function () use (&$sessions, $db) { file_put_contents($db, json_encode($sessions)); };
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');

if (str_starts_with($path, '/v1/')) {
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer sk_test_\w+$/', $auth)) {
        http_response_code(401);
        exit(json_encode(['error' => ['message' => 'bad key']]));
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $path === '/v1/checkout/sessions') {
    $p  = $_POST;
    $id = 'cs_test_' . bin2hex(random_bytes(8));
    $sessions[$id] = [
        'id' => $id, 'object' => 'checkout.session', 'livemode' => false,
        'client_reference_id' => $p['client_reference_id'] ?? null,
        'metadata' => $p['metadata'] ?? [],
        'amount_total' => (int) ($p['line_items'][0]['price_data']['unit_amount'] ?? 0) * (int) ($p['line_items'][0]['quantity'] ?? 1),
        'currency' => $p['line_items'][0]['price_data']['currency'] ?? '',
        'status' => 'open', 'payment_status' => 'unpaid', 'payment_intent' => null,
        'success_url' => $p['success_url'] ?? '',
        'url' => 'http://127.0.0.1:8099/pay/' . $id,
    ];
    $save();
    exit(json_encode($sessions[$id]));
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && preg_match('#^/v1/checkout/sessions/([\w]+)$#', $path, $m)) {
    if (!isset($sessions[$m[1]])) {
        http_response_code(404);
        exit(json_encode(['error' => ['message' => 'No such session']]));
    }
    exit(json_encode($sessions[$m[1]]));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && preg_match('#^/_mock/pay/([\w]+)$#', $path, $m) && isset($sessions[$m[1]])) {
    $s = &$sessions[$m[1]];
    $s['status'] = 'complete';
    $s['payment_status'] = 'paid';
    $s['payment_intent'] = 'pi_test_' . bin2hex(random_bytes(6));
    if (isset($_POST['amount_total'])) $s['amount_total'] = (int) $_POST['amount_total'];
    if (isset($_POST['livemode']))     $s['livemode'] = $_POST['livemode'] === '1';
    unset($s);
    $save();
    exit(json_encode($sessions[$m[1]]));
}

http_response_code(404);
echo json_encode(['error' => ['message' => 'not found']]);
