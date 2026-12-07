<?php
/**
 * SISAP - Módulo de Taxação Escolar & Inspeção (PHP)
 * Tabela Oficial de 14 Colunas, Filtros Avançados, Protocolo e Validação Digital
 */

require_once __DIR__ . '/../includes/icons.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/constants.php';

$currentUser = getAuthenticatedUser();
if (!$currentUser) {
    header('Location: index.php?view=login');
    exit;
}

$userRole = $currentUser['role'] ?? 'Escola';

$allSchools = listSchools();

// Mapeamento de escolas para seus municípios e mapa de nome -> código
$schoolMunicipalityMap = [];
$schoolNameToCodeMap = [];
foreach ($allSchools as $s) {
    $code = strval($s['code'] ?? '');
    $name = trim($s['name'] ?? '');
    if ($code !== '') {
        $schoolNameToCodeMap[mb_strtolower($name)] = $code;
        $schoolNameToCodeMap[mb_strtolower($code . ' - ' . $name)] = $code;
        $schoolNameToCodeMap[$code] = $code;
    }
    $muni = trim($s['municipality'] ?? '');
    if ($muni !== '') {
        $schoolMunicipalityMap[$code] = $muni;
        $schoolMunicipalityMap[mb_strtolower($name)] = $muni;
    }
}

// Mapeamento de usuários para exibição concisa de login nas colunas de validação da tabela
$userNameToLoginMap = [];
$usersDirectory = [];
try {
    $uStmt = getDb()->query("SELECT login, name, email, masp, role FROM users");
    while ($u = $uStmt->fetch(PDO::FETCH_ASSOC)) {
        $uLogin = trim((string)($u['login'] ?? ''));
        $uName = trim((string)($u['name'] ?? ''));
        $uEmail = trim((string)($u['email'] ?? ''));
        $uMasp = trim((string)($u['masp'] ?? ''));
        $uRole = trim((string)($u['role'] ?? ''));
        if ($uLogin === '' && $uEmail !== '') {
            $uLogin = explode('@', $uEmail)[0];
        }
        $info = [
            'login' => $uLogin,
            'name' => $uName,
            'email' => $uEmail,
            'masp' => $uMasp,
            'role' => $uRole
        ];
        if ($uLogin !== '') {
            $userNameToLoginMap[mb_strtolower($uLogin)] = $uLogin;
            $usersDirectory[mb_strtolower($uLogin)] = $info;
        }
        if ($uName !== '') {
            $userNameToLoginMap[mb_strtolower($uName)] = $uLogin;
            $usersDirectory[mb_strtolower($uName)] = $info;
        }
        if ($uEmail !== '') {
            $userNameToLoginMap[mb_strtolower($uEmail)] = $uLogin;
            $usersDirectory[mb_strtolower($uEmail)] = $info;
        }
    }
} catch (Exception $e) {}

if (!function_exists('formatTaxAuthDisplay')) {
    function formatTaxAuthDisplay(string $authStr, array $map): string {
        $authStr = trim($authStr);
        if ($authStr === '' || $authStr === '—') return '';
        if (stripos($authStr, 'Apoio SISAP') === 0) {
            return $authStr;
        }
        if (strpos($authStr, ' em ') !== false) {
            [$uPart, $dPart] = explode(' em ', $authStr, 2);
            $uPartTrim = trim($uPart);
            $uPartLower = mb_strtolower($uPartTrim);
            $login = $map[$uPartLower] ?? $uPartTrim;
            return $login . ' em ' . trim($dPart);
        }
        $lower = mb_strtolower($authStr);
        return $map[$lower] ?? $authStr;
    }
}

// RBAC: Administrador, Apoio Admin e Apoio SISAP visualizam todos os documentos de todas as escolas.
// Demais usuários (Taxador, Inspetor, Diretor, Escola) só visualizam documentos das escolas atribuídas ao seu usuário (ou protocolados pelo seu e-mail).
$userSchoolCodes = getUserAssignedSchoolCodes($currentUser);
if (in_array($userRole, ['Administrador', 'Apoio Admin', 'Apoio SISAP'])) {
    $availableSchools = $allSchools;
} else {
    // Escolas disponíveis para seleção e filtros deste usuário
    $availableSchools = [];
    foreach ($allSchools as $s) {
        if (in_array(strval($s['code']), $userSchoolCodes)) {
            $availableSchools[] = $s;
        }
    }
}

// Estatísticas Rápidas via SQL (sem carregar todos os registros em memória)
$taxStats = getTaxDocsStats($currentUser);
$totalDocs = $taxStats['totalDocs'];
$pendingInsp = $taxStats['pendingInsp'];
$pendingTax = $taxStats['pendingTax'];
$completedTax = $taxStats['completedTax'];

// Paginação inicial: carrega apenas os primeiros 100 registros
$initialPageData = queryTaxDocsPaginated([
    'user' => $currentUser,
    'page' => 1,
    'perPage' => 100,
    'order' => 'ASC',
]);
$docs = $initialPageData['docs'];
$initialTotal = $initialPageData['total'];
$initialTotalPages = $initialPageData['totalPages'];

// Lista de tipos de documentos disponíveis (carregada dinamicamente das configurações)
$globalSettings = getDocument('settings', 'global') ?? [];
$settingsData = $globalSettings['data'] ?? $globalSettings;
$taxacaoEnvioBloqueado = !empty($settingsData['taxacaoEnvioBloqueado']);
$docTypesList = $settingsData['protocolDocTypes'] ?? $globalSettings['protocolDocTypes'] ?? DEFAULT_DOC_TYPES_LIST;
if (!is_array($docTypesList) || empty($docTypesList)) {
    $docTypesList = DEFAULT_DOC_TYPES_LIST;
}

// Larguras das colunas da tabela de taxação (configuradas pelo Administrador)
$defaultTaxColWidths = [
    'col_seq' => 45,
    'col_dt' => 100,
    'col_email' => 130,
    'col_school' => 220,
    'col_tipo' => 160,
    'col_servidor' => 220,
    'col_masp' => 95,
    'col_adm' => 45,
    'col_pdf' => 65,
    'col_insp' => 170,
    'col_auth_insp' => 130,
    'col_tax' => 170,
    'col_auth_tax' => 130,
    'col_actions' => 75
];
$savedColWidths = $settingsData['taxacaoColWidths'] ?? $globalSettings['taxacaoColWidths'] ?? [];
if (!is_array($savedColWidths)) {
    $savedColWidths = [];
}
$taxColWidths = array_merge($defaultTaxColWidths, $savedColWidths);
$totalTableWidth = array_sum($taxColWidths);

// Fontes das colunas da tabela de taxação (tipo e tamanho configurados pelo Administrador)
$defaultTaxColFonts = [
    'col_seq' => ['family' => 'sans', 'size' => '12px'],
    'col_dt' => ['family' => 'sans', 'size' => '12px'],
    'col_email' => ['family' => 'sans', 'size' => '12px'],
    'col_school' => ['family' => 'sans', 'size' => '12px'],
    'col_tipo' => ['family' => 'sans', 'size' => '12px'],
    'col_servidor' => ['family' => 'sans', 'size' => '12px'],
    'col_masp' => ['family' => 'sans', 'size' => '12px'],
    'col_adm' => ['family' => 'sans', 'size' => '12px'],
    'col_pdf' => ['family' => 'sans', 'size' => '12px'],
    'col_insp' => ['family' => 'sans', 'size' => '12px'],
    'col_auth_insp' => ['family' => 'sans', 'size' => '12px'],
    'col_tax' => ['family' => 'sans', 'size' => '12px'],
    'col_auth_tax' => ['family' => 'sans', 'size' => '12px'],
    'col_actions' => ['family' => 'sans', 'size' => '12px']
];
$savedColFonts = $settingsData['taxacaoColFonts'] ?? $globalSettings['taxacaoColFonts'] ?? [];
if (!is_array($savedColFonts)) {
    $savedColFonts = [];
}
$taxColFonts = array_merge($defaultTaxColFonts, $savedColFonts);

function getTaxColFontFamilyCss(string $fam): string {
    return match($fam) {
        'mono' => 'ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace',
        'serif' => 'ui-serif, Georgia, Cambria, "Times New Roman", Times, serif',
        'roboto' => 'Roboto, system-ui, sans-serif',
        'segoe' => '"Segoe UI", Tahoma, Geneva, Verdana, sans-serif',
        'inter' => 'Inter, system-ui, -apple-system, sans-serif',
        default => 'ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif'
    };
}

$canEditInspecao = in_array($userRole, ['Administrador', 'Inspetor']);
$canEditTaxacao = in_array($userRole, ['Administrador', 'Taxador', 'Apoio SISAP']);

// Carrega as opções de análise dinâmicas das configurações do sistema
$globalSettings = getDocument('settings', 'global') ?? [];
$settingsData = $globalSettings['data'] ?? $globalSettings;

$rawInsp = $settingsData['optionsTaxacaoInspecao'] ?? $globalSettings['optionsTaxacaoInspecao'] ?? DEFAULT_STRUCTURED_OPTIONS_TAXACAO_INSPECAO;
$rawTax = $settingsData['optionsTaxacaoTaxador'] ?? $globalSettings['optionsTaxacaoTaxador'] ?? DEFAULT_STRUCTURED_OPTIONS_TAXACAO_TAXADOR;

$inspecaoOptionsList = array_values(array_filter(array_map(function($o) {
    return is_array($o) ? ($o['label'] ?? '') : (string)$o;
}, $rawInsp)));

$taxacaoOptionsList = array_values(array_filter(array_map(function($o) {
    return is_array($o) ? ($o['label'] ?? '') : (string)$o;
}, $rawTax)));

$statusConfigColorMap = [];
foreach ($rawInsp as $o) {
    if (!empty($o['label'])) $statusConfigColorMap[mb_strtolower(trim($o['label']))] = $o['color'] ?? 'gray';
}
foreach ($rawTax as $o) {
    if (!empty($o['label'])) $statusConfigColorMap[mb_strtolower(trim($o['label']))] = $o['color'] ?? 'gray';
}

function getTableStatusSelectClass(?string $status): string {
    if (empty($status)) {
        return 'bg-white text-gray-400 border-dashed border-gray-300 font-medium';
    }
    $s = mb_strtolower(trim($status));
    global $statusConfigColorMap;
    if (!empty($statusConfigColorMap[$s])) {
        $c = getStatusColorClass($statusConfigColorMap[$s]);
        return $c['select'] . ' font-black shadow-2xs';
    }
    if ($s === 'taxado' || $s === 'doc. validado' || $s === 'deferido') {
        return 'bg-emerald-50 text-emerald-950 border-emerald-400 font-black shadow-2xs';
    }
    if (strpos($s, 'indeferido') !== false || strpos($s, 'corrigir') !== false || strpos($s, 'inconsistência') !== false) {
        return 'bg-red-50 text-red-950 border-red-300 font-black shadow-2xs';
    }
    if (strpos($s, 'ressalva') !== false || strpos($s, 'doc. taxador') !== false || strpos($s, 'doc. inspetor') !== false || strpos($s, 'não trabalhado') !== false) {
        return 'bg-amber-50 text-amber-950 border-amber-300 font-black shadow-2xs';
    }
    if (strpos($s, 'pasep') !== false) {
        return 'bg-blue-50 text-blue-950 border-blue-300 font-black shadow-2xs';
    }
    if (strpos($s, 'parcialmente') !== false) {
        return 'bg-cyan-50 text-cyan-950 border-cyan-300 font-black shadow-2xs';
    }
    if (strpos($s, 'reenviar') !== false) {
        return 'bg-orange-50 text-orange-950 border-orange-300 font-black shadow-2xs';
    }
    return 'bg-gray-100 text-gray-800 border-gray-300 font-bold';
}

function getTableStatusBadgeClass(?string $status): string {
    if (empty($status) || $status === 'Pendente' || $status === 'Aguardando Análise') {
        return 'bg-amber-50 text-amber-800 border-amber-200/80 font-bold';
    }
    $s = mb_strtolower(trim($status));
    global $statusConfigColorMap;
    if (!empty($statusConfigColorMap[$s])) {
        $c = getStatusColorClass($statusConfigColorMap[$s]);
        return $c['badge'] . ' font-black shadow-2xs';
    }
    if ($s === 'taxado' || $s === 'doc. validado' || $s === 'deferido') {
        return 'bg-emerald-100 text-emerald-950 border-emerald-300 font-black shadow-2xs';
    }
    if (strpos($s, 'indeferido') !== false || strpos($s, 'corrigir') !== false || strpos($s, 'inconsistência') !== false) {
        return 'bg-red-100 text-red-950 border-red-300 font-black shadow-2xs';
    }
    if (strpos($s, 'ressalva') !== false || strpos($s, 'doc. taxador') !== false || strpos($s, 'doc. inspetor') !== false || strpos($s, 'não trabalhado') !== false) {
        return 'bg-amber-100 text-amber-950 border-amber-300 font-black shadow-2xs';
    }
    if (strpos($s, 'pasep') !== false) {
        return 'bg-blue-100 text-blue-950 border-blue-300 font-black shadow-2xs';
    }
    if (strpos($s, 'parcialmente') !== false) {
        return 'bg-cyan-100 text-cyan-950 border-cyan-300 font-black shadow-2xs';
    }
    if (strpos($s, 'reenviar') !== false) {
        return 'bg-orange-100 text-orange-950 border-orange-300 font-black shadow-2xs';
    }
    return 'bg-gray-100 text-gray-800 border-gray-300 font-bold';
}
?>

