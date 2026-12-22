<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_protect();
    if ($a = current_admin()) {
        audit('admin.logout', 'admin', (int) $a['id']);
    }
    admin_logout();
}
redirect('/admin/login.php');
