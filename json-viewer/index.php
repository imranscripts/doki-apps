<?php
/**
 * JSON Viewer App - Main Editor Page
 * 
 * Dual-editor layout: Source (left) and Output (right) with action buttons in between.
 */

require_once __DIR__ . '/../../includes/AppContext.php';

$app = new AppContext('json-viewer');
$user = $app->requireAuth();
$layout = $app->getLayout();

// Handle file upload
$uploadedContent = '';
$uploadError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['json_file'])) {
    if ($_FILES['json_file']['error'] === UPLOAD_ERR_OK) {
        $fileSize = $_FILES['json_file']['size'];
        $maxSize = 10 * 1024 * 1024; // 10MB
        
        if ($fileSize > $maxSize) {
            $uploadError = 'File size exceeds 10MB limit';
        } else {
            $uploadedContent = file_get_contents($_FILES['json_file']['tmp_name']);
        }
    } else {
        $uploadError = 'File upload error: ' . $_FILES['json_file']['error'];
    }
}

// Handle URL import
$urlContent = '';
$urlError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_url'])) {
    $url = filter_var($_POST['url'], FILTER_VALIDATE_URL);
    if ($url) {
        $context = stream_context_create([
            'http' => [
                'timeout' => 10,
                'user_agent' => 'Doki JSON Viewer/1.0',
                'max_redirects' => 5
            ]
        ]);
        
        $response = @file_get_contents($url, false, $context);
        if ($response) {
            $urlContent = $response;
        } else {
            $urlError = 'Failed to fetch URL';
        }
    } else {
        $urlError = 'Invalid URL';
    }
}

