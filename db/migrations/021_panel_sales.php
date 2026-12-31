<?php
return static function (PDO $pdo, Schema $schema): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS sherlock_panel_orders (
        id_order varchar(80) PRIMARY KEY,
        payment_order_id varchar(80) NULL UNIQUE,
        user_id varchar(200) NOT NULL,
        panel_username varchar(64) NOT NULL,
        encrypted_password text NOT NULL,
        billing varchar(16) NOT NULL,
        group_ids text NOT NULL,
        quota_gb int unsigned NOT NULL,
        duration int unsigned NOT NULL,
        amount bigint unsigned NOT NULL,
        status varchar(20) NOT NULL DEFAULT 'unpaid',
        remote_admin_id varchar(64) NULL,
        expires_at bigint unsigned NULL,
        created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
        fulfilled_at timestamp NULL,
        INDEX idx_panel_order_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS sherlock_panel_drafts (
        user_id varchar(200) PRIMARY KEY,
        payload mediumtext NOT NULL,
        updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
