<?php
/**
 * Uçtan uca testler. tests/run.sh tarafından çalıştırılır:
 * uygulama :8098'de, Stripe taklidi :8099'da, test veritabanı yüklü olmalıdır.
 */
declare(strict_types=1);
require_once __DIR__ . '/../config.php';

const APP  = 'http://127.0.0.1:8098';
const MOCK = 'http://127.0.0.1:8099';

$fails = 0;
$passes = 0;
function check(string $name, bool $ok, string $extra = ''): void
{
    global $fails, $passes;
    $ok ? $passes++ : $fails++;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . ($ok || $extra === '' ? '' : "  [$extra]") . "\n";
}

final class Client
{
    private string $jar;
    public function __construct() { $this->jar = tempnam(sys_get_temp_dir(), 'jar'); }
    public function req(string $method, string $url, array $data = [], array $headers = [], ?string $raw = null): array
    {
        $ch = curl_init(str_starts_with($url, 'http') ? $url : APP . $url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_HTTPHEADER => $headers,
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $raw ?? http_build_query($data));
        }
        $res  = (string) curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $hs   = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $head = substr($res, 0, $hs);
        preg_match('/^Location:\s*(.+)$/mi', $head, $m);
        return ['code' => $code, 'body' => substr($res, $hs), 'head' => $head, 'location' => trim($m[1] ?? '')];
    }
    public function csrf(string $url): string
    {
        $r = $this->req('GET', $url);
        preg_match('/name="_csrf" value="([a-f0-9]+)"/', $r['body'], $m);
        return $m[1] ?? '';
    }
}

function mock_pay(string $sessionId, array $override = []): void
{
    (new Client())->req('POST', MOCK . '/_mock/pay/' . $sessionId, $override);
}

function order_by_ref(string $ref): array
{
    return DB::fetchOne('SELECT * FROM orders WHERE order_ref = ?', [$ref]);
}

/** Ödeme başlatır; [client, ref, session_id] döndürür. */
function start_checkout(int $pid, int $tid, string $email = 'alici@example.com'): array
{
    $c = new Client();
    $token = $c->csrf("/checkout.php?pid=$pid&tid=$tid");
    $r = $c->req('POST', '/checkout.php', ['_csrf' => $token, 'pid' => $pid, 'tid' => $tid, 'email' => $email, 'email2' => $email]);
    $o = DB::fetchOne('SELECT * FROM orders ORDER BY id DESC LIMIT 1');
    return [$c, $o['order_ref'], $o['payment_session_id'], $r];
}

$bannedWords = '/\b(cheat|hile|spoof|hwid|undetected|aimbot|esp|anti-?cheat|kernel|bypass|lag ?switch|strafe|discord)\b/i';

echo "Mağaza sayfaları\n";
$c = new Client();
foreach (['/', '/products.php', '/products.php?cat=temalar', '/products.php?q=PHP', '/product.php?slug=nova-kurumsal-tema'] as $u) {
    $r = $c->req('GET', $u);
    check("GET $u 200", $r['code'] === 200, (string) $r['code']);
    check("GET $u yasaklı içerik yok", !preg_match($bannedWords, strip_tags($r['body'])));
    check("GET $u CSP başlığı", str_contains($r['head'], "script-src 'self'"));
}
$r = $c->req('GET', '/product.php?slug=nova-kurumsal-tema');
check('demo yorum "Demo" etiketli', str_contains($r['body'], 'badge-demo'));
check('demo yorum ortalamaya katılmıyor', str_contains($r['body'], 'Henüz doğrulanmış alıcı yorumu yok'));
check('yakında ürünü satın alınamaz', !str_contains($c->req('GET', '/product.php?slug=kucuk-isletmeler-dijital-pazarlama')['body'], 'Satın al</button>'));
check('olmayan ürün 404', $c->req('GET', '/product.php?slug=yok')['code'] === 404);

echo "Erişim kısıtları\n";
foreach (['/includes/db.php', '/config.php', '/database.sql', '/bin/create-admin.php', '/tests/e2e.php', '/admin/_layout.php', '/.env.example'] as $u) {
    check("GET $u engelli", $c->req('GET', $u)['code'] === 403);
}
check('CSRF olmadan ödeme 403', $c->req('POST', '/checkout.php', ['pid' => 1, 'tid' => 1, 'email' => 'a@b.co', 'email2' => 'a@b.co'])['code'] === 403);

