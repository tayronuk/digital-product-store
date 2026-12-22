<?php
/**
 * Yorum moderasyonu. Yönetici yorumu gizleyebilir/gösterebilir veya silebilir;
 * yorum yazamaz ve içeriğini değiştiremez.
 */
declare(strict_types=1);
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/_layout.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_protect();
    $id = clean_int($_POST['review_id'] ?? 0);
    match ($_POST['action'] ?? '') {
        'toggle' => DB::execute('UPDATE reviews SET is_visible = 1 - is_visible WHERE id = ?', [$id]),
        'delete' => DB::execute('DELETE FROM reviews WHERE id = ?', [$id]),
        default  => 0,
    };
    audit('review.' . ($_POST['action'] ?? ''), 'review', $id);
    flash('success', 'Güncellendi.');
    redirect('/admin/reviews.php');
}

$rows = DB::fetchAll(
    'SELECT r.*, p.name AS product_name, o.order_ref FROM reviews r
     JOIN products p ON p.id = r.product_id LEFT JOIN orders o ON o.id = r.order_id
     ORDER BY r.id DESC LIMIT 200'
);

admin_header('Yorumlar', 'reviews');
?>
<table>
  <tr><th>Ürün</th><th>Puan</th><th>Yorum</th><th>Kaynak</th><th>Görünür</th><th></th></tr>
  <?php foreach ($rows as $r): ?>
  <tr>
    <td><?= e($r['product_name']) ?></td>
    <td><?= stars((int) $r['rating']) ?></td>
    <td><strong><?= e($r['title'] ?? '') ?></strong><br><?= e($r['body'] ?? '') ?><br><span class="small muted"><?= e($r['author_name']) ?></span></td>
    <td><?= $r['is_demo'] ? '<span class="badge badge-demo">Demo</span>' : '<span class="mono">' . e($r['order_ref']) . '</span>' ?></td>
    <td><?= $r['is_visible'] ? 'Evet' : 'Hayır' ?></td>
    <td class="row">
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="review_id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm" type="submit"><?= $r['is_visible'] ? 'Gizle' : 'Göster' ?></button></form>
      <form method="post" class="inline" data-confirm="Yorum silinsin mi?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="review_id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-danger" type="submit">Sil</button></form>
    </td>
  </tr>
  <?php endforeach; ?>
</table>
<?php admin_footer();
