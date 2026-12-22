<?php
// php -S için yönlendirici: .htaccess kurallarının bir kısmını taklit eder.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/(includes|storage|bin|tests)(/|$)|^/admin/_layout\.php$|/\.|\.(sql|md|example|log)$|^/config\.php$#', $path)) {
    http_response_code(403);
    exit('Forbidden');
}
return false;
