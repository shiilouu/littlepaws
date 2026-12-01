<?php
// Only for testing without XAMPP:  php -S localhost:8000 router.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#/(includes|database)/#', $path)) {
    http_response_code(403);
    return true;
}
if ($path === '/') {
    require __DIR__ . '/index.php';
    return true;
}
return false;