// Get initial content from query or uploaded/imported content
$initialContent = $_GET['content'] ?? '';
if ($uploadedContent) {
    $initialContent = $uploadedContent;
} elseif ($urlContent) {
    $initialContent = $urlContent;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php $layout->renderHead('JSON Viewer'); ?>
    <script src="https://cdn.jsdelivr.net/npm/monaco-editor@0.45.0/min/vs/loader.js"></script>
    <style>
    .json-editor-container {
        display: flex;
        height: calc(100vh - 280px);
        min-height: 500px;
        gap: 12px;
        margin: 20px 0;
    }

    .editor-toolbar {
        padding: 8px 12px;
        background: var(--bg-tertiary, #252525);
        border-bottom: 1px solid var(--border-color, #333);
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }

    .editor-toolbar .search-box {
        flex: 1;
        min-width: 200px;
        position: relative;
    }

    .editor-toolbar input[type="text"] {
        width: 100%;
        padding: 6px 30px 6px 10px;
        background: var(--bg-secondary, #1e1e1e);
        border: 1px solid var(--border-color, #333);
        border-radius: 4px;
        color: var(--text-primary, #fff);
        font-size: 13px;
    }

    .editor-toolbar input[type="text"]:focus {
        outline: none;
        border-color: var(--accent-color, #6366f1);
    }

    .editor-toolbar .search-icon {
        position: absolute;
        right: 8px;
        top: 50%;
        transform: translateY(-50%);
        color: var(--text-muted, #999);
        pointer-events: none;
    }

    .editor-toolbar .toolbar-btn {
        padding: 6px 12px;
        background: var(--bg-secondary, #1e1e1e);
        border: 1px solid var(--border-color, #333);
        border-radius: 4px;
        color: var(--text-primary, #fff);
        cursor: pointer;
        font-size: 12px;
        transition: all 0.2s;
        display: flex;
        align-items: center;
        gap: 4px;
    }

    .editor-toolbar .toolbar-btn:hover {
        background: var(--bg-hover, #333);
        border-color: var(--accent-color, #6366f1);
    }

    .editor-toolbar .toolbar-btn.active {
        background: var(--accent-color, #6366f1);
        border-color: var(--accent-color, #6366f1);
        color: white;
    }

    .features-panel {
        background: var(--bg-secondary, #1e1e1e);
        border: 1px solid var(--border-color, #333);
        border-radius: 6px;
        margin-bottom: 16px;
    }

    .editor-panel {
        flex: 1;
        display: flex;
        flex-direction: column;
        background: var(--bg-secondary, #1e1e1e);
        border-radius: 8px;
        overflow: hidden;
        border: 1px solid var(--border-color, #333);
    }

    .editor-header {
        padding: 12px 16px;
        background: var(--bg-tertiary, #252525);
        border-bottom: 1px solid var(--border-color, #333);
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-size: 14px;
        font-weight: 600;
        color: var(--text-primary, #fff);
    }

    .editor-header .badge {
        font-size: 11px;
        padding: 2px 8px;
        border-radius: 12px;
        background: var(--accent-color, #6366f1);
        color: white;
        font-weight: 500;
    }

    .editor-container {
        flex: 1;
        width: 100%;
        min-height: 400px;
        height: 100%;
        position: relative;
    }

    .json-search-highlight {
        background-color: rgba(255, 107, 107, 0.3) !important;
        border-bottom: 2px solid #ff6b6b;
    }

    .field-explorer {
        list-style: none;
        padding: 0;
        margin: 0;
    }

    .field-item {
        padding: 6px 8px;
        cursor: pointer;
        border-radius: 3px;
        margin: 2px 0;
        transition: all 0.2s;
        display: flex;
        align-items: center;
        gap: 6px;
        font-family: 'Monaco', 'Menlo', monospace;
        font-size: 11px;
    }

    .field-item:hover {
        background: var(--bg-hover, #333);
        color: var(--accent-color, #6366f1);
    }

    .field-item.selected {
        background: rgba(99, 102, 241, 0.2);
        color: var(--accent-color, #6366f1);
    }

    .field-item .field-icon {
        width: 12px;
        text-align: center;
        color: var(--text-muted, #999);
    }

    .field-item .field-path {
        flex: 1;
        word-break: break-all;
    }

    .field-item .field-type {
        font-size: 10px;
        color: var(--text-muted, #999);
        padding: 2px 6px;
        background: var(--bg-secondary, #1e1e1e);
        border-radius: 3px;
    }

    .field-group {
        margin-left: 16px;
        border-left: 1px solid var(--border-color, #333);
        padding-left: 8px;
    }

    .field-item .field-checkbox {
        width: 16px;
        height: 16px;
        cursor: pointer;
        margin-right: 4px;
    }

    .field-item.filtered-out {
        opacity: 0.3;
        pointer-events: none;
    }

    .editor-textarea {
        display: none; /* Hide textarea, we use Monaco */
    }

    .actions-panel {
        width: 200px;
        display: flex;
        flex-direction: column;
        gap: 8px;
        padding: 20px 0;
    }

    .action-btn {
        width: 100%;
        padding: 12px 16px;
        background: var(--accent-color, #6366f1);
        color: white;
        border: none;
        border-radius: 6px;
        cursor: pointer;
        font-size: 14px;
        font-weight: 500;
        transition: all 0.2s;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
    }

    .action-btn:hover {
        background: var(--accent-hover, #7c7ff5);
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(99, 102, 241, 0.3);
    }

    .action-btn:active {
        transform: translateY(0);
    }

    .action-btn:disabled {
        opacity: 0.5;
        cursor: not-allowed;
        transform: none;
    }

    .action-btn.secondary {
        background: var(--bg-tertiary, #2a2a2a);
        color: var(--text-primary, #fff);
    }

    .action-btn.secondary:hover {
        background: var(--bg-hover, #333);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
    }

    .action-btn.success {
        background: #10b981;
    }

    .action-btn.success:hover {
        background: #059669;
    }

    .action-btn.danger {
        background: #ef4444;
    }

    .action-btn.danger:hover {
        background: #dc2626;
    }

    .action-btn.warning {
        background: #f59e0b;
    }

    .action-btn.warning:hover {
        background: #d97706;
    }

    .action-btn.success.saved {
        background: #10b981;
    }

    .status-bar {
        padding: 8px 16px;
        background: var(--bg-tertiary, #252525);
        border-top: 1px solid var(--border-color, #333);
        font-size: 12px;
        color: var(--text-muted, #999);
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .status-bar .status-item {
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .status-bar .status-item.error {
        color: #ef4444;
    }

    .status-bar .status-item.success {
        color: #10b981;
    }

    .error-message {
        background: rgba(239, 68, 68, 0.1);
        border-left: 3px solid #ef4444;
        padding: 12px 16px;
        margin: 12px 0;
        border-radius: 4px;
        color: #ef4444;
        font-size: 13px;
    }

    .success-message {
        background: rgba(16, 185, 129, 0.1);
        border-left: 3px solid #10b981;
        padding: 12px 16px;
        margin: 12px 0;
        border-radius: 4px;
        color: #10b981;
        font-size: 13px;
    }

    .import-options {
        display: flex;
        gap: 8px;
        margin-bottom: 16px;
        flex-wrap: wrap;
    }

    .import-btn {
        padding: 8px 16px;
        background: var(--bg-tertiary, #2a2a2a);
        color: var(--text-primary, #fff);
        border: 1px solid var(--border-color, #333);
        border-radius: 6px;
        cursor: pointer;
        font-size: 13px;
        transition: all 0.2s;
    }

    .import-btn:hover {
        background: var(--bg-hover, #333);
        border-color: var(--accent-color, #6366f1);
    }

    .file-input-wrapper {
        position: relative;
        display: inline-block;
    }

    .file-input-wrapper input[type="file"] {
        position: absolute;
        opacity: 0;
        width: 0;
        height: 0;
    }

    .url-import-form {
        display: none;
        padding: 12px;
        background: var(--bg-tertiary, #252525);
        border-radius: 6px;
        margin-bottom: 16px;
    }

    .url-import-form.active {
        display: block;
    }

    .url-import-form input {
        width: 100%;
        padding: 8px 12px;
        background: var(--bg-secondary, #1e1e1e);
        border: 1px solid var(--border-color, #333);
        border-radius: 4px;
        color: var(--text-primary, #fff);
        font-size: 14px;
        margin-bottom: 8px;
    }

    .url-import-form .form-actions {
        display: flex;
        gap: 8px;
    }

    .url-import-form button {
        flex: 1;
        padding: 8px 12px;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        font-size: 13px;
    }

    .url-import-form button[type="submit"] {
        background: var(--accent-color, #6366f1);
        color: white;
    }

    .url-import-form button[type="button"] {
        background: var(--bg-secondary, #1e1e1e);
        color: var(--text-primary, #fff);
    }

    @media (max-width: 1024px) {
        .json-editor-container {
            flex-direction: column;
            height: auto;
            min-height: 400px;
        }

        .actions-panel {
            width: 100%;
            flex-direction: row;
            flex-wrap: wrap;
            padding: 12px 0;
        }

        .action-btn {
            flex: 1;
            min-width: 120px;
            font-size: 12px;
            padding: 10px 12px;
        }

        .action-btn i {
            font-size: 12px;
        }

        .editor-panel {
            min-height: 400px;
        }

        .editor-container {
            min-height: 400px;
        }

        .editor-toolbar {
            flex-direction: column;
            align-items: stretch;
        }

        .editor-toolbar .search-box {
            width: 100%;
        }

        .features-panel > div {
            grid-template-columns: 1fr !important;
        }

        #fieldExplorer {
            max-height: 120px !important;
        }
    }

    @media (max-width: 768px) {
        .json-editor-container {
            height: auto;
            min-height: 300px;
        }

        .editor-panel {
            min-height: 300px;
        }

        .editor-container {
            min-height: 300px;
        }

        .actions-panel {
            gap: 6px;
        }

        .action-btn {
            min-width: 100px;
            padding: 8px 10px;
            font-size: 11px;
        }

        .import-options {
            flex-direction: column;
        }

        .import-btn {
            width: 100%;
        }

    }

    @media (max-width: 480px) {
        .action-btn span {
            display: none;
        }

        .action-btn {
            min-width: 44px;
            width: 44px;
            padding: 10px;
            justify-content: center;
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

<div class="app-content">
    <div class="import-options">
        <label class="file-input-wrapper">
            <input type="file" id="fileInput" accept=".json,application/json" />
            <button class="import-btn" type="button">
                <i class="fas fa-upload"></i> Upload File
            </button>
        </label>
        <button class="import-btn" id="urlImportBtn" type="button">
            <i class="fas fa-link"></i> Import from URL
        </button>
        <button class="import-btn" id="clearBtn" type="button">
            <i class="fas fa-trash"></i> Clear
        </button>
    </div>

    <div class="url-import-form" id="urlImportForm">
        <form method="POST">
            <input type="url" name="url" placeholder="https://example.com/data.json" required />
            <div class="form-actions">
                <button type="submit" name="import_url">
                    <i class="fas fa-download"></i> Import
                </button>
                <button type="button" id="cancelUrlImport">
                    Cancel
                </button>
            </div>
        </form>
    </div>

    <?php if ($uploadError): ?>
        <div class="error-message">
            <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($uploadError); ?>
        </div>
    <?php endif; ?>

    <?php if ($urlError): ?>
        <div class="error-message">
            <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($urlError); ?>
        </div>
    <?php endif; ?>

    <!-- Features Panel -->
    <div class="features-panel" style="padding: 12px;">
        <div style="display: grid; grid-template-columns: 1fr 280px; gap: 12px; align-items: start;">
            <div>
                <div style="display: flex; gap: 8px; margin-bottom: 8px;">
                    <input type="text" id="jsonSearch" placeholder="Search in JSON..." style="flex: 1; padding: 6px 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); border-radius: 4px; color: var(--text-primary); font-size: 12px;" />
                    <button class="toolbar-btn" id="caseSensitiveBtn" style="padding: 6px 10px; font-size: 11px;">
                        <i class="fas fa-font"></i>
                    </button>
                    <button class="toolbar-btn" id="regexBtn" style="padding: 6px 10px; font-size: 11px;">
                        <i class="fas fa-code"></i>
                    </button>
                </div>
            </div>
            <div>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                    <label style="font-size: 11px; color: var(--text-muted); margin: 0;">Fields</label>
                    <div style="display: flex; gap: 4px;">
                        <button class="toolbar-btn" id="selectAllFieldsBtn" style="padding: 3px 6px; font-size: 10px;">
                            <i class="fas fa-check-double"></i>
                        </button>
                        <button class="toolbar-btn" id="clearFieldsBtn" style="padding: 3px 6px; font-size: 10px;">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
                <div style="margin-bottom: 6px;">
                    <div style="display: flex; gap: 3px; flex-wrap: wrap;">
                        <label style="display: flex; align-items: center; gap: 3px; font-size: 10px; cursor: pointer; padding: 2px 6px; background: var(--bg-tertiary); border-radius: 3px;">
                            <input type="checkbox" class="type-filter" value="string" checked />
                            <span>S</span>
                        </label>
                        <label style="display: flex; align-items: center; gap: 3px; font-size: 10px; cursor: pointer; padding: 2px 6px; background: var(--bg-tertiary); border-radius: 3px;">
                            <input type="checkbox" class="type-filter" value="number" checked />
                            <span>N</span>
                        </label>
                        <label style="display: flex; align-items: center; gap: 3px; font-size: 10px; cursor: pointer; padding: 2px 6px; background: var(--bg-tertiary); border-radius: 3px;">
                            <input type="checkbox" class="type-filter" value="boolean" checked />
                            <span>B</span>
                        </label>
                        <label style="display: flex; align-items: center; gap: 3px; font-size: 10px; cursor: pointer; padding: 2px 6px; background: var(--bg-tertiary); border-radius: 3px;">
                            <input type="checkbox" class="type-filter" value="array" checked />
                            <span>A</span>
                        </label>
                        <label style="display: flex; align-items: center; gap: 3px; font-size: 10px; cursor: pointer; padding: 2px 6px; background: var(--bg-tertiary); border-radius: 3px;">
                            <input type="checkbox" class="type-filter" value="object" checked />
                            <span>O</span>
                        </label>
                    </div>
                </div>
                <div id="fieldExplorer" style="background: var(--bg-tertiary); border: 1px solid var(--border-color); border-radius: 4px; padding: 6px; max-height: 180px; overflow-y: auto; font-size: 11px; margin-bottom: 6px;">
                    <div style="color: var(--text-muted); text-align: center; padding: 15px; font-size: 10px;">
                        <i class="fas fa-info-circle"></i> Load JSON
                    </div>
                </div>
                <button class="action-btn" id="applyFilterBtn" style="width: 100%; padding: 6px; font-size: 12px;">
                    <i class="fas fa-filter"></i> Apply Filter
                </button>
            </div>
        </div>
    </div>

    <div class="json-editor-container">
        <!-- Source Editor (Left) -->
        <div class="editor-panel">
            <div class="editor-header">
                <span><i class="fas fa-code"></i> Source JSON</span>
                <span class="badge" id="sourceStatus">Ready</span>
            </div>
            <div class="editor-toolbar">
                <div class="search-box">
                    <input type="text" id="sourceSearch" placeholder="Search in editor (Ctrl+F)" />
                    <i class="fas fa-search search-icon"></i>
                </div>
                <button class="toolbar-btn" id="sourceFoldAllBtn" title="Fold All">
                    <i class="fas fa-compress"></i>
                </button>
                <button class="toolbar-btn" id="sourceUnfoldAllBtn" title="Unfold All">
                    <i class="fas fa-expand"></i>
                </button>
            </div>
            <div id="sourceEditor" class="editor-container"></div>
            <textarea 
                id="sourceEditorTextarea" 
                class="editor-textarea" 
                style="display: none;"
            ><?php echo htmlspecialchars($initialContent); ?></textarea>
            <div class="status-bar">
                <div class="status-item">
                    <span id="sourceLines">0 lines</span>
                    <span id="sourceChars">0 characters</span>
                </div>
                <div class="status-item" id="sourceValidation"></div>
            </div>
        </div>

        <!-- Actions Panel (Middle) -->
        <div class="actions-panel">
            <button class="action-btn" id="beautifyBtn" title="Format JSON with indentation">
                <i class="fas fa-magic"></i> Beautify
            </button>
            <button class="action-btn secondary" id="minifyBtn" title="Remove all whitespace">
                <i class="fas fa-compress"></i> Minify
            </button>
            <button class="action-btn success" id="validateBtn" title="Check if JSON is valid">
                <i class="fas fa-check-circle"></i> Validate
            </button>
            <button class="action-btn warning" id="fixBtn" title="Auto-fix common JSON errors">
                <i class="fas fa-wrench"></i> Auto-Fix
            </button>
            <button class="action-btn secondary" id="copySourceBtn" title="Copy source to clipboard">
                <i class="fas fa-copy"></i> Copy Source
            </button>
            <button class="action-btn secondary" id="copyOutputBtn" title="Copy output to clipboard">
                <i class="fas fa-copy"></i> Copy Output
            </button>
            <button class="action-btn secondary" id="swapBtn" title="Swap source and output">
                <i class="fas fa-exchange-alt"></i> Swap
            </button>
            <button class="action-btn danger" id="exportExcelBtn" title="Export to Excel (.xlsx)">
                <i class="fas fa-file-excel"></i> Export Excel
            </button>
            <button class="action-btn secondary" id="saveHistoryBtn" title="Save to history">
                <i class="fas fa-save"></i> Save to History
            </button>
        </div>

        <!-- Output Editor (Right) -->
        <div class="editor-panel">
            <div class="editor-header">
                <span><i class="fas fa-code"></i> Output JSON</span>
                <span class="badge" id="outputStatus">Ready</span>
            </div>
            <div class="editor-toolbar">
                <div class="search-box">
                    <input type="text" id="outputSearch" placeholder="Search in editor (Ctrl+F)" />
                    <i class="fas fa-search search-icon"></i>
                </div>
                <button class="toolbar-btn" id="outputFoldAllBtn" title="Fold All">
                    <i class="fas fa-compress"></i>
                </button>
                <button class="toolbar-btn" id="outputUnfoldAllBtn" title="Unfold All">
                    <i class="fas fa-expand"></i>
                </button>
            </div>
            <div id="outputEditor" class="editor-container"></div>
            <textarea 
                id="outputEditorTextarea" 
                class="editor-textarea" 
                style="display: none;"
            ></textarea>
            <div class="status-bar">
                <div class="status-item">
                    <span id="outputLines">0 lines</span>
                    <span id="outputChars">0 characters</span>
                </div>
                <div class="status-item" id="outputValidation"></div>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    let sourceEditor = null;
    let outputEditor = null;
    const sourceEditorTextarea = document.getElementById('sourceEditorTextarea');
    const outputEditorTextarea = document.getElementById('outputEditorTextarea');
    const beautifyBtn = document.getElementById('beautifyBtn');
    const minifyBtn = document.getElementById('minifyBtn');
    const validateBtn = document.getElementById('validateBtn');
    const fixBtn = document.getElementById('fixBtn');
    const copySourceBtn = document.getElementById('copySourceBtn');
    const copyOutputBtn = document.getElementById('copyOutputBtn');
    const swapBtn = document.getElementById('swapBtn');
    const exportExcelBtn = document.getElementById('exportExcelBtn');
    const fileInput = document.getElementById('fileInput');
    const urlImportBtn = document.getElementById('urlImportBtn');
    const urlImportForm = document.getElementById('urlImportForm');
    const cancelUrlImport = document.getElementById('cancelUrlImport');
    const clearBtn = document.getElementById('clearBtn');
    const saveHistoryBtn = document.getElementById('saveHistoryBtn');
    
    // Feature panel elements
    const jsonSearch = document.getElementById('jsonSearch');
    const caseSensitiveBtn = document.getElementById('caseSensitiveBtn');
    const regexBtn = document.getElementById('regexBtn');
    const sourceSearch = document.getElementById('sourceSearch');
    const outputSearch = document.getElementById('outputSearch');
    const sourceFoldAllBtn = document.getElementById('sourceFoldAllBtn');
    const sourceUnfoldAllBtn = document.getElementById('sourceUnfoldAllBtn');
    const outputFoldAllBtn = document.getElementById('outputFoldAllBtn');
    const outputUnfoldAllBtn = document.getElementById('outputUnfoldAllBtn');
    const selectAllFieldsBtn = document.getElementById('selectAllFieldsBtn');
    const clearFieldsBtn = document.getElementById('clearFieldsBtn');
    const applyFilterBtn = document.getElementById('applyFilterBtn');
    const typeFilters = document.querySelectorAll('.type-filter');

    // Feature panel state
    let caseSensitive = false;
    let useRegex = false;
    let searchDecorations = { source: [], output: [] };
    let selectedFields = new Set();

    // Initialize Monaco Editor
    require.config({ paths: { vs: 'https://cdn.jsdelivr.net/npm/monaco-editor@0.45.0/min/vs' } });
    require(['vs/editor/editor.main'], function() {
        // Source Editor
        sourceEditor = monaco.editor.create(document.getElementById('sourceEditor'), {
            value: sourceEditorTextarea.value || '',
            language: 'json',
            theme: 'vs-dark',
            automaticLayout: true,
            minimap: { enabled: true },
            scrollBeyondLastLine: false,
            fontSize: 14,
            lineNumbers: 'on',
            folding: true,
            wordWrap: 'on',
            formatOnPaste: false,
            formatOnType: false,
            tabSize: 2,
            insertSpaces: true,
            renderWhitespace: 'selection',
            matchBrackets: 'always',
            suggest: {
                showKeywords: true,
                showSnippets: true
            }
        });

        // Output Editor
        outputEditor = monaco.editor.create(document.getElementById('outputEditor'), {
            value: '',
            language: 'json',
            theme: 'vs-dark',
            automaticLayout: true,
            minimap: { enabled: true },
            scrollBeyondLastLine: false,
            fontSize: 14,
            lineNumbers: 'on',
            folding: true,
            wordWrap: 'on',
            readOnly: true,
            tabSize: 2,
            insertSpaces: true,
            renderWhitespace: 'selection',
            matchBrackets: 'always'
        });

        // Update status on content change
        sourceEditor.onDidChangeModelContent(() => {
            updateSourceStatus();
            updateFieldExplorer(); // Update field explorer
            performJsonSearch(); // Re-search on content change
        });

        outputEditor.onDidChangeModelContent(() => {
            updateOutputStatus();
        });

        // Initial status update
        updateSourceStatus();
        updateOutputStatus();
        
        // Initialize editor features
        initEditorFeatures();
        
        // Update field explorer
        updateFieldExplorer();
        
        // Initialize filter state
        updateFieldSelection();
    });

    // Initialize editor features
    function initEditorFeatures() {
        // Case sensitive toggle
        caseSensitiveBtn.addEventListener('click', () => {
            caseSensitive = !caseSensitive;
            caseSensitiveBtn.classList.toggle('active', caseSensitive);
            caseSensitiveBtn.title = caseSensitive ? 'Case Sensitive: On' : 'Case Sensitive: Off';
            performJsonSearch();
        });

        // Regex toggle
        regexBtn.addEventListener('click', () => {
            useRegex = !useRegex;
            regexBtn.classList.toggle('active', useRegex);
            regexBtn.title = useRegex ? 'Regex: On' : 'Regex: Off';
            performJsonSearch();
        });

        // JSON search
        jsonSearch.addEventListener('input', debounce(performJsonSearch, 300));


        // Editor search boxes (Monaco's built-in search)
        sourceSearch.addEventListener('input', () => {
            if (sourceEditor) {
                sourceEditor.getAction('actions.find').run();
            }
        });

        outputSearch.addEventListener('input', () => {
            if (outputEditor) {
                outputEditor.getAction('actions.find').run();
            }
        });

        // Fold/Unfold buttons
        sourceFoldAllBtn.addEventListener('click', () => {
            if (sourceEditor) {
                sourceEditor.getAction('editor.foldAll').run();
            }
        });

        sourceUnfoldAllBtn.addEventListener('click', () => {
            if (sourceEditor) {
                sourceEditor.getAction('editor.unfoldAll').run();
            }
        });

        outputFoldAllBtn.addEventListener('click', () => {
            if (outputEditor) {
                outputEditor.getAction('editor.foldAll').run();
            }
        });

        outputUnfoldAllBtn.addEventListener('click', () => {
            if (outputEditor) {
                outputEditor.getAction('editor.unfoldAll').run();
            }
        });

        // Field filter handlers
        selectAllFieldsBtn.addEventListener('click', () => {
            document.querySelectorAll('.field-checkbox').forEach(cb => {
                cb.checked = true;
                selectedFields.add(cb.dataset.path);
            });
            updateFieldSelection();
        });

        clearFieldsBtn.addEventListener('click', () => {
            document.querySelectorAll('.field-checkbox').forEach(cb => {
                cb.checked = false;
            });
            selectedFields.clear();
            updateFieldSelection();
        });

        // Type filter handlers
        typeFilters.forEach(filter => {
            filter.addEventListener('change', () => {
                updateFieldExplorer();
            });
        });

        // Apply filter button
        applyFilterBtn.addEventListener('click', applyFieldFilter);
    }

    // Debounce function
    function debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }

    // Perform JSON search and highlight
    function performJsonSearch() {
        if (!sourceEditor) return;
        
        const searchTerm = jsonSearch.value.trim();
        if (!searchTerm) {
            // Clear decorations
            if (sourceEditor) {
                sourceEditor.deltaDecorations(searchDecorations.source, []);
                searchDecorations.source = [];
            }
            if (outputEditor) {
                outputEditor.deltaDecorations(searchDecorations.output, []);
                searchDecorations.output = [];
            }
            return;
        }

        const decorations = [];
        const content = sourceEditor.getValue();
        const model = sourceEditor.getModel();
        
        try {
            let regex;
            if (useRegex) {
                regex = new RegExp(searchTerm, caseSensitive ? 'g' : 'gi');
            } else {
                const escaped = searchTerm.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                regex = new RegExp(escaped, caseSensitive ? 'g' : 'gi');
            }

            let match;
            while ((match = regex.exec(content)) !== null) {
                const startPos = model.getPositionAt(match.index);
                const endPos = model.getPositionAt(match.index + match[0].length);
                
                decorations.push({
                    range: new monaco.Range(
                        startPos.lineNumber,
                        startPos.column,
                        endPos.lineNumber,
                        endPos.column
                    ),
                    options: {
                        inlineClassName: 'json-search-highlight',
                        overviewRuler: {
                            color: '#ff6b6b',
                            position: monaco.editor.OverviewRulerLane.Full
                        }
                    }
                });
            }

            searchDecorations.source = sourceEditor.deltaDecorations(searchDecorations.source, decorations);
            
            // Also search in output if it has content
            if (outputEditor && outputEditor.getValue().trim()) {
                const outputContent = outputEditor.getValue();
                const outputModel = outputEditor.getModel();
                const outputDecorations = [];
                let outputMatch;
                const outputRegex = new RegExp(regex.source, regex.flags);
                
                while ((outputMatch = outputRegex.exec(outputContent)) !== null) {
                    const startPos = outputModel.getPositionAt(outputMatch.index);
                    const endPos = outputModel.getPositionAt(outputMatch.index + outputMatch[0].length);
                    
                    outputDecorations.push({
                        range: new monaco.Range(
                            startPos.lineNumber,
                            startPos.column,
                            endPos.lineNumber,
                            endPos.column
                        ),
                        options: {
                            inlineClassName: 'json-search-highlight',
                            overviewRuler: {
                                color: '#ff6b6b',
                                position: monaco.editor.OverviewRulerLane.Full
                            }
                        }
                    });
                }
                
                searchDecorations.output = outputEditor.deltaDecorations(searchDecorations.output, outputDecorations);
            }
        } catch (e) {
            console.error('Search error:', e);
        }
    }


    // Update field explorer
    function updateFieldExplorer() {
        updateSearchFieldExplorer();
    }

    // Update search field explorer
    function updateSearchFieldExplorer() {
        const explorer = document.getElementById('fieldExplorer');
        if (!explorer || !sourceEditor) return;

        try {
            const json = JSON.parse(sourceEditor.getValue());
            const fields = extractFields(json);
            
            if (fields.length === 0) {
                explorer.innerHTML = '<div style="color: var(--text-muted); text-align: center; padding: 20px;"><i class="fas fa-info-circle"></i> No fields found</div>';
                return;
            }

            // Sort fields by path
            fields.sort((a, b) => a.path.localeCompare(b.path));

            // Group by depth/prefix
            const grouped = {};
            fields.forEach(field => {
                const parts = field.path.split('.');
                const prefix = parts.length > 1 ? parts[0] : 'root';
                if (!grouped[prefix]) {
                    grouped[prefix] = [];
                }
                grouped[prefix].push(field);
            });

            let html = '<ul class="field-explorer">';
            
            // Show root level fields first
            if (grouped['root']) {
                grouped['root'].forEach(field => {
                    html += renderFieldItem(field, 'search');
                });
            }

            // Show grouped fields
            Object.keys(grouped).forEach(prefix => {
                if (prefix !== 'root' && grouped[prefix].length > 0) {
                    html += `<li class="field-group-title" style="padding: 4px 8px; color: var(--text-muted); font-size: 10px; text-transform: uppercase; margin-top: 8px;">${prefix}</li>`;
                    grouped[prefix].forEach(field => {
                        html += renderFieldItem(field, 'search');
                    });
                }
            });

            html += '</ul>';
            explorer.innerHTML = html;

            // Add checkboxes and handlers
            explorer.querySelectorAll('.field-item').forEach(item => {
                const path = item.dataset.path;
                const fieldName = item.dataset.field;
                const checkbox = item.querySelector('.field-checkbox');
                
                // Checkbox click handler
                if (checkbox) {
                    checkbox.addEventListener('change', (e) => {
                        e.stopPropagation();
                        if (checkbox.checked) {
                            selectedFields.add(path);
                        } else {
                            selectedFields.delete(path);
                        }
                        updateFieldSelection();
                    });
                    
                    // Restore selection state
                    checkbox.checked = selectedFields.has(path);
                }
                
                // Field item click handler (toggle checkbox)
                item.addEventListener('click', (e) => {
                    if (e.target !== checkbox && e.target !== checkbox?.parentElement) {
                        checkbox.checked = !checkbox.checked;
                        checkbox.dispatchEvent(new Event('change'));
                    }
                });
            });
            
            // Apply type filters
            applyTypeFilters();
        } catch (e) {
            explorer.innerHTML = '<div style="color: var(--text-muted); text-align: center; padding: 20px;"><i class="fas fa-info-circle"></i> Invalid JSON</div>';
        }
    }


    // Extract all fields from JSON
    function extractFields(obj, prefix = '', fields = []) {
        if (Array.isArray(obj)) {
            if (obj.length > 0) {
                // Check first item to determine structure
                extractFields(obj[0], prefix + '[0]', fields);
            }
        } else if (typeof obj === 'object' && obj !== null) {
            Object.keys(obj).forEach(key => {
                const path = prefix ? `${prefix}.${key}` : key;
                const value = obj[key];
                const type = getValueType(value);
                
                fields.push({
                    path: path,
                    key: key,
                    type: type,
                    value: value
                });

                // Recursively extract nested fields (limit depth to avoid too many fields)
                if (path.split('.').length < 5 && (typeof value === 'object' && value !== null)) {
                    extractFields(value, path, fields);
                }
            });
        }
        
        return fields;
    }

    // Get value type
    function getValueType(value) {
        if (value === null) return 'null';
        if (Array.isArray(value)) return 'array';
        if (typeof value === 'object') return 'object';
        return typeof value;
    }

    // Render field item
    function renderFieldItem(field, mode = 'search') {
        const typeColors = {
            'string': '#10b981',
            'number': '#3b82f6',
            'boolean': '#f59e0b',
            'null': '#6b7280',
            'array': '#8b5cf6',
            'object': '#ec4899'
        };

        const icon = {
            'string': 'fa-quote-right',
            'number': 'fa-hashtag',
            'boolean': 'fa-toggle-on',
            'null': 'fa-ban',
            'array': 'fa-list',
            'object': 'fa-cube'
        }[field.type] || 'fa-circle';

        const className = 'field-item';
        const checkbox = mode === 'search' ? `<input type="checkbox" class="field-checkbox" data-path="${field.path}" />` : '';

        return `
            <li class="${className}" data-path="${field.path}" data-field="${field.key}" data-type="${field.type}">
                ${checkbox}
                <i class="fas ${icon} field-icon" style="color: ${typeColors[field.type] || '#999'};"></i>
                <span class="field-path">${escapeHtml(field.path)}</span>
                <span class="field-type">${field.type}</span>
            </li>
        `;
    }

    // Apply type filters
    function applyTypeFilters() {
        const enabledTypes = Array.from(typeFilters)
            .filter(f => f.checked)
            .map(f => f.value);
        
        document.querySelectorAll('.field-item').forEach(item => {
            const fieldType = item.dataset.type;
            if (!enabledTypes.includes(fieldType)) {
                item.classList.add('filtered-out');
            } else {
                item.classList.remove('filtered-out');
            }
        });
    }

    // Update field selection visual state
    function updateFieldSelection() {
        const count = selectedFields.size;
        applyFilterBtn.innerHTML = `<i class="fas fa-filter"></i> Apply Filter${count > 0 ? ` (${count})` : ''}`;
        applyFilterBtn.style.background = count > 0 ? 'var(--accent-color, #6366f1)' : 'var(--bg-tertiary, #2a2a2a)';
    }

    // Apply field filter
    function applyFieldFilter() {
        if (!sourceEditor || selectedFields.size === 0) {
            alert('Please select at least one field to filter');
            return;
        }

        try {
            const json = JSON.parse(sourceEditor.getValue());
            const paths = Array.from(selectedFields);
            const filtered = extractSelectedFields(json, paths);
            
            if (outputEditor) {
                outputEditor.setValue(JSON.stringify(filtered, null, 2));
                outputEditor.updateOptions({ readOnly: false });
                setTimeout(() => {
                    outputEditor.getAction('editor.action.formatDocument').run();
                }, 100);
                updateOutputStatus();
            }
        } catch (e) {
            alert('Error applying filter: ' + e.message);
            console.error('Filter error:', e);
        }
    }

    // Extract selected fields from JSON by path
    function extractSelectedFields(obj, paths) {
        if (paths.length === 0) return {};
        
        const result = {};
        
        // For each selected path, extract the value and build the nested structure
        paths.forEach(path => {
            try {
                // Check if path contains array notation - if so, extract from all array items
                const hasArrayNotation = /\[(\d+|\*)\]/.test(path);
                
                if (hasArrayNotation) {
                    // Extract all instances from arrays
                    const extraction = extractAllInstances(obj, path);
                    if (extraction && extraction._isArrayExtraction) {
                        setValueByPathWithStructure(result, path, extraction, true);
                    } else if (extraction !== undefined && extraction !== null) {
                        setValueByPathWithStructure(result, path, extraction, false);
                    }
                } else {
                    // Regular path extraction
                    const value = getValueByPath(obj, path);
                    if (value !== undefined && value !== null) {
                        setValueByPathWithStructure(result, path, value, false);
                    }
                }
            } catch (e) {
                console.warn('Error extracting path:', path, e);
            }
        });
        
        return result;
    }

    // Extract all instances from arrays when path contains array notation
    function extractAllInstances(obj, path) {
        const parts = path.split('.');
        let current = obj;
        let arrayIndex = -1;
        let arrayKey = null;
        let pathBeforeArray = [];
        let pathAfterArray = [];
        
        // Find where the array is in the path
        for (let i = 0; i < parts.length; i++) {
            const part = parts[i];
            const arrayMatch = part.match(/^(.+)\[(\d+|\*)\]$/);
            
            if (arrayMatch) {
                const key = arrayMatch[1];
                
                // Navigate to this key
                if (current === undefined || current === null) return undefined;
                current = current[key];
                
                if (Array.isArray(current)) {
                    // Found the array! Store context
                    arrayIndex = i;
                    arrayKey = key;
                    pathBeforeArray = parts.slice(0, i);
                    pathAfterArray = parts.slice(i + 1);
                    break;
                } else {
                    // Not an array yet, continue navigation
                    current = current;
                }
            } else {
                // Regular key access
                if (current === undefined || current === null) return undefined;
                if (typeof current === 'object' && part in current) {
                    current = current[part];
                } else {
                    return undefined;
                }
            }
        }
        
        if (arrayIndex >= 0 && Array.isArray(current)) {
            // Extract the field from all array items
            if (pathAfterArray.length > 0) {
                // There's a path after the array - extract that field from each item
                const remainingPath = pathAfterArray.join('.');
                return {
                    _isArrayExtraction: true,
                    _arrayKey: arrayKey,
                    _pathBeforeArray: pathBeforeArray,
                    _pathAfterArray: pathAfterArray,
                    _values: current.map((item, idx) => ({
                        _index: idx,
                        value: getValueByPath(item, remainingPath)
                    })).filter(item => item.value !== undefined && item.value !== null)
                };
            } else {
                // No path after array - return all items
                return {
                    _isArrayExtraction: true,
                    _arrayKey: arrayKey,
                    _pathBeforeArray: pathBeforeArray,
                    _pathAfterArray: [],
                    _values: current
                };
            }
        }
        
        // No array found, return regular value
        return current;
    }

    // Set value by path with proper structure building
    function setValueByPathWithStructure(obj, path, value, isArrayResult) {
        // Handle array extraction result
        if (isArrayResult && value && value._isArrayExtraction) {
            const { _pathBeforeArray, _arrayKey, _pathAfterArray, _values } = value;
            
            // Build path up to the array
            let current = obj;
            _pathBeforeArray.forEach(part => {
                if (!(part in current)) {
                    current[part] = {};
                } else if (typeof current[part] !== 'object' || current[part] === null || Array.isArray(current[part])) {
                    current[part] = {};
                }
                current = current[part];
            });
            
            // Create the array
            if (!(_arrayKey in current) || !Array.isArray(current[_arrayKey])) {
                current[_arrayKey] = [];
            }
            
            // If we extracted specific fields from array items
            if (_pathAfterArray.length > 0 && Array.isArray(_values) && _values.length > 0 && _values[0]._index !== undefined) {
                // Build structure for each array item
                _values.forEach(item => {
                    // Ensure array has enough items
                    while (current[_arrayKey].length <= item._index) {
                        current[_arrayKey].push({});
                    }
                    
                    // Build nested structure for the extracted field
                    let itemObj = current[_arrayKey][item._index];
                    let nestedCurrent = itemObj;
                    
                    // Create nested structure for the path after array
                    for (let i = 0; i < _pathAfterArray.length - 1; i++) {
                        const part = _pathAfterArray[i];
                        if (!(part in nestedCurrent) || typeof nestedCurrent[part] !== 'object' || nestedCurrent[part] === null || Array.isArray(nestedCurrent[part])) {
                            nestedCurrent[part] = {};
                        }
                        nestedCurrent = nestedCurrent[part];
                    }
                    
                    // Set the final value
                    const lastPart = _pathAfterArray[_pathAfterArray.length - 1];
                    nestedCurrent[lastPart] = item.value;
                });
                
                // Remove empty items at the end
                while (current[_arrayKey].length > 0 && 
                       Object.keys(current[_arrayKey][current[_arrayKey].length - 1]).length === 0) {
                    current[_arrayKey].pop();
                }
            } else {
                // No specific field extraction, just use the values as-is
                current[_arrayKey] = _values;
            }
            
            return;
        }
        
        // Regular path building (no array extraction)
        const parts = path.split('.');
        let current = obj;
        
        for (let i = 0; i < parts.length - 1; i++) {
            const part = parts[i];
            const arrayMatch = part.match(/^(.+)\[(\d+|\*)\]$/);
            const key = arrayMatch ? arrayMatch[1] : part;
            
            if (!(key in current)) {
                current[key] = {};
            } else if (typeof current[key] !== 'object' || current[key] === null || Array.isArray(current[key])) {
                current[key] = {};
            }
            current = current[key];
        }
        
        const lastPart = parts[parts.length - 1];
        const lastArrayMatch = lastPart.match(/^(.+)\[(\d+|\*)\]$/);
        
        if (lastArrayMatch) {
            const key = lastArrayMatch[1];
            if (!(key in current) || !Array.isArray(current[key])) {
                current[key] = [];
            }
            if (Array.isArray(value)) {
                current[key].push(...value);
            } else {
                current[key].push(value);
            }
        } else {
            current[lastPart] = value;
        }
    }

    // Merge two objects deeply
    function mergeObjects(target, source) {
        const result = { ...target };
        Object.keys(source).forEach(key => {
            if (typeof source[key] === 'object' && source[key] !== null && !Array.isArray(source[key]) &&
                typeof result[key] === 'object' && result[key] !== null && !Array.isArray(result[key])) {
                result[key] = mergeObjects(result[key], source[key]);
            } else {
                result[key] = source[key];
            }
        });
        return result;
    }

    // Get value by path (handles dot notation like "user.name.first")
    function getValueByPath(obj, path) {
        if (!path || path === '') return obj;
        
        // Handle array notation in path
        const parts = path.split('.');
        let current = obj;
        
        for (let i = 0; i < parts.length; i++) {
            const part = parts[i];
            
            if (current === undefined || current === null) {
                return undefined;
            }
            
            const arrayMatch = part.match(/^(.+)\[(\d+|\*)\]$/);
            
            if (arrayMatch) {
                const key = arrayMatch[1];
                const index = arrayMatch[2];
                
                // Get the array/object first
                if (key) {
                    current = current[key];
                }
                
                if (current === undefined || current === null) {
                    return undefined;
                }
                
                if (Array.isArray(current)) {
                    if (index === '*') {
                        // Return all items - but this breaks the path traversal
                        // For filtering, we want to continue with first item structure
                        if (current.length > 0) {
                            current = current[0];
                        } else {
                            return undefined;
                        }
                    } else {
                        const idx = parseInt(index);
                        if (idx >= 0 && idx < current.length) {
                            current = current[idx];
                        } else {
                            return undefined;
                        }
                    }
                } else {
                    // Not an array but has array notation - invalid path
                    return undefined;
                }
            } else {
                // Regular key access
                if (typeof current === 'object' && current !== null && part in current) {
                    current = current[part];
                } else {
                    return undefined;
                }
            }
        }
        
        return current;
    }

    // Set value by path (creates structure if needed)
    function setValueByPath(obj, path, value) {
        const parts = path.split('.');
        let current = obj;
        
        for (let i = 0; i < parts.length - 1; i++) {
            const part = parts[i];
            const arrayMatch = part.match(/^(.+)\[(\d+|\*)\]$/);
            
            if (arrayMatch) {
                const key = arrayMatch[1];
                if (!(key in current) || typeof current[key] !== 'object' || current[key] === null) {
                    current[key] = {};
                }
                current = current[key];
            } else {
                if (!(part in current) || typeof current[part] !== 'object' || current[part] === null || Array.isArray(current[part])) {
                    current[part] = {};
                }
                current = current[part];
            }
        }
        
        const lastPart = parts[parts.length - 1];
        const lastArrayMatch = lastPart.match(/^(.+)\[(\d+|\*)\]$/);
        
        if (lastArrayMatch) {
            const key = lastArrayMatch[1];
            if (!(key in current)) {
                current[key] = [];
            }
            if (Array.isArray(current[key])) {
                current[key].push(value);
            }
        } else {
            current[lastPart] = value;
        }
    }

    // Escape HTML
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    // Update status bars
    function updateStatus(editor, linesEl, charsEl, validationEl, statusBadge) {
        if (!editor) return;
        const content = editor.getValue();
        const model = editor.getModel();
        const lines = model ? model.getLineCount() : content.split('\n').length;
        const chars = content.length;
        
        linesEl.textContent = `${lines} line${lines !== 1 ? 's' : ''}`;
        charsEl.textContent = `${chars.toLocaleString()} character${chars !== 1 ? 's' : ''}`;
        
        // Validate JSON
        if (content.trim()) {
            try {
                JSON.parse(content);
                validationEl.innerHTML = '<i class="fas fa-check-circle"></i> <span class="success">Valid JSON</span>';
                validationEl.className = 'status-item success';
                statusBadge.textContent = 'Valid';
                statusBadge.style.background = '#10b981';
                
                // Clear Monaco markers
                if (model) {
                    monaco.editor.setModelMarkers(model, 'json', []);
                }
            } catch (e) {
                const errorMsg = e.message.split('\n')[0];
                validationEl.innerHTML = `<i class="fas fa-exclamation-circle"></i> <span class="error">${errorMsg}</span>`;
                validationEl.className = 'status-item error';
                statusBadge.textContent = 'Invalid';
                statusBadge.style.background = '#ef4444';
                
                // Show error in Monaco editor
                if (model) {
                    try {
                        const match = e.message.match(/position (\d+)/);
                        const pos = match ? parseInt(match[1]) : 0;
                        const posObj = model.getPositionAt(pos);
                        monaco.editor.setModelMarkers(model, 'json', [{
                            startLineNumber: posObj.lineNumber,
                            startColumn: posObj.column,
                            endLineNumber: posObj.lineNumber,
                            endColumn: posObj.column + 1,
                            message: errorMsg,
                            severity: monaco.MarkerSeverity.Error
                        }]);
                    } catch (markerErr) {
                        // Ignore marker errors
                    }
                }
            }
        } else {
            validationEl.innerHTML = '';
            validationEl.className = 'status-item';
            statusBadge.textContent = 'Ready';
            statusBadge.style.background = 'var(--accent-color, #6366f1)';
            
            // Clear Monaco markers
            if (model) {
                monaco.editor.setModelMarkers(model, 'json', []);
            }
        }
    }

    function updateSourceStatus() {
        updateStatus(
            sourceEditor,
            document.getElementById('sourceLines'),
            document.getElementById('sourceChars'),
            document.getElementById('sourceValidation'),
            document.getElementById('sourceStatus')
        );
    }

    function updateOutputStatus() {
        updateStatus(
            outputEditor,
            document.getElementById('outputLines'),
            document.getElementById('outputChars'),
            document.getElementById('outputValidation'),
            document.getElementById('outputStatus')
        );
    }

    // Safe auto-fix function
    function safeFixJSON(json) {
        let fixed = json.trim();
        
        // Fix trailing commas in objects and arrays
        fixed = fixed.replace(/,(\s*[}\]])/g, '$1');
        
        // Fix single quotes to double quotes (only for keys and string values)
        // This is conservative - only fix obvious cases
        fixed = fixed.replace(/'(\s*):/g, '"$1":'); // Keys
        fixed = fixed.replace(/:\s*'([^']*)'/g, ': "$1"'); // String values (simple)
        
        // Fix unescaped newlines in strings (basic)
        fixed = fixed.replace(/("(?:[^"\\]|\\.)*")\s*\n\s*("(?:[^"\\]|\\.)*")/g, '$1,\n$2');
        
        // Try to fix missing commas between array/object elements
        fixed = fixed.replace(/}\s*{/g, '},{');
        fixed = fixed.replace(/]\s*\[/g, '],[');
        fixed = fixed.replace(/}\s*\[/g, '},[');
        fixed = fixed.replace(/]\s*{/g, '],{');
        
        return fixed;
    }

    // Beautify JSON
    beautifyBtn.addEventListener('click', () => {
        if (!sourceEditor) return;
        const source = sourceEditor.getValue().trim();
        if (!source) {
            alert('Please enter some JSON first');
            return;
        }

        try {
            const parsed = JSON.parse(source);
            const beautified = JSON.stringify(parsed, null, 2);
            outputEditor.setValue(beautified);
            // Format the output
            setTimeout(() => {
                outputEditor.getAction('editor.action.formatDocument').run();
            }, 100);
            updateOutputStatus();
        } catch (e) {
            alert('Invalid JSON: ' + e.message);
        }
    });

    // Minify JSON
    minifyBtn.addEventListener('click', () => {
        if (!sourceEditor) return;
        const source = sourceEditor.getValue().trim();
        if (!source) {
            alert('Please enter some JSON first');
            return;
        }

        try {
            const parsed = JSON.parse(source);
            const minified = JSON.stringify(parsed);
            outputEditor.setValue(minified);
            updateOutputStatus();
        } catch (e) {
            alert('Invalid JSON: ' + e.message);
        }
    });

    // Validate JSON
    validateBtn.addEventListener('click', () => {
        if (!sourceEditor) return;
        const source = sourceEditor.getValue().trim();
        if (!source) {
            alert('Please enter some JSON first');
            return;
        }

        try {
            JSON.parse(source);
            alert('✓ JSON is valid!');
        } catch (e) {
            alert('✗ Invalid JSON:\n\n' + e.message);
        }
    });

    // Auto-fix JSON
    fixBtn.addEventListener('click', () => {
        if (!sourceEditor) return;
        const source = sourceEditor.getValue().trim();
        if (!source) {
            alert('Please enter some JSON first');
            return;
        }

        try {
            // Try parsing first
            JSON.parse(source);
            alert('JSON is already valid!');
            return;
        } catch (e) {
            // JSON is invalid, try to fix
        }

        const fixed = safeFixJSON(source);
        
        try {
            // Validate the fix
            JSON.parse(fixed);
            outputEditor.setValue(fixed);
            // Format the output
            setTimeout(() => {
                outputEditor.getAction('editor.action.formatDocument').run();
            }, 100);
            updateOutputStatus();
            alert('✓ JSON fixed successfully!');
        } catch (e) {
            alert('✗ Could not auto-fix JSON:\n\n' + e.message + '\n\nPlease fix manually.');
        }
    });

    // Copy source
    copySourceBtn.addEventListener('click', () => {
        if (!sourceEditor) return;
        const text = sourceEditor.getValue();
        navigator.clipboard.writeText(text).then(() => {
            const btn = copySourceBtn;
            const original = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-check"></i> Copied!';
            setTimeout(() => {
                btn.innerHTML = original;
            }, 2000);
        }).catch(err => {
            console.error('Failed to copy:', err);
            alert('Failed to copy to clipboard');
        });
    });

    // Copy output
    copyOutputBtn.addEventListener('click', () => {
        if (!outputEditor) return;
        const text = outputEditor.getValue();
        navigator.clipboard.writeText(text).then(() => {
            const btn = copyOutputBtn;
            const original = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-check"></i> Copied!';
            setTimeout(() => {
                btn.innerHTML = original;
            }, 2000);
        }).catch(err => {
            console.error('Failed to copy:', err);
            alert('Failed to copy to clipboard');
        });
    });

    // Swap editors
    swapBtn.addEventListener('click', () => {
        if (!sourceEditor || !outputEditor) return;
        const temp = sourceEditor.getValue();
        sourceEditor.setValue(outputEditor.getValue());
        outputEditor.setValue(temp);
        // Toggle read-only state
        outputEditor.updateOptions({ readOnly: false });
        sourceEditor.updateOptions({ readOnly: true });
        // Swap back read-only after a moment
        setTimeout(() => {
            sourceEditor.updateOptions({ readOnly: false });
            outputEditor.updateOptions({ readOnly: true });
        }, 100);
        updateSourceStatus();
        updateOutputStatus();
    });

    // Export to Excel
    exportExcelBtn.addEventListener('click', () => {
        if (!sourceEditor) return;
        const source = sourceEditor.getValue().trim();
        if (!source) {
            alert('Please enter some JSON first');
            return;
        }

        try {
            const data = JSON.parse(source);
            
            // Create form and submit to export endpoint
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'export.php';
            form.style.display = 'none';
            
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'json_data';
            input.value = JSON.stringify(data);
            
            form.appendChild(input);
            document.body.appendChild(form);
            form.submit();
            document.body.removeChild(form);
        } catch (e) {
            alert('Invalid JSON: ' + e.message);
        }
    });

    // File upload
    fileInput.addEventListener('change', (e) => {
        const file = e.target.files[0];
        if (!file) return;

        if (file.size > 10 * 1024 * 1024) {
            alert('File size exceeds 10MB limit');
            return;
        }

        const reader = new FileReader();
        reader.onload = (event) => {
            if (sourceEditor) {
                sourceEditor.setValue(event.target.result);
                updateSourceStatus();
            }
        };
        reader.readAsText(file);
    });

    // URL import
    urlImportBtn.addEventListener('click', () => {
        urlImportForm.classList.toggle('active');
    });

    cancelUrlImport.addEventListener('click', () => {
        urlImportForm.classList.remove('active');
    });

    // Clear
    clearBtn.addEventListener('click', () => {
        if (confirm('Clear both editors?')) {
            if (sourceEditor) sourceEditor.setValue('');
            if (outputEditor) outputEditor.setValue('');
            updateSourceStatus();
            updateOutputStatus();
        }
    });

    // Save to History
    saveHistoryBtn.addEventListener('click', () => {
        if (!sourceEditor) return;
        const source = sourceEditor.getValue().trim();
        if (!source) {
            alert('Please enter some JSON first');
            return;
        }

        // Try to parse to ensure it's valid
        try {
            JSON.parse(source);
        } catch (e) {
            if (!confirm('JSON is invalid. Save anyway?')) {
                return;
            }
        }

        const title = prompt('Enter a title for this JSON:', 'Untitled JSON') || 'Untitled JSON';
        
        const formData = new FormData();
        formData.append('action', 'save');
        formData.append('json_data', source);
        formData.append('title', title);

        fetch('history.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const btn = saveHistoryBtn;
                const original = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-check"></i> Saved!';
                btn.classList.add('success');
                setTimeout(() => {
                    btn.innerHTML = original;
                    btn.classList.remove('success');
                }, 2000);
            } else {
                alert('Error: ' + (data.error || 'Failed to save'));
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Failed to save to history');
        });
    });
})();
</script>
            </div>
        </main>
    </div>
</body>
</html>
