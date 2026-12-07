<?php
/**
 * Tela de Sistema em Manutenção - SISAP Guia Digital (PHP)
 */
require_once __DIR__ . '/../includes/icons.php';

$maintMsg = trim((string)($maintenanceInfo['message'] ?? ''));
if ($maintMsg === '') {
    $maintMsg = 'O sistema está temporariamente em manutenção programada para ajustes técnicos e melhorias. Todas as sessões operacionais foram encerradas para preservar a integridade dos registros. Retornaremos em breve.';
}
$showAdminLogin = !empty($loginError);
?>
<div class="min-h-screen flex items-center justify-center p-4 bg-gradient-to-br from-slate-50 via-gray-100 to-amber-50/40">
  <div class="max-w-lg w-full bg-white rounded-3xl p-8 sm:p-10 shadow-xl border border-amber-200/80 transition-all">

    <div class="text-center mb-6">
      <div class="w-20 h-20 mx-auto mb-4 bg-white p-2 rounded-2xl border border-gray-150 shadow-sm flex items-center justify-center">
        <img src="brasao_mg.jpg" alt="Brasão MG" class="w-full h-full object-contain" />
      </div>
      <h2 class="text-xl sm:text-2xl font-black text-gray-900 tracking-tight">SISAP DIGITAL</h2>
      <p class="text-xs font-semibold text-gray-400 mt-1 uppercase tracking-wider">SRE Januária &bull; Governo de Minas Gerais</p>
      <div class="mt-3 inline-flex items-center gap-2 px-3.5 py-1.5 bg-amber-50 text-amber-800 border border-amber-300 rounded-full text-[11px] font-black uppercase tracking-wider">
        <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
        <span>Sistema em Manutenção</span>
      </div>
    </div>

    <div class="p-5 rounded-2xl bg-amber-50/70 border border-amber-200 text-amber-950 text-xs leading-relaxed mb-6 space-y-2">
      <div class="flex items-start gap-3">
        <span class="text-amber-600 shrink-0 mt-0.5"><?= icon('alert-triangle', 20) ?></span>
        <div>
          <p class="font-black text-sm text-amber-950 mb-1">Acesso temporariamente suspenso</p>
          <p class="font-medium text-amber-900 whitespace-pre-line"><?= htmlspecialchars($maintMsg) ?></p>
        </div>
      </div>
    </div>

    <div class="flex flex-col sm:flex-row items-center justify-center gap-3 mb-4">
      <button
        type="button"
        onclick="window.location.reload()"
        class="w-full sm:w-auto px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl text-xs transition shadow-sm flex items-center justify-center gap-2 cursor-pointer"
      >
        <?= icon('refresh-cw', 15) ?>
        <span>Tentar Novamente</span>
      </button>

      <button
        type="button"
        onclick="toggleMaintenanceAdminLogin()"
        class="w-full sm:w-auto px-4 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold rounded-xl text-xs transition border border-gray-200 flex items-center justify-center gap-1.5 cursor-pointer"
      >
        <?= icon('shield-check', 15) ?>
        <span>Acesso Administrativo</span>
      </button>
    </div>

    <!-- Acesso restrito à Administração durante a manutenção -->
    <div id="adminMaintenanceLoginBox" class="<?= $showAdminLogin ? '' : 'hidden' ?> mt-6 pt-6 border-t border-gray-200">
      <p class="text-[11px] font-black uppercase tracking-wider text-gray-500 text-center mb-4">
        Login Exclusivo para Administradores
      </p>

      <?php if (!empty($loginError)): ?>
      <div class="mb-4 p-3.5 rounded-2xl bg-red-50 border border-red-200 text-red-700 text-xs font-semibold flex items-center gap-2.5">
        <?= icon('alert-circle', 17, 'text-red-500 shrink-0') ?>
        <span><?= htmlspecialchars($loginError) ?></span>
      </div>
      <?php endif; ?>

      <form method="POST" action="index.php?action=login" onsubmit="try{sessionStorage.setItem('sisap_tab_session', 'active');}catch(e){}" class="space-y-4">
        <div>
          <label class="block text-[11px] font-black uppercase tracking-wider text-gray-700 mb-1.5">Usuário ou E-mail</label>
          <input
            type="text"
            name="login"
            required
            placeholder="Login do administrador"
            class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-xs font-medium text-gray-900 placeholder:text-gray-400 focus:bg-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition"
          />
        </div>
        <div>
          <label class="block text-[11px] font-black uppercase tracking-wider text-gray-700 mb-1.5">Senha de Acesso</label>
          <input
            type="password"
            name="password"
            required
            placeholder="Digite sua senha"
            class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-xs font-medium text-gray-900 placeholder:text-gray-400 focus:bg-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition"
          />
        </div>
        <button
          type="submit"
          class="w-full py-3 px-4 bg-gray-900 hover:bg-gray-800 text-white font-bold rounded-xl text-xs transition flex items-center justify-center gap-2 cursor-pointer"
        >
          <span>Entrar como Administrador</span>
          <?= icon('arrow-right', 15) ?>
        </button>
      </form>
    </div>

  </div>
</div>
<script>
  function toggleMaintenanceAdminLogin() {
    var box = document.getElementById('adminMaintenanceLoginBox');
    if (box) {
      box.classList.toggle('hidden');
    }
  }
  try {
    sessionStorage.removeItem('sisap_tab_session');
    sessionStorage.removeItem('sisap_token');
    localStorage.removeItem('sisap_token');
    localStorage.removeItem('sisap_auth_token');
    localStorage.removeItem('sisap_user');
  } catch(e) {}
</script>
