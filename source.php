<?php
$archive = '/opt/sherlock-source.zip';
if (!is_file($archive)) {
    http_response_code(404);
    exit;
}
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="sherlock-source.zip"');
header('Content-Length: ' . filesize($archive));
readfile($archive);
