<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
chdir(dirname(__DIR__));
define('SHERLOCK_STRICT_SCHEMA', true);
require 'config.php';
require 'db/bootstrap.php';
$password = getenv('PANEL_PASSWORD');
if (!is_string($password) || strlen($password) < 12) {
    throw new RuntimeException('PANEL_PASSWORD must contain at least 12 characters');
}
$stmt = $pdo->prepare("UPDATE admin SET password = ? WHERE id_admin = ? AND rule = 'administrator'");
$stmt->execute([password_hash($password, PASSWORD_DEFAULT), $adminnumber]);
$check = $pdo->prepare("SELECT COUNT(*) FROM admin WHERE id_admin = ? AND rule = 'administrator'");
$check->execute([$adminnumber]);
if ((int) $check->fetchColumn() !== 1) {
    throw new RuntimeException('Initial administrator was not created. Check database logs.');
}
echo "Database initialized. Configure the Telegram webhook separately.\n";
