<?php
/**
 * SISAP - Guia de Ocorrência Digital (PHP)
 * Tabela Oficial de 14 Colunas, Importação de QI / Escala, Assinatura Digital e QR Code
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

$guideId = trim($_GET['id'] ?? '');
$guideType = trim($_GET['type'] ?? '');
$schoolCode = trim($_GET['school'] ?? '');
$monthRef = trim($_GET['month'] ?? '');

$guide = null;

// Busca por ID direto
if ($guideId) {
    $gDoc = getDocument('guides', $guideId);
    if ($gDoc) {
        $guide = $gDoc['data'] ?? $gDoc;
        $guide['id'] = $guideId;
    }
}

// Se não encontrou por ID, busca por tipo, escola e mês
if (!$guide && $guideType && $schoolCode) {
    $guidesDocs = listDocuments('guides');
    $bestCandidate = null;
    foreach ($guidesDocs as $gDoc) {
        $g = $gDoc['data'] ?? $gDoc;
        $gSchool = !empty($g['schoolCode']) ? strval($g['schoolCode']) : strval($g['school']['code'] ?? '');
        if (($g['type'] ?? '') === $guideType && $gSchool === strval($schoolCode)) {
            if (!$monthRef || ($g['monthRef'] ?? '') === $monthRef) {
                if (empty($g['records']) && !empty($gDoc['id'])) {
                    $g['records'] = getGuideRecords($gDoc['id']);
                }
                $g['id'] = $gDoc['id'];
                if (!$bestCandidate || count($g['records'] ?? []) > count($bestCandidate['records'] ?? [])) {
                    $bestCandidate = $g;
                }
            }
        }
    }
    if ($bestCandidate) {
        $guide = $bestCandidate;
    }
}

// Carrega os dados da escola vinculada
$school = null;
if ($guide) {
    $sCode = strval($guide['schoolCode'] ?? ($guide['school']['code'] ?? ''));
    $school = getSchool($sCode);
    $guideType = $guide['type'] ?? 'Contratações';
    $monthRef = $guide['monthRef'] ?? ($monthRef ?: '10/2026');
} elseif ($schoolCode) {
    $school = getSchool($schoolCode);
}

if (!$school) {
    // Fallback: se guide já contém o objeto school completo
    if (!empty($guide['school']['name'])) {
        $school = $guide['school'];
    }
}

if (!$school) {
    echo '<div class="p-8 text-center"><p class="text-red-500 font-bold">Escola não localizada.</p><a href="index.php?view=schools" class="mt-4 inline-block px-4 py-2 bg-blue-600 text-white rounded-xl">Voltar</a></div>';
    exit;
}

$sCode = strval($school['code'] ?? $schoolCode);
$currentUserRole = $currentUser['role'] ?? 'Escola';
if ($currentUserRole === 'Apoio SISAP') {
    header('Location: index.php?view=taxacao');
    exit;
}
if (!in_array($currentUserRole, ['Administrador', 'Apoio Admin'])) {
    $userSchools = getUserAssignedSchoolCodes($currentUser);
    if (!in_array(strval($sCode), $userSchools)) {
        echo '<div class="p-8 text-center"><p class="text-red-500 font-bold">Você não tem permissão para visualizar ou editar guias desta escola.</p><a href="index.php?view=schools" class="mt-4 inline-block px-4 py-2 bg-blue-600 text-white rounded-xl">Voltar</a></div>';
        exit;
    }
}

// Se a guia ainda não existia no banco para esta combinação, cria a estrutura inicial apenas em memória
if (!$guide) {
    $guideId = 'g_' . substr(md5($schoolCode . '_' . $guideType . '_' . $monthRef), 0, 10);
    $guideNumber = '01';

    $directorName = $school['directorName'] ?? 'Diretor';
    $directorMasp = $school['directorMasp'] ?? '';

    $canBeResponsible = !in_array($currentUserRole, ['Taxador', 'Inspetor', 'Apoio Admin', 'Apoio SISAP', 'Apoio']);
    $guide = [
        'id' => $guideId,
        'number' => '01',
        'type' => $guideType,
        'schoolCode' => $schoolCode,
        'school' => $school,
        'monthRef' => $monthRef,
        'records' => [],
        'directorName' => $directorName,
        'directorMasp' => $directorMasp,
        'responsibleName' => $canBeResponsible ? ($currentUser['name'] ?? 'Secretaria') : 'Secretaria',
        'responsibleMasp' => $canBeResponsible ? ($currentUser['masp'] ?? '') : '',
        'date' => date('d/m/Y'),
        'records_count' => 0
    ];

    // ATENÇÃO: NÃO salvar a guia no banco aqui! Guias em branco sem registros não devem ser persistidas.
    // A guia só é salva fisicamente quando o usuário inserir o primeiro registro.
} else {
    // A expressão Guia de Ocorrência Nº 01 é padrão oficial do documento (não deve incrementar 02, 03...)
    $guide['number'] = '01';
}

$records = !empty($guide['id']) ? getGuideRecords($guide['id']) : ($guide['records'] ?? []);
if (empty($records) && !empty($guide['records'])) {
    $records = $guide['records'];
}
$guide['records'] = $records;

$isEscolaTeste1 = isTestSchool($school, $sCode);
if (empty($records) && (in_array($currentUserRole, ['Inspetor', 'Apoio Admin', 'Apoio SISAP', 'Apoio']) || ($currentUserRole === 'Taxador' && !$isEscolaTeste1))) {
    echo '<div class="p-8 text-center max-w-lg mx-auto my-12 bg-white rounded-3xl border border-amber-200 shadow-sm">';
    echo '<p class="text-amber-700 font-bold text-sm mb-2">Guia sem lançamentos</p>';
    echo '<p class="text-gray-600 text-xs mb-4">Usuários com perfil Taxador, Inspetor ou Apoio não têm permissão para acessar guias em branco.</p>';
    echo '<a href="index.php?view=school&code=' . urlencode($sCode) . '&month=' . urlencode($monthRef) . '" class="inline-block px-4 py-2 bg-blue-600 text-white rounded-xl text-xs font-bold">Voltar ao Painel da Escola</a>';
    echo '</div>';
    exit;
}
$isContratacao = ($guide['type'] ?? '') === 'Contratações';
$isAfastamento = ($guide['type'] ?? '') === 'Afastamentos';
$isCargaHoraria = ($guide['type'] ?? '') === 'Alteração de Carga horária';
$isFaltas = ($guide['type'] ?? '') === 'Faltas';
$isMovimentacao = ($guide['type'] ?? '') === 'Movimentações';

$userRole = $currentUser['role'] ?? 'Escola';
$canEditGuideRecords = empty($guide['isArchived']) && (in_array($userRole, ['Administrador', 'Diretor', 'Escola']) || ($userRole === 'Taxador' && $isEscolaTeste1));
$isAdminOrTaxador = in_array($userRole, ['Administrador', 'Taxador']);
$isDiretor = in_array($userRole, ['Diretor', 'Administrador']);

// Geração de Código de Verificação e URL dinâmica (funciona em qualquer subpasta ou raiz)
$guideScriptDir = dirname($_SERVER['SCRIPT_NAME'] ?? '/');
$guideBasePath = rtrim(str_replace('\\', '/', $guideScriptDir), '/');
$guideScheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') ? 'https' : 'http';
$guideHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
$guideVerificationUrl = $guideScheme . '://' . $guideHost . $guideBasePath . '/?verify=' . urlencode($guide['id']);
$verificationHash = strtoupper(substr(md5($guide['id'] . ($guide['signature']['date'] ?? '')), 0, 8));
$guideVerificationCode = 'SISAP-' . strtoupper(substr($guide['id'], 0, 8)) . '-' . $verificationHash;

$globalSettings = getDocument('settings', 'global') ?? [];
$settingsData = $globalSettings['data'] ?? $globalSettings;
$guiasAnalysisOptions = $settingsData['optionsGuiasTaxador'] ?? $globalSettings['optionsGuiasTaxador'] ?? DEFAULT_STRUCTURED_OPTIONS_GUIAS;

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

if (!function_exists('jsAttrArg')) {
    /**
     * Serializa um valor PHP com segurança para uso como argumento JS dentro de atributo HTML com aspas duplas.
     */
    function jsAttrArg($val): string {
        $json = json_encode($val, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) {
            $json = '""';
        }
        return htmlspecialchars($json, ENT_QUOTES, 'UTF-8');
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

    /* Ocultar elementos estruturais do sistema e controles na impressão */
    header, footer, nav, #btnHeaderBell, #modalManualGuia, #sisapCustomModal, #modalAnalysis, #modalRecordForm, #modalPendingNotifications, .print\:hidden {
      display: none !important;
    }

    main {
      margin: 0 !important;
      padding: 0 !important;
      width: 100% !important;
      max-width: none !important;
      flex: none !important;
    }

    #guideViewWrapper,
    .max-w-\[1920px\] {
      max-width: 100% !important;
      margin: 0 !important;
      padding: 0 !important;
      width: 100% !important;
    }

    /* A própria área da guia passa a ser a folha final: sem borda de card, sem sombras, sem cantos arredondados, sem margens externas */
    #guidePrintContainer {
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

    /* Tabela oficial de dados e linhas da guia ocupando 100% da folha */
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

    /* Manter linhas e bordas oficiais da tabela nítidas na impressão */
    th, td {
      border-color: #111827 !important;
    }
  }
