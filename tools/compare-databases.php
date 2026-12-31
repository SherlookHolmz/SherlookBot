<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
[$script, $before, $after] = array_pad($argv, 3, '');
foreach ([$before, $after] as $schema) {
    if (!preg_match('/^[A-Za-z0-9_]+$/', $schema)) {
        fwrite(STDERR, "Usage: php compare-databases.php baseline target\n");
        exit(2);
    }
}
if ($before === $after || !getenv('VERIFY_DSN') || !getenv('VERIFY_USER')) {
    fwrite(STDERR, "Use distinct schemas and set VERIFY_DSN, VERIFY_USER, VERIFY_PASSWORD.\n");
    exit(2);
}
$pdo = new PDO(getenv('VERIFY_DSN'), getenv('VERIFY_USER'), getenv('VERIFY_PASSWORD') ?: '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$columns = $pdo->prepare("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=? ORDER BY TABLE_NAME,ORDINAL_POSITION");
$columns->execute([$before]);
$original = [];
foreach ($columns as $row) $original[$row['TABLE_NAME']][] = $row['COLUMN_NAME'];
$columns->execute([$after]);
$target = [];
foreach ($columns as $row) $target[$row['TABLE_NAME']][strtolower($row['COLUMN_NAME'])] = true;
if (!$original || !$target) throw new RuntimeException('Both schemas must exist and be visible.');
$keys = $pdo->prepare("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=? AND CONSTRAINT_NAME='PRIMARY' ORDER BY TABLE_NAME,ORDINAL_POSITION");
$keys->execute([$before]);
$primary = [];
foreach ($keys as $row) $primary[$row['TABLE_NAME']][] = $row['COLUMN_NAME'];
$differences = 0;
$compared = 0;
foreach ($original as $table => $fields) {
    foreach (array_merge([$table], $fields) as $identifier) {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $identifier)) throw new RuntimeException('Unsupported identifier');
    }
    if (!isset($target[$table])) { echo "$table: missing table\n"; $differences++; continue; }
    $a = $pdo->query("SELECT COUNT(*) FROM `$before`.`$table`")->fetchColumn();
    $b = $pdo->query("SELECT COUNT(*) FROM `$after`.`$table`")->fetchColumn();
    if ($a != $b) { echo "$table: count $a -> $b\n"; $differences++; }
    $common = [];
    foreach ($fields as $field) {
        if (!isset($target[$table][strtolower($field)])) { echo "$table: missing column $field\n"; $differences++; }
        else $common[] = $field;
    }
    if (empty($primary[$table])) { echo "$table: count only (no primary key)\n"; continue; }
    foreach ($primary[$table] as $key) {
        if (!isset($target[$table][strtolower($key)])) continue 2;
    }
    $join = implode(' AND ', array_map(fn($k) => "b.`$k`=a.`$k`", $primary[$table]));
    $select = ['COUNT(*) AS matched'];
    foreach ($common as $i => $field) $select[] = "SUM(NOT (BINARY b.`$field` <=> BINARY a.`$field`)) AS c$i";
    if (!$select) continue;
    $result = $pdo->query("SELECT ".implode(',', $select)." FROM `$before`.`$table` b JOIN `$after`.`$table` a ON $join")->fetch();
    if ($result['matched'] != $a) { echo "$table: primary keys differ\n"; $differences++; }
    $compared++;
    foreach ($common as $i => $field) {
        if (($result["c$i"] ?? 0) > 0) { echo "$table.$field: {$result["c$i"]} changed\n"; $differences++; }
    }
}
echo "Compared $compared keyed tables. Differences: $differences\n";
exit($differences ? 1 : 0);
