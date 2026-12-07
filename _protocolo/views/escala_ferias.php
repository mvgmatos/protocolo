<?php
/**
 * SISAP - Escala de Férias Regulamentares (PHP)
 * Padrão Oficial SRE Januária, Cálculo de Períodos por Dias Úteis (Descontando Feriados),
 * Assinatura Digital Certificada, QR Code e Impressão Oficial em Formato Paisagem
 */

require_once __DIR__ . '/../includes/icons.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

$currentUser = getAuthenticatedUser();
if (!$currentUser) {
    header('Location: index.php?view=login');
    exit;
}

$allSchools = listSchools();
$userRole = $currentUser['role'] ?? 'Escola';
if ($userRole === 'Apoio SISAP') {
    header('Location: index.php?view=taxacao');
    exit;
}
$userAssignedSchools = getUserAssignedSchoolCodes($currentUser);

// Escolas disponíveis para o usuário (RBAC rigoroso: Administrador e Apoio Admin visualizam todas as escolas)
$schools = [];
if (in_array($userRole, ['Administrador', 'Apoio Admin'])) {
    $schools = $allSchools;
} else {
    foreach ($allSchools as $s) {
        if (in_array(strval($s['code']), $userAssignedSchools)) {
            $schools[] = $s;
        }
    }
}
if (empty($schools) && in_array($userRole, ['Administrador', 'Apoio Admin'])) {
    $schools = $allSchools;
}

// Validação de acesso à escola selecionada
$requestedSchool = $_GET['school'] ?? '';
if (!in_array($userRole, ['Administrador', 'Apoio Admin'])) {
    if (empty($schools)) {
        echo '<div class="p-8 text-center"><p class="text-red-500 font-bold">Você não possui escolas atribuídas para visualizar a escala de férias.</p><a href="index.php?view=home" class="mt-4 inline-block px-4 py-2 bg-blue-600 text-white rounded-xl">Voltar ao Início</a></div>';
        exit;
    }
    if ($requestedSchool && !in_array(strval($requestedSchool), $userAssignedSchools)) {
        echo '<div class="p-8 text-center"><p class="text-red-500 font-bold">Você não tem permissão para acessar a escala de férias desta escola.</p><a href="index.php?view=escala_ferias" class="mt-4 inline-block px-4 py-2 bg-blue-600 text-white rounded-xl">Voltar</a></div>';
        exit;
    }
}

// Escola e ano selecionados
$selectedCode = $requestedSchool ?: ($schools[0]['code'] ?? '205532');
$selectedAno = $_GET['ano'] ?? '2027';

$school = getSchool($selectedCode) ?? $schools[0];
$config = getEscalaConfig($selectedCode, $selectedAno);
$servidores = listEscalaServidores($selectedCode, $selectedAno);
$holidaysList = getNationalHolidays($selectedAno);

$anosList = ['2026', '2027', '2028', '2029'];
if (!in_array($selectedAno, $anosList)) {
    $anosList[] = $selectedAno;
    sort($anosList);
}

$isDiretorOrAdmin = in_array($userRole, ['Diretor', 'Administrador']);
$isSigned = !empty($config['signature']);
$sig = $config['signature'] ?? null;

// Permissões de escrita: apenas Escola, Diretor e Administrador podem inserir e alterar registros na escala de férias
// (exceção: Taxador quando a escola atribuída for ESCOLA TESTE 1).
$isEscolaTeste1 = isTestSchool($school, $selectedCode);
$canManageEscala = in_array($userRole, ['Administrador', 'Diretor', 'Escola']) || ($userRole === 'Taxador' && $isEscolaTeste1);
$canEditRecords = $canManageEscala;

// Geração de Código de Verificação e URL dinâmica para a Escala de Férias
$escalaScriptDir = dirname($_SERVER['SCRIPT_NAME'] ?? '/');
$escalaBasePath = rtrim(str_replace('\\', '/', $escalaScriptDir), '/');
$escalaScheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') ? 'https' : 'http';
$escalaHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
$escalaVerificationUrl = $escalaScheme . '://' . $escalaHost . $escalaBasePath . '/?verify=' . urlencode('escala_' . $selectedCode . '_' . $selectedAno);
$verificationHash = strtoupper(substr(md5($selectedCode . $selectedAno . ($sig['date'] ?? '')), 0, 8));
$escalaVerificationCode = 'SISAP-ESC-' . $selectedCode . '-' . $verificationHash;

if (!function_exists('formatMaspVisual')) {
    function formatMaspVisual($masp) {
        $d = preg_replace('/\D/', '', (string)$masp);
        if (strlen($d) === 8) {
            return substr($d, 0, 1) . '.' . substr($d, 1, 3) . '.' . substr($d, 4, 3) . '-' . substr($d, 7);
        } elseif (strlen($d) === 7) {
            return substr($d, 0, 3) . '.' . substr($d, 3, 3) . '-' . substr($d, 6);
        }
        return $masp;
    }
}
?>

