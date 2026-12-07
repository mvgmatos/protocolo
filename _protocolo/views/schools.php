<?php
/**
 * SISAP - Painel de Escolas (PHP)
 * Visualização idêntica em Cards, Filtros, Responsáveis e Estatísticas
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

// Configurações globais
$globalSettings = getDocument('settings', 'global') ?? [];
$systemBlocked = !empty($globalSettings['data']['systemBlocked']);
$globalMonthRef = $globalSettings['data']['monthRef'] ?? '2026-10';
if (preg_match('/^(\d{4})-(\d{2})$/', $globalMonthRef, $m)) {
    $currentRefMonthYear = $m[2] . '/' . $m[1];
} else {
    $currentRefMonthYear = '10/2026';
}

// Filtros do Usuário Logado por Perfil (RBAC)
$allSchools = listSchools();
$users = listUsers();
$userRole = $currentUser['role'] ?? 'Escola';
if ($userRole === 'Apoio SISAP') {
    header('Location: index.php?view=taxacao');
    exit;
}
$userAssignedSchools = getUserAssignedSchoolCodes($currentUser);

// Restrição de escolas conforme perfil (RBAC rigoroso: apenas Administrador e Apoio Admin visualizam todas)
$schools = [];
if ($userRole === 'Administrador' || $userRole === 'Apoio Admin') {
    $schools = $allSchools;
} else {
    foreach ($allSchools as $s) {
        if (in_array(strval($s['code']), $userAssignedSchools)) {
            $schools[] = $s;
        }
    }
}

if (empty($schools) && ($userRole === 'Administrador' || $userRole === 'Apoio Admin')) {
    $schools = $allSchools;
}

// Guias ativas no período para calcular pendências e assinaturas
$allGuidesDocs = listDocuments('guides');
$schoolCodesMap = [];
foreach ($schools as $s) {
    $schoolCodesMap[strval($s['code'])] = true;
}

$guidesBySchool = [];
$pendingSignatureGuides = [];

foreach ($allGuidesDocs as $gDoc) {
    $g = $gDoc['data'] ?? [];
    $g['id'] = $gDoc['id'] ?? ($g['id'] ?? '');
    $gSchoolCode = !empty($g['schoolCode']) ? strval($g['schoolCode']) : strval($g['school']['code'] ?? '');
    
    if (!isset($schoolCodesMap[$gSchoolCode]) && $userRole !== 'Administrador') {
        continue;
    }

    // Nos cards das escolas aparecem apenas guias e registros da taxação atual (não arquivados)
    $isArchived = !empty($g['isArchived']);
    $guideMonth = $g['monthRef'] ?? '';
    if ($isArchived || $guideMonth !== $currentRefMonthYear) {
        continue;
    }

    $guidesBySchool[$gSchoolCode][] = $g;

    // Guias ativas da taxação atual que têm registros mas ainda não têm assinatura do diretor
    $recordsCount = isset($g['records']) && is_array($g['records']) ? count($g['records']) : 0;
    if ($recordsCount > 0 && empty($g['signature'])) {
        $pendingSignatureGuides[] = $g;
    }
}

// Municípios distintos para filtro
$municipalities = [];
foreach ($schools as $s) {
    $muni = trim($s['municipality'] ?? '');
    if ($muni && !in_array($muni, $municipalities)) {
        $municipalities[] = $muni;
    }
}
sort($municipalities);

// Estatísticas por escola
function calculateSchoolStats(string $schoolCode, array $guidesBySchool): array {
    $totalRecords = 0;
    $pendingRecords = 0;
    $completedRecords = 0;
    $pendingGuides = 0;
    $completedGuides = 0;
    $hasUnsignedGuide = false;

    $schoolGuides = $guidesBySchool[strval($schoolCode)] ?? [];
    foreach ($schoolGuides as $g) {
        $recs = $g['records'] ?? [];
        $rCount = is_array($recs) ? count($recs) : 0;
        $totalRecords += $rCount;

        if ($rCount > 0 && empty($g['signature'])) {
            $hasUnsignedGuide = true;
        }

        $guideHasPending = false;
        foreach ($recs as $r) {
            $st = trim($r['status'] ?? '');
            if (empty($st) || stripos($st, 'Pendente') !== false || stripos($st, 'Corrigir') !== false || stripos($st, 'Não Trabalhado') !== false || stripos($st, 'Reenviar') !== false) {
                $pendingRecords++;
                $guideHasPending = true;
            } else {
                $completedRecords++;
            }
        }

        if ($rCount > 0) {
            if ($guideHasPending || empty($g['signature'])) {
                $pendingGuides++;
            } else {
                $completedGuides++;
            }
        }
    }

    return [
        'totalRecords' => $totalRecords,
        'pendingRecords' => $pendingRecords,
        'completedRecords' => $completedRecords,
        'pendingGuides' => $pendingGuides,
        'completedGuides' => $completedGuides,
        'hasUnsignedGuide' => $hasUnsignedGuide
    ];
}
?>

<div class="max-w-[1820px] mx-auto p-4 sm:p-8 w-full">

  <!-- Alerta de Sistema Bloqueado para Novos Lançamentos -->
  <?php if ($systemBlocked): ?>
  <div class="mb-8 p-5 bg-amber-50 border border-amber-200 rounded-2xl flex items-start gap-3.5 text-amber-900 shadow-xs leading-relaxed text-left">
    <div class="text-amber-600 mt-0.5 shrink-0"><?= icon('shield', 20) ?></div>
    <div>
      <span class="font-bold text-sm block mb-1">Período de Novos Lançamentos Encerrado</span>
      <span class="text-xs text-amber-700 font-medium">
        A taxação para o período atual está em fase de fechamento. No momento, o sistema está bloqueado para a criação de novas guias e inserção de novos registros. No entanto, para sua conveniência, a edição e correção de registros já inseridos anteriormente continuam plenamente permitidas.
      </span>
    </div>
  </div>
  <?php endif; ?>

  <!-- Cabeçalho Principal da Página -->
  <header class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-8">
    <div class="flex items-center gap-4">
      <a href="index.php?view=home" class="p-3 bg-white border border-gray-200 rounded-2xl text-gray-500 hover:text-blue-600 hover:border-blue-100 transition-all shadow-xs" title="Voltar ao Portal Geral">
        <?= icon('chevron-left', 24) ?>
      </a>
      <div>
        <h1 class="text-3xl sm:text-4xl font-black text-gray-900 tracking-tight mb-1">
          Minhas Escolas
        </h1>
        <div class="flex items-center text-gray-500 gap-3 text-xs sm:text-sm">
          <p>Olá, <span class="font-bold text-gray-800"><?= htmlspecialchars($currentUser['name']) ?></span> (<?= htmlspecialchars($currentUser['role']) ?>)</p>
          <span class="text-gray-300">&bull;</span>
          <span class="font-semibold text-blue-700 bg-blue-50 px-2.5 py-0.5 rounded-full border border-blue-200 text-xs">
            Ref. Ativa: <?= htmlspecialchars($currentRefMonthYear) ?>
          </span>
        </div>
      </div>
    </div>

    <!-- Ações Rápidas do Cabeçalho -->
    <div class="flex flex-wrap gap-2.5 items-center">
      <?php if (in_array($userRole, ['Administrador', 'Escola', 'Taxador', 'Inspetor', 'Diretor', 'Apoio Admin'])): ?>
        <a href="index.php?view=taxacao" class="flex items-center gap-2 px-4 py-2.5 bg-rose-600 hover:bg-rose-700 text-white rounded-2xl transition-all shadow-xs font-bold text-xs" title="Ir para o App Taxação">
          <?= icon('currency-real', 18) ?>
          <span>Ir ao App Taxação</span>
        </a>

        <a href="index.php?view=escala_ferias" class="flex items-center gap-2 px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-2xl transition-all shadow-xs font-bold text-xs" title="Escala de Férias Regulamentares">
          <?= icon('calendar-days', 16) ?>
          <span class="hidden lg:inline">Escala de Férias</span>
        </a>
      <?php endif; ?>

      <button type="button" onclick="window.location.reload()" class="flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:border-gray-300 hover:bg-gray-50 text-gray-700 rounded-2xl transition-all shadow-2xs font-bold text-xs cursor-pointer" title="Atualizar lista de escolas">
        <?= icon('refresh-cw', 16) ?>
        <span>Atualizar</span>
      </button>

      <a href="index.php?view=avisos" class="flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:border-blue-300 hover:bg-blue-50/60 text-blue-700 rounded-2xl transition-all shadow-2xs font-bold text-xs" title="Quadro de Avisos">
        <?= icon('bell', 16) ?>
        <span class="hidden sm:inline">Quadro de Avisos</span>
      </a>

      <?php if (in_array($userRole, ['Administrador', 'Apoio Admin'])): ?>
        <a href="index.php?view=admin" class="p-2.5 bg-white border border-gray-200 rounded-2xl text-gray-500 hover:text-blue-600 hover:border-blue-200 transition-all shadow-2xs" title="Painel Administrativo">
          <?= icon('settings', 20) ?>
        </a>
      <?php endif; ?>
    </div>
  </header>

  <!-- Barra de Filtros e Busca de Escolas -->
  <div class="flex flex-col sm:flex-row gap-4 mb-8">
    <div class="relative flex-1 max-w-md">
      <div class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-400">
        <?= icon('search', 18) ?>
      </div>
      <input 
        type="text" 
        id="schoolSearchInput"
        placeholder="Pesquisar escola pelo nome, município ou taxador..." 
        class="w-full p-3.5 pl-11 bg-white border border-gray-200 rounded-2xl focus:ring-2 focus:ring-blue-500 outline-none shadow-2xs text-xs sm:text-sm font-medium"
        oninput="filterSchools()"
      />
    </div>

    <!-- Filtro por Município -->
    <div class="w-full sm:w-64">
      <select 
        id="municipalityFilter" 
        class="w-full p-3.5 bg-white border border-gray-200 rounded-2xl focus:ring-2 focus:ring-blue-500 outline-none shadow-2xs text-xs sm:text-sm font-medium text-gray-700"
        onchange="filterSchools()"
      >
        <option value="">Todos os Municípios (<?= count($schools) ?>)</option>
        <?php foreach ($municipalities as $muni): ?>
          <option value="<?= htmlspecialchars($muni) ?>"><?= htmlspecialchars($muni) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>

  <style>
  .school-card-red {
    background-color: #fee2e2 !important;
    border: 2px solid #ef4444 !important;
    box-shadow: 0 4px 14px rgba(239, 68, 68, 0.15) !important;
  }
  .school-card-red:hover {
    border-color: #dc2626 !important;
    box-shadow: 0 8px 24px rgba(239, 68, 68, 0.22) !important;
  }
  .school-card-yellow {
    background-color: #fef9c3 !important;
    border: 2px solid #eab308 !important;
    box-shadow: 0 4px 14px rgba(234, 179, 8, 0.15) !important;
  }
  .school-card-yellow:hover {
    border-color: #ca8a04 !important;
    box-shadow: 0 8px 24px rgba(234, 179, 8, 0.22) !important;
  }
  .school-card-green {
    background-color: #dcfce7 !important;
    border: 2px solid #10b981 !important;
    box-shadow: 0 4px 14px rgba(16, 185, 129, 0.15) !important;
  }
  .school-card-green:hover {
    border-color: #059669 !important;
    box-shadow: 0 8px 24px rgba(16, 185, 129, 0.22) !important;
  }
  .school-card-empty {
    background-color: #ffffff !important;
    border: 1px solid #e5e7eb !important;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05) !important;
  }
  .school-card-empty:hover {
    border-color: #93c5fd !important;
    box-shadow: 0 6px 18px rgba(0, 0, 0, 0.08) !important;
  }
  </style>

  <!-- Grade de Cards das Escolas -->
  <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-5" id="schoolsGrid">
    <?php foreach ($schools as $school): 
      $sCode = strval($school['code']);
      $stats = calculateSchoolStats($sCode, $guidesBySchool);
      $isAdminOrTaxador = in_array($userRole, ['Administrador', 'Taxador']);

      // Taxadores Atribuídos
      $taxadores = $school['assignedTaxadores'] ?? [];
      $taxadoresNames = [];
      foreach ($taxadores as $tx) {
          $taxadoresNames[] = $tx['name'] ?? '';
      }
      $taxadoresSearchStr = implode(' ', $taxadoresNames);

      // Inspetores Atribuídos
      $inspectores = $school['assignedInspectors'] ?? [];
      $inspectoresNames = [];
      foreach ($inspectores as $ins) {
          $inspectoresNames[] = $ins['name'] ?? '';
      }
      $inspectoresSearchStr = implode(' ', $inspectoresNames);

      // Diretor
      $directorName = $school['directorName'] ?? 'Nenhum Atribuído';
      $directorMasp = $school['directorMasp'] ?? '';

      // Classes dinâmicas de card com o esquema de cores especificado:
      // - Vermelho: Assinatura pendente
      // - Amarelo: Análise pendente
      // - Verde: Análise completa do taxador
      // - Neutro: Sem lançamentos
      $isSignaturePending = !empty($stats['hasUnsignedGuide']);
      $isAnalysisPending = !$isSignaturePending && ($stats['pendingRecords'] > 0);
      $isAnalysisComplete = ($stats['totalRecords'] > 0 && !$isSignaturePending && $stats['pendingRecords'] === 0);

      if ($isSignaturePending) {
          $cardBgClass = 'school-card-red';
      } elseif ($isAnalysisPending) {
          $cardBgClass = 'school-card-yellow';
      } elseif ($isAnalysisComplete) {
          $cardBgClass = 'school-card-green';
      } else {
          $cardBgClass = 'school-card-empty';
      }
    ?>
    <div 
      class="school-card p-5 sm:p-6 rounded-3xl transition-all cursor-pointer group flex flex-col h-full <?= $cardBgClass ?>"
      data-name="<?= htmlspecialchars(mb_strtolower($school['name'])) ?>"
      data-municipality="<?= htmlspecialchars(mb_strtolower($school['municipality'])) ?>"
      data-taxadores="<?= htmlspecialchars(mb_strtolower($taxadoresSearchStr)) ?>"
      data-inspectores="<?= htmlspecialchars(mb_strtolower($inspectoresSearchStr)) ?>"
      onclick="window.location.href='index.php?view=school&code=<?= urlencode($sCode) ?>'"
    >
      <!-- Topo do Card -->
      <div class="flex justify-between items-start mb-3">
        <div class="w-10 h-10 bg-indigo-600 text-white rounded-xl flex items-center justify-center shrink-0 shadow-xs group-hover:scale-105 transition-transform">
          <?= icon('school', 20) ?>
        </div>
        
        <?php if ($isSignaturePending): ?>
          <span class="bg-red-600 text-white px-2.5 py-1 rounded-full text-[10px] font-black uppercase flex items-center gap-1 shadow-sm">
            <?= icon('clock', 11) ?>
            <span>ASSINATURA PENDENTE</span>
          </span>
        <?php elseif ($isAnalysisPending): ?>
          <span class="bg-amber-500 text-amber-950 px-2.5 py-1 rounded-full text-[10px] font-black uppercase flex items-center gap-1 shadow-sm">
            <?= icon('clock', 11) ?>
            <span>ANÁLISE PENDENTE</span>
          </span>
        <?php elseif ($isAnalysisComplete): ?>
          <span class="bg-emerald-600 text-white px-2.5 py-1 rounded-full text-[10px] font-black uppercase flex items-center gap-1 shadow-sm">
            <?= icon('check-circle-2', 11) ?>
            <span>CONCLUÍDO</span>
          </span>
        <?php endif; ?>
      </div>

      <!-- Nome e Município -->
      <h3 class="text-base sm:text-lg font-bold text-gray-900 mb-0.5 line-clamp-2 leading-snug group-hover:text-blue-600 transition-colors uppercase">
        <?= htmlspecialchars($school['name']) ?>
      </h3>
      <p class="text-xs text-gray-500 font-bold uppercase mb-4"><?= htmlspecialchars($school['municipality']) ?></p>

      <!-- Taxador Responsável -->
      <div class="mb-3 text-left">
        <span class="text-[9px] uppercase font-bold text-gray-400 tracking-wider block mb-1">Taxador Responsável</span>
        <div class="flex flex-wrap gap-1">
          <?php if (!empty($taxadores)): ?>
            <?php foreach ($taxadores as $tx): ?>
              <span class="inline-block text-[10px] font-bold bg-sky-50 text-sky-800 px-2 py-0.5 rounded border border-sky-200">
                <?= htmlspecialchars($tx['name']) ?>
              </span>
            <?php endforeach; ?>
          <?php else: ?>
            <span class="text-[10px] text-gray-400 italic">Nenhum atribuído</span>
          <?php endif; ?>
        </div>
      </div>

      <!-- Inspetor Escolar (preservado conforme solicitação) -->
      <div class="mb-3 text-left">
        <span class="text-[9px] uppercase font-bold text-gray-400 tracking-wider block mb-1">Inspetor Escolar</span>
        <div class="flex flex-wrap gap-1">
          <?php if (!empty($inspectores)): ?>
            <?php foreach ($inspectores as $ins): ?>
              <span class="inline-block text-[10px] font-bold bg-indigo-50 text-indigo-800 px-2 py-0.5 rounded border border-indigo-200">
                <?= htmlspecialchars($ins['name']) ?>
              </span>
            <?php endforeach; ?>
          <?php else: ?>
            <span class="text-[10px] text-gray-400 italic">Nenhum atribuído</span>
          <?php endif; ?>
        </div>
      </div>

      <!-- Diretor(a) Escolar -->
      <div class="mb-4 text-left">
        <span class="text-[9px] uppercase font-bold text-gray-400 tracking-wider block mb-1">Diretor(a) Escolar</span>
        <div class="flex flex-wrap gap-1">
          <?php if (!empty($directorName) && $directorName !== 'Nenhum Atribuído' && $directorName !== 'Nenhum Diretor Atribuído'): ?>
            <span class="inline-block text-[10px] font-bold bg-blue-50 text-blue-800 px-2 py-0.5 rounded border border-blue-200">
              <?= htmlspecialchars($directorName) ?>
            </span>
          <?php else: ?>
            <span class="inline-flex items-center gap-1 text-[10px] font-bold bg-amber-50 text-amber-800 px-2 py-0.5 rounded border border-amber-200">
              ⚠️ Sem Diretor
            </span>
          <?php endif; ?>
        </div>
      </div>

      <!-- Grid de Estatísticas 2x2 -->
      <div class="grid grid-cols-2 gap-2 text-left mb-4 mt-auto">
        <div class="rounded-xl p-2.5" style="background-color: rgba(254, 240, 138, 0.45); border: 1px solid rgba(245, 158, 11, 0.25);">
          <span class="text-[9px] uppercase font-bold text-amber-900 block mb-0.5 tracking-wider">Guias c/ Pendência</span>
          <span class="text-base font-bold text-amber-950"><?= sprintf('%02d', $stats['pendingGuides']) ?></span>
        </div>
        <div class="rounded-xl p-2.5" style="background-color: rgba(254, 240, 138, 0.45); border: 1px solid rgba(245, 158, 11, 0.25);">
          <span class="text-[9px] uppercase font-bold text-amber-900 block mb-0.5 tracking-wider">Registros Pendentes</span>
          <span class="text-base font-bold text-amber-950"><?= sprintf('%02d', $stats['pendingRecords']) ?></span>
        </div>
        <div class="rounded-xl p-2.5" style="background-color: rgba(187, 247, 208, 0.45); border: 1px solid rgba(16, 185, 129, 0.25);">
          <span class="text-[9px] uppercase font-bold text-emerald-900 block mb-0.5 tracking-wider">Guias Concluídas</span>
          <span class="text-base font-bold text-emerald-950"><?= sprintf('%02d', $stats['completedGuides']) ?></span>
        </div>
        <div class="rounded-xl p-2.5" style="background-color: rgba(187, 247, 208, 0.45); border: 1px solid rgba(16, 185, 129, 0.25);">
          <span class="text-[9px] uppercase font-bold text-emerald-900 block mb-0.5 tracking-wider">Registros Concluídos</span>
          <span class="text-base font-bold text-emerald-950"><?= sprintf('%02d', $stats['completedRecords']) ?></span>
        </div>
      </div>

      <!-- Rodapé do Card -->
      <div class="pt-3 border-t border-gray-150/70 flex justify-between items-center text-xs text-gray-400">
        <span class="font-mono font-bold uppercase tracking-wider text-[11px] text-gray-400">CÓD: <?= htmlspecialchars($sCode) ?></span>
        <span class="text-gray-400 group-hover:text-blue-600 group-hover:translate-x-1 transition-all">
          <?= icon('chevron-right', 16) ?>
        </span>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <div id="noSchoolsMsg" class="hidden text-center py-16 bg-white rounded-3xl border border-gray-200 max-w-md mx-auto my-8">
    <div class="w-12 h-12 bg-gray-100 text-gray-400 rounded-2xl flex items-center justify-center mx-auto mb-3">
      <?= icon('search', 20) ?>
    </div>
    <p class="text-sm font-bold text-gray-700">Nenhuma escola encontrada</p>
    <p class="text-xs text-gray-400 mt-1">Tente ajustar os termos de pesquisa ou o filtro de município.</p>
  </div>

</div>

<script>
function filterSchools() {
  const search = (document.getElementById('schoolSearchInput').value || '').toLowerCase().trim();
  const muni = (document.getElementById('municipalityFilter').value || '').toLowerCase().trim();
  const cards = document.querySelectorAll('.school-card');
  let visibleCount = 0;

  cards.forEach(card => {
    const name = card.getAttribute('data-name') || '';
    const cardMuni = card.getAttribute('data-municipality') || '';
    const tax = card.getAttribute('data-taxadores') || '';
    const ins = card.getAttribute('data-inspectores') || '';

    const matchesSearch = !search || name.includes(search) || cardMuni.includes(search) || tax.includes(search) || ins.includes(search);
    const matchesMuni = !muni || cardMuni === muni;

    if (matchesSearch && matchesMuni) {
      card.style.display = '';
      visibleCount++;
    } else {
      card.style.display = 'none';
    }
  });

  const noMsg = document.getElementById('noSchoolsMsg');
  if (noMsg) {
    noMsg.style.display = visibleCount === 0 ? 'block' : 'none';
  }
}
</script>
