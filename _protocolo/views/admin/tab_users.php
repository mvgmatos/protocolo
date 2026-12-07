<?php
/**
 * Tab 1: Gestão de Usuários (100% fiel ao layout original com Ações em Lote)
 */
$roleCounts = [
    'Escola' => 0,
    'Taxador' => 0,
    'Inspetor' => 0,
    'Diretor' => 0,
    'Apoio Admin' => 0,
    'Apoio SISAP' => 0,
    'Administrador' => 0
];
$totalUsersCount = count($users);
$defaultPasswordCount = 0;
$updatedPasswordCount = 0;
$activeUsersCount = 0;
$inactiveUsersCount = 0;

foreach ($users as $u) {
    $r = $u['role'] ?? 'Escola';
    if (isset($roleCounts[$r])) {
        $roleCounts[$r]++;
    } else {
        $roleCounts[$r] = 1;
    }
    if (!empty($u['mustChangePassword'])) {
        $defaultPasswordCount++;
    } else {
        $updatedPasswordCount++;
    }
    $uActive = !isset($u['isActive']) || (bool)$u['isActive'];
    if ($uActive) {
        $activeUsersCount++;
    } else {
        $inactiveUsersCount++;
    }
}
?>
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden font-sans">
  <!-- Resumo Rápido de Senhas e Status -->
  <div class="px-4 py-2.5 border-b border-gray-100 bg-white flex flex-wrap items-center justify-between gap-2 text-xs">
    <div class="flex flex-wrap items-center gap-2">
      <button
        type="button"
        onclick="quickFilterPassword('all')"
        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-gray-50 hover:bg-gray-100 text-gray-700 border border-gray-200 font-bold cursor-pointer transition"
        title="Mostrar todos os usuários"
      >
        <span>Total:</span>
        <span class="text-gray-900 font-black"><?= $totalUsersCount ?></span>
      </button>
      <button
        type="button"
        onclick="quickFilterPassword('updated')"
        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 font-bold cursor-pointer transition"
        title="Filtrar usuários que já atualizaram a senha após o primeiro acesso"
      >
        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
        <span>Senha Atualizada:</span>
        <span class="font-black"><?= $updatedPasswordCount ?></span>
      </button>
      <button
        type="button"
        onclick="quickFilterPassword('default')"
        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-bold cursor-pointer transition"
        title="Filtrar usuários que ainda estão com a senha padrão (pendente troca no 1º acesso)"
      >
        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
        <span>Senha Padrão (1º Acesso):</span>
        <span class="font-black"><?= $defaultPasswordCount ?></span>
      </button>
    </div>
    <div class="flex items-center gap-2 text-[11px] text-gray-500 font-semibold">
      <span class="text-emerald-700"><?= $activeUsersCount ?> ativos</span>
      <span>&bull;</span>
      <span class="text-rose-700"><?= $inactiveUsersCount ?> inativos</span>
    </div>
  </div>

  <div class="px-4 py-3 border-b border-gray-100 flex flex-col md:flex-row justify-between items-center gap-3 bg-gray-50/50">
    <div class="flex flex-col sm:flex-row sm:flex-wrap items-center gap-2.5 w-full md:w-auto flex-1 max-w-4xl">
      <div class="relative w-full sm:w-64">
        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none">
          <?= icon('search', 15) ?>
        </span>
        <input 
          type="text" 
          id="adminUserSearch"
          placeholder="Pesquisar por nome, email ou MASP..."
          class="w-full pl-9 pr-3 py-1.5 bg-white border border-gray-200 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none transition-all text-xs"
          oninput="filterUsersTable()"
        />
      </div>
      <div class="relative w-full sm:w-40">
        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none">
          <?= icon('filter', 14) ?>
        </span>
        <select
          id="adminUserRoleFilter"
          onchange="filterUsersTable()"
          class="w-full pl-8 pr-7 py-1.5 bg-white border border-gray-200 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none transition-all text-xs text-gray-700 cursor-pointer font-medium"
        >
          <option value="all">Todos os Perfis</option>
          <option value="Administrador">Administrador</option>
          <option value="Taxador">Taxador</option>
          <option value="Escola">Escola</option>
          <option value="Apoio Admin">Apoio Admin</option>
          <option value="Apoio SISAP">Apoio SISAP</option>
          <option value="Inspetor">Inspetor</option>
          <option value="Diretor">Diretor</option>
        </select>
      </div>
      <div class="relative w-full sm:w-36">
        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none">
          <?= icon('shield-check', 14) ?>
        </span>
        <select
          id="adminUserStatusFilter"
          onchange="filterUsersTable()"
          class="w-full pl-8 pr-7 py-1.5 bg-white border border-gray-200 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none transition-all text-xs text-gray-700 cursor-pointer font-medium"
        >
          <option value="all">Todos os Status</option>
          <option value="active">Apenas Ativos</option>
          <option value="inactive">Apenas Inativos</option>
        </select>
      </div>
      <div class="relative w-full sm:w-48">
        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none">
          <?= icon('key', 14) ?>
        </span>
        <select
          id="adminUserPasswordFilter"
          onchange="filterUsersTable()"
          class="w-full pl-8 pr-7 py-1.5 bg-white border border-gray-200 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none transition-all text-xs text-gray-700 cursor-pointer font-medium"
        >
          <option value="all">Todas as Senhas</option>
          <option value="default">Senha Padrão (1º Acesso)</option>
          <option value="updated">Senha Atualizada</option>
        </select>
      </div>
    </div>

    <div class="flex items-center gap-2 w-full md:w-auto justify-end flex-wrap">
      <!-- Seletor Rápido: Selecionar Todos do Perfil -->
      <div class="relative">
        <select
          id="batchSelectRoleDropdown"
          onchange="selectUsersByRole(this.value); this.value='';"
          class="pl-3 pr-8 py-1.5 bg-white border border-blue-200 text-blue-700 hover:bg-blue-50 rounded-lg outline-none transition-all text-xs font-bold cursor-pointer shadow-2xs"
          title="Selecionar todos os usuários de um determinado perfil para ação em lote"
        >
          <option value="">Marcar por Perfil...</option>
          <option value="all">Marcar Todos os Visíveis</option>
          <option value="Escola">Todos: Escola (<?= $roleCounts['Escola'] ?? 0 ?>)</option>
          <option value="Taxador">Todos: Taxador (<?= $roleCounts['Taxador'] ?? 0 ?>)</option>
          <option value="Inspetor">Todos: Inspetor (<?= $roleCounts['Inspetor'] ?? 0 ?>)</option>
          <option value="Diretor">Todos: Diretor (<?= $roleCounts['Diretor'] ?? 0 ?>)</option>
          <option value="Apoio Admin">Todos: Apoio Admin (<?= $roleCounts['Apoio Admin'] ?? 0 ?>)</option>
          <option value="Apoio SISAP">Todos: Apoio SISAP (<?= $roleCounts['Apoio SISAP'] ?? 0 ?>)</option>
          <option value="Administrador">Todos: Administrador (<?= $roleCounts['Administrador'] ?? 0 ?>)</option>
          <option value="clear">✕ Desmarcar Todos</option>
        </select>
      </div>

      <button 
        type="button"
        onclick="openNewUserModal()"
        class="flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 hover:bg-blue-700 active:scale-[0.98] text-white rounded-lg text-xs font-bold transition-all shadow-xs shrink-0 cursor-pointer"
      >
        <?= icon('plus', 15) ?>
        <span>Novo Usuário</span>
      </button>
    </div>
  </div>

  <!-- Barra de Ações em Lote (exibida quando 1+ usuários estão marcados) -->
  <div id="userBatchActionBar" class="hidden px-4 py-2.5 bg-gradient-to-r from-blue-50 via-indigo-50 to-blue-50 border-b border-blue-100 flex flex-wrap items-center justify-between gap-3 transition-all animate-fadeIn">
    <div class="flex items-center gap-3">
      <span class="inline-flex items-center justify-center px-2.5 py-1 rounded-full bg-blue-600 text-white text-xs font-bold shadow-2xs" id="batchSelectedCount">
        0 selecionados
      </span>
      <span class="text-xs text-blue-900 font-semibold" id="batchSelectedSummary">
        Ações disponíveis para os usuários marcados:
      </span>
    </div>
    
    <div class="flex items-center gap-2 flex-wrap">
      <!-- Ativar em lote -->
      <button 
        type="button" 
        onclick="executeBatchStatusChange(true)"
        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 active:scale-95 text-white rounded-lg text-xs font-bold transition shadow-xs cursor-pointer"
        title="Ativar o acesso de todos os usuários selecionados"
      >
        <?= icon('user-check', 14) ?>
        <span>Ativar Selecionados</span>
      </button>

      <!-- Desativar em lote -->
      <button 
        type="button" 
        onclick="executeBatchStatusChange(false)"
        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-rose-600 hover:bg-rose-700 active:scale-95 text-white rounded-lg text-xs font-bold transition shadow-xs cursor-pointer"
        title="Desativar o acesso de todos os usuários selecionados"
      >
        <?= icon('user-x', 14) ?>
        <span>Desativar Selecionados</span>
      </button>

      <!-- Desmarcar todos -->
      <button 
        type="button" 
        onclick="clearUserSelection()"
        class="px-2.5 py-1.5 text-xs font-semibold text-gray-600 hover:text-gray-900 hover:bg-gray-200/60 rounded-lg transition cursor-pointer"
        title="Desmarcar todos"
      >
        Desmarcar
      </button>
    </div>
  </div>

  <div class="overflow-x-auto w-full">
    <table class="w-full text-left border-collapse" id="adminUsersTable">
      <thead class="bg-gray-50/80 border-b border-gray-200">
        <tr>
          <th class="py-2.5 px-3 text-center w-10">
            <input 
              type="checkbox" 
              id="selectAllUsersCheck" 
              onchange="toggleSelectAllUsers(this.checked)"
              title="Selecionar / Desmarcar todos os visíveis"
              class="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500 cursor-pointer"
            />
          </th>
          <th class="py-2.5 px-3 text-xs font-bold text-gray-600 uppercase tracking-wider">Nome</th>
          <th class="py-2.5 px-3 text-xs font-bold text-gray-600 uppercase tracking-wider w-28">MASP</th>
          <th class="py-2.5 px-3 text-xs font-bold text-gray-600 uppercase tracking-wider w-28">Função</th>
          <th class="py-2.5 px-3 text-xs font-bold text-gray-600 uppercase tracking-wider">Email / Login</th>
          <th class="py-2.5 px-3 text-xs font-bold text-gray-600 uppercase tracking-wider text-center w-36">Senha</th>
          <th class="py-2.5 px-3 text-xs font-bold text-gray-600 uppercase tracking-wider text-center w-28">Status</th>
          <th class="py-2.5 px-3 text-xs font-bold text-gray-600 uppercase tracking-wider text-right w-28">Ações</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-gray-50" id="adminUsersTbody">
        <?php foreach ($users as $u): 
          $uName = $u['name'] ?? '';
          $uEmail = $u['email'] ?? '';
          $uMasp = formatMasp($u['masp'] ?? '');
          $uRole = $u['role'] ?? 'Escola';
          $uLogin = $u['login'] ?? (explode('@', $uEmail)[0]);
          $assignedCount = count($u['assignedSchools'] ?? []);
          $isActive = !isset($u['isActive']) || (bool)$u['isActive'];
          $hasDefaultPassword = !empty($u['mustChangePassword']);

          $roleBadgeClass = 'bg-green-50 text-green-700 border-green-200';
          if ($uRole === 'Administrador') $roleBadgeClass = 'bg-purple-50 text-purple-700 border-purple-200';
          elseif ($uRole === 'Diretor') $roleBadgeClass = 'bg-indigo-50 text-indigo-700 border-indigo-200';
          elseif ($uRole === 'Taxador') $roleBadgeClass = 'bg-blue-50 text-blue-700 border-blue-200';
          elseif ($uRole === 'Apoio Admin') $roleBadgeClass = 'bg-teal-50 text-teal-700 border-teal-200';
          elseif ($uRole === 'Apoio SISAP' || $uRole === 'Apoio') $roleBadgeClass = 'bg-cyan-50 text-cyan-700 border-cyan-200';
          elseif ($uRole === 'Inspetor') $roleBadgeClass = 'bg-orange-50 text-orange-700 border-orange-200';
        ?>
        <tr 
          class="hover:bg-blue-50/30 transition-colors user-row <?= !$isActive ? 'bg-rose-50/20' : '' ?>"
          data-name="<?= htmlspecialchars(mb_strtolower($uName)) ?>"
          data-email="<?= htmlspecialchars(mb_strtolower($uEmail)) ?>"
          data-masp="<?= htmlspecialchars(mb_strtolower($uMasp)) ?>"
          data-role="<?= htmlspecialchars($uRole) ?>"
          data-status="<?= $isActive ? 'active' : 'inactive' ?>"
          data-password-status="<?= $hasDefaultPassword ? 'default' : 'updated' ?>"
        >
          <td class="py-2.5 px-3 text-center w-10">
            <input 
              type="checkbox" 
              class="user-row-checkbox w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500 cursor-pointer"
              value="<?= htmlspecialchars($uEmail) ?>"
              data-name="<?= htmlspecialchars($uName) ?>"
              data-role="<?= htmlspecialchars($uRole) ?>"
              data-is-active="<?= $isActive ? '1' : '0' ?>"
              data-is-current="<?= ($uEmail === ($currentUser['email'] ?? '')) ? '1' : '0' ?>"
              onchange="onUserRowCheckboxChange(this)"
            />
          </td>
          <td class="py-2.5 px-3">
            <div class="flex items-center gap-2">
              <span class="text-xs font-bold <?= $isActive ? 'text-gray-900' : 'text-gray-500' ?>"><?= htmlspecialchars($uName) ?></span>
              <?php if ($assignedCount > 0): ?>
                <span 
                  class="text-[10px] text-blue-700 bg-blue-50 font-semibold px-1.5 py-0.5 rounded border border-blue-200 shrink-0" 
                  title="<?= $assignedCount ?> escola(s) atribuída(s)"
                >
                  <?= $assignedCount ?> esc.
                </span>
              <?php endif; ?>
            </div>
          </td>
          <td class="py-2.5 px-3 whitespace-nowrap">
            <span class="text-xs font-mono font-medium text-gray-700 bg-gray-50 px-1.5 py-0.5 rounded border border-gray-200/70">
              <?= htmlspecialchars($uMasp ?: '—') ?>
            </span>
          </td>
          <td class="py-2.5 px-3 whitespace-nowrap">
            <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide border shadow-2xs <?= $roleBadgeClass ?>">
              <?= htmlspecialchars($uRole) ?>
            </span>
          </td>
          <td class="py-2.5 px-3 text-xs text-gray-600 whitespace-nowrap">
            <div class="font-medium text-gray-900 leading-tight"><?= htmlspecialchars($uEmail) ?></div>
            <div class="text-[10px] text-gray-400 font-mono leading-tight mt-0.5">
              login: <span class="text-gray-600 font-semibold"><?= htmlspecialchars($uLogin) ?></span>
            </div>
          </td>
          <td class="py-2.5 px-3 text-center whitespace-nowrap">
            <?php if ($hasDefaultPassword): ?>
              <span
                class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wide bg-amber-50 text-amber-800 border border-amber-200"
                title="Usuário ainda está com a senha padrão/inicial e deverá alterá-la no próximo acesso"
              >
                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                Senha Padrão
              </span>
            <?php else: ?>
              <span
                class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wide bg-blue-50 text-blue-700 border border-blue-200"
                title="Usuário já atualizou a senha pessoal após o primeiro acesso"
              >
                <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>
                Atualizada
              </span>
            <?php endif; ?>
          </td>
          <td class="py-2.5 px-3 text-center whitespace-nowrap">
            <?php if ($isActive): ?>
              <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wide bg-emerald-50 text-emerald-700 border border-emerald-200" title="Acesso Ativo">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                Ativo
              </span>
            <?php else: ?>
              <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wide bg-rose-50 text-rose-700 border border-rose-200" title="Acesso Revogado / Suspenso">
                <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                Inativo
              </span>
            <?php endif; ?>
          </td>
          <td class="py-2.5 px-3 text-right whitespace-nowrap">
            <div class="inline-flex items-center justify-end gap-1">
              <?php if ($uEmail !== $currentUser['email']): ?>
                <button 
                  type="button"
                  onclick="toggleUserStatusAction('<?= htmlspecialchars($uEmail) ?>', '<?= htmlspecialchars(addslashes($uName)) ?>', <?= $isActive ? 'false' : 'true' ?>)"
                  class="p-1.5 <?= $isActive ? 'text-gray-400 hover:text-rose-600 hover:bg-rose-50' : 'text-rose-600 hover:text-emerald-600 hover:bg-emerald-50' ?> rounded-lg transition-colors cursor-pointer"
                  title="<?= $isActive ? 'Desativar Usuário (Revogar Acesso Imediato)' : 'Ativar Usuário (Liberar Acesso)' ?>"
                >
                  <?= icon($isActive ? 'user-x' : 'user-check', 14) ?>
                </button>
              <?php else: ?>
                <span class="p-1.5 text-gray-300 cursor-not-allowed" title="Você não pode desativar o seu próprio usuário">
                  <?= icon('user-check', 14) ?>
                </span>
              <?php endif; ?>
              <button 
                type="button"
                onclick='openEditUserModal(<?= json_encode($u) ?>)'
                class="p-1.5 text-gray-400 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition-colors cursor-pointer"
                title="Editar Usuário"
              >
                <?= icon('pencil', 14) ?>
              </button>
              <button 
                type="button"
                onclick="resetUserPasswordAction('<?= htmlspecialchars($uEmail) ?>', '<?= htmlspecialchars(addslashes($uName)) ?>')"
                class="p-1.5 text-gray-400 hover:text-amber-600 hover:bg-amber-50 rounded-lg transition-colors cursor-pointer"
                title="Redefinir Senha para o padrão inicial (123456)"
              >
                <?= icon('key', 14) ?>
              </button>
              <?php if ($uEmail !== $currentUser['email']): ?>
                <button 
                  type="button"
                  onclick="deleteUserAction('<?= htmlspecialchars($uEmail) ?>', '<?= htmlspecialchars(addslashes($uName)) ?>', <?= $assignedCount ?>)"
                  class="p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors cursor-pointer"
                  title="Excluir Usuário"
                >
                  <?= icon('trash-2', 14) ?>
                </button>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal Novo Usuário -->
