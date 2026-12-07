<?php
/**
 * SISAP - Painel da Escola Selecionada (PHP)
 * Exibição das 6 Guias Oficiais de Ocorrência, Seletor de Mês e Arquivo de Taxação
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

$schoolCode = trim($_GET['code'] ?? '');
if (!$schoolCode) {
    header('Location: index.php?view=schools');
    exit;
}

$school = getSchool($schoolCode);
if (!$school) {
    echo '<div class="p-8 text-center"><p class="text-red-500 font-bold">Escola não encontrada.</p><a href="index.php?view=schools" class="mt-4 inline-block px-4 py-2 bg-blue-600 text-white rounded-xl">Voltar</a></div>';
    exit;
}

$userRole = $currentUser['role'] ?? 'Escola';
if ($userRole === 'Apoio SISAP') {
    header('Location: index.php?view=taxacao');
    exit;
}
if (!in_array($userRole, ['Administrador', 'Apoio Admin'])) {
    $userSchools = getUserAssignedSchoolCodes($currentUser);
    if (!in_array(strval($schoolCode), $userSchools)) {
        echo '<div class="p-8 text-center"><p class="text-red-500 font-bold">Você não tem permissão para acessar o painel desta escola.</p><a href="index.php?view=schools" class="mt-4 inline-block px-4 py-2 bg-blue-600 text-white rounded-xl">Voltar</a></div>';
        exit;
    }
}

// Configurações globais e mês de referência da taxação vigente
$globalSettings = getDocument('settings', 'global') ?? [];
$systemBlocked = !empty($globalSettings['data']['systemBlocked']);
$globalMonthRef = $globalSettings['data']['monthRef'] ?? '2026-10';
if (preg_match('/^(\d{4})-(\d{2})$/', $globalMonthRef, $m)) {
    $currentRefMonthYear = $m[2] . '/' . $m[1];
} else {
    $currentRefMonthYear = '10/2026';
}

// Aba ativa: 'current' (Guias para Preenchimento) ou 'archive' (Arquivo de Taxação)
$activeTab = $_GET['tab'] ?? 'current';

// Na tela inicial (guias para preenchimento), o mês é SEMPRE a taxação vigente
$selectedMonth = $currentRefMonthYear;

// Função auxiliar para exibição de nomes dos meses
if (!function_exists('formatMonthRefLabel')) {
    function formatMonthRefLabel(string $monthRef): string {
        if (!$monthRef || $monthRef === 'Sem Referência') return 'Sem Referência';
        $parts = explode('/', $monthRef);
        if (count($parts) !== 2) return $monthRef;
        [$m, $y] = $parts;
        $monthNames = [
            '01' => 'Janeiro', '02' => 'Fevereiro', '03' => 'Março',
            '04' => 'Abril', '05' => 'Maio', '06' => 'Junho',
            '07' => 'Julho', '08' => 'Agosto', '09' => 'Setembro',
            '10' => 'Outubro', '11' => 'Novembro', '12' => 'Dezembro'
        ];
        $name = $monthNames[$m] ?? $m;
        return "{$name} de {$y}";
    }
}

// Busca todas as guias da escola
$schoolGuides = [];
$schoolAllGuides = [];
$guidesDocs = listDocuments('guides');

foreach ($guidesDocs as $gDoc) {
    $g = $gDoc['data'] ?? $gDoc;
    $g['id'] = $gDoc['id'] ?? ($g['id'] ?? '');
    $gSchoolCode = !empty($g['schoolCode']) ? strval($g['schoolCode']) : strval($g['school']['code'] ?? '');

    if ($gSchoolCode === strval($schoolCode)) {
        if (empty($g['records']) && !empty($g['id'])) {
            $g['records'] = getGuideRecords($g['id']);
        }
        $schoolAllGuides[] = $g;
        // Na aba de preenchimento, apenas guias ativas da taxação atual
        if (($g['monthRef'] ?? '') === $currentRefMonthYear && empty($g['isArchived'])) {
            $gTypeKey = $g['type'] ?? '';
            if (!isset($schoolGuides[$gTypeKey])) {
                $schoolGuides[$gTypeKey] = $g;
            } else {
                $existingCount = count($schoolGuides[$gTypeKey]['records'] ?? []);
                $newCount = count($g['records'] ?? []);
                // Prioriza sempre a guia com registros
                if ($newCount > $existingCount) {
                    $schoolGuides[$gTypeKey] = $g;
                } elseif ($newCount === $existingCount && !empty($g['signature']) && empty($schoolGuides[$gTypeKey]['signature'])) {
                    $schoolGuides[$gTypeKey] = $g;
                }
            }
        }
    }
}

// Tipos oficiais de guias
$guideTypesList = [
    [
        'type' => 'Contratações',
        'icon' => 'users',
        'color' => 'bg-blue-600',
        'desc' => 'Preencher guia de contratações.'
    ],
    [
        'type' => 'Faltas',
        'icon' => 'x',
        'color' => 'bg-rose-500',
        'desc' => 'Preencher guia de faltas.'
    ],
    [
        'type' => 'Movimentações',
        'icon' => 'arrow-left-right',
        'color' => 'bg-indigo-600',
        'desc' => 'Preencher guia de movimentações.'
    ],
    [
        'type' => 'Afastamentos',
        'icon' => 'clock',
        'color' => 'bg-orange-500',
        'desc' => 'Preencher guia de afastamentos.'
    ],
    [
        'type' => 'Alteração de Carga horária',
        'icon' => 'calendar',
        'color' => 'bg-emerald-600',
        'desc' => 'Preencher guia de alteração de carga horária.'
    ],
    [
        'type' => 'Outras Situações',
        'icon' => 'more-horizontal',
        'color' => 'bg-sky-500',
        'bg_style' => 'background: linear-gradient(180deg, #0ea5e9 0%, #0284c7 100%);',
        'desc' => 'Preencher guia de outras situações.'
    ]
];

$userRole = $currentUser['role'] ?? 'Escola';
$isAdminOrTaxador = in_array($userRole, ['Administrador', 'Taxador']);

// Diretor responsável
$directorName = $school['directorName'] ?? 'Nenhum Diretor Atribuído';
$directorMasp = $school['directorMasp'] ?? '';
?>

<div class="max-w-[1920px] mx-auto p-4 sm:p-8 w-full">

  <!-- Alerta de Bloqueio se aplicável -->
  <?php if ($systemBlocked): ?>
  <div class="mb-6 p-4 bg-amber-50 border border-amber-200 rounded-2xl flex items-start gap-3.5 text-amber-900 shadow-xs">
    <div class="text-amber-600 mt-0.5 shrink-0"><?= icon('shield', 20) ?></div>
    <div>
      <span class="font-bold text-xs sm:text-sm block mb-0.5">Período de Novos Lançamentos Encerrado</span>
      <span class="text-xs text-amber-700">
        A taxação para o período atual está em fechamento. Novas guias estão bloqueadas, mas a edição e correção de registros existentes continuam permitidas.
      </span>
    </div>
  </div>
  <?php endif; ?>

  <!-- Banner Superior da Escola -->
  <div class="bg-white border border-gray-200 rounded-2xl p-4 sm:p-5 shadow-2xs mb-5">
    <!-- Barra Superior: Navegação, Metadados e Ações Rápidas -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-gray-100">
      <div class="flex items-center gap-2.5">
        <a href="index.php?view=schools" class="p-2 bg-gray-50 hover:bg-gray-100 border border-gray-200 rounded-xl text-gray-600 hover:text-blue-600 transition shadow-2xs flex items-center gap-1.5 text-xs font-bold" title="Voltar para a Lista de Escolas">
          <?= icon('arrow-left', 15) ?>
          <span>Voltar às Escolas</span>
        </a>
        <span class="text-xs font-mono font-black uppercase px-2 py-0.5 bg-blue-50 text-blue-700 rounded-lg border border-blue-200">
          CÓD: <?= htmlspecialchars($school['code']) ?>
        </span>
        <span class="text-xs font-bold uppercase px-2 py-0.5 bg-gray-100 text-gray-600 rounded-lg">
          <?= htmlspecialchars($school['municipality']) ?>
        </span>
      </div>

      <div class="flex items-center gap-2.5">
        <div class="bg-gray-50 border border-gray-200 px-3 py-1 rounded-xl flex items-center gap-2 shadow-2xs">
          <span class="text-[11px] font-bold uppercase text-gray-500">Taxação Vigente:</span>
          <span class="font-black text-xs text-blue-700 bg-white px-2 py-0.5 rounded-lg border border-gray-200 shadow-2xs">
            <?= htmlspecialchars($currentRefMonthYear) ?>
          </span>
        </div>

        <button type="button" onclick="window.location.reload()" class="px-3 py-1.5 bg-white border border-gray-200 hover:border-gray-300 hover:bg-gray-50 text-gray-700 rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-2xs cursor-pointer" title="Atualizar guias da escola">
          <?= icon('refresh-cw', 15) ?>
          <span>Atualizar</span>
        </button>

        <a href="index.php?view=escala_ferias&school=<?= urlencode($school['code']) ?>" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-xs" title="Escala de Férias Regulamentares">
          <?= icon('calendar-days', 15) ?>
          <span>Escala de Férias</span>
        </a>

        <a href="index.php?view=taxacao" class="px-3 py-1.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-xs" title="App Taxação">
          <?= icon('currency-real', 15) ?>
          <span>App Taxação</span>
        </a>
      </div>
    </div>

    <!-- Nome da Escola em Destaque Totalmente Horizontal (Mais compacto) -->
    <div class="py-2.5 sm:py-3">
      <h1 class="text-xl sm:text-2xl font-black text-gray-900 tracking-tight leading-tight w-full">
        <?= htmlspecialchars($school['name']) ?>
      </h1>
    </div>

    <!-- Barra Inferior: Responsáveis (Diretor, Taxador e Inspetor - Mais compacta) -->
    <div class="pt-2.5 border-t border-gray-100 flex flex-wrap items-center gap-5 sm:gap-8 text-xs">
      <div>
        <span class="text-gray-400 uppercase text-[9px] font-black block leading-tight">Diretor(a) Escolar</span>
        <span class="font-bold text-gray-800 text-xs sm:text-[13px] leading-tight"><?= htmlspecialchars($directorName) ?></span>
        <?php if (!empty($directorMasp)): ?>
          <span class="font-mono text-gray-500 text-[11px] ml-1">(MASP: <?= htmlspecialchars($directorMasp) ?>)</span>
        <?php endif; ?>
      </div>

      <div class="h-5 w-px bg-gray-200 hidden sm:block"></div>

      <div>
        <span class="text-gray-400 uppercase text-[9px] font-black block leading-tight">Taxador Responsável</span>
        <?php 
          $txNames = [];
          foreach ($school['assignedTaxadores'] ?? [] as $tx) {
              $txNames[] = htmlspecialchars($tx['name']);
          }
        ?>
        <span class="font-bold text-sky-800 text-xs sm:text-[13px] leading-tight"><?= !empty($txNames) ? implode(', ', $txNames) : '<em class="text-gray-400 font-normal">Nenhum atribuído</em>' ?></span>
      </div>

      <div class="h-5 w-px bg-gray-200 hidden sm:block"></div>

      <div>
        <span class="text-gray-400 uppercase text-[9px] font-black block leading-tight">Inspetor(a) Escolar</span>
        <?php 
          $inspList = [];
          foreach ($school['assignedInspectors'] ?? [] as $insp) {
              $nameStr = htmlspecialchars($insp['name']);
              if (!empty($insp['masp'])) {
                  $nameStr .= ' <span class="font-mono text-gray-400 text-[11px]">(MASP: ' . htmlspecialchars($insp['masp']) . ')</span>';
              }
              $inspList[] = $nameStr;
          }
        ?>
        <span class="font-bold text-indigo-800 text-xs sm:text-[13px] leading-tight"><?= !empty($inspList) ? implode(', ', $inspList) : '<em class="text-gray-400 font-normal">Nenhum atribuído</em>' ?></span>
      </div>
    </div>
  </div>

  <!-- Abas de Navegação: Guias Ativas vs Arquivo de Taxação -->
  <div class="mb-5 flex gap-6 sm:gap-8 border-b border-gray-200">
    <a 
      href="index.php?view=school&code=<?= urlencode($schoolCode) ?>&tab=current"
      class="pb-3 px-2 font-black text-sm transition-all relative <?= $activeTab === 'current' ? 'text-blue-600 border-b-2 border-blue-600' : 'text-gray-400 hover:text-gray-600' ?>"
    >
      Guias para Preenchimento (<?= htmlspecialchars($currentRefMonthYear) ?>)
    </a>
    <a 
      href="index.php?view=school&code=<?= urlencode($schoolCode) ?>&tab=archive"
      class="pb-3 px-2 font-black text-sm transition-all relative <?= $activeTab === 'archive' ? 'text-blue-600 border-b-2 border-blue-600' : 'text-gray-400 hover:text-gray-600' ?>"
    >
      Arquivo de Taxação (<?= htmlspecialchars($school['name']) ?>)
    </a>
  </div>

  <?php if ($activeTab === 'current'): ?>

  <?php
    // Identifica guias deste período com registros mas sem assinatura do diretor
    $unsignedGuides = [];
    foreach ($guideTypesList as $gDef) {
        $t = $gDef['type'];
        $g = $schoolGuides[$t] ?? null;
        if ($g && !empty($g['records']) && count($g['records']) > 0 && empty($g['signature'])) {
            $unsignedGuides[] = [
                'type' => $t,
                'id' => $g['id'] ?? '',
                'monthRef' => $g['monthRef'] ?? $currentRefMonthYear,
                'count' => count($g['records'])
            ];
        }
    }
  ?>

  <!-- Banner: Atenção Diretor - Guias Aguardando Assinatura -->
  <?php if (!empty($unsignedGuides)): ?>
  <div class="mb-8 p-4 sm:p-5 bg-indigo-50/70 border border-indigo-200/80 rounded-2xl flex flex-col md:flex-row md:items-center justify-between gap-4 shadow-xs">
    <div class="flex items-start sm:items-center gap-3.5">
      <div class="w-10 h-10 rounded-xl bg-indigo-600 text-white flex items-center justify-center shrink-0 shadow-xs">
        <?= icon('file-text', 20) ?>
      </div>
      <div>
        <h4 class="text-xs sm:text-sm font-black uppercase text-indigo-950 tracking-wide">
          ATENÇÃO DIRETOR: <?= count($unsignedGuides) ?> <?= count($unsignedGuides) === 1 ? 'GUIA AGUARDANDO ASSINATURA' : 'GUIAS AGUARDANDO ASSINATURA' ?> NESTA ESCOLA
        </h4>
        <p class="text-xs text-indigo-700 font-medium">
          Existem ocorrências cadastradas pela secretaria prontas para sua conferência e homologação digital.
        </p>
      </div>
    </div>
    
    <div class="flex flex-wrap items-center gap-2">
      <?php foreach ($unsignedGuides as $ug): 
        $ugUrl = "index.php?view=guide&type=" . urlencode($ug['type']) . "&school=" . urlencode($schoolCode) . "&month=" . urlencode($ug['monthRef']) . (!empty($ug['id']) ? '&id=' . urlencode($ug['id']) : '');
      ?>
        <a 
          href="<?= $ugUrl ?>"
          class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 active:scale-[0.98] text-white text-xs font-bold rounded-xl shadow-xs transition"
        >
          <?= icon('pen-tool', 14) ?>
          <span><?= htmlspecialchars($ug['type']) ?> (<?= htmlspecialchars($ug['monthRef']) ?>)</span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <style>
  .guide-card-red {
    background-color: #fee2e2 !important;
    border: 2px solid #ef4444 !important;
    box-shadow: 0 4px 14px rgba(239, 68, 68, 0.12) !important;
  }
  .guide-card-red:hover {
    border-color: #dc2626 !important;
    box-shadow: 0 8px 24px rgba(239, 68, 68, 0.2) !important;
  }
  .guide-card-yellow {
    background-color: #fef9c3 !important;
    border: 2px solid #eab308 !important;
    box-shadow: 0 4px 14px rgba(234, 179, 8, 0.12) !important;
  }
  .guide-card-yellow:hover {
    border-color: #ca8a04 !important;
    box-shadow: 0 8px 24px rgba(234, 179, 8, 0.2) !important;
  }
  .guide-card-green {
    background-color: #dcfce7 !important;
    border: 2px solid #10b981 !important;
    box-shadow: 0 4px 14px rgba(16, 185, 129, 0.12) !important;
  }
  .guide-card-green:hover {
    border-color: #059669 !important;
    box-shadow: 0 8px 24px rgba(16, 185, 129, 0.2) !important;
  }
  .guide-card-empty {
    background-color: #ffffff !important;
    border: 1px solid #e5e7eb !important;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05) !important;
  }
  .guide-card-empty:hover {
    border-color: #93c5fd !important;
    box-shadow: 0 6px 18px rgba(0, 0, 0, 0.08) !important;
  }
  </style>

  <!-- Grade dos 6 Cards de Guias Oficiais -->
  <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
    <?php foreach ($guideTypesList as $gDef): 
      $gType = $gDef['type'];
      $gIcon = $gDef['icon'];
      $gColor = $gDef['color'] ?? 'bg-blue-600';
      $gDesc = $gDef['desc'];

      $activeGuide = $schoolGuides[$gType] ?? null;
      $records = $activeGuide['records'] ?? [];
      $recordCount = is_array($records) ? count($records) : 0;
      $hasSignature = !empty($activeGuide['signature']);

      // Cálculo de status para o resumo
      $taxadoCount = 0;
      $corrigirCount = 0;
      $duplicidadeCount = 0;
      $nadaTaxadoCount = 0;
      $aguardandoCount = 0;

      foreach ($records as $r) {
          $st = trim($r['status'] ?? '');
          if (empty($st) || $st === 'Em Análise') {
              $aguardandoCount++;
          } elseif (stripos($st, 'Taxado') !== false && stripos($st, 'Nada') === false) {
              $taxadoCount++;
          } elseif (stripos($st, 'Corrigir') !== false || stripos($st, 'Não Trabalhado') !== false || stripos($st, 'Reenviar') !== false || stripos($st, 'Inconsistência') !== false) {
              $corrigirCount++;
          } elseif (stripos($st, 'Duplicidade') !== false) {
              $duplicidadeCount++;
          } elseif (stripos($st, 'Nada') !== false) {
              $nadaTaxadoCount++;
          } else {
              $taxadoCount++;
          }
      }

      // Esquema de cores especificado pelo usuário:
      // - Vermelho: Assinatura pendente
      // - Amarelo: Análise pendente
      // - Verde: Análise completa do taxador
      // - Neutro: Sem lançamentos
      $isSignaturePending = ($recordCount > 0 && !$hasSignature);
      $isAnalysisPending = ($recordCount > 0 && $hasSignature && ($aguardandoCount > 0 || $corrigirCount > 0));
      $isAnalysisComplete = ($recordCount > 0 && $hasSignature && $aguardandoCount === 0 && $corrigirCount === 0);

      if ($isSignaturePending) {
          $cardBgClass = 'guide-card-red';
      } elseif ($isAnalysisPending) {
          $cardBgClass = 'guide-card-yellow';
      } elseif ($isAnalysisComplete) {
          $cardBgClass = 'guide-card-green';
      } else {
          $cardBgClass = 'guide-card-empty';
      }
      
      $guideUrl = "index.php?view=guide&type=" . urlencode($gType) . "&school=" . urlencode($schoolCode) . "&month=" . urlencode($currentRefMonthYear) . (!empty($activeGuide['id']) ? '&id=' . urlencode($activeGuide['id']) : '');
      $isBlankBlockedForRole = ($recordCount === 0) && (in_array($userRole, ['Inspetor', 'Apoio Admin', 'Apoio SISAP']) || ($userRole === 'Taxador' && !isTestSchool($school, $schoolCode)));
    ?>
    <?php if ($isBlankBlockedForRole): ?>
    <div 
      class="school-guide-card block p-6 rounded-3xl transition-all cursor-not-allowed opacity-70 flex flex-col justify-between h-full <?= $cardBgClass ?> text-left relative"
      title="Guias em branco não estão disponíveis para o seu perfil"
    >
    <?php else: ?>
    <a 
      href="<?= $guideUrl ?>"
      class="school-guide-card block p-6 rounded-3xl transition-all cursor-pointer group flex flex-col justify-between h-full <?= $cardBgClass ?> text-left relative"
    >
    <?php endif; ?>
      <div>
        <!-- Topo do Card -->
        <div class="w-full flex justify-between items-start mb-3">
          <div 
            class="w-11 h-11 rounded-2xl flex items-center justify-center text-white <?= $gColor ?> shadow-xs group-hover:scale-105 transition-transform"
            <?= !empty($gDef['bg_style']) ? 'style="' . $gDef['bg_style'] . '"' : '' ?>
          >
            <?= icon($gIcon, 22) ?>
          </div>
          
          <?php if ($recordCount > 0): ?>
            <span class="bg-blue-600 text-white text-[9px] font-black uppercase tracking-wider px-2.5 py-0.5 rounded-full shadow-2xs">
              <?= $recordCount ?> <?= $recordCount === 1 ? 'REGISTRO' : 'REGISTROS' ?>
            </span>
          <?php endif; ?>
        </div>

        <!-- Título e Subtítulo -->
        <h3 class="text-base sm:text-lg font-bold text-gray-900 group-hover:text-blue-600 transition-colors mb-0.5">
          <?= htmlspecialchars($gType) ?>
        </h3>
        <p class="text-xs text-gray-500 mb-4 leading-relaxed">
          <?= htmlspecialchars($gDesc) ?>
        </p>

        <!-- Status da Assinatura do Diretor -->
        <div class="w-full flex items-center justify-between text-xs mb-3">
          <span class="text-[9px] font-bold uppercase text-gray-400 tracking-wider">ASSINATURA DIRETOR:</span>
          <?php if ($recordCount === 0): ?>
            <span class="text-[9px] font-bold uppercase text-gray-400 bg-gray-50 border border-gray-200 px-2 py-0.5 rounded">
              SEM LANÇAMENTOS
            </span>
          <?php elseif ($hasSignature): ?>
            <span class="inline-flex items-center gap-1 text-[9px] font-black uppercase text-white bg-emerald-500 px-2.5 py-0.5 rounded-full shadow-2xs">
              <?= icon('check-circle-2', 10) ?>
              <span>ASSINADA</span>
            </span>
          <?php else: ?>
            <span class="inline-flex items-center gap-1 text-[9px] font-black uppercase text-white bg-rose-500 px-2.5 py-0.5 rounded-full shadow-2xs">
              <?= icon('clock', 10) ?>
              <span>PENDENTE</span>
            </span>
          <?php endif; ?>
        </div>
      </div>

      <!-- Resumo da Análise do Taxador (somente quando há registros) -->
      <?php if ($recordCount > 0): ?>
      <div class="w-full mt-auto pt-2">
        <div class="rounded-xl p-2.5 space-y-1.5 text-left" style="background-color: rgba(255, 255, 255, 0.7); border: 1px solid rgba(0, 0, 0, 0.08);">
          <div class="flex justify-between items-center pb-1 border-b border-gray-200/60">
            <span class="text-[9px] font-black uppercase tracking-wider text-amber-900">AGUARDANDO ANÁLISE:</span>
            <span class="text-xs font-black text-gray-900"><?= $aguardandoCount ?></span>
          </div>
          <div class="grid grid-cols-2 gap-x-3 gap-y-1 text-[10px]">
            <div class="flex items-center justify-between">
              <span class="text-gray-500">Taxado:</span>
              <span class="flex items-center gap-1 font-bold text-gray-900">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 inline-block"></span>
                <span><?= $taxadoCount ?></span>
              </span>
            </div>
            <div class="flex items-center justify-between">
              <span class="text-gray-500">Corrigir:</span>
              <span class="flex items-center gap-1 font-bold text-gray-900">
                <span class="w-1.5 h-1.5 rounded-full bg-amber-500 inline-block"></span>
                <span><?= $corrigirCount ?></span>
              </span>
            </div>
            <div class="flex items-center justify-between">
              <span class="text-gray-500">Duplicidade:</span>
              <span class="flex items-center gap-1 font-bold text-gray-900">
                <span class="w-1.5 h-1.5 rounded-full bg-rose-500 inline-block"></span>
                <span><?= $duplicidadeCount ?></span>
              </span>
            </div>
            <div class="flex items-center justify-between">
              <span class="text-gray-500">Nada Taxado:</span>
              <span class="flex items-center gap-1 font-bold text-gray-900">
                <span class="w-1.5 h-1.5 rounded-full bg-gray-400 inline-block"></span>
                <span><?= $nadaTaxadoCount ?></span>
              </span>
            </div>
          </div>
        </div>
      </div>
      <?php endif; ?>

    <?= $isBlankBlockedForRole ? '</div>' : '</a>' ?>
    <?php endforeach; ?>
  </div>

  <?php else: ?>
  <!-- Aba de Arquivo de Taxação Histórico Agrupado por Mês -->
  <?php
    // Agrupa todas as guias arquivadas por mês de apuração
    $archivedMonthsMap = [];
    foreach ($schoolAllGuides as $g) {
        if (!empty($g['isArchived'])) {
            $mRef = $g['archivedMonth'] ?? ($g['monthRef'] ?? 'Sem Referência');
            $archivedMonthsMap[$mRef][] = $g;
        }
    }

    uksort($archivedMonthsMap, function($a, $b) {
        if ($a === 'Sem Referência') return 1;
        if ($b === 'Sem Referência') return -1;
        $aParts = explode('/', $a);
        $bParts = explode('/', $b);
        if (count($aParts) === 2 && count($bParts) === 2) {
            $aKey = (int)$aParts[1] * 100 + (int)$aParts[0];
            $bKey = (int)$bParts[1] * 100 + (int)$bParts[0];
            return $bKey <=> $aKey;
        }
        return strcmp($b, $a);
    });

    $selectedArchiveMonth = trim($_GET['archive_month'] ?? '');
    $isViewingMonth = !empty($selectedArchiveMonth) && isset($archivedMonthsMap[$selectedArchiveMonth]);
  ?>

  <?php if ($isViewingMonth): ?>
    <?php
      $monthGuides = $archivedMonthsMap[$selectedArchiveMonth] ?? [];
      $guidesByType = [];
      $allArchivedRecords = [];
      foreach ($monthGuides as $mg) {
          $t = $mg['type'] ?? '';
          $guidesByType[$t] = $mg;
          foreach ($mg['records'] ?? [] as $r) {
              $r['_guideType'] = $t;
              $r['_guideId'] = $mg['id'] ?? '';
              $allArchivedRecords[] = $r;
          }
      }
    ?>
    <div class="space-y-8">
      <!-- Cabeçalho do Mês Arquivado Selecionado -->
      <div class="bg-white border border-gray-200 rounded-3xl p-6 sm:p-8 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex items-center gap-4">
          <a 
            href="index.php?view=school&code=<?= urlencode($schoolCode) ?>&tab=archive" 
            class="p-3 bg-gray-50 hover:bg-gray-100 border border-gray-200 rounded-2xl text-gray-600 hover:text-blue-600 transition shadow-2xs flex items-center gap-2 text-xs font-bold"
            title="Voltar para a lista de meses"
          >
            <?= icon('arrow-left', 18) ?>
            <span class="hidden sm:inline">Ver Todos os Meses Arquivados</span>
          </a>
          <div>
            <div class="flex items-center gap-2 mb-1">
              <span class="px-2.5 py-0.5 rounded-lg text-[10px] font-black uppercase bg-amber-50 text-amber-700 border border-amber-200">
                Arquivo Fechado
              </span>
              <span class="font-mono text-xs font-bold text-gray-500">Ref: <?= htmlspecialchars($selectedArchiveMonth) ?></span>
            </div>
            <h2 class="text-xl sm:text-2xl font-black text-gray-900">
              Taxação de <?= htmlspecialchars(formatMonthRefLabel($selectedArchiveMonth)) ?>
            </h2>
          </div>
        </div>

        <div class="flex items-center gap-3">
          <div class="bg-gray-50 border border-gray-200 px-4 py-2 rounded-2xl text-center">
            <span class="text-[10px] uppercase font-bold text-gray-400 block">Total de Registros</span>
            <span class="text-lg font-black text-gray-900"><?= count($allArchivedRecords) ?></span>
          </div>
        </div>
      </div>

      <!-- Grade das 6 Guias Arquivadas desse Mês -->
      <div>
        <h3 class="text-sm font-black text-gray-700 uppercase tracking-wider mb-4 flex items-center gap-2">
          <?= icon('file-spreadsheet', 18) ?>
          <span>Guias do Período (<?= htmlspecialchars($selectedArchiveMonth) ?>)</span>
        </h3>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
          <?php foreach ($guideTypesList as $gDef): 
            $gType = $gDef['type'];
            $gIcon = $gDef['icon'];
            $gDesc = $gDef['desc'];
            $activeGuide = $guidesByType[$gType] ?? null;
            $records = $activeGuide['records'] ?? [];
            $recordCount = is_array($records) ? count($records) : 0;
            $hasSignature = !empty($activeGuide['signature']);
          ?>
          <div class="w-full flex flex-col items-start p-6 rounded-2xl border border-gray-200 bg-white transition-all shadow-xs text-left h-full">
            <div class="w-full flex justify-between items-start mb-3">
              <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-gray-50 text-gray-600 border border-gray-200">
                <?= icon($gIcon, 20) ?>
              </div>
              <?php if ($recordCount > 0): ?>
                <span class="bg-blue-600 text-white text-[10px] font-black px-2.5 py-0.5 rounded-full">
                  <?= $recordCount ?> <?= $recordCount === 1 ? 'REGISTRO' : 'REGISTROS' ?>
                </span>
              <?php else: ?>
                <span class="text-[10px] font-bold text-gray-400 bg-gray-100 px-2 py-0.5 rounded-full">
                  0 REGISTROS
                </span>
              <?php endif; ?>
            </div>

            <h4 class="text-base font-bold text-gray-900 mb-1"><?= htmlspecialchars($gType) ?></h4>
            <p class="text-xs text-gray-500 mb-4"><?= htmlspecialchars($gDesc) ?></p>

            <div class="w-full mb-4 pt-2.5 border-t border-gray-100 flex items-center justify-between text-xs">
              <span class="text-gray-400 font-bold text-[10px] uppercase">Assinatura:</span>
              <?php if ($hasSignature): ?>
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-green-50 text-green-700 font-extrabold border border-green-200 text-[10px] uppercase">
                  <?= icon('shield-check', 11) ?>
                  <span>Assinada</span>
                </span>
              <?php else: ?>
                <span class="text-[10px] font-semibold text-gray-400 bg-gray-50 px-2 py-0.5 rounded border border-gray-200">
                  Sem assinatura
                </span>
              <?php endif; ?>
            </div>

            <div class="w-full mt-auto pt-3 border-t border-gray-100 flex gap-2">
              <a 
                href="index.php?view=guide&type=<?= urlencode($gType) ?>&school=<?= urlencode($schoolCode) ?>&month=<?= urlencode($selectedArchiveMonth) ?><?= !empty($activeGuide['id']) ? '&id=' . urlencode($activeGuide['id']) : '' ?>"
                class="flex-1 py-2 px-3 bg-gray-100 hover:bg-blue-600 hover:text-white text-gray-700 rounded-xl text-xs font-bold text-center transition flex items-center justify-center gap-1.5"
              >
                <?= icon('file-spreadsheet', 14) ?>
                <span>Visualizar</span>
              </a>
              <?php if ($recordCount > 0): ?>
              <a 
                href="api/export-pdf-a3.php?type=<?= urlencode($gType) ?>&school=<?= urlencode($schoolCode) ?>&month=<?= urlencode($selectedArchiveMonth) ?><?= !empty($activeGuide['id']) ? '&id=' . urlencode($activeGuide['id']) : '' ?>"
                target="_blank"
                title="Exportar em PDF A3"
                class="p-2 bg-gray-100 hover:bg-emerald-50 hover:text-emerald-700 text-gray-600 rounded-xl transition border border-gray-200"
              >
                <?= icon('printer', 15) ?>
              </a>
              <?php endif; ?>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Tabela Consolidada de Registros Arquivados desse Mês -->
      <div class="bg-white rounded-3xl border border-gray-200 p-6 sm:p-8 shadow-xs">
        <div class="flex items-center justify-between mb-4 border-b border-gray-100 pb-3">
          <div>
            <h3 class="text-base font-black text-gray-900">Registros Arquivados do Período</h3>
            <p class="text-xs text-gray-500 font-medium">Lista de todos os servidores lançados em <?= htmlspecialchars(formatMonthRefLabel($selectedArchiveMonth)) ?></p>
          </div>
          <span class="text-xs font-bold text-gray-500 bg-gray-100 px-3 py-1 rounded-xl">
            <?= count($allArchivedRecords) ?> total
          </span>
        </div>

        <?php if (!empty($allArchivedRecords)): ?>
        <div class="overflow-x-auto">
          <table class="w-full text-xs text-left border-collapse">
            <thead>
              <tr class="border-b border-gray-200 text-gray-400 uppercase font-black text-[10px]">
                <th class="py-3 px-3">Guia</th>
                <th class="py-3 px-3">Servidor</th>
                <th class="py-3 px-3">MASP / Cargo</th>
                <th class="py-3 px-3">Situação / Detalhe</th>
                <th class="py-3 px-3">Status Taxação</th>
                <th class="py-3 px-3 text-right">Ação</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <?php foreach ($allArchivedRecords as $rec): 
                $rName = $rec['nomeServidor'] ?? ($rec['servidor'] ?? '—');
                $rMasp = $rec['masp'] ?? ($rec['maspServidor'] ?? '—');
                $rCargo = $rec['cargo'] ?? ($rec['funcao'] ?? '—');
                $rType = $rec['_guideType'] ?? '—';
                $rStatus = $rec['status'] ?? '—';
                $rDetalhe = $rec['motivo'] ?? ($rec['tipoFalta'] ?? ($rec['motivoAfastamento'] ?? ($rec['observacao'] ?? '—')));
              ?>
              <tr class="hover:bg-gray-50/80 transition">
                <td class="py-3 px-3">
                  <span class="font-bold text-blue-700 bg-blue-50 px-2 py-0.5 rounded border border-blue-200 text-[10px]">
                    <?= htmlspecialchars($rType) ?>
                  </span>
                </td>
                <td class="py-3 px-3 font-bold text-gray-900"><?= htmlspecialchars($rName) ?></td>
                <td class="py-3 px-3 text-gray-600">
                  <span class="font-mono font-semibold"><?= htmlspecialchars($rMasp) ?></span>
                  <span class="block text-[10px] text-gray-400"><?= htmlspecialchars($rCargo) ?></span>
                </td>
                <td class="py-3 px-3 text-gray-600 max-w-xs truncate" title="<?= htmlspecialchars($rDetalhe) ?>">
                  <?= htmlspecialchars($rDetalhe) ?>
                </td>
                <td class="py-3 px-3">
                  <?php if ($rStatus === 'Taxado'): ?>
                    <span class="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200">Taxado</span>
                  <?php elseif (str_contains($rStatus, 'Pendente') || str_contains($rStatus, 'Reenviar')): ?>
                    <span class="text-[10px] font-bold text-amber-700 bg-amber-50 px-2 py-0.5 rounded border border-amber-200"><?= htmlspecialchars($rStatus) ?></span>
                  <?php else: ?>
                    <span class="text-[10px] font-semibold text-gray-600 bg-gray-100 px-2 py-0.5 rounded"><?= htmlspecialchars($rStatus) ?></span>
                  <?php endif; ?>
                </td>
                <td class="py-3 px-3 text-right">
                  <a 
                    href="index.php?view=guide&type=<?= urlencode($rType) ?>&school=<?= urlencode($schoolCode) ?>&month=<?= urlencode($selectedArchiveMonth) ?><?= !empty($rec['_guideId']) ? '&id=' . urlencode($rec['_guideId']) : '' ?>"
                    class="px-2.5 py-1 bg-gray-100 hover:bg-blue-600 hover:text-white text-gray-700 rounded-lg font-bold text-[10px] transition inline-flex items-center gap-1"
                  >
                    <span>Ver</span>
                    <?= icon('arrow-right', 10) ?>
                  </a>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php else: ?>
        <p class="text-xs text-gray-400 text-center py-6">Nenhum registro específico encontrado para as guias deste período.</p>
        <?php endif; ?>
      </div>
    </div>

  <?php else: ?>
    <!-- Lista de Meses Arquivados (Visão Agrupada por Mês) -->
    <div class="bg-white rounded-3xl border border-gray-200 p-6 sm:p-8 shadow-xs">
      <div class="flex items-center justify-between mb-6 border-b border-gray-100 pb-4">
        <div>
          <h3 class="text-lg font-black text-gray-900">Arquivo de Taxações Concluídas</h3>
          <p class="text-xs text-gray-500 font-medium">Períodos de taxação anteriores devidamente arquivados e homologados</p>
        </div>
        <span class="text-xs font-bold text-gray-600 bg-gray-100 px-3 py-1 rounded-xl">
          <?= count($archivedMonthsMap) ?> <?= count($archivedMonthsMap) === 1 ? 'mês arquivado' : 'meses arquivados' ?>
        </span>
      </div>

      <?php if (!empty($archivedMonthsMap)): ?>
      <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        <?php foreach ($archivedMonthsMap as $mRef => $mGuides): 
          $mTotalRecords = 0;
          $mSignedCount = 0;
          $mWithRecordsCount = 0;
          foreach ($mGuides as $g) {
              $rc = count($g['records'] ?? []);
              $mTotalRecords += $rc;
              if ($rc > 0) $mWithRecordsCount++;
              if (!empty($g['signature'])) $mSignedCount++;
          }
        ?>
        <div class="bg-gradient-to-b from-gray-50 to-white border border-gray-200 hover:border-blue-400 rounded-2xl p-6 shadow-xs hover:shadow-md transition-all flex flex-col justify-between group">
          <div>
            <div class="flex items-center justify-between mb-3">
              <span class="font-mono text-xs font-black uppercase px-2.5 py-1 bg-blue-50 text-blue-700 rounded-lg border border-blue-200">
                <?= htmlspecialchars($mRef) ?>
              </span>
              <span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 border border-gray-200">
                Arquivado
              </span>
            </div>

            <h4 class="text-lg font-black text-gray-900 group-hover:text-blue-600 transition-colors mb-2">
              <?= htmlspecialchars(formatMonthRefLabel($mRef)) ?>
            </h4>

            <div class="space-y-1.5 text-xs text-gray-500 mb-6">
              <div class="flex justify-between">
                <span>Registros Arquivados:</span>
                <span class="font-bold text-gray-800"><?= $mTotalRecords ?> <?= $mTotalRecords === 1 ? 'servidor' : 'servidores' ?></span>
              </div>
              <div class="flex justify-between">
                <span>Guias com Lançamentos:</span>
                <span class="font-bold text-gray-800"><?= $mWithRecordsCount ?> de <?= count($mGuides) ?></span>
              </div>
              <div class="flex justify-between">
                <span>Guias Assinadas:</span>
                <span class="font-bold text-emerald-700"><?= $mSignedCount ?></span>
              </div>
            </div>
          </div>

          <a 
            href="index.php?view=school&code=<?= urlencode($schoolCode) ?>&tab=archive&archive_month=<?= urlencode($mRef) ?>"
            class="w-full py-2.5 px-4 bg-white group-hover:bg-blue-600 group-hover:text-white border border-gray-200 group-hover:border-blue-600 rounded-xl text-xs font-bold text-gray-700 text-center transition flex items-center justify-center gap-2 shadow-2xs"
          >
            <span>Acessar Arquivo de <?= htmlspecialchars($mRef) ?></span>
            <?= icon('arrow-right', 14) ?>
          </a>
        </div>
        <?php endforeach; ?>
      </div>
      <?php else: ?>
      <div class="py-12 text-center text-gray-400">
        <div class="w-16 h-16 mx-auto mb-3 text-gray-300 flex items-center justify-center">
          <?= icon('archive', 40) ?>
        </div>
        <p class="font-bold text-sm text-gray-600">Nenhum mês arquivado até o momento.</p>
        <p class="text-xs text-gray-400 mt-1">Os períodos de apuração anteriores aparecerão aqui quando forem arquivados.</p>
      </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>

<?php endif; ?>

</div>

<script>
function changeSchoolMonth(newMonth) {
  const url = new URL(window.location.href);
  url.searchParams.set('month', newMonth);
  window.location.href = url.toString();
}
</script>
