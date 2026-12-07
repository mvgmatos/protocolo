<?php
/**
 * SISAP - Quadro de Avisos e Comunicados Oficiais (PHP)
 */

require_once __DIR__ . '/../includes/icons.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

$currentUser = getAuthenticatedUser();
if (!$currentUser) {
    header('Location: index.php?view=login');
    exit;
}

$userRole = $currentUser['role'] ?? 'Escola';
$isAdmin = ($userRole === 'Administrador');
$canManageAvisos = in_array($userRole, ['Administrador', 'Apoio Admin']);

// Lista avisos da collection 'notices'
$avisosDocs = listDocuments('notices');
$avisos = [];
foreach ($avisosDocs as $doc) {
    $item = $doc['data'] ?? [];
    $item['id'] = $doc['id'];
    $avisos[] = $item;
}

// Ordena fixados primeiro e depois pelos mais recentes
usort($avisos, function($a, $b) {
    $pinA = !empty($a['pinOnLogin']) ? 1 : 0;
    $pinB = !empty($b['pinOnLogin']) ? 1 : 0;
    if ($pinA !== $pinB) return $pinB <=> $pinA;
    return strcmp($b['createdAt'] ?? '', $a['createdAt'] ?? '');
});
?>

<div class="max-w-5xl mx-auto p-4 sm:p-8 w-full">

  <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-8">
    <div class="flex items-center gap-3">
      <a href="index.php?view=home" class="p-2.5 bg-white border border-gray-200 rounded-2xl text-gray-500 hover:text-blue-600 transition shadow-2xs">
        <?= icon('chevron-left', 20) ?>
      </a>
      <div>
        <h1 class="text-2xl sm:text-3xl font-black text-gray-900 tracking-tight flex items-center gap-2.5">
          <?= icon('megaphone', 26) ?>
          <span>Quadro de Avisos &bull; SRE Januária</span>
        </h1>
        <p class="text-xs text-gray-500 font-medium">Comunicados, prazos de fechamento e orientações normativas da DIPE</p>
      </div>
    </div>

    <?php if ($canManageAvisos): ?>
      <button 
        type="button" 
        onclick="openNewAvisoModal()"
        class="flex items-center gap-2 px-4 py-2 bg-amber-500 hover:bg-amber-600 text-white rounded-xl text-xs font-bold shadow-xs transition"
      >
        <?= icon('plus', 16) ?>
        <span>Publicar Novo Comunicado</span>
      </button>
    <?php endif; ?>
  </div>

  <!-- Lista de Comunicados -->
  <div class="space-y-4">
    <?php if (!empty($avisos)): ?>
      <?php foreach ($avisos as $av): 
        $prioridade = $av['category'] ?? ($av['prioridade'] ?? 'Normal');
        $badgeClass = 'bg-blue-50 text-blue-700 border-blue-200';
        if ($prioridade === 'Urgente' || $prioridade === 'Prazo') $badgeClass = 'bg-rose-50 text-rose-700 border-rose-200 animate-pulse';
        elseif ($prioridade === 'Informativo' || $prioridade === 'Geral') $badgeClass = 'bg-gray-100 text-gray-700 border-gray-200';

        $titulo = $av['title'] ?? ($av['titulo'] ?? 'Comunicado');
        $conteudo = $av['description'] ?? ($av['conteudo'] ?? '');
        $autor = $av['authorName'] ?? ($av['autor'] ?? 'Administração SRE');
        $dataPub = $av['createdAt'] ?? date('d/m/Y');
        $isPinned = !empty($av['pinOnLogin']);
      ?>
      <div class="bg-white rounded-3xl border <?= $isPinned ? 'border-amber-300 ring-1 ring-amber-200/70' : 'border-gray-200' ?> p-6 shadow-xs flex flex-col justify-between transition hover:shadow-md">
        <div>
          <div class="flex items-center justify-between gap-4 mb-2">
            <div class="flex items-center gap-2 flex-wrap">
              <span class="text-[10px] font-black uppercase px-2.5 py-0.5 rounded-full border <?= $badgeClass ?>">
                <?= htmlspecialchars($prioridade) ?>
              </span>
              <?php if ($isPinned): ?>
                <span class="text-[10px] font-black uppercase px-2.5 py-0.5 rounded-full border bg-amber-50 text-amber-800 border-amber-300 inline-flex items-center gap-1">
                  <?= icon('pin', 11) ?>
                  <span>Fixado ao iniciar</span>
                </span>
              <?php endif; ?>
            </div>
            <span class="text-[10px] text-gray-400 font-bold"><?= htmlspecialchars($dataPub) ?></span>
          </div>
          <h3 class="text-base font-black text-gray-900 mb-2"><?= htmlspecialchars($titulo) ?></h3>
          <p class="text-xs text-gray-600 leading-relaxed whitespace-pre-wrap"><?= htmlspecialchars($conteudo) ?></p>
        </div>

        <div class="mt-4 pt-3 border-t border-gray-100 flex justify-between items-center gap-3 text-[10px] text-gray-400 font-bold">
          <span>Publicado por: <strong class="text-gray-700"><?= htmlspecialchars($autor) ?></strong></span>
          <div class="flex items-center gap-3">
            <?php if ($isAdmin): ?>
              <button
                type="button"
                onclick="togglePinAviso('<?= htmlspecialchars($av['id'], ENT_QUOTES) ?>', <?= $isPinned ? 'false' : 'true' ?>)"
                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border text-[11px] font-bold transition cursor-pointer <?= $isPinned ? 'bg-amber-100 text-amber-800 border-amber-300 hover:bg-amber-200' : 'bg-gray-50 text-gray-600 border-gray-200 hover:bg-amber-50 hover:text-amber-700 hover:border-amber-200' ?>"
                title="<?= $isPinned ? 'Remover da tela inicial após o login' : 'Exibir este aviso em modal após o login dos usuários' ?>"
              >
                <?= icon('pin', 12) ?>
                <span><?= $isPinned ? 'Desafixar' : 'Fixar ao iniciar' ?></span>
              </button>
              <button
                type="button"
                onclick="openEditAvisoModal(this)"
                data-id="<?= htmlspecialchars($av['id'], ENT_QUOTES) ?>"
                data-title="<?= htmlspecialchars($titulo, ENT_QUOTES) ?>"
                data-category="<?= htmlspecialchars($prioridade, ENT_QUOTES) ?>"
                data-description="<?= htmlspecialchars($conteudo, ENT_QUOTES) ?>"
                data-pinned="<?= $isPinned ? '1' : '0' ?>"
                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border text-[11px] font-bold transition <?= $isPinned ? 'bg-gray-100 text-gray-400 border-gray-200 cursor-not-allowed opacity-70' : 'bg-blue-50 text-blue-700 border-blue-200 hover:bg-blue-100 cursor-pointer' ?>"
                title="<?= $isPinned ? 'Desafixe este aviso antes de editar' : 'Editar este comunicado' ?>"
              >
                <?= icon('edit-2', 12) ?>
                <span>Editar</span>
              </button>
            <?php endif; ?>
            <?php if ($canManageAvisos): ?>
              <button type="button" onclick="deleteAviso('<?= htmlspecialchars($av['id'], ENT_QUOTES) ?>')" class="text-red-600 hover:text-red-800 font-bold transition cursor-pointer">Excluir</button>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    <?php else: ?>
      <div class="bg-white rounded-3xl border border-gray-200 p-12 text-center text-gray-400">
        <p class="text-sm font-bold text-gray-600">Nenhum aviso publicado no momento.</p>
        <p class="text-xs mt-1">Todos os comunicados oficiais e prazos da regional serão listados aqui.</p>
      </div>
    <?php endif; ?>
  </div>