<div id="modalNewUser" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40 backdrop-blur-xs">
  <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-gray-100 overflow-hidden transform transition-all">
    <div class="p-5 border-b border-gray-100 flex items-center justify-between bg-gray-50/50">
      <h3 class="text-base font-bold text-gray-900">Novo Usuário</h3>
      <button type="button" onclick="closeNewUserModal()" class="text-gray-400 hover:text-gray-600 p-1 rounded-lg">
        <?= icon('x', 18) ?>
      </button>
    </div>
    <form onsubmit="handleCreateUser(event)" class="p-5 space-y-4 text-xs">
      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Nome Completo</label>
        <input type="text" id="new_usr_name" required placeholder="Nome do servidor" class="w-full p-2.5 border rounded-xl bg-gray-50 outline-none focus:ring-2 focus:ring-blue-500 font-medium" />
      </div>
      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">E-mail Institucional</label>
        <input type="email" id="new_usr_email" required placeholder="servidor@educacao.mg.gov.br" class="w-full p-2.5 border rounded-xl bg-gray-50 outline-none focus:ring-2 focus:ring-blue-500 font-medium" />
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">MASP</label>
          <input type="text" id="new_usr_masp" placeholder="0.000.000-0" class="w-full p-2.5 border rounded-xl bg-gray-50 font-mono outline-none focus:ring-2 focus:ring-blue-500" />
        </div>
        <div>
          <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Perfil (Função)</label>
          <select id="new_usr_role" class="w-full p-2.5 border rounded-xl bg-gray-50 font-bold outline-none focus:ring-2 focus:ring-blue-500">
            <?php foreach ($roles as $r): ?>
              <option value="<?= htmlspecialchars($r) ?>" <?= $r === 'Escola' ? 'selected' : '' ?>><?= htmlspecialchars($r) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Senha Inicial</label>
        <input type="text" id="new_usr_password" value="123456" class="w-full p-2.5 border rounded-xl bg-gray-50 font-mono" required />
        <p class="text-[10px] text-gray-400 mt-1">O usuário deverá trocar a senha no primeiro acesso.</p>
      </div>
      <div class="flex items-center justify-between p-3 bg-gray-50 border border-gray-200 rounded-xl">
        <div>
          <label class="block font-bold text-gray-800 text-xs">Acesso Liberado (Usuário Ativo)</label>
          <span class="text-[10px] text-gray-500">Se desmarcado, o usuário é cadastrado porém não conseguirá realizar login</span>
        </div>
        <label class="relative inline-flex items-center cursor-pointer">
          <input type="checkbox" id="new_usr_is_active" checked class="sr-only peer">
          <div class="w-9 h-5 bg-gray-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-emerald-600"></div>
        </label>
      </div>
      <div class="pt-3 border-t border-gray-100 flex justify-end gap-2">
        <button type="button" onclick="closeNewUserModal()" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl font-bold transition">Cancelar</button>
        <button type="submit" class="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold transition shadow-xs">Salvar Usuário</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Editar Usuário -->