echo "Ödeme ve teslimat\n";
$keysBefore = (int) DB::fetchValue("SELECT COUNT(*) FROM license_keys WHERE status='available'");
[$buyer, $ref, $sid, $r] = start_checkout(1, 1);
check('ödeme Stripe sayfasına yönlendiriyor', $r['code'] === 303 && str_starts_with($r['location'], MOCK . '/pay/cs_test_'), $r['location']);
$o = order_by_ref($ref);
check('sipariş beklemede oluşturuldu', $o['status'] === 'pending' && $o['payment_session_id'] === $sid);
check('fiyat veritabanından alındı', (float) $o['total_amount'] === 499.00);
check('erişim anahtarı düz metin saklanmıyor', strlen($o['access_token_hash']) === 64);
check('ödeme öncesi anahtar ayrılmadı', (int) DB::fetchValue("SELECT COUNT(*) FROM license_keys WHERE status='available'") === $keysBefore);

$r = $buyer->req('GET', "/order.php?ref=$ref&session_id=$sid");
check('ödenmemiş: sayfada anahtar yok', $r['code'] === 200 && !str_contains($r['body'], 'DEMO-') && order_by_ref($ref)['status'] === 'pending');

$r = $buyer->req('GET', "/order.php?ref=$ref&session_id=cs_test_sahte");
check('sahte session_id ile teslim yok', order_by_ref($ref)['status'] === 'pending');

$tok = $buyer->csrf("/order.php?ref=$ref");
$buyer->req('POST', '/review.php', ['_csrf' => $tok, 'ref' => $ref, 'rating' => 5, 'author_name' => 'X', 'body' => 'erken']);
check('teslim öncesi yorum reddedildi', (int) DB::fetchValue('SELECT COUNT(*) FROM reviews WHERE order_id = ?', [$o['id']]) === 0);

mock_pay($sid, ['amount_total' => 100]);
$buyer->req('GET', "/order.php?ref=$ref");
check('tutar uyuşmazsa teslim yok', order_by_ref($ref)['status'] === 'pending');

mock_pay($sid, ['amount_total' => 49900, 'livemode' => '1']);
$buyer->req('GET', "/order.php?ref=$ref");
check('test modunda canlı ödeme reddedildi', order_by_ref($ref)['status'] === 'pending');

mock_pay($sid, ['amount_total' => 49900, 'livemode' => '0']);
$r = $buyer->req('GET', "/order.php?ref=$ref");
$o = order_by_ref($ref);
check('doğrulanmış ödeme sonrası teslim edildi', $o['status'] === 'delivered' && $o['payment_intent'] !== null);
check('anahtar alıcıya gösterildi', (bool) preg_match('/DEMO-NOVA-K-\d{4}/', $r['body']));
$buyer->req('GET', "/order.php?ref=$ref");
check('tekrar çağrı ikinci anahtar vermiyor', (int) DB::fetchValue('SELECT COUNT(*) FROM order_keys WHERE order_id = ?', [$o['id']]) === 1);
check('stoktan tam bir anahtar düştü', (int) DB::fetchValue("SELECT COUNT(*) FROM license_keys WHERE status='available'") === $keysBefore - 1);

echo "Yetkisiz erişim\n";
$stranger = new Client();
check('başkası token olmadan siparişi göremez', $stranger->req('GET', "/order.php?ref=$ref")['code'] === 404);
check('yanlış token ile göremez', $stranger->req('GET', "/order.php?ref=$ref&t=" . str_repeat('a', 48))['code'] === 404);
$st = $stranger->csrf('/products.php');
$r = $stranger->req('POST', '/review.php', ['_csrf' => $st, 'ref' => $ref, 'rating' => 1, 'author_name' => 'Kötü', 'body' => 'sahte']);
check('alıcı olmayan yorum yazamaz', $r['code'] === 403);

