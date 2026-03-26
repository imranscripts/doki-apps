<?php
/**
 * PDF to Word - Download Handler
 */

require_once __DIR__ . '/../../includes/AppContext.php';

$app = new AppContext('pdf-to-word');
$user = $app->requireAuth();

$filename = basename($_GET['file'] ?? '');
if (!$filename || pathinfo($filename, PATHINFO_EXTENSION) !== 'docx') {
    http_response_code(400);
    die('Invalid file');
}

$wordPath = $app->getStoragePath() . '/words/' . $filename;

if (!file_exists($wordPath)) {
    http_response_code(404);
    die('File not found');
}

$app->audit('word_downloaded', $filename);

header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"');
header('Content-Length: ' . filesize($wordPath));
readfile($wordPath);
exit;
