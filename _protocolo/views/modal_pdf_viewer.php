<?php
/**
 * SISAP - Modal de Visualização de PDF, Validação Digital e Carimbo Interativo
 * 100% fiel ao layout original (AppTaxacao / DocumentViewerModal)
 * Suporte a PDF.js, Arrastar e Soltar Carimbo WYSIWYG, QR Code, Observações e Modais de Confirmação
 */

$userRole = $currentUser['role'] ?? 'Escola';
$canEditInspecao = in_array($userRole, ['Administrador', 'Inspetor']);
$canEditTaxacao = in_array($userRole, ['Administrador', 'Taxador', 'Apoio SISAP']);

if (!isset($rawInsp) || !isset($rawTax)) {
    $viewerSettings = getDocument('settings', 'global') ?? [];
    $viewerSettingsData = $viewerSettings['data'] ?? $viewerSettings;
    $rawInsp = $viewerSettingsData['optionsTaxacaoInspecao'] ?? DEFAULT_STRUCTURED_OPTIONS_TAXACAO_INSPECAO;
    $rawTax = $viewerSettingsData['optionsTaxacaoTaxador'] ?? DEFAULT_STRUCTURED_OPTIONS_TAXACAO_TAXADOR;
}

if (!isset($inspecaoOptionsList)) {
    $inspecaoOptionsList = array_values(array_filter(array_map(function($o) {
        return is_array($o) ? ($o['label'] ?? '') : (string)$o;
    }, $rawInsp ?? [])));
}
if (!in_array('Doc. Validado', $inspecaoOptionsList)) {
    array_unshift($inspecaoOptionsList, 'Doc. Validado');
}

if (!isset($taxacaoOptionsList)) {
    $taxacaoOptionsList = array_values(array_filter(array_map(function($o) {
        return is_array($o) ? ($o['label'] ?? '') : (string)$o;
    }, $rawTax ?? [])));
}
if (!in_array('Taxado', $taxacaoOptionsList)) {
    array_unshift($taxacaoOptionsList, 'Taxado');
}

$statusColorEmoji = [
    'green' => '🟢',
    'red' => '🔴',
    'yellow' => '🟡',
    'blue' => '🔵',
    'cyan' => '🔷',
    'orange' => '🟠',
    'purple' => '🟣',
    'gray' => '⚪',
    'indigo' => '🟣'
];
?>

<!-- Scripts de suporte: QRCode, PDF-Lib e PDF.js (Módulo ES com Fallback) -->
<script src="assets/js/qrcode.min.js"></script>
<script src="assets/js/pdf-lib.min.js"></script>
<script type="module">
  try {
    const pdfjsModule = await import('./assets/js/pdf.js');
    window.pdfjsLib = pdfjsModule.pdfjsLib || pdfjsModule;
    if (window.pdfjsLib && window.pdfjsLib.GlobalWorkerOptions) {
      window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'assets/js/pdf.worker.js';
    }
  } catch (err) {
    try {
      const cdnModule = await import('https://cdnjs.cloudflare.com/ajax/libs/pdf.js/4.10.38/pdf.min.mjs');
      window.pdfjsLib = cdnModule.pdfjsLib || cdnModule;
      if (window.pdfjsLib && window.pdfjsLib.GlobalWorkerOptions) {
        window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/4.10.38/pdf.worker.min.mjs';
      }
    } catch (cdnErr) {}
  }
</script>

<!-- ========================================================================= -->
<!-- MODAL DE DIÁLOGO CUSTOMIZADO (ALERTA E CONFIRMAÇÃO EM MODAL ESTILIZADO)   -->
<!-- ========================================================================= -->
<div id="sisapCustomModal" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs transition-opacity animate-fadeIn">
  <div class="bg-white rounded-3xl max-w-md w-full shadow-2xl border border-gray-200 overflow-hidden transform transition-all">
    <div class="p-6 flex items-start gap-4">
      <div id="scmIconContainer" class="w-11 h-11 rounded-2xl flex items-center justify-center shrink-0">
        <!-- Ícone dinâmico -->
      </div>
      <div class="flex-1">
        <h3 id="scmTitle" class="text-base font-black text-gray-900 leading-snug">Aviso</h3>
        <p id="scmMessage" class="text-xs text-gray-600 mt-1.5 whitespace-pre-line leading-relaxed">Mensagem</p>
      </div>
    </div>
    <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex items-center justify-end gap-3">
      <button type="button" id="scmBtnCancel" class="hidden px-4 py-2.5 rounded-xl text-xs font-bold text-gray-600 hover:bg-gray-200 transition">
        Cancelar
      </button>
      <button type="button" id="scmBtnConfirm" class="px-6 py-2.5 rounded-xl text-xs font-black text-white bg-rose-600 hover:bg-rose-700 shadow-md transition active:scale-[0.98]">
        Confirmar
      </button>
    </div>
  </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL PRINCIPAL: VISUALIZADOR DE PDF, VALIDAÇÃO & CARIMBO INTERATIVO      -->