</style>

<div id="guideViewWrapper" class="max-w-[1920px] mx-auto p-4 md:p-8 w-full print:p-0 print:m-0 print:max-w-none">

  <!-- Barra Superior de Controle e Ações -->
  <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-6 print:hidden">
    <a 
      href="index.php?view=school&code=<?= urlencode($school['code']) ?>&month=<?= urlencode($guide['monthRef']) ?>" 
      class="flex items-center text-gray-500 hover:text-gray-900 transition-colors font-bold text-xs sm:text-sm"
    >
      <?= icon('chevron-left', 20) ?>
      <span class="ml-1">Voltar ao Painel da Escola</span>
    </a>

    <div class="flex flex-wrap items-center gap-3">
      <?php if (in_array($userRole, ['Inspetor', 'Apoio Admin'])): ?>
        <div class="flex items-center gap-1.5 px-3 py-1.5 bg-amber-50 text-amber-800 border border-amber-200 rounded-xl font-bold text-xs">
          <?= icon('eye', 15) ?>
          <span><?= $userRole === 'Inspetor' ? 'Inspetor Escolar' : 'Apoio Admin' ?> &bull; Modo Leitura</span>
        </div>
      <?php endif; ?>

      <!-- Botão Atualizar Guia -->
      <button 
        type="button"
        onclick="window.location.reload()" 
        title="Atualizar dados da guia"
        class="flex items-center gap-2 px-3.5 py-2 bg-white border border-gray-200 hover:border-gray-300 hover:bg-gray-50 text-gray-700 rounded-xl transition-all shadow-2xs font-bold text-xs cursor-pointer"
      >
        <?= icon('refresh-cw', 16) ?>
        <span>Atualizar</span>
      </button>

      <!-- Botão Imprimir / Exportar Guia em Paisagem (A4 / A3) -->
      <button 
        type="button"
        onclick="window.print()" 
        title="Imprimir Guia Oficial (Formato Paisagem - A4 ou A3)"
        class="flex items-center gap-2 px-4 py-2 bg-gradient-to-r from-blue-600 to-blue-700 hover:from-blue-700 hover:to-blue-800 text-white rounded-xl transition-all shadow-md font-bold text-xs"
      >
        <?= icon('printer', 16) ?>
        <span>Imprimir Guia (A4 / A3)</span>
      </button>

      <!-- Zoom do Documento -->
      <div class="flex items-center gap-1.5 bg-white px-3 py-1.5 rounded-xl border border-gray-200 shadow-2xs">
        <span class="text-[10px] font-bold text-gray-400 uppercase">Zoom:</span>
        <button type="button" onclick="adjustZoom(-0.1)" class="w-7 h-7 flex items-center justify-center border rounded-lg hover:bg-gray-100 font-bold text-gray-600">-</button>
        <span id="zoomLabel" class="text-xs font-bold w-12 text-center text-blue-600">100%</span>
        <button type="button" onclick="adjustZoom(0.1)" class="w-7 h-7 flex items-center justify-center border rounded-lg hover:bg-gray-100 font-bold text-gray-600">+</button>
      </div>
    </div>
  </div>

  <!-- Documento Oficial da Guia (Folha Pronta em Formato Paisagem) -->
  <div id="guidePrintContainer" class="bg-white p-6 sm:p-8 rounded-sm border border-gray-300 shadow-xl overflow-x-auto transition-transform origin-top print:p-0 print:border-none print:shadow-none print:rounded-none">
    
    <!-- Cabeçalho do Estado de Minas Gerais -->
    <div class="flex items-start justify-between border-b-2 border-gray-900 pb-3 mb-2">
      <div class="flex items-start gap-3">
        <div class="w-16 h-16 flex items-center justify-center bg-white shrink-0 -mt-1">
          <img src="brasao_mg.jpg" alt="Brasão MG" class="w-full h-full object-contain" />
        </div>
        <div class="flex flex-col pt-0.5">
          <h1 class="text-[13px] font-black uppercase leading-tight text-gray-900">Estado de Minas Gerais</h1>
          <h2 class="text-[11px] font-bold uppercase leading-tight text-gray-800 mt-0.5">Secretaria de Estado de Educação</h2>
          <h3 class="text-[11px] font-bold uppercase leading-tight text-gray-600 mt-0.5">SRE DE JANUÁRIA - SISAP</h3>
        </div>
      </div>

      <div class="text-center px-4 flex-1">
        <div class="flex flex-col items-center">
          <h2 class="text-[22px] sm:text-[24px] font-black uppercase tracking-tight text-gray-900 leading-none">
            Guia de Ocorrência Nº <?= htmlspecialchars($guide['number'] ?? '01') ?>
          </h2>
          <p class="text-[9px] font-bold text-gray-600 mt-1 uppercase tracking-[0.3em] font-sans">
            (DA ESCOLA PARA A SRE)
          </p>
        </div>
      </div>

      <div class="text-right flex flex-col gap-0.5 pt-0.5">
        <div class="text-[10px] font-bold text-gray-700 uppercase">
          <p class="bg-white px-2 py-0.5 border border-gray-900 rounded-xs text-[11px]">
            Mês/Ano Ref: <span class="text-gray-900 font-black"><?= htmlspecialchars($guide['monthRef']) ?></span>
          </p>
          <p class="mt-1 text-[11px] print:hidden">Página: 01 de 01</p>
        </div>
      </div>
    </div>

    <!-- Identificação da Escola -->
    <div class="mb-2 text-[12px] sm:text-[13px] font-black uppercase bg-gray-50 px-3 py-1.5 border border-gray-300">
      ESCOLA: <?= htmlspecialchars($school['name']) ?> | CÓDIGO: <?= htmlspecialchars($school['code']) ?> | MUNICÍPIO: <?= htmlspecialchars($school['municipality']) ?>
    </div>

    <p class="text-[11px] italic text-gray-600 mb-2">
      Encaminhamos a Guia de Ocorrência de <?= htmlspecialchars($guide['type']) ?>, com as informações abaixo relacionadas, para inclusão no SISAP.
    </p>

    <!-- Tabela Oficial de 14 Colunas -->
    <div class="overflow-x-auto">
      <table class="w-full border-collapse border border-gray-400 text-[11px] sm:text-[12px]">
        <thead>
          <tr class="bg-gray-100 text-gray-900 font-black uppercase text-center">
            <th class="border border-gray-400 py-1.5 px-2 w-[110px]">MASP</th>
            <th class="border border-gray-400 py-1.5 px-1 w-[36px]">ADM</th>
            <th class="border border-gray-400 py-1.5 px-2 w-[280px] text-left">NOME</th>
            <th class="border border-gray-400 py-1.5 px-1 w-[70px]">CARGO</th>
            <th class="border border-gray-400 p-0 w-[90px]">
              <div class="py-0.5 text-[11px] font-black border-b border-gray-400">CÓD.SIT</div>
              <div class="flex text-[10px]">
                <span class="flex-1 border-r border-gray-400 py-0.5">EXE</span>
                <span class="flex-1 py-0.5">AFA</span>
              </div>
            </th>
            <th class="border border-gray-400 py-1.5 px-2 min-w-[380px] text-left">INFORMAÇÕES</th>
            <th class="border border-gray-400 py-1.5 px-2 w-[200px] text-left">OBS.</th>
            <th class="border border-gray-400 py-1.5 px-2 w-[140px]">INSERIDO POR</th>
            <th class="border border-gray-400 py-1.5 px-2 w-[140px]">AÇÕES</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($records)): ?>
            <?php foreach ($records as $idx => $r): 
              $rId = $r['id'] ?? ('rec_' . $idx);
              $masp = formatMaspVisual($r['masp'] ?? '');
              $adm = $r['adm'] ?? '01';
              $nome = mb_strtoupper($r['nome'] ?? '');
              $cargo = mb_strtoupper($r['cargo'] ?? '');
              $exe = $r['codSitExe'] ?? '';
              $afa = $r['codSitAfa'] ?? '';
              $infoText = $r['informacoesText'] ?? '';
              $infoTable = $r['informacoesTable'] ?? [];
              $obs = $r['obs'] ?? '';
              $status = $r['status'] ?? '';
              $insertedBy = $r['insertedBy'] ?? '';
              $inclusionDate = $r['inclusionDate'] ?? '';
              $editedBy = $r['editedBy'] ?? '';
              $editDate = $r['editDate'] ?? '';
              $analyzedBy = $r['analyzedBy'] ?? '';
              $analysisDate = $r['analysisDate'] ?? '';
              $analysisEditedBy = $r['analysisEditedBy'] ?? '';
              $analysisEditDate = $r['analysisEditDate'] ?? '';
            ?>
            <tr class="hover:bg-blue-50/20 transition-colors">
              <td class="border border-gray-400 py-1.5 px-2 text-center font-mono font-bold whitespace-nowrap"><?= htmlspecialchars($masp) ?></td>
              <td class="border border-gray-400 py-1.5 px-1 text-center font-bold"><?= htmlspecialchars($adm) ?></td>
              <td class="border border-gray-400 py-1.5 px-2 font-bold uppercase"><?= htmlspecialchars($nome) ?></td>
              <td class="border border-gray-400 py-1.5 px-1 text-center font-bold text-gray-800"><?= htmlspecialchars($cargo) ?></td>
              <td class="border border-gray-400 p-0 text-center font-bold">
                <div class="flex h-full">
                  <div class="flex-1 border-r border-gray-400 py-1.5"><?= htmlspecialchars($exe) ?></div>
                  <div class="flex-1 py-1.5"><?= htmlspecialchars($afa) ?></div>
                </div>
              </td>
              <td class="border border-gray-400 py-1.5 px-2 leading-relaxed">
                <p class="whitespace-pre-wrap font-medium text-gray-900 mb-1"><?= htmlspecialchars($infoText) ?></p>

                <?php if (($isContratacao || $isCargaHoraria || $isMovimentacao) && !empty($infoTable)): 
                  $isSubAdm = false;
                  $upperCargo = mb_strtoupper($cargo);
                  if (str_contains($upperCargo, 'ATB') || str_contains($upperCargo, 'ASB') || str_contains($upperCargo, 'AEB') || $upperCargo === 'ANEA' || str_contains($upperCargo, 'EEB') || str_contains($upperCargo, 'ANEID')) {
                    $isSubAdm = true;
                  } else {
                    $hasModMat = false;
                    foreach ($infoTable as $st) {
                      if (!empty($st['modalidade']) || !empty($st['materia'])) {
                        $hasModMat = true;
                        break;
                      }
                    }
                    if (!$hasModMat) $isSubAdm = true;
                  }
                  $hasAejCols = (!empty($r['cargaHorariaData']['aejHoras']) && floatval($r['cargaHorariaData']['aejHoras']) > 0)
                             || (!empty($r['cargaHorariaData']['ecAejHoras']) && floatval($r['cargaHorariaData']['ecAejHoras']) > 0);
                  if (!$hasAejCols) {
                    foreach ($infoTable as $st) {
                      if (!empty($st['classif']) || !empty($st['ident'])) {
                        $hasAejCols = true;
                        break;
                      }
                    }
                  }
                ?>
                  <?php if ($isSubAdm): ?>
                    <!-- Tabela de 4 Colunas para Administrativo: Tipo, Nível, Horas, Turno (+ Classif./Ident. se AEJ) -->
                    <table class="w-full border-collapse border border-gray-400 text-[10px] mt-1 leading-tight">
                      <thead>
                        <tr class="bg-gray-100 font-bold text-center">
                          <th class="border border-gray-400 py-0.5 px-1">Tipo</th>
                          <th class="border border-gray-400 py-0.5 px-1">Nível</th>
                          <th class="border border-gray-400 py-0.5 px-1">Horas</th>
                          <th class="border border-gray-400 py-0.5 px-1">Turno</th>
                          <?php if ($hasAejCols): ?>
                            <th class="border border-gray-400 py-0.5 px-1">Classif.</th>
                            <th class="border border-gray-400 py-0.5 px-1">Ident.</th>
                          <?php endif; ?>
                        </tr>
                      </thead>
                      <tbody>
                        <?php foreach ($infoTable as $sub): ?>
                          <tr class="text-center font-medium">
                            <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['tipo'] ?? '') ?></td>
                            <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['nivel'] ?? '') ?></td>
                            <td class="border border-gray-400 py-0.5 px-1 font-bold"><?= htmlspecialchars($sub['aulas'] ?? '') ?></td>
                            <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['turno'] ?? '') ?></td>
                            <?php if ($hasAejCols): ?>
                              <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['classif'] ?? '') ?></td>
                              <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['ident'] ?? '') ?></td>
                            <?php endif; ?>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  <?php else: ?>
                    <!-- Tabela de 6 Colunas para Magistério / PEB (+ Classif./Ident. se AEJ) -->
                    <table class="w-full border-collapse border border-gray-400 text-[10px] mt-1 leading-tight">
                      <thead>
                        <tr class="bg-gray-100 font-bold text-center">
                          <th class="border border-gray-400 py-0.5 px-1">Tipo</th>
                          <th class="border border-gray-400 py-0.5 px-1">Nível</th>
                          <th class="border border-gray-400 py-0.5 px-1">Modalidade</th>
                          <th class="border border-gray-400 py-0.5 px-1">Matéria</th>
                          <th class="border border-gray-400 py-0.5 px-1">Aulas</th>
                          <th class="border border-gray-400 py-0.5 px-1">Turno</th>
                          <?php if ($hasAejCols): ?>
                            <th class="border border-gray-400 py-0.5 px-1">Classif.</th>
                            <th class="border border-gray-400 py-0.5 px-1">Ident.</th>
                          <?php endif; ?>
                        </tr>
                      </thead>
                      <tbody>
                        <?php foreach ($infoTable as $sub): ?>
                          <tr class="text-center font-medium">
                            <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['tipo'] ?? '') ?></td>
                            <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['nivel'] ?? '') ?></td>
                            <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['modalidade'] ?? '') ?></td>
                            <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['materia'] ?? '') ?></td>
                            <td class="border border-gray-400 py-0.5 px-1 font-bold"><?= htmlspecialchars($sub['aulas'] ?? '') ?></td>
                            <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['turno'] ?? '') ?></td>
                            <?php if ($hasAejCols): ?>
                              <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['classif'] ?? '') ?></td>
                              <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['ident'] ?? '') ?></td>
                            <?php endif; ?>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  <?php endif; ?>
                <?php endif; ?>
              </td>
              <td class="border border-gray-400 py-1.5 px-2 italic text-blue-700 font-medium">
                <?= htmlspecialchars($obs) ?>
              </td>
              <td class="border border-gray-400 py-1.5 px-2 text-center text-[10px]">
                <div class="font-bold text-gray-800"><?= htmlspecialchars(strtolower($insertedBy)) ?></div>
                <div class="text-gray-500 font-semibold mt-0.5"><?= htmlspecialchars($inclusionDate) ?></div>

                <?php if (!empty($editedBy)): ?>
                  <div class="mt-1.5 pt-1 border-t border-dashed border-gray-300">
                    <span class="text-[9px] text-gray-500 font-semibold uppercase tracking-wider block">Alterado por:</span>
                    <div class="font-bold text-gray-800"><?= htmlspecialchars(strtolower($editedBy)) ?></div>
                    <div class="text-gray-500 font-semibold mt-0.5"><?= htmlspecialchars($editDate) ?></div>
                  </div>
                <?php endif; ?>

                <!-- Ações de Edição e Exclusão para Escola/Diretor/Admin (ou Taxador apenas na ESCOLA TESTE 1) -->
                <?php $isAnalyzedLocked = (trim((string)$status) !== '') && ($userRole !== 'Administrador'); ?>
                <div class="mt-2 flex items-center justify-center gap-2 print:hidden">
                  <?php if ($canEditGuideRecords): ?>
                    <?php if ($isAnalyzedLocked): ?>
                      <span
                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-gray-100 text-gray-500 border border-gray-200 text-[9px] font-bold cursor-not-allowed"
                        title="Registro analisado pelo taxador. Solicite ao taxador que retire a marcação para editar ou excluir."
                      >
                        <?= icon('lock', 11) ?>
                        <span>Bloqueado</span>
                      </span>
                    <?php else: ?>
                      <button 
                        type="button" 
                        onclick="openEditRecordModal(<?= jsAttrArg($r) ?>)" 
                        class="text-blue-600 hover:text-blue-800 p-1" 
                        title="Editar Registro"
                      >
                        <?= icon('pencil', 15) ?>
                      </button>
                      <button 
                        type="button" 
                        onclick="deleteRecord(<?= jsAttrArg((string)$rId) ?>)" 
                        class="text-red-600 hover:text-red-800 p-1" 
                        title="Excluir Registro"
                      >
                        <?= icon('trash-2', 15) ?>
                      </button>
                    <?php endif; ?>
                  <?php endif; ?>
                </div>
              </td>
              <td class="border border-gray-400 py-1.5 px-2 text-center">
                <div class="flex flex-col items-center gap-1">
                  <?php if ($status): ?>
                    <?php 
                      $statusClass = 'bg-gray-100 text-gray-800 border-gray-300';
                      $statusLower = mb_strtolower(trim($status));
                      $matchedColor = null;
                      foreach ($guiasAnalysisOptions as $gOpt) {
                          if (mb_strtolower(trim($gOpt['label'] ?? '')) === $statusLower) {
                              $matchedColor = $gOpt['color'] ?? 'gray';
                              break;
                          }
                      }
                      if ($matchedColor) {
                          $c = getStatusColorClass($matchedColor);
                          $statusClass = $c['badge'];
                      } elseif ($status === 'Taxado') $statusClass = 'bg-emerald-100 text-emerald-950 border-emerald-300';
                      elseif ($status === 'Pendente - Corrigir e Reenviar') $statusClass = 'bg-red-100 text-red-950 border-red-300';
                      elseif ($status === 'Não Trabalhado - Reenviar') $statusClass = 'bg-amber-100 text-amber-950 border-amber-300';
                      elseif ($status === 'Doc. Duplicidade') $statusClass = 'bg-purple-100 text-purple-950 border-purple-300';
                      elseif ($status === 'Nada a Ser Taxado') $statusClass = 'bg-gray-100 text-gray-800 border-gray-300';
                    ?>
                    <span class="px-2 py-0.5 rounded text-[9px] font-black uppercase border <?= $statusClass ?>">
                      <?= htmlspecialchars($status) ?>
                    </span>
                    <?php if ($analyzedBy): ?>
                      <span class="text-[9px] text-gray-500 font-semibold leading-tight block" style="font-size: 9px; line-height: 1.25;">
                        Por: <?= htmlspecialchars(strtolower($analyzedBy)) ?><br/><?= htmlspecialchars($analysisDate) ?>
                      </span>
                      <?php if (!empty($analysisEditedBy)): ?>
                        <span class="text-[9px] text-amber-700 font-semibold leading-tight mt-0.5 block" style="font-size: 9px; line-height: 1.25;">
                          Alt: <?= htmlspecialchars(strtolower($analysisEditedBy)) ?><br/><?= htmlspecialchars($analysisEditDate) ?>
                        </span>
                      <?php endif; ?>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="text-[10px] text-gray-400 font-semibold italic">Não analisado</span>
                  <?php endif; ?>

                  <!-- Botão de Análise para Taxador e Admin -->
                  <?php if ($isAdminOrTaxador && empty($guide['isArchived'])): ?>
                    <button 
                      type="button" 
                      onclick="openAnalysisModal(<?= jsAttrArg((string)$rId) ?>, <?= jsAttrArg((string)$status) ?>, <?= jsAttrArg((string)$obs) ?>)"
                      class="mt-1 px-2.5 py-1 bg-blue-50 hover:bg-blue-100 text-blue-700 rounded-lg text-[10px] font-bold border border-blue-200 transition print:hidden flex items-center gap-1"
                    >
                      <?= icon('search', 12) ?>
                      <span>Analisar</span>
                    </button>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="9" class="border border-gray-400 p-8 text-center text-gray-400 italic">
                <?= $canEditGuideRecords ? 'Nenhum registro inserido nesta guia até o momento. Clique no botão "Inserir Novo Registro" abaixo para começar.' : 'Nenhum registro inserido nesta guia até o momento.' ?>
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- Barra de Ações Rápidas (Abaixo da Tabela) -->
    <div class="mt-4 flex flex-wrap justify-between items-center gap-4 print:hidden">
      <div class="flex flex-wrap gap-3">
        <?php if ($canEditGuideRecords): ?>
          <button 
            type="button" 
            onclick="openNewRecordModal()"
            class="flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold text-xs shadow-xs transition"
          >
            <?= icon('plus', 16) ?>
            <span>Inserir Novo Registro</span>
          </button>
        <?php endif; ?>

        <!-- Botão Assinar Digitalmente para Diretor ou Administrador -->
        <?php if (empty($guide['signature']) && $isDiretor && count($records) > 0): ?>
          <button 
            type="button" 
            onclick="signGuideDigital()"
            class="flex items-center gap-2 px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold text-xs shadow-xs transition"
          >
            <?= icon('shield-check', 16) ?>
            <span>Assinar Digitalmente (Diretor)</span>
          </button>
        <?php endif; ?>

        <?php if (!empty($guide['signature']) && $isAdminOrTaxador && empty($guide['isArchived'])): ?>
          <button 
            type="button" 
            onclick="archiveGuideMonth()"
            class="flex items-center gap-2 px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white rounded-xl font-bold text-xs shadow-xs transition"
          >
            <?= icon('lock', 16) ?>
            <span>Finalizar e Arquivar Mês</span>
          </button>
        <?php endif; ?>
      </div>

      <div class="flex items-center gap-2 px-3.5 py-1.5 bg-blue-50 text-blue-800 rounded-xl border border-blue-200 text-xs font-bold">
        <?= icon('shield-check', 15) ?>
        <span>Guia Oficial Armazenada no SISAP</span>
      </div>
    </div>

    <!-- Rodapé Oficial de Assinaturas e Carimbos -->
    <div class="mt-6 pt-4 border-t border-gray-300 text-[11px] sm:text-[12px]">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-3">
        <p>NOME E MASP LEGÍVEL DO DIRETOR: <strong class="font-bold text-gray-900"><?= htmlspecialchars($guide['directorName'] ?? ($guide['signature']['userName'] ?? ($school['directorName'] ?? 'Não informado'))) ?> &bull; <?= htmlspecialchars(formatMaspVisual($guide['directorMasp'] ?? ($guide['signature']['masp'] ?? ($school['directorMasp'] ?? '')))) ?> &bull; DATA: <?= htmlspecialchars($guide['date'] ?? date('d/m/Y')) ?></strong></p>
        <p>RESPONSÁVEL PELO PREENCHIMENTO: <strong class="font-bold text-gray-900"><?= htmlspecialchars($guide['responsibleName'] ?? 'Secretaria') ?> &bull; <?= htmlspecialchars(formatMaspVisual($guide['responsibleMasp'] ?? '')) ?> &bull; DATA: <?= htmlspecialchars($guide['date'] ?? date('d/m/Y')) ?></strong></p>
      </div>

      <div class="mt-4 flex items-center">
        <div class="flex-1 flex items-center gap-4">
          <span class="whitespace-nowrap font-bold text-gray-700">ASSINATURA DO DIRETOR COM CARIMBO:</span>
          <div class="flex-1 border-b border-gray-400 min-h-[48px] flex items-center relative">
            <?php if (!empty($guide['signature'])): 
              $sig = $guide['signature'];
              $sigMasp = !empty($sig['masp']) ? $sig['masp'] : (!empty($guide['directorMasp']) ? $guide['directorMasp'] : ($school['directorMasp'] ?? ''));
            ?>
              <div class="flex items-center gap-8 py-2">
                <!-- Selo de Assinatura Digital Certificada -->
                <div class="border-2 border-blue-600 rounded-2xl p-3 bg-blue-50/90 flex items-center gap-3.5 min-w-[310px] shadow-sm">
                  <div class="bg-blue-600 p-2.5 rounded-xl text-white">
                    <?= icon('shield-check', 22) ?>
                  </div>
                  <div>
                    <p class="text-[8px] font-black uppercase text-blue-800 tracking-wider">Documento Assinado Digitalmente</p>
                    <p class="text-[12px] font-black text-gray-950 leading-tight"><?= htmlspecialchars($sig['userName'] ?? 'Diretor') ?></p>
                    <?php if (!empty($sigMasp)): ?>
                    <p class="text-[9px] font-black text-blue-950 leading-tight mt-0.5">MASP: <?= htmlspecialchars(formatMaspVisual($sigMasp)) ?></p>
                    <?php endif; ?>
                    <p class="text-[8px] font-bold text-gray-700 italic"><?= htmlspecialchars(strtolower($sig['email'] ?? ($sig['userEmail'] ?? ''))) ?></p>
                    <p class="text-[8px] font-black text-blue-900 mt-0.5">
                      <?= htmlspecialchars($sig['role'] ?? 'Diretor') ?> &bull; <?= htmlspecialchars($sig['date'] ?? date('d/m/Y')) ?>
                    </p>
                  </div>
                </div>

                <!-- QR Code Oficial de Validação -->
                <div class="border border-gray-300 p-1.5 bg-white rounded-xl shadow-2xs flex flex-col items-center">
                  <div id="qrcodeBox" class="w-20 h-20"></div>
                  <p class="text-[7px] text-gray-500 font-mono font-bold mt-1 uppercase tracking-tighter">
                    <?= htmlspecialchars($guideVerificationCode) ?>
                  </p>
                </div>
              </div>
            <?php else: ?>
              <span class="text-gray-300 tracking-tighter w-full block">_________________________________________________________________________________________________________</span>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>

  </div>

