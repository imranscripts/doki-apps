<?php
/**
 * Image Enhancer
 *
 * AI-powered upscaling and enhancement (Real-ESRGAN).
 */

// Bootstrap checks if this app needs to run in custom FPM container
require_once __DIR__ . '/../../includes/app-bootstrap.php';
require_once __DIR__ . '/../../includes/AppContext.php';

$app = new AppContext('image-enhancer');
$user = $app->requireAuth();
$layout = $app->getLayout();

$dockerReady = $app->can(AppCapabilities::EXEC_DOCKER);

$allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];

function iniSizeToBytes(?string $value): int {
    if ($value === null || $value === '') {
        return 0;
    }
    $value = trim($value);
    $last = strtolower(substr($value, -1));
    $num = (int)$value;
    switch ($last) {
        case 'g':
            $num *= 1024;
            // no break
        case 'm':
            $num *= 1024;
            // no break
        case 'k':
            $num *= 1024;
            break;
    }
    return $num;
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

$maxPostBytes = iniSizeToBytes(ini_get('post_max_size'));
$maxUploadBytes = iniSizeToBytes(ini_get('upload_max_filesize'));
$maxRequestBytes = 0;
if ($maxPostBytes > 0 && $maxUploadBytes > 0) {
    $maxRequestBytes = min($maxPostBytes, $maxUploadBytes);
} elseif ($maxPostBytes > 0) {
    $maxRequestBytes = $maxPostBytes;
} elseif ($maxUploadBytes > 0) {
    $maxRequestBytes = $maxUploadBytes;
}

$presets = [
    'fast' => [
        'label' => 'Fast 2x',
        'description' => 'Balanced speed + detail',
        'model' => 'RealESRGAN_x4plus',
        'outscale' => 2,
        'timeout' => 480,
        'tile' => 200,
        'tile_pad' => 10,
        'cache_volume' => 'doki-enhancer-cache',
    ],
    'vps' => [
        'label' => 'VPS Fast 2x',
        'description' => 'CPU-friendly preset for small servers',
        'model' => 'RealESRGAN_x4plus',
        'outscale' => 2,
        'timeout' => 600,
        'tile' => 256,
        'tile_pad' => 10,
        'cache_volume' => 'doki-enhancer-cache',
        'env' => [
            'OMP_NUM_THREADS=2',
            'MKL_NUM_THREADS=2'
        ],
    ],
    'quality' => [
        'label' => 'High Quality 4x',
        'description' => 'Sharper details, slower',
        'model' => 'RealESRGAN_x4plus',
        'outscale' => 4,
        'timeout' => 900,
        'tile' => 128,
        'tile_pad' => 10,
        'cache_volume' => 'doki-enhancer-cache',
    ],
];

function ensureEnhancerImage(AppContext $app): array {
    $images = $app->getRequiredImages();
    if (empty($images)) {
        return ['success' => false, 'error' => 'No image processing container configured'];
    }

    $image = $images[0]['image'];

    $imageCheck = $app->checkImageExists($image);
    if (!$imageCheck['exists']) {
        $pullResult = $app->pullImage($image);
        if (!$pullResult['success']) {
            return ['success' => false, 'error' => 'Failed to pull image enhancer'];
        }
    }

    return ['success' => true, 'image' => $image];
}

function enhanceImage(AppContext $app, string $image, string $inputPath, string $outputDir, array $preset): array {
    $inputDir = dirname($inputPath);
    $inputFile = basename($inputPath);

    if (!is_dir($outputDir)) {
        mkdir($outputDir, 0755, true);
    }

    $model = $preset['model'] ?? 'RealESRGAN_x4plus';
    $outscale = (int)($preset['outscale'] ?? 2);
    $timeout = (int)($preset['timeout'] ?? 300);
    $tile = (int)($preset['tile'] ?? 0);
    $tilePad = (int)($preset['tile_pad'] ?? 10);
    $prePad = (int)($preset['pre_pad'] ?? 0);
    $envVars = $preset['env'] ?? [];
    $cacheVolume = $preset['cache_volume'] ?? null;

    $scriptLookup = 'SCRIPT=""; for p in /app/inference_realesrgan.py /workspace/inference_realesrgan.py /inference_realesrgan.py inference_realesrgan.py; do if [ -f "$p" ]; then SCRIPT="$p"; break; fi; done; if [ -z "$SCRIPT" ]; then echo "inference_realesrgan.py not found"; exit 2; fi;';

    $autoTileDisabled = false;
    if (!empty($inputPath) && file_exists($inputPath)) {
        $imagePixels = 0;
        $imageInfo = @getimagesize($inputPath);
        if (is_array($imageInfo)) {
            $imagePixels = (int)$imageInfo[0] * (int)$imageInfo[1];
        }
        if ($imagePixels > 0 && $imagePixels <= 250000) {
            $tile = 0;
            $autoTileDisabled = true;
        }
    }

    $buildCommand = function(int $tileValue) use ($scriptLookup, $model, $inputFile, $outscale, $tilePad, $prePad): string {
        $tileArgs = '';
        if ($tileValue > 0) {
            $tileArgs .= ' --tile ' . $tileValue;
            if ($tilePad > 0) {
                $tileArgs .= ' --tile_pad ' . $tilePad;
            }
            if ($prePad > 0) {
                $tileArgs .= ' --pre_pad ' . $prePad;
            }
        }
        return $scriptLookup . ' python3 "$SCRIPT" -n ' . escapeshellarg($model) .
            ' -i "/input/' . $inputFile . '" -o "/output" --outscale ' . $outscale . ' --fp32' . $tileArgs . ' 2>&1';
    };

    $volumes = [
        $inputDir . ':/input:ro',
        $outputDir . ':/output:rw'
    ];
    if (!empty($cacheVolume)) {
        $volumes[] = $cacheVolume . ':/root/.cache:rw';
    }

    $runEnhance = function(int $tileValue) use ($app, $image, $buildCommand, $volumes, $timeout, $envVars): array {
        $cmd = $buildCommand($tileValue);
        return $app->executeInContainer($image, $cmd, [
            'volumes' => $volumes,
            'workdir' => '/app',
            'timeout' => $timeout,
            'network' => 'none',
            'env' => $envVars,
            'warm' => true
        ]);
    };

    $result = $runEnhance($tile);

    if (!$result['success']) {
        $exitCode = $result['exitCode'] ?? null;
        $output = $result['output'] ?? '';
        if ($autoTileDisabled && (stripos($output, 'Killed') !== false || $exitCode === 137)) {
            $tileRetry = $preset['tile'] ?? 128;
            $tileRetry = max(64, (int)$tileRetry);
            $result = $runEnhance($tileRetry);
        }
    }

    if (!$result['success']) {
        $output = trim($result['output'] ?? '');
        $exitCode = $result['exitCode'] ?? null;
        $errorDetail = $result['error'] ?? null;
        if (stripos($output, 'Killed') !== false || $exitCode === 137) {
            return ['success' => false, 'error' => 'Enhancement was killed (likely out of memory). Try a smaller image, use Fast 2x, or increase Docker memory.'];
        }
        $suffix = $exitCode !== null ? " (exit {$exitCode})" : '';
        if ($output === '') {
            $extra = $errorDetail ? ' ' . $errorDetail . '.' : '';
            return ['success' => false, 'error' => 'Enhancement failed' . $suffix . '. No output was returned.' . $extra];
        }
        return ['success' => false, 'error' => 'Enhancement failed' . $suffix . ': ' . $output];
    }

    $files = glob($outputDir . '/*');
    $files = array_values(array_filter($files, 'is_file'));
    if (empty($files)) {
        return ['success' => false, 'error' => 'Output file not created'];
    }

    return [
        'success' => true,
        'output' => $files[0],
        'timing' => $result['timing'] ?? null
    ];

}

function saveToHistory(AppContext $app, array $record): void {
    $content = $app->readFile('enhancements.json');
    $history = $content ? json_decode($content, true) : [];
    array_unshift($history, $record);
    $app->writeFile('enhancements.json', json_encode(array_slice($history, 0, 100), JSON_PRETTY_PRINT));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json');

    if (!$dockerReady) {
        echo json_encode([
            'success' => false,
            'error' => 'Docker execution is not enabled for this app. Set the trust level to Trusted or Verified in Admin > Apps.',
        ]);
        exit;
    }

    set_time_limit(0);
    ignore_user_abort(true);

    if (empty($_FILES['images'])) {
        $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($contentLength > 0) {
            $maxPostLabel = ini_get('post_max_size') ?: 'unknown';
            $maxUploadLabel = ini_get('upload_max_filesize') ?: 'unknown';
            echo json_encode([
                'success' => false,
                'error' => "Upload too large or blocked. Max request size is {$maxPostLabel}, max file size is {$maxUploadLabel}.",
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'No files uploaded']);
        }
        exit;
    }

    $lockPath = $app->getStoragePath() . '/enhance.lock';
    $lockHandle = @fopen($lockPath, 'c');
    if (!$lockHandle) {
        echo json_encode(['success' => false, 'error' => 'Failed to start enhancement. Please try again.']);
        exit;
    }
    if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
        fclose($lockHandle);
        echo json_encode(['success' => false, 'error' => 'An enhancement is already running. Please wait for it to finish.']);
        exit;
    }
    ftruncate($lockHandle, 0);
    fwrite($lockHandle, json_encode(['started' => date('c')]));
    register_shutdown_function(function() use ($lockHandle) {
        flock($lockHandle, LOCK_UN);
        fclose($lockHandle);
    });

    $presetId = $_POST['preset'] ?? 'fast';
    if (!isset($presets[$presetId])) {
        $presetId = 'fast';
    }
    $preset = $presets[$presetId];

    $files = $_FILES['images'];
    $results = [];
    $uploadsDir = $app->getStoragePath() . '/uploads';
    $enhancedDir = $app->getStoragePath() . '/enhanced';

    if (!is_dir($uploadsDir)) mkdir($uploadsDir, 0755, true);
    if (!is_dir($enhancedDir)) mkdir($enhancedDir, 0755, true);

    $imageEnsure = ensureEnhancerImage($app);
    if (!$imageEnsure['success']) {
        echo json_encode(['success' => false, 'error' => $imageEnsure['error'] ?? 'Failed to prepare enhancer']);
        exit;
    }
    $image = $imageEnsure['image'];

    $fileCount = is_array($files['name']) ? count($files['name']) : 1;

    for ($i = 0; $i < $fileCount; $i++) {
        $name = is_array($files['name']) ? $files['name'][$i] : $files['name'];
        $tmpName = is_array($files['tmp_name']) ? $files['tmp_name'][$i] : $files['tmp_name'];
        $error = is_array($files['error']) ? $files['error'][$i] : $files['error'];
        $size = is_array($files['size']) ? $files['size'][$i] : $files['size'];

        if ($error !== UPLOAD_ERR_OK) {
            $results[] = ['name' => $name, 'success' => false, 'error' => 'Upload failed'];
            continue;
        }

        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExtensions, true)) {
            $results[] = ['name' => $name, 'success' => false, 'error' => 'Invalid file type'];
            continue;
        }

        $safeName = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($name, PATHINFO_FILENAME));
        $timestamp = date('Ymd_His');
        $uploadPath = "{$uploadsDir}/{$safeName}_{$timestamp}.{$ext}";

        if (!move_uploaded_file($tmpName, $uploadPath)) {
            $results[] = ['name' => $name, 'success' => false, 'error' => 'Failed to save upload'];
            continue;
        }

        $jobId = $app->generateId('enh');
        $tmpOutputDir = $enhancedDir . '/tmp-' . $jobId;
        if (!is_dir($tmpOutputDir)) {
            mkdir($tmpOutputDir, 0755, true);
        }

        $startTime = microtime(true);
        $result = enhanceImage($app, $image, $uploadPath, $tmpOutputDir, $preset);
        $durationSeconds = microtime(true) - $startTime;

        if (!$result['success']) {
            @unlink($uploadPath);
            if (is_dir($tmpOutputDir)) {
                foreach (glob($tmpOutputDir . '/*') as $file) {
                    @unlink($file);
                }
                @rmdir($tmpOutputDir);
            }
            $results[] = ['name' => $name, 'success' => false, 'error' => $result['error'] ?? 'Enhancement failed'];
            continue;
        }

        $generatedFile = $result['output'];
        $timing = $result['timing'] ?? null;
        $outputExt = strtolower(pathinfo($generatedFile, PATHINFO_EXTENSION));
        $finalName = "{$safeName}_{$timestamp}_enhanced.{$outputExt}";
        $finalPath = $enhancedDir . '/' . $finalName;

        if (!rename($generatedFile, $finalPath)) {
            $results[] = ['name' => $name, 'success' => false, 'error' => 'Failed to finalize output'];
            continue;
        }

        if (is_dir($tmpOutputDir)) {
            foreach (glob($tmpOutputDir . '/*') as $file) {
                @unlink($file);
            }
            @rmdir($tmpOutputDir);
        }

        $enhancedSize = filesize($finalPath);
        $delta = $size > 0 ? round((($enhancedSize - $size) / $size) * 100, 1) : 0;

        $durationLabel = formatDurationLabel($durationSeconds);
        $results[] = [
            'name' => $name,
            'success' => true,
            'size_original' => $app->formatSize($size),
            'size_enhanced' => $app->formatSize($enhancedSize),
            'delta_percent' => $delta,
            'preset' => $presetId,
            'preset_label' => $preset['label'],
            'download_url' => 'download.php?file=' . urlencode($finalName),
            'enhanced' => $finalName,
            'duration_seconds' => round($durationSeconds, 2),
            'duration_label' => $durationLabel,
            'timing' => $timing,
        ];

        saveToHistory($app, [
            'original_name' => $name,
            'original_file' => basename($uploadPath),
            'enhanced_file' => $finalName,
            'timestamp' => date('Y-m-d H:i:s'),
            'preset' => $presetId,
            'preset_label' => $preset['label'],
            'model' => $preset['model'],
            'outscale' => $preset['outscale'],
            'size_original' => $size,
            'size_enhanced' => $enhancedSize,
            'delta_percent' => $delta,
            'duration_seconds' => round($durationSeconds, 2),
            'duration_label' => $durationLabel,
        ]);

        $app->audit('image_enhanced', $name, "Preset {$presetId}");
    }

    echo json_encode(['success' => true, 'results' => $results]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php $layout->renderHead('Image Enhancer'); ?>
    <style>
        .enhancer-container {
            max-width: 1000px;
            margin: 0 auto;
        }

        .hero-card {
            background: linear-gradient(135deg, rgba(14, 165, 233, 0.12), rgba(56, 189, 248, 0.05));
            border: 1px solid rgba(14, 165, 233, 0.3);
            border-radius: 16px;
            padding: 24px;
            margin-bottom: 24px;
        }

        .hero-title {
            margin: 0 0 8px 0;
            font-size: 20px;
            font-weight: 600;
            color: #0ea5e9;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .hero-text {
            margin: 0;
            color: var(--text-secondary);
            font-size: 14px;
            line-height: 1.6;
        }

        .notice-card {
            background: rgba(249, 115, 22, 0.08);
            border: 1px solid rgba(249, 115, 22, 0.3);
            border-radius: 12px;
            padding: 16px 20px;
            margin-bottom: 20px;
        }

        .notice-title {
            font-size: 15px;
            font-weight: 600;
            color: #f97316;
            margin-bottom: 6px;
        }

        .notice-text {
            margin: 0;
            font-size: 13px;
            color: var(--text-secondary);
            line-height: 1.6;
        }

        .control-card {
            background: var(--bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: 16px;
            padding: 24px;
            margin-bottom: 20px;
        }

        .preset-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 16px;
        }

        .preset-label {
            font-size: 16px;
            font-weight: 600;
            color: var(--text-primary);
        }

        .preset-sub {
            font-size: 13px;
            color: var(--text-muted);
        }

        .preset-options {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 12px;
        }

        .preset-btn {
            text-align: left;
            padding: 14px;
            border-radius: 12px;
            border: 1px solid var(--border-color);
            background: var(--bg-tertiary);
            cursor: pointer;
            transition: all 0.2s;
        }

        .preset-btn.active {
            border-color: #0ea5e9;
            background: rgba(14, 165, 233, 0.08);
            box-shadow: 0 0 0 1px rgba(14, 165, 233, 0.2);
        }

        .preset-title {
            font-size: 15px;
            font-weight: 600;
            color: var(--text-primary);
            margin-bottom: 4px;
        }

        .preset-desc {
            font-size: 13px;
            color: var(--text-secondary);
        }

        .upload-box {
            border: 2px dashed var(--border-color);
            border-radius: 16px;
            padding: 48px 32px;
            text-align: center;
            background: var(--bg-secondary);
            transition: all 0.3s;
            cursor: pointer;
        }

        .upload-box:hover {
            border-color: #0ea5e9;
            background: var(--bg-tertiary);
        }

        .upload-box.dragover {
            border-color: #0ea5e9;
            background: rgba(14, 165, 233, 0.06);
            border-style: solid;
        }

        .upload-icon {
            font-size: 48px;
            color: #0ea5e9;
            margin-bottom: 16px;
        }

        .upload-text {
            font-size: 18px;
            font-weight: 500;
            margin-bottom: 8px;
        }

        .upload-hint {
            font-size: 14px;
            color: var(--text-muted);
        }

        .file-input { display: none; }

        .file-list {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 16px;
            margin-top: 24px;
        }

        .file-card {
            background: var(--bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 16px;
            text-align: center;
            position: relative;
        }

        .file-status {
            position: absolute;
            top: 12px;
            right: 12px;
            font-size: 16px;
        }

        .file-status .pending { color: #f59e0b; }
        .file-status .success { color: #16a34a; }
        .file-status .error { color: #ef4444; }

        .file-preview {
            width: 100%;
            height: 120px;
            background: var(--bg-tertiary);
            border-radius: 8px;
            margin-bottom: 12px;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .file-preview img {
            max-width: 100%;
            max-height: 100%;
            object-fit: cover;
        }

        .file-name {
            font-size: 14px;
            font-weight: 600;
            color: var(--text-primary);
            margin-bottom: 6px;
            word-break: break-word;
        }

        .file-size {
            font-size: 12px;
            color: var(--text-secondary);
            margin-bottom: 8px;
        }

        .file-delta {
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .file-duration {
            font-size: 12px;
            color: var(--text-secondary);
            margin-bottom: 8px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .file-delta.up { color: #16a34a; }
        .file-delta.down { color: #f97316; }
        .file-delta.flat { color: var(--text-muted); }

        .file-actions {
            display: flex;
            justify-content: center;
            gap: 8px;
        }

        .btn-sm {
            border: none;
            padding: 6px 8px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            text-decoration: none;
        }

        .btn-download {
            background: #0ea5e9;
            color: white;
        }

        .btn-compare {
            background: rgba(14, 165, 233, 0.12);
            color: #0ea5e9;
        }

        .btn-remove {
            background: rgba(239, 68, 68, 0.12);
            color: #ef4444;
        }

        .actions {
            display: flex;
            gap: 12px;
            margin-top: 24px;
            flex-wrap: wrap;
        }

        .btn-enhance {
            padding: 12px 20px;
            background: linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
        }

        .btn-enhance:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .btn-clear {
            padding: 12px 20px;
            background: var(--bg-secondary);
            color: var(--text-secondary);
            border: 1px solid var(--border-color);
            border-radius: 10px;
            font-size: 14px;
            cursor: pointer;
        }

        .formats {
            margin-top: 16px;
            font-size: 12px;
            color: var(--text-muted);
        }

        .progress-overlay {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.7);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 50;
        }

        .progress-overlay.show { display: flex; }

        .progress-card {
            background: var(--bg-primary);
            padding: 24px 32px;
            border-radius: 12px;
            text-align: center;
            border: 1px solid var(--border-color);
        }

        .spinner {
            width: 32px;
            height: 32px;
            border: 3px solid rgba(14, 165, 233, 0.2);
            border-top-color: #0ea5e9;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin: 0 auto 12px;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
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

        .modal-body {
            padding: 20px;
        }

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

        .compare-col.missing {
            opacity: 0.6;
        }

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

        @media (max-width: 768px) {
            .actions {
                flex-direction: column;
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

                <div class="enhancer-container">
                    <div class="hero-card">
                        <div class="hero-title">
                            <i class="fas fa-wand-magic-sparkles"></i>
                            Real-ESRGAN Image Enhancer
                        </div>
                        <p class="hero-text">
                            Upscale and refine your images locally. Fast 2x is great for quick wins, while High Quality 4x digs out the finest detail.
                        </p>
                    </div>

                    <?php if (!$dockerReady): ?>
                    <div class="notice-card">
                        <div class="notice-title">Enable Docker Execution</div>
                        <p class="notice-text">
                            This app needs Docker execution. Go to Admin &gt; Apps, open Image Enhancer, and set the trust level to Trusted or Verified.
                        </p>
                    </div>
                    <?php endif; ?>

                    <div class="control-card">
                        <div class="preset-header">
                            <div>
                                <div class="preset-label">Preset</div>
                                <div class="preset-sub">Choose speed vs detail</div>
                            </div>
                        </div>
                        <div class="preset-options" id="presetOptions">
                            <button type="button" class="preset-btn active" data-preset="fast">
                                <div class="preset-title">Fast 2x</div>
                                <div class="preset-desc">Balanced speed + detail</div>
                            </button>
                            <button type="button" class="preset-btn" data-preset="vps">
                                <div class="preset-title">VPS Fast 2x</div>
                                <div class="preset-desc">CPU-friendly preset for small servers</div>
                            </button>
                            <button type="button" class="preset-btn" data-preset="quality">
                                <div class="preset-title">High Quality 4x</div>
                                <div class="preset-desc">Sharper details, slower</div>
                            </button>
                        </div>
                    </div>

                    <div class="upload-box" id="uploadBox">
                        <div class="upload-icon"><i class="fas fa-images"></i></div>
                        <div class="upload-text">Drop your images here</div>
                        <div class="upload-hint">or click to browse (multiple files supported)</div>
                        <input type="file" id="fileInput" class="file-input" accept=".jpg,.jpeg,.png,.webp" multiple>
                    </div>

                    <div class="file-list" id="fileList"></div>

                    <div class="actions" id="actions" style="display: none;">
                        <button type="button" class="btn-enhance" id="btnEnhance">
                            <i class="fas fa-wand-magic-sparkles"></i>
                            <span id="btnEnhanceText">Enhance Images</span>
                        </button>
                        <button type="button" class="btn-clear" id="btnClear">
                            <i class="fas fa-times"></i> Clear All
                        </button>
                    </div>

                    <div class="formats">
                        Supported formats: JPEG, PNG, WebP
                    </div>
                </div>
            </div>
        </main>
    </div>

    <div class="progress-overlay" id="progressOverlay">
        <div class="progress-card">
            <div class="spinner"></div>
            <div id="progressText">Enhancing images...</div>
        </div>
    </div>

    <!-- Preview Modal -->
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
        const uploadBox = document.getElementById('uploadBox');
        const fileInput = document.getElementById('fileInput');
        const fileList = document.getElementById('fileList');
        const actions = document.getElementById('actions');
        const btnEnhance = document.getElementById('btnEnhance');
        const btnEnhanceText = document.getElementById('btnEnhanceText');
        const btnClear = document.getElementById('btnClear');
        const progressOverlay = document.getElementById('progressOverlay');
        const maxPostBytes = <?= (int)$maxPostBytes ?>;
        const maxUploadBytes = <?= (int)$maxUploadBytes ?>;
        const dockerReady = <?= $dockerReady ? 'true' : 'false' ?>;

        let selectedFiles = [];
        let enhancedFiles = {};
        let selectedPreset = 'fast';
        let previewOriginalUrl = null;

        function formatSize(bytes) {
            if (bytes === 0) return '0 B';
            const k = 1024, sizes = ['B', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return Math.round(bytes / Math.pow(k, i) * 100) / 100 + ' ' + sizes[i];
        }

        function checkUploadLimits(files) {
            if (!files || files.length === 0) return true;
            const tooLargeFiles = [];
            let totalBytes = 0;
            for (const file of files) {
                totalBytes += file.size || 0;
                if (maxUploadBytes > 0 && file.size > maxUploadBytes) {
                    tooLargeFiles.push(file.name);
                }
            }
            if (tooLargeFiles.length > 0) {
                alert(`These files exceed the per-file limit (${formatSize(maxUploadBytes)}):\n` + tooLargeFiles.join('\n'));
                return false;
            }
            if (maxPostBytes > 0 && totalBytes > maxPostBytes) {
                alert(`Total upload size (${formatSize(totalBytes)}) exceeds the request limit (${formatSize(maxPostBytes)}). Try fewer/smaller files.`);
                return false;
            }
            return true;
        }

        function isEnhancedAtCurrentPreset(file) {
            const entry = enhancedFiles[file.name];
            return entry && entry.success && entry.preset === selectedPreset;
        }

        function updatePresetUI() {
            document.querySelectorAll('.preset-btn').forEach(btn => {
                btn.classList.toggle('active', btn.dataset.preset === selectedPreset);
            });
        }

        function updateUI() {
            const pendingCount = selectedFiles.filter(f => !isEnhancedAtCurrentPreset(f)).length;
            actions.style.display = selectedFiles.length > 0 ? '' : 'none';
            if (!dockerReady) {
                btnEnhance.disabled = true;
                btnEnhanceText.textContent = 'Enable Docker in Admin';
            } else {
                btnEnhance.disabled = pendingCount === 0;
                btnEnhanceText.textContent = pendingCount > 1 ? `Enhance ${pendingCount} Images` : 'Enhance Image';
            }
        }

        function renderFileList() {
            fileList.innerHTML = selectedFiles.map((file, idx) => {
                const enhanced = enhancedFiles[file.name];
                const previewUrl = URL.createObjectURL(file);
                let statusIcon = '<i class="fas fa-clock pending"></i>';
                let actionsHtml = `<button class="btn-sm btn-remove" onclick="removeFile(${idx})"><i class="fas fa-times"></i></button>`;
                let deltaHtml = '';
                let durationHtml = '';

                if (enhanced?.success) {
                    statusIcon = '<i class="fas fa-check-circle success"></i>';
                    actionsHtml = `<button type="button" class="btn-sm btn-compare" onclick="previewImages(${idx})" title="Compare"><i class="fas fa-eye"></i></button>` +
                        `<a href="${enhanced.download_url}" class="btn-sm btn-download" download><i class="fas fa-download"></i></a>` + actionsHtml;

                    if (typeof enhanced.delta_percent === 'number') {
                        const sign = enhanced.delta_percent > 0 ? '+' : '';
                        const cls = enhanced.delta_percent > 0 ? 'up' : (enhanced.delta_percent < 0 ? 'down' : 'flat');
                        deltaHtml = `<div class="file-delta ${cls}">${sign}${enhanced.delta_percent}%</div>`;
                    }
                    if (enhanced.duration_label) {
                        durationHtml = `<div class="file-duration"><i class="fas fa-stopwatch"></i>${enhanced.duration_label}</div>`;
                    }
                } else if (enhanced) {
                    statusIcon = '<i class="fas fa-exclamation-circle error"></i>';
                }

                return `<div class="file-card">
                    <div class="file-status">${statusIcon}</div>
                    <div class="file-preview"><img src="${previewUrl}" alt="${file.name}"></div>
                    <div class="file-name">${file.name}</div>
                    <div class="file-size">${formatSize(file.size)}${enhanced?.size_enhanced ? ' → ' + enhanced.size_enhanced : ''}</div>
                    ${deltaHtml}
                    ${durationHtml}
                    <div class="file-actions">${actionsHtml}</div>
                </div>`;
            }).join('');
            updateUI();
        }

        function addFiles(files) {
            const allowed = ['jpg', 'jpeg', 'png', 'webp'];
            for (const file of files) {
                const ext = file.name.split('.').pop().toLowerCase();
                if (!allowed.includes(ext)) continue;
                if (!selectedFiles.find(f => f.name === file.name)) {
                    selectedFiles.push(file);
                }
            }
            renderFileList();
        }

        window.removeFile = function(idx) {
            const file = selectedFiles[idx];
            delete enhancedFiles[file.name];
            selectedFiles.splice(idx, 1);
            renderFileList();
        };

        document.querySelectorAll('.preset-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                selectedPreset = btn.dataset.preset;
                updatePresetUI();
                updateUI();
            });
        });

        uploadBox.addEventListener('click', () => fileInput.click());
        fileInput.addEventListener('change', () => { addFiles(fileInput.files); fileInput.value = ''; });
        uploadBox.addEventListener('dragover', e => { e.preventDefault(); uploadBox.classList.add('dragover'); });
        uploadBox.addEventListener('dragleave', () => uploadBox.classList.remove('dragover'));
        uploadBox.addEventListener('drop', e => { e.preventDefault(); uploadBox.classList.remove('dragover'); addFiles(e.dataTransfer.files); });

        btnClear.addEventListener('click', () => {
            selectedFiles = [];
            enhancedFiles = {};
            renderFileList();
        });

        btnEnhance.addEventListener('click', async () => {
            if (!dockerReady) {
                alert('Docker execution is not enabled. Set the trust level to Trusted or Verified in Admin > Apps.');
                return;
            }
            const toEnhance = selectedFiles.filter(f => !isEnhancedAtCurrentPreset(f));
            if (toEnhance.length === 0) return;
            if (!checkUploadLimits(toEnhance)) return;

            progressOverlay.classList.add('show');
            btnEnhance.disabled = true;
            btnEnhanceText.textContent = 'Enhancing...';
            const formData = new FormData();
            toEnhance.forEach(f => formData.append('images[]', f));
            formData.append('preset', selectedPreset);

            try {
                const res = await fetch(location.pathname, {
                    method: 'POST',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await res.json();
                if (!data.success) {
                    alert(data.error || 'Enhancement failed');
                }
                if (data.results) {
                    data.results.forEach(r => {
                        enhancedFiles[r.name] = r;
                        if (r.timing) {
                            console.info('Enhancer timing', r.name, r.timing);
                        }
                    });
                }
                renderFileList();
            } catch (e) {
                alert('Error: ' + e.message);
            }
            progressOverlay.classList.remove('show');
        });

        function previewImages(idx) {
            const file = selectedFiles[idx];
            if (!file) return;
            const enhanced = enhancedFiles[file.name];
            if (!enhanced?.success) return;

            const modal = document.getElementById('previewModal');
            const title = document.getElementById('previewTitle');
            const originalCol = document.getElementById('compareOriginal');
            const enhancedCol = document.getElementById('compareEnhanced');
            const originalImg = document.getElementById('previewOriginal');
            const enhancedImg = document.getElementById('previewEnhanced');
            const originalMeta = document.getElementById('previewOriginalMeta');
            const enhancedMeta = document.getElementById('previewEnhancedMeta');

            title.textContent = 'Before / After';

            if (previewOriginalUrl) {
                URL.revokeObjectURL(previewOriginalUrl);
            }
            previewOriginalUrl = URL.createObjectURL(file);

            originalCol.classList.remove('missing');
            originalMeta.textContent = `Original • ${formatSize(file.size)}`;
            originalImg.src = previewOriginalUrl;

            enhancedCol.classList.remove('missing');
            enhancedMeta.textContent = enhanced.size_enhanced ? `Enhanced • ${enhanced.size_enhanced}` : 'Enhanced';
            enhancedImg.src = enhanced.download_url;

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
            if (previewOriginalUrl) {
                URL.revokeObjectURL(previewOriginalUrl);
                previewOriginalUrl = null;
            }
            document.removeEventListener('keydown', handleEscape);
        }

        function handleEscape(e) {
            if (e.key === 'Escape') closePreview();
        }
    </script>
</body>
</html>
