<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/_layout.php';
require_admin();

$categories = DB::fetchAll('SELECT * FROM categories ORDER BY sort_order');
$catIds     = array_map('intval', array_column($categories, 'id'));
$error      = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_protect();
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id     = clean_int($_POST['id'] ?? 0);
        $catId  = clean_int($_POST['category_id'] ?? 0);
        $name   = clean_text($_POST['name'] ?? '', 160);
        $short  = clean_text($_POST['short_description'] ?? '', 300);
        $desc   = clean_text($_POST['description'] ?? '', 20000);
        $status = (string) ($_POST['status'] ?? 'available');
        $specsIn = trim((string) ($_POST['specs'] ?? ''));
        $specs  = null;
        if ($specsIn !== '') {
            $decoded = json_decode($specsIn, true);
            $specs   = is_array($decoded) ? json_encode($decoded, JSON_UNESCAPED_UNICODE) : false;
        }

        if ($name === '' || !in_array($catId, $catIds, true)) {
            $error = 'Ad ve kategori zorunludur.';
        } elseif (!array_key_exists($status, PRODUCT_STATUSES)) {
            $error = 'Geçersiz durum.';
        } elseif ($specs === false) {
            $error = 'Ayrıntılar alanı geçerli bir JSON nesnesi olmalı, ör. {"Biçim":"PDF"}';
        } else {
            $cover = null;
            if (!empty($_FILES['cover_image']['name'])) {
                $cover = upload_product_image($_FILES['cover_image']);
                if ($cover === false) {
                    $error = 'Görsel yüklenemedi (JPG, PNG veya WebP, en fazla 5 MB).';
                }
            }
            if ($error === '') {
                $vals = [$catId, $name, $short ?: null, $desc ?: null, $specs, $status,
                         isset($_POST['is_featured']) ? 1 : 0, isset($_POST['is_active']) ? 1 : 0, clean_int($_POST['sort_order'] ?? 0)];
                DB::beginTransaction();
                try {
                    if ($id) {
                        DB::execute(
                            'UPDATE products SET category_id=?, name=?, short_description=?, description=?, specs=?, status=?, is_featured=?, is_active=?, sort_order=?'
                            . ($cover ? ', cover_image=?' : '') . ' WHERE id=?',
                            array_merge($vals, $cover ? [$cover] : [], [$id])
                        );
                        audit('product.update', 'product', $id);
                    } else {
                        $slug = make_slug($name) ?: 'urun';
                        if (DB::fetchValue('SELECT COUNT(*) FROM products WHERE slug = ?', [$slug])) {
                            $slug .= '-' . bin2hex(random_bytes(2));
                        }
                        DB::execute(
                            'INSERT INTO products (category_id, name, short_description, description, specs, status, is_featured, is_active, sort_order, slug, cover_image)
                             VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                            array_merge($vals, [$slug, $cover ?: null])
                        );
                        $id = DB::lastInsertId();
                        audit('product.create', 'product', $id);
                    }

                    // Fiyat seçenekleri
                    $tIds = $_POST['tier_id'] ?? [];
                    $tLabels = $_POST['tier_label'] ?? [];
                    $tPrices = $_POST['tier_price'] ?? [];
                    $tOrig = $_POST['tier_original'] ?? [];
                    foreach ((array) $tLabels as $i => $label) {
                        $label = clean_text($label, 60);
                        $price = (float) ($tPrices[$i] ?? 0);
                        $orig  = (float) ($tOrig[$i] ?? 0);
                        if ($label === '' || $price <= 0) {
                            continue;
                        }
                        $tid = clean_int($tIds[$i] ?? 0);
                        if ($tid) {
                            DB::execute('UPDATE product_tiers SET label=?, price=?, original_price=?, sort_order=? WHERE id=? AND product_id=?',
                                [$label, $price, $orig > 0 ? $orig : null, $i, $tid, $id]);
                        } else {
                            DB::execute('INSERT INTO product_tiers (product_id, label, price, original_price, sort_order) VALUES (?,?,?,?,?)',
                                [$id, $label, $price, $orig > 0 ? $orig : null, $i]);
                        }
                    }
                    DB::commit();
                    flash('success', 'Ürün kaydedildi.');
                    redirect('/admin/products.php?edit=' . $id);
                } catch (Throwable $e) {
                    DB::rollBack();
                    error_log('[admin/products] ' . $e->getMessage());
                    $error = 'Kaydedilemedi.';
                }
            }
        }
    } elseif ($action === 'delete_tier') {
        $tid = clean_int($_POST['tier_id'] ?? 0);
        $used = (int) DB::fetchValue('SELECT (SELECT COUNT(*) FROM license_keys WHERE tier_id = ?) + (SELECT COUNT(*) FROM orders WHERE tier_id = ?)', [$tid, $tid]);
        if ($used) {
            flash('error', 'Bu seçeneğe bağlı anahtar veya sipariş var; silinemez.');
        } else {
            DB::execute('DELETE FROM product_tiers WHERE id = ?', [$tid]);
            audit('tier.delete', 'product_tier', $tid);
            flash('success', 'Seçenek silindi.');
        }
        redirect('/admin/products.php?edit=' . clean_int($_POST['product_id'] ?? 0));
    } elseif ($action === 'delete') {
        $id = clean_int($_POST['id'] ?? 0);
        $used = (int) DB::fetchValue('SELECT (SELECT COUNT(*) FROM orders WHERE product_id = ?) + (SELECT COUNT(*) FROM license_keys WHERE product_id = ?)', [$id, $id]);
        if ($used) {
            flash('error', 'Siparişi veya anahtarı olan ürün silinemez; bunun yerine "Yayında" işaretini kaldırın.');
        } else {
            DB::execute('DELETE FROM products WHERE id = ?', [$id]);
            audit('product.delete', 'product', $id);
            flash('success', 'Ürün silindi.');
        }
        redirect('/admin/products.php');
    }
}

