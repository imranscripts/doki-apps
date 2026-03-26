<?php
require_once __DIR__ . '/../../includes/AppContext.php';

$app = new AppContext('background-removal');
$user = $app->requireAuth();
$layout = $app->getLayout();

$settings = $app->getSettings();
if (!is_array($settings)) {
    $settings = [];
}

$storageKey = 'history/removal-jobs.json';
$jobsJson = $app->readFile($storageKey);
$jobs = $jobsJson ? json_decode($jobsJson, true) : [];
if (!is_array($jobs)) {
    $jobs = [];
}

$jobs = array_values($jobs);

function bgrem_history_download_name(array $job): string {
    $name = trim((string) ($job['downloadName'] ?? ''));
    if ($name !== '') {
        return $name;
    }

    $base = trim((string) ($job['name'] ?? 'background-removed'));
    $base = preg_replace('/\.[^.]+$/', '', $base);
    $base = $base !== '' ? $base : 'background-removed';

    return $base . '-transparent.png';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php $layout->renderHead('Background Removal History'); ?>
    <style>
        .bgrem-history-shell {
            display: grid;
            gap: 14px;
        }

        .bgrem-history-table {
            display: grid;
            gap: 0;
            border: 1px solid var(--border-color);
            border-radius: 16px;
            background: var(--bg-secondary);
            overflow: hidden;
        }

        .bgrem-history-row {
            display: grid;
            grid-template-columns: 76px minmax(0, 1fr) auto;
            gap: 14px;
            align-items: center;
            padding: 16px;
            background: var(--bg-secondary);
        }

        .bgrem-history-row + .bgrem-history-row {
            border-top: 2px solid var(--border-color);
        }

        .bgrem-history-thumb {
            width: 76px;
            height: 76px;
            border-radius: 16px;
            overflow: hidden;
            border: 1px solid var(--border-color);
            background: var(--bg-primary);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 1px 0 rgba(255,255,255,0.02) inset;
        }

        .bgrem-history-thumb img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .bgrem-history-main {
            min-width: 0;
        }

        .bgrem-history-top {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            align-items: center;
            margin-bottom: 8px;
            flex-wrap: wrap;
        }

        .bgrem-history-title {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            min-width: 0;
        }

        .bgrem-history-title strong {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .bgrem-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 10px;
            border-radius: 999px;
            border: 1px solid var(--border-color);
            background: var(--bg-primary);
            color: var(--text-secondary);
            font-size: 12px;
            line-height: 1;
        }

        .bgrem-history-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 8px 14px;
            color: var(--text-secondary);
            font-size: 13px;
        }

        .bgrem-history-meta span {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .bgrem-history-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            justify-content: flex-end;
        }

        .bgrem-icon-btn,
        .bgrem-action-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            justify-content: center;
            white-space: nowrap;
        }

        .bgrem-icon-btn {
            width: 42px;
            padding-left: 0;
            padding-right: 0;
        }

        .bgrem-history-empty {
            color: var(--text-muted);
            padding: 24px 18px;
            text-align: center;
            border: 1px dashed var(--border-color);
            border-radius: 16px;
            background: var(--bg-secondary);
        }

        .bgrem-modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.72);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            padding: 24px;
        }

        .bgrem-modal-backdrop.is-open {
            display: flex;
        }

        .bgrem-modal {
            width: min(1100px, 100%);
            max-height: 92vh;
            overflow: auto;
            background: var(--bg-primary);
            border: 1px solid var(--border-color);
            border-radius: 18px;
            box-shadow: 0 24px 80px rgba(0, 0, 0, 0.35);
        }

        .bgrem-modal-header {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            align-items: center;
            padding: 16px 18px;
            border-bottom: 1px solid var(--border-color);
        }

        .bgrem-modal-body {
            padding: 18px;
        }

        .bgrem-compare {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .bgrem-compare-panel {
            border: 1px solid var(--border-color);
            border-radius: 16px;
            overflow: hidden;
            background: var(--bg-secondary);
        }

        .bgrem-compare-panel h3 {
            margin: 0;
            padding: 14px 16px;
            border-bottom: 1px solid var(--border-color);
            font-size: 15px;
        }

        .bgrem-compare-image {
            padding: 16px;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 280px;
        }

        .bgrem-compare-image img {
            max-width: 100%;
            height: auto;
            display: block;
            border-radius: 12px;
        }

        @media (max-width: 760px) {
            .bgrem-history-row,
            .bgrem-compare {
                grid-template-columns: 1fr;
            }

            .bgrem-history-actions {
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

                <div class="card">
                    <div class="card-header">
                        <h2 style="margin: 0;">Background removal history</h2>
                    </div>
                    <div class="card-body">
                        <p style="margin-top: 0; color: var(--text-secondary);">
                            Review the latest background removal jobs saved in app-local storage.
                        </p>

                        <?php if (empty($jobs)): ?>
                            <div class="bgrem-history-empty">No history yet. Run a removal from the home page to populate this list.</div>
                        <?php else: ?>
                            <div class="bgrem-history-shell">
                                <div class="bgrem-history-table">
                                    <?php foreach ($jobs as $job): ?>
                                        <?php
                                            $beforeDataUrl = (string) ($job['beforeDataUrl'] ?? $job['thumbnail'] ?? '');
                                            $afterDataUrl = (string) ($job['afterDataUrl'] ?? '');
                                            $downloadName = bgrem_history_download_name($job);
                                            $createdAt = !empty($job['createdAt']) ? date('Y-m-d H:i', strtotime((string) $job['createdAt'])) : 'Unknown';
                                            $status = (string) ($job['status'] ?? 'complete');
                                            $engine = (string) ($job['engine'] ?? 'preview-fallback');
                                            $result = (string) ($job['result'] ?? 'Processed');
                                            $preset = (string) ($job['preset'] ?? 'auto');
                                            $edgeSmoothness = (string) ($job['edgeSmoothness'] ?? 'medium');
                                        ?>
                                        <div class="bgrem-history-row">
                                            <div class="bgrem-history-thumb">
                                                <?php if (!empty($job['thumbnail'])): ?>
                                                    <img src="<?= htmlspecialchars((string) $job['thumbnail']) ?>" alt="Thumbnail for <?= htmlspecialchars($job['name'] ?? 'Untitled image') ?>">
                                                <?php else: ?>
                                                    <span style="color: var(--text-muted); font-size: 18px;">Image</span>
                                                <?php endif; ?>
                                            </div>

                                            <div class="bgrem-history-main">
                                                <div class="bgrem-history-top">
                                                    <div class="bgrem-history-title">
                                                        <strong><?= htmlspecialchars($job['name'] ?? 'Untitled image') ?></strong>
                                                    </div>
                                                    <span class="bgrem-chip"><?= htmlspecialchars($status) ?></span>
                                                </div>

                                                <div class="bgrem-history-meta">
                                                    <span>Time <?= htmlspecialchars($createdAt) ?></span>
                                                    <span>Preset <?= htmlspecialchars($preset) ?></span>
                                                    <span>Edge <?= htmlspecialchars($edgeSmoothness) ?></span>
                                                    <span>Source <?= htmlspecialchars($job['source'] ?? 'Preview sample') ?></span>
                                                    <span>Engine <?= htmlspecialchars($engine) ?></span>
                                                    <span>Result <?= htmlspecialchars($result) ?></span>
                                                </div>
                                            </div>

                                            <div class="bgrem-history-actions">
                                                <button type="button" class="btn btn-secondary btn-sm bgrem-icon-btn bgrem-view-btn" data-before="<?= htmlspecialchars($beforeDataUrl) ?>" data-after="<?= htmlspecialchars($afterDataUrl) ?>" data-title="<?= htmlspecialchars($job['name'] ?? 'Untitled image') ?>" aria-label="Open before and after preview" title="Before / after preview"><i class="fa fa-eye" aria-hidden="true"></i></button>
                                                <?php if (!empty($afterDataUrl)): ?>
                                                    <a class="btn btn-primary btn-sm bgrem-action-btn" href="<?= htmlspecialchars($afterDataUrl) ?>" download="<?= htmlspecialchars($downloadName) ?>"><i class="fa fa-download" aria-hidden="true"></i> Download</a>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <div class="bgrem-modal-backdrop" id="bgremModalBackdrop" aria-hidden="true">
        <div class="bgrem-modal" role="dialog" aria-modal="true" aria-labelledby="bgremModalTitle">
            <div class="bgrem-modal-header">
                <h2 id="bgremModalTitle" style="margin: 0;">Before / After Preview</h2>
                <button type="button" class="btn btn-secondary btn-sm" id="bgremCloseModal">Close</button>
            </div>
            <div class="bgrem-modal-body">
                <div class="bgrem-compare">
                    <div class="bgrem-compare-panel">
                        <h3>Before</h3>
                        <div class="bgrem-compare-image" id="bgremBeforeWrap">
                            <div style="color: var(--text-muted);">Select a job to preview it.</div>
                        </div>
                    </div>
                    <div class="bgrem-compare-panel">
                        <h3>After</h3>
                        <div class="bgrem-compare-image" id="bgremAfterWrap">
                            <div style="color: var(--text-muted);">Select a job to preview it.</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        (function () {
            const modalBackdrop = document.getElementById('bgremModalBackdrop');
            const closeButton = document.getElementById('bgremCloseModal');
            const beforeWrap = document.getElementById('bgremBeforeWrap');
            const afterWrap = document.getElementById('bgremAfterWrap');
            const titleEl = document.getElementById('bgremModalTitle');

            if (!modalBackdrop || !closeButton || !beforeWrap || !afterWrap || !titleEl) {
                return;
            }

            const openModal = (beforeUrl, afterUrl, title) => {
                titleEl.textContent = title ? (title + ' — Before / After Preview') : 'Before / After Preview';
                beforeWrap.innerHTML = beforeUrl ? '<img src="' + beforeUrl.replace(/"/g, '&quot;') + '" alt="Before background removal">' : '<div style="color: var(--text-muted);">No before image available.</div>';
                afterWrap.innerHTML = afterUrl ? '<img src="' + afterUrl.replace(/"/g, '&quot;') + '" alt="After background removal">' : '<div style="color: var(--text-muted);">No processed image available.</div>';
                modalBackdrop.classList.add('is-open');
                modalBackdrop.setAttribute('aria-hidden', 'false');
            };

            const closeModal = () => {
                modalBackdrop.classList.remove('is-open');
                modalBackdrop.setAttribute('aria-hidden', 'true');
            };

            document.querySelectorAll('.bgrem-view-btn').forEach((button) => {
                button.addEventListener('click', () => {
                    openModal(button.getAttribute('data-before') || '', button.getAttribute('data-after') || '', button.getAttribute('data-title') || '');
                });
            });

            closeButton.addEventListener('click', closeModal);
            modalBackdrop.addEventListener('click', (event) => {
                if (event.target === modalBackdrop) {
                    closeModal();
                }
            });
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    closeModal();
                }
            });
        })();
    </script>
</body>
</html>
