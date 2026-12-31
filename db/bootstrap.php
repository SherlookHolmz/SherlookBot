<?php

require_once __DIR__ . '/../function.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../botapi.php';
require_once __DIR__ . '/Schema.php';

global $pdo, $adminnumber;

$schema = new Schema($pdo, [
    'adminnumber' => $adminnumber,
    // Schema seeds must also work before the user and config tables exist.
    'textbotlang' => static fn() => require __DIR__ . '/../lang/fa.php',
]);

$schema->renameTables(require __DIR__ . '/renames.php');
$schema->applyTables(__DIR__ . '/tables', require __DIR__ . '/tables.php');
$schema->runMigrations(__DIR__ . '/migrations');
$schema->applyIndexes(require __DIR__ . '/indexes.php');

return $schema;
