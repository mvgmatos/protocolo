<?php
/**
 * Diagnóstico de Ambiente - SISAP Digital
 * Permite verificar em 1 clique permissões, extensões PHP e banco de dados na Hostinger.
 */
header('Content-Type: text/html; charset=utf-8');
require_once __DIR__ . '/config.php';

$results = [];

// 1. Versão do PHP
$phpVersion = phpversion();
$phpOk = version_compare($phpVersion, '8.1.0', '>=');
$results[] = [
    'test' => 'Versão do PHP (mínimo 8.1)',
    'status' => $phpOk,
    'detail' => "Versão atual: $phpVersion " . ($phpOk ? '✅' : '❌ (Altere para PHP 8.2 ou 8.3 no painel da Hostinger)')
];

// 2. Extensões Obrigatórias
$exts = ['pdo', 'pdo_sqlite', 'sqlite3', 'mbstring', 'json'];
foreach ($exts as $ext) {
    $loaded = extension_loaded($ext);
    $results[] = [
        'test' => "Extensão PHP: $ext",
        'status' => $loaded,
        'detail' => $loaded ? 'Instalada e ativa ✅' : '❌ NÃO INSTALADA (Ative no painel da Hostinger em Avançado > Configuração do PHP > Extensões)'
    ];
}

// 3. Verificação do Arquivo do Banco de Dados
$dbExists = file_exists(DB_FILE);
$dbSize = $dbExists ? round(filesize(DB_FILE) / 1024 / 1024, 2) . ' MB' : '0 MB';
$results[] = [
    'test' => "Arquivo do Banco de Dados: " . basename(DB_FILE),
    'status' => $dbExists && filesize(DB_FILE) > 1000,
    'detail' => $dbExists ? "Localizado em " . DB_FILE . " (Tamanho: $dbSize) ✅" : "❌ NÃO ENCONTRADO em: " . DB_FILE . " (Você enviou a pasta 'data' e o arquivo 'sisap.sqlite'?)"
];

// 4. Permissões de Escrita (Pastas e Arquivos)
$dataWritable = is_writable(DATA_DIR);
$results[] = [
    'test' => "Permissão de escrita na pasta 'data/'",
    'status' => $dataWritable,
    'detail' => $dataWritable ? 'Pasta data/ possui permissão de escrita ✅' : '❌ SEM PERMISSÃO DE ESCRITA! Defina permissão 775 ou 777 na pasta data/'
];

if ($dbExists) {
    $dbWritable = is_writable(DB_FILE);
    $results[] = [
        'test' => "Permissão de escrita no arquivo 'sisap.sqlite'",
        'status' => $dbWritable,
        'detail' => $dbWritable ? 'Arquivo sisap.sqlite possui permissão de escrita ✅' : '❌ SEM PERMISSÃO DE ESCRITA! Defina permissão 775 ou 777 no arquivo sisap.sqlite'
    ];
}

$uploadsWritable = is_writable(UPLOADS_DIR);
$results[] = [
    'test' => "Permissão de escrita na pasta 'uploads/'",
    'status' => $uploadsWritable,
    'detail' => $uploadsWritable ? 'Pasta uploads/ possui permissão de escrita ✅' : '⚠️ Defina permissão 775 ou 777 na pasta uploads/ para anexar PDFs'
];

// Permissões da pasta de Taxação e Matrizes
$taxWritable = is_dir(UPLOADS_TAXACAO_DIR) && is_writable(UPLOADS_TAXACAO_DIR);
$results[] = [
    'test' => "Permissão de escrita em 'uploads/taxacao/'",
    'status' => $taxWritable,
    'detail' => $taxWritable ? 'Pasta uploads/taxacao/ pronta para armazenar PDFs ativos ✅' : '⚠️ Defina permissão 775 ou 777 na pasta uploads/taxacao/'
];

$matrizesDir = UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . 'matrizes';
if (!is_dir($matrizesDir)) @mkdir($matrizesDir, 0777, true);
$matWritable = is_dir($matrizesDir) && is_writable($matrizesDir);
$results[] = [
    'test' => "Permissão de escrita em 'uploads/taxacao/matrizes/'",
    'status' => $matWritable,
    'detail' => $matWritable ? 'Pasta matrizes/ pronta para manter originais e reversão de carimbos ✅' : '⚠️ Defina permissão 775 ou 777 na pasta uploads/taxacao/matrizes/'
];

// Verificação do Motor de Carimbagem Digital (Node.js e Stamper Bundle)
require_once __DIR__ . '/lib/pdf_stamper.php';
$nodeBin = findNodeBinary();
$nodeVersion = '';
if ($nodeBin) {
    $out = @shell_exec(escapeshellarg($nodeBin) . ' -v 2>&1');
    if ($out && preg_match('/v\d+\.\d+/', $out)) {
        $nodeVersion = trim($out);
    }
}
$bundlePath = __DIR__ . '/lib/stamper.bundle.cjs';
$bundleExists = file_exists($bundlePath);
$results[] = [
    'test' => "Motor de Carimbagem Standalone (stamper.bundle.cjs)",
    'status' => $bundleExists,
    'detail' => $bundleExists ? "stamper.bundle.cjs autônomo presente (" . round(filesize($bundlePath)/1024) . " KB) ✅" : "❌ stamper.bundle.cjs não encontrado em lib/"
];
$results[] = [
    'test' => "Ambiente Node.js no Servidor (Carimbador Oficial)",
    'status' => !empty($nodeVersion),
    'detail' => !empty($nodeVersion) ? "Node.js ativo: $nodeVersion (Binário: $nodeBin) ✅" : "ℹ️ Node.js não detectado no shell_exec (Reversão de carimbos opera diretamente em PHP nativo; carimbos novos requerem Node ativo)"
];

