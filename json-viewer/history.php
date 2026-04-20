<?php
/**
 * JSON Viewer App - History Page
 * 
 * Shows recent JSON files (up to 50) and allows loading them back into the editor.
 */

require_once __DIR__ . '/../../includes/AppContext.php';

$app = new AppContext('json-viewer');
$user = $app->requireAuth();
$layout = $app->getLayout();

// Load history
$history = [];
$content = $app->readFile('history.json');
if ($content) {
    $history = json_decode($content, true) ?: [];
}

// Handle save to history (from index.php via AJAX)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    if ($_POST['action'] === 'save') {
        $jsonData = $_POST['json_data'] ?? '';
        $title = $_POST['title'] ?? 'Untitled JSON';
        
        if ($jsonData) {
            $newEntry = [
                'id' => uniqid(),
                'title' => $title,
                'content' => $jsonData,
                'size' => strlen($jsonData),
                'timestamp' => date('c'),
                'preview' => substr($jsonData, 0, 100) . (strlen($jsonData) > 100 ? '...' : '')
            ];
            
            array_unshift($history, $newEntry);
            $history = array_slice($history, 0, 50); // Keep only 50 most recent
            
            $app->writeFile('history.json', json_encode($history, JSON_PRETTY_PRINT));
            $app->audit('json_saved_to_history', $newEntry['id'], 'Saved JSON to history');
            
            echo json_encode(['success' => true, 'id' => $newEntry['id']]);
        } else {
            echo json_encode(['success' => false, 'error' => 'No JSON data provided']);
        }
        exit;
    }
    
    if ($_POST['action'] === 'delete') {
        $id = $_POST['id'] ?? '';
        if ($id) {
            $history = array_filter($history, function($item) use ($id) {
                return ($item['id'] ?? '') !== $id;
            });
            $history = array_values($history); // Re-index
            
            $app->writeFile('history.json', json_encode($history, JSON_PRETTY_PRINT));
            $app->audit('json_deleted_from_history', $id, 'Deleted JSON from history');
            
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => 'No ID provided']);
        }
        exit;
    }
    
    if ($_POST['action'] === 'clear') {
        $app->writeFile('history.json', '[]');
        $app->audit('history_cleared', null, 'Cleared JSON history');
        echo json_encode(['success' => true]);
        exit;
    }
}

