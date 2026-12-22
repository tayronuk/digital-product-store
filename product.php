<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$product = get_product_by_slug(clean_text($_GET['slug'] ?? '', 120));
if (!$product) {
    http_response_code(404);
    page_header('Bulunamadı');
    echo '<h1>Ürün bulunamadı</h1><p><a href="/products.php">Ürünlere dön</a></p>';
    page_footer();
    exit;
}

$pid     = (int) $product['id'];
$tiers   = get_product_tiers($pid);
$specs   = $product['specs'] ? (json_decode($product['specs'], true) ?: []) : [];
$reviews = product_reviews($pid);
$rating  = verified_rating($pid);
$canBuy  = $product['status'] === 'available' && $tiers;

page_header($product['name'], (string) $product['short_description']);
?>
<p class="small muted"><a href="/products.php">Ürünler</a> / <a href="/products.php?cat=<?= e($product['category_slug']) ?>"><?= e($product['category_name']) ?></a></p>

<div class="product-layout">
  <div>
    <?= status_badge($product['status']) ?>
    <h1><?= e($product['name']) ?></h1>
    <?php if ($product['short_description']): ?><p class="muted"><?= e($product['short_description']) ?></p><?php endif; ?>
    <p class="small muted">
      <?php if ($rating['count'] > 0): ?>
        <?= stars((int) round($rating['avg'])) ?> <?= e((string) $rating['avg']) ?> / 5 · <?= $rating['count'] ?> doğrulanmış alıcı yorumu
      <?php else: ?>
        Henüz doğrulanmış alıcı yorumu yok.
      <?php endif; ?>
    </p>

    <?php if ($product['description']): ?>
      <h2>Açıklama</h2>
      <div class="description"><?= e($product['description']) ?></div>
    <?php endif; ?>

    <?php if ($specs): ?>
      <h2>Ayrıntılar</h2>
      <div class="specs">
        <?php foreach ($specs as $k => $v): ?>
          <div><b><?= e((string) $k) ?></b><?= e(is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE)) ?></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <h2 id="yorumlar">Yorumlar</h2>
    <p class="small muted">Yalnızca bu ürünü satın alıp teslim alan müşteriler, sipariş sayfalarından yorum yazabilir. "Demo" etiketli yorumlar örnek içeriktir ve puan ortalamasına katılmaz.</p>
    <?php if (!$reviews): ?>
      <p class="muted">Henüz yorum yok.</p>
    <?php endif; ?>
    <?php foreach ($reviews as $r): ?>
      <div class="review">
        <div class="review-head">
          <?= stars((int) $r['rating']) ?>
          <strong><?= e($r['title'] ?: '') ?></strong>
          <?php if ((int) $r['is_demo'] === 1): ?>
            <span class="badge badge-demo">Demo</span>
          <?php else: ?>
            <span class="badge badge-verified">Doğrulanmış alıcı</span>
          <?php endif; ?>
        </div>
        <?php if ($r['body']): ?><p><?= e($r['body']) ?></p><?php endif; ?>
        <div class="small muted"><?= e($r['author_name']) ?> · <?= e(date('d.m.Y', strtotime($r['created_at']))) ?></div>
      </div>
    <?php endforeach; ?>
  </div>

  <aside class="panel">
    <h3>Lisans seçin</h3>
    <?php if ($product['status'] === 'coming_soon'): ?>
      <p class="muted">Bu ürün yakında satışa açılacak.</p>
    <?php elseif (!$canBuy): ?>
      <p class="muted">Bu ürün şu anda satışta değil.</p>
    <?php else: ?>
      <form method="get" action="/checkout.php">
        <input type="hidden" name="pid" value="<?= $pid ?>">
        <?php $first = true; foreach ($tiers as $t):
            $stock = available_key_count($pid, (int) $t['id']); ?>
          <label class="tier <?= $stock < 1 ? 'soldout' : '' ?>">
            <span>
              <input type="radio" name="tid" value="<?= (int) $t['id'] ?>" <?= $stock < 1 ? 'disabled' : '' ?> <?= ($stock > 0 && $first) ? 'checked' : '' ?> required>
              <?= e($t['label']) ?>
              <?php if ($stock < 1): ?><span class="small muted">(stokta yok)</span><?php endif; ?>
            </span>
            <span>
              <?php if ($t['original_price']): ?><span class="strike"><?= format_money($t['original_price']) ?></span><?php endif; ?>
              <strong><?= format_money($t['price']) ?></strong>
            </span>
          </label>
        <?php if ($stock > 0) { $first = false; } endforeach; ?>
        <button class="btn btn-primary mt" type="submit" <?= $first ? 'disabled' : '' ?>>Satın al</button>
      </form>
      <p class="small muted mt">Ödeme Stripe ile alınır. Anahtar, ödeme sunucumuzda doğrulandıktan sonra verilir.</p>
    <?php endif; ?>
  </aside>
</div>
<?php page_footer();