// 5. Teste de Conexão e Leitura do Banco
$dbReadOk = false;
$dbWriteOk = false;
$dbError = '';
$userCount = 0;

if ($dbExists && extension_loaded('pdo_sqlite')) {
    try {
        require_once __DIR__ . '/lib/db.php';
        $db = getDb();
        $userCount = $db->query("SELECT count(*) FROM users")->fetchColumn();
        $dbReadOk = true;

        // Teste de escrita (transação temporária com rollback)
        $firstUserId = $db->query("SELECT id FROM users LIMIT 1")->fetchColumn();
        if ($firstUserId) {
            $db->beginTransaction();
            $testToken = 'diag_test_' . bin2hex(random_bytes(8));
            $now = nowIso();
            $stmt = $db->prepare("INSERT INTO sessions (token, user_id, created_at, expires_at) VALUES (?, ?, ?, ?)");
            $stmt->execute([$testToken, $firstUserId, $now, $now]);
            $db->rollBack();
            $dbWriteOk = true;
        }
    } catch (Throwable $e) {
        $dbError = $e->getMessage();
    }
}

$results[] = [
    'test' => "Conexão e Leitura no SQLite",
    'status' => $dbReadOk,
    'detail' => $dbReadOk ? "Conectado com sucesso! $userCount usuários cadastrados no banco ✅" : "❌ FALHA: $dbError"
];

$results[] = [
    'test' => "Teste de Escrita no SQLite (Gravação de Sessão/Login)",
    'status' => $dbWriteOk,
    'detail' => $dbWriteOk ? "Escrita no banco funcionando perfeitamente! ✅" : "❌ FALHA DE ESCRITA: $dbError (Causa do HTTP 500 no Login!)"
];

// 6. Teste de Autenticação Nativa (BCrypt sem shell_exec)
$authCheckOk = false;
$authDetail = '';
try {
    $firstUser = $db->query("SELECT email, password_hash FROM users WHERE password_hash LIKE '$2y$%' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if ($firstUser && verifyPassword('123456', $firstUser['password_hash'])) {
        $authCheckOk = true;
        $authDetail = "Autenticação BCRYPT 100% nativa em PHP funcionando sem dependência de shell_exec/Node! ✅";
    } else {
        $authDetail = "Falha ao validar hash de teste. Certifique-se de que enviou o arquivo sisap.sqlite atualizado.";
    }
} catch (Throwable $e) {
    $authDetail = "Erro no teste de autenticação: " . $e->getMessage();
}

$results[] = [
    'test' => "Autenticação de Usuários (BCrypt 100% PHP Nativo)",
    'status' => $authCheckOk,
    'detail' => $authDetail
];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <title>Diagnóstico do Servidor - SISAP Digital</title>
  <style>
    body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #f8fafc; color: #1e293b; padding: 40px 20px; }
    .container { max-width: 800px; margin: 0 auto; background: #fff; border-radius: 16px; box-shadow: 0 4px 20px rgba(0,0,0,0.06); padding: 32px; border: 1px solid #e2e8f0; }
    h1 { font-size: 22px; margin-top: 0; color: #0f172a; display: flex; align-items: center; gap: 10px; }
    p.lead { color: #64748b; font-size: 13px; margin-bottom: 24px; }
    .card { border: 1px solid #e2e8f0; border-radius: 12px; margin-bottom: 12px; padding: 14px 18px; display: flex; justify-content: space-between; align-items: center; }
    .card.ok { background: #f0fdf4; border-color: #bbf7d0; }
    .card.err { background: #fef2f2; border-color: #fecaca; }
    .title { font-weight: bold; font-size: 13px; margin-bottom: 4px; }
    .detail { font-size: 12px; color: #475569; }
    .badge { font-size: 11px; font-weight: bold; padding: 4px 10px; border-radius: 20px; }
    .badge.ok { background: #22c55e; color: #fff; }
    .badge.err { background: #ef4444; color: #fff; }
    .info-box { background: #f1f5f9; padding: 16px; border-radius: 12px; font-size: 11px; font-family: monospace; margin-top: 24px; color: #334155; }
  </style>
</head>
<body>
  <div class="container">
    <h1>🔍 Diagnóstico de Servidor & Banco de Dados</h1>
    <p class="lead">Relatório automático para identificar exatamente o motivo do erro no <strong>protocolosisap.com.br</strong>:</p>

    <?php foreach ($results as $r): ?>
      <div class="card <?= $r['status'] ? 'ok' : 'err' ?>">
        <div>
          <div class="title"><?= htmlspecialchars($r['test']) ?></div>
          <div class="detail"><?= htmlspecialchars($r['detail']) ?></div>
        </div>
        <span class="badge <?= $r['status'] ? 'ok' : 'err' ?>"><?= $r['status'] ? 'APROVADO' : 'ATENÇÃO' ?></span>
      </div>
    <?php endforeach; ?>

    <div class="info-box">
      <strong>Informações do Ambiente:</strong><br>
      Diretório Raiz: <?= htmlspecialchars(ROOT_DIR) ?><br>
      Caminho DB: <?= htmlspecialchars(DB_FILE) ?><br>
      Host: <?= htmlspecialchars($_SERVER['HTTP_HOST'] ?? '') ?><br>
      Script: <?= htmlspecialchars($_SERVER['SCRIPT_FILENAME'] ?? '') ?>
    </div>
  </div>
</body>
</html>
