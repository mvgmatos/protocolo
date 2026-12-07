<?php
/**
 * Tab 8: Relatório Consolidado de Taxação (100% fiel ao layout original)
 */
$distinctMonths = getDistinctGuideMonths();
$selectedConsMonth = $_GET['cons_month'] ?? ($distinctMonths[0] ?? '10/2026');

// Lista todas as guias
$allGuides = listDocuments('guides');
$guidesBySchool = [];
foreach ($allGuides as $g) {
    $sc = strval($g['schoolCode'] ?? ($g['school']['code'] ?? ''));
    if ($selectedConsMonth === 'all' || ($g['monthRef'] ?? '') === $selectedConsMonth) {
        $guidesBySchool[$sc][] = $g;
    }
}

// Exclui escola de testes (ESCOLA TESTE 1) dos relatórios
$consolidadoSchools = array_values(array_filter($schools, fn($s) => !isTestSchool($s)));

// Lista de municípios
$municipalities = [];
foreach ($consolidadoSchools as $s) {
    $m = trim($s['municipality'] ?? '');
    if ($m && !in_array($m, $municipalities)) $municipalities[] = $m;
}
sort($municipalities);

// Taxadores
$taxadoresList = array_values(array_filter($users, fn($u) => ($u['role'] ?? '') === 'Taxador'));
?>
<div class="p-6 md:p-8 space-y-6 font-sans print:p-0 print:space-y-4">
  <!-- Top Header -->
  <div class="bg-white p-6 rounded-2xl border border-gray-150 shadow-xs flex flex-col gap-6 print:hidden">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
      <div>
        <h3 class="text-lg font-bold text-gray-900 flex items-center gap-2">
          <span class="text-blue-500"><?= icon('bar-chart-2', 20) ?></span>
          <span>Relatório Consolidado de Taxação</span>
        </h3>
        <p class="text-xs text-gray-500 font-medium mt-0.5">Quantitativos, situações e estatísticas por unidade escolar.</p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <button 
          type="button"
          onclick="exportConsolidadoCSV()"
          class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold shadow-xs text-xs transition flex items-center gap-1.5 cursor-pointer"
        >
          <?= icon('file-down', 14) ?>
          <span>Exportar CSV</span>
        </button>
        <button 
          type="button"
          onclick="exportConsolidadoHTML()"
          class="px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl font-bold shadow-xs text-xs transition flex items-center gap-1.5 cursor-pointer"
        >
          <?= icon('file-text', 14) ?>
          <span>Exportar HTML</span>
        </button>
        <button 
          type="button"
          onclick="window.print()"
          class="px-3.5 py-2 bg-gray-700 hover:bg-gray-800 text-white rounded-xl font-bold shadow-xs text-xs transition flex items-center gap-1.5 cursor-pointer"
        >
          <?= icon('printer', 14) ?>
          <span>Imprimir Geral</span>
        </button>
      </div>
    </div>

    <!-- Barra de Filtros -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 pt-4 border-t border-gray-100 text-xs">
      <div>
        <label class="block text-[10px] uppercase font-bold text-gray-400 mb-1">Mês de Referência</label>
        <select 
          id="consMonthFilter"
          class="w-full p-2 bg-gray-50 border border-gray-200 rounded-lg text-gray-800 font-bold outline-none cursor-pointer"
          onchange="changeConsMonth(this.value)"
        >
          <option value="all" <?= $selectedConsMonth === 'all' ? 'selected' : '' ?>>Todos os Meses</option>
          <?php foreach ($distinctMonths as $m): ?>
            <option value="<?= htmlspecialchars($m) ?>" <?= $m === $selectedConsMonth ? 'selected' : '' ?>>
              <?= htmlspecialchars($m) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="block text-[10px] uppercase font-bold text-gray-400 mb-1">Buscar Escola</label>
        <div class="relative">
          <span class="absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none"><?= icon('search', 13) ?></span>
          <input 
            type="text" 
            id="consSearchSchool"
            placeholder="Nome ou código..."
            class="w-full p-2 pl-8 bg-gray-50 border border-gray-200 rounded-lg text-gray-800 outline-none"
            oninput="filterConsolidadoTable()"
          />
        </div>
      </div>

      <div>
        <label class="block text-[10px] uppercase font-bold text-gray-400 mb-1">Município</label>
        <select 
          id="consMuniFilter"
          class="w-full p-2 bg-gray-50 border border-gray-200 rounded-lg text-gray-800 font-medium outline-none cursor-pointer"
          onchange="filterConsolidadoTable()"
        >
          <option value="">Todos os Municípios</option>
          <?php foreach ($municipalities as $mu): ?>
            <option value="<?= htmlspecialchars($mu) ?>"><?= htmlspecialchars($mu) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="block text-[10px] uppercase font-bold text-gray-400 mb-1">Taxador Atribuído</label>
        <select 
          id="consTaxFilter"
          class="w-full p-2 bg-gray-50 border border-gray-200 rounded-lg text-gray-800 font-medium outline-none cursor-pointer"
          onchange="filterConsolidadoTable()"
        >
          <option value="">Todos os Taxadores</option>
          <?php foreach ($taxadoresList as $tx): ?>
            <option value="<?= htmlspecialchars(mb_strtolower($tx['name'])) ?>"><?= htmlspecialchars($tx['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="block text-[10px] uppercase font-bold text-gray-400 mb-1">Status Geral</label>
        <select 
          id="consStatusFilter"
          class="w-full p-2 bg-gray-50 border border-gray-200 rounded-lg text-gray-800 font-medium outline-none cursor-pointer"
          onchange="filterConsolidadoTable()"
        >
          <option value="">Todos os Status</option>
          <option value="pending">Com Pendências</option>
          <option value="completed">Totalmente Concluídas</option>
        </select>
      </div>
    </div>
  </div>

  <!-- Tabela Consolidada -->
  <div class="bg-white rounded-2xl border border-gray-150 shadow-xs overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-left text-xs border-collapse" id="consolidadoTable">
        <thead class="bg-gray-50/80 border-b border-gray-200 text-gray-500 font-bold uppercase text-[10px]">
          <tr>
            <th class="py-3 px-4">Escola / Município</th>
            <th class="py-3 px-3">Taxador Atribuído</th>
            <th class="py-3 px-3">Diretor(a)</th>
            <th class="py-3 px-2 text-center">Total Lançamentos</th>
            <th class="py-3 px-2 text-center">Pendentes</th>
            <th class="py-3 px-2 text-center">Taxados</th>
            <th class="py-3 px-3 text-center">Assinatura Diretor</th>
            <th class="py-3 px-3 text-right print:hidden">Ação</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100" id="consolidadoTbody">
          <?php foreach ($consolidadoSchools as $sch): 
            $sCode = strval($sch['code']);
            $sName = $sch['name'];
            $sMuni = $sch['municipality'];

            $sGuides = $guidesBySchool[$sCode] ?? [];
            $totalRecs = 0;
            $pendingRecs = 0;
            $taxadosRecs = 0;
            $hasUnsigned = false;

            foreach ($sGuides as $g) {
                $recs = $g['records'] ?? [];
                if (empty($recs) && !empty($g['id'])) {
                    $recs = getGuideRecords($g['id']);
                }
                $rC = count($recs);
                $totalRecs += $rC;
                if ($rC > 0 && empty($g['signature'])) {
                    $hasUnsigned = true;
                }
                foreach ($recs as $r) {
                    $st = $r['status'] ?? '';
                    if (empty($st) || $st === 'Pendente - Corrigir e Reenviar' || $st === 'Não Trabalhado - Reenviar') {
                        $pendingRecs++;
                    } else {
                        $taxadosRecs++;
                    }
                }
            }

            // Taxadores
            $txNames = [];
            foreach ($sch['assignedTaxadores'] ?? [] as $tx) {
                $txNames[] = $tx['name'];
            }
            $txStr = implode(', ', $txNames);

            $statusCategory = ($totalRecs > 0 && $pendingRecs === 0) ? 'completed' : ($pendingRecs > 0 ? 'pending' : '');
          ?>
          <tr 
            class="hover:bg-blue-50/20 transition-colors cons-row"
            data-search="<?= htmlspecialchars(mb_strtolower($sName . ' ' . $sCode)) ?>"
            data-muni="<?= htmlspecialchars($sMuni) ?>"
            data-taxador="<?= htmlspecialchars(mb_strtolower($txStr)) ?>"
            data-status="<?= $statusCategory ?>"
          >
            <td class="py-2.5 px-4">
              <p class="font-bold text-gray-900 leading-tight"><?= htmlspecialchars($sName) ?></p>
              <p class="text-[10px] text-gray-400 font-mono mt-0.5"><?= htmlspecialchars($sMuni) ?> &bull; CÓD: <?= htmlspecialchars($sCode) ?></p>
            </td>
            <td class="py-2.5 px-3">
              <span class="text-xs font-medium text-gray-700"><?= $txStr ?: '<em class="text-gray-400">Nenhum</em>' ?></span>
            </td>
            <td class="py-2.5 px-3">
              <span class="text-xs font-medium text-gray-700"><?= htmlspecialchars($sch['directorName'] ?: 'Não atribuído') ?></span>
            </td>
            <td class="py-2.5 px-2 text-center font-bold text-gray-900"><?= $totalRecs ?></td>
            <td class="py-2.5 px-2 text-center font-bold <?= $pendingRecs > 0 ? 'text-amber-600' : 'text-gray-400' ?>"><?= $pendingRecs ?></td>
            <td class="py-2.5 px-2 text-center font-bold text-emerald-600"><?= $taxadosRecs ?></td>
            <td class="py-2.5 px-3 text-center">
              <?php if ($totalRecs > 0): ?>
                <?php if ($hasUnsigned): ?>
                  <span class="text-[10px] font-bold text-amber-700 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded-full">
                    Pendente
                  </span>
                <?php else: ?>
                  <span class="text-[10px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-full">
                    Assinada
                  </span>
                <?php endif; ?>
              <?php else: ?>
                <span class="text-[10px] text-gray-400">Sem guias</span>
              <?php endif; ?>
            </td>
            <td class="py-2.5 px-3 text-right print:hidden">
              <a 
                href="index.php?view=school&code=<?= urlencode($sCode) ?>&month=<?= urlencode($selectedConsMonth === 'all' ? '10/2026' : $selectedConsMonth) ?>"
                class="px-2.5 py-1 bg-blue-50 text-blue-600 hover:bg-blue-600 hover:text-white rounded-lg font-bold text-[11px] transition inline-flex items-center gap-1"
              >
                <span>Acessar</span>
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

<script>
function changeConsMonth(m) {
  const url = new URL(window.location.href);
  url.searchParams.set('cons_month', m);
  window.location.href = url.toString();
}

function filterConsolidadoTable() {
  const q = (document.getElementById('consSearchSchool').value || '').toLowerCase().trim();
  const muni = document.getElementById('consMuniFilter').value;
  const tax = (document.getElementById('consTaxFilter').value || '').toLowerCase().trim();
  const st = document.getElementById('consStatusFilter').value;

  const rows = document.querySelectorAll('#consolidadoTbody .cons-row');
  rows.forEach(r => {
    const sSearch = r.getAttribute('data-search') || '';
    const sMuni = r.getAttribute('data-muni') || '';
    const sTax = r.getAttribute('data-taxador') || '';
    const sSt = r.getAttribute('data-status') || '';

    const matchSearch = !q || sSearch.includes(q);
    const matchMuni = !muni || sMuni === muni;
    const matchTax = !tax || sTax.includes(tax);
    const matchSt = !st || sSt === st;

    r.style.display = (matchSearch && matchMuni && matchTax && matchSt) ? '' : 'none';
  });
}

function exportConsolidadoCSV() {
  let csv = "Escola;Codigo;Municipio;Taxador;Diretor;TotalLancamentos;Pendentes;Taxados;StatusAssinatura\n";
  const rows = document.querySelectorAll('#consolidadoTbody tr');
  rows.forEach(r => {
    if (r.style.display !== 'none') {
      const cols = r.querySelectorAll('td');
      if (cols.length >= 7) {
        const textParts = cols[0].innerText.split('\n');
        const name = textParts[0] || '';
        const code = (textParts[1] || '').replace(/.*CÓD:\s*/, '');
        const muni = cols[0].getAttribute('data-muni') || '';
        const taxador = cols[1].innerText.trim();
        const diretor = cols[2].innerText.trim();
        const total = cols[3].innerText.trim();
        const pendentes = cols[4].innerText.trim();
        const taxados = cols[5].innerText.trim();
        const assinatura = cols[6].innerText.trim();
        csv += `"${name}";"${code}";"${muni}";"${taxador}";"${diretor}";${total};${pendentes};${taxados};"${assinatura}"\n`;
      }
    }
  });

  const blob = new Blob(["\uFEFF" + csv], { type: 'text/csv;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = `relatorio_consolidado_${new Date().toISOString().slice(0, 10)}.csv`;
  a.click();
}

function exportConsolidadoHTML() {
  window.print();
}
</script>
