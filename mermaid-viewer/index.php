<?php
/**
 * Mermaid Viewer App - Main Page
 * 
 * Displays and renders Mermaid diagrams from uploaded files or direct input.
 */

require_once __DIR__ . '/../../includes/AppContext.php';

$app = new AppContext('mermaid-viewer');
$user = $app->requireAuth();
$layout = $app->getLayout();

// Get diagram source from uploaded state, gallery, or direct input
$diagramSource = '';
$diagramTitle = 'Mermaid Diagram';
$error = null;
$uploadError = null;
$stateId = $_GET['state'] ?? '';
$mode = $_POST['mode'] ?? ($_GET['mode'] ?? 'view'); // 'view' or 'edit'
$selectedDiagramIndex = isset($_POST['diagram_index']) ? (int) $_POST['diagram_index'] : (isset($_GET['diagram_index']) ? (int) $_GET['diagram_index'] : 0);
$diagramCount = 0;
$diagramOptions = [];
$isStateDiagram = false;
$stateOrigin = '';

// Handle uploaded markdown or Mermaid files
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_file']) && isset($_FILES['diagram_file'])) {
    if ($_FILES['diagram_file']['error'] === UPLOAD_ERR_OK) {
        $fileSize = (int) ($_FILES['diagram_file']['size'] ?? 0);
        $maxSize = 2 * 1024 * 1024; // 2MB
        $originalName = basename($_FILES['diagram_file']['name'] ?? 'uploaded-diagram.md');
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowedExtensions = ['md', 'markdown', 'mmd', 'mermaid', 'txt'];

        if ($fileSize > $maxSize) {
            $uploadError = 'File size exceeds the 2MB limit.';
        } elseif (!in_array($extension, $allowedExtensions, true)) {
            $uploadError = 'Unsupported file type. Upload a .md, .markdown, .mmd, .mermaid, or .txt file.';
        } else {
            $uploadedContent = file_get_contents($_FILES['diagram_file']['tmp_name']);
            if ($uploadedContent === false || trim($uploadedContent) === '') {
                $uploadError = 'Uploaded file is empty or could not be read.';
            } else {
                $savedStateId = saveSourceState($app, [
                    'origin' => 'upload',
                    'name' => $originalName,
                    'title' => pathinfo($originalName, PATHINFO_FILENAME) ?: 'Uploaded Diagram',
                    'content' => $uploadedContent,
                ]);

                if ($savedStateId !== null) {
                    $app->audit('mermaid_upload', $originalName, 'Uploaded Mermaid source');
                    header('Location: ' . buildIndexUrl(['state' => $savedStateId]));
                    exit;
                }

                $uploadError = 'Uploaded file could not be saved.';
            }
        }
    } else {
        $uploadError = describeUploadError((int) $_FILES['diagram_file']['error']);
    }
}

// Handle pasted markdown with Mermaid code fences by saving it as a reusable state
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['diagram']) && trim($_POST['diagram']) !== '' && !isset($_POST['upload_file'])) {
    $postedDiagram = $_POST['diagram'];
    $postedTitle = trim($_POST['title'] ?? '') ?: 'Custom Diagram';
    $embeddedDiagrams = extractMermaidDiagrams($postedDiagram);

    if (!empty($embeddedDiagrams)) {
        $savedStateId = saveSourceState($app, [
            'origin' => 'paste',
            'name' => $postedTitle,
            'title' => $postedTitle,
            'content' => $postedDiagram,
        ]);

        if ($savedStateId !== null) {
            $redirectParams = ['state' => $savedStateId];
            if ($mode === 'edit') {
                $redirectParams['mode'] = 'edit';
            }
            header('Location: ' . buildIndexUrl($redirectParams));
            exit;
        }

        $error = 'Pasted Mermaid content could not be saved.';
    }
}

// Handle direct diagram input from gallery or POST
if ($stateId !== '') {
    $sourceState = loadSourceState($app, $stateId);

    if ($sourceState !== null) {
        $stateOrigin = $sourceState['origin'] ?? '';
        $selection = prepareDiagramSelection(
            $sourceState['content'] ?? '',
            $sourceState['title'] ?? ($sourceState['name'] ?? 'Saved Diagram'),
            $selectedDiagramIndex,
            true
        );

        if ($selection['diagram_count'] > 0) {
            $diagramSource = $selection['diagram_source'];
            $diagramTitle = $selection['diagram_title'];
            $diagramCount = $selection['diagram_count'];
            $diagramOptions = $selection['diagram_options'];
            $selectedDiagramIndex = $selection['selected_index'];
            $isStateDiagram = true;
        } else {
            $error = 'No Mermaid content found in the saved input.';
        }
    } else {
        $error = 'Saved Mermaid input not found.';
    }
} elseif (isset($_POST['diagram']) && !empty($_POST['diagram'])) {
    $diagramSource = $_POST['diagram'];
    $diagramTitle = $_POST['title'] ?? 'Diagram from Gallery';
} elseif (isset($_GET['diagram']) && !empty($_GET['diagram'])) {
    $diagramSource = urldecode($_GET['diagram']);
    $diagramTitle = $_GET['title'] ?? 'Diagram from Gallery';
}

