<?php

return static function (PDO $pdo, Schema $schema): void {
    if (!$schema->tableExists('config')) {
        return;
    }
    // Keep retired gateway settings for backup compatibility and recovery.
    // The active payment code does not use these legacy keys.
};
