<?php
/**
 * Tab 7: Painel de Controle dos Taxadores (100% fiel ao layout original)
 */
$distinctMonths = getDistinctGuideMonths();
// Ordena os meses (formato MM/AAAA) do mais recente para o mais antigo
usort($distinctMonths, static function ($a, $b) {
    $ka = preg_match('#^(\d{1,2})/(\d{4})$#', (string)$a, $ma) ? ($ma[2] . str_pad($ma[1], 2, '0', STR_PAD_LEFT)) : (string)$a;
    $kb = preg_match('#^(\d{1,2})/(\d{4})$#', (string)$b, $mb) ? ($mb[2] . str_pad($mb[1], 2, '0', STR_PAD_LEFT)) : (string)$b;
    return strcmp($kb, $ka);
});
$selectedTaxMonth = $_GET['tax_month'] ?? ($distinctMonths[0] ?? '10/2026');

// Mapa de escolas cadastradas (código => nome)
$schoolsNameMap = [];
foreach (($schools ?? listSchools()) as $sch) {
    $code = trim((string)($sch['code'] ?? ''));
    if ($code !== '') {
        $schoolsNameMap[$code] = trim((string)($sch['name'] ?? 'Escola ' . $code));
    }
}

$calcPercent = static function (int $done, int $total): int {
    return $total > 0 ? (int)floor(($done / $total) * 100) : 0;
};

