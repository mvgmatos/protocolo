<?php
/**
 * Portal Integrado SISAP Digital - Página Inicial (PHP)
 */
require_once __DIR__ . '/../includes/icons.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

$currentUser = getAuthenticatedUser();
$showPinnedNoticesModal = !empty($_SESSION['sisap_show_pinned_notices']);
if ($showPinnedNoticesModal) {
    unset($_SESSION['sisap_show_pinned_notices']);
}

$pinnedNotices = [];
if ($showPinnedNoticesModal && $currentUser) {
    foreach (listDocuments('notices') as $doc) {
        $d = $doc['data'] ?? [];
        if (!empty($d['pinOnLogin'])) {
            $d['id'] = $doc['id'];
            $pinnedNotices[] = $d;
        }
    }
    usort($pinnedNotices, static function ($a, $b) {
        return strcmp($b['createdAt'] ?? '', $a['createdAt'] ?? '');
    });
}
?>
<div class="min-h-[calc(100vh-80px)] bg-[#F8F9FA] text-[#1A1A1A]">
  
  <!-- Banner Superior de Identificação Institucional -->
  <div class="bg-blue-600 text-white shadow-md">
    <div class="max-w-7xl mx-auto px-6 py-6 flex items-center justify-between">
      
      <div class="flex items-center gap-4">
        <div class="w-16 h-16 bg-white p-1 rounded-2xl shadow-lg border border-white/20 flex items-center justify-center shrink-0">
          <img src="brasao_mg.jpg" alt="Brasão MG" class="w-full h-full object-contain" />
        </div>
        <div>
          <h1 class="text-xl font-black uppercase tracking-tight leading-tight">Estado de Minas Gerais</h1>
          <h2 class="text-sm font-bold opacity-90">Secretaria de Estado de Educação</h2>
          <h3 class="text-xs font-semibold opacity-75 tracking-wider uppercase">SRE Januária &bull; Portal Integrado de Pessoal</h3>
        </div>
      </div>

    </div>
  </div>

  <!-- Conteúdo Principal do Portal -->
  <div class="max-w-7xl mx-auto px-6 py-12 md:py-16">
    
    <div class="text-center md:text-left mb-12">
      <h2 class="text-3xl md:text-4xl font-black text-gray-900 tracking-tight leading-tight mb-3">
        Portal Integrado SISAP Digital
      </h2>
      <p class="text-gray-500 font-medium max-w-2xl leading-relaxed text-sm">
        Bem-vindo ao espaço integrado para execução da folha de pagamento no âmbito da SRE Januária. Escolha abaixo o módulo que deseja acessar para prosseguir:
      </p>
    </div>

    <!-- Grid de Módulos Oficiais -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8 mb-16">

      <?php if (($currentUser['role'] ?? '') !== 'Apoio SISAP'): ?>
      <!-- Módulo 1: Guia de Ocorrência Digital -->
      <div class="bg-white rounded-3xl border border-blue-100 shadow-sm hover:shadow-xl hover:-translate-y-1.5 transition-all duration-300 flex flex-col h-full overflow-hidden group">
        <div class="p-8 flex-1">
          <div class="flex items-start justify-between mb-6">
            <div class="w-14 h-14 bg-blue-50 text-blue-600 rounded-2xl flex items-center justify-center group-hover:scale-105 transition-transform">
              <?= icon('file-text', 28) ?>
            </div>
            <span class="text-[10px] font-black uppercase tracking-wider bg-emerald-50 text-emerald-700 px-3 py-1 rounded-full border border-emerald-200">
              Ativo e Homologado
            </span>
          </div>

          <h3 class="text-2xl font-bold text-gray-900 mb-3">Guia de Ocorrência Digital</h3>
          <p class="text-gray-500 text-sm leading-relaxed mb-6">
            Emissão e edição de guias de ocorrência pelas escolas da regional, com assinatura digital do diretor escolar, conferência, análise e validação pelo taxador.
          </p>

          <div class="space-y-3 pt-4 border-t border-gray-150">
            <div class="flex items-center gap-2.5 text-xs text-gray-600 font-medium">
              <div class="w-1.5 h-1.5 rounded-full bg-blue-600"></div>
              <span>Gerenciamento completo por escola cadastrada</span>
            </div>
            <div class="flex items-center gap-2.5 text-xs text-gray-600 font-medium">
              <div class="w-1.5 h-1.5 rounded-full bg-blue-600"></div>
              <span>Assinatura Digital com QR Code de Autenticidade</span>
            </div>
            <div class="flex items-center gap-2.5 text-xs text-gray-600 font-medium">
              <div class="w-1.5 h-1.5 rounded-full bg-blue-600"></div>
              <span>Análise e taxação em tempo real pela SRE</span>
            </div>
          </div>
        </div>

        <div class="p-6 bg-gray-50 border-t border-gray-100">
          <a href="index.php?view=schools" class="w-full py-3.5 px-5 bg-blue-600 text-white font-bold rounded-2xl hover:bg-blue-700 active:scale-[0.98] transition-all flex items-center justify-center gap-2 shadow-md shadow-blue-100 text-sm">
            <span>Acessar Painel de Escolas</span>
            <?= icon('arrow-right', 16) ?>
          </a>
        </div>
      </div>
      <?php endif; ?>

      <!-- Módulo 2: App Taxação -->
      <div class="bg-white rounded-3xl border border-rose-100 shadow-sm hover:shadow-xl hover:-translate-y-1.5 transition-all duration-300 flex flex-col h-full overflow-hidden relative group">
        <div class="absolute top-0 left-0 right-0 h-1.5 bg-rose-600"></div>
        <div class="p-8 flex-1">
          <div class="flex items-start justify-between mb-6">
            <div class="w-14 h-14 bg-rose-50 text-rose-600 rounded-2xl flex items-center justify-center group-hover:scale-105 transition-transform">
              <?= icon('currency-real', 28) ?>
            </div>
            <span class="text-[10px] font-black uppercase tracking-wider bg-rose-50 text-rose-700 px-3 py-1 rounded-full border border-rose-200">
              <?= $currentUser['role'] === 'Administrador' ? '🔒 Administrativo' : ($currentUser['role'] === 'Taxador' ? '📋 Taxação & Análise' : ($currentUser['role'] === 'Inspetor' ? '🔍 Inspeção & Validação' : '🏫 Envio de Documentos')) ?>
            </span>
          </div>

          <h3 class="text-2xl font-bold text-gray-900 mb-3">App Taxação</h3>
          <p class="text-gray-500 text-sm leading-relaxed mb-6">
            Envio, acompanhamento e análise de documentos digitais com armazenamento direto e controle de inspeção e taxação da SRE Januária.
          </p>

          <div class="space-y-3 pt-4 border-t border-gray-150">
            <div class="flex items-center gap-2.5 text-xs text-gray-600 font-medium">
              <div class="w-1.5 h-1.5 rounded-full bg-rose-600"></div>
              <span>Upload e armazenamento seguro de PDFs</span>
            </div>
            <div class="flex items-center gap-2.5 text-xs text-gray-600 font-medium">
              <div class="w-1.5 h-1.5 rounded-full bg-rose-600"></div>
              <span>Carimbo digital com posicionamento interativo</span>
            </div>
            <div class="flex items-center gap-2.5 text-xs text-gray-600 font-medium">
              <div class="w-1.5 h-1.5 rounded-full bg-rose-600"></div>
              <span>Comentários com menções e notificações</span>
            </div>
          </div>
        </div>

        <div class="p-6 bg-gray-50 border-t border-gray-100">
          <a href="index.php?view=taxacao" class="w-full py-3.5 px-5 bg-rose-600 hover:bg-rose-700 text-white font-bold rounded-2xl active:scale-[0.98] transition-all flex items-center justify-center gap-2 shadow-md shadow-rose-100 text-sm">
            <?= icon('currency-real', 18) ?>
            <span>Acessar App Taxação</span>
            <?= icon('arrow-right', 16) ?>
          </a>
        </div>
      </div>

      <?php if (($currentUser['role'] ?? '') !== 'Apoio SISAP'): ?>
      <!-- Módulo 3: Escala de Férias Regulamentares -->
      <div class="bg-white rounded-3xl border border-emerald-100 shadow-sm hover:shadow-xl hover:-translate-y-1.5 transition-all duration-300 flex flex-col h-full overflow-hidden relative group">
        <div class="absolute top-0 left-0 right-0 h-1.5 bg-emerald-500"></div>
        <div class="p-8 flex-1">
          <div class="flex items-start justify-between mb-6">
            <div class="w-14 h-14 bg-emerald-50 text-emerald-600 rounded-2xl flex items-center justify-center group-hover:scale-105 transition-transform">
              <?= icon('calendar-days', 28) ?>
            </div>
            <span class="text-[10px] font-black uppercase tracking-wider bg-emerald-50 text-emerald-700 px-3 py-1 rounded-full border border-emerald-200">
              Escala Anual
            </span>
          </div>

          <h3 class="text-2xl font-bold text-gray-900 mb-3">Escala de Férias</h3>
          <p class="text-gray-500 text-sm leading-relaxed mb-6">
            Programação e controle das férias regulamentares dos servidores escolares, com parcelamento, ordenação e exportação oficial.
          </p>

          <div class="space-y-3 pt-4 border-t border-gray-150">
            <div class="flex items-center gap-2.5 text-xs text-gray-600 font-medium">
              <div class="w-1.5 h-1.5 rounded-full bg-emerald-600"></div>
              <span>Divisão em 1º e 2º períodos de fruição</span>
            </div>
            <div class="flex items-center gap-2.5 text-xs text-gray-600 font-medium">
              <div class="w-1.5 h-1.5 rounded-full bg-emerald-600"></div>
              <span>Reordenação manual por prioridade</span>
            </div>
            <div class="flex items-center gap-2.5 text-xs text-gray-600 font-medium">
              <div class="w-1.5 h-1.5 rounded-full bg-emerald-600"></div>
              <span>Importação direta de arquivo e impressão</span>
            </div>
          </div>
        </div>

        <div class="p-6 bg-gray-50 border-t border-gray-100">
          <a href="index.php?view=escala_ferias" class="w-full py-3.5 px-5 bg-emerald-600 text-white font-bold rounded-2xl hover:bg-emerald-700 active:scale-[0.98] transition-all flex items-center justify-center gap-2 shadow-md shadow-emerald-100 text-sm">
            <span>Acessar Escala de Férias</span>
            <?= icon('arrow-right', 16) ?>
          </a>
        </div>
      </div>
      <?php endif; ?>

      <!-- Módulo 4: SisRel - Relatórios & Planilhas -->
      <div class="bg-white rounded-3xl border border-indigo-100 shadow-sm hover:shadow-xl hover:-translate-y-1.5 transition-all duration-300 flex flex-col h-full overflow-hidden relative group">
        <div class="absolute top-0 left-0 right-0 h-1.5 bg-indigo-600"></div>
        <div class="p-8 flex-1">
          <div class="flex items-start justify-between mb-6">
            <div class="w-14 h-14 bg-indigo-50 text-indigo-600 rounded-2xl flex items-center justify-center group-hover:scale-105 transition-transform">
              <?= icon('file-spreadsheet', 28) ?>
            </div>
            <span class="text-[10px] font-black uppercase tracking-wider bg-indigo-50 text-indigo-700 px-3 py-1 rounded-full border border-indigo-200">
              Relatórios & Planilhas
            </span>
          </div>

          <h3 class="text-2xl font-bold text-gray-900 mb-3">SisRel</h3>
          <p class="text-gray-500 text-sm leading-relaxed mb-6">
            Sistema integrado de análise e gestão de relatórios, acompanhamento de planilhas e divisão de registros entre os taxadores da regional.
          </p>

          <div class="space-y-3 pt-4 border-t border-gray-150">
            <div class="flex items-center gap-2.5 text-xs text-gray-600 font-medium">
              <div class="w-1.5 h-1.5 rounded-full bg-indigo-600"></div>
              <span>Divisão igualitária e manual entre taxadores</span>
            </div>
            <div class="flex items-center gap-2.5 text-xs text-gray-600 font-medium">
              <div class="w-1.5 h-1.5 rounded-full bg-indigo-600"></div>
              <span>Edição interativa de células em grade</span>
            </div>
            <div class="flex items-center gap-2.5 text-xs text-gray-600 font-medium">
              <div class="w-1.5 h-1.5 rounded-full bg-indigo-600"></div>
              <span>Exportação oficial para Excel (.xlsx) e impressão</span>
            </div>
          </div>
        </div>

        <div class="p-6 bg-gray-50 border-t border-gray-100">
          <a href="SisRel/" class="w-full py-3.5 px-5 bg-indigo-600 text-white font-bold rounded-2xl hover:bg-indigo-700 active:scale-[0.98] transition-all flex items-center justify-center gap-2 shadow-md shadow-indigo-100 text-sm">
            <span>Acessar SisRel</span>
            <?= icon('arrow-right', 16) ?>
          </a>
        </div>
      </div>

      <!-- Módulo 5: Ferramentas Operacionais -->
      <div class="bg-white rounded-3xl border border-purple-100 shadow-sm hover:shadow-xl hover:-translate-y-1.5 transition-all duration-300 flex flex-col h-full overflow-hidden relative group">
        <div class="absolute top-0 left-0 right-0 h-1.5 bg-purple-500"></div>
        <div class="p-8 flex-1">
          <div class="flex items-start justify-between mb-6">
            <div class="w-14 h-14 bg-purple-50 text-purple-600 rounded-2xl flex items-center justify-center group-hover:scale-105 transition-transform">
              <?= icon('calculator', 28) ?>
            </div>
            <span class="text-[10px] font-black uppercase tracking-wider bg-purple-50 text-purple-700 px-3 py-1 rounded-full border border-purple-200">
              Operacional
            </span>
          </div>

          <h3 class="text-2xl font-bold text-gray-900 mb-3">Ferramentas Operacionais</h3>
          <p class="text-gray-500 text-sm leading-relaxed mb-6">
            Calculadoras de prazos de afastamentos, contagem de dias corridos e úteis, além de consulta rápida a feriados.
          </p>

          <div class="space-y-3 pt-4 border-t border-gray-150">
            <div class="flex items-center gap-2.5 text-xs text-gray-600 font-medium">
              <div class="w-1.5 h-1.5 rounded-full bg-purple-500"></div>
              <span>Diferença de dias inclusivo</span>
            </div>
            <div class="flex items-center gap-2.5 text-xs text-gray-600 font-medium">
              <div class="w-1.5 h-1.5 rounded-full bg-purple-500"></div>
              <span>Projeção de data término de licença</span>
            </div>
            <div class="flex items-center gap-2.5 text-xs text-gray-600 font-medium">
              <div class="w-1.5 h-1.5 rounded-full bg-purple-500"></div>
              <span>Contagem em dias úteis regulamentares</span>
            </div>
          </div>
        </div>

        <div class="p-6 bg-gray-50 border-t border-gray-100">
          <a href="index.php?view=ferramentas" class="w-full py-3.5 px-5 bg-purple-600 text-white font-bold rounded-2xl hover:bg-purple-700 active:scale-[0.98] transition-all flex items-center justify-center gap-2 shadow-md shadow-purple-100 text-sm">
            <span>Acessar Ferramentas</span>
            <?= icon('arrow-right', 16) ?>
          </a>
        </div>
      </div>

      <!-- Módulo 6: Manual da Guia -->
      <div class="bg-white rounded-3xl border border-blue-100 shadow-sm hover:shadow-xl hover:-translate-y-1.5 transition-all duration-300 flex flex-col h-full overflow-hidden relative group">
        <div class="absolute top-0 left-0 right-0 h-1.5 bg-blue-500"></div>
        <div class="p-8 flex-1">
          <div class="flex items-start justify-between mb-6">
            <div class="w-14 h-14 bg-blue-50 text-blue-600 rounded-2xl flex items-center justify-center group-hover:scale-105 transition-transform">
              <?= icon('book-open', 28) ?>
            </div>
            <span class="text-[10px] font-black uppercase tracking-wider bg-blue-50 text-blue-700 px-3 py-1 rounded-full border border-blue-200">
              Documentação
            </span>
          </div>

          <h3 class="text-2xl font-bold text-gray-900 mb-3">Manual de Instruções</h3>
          <p class="text-gray-500 text-sm leading-relaxed mb-6">
            Consulte a documentação oficial da SRE Januária com instruções de preenchimento, legislação e perguntas frequentes.
          </p>

          <div class="space-y-3 pt-4 border-t border-gray-150">
            <div class="flex items-center gap-2.5 text-xs text-gray-600 font-medium">
              <div class="w-1.5 h-1.5 rounded-full bg-blue-500"></div>
              <span>Tabela de códigos de afastamento</span>
            </div>
            <div class="flex items-center gap-2.5 text-xs text-gray-600 font-medium">
              <div class="w-1.5 h-1.5 rounded-full bg-blue-500"></div>
              <span>Regras para cada tipo de guia</span>
            </div>
            <div class="flex items-center gap-2.5 text-xs text-gray-600 font-medium">
              <div class="w-1.5 h-1.5 rounded-full bg-blue-500"></div>
              <span>Visualização e impressão direta</span>
            </div>
          </div>
        </div>

        <div class="p-6 bg-gray-50 border-t border-gray-100">
          <button type="button" onclick="openManualModal()" class="w-full py-3.5 px-5 bg-slate-900 text-white font-bold rounded-2xl hover:bg-black active:scale-[0.98] transition-all flex items-center justify-center gap-2 shadow-md text-sm cursor-pointer">
            <span>Abrir Manual Completo</span>
            <?= icon('book-open', 16) ?>
          </button>
        </div>
      </div>

    </div>

    <!-- Rodapé Informativo Institucional -->
    <div class="text-center text-xs text-gray-400 border-t border-gray-200 pt-8">
      <p class="uppercase font-bold tracking-widest text-[10px] mb-1">SISAP DIGITAL &mdash; DIRETORIA DE PESSOAL (DIPE)</p>
      <p class="font-semibold text-gray-500">Superintendência Regional de Ensino de Januária &bull; Secretaria de Estado de Educação de Minas Gerais</p>
    </div>

  </div>
