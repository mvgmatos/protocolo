<?php
/**
 * Rodapé e Modais Globais do SISAP (PHP)
 */
?>
<!-- Modal do Manual da Guia -->
<div id="modalManualGuia" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs">
  <div class="bg-white rounded-3xl max-w-4xl w-full max-h-[90vh] shadow-2xl border border-gray-200 flex flex-col overflow-hidden">
    <div class="p-5 border-b border-gray-200 flex items-center justify-between bg-blue-50/50">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-blue-600 text-white flex items-center justify-center">
          <?= icon('book-open', 20) ?>
        </div>
        <div>
          <h3 class="text-base font-black text-gray-900">Manual da Guia de Ocorrência Digital</h3>
          <p class="text-xs text-gray-500 font-medium">Orientações normativas, preenchimento e rotinas da SRE Januária</p>
        </div>
      </div>
      <button type="button" onclick="closeManualModal()" class="text-gray-400 hover:text-gray-700 p-2 rounded-xl">
        <?= icon('x', 20) ?>
      </button>
    </div>
    <div class="p-6 overflow-y-auto space-y-4 text-xs leading-relaxed text-gray-700" id="manualContentArea">
      <!-- Conteúdo do Manual -->
      <div class="prose prose-sm max-w-none">
        <h4 class="text-sm font-bold text-gray-900 mb-2">1. Da Finalidade da Guia de Ocorrência</h4>
        <p>A Guia de Ocorrência Digital é o instrumento oficial de registro e controle das alterações funcionais dos servidores vinculados à SRE de Januária. Seu preenchimento correto é indispensável para o processamento pontual da folha de pagamento no SISAP.</p>
        
        <h4 class="text-sm font-bold text-gray-900 mt-4 mb-2">2. Prazos e Homologação</h4>
        <p>As guias devem ser preenchidas mensalmente pela secretaria da escola, assinadas eletronicamente pelo Diretor(a) e encaminhadas para análise e taxação pela equipe responsável na SRE Januária até o cronograma estabelecido.</p>
        
        <h4 class="text-sm font-bold text-gray-900 mt-4 mb-2">3. Validação Digital e Código de Autenticidade</h4>
        <p>Toda guia finalizada recebe assinatura digital certificada, código de validação único e QR Code que permite verificar a autenticidade oficial de qualquer via impressa.</p>
      </div>
    </div>
    <div class="p-4 bg-gray-50 border-t border-gray-200 text-right">
      <button type="button" onclick="closeManualModal()" class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition shadow-sm">Entendido</button>
    </div>
  </div>
</div>

<!-- Modal Global de Alertas e Confirmações Estilizado por Módulo -->
<div id="sisapCustomModal" class="hidden fixed inset-0 z-[99999] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs transition-opacity duration-200">
  <div class="bg-white rounded-3xl max-w-md w-full shadow-2xl border border-gray-100 overflow-hidden transform transition-all duration-200 scale-95 opacity-0" id="sisapCustomModalCard">
    <!-- Header com Selo do Módulo e Botão Fechar -->
    <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between bg-gray-50/70">
      <div class="flex items-center gap-2">
        <span id="scmModuleBadge" class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider border">
          <!-- preenchido dinamicamente com o selo do módulo -->
        </span>
      </div>
      <button type="button" id="scmBtnClose" class="text-gray-400 hover:text-gray-600 p-1 rounded-lg transition-colors cursor-pointer">
        <?= icon('x', 18) ?>
      </button>
    </div>

    <!-- Corpo com Ícone e Mensagem -->
    <div class="p-6">
      <div class="flex items-start gap-4">
        <div id="scmIconContainer" class="w-12 h-12 rounded-2xl flex items-center justify-center shrink-0 shadow-2xs">
          <!-- ícone preenchido dinamicamente -->
        </div>
        <div class="flex-1 min-w-0">
          <h3 id="scmTitle" class="text-base font-black text-gray-900 leading-snug">
            <!-- Título -->
          </h3>
          <p id="scmMessage" class="mt-2 text-xs text-gray-600 leading-relaxed font-medium whitespace-pre-line">
            <!-- Mensagem com quebras de linha preservadas -->
          </p>
        </div>
      </div>
    </div>

    <!-- Rodapé com Ações -->
    <div class="px-5 py-3.5 bg-gray-50/70 border-t border-gray-100 flex items-center justify-end gap-2.5">
      <button 
        type="button" 
        id="scmBtnCancel" 
        class="hidden px-4 py-2 bg-gray-100 hover:bg-gray-200 active:scale-[0.98] text-gray-700 rounded-xl text-xs font-bold transition-all cursor-pointer"
      >
        Cancelar
      </button>
      <button 
        type="button" 
        id="scmBtnConfirm" 
        class="px-5 py-2 text-white rounded-xl text-xs font-bold transition-all shadow-md active:scale-[0.98] cursor-pointer"
      >
        OK
      </button>
    </div>
  </div>