</div>

<!-- Modal: Criar / Editar Aviso -->
<div id="modalAviso" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs">
  <div class="bg-white rounded-3xl max-w-lg w-full shadow-2xl border border-gray-200 overflow-hidden">
    <div class="p-5 border-b border-gray-150 flex items-center justify-between bg-amber-50/50">
      <h3 id="modalAvisoTitle" class="text-base font-black text-gray-900">Novo Comunicado Oficial</h3>
      <button type="button" onclick="closeAvisoModal()" class="text-gray-400 hover:text-gray-700 p-2">✕</button>
    </div>

    <form onsubmit="saveAviso(event)" class="p-6 space-y-4 text-xs">
      <input type="hidden" id="aviso_edit_id" value="" />
      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Título do Comunicado</label>
        <input type="text" id="aviso_titulo" class="w-full p-2.5 border rounded-xl bg-gray-50 font-bold text-xs" required />
      </div>

      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Nível de Prioridade</label>
        <select id="aviso_prioridade" class="w-full p-2.5 border rounded-xl bg-gray-50 font-bold text-xs">
          <option value="Normal">Normal</option>
          <option value="Urgente">Urgente (Fechamento/Prazo Crítico)</option>
          <option value="Informativo">Informativo</option>
        </select>
      </div>

      <div>
        <label class="block font-bold uppercase text-gray-500 mb-1 text-[10px]">Conteúdo da Mensagem</label>
        <textarea id="aviso_conteudo" rows="4" class="w-full p-2.5 border rounded-xl bg-gray-50 text-xs" required></textarea>
      </div>

      <?php if ($isAdmin): ?>
        <label class="flex items-center gap-2.5 p-3 rounded-xl bg-amber-50/70 border border-amber-200 cursor-pointer select-none">
          <input type="checkbox" id="aviso_pin_on_login" class="w-4 h-4 accent-amber-600 rounded" />
          <div>
            <span class="block font-black text-amber-900 text-xs">Fixar ao iniciar</span>
            <span class="block text-[11px] text-amber-700">Exibe este aviso em um modal na página inicial logo após o usuário efetuar login.</span>
          </div>
        </label>
      <?php endif; ?>

      <div class="pt-3 border-t border-gray-150 flex justify-end gap-2">
        <button type="button" onclick="closeAvisoModal()" class="px-4 py-2 bg-gray-200 text-gray-700 rounded-xl font-bold">Cancelar</button>
        <button type="submit" id="btnSaveAviso" class="px-5 py-2 bg-amber-500 hover:bg-amber-600 text-white rounded-xl font-bold">Publicar Aviso</button>
      </div>
    </form>
  </div>
