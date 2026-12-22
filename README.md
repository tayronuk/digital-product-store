# Dijital Ürün Mağazası

Tema, şablon ve e-kitap gibi dijital ürünleri lisans anahtarıyla satan küçük bir PHP mağazası.

- PHP 8.1+ (pdo_mysql, curl, fileinfo), MySQL 8 veya MariaDB 10.4+
- Ödeme: Stripe Checkout (varsayılan **test modu**)
- Çerçeve ya da Composer bağımlılığı yok; dış CDN kullanılmıyor.

## Nasıl çalışır

1. Alıcı bir lisans seçer ve e-postasını girer. Sistem **bekleyen** bir sipariş açar ve alıcıyı Stripe ödeme sayfasına yönlendirir. Bu aşamada anahtar verilmez, stoktan da düşülmez.
2. Anahtar yalnızca ödeme **sunucu tarafında** doğrulandığında verilir:
   - Alıcı geri döndüğünde Stripe oturumu API'den yeniden okunur, ya da
   - imzası doğrulanmış bir Stripe webhook olayı gelir.

   Her iki durumda da oturum kimliği, sipariş referansı, tutar, para birimi, `payment_status=paid` ve mod (test/canlı) tek tek karşılaştırılır. Teslimat satır kilidiyle yapılır. Aynı sipariş iki kez onaylansa bile tek anahtar verilir.
3. Alıcı siparişine yalnızca kendisine verilen gizli bağlantıyla ulaşabilir. Veritabanında bu bağlantının sadece SHA-256 özeti saklanır.
4. **Yorumlar:** Yalnızca teslim edilmiş bir siparişin sahibi, o ürüne bir kez yorum yazabilir. Veritabanı kısıtı, siparişe bağlı olmayan gerçek yorumu reddeder. Örnek yorumlar "Demo" etiketiyle gösterilir ve puan ortalamasına katılmaz.
5. Yönetim panelinde "ödendi olarak işaretle" seçeneği yoktur. Ödemesi doğrulanmış ama stok bittiği için bekleyen siparişe, stok geldiğinde anahtar atanabilir.

## Kurulum

```bash
mysql -u root -p -e "CREATE DATABASE dijital_magaza CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root -p dijital_magaza < database.sql
cp .env.example .env              # DB ve Stripe test anahtarlarını girin
php bin/create-admin.php yonetici # şifre gizli olarak sorulur
```

Web sunucusunun kök dizini proje klasörü olmalıdır. `.htaccess` (Apache, `mod_rewrite`) şu yolları dışarıya kapatır: `includes/`, `bin/`, `tests/`, `storage/`, `.sql` dosyaları ve `.env`. Nginx kullanıyorsanız aynı kuralları sunucu ayarına ekleyin.

Yerel deneme:

```bash
php -S 127.0.0.1:8000 tests/router.php
```

### Stripe (test modu)

1. Stripe panelinde **Test mode**'u açın. Developers > API keys bölümündeki `sk_test_...` anahtarını `STRIPE_SECRET_KEY` olarak girin.
2. Developers > Webhooks bölümünde `https://alanadiniz/webhook.php` adresini ekleyin ve şu olayları seçin: `checkout.session.completed`, `checkout.session.async_payment_succeeded`. Signing secret değerini `STRIPE_WEBHOOK_SECRET` olarak girin. Yerelde `stripe listen --forward-to localhost:8000/webhook.php` komutu da kullanılabilir.
3. Test kartı: `4242 4242 4242 4242`, ileri tarihli herhangi bir son kullanma tarihi ve herhangi bir CVC.

`PAYMENT_MODE=test` iken yalnızca `sk_test_` anahtarları çalışır ve canlı ödemeler reddedilir. Canlıya geçmek için `PAYMENT_MODE=live` ve `sk_live_` anahtarı gerekir.

## Yayına almadan önce

- `database.sql` içindeki `DEMO-...` anahtarlarını ve demo yorumları silin ya da panelden iptal edin.
- `.env` içinde `APP_URL` değerini https ile başlayan adres yapın ve `APP_ENV=production` olarak ayarlayın.
- `uploads/` ve `storage/logs/` klasörleri web sunucusu tarafından yazılabilir olmalı.

## Testler

Uçtan uca testler gerçek bir veritabanı ve sahte bir Stripe API (`tests/stripe_mock.php`) ile çalışır. Gerçek Stripe'a istek gönderilmez. Test veritabanı her çalıştırmada sıfırlanır, bu yüzden **boş bir test veritabanı** kullanın:

```bash
DB_HOST=127.0.0.1 DB_PORT=3306 DB_NAME=magaza_test DB_USER=... DB_PASS=... bash tests/run.sh
```

## Lisans

MIT
