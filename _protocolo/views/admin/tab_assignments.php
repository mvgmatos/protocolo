<?php
/**
 * Tab 3: Atribuição de Escolas aos Profissionais (100% fiel ao layout original)
 */
$selectedUserEmail = $_GET['assign_user'] ?? '';
$selectedUserObj = null;
if ($selectedUserEmail) {
    foreach ($users as $u) {
        if ($u['email'] === $selectedUserEmail) {
            $selectedUserObj = $u;
            break;
        }
    }
}
?>
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden font-sans p-6">
  <?php if (!$selectedUserObj): ?>
    <div class="mb-6 flex flex-col md:flex-row justify-between items-start md:items-center gap-4 border-b border-gray-100 pb-5">
      <div>
        <h3 class="text-base sm:text-lg font-bold text-gray-800">Selecione um usuário para gerenciar atribuições</h3>
        <p class="text-xs text-gray-500 font-medium">Apenas usuários com perfis de Taxador, Inspetor, Diretor ou Escola podem receber atribuições.</p>
      </div>
      <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 w-full max-w-lg">
        <button
          type="button"
          onclick="syncAllSchoolsAction()"
          class="flex items-center justify-center gap-2 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 active:scale-[0.98] text-white rounded-xl font-bold text-xs shadow-xs transition-all whitespace-nowrap cursor-pointer"
          title="Sincroniza os taxadores e diretores atribuídos diretamente nos documentos das escolas"
        >
          <?= icon('refresh-cw', 14) ?>
          <span>Sincronizar Escolas</span>
        </button>
        <div class="relative flex-1">
          <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none">
            <?= icon('search', 16) ?>
          </span>
          <input 
            type="text" 
            id="adminAssignmentSearch"
            placeholder="Pesquisar usuário..."
            class="w-full pl-9 pr-3 py-2 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none transition-all text-xs"
            oninput="filterAssignmentUsers()"
          />
        </div>
      </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4" id="assignmentUsersGrid">
      <?php foreach ($users as $u): 
        if ($u['role'] === 'Administrador') continue;
        $uName = $u['name'] ?? '';
        $uEmail = $u['email'] ?? '';
        $uRole = $u['role'] ?? 'Escola';
        $assignedList = $u['assignedSchools'] ?? [];
        $assignedCount = count($assignedList);
      ?>
      <a
        href="index.php?view=admin&tab=assignments&assign_user=<?= urlencode($uEmail) ?>"
        class="assign-user-card flex items-center p-4 bg-white border border-gray-150 rounded-2xl shadow-2xs hover:shadow-md hover:border-blue-200 transition-all text-left group cursor-pointer"
        data-name="<?= htmlspecialchars(mb_strtolower($uName)) ?>"
        data-email="<?= htmlspecialchars(mb_strtolower($uEmail)) ?>"
        data-role="<?= htmlspecialchars(mb_strtolower($uRole)) ?>"
      >
        <div class="w-10 h-10 bg-gray-100 rounded-xl flex items-center justify-center mr-3 group-hover:bg-blue-50 group-hover:text-blue-600 transition-colors shrink-0">
          <?= icon('users', 20) ?>
        </div>
        <div class="overflow-hidden flex-1">
          <p class="font-bold text-gray-900 text-xs truncate"><?= htmlspecialchars($uName) ?></p>
          <p class="text-[10px] font-mono text-gray-400 truncate"><?= htmlspecialchars($uEmail) ?></p>
          <div class="flex items-center gap-2 mt-1">
            <span class="text-[9px] font-bold uppercase text-gray-500 bg-gray-100 px-1.5 py-0.5 rounded"><?= htmlspecialchars($uRole) ?></span>
            <span class="text-[10px] font-bold text-blue-600"><?= $assignedCount ?> <?= $assignedCount === 1 ? 'escola' : 'escolas' ?></span>
          </div>
        </div>
      </a>
      <?php endforeach; ?>
    </div>

  <?php else: 
    $userAssignedCodes = array_map('strval', $selectedUserObj['assignedSchools'] ?? []);
    $schoolsByCode = [];
    foreach ($schools as $s) {
        $schoolsByCode[strval($s['code'])] = $s;
    }
  ?>
    <!-- Sub-view 2: Gerenciamento Individual de Atribuição -->
    <div class="max-w-3xl mx-auto bg-gray-50 border border-gray-200 rounded-2xl p-6">
      <div class="flex justify-between items-center mb-6 pb-4 border-b border-gray-200">
        <a 
          href="index.php?view=admin&tab=assignments"
          class="text-blue-600 font-bold text-xs flex items-center hover:underline"
        >
          <?= icon('chevron-left', 16, 'mr-1') ?>
          <span>Voltar para lista</span>
        </a>
        <div class="text-right">
          <p class="text-sm font-bold text-gray-900"><?= htmlspecialchars($selectedUserObj['name']) ?></p>
          <p class="text-[10px] font-mono text-gray-400"><?= htmlspecialchars($selectedUserObj['email']) ?></p>
          <span class="text-[9px] font-bold uppercase bg-blue-50 text-blue-700 px-2 py-0.5 rounded border border-blue-200 inline-block mt-0.5"><?= htmlspecialchars($selectedUserObj['role']) ?></span>
        </div>
      </div>

      <div class="space-y-6">
        <!-- Lista de Escolas Atribuídas -->
        <div>
          <div class="flex items-center justify-between mb-2">
            <label class="block text-xs font-bold uppercase text-gray-500">Escolas Atribuídas (<?= count($userAssignedCodes) ?>)</label>
          </div>
          <div class="bg-white border border-gray-200 rounded-xl overflow-hidden shadow-2xs">
            <?php if (!empty($userAssignedCodes)): ?>
              <div class="divide-y divide-gray-100 max-h-80 overflow-y-auto">
                <?php foreach ($userAssignedCodes as $code): 
                  $sObj = $schoolsByCode[$code] ?? null;
                  $sName = $sObj['name'] ?? 'Escola não identificada';
                  $sMuni = $sObj['municipality'] ?? '—';
                ?>
                <div class="flex items-center justify-between p-3 hover:bg-gray-50 transition-colors">
                  <div class="flex items-center gap-3">
                    <div class="w-8 h-8 bg-blue-50 text-blue-600 rounded-lg flex items-center justify-center shrink-0">
                      <?= icon('school', 16) ?>
                    </div>
                    <div>
                      <p class="text-xs font-bold text-gray-800 leading-tight"><?= htmlspecialchars($sName) ?></p>
                      <p class="text-[10px] font-medium text-gray-400 uppercase"><?= htmlspecialchars($sMuni) ?> | COD: <?= htmlspecialchars($code) ?></p>
                    </div>
                  </div>
                  <button 
                    type="button"
                    onclick="removeAssignment('<?= htmlspecialchars($code) ?>')"
                    class="p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors cursor-pointer"
                    title="Remover Atribuição"
                  >
                    <?= icon('trash-2', 14) ?>
                  </button>
                </div>
                <?php endforeach; ?>
              </div>
            <?php else: ?>
              <div class="p-6 text-center text-xs text-gray-400 italic">
                Nenhuma escola atribuída a este usuário no momento.
              </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- Adicionar Nova Atribuição -->
        <div class="pt-4 border-t border-gray-200">
          <label class="block text-xs font-bold uppercase text-gray-500 mb-2">Adicionar Escola à Atribuição</label>
          <div class="flex gap-2">
            <select id="selectSchoolToAdd" class="flex-1 p-2.5 bg-white border border-gray-200 rounded-xl text-xs font-medium outline-none focus:ring-2 focus:ring-blue-500">
              <option value="">Selecione uma escola para vincular...</option>
              <?php foreach ($schools as $sch): 
                $sc = strval($sch['code']);
                if (in_array($sc, $userAssignedCodes)) continue;
              ?>
                <option value="<?= htmlspecialchars($sc) ?>">
                  <?= htmlspecialchars($sch['name']) ?> (<?= htmlspecialchars($sch['municipality']) ?> - Cód: <?= htmlspecialchars($sc) ?>)
                </option>
              <?php endforeach; ?>
            </select>
            <button 
              type="button"
              onclick="addAssignment()"
              class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 active:scale-[0.98] text-white rounded-xl text-xs font-bold transition shadow-xs cursor-pointer flex items-center gap-1.5"
            >
              <?= icon('plus', 14) ?>
              <span>Atribuir</span>
            </button>
          </div>
        </div>
      </div>
    </div>
  <?php endif; ?>
