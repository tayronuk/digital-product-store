-- ============================================================
-- Dijital ürün mağazası: şema + örnek veri
-- MySQL 8 / MariaDB 10.4+ · InnoDB · utf8mb4
-- Kurulum: mysql -u root -p dijital_magaza < database.sql
-- Yönetici hesabı bu dosyada YOKTUR: php bin/create-admin.php ile oluşturun.
-- ============================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS audit_log, payment_events, reviews, order_keys, orders, license_keys,
                     product_tiers, products, categories, settings, login_attempts, admins;

CREATE TABLE admins (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username      VARCHAR(60)  NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  last_login_at DATETIME     DEFAULT NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_admins_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_attempts (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ip_address   VARCHAR(45) NOT NULL,
  username     VARCHAR(60) NOT NULL DEFAULT '',
  success      TINYINT(1)  NOT NULL DEFAULT 0,
  attempted_at DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ip_time (ip_address, attempted_at),
  KEY idx_user_time (username, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categories (
  id         SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug       VARCHAR(80)  NOT NULL,
  name       VARCHAR(100) NOT NULL,
  sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_categories_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE products (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  category_id       SMALLINT UNSIGNED NOT NULL,
  slug              VARCHAR(120) NOT NULL,
  name              VARCHAR(160) NOT NULL,
  short_description VARCHAR(300) DEFAULT NULL,
  description       TEXT         DEFAULT NULL COMMENT 'Düz metin; çıktıda kaçışlanır',
  specs             TEXT         DEFAULT NULL COMMENT 'JSON nesnesi: {"Biçim":"PDF"}',
  cover_image       VARCHAR(255) DEFAULT NULL,
  status            ENUM('available','coming_soon','unavailable') NOT NULL DEFAULT 'available',
  is_featured       TINYINT(1)   NOT NULL DEFAULT 0,
  is_active         TINYINT(1)   NOT NULL DEFAULT 1,
  sort_order        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  total_sales       INT UNSIGNED NOT NULL DEFAULT 0,
  created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_products_slug (slug),
  KEY idx_category_active (category_id, is_active),
  CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_tiers (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id     INT UNSIGNED NOT NULL,
  label          VARCHAR(60)  NOT NULL,
  price          DECIMAL(10,2) NOT NULL,
  original_price DECIMAL(10,2) DEFAULT NULL,
  sort_order     TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_tier_product (product_id),
  CONSTRAINT fk_tiers_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT chk_tier_price CHECK (price > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE license_keys (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id INT UNSIGNED NOT NULL,
  tier_id    INT UNSIGNED NOT NULL,
  key_value  VARCHAR(255) NOT NULL,
  status     ENUM('available','sold','revoked') NOT NULL DEFAULT 'available',
  order_id   BIGINT UNSIGNED DEFAULT NULL,
  sold_at    DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_key_value (key_value),
  KEY idx_key_stock (product_id, tier_id, status),
  CONSTRAINT fk_keys_product FOREIGN KEY (product_id) REFERENCES products (id),
  CONSTRAINT fk_keys_tier    FOREIGN KEY (tier_id)    REFERENCES product_tiers (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE orders (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_ref          VARCHAR(20)   NOT NULL,
  email              VARCHAR(180)  NOT NULL,
  product_id         INT UNSIGNED  NOT NULL,
  tier_id            INT UNSIGNED  NOT NULL,
  unit_price         DECIMAL(10,2) NOT NULL,
  total_amount       DECIMAL(10,2) NOT NULL,
  currency           CHAR(3)       NOT NULL,
  payment_provider   VARCHAR(20)   NOT NULL DEFAULT 'stripe',
  payment_session_id VARCHAR(255)  DEFAULT NULL,
  payment_intent     VARCHAR(255)  DEFAULT NULL,
  status             ENUM('pending','paid','delivered','refunded','cancelled') NOT NULL DEFAULT 'pending',
  access_token_hash  CHAR(64)      NOT NULL COMMENT 'Alıcı erişim anahtarının SHA-256 özeti',
  paid_at            DATETIME      DEFAULT NULL,
  delivered_at       DATETIME      DEFAULT NULL,
  created_at         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_order_ref (order_ref),
  UNIQUE KEY uq_payment_session (payment_session_id),
  KEY idx_order_status (status, created_at),
  CONSTRAINT fk_orders_product FOREIGN KEY (product_id) REFERENCES products (id),
  CONSTRAINT fk_orders_tier    FOREIGN KEY (tier_id)    REFERENCES product_tiers (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_keys (
  id       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL,
  key_id   BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_key_once (key_id),
  KEY idx_ok_order (order_id),
  CONSTRAINT fk_ok_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_ok_key   FOREIGN KEY (key_id)   REFERENCES license_keys (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Yorumlar: gerçek yorum mutlaka teslim edilmiş bir siparişe bağlıdır (sipariş
-- başına bir yorum). order_id'si olmayan tek tür, "demo" etiketli örnek yorumdur.
CREATE TABLE reviews (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id  INT UNSIGNED NOT NULL,
  order_id    BIGINT UNSIGNED DEFAULT NULL,
  author_name VARCHAR(60)  NOT NULL,
  rating      TINYINT UNSIGNED NOT NULL,
  title       VARCHAR(100) DEFAULT NULL,
  body        TEXT         DEFAULT NULL,
  is_demo     TINYINT(1)   NOT NULL DEFAULT 0,
  is_visible  TINYINT(1)   NOT NULL DEFAULT 1,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_review_order (order_id),
  KEY idx_review_product (product_id, is_visible),
  CONSTRAINT fk_reviews_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_reviews_order   FOREIGN KEY (order_id)   REFERENCES orders (id) ON DELETE CASCADE,
  CONSTRAINT chk_review_rating  CHECK (rating BETWEEN 1 AND 5),
  CONSTRAINT chk_review_source  CHECK ((is_demo = 1 AND order_id IS NULL) OR (is_demo = 0 AND order_id IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_events (
  event_id    VARCHAR(255) NOT NULL,
  type        VARCHAR(100) NOT NULL,
  received_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
  `key`   VARCHAR(80) NOT NULL,
  `value` TEXT        DEFAULT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_log (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_id    INT UNSIGNED    DEFAULT NULL,
  action      VARCHAR(120)    NOT NULL,
  entity_type VARCHAR(60)     DEFAULT NULL,
  entity_id   BIGINT UNSIGNED DEFAULT NULL,
  meta        TEXT            DEFAULT NULL,
  created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_audit_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- Örnek veri
-- ------------------------------------------------------------
INSERT INTO settings (`key`, `value`) VALUES
('site_name',     'Dijital Mağaza'),
('site_tagline',  'Temalar, şablonlar ve e-kitaplar'),
('contact_email', 'destek@example.com');

INSERT INTO categories (id, slug, name, sort_order) VALUES
(1, 'temalar',    'Temalar',    1),
(2, 'sablonlar',  'Şablonlar',  2),
(3, 'e-kitaplar', 'E-kitaplar', 3);

INSERT INTO products (id, category_id, slug, name, short_description, description, specs, status, is_featured, sort_order) VALUES
(1, 1, 'nova-kurumsal-tema', 'Nova Kurumsal Web Teması',
 'Hızlı, erişilebilir ve mobil uyumlu kurumsal site teması.',
 'Nova, küçük ve orta ölçekli şirketler için hazırlanmış çok sayfalı bir HTML/CSS temasıdır.\n\nİçerik: ana sayfa, hakkımızda, hizmetler, blog, iletişim ve 404 sayfaları; açık/koyu renk düzeni; Sass kaynak dosyaları ve kurulum belgesi.',
 '{"Biçim":"HTML, CSS, JS","Uyumluluk":"Güncel tarayıcılar","Sayfa sayısı":"12","Güncellemeler":"1 yıl"}',
 'available', 1, 1),
(2, 1, 'pastel-blog-tema', 'Pastel Blog Teması',
 'Okunabilirliğe odaklı, sade bir kişisel blog teması.',
 'Pastel; uzun yazılar için rahat bir tipografi, etiket ve arşiv sayfaları, karanlık mod ve RSS şablonu içerir. Statik site oluşturucularla kullanılabilir.',
 '{"Biçim":"HTML, CSS","Uyumluluk":"Hugo, Eleventy, Jekyll","Güncellemeler":"1 yıl"}',
 'available', 1, 2),
(3, 2, 'sunum-sablon-paketi', 'Sunum Şablonu Paketi (40 slayt)',
 'Yatırımcı sunumu, proje raporu ve eğitim için 40 düzenlenebilir slayt.',
 'Paket; kapak, gündem, zaman çizelgesi, grafik, ekip ve kapanış slaytlarını içerir. Tüm renkler ve yazı tipleri tek yerden değiştirilebilir.',
 '{"Biçim":"PPTX, Google Slaytlar, Keynote","Slayt":"40","En-boy":"16:9"}',
 'available', 1, 3),
(4, 2, 'fatura-teklif-sablonlari', 'Fatura ve Teklif Şablonları',
 'Serbest çalışanlar için 8 adet düzenlenebilir fatura ve teklif şablonu.',
 'Otomatik toplam hesaplayan elektronik tablo sürümleri ve yazdırmaya hazır belge sürümleri birlikte gelir.',
 '{"Biçim":"XLSX, DOCX, Google E-Tablolar","Şablon":"8"}',
 'available', 0, 4),
(5, 3, 'php-ile-web-gelistirme', 'Sıfırdan PHP ile Web Geliştirme',
 'Temelden güvenli form işleme ve veritabanına kadar uygulamalı e-kitap.',
 '14 bölüm: PHP temelleri, formlar, oturumlar, PDO ile veritabanı, güvenlik (XSS, CSRF, SQL enjeksiyonu), basit bir mağaza uygulaması. Örnek kodlar dahildir.',
 '{"Biçim":"PDF, EPUB","Sayfa":"260","Dil":"Türkçe"}',
 'available', 1, 5),
(6, 3, 'kucuk-isletmeler-dijital-pazarlama', 'Küçük İşletmeler için Dijital Pazarlama',
 'Bütçesi sınırlı işletmeler için adım adım dijital pazarlama rehberi.',
 'Yerel arama görünürlüğü, e-posta bültenleri, sosyal medya planlaması ve ölçümleme üzerine pratik bir rehber.',
 '{"Biçim":"PDF, EPUB","Dil":"Türkçe"}',
 'coming_soon', 0, 6);

INSERT INTO product_tiers (id, product_id, label, price, original_price, sort_order) VALUES
(1, 1, 'Kişisel lisans (1 site)',   499.00,  NULL,   1),
(2, 1, 'Ticari lisans (5 site)',   1299.00, 1599.00, 2),
(3, 2, 'Kişisel lisans',            299.00,  NULL,   1),
(4, 2, 'Ticari lisans',             799.00,  NULL,   2),
(5, 3, 'Standart lisans',           349.00,  449.00, 1),
(6, 4, 'Standart lisans',           199.00,  NULL,   1),
(7, 5, 'PDF + EPUB',                149.00,  NULL,   1),
(8, 6, 'PDF + EPUB',                129.00,  NULL,   1);

-- Örnek teslimat anahtarları (gerçek değildir; yayına almadan önce silin ve
-- yönetim panelinden kendi anahtarlarınızı içe aktarın).
INSERT INTO license_keys (product_id, tier_id, key_value) VALUES
(1, 1, 'DEMO-NOVA-K-0001'), (1, 1, 'DEMO-NOVA-K-0002'), (1, 1, 'DEMO-NOVA-K-0003'),
(1, 2, 'DEMO-NOVA-T-0001'), (1, 2, 'DEMO-NOVA-T-0002'),
(2, 3, 'DEMO-PASTEL-K-0001'), (2, 3, 'DEMO-PASTEL-K-0002'), (2, 3, 'DEMO-PASTEL-K-0003'),
(2, 4, 'DEMO-PASTEL-T-0001'),
(3, 5, 'DEMO-SUNUM-0001'), (3, 5, 'DEMO-SUNUM-0002'), (3, 5, 'DEMO-SUNUM-0003'),
(4, 6, 'DEMO-FATURA-0001'), (4, 6, 'DEMO-FATURA-0002'),
(5, 7, 'DEMO-PHPKITAP-0001'), (5, 7, 'DEMO-PHPKITAP-0002'), (5, 7, 'DEMO-PHPKITAP-0003');

-- Demo yorumlar: gerçek müşteri yorumu değildir, sitede "Demo" etiketiyle
-- gösterilir ve puan ortalamasına katılmaz.
INSERT INTO reviews (product_id, order_id, author_name, rating, title, body, is_demo) VALUES
(1, NULL, 'Örnek Kullanıcı', 5, 'Kurulumu kolay', 'Bu bir demo yorumdur: belgeler açık, tema birkaç dakikada ayağa kalktı.', 1),
(3, NULL, 'Örnek Kullanıcı', 4, 'İşe yarar slaytlar', 'Bu bir demo yorumdur: renkleri tek yerden değiştirmek zaman kazandırdı.', 1),
(5, NULL, 'Örnek Kullanıcı', 5, 'Anlaşılır anlatım', 'Bu bir demo yorumdur: güvenlik bölümü özellikle faydalı.', 1);
