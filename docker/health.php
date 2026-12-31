<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
try {
    require dirname(__DIR__) . '/config.php';
    $pdo->query('SELECT 1 FROM admin LIMIT 1');
    exit(0);
} catch (Throwable $e) {
    exit(1);
}
