<?php

function pdfToWordPythonBinary(): string {
    $venvPython = '/opt/doki-python/bin/python3';
    return file_exists($venvPython) ? $venvPython : 'python3';
}

function pdfToWordRunCommand(array $command, int $timeout = 300): array {
    $escapedCommand = implode(' ', array_map('escapeshellarg', $command));
    $wrappedCommand = $escapedCommand . '; printf "\\n__DOKI_EXIT__:%s" "$?"';
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $process = proc_open(['/bin/sh', '-lc', $wrappedCommand], $descriptors, $pipes, __DIR__);
    if (!is_resource($process)) {
        return [
            'success' => false,
            'output' => '',
            'error' => 'Failed to start converter process',
        ];
    }

    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    $stdout = '';
    $stderr = '';
    $start = microtime(true);
    $timedOut = false;

    while (true) {
        $status = proc_get_status($process);
        $stdout .= stream_get_contents($pipes[1]);
        $stderr .= stream_get_contents($pipes[2]);

        if (!$status['running']) {
            break;
        }

        if ((microtime(true) - $start) >= $timeout) {
            $timedOut = true;
            proc_terminate($process, 15);
            usleep(200000);
            $status = proc_get_status($process);
            if ($status['running']) {
                proc_terminate($process, 9);
            }
            break;
        }

        usleep(50000);
    }

    $stdout .= stream_get_contents($pipes[1]);
    $stderr .= stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);

    $exitCode = null;
    if (preg_match('/(?:^|\n)__DOKI_EXIT__:(\d+)\s*$/', $stdout, $matches)) {
        $exitCode = (int)$matches[1];
        $stdout = preg_replace('/(?:^|\n)__DOKI_EXIT__:\d+\s*$/', '', $stdout) ?? $stdout;
    }

    $output = trim($stdout . ($stderr !== '' ? "\n" . $stderr : ''));
    if ($timedOut) {
        return [
            'success' => false,
            'output' => $output,
            'error' => 'Conversion timed out after ' . $timeout . 's',
        ];
    }

    return [
        'success' => $exitCode === 0,
        'output' => $output,
        'error' => $exitCode === 0 ? '' : ($output !== '' ? $output : 'Converter failed'),
    ];
}

function pdfToWordCheckConverter(AppContext $app): array {
    $result = pdfToWordRunCommand([
        pdfToWordPythonBinary(),
        '-c',
        'from pdf2docx import Converter; import fitz; print("ok")',
    ], 30);

    if ($result['success']) {
        return ['success' => true];
    }

    return [
        'success' => false,
        'error' => trim((string)($result['output'] ?? '')) ?: 'PDF extraction tools are unavailable',
    ];
}

function pdfToWordConvertFile(AppContext $app, string $inputPath, string $outputPath): array {
    if (!file_exists($inputPath)) {
        return ['success' => false, 'error' => 'Input PDF file was not found'];
    }

    $outputDir = dirname($outputPath);
    if (!is_dir($outputDir) && !mkdir($outputDir, 0755, true) && !is_dir($outputDir)) {
        return ['success' => false, 'error' => 'Failed to create output directory'];
    }

    $converterScript = __DIR__ . '/converter.py';
    $result = pdfToWordRunCommand([
        pdfToWordPythonBinary(),
        $converterScript,
        '--input',
        $inputPath,
        '--output',
        $outputPath,
    ], 600);

    if (!$result['success']) {
        $message = trim((string)($result['error'] ?? $result['output'] ?? '')) ?: 'Failed to convert PDF to DOCX';
        return ['success' => false, 'error' => $message];
    }

    if (!file_exists($outputPath) || filesize($outputPath) === 0) {
        return ['success' => false, 'error' => 'Converter did not produce a DOCX file'];
    }

    return ['success' => true, 'size' => filesize($outputPath) ?: 0];
}
