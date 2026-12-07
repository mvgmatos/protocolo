<?php
/**
 * Tab 2: Gestão de Escolas (100% fiel ao layout original)
 */
?>
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden font-sans">
  <div class="p-4 border-b border-gray-100 flex flex-col md:flex-row justify-between items-start md:items-center gap-4 bg-gray-50/50">
    <div class="relative w-full max-w-sm">
      <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none">
        <?= icon('search', 18) ?>
      </span>
      <input 
        type="text" 
        id="adminSchoolSearch"
        placeholder="Pesquisar escola por nome, código ou município..."
        class="w-full pl-10 pr-4 py-2 bg-white border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none transition-all text-xs font-medium"
        oninput="filterSchoolsCards()"
      />
    </div>
    <button 
      type="button"
      onclick="openNewSchoolModal()"
      class="flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 active:scale-[0.98] text-white rounded-xl font-bold text-xs transition-all shadow-xs shrink-0 cursor-pointer"
    >
      <?= icon('plus', 16) ?>
      <span>Nova Escola</span>
    </button>
  </div>
  
  <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 p-4 lg:p-6" id="adminSchoolsGrid">
    <?php 
    // Mapeamento de usuários atribuídos por escola para renderização instantânea
    $schoolUsersMap = [];
    $schoolDirectorsMap = [];
    foreach ($users as $u) {
        $assigned = $u['assignedSchools'] ?? [];
        foreach ($assigned as $scCode) {
            $scCodeStr = strval($scCode);
            $schoolUsersMap[$scCodeStr][] = $u;
            if ($u['role'] === 'Diretor') {
                $schoolDirectorsMap[$scCodeStr][] = $u;
            }
        }
    }

    foreach ($schools as $school): 
      $sCode = strval($school['code'] ?? ($school['id'] ?? ''));
      $sName = $school['name'] ?? '';
      $sMuni = $school['municipality'] ?? '';
      $sUsers = $schoolUsersMap[$sCode] ?? [];
      $sDirs = $schoolDirectorsMap[$sCode] ?? [];

      $dirStatus = 'ok';
      if (count($sDirs) === 0) {
          if (!empty($school['directorName'])) {
              $dirStatus = 'legacy';
          } else {
              $dirStatus = 'none';
          }
      } elseif (count($sDirs) > 1) {
          $dirStatus = 'multiple';
      }
    ?>
    <div 
      class="school-admin-card bg-white border border-gray-150 rounded-2xl p-5 shadow-xs hover:shadow-md transition-all flex flex-col justify-between"
      data-name="<?= htmlspecialchars(mb_strtolower($sName)) ?>"
      data-code="<?= htmlspecialchars(mb_strtolower($sCode)) ?>"
      data-muni="<?= htmlspecialchars(mb_strtolower($sMuni)) ?>"
    >
      <div>
        <div class="flex justify-between items-start mb-4">
          <div class="flex items-center gap-3">
            <div class="w-10 h-10 bg-blue-50 text-blue-600 rounded-xl flex items-center justify-center shrink-0">
              <?= icon('school', 20) ?>
            </div>
            <div class="max-w-[180px] lg:max-w-[210px]">
              <h4 class="font-bold text-gray-900 leading-tight line-clamp-2 text-xs"><?= htmlspecialchars($sName) ?></h4>
              <p class="text-[10px] font-mono text-gray-400 mt-0.5 uppercase"><?= htmlspecialchars($sMuni) ?> | COD: <?= htmlspecialchars($sCode) ?></p>
            </div>
          </div>
          <div class="flex gap-1 shrink-0">
            <button 
              type="button"
              onclick='openEditSchoolModal(<?= json_encode($school) ?>)'
              class="p-1.5 text-gray-400 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition-colors cursor-pointer"
              title="Editar Escola"
            >
              <?= icon('pencil', 15) ?>
            </button>
            <button 
              type="button"
              onclick="deleteSchoolAction('<?= htmlspecialchars($sCode) ?>', '<?= htmlspecialchars(addslashes($sName)) ?>')"
              class="p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors cursor-pointer"
              title="Excluir Escola"
            >
              <?= icon('trash-2', 15) ?>
            </button>
          </div>
        </div>
        
        <div class="space-y-3">
          <!-- Diretor Oficial -->
          <div class="p-3 rounded-xl border <?= $dirStatus === 'multiple' ? 'bg-rose-50 border-rose-200' : ($dirStatus === 'none' ? 'bg-amber-50 border-amber-200' : 'bg-gray-50 border-gray-100') ?>">
            <div class="flex items-center justify-between mb-1">
              <p class="text-[10px] font-bold uppercase text-gray-500">Diretor(a) Oficial</p>
              <?php if ($dirStatus === 'multiple'): ?>
                <span class="text-[9px] font-black uppercase text-rose-700 bg-rose-100 px-1.5 py-0.5 rounded border border-rose-300">
                  ⚠️ Conflito (<?= count($sDirs) ?>)
                </span>
              <?php elseif ($dirStatus === 'none'): ?>
                <span class="text-[9px] font-bold uppercase text-amber-700 bg-amber-100 px-1.5 py-0.5 rounded border border-amber-300">
                  Sem Diretor
                </span>
              <?php else: ?>
                <span class="text-[9px] font-bold uppercase text-indigo-700 bg-indigo-50 px-1.5 py-0.5 rounded border border-indigo-200">
                  Atribuído
                </span>
              <?php endif; ?>
            </div>

            <?php if ($dirStatus === 'multiple'): ?>
              <p class="text-xs font-bold text-rose-800 leading-tight">
                Mais de um diretor: <?= htmlspecialchars(implode(', ', array_column($sDirs, 'name'))) ?>
              </p>
            <?php elseif ($dirStatus === 'none'): ?>
              <p class="text-xs font-medium text-amber-800 italic">
                Nenhum usuário 'Diretor' atribuído
              </p>
            <?php else: 
              $primaryDirName = count($sDirs) > 0 ? $sDirs[0]['name'] : ($school['directorName'] ?? '');
              $primaryDirMasp = count($sDirs) > 0 ? formatMasp($sDirs[0]['masp'] ?? '') : formatMasp($school['directorMasp'] ?? '');
            ?>
              <p class="text-xs font-bold text-gray-800">
                <?= htmlspecialchars($primaryDirName) ?>
                <?php if ($primaryDirMasp): ?>
                  <span class="text-gray-500 font-mono ml-1 text-[10px]">(<?= htmlspecialchars($primaryDirMasp) ?>)</span>
                <?php endif; ?>
              </p>
            <?php endif; ?>
          </div>
          
          <!-- Usuários Atribuídos -->
          <div>
            <div class="flex items-center justify-between mb-1.5">
              <p class="text-[10px] font-bold uppercase text-gray-400">Usuários Atribuídos</p>
              <span class="px-1.5 py-0.5 bg-blue-50 text-blue-600 text-[10px] font-bold rounded-md"><?= count($sUsers) ?></span>
            </div>
            <?php if (!empty($sUsers)): ?>
              <div class="flex flex-wrap gap-1.5 max-h-24 overflow-y-auto">
                <?php foreach ($sUsers as $su): ?>
                  <div class="flex items-center gap-1.5 pr-2 py-0.5 bg-white border border-gray-150 rounded-lg shadow-2xs">
                    <div class="w-5 h-5 bg-gray-100 rounded-md flex items-center justify-center text-[9px] font-bold text-gray-600 uppercase">
                      <?= mb_substr($su['name'], 0, 1) ?>
                    </div>
                    <div class="overflow-hidden">
                      <p class="text-[10px] font-bold text-gray-700 leading-none truncate max-w-[110px]"><?= htmlspecialchars($su['name']) ?></p>
                      <p class="text-[8px] text-gray-400 font-medium uppercase"><?= htmlspecialchars($su['role']) ?></p>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php else: ?>
              <div class="py-1.5 px-2.5 border border-dashed border-gray-200 rounded-lg">
                <p class="text-[10px] italic text-gray-400">Nenhum usuário atribuído.</p>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<!-- Modal Nova Escola -->