</div>

<?php if (!empty($pinnedNotices)): ?>
<!-- Modal: Avisos Importantes Fixados ao Iniciar -->
<div id="modalPinnedNotices" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
  <div class="bg-white rounded-3xl max-w-2xl w-full shadow-2xl border border-amber-200 overflow-hidden flex flex-col max-h-[88vh]">
    <div class="p-5 border-b border-amber-200 bg-amber-50 flex items-center justify-between gap-3 shrink-0">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-2xl bg-amber-500 text-white flex items-center justify-center shadow-xs shrink-0">
          <?= icon('megaphone', 20) ?>
        </div>
        <div>
          <h3 class="text-base font-black text-gray-900">Avisos Importantes &bull; SRE Januária</h3>
          <p class="text-[11px] font-semibold text-amber-800">
            <?= count($pinnedNotices) === 1 ? 'Comunicado fixado pela Administração' : count($pinnedNotices) . ' comunicados fixados pela Administração' ?>
          </p>
        </div>
      </div>
      <button type="button" onclick="closePinnedNoticesModal()" class="text-gray-400 hover:text-gray-700 p-2 rounded-xl hover:bg-amber-100 transition cursor-pointer" title="Fechar">✕</button>
    </div>

    <div class="p-5 overflow-y-auto space-y-3 bg-gray-50/50">
      <?php foreach ($pinnedNotices as $pn):
        $pCat = $pn['category'] ?? ($pn['prioridade'] ?? 'Normal');
        $pBadge = 'bg-blue-50 text-blue-700 border-blue-200';
        if ($pCat === 'Urgente' || $pCat === 'Prazo') $pBadge = 'bg-rose-50 text-rose-700 border-rose-200';
        elseif ($pCat === 'Informativo' || $pCat === 'Geral') $pBadge = 'bg-gray-100 text-gray-700 border-gray-200';
        $pTitle = $pn['title'] ?? ($pn['titulo'] ?? 'Comunicado');
        $pBody = $pn['description'] ?? ($pn['conteudo'] ?? '');
        $pAuthor = $pn['authorName'] ?? ($pn['autor'] ?? 'Administração SRE');
        $pDate = $pn['createdAt'] ?? '';
      ?>
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-2xs">
          <div class="flex items-center justify-between gap-3 mb-2">
            <span class="text-[10px] font-black uppercase px-2.5 py-0.5 rounded-full border <?= $pBadge ?>">
              <?= htmlspecialchars($pCat) ?>
            </span>
            <span class="text-[10px] text-gray-400 font-bold"><?= htmlspecialchars($pDate) ?></span>
          </div>
          <h4 class="text-sm font-black text-gray-900 mb-1.5"><?= htmlspecialchars($pTitle) ?></h4>
          <p class="text-xs text-gray-700 leading-relaxed whitespace-pre-wrap"><?= htmlspecialchars($pBody) ?></p>
          <div class="mt-3 pt-2 border-t border-gray-100 text-[10px] text-gray-400 font-bold">
            Publicado por: <strong class="text-gray-700"><?= htmlspecialchars($pAuthor) ?></strong>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="p-4 border-t border-gray-200 bg-white flex flex-wrap items-center justify-end gap-2 shrink-0">
      <a href="index.php?view=avisos" class="px-4 py-2 bg-amber-100 hover:bg-amber-200 text-amber-900 rounded-xl text-xs font-bold transition">
        Abrir Quadro de Avisos
      </a>
      <button type="button" onclick="closePinnedNoticesModal()" class="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-xs transition cursor-pointer">
        Ciente / Fechar
      </button>
    </div>
  </div>
</div>

<script>
function closePinnedNoticesModal() {
  var m = document.getElementById('modalPinnedNotices');
  if (m) m.classList.add('hidden');
}
document.addEventListener('keydown', function(ev) {
  if (ev.key === 'Escape') closePinnedNoticesModal();
});
</script>
<?php endif; ?>
