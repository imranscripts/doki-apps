<?php
/**
 * Word to PDF Converter - Download Handler
 * 
 * Serves PDF files securely from app storage.
 * Supports both download and inline preview modes.
 */

require_once __DIR__ . '/../../includes/AppContext.php';

$app = new AppContext('word-to-pdf');
$user = $app->requireAuth();

$filename = $_GET['file'] ?? '';
if (!$filename) {
    http_response_code(400);
    die('File parameter required');
}

// Security: only allow PDF files, prevent directory traversal
$filename = basename($filename);
if (pathinfo($filename, PATHINFO_EXTENSION) !== 'pdf') {
    http_response_code(400);
    die('Invalid file type');
}

$pdfPath = $app->getStoragePath() . '/pdfs/' . $filename;

if (!file_exists($pdfPath)) {
    http_response_code(404);
    die('File not found');
}

// Check if preview mode (inline) or download
$preview = isset($_GET['preview']) && $_GET['preview'] === '1';

// Log access
$action = $preview ? 'pdf_previewed' : 'pdf_downloaded';
$app->audit($action, $filename, ($preview ? 'Previewed' : 'Downloaded') . ' PDF file');

// Serve file
header('Content-Type: application/pdf');
header('Content-Length: ' . filesize($pdfPath));
header('Cache-Control: private, max-age=3600');
header('Pragma: public');

if ($preview) {
    // Inline display for preview
    header('Content-Disposition: inline; filename="' . rawurlencode($filename) . '"');
} else {
    // Attachment for download
    header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"');
}

// Output file
readfile($pdfPath);
exit;
