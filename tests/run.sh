#!/usr/bin/env bash
# Uçtan uca testleri çalıştırır. Gerekenler: php (pdo_mysql, curl), çalışan bir
# MySQL/MariaDB ve içinde BOŞ bir test veritabanı. Test veritabanı her seferinde
# database.sql ile sıfırlanır; asla canlı veritabanını vermeyin.
#
#   DB_HOST=127.0.0.1 DB_PORT=3306 DB_NAME=magaza_test DB_USER=... DB_PASS=... MYSQL=mysql tests/run.sh
set -euo pipefail
cd "$(dirname "$0")/.."

: "${DB_NAME:?DB_NAME gerekli (test veritabanı)}"
MYSQL="${MYSQL:-mysql}"
export APP_ENV=development APP_ENV_FILE=/nonexistent APP_URL=http://127.0.0.1:8098 CURRENCY=TRY \
       PAYMENT_MODE=test STRIPE_SECRET_KEY=sk_test_mock STRIPE_WEBHOOK_SECRET=whsec_test_mock \
       STRIPE_API_BASE=http://127.0.0.1:8099 DB_HOST DB_PORT DB_NAME DB_USER DB_PASS
export TEST_ADMIN_PASSWORD="test-$(php -r 'echo bin2hex(random_bytes(8));')"

"$MYSQL" -h"$DB_HOST" -P"$DB_PORT" -u"$DB_USER" -p"$DB_PASS" "$DB_NAME" < database.sql
ADMIN_PASSWORD="$TEST_ADMIN_PASSWORD" php bin/create-admin.php testadmin >/dev/null

rm -rf tests/.tmp && mkdir -p tests/.tmp
php -S 127.0.0.1:8099 tests/stripe_mock.php >tests/.tmp/mock.log 2>&1 & MOCK_PID=$!
php -S 127.0.0.1:8098 tests/router.php      >tests/.tmp/app.log  2>&1 & APP_PID=$!
trap 'kill $MOCK_PID $APP_PID 2>/dev/null || true' EXIT
sleep 1

php tests/e2e.php
