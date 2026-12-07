<?php
/**
 * Tab 9: Planilha Geral de Guias (100% fiel ao layout original)
 */
$distinctMonths = getDistinctGuideMonths();
$selectedGuideMonth = $_GET['guide_month'] ?? ($distinctMonths[0] ?? '10/2026');

$allGuides = listDocuments('guides');
$filteredGuides = [];
$totalGuidesCount = 0;
$totalRecordsCount = 0;
$totalAnalyzedCount = 0;
$totalPendingAnalysisCount = 0;
$taxOptionsSummary = [];

// Carrega as opções de análise oficiais configuradas para as Guias de Ocorrência
$guiasOptionsDoc = getDocument('settings', 'guias_analysis_options');
$configuredGuiasOptions = $guiasOptionsDoc['data']['options'] ?? DEFAULT_STRUCTURED_OPTIONS_GUIAS;
$colorMap = [];
foreach ($configuredGuiasOptions as $opt) {
    $lbl = trim($opt['label'] ?? '');
    if ($lbl) $colorMap[$lbl] = $opt['color'] ?? 'gray';
}

foreach ($allGuides as $g) {
    $gSchoolCode = strval($g['schoolCode'] ?? ($g['school']['code'] ?? ''));
    if (isTestSchool($g['school'] ?? null, $gSchoolCode)) {
        continue;
    }
    if ($selectedGuideMonth === 'all' || ($g['monthRef'] ?? '') === $selectedGuideMonth) {
        $recs = $g['records'] ?? [];
        if (empty($recs) && !empty($g['id'])) {
            $recs = getGuideRecords($g['id']);
            $g['records'] = $recs;
        }
        $rC = count($recs);
        $totalGuidesCount++;
        $totalRecordsCount += $rC;

        foreach ($recs as $r) {
            $st = trim((string)($r['status'] ?? ''));
            $an = trim((string)($r['analyzed_by'] ?? ''));

            // O registro é considerado analisado se tem taxador identificado ou status concluído diferente de Pendente/vazio
            $isAnalyzed = (!empty($an) || (!empty($st) && $st !== 'Pendente'));

            if ($isAnalyzed) {
                $totalAnalyzedCount++;
                $statusKey = $st ?: 'Taxado';
                if (!isset($taxOptionsSummary[$statusKey])) {
                    $color = $colorMap[$statusKey] ?? 'gray';
                    if ($statusKey === 'Taxado') $color = 'green';
                    elseif (strpos($statusKey, 'Corrigir e Reenviar') !== false) $color = 'red';
                    elseif (strpos($statusKey, 'Não Trabalhado') !== false) $color = 'yellow';
                    elseif ($statusKey === 'Doc. Duplicidade') $color = 'purple';
                    elseif ($statusKey === 'Nada a Ser Taxado') $color = 'gray';

                    $cMeta = getStatusColorClass($color);
                    $taxOptionsSummary[$statusKey] = [
                        'label' => $statusKey,
                        'count' => 0,
                        'color' => $color,
                        'hex' => $cMeta['hex'],
                        'badgeClass' => $cMeta['badge']
                    ];
                }
                $taxOptionsSummary[$statusKey]['count']++;
            } else {
                $totalPendingAnalysisCount++;
            }
        }
        $filteredGuides[] = $g;
    }
}

