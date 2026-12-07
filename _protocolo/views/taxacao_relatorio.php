<?php
/**
 * SISAP - Relatório Gerencial da Taxação por Escola
 * Exibe quantidade de documentos enviados por escola, pendências de Inspeção e Taxação,
 * totais por escola e relação de escolas sem nenhum envio.
 */

require_once __DIR__ . '/../includes/icons.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

$currentUser = getAuthenticatedUser();
if (!$currentUser) {
    header('Location: index.php?view=login');
    exit;
}

$report = getTaxacaoSchoolReport($currentUser);
$summary = $report['summary'];
$schools = $report['schools'];
$municipalities = $report['municipalities'];
$zeroDocSchools = array_values(array_filter($schools, static fn($s) => (int)$s['totalDocs'] === 0));
?>

<div class="w-[calc(98%+3px)] max-w-full mx-auto px-2 sm:px-4 py-4 sm:py-6">

  <!-- Cabeçalho -->
  <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4 mb-6 print:mb-4">
    <div class="flex items-center gap-3.5">
      <a href="index.php?view=taxacao" class="p-2.5 sm:p-3 bg-white border border-gray-200 rounded-2xl text-gray-500 hover:text-rose-600 transition shadow-2xs shrink-0 print:hidden" title="Voltar ao App Taxação">
        <?= icon('chevron-left', 22) ?>
      </a>
      <div>
        <div class="flex items-center gap-2 mb-1 flex-wrap">
          <span class="w-7 h-7 bg-indigo-600 text-white rounded-xl flex items-center justify-center shadow-xs shrink-0"><?= icon('bar-chart-2', 17) ?></span>
          <h1 class="text-xl sm:text-2xl lg:text-3xl font-black text-gray-900 tracking-tight">
            Relatório da Taxação por Escola
          </h1>
          <span class="text-xs font-bold text-gray-500 bg-gray-100 px-2.5 py-0.5 rounded-full">
            SRE Januária &bull; DIPE
          </span>
        </div>
        <p class="text-xs text-gray-500 font-medium">
          Consolidado de documentos enviados por escola, análises pendentes (Inspetor e Taxador) e escolas sem envio.
        </p>
      </div>
    </div>

    <div class="flex flex-wrap items-center gap-2 ml-auto print:hidden">
      <a href="index.php?view=taxacao" class="flex items-center gap-2 px-3.5 py-2.5 bg-white border border-gray-200 hover:border-gray-300 hover:bg-gray-50 text-gray-700 rounded-2xl font-bold text-xs shadow-2xs transition">
        <?= icon('arrow-left', 15) ?>
        <span>Voltar à Taxação</span>
      </a>
      <button type="button" onclick="exportTaxReportCsv()" class="flex items-center gap-2 px-3.5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-2xl font-bold text-xs shadow-xs transition cursor-pointer">
        <?= icon('download', 15) ?>
        <span>Exportar Excel (CSV)</span>
      </button>
      <button type="button" onclick="window.print()" class="flex items-center gap-2 px-3.5 py-2.5 bg-gray-900 hover:bg-black text-white rounded-2xl font-bold text-xs shadow-xs transition cursor-pointer">
        <?= icon('printer', 15) ?>
        <span>Imprimir</span>
      </button>
    </div>
  </div>

  <!-- Cards de Resumo (KPIs) -->
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 mb-6">
    <button type="button" onclick="setReportQuickFilter('all')" class="text-left bg-white rounded-2xl border border-gray-200 p-4 shadow-2xs hover:border-gray-300 transition cursor-pointer">
      <div class="flex items-center justify-between mb-1">
        <span class="text-[11px] font-bold text-gray-500 uppercase tracking-wider">Total de Documentos</span>
        <span class="text-gray-400"><?= icon('file-text', 16) ?></span>
      </div>
      <div class="text-2xl font-black text-gray-900"><?= (int)$summary['totalDocs'] ?></div>
      <div class="text-[11px] text-gray-500 mt-0.5"><?= (int)$summary['totalCompletedTax'] ?> taxado(s)</div>
    </button>

    <button type="button" onclick="setReportQuickFilter('pending_insp')" class="text-left bg-white rounded-2xl border border-amber-200 p-4 shadow-2xs hover:border-amber-300 transition cursor-pointer">
      <div class="flex items-center justify-between mb-1">
        <span class="text-[11px] font-bold text-amber-700 uppercase tracking-wider">Pendente Inspetor</span>
        <span class="text-amber-500"><?= icon('clock', 16) ?></span>
      </div>
      <div class="text-2xl font-black text-amber-700"><?= (int)$summary['totalPendingInsp'] ?></div>
      <div class="text-[11px] text-amber-600/80 mt-0.5">Aguardando inspeção</div>
    </button>

    <button type="button" onclick="setReportQuickFilter('pending_tax')" class="text-left bg-white rounded-2xl border border-indigo-200 p-4 shadow-2xs hover:border-indigo-300 transition cursor-pointer">
      <div class="flex items-center justify-between mb-1">
        <span class="text-[11px] font-bold text-indigo-700 uppercase tracking-wider">Pendente Taxador</span>
        <span class="text-indigo-500"><?= icon('clock', 16) ?></span>
      </div>
      <div class="text-2xl font-black text-indigo-700"><?= (int)$summary['totalPendingTax'] ?></div>
      <div class="text-[11px] text-indigo-600/80 mt-0.5">Aguardando / corrigir</div>
    </button>

    <button type="button" onclick="setReportQuickFilter('with_docs')" class="text-left bg-white rounded-2xl border border-emerald-200 p-4 shadow-2xs hover:border-emerald-300 transition cursor-pointer">
      <div class="flex items-center justify-between mb-1">
        <span class="text-[11px] font-bold text-emerald-700 uppercase tracking-wider">Escolas com Envios</span>
        <span class="text-emerald-500"><?= icon('check-circle', 16) ?></span>
      </div>
      <div class="text-2xl font-black text-emerald-700"><?= (int)$summary['schoolsWithDocs'] ?> <span class="text-xs font-bold text-gray-400">/ <?= (int)$summary['totalSchools'] ?></span></div>
      <div class="text-[11px] text-emerald-600/80 mt-0.5">Encaminharam documentos</div>
    </button>

    <button type="button" onclick="setReportQuickFilter('without_docs')" class="text-left bg-rose-50/70 rounded-2xl border border-rose-200 p-4 shadow-2xs hover:border-rose-300 transition cursor-pointer">
      <div class="flex items-center justify-between mb-1">
        <span class="text-[11px] font-bold text-rose-700 uppercase tracking-wider">Sem Nenhum Envio</span>
        <span class="text-rose-500"><?= icon('alert-triangle', 16) ?></span>
      </div>
      <div class="text-2xl font-black text-rose-700"><?= (int)$summary['schoolsWithoutDocs'] ?></div>
      <div class="text-[11px] text-rose-600 mt-0.5">0 documentos enviados</div>
    </button>
  </div>

  <!-- Barra de Filtros -->
  <div class="bg-white rounded-2xl border border-gray-200 p-3.5 shadow-2xs mb-4 flex flex-col lg:flex-row items-stretch lg:items-center gap-3 print:hidden">
    <div class="relative flex-1 min-w-[200px]">
      <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"><?= icon('search', 15) ?></span>
      <input
        type="text"
        id="repSearchInput"
        oninput="filterTaxReportTable()"
        placeholder="Buscar por escola, código ou município..."
        class="w-full pl-9 pr-3 py-2 bg-gray-50 border border-gray-200 rounded-xl text-xs font-medium text-gray-800 focus:outline-none focus:border-indigo-500"
      />
    </div>

    <select id="repMuniFilter" onchange="filterTaxReportTable()" class="px-3 py-2 bg-gray-50 border border-gray-200 rounded-xl text-xs font-bold text-gray-700 focus:outline-none focus:border-indigo-500">
      <option value="">Todos os Municípios</option>
      <?php foreach ($municipalities as $m): ?>
        <option value="<?= htmlspecialchars(mb_strtolower($m, 'UTF-8')) ?>"><?= htmlspecialchars($m) ?></option>
      <?php endforeach; ?>
    </select>

    <select id="repStatusFilter" onchange="filterTaxReportTable()" class="px-3 py-2 bg-gray-50 border border-gray-200 rounded-xl text-xs font-bold text-gray-700 focus:outline-none focus:border-indigo-500">
      <option value="all">Todas as Escolas</option>
      <option value="with_docs">Com Envios (&gt; 0 docs)</option>
      <option value="without_docs">Sem Nenhum Envio (0 docs)</option>
      <option value="pending_insp">Com Pendência do Inspetor</option>
      <option value="pending_tax">Com Pendência do Taxador</option>
    </select>

    <select id="repSortSelect" onchange="sortTaxReportTable()" class="px-3 py-2 bg-gray-50 border border-gray-200 rounded-xl text-xs font-bold text-gray-700 focus:outline-none focus:border-indigo-500">
      <option value="name_asc">Ordenar: Escola (A–Z)</option>
      <option value="docs_desc">Ordenar: Maior Total de Docs</option>
      <option value="insp_desc">Ordenar: Maior Pendência Inspetor</option>
      <option value="tax_desc">Ordenar: Maior Pendência Taxador</option>
    </select>
  </div>

  <!-- Tabela Consolidada por Escola -->
  <div class="bg-white rounded-3xl border border-gray-200 shadow-sm overflow-hidden mb-6">
    <div class="px-4 py-3 bg-gray-50 border-b border-gray-200 flex items-center justify-between text-xs">
      <span class="font-black text-gray-800 uppercase tracking-wider">Detalhamento por Escola</span>
      <span id="repVisibleCount" class="font-bold text-gray-500"><?= count($schools) ?> escola(s)</span>
    </div>
    <div class="overflow-x-auto">
      <table id="taxReportTable" class="w-full text-left border-collapse text-xs">
        <thead>
          <tr class="bg-gray-50/80 border-b border-gray-200 text-[11px] font-black text-gray-600 uppercase tracking-wider">
            <th class="py-3 px-3 w-24">Código</th>
            <th class="py-3 px-3">Escola</th>
            <th class="py-3 px-3 w-44">Município</th>
            <th class="py-3 px-3 w-32 text-center">Situação</th>
            <th class="py-3 px-3 w-32 text-center">Total Enviados</th>
            <th class="py-3 px-3 w-36 text-center">Pendente Inspetor</th>
            <th class="py-3 px-3 w-36 text-center">Pendente Taxador</th>
            <th class="py-3 px-3 w-32 text-center">Taxados</th>
          </tr>
        </thead>
        <tbody id="taxReportTbody" class="divide-y divide-gray-100">
          <?php foreach ($schools as $s): ?>
            <?php
              $totalD = (int)$s['totalDocs'];
              $pInsp = (int)$s['pendingInsp'];
              $pTax = (int)$s['pendingTax'];
              $cTax = (int)$s['completedTax'];
              $muni = (string)$s['municipality'];
            ?>
            <tr
              class="hover:bg-gray-50/80 transition <?= $totalD === 0 ? 'bg-rose-50/30' : '' ?>"
              data-code="<?= htmlspecialchars(mb_strtolower((string)$s['code'], 'UTF-8')) ?>"
              data-name="<?= htmlspecialchars(mb_strtolower((string)$s['name'], 'UTF-8')) ?>"
              data-muni="<?= htmlspecialchars(mb_strtolower($muni, 'UTF-8')) ?>"
              data-total="<?= $totalD ?>"
              data-insp="<?= $pInsp ?>"
              data-tax="<?= $pTax ?>"
              data-completed="<?= $cTax ?>"
            >
              <td class="py-2.5 px-3 font-mono font-bold text-gray-600"><?= htmlspecialchars((string)$s['code']) ?></td>
              <td class="py-2.5 px-3 font-bold text-gray-900"><?= htmlspecialchars((string)$s['name']) ?></td>
              <td class="py-2.5 px-3 text-gray-600"><?= htmlspecialchars($muni !== '' ? $muni : '—') ?></td>
              <td class="py-2.5 px-3 text-center">
                <?php if ($totalD === 0): ?>
                  <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-black bg-rose-100 text-rose-800 border border-rose-200">
                    Sem envio
                  </span>
                <?php else: ?>
                  <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-800 border border-emerald-200">
                    Com envio
                  </span>
                <?php endif; ?>
              </td>
              <td class="py-2.5 px-3 text-center font-black <?= $totalD === 0 ? 'text-rose-600' : 'text-gray-900' ?>"><?= $totalD ?></td>
              <td class="py-2.5 px-3 text-center font-black <?= $pInsp > 0 ? 'text-amber-700 bg-amber-50/60' : 'text-gray-400' ?>"><?= $pInsp ?></td>
              <td class="py-2.5 px-3 text-center font-black <?= $pTax > 0 ? 'text-indigo-700 bg-indigo-50/60' : 'text-gray-400' ?>"><?= $pTax ?></td>
              <td class="py-2.5 px-3 text-center font-bold <?= $cTax > 0 ? 'text-emerald-700' : 'text-gray-400' ?>"><?= $cTax ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr class="bg-gray-100 border-t-2 border-gray-300 font-black text-gray-900">
            <td colspan="4" class="py-3 px-3 text-right uppercase tracking-wider text-[11px]">Totais Filtrados:</td>
            <td id="footTotalDocs" class="py-3 px-3 text-center"><?= (int)$summary['totalDocs'] ?></td>
            <td id="footTotalInsp" class="py-3 px-3 text-center text-amber-700"><?= (int)$summary['totalPendingInsp'] ?></td>
            <td id="footTotalTax" class="py-3 px-3 text-center text-indigo-700"><?= (int)$summary['totalPendingTax'] ?></td>
            <td id="footTotalCompleted" class="py-3 px-3 text-center text-emerald-700"><?= (int)$summary['totalCompletedTax'] ?></td>
          </tr>
        </tfoot>
      </table>
    </div>
  </div>

  <!-- Lista Destacada: Escolas que não encaminharam nenhum documento -->
  <div class="bg-white rounded-3xl border border-rose-200 shadow-sm overflow-hidden">
    <div class="px-4 py-3 bg-rose-50 border-b border-rose-200 flex items-center justify-between">
      <div class="flex items-center gap-2 text-rose-800">
        <?= icon('alert-triangle', 16) ?>
        <span class="text-xs font-black uppercase tracking-wider">Escolas que não encaminharam nenhum documento (<?= count($zeroDocSchools) ?>)</span>
      </div>
    </div>
    <?php if (empty($zeroDocSchools)): ?>
      <div class="p-6 text-center text-xs font-bold text-emerald-700">
        Todas as escolas cadastradas encaminharam pelo menos 1 documento.
      </div>
    <?php else: ?>
      <div class="p-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-2.5">
        <?php foreach ($zeroDocSchools as $zs): ?>
          <div class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-rose-50/50 border border-rose-100 text-xs">
            <div class="min-w-0">
              <div class="font-bold text-gray-900 truncate" title="<?= htmlspecialchars((string)$zs['name']) ?>">
                <?= htmlspecialchars((string)$zs['name']) ?>
              </div>
              <div class="text-[11px] text-gray-500">
                Cód: <span class="font-mono font-bold"><?= htmlspecialchars((string)$zs['code']) ?></span>
                <?= $zs['municipality'] !== '' ? ' &bull; ' . htmlspecialchars((string)$zs['municipality']) : '' ?>
              </div>
            </div>
            <span class="shrink-0 px-2 py-0.5 rounded-full text-[10px] font-black bg-rose-100 text-rose-800">0 docs</span>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