<div id="modalNewSchool" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40 backdrop-blur-xs">
  <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-gray-100 overflow-hidden transform transition-all">
    <div class="p-5 border-b border-gray-100 flex items-center justify-between bg-gray-50/50">
      <h3 class="text-base font-bold text-gray-900">Nova Escola</h3>
      <button type="button" onclick="closeNewSchoolModal()" class="text-gray-400 hover:text-gray-600 p-1 rounded-lg">
        <?= icon('x', 18) ?>
      </button>
    </div>
    <form onsubmit="handleCreateSchool(event)" class="p-5 space-y-4 text-xs">
      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Código da Escola</label>
        <input type="text" id="new_sch_code" required placeholder="Ex: 205460" class="w-full p-2.5 border rounded-xl bg-gray-50 font-mono outline-none focus:ring-2 focus:ring-blue-500" />
      </div>
      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Nome da Escola</label>
        <input type="text" id="new_sch_name" required placeholder="Ex: EE MOACIR CÂNDIDO" class="w-full p-2.5 border rounded-xl bg-gray-50 font-medium outline-none focus:ring-2 focus:ring-blue-500" />
      </div>
      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Município</label>
        <input type="text" id="new_sch_municipality" required placeholder="Ex: CHAPADA GAÚCHA" class="w-full p-2.5 border rounded-xl bg-gray-50 font-medium outline-none focus:ring-2 focus:ring-blue-500" />
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Diretor(a) Padrão</label>
          <input type="text" id="new_sch_director" placeholder="Nome do Diretor" class="w-full p-2.5 border rounded-xl bg-gray-50 font-medium outline-none focus:ring-2 focus:ring-blue-500" />
        </div>
        <div>
          <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">MASP Diretor</label>
          <input type="text" id="new_sch_masp" placeholder="0000000" class="w-full p-2.5 border rounded-xl bg-gray-50 font-mono outline-none focus:ring-2 focus:ring-blue-500" />
        </div>
      </div>
      <div class="pt-3 border-t border-gray-100 flex justify-end gap-2">
        <button type="button" onclick="closeNewSchoolModal()" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl font-bold transition">Cancelar</button>
        <button type="submit" class="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold transition shadow-xs">Salvar Escola</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Editar Escola -->
