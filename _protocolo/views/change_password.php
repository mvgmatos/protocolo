<?php
/**
 * Tela de Alteração Obrigatória de Senha Inicial (PHP)
 */
require_once __DIR__ . '/../includes/icons.php';
?>
<div class="min-h-[calc(100vh-80px)] flex items-center justify-center p-4 bg-gradient-to-br from-slate-50 via-gray-100 to-amber-50/20">
  <div class="max-w-md w-full bg-white rounded-3xl p-8 sm:p-10 shadow-xl border border-gray-150 transition-all">
    
    <div class="text-center mb-8">
      <div class="w-16 h-16 mx-auto mb-4 bg-amber-50 text-amber-600 rounded-2xl border border-amber-200 shadow-sm flex items-center justify-center">
        <?= icon('shield-alert', 28) ?>
      </div>
      <h2 class="text-xl font-black text-gray-900 tracking-tight">Alteração Obrigatória de Senha</h2>
      <p class="text-xs font-semibold text-gray-500 mt-2 leading-relaxed">
        Por segurança institucional, sua senha inicial deve ser substituída por uma nova senha exclusiva.
      </p>
    </div>

    <?php if (!empty($pwdError)): ?>
    <div class="mb-6 p-4 rounded-2xl bg-red-50 border border-red-200 text-red-700 text-xs font-semibold flex items-center gap-3">
      <?= icon('alert-circle', 18, 'text-red-500 shrink-0') ?>
      <span><?= htmlspecialchars($pwdError) ?></span>
    </div>
    <?php endif; ?>

    <form method="POST" action="index.php?action=change_password" class="space-y-5">
      <div>
        <label class="block text-xs font-black uppercase tracking-wider text-gray-700 mb-2">Nova Senha</label>
        <div class="relative flex items-center">
          <span class="absolute top-0 bottom-0 left-0 pl-3.5 flex items-center text-gray-400 pointer-events-none" style="top:0; bottom:0; left:14px; display:flex; align-items:center;">
            <?= icon('lock', 18) ?>
          </span>
          <input 
            type="password" 
            name="new_password" 
            required 
            placeholder="Mínimo 6 caracteres" 
            minlength="6"
            class="w-full pl-11 pr-4 py-3 bg-gray-50 border border-gray-200 rounded-2xl text-xs font-medium text-gray-900 focus:bg-white focus:ring-2 focus:ring-blue-500 outline-none transition"
          />
        </div>
      </div>

      <div>
        <label class="block text-xs font-black uppercase tracking-wider text-gray-700 mb-2">Confirme a Nova Senha</label>
        <div class="relative flex items-center">
          <span class="absolute top-0 bottom-0 left-0 pl-3.5 flex items-center text-gray-400 pointer-events-none" style="top:0; bottom:0; left:14px; display:flex; align-items:center;">
            <?= icon('check-circle-2', 18) ?>
          </span>
          <input 
            type="password" 
            name="confirm_password" 
            required 
            placeholder="Digite a senha novamente" 
            minlength="6"
            class="w-full pl-11 pr-4 py-3 bg-gray-50 border border-gray-200 rounded-2xl text-xs font-medium text-gray-900 focus:bg-white focus:ring-2 focus:ring-blue-500 outline-none transition"
          />
        </div>
      </div>

      <button 
        type="submit" 
        class="w-full py-3.5 px-4 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-2xl text-xs transition-all shadow-md shadow-emerald-500/20 flex items-center justify-center gap-2"
      >
        <span>Salvar e Acessar o Sistema</span>
        <?= icon('arrow-right', 16) ?>
      </button>
    </form>

  </div>
</div>
