<?php
/**
 * Word to PDF Converter - Conversion History
 * 
 * Shows recent document conversions with preview and management.
 */

require_once __DIR__ . '/../../includes/AppContext.php';

$app = new AppContext('word-to-pdf');
$user = $app->requireAuth();
$layout = $app->getLayout();

// Load history
$history = [];
$content = $app->readFile('conversions.json');
if ($content) {
    $history = json_decode($content, true) ?: [];
}

// Calculate stats
$totalConversions = count($history);
$totalOriginalSize = array_sum(array_column($history, 'size_original'));
$totalPdfSize = array_sum(array_column($history, 'size_pdf'));

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if ($action === 'clear') {
        // Clear all history and files
        $pdfsDir = $app->getStoragePath() . '/pdfs';
        $uploadsDir = $app->getStoragePath() . '/uploads';
        
        foreach ($history as $item) {
            @unlink($pdfsDir . '/' . basename($item['pdf_file'] ?? ''));
            @unlink($uploadsDir . '/' . basename($item['original_file'] ?? ''));
        }
        
        $app->writeFile('conversions.json', '[]');
        $app->audit('history_cleared', null, 'Cleared all conversion history');
        
        header('Location: history.php');
        exit;
        
    } elseif ($action === 'delete' && isset($_POST['pdf_file'])) {
        $pdfFile = basename($_POST['pdf_file']);
        $pdfPath = $app->getStoragePath() . '/pdfs/' . $pdfFile;
        
        // Find and remove from history
        $originalFile = null;
        foreach ($history as $item) {
            if ($item['pdf_file'] === $pdfFile) {
                $originalFile = $item['original_file'] ?? null;
                break;
            }
        }
        
        // Delete files
        if (file_exists($pdfPath)) {
            @unlink($pdfPath);
        }
        if ($originalFile) {
            @unlink($app->getStoragePath() . '/uploads/' . basename($originalFile));
        }
        
        // Update history
        $history = array_filter($history, fn($item) => $item['pdf_file'] !== $pdfFile);
        $app->writeFile('conversions.json', json_encode(array_values($history), JSON_PRETTY_PRINT));
        $app->audit('pdf_deleted', $pdfFile, 'Deleted PDF file');
        
        header('Location: history.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php $layout->renderHead('Word to PDF - History'); ?>
    <style>
        .history-container {
            max-width: 1000px;
        }

        /* Stats Cards */
        .stats-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 32px;
        }

        .stat-card {
            padding: 20px;
            background: var(--bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: 12px;
        }

        .stat-card-label {
            font-size: 13px;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 8px;
        }

        .stat-card-value {
            font-size: 28px;
            font-weight: 700;
            color: var(--text-primary);
        }

        .stat-card-value.accent {
            color: #dc2626;
        }

        /* Header */
        .history-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            flex-wrap: wrap;
            gap: 16px;
        }

        .history-title {
            font-size: 20px;
            font-weight: 600;
            color: var(--text-primary);
            margin: 0;
        }

        .header-actions {
            display: flex;
            gap: 12px;
        }

        .btn-secondary {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 16px;
            background: var(--bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            color: var(--text-secondary);
            font-size: 14px;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
        }

        .btn-secondary:hover {
            background: var(--bg-tertiary);
            border-color: var(--text-muted);
        }

        .btn-danger {
            color: #ef4444;
            border-color: rgba(239, 68, 68, 0.3);
        }

        .btn-danger:hover {
            background: rgba(239, 68, 68, 0.1);
            border-color: #ef4444;
        }

        /* History List */
        .history-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .history-item {
            display: grid;
            grid-template-columns: auto 1fr auto auto;
            gap: 20px;
            align-items: center;
            padding: 20px;
            background: var(--bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            transition: all 0.2s;
        }

        .history-item:hover {
            border-color: var(--accent-primary);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .history-icon {
            width: 52px;
            height: 52px;
            border-radius: 10px;
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 22px;
            flex-shrink: 0;
        }

        .history-info {
            min-width: 0;
        }

        .history-filename {
            font-weight: 600;
            font-size: 15px;
            color: var(--text-primary);
            margin-bottom: 6px;
            word-break: break-word;
        }

        .history-meta {
            display: flex;
            gap: 16px;
            font-size: 13px;
            color: var(--text-secondary);
            flex-wrap: wrap;
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .meta-item i {
            font-size: 11px;
            opacity: 0.7;
        }

        .history-time {
            text-align: right;
            font-size: 13px;
            color: var(--text-muted);
            white-space: nowrap;
        }

        .history-time-date {
            font-weight: 500;
            color: var(--text-secondary);
        }

        .history-actions {
            display: flex;
            gap: 8px;
        }

        .action-btn {
            padding: 8px 14px;
            border: none;
            border-radius: 8px;
            font-size: 13px;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .action-btn-primary {
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            color: white;
        }

        .action-btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.3);
        }

        .action-btn-ghost {
            background: transparent;
            color: var(--text-secondary);
            border: 1px solid var(--border-color);
        }

        .action-btn-ghost:hover {
            background: var(--bg-tertiary);
        }

        .action-btn-delete {
            background: transparent;
            color: var(--text-muted);
            border: 1px solid transparent;
            padding: 8px 10px;
        }

        .action-btn-delete:hover {
            background: rgba(239, 68, 68, 0.1);
            color: #ef4444;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 80px 20px;
            color: var(--text-muted);
        }

        .empty-icon {
            font-size: 64px;
            margin-bottom: 24px;
            opacity: 0.3;
        }

        .empty-title {
            font-size: 20px;
            font-weight: 600;
            color: var(--text-secondary);
            margin: 0 0 8px 0;
        }

        .empty-text {
            margin-bottom: 24px;
        }

        .btn-primary {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 15px;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.2s;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 16px rgba(220, 38, 38, 0.4);
        }

        /* Preview Modal */
        .modal-backdrop {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.7);
            z-index: 1000;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .modal-backdrop.show {
            display: flex;
        }

        .modal-content {
            background: var(--bg-primary);
            border-radius: 16px;
            width: 100%;
            max-width: 900px;
            max-height: 90vh;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 16px 20px;
            border-bottom: 1px solid var(--border-color);
        }

        .modal-title {
            font-weight: 600;
            font-size: 16px;
            color: var(--text-primary);
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 20px;
            color: var(--text-muted);
            cursor: pointer;
            padding: 4px 8px;
        }

        .modal-close:hover {
            color: var(--text-primary);
        }

        .modal-body {
            flex: 1;
            overflow: hidden;
        }

        .modal-body iframe {
            width: 100%;
            height: 70vh;
            border: none;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .history-item {
                grid-template-columns: auto 1fr;
                grid-template-rows: auto auto;
            }

            .history-time {
                grid-column: 2;
                text-align: left;
            }

            .history-actions {
                grid-column: 1 / -1;
                justify-content: flex-start;
            }
        }
    </style>
</head>
<body>
    <div class="app-container">
        <?php $layout->renderSidebar(); ?>

        <main class="main-content">
            <div class="content-area">
                <?php $app->renderAppHeader(); ?>

                <div class="history-container">
                    <?php if (!empty($history)): ?>
                    <!-- Stats -->
                    <div class="stats-row">
                        <div class="stat-card">
                            <div class="stat-card-label">Total Conversions</div>
                            <div class="stat-card-value accent"><?= number_format($totalConversions) ?></div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-card-label">Original Files Size</div>
                            <div class="stat-card-value"><?= $app->formatSize($totalOriginalSize) ?></div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-card-label">PDF Files Size</div>
                            <div class="stat-card-value"><?= $app->formatSize($totalPdfSize) ?></div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Header -->
                    <div class="history-header">
                        <h2 class="history-title">Conversion History</h2>
                        <?php if (!empty($history)): ?>
                        <div class="header-actions">
                            <a href="index.php" class="btn-secondary">
                                <i class="fas fa-plus"></i>
                                New Conversion
                            </a>
                            <form method="POST" style="margin: 0;">
                                <input type="hidden" name="action" value="clear">
                                <button type="submit" class="btn-secondary btn-danger" 
                                        onclick="return confirm('Delete all history and PDF files? This cannot be undone.')">
                                    <i class="fas fa-trash"></i>
                                    Clear All
                                </button>
                            </form>
                        </div>
                        <?php endif; ?>
                    </div>

                    <?php if (empty($history)): ?>
                    <!-- Empty State -->
                    <div class="empty-state">
                        <div class="empty-icon">
                            <i class="fas fa-history"></i>
                        </div>
                        <h3 class="empty-title">No conversions yet</h3>
                        <p class="empty-text">Convert your first document to see your history here</p>
                        <a href="index.php" class="btn-primary">
                            <i class="fas fa-file-upload"></i>
                            Convert a Document
                        </a>
                    </div>
                    <?php else: ?>
                    <!-- History List -->
                    <div class="history-list">
                        <?php foreach ($history as $item): ?>
                        <?php
                            $pdfExists = file_exists($app->getStoragePath() . '/pdfs/' . ($item['pdf_file'] ?? ''));
                            $timestamp = strtotime($item['timestamp'] ?? 'now');
                        ?>
                        <div class="history-item">
                            <div class="history-icon">
                                <i class="fas fa-file-pdf"></i>
                            </div>
                            <div class="history-info">
                                <div class="history-filename">
                                    <?= htmlspecialchars($item['original_name'] ?? 'Unknown') ?>
                                </div>
                                <div class="history-meta">
                                    <div class="meta-item">
                                        <i class="fas fa-file"></i>
                                        <span><?= $app->formatSize($item['size_original'] ?? 0) ?></span>
                                    </div>
                                    <div class="meta-item">
                                        <i class="fas fa-arrow-right"></i>
                                    </div>
                                    <div class="meta-item">
                                        <i class="fas fa-file-pdf"></i>
                                        <span><?= $app->formatSize($item['size_pdf'] ?? 0) ?></span>
                                    </div>
                                </div>
                            </div>
                            <div class="history-time">
                                <div class="history-time-date"><?= date('M j, Y', $timestamp) ?></div>
                                <div><?= date('g:i A', $timestamp) ?></div>
                            </div>
                            <div class="history-actions">
                                <?php if ($pdfExists): ?>
                                <button type="button" class="action-btn action-btn-ghost" 
                                        onclick="previewPdf('<?= htmlspecialchars($item['pdf_file']) ?>', '<?= htmlspecialchars($item['original_name'] ?? '') ?>')"
                                        title="Preview PDF">
                                    <i class="fas fa-eye"></i>
                                </button>
                                <a href="download.php?file=<?= urlencode($item['pdf_file']) ?>" 
                                   class="action-btn action-btn-primary"
                                   download
                                   title="Download PDF">
                                    <i class="fas fa-download"></i>
                                    Download
                                </a>
                                <?php else: ?>
                                <span class="action-btn action-btn-ghost" style="opacity: 0.5; cursor: default;">
                                    <i class="fas fa-exclamation-triangle"></i>
                                    File missing
                                </span>
                                <?php endif; ?>
                                <form method="POST" style="margin: 0;">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="pdf_file" value="<?= htmlspecialchars($item['pdf_file'] ?? '') ?>">
                                    <button type="submit" class="action-btn action-btn-delete" 
                                            onclick="return confirm('Delete this conversion?')"
                                            title="Delete">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <!-- Preview Modal -->
    <div class="modal-backdrop" id="previewModal">
        <div class="modal-content">
            <div class="modal-header">
                <span class="modal-title" id="previewTitle">PDF Preview</span>
                <button type="button" class="modal-close" onclick="closePreview()">&times;</button>
            </div>
            <div class="modal-body">
                <iframe id="previewFrame" src=""></iframe>
            </div>
        </div>
    </div>

    <script>
        function previewPdf(filename, originalName) {
            const modal = document.getElementById('previewModal');
            const frame = document.getElementById('previewFrame');
            const title = document.getElementById('previewTitle');
            
            title.textContent = originalName || 'PDF Preview';
            frame.src = 'download.php?file=' + encodeURIComponent(filename) + '&preview=1';
            modal.classList.add('show');
            
            // Close on backdrop click
            modal.onclick = function(e) {
                if (e.target === modal) closePreview();
            };
            
            // Close on Escape
            document.addEventListener('keydown', handleEscape);
        }

        function closePreview() {
            const modal = document.getElementById('previewModal');
            const frame = document.getElementById('previewFrame');
            
            modal.classList.remove('show');
            frame.src = '';
            document.removeEventListener('keydown', handleEscape);
        }

        function handleEscape(e) {
            if (e.key === 'Escape') closePreview();
        }
    </script>
</body>
</html>
