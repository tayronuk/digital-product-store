<?php
/**
 * Sipariş yönetimi. Bilinçli olarak "ödendi olarak işaretle" seçeneği YOKTUR:
 * bir sipariş yalnızca Stripe ödemesi sunucu tarafında doğrulanınca 'paid' olur.
 * Yönetici yalnızca doğrulanmış (paid) siparişe stok gelince anahtar atayabilir,
 * bekleyen siparişi iptal edebilir veya Stripe'ta yaptığı iadeyi kaydedebilir.
 */
declare(strict_types=1);
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/_layout.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_protect();
    $id     = clean_int($_POST['order_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    DB::beginTransaction();
    try {
        $o = DB::fetchOne('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$id]);
        $msg = ['error', 'Bu işlem bu sipariş durumunda yapılamaz.'];
        if ($o && $action === 'assign_key' && $o['status'] === 'paid') {
            $msg = assign_key_locked($o) === 'delivered'
                ? ['success', 'Anahtar atandı.']
                : ['error', 'Bu seçenek için stokta anahtar yok.'];
        } elseif ($o && $action === 'cancel' && $o['status'] === 'pending') {
            DB::execute("UPDATE orders SET status = 'cancelled' WHERE id = ?", [$id]);
            $msg = ['success', 'Sipariş iptal edildi.'];
        } elseif ($o && $action === 'refund' && in_array($o['status'], ['paid', 'delivered'], true)) {
            DB::execute("UPDATE orders SET status = 'refunded' WHERE id = ?", [$id]);
            DB::execute("UPDATE license_keys SET status = 'revoked' WHERE order_id = ?", [$id]);
            $msg = ['success', 'İade kaydedildi ve anahtar iptal edildi. Para iadesini Stripe panelinden yapmayı unutmayın.'];
        }
        DB::commit();
        if ($o && $msg[0] === 'success') {
            audit('order.' . $action, 'order', $id);
        }
        flash(...$msg);
    } catch (Throwable $e) {
        DB::rollBack();
        error_log('[admin/orders] ' . $e->getMessage());
        flash('error', 'İşlem başarısız.');
    }
    redirect('/admin/orders.php?' . http_build_query(array_intersect_key($_GET, ['status' => 1, 'q' => 1])));
}

$status = array_key_exists($_GET['status'] ?? '', ORDER_STATUSES) ? $_GET['status'] : '';
$q      = clean_text($_GET['q'] ?? '', 180);
$where  = [];
$params = [];
if ($status) {
    $where[]  = 'o.status = ?';
    $params[] = $status;
}
if ($q !== '') {
    $where[]  = '(o.order_ref = ? OR o.email = ?)';
    array_push($params, $q, $q);
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$orders = DB::fetchAll(
    "SELECT o.*, p.name AS product_name, pt.label AS tier_label FROM orders o
     JOIN products p ON p.id = o.product_id JOIN product_tiers pt ON pt.id = o.tier_id
     $whereSql ORDER BY o.id DESC LIMIT 100",
    $params
);

admin_header('Siparişler', 'orders');
?>
<div class="filters">
  <a class="chip <?= $status === '' ? 'active' : '' ?>" href="/admin/orders.php">Tümü</a>
  <?php foreach (ORDER_STATUSES as $k => $v): ?>
    <a class="chip <?= $status === $k ? 'active' : '' ?>" href="?status=<?= $k ?>"><?= e($v) ?></a>
  <?php endforeach; ?>
  <form method="get"><input type="text" name="q" value="<?= e($q) ?>" placeholder="Ref veya e-posta"><button class="btn btn-sm" type="submit">Ara</button></form>
</div>
<table>
  <tr><th>Ref</th><th>E-posta</th><th>Ürün</th><th>Tutar</th><th>Durum</th><th>Stripe oturumu</th><th>Tarih</th><th></th></tr>
  <?php foreach ($orders as $o): ?>
  <tr>
    <td class="mono"><?= e($o['order_ref']) ?></td>
    <td><?= e($o['email']) ?></td>
    <td><?= e($o['product_name'] . ' — ' . $o['tier_label']) ?></td>
    <td><?= format_money($o['total_amount'], $o['currency']) ?></td>
    <td><?= e(order_status_label($o['status'])) ?></td>
    <td class="mono small"><?= e($o['payment_session_id'] ?? '') ?></td>
    <td><?= e($o['created_at']) ?></td>
    <td class="row">
      <?php foreach (['assign_key' => ['paid', 'Anahtar ata', ''], 'cancel' => ['pending', 'İptal', 'Sipariş iptal edilsin mi?'], 'refund' => ['paid|delivered', 'İade kaydet', 'İade kaydedilsin ve anahtar iptal edilsin mi?']] as $act => [$when, $label, $confirm]):
          if (!in_array($o['status'], explode('|', $when), true)) continue; ?>
        <form method="post" class="inline" <?= $confirm ? 'data-confirm="' . e($confirm) . '"' : '' ?>>
          <?= csrf_field() ?><input type="hidden" name="action" value="<?= $act ?>"><input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
          <button class="btn btn-sm <?= $act === 'refund' ? 'btn-danger' : '' ?>" type="submit"><?= e($label) ?></button>
        </form>
      <?php endforeach; ?>
    </td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$orders): ?><tr><td colspan="8" class="muted">Sipariş yok.</td></tr><?php endif; ?>
</table>
<?php admin_footer();