<div id="modalEditUser" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40 backdrop-blur-xs">
  <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-gray-100 overflow-hidden transform transition-all">
    <div class="p-5 border-b border-gray-100 flex items-center justify-between bg-gray-50/50">
      <h3 class="text-base font-bold text-gray-900">Editar Usuário</h3>
      <button type="button" onclick="closeEditUserModal()" class="text-gray-400 hover:text-gray-600 p-1 rounded-lg">
        <?= icon('x', 18) ?>
      </button>
    </div>
    <form onsubmit="handleUpdateUser(event)" class="p-5 space-y-4 text-xs">
      <input type="hidden" id="edit_usr_orig_email" />
      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Nome Completo</label>
        <input type="text" id="edit_usr_name" required class="w-full p-2.5 border rounded-xl bg-gray-50 outline-none focus:ring-2 focus:ring-blue-500 font-medium" />
      </div>
      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">E-mail Institucional</label>
        <input type="email" id="edit_usr_email" readonly class="w-full p-2.5 border rounded-xl bg-gray-100 text-gray-500 outline-none font-medium cursor-not-allowed" />
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">MASP</label>
          <input type="text" id="edit_usr_masp" class="w-full p-2.5 border rounded-xl bg-gray-50 font-mono outline-none focus:ring-2 focus:ring-blue-500" />
        </div>
        <div>
          <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Perfil (Função)</label>
          <select id="edit_usr_role" class="w-full p-2.5 border rounded-xl bg-gray-50 font-bold outline-none focus:ring-2 focus:ring-blue-500">
            <?php foreach ($roles as $r): ?>
              <option value="<?= htmlspecialchars($r) ?>"><?= htmlspecialchars($r) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="flex items-center justify-between p-3 bg-gray-50 border border-gray-200 rounded-xl">
        <div>
          <label class="block font-bold text-gray-800 text-xs">Status do Acesso</label>
          <span class="text-[10px] text-gray-500" id="edit_usr_status_desc">Ativo - Login liberado no sistema</span>
        </div>
        <label class="relative inline-flex items-center cursor-pointer">
          <input type="checkbox" id="edit_usr_is_active" class="sr-only peer" onchange="updateEditStatusLabel()">
          <div class="w-9 h-5 bg-gray-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-emerald-600"></div>
        </label>
      </div>
      <div class="pt-3 border-t border-gray-100 flex justify-end gap-2">
        <button type="button" onclick="closeEditUserModal()" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl font-bold transition">Cancelar</button>
        <button type="submit" class="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold transition shadow-xs">Salvar Alterações</button>
      </div>
    </form>
  </div>