<!-- ========================================================================= -->
<div id="modalPdfViewer" class="hidden fixed inset-0 z-50 bg-black/85 backdrop-blur-xs flex flex-col p-2 sm:p-4 transition-all animate-fadeIn">
  <div class="bg-white rounded-2xl shadow-2xl flex flex-col w-full h-full max-w-[1750px] mx-auto overflow-hidden border border-gray-300">
    
    <!-- BARRA SUPERIOR (HEADER ESCURO IDÊNTICO AO ORIGINAL) -->
    <div class="bg-[#111827] text-white px-4 py-3 flex flex-wrap items-center justify-between gap-3 border-b border-gray-800 shrink-0">
      
      <!-- Informações do Documento -->
      <div class="flex items-center gap-3 min-w-0 flex-1">
        <div class="w-8 h-8 rounded-lg bg-rose-600 flex items-center justify-center font-black text-xs shadow-sm shrink-0">
          DOC
        </div>
        <div class="min-w-0 flex-1">
          <div class="flex items-center gap-2 flex-wrap">
            <span class="text-rose-400 font-black text-sm shrink-0" id="pdfModalDocId">#1</span>
            <span class="text-gray-400 shrink-0">|</span>
            <h2 class="text-sm font-bold text-gray-100" id="pdfModalTitle" title="Documento Oficial">
              Documento Oficial
            </h2>
          </div>
          <p class="text-[11px] text-gray-300 leading-normal" id="pdfModalSubTitle">
            Servidor • MASP • ADM • Escola
          </p>
        </div>
      </div>

      <!-- Paginação Rápida entre Documentos da Tabela -->
      <div class="flex items-center gap-2 bg-gray-900 border border-gray-800 px-3 py-1.5 rounded-xl text-xs">
        <button 
          type="button" 
          onclick="navigateTaxDoc(-1)" 
          id="btnPrevTaxDoc"
          class="p-1 text-gray-400 hover:text-white disabled:opacity-30 disabled:hover:text-gray-400 cursor-pointer transition"
          title="Documento Anterior"
        >
          <?= icon('chevron-left', 16) ?>
        </button>
        <span class="text-gray-300 font-bold text-[11px] px-1" id="taxDocPaginationText">
          1 de 1
        </span>
        <button 
          type="button" 
          onclick="navigateTaxDoc(1)" 
          id="btnNextTaxDoc"
          class="p-1 text-gray-400 hover:text-white disabled:opacity-30 disabled:hover:text-gray-400 cursor-pointer transition"
          title="Próximo Documento"
        >
          <?= icon('chevron-right', 16) ?>
        </button>
      </div>

      <!-- Controles de Visualização Externa, Download e Fechar -->
      <div class="flex items-center gap-2">
        <a 
          id="btnDownloadPdf" 
          href="#" 
          download="documento.pdf"
          class="p-2 bg-gray-800 hover:bg-gray-700 text-gray-300 hover:text-white rounded-xl transition cursor-pointer" 
          title="Baixar arquivo PDF com assinaturas"
        >
          <?= icon('download', 16) ?>
        </a>
        <a 
          id="btnExternalPdf" 
          href="#" 
          target="_blank" 
          rel="noreferrer noopener"
          class="p-2 bg-gray-800 hover:bg-gray-700 text-gray-300 hover:text-white rounded-xl transition cursor-pointer" 
          title="Abrir em Nova Aba"
        >
          <?= icon('external-link', 16) ?>
        </a>
        <button 
          type="button" 
          onclick="closePdfViewer()" 
          class="p-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl transition cursor-pointer shadow-sm"
          title="Fechar Visualizador (ESC)"
        >
          <?= icon('x', 18) ?>
        </button>
      </div>
    </div>

    <!-- CORPO PRINCIPAL DO VISUALIZADOR -->
    <div class="flex-1 flex flex-col lg:flex-row overflow-hidden bg-slate-100">
      
      <!-- COLUNA DA ESQUERDA: WORKSPACE DO PDF & POSICIONAMENTO DA ETIQUETA -->
      <div class="flex-1 flex flex-col h-full overflow-hidden p-2 sm:p-3 bg-slate-200/70">
        <div class="bg-white rounded-xl border border-gray-300 shadow-inner flex-1 flex flex-col overflow-hidden relative">
          
          <!-- TOOLBAR NORMAL: Arquivo, Badges de Status e Recarregar -->
          <div id="pdfNormalToolbar" class="bg-slate-100 border-b border-gray-200 px-3 py-2 flex items-center justify-between gap-3 text-xs text-gray-600 shrink-0">
            <div class="flex items-center gap-2 font-semibold min-w-0 flex-1">
              <span class="text-rose-600 shrink-0"><?= icon('file-text', 14) ?></span>
              <span class="font-mono text-gray-800 text-xs break-all" id="pdfFileNameLabel">arquivo.pdf</span>
            </div>

            <div class="flex items-center gap-3">
              <!-- Badge de Assinatura Gravada -->
              <div id="badgeSignatureStatus" class="hidden">
                <span class="text-[10px] bg-emerald-100 text-emerald-900 border border-emerald-300 px-2 py-0.5 rounded-full font-bold flex items-center gap-1 shadow-2xs">
                  <span class="text-emerald-700"><?= icon('shield-check', 12) ?></span>
                  <span>Assinatura Gravada no PDF</span>
                </span>
              </div>

              <span class="text-[11px] text-gray-400 hidden sm:inline">Visualizador Integrado SISAP</span>

              <button type="button" onclick="reloadPdfViewer()" class="text-[11px] text-blue-600 hover:underline cursor-pointer font-bold">
                Recarregar
              </button>
            </div>
          </div>

          <!-- TOOLBAR DE POSICIONAMENTO INTERATIVO DA ETIQUETA (MODO ATIVO) -->
          <div id="pdfPositioningToolbar" class="hidden bg-slate-900 border-b border-slate-700 px-4 py-2.5 flex flex-wrap items-center justify-between gap-3 text-white shrink-0">
            <div class="flex items-center gap-2">
              <div id="positioningIndicatorDot" class="w-3 h-3 rounded-full bg-rose-400"></div>
              <span class="text-xs font-bold" id="positioningTitleText">
                Posicionando Etiqueta da Taxação SRE
              </span>
              <span class="text-[11px] text-gray-400 hidden sm:inline">
                (Clique ou arraste no documento para definir o local)
              </span>
            </div>

            <!-- Presets de Atalho de Posição Rápida -->
            <div class="flex items-center gap-1.5 text-[11px]">
              <span class="text-gray-400 font-medium mr-1 hidden md:inline">Atalhos:</span>
              <button type="button" onclick="applyPositionPreset('bottom-left')" class="px-2 py-1 bg-slate-800 hover:bg-slate-700 rounded-lg text-gray-200 border border-slate-600 transition cursor-pointer" title="Rodapé Esquerdo">
                Rodapé Esq.
              </button>
              <button type="button" onclick="applyPositionPreset('bottom-right')" class="px-2 py-1 bg-slate-800 hover:bg-slate-700 rounded-lg text-gray-200 border border-slate-600 transition cursor-pointer" title="Rodapé Direito">
                Rodapé Dir.
              </button>
              <button type="button" onclick="applyPositionPreset('top-left')" class="px-2 py-1 bg-slate-800 hover:bg-slate-700 rounded-lg text-gray-200 border border-slate-600 transition cursor-pointer" title="Topo Esquerdo">
                Topo Esq.
              </button>
              <button type="button" onclick="applyPositionPreset('top-right')" class="px-2 py-1 bg-slate-800 hover:bg-slate-700 rounded-lg text-gray-200 border border-slate-600 transition cursor-pointer" title="Topo Direito">
                Topo Dir.
              </button>
              <button type="button" onclick="applyPositionPreset('center')" class="px-2 py-1 bg-slate-800 hover:bg-slate-700 rounded-lg text-gray-200 border border-slate-600 transition cursor-pointer" title="Centro">
                Centro
              </button>
            </div>

            <!-- Paginação de Páginas no Modo Posicionamento -->
            <div id="posPageNav" class="hidden items-center gap-1 bg-slate-800 px-2 py-1 rounded-lg text-xs border border-slate-700">
              <button type="button" onclick="changePdfPage(-1)" id="btnPosPrevPage" class="p-0.5 hover:text-white text-gray-300 disabled:opacity-30 cursor-pointer">
                <?= icon('chevron-left', 14) ?>
              </button>
              <span class="text-gray-300 font-bold text-[11px]">
                Pág <span id="posCurrPageNum" class="text-amber-400 font-black">1</span> de <span id="posTotalPageNum">1</span>
              </span>
              <button type="button" onclick="changePdfPage(1)" id="btnPosNextPage" class="p-0.5 hover:text-white text-gray-300 disabled:opacity-30 cursor-pointer">
                <?= icon('chevron-right', 14) ?>
              </button>
            </div>

            <!-- Botões de Ação do Posicionador -->
            <div class="flex items-center gap-2">
              <button type="button" onclick="cancelPositioningMode()" class="px-3 py-1.5 bg-slate-800 hover:bg-slate-700 text-gray-300 font-bold rounded-xl text-xs border border-slate-600 transition cursor-pointer">
                Cancelar
              </button>
              <button type="button" id="btnConfirmAndSaveStamp" onclick="confirmAndSaveStampPosition()" class="px-4 py-1.5 bg-emerald-600 hover:bg-emerald-500 active:scale-[0.98] text-white font-black rounded-xl text-xs shadow-md transition cursor-pointer flex items-center gap-1.5">
                <?= icon('check', 14) ?>
                <span id="btnConfirmStampLabel">Confirmar e Gravar no Documento</span>
              </button>
            </div>
          </div>

          <!-- MODO 2: VISUALIZAÇÃO PADRÃO DO DOCUMENTO (IFRAME NATIVO DE ALTA DEFINIÇÃO) -->
          <iframe 
            id="pdfIframeViewer" 
            src="about:blank" 
            title="Visualizador de Documento PDF" 
            class="w-full flex-1 border-0 bg-white"
          ></iframe>

          <!-- MODO 1: ÁREA DO CANVAS / WORKSPACE DO PDF PARA POSICIONAMENTO (WYSIWYG) -->
          <div class="hidden flex-1 bg-slate-800/95 overflow-auto p-4 flex justify-center items-start relative select-none" id="pdfScrollArea">
            
            <!-- Indicador de Carregamento -->
            <div id="pdfLoadingIndicator" class="absolute inset-0 z-20 bg-slate-900/70 backdrop-blur-xs flex flex-col items-center justify-center gap-3 text-white">
              <div class="w-10 h-10 border-4 border-rose-500 border-t-transparent rounded-full animate-spin"></div>
              <span class="text-xs font-bold text-gray-200">Renderizando documento em alta fidelidade...</span>
            </div>

            <!-- Page Container Wrapper (Posicionamento Relativo para Carimbos) -->
            <div 
              id="pdfPageWrapper" 
              class="relative bg-white shadow-2xl border border-gray-400 overflow-hidden cursor-crosshair shrink-0 m-auto"
              style="width: 100%; max-width: 1060px; aspect-ratio: 1.414 / 1;"
              onclick="handleWorkspaceCanvasClick(event)"
            >
              <img id="pdfPageImg" class="w-full h-full block pointer-events-none select-none object-fill hidden" alt="Página do PDF" />
              <canvas id="pdfMainCanvas" class="w-full h-full block pointer-events-none select-none" style="display: block; width: 100%; height: 100%;"></canvas>

              <!-- CARIMBO JÁ GRAVADO DA INSPEÇÃO (QUANDO PRESENTE NA PÁGINA) -->
              <div 
                id="existingInspStampOverlay"
                class="hidden absolute pointer-events-none select-none border border-solid shadow-sm z-20"
                style="background-color: #f5faff; border-color: #3359b2; border-width: 1.2px; box-sizing: border-box;"
              >
                <div class="absolute left-0 top-0 bottom-0 w-[5px] bg-[#3359b2]"></div>
                <div class="h-full flex flex-col justify-between pl-2.5 pr-1.5 py-1 font-sans text-left overflow-hidden">
                  <div class="font-bold uppercase tracking-tight truncate leading-none text-[#1f4099] text-[9px]">
                    VALIDACAO DIGITAL - INSPECAO ESCOLAR
                  </div>
                  <div class="truncate leading-none text-[#1a1a1a] text-[8.5px]">
                    Assinado por: <span id="existInspUser" class="font-semibold">-</span>
                  </div>
                  <div class="truncate leading-none text-[#404040] text-[8px]">
                    MASP: <span id="existInspMasp">-</span> | Data: <span id="existInspDate">-</span>
                  </div>
                  <div class="font-bold truncate leading-none text-[#1f7340] text-[8px]">
                    Status: <span id="existInspStatus">-</span> | Cod: <span id="existInspCode">-</span>
                  </div>
                </div>
              </div>

              <!-- CARIMBO JÁ GRAVADO DA TAXAÇÃO (QUANDO PRESENTE NA PÁGINA) -->
              <div 
                id="existingTaxStampOverlay"
                class="hidden absolute pointer-events-none select-none border border-solid shadow-sm z-20"
                style="background-color: #fff5f7; border-color: #bf2640; border-width: 1.2px; box-sizing: border-box;"
              >
                <div class="absolute left-0 top-0 bottom-0 w-[5px] bg-[#bf2640]"></div>
                <div class="h-full flex flex-col justify-between pl-2.5 pr-1.5 py-1 font-sans text-left overflow-hidden">
                  <div class="font-bold uppercase tracking-tight truncate leading-none text-[#a61a33] text-[9px]">
                    VALIDACAO DIGITAL - TAXACAO SRE JANUARIA
                  </div>
                  <div class="truncate leading-none text-[#1a1a1a] text-[8.5px]">
                    Taxado por: <span id="existTaxUser" class="font-semibold">-</span>
                  </div>
                  <div class="truncate leading-none text-[#404040] text-[8px]">
                    MASP: <span id="existTaxMasp">-</span> | Data: <span id="existTaxDate">-</span>
                  </div>
                  <div class="font-bold truncate leading-none text-[#a61a33] text-[8px]">
                    Status: <span id="existTaxStatus">-</span> | Cod: <span id="existTaxCode">-</span>
                  </div>
                </div>
              </div>

              <!-- CARIMBO FLUTUANTE ARRASTÁVEL ATIVO (100% FIEL AO PDF GRAVADO) -->
              <div 
                id="activeDraggableStamp"
                class="hidden absolute cursor-move select-none shadow-2xl border border-solid transition-shadow ring-2 ring-amber-400 z-30"
                style="touch-action: none; box-sizing: border-box;"
                title="Clique e arraste para posicionar o carimbo onde desejar"
                onpointerdown="handleStampPointerDown(event)"
              >
                <!-- Faixa lateral esquerda de destaque -->
                <div id="activeStampColorBar" class="absolute left-0 top-0 bottom-0 w-[5px] bg-[#bf2640]"></div>

                <!-- Conteúdo do Carimbo Oficial -->
                <div class="h-full flex flex-col justify-between pl-2.5 pr-1.5 py-1 font-sans text-left overflow-hidden">
                  <div id="activeStampHeader" class="font-bold uppercase tracking-tight truncate leading-none text-[9px] text-[#a61a33]">
                    VALIDACAO DIGITAL - TAXACAO SRE JANUARIA
                  </div>
                  <div class="truncate leading-none text-[#1a1a1a] text-[8.5px]">
                    <span id="activeStampActionVerb">Taxado por: </span>
                    <span id="activeStampUser" class="font-semibold"><?= htmlspecialchars($currentUser['name']) ?></span>
                  </div>
                  <div class="truncate leading-none text-[#404040] text-[8px]">
                    MASP: <span id="activeStampMasp"><?= htmlspecialchars($currentUser['masp'] ?? '-') ?></span> | Data: <span id="activeStampDate"><?= date('d/m/Y') ?></span>
                  </div>
                  <div class="font-bold truncate leading-none flex items-center justify-between text-[8px]">
                    <span id="activeStampStatus" class="truncate text-[#a61a33]">Status: Taxado</span>
                    <span id="activeStampCoordsPill" class="opacity-80 font-mono ml-1 shrink-0 text-[7.5px] bg-black/5 px-1 rounded">50% x 85%</span>
                  </div>
                </div>
              </div>

            </div>
          </div>

        </div>
      </div>

      <!-- COLUNA DA DIREITA: PAINEL LATERAL DE VALIDAÇÃO, OBSERVAÇÕES E DETALHES -->
      <div class="w-full lg:w-[440px] xl:w-[480px] bg-white border-l border-gray-200 flex flex-col h-full shadow-lg shrink-0">
        
        <!-- ABAS DE NAVEGAÇÃO DO PAINEL LATERAL -->
        <div class="flex border-b border-gray-200 bg-gray-50/80 px-2 pt-2 gap-1 shrink-0">
          <button 
            type="button" 
            onclick="switchSideTab('validacao')" 
            id="tabBtnValidacao"
            class="flex-1 py-2.5 px-3 text-xs font-bold rounded-t-xl transition-all flex items-center justify-center gap-1.5 bg-white text-rose-700 border-t-2 border-rose-600 shadow-xs cursor-pointer"
          >
            <?= icon('stamp', 15) ?>
            <span>Validação & Chancela</span>
          </button>
          <button 
            type="button" 
            onclick="switchSideTab('observacoes')" 
            id="tabBtnObservacoes"
            class="flex-1 py-2.5 px-3 text-xs font-bold rounded-t-xl transition-all flex items-center justify-center gap-1.5 text-gray-500 hover:text-gray-800 cursor-pointer"
          >
            <?= icon('message-square', 15) ?>
            <span>Observações (<span id="sideObsCount">0</span>)</span>
          </button>
          <button 
            type="button" 
            onclick="switchSideTab('detalhes')" 
            id="tabBtnDetalhes"
            class="py-2.5 px-3 text-xs font-bold rounded-t-xl transition-all flex items-center justify-center gap-1.5 text-gray-500 hover:text-gray-800 cursor-pointer"
            title="Detalhes do Documento"
          >
            <?= icon('info', 15) ?>
          </button>
        </div>

        <!-- CONTEÚDO DAS ABAS -->
        <div class="flex-1 overflow-y-auto p-4 space-y-5">
          
          <!-- ========================================== -->
          <!-- ABA 1: VALIDAÇÃO & CHANCELA DIGITAL        -->
          <!-- ========================================== -->
          <div id="sideTabValidacao" class="space-y-4">
            
            <!-- SEÇÃO 1: INSPEÇÃO ESCOLAR -->
            <div class="border border-indigo-200/80 rounded-2xl p-4 bg-gradient-to-b from-indigo-50/40 to-white shadow-xs space-y-3">
              <div class="flex items-center justify-between pb-2 border-b border-indigo-100">
                <div class="flex items-center gap-2">
                  <div class="w-7 h-7 rounded-lg bg-indigo-600 text-white flex items-center justify-center font-black text-xs">
                    INSP
                  </div>
                  <div>
                    <h3 class="text-xs font-black text-indigo-950 uppercase tracking-wide">
                      Inspeção Escolar
                    </h3>
                    <p class="text-[10px] text-indigo-700">Conferência e Análise da Escola</p>
                  </div>
                </div>
                <span id="badgeInspAuthPill" class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300">
                  Aguardando Análise
                </span>
              </div>

              <!-- CHANCELA GRAVADA DA INSPEÇÃO (QUANDO ASSINADO) -->
              <div id="cardInspSigned" class="hidden bg-emerald-50/70 border border-emerald-200 rounded-xl p-3.5 space-y-2.5">
                <div class="flex items-start justify-between gap-2">
                  <div class="flex items-center gap-2 text-emerald-800 font-bold text-xs">
                    <span class="text-emerald-600"><?= icon('shield-check', 16) ?></span>
                    <span id="titleInspSignedCard">CHANCELA GRAVADA NO PDF</span>
                  </div>
                  <div id="qrCodeInspContainer" class="p-1 bg-white border border-emerald-200 rounded shrink-0"></div>
                </div>

                <div class="text-[11px] space-y-1 text-slate-800">
                  <p><strong>Inspetor(a):</strong> <span id="infoInspName">-</span></p>
                  <p><strong>MASP:</strong> <span id="infoInspMasp">-</span> | <strong>Data:</strong> <span id="infoInspDate">-</span></p>
                  <p><strong>Status:</strong> <span id="infoInspStatus" class="font-bold text-emerald-700">-</span></p>
                  <p id="rowInspHash" class="text-[10px] text-gray-400 font-mono">Cód: <span id="infoInspHash">-</span></p>
                </div>

                <?php if ($canEditInspecao): ?>
                <div class="flex gap-2 pt-2 border-t border-emerald-200">
                  <button 
                    type="button" 
                    id="btnInspReposition"
                    onclick="openPositioningFor('insp')" 
                    class="flex-1 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-[11px] rounded-lg transition flex items-center justify-center gap-1 cursor-pointer"
                  >
                    <?= icon('move', 13) ?>
                    <span>Reposicionar Etiqueta</span>
                  </button>
                  <button 
                    type="button" 
                    onclick="removeSignature('insp')" 
                    class="py-1.5 px-2.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-[11px] rounded-lg transition cursor-pointer"
                    title="Retirar validação do documento"
                  >
                    Retirar Validação
                  </button>
                </div>
                <?php endif; ?>
              </div>

              <!-- FORMULÁRIO DE SELEÇÃO E VALIDAÇÃO DA INSPEÇÃO -->
              <div id="formInspNotSigned" class="space-y-2.5">
                <?php if ($canEditInspecao): ?>
                  <div>
                    <div class="flex items-center justify-between mb-1">
                      <label class="block font-bold uppercase text-gray-500 text-[10px]">Opção de Validação da Inspeção</label>
                      <span class="text-[9px] font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 px-1.5 py-0.5 rounded-full">Exclusivo PDF</span>
                    </div>
                    <select id="selectInspecaoStatus" onchange="toggleInspStampButtons(this.value)" class="w-full p-2 border border-indigo-300 rounded-xl bg-indigo-50/50 text-indigo-950 font-black text-xs outline-none cursor-pointer" title="Selecione a opção de validação da Inspeção">
                      <option value="" selected>⚪ Aguardando Análise</option>
                      <?php foreach ($inspecaoOptionsList as $opt): ?>
                        <option value="<?= htmlspecialchars($opt) ?>"><?= htmlspecialchars($opt) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <p id="hintInspStampPending" class="text-[10px] text-gray-500 mt-1 leading-tight flex items-center gap-1">
                      <?= icon('info', 12) ?>
                      <span>Selecione uma opção de validação acima para prosseguir.</span>
                    </p>
                    <p id="hintInspStampUnlocked" class="text-[10px] text-emerald-700 mt-1 leading-tight hidden flex items-center gap-1">
                      <?= icon('check-circle-2', 12) ?>
                      <span>Opção <strong>"Doc. Validado"</strong>: carimbo de validação liberado para posicionar no PDF.</span>
                    </p>
                    <p id="hintInspStampLocked" class="text-[10px] text-amber-700 mt-1 leading-tight hidden flex items-center gap-1">
                      <?= icon('info', 12) ?>
                      <span>Carimbo liberado apenas para <strong>"Doc. Validado"</strong>. Clique abaixo para salvar a validação no documento.</span>
                    </p>
                  </div>
                  <button 
                    type="button" 
                    id="btnInspStamp"
                    onclick="openPositioningFor('insp')"
                    class="w-full py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl font-bold text-xs transition shadow-xs flex items-center justify-center gap-1.5 cursor-pointer hidden"
                  >
                    <?= icon('stamp', 14) ?>
                    <span>Posicionar Carimbo no PDF</span>
                  </button>
                  <button 
                    type="button" 
                    id="btnInspSaveNoStamp"
                    onclick="saveStatusWithoutStamp('insp')"
                    class="w-full py-2 bg-slate-800 hover:bg-slate-900 text-white rounded-xl font-bold text-xs transition shadow-xs flex items-center justify-center gap-1.5 cursor-pointer hidden"
                  >
                    <?= icon('check', 14) ?>
                    <span>Salvar Validação no Documento</span>
                  </button>
                <?php else: ?>
                  <p class="text-xs text-gray-400 italic py-1">Apenas Inspetores e Administradores podem validar esta seção.</p>
                <?php endif; ?>
              </div>

            </div>

            <!-- SEÇÃO 2: TAXAÇÃO SRE JANUÁRIA (DIPE) -->
            <div class="border border-rose-200/80 rounded-2xl p-4 bg-gradient-to-b from-rose-50/40 to-white shadow-xs space-y-3">
              <div class="flex items-center justify-between pb-2 border-b border-rose-100">
                <div class="flex items-center gap-2">
                  <div class="w-7 h-7 rounded-lg bg-rose-600 text-white flex items-center justify-center font-black text-xs">
                    TAX
                  </div>
                  <div>
                    <h3 class="text-xs font-black text-rose-950 uppercase tracking-wide">
                      Taxação Oficial (DIPE)
                    </h3>
                    <p class="text-[10px] text-rose-700">Diretoria de Pessoal • SRE Januária</p>
                  </div>
                </div>
                <span id="badgeTaxAuthPill" class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300">
                  Aguardando Análise
                </span>
              </div>

              <!-- CHANCELA GRAVADA DA TAXAÇÃO (QUANDO ASSINADO) -->
              <div id="cardTaxSigned" class="hidden bg-rose-50/70 border border-rose-200 rounded-xl p-3.5 space-y-2.5">
                <div class="flex items-start justify-between gap-2">
                  <div class="flex items-center gap-2 text-rose-800 font-bold text-xs">
                    <span class="text-rose-600"><?= icon('shield-check', 16) ?></span>
                    <span id="titleTaxSignedCard">CHANCELA GRAVADA NO PDF</span>
                  </div>
                  <div id="qrCodeTaxContainer" class="p-1 bg-white border border-rose-200 rounded shrink-0"></div>
                </div>

                <div class="text-[11px] space-y-1 text-slate-800">
                  <p><strong>Taxador(a):</strong> <span id="infoTaxName">-</span></p>
                  <p><strong>MASP:</strong> <span id="infoTaxMasp">-</span> | <strong>Data:</strong> <span id="infoTaxDate">-</span></p>
                  <p><strong>Status:</strong> <span id="infoTaxStatus" class="font-bold text-rose-700">-</span></p>
                  <p id="rowTaxHash" class="text-[10px] text-gray-400 font-mono">Cód: <span id="infoTaxHash">-</span></p>
                </div>

                <?php if ($canEditTaxacao): ?>
                <div class="flex gap-2 pt-2 border-t border-rose-200">
                  <button 
                    type="button" 
                    id="btnTaxReposition"
                    onclick="openPositioningFor('tax')" 
                    class="flex-1 py-1.5 bg-rose-600 hover:bg-rose-700 text-white font-bold text-[11px] rounded-lg transition flex items-center justify-center gap-1 cursor-pointer"
                  >
                    <?= icon('move', 13) ?>
                    <span>Reposicionar Etiqueta</span>
                  </button>
                  <button 
                    type="button" 
                    onclick="removeSignature('tax')" 
                    class="py-1.5 px-2.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-[11px] rounded-lg transition cursor-pointer"
                    title="Retirar validação do documento"
                  >
                    Retirar Validação
                  </button>
                </div>
                <?php endif; ?>
              </div>

              <!-- FORMULÁRIO DE SELEÇÃO E VALIDAÇÃO DA TAXAÇÃO -->
              <div id="formTaxNotSigned" class="space-y-2.5">
                <?php if ($canEditTaxacao): ?>
                  <div>
                    <div class="flex items-center justify-between mb-1">
                      <label class="block font-bold uppercase text-gray-500 text-[10px]">Opção de Validação da Taxação</label>
                      <span class="text-[9px] font-bold text-rose-700 bg-rose-50 border border-rose-200 px-1.5 py-0.5 rounded-full">Exclusivo PDF</span>
                    </div>
                    <?php
                      $availableTaxOptions = ($userRole === 'Apoio SISAP') ? ['PASEP Gerado'] : $taxacaoOptionsList;
                    ?>
                    <select id="selectTaxacaoStatus" onchange="toggleTaxStampButtons(this.value)" class="w-full p-2 border border-rose-300 rounded-xl bg-rose-50/50 text-rose-950 font-black text-xs outline-none cursor-pointer" title="Selecione a opção de validação da Taxação">
                      <option value="" selected>⚪ Aguardando Análise</option>
                      <?php foreach ($availableTaxOptions as $opt): ?>
                        <option value="<?= htmlspecialchars($opt) ?>"><?= htmlspecialchars($opt) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <p id="hintTaxStampPending" class="text-[10px] text-gray-500 mt-1 leading-tight flex items-center gap-1">
                      <?= icon('info', 12) ?>
                      <span>Selecione uma opção de validação acima para prosseguir.</span>
                    </p>
                    <p id="hintTaxStampUnlocked" class="text-[10px] text-emerald-700 mt-1 leading-tight hidden flex items-center gap-1">
                      <?= icon('check-circle-2', 12) ?>
                      <span>Opção <strong>"Taxado"</strong>: carimbo de validação liberado para posicionar no PDF.</span>
                    </p>
                    <p id="hintTaxStampLocked" class="text-[10px] text-amber-700 mt-1 leading-tight hidden flex items-center gap-1">
                      <?= icon('info', 12) ?>
                      <span>Carimbo liberado apenas para <strong>"Taxado"</strong>. Clique abaixo para salvar a validação no documento.</span>
                    </p>
                  </div>
                  <button 
                    type="button" 
                    id="btnTaxStamp"
                    onclick="openPositioningFor('tax')"
                    class="w-full py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold text-xs transition shadow-xs flex items-center justify-center gap-1.5 cursor-pointer hidden"
                  >
                    <?= icon('stamp', 14) ?>
                    <span>Posicionar Carimbo no PDF</span>
                  </button>
                  <button 
                    type="button" 
                    id="btnTaxSaveNoStamp"
                    onclick="saveStatusWithoutStamp('tax')"
                    class="w-full py-2 bg-slate-800 hover:bg-slate-900 text-white rounded-xl font-bold text-xs transition shadow-xs flex items-center justify-center gap-1.5 cursor-pointer hidden"
                  >
                    <?= icon('check', 14) ?>
                    <span>Salvar Validação no Documento</span>
                  </button>
                <?php else: ?>
                  <p class="text-xs text-gray-400 italic py-1">Apenas Taxadores e Administradores podem validar esta seção.</p>
                <?php endif; ?>
              </div>

            </div>

          </div>

          <!-- ========================================== -->
          <!-- ABA 2: OBSERVAÇÕES & NOTAS COMPLEMENTARES  -->
          <!-- ========================================== -->
          <div id="sideTabObservacoes" class="hidden flex flex-col h-full space-y-3">
            <div class="flex-1 overflow-y-auto space-y-2.5 pr-1" id="obsListArea">
              <!-- Renderizado dinamicamente via JS -->
            </div>

            <!-- Formulário de Envio de Observação com Menções (@) -->
            <div class="pt-3 border-t border-gray-200 flex flex-col gap-2 relative">
              <div class="relative">
                <textarea 
                  id="inputNewObservation" 
                  rows="2" 
                  placeholder="Digite uma observação... Digite @ para notificar um usuário"
                  class="w-full p-2.5 border border-gray-200 rounded-xl text-xs outline-none focus:ring-2 focus:ring-rose-500 font-medium transition"
                  oninput="handleObservationInput(event)"
                  onkeydown="handleObservationKeydown(event)"
                ></textarea>

                <!-- Menu Autocomplete Flutuante de Menções (@) -->
                <div 
                  id="mentionDropdown" 
                  class="hidden absolute bottom-full left-0 right-0 mb-1.5 max-h-56 bg-white border border-gray-200 rounded-2xl shadow-2xl z-50 overflow-hidden flex flex-col animate-fadeIn"
                >
                  <div class="px-3 py-1.5 bg-gray-50 border-b border-gray-150 flex items-center justify-between text-[10px] font-black text-gray-500 uppercase tracking-wider">
                    <span class="flex items-center gap-1">
                      <span class="text-rose-600 font-extrabold">@</span> Usuários da Escola & Equipe
                    </span>
                    <span class="text-[9px] font-normal text-gray-400">Esc / Setas / Enter</span>
                  </div>
                  <div id="mentionDropdownList" class="overflow-y-auto divide-y divide-gray-100 flex-1 max-h-48 text-xs">
                    <!-- Usuários carregados dinamicamente -->
                  </div>
                </div>
              </div>

              <!-- Chips de Usuários Marcados para Notificação -->
              <div id="mentionedChipsContainer" class="hidden flex flex-wrap gap-1.5 items-center">
                <span class="text-[10px] text-gray-400 font-bold uppercase tracking-tight">Notificar:</span>
                <div id="mentionedChipsList" class="flex flex-wrap gap-1"></div>
              </div>

              <div class="flex items-center justify-between">
                <span class="text-[10px] text-gray-400 font-medium">Digite <strong class="text-rose-600">@</strong> para marcar</span>
                <button 
                  type="button" 
                  onclick="sendObservation()" 
                  id="btnSendObs"
                  class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs rounded-xl shadow-xs transition flex items-center gap-1.5 cursor-pointer active:scale-[0.98]"
                >
                  <?= icon('send', 13) ?>
                  <span>Enviar Observação</span>
                </button>
              </div>
            </div>
          </div>

          <!-- ========================================== -->
          <!-- ABA 3: DETALHES DO DOCUMENTO               -->
          <!-- ========================================== -->
          <div id="sideTabDetalhes" class="hidden space-y-3 text-xs">
            <div class="p-3 bg-gray-50 border border-gray-200 rounded-xl space-y-2">
              <div>
                <span class="text-[10px] font-bold text-gray-400 uppercase block">Escola</span>
                <span class="font-bold text-gray-900" id="detailEscola">-</span>
              </div>
              <div class="grid grid-cols-2 gap-2">
                <div>
                  <span class="text-[10px] font-bold text-gray-400 uppercase block">Código</span>
                  <span class="font-mono font-bold text-gray-800" id="detailCodigo">-</span>
                </div>
                <div>
                  <span class="text-[10px] font-bold text-gray-400 uppercase block">Data Envio</span>
                  <span class="font-bold text-gray-800" id="detailDataHora">-</span>
                </div>
              </div>
            </div>

            <div class="p-3 bg-gray-50 border border-gray-200 rounded-xl space-y-2">
              <div>
                <span class="text-[10px] font-bold text-gray-400 uppercase block">Servidor</span>
                <span class="font-black text-gray-950 uppercase" id="detailServidor">-</span>
              </div>
              <div class="grid grid-cols-2 gap-2">
                <div>
                  <span class="text-[10px] font-bold text-gray-400 uppercase block">MASP</span>
                  <span class="font-mono font-bold text-gray-800" id="detailMasp">-</span>
                </div>
                <div>
                  <span class="text-[10px] font-bold text-gray-400 uppercase block">ADM</span>
                  <span class="font-bold text-gray-800" id="detailAdm">-</span>
                </div>
              </div>
            </div>

            <div class="p-3 bg-gray-50 border border-gray-200 rounded-xl space-y-2">
              <div>
                <span class="text-[10px] font-bold text-gray-400 uppercase block">Tipo de Documento</span>
                <span class="font-bold text-rose-900" id="detailTipoDoc">-</span>
              </div>
              <div>
                <span class="text-[10px] font-bold text-gray-400 uppercase block">E-mail Remetente</span>
                <span class="font-mono text-gray-700" id="detailEmail">-</span>
              </div>
              <div>
                <span class="text-[10px] font-bold text-gray-400 uppercase block">Anotações da Escola</span>
                <p class="text-gray-700 italic whitespace-pre-line" id="detailObs">-</p>
              </div>
            </div>
          </div>

        </div>

      </div>

    </div>

  </div>
