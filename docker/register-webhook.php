<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
chdir(dirname(__DIR__));
require 'config.php';
if (!preg_match('/^[a-z0-9][a-z0-9.-]*\.[a-z]{2,}$/i', $domainhosts)) {
    throw new RuntimeException('APP_DOMAIN must be a public hostname.');
}
$pdo->prepare("INSERT INTO config (scope, name, value) VALUES ('setting', 'webhook_secret', ?) ON DUPLICATE KEY UPDATE value = IF(value IS NULL OR value = '', VALUES(value), value)")
    ->execute([bin2hex(random_bytes(24))]);
$secret = $pdo->query("SELECT value FROM config WHERE scope = 'setting' AND name = 'webhook_secret'")->fetchColumn();
if (!is_string($secret) || $secret === '') {
    throw new RuntimeException('Webhook secret could not be saved.');
}
$ch = curl_init("https://api.telegram.org/bot{$APIKEY}/setWebhook");
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => http_build_query(['url' => "https://{$domainhosts}/index.php?secret={$secret}"]),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 30,
]);
$response = curl_exec($ch);
$result = is_string($response) ? json_decode($response, true) : null;
if (!is_array($result) || empty($result['ok'])) {
    throw new RuntimeException('Telegram webhook registration failed. Check connectivity and HTTPS.');
}
echo "Telegram webhook registered.\n";