</div>

<style>
@media print {
  header, nav, .print\:hidden { display: none !important; }
  body { background: #fff !important; }
}
</style>

<script>
function setReportQuickFilter(statusVal) {
  const sel = document.getElementById('repStatusFilter');
  if (sel) {
    sel.value = statusVal;
    filterTaxReportTable();
  }
}

function filterTaxReportTable() {
  const q = (document.getElementById('repSearchInput')?.value || '').toLowerCase().trim();
  const muni = (document.getElementById('repMuniFilter')?.value || '').toLowerCase().trim();
  const status = document.getElementById('repStatusFilter')?.value || 'all';

  const rows = document.querySelectorAll('#taxReportTbody tr');
  let visibleCount = 0;
  let sumDocs = 0, sumInsp = 0, sumTax = 0, sumCompleted = 0;

  rows.forEach(tr => {
    const code = tr.dataset.code || '';
    const name = tr.dataset.name || '';
    const rowMuni = tr.dataset.muni || '';
    const total = parseInt(tr.dataset.total || '0', 10);
    const insp = parseInt(tr.dataset.insp || '0', 10);
    const tax = parseInt(tr.dataset.tax || '0', 10);
    const completed = parseInt(tr.dataset.completed || '0', 10);

    let matchQ = !q || code.includes(q) || name.includes(q) || rowMuni.includes(q);
    let matchMuni = !muni || rowMuni === muni;
    let matchStatus = true;

    if (status === 'with_docs') matchStatus = total > 0;
    else if (status === 'without_docs') matchStatus = total === 0;
    else if (status === 'pending_insp') matchStatus = insp > 0;
    else if (status === 'pending_tax') matchStatus = tax > 0;

    const show = matchQ && matchMuni && matchStatus;
    tr.style.display = show ? '' : 'none';
    if (show) {
      visibleCount++;
      sumDocs += total;
      sumInsp += insp;
      sumTax += tax;
      sumCompleted += completed;
    }
  });

  const countEl = document.getElementById('repVisibleCount');
  if (countEl) countEl.textContent = visibleCount + ' escola(s)';
  const fDocs = document.getElementById('footTotalDocs');
  const fInsp = document.getElementById('footTotalInsp');
  const fTax = document.getElementById('footTotalTax');
  const fComp = document.getElementById('footTotalCompleted');
  if (fDocs) fDocs.textContent = sumDocs;
  if (fInsp) fInsp.textContent = sumInsp;
  if (fTax) fTax.textContent = sumTax;
  if (fComp) fComp.textContent = sumCompleted;
}

function sortTaxReportTable() {
  const mode = document.getElementById('repSortSelect')?.value || 'name_asc';
  const tbody = document.getElementById('taxReportTbody');
  if (!tbody) return;
  const rows = Array.from(tbody.querySelectorAll('tr'));

  rows.sort((a, b) => {
    if (mode === 'docs_desc') return (parseInt(b.dataset.total, 10) - parseInt(a.dataset.total, 10)) || (a.dataset.name || '').localeCompare(b.dataset.name || '', 'pt-BR');
    if (mode === 'insp_desc') return (parseInt(b.dataset.insp, 10) - parseInt(a.dataset.insp, 10)) || (a.dataset.name || '').localeCompare(b.dataset.name || '', 'pt-BR');
    if (mode === 'tax_desc') return (parseInt(b.dataset.tax, 10) - parseInt(a.dataset.tax, 10)) || (a.dataset.name || '').localeCompare(b.dataset.name || '', 'pt-BR');
    return (a.dataset.name || '').localeCompare(b.dataset.name || '', 'pt-BR');
  });

  rows.forEach(r => tbody.appendChild(r));
}

function exportTaxReportCsv() {
  const rows = Array.from(document.querySelectorAll('#taxReportTbody tr')).filter(tr => tr.style.display !== 'none');
  const lines = ['"Código";"Escola";"Município";"Situação";"Total Enviados";"Pendente Inspetor";"Pendente Taxador";"Taxados"'];
  rows.forEach(tr => {
    const tds = tr.querySelectorAll('td');
    const vals = Array.from(tds).map(td => '"' + (td.innerText || '').trim().replace(/"/g, '""') + '"');
    lines.push(vals.join(';'));
  });
  const csv = '\uFEFF' + lines.join('\r\n');
  const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = 'relatorio_taxacao_escolas.csv';
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
  URL.revokeObjectURL(url);
}
</script>