</div>

<!-- ========================================================================= -->
<!-- JAVASCRIPT DO VISUALIZADOR, NAVEGAÇÃO, DRAG & DROP E VALIDAÇÃO DIGITAL    -->
<!-- ========================================================================= -->
<script>
// Helper para garantir carregamento seguro do PDF.js ES Module
async function ensurePdfJsLib() {
  if (window.pdfjsLib && window.pdfjsLib.getDocument) {
    return window.pdfjsLib;
  }
  try {
    const mod = await import('./assets/js/pdf.js');
    window.pdfjsLib = mod.pdfjsLib || mod;
    if (window.pdfjsLib && window.pdfjsLib.GlobalWorkerOptions) {
      window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'assets/js/pdf.worker.js';
    }
    return window.pdfjsLib;
  } catch (err) {
    console.warn('Falha ao importar pdf.js local, tentando CDN:', err);
    try {
      const cdnMod = await import('https://cdnjs.cloudflare.com/ajax/libs/pdf.js/4.10.38/pdf.min.mjs');
      window.pdfjsLib = cdnMod.pdfjsLib || cdnMod;
      if (window.pdfjsLib && window.pdfjsLib.GlobalWorkerOptions) {
        window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/4.10.38/pdf.worker.min.mjs';
      }
      return window.pdfjsLib;
    } catch (cdnErr) {
      console.error('Falha ao carregar pdf.js via CDN:', cdnErr);
      return null;
    }
  }
}

// Dados do Usuário e Estado do Visualizador
window.CURRENT_USER = <?= json_encode($currentUser, JSON_UNESCAPED_UNICODE) ?>;
window.CAN_EDIT_INSPECAO = <?= $canEditInspecao ? 'true' : 'false' ?>;
window.CAN_EDIT_TAXACAO = <?= $canEditTaxacao ? 'true' : 'false' ?>;
window.CURRENT_SESSION_TOKEN = <?= json_encode($_SESSION['sisap_token'] ?? ($_COOKIE['sisap_token'] ?? '')) ?>;

function resolveValidationUserMeta(userKey, sigObj, explicitMasp) {
  const key = (userKey || '').trim().toLowerCase();
  const dirEntry = (window.USERS_DIRECTORY && window.USERS_DIRECTORY[key]) || null;
  let userName = sigObj?.userName || dirEntry?.name || userKey || '';
  let masp = explicitMasp || sigObj?.masp || dirEntry?.masp || '';
  let role = sigObj?.role || dirEntry?.role || '';
  
  if (!masp && window.CURRENT_USER) {
    const curLogin = (window.CURRENT_USER.login || '').toLowerCase();
    const curName = (window.CURRENT_USER.name || '').toLowerCase();
    const curEmail = (window.CURRENT_USER.email || '').toLowerCase();
    if (key === curLogin || key === curName || key === curEmail) {
      if (window.CURRENT_USER.masp) masp = window.CURRENT_USER.masp;
      if (!userName && window.CURRENT_USER.name) userName = window.CURRENT_USER.name;
      if (!role && window.CURRENT_USER.role) role = window.CURRENT_USER.role;
    }
  }
  return { userName, masp: masp || '-', role };
}

let activePdfDoc = null;
let currentPdfObj = null;
let currentPdfPage = 1;
let totalPdfPages = 1;
let pdfZoomScale = 1.15;
let pageMetaList = []; // Metas de cada página (ptWidth, ptHeight)

// Modo Interativo de Posicionamento da Etiqueta
let positioningTarget = null; // 'insp' ou 'tax'
let activeSignPage = 0; // 0-based
let stampPos = { left: 50, top: 85 };
let isDraggingStamp = false;
let dragOffset = { xPct: 0, yPct: 0 };

// Dimensões do Carimbo em pontos PDF (físico 270 x 48 pt)
const STAMP_PT_WIDTH = 270;
const STAMP_PT_HEIGHT = 48;

// =========================================================================
// SISTEMA DE DIÁLOGO MODAL CUSTOMIZADO (SUBSTITUI ALERT E CONFIRM)
// =========================================================================
function showAppAlert(message, title = 'Informação', type = 'info') {
  if (window.showAppAlert && window.showAppAlert !== showAppAlert) {
    return window.showAppAlert(message, title, type);
  }
  return new Promise((resolve) => {
    const modal = document.getElementById('sisapCustomModal');
    if (!modal) {
      alert(message);
      resolve();
      return;
    }
    const card = document.getElementById('sisapCustomModalCard');
    const badge = document.getElementById('scmModuleBadge');
    const titleEl = document.getElementById('scmTitle');
    const msgEl = document.getElementById('scmMessage');
    const iconContainer = document.getElementById('scmIconContainer');
    const btnCancel = document.getElementById('scmBtnCancel');
    const btnConfirm = document.getElementById('scmBtnConfirm');
    const btnClose = document.getElementById('scmBtnClose');

    const theme = (typeof window.getAppModuleTheme === 'function') 
      ? window.getAppModuleTheme() 
      : { label: 'App Taxação', badgeClass: 'bg-rose-50 text-rose-700 border-rose-200', btnConfirmClass: 'bg-rose-600 hover:bg-rose-700 shadow-rose-200 text-white', iconDefaultBg: 'bg-rose-50 text-rose-600 border border-rose-100' };

    if (badge) {
      badge.className = `inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider border ${theme.badgeClass}`;
      badge.innerHTML = `<span class="w-1.5 h-1.5 rounded-full bg-current"></span> ${theme.label}`;
    }

    titleEl.innerText = title;
    msgEl.innerText = String(message || '');
    btnCancel.classList.add('hidden');
    btnConfirm.innerText = 'OK';

    if (type === 'success') {
      iconContainer.className = 'w-12 h-12 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0 border border-emerald-100';
      btnConfirm.className = 'px-6 py-2 rounded-xl text-xs font-black text-white bg-emerald-600 hover:bg-emerald-700 shadow-md shadow-emerald-200 transition active:scale-[0.98] cursor-pointer';
      iconContainer.innerHTML = '<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>';
    } else if (type === 'error' || type === 'danger') {
      iconContainer.className = 'w-12 h-12 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0 border border-rose-100';
      btnConfirm.className = 'px-6 py-2 rounded-xl text-xs font-black text-white bg-rose-600 hover:bg-rose-700 shadow-md shadow-rose-200 transition active:scale-[0.98] cursor-pointer';
      iconContainer.innerHTML = '<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" stroke-width="2"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 8v4m0 4h.01"/></svg>';
    } else if (type === 'warning') {
      iconContainer.className = 'w-12 h-12 rounded-2xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0 border border-amber-100';
      btnConfirm.className = 'px-6 py-2 rounded-xl text-xs font-black text-white bg-amber-600 hover:bg-amber-700 shadow-md shadow-amber-200 transition active:scale-[0.98] cursor-pointer';
      iconContainer.innerHTML = '<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>';
    } else {
      iconContainer.className = `w-12 h-12 rounded-2xl ${theme.iconDefaultBg} flex items-center justify-center shrink-0`;
      btnConfirm.className = `px-6 py-2 rounded-xl text-xs font-black ${theme.btnConfirmClass} shadow-md transition active:scale-[0.98] cursor-pointer`;
      iconContainer.innerHTML = theme.iconSvg || '<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" stroke-width="2"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16v-4m0-4h.01"/></svg>';
    }

    const closeHandler = () => {
      btnConfirm.removeEventListener('click', closeHandler);
      if (btnClose) btnClose.removeEventListener('click', closeHandler);
      if (card) {
        card.classList.remove('scale-100', 'opacity-100');
        card.classList.add('scale-95', 'opacity-0');
      }
      setTimeout(() => {
        modal.classList.add('hidden');
        resolve();
      }, 150);
    };

    btnConfirm.addEventListener('click', closeHandler, { once: true });
    if (btnClose) btnClose.addEventListener('click', closeHandler, { once: true });

    modal.classList.remove('hidden');
    if (card) {
      requestAnimationFrame(() => {
        card.classList.remove('scale-95', 'opacity-0');
        card.classList.add('scale-100', 'opacity-100');
        btnConfirm.focus();
      });
    }
  });
}

function showAppConfirm(message, title = 'Confirmação', type = 'warning', confirmText = 'Confirmar', cancelText = 'Cancelar') {
  const validTypes = ['danger', 'warning', 'success', 'info', 'primary', 'default'];
  if (type && !validTypes.includes(type)) {
    cancelText = confirmText || 'Cancelar';
    confirmText = type;
    type = 'warning';
  }
  if (window.showAppConfirm && window.showAppConfirm !== showAppConfirm) {
    return window.showAppConfirm(message, title, type, confirmText, cancelText);
  }
  return new Promise((resolve) => {
    const modal = document.getElementById('sisapCustomModal');
    if (!modal) {
      resolve(confirm(message));
      return;
    }
    const card = document.getElementById('sisapCustomModalCard');
    const badge = document.getElementById('scmModuleBadge');
    const titleEl = document.getElementById('scmTitle');
    const msgEl = document.getElementById('scmMessage');
    const iconContainer = document.getElementById('scmIconContainer');
    const btnCancel = document.getElementById('scmBtnCancel');
    const btnConfirm = document.getElementById('scmBtnConfirm');
    const btnClose = document.getElementById('scmBtnClose');

    const theme = (typeof window.getAppModuleTheme === 'function') 
      ? window.getAppModuleTheme() 
      : { label: 'App Taxação', badgeClass: 'bg-rose-50 text-rose-700 border-rose-200', btnConfirmClass: 'bg-rose-600 hover:bg-rose-700 shadow-rose-200 text-white', iconDefaultBg: 'bg-rose-50 text-rose-600 border border-rose-100' };

    if (badge) {
      badge.className = `inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider border ${theme.badgeClass}`;
      badge.innerHTML = `<span class="w-1.5 h-1.5 rounded-full bg-current"></span> ${theme.label}`;
    }

    titleEl.innerText = title;
    msgEl.innerText = String(message || '');
    btnCancel.innerText = cancelText;
    btnConfirm.innerText = confirmText;
    btnCancel.classList.remove('hidden');

    if (type === 'danger') {
      iconContainer.className = 'w-12 h-12 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0 border border-rose-100';
      btnConfirm.className = 'px-5 py-2 rounded-xl text-xs font-black text-white bg-rose-600 hover:bg-rose-700 shadow-md shadow-rose-200 transition active:scale-[0.98] cursor-pointer';
      iconContainer.innerHTML = '<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>';
    } else if (type === 'success') {
      iconContainer.className = 'w-12 h-12 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0 border border-emerald-100';
      btnConfirm.className = 'px-5 py-2 rounded-xl text-xs font-black text-white bg-emerald-600 hover:bg-emerald-700 shadow-md shadow-emerald-200 transition active:scale-[0.98] cursor-pointer';
      iconContainer.innerHTML = '<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>';
    } else if (type === 'warning') {
      iconContainer.className = 'w-12 h-12 rounded-2xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0 border border-amber-100';
      btnConfirm.className = 'px-5 py-2 rounded-xl text-xs font-black text-white bg-amber-600 hover:bg-amber-700 shadow-md shadow-amber-200 transition active:scale-[0.98] cursor-pointer';
      iconContainer.innerHTML = '<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>';
    } else {
      iconContainer.className = `w-12 h-12 rounded-2xl ${theme.iconDefaultBg} flex items-center justify-center shrink-0`;
      btnConfirm.className = `px-5 py-2 rounded-xl text-xs font-black ${theme.btnConfirmClass} shadow-md transition active:scale-[0.98] cursor-pointer`;
      iconContainer.innerHTML = theme.iconSvg || '<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" stroke-width="2"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16v-4m0-4h.01"/></svg>';
    }

    const cleanupAndResolve = (val) => {
      if (card) {
        card.classList.remove('scale-100', 'opacity-100');
        card.classList.add('scale-95', 'opacity-0');
      }
      setTimeout(() => {
        modal.classList.add('hidden');
        resolve(val);
      }, 150);
    };

    const onConfirm = () => {
      btnConfirm.removeEventListener('click', onConfirm);
      btnCancel.removeEventListener('click', onCancel);
      if (btnClose) btnClose.removeEventListener('click', onCancel);
      cleanupAndResolve(true);
    };

    const onCancel = () => {
      btnConfirm.removeEventListener('click', onConfirm);
      btnCancel.removeEventListener('click', onCancel);
      if (btnClose) btnClose.removeEventListener('click', onCancel);
      cleanupAndResolve(false);
    };

    btnConfirm.addEventListener('click', onConfirm, { once: true });
    btnCancel.addEventListener('click', onCancel, { once: true });
    if (btnClose) btnClose.addEventListener('click', onCancel, { once: true });

    modal.classList.remove('hidden');
    if (card) {
      requestAnimationFrame(() => {
        card.classList.remove('scale-95', 'opacity-0');
        card.classList.add('scale-100', 'opacity-100');
        btnConfirm.focus();
      });
    }
  });
}

