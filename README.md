# Digital Product Store (Dijital Mağaza)

[Türkçe](README.tr.md)

A small PHP store for digital products like themes, templates and e-books. The buyer pays through Stripe and gets a license key. No framework, no Composer.

The interface is in Turkish.

![Store front](docs/store.png)

![Product page](docs/product.png)

(The products are made-up samples.)

## What it does

- Sells products with one or more license options and hands out a key from stock
- Gives the key only after the server has checked the payment with Stripe, never because the browser says so
- Lets only real buyers write a review, once per product
- Has an admin panel for products, keys, orders and reviews
- Refuses live payments while it is in test mode

## Running it

You need PHP 8.1 or newer (pdo_mysql, curl, fileinfo) and MySQL 8 or MariaDB 10.4+.

```bash
git clone https://github.com/tayronuk/digital-product-store.git
cd digital-product-store
mysql -u root -p -e "CREATE DATABASE dijital_magaza CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root -p dijital_magaza < database.sql
cp .env.example .env
php bin/create-admin.php admin
php -S 127.0.0.1:8000 tests/router.php
```

Fill in the database settings and your Stripe test keys in `.env`. The admin command asks for a password.

### Stripe

1. Turn on test mode in Stripe and copy the `sk_test_...` key to `STRIPE_SECRET_KEY`.
2. Add a webhook for `https://your-domain/webhook.php` with the events `checkout.session.completed` and `checkout.session.async_payment_succeeded`. Copy its signing secret to `STRIPE_WEBHOOK_SECRET`.
3. Pay with the test card `4242 4242 4242 4242`, any future date and any CVC.

## How a key is delivered

An order starts as pending. When the buyer comes back, or when a signed webhook arrives, the server compares the session, order, amount, currency, status and mode with Stripe. Only then does it take a key from stock. The row is locked while this happens, so confirming the same order twice still gives one key.

The buyer opens the order with a secret link. The database only keeps a hash of it.

## Before you put it online

- Delete the `DEMO-...` keys and the demo reviews that come with `database.sql`.
- Set `APP_ENV=production` and an https `APP_URL`.
- Make `uploads/` and `storage/logs/` writable.
- The `.htaccess` file blocks private folders on Apache. On Nginx you have to add the same rules yourself.

## Tests

The tests run the whole purchase against a real database and a fake Stripe server. They wipe the database, so use an empty one.

```bash
DB_HOST=127.0.0.1 DB_PORT=3306 DB_NAME=store_test DB_USER=... DB_PASS=... bash tests/run.sh
```

## License

MIT