<style>
  @page {
    size: landscape;
    margin: 4mm 5mm 9mm 5mm;
    @bottom-right {
      content: "Página " counter(page) " de " counter(pages);
      font-family: Arial, Helvetica, sans-serif;
      font-size: 8.5pt;
      font-weight: bold;
      color: #111827;
    }
  }

  @media print {
    @page {
      size: landscape;
      margin: 4mm 5mm 9mm 5mm;
      @bottom-right {
        content: "Página " counter(page) " de " counter(pages);
        font-family: Arial, Helvetica, sans-serif;
        font-size: 8.5pt;
        font-weight: bold;
        color: #111827;
      }
    }

    html, body {
      background: #ffffff !important;
      color: #000000 !important;
      margin: 0 !important;
      padding: 0 !important;
      width: 100% !important;
      min-width: 0 !important;
      font-size: 11px !important;
      -webkit-print-color-adjust: exact !important;
      print-color-adjust: exact !important;
    }

    /* Ocultar elementos estruturais do sistema na impressão */
    header, footer, nav, #btnHeaderBell, #modalManualGuia, #sisapCustomModal, #modalServidor, #modalPendingNotifications, .print\:hidden {
      display: none !important;
    }

    main {
      margin: 0 !important;
      padding: 0 !important;
      width: 100% !important;
      max-width: none !important;
      flex: none !important;
    }

    #escalaViewWrapper,
    .max-w-\[1920px\] {
      max-width: 100% !important;
      margin: 0 !important;
      padding: 0 !important;
      width: 100% !important;
    }

    /* A área da escala é a folha pronta: sem moldura de card, sem sombras, sem cantos arredondados */
    #escalaPrintContainer {
      width: 100% !important;
      max-width: 100% !important;
      margin: 0 !important;
      padding: 0 !important;
      border: none !important;
      box-shadow: none !important;
      border-radius: 0 !important;
      transform: none !important;
      overflow: visible !important;
      background: #ffffff !important;
    }

    .overflow-x-auto {
      overflow: visible !important;
    }

    /* Tabela da escala ocupando 100% */
    table {
      width: 100% !important;
      border-collapse: collapse !important;
      page-break-inside: auto;
    }

    tr {
      page-break-inside: avoid;
      page-break-after: auto;
    }

    thead {
      display: table-header-group;
    }

    tfoot {
      display: table-footer-group;
    }

    th, td {
      border-color: #111827 !important;
    }
  }
</style>

