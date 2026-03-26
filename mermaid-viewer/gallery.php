<?php
/**
 * Mermaid Viewer App - Gallery Page
 * 
 * Shows history of viewed diagrams.
 */

require_once __DIR__ . '/../../includes/AppContext.php';

$app = new AppContext('mermaid-viewer');
$user = $app->requireAuth();
$layout = $app->getLayout();

// Load history
$historyFile = 'history.json';
$history = [];

$content = $app->readFile($historyFile);
if ($content) {
    $history = json_decode($content, true) ?: [];
}

// Handle delete
if (isset($_POST['action']) && $_POST['action'] === 'delete' && isset($_POST['index'])) {
    $index = (int)$_POST['index'];
    if (isset($history[$index])) {
        unset($history[$index]);
        $history = array_values($history); // Re-index
        $app->writeFile($historyFile, json_encode($history, JSON_PRETTY_PRINT));
        $app->audit('mermaid_delete', 'Deleted diagram from history');
        header('Location: gallery.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php $layout->renderHead('Mermaid Viewer - Gallery'); ?>
    <script src="https://cdn.jsdelivr.net/npm/mermaid@10/dist/mermaid.min.js" 
            onload="window.mermaidLoaded = true" 
            onerror="console.error('Failed to load Mermaid.js')"></script>
    <style>
        .gallery-container {
            max-width: 1400px;
            margin: 0 auto;
        }

        .gallery-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
        }

        .gallery-title {
            font-size: 24px;
            font-weight: 600;
            color: var(--text-primary);
            margin: 0;
        }

        .gallery-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(400px, 1fr));
            gap: 24px;
        }

        @media (max-width: 768px) {
            .gallery-grid {
                grid-template-columns: 1fr;
            }
        }

        .gallery-item {
            background: var(--bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 20px;
            transition: all 0.2s;
        }

        .gallery-item:hover {
            border-color: var(--accent-primary);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }

        .gallery-item-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 16px;
        }

        .gallery-item-title {
            font-size: 16px;
            font-weight: 600;
            color: var(--text-primary);
            margin: 0 0 4px 0;
        }

        .gallery-item-time {
            font-size: 12px;
            color: var(--text-muted);
        }

        .gallery-item-actions {
            display: flex;
            gap: 8px;
        }

        .btn-icon {
            padding: 6px 10px;
            background: transparent;
            border: 1px solid var(--border-color);
            border-radius: 6px;
            cursor: pointer;
            color: var(--text-secondary);
            transition: all 0.2s;
            font-size: 12px;
        }

        .btn-icon:hover {
            background: var(--bg-tertiary);
            color: var(--text-primary);
        }

        .btn-icon.danger:hover {
            background: rgba(239, 68, 68, 0.1);
            border-color: rgba(239, 68, 68, 0.3);
            color: #ef4444;
        }

        .gallery-item-preview {
            background: white;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 16px;
            min-height: 200px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 12px;
            overflow: auto;
        }

        .gallery-item-preview svg {
            max-width: 100%;
            height: auto;
        }

        .gallery-item-code {
            font-family: monospace;
            font-size: 12px;
            color: var(--text-muted);
            background: var(--bg-primary);
            padding: 8px 12px;
            border-radius: 6px;
            max-height: 100px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-muted);
        }

        .empty-state i {
            font-size: 64px;
            margin-bottom: 20px;
            opacity: 0.5;
        }

        .empty-state h3 {
            margin: 0 0 8px 0;
            color: var(--text-secondary);
        }
    </style>