echo "Yorumlar\n";
$tok = $buyer->csrf("/order.php?ref=$ref");
$buyer->req('POST', '/review.php', ['_csrf' => $tok, 'ref' => $ref, 'rating' => 4, 'author_name' => 'Ayşe', 'title' => 'Güzel', 'body' => 'Kurulum kolaydı. <script>alert(1)</script>']);
$rev = DB::fetchOne('SELECT * FROM reviews WHERE order_id = ?', [$o['id']]);
check('alıcı yorumu kaydedildi', $rev && (int) $rev['is_demo'] === 0 && (int) $rev['rating'] === 4);
check('yorumdaki HTML temizlendi', $rev && !str_contains($rev['body'], '<script'));
$tok = $buyer->csrf("/order.php?ref=$ref");
$buyer->req('POST', '/review.php', ['_csrf' => $tok, 'ref' => $ref, 'rating' => 5, 'author_name' => 'Ayşe', 'body' => 'ikinci']);
check('sipariş başına tek yorum', (int) DB::fetchValue('SELECT COUNT(*) FROM reviews WHERE order_id = ?', [$o['id']]) === 1);
$r = $c->req('GET', '/product.php?slug=nova-kurumsal-tema');
check('ürün sayfasında "Doğrulanmış alıcı" etiketi', str_contains($r['body'], 'badge-verified') && str_contains($r['body'], '1 doğrulanmış alıcı yorumu'));
try {
    DB::execute('INSERT INTO reviews (product_id, order_id, author_name, rating, body, is_demo) VALUES (1, NULL, "x", 5, "x", 0)');
    check('veritabanı siparişsiz gerçek yorumu reddeder', false);
} catch (PDOException $e) {
    check('veritabanı siparişsiz gerçek yorumu reddeder', true);
}