</div>

<script>
function quickFilterPassword(val) {
  const el = document.getElementById('adminUserPasswordFilter');
  if (el) {
    el.value = val;
    filterUsersTable();
  }
}

function filterUsersTable() {
  const query = (document.getElementById('adminUserSearch').value || '').toLowerCase().trim();
  const role = document.getElementById('adminUserRoleFilter').value;
  const status = document.getElementById('adminUserStatusFilter') ? document.getElementById('adminUserStatusFilter').value : 'all';
  const pwdStatus = document.getElementById('adminUserPasswordFilter') ? document.getElementById('adminUserPasswordFilter').value : 'all';
  const rows = document.querySelectorAll('#adminUsersTbody .user-row');

  rows.forEach(r => {
    const name = r.getAttribute('data-name') || '';
    const email = r.getAttribute('data-email') || '';
    const masp = r.getAttribute('data-masp') || '';
    const uRole = r.getAttribute('data-role') || '';
    const uStatus = r.getAttribute('data-status') || 'active';
    const uPwdStatus = r.getAttribute('data-password-status') || 'updated';

    const matchesSearch = !query || name.includes(query) || email.includes(query) || masp.includes(query);
    const matchesRole = (role === 'all' || uRole === role);
    const matchesStatus = (status === 'all' || uStatus === status);
    const matchesPwd = (pwdStatus === 'all' || uPwdStatus === pwdStatus);

    r.style.display = (matchesSearch && matchesRole && matchesStatus && matchesPwd) ? '' : 'none';
  });

  updateBatchActionBar();
}