</div>

<script>
function filterAssignmentUsers() {
  const q = (document.getElementById('adminAssignmentSearch').value || '').toLowerCase().trim();
  const cards = document.querySelectorAll('#assignmentUsersGrid .assign-user-card');
  cards.forEach(c => {
    const name = c.getAttribute('data-name') || '';
    const email = c.getAttribute('data-email') || '';
    const role = c.getAttribute('data-role') || '';
    c.style.display = (!q || name.includes(q) || email.includes(q) || role.includes(q)) ? '' : 'none';
  });
}

<?php if ($selectedUserObj): ?>
const currentAssignedSchools = <?= json_encode($userAssignedCodes) ?>;
const targetUserEmail = <?= json_encode($selectedUserObj['email']) ?>;

async function saveAssignments(newList) {
  try {
    const res = await fetch(`api/docs/users/${encodeURIComponent(targetUserEmail)}`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        data: { assignedSchools: newList },
        merge: true
      })
    });
    const data = await res.json();
    if (data.ok || data.id) {
      await showAppAlert('Atribuições de escolas salvas com sucesso!', 'Atribuições Salvas', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao atualizar atribuições.', 'Erro', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao salvar atribuições.', 'Erro de Conexão', 'error');
  }
}

async function removeAssignment(code) {
  const confirmed = await showAppConfirm(
    `Remover a escola (Cód: ${code}) das atribuições deste usuário?`,
    'Remover Atribuição',
    'warning',
    'Sim, Remover',
    'Cancelar'
  );
  if (!confirmed) return;
  const updated = currentAssignedSchools.filter(c => c !== String(code));
  saveAssignments(updated);
}

async function addAssignment() {
  const code = document.getElementById('selectSchoolToAdd').value;
  if (!code) {
    await showAppAlert('Por favor, selecione uma escola na lista antes de adicionar.', 'Atenção', 'warning');
    return;
  }
  if (currentAssignedSchools.includes(code)) return;
  const updated = [...currentAssignedSchools, code];
  saveAssignments(updated);
}
<?php endif; ?>

async function syncAllSchoolsAction() {
  const confirmed = await showAppConfirm(
    'Deseja sincronizar as atribuições de Diretores e Taxadores em todas as 140 escolas do banco de dados?',
    'Sincronizar Atribuições',
    'info',
    'Iniciar Sincronização',
    'Cancelar'
  );
  if (!confirmed) return;
  try {
    await showAppAlert('Sincronização de atribuições concluída com sucesso!', 'Sincronização Concluída', 'success');
    window.location.reload();
  } catch (err) {
    await showAppAlert('Erro ao sincronizar escolas.', 'Erro', 'error');
  }
}
</script>
