<?php
/**
 * Yönetici hesabı oluşturur veya şifresini değiştirir.
 * Kullanım: php bin/create-admin.php <kullanici_adi>
 * Şifre komut satırına yazılmaz (geçmişte kalmasın diye) — gizli olarak sorulur.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require_once __DIR__ . '/../config.php';

$username = $argv[1] ?? '';
if (!preg_match('/^[a-zA-Z0-9_.-]{3,60}$/', $username)) {
    fwrite(STDERR, "Kullanım: php bin/create-admin.php <kullanici_adi>\n");
    exit(1);
}

function read_secret(string $prompt): string
{
    $env = getenv('ADMIN_PASSWORD');
    if ($env !== false && $env !== '') {
        return $env;
    }
    fwrite(STDOUT, $prompt);
    if (DIRECTORY_SEPARATOR === '/') {
        system('stty -echo');
        $v = trim((string) fgets(STDIN));
        system('stty echo');
        fwrite(STDOUT, "\n");
        return $v;
    }
    return trim((string) fgets(STDIN));
}

$password = read_secret('Şifre (en az 12 karakter): ');
if (mb_strlen($password) < 12) {
    fwrite(STDERR, "Şifre en az 12 karakter olmalı.\n");
    exit(1);
}

DB::execute(
    'INSERT INTO admins (username, password_hash) VALUES (?, ?) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)',
    [$username, password_hash($password, PASSWORD_DEFAULT)]
);
echo "Yönetici kaydedildi: $username\n";
