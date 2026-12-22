<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$catSlug    = clean_text($_GET['cat'] ?? '', 80);
$search     = clean_text($_GET['q'] ?? '', 80);
$categories = DB::fetchAll('SELECT * FROM categories ORDER BY sort_order');

$where = [];
$params = [];
if ($catSlug !== '') {
    $where[]  = 'c.slug = ?';
    $params[] = $catSlug;
}
if ($search !== '') {
    $where[]  = '(p.name LIKE ? OR p.short_description LIKE ?)';
    $like     = '%' . addcslashes($search, '%_\\') . '%';
    $params[] = $like;
    $params[] = $like;
}
$products = product_list($where, $params);

page_header('Ürünler');
?>
<h1>Ürünler</h1>
<div class="filters">
  <a class="chip <?= $catSlug === '' ? 'active' : '' ?>" href="/products.php">Tümü</a>
  <?php foreach ($categories as $c): ?>
    <a class="chip <?= $catSlug === $c['slug'] ? 'active' : '' ?>" href="/products.php?cat=<?= e($c['slug']) ?>"><?= e($c['name']) ?></a>
  <?php endforeach; ?>
  <form method="get" action="/products.php">
    <?php if ($catSlug !== ''): ?><input type="hidden" name="cat" value="<?= e($catSlug) ?>"><?php endif; ?>
    <input type="text" name="q" value="<?= e($search) ?>" placeholder="Ara…" aria-label="Ürün ara">
    <button class="btn btn-sm" type="submit">Ara</button>
  </form>
</div>

<?php if ($products): ?>
<div class="grid">
  <?php foreach ($products as $p) echo product_card($p); ?>
</div>
<?php else: ?>
<p class="muted">Aramanıza uygun ürün bulunamadı.</p>
<?php endif; ?>
<?php page_footer();