<div id="modalEditSchool" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40 backdrop-blur-xs">
  <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-gray-100 overflow-hidden transform transition-all">
    <div class="p-5 border-b border-gray-100 flex items-center justify-between bg-gray-50/50">
      <h3 class="text-base font-bold text-gray-900">Editar Escola</h3>
      <button type="button" onclick="closeEditSchoolModal()" class="text-gray-400 hover:text-gray-600 p-1 rounded-lg">
        <?= icon('x', 18) ?>
      </button>
    </div>
    <form onsubmit="handleUpdateSchool(event)" class="p-5 space-y-4 text-xs">
      <input type="hidden" id="edit_sch_code" />
      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Código da Escola</label>
        <input type="text" id="edit_sch_code_display" readonly class="w-full p-2.5 border rounded-xl bg-gray-100 font-mono text-gray-500 cursor-not-allowed" />
      </div>
      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Nome da Escola</label>
        <input type="text" id="edit_sch_name" required class="w-full p-2.5 border rounded-xl bg-gray-50 font-medium outline-none focus:ring-2 focus:ring-blue-500" />
      </div>
      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Município</label>
        <input type="text" id="edit_sch_municipality" required class="w-full p-2.5 border rounded-xl bg-gray-50 font-medium outline-none focus:ring-2 focus:ring-blue-500" />
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Diretor(a)</label>
          <input type="text" id="edit_sch_director" class="w-full p-2.5 border rounded-xl bg-gray-50 font-medium outline-none focus:ring-2 focus:ring-blue-500" />
        </div>
        <div>
          <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">MASP Diretor</label>
          <input type="text" id="edit_sch_masp" class="w-full p-2.5 border rounded-xl bg-gray-50 font-mono outline-none focus:ring-2 focus:ring-blue-500" />
        </div>
      </div>
      <div class="pt-3 border-t border-gray-100 flex justify-end gap-2">
        <button type="button" onclick="closeEditSchoolModal()" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl font-bold transition">Cancelar</button>
        <button type="submit" class="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold transition shadow-xs">Salvar Alterações</button>
      </div>
    </form>
  </div>
