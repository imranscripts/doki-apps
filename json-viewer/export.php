<?php
/**
 * JSON Viewer App - Excel Export Handler
 * 
 * Exports JSON data to Excel (.xlsx) with dot notation for nested structures.
 */

require_once __DIR__ . '/../../includes/AppContext.php';

$app = new AppContext('json-viewer');
$user = $app->requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die('Method not allowed');
}

$jsonData = $_POST['json_data'] ?? '';
if (!$jsonData) {
    http_response_code(400);
    die('No JSON data provided');
}

$data = json_decode($jsonData, true);
if ($data === null) {
    http_response_code(400);
    die('Invalid JSON data');
}

// Flatten JSON with dot notation
function flattenJson($data, $prefix = '', $result = []) {
    if (is_array($data)) {
        // Check if it's an associative array (object) or indexed array
        $isAssoc = array_keys($data) !== range(0, count($data) - 1);
        
        if ($isAssoc || empty($data)) {
            // Object or empty array: flatten keys
            foreach ($data as $key => $value) {
                $newKey = $prefix ? "$prefix.$key" : $key;
                if (is_array($value) || is_object($value)) {
                    $result = flattenJson($value, $newKey, $result);
                } else {
                    $result[$newKey] = formatValue($value);
                }
            }
        } else {
            // Indexed array: keep as array notation in key
            foreach ($data as $index => $item) {
                $newKey = $prefix ? "$prefix[$index]" : "[$index]";
                if (is_array($item) || is_object($item)) {
                    $result = flattenJson($item, $newKey, $result);
                } else {
                    $result[$newKey] = formatValue($item);
                }
            }
        }
    } elseif (is_object($data)) {
        foreach ($data as $key => $value) {
            $newKey = $prefix ? "$prefix.$key" : $key;
            if (is_array($value) || is_object($value)) {
                $result = flattenJson($value, $newKey, $result);
            } else {
                $result[$newKey] = formatValue($value);
            }
        }
    } else {
        // Primitive value
        $result[$prefix ?: 'value'] = formatValue($data);
    }
    
    return $result;
}

// Format value for Excel
function formatValue($value) {
    if (is_bool($value)) {
        return $value ? 'TRUE' : 'FALSE';
    } elseif (is_null($value)) {
        return '';
    } elseif (is_array($value) || is_object($value)) {
        return json_encode($value);
    } else {
        return (string)$value;
    }
}

// Handle different JSON structures
$rows = [];

if (is_array($data) && !empty($data) && isset($data[0]) && (is_array($data[0]) || is_object($data[0]))) {
    // Array of objects/arrays: each item is a row
    foreach ($data as $rowIndex => $row) {
        $flattened = flattenJson($row, '', []);
        $rows[] = $flattened;
    }
} else {
    // Single object, array, or primitive: create one row
    $flattened = flattenJson($data, '', []);
    $rows[] = $flattened;
}

// Collect all unique keys
$allKeys = [];
foreach ($rows as $row) {
    $allKeys = array_merge($allKeys, array_keys($row));
}
$allKeys = array_unique($allKeys);
sort($allKeys);

// Ensure all rows have all keys (fill missing with empty)
foreach ($rows as &$row) {
    foreach ($allKeys as $key) {
        if (!isset($row[$key])) {
            $row[$key] = '';
        }
    }
    // Sort row keys to match header order
    $row = array_merge(array_flip($allKeys), $row);
    foreach ($row as $k => $v) {
        if (!in_array($k, $allKeys)) {
            unset($row[$k]);
        }
    }
    $row = array_intersect_key($row, array_flip($allKeys));
}
unset($row);

// Generate CSV (simpler and works everywhere)
// For proper XLSX, we'd need a library, but CSV is Excel-compatible
$csvContent = '';
$csvContent .= "\xEF\xBB\xBF"; // UTF-8 BOM for Excel

// Header row
$csvContent .= '"' . implode('","', array_map(function($key) {
    return str_replace('"', '""', $key);
}, $allKeys)) . '"' . "\n";

// Data rows
foreach ($rows as $row) {
    $csvRow = [];
    foreach ($allKeys as $key) {
        $value = $row[$key] ?? '';
        // Value is already formatted by formatValue(), just escape quotes
        $csvRow[] = str_replace('"', '""', (string)$value);
    }
    $csvContent .= '"' . implode('","', $csvRow) . '"' . "\n";
}

// Generate filename
$filename = 'json-export-' . date('Y-m-d-His') . '.csv';

// Log export
$app->audit('json_exported', null, 'Exported JSON to Excel (CSV format)');

// Send file
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"');
header('Content-Length: ' . strlen($csvContent));
header('Cache-Control: private, max-age=0');
header('Pragma: no-cache');

echo $csvContent;
exit;
