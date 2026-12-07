<?php
declare(strict_types=1);

namespace SisRel;
?>
    </main>

    <?php if (empty($activeReportId) && !isset($reportData)): ?>
    <!-- Rodapé -->
    <footer style="border-top: 1px solid var(--border-subtle); padding: 18px 0; margin-top: auto; background: rgba(11, 15, 25, 0.5);">
      <div style="width: 95%; max-width: 95vw; margin: 0 auto; display: flex; align-items: center; justify-content: space-between; font-size: 0.8rem; color: var(--text-dim); flex-wrap: wrap; gap: 10px;">
        <div>
          <strong><?= htmlspecialchars($settings['appName'] ?? 'SisRel') ?></strong> &copy; <?= date('Y') ?> &bull; SRE Januária
        </div>
        <div style="display: flex; align-items: center; gap: 16px;">
          <span style="display: inline-flex; align-items: center; gap: 6px;">
            <span style="width: 8px; height: 8px; border-radius: 50%; background: #10b981; display: inline-block;"></span>
            Sistema Ativo
          </span>
          <span>Versão: <?= htmlspecialchars(str_replace('-sqlite', '', $settings['version'] ?? '2.0.0')) ?></span>
        </div>
      </div>
    </footer>
    <?php endif; ?>
  </div>

  <!-- Modal de Alertas e Confirmações do SisRel -->
  <div id="sisrelCustomModal" style="display:none; position:fixed; inset:0; z-index:99999; align-items:center; justify-content:center; padding:16px; background:rgba(0,0,0,0.7); backdrop-filter:blur(4px);">
    <div id="sisrelCustomModalCard" style="background:#111827; border:1px solid rgba(255,255,255,0.12); border-radius:1.25rem; max-width:440px; width:100%; box-shadow:0 25px 50px -12px rgba(0,0,0,0.5); overflow:hidden; transform:scale(0.95); transition:all 0.2s ease; opacity:0;">
      <!-- Header -->
      <div style="padding:12px 18px; border-bottom:1px solid rgba(255,255,255,0.08); display:flex; align-items:center; justify-content:space-between; background:rgba(255,255,255,0.02);">
        <span id="srmBadge" style="display:inline-flex; align-items:center; gap:6px; padding:3px 10px; border-radius:9999px; font-size:0.65rem; font-weight:800; text-transform:uppercase; letter-spacing:0.05em; background:rgba(79,70,229,0.15); color:#818cf8; border:1px solid rgba(79,70,229,0.3);">
          <span style="width:6px; height:6px; border-radius:50%; background:#818cf8;"></span> SISREL &bull; RELATÓRIOS
        </span>
        <button type="button" id="srmBtnClose" style="background:none; border:none; color:#9ca3af; cursor:pointer; font-size:18px; line-height:1; padding:4px;">&times;</button>
      </div>
      <!-- Body -->
      <div style="padding:22px 20px;">
        <div style="display:flex; align-items:flex-start; gap:16px;">
          <div id="srmIconContainer" style="width:46px; height:46px; border-radius:14px; display:flex; align-items:center; justify-content:center; flex-shrink:0;">
          </div>
          <div style="flex:1; min-width:0;">
            <h3 id="srmTitle" style="font-size:1rem; font-weight:800; color:#f9fafb; margin:0 0 6px 0; line-height:1.3;"></h3>
            <p id="srmMessage" style="font-size:0.8rem; color:#9ca3af; margin:0; line-height:1.5; white-space:pre-line;"></p>
          </div>
        </div>
      </div>
      <!-- Footer -->
      <div style="padding:12px 18px; background:rgba(0,0,0,0.2); border-top:1px solid rgba(255,255,255,0.08); display:flex; align-items:center; justify-content:flex-end; gap:10px;">
        <button type="button" id="srmBtnCancel" style="display:none; padding:8px 16px; border-radius:10px; font-size:0.75rem; font-weight:700; background:rgba(255,255,255,0.08); color:#e5e7eb; border:1px solid rgba(255,255,255,0.1); cursor:pointer;">Cancelar</button>
        <button type="button" id="srmBtnConfirm" style="padding:8px 20px; border-radius:10px; font-size:0.75rem; font-weight:700; background:#4f46e5; color:#ffffff; border:none; cursor:pointer; box-shadow:0 4px 12px rgba(79,70,229,0.3);">OK</button>
      </div>
    </div>
  </div>

  <script>
  window.showAppAlert = function(message, title, type = 'info') {
    return new Promise((resolve) => {
      const modal = document.getElementById('sisrelCustomModal');
      if (!modal) {
        window.nativeAlert ? window.nativeAlert(message) : alert(message);
        resolve();
        return;
      }
      const card = document.getElementById('sisrelCustomModalCard');
      const titleEl = document.getElementById('srmTitle');
      const msgEl = document.getElementById('srmMessage');
      const iconContainer = document.getElementById('srmIconContainer');
      const btnCancel = document.getElementById('srmBtnCancel');
      const btnConfirm = document.getElementById('srmBtnConfirm');
      const btnClose = document.getElementById('srmBtnClose');

      titleEl.innerText = title || (type === 'error' ? 'Atenção' : (type === 'success' ? 'Sucesso' : 'SisRel'));
      msgEl.innerText = String(message || '');
      btnCancel.style.display = 'none';
      btnConfirm.innerText = 'OK';

      if (type === 'success') {
        iconContainer.style.background = 'rgba(16, 185, 129, 0.15)';
        iconContainer.style.color = '#34d399';
        btnConfirm.style.background = '#059669';
        iconContainer.innerHTML = '<svg style="width:24px;height:24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>';
      } else if (type === 'error' || type === 'danger') {
        iconContainer.style.background = 'rgba(239, 68, 68, 0.15)';
        iconContainer.style.color = '#f87171';
        btnConfirm.style.background = '#dc2626';
        iconContainer.innerHTML = '<svg style="width:24px;height:24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" stroke-width="2"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 8v4m0 4h.01"/></svg>';
      } else if (type === 'warning') {
        iconContainer.style.background = 'rgba(245, 158, 11, 0.15)';
        iconContainer.style.color = '#fbbf24';
        btnConfirm.style.background = '#d97706';
        iconContainer.innerHTML = '<svg style="width:24px;height:24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>';
      } else {
        iconContainer.style.background = 'rgba(79, 70, 229, 0.15)';
        iconContainer.style.color = '#818cf8';
        btnConfirm.style.background = '#4f46e5';
        iconContainer.innerHTML = '<svg style="width:24px;height:24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" stroke-width="2"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16v-4m0-4h.01"/></svg>';
      }

      const closeHandler = () => {
        btnConfirm.removeEventListener('click', closeHandler);
        btnClose.removeEventListener('click', closeHandler);
        card.style.transform = 'scale(0.95)';
        card.style.opacity = '0';
        setTimeout(() => {
          modal.style.display = 'none';
          resolve();
        }, 150);
      };

      btnConfirm.addEventListener('click', closeHandler, { once: true });
      btnClose.addEventListener('click', closeHandler, { once: true });

      modal.style.display = 'flex';
      requestAnimationFrame(() => {
        card.style.transform = 'scale(1)';
        card.style.opacity = '1';
        btnConfirm.focus();
      });
    });
  };

  window.showAppConfirm = function(message, title, type = 'warning', confirmText = 'Confirmar', cancelText = 'Cancelar') {
    return new Promise((resolve) => {
      const modal = document.getElementById('sisrelCustomModal');
      if (!modal) {
        const res = window.nativeConfirm ? window.nativeConfirm(message) : confirm(message);
        resolve(res);
        return;
      }
      const card = document.getElementById('sisrelCustomModalCard');
      const titleEl = document.getElementById('srmTitle');
      const msgEl = document.getElementById('srmMessage');
      const iconContainer = document.getElementById('srmIconContainer');
      const btnCancel = document.getElementById('srmBtnCancel');
      const btnConfirm = document.getElementById('srmBtnConfirm');
      const btnClose = document.getElementById('srmBtnClose');

      titleEl.innerText = title || 'Confirmação SisRel';
      msgEl.innerText = String(message || '');
      btnCancel.style.display = 'inline-block';
      btnCancel.innerText = cancelText;
      btnConfirm.innerText = confirmText;

      if (type === 'danger') {
        iconContainer.style.background = 'rgba(239, 68, 68, 0.15)';
        iconContainer.style.color = '#f87171';
        btnConfirm.style.background = '#dc2626';
        iconContainer.innerHTML = '<svg style="width:24px;height:24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>';
      } else if (type === 'success') {
        iconContainer.style.background = 'rgba(16, 185, 129, 0.15)';
        iconContainer.style.color = '#34d399';
        btnConfirm.style.background = '#059669';
        iconContainer.innerHTML = '<svg style="width:24px;height:24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>';
      } else {
        iconContainer.style.background = 'rgba(245, 158, 11, 0.15)';
        iconContainer.style.color = '#fbbf24';
        btnConfirm.style.background = '#d97706';
        iconContainer.innerHTML = '<svg style="width:24px;height:24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>';
      }

      const cleanupAndResolve = (val) => {
        card.style.transform = 'scale(0.95)';
        card.style.opacity = '0';
        setTimeout(() => {
          modal.style.display = 'none';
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

      modal.style.display = 'flex';
      requestAnimationFrame(() => {
        card.style.transform = 'scale(1)';
        card.style.opacity = '1';
        btnConfirm.focus();
      });
    });
  };

  if (!window.nativeAlert) {
    window.nativeAlert = window.alert;
    window.alert = function(msg) {
      return window.showAppAlert(msg);
    };
  }
  </script>

  <!-- Biblioteca Local SheetJS (Zero dependência externa) -->
  <script src="<?= htmlspecialchars($baseUrl) ?>/assets/js/xlsx.full.min.js"></script>

  <!-- Script Principal da Aplicação Vanilla JS -->
  <script src="<?= htmlspecialchars($baseUrl) ?>/assets/js/app.js?v=<?= file_exists(__DIR__ . '/../../assets/js/app.js') ? filemtime(__DIR__ . '/../../assets/js/app.js') : time() ?>"></script>
</body>
</html>
