<?php
/**
 * Yorum gönderimi. Yalnızca teslim edilmiş bir siparişin sahibi (geçerli erişim
 * anahtarı oturumda olan alıcı) o siparişteki ürüne bir kez yorum yazabilir.
 */
declare(strict_types=1);
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/');
}
csrf_protect();

$ref   = clean_text($_POST['ref'] ?? '', 20);
$token = (string) ($_SESSION['order_tokens'][$ref] ?? '');
$order = order_for_buyer($ref, $token);
$back  = '/order.php?ref=' . rawurlencode($ref);

if (!$order) {
    http_response_code(403);
    exit('Bu sipariş için yorum yetkiniz yok.');
}
if ($order['status'] !== 'delivered') {
    flash('error', 'Yorum, sipariş teslim edildikten sonra yazılabilir.');
    redirect($back);
}

$rating = clean_int($_POST['rating'] ?? 0);
$author = clean_text($_POST['author_name'] ?? '', 60);
$title  = clean_text($_POST['title'] ?? '', 100);
$body   = clean_text($_POST['body'] ?? '', 2000);

if ($rating < 1 || $rating > 5 || $author === '' || $body === '') {
    flash('error', 'Lütfen puan, ad ve yorum alanlarını doldurun.');
    redirect($back);
}

try {
    DB::execute(
        'INSERT INTO reviews (product_id, order_id, author_name, rating, title, body, is_demo, is_visible) VALUES (?, ?, ?, ?, ?, ?, 0, 1)',
        [$order['product_id'], $order['id'], $author, $rating, $title ?: null, $body]
    );
    flash('success', 'Yorumunuz yayınlandı, teşekkürler.');
} catch (PDOException $e) {
    // reviews.order_id UNIQUE: aynı sipariş için ikinci yorum reddedilir.
    if ($e->getCode() === '23000') {
        flash('error', 'Bu sipariş için zaten yorum yazdınız.');
    } else {
        throw $e;
    }
}
redirect($back);
