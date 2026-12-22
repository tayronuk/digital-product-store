<?php
/**
 * Ödeme başlatma. Bu sayfa anahtar VERMEZ: yalnızca bekleyen sipariş oluşturur
 * ve alıcıyı Stripe ödeme sayfasına yönlendirir. Teslimat order.php / webhook.php
 * içinde, ödeme sunucu tarafında doğrulandıktan sonra yapılır.
 */
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$pid = clean_int($_REQUEST['pid'] ?? 0);
$tid = clean_int($_REQUEST['tid'] ?? 0);

$product = $pid ? DB::fetchOne(
    "SELECT p.*, c.name AS category_name FROM products p JOIN categories c ON c.id = p.category_id
     WHERE p.id = ? AND p.is_active = 1 AND p.status = 'available' LIMIT 1",
    [$pid]
) : false;
$tier = ($product && $tid) ? DB::fetchOne('SELECT * FROM product_tiers WHERE id = ? AND product_id = ? LIMIT 1', [$tid, $pid]) : false;

if (!$product || !$tier) {
    redirect('/products.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_protect();
    $email  = clean_email($_POST['email'] ?? '');
    $email2 = clean_email($_POST['email2'] ?? '');

    if (!$email || !$email2) {
        $error = 'Lütfen iki alana da geçerli bir e-posta adresi girin.';
    } elseif (mb_strtolower($email) !== mb_strtolower($email2)) {
        $error = 'E-posta adresleri eşleşmiyor.';
    } elseif (!payment_configured()) {
        $error = 'Ödeme sistemi henüz yapılandırılmadı. Lütfen daha sonra tekrar deneyin.';
    } elseif (available_key_count($pid, $tid) < 1) {
        $error = 'Bu seçenek az önce tükendi. Lütfen başka bir seçenek deneyin.';
    } else {
        $ref   = new_order_ref();
        $token = new_access_token();
        // Fiyat her zaman veritabanından alınır; istemciden gelen tutara güvenilmez.
        DB::execute(
            "INSERT INTO orders (order_ref, email, product_id, tier_id, unit_price, total_amount, currency, payment_provider, status, access_token_hash)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'stripe', 'pending', ?)",
            [$ref, $email, $pid, $tid, $tier['price'], $tier['price'], CURRENCY, token_hash($token)]
        );
        $order = DB::fetchOne('SELECT * FROM orders WHERE id = ?', [DB::lastInsertId()]);
        remember_order_token($ref, $token);

        try {
            $url = create_checkout_session($order, $product['name'], $tier['label']);
            header('Location: ' . $url, true, 303);
            exit;
        } catch (PaymentError $e) {
            error_log('[checkout] ' . $e->getMessage());
            DB::execute("UPDATE orders SET status = 'cancelled' WHERE id = ? AND status = 'pending'", [$order['id']]);
            $error = 'Ödeme sayfası açılamadı. Ücret alınmadı; lütfen tekrar deneyin.';
        }
    }
}

$stock = available_key_count($pid, $tid);
page_header('Ödeme');
?>
<h1>Siparişi tamamla</h1>
<div class="product-layout">
  <div class="panel">
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?php if ($stock < 1): ?>
      <div class="alert alert-error">Bu seçenek stokta yok. <a href="/product.php?slug=<?= e($product['slug']) ?>">Başka bir seçenek seçin.</a></div>
    <?php else: ?>
      <form method="post" action="/checkout.php" data-once>
        <?= csrf_field() ?>
        <input type="hidden" name="pid" value="<?= $pid ?>">
        <input type="hidden" name="tid" value="<?= $tid ?>">
        <label for="email">E-posta adresi</label>
        <input id="email" type="email" name="email" required autocomplete="email" value="<?= e($_POST['email'] ?? '') ?>">
        <label for="email2">E-posta adresi (tekrar)</label>
        <input id="email2" type="email" name="email2" required autocomplete="email">
        <p class="small muted">E-posta adresiniz yalnızca bu siparişle ilgili iletişim için kullanılır.</p>
        <button class="btn btn-primary mt" type="submit">Ödemeye geç — <?= format_money($tier['price']) ?></button>
      </form>
    <?php endif; ?>
  </div>
  <aside class="panel">
    <h3>Sipariş özeti</h3>
    <p><strong><?= e($product['name']) ?></strong><br><span class="muted"><?= e($product['category_name']) ?> · <?= e($tier['label']) ?></span></p>
    <p class="price"><?= format_money($tier['price']) ?></p>
    <p class="small muted">Anahtarınız, Stripe ödemesi sunucumuzda doğrulandıktan sonra sipariş sayfanızda gösterilir.</p>
  </aside>
</div>
<?php page_footer();