<div id="escalaViewWrapper" class="max-w-[1920px] mx-auto p-4 sm:p-8 w-full print:p-0 print:m-0 print:max-w-none">

  <!-- Barra Superior de Navegação -->
  <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-6 print:hidden">
    <div class="flex items-center gap-3">
      <a href="index.php?view=home" class="p-2.5 bg-white border border-gray-200 rounded-2xl text-gray-500 hover:text-blue-600 transition shadow-2xs">
        <?= icon('chevron-left', 20) ?>
      </a>
      <div>
        <h1 class="text-xl sm:text-2xl font-black text-gray-900 tracking-tight flex items-center gap-2">
          <?= icon('calendar-days', 22) ?>
          <span>Escala de Férias Regulamentares</span>
        </h1>
        <p class="text-xs text-gray-500 font-medium">Gestão de períodos regulamentares (25 dias úteis) e homologação oficial</p>
      </div>
    </div>

    <!-- Ações e Seletores -->
    <div class="flex flex-wrap items-center gap-2.5">
      <a href="index.php?view=schools" class="flex items-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-2xl font-bold text-xs shadow-xs transition" title="Guia de Ocorrência Digital">
        <?= icon('file-text', 16) ?>
        <span class="hidden sm:inline">Guias de Escolas</span>
      </a>

      <a href="index.php?view=taxacao" class="flex items-center gap-2 px-4 py-2.5 bg-rose-600 hover:bg-rose-700 text-white rounded-2xl font-bold text-xs shadow-xs transition" title="Ir para o App Taxação">
        <?= icon('currency-real', 18) ?>
        <span>Ir ao App Taxação</span>
      </a>

      <?php if (in_array($userRole, ['Administrador', 'Apoio Admin'])): ?>
        <a href="index.php?view=admin" class="p-2.5 bg-white border border-gray-200 rounded-2xl text-gray-500 hover:text-blue-600 hover:border-blue-200 transition-all shadow-2xs" title="Painel Administrativo">
          <?= icon('settings', 20) ?>
        </a>
      <?php endif; ?>

      <select 
        id="escalaSchoolSelect"
        class="bg-white border border-gray-200 text-xs font-bold text-gray-800 py-2 px-3 rounded-xl shadow-2xs focus:ring-2 focus:ring-teal-500 outline-none"
        onchange="changeEscalaParams()"
      >
        <?php foreach ($schools as $s): ?>
          <option value="<?= htmlspecialchars($s['code']) ?>" <?= $s['code'] === $selectedCode ? 'selected' : '' ?>>
            <?= htmlspecialchars($s['code'] . ' - ' . $s['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>

      <select 
        id="escalaAnoSelect"
        class="bg-white border border-gray-200 text-xs font-black text-teal-700 py-2 px-3 rounded-xl shadow-2xs focus:ring-2 focus:ring-teal-500 outline-none"
        onchange="changeEscalaParams()"
      >
        <?php foreach ($anosList as $a): ?>
          <option value="<?= htmlspecialchars($a) ?>" <?= $a === $selectedAno ? 'selected' : '' ?>>
            Exercício <?= htmlspecialchars($a) ?>
          </option>
        <?php endforeach; ?>
      </select>

      <!-- Botão Assinar Digitalmente (Diretor) -->
      <?php if (!$isSigned && $isDiretorOrAdmin && count($servidores) > 0): ?>
        <button 
          type="button" 
          onclick="signEscalaDigital()" 
          class="flex items-center gap-1.5 px-3.5 py-2 bg-gradient-to-r from-emerald-600 to-emerald-700 hover:from-emerald-700 hover:to-emerald-800 text-white rounded-xl text-xs font-bold shadow-xs transition"
          title="Homologar e assinar digitalmente a escala de férias da escola"
        >
          <?= icon('shield-check', 15) ?>
          <span>Assinar Digitalmente (Diretor)</span>
        </button>
      <?php endif; ?>

      <!-- Botão Atualizar Escala -->
      <button 
        type="button" 
        onclick="window.location.reload()" 
        title="Atualizar registros da escala de férias"
        class="flex items-center gap-1.5 px-3.5 py-2 bg-white border border-gray-200 hover:border-gray-300 hover:bg-gray-50 text-gray-700 rounded-xl text-xs font-bold shadow-2xs transition cursor-pointer"
      >
        <?= icon('refresh-cw', 15) ?>
        <span>Atualizar</span>
      </button>

      <!-- Botão Imprimir Escala Oficial -->
      <button 
        type="button" 
        onclick="window.print()" 
        title="Imprimir Escala Oficial em Formato Paisagem (A4 ou A3)"
        class="flex items-center gap-1.5 px-3.5 py-2 bg-gradient-to-r from-teal-600 to-teal-700 hover:from-teal-700 hover:to-teal-800 text-white rounded-xl text-xs font-bold shadow-xs transition"
      >
        <?= icon('printer', 15) ?>
        <span>Imprimir Escala (Paisagem)</span>
      </button>
    </div>
  </div>

  <!-- Documento Oficial da Escala de Férias (Folha Pronta em Paisagem) -->
  <div id="escalaPrintContainer" class="bg-white p-6 sm:p-8 rounded-sm border border-gray-300 shadow-xl overflow-x-auto print:p-0 print:border-none print:shadow-none print:rounded-none">
    
    <!-- Cabeçalho Institucional -->
    <div class="flex items-start justify-between border-b-2 border-gray-900 pb-3 mb-4">
      <div class="flex items-start gap-3">
        <div class="w-16 h-16 bg-white shrink-0 flex items-center justify-center">
          <img src="brasao_mg.jpg" alt="Brasão MG" class="w-full h-full object-contain" />
        </div>
        <div>
          <h1 class="text-[13px] font-black uppercase text-gray-900 leading-tight">Estado de Minas Gerais</h1>
          <h2 class="text-[11px] font-bold uppercase text-gray-800 leading-tight">Secretaria de Estado de Educação</h2>
          <h3 class="text-[11px] font-bold uppercase text-gray-600 leading-tight">SRE DE JANUÁRIA - SISAP</h3>
        </div>
      </div>

      <div class="text-center flex-1 px-4">
        <h2 class="text-base sm:text-lg font-black uppercase text-gray-900 tracking-tight leading-tight">
          Escala de Férias Regulamentares do Pessoal em Exercício nas Escolas Estaduais
        </h2>
        <p class="text-[11px] font-bold text-gray-700 mt-0.5">Ano de Fruição: <strong><?= htmlspecialchars($selectedAno) ?></strong> (25 Dias Úteis)</p>
      </div>

      <div class="text-right text-[10px] text-gray-700 font-bold uppercase">
        <p class="bg-white px-2 py-0.5 border border-gray-900 rounded-xs text-[11px]">
          Exercício: <span class="text-gray-900 font-black"><?= htmlspecialchars($selectedAno) ?></span>
        </p>
        <p class="mt-1 text-[10px] text-gray-500">Emissão: <?= htmlspecialchars($config['dataEmissao'] ?? date('d/m/Y')) ?></p>
        <p class="mt-0.5 text-[11px] print:hidden">Página 01/01</p>
      </div>
    </div>

    <!-- Identificação da Escola -->
    <div class="bg-gray-50 border border-gray-300 p-2.5 mb-4 text-xs font-bold uppercase text-gray-900 flex justify-between">
      <span>Escola: <?= htmlspecialchars($school['name']) ?> (Cód: <?= htmlspecialchars($school['code']) ?>)</span>
      <span>Município: <?= htmlspecialchars($school['municipality']) ?></span>
    </div>

    <!-- Tabela Oficial da Escala -->
    <div class="overflow-x-auto">
      <table class="w-full border-collapse border border-gray-400 text-[11px]">
        <thead>
          <tr class="bg-gray-100 text-gray-900 font-black uppercase text-center">
            <th class="border border-gray-400 py-1.5 px-1 w-[40px]">Ordem</th>
            <th class="border border-gray-400 py-1.5 px-2 w-[110px]">MASP</th>
            <th class="border border-gray-400 py-1.5 px-2 text-left">Nome do Servidor</th>
            <th class="border border-gray-400 py-1.5 px-1 w-[35px]">ADM</th>
            <th class="border border-gray-400 py-1.5 px-2 w-[90px]">Cargo</th>
            <th class="border border-gray-400 py-1.5 px-2 w-[120px]" colspan="3">1º Período</th>
            <th class="border border-gray-400 py-1.5 px-2 w-[120px]" colspan="3">2º Período</th>
            <?php if ($canEditRecords): ?>
              <th class="border border-gray-400 py-1.5 px-2 w-[90px] print:hidden">Ações</th>
            <?php endif; ?>
          </tr>
          <tr class="bg-gray-50 text-gray-700 font-bold text-[10px] text-center">
            <th class="border border-gray-400" colspan="5"></th>
            <th class="border border-gray-400 py-0.5 px-1 w-[80px]">Início</th>
            <th class="border border-gray-400 py-0.5 px-1 w-[40px]">Dias</th>
            <th class="border border-gray-400 py-0.5 px-1 w-[80px]">Término</th>
            <th class="border border-gray-400 py-0.5 px-1 w-[80px]">Início</th>
            <th class="border border-gray-400 py-0.5 px-1 w-[40px]">Dias</th>
            <th class="border border-gray-400 py-0.5 px-1 w-[80px]">Término</th>
            <?php if ($canEditRecords): ?>
              <th class="border border-gray-400 print:hidden"></th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($servidores)): ?>
            <?php foreach ($servidores as $s): ?>
            <tr class="hover:bg-teal-50/20 text-center font-medium">
              <td class="border border-gray-400 py-1 px-1 font-bold"><?= htmlspecialchars($s['ordem']) ?></td>
              <td class="border border-gray-400 py-1 px-2 font-mono font-bold"><?= htmlspecialchars(formatMaspVisual($s['masp'])) ?></td>
              <td class="border border-gray-400 py-1 px-2 text-left font-bold uppercase"><?= htmlspecialchars($s['nome']) ?></td>
              <td class="border border-gray-400 py-1 px-1 font-bold"><?= htmlspecialchars($s['adm']) ?></td>
              <td class="border border-gray-400 py-1 px-2 font-bold"><?= htmlspecialchars($s['cargo']) ?></td>
              
              <!-- 1º Período -->
              <td class="border border-gray-400 py-1 px-1"><?= htmlspecialchars($s['p1Inicio'] ? date('d/m/Y', strtotime($s['p1Inicio'])) : '—') ?></td>
              <td class="border border-gray-400 py-1 px-1 font-bold"><?= htmlspecialchars($s['p1Dias'] ?: '—') ?></td>
              <td class="border border-gray-400 py-1 px-1"><?= htmlspecialchars($s['p1Termino'] ? date('d/m/Y', strtotime($s['p1Termino'])) : '—') ?></td>

              <!-- 2º Período -->
              <td class="border border-gray-400 py-1 px-1"><?= htmlspecialchars($s['p2Inicio'] ? date('d/m/Y', strtotime($s['p2Inicio'])) : '—') ?></td>
              <td class="border border-gray-400 py-1 px-1 font-bold"><?= htmlspecialchars($s['p2Dias'] ?: '—') ?></td>
              <td class="border border-gray-400 py-1 px-1"><?= htmlspecialchars($s['p2Termino'] ? date('d/m/Y', strtotime($s['p2Termino'])) : '—') ?></td>

              <?php if ($canEditRecords): ?>
                <!-- Ações -->
                <td class="border border-gray-400 py-1 px-1 print:hidden">
                  <div class="flex items-center justify-center gap-1">
                    <button type="button" onclick="moveServidor('<?= $s['id'] ?>', -1)" class="p-0.5 text-gray-500 hover:text-blue-600 cursor-pointer" title="Subir">▲</button>
                    <button type="button" onclick="moveServidor('<?= $s['id'] ?>', 1)" class="p-0.5 text-gray-500 hover:text-blue-600 cursor-pointer" title="Descer">▼</button>
                    <button type="button" onclick='openEditServidorModal(<?= json_encode($s) ?>)' class="p-0.5 text-blue-600 hover:text-blue-800 cursor-pointer" title="Editar">✎</button>
                    <button type="button" onclick="deleteServidor('<?= $s['id'] ?>')" class="p-0.5 text-red-600 hover:text-red-800 cursor-pointer" title="Excluir">✕</button>
                  </div>
                </td>
              <?php endif; ?>
            </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="<?= $canEditRecords ? 12 : 11 ?>" class="border border-gray-400 p-6 text-center text-gray-400 italic">
                Nenhum servidor cadastrado na escala deste exercício.<?= $canEditRecords ? ' Clique em "Adicionar Servidor" para cadastrar.' : '' ?>
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- Barra de Ações Rápidas (Abaixo da Tabela) -->
    <div class="mt-4 flex flex-wrap justify-between items-center gap-4 print:hidden">
      <div class="flex flex-wrap items-center gap-3">
        <?php if ($canEditRecords): ?>
          <button 
            type="button" 
            onclick="openNewServidorModal()"
            class="flex items-center gap-2 px-4 py-2 bg-teal-600 hover:bg-teal-700 text-white rounded-xl text-xs font-bold shadow-xs transition cursor-pointer"
          >
            <?= icon('plus', 16) ?>
            <span>Adicionar Servidor na Escala</span>
          </button>
        <?php elseif (!$canManageEscala): ?>
          <span class="flex items-center gap-1.5 px-3 py-1.5 bg-amber-50 text-amber-800 rounded-xl border border-amber-200 text-xs font-bold">
            <?= icon('eye', 14) ?>
            <span>Modo Somente Leitura (perfil <?= htmlspecialchars($userRole) ?>)</span>
          </span>
        <?php elseif ($isSigned): ?>
          <span class="flex items-center gap-1.5 px-3 py-1.5 bg-emerald-50 text-emerald-800 rounded-xl border border-emerald-200 text-xs font-bold">
            <?= icon('shield-check', 14) ?>
            <span>Escala Homologada e Assinada</span>
          </span>
        <?php endif; ?>

        <?php if (!$isSigned && $isDiretorOrAdmin && count($servidores) > 0): ?>
          <button 
            type="button" 
            onclick="signEscalaDigital()"
            class="flex items-center gap-2 px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold text-xs shadow-xs transition"
          >
            <?= icon('shield-check', 16) ?>
            <span>Assinar Digitalmente (Diretor)</span>
          </button>
        <?php endif; ?>
      </div>

      <div class="flex items-center gap-4 text-xs font-bold text-gray-600">
        <span class="px-3 py-1 bg-teal-50 text-teal-800 rounded-xl border border-teal-200">
          Total de Servidores na Escala: <?= count($servidores) ?>
        </span>
      </div>
    </div>

    <!-- Rodapé Oficial de Homologação e Assinaturas -->
    <div class="mt-8 pt-4 border-t border-gray-300 text-xs">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-8 pt-4 items-center">
        <!-- Secretário Escolar / Responsável pelo Preenchimento -->
        <?php
          $respNome = trim((string)($config['secNome'] ?? ''));
          $respMasp = trim((string)($config['secMasp'] ?? ''));
          if ($respNome === '' && canUserBeEscalaResponsible((string)$selectedCode, $currentUser)) {
              $respNome = trim((string)($currentUser['name'] ?? ''));
              $respMasp = trim((string)($currentUser['masp'] ?? ''));
          }
        ?>
        <div class="text-center">
          <div class="w-64 mx-auto border-b border-gray-400 mb-1"></div>
          <p class="font-bold text-gray-900"><?= htmlspecialchars($respNome ?: 'Secretário(a) Escolar') ?></p>
          <p class="text-[10px] text-gray-500">MASP: <?= htmlspecialchars(formatMaspVisual($respMasp ?: '—')) ?> &bull; Responsável pelo Preenchimento</p>
        </div>

        <!-- Diretor Escolar com Assinatura Digital ou Linha Convencional -->
        <div>
          <?php if ($isSigned): 
            $sigMasp = !empty($sig['masp']) ? $sig['masp'] : (!empty($config['dirMasp']) ? $config['dirMasp'] : ($school['directorMasp'] ?? ''));
          ?>
            <div class="flex items-center justify-center gap-6 py-1">
              <!-- Selo de Assinatura Digital Certificada -->
              <div class="border-2 border-emerald-600 rounded-2xl p-3 bg-emerald-50/90 flex items-center gap-3.5 min-w-[290px] shadow-sm">
                <div class="bg-emerald-600 p-2.5 rounded-xl text-white">
                  <?= icon('shield-check', 22) ?>
                </div>
                <div>
                  <p class="text-[8px] font-black uppercase text-emerald-800 tracking-wider">Documento Assinado Digitalmente</p>
                  <p class="text-[12px] font-black text-gray-950 leading-tight"><?= htmlspecialchars($sig['userName'] ?? 'Diretor') ?></p>
                  <?php if (!empty($sigMasp)): ?>
                  <p class="text-[9px] font-black text-emerald-950 leading-tight mt-0.5">MASP: <?= htmlspecialchars(formatMaspVisual($sigMasp)) ?></p>
                  <?php endif; ?>
                  <p class="text-[8px] font-bold text-gray-700 italic"><?= htmlspecialchars(strtolower($sig['email'] ?? '')) ?></p>
                  <p class="text-[8px] font-black text-emerald-900 mt-0.5">
                    <?= htmlspecialchars($sig['role'] ?? 'Diretor Escolar') ?> &bull; <?= htmlspecialchars($sig['date'] ?? date('d/m/Y')) ?>
                  </p>
                </div>
              </div>

              <!-- QR Code Oficial de Validação -->
              <div class="border border-gray-300 p-1.5 bg-white rounded-xl shadow-2xs flex flex-col items-center">
                <div id="qrcodeEscalaBox" class="w-20 h-20"></div>
                <p class="text-[7px] text-gray-500 font-mono font-bold mt-1 uppercase tracking-tighter">
                  <?= htmlspecialchars($escalaVerificationCode) ?>
                </p>
              </div>
            </div>
          <?php else: ?>
            <div class="text-center">
              <div class="w-64 mx-auto border-b border-gray-400 mb-1"></div>
              <p class="font-bold text-gray-900"><?= htmlspecialchars($config['dirNome'] ?: ($school['directorName'] ?? 'Diretor(a) Escolar')) ?></p>
              <p class="text-[10px] text-gray-500">MASP: <?= htmlspecialchars(formatMaspVisual($config['dirMasp'] ?: ($school['directorMasp'] ?? '—'))) ?> &bull; Diretor(a) Escolar</p>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

  </div>

</div>

<?php if ($canEditRecords): ?>
<!-- Modal: Inserir / Editar Servidor na Escala -->
<div id="modalServidor" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs font-sans">
  <div class="bg-white rounded-3xl max-w-lg w-full shadow-2xl border border-gray-200 overflow-hidden animate-in fade-in zoom-in duration-150">
    <div class="p-5 border-b border-gray-150 flex items-center justify-between bg-teal-50/60">
      <div class="flex items-center gap-2.5">
        <div class="w-8 h-8 rounded-lg bg-teal-600 text-white flex items-center justify-center">
          <?= icon('calendar-days', 16) ?>
        </div>
        <h3 class="text-base font-black text-gray-900 tracking-tight" id="servidorModalTitle">Servidor na Escala de Férias</h3>
      </div>
      <button type="button" onclick="closeServidorModal()" class="text-gray-400 hover:text-gray-700 p-2 cursor-pointer">✕</button>
    </div>

    <form onsubmit="saveServidor(event)" class="p-6 space-y-4 text-xs">
      <input type="hidden" id="srv_id" value="" />

      <?php if ($isSigned): ?>
      <div class="p-3 bg-amber-50 border border-amber-200 rounded-xl text-amber-900 text-xs flex items-center gap-2.5">
        <div class="text-amber-600 shrink-0">
          <?= icon('alert-triangle', 18) ?>
        </div>
        <p class="leading-tight">
          <strong>Atenção:</strong> Esta escala está homologada e assinada. Ao salvar esta alteração, a assinatura digital anterior será removida automaticamente e o Diretor Escolar deverá assinar novamente.
        </p>
      </div>
      <?php endif; ?>

      <!-- Dados Funcionais -->
      <div class="grid grid-cols-2 gap-4">
        <div>
          <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">MASP</label>
          <input 
            type="text" 
            id="srv_masp" 
            placeholder="0.000.000-0"
            maxlength="11"
            oninput="maskMaspInput(this)"
            class="w-full p-2.5 border border-gray-200 rounded-xl bg-gray-50 font-mono font-bold text-gray-800 text-xs focus:ring-2 focus:ring-teal-500 outline-none" 
            required 
          />
        </div>
        <div>
          <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">ADM</label>
          <select id="srv_adm" class="w-full p-2.5 border border-gray-200 rounded-xl bg-gray-50 font-bold text-gray-800 text-xs focus:ring-2 focus:ring-teal-500 outline-none">
            <?php for ($i = 1; $i <= 10; $i++): ?>
              <option value="<?= sprintf('%02d', $i) ?>"><?= sprintf('%02d', $i) ?></option>
            <?php endfor; ?>
          </select>
        </div>
      </div>

      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Nome Completo</label>
        <input 
          type="text" 
          id="srv_nome" 
          placeholder="Nome completo do servidor"
          class="w-full p-2.5 border border-gray-200 rounded-xl bg-gray-50 font-bold uppercase text-gray-800 text-xs focus:ring-2 focus:ring-teal-500 outline-none" 
          required 
        />
      </div>

      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Cargo / Função</label>
        <input 
          type="text" 
          id="srv_cargo" 
          placeholder="Ex: PEB1A, ATB, ASB, EEB..."
          class="w-full p-2.5 border border-gray-200 rounded-xl bg-gray-50 font-bold uppercase text-gray-800 text-xs focus:ring-2 focus:ring-teal-500 outline-none" 
          required 
        />
      </div>

      <!-- Regra Oficial: Modalidade de Fruição das Férias Regulamentares (25 dias úteis) -->
      <div class="p-3 bg-gray-50 border border-gray-200 rounded-2xl space-y-2">
        <label class="block font-black uppercase text-teal-800 text-[10px]">
          Modalidade de Fruição das Férias (Total: 25 Dias Úteis)
        </label>
        <select 
          id="srv_modalidade" 
          onchange="handleModalidadeChange()" 
          class="w-full p-2 border border-gray-200 rounded-xl bg-white font-bold text-xs text-gray-800 focus:ring-2 focus:ring-teal-500 outline-none"
        >
          <option value="25">1 Único Período Integral (25 dias úteis)</option>
          <option value="10_15">2 Períodos Fracionados (1º Período: 10 dias úteis | 2º Período: 15 dias úteis)</option>
          <option value="15_10">2 Períodos Fracionados (1º Período: 15 dias úteis | 2º Período: 10 dias úteis)</option>
        </select>
        <p class="text-[10px] text-gray-500 leading-tight">
          O término é calculado automaticamente em dias úteis, descontando sábados, domingos e feriados nacionais oficiais cadastrados no sistema.
        </p>
      </div>

      <!-- 1º Período -->
      <div class="p-3 bg-teal-50/50 border border-teal-200 rounded-2xl space-y-2">
        <span class="font-black uppercase text-[10px] text-teal-800 block" id="srv_p1_title">1º Período de Férias</span>
        <div class="grid grid-cols-3 gap-2">
          <div>
            <label class="block text-[9px] text-gray-500 font-bold mb-1">Data Início</label>
            <input 
              type="date" 
              id="srv_p1_inicio" 
              onchange="calcP1()" 
              class="w-full p-2 border border-gray-200 rounded-lg bg-white font-bold text-xs focus:ring-2 focus:ring-teal-500 outline-none" 
              required 
            />
          </div>
          <div>
            <label class="block text-[9px] text-gray-500 font-bold mb-1">Dias Úteis</label>
            <input 
              type="number" 
              id="srv_p1_dias" 
              value="25" 
              readonly 
              class="w-full p-2 border border-gray-200 rounded-lg bg-gray-100 font-black text-center text-xs text-teal-800" 
            />
          </div>
          <div>
            <label class="block text-[9px] text-gray-500 font-bold mb-1">Data Término</label>
            <input 
              type="date" 
              id="srv_p1_termino" 
              class="w-full p-2 border border-gray-200 rounded-lg bg-gray-100 font-bold text-xs text-gray-800" 
              readonly 
            />
          </div>
        </div>
      </div>

      <!-- 2º Período (Habilitado apenas para fracionamento 10/15 ou 15/10) -->
      <div id="srv_p2_container" class="p-3 bg-teal-50/50 border border-teal-200 rounded-2xl space-y-2 hidden">
        <span class="font-black uppercase text-[10px] text-teal-800 block">2º Período de Férias</span>
        <div class="grid grid-cols-3 gap-2">
          <div>
            <label class="block text-[9px] text-gray-500 font-bold mb-1">Data Início</label>
            <input 
              type="date" 
              id="srv_p2_inicio" 
              onchange="calcP2()" 
              class="w-full p-2 border border-gray-200 rounded-lg bg-white font-bold text-xs focus:ring-2 focus:ring-teal-500 outline-none" 
            />
          </div>
          <div>
            <label class="block text-[9px] text-gray-500 font-bold mb-1">Dias Úteis</label>
            <input 
              type="number" 
              id="srv_p2_dias" 
              value="" 
              readonly 
              class="w-full p-2 border border-gray-200 rounded-lg bg-gray-100 font-black text-center text-xs text-teal-800" 
            />
          </div>
          <div>
            <label class="block text-[9px] text-gray-500 font-bold mb-1">Data Término</label>
            <input 
              type="date" 
              id="srv_p2_termino" 
              class="w-full p-2 border border-gray-200 rounded-lg bg-gray-100 font-bold text-xs text-gray-800" 
              readonly 
            />
          </div>
        </div>
      </div>

      <div class="pt-3 border-t border-gray-150 flex justify-end gap-2">
        <button type="button" onclick="closeServidorModal()" class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-xl font-bold cursor-pointer transition">Cancelar</button>
        <button type="submit" class="px-5 py-2 bg-teal-600 hover:bg-teal-700 text-white rounded-xl font-bold shadow-xs cursor-pointer transition">Salvar Servidor</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script src="assets/js/qrcode.min.js"></script>
<script>
const CAN_EDIT_ESCALA = <?= json_encode($canEditRecords) ?>;
const IS_ESCALA_SIGNED = <?= json_encode($isSigned) ?>;
const officialHolidaysList = <?= json_encode($holidaysList, JSON_UNESCAPED_UNICODE) ?> || [];

function normalizeMasp(value) {
  return (value || '').replace(/\D/g, '').slice(0, 8);
}

function formatMasp(value) {
  const digits = normalizeMasp(value);
  if (digits.length > 7) {
    return digits.slice(0, 1) + '.' + digits.slice(1, 4) + '.' + digits.slice(4, 7) + '-' + digits.slice(7);
  }
  if (digits.length > 6) {
    return digits.slice(0, 3) + '.' + digits.slice(3, 6) + '-' + digits.slice(6);
  }
  return digits;
}

function maskMaspInput(el) {
  el.value = formatMasp(el.value);
}

// Cálculo rigoroso de dias úteis descontando finais de semana e feriados oficiais
function calcularTerminoDiasUteis(dataInicioStr, diasUteisAlvo, feriadosArray) {
  if (!dataInicioStr || !diasUteisAlvo || diasUteisAlvo <= 0) return '';
  let curr = new Date(dataInicioStr + 'T12:00:00');
  let uteis = 0;
  const feriadosSet = new Set((feriadosArray || []).map(f => typeof f === 'string' ? f : f.date));
  
  while (uteis < diasUteisAlvo) {
    const dayOfWeek = curr.getDay(); // 0 = Domingo, 6 = Sábado
    const yyyy = curr.getFullYear();
    const mm = String(curr.getMonth() + 1).padStart(2, '0');
    const dd = String(curr.getDate()).padStart(2, '0');
    const isoDate = `${yyyy}-${mm}-${dd}`;
    
    const isFimDeSemana = (dayOfWeek === 0 || dayOfWeek === 6);
    const isFeriado = feriadosSet.has(isoDate);
    
    if (!isFimDeSemana && !isFeriado) {
      uteis++;
      if (uteis === diasUteisAlvo) break;
    }
    curr.setDate(curr.getDate() + 1);
  }
  
  const yyyy = curr.getFullYear();
  const mm = String(curr.getMonth() + 1).padStart(2, '0');
  const dd = String(curr.getDate()).padStart(2, '0');
  return `${yyyy}-${mm}-${dd}`;
}

function handleModalidadeChange() {
  const mod = document.getElementById('srv_modalidade').value;
  const p2Container = document.getElementById('srv_p2_container');
  const p1Title = document.getElementById('srv_p1_title');
  const p1DiasInput = document.getElementById('srv_p1_dias');
  const p2DiasInput = document.getElementById('srv_p2_dias');
  const p2InicioInput = document.getElementById('srv_p2_inicio');
  const p2TerminoInput = document.getElementById('srv_p2_termino');

  if (mod === '25') {
    p1Title.innerText = 'Período Único de Férias (25 Dias Úteis)';
    p1DiasInput.value = 25;
    p2Container.classList.add('hidden');
    p2DiasInput.value = '';
    p2InicioInput.value = '';
    p2TerminoInput.value = '';
    p2InicioInput.removeAttribute('required');
  } else if (mod === '10_15') {
    p1Title.innerText = '1º Período de Férias (10 Dias Úteis)';
    p1DiasInput.value = 10;
    p2Container.classList.remove('hidden');
    p2DiasInput.value = 15;
    p2InicioInput.setAttribute('required', 'required');
  } else if (mod === '15_10') {
    p1Title.innerText = '1º Período de Férias (15 Dias Úteis)';
    p1DiasInput.value = 15;
    p2Container.classList.remove('hidden');
    p2DiasInput.value = 10;
    p2InicioInput.setAttribute('required', 'required');
  }
  calcP1();
  calcP2();
}

function calcP1() {
  const dtStr = document.getElementById('srv_p1_inicio').value;
  const dias = parseInt(document.getElementById('srv_p1_dias').value) || 0;
  if (!dtStr || dias <= 0) return;
  document.getElementById('srv_p1_termino').value = calcularTerminoDiasUteis(dtStr, dias, officialHolidaysList);
}

function calcP2() {
  const dtStr = document.getElementById('srv_p2_inicio').value;
  const dias = parseInt(document.getElementById('srv_p2_dias').value) || 0;
  if (!dtStr || dias <= 0) {
    document.getElementById('srv_p2_termino').value = '';
    return;
  }
  document.getElementById('srv_p2_termino').value = calcularTerminoDiasUteis(dtStr, dias, officialHolidaysList);
}

function changeEscalaParams() {
  const school = document.getElementById('escalaSchoolSelect').value;
  const ano = document.getElementById('escalaAnoSelect').value;
  window.location.href = `index.php?view=escala_ferias&school=${encodeURIComponent(school)}&ano=${encodeURIComponent(ano)}`;
}

function openNewServidorModal() {
  if (!CAN_EDIT_ESCALA) return;
  document.getElementById('servidorModalTitle').innerText = 'Adicionar Servidor na Escala';
  document.getElementById('srv_id').value = '';
  document.getElementById('srv_masp').value = '';
  document.getElementById('srv_adm').value = '01';
  document.getElementById('srv_nome').value = '';
  document.getElementById('srv_cargo').value = '';
  document.getElementById('srv_modalidade').value = '25';
  document.getElementById('srv_p1_inicio').value = '';
  document.getElementById('srv_p1_termino').value = '';
  document.getElementById('srv_p2_inicio').value = '';
  document.getElementById('srv_p2_termino').value = '';
  handleModalidadeChange();
  document.getElementById('modalServidor').classList.remove('hidden');
}

function openEditServidorModal(s) {
  if (!CAN_EDIT_ESCALA) return;
  document.getElementById('servidorModalTitle').innerText = 'Editar Servidor na Escala';
  document.getElementById('srv_id').value = s.id || '';
  document.getElementById('srv_masp').value = formatMasp(s.masp || '');
  document.getElementById('srv_adm').value = s.adm || '01';
  document.getElementById('srv_nome').value = s.nome || '';
  document.getElementById('srv_cargo').value = s.cargo || '';
  document.getElementById('srv_p1_inicio').value = s.p1Inicio || '';
  document.getElementById('srv_p1_termino').value = s.p1Termino || '';
  document.getElementById('srv_p2_inicio').value = s.p2Inicio || '';
  document.getElementById('srv_p2_termino').value = s.p2Termino || '';

  const p1Dias = parseInt(s.p1Dias) || 0;
  const p2Dias = parseInt(s.p2Dias) || 0;

  if (p1Dias === 10 && p2Dias === 15) {
    document.getElementById('srv_modalidade').value = '10_15';
  } else if (p1Dias === 15 && p2Dias === 10) {
    document.getElementById('srv_modalidade').value = '15_10';
  } else {
    document.getElementById('srv_modalidade').value = '25';
  }

  handleModalidadeChange();
  document.getElementById('modalServidor').classList.remove('hidden');
}

function closeServidorModal() {
  const m = document.getElementById('modalServidor');
  if (m) m.classList.add('hidden');
}

async function saveServidor(e) {
  e.preventDefault();
  if (!CAN_EDIT_ESCALA) return;
  const rawMasp = normalizeMasp(document.getElementById('srv_masp').value);
  if (!rawMasp) {
    await showAppAlert('Por favor, informe o MASP do servidor.', 'MASP Obrigatório', 'warning');
    return;
  }

  const payload = {
    id: document.getElementById('srv_id').value || undefined,
    schoolCode: <?= json_encode($selectedCode) ?>,
    ano: <?= json_encode($selectedAno) ?>,
    masp: rawMasp,
    adm: document.getElementById('srv_adm').value,
    nome: document.getElementById('srv_nome').value.toUpperCase().trim(),
    cargo: document.getElementById('srv_cargo').value.toUpperCase().trim(),
    p1Inicio: document.getElementById('srv_p1_inicio').value,
    p1Dias: parseInt(document.getElementById('srv_p1_dias').value) || 0,
    p1Termino: document.getElementById('srv_p1_termino').value,
    p2Inicio: document.getElementById('srv_p2_inicio').value || '',
    p2Dias: parseInt(document.getElementById('srv_p2_dias').value) || 0,
    p2Termino: document.getElementById('srv_p2_termino').value || ''
  };

  try {
    const res = await fetch(`api/escala/${encodeURIComponent(payload.schoolCode)}/servidores`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const data = await res.json();
    if (data.ok || data.id || data.success) {
      closeServidorModal();
      const msg = IS_ESCALA_SIGNED 
        ? 'Dados do servidor salvos com sucesso! Como a escala foi modificada, a assinatura digital anterior foi removida e o Diretor Escolar deverá assinar novamente.'
        : 'Dados do servidor salvos com sucesso na escala de férias!';
      await showAppAlert(msg, 'Escala Atualizada', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao salvar servidor.', 'Erro ao Salvar', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao salvar servidor na escala.', 'Erro de Conexão', 'error');
  }
}

async function deleteServidor(id) {
  if (!CAN_EDIT_ESCALA) return;
  const msgConfirm = IS_ESCALA_SIGNED
    ? 'Deseja realmente EXCLUIR este servidor da escala de férias?\n\nAtenção: Como a escala já está assinada digitalmente, a assinatura atual será removida e será necessário assinar novamente após a alteração.'
    : 'Deseja realmente EXCLUIR este servidor da escala de férias da escola?\n\nEsta alteração removerá o registro da escala anual.';
  const confirmed = await showAppConfirm(
    msgConfirm,
    'Excluir Servidor da Escala',
    'danger',
    'Sim, Excluir',
    'Cancelar'
  );
  if (!confirmed) return;
  try {
    const res = await fetch(`api/escala/${encodeURIComponent(<?= json_encode($selectedCode) ?>)}/servidores/${encodeURIComponent(id)}?ano=${encodeURIComponent(<?= json_encode($selectedAno) ?>)}`, {
      method: 'DELETE'
    });
    const data = await res.json();
    if (data.ok || data.success) {
      const msg = IS_ESCALA_SIGNED 
        ? 'Servidor removido com sucesso! A assinatura digital foi removida devido à alteração na escala. O Diretor Escolar deverá assinar novamente.'
        : 'Servidor removido com sucesso da escala!';
      await showAppAlert(msg, 'Servidor Removido', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao excluir servidor.', 'Erro ao Excluir', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao excluir servidor.', 'Erro de Conexão', 'error');
  }
}

async function moveServidor(id, direction) {
  if (!CAN_EDIT_ESCALA) return;
  try {
    const res = await fetch(`api/escala/${encodeURIComponent(<?= json_encode($selectedCode) ?>)}/servidores/${encodeURIComponent(id)}/move`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ direction: direction, ano: <?= json_encode($selectedAno) ?> })
    });
    const data = await res.json();
    if (data.ok || data.success) {
      window.location.reload();
    }
  } catch (err) {
    console.error(err);
  }
}

async function signEscalaDigital() {
  const confirmed = await showAppConfirm(
    'Confirma a assinatura digital oficial desta Escala de Férias Regulamentares como Diretor Escolar?\n\nApós assinar, será gerado o hash criptográfico e QR Code de autenticidade oficial.',
    'Assinatura Digital Oficial da Escala',
    'info',
    'Confirmar Assinatura Digital',
    'Cancelar'
  );
  if (!confirmed) return;

  try {
    const res = await fetch(`api/escala/${encodeURIComponent(<?= json_encode($selectedCode) ?>)}/sign`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ ano: <?= json_encode($selectedAno) ?> })
    });
    const data = await res.json();
    if (data.ok || data.signature) {
      await showAppAlert('Escala de Férias assinada digitalmente com sucesso!', 'Assinatura Concluída', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao assinar escala de férias.', 'Erro na Assinatura', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao assinar escala de férias.', 'Erro de Conexão', 'error');
  }
}

// Renderiza QR Code oficial se a escala estiver assinada digitalmente
window.addEventListener('DOMContentLoaded', function() {
  const qrBox = document.getElementById('qrcodeEscalaBox');
  if (qrBox && window.QRCode) {
    new QRCode(qrBox, {
      text: <?= json_encode($escalaVerificationUrl) ?>,
      width: 80,
      height: 80,
      correctLevel: QRCode.CorrectLevel.H
    });
  }
});

// Garante que o zoom na tela não distorça a impressão da folha final
window.addEventListener('beforeprint', function() {
  const container = document.getElementById('escalaPrintContainer');
  if (container) {
    container.dataset.prevTransform = container.style.transform || '';
    container.dataset.prevWidth = container.style.width || '';
    container.style.transform = 'none';
    container.style.width = '100%';
  }
});

window.addEventListener('afterprint', function() {
  const container = document.getElementById('escalaPrintContainer');
  if (container && container.dataset.prevTransform !== undefined) {
    container.style.transform = container.dataset.prevTransform;
    container.style.width = container.dataset.prevWidth;
  }
});
</script>