// Consolidação por escola e por guia diretamente dos registros das guias (somente leitura).
// Registro ANALISADO = taxador selecionou qualquer opção de análise (status preenchido).
// Registro AGUARDANDO = status vazio.
$guidesBySchool = [];
$statsBySchool = [];
try {
    $stmtTax = getDb()->prepare("
        SELECT
            TRIM(COALESCE(school_code, '')) AS sc,
            guide_id,
            TRIM(COALESCE(guide_type, '')) AS guide_type,
            COUNT(*) AS total_recs,
            SUM(CASE WHEN TRIM(COALESCE(status, '')) <> '' THEN 1 ELSE 0 END) AS analyzed_recs
        FROM guide_records
        WHERE month_ref = ?
        GROUP BY TRIM(COALESCE(school_code, '')), guide_id, TRIM(COALESCE(guide_type, ''))
        ORDER BY TRIM(COALESCE(guide_type, '')) ASC
    ");
    $stmtTax->execute([(string)$selectedTaxMonth]);
    while ($row = $stmtTax->fetch(PDO::FETCH_ASSOC)) {
        $sc = (string)$row['sc'];
        $gTotal = (int)$row['total_recs'];
        $gAnalyzed = (int)$row['analyzed_recs'];
        $gPending = max(0, $gTotal - $gAnalyzed);

        $guidesBySchool[$sc][] = [
            'guideId' => (string)$row['guide_id'],
            'guideType' => (string)($row['guide_type'] !== '' ? $row['guide_type'] : 'Guia'),
            'total' => $gTotal,
            'analyzed' => $gAnalyzed,
            'pending' => $gPending,
            'percent' => $calcPercent($gAnalyzed, $gTotal),
        ];

        if (!isset($statsBySchool[$sc])) {
            $statsBySchool[$sc] = [
                'total' => 0,
                'analyzed' => 0,
                'pending' => 0,
                'guides' => 0,
                'pendingGuides' => 0,
            ];
        }
        $statsBySchool[$sc]['total'] += $gTotal;
        $statsBySchool[$sc]['analyzed'] += $gAnalyzed;
        $statsBySchool[$sc]['pending'] += $gPending;
        $statsBySchool[$sc]['guides'] += 1;
        if ($gPending > 0) {
            $statsBySchool[$sc]['pendingGuides'] += 1;
        }
    }
} catch (Throwable $e) {
    $guidesBySchool = [];
    $statsBySchool = [];
}

// Taxadores cadastrados
$taxadoresList = array_values(array_filter($users, fn($u) => ($u['role'] ?? '') === 'Taxador'));

$taxadorStats = [];
$allAssignedCodes = [];
foreach ($taxadoresList as $tax) {
    $assignedSchools = array_unique(array_map(static fn($c) => trim((string)$c), (array)($tax['assignedSchools'] ?? [])));
    $tTotal = 0;
    $tAnalyzed = 0;
    $tGuides = 0;
    $tPendingGuides = 0;

    foreach ($assignedSchools as $sCode) {
        if ($sCode === '') continue;
        $allAssignedCodes[$sCode] = true;
        $s = $statsBySchool[$sCode] ?? null;
        if (!$s) continue;
        $tTotal += $s['total'];
        $tAnalyzed += $s['analyzed'];
        $tGuides += $s['guides'];
        $tPendingGuides += $s['pendingGuides'];
    }

    $taxadorStats[$tax['email']] = [
        'total' => $tTotal,
        'analyzed' => $tAnalyzed,
        'pending' => max(0, $tTotal - $tAnalyzed),
        'guides' => $tGuides,
        'pendingGuides' => $tPendingGuides,
        'percent' => $calcPercent($tAnalyzed, $tTotal),
    ];
}

// Totais gerais (cada escola contada uma única vez, mesmo se atribuída a mais de um taxador)
$grandTotal = 0;
$grandAnalyzed = 0;
foreach (array_keys($allAssignedCodes) as $sCode) {
    $s = $statsBySchool[$sCode] ?? null;
    if (!$s) continue;
    $grandTotal += $s['total'];
    $grandAnalyzed += $s['analyzed'];
}
$grandPending = max(0, $grandTotal - $grandAnalyzed);
$grandPercent = $calcPercent($grandAnalyzed, $grandTotal);

$progressBarColor = static function (int $pct): string {
    if ($pct >= 100) return 'bg-emerald-500';
    if ($pct >= 70) return 'bg-blue-500';
    if ($pct >= 40) return 'bg-amber-500';
    return 'bg-rose-500';
};
?>
<div class="p-6 md:p-8 space-y-8 font-sans">
  <div class="bg-white p-6 rounded-2xl border border-gray-150 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
    <div>
      <h3 class="text-xl font-bold text-gray-800 flex items-center gap-2">
        <span class="text-blue-500"><?= icon('layout', 22) ?></span>
        <span>Painel de Controle dos Taxadores (<?= htmlspecialchars($selectedTaxMonth) ?>)</span>
      </h3>
      <p class="text-xs text-gray-500 font-medium mt-1">Progresso de análise de cada taxador. Um registro é considerado analisado quando o taxador seleciona uma opção de análise na coluna AÇÕES da guia.</p>
    </div>

    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
      <div>
        <select
          id="taxMonthSelector"
          class="p-2.5 text-xs border border-gray-200 rounded-xl bg-gray-50 font-bold text-gray-700 focus:ring-2 focus:ring-blue-500 outline-none cursor-pointer"
          onchange="changeTaxMonth(this.value)"
        >
          <?php foreach ($distinctMonths as $m): ?>
            <option value="<?= htmlspecialchars($m) ?>" <?= $m === $selectedTaxMonth ? 'selected' : '' ?>>
              Mês: <?= htmlspecialchars($m) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="relative max-w-xs w-full">
        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none">
          <?= icon('search', 16) ?>
        </span>
        <input 
          type="text"
          id="taxadorFilterSearch"
          placeholder="Filtrar por taxador..."
          class="w-full p-2.5 pl-9 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none text-xs"
          oninput="filterTaxadoresCards()"
        />
      </div>
    </div>
  </div>

  <!-- 4 Cartões KPI Bento -->
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="bg-blue-50 border border-blue-200 p-5 rounded-2xl flex items-center gap-4">
      <div class="p-3 bg-blue-100 text-blue-600 rounded-xl">
        <?= icon('file-text', 24) ?>
      </div>
      <div>
        <span class="text-[10px] uppercase font-bold text-blue-600">Total de Registros</span>
        <h4 class="text-2xl font-black text-blue-950 mt-0.5"><?= sprintf('%02d', $grandTotal) ?></h4>
      </div>
    </div>

    <div class="bg-emerald-50 border border-emerald-200 p-5 rounded-2xl flex items-center gap-4">
      <div class="p-3 bg-emerald-100 text-emerald-600 rounded-xl">
        <?= icon('check-circle-2', 24) ?>
      </div>
      <div>
        <span class="text-[10px] uppercase font-bold text-emerald-600">Analisados</span>
        <h4 class="text-2xl font-black text-emerald-950 mt-0.5"><?= sprintf('%02d', $grandAnalyzed) ?></h4>
      </div>
    </div>

    <div class="bg-amber-50 border border-amber-200 p-5 rounded-2xl flex items-center gap-4">
      <div class="p-3 bg-amber-100 text-amber-600 rounded-xl">
        <?= icon('clock', 24) ?>
      </div>
      <div>
        <span class="text-[10px] uppercase font-bold text-amber-600">Aguardando Análise</span>
        <h4 class="text-2xl font-black text-amber-900 mt-0.5"><?= sprintf('%02d', $grandPending) ?></h4>
      </div>
    </div>

    <div class="bg-white border border-gray-200 p-5 rounded-2xl flex flex-col justify-center gap-2">
      <div class="flex items-center justify-between">
        <span class="text-[10px] uppercase font-bold text-gray-500">Progresso Geral</span>
        <span class="text-2xl font-black text-gray-900"><?= $grandPercent ?>%</span>
      </div>
      <div class="w-full h-2.5 bg-gray-100 rounded-full overflow-hidden">
        <div class="h-full rounded-full <?= $progressBarColor($grandPercent) ?>" style="width: <?= $grandPercent ?>%;"></div>
      </div>
    </div>
  </div>

  <!-- Lista dos Taxadores -->
  <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 items-start" id="taxadoresCardsGrid">
    <?php foreach ($taxadoresList as $tIdx => $tax): 
      $tEmail = $tax['email'];
      $tName = $tax['name'];
      $st = $taxadorStats[$tEmail] ?? ['total' => 0, 'analyzed' => 0, 'pending' => 0, 'guides' => 0, 'pendingGuides' => 0, 'percent' => 0];
      $tAssigned = array_values(array_unique(array_filter(array_map(static fn($c) => trim((string)$c), (array)($tax['assignedSchools'] ?? [])))));
      usort($tAssigned, static function ($a, $b) use ($schoolsNameMap) {
          return strcasecmp($schoolsNameMap[$a] ?? $a, $schoolsNameMap[$b] ?? $b);
      });
    ?>
    <div 
      class="taxador-card bg-white rounded-2xl border border-gray-150 p-6 shadow-xs hover:shadow-md transition-all flex flex-col justify-between"
      data-name="<?= htmlspecialchars(mb_strtolower($tName)) ?>"
      data-email="<?= htmlspecialchars(mb_strtolower($tEmail)) ?>"
    >
      <div>
        <div class="flex items-start justify-between mb-4">
          <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-black text-sm">
              <?= mb_substr($tName, 0, 1) ?>
            </div>
            <div>
              <h4 class="font-bold text-gray-900 text-xs sm:text-sm line-clamp-1"><?= htmlspecialchars($tName) ?></h4>
              <p class="text-[10px] text-gray-400 font-mono"><?= htmlspecialchars($tEmail) ?></p>
            </div>
          </div>
          <span class="text-[10px] font-bold text-blue-700 bg-blue-50 border border-blue-200 px-2 py-0.5 rounded-md">
            <?= count($tAssigned) ?> escolas
          </span>
        </div>

        <!-- Progresso do Taxador -->
        <div class="mb-4">
          <div class="flex items-center justify-between mb-1">
            <span class="text-[10px] font-black uppercase text-gray-500">Progresso da Análise</span>
            <span class="text-sm font-black text-gray-900"><?= (int)$st['percent'] ?>%</span>
          </div>
          <div class="w-full h-2.5 bg-gray-100 rounded-full overflow-hidden">
            <div class="h-full rounded-full transition-all <?= $progressBarColor((int)$st['percent']) ?>" style="width: <?= (int)$st['percent'] ?>%;"></div>
          </div>
        </div>

        <div class="grid grid-cols-3 gap-2 mb-4">
          <div class="p-2.5 bg-blue-50/80 rounded-xl border border-blue-200">
            <span class="text-[9px] font-black uppercase text-blue-700 block mb-0.5">Total</span>
            <span class="text-lg font-black text-blue-950"><?= (int)$st['total'] ?></span>
            <span class="block text-[9px] text-blue-600 font-bold"><?= (int)$st['guides'] ?> guias</span>
          </div>
          <div class="p-2.5 bg-emerald-50/80 rounded-xl border border-emerald-200">
            <span class="text-[9px] font-black uppercase text-emerald-700 block mb-0.5">Analisados</span>
            <span class="text-lg font-black text-emerald-950"><?= (int)$st['analyzed'] ?></span>
          </div>
          <div class="p-2.5 bg-amber-50/80 rounded-xl border border-amber-200">
            <span class="text-[9px] font-black uppercase text-amber-700 block mb-0.5">Aguardando</span>
            <span class="text-lg font-black text-amber-900"><?= (int)$st['pending'] ?></span>
            <span class="block text-[9px] text-amber-600 font-bold"><?= (int)$st['pendingGuides'] ?> guias</span>
          </div>
        </div>
      </div>

      <button
        type="button"
        onclick="toggleTaxadorSchools('taxSchools_<?= $tIdx ?>', this)"
        class="w-full py-2 bg-gray-50 hover:bg-blue-50 text-gray-600 hover:text-blue-700 rounded-xl font-bold text-xs text-center transition border border-gray-150 flex items-center justify-center gap-1.5 cursor-pointer"
      >
        <span>Ver Escolas deste Taxador</span>
        <span class="tax-chevron text-[10px] transition-transform">&#9660;</span>
      </button>

      <!-- Lista expansível de Escolas deste Taxador -->
      <div id="taxSchools_<?= $tIdx ?>" class="hidden mt-4 pt-4 border-t border-gray-150 space-y-2 max-h-[420px] overflow-y-auto pr-1">
        <?php if (empty($tAssigned)): ?>
          <p class="text-[11px] text-gray-400 text-center py-2">Nenhuma escola vinculada a este taxador.</p>
        <?php else: ?>
          <?php foreach ($tAssigned as $sIdx => $sCode):
            $sName = $schoolsNameMap[$sCode] ?? ('Escola ' . $sCode);
            $sStat = $statsBySchool[$sCode] ?? ['total' => 0, 'analyzed' => 0, 'pending' => 0, 'guides' => 0, 'pendingGuides' => 0];
            $sPct = $calcPercent((int)$sStat['analyzed'], (int)$sStat['total']);
            $sGuides = $guidesBySchool[$sCode] ?? [];
          ?>
            <div class="rounded-xl border border-gray-200 bg-gray-50/70 overflow-hidden">
              <button
                type="button"
                onclick="toggleSchoolGuides('taxSchoolGuides_<?= $tIdx ?>_<?= $sIdx ?>', this)"
                class="w-full text-left p-2.5 hover:bg-white transition cursor-pointer"
              >
                <div class="flex items-center justify-between gap-2 mb-1.5">
                  <span class="text-[11px] font-bold text-gray-900 truncate" title="<?= htmlspecialchars($sCode . ' - ' . $sName) ?>">
                    <span class="font-mono text-gray-500"><?= htmlspecialchars($sCode) ?></span> &bull; <?= htmlspecialchars($sName) ?>
                  </span>
                  <span class="shrink-0 text-[10px] font-black text-gray-700"><?= $sPct ?>%</span>
                </div>
                <div class="grid grid-cols-3 gap-1.5 text-center">
                  <div class="bg-blue-50 border border-blue-100 rounded-lg py-1 px-1.5">
                    <span class="block text-[8px] font-black uppercase text-blue-600">Total</span>
                    <span class="text-xs font-black text-blue-950"><?= (int)$sStat['total'] ?></span>
                  </div>
                  <div class="bg-emerald-50 border border-emerald-100 rounded-lg py-1 px-1.5">
                    <span class="block text-[8px] font-black uppercase text-emerald-600">Analisados</span>
                    <span class="text-xs font-black text-emerald-950"><?= (int)$sStat['analyzed'] ?></span>
                  </div>
                  <div class="bg-amber-50 border border-amber-100 rounded-lg py-1 px-1.5">
                    <span class="block text-[8px] font-black uppercase text-amber-600">Aguardando</span>
                    <span class="text-xs font-black text-amber-900"><?= (int)$sStat['pending'] ?></span>
                  </div>
                </div>
              </button>

              <!-- Guias desta Escola -->
              <div id="taxSchoolGuides_<?= $tIdx ?>_<?= $sIdx ?>" class="hidden border-t border-gray-200 bg-white p-2.5 space-y-1.5">
                <?php if (empty($sGuides)): ?>
                  <p class="text-[10px] text-gray-400 text-center py-1">Nenhuma guia lançada neste mês.</p>
                <?php else: ?>
                  <?php foreach ($sGuides as $gItem): ?>
                    <div class="p-2 rounded-lg border border-gray-150 bg-gray-50/50">
                      <div class="flex items-center justify-between gap-2 mb-1">
                        <span class="text-[10px] font-black text-gray-800 truncate"><?= htmlspecialchars($gItem['guideType']) ?></span>
                        <div class="flex items-center gap-2 shrink-0">
                          <span class="text-[10px] font-black text-gray-600"><?= (int)$gItem['percent'] ?>%</span>
                          <a href="index.php?view=guide&id=<?= urlencode($gItem['guideId']) ?>" class="text-[10px] font-bold text-blue-600 hover:underline">Abrir</a>
                        </div>
                      </div>
                      <div class="grid grid-cols-3 gap-1.5 text-center">
                        <div class="bg-blue-50/70 rounded py-0.5 px-1">
                          <span class="block text-[8px] font-bold uppercase text-blue-600">Total</span>
                          <span class="text-[11px] font-black text-blue-950"><?= (int)$gItem['total'] ?></span>
                        </div>
                        <div class="bg-emerald-50/70 rounded py-0.5 px-1">
                          <span class="block text-[8px] font-bold uppercase text-emerald-600">Analisados</span>
                          <span class="text-[11px] font-black text-emerald-950"><?= (int)$gItem['analyzed'] ?></span>
                        </div>
                        <div class="bg-amber-50/70 rounded py-0.5 px-1">
                          <span class="block text-[8px] font-bold uppercase text-amber-600">Aguardando</span>
                          <span class="text-[11px] font-black text-amber-900"><?= (int)$gItem['pending'] ?></span>
                        </div>
                      </div>
                    </div>
                  <?php endforeach; ?>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<script>
function changeTaxMonth(m) {
  const url = new URL(window.location.href);
  url.searchParams.set('tax_month', m);
  window.location.href = url.toString();
}

function filterTaxadoresCards() {
  const q = (document.getElementById('taxadorFilterSearch').value || '').toLowerCase().trim();
  const cards = document.querySelectorAll('#taxadoresCardsGrid .taxador-card');
  cards.forEach(c => {
    const name = c.getAttribute('data-name') || '';
    const email = c.getAttribute('data-email') || '';
    c.style.display = (!q || name.includes(q) || email.includes(q)) ? '' : 'none';
  });
}

function toggleTaxadorSchools(panelId, btn) {
  const el = document.getElementById(panelId);
  if (!el) return;
  const isHidden = el.classList.contains('hidden');
  el.classList.toggle('hidden');
  if (btn) {
    const label = btn.querySelector('span:first-child');
    const chev = btn.querySelector('.tax-chevron');
    if (label) label.textContent = isHidden ? 'Ocultar Escolas deste Taxador' : 'Ver Escolas deste Taxador';
    if (chev) chev.style.transform = isHidden ? 'rotate(180deg)' : '';
  }
}

function toggleSchoolGuides(panelId) {
  const el = document.getElementById(panelId);
  if (el) el.classList.toggle('hidden');
}
</script>