// =========================================================================
// ABERTURA E CARREGAMENTO DO MODAL DE VISUALIZAÇÃO
// =========================================================================
async function openPdfViewer(docDataOrId, initialTab = 'validacao') {
  let docData = docDataOrId;
  const docId = (typeof docDataOrId === 'object' && docDataOrId !== null)
    ? (docDataOrId.rawId || docDataOrId.id)
    : docDataOrId;

  const foundInStore = (window.ALL_TAX_DOCS || []).find(d => String(d.rawId || d.id) === String(docId));
  if (foundInStore) {
    if (typeof docDataOrId === 'object' && docDataOrId !== null) {
      docData = Object.assign(docDataOrId, foundInStore);
    } else {
      docData = foundInStore;
    }
  }
  if (!docData) return;

  currentPdfObj = docData;
  positioningTarget = null;

  const modal = document.getElementById('modalPdfViewer');
  modal.classList.remove('hidden');

  // Atualiza Dados do Topo
  document.getElementById('pdfModalDocId').innerText = '#' + (docData.id || '1');
  document.getElementById('pdfModalTitle').innerText = docData.tipoDoc || 'Documento Oficial';
  const subParts = [];
  if (docData.servidor) subParts.push(docData.servidor);
  if (docData.masp) subParts.push(`MASP: ${docData.masp}`);
  if (docData.adm && (docData.servidor || docData.masp)) subParts.push(`ADM: ${docData.adm}`);
  if (docData.escola) subParts.push(docData.escola);
  document.getElementById('pdfModalSubTitle').innerText = subParts.length > 0 ? subParts.join(' • ') : (docData.escola || 'Documento Institucional');

  const fullFileName = docData.fileName || (docData.servidor ? `${docData.tipoDoc} - ${docData.servidor}.pdf` : `${docData.tipoDoc}.pdf`);
  const fileNameEl = document.getElementById('pdfFileNameLabel');
  if (fileNameEl) {
    fileNameEl.innerText = fullFileName;
    fileNameEl.title = fullFileName;
  }

  // Links de Download e Nova Aba
  let fileUrl = docData.driveLink || (`api/taxacao-docs/${docData.rawId || docData.id}/file`);
  if (fileUrl.startsWith('/api/')) fileUrl = fileUrl.substring(1);
  else if (fileUrl.startsWith('/')) fileUrl = fileUrl.substring(1);

  const token = window.getAuthToken ? window.getAuthToken() : (window.CURRENT_SESSION_TOKEN || sessionStorage.getItem('sisap_token') || '');
  const sep = fileUrl.includes('?') ? '&' : '?';
  const authenticatedUrl = `${fileUrl}${sep}token=${encodeURIComponent(token)}`;

  document.getElementById('btnDownloadPdf').href = authenticatedUrl;
  document.getElementById('btnDownloadPdf').setAttribute('download', docData.fileName || `Documento_${docData.id}.pdf`);
  document.getElementById('btnExternalPdf').href = authenticatedUrl;

  // Atualiza Paginação entre Documentos
  updateTaxDocPaginationUI();

  // Atualiza Abas Laterais e Dados dos Cartões
  updateSidePanels();

  // Alterna para aba solicitada
  switchSideTab(initialTab);

  // MODO PADRÃO: Exibe o Iframe nativo de alta definição
  const iframe = document.getElementById('pdfIframeViewer');
  if (iframe) {
    iframe.src = `${authenticatedUrl}&v=${Date.now()}`;
    iframe.classList.remove('hidden');
  }
  const scrollArea = document.getElementById('pdfScrollArea');
  if (scrollArea) scrollArea.classList.add('hidden');
  const posToolbar = document.getElementById('pdfPositioningToolbar');
  if (posToolbar) posToolbar.classList.add('hidden');
  const normToolbar = document.getElementById('pdfNormalToolbar');
  if (normToolbar) normToolbar.classList.remove('hidden');

  // Limpa cache e pré-carrega páginas para posicionamento em segundo plano
  pageMetaList = [];
  activePdfDoc = null;
  loadPdfPagesForPositioning().catch(() => {});
}

function closePdfViewer() {
  document.getElementById('modalPdfViewer').classList.add('hidden');
  positioningTarget = null;
  if (currentPdfObj) {
    const docId = currentPdfObj.rawId || currentPdfObj.id;
    if (typeof updateTableRowObservations === 'function') {
      updateTableRowObservations(docId);
    }
    if (typeof updateTableRowStatus === 'function') {
      updateTableRowStatus(currentPdfObj);
    }
  }
}

// Fechamento via Tecla ESC
window.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') {
    const modal = document.getElementById('modalPdfViewer');
    if (modal && !modal.classList.contains('hidden')) {
      if (positioningTarget) {
        cancelPositioningMode();
      } else {
        closePdfViewer();
      }
    }
  }
});

// Navegação entre documentos da tabela
function updateTaxDocPaginationUI() {
  const allDocs = window.ALL_TAX_DOCS || [];
  const currentIdx = allDocs.findIndex(d => String(d.rawId || d.id) === String(currentPdfObj.rawId || currentPdfObj.id));

  const textEl = document.getElementById('taxDocPaginationText');
  const btnPrev = document.getElementById('btnPrevTaxDoc');
  const btnNext = document.getElementById('btnNextTaxDoc');

  if (currentIdx >= 0 && allDocs.length > 0) {
    textEl.innerText = `${currentIdx + 1} de ${allDocs.length}`;
    btnPrev.disabled = currentIdx <= 0 || !!positioningTarget;
    btnNext.disabled = currentIdx >= allDocs.length - 1 || !!positioningTarget;
  } else {
    textEl.innerText = `#${currentPdfObj.id || '1'}`;
    btnPrev.disabled = true;
    btnNext.disabled = true;
  }
}

function navigateTaxDoc(delta) {
  if (positioningTarget) return;
  const allDocs = window.ALL_TAX_DOCS || [];
  const currentIdx = allDocs.findIndex(d => String(d.rawId || d.id) === String(currentPdfObj.rawId || currentPdfObj.id));
  const targetIdx = currentIdx + delta;
  if (targetIdx >= 0 && targetIdx < allDocs.length) {
    openPdfViewer(allDocs[targetIdx]);
  }
}

// =========================================================================
// CARREGAMENTO E RENDERIZAÇÃO DO PDF EM ALTA DEFINIÇÃO PARA POSICIONAMENTO
// =========================================================================
async function loadPdfPagesForPositioning() {
  if (pageMetaList && pageMetaList.length > 0 && activePdfDoc) {
    return pageMetaList;
  }
  const loadingEl = document.getElementById('pdfLoadingIndicator');
  if (loadingEl) loadingEl.classList.remove('hidden');

  try {
    const pdfjs = await ensurePdfJsLib();
    if (!pdfjs) throw new Error('Biblioteca PDF.js não inicializada.');

    let fileUrl = currentPdfObj.driveLink || (`api/taxacao-docs/${currentPdfObj.rawId || currentPdfObj.id}/file`);
    if (fileUrl.startsWith('/api/')) fileUrl = fileUrl.substring(1);
    else if (fileUrl.startsWith('/')) fileUrl = fileUrl.substring(1);

    const token = window.getAuthToken ? window.getAuthToken() : (window.CURRENT_SESSION_TOKEN || sessionStorage.getItem('sisap_token') || '');
    const sep = fileUrl.includes('?') ? '&' : '?';
    const authenticatedUrl = `${fileUrl}${sep}token=${encodeURIComponent(token)}&v=${Date.now()}`;

    const res = await fetch(authenticatedUrl, {
      headers: token ? { Authorization: `Bearer ${token}` } : {}
    });
    if (!res.ok) throw new Error(`HTTP ${res.status} ao obter PDF`);
    const ab = await res.arrayBuffer();

    let loadingTask = pdfjs.getDocument({
      data: new Uint8Array(ab),
      isEvalSupported: false
    });

    try {
      activePdfDoc = await loadingTask.promise;
    } catch (workerErr) {
      console.warn('Erro ao carregar com worker padrão, tentando worker CDN:', workerErr);
      if (pdfjs.GlobalWorkerOptions) {
        pdfjs.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/4.10.38/pdf.worker.min.mjs';
      }
      loadingTask = pdfjs.getDocument({
        data: new Uint8Array(ab),
        isEvalSupported: false
      });
      activePdfDoc = await loadingTask.promise;
    }

    totalPdfPages = activePdfDoc.numPages;
    pageMetaList = [];

    const numToRender = Math.min(totalPdfPages, 20);
    for (let i = 1; i <= numToRender; i++) {
      const page = await activePdfDoc.getPage(i);
      const unscaledViewport = page.getViewport({ scale: 1.0 });
      const viewport = page.getViewport({ scale: 1.5 });
      const offCanvas = document.createElement('canvas');
      offCanvas.width = viewport.width;
      offCanvas.height = viewport.height;
      const ctx = offCanvas.getContext('2d');
      if (ctx) {
        await page.render({ canvasContext: ctx, viewport: viewport }).promise;
        pageMetaList.push({
          dataUrl: offCanvas.toDataURL(),
          width: viewport.width,
          height: viewport.height,
          ptWidth: unscaledViewport.width,
          ptHeight: unscaledViewport.height,
          aspectRatio: unscaledViewport.width / unscaledViewport.height
        });
      }
    }
    return pageMetaList;
  } catch (err) {
    console.error('Erro ao renderizar páginas do PDF para posicionamento:', err);
    return [];
  } finally {
    if (loadingEl) loadingEl.classList.add('hidden');
  }
}

function renderPdfPage(pageNumber) {
  const meta = pageMetaList[pageNumber - 1] || { 
    ptWidth: 841.89, 
    ptHeight: 595.28, 
    dataUrl: '' 
  };
  const isLandscape = meta.ptWidth > meta.ptHeight;
  const wrapper = document.getElementById('pdfPageWrapper');
  wrapper.style.width = '100%';
  wrapper.style.maxWidth = isLandscape ? '1060px' : '720px';
  wrapper.style.aspectRatio = `${meta.ptWidth} / ${meta.ptHeight}`;

  const img = document.getElementById('pdfPageImg');
  if (img) {
    if (meta.dataUrl) {
      img.src = meta.dataUrl;
      img.classList.remove('hidden');
    } else {
      img.classList.add('hidden');
    }
  }

  const canvas = document.getElementById('pdfMainCanvas');
  if (canvas) canvas.classList.add('hidden');

  // Paginação no posicionador
  const posNav = document.getElementById('posPageNav');
  if (posNav) {
    if (totalPdfPages > 1) {
      posNav.classList.remove('hidden');
      posNav.classList.add('flex');
      document.getElementById('posCurrPageNum').innerText = pageNumber;
      document.getElementById('posTotalPageNum').innerText = totalPdfPages;
      document.getElementById('btnPosPrevPage').disabled = pageNumber <= 1;
      document.getElementById('btnPosNextPage').disabled = pageNumber >= totalPdfPages;
    } else {
      posNav.classList.add('hidden');
      posNav.classList.remove('flex');
    }
  }

  // Atualiza overlays de carimbos existentes e ativos
  updateOverlaysOnPage(pageNumber - 1, meta);
}

function changePdfPage(delta) {
  const next = currentPdfPage + delta;
  if (next >= 1 && next <= totalPdfPages) {
    currentPdfPage = next;
    activeSignPage = next - 1;
    renderPdfPage(currentPdfPage);
  }
}

function adjustPdfZoom(delta) {
  renderPdfPage(currentPdfPage);
}

function reloadPdfViewer() {
  if (!currentPdfObj) return;
  let fileUrl = currentPdfObj.driveLink || (`api/taxacao-docs/${currentPdfObj.rawId || currentPdfObj.id}/file`);
  if (fileUrl.startsWith('/api/')) fileUrl = fileUrl.substring(1);
  else if (fileUrl.startsWith('/')) fileUrl = fileUrl.substring(1);
  const token = window.getAuthToken ? window.getAuthToken() : (window.CURRENT_SESSION_TOKEN || sessionStorage.getItem('sisap_token') || '');
  const sep = fileUrl.includes('?') ? '&' : '?';
  const authenticatedUrl = `${fileUrl}${sep}token=${encodeURIComponent(token)}&v=${Date.now()}`;

  const iframe = document.getElementById('pdfIframeViewer');
  if (iframe) {
    const parent = iframe.parentElement;
    if (parent) {
      const newIframe = document.createElement('iframe');
      newIframe.id = 'pdfIframeViewer';
      newIframe.title = 'Visualizador de Documento PDF';
      newIframe.className = 'w-full flex-1 border-0 bg-white';
      newIframe.src = authenticatedUrl;
      parent.replaceChild(newIframe, iframe);
    } else {
      iframe.src = authenticatedUrl;
    }
  }

  const btnDown = document.getElementById('btnDownloadPdf');
  if (btnDown) btnDown.href = authenticatedUrl;
  const btnExt = document.getElementById('btnExternalPdf');
  if (btnExt) btnExt.href = authenticatedUrl;

  activePdfDoc = null;
  pageMetaList = [];
  loadPdfPagesForPositioning().then(() => {
    if (positioningTarget) {
      renderPdfPage(currentPdfPage || 1);
    }
  }).catch(() => {});
}

function toggleInspStampButtons(val) {
  const isAguardando = !val || val === 'Aguardando Análise';
  const isDocValidado = (val === 'Doc. Validado');
  const btnStamp = document.getElementById('btnInspStamp');
  const btnSaveNoStamp = document.getElementById('btnInspSaveNoStamp');
  const hintPending = document.getElementById('hintInspStampPending');
  const hintUnlocked = document.getElementById('hintInspStampUnlocked');
  const hintLocked = document.getElementById('hintInspStampLocked');

  if (hintPending) hintPending.classList.toggle('hidden', !isAguardando);

  if (isAguardando) {
    if (btnStamp) btnStamp.classList.add('hidden');
    if (btnSaveNoStamp) btnSaveNoStamp.classList.add('hidden');
    if (hintUnlocked) hintUnlocked.classList.add('hidden');
    if (hintLocked) hintLocked.classList.add('hidden');
  } else {
    if (btnStamp) btnStamp.classList.toggle('hidden', !isDocValidado);
    if (btnSaveNoStamp) btnSaveNoStamp.classList.toggle('hidden', isDocValidado);
    if (hintUnlocked) hintUnlocked.classList.toggle('hidden', !isDocValidado);
    if (hintLocked) hintLocked.classList.toggle('hidden', isDocValidado);
  }
}

function toggleTaxStampButtons(val) {
  const isAguardando = !val || val === 'Aguardando Análise';
  const isTaxado = (val === 'Taxado');
  const btnStamp = document.getElementById('btnTaxStamp');
  const btnSaveNoStamp = document.getElementById('btnTaxSaveNoStamp');
  const hintPending = document.getElementById('hintTaxStampPending');
  const hintUnlocked = document.getElementById('hintTaxStampUnlocked');
  const hintLocked = document.getElementById('hintTaxStampLocked');

  if (hintPending) hintPending.classList.toggle('hidden', !isAguardando);

  if (isAguardando) {
    if (btnStamp) btnStamp.classList.add('hidden');
    if (btnSaveNoStamp) btnSaveNoStamp.classList.add('hidden');
    if (hintUnlocked) hintUnlocked.classList.add('hidden');
    if (hintLocked) hintLocked.classList.add('hidden');
  } else {
    if (btnStamp) btnStamp.classList.toggle('hidden', !isTaxado);
    if (btnSaveNoStamp) btnSaveNoStamp.classList.toggle('hidden', isTaxado);
    if (hintUnlocked) hintUnlocked.classList.toggle('hidden', !isTaxado);
    if (hintLocked) hintLocked.classList.toggle('hidden', isTaxado);
  }
}