</div>

<!-- Modal de Notificações Pendentes (Apenas Não Lidas) -->
<div id="modalPendingNotifications" class="hidden fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs transition-opacity duration-200">
  <div class="bg-white rounded-3xl max-w-lg w-full shadow-2xl border border-gray-150 overflow-hidden transform transition-all duration-200 scale-95 opacity-0 flex flex-col max-h-[85vh]" id="modalPendingNotificationsCard">
    <!-- Cabeçalho do Modal -->
    <div class="p-5 border-b border-gray-150 flex items-center justify-between bg-gray-50/90">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-2xl bg-rose-50 text-rose-600 border border-rose-100 flex items-center justify-center shrink-0 shadow-2xs">
          <?= icon('bell', 20) ?>
        </div>
        <div>
          <h3 class="text-sm font-black text-gray-900 flex items-center gap-2">
            <span>Notificações Pendentes</span>
            <span id="modalPendingBadgeCount" class="hidden px-2 py-0.5 rounded-full text-[10px] font-black bg-rose-600 text-white">
              0
            </span>
          </h3>
          <p class="text-[11px] text-gray-500 font-medium">
            Observações e menções em documentos aguardando sua conferência
          </p>
        </div>
      </div>
      <button type="button" onclick="closePendingNotificationsModal()" class="w-8 h-8 rounded-full text-gray-400 hover:text-gray-700 hover:bg-gray-200 flex items-center justify-center transition cursor-pointer text-lg leading-none" title="Fechar">&times;</button>
    </div>

    <!-- Lista Apenas de Notificações Pendentes -->
    <div id="modalPendingListArea" class="flex-1 overflow-y-auto divide-y divide-gray-100 text-xs min-h-[140px] max-h-[60vh]">
      <div class="p-8 text-center text-gray-400 italic">Carregando notificações pendentes...</div>
    </div>

    <!-- Rodapé do Modal -->
    <div class="p-4 bg-gray-50 border-t border-gray-150 flex items-center justify-between">
      <button 
        type="button" 
        id="btnModalMarkAllRead"
        onclick="markAllNotificationsAsReadModal()" 
        class="text-xs font-bold text-rose-700 hover:text-rose-800 hover:bg-rose-50 px-3.5 py-1.5 rounded-xl border border-rose-200 bg-white shadow-2xs transition cursor-pointer"
      >
        Marcar todas como lidas
      </button>
      <button 
        type="button" 
        onclick="closePendingNotificationsModal()" 
        class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-800 font-bold rounded-xl text-xs transition cursor-pointer"
      >
        Fechar
      </button>
    </div>
  </div>
</div>

