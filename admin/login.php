<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';

if (current_admin()) {
    redirect('/admin/index.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_protect();
    $username = clean_text($_POST['username'] ?? '', 60);
    $password = (string) ($_POST['password'] ?? '');

    if (is_locked_out($username)) {
        $error = 'Çok fazla hatalı deneme. 15 dakika sonra tekrar deneyin.';
    } else {
        $admin = DB::fetchOne('SELECT * FROM admins WHERE username = ? LIMIT 1', [$username]);
        // Kullanıcı yoksa da hash doğrulaması yapılır (zamanlama farkı olmasın).
        $hash = $admin['password_hash'] ?? password_hash(random_bytes(16), PASSWORD_DEFAULT);
        $ok   = password_verify($password, $hash) && $admin;
        record_login_attempt($username, (bool) $ok);
        if ($ok) {
            if (password_needs_rehash($admin['password_hash'], PASSWORD_DEFAULT)) {
                DB::execute('UPDATE admins SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $admin['id']]);
            }
            admin_login($admin);
            audit('admin.login', 'admin', (int) $admin['id']);
            redirect('/admin/index.php');
        }
        $error = 'Kullanıcı adı veya şifre hatalı.';
    }
}

send_security_headers();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Yönetici girişi</title>
<link rel="stylesheet" href="/assets/app.css">
</head>
<body>
<div class="panel login-box">
  <h1>Yönetici girişi</h1>
  <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <label for="u">Kullanıcı adı</label>
    <input id="u" type="text" name="username" required autocomplete="username" value="<?= e($_POST['username'] ?? '') ?>">
    <label for="p">Şifre</label>
    <input id="p" type="password" name="password" required autocomplete="current-password">
    <button class="btn btn-primary mt" type="submit">Giriş yap</button>
  </form>
</div>
</body>
</html>
