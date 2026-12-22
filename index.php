<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$featured   = product_list(['p.is_featured = 1'], [], 6);
$categories = DB::fetchAll('SELECT * FROM categories ORDER BY sort_order');

page_header('Ana sayfa');
?>
<section class="hero">
  <h1><?= e(get_setting('site_tagline', 'Temalar, şablonlar ve e-kitaplar')) ?></h1>
  <p>Web temaları, tasarım şablonları ve e-kitaplar. Ödemeniz onaylandıktan sonra lisans anahtarınız ve indirme bilgileriniz sipariş sayfanızda görünür.</p>
  <div class="row mt">
    <a class="btn btn-primary" href="/products.php">Tüm ürünler</a>
    <?php foreach ($categories as $c): ?>
      <a class="btn" href="/products.php?cat=<?= e($c['slug']) ?>"><?= e($c['name']) ?></a>
    <?php endforeach; ?>
  </div>
</section>

<h2 class="section-title">Öne çıkanlar</h2>
<?php if ($featured): ?>
<div class="grid">
  <?php foreach ($featured as $p) echo product_card($p); ?>
</div>
<?php else: ?>
<p class="muted">Henüz ürün eklenmedi.</p>
<?php endif; ?>

<h2 class="section-title">Nasıl çalışır?</h2>
<div class="grid">
  <div class="panel"><h3>1. Ürünü seçin</h3><p class="muted">Kişisel veya ticari lisans seçeneklerinden birini seçin.</p></div>
  <div class="panel"><h3>2. Güvenli ödeme</h3><p class="muted">Ödeme Stripe üzerinden alınır; kart bilgileriniz bu siteye hiç gelmez.</p></div>
  <div class="panel"><h3>3. Teslimat</h3><p class="muted">Ödeme sunucumuzda doğrulanınca anahtarınız sipariş sayfanızda gösterilir.</p></div>
</div>
<?php page_footer();