<!-- Scripts Globais -->
<script src="assets/js/lucide.min.js"></script>
<script src="assets/js/app.js"></script>
<script type="module" src="assets/js/pdf.js"></script>
<script type="module" src="assets/js/qiParser.js"></script>
<script>
  // Inicialização de Ícones
  if (window.lucide) {
    lucide.createIcons();
  }

  // Motor Global de Detecção de Tema por Módulo
  window.getAppModuleTheme = function() {
    const url = window.location.href;
    // 1. App Taxação
    if (url.includes('view=taxacao') || url.includes('/taxacao') || document.body.classList.contains('theme-taxacao')) {
      return {
        module: 'taxacao',
        label: 'App Taxação',
        badgeClass: 'bg-rose-50 text-rose-700 border-rose-200',
        btnConfirmClass: 'bg-rose-600 hover:bg-rose-700 shadow-rose-200 text-white',
        accentColor: '#e11d48',
        iconDefaultBg: 'bg-rose-50 text-rose-600 border border-rose-100',
        iconSvg: '<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9.5" stroke-width="2"/><text x="12" y="15.2" font-size="9" font-weight="900" font-family="system-ui, sans-serif" text-anchor="middle" fill="currentColor">R$</text></svg>'
      };
    }
    // 2. Escala de Férias
    if (url.includes('view=escala_ferias') || url.includes('/escala_ferias') || document.body.classList.contains('theme-escala')) {
      return {
        module: 'escala_ferias',
        label: 'Escala de Férias',
        badgeClass: 'bg-emerald-50 text-emerald-700 border-emerald-200',
        btnConfirmClass: 'bg-emerald-600 hover:bg-emerald-700 shadow-emerald-200 text-white',
        accentColor: '#059669',
        iconDefaultBg: 'bg-emerald-50 text-emerald-600 border border-emerald-100',
        iconSvg: '<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><rect width="18" height="18" x="3" y="4" rx="2" stroke-width="2"/><line x1="16" x2="16" y1="2" y2="6" stroke-width="2"/><line x1="8" x2="8" y1="2" y2="6" stroke-width="2"/><line x1="3" x2="21" y1="10" y2="10" stroke-width="2"/><path d="m9 16 2 2 4-4" stroke-width="2"/></svg>'
      };
    }
    // 3. Administração Geral
    if (url.includes('view=admin')) {
      return {
        module: 'admin',
        label: 'Administração Geral',
        badgeClass: 'bg-blue-50 text-blue-700 border-blue-200',
        btnConfirmClass: 'bg-blue-600 hover:bg-blue-700 shadow-blue-200 text-white',
        accentColor: '#2563eb',
        iconDefaultBg: 'bg-blue-50 text-blue-600 border border-blue-100',
        iconSvg: '<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="12" r="3" stroke-width="2"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z" stroke-width="2"/></svg>'
      };
    }
    // 4. Default: Guias de Ocorrência Digital / Minhas Escolas / Home
    return {
      module: 'guias',
      label: 'Guia de Ocorrência Digital',
      badgeClass: 'bg-blue-50 text-blue-700 border-blue-200',
      btnConfirmClass: 'bg-blue-600 hover:bg-blue-700 shadow-blue-200 text-white',
      accentColor: '#2563eb',
      iconDefaultBg: 'bg-blue-50 text-blue-600 border border-blue-100',
      iconSvg: '<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" stroke-width="2"/><polyline points="14 2 14 8 20 8" stroke-width="2"/><line x1="16" y1="13" x2="8" y2="13" stroke-width="2"/><line x1="16" y1="17" x2="8" y2="17" stroke-width="2"/></svg>'
    };
  };

  // Diálogo Modal de Alerta
  window.showAppAlert = function(message, title, type = 'info') {
    return new Promise((resolve) => {
      const modal = document.getElementById('sisapCustomModal');
      if (!modal) {
        window.nativeAlert ? window.nativeAlert(message) : alert(message);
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

      const theme = window.getAppModuleTheme();
      badge.className = `inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider border ${theme.badgeClass}`;
      badge.innerHTML = `<span class="w-1.5 h-1.5 rounded-full bg-current"></span> ${theme.label}`;

      titleEl.innerText = title || (type === 'error' ? 'Atenção' : (type === 'success' ? 'Sucesso' : 'Informação'));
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
        iconContainer.innerHTML = theme.iconSvg;
      }

      const closeHandler = () => {
        btnConfirm.removeEventListener('click', closeHandler);
        btnClose.removeEventListener('click', closeHandler);
        card.classList.remove('scale-100', 'opacity-100');
        card.classList.add('scale-95', 'opacity-0');
        setTimeout(() => {
          modal.classList.add('hidden');
          resolve();
        }, 150);
      };

      btnConfirm.addEventListener('click', closeHandler, { once: true });
      btnClose.addEventListener('click', closeHandler, { once: true });

      modal.classList.remove('hidden');
      requestAnimationFrame(() => {
        card.classList.remove('scale-95', 'opacity-0');
        card.classList.add('scale-100', 'opacity-100');
        btnConfirm.focus();
      });
    });
  };

  // Diálogo Modal de Confirmação
  window.showAppConfirm = function(message, title, type = 'warning', confirmText = 'Confirmar', cancelText = 'Cancelar') {
    const validTypes = ['danger', 'warning', 'success', 'info', 'primary', 'default'];
    if (type && !validTypes.includes(type)) {
      cancelText = confirmText || 'Cancelar';
      confirmText = type;
      type = 'warning';
    }
    return new Promise((resolve) => {
      const modal = document.getElementById('sisapCustomModal');
      if (!modal) {
        const res = window.nativeConfirm ? window.nativeConfirm(message) : confirm(message);
        resolve(res);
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

      const theme = window.getAppModuleTheme();
      badge.className = `inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider border ${theme.badgeClass}`;
      badge.innerHTML = `<span class="w-1.5 h-1.5 rounded-full bg-current"></span> ${theme.label}`;

      titleEl.innerText = title || 'Confirmação';
      msgEl.innerText = String(message || '');
      btnCancel.classList.remove('hidden');
      btnCancel.innerText = cancelText;
      btnConfirm.innerText = confirmText;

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
        iconContainer.innerHTML = theme.iconSvg;
      }

      const cleanupAndResolve = (val) => {
        card.classList.remove('scale-100', 'opacity-100');
        card.classList.add('scale-95', 'opacity-0');
        setTimeout(() => {
          modal.classList.add('hidden');
          resolve(val);
        }, 150);
      };

      const onConfirm = () => {
        btnConfirm.removeEventListener('click', onConfirm);
        btnCancel.removeEventListener('click', onCancel);
        btnClose.removeEventListener('click', onCancel);
        cleanupAndResolve(true);
      };

      const onCancel = () => {
        btnConfirm.removeEventListener('click', onConfirm);
        btnCancel.removeEventListener('click', onCancel);
        btnClose.removeEventListener('click', onCancel);
        cleanupAndResolve(false);
      };

      btnConfirm.addEventListener('click', onConfirm, { once: true });
      btnCancel.addEventListener('click', onCancel, { once: true });
      btnClose.addEventListener('click', onCancel, { once: true });

      modal.classList.remove('hidden');
      requestAnimationFrame(() => {
        card.classList.remove('scale-95', 'opacity-0');
        card.classList.add('scale-100', 'opacity-100');
        btnConfirm.focus();
      });
    });
  };

  // Sobrescrever window.alert nativo
  if (!window.nativeAlert) {
    window.nativeAlert = window.alert;
    window.alert = function(msg) {
      return window.showAppAlert(msg);
    };
  }

  // =========================================================================
  // SISTEMA GLOBAL DE NOTIFICAÇÕES (Sininho e Modal de Pendências)
  // =========================================================================
  function escapeHtml(str) {
    if (!str) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }
  window.escapeHtml = escapeHtml;

  window.loadPendingNotifications = async function() {
    try {
      const token = window.getAuthToken ? window.getAuthToken() : (window.CURRENT_SESSION_TOKEN || sessionStorage.getItem('sisap_token') || '');
      const headers = {};
      if (token) headers['Authorization'] = 'Bearer ' + token;
      const res = await fetch('api/taxacao/notifications', { headers });
      if (!res.ok) return;
      const data = await res.json();
      
      // Filtra estritamente as notificações pendentes (não lidas)
      const pending = (data.notifications || []).filter(n => !n.lido);
      const count = pending.length;

      // Atualiza o Badge no Sininho do Cabeçalho
      const badge = document.getElementById('unreadBadge');
      if (badge) {
        if (count > 0) {
          badge.innerText = count > 99 ? '99+' : count;
          badge.classList.remove('hidden');
        } else {
          badge.innerText = '0';
          badge.classList.add('hidden');
        }
      }

      // Atualiza o Badge dentro do Modal
      const modalBadge = document.getElementById('modalPendingBadgeCount');
      if (modalBadge) {
        if (count > 0) {
          modalBadge.innerText = count === 1 ? '1 pendente' : `${count} pendentes`;
          modalBadge.classList.remove('hidden');
        } else {
          modalBadge.classList.add('hidden');
        }
      }

      // Renderiza a lista dentro do Modal
      const listEl = document.getElementById('modalPendingListArea');
      const btnMarkAll = document.getElementById('btnModalMarkAllRead');
      if (listEl) {
        if (count === 0) {
          if (btnMarkAll) btnMarkAll.classList.add('hidden');
          listEl.innerHTML = `
            <div class="py-12 px-6 text-center text-gray-400 flex flex-col items-center justify-center gap-2">
              <div class="w-12 h-12 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center mb-1 border border-emerald-100 shadow-2xs">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
              </div>
              <p class="font-extrabold text-gray-800 text-sm">Tudo em dia!</p>
              <p class="text-xs text-gray-400">Você não possui nenhuma notificação pendente no momento.</p>
            </div>
          `;
        } else {
          if (btnMarkAll) btnMarkAll.classList.remove('hidden');
          listEl.innerHTML = '';
          pending.forEach(n => {
            const item = document.createElement('div');
            item.className = 'p-4 hover:bg-rose-50/70 cursor-pointer transition flex items-start gap-3.5 group border-b border-gray-100 last:border-b-0';
            item.innerHTML = `
              <div class="w-9 h-9 rounded-2xl bg-rose-100 text-rose-700 font-black flex items-center justify-center text-sm shrink-0 mt-0.5 shadow-2xs">
                @
              </div>
              <div class="flex-1 min-w-0 space-y-1.5">
                <div class="flex items-center justify-between text-xs flex-wrap gap-1">
                  <div class="flex items-center gap-1.5">
                    <span class="font-black text-gray-900">${escapeHtml(n.autorNome || 'Usuário')}</span>
                    <span class="text-[9px] px-1.5 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200 font-black uppercase">App Taxação</span>
                  </div>
                  <span class="font-mono text-gray-400 text-[10px]">${escapeHtml(n.dataHora || '')}</span>
                </div>
                <div class="p-2 bg-gray-50 group-hover:bg-white rounded-xl border border-gray-150 text-xs text-gray-800 font-medium leading-relaxed transition-colors">
                  "${escapeHtml(n.texto || '')}"
                </div>
                <div class="flex items-center justify-between text-[11px] text-gray-500 pt-0.5 flex-wrap gap-1">
                  <div class="truncate text-gray-700 font-semibold flex items-center gap-1">
                    <span class="text-rose-600 font-bold">${escapeHtml(n.schoolName || 'Escola')}</span>
                    <span>&bull;</span>
                    <span class="text-gray-900 font-bold">${escapeHtml(n.tipoDoc || 'Documento')}</span>
                    ${n.servidor ? `<span class="text-gray-500 font-normal">(${escapeHtml(n.servidor)})</span>` : ''}
                  </div>
                  <span class="text-rose-600 font-bold text-xs shrink-0 flex items-center gap-1 group-hover:translate-x-1 transition-transform">
                    Abrir documento &rarr;
                  </span>
                </div>
              </div>
            `;
            item.onclick = () => handlePendingNotificationClick(n.docId, n.obsId);
            listEl.appendChild(item);
          });
        }
      }
    } catch (e) {
      console.error('Erro ao carregar notificações pendentes:', e);
    }
  };

  window.openPendingNotificationsModal = function() {
    const modal = document.getElementById('modalPendingNotifications');
    const card = document.getElementById('modalPendingNotificationsCard');
    if (!modal || !card) return;

    modal.classList.remove('hidden');
    requestAnimationFrame(() => {
      card.classList.remove('scale-95', 'opacity-0');
      card.classList.add('scale-100', 'opacity-100');
    });

    window.loadPendingNotifications();
  };

  window.closePendingNotificationsModal = function() {
    const modal = document.getElementById('modalPendingNotifications');
    const card = document.getElementById('modalPendingNotificationsCard');
    if (!modal || !card) return;

    card.classList.remove('scale-100', 'opacity-100');
    card.classList.add('scale-95', 'opacity-0');
    setTimeout(() => {
      modal.classList.add('hidden');
    }, 200);
  };

  window.handlePendingNotificationClick = async function(docId, obsId) {
    try {
      const token = window.getAuthToken ? window.getAuthToken() : (window.CURRENT_SESSION_TOKEN || sessionStorage.getItem('sisap_token') || '');
      const h = {};
      if (token) h['Authorization'] = 'Bearer ' + token;
      await fetch(`api/taxacao/notifications/${encodeURIComponent(docId)}/${encodeURIComponent(obsId)}/read`, {
        method: 'POST',
        headers: h
      }).catch(() => {});
    } finally {
      window.closePendingNotificationsModal();
      window.location.href = `index.php?view=taxacao&docId=${encodeURIComponent(docId)}&tab=observacoes`;
    }
  };

  window.markAllNotificationsAsReadModal = async function() {
    try {
      const token = window.getAuthToken ? window.getAuthToken() : (window.CURRENT_SESSION_TOKEN || sessionStorage.getItem('sisap_token') || '');
      const headers = {};
      if (token) headers['Authorization'] = 'Bearer ' + token;
      await fetch('api/taxacao/notifications/read-all', {
        method: 'POST',
        headers: headers
      });
      window.loadPendingNotifications();
    } catch (e) {}
  };

  // Fechamento via clique no fundo ou tecla ESC
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      const modal = document.getElementById('modalPendingNotifications');
      if (modal && !modal.classList.contains('hidden')) {
        window.closePendingNotificationsModal();
      }
    }
  });

  document.addEventListener('click', (e) => {
    const modal = document.getElementById('modalPendingNotifications');
    const card = document.getElementById('modalPendingNotificationsCard');
    if (modal && !modal.classList.contains('hidden') && e.target === modal) {
      window.closePendingNotificationsModal();
    }
  });

  // Carrega contagem ao carregar a página e atualiza a cada 30 segundos
  document.addEventListener('DOMContentLoaded', () => {
    const bellBtn = document.getElementById('btnHeaderBell');
    if (bellBtn) {
      window.loadPendingNotifications();
      setInterval(window.loadPendingNotifications, 30000);
    }
  });
</script>
</body>
</html>