async function saveStatusWithoutStamp(target) {
  if (!currentPdfObj) return;

  const select = document.getElementById(target === 'insp' ? 'selectInspecaoStatus' : 'selectTaxacaoStatus');
  const selectedStatus = select ? select.value : '';
  if (!selectedStatus || selectedStatus === 'Aguardando Análise') {
    await showAppAlert('Por favor, selecione uma opção de validação.', 'Atenção', 'warning');
    return;
  }

  const btn = document.getElementById(target === 'insp' ? 'btnInspSaveNoStamp' : 'btnTaxSaveNoStamp');
  if (btn) btn.disabled = true;

  try {
    const payload = {};
    const nowStr = new Date().toLocaleString('pt-BR');
    const userLogin = (window.CURRENT_USER && (window.CURRENT_USER.login || (window.CURRENT_USER.email ? window.CURRENT_USER.email.split('@')[0] : '') || window.CURRENT_USER.name)) || 'Responsável';
    const userMasp = (window.CURRENT_USER && window.CURRENT_USER.masp) || '';

    if (target === 'insp') {
      payload.pdfInspecaoStatus = selectedStatus;
      payload.inspecaoStatus = selectedStatus;
      payload.authInsp = `${userLogin} em ${nowStr}`;
      payload.maspInsp = userMasp;
      payload.signatureInsp = null;
    } else {
      payload.pdfTaxacaoStatus = selectedStatus;
      payload.taxacaoStatus = selectedStatus;
      payload.authTax = `${userLogin} em ${nowStr}`;
      payload.maspTax = userMasp;
      payload.signatureTax = null;
    }

    // Regera o PDF no cliente com as validações legítimas restantes
    const docClone = Object.assign({}, currentPdfObj);
    if (target === 'insp') {
      docClone.signatureInsp = null;
      docClone.inspecaoStatus = selectedStatus;
      docClone.pdfInspecaoStatus = selectedStatus;
    } else {
      docClone.signatureTax = null;
      docClone.taxacaoStatus = selectedStatus;
      docClone.pdfTaxacaoStatus = selectedStatus;
    }

    try {
      const updatedBase64 = await generateClientStampedPdfBase64(docClone, target, null);
      if (updatedBase64) {
        payload.stampedPdfBase64 = updatedBase64;
      }
    } catch (e) {
      console.warn('Erro ao regerar carimbo client-side:', e);
    }

    const token = window.getAuthToken ? window.getAuthToken() : (window.CURRENT_SESSION_TOKEN || sessionStorage.getItem('sisap_token') || '');
    const headers = { 'Content-Type': 'application/json' };
    if (token) headers['Authorization'] = 'Bearer ' + token;

    const docId = currentPdfObj.rawId || currentPdfObj.id;
    const res = await fetch(`api/taxacao-docs/${encodeURIComponent(docId)}`, {
      method: 'PATCH',
      headers: headers,
      credentials: 'include',
      body: JSON.stringify(payload)
    });

    let updated = null;
    try {
      updated = await res.json();
    } catch (e) {
      const text = await res.text().catch(() => '');
      throw new Error(text || `Erro de resposta do servidor (HTTP ${res.status})`);
    }

    if (!res.ok || (updated && updated.error)) {
      const errMsg = (updated && updated.error) ? updated.error : `Erro do servidor ao salvar validação (HTTP ${res.status})`;
      await showAppAlert(errMsg, 'Erro na Validação', 'error');
      return;
    }

    currentPdfObj = Object.assign(currentPdfObj, updated);

    const allDocs = window.ALL_TAX_DOCS || [];
    const idx = allDocs.findIndex(d => String(d.rawId || d.id) === String(currentPdfObj.rawId || currentPdfObj.id));
    if (idx >= 0) allDocs[idx] = Object.assign({}, allDocs[idx], updated);

    updateSidePanels();
    reloadPdfViewer();
    updateTableRowStatus(currentPdfObj);

    await showAppAlert(
      `Validação "${selectedStatus}" registrada com sucesso no documento!`,
      'Validação Concluída',
      'success'
    );
  } catch (err) {
    console.error(err);
    await showAppAlert(err.message || 'Erro de comunicação ao salvar validação.', 'Erro de Conexão', 'error');
  } finally {
    if (btn) btn.disabled = false;
  }
}

// =========================================================================
// ATUALIZAÇÃO DOS PAINÉIS LATERAIS & DETALHES
// =========================================================================
function updateSidePanels() {
  const doc = currentPdfObj;
  if (!doc) return;

  const inspStatus = doc.colunaL || doc.pdfInspecaoStatus || doc.inspecaoStatus || '';
  const taxStatus = doc.colunaO || doc.pdfTaxacaoStatus || doc.taxacaoStatus || '';

  const hasStampInsp = !!(doc.signatureInsp && (doc.signatureInsp.status || doc.signatureInsp.userName));
  const hasValidationInsp = !!inspStatus && inspStatus !== 'Não Analisado' && inspStatus !== 'Aguardando Análise' && inspStatus !== 'Pendente' && !inspStatus.includes('Retirar marcação');

  const hasStampTax = !!(doc.signatureTax && (doc.signatureTax.status || doc.signatureTax.userName));
  const hasValidationTax = !!taxStatus && taxStatus !== 'Não Analisado' && taxStatus !== 'Aguardando Análise' && taxStatus !== 'Pendente' && !taxStatus.includes('Retirar marcação');

  // Top Badge de Status de Assinatura
  const sigBadge = document.getElementById('badgeSignatureStatus');
  if (hasStampInsp || hasStampTax) {
    sigBadge.classList.remove('hidden');
  } else {
    sigBadge.classList.add('hidden');
  }

  // --- SEÇÃO INSPEÇÃO ---
  const pillInsp = document.getElementById('badgeInspAuthPill');
  const cardInsp = document.getElementById('cardInspSigned');
  const formInsp = document.getElementById('formInspNotSigned');
  const titleInspCard = document.getElementById('titleInspSignedCard');
  const qrInspContainer = document.getElementById('qrCodeInspContainer');
  const rowInspHash = document.getElementById('rowInspHash');
  const btnInspRepo = document.getElementById('btnInspReposition');

  if (hasValidationInsp) {
    pillInsp.className = hasStampInsp
      ? 'text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-300'
      : 'text-[10px] font-bold px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800 border border-indigo-300';
    pillInsp.innerText = hasStampInsp ? 'Chancelado no PDF' : 'Validado no PDF';

    cardInsp.classList.remove('hidden');
    formInsp.classList.add('hidden');

    if (titleInspCard) {
      titleInspCard.innerText = hasStampInsp ? 'CHANCELA GRAVADA NO PDF' : 'VALIDAÇÃO REGISTRADA NO DOCUMENTO';
    }
    if (qrInspContainer) {
      qrInspContainer.classList.toggle('hidden', !hasStampInsp);
    }
    if (rowInspHash) {
      rowInspHash.classList.toggle('hidden', !hasStampInsp);
    }
    if (btnInspRepo) {
      btnInspRepo.classList.toggle('hidden', !hasStampInsp);
    }

    const sig = doc.signatureInsp || {};
    const authParts = (doc.colunaM || doc.authInsp || '').split(' em ');
    const userIdentifierInsp = sig.userName || authParts[0] || '';
    const userMetaInsp = resolveValidationUserMeta(userIdentifierInsp, sig, doc.maspInsp);

    document.getElementById('infoInspName').innerText = userMetaInsp.userName || 'Inspetor Responsável';
    document.getElementById('infoInspMasp').innerText = userMetaInsp.masp || '-';
    document.getElementById('infoInspDate').innerText = sig.date || authParts[1] || doc.dataHora || '-';
    document.getElementById('infoInspStatus').innerText = inspStatus;
    document.getElementById('infoInspHash').innerText = sig.hash || `INSP-${doc.id}`;

    if (hasStampInsp) {
      renderQrCode('qrCodeInspContainer', `SISAP_DIGITAL_AUTH|DOC:${doc.id}|INSP:${sig.userName || 'INSP'}|HASH:${sig.hash || doc.id}|DATE:${sig.date || ''}`);
    }
  } else {
    pillInsp.className = 'text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300';
    pillInsp.innerText = 'Aguardando Análise';
    cardInsp.classList.add('hidden');
    formInsp.classList.remove('hidden');

    const selectInsp = document.getElementById('selectInspecaoStatus');
    if (selectInsp) {
      selectInsp.value = '';
      toggleInspStampButtons('');
    }
  }

  // --- SEÇÃO TAXAÇÃO ---
  const pillTax = document.getElementById('badgeTaxAuthPill');
  const cardTax = document.getElementById('cardTaxSigned');
  const formTax = document.getElementById('formTaxNotSigned');
  const titleTaxCard = document.getElementById('titleTaxSignedCard');
  const qrTaxContainer = document.getElementById('qrCodeTaxContainer');
  const rowTaxHash = document.getElementById('rowTaxHash');
  const btnTaxRepo = document.getElementById('btnTaxReposition');

  if (hasValidationTax) {
    pillTax.className = hasStampTax
      ? 'text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-300'
      : 'text-[10px] font-bold px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 border border-rose-300';
    pillTax.innerText = hasStampTax ? 'Chancelado no PDF' : 'Validado no PDF';

    cardTax.classList.remove('hidden');
    formTax.classList.add('hidden');

    if (titleTaxCard) {
      titleTaxCard.innerText = hasStampTax ? 'CHANCELA GRAVADA NO PDF' : 'VALIDAÇÃO REGISTRADA NO DOCUMENTO';
    }
    if (qrTaxContainer) {
      qrTaxContainer.classList.toggle('hidden', !hasStampTax);
    }
    if (rowTaxHash) {
      rowTaxHash.classList.toggle('hidden', !hasStampTax);
    }
    if (btnTaxRepo) {
      btnTaxRepo.classList.toggle('hidden', !hasStampTax);
    }

    const sig = doc.signatureTax || {};
    const authParts = (doc.colunaP || doc.authTax || '').split(' em ');
    const userIdentifierTax = sig.userName || authParts[0] || '';
    const userMetaTax = resolveValidationUserMeta(userIdentifierTax, sig, doc.maspTax);

    const taxDisplayName = (sig.role === 'Apoio SISAP' || (doc.authTax || '').startsWith('Apoio SISAP'))
      ? `Apoio SISAP - ${userMetaTax.userName || userIdentifierTax}`
      : (userMetaTax.userName || 'Taxador Responsável');
    document.getElementById('infoTaxName').innerText = taxDisplayName;
    document.getElementById('infoTaxMasp').innerText = userMetaTax.masp || '-';
    document.getElementById('infoTaxDate').innerText = sig.date || authParts[1] || doc.dataHora || '-';
    document.getElementById('infoTaxStatus').innerText = taxStatus;
    document.getElementById('infoTaxHash').innerText = sig.hash || `TAX-${doc.id}`;

    if (hasStampTax) {
      renderQrCode('qrCodeTaxContainer', `SISAP_DIGITAL_AUTH|DOC:${doc.id}|TAX:${sig.userName || 'TAX'}|HASH:${sig.hash || doc.id}|DATE:${sig.date || ''}`);
    }
  } else {
    pillTax.className = 'text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300';
    pillTax.innerText = 'Aguardando Análise';
    cardTax.classList.add('hidden');
    formTax.classList.remove('hidden');

    const selectTax = document.getElementById('selectTaxacaoStatus');
    if (selectTax) {
      selectTax.value = '';
      toggleTaxStampButtons('');
    }
  }

  // --- ABA OBSERVAÇÕES ---
  renderObservationsList(doc.observacoes || []);

  // --- ABA DETALHES ---
  document.getElementById('detailEscola').innerText = doc.escola || '-';
  document.getElementById('detailCodigo').innerText = doc.schoolCode || '-';
  document.getElementById('detailDataHora').innerText = doc.dataHora || '-';
  document.getElementById('detailServidor').innerText = doc.servidor || '-';
  document.getElementById('detailMasp').innerText = doc.masp || '-';
  document.getElementById('detailAdm').innerText = doc.adm || '01';
  document.getElementById('detailTipoDoc').innerText = doc.tipoDoc || '-';
  document.getElementById('detailEmail').innerText = doc.email || '-';
  document.getElementById('detailObs').innerText = doc.coluna8 || 'Nenhuma anotação complementar registrada pela escola.';
}

function renderQrCode(containerId, text) {
  const container = document.getElementById(containerId);
  if (!container) return;
  container.innerHTML = '';
  if (typeof QRCode !== 'undefined') {
    try {
      new QRCode(container, {
        text: text,
        width: 44,
        height: 44,
        colorDark: '#0f172a',
        colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.M
      });
    } catch (e) {
      console.warn('Erro ao gerar QRCode:', e);
    }
  }
}

function switchSideTab(tab) {
  const btnVal = document.getElementById('tabBtnValidacao');
  const btnObs = document.getElementById('tabBtnObservacoes');
  const btnDet = document.getElementById('tabBtnDetalhes');

  const tabVal = document.getElementById('sideTabValidacao');
  const tabObs = document.getElementById('sideTabObservacoes');
  const tabDet = document.getElementById('sideTabDetalhes');

  btnVal.className = 'flex-1 py-2.5 px-3 text-xs font-bold rounded-t-xl transition-all flex items-center justify-center gap-1.5 cursor-pointer ' + 
    (tab === 'validacao' ? 'bg-white text-rose-700 border-t-2 border-rose-600 shadow-xs' : 'text-gray-500 hover:text-gray-800');
  btnObs.className = 'flex-1 py-2.5 px-3 text-xs font-bold rounded-t-xl transition-all flex items-center justify-center gap-1.5 cursor-pointer ' + 
    (tab === 'observacoes' ? 'bg-white text-rose-700 border-t-2 border-rose-600 shadow-xs' : 'text-gray-500 hover:text-gray-800');
  btnDet.className = 'py-2.5 px-3 text-xs font-bold rounded-t-xl transition-all flex items-center justify-center gap-1.5 cursor-pointer ' + 
    (tab === 'detalhes' ? 'bg-white text-rose-700 border-t-2 border-rose-600 shadow-xs' : 'text-gray-500 hover:text-gray-800');

  tabVal.classList.toggle('hidden', tab !== 'validacao');
  tabObs.classList.toggle('hidden', tab !== 'observacoes');
  tabDet.classList.toggle('hidden', tab !== 'detalhes');
}

// Helper para escape seguro de HTML
function escapeHtml(str) {
  if (str === null || str === undefined) return '';
  const d = document.createElement('div');
  d.textContent = String(str);
  return d.innerHTML;
}

// =========================================================================
// GESTÃO DE OBSERVAÇÕES
// =========================================================================
function renderObservationsList(obs) {
  const area = document.getElementById('obsListArea');
  const hasInitial = !!(currentPdfObj && currentPdfObj.coluna8 && String(currentPdfObj.coluna8).trim());
  const count = (obs ? obs.length : 0) + (hasInitial ? 1 : 0);
  document.getElementById('sideObsCount').innerText = count;
  area.innerHTML = '';

  if (!hasInitial && (!obs || obs.length === 0)) {
    area.innerHTML = '<p class="text-center text-gray-400 italic py-8 text-xs">Nenhuma observação registrada neste documento.</p>';
    return;
  }

  // Observação inicial enviada no protocolo pela escola
  if (hasInitial) {
    const initCard = document.createElement('div');
    initCard.className = 'p-3 bg-amber-50/80 border border-amber-200 rounded-xl text-xs space-y-1';
    initCard.innerHTML = `
      <div class="flex items-center justify-between font-bold text-[10px] text-amber-800">
        <span class="font-black uppercase tracking-tight">Observação do Protocolo</span>
        <span class="font-mono text-[9px] text-amber-700">${escapeHtml(currentPdfObj.dataHora || 'Registro Inicial')}</span>
      </div>
      <p class="text-amber-950 whitespace-pre-wrap leading-relaxed">${escapeHtml(currentPdfObj.coluna8)}</p>
    `;
    area.appendChild(initCard);
  }

  (obs || []).forEach(o => {
    const item = document.createElement('div');
    item.className = 'p-3 bg-gray-50 border border-gray-200 rounded-xl text-xs space-y-1.5 relative group';
    const canDelete = (window.CURRENT_USER?.role === 'Administrador') && o.id;

    // Destaca @Nome no texto com visual estilizado
    let formattedText = escapeHtml(o.texto || '');
    if (o.mencionados && Array.isArray(o.mencionados)) {
      o.mencionados.forEach(m => {
        if (!m.name) return;
        const safeName = escapeHtml(m.name);
        // Substitui menção por pill destacado
        const regex = new RegExp(`@${safeName.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}`, 'gi');
        formattedText = formattedText.replace(regex, `<span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-md bg-rose-100 text-rose-800 font-extrabold text-[11px]">@${safeName}</span>`);
      });
    }

    // Badges dos usuários notificados
    let mentionsBadges = '';
    if (o.mencionados && Array.isArray(o.mencionados) && o.mencionados.length > 0) {
      mentionsBadges = `
        <div class="flex items-center gap-1.5 flex-wrap pt-1.5 border-t border-gray-200/60 text-[10px]">
          <span class="text-gray-400 font-black uppercase text-[9px]">Notificado:</span>
          ${o.mencionados.map(m => `
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full font-bold bg-blue-50 text-blue-700 border border-blue-200">
              <span>@${escapeHtml(m.name)}</span>
              <span class="font-normal text-blue-500 text-[9px]">(${escapeHtml(m.role || 'Usuário')})</span>
            </span>
          `).join('')}
        </div>
      `;
    }

    item.innerHTML = `
      <div class="flex items-center justify-between font-bold text-[10px] text-gray-500">
        <span class="text-gray-900 font-extrabold">${escapeHtml(o.autorNome || 'Usuário')} <span class="font-normal text-gray-500">(${escapeHtml(o.autorRole || '')})</span></span>
        <div class="flex items-center gap-2">
          <span class="font-mono text-[9px]">${escapeHtml(o.dataHora || '')}</span>
          ${canDelete ? `<button onclick="deleteObservation('${escapeHtml(o.id)}')" class="text-gray-400 hover:text-rose-600 transition-colors p-0.5 rounded cursor-pointer" title="Excluir observação">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
          </button>` : ''}
        </div>
      </div>
      <p class="text-gray-800 whitespace-pre-wrap leading-relaxed">${formattedText}</p>
      ${mentionsBadges}
    `;
    area.appendChild(item);
  });
}

