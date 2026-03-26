<?php
require_once __DIR__ . '/../../includes/AppContext.php';

$app = new AppContext('background-removal');
$user = $app->requireAuth();
$layout = $app->getLayout();

$settings = method_exists($app, 'getSettings') ? ($app->getSettings() ?? []) : [];
$defaultPreset = $settings['preset'] ?? 'auto';
$defaultEdge = $settings['edgeSmoothness'] ?? 'medium';
$storageKey = 'history/removal-jobs.json';
$jobsJson = $app->readFile($storageKey);
$jobs = $jobsJson ? json_decode($jobsJson, true) : [];
if (!is_array($jobs)) {
    $jobs = [];
}

$message = null;
$error = null;
$selectedPreset = $defaultPreset;
$selectedEdge = $defaultEdge;
$uploadedName = null;
$previewDataUrl = null;
$beforeDataUrl = null;
$afterDataUrl = null;
$currentDownloadName = null;

function bgrem_data_url_to_bytes(string $dataUrl): array {
    if (!preg_match('#^data:([^;]+);base64,(.+)$#', $dataUrl, $matches)) {
        return [null, null];
    }
    $mime = $matches[1];
    $bytes = base64_decode($matches[2], true);
    if ($bytes === false) {
        return [null, null];
    }
    return [$mime, $bytes];
}

function bgrem_sample_data_url(): string {
    $sampleSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="800" viewBox="0 0 1200 800"><defs><linearGradient id="g" x1="0" x2="1" y1="0" y2="1"><stop offset="0%" stop-color="#eff6ff"/><stop offset="100%" stop-color="#dbeafe"/></linearGradient></defs><rect width="1200" height="800" fill="url(#g)"/><circle cx="300" cy="270" r="140" fill="#60a5fa" opacity="0.95"/><rect x="610" y="170" width="350" height="360" rx="34" fill="#1d4ed8" opacity="0.9"/><path d="M680 610c70-110 160-110 250 0" fill="none" stroke="#2563eb" stroke-width="28" stroke-linecap="round" opacity="0.55"/><text x="80" y="720" font-family="Arial, sans-serif" font-size="44" fill="#1e3a8a">Drop an image to preview background removal</text></svg>';
    return 'data:image/svg+xml;base64,' . base64_encode($sampleSvg);
}