$edit  = isset($_GET['edit']) ? DB::fetchOne('SELECT * FROM products WHERE id = ?', [clean_int($_GET['edit'])]) : false;
$isNew = isset($_GET['new']);
$tiers = $edit ? get_product_tiers((int) $edit['id']) : [];
$list  = DB::fetchAll(
    "SELECT p.*, c.name AS category_name,
            (SELECT COUNT(*) FROM license_keys lk WHERE lk.product_id = p.id AND lk.status = 'available') AS stock
     FROM products p JOIN categories c ON c.id = p.category_id ORDER BY p.sort_order, p.id"
);

admin_header($edit ? 'Ürünü düzenle' : ($isNew ? 'Yeni ürün' : 'Ürünler'), 'products');
if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif;

if ($edit || $isNew):
    $p = $edit ?: ['id' => 0, 'category_id' => $catIds[0] ?? 0, 'name' => '', 'short_description' => '', 'description' => '', 'specs' => '', 'status' => 'available', 'is_featured' => 0, 'is_active' => 1, 'sort_order' => 0];
?>
<form method="post" enctype="multipart/form-data" class="panel">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
  <div class="form-grid">
    <div><label>Ad</label><input type="text" name="name" required maxlength="160" value="<?= e($p['name']) ?>"></div>
    <div><label>Kategori</label>
      <select name="category_id"><?php foreach ($categories as $c): ?>
        <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === (int) $p['category_id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
      <?php endforeach; ?></select></div>
    <div><label>Durum</label>
      <select name="status"><?php foreach (PRODUCT_STATUSES as $k => $v): ?>
        <option value="<?= $k ?>" <?= $p['status'] === $k ? 'selected' : '' ?>><?= e($v) ?></option>
      <?php endforeach; ?></select></div>
    <div><label>Sıra</label><input type="number" name="sort_order" min="0" value="<?= (int) $p['sort_order'] ?>"></div>
  </div>
  <label>Kısa açıklama</label><input type="text" name="short_description" maxlength="300" value="<?= e($p['short_description']) ?>">
  <label>Açıklama (düz metin)</label><textarea name="description"><?= e($p['description']) ?></textarea>
  <label>Ayrıntılar (JSON)</label><input type="text" name="specs" value="<?= e($p['specs']) ?>" placeholder='{"Biçim":"PDF","Sayfa":"120"}'>
  <label>Kapak görseli</label><input type="file" name="cover_image" accept="image/jpeg,image/png,image/webp">
  <div class="row mt">
    <label class="row"><input type="checkbox" name="is_featured" <?= $p['is_featured'] ? 'checked' : '' ?>> Öne çıkan</label>
    <label class="row"><input type="checkbox" name="is_active" <?= $p['is_active'] ? 'checked' : '' ?>> Yayında</label>
  </div>

  <h3 class="mt">Fiyat seçenekleri</h3>
  <div id="tier-rows">
    <?php foreach ($tiers ?: [['id' => 0, 'label' => '', 'price' => '', 'original_price' => '']] as $t): ?>
    <div class="tier-row">
      <input type="hidden" name="tier_id[]" value="<?= (int) $t['id'] ?>">
      <div><label>Etiket</label><input type="text" name="tier_label[]" maxlength="60" value="<?= e((string) $t['label']) ?>"></div>
      <div><label>Fiyat</label><input type="number" name="tier_price[]" step="0.01" min="0.01" value="<?= e((string) $t['price']) ?>"></div>
      <div><label>Eski fiyat</label><input type="number" name="tier_original[]" step="0.01" min="0" value="<?= e((string) $t['original_price']) ?>"></div>
      <div></div><div></div>
    </div>
    <?php endforeach; ?>
  </div>
  <template id="tier-template">
    <div class="tier-row">
      <input type="hidden" name="tier_id[]" value="0">
      <div><label>Etiket</label><input type="text" name="tier_label[]" maxlength="60"></div>
      <div><label>Fiyat</label><input type="number" name="tier_price[]" step="0.01" min="0.01"></div>
      <div><label>Eski fiyat</label><input type="number" name="tier_original[]" step="0.01" min="0"></div>
      <div></div><div></div>
    </div>
  </template>
  <div class="row mt">
    <button type="button" class="btn btn-sm" id="add-tier">+ Seçenek ekle</button>
    <button type="submit" class="btn btn-primary">Kaydet</button>
    <a class="btn" href="/admin/products.php">Vazgeç</a>
  </div>
</form>

<?php if ($tiers): ?>
<h3 class="mt">Seçenek sil</h3>
<?php foreach ($tiers as $t): ?>
  <form method="post" class="inline" data-confirm="Bu seçenek silinsin mi?">
    <?= csrf_field() ?><input type="hidden" name="action" value="delete_tier">
    <input type="hidden" name="tier_id" value="<?= (int) $t['id'] ?>"><input type="hidden" name="product_id" value="<?= (int) $edit['id'] ?>">
    <button class="btn btn-sm btn-danger" type="submit"><?= e($t['label']) ?> sil</button>
  </form>
<?php endforeach; endif; ?>

<?php else: ?>
<p><a class="btn btn-primary" href="/admin/products.php?new=1">+ Yeni ürün</a></p>
<table>
  <tr><th>Ad</th><th>Kategori</th><th>Durum</th><th>Stok</th><th>Satış</th><th>Yayında</th><th></th></tr>
  <?php foreach ($list as $p): ?>
  <tr>
    <td><?= e($p['name']) ?></td><td><?= e($p['category_name']) ?></td><td><?= status_badge($p['status']) ?></td>
    <td><?= (int) $p['stock'] ?></td><td><?= (int) $p['total_sales'] ?></td><td><?= $p['is_active'] ? 'Evet' : 'Hayır' ?></td>
    <td class="row">
      <a class="btn btn-sm" href="/admin/products.php?edit=<?= (int) $p['id'] ?>">Düzenle</a>
      <form method="post" class="inline" data-confirm="Ürün silinsin mi?">
        <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
        <button class="btn btn-sm btn-danger" type="submit">Sil</button>
      </form>
    </td>
  </tr>
  <?php endforeach; ?>
</table>
<?php endif;
admin_footer();
