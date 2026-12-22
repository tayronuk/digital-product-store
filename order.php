<?php
/**
 * Alıcının sipariş sayfası. Stripe dönüşü buraya gelir.
 * Erişim için sipariş referansı + gizli erişim anahtarı gerekir.
 */
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$ref   = clean_text($_GET['ref'] ?? '', 20);
$token = (string) ($_GET['t'] ?? ($_SESSION['order_tokens'][$ref] ?? ''));
$order = order_for_buyer($ref, $token);

if (!$order) {
    http_response_code(404);
    page_header('Sipariş');
    echo '<h1>Sipariş bulunamadı</h1><p class="muted">Bağlantı geçersiz ya da süresi dolmuş olabilir. Sipariş sonrası size verilen özel bağlantıyı kullanın.</p>';
    page_footer();
    exit;
}
remember_order_token($ref, $token);

$notice = '';
if ($order['status'] === 'pending' && !isset($_GET['cancelled'])) {
    try {
        if (!confirm_order_payment($order)) {
            $notice = 'Ödemeniz henüz onaylanmadı. Birkaç saniye sonra sayfayı yenileyin.';
        }
    } catch (PaymentError $e) {
        error_log('[order] ' . $e->getMessage());
        $notice = 'Ödeme durumu şu anda kontrol edilemedi. Lütfen biraz sonra sayfayı yenileyin.';
    }
    $order = order_for_buyer($ref, $token);
}

$keys      = $order['status'] === 'delivered' ? order_keys((int) $order['id']) : [];
$hasReview = (bool) DB::fetchValue('SELECT COUNT(*) FROM reviews WHERE order_id = ?', [$order['id']]);
$privateUrl = APP_URL . '/order.php?ref=' . rawurlencode($ref) . '&t=' . rawurlencode($token);

page_header('Sipariş ' . $ref);
?>
<h1>Sipariş <?= e($ref) ?></h1>

<?php if (isset($_GET['cancelled']) && $order['status'] === 'pending'): ?>
  <div class="alert alert-info">Ödeme tamamlanmadı, ücret alınmadı. <a href="/product.php?slug=<?= e($order['product_slug']) ?>">Ürüne dön</a></div>
<?php elseif ($notice): ?>
  <div class="alert alert-info"><?= e($notice) ?></div>
<?php endif; ?>

<div class="product-layout">
  <div class="panel">
    <p><strong><?= e($order['product_name']) ?></strong> · <?= e($order['tier_label']) ?></p>
    <p>Durum: <strong><?= e(order_status_label($order['status'])) ?></strong></p>
    <p>Tutar: <?= format_money($order['total_amount'], $order['currency']) ?></p>

    <?php if ($keys): ?>
      <h2>Lisans anahtarınız</h2>
      <?php foreach ($keys as $k): ?>
        <div class="keybox" data-copy title="Kopyalamak için tıklayın"><?= e($k['key_value']) ?></div>
      <?php endforeach; ?>
      <p class="small muted">Anahtarınızı güvenli bir yerde saklayın.</p>
    <?php elseif ($order['status'] === 'paid'): ?>
      <div class="alert alert-info">Ödemeniz onaylandı. Bu seçenek için anahtar stokta kalmadı; ekibimiz en kısa sürede atayacak ve bu sayfada görünecek. Sorunuz olursa <?= e(SUPPORT_EMAIL) ?> adresine sipariş numaranızla yazın.</div>
    <?php endif; ?>

    <h3 class="mt">Özel sipariş bağlantınız</h3>
    <p class="small muted">Bu bağlantıyı kaydedin; siparişinize ve anahtarınıza daha sonra buradan ulaşırsınız. Kimseyle paylaşmayın.</p>
    <div class="mono small"><?= e($privateUrl) ?></div>
  </div>

  <aside class="panel">
    <h3>Yorum yazın</h3>
    <?php if ($order['status'] !== 'delivered'): ?>
      <p class="muted small">Yorum, sipariş teslim edildikten sonra yazılabilir.</p>
    <?php elseif ($hasReview): ?>
      <p class="muted small">Bu sipariş için yorumunuzu yazdınız, teşekkürler.</p>
    <?php else: ?>
      <form method="post" action="/review.php" data-once>
        <?= csrf_field() ?>
        <input type="hidden" name="ref" value="<?= e($ref) ?>">
        <label for="rating">Puan</label>
        <select id="rating" name="rating" required>
          <?php for ($i = 5; $i >= 1; $i--): ?><option value="<?= $i ?>"><?= $i ?> yıldız</option><?php endfor; ?>
        </select>
        <label for="author">Görünecek ad</label>
        <input id="author" type="text" name="author_name" maxlength="60" required>
        <label for="title">Başlık</label>
        <input id="title" type="text" name="title" maxlength="100">
        <label for="body">Yorumunuz</label>
        <textarea id="body" name="body" maxlength="2000" required></textarea>
        <button class="btn btn-primary mt" type="submit">Gönder</button>
      </form>
    <?php endif; ?>
  </aside>
</div>
<?php page_footer();
