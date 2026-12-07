<?php
/**
 * Exportação de Guia de Ocorrência em PDF (A3 Paisagem)
 */

function findChromiumExecutable(): ?string {
    $envPath = getenv('CHROME_PATH') ?: getenv('PUPPETEER_EXECUTABLE_PATH');
    if ($envPath && file_exists($envPath)) return $envPath;

    $candidates = [];
    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        $progFiles = getenv('ProgramFiles') ?: 'C:\\Program Files';
        $progFilesX86 = getenv('ProgramFiles(x86)') ?: 'C:\\Program Files (x86)';
        $localApp = getenv('LOCALAPPDATA') ?: '';

        $candidates = [
            $progFiles . '\\Google\\Chrome\\Application\\chrome.exe',
            $progFilesX86 . '\\Google\\Chrome\\Application\\chrome.exe',
            $localApp . '\\Google\\Chrome\\Application\\chrome.exe',
            $progFiles . '\\Microsoft\\Edge\\Application\\msedge.exe',
            $progFilesX86 . '\\Microsoft\\Edge\\Application\\msedge.exe',
            $localApp . '\\Microsoft\\Edge\\Application\\msedge.exe',
        ];
    } else {
        $candidates = [
            '/usr/bin/google-chrome',
            '/usr/bin/google-chrome-stable',
            '/usr/bin/chromium-browser',
            '/usr/bin/chromium'
        ];
    }

    foreach ($candidates as $c) {
        if ($c && file_exists($c)) return $c;
    }
    return null;
}

function renderHtmlToPdf(string $html, string $outputPdfPath): bool {
    if (!function_exists('shell_exec')) {
        throw new Exception('Execução de processos externos (shell_exec) está desabilitada nas configurações deste servidor.', 500);
    }

    $browser = findChromiumExecutable();
    if (!$browser) {
        throw new Exception('Navegador Chromium (Chrome/Edge) não encontrado no servidor para renderização em PDF.', 500);
    }

    $tempId = 'guide_a3_' . time() . '_' . substr(md5(random_bytes(8)), 0, 6);
    $tempHtmlPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "{$tempId}.html";

    // Sanitização de HTML
    $sanitized = preg_replace('/<script\b[^<]*(?:(?!<\/script>)<[^<]*)*<\/script>/i', '', $html);
    $sanitized = preg_replace('/<iframe\b[^>]*>(.*?)<\/iframe>/i', '', $sanitized);
    $sanitized = preg_replace('/<meta\b[^>]*http-equiv\s*=\s*["\']?refresh["\']?[^>]*>/i', '', $sanitized);

    file_put_contents($tempHtmlPath, $sanitized);
    $fileUrl = 'file:///' . str_replace('\\', '/', $tempHtmlPath);

    $args = [
        escapeshellarg($browser),
        '--headless=new',
        '--disable-gpu',
        '--no-sandbox',
        '--disable-extensions',
        '--disable-javascript',
        '--no-pdf-header-footer',
        '--run-all-compositor-stages-before-draw',
        '--print-to-pdf=' . escapeshellarg($outputPdfPath),
        escapeshellarg($fileUrl)
    ];

    $cmd = implode(' ', $args);
    try {
        @shell_exec($cmd);
    } catch (Throwable $e) {
        // Silencia erro fatal se bloqueado
    }

    @unlink($tempHtmlPath);
    return file_exists($outputPdfPath) && filesize($outputPdfPath) > 0;
}