function onUserRowCheckboxChange(cb) {
  if (cb) {
    const tr = cb.closest('tr');
    if (tr) {
      if (cb.checked) {
        tr.classList.add('bg-blue-50/60');
      } else {
        tr.classList.remove('bg-blue-50/60');
      }
    }
  }
  updateBatchActionBar();
}

function updateBatchActionBar() {
  const visibleRows = Array.from(document.querySelectorAll('#adminUsersTbody .user-row'))
    .filter(r => r.style.display !== 'none');
  
  const visibleCheckboxes = visibleRows
    .map(r => r.querySelector('.user-row-checkbox'))
    .filter(Boolean);

  const allChecked = Array.from(document.querySelectorAll('.user-row-checkbox:checked'));
  const totalChecked = allChecked.length;

  const bar = document.getElementById('userBatchActionBar');
  const countBadge = document.getElementById('batchSelectedCount');
  const selectAll = document.getElementById('selectAllUsersCheck');

  if (selectAll && visibleCheckboxes.length > 0) {
    const visibleChecked = visibleCheckboxes.filter(cb => cb.checked);
    selectAll.checked = (visibleChecked.length === visibleCheckboxes.length);
    selectAll.indeterminate = (visibleChecked.length > 0 && visibleChecked.length < visibleCheckboxes.length);
  } else if (selectAll) {
    selectAll.checked = false;
    selectAll.indeterminate = false;
  }

  if (totalChecked > 0) {
    bar.classList.remove('hidden');
    countBadge.textContent = `${totalChecked} selecionado${totalChecked > 1 ? 's' : ''}`;
  } else {
    bar.classList.add('hidden');
  }
}

