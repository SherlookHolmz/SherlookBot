<?php
return static function (PDO $pdo, Schema $schema): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS sherlock_delegates (
        admin_id varchar(200) PRIMARY KEY, permissions text NOT NULL, updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS sherlock_delegate_state (
        admin_id varchar(200) PRIMARY KEY, action varchar(30) NOT NULL, token varchar(32) NOT NULL,
        payload text NOT NULL, expires_at bigint NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS sherlock_delegate_audit (
        id bigint unsigned AUTO_INCREMENT PRIMARY KEY, actor varchar(200) NOT NULL,
        action varchar(40) NOT NULL, target varchar(200) NOT NULL, detail text NOT NULL,
        created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS sherlock_receipt_files (
        id_order varchar(80) PRIMARY KEY, file_id text NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
