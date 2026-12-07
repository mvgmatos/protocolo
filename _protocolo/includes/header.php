<?php
/**
 * Cabeçalho e Barra de Navegação do SISAP (PHP)
 */
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/../lib/auth.php';

$currentUser = getAuthenticatedUser();
?>
<header class="bg-white border-b border-gray-200 sticky top-0 z-40 shadow-xs print:hidden">
  <div class="max-w-[1920px] mx-auto px-4 sm:px-6 lg:px-8">
    <div class="flex items-center justify-between h-20">
      
      <!-- Lado Esquerdo: Identidade Visual Oficial -->
      <div class="flex items-center gap-4">
        <a href="index.php?view=home" class="flex items-center gap-3.5 group cursor-pointer" title="Ir para a página inicial">
          <div class="w-12 h-12 shrink-0 rounded-xl overflow-hidden border border-gray-150 shadow-xs flex items-center justify-center bg-white p-0.5">
            <img src="brasao_mg.jpg" alt="Brasão de Minas Gerais" class="w-full h-full object-contain" />
          </div>
          <div>
            <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Estado de Minas Gerais</div>
            <h1 class="text-base sm:text-lg font-black text-gray-900 tracking-tight group-hover:text-blue-600 transition-colors">
              SISAP - GUIA DE OCORRÊNCIA DIGITAL
            </h1>
            <div class="text-[11px] font-semibold text-gray-500">
              SRE Januária &bull; Diretoria de Pessoal - DIPE
            </div>
          </div>
        </a>
      </div>

      <!-- Lado Direito: Navegação, Usuário e Controles -->
      <?php if ($currentUser): ?>
      <div class="flex items-center gap-2 sm:gap-3">
        
        <!-- Botões de Navegação Principal -->
        <nav class="hidden xl:flex items-center gap-1 bg-gray-50 p-1 rounded-2xl border border-gray-200/80">
          <?php if (($currentUser['role'] ?? '') !== 'Apoio SISAP'): ?>
          <a href="index.php?view=schools" class="px-3 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5 <?= (!isset($_GET['view']) || $_GET['view'] === 'home' || $_GET['view'] === 'school' || $_GET['view'] === 'schools' || $_GET['view'] === 'guide') ? 'bg-blue-600 text-white shadow-xs' : 'text-gray-600 hover:text-blue-600 hover:bg-blue-50' ?>">
            <?= icon('file-text', 16) ?>
            <span>Guias de Escolas</span>
          </a>
          <?php endif; ?>

          <a href="index.php?view=taxacao" class="px-3 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5 <?= (isset($_GET['view']) && in_array($_GET['view'], ['taxacao', 'taxacao_relatorio'], true)) ? 'bg-rose-600 text-white shadow-xs' : 'text-gray-600 hover:text-rose-600 hover:bg-rose-50' ?>">
            <?= icon('currency-real', 16) ?>
            <span>App Taxação</span>
          </a>

          <?php if (($currentUser['role'] ?? '') !== 'Apoio SISAP'): ?>
          <a href="index.php?view=escala_ferias" class="px-3 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5 <?= (isset($_GET['view']) && $_GET['view'] === 'escala_ferias') ? 'bg-emerald-600 text-white shadow-xs' : 'text-gray-600 hover:text-emerald-600 hover:bg-emerald-50' ?>">
            <?= icon('calendar-days', 16) ?>
            <span>Escala de Férias</span>
          </a>
          <?php endif; ?>

          <a href="index.php?view=ferramentas" class="px-3 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5 <?= (isset($_GET['view']) && $_GET['view'] === 'ferramentas') ? 'bg-white text-purple-600 shadow-xs border border-gray-150' : 'text-gray-600 hover:text-purple-600 hover:bg-purple-50' ?>">
            <?= icon('calculator', 16) ?>
            <span>Ferramentas</span>
          </a>

          <a href="index.php?view=avisos" class="px-3 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5 <?= (isset($_GET['view']) && $_GET['view'] === 'avisos') ? 'bg-white text-amber-600 shadow-xs border border-gray-150' : 'text-gray-600 hover:text-amber-600 hover:bg-amber-50' ?>">
            <?= icon('megaphone', 16) ?>
            <span>Avisos</span>
          </a>

          <?php if (in_array($currentUser['role'], ['Administrador', 'Apoio Admin'])): ?>
          <a href="index.php?view=admin" class="px-3 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5 <?= (isset($_GET['view']) && $_GET['view'] === 'admin') ? 'bg-white text-indigo-600 shadow-xs border border-gray-150' : 'text-gray-600 hover:text-indigo-600 hover:bg-indigo-50' ?>">
            <?= icon('shield-check', 16) ?>
            <span>Administração</span>
          </a>
          <?php endif; ?>
        </nav>

        <!-- Sininho de Notificações de Taxação -->
        <div class="relative" id="notificationsContainer">
          <button 
            type="button" 
            onclick="openPendingNotificationsModal()" 
            class="p-2.5 rounded-xl border border-gray-200 text-gray-600 hover:text-rose-600 hover:border-rose-200 hover:bg-rose-50/50 transition relative cursor-pointer" 
            title="Notificações Pendentes"
            id="btnHeaderBell"
          >
            <?= icon('bell', 18) ?>
            <span id="unreadBadge" class="hidden absolute -top-1.5 -right-1.5 bg-rose-600 text-white text-[10px] font-black w-4 h-4 rounded-full flex items-center justify-center shadow-xs">0</span>
          </button>
        </div>

        <!-- Perfil do Usuário Logado -->
        <div class="flex items-center gap-3 pl-2 sm:border-l border-gray-200">
          <div class="hidden sm:flex flex-col text-right">
            <span class="text-xs font-bold text-gray-900 uppercase tracking-tight max-w-[160px] truncate" title="<?= htmlspecialchars($currentUser['name']) ?>">
              <?= htmlspecialchars($currentUser['name']) ?>
            </span>
            <div class="flex items-center justify-end gap-1.5 mt-0.5">
              <span class="text-[10px] font-extrabold uppercase px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200">
                <?= htmlspecialchars($currentUser['role']) ?>
              </span>
              <?php if (!empty($currentUser['masp'])): ?>
              <span class="text-[10px] font-mono text-gray-400 font-semibold">
                <?= htmlspecialchars($currentUser['masp']) ?>
              </span>
              <?php endif; ?>
            </div>
          </div>

          <!-- Botão Sair -->
          <a href="index.php?action=logout" onclick="try{sessionStorage.removeItem('sisap_tab_session');sessionStorage.removeItem('sisap_token');localStorage.removeItem('sisap_token');localStorage.removeItem('sisap_auth_token');localStorage.removeItem('sisap_user');}catch(e){}" class="p-2.5 rounded-xl border border-gray-200 text-gray-500 hover:text-red-600 hover:bg-red-50 hover:border-red-200 transition-colors" title="Encerrar Sessão">
            <?= icon('log-out', 18) ?>
          </a>
        </div>

      </div>
      <?php endif; ?>

    </div>
  </div>
</header>
<?php if ($currentUser && isMaintenanceMode()): ?>
<div class="bg-amber-500 text-amber-950 border-b border-amber-600/40 px-4 py-2 text-xs font-bold print:hidden">
  <div class="max-w-[1920px] mx-auto flex flex-wrap items-center justify-between gap-2">
    <div class="flex items-center gap-2">
      <?= icon('alert-triangle', 16, 'shrink-0') ?>
      <span>MODO MANUTENÇÃO ATIVO &mdash; Todas as sessões não-administrativas foram encerradas. Apenas Administradores têm acesso ao sistema.</span>
    </div>
    <a href="index.php?view=admin&tab=settings" class="px-3 py-1 bg-amber-950 hover:bg-black text-white rounded-lg text-[11px] font-black transition">
      Gerenciar / Desativar
    </a>
  </div>
</div>
<?php endif; ?>