// =========================================================================
// SISTEMA DE MENÇÕES (@) E NOTIFICAÇÕES EM OBSERVAÇÕES
// =========================================================================
let schoolUsersCache = {};
let currentMentionIndex = -1;
let currentMentionedUsers = [];

async function loadSchoolUsers(schoolCode) {
  if (!schoolCode) return [];
  if (schoolUsersCache[schoolCode]) return schoolUsersCache[schoolCode];
  try {
    const token = window.getAuthToken ? window.getAuthToken() : (window.CURRENT_SESSION_TOKEN || sessionStorage.getItem('sisap_token') || '');
    const headers = {};
    if (token) headers['Authorization'] = 'Bearer ' + token;
    const res = await fetch(`api/taxacao/school-users/${encodeURIComponent(schoolCode)}`, { headers });
    const data = await res.json();
    schoolUsersCache[schoolCode] = data.users || [];
    return schoolUsersCache[schoolCode];
  } catch (e) {
    return [];
  }
}

async function handleObservationInput(e) {
  const textarea = e.target;
  const val = textarea.value;
  const cursorPos = textarea.selectionStart;

  const textBeforeCursor = val.slice(0, cursorPos);
  const match = textBeforeCursor.match(/@([a-zA-Z0-9À-ÿ\s._-]*)$/);

  if (match) {
    const query = match[1].toLowerCase().trim();
    await showMentionDropdown(query);
  } else {
    hideMentionDropdown();
  }

  // Se o usuário apagou o @Nome do texto, remove da lista de marcados
  currentMentionedUsers = currentMentionedUsers.filter(u => val.includes(`@${u.name}`));
  renderMentionedChips();
}

function handleObservationKeydown(e) {
  const dropdown = document.getElementById('mentionDropdown');
  if (!dropdown || dropdown.classList.contains('hidden')) return;

  const items = dropdown.querySelectorAll('.mention-item');
  if (!items.length) return;

  if (e.key === 'ArrowDown') {
    e.preventDefault();
    currentMentionIndex = (currentMentionIndex + 1) % items.length;
    highlightMentionItem(items);
  } else if (e.key === 'ArrowUp') {
    e.preventDefault();
    currentMentionIndex = (currentMentionIndex - 1 + items.length) % items.length;
    highlightMentionItem(items);
  } else if (e.key === 'Enter' || e.key === 'Tab') {
    if (currentMentionIndex >= 0 && items[currentMentionIndex]) {
      e.preventDefault();
      items[currentMentionIndex].click();
    }
  } else if (e.key === 'Escape') {
    hideMentionDropdown();
  }
}

function highlightMentionItem(items) {
  items.forEach((it, idx) => {
    if (idx === currentMentionIndex) {
      it.classList.add('bg-rose-50');
      it.scrollIntoView({ block: 'nearest' });
    } else {
      it.classList.remove('bg-rose-50');
    }
  });
}

async function showMentionDropdown(query) {
  const schoolCode = currentPdfObj?.schoolCode || '';
  const users = await loadSchoolUsers(schoolCode);
  const dropdown = document.getElementById('mentionDropdown');
  const listEl = document.getElementById('mentionDropdownList');
  if (!dropdown || !listEl) return;

  const filtered = users.filter(u => {
    if (u.role === 'Administrador') return false;
    const nameMatch = (u.name || '').toLowerCase().includes(query);
    const emailMatch = (u.email || '').toLowerCase().includes(query);
    const roleMatch = (u.role || '').toLowerCase().includes(query);
    return nameMatch || emailMatch || roleMatch;
  });

  if (!filtered.length) {
    listEl.innerHTML = `<div class="p-3 text-center text-gray-400 italic text-xs">Nenhum usuário atribuído encontrado.</div>`;
    dropdown.classList.remove('hidden');
    currentMentionIndex = -1;
    return;
  }

  currentMentionIndex = 0;
  listEl.innerHTML = '';
  filtered.forEach((u, idx) => {
    const roleColors = {
      'Administrador': 'bg-indigo-50 text-indigo-700 border-indigo-200',
      'Taxador': 'bg-rose-50 text-rose-700 border-rose-200',
      'Inspetor': 'bg-amber-50 text-amber-700 border-amber-200',
      'Diretor': 'bg-blue-50 text-blue-700 border-blue-200',
      'Escola': 'bg-emerald-50 text-emerald-700 border-emerald-200',
    };
    const badgeColor = roleColors[u.role] || 'bg-gray-100 text-gray-700 border-gray-200';

    const item = document.createElement('div');
    item.className = `p-2.5 hover:bg-rose-50 cursor-pointer flex items-center justify-between gap-2 transition mention-item ${idx === 0 ? 'bg-rose-50' : ''}`;
    item.innerHTML = `
      <div class="flex items-center gap-2 overflow-hidden">
        <div class="w-6 h-6 rounded-full bg-rose-100 text-rose-700 font-black flex items-center justify-center text-[10px] shrink-0">
          @
        </div>
        <div class="truncate">
          <div class="font-bold text-gray-900 truncate">${escapeHtml(u.name)}</div>
          <div class="text-[10px] text-gray-400 truncate">${escapeHtml(u.email)}</div>
        </div>
      </div>
      <span class="text-[9px] font-extrabold uppercase px-1.5 py-0.5 rounded border shrink-0 ${badgeColor}">
        ${escapeHtml(u.role)}
      </span>
    `;
    item.onclick = () => selectMentionUser(u);
    listEl.appendChild(item);
  });

  dropdown.classList.remove('hidden');
}

function hideMentionDropdown() {
  const dropdown = document.getElementById('mentionDropdown');
  if (dropdown) dropdown.classList.add('hidden');
  currentMentionIndex = -1;
}

function selectMentionUser(user) {
  const textarea = document.getElementById('inputNewObservation');
  if (!textarea) return;

  const val = textarea.value;
  const cursorPos = textarea.selectionStart;
  const textBeforeCursor = val.slice(0, cursorPos);
  const textAfterCursor = val.slice(cursorPos);

  const lastAtPos = textBeforeCursor.lastIndexOf('@');
  if (lastAtPos !== -1) {
    const newTextBefore = textBeforeCursor.slice(0, lastAtPos) + `@${user.name} `;
    textarea.value = newTextBefore + textAfterCursor;
    textarea.selectionStart = textarea.selectionEnd = newTextBefore.length;
    textarea.focus();
  }

  const cleanU = (e) => (e || '').trim().toLowerCase();
  if (!currentMentionedUsers.some(u => cleanU(u.email) === cleanU(user.email))) {
    currentMentionedUsers.push({
      email: user.email,
      name: user.name,
      role: user.role
    });
  }

  hideMentionDropdown();
  renderMentionedChips();
}

function removeMentionUser(email) {
  const cleanU = (e) => (e || '').trim().toLowerCase();
  currentMentionedUsers = currentMentionedUsers.filter(u => cleanU(u.email) !== cleanU(email));
  renderMentionedChips();
}

function renderMentionedChips() {
  const container = document.getElementById('mentionedChipsContainer');
  const listEl = document.getElementById('mentionedChipsList');
  if (!container || !listEl) return;

  if (!currentMentionedUsers.length) {
    container.classList.add('hidden');
    listEl.innerHTML = '';
    return;
  }

  container.classList.remove('hidden');
  listEl.innerHTML = '';
  currentMentionedUsers.forEach(u => {
    const chip = document.createElement('span');
    chip.className = 'inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200';
    chip.innerHTML = `
      <span>@${escapeHtml(u.name)} <span class="font-normal text-rose-500">(${escapeHtml(u.role)})</span></span>
      <button type="button" onclick="removeMentionUser('${escapeHtml(u.email)}')" class="hover:text-rose-900 font-black cursor-pointer ml-0.5">&times;</button>
    `;
    listEl.appendChild(chip);
  });
}

// Fecha o dropdown ao clicar fora
document.addEventListener('click', (e) => {
  const dropdown = document.getElementById('mentionDropdown');
  const textarea = document.getElementById('inputNewObservation');
  if (dropdown && !dropdown.contains(e.target) && e.target !== textarea) {
    hideMentionDropdown();
  }
});