uasort($taxOptionsSummary, fn($a, $b) => $b['count'] <=> $a['count']);
$percentAnalyzed = $totalRecordsCount > 0 ? round(($totalAnalyzedCount / $totalRecordsCount) * 100, 1) : 100;
?>
<div class="p-6 md:p-8 space-y-6 font-sans">
  <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
    <div>
      <h2 class="text-xl font-bold text-gray-950 flex items-center gap-2">
        <span class="text-blue-600"><?= icon('file-spreadsheet', 24) ?></span>
        <span>Planilha de Guias do Sistema</span>
      </h2>
      <p class="text-xs sm:text-sm text-gray-500 font-medium">
        Visão global em planilha de todas as guias de ocorrência e seus lançamentos para o mês de referência.
      </p>
    </div>
    
    <div class="flex items-center gap-2.5">
      <button 
        type="button"
        onclick="openTaxAnalysisChartModal()"
        class="px-3.5 py-2 bg-blue-50 hover:bg-blue-100 text-blue-700 active:scale-[0.98] rounded-xl font-bold text-xs transition-all flex items-center gap-2 border border-blue-200 cursor-pointer shadow-2xs"
        title="Visualizar gráfico de opções da análise do taxador"
      >
        <?= icon('bar-chart-2', 15) ?>
        <span>Gráfico da Taxação</span>
      </button>

      <button 
        type="button"
        onclick="exportGuiasGeralCSV()"
        class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 active:scale-[0.98] text-white rounded-xl font-bold text-xs transition-all flex items-center gap-2 shadow-xs cursor-pointer"
        title="Exportar para Excel (CSV)"
      >
        <?= icon('file-down', 16) ?>
        <span>Exportar Planilha</span>
      </button>
    </div>
  </div>

  <!-- Bento Stats Cards (Distribuição Exata de Análise do Taxador) -->
  <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3.5">
    <!-- Card 1: Mês de Referência -->
    <div class="p-4 bg-gray-50 rounded-2xl border border-gray-150 flex flex-col justify-between">
      <div>
        <span class="block text-[10px] font-bold uppercase tracking-wider text-gray-400 mb-1">Mês de Ref.</span>
        <span class="block text-xl font-black text-gray-800 tracking-tight"><?= htmlspecialchars($selectedGuideMonth) ?></span>
      </div>
      <span class="text-[10px] text-gray-400 font-medium mt-2 flex items-center gap-1">
        <?= icon('calendar-days', 12) ?> Competência
      </span>
    </div>

    <!-- Card 2: Total de Guias -->
    <div class="p-4 bg-blue-50/40 rounded-2xl border border-blue-100 flex flex-col justify-between">
      <div>
        <span class="block text-[10px] font-bold uppercase tracking-wider text-blue-500 mb-1">Total de Guias</span>
        <span class="block text-xl font-black text-blue-900 tracking-tight"><?= number_format($totalGuidesCount, 0, ',', '.') ?></span>
      </div>
      <span class="text-[10px] text-blue-600/80 font-medium mt-2 flex items-center gap-1">
        <?= icon('file-text', 12) ?> Guias cadastradas
      </span>
    </div>

    <!-- Card 3: Total de Registros -->
    <div class="p-4 bg-slate-50 rounded-2xl border border-slate-200/80 flex flex-col justify-between">
      <div>
        <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Total de Registros</span>
        <span class="block text-xl font-black text-slate-900 tracking-tight"><?= number_format($totalRecordsCount, 0, ',', '.') ?></span>
      </div>
      <span class="text-[10px] text-slate-500 font-medium mt-2 flex items-center gap-1">
        <?= icon('users', 12) ?> Lançamentos na rede
      </span>
    </div>

    <!-- Card 4: Registros Analisados pelo Taxador (CLICÁVEL COM GRÁFICO) -->
    <div 
      onclick="openTaxAnalysisChartModal()" 
      class="p-4 bg-gradient-to-br from-emerald-50/80 to-teal-50/40 rounded-2xl border-2 border-emerald-200 hover:border-emerald-400 hover:shadow-md cursor-pointer transition-all duration-200 active:scale-[0.98] group relative flex flex-col justify-between"
      title="Clique para visualizar o gráfico consolidado com a soma das opções de taxação"
    >
      <div>
        <div class="flex items-center justify-between gap-1 mb-1">
          <span class="block text-[10px] font-bold uppercase tracking-wider text-emerald-700">Registros Analisados</span>
          <span class="inline-flex items-center gap-1 text-[9px] font-black uppercase text-emerald-700 bg-emerald-100/90 px-1.5 py-0.5 rounded-full border border-emerald-200 group-hover:bg-emerald-600 group-hover:text-white transition-colors">
            <?= icon('bar-chart-2', 10) ?> Gráfico
          </span>
        </div>
        <div class="flex items-baseline gap-1.5">
          <span class="block text-xl font-black text-emerald-950 tracking-tight"><?= number_format($totalAnalyzedCount, 0, ',', '.') ?></span>
          <span class="text-xs font-bold text-emerald-700 font-mono">(<?= $percentAnalyzed ?>%)</span>
        </div>
      </div>
      <span class="text-[10px] text-emerald-800 font-bold mt-2 flex items-center gap-1 group-hover:underline">
        <?= icon('zoom-in', 12) ?> Clique p/ ver soma por opção
      </span>
    </div>

    <!-- Card 5: Registros Pendentes de Análise pelo Taxador -->
    <div class="p-4 <?= $totalPendingAnalysisCount === 0 ? 'bg-emerald-50/30 border border-emerald-100' : 'bg-amber-50/50 border border-amber-200' ?> rounded-2xl flex flex-col justify-between">
      <div>
        <span class="block text-[10px] font-bold uppercase tracking-wider <?= $totalPendingAnalysisCount === 0 ? 'text-emerald-700' : 'text-amber-600' ?> mb-1">Pendentes de Análise</span>
        <span class="block text-xl font-black <?= $totalPendingAnalysisCount === 0 ? 'text-emerald-950' : 'text-amber-900' ?> tracking-tight"><?= number_format($totalPendingAnalysisCount, 0, ',', '.') ?></span>
      </div>
      <div class="mt-2">
        <?php if ($totalPendingAnalysisCount === 0): ?>
          <span class="inline-flex items-center gap-1 text-[9px] font-bold text-emerald-800 bg-emerald-100/80 px-2 py-0.5 rounded-full border border-emerald-200">
            <?= icon('check', 10) ?> 100% Analisado
          </span>
        <?php else: ?>
          <span class="inline-flex items-center gap-1 text-[9px] font-bold text-amber-800 bg-amber-100 px-2 py-0.5 rounded-full border border-amber-200">
            <?= icon('clock', 10) ?> Aguardando Taxador
          </span>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Barra de Filtros Avançada -->
  <div class="bg-gray-50 rounded-2xl border border-gray-150 p-4 space-y-4">
    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-5 gap-3 text-xs">
      <div>
        <label class="block text-[10px] font-bold uppercase tracking-wider text-gray-400 mb-1">Mês de Referência</label>
        <select
          id="ggMonthFilter"
          class="w-full p-2 text-xs border border-gray-200 rounded-lg bg-white font-medium text-gray-700 outline-none cursor-pointer"
          onchange="changeGgMonth(this.value)"
        >
          <option value="all" <?= $selectedGuideMonth === 'all' ? 'selected' : '' ?>>Todos os meses</option>
          <?php foreach ($distinctMonths as $m): ?>
            <option value="<?= htmlspecialchars($m) ?>" <?= $m === $selectedGuideMonth ? 'selected' : '' ?>>
              <?= htmlspecialchars($m) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="block text-[10px] font-bold uppercase tracking-wider text-gray-400 mb-1">Tipo de Guia</label>
        <select
          id="ggTypeFilter"
          class="w-full p-2 text-xs border border-gray-200 rounded-lg bg-white font-medium text-gray-700 outline-none cursor-pointer"
          onchange="filterGuiasGeralTable()"
        >
          <option value="all">Todos os tipos</option>
          <?php foreach (GUIDE_TYPES as $gt): ?>
            <option value="<?= htmlspecialchars($gt) ?>"><?= htmlspecialchars($gt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="block text-[10px] font-bold uppercase tracking-wider text-gray-400 mb-1">Buscar Escola</label>
        <div class="relative">
          <span class="absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none"><?= icon('search', 13) ?></span>
          <input 
            type="text"
            id="ggSearchSchool"
            placeholder="Nome ou código..."
            class="w-full p-2 pl-8 border border-gray-200 rounded-lg bg-white text-gray-700 outline-none"
            oninput="filterGuiasGeralTable()"
          />
        </div>
      </div>

      <div>
        <label class="block text-[10px] font-bold uppercase tracking-wider text-gray-400 mb-1">Situação da Taxação</label>
        <select
          id="ggTaxFilter"
          class="w-full p-2 text-xs border border-gray-200 rounded-lg bg-white font-medium text-gray-700 outline-none cursor-pointer"
          onchange="filterGuiasGeralTable()"
        >
          <option value="all">Todas as situações</option>
          <option value="taxada">Totalmente Taxada</option>
          <option value="correcao">Com Pendência / Reenviar</option>
          <option value="parcial">Parcialmente Taxada</option>
          <option value="pendente">Pendente de Análise (Não Analisada)</option>
          <option value="vazia">Sem Lançamentos</option>
        </select>
      </div>

      <div>
        <label class="block text-[10px] font-bold uppercase tracking-wider text-gray-400 mb-1">Status da Assinatura</label>
        <select
          id="ggSigFilter"
          class="w-full p-2 text-xs border border-gray-200 rounded-lg bg-white font-medium text-gray-700 outline-none cursor-pointer"
          onchange="filterGuiasGeralTable()"
        >
          <option value="all">Todos os status</option>
          <option value="signed">Assinada</option>
          <option value="pending">Pendente de Assinatura</option>
        </select>
      </div>
    </div>
  </div>

  <!-- Tabela de Guias -->
  <div class="bg-white rounded-2xl border border-gray-150 shadow-xs overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-left text-xs border-collapse" id="guiasGeralTable">
        <thead class="bg-gray-50/80 border-b border-gray-200 text-gray-500 font-bold uppercase text-[10px]">
          <tr>
            <th class="py-3 px-3 w-20">Mês Ref.</th>
            <th class="py-3 px-3">Escola / Município</th>
            <th class="py-3 px-3">Tipo da Guia</th>
            <th class="py-3 px-2 text-center w-12">Nº</th>
            <th class="py-3 px-2 text-center w-24">Lançamentos</th>
            <th class="py-3 px-3 text-center">Situação da Taxação</th>
            <th class="py-3 px-3 text-center">Assinatura Diretor</th>
            <th class="py-3 px-3 text-right">Ação</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100" id="guiasGeralTbody">
          <?php foreach ($filteredGuides as $g): 
            $sCode = strval($g['schoolCode'] ?? ($g['school']['code'] ?? ''));
            $sName = $g['school']['name'] ?? 'Escola ' . $sCode;
            $sMuni = $g['school']['municipality'] ?? '—';
            $gType = $g['type'] ?? '—';
            $gNum = $g['number'] ?? '01';
            $gMonth = $g['monthRef'] ?? '—';
            $recs = $g['records'] ?? [];
            $rC = count($recs);
            $sig = $g['signature'] ?? null;

            // Determina a Situação da Taxação da Guia
            $taxSituationKey = 'vazia';
            $taxSituationLabel = 'Sem Lançamentos';
            $taxSituationBadge = 'bg-gray-100 text-gray-600 border-gray-200';
            $taxSituationIcon = 'minus-circle';

            if ($rC > 0) {
              $analyzedCount = 0;
              $hasPendency = false;
              foreach ($recs as $r) {
                $st = (string)($r['status'] ?? '');
                $an = trim((string)($r['analyzed_by'] ?? ''));
                if (
                  strpos($st, 'Corrigir e Reenviar') !== false ||
                  strpos($st, 'Reenviar') !== false ||
                  $st === 'Inconsistência'
                ) {
                  $hasPendency = true;
                  $analyzedCount++;
                } elseif (!empty($an) || in_array($st, ['Taxado', 'Taxado Parcialmente', 'PASEP Gerado', 'Nada a Ser Taxado', 'Doc. Duplicidade'])) {
                  $analyzedCount++;
                }
              }

              if ($hasPendency) {
                $taxSituationKey = 'correcao';
                $taxSituationLabel = 'Com Pendência';
                $taxSituationBadge = 'bg-rose-50 text-rose-700 border-rose-200';
                $taxSituationIcon = 'alert-circle';
              } elseif ($analyzedCount === $rC) {
                $taxSituationKey = 'taxada';
                $taxSituationLabel = 'Totalmente Taxada';
                $taxSituationBadge = 'bg-emerald-50 text-emerald-800 border-emerald-200';
                $taxSituationIcon = 'check-circle';
              } elseif ($analyzedCount > 0) {
                $taxSituationKey = 'parcial';
                $taxSituationLabel = "Parcial ({$analyzedCount}/{$rC})";
                $taxSituationBadge = 'bg-cyan-50 text-cyan-800 border-cyan-200';
                $taxSituationIcon = 'clock';
              } else {
                $taxSituationKey = 'pendente';
                $taxSituationLabel = 'Pendente de Análise';
                $taxSituationBadge = 'bg-amber-50 text-amber-800 border-amber-200';
                $taxSituationIcon = 'clock';
              }
            }
          ?>
          <tr 
            class="hover:bg-blue-50/20 transition-colors gg-row"
            data-search="<?= htmlspecialchars(mb_strtolower($sName . ' ' . $sCode)) ?>"
            data-type="<?= htmlspecialchars($gType) ?>"
            data-sig="<?= $sig ? 'signed' : 'pending' ?>"
            data-taxstatus="<?= htmlspecialchars($taxSituationKey) ?>"
          >
            <td class="py-2.5 px-3 font-mono font-bold text-gray-800 whitespace-nowrap"><?= htmlspecialchars($gMonth) ?></td>
            <td class="py-2.5 px-3">
              <p class="font-bold text-gray-900 leading-tight"><?= htmlspecialchars($sName) ?></p>
              <p class="text-[10px] text-gray-400 font-mono mt-0.5"><?= htmlspecialchars($sMuni) ?> &bull; CÓD: <?= htmlspecialchars($sCode) ?></p>
            </td>
            <td class="py-2.5 px-3 font-bold text-gray-800"><?= htmlspecialchars($gType) ?></td>
            <td class="py-2.5 px-2 text-center font-mono font-bold text-gray-700"><?= htmlspecialchars($gNum) ?></td>
            <td class="py-2.5 px-2 text-center font-bold text-gray-900"><?= $rC ?></td>
            <td class="py-2.5 px-3 text-center">
              <span class="inline-flex items-center gap-1 text-[10px] font-bold px-2.5 py-0.5 rounded-full border <?= $taxSituationBadge ?>">
                <?= icon($taxSituationIcon, 11) ?>
                <span><?= htmlspecialchars($taxSituationLabel) ?></span>
              </span>
            </td>
            <td class="py-2.5 px-3 text-center">
              <?php if ($sig): ?>
                <span class="inline-flex items-center gap-1 text-[10px] text-emerald-700 font-bold bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">
                  <?= icon('shield', 11) ?>
                  <span>Assinada</span>
                </span>
              <?php else: ?>
                <span class="text-[10px] text-amber-700 font-bold bg-amber-50 px-2 py-0.5 rounded-full border border-amber-200">
                  Pendente
                </span>
              <?php endif; ?>
            </td>
            <td class="py-2.5 px-3 text-right">
              <a 
                href="index.php?view=guide&type=<?= urlencode($gType) ?>&school=<?= urlencode($sCode) ?>&month=<?= urlencode($gMonth) ?>"
                class="px-2.5 py-1 bg-blue-50 text-blue-600 hover:bg-blue-600 hover:text-white rounded-lg font-bold text-[11px] transition inline-flex items-center gap-1"
              >
                <span>Abrir Guia</span>
                <?= icon('chevron-right', 12) ?>
              </a>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal Gráfico: Soma de Opção da Análise do Taxador -->
<div 
  id="modalTaxOptionsChart" 
  class="fixed inset-0 z-50 bg-black/60 backdrop-blur-xs flex items-center justify-center p-4 hidden"
  onclick="if(event.target === this) closeTaxAnalysisChartModal()"
>
  <div class="bg-white rounded-3xl shadow-2xl max-w-2xl w-full border border-gray-150 overflow-hidden flex flex-col max-h-[90vh] animate-in fade-in zoom-in-95 duration-200">
    <!-- Header -->
    <div class="p-6 border-b border-gray-150 bg-gray-50/70 flex items-center justify-between shrink-0">
      <div class="flex items-center gap-3.5">
        <div class="w-11 h-11 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center border border-emerald-100 shadow-2xs">
          <?= icon('bar-chart-2', 22) ?>
        </div>
        <div>
          <h3 class="text-base sm:text-lg font-black text-gray-950 tracking-tight flex items-center gap-2">
            <span>Soma das Opções de Análise do Taxador</span>
          </h3>
          <p class="text-xs text-gray-500 font-medium">
            Competência: <strong class="text-gray-800"><?= htmlspecialchars($selectedGuideMonth) ?></strong> • Total de <strong class="text-emerald-700 font-bold"><?= number_format($totalAnalyzedCount, 0, ',', '.') ?></strong> lançamentos analisados
          </p>
        </div>
      </div>
      <button 
        type="button" 
        onclick="closeTaxAnalysisChartModal()" 
        class="w-9 h-9 rounded-xl text-gray-400 hover:text-gray-700 hover:bg-gray-200/60 transition flex items-center justify-center cursor-pointer"
        title="Fechar Janela"
      >
        <?= icon('x', 18) ?>
      </button>
    </div>

    <!-- Body com Rolagem -->
    <div class="p-6 space-y-6 overflow-y-auto flex-1">
      <!-- Mini Cards Indicadores -->
      <div class="grid grid-cols-3 gap-3 text-center">
        <div class="p-3 bg-emerald-50/50 rounded-2xl border border-emerald-100">
          <span class="block text-[10px] font-bold uppercase tracking-wider text-emerald-700">Total Analisado</span>
          <span class="block text-lg font-black text-emerald-950 mt-0.5"><?= number_format($totalAnalyzedCount, 0, ',', '.') ?></span>
          <span class="text-[9px] font-semibold text-emerald-600"><?= $percentAnalyzed ?>% da competência</span>
        </div>
        <div class="p-3 bg-blue-50/50 rounded-2xl border border-blue-100">
          <span class="block text-[10px] font-bold uppercase tracking-wider text-blue-700">Homologados</span>
          <?php 
            $homologados = ($taxOptionsSummary['Taxado']['count'] ?? 0) + ($taxOptionsSummary['Nada a Ser Taxado']['count'] ?? 0) + ($taxOptionsSummary['Doc. Duplicidade']['count'] ?? 0);
            $pctHomol = $totalAnalyzedCount > 0 ? round(($homologados / $totalAnalyzedCount) * 100, 1) : 0;
          ?>
          <span class="block text-lg font-black text-blue-950 mt-0.5"><?= number_format($homologados, 0, ',', '.') ?></span>
          <span class="text-[9px] font-semibold text-blue-600"><?= $pctHomol ?>% da taxação</span>
        </div>
        <div class="p-3 bg-rose-50/50 rounded-2xl border border-rose-100">
          <span class="block text-[10px] font-bold uppercase tracking-wider text-rose-700">Com Pendência</span>
          <?php 
            $pendencias = $totalAnalyzedCount - $homologados;
            $pctPend = $totalAnalyzedCount > 0 ? round(($pendencias / $totalAnalyzedCount) * 100, 1) : 0;
          ?>
          <span class="block text-lg font-black text-rose-950 mt-0.5"><?= number_format($pendencias, 0, ',', '.') ?></span>
          <span class="text-[9px] font-semibold text-rose-600"><?= $pctPend ?>% p/ reenvio</span>
        </div>
      </div>

      <!-- Barra de Distribuição Proporcional Acumulada (100% Stacked Bar) -->
      <div>
        <div class="flex justify-between items-center mb-1.5 text-xs">
          <span class="font-bold text-gray-700">Distribuição Visual Proporcional</span>
          <span class="text-[11px] font-semibold text-gray-400">100% dos Lançamentos Analisados</span>
        </div>
        <div class="w-full h-4 rounded-xl overflow-hidden flex bg-gray-100 border border-gray-200 shadow-inner">
          <?php foreach ($taxOptionsSummary as $opt): 
            $pct = $totalAnalyzedCount > 0 ? round(($opt['count'] / $totalAnalyzedCount) * 100, 2) : 0;
            if ($pct <= 0) continue;
          ?>
            <div 
              style="width: <?= $pct ?>%; background-color: <?= $opt['hex'] ?>;" 
              class="h-full transition-all duration-500 hover:opacity-85" 
              title="<?= htmlspecialchars($opt['label']) ?>: <?= number_format($opt['count'], 0, ',', '.') ?> (<?= $pct ?>%)"
            ></div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Gráfico de Barras com Detalhamento de Cada Opção -->
      <div class="space-y-3.5">
        <h4 class="text-xs font-bold uppercase tracking-wider text-gray-400">
          Detalhamento por Opção da Análise do Taxador
        </h4>

        <div class="space-y-3">
          <?php foreach ($taxOptionsSummary as $opt): 
            $pct = $totalAnalyzedCount > 0 ? round(($opt['count'] / $totalAnalyzedCount) * 100, 2) : 0;
          ?>
            <div class="p-3.5 bg-gray-50/80 rounded-2xl border border-gray-150 hover:bg-gray-50 transition">
              <div class="flex items-center justify-between gap-2 mb-2">
                <div class="flex items-center gap-2">
                  <span class="w-3 h-3 rounded-full shrink-0" style="background-color: <?= $opt['hex'] ?>;"></span>
                  <span class="font-bold text-xs text-gray-900"><?= htmlspecialchars($opt['label']) ?></span>
                </div>
                <div class="flex items-center gap-3">
                  <span class="font-black text-sm text-gray-950 font-mono"><?= number_format($opt['count'], 0, ',', '.') ?></span>
                  <span class="text-xs font-bold px-2 py-0.5 rounded-full border text-gray-700 bg-white shadow-2xs font-mono">
                    <?= number_format($pct, 2, ',', '.') ?>%
                  </span>
                  <button 
                    type="button" 
                    onclick="filterByModalOption('<?= htmlspecialchars(addslashes($opt['label'])) ?>')"
                    class="text-[10px] text-blue-600 hover:text-blue-800 font-bold hover:underline cursor-pointer"
                    title="Filtrar guias com este status na tabela da planilha"
                  >
                    Filtrar
                  </button>
                </div>
              </div>

              <!-- Barra de Progresso Individual -->
              <div class="w-full bg-gray-200/80 h-2.5 rounded-full overflow-hidden">
                <div 
                  class="h-full rounded-full transition-all duration-700" 
                  style="width: <?= $pct ?>%; background-color: <?= $opt['hex'] ?>;"
                ></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- Footer -->
    <div class="p-4 border-t border-gray-150 bg-gray-50 flex items-center justify-between shrink-0">
      <div class="text-[11px] text-gray-500 font-medium flex items-center gap-1.5">
        <?= icon('info', 14) ?>
        <span>Soma consolidada de opções dos pareceres oficiais dos taxadores.</span>
      </div>
      <div class="flex items-center gap-2">
        <button 
          type="button" 
          onclick="window.print()" 
          class="px-3.5 py-1.5 bg-white hover:bg-gray-100 text-gray-700 rounded-xl text-xs font-bold border border-gray-200 transition flex items-center gap-1.5 cursor-pointer shadow-2xs"
        >
          <?= icon('printer', 14) ?>
          <span>Imprimir</span>
        </button>
        <button 
          type="button" 
          onclick="closeTaxAnalysisChartModal()" 
          class="px-4 py-1.5 bg-gray-900 hover:bg-gray-800 text-white rounded-xl text-xs font-bold transition cursor-pointer shadow-2xs"
        >
          Fechar
        </button>
      </div>
    </div>
  </div>
</div>

<script>
function changeGgMonth(m) {
  const url = new URL(window.location.href);
  url.searchParams.set('guide_month', m);
  window.location.href = url.toString();
}

function openTaxAnalysisChartModal() {
  const m = document.getElementById('modalTaxOptionsChart');
  if (m) {
    m.classList.remove('hidden');
    m.classList.add('flex');
    document.body.style.overflow = 'hidden';
  }
}

function closeTaxAnalysisChartModal() {
  const m = document.getElementById('modalTaxOptionsChart');
  if (m) {
    m.classList.add('hidden');
    m.classList.remove('flex');
    document.body.style.overflow = '';
  }
}

function filterByModalOption(optionLabel) {
  closeTaxAnalysisChartModal();
  const taxFilter = document.getElementById('ggTaxFilter');
  if (taxFilter) {
    if (optionLabel.includes('Corrigir') || optionLabel.includes('Reenviar') || optionLabel.includes('Inconsistência')) {
      taxFilter.value = 'correcao';
    } else if (optionLabel === 'Taxado') {
      taxFilter.value = 'taxada';
    } else {
      taxFilter.value = 'all';
    }
    filterGuiasGeralTable();
  }
}

document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') {
    closeTaxAnalysisChartModal();
  }
});

