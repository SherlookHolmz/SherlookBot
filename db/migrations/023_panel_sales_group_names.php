<?php
return static function (PDO $pdo, Schema $schema): void {
    $schema->addColumn('sherlock_panel_orders', 'group_names', '[]', 'text NULL');
};