// Clean and validate diagram source
if ($diagramSource && !$error) {
    $diagramSource = cleanMermaidCode($diagramSource);
    
    // Basic validation - check if it looks like Mermaid code
    if (empty(trim($diagramSource))) {
        $error = 'Diagram code is empty after cleaning';
        $diagramSource = '';
    } else {
        // Save to history
        $app->audit('mermaid_view', $diagramTitle, 'Viewed diagram');
        saveToHistory($app, $diagramTitle, $diagramSource);
    }
}

/**
 * Extract Mermaid diagram blocks from markdown content
 */
function extractMermaidDiagrams($content) {
    $diagrams = [];
    $patterns = [
        '/```\s*mermaid\s*\n((?:[^`]|`(?!``))*?)\n```/s',
        '/```\s*mermaid\s*((?:[^`]|`(?!``))*?)\n```/s',
    ];

    foreach ($patterns as $pattern) {
        if (preg_match_all($pattern, $content, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $cleaned = cleanMermaidCode($match[1] ?? '');
                if ($cleaned !== '') {
                    $diagrams[] = $cleaned;
                }
            }
        }

        if (!empty($diagrams)) {
            break;
        }
    }

    return $diagrams;
}

function prepareDiagramSelection($content, $baseTitle, $selectedIndex = 0, $allowRawFallback = false) {
    $diagrams = extractMermaidDiagrams($content);

    if (empty($diagrams) && $allowRawFallback) {
        $rawDiagram = cleanMermaidCode($content);
        if ($rawDiagram !== '' && looksLikeMermaidDiagram($rawDiagram)) {
            $diagrams = [$rawDiagram];
        }
    }

    if (empty($diagrams)) {
        return [
            'diagram_source' => '',
            'diagram_count' => 0,
            'diagram_options' => [],
            'selected_index' => 0,
            'diagram_title' => $baseTitle,
        ];
    }

    $selectedIndex = max(0, min($selectedIndex, count($diagrams) - 1));
    $diagramTitle = $baseTitle;
    if (count($diagrams) > 1) {
        $diagramTitle .= ' (Diagram ' . ($selectedIndex + 1) . ' of ' . count($diagrams) . ')';
    }

    $diagramOptions = [];
    foreach ($diagrams as $index => $diagram) {
        $diagramOptions[] = [
            'index' => $index,
            'label' => summarizeDiagram($diagram, $index),
        ];
    }

    return [
        'diagram_source' => $diagrams[$selectedIndex],
        'diagram_count' => count($diagrams),
        'diagram_options' => $diagramOptions,
        'selected_index' => $selectedIndex,
        'diagram_title' => $diagramTitle,
    ];
}

function looksLikeMermaidDiagram($code) {
    $firstLine = trim(explode("\n", trim($code))[0] ?? '');
    $validTypes = ['graph', 'flowchart', 'sequenceDiagram', 'classDiagram', 'stateDiagram', 'erDiagram', 'gantt', 'pie', 'gitgraph', 'journey', 'requirement'];

    foreach ($validTypes as $type) {
        if (stripos($firstLine, $type) === 0) {
            return true;
        }
    }

    return false;
}

/**
 * Clean Mermaid diagram code - remove invalid characters and fix common issues
 */