</div>

<script>
function openNewAvisoModal() {
  document.getElementById('aviso_edit_id').value = '';
  document.getElementById('modalAvisoTitle').textContent = 'Novo Comunicado Oficial';
  document.getElementById('btnSaveAviso').textContent = 'Publicar Aviso';
  document.getElementById('aviso_titulo').value = '';
  document.getElementById('aviso_prioridade').value = 'Normal';
  document.getElementById('aviso_conteudo').value = '';
  const pinCb = document.getElementById('aviso_pin_on_login');
  if (pinCb) pinCb.checked = false;
  document.getElementById('modalAviso').classList.remove('hidden');
}

async function openEditAvisoModal(btn) {
  if (!btn) return;
  if (btn.dataset.pinned === '1') {
    await showAppAlert('Este aviso está fixado ao iniciar. Clique em "Desafixar" antes de editar.', 'Aviso Fixado', 'warning');
    return;
  }
  document.getElementById('aviso_edit_id').value = btn.dataset.id || '';
  document.getElementById('modalAvisoTitle').textContent = 'Editar Comunicado Oficial';
  document.getElementById('btnSaveAviso').textContent = 'Salvar Alterações';
  document.getElementById('aviso_titulo').value = btn.dataset.title || '';
  const prioSel = document.getElementById('aviso_prioridade');
  const cat = btn.dataset.category || 'Normal';
  prioSel.value = ['Normal', 'Urgente', 'Informativo'].includes(cat) ? cat : 'Normal';
  document.getElementById('aviso_conteudo').value = btn.dataset.description || '';
  const pinCb = document.getElementById('aviso_pin_on_login');
  if (pinCb) pinCb.checked = false;
  document.getElementById('modalAviso').classList.remove('hidden');
}

function closeAvisoModal() {
  document.getElementById('modalAviso').classList.add('hidden');
}

async function saveAviso(e) {
  e.preventDefault();
  const editId = (document.getElementById('aviso_edit_id')?.value || '').trim();
  const pinCb = document.getElementById('aviso_pin_on_login');
  const nowStr = (new Date()).toLocaleDateString('pt-BR') + ' ' + (new Date()).toLocaleTimeString('pt-BR', {hour: '2-digit', minute:'2-digit'});

  const payload = {
    title: document.getElementById('aviso_titulo').value.trim(),
    category: document.getElementById('aviso_prioridade').value,
    description: document.getElementById('aviso_conteudo').value.trim(),
    pinOnLogin: pinCb ? !!pinCb.checked : false
  };

  if (editId) {
    payload.updatedAt = nowStr;
    payload.updatedBy = <?= json_encode($currentUser['name'] ?: 'Administração SRE') ?>;
  } else {
    payload.authorName = <?= json_encode($currentUser['name'] ?: 'Administração SRE') ?>;
    payload.authorEmail = <?= json_encode($currentUser['email'] ?? '') ?>;
    payload.createdAt = nowStr;
  }

  try {
    const url = editId ? ('api/docs/notices/' + encodeURIComponent(editId)) : 'api/docs/notices';
    const method = editId ? 'PUT' : 'POST';
    const bodyObj = editId ? { merge: true, data: payload } : { data: payload };

    const res = await fetch(url, {
      method: method,
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(bodyObj)
    });
    const data = await res.json();
    if (res.ok && (data.id || data.ok || data.data)) {
      closeAvisoModal();
      await showAppAlert(
        editId ? 'Comunicado atualizado com sucesso!' : 'Comunicado publicado com sucesso no mural!',
        editId ? 'Comunicado Atualizado' : 'Comunicado Publicado',
        'success'
      );
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao salvar comunicado.', 'Erro ao Salvar', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao salvar comunicado.', 'Erro de Conexão', 'error');
  }
}

async function deleteAviso(id) {
  const confirmed = await showAppConfirm(
    'Deseja realmente EXCLUIR este comunicado do mural de avisos?',
    'Excluir Comunicado',
    'danger',
    'Sim, Excluir',
    'Cancelar'
  );
  if (!confirmed) return;
  try {
    const res = await fetch('api/docs/notices/' + encodeURIComponent(id), { method: 'DELETE' });
    const data = await res.json();
    if (data.success || data.ok) {
      await showAppAlert('Comunicado excluído com sucesso do mural!', 'Comunicado Excluído', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao excluir comunicado.', 'Erro ao Excluir', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao excluir comunicado.', 'Erro de Conexão', 'error');
  }
}

async function togglePinAviso(id, shouldPin) {
  try {
    const res = await fetch('api/docs/notices/' + encodeURIComponent(id), {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ merge: true, data: { pinOnLogin: !!shouldPin } })
    });
    const data = await res.json();
    if (res.ok && (data.id || data.ok || data.data)) {
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao atualizar fixação do aviso.', 'Erro', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao atualizar fixação do aviso.', 'Erro de Conexão', 'error');
  }
}
</script>
