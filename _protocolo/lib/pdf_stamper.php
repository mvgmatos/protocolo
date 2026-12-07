<?php
/**
 * Aplica fisicamente os carimbos de validação / assinatura digital diretamente no arquivo PDF.
 * Suporta restauração atômica direta em PHP e carimbagem standalone (sem dependência de node_modules).
 */

require_once __DIR__ . '/../config.php';

function findNodeBinary(): ?string {
    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        $out = @shell_exec('where node 2>nul');
        if ($out) {
            $lines = explode("\n", trim($out));
            $p = trim($lines[0] ?? '');
            if (!empty($p) && file_exists($p)) return $p;
        }
        return 'node';
    }

    $candidates = [
        '/usr/bin/node',
        '/usr/local/bin/node',
        '/bin/node',
        '/opt/alt/alt-nodejs20/root/usr/bin/node',
        '/opt/alt/alt-nodejs18/root/usr/bin/node',
        '/opt/alt/alt-nodejs16/root/usr/bin/node',
        '/opt/cpanel/ea-nodejs20/bin/node',
        '/opt/cpanel/ea-nodejs18/bin/node'
    ];
    foreach ($candidates as $c) {
        if (@file_exists($c) && @is_executable($c)) return $c;
    }
    $which = @shell_exec('which node 2>/dev/null');
    if ($which && trim($which) && @file_exists(trim($which))) {
        return trim($which);
    }
    return 'node';
}

function resolveMatrixPdfPath(string $fileName, string $activePath): ?string {
    $matrizesDir = UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . 'matrizes';
    $dotMatrizesDir = UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . '.matrizes';

    if (!is_dir($matrizesDir)) @mkdir($matrizesDir, 0777, true);
    if (!is_dir($dotMatrizesDir)) @mkdir($dotMatrizesDir, 0777, true);

    $candidates = [
        $matrizesDir . DIRECTORY_SEPARATOR . $fileName,
        $dotMatrizesDir . DIRECTORY_SEPARATOR . $fileName,
        UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . preg_replace('/\.pdf$/i', '_orig.pdf', $fileName)
    ];

    $idPrefix = strtok($fileName, '_');
    if ($idPrefix) {
        $candidates[] = UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . preg_replace('/^' . preg_quote($idPrefix, '/') . '_/', $idPrefix . '_orig_', $fileName);
    }

    foreach ($candidates as $cand) {
        if (file_exists($cand) && filesize($cand) > 0) {
            return $cand;
        }
    }

    if ($idPrefix) {
        $glob1 = glob($matrizesDir . DIRECTORY_SEPARATOR . $idPrefix . '_*.pdf');
        if (!empty($glob1) && file_exists($glob1[0]) && filesize($glob1[0]) > 0) {
            return $glob1[0];
        }
        $glob2 = glob($dotMatrizesDir . DIRECTORY_SEPARATOR . $idPrefix . '_*.pdf');
        if (!empty($glob2) && file_exists($glob2[0]) && filesize($glob2[0]) > 0) {
            return $glob2[0];
        }
    }

    // Se a matriz ainda não existia mas o arquivo ativo existe, cria uma cópia matriz limpa
    if (file_exists($activePath) && filesize($activePath) > 0) {
        $target = $matrizesDir . DIRECTORY_SEPARATOR . $fileName;
        @copy($activePath, $target);
        @copy($activePath, $dotMatrizesDir . DIRECTORY_SEPARATOR . $fileName);
        @chmod($target, 0666);
        return $target;
    }

    return null;
}

function restampTaxDocPdf(array $doc): void {
    $fileName = !empty($doc['fileName']) ? basename($doc['fileName']) : (!empty($doc['filePath']) ? basename($doc['filePath']) : '');
    if (empty($fileName)) return;

    $uploadDir = UPLOADS_TAXACAO_DIR;
    if (!is_dir($uploadDir)) @mkdir($uploadDir, 0777, true);

    $activePath = $uploadDir . DIRECTORY_SEPARATOR . $fileName;
    $matrixPath = resolveMatrixPdfPath($fileName, $activePath);

    $hasInsp = !empty($doc['signatureInsp']) && is_array($doc['signatureInsp']) && !empty($doc['signatureInsp']['status']);
    $hasTax = !empty($doc['signatureTax']) && is_array($doc['signatureTax']) && !empty($doc['signatureTax']['status']);

    // 1. SE NENHUMA VALIDAÇÃO ESTIVER ATIVA (Ambas removidas ou vazias):
    // Restaura o PDF original limpo imediatamente pelo próprio PHP (zero dependência externa)
    if (!$hasInsp && !$hasTax) {
        if ($matrixPath && file_exists($matrixPath)) {
            @copy($matrixPath, $activePath);
            @chmod($activePath, 0666);
            @touch($activePath);
        }
        return;
    }

    // 2. SE HOUVER VALIDAÇÃO ATIVA:
    // O stamper lê a matriz limpa e aplica apenas os carimbos ativos diretamente no arquivo final.
    if (!function_exists('shell_exec')) {
        return;
    }

    // Prioriza o script compilado autônomo (sem necessidade de node_modules)
    $scriptPath = __DIR__ . DIRECTORY_SEPARATOR . 'stamper.bundle.cjs';
    if (!file_exists($scriptPath)) {
        $scriptPath = __DIR__ . DIRECTORY_SEPARATOR . 'stamper.cjs';
    }
    if (!file_exists($scriptPath)) return;

    $nodeBin = findNodeBinary();
    $tmpJson = tempnam(sys_get_temp_dir(), 'tax_stamp_');
    file_put_contents($tmpJson, json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    try {
        $cmd = escapeshellarg($nodeBin) . ' ' . escapeshellarg($scriptPath) . ' ' . escapeshellarg($tmpJson) . ' 2>&1';
        $out = @shell_exec($cmd);
        if ($out && stripos($out, 'error') !== false) {
            error_log("restampTaxDocPdf notice: " . $out);
        }
        if (file_exists($activePath)) {
            @chmod($activePath, 0666);
            @touch($activePath);
        }
    } catch (Throwable $e) {
        error_log("restampTaxDocPdf exception: " . $e->getMessage());
    } finally {
        @unlink($tmpJson);
    }
}
