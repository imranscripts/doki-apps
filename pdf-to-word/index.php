<?php
/**
 * PDF to Word Converter
 * 
 * Converts PDF documents to editable Word format using Gotenberg.
 */

// Bootstrap checks if this app needs to run in custom FPM container
require_once __DIR__ . '/../../includes/app-bootstrap.php';
require_once __DIR__ . '/../../includes/AppContext.php';

$app = new AppContext('pdf-to-word');
$user = $app->requireAuth();
$layout = $app->getLayout();

if (!$app->can(AppCapabilities::EXEC_DOCKER)) {
    die("This app requires Docker execution capability.");
}

/**
 * Convert PDF to Word using Gotenberg
 */
function convertPdfToWord($app, string $inputPath, string $outputPath): array {
    $serviceUrl = $app->getServiceUrl('gotenberg');
    if (!$serviceUrl) {
        return ['success' => false, 'error' => 'Service not available'];
    }
    
    $url = $serviceUrl . '/forms/pdfengines/convert';
    
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => [
            'files' => new CURLFile($inputPath, 'application/pdf', basename($inputPath)),
            'pdfa' => 'PDF/A-3b',
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 180,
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
    
    $outputDir = dirname($outputPath);
    if (!is_dir($outputDir)) {
        mkdir($outputDir, 0755, true);
    }
    
    $bytes = file_put_contents($outputPath, $response);
    return $bytes ? ['success' => true, 'size' => $bytes] : ['success' => false, 'error' => 'Failed to save file'];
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

// Handle status check
if (isset($_GET['action']) && $_GET['action'] === 'status') {
    header('Content-Type: application/json');
    
    $health = $app->checkServiceHealth('gotenberg');
    if ($health['healthy']) {
        echo json_encode(['running' => true]);
        exit;
    }
    
    $result = $app->ensureServiceRunning('gotenberg');
    echo json_encode(['running' => $result['success'], 'starting' => !$result['success'], 'error' => $result['error'] ?? null]);
    exit;
}

// Handle download all (ZIP)
if (isset($_GET['action']) && $_GET['action'] === 'download-all' && !empty($_GET['files'])) {
    $files = explode(',', $_GET['files']);
    $wordsDir = $app->getStoragePath() . '/words';
    
    $zipName = 'converted-docs-' . date('Y-m-d-His') . '.zip';
    $zipPath = sys_get_temp_dir() . '/' . $zipName;
    
    $validFiles = [];
    foreach ($files as $file) {
        $file = basename($file);
        if (file_exists($wordsDir . '/' . $file)) {
            $validFiles[] = $file;
        }
    }
    
    if (empty($validFiles)) {
        http_response_code(404);
        die('No valid files found');
    }
    
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        http_response_code(500);
        die('Failed to create ZIP file');
    }
    
    foreach ($validFiles as $file) {
        $zip->addFile($wordsDir . '/' . $file, $file);
    }
    $zip->close();
    
    $app->audit('docs_downloaded_bulk', null, count($validFiles) . ' documents downloaded as ZIP');
    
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
    $wordsDir = $app->getStoragePath() . '/words';
    
    if (!is_dir($uploadsDir)) mkdir($uploadsDir, 0755, true);
    if (!is_dir($wordsDir)) mkdir($wordsDir, 0755, true);
    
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
        if ($ext !== 'pdf') {
            $results[] = ['name' => $name, 'success' => false, 'error' => 'Only PDF files are supported'];
            continue;
        }
        
        $timestamp = date('Y-m-d_H-i-s');
        $safeName = substr(preg_replace('/[^a-zA-Z0-9._-]/', '_', pathinfo($name, PATHINFO_FILENAME)), 0, 80);
        $uploadPath = "{$uploadsDir}/{$safeName}_{$timestamp}.pdf";
        $wordPath = "{$wordsDir}/{$safeName}_{$timestamp}.docx";
        
        if (!move_uploaded_file($tmpName, $uploadPath)) {
            $results[] = ['name' => $name, 'success' => false, 'error' => 'Failed to save file'];
            continue;
        }
        
        $result = convertPdfToWord($app, $uploadPath, $wordPath);
        
        if ($result['success']) {
            $wordSize = filesize($wordPath);
            
            saveToHistory($app, [
                'original_name' => $name,
                'original_file' => basename($uploadPath),
                'word_file' => basename($wordPath),
                'timestamp' => date('c'),
                'size_original' => $size,
                'size_word' => $wordSize,
            ]);
            
            $app->audit('pdf_converted', $name, "Converted to Word");
            
            $results[] = [
                'name' => $name,
                'success' => true,
                'word' => basename($wordPath),
                'download_url' => 'download.php?file=' . urlencode(basename($wordPath)),
                'size_original' => $app->formatSize($size),
                'size_word' => $app->formatSize($wordSize),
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
    <?php $layout->renderHead('PDF to Word - Convert'); ?>
    <style>
        .converter { max-width: 800px; margin: 0 auto; }
        .service-status { display: flex; align-items: center; gap: 8px; padding: 12px 16px; background: var(--bg-secondary); border-radius: 8px; margin-bottom: 24px; font-size: 14px; }
        .status-dot { width: 10px; height: 10px; border-radius: 50%; background: #6b7280; }
        .status-dot.ready { background: #22c55e; box-shadow: 0 0 8px rgba(34, 197, 94, 0.5); }
        .status-dot.starting { background: #f59e0b; animation: pulse 1s infinite; }
        @keyframes pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.5; } }
        .upload-box { border: 2px dashed var(--border-color); border-radius: 16px; padding: 48px 32px; text-align: center; background: var(--bg-secondary); transition: all 0.3s; cursor: pointer; }
        .upload-box:hover { border-color: var(--accent-primary); background: var(--bg-tertiary); }
        .upload-box.dragover { border-color: #2563eb; background: rgba(37, 99, 235, 0.05); border-style: solid; }
        .upload-icon { font-size: 48px; color: #2563eb; margin-bottom: 16px; }
        .upload-text { font-size: 18px; font-weight: 500; margin-bottom: 8px; }
        .upload-hint { font-size: 14px; color: var(--text-muted); }
        .file-input { display: none; }
        .file-list { margin: 20px 0; display: flex; flex-direction: column; gap: 8px; }
        .file-item { display: flex; align-items: center; gap: 12px; padding: 12px 16px; background: var(--bg-secondary); border-radius: 10px; border: 1px solid var(--border-color); }
        .file-item-icon { font-size: 24px; color: #dc2626; }
        .file-item-info { flex: 1; min-width: 0; }
        .file-item-name { font-weight: 500; word-break: break-word; }
        .file-item-size { font-size: 13px; color: var(--text-muted); }
        .file-item-status { font-size: 20px; }
        .file-item-status.success { color: #22c55e; }
        .file-item-status.error { color: #ef4444; }
        .file-item-status.pending { color: var(--text-muted); }
        .file-item .btn-sm { padding: 6px 12px; font-size: 13px; border-radius: 6px; border: none; cursor: pointer; text-decoration: none; }
        .btn-download { background: #2563eb; color: white; }
        .btn-download:hover { background: #1d4ed8; }
        .btn-remove { background: var(--bg-tertiary); color: var(--text-secondary); }
        .btn-remove:hover { background: rgba(239, 68, 68, 0.1); color: #ef4444; }
        .actions { text-align: center; margin: 24px 0; }
        .btn-convert { display: inline-flex; align-items: center; gap: 10px; padding: 14px 40px; font-size: 16px; font-weight: 600; color: white; background: linear-gradient(135deg, #2563eb, #1d4ed8); border: none; border-radius: 10px; cursor: pointer; transition: all 0.2s; }
        .btn-convert:hover:not(:disabled) { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(37, 99, 235, 0.4); }
        .btn-convert:disabled { opacity: 0.5; cursor: not-allowed; }
        .btn-clear { display: inline-flex; align-items: center; gap: 8px; padding: 10px 20px; font-size: 14px; color: var(--text-secondary); background: var(--bg-secondary); border: 1px solid var(--border-color); border-radius: 8px; cursor: pointer; margin-left: 12px; }
        .btn-clear:hover { background: var(--bg-tertiary); }
        .progress-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.6); z-index: 1000; align-items: center; justify-content: center; }
        .progress-overlay.show { display: flex; }
        .progress-card { background: var(--bg-primary); padding: 40px; border-radius: 16px; text-align: center; min-width: 300px; }
        .spinner { width: 48px; height: 48px; border: 4px solid var(--border-color); border-top-color: #2563eb; border-radius: 50%; animation: spin 1s linear infinite; margin: 0 auto 16px; }
        @keyframes spin { to { transform: rotate(360deg); } }
        .info-banner { padding: 16px 20px; background: rgba(59, 130, 246, 0.1); border: 1px solid rgba(59, 130, 246, 0.3); border-radius: 12px; color: #2563eb; margin-bottom: 24px; }
        .info-banner strong { display: block; margin-bottom: 8px; font-size: 15px; }
        .error-banner { display: none; padding: 12px 16px; background: rgba(239, 68, 68, 0.1); border: 1px solid rgba(239, 68, 68, 0.3); border-radius: 8px; color: #ef4444; margin: 16px 0; }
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
                    
                    <div class="info-banner">
                        <strong><i class="fas fa-info-circle"></i> About PDF to Word Conversion</strong>
                        Converts PDF documents to editable Word format. Best results with text-based PDFs. 
                        Scanned PDFs or PDFs with complex layouts may require additional formatting.
                    </div>
                    
                    <div class="upload-box" id="uploadBox">
                        <div class="upload-icon"><i class="fas fa-file-pdf"></i></div>
                        <div class="upload-text">Drop your PDF files here</div>
                        <div class="upload-hint">or click to browse (multiple files supported)</div>
                        <input type="file" id="fileInput" class="file-input" accept=".pdf" multiple>
                    </div>
                    
                    <div class="error-banner" id="errorBanner"></div>
                    <div class="file-list" id="fileList"></div>
                    
                    <div class="actions" id="actions" style="display: none;">
                        <button type="button" class="btn-convert" id="btnConvert" disabled>
                            <i class="fas fa-magic"></i>
                            <span id="btnConvertText">Convert to Word</span>
                        </button>
                        <button type="button" class="btn-convert" id="btnDownloadAll" style="display: none;">
                            <i class="fas fa-download"></i>
                            <span id="btnDownloadAllText">Download All</span>
                        </button>
                        <button type="button" class="btn-clear" id="btnClear">
                            <i class="fas fa-times"></i> Clear All
                        </button>
                    </div>
                </div>
            </div>
        </main>
    </div>
    
    <div class="progress-overlay" id="progressOverlay">
        <div class="progress-card">
            <div class="spinner"></div>
            <div id="progressText">Converting PDFs...</div>
        </div>
    </div>

    <!-- SCRIPT TAG STARTS HERE -->
    <script>
        console.log('=== SCRIPT STARTING ===');
        const uploadBox = document.getElementById('uploadBox');
        console.log('uploadBox:', uploadBox);
        const fileInput = document.getElementById('fileInput');
        const fileList = document.getElementById('fileList');
        const actions = document.getElementById('actions');
        const btnConvert = document.getElementById('btnConvert');
        const btnConvertText = document.getElementById('btnConvertText');
        const btnDownloadAll = document.getElementById('btnDownloadAll');
        const btnDownloadAllText = document.getElementById('btnDownloadAllText');
        const btnClear = document.getElementById('btnClear');
        const progressOverlay = document.getElementById('progressOverlay');
        const errorBanner = document.getElementById('errorBanner');
        const statusDot = document.getElementById('statusDot');
        const statusText = document.getElementById('statusText');
        console.log('statusDot:', statusDot, 'statusText:', statusText);
        
        let selectedFiles = [];
        let serviceReady = false;
        let convertedFiles = {};
        
        console.log('About to define checkService function');
        async function checkService() {
            console.log('checkService called');
            statusText.textContent = 'Fetching status...';
            console.log('Status text set to: Fetching status...');
            console.log('About to fetch ?action=status');
            const res = await fetch('?action=status');
            console.log('Fetch completed, status:', res.status, 'ok:', res.ok);
            statusText.textContent = 'Got response: ' + res.status;
            console.log('Status text set to: Got response: ' + res.status);
            console.log('About to get response text');
            const text = await res.text();
            console.log('Response text length:', text.length, 'first 200 chars:', text.substring(0, 200));
            statusText.textContent = 'Response: ' + text.substring(0, 100);
            console.log('Status text set to response preview');
            console.log('About to parse JSON');
            const data = JSON.parse(text);
            console.log('JSON parsed, data:', data);
            if (data.running) {
                console.log('Service is running');
                statusDot.className = 'status-dot ready';
                statusText.textContent = 'Service ready';
                serviceReady = true;
                updateUI();
            } else {
                console.log('Service not running, error:', data.error);
                statusDot.className = 'status-dot starting';
                statusText.textContent = data.error || 'Starting service...';
                setTimeout(checkService, 2000);
            }
        }
        console.log('About to call checkService()');
        checkService();
        console.log('checkService() called');
        
        function formatSize(bytes) {
            if (bytes === 0) return '0 B';
            const k = 1024, sizes = ['B', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return Math.round(bytes / Math.pow(k, i) * 100) / 100 + ' ' + sizes[i];
        }
        
        function updateUI() {
            const pendingCount = selectedFiles.filter(f => !convertedFiles[f.name]).length;
            const successCount = Object.values(convertedFiles).filter(r => r.success).length;
            actions.style.display = selectedFiles.length > 0 ? '' : 'none';
            btnConvert.disabled = !serviceReady || pendingCount === 0;
            btnConvertText.textContent = pendingCount > 1 ? `Convert ${pendingCount} Files` : 'Convert to Word';
            btnDownloadAll.style.display = successCount > 1 ? '' : 'none';
            btnDownloadAllText.textContent = `Download All (${successCount})`;
        }
        
        function renderFileList() {
            fileList.innerHTML = selectedFiles.map((file, idx) => {
                const converted = convertedFiles[file.name];
                let statusIcon = '<i class="fas fa-clock pending"></i>';
                let actionsHtml = `<button class="btn-sm btn-remove" onclick="removeFile(${idx})"><i class="fas fa-times"></i></button>`;
                if (converted?.success) {
                    statusIcon = '<i class="fas fa-check-circle success"></i>';
                    actionsHtml = `<a href="${converted.download_url}" class="btn-sm btn-download" download><i class="fas fa-download"></i> Word</a>` + actionsHtml;
                } else if (converted) {
                    statusIcon = '<i class="fas fa-exclamation-circle error"></i>';
                }
                return `<div class="file-item">
                    <div class="file-item-icon"><i class="fas fa-file-pdf"></i></div>
                    <div class="file-item-info">
                        <div class="file-item-name">${file.name}</div>
                        <div class="file-item-size">${formatSize(file.size)}${converted?.size_word ? ' → ' + converted.size_word : ''}</div>
                    </div>
                    <div class="file-item-status">${statusIcon}</div>
                    <div class="file-item-actions">${actionsHtml}</div>
                </div>`;
            }).join('');
            updateUI();
        }
        
        function addFiles(files) {
            errorBanner.classList.remove('show');
            for (const file of files) {
                if (file.type !== 'application/pdf') {
                    errorBanner.textContent = 'Only PDF files are supported';
                    errorBanner.classList.add('show');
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
        uploadBox.addEventListener('drop', e => { e.preventDefault(); uploadBox.classList.remove('dragover'); addFiles(e.dataTransfer.files); });
        
        btnDownloadAll.addEventListener('click', () => {
            const successFiles = Object.values(convertedFiles).filter(r => r.success).map(r => r.word);
            if (successFiles.length > 0) {
                window.location.href = '?action=download-all&files=' + encodeURIComponent(successFiles.join(','));
            }
        });
        
        btnClear.addEventListener('click', () => {
            selectedFiles = [];
            convertedFiles = {};
            renderFileList();
        });
        
        btnConvert.addEventListener('click', async () => {
            const toConvert = selectedFiles.filter(f => !convertedFiles[f.name]);
            if (toConvert.length === 0) return;
            
            progressOverlay.classList.add('show');
            const formData = new FormData();
            toConvert.forEach(f => formData.append('documents[]', f));
            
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
            progressOverlay.classList.remove('show');
        });
    </script>
</body>
</html>