function toggleSelectAllUsers(checked) {
  const visibleRows = Array.from(document.querySelectorAll('#adminUsersTbody .user-row'))
    .filter(r => r.style.display !== 'none');

  visibleRows.forEach(r => {
    const cb = r.querySelector('.user-row-checkbox');
    if (cb) {
      cb.checked = checked;
      if (checked) {
        r.classList.add('bg-blue-50/60');
      } else {
        r.classList.remove('bg-blue-50/60');
      }
    }
  });

  updateBatchActionBar();
}

function selectUsersByRole(role) {
  if (!role) return;

  if (role === 'clear') {
    clearUserSelection();
    return;
  }

  if (role === 'all') {
    toggleSelectAllUsers(true);
    return;
  }

  const rows = document.querySelectorAll('#adminUsersTbody .user-row');
  let countSelected = 0;
  rows.forEach(r => {
    const uRole = r.getAttribute('data-role');
    const cb = r.querySelector('.user-row-checkbox');
    if (cb) {
      if (uRole === role) {
        cb.checked = true;
        r.classList.add('bg-blue-50/60');
        countSelected++;
      }
    }
  });

  updateBatchActionBar();
  if (countSelected === 0) {
    showAppAlert(`Nenhum usuário com o perfil "${role}" foi encontrado.`, 'Seleção em Lote', 'info');
  }
}

