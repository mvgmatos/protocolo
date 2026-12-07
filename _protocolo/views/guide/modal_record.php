<?php
/**
 * SISAP - Modal de Preenchimento da Guia de Ocorrência (100% PHP)
 * Renders the exact form tailored for each Guide Model:
 * - Contratações
 * - Faltas
 * - Movimentações
 * - Afastamentos
 * - Alteração de Carga horária
 * - Outras Situações
 */

require_once __DIR__ . '/../../includes/icons.php';
?>

<style>
.ch-row-flex {
  display: flex !important;
  flex-direction: row !important;
  flex-wrap: nowrap !important;
  align-items: flex-end !important;
  gap: 8px !important;
  width: 100% !important;
}
.ch-row-flex > div {
  min-width: 0 !important;
}
</style>

<!-- Modal de Inserção / Edição de Registro Oficial -->
<div 
  id="modalRecord" 
  class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6 font-sans overflow-y-auto"
  style="display: none;"
>
  <!-- Backdrop com clique para fechar -->
  <div 
    onclick="closeRecordModal()" 
    class="fixed inset-0 bg-black/50 backdrop-blur-xs transition-opacity cursor-pointer"
  ></div>

  <!-- Janela do Modal com largura ajustada (-10px) e altura contida na tela -->
  <div 
    class="relative bg-white w-full rounded-3xl shadow-2xl border border-gray-200 overflow-hidden flex flex-col z-10 animate-in fade-in zoom-in duration-200 my-auto"
    style="max-width: 1390px; width: 95vw; max-height: min(88vh, calc(100vh - 60px));"
    onclick="event.stopPropagation()"
  >
    <!-- Top Modal Header (shrink-0, limpo e compacto) -->
    <div class="px-5 py-3 border-b border-gray-150 flex items-center justify-between shrink-0 bg-white">
      <h3 id="modalRecordTitle" class="text-base font-black text-gray-900 tracking-tight">Inserir Novo Registro</h3>
      <button 
        type="button" 
        onclick="closeRecordModal()" 
        class="text-gray-400 hover:text-gray-700 p-1.5 rounded-lg transition cursor-pointer"
        title="Fechar (Esc)"
      >
        <?= icon('x', 18) ?>
      </button>
    </div>

    <!-- Form Container -->
    <form id="recordForm" novalidate onsubmit="saveRecordForm(event)" class="flex flex-col flex-1 min-h-0 overflow-hidden">
      <input type="hidden" id="rec_id" value="" />

      <!-- Scrollable Modal Form Body -->
      <div 
        id="recordModalBody" 
        class="p-4 sm:p-5 overflow-y-auto flex-1 min-h-0 space-y-3.5 text-xs" 
        style="overflow-y: auto; overscroll-behavior: contain; -webkit-overflow-scrolling: touch;"
      >

      <!-- =================================================================== -->
      <!-- BLOCO 1: IMPORTADORES DE PDF INTELIGENTES (QI / ESCALA DE FÉRIAS) -->
      <!-- =================================================================== -->
      <?php if ($isContratacao): ?>
      <div class="rounded-2xl border border-blue-200 bg-white p-3.5 shadow-2xs">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-blue-600 text-white flex items-center justify-center shrink-0 shadow-2xs">
              <?= icon('file-up', 20) ?>
            </div>
            <div>
              <p class="text-sm font-bold text-gray-900">Importar QI em PDF</p>
              <p class="text-xs text-blue-600 font-medium">
                Selecione o Quadro Informativo para preencher a guia automaticamente.
              </p>
            </div>
          </div>
          <label class="inline-flex items-center justify-center gap-2 px-3.5 py-2 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-700 transition shadow-xs cursor-pointer shrink-0">
            <?= icon('file-up', 15) ?>
            <span id="qiBtnLabel">Selecionar QI</span>
            <input type="file" id="qiFileInput" accept="application/pdf,.pdf" class="hidden" onchange="handleQiUpload(event)" />
          </label>
        </div>
        <!-- Feedback de arquivo lido -->
        <div id="qiStatusBox" class="hidden mt-3 text-[11px] font-bold text-blue-800 flex items-center gap-2">
          <?= icon('check-circle', 14, 'text-blue-600') ?>
          <span id="qiFileName" class="truncate"></span>
        </div>

        <!-- Feedback de erro -->
        <div id="qiErrorBox" class="hidden mt-3 text-xs font-semibold text-red-700 bg-red-50 border border-red-200 rounded-lg px-3 py-2"></div>

        <!-- Feedback de avisos/divergências -->
        <div id="qiWarningsBox" class="hidden mt-3 space-y-1"></div>

        <!-- Grid de resumo com dados extraídos -->
        <div id="qiSummaryGrid" class="hidden mt-3 grid grid-cols-2 sm:grid-cols-4 gap-2"></div>
      </div>
      <?php endif; ?>

      <?php if ($isAfastamento): ?>
      <div class="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <div class="flex items-start gap-3">
            <div class="w-9 h-9 rounded-xl bg-emerald-600 text-white flex items-center justify-center shrink-0 shadow-2xs">
              <?= icon('calendar', 18) ?>
            </div>
            <div>
              <p class="text-xs font-bold text-emerald-950">Importar Escala de Férias em PDF</p>
              <p class="text-[11px] font-medium text-emerald-700/90">
                Importa automaticamente os servidores com férias regulamentares para a guia.
              </p>
            </div>
          </div>
          <label class="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-700 transition shadow-xs cursor-pointer shrink-0">
            <?= icon('file-up', 15) ?>
            <span id="escalaBtnLabel">Selecionar Escala (PDF)</span>
            <input type="file" id="escalaFileInput" accept="application/pdf,.pdf" class="hidden" onchange="handleEscalaUpload(event)" />
          </label>
        </div>
        <div id="escalaStatusBox" class="hidden mt-3 text-[11px] font-bold text-emerald-800 flex items-center gap-2">
          <?= icon('check-circle', 14, 'text-emerald-600') ?>
          <span id="escalaFileName"></span>
        </div>
      </div>
      <?php endif; ?>

      <!-- =================================================================== -->
      <!-- BLOCO 2: DADOS BÁSICOS DO SERVIDOR (COMPACTO EM LINHA ÚNICA)       -->
      <!-- =================================================================== -->
      <div class="flex flex-row flex-nowrap items-end gap-2.5 w-full">
        <div class="w-32 shrink-0">
          <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">MASP</label>
          <input 
            type="text" 
            id="rec_masp" 
            placeholder="0.000.000-0"
            class="w-full p-2 border border-gray-200 rounded-xl bg-white focus:bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs font-mono font-bold transition"
            oninput="maskMaspInput(this)"
          />
        </div>
        <div class="w-20 shrink-0">
          <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">ADM</label>
          <select 
            id="rec_adm" 
            class="w-full p-2 border border-gray-200 rounded-xl bg-white focus:bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs font-bold transition cursor-pointer"
            onchange="syncAdmPreview()"
          >
            <option value="">Sel.</option>
            <?php for ($a = 1; $a <= 10; $a++): $val = sprintf('%02d', $a); ?>
              <option value="<?= $val ?>"><?= $val ?></option>
            <?php endfor; ?>
          </select>
        </div>
        <div class="flex-1 min-w-0">
          <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">NOME COMPLETO</label>
          <input 
            type="text" 
            id="rec_nome" 
            placeholder=""
            class="w-full p-2 border border-gray-200 rounded-xl bg-white focus:bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs font-bold uppercase transition"
            oninput="this.value = this.value.toUpperCase(); triggerLivePreview();"
          />
        </div>
        <div class="w-48 sm:w-52 shrink-0">
          <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">CARGO</label>
          <div id="cargoSelectWrapper" class="<?= $isContratacao ? '' : 'hidden' ?>">
            <select 
              id="rec_cargo_select" 
              class="w-full p-2 border border-gray-200 rounded-xl bg-white focus:bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs font-bold transition cursor-pointer"
              onchange="syncCargoSelect()"
            >
              <option value="">Selecione</option>
              <option value="PEBD1A">PEBD1A</option>
              <option value="PEBS1A">PEBS1A</option>
              <option value="EEBD1A">EEBD1A</option>
              <option value="ANEID1A">ANEID1A</option>
              <option value="ATBA">ATBA</option>
              <option value="ASBA">ASBA</option>
              <option value="AEBA">AEBA</option>
              <option value="ANEA">ANEA</option>
            </select>
          </div>
          <div id="cargoInputWrapper" class="<?= $isContratacao ? 'hidden' : '' ?>">
            <input 
              type="text" 
              id="rec_cargo" 
              placeholder=""
              class="w-full p-2 border border-gray-200 rounded-xl bg-white focus:bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs font-bold uppercase transition"
              oninput="this.value = this.value.toUpperCase(); syncCargoInput();"
            />
          </div>
        </div>
        <div class="w-20 sm:w-24 shrink-0">
          <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">CÓD. EXE</label>
          <input 
            type="text" 
            id="rec_exe" 
            placeholder=""
            class="w-full p-2 border border-gray-200 rounded-xl bg-white focus:bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs font-bold text-center transition"
          />
        </div>
        <div class="w-20 sm:w-24 shrink-0">
          <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">CÓD. AFA</label>
          <input 
            type="text" 
            id="rec_afa" 
            placeholder=""
            class="w-full p-2 border border-gray-200 rounded-xl bg-white focus:bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs font-bold text-center transition"
          />
        </div>
      </div>

      <!-- =================================================================== -->
      <!-- BLOCO 3A: MODELO DE CONTRATAÇÕES (FORMATO COMPACTO)                -->
      <!-- =================================================================== -->
      <?php if ($isContratacao): ?>
      <div class="p-3.5 bg-[#fefce8]/40 border border-amber-200 rounded-2xl space-y-2.5">
        
        <!-- Linha 1: Tipo de Contratação e Tipo de Vaga + Natureza (Tudo em Linha Única) -->
        <div class="flex flex-row flex-nowrap gap-2.5 items-end w-full">
          <div class="flex-1 min-w-0">
            <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1 truncate">
              TIPO DE CONTRATAÇÃO/NOMEAÇÃO/DISPENSA/EXONERAÇÃO
            </label>
            <select 
              id="contratacao_tipo" 
              class="w-full p-2 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs font-bold text-gray-800"
              onchange="handleContratacaoTipoChange()"
            >
              <option value="">Selecione</option>
              <option value="Contrato administrativo">Contrato administrativo</option>
              <option value="Contrato magistério">Contrato magistério</option>
              <option value="Manutenção de carga horária - Contrato magistério">Manutenção de carga horária - Contrato magistério</option>
              <option value="Manutenção de carga horária - Contrato administrativo">Manutenção de carga horária - Contrato administrativo</option>
              <option value="Prorrogação de contrato administrativo">Prorrogação de contrato administrativo</option>
              <option value="Prorrogação de contrato magistério">Prorrogação de contrato magistério</option>
              <option value="Nomeação">Nomeação</option>
              <option value="Dispensa - Contrato administrativo">Dispensa - Contrato administrativo</option>
              <option value="Dispensa - Contrato magistério">Dispensa - Contrato magistério</option>
              <option value="Dispensa - Função gratificada">Dispensa - Função gratificada</option>
              <option value="Dispensa - Cargo em comissão">Dispensa - Cargo em comissão</option>
              <option value="Exoneração">Exoneração</option>
              <option value="Altera contrato administrativo">Altera contrato administrativo</option>
              <option value="Altera contrato magistério">Altera contrato magistério</option>
            </select>
          </div>

          <div id="contratacaoTipoVagaCol" class="w-64 sm:w-72 shrink-0">
            <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1">TIPO DE VAGA</label>
            <select id="contratacao_tipo_vaga" class="w-full p-2 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs font-bold" onchange="handleTipoVagaChange(); triggerLivePreview();">
              <option value="">Selecione</option>
              <option value="em cargo vago">em cargo vago</option>
              <option value="em substituição">em substituição</option>
            </select>
          </div>

          <div id="contratacaoNaturezaPadraoCol" class="hidden w-32 shrink-0">
            <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1">NATUREZA</label>
            <input 
              type="text" 
              id="contratacao_natureza_padrao" 
              placeholder="07-" 
              class="w-full p-2 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs font-mono font-bold"
              oninput="maskNaturezaInput(this); triggerLivePreview();"
            />
          </div>
        </div>

        <!-- Campos dinâmicos de Manutenção -->
        <div id="contratacaoManutencaoRow" class="hidden grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">Natureza</label>
            <input 
              type="text" 
              id="contratacao_natureza_manut" 
              placeholder="XX-XXX" 
              class="w-full p-2 border border-gray-200 rounded-xl bg-white text-xs font-mono"
              oninput="maskNaturezaInput(this); triggerLivePreview();"
            />
          </div>
          <div class="flex items-end pb-2">
            <label class="flex items-center gap-2 cursor-pointer font-bold text-xs text-gray-700 uppercase">
              <input type="checkbox" id="contratacao_is_substituicao_manut" class="w-4 h-4 text-blue-600 rounded" onchange="toggleContratacaoSubstituido(); triggerLivePreview();" />
              <span>Em substituição?</span>
            </label>
          </div>
        </div>

        <!-- Campos dinâmicos de Dispensa (Forma especificada pela Natureza) -->
        <div id="contratacaoDispensaRow" class="hidden grid grid-cols-1 sm:grid-cols-2 gap-4">
          <input type="hidden" id="contratacao_forma_dispensa" value="" />
          <div id="contratacaoDispensaNaturezaCol">
            <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">Natureza</label>
            <input 
              type="text" 
              id="contratacao_natureza_dispensa" 
              placeholder="XX-XXX" 
              class="w-full p-2 border border-gray-200 rounded-xl bg-white text-xs font-mono"
              oninput="maskNaturezaInput(this); triggerLivePreview();"
            />
          </div>
        </div>

        <!-- Campos dinâmicos de Exoneração / Nomeação -->
        <div id="contratacaoExonNomeacaoRow" class="hidden grid grid-cols-1 gap-4">
          <div>
            <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">Tipo</label>
            <select id="contratacao_sub_tipo" class="w-full p-2 border border-gray-200 rounded-xl bg-white text-xs font-bold" onchange="handleSubTipoChange(); triggerLivePreview();">
              <option value="para o cargo de provimento efetivo">para o cargo de provimento efetivo</option>
              <option value="para o cargo de provimento em comissão">para o cargo de provimento em comissão</option>
              <option value="do cargo de provimento efetivo">do cargo de provimento efetivo</option>
              <option value="do cargo de provimento em comissão">do cargo de provimento em comissão</option>
            </select>
          </div>
        </div>

        <!-- Bloco de Dados do Substituído (exibido quando em substituição) -->
        <div id="contratacaoSubstituidoBox" class="hidden p-3 bg-blue-50/50 border border-blue-200 rounded-xl space-y-1.5">
          <p class="text-[10px] font-black uppercase text-blue-800">DADOS DO SUBSTITUÍDO:</p>
          <div class="flex flex-row flex-nowrap items-end gap-2.5 w-full">
            <div class="w-36 shrink-0">
              <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">MASP</label>
              <input type="text" id="contratacao_subst_masp" placeholder="0.000.000-0" class="w-full p-2 border border-gray-200 rounded-xl bg-white text-xs font-mono font-bold" oninput="maskMaspInput(this); triggerLivePreview();" />
            </div>
            <div class="w-24 shrink-0">
              <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">ADMISSÃO</label>
              <select id="contratacao_subst_adm" class="w-full p-2 border border-gray-200 rounded-xl bg-white text-xs font-bold cursor-pointer" onchange="triggerLivePreview()">
                <?php for ($a = 1; $a <= 10; $a++): $val = sprintf('%02d', $a); ?>
                  <option value="<?= $val ?>"><?= $val ?></option>
                <?php endfor; ?>
              </select>
            </div>
            <div class="flex-1 min-w-0">
              <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">CARGO DO SUBSTITUÍDO</label>
              <input type="text" id="contratacao_subst_cargo" placeholder="Ex: PEB1A" class="w-full p-2 border border-gray-200 rounded-xl bg-white text-xs font-bold uppercase" oninput="this.value = this.value.toUpperCase(); triggerLivePreview();" />
            </div>
            <div class="flex-1 min-w-0">
              <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">GN SUBSTITUIÇÃO</label>
              <input type="text" id="contratacao_subst_gn" placeholder="" class="w-full p-2 border border-gray-200 rounded-xl bg-white text-xs font-mono font-bold" oninput="triggerLivePreview()" />
            </div>
          </div>
        </div>

        <!-- Período de Contratação e Exibição de Cargo/Admissão -->
        <div class="flex flex-row flex-nowrap items-center gap-3 p-2 bg-white border border-gray-200 rounded-xl w-full">
          <div class="flex items-center gap-2 shrink-0">
            <span id="contratacaoPeriodoLabel" class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">NO PERÍODO DE</span>
            <input type="date" id="contratacao_data_inicio" class="p-1.5 border border-gray-300 rounded-lg bg-white text-xs font-medium text-gray-700" onchange="triggerLivePreview()" />
          </div>
          <div id="contratacaoDataFimWrapper" class="flex items-center gap-2 shrink-0">
            <span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">A</span>
            <input type="date" id="contratacao_data_fim" class="p-1.5 border border-gray-300 rounded-lg bg-white text-xs font-medium text-gray-700" onchange="triggerLivePreview()" />
          </div>
          <div class="flex items-center gap-2 shrink-0">
            <span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">CARGO</span>
            <span id="contratacao_cargo_preview" class="px-3 py-1 bg-gray-50 rounded-lg text-xs font-bold text-gray-400 border border-gray-300 min-w-[70px] inline-block text-center">Cargo</span>
          </div>
          <div class="flex items-center gap-2 shrink-0">
            <span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">ADMISSÃO</span>
            <span id="contratacao_adm_preview" class="px-3 py-1 bg-gray-50 rounded-lg text-xs font-bold text-gray-400 border border-gray-300 min-w-[55px] inline-block text-center">ADM</span>
          </div>
        </div>

        <!-- Campos de Publicação / Posse / Exercício (Nomeação e Exoneração) -->
        <div id="contratacaoPublicacaoBox" class="hidden p-3 bg-blue-50/50 border border-blue-200 rounded-xl space-y-3">
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">Publicação no MG</label>
              <input type="date" id="contratacao_publicacao" class="w-full p-2 border rounded-lg bg-white text-xs" onchange="triggerLivePreview()" />
            </div>
            <div id="contratacaoPosseCol" class="hidden">
              <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">Posse em <span class="text-red-500">*</span></label>
              <input type="date" id="contratacao_data_posse" class="w-full p-2 border rounded-lg bg-white text-xs" onchange="triggerLivePreview()" />
            </div>
            <div id="contratacaoExercicioCol" class="hidden">
              <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">Exercício em <span class="text-red-500">*</span></label>
              <input type="date" id="contratacao_data_exercicio" class="w-full p-2 border rounded-lg bg-white text-xs" onchange="triggerLivePreview()" />
            </div>
          </div>
        </div>

        <!-- Botão de Carga Horária -->
        <div>
          <button 
            type="button" 
            onclick="toggleCargaHorariaTable()"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 hover:bg-blue-700 active:scale-[0.98] text-white rounded-lg font-bold text-xs transition cursor-pointer shadow-2xs"
          >
            <span id="btnCargaHorariaLabel">+ Informar Carga Horária</span>
          </button>
        </div>

        <!-- Caixa de Pré-visualização Verde Oficial -->
        <div class="p-3 bg-emerald-50/60 border border-emerald-200 rounded-xl space-y-0.5">
          <p class="text-[10px] font-bold uppercase tracking-wider text-emerald-700">PRÉ-VISUALIZAÇÃO:</p>
          <p id="contratacao_live_preview" class="text-xs text-emerald-800 font-bold italic leading-relaxed">
            <strong class="font-bold not-italic">Redação na Guia:</strong>
          </p>
        </div>
      </div>
      <?php endif; ?>

      <!-- =================================================================== -->
      <!-- BLOCO 3B: MODELO DE FALTAS (FORMATO COMPACTO CONFORME MODELO)      -->
      <!-- =================================================================== -->
      <?php if ($isFaltas): ?>
      <div class="p-3.5 bg-[#fefce8]/40 border border-amber-200 rounded-2xl space-y-2.5">
        <!-- Linha 1: Tipo de Falta e Mês/Ano (lado a lado em linha única) -->
        <div class="flex flex-row flex-nowrap gap-2.5 items-start w-full">
          <div class="flex-1 min-w-0">
            <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1">
              TIPO DE FALTA
            </label>
            <select 
              id="falta_tipo" 
              class="w-full p-2 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs font-bold text-gray-800"
              onchange="handleFaltaTipoChange(); triggerLivePreview();"
            >
              <option value="">Selecione</option>
              <option value="Falta Tipo 01 - Exercício">Falta Tipo 01 - Exercício</option>
              <option value="Falta Tipo 02 - Greve com desconto">Falta Tipo 02 - Greve com desconto</option>
              <option value="Falta Tipo 04 - Reposição">Falta Tipo 04 - Reposição</option>
              <option value="Falta Tipo 05 - Reposição Afast. Legal">Falta Tipo 05 - Reposição Afast. Legal</option>
              <option value="Falta Tipo 06 - Inclusão indevida">Falta Tipo 06 - Inclusão indevida</option>
              <option value="Falta Tipo 11 - Reposição Própria">Falta Tipo 11 - Reposição Própria</option>
              <option value="Falta Tipo 12 - Reposição Subst.">Falta Tipo 12 - Reposição Subst.</option>
              <option value="Falta Tipo 22 - Anistia lei 21.710/2015">Falta Tipo 22 - Anistia lei 21.710/2015</option>
              <option value="Falta Tipo 23 - Greve sem desconto">Falta Tipo 23 - Greve sem desconto</option>
              <option value="Falta Tipo 24 - Reposição greve">Falta Tipo 24 - Reposição greve</option>
              <option value="Falta Tipo 27 - Folga Justiça Eleitoral">Falta Tipo 27 - Folga Justiça Eleitoral</option>
              <option value="Falta Tipo 28 - Paralisação">Falta Tipo 28 - Paralisação</option>
              <option value="Falta Tipo 29 - Reposição paralisação">Falta Tipo 29 - Reposição paralisação</option>
            </select>
          </div>

          <div class="w-[420px] shrink-0">
            <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1">MÊS/ANO</label>
            <div class="flex items-center gap-2">
              <span class="text-xs text-gray-500 font-medium shrink-0">referente ao mês</span>
              <input 
                type="month" 
                id="falta_mes_ano" 
                class="flex-1 min-w-[140px] p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-medium text-gray-700 focus:ring-2 focus:ring-blue-500 outline-none" 
                onchange="triggerLivePreview()" 
              />
              <input 
                type="text" 
                id="falta_mes_ano_manual" 
                placeholder="MM/AAAA"
                class="hidden flex-1 min-w-[120px] p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-bold text-center text-gray-700 focus:ring-2 focus:ring-blue-500 outline-none" 
                oninput="triggerLivePreview()" 
              />
              <button 
                type="button" 
                onclick="toggleFaltaManualMonth()" 
                class="inline-flex items-center gap-1.5 px-3 py-1.5 border border-gray-300 rounded-xl bg-white text-xs font-bold text-gray-700 hover:bg-gray-50 shadow-2xs transition shrink-0 cursor-pointer"
                title="Alternar entre seletor de calendário e digitação manual"
              >
                <?= icon('settings', 14) ?>
                <span>Mês/Ano Manual</span>
              </button>
            </div>
            <p class="text-[10px] text-gray-400 mt-1">Para informar o mês de referência, clique no calendário ou no botão Mês/Ano Manual</p>
          </div>
        </div>

        <!-- Mês/Ano de Reposição (condicional) -->
        <div id="faltaReposicaoMesAnoCol" class="hidden">
          <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">Mês/Ano da Reposição</label>
          <input type="month" id="falta_reposicao_mes_ano" class="w-full max-w-xs p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-bold" onchange="triggerLivePreview()" />
        </div>

        <!-- Linha 2: Tipo de Registro e Horas/Aulas em Container Verde Claro -->
        <div class="p-2 bg-emerald-50/40 border border-emerald-200/80 rounded-xl flex flex-row flex-nowrap items-end gap-3 w-full">
          <div class="flex items-center gap-3 shrink-0 py-1.5">
            <span class="text-[10px] font-black uppercase text-gray-700">TIPO DE REGISTRO:</span>
            <label class="flex items-center gap-1.5 cursor-pointer text-xs font-bold text-gray-700">
              <input type="radio" name="falta_tipo_registro" value="MAG" checked onchange="handleFaltaTipoRegistroChange(); triggerLivePreview();" class="text-blue-600" />
              <span>MAG</span>
            </label>
            <label class="flex items-center gap-1.5 cursor-pointer text-xs font-bold text-gray-700">
              <input type="radio" name="falta_tipo_registro" value="ADM" onchange="handleFaltaTipoRegistroChange(); triggerLivePreview();" class="text-blue-600" />
              <span>ADM</span>
            </label>
          </div>

          <!-- Campos MAG: RB / AEC / AEJ -->
          <div id="faltaMagHoursRow" class="flex-1 grid grid-cols-3 gap-3">
            <div>
              <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">RB (HORAS/AULAS)</label>
              <input type="number" id="falta_rb" min="0" max="16" placeholder="RB" class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-bold text-center" oninput="triggerLivePreview()" />
            </div>
            <div>
              <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">AEC (HORAS/AULAS)</label>
              <input type="number" id="falta_aec" min="0" max="9" placeholder="AEC" class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-bold text-center" oninput="triggerLivePreview()" />
            </div>
            <div>
              <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">AEJ (HORAS/AULAS)</label>
              <input type="number" id="falta_aej" min="0" max="16" placeholder="AEJ" class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-bold text-center" oninput="triggerLivePreview()" />
            </div>
          </div>

          <!-- Campos ADM: Dias -->
          <div id="faltaAdmDaysRow" class="hidden flex-1 max-w-xs">
            <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">NÚMERO DE DIAS</label>
            <input type="number" id="falta_dias" min="1" max="31" placeholder="Dias" class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-bold text-center" oninput="triggerLivePreview()" />
          </div>
        </div>

        <!-- Substituído em Falta 12 -->
        <div id="faltaSubstituidoBox" class="hidden p-3.5 bg-blue-50/70 border border-blue-200 rounded-xl space-y-2">
          <p class="text-[11px] font-black uppercase text-blue-800">Dados do Substituído (Reposição Subst.):</p>
          <div class="grid grid-cols-3 gap-3">
            <div>
              <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">MASP</label>
              <input type="text" id="falta_subst_masp" placeholder="0.000.000-0" class="w-full p-2 border rounded-lg bg-white text-xs font-mono" oninput="maskMaspInput(this); triggerLivePreview();" />
            </div>
            <div>
              <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">Admissão</label>
              <select id="falta_subst_adm" class="w-full p-2 border rounded-lg bg-white text-xs font-bold" onchange="triggerLivePreview()">
                <?php for ($a = 1; $a <= 10; $a++): $val = sprintf('%02d', $a); ?>
                  <option value="<?= $val ?>"><?= $val ?></option>
                <?php endfor; ?>
              </select>
            </div>
            <div>
              <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">GN Substituição</label>
              <input type="text" id="falta_subst_gn" placeholder="GN" class="w-full p-2 border rounded-lg bg-white text-xs font-mono" oninput="triggerLivePreview()" />
            </div>
          </div>
        </div>

        <!-- Linha 3: Pré-visualização Verde Oficial -->
        <div class="p-3 bg-emerald-50/60 border border-emerald-200 rounded-xl space-y-0.5">
          <p class="text-[10px] font-black uppercase tracking-wider text-emerald-700">PRÉ-VISUALIZAÇÃO:</p>
          <p id="falta_live_preview" class="text-xs text-emerald-800 font-bold italic leading-relaxed">
            <strong class="font-bold not-italic">Pré-visualização:</strong>
          </p>
        </div>

        <!-- Linha 4: Botão Adicionar Outro Registro de Falta -->
        <div>
          <button 
            type="button" 
            onclick="addAdditionalFaltaRow()"
            class="inline-flex items-center gap-1.5 px-4 py-2 text-white rounded-xl font-bold text-xs shadow-2xs transition cursor-pointer"
            style="background-color: #d97706;"
          >
            <span>+ Adicionar outro registro de falta para este servidor</span>
          </button>
        </div>

        <div id="additionalFaltasContainer" class="space-y-3"></div>
      </div>
      <?php endif; ?>

      <!-- =================================================================== -->
      <!-- BLOCO 3C: MODELO DE MOVIMENTAÇÕES (FORMATO COMPACTO CONFORME MODELO)-->
      <!-- =================================================================== -->
      <?php if ($isMovimentacao): ?>
      <div class="p-4 bg-[#fefce8]/40 border border-amber-200 rounded-2xl space-y-3">
        <!-- Linha Única: Tipo de Movimentação, Conforme MG de, Exercício em, Cargo, Admissão, Com Alteração de Carga Horária -->
        <div class="flex flex-row flex-nowrap gap-2 items-end w-full">
          <div class="flex-1 min-w-[160px]">
            <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1 truncate">
              TIPO DE MOVIMENTAÇÃO
            </label>
            <select 
              id="mov_tipo" 
              class="w-full p-2 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs font-bold text-gray-800"
              onchange="triggerLivePreview()"
            >
              <option value="">Selecione</option>
              <option value="remoção">remoção</option>
              <option value="lotação">lotação</option>
              <option value="remanejamento">remanejamento</option>
              <option value="mudança de lotação">mudança de lotação</option>
              <option value="designação de local de exercício">designação de local de exercício</option>
            </select>
          </div>

          <div class="w-36 shrink-0">
            <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1">CONFORME MG DE</label>
            <input type="date" id="mov_data_mg" class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-medium text-gray-700" onchange="triggerLivePreview()" />
          </div>

          <div class="w-36 shrink-0">
            <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1">EXERCÍCIO EM</label>
            <input type="date" id="mov_data_exercicio" class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-medium text-gray-700" onchange="triggerLivePreview()" />
          </div>

          <div class="w-28 shrink-0">
            <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1">CARGO</label>
            <div id="mov_cargo_preview" class="w-full p-2 border border-gray-300 rounded-xl bg-gray-50 text-xs font-bold text-gray-500 text-center truncate">
              Cargo
            </div>
          </div>

          <div class="w-20 shrink-0">
            <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1">ADMISSÃO</label>
            <div id="mov_adm_preview" class="w-full p-2 border border-gray-300 rounded-xl bg-gray-50 text-xs font-bold text-gray-500 text-center">
              Admissão
            </div>
          </div>

          <div class="flex items-center gap-1.5 pb-2 shrink-0">
            <input type="checkbox" id="mov_com_alteracao_carga" class="w-4 h-4 text-blue-600 rounded cursor-pointer" onchange="triggerLivePreview()" />
            <label for="mov_com_alteracao_carga" class="text-[11px] font-bold text-gray-700 uppercase cursor-pointer whitespace-nowrap">
              COM ALTERAÇÃO DE CARGA HORÁRIA?
            </label>
          </div>
        </div>

        <!-- Linha 2: Botão de Carga Horária -->
        <div>
          <button 
            type="button" 
            onclick="toggleCargaHorariaTable()"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 hover:bg-blue-700 active:scale-[0.98] text-white rounded-lg font-bold text-xs transition cursor-pointer shadow-2xs"
          >
            <span id="btnCargaHorariaLabelMov">+ Informar Carga Horária</span>
          </button>
        </div>

        <!-- Linha 4: Pré-visualização Verde Oficial -->
        <div class="p-3 bg-emerald-50/60 border border-emerald-200 rounded-xl space-y-0.5">
          <p class="text-[10px] font-black uppercase tracking-wider text-emerald-700">PRÉ-VISUALIZAÇÃO:</p>
          <p id="mov_live_preview" class="text-xs text-emerald-800 font-bold italic leading-relaxed">
            <strong class="font-bold not-italic">Pré-visualização:</strong>
          </p>
        </div>
      </div>
      <?php endif; ?>

      <!-- =================================================================== -->
      <!-- BLOCO 3D: MODELO DE AFASTAMENTOS (FORMATO COMPACTO CONFORME MODELO)-->
      <!-- =================================================================== -->
      <?php if ($isAfastamento): ?>
      <div class="p-4 bg-[#fefce8]/40 border border-amber-200 rounded-2xl space-y-3">
        <!-- Linha Única: Tipo de Afastamento, Data Início, Meses, Dias, Publicado em -->
        <div class="flex flex-row flex-nowrap gap-2.5 items-end w-full">
          <div class="flex-1 min-w-[200px]">
            <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1 truncate">
              TIPO DE AFASTAMENTO
            </label>
            <select 
              id="afast_tipo" 
              class="w-full p-2 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs font-bold text-gray-800"
              onchange="handleAfastTipoChange(); triggerLivePreview();"
            >
              <option value="">Selecione</option>
              <option value="Férias prêmio afastamento">Férias prêmio afastamento</option>
              <option value="Licença gestação">Licença gestação</option>
              <option value="Licença maternidade">Licença maternidade</option>
              <option value="Prorrogação de licença maternidade">Prorrogação de licença maternidade</option>
              <option value="Ampliação de licença maternidade">Ampliação de licença maternidade</option>
              <option value="Afastamento por motivo de luto">Afastamento por motivo de luto</option>
              <option value="Afastamento por motivo de casamento">Afastamento por motivo de casamento</option>
              <option value="Afastamento preliminar à aposentadoria">Afastamento preliminar à aposentadoria</option>
              <option value="Licença paternidade">Licença paternidade</option>
              <option value="Licença para tratamento de saúde">Licença para tratamento de saúde</option>
              <option value="Afastamento para frequentar curso de formação">Afastamento para frequentar curso de formação</option>
              <option value="Afastamento para campanha eleitoral">Afastamento para campanha eleitoral</option>
              <option value="Férias regulamentares">Férias regulamentares</option>
              <option value="Licença para tratar de interesse particular">Licença para tratar de interesse particular</option>
              <option value="Disposição sem ônus">Disposição sem ônus</option>
              <option value="Perícia médica solicitada pelo servidor ao INSS">Perícia médica solicitada pelo servidor ao INSS</option>
              <option value="Retorno INSS">Retorno INSS</option>
            </select>
          </div>

          <!-- DATA INÍCIO: Sempre visível para todos os tipos -->
          <div id="afastDataInicioCol" class="w-36 sm:w-40 shrink-0">
            <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1 truncate">DATA INÍCIO <span class="text-red-500">*</span></label>
            <input type="date" id="afast_data_inicio" class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-medium text-gray-700" onchange="triggerLivePreview()" />
          </div>

          <!-- DATA FIM: Visível apenas em Afastamento para frequentar curso de formação (Opcional) -->
          <div id="afastDataFimCol" class="hidden w-36 sm:w-40 shrink-0">
            <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1 truncate">DATA FIM <span class="text-[9px] text-gray-400 font-normal">(Opcional)</span></label>
            <input type="date" id="afast_data_fim" class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-medium text-gray-700" onchange="triggerLivePreview()" />
          </div>

          <!-- MESES: Visível apenas em Férias prêmio afastamento -->
          <div id="afastMesesCol" class="hidden w-20 shrink-0">
            <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1 text-center">MESES</label>
            <input type="number" id="afast_meses" min="0" placeholder="Ex: 1" class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-bold text-center" oninput="triggerLivePreview()" />
          </div>

          <!-- DIAS: Visível no padrão e em Férias prêmio afastamento -->
          <div id="afastDiasCol" class="w-20 shrink-0">
            <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1 text-center">DIAS</label>
            <input type="number" id="afast_dias" min="1" placeholder="Ex: 15" class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-bold text-center" oninput="triggerLivePreview()" />
          </div>

          <!-- PUBLICADO EM: Visível no padrão, Férias prêmio, Afastamento preliminar e Licença particular -->
          <div id="afastPublicacaoCol" class="w-36 sm:w-40 shrink-0">
            <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1 truncate">PUBLICADO EM <span class="text-[9px] text-gray-400 font-normal">(Opcional)</span></label>
            <input type="date" id="afast_publicacao" class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-medium text-gray-700" onchange="triggerLivePreview()" />
            <p class="text-[9px] text-gray-400 mt-0.5">Se vazio: "aguardando publicação"</p>
          </div>
        </div>

        <!-- Box de Quinquênios: Visível APENAS em Férias prêmio afastamento (7 checkboxes de 1º a 7º) -->
        <div id="afastQuinquenioBox" class="hidden p-3 bg-amber-50/70 border border-amber-300 rounded-2xl space-y-1.5">
          <label class="block text-[10px] font-bold uppercase text-amber-900">
            QUINQUÊNIO(S) DE EXERCÍCIO DE REFERÊNCIA: <span class="text-red-500">*</span>
          </label>
          <div class="flex flex-wrap items-center gap-2">
            <?php foreach (['1º', '2º', '3º', '4º', '5º', '6º', '7º'] as $q): ?>
              <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-amber-200 hover:border-amber-400 bg-white text-xs font-bold text-gray-800 cursor-pointer shadow-2xs transition select-none">
                <input type="checkbox" name="afast_quinquenio_chk" value="<?= $q ?>" class="w-4 h-4 text-amber-600 rounded cursor-pointer" onchange="triggerLivePreview()" />
                <span><?= $q ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- Campos específicos adicionais (se Férias Regulamentares ou Disposição sem Ônus) -->
        <div id="afastFeriasRegBox" class="hidden p-3 bg-white border border-gray-200 rounded-xl space-y-3">
          <div class="flex items-center gap-2">
            <input type="checkbox" id="afast_ferias_acao" class="w-4 h-4 text-blue-600 rounded" onchange="triggerLivePreview()" />
            <label for="afast_ferias_acao" class="text-xs font-bold text-gray-700 uppercase cursor-pointer">
              Alteração de férias regulamentares? (Desmarcado = Inclusão)
            </label>
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">Dias Úteis</label>
              <select id="afast_dias_uteis" class="w-full p-2 border rounded-lg bg-white text-xs font-bold" onchange="handleDiasUteisChange(); triggerLivePreview();">
                <option value="">Selecione...</option>
                <option value="10">10</option>
                <option value="15">15</option>
                <option value="25">25</option>
              </select>
            </div>
            <div id="afastRestanteDiasCol" class="hidden">
              <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">Restante (Dias Úteis)</label>
              <input type="text" id="afast_restante_dias" class="w-full p-2 border rounded-lg bg-gray-100 text-xs font-bold" readonly />
            </div>
            <div id="afastRestanteDataCol" class="hidden">
              <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">Data Início do Restante</label>
              <input type="date" id="afast_restante_data_inicio" class="w-full p-2 border rounded-lg bg-white text-xs" onchange="triggerLivePreview()" />
            </div>
          </div>
        </div>

        <div id="afastDisposicaoBox" class="hidden p-3 bg-white border border-gray-200 rounded-xl space-y-3">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">Órgão de Destino</label>
              <input type="text" id="afast_orgao" placeholder="Ex: Secretaria de Saúde" class="w-full p-2 border rounded-lg bg-white text-xs font-bold uppercase" oninput="this.value = this.value.toUpperCase(); triggerLivePreview();" />
            </div>
            <div>
              <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">Publicação no MG</label>
              <input type="date" id="afast_publicacao_disposicao" class="w-full p-2 border rounded-lg bg-white text-xs" onchange="triggerLivePreview()" />
            </div>
          </div>
        </div>

        <!-- Linha 3: Pré-visualização Verde Oficial -->
        <div class="p-3 bg-emerald-50/60 border border-emerald-200 rounded-xl space-y-0.5">
          <p class="text-[10px] font-black uppercase tracking-wider text-emerald-700">PRÉ-VISUALIZAÇÃO:</p>
          <p id="afast_live_preview" class="text-xs text-emerald-800 font-bold italic leading-relaxed">
            <strong class="font-bold not-italic">Pré-visualização:</strong>
          </p>
        </div>

        <!-- Linha 4: Botão Adicionar Outro Registro de Afastamento -->
        <div>
          <button 
            type="button" 
            onclick="addAdditionalAfastamentoRow()"
            class="inline-flex items-center gap-1.5 px-4 py-2 text-white rounded-xl font-bold text-xs shadow-2xs transition cursor-pointer"
            style="background-color: #d97706;"
          >
            <span>+ Adicionar outro registro de afastamento para este servidor</span>
          </button>
        </div>

        <div id="additionalAfastamentosContainer" class="space-y-3"></div>
      </div>
      <?php endif; ?>

      <!-- =================================================================== -->
      <!-- BLOCO 3E: MODELO DE ALTERAÇÃO DE CARGA HORÁRIA                     -->
      <!-- =================================================================== -->
      <?php if ($isCargaHoraria): ?>
      <div class="p-3.5 bg-[#fefce8]/40 border border-amber-200 rounded-2xl space-y-2.5">
        
        <!-- Linha 1: Checkbox Substituição -->
        <div class="flex items-center gap-2">
          <input type="checkbox" id="ch_is_substituicao" class="w-4 h-4 text-blue-600 rounded cursor-pointer" onchange="handleChSubstChange(); triggerLivePreview();" />
          <label for="ch_is_substituicao" class="text-xs font-bold text-blue-800 uppercase cursor-pointer select-none">
            Esta carga horária é em substituição?
          </label>
        </div>

        <!-- Dados do Substituído para Carga Horária -->
        <div id="chSubstituidoBox" class="hidden p-3 bg-blue-100/50 border border-blue-200 rounded-xl space-y-1.5">
          <p class="text-[10px] font-black uppercase text-blue-800">Dados do Servidor Substituído:</p>
          <div class="flex flex-row flex-wrap sm:flex-nowrap gap-2.5 w-full">
            <div class="w-40 shrink-0">
              <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">MASP</label>
              <input type="text" id="ch_subst_masp" placeholder="0.000.000-0" class="w-full p-1.5 border rounded-lg bg-white text-xs font-mono font-bold" oninput="maskMaspInput(this); triggerLivePreview();" />
            </div>
            <div class="w-24 shrink-0">
              <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">Admissão</label>
              <select id="ch_subst_adm" class="w-full p-1.5 border rounded-lg bg-white text-xs font-bold" onchange="triggerLivePreview()">
                <?php for ($a = 1; $a <= 10; $a++): $val = sprintf('%02d', $a); ?>
                  <option value="<?= $val ?>"><?= $val ?></option>
                <?php endfor; ?>
              </select>
            </div>
            <div class="w-36 shrink-0">
              <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">GN Substituição</label>
              <input type="text" id="ch_subst_gn" placeholder="GN" class="w-full p-1.5 border rounded-lg bg-white text-xs font-mono" oninput="triggerLivePreview()" />
            </div>
          </div>
        </div>

        <!-- Linha 2: Tipo de Alteração e Datas (Em Linha Única) -->
        <div class="flex flex-row flex-nowrap gap-2.5 items-end w-full">
          <div class="flex-1 min-w-[200px]">
            <label class="block text-[10px] font-bold uppercase text-gray-700 mb-1 truncate">Tipo de Alteração <span class="text-red-500">*</span></label>
            <select id="ch_tipo_alteracao" class="w-full p-2 border border-gray-200 rounded-xl bg-white text-xs font-bold" onchange="handleChTipoChange(); triggerLivePreview();">
              <option value="">Selecione...</option>
              <option value="Incluir carga horária">Incluir carga horária</option>
              <option value="Alterar carga horária">Alterar carga horária</option>
              <option value="Incluir AEJ">Incluir AEJ</option>
              <option value="Incluir AEC">Incluir AEC</option>
              <option value="Ampliação de carga horária">Ampliação de carga horária</option>
              <option value="Redução de carga horária">Redução de carga horária</option>
              <option value="Dispensa de AEJ">Dispensa de AEJ</option>
              <option value="Dispensa de AEC">Dispensa de AEC</option>
            </select>
          </div>
          <div id="chDataNormalCol" class="w-48 shrink-0">
            <label class="block text-[10px] font-bold uppercase text-gray-700 mb-1">Data da Alteração <span class="text-red-500">*</span></label>
            <input type="date" id="ch_data_alteracao" class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-medium" onchange="triggerLivePreview()" />
          </div>
          <div id="chDataPeriodoSubstCol" class="hidden flex items-center gap-2 shrink-0">
            <div class="w-36">
              <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">Data Início <span class="text-red-500">*</span></label>
              <input type="date" id="ch_data_inicio_subst" class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs" onchange="triggerLivePreview()" />
            </div>
            <div class="w-36">
              <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">Data Fim <span class="text-red-500">*</span></label>
              <input type="date" id="ch_data_fim_subst" class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs" onchange="triggerLivePreview()" />
            </div>
          </div>
        </div>

        <!-- Natureza Dispensa de AEJ (condicional) -->
        <div id="chDispensaAejBox" class="hidden p-2.5 bg-blue-100/60 border border-blue-200 rounded-xl">
          <label class="block text-[10px] font-bold uppercase text-blue-900 mb-1">Natureza da Dispensa de AEJ <span class="text-red-500">*</span></label>
          <select id="ch_natureza_dispensa_aej" class="w-full max-w-xs p-1.5 border rounded-lg bg-white text-xs font-bold" onchange="triggerLivePreview()">
            <option value="">Selecione...</option>
            <?php foreach (['47–02', '47–03', '47–04', '47–06', '47–08', '47–09', '47–10', '47–11', '47–12', '47–13', '47–15', '47–16'] as $nat): ?>
              <option value="<?= $nat ?>"><?= $nat ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <!-- Linha 3: Horas de Carga Horária (RB, EC, AEJ, EC AEJ) em Container Compacto Horizontal -->
        <div class="p-2.5 bg-amber-50/50 border border-amber-200 rounded-xl flex flex-row flex-wrap items-end gap-3 w-full">
          <div class="w-28 shrink-0">
            <label class="block text-[9px] font-bold uppercase text-gray-600 mb-1">RB (HORAS/AULAS)</label>
            <input type="number" id="ch_rb_horas" min="0" placeholder="Horas" class="w-full p-1.5 border border-gray-300 rounded-lg bg-white text-xs font-bold text-center" oninput="triggerLivePreview()" />
          </div>
          <div class="w-28 shrink-0">
            <label class="block text-[9px] font-bold uppercase text-gray-600 mb-1">EC (MÁX 9)</label>
            <input type="number" id="ch_ec_horas" min="0" max="9" placeholder="Horas" class="w-full p-1.5 border border-gray-300 rounded-lg bg-white text-xs font-bold text-center" oninput="handleEcHoursChange(); triggerLivePreview();" />
          </div>
          <div class="w-28 shrink-0">
            <label class="block text-[9px] font-bold uppercase text-gray-600 mb-1">AEJ (HORAS/AULAS)</label>
            <input type="number" id="ch_aej_horas" min="0" placeholder="Horas" class="w-full p-1.5 border border-gray-300 rounded-lg bg-white text-xs font-bold text-center" oninput="handleAejHoursChange(); triggerLivePreview();" />
          </div>
          <div class="w-28 shrink-0">
            <label class="block text-[9px] font-bold uppercase text-gray-600 mb-1">EC AEJ (MÁX 9)</label>
            <input type="number" id="ch_ec_aej_horas" min="0" max="9" placeholder="Horas" class="w-full p-1.5 border border-gray-300 rounded-lg bg-white text-xs font-bold text-center" oninput="handleAejHoursChange(); triggerLivePreview();" />
          </div>

          <div class="flex items-center gap-4 py-1.5 ml-auto shrink-0">
            <label class="flex items-center gap-1.5 cursor-pointer text-xs font-bold text-gray-700 uppercase select-none">
              <input type="checkbox" id="ch_is_excedente" class="w-4 h-4 text-blue-600 rounded cursor-pointer" onchange="handleChExcedenteChange(); triggerLivePreview();" />
              <span>Excedente</span>
            </label>
            <label class="flex items-center gap-1.5 cursor-pointer text-xs font-bold text-gray-700 uppercase select-none">
              <input type="checkbox" id="ch_sem_vinculacao" class="w-4 h-4 text-blue-600 rounded cursor-pointer" onchange="triggerLivePreview()" />
              <span>Sem vinculação financeira</span>
            </label>
          </div>
        </div>

        <!-- Box de datas diferentes para EC e AEJ (condicionais) -->
        <div id="chDataDiffEcBox" class="hidden p-2 bg-gray-50 border rounded-lg">
          <label class="flex items-center gap-1.5 text-[10px] font-bold uppercase text-gray-600 cursor-pointer">
            <input type="checkbox" id="ch_tem_data_dif_ec" onchange="handleTemDataDifEc(); triggerLivePreview();" />
            <span>Informar data diferente para EC</span>
          </label>
          <input type="date" id="ch_data_dif_ec" class="hidden w-full max-w-xs p-1.5 border rounded bg-white text-xs mt-1" onchange="triggerLivePreview()" />
        </div>

        <div id="chDataDiffAejBox" class="hidden p-2 bg-gray-50 border rounded-lg">
          <label class="flex items-center gap-1.5 text-[10px] font-bold uppercase text-gray-600 cursor-pointer">
            <input type="checkbox" id="ch_tem_data_dif_aej" onchange="handleTemDataDifAej(); triggerLivePreview();" />
            <span>Informar data diferente para AEJ / EC da AEJ</span>
          </label>
          <input type="date" id="ch_data_dif_aej" class="hidden w-full max-w-xs p-1.5 border rounded bg-white text-xs mt-1" onchange="triggerLivePreview()" />
        </div>

        <!-- Painel de Excedente (condicional) -->
        <div id="chExcedenteBox" class="hidden p-3 bg-orange-50 border border-orange-200 rounded-xl space-y-2">
          <p class="text-[10px] font-black uppercase text-orange-800">Opções de Excedente:</p>
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
              <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">Tipo de Excedente</label>
              <select id="ch_tipo_excedente" class="w-full p-1.5 border rounded-lg bg-white text-xs font-bold" onchange="triggerLivePreview()">
                <option value="parcial">Excedente Parcial</option>
                <option value="total">Excedente Total</option>
              </select>
            </div>
            <div>
              <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">Complementando em outra?</label>
              <select id="ch_complementando" class="w-full p-1.5 border rounded-lg bg-white text-xs font-bold" onchange="handleChComplementando(); triggerLivePreview();">
                <option value="Não">Não</option>
                <option value="Sim">Sim</option>
              </select>
            </div>
            <div>
              <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">Unidade</label>
              <input type="text" id="ch_unidade_excedente" placeholder="Nome da unidade" class="w-full p-1.5 border rounded-lg bg-white text-xs font-bold uppercase" oninput="this.value = this.value.toUpperCase(); triggerLivePreview();" />
            </div>
          </div>
        </div>

        <!-- Contribuição Previdenciária (condicional e separada para AEC e AEJ) -->
        <div id="chContribuicaoBox" class="hidden p-2.5 bg-blue-50 border border-blue-200 rounded-xl space-y-2.5">
          <div id="chContribuicaoAecBox" class="space-y-1">
            <p class="text-[10px] font-black uppercase text-blue-800">Contribuição Previdenciária — AEC:</p>
            <div class="flex flex-wrap gap-6">
              <label class="flex items-center gap-2 cursor-pointer text-xs font-bold text-gray-700 uppercase select-none">
                <input type="radio" name="ch_contribuicao_aec" value="com" onclick="toggleChContribuicaoAec(this)" />
                <span>Com contribuição previdenciária</span>
              </label>
              <label class="flex items-center gap-2 cursor-pointer text-xs font-bold text-gray-700 uppercase select-none">
                <input type="radio" name="ch_contribuicao_aec" value="sem" onclick="toggleChContribuicaoAec(this)" />
                <span>Sem contribuição previdenciária</span>
              </label>
            </div>
          </div>

          <div id="chContribuicaoAejBox" class="pt-2 border-t border-blue-200/70 space-y-1">
            <p class="text-[10px] font-black uppercase text-blue-800">Contribuição Previdenciária — AEJ:</p>
            <div class="flex flex-wrap gap-6">
              <label class="flex items-center gap-2 cursor-pointer text-xs font-bold text-gray-700 uppercase select-none">
                <input type="radio" name="ch_contribuicao_aej" value="com" onclick="toggleChContribuicaoAej(this)" />
                <span>Com contribuição previdenciária</span>
              </label>
              <label class="flex items-center gap-2 cursor-pointer text-xs font-bold text-gray-700 uppercase select-none">
                <input type="radio" name="ch_contribuicao_aej" value="sem" onclick="toggleChContribuicaoAej(this)" />
                <span>Sem contribuição previdenciária</span>
              </label>
            </div>
          </div>
        </div>

        <div>
          <button 
            type="button" 
            onclick="toggleCargaHorariaTable()"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-bold text-xs transition shadow-2xs"
          >
            <?= icon('plus', 14) ?>
            <span id="btnCargaHorariaLabel">Informar Tabela de Carga Horária</span>
          </button>
        </div>

        <!-- Pré-visualização Verde Oficial -->
        <div class="p-3 bg-green-50 border border-green-200 rounded-xl">
          <p class="text-[10px] font-bold uppercase tracking-wider text-green-700 mb-0.5">Pré-visualização Oficial na Guia:</p>
          <p id="ch_live_preview" class="text-xs text-green-900 font-medium italic leading-relaxed">
            Preencha os campos para visualizar a redação.
          </p>
        </div>
      </div>
      <?php endif; ?>

      <!-- =================================================================== -->
      <!-- BLOCO 3F: OUTRAS SITUAÇÕES                                        -->
      <!-- =================================================================== -->
      <?php if (!$isContratacao && !$isFaltas && !$isMovimentacao && !$isAfastamento && !$isCargaHoraria): ?>
      <div class="space-y-3">
        <label class="block text-[11px] font-bold uppercase text-gray-500 mb-1">Informações Funcionais (Texto Descritivo) <span class="text-red-500">*</span></label>
        <textarea 
          id="rec_info_text" 
          rows="3" 
          placeholder="Ex: Servidor em situação especial conforme documento anexo..."
          class="w-full p-2.5 border border-gray-200 rounded-xl bg-gray-50 focus:bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs"
        ></textarea>
      </div>
      <?php endif; ?>

      <!-- =================================================================== -->
      <!-- BLOCO 4: SUB-TABELA DE CARGA HORÁRIA (CONTRATAÇÕES, CARGA E MOVIMENTAÇÕES) -->
      <!-- =================================================================== -->
      <?php if ($isContratacao || $isCargaHoraria || $isMovimentacao): ?>
      <div id="cargaHorariaTableWrapper" class="hidden p-4 bg-white border border-blue-200 rounded-2xl space-y-3">
        <div class="flex justify-between items-center">
          <h4 class="text-xs sm:text-sm font-bold uppercase text-blue-600 tracking-wide">DADOS DA TABELA DE INFORMAÇÕES</h4>
          <button 
            type="button" 
            onclick="addCargaHorariaRow()"
            class="flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 hover:bg-blue-700 active:scale-[0.98] text-white rounded-lg text-xs font-bold shadow-xs transition cursor-pointer"
          >
            <?= icon('plus', 14) ?>
            <span>Adicionar Linha</span>
          </button>
        </div>

        <div id="cargaHorariaRowsContainer" class="space-y-3">
          <!-- Linhas dinâmicas injetadas via JavaScript em linha única -->
        </div>
      </div>
      <?php endif; ?>



      </div>

      <!-- =================================================================== -->
      <!-- BLOCO 6: FOOTER DO MODAL (SEMPRE FIXO E VISÍVEL)                   -->
      <!-- =================================================================== -->
      <div class="px-5 py-3 bg-gray-50 border-t border-gray-150 flex justify-end gap-3 shrink-0">
        <button 
          type="button" 
          onclick="closeRecordModal()" 
          class="px-5 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-xl font-bold text-xs transition cursor-pointer"
        >
          Cancelar
        </button>
        <button 
          type="submit" 
          id="btnSubmitRecord"
          class="px-6 py-2 bg-blue-600 hover:bg-blue-700 active:scale-[0.98] text-white rounded-xl font-bold text-xs shadow-md shadow-blue-200 transition cursor-pointer"
        >
          Inserir na Guia
        </button>
      </div>

    </form>
  </div>
</div>
