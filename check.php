<?php
$root = '';
require __DIR__ . '/includes/init.php';

echo '<pre>';
echo 'MySQL: ' . $pdo->query('SELECT VERSION()')->fetchColumn() . "\n";
echo 'Database: ' . $pdo->query('SELECT DATABASE()')->fetchColumn() . "\n\n";

$cols = array_column(rows('SHOW COLUMNS FROM users'), 'Field');
echo 'users columns: ' . implode(', ', $cols) . "\n\n";

foreach (rows('SELECT * FROM users') as $u) {
    $hash = $u['password'] ?? $u['password_hash'] ?? '';
    $ok = password_verify('Owner123!', $hash) || password_verify('Admin123!', $hash);
    echo $u['email'] . '  ->  ' . ($ok ? 'password OK' : 'password does NOT match') . "\n";
}