function cleanMermaidCode($code) {
    // Remove any markdown formatting that might have leaked in
    $code = preg_replace('/^```\s*mermaid\s*$/mi', '', $code);
    $code = preg_replace('/^```\s*$/m', '', $code);
    
    // Remove trailing closing code fence if present
    $code = preg_replace('/\n```\s*$/', '', $code);
    
    // Normalize line endings
    $code = str_replace(["\r\n", "\r"], "\n", $code);
    
    // Remove any lines that are clearly not Mermaid syntax
    // But be careful - we want to preserve valid Mermaid code
    $lines = explode("\n", $code);
    $cleaned = [];

    foreach ($lines as $line) {
        $trimmed = trim($line);
        
        // Skip empty lines (but preserve them for formatting)
        if (empty($trimmed)) {
            $cleaned[] = $line;
            continue;
        }
        
        // Check if this looks like a stray markdown line that got included
        // Skip lines that are clearly markdown headers, list items, etc. that aren't part of Mermaid
        if (preg_match('/^#{1,6}\s+/', $trimmed) && !preg_match('/^\s*[A-Za-z]/', $trimmed)) {
            // This is a markdown header that shouldn't be in the diagram
            continue;
        }
        
        // Skip lines that are markdown list items (but not Mermaid syntax)
        if (preg_match('/^[-*+]\s+/', $trimmed) && !preg_match('/^\s*[A-Za-z0-9_\[\]{}()|-><:;,\s"\'\/]+$/', $trimmed)) {
            // Might be a stray markdown list item
            // But be conservative - only skip if it's clearly not Mermaid
            if (!preg_match('/[A-Za-z0-9_\[\]{}()|-><:;,\s"\'\/]/', $trimmed)) {
                continue;
            }
        }
        
        $cleaned[] = $line;
    }
    
    $result = implode("\n", $cleaned);
    
    // Final cleanup - remove any remaining markdown artifacts
    $result = trim($result);
    
    return $result;
}

function summarizeDiagram($code, $index) {
    $firstLine = trim(explode("\n", trim($code))[0] ?? '');
    $summary = preg_replace('/\s+/', ' ', $firstLine);

    if ($summary === '') {
        $summary = 'Untitled diagram';
    }

    if (strlen($summary) > 48) {
        $summary = substr($summary, 0, 45) . '...';
    }

    return 'Diagram ' . ($index + 1) . ': ' . $summary;
}

function buildSourceStateFilename($stateId) {
    return 'source_state_' . $stateId . '.json';
}

function saveSourceState($app, $payload) {
    try {
        $stateId = bin2hex(random_bytes(8));
        $payload['created_at'] = date('c');
        $encodedPayload = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($encodedPayload === false) {
            return null;
        }

        $app->writeFile(buildSourceStateFilename($stateId), $encodedPayload);
        return $stateId;
    } catch (Throwable $e) {
        error_log('Mermaid Viewer: Failed to save source state: ' . $e->getMessage());
        return null;
    }
}

function loadSourceState($app, $stateId) {
    if (!preg_match('/^[a-f0-9]{16}$/', $stateId)) {
        return null;
    }

    $content = $app->readFile(buildSourceStateFilename($stateId));
    if (!$content) {
        return null;
    }

    $decoded = json_decode($content, true);
    return is_array($decoded) ? $decoded : null;
}

function describeUploadError($errorCode) {
    switch ($errorCode) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'Uploaded file is too large.';
        case UPLOAD_ERR_PARTIAL:
            return 'Uploaded file was only partially received.';
        case UPLOAD_ERR_NO_FILE:
            return 'No file was selected for upload.';
        case UPLOAD_ERR_NO_TMP_DIR:
            return 'Upload failed because the temporary folder is missing.';
        case UPLOAD_ERR_CANT_WRITE:
            return 'Upload failed while writing the file to disk.';
        case UPLOAD_ERR_EXTENSION:
            return 'Upload was stopped by a server extension.';
        default:
            return 'Unexpected file upload error.';
    }
}

function buildIndexUrl($params = []) {
    $query = http_build_query(array_filter($params, static function ($value) {
        return $value !== null && $value !== '';
    }));

    return $query === '' ? 'index.php' : '?' . $query;
}

function saveToHistory($app, $title, $diagram) {
    $historyFile = 'history.json';
    $history = [];
    
    $content = $app->readFile($historyFile);
    if ($content) {
        $history = json_decode($content, true) ?: [];
    }
    
    // Add to beginning, keep last 50
    array_unshift($history, [
        'title' => $title,
        'diagram' => $diagram,
        'timestamp' => date('c')
    ]);
    $history = array_slice($history, 0, 50);
    
    $app->writeFile($historyFile, json_encode($history, JSON_PRETTY_PRINT));
}
$editModeUrl = null;
$returnToFileUrl = null;
$sourceNavigationParams = [];
$switcherSourceLabel = 'this source';

