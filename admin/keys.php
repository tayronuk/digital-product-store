<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/_layout.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_protect();
    $action = $_POST['action'] ?? '';

    if ($action === 'import') {
        $tid  = clean_int($_POST['tier_id'] ?? 0);
        $tier = DB::fetchOne('SELECT * FROM product_tiers WHERE id = ?', [$tid]);
        $lines = array_unique(array_filter(array_map('trim', preg_split('/\R/', (string) ($_POST['keys'] ?? '')))));
        if (!$tier || !$lines) {
            flash('error', 'Seçenek seçin ve en az bir anahtar girin.');
        } else {
            $added = 0;
            $dupes = 0;
            DB::beginTransaction();
            foreach ($lines as $k) {
                if (mb_strlen($k) > 255) {
                    $dupes++;
                    continue;
                }
                $added += DB::execute('INSERT IGNORE INTO license_keys (product_id, tier_id, key_value) VALUES (?, ?, ?)', [$tier['product_id'], $tid, $k]);
            }
            DB::commit();
            $dupes += count($lines) - $added - $dupes;
            audit('keys.import', 'product_tier', $tid, ['added' => $added, 'skipped' => $dupes]);
            flash('success', "$added anahtar eklendi" . ($dupes ? ", $dupes tanesi atlandı (yinelenen/geçersiz)." : '.'));
        }
    } elseif ($action === 'revoke' || $action === 'delete') {
        $kid = clean_int($_POST['key_id'] ?? 0);
        if ($action === 'revoke') {
            DB::execute("UPDATE license_keys SET status = 'revoked' WHERE id = ? AND status = 'available'", [$kid]);
        } else {
            DB::execute("DELETE FROM license_keys WHERE id = ? AND status = 'available'", [$kid]);
        }
        audit('keys.' . $action, 'license_key', $kid);
        flash('success', 'İşlem tamamlandı.');
    }
    redirect('/admin/keys.php');
}

$tiers = DB::fetchAll('SELECT pt.id, pt.label, p.name FROM product_tiers pt JOIN products p ON p.id = pt.product_id ORDER BY p.sort_order, pt.sort_order');
$filter = in_array($_GET['status'] ?? '', ['available', 'sold', 'revoked'], true) ? $_GET['status'] : '';
$page   = max(1, clean_int($_GET['page'] ?? 1));
$where  = $filter ? 'WHERE lk.status = ?' : '';
$params = $filter ? [$filter] : [];
$total  = (int) DB::fetchValue("SELECT COUNT(*) FROM license_keys lk $where", $params);
$rows   = DB::fetchAll(
    "SELECT lk.*, p.name, pt.label, o.order_ref FROM license_keys lk
     JOIN products p ON p.id = lk.product_id JOIN product_tiers pt ON pt.id = lk.tier_id
     LEFT JOIN orders o ON o.id = lk.order_id
     $where ORDER BY lk.id DESC LIMIT 50 OFFSET " . (($page - 1) * 50),
    $params
);

admin_header('Anahtarlar', 'keys');
?>
<form method="post" class="panel">
  <?= csrf_field() ?><input type="hidden" name="action" value="import">
  <h3>Toplu içe aktar</h3>
  <label>Ürün / seçenek</label>
  <select name="tier_id" required>
    <option value="">Seçin</option>
    <?php foreach ($tiers as $t): ?><option value="<?= (int) $t['id'] ?>"><?= e($t['name'] . ' — ' . $t['label']) ?></option><?php endforeach; ?>
  </select>
  <label>Anahtarlar (her satıra bir tane)</label>
  <textarea name="keys" required></textarea>
  <button class="btn btn-primary mt" type="submit">İçe aktar</button>
</form>

<div class="filters mt">
  <a class="chip <?= $filter === '' ? 'active' : '' ?>" href="/admin/keys.php">Tümü</a>
  <a class="chip <?= $filter === 'available' ? 'active' : '' ?>" href="?status=available">Stokta</a>
  <a class="chip <?= $filter === 'sold' ? 'active' : '' ?>" href="?status=sold">Satıldı</a>
  <a class="chip <?= $filter === 'revoked' ? 'active' : '' ?>" href="?status=revoked">İptal</a>
  <span class="muted small"><?= $total ?> kayıt</span>
</div>
<table>
  <tr><th>Anahtar</th><th>Ürün</th><th>Durum</th><th>Sipariş</th><th></th></tr>
  <?php foreach ($rows as $r): ?>
  <tr>
    <td class="mono"><?= e($r['key_value']) ?></td>
    <td><?= e($r['name'] . ' — ' . $r['label']) ?></td>
    <td><?= e($r['status']) ?></td>
    <td class="mono"><?= e($r['order_ref'] ?? '') ?></td>
    <td class="row"><?php if ($r['status'] === 'available'): ?>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="revoke"><input type="hidden" name="key_id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm" type="submit">İptal et</button></form>
      <form method="post" class="inline" data-confirm="Anahtar silinsin mi?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="key_id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-danger" type="submit">Sil</button></form>
    <?php endif; ?></td>
  </tr>
  <?php endforeach; ?>
</table>
<?php if ($total > 50): ?>
<div class="row mt">
  <?php for ($i = 1; $i <= (int) ceil($total / 50); $i++): ?>
    <a class="chip <?= $i === $page ? 'active' : '' ?>" href="?status=<?= e($filter) ?>&page=<?= $i ?>"><?= $i ?></a>
  <?php endfor; ?>
</div>
<?php endif;
admin_footer();
