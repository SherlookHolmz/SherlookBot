<?php
return static function (PDO $pdo, Schema $schema): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS sherlock_panel_access_requests (
        id_request varchar(32) PRIMARY KEY,
        user_id varchar(200) NOT NULL,
        user_note text NOT NULL,
        status varchar(16) NOT NULL DEFAULT 'pending',
        admin_id varchar(200) NULL,
        admin_note text NULL,
        created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
        decided_at timestamp NULL,
        INDEX idx_panel_access_user_status (user_id, status),
        INDEX idx_panel_access_status_created (status, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