// Handle load (GET request) — redirect with just the ID, index.php reads content server-side
$loadId = $_GET['load'] ?? '';
if ($loadId) {
    foreach ($history as $item) {
        if (($item['id'] ?? '') === $loadId) {
            header('Location: index.php?history_id=' . urlencode($loadId));
            exit;
        }
    }
    // Not found, redirect to index
    header('Location: index.php');
    exit;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php $layout->renderHead('JSON Viewer - History'); ?>
    <style>
    .history-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 24px;
    }

    .history-header h2 {
        margin: 0;
        font-size: 20px;
    }

    .history-list {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
        gap: 16px;
    }

    .history-item {
        background: var(--bg-secondary, #1e1e1e);
        border: 1px solid var(--border-color, #333);
        border-radius: 8px;
        padding: 16px;
        transition: all 0.2s;
        cursor: pointer;
        position: relative;
    }

    .history-item:hover {
        border-color: var(--accent-color, #6366f1);
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
    }

    .history-item-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        margin-bottom: 12px;
    }

    .history-item-title {
        font-weight: 600;
        font-size: 15px;
        color: var(--text-primary, #fff);
        margin: 0;
        flex: 1;
    }

    .history-item-delete {
        background: transparent;
        border: none;
        color: var(--text-muted, #999);
        cursor: pointer;
        padding: 4px 8px;
        border-radius: 4px;
        transition: all 0.2s;
        opacity: 0;
    }

    .history-item:hover .history-item-delete {
        opacity: 1;
    }

    .history-item-delete:hover {
        background: rgba(239, 68, 68, 0.1);
        color: #ef4444;
    }

    .history-item-preview {
        font-family: 'Monaco', 'Menlo', 'Ubuntu Mono', 'Consolas', 'Courier New', monospace;
        font-size: 12px;
        color: var(--text-muted, #999);
        background: var(--bg-tertiary, #252525);
        padding: 8px;
        border-radius: 4px;
        margin-bottom: 12px;
        white-space: pre-wrap;
        word-break: break-all;
        max-height: 80px;
        overflow: hidden;
        line-height: 1.4;
    }

    .history-item-meta {
        display: flex;
        justify-content: space-between;
        align-items: center;
        font-size: 12px;
        color: var(--text-muted, #999);
    }

    .history-item-size {
        display: flex;
        align-items: center;
        gap: 4px;
    }

    .history-item-time {
        display: flex;
        align-items: center;
        gap: 4px;
    }

    .empty-state {
        text-align: center;
        padding: 60px 20px;
        color: var(--text-muted, #999);
    }

    .empty-state i {
        font-size: 48px;
        margin-bottom: 16px;
        opacity: 0.5;
    }

    .history-item-link {
        text-decoration: none;
        color: inherit;
        display: block;
    }
</style>
</head>
<body>
    <div class="app-container">
        <?php $layout->renderSidebar(); ?>

        <main class="main-content">
            <div class="content-area">
                <?php $app->renderAppHeader(); ?>

<div class="app-content">
    <div class="history-header">
        <h2><i class="fas fa-history"></i> Recent JSON Files</h2>
        <?php if (!empty($history)): ?>
        <button class="btn btn-secondary" id="clearHistoryBtn" onclick="clearHistory()">
            <i class="fas fa-trash"></i>
            Clear History
        </button>
        <?php endif; ?>
    </div>

    <?php if (empty($history)): ?>
    <div class="empty-state">
        <i class="fas fa-history"></i>
        <h3>No history yet</h3>
        <p>JSON files you work with will appear here</p>
        <a href="index.php" class="btn btn-primary" style="margin-top: 16px;">
            <i class="fas fa-code"></i>
            Open Editor
        </a>
    </div>
    <?php else: ?>
    <div class="history-list">
        <?php foreach ($history as $item): ?>
        <div class="history-item">
            <div class="history-item-header">
                <h3 class="history-item-title"><?php echo htmlspecialchars($item['title'] ?? 'Untitled JSON'); ?></h3>
                <button class="history-item-delete" onclick="deleteItem(event, '<?php echo htmlspecialchars($item['id']); ?>')" title="Delete">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <a href="?load=<?php echo urlencode($item['id']); ?>" class="history-item-link">
                <div class="history-item-preview"><?php echo htmlspecialchars($item['preview'] ?? substr($item['content'] ?? '', 0, 100)); ?></div>
                <div class="history-item-meta">
                    <div class="history-item-size">
                        <i class="fas fa-file-code"></i>
                        <?php echo number_format(($item['size'] ?? 0) / 1024, 2); ?> KB
                    </div>
                    <div class="history-item-time">
                        <i class="fas fa-clock"></i>
                        <?php 
                        $timestamp = $item['timestamp'] ?? '';
                        if ($timestamp) {
                            $date = new DateTime($timestamp);
                            $now = new DateTime();
                            $diff = $now->diff($date);
                            
                            if ($diff->days > 7) {
                                echo $date->format('M j, Y');
                            } elseif ($diff->days > 0) {
                                echo $diff->days . ' day' . ($diff->days > 1 ? 's' : '') . ' ago';
                            } elseif ($diff->h > 0) {
                                echo $diff->h . ' hour' . ($diff->h > 1 ? 's' : '') . ' ago';
                            } elseif ($diff->i > 0) {
                                echo $diff->i . ' minute' . ($diff->i > 1 ? 's' : '') . ' ago';
                            } else {
                                echo 'Just now';
                            }
                        }
                        ?>
                    </div>
                </div>
            </a>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<script>
function deleteItem(event, id) {
    event.preventDefault();
    event.stopPropagation();
    
    if (!confirm('Delete this JSON file from history?')) {
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'delete');
    formData.append('id', id);
    
    fetch('history.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert('Error: ' + (data.error || 'Failed to delete'));
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Failed to delete item');
    });
}

function clearHistory() {
    if (!confirm('Clear all history? This cannot be undone.')) {
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'clear');
    
    fetch('history.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert('Error: ' + (data.error || 'Failed to clear history'));
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Failed to clear history');
    });
}
</script>
            </div>
        </main>
    </div>
</body>
</html>