</div>

<!-- Modal: Inserir / Editar Registro Oficial (Fiel ao Modelo da Guia) -->
<?php require_once __DIR__ . '/guide/modal_record.php'; ?>

<!-- Modal: Análise do Taxador -->
<div 
  id="modalAnalysis" 
  class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 font-sans"
  style="display: none;"
>
  <!-- Backdrop com clique para fechar -->
  <div 
    onclick="closeAnalysisModal()" 
    class="fixed inset-0 bg-black/50 backdrop-blur-xs transition-opacity cursor-pointer"
  ></div>

  <!-- Janela do Modal (z-10 relative) -->
  <div 
    class="relative bg-white rounded-3xl max-w-md w-full shadow-2xl border border-gray-200 overflow-hidden z-10 animate-in fade-in zoom-in duration-200"
    onclick="event.stopPropagation()"
  >
    <div class="p-5 border-b border-gray-150 flex items-center justify-between bg-blue-50/50">
      <div class="flex items-center gap-2.5">
        <div class="w-8 h-8 rounded-lg bg-blue-600 text-white flex items-center justify-center">
          <?= icon('search', 16) ?>
        </div>
        <h3 class="text-sm font-black text-gray-900 uppercase tracking-tight">Análise da Ocorrência</h3>
      </div>
      <button type="button" onclick="closeAnalysisModal()" class="text-gray-400 hover:text-gray-700 p-1 rounded-lg cursor-pointer">
        <?= icon('x', 18) ?>
      </button>
    </div>

    <form onsubmit="saveAnalysis(event)" class="p-5 space-y-4 text-xs">
      <input type="hidden" id="analysis_rec_id" value="" />
      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Status da Taxação</label>
        <select id="analysis_status" class="w-full p-2.5 border rounded-xl bg-gray-50 font-bold text-xs">
          <option value="">-- Sem status (Não analisado) --</option>
          <?php foreach ($guiasAnalysisOptions as $opt): 
              $lbl = is_array($opt) ? ($opt['label'] ?? '') : (string)$opt;
              if (!$lbl) continue;
          ?>
            <option value="<?= htmlspecialchars($lbl) ?>"><?= htmlspecialchars($lbl) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Parecer / Anotação da Taxação</label>
        <textarea id="analysis_obs" rows="3" placeholder="Instruções de correção ou anotações oficiais..." class="w-full p-2.5 border rounded-xl bg-gray-50 text-xs"></textarea>
      </div>

      <div class="pt-3 border-t border-gray-150 flex justify-end gap-2">
        <button type="button" onclick="closeAnalysisModal()" class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-xl font-bold text-xs">Cancelar</button>
        <button type="submit" class="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold text-xs shadow-sm">Salvar Análise</button>
      </div>
    </form>
  </div>
