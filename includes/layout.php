<?php
/**
 * Mağaza sayfaları için ortak üst/alt şablon.
 */

declare(strict_types=1);

function page_header(string $title, string $description = ''): void
{
    send_security_headers();
    $site = get_setting('site_name', APP_NAME);
    $desc = $description !== '' ? $description : get_setting('site_tagline', 'Temalar, şablonlar ve e-kitaplar');
    ?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="description" content="<?= e($desc) ?>">
<title><?= e($title) ?> — <?= e($site) ?></title>
<link rel="stylesheet" href="/assets/app.css">
<script src="/assets/app.js" defer></script>
</head>
<body>
<?php if (PAYMENT_MODE === 'test'): ?>
<div class="test-banner">Test modu: gerçek ödeme alınmaz. Stripe test kartı ile deneyebilirsiniz (4242 4242 4242 4242).</div>
<?php endif; ?>
<header class="nav">
  <a href="/" class="logo"><?= e($site) ?></a>
  <nav>
    <a href="/products.php">Ürünler</a>
    <a href="/products.php?cat=temalar">Temalar</a>
    <a href="/products.php?cat=sablonlar">Şablonlar</a>
    <a href="/products.php?cat=e-kitaplar">E-kitaplar</a>
  </nav>
</header>
<main>
<?php foreach (take_flash() as $f): ?>
  <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
<?php endforeach;
}

function page_footer(): void
{
    $site = get_setting('site_name', APP_NAME);
    ?>
</main>
<footer class="footer">
  <span>© <?= date('Y') ?> <?= e($site) ?></span>
  <span>Destek: <a href="mailto:<?= e(get_setting('contact_email', SUPPORT_EMAIL)) ?>"><?= e(get_setting('contact_email', SUPPORT_EMAIL)) ?></a></span>
</footer>
</body>
</html>
<?php
}

function product_card(array $p): string
{
    ob_start(); ?>
<a class="card" href="/product.php?slug=<?= e($p['slug']) ?>">
  <div class="card-cover cover-<?= e($p['category_slug']) ?>">
    <?php if (!empty($p['cover_image']) && is_file(UPLOADS_PATH . '/' . $p['cover_image'])): ?>
      <img src="<?= e(UPLOADS_URL . '/' . $p['cover_image']) ?>" alt="" loading="lazy">
    <?php else: ?>
      <span><?= e(mb_substr($p['name'], 0, 1)) ?></span>
    <?php endif; ?>
  </div>
  <div class="card-body">
    <div class="card-meta"><span><?= e($p['category_name']) ?></span><?= status_badge($p['status']) ?></div>
    <h3><?= e($p['name']) ?></h3>
    <?php if ($p['short_description']): ?><p><?= e($p['short_description']) ?></p><?php endif; ?>
    <div class="price"><?= $p['min_price'] !== null ? format_money($p['min_price']) : '—' ?></div>
  </div>
</a>
<?php
    return (string) ob_get_clean();
}