</div>

<script>
function filterSchoolsCards() {
  const query = (document.getElementById('adminSchoolSearch').value || '').toLowerCase().trim();
  const cards = document.querySelectorAll('#adminSchoolsGrid .school-admin-card');

  cards.forEach(card => {
    const name = card.getAttribute('data-name') || '';
    const code = card.getAttribute('data-code') || '';
    const muni = card.getAttribute('data-muni') || '';

    const matches = !query || name.includes(query) || code.includes(query) || muni.includes(query);
    card.style.display = matches ? '' : 'none';
  });
}

function openNewSchoolModal() {
  document.getElementById('modalNewSchool').classList.remove('hidden');
}
function closeNewSchoolModal() {
  document.getElementById('modalNewSchool').classList.add('hidden');
}

function openEditSchoolModal(s) {
  const code = s.code || s.id || '';
  document.getElementById('edit_sch_code').value = code;
  document.getElementById('edit_sch_code_display').value = code;
  document.getElementById('edit_sch_name').value = s.name || '';
  document.getElementById('edit_sch_municipality').value = s.municipality || '';
  document.getElementById('edit_sch_director').value = s.directorName || '';
  document.getElementById('edit_sch_masp').value = s.directorMasp || '';
  document.getElementById('modalEditSchool').classList.remove('hidden');
}
function closeEditSchoolModal() {
  document.getElementById('modalEditSchool').classList.add('hidden');
}

async function handleCreateSchool(e) {
  e.preventDefault();
  const code = document.getElementById('new_sch_code').value.trim();
  const payload = {
    code: code,
    name: document.getElementById('new_sch_name').value.trim().toUpperCase(),
    municipality: document.getElementById('new_sch_municipality').value.trim().toUpperCase(),
    directorName: document.getElementById('new_sch_director').value.trim(),
    directorMasp: document.getElementById('new_sch_masp').value.trim()
  };

  try {
    const res = await fetch(`api/docs/schools/${encodeURIComponent(code)}`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ data: payload })
    });
    const data = await res.json();
    if (data.id || data.ok) {
      await showAppAlert('Escola cadastrada com sucesso!', 'Escola Cadastrada', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao criar escola.', 'Erro ao Criar', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao criar escola.', 'Erro de Conexão', 'error');
  }
}

async function handleUpdateSchool(e) {
  e.preventDefault();
  const code = document.getElementById('edit_sch_code').value;
  const payload = {
    name: document.getElementById('edit_sch_name').value.trim().toUpperCase(),
    municipality: document.getElementById('edit_sch_municipality').value.trim().toUpperCase(),
    directorName: document.getElementById('edit_sch_director').value.trim(),
    directorMasp: document.getElementById('edit_sch_masp').value.trim()
  };

  try {
    const res = await fetch(`api/docs/schools/${encodeURIComponent(code)}`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ data: payload, merge: true })
    });
    const data = await res.json();
    if (data.id || data.ok) {
      await showAppAlert('Dados da escola atualizados com sucesso!', 'Escola Atualizada', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao atualizar escola.', 'Erro ao Atualizar', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao atualizar escola.', 'Erro de Conexão', 'error');
  }
}

async function deleteSchoolAction(code, name) {
  const confirmed = await showAppConfirm(
    `Deseja realmente EXCLUIR a escola "${name}" (Cód: ${code})?\n\nEsta ação removerá o registro da escola do cadastro.`,
    'Excluir Escola',
    'danger',
    'Sim, Excluir Escola',
    'Cancelar'
  );
  if (!confirmed) return;

  try {
    const res = await fetch(`api/docs/schools/${encodeURIComponent(code)}`, { method: 'DELETE' });
    const data = await res.json();
    if (data.removed || data.ok) {
      await showAppAlert('Escola excluída com sucesso do sistema.', 'Escola Excluída', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Não foi possível excluir esta escola.', 'Erro ao Excluir', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao excluir.', 'Erro de Conexão', 'error');
  }
}
</script>