</div>

<!-- Script do QR Code e Lógica de Edição/Assinatura da Guia -->
<script src="assets/js/qrcode.min.js"></script>
<script>
let currentZoom = 1;
function adjustZoom(delta) {
  currentZoom = Math.min(1.5, Math.max(0.6, currentZoom + delta));
  const container = document.getElementById('guidePrintContainer');
  if (container) {
    container.style.transform = 'scale(' + currentZoom + ')';
    container.style.width = (100 / currentZoom) + '%';
  }
  const label = document.getElementById('zoomLabel');
  if (label) {
    label.innerText = Math.round(currentZoom * 100) + '%';
  }
}

// Garante que o zoom na tela não distorça a impressão da folha final
window.addEventListener('beforeprint', function() {
  const container = document.getElementById('guidePrintContainer');
  if (container) {
    container.dataset.prevTransform = container.style.transform || '';
    container.dataset.prevWidth = container.style.width || '';
    container.style.transform = 'none';
    container.style.width = '100%';
  }
});

window.addEventListener('afterprint', function() {
  const container = document.getElementById('guidePrintContainer');
  if (container && container.dataset.prevTransform !== undefined) {
    container.style.transform = container.dataset.prevTransform;
    container.style.width = container.dataset.prevWidth;
  }
});

// Renderiza QR Code oficial se a guia estiver assinada
window.addEventListener('DOMContentLoaded', function() {
  const qrBox = document.getElementById('qrcodeBox');
  if (qrBox && window.QRCode) {
    new QRCode(qrBox, {
      text: <?= json_encode($guideVerificationUrl) ?>,
      width: 80,
      height: 80,
      correctLevel: QRCode.CorrectLevel.H
    });
  }
});

