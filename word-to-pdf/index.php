<?php
/**
 * Word to PDF Converter
 * 
 * Simple document converter using Doki's service management.
 * Supports multiple file conversion.
 */

// Bootstrap checks if this app needs to run in custom FPM container
require_once __DIR__ . '/../../includes/app-bootstrap.php';
require_once __DIR__ . '/../../includes/AppContext.php';

$app = new AppContext('word-to-pdf');
$user = $app->requireAuth();
$layout = $app->getLayout();

// Check capabilities
if (!$app->can(AppCapabilities::EXEC_DOCKER)) {
    $trustInfo = $app->getTrustLevelInfo();
    die("This app requires Docker execution capability. Current level: {$trustInfo['name']}");
}

// Allowed file extensions
$allowedExtensions = ['doc', 'docx', 'odt', 'rtf', 'txt', 'html', 'xls', 'xlsx', 'ppt', 'pptx'];

/**
 * Convert a single file using Gotenberg
 */
function convertFile($app, string $inputPath, string $outputPath): array {
    $serviceUrl = $app->getServiceUrl('gotenberg');
    if (!$serviceUrl) {
        return ['success' => false, 'error' => 'Service URL not available'];
    }
    
    $url = $serviceUrl . '/forms/libreoffice/convert';
    $filename = basename($inputPath);
    $mimeType = mime_content_type($inputPath) ?: 'application/octet-stream';
    
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => ['files' => new CURLFile($inputPath, $mimeType, $filename)],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 120,
        CURLOPT_HTTPHEADER => ['Accept: application/pdf'],
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    if ($error) {
        return ['success' => false, 'error' => "Connection error: {$error}"];
    }
    
    if ($httpCode !== 200) {
        return ['success' => false, 'error' => "Conversion failed (HTTP {$httpCode})"];
    }
    
    if (substr($response, 0, 4) !== '%PDF') {
        return ['success' => false, 'error' => 'Invalid PDF response'];
    }
    
    $outputDir = dirname($outputPath);
    if (!is_dir($outputDir)) {
        mkdir($outputDir, 0755, true);
    }
    
    $bytes = file_put_contents($outputPath, $response);
    return $bytes ? ['success' => true, 'size' => $bytes] : ['success' => false, 'error' => 'Failed to save PDF'];
}

/**
 * Save conversion to history
 */
function saveToHistory($app, array $record): void {
    $content = $app->readFile('conversions.json');
    $history = $content ? json_decode($content, true) : [];
    array_unshift($history, $record);
    $app->writeFile('conversions.json', json_encode(array_slice($history, 0, 100), JSON_PRETTY_PRINT));
}

// Handle AJAX service status
if (isset($_GET['action']) && $_GET['action'] === 'status') {
    header('Content-Type: application/json');
    
    try {
        $health = $app->checkServiceHealth('gotenberg');
        if ($health['healthy']) {
            echo json_encode(['running' => true]);
            exit;
        }
        
        // Try to start the service
        $result = $app->ensureServiceRunning('gotenberg');
        echo json_encode([
            'running' => $result['success'],
            'starting' => !$result['success'],
            'error' => $result['error'] ?? null,
        ]);
    } catch (Exception $e) {
        error_log("Word-to-PDF status check error: " . $e->getMessage());
        echo json_encode([
            'running' => false,
            'error' => $e->getMessage(),
        ]);
    }
    exit;
}

// Handle download all (ZIP) - Uses native ZipArchive (available via custom runtime)
if (isset($_GET['action']) && $_GET['action'] === 'download-all' && !empty($_GET['files'])) {
    $files = explode(',', $_GET['files']);
    $pdfsDir = $app->getStoragePath() . '/pdfs';
    
    $zipName = 'converted-pdfs-' . date('Y-m-d-His') . '.zip';
    $zipPath = sys_get_temp_dir() . '/' . $zipName;
    
    // Validate files exist
    $validFiles = [];
    foreach ($files as $file) {
        $file = basename($file); // Security: prevent path traversal
        if (file_exists($pdfsDir . '/' . $file)) {
            $validFiles[] = $file;
        }
    }
    
    if (empty($validFiles)) {
        http_response_code(404);
        die('No valid files found');
    }
    
    // Create ZIP using native ZipArchive (provided by custom runtime)
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        http_response_code(500);
        die('Failed to create ZIP file');
    }
    
    foreach ($validFiles as $file) {
        $zip->addFile($pdfsDir . '/' . $file, $file);
    }
    $zip->close();
    
    $app->audit('pdfs_downloaded_bulk', null, count($validFiles) . ' PDFs downloaded as ZIP');
    
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . rawurlencode($zipName) . '"');
    header('Content-Length: ' . filesize($zipPath));
    readfile($zipPath);
    @unlink($zipPath);
    exit;
}

