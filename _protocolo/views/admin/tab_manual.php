<?php
/**
 * Tab 5: Manual de Instruções e Preenchimento (100% fiel ao layout original)
 */
$currentManualSec = $_GET['section'] ?? 'geral';
?>
<div class="p-6 sm:p-8 max-w-6xl mx-auto font-sans">
  <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6 pb-6 border-b border-gray-100">
    <div>
      <h3 class="text-xl font-bold text-gray-800">Manual de Instruções e Preenchimento</h3>
      <p class="text-sm text-gray-400 font-medium">Documentação detalhada por modelo de guia e tipo de ocorrência.</p>
    </div>
    <button 
      type="button"
      onclick="exportManualHtml()"
      class="flex items-center gap-2 px-5 py-2.5 bg-green-600 hover:bg-green-700 text-white rounded-xl font-bold transition-all shadow-md shadow-green-100 text-xs whitespace-nowrap cursor-pointer"
    >
      <?= icon('file-text', 16) ?>
      <span>Exportar Manual (HTML)</span>
    </button>
  </div>

  <div class="grid grid-cols-1 md:grid-cols-4 gap-8">
    <!-- Menu Lateral do Manual -->
    <div class="md:col-span-1 space-y-1">
      <?php 
      $manualSections = [
          'geral' => '1. Visão Geral',
          'contratacoes' => '2. Contratações',
          'faltas' => '3. Faltas de Servidores',
          'movimentacoes' => '4. Movimentações',
          'afastamentos' => '5. Afastamentos & Licenças',
          'carga_horaria' => '6. Altera Carga Horária',
          'outras' => '7. Outras Ocorrências'
      ];
      foreach ($manualSections as $secKey => $secLabel):
        $isActive = ($currentManualSec === $secKey);
      ?>
      <a 
        href="index.php?view=admin&tab=manual&section=<?= $secKey ?>"
        class="block w-full text-left px-3 py-2.5 rounded-xl text-xs font-bold uppercase tracking-wider transition-all <?= $isActive ? 'bg-blue-50 text-blue-700 shadow-2xs font-black' : 'text-gray-500 hover:bg-gray-100' ?>"
      >
        <?= htmlspecialchars($secLabel) ?>
      </a>
      <?php endforeach; ?>
    </div>

    <!-- Área de Conteúdo do Manual -->
    <div class="md:col-span-3">
      <div class="space-y-8 bg-white p-6 rounded-3xl border border-gray-150 shadow-xs">
        
        <!-- Título Didático -->
        <div class="p-6 bg-gradient-to-r from-blue-500/10 to-teal-500/10 rounded-2xl border border-blue-100/50">
          <div class="flex items-center gap-3 mb-2">
            <span class="text-blue-600"><?= icon('book-open', 26) ?></span>
            <h4 class="text-lg font-bold text-gray-900">Manual Didático para Escolas</h4>
          </div>
          <p class="text-xs sm:text-sm text-gray-600 leading-relaxed">
            Olá! Este manual foi feito especialmente para ajudar as escolas no preenchimento correto das guias de ocorrência mensais do SISAP/SEEMG. Explicamos aqui cada modelo de guia, as situações possíveis e o fluxo completo do sistema com clareza.
          </p>
        </div>

        <?php if ($currentManualSec === 'geral'): ?>
          <!-- 1. Visão Geral -->
          <div class="space-y-6">
            <div class="border-b border-gray-100 pb-3">
              <h5 class="text-base font-bold text-gray-900 flex items-center gap-2">
                <span class="flex items-center justify-center w-6 h-6 rounded-lg bg-blue-100 text-blue-700 text-xs font-black">1</span>
                Visão Geral: Como funciona o fluxo de guias?
              </h5>
              <p class="text-xs text-gray-500 mt-1">Entenda o fluxo completo do sistema desde a criação até a homologação da guia.</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4">
              <div class="bg-slate-50 p-4 rounded-xl border border-gray-200/50 flex flex-col justify-between">
                <div>
                  <span class="text-[10px] font-black bg-blue-100 text-blue-800 px-2 py-0.5 rounded-full uppercase tracking-wider">Passo 1</span>
                  <h6 class="font-bold text-gray-800 text-xs mt-2 mb-1">Criar Guia Mensal</h6>
                  <p class="text-[11px] text-gray-500 leading-relaxed">A escola abre a guia do mês correspondente (ex: Outubro/2026). É o recipiente oficial de todas as ocorrências.</p>
                </div>
              </div>

              <div class="bg-slate-50 p-4 rounded-xl border border-gray-200/50 flex flex-col justify-between">
                <div>
                  <span class="text-[10px] font-black bg-blue-100 text-blue-800 px-2 py-0.5 rounded-full uppercase tracking-wider">Passo 2</span>
                  <h6 class="font-bold text-gray-800 text-xs mt-2 mb-1">Inserir Ocorrências</h6>
                  <p class="text-[11px] text-gray-500 leading-relaxed">Adicionar cada alteração funcional dos servidores. O sistema formata a tabela oficial de 14 colunas.</p>
                </div>
              </div>

              <div class="bg-slate-50 p-4 rounded-xl border border-gray-200/50 flex flex-col justify-between">
                <div>
                  <span class="text-[10px] font-black bg-blue-100 text-blue-800 px-2 py-0.5 rounded-full uppercase tracking-wider">Passo 3</span>
                  <h6 class="font-bold text-gray-800 text-xs mt-2 mb-1">Assinar Digitalmente</h6>
                  <p class="text-[11px] text-gray-500 leading-relaxed">A direção revisa os dados e assina digitalmente. É gerado um selo com QR Code de autenticidade.</p>
                </div>
              </div>

              <div class="bg-slate-50 p-4 rounded-xl border border-gray-200/50">
                <span class="text-[10px] font-black bg-green-100 text-green-800 px-2 py-0.5 rounded-full uppercase tracking-wider">Passo 4</span>
                <h6 class="font-bold text-gray-800 text-xs mt-2 mb-1">Homologação (SRE)</h6>
                <p class="text-[11px] text-gray-500 leading-relaxed">O taxador da SRE analisa cada registro, podendo taxar, apontar pendências ou solicitar correções.</p>
              </div>
            </div>

            <!-- Segurança QR Code -->
            <div class="p-4 bg-blue-50/60 rounded-xl border border-blue-100 flex gap-4 items-start">
              <div class="p-2.5 bg-white rounded-xl border border-blue-200 text-blue-600 shrink-0">
                <?= icon('shield', 24) ?>
              </div>
              <div>
                <span class="font-black text-xs text-blue-800 uppercase tracking-wider block mb-1">Segurança por QR Code e Assinatura Digital</span>
                <p class="text-xs text-blue-700 leading-relaxed">
                  Cada guia assinada recebe um <strong>Selo Digital Único</strong>. A autenticidade pode ser confirmada em tempo real por qualquer câmera de smartphone ou no link oficial de validação.
                </p>
              </div>
            </div>
          </div>

        <?php elseif ($currentManualSec === 'contratacoes'): ?>
          <div class="space-y-4 text-xs text-gray-700 leading-relaxed">
            <h5 class="text-base font-bold text-gray-900 border-b pb-2">2. Modelo de Contratações e Admissões</h5>
            <p>Utilizado para registrar novos contratos administrativos, convocações e substituições temporárias.</p>
            <ul class="list-disc pl-5 space-y-1">
              <li><strong>Cód. Situação:</strong> EXE: 02 (Contratado/Designado) | AFA: Deixar em branco para ativos.</li>
              <li><strong>Informações:</strong> Informar o período exato (Início e Fim), dados do substituído se houver (MASP, Nome, Cargo, Admissão) e natureza do contrato.</li>
            </ul>
          </div>

        <?php elseif ($currentManualSec === 'faltas'): ?>
          <div class="space-y-4 text-xs text-gray-700 leading-relaxed">
            <h5 class="text-base font-bold text-gray-900 border-b pb-2">3. Modelo de Faltas de Servidores</h5>
            <p>Destinado ao apontamento de faltas abonadas, faltas médicas sem atestado, faltas injustificadas, greves e paralisações.</p>
            <ul class="list-disc pl-5 space-y-1">
              <li><strong>Cód. Situação:</strong> Conforme tipificação (EXE: 01 Efetivo, 02 Designado).</li>
              <li><strong>Informações:</strong> Discriminar as datas exatas das faltas e total de dias para desconto em folha.</li>
            </ul>
          </div>

        <?php elseif ($currentManualSec === 'movimentacoes'): ?>
          <div class="space-y-4 text-xs text-gray-700 leading-relaxed">
            <h5 class="text-base font-bold text-gray-900 border-b pb-2">4. Modelo de Movimentações</h5>
            <p>Registro de remoções, transferências, cessões e mudanças de lotação de servidores.</p>
          </div>

        <?php elseif ($currentManualSec === 'afastamentos'): ?>
          <div class="space-y-4 text-xs text-gray-700 leading-relaxed">
            <h5 class="text-base font-bold text-gray-900 border-b pb-2">5. Modelo de Afastamentos e Licenças</h5>
            <p>Controle de férias regulamentares, licenças saúde, licença maternidade/paternidade, luto e casamento.</p>
          </div>

        <?php elseif ($currentManualSec === 'carga_horaria'): ?>
          <div class="space-y-4 text-xs text-gray-700 leading-relaxed">
            <h5 class="text-base font-bold text-gray-900 border-b pb-2">6. Modelo de Alteração de Carga Horária</h5>
            <p>Informação de acréscimo de aulas, extensão de carga (EC), aulas excedentes e reposições.</p>
          </div>

        <?php else: ?>
          <div class="space-y-4 text-xs text-gray-700 leading-relaxed">
            <h5 class="text-base font-bold text-gray-900 border-b pb-2">7. Outras Ocorrências Funcionais</h5>
            <p>Anotações funcionais diversas, retificações e averbações não tipificadas nas categorias anteriores.</p>
          </div>
        <?php endif; ?>

      </div>
    </div>
  </div>
</div>

<script>
function exportManualHtml() {
  window.open('api/export-manual-html', '_blank');
}
</script>