</head>
<body>
    <div class="app-container">
        <?php $layout->renderSidebar(); ?>

        <main class="main-content">
            <div class="content-area">
                <?php $app->renderAppHeader(); ?>

                <div class="gallery-container">
                    <div class="gallery-header">
                        <h1 class="gallery-title">Diagram Gallery</h1>
                        <a href="index.php" class="btn" style="text-decoration: none;">
                            <i class="fas fa-arrow-left"></i>
                            Back to Viewer
                        </a>
                    </div>

                    <?php if (empty($history)): ?>
                    <div class="empty-state">
                        <i class="fas fa-images"></i>
                        <h3>No diagrams in history</h3>
                        <p>View some diagrams to see them here</p>
                        <a href="index.php" class="btn" style="margin-top: 20px; text-decoration: none;">
                            <i class="fas fa-plus"></i>
                            View Diagrams
                        </a>
                    </div>
                    <?php else: ?>
                    <div class="gallery-grid">
                        <?php foreach ($history as $index => $item): ?>
                        <div class="gallery-item">
                            <div class="gallery-item-header">
                                <div>
                                    <h3 class="gallery-item-title"><?= htmlspecialchars($item['title'] ?? 'Untitled') ?></h3>
                                    <div class="gallery-item-time">
                                        <i class="fas fa-clock"></i>
                                        <?= date('M j, Y g:i A', strtotime($item['timestamp'] ?? 'now')) ?>
                                    </div>
                                </div>
                                <div class="gallery-item-actions">
                                    <form method="POST" action="index.php" style="display: inline;">
                                        <input type="hidden" name="diagram" value="<?= htmlspecialchars($item['diagram'] ?? '') ?>">
                                        <input type="hidden" name="title" value="<?= htmlspecialchars($item['title'] ?? '') ?>">
                                        <button type="submit" class="btn-icon" title="View" style="border: none; background: transparent; cursor: pointer;">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </form>
                                    <form method="POST" style="display: inline;" onsubmit="return confirm('Delete this diagram from history?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="index" value="<?= $index ?>">
                                        <button type="submit" class="btn-icon danger" title="Delete">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                            <div class="gallery-item-preview" id="preview-<?= $index ?>">
                                <div style="color: var(--text-muted);">
                                    <i class="fas fa-spinner fa-spin"></i> Loading...
                                </div>
                            </div>
                            <div class="gallery-item-code" title="<?= htmlspecialchars(substr($item['diagram'] ?? '', 0, 200)) ?>">
                                <?= htmlspecialchars(substr($item['diagram'] ?? '', 0, 100)) ?><?= strlen($item['diagram'] ?? '') > 100 ? '...' : '' ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/mermaid@10/dist/mermaid.min.js" 
            onload="window.mermaidLoaded = true" 
            onerror="console.error('Failed to load Mermaid.js')"></script>
    <script>
        // Wait for both DOM and Mermaid to be ready
        function initMermaid() {
            // Check if Mermaid is loaded
            if (typeof mermaid === 'undefined' || typeof window.mermaidLoaded === 'undefined') {
                // Retry after a short delay
                setTimeout(initMermaid, 100);
                return;
            }

            // Initialize Mermaid
            try {
                mermaid.initialize({ 
                    startOnLoad: false,
                    theme: 'default',
                    securityLevel: 'loose',
                    flowchart: {
                        useMaxWidth: true,
                        htmlLabels: true
                    }
                });
            } catch (error) {
                console.error('Failed to initialize Mermaid:', error);
                return;
            }

            // Render all previews
            <?php foreach ($history as $index => $item): ?>
            (function() {
                const diagramCode = <?= json_encode($item['diagram'] ?? '') ?>;
                const container = document.getElementById('preview-<?= $index ?>');
                
                if (!container || !diagramCode) {
                    return;
                }
                
                const diagramId = 'preview-<?= $index ?>-' + Date.now();
                
                mermaid.render(diagramId, diagramCode).then(function(result) {
                    container.innerHTML = result.svg;
                }).catch(function(error) {
                    console.error('Mermaid rendering error for preview <?= $index ?>:', error);
                    container.innerHTML = `
                        <div style="color: #ef4444; text-align: center; padding: 20px;">
                            <i class="fas fa-exclamation-triangle"></i><br>
                            <small>Render error</small>
                        </div>
                    `;
                });
            })();
            <?php endforeach; ?>
        }

        // Wait for DOM to be ready
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initMermaid);
        } else {
            // DOM is already ready
            initMermaid();
        }
    </script>
</body>
</html>
