<?php
// Only for testing without XAMPP:  php -S localhost:8000 router.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#/(includes|database)/|/api/routes/|/\.env#', $path)) {
    http_response_code(403);
    return true;
}
// REST API: /api/v1/... goes to api/index.php (Apache does this with api/.htaccess)
if (preg_match('#^/api/v1(/|$)#', $path)) {
    require __DIR__ . '/api/index.php';
    return true;
}
if ($path === '/') {
    require __DIR__ . '/index.php';
    return true;
}
return false;
