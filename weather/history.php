<?php
/**
 * Weather App - Search History Page
 * 
 * Shows recent weather searches stored in app's local storage.
 */

require_once __DIR__ . '/../../includes/AppContext.php';

$app = new AppContext('weather');
$user = $app->requireAuth();
$layout = $app->getLayout();

// Load history
$history = [];
$content = $app->readFile('history.json');
if ($content) {
    $history = json_decode($content, true) ?: [];
}

// Handle clear action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'clear') {
    $app->writeFile('history.json', '[]');
    $app->audit('history_cleared', null, 'Cleared search history');
    header('Location: history.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php $layout->renderHead('Weather - History'); ?>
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
            display: flex;
            flex-direction: column;
            gap: 12px;
            max-width: 800px;
        }

        .history-item {
            display: flex;
            align-items: center;
            gap: 16px;
            padding: 16px 20px;
            background: var(--bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            transition: all 0.2s;
        }

        .history-item:hover {
            border-color: var(--accent-primary);
        }

        .history-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 20px;
        }

        .history-info {
            flex: 1;
        }

        .history-city {
            font-weight: 600;
            font-size: 16px;
            margin: 0 0 4px 0;
        }

        .history-details {
            font-size: 13px;
            color: var(--text-secondary);
        }

        .history-temp {
            font-size: 24px;
            font-weight: 300;
            color: var(--accent-primary);
        }

        .history-time {
            text-align: right;
            font-size: 12px;
            color: var(--text-muted);
        }

        .history-link {
            color: inherit;
            text-decoration: none;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-muted);
        }

        .empty-state i {
            font-size: 48px;
            margin-bottom: 16px;
            opacity: 0.5;
        }
    </style>
</head>
<body>
    <div class="app-container">
        <?php $layout->renderSidebar(); ?>

        <main class="main-content">
            <div class="content-area">
                <?php $app->renderAppHeader(); ?>

                <div class="history-header">
                    <h2>Recent Searches</h2>
                    <?php if (!empty($history)): ?>
                    <form method="POST" style="margin: 0;">
                        <input type="hidden" name="action" value="clear">
                        <button type="submit" class="btn btn-secondary" onclick="return confirm('Clear all history?')">
                            <i class="fas fa-trash"></i>
                            Clear History
                        </button>
                    </form>
                    <?php endif; ?>
                </div>

                <?php if (empty($history)): ?>
                <div class="empty-state">
                    <i class="fas fa-history"></i>
                    <h3>No search history</h3>
                    <p>Search for a city to see it here</p>
                    <a href="index.php" class="btn btn-primary" style="margin-top: 16px;">
                        <i class="fas fa-search"></i>
                        Search Weather
                    </a>
                </div>
                <?php else: ?>
                <div class="history-list">
                    <?php foreach ($history as $item): ?>
                    <a href="index.php?city=<?= urlencode($item['city']) ?>" class="history-link">
                        <div class="history-item">
                            <div class="history-icon">
                                <i class="fas fa-cloud-sun"></i>
                            </div>
                            <div class="history-info">
                                <div class="history-city">
                                    <?= htmlspecialchars($item['weather']['city'] ?? $item['city']) ?>
                                    <?php if (!empty($item['weather']['country'])): ?>
                                    <span style="font-weight: normal; color: var(--text-muted);">
                                        , <?= htmlspecialchars($item['weather']['country']) ?>
                                    </span>
                                    <?php endif; ?>
                                </div>
                                <div class="history-details">
                                    <?= htmlspecialchars($item['weather']['description'] ?? '') ?>
                                </div>
                            </div>
                            <div class="history-temp">
                                <?= htmlspecialchars($item['weather']['temp_c'] ?? '--') ?>°C
                            </div>
                            <div class="history-time">
                                <?= date('M j', strtotime($item['timestamp'])) ?><br>
                                <?= date('g:i A', strtotime($item['timestamp'])) ?>
                            </div>
                        </div>
                    </a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
</body>
</html>