function clearUserSelection() {
  document.querySelectorAll('.user-row-checkbox').forEach(cb => {
    cb.checked = false;
    const tr = cb.closest('tr');
    if (tr) tr.classList.remove('bg-blue-50/60');
  });
  const selectAll = document.getElementById('selectAllUsersCheck');
  if (selectAll) {
    selectAll.checked = false;
    selectAll.indeterminate = false;
  }
  updateBatchActionBar();
}

async function executeBatchStatusChange(targetActive) {
  const checkedBoxes = Array.from(document.querySelectorAll('.user-row-checkbox:checked'));
  if (checkedBoxes.length === 0) {
    await showAppAlert('Nenhum usuário foi selecionado.', 'Atenção', 'warning');
    return;
  }

  const actionText = targetActive ? 'ativar' : 'desativar';
  const totalCount = checkedBoxes.length;
  const emails = checkedBoxes.map(cb => cb.value);
  const hasSelf = checkedBoxes.some(cb => cb.getAttribute('data-is-current') === '1');

  let confirmMsg = '';
  if (targetActive) {
    confirmMsg = `Deseja realmente ATIVAR os ${totalCount} usuário(s) selecionado(s)?\n\nO acesso ao sistema será liberado imediatamente para todos eles.`;
  } else {
    confirmMsg = `Deseja realmente DESATIVAR os ${totalCount} usuário(s) selecionado(s)?\n\nO acesso será revogado imediatamente, todas as sessões ativas serão canceladas e os usuários não conseguirão entrar até serem reativados pelo administrador.`;
    if (hasSelf) {
      confirmMsg += `\n\nNota de segurança: O seu próprio usuário logado será preservado ativo para evitar o bloqueio da sua conta.`;
    }
  }

  const confirmed = await showAppConfirm(
    confirmMsg,
    targetActive ? 'Ativar Usuários em Lote' : 'Desativar Usuários em Lote',
    targetActive ? 'success' : 'danger',
    targetActive ? `Sim, Ativar (${totalCount})` : `Sim, Desativar (${totalCount})`,
    'Cancelar'
  );

  if (!confirmed) return;

  try {
    const res = await fetch('api/users/batch-status', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        emails: emails,
        active: targetActive
      })
    });

    const data = await res.json();
    if (data.ok) {
      let successMsg = `${data.updatedCount || 0} usuário(s) ${targetActive ? 'ativado(s)' : 'desativado(s)'} com sucesso!`;
      if (data.skippedSelf) {
        successMsg += '\n\n(Seu usuário administrador foi mantido ativo por segurança).';
      }
      await showAppAlert(successMsg, 'Status Atualizado em Lote', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || `Erro ao ${actionText} usuários em lote.`, 'Erro na Operação', 'error');
    }
  } catch (err) {
    await showAppAlert(`Erro de conexão ao processar ação em lote.`, 'Erro de Conexão', 'error');
  }
}

function openNewUserModal() {
  document.getElementById('modalNewUser').classList.remove('hidden');
}
function closeNewUserModal() {
  document.getElementById('modalNewUser').classList.add('hidden');
}

function updateEditStatusLabel() {
  const checkbox = document.getElementById('edit_usr_is_active');
  const desc = document.getElementById('edit_usr_status_desc');
  if (checkbox && desc) {
    if (checkbox.checked) {
      desc.textContent = 'Ativo - Login liberado no sistema';
      desc.className = 'text-[10px] text-emerald-600 font-semibold';
    } else {
      desc.textContent = 'Inativo - Acesso temporariamente suspenso/bloqueado';
      desc.className = 'text-[10px] text-rose-600 font-semibold';
    }
  }
}

function openEditUserModal(u) {
  document.getElementById('edit_usr_orig_email').value = u.email || '';
  document.getElementById('edit_usr_name').value = u.name || '';
  document.getElementById('edit_usr_email').value = u.email || '';
  document.getElementById('edit_usr_masp').value = u.masp || '';
  document.getElementById('edit_usr_role').value = u.role || 'Escola';
  
  const isActive = (u.isActive !== undefined) ? !!u.isActive : true;
  const checkbox = document.getElementById('edit_usr_is_active');
  if (checkbox) {
    checkbox.checked = isActive;
    updateEditStatusLabel();
  }
  
  document.getElementById('modalEditUser').classList.remove('hidden');
}
function closeEditUserModal() {
  document.getElementById('modalEditUser').classList.add('hidden');
}