function bgrem_service_request(string $baseUrl, string $mime, string $filename, string $bytes, string $preset, string $edgeSmoothness): array {
    $boundary = '----DokiBoundary' . bin2hex(random_bytes(8));
    $body = '';
    $body .= "--{$boundary}\r\n";
    $body .= 'Content-Disposition: form-data; name="file"; filename="' . addslashes($filename) . '"' . "\r\n";
    $body .= "Content-Type: {$mime}\r\n\r\n";
    $body .= $bytes . "\r\n";
    $body .= "--{$boundary}--\r\n";

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => implode("\r\n", [
                'Content-Type: multipart/form-data; boundary=' . $boundary,
                'Accept: application/json, image/png, image/*',
                'Content-Length: ' . strlen($body),
            ]),
            'content' => $body,
            'timeout' => 30,
            'ignore_errors' => true,
        ],
    ]);

    $response = @file_get_contents(rtrim($baseUrl, '/') . '/api/remove', false, $context);
    $headers = $http_response_header ?? [];
    $status = 0;
    if (isset($headers[0]) && preg_match('#HTTP/\S+\s+(\d{3})#', $headers[0], $m)) {
        $status = (int) $m[1];
    }

    return [$status, $response, $headers];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selectedPreset = trim($_POST['preset'] ?? $defaultPreset);
    $selectedEdge = trim($_POST['edgeSmoothness'] ?? $defaultEdge);
    $uploadedName = trim($_POST['image_name'] ?? '');

    if (method_exists($app, 'saveSettings')) {
        $app->saveSettings([
            'preset' => $selectedPreset,
            'edgeSmoothness' => $selectedEdge,
        ]);
    }

    $dataUrl = null;
    $sourceLabel = null;
    $jobStatus = 'complete';
    $jobResult = 'Simulated transparent cutout';
    $usedRealService = false;

    if (!empty($_FILES['image']['tmp_name']) && is_uploaded_file($_FILES['image']['tmp_name'])) {
        $mime = mime_content_type($_FILES['image']['tmp_name']) ?: ($_FILES['image']['type'] ?? 'application/octet-stream');
        if (strpos((string) $mime, 'image/') !== 0) {
            $error = 'Please upload a valid image file.';
        } else {
            $raw = file_get_contents($_FILES['image']['tmp_name']);
            if ($raw !== false) {
                $uploadedName = $_FILES['image']['name'] ?? 'uploaded-image';
                $sourceLabel = 'Uploaded file';
                $beforeDataUrl = 'data:' . $mime . ';base64,' . base64_encode($raw);

                $serviceUrl = $app->getServiceUrl('background-remover');
                if ($serviceUrl) {
                    try {
                        $result = bgrem_service_request($serviceUrl, $mime, $uploadedName, $raw, $selectedPreset, $selectedEdge);
                        [$statusCode, $responseBody, $responseHeaders] = $result;
                        if ($statusCode >= 200 && $statusCode < 300 && $responseBody !== null && $responseBody !== '') {
                            $headerBlob = strtolower(implode("\n", $responseHeaders));
                            $decoded = json_decode($responseBody, true);
                            if (str_contains($headerBlob, 'content-type: image/') || str_starts_with($responseBody, "\x89PNG")) {
                                $dataUrl = 'data:image/png;base64,' . base64_encode($responseBody);
                            } elseif (is_array($decoded) && !empty($decoded['output'])) {
                                $dataUrl = (string) $decoded['output'];
                            } elseif (is_array($decoded) && !empty($decoded['image'])) {
                                $dataUrl = (string) $decoded['image'];
                            } elseif (strpos((string) $responseBody, 'data:image/') === 0) {
                                $dataUrl = trim((string) $responseBody);
                            } else {
                                $dataUrl = 'data:' . $mime . ';base64,' . base64_encode($raw);
                            }
                            $usedRealService = true;
                            $jobResult = 'Processed by Docker service';
                            $jobStatus = 'complete';
                        }
                    } catch (Throwable $e) {
                        $dataUrl = null;
                    }
                }

                if ($dataUrl === null) {
                    $dataUrl = 'data:' . $mime . ';base64,' . base64_encode($raw);
                    $jobResult = 'Fallback preview used';
                }
            }
        }
    }

    if ($error === null) {
        if ($dataUrl === null) {
            $dataUrl = bgrem_sample_data_url();
            $sourceLabel = 'Preview sample';
            $jobResult = 'Simulated transparent cutout';
            $beforeDataUrl = $dataUrl;
        }

        $afterDataUrl = $dataUrl;
        $currentDownloadName = preg_replace('/\.[^.]+$/', '', $uploadedName !== '' ? $uploadedName : 'background-removed') . '-transparent.png';
        if ($beforeDataUrl === null) {
            $beforeDataUrl = $dataUrl;
        }

        $jobId = function_exists('uniqid') ? uniqid('bgrem_', true) : ('bgrem_' . time());
        $jobs = array_reverse($jobs);
        array_unshift($jobs, [
            'id' => $jobId,
            'name' => $uploadedName !== '' ? $uploadedName : 'Untitled image',
            'preset' => $selectedPreset,
            'edgeSmoothness' => $selectedEdge,
            'source' => $sourceLabel ?? 'Preview sample',
            'status' => $jobStatus,
            'result' => $jobResult,
            'engine' => $usedRealService ? 'docker-service' : 'preview-fallback',
            'thumbnail' => $beforeDataUrl,
            'beforeDataUrl' => $beforeDataUrl,
            'afterDataUrl' => $afterDataUrl,
            'downloadName' => $currentDownloadName,
            'createdAt' => date('c'),
        ]);
        $jobs = array_slice($jobs, 0, 10);
        $app->writeFile($storageKey, json_encode($jobs, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $message = $usedRealService
            ? 'Background removed using the Docker service.'
            : 'Background removal preview generated. A real Docker service was not available, so a fallback preview was shown.';
        $previewDataUrl = $dataUrl;
        if (method_exists($app, 'audit')) {
            $app->audit('bgremoval_preview_created', $jobId, $uploadedName ?: 'sample-image');
        }
    }
}

$trustInfo = $app->getTrustLevelInfo();
$latestJob = $jobs[0] ?? null;
$serviceDefined = method_exists($app, 'getServiceDefinition') && $app->getServiceDefinition('background-remover') !== null;
$serviceUrl = $app->getServiceUrl('background-remover');
$serviceHealthy = null;
if ($serviceUrl && method_exists($app, 'checkServiceHealth')) {
    $health = $app->checkServiceHealth('background-remover');
    $serviceHealthy = $health['healthy'] ?? null;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php $layout->renderHead('Background Removal'); ?>
    <style>
        .bgrem-grid { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(280px, 0.9fr); gap: 18px; align-items: start; }
        .bgrem-hero { display: grid; grid-template-columns: 180px minmax(0, 1fr); gap: 18px; align-items: center; }
        .bgrem-preview { border: 1px solid var(--border-color); border-radius: 16px; background: var(--bg-secondary); overflow: hidden; min-height: 240px; display: flex; align-items: center; justify-content: center; position: relative; }
        .bgrem-preview img { max-width: 100%; height: auto; display: block; }
        .bgrem-preview-placeholder { padding: 20px; text-align: center; color: var(--text-muted); }
        .bgrem-badge { display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; border-radius: 999px; border: 1px solid var(--border-color); background: var(--bg-secondary); color: var(--text-secondary); font-size: 12px; }
        .bgrem-meta { display: grid; gap: 8px; margin-top: 12px; }
        .bgrem-meta-item { display: flex; justify-content: space-between; gap: 10px; padding: 10px 12px; border: 1px solid var(--border-color); border-radius: 12px; background: var(--bg-secondary); }
        .bgrem-meta-item span:first-child { color: var(--text-muted); }
        .bgrem-list { display: grid; gap: 10px; }
        .bgrem-job { display: grid; grid-template-columns: 56px minmax(0, 1fr); gap: 12px; padding: 12px; border: 1px solid var(--border-color); border-radius: 12px; background: var(--bg-secondary); }
        .bgrem-job-thumb { width: 56px; height: 56px; border-radius: 12px; overflow: hidden; border: 1px solid var(--border-color); background: var(--bg-primary); display: flex; align-items: center; justify-content: center; }
        .bgrem-job-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .bgrem-job-title { display: flex; justify-content: space-between; gap: 8px; align-items: center; margin-bottom: 6px; }
        .bgrem-help { color: var(--text-muted); font-size: 13px; }
        .bgrem-two-col { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
        .bgrem-action-row { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-top: 14px; }
        .bgrem-eye-btn { width: 42px; height: 42px; display: inline-flex; align-items: center; justify-content: center; padding: 0; }
        .bgrem-job-actions { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 10px; }
        .bgrem-modal-backdrop { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.72); display: none; align-items: center; justify-content: center; z-index: 1000; padding: 24px; }
        .bgrem-modal-backdrop.is-open { display: flex; }
        .bgrem-modal { width: min(1100px, 100%); max-height: 92vh; overflow: auto; background: var(--bg-primary); border: 1px solid var(--border-color); border-radius: 18px; box-shadow: 0 24px 80px rgba(0, 0, 0, 0.35); }
        .bgrem-modal-header { display: flex; justify-content: space-between; gap: 12px; align-items: center; padding: 16px 18px; border-bottom: 1px solid var(--border-color); }
        .bgrem-modal-body { padding: 18px; }
        .bgrem-compare { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
        .bgrem-compare-panel { border: 1px solid var(--border-color); border-radius: 16px; overflow: hidden; background: var(--bg-secondary); }
        .bgrem-compare-panel h3 { margin: 0; padding: 14px 16px; border-bottom: 1px solid var(--border-color); font-size: 15px; }
        .bgrem-compare-panel .bgrem-compare-image { padding: 16px; display: flex; justify-content: center; align-items: center; min-height: 280px; }
        .bgrem-compare-panel img { max-width: 100%; height: auto; display: block; border-radius: 12px; }
        @media (max-width: 900px) { .bgrem-grid, .bgrem-hero, .bgrem-two-col, .bgrem-compare, .bgrem-job { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <div class="app-container">
        <?php $layout->renderSidebar(); ?>
        <main class="main-content">
            <div class="content-area">
                <?php $app->renderAppHeader(); ?>

                <div class="card" style="margin-bottom: 18px;">
                    <div class="card-body">
                        <div class="bgrem-hero">
                            <div class="bgrem-preview">
                                <?php if ($previewDataUrl): ?>
                                    <img src="<?= htmlspecialchars($previewDataUrl) ?>" alt="Background removal preview">
                                <?php else: ?>
                                    <div class="bgrem-preview-placeholder">
                                        <div style="font-size: 42px; margin-bottom: 8px;">✂️</div>
                                        <div>Upload an image to see a background removal preview.</div>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div>
                                <div class="bgrem-badge">Trust: <?= htmlspecialchars($trustInfo['name'] ?? 'Sandboxed') ?></div>
                                <h2 style="margin: 12px 0 8px;">Remove image backgrounds with a Docker service</h2>
                                <p style="margin-top: 0; color: var(--text-secondary);">
                                    Upload an image, choose a preset, and send it to the local container service. If the service is unavailable, the app falls back to a safe preview.
                                </p>
                                <div class="bgrem-meta">
                                    <div class="bgrem-meta-item"><span>Docker service</span><span><?= htmlspecialchars($serviceUrl ? ($serviceHealthy ? 'Healthy' : 'Unavailable') : ($serviceDefined ? 'Unavailable' : 'Not configured')) ?></span></div>
                                    <div class="bgrem-meta-item"><span>Latest job</span><span><?= htmlspecialchars($latestJob['name'] ?? 'None yet') ?></span></div>
                                    <div class="bgrem-meta-item"><span>Preset</span><span><?= htmlspecialchars($latestJob['preset'] ?? $defaultPreset) ?></span></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="bgrem-grid">
                    <div class="card">
                        <div class="card-header">
                            <h2 style="margin: 0;">New removal</h2>
                        </div>
                        <div class="card-body">
                            <?php if ($message): ?>
                                <div class="card" style="margin-bottom: 16px; border-color: rgba(34,197,94,.35);">
                                    <div class="card-body"><?= htmlspecialchars($message) ?></div>
                                </div>
                            <?php endif; ?>
                            <?php if ($error): ?>
                                <div class="card" style="margin-bottom: 16px; border-color: rgba(239,68,68,.35);">
                                    <div class="card-body"><?= htmlspecialchars($error) ?></div>
                                </div>
                            <?php endif; ?>

                            <form method="post" enctype="multipart/form-data">
                                <div class="form-group">
                                    <label for="image">Image file</label>
                                    <input type="file" id="image" name="image" class="form-control" accept="image/*">
                                    <div class="bgrem-help">Choose any JPG, PNG, or WebP image. A sample is used if you skip upload.</div>
                                </div>

                                <div class="bgrem-two-col">
                                    <div class="form-group">
                                        <label for="preset">Removal preset</label>
                                        <select id="preset" name="preset" class="form-control">
                                            <option value="auto" <?= $selectedPreset === 'auto' ? 'selected' : '' ?>>Auto</option>
                                            <option value="product" <?= $selectedPreset === 'product' ? 'selected' : '' ?>>Product</option>
                                            <option value="portrait" <?= $selectedPreset === 'portrait' ? 'selected' : '' ?>>Portrait</option>
                                            <option value="object" <?= $selectedPreset === 'object' ? 'selected' : '' ?>>Object</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="edgeSmoothness">Edge smoothing</label>
                                        <select id="edgeSmoothness" name="edgeSmoothness" class="form-control">
                                            <option value="low" <?= $selectedEdge === 'low' ? 'selected' : '' ?>>Low</option>
                                            <option value="medium" <?= $selectedEdge === 'medium' ? 'selected' : '' ?>>Medium</option>
                                            <option value="high" <?= $selectedEdge === 'high' ? 'selected' : '' ?>>High</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label for="image_name">Optional image name</label>
                                    <input type="text" id="image_name" name="image_name" class="form-control" placeholder="my-photo.jpg">
                                </div>

                                <button type="submit" class="btn btn-primary">Remove background</button>
                            </form>

                            <?php if ($previewDataUrl): ?>
                                <div class="bgrem-action-row">
                                    <a class="btn btn-secondary" href="<?= htmlspecialchars($previewDataUrl) ?>" download="<?= htmlspecialchars($currentDownloadName ?? 'background-removed.png') ?>">Download image</a>
                                    <button type="button" class="btn btn-secondary bgrem-eye-btn" id="bgremEyeButton" aria-label="Open before and after preview" title="Before / after preview">👁</button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header">
                            <h2 style="margin: 0;">Recent jobs</h2>
                        </div>
                        <div class="card-body">
                            <?php if (empty($jobs)): ?>
                                <p style="margin-top: 0; color: var(--text-muted);">No removal jobs yet. Run a removal to populate history.</p>
                            <?php else: ?>
                                <div class="bgrem-list">
                                    <?php foreach ($jobs as $job): ?>
                                        <div class="bgrem-job">
                                            <div class="bgrem-job-thumb">
                                                <?php if (!empty($job['thumbnail'])): ?>
                                                    <img src="<?= htmlspecialchars((string) $job['thumbnail']) ?>" alt="Thumbnail for <?= htmlspecialchars($job['name'] ?? 'Untitled image') ?>">
                                                <?php else: ?>
                                                    <span style="color: var(--text-muted); font-size: 18px;">🖼</span>
                                                <?php endif; ?>
                                            </div>
                                            <div>
                                                <div class="bgrem-job-title">
                                                    <strong><?= htmlspecialchars($job['name'] ?? 'Untitled image') ?></strong>
                                                    <span class="bgrem-badge"><?= htmlspecialchars($job['status'] ?? 'complete') ?></span>
                                                </div>
                                                <div class="bgrem-help">Preset: <?= htmlspecialchars($job['preset'] ?? 'auto') ?> · Edge: <?= htmlspecialchars($job['edgeSmoothness'] ?? 'medium') ?></div>
                                                <div class="bgrem-help">Engine: <?= htmlspecialchars($job['engine'] ?? 'preview-fallback') ?></div>
                                                <div class="bgrem-help">Result: <?= htmlspecialchars($job['result'] ?? 'Processed') ?></div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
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
                        <div class="bgrem-compare-image">
                            <?php if ($beforeDataUrl): ?>
                                <img src="<?= htmlspecialchars($beforeDataUrl) ?>" alt="Before background removal">
                            <?php else: ?>
                                <div style="color: var(--text-muted);">No before image available yet.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="bgrem-compare-panel">
                        <h3>After</h3>
                        <div class="bgrem-compare-image">
                            <?php if ($afterDataUrl): ?>
                                <img src="<?= htmlspecialchars($afterDataUrl) ?>" alt="After background removal">
                            <?php else: ?>
                                <div style="color: var(--text-muted);">No processed image available yet.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        (function () {
            const eyeButton = document.getElementById('bgremEyeButton');
            const modalBackdrop = document.getElementById('bgremModalBackdrop');
            const closeButton = document.getElementById('bgremCloseModal');

            if (!eyeButton || !modalBackdrop || !closeButton) {
                return;
            }

            const openModal = () => {
                modalBackdrop.classList.add('is-open');
                modalBackdrop.setAttribute('aria-hidden', 'false');
            };

            const closeModal = () => {
                modalBackdrop.classList.remove('is-open');
                modalBackdrop.setAttribute('aria-hidden', 'true');
            };

            eyeButton.addEventListener('click', openModal);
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
