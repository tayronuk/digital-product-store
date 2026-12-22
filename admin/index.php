<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/_layout.php';
require_admin();

$stats = [
    'Gelir (teslim/ödenmiş)' => format_money((float) DB::fetchValue("SELECT COALESCE(SUM(total_amount),0) FROM orders WHERE status IN ('paid','delivered')")),
    'Teslim edilen sipariş'  => (int) DB::fetchValue("SELECT COUNT(*) FROM orders WHERE status = 'delivered'"),
    'Anahtar bekleyen'       => (int) DB::fetchValue("SELECT COUNT(*) FROM orders WHERE status = 'paid'"),
    'Stoktaki anahtar'       => (int) DB::fetchValue("SELECT COUNT(*) FROM license_keys WHERE status = 'available'"),
];
$stock = DB::fetchAll(
    "SELECT p.name, pt.label, COUNT(lk.id) AS n
     FROM product_tiers pt JOIN products p ON p.id = pt.product_id
     LEFT JOIN license_keys lk ON lk.tier_id = pt.id AND lk.status = 'available'
     WHERE p.is_active = 1 GROUP BY pt.id ORDER BY n, p.sort_order"
);
$recent = DB::fetchAll(
    'SELECT o.order_ref, o.status, o.total_amount, o.currency, o.created_at, p.name FROM orders o JOIN products p ON p.id = o.product_id ORDER BY o.id DESC LIMIT 10'
);

admin_header('Özet', 'index');
?>
<div class="stats">
  <?php foreach ($stats as $label => $v): ?>
    <div class="panel"><span class="muted small"><?= e($label) ?></span><b><?= e((string) $v) ?></b></div>
  <?php endforeach; ?>
</div>

<h2>Stok durumu</h2>
<table>
  <tr><th>Ürün</th><th>Seçenek</th><th>Kalan anahtar</th></tr>
  <?php foreach ($stock as $s): ?>
    <tr><td><?= e($s['name']) ?></td><td><?= e($s['label']) ?></td><td><?= (int) $s['n'] ?></td></tr>
  <?php endforeach; ?>
</table>

<h2 class="mt">Son siparişler</h2>
<table>
  <tr><th>Ref</th><th>Ürün</th><th>Tutar</th><th>Durum</th><th>Tarih</th></tr>
  <?php foreach ($recent as $o): ?>
    <tr>
      <td class="mono"><?= e($o['order_ref']) ?></td><td><?= e($o['name']) ?></td>
      <td><?= format_money($o['total_amount'], $o['currency']) ?></td>
      <td><?= e(order_status_label($o['status'])) ?></td><td><?= e($o['created_at']) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$recent): ?><tr><td colspan="5" class="muted">Henüz sipariş yok.</td></tr><?php endif; ?>
</table>
<?php admin_footer();
