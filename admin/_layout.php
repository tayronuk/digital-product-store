<?php
declare(strict_types=1);

function admin_header(string $title, string $active): void
{
    send_security_headers();
    header('Cache-Control: no-store');
    $links = [
        'index'    => ['/admin/index.php', 'Özet'],
        'products' => ['/admin/products.php', 'Ürünler'],
        'keys'     => ['/admin/keys.php', 'Anahtarlar'],
        'orders'   => ['/admin/orders.php', 'Siparişler'],
        'reviews'  => ['/admin/reviews.php', 'Yorumlar'],
    ];
    ?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title) ?> — Yönetim</title>
<link rel="stylesheet" href="/assets/app.css">
<script src="/assets/app.js" defer></script>
</head>
<body>
<div class="admin-wrap">
  <aside class="admin-side">
    <p class="logo"><?= e(get_setting('site_name', APP_NAME)) ?></p>
    <?php foreach ($links as $k => [$href, $label]): ?>
      <a href="<?= $href ?>" class="<?= $k === $active ? 'active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
    <a href="/" >Mağazaya git</a>
    <form method="post" action="/admin/logout.php" class="mt"><?= csrf_field() ?><button class="btn btn-sm" type="submit">Çıkış</button></form>
  </aside>
  <section class="admin-main">
    <?php if (PAYMENT_MODE === 'test'): ?><div class="alert alert-info">Ödeme test modunda.</div><?php endif; ?>
    <?php foreach (take_flash() as $f): ?>
      <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
    <?php endforeach; ?>
    <h1><?= e($title) ?></h1>
<?php
}

function admin_footer(): void
{
    echo "  </section>\n</div>\n</body>\n</html>\n";
}