echo "Webhook\n";
[$buyer2, $ref2, $sid2] = start_checkout(5, 7, 'ikinci@example.com');
$mk = function (string $type, array $obj, string $id) {
    return json_encode(['id' => $id, 'type' => $type, 'data' => ['object' => $obj]]);
};
$wh = new Client();
$session = json_decode($wh->req('GET', MOCK . '/v1/checkout/sessions/' . $sid2, [], ['Authorization: Bearer sk_test_mock'])['body'], true);
$session['status'] = 'complete';
$session['payment_status'] = 'paid';
$payload = $mk('checkout.session.completed', $session, 'evt_test_1');
$r = $wh->req('POST', '/webhook.php', [], ['Content-Type: application/json', 'Stripe-Signature: t=' . time() . ',v1=deadbeef'], $payload);
check('geçersiz imza 400', $r['code'] === 400 && order_by_ref($ref2)['status'] === 'pending');
$old = time() - 3600;
$r = $wh->req('POST', '/webhook.php', [], ['Content-Type: application/json', 'Stripe-Signature: t=' . $old . ',v1=' . hash_hmac('sha256', $old . '.' . $payload, STRIPE_WEBHOOK_SECRET)], $payload);
check('eski (tekrar oynatılan) imza 400', $r['code'] === 400);
$unpaid = $session;
$unpaid['payment_status'] = 'unpaid';
$p2 = $mk('checkout.session.completed', $unpaid, 'evt_test_0');
$t = time();
$r = $wh->req('POST', '/webhook.php', [], ['Content-Type: application/json', 'Stripe-Signature: t=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $p2, STRIPE_WEBHOOK_SECRET)], $p2);
check('imzalı ama ödenmemiş olay teslim etmez', $r['code'] === 200 && order_by_ref($ref2)['status'] === 'pending', $r['body']);
$t = time();
$sig = 't=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $payload, STRIPE_WEBHOOK_SECRET);
$r = $wh->req('POST', '/webhook.php', [], ['Content-Type: application/json', 'Stripe-Signature: ' . $sig], $payload);
check('geçerli imzalı ödeme olayı teslim eder', $r['code'] === 200 && order_by_ref($ref2)['status'] === 'delivered', $r['body']);
$r = $wh->req('POST', '/webhook.php', [], ['Content-Type: application/json', 'Stripe-Signature: ' . $sig], $payload);
check('aynı olay ikinci kez işlenmez', str_contains($r['body'], 'duplicate'));
check('webhook siparişine tek anahtar', (int) DB::fetchValue('SELECT COUNT(*) FROM order_keys ok JOIN orders o ON o.id = ok.order_id WHERE o.order_ref = ?', [$ref2]) === 1);

echo "Stok bitince\n";
$c3 = new Client();
$tok = $c3->csrf('/checkout.php?pid=4&tid=6');   // form açıkken stok tükenir
DB::execute("UPDATE license_keys SET status='revoked' WHERE tier_id = 6 AND status='available'");
$ordersBefore = (int) DB::fetchValue('SELECT COUNT(*) FROM orders');
$r = $c3->req('POST', '/checkout.php', ['_csrf' => $tok, 'pid' => 4, 'tid' => 6, 'email' => 'a@example.com', 'email2' => 'a@example.com']);
check('stok yoksa ödeme başlamaz', $r['code'] === 200 && !$r['location'] && (int) DB::fetchValue('SELECT COUNT(*) FROM orders') === $ordersBefore, (string) $r['code']);
check('stok yoksa ürün sayfasında "stokta yok"', str_contains($c3->req('GET', '/product.php?slug=fatura-teklif-sablonlari')['body'], 'stokta yok'));

echo "Yönetim paneli\n";
$admin = new Client();
check('giriş yapmadan panel yönlendirir', str_contains($admin->req('GET', '/admin/index.php')['location'], '/admin/login.php'));
$tok = $admin->csrf('/admin/login.php');
$r = $admin->req('POST', '/admin/login.php', ['_csrf' => $tok, 'username' => 'testadmin', 'password' => 'yanlis-sifre-123']);
check('yanlış şifre reddedildi', $r['code'] === 200 && str_contains($r['body'], 'hatalı'));
$tok = $admin->csrf('/admin/login.php');
$r = $admin->req('POST', '/admin/login.php', ['_csrf' => $tok, 'username' => 'testadmin', 'password' => getenv('TEST_ADMIN_PASSWORD')]);
check('doğru şifre ile giriş', str_contains($r['location'], '/admin/index.php'));
foreach (['index', 'products', 'products.php?edit=1&x', 'products.php?new=1&x', 'keys', 'orders', 'reviews'] as $pg) {
    $u = '/admin/' . (str_contains($pg, '.php') ? $pg : "$pg.php");
    $r = $admin->req('GET', $u);
    check("GET $u 200", $r['code'] === 200, (string) $r['code'] . substr(strip_tags($r['body']), 0, 200));
}
$ordersHtml = $admin->req('GET', '/admin/orders.php')['body'];
check('panelde "ödendi işaretle" yok', !preg_match('/name="action" value="(set_status|mark_paid)"/', $ordersHtml));
start_checkout(3, 5, 'ucuncu@example.com');
$pending = DB::fetchOne("SELECT * FROM orders WHERE status='pending' ORDER BY id DESC LIMIT 1");
$tok = $admin->csrf('/admin/orders.php');
$admin->req('POST', '/admin/orders.php', ['_csrf' => $tok, 'action' => 'assign_key', 'order_id' => $pending['id']]);
check('bekleyen (ödenmemiş) siparişe yönetici anahtar atayamaz', DB::fetchValue('SELECT status FROM orders WHERE id = ?', [$pending['id']]) === 'pending');
$tok = $admin->csrf('/admin/keys.php');
$admin->req('POST', '/admin/keys.php', ['_csrf' => $tok, 'action' => 'import', 'tier_id' => 6, 'keys' => "YENI-1\nYENI-2\nYENI-1\n"]);
check('anahtar içe aktarma (yinelenen atlanır)', (int) DB::fetchValue("SELECT COUNT(*) FROM license_keys WHERE key_value LIKE 'YENI-%'") === 2);
$tok = $admin->csrf('/admin/products.php?new=1');
$admin->req('POST', '/admin/products.php', ['_csrf' => $tok, 'action' => 'save', 'id' => 0, 'name' => 'Test Ürün İçerik', 'category_id' => 3, 'status' => 'available',
    'specs' => '{"Biçim":"PDF"}', 'is_active' => 1, 'tier_id' => [0], 'tier_label' => ['Tek'], 'tier_price' => ['10.50'], 'tier_original' => ['']]);
$np = DB::fetchOne("SELECT * FROM products WHERE slug = 'test-urun-icerik'");
check('panelden ürün oluşturma', $np && (float) DB::fetchValue('SELECT price FROM product_tiers WHERE product_id = ?', [$np['id']]) === 10.5);
$tok = $admin->csrf('/admin/index.php');
$admin->req('POST', '/admin/logout.php', ['_csrf' => $tok]);
check('çıkış sonrası panel kapalı', str_contains($admin->req('GET', '/admin/index.php')['location'], '/admin/login.php'));

echo "Ödeme yapılandırma kuralları\n";
check('imza doğrulama: doğru', verify_stripe_signature('x', 't=100,v1=' . hash_hmac('sha256', '100.x', 's'), 's', 300, 100));
check('imza doğrulama: yanlış gizli', !verify_stripe_signature('x', 't=100,v1=' . hash_hmac('sha256', '100.x', 's'), 'z', 300, 100));
check('imza doğrulama: boş gizli', !verify_stripe_signature('x', 't=100,v1=abc', '', 300, 100));

echo "\n$passes geçti, $fails başarısız\n";
exit($fails ? 1 : 0);