<div class="w-[calc(98%+3px)] max-w-full mx-auto px-2 sm:px-4 py-4 sm:py-6">

  <!-- Cabeçalho do App Taxação -->
  <div class="flex flex-col xl:flex-row justify-between items-start xl:items-center gap-4 mb-6">
    <div class="flex items-center gap-3.5 shrink-0">
      <a href="index.php?view=home" class="p-2.5 sm:p-3 bg-white border border-gray-200 rounded-2xl text-gray-500 hover:text-blue-600 transition shadow-2xs shrink-0" title="Voltar ao Portal">
        <?= icon('chevron-left', 22) ?>
      </a>
      <div class="min-w-0">
        <div class="flex items-center gap-2 mb-1 flex-wrap sm:flex-nowrap">
          <span class="w-7 h-7 bg-rose-600 text-white rounded-xl flex items-center justify-center shadow-xs shrink-0"><?= icon('currency-real', 18) ?></span>
          <h1 class="text-xl sm:text-2xl lg:text-3xl font-black text-gray-900 tracking-tight whitespace-nowrap">
            Controle Interno de Taxação
          </h1>
          <span class="text-xs font-bold text-gray-500 bg-gray-100 px-2.5 py-0.5 rounded-full whitespace-nowrap shrink-0">
            SRE Januária &bull; DIPE
          </span>
        </div>
        <p class="text-xs text-gray-500 font-medium">
          Módulo integrado para protocolo, conferência pela Inspeção Escolar e taxação oficial de pastas funcionais.
        </p>
      </div>
    </div>

    <!-- Ações Principais Alinhadas à Direita -->
    <div class="flex flex-wrap items-center justify-end gap-2 ml-auto">
      <?php $canProtocolar = in_array($userRole, ['Escola', 'Diretor', 'Administrador']); ?>
      <?php if ($canProtocolar): ?>
        <?php if ($taxacaoEnvioBloqueado && $userRole !== 'Administrador'): ?>
          <button 
            type="button" 
            onclick="openProtocolModal()"
            class="flex items-center gap-2 px-3.5 py-2.5 bg-gray-400 hover:bg-gray-500 text-white rounded-2xl font-bold text-xs shadow-xs transition active:scale-[0.98] cursor-pointer shrink-0"
            title="Envio de novos documentos suspenso pela administração"
          >
            <?= icon('lock', 16) ?>
            <span>Protocolar Documento (Suspenso)</span>
          </button>
        <?php else: ?>
          <button 
            type="button" 
            onclick="openProtocolModal()"
            class="flex items-center gap-2 px-3.5 py-2.5 bg-rose-600 hover:bg-rose-700 text-white rounded-2xl font-bold text-xs shadow-xs transition active:scale-[0.98] cursor-pointer shrink-0"
          >
            <?= icon('upload', 16) ?>
            <span>Protocolar Documento (PDF)</span>
          </button>
        <?php endif; ?>
      <?php endif; ?>

      <a 
        href="index.php?view=taxacao_relatorio"
        class="flex items-center gap-2 px-3.5 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-2xl font-bold text-xs shadow-xs transition active:scale-[0.98] cursor-pointer shrink-0"
        title="Abrir Relatório Gerencial da Taxação por Escola"
      >
        <?= icon('bar-chart-2', 16) ?>
        <span>Relatório</span>
      </a>

      <button 
        type="button" 
        onclick="window.location.reload()"
        class="flex items-center gap-2 px-3.5 py-2.5 bg-white border border-gray-200 hover:border-gray-300 hover:bg-gray-50 text-gray-700 rounded-2xl font-bold text-xs shadow-2xs transition active:scale-[0.98] cursor-pointer shrink-0"
        title="Atualizar lista de documentos"
      >
        <?= icon('refresh-cw', 16) ?>
        <span>Atualizar</span>
      </button>

      <?php if ($userRole === 'Administrador'): ?>
        <?php if ($taxacaoEnvioBloqueado): ?>
          <button 
            type="button" 
            onclick="toggleTaxacaoEnvio(false)"
            class="flex items-center gap-2 px-3.5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-2xl font-bold text-xs shadow-xs transition active:scale-[0.98] cursor-pointer shrink-0" 
            title="Liberar o envio e protocolo de novos documentos na taxação para todas as escolas"
          >
            <?= icon('unlock', 16) ?>
            <span>Liberar Envio</span>
          </button>
        <?php else: ?>
          <button 
            type="button" 
            onclick="toggleTaxacaoEnvio(true)"
            class="flex items-center gap-2 px-3.5 py-2.5 bg-amber-600 hover:bg-amber-700 text-white rounded-2xl font-bold text-xs shadow-xs transition active:scale-[0.98] cursor-pointer shrink-0" 
            title="Suspender o envio de novos documentos na taxação em virtude do prazo"
          >
            <?= icon('lock', 16) ?>
            <span>Suspender Envio</span>
          </button>
        <?php endif; ?>

        <a 
          href="api/admin/backup-taxacao-completo" 
          style="background-color: #7c3aed; color: #ffffff;"
          onmouseover="this.style.backgroundColor='#6d28d9'"
          onmouseout="this.style.backgroundColor='#7c3aed'"
          class="flex items-center gap-2 px-3.5 py-2.5 rounded-2xl font-bold text-xs shadow-xs transition active:scale-[0.98] cursor-pointer shrink-0" 
          title="Baixar Backup da Taxação (Planilhas Excel por Escola, Resumo Geral e PDFs Oficiais)"
        >
          <?= icon('archive', 16) ?>
          <span>Backup da Taxação</span>
        </a>

        <button 
          type="button" 
          onclick="startTaxacaoPurgeConfirmation()"
          class="flex items-center gap-2 px-3.5 py-2.5 bg-red-600 hover:bg-red-700 text-white rounded-2xl font-bold text-xs shadow-xs transition active:scale-[0.98] cursor-pointer shrink-0" 
          title="Zerar e Excluir Todos os Registros e Arquivos da Taxação (Requer Confirmação Tripla)"
        >
          <?= icon('trash-2', 16) ?>
          <span>Limpar Registros</span>
        </button>
      <?php endif; ?>

      <?php if ($userRole !== 'Apoio SISAP'): ?>
      <a href="index.php?view=schools" class="flex items-center gap-2 px-3.5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-2xl font-bold text-xs shadow-xs transition shrink-0" title="Guia de Ocorrência Digital">
        <?= icon('file-text', 16) ?>
        <span>Guias de Escolas</span>
      </a>

      <a href="index.php?view=escala_ferias" class="flex items-center gap-2 px-3.5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-2xl font-bold text-xs shadow-xs transition shrink-0" title="Escala de Férias Regulamentares">
        <?= icon('calendar-days', 16) ?>
        <span class="hidden sm:inline">Escala de Férias</span>
      </a>
      <?php endif; ?>

      <a href="index.php?view=avisos" class="flex items-center gap-2 px-3.5 py-2.5 bg-white border border-gray-200 hover:border-blue-300 hover:bg-blue-50/60 text-blue-700 rounded-2xl transition-all shadow-2xs font-bold text-xs shrink-0" title="Quadro de Avisos">
        <?= icon('bell', 16) ?>
        <span class="hidden sm:inline">Quadro de Avisos</span>
      </a>

      <?php if (in_array($userRole, ['Administrador', 'Apoio Admin'])): ?>
        <a href="index.php?view=admin" class="p-2.5 bg-white border border-gray-200 rounded-2xl text-gray-500 hover:text-blue-600 hover:border-blue-200 transition-all shadow-2xs shrink-0" title="Painel Administrativo">
          <?= icon('settings', 20) ?>
        </a>
      <?php endif; ?>
    </div>
  </div>

  <!-- Alerta de Suspensão de Envio de Documentos (Prazo Limite da Taxação) -->
  <?php if ($taxacaoEnvioBloqueado): ?>
  <div class="mb-6 p-4 sm:p-5 bg-amber-50 border border-amber-200 rounded-2xl flex items-start gap-3.5 text-amber-900 shadow-xs leading-relaxed text-left">
    <div class="text-amber-600 mt-0.5 shrink-0"><?= icon('shield', 22) ?></div>
    <div class="min-w-0 flex-1">
      <div class="flex items-center gap-2 mb-1 flex-wrap">
        <span class="font-bold text-sm text-amber-950">Envio de Novos Documentos Suspenso</span>
        <span class="text-[10px] font-bold bg-amber-200/80 text-amber-800 px-2.5 py-0.5 rounded-full uppercase tracking-wider">Prazo Limite Atingido</span>
      </div>
      <p class="text-xs text-amber-800 font-medium leading-relaxed">
        O envio e protocolo de novos documentos para a taxação encontra-se temporariamente suspenso pela administração em virtude do prazo limite do período. Os processos de análise pela Inspeção Escolar, taxação oficial pela DIPE e validação digital dos documentos já protocolados continuam disponíveis normalmente.
      </p>
    </div>
  </div>
  <?php endif; ?>

  <!-- Cards de Indicadores Rápidos -->
  <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
    <div class="bg-white p-4 rounded-2xl border border-gray-200 shadow-2xs flex items-center gap-3">
      <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-bold shrink-0">
        <?= icon('file-text', 20) ?>
      </div>
      <div>
        <span class="text-[10px] font-bold uppercase text-gray-400 block">Total de Protocolos</span>
        <span class="text-lg font-black text-gray-900"><?= $totalDocs ?></span>
      </div>
    </div>

    <div class="bg-white p-4 rounded-2xl border border-amber-200 shadow-2xs flex items-center gap-3">
      <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center font-bold shrink-0">
        <?= icon('clock', 20) ?>
      </div>
      <div>
        <span class="text-[10px] font-bold uppercase text-amber-700 block">Aguardando Inspeção</span>
        <span class="text-lg font-black text-amber-900"><?= $pendingInsp ?></span>
      </div>
    </div>

    <div class="bg-white p-4 rounded-2xl border border-rose-200 shadow-2xs flex items-center gap-3">
      <div class="w-10 h-10 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center font-bold shrink-0">
        <?= icon('search', 20) ?>
      </div>
      <div>
        <span class="text-[10px] font-bold uppercase text-rose-700 block">Aguardando Taxação</span>
        <span class="text-lg font-black text-rose-900"><?= $pendingTax ?></span>
      </div>
    </div>

    <div class="bg-white p-4 rounded-2xl border border-emerald-200 shadow-2xs flex items-center gap-3">
      <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold shrink-0">
        <?= icon('check-circle-2', 20) ?>
      </div>
      <div>
        <span class="text-[10px] font-bold uppercase text-emerald-700 block">Taxados / Concluídos</span>
        <span class="text-lg font-black text-emerald-900"><?= $completedTax ?></span>
      </div>
    </div>
  </div>

  <!-- Barra de Filtros Avançados -->
  <div class="bg-white p-4 rounded-3xl border border-gray-200 shadow-2xs mb-6">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
      
      <!-- Busca Livre -->
      <div class="relative">
        <div class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400">
          <?= icon('search', 16) ?>
        </div>
        <input 
          type="text" 
          id="taxFilterSearch" 
          placeholder="Buscar servidor, MASP ou protocolo..."
          class="w-full pl-9 pr-3 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-xs font-medium focus:ring-2 focus:ring-rose-500 outline-none"
          oninput="applyTaxFilters()"
        />
      </div>

      <!-- Filtro por Escola -->
      <div>
        <select 
          id="taxFilterSchool" 
          class="w-full py-2.5 px-3 bg-gray-50 border border-gray-200 rounded-xl text-xs font-medium text-gray-700 focus:ring-2 focus:ring-rose-500 outline-none"
          onchange="applyTaxFilters()"
        >
          <option value="">Todas as Escolas (<?= count($availableSchools) ?>)</option>
          <?php foreach ($availableSchools as $s): ?>
            <option value="<?= htmlspecialchars($s['name']) ?>"><?= htmlspecialchars($s['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <!-- Filtro por Tipo de Documento -->
      <div>
        <select 
          id="taxFilterDocType" 
          class="w-full py-2.5 px-3 bg-gray-50 border border-gray-200 rounded-xl text-xs font-medium text-gray-700 focus:ring-2 focus:ring-rose-500 outline-none"
          onchange="applyTaxFilters()"
        >
          <option value="">Todos os Tipos de Documento</option>
          <?php foreach ($docTypesList as $dt): ?>
            <option value="<?= htmlspecialchars($dt) ?>"><?= htmlspecialchars($dt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <!-- Filtro Status Inspeção -->
      <div>
        <select 
          id="taxFilterInspStatus" 
          class="w-full py-2.5 px-3 bg-[#fef3c7]/60 border border-amber-200/80 rounded-xl text-xs font-bold text-amber-950 focus:ring-2 focus:ring-amber-300 outline-none"
          onchange="applyTaxFilters()"
        >
          <option value="">Status Inspeção: Todos</option>
          <option value="Aguardando Análise">Apenas Aguardando Análise</option>
          <?php foreach ($inspecaoOptionsList as $opt): ?>
            <option value="<?= htmlspecialchars($opt) ?>"><?= htmlspecialchars($opt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <!-- Filtro Status Taxação -->
      <div>
        <select 
          id="taxFilterTaxStatus" 
          class="w-full py-2.5 px-3 bg-[#dbeafe]/50 border border-blue-200/80 rounded-xl text-xs font-bold text-blue-950 focus:ring-2 focus:ring-blue-300 outline-none"
          onchange="applyTaxFilters()"
        >
          <option value="">Status Taxação: Todos</option>
          <option value="Aguardando Análise">Apenas Aguardando Análise</option>
          <?php foreach ($taxacaoOptionsList as $opt): ?>
            <option value="<?= htmlspecialchars($opt) ?>"><?= htmlspecialchars($opt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

    </div>
  </div>

  <!-- Tabela Oficial de Taxação (14 Colunas) -->
  <div class="space-y-2">
    <?php if ($userRole === 'Administrador'): ?>
      <div class="flex flex-wrap items-center justify-between gap-2 text-xs px-2 text-gray-500">
        <div class="flex items-center gap-1.5 text-blue-700 bg-blue-50 px-2.5 py-1 rounded-lg border border-blue-200 shadow-2xs font-bold text-xs">
          <?= icon('settings-2', 14) ?>
          <span>Largura das colunas editável (arraste a divisória) &bull; Fonte editável (clique no título da coluna)</span>
        </div>
        <div class="flex items-center gap-3">
          <button 
            type="button" 
            onclick="resetAllTableColFonts()" 
            class="text-gray-400 hover:text-blue-600 transition underline cursor-pointer text-xs font-semibold"
            title="Restaurar fontes padrão (12px sans-serif) para todas as colunas"
          >
            Restaurar fontes padrão
          </button>
          <span class="text-gray-300">|</span>
          <button 
            type="button" 
            onclick="resetTableColWidths()" 
            class="text-gray-400 hover:text-red-600 transition underline cursor-pointer text-xs font-semibold"
            title="Restaurar larguras padrão para todas as colunas"
          >
            Restaurar larguras padrão
          </button>
        </div>
      </div>
    <?php endif; ?>

    <div class="bg-white rounded-3xl border border-gray-200 shadow-sm overflow-hidden">
      <!-- Barra de Paginação Superior (100 registros por página) -->
      <div id="taxPaginationBarTop" class="px-4 py-3 bg-gray-50/90 border-b border-gray-200 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs">
        <div class="tax-pagination-info text-gray-600 font-semibold">
          <?php if ($initialTotal > 0): ?>
            Mostrando <strong class="text-gray-900">1</strong>&ndash;<strong class="text-gray-900"><?= count($docs) ?></strong> de <strong class="text-gray-900"><?= $initialTotal ?></strong> registro(s) &bull; Página <strong class="text-gray-900">1</strong> de <strong class="text-gray-900"><?= $initialTotalPages ?></strong>
          <?php else: ?>
            Nenhum registro encontrado
          <?php endif; ?>
        </div>
        <div class="tax-pagination-controls flex flex-wrap items-center gap-1.5"></div>
      </div>
      <div class="overflow-x-auto max-h-[75vh] overflow-y-auto relative">
        <table class="w-full text-left border-collapse" id="taxDocsTable" style="table-layout: fixed; width: <?= (int)$totalTableWidth ?>px; min-width: 100%;">
          <colgroup>
            <col id="col_seq" style="width: <?= (int)$taxColWidths['col_seq'] ?>px;">
            <col id="col_dt" style="width: <?= (int)$taxColWidths['col_dt'] ?>px;">
            <col id="col_email" style="width: <?= (int)$taxColWidths['col_email'] ?>px;">
            <col id="col_school" style="width: <?= (int)$taxColWidths['col_school'] ?>px;">
            <col id="col_tipo" style="width: <?= (int)$taxColWidths['col_tipo'] ?>px;">
            <col id="col_servidor" style="width: <?= (int)$taxColWidths['col_servidor'] ?>px;">
            <col id="col_masp" style="width: <?= (int)$taxColWidths['col_masp'] ?>px;">
            <col id="col_adm" style="width: <?= (int)$taxColWidths['col_adm'] ?>px;">
            <col id="col_pdf" style="width: <?= (int)$taxColWidths['col_pdf'] ?>px;">
            <col id="col_insp" style="width: <?= (int)$taxColWidths['col_insp'] ?>px;">
            <col id="col_auth_insp" style="width: <?= (int)$taxColWidths['col_auth_insp'] ?>px;">
            <col id="col_tax" style="width: <?= (int)$taxColWidths['col_tax'] ?>px;">
            <col id="col_auth_tax" style="width: <?= (int)$taxColWidths['col_auth_tax'] ?>px;">
            <col id="col_actions" style="width: <?= (int)$taxColWidths['col_actions'] ?>px;">
          </colgroup>
          <thead class="sticky top-0 z-20 bg-gray-100 shadow-xs">
            <tr class="bg-gray-100 text-gray-800 uppercase font-black tracking-wider border-b border-gray-200 text-center select-none">
              <th class="relative py-2.5 px-1 text-center font-black" data-col="col_seq" style="width: <?= (int)$taxColWidths['col_seq'] ?>px;">
                <span 
                  class="col-title-btn truncate block select-none <?= $userRole === 'Administrador' ? 'cursor-pointer hover:text-blue-600 transition' : '' ?>"
                  <?= $userRole === 'Administrador' ? 'onclick="openColFontMenu(event, \'col_seq\', \'Nº\')" title="Clique para configurar fonte da coluna Nº"' : 'title="Nº"' ?>
                >
                  Nº
                </span>
                <?php if ($userRole === 'Administrador'): ?><div class="col-resizer" title="Arraste para redimensionar"></div><?php endif; ?>
              </th>
              <th class="relative py-2.5 px-1 text-center font-black" data-col="col_dt" style="width: <?= (int)$taxColWidths['col_dt'] ?>px;">
                <span 
                  class="col-title-btn truncate block select-none <?= $userRole === 'Administrador' ? 'cursor-pointer hover:text-blue-600 transition' : '' ?>"
                  <?= $userRole === 'Administrador' ? 'onclick="openColFontMenu(event, \'col_dt\', \'Data\')" title="Clique para configurar fonte da coluna Data"' : 'title="Data"' ?>
                >
                  Data
                </span>
                <?php if ($userRole === 'Administrador'): ?><div class="col-resizer" title="Arraste para redimensionar"></div><?php endif; ?>
              </th>
              <th class="relative py-2.5 px-1 text-left font-black" data-col="col_email" style="width: <?= (int)$taxColWidths['col_email'] ?>px;">
                <span 
                  class="col-title-btn truncate block select-none <?= $userRole === 'Administrador' ? 'cursor-pointer hover:text-blue-600 transition' : '' ?>"
                  <?= $userRole === 'Administrador' ? 'onclick="openColFontMenu(event, \'col_email\', \'Email\')" title="Clique para configurar fonte da coluna Email"' : 'title="Email"' ?>
                >
                  Email
                </span>
                <?php if ($userRole === 'Administrador'): ?><div class="col-resizer" title="Arraste para redimensionar"></div><?php endif; ?>
              </th>
              <th class="relative py-2.5 px-1.5 text-left font-black" data-col="col_school" style="width: <?= (int)$taxColWidths['col_school'] ?>px;">
                <span 
                  class="col-title-btn truncate block select-none <?= $userRole === 'Administrador' ? 'cursor-pointer hover:text-blue-600 transition' : '' ?>"
                  <?= $userRole === 'Administrador' ? 'onclick="openColFontMenu(event, \'col_school\', \'Escola\')" title="Clique para configurar fonte da coluna Escola"' : 'title="Escola"' ?>
                >
                  Escola
                </span>
                <?php if ($userRole === 'Administrador'): ?><div class="col-resizer" title="Arraste para redimensionar"></div><?php endif; ?>
              </th>
              <th class="relative py-2.5 px-1.5 text-left font-black" data-col="col_tipo" style="width: <?= (int)$taxColWidths['col_tipo'] ?>px;">
                <span 
                  class="col-title-btn truncate block select-none <?= $userRole === 'Administrador' ? 'cursor-pointer hover:text-blue-600 transition' : '' ?>"
                  <?= $userRole === 'Administrador' ? 'onclick="openColFontMenu(event, \'col_tipo\', \'Tipo do Documento\')" title="Clique para configurar fonte da coluna Tipo do Documento"' : 'title="Tipo do Documento"' ?>
                >
                  Tipo do Documento
                </span>
                <?php if ($userRole === 'Administrador'): ?><div class="col-resizer" title="Arraste para redimensionar"></div><?php endif; ?>
              </th>
              <th class="relative py-2.5 px-1.5 text-left font-black" data-col="col_servidor" style="width: <?= (int)$taxColWidths['col_servidor'] ?>px;">
                <span 
                  class="col-title-btn truncate block select-none <?= $userRole === 'Administrador' ? 'cursor-pointer hover:text-blue-600 transition' : '' ?>"
                  <?= $userRole === 'Administrador' ? 'onclick="openColFontMenu(event, \'col_servidor\', \'Servidor\')" title="Clique para configurar fonte da coluna Servidor"' : 'title="Servidor"' ?>
                >
                  Servidor
                </span>
                <?php if ($userRole === 'Administrador'): ?><div class="col-resizer" title="Arraste para redimensionar"></div><?php endif; ?>
              </th>
              <th class="relative py-2.5 px-1 text-center font-black" data-col="col_masp" style="width: <?= (int)$taxColWidths['col_masp'] ?>px;">
                <span 
                  class="col-title-btn truncate block select-none <?= $userRole === 'Administrador' ? 'cursor-pointer hover:text-blue-600 transition' : '' ?>"
                  <?= $userRole === 'Administrador' ? 'onclick="openColFontMenu(event, \'col_masp\', \'MASP\')" title="Clique para configurar fonte da coluna MASP"' : 'title="MASP"' ?>
                >
                  MASP
                </span>
                <?php if ($userRole === 'Administrador'): ?><div class="col-resizer" title="Arraste para redimensionar"></div><?php endif; ?>
              </th>
              <th class="relative py-2.5 px-0.5 text-center font-black" data-col="col_adm" style="width: <?= (int)$taxColWidths['col_adm'] ?>px;">
                <span 
                  class="col-title-btn truncate block select-none <?= $userRole === 'Administrador' ? 'cursor-pointer hover:text-blue-600 transition' : '' ?>"
                  <?= $userRole === 'Administrador' ? 'onclick="openColFontMenu(event, \'col_adm\', \'ADM\')" title="Clique para configurar fonte da coluna ADM"' : 'title="ADM"' ?>
                >
                  ADM
                </span>
                <?php if ($userRole === 'Administrador'): ?><div class="col-resizer" title="Arraste para redimensionar"></div><?php endif; ?>
              </th>
              <th class="relative py-2.5 px-1 text-center font-black" data-col="col_pdf" style="width: <?= (int)$taxColWidths['col_pdf'] ?>px;">
                <span 
                  class="col-title-btn truncate block select-none <?= $userRole === 'Administrador' ? 'cursor-pointer hover:text-blue-600 transition' : '' ?>"
                  <?= $userRole === 'Administrador' ? 'onclick="openColFontMenu(event, \'col_pdf\', \'PDF\')" title="Clique para configurar fonte da coluna PDF"' : 'title="PDF"' ?>
                >
                  PDF
                </span>
                <?php if ($userRole === 'Administrador'): ?><div class="col-resizer" title="Arraste para redimensionar"></div><?php endif; ?>
              </th>
              <th class="relative py-2.5 px-1 text-center bg-[#fef3c7]/50 text-amber-950 font-black" data-col="col_insp" style="width: <?= (int)$taxColWidths['col_insp'] ?>px;">
                <span 
                  class="col-title-btn truncate block select-none <?= $userRole === 'Administrador' ? 'cursor-pointer hover:text-amber-800 transition' : '' ?>"
                  <?= $userRole === 'Administrador' ? 'onclick="openColFontMenu(event, \'col_insp\', \'INSPEÇÃO\')" title="Clique para configurar fonte da coluna INSPEÇÃO"' : 'title="INSPEÇÃO"' ?>
                >
                  INSPEÇÃO
                </span>
                <?php if ($userRole === 'Administrador'): ?><div class="col-resizer" title="Arraste para redimensionar"></div><?php endif; ?>
              </th>
              <th class="relative py-2 px-1 text-center font-black" data-col="col_auth_insp" style="width: <?= (int)$taxColWidths['col_auth_insp'] ?>px;">
                <span 
                  class="col-title-btn block select-none leading-tight <?= $userRole === 'Administrador' ? 'cursor-pointer hover:text-blue-600 transition' : '' ?>"
                  <?= $userRole === 'Administrador' ? 'onclick="openColFontMenu(event, \'col_auth_insp\', \'AUTH INSP\')" title="Clique para configurar fonte da coluna AUTH INSP"' : 'title="AUTH INSP"' ?>
                >
                  AUTH<br>INSP
                </span>
                <?php if ($userRole === 'Administrador'): ?><div class="col-resizer" title="Arraste para redimensionar"></div><?php endif; ?>
              </th>
              <th class="relative py-2.5 px-1 text-center bg-[#dbeafe]/50 text-blue-950 font-black" data-col="col_tax" style="width: <?= (int)$taxColWidths['col_tax'] ?>px;">
                <span 
                  class="col-title-btn truncate block select-none <?= $userRole === 'Administrador' ? 'cursor-pointer hover:text-blue-800 transition' : '' ?>"
                  <?= $userRole === 'Administrador' ? 'onclick="openColFontMenu(event, \'col_tax\', \'TAXAÇÃO\')" title="Clique para configurar fonte da coluna TAXAÇÃO"' : 'title="TAXAÇÃO"' ?>
                >
                  TAXAÇÃO
                </span>
                <?php if ($userRole === 'Administrador'): ?><div class="col-resizer" title="Arraste para redimensionar"></div><?php endif; ?>
              </th>
              <th class="relative py-2 px-1 text-center font-black" data-col="col_auth_tax" style="width: <?= (int)$taxColWidths['col_auth_tax'] ?>px;">
                <span 
                  class="col-title-btn block select-none leading-tight <?= $userRole === 'Administrador' ? 'cursor-pointer hover:text-blue-600 transition' : '' ?>"
                  <?= $userRole === 'Administrador' ? 'onclick="openColFontMenu(event, \'col_auth_tax\', \'AUTH TAX\')" title="Clique para configurar fonte da coluna AUTH TAX"' : 'title="AUTH TAX"' ?>
                >
                  AUTH<br>TAX
                </span>
                <?php if ($userRole === 'Administrador'): ?><div class="col-resizer" title="Arraste para redimensionar"></div><?php endif; ?>
              </th>
              <th class="relative py-2.5 px-1 text-center font-black" data-col="col_actions" style="width: <?= (int)$taxColWidths['col_actions'] ?>px;">
                <span 
                  class="col-title-btn truncate block select-none <?= $userRole === 'Administrador' ? 'cursor-pointer hover:text-blue-600 transition' : '' ?>"
                  <?= $userRole === 'Administrador' ? 'onclick="openColFontMenu(event, \'col_actions\', \'Ações\')" title="Clique para configurar fonte da coluna Ações"' : 'title="Ações"' ?>
                >
                  Ações
                </span>
                <?php if ($userRole === 'Administrador'): ?><div class="col-resizer" title="Arraste para redimensionar"></div><?php endif; ?>
              </th>
            </tr>
          </thead>
        <tbody id="taxDocsTbody" class="divide-y divide-gray-100 font-medium text-xs">
          <?php if (!empty($docs)): ?>
            <?php foreach ($docs as $d): 
              $docId = $d['id'] ?? '';
              $rawId = $d['rawId'] ?? $docId;
              $displayNumber = !empty($d['seqId']) ? $d['seqId'] : $docId;
              $dt = $d['dataHora'] ?? '';
              $dtRaw = trim($dt);
              $dtParts = explode(' ', $dtRaw, 2);
              $datePart = $dtParts[0] ?? '';
              $timePart = $dtParts[1] ?? '';

              $email = strtolower($d['email'] ?? '');
              $escola = $d['escola'] ?? '';
              $schoolCode = strval($d['schoolCode'] ?? '');
              if ($schoolCode === '') {
                  $schoolCode = resolveTaxDocSchoolCode($d, $schoolNameToCodeMap);
              }
              $rowDocEmail = cleanEmail($d['email'] ?? '');
              $currentUserEmail = cleanEmail($currentUser['email'] ?? '');
              $isRowAssignedSchool = ($schoolCode !== '' && in_array($schoolCode, $userSchoolCodes, true));
              $isRowProtocolOwner = ($currentUserEmail !== '' && $rowDocEmail === $currentUserEmail);
              $municipio = $schoolMunicipalityMap[$schoolCode] ?? $schoolMunicipalityMap[mb_strtolower(trim($escola))] ?? ($d['municipio'] ?? ($d['municipality'] ?? ''));

              $tipoDoc = $d['tipoDoc'] ?? '';
              $servidor = mb_strtoupper($d['servidor'] ?? '');
              $masp = $d['masp'] ?? '';
              $adm = $d['adm'] ?? '01';
              $obs = $d['coluna8'] ?? '';
              $driveLink = $d['driveLink'] ?? '';
              $fileName = $d['fileName'] ?? '';
              
              $inspStatus = $d['colunaL'] ?? ($d['pdfInspecaoStatus'] ?? '');
              $inspAuth = $d['colunaM'] ?? '';
              $taxStatus = $d['colunaO'] ?? ($d['pdfTaxacaoStatus'] ?? '');
              $taxAuth = $d['colunaP'] ?? '';

              $obsCount = count($d['observacoes'] ?? []) + (!empty($d['coluna8']) ? 1 : 0);
            ?>
            <tr 
              class="hover:bg-rose-50/20 transition-colors tax-row text-xs"
              data-id="<?= htmlspecialchars($docId) ?>"
              data-school="<?= htmlspecialchars(mb_strtolower($escola . ' ' . $municipio)) ?>"
              data-servidor="<?= htmlspecialchars(mb_strtolower($servidor)) ?>"
              data-masp="<?= htmlspecialchars($masp) ?>"
              data-tipodoc="<?= htmlspecialchars(mb_strtolower($tipoDoc)) ?>"
              data-inspstatus="<?= htmlspecialchars($inspStatus) ?>"
              data-taxstatus="<?= htmlspecialchars($taxStatus) ?>"
            >
              <td data-col="col_seq" class="py-2 px-1 text-center font-bold text-gray-600 truncate" title="Registro Nº <?= htmlspecialchars($displayNumber) ?>">
                <span class="truncate block"><?= htmlspecialchars($displayNumber) ?></span>
              </td>
              
              <td data-col="col_dt" class="py-2 px-1 text-center leading-tight overflow-hidden" title="Data e Hora de Envio: <?= htmlspecialchars($dtRaw) ?><?= !empty($d['retificadoEm']) ? ' • Retificado em ' . htmlspecialchars($d['retificadoEm']) . (!empty($d['retificadoPor']) ? ' por ' . htmlspecialchars($d['retificadoPor']) : '') : '' ?>">
                <span class="font-bold text-gray-800 block truncate"><?= htmlspecialchars($datePart) ?></span>
                <?php if ($timePart): ?>
                  <span class="text-gray-400 block mt-0.5 truncate"><?= htmlspecialchars($timePart) ?></span>
                <?php endif; ?>
                <?php if (!empty($d['retificadoEm'])): ?>
                  <span class="inline-block mt-0.5 px-1 py-0.2 rounded text-[9px] font-black uppercase tracking-tight bg-blue-50 text-blue-700 border border-blue-200" title="Retificado em <?= htmlspecialchars($d['retificadoEm']) ?>">Retificado</span>
                <?php endif; ?>
              </td>
              
              <td data-col="col_email" class="py-2 px-1 text-gray-600 truncate whitespace-nowrap cursor-help select-all" title="Email: <?= htmlspecialchars($email) ?>">
                <span class="truncate block"><?= htmlspecialchars($email) ?></span>
              </td>
              
              <td data-col="col_school" class="py-2 px-1.5 text-gray-900 leading-snug overflow-hidden" title="Escola: <?= htmlspecialchars(mb_strtoupper($escola)) ?><?= $municipio ? ' (' . htmlspecialchars(mb_strtoupper($municipio)) . ')' : '' ?>">
                <div class="font-bold text-gray-900 uppercase truncate"><?= htmlspecialchars(mb_strtoupper($escola)) ?></div>
                <?php if ($municipio): ?>
                  <div class="text-gray-500 font-semibold uppercase tracking-tight mt-0.5 flex items-center gap-1 truncate">
                    <?= icon('map-pin', 11, 'text-gray-400 shrink-0') ?>
                    <span class="truncate"><?= htmlspecialchars(mb_strtoupper($municipio)) ?></span>
                  </div>
                <?php endif; ?>
              </td>
              
              <td data-col="col_tipo" class="py-2 px-1.5 font-semibold text-rose-900 truncate" title="Tipo do Documento: <?= htmlspecialchars($tipoDoc) ?>">
                <span class="truncate block"><?= htmlspecialchars($tipoDoc) ?></span>
              </td>
              
              <td data-col="col_servidor" class="py-2 px-1.5 font-bold text-gray-950 uppercase truncate" title="Servidor: <?= htmlspecialchars(mb_strtoupper($servidor ?: '-')) ?>">
                <span class="truncate block"><?= htmlspecialchars(mb_strtoupper($servidor ?: '-')) ?></span>
              </td>
              
              <td data-col="col_masp" class="py-2 px-1 text-center font-bold text-gray-700 whitespace-nowrap truncate" title="MASP: <?= htmlspecialchars($masp ?: '-') ?>">
                <span class="truncate block"><?= htmlspecialchars($masp ?: '-') ?></span>
              </td>
              
              <td data-col="col_adm" class="py-2 px-0.5 text-center font-bold text-gray-800 truncate" title="Admissão (ADM): <?= htmlspecialchars($servidor || $masp ? $adm : '-') ?>">
                <span class="truncate block"><?= htmlspecialchars($servidor || $masp ? $adm : '-') ?></span>
              </td>
              
              <!-- Coluna Documento PDF -->
              <td data-col="col_pdf" class="py-2 px-1 text-center overflow-hidden" title="Visualizar Documento PDF">
                <button 
                  type="button" 
                  onclick='openPdfViewer("<?= htmlspecialchars($rawId) ?>")' 
                  class="px-2 py-1 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-lg font-bold transition inline-flex items-center justify-center gap-1 shadow-2xs cursor-pointer max-w-full truncate"
                  title="Visualizar e Validar Documento"
                >
                  <?= icon('file-text', 13) ?>
                  <span class="truncate">Ver</span>
                </button>
              </td>

              <!-- Coluna Status Inspeção (Somente Leitura - definida exclusivamente no PDF) -->
              <td data-col="col_insp" class="py-1.5 px-1 text-center cell-insp-status bg-[#fef3c7]/20 select-none overflow-hidden" title="Status Inspeção: <?= htmlspecialchars(($inspStatus && $inspStatus !== 'Pendente' && $inspStatus !== 'Aguardando Análise') ? $inspStatus : 'Aguardando Análise') ?>">
                <?php if ($inspStatus && $inspStatus !== 'Pendente' && $inspStatus !== 'Aguardando Análise'): ?>
                  <span class="inline-block px-1.5 py-0.5 rounded font-bold uppercase border <?= getTableStatusBadgeClass($inspStatus) ?> truncate max-w-full">
                    <?= htmlspecialchars($inspStatus) ?>
                  </span>
                <?php else: ?>
                  <span class="inline-block px-1.5 py-0.5 rounded font-bold uppercase text-[10px] bg-amber-50 text-amber-800 border border-amber-200/80 truncate max-w-full">Aguardando Análise</span>
                <?php endif; ?>
              </td>

              <!-- Coluna Auth Inspeção (Autenticação) -->
              <?php $inspAuthDisplay = formatTaxAuthDisplay($inspAuth, $userNameToLoginMap); ?>
              <td data-col="col_auth_insp" class="py-2 px-1 text-center text-emerald-900 bg-emerald-50/20 font-bold leading-tight cell-auth-insp whitespace-normal break-words overflow-hidden" title="Autenticação Inspeção: <?= htmlspecialchars($inspAuthDisplay ?: '—') ?>">
                <?php if ($inspStatus && $inspStatus !== 'Pendente' && $inspStatus !== 'Aguardando Análise' && $inspAuthDisplay): ?>
                  <span class="block text-[11px] text-gray-700 font-medium leading-tight"><?= htmlspecialchars($inspAuthDisplay) ?></span>
                <?php else: ?>
                  <span class="text-gray-400 italic">—</span>
                <?php endif; ?>
              </td>

              <!-- Coluna Status Taxação (Somente Leitura - definida exclusivamente no PDF) -->
              <td data-col="col_tax" class="py-1.5 px-1 text-center cell-tax-status bg-[#dbeafe]/20 select-none overflow-hidden" title="Status Taxação: <?= htmlspecialchars(($taxStatus && $taxStatus !== 'Pendente' && $taxStatus !== 'Aguardando Análise') ? $taxStatus : 'Aguardando Análise') ?>">
                <?php if ($taxStatus && $taxStatus !== 'Pendente' && $taxStatus !== 'Aguardando Análise'): ?>
                  <span class="inline-block px-1.5 py-0.5 rounded font-bold uppercase border <?= getTableStatusBadgeClass($taxStatus) ?> truncate max-w-full">
                    <?= htmlspecialchars($taxStatus) ?>
                  </span>
                <?php else: ?>
                  <span class="inline-block px-1.5 py-0.5 rounded font-bold uppercase text-[10px] bg-blue-50 text-blue-800 border border-blue-200/80 truncate max-w-full">Aguardando Análise</span>
                <?php endif; ?>
              </td>

              <!-- Coluna Auth Taxação (Autenticação) -->
              <?php $taxAuthDisplay = formatTaxAuthDisplay($taxAuth, $userNameToLoginMap); ?>
              <td data-col="col_auth_tax" class="py-2 px-1 text-center text-blue-900 bg-blue-50/20 font-bold leading-tight cell-auth-tax whitespace-normal break-words overflow-hidden" title="Autenticação Taxação: <?= htmlspecialchars($taxAuthDisplay ?: '—') ?>">
                <?php if ($taxStatus && $taxStatus !== 'Pendente' && $taxStatus !== 'Aguardando Análise' && $taxAuthDisplay): ?>
                  <span class="block text-[11px] text-gray-700 font-medium leading-tight"><?= htmlspecialchars($taxAuthDisplay) ?></span>
                <?php else: ?>
                  <span class="text-gray-400 italic">—</span>
                <?php endif; ?>
              </td>

              <!-- Coluna Ações e Observações -->
              <td data-col="col_actions" class="py-2 px-1 text-center overflow-hidden" title="Ações">
                <div class="flex items-center justify-center gap-1 overflow-hidden">
                  <button 
                    type="button" 
                    onclick='openPdfViewer("<?= htmlspecialchars($rawId) ?>", "observacoes")' 
                    class="p-1 <?= $obsCount > 0 ? 'btn-obs-filled text-blue-600 bg-blue-50 hover:bg-blue-100' : 'text-gray-500 hover:text-blue-600 hover:bg-gray-100' ?> relative rounded-lg transition btn-open-obs cursor-pointer shrink-0"
                    title="Observações e Comentários"
                  >
                    <?= icon('message-square', 15) ?>
                    <?php if ($obsCount > 0): ?>
                      <span class="absolute -top-1 -right-1 bg-blue-600 text-white rounded-full text-[8px] font-bold w-3.5 h-3.5 flex items-center justify-center badge-obs-count" style="border:1.5px solid #fff;">
                        <?= $obsCount ?>
                      </span>
                    <?php endif; ?>
                  </button>

                  <!-- Botão de Editar Registro (Permitido para Escola, Diretor e Administrador se NÃO for Taxado) -->
                  <?php 
                    $isDocTaxado = (trim((string)$taxStatus) === 'Taxado');
                    $canEditThisDoc = in_array($userRole, ['Escola', 'Diretor', 'Administrador']) 
                                      && ($userRole === 'Administrador' || ($isRowAssignedSchool || $isRowProtocolOwner));
                  ?>
                  <?php if ($canEditThisDoc): ?>
                    <?php if (!$isDocTaxado): ?>
                      <button 
                        type="button" 
                        onclick='openEditTaxDocModal(<?= json_encode([
                          'rawId' => (string)$rawId,
                          'id' => (string)$docId,
                          'schoolCode' => (string)$schoolCode,
                          'schoolName' => (string)$escola,
                          'escola' => (string)$escola,
                          'tipoDoc' => (string)$tipoDoc,
                          'servidor' => (string)$servidor,
                          'masp' => (string)$masp,
                          'adm' => (string)$adm,
                          'coluna8' => (string)$obs,
                          'fileName' => (string)$fileName,
                          'taxacaoStatus' => (string)$taxStatus,
                          'inspecaoStatus' => (string)$inspStatus,
                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)' 
                        class="p-1 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50 transition cursor-pointer shrink-0"
                        title="Editar Registro do Protocolo"
                      >
                        <?= icon('edit', 15) ?>
                      </button>
                    <?php else: ?>
                      <span 
                        class="p-1 text-gray-300 cursor-not-allowed shrink-0 inline-flex items-center" 
                        title="Bloqueado para edição: documento já taxado"
                      >
                        <?= icon('lock', 14) ?>
                      </span>
                    <?php endif; ?>
                  <?php endif; ?>

                  <?php if ($userRole === 'Administrador'): ?>
                    <button 
                      type="button" 
                      onclick="deleteTaxDoc('<?= htmlspecialchars($rawId) ?>')" 
                      class="p-1 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50 transition cursor-pointer shrink-0"
                      title="Excluir Protocolo"
                    >
                      <?= icon('trash-2', 15) ?>
                    </button>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="14" class="py-12 text-center text-gray-400">
                <?= $canProtocolar ? 'Nenhum documento protocolado encontrado. Clique em "Protocolar Documento" para iniciar.' : 'Nenhum documento protocolado encontrado.' ?>
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <!-- Barra de Paginação (100 registros por página) -->
    <div id="taxPaginationBar" class="px-4 py-3 bg-gray-50/90 border-t border-gray-200 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs">
      <div id="taxPaginationInfo" class="tax-pagination-info text-gray-600 font-semibold">
        <?php if ($initialTotal > 0): ?>
          Mostrando <strong class="text-gray-900">1</strong>&ndash;<strong class="text-gray-900"><?= count($docs) ?></strong> de <strong class="text-gray-900"><?= $initialTotal ?></strong> registro(s) &bull; Página <strong class="text-gray-900">1</strong> de <strong class="text-gray-900"><?= $initialTotalPages ?></strong>
        <?php else: ?>
          Nenhum registro encontrado
        <?php endif; ?>
      </div>
      <div id="taxPaginationControls" class="tax-pagination-controls flex flex-wrap items-center gap-1.5"></div>
    </div>
  </div>

</div>

<script>
window.USER_LOGIN_MAP = <?= json_encode($userNameToLoginMap, JSON_UNESCAPED_UNICODE) ?>;
window.USERS_DIRECTORY = <?= json_encode($usersDirectory, JSON_UNESCAPED_UNICODE) ?>;
</script>

<!-- Inclui o Modal de Visualização, Validação e Carimbo de PDF -->
<?php require_once __DIR__ . '/modal_pdf_viewer.php'; ?>

<script>
window.ALL_TAX_DOCS = <?= json_encode($docs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
window.IS_TAXACAO_ENVIO_BLOQUEADO = <?= json_encode($taxacaoEnvioBloqueado) ?>;
window.CURRENT_USER_ROLE = <?= json_encode($userRole) ?>;
window.TAX_STATUS_BADGE_MAP = <?= json_encode(array_map(function($colorName) {
    $c = getStatusColorClass($colorName);
    return $c['badge'] . ' font-black shadow-2xs';
}, $statusConfigColorMap ?? []), JSON_UNESCAPED_UNICODE) ?>;
window.TAX_PAGINATION_STATE = {
  page: 1,
  perPage: 100,
  total: <?= (int)$initialTotal ?>,
  totalPages: <?= (int)$initialTotalPages ?>
};
</script>

<!-- Modal: Protocolar Novo Documento (Upload PDF) -->
<div id="modalProtocol" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs">
  <div class="bg-white rounded-3xl max-w-xl w-full shadow-2xl border border-gray-200 overflow-hidden">
    <div class="p-5 border-b border-gray-150 flex items-center justify-between bg-rose-50/50">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-rose-600 text-white flex items-center justify-center">
          <?= icon('upload', 20) ?>
        </div>
        <div>
          <h3 class="text-base font-black text-gray-900">Protocolar Documento (PDF)</h3>
          <p class="text-xs text-gray-500 font-medium">Envio de documentos para conferência da Inspeção e Taxação</p>
        </div>
      </div>
      <button type="button" onclick="closeProtocolModal()" class="text-gray-400 hover:text-gray-700 p-2 rounded-xl">
        <?= icon('x', 20) ?>
      </button>
    </div>

    <form id="protocolForm" onsubmit="submitProtocol(event)" class="p-6 space-y-4 text-xs">
      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Escola</label>
        <select id="proto_school" class="w-full p-2.5 border rounded-xl bg-gray-50 font-bold text-xs" required>
          <option value="">Selecione a Escola</option>
          <?php foreach ($availableSchools as $s): ?>
            <option value="<?= htmlspecialchars($s['code'] . ' - ' . $s['name']) ?>" data-code="<?= htmlspecialchars($s['code']) ?>" data-name="<?= htmlspecialchars($s['name']) ?>" <?= count($availableSchools) === 1 ? 'selected' : '' ?>>
              <?= htmlspecialchars($s['code'] . ' - ' . $s['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Tipo do Documento</label>
        <select id="proto_tipo" onchange="toggleProtocolServidorFields(this.value)" class="w-full p-2.5 border rounded-xl bg-gray-50 font-bold text-xs" required>
          <?php foreach ($docTypesList as $dt): ?>
            <option value="<?= htmlspecialchars($dt) ?>"><?= htmlspecialchars($dt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div id="proto_servidor_wrapper" class="grid grid-cols-2 gap-4 transition-all">
        <div>
          <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Nome do Servidor</label>
          <input type="text" id="proto_servidor" placeholder="NOME DO SERVIDOR" class="w-full p-2.5 border rounded-xl bg-gray-50 font-bold text-xs uppercase" required />
        </div>
        <div class="grid grid-cols-2 gap-2">
          <div>
            <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">MASP</label>
            <input 
              type="text" 
              id="proto_masp" 
              placeholder="000.000-0" 
              maxlength="11" 
              oninput="maskMaspInput(this)" 
              class="w-full p-2.5 border rounded-xl bg-gray-50 font-mono font-bold text-xs" 
              required 
            />
          </div>
          <div>
            <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">ADM</label>
            <select id="proto_adm" class="w-full p-2.5 border rounded-xl bg-gray-50 font-bold text-xs">
              <?php for ($i = 1; $i <= 10; $i++): ?>
                <option value="<?= sprintf('%02d', $i) ?>"><?= sprintf('%02d', $i) ?></option>
              <?php endfor; ?>
            </select>
          </div>
        </div>
      </div>

      <div id="proto_escala_info" class="hidden p-3 bg-amber-50 border border-amber-200 rounded-2xl text-amber-900 text-xs font-semibold flex items-center gap-2.5 animate-fadeIn">
        <span class="text-amber-600 text-base">📋</span>
        <div>
          <p class="font-bold">Documento Institucional (Não Nominal)</p>
          <p class="text-[11px] text-amber-700 font-normal">A Escala de Férias é um documento coletivo da escola. Os campos de Servidor, MASP e Admissão não são preenchidos.</p>
        </div>
      </div>

      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">
          Arquivo PDF do Documento <span class="text-rose-500">*</span> <span class="text-gray-400 font-normal lowercase">(somente PDF, máx. 8MB)</span>
        </label>
        <input 
          type="file" 
          id="proto_file" 
          accept=".pdf,application/pdf" 
          class="w-full p-2 border rounded-xl bg-gray-50 text-xs" 
          onchange="validateProtocolFile(this)"
          required 
        />
        <p class="text-[10px] text-gray-400 mt-1">Obrigatório arquivo no formato PDF de até 8MB.</p>
      </div>

      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Observações / Informações Complementares</label>
        <textarea id="proto_obs" rows="2" placeholder="Observações..." class="w-full p-2.5 border rounded-xl bg-gray-50 text-xs"></textarea>
      </div>

      <div class="pt-4 border-t border-gray-150 flex justify-end gap-3">
        <button type="button" onclick="closeProtocolModal()" class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-xl font-bold text-xs transition">Cancelar</button>
        <button type="submit" id="btnSubmitProtocol" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold text-xs shadow-sm transition">Protocolar Documento</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: Editar / Retificar Registro do Protocolo -->
<div id="modalEditProtocol" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs">
  <div class="bg-white rounded-3xl max-w-xl w-full shadow-2xl border border-gray-200 overflow-hidden">
    <div class="p-5 border-b border-gray-150 flex items-center justify-between bg-blue-50/70">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-blue-600 text-white flex items-center justify-center shadow-xs">
          <?= icon('edit', 20) ?>
        </div>
        <div>
          <h3 class="text-base font-black text-gray-900">Editar Registro do Protocolo</h3>
          <p class="text-xs text-gray-500 font-medium">Retificação de dados cadastrais antes da validação definitiva</p>
        </div>
      </div>
      <button type="button" onclick="closeEditProtocolModal()" class="text-gray-400 hover:text-gray-700 p-2 rounded-xl cursor-pointer">
        <?= icon('x', 20) ?>
      </button>
    </div>

    <form id="editProtocolForm" onsubmit="submitEditProtocol(event)" class="p-6 space-y-4 text-xs">
      <input type="hidden" id="edit_proto_id" />

      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Escola</label>
        <select id="edit_proto_school" class="w-full p-2.5 border rounded-xl bg-gray-50 font-bold text-xs" required>
          <option value="">Selecione a Escola</option>
          <?php foreach ($availableSchools as $s): ?>
            <option value="<?= htmlspecialchars($s['code'] . ' - ' . $s['name']) ?>" data-code="<?= htmlspecialchars($s['code']) ?>" data-name="<?= htmlspecialchars($s['name']) ?>">
              <?= htmlspecialchars($s['code'] . ' - ' . $s['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Tipo do Documento</label>
        <select id="edit_proto_tipo" onchange="toggleEditProtocolServidorFields(this.value)" class="w-full p-2.5 border rounded-xl bg-gray-50 font-bold text-xs" required>
          <?php foreach ($docTypesList as $dt): ?>
            <option value="<?= htmlspecialchars($dt) ?>"><?= htmlspecialchars($dt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div id="edit_proto_servidor_wrapper" class="grid grid-cols-2 gap-4 transition-all">
        <div>
          <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Nome do Servidor</label>
          <input type="text" id="edit_proto_servidor" placeholder="NOME DO SERVIDOR" class="w-full p-2.5 border rounded-xl bg-gray-50 font-bold text-xs uppercase" required />
        </div>
        <div class="grid grid-cols-2 gap-2">
          <div>
            <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">MASP</label>
            <input 
              type="text" 
              id="edit_proto_masp" 
              placeholder="000.000-0" 
              maxlength="11" 
              oninput="maskMaspInput(this)" 
              class="w-full p-2.5 border rounded-xl bg-gray-50 font-mono font-bold text-xs" 
              required 
            />
          </div>
          <div>
            <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">ADM</label>
            <select id="edit_proto_adm" class="w-full p-2.5 border rounded-xl bg-gray-50 font-bold text-xs">
              <?php for ($i = 1; $i <= 10; $i++): ?>
                <option value="<?= sprintf('%02d', $i) ?>"><?= sprintf('%02d', $i) ?></option>
              <?php endfor; ?>
            </select>
          </div>
        </div>
      </div>

      <div id="edit_proto_escala_info" class="hidden p-3 bg-amber-50 border border-amber-200 rounded-2xl text-amber-900 text-xs font-semibold flex items-center gap-2.5 animate-fadeIn">
        <span class="text-amber-600 text-base">📋</span>
        <div>
          <p class="font-bold">Documento Institucional (Não Nominal)</p>
          <p class="text-[11px] text-amber-700 font-normal">A Escala de Férias é um documento coletivo da escola. Os campos de Servidor, MASP e Admissão não são preenchidos.</p>
        </div>
      </div>

      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">
          Substituição do Arquivo PDF <span class="text-gray-400 font-normal lowercase">(opcional, máx. 8MB)</span>
        </label>
        <input 
          type="file" 
          id="edit_proto_file" 
          accept=".pdf,application/pdf" 
          class="w-full p-2 border rounded-xl bg-gray-50 text-xs" 
          onchange="validateProtocolFile(this)"
        />
        <p class="text-[10px] text-gray-500 mt-1">
          Arquivo atual: <span id="edit_proto_cur_file" class="font-mono font-bold text-gray-800"></span>. Selecione um arquivo somente se desejar substituir o PDF atual.
        </p>
      </div>

      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Observações / Informações Complementares</label>
        <textarea id="edit_proto_obs" rows="2" placeholder="Observações..." class="w-full p-2.5 border rounded-xl bg-gray-50 text-xs"></textarea>
      </div>

      <div class="p-3 bg-blue-50/80 border border-blue-200/80 rounded-2xl text-[11px] text-blue-900 flex items-start gap-2">
        <span class="text-blue-600 font-black text-sm shrink-0">ℹ️</span>
        <p class="leading-relaxed">
          Toda alteração de dados ou substituição de arquivo gerará automaticamente um registro no <strong>campo de observações</strong> com a data, o autor e o resumo das alterações realizadas.
        </p>
      </div>

      <div class="pt-4 border-t border-gray-150 flex justify-end gap-3">
        <button type="button" onclick="closeEditProtocolModal()" class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-xl font-bold text-xs transition cursor-pointer">Cancelar</button>
        <button type="submit" id="btnSubmitEditProtocol" class="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold text-xs shadow-sm transition cursor-pointer">Salvar Alterações</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: 3ª Confirmação Final de Exclusão Geral da Taxação -->
<div id="modalPurgeTaxacao" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs transition-opacity duration-200">
  <div class="bg-white rounded-3xl max-w-lg w-full shadow-2xl border border-red-200 overflow-hidden transform transition-all duration-200 scale-95 opacity-0" id="modalPurgeTaxacaoCard">
    <div class="p-5 border-b border-red-100 flex items-center justify-between bg-red-50/70">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-2xl bg-red-600 text-white flex items-center justify-center shadow-xs shrink-0">
          <?= icon('alert-triangle', 20) ?>
        </div>
        <div>
          <h3 class="text-base font-black text-red-950">3ª Confirmação Final (3/3)</h3>
          <p class="text-xs text-red-700 font-medium">Exclusão definitiva de registros e arquivos do App Taxação</p>
        </div>
      </div>
      <button type="button" onclick="closePurgeTaxacaoModal()" class="text-gray-400 hover:text-gray-700 p-2 rounded-xl transition">
        <?= icon('x', 20) ?>
      </button>
    </div>

    <div class="p-6 space-y-4 text-xs">
      <div class="p-4 bg-red-50 border border-red-200 rounded-2xl text-red-900 leading-relaxed font-medium">
        <p class="font-black text-sm mb-1.5 flex items-center gap-1.5 text-red-700">
          <?= icon('shield-alert', 16) ?>
          Ação Destrutiva e Irreversível:
        </p>
        <p>Todos os registros da tabela de taxação e <strong>todos os arquivos PDF de protocolos salvos no servidor</strong> serão apagados em definitivo. Certifique-se de que o backup foi baixado e salvo em local seguro.</p>
      </div>

      <div class="space-y-2">
        <label class="block font-bold text-gray-700 text-xs">
          Para autorizar a exclusão, digite exatamente o texto abaixo:
        </label>
        <div class="font-mono text-center font-black bg-gray-100 text-red-700 py-2.5 px-3 rounded-xl border border-gray-300 text-sm tracking-widest select-all select-none">
          EXCLUIR TAXACAO
        </div>
        <input 
          type="text" 
          id="purgeTaxacaoInput" 
          placeholder="Digite EXCLUIR TAXACAO" 
          oninput="checkPurgeInputMatch(this.value)"
          autocomplete="off"
          class="w-full p-3 border-2 border-gray-300 focus:border-red-600 rounded-xl font-mono text-xs uppercase tracking-wide text-center outline-none transition font-bold"
        />
      </div>
    </div>

    <div class="p-4 bg-gray-50 border-t border-gray-200 flex items-center justify-end gap-2.5">
      <button 
        type="button" 
        onclick="closePurgeTaxacaoModal()" 
        class="px-4 py-2.5 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-xl font-bold text-xs transition cursor-pointer"
      >
        Cancelar
      </button>
      <button 
        type="button" 
        id="btnConfirmPurgeTaxacao" 
        onclick="executeTaxacaoPurge()" 
        disabled 
        class="px-5 py-2.5 bg-gray-300 text-gray-400 cursor-not-allowed rounded-xl font-bold text-xs transition flex items-center gap-2 shadow-xs"
      >
        <?= icon('trash-2', 15) ?>
        <span>Excluir Tudo Definitivamente</span>
      </button>
    </div>
  </div>
</div>

<script>
function getStatusStyleClasses(status) {
  if (!status) {
    return 'bg-white text-gray-400 border-dashed border-gray-300 font-medium';
  }
  const s = status.toLowerCase().trim();
  if (s === 'taxado' || s === 'doc. validado' || s === 'deferido') {
    return 'bg-emerald-50 text-emerald-950 border-emerald-400 font-black shadow-2xs';
  }
  if (s.includes('indeferido') || s.includes('corrigir') || s.includes('inconsistência')) {
    return 'bg-red-50 text-red-950 border-red-300 font-black shadow-2xs';
  }
  if (s.includes('ressalva') || s.includes('doc. taxador') || s.includes('doc. inspetor') || s.includes('não trabalhado')) {
    return 'bg-amber-50 text-amber-950 border-amber-300 font-black shadow-2xs';
  }
  if (s.includes('pasep')) {
    return 'bg-blue-50 text-blue-950 border-blue-300 font-black shadow-2xs';
  }
  if (s.includes('parcialmente')) {
    return 'bg-cyan-50 text-cyan-950 border-cyan-300 font-black shadow-2xs';
  }
  if (s.includes('reenviar')) {
    return 'bg-orange-50 text-orange-950 border-orange-300 font-black shadow-2xs';
  }
  return 'bg-gray-100 text-gray-800 border-gray-300 font-bold';
}

function styleTableStatusSelect(selectEl, value) {
  if (!selectEl) return;
  const classesToRemove = [
    'bg-white', 'text-gray-400', 'border-dashed', 'border-gray-300',
    'bg-emerald-50', 'text-emerald-950', 'border-emerald-400', 'border-emerald-300',
    'bg-red-50', 'text-red-950', 'border-red-300',
    'bg-amber-50', 'text-amber-950', 'border-amber-300',
    'bg-blue-50', 'text-blue-950', 'border-blue-300',
    'bg-cyan-50', 'text-cyan-950', 'border-cyan-300',
    'bg-orange-50', 'text-orange-950', 'border-orange-300',
    'bg-gray-100', 'text-gray-800', 'font-black', 'font-bold', 'font-medium', 'shadow-2xs'
  ];
  selectEl.classList.remove(...classesToRemove);
  const newClasses = getStatusStyleClasses(value).split(' ');
  selectEl.classList.add(...newClasses);
}

async function handleTableStatusChange(docId, field, value) {
  const row = document.querySelector(`.tax-row[data-id="${docId}"]`);
  const selectEl = row ? row.querySelector(field === 'inspecaoStatus' ? '.select-insp-status' : '.select-tax-status') : null;
  if (selectEl) {
    styleTableStatusSelect(selectEl, value);
    selectEl.disabled = true;
  }

  const isClearing = !value || value.includes('Retirar marcação') || value === 'Não Analisado';
  const finalStatus = isClearing ? '' : value;

  const payload = {};
  payload[field] = finalStatus;

  try {
    const res = await fetch(`api/taxacao-docs/${docId}`, {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const updated = await res.json();
    if (updated && !updated.error) {
      const allDocs = window.ALL_TAX_DOCS || [];
      const idx = allDocs.findIndex(d => String(d.rawId || d.id) === String(docId));
      if (idx >= 0) allDocs[idx] = Object.assign({}, allDocs[idx], updated);

      if (window.currentPdfObj && String(window.currentPdfObj.rawId || window.currentPdfObj.id) === String(docId)) {
        window.currentPdfObj = Object.assign(window.currentPdfObj, updated);
        if (typeof updateSidePanels === 'function') updateSidePanels();
      }

      if (typeof updateTableRowStatus === 'function') {
        updateTableRowStatus(updated);
      }
    } else {
      await showAppAlert(updated.error || 'Não foi possível atualizar o status.', 'Atenção', 'error');
    }
  } catch (err) {
    console.error(err);
    await showAppAlert('Erro de conexão ao salvar alteração.', 'Erro de Conexão', 'error');
  } finally {
    if (selectEl) selectEl.disabled = false;
  }
}

let taxFilterDebounceTimer = null;

function applyTaxFilters() {
  if (taxFilterDebounceTimer) {
    clearTimeout(taxFilterDebounceTimer);
  }
  const activeEl = document.activeElement;
  const isSearchInput = activeEl && activeEl.id === 'taxFilterSearch';
  if (isSearchInput) {
    taxFilterDebounceTimer = setTimeout(() => loadTaxPage(1), 250);
  } else {
    loadTaxPage(1);
  }
}

function getTableStatusBadgeClassClient(status) {
  if (!status || status === 'Pendente' || status === 'Aguardando Análise') {
    return 'bg-amber-50 text-amber-800 border-amber-200/80 font-bold';
  }
  const s = String(status).toLowerCase().trim();
  if (window.TAX_STATUS_BADGE_MAP && window.TAX_STATUS_BADGE_MAP[s]) {
    return window.TAX_STATUS_BADGE_MAP[s];
  }
  if (s === 'taxado' || s === 'doc. validado' || s === 'deferido') {
    return 'bg-emerald-100 text-emerald-950 border-emerald-300 font-black shadow-2xs';
  }
  if (s.includes('indeferido') || s.includes('corrigir') || s.includes('inconsistência')) {
    return 'bg-red-100 text-red-950 border-red-300 font-black shadow-2xs';
  }
  if (s.includes('ressalva') || s.includes('doc. taxador') || s.includes('doc. inspetor') || s.includes('não trabalhado')) {
    return 'bg-amber-100 text-amber-950 border-amber-300 font-black shadow-2xs';
  }
  if (s.includes('pasep')) {
    return 'bg-blue-100 text-blue-950 border-blue-300 font-black shadow-2xs';
  }
  if (s.includes('parcialmente')) {
    return 'bg-cyan-100 text-cyan-950 border-cyan-300 font-black shadow-2xs';
  }
  if (s.includes('reenviar')) {
    return 'bg-orange-100 text-orange-950 border-orange-300 font-black shadow-2xs';
  }
  return 'bg-gray-100 text-gray-800 border-gray-300 font-bold';
}

function formatTaxAuthClient(authStr) {
  const s = String(authStr || '').trim();
  if (!s || s === '—') return '';
  if (s.toLowerCase().startsWith('apoio sisap')) return s;
  const map = window.USER_LOGIN_MAP || {};
  if (s.includes(' em ')) {
    const parts = s.split(' em ');
    const uPart = parts[0].trim();
    const dPart = parts.slice(1).join(' em ').trim();
    const login = map[uPart.toLowerCase()] || uPart;
    return `${login} em ${dPart}`;
  }
  return map[s.toLowerCase()] || s;
}

function renderTaxTableRows(docs) {
  const tbody = document.getElementById('taxDocsTbody');
  if (!tbody) return;
  const esc = window.escapeHtml || (v => String(v || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;'));

  if (!Array.isArray(docs) || docs.length === 0) {
    tbody.innerHTML = `<tr><td colspan="14" class="py-12 text-center text-gray-400">Nenhum documento protocolado encontrado com os filtros selecionados.</td></tr>`;
    return;
  }

  const isAdmin = window.CURRENT_USER_ROLE === 'Administrador';

  tbody.innerHTML = docs.map(d => {
    const docId = String(d.id || '');
    const rawId = String(d.rawId || docId);
    const displayNumber = d.seqId ? String(d.seqId) : docId;
    const dtRaw = String(d.dataHora || '').trim();
    const spaceIdx = dtRaw.indexOf(' ');
    const datePart = spaceIdx >= 0 ? dtRaw.slice(0, spaceIdx) : dtRaw;
    const timePart = spaceIdx >= 0 ? dtRaw.slice(spaceIdx + 1) : '';
    const email = String(d.email || '').toLowerCase();
    const escola = String(d.escola || d.schoolName || '');
    const schoolCode = String(d.schoolCode || '');
    const municipio = String(d.municipio || d.municipality || '');
    const tipoDoc = String(d.tipoDoc || '');
    const servidor = String(d.servidor || '').toUpperCase();
    const masp = String(d.masp || '');
    const adm = String(d.adm || '01');
    const obs = String(d.coluna8 || '');
    const fileName = String(d.fileName || '');
    const inspStatus = String(d.colunaL || d.pdfInspecaoStatus || d.inspecaoStatus || '');
    const inspAuth = String(d.colunaM || d.authInsp || '');
    const taxStatus = String(d.colunaO || d.pdfTaxacaoStatus || d.taxacaoStatus || '');
    const taxAuth = String(d.colunaP || d.authTax || '');
    const obsCount = (Array.isArray(d.observacoes) ? d.observacoes.length : 0) + (obs ? 1 : 0);

    const hasValidInsp = inspStatus && inspStatus !== 'Pendente' && inspStatus !== 'Aguardando Análise';
    const hasValidTax = taxStatus && taxStatus !== 'Pendente' && taxStatus !== 'Aguardando Análise';
    const inspAuthDisplay = formatTaxAuthClient(inspAuth);
    const taxAuthDisplay = formatTaxAuthClient(taxAuth);
    const isDocTaxado = taxStatus.trim() === 'Taxado';
    const canEdit = !!d.canEditThisDoc;

    const editPayload = JSON.stringify({
      rawId, id: docId, schoolCode, schoolName: escola, escola,
      tipoDoc, servidor, masp, adm, coluna8: obs, fileName,
      taxacaoStatus: taxStatus, inspecaoStatus: inspStatus
    }).replace(/</g, '\\u003c').replace(/>/g, '\\u003e').replace(/&/g, '\\u0026').replace(/'/g, '\\u0027');

    return `<tr
      class="hover:bg-rose-50/20 transition-colors tax-row text-xs"
      data-id="${esc(docId)}"
      data-school="${esc((escola + ' ' + municipio).toLowerCase())}"
      data-servidor="${esc(servidor.toLowerCase())}"
      data-masp="${esc(masp)}"
      data-tipodoc="${esc(tipoDoc.toLowerCase())}"
      data-inspstatus="${esc(inspStatus)}"
      data-taxstatus="${esc(taxStatus)}"
    >
      <td data-col="col_seq" class="py-2 px-1 text-center font-bold text-gray-600 truncate" title="Registro Nº ${esc(displayNumber)}">
        <span class="truncate block">${esc(displayNumber)}</span>
      </td>
      <td data-col="col_dt" class="py-2 px-1 text-center leading-tight overflow-hidden" title="Data e Hora de Envio: ${esc(dtRaw)}${d.retificadoEm ? ' • Retificado em ' + esc(d.retificadoEm) : ''}">
        <span class="font-bold text-gray-800 block truncate">${esc(datePart)}</span>
        ${timePart ? `<span class="text-gray-400 block mt-0.5 truncate">${esc(timePart)}</span>` : ''}
        ${d.retificadoEm ? `<span class="inline-block mt-0.5 px-1 py-0.2 rounded text-[9px] font-black uppercase tracking-tight bg-blue-50 text-blue-700 border border-blue-200" title="Retificado em ${esc(d.retificadoEm)}">Retificado</span>` : ''}
      </td>
      <td data-col="col_email" class="py-2 px-1 text-gray-600 truncate whitespace-nowrap cursor-help select-all" title="Email: ${esc(email)}">
        <span class="truncate block">${esc(email)}</span>
      </td>
      <td data-col="col_school" class="py-2 px-1.5 text-gray-900 leading-snug overflow-hidden" title="Escola: ${esc(escola.toUpperCase())}${municipio ? ' (' + esc(municipio.toUpperCase()) + ')' : ''}">
        <div class="font-bold text-gray-900 uppercase truncate">${esc(escola.toUpperCase())}</div>
        ${municipio ? `<div class="text-gray-500 font-semibold uppercase tracking-tight mt-0.5 flex items-center gap-1 truncate"><i data-lucide="map-pin" class="text-gray-400 inline-block shrink-0" style="width:11px;height:11px;stroke-width:2;"></i><span class="truncate">${esc(municipio.toUpperCase())}</span></div>` : ''}
      </td>
      <td data-col="col_tipo" class="py-2 px-1.5 font-semibold text-rose-900 truncate" title="Tipo do Documento: ${esc(tipoDoc)}">
        <span class="truncate block">${esc(tipoDoc)}</span>
      </td>
      <td data-col="col_servidor" class="py-2 px-1.5 font-bold text-gray-950 uppercase truncate" title="Servidor: ${esc(servidor || '-')}">
        <span class="truncate block">${esc(servidor || '-')}</span>
      </td>
      <td data-col="col_masp" class="py-2 px-1 text-center font-bold text-gray-700 whitespace-nowrap truncate" title="MASP: ${esc(masp || '-')}">
        <span class="truncate block">${esc(masp || '-')}</span>
      </td>
      <td data-col="col_adm" class="py-2 px-0.5 text-center font-bold text-gray-800 truncate" title="Admissão (ADM): ${esc((servidor || masp) ? adm : '-')}">
        <span class="truncate block">${esc((servidor || masp) ? adm : '-')}</span>
      </td>
      <td data-col="col_pdf" class="py-2 px-1 text-center overflow-hidden" title="Visualizar Documento PDF">
        <button type="button" onclick='openPdfViewer(${JSON.stringify(rawId)})' class="px-2 py-1 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-lg font-bold transition inline-flex items-center justify-center gap-1 shadow-2xs cursor-pointer max-w-full truncate" title="Visualizar e Validar Documento">
          <i data-lucide="file-text" class="inline-block shrink-0" style="width:13px;height:13px;stroke-width:2;"></i>
          <span class="truncate">Ver</span>
        </button>
      </td>
      <td data-col="col_insp" class="py-1.5 px-1 text-center cell-insp-status bg-[#fef3c7]/20 select-none overflow-hidden" title="Status Inspeção: ${esc(hasValidInsp ? inspStatus : 'Aguardando Análise')}">
        ${hasValidInsp
          ? `<span class="inline-block px-1.5 py-0.5 rounded font-bold uppercase border ${getTableStatusBadgeClassClient(inspStatus)} truncate max-w-full">${esc(inspStatus)}</span>`
          : `<span class="inline-block px-1.5 py-0.5 rounded font-bold uppercase text-[10px] bg-amber-50 text-amber-800 border border-amber-200/80 truncate max-w-full">Aguardando Análise</span>`}
      </td>
      <td data-col="col_auth_insp" class="py-2 px-1 text-center text-emerald-900 bg-emerald-50/20 font-bold leading-tight cell-auth-insp whitespace-normal break-words overflow-hidden" title="Autenticação Inspeção: ${esc(inspAuthDisplay || '—')}">
        ${hasValidInsp && inspAuthDisplay
          ? `<span class="block text-[11px] text-gray-700 font-medium leading-tight">${esc(inspAuthDisplay)}</span>`
          : `<span class="text-gray-400 italic">—</span>`}
      </td>
      <td data-col="col_tax" class="py-1.5 px-1 text-center cell-tax-status bg-[#dbeafe]/20 select-none overflow-hidden" title="Status Taxação: ${esc(hasValidTax ? taxStatus : 'Aguardando Análise')}">
        ${hasValidTax
          ? `<span class="inline-block px-1.5 py-0.5 rounded font-bold uppercase border ${getTableStatusBadgeClassClient(taxStatus)} truncate max-w-full">${esc(taxStatus)}</span>`
          : `<span class="inline-block px-1.5 py-0.5 rounded font-bold uppercase text-[10px] bg-blue-50 text-blue-800 border border-blue-200/80 truncate max-w-full">Aguardando Análise</span>`}
      </td>
      <td data-col="col_auth_tax" class="py-2 px-1 text-center text-blue-900 bg-blue-50/20 font-bold leading-tight cell-auth-tax whitespace-normal break-words overflow-hidden" title="Autenticação Taxação: ${esc(taxAuthDisplay || '—')}">
        ${hasValidTax && taxAuthDisplay
          ? `<span class="block text-[11px] text-gray-700 font-medium leading-tight">${esc(taxAuthDisplay)}</span>`
          : `<span class="text-gray-400 italic">—</span>`}
      </td>
      <td data-col="col_actions" class="py-2 px-1 text-center overflow-hidden" title="Ações">
        <div class="flex items-center justify-center gap-1 overflow-hidden">
          <button type="button" onclick='openPdfViewer(${JSON.stringify(rawId)}, "observacoes")' class="p-1 ${obsCount > 0 ? 'btn-obs-filled text-blue-600 bg-blue-50 hover:bg-blue-100' : 'text-gray-500 hover:text-blue-600 hover:bg-gray-100'} relative rounded-lg transition btn-open-obs cursor-pointer shrink-0" title="Observações e Comentários">
            <i data-lucide="message-square" class="inline-block shrink-0" style="width:15px;height:15px;stroke-width:2;"></i>
            ${obsCount > 0 ? `<span class="absolute -top-1 -right-1 bg-blue-600 text-white rounded-full text-[8px] font-bold w-3.5 h-3.5 flex items-center justify-center badge-obs-count" style="border:1.5px solid #fff;">${obsCount}</span>` : ''}
          </button>
          ${canEdit ? (!isDocTaxado
            ? `<button type="button" onclick='openEditTaxDocModal(${editPayload})' class="p-1 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50 transition cursor-pointer shrink-0" title="Editar Registro do Protocolo"><i data-lucide="edit" class="inline-block shrink-0" style="width:15px;height:15px;stroke-width:2;"></i></button>`
            : `<span class="p-1 text-gray-300 cursor-not-allowed shrink-0 inline-flex items-center" title="Bloqueado para edição: documento já taxado"><i data-lucide="lock" class="inline-block shrink-0" style="width:14px;height:14px;stroke-width:2;"></i></span>`) : ''}
          ${isAdmin ? `<button type="button" onclick='deleteTaxDoc(${JSON.stringify(rawId)})' class="p-1 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50 transition cursor-pointer shrink-0" title="Excluir Protocolo"><i data-lucide="trash-2" class="inline-block shrink-0" style="width:15px;height:15px;stroke-width:2;"></i></button>` : ''}
        </div>
      </td>
    </tr>`;
  }).join('');

  if (window.lucide) {
    lucide.createIcons();
  }
}

function renderTaxPagination() {
  const st = window.TAX_PAGINATION_STATE || { page: 1, perPage: 100, total: 0, totalPages: 1 };
  const infoEls = document.querySelectorAll('.tax-pagination-info');
  const ctrlEls = document.querySelectorAll('.tax-pagination-controls');
  if (!infoEls.length || !ctrlEls.length) return;

  if (st.total === 0) {
    infoEls.forEach(el => { el.innerHTML = 'Nenhum registro encontrado'; });
    ctrlEls.forEach(el => { el.innerHTML = ''; });
    return;
  }

  const start = (st.page - 1) * st.perPage + 1;
  const end = Math.min(st.total, st.page * st.perPage);
  const infoHtml = `Mostrando <strong class="text-gray-900">${start}</strong>&ndash;<strong class="text-gray-900">${end}</strong> de <strong class="text-gray-900">${st.total}</strong> registro(s) &bull; Página <strong class="text-gray-900">${st.page}</strong> de <strong class="text-gray-900">${st.totalPages}</strong>`;
  infoEls.forEach(el => { el.innerHTML = infoHtml; });

  const btnCls = (active, disabled) => {
    if (disabled) return 'px-2.5 py-1.5 rounded-lg border border-gray-200 bg-gray-100 text-gray-400 cursor-not-allowed font-bold text-xs';
    if (active) return 'px-3 py-1.5 rounded-lg border border-rose-600 bg-rose-600 text-white font-black text-xs shadow-xs cursor-pointer';
    return 'px-2.5 py-1.5 rounded-lg border border-gray-200 bg-white hover:bg-rose-50 hover:border-rose-200 text-gray-700 font-bold text-xs cursor-pointer transition';
  };

  let html = '';
  html += `<button type="button" ${st.page <= 1 ? 'disabled' : ''} onclick="loadTaxPage(1)" class="${btnCls(false, st.page <= 1)}" title="Primeira Página">&laquo;</button>`;
  html += `<button type="button" ${st.page <= 1 ? 'disabled' : ''} onclick="loadTaxPage(${st.page - 1})" class="${btnCls(false, st.page <= 1)}">Anterior</button>`;

  const startPage = Math.max(1, st.page - 2);
  const endPage = Math.min(st.totalPages, st.page + 2);
  if (startPage > 1) {
    html += `<button type="button" onclick="loadTaxPage(1)" class="${btnCls(false, false)}">1</button>`;
    if (startPage > 2) html += `<span class="px-1 text-gray-400">...</span>`;
  }
  for (let p = startPage; p <= endPage; p++) {
    html += `<button type="button" onclick="loadTaxPage(${p})" class="${btnCls(p === st.page, false)}">${p}</button>`;
  }
  if (endPage < st.totalPages) {
    if (endPage < st.totalPages - 1) html += `<span class="px-1 text-gray-400">...</span>`;
    html += `<button type="button" onclick="loadTaxPage(${st.totalPages})" class="${btnCls(false, false)}">${st.totalPages}</button>`;
  }

  html += `<button type="button" ${st.page >= st.totalPages ? 'disabled' : ''} onclick="loadTaxPage(${st.page + 1})" class="${btnCls(false, st.page >= st.totalPages)}">Próxima</button>`;
  html += `<button type="button" ${st.page >= st.totalPages ? 'disabled' : ''} onclick="loadTaxPage(${st.totalPages})" class="${btnCls(false, st.page >= st.totalPages)}" title="Última Página">&raquo;</button>`;
  ctrlEls.forEach(el => { el.innerHTML = html; });
}

async function loadTaxPage(page = 1) {
  const search = (document.getElementById('taxFilterSearch')?.value || '').trim();
  const school = (document.getElementById('taxFilterSchool')?.value || '').trim();
  const tipoDoc = (document.getElementById('taxFilterDocType')?.value || '').trim();
  const inspStatus = (document.getElementById('taxFilterInspStatus')?.value || '').trim();
  const taxStatus = (document.getElementById('taxFilterTaxStatus')?.value || '').trim();

  const params = new URLSearchParams({
    page: String(Math.max(1, page)),
    limit: '100',
    search,
    school,
    tipoDoc,
    inspStatus,
    taxStatus
  });

  const tbody = document.getElementById('taxDocsTbody');
  if (tbody) tbody.style.opacity = '0.55';

  try {
    const res = await fetch(`api/taxacao-docs/paginated?${params.toString()}`);
    if (!res.ok) throw new Error('Falha ao carregar registros');
    const data = await res.json();
    window.ALL_TAX_DOCS = data.docs || [];
    window.TAX_PAGINATION_STATE = {
      page: data.page || 1,
      perPage: data.perPage || 100,
      total: data.total || 0,
      totalPages: data.totalPages || 1
    };
    renderTaxTableRows(window.ALL_TAX_DOCS);
    renderTaxPagination();
    const tableScroll = document.querySelector('#taxDocsTable')?.parentElement;
    if (tableScroll) tableScroll.scrollTop = 0;
  } catch (err) {
    console.error(err);
    await showAppAlert('Erro ao carregar página de registros da taxação.', 'Erro de Conexão', 'error');
  } finally {
    if (tbody) tbody.style.opacity = '1';
  }
}

document.addEventListener('DOMContentLoaded', function() {
  renderTaxPagination();
});

function maskMaspInput(input) {
  let v = input.value.replace(/\D/g, '').slice(0, 8);
  if (v.length > 7) {
    v = v.replace(/^(\d{1})(\d{3})(\d{3})(\d{1})/, '$1.$2.$3-$4');
  } else if (v.length > 6) {
    v = v.replace(/^(\d{3})(\d{3})(\d{1})/, '$1.$2-$3');
  } else if (v.length > 3) {
    v = v.replace(/^(\d{3})(\d+)/, '$1.$2');
  }
  input.value = v;
}

function isEscalaFeriasDoc(tipo) {
  if (!tipo) return false;
  const s = tipo.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  return s.includes('escala') && s.includes('ferias');
}

function toggleProtocolServidorFields(tipo) {
  const isEscala = isEscalaFeriasDoc(tipo);
  const wrapper = document.getElementById('proto_servidor_wrapper');
  const info = document.getElementById('proto_escala_info');
  const inputServidor = document.getElementById('proto_servidor');
  const inputMasp = document.getElementById('proto_masp');
  const selectAdm = document.getElementById('proto_adm');

  if (isEscala) {
    if (wrapper) wrapper.classList.add('hidden');
    if (info) info.classList.remove('hidden');
    if (inputServidor) {
      inputServidor.required = false;
      inputServidor.value = '';
    }
    if (inputMasp) {
      inputMasp.required = false;
      inputMasp.value = '';
    }
    if (selectAdm) {
      selectAdm.value = '';
    }
  } else {
    if (wrapper) wrapper.classList.remove('hidden');
    if (info) info.classList.add('hidden');
    if (inputServidor) inputServidor.required = true;
    if (inputMasp) inputMasp.required = true;
    if (selectAdm && !selectAdm.value) selectAdm.value = '01';
  }
}

function openProtocolModal() {
  if (window.IS_TAXACAO_ENVIO_BLOQUEADO && window.CURRENT_USER_ROLE !== 'Administrador') {
    if (typeof showAppAlert === 'function') {
      showAppAlert(
        'O envio e protocolo de novos documentos para a taxação encontra-se temporariamente suspenso pela administração em virtude do encerramento do prazo do período.',
        'Envio de Documentos Suspenso',
        'warning'
      );
    } else {
      alert('O envio e protocolo de novos documentos para a taxação está suspenso.');
    }
    return;
  }
  document.getElementById('modalProtocol').classList.remove('hidden');
  const tipoSelect = document.getElementById('proto_tipo');
  if (tipoSelect) {
    toggleProtocolServidorFields(tipoSelect.value);
  }
}

function closeProtocolModal() {
  document.getElementById('modalProtocol').classList.add('hidden');
}

function validateProtocolFile(input) {
  if (!input.files || input.files.length === 0) return true;
  const file = input.files[0];

  const isPdf = file.name.toLowerCase().endsWith('.pdf') || file.type === 'application/pdf';
  if (!isPdf) {
    showAppAlert('O tipo de arquivo selecionado não é válido. O envio deve ser obrigatoriamente um arquivo PDF.', 'Formato Inválido', 'warning');
    input.value = '';
    return false;
  }

  const maxBytes = 8 * 1024 * 1024; // 8MB
  if (file.size > maxBytes) {
    const sizeMb = (file.size / (1024 * 1024)).toFixed(2);
    showAppAlert(`O arquivo selecionado possui ${sizeMb} MB e excede o limite máximo permitido de 8 MB.`, 'Tamanho Excedido', 'warning');
    input.value = '';
    return false;
  }

  return true;
}

async function submitProtocol(e) {
  e.preventDefault();
  const fileInput = document.getElementById('proto_file');
  if (!fileInput.files || fileInput.files.length === 0) {
    await showAppAlert('Por favor, selecione o arquivo PDF do documento.', 'Arquivo Obrigatório', 'warning');
    return;
  }

  if (!validateProtocolFile(fileInput)) {
    return;
  }

  const tipoDoc = document.getElementById('proto_tipo').value;
  const isEscala = isEscalaFeriasDoc(tipoDoc);

  const servidor = isEscala ? '' : document.getElementById('proto_servidor').value.trim();
  const masp = isEscala ? '' : document.getElementById('proto_masp').value.trim();
  const adm = isEscala ? '' : (document.getElementById('proto_adm').value || '01');

  if (!isEscala) {
    if (!servidor) {
      await showAppAlert('Por favor, informe o nome do servidor.', 'Campo Obrigatório', 'warning');
      return;
    }
    if (!masp) {
      await showAppAlert('Por favor, informe o MASP do servidor.', 'Campo Obrigatório', 'warning');
      return;
    }
  }

  const schoolSelect = document.getElementById('proto_school');
  const selectedOption = schoolSelect.options[schoolSelect.selectedIndex];
  const schoolName = selectedOption.getAttribute('data-name') || selectedOption.value;
  let schoolCode = selectedOption.getAttribute('data-code') || '';
  if (!schoolCode && selectedOption.value) {
    const parts = selectedOption.value.split(' - ');
    schoolCode = parts[0].trim();
  }

  const token = window.getAuthToken ? window.getAuthToken() : (window.CURRENT_SESSION_TOKEN || sessionStorage.getItem('sisap_token') || '');
  const headers = {};
  if (token) headers['Authorization'] = 'Bearer ' + token;

  const formData = new FormData();
  formData.append('file', fileInput.files[0]);
  formData.append('escola', schoolName);
  formData.append('schoolName', schoolName);
  formData.append('schoolCode', schoolCode);
  formData.append('tipoDoc', tipoDoc);
  formData.append('servidor', servidor);
  formData.append('masp', masp);
  formData.append('adm', adm);
  formData.append('coluna8', document.getElementById('proto_obs').value);

  const btn = document.getElementById('btnSubmitProtocol');
  btn.disabled = true;
  btn.innerText = 'Enviando...';

  try {
    const res = await fetch('api/taxacao-docs', {
      method: 'POST',
      headers: headers,
      body: formData
    });
    const data = await res.json();
    if (data.ok || data.id) {
      closeProtocolModal();
      await showAppAlert('Documento protocolado com sucesso na taxação!', 'Protocolo Concluído', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao protocolar documento.', 'Erro', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao protocolar documento.', 'Erro de Conexão', 'error');
  } finally {
    btn.disabled = false;
    btn.innerText = 'Protocolar Documento';
  }
}

function openEditTaxDocModal(doc) {
  if (!doc) return;
  const taxStatus = (doc.taxacaoStatus || '').trim();
  if (taxStatus === 'Taxado' && window.CURRENT_USER_ROLE !== 'Administrador') {
    if (typeof showAppAlert === 'function') {
      showAppAlert('Este documento já foi marcado como "Taxado" pelo taxador e não pode mais ser editado.', 'Acesso Bloqueado', 'warning');
    } else {
      alert('Este documento já foi marcado como "Taxado" e não pode mais ser editado.');
    }
    return;
  }

  document.getElementById('edit_proto_id').value = doc.rawId || doc.id || '';

  // Seleciona a Escola
  const schoolSelect = document.getElementById('edit_proto_school');
  const targetCode = String(doc.schoolCode || '').trim();
  let found = false;
  if (schoolSelect) {
    for (let i = 0; i < schoolSelect.options.length; i++) {
      const opt = schoolSelect.options[i];
      const code = opt.getAttribute('data-code') || '';
      if (code && targetCode && code === targetCode) {
        schoolSelect.selectedIndex = i;
        found = true;
        break;
      }
    }
    if (!found && doc.escola) {
      for (let i = 0; i < schoolSelect.options.length; i++) {
        if (schoolSelect.options[i].value.includes(doc.escola)) {
          schoolSelect.selectedIndex = i;
          found = true;
          break;
        }
      }
    }
    if (!found) {
      const docSchoolName = doc.escola || doc.schoolName || '';
      const optText = targetCode ? `${targetCode} - ${docSchoolName}` : docSchoolName;
      if (optText) {
        const opt = document.createElement('option');
        opt.value = optText;
        opt.setAttribute('data-code', targetCode);
        opt.setAttribute('data-name', docSchoolName);
        opt.textContent = optText;
        schoolSelect.appendChild(opt);
        schoolSelect.selectedIndex = schoolSelect.options.length - 1;
      }
    }
  }

  // Tipo de Documento
  const tipoSelect = document.getElementById('edit_proto_tipo');
  tipoSelect.value = doc.tipoDoc || 'Outros';
  toggleEditProtocolServidorFields(doc.tipoDoc || 'Outros');

  // Servidor, Masp, Adm, Obs
  document.getElementById('edit_proto_servidor').value = doc.servidor || '';
  document.getElementById('edit_proto_masp').value = doc.masp || '';
  document.getElementById('edit_proto_adm').value = doc.adm || '01';
  document.getElementById('edit_proto_obs').value = doc.coluna8 || '';

  // Arquivo atual
  document.getElementById('edit_proto_cur_file').innerText = doc.fileName || 'Arquivo atual';
  const fileInput = document.getElementById('edit_proto_file');
  if (fileInput) fileInput.value = '';

  document.getElementById('modalEditProtocol').classList.remove('hidden');
}

function closeEditProtocolModal() {
  const modal = document.getElementById('modalEditProtocol');
  if (modal) modal.classList.add('hidden');
}

function toggleEditProtocolServidorFields(tipo) {
  const isEscala = isEscalaFeriasDoc(tipo);
  const wrapper = document.getElementById('edit_proto_servidor_wrapper');
  const info = document.getElementById('edit_proto_escala_info');
  const inputServidor = document.getElementById('edit_proto_servidor');
  const inputMasp = document.getElementById('edit_proto_masp');
  const selectAdm = document.getElementById('edit_proto_adm');

  if (isEscala) {
    if (wrapper) wrapper.classList.add('hidden');
    if (info) info.classList.remove('hidden');
    if (inputServidor) {
      inputServidor.required = false;
      inputServidor.value = '';
    }
    if (inputMasp) {
      inputMasp.required = false;
      inputMasp.value = '';
    }
    if (selectAdm) {
      selectAdm.value = '';
    }
  } else {
    if (wrapper) wrapper.classList.remove('hidden');
    if (info) info.classList.add('hidden');
    if (inputServidor) inputServidor.required = true;
    if (inputMasp) inputMasp.required = true;
  }
}

async function submitEditProtocol(e) {
  e.preventDefault();
  const docId = document.getElementById('edit_proto_id').value;
  if (!docId) return;

  const tipoDoc = document.getElementById('edit_proto_tipo').value;
  const isEscala = isEscalaFeriasDoc(tipoDoc);

  const servidor = isEscala ? '' : document.getElementById('edit_proto_servidor').value.trim();
  const masp = isEscala ? '' : document.getElementById('edit_proto_masp').value.trim();
  const adm = isEscala ? '' : (document.getElementById('edit_proto_adm').value || '01');

  if (!isEscala) {
    if (!servidor) {
      await showAppAlert('Por favor, informe o nome do servidor.', 'Campo Obrigatório', 'warning');
      return;
    }
    if (!masp) {
      await showAppAlert('Por favor, informe o MASP do servidor.', 'Campo Obrigatório', 'warning');
      return;
    }
  }

  const fileInput = document.getElementById('edit_proto_file');
  if (fileInput && fileInput.files && fileInput.files.length > 0) {
    if (!validateProtocolFile(fileInput)) return;
  }

  const schoolSelect = document.getElementById('edit_proto_school');
  const selectedOption = (schoolSelect && schoolSelect.selectedIndex >= 0) ? schoolSelect.options[schoolSelect.selectedIndex] : null;
  const schoolName = selectedOption ? (selectedOption.getAttribute('data-name') || selectedOption.value) : '';
  let schoolCode = selectedOption ? (selectedOption.getAttribute('data-code') || '') : '';
  if (!schoolCode && selectedOption && selectedOption.value) {
    const parts = selectedOption.value.split(' - ');
    schoolCode = parts[0].trim();
  }

  if (!schoolName && !schoolCode) {
    await showAppAlert('Por favor, selecione a escola correspondente ao documento.', 'Campo Obrigatório', 'warning');
    return;
  }

  const token = window.getAuthToken ? window.getAuthToken() : (window.CURRENT_SESSION_TOKEN || sessionStorage.getItem('sisap_token') || '');
  const headers = {};
  if (token) headers['Authorization'] = 'Bearer ' + token;

  const formData = new FormData();
  if (fileInput && fileInput.files && fileInput.files.length > 0) {
    formData.append('file', fileInput.files[0]);
  }
  formData.append('escola', schoolName);
  formData.append('schoolName', schoolName);
  formData.append('schoolCode', schoolCode);
  formData.append('tipoDoc', tipoDoc);
  formData.append('servidor', servidor);
  formData.append('masp', masp);
  formData.append('adm', adm);
  formData.append('coluna8', document.getElementById('edit_proto_obs').value);

  const btn = document.getElementById('btnSubmitEditProtocol');
  btn.disabled = true;
  btn.innerText = 'Salvando...';

  try {
    const res = await fetch(`api/taxacao-docs/${encodeURIComponent(docId)}/edit`, {
      method: 'POST',
      headers: headers,
      body: formData
    });
    const resText = await res.text();
    let data;
    try {
      data = JSON.parse(resText);
    } catch (parseErr) {
      console.error('Resposta da API:', resText);
      await showAppAlert('Erro na resposta do servidor: ' + resText.replace(/<[^>]*>?/gm, '').trim().substring(0, 150), 'Erro no Servidor', 'error');
      return;
    }

    if (res.ok && (data.ok || data.id || data.success)) {
      closeEditProtocolModal();
      await showAppAlert('Registro retificado com sucesso! As alterações foram registradas no campo de observações.', 'Edição Concluída', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao salvar alterações no documento.', 'Não foi possível alterar', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao salvar alterações: ' + (err.message || ''), 'Erro de Conexão', 'error');
  } finally {
    btn.disabled = false;
    btn.innerText = 'Salvar Alterações';
  }
}

window.openEditTaxDocModal = openEditTaxDocModal;
window.closeEditProtocolModal = closeEditProtocolModal;
window.toggleEditProtocolServidorFields = toggleEditProtocolServidorFields;
window.submitEditProtocol = submitEditProtocol;

async function deleteTaxDoc(rawId) {
  const confirmed = await showAppConfirm(
    'Deseja realmente excluir este documento do protocolo oficial de taxação?',
    'Excluir Protocolo',
    'danger',
    'Sim, Excluir',
    'Cancelar'
  );
  if (!confirmed) return;

  try {
    const res = await fetch(`api/taxacao-docs/${rawId}`, {
      method: 'DELETE'
    });
    const data = await res.json();
    if (data.ok || data.success) {
      await showAppAlert('Documento excluído com sucesso do protocolo.', 'Excluído', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao excluir documento.', 'Erro', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao excluir documento.', 'Erro de Conexão', 'error');
  }
}

/* ------------------------------------------------------------------------- */
/* Limpeza Geral do Módulo de Taxação com Confirmação Tripla (Administrador) */
/* ------------------------------------------------------------------------- */
window.startTaxacaoPurgeConfirmation = async function() {
  // 1ª Confirmação: Alerta de Risco e Verificação Prévia de Backup
  const step1 = await showAppConfirm(
    'ATENÇÃO ADMINISTRADOR:\n\nEsta função excluirá TODOS os registros da tabela de taxação e apagará PERMANENTEMENTE todos os arquivos PDF de protocolos do servidor.\n\nEsta ação foi desenvolvida para ser utilizada estritamente APÓS a realização e conferência do Backup da Taxação.\n\nVocê já baixou e conferiu o arquivo de backup e deseja prosseguir para a próxima confirmação?',
    '1ª Confirmação: Exclusão Total da Taxação (1/3)',
    'warning',
    'Prosseguir (1/3)',
    'Cancelar'
  );
  if (!step1) return;

  // 2ª Confirmação: Aviso Crítico de Ação Irreversível
  const step2 = await showAppConfirm(
    'AVISO CRÍTICO DE SEGURANÇA:\n\nEsta ação é 100% IRREVERSÍVEL. Todos os documentos de todas as escolas, assinaturas e históricos de análise da Inspeção Escolar e Taxação serão apagados definitivamente do disco.\n\nTem certeza absoluta de que deseja continuar para a etapa final de digitação?',
    '2ª Confirmação: Ação Irreversível (2/3)',
    'danger',
    'Sim, tenho certeza absoluta (2/3)',
    'Cancelar'
  );
  if (!step2) return;

  // 3ª Confirmação: Modal com Digitação Obrigatória de Segurança
  openPurgeTaxacaoModal();
};

window.openPurgeTaxacaoModal = function() {
  const modal = document.getElementById('modalPurgeTaxacao');
  const card = document.getElementById('modalPurgeTaxacaoCard');
  const input = document.getElementById('purgeTaxacaoInput');
  const btn = document.getElementById('btnConfirmPurgeTaxacao');
  if (!modal || !card) return;

  if (input) {
    input.value = '';
  }
  if (btn) {
    btn.disabled = true;
    btn.className = 'px-5 py-2.5 bg-gray-300 text-gray-400 cursor-not-allowed rounded-xl font-bold text-xs transition flex items-center gap-2 shadow-xs';
  }

  modal.classList.remove('hidden');
  requestAnimationFrame(() => {
    card.classList.remove('scale-95', 'opacity-0');
    card.classList.add('scale-100', 'opacity-100');
    if (input) input.focus();
  });
};

window.closePurgeTaxacaoModal = function() {
  const modal = document.getElementById('modalPurgeTaxacao');
  const card = document.getElementById('modalPurgeTaxacaoCard');
  if (!modal || !card) return;

  card.classList.remove('scale-100', 'opacity-100');
  card.classList.add('scale-95', 'opacity-0');
  setTimeout(() => {
    modal.classList.add('hidden');
  }, 150);
};

window.checkPurgeInputMatch = function(val) {
  const btn = document.getElementById('btnConfirmPurgeTaxacao');
  if (!btn) return;

  const normalized = (val || '').trim().toUpperCase();
  if (normalized === 'EXCLUIR TAXACAO') {
    btn.disabled = false;
    btn.className = 'px-5 py-2.5 bg-red-600 hover:bg-red-700 text-white cursor-pointer rounded-xl font-bold text-xs transition flex items-center gap-2 shadow-md active:scale-[0.98]';
  } else {
    btn.disabled = true;
    btn.className = 'px-5 py-2.5 bg-gray-300 text-gray-400 cursor-not-allowed rounded-xl font-bold text-xs transition flex items-center gap-2 shadow-xs';
  }
};

window.executeTaxacaoPurge = async function() {
  const input = document.getElementById('purgeTaxacaoInput');
  const btn = document.getElementById('btnConfirmPurgeTaxacao');
  const confirmText = (input ? input.value : '').trim().toUpperCase();

  if (confirmText !== 'EXCLUIR TAXACAO') {
    await showAppAlert('A frase de confirmação digitada não confere. Operação cancelada.', 'Atenção', 'warning');
    return;
  }

  if (btn) {
    btn.disabled = true;
    btn.innerHTML = '<span class="inline-block animate-spin mr-1">⏳</span> Excluindo registros e arquivos...';
  }

  try {
    const token = window.getAuthToken ? window.getAuthToken() : (window.CURRENT_SESSION_TOKEN || sessionStorage.getItem('sisap_token') || '');
    const headers = { 'Content-Type': 'application/json' };
    if (token) headers['Authorization'] = 'Bearer ' + token;

    const res = await fetch('api/admin/taxacao/purge', {
      method: 'POST',
      headers: headers,
      body: JSON.stringify({ confirmText: 'EXCLUIR TAXACAO' })
    });

    const data = await res.json();
    closePurgeTaxacaoModal();

    if (res.ok && (data.ok || data.success)) {
      await showAppAlert(
        data.message || 'Todos os registros e arquivos da taxação foram excluídos com sucesso.',
        'Limpeza Concluída',
        'success'
      );
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao realizar a limpeza da taxação.', 'Erro', 'error');
      if (btn) {
        btn.disabled = false;
        btn.innerHTML = 'Excluir Tudo Definitivamente';
      }
    }
  } catch (err) {
    console.error(err);
    closePurgeTaxacaoModal();
    await showAppAlert('Erro de conexão ao executar a exclusão da taxação.', 'Erro de Conexão', 'error');
  }
};

/* ------------------------------------------------------------------------- */
/* Suspensão / Liberação do Envio de Documentos na Taxação (Administrador)   */
/* ------------------------------------------------------------------------- */
window.toggleTaxacaoEnvio = async function(bloquear) {
  const titulo = bloquear ? 'Suspender Envio de Novos Documentos' : 'Liberar Envio de Novos Documentos';
  const msg = bloquear 
    ? 'Deseja realmente SUSPENDER o envio e protocolo de novos documentos para a taxação?\n\nAs escolas não poderão protocolar novos arquivos em virtude do prazo limite. As análises pela Inspeção Escolar, taxação e aposição de carimbos em documentos já cadastrados continuarão funcionando normalmente.' 
    : 'Deseja realmente LIBERAR o envio e protocolo de novos documentos na taxação para todas as escolas?';
  const confirmText = bloquear ? 'Sim, Suspender Envio' : 'Sim, Liberar Envio';
  const type = bloquear ? 'warning' : 'question';

  let confirmed = false;
  if (typeof showAppConfirm === 'function') {
    confirmed = await showAppConfirm(msg, titulo, type, confirmText);
  } else {
    confirmed = confirm(msg);
  }
  if (!confirmed) return;

  try {
    const res = await fetch('api/admin/taxacao/toggle-envio', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ bloqueado: bloquear })
    });
    const data = await res.json();
    if (res.ok && data.ok) {
      if (typeof showAppAlert === 'function') {
        await showAppAlert(data.message || 'Status de envio atualizado com sucesso!', 'Taxação', 'success');
      } else {
        alert(data.message || 'Status atualizado com sucesso!');
      }
      window.location.reload();
    } else {
      if (typeof showAppAlert === 'function') {
        await showAppAlert(data.error || 'Erro ao alterar status de envio.', 'Erro', 'error');
      } else {
        alert(data.error || 'Erro ao alterar status de envio.');
      }
    }
  } catch (err) {
    if (typeof showAppAlert === 'function') {
      await showAppAlert('Erro de conexão ao alterar status de envio.', 'Erro de Conexão', 'error');
    } else {
      alert('Erro de conexão ao alterar status de envio.');
    }
  }
};

// Abertura automática ao clicar em uma notificação com redirecionamento
document.addEventListener('DOMContentLoaded', () => {
  const urlParams = new URLSearchParams(window.location.search);
  const targetDocId = urlParams.get('docId');
  const targetTab = urlParams.get('tab') || 'observacoes';
  if (targetDocId) {
    setTimeout(() => {
      openPdfViewer(targetDocId, targetTab);
    }, 300);
  }
  initTableColumnResizing();
});

/* ------------------------------------------------------------------------- */
/* Redimensionamento e Persistência de Largura de Colunas (Administrador)   */
/* ------------------------------------------------------------------------- */
const IS_ADMIN_USER = <?= json_encode($userRole === 'Administrador') ?>;
const DEFAULT_TAX_COL_WIDTHS = <?= json_encode($defaultTaxColWidths, JSON_UNESCAPED_UNICODE) ?>;

function initTableColumnResizing() {
  if (!IS_ADMIN_USER) return;
  const table = document.getElementById('taxDocsTable');
  if (!table) return;

  const resizers = table.querySelectorAll('.col-resizer');
  resizers.forEach(resizer => {
    let startX = 0;
    let startWidth = 0;
    let currentTh = null;
    let colId = null;
    let colElem = null;

    const onMouseMove = (e) => {
      const deltaX = e.clientX - startX;
      const newWidth = Math.max(15, Math.round(startWidth + deltaX));
      currentTh.style.width = newWidth + 'px';
      if (colElem) {
        colElem.style.width = newWidth + 'px';
      }
      let totalW = 0;
      table.querySelectorAll('th[data-col]').forEach(th => {
        totalW += parseFloat(th.style.width) || th.getBoundingClientRect().width;
      });
      if (totalW > 0) {
        table.style.width = Math.round(totalW) + 'px';
      }
    };

    const onMouseUp = async (e) => {
      document.removeEventListener('mousemove', onMouseMove);
      document.removeEventListener('mouseup', onMouseUp);
      document.body.classList.remove('select-none');
      if (resizer) resizer.classList.remove('resizing');

      // Coleta todas as larguras atuais das colunas
      const widths = {};
      let totalW = 0;
      table.querySelectorAll('th[data-col]').forEach(th => {
        const id = th.getAttribute('data-col');
        if (id) {
          const w = Math.round(parseFloat(th.style.width) || th.getBoundingClientRect().width);
          widths[id] = w;
          totalW += w;
        }
      });
      if (totalW > 0) {
        table.style.width = totalW + 'px';
      }

      await saveTableColWidths(widths);
    };

    resizer.addEventListener('mousedown', (e) => {
      e.preventDefault();
      e.stopPropagation();
      startX = e.clientX;
      currentTh = resizer.parentElement;
      colId = currentTh.getAttribute('data-col');
      colElem = document.getElementById(colId);
      startWidth = currentTh.getBoundingClientRect().width;
      resizer.classList.add('resizing');
      document.body.classList.add('select-none');

      document.addEventListener('mousemove', onMouseMove);
      document.addEventListener('mouseup', onMouseUp);
    });
  });
}

function showTableToast(msg, type = 'success') {
  let toast = document.getElementById('tableToastNotification');
  if (!toast) {
    toast = document.createElement('div');
    toast.id = 'tableToastNotification';
    document.body.appendChild(toast);
  }
  
  let bgClass = 'bg-emerald-600 text-white';
  let symbol = '✓ ';
  if (type === 'error') {
    bgClass = 'bg-rose-600 text-white';
    symbol = '✕ ';
  } else if (type === 'info') {
    bgClass = 'bg-blue-600 text-white';
    symbol = 'ℹ ';
  }

  toast.className = `fixed bottom-5 right-5 z-50 flex items-center gap-2 px-4 py-2.5 rounded-2xl shadow-xl text-xs font-bold transition-all duration-300 ${bgClass}`;
  toast.innerHTML = symbol + msg;

  clearTimeout(toast._timer);
  toast._timer = setTimeout(() => {
    toast.className = 'hidden';
  }, 2500);
}

async function saveTableColWidths(widths) {
  try {
    showTableToast('Salvando larguras...', 'info');
    const token = window.getAuthToken ? window.getAuthToken() : (window.CURRENT_SESSION_TOKEN || sessionStorage.getItem('sisap_token') || '');
    const headers = { 'Content-Type': 'application/json' };
    if (token) headers['Authorization'] = 'Bearer ' + token;

    const res = await fetch('api/docs/settings/global', {
      method: 'PUT',
      headers: headers,
      body: JSON.stringify({ data: { taxacaoColWidths: widths }, merge: true })
    });
    const data = await res.json();
    if (data.ok || data.success || data.id) {
      showTableToast('Larguras salvas com sucesso para todos os usuários!', 'success');
    } else {
      showTableToast(data.error || 'Erro ao salvar larguras.', 'error');
    }
  } catch (err) {
    console.error('Erro ao salvar larguras:', err);
    showTableToast('Erro de conexão ao salvar larguras.', 'error');
  }
}

async function resetTableColWidths() {
  const confirmed = await showAppConfirm(
    'Deseja restaurar as larguras padrão para todas as colunas da planilha?',
    'Restaurar Larguras',
    'warning',
    'Sim, Restaurar',
    'Cancelar'
  );
  if (!confirmed) return;
  await saveTableColWidths(DEFAULT_TAX_COL_WIDTHS);
  setTimeout(() => window.location.reload(), 400);
}

/* ------------------------------------------------------------------------- */
/* Configuração e Persistência de Tipografia por Coluna (Administrador)      */
/* ------------------------------------------------------------------------- */
const TAX_FONT_FAMILIES = {
  sans: 'ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif',
  inter: 'Inter, system-ui, -apple-system, sans-serif',
  segoe: '"Segoe UI", Tahoma, Geneva, Verdana, sans-serif',
  roboto: 'Roboto, system-ui, sans-serif',
  mono: 'ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace',
  serif: 'ui-serif, Georgia, Cambria, "Times New Roman", Times, serif'
};

let CURRENT_TAX_COL_FONTS = <?= json_encode($taxColFonts, JSON_UNESCAPED_UNICODE) ?>;
const DEFAULT_TAX_COL_FONTS = <?= json_encode($defaultTaxColFonts, JSON_UNESCAPED_UNICODE) ?>;
let activeColFontTarget = null;

function applyDynamicColStyles() {
  let styleEl = document.getElementById('dynamicTaxColFontsStyle');
  if (!styleEl) {
    styleEl = document.createElement('style');
    styleEl.id = 'dynamicTaxColFontsStyle';
    document.head.appendChild(styleEl);
  }
  let css = '';
  for (const [colKey, cfg] of Object.entries(CURRENT_TAX_COL_FONTS)) {
    const famCss = TAX_FONT_FAMILIES[cfg.family] || TAX_FONT_FAMILIES.sans;
    const size = cfg.size || '12px';
    css += `
      #taxDocsTable tbody td[data-col="${colKey}"],
      #taxDocsTable tbody td[data-col="${colKey}"] * {
        font-family: ${famCss} !important;
        font-size: ${size} !important;
      }
    `;
  }
  styleEl.innerHTML = css;
}

function openColFontMenu(e, colId, colTitle) {
  e.preventDefault();
  e.stopPropagation();
  activeColFontTarget = colId;

  const dropdown = document.getElementById('colFontDropdown');
  if (!dropdown) return;

  document.getElementById('colFontMenuTitle').textContent = colTitle;
  
  const currentCfg = CURRENT_TAX_COL_FONTS[colId] || { family: 'sans', size: '12px' };
  const famSelect = document.getElementById('colFontFamilySelect');
  const sizeSelect = document.getElementById('colFontSizeSelect');
  
  famSelect.value = currentCfg.family || 'sans';
  sizeSelect.value = currentCfg.size || '12px';

  updateColFontPreview();

  const rect = e.currentTarget.getBoundingClientRect();
  dropdown.classList.remove('hidden');

  let left = rect.left;
  let top = rect.bottom + 6;

  if (left + 260 > window.innerWidth) {
    left = window.innerWidth - 270;
  }
  if (left < 10) left = 10;

  dropdown.style.left = left + 'px';
  dropdown.style.top = top + 'px';
}

function closeColFontMenu() {
  const dropdown = document.getElementById('colFontDropdown');
  if (dropdown) dropdown.classList.add('hidden');
  activeColFontTarget = null;
}

function updateColFontPreview() {
  const fam = document.getElementById('colFontFamilySelect').value;
  const size = document.getElementById('colFontSizeSelect').value;
  const preview = document.getElementById('colFontPreviewSample');
  if (preview) {
    preview.style.fontFamily = TAX_FONT_FAMILIES[fam] || TAX_FONT_FAMILIES.sans;
    preview.style.fontSize = size;
  }
}

async function applyColFont() {
  if (!activeColFontTarget) return;
  const fam = document.getElementById('colFontFamilySelect').value;
  const size = document.getElementById('colFontSizeSelect').value;

  CURRENT_TAX_COL_FONTS[activeColFontTarget] = { family: fam, size: size };
  applyDynamicColStyles();
  closeColFontMenu();

  await saveTableColFonts(CURRENT_TAX_COL_FONTS);
}

async function resetSingleColFont() {
  if (!activeColFontTarget) return;
  const defaultCfg = DEFAULT_TAX_COL_FONTS[activeColFontTarget] || { family: 'sans', size: '12px' };
  CURRENT_TAX_COL_FONTS[activeColFontTarget] = { ...defaultCfg };
  applyDynamicColStyles();
  closeColFontMenu();

  await saveTableColFonts(CURRENT_TAX_COL_FONTS);
}

async function resetAllTableColFonts() {
  const confirmed = await showAppConfirm(
    'Deseja restaurar as fontes e tamanhos padrão (12px sans-serif) para todas as colunas?',
    'Restaurar Fontes',
    'warning',
    'Sim, Restaurar',
    'Cancelar'
  );
  if (!confirmed) return;
  CURRENT_TAX_COL_FONTS = JSON.parse(JSON.stringify(DEFAULT_TAX_COL_FONTS));
  applyDynamicColStyles();
  await saveTableColFonts(CURRENT_TAX_COL_FONTS);
}

async function saveTableColFonts(fonts) {
  try {
    showTableToast('Salvando fontes da tabela...', 'info');
    const token = window.getAuthToken ? window.getAuthToken() : (window.CURRENT_SESSION_TOKEN || sessionStorage.getItem('sisap_token') || '');
    const headers = { 'Content-Type': 'application/json' };
    if (token) headers['Authorization'] = 'Bearer ' + token;

    const res = await fetch('api/docs/settings/global', {
      method: 'PUT',
      headers: headers,
      body: JSON.stringify({ data: { taxacaoColFonts: fonts }, merge: true })
    });
    const data = await res.json();
    if (data.ok || data.success || data.id) {
      showTableToast('Fontes das colunas salvas com sucesso!', 'success');
    } else {
      showTableToast(data.error || 'Erro ao salvar fontes.', 'error');
    }
  } catch (err) {
    console.error('Erro ao salvar fontes:', err);
    showTableToast('Erro de conexão ao salvar fontes.', 'error');
  }
}

// Fechar menu ao clicar fora
document.addEventListener('click', (e) => {
  const dropdown = document.getElementById('colFontDropdown');
  if (dropdown && !dropdown.classList.contains('hidden')) {
    if (!dropdown.contains(e.target) && !e.target.closest('.col-title-btn')) {
      closeColFontMenu();
    }
  }
});
</script>

<!-- Popover de Configuração de Fonte da Coluna (Administrador) -->
<div id="colFontDropdown" class="hidden fixed z-50 bg-white border border-gray-200 rounded-2xl shadow-2xl p-3.5 w-64 text-xs font-sans select-none">
  <div class="flex items-center justify-between pb-2 mb-2.5 border-b border-gray-150">
    <div class="flex items-center gap-1.5 font-bold text-gray-800">
      <span class="text-[11px] bg-blue-100 text-blue-700 px-1.5 py-0.5 rounded font-black">Aa</span>
      <span id="colFontMenuTitle" class="truncate font-black">Fonte da Coluna</span>
    </div>
    <button type="button" onclick="closeColFontMenu()" class="text-gray-400 hover:text-gray-700 p-0.5 rounded-lg text-sm font-bold leading-none cursor-pointer">✕</button>
  </div>

  <div class="space-y-3">
    <div>
      <label class="block font-bold text-gray-600 mb-1 text-[11px]">Tipo da Fonte</label>
      <select id="colFontFamilySelect" onchange="updateColFontPreview()" class="w-full bg-gray-50 border border-gray-200 rounded-xl px-2.5 py-1.5 text-xs font-medium focus:ring-2 focus:ring-blue-500 cursor-pointer">
        <option value="sans">Sans-serif (Padrão Sistema)</option>
        <option value="inter">Inter / Arial</option>
        <option value="segoe">Segoe UI</option>
        <option value="roboto">Roboto</option>
        <option value="mono">Monoespaçada (Consolas / Código)</option>
        <option value="serif">Serifada (Times / Georgia)</option>
      </select>
    </div>

    <div>
      <label class="block font-bold text-gray-600 mb-1 text-[11px]">Tamanho da Fonte</label>
      <select id="colFontSizeSelect" onchange="updateColFontPreview()" class="w-full bg-gray-50 border border-gray-200 rounded-xl px-2.5 py-1.5 text-xs font-medium focus:ring-2 focus:ring-blue-500 cursor-pointer">
        <option value="9px">9px (Muito Pequeno)</option>
        <option value="10px">10px (Pequeno)</option>
        <option value="11px">11px</option>
        <option value="12px">12px (Padrão)</option>
        <option value="13px">13px</option>
        <option value="14px">14px (Médio)</option>
        <option value="15px">15px</option>
        <option value="16px">16px (Grande)</option>
      </select>
    </div>

    <!-- Pré-visualização -->
    <div>
      <label class="block font-bold text-gray-400 mb-1 text-[10px] uppercase">Prévia</label>
      <div id="colFontPreviewSample" class="bg-gray-50 border border-gray-200 rounded-xl p-2 text-center text-gray-800 overflow-hidden truncate">
        Texto Exemplo 1234
      </div>
    </div>

    <div class="flex items-center justify-between gap-2 pt-2 border-t border-gray-100">
      <button type="button" onclick="resetSingleColFont()" class="text-[11px] font-bold text-gray-400 hover:text-red-600 transition cursor-pointer">
        Restaurar
      </button>
      <button type="button" onclick="applyColFont()" class="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold text-xs shadow-xs transition cursor-pointer">
        Salvar
      </button>
    </div>
  </div>
</div>

<style>
#taxDocsTable {
  box-sizing: border-box;
}
#taxDocsTable thead th,
#taxDocsTable thead th * {
  font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif !important;
  font-size: 12px !important;
  box-sizing: border-box;
}
#taxDocsTable thead th {
  position: sticky;
  top: 0;
  z-index: 20;
  background-color: #f3f4f6;
  border-bottom: 2px solid #e5e7eb;
}
#taxDocsTable td {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  max-width: 0;
  box-sizing: border-box;
}
#taxDocsTable td > div,
#taxDocsTable td > span {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  max-width: 100%;
}
#taxDocsTable select {
  height: 28px;
  line-height: normal;
  max-width: 100%;
  text-overflow: ellipsis;
}
#taxDocsTable th[data-col="col_auth_insp"],
#taxDocsTable th[data-col="col_auth_tax"],
#taxDocsTable th[data-col="col_auth_insp"] span,
#taxDocsTable th[data-col="col_auth_tax"] span {
  white-space: normal !important;
  line-height: 1.15 !important;
}
#taxDocsTable td[data-col="col_auth_insp"],
#taxDocsTable td[data-col="col_auth_tax"],
#taxDocsTable td[data-col="col_auth_insp"] span,
#taxDocsTable td[data-col="col_auth_tax"] span,
#taxDocsTable tbody td[data-col="col_auth_insp"],
#taxDocsTable tbody td[data-col="col_auth_tax"],
#taxDocsTable tbody td[data-col="col_auth_insp"] *,
#taxDocsTable tbody td[data-col="col_auth_tax"] * {
  white-space: normal !important;
  word-break: break-word !important;
  line-height: 1.25 !important;
}
.col-resizer {
  position: absolute;
  top: 0;
  right: 0;
  width: 7px;
  cursor: col-resize;
  user-select: none;
  height: 100%;
  z-index: 20;
}
.col-resizer:hover, .col-resizer.resizing {
  background-color: #2563eb;
  opacity: 0.9;
}
.btn-obs-filled svg,
.btn-obs-filled i {
  fill: currentColor;
}
</style>

<style id="dynamicTaxColFontsStyle">
<?php foreach ($taxColFonts as $colKey => $cfg): 
    $fSize = $cfg['size'] ?? '12px';
    $fFam = $cfg['family'] ?? 'sans';
    $famCss = getTaxColFontFamilyCss($fFam);
?>
#taxDocsTable tbody td[data-col="<?= $colKey ?>"],
#taxDocsTable tbody td[data-col="<?= $colKey ?>"] * {
  font-family: <?= $famCss ?> !important;
  font-size: <?= htmlspecialchars($fSize) ?> !important;
}
<?php endforeach; ?>
</style>