async function sendObservation() {
  const input = document.getElementById('inputNewObservation');
  const texto = (input.value || '').trim();
  if (!texto || !currentPdfObj) return;

  const btn = document.getElementById('btnSendObs');
  btn.disabled = true;

  const docId = currentPdfObj.rawId || currentPdfObj.id;
  try {
    const token = window.getAuthToken ? window.getAuthToken() : (window.CURRENT_SESSION_TOKEN || sessionStorage.getItem('sisap_token') || '');
    const headers = { 'Content-Type': 'application/json' };
    if (token) headers['Authorization'] = 'Bearer ' + token;

    const payload = {
      texto: texto,
      mencionados: currentMentionedUsers
    };

    const res = await fetch(`api/taxacao-docs/${encodeURIComponent(docId)}/observacoes`, {
      method: 'POST',
      headers: headers,
      body: JSON.stringify(payload)
    });
    const data = await res.json().catch(() => ({}));
    if (res.ok && (data.ok || data.success || data.observation || data.id)) {
      input.value = '';
      currentMentionedUsers = [];
      renderMentionedChips();

      if (!currentPdfObj.observacoes) currentPdfObj.observacoes = [];
      const newObs = data.observation || {
        id: data.id || ('obs_' + Date.now()),
        autorNome: window.CURRENT_USER?.name || 'Usuário',
        autorRole: window.CURRENT_USER?.role || '',
        dataHora: new Date().toLocaleDateString('pt-BR') + ' ' + new Date().toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' }),
        texto: texto,
        mencionados: payload.mencionados
      };
      currentPdfObj.observacoes.push(newObs);
      renderObservationsList(currentPdfObj.observacoes);
      syncDocObservationsInStore(docId, currentPdfObj.observacoes);
      await showAppAlert('Observação registrada e notificação enviada com sucesso!', 'Observação Salva', 'success');
    } else {
      await showAppAlert(data.error || 'Não foi possível salvar a observação.', 'Erro ao Salvar', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao salvar observação.', 'Erro de Conexão', 'error');
  } finally {
    btn.disabled = false;
  }
}

async function deleteObservation(obsId) {
  if (!obsId || !currentPdfObj) return;
  const ok = await showAppConfirm(
    'Deseja realmente excluir esta observação?',
    'Excluir Observação',
    'danger',
    'Sim, Excluir',
    'Cancelar'
  );
  if (!ok) return;

  const docId = currentPdfObj.rawId || currentPdfObj.id;
  try {
    const token = window.getAuthToken ? window.getAuthToken() : (window.CURRENT_SESSION_TOKEN || sessionStorage.getItem('sisap_token') || '');
    const headers = { 'Content-Type': 'application/json' };
    if (token) headers['Authorization'] = 'Bearer ' + token;

    const res = await fetch(`api/taxacao-docs/${encodeURIComponent(docId)}/observacoes/${encodeURIComponent(obsId)}`, {
      method: 'DELETE',
      headers: headers
    });
    const data = await res.json().catch(() => ({}));
    if (res.ok && (data.ok || data.success)) {
      currentPdfObj.observacoes = (currentPdfObj.observacoes || []).filter(o => o.id !== obsId);
      renderObservationsList(currentPdfObj.observacoes);
      syncDocObservationsInStore(docId, currentPdfObj.observacoes);
      await showAppAlert('Observação excluída com sucesso!', 'Observação Excluída', 'success');
    } else {
      await showAppAlert(data.error || 'Não foi possível excluir a observação.', 'Erro ao Excluir', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro ao conectar para excluir observação.', 'Erro de Conexão', 'error');
  }
}

// =========================================================================
// MODO INTERATIVO DE POSICIONAMENTO DA ETIQUETA / CARIMBO (WYSIWYG)
// =========================================================================
async function openPositioningFor(target) {
  // No PDF, validação oficial permitida: 'Doc. Validado' para Inspetor e 'Taxado' para Taxador
  const currentSelectStatus = target === 'insp' ? 'Doc. Validado' : 'Taxado';

  positioningTarget = target;
  activeSignPage = currentPdfPage - 1;

  // Alterna modo de visualização: Esconde iframe nativo e mostra workspace de carimbo
  document.getElementById('pdfIframeViewer').classList.add('hidden');
  document.getElementById('pdfNormalToolbar').classList.add('hidden');
  document.getElementById('pdfPositioningToolbar').classList.remove('hidden');
  document.getElementById('pdfScrollArea').classList.remove('hidden');

  const dot = document.getElementById('positioningIndicatorDot');
  const title = document.getElementById('positioningTitleText');
  const stampEl = document.getElementById('activeDraggableStamp');
  const colorBar = document.getElementById('activeStampColorBar');
  const header = document.getElementById('activeStampHeader');
  const verb = document.getElementById('activeStampActionVerb');
  const statusEl = document.getElementById('activeStampStatus');

  const existingSig = target === 'insp' ? currentPdfObj.signatureInsp : currentPdfObj.signatureTax;

  if (target === 'insp') {
    dot.className = 'w-3 h-3 rounded-full bg-indigo-400';
    title.innerText = 'Posicionando Etiqueta da Inspeção Escolar';
    colorBar.style.backgroundColor = '#3359b2';
    stampEl.style.backgroundColor = '#f5faff';
    stampEl.style.borderColor = '#3359b2';
    header.style.color = '#1f4099';
    header.innerText = 'VALIDACAO DIGITAL - INSPECAO ESCOLAR';
    verb.innerText = 'Assinado por: ';
    statusEl.style.color = '#1f7340';
    statusEl.innerText = `Status: ${currentSelectStatus}`;
  } else {
    dot.className = 'w-3 h-3 rounded-full bg-rose-400';
    title.innerText = 'Posicionando Etiqueta da Taxação SRE';
    colorBar.style.backgroundColor = '#bf2640';
    stampEl.style.backgroundColor = '#fff5f7';
    stampEl.style.borderColor = '#bf2640';
    header.style.color = '#a61a33';
    header.innerText = 'VALIDACAO DIGITAL - TAXACAO SRE JANUARIA';
    verb.innerText = 'Taxado por: ';
    statusEl.style.color = '#a61a33';
    statusEl.innerText = `Status: ${currentSelectStatus}`;
  }

  // Define coordenadas iniciais
  if (existingSig && existingSig.leftPct !== undefined && existingSig.topPct !== undefined) {
    stampPos = {
      left: Number(existingSig.leftPct),
      top: Number(existingSig.topPct)
    };
    if (existingSig.pageIndex !== undefined) {
      activeSignPage = existingSig.pageIndex;
      currentPdfPage = activeSignPage + 1;
    }
  } else {
    stampPos = target === 'insp' ? { left: 4, top: 88 } : { left: 52, top: 88 };
  }

  // Exibe o carimbo imediatamente para o usuário
  const metaEst = pageMetaList[activeSignPage] || { ptWidth: 841.89, ptHeight: 595.28 };
  updateOverlaysOnPage(activeSignPage, metaEst);

  // Carrega e renderiza a folha em alta definição
  await loadPdfPagesForPositioning();
  renderPdfPage(currentPdfPage);
  updateTaxDocPaginationUI();
}

function cancelPositioningMode() {
  positioningTarget = null;
  document.getElementById('pdfPositioningToolbar').classList.add('hidden');
  document.getElementById('pdfScrollArea').classList.add('hidden');
  document.getElementById('pdfNormalToolbar').classList.remove('hidden');
  document.getElementById('pdfIframeViewer').classList.remove('hidden');
  document.getElementById('activeDraggableStamp').classList.add('hidden');
  updateTaxDocPaginationUI();
}

function applyPositionPreset(preset) {
  const meta = pageMetaList[activeSignPage] || { ptWidth: 841.89, ptHeight: 595.28 };
  const stampWidthPct = Number(((STAMP_PT_WIDTH / meta.ptWidth) * 100).toFixed(2));
  const stampHeightPct = Number(((STAMP_PT_HEIGHT / meta.ptHeight) * 100).toFixed(2));

  let l = 2;
  let t = 2;

  switch (preset) {
    case 'bottom-left':
      l = 2;
      t = Number((100 - stampHeightPct - 2).toFixed(2));
      break;
    case 'bottom-right':
      l = Number((100 - stampWidthPct - 2).toFixed(2));
      t = Number((100 - stampHeightPct - 2).toFixed(2));
      break;
    case 'top-left':
      l = 2;
      t = 2;
      break;
    case 'top-right':
      l = Number((100 - stampWidthPct - 2).toFixed(2));
      t = 2;
      break;
    case 'center':
      l = Number(((100 - stampWidthPct) / 2).toFixed(2));
      t = Number(((100 - stampHeightPct) / 2).toFixed(2));
      break;
  }

  stampPos = { left: Math.max(0, l), top: Math.max(0, t) };
  updateOverlaysOnPage(activeSignPage, meta);
}

// Atualização de Proporção e Overlays de Carimbos na Folha
function updateOverlaysOnPage(pageIdx, meta) {
  const stampWidthPct = Number(((STAMP_PT_WIDTH / meta.ptWidth) * 100).toFixed(2));
  const stampHeightPct = Number(((STAMP_PT_HEIGHT / meta.ptHeight) * 100).toFixed(2));

  // 1. Carimbo da Inspeção (se já gravado e nesta página)
  const existInspEl = document.getElementById('existingInspStampOverlay');
  const inspSig = currentPdfObj?.signatureInsp;
  const isInspOnThisPage = inspSig && (inspSig.pageIndex ?? 0) === pageIdx && positioningTarget !== 'insp';

  if (isInspOnThisPage) {
    existInspEl.style.left = `${inspSig.leftPct ?? 4}%`;
    existInspEl.style.top = `${inspSig.topPct ?? 88}%`;
    existInspEl.style.width = `${stampWidthPct}%`;
    existInspEl.style.height = `${stampHeightPct}%`;
    const inspMeta = resolveValidationUserMeta(inspSig.userName, inspSig, currentPdfObj?.maspInsp);
    document.getElementById('existInspUser').innerText = inspMeta.userName || 'Inspetor Responsável';
    document.getElementById('existInspMasp').innerText = inspMeta.masp || '-';
    document.getElementById('existInspDate').innerText = inspSig.date || '-';
    document.getElementById('existInspStatus').innerText = inspSig.status || 'Validado';
    document.getElementById('existInspCode').innerText = inspSig.hash || `INSP-${currentPdfObj.id}`;
    existInspEl.classList.remove('hidden');
  } else {
    existInspEl.classList.add('hidden');
  }

  // 2. Carimbo da Taxação (se já gravado e nesta página)
  const existTaxEl = document.getElementById('existingTaxStampOverlay');
  const taxSig = currentPdfObj?.signatureTax;
  const isTaxOnThisPage = taxSig && (taxSig.pageIndex ?? 0) === pageIdx && positioningTarget !== 'tax';

  if (isTaxOnThisPage) {
    existTaxEl.style.left = `${taxSig.leftPct ?? 52}%`;
    existTaxEl.style.top = `${taxSig.topPct ?? 88}%`;
    existTaxEl.style.width = `${stampWidthPct}%`;
    existTaxEl.style.height = `${stampHeightPct}%`;
    const taxMeta = resolveValidationUserMeta(taxSig.userName, taxSig, currentPdfObj?.maspTax);
    document.getElementById('existTaxUser').innerText = taxMeta.userName || 'Taxador Responsável';
    document.getElementById('existTaxMasp').innerText = taxMeta.masp || '-';
    document.getElementById('existTaxDate').innerText = taxSig.date || '-';
    document.getElementById('existTaxStatus').innerText = taxSig.status || 'Taxado';
    document.getElementById('existTaxCode').innerText = taxSig.hash || `TAX-${currentPdfObj.id}`;
    existTaxEl.classList.remove('hidden');
  } else {
    existTaxEl.classList.add('hidden');
  }

  // 3. Carimbo Ativo Flutuante (Arrastável)
  const activeStamp = document.getElementById('activeDraggableStamp');
  if (positioningTarget && pageIdx === activeSignPage) {
    activeStamp.style.left = `${stampPos.left}%`;
    activeStamp.style.top = `${stampPos.top}%`;
    activeStamp.style.width = `${stampWidthPct}%`;
    activeStamp.style.height = `${stampHeightPct}%`;
    document.getElementById('activeStampCoordsPill').innerText = `${stampPos.left}% x ${stampPos.top}%`;
    activeStamp.classList.remove('hidden');
  } else {
    activeStamp.classList.add('hidden');
  }
}

// Manipulação do Arraste do Carimbo (Pointer Events)
function handleStampPointerDown(e) {
  e.preventDefault();
  e.stopPropagation();
  if (!positioningTarget) return;

  const wrapper = document.getElementById('pdfPageWrapper');
  const stampEl = document.getElementById('activeDraggableStamp');
  const wrapperRect = wrapper.getBoundingClientRect();
  const stampRect = stampEl.getBoundingClientRect();

  dragOffset = {
    xPct: ((e.clientX - stampRect.left) / wrapperRect.width) * 100,
    yPct: ((e.clientY - stampRect.top) / wrapperRect.height) * 100
  };

  isDraggingStamp = true;
  stampEl.setPointerCapture(e.pointerId);

  function onPointerMove(ev) {
    if (!isDraggingStamp) return;
    ev.preventDefault();
    ev.stopPropagation();

    const rect = wrapper.getBoundingClientRect();
    const mousePctX = ((ev.clientX - rect.left) / rect.width) * 100;
    const mousePctY = ((ev.clientY - rect.top) / rect.height) * 100;

    const meta = pageMetaList[activeSignPage] || { ptWidth: 841.89, ptHeight: 595.28 };
    const stampWidthPct = (STAMP_PT_WIDTH / meta.ptWidth) * 100;
    const stampHeightPct = (STAMP_PT_HEIGHT / meta.ptHeight) * 100;

    let newLeft = mousePctX - dragOffset.xPct;
    let newTop = mousePctY - dragOffset.yPct;

    const maxLeft = Math.max(0, 100 - stampWidthPct);
    const maxTop = Math.max(0, 100 - stampHeightPct);

    newLeft = Math.max(0, Math.min(newLeft, maxLeft));
    newTop = Math.max(0, Math.min(newTop, maxTop));

    stampPos = {
      left: Number(newLeft.toFixed(2)),
      top: Number(newTop.toFixed(2))
    };

    stampEl.style.left = `${stampPos.left}%`;
    stampEl.style.top = `${stampPos.top}%`;
    document.getElementById('activeStampCoordsPill').innerText = `${stampPos.left}% x ${stampPos.top}%`;
  }

  function onPointerUp(ev) {
    isDraggingStamp = false;
    try { stampEl.releasePointerCapture(ev.pointerId); } catch {}
    window.removeEventListener('pointermove', onPointerMove);
    window.removeEventListener('pointerup', onPointerUp);
  }

  window.addEventListener('pointermove', onPointerMove);
  window.addEventListener('pointerup', onPointerUp);
}

// Clique no Canvas reposiciona o carimbo imediatamente
function handleWorkspaceCanvasClick(e) {
  if (!positioningTarget || isDraggingStamp) return;
  const wrapper = document.getElementById('pdfPageWrapper');
  const rect = wrapper.getBoundingClientRect();

  const clickX = e.clientX - rect.left;
  const clickY = e.clientY - rect.top;

  const meta = pageMetaList[activeSignPage] || { ptWidth: 841.89, ptHeight: 595.28 };
  const stampWidthPct = (STAMP_PT_WIDTH / meta.ptWidth) * 100;
  const stampHeightPct = (STAMP_PT_HEIGHT / meta.ptHeight) * 100;

  let leftPct = (clickX / rect.width) * 100 - (stampWidthPct / 2);
  let topPct = (clickY / rect.height) * 100 - (stampHeightPct / 2);

  const maxLeft = Math.max(0, 100 - stampWidthPct);
  const maxTop = Math.max(0, 100 - stampHeightPct);

  leftPct = Math.max(0, Math.min(leftPct, maxLeft));
  topPct = Math.max(0, Math.min(topPct, maxTop));

  stampPos = {
    left: Number(leftPct.toFixed(2)),
    top: Number(topPct.toFixed(2))
  };

  const stampEl = document.getElementById('activeDraggableStamp');
  stampEl.style.left = `${stampPos.left}%`;
  stampEl.style.top = `${stampPos.top}%`;
  document.getElementById('activeStampCoordsPill').innerText = `${stampPos.left}% x ${stampPos.top}%`;
}

// Gerador de Hash Oficial
function generateAuthHash(prefix) {
  const rand = Math.random().toString(36).substring(2, 8).toUpperCase();
  const timePart = Date.now().toString(36).slice(-4).toUpperCase();
  return `${prefix}-${rand}${timePart}`;
}

// Converte Uint8Array para Base64 sem estourar a stack
function uint8ArrayToBase64(bytes) {
  let binary = '';
  const len = bytes.byteLength;
  const chunkSize = 0x8000;
  for (let i = 0; i < len; i += chunkSize) {
    const chunk = bytes.subarray(i, Math.min(i + chunkSize, len));
    binary += String.fromCharCode.apply(null, chunk);
  }
  return btoa(binary);
}

// Carimba fisicamente o PDF no navegador usando PDFLib (100% independente do servidor)
async function generateClientStampedPdfBase64(docObj, target, signature) {
  if (!window.PDFLib || !window.PDFLib.PDFDocument) {
    console.warn('PDFLib não disponível no navegador.');
    return null;
  }
  try {
    const { PDFDocument, rgb, StandardFonts, degrees } = window.PDFLib;
    const docId = docObj.rawId || docObj.id;
    const token = window.getAuthToken ? window.getAuthToken() : (window.CURRENT_SESSION_TOKEN || sessionStorage.getItem('sisap_token') || '');

    // Busca os bytes limpos da matriz original do documento
    const matrixUrl = `api/taxacao-docs/${encodeURIComponent(docId)}/file?matrix=1&token=${encodeURIComponent(token)}&v=${Date.now()}`;
    const res = await fetch(matrixUrl, {
      headers: token ? { Authorization: `Bearer ${token}` } : {}
    });
    if (!res.ok) throw new Error(`HTTP ${res.status} ao obter matriz limpa`);
    const origBytes = await res.arrayBuffer();

    const pdfDoc = await PDFDocument.load(origBytes, { ignoreEncryption: true });
    const fontBold = await pdfDoc.embedStandardFont(StandardFonts.HelveticaBold);
    const fontRegular = await pdfDoc.embedStandardFont(StandardFonts.Helvetica);
    const pageCount = pdfDoc.getPageCount();
    if (pageCount === 0) return null;

    const sanitizeText = (txt) => {
      return (txt || '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^\x20-\x7E]/g, ' ')
        .trim();
    };

    // Assinaturas ativas no documento
    const inspSig = target === 'insp' ? signature : docObj.signatureInsp;
    const taxSig = target === 'tax' ? signature : docObj.signatureTax;

    const hasInspSig = !!(inspSig && typeof inspSig === 'object' && (inspSig.status || inspSig.userName));
    const hasTaxSig = !!(taxSig && typeof taxSig === 'object' && (taxSig.status || taxSig.userName));

    // Se nenhuma assinatura estiver ativa, retorna a matriz limpa diretamente em base64
    if (!hasInspSig && !hasTaxSig) {
      return uint8ArrayToBase64(new Uint8Array(origBytes));
    }

    const drawRotatedStampOnPage = (page, sig, cfg) => {
      const { width: mW, height: mH } = page.getSize();
      const rawAngle = (page.getRotation && typeof page.getRotation === 'function')
        ? (page.getRotation().angle || 0)
        : 0;
      const rot = ((rawAngle % 360) + 360) % 360;
      const isSwapped = (rot === 90 || rot === 270);
      const visW = isSwapped ? mH : mW;
      const visH = isSwapped ? mW : mH;

      const stampW = Math.min(270, visW - 20);
      const stampH = 48;
      const isNarrow = visW < 560;

      let vx, vy;
      if (sig.leftPct !== undefined && sig.topPct !== undefined) {
        vx = (sig.leftPct / 100) * visW;
        vy = (sig.topPct / 100) * visH;
      } else {
        vx = cfg.defaultLeft(visW, stampW, isNarrow);
        vy = visH - stampH - cfg.defaultBottom(isNarrow);
      }
      vx = Math.max(0, Math.min(vx, visW - stampW));
      vy = Math.max(0, Math.min(vy, visH - stampH));

      let px, py, stampDeg, toPdfPoint;
      if (rot === 90) {
        px = vy + stampH;
        py = vx;
        stampDeg = 90;
        toPdfPoint = (u, v) => ({ x: px - v, y: py + u });
      } else if (rot === 180) {
        px = mW - vx;
        py = vy + stampH;
        stampDeg = 180;
        toPdfPoint = (u, v) => ({ x: px - u, y: py - v });
      } else if (rot === 270) {
        px = mW - (vy + stampH);
        py = mH - vx;
        stampDeg = -90;
        toPdfPoint = (u, v) => ({ x: px + v, y: py - u });
      } else {
        px = vx;
        py = mH - (vy + stampH);
        stampDeg = 0;
        toPdfPoint = (u, v) => ({ x: px + u, y: py + v });
      }

      const rotOpt = degrees(stampDeg);
      const bgPt = toPdfPoint(0, 0);
      page.drawRectangle({
        x: bgPt.x, y: bgPt.y, width: stampW, height: stampH, rotate: rotOpt,
        color: cfg.bgColor, borderColor: cfg.borderColor, borderWidth: 1.2, opacity: 0.95
      });

      const barPt = toPdfPoint(0, 0);
      page.drawRectangle({
        x: barPt.x, y: barPt.y, width: 5, height: stampH, rotate: rotOpt,
        color: cfg.borderColor
      });

      let localY = stampH - 10;
      cfg.lines.forEach((line, idx) => {
        const pt = toPdfPoint(10, localY);
        page.drawText(line.text, {
          x: pt.x, y: pt.y, size: line.size,
          font: line.bold ? fontBold : fontRegular,
          color: line.color, rotate: rotOpt
        });
        localY -= (idx === 0 ? 9 : 8);
      });
    };

    // 1. Carimbo da Inspeção Escolar
    if (hasInspSig && inspSig) {
      const pageIdx = Math.min(Math.max(0, inspSig.pageIndex ?? 0), pageCount - 1);
      drawRotatedStampOnPage(pdfDoc.getPage(pageIdx), inspSig, {
        defaultLeft: () => 20,
        defaultBottom: (isNarrow) => (isNarrow && hasTaxSig ? 74 : 16),
        bgColor: rgb(0.96, 0.98, 1),
        borderColor: rgb(0.2, 0.35, 0.7),
        lines: [
          { text: 'VALIDACAO DIGITAL - INSPECAO ESCOLAR', size: 6.2, bold: true, color: rgb(0.12, 0.25, 0.6) },
          { text: `Assinado por: ${sanitizeText(inspSig.userName || 'Inspetor Responsavel').substring(0, 36)}`, size: 5.8, bold: false, color: rgb(0.1, 0.1, 0.1) },
          { text: `MASP: ${sanitizeText(inspSig.masp || '-')} | Data: ${sanitizeText(inspSig.date || '')}`, size: 5.3, bold: false, color: rgb(0.25, 0.25, 0.25) },
          { text: `Status: ${sanitizeText(inspSig.status || 'Doc. Validado').substring(0, 24)} | Cod: ${sanitizeText(inspSig.hash || `INSP-${docId}`)}`, size: 5.3, bold: true, color: rgb(0.12, 0.45, 0.25) }
        ]
      });
    }

    // 2. Carimbo da Taxação SRE Januária
    if (hasTaxSig && taxSig) {
      const pageIdx = Math.min(Math.max(0, taxSig.pageIndex ?? 0), pageCount - 1);
      const taxPrefix = taxSig.role === 'Apoio SISAP' ? 'Apoio SISAP' : 'Taxado por';
      drawRotatedStampOnPage(pdfDoc.getPage(pageIdx), taxSig, {
        defaultLeft: (visW, stampW, isNarrow) => (isNarrow ? 20 : (visW - stampW - 20)),
        defaultBottom: () => 16,
        bgColor: rgb(1, 0.96, 0.97),
        borderColor: rgb(0.75, 0.15, 0.25),
        lines: [
          { text: 'VALIDACAO DIGITAL - TAXACAO SRE JANUARIA', size: 6.2, bold: true, color: rgb(0.65, 0.1, 0.2) },
          { text: `${taxPrefix}: ${sanitizeText(taxSig.userName || 'Taxador Responsavel').substring(0, 36)}`, size: 5.8, bold: false, color: rgb(0.1, 0.1, 0.1) },
          { text: `MASP: ${sanitizeText(taxSig.masp || '-')} | Data: ${sanitizeText(taxSig.date || '')}`, size: 5.3, bold: false, color: rgb(0.25, 0.25, 0.25) },
          { text: `Status: ${sanitizeText(taxSig.status || 'Taxado').substring(0, 24)} | Cod: ${sanitizeText(taxSig.hash || `TAX-${docId}`)}`, size: 5.3, bold: true, color: rgb(0.65, 0.1, 0.2) }
        ]
      });
    }

    const modifiedBytes = await pdfDoc.save();
    return uint8ArrayToBase64(modifiedBytes);
  } catch (err) {
    console.error('Erro na carimbagem client-side com PDFLib:', err);
    return null;
  }
}

// =========================================================================
// GRAVAÇÃO DA ASSINATURA DIGITAL E DO CARIMBO FÍSICO NO DOCUMENTO
// =========================================================================
async function confirmAndSaveStampPosition() {
  if (!currentPdfObj || !positioningTarget) return;

  const target = positioningTarget;
  // No PDF, validação oficial permitida: 'Doc. Validado' para Inspetor e 'Taxado' para Taxador
  const finalStatus = target === 'insp' ? 'Doc. Validado' : 'Taxado';

  const btn = document.getElementById('btnConfirmAndSaveStamp');
  const btnLabel = document.getElementById('btnConfirmStampLabel');
  btn.disabled = true;
  btnLabel.innerText = 'Processando Carimbo no PDF...';

  try {
    let signature = null;
    if (window.CURRENT_USER) {
      signature = {
        userName: window.CURRENT_USER.name || window.CURRENT_USER.email,
        userEmail: window.CURRENT_USER.email || '',
        role: window.CURRENT_USER.role || '',
        masp: window.CURRENT_USER.masp || '',
        date: new Date().toLocaleString('pt-BR'),
        hash: generateAuthHash(target === 'insp' ? 'INSP' : 'TAX'),
        status: finalStatus,
        pageIndex: activeSignPage,
        leftPct: stampPos.left,
        topPct: stampPos.top
      };
    }

    const userLogin = (window.CURRENT_USER && (window.CURRENT_USER.login || (window.CURRENT_USER.email ? window.CURRENT_USER.email.split('@')[0] : '') || window.CURRENT_USER.name)) || 'Responsável';
    const payload = {};
    if (target === 'insp') {
      payload.pdfInspecaoStatus = finalStatus;
      payload.inspecaoStatus = finalStatus;
      payload.authInsp = `${userLogin} em ${signature ? signature.date : new Date().toLocaleString('pt-BR')}`;
      payload.signatureInsp = signature;
    } else {
      const isApoioSisap = window.CURRENT_USER && window.CURRENT_USER.role === 'Apoio SISAP';
      const taxAuthAuthor = isApoioSisap
        ? `Apoio SISAP - ${(window.CURRENT_USER.name || userLogin)}`
        : userLogin;
      payload.pdfTaxacaoStatus = finalStatus;
      payload.taxacaoStatus = finalStatus;
      payload.authTax = `${taxAuthAuthor} em ${signature ? signature.date : new Date().toLocaleString('pt-BR')}`;
      payload.signatureTax = signature;
    }

    // Carimba fisicamente o PDF diretamente no navegador e anexa no payload
    try {
      const clientStampedBase64 = await generateClientStampedPdfBase64(currentPdfObj, target, signature);
      if (clientStampedBase64) {
        payload.stampedPdfBase64 = clientStampedBase64;
      }
    } catch (e) {
      console.warn('Fallback carimbador servidor:', e);
    }

    const token = window.getAuthToken ? window.getAuthToken() : (window.CURRENT_SESSION_TOKEN || sessionStorage.getItem('sisap_token') || '');
    const headers = { 'Content-Type': 'application/json' };
    if (token) headers['Authorization'] = 'Bearer ' + token;

    const docId = currentPdfObj.rawId || currentPdfObj.id;
    const res = await fetch(`api/taxacao-docs/${encodeURIComponent(docId)}`, {
      method: 'PATCH',
      headers: headers,
      credentials: 'include',
      body: JSON.stringify(payload)
    });

    let updated = null;
    try {
      updated = await res.json();
    } catch (e) {
      const text = await res.text().catch(() => '');
      throw new Error(text || `Erro de resposta do servidor (HTTP ${res.status})`);
    }

    if (!res.ok || (updated && updated.error)) {
      const errMsg = (updated && updated.error) ? updated.error : `Erro do servidor ao gravar carimbo (HTTP ${res.status})`;
      await showAppAlert(errMsg, 'Erro na Gravação', 'error');
      return;
    }

    // Atualiza o documento em memória
    currentPdfObj = Object.assign(currentPdfObj, updated);

    // Atualiza na lista geral para manter coerência
    const allDocs = window.ALL_TAX_DOCS || [];
    const idx = allDocs.findIndex(d => String(d.rawId || d.id) === String(currentPdfObj.rawId || currentPdfObj.id));
    if (idx >= 0) allDocs[idx] = Object.assign({}, allDocs[idx], updated);

    cancelPositioningMode();
    updateSidePanels();

    // Recarrega o PDF na folha com o carimbo fisicamente gravado
    reloadPdfViewer();

    // Atualiza visualmente a linha da tabela na página principal
    updateTableRowStatus(currentPdfObj);

    await showAppAlert(
      'Assinatura digital gravada e carimbada com sucesso no documento PDF!',
      'Documento Atualizado',
      'success'
    );
  } catch (err) {
    console.error(err);
    await showAppAlert(err.message || 'Erro de comunicação com o servidor ao gravar o carimbo.', 'Erro de Conexão', 'error');
  } finally {
    btn.disabled = false;
    btnLabel.innerText = 'Confirmar e Gravar no Documento';
  }
}

// Remoção Direta de Validação
async function removeSignature(target) {
  const confirmed = await showAppConfirm(
    `Deseja realmente retirar a validação da ${target === 'insp' ? 'Inspeção Escolar' : 'Taxação Oficial'} deste documento?`,
    'Retirar Validação',
    'danger',
    'Sim, Retirar',
    'Cancelar'
  );
  if (!confirmed) return;

  const payload = {};
  if (target === 'insp') {
    payload.pdfInspecaoStatus = '';
    payload.inspecaoStatus = '';
    payload.authInsp = '';
    payload.signatureInsp = null;
  } else {
    payload.pdfTaxacaoStatus = '';
    payload.taxacaoStatus = '';
    payload.authTax = '';
    payload.signatureTax = null;
  }

  // Regera o PDF no cliente com as validações legítimas restantes
  const docClone = Object.assign({}, currentPdfObj);
  if (target === 'insp') {
    docClone.signatureInsp = null;
    docClone.inspecaoStatus = '';
    docClone.pdfInspecaoStatus = '';
  } else {
    docClone.signatureTax = null;
    docClone.taxacaoStatus = '';
    docClone.pdfTaxacaoStatus = '';
  }

  try {
    const updatedBase64 = await generateClientStampedPdfBase64(docClone, target, null);
    if (updatedBase64) {
      payload.stampedPdfBase64 = updatedBase64;
    }
  } catch (e) {
    console.warn('Erro ao regerar carimbo client-side:', e);
  }

  const docId = currentPdfObj.rawId || currentPdfObj.id;
  try {
    const token = window.getAuthToken ? window.getAuthToken() : (window.CURRENT_SESSION_TOKEN || sessionStorage.getItem('sisap_token') || '');
    const headers = { 'Content-Type': 'application/json' };
    if (token) headers['Authorization'] = 'Bearer ' + token;

    const res = await fetch(`api/taxacao-docs/${encodeURIComponent(docId)}`, {
      method: 'PATCH',
      headers: headers,
      credentials: 'include',
      body: JSON.stringify(payload)
    });

    let updated = null;
    try {
      updated = await res.json();
    } catch (e) {
      const text = await res.text().catch(() => '');
      throw new Error(text || `Erro de resposta do servidor (HTTP ${res.status})`);
    }

    if (!res.ok || (updated && updated.error)) {
      const errMsg = (updated && updated.error) ? updated.error : `Erro ao retirar validação (HTTP ${res.status})`;
      await showAppAlert(errMsg, 'Erro', 'error');
      return;
    }
    if (updated && !updated.error) {
      currentPdfObj = Object.assign(currentPdfObj, updated);
      const allDocs = window.ALL_TAX_DOCS || [];
      const idx = allDocs.findIndex(d => String(d.rawId || d.id) === String(currentPdfObj.rawId || currentPdfObj.id));
      if (idx >= 0) allDocs[idx] = Object.assign({}, allDocs[idx], updated);

      updateSidePanels();
      reloadPdfViewer();
      updateTableRowStatus(currentPdfObj);

      await showAppAlert('Validação retirada com sucesso do documento!', 'Validação Removida', 'success');
    } else {
      await showAppAlert(updated.error || 'Erro ao retirar validação.', 'Erro', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de comunicação com o servidor ao retirar validação.', 'Erro', 'error');
  }
}

// Atualiza a Linha da Tabela de Taxação em tempo real sem precisar de reload
function updateTableRowStatus(doc) {
  const row = document.querySelector(`.tax-row[data-id="${doc.id}"]`)
           || document.querySelector(`.tax-row[data-id="${doc.rawId || doc.id}"]`);
  if (!row) return;

  const inspStatus = doc.colunaL || doc.pdfInspecaoStatus || doc.inspecaoStatus || '';
  const taxStatus = doc.colunaO || doc.pdfTaxacaoStatus || doc.taxacaoStatus || '';
  const formatAuthClient = (str) => {
    if (!str) return '';
    if (str.includes(' em ')) {
      const parts = str.split(' em ');
      const uPart = parts[0].trim();
      const dPart = parts.slice(1).join(' em ').trim();
      const uLogin = (window.USER_LOGIN_MAP && window.USER_LOGIN_MAP[uPart.toLowerCase()]) || uPart;
      return `${uLogin} em ${dPart}`;
    }
    return (window.USER_LOGIN_MAP && window.USER_LOGIN_MAP[str.toLowerCase()]) || str;
  };

  const rawAuthInsp = doc.colunaM || doc.authInsp || (doc.signatureInsp ? ((window.CURRENT_USER?.login || (window.CURRENT_USER?.email ? window.CURRENT_USER.email.split('@')[0] : '') || doc.signatureInsp.userName) + ' em ' + doc.signatureInsp.date) : '');
  const rawAuthTax = doc.colunaP || doc.authTax || (doc.signatureTax ? ((window.CURRENT_USER?.login || (window.CURRENT_USER?.email ? window.CURRENT_USER.email.split('@')[0] : '') || doc.signatureTax.userName) + ' em ' + doc.signatureTax.date) : '');
  const authInsp = formatAuthClient(rawAuthInsp);
  const authTax = formatAuthClient(rawAuthTax);

  row.setAttribute('data-inspstatus', inspStatus);
  row.setAttribute('data-taxstatus', taxStatus);

  // 1. Coluna Status Inspeção
  const cellInsp = row.querySelector('.cell-insp-status') || row.querySelector('[data-col="col_insp"]') || row.children[9];
  if (cellInsp) {
    if (inspStatus && inspStatus !== 'Aguardando Análise' && inspStatus !== 'Pendente') {
      let badgeCls = 'bg-gray-100 text-gray-800 border-gray-300';
      if (inspStatus === 'Deferido' || inspStatus === 'Doc. Validado') {
        badgeCls = 'bg-emerald-100 text-emerald-950 border-emerald-300';
      } else if (inspStatus === 'Indeferido' || inspStatus.includes('Pendente -')) {
        badgeCls = 'bg-red-100 text-red-950 border-red-300';
      } else if (inspStatus.includes('Ressalva') || inspStatus === 'Doc. Taxador') {
        badgeCls = 'bg-amber-100 text-amber-950 border-amber-300';
      }
      cellInsp.innerHTML = `<span class="inline-block px-1.5 py-0.5 rounded font-bold uppercase border ${badgeCls} truncate max-w-full">${escapeHtml(inspStatus)}</span>`;
    } else {
      cellInsp.innerHTML = `<span class="inline-block px-1.5 py-0.5 rounded font-bold uppercase text-[10px] bg-amber-50 text-amber-800 border border-amber-200/80 truncate max-w-full">Aguardando Análise</span>`;
    }
  }

  // 2. Coluna Auth Inspeção (Autenticação)
  const cellAuthInsp = row.querySelector('.cell-auth-insp') || row.querySelector('[data-col="col_auth_insp"]') || row.children[10];
  if (cellAuthInsp) {
    if (inspStatus && inspStatus !== 'Aguardando Análise' && inspStatus !== 'Pendente' && authInsp) {
      cellAuthInsp.innerHTML = `<span class="block text-[11px] text-gray-700 font-medium leading-tight">${escapeHtml(authInsp)}</span>`;
    } else {
      cellAuthInsp.innerHTML = `<span class="text-gray-400 italic">—</span>`;
    }
  }

  // 3. Coluna Status Taxação
  const cellTax = row.querySelector('.cell-tax-status') || row.querySelector('[data-col="col_tax"]') || row.children[11];
  if (cellTax) {
    if (taxStatus && taxStatus !== 'Aguardando Análise' && taxStatus !== 'Pendente') {
      let badgeCls = 'bg-gray-100 text-gray-800 border-gray-300';
      if (taxStatus === 'Taxado' || taxStatus === 'Deferido') {
        badgeCls = 'bg-emerald-100 text-emerald-950 border-emerald-300';
      } else if (taxStatus.includes('Pendente -') || taxStatus === 'Inconsistência') {
        badgeCls = 'bg-red-100 text-red-950 border-red-300';
      } else if (taxStatus.includes('Não Trabalhado') || taxStatus === 'Doc. Inspetor') {
        badgeCls = 'bg-amber-100 text-amber-950 border-amber-300';
      }
      cellTax.innerHTML = `<span class="inline-block px-1.5 py-0.5 rounded font-bold uppercase border ${badgeCls} truncate max-w-full">${escapeHtml(taxStatus)}</span>`;
    } else {
      cellTax.innerHTML = `<span class="inline-block px-1.5 py-0.5 rounded font-bold uppercase text-[10px] bg-blue-50 text-blue-800 border border-blue-200/80 truncate max-w-full">Aguardando Análise</span>`;
    }
  }

  // 4. Coluna Auth Taxação (Autenticação)
  const cellAuthTax = row.querySelector('.cell-auth-tax') || row.querySelector('[data-col="col_auth_tax"]') || row.children[12];
  if (cellAuthTax) {
    if (taxStatus && taxStatus !== 'Aguardando Análise' && taxStatus !== 'Pendente' && authTax) {
      cellAuthTax.innerHTML = `<span class="block text-[11px] text-gray-700 font-medium leading-tight">${escapeHtml(authTax)}</span>`;
    } else {
      cellAuthTax.innerHTML = `<span class="text-gray-400 italic">—</span>`;
    }
  }

  // 5. Atualiza o contador de observações na coluna de Ações
  updateTableRowObservations(doc.rawId || doc.id);
}

// Atualiza o contador visual de observações no botão da tabela
function updateTableRowObservations(docId) {
  const allDocs = window.ALL_TAX_DOCS || [];
  const doc = allDocs.find(d => String(d.rawId || d.id) === String(docId));
  if (!doc) return;

  const targetId = String(doc.id || docId);
  const targetRawId = String(doc.rawId || docId);
  const row = document.querySelector(`.tax-row[data-id="${targetId}"]`) 
           || document.querySelector(`.tax-row[data-id="${targetRawId}"]`);
  if (!row) return;

  const obsList = doc.observacoes || [];
  const hasInitial = !!(doc.coluna8 && String(doc.coluna8).trim());
  const totalCount = (Array.isArray(obsList) ? obsList.length : 0) + (hasInitial ? 1 : 0);

  const btnObs = row.querySelector('.btn-open-obs') || row.querySelector('button[title*="Observa"]');
  if (btnObs) {
    const obsIcon = btnObs.querySelector('svg, i');
    if (totalCount > 0) {
      btnObs.classList.add('btn-obs-filled', 'text-blue-600', 'bg-blue-50', 'hover:bg-blue-100');
      btnObs.classList.remove('text-gray-500', 'hover:text-blue-600', 'hover:bg-gray-100');
      if (obsIcon) obsIcon.style.fill = 'currentColor';
    } else {
      btnObs.classList.remove('btn-obs-filled', 'text-blue-600', 'bg-blue-50', 'hover:bg-blue-100');
      btnObs.classList.add('text-gray-500', 'hover:text-blue-600', 'hover:bg-gray-100');
      if (obsIcon) obsIcon.style.fill = 'none';
    }

    let badge = btnObs.querySelector('.badge-obs-count') || btnObs.querySelector('span.rounded-full');
    if (totalCount > 0) {
      if (!badge) {
        badge = document.createElement('span');
        badge.className = 'absolute -top-1 -right-1 bg-blue-600 text-white rounded-full text-[8px] font-bold w-3.5 h-3.5 flex items-center justify-center badge-obs-count';
        badge.style.border = '1.5px solid #fff';
        btnObs.appendChild(badge);
      }
      badge.innerText = totalCount;
    } else if (badge) {
      badge.remove();
    }
  }
}

// Sincroniza em memória (window.ALL_TAX_DOCS e currentPdfObj) e na tabela
function syncDocObservationsInStore(docId, observacoes) {
  const allDocs = window.ALL_TAX_DOCS || [];
  const idx = allDocs.findIndex(d => String(d.rawId || d.id) === String(docId));
  if (idx >= 0) {
    allDocs[idx].observacoes = observacoes;
  }
  if (window.currentPdfObj && String(window.currentPdfObj.rawId || window.currentPdfObj.id) === String(docId)) {
    window.currentPdfObj.observacoes = observacoes;
  }
  updateTableRowObservations(docId);
}

window.updateTableRowObservations = updateTableRowObservations;
window.syncDocObservationsInStore = syncDocObservationsInStore;
</script>
