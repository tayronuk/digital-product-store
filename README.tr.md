# Dijital Ürün Mağazası (Dijital Mağaza)

[English](README.md)

Tema, şablon ve e-kitap gibi dijital ürünler için küçük bir PHP mağazası. Alıcı Stripe ile öder ve lisans anahtarını alır. Framework ve Composer yok.

![Mağaza ana sayfası](docs/store.png)

![Ürün sayfası](docs/product.png)

(Ürünler örnektir.)

## Neler yapıyor

- Bir ya da daha fazla lisans seçeneği olan ürünler satar, anahtarı stoktan verir
- Anahtarı ancak sunucu ödemeyi Stripe'tan doğruladıktan sonra verir, tarayıcının sözüne güvenmez
- Yalnızca gerçek alıcılara, ürün başına bir yorum hakkı tanır
- Ürünler, anahtarlar, siparişler ve yorumlar için yönetim paneli vardır
- Test modundayken gerçek ödeme kabul etmez

## Çalıştırma

PHP 8.1 ya da üstü (pdo_mysql, curl, fileinfo) ve MySQL 8 ya da MariaDB 10.4+ gerekir.

```bash
git clone https://github.com/tayronuk/digital-product-store.git
cd digital-product-store
mysql -u root -p -e "CREATE DATABASE dijital_magaza CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root -p dijital_magaza < database.sql
cp .env.example .env
php bin/create-admin.php admin
php -S 127.0.0.1:8000 tests/router.php
```

`.env` içine veritabanı ayarlarını ve Stripe test anahtarlarını yaz. Yönetici komutu bir şifre sorar.

### Stripe

1. Stripe'ta test modunu aç ve `sk_test_...` anahtarını `STRIPE_SECRET_KEY` alanına yaz.
2. `https://alan-adin/webhook.php` için `checkout.session.completed` ve `checkout.session.async_payment_succeeded` olaylarıyla bir webhook ekle. İmza anahtarını `STRIPE_WEBHOOK_SECRET` alanına yaz.
3. `4242 4242 4242 4242` test kartı, ileri bir tarih ve herhangi bir CVC ile öde.

## Anahtar nasıl teslim ediliyor

Sipariş beklemede başlar. Alıcı geri döndüğünde ya da imzalı bir webhook geldiğinde sunucu oturumu, siparişi, tutarı, para birimini, durumu ve modu Stripe ile karşılaştırır. Ancak ondan sonra stoktan anahtar alır. Bu sırada satır kilitlidir, aynı sipariş iki kez onaylansa da tek anahtar verilir.

Alıcı siparişi gizli bir bağlantıyla açar. Veritabanında yalnızca bunun özeti (hash) durur.

## Yayına almadan önce

- `database.sql` ile gelen `DEMO-...` anahtarlarını ve örnek yorumları sil.
- `APP_ENV=production` yap ve https ile başlayan bir `APP_URL` yaz.
- `uploads/` ve `storage/logs/` klasörlerini yazılabilir yap.
- `.htaccess` dosyası Apache'de özel klasörleri kapatır. Nginx'te aynı kuralları kendin eklemelisin.

## Testler

Testler satın almanın tamamını gerçek bir veritabanı ve sahte bir Stripe sunucusuyla dener. Veritabanını sildikleri için boş bir tane kullan.

```bash
DB_HOST=127.0.0.1 DB_PORT=3306 DB_NAME=store_test DB_USER=... DB_PASS=... bash tests/run.sh
```

## Lisans

MIT