</script>
<script type="module">
  import { parseQiPdf, parseQiItems } from './assets/js/qiParser.js?v=<?= filemtime(__DIR__ . '/../assets/js/qiParser.js') ?>';
  window.parseQiPdf = parseQiPdf;
  window.parseQiItems = parseQiItems;
</script>
<?php require_once __DIR__ . '/guide/guide_modal_js.php'; ?>
<script>

async function deleteRecord(recordId) {
  const confirmed = await showAppConfirm(
    'Deseja realmente EXCLUIR este registro da guia de ocorrência?\n\nEsta alteração será salva no histórico da escola.',
    'Excluir Registro',
    'danger',
    'Sim, Excluir',
    'Cancelar'
  );
  if (!confirmed) return;
  const guideId = <?= json_encode($guide['id']) ?>;
  try {
    const res = await fetch(`api/guides/${guideId}/records/${recordId}`, {
      method: 'DELETE'
    });
    const data = await res.json();
    if (data.ok) {
      await showAppAlert('Registro excluído com sucesso da guia.', 'Registro Excluído', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao excluir registro.', 'Erro ao Excluir', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao excluir registro.', 'Erro de Conexão', 'error');
  }
}

function openAnalysisModal(recId, status, obs) {
  document.getElementById('analysis_rec_id').value = recId;
  document.getElementById('analysis_status').value = status || '';
  document.getElementById('analysis_obs').value = obs || '';
  const m = document.getElementById('modalAnalysis');
  if (m) {
    m.classList.remove('hidden');
    m.classList.add('flex');
    m.style.display = 'flex';
  }
}

function closeAnalysisModal() {
  const m = document.getElementById('modalAnalysis');
  if (m) {
    m.classList.add('hidden');
    m.classList.remove('flex');
    m.style.display = 'none';
  }
}

async function saveAnalysis(e) {
  e.preventDefault();
  const guideId = <?= json_encode($guide['id']) ?>;
  const recId = document.getElementById('analysis_rec_id').value;
  const payload = {
    status: document.getElementById('analysis_status').value,
    obs: document.getElementById('analysis_obs').value
  };

  try {
    const res = await fetch(`api/guides/${guideId}/records/${recId}/analyze`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const data = await res.json();
    if (data.ok) {
      closeAnalysisModal();
      await showAppAlert('Análise do inspetor/taxador registrada com sucesso!', 'Análise Concluída', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao registrar análise.', 'Erro', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao registrar análise.', 'Erro de Conexão', 'error');
  }
}

async function signGuideDigital() {
  const confirmed = await showAppConfirm(
    'Confirma a assinatura digital oficial desta Guia de Ocorrência como Diretor Escolar?\n\nApós assinar, será gerado o hash criptográfico e QR Code de autenticidade oficial.',
    'Assinatura Digital Oficial',
    'info',
    'Confirmar Assinatura Digital',
    'Cancelar'
  );
  if (!confirmed) return;
  const guideId = <?= json_encode($guide['id']) ?>;
  try {
    const res = await fetch(`api/guides/${guideId}/sign`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({})
    });
    const data = await res.json();
    if (data.ok) {
      await showAppAlert('Guia de Ocorrência assinada digitalmente com sucesso!', 'Assinatura Concluída', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao assinar guia.', 'Erro na Assinatura', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao assinar guia.', 'Erro de Conexão', 'error');
  }
}

async function archiveGuideMonth() {
  const confirmed = await showAppConfirm(
    'Deseja finalizar e arquivar este mês de ocorrências?\n\nApós arquivada, a guia fica protegida para histórico permanente de taxação.',
    'Arquivar Guia Mensal',
    'warning',
    'Sim, Arquivar Guia',
    'Cancelar'
  );
  if (!confirmed) return;
  const guideId = <?= json_encode($guide['id']) ?>;
  try {
    const res = await fetch(`api/guides/${guideId}/archive`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ isArchived: true })
    });
    const data = await res.json();
    if (data.ok) {
      await showAppAlert('Mês arquivado com sucesso no histórico da escola!', 'Guia Arquivada', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao arquivar guia.', 'Erro ao Arquivar', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao arquivar guia.', 'Erro de Conexão', 'error');
  }
}
</script>
