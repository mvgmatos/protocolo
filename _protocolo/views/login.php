<?php
/**
 * Tela de Login - SISAP Guia Digital (PHP)
 */
require_once __DIR__ . '/../includes/icons.php';
?>
<div class="min-h-[calc(100vh-80px)] flex items-center justify-center p-4 bg-gradient-to-br from-slate-50 via-gray-100 to-blue-50/30">
  <div class="max-w-md w-full bg-white rounded-3xl p-8 sm:p-10 shadow-xl border border-gray-150 transition-all">
    
    <div class="text-center mb-8">
      <div class="w-20 h-20 mx-auto mb-4 bg-white p-2 rounded-2xl border border-gray-150 shadow-sm flex items-center justify-center">
        <img src="brasao_mg.jpg" alt="Brasão MG" class="w-full h-full object-contain" />
      </div>
      <h2 class="text-xl sm:text-2xl font-black text-gray-900 tracking-tight">SISAP DIGITAL</h2>
      <p class="text-xs font-semibold text-gray-400 mt-1 uppercase tracking-wider">SRE Januária &bull; Governo de Minas Gerais</p>
      <div class="mt-2 inline-block px-3 py-1 bg-blue-50 text-blue-700 border border-blue-200/80 rounded-full text-[10px] font-extrabold uppercase tracking-widest">
        Acesso Institucional
      </div>
    </div>

    <?php if (!empty($loginError)): ?>
    <div class="mb-6 p-4 rounded-2xl bg-red-50 border border-red-200 text-red-700 text-xs font-semibold flex items-center gap-3">
      <?= icon('alert-circle', 18, 'text-red-500 shrink-0') ?>
      <span><?= htmlspecialchars($loginError) ?></span>
    </div>
    <?php endif; ?>

    <form method="POST" action="index.php?action=login" onsubmit="try{sessionStorage.setItem('sisap_tab_session', 'active');}catch(e){}" class="space-y-5">
      <div>
        <label class="block text-xs font-black uppercase tracking-wider text-gray-700 mb-2">Usuário ou E-mail</label>
        <div class="relative flex items-center">
          <span class="absolute top-0 bottom-0 left-0 pl-3.5 flex items-center text-gray-400 pointer-events-none" style="top:0; bottom:0; left:14px; display:flex; align-items:center;">
            <?= icon('user', 18) ?>
          </span>
          <input 
            type="text" 
            name="login" 
            required 
            placeholder="Digite seu login institucional" 
            class="w-full pl-11 pr-4 py-3 bg-gray-50 border border-gray-200 rounded-2xl text-xs font-medium text-gray-900 placeholder:text-gray-400 focus:bg-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition"
          />
        </div>
      </div>

      <div>
        <label class="block text-xs font-black uppercase tracking-wider text-gray-700 mb-2">Senha de Acesso</label>
        <div class="relative flex items-center">
          <span class="absolute top-0 bottom-0 left-0 pl-3.5 flex items-center text-gray-400 pointer-events-none" style="top:0; bottom:0; left:14px; display:flex; align-items:center;">
            <?= icon('lock', 18) ?>
          </span>
          <input 
            type="password" 
            name="password" 
            required 
            placeholder="Digite sua senha" 
            class="w-full pl-11 pr-4 py-3 bg-gray-50 border border-gray-200 rounded-2xl text-xs font-medium text-gray-900 placeholder:text-gray-400 focus:bg-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition"
          />
        </div>
      </div>

      <button 
        type="submit" 
        class="w-full py-3.5 px-4 bg-blue-600 hover:bg-blue-700 active:scale-[0.99] text-white font-bold rounded-2xl text-xs transition-all shadow-md shadow-blue-500/20 flex items-center justify-center gap-2"
      >
        <span>Entrar no Sistema</span>
        <?= icon('arrow-right', 16) ?>
      </button>
    </form>

    <div class="mt-8 pt-6 border-t border-gray-100 text-center">
      <p class="text-[11px] text-gray-500 font-medium">
        Primeiro acesso? Entre com a senha inicial fornecida pelo admin e faça a alteração obrigatória solicitada em tela.
      </p>
    </div>

  </div>
</div>
<script>
  try {
    sessionStorage.removeItem('sisap_tab_session');
    sessionStorage.removeItem('sisap_token');
    localStorage.removeItem('sisap_token');
    localStorage.removeItem('sisap_auth_token');
    localStorage.removeItem('sisap_user');
  } catch(e) {}
</script>