function filterGuiasGeralTable() {
  const q = (document.getElementById('ggSearchSchool').value || '').toLowerCase().trim();
  const type = document.getElementById('ggTypeFilter').value;
  const sig = document.getElementById('ggSigFilter').value;
  const tax = document.getElementById('ggTaxFilter') ? document.getElementById('ggTaxFilter').value : 'all';

  const rows = document.querySelectorAll('#guiasGeralTbody .gg-row');
  rows.forEach(r => {
    const sSearch = r.getAttribute('data-search') || '';
    const sType = r.getAttribute('data-type') || '';
    const sSig = r.getAttribute('data-sig') || '';
    const sTax = r.getAttribute('data-taxstatus') || '';

    const matchSearch = !q || sSearch.includes(q);
    const matchType = (type === 'all' || sType === type);
    const matchSig = (sig === 'all' || sSig === sig);
    const matchTax = (tax === 'all' || sTax === tax);

    r.style.display = (matchSearch && matchType && matchSig && matchTax) ? '' : 'none';
  });
}

function exportGuiasGeralCSV() {
  let csv = "MesRef;Escola;Codigo;Municipio;TipoGuia;Numero;Lancamentos;SituacaoTaxacao;Assinatura\n";
  const rows = document.querySelectorAll('#guiasGeralTbody tr');
  rows.forEach(r => {
    if (r.style.display !== 'none') {
      const cols = r.querySelectorAll('td');
      if (cols.length >= 7) {
        const mes = cols[0].innerText.trim();
        const textParts = cols[1].innerText.split('\n');
        const name = textParts[0] || '';
        const code = (textParts[1] || '').replace(/.*CÓD:\s*/, '');
        const tipo = cols[2].innerText.trim();
        const num = cols[3].innerText.trim();
        const lanc = cols[4].innerText.trim();
        const taxSit = cols[5].innerText.trim();
        const sig = cols[6].innerText.trim();
        csv += `"${mes}";"${name}";"${code}";"";"${tipo}";"${num}";${lanc};"${taxSit}";"${sig}"\n`;
      }
    }
  });

  const blob = new Blob(["\uFEFF" + csv], { type: 'text/csv;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = `planilha_guias_${new Date().toISOString().slice(0, 10)}.csv`;
  a.click();
}
</script>
