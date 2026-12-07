<?php
/**
 * SISAP - Ferramentas Operacionais de Pessoal (PHP)
 * Calculadoras de Prazos, Dias Letivos / Úteis e Período de Férias
 */

require_once __DIR__ . '/../includes/icons.php';
require_once __DIR__ . '/../lib/auth.php';

$currentUser = getAuthenticatedUser();
if (!$currentUser) {
    header('Location: index.php?view=login');
    exit;
}
?>

<div class="max-w-6xl mx-auto p-4 sm:p-8 w-full">

  <div class="flex items-center gap-3 mb-8">
    <a href="index.php?view=home" class="p-2.5 bg-white border border-gray-200 rounded-2xl text-gray-500 hover:text-blue-600 transition shadow-2xs">
      <?= icon('chevron-left', 20) ?>
    </a>
    <div>
      <h1 class="text-2xl sm:text-3xl font-black text-gray-900 tracking-tight flex items-center gap-2.5">
        <?= icon('calculator', 26) ?>
        <span>Ferramentas Operacionais de Pessoal</span>
      </h1>
      <p class="text-xs text-gray-500 font-medium">Calculadoras funcionais para rotinas de recursos humanos e concessão de férias</p>
    </div>
  </div>

  <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-12">
    
    <!-- Calculadora 1: Diferença de Dias (Inclusivo) -->
    <div class="bg-white p-6 rounded-3xl border border-gray-200 shadow-sm flex flex-col h-full">
      <div class="flex items-center gap-3 mb-4">
        <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-bold">
          <?= icon('calendar-days', 20) ?>
        </div>
        <div>
          <h3 class="text-sm font-black text-gray-900">Total de Dias no Período</h3>
          <p class="text-[10px] text-gray-400 font-semibold">Cálculo inclusivo (ambos os dias contam)</p>
        </div>
      </div>

      <div class="space-y-3 flex-1 text-xs">
        <div>
          <label class="block font-bold text-gray-600 uppercase text-[10px] mb-1">Data de Início</label>
          <input type="date" id="c1_start" class="w-full p-2.5 border rounded-xl bg-gray-50 font-bold" onchange="runCalc1()" />
        </div>
        <div>
          <label class="block font-bold text-gray-600 uppercase text-[10px] mb-1">Data de Término</label>
          <input type="date" id="c1_end" class="w-full p-2.5 border rounded-xl bg-gray-50 font-bold" onchange="runCalc1()" />
        </div>

        <div class="mt-4 p-4 bg-blue-50/80 border border-blue-200 rounded-2xl text-center">
          <span class="text-[10px] font-black uppercase tracking-wider text-blue-600 block">Resultado</span>
          <span id="c1_res" class="text-2xl font-black text-blue-900 block mt-1">—</span>
        </div>
      </div>
    </div>

    <!-- Calculadora 2: Data Final por Dias Corridos -->
    <div class="bg-white p-6 rounded-3xl border border-gray-200 shadow-sm flex flex-col h-full">
      <div class="flex items-center gap-3 mb-4">
        <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold">
          <?= icon('clock', 20) ?>
        </div>
        <div>
          <h3 class="text-sm font-black text-gray-900">Data Final (Dias Corridos)</h3>
          <p class="text-[10px] text-gray-400 font-semibold">Calcula o término a partir dos dias</p>
        </div>
      </div>

      <div class="space-y-3 flex-1 text-xs">
        <div>
          <label class="block font-bold text-gray-600 uppercase text-[10px] mb-1">Data de Início</label>
          <input type="date" id="c2_start" class="w-full p-2.5 border rounded-xl bg-gray-50 font-bold" onchange="runCalc2()" />
        </div>
        <div>
          <label class="block font-bold text-gray-600 uppercase text-[10px] mb-1">Quantidade de Dias</label>
          <input type="number" id="c2_days" placeholder="Ex: 30" class="w-full p-2.5 border rounded-xl bg-gray-50 font-bold" oninput="runCalc2()" />
        </div>

        <div class="mt-4 p-4 bg-emerald-50/80 border border-emerald-200 rounded-2xl text-center">
          <span class="text-[10px] font-black uppercase tracking-wider text-emerald-600 block">Data de Término</span>
          <span id="c2_res" class="text-xl font-black text-emerald-900 block mt-1 font-mono">—</span>
        </div>
      </div>
    </div>

    <!-- Calculadora 3: Término de Férias em Dias Úteis -->
    <div class="bg-white p-6 rounded-3xl border border-gray-200 shadow-sm flex flex-col h-full">
      <div class="flex items-center gap-3 mb-4">
        <div class="w-10 h-10 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center font-bold">
          <?= icon('calendar-check', 20) ?>
        </div>
        <div>
          <h3 class="text-sm font-black text-gray-900">Férias em Dias Úteis (25d)</h3>
          <p class="text-[10px] text-gray-400 font-semibold">Considera finais de semana e feriados</p>
        </div>
      </div>

      <div class="space-y-3 flex-1 text-xs">
        <div>
          <label class="block font-bold text-gray-600 uppercase text-[10px] mb-1">Data Início do Fruição</label>
          <input type="date" id="c3_start" class="w-full p-2.5 border rounded-xl bg-gray-50 font-bold" onchange="runCalc3()" />
        </div>
        <div>
          <label class="block font-bold text-gray-600 uppercase text-[10px] mb-1">Dias Úteis</label>
          <select id="c3_days" class="w-full p-2.5 border rounded-xl bg-gray-50 font-bold" onchange="runCalc3()">
            <option value="25">25 dias úteis (Padrão Minas Gerais)</option>
            <option value="15">15 dias úteis</option>
            <option value="10">10 dias úteis</option>
          </select>
        </div>

        <div class="mt-4 p-4 bg-purple-50/80 border border-purple-200 rounded-2xl text-center">
          <span class="text-[10px] font-black uppercase tracking-wider text-purple-600 block">Término Efetivo</span>
          <span id="c3_res" class="text-xl font-black text-purple-900 block mt-1 font-mono">—</span>
        </div>
      </div>
    </div>

  </div>

