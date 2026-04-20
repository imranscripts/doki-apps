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

// Load from history by ID (avoids stuffing large JSON in the URL)
if (!$initialContent && isset($_GET['history_id'])) {
    $historyContent = $app->readFile('history.json');
    if ($historyContent) {
        $historyItems = json_decode($historyContent, true) ?: [];
        $historyId = $_GET['history_id'];
        foreach ($historyItems as $historyItem) {
            if (($historyItem['id'] ?? '') === $historyId) {
                $initialContent = $historyItem['content'] ?? '';
                break;
            }
        }
    }
}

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
    <script>/* jsonrepair v3 – must load BEFORE Monaco's AMD loader or define.amd hijacks the UMD */
((t,n)=>{"object"==typeof exports&&"undefined"!=typeof module?n(exports):"function"==typeof define&&define.amd?define(["exports"],n):n((t="undefined"!=typeof globalThis?globalThis:t||self).JSONRepair={})})(this,function(t){class x extends Error{constructor(t,n){super(t+" at position "+n),this.position=n}}let r=32,e=10,i=9,f=13,a=160,g=6158,y=8192,O=8203,N=8239,J=8287,S=12288,j=65279;function k(t){return"0"<=t&&t<="9"}function C(t){return",:[]/{}()\n+".includes(t)}function m(t){return"a"<=t&&t<="z"||"A"<=t&&t<="Z"||"_"===t||"$"===t}function z(t){return"a"<=t&&t<="z"||"A"<=t&&t<="Z"||"_"===t||"$"===t||"0"<=t&&t<="9"}let E=/^(http|https|ftp|mailto|file|data|irc):\/\/$/,I=/^[A-Za-z0-9-._~:/?#@!$&'()*+;=]$/;function T(t){return",[]/{}\n+".includes(t)}function Z(t){return R(t)||n.test(t)}let n=/^[[{\w-]$/;function _(t,n){t=t.charCodeAt(n);return t===r||t===e||t===i||t===f}function F(t,n){t=t.charCodeAt(n);return t===r||t===i||t===f}function R(t){return U(t)||B(t)}function U(t){return'"'===t||"\u201c"===t||"\u201d"===t}function q(t){return'"'===t}function B(t){return"'"===t||"\u2018"===t||"\u2019"===t||"`"===t||"\u00b4"===t}function D(t){return"'"===t}function G(t,n,r){r=2<arguments.length&&void 0!==r&&r,n=t.lastIndexOf(n);return-1!==n?t.substring(0,n)+(r?"":t.substring(n+1)):t}function H(t,n){let r=t.length;if(!_(t,r-1))return t+n;for(;_(t,r-1);)r--;return t.substring(0,r)+n+t.substring(r)}let K={"\b":"\\b","\f":"\\f","\n":"\\n","\r":"\\r","\t":"\\t"},L={'"':'"',"\\":"\\","/":"/",b:"\b",f:"\f",n:"\n",r:"\r",t:"\t"};t.JSONRepairError=x,t.jsonrepair=function(h){let d=0,v="";if(n(["```","[```","{```"]),!f())throw new x("Unexpected end of json string",h.length);n(["```","```]","```}"]);var t=u(",");if(t&&b(),Z(h[d])&&/[,\n][ \t\r]*$/.test(v)){t||(v=H(v,","));{let t=!0,n=!0;for(;n;)t?t=!1:u(",")||(v=H(v,",")),n=f();v=`[\n${v=n?v:G(v,",")}\n]`}}else t&&(v=G(v,","));for(;"}"===h[d]||"]"===h[d];)d++,b();if(d>=h.length)return v;throw new x("Unexpected character "+JSON.stringify(h[d]),d);function f(){b();var t=(()=>{if("{"!==h[d])return!1;{v+="{",d++,b(),p(",")&&b();let n=!0;for(;d<h.length&&"}"!==h[d];){let t;if(n?(t=!0,n=!1):((t=u(","))||(v=H(v,",")),b()),o(),!(w()||l(!0))){"}"===h[d]||"{"===h[d]||"]"===h[d]||"["===h[d]||void 0===h[d]?v=G(v,","):(()=>{throw new x("Object key expected",d)})();break}b();var r=u(":"),e=d>=h.length,i=(r||(Z(h[d])||e?v=H(v,":"):c()),f());i||(r||e?v+="null":c())}return"}"===h[d]?(v+="}",d++):v=H(v,"}"),!0}})()||(()=>{if("["!==h[d])return!1;{v+="[",d++,b(),p(",")&&b();let t=!0;for(;d<h.length&&"]"!==h[d];){t?t=!1:u(",")||(v=H(v,",")),o();var n=f();if(!n){v=G(v,",");break}}return"]"===h[d]?(v+="]",d++):v=H(v,"]"),!0}})()||w()||(()=>{var t,n,r=d;if("-"===h[d]){if(d++,i())return s(r),!0;if(!k(h[d]))return d=r,!1}for(;k(h[d]);)d++;if("."===h[d]){if(d++,i())return s(r),!0;if(!k(h[d]))return d=r,!1;for(;k(h[d]);)d++}if("e"===h[d]||"E"===h[d]){if(d++,"-"!==h[d]&&"+"!==h[d]||d++,i())return s(r),!0;if(!k(h[d]))return d=r,!1;for(;k(h[d]);)d++}if(i()){if(d>r)return t=h.slice(r,d),n=/^0\d/.test(t),v+=n?`"${t}"`:t,!0}else d=r;return!1})()||r("true","true")||r("false","false")||r("null","null")||r("True","true")||r("False","false")||r("None","null")||l(!1)||(()=>{if("/"===h[d]){var t=d;for(d++;d<h.length&&("/"!==h[d]||"\\"===h[d-1]);)d++;return d++,v+=JSON.stringify(h.substring(t,d)),!0}})();return b(),t}function b(t){var n=!(0<arguments.length&&void 0!==t)||t;d;let r=e(n);for(;r=(r=(()=>{if("/"===h[d]&&"*"===h[d+1]){for(;d<h.length&&!((t,n)=>"*"===t[n]&&"/"===t[n+1])(h,d);)d++;d+=2}else{if("/"!==h[d]||"/"!==h[d+1])return!1;for(;d<h.length&&"\n"!==h[d];)d++}return!0})())&&e(n););d}function e(t){var n,r,e=t?_:F;let i="";for(;;){if(e(h,d))i+=h[d];else{if(n=h,r=d,!((n=n.charCodeAt(r))===a||n===g||n>=y&&n<=O||n===N||n===J||n===S||n===j))break;i+=" "}d++}return 0<i.length&&(v+=i,!0)}function n(t){if((t=>{e(!0);for(var n of t){var r=d+n.length;if(h.slice(d,r)===n)return d=r,1}})(t)){if(m(h[d]))for(;d<h.length&&z(h[d]);)d++;b()}}function u(t){return h[d]===t&&(v+=h[d],d++,!0)}function p(t){return h[d]===t&&(d++,!0)}function o(){b(),"."===h[d]&&"."===h[d+1]&&"."===h[d+2]&&(d+=3,b(),p(","))}function w(t,n){var r=0<arguments.length&&void 0!==t&&t,e=1<arguments.length&&void 0!==n?n:-1;let i="\\"===h[d];if(i&&(d++,i=!0),R(h[d])){var f=q(h[d])?q:D(h[d])?D:B(h[d])?B:U,u=d,o=v.length;let n='"';for(d++;;){if(d>=h.length)return l=$(d-1),!r&&C(h.charAt(l))?(d=u,v=v.substring(0,o),w(!0)):(n=H(n,'"'),v+=n,!0);if(d===e)return n=H(n,'"'),v+=n,!0;if(f(h[d])){var l=d,s=n.length;if(n+='"',d++,v+=n,b(!1),r||d>=h.length||C(h[d])||R(h[d])||k(h[d]))return A(),!0;var c=$(l-1),a=h.charAt(c);if(","===a)return d=u,v=v.substring(0,o),w(!1,c);if(C(a))return d=u,v=v.substring(0,o),w(!0);v=v.substring(0,o),d=l+1,n=n.substring(0,s)+"\\"+n.substring(s)}else{if(r&&T(h[d])){if(":"===h[d-1]&&E.test(h.substring(u+1,d+2)))for(;d<h.length&&I.test(h[d]);)n+=h[d],d++;return n=H(n,'"'),v+=n,A(),!0}if("\\"===h[d]){c=h.charAt(d+1);if(void 0!==L[c])n+=h.slice(d,d+2),d+=2;else if("u"===c){let t=2;for(;t<6&&/^[0-9A-Fa-f]$/.test(h[d+t]);)t++;if(6===t)n+=h.slice(d,d+6),d+=6;else{if(!(d+t>=h.length))throw a=void 0,a=h.slice(d,d+6),new x(`Invalid unicode character "${a}"`,d);d=h.length}}else n+="\n"===c?"\\n":c,d+=2}else{var g,s=h.charAt(d);if('"'===s&&"\\"!==h[d-1])n+="\\"+s;else if("\n"===(g=s)||"\r"===g||"\t"===g||"\b"===g||"\f"===g)n+=K[s];else{if(!(" "<=s))throw g=void 0,g=s,new x("Invalid character "+JSON.stringify(g),d);n+=s}d++}}i&&p("\\")}}return!1}function A(){let t=!1;for(b();"+"===h[d];){t=!0,d++,b();var n=(v=G(v,'"',!0)).length,r=w();v=r?(r=v,n=n,e=1,r.substring(0,n)+r.substring(n+e)):H(v,'"')}var e;t}function r(t,n){return h.slice(d,d+t.length)===t&&(v+=n,d+=t.length,!0)}function l(t){var n=d;if(m(h[d])){for(;d<h.length&&z(h[d]);)d++;let t=d;for(;_(h,t);)t++;if("("===h[t])return d=t+1,f(),")"===h[d]&&(d++,";"===h[d])&&d++,!0}for(;d<h.length&&!T(h[d])&&!R(h[d])&&(!t||":"!==h[d]);)d++;if(":"===h[d-1]&&E.test(h.substring(n,d+2)))for(;d<h.length&&I.test(h[d]);)d++;if(d>n){for(;_(h,d-1)&&0<d;)d--;n=h.slice(n,d);return v+="undefined"===n?"null":JSON.stringify(n),'"'===h[d]&&d++,!0}}function $(t){let n=t;for(;0<n&&_(h,n);)n--;return n}function i(){return d>=h.length||C(h[d])||_(h,d)}function s(t){v+=h.slice(t,d)+"0"}function c(){throw new x("Colon expected",d)}}});
    </script>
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

    .feature-actions {
        display: grid;
        grid-template-columns: 1fr;
        gap: 6px;
    }

    .features-panel.filter-workbench {
        padding: 10px;
        border-radius: 12px;
        background: #121a27;
        border-color: rgba(148, 163, 184, 0.14);
        box-shadow: 0 8px 18px rgba(2, 6, 23, 0.14);
    }

    .filter-workbench-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        margin-bottom: 8px;
    }

    .filter-title-row {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }

    .filter-workbench-eyebrow {
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 0.07em;
        text-transform: uppercase;
        color: #dbeafe;
    }

    .filter-summary-chip {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 5px 9px;
        border-radius: 999px;
        background: rgba(15, 23, 42, 0.84);
        border: 1px solid rgba(148, 163, 184, 0.16);
        color: #e2e8f0;
        font-size: 11px;
        font-weight: 600;
        white-space: nowrap;
    }

    .filter-mini-stats {
        display: flex;
        gap: 6px;
        flex-wrap: wrap;
        align-items: center;
    }

    .filter-mini-stat {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 8px;
        border-radius: 8px;
        background: rgba(15, 23, 42, 0.72);
        border: 1px solid rgba(148, 163, 184, 0.14);
        color: #e2e8f0;
    }

    .filter-mini-label {
        font-size: 10px;
        color: #93c5fd;
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }

    .filter-mini-stat strong {
        font-size: 11px;
        font-weight: 700;
        color: #f8fafc;
    }

    .filter-search-shell {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 8px 9px;
        background: rgba(15, 23, 42, 0.64);
        border: 1px solid rgba(148, 163, 184, 0.14);
        border-radius: 10px;
    }

    .filter-search-icon {
        color: #93c5fd;
        font-size: 13px;
    }

    .filter-search-shell input {
        flex: 1;
        min-width: 0;
        padding: 8px 10px;
        border-radius: 8px;
        border: 1px solid rgba(148, 163, 184, 0.18);
        background: rgba(2, 6, 23, 0.72);
        color: #f8fafc;
        font-size: 12px;
    }

    .filter-search-shell input:focus {
        outline: none;
        border-color: var(--accent-color, #6366f1);
        box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.18);
    }

    .filter-search-shell .toolbar-btn {
        padding: 6px 9px;
        font-size: 11px;
        gap: 5px;
    }

    .filter-search-shell .toolbar-btn i {
        font-size: 11px;
    }

    .filter-workbench-layout {
        display: grid;
        grid-template-columns: minmax(0, 1.8fr) 248px;
        gap: 10px;
        margin-top: 8px;
    }

    .filter-browser-card,
    .filter-side-card {
        display: grid;
        gap: 8px;
        padding: 10px;
        border-radius: 12px;
        background: rgba(15, 23, 42, 0.68);
        border: 1px solid rgba(148, 163, 184, 0.14);
    }

    .filter-controls-stack {
        display: grid;
        gap: 8px;
        align-content: start;
    }

    .filter-browser-toolbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }

    .filter-browser-tools {
        display: flex;
        align-items: center;
        gap: 6px;
        flex-wrap: wrap;
        justify-content: flex-end;
    }

    .filter-toolbar-inline {
        font-size: 11px;
        color: #94a3b8;
    }

    .filter-side-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        flex-wrap: wrap;
    }

    .filter-section-label {
        font-size: 10px;
        font-weight: 700;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: #93c5fd;
    }

    .filter-sort-select {
        min-width: 116px;
        padding: 6px 8px;
        border-radius: 7px;
        border: 1px solid rgba(148, 163, 184, 0.18);
        background: rgba(2, 6, 23, 0.7);
        color: #f8fafc;
        font-size: 11px;
    }

    .filter-browser-tools .toolbar-btn {
        padding: 5px 8px;
        font-size: 10px;
        gap: 4px;
    }

    .filter-browser-tools .toolbar-btn i {
        font-size: 10px;
    }

    .filter-sort-select:focus {
        outline: none;
        border-color: var(--accent-color, #6366f1);
    }

    .filter-type-row {
        display: flex;
        gap: 6px;
        flex-wrap: wrap;
        margin-top: 6px;
    }

    .type-filter-chip {
        --type-accent: rgba(148, 163, 184, 0.32);
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 9px;
        border-radius: 999px;
        background: rgba(30, 41, 59, 0.92);
        border: 1px solid var(--type-accent);
        box-shadow: inset 0 0 0 1px var(--type-accent);
        color: #e2e8f0;
        font-size: 11px;
        cursor: pointer;
    }

    .type-filter-chip:hover {
        background: rgba(38, 51, 70, 0.96);
    }

    .type-filter-chip[data-type="string"] {
        --type-accent: rgba(16, 185, 129, 0.72);
    }

    .type-filter-chip[data-type="number"] {
        --type-accent: rgba(59, 130, 246, 0.78);
    }

    .type-filter-chip[data-type="boolean"] {
        --type-accent: rgba(245, 158, 11, 0.82);
    }

    .type-filter-chip[data-type="null"] {
        --type-accent: rgba(156, 163, 175, 0.72);
    }

    .type-filter-chip[data-type="array"] {
        --type-accent: rgba(139, 92, 246, 0.8);
    }

    .type-filter-chip[data-type="object"] {
        --type-accent: rgba(236, 72, 153, 0.8);
    }

    .type-filter-chip input {
        width: 13px;
        height: 13px;
        margin: 0;
    }

    .type-filter-count {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 18px;
        height: 18px;
        padding: 0 5px;
        border-radius: 999px;
        background: rgba(59, 130, 246, 0.18);
        color: #dbeafe;
        font-size: 10px;
        font-weight: 700;
        line-height: 1;
    }

    .field-explorer-shell {
        min-height: 268px;
        max-height: 336px;
        overflow-y: auto;
        padding: 6px;
        background: rgba(2, 6, 23, 0.62);
        border: 1px solid rgba(148, 163, 184, 0.14);
        border-radius: 10px;
    }

    .field-empty-state {
        display: grid;
        place-items: center;
        gap: 6px;
        min-height: 160px;
        text-align: center;
        color: #94a3b8;
        font-size: 12px;
        line-height: 1.4;
        padding: 16px;
    }

    .field-explorer {
        list-style: none;
        display: grid;
        gap: 6px;
        padding: 0;
        margin: 0;
    }

    .field-item {
        padding: 8px 10px;
        margin: 0;
        border-radius: 10px;
        border: 1px solid rgba(148, 163, 184, 0.12);
        background: rgba(15, 23, 42, 0.92);
        gap: 8px;
        align-items: flex-start;
        font-size: 11px;
    }

    .field-item:hover {
        background: rgba(30, 41, 59, 0.98);
        color: inherit;
        border-color: rgba(99, 102, 241, 0.34);
    }

    .field-item.selected {
        border-color: rgba(99, 102, 241, 0.48);
        box-shadow: 0 0 0 1px rgba(99, 102, 241, 0.16);
    }

    .field-item .field-checkbox {
        margin-top: 2px;
        width: 14px;
        height: 14px;
    }

    .field-body {
        display: grid;
        gap: 6px;
        flex: 1;
        min-width: 0;
    }

    .field-topline {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 8px;
    }

    .field-item .field-path {
        flex: 1;
        font-size: 11px;
        color: #f8fafc;
        line-height: 1.3;
    }

    .field-presence {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 7px;
        border-radius: 999px;
        background: rgba(37, 99, 235, 0.18);
        color: #bfdbfe;
        font-size: 10px;
        font-weight: 600;
        white-space: nowrap;
    }

    .field-meta {
        display: flex;
        gap: 6px;
        flex-wrap: wrap;
        align-items: center;
    }

    .field-item .field-type,
    .field-coverage-note {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 6px;
        border-radius: 999px;
        background: rgba(30, 41, 59, 0.94);
        color: #cbd5e1;
        font-size: 10px;
    }

    .field-sample {
        font-size: 10px;
        line-height: 1.25;
        color: #94a3b8;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .field-coverage-track {
        width: 100%;
        height: 4px;
        border-radius: 999px;
        background: rgba(51, 65, 85, 0.9);
        overflow: hidden;
    }

    .field-coverage-bar {
        height: 100%;
        border-radius: inherit;
        background: linear-gradient(90deg, #10b981, #60a5fa);
    }

    .filter-selected-list {
        min-height: 42px;
        max-height: 96px;
        overflow-y: auto;
    }

    .filter-action-stack {
        gap: 8px;
    }

    .filter-depth-panel {
        display: grid;
        gap: 4px;
        margin-bottom: 0;
    }

    .filter-depth-label {
        font-size: 9px;
        color: var(--text-muted, #999);
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }

    .filter-depth-grid {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 68px;
        gap: 4px;
    }

    .filter-depth-panel select,
    .filter-depth-panel input {
        width: 100%;
        padding: 6px 7px;
        background: var(--bg-tertiary, #252525);
        border: 1px solid var(--border-color, #333);
        border-radius: 6px;
        color: var(--text-primary, #fff);
        font-size: 11px;
    }

    .filter-depth-panel select:focus,
    .filter-depth-panel input:focus {
        outline: none;
        border-color: var(--accent-color, #6366f1);
    }

    .filter-depth-hint {
        font-size: 9px;
        color: var(--text-muted, #999);
        line-height: 1.3;
    }

    .filter-tool-card {
        gap: 8px;
    }

    .filter-tool-divider {
        height: 1px;
        background: rgba(148, 163, 184, 0.12);
    }

    .filter-tool-actions .action-btn {
        padding: 8px 10px;
        font-size: 12px;
    }

    .action-btn.ghost {
        background: var(--bg-tertiary, #2a2a2a);
        color: var(--text-primary, #fff);
        border: 1px solid var(--border-color, #333);
    }

    .action-btn.ghost:hover {
        background: var(--bg-hover, #333);
        border-color: var(--accent-color, #6366f1);
    }

    .app-modal-backdrop {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.78);
        display: none;
        align-items: center;
        justify-content: center;
        padding: 24px;
        z-index: 1200;
    }

    .app-modal-backdrop.is-open {
        display: flex;
    }

    .app-modal {
        width: min(640px, 100%);
        max-height: 92vh;
        overflow-y: auto;
        background: var(--bg-secondary, #1e1e1e);
        border: 1px solid var(--border-color, #333);
        border-radius: 16px;
        box-shadow: 0 24px 80px rgba(0, 0, 0, 0.4);
    }

    .app-modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        padding: 18px 20px;
        border-bottom: 1px solid var(--border-color, #333);
    }

    .app-modal-title {
        margin: 0;
        font-size: 18px;
        color: var(--text-primary, #fff);
    }

    .app-modal-close {
        width: 36px;
        height: 36px;
        border: none;
        border-radius: 999px;
        background: var(--bg-tertiary, #252525);
        color: var(--text-primary, #fff);
        cursor: pointer;
        font-size: 20px;
        line-height: 1;
    }

    .app-modal-body {
        padding: 20px;
        display: grid;
        gap: 18px;
    }

    .compact-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        padding: 6px 9px;
        border: 1px solid rgba(148, 163, 184, 0.18);
        border-radius: 8px;
        background: rgba(30, 41, 59, 0.88);
        color: #e2e8f0;
        font-size: 11px;
        cursor: pointer;
    }

    .compact-btn:hover {
        background: rgba(51, 65, 85, 0.96);
        border-color: rgba(99, 102, 241, 0.45);
    }

    .compact-btn:disabled {
        opacity: 0.45;
        cursor: not-allowed;
    }

    .compact-btn.icon-only {
        width: 30px;
        height: 30px;
        padding: 0;
    }

    .export-builder-modal {
        width: min(1080px, 96vw);
        background:
            radial-gradient(circle at top right, rgba(16, 185, 129, 0.14), transparent 28%),
            radial-gradient(circle at top left, rgba(59, 130, 246, 0.16), transparent 34%),
            linear-gradient(180deg, rgba(15, 23, 42, 0.98), rgba(17, 24, 39, 0.97));
        border-color: rgba(148, 163, 184, 0.2);
    }

    .export-builder-body {
        gap: 12px;
    }

    /* Toolbar popover */
    .export-btn-wrap {
        position: relative;
        display: inline-flex;
    }

    .export-popover {
        position: absolute;
        top: calc(100% + 6px);
        left: 0;
        z-index: 200;
        min-width: 200px;
        padding: 6px;
        border-radius: 12px;
        border: 1px solid rgba(148, 163, 184, 0.2);
        background: rgba(15, 23, 42, 0.97);
        backdrop-filter: blur(12px);
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.5);
        display: none;
        flex-direction: column;
        gap: 3px;
    }

    .export-popover.is-open {
        display: flex;
    }

    .export-popover-label {
        padding: 4px 8px 6px;
        font-size: 10px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.07em;
        color: #64748b;
    }

    .export-popover-option {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 8px 10px;
        border-radius: 8px;
        border: 1px solid transparent;
        background: transparent;
        color: #e2e8f0;
        cursor: pointer;
        text-align: left;
        font-size: 13px;
        font-weight: 500;
        transition: background 0.1s, border-color 0.1s;
    }

    .export-popover-option:hover:not(:disabled) {
        background: rgba(99, 102, 241, 0.16);
        border-color: rgba(99, 102, 241, 0.3);
    }

    .export-popover-option:disabled {
        opacity: 0.38;
        cursor: not-allowed;
    }

    .export-popover-option-name {
        font-weight: 600;
    }

    .export-popover-stat {
        font-size: 11px;
        color: #64748b;
        white-space: nowrap;
    }

    /* Source badge in modal header */
    .export-modal-heading {
        display: flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
    }

    .export-source-badge {
        display: inline-flex;
        align-items: center;
        padding: 3px 10px;
        border-radius: 999px;
        background: rgba(99, 102, 241, 0.18);
        border: 1px solid rgba(99, 102, 241, 0.35);
        color: #a5b4fc;
        font-size: 11px;
        font-weight: 600;
        white-space: nowrap;
    }

    .export-builder-card {
        display: grid;
        gap: 8px;
        padding: 10px;
        background: rgba(15, 23, 42, 0.62);
        border: 1px solid rgba(148, 163, 184, 0.14);
        border-radius: 14px;
    }

    .export-builder-card.preview {
        gap: 8px;
    }

    .export-card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
    }

    .export-card-tools {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
        justify-content: flex-end;
    }

    /* Single clean toolbar row: search + bulk buttons */
    .export-toolbar-row {
        display: flex;
        gap: 8px;
        align-items: center;
    }

    .export-filter-search {
        display: flex;
        gap: 6px;
        align-items: center;
        flex: 1;
        min-width: 0;
    }

    .export-filter-search input {
        flex: 1;
        min-width: 0;
        padding: 7px 9px;
        border-radius: 8px;
        border: 1px solid rgba(148, 163, 184, 0.18);
        background: rgba(2, 6, 23, 0.72);
        color: #f8fafc;
        font-size: 12px;
    }

    .export-filter-search input:focus {
        outline: none;
        border-color: var(--accent-color, #6366f1);
        box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.18);
    }

    .export-filter-tools {
        display: flex;
        gap: 6px;
        flex-shrink: 0;
    }

    /* Collapsible path depth */
    .export-advanced-details {
        border-radius: 10px;
        border: 1px solid rgba(148, 163, 184, 0.12);
        background: rgba(2, 6, 23, 0.38);
        overflow: hidden;
    }

    .export-advanced-summary {
        display: flex;
        align-items: center;
        gap: 6px;
        padding: 7px 10px;
        font-size: 11px;
        font-weight: 600;
        color: #94a3b8;
        cursor: pointer;
        list-style: none;
        user-select: none;
    }

    .export-advanced-summary::-webkit-details-marker { display: none; }

    .export-advanced-summary::before {
        content: '▸';
        font-size: 10px;
        transition: transform 0.15s;
        display: inline-block;
    }

    .export-advanced-details[open] .export-advanced-summary::before {
        transform: rotate(90deg);
    }

    .export-advanced-details .filter-depth-panel {
        padding: 6px 10px 10px;
        border-top: 1px solid rgba(148, 163, 184, 0.1);
        margin: 0;
    }

    /* Footer left: stats pills + guidance hint */
    .export-footer-left {
        display: flex;
        flex-direction: column;
        gap: 4px;
    }

    .export-footer-stats {
        display: flex;
        gap: 6px;
        flex-wrap: wrap;
        align-items: center;
    }

    .export-summary-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 9px;
        border-radius: 999px;
        background: rgba(30, 41, 59, 0.92);
        border: 1px solid rgba(148, 163, 184, 0.16);
        color: #e2e8f0;
        font-size: 11px;
    }

    .export-summary-pill span {
        color: #93c5fd;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        font-size: 9px;
        font-weight: 700;
    }

    .export-columns-layout {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
        gap: 10px;
    }

    .export-column-list {
        display: grid;
        gap: 6px;
        max-height: 260px;
        overflow-y: auto;
        padding-right: 2px;
    }

    /* Available column cards */
    .export-column-item {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 7px 10px;
        border-radius: 10px;
        border: 1px solid rgba(148, 163, 184, 0.14);
        background: rgba(15, 23, 42, 0.88);
    }

    .export-column-item .export-column-main {
        flex: 1;
        min-width: 0;
        display: grid;
        gap: 2px;
    }

    .export-column-item .export-column-actions {
        flex-shrink: 0;
    }

    /* Order (selected) cards — flat single row */
    .export-column-item.selected {
        background: rgba(30, 41, 59, 0.95);
        padding: 5px 8px;
        gap: 6px;
    }

    .export-column-item.selected .export-header-input {
        flex: 1;
        min-width: 0;
    }

    .export-column-item.selected .export-transform-select {
        flex-shrink: 0;
        width: 130px;
        min-width: 0;
    }

    .export-column-order {
        width: 20px;
        height: 20px;
        flex-shrink: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 999px;
        background: rgba(59, 130, 246, 0.18);
        color: #dbeafe;
        font-size: 10px;
        font-weight: 700;
    }

    .export-column-key {
        color: #f8fafc;
        font: 11px/1.4 'Monaco', 'Menlo', monospace;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .export-column-meta {
        color: #94a3b8;
        font-size: 10px;
        line-height: 1.35;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .export-header-input {
        min-width: 0;
        padding: 5px 7px;
        border-radius: 7px;
        border: 1px solid rgba(148, 163, 184, 0.18);
        background: rgba(2, 6, 23, 0.76);
        color: #f8fafc;
        font-size: 11px;
    }

    .export-header-input:focus {
        outline: none;
        border-color: var(--accent-color, #6366f1);
        box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.16);
    }

    .export-column-actions {
        display: flex;
        align-items: center;
        gap: 3px;
    }

    .export-column-reorder {
        display: flex;
        align-items: center;
        gap: 2px;
        flex-shrink: 0;
    }

    .export-transform-select {
        padding: 5px 7px;
        border-radius: 7px;
        border: 1px solid rgba(148, 163, 184, 0.18);
        background: rgba(2, 6, 23, 0.76);
        color: #f8fafc;
        font-size: 11px;
    }

    .export-transform-select:focus {
        outline: none;
        border-color: var(--accent-color, #6366f1);
        box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.16);
    }

    .export-empty-state {
        min-height: 92px;
        display: grid;
        place-items: center;
        text-align: center;
        color: #94a3b8;
        font-size: 12px;
        padding: 14px;
        border-radius: 10px;
        border: 1px dashed rgba(148, 163, 184, 0.18);
        background: rgba(2, 6, 23, 0.46);
    }

    .export-preview-wrap {
        overflow: auto;
        border: 1px solid rgba(148, 163, 184, 0.14);
        border-radius: 12px;
        background: rgba(2, 6, 23, 0.54);
    }

    .export-preview-table {
        width: max-content;
        min-width: 100%;
        border-collapse: collapse;
        font-size: 12px;
        color: #e2e8f0;
    }

    .export-preview-table th,
    .export-preview-table td {
        padding: 9px 10px;
        border-bottom: 1px solid rgba(148, 163, 184, 0.12);
        text-align: left;
        vertical-align: top;
        white-space: nowrap;
    }

    .export-preview-table th {
        position: sticky;
        top: 0;
        background: rgba(30, 41, 59, 0.98);
        color: #f8fafc;
        font-weight: 700;
    }

    .export-preview-heading {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        min-width: 0;
    }

    .export-preview-heading-label {
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .export-preview-sort-buttons {
        display: inline-flex;
        align-items: center;
        gap: 3px;
        flex-shrink: 0;
    }

    .export-preview-sort-btn {
        width: 22px;
        height: 22px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid rgba(148, 163, 184, 0.18);
        border-radius: 7px;
        background: rgba(15, 23, 42, 0.74);
        color: #cbd5e1;
        cursor: pointer;
        padding: 0;
    }

    .export-preview-sort-btn:hover {
        border-color: rgba(99, 102, 241, 0.45);
        background: rgba(30, 41, 59, 0.98);
        color: #f8fafc;
    }

    .export-preview-sort-btn.is-active {
        border-color: rgba(59, 130, 246, 0.52);
        background: rgba(37, 99, 235, 0.22);
        color: #dbeafe;
    }

    .export-preview-table td {
        max-width: 240px;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .values-extractor-modal {
        width: min(760px, 100%);
        background:
            radial-gradient(circle at top right, rgba(59, 130, 246, 0.16), transparent 34%),
            radial-gradient(circle at top left, rgba(16, 185, 129, 0.12), transparent 28%),
            linear-gradient(180deg, rgba(15, 23, 42, 0.98), rgba(17, 24, 39, 0.96));
        border-color: rgba(148, 163, 184, 0.18);
    }

    .values-extractor-modal .app-modal-header {
        background: linear-gradient(135deg, rgba(59, 130, 246, 0.12), rgba(16, 185, 129, 0.08));
        border-bottom-color: rgba(148, 163, 184, 0.16);
    }

    .values-extractor-modal .app-modal-title {
        font-size: 20px;
        letter-spacing: 0.01em;
    }

    .values-extractor-body {
        gap: 16px;
    }

    .values-extractor-card {
        padding: 16px;
        background: rgba(15, 23, 42, 0.56);
        border: 1px solid rgba(148, 163, 184, 0.16);
        border-radius: 16px;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .values-options-grid {
        display: grid;
        grid-template-columns: minmax(0, 1.15fr) minmax(240px, 0.85fr);
        gap: 14px;
    }

    .values-toggles {
        align-content: start;
    }

    .app-modal-copy {
        margin: 0;
        color: var(--text-muted, #999);
        font-size: 13px;
        line-height: 1.5;
    }

    .modal-section {
        display: grid;
        gap: 10px;
    }

    .modal-label {
        font-size: 12px;
        font-weight: 600;
        color: var(--text-primary, #fff);
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }

    .modal-option-list {
        display: grid;
        gap: 10px;
    }

    .modal-option-card {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        padding: 14px 16px;
        background: var(--bg-tertiary, #252525);
        border: 1px solid var(--border-color, #333);
        border-radius: 12px;
        cursor: pointer;
    }

    .modal-option-card.is-selected,
    .modal-option-card:has(input:checked) {
        border-color: var(--accent-color, #6366f1);
        background: rgba(99, 102, 241, 0.16);
    }

    .modal-option-card.is-disabled {
        opacity: 0.45;
        cursor: not-allowed;
    }

    .modal-option-card input {
        margin-top: 2px;
    }

    .modal-option-content {
        display: grid;
        gap: 4px;
    }

    .modal-option-title {
        font-size: 14px;
        font-weight: 600;
        color: var(--text-primary, #fff);
    }

    .modal-option-description {
        font-size: 12px;
        color: var(--text-muted, #999);
        line-height: 1.45;
    }

    .modal-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }

    .modal-field {
        display: grid;
        gap: 6px;
    }

    .modal-field label,
    .modal-inline-toggle span {
        font-size: 12px;
        color: var(--text-muted, #999);
    }

    .modal-field input,
    .modal-field select {
        width: 100%;
        padding: 10px 12px;
        background: var(--bg-tertiary, #252525);
        border: 1px solid var(--border-color, #333);
        border-radius: 8px;
        color: var(--text-primary, #fff);
        font-size: 13px;
    }

    .modal-field input:focus,
    .modal-field select:focus {
        outline: none;
        border-color: var(--accent-color, #6366f1);
    }

    .modal-inline-toggle {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 10px 12px;
        background: var(--bg-tertiary, #252525);
        border: 1px solid var(--border-color, #333);
        border-radius: 8px;
    }

    .modal-inline-toggle input {
        width: 16px;
        height: 16px;
        margin: 0;
    }

    .selected-fields-list {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        padding: 8px;
        background: rgba(15, 23, 42, 0.72);
        border: 1px solid rgba(148, 163, 184, 0.14);
        border-radius: 10px;
        min-height: 40px;
    }

    .selected-field-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 8px;
        border-radius: 999px;
        background: rgba(16, 185, 129, 0.14);
        color: #a7f3d0;
        font-size: 11px;
        font-family: 'Monaco', 'Menlo', monospace;
    }

    .selected-field-pill.empty {
        background: transparent;
        color: var(--text-muted, #999);
        padding: 0;
    }

    .values-preview-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 12px;
        flex-wrap: wrap;
    }

    .values-preview-meta {
        display: grid;
        gap: 4px;
    }

    .values-preview-tools {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        justify-content: flex-end;
    }

    .values-preview-tools .action-btn,
    .values-footer > .action-btn,
    .values-footer .modal-actions-group .action-btn {
        width: auto;
        min-width: 140px;
    }

    .values-preview-output {
        width: 100%;
        min-height: 220px;
        resize: vertical;
        padding: 14px;
        background: #0b1220;
        border: 1px solid rgba(96, 165, 250, 0.18);
        border-radius: 12px;
        color: #e5eefc;
        font: 12px/1.5 'Monaco', 'Menlo', monospace;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .values-preview-output:focus {
        outline: none;
        border-color: var(--accent-color, #6366f1);
    }

    .values-footer {
        display: flex;
        justify-content: space-between;
        align-items: end;
        gap: 16px;
        flex-wrap: wrap;
    }

    .values-destination {
        display: grid;
        gap: 8px;
        justify-items: end;
    }

    .values-destination-label {
        font-size: 11px;
        color: var(--text-muted, #999);
        text-transform: uppercase;
        letter-spacing: 0.08em;
    }

    .modal-actions.spread {
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
    }

    .modal-actions-group {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        justify-content: flex-end;
    }

    .modal-hint {
        font-size: 12px;
        color: var(--text-muted, #999);
        line-height: 1.4;
    }

    .modal-actions {
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        padding-top: 4px;
    }

    .modal-actions .action-btn {
        width: auto;
        min-width: 140px;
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

        .filter-workbench-header {
            flex-direction: column;
            align-items: stretch;
        }

        .filter-search-shell,
        .filter-browser-toolbar {
            flex-wrap: wrap;
        }

        .filter-mini-stats {
            width: 100%;
        }

        .filter-workbench-layout {
            grid-template-columns: 1fr;
        }

        .field-explorer-shell {
            max-height: 340px;
        }

        .modal-grid {
            grid-template-columns: 1fr;
        }

        .values-options-grid {
            grid-template-columns: 1fr;
        }

        .filter-depth-grid {
            grid-template-columns: 1fr;
        }

        .export-columns-layout {
            grid-template-columns: 1fr;
        }

        .export-filter-tools {
            flex-wrap: wrap;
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

        .filter-search-shell {
            align-items: stretch;
        }

        .filter-mini-stats {
            gap: 6px;
        }

        .filter-summary-chip,
        .filter-sort-select,
        .filter-search-shell .toolbar-btn,
        .filter-action-stack .action-btn {
            width: 100%;
        }

        .field-topline {
            flex-direction: column;
            align-items: stretch;
        }

        .values-footer {
            align-items: stretch;
        }

        .values-destination {
            width: 100%;
            justify-items: stretch;
        }

        .values-preview-tools,
        .values-footer .modal-actions-group {
            width: 100%;
        }

        .values-preview-tools .action-btn,
        .values-footer .action-btn {
            flex: 1;
            min-width: 0;
        }

        .export-builder-toolbar .compact-btn {
            flex: 1 1 calc(50% - 5px);
        }

    }

    @media (max-width: 480px) {
        .filter-mini-stat {
            width: calc(50% - 4px);
            justify-content: space-between;
        }

        .filter-search-shell {
            flex-direction: column;
        }

        .filter-search-icon {
            display: none;
        }

        .actions-panel .action-btn {
            min-width: calc(50% - 6px);
            width: auto;
            padding: 10px;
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
    <div class="features-panel filter-workbench">
        <div class="filter-workbench-header">
            <div class="filter-title-row">
                <span class="filter-workbench-eyebrow">Filter</span>
                <div class="filter-summary-chip" id="filterSelectionHeadline">0 selected</div>
            </div>
            <div class="filter-mini-stats">
                <div class="filter-mini-stat">
                    <span class="filter-mini-label">Shape</span>
                    <strong id="filterShapeValue">Empty</strong>
                </div>
                <div class="filter-mini-stat">
                    <span class="filter-mini-label">Fields</span>
                    <strong id="filterFieldsValue">0</strong>
                </div>
                <div class="filter-mini-stat">
                    <span class="filter-mini-label">Visible</span>
                    <strong id="filterVisibleValue">0</strong>
                </div>
                <div class="filter-mini-stat">
                    <span class="filter-mini-label">Sparse</span>
                    <strong id="filterSparseValue">0</strong>
                </div>
            </div>
        </div>

        <div class="filter-search-shell">
            <i class="fas fa-diagram-project filter-search-icon"></i>
            <input type="text" id="fieldFilterSearch" placeholder="Search fields" />
            <select id="fieldSortMode" class="filter-sort-select">
                <option value="coverage">Coverage</option>
                <option value="frequency">Frequency</option>
                <option value="path">Path</option>
            </select>
            <button class="toolbar-btn" id="clearFieldSearchBtn" type="button">
                <i class="fas fa-times"></i> Clear
            </button>
            <button class="toolbar-btn" id="selectAllFieldsBtn" type="button">
                <i class="fas fa-check-double"></i> Select
            </button>
            <button class="toolbar-btn" id="clearFieldsBtn" type="button">
                <i class="fas fa-times"></i> Reset
            </button>
        </div>

        <div class="filter-workbench-layout">
            <section class="filter-browser-card">
                <div class="filter-browser-toolbar">
                    <span class="filter-section-label">Fields</span>
                    <div class="filter-browser-tools">
                        <span class="filter-toolbar-inline" id="fieldBrowserCopy">Load JSON</span>
                        <button class="toolbar-btn" id="selectAllTypesBtn" type="button">
                            <i class="fas fa-check-square"></i> All types
                        </button>
                        <button class="toolbar-btn" id="clearTypesBtn" type="button">
                            <i class="fas fa-square"></i> No types
                        </button>
                    </div>
                </div>

                <div class="filter-type-row">
                    <label class="type-filter-chip" data-type="string">
                        <input type="checkbox" class="type-filter" value="string" checked />
                        <span>String</span>
                        <span class="type-filter-count" data-type-count="string">0</span>
                    </label>
                    <label class="type-filter-chip" data-type="object">
                        <input type="checkbox" class="type-filter" value="object" checked />
                        <span>Object</span>
                        <span class="type-filter-count" data-type-count="object">0</span>
                    </label>
                    <label class="type-filter-chip" data-type="array">
                        <input type="checkbox" class="type-filter" value="array" checked />
                        <span>Array</span>
                        <span class="type-filter-count" data-type-count="array">0</span>
                    </label>
                    <label class="type-filter-chip" data-type="number">
                        <input type="checkbox" class="type-filter" value="number" checked />
                        <span>Number</span>
                        <span class="type-filter-count" data-type-count="number">0</span>
                    </label>
                    <label class="type-filter-chip" data-type="boolean">
                        <input type="checkbox" class="type-filter" value="boolean" checked />
                        <span>Boolean</span>
                        <span class="type-filter-count" data-type-count="boolean">0</span>
                    </label>
                    <label class="type-filter-chip" data-type="null">
                        <input type="checkbox" class="type-filter" value="null" checked />
                        <span>Null</span>
                        <span class="type-filter-count" data-type-count="null">0</span>
                    </label>
                </div>

                <div id="fieldExplorer" class="field-explorer-shell">
                    <div class="field-empty-state">
                        <i class="fas fa-info-circle"></i>
                        <span>Load JSON.</span>
                    </div>
                </div>
            </section>

            <aside class="filter-controls-stack">
                <section class="filter-side-card filter-tool-card">
                    <div class="filter-side-header">
                        <span class="filter-section-label">Selected</span>
                        <span class="filter-toolbar-inline" id="filterSelectedCopy">None</span>
                    </div>
                    <div class="selected-fields-list filter-selected-list" id="filterSelectedFieldsPreview">
                        <span class="selected-field-pill empty">No fields.</span>
                    </div>
                    <div class="filter-tool-divider"></div>
                    <span class="filter-section-label">Depth</span>
                    <div class="filter-depth-panel">
                        <label class="filter-depth-label" for="filterDepthMode">Mode</label>
                        <div class="filter-depth-grid">
                            <select id="filterDepthMode">
                                <option value="root">Root to fields</option>
                                <option value="parents">N parents from fields</option>
                                <option value="afterRoot">Starting N parents after root</option>
                            </select>
                            <input type="number" id="filterParentDepth" min="0" step="1" value="0" disabled />
                        </div>
                        <div class="filter-depth-hint" id="filterDepthHint">Keep the full path.</div>
                    </div>
                    <div class="feature-actions filter-action-stack filter-tool-actions">
                        <button class="action-btn" id="applyFilterBtn" type="button">
                            <i class="fas fa-filter"></i> Apply
                        </button>
                        <button class="action-btn ghost" id="valuesExtractorBtn" type="button">
                            <i class="fas fa-list-ol"></i> Extract
                        </button>
                    </div>
                </section>
            </aside>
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
            <div class="export-btn-wrap" id="exportBtnWrap">
                <button class="action-btn danger" id="exportExcelBtn" title="Build and export a CSV">
                    <i class="fas fa-file-csv"></i> Export CSV
                </button>
                <div class="export-popover" id="exportPopover" role="menu" aria-hidden="true">
                    <div class="export-popover-label">Export from</div>
                    <button type="button" class="export-popover-option" id="exportPopoverSource" role="menuitem">
                        <span class="export-popover-option-name">Left JSON</span>
                        <span class="export-popover-stat" id="exportPopoverSourceStat"></span>
                    </button>
                    <button type="button" class="export-popover-option" id="exportPopoverOutput" role="menuitem">
                        <span class="export-popover-option-name">Right JSON</span>
                        <span class="export-popover-stat" id="exportPopoverOutputStat"></span>
                    </button>
                </div>
            </div>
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

    <div class="app-modal-backdrop" id="exportModalBackdrop" aria-hidden="true">
        <div class="app-modal export-builder-modal" role="dialog" aria-modal="true" aria-labelledby="exportModalTitle">
            <div class="app-modal-header">
                <div class="export-modal-heading">
                    <h2 class="app-modal-title" id="exportModalTitle">Export CSV</h2>
                    <span class="export-source-badge" id="exportSourceLabel">Left JSON</span>
                </div>
                <button type="button" class="app-modal-close" id="closeExportModal" aria-label="Close export modal">&times;</button>
            </div>
            <div class="app-modal-body export-builder-body">
                <span hidden>
                    <input type="radio" name="exportTarget" value="source" checked />
                    <input type="radio" name="exportTarget" value="output" />
                </span>

                <div class="export-builder-card">
                    <div class="export-card-header">
                        <div class="modal-label">Fields <span class="modal-hint" id="exportAvailableCopy"></span></div>
                        <div class="export-filter-tools">
                            <button type="button" class="compact-btn" id="exportSelectVisibleColumnsBtn">Visible</button>
                            <button type="button" class="compact-btn" id="exportSelectAllColumnsBtn">All</button>
                            <button type="button" class="compact-btn" id="exportClearColumnsBtn">None</button>
                        </div>
                    </div>
                    <div class="export-filter-search">
                        <input type="text" id="exportColumnSearch" placeholder="Search fields…" />
                        <button type="button" class="compact-btn" id="clearExportColumnSearchBtn">Clear</button>
                    </div>
                    <details class="export-advanced-details">
                        <summary class="export-advanced-summary">Path Depth</summary>
                        <div class="filter-depth-panel">
                            <div class="filter-depth-grid">
                                <select id="exportDepthMode">
                                    <option value="root">Root to fields</option>
                                    <option value="parents">N parents from fields</option>
                                    <option value="afterRoot">Starting N parents after root</option>
                                </select>
                                <input type="number" id="exportParentDepth" min="0" value="0" />
                            </div>
                            <div class="filter-depth-hint" id="exportDepthHint">Keep the full path.</div>
                        </div>
                    </details>
                    <div class="export-columns-layout">
                        <div class="modal-section">
                            <div class="export-card-header">
                                <div class="modal-label">Available</div>
                            </div>
                            <div class="export-column-list" id="exportAvailableColumns">
                                <div class="export-empty-state">No fields found.</div>
                            </div>
                        </div>
                        <div class="modal-section">
                            <div class="export-card-header">
                                <div class="modal-label">Selected order</div>
                                <div class="export-card-tools">
                                    <button type="button" class="compact-btn" id="exportResetOrderBtn">Reset</button>
                                </div>
                            </div>
                            <div class="export-column-list" id="exportSelectedColumns">
                                <div class="export-empty-state">Select at least one field.</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="export-builder-card preview">
                    <div class="export-card-header">
                        <div class="modal-label">Preview</div>
                        <div class="modal-hint" id="exportPreviewCopy">Select fields to preview.</div>
                    </div>
                    <div class="export-preview-wrap" id="exportPreviewWrap">
                        <div class="export-empty-state">Select at least one field to preview the CSV layout.</div>
                    </div>
                </div>

                <div class="modal-actions spread">
                    <div class="export-footer-left">
                        <div class="export-footer-stats">
                            <div class="export-summary-pill"><span>Rows</span><strong id="exportRowCount">0</strong></div>
                            <div class="export-summary-pill"><span>Selected</span><strong id="exportSelectedCount">0</strong></div>
                        </div>
                        <span class="modal-hint" id="exportModalHint">Select at least one field to export.</span>
                    </div>
                    <div class="modal-actions-group">
                        <button type="button" class="action-btn secondary" id="cancelExportBtn">Cancel</button>
                        <button type="button" class="action-btn success" id="confirmExportBtn">
                            <i class="fas fa-file-csv"></i> Export CSV
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="app-modal-backdrop" id="valuesExtractorModalBackdrop" aria-hidden="true">
        <div class="app-modal values-extractor-modal" role="dialog" aria-modal="true" aria-labelledby="valuesExtractorModalTitle">
            <div class="app-modal-header">
                <h2 class="app-modal-title" id="valuesExtractorModalTitle">Values Extractor</h2>
                <button type="button" class="app-modal-close" id="closeValuesExtractorModal" aria-label="Close values extractor modal">&times;</button>
            </div>
            <div class="app-modal-body values-extractor-body">
                <p class="app-modal-copy">Use the checked fields from the field explorer and preview only their values here. From the preview, you can copy the result or send it to the left or right editor.</p>
                <div class="modal-section values-extractor-card">
                    <div class="modal-label">Selected Fields</div>
                    <div class="selected-fields-list" id="selectedFieldsList">
                        <span class="selected-field-pill empty">Select one or more fields to extract their values.</span>
                    </div>
                </div>
                <div class="modal-section values-extractor-card">
                    <div class="modal-label">Output Format</div>
                    <div class="modal-option-list">
                        <label class="modal-option-card">
                            <input type="radio" name="valuesOutputMode" value="text" checked />
                            <span class="modal-option-content">
                                <span class="modal-option-title">Separated values</span>
                                <span class="modal-option-description">Join all extracted values into a single text result using the separator you choose.</span>
                            </span>
                        </label>
                        <label class="modal-option-card">
                            <input type="radio" name="valuesOutputMode" value="json" />
                            <span class="modal-option-content">
                                <span class="modal-option-title">JSON array</span>
                                <span class="modal-option-description">Return a valid JSON array with every extracted value preserved as JSON data.</span>
                            </span>
                        </label>
                    </div>
                </div>
                <div class="values-options-grid">
                    <div class="modal-section values-extractor-card">
                        <div class="modal-label">Separator</div>
                        <div class="modal-field">
                            <label for="valuesSeparatorInput">Separated values only</label>
                            <input type="text" id="valuesSeparatorInput" value=", " />
                            <span class="modal-hint">Use `\\n` for a new line or `\\t` for tabs.</span>
                        </div>
                    </div>
                    <div class="modal-section values-extractor-card values-toggles">
                        <div class="modal-label">Formatting</div>
                        <label class="modal-inline-toggle" for="valuesQuotedInput">
                            <input type="checkbox" id="valuesQuotedInput" />
                            <span>Wrap each value in quotes</span>
                        </label>
                        <label class="modal-inline-toggle" for="valuesUnwrapArraysInput">
                            <input type="checkbox" id="valuesUnwrapArraysInput" />
                            <span>Unwrap arrays into one value list</span>
                        </label>
                    </div>
                </div>
                <div class="modal-section values-extractor-card">
                    <div class="values-preview-header">
                        <div class="values-preview-meta">
                            <div class="modal-label">Preview</div>
                            <span class="modal-hint" id="valuesPreviewMeta">Preview updates from the selected fields.</span>
                        </div>
                        <div class="values-preview-tools">
                            <button type="button" class="action-btn secondary" id="copyValuesPreviewBtn" disabled>
                                <i class="fas fa-copy"></i> Copy Preview
                            </button>
                        </div>
                    </div>
                    <textarea id="valuesPreviewOutput" class="values-preview-output" readonly placeholder="Choose fields and options to preview extracted values."></textarea>
                </div>
                <div class="values-footer">
                    <button type="button" class="action-btn secondary" id="cancelValuesExtractorBtn">Close</button>
                    <div class="values-destination">
                        <span class="values-destination-label">Send Preview To</span>
                        <div class="modal-actions-group">
                            <button type="button" class="action-btn secondary" id="sendValuesLeftBtn" disabled>
                                <i class="fas fa-arrow-left"></i> Left Editor
                            </button>
                            <button type="button" class="action-btn secondary" id="sendValuesRightBtn" disabled>
                                <i class="fas fa-arrow-right"></i> Right Editor
                            </button>
                        </div>
                    </div>
                </div>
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
    const fieldFilterSearch = document.getElementById('fieldFilterSearch');
    const clearFieldSearchBtn = document.getElementById('clearFieldSearchBtn');
    const fieldSortMode = document.getElementById('fieldSortMode');
    const sourceSearch = document.getElementById('sourceSearch');
    const outputSearch = document.getElementById('outputSearch');
    const sourceFoldAllBtn = document.getElementById('sourceFoldAllBtn');
    const sourceUnfoldAllBtn = document.getElementById('sourceUnfoldAllBtn');
    const outputFoldAllBtn = document.getElementById('outputFoldAllBtn');
    const outputUnfoldAllBtn = document.getElementById('outputUnfoldAllBtn');
    const selectAllFieldsBtn = document.getElementById('selectAllFieldsBtn');
    const clearFieldsBtn = document.getElementById('clearFieldsBtn');
    const selectAllTypesBtn = document.getElementById('selectAllTypesBtn');
    const clearTypesBtn = document.getElementById('clearTypesBtn');
    const filterDepthMode = document.getElementById('filterDepthMode');
    const filterParentDepth = document.getElementById('filterParentDepth');
    const filterDepthHint = document.getElementById('filterDepthHint');
    const applyFilterBtn = document.getElementById('applyFilterBtn');
    const valuesExtractorBtn = document.getElementById('valuesExtractorBtn');
    const filterSelectionHeadline = document.getElementById('filterSelectionHeadline');
    const fieldBrowserCopy = document.getElementById('fieldBrowserCopy');
    const filterSelectedFieldsPreview = document.getElementById('filterSelectedFieldsPreview');
    const filterShapeValue = document.getElementById('filterShapeValue');
    const filterFieldsValue = document.getElementById('filterFieldsValue');
    const filterVisibleValue = document.getElementById('filterVisibleValue');
    const filterSelectedCopy = document.getElementById('filterSelectedCopy');
    const filterSparseValue = document.getElementById('filterSparseValue');
    const typeFilters = document.querySelectorAll('.type-filter');
    const typeFilterCountEls = document.querySelectorAll('[data-type-count]');
    const exportModalBackdrop = document.getElementById('exportModalBackdrop');
    const closeExportModal = document.getElementById('closeExportModal');
    const cancelExportBtn = document.getElementById('cancelExportBtn');
    const confirmExportBtn = document.getElementById('confirmExportBtn');
    const exportBtnWrap = document.getElementById('exportBtnWrap');
    const exportPopover = document.getElementById('exportPopover');
    const exportPopoverSource = document.getElementById('exportPopoverSource');
    const exportPopoverOutput = document.getElementById('exportPopoverOutput');
    const exportPopoverSourceStat = document.getElementById('exportPopoverSourceStat');
    const exportPopoverOutputStat = document.getElementById('exportPopoverOutputStat');
    const exportSourceLabel = document.getElementById('exportSourceLabel');
    const exportRowCount = document.getElementById('exportRowCount');
    const exportSelectedCount = document.getElementById('exportSelectedCount');
    const exportColumnSearch = document.getElementById('exportColumnSearch');
    const clearExportColumnSearchBtn = document.getElementById('clearExportColumnSearchBtn');
    const exportDepthMode = document.getElementById('exportDepthMode');
    const exportParentDepth = document.getElementById('exportParentDepth');
    const exportDepthHint = document.getElementById('exportDepthHint');
    const exportSelectVisibleColumnsBtn = document.getElementById('exportSelectVisibleColumnsBtn');
    const exportSelectAllColumnsBtn = document.getElementById('exportSelectAllColumnsBtn');
    const exportClearColumnsBtn = document.getElementById('exportClearColumnsBtn');
    const exportResetOrderBtn = document.getElementById('exportResetOrderBtn');
    const exportAvailableCopy = document.getElementById('exportAvailableCopy');
    const exportAvailableColumns = document.getElementById('exportAvailableColumns');
    const exportSelectedColumns = document.getElementById('exportSelectedColumns');
    const exportPreviewCopy = document.getElementById('exportPreviewCopy');
    const exportPreviewWrap = document.getElementById('exportPreviewWrap');
    const exportModalHint = document.getElementById('exportModalHint');
    const valuesExtractorModalBackdrop = document.getElementById('valuesExtractorModalBackdrop');
    const closeValuesExtractorModal = document.getElementById('closeValuesExtractorModal');
    const cancelValuesExtractorBtn = document.getElementById('cancelValuesExtractorBtn');
    const selectedFieldsList = document.getElementById('selectedFieldsList');
    const valuesOutputModeInputs = document.querySelectorAll('input[name="valuesOutputMode"]');
    const valuesSeparatorInput = document.getElementById('valuesSeparatorInput');
    const valuesQuotedInput = document.getElementById('valuesQuotedInput');
    const valuesUnwrapArraysInput = document.getElementById('valuesUnwrapArraysInput');
    const valuesPreviewMeta = document.getElementById('valuesPreviewMeta');
    const valuesPreviewOutput = document.getElementById('valuesPreviewOutput');
    const copyValuesPreviewBtn = document.getElementById('copyValuesPreviewBtn');
    const sendValuesLeftBtn = document.getElementById('sendValuesLeftBtn');
    const sendValuesRightBtn = document.getElementById('sendValuesRightBtn');

    // Feature panel state
    let selectedFields = new Set();
    let analyzedFields = [];
    let visibleFields = [];
    let fieldAnalysisSummary = null;
    let sourceValidationMode = 'json';
    let outputValidationMode = 'json';
    let exportBuilderState = {
        currentTarget: 'source',
        datasets: {
            source: null,
            output: null
        },
        targetSelections: {
            source: {
                signature: '',
                fields: [],
                transformers: {},
                labels: {},
                rowSort: { path: '', direction: '' },
                initialized: false
            },
            output: {
                signature: '',
                fields: [],
                transformers: {},
                labels: {},
                rowSort: { path: '', direction: '' },
                initialized: false
            }
        }
    };
    let valuesPreviewState = {
        values: [],
        content: '',
        isJson: false,
        count: 0,
        ready: false
    };

    const EXPORT_TRANSFORMERS = [
        { id: 'none', label: 'As is' },
        { id: 'trim', label: 'Trim' },
        { id: 'lowercase', label: 'Lowercase' },
        { id: 'uppercase', label: 'Uppercase' },
        { id: 'titlecase', label: 'Title Case' },
        { id: 'sentencecase', label: 'Sentence case' },
        { id: 'slugify', label: 'Slugify' },
        { id: 'yesno', label: 'Yes / No' },
        { id: 'onezero', label: '1 / 0' },
        { id: 'tonumber', label: 'To number' },
        { id: 'integer', label: 'To integer' },
        { id: 'fixed2', label: '2 decimals' },
        { id: 'dateonly', label: 'Date only' },
        { id: 'datetimeutc', label: 'DateTime UTC' },
        { id: 'yearmonth', label: 'Year-Month' },
        { id: 'unixseconds', label: 'Unix sec -> ISO' },
        { id: 'unixmilliseconds', label: 'Unix ms -> ISO' },
        { id: 'parsejson', label: 'Parse JSON string' },
        { id: 'flattenarray', label: 'Flatten array' },
        { id: 'joincomma', label: 'Join array (,)' },
        { id: 'joinpipe', label: 'Join array (|)' },
        { id: 'countitems', label: 'Count items' }
    ];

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
            syncEditorValidationMode('source');
            updateSourceStatus();
            updateFieldExplorer(); // Update field explorer
        });

        outputEditor.onDidChangeModelContent(() => {
            syncEditorValidationMode('output');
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
        fieldFilterSearch.addEventListener('input', debounce(updateFieldExplorer, 160));
        clearFieldSearchBtn.addEventListener('click', () => {
            fieldFilterSearch.value = '';
            updateFieldExplorer();
            fieldFilterSearch.focus();
        });
        fieldSortMode.addEventListener('change', updateFieldExplorer);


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
            visibleFields.forEach(field => {
                selectedFields.add(field.path);
            });
            document.querySelectorAll('.field-checkbox').forEach(cb => {
                cb.checked = true;
                cb.closest('.field-item')?.classList.add('selected');
            });
            updateFieldSelection();
        });

        clearFieldsBtn.addEventListener('click', () => {
            document.querySelectorAll('.field-checkbox').forEach(cb => {
                cb.checked = false;
                cb.closest('.field-item')?.classList.remove('selected');
            });
            selectedFields.clear();
            updateFieldSelection();
        });

        selectAllTypesBtn.addEventListener('click', () => {
            typeFilters.forEach(filter => {
                filter.checked = true;
            });
            updateFieldExplorer();
        });

        clearTypesBtn.addEventListener('click', () => {
            typeFilters.forEach(filter => {
                filter.checked = false;
            });
            updateFieldExplorer();
        });

        // Type filter handlers
        typeFilters.forEach(filter => {
            filter.addEventListener('change', () => {
                updateFieldExplorer();
            });
        });

        filterDepthMode.addEventListener('change', updateFilterDepthControls);
        filterParentDepth.addEventListener('input', updateFilterDepthControls);
        updateFilterDepthControls();
        exportDepthMode.addEventListener('change', () => {
            updateExportDepthControls();
            renderExportBuilder();
        });
        exportParentDepth.addEventListener('input', () => {
            updateExportDepthControls();
            renderExportBuilder();
        });
        updateExportDepthControls();

        // Apply filter button
        applyFilterBtn.addEventListener('click', applyFieldFilter);

        valuesExtractorBtn.addEventListener('click', openValuesExtractorModal);
        exportExcelBtn.addEventListener('click', openExportPopover);
        exportPopoverSource.addEventListener('click', () => openExportModalWithTarget('source'));
        exportPopoverOutput.addEventListener('click', () => openExportModalWithTarget('output'));
        closeExportModal.addEventListener('click', () => closeModal(exportModalBackdrop));
        cancelExportBtn.addEventListener('click', () => closeModal(exportModalBackdrop));
        confirmExportBtn.addEventListener('click', confirmExport);
        exportColumnSearch.addEventListener('input', debounce(renderExportBuilder, 120));
        clearExportColumnSearchBtn.addEventListener('click', () => {
            exportColumnSearch.value = '';
            renderExportBuilder();
            exportColumnSearch.focus();
        });
        exportSelectVisibleColumnsBtn.addEventListener('click', selectVisibleExportColumns);
        exportSelectAllColumnsBtn.addEventListener('click', selectAllExportColumns);
        exportClearColumnsBtn.addEventListener('click', clearExportColumns);
        exportResetOrderBtn.addEventListener('click', resetExportColumnOrder);
        exportAvailableColumns.addEventListener('click', handleExportAvailableListClick);
        exportSelectedColumns.addEventListener('click', handleExportSelectedListClick);
        exportSelectedColumns.addEventListener('input', handleExportSelectedListInput);
        exportSelectedColumns.addEventListener('change', handleExportSelectedListChange);
        exportPreviewWrap.addEventListener('click', handleExportPreviewClick);
        closeValuesExtractorModal.addEventListener('click', () => closeModal(valuesExtractorModalBackdrop));
        cancelValuesExtractorBtn.addEventListener('click', () => closeModal(valuesExtractorModalBackdrop));
        copyValuesPreviewBtn.addEventListener('click', copyValuesPreview);
        sendValuesLeftBtn.addEventListener('click', () => sendValuesPreview('source'));
        sendValuesRightBtn.addEventListener('click', () => sendValuesPreview('output'));

        valuesOutputModeInputs.forEach(input => {
            input.addEventListener('change', () => {
                updateValuesExtractorControls();
                syncModalOptionSelection('valuesOutputMode');
                renderValuesPreviewFromState();
            });
        });

        valuesSeparatorInput.addEventListener('input', renderValuesPreviewFromState);
        valuesQuotedInput.addEventListener('change', renderValuesPreviewFromState);
        valuesUnwrapArraysInput.addEventListener('change', renderValuesPreviewFromState);

        [exportModalBackdrop, valuesExtractorModalBackdrop].forEach(backdrop => {
            backdrop.addEventListener('click', (event) => {
                if (event.target === backdrop) {
                    closeModal(backdrop);
                }
            });
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closeExportPopover();
                closeModal(exportModalBackdrop);
                closeModal(valuesExtractorModalBackdrop);
            }
        });

        document.addEventListener('click', (event) => {
            if (exportBtnWrap && !exportBtnWrap.contains(event.target)) {
                closeExportPopover();
            }
        });
    }

    function openModal(backdrop) {
        backdrop.classList.add('is-open');
        backdrop.setAttribute('aria-hidden', 'false');
    }

    function closeModal(backdrop) {
        backdrop.classList.remove('is-open');
        backdrop.setAttribute('aria-hidden', 'true');
    }

    function syncModalOptionSelection(groupName) {
        document.querySelectorAll(`input[name="${groupName}"]`).forEach(input => {
            const card = input.closest('.modal-option-card, .export-source-option');
            if (card) {
                card.classList.toggle('is-selected', input.checked);
            }
        });
    }

    function isValidJsonString(value) {
        try {
            JSON.parse(value);
            return true;
        } catch (error) {
            return false;
        }
    }

    function setEditorLanguage(editor, isJson) {
        const model = editor ? editor.getModel() : null;
        if (model && typeof monaco !== 'undefined') {
            monaco.editor.setModelLanguage(model, isJson ? 'json' : 'plaintext');
        }
    }

    function syncEditorValidationMode(target) {
        const editor = target === 'source' ? sourceEditor : outputEditor;
        if (!editor) {
            return;
        }

        const content = editor.getValue().trim();
        const currentMode = target === 'source' ? sourceValidationMode : outputValidationMode;

        if (currentMode === 'text' && content && isValidJsonString(content)) {
            if (target === 'source') {
                sourceValidationMode = 'json';
            } else {
                outputValidationMode = 'json';
            }
            setEditorLanguage(editor, true);
        }
    }

    function updateFilterDepthControls() {
        const depthMode = filterDepthMode.value;
        const useParentDepth = depthMode !== 'root';
        const parentDepth = Math.max(0, parseInt(filterParentDepth.value, 10) || 0);

        filterParentDepth.disabled = !useParentDepth;
        filterParentDepth.style.opacity = useParentDepth ? '1' : '0.55';
        if (depthMode === 'parents') {
            filterDepthHint.textContent = `Keep ${parentDepth} parent${parentDepth !== 1 ? 's' : ''} above the field.`;
        } else if (depthMode === 'afterRoot') {
            filterDepthHint.textContent = `Start ${parentDepth} level${parentDepth !== 1 ? 's' : ''} after root.`;
        } else {
            filterDepthHint.textContent = 'Keep the full path.';
        }
    }

    function getFilterDepthSettings() {
        return {
            mode: ['parents', 'afterRoot'].includes(filterDepthMode.value) ? filterDepthMode.value : 'root',
            parentDepth: Math.max(0, parseInt(filterParentDepth.value, 10) || 0)
        };
    }

    function updateExportDepthControls() {
        const depthMode = exportDepthMode.value;
        const useParentDepth = depthMode !== 'root';
        const parentDepth = Math.max(0, parseInt(exportParentDepth.value, 10) || 0);

        exportParentDepth.disabled = !useParentDepth;
        exportParentDepth.style.opacity = useParentDepth ? '1' : '0.55';
        if (depthMode === 'parents') {
            exportDepthHint.textContent = `Keep ${parentDepth} parent${parentDepth !== 1 ? 's' : ''} above the field.`;
        } else if (depthMode === 'afterRoot') {
            exportDepthHint.textContent = `Start ${parentDepth} level${parentDepth !== 1 ? 's' : ''} after root.`;
        } else {
            exportDepthHint.textContent = 'Keep the full path.';
        }
    }

    function getExportDepthSettings() {
        return {
            mode: ['parents', 'afterRoot'].includes(exportDepthMode.value) ? exportDepthMode.value : 'root',
            parentDepth: Math.max(0, parseInt(exportParentDepth.value, 10) || 0)
        };
    }

    function getEditorState(editor, emptyLabel, invalidPrefix) {
        const content = editor ? editor.getValue().trim() : '';
        if (!content) {
            return {
                available: false,
                content: '',
                description: emptyLabel
            };
        }

        try {
            JSON.parse(content);
            return {
                available: true,
                content,
                description: `Ready to export (${content.length.toLocaleString()} chars).`
            };
        } catch (error) {
            return {
                available: false,
                content,
                description: `${invalidPrefix} ${error.message.split('\n')[0]}`
            };
        }
    }

    function formatExportValue(value) {
        if (typeof value === 'boolean') {
            return value ? 'TRUE' : 'FALSE';
        }

        if (value === null || value === undefined) {
            return '';
        }

        if (Array.isArray(value) || isPlainObject(value)) {
            return JSON.stringify(value);
        }

        return String(value);
    }

    function normalizeExportSelectionPath(path) {
        return String(path || '').replace(/\[\d+\]/g, '[0]');
    }

    function prependRootArraySelectionPath(path) {
        if (!path) {
            return '[0]';
        }

        return path.startsWith('[') ? `[0]${path}` : `[0].${path}`;
    }

    function getParentExportSelectionPath(path) {
        if (!path) {
            return '';
        }

        if (path.endsWith('[0]')) {
            return path.replace(/\[0\]$/, '');
        }

        const lastDotIndex = path.lastIndexOf('.');
        return lastDotIndex === -1 ? '' : path.slice(0, lastDotIndex);
    }

    function compareExportPaths(left, right) {
        return left.localeCompare(right, undefined, { numeric: true, sensitivity: 'base' });
    }

    function getExportSelectionPathForColumnKey(columnKey, analysisPathSet, topLevelArrayRows) {
        let candidate = normalizeExportSelectionPath(columnKey);
        candidate = topLevelArrayRows ? prependRootArraySelectionPath(candidate) : candidate;

        if (analysisPathSet.has(candidate)) {
            return candidate;
        }

        let fallback = candidate;
        while (fallback) {
            fallback = getParentExportSelectionPath(fallback);
            if (fallback && analysisPathSet.has(fallback)) {
                return fallback;
            }
        }

        return candidate;
    }

    function flattenJsonForExport(data, prefix = '', result = {}) {
        if (Array.isArray(data)) {
            if (!data.length) {
                return result;
            }

            data.forEach((item, index) => {
                const nextKey = prefix ? `${prefix}[${index}]` : `[${index}]`;
                if (Array.isArray(item) || isPlainObject(item)) {
                    flattenJsonForExport(item, nextKey, result);
                } else {
                    result[nextKey] = formatExportValue(item);
                }
            });

            return result;
        }

        if (isPlainObject(data)) {
            const keys = Object.keys(data);

            if (!keys.length) {
                return result;
            }

            keys.forEach(key => {
                const nextKey = prefix ? `${prefix}.${key}` : key;
                const value = data[key];
                if (Array.isArray(value) || isPlainObject(value)) {
                    flattenJsonForExport(value, nextKey, result);
                } else {
                    result[nextKey] = formatExportValue(value);
                }
            });

            return result;
        }

        result[prefix || 'value'] = formatExportValue(data);
        return result;
    }

    function buildExportDataset(data) {
        const rows = [];
        const topLevelArrayRows = Array.isArray(data) && data.length > 0 && (Array.isArray(data[0]) || isPlainObject(data[0]));

        if (topLevelArrayRows) {
            data.forEach(item => {
                rows.push(flattenJsonForExport(item, '', {}));
            });
        } else {
            rows.push(flattenJsonForExport(data, '', {}));
        }

        const columnStats = new Map();

        rows.forEach(row => {
            Object.keys(row).forEach(key => {
                if (!columnStats.has(key)) {
                    columnStats.set(key, {
                        key,
                        count: 0,
                        samples: []
                    });
                }

                const stat = columnStats.get(key);
                stat.count += 1;
                addFieldSample(stat.samples, summarizeFieldValue(row[key]));
            });
        });

        const actualColumns = Array.from(columnStats.values()).map(stat => ({
            key: stat.key,
            count: stat.count,
            sample: stat.samples[0] || '',
            coveragePercent: rows.length ? Math.round((stat.count / rows.length) * 100) : 0
        })).sort((left, right) => compareExportPaths(left.key, right.key));

        const normalizedRows = rows.map(row => {
            const normalized = {};
            actualColumns.forEach(column => {
                normalized[column.key] = Object.prototype.hasOwnProperty.call(row, column.key) ? row[column.key] : '';
            });
            return normalized;
        });

        const fieldAnalysis = analyzeFields(data);
        const analysisFields = fieldAnalysis.fields;
        const analysisFieldMap = new Map(analysisFields.map(field => [field.path, field]));
        const analysisPathSet = new Set(analysisFieldMap.keys());
        const fieldGroups = new Map();

        actualColumns.forEach(column => {
            const path = getExportSelectionPathForColumnKey(column.key, analysisPathSet, topLevelArrayRows);
            const analysisField = analysisFieldMap.get(path);

            if (!fieldGroups.has(path)) {
                fieldGroups.set(path, {
                    path,
                    type: analysisField?.type || 'value',
                    typeLabel: analysisField?.typeLabel || 'value',
                    occurrences: analysisField?.occurrences || column.count,
                    parentCount: analysisField?.parentCount || rows.length || 1,
                    coveragePercent: analysisField?.coveragePercent ?? column.coveragePercent,
                    sample: analysisField?.sample || column.sample || '',
                    actualColumns: []
                });
            }

            const group = fieldGroups.get(path);
            group.actualColumns.push(column.key);
            if (!group.sample && column.sample) {
                group.sample = column.sample;
            }
        });

        const fieldOptions = Array.from(fieldGroups.values())
            .map(group => ({
                ...group,
                actualColumns: group.actualColumns.sort(compareExportPaths),
                searchText: `${group.path} ${group.typeLabel} ${group.sample} ${group.actualColumns.join(' ')}`.toLowerCase()
            }))
            .sort((left, right) => compareExportPaths(left.path, right.path));

        const fieldColumnMap = Object.fromEntries(fieldOptions.map(field => [field.path, [...field.actualColumns]]));

        return {
            rows: normalizedRows,
            columns: actualColumns,
            fieldOptions,
            fieldColumnMap,
            topLevelArrayRows,
            rowCount: normalizedRows.length,
            columnCount: actualColumns.length,
            fieldCount: fieldOptions.length,
            signature: `${normalizedRows.length}::${fieldOptions.map(field => `${field.path}:${field.actualColumns.join(',')}`).join('|')}`
        };
    }

    function getExportTargetState(target) {
        const isOutput = target === 'output';
        const sideLabel = isOutput ? 'Right editor' : 'Left editor';
        const editor = isOutput ? outputEditor : sourceEditor;
        const state = getEditorState(
            editor,
            `${sideLabel} is empty.`,
            `${sideLabel} is not valid JSON:`
        );

        if (!state.available) {
            return {
                target,
                available: false,
                description: state.description,
                statsLabel: 'Unavailable',
                data: null,
                dataset: null,
                rowCount: 0,
                columnCount: 0
            };
        }

        const data = JSON.parse(state.content);
        const dataset = buildExportDataset(data);

        if (!dataset.columnCount) {
            return {
                target,
                available: false,
                description: 'No exportable fields.',
                statsLabel: '0 fields',
                data,
                dataset,
                rowCount: dataset.rowCount,
                columnCount: dataset.fieldCount || 0
            };
        }

        return {
            target,
            available: true,
            description: 'Ready for export.',
            statsLabel: `${dataset.rowCount.toLocaleString()} rows | ${dataset.fieldCount.toLocaleString()} fields`,
            data,
            dataset,
            rowCount: dataset.rowCount,
            columnCount: dataset.fieldCount
        };
    }

    function getCurrentExportTarget() {
        return document.querySelector('input[name="exportTarget"]:checked')?.value || '';
    }

    function getExportSelection(target) {
        return exportBuilderState.targetSelections[target] || {
            signature: '',
            fields: [],
            transformers: {},
            labels: {},
            rowSort: { path: '', direction: '' },
            initialized: false
        };
    }

    function ensureExportSelection(target, dataset) {
        if (!dataset) {
            return;
        }

        const selection = getExportSelection(target);
        const availableKeys = dataset.fieldOptions.map(field => field.path);
        const previousCount = selection.fields.length;
        const nextTransformers = Object.fromEntries(
            Object.entries(selection.transformers || {}).filter(([path]) => availableKeys.includes(path))
        );
        const nextLabels = Object.fromEntries(
            Object.entries(selection.labels || {}).filter(([path]) => availableKeys.includes(path))
        );
        const nextRowSort = (selection.rowSort && availableKeys.includes(selection.rowSort.path))
            ? selection.rowSort
            : { path: '', direction: '' };
        selection.transformers = nextTransformers;
        selection.labels = nextLabels;
        selection.rowSort = nextRowSort;

        if (!selection.initialized) {
            selection.signature = dataset.signature;
            selection.fields = [...availableKeys];
            selection.initialized = true;
            return;
        }

        selection.fields = selection.fields.filter(key => availableKeys.includes(key));

        if (selection.signature !== dataset.signature) {
            selection.signature = dataset.signature;

            if (!selection.fields.length && previousCount > 0) {
                selection.fields = [...availableKeys];
            }
        }
    }

    function setExportFields(target, nextFields) {
        const targetState = exportBuilderState.datasets[target];
        const dataset = targetState?.dataset;

        if (!dataset) {
            return;
        }

        const selection = getExportSelection(target);
        const allowed = new Set(dataset.fieldOptions.map(field => field.path));
        const uniqueFields = [];

        nextFields.forEach(path => {
            if (allowed.has(path) && !uniqueFields.includes(path)) {
                uniqueFields.push(path);
            }
        });

        selection.signature = dataset.signature;
        selection.fields = uniqueFields;
        selection.transformers = Object.fromEntries(
            Object.entries(selection.transformers || {}).filter(([path]) => uniqueFields.includes(path))
        );
        selection.labels = Object.fromEntries(
            Object.entries(selection.labels || {}).filter(([path]) => uniqueFields.includes(path))
        );
        if (!uniqueFields.includes(selection.rowSort?.path)) {
            selection.rowSort = { path: '', direction: '' };
        }
        selection.initialized = true;
        renderExportBuilder();
    }

    function getSelectedExportFields(target) {
        return [...getExportSelection(target).fields];
    }

    function getExportTransformerOptionsMarkup(selectedTransformer) {
        return EXPORT_TRANSFORMERS.map(transformer => `
            <option value="${escapeHtml(transformer.id)}" ${selectedTransformer === transformer.id ? 'selected' : ''}>
                ${escapeHtml(transformer.label)}
            </option>
        `).join('');
    }

    function getExportFieldTransformer(target, path) {
        const transformerId = getExportSelection(target).transformers?.[path] || 'none';
        return EXPORT_TRANSFORMERS.some(transformer => transformer.id === transformerId) ? transformerId : 'none';
    }

    function getExportRowSort(target) {
        const rowSort = getExportSelection(target).rowSort || { path: '', direction: '' };
        return {
            path: rowSort.path || '',
            direction: ['asc', 'desc'].includes(rowSort.direction) ? rowSort.direction : ''
        };
    }

    function getExportFieldCustomLabel(target, path) {
        if (!target || !path) {
            return '';
        }

        return String(getExportSelection(target).labels?.[path] || '').trim();
    }

    function setExportFieldTransformer(target, path, transformerId) {
        if (!target || !path) {
            return;
        }

        const selection = getExportSelection(target);
        const normalizedTransformer = EXPORT_TRANSFORMERS.some(transformer => transformer.id === transformerId)
            ? transformerId
            : 'none';

        selection.transformers = {
            ...(selection.transformers || {}),
            [path]: normalizedTransformer
        };

        renderExportBuilder();
    }

    function setExportRowSort(target, path, direction) {
        if (!target) {
            return;
        }

        const selection = getExportSelection(target);
        const normalizedDirection = ['asc', 'desc'].includes(direction) ? direction : '';
        const nextPath = normalizedDirection ? String(path || '') : '';
        const isSameSort = selection.rowSort?.path === nextPath && selection.rowSort?.direction === normalizedDirection;

        selection.rowSort = isSameSort
            ? { path: '', direction: '' }
            : { path: nextPath, direction: normalizedDirection };

        renderExportBuilder();
    }

    function setExportFieldCustomLabel(target, path, label, options = {}) {
        if (!target || !path) {
            return;
        }

        const selection = getExportSelection(target);
        const normalizedLabel = String(label ?? '').trim();
        const nextLabels = {
            ...(selection.labels || {})
        };

        if (normalizedLabel) {
            nextLabels[path] = normalizedLabel;
        } else {
            delete nextLabels[path];
        }

        selection.labels = nextLabels;

        if (options.render === false) {
            return;
        }

        if (typeof window !== 'undefined' && typeof window.requestAnimationFrame === 'function') {
            window.requestAnimationFrame(() => renderExportBuilder());
            return;
        }

        renderExportBuilder();
    }

    function getExportFieldBaseHeader(path, targetState, depthSettings = getExportDepthSettings()) {
        const relativePath = targetState?.dataset?.topLevelArrayRows ? stripRootArrayFieldPath(path) : path;
        const header = getFilteredOutputPath(relativePath, depthSettings);
        return header || 'value';
    }

    function getExportFieldHeader(path, targetState, depthSettings = getExportDepthSettings()) {
        const customLabel = getExportFieldCustomLabel(targetState?.target, path);
        return customLabel || getExportFieldBaseHeader(path, targetState, depthSettings);
    }

    function getRelativeExportSelectionPath(path, targetState) {
        return targetState?.dataset?.topLevelArrayRows ? stripRootArrayFieldPath(path) : path;
    }

    function makeUniqueExportHeader(baseHeader, usedHeaders) {
        const normalizedBase = baseHeader || 'value';
        const nextCount = (usedHeaders.get(normalizedBase) || 0) + 1;
        usedHeaders.set(normalizedBase, nextCount);
        return nextCount === 1 ? normalizedBase : `${normalizedBase} (${nextCount})`;
    }

    function getArrayAncestorPaths(path) {
        const parts = splitFieldPath(path);
        const ancestors = [];
        let currentPath = '';

        parts.forEach(part => {
            currentPath = currentPath ? `${currentPath}.${part}` : part;
            if (/\[0\]$/.test(part)) {
                ancestors.push(currentPath);
            }
        });

        return ancestors;
    }

    function pathUsesExportAnchor(path, fieldInfo, anchorPath) {
        if (!path || !anchorPath) {
            return false;
        }

        if (fieldInfo?.type === 'array' && `${path}[0]` === anchorPath) {
            return true;
        }

        return path === anchorPath || path.startsWith(`${anchorPath}.`);
    }

    function stripExportAnchorFromPath(path, fieldInfo, anchorPath) {
        if (!pathUsesExportAnchor(path, fieldInfo, anchorPath)) {
            return path;
        }

        if (fieldInfo?.type === 'array' && `${path}[0]` === anchorPath) {
            return '';
        }

        if (path === anchorPath) {
            return '';
        }

        return path.slice(anchorPath.length + 1);
    }

    function getExportRowAnchor(targetState, selectedPaths) {
        const dataset = targetState?.dataset;

        if (!dataset || !selectedPaths.length) {
            return '';
        }

        const fieldInfoByPath = new Map(dataset.fieldOptions.map(field => [field.path, field]));
        const candidateScores = new Map();

        selectedPaths.forEach((path, selectionIndex) => {
            const relativePath = getRelativeExportSelectionPath(path, targetState);
            const fieldInfo = fieldInfoByPath.get(path);
            const candidates = [
                ...getArrayAncestorPaths(relativePath)
            ];

            if (fieldInfo?.type === 'array' && relativePath) {
                candidates.push(`${relativePath}[0]`);
            }

            candidates.forEach(candidate => {
                if (!candidate) {
                    return;
                }

                if (!candidateScores.has(candidate)) {
                    candidateScores.set(candidate, {
                        candidate,
                        coverage: 0,
                        firstSelectionIndex: selectionIndex,
                        depth: splitFieldPath(candidate).length
                    });
                }
            });
        });

        if (!candidateScores.size) {
            return '';
        }

        candidateScores.forEach(score => {
            selectedPaths.forEach(path => {
                const fieldInfo = dataset.fieldOptions.find(field => field.path === path);
                const relativePath = getRelativeExportSelectionPath(path, targetState);

                if (pathUsesExportAnchor(relativePath, fieldInfo, score.candidate)) {
                    score.coverage += 1;
                }
            });
        });

        return Array.from(candidateScores.values())
            .filter(score => score.coverage > 0)
            .sort((left, right) => (
                right.coverage - left.coverage
                || right.depth - left.depth
                || left.firstSelectionIndex - right.firstSelectionIndex
                || compareExportPaths(left.candidate, right.candidate)
            ))[0]?.candidate || '';
    }

    function formatProjectedExportCellValue(value) {
        if (value === undefined || value === null) {
            return '';
        }

        if (typeof value === 'boolean') {
            return value ? 'TRUE' : 'FALSE';
        }

        if (Array.isArray(value) || isPlainObject(value)) {
            return JSON.stringify(value);
        }

        return String(value);
    }

    function toTitleCase(value) {
        return value.replace(/\w\S*/g, segment => segment.charAt(0).toUpperCase() + segment.slice(1).toLowerCase());
    }

    function toSentenceCase(value) {
        const trimmed = value.trim();
        if (!trimmed) {
            return value;
        }

        return trimmed.charAt(0).toUpperCase() + trimmed.slice(1).toLowerCase();
    }

    function slugifyValue(value) {
        return value
            .normalize('NFKD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '');
    }

    function parseNumericValue(value) {
        if (typeof value === 'number' && Number.isFinite(value)) {
            return value;
        }

        if (typeof value === 'boolean') {
            return value ? 1 : 0;
        }

        if (typeof value === 'string') {
            const normalized = value.trim();
            if (normalized !== '' && Number.isFinite(Number(normalized))) {
                return Number(normalized);
            }
        }

        return null;
    }

    function padDatePart(value) {
        return String(value).padStart(2, '0');
    }

    function formatUtcDate(date, includeTime = false) {
        const year = date.getUTCFullYear();
        const month = padDatePart(date.getUTCMonth() + 1);
        const day = padDatePart(date.getUTCDate());

        if (!includeTime) {
            return `${year}-${month}-${day}`;
        }

        const hours = padDatePart(date.getUTCHours());
        const minutes = padDatePart(date.getUTCMinutes());
        const seconds = padDatePart(date.getUTCSeconds());
        return `${year}-${month}-${day} ${hours}:${minutes}:${seconds}`;
    }

    function parseDateValue(value, mode = 'default') {
        if (value instanceof Date && !Number.isNaN(value.getTime())) {
            return value;
        }

        if (mode === 'unixseconds' || mode === 'unixmilliseconds') {
            const numericValue = parseNumericValue(value);
            if (numericValue === null) {
                return null;
            }

            const timestamp = mode === 'unixseconds' ? numericValue * 1000 : numericValue;
            const date = new Date(timestamp);
            return Number.isNaN(date.getTime()) ? null : date;
        }

        if (typeof value === 'string' || typeof value === 'number') {
            const date = new Date(value);
            return Number.isNaN(date.getTime()) ? null : date;
        }

        return null;
    }

    function flattenNestedExportValues(values) {
        return values.flatMap(value => Array.isArray(value) ? flattenNestedExportValues(value) : [value]);
    }

    function applyExportTransformer(value, transformerId) {
        if (value === undefined || value === null || transformerId === 'none') {
            return value;
        }

        if (transformerId === 'trim') {
            return typeof value === 'string' ? value.trim() : value;
        }

        if (transformerId === 'lowercase') {
            return typeof value === 'string' ? value.toLowerCase() : value;
        }

        if (transformerId === 'uppercase') {
            return typeof value === 'string' ? value.toUpperCase() : value;
        }

        if (transformerId === 'titlecase') {
            return typeof value === 'string' ? toTitleCase(value) : value;
        }

        if (transformerId === 'sentencecase') {
            return typeof value === 'string' ? toSentenceCase(value) : value;
        }

        if (transformerId === 'slugify') {
            return typeof value === 'string' ? slugifyValue(value) : value;
        }

        if (transformerId === 'yesno') {
            if (typeof value === 'boolean') {
                return value ? 'Yes' : 'No';
            }

            if (typeof value === 'string') {
                const normalized = value.trim().toLowerCase();
                if (['true', '1', 'yes'].includes(normalized)) {
                    return 'Yes';
                }
                if (['false', '0', 'no'].includes(normalized)) {
                    return 'No';
                }
            }

            return value;
        }

        if (transformerId === 'onezero') {
            if (typeof value === 'boolean') {
                return value ? 1 : 0;
            }

            if (typeof value === 'string') {
                const normalized = value.trim().toLowerCase();
                if (['true', 'yes'].includes(normalized)) {
                    return 1;
                }
                if (['false', 'no'].includes(normalized)) {
                    return 0;
                }
            }

            return value;
        }

        if (transformerId === 'tonumber') {
            const numericValue = parseNumericValue(value);
            return numericValue === null ? value : numericValue;
        }

        if (transformerId === 'integer') {
            const numericValue = parseNumericValue(value);
            return numericValue === null ? value : Math.trunc(numericValue);
        }

        if (transformerId === 'fixed2') {
            const numericValue = parseNumericValue(value);
            return numericValue === null ? value : numericValue.toFixed(2);
        }

        if (transformerId === 'dateonly') {
            const date = parseDateValue(value);
            return date ? formatUtcDate(date, false) : value;
        }

        if (transformerId === 'datetimeutc') {
            const date = parseDateValue(value);
            return date ? formatUtcDate(date, true) : value;
        }

        if (transformerId === 'yearmonth') {
            const date = parseDateValue(value);
            return date ? formatUtcDate(date, false).slice(0, 7) : value;
        }

        if (transformerId === 'unixseconds') {
            const date = parseDateValue(value, 'unixseconds');
            return date ? date.toISOString() : value;
        }

        if (transformerId === 'unixmilliseconds') {
            const date = parseDateValue(value, 'unixmilliseconds');
            return date ? date.toISOString() : value;
        }

        if (transformerId === 'parsejson') {
            if (typeof value !== 'string') {
                return value;
            }

            try {
                return JSON.parse(value);
            } catch (error) {
                return value;
            }
        }

        return value;
    }

    function formatProjectedExportValues(values, transformerId = 'none') {
        if (!values.length) {
            return '';
        }

        let transformedValues = values.map(value => applyExportTransformer(value, transformerId));

        if (['flattenarray', 'joincomma', 'joinpipe', 'countitems'].includes(transformerId)) {
            transformedValues = flattenNestedExportValues(transformedValues);
        }

        if (transformerId === 'countitems') {
            return String(transformedValues.length);
        }

        if (transformerId === 'joincomma' || transformerId === 'joinpipe') {
            const separator = transformerId === 'joinpipe' ? ' | ' : ', ';
            return transformedValues.map(value => formatProjectedExportCellValue(value)).join(separator);
        }

        return transformedValues.length === 1
            ? formatProjectedExportCellValue(transformedValues[0])
            : JSON.stringify(transformedValues);
    }

    function isNumericExportSortValue(value) {
        return /^-?\d+(?:\.\d+)?$/.test(String(value ?? '').trim());
    }

    function compareProjectedExportRowValues(leftValue, rightValue) {
        const left = String(leftValue ?? '').trim();
        const right = String(rightValue ?? '').trim();

        if (!left && !right) {
            return 0;
        }

        if (!left) {
            return 1;
        }

        if (!right) {
            return -1;
        }

        if (isNumericExportSortValue(left) && isNumericExportSortValue(right)) {
            return Number(left) - Number(right);
        }

        return left.localeCompare(right, undefined, { numeric: true, sensitivity: 'base' });
    }

    function buildProjectedExportRows(targetState) {
        if (!targetState?.available || !targetState.dataset) {
            return {
                fields: [],
                rows: []
            };
        }

        const selectedPaths = getSelectedExportFields(targetState.target);
        const depthSettings = getExportDepthSettings();
        const usedHeaders = new Map();
        const fields = selectedPaths.map(path => ({
            path,
            baseHeader: getExportFieldBaseHeader(path, targetState, depthSettings),
            customLabel: getExportFieldCustomLabel(targetState.target, path),
            header: '',
            relativePath: getRelativeExportSelectionPath(path, targetState),
            info: targetState.dataset.fieldOptions.find(field => field.path === path) || null,
            transformer: getExportFieldTransformer(targetState.target, path)
        }));

        fields.forEach(field => {
            field.header = makeUniqueExportHeader(field.customLabel || field.baseHeader, usedHeaders);
        });

        const rowAnchor = getExportRowAnchor(targetState, selectedPaths);
        const sourceItems = targetState.dataset.topLevelArrayRows ? targetState.data : [targetState.data];
        const rows = [];

        sourceItems.forEach(sourceItem => {
            if (rowAnchor) {
                const anchorValues = collectValuesForSegments(sourceItem, parsePathSegments(rowAnchor));

                if (!anchorValues.length) {
                    return;
                }

                anchorValues.forEach(anchorValue => {
                    const row = {};

                    fields.forEach(field => {
                        const values = pathUsesExportAnchor(field.relativePath, field.info, rowAnchor)
                            ? (stripExportAnchorFromPath(field.relativePath, field.info, rowAnchor) === ''
                                ? [anchorValue]
                                : collectValuesForSegments(anchorValue, parsePathSegments(stripExportAnchorFromPath(field.relativePath, field.info, rowAnchor))))
                            : (field.relativePath === '' ? [sourceItem] : collectValuesForSegments(sourceItem, parsePathSegments(field.relativePath)));

                        row[field.header] = formatProjectedExportValues(values, field.transformer);
                    });

                    rows.push(row);
                });

                return;
            }

            const row = {};
            fields.forEach(field => {
                const values = field.relativePath === ''
                    ? [sourceItem]
                    : collectValuesForSegments(sourceItem, parsePathSegments(field.relativePath));

                row[field.header] = formatProjectedExportValues(values, field.transformer);
            });
            rows.push(row);
        });

        const rowSort = getExportRowSort(targetState.target);
        if (rowSort.path) {
            const sortField = fields.find(field => field.path === rowSort.path);
            if (sortField) {
                rows.sort((leftRow, rightRow) => {
                    const comparison = compareProjectedExportRowValues(leftRow[sortField.header], rightRow[sortField.header]);
                    if (comparison !== 0) {
                        return rowSort.direction === 'desc' ? -comparison : comparison;
                    }

                    return 0;
                });
            }
        }

        return {
            fields,
            rows,
            rowAnchor,
            rowSort
        };
    }

    function getVisibleExportFields(targetState) {
        const dataset = targetState?.dataset;
        const query = exportColumnSearch.value.trim().toLowerCase();

        if (!dataset) {
            return [];
        }

        return dataset.fieldOptions.filter(field => {
            if (!query) {
                return true;
            }

            return field.searchText.includes(query);
        });
    }

    function renderExportAvailableColumns(targetState) {
        const dataset = targetState?.dataset;

        if (!targetState?.available || !dataset) {
            exportAvailableCopy.textContent = '0 fields';
            exportAvailableColumns.innerHTML = '<div class="export-empty-state">No fields available.</div>';
            return;
        }

        const selectedFields = getSelectedExportFields(targetState.target);
        const visibleFields = getVisibleExportFields(targetState);

        exportAvailableCopy.textContent = `${visibleFields.length.toLocaleString()} fields`;

        if (!visibleFields.length) {
            exportAvailableColumns.innerHTML = '<div class="export-empty-state">No fields match the current search.</div>';
            return;
        }

        exportAvailableColumns.innerHTML = visibleFields.map(field => {
            const selectedIndex = selectedFields.indexOf(field.path);
            const isSelected = selectedIndex !== -1;
            const label = getExportFieldHeader(field.path, targetState);
            const meta = `${escapeHtml(field.path)} | ${field.typeLabel}${field.sample ? ` | ${escapeHtml(field.sample)}` : ''}`;

            return `
                <div class="export-column-item${isSelected ? ' selected' : ''}">
                    <span class="export-column-order">${isSelected ? selectedIndex + 1 : '+'}</span>
                    <div class="export-column-main">
                        <div class="export-column-key">${escapeHtml(label)}</div>
                        <div class="export-column-meta">${meta}</div>
                    </div>
                    <div class="export-column-actions">
                        <button
                            type="button"
                            class="compact-btn icon-only"
                            data-export-available-action="${isSelected ? 'remove' : 'add'}"
                            data-key="${escapeHtml(field.path)}"
                            aria-label="${isSelected ? 'Remove field' : 'Add field'}"
                            title="${isSelected ? 'Remove field' : 'Add field'}"
                        >
                            <i class="fas ${isSelected ? 'fa-times' : 'fa-plus'}"></i>
                        </button>
                    </div>
                </div>
            `;
        }).join('');
    }

    function renderExportSelectedColumns(targetState) {
        const dataset = targetState?.dataset;

        if (!targetState?.available || !dataset) {
            exportSelectedColumns.innerHTML = '<div class="export-empty-state">Choose a valid JSON side to build the CSV.</div>';
            return;
        }

        const selectedFields = getSelectedExportFields(targetState.target);
        const fieldsByPath = new Map(dataset.fieldOptions.map(field => [field.path, field]));
        const usedHeaders = new Map();

        if (!selectedFields.length) {
            exportSelectedColumns.innerHTML = '<div class="export-empty-state">Select at least one field.</div>';
            return;
        }

        exportSelectedColumns.innerHTML = selectedFields.map((path, index) => {
            const baseHeader = getExportFieldBaseHeader(path, targetState);
            const customLabel = getExportFieldCustomLabel(targetState.target, path);
            const transformer = getExportFieldTransformer(targetState.target, path);
            const isFirst = index === 0;
            const isLast = index === selectedFields.length - 1;

            return `
                <div class="export-column-item selected">
                    <span class="export-column-order">${index + 1}</span>
                    <input
                        type="text"
                        class="export-header-input"
                        data-export-label-field="${escapeHtml(path)}"
                        value="${escapeHtml(customLabel)}"
                        placeholder="${escapeHtml(baseHeader)}"
                        title="${escapeHtml(path)}"
                        aria-label="Column name for ${escapeHtml(path)}"
                    />
                    <select class="export-transform-select" data-export-transformer-field="${escapeHtml(path)}" aria-label="Transformer for ${escapeHtml(baseHeader)}">
                        ${getExportTransformerOptionsMarkup(transformer)}
                    </select>
                    <div class="export-column-reorder">
                        <button type="button" class="compact-btn icon-only" data-export-selected-action="up" data-key="${escapeHtml(path)}" ${isFirst ? 'disabled' : ''} aria-label="Move up" title="Move up">
                            <i class="fas fa-arrow-up"></i>
                        </button>
                        <button type="button" class="compact-btn icon-only" data-export-selected-action="down" data-key="${escapeHtml(path)}" ${isLast ? 'disabled' : ''} aria-label="Move down" title="Move down">
                            <i class="fas fa-arrow-down"></i>
                        </button>
                        <button type="button" class="compact-btn icon-only" data-export-selected-action="remove" data-key="${escapeHtml(path)}" aria-label="Remove" title="Remove">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
            `;
        }).join('');
    }

    function handleExportSelectedListChange(event) {
        const labelInput = event.target.closest('[data-export-label-field]');
        const target = exportBuilderState.currentTarget;

        if (labelInput) {
            if (!target) {
                return;
            }

            setExportFieldCustomLabel(target, labelInput.dataset.exportLabelField, labelInput.value);
            return;
        }

        const transformerSelect = event.target.closest('[data-export-transformer-field]');

        if (!transformerSelect) {
            return;
        }

        if (!target) {
            return;
        }

        setExportFieldTransformer(target, transformerSelect.dataset.exportTransformerField, transformerSelect.value);
    }

    function handleExportSelectedListInput(event) {
        const labelInput = event.target.closest('[data-export-label-field]');
        const target = exportBuilderState.currentTarget;

        if (!labelInput || !target) {
            return;
        }

        setExportFieldCustomLabel(target, labelInput.dataset.exportLabelField, labelInput.value, { render: false });

        const row = labelInput.closest('.export-column-item');
        const rowLabel = row?.querySelector('.export-column-key');

        if (rowLabel) {
            const nextLabel = labelInput.value.trim() || labelInput.placeholder || 'value';
            rowLabel.textContent = nextLabel;
        }

        renderExportPreview(exportBuilderState.datasets[target]);
    }

    function truncateExportPreviewValue(value, maxLength = 96) {
        const text = String(value ?? '');
        return text.length > maxLength ? `${text.slice(0, maxLength - 3)}...` : text;
    }

    function renderExportPreview(targetState) {
        const dataset = targetState?.dataset;

        if (!targetState?.available || !dataset) {
            exportPreviewCopy.textContent = 'Shows the CSV rows from the selected fields.';
            exportPreviewWrap.innerHTML = '<div class="export-empty-state">Choose a valid JSON side to preview the CSV layout.</div>';
            return;
        }

        const projection = buildProjectedExportRows(targetState);
        const selectedFields = projection.fields;

        if (!selectedFields.length) {
            exportPreviewCopy.textContent = 'Shows the CSV rows from the selected fields.';
            exportPreviewWrap.innerHTML = '<div class="export-empty-state">Select at least one field to preview the CSV layout.</div>';
            return;
        }

        const previewRows = projection.rows.slice(0, 6);

        if (!previewRows.length) {
            exportPreviewCopy.textContent = 'The JSON parsed correctly, but there are no rows to preview.';
            exportPreviewWrap.innerHTML = '<div class="export-empty-state">No preview rows are available for this JSON.</div>';
            return;
        }

        const anchorLabel = projection.rowAnchor ? ` | rows from ${projection.rowAnchor}` : '';
        const sortLabel = projection.rowSort?.path
            ? ` | sorted ${projection.rowSort.direction} by ${projection.fields.find(field => field.path === projection.rowSort.path)?.header || projection.rowSort.path}`
            : '';
        exportPreviewCopy.textContent = `${selectedFields.length.toLocaleString()} field${selectedFields.length !== 1 ? 's' : ''} | ${projection.rows.length.toLocaleString()} row${projection.rows.length !== 1 ? 's' : ''}${anchorLabel}${sortLabel}`;
        exportPreviewWrap.innerHTML = `
            <table class="export-preview-table">
                <thead>
                    <tr>
                        <th>#</th>
                        ${selectedFields.map(field => {
                            const isAsc = projection.rowSort?.path === field.path && projection.rowSort?.direction === 'asc';
                            const isDesc = projection.rowSort?.path === field.path && projection.rowSort?.direction === 'desc';
                            return `
                                <th>
                                    <div class="export-preview-heading">
                                        <span class="export-preview-heading-label">${escapeHtml(field.header)}</span>
                                        <span class="export-preview-sort-buttons">
                                            <button
                                                type="button"
                                                class="export-preview-sort-btn${isAsc ? ' is-active' : ''}"
                                                data-export-preview-sort-field="${escapeHtml(field.path)}"
                                                data-export-preview-sort-direction="asc"
                                                aria-label="Sort rows ascending by ${escapeHtml(field.header)}"
                                                title="Sort rows ascending"
                                            >
                                                <i class="fas fa-arrow-up"></i>
                                            </button>
                                            <button
                                                type="button"
                                                class="export-preview-sort-btn${isDesc ? ' is-active' : ''}"
                                                data-export-preview-sort-field="${escapeHtml(field.path)}"
                                                data-export-preview-sort-direction="desc"
                                                aria-label="Sort rows descending by ${escapeHtml(field.header)}"
                                                title="Sort rows descending"
                                            >
                                                <i class="fas fa-arrow-down"></i>
                                            </button>
                                        </span>
                                    </div>
                                </th>
                            `;
                        }).join('')}
                    </tr>
                </thead>
                <tbody>
                    ${previewRows.map((row, index) => `
                        <tr>
                            <td>${index + 1}</td>
                            ${selectedFields.map(field => {
                                const value = Object.prototype.hasOwnProperty.call(row, field.header) ? row[field.header] : '';
                                const previewValue = truncateExportPreviewValue(value);
                                const escapedValue = escapeHtml(previewValue);
                                const fullValue = escapeHtml(String(value ?? ''));
                                return `<td title="${fullValue}">${escapedValue}</td>`;
                            }).join('')}
                        </tr>
                    `).join('')}
                </tbody>
            </table>
        `;
    }

    function handleExportPreviewClick(event) {
        const sortButton = event.target.closest('[data-export-preview-sort-field]');
        const target = exportBuilderState.currentTarget;

        if (!sortButton || !target) {
            return;
        }

        setExportRowSort(
            target,
            sortButton.dataset.exportPreviewSortField,
            sortButton.dataset.exportPreviewSortDirection
        );
    }

    function renderExportBuilder() {
        const selectedTarget = getCurrentExportTarget();
        exportBuilderState.currentTarget = selectedTarget;

        const targetState = selectedTarget ? exportBuilderState.datasets[selectedTarget] : null;

        if (targetState?.dataset) {
            ensureExportSelection(selectedTarget, targetState.dataset);
        }

        const selectedCount = targetState?.available ? getSelectedExportFields(selectedTarget).length : 0;
        const projection = selectedCount && targetState?.available
            ? buildProjectedExportRows(targetState)
            : null;
        const displayedRowCount = projection ? projection.rows.length : (targetState?.rowCount || 0);

        exportRowCount.textContent = displayedRowCount.toLocaleString();
        exportSelectedCount.textContent = selectedCount.toLocaleString();

        renderExportAvailableColumns(targetState);
        renderExportSelectedColumns(targetState);
        renderExportPreview(targetState);

        if (!targetState?.available) {
            exportModalHint.textContent = targetState?.description || '';
        } else if (!selectedCount) {
            exportModalHint.textContent = 'Select at least one field to export.';
        } else {
            exportModalHint.textContent = '';
        }

        confirmExportBtn.disabled = !targetState?.available || selectedCount === 0;
        exportSelectVisibleColumnsBtn.disabled = !targetState?.available;
        exportSelectAllColumnsBtn.disabled = !targetState?.available;
        exportClearColumnsBtn.disabled = !targetState?.available;
        exportResetOrderBtn.disabled = !targetState?.available || selectedCount < 2;
    }

    function openExportPopover() {
        const sourceState = getExportTargetState('source');
        const outputState = getExportTargetState('output');

        if (!sourceState.available && !outputState.available) {
            alert('Add valid JSON with exportable fields to the left or right editor before exporting.');
            return;
        }

        if (sourceState.available && !outputState.available) {
            openExportModalWithTarget('source');
            return;
        }
        if (!sourceState.available && outputState.available) {
            openExportModalWithTarget('output');
            return;
        }

        exportPopoverSourceStat.textContent = sourceState.statsLabel;
        exportPopoverOutputStat.textContent = outputState.statsLabel;
        exportPopover.classList.toggle('is-open');
        exportPopover.setAttribute('aria-hidden', exportPopover.classList.contains('is-open') ? 'false' : 'true');
    }

    function closeExportPopover() {
        exportPopover.classList.remove('is-open');
        exportPopover.setAttribute('aria-hidden', 'true');
    }

    function openExportModalWithTarget(target) {
        closeExportPopover();
        const input = document.querySelector(`input[name="exportTarget"][value="${target}"]`);
        if (input) input.checked = true;
        exportBuilderState.datasets.source = getExportTargetState('source');
        exportBuilderState.datasets.output = getExportTargetState('output');
        if (exportSourceLabel) {
            exportSourceLabel.textContent = target === 'source' ? 'Left JSON' : 'Right JSON';
        }
        exportColumnSearch.value = '';
        renderExportBuilder();
        openModal(exportModalBackdrop);
    }

    function handleExportAvailableListClick(event) {
        const actionButton = event.target.closest('[data-export-available-action]');

        if (!actionButton) {
            return;
        }

        const target = exportBuilderState.currentTarget;
        if (!target) {
            return;
        }

        const key = actionButton.dataset.key;
        const action = actionButton.dataset.exportAvailableAction;
        const selectedFields = getSelectedExportFields(target);

        if (action === 'add') {
            setExportFields(target, [...selectedFields, key]);
        } else if (action === 'remove') {
            setExportFields(target, selectedFields.filter(path => path !== key));
        }
    }

    function handleExportSelectedListClick(event) {
        const actionButton = event.target.closest('[data-export-selected-action]');

        if (!actionButton) {
            return;
        }

        const target = exportBuilderState.currentTarget;
        if (!target) {
            return;
        }

        const key = actionButton.dataset.key;
        const action = actionButton.dataset.exportSelectedAction;
        const selectedFields = getSelectedExportFields(target);
        const currentIndex = selectedFields.indexOf(key);

        if (currentIndex === -1) {
            return;
        }

        if (action === 'remove') {
            setExportFields(target, selectedFields.filter(path => path !== key));
            return;
        }

        if (action === 'first' && currentIndex > 0) {
            const nextFields = selectedFields.filter(path => path !== key);
            nextFields.unshift(key);
            setExportFields(target, nextFields);
            return;
        }

        if (action === 'up' && currentIndex > 0) {
            const nextFields = [...selectedFields];
            [nextFields[currentIndex - 1], nextFields[currentIndex]] = [nextFields[currentIndex], nextFields[currentIndex - 1]];
            setExportFields(target, nextFields);
            return;
        }

        if (action === 'down' && currentIndex < selectedFields.length - 1) {
            const nextFields = [...selectedFields];
            [nextFields[currentIndex], nextFields[currentIndex + 1]] = [nextFields[currentIndex + 1], nextFields[currentIndex]];
            setExportFields(target, nextFields);
            return;
        }

        if (action === 'last' && currentIndex < selectedFields.length - 1) {
            const nextFields = selectedFields.filter(path => path !== key);
            nextFields.push(key);
            setExportFields(target, nextFields);
        }
    }

    function selectVisibleExportColumns() {
        const target = exportBuilderState.currentTarget;
        if (!target) {
            return;
        }

        const targetState = exportBuilderState.datasets[target];

        if (!targetState?.available) {
            return;
        }

        const visibleKeys = getVisibleExportFields(targetState).map(field => field.path);
        setExportFields(target, [...getSelectedExportFields(target), ...visibleKeys]);
    }

    function selectAllExportColumns() {
        const target = exportBuilderState.currentTarget;
        if (!target) {
            return;
        }

        const targetState = exportBuilderState.datasets[target];

        if (!targetState?.available || !targetState.dataset) {
            return;
        }

        setExportFields(target, targetState.dataset.fieldOptions.map(field => field.path));
    }

    function clearExportColumns() {
        const target = exportBuilderState.currentTarget;

        if (!target) {
            return;
        }

        setExportFields(target, []);
    }

    function resetExportColumnOrder() {
        const target = exportBuilderState.currentTarget;
        if (!target) {
            return;
        }

        const targetState = exportBuilderState.datasets[target];

        if (!targetState?.available || !targetState.dataset) {
            return;
        }

        const selectedSet = new Set(getSelectedExportFields(target));
        const naturalOrder = targetState.dataset.fieldOptions
            .map(field => field.path)
            .filter(path => selectedSet.has(path));

        setExportFields(target, naturalOrder);
    }

    function confirmExport() {
        const selectedTarget = document.querySelector('input[name="exportTarget"]:checked');

        if (!selectedTarget) {
            alert('Choose which editor to export first.');
            return;
        }

        const selectedFields = getSelectedExportFields(selectedTarget.value);
        const targetState = exportBuilderState.datasets[selectedTarget.value];
        const projection = buildProjectedExportRows(targetState);

        if (!selectedFields.length || !projection.fields.length) {
            alert('Select at least one field to export.');
            return;
        }

        submitExport(selectedTarget.value, projection);
    }

    function submitExport(target, projection) {
        if (!projection?.fields?.length) {
            alert('Select at least one field to export.');
            return;
        }

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'export.php';
        form.style.display = 'none';

        const jsonInput = document.createElement('input');
        jsonInput.type = 'hidden';
        jsonInput.name = 'json_data';
        jsonInput.value = JSON.stringify(projection.rows);

        const labelInput = document.createElement('input');
        labelInput.type = 'hidden';
        labelInput.name = 'export_label';
        labelInput.value = target;

        const columnsInput = document.createElement('input');
        columnsInput.type = 'hidden';
        columnsInput.name = 'export_columns';
        columnsInput.value = JSON.stringify(projection.fields.map(field => field.header));

        form.appendChild(jsonInput);
        form.appendChild(labelInput);
        form.appendChild(columnsInput);
        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);
    }

    function openValuesExtractorModal() {
        if (selectedFields.size === 0) {
            alert('Select at least one field first.');
            return;
        }

        updateSelectedFieldsList();
        updateValuesExtractorControls();
        syncModalOptionSelection('valuesOutputMode');
        refreshValuesPreview();
        openModal(valuesExtractorModalBackdrop);
    }

    function renderSelectedFieldPills(target, paths, emptyMessage, limit = 12) {
        if (!target) {
            return;
        }

        if (!paths.length) {
            target.innerHTML = `<span class="selected-field-pill empty">${escapeHtml(emptyMessage)}</span>`;
            return;
        }

        const visiblePaths = paths.slice(0, limit);
        const extraCount = paths.length - visiblePaths.length;

        target.innerHTML = visiblePaths
            .map(path => `<span class="selected-field-pill">${escapeHtml(path)}</span>`)
            .join('');

        if (extraCount > 0) {
            target.innerHTML += `<span class="selected-field-pill">+${extraCount} more</span>`;
        }
    }

    function updateSelectedFieldsList() {
        const paths = Array.from(selectedFields);
        renderSelectedFieldPills(selectedFieldsList, paths, 'Select one or more fields to extract their values.', 12);
        renderSelectedFieldPills(filterSelectedFieldsPreview, paths, 'No fields.', 8);
    }

    function updateValuesExtractorControls() {
        const selectedMode = document.querySelector('input[name="valuesOutputMode"]:checked')?.value || 'text';
        const jsonMode = selectedMode === 'json';
        const separatorField = valuesSeparatorInput.closest('.modal-field');
        const quotedToggle = valuesQuotedInput.closest('.modal-inline-toggle');

        valuesSeparatorInput.disabled = jsonMode;
        valuesQuotedInput.disabled = jsonMode;

        if (separatorField) {
            separatorField.style.opacity = jsonMode ? '0.55' : '1';
        }

        if (quotedToggle) {
            quotedToggle.style.opacity = jsonMode ? '0.55' : '1';
        }
    }

    function decodeSeparator(value) {
        return value
            .replace(/\\n/g, '\n')
            .replace(/\\r/g, '\r')
            .replace(/\\t/g, '\t');
    }

    function normalizeExtractedValue(value) {
        if (value === undefined || value === null) {
            return '';
        }

        if (typeof value === 'object') {
            return JSON.stringify(value);
        }

        return String(value);
    }

    function quoteValue(value) {
        return '"' + value.replace(/\\/g, '\\\\').replace(/"/g, '\\"') + '"';
    }

    function flattenExtractedValues(values) {
        return values.flatMap(value => Array.isArray(value) ? flattenExtractedValues(value) : [value]);
    }

    function parsePathSegments(path) {
        if (!path) {
            return [];
        }

        return path.split('.').filter(Boolean).map(part => {
            const arrayMatch = part.match(/^(.*)\[(\d+|\*)\]$/);

            if (arrayMatch) {
                return {
                    key: arrayMatch[1],
                    isArray: true
                };
            }

            return {
                key: part,
                isArray: false
            };
        });
    }

    function collectValuesForSegments(current, segments, index = 0) {
        if (index >= segments.length) {
            return current === undefined ? [] : [current];
        }

        const segment = segments[index];
        let next = current;

        if (segment.key) {
            if (next === undefined || next === null || typeof next !== 'object' || !(segment.key in next)) {
                return [];
            }
            next = next[segment.key];
        }

        if (segment.isArray) {
            if (!Array.isArray(next)) {
                return [];
            }

            return next.flatMap(item => collectValuesForSegments(item, segments, index + 1));
        }

        return collectValuesForSegments(next, segments, index + 1);
    }

    function extractValuesOnly(obj, paths) {
        return paths.flatMap(path => collectValuesForSegments(obj, parsePathSegments(path)));
    }

    function setValuesPreviewState(nextState = {}) {
        valuesPreviewState = {
            values: Array.isArray(nextState.values) ? nextState.values : [],
            content: nextState.content || '',
            isJson: Boolean(nextState.isJson),
            count: nextState.count || 0,
            ready: Boolean(nextState.ready)
        };

        valuesPreviewOutput.value = valuesPreviewState.content;
        valuesPreviewOutput.placeholder = nextState.placeholder || 'Choose fields and options to preview extracted values.';
        valuesPreviewMeta.textContent = nextState.meta || 'Preview updates from the selected fields.';

        const disabled = !valuesPreviewState.ready;
        copyValuesPreviewBtn.disabled = disabled;
        sendValuesLeftBtn.disabled = disabled;
        sendValuesRightBtn.disabled = disabled;
    }

    function flashActionButton(button, html) {
        const original = button.innerHTML;
        button.innerHTML = html;
        setTimeout(() => {
            button.innerHTML = original;
        }, 1800);
    }

    function formatValuesPreview(values) {
        const unwrapArrays = valuesUnwrapArraysInput.checked;
        const preparedValues = unwrapArrays ? flattenExtractedValues(values) : values;

        if (!preparedValues.length) {
            return {
                values: [],
                ready: false,
                placeholder: unwrapArrays
                    ? 'No values remained after unwrapping the selected array fields.'
                    : 'No values matched the selected field paths in the current JSON.',
                meta: unwrapArrays ? '0 values found after unwrapping.' : '0 matching values found.'
            };
        }

        const selectedMode = document.querySelector('input[name="valuesOutputMode"]:checked')?.value || 'text';
        const modeSuffix = unwrapArrays ? ' Arrays unwrapped.' : '';

        if (selectedMode === 'json') {
            return {
                values: [...values],
                ready: true,
                isJson: true,
                count: preparedValues.length,
                content: JSON.stringify(preparedValues, null, 2),
                meta: `${preparedValues.length.toLocaleString()} value${preparedValues.length !== 1 ? 's' : ''} ready as a JSON array.${modeSuffix}`
            };
        }

        const separator = decodeSeparator(valuesSeparatorInput.value || ', ');
        const quoted = valuesQuotedInput.checked;
        const content = preparedValues
            .map(value => normalizeExtractedValue(value))
            .map(value => quoted ? quoteValue(value) : value)
            .join(separator);

        return {
            values: [...values],
            ready: true,
            isJson: false,
            count: preparedValues.length,
            content,
            meta: `${preparedValues.length.toLocaleString()} value${preparedValues.length !== 1 ? 's' : ''} ready as separated text.${modeSuffix}`
        };
    }

    function refreshValuesPreview() {
        if (!sourceEditor || selectedFields.size === 0) {
            setValuesPreviewState({
                values: [],
                ready: false,
                placeholder: 'Select at least one field to preview extracted values.',
                meta: 'No fields selected yet.'
            });
            return;
        }

        let json;

        try {
            json = JSON.parse(sourceEditor.getValue());
        } catch (error) {
            setValuesPreviewState({
                values: [],
                ready: false,
                placeholder: 'Source editor must contain valid JSON before values can be extracted.',
                meta: 'Source JSON is invalid.'
            });
            return;
        }

        const values = extractValuesOnly(json, Array.from(selectedFields));
        setValuesPreviewState(formatValuesPreview(values));
    }

    function renderValuesPreviewFromState() {
        if (valuesPreviewState.values.length) {
            setValuesPreviewState(formatValuesPreview(valuesPreviewState.values));
        } else {
            refreshValuesPreview();
        }
    }

    function copyValuesPreview() {
        if (!valuesPreviewState.ready) {
            return;
        }

        navigator.clipboard.writeText(valuesPreviewState.content).then(() => {
            flashActionButton(copyValuesPreviewBtn, '<i class="fas fa-check"></i> Copied!');
        }).catch(error => {
            console.error('Failed to copy values preview:', error);
            alert('Failed to copy preview to clipboard');
        });
    }

    function sendValuesPreview(target) {
        if (!valuesPreviewState.ready) {
            return;
        }

        if (target === 'source') {
            setSourceContent(valuesPreviewState.content, { isJson: valuesPreviewState.isJson, format: valuesPreviewState.isJson });
            flashActionButton(sendValuesLeftBtn, '<i class="fas fa-check"></i> Sent!');
        } else {
            setOutputContent(valuesPreviewState.content, { isJson: valuesPreviewState.isJson, format: valuesPreviewState.isJson });
            flashActionButton(sendValuesRightBtn, '<i class="fas fa-check"></i> Sent!');
        }
    }

    function setSourceContent(content, options = {}) {
        if (!sourceEditor) {
            return;
        }

        const isJson = options.isJson !== false;
        sourceValidationMode = isJson ? 'json' : 'text';
        setEditorLanguage(sourceEditor, isJson);
        sourceEditor.setValue(content);

        if (isJson && options.format) {
            setTimeout(() => {
                sourceEditor.getAction('editor.action.formatDocument').run();
            }, 100);
        }

        updateSourceStatus();
    }

    function setOutputContent(content, options = {}) {
        if (!outputEditor) {
            return;
        }

        const isJson = options.isJson !== false;
        outputValidationMode = isJson ? 'json' : 'text';
        setEditorLanguage(outputEditor, isJson);
        outputEditor.setValue(content);
        outputEditor.updateOptions({ readOnly: false });

        if (isJson && options.format) {
            setTimeout(() => {
                outputEditor.getAction('editor.action.formatDocument').run();
            }, 100);
        }

        updateOutputStatus();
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

    // Update field explorer
    function updateFieldExplorer() {
        const explorer = document.getElementById('fieldExplorer');
        if (!explorer || !sourceEditor) return;

        try {
            const json = JSON.parse(sourceEditor.getValue());
            fieldAnalysisSummary = analyzeFields(json);
            analyzedFields = fieldAnalysisSummary.fields;
            updateTypeFilterCounts(analyzedFields);

            const availablePaths = new Set(analyzedFields.map(field => field.path));
            selectedFields.forEach(path => {
                if (!availablePaths.has(path)) {
                    selectedFields.delete(path);
                }
            });

            visibleFields = getVisibleFieldsFromAnalysis(analyzedFields);

            if (analyzedFields.length === 0) {
                explorer.innerHTML = '<div class="field-empty-state"><i class="fas fa-info-circle"></i><span>No fields found.</span></div>';
                updateFieldSelection();
                return;
            }

            if (visibleFields.length === 0) {
                explorer.innerHTML = '<div class="field-empty-state"><i class="fas fa-search"></i><span>No matches.</span></div>';
                updateFieldSelection();
                return;
            }

            explorer.innerHTML = `<ul class="field-explorer">${visibleFields.map(field => renderFieldItem(field)).join('')}</ul>`;

            explorer.querySelectorAll('.field-item').forEach(item => {
                const path = item.dataset.path;
                const checkbox = item.querySelector('.field-checkbox');

                if (checkbox) {
                    checkbox.checked = selectedFields.has(path);
                    item.classList.toggle('selected', checkbox.checked);

                    checkbox.addEventListener('change', (event) => {
                        event.stopPropagation();
                        if (checkbox.checked) {
                            selectedFields.add(path);
                        } else {
                            selectedFields.delete(path);
                        }
                        item.classList.toggle('selected', checkbox.checked);
                        updateFieldSelection();
                    });
                }

                item.addEventListener('click', (event) => {
                    if (event.target === checkbox || event.target === checkbox?.parentElement) {
                        return;
                    }

                    checkbox.checked = !checkbox.checked;
                    checkbox.dispatchEvent(new Event('change'));
                });
            });

            updateFieldSelection();
        } catch (e) {
            analyzedFields = [];
            visibleFields = [];
            fieldAnalysisSummary = null;
            updateTypeFilterCounts([]);
            explorer.innerHTML = '<div class="field-empty-state"><i class="fas fa-info-circle"></i><span>Load valid JSON.</span></div>';
            updateFieldSelection();
        }
    }

    // Get value type
    function getValueType(value) {
        if (value === null) return 'null';
        if (Array.isArray(value)) return 'array';
        if (typeof value === 'object') return 'object';
        return typeof value;
    }

    function getFieldKeyFromPath(path) {
        const parts = splitFieldPath(path);

        for (let index = parts.length - 1; index >= 0; index--) {
            const part = parts[index].replace(/\[(\d+|\*)\]$/, '');
            if (part) {
                return part;
            }
        }

        return 'item';
    }

    function getFieldParentPath(path) {
        const parts = splitFieldPath(path);
        return parts.length > 1 ? parts.slice(0, -1).join('.') : '__root__';
    }

    function summarizeFieldValue(value) {
        if (value === null) {
            return 'null';
        }

        if (Array.isArray(value)) {
            return `${value.length} item${value.length !== 1 ? 's' : ''} in array`;
        }

        if (isPlainObject(value)) {
            const keys = Object.keys(value);
            if (!keys.length) {
                return 'empty object';
            }

            return `{${keys.slice(0, 3).join(', ')}${keys.length > 3 ? ', ...' : ''}}`;
        }

        const text = String(value).replace(/\s+/g, ' ').trim();
        return text.length > 72 ? `${text.slice(0, 69)}...` : (text || '""');
    }

    function addFieldSample(samples, sample) {
        if (!sample || samples.includes(sample) || samples.length >= 3) {
            return;
        }

        samples.push(sample);
    }

    function getSearchableFieldSample(value) {
        const type = getValueType(value);

        if (type === 'object' || type === 'array') {
            return '';
        }

        return summarizeFieldValue(value);
    }

    function describeJsonShape(value) {
        if (Array.isArray(value)) {
            return {
                title: `Array (${value.length})`,
                detail: `${value.length.toLocaleString()} top-level item${value.length !== 1 ? 's' : ''} ready for repeated-field filtering.`
            };
        }

        if (isPlainObject(value)) {
            const keys = Object.keys(value).length;
            return {
                title: `Object (${keys})`,
                detail: `${keys.toLocaleString()} top-level key${keys !== 1 ? 's' : ''} at the root of the document.`
            };
        }

        const type = getValueType(value);
        return {
            title: type,
            detail: 'Primitive JSON roots have no nested field browser entries.'
        };
    }

    function analyzeFields(obj) {
        const fieldMap = new Map();
        const objectContextCounts = new Map();

        function incrementObjectContext(path) {
            objectContextCounts.set(path, (objectContextCounts.get(path) || 0) + 1);
        }

        function recordField(path, value) {
            if (!path) {
                return;
            }

            if (!fieldMap.has(path)) {
                fieldMap.set(path, {
                    path,
                    key: getFieldKeyFromPath(path),
                    types: new Set(),
                    occurrences: 0,
                    samples: [],
                    searchSamples: [],
                    depth: splitFieldPath(path).length
                });
            }

            const stat = fieldMap.get(path);
            stat.occurrences += 1;
            stat.types.add(getValueType(value));
            addFieldSample(stat.samples, summarizeFieldValue(value));
            addFieldSample(stat.searchSamples, getSearchableFieldSample(value));
        }

        function walk(value, path = '') {
            if (Array.isArray(value)) {
                value.forEach(item => {
                    walk(item, path ? `${path}[0]` : '[0]');
                });
                return;
            }

            if (isPlainObject(value)) {
                incrementObjectContext(path || '__root__');

                Object.keys(value).forEach(key => {
                    const childPath = path ? `${path}.${key}` : key;
                    recordField(childPath, value[key]);
                    walk(value[key], childPath);
                });
            }
        }

        walk(obj);

        const fields = Array.from(fieldMap.values()).map(stat => {
            const types = Array.from(stat.types).sort();
            const parentPath = getFieldParentPath(stat.path);
            const parentCount = objectContextCounts.get(parentPath) || 1;
            const coverage = parentCount > 0 ? Math.min(1, stat.occurrences / parentCount) : 1;
            const primaryType = types.length === 1 ? types[0] : 'mixed';

            return {
                path: stat.path,
                key: stat.key,
                type: primaryType,
                typeLabel: primaryType === 'mixed' ? `mixed (${types.join(', ')})` : primaryType,
                types,
                occurrences: stat.occurrences,
                parentCount,
                coverage,
                coveragePercent: Math.round(coverage * 100),
                sample: stat.samples[0] || '',
                samples: stat.samples,
                depth: stat.depth,
                isSparse: coverage < 0.999,
                searchText: `${stat.path} ${stat.key} ${types.join(' ')} ${stat.searchSamples.join(' ')}`.toLowerCase()
            };
        });

        return {
            fields,
            shape: describeJsonShape(obj)
        };
    }

    function getEnabledTypeFilters() {
        return Array.from(typeFilters)
            .filter(filter => filter.checked)
            .map(filter => filter.value);
    }

    function fieldMatchesTypeFilter(field, enabledTypes) {
        return field.types.some(type => enabledTypes.includes(type));
    }

    function compareFields(left, right, mode) {
        if (mode === 'frequency') {
            return right.occurrences - left.occurrences
                || right.coverage - left.coverage
                || left.path.localeCompare(right.path);
        }

        if (mode === 'path') {
            return left.path.localeCompare(right.path);
        }

        return right.coverage - left.coverage
            || right.occurrences - left.occurrences
            || left.depth - right.depth
            || left.path.localeCompare(right.path);
    }

    function getVisibleFieldsFromAnalysis(fields) {
        const query = fieldFilterSearch.value.trim().toLowerCase();
        const enabledTypes = getEnabledTypeFilters();
        const sortMode = fieldSortMode.value || 'coverage';

        return fields
            .filter(field => fieldMatchesTypeFilter(field, enabledTypes))
            .filter(field => !query || field.searchText.includes(query))
            .sort((left, right) => compareFields(left, right, sortMode));
    }

    function updateTypeFilterCounts(fields = []) {
        const query = fieldFilterSearch.value.trim().toLowerCase();
        const counts = {
            string: 0,
            number: 0,
            boolean: 0,
            null: 0,
            array: 0,
            object: 0
        };

        fields
            .filter(field => !query || field.searchText.includes(query))
            .forEach(field => {
                field.types.forEach(type => {
                    if (type in counts) {
                        counts[type] += 1;
                    }
                });
            });

        typeFilterCountEls.forEach(element => {
            const type = element.dataset.typeCount;
            element.textContent = (counts[type] || 0).toLocaleString();
        });
    }

    function renderFieldItem(field) {
        const typeColors = {
            'string': '#10b981',
            'number': '#3b82f6',
            'boolean': '#f59e0b',
            'null': '#6b7280',
            'array': '#8b5cf6',
            'object': '#ec4899',
            'mixed': '#38bdf8'
        };

        const icon = {
            'string': 'fa-quote-right',
            'number': 'fa-hashtag',
            'boolean': 'fa-toggle-on',
            'null': 'fa-ban',
            'array': 'fa-list',
            'object': 'fa-cube',
            'mixed': 'fa-shuffle'
        }[field.type] || 'fa-circle';

        const coverageWidth = Math.max(6, Math.round(field.coverage * 100));
        const sampleMarkup = field.sample ? `<div class="field-sample">Sample: ${escapeHtml(field.sample)}</div>` : '';
        const coverageNote = field.parentCount > 1
            ? `${field.coveragePercent}% of parent objects`
            : `${field.occurrences.toLocaleString()} match${field.occurrences !== 1 ? 'es' : ''}`;

        return `
            <li class="field-item" data-path="${escapeHtml(field.path)}" data-field="${escapeHtml(field.key)}" data-type="${escapeHtml(field.type)}">
                <input type="checkbox" class="field-checkbox" data-path="${escapeHtml(field.path)}" />
                <i class="fas ${icon} field-icon" style="color: ${typeColors[field.type] || '#999'};"></i>
                <div class="field-body">
                    <div class="field-topline">
                        <span class="field-path">${escapeHtml(field.path)}</span>
                        <span class="field-presence">${field.occurrences.toLocaleString()}/${field.parentCount.toLocaleString()}</span>
                    </div>
                    <div class="field-meta">
                        <span class="field-type">${escapeHtml(field.typeLabel)}</span>
                        <span class="field-coverage-note">${escapeHtml(coverageNote)}</span>
                    </div>
                    ${sampleMarkup}
                    <div class="field-coverage-track">
                        <div class="field-coverage-bar" style="width: ${coverageWidth}%;"></div>
                    </div>
                </div>
            </li>
        `;
    }

    function updateFilterWorkbenchStats() {
        const selectedCount = selectedFields.size;
        const selectedVisibleCount = visibleFields.filter(field => selectedFields.has(field.path)).length;
        const query = fieldFilterSearch.value.trim();

        filterSelectionHeadline.textContent = `${selectedCount.toLocaleString()} selected`;
        filterSelectedCopy.textContent = selectedCount
            ? `${selectedVisibleCount.toLocaleString()} visible`
            : 'None';

        if (!fieldAnalysisSummary) {
            filterShapeValue.textContent = 'Empty';
            filterFieldsValue.textContent = '0';
            filterVisibleValue.textContent = '0';
            filterSparseValue.textContent = '0';
            fieldBrowserCopy.textContent = 'Load JSON';
            return;
        }

        const totalFields = analyzedFields.length;
        const visibleCount = visibleFields.length;
        const sparseVisibleCount = visibleFields.filter(field => field.isSparse).length;

        filterShapeValue.textContent = fieldAnalysisSummary.shape.title;
        filterFieldsValue.textContent = totalFields.toLocaleString();
        filterVisibleValue.textContent = visibleCount.toLocaleString();
        filterSparseValue.textContent = sparseVisibleCount.toLocaleString();
        fieldBrowserCopy.textContent = visibleCount
            ? (query
                ? `${visibleCount.toLocaleString()} match${visibleCount !== 1 ? 'es' : ''}`
                : `${visibleCount.toLocaleString()} visible`)
            : 'No matches';
    }

    // Update field selection visual state
    function updateFieldSelection() {
        const count = selectedFields.size;
        applyFilterBtn.innerHTML = `<i class="fas fa-filter"></i> Apply${count > 0 ? ` (${count})` : ''}`;
        applyFilterBtn.disabled = count === 0;
        valuesExtractorBtn.innerHTML = `<i class="fas fa-list-ol"></i> Extract${count > 0 ? ` (${count})` : ''}`;
        valuesExtractorBtn.disabled = count === 0;
        updateSelectedFieldsList();
        updateFilterWorkbenchStats();
        refreshValuesPreview();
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
            const filtered = extractSelectedFields(json, paths, getFilterDepthSettings());
            
            if (outputEditor) {
                setOutputContent(JSON.stringify(filtered, null, 2), { isJson: true, format: true });
            }
        } catch (e) {
            alert('Error applying filter: ' + e.message);
            console.error('Filter error:', e);
        }
    }

    // Extract selected fields from JSON by path
    function extractSelectedFields(obj, paths, options = {}) {
        if (paths.length === 0) return {};

        if (Array.isArray(obj)) {
            const rootArrayPaths = paths.filter(isRootArrayFieldPath);

            if (rootArrayPaths.length === paths.length) {
                const relativePaths = rootArrayPaths
                    .map(stripRootArrayFieldPath)
                    .filter(path => path !== '');

                const filteredItems = obj.map(item => extractSelectedFields(item, relativePaths, options));

                while (filteredItems.length > 0 && !hasStructuredContent(filteredItems[filteredItems.length - 1])) {
                    filteredItems.pop();
                }

                return filteredItems;
            }
        }
        
        const result = {};
        
        // For each selected path, extract the value and build the nested structure
        paths.forEach(path => {
            const outputPath = getFilteredOutputPath(path, options);

            try {
                // Check if path contains array notation - if so, extract from all array items
                const hasArrayNotation = /\[(\d+|\*)\]/.test(path);
                
                if (hasArrayNotation) {
                    // Extract all instances from arrays
                    const extraction = extractAllInstances(obj, path);
                    if (extraction && extraction._isArrayExtraction) {
                        const outputArrayExtraction = buildOutputArrayExtraction(extraction, outputPath);

                        if (outputArrayExtraction) {
                            setValueByPathWithStructure(result, outputPath, outputArrayExtraction, true);
                        } else {
                            const extractedValues = getArrayExtractionValues(extraction);
                            if (extractedValues.length > 0) {
                                setValueByPathWithStructure(
                                    result,
                                    outputPath,
                                    extractedValues.length === 1 ? extractedValues[0] : extractedValues,
                                    false
                                );
                            }
                        }
                    } else if (extraction !== undefined && extraction !== null) {
                        setValueByPathWithStructure(result, outputPath, extraction, false);
                    }
                } else {
                    // Regular path extraction
                    const value = getValueByPath(obj, path);
                    if (value !== undefined && value !== null) {
                        setValueByPathWithStructure(result, outputPath, value, false);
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

    function splitFieldPath(path) {
        return path ? path.split('.').filter(Boolean) : [];
    }

    function isRootArrayFieldPath(path) {
        const parts = splitFieldPath(path);
        return parts.length > 0 && /^\[(\d+|\*)\]$/.test(parts[0]);
    }

    function stripRootArrayFieldPath(path) {
        const parts = splitFieldPath(path);

        if (parts.length === 0 || !/^\[(\d+|\*)\]$/.test(parts[0])) {
            return path;
        }

        return parts.slice(1).join('.');
    }

    function getFilteredOutputPath(path, options = {}) {
        const parts = splitFieldPath(path);

        if (parts.length === 0) {
            return path;
        }

        if (options.mode === 'parents') {
            const keepCount = Math.max(1, (options.parentDepth || 0) + 1);
            return parts.slice(-keepCount).join('.');
        }

        if (options.mode === 'afterRoot') {
            const startIndex = Math.min(parts.length - 1, Math.max(0, options.parentDepth || 0));
            return parts.slice(startIndex).join('.');
        }

        return path;
    }

    function getArrayExtractionValues(extraction) {
        if (!extraction || !Array.isArray(extraction._values)) {
            return [];
        }

        if (
            extraction._values.length > 0 &&
            typeof extraction._values[0] === 'object' &&
            extraction._values[0] !== null &&
            '_index' in extraction._values[0] &&
            'value' in extraction._values[0]
        ) {
            return extraction._values.map(item => item.value);
        }

        return extraction._values;
    }

    function buildOutputArrayExtraction(extraction, outputPath) {
        const outputParts = splitFieldPath(outputPath);
        const outputArrayIndex = outputParts.findIndex(part => /^(.+)\[(\d+|\*)\]$/.test(part));

        if (outputArrayIndex === -1) {
            return null;
        }

        const arrayMatch = outputParts[outputArrayIndex].match(/^(.+)\[(\d+|\*)\]$/);
        if (!arrayMatch) {
            return null;
        }

        return {
            _isArrayExtraction: true,
            _arrayKey: arrayMatch[1],
            _pathBeforeArray: outputParts.slice(0, outputArrayIndex),
            _pathAfterArray: outputParts.slice(outputArrayIndex + 1),
            _values: extraction._values
        };
    }

    function isPlainObject(value) {
        return typeof value === 'object' && value !== null && !Array.isArray(value);
    }

    function hasStructuredContent(value) {
        if (Array.isArray(value)) {
            return value.some(item => hasStructuredContent(item));
        }

        if (isPlainObject(value)) {
            const keys = Object.keys(value);
            return keys.length > 0 && keys.some(key => hasStructuredContent(value[key]));
        }

        return value !== undefined;
    }

    function valuesEqual(left, right) {
        return JSON.stringify(left) === JSON.stringify(right);
    }

    function mergeLeafValues(existingValue, incomingValue) {
        if (existingValue === undefined) {
            return incomingValue;
        }

        if (isPlainObject(existingValue) && isPlainObject(incomingValue)) {
            return mergeObjects(existingValue, incomingValue);
        }

        const existingItems = Array.isArray(existingValue) ? [...existingValue] : [existingValue];
        const incomingItems = Array.isArray(incomingValue) ? incomingValue : [incomingValue];

        incomingItems.forEach(item => {
            if (!existingItems.some(existingItem => valuesEqual(existingItem, item))) {
                existingItems.push(item);
            }
        });

        return existingItems;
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
                    nestedCurrent[lastPart] = mergeLeafValues(nestedCurrent[lastPart], item.value);
                });
                
                // Remove empty items at the end
                while (current[_arrayKey].length > 0 && 
                       Object.keys(current[_arrayKey][current[_arrayKey].length - 1]).length === 0) {
                    current[_arrayKey].pop();
                }
            } else {
                // No specific field extraction, just use the values as-is
                current[_arrayKey] = mergeLeafValues(current[_arrayKey], _values);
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
            const incomingValues = Array.isArray(value) ? value : [value];
            incomingValues.forEach(item => {
                if (!current[key].some(existingItem => valuesEqual(existingItem, item))) {
                    current[key].push(item);
                }
            });
        } else {
            current[lastPart] = mergeLeafValues(current[lastPart], value);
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
    function updateStatus(editor, linesEl, charsEl, validationEl, statusBadge, options = {}) {
        if (!editor) return;
        const content = editor.getValue();
        const model = editor.getModel();
        const lines = model ? model.getLineCount() : content.split('\n').length;
        const chars = content.length;
        const validationMode = options.validationMode || 'json';
        
        linesEl.textContent = `${lines} line${lines !== 1 ? 's' : ''}`;
        charsEl.textContent = `${chars.toLocaleString()} character${chars !== 1 ? 's' : ''}`;
        
        // Validate JSON
        if (content.trim()) {
            if (validationMode === 'text') {
                validationEl.innerHTML = '<i class="fas fa-align-left"></i> <span>Text output</span>';
                validationEl.className = 'status-item';
                statusBadge.textContent = 'Text';
                statusBadge.style.background = '#0ea5e9';

                if (model) {
                    monaco.editor.setModelMarkers(model, 'json', []);
                }

                return;
            }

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
            document.getElementById('sourceStatus'),
            { validationMode: sourceValidationMode }
        );
    }

    function updateOutputStatus() {
        updateStatus(
            outputEditor,
            document.getElementById('outputLines'),
            document.getElementById('outputChars'),
            document.getElementById('outputValidation'),
            document.getElementById('outputStatus'),
            { validationMode: outputValidationMode }
        );
    }

    // Repair malformed JSON using the jsonrepair library.
    // The UMD bundle exposes window.JSONRepair = { jsonrepair: fn }.
    // Falls back to basic regex patches if the library failed to load.
    function safeFixJSON(json) {
        const repairFn = window.JSONRepair?.jsonrepair ?? null;

        if (repairFn) {
            return repairFn(json);
        }

        // Minimal fallback
        let fixed = json.trim();
        fixed = fixed.replace(/,(\s*[}\]])/g, '$1');
        fixed = fixed.replace(/}\s*\{/g, '},{');
        fixed = fixed.replace(/]\s*\[/g, '],[');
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
            setOutputContent(beautified, { isJson: true, format: true });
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
            setOutputContent(minified, { isJson: true });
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
            JSON.parse(source);
            alert('JSON is already valid!');
            return;
        } catch (e) {
            // fall through to repair
        }

        try {
            const fixed = safeFixJSON(source);
            // Beautify the repaired JSON before writing it back
            const beautified = JSON.stringify(JSON.parse(fixed), null, 2);
            sourceEditor.setValue(beautified);
            alert('✓ JSON repaired successfully!');
        } catch (e) {
            alert('✗ Could not repair JSON:\n\n' + e.message + '\n\nPlease fix manually.');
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
        const sourceModeBeforeSwap = sourceValidationMode;
        const outputModeBeforeSwap = outputValidationMode;
        const temp = sourceEditor.getValue();
        sourceEditor.setValue(outputEditor.getValue());
        outputEditor.setValue(temp);
        sourceValidationMode = outputModeBeforeSwap;
        outputValidationMode = sourceModeBeforeSwap;
        setEditorLanguage(sourceEditor, sourceValidationMode === 'json');
        setEditorLanguage(outputEditor, outputValidationMode === 'json');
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
                sourceValidationMode = 'json';
                setEditorLanguage(sourceEditor, true);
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
            if (sourceEditor) {
                sourceValidationMode = 'json';
                setEditorLanguage(sourceEditor, true);
                sourceEditor.setValue('');
            }
            if (outputEditor) {
                outputValidationMode = 'json';
                setEditorLanguage(outputEditor, true);
                outputEditor.setValue('');
            }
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