// Handle AJAX conversion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json');
    
    // Ensure service is running
    $service = $app->ensureServiceRunning('gotenberg');
    if (!$service['success']) {
        echo json_encode(['success' => false, 'error' => $service['error']]);
        exit;
    }
    
    if (empty($_FILES['documents'])) {
        echo json_encode(['success' => false, 'error' => 'No files uploaded']);
        exit;
    }
    
    $files = $_FILES['documents'];
    $results = [];
    $uploadsDir = $app->getStoragePath() . '/uploads';
    $pdfsDir = $app->getStoragePath() . '/pdfs';
    
    if (!is_dir($uploadsDir)) mkdir($uploadsDir, 0755, true);
    if (!is_dir($pdfsDir)) mkdir($pdfsDir, 0755, true);
    
    // Handle both single and multiple files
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
        if (!in_array($ext, $allowedExtensions)) {
            $results[] = ['name' => $name, 'success' => false, 'error' => 'Unsupported file type'];
            continue;
        }
        
        // Generate safe filenames
        $timestamp = date('Y-m-d_H-i-s');
        $safeName = substr(preg_replace('/[^a-zA-Z0-9._-]/', '_', pathinfo($name, PATHINFO_FILENAME)), 0, 80);
        $uploadPath = "{$uploadsDir}/{$safeName}_{$timestamp}.{$ext}";
        $pdfPath = "{$pdfsDir}/{$safeName}_{$timestamp}.pdf";
        
        if (!move_uploaded_file($tmpName, $uploadPath)) {
            $results[] = ['name' => $name, 'success' => false, 'error' => 'Failed to save file'];
            continue;
        }
        
        // Convert
        $result = convertFile($app, $uploadPath, $pdfPath);
        
        if ($result['success']) {
            $pdfSize = filesize($pdfPath);
            
            saveToHistory($app, [
                'original_name' => $name,
                'original_file' => basename($uploadPath),
                'pdf_file' => basename($pdfPath),
                'timestamp' => date('c'),
                'size_original' => $size,
                'size_pdf' => $pdfSize,
            ]);
            
            $app->audit('document_converted', $name, "Converted to PDF");
            
            $results[] = [
                'name' => $name,
                'success' => true,
                'pdf' => basename($pdfPath),
                'download_url' => 'download.php?file=' . urlencode(basename($pdfPath)),
                'size_original' => $app->formatSize($size),
                'size_pdf' => $app->formatSize($pdfSize),
            ];
        } else {
            @unlink($uploadPath);
            $results[] = ['name' => $name, 'success' => false, 'error' => $result['error']];
        }
    }
    
    $successCount = count(array_filter($results, fn($r) => $r['success']));
    echo json_encode([
        'success' => $successCount > 0,
        'message' => "{$successCount} of {$fileCount} file(s) converted",
        'results' => $results,
    ]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php $layout->renderHead('Word to PDF - Convert'); ?>
    <style>
        .converter { max-width: 800px; margin: 0 auto; }
        
        .service-status {
            display: flex; align-items: center; gap: 8px;
            padding: 12px 16px; background: var(--bg-secondary);
            border-radius: 8px; margin-bottom: 24px; font-size: 14px;
        }
        .status-dot {
            width: 10px; height: 10px; border-radius: 50%; background: #6b7280;
        }
        .status-dot.ready { background: #22c55e; box-shadow: 0 0 8px rgba(34, 197, 94, 0.5); }
        .status-dot.starting { background: #f59e0b; animation: pulse 1s infinite; }
        @keyframes pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.5; } }
        
        .upload-box {
            border: 2px dashed var(--border-color); border-radius: 16px;
            padding: 48px 32px; text-align: center; background: var(--bg-secondary);
            transition: all 0.3s; cursor: pointer;
        }
        .upload-box:hover { border-color: var(--accent-primary); background: var(--bg-tertiary); }
        .upload-box.dragover { border-color: #dc2626; background: rgba(220, 38, 38, 0.05); border-style: solid; }
        .upload-icon { font-size: 48px; color: #dc2626; margin-bottom: 16px; }
        .upload-text { font-size: 18px; font-weight: 500; margin-bottom: 8px; }
        .upload-hint { font-size: 14px; color: var(--text-muted); }
        .file-input { display: none; }
        
        .file-list {
            margin: 20px 0; display: flex; flex-direction: column; gap: 8px;
        }
        .file-item {
            display: flex; align-items: center; gap: 12px; padding: 12px 16px;
            background: var(--bg-secondary); border-radius: 10px; border: 1px solid var(--border-color);
        }
        .file-item-icon { font-size: 24px; color: #3b82f6; }
        .file-item-info { flex: 1; min-width: 0; }
        .file-item-name { font-weight: 500; word-break: break-word; }
        .file-item-size { font-size: 13px; color: var(--text-muted); }
        .file-item-status { font-size: 20px; }
        .file-item-status.success { color: #22c55e; }
        .file-item-status.error { color: #ef4444; }
        .file-item-status.pending { color: var(--text-muted); }
        .file-item-actions { display: flex; gap: 8px; }
        .file-item .btn-sm {
            padding: 6px 12px; font-size: 13px; border-radius: 6px;
            border: none; cursor: pointer; text-decoration: none;
        }
        .btn-download { background: #dc2626; color: white; }
        .btn-download:hover { background: #b91c1c; }
        .btn-remove { background: var(--bg-tertiary); color: var(--text-secondary); }
        .btn-remove:hover { background: rgba(239, 68, 68, 0.1); color: #ef4444; }
        
        .actions { text-align: center; margin: 24px 0; }
        .btn-convert {
            display: inline-flex; align-items: center; gap: 10px;
            padding: 14px 40px; font-size: 16px; font-weight: 600;
            color: white; background: linear-gradient(135deg, #dc2626, #b91c1c);
            border: none; border-radius: 10px; cursor: pointer; transition: all 0.2s;
        }
        .btn-convert:hover:not(:disabled) { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(220, 38, 38, 0.4); }
        .btn-convert:disabled { opacity: 0.5; cursor: not-allowed; }
        .btn-clear {
            display: inline-flex; align-items: center; gap: 8px;
            padding: 10px 20px; font-size: 14px; color: var(--text-secondary);
            background: var(--bg-secondary); border: 1px solid var(--border-color);
            border-radius: 8px; cursor: pointer; margin-left: 12px;
        }
        .btn-clear:hover { background: var(--bg-tertiary); }
        
        .progress-overlay {
            display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.6);
            z-index: 1000; align-items: center; justify-content: center;
        }
        .progress-overlay.show { display: flex; }
        .progress-card {
            background: var(--bg-primary); padding: 40px; border-radius: 16px;
            text-align: center; min-width: 300px;
        }
        .spinner {
            width: 48px; height: 48px; border: 4px solid var(--border-color);
            border-top-color: #dc2626; border-radius: 50%;
            animation: spin 1s linear infinite; margin: 0 auto 16px;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        
        .formats {
            margin-top: 32px; padding: 20px; background: var(--bg-secondary);
            border-radius: 12px; text-align: center;
        }
        .formats-title { font-size: 13px; color: var(--text-muted); text-transform: uppercase; margin-bottom: 12px; }
        .formats-list { display: flex; flex-wrap: wrap; gap: 6px; justify-content: center; }
        .format-tag {
            padding: 4px 10px; background: var(--bg-tertiary); border-radius: 4px;
            font-size: 12px; color: var(--text-secondary);
        }
        .format-tag.popular { background: rgba(220, 38, 38, 0.1); color: #dc2626; }
        
        .error-banner {
            display: none; padding: 12px 16px; background: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.3); border-radius: 8px;
            color: #ef4444; margin: 16px 0;
        }
        .error-banner.show { display: block; }
    </style>
</head>
<body>
    <div class="app-container">
        <?php $layout->renderSidebar(); ?>
        <main class="main-content">
            <div class="content-area">
                <?php $app->renderAppHeader(); ?>
                
                <div class="converter">
                    <div class="service-status">
                        <div class="status-dot" id="statusDot"></div>
                        <span id="statusText">Checking service...</span>
                    </div>
                    
                    <div class="upload-box" id="uploadBox">
                        <div class="upload-icon"><i class="fas fa-cloud-upload-alt"></i></div>
                        <div class="upload-text">Drop your documents here</div>
                        <div class="upload-hint">or click to browse (multiple files supported)</div>
                        <input type="file" id="fileInput" class="file-input" 
                               accept=".doc,.docx,.odt,.rtf,.txt,.html,.xls,.xlsx,.ppt,.pptx" multiple>
                    </div>
                    
                    <div class="error-banner" id="errorBanner"></div>
                    
                    <div class="file-list" id="fileList"></div>
                    
                    <div class="actions" id="actions" style="display: none;">
                        <button type="button" class="btn-convert" id="btnConvert" disabled>
                            <i class="fas fa-magic"></i>
                            <span id="btnConvertText">Convert to PDF</span>
                        </button>
                        <button type="button" class="btn-convert" id="btnDownloadAll" style="display: none; background: linear-gradient(135deg, #3b82f6, #1d4ed8);">
                            <i class="fas fa-download"></i>
                            <span id="btnDownloadAllText">Download All PDFs</span>
                        </button>
                        <button type="button" class="btn-clear" id="btnClear">
                            <i class="fas fa-times"></i> Clear All
                        </button>
                    </div>
                    
                    <div class="formats">
                        <div class="formats-title">Supported Formats</div>
                        <div class="formats-list">
                            <span class="format-tag popular">.docx</span>
                            <span class="format-tag popular">.doc</span>
                            <span class="format-tag">.odt</span>
                            <span class="format-tag">.rtf</span>
                            <span class="format-tag">.txt</span>
                            <span class="format-tag">.html</span>
                            <span class="format-tag">.xlsx</span>
                            <span class="format-tag">.xls</span>
                            <span class="format-tag">.pptx</span>
                            <span class="format-tag">.ppt</span>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
    
    <div class="progress-overlay" id="progressOverlay">
        <div class="progress-card">
            <div class="spinner"></div>
            <div id="progressText">Converting documents...</div>
        </div>
    </div>

    <script>
        const uploadBox = document.getElementById('uploadBox');
        const fileInput = document.getElementById('fileInput');
        const fileList = document.getElementById('fileList');
        const actions = document.getElementById('actions');
        const btnConvert = document.getElementById('btnConvert');
        const btnConvertText = document.getElementById('btnConvertText');
        const btnDownloadAll = document.getElementById('btnDownloadAll');
        const btnDownloadAllText = document.getElementById('btnDownloadAllText');
        const btnClear = document.getElementById('btnClear');
        const progressOverlay = document.getElementById('progressOverlay');
        const progressText = document.getElementById('progressText');
        const errorBanner = document.getElementById('errorBanner');
        const statusDot = document.getElementById('statusDot');
        const statusText = document.getElementById('statusText');
        
        let selectedFiles = [];
        let serviceReady = false;
        let convertedFiles = {};
        
        // Check service status
        async function checkService() {
            try {
                const res = await fetch('?action=status');
                const data = await res.json();
                console.log('Service status:', data);
                if (data.running) {
                    statusDot.className = 'status-dot ready';
                    statusText.textContent = 'Service ready';
                    serviceReady = true;
                    updateUI();
                } else {
                    statusDot.className = 'status-dot starting';
                    statusText.textContent = data.error || 'Starting service...';
                    setTimeout(checkService, 2000);
                }
            } catch (e) {
                console.error('Service check error:', e);
                statusDot.className = 'status-dot';
                statusText.textContent = 'Service error: ' + e.message;
                setTimeout(checkService, 5000);
            }
        }
        checkService();
        
        function formatSize(bytes) {
            if (bytes === 0) return '0 B';
            const k = 1024, sizes = ['B', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return Math.round(bytes / Math.pow(k, i) * 100) / 100 + ' ' + sizes[i];
        }
        
        function showError(msg) {
            errorBanner.textContent = msg;
            errorBanner.classList.add('show');
        }
        
        function hideError() {
            errorBanner.classList.remove('show');
        }
        
        function updateUI() {
            const pendingCount = selectedFiles.filter(f => !convertedFiles[f.name]).length;
            const successCount = Object.values(convertedFiles).filter(r => r.success).length;
            
            actions.style.display = selectedFiles.length > 0 ? '' : 'none';
            btnConvert.disabled = !serviceReady || pendingCount === 0;
            btnConvertText.textContent = pendingCount > 1 ? `Convert ${pendingCount} Files` : 'Convert to PDF';
            
            btnDownloadAll.style.display = successCount > 1 ? '' : 'none';
            btnDownloadAllText.textContent = `Download All (${successCount} PDFs)`;
        }
        
        function renderFileList() {
            fileList.innerHTML = selectedFiles.map((file, idx) => {
                const converted = convertedFiles[file.name];
                let statusIcon = '<i class="fas fa-clock pending"></i>';
                let actionsHtml = `<button class="btn-sm btn-remove" onclick="removeFile(${idx})"><i class="fas fa-times"></i></button>`;
                
                if (converted) {
                    if (converted.success) {
                        statusIcon = '<i class="fas fa-check-circle success"></i>';
                        actionsHtml = `<a href="${converted.download_url}" class="btn-sm btn-download" download><i class="fas fa-download"></i> PDF</a>` + actionsHtml;
                    } else {
                        statusIcon = '<i class="fas fa-exclamation-circle error"></i>';
                    }
                }
                
                return `<div class="file-item">
                    <div class="file-item-icon"><i class="fas fa-file-alt"></i></div>
                    <div class="file-item-info">
                        <div class="file-item-name">${file.name}</div>
                        <div class="file-item-size">${formatSize(file.size)}${converted?.size_pdf ? ' → ' + converted.size_pdf : ''}</div>
                    </div>
                    <div class="file-item-status">${statusIcon}</div>
                    <div class="file-item-actions">${actionsHtml}</div>
                </div>`;
            }).join('');
            updateUI();
        }
        
        function addFiles(files) {
            hideError();
            const allowed = ['doc', 'docx', 'odt', 'rtf', 'txt', 'html', 'xls', 'xlsx', 'ppt', 'pptx'];
            for (const file of files) {
                const ext = file.name.split('.').pop().toLowerCase();
                if (!allowed.includes(ext)) {
                    showError(`Unsupported file: ${file.name}`);
                    continue;
                }
                if (!selectedFiles.find(f => f.name === file.name)) {
                    selectedFiles.push(file);
                }
            }
            renderFileList();
        }
        
        window.removeFile = function(idx) {
            const file = selectedFiles[idx];
            delete convertedFiles[file.name];
            selectedFiles.splice(idx, 1);
            renderFileList();
        };
        
        uploadBox.addEventListener('click', () => fileInput.click());
        fileInput.addEventListener('change', () => { addFiles(fileInput.files); fileInput.value = ''; });
        
        uploadBox.addEventListener('dragover', e => { e.preventDefault(); uploadBox.classList.add('dragover'); });
        uploadBox.addEventListener('dragleave', () => uploadBox.classList.remove('dragover'));
        uploadBox.addEventListener('drop', e => {
            e.preventDefault();
            uploadBox.classList.remove('dragover');
            addFiles(e.dataTransfer.files);
        });
        
        btnDownloadAll.addEventListener('click', () => {
            const successFiles = Object.values(convertedFiles)
                .filter(r => r.success)
                .map(r => r.pdf);
            if (successFiles.length > 0) {
                window.location.href = '?action=download-all&files=' + encodeURIComponent(successFiles.join(','));
            }
        });
        
        btnClear.addEventListener('click', () => {
            selectedFiles = [];
            convertedFiles = {};
            renderFileList();
            hideError();
        });
        
        btnConvert.addEventListener('click', async () => {
            const toConvert = selectedFiles.filter(f => !convertedFiles[f.name]);
            if (toConvert.length === 0) return;
            
            hideError();
            progressOverlay.classList.add('show');
            progressText.textContent = `Converting ${toConvert.length} file(s)...`;
            
            const formData = new FormData();
            toConvert.forEach(f => formData.append('documents[]', f));
            
            try {
                const res = await fetch(location.pathname, {
                    method: 'POST',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await res.json();
                
                if (data.results) {
                    data.results.forEach(r => { convertedFiles[r.name] = r; });
                }
                
                renderFileList();
                
                if (!data.success) {
                    showError(data.error || 'Some conversions failed');
                }
            } catch (e) {
                showError('Network error: ' + e.message);
            }
            
            progressOverlay.classList.remove('show');
        });
    </script>
</body>
</html>