</div>

<script>
function runCalc1() {
  const s = document.getElementById('c1_start').value;
  const e = document.getElementById('c1_end').value;
  if (!s || !e) return;
  const d1 = new Date(s + 'T12:00:00');
  const d2 = new Date(e + 'T12:00:00');
  const diffTime = d2.getTime() - d1.getTime();
  const diffDays = Math.round(diffTime / (1000 * 3600 * 24)) + 1;
  document.getElementById('c1_res').innerText = diffDays > 0 ? (diffDays + ' dias') : 'Data final anterior à inicial';
}

function runCalc2() {
  const s = document.getElementById('c2_start').value;
  const d = parseInt(document.getElementById('c2_days').value);
  if (!s || isNaN(d) || d <= 0) return;
  const dt = new Date(s + 'T12:00:00');
  dt.setDate(dt.getDate() + d - 1);
  document.getElementById('c2_res').innerText = dt.toLocaleDateString('pt-BR');
}

function runCalc3() {
  const s = document.getElementById('c3_start').value;
  const daysTarget = parseInt(document.getElementById('c3_days').value) || 25;
  if (!s) return;

  const feriadosFixos = ['01-01', '04-21', '05-01', '09-07', '10-12', '11-02', '11-15', '11-20', '12-25'];
  let curr = new Date(s + 'T12:00:00');
  let uteis = 0;

  while (uteis < daysTarget) {
    const dayOfWeek = curr.getDay(); // 0 = Domingo, 6 = Sábado
    const mm = String(curr.getMonth() + 1).padStart(2, '0');
    const dd = String(curr.getDate()).padStart(2, '0');
    const mmdd = `${mm}-${dd}`;

    const isFimDeSemana = (dayOfWeek === 0 || dayOfWeek === 6);
    const isFeriado = feriadosFixos.includes(mmdd);

    if (!isFimDeSemana && !isFeriado) {
      uteis++;
      if (uteis === daysTarget) break;
    }
    curr.setDate(curr.getDate() + 1);
  }

  document.getElementById('c3_res').innerText = curr.toLocaleDateString('pt-BR');
}
</script>