if ($isStateDiagram) {
    $sourceNavigationParams = [
        'state' => $stateId,
        'diagram_index' => $selectedDiagramIndex,
    ];
    $switcherSourceLabel = $stateOrigin === 'upload' ? 'this uploaded file' : 'this pasted content';
    $editModeUrl = buildIndexUrl([
        'state' => $stateId,
        'diagram_index' => $selectedDiagramIndex,
        'mode' => 'edit',
    ]);
    $returnToFileUrl = buildIndexUrl([
        'state' => $stateId,
        'diagram_index' => $selectedDiagramIndex,
        'mode' => 'view',
    ]);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php $layout->renderHead('Mermaid Viewer'); ?>
    <script src="https://cdn.jsdelivr.net/npm/mermaid@10/dist/mermaid.min.js" 
            onload="window.mermaidLoaded = true" 
            onerror="console.error('Failed to load Mermaid.js')"></script>
    <style>
        .viewer-container {
            max-width: 1400px;
            margin: 0 auto;
        }

        .viewer-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            gap: 16px;
            flex-wrap: wrap;
        }

        .viewer-title {
            font-size: 24px;
            font-weight: 600;
            color: var(--text-primary);
            margin: 0;
        }

        .viewer-actions {
            display: flex;
            gap: 12px;
        }

        .viewer-actions form {
            margin: 0;
        }

        .btn {
            padding: 10px 20px;
            background: var(--accent-primary);
            color: white;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }

        .btn:hover {
            background: var(--accent-primary-dark);
            transform: translateY(-1px);
        }

        .btn-secondary {
            background: var(--bg-tertiary);
            color: var(--text-primary);
            border: 1px solid var(--border-color);
        }

        .btn-secondary:hover {
            background: var(--bg-secondary);
        }

        .viewer-content {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
            margin-bottom: 24px;
        }

        .diagram-switcher {
            background: var(--bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 18px 20px;
            margin-bottom: 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }

        .diagram-switcher-summary {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .diagram-switcher-title {
            font-size: 15px;
            font-weight: 600;
            color: var(--text-primary);
        }

        .diagram-switcher-subtitle {
            font-size: 13px;
            color: var(--text-muted);
        }

        .diagram-switcher-controls {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .diagram-switcher-form {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 0;
        }

        .diagram-switcher-select {
            min-width: 280px;
            padding: 10px 12px;
            background: var(--bg-primary);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            color: var(--text-primary);
            font-size: 14px;
        }

        .diagram-switcher-select:focus {
            outline: none;
            border-color: var(--accent-primary);
        }

        @media (max-width: 1024px) {
            .viewer-content {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .diagram-switcher-form,
            .diagram-switcher-controls {
                width: 100%;
            }

            .diagram-switcher-select {
                flex: 1;
                min-width: 0;
            }
        }

        .code-panel, .diagram-panel {
            background: var(--bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 24px;
        }

        .panel-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 16px;
        }

        .panel-title {
            font-size: 16px;
            font-weight: 600;
            color: var(--text-primary);
            margin: 0;
        }

        .code-editor {
            width: 100%;
            min-height: 500px;
            font-family: 'Monaco', 'Menlo', 'Ubuntu Mono', monospace;
            font-size: 14px;
            background: var(--bg-primary);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 16px;
            color: var(--text-primary);
            resize: vertical;
            line-height: 1.6;
        }

        .code-editor:focus {
            outline: none;
            border-color: var(--accent-primary);
        }

        .diagram-container {
            min-height: 500px;
            background: white;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: auto;
        }

        .diagram-container svg {
            max-width: 100%;
            height: auto;
        }

        .file-selector {
            background: var(--bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 24px;
        }

        .file-selector h3 {
            margin: 0 0 16px 0;
            font-size: 18px;
            color: var(--text-primary);
        }

        .error-message {
            padding: 16px 20px;
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.3);
            border-radius: 8px;
            color: #ef4444;
            margin-bottom: 24px;
        }

        .form-group {
            margin-bottom: 16px;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: var(--text-primary);
        }

        .form-input {
            width: 100%;
            padding: 12px 16px;
            background: var(--bg-primary);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            color: var(--text-primary);
            font-size: 14px;
        }

        .form-input:focus {
            outline: none;
            border-color: var(--accent-primary);
        }

        .upload-form {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .upload-row {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .upload-row .form-input[type="file"] {
            flex: 1;
            min-width: 240px;
            padding: 10px 12px;
        }

        .form-hint {
            margin: 0;
            font-size: 13px;
            color: var(--text-muted);
            line-height: 1.5;
        }

        .btn-disabled {
            opacity: 0.45;
            pointer-events: none;
            transform: none;
        }

        .loading {
            text-align: center;
            padding: 40px;
            color: var(--text-muted);
        }

        .loading i {
            font-size: 32px;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <div class="app-container">
        <?php $layout->renderSidebar(); ?>

        <main class="main-content">
            <div class="content-area">
                <?php $app->renderAppHeader(); ?>

                <div class="viewer-container">
                    <div class="viewer-header">
                        <h1 class="viewer-title"><?= htmlspecialchars($diagramTitle) ?></h1>
                        <div class="viewer-actions">
                            <?php if (!empty($diagramSource) && $mode !== 'edit'): ?>
                            <?php if ($isStateDiagram && $editModeUrl): ?>
                            <a href="<?= htmlspecialchars($editModeUrl) ?>" class="btn btn-secondary">
                                <i class="fas fa-edit"></i>
                                Edit Mode
                            </a>
                            <?php else: ?>
                            <form method="POST">
                                <input type="hidden" name="mode" value="edit">
                                <input type="hidden" name="title" value="<?= htmlspecialchars($diagramTitle) ?>">
                                <input type="hidden" name="diagram" value="<?= htmlspecialchars($diagramSource) ?>">
                                <button type="submit" class="btn btn-secondary">
                                    <i class="fas fa-edit"></i>
                                    Edit Mode
                                </button>
                            </form>
                            <?php endif; ?>
                            <?php endif; ?>
                            <a href="gallery.php" class="btn btn-secondary">
                                <i class="fas fa-images"></i>
                                Gallery
                            </a>
                        </div>
                    </div>

                    <?php if ($error): ?>
                    <div class="error-message">
                        <i class="fas fa-exclamation-circle"></i>
                        <?= htmlspecialchars($error) ?>
                    </div>
                    <?php endif; ?>

                    <?php if ($uploadError): ?>
                    <div class="error-message">
                        <i class="fas fa-exclamation-circle"></i>
                        <?= htmlspecialchars($uploadError) ?>
                    </div>
                    <?php endif; ?>

                    <?php if (empty($diagramSource) && !$error): ?>
                    <div class="file-selector">
                        <h3><i class="fas fa-upload"></i> Upload a Mermaid File</h3>
                        <form method="POST" enctype="multipart/form-data" class="upload-form">
                            <div class="upload-row">
                                <input
                                    type="file"
                                    name="diagram_file"
                                    class="form-input"
                                    accept=".md,.markdown,.mmd,.mermaid,.txt,text/markdown,text/plain"
                                    required
                                >
                                <button type="submit" name="upload_file" value="1" class="btn">
                                    <i class="fas fa-upload"></i>
                                    Upload and View
                                </button>
                            </div>
                            <p class="form-hint">
                                Upload markdown with one or more <code>```mermaid</code> blocks, or a raw Mermaid file such as <code>.mmd</code>.
                            </p>
                        </form>
                    </div>

                    <!-- Direct Input Form -->
                    <div class="file-selector">
                        <h3><i class="fas fa-code"></i> Paste Mermaid Code or Markdown</h3>
                        <form method="POST">
                            <div class="form-group">
                                <label class="form-label">Diagram Title</label>
                                <input type="text" name="title" class="form-input" placeholder="My Diagram" value="Custom Diagram">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Mermaid Code or Markdown</label>
                                <textarea name="diagram" class="code-editor" rows="15" placeholder="graph TD
    A[Start] --> B{Decision}
    B -->|Yes| C[Action 1]
    B -->|No| D[Action 2]"></textarea>
                            </div>
                            <p class="form-hint">
                                Paste a single Mermaid diagram, or paste markdown containing multiple <code>```mermaid</code> blocks to get the diagram switcher in paste mode.
                            </p>
                            <button type="submit" class="btn">
                                <i class="fas fa-play"></i>
                                Render Diagram
                            </button>
                        </form>
                    </div>
                    <?php else: ?>
                    <!-- Viewer/Editor -->
                    <?php if ($isStateDiagram && $diagramCount > 1 && $mode !== 'edit'): ?>
                    <div class="diagram-switcher">
                        <div class="diagram-switcher-summary">
                            <div class="diagram-switcher-title">
                                Viewing diagram <?= $selectedDiagramIndex + 1 ?> of <?= $diagramCount ?>
                            </div>
                            <div class="diagram-switcher-subtitle">
                                Switch between Mermaid blocks from <?= htmlspecialchars($switcherSourceLabel) ?>.
                            </div>
                        </div>
                        <div class="diagram-switcher-controls">
                            <?php if ($selectedDiagramIndex > 0): ?>
                            <a href="<?= htmlspecialchars(buildIndexUrl(array_merge($sourceNavigationParams, ['diagram_index' => $selectedDiagramIndex - 1]))) ?>" class="btn btn-secondary">
                                <i class="fas fa-arrow-left"></i>
                                Previous
                            </a>
                            <?php else: ?>
                            <span class="btn btn-secondary btn-disabled">
                                <i class="fas fa-arrow-left"></i>
                                Previous
                            </span>
                            <?php endif; ?>

                            <form method="GET" class="diagram-switcher-form">
                                <?php if ($isStateDiagram): ?>
                                <input type="hidden" name="state" value="<?= htmlspecialchars($stateId) ?>">
                                <?php endif; ?>
                                <label for="diagramIndex" class="diagram-switcher-subtitle">Diagram</label>
                                <select id="diagramIndex" name="diagram_index" class="diagram-switcher-select" onchange="this.form.submit()">
                                    <?php foreach ($diagramOptions as $option): ?>
                                    <option value="<?= (int) $option['index'] ?>" <?= $option['index'] === $selectedDiagramIndex ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($option['label']) ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </form>

                            <?php if ($selectedDiagramIndex < $diagramCount - 1): ?>
                            <a href="<?= htmlspecialchars(buildIndexUrl(array_merge($sourceNavigationParams, ['diagram_index' => $selectedDiagramIndex + 1]))) ?>" class="btn btn-secondary">
                                Next
                                <i class="fas fa-arrow-right"></i>
                            </a>
                            <?php else: ?>
                            <span class="btn btn-secondary btn-disabled">
                                Next
                                <i class="fas fa-arrow-right"></i>
                            </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="viewer-content">
                        <div class="code-panel">
                            <div class="panel-header">
                                <h3 class="panel-title"><i class="fas fa-code"></i> Diagram Source</h3>
                                <div style="display: flex; gap: 8px;">
                                    <a href="index.php" class="btn btn-secondary" style="padding: 6px 12px; font-size: 12px;">
                                        <i class="fas fa-plus"></i> New Input
                                    </a>
                                    <button onclick="copyCode()" class="btn btn-secondary" style="padding: 6px 12px; font-size: 12px;">
                                        <i class="fas fa-copy"></i> Copy
                                    </button>
                                </div>
                            </div>
                            <?php if ($mode === 'edit'): ?>
                            <form method="POST">
                                <input type="hidden" name="title" value="<?= htmlspecialchars($diagramTitle) ?>">
                                <textarea name="diagram" id="diagramCode" class="code-editor"><?= htmlspecialchars($diagramSource) ?></textarea>
                                <div style="margin-top: 16px; display: flex; gap: 12px;">
                                    <button type="submit" class="btn">
                                        <i class="fas fa-save"></i>
                                        Update Diagram
                                    </button>
                                    <?php if ($isStateDiagram && $returnToFileUrl): ?>
                                    <a href="<?= htmlspecialchars($returnToFileUrl) ?>" class="btn btn-secondary">
                                        <i class="fas fa-times"></i>
                                        Cancel
                                    </a>
                                    <?php else: ?>
                                    <button type="button" class="btn btn-secondary" onclick='cancelInlineEdit(<?= json_encode($diagramTitle) ?>, <?= json_encode($diagramSource) ?>)'>
                                        <i class="fas fa-times"></i>
                                        Cancel
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </form>
                            <?php else: ?>
                            <pre id="diagramCode" class="code-editor" style="overflow: auto;"><?= htmlspecialchars($diagramSource) ?></pre>
                            <?php endif; ?>
                        </div>

                        <div class="diagram-panel">
                            <div class="panel-header">
                                <h3 class="panel-title"><i class="fas fa-diagram-project"></i> Rendered Diagram</h3>
                                <div style="display: flex; gap: 8px;">
                                    <button onclick="openFullscreen()" class="btn btn-secondary" style="padding: 6px 12px; font-size: 12px;">
                                        <i class="fas fa-expand"></i> Fullscreen
                                    </button>
                                    <button onclick="downloadDiagram()" class="btn btn-secondary" style="padding: 6px 12px; font-size: 12px;">
                                        <i class="fas fa-download"></i> Download SVG
                                    </button>
                                </div>
                            </div>
                            <div id="diagramContainer" class="diagram-container">
                                <div class="loading" id="diagramLoading">
                                    <i class="fas fa-spinner"></i>
                                    <p>Rendering diagram...</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <script>
        // HTML escaping utility (define before use)
        function escapeHtml(text) {
            if (text == null) return '';
            const div = document.createElement('div');
            div.textContent = String(text);
            return div.innerHTML;
        }
        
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
                        htmlLabels: true,
                        curve: 'basis'
                    }
                });
            } catch (error) {
                console.error('Failed to initialize Mermaid:', error);
                return;
            }

            <?php if ($diagramSource): ?>
            // Render diagram
            const diagramCode = <?= json_encode($diagramSource) ?>;
            const container = document.getElementById('diagramContainer');
            const loadingEl = document.getElementById('diagramLoading');
            
            if (!container) {
                console.error('Diagram container not found');
                return;
            }
            
            // Remove loading indicator
            if (loadingEl) {
                loadingEl.style.display = 'none';
            }
            
            // Generate unique ID for this diagram
            const diagramId = 'mermaid-diagram-' + Date.now();
            
            // Validate diagram code before rendering
            if (!diagramCode || diagramCode.trim().length === 0) {
                container.innerHTML = '<div class="error-message"><i class="fas fa-exclamation-triangle"></i><strong>Empty Diagram</strong><br>The diagram code is empty.</div>';
                return;
            }
            
            mermaid.render(diagramId, diagramCode).then(function(result) {
                if (container && result && result.svg) {
                    container.innerHTML = result.svg;
                } else {
                    throw new Error('Invalid render result');
                }
            }).catch(function(error) {
                console.error('Mermaid rendering error:', error);
                console.error('Diagram code:', diagramCode);
                
                // Extract line number from error if available
                let errorMsg = error.message || 'Failed to render diagram';
                const lineMatch = errorMsg.match(/line (\d+)/i);
                const lineNum = lineMatch ? parseInt(lineMatch[1]) : null;
                
                // Build error HTML safely
                let errorParts = [];
                errorParts.push('<div class="error-message">');
                errorParts.push('<i class="fas fa-exclamation-triangle"></i>');
                errorParts.push('<strong>Rendering Error:</strong><br>');
                errorParts.push(escapeHtml(errorMsg));
                errorParts.push('<br>');
                
                if (lineNum && lineNum > 0) {
                    const lines = diagramCode.split('\n');
                    const problemLineIndex = lineNum - 1;
                    const problemLine = lines[problemLineIndex];
                    const contextLines = [];
                    
                    // Show context (2 lines before and after)
                    for (let i = Math.max(0, problemLineIndex - 2); i <= Math.min(lines.length - 1, problemLineIndex + 2); i++) {
                        const isProblemLine = i === problemLineIndex;
                        const lineNumber = i + 1;
                        contextLines.push({
                            num: lineNumber,
                            text: lines[i] || '',
                            isProblem: isProblemLine
                        });
                    }
                    
                    errorParts.push('<div style="margin-top: 12px; padding: 12px; background: rgba(0,0,0,0.05); border-radius: 6px; font-family: monospace; font-size: 12px; max-height: 300px; overflow: auto;">');
                    errorParts.push('<strong>Error on line ' + lineNum + ':</strong><br>');
                    errorParts.push('<div style="margin-top: 8px;">');
                    
                    contextLines.forEach(function(line) {
                        const bgColor = line.isProblem ? 'rgba(239, 68, 68, 0.2)' : 'transparent';
                        const lineNumStr = String(line.num).padStart(3, ' ');
                        errorParts.push('<div style="padding: 4px 8px; background: ' + bgColor + '; margin: 2px 0;">');
                        errorParts.push('<span style="color: #666; margin-right: 12px;">' + lineNumStr + ':</span>');
                        errorParts.push('<code>' + escapeHtml(line.text || '(empty line)') + '</code>');
                        errorParts.push('</div>');
                    });
                    
                    errorParts.push('</div>');
                    errorParts.push('</div>');
                    
                    // Check for common issues
                    if (problemLine && problemLine.indexOf('/') >= 0 && problemLine.indexOf('[') >= 0 && problemLine.indexOf(']') >= 0) {
                        errorParts.push('<div style="margin-top: 12px; padding: 12px; background: rgba(59, 130, 246, 0.1); border-left: 3px solid #3b82f6; border-radius: 4px;">');
                        errorParts.push('<strong>💡 Tip:</strong> Node labels with forward slashes (like file paths) may need to be quoted.<br>');
                        errorParts.push('Try: <code>NodeName["/path/to/file"]</code> instead of <code>NodeName[/path/to/file]</code>');
                        errorParts.push('</div>');
                    }
                }
                
                errorParts.push('<div style="margin-top: 12px; padding: 8px; background: rgba(0,0,0,0.03); border-radius: 4px; font-size: 12px;">');
                errorParts.push('<strong>Debug Info:</strong><br>');
                errorParts.push('• Check the browser console (F12) for full error details<br>');
                errorParts.push('• Verify the diagram syntax at <a href="https://mermaid.live" target="_blank">mermaid.live</a><br>');
                errorParts.push('• Make sure the diagram code block is properly closed with <code>```</code>');
                errorParts.push('</div>');
                errorParts.push('</div>');
                
                if (container) {
                    container.innerHTML = errorParts.join('');
                }
            });
            <?php endif; ?>
        }

        // Wait for DOM to be ready
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initMermaid);
        } else {
            // DOM is already ready
            initMermaid();
        }
        
        function copyCode() {
            const codeEl = document.getElementById('diagramCode');
            if (!codeEl) return;
            const code = codeEl.textContent || codeEl.value || '';
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(code).then(function() {
                    alert('Code copied to clipboard!');
                }).catch(function(err) {
                    console.error('Failed to copy:', err);
                    alert('Failed to copy code');
                });
            } else {
                // Fallback for older browsers
                const textarea = document.createElement('textarea');
                textarea.value = code;
                document.body.appendChild(textarea);
                textarea.select();
                try {
                    document.execCommand('copy');
                    alert('Code copied to clipboard!');
                } catch (err) {
                    alert('Failed to copy code');
                }
                document.body.removeChild(textarea);
            }
        }

        function openFullscreen() {
            const container = document.getElementById('diagramContainer');
            if (!container) {
                alert('No diagram container found');
                return;
            }
            const svg = container.querySelector('svg');
            if (!svg) {
                alert('No diagram to display');
                return;
            }
            
            // Create fullscreen overlay
            const overlay = document.createElement('div');
            overlay.id = 'mermaid-fullscreen-overlay';
            overlay.style.cssText = `
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                background: rgba(0, 0, 0, 0.95);
                z-index: 10000;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 40px;
                cursor: pointer;
            `;
            
            // Clone the SVG for fullscreen
            const svgClone = svg.cloneNode(true);
            svgClone.style.cssText = `
                max-width: 100%;
                max-height: 100%;
                width: auto;
                height: auto;
                background: white;
                padding: 20px;
                border-radius: 8px;
                box-shadow: 0 4px 20px rgba(0,0,0,0.5);
            `;
            
            // Close button
            const closeBtn = document.createElement('button');
            closeBtn.innerHTML = '<i class="fas fa-times"></i>';
            closeBtn.style.cssText = `
                position: absolute;
                top: 20px;
                right: 20px;
                background: rgba(255, 255, 255, 0.2);
                border: 2px solid rgba(255, 255, 255, 0.5);
                color: white;
                width: 50px;
                height: 50px;
                border-radius: 50%;
                font-size: 24px;
                cursor: pointer;
                display: flex;
                align-items: center;
                justify-content: center;
                transition: all 0.2s;
                z-index: 10001;
            `;
            closeBtn.onmouseover = function() {
                this.style.background = 'rgba(255, 255, 255, 0.3)';
                this.style.borderColor = 'rgba(255, 255, 255, 0.8)';
            };
            closeBtn.onmouseout = function() {
                this.style.background = 'rgba(255, 255, 255, 0.2)';
                this.style.borderColor = 'rgba(255, 255, 255, 0.5)';
            };
            
            // Close function
            function closeFullscreen() {
                document.body.removeChild(overlay);
                document.body.style.overflow = '';
            }
            
            closeBtn.onclick = closeFullscreen;
            overlay.onclick = function(e) {
                if (e.target === overlay) {
                    closeFullscreen();
                }
            };
            
            // Escape key to close
            const escapeHandler = function(e) {
                if (e.key === 'Escape') {
                    closeFullscreen();
                    document.removeEventListener('keydown', escapeHandler);
                }
            };
            document.addEventListener('keydown', escapeHandler);
            
            // Prevent click on SVG from closing
            svgClone.onclick = function(e) {
                e.stopPropagation();
            };
            
            overlay.appendChild(svgClone);
            overlay.appendChild(closeBtn);
            document.body.appendChild(overlay);
            document.body.style.overflow = 'hidden';
        }

        function downloadDiagram() {
            const container = document.getElementById('diagramContainer');
            if (!container) {
                alert('No diagram container found');
                return;
            }
            const svg = container.querySelector('svg');
            if (!svg) {
                alert('No diagram to download');
                return;
            }
            
            try {
                const svgData = new XMLSerializer().serializeToString(svg);
                const blob = new Blob([svgData], { type: 'image/svg+xml' });
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = '<?= htmlspecialchars($diagramTitle, ENT_QUOTES) ?>.svg';
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(url);
            } catch (error) {
                console.error('Download error:', error);
                alert('Failed to download diagram');
            }
        }

        function cancelInlineEdit(title, diagram) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'index.php';

            [
                { name: 'mode', value: 'view' },
                { name: 'title', value: title || '' },
                { name: 'diagram', value: diagram || '' }
            ].forEach(function(field) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = field.name;
                input.value = field.value;
                form.appendChild(input);
            });

            document.body.appendChild(form);
            form.submit();
        }
    </script>
</body>
</html>
