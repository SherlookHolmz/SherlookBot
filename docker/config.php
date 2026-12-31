<?php
// Container configuration. Secrets are supplied through the environment.
$required = ['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'BOT_TOKEN', 'ADMIN_ID', 'APP_DOMAIN', 'BOT_USERNAME'];
foreach ($required as $key) {
    if (getenv($key) === false || getenv($key) === '') {
        throw new RuntimeException("Missing environment variable: " . $key);
    }
}
$dbhost = getenv('DB_HOST');
$dbname = getenv('DB_NAME');
$usernamedb = getenv('DB_USER');
$passworddb = getenv('DB_PASSWORD');
$APIKEY = getenv('BOT_TOKEN');
$adminnumber = getenv('ADMIN_ID');
$domainhosts = getenv('APP_DOMAIN');
$usernamebot = getenv('BOT_USERNAME');
$request_exec_timeout = null;
$pdo = new PDO("mysql:host={$dbhost};dbname={$dbname};charset=utf8mb4", $usernamedb, $passworddb, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
