<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$root = dirname(__DIR__);
$zip = new ZipArchive();
if ($zip->open($argv[1] ?? '/opt/sherlock-source.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    throw new RuntimeException('Could not create source archive.');
}
$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
);
foreach ($files as $file) {
    if (!$file->isFile() || $file->isLink()) {
        continue;
    }
    $name = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
    if (preg_match('#^(?:vendor/|\.git/|storage/|lang/override/|vpnbot/[0-9])#', $name)
        || preg_match('#(^|/)\.env(?:\.|$)|(?:^|/)\.run\.lock$|\.log(?:\.[0-9]+)?$|(?:^|/)error_log$#', $name)
        || $name === 'config.php' || $name === 'AUDIT.md') {
        continue;
    }
    $zip->addFile($file->getPathname(), $name);
}
$zip->addFile($root . '/docker/config.php', 'config.php');
$zip->close();
