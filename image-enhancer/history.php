<?php
/**
 * Image Enhancer - History
 */

require_once __DIR__ . '/../../includes/AppContext.php';

$app = new AppContext('image-enhancer');
$user = $app->requireAuth();
$layout = $app->getLayout();

$history = [];
$content = $app->readFile('enhancements.json');
if ($content) {
    $history = json_decode($content, true) ?: [];
}

function formatDurationLabel(float $seconds): string {
    if ($seconds < 60) {
        return number_format($seconds, 1) . 's';
    }
    $minutes = (int)floor($seconds / 60);
    $remaining = (int)round($seconds - ($minutes * 60));
    if ($minutes < 60) {
        return sprintf('%dm %02ds', $minutes, $remaining);
    }
    $hours = (int)floor($minutes / 60);
    $minutes = $minutes % 60;
    return sprintf('%dh %02dm', $hours, $minutes);
}

$totalEnhancements = count($history);
$totalOriginalSize = array_sum(array_column($history, 'size_original'));
$totalEnhancedSize = array_sum(array_column($history, 'size_enhanced'));
$totalDelta = $totalOriginalSize > 0 ? (($totalEnhancedSize - $totalOriginalSize) / $totalOriginalSize) * 100 : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'clear') {
        $enhancedDir = $app->getStoragePath() . '/enhanced';
        $uploadsDir = $app->getStoragePath() . '/uploads';

        foreach ($history as $item) {
            @unlink($enhancedDir . '/' . basename($item['enhanced_file'] ?? ''));
            @unlink($uploadsDir . '/' . basename($item['original_file'] ?? ''));
        }

        $app->writeFile('enhancements.json', '[]');
        $app->audit('history_cleared', null, 'Cleared all enhancement history');

        header('Location: history.php');
        exit;
    } elseif ($action === 'delete' && isset($_POST['enhanced_file'])) {
        $enhancedFile = basename($_POST['enhanced_file']);
        $enhancedPath = $app->getStoragePath() . '/enhanced/' . $enhancedFile;

        $originalFile = null;
        foreach ($history as $item) {
            if (($item['enhanced_file'] ?? '') === $enhancedFile) {
                $originalFile = $item['original_file'] ?? null;
                break;
            }
        }

        if (file_exists($enhancedPath)) {
            @unlink($enhancedPath);
        }
        if ($originalFile) {
            @unlink($app->getStoragePath() . '/uploads/' . basename($originalFile));
        }

        $history = array_filter($history, fn($item) => ($item['enhanced_file'] ?? '') !== $enhancedFile);
        $app->writeFile('enhancements.json', json_encode(array_values($history), JSON_PRETTY_PRINT));
        $app->audit('image_deleted', $enhancedFile, 'Deleted enhanced image');

        header('Location: history.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php $layout->renderHead('Image Enhancer - History'); ?>
    <style>
        .history-container { max-width: 1000px; }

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

        .stat-card-value.accent { color: #0ea5e9; }
        .stat-card-value.delta-up { color: #16a34a; }
        .stat-card-value.delta-down { color: #f97316; }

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

        .header-actions { display: flex; gap: 12px; }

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
            border-color: #0ea5e9;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .history-icon {
            width: 52px;
            height: 52px;
            border-radius: 10px;
            background: linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 22px;
            flex-shrink: 0;
        }

        .history-info { min-width: 0; }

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

        .meta-item i { font-size: 11px; }

        .delta-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 8px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
        }

        .delta-up { background: rgba(34, 197, 94, 0.12); color: #16a34a; }
        .delta-down { background: rgba(249, 115, 22, 0.12); color: #f97316; }
        .delta-flat { background: rgba(148, 163, 184, 0.2); color: var(--text-muted); }

        .preset-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 8px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            background: rgba(14, 165, 233, 0.12);
            color: #0ea5e9;
        }

        .history-time {
            text-align: right;
            font-size: 12px;
            color: var(--text-muted);
        }

        .history-time-date { font-weight: 600; color: var(--text-secondary); }

        .history-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            justify-content: flex-end;
        }

        .action-btn {
            padding: 8px 12px;
            border-radius: 8px;
            font-size: 12px;
            border: 1px solid transparent;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
        }

        .action-btn-primary {
            background: #0ea5e9;
            color: white;
        }

        .action-btn-ghost {
            background: var(--bg-tertiary);
            color: var(--text-secondary);
            border-color: var(--border-color);
        }

        .action-btn-small {
            padding: 6px 10px;
            font-size: 11px;
        }

        .action-btn-delete {
            background: rgba(239, 68, 68, 0.1);
            color: #ef4444;
            border-color: rgba(239, 68, 68, 0.2);
        }

        .empty-state {
            text-align: center;
            padding: 80px 20px;
            color: var(--text-muted);
        }

        .empty-title {
            font-size: 18px;
            font-weight: 600;
            color: var(--text-secondary);
            margin: 0 0 8px 0;
        }

        .btn-primary {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 20px;
            background: linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none;
            margin-top: 16px;
        }

        .modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.7);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 60;
            padding: 20px;
        }

        .modal-backdrop.show { display: flex; }

        .modal-content {
            background: var(--bg-primary);
            border-radius: 16px;
            max-width: 900px;
            width: 100%;
            border: 1px solid var(--border-color);
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 16px 20px;
            border-bottom: 1px solid var(--border-color);
        }

        .modal-title {
            font-size: 16px;
            font-weight: 600;
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 24px;
            color: var(--text-muted);
            cursor: pointer;
        }

        .modal-body { padding: 20px; }

        .modal-compare {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 16px;
        }

        .compare-col {
            background: var(--bg-secondary);
            border-radius: 12px;
            padding: 16px;
            border: 1px solid var(--border-color);
        }

        .compare-col.missing { opacity: 0.6; }

        .compare-label {
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--text-muted);
            margin-bottom: 8px;
        }

        .compare-meta {
            font-size: 12px;
            color: var(--text-secondary);
            margin-bottom: 8px;
        }

        .compare-col img {
            width: 100%;
            height: auto;
            border-radius: 8px;
        }

        @media (max-width: 900px) {
            .history-item {
                grid-template-columns: 1fr;
                text-align: left;
            }
            .history-actions { justify-content: flex-start; }
            .history-time { text-align: left; }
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
                    <?php if (empty($history)): ?>
                    <div class="empty-state">
                        <h3 class="empty-title">No enhancements yet</h3>
                        <p>Run your first enhancement to see it here.</p>
                        <a href="index.php" class="btn-primary">
                            <i class="fas fa-wand-magic-sparkles"></i>
                            Enhance an Image
                        </a>
                    </div>
                    <?php else: ?>
                    <div class="stats-row">
                        <div class="stat-card">
                            <div class="stat-card-label">Total Enhancements</div>
                            <div class="stat-card-value accent"><?= $totalEnhancements ?></div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-card-label">Original Size</div>
                            <div class="stat-card-value"><?= $app->formatSize($totalOriginalSize) ?></div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-card-label">Enhanced Size</div>
                            <div class="stat-card-value"><?= $app->formatSize($totalEnhancedSize) ?></div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-card-label">Overall Change</div>
                            <?php $deltaClass = $totalDelta > 0 ? 'delta-up' : ($totalDelta < 0 ? 'delta-down' : ''); ?>
                            <div class="stat-card-value <?= $deltaClass ?>">
                                <?= ($totalDelta > 0 ? '+' : '') . number_format($totalDelta, 1) ?>%
                            </div>
                        </div>
                    </div>

                    <div class="history-header">
                        <h2 class="history-title">Enhancement History</h2>
                        <div class="header-actions">
                            <form method="POST" style="margin: 0;">
                                <input type="hidden" name="action" value="clear">
                                <button type="submit" class="btn-secondary btn-danger" onclick="return confirm('Clear all enhancement history?')">
                                    <i class="fas fa-trash"></i>
                                    Clear History
                                </button>
                            </form>
                        </div>
                    </div>

                    <div class="history-list">
                        <?php foreach ($history as $item): ?>
                        <?php
                            $enhancedExists = file_exists($app->getStoragePath() . '/enhanced/' . ($item['enhanced_file'] ?? ''));
                            $originalFile = $item['original_file'] ?? '';
                            $originalExists = $originalFile && file_exists($app->getStoragePath() . '/uploads/' . $originalFile);
                            $timestamp = strtotime($item['timestamp'] ?? 'now');
                            $delta = $item['delta_percent'] ?? 0;
                            $presetLabel = $item['preset_label'] ?? ($item['preset'] ?? '');
                            $deltaLabel = ($delta > 0 ? '+' : '') . number_format($delta, 1) . '%';
                            $deltaClass = $delta > 0 ? 'delta-up' : ($delta < 0 ? 'delta-down' : 'delta-flat');
                            $durationLabel = $item['duration_label'] ?? null;
                            if (!$durationLabel && isset($item['duration_seconds'])) {
                                $durationLabel = formatDurationLabel((float)$item['duration_seconds']);
                            }
                        ?>
                        <div class="history-item">
                            <div class="history-icon">
                                <i class="fas fa-wand-magic-sparkles"></i>
                            </div>
                            <div class="history-info">
                                <div class="history-filename"><?= htmlspecialchars($item['original_name'] ?? 'Unknown') ?></div>
                                <div class="history-meta">
                                    <div class="meta-item">
                                        <i class="fas fa-file-image"></i>
                                        <span><?= $app->formatSize($item['size_original'] ?? 0) ?></span>
                                    </div>
                                    <div class="meta-item"><i class="fas fa-arrow-right"></i></div>
                                    <div class="meta-item">
                                        <i class="fas fa-file-image"></i>
                                        <span><?= $app->formatSize($item['size_enhanced'] ?? 0) ?></span>
                                    </div>
                                    <div class="meta-item">
                                        <span class="delta-badge <?= $deltaClass ?>">
                                            <i class="fas fa-arrows-up-down"></i>
                                            <?= $deltaLabel ?>
                                        </span>
                                    </div>
                                    <?php if ($presetLabel): ?>
                                    <div class="meta-item">
                                        <span class="preset-badge">
                                            <i class="fas fa-sliders-h"></i>
                                            <?= htmlspecialchars($presetLabel) ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if ($durationLabel): ?>
                                    <div class="meta-item">
                                        <i class="fas fa-stopwatch"></i>
                                        <span><?= htmlspecialchars($durationLabel) ?></span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="history-time">
                                <div class="history-time-date"><?= date('M j, Y', $timestamp) ?></div>
                                <div><?= date('g:i A', $timestamp) ?></div>
                            </div>
                            <div class="history-actions">
                                <?php if ($enhancedExists || $originalExists): ?>
                                <button type="button" class="action-btn action-btn-ghost"
                                        onclick="previewImages('<?= htmlspecialchars($item['enhanced_file'] ?? '') ?>', '<?= htmlspecialchars($originalFile) ?>', '<?= htmlspecialchars($item['original_name'] ?? '') ?>', '<?= htmlspecialchars($app->formatSize($item['size_original'] ?? 0)) ?>', '<?= htmlspecialchars($app->formatSize($item['size_enhanced'] ?? 0)) ?>')"
                                        title="Preview Before/After">
                                    <i class="fas fa-eye"></i>
                                </button>
                                <?php endif; ?>
                                <?php if ($originalExists): ?>
                                <a href="download.php?type=original&file=<?= urlencode($originalFile) ?>"
                                   class="action-btn action-btn-ghost action-btn-small"
                                   download
                                   title="Download Original">
                                    <i class="fas fa-file-arrow-down"></i>
                                    Original
                                </a>
                                <?php endif; ?>
                                <?php if ($enhancedExists): ?>
                                <a href="download.php?file=<?= urlencode($item['enhanced_file'] ?? '') ?>"
                                   class="action-btn action-btn-primary"
                                   download
                                   title="Download Image">
                                    <i class="fas fa-download"></i>
                                    Download
                                </a>
                                <?php elseif (!$enhancedExists): ?>
                                <span class="action-btn action-btn-ghost" style="opacity: 0.5; cursor: default;">
                                    <i class="fas fa-exclamation-triangle"></i>
                                    File missing
                                </span>
                                <?php endif; ?>
                                <form method="POST" style="margin: 0;">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="enhanced_file" value="<?= htmlspecialchars($item['enhanced_file'] ?? '') ?>">
                                    <button type="submit" class="action-btn action-btn-delete"
                                            onclick="return confirm('Delete this enhancement?')"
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

    <div class="modal-backdrop" id="previewModal">
        <div class="modal-content">
            <div class="modal-header">
                <span class="modal-title" id="previewTitle">Before / After</span>
                <button type="button" class="modal-close" onclick="closePreview()">&times;</button>
            </div>
            <div class="modal-body">
                <div class="modal-compare">
                    <div class="compare-col" id="compareOriginal">
                        <div class="compare-label">Before</div>
                        <div class="compare-meta" id="previewOriginalMeta"></div>
                        <img id="previewOriginal" src="" alt="Original">
                    </div>
                    <div class="compare-col" id="compareEnhanced">
                        <div class="compare-label">After</div>
                        <div class="compare-meta" id="previewEnhancedMeta"></div>
                        <img id="previewEnhanced" src="" alt="Enhanced">
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        function previewImages(enhancedFilename, originalFilename, originalName, originalSize, enhancedSize) {
            const modal = document.getElementById('previewModal');
            const title = document.getElementById('previewTitle');
            const originalCol = document.getElementById('compareOriginal');
            const enhancedCol = document.getElementById('compareEnhanced');
            const originalImg = document.getElementById('previewOriginal');
            const enhancedImg = document.getElementById('previewEnhanced');
            const originalMeta = document.getElementById('previewOriginalMeta');
            const enhancedMeta = document.getElementById('previewEnhancedMeta');

            title.textContent = originalName ? `Before / After — ${originalName}` : 'Before / After';

            if (originalFilename) {
                originalCol.classList.remove('missing');
                originalMeta.textContent = originalSize ? `Original • ${originalSize}` : 'Original';
                originalImg.src = 'download.php?type=original&file=' + encodeURIComponent(originalFilename);
            } else {
                originalCol.classList.add('missing');
                originalMeta.textContent = 'Original file missing';
                originalImg.src = '';
            }

            if (enhancedFilename) {
                enhancedCol.classList.remove('missing');
                enhancedMeta.textContent = enhancedSize ? `Enhanced • ${enhancedSize}` : 'Enhanced';
                enhancedImg.src = 'download.php?file=' + encodeURIComponent(enhancedFilename);
            } else {
                enhancedCol.classList.add('missing');
                enhancedMeta.textContent = 'Enhanced file missing';
                enhancedImg.src = '';
            }

            modal.classList.add('show');

            modal.onclick = function(e) {
                if (e.target === modal) closePreview();
            };

            document.addEventListener('keydown', handleEscape);
        }

        function closePreview() {
            const modal = document.getElementById('previewModal');
            const originalImg = document.getElementById('previewOriginal');
            const enhancedImg = document.getElementById('previewEnhanced');

            modal.classList.remove('show');
            originalImg.src = '';
            enhancedImg.src = '';
            document.removeEventListener('keydown', handleEscape);
        }

        function handleEscape(e) {
            if (e.key === 'Escape') closePreview();
        }
    </script>
</body>
</html>