async function toggleUserStatusAction(email, name, targetActive) {
  const actionText = targetActive ? 'ativar' : 'desativar';
  const confirmMsg = targetActive
    ? `Deseja realmente ATIVAR o usuário "${name}" (${email})?\n\nO acesso ao sistema será liberado novamente.`
    : `Deseja realmente DESATIVAR o usuário "${name}" (${email})?\n\nO acesso será revogado imediatamente, todas as sessões ativas serão canceladas e o usuário não conseguirá entrar até ser reativado pelo administrador.`;

  const confirmed = await showAppConfirm(
    confirmMsg,
    targetActive ? 'Ativar Usuário' : 'Desativar Usuário',
    targetActive ? 'success' : 'danger',
    targetActive ? 'Sim, Ativar' : 'Sim, Desativar',
    'Cancelar'
  );
  if (!confirmed) return;

  try {
    const res = await fetch(`api/users/${encodeURIComponent(email)}/toggle-status`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ active: targetActive })
    });
    const data = await res.json();
    if (data.ok) {
      await showAppAlert(`Usuário ${targetActive ? 'ativado' : 'desativado'} com sucesso!`, 'Status Atualizado', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || `Erro ao ${actionText} usuário.`, 'Erro', 'error');
    }
  } catch (err) {
    await showAppAlert(`Erro de conexão ao ${actionText} usuário.`, 'Erro de Conexão', 'error');
  }
}

async function handleCreateUser(e) {
  e.preventDefault();
  const isActiveEl = document.getElementById('new_usr_is_active');
  const payload = {
    name: document.getElementById('new_usr_name').value,
    email: document.getElementById('new_usr_email').value,
    masp: document.getElementById('new_usr_masp').value,
    role: document.getElementById('new_usr_role').value,
    password: document.getElementById('new_usr_password').value,
    isActive: isActiveEl ? isActiveEl.checked : true
  };

  try {
    const res = await fetch('api/users', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const data = await res.json();
    if (data.ok || data.user) {
      closeNewUserModal();
      await showAppAlert('Usuário criado com sucesso no sistema!', 'Usuário Criado', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao criar usuário.', 'Erro ao Cadastrar', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao criar usuário.', 'Erro de Conexão', 'error');
  }
}

async function handleUpdateUser(e) {
  e.preventDefault();
  const email = document.getElementById('edit_usr_orig_email').value;
  const isActiveEl = document.getElementById('edit_usr_is_active');
  const payload = {
    name: document.getElementById('edit_usr_name').value,
    masp: document.getElementById('edit_usr_masp').value,
    role: document.getElementById('edit_usr_role').value,
    isActive: isActiveEl ? isActiveEl.checked : true
  };

  try {
    const res = await fetch(`api/docs/users/${encodeURIComponent(email)}`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ data: payload, merge: true })
    });
    const data = await res.json();
    if (data.id || data.ok) {
      closeEditUserModal();
      await showAppAlert('Dados do usuário atualizados com sucesso!', 'Usuário Atualizado', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao atualizar usuário.', 'Erro ao Atualizar', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao atualizar usuário.', 'Erro de Conexão', 'error');
  }
}

async function resetUserPasswordAction(email, name) {
  const confirmed = await showAppConfirm(
    `Redefinir a senha de ${name} para a senha inicial padrão (123456)?\n\nNo próximo acesso será solicitada a troca obrigatória de senha.`,
    'Redefinir Senha de Acesso',
    'warning',
    'Sim, Redefinir Senha',
    'Cancelar'
  );
  if (!confirmed) return;

  try {
    const res = await fetch(`api/users/${encodeURIComponent(email)}/reset-password`, { method: 'POST' });
    const data = await res.json();
    if (data.ok) {
      await showAppAlert(`Senha redefinida com sucesso!\n\nUsuário: ${email}\nSenha inicial temporária: 123456`, 'Senha Redefinida', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao resetar senha.', 'Erro', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao resetar senha.', 'Erro de Conexão', 'error');
  }
}

async function deleteUserAction(email, name, assignedCount) {
  if (assignedCount > 0) {
    await showAppAlert(`Não é possível excluir o usuário "${name}" pois ele possui ${assignedCount} escola(s) atribuída(s).\n\nRemova todas as atribuições na aba Atribuições antes de prosseguir.`, 'Exclusão Bloqueada', 'warning');
    return;
  }
  const confirmed = await showAppConfirm(
    `Deseja realmente EXCLUIR o usuário "${name}" (${email})?\n\nEsta operação removerá o cadastro permanentemente do sistema.`,
    'Excluir Usuário',
    'danger',
    'Sim, Excluir Usuário',
    'Cancelar'
  );
  if (!confirmed) return;

  try {
    const res = await fetch(`api/users/${encodeURIComponent(email)}`, { method: 'DELETE' });
    const data = await res.json();
    if (data.ok || data.removed) {
      await showAppAlert('Usuário excluído com sucesso do sistema.', 'Usuário Excluído', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao excluir usuário.', 'Erro ao Excluir', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao excluir.', 'Erro de Conexão', 'error');
  }
}
</script>
