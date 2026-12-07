<?php
declare(strict_types=1);

namespace SisRel;

require_once __DIR__ . '/../layout/icons.php';

$allUsers = $storage->getUsers()['users'] ?? [];
$profilesList = $storage->getProfiles()['profiles'] ?? [];
$profileCounts = [];
foreach ($allUsers as $u) {
    $pKey = $u['profileId'] ?? ($u['role'] ?? 'Outros');
    $profileCounts[$pKey] = ($profileCounts[$pKey] ?? 0) + 1;
}
?>

<!-- Modal de Configurações do Relatório e Redivisão -->
<div id="reportSettingsModal" class="modal-overlay" style="display: none;" onclick="closeReportSettingsModal(event)">
  <div class="modal-container" style="max-width: 680px; width: 95%;" onclick="event.stopPropagation()">
    
    <!-- Header do Modal -->
    <div class="modal-header">
      <div style="display: flex; align-items: center; gap: 10px;">
        <div style="width: 36px; height: 36px; border-radius: var(--radius-md); background: linear-gradient(135deg, #0ea5e9, #0284c7); display: flex; align-items: center; justify-content: center; color: #fff;">
          <?= icon('settings', 20) ?>
        </div>
        <div>
          <h2 style="font-size: 1.15rem; font-weight: 700;">Configurações do Relatório</h2>
          <p style="font-size: 0.78rem; color: var(--text-muted);">
            Edite os parâmetros da planilha, prazos e redivida os registros entre taxadores.
          </p>
        </div>
      </div>
      <button type="button" class="btn btn-icon" onclick="closeReportSettingsModal()" title="Fechar">
        <?= icon('x', 18) ?>
      </button>
    </div>

    <!-- Formulário -->
    <form id="reportSettingsForm" onsubmit="submitReportSettings(event)">
      <div class="modal-body" style="display: flex; flex-direction: column; gap: 16px; max-height: calc(85vh - 130px); overflow-y: auto;">
        
        <!-- Linha 1: Título e Identificador -->
        <div style="display: grid; grid-template-columns: 1.4fr 1fr; gap: 14px;">
          <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label" for="settingsReportTitle">Título do Relatório *</label>
            <input type="text" id="settingsReportTitle" class="form-input" required />
          </div>

          <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label" for="settingsReportTableName">Identificador da Tabela</label>
            <input type="text" id="settingsReportTableName" class="form-input" style="font-family: var(--font-mono); font-size: 0.8rem;" required />
          </div>
        </div>

        <!-- Linha 2: Prazo e Status -->
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
          <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label" for="settingsReportDeadline">Prazo de Cumprimento</label>
            <input type="date" id="settingsReportDeadline" class="form-input" />
          </div>

          <div class="form-group" style="margin-bottom: 0; justify-content: center;">
            <label class="form-label" style="margin-bottom: 8px;">Status de Edição</label>
            <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.85rem; color: var(--text-main);">
              <input type="checkbox" id="settingsReportIsEditable" style="accent-color: #6366f1; width: 16px; height: 16px;" />
              <span>Liberado para preenchimento</span>
            </label>
          </div>
        </div>

        <!-- Linha 3: Descrição -->
        <div class="form-group" style="margin-bottom: 0;">
          <label class="form-label" for="settingsReportDescription">Descrição / Resumo</label>
          <input type="text" id="settingsReportDescription" class="form-input" placeholder="Finalidade deste relatório..." />
        </div>

        <!-- Linha 4: Instruções -->
        <div class="form-group" style="margin-bottom: 0;">
          <label class="form-label" for="settingsReportInstructions">Instruções para Preenchimento</label>
          <textarea id="settingsReportInstructions" class="form-textarea" rows="2" placeholder="Regras e orientações de validação..."></textarea>
        </div>

        <!-- ========================================================================= -->
        <!-- SEÇÃO: OUTROS USUÁRIOS LIBERADOS PARA VISUALIZAR O RELATÓRIO             -->
        <!-- ========================================================================= -->
        <div style="background: rgba(99, 102, 241, 0.05); border: 1px solid rgba(99, 102, 241, 0.25); border-radius: var(--radius-lg); padding: 16px 18px;">
          <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 10px;">
            <div style="display: flex; align-items: center; gap: 10px;">
              <div style="width: 32px; height: 32px; border-radius: var(--radius-sm); background: linear-gradient(135deg, #6366f1, #4f46e5); display: flex; align-items: center; justify-content: center; color: #fff;">
                <?= icon('eye', 16) ?>
              </div>
              <div>
                <strong style="font-size: 0.92rem; color: #fff;">Outros Usuários com Permissão de Visualização</strong>
                <div style="font-size: 0.75rem; color: var(--text-muted);">
                  Usuários com perfil Escola, Diretor e Inspetor só podem ver o relatório se selecionados abaixo
                </div>
              </div>
            </div>
            <span id="selectedViewersCountBadge" class="badge badge-neutral" style="font-size: 0.72rem; color: #a5b4fc;">
              0 selecionados
            </span>
          </div>

          <!-- Filtros de Busca e Perfil -->
          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 10px; background: rgba(0, 0, 0, 0.15); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); padding: 8px 10px;">
            <div>
              <label class="form-label" for="allowedViewerProfileFilter" style="font-size: 0.7rem; margin-bottom: 2px;">
                Filtrar por Perfil:
              </label>
              <select 
                id="allowedViewerProfileFilter" 
                class="form-select" 
                style="height: 30px; font-size: 0.75rem; padding: 2px 6px;"
                onchange="filterAllowedViewersList()"
              >
                <option value="">Todos os Perfis (<?= count($allUsers) ?>)</option>
                <?php foreach ($profilesList as $prof): ?>
                  <?php $pId = $prof['id']; $cnt = $profileCounts[$pId] ?? 0; ?>
                  <option value="<?= htmlspecialchars($pId) ?>">
                    <?= htmlspecialchars($prof['name']) ?> (<?= $cnt ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div>
              <label class="form-label" for="allowedViewerSearch" style="font-size: 0.7rem; margin-bottom: 2px;">
                Buscar Servidor:
              </label>
              <div style="position: relative;">
                <input 
                  type="text" 
                  id="allowedViewerSearch" 
                  class="form-input" 
                  placeholder="Nome, MASP, e-mail..." 
                  style="height: 30px; font-size: 0.75rem; padding-left: 26px;" 
                  oninput="filterAllowedViewersList()" 
                />
                <span style="position: absolute; left: 8px; top: 50%; transform: translateY(-50%); color: var(--text-dim); display: flex;">
                  <?= icon('search', 12) ?>
                </span>
              </div>
            </div>
          </div>

          <!-- Ações Rápidas de Seleção -->
          <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; flex-wrap: wrap; gap: 6px;">
            <span style="font-size: 0.75rem; font-weight: 700; color: var(--text-dim); text-transform: uppercase;">
              Servidores Cadastrados:
            </span>
            <div style="display: flex; gap: 6px;">
              <button type="button" class="btn btn-secondary" style="font-size: 0.7rem; padding: 2px 6px; height: 24px;" onclick="selectAllAllowedViewers(true)" title="Marcar visíveis">
                Marcar Visíveis
              </button>
              <button type="button" class="btn btn-secondary" style="font-size: 0.7rem; padding: 2px 6px; height: 24px;" onclick="selectAllAllowedViewers(false)" title="Desmarcar visíveis">
                Desmarcar Visíveis
              </button>
            </div>
          </div>

          <!-- Lista de Usuários Liberados -->
          <div id="allowedViewersList" style="display: flex; flex-direction: column; gap: 6px; max-height: 180px; overflow-y: auto; background: rgba(0, 0, 0, 0.25); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); padding: 8px;">
            <?php foreach ($allUsers as $u): ?>
              <?php 
                $uProf = $u['profileId'] ?? ($u['role'] ?? '');
              ?>
              <label 
                class="allowed-viewer-item" 
                data-profile="<?= htmlspecialchars($uProf) ?>"
                data-search="<?= strtolower(htmlspecialchars($u['name'] . ' ' . $u['email'] . ' ' . ($u['masp'] ?? ''))) ?>"
                style="display: flex; align-items: center; justify-content: space-between; padding: 6px 8px; border-radius: 4px; background: rgba(255, 255, 255, 0.03); cursor: pointer;"
              >
                <div style="display: flex; align-items: center; gap: 8px;">
                  <input 
                    type="checkbox" 
                    class="allowed-viewer-cb" 
                    value="<?= htmlspecialchars($u['email']) ?>" 
                    data-id="<?= htmlspecialchars($u['id']) ?>" 
                    data-name="<?= htmlspecialchars($u['name']) ?>" 
                    data-email="<?= htmlspecialchars($u['email']) ?>" 
                    data-role="<?= htmlspecialchars($uProf) ?>" 
                    style="accent-color: #6366f1; width: 16px; height: 16px;" 
                    onchange="updateSelectedViewersCount()" 
                  />
                  <strong style="font-size: 0.8rem; color: #fff;"><?= htmlspecialchars($u['name']) ?></strong>
                  <?php if (!empty($u['masp'])): ?>
                    <span style="font-size: 0.68rem; color: #38bdf8; font-family: var(--font-mono); font-weight: 600;">[<?= htmlspecialchars($u['masp']) ?>]</span>
                  <?php endif; ?>
                  <span style="font-size: 0.7rem; color: var(--text-dim);">(<?= htmlspecialchars($u['email']) ?>)</span>
                </div>
                <span class="badge badge-neutral" style="font-size: 0.65rem;">
                  <?= htmlspecialchars($uProf) ?>
                </span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- ========================================================================= -->
        <!-- SEÇÃO: REDIVIDIR REGISTROS ENTRE OS TAXADORES RESPONSÁVEIS              -->
        <!-- ========================================================================= -->
        <div style="background: rgba(245, 158, 11, 0.05); border: 1px solid rgba(245, 158, 11, 0.25); border-radius: var(--radius-lg); padding: 16px 18px;">
          <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px;">
            <div style="display: flex; align-items: center; gap: 10px;">
              <div style="width: 32px; height: 32px; border-radius: var(--radius-sm); background: linear-gradient(135deg, #f59e0b, #d97706); display: flex; align-items: center; justify-content: center; color: #fff;">
                <?= icon('refresh-cw', 16) ?>
              </div>
              <div>
                <strong style="font-size: 0.92rem; color: #fff;">Dividir / Redividir entre Taxadores</strong>
                <div style="font-size: 0.75rem; color: var(--text-muted);">
                  Distribui os registros atuais por igual e deixa as sobras para atribuição manual
                </div>
              </div>
            </div>

            <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.85rem; font-weight: 700; color: #fbbf24;">
              <input type="checkbox" id="enableRedivision" style="accent-color: #f59e0b; width: 18px; height: 18px; cursor: pointer;" onchange="toggleRedivisionSection(this.checked)" />
              <span>Redividir Agora</span>
            </label>
          </div>

          <!-- Área Desdobrável de Redivisão -->
          <div id="redivisionSection" style="display: none; margin-top: 14px; padding-top: 14px; border-top: 1px solid rgba(245, 158, 11, 0.2);">
            
            <p style="font-size: 0.78rem; color: var(--text-muted); margin-bottom: 10px; line-height: 1.4;">
              Selecione quais os taxadores participarão da nova divisão. Todos os registros atuais da planilha serão divididos igualmente e os registros excedentes <strong>ficarão sem atribuição</strong> para distribuição manual.
            </p>

            <!-- Filtro de Servidores por Perfil e Busca na Redivisão -->
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 10px; background: rgba(0, 0, 0, 0.15); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); padding: 8px 10px;">
              <div>
                <label class="form-label" for="redivisionProfileFilter" style="font-size: 0.7rem; margin-bottom: 2px;">
                  Filtrar por Perfil:
                </label>
                <select 
                  id="redivisionProfileFilter" 
                  class="form-select" 
                  style="height: 30px; font-size: 0.75rem; padding: 2px 6px;"
                  onchange="filterRedivisionUsers(true)"
                >
                  <option value="">Todos os Perfis (<?= count($allUsers) ?>)</option>
                  <?php foreach ($profilesList as $prof): ?>
                    <?php $pId = $prof['id']; $cnt = $profileCounts[$pId] ?? 0; ?>
                    <option value="<?= htmlspecialchars($pId) ?>" <?= ($pId === 'Taxador') ? 'selected' : '' ?>>
                      <?= htmlspecialchars($prof['name']) ?> (<?= $cnt ?>)
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div>
                <label class="form-label" for="redivisionUserSearch" style="font-size: 0.7rem; margin-bottom: 2px;">
                  Buscar Servidor:
                </label>
                <div style="position: relative;">
                  <input 
                    type="text" 
                    id="redivisionUserSearch" 
                    class="form-input" 
                    placeholder="Nome, MASP..." 
                    style="height: 30px; font-size: 0.75rem; padding-left: 26px;" 
                    oninput="filterRedivisionUsers(false)" 
                  />
                  <span style="position: absolute; left: 8px; top: 50%; transform: translateY(-50%); color: var(--text-dim); display: flex;">
                    <?= icon('search', 12) ?>
                  </span>
                </div>
              </div>
            </div>

            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; flex-wrap: wrap; gap: 6px;">
              <span style="font-size: 0.75rem; font-weight: 700; color: var(--text-dim); text-transform: uppercase;">
                Taxadores Participantes:
              </span>
              <div style="display: flex; gap: 6px;">
                <button type="button" class="btn btn-secondary" style="font-size: 0.7rem; padding: 2px 6px; height: 24px;" onclick="selectVisibleRedivisionTaxadores(true)" title="Marcar visíveis">
                  Marcar Visíveis
                </button>
                <button type="button" class="btn btn-secondary" style="font-size: 0.7rem; padding: 2px 6px; height: 24px;" onclick="selectVisibleRedivisionTaxadores(false)" title="Desmarcar visíveis">
                  Desmarcar Visíveis
                </button>
              </div>
            </div>

            <!-- Lista de Taxadores -->
            <div id="redivisionTaxadoresList" style="display: flex; flex-direction: column; gap: 6px; max-height: 180px; overflow-y: auto; background: rgba(0, 0, 0, 0.25); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); padding: 8px;">
              <?php foreach ($allUsers as $u): ?>
                <?php 
                  $uProf = $u['profileId'] ?? ($u['role'] ?? '');
                  $isTaxadorDefault = ($uProf === 'Taxador');
                ?>
                <label 
                  class="redivision-taxador-item" 
                  data-profile="<?= htmlspecialchars($uProf) ?>"
                  data-search="<?= strtolower(htmlspecialchars($u['name'] . ' ' . $u['email'] . ' ' . ($u['masp'] ?? ''))) ?>"
                  style="display: <?= $isTaxadorDefault ? 'flex' : 'none' ?> !important; align-items: center; justify-content: space-between; padding: 6px 8px; border-radius: 4px; background: rgba(255, 255, 255, 0.03); cursor: pointer;"
                >
                  <div style="display: flex; align-items: center; gap: 8px;">
                    <input 
                      type="checkbox" 
                      class="redivision-taxador-cb" 
                      value="<?= htmlspecialchars($u['id']) ?>" 
                      data-name="<?= htmlspecialchars($u['name']) ?>" 
                      data-email="<?= htmlspecialchars($u['email']) ?>" 
                      <?= $isTaxadorDefault ? 'checked' : '' ?>
                      style="accent-color: #f59e0b; width: 16px; height: 16px;" 
                      onchange="recalculateRedivisionPreview()" 
                    />
                    <strong style="font-size: 0.8rem; color: #fff;"><?= htmlspecialchars($u['name']) ?></strong>
                    <?php if (!empty($u['masp'])): ?>
                      <span style="font-size: 0.68rem; color: #38bdf8; font-family: var(--font-mono); font-weight: 600;">[<?= htmlspecialchars($u['masp']) ?>]</span>
                    <?php endif; ?>
                    <span style="font-size: 0.7rem; color: var(--text-dim);">(<?= htmlspecialchars($u['email']) ?>)</span>
                  </div>
                  <span class="badge badge-neutral" style="font-size: 0.65rem;">
                    <?= htmlspecialchars($uProf) ?>
                  </span>
                </label>
              <?php endforeach; ?>
            </div>

            <!-- Simulação do Cálculo da Redivisão -->
            <div id="redivisionPreviewBox" style="margin-top: 12px; background: rgba(0, 0, 0, 0.3); border: 1px solid rgba(245, 158, 11, 0.3); border-radius: var(--radius-md); padding: 10px 14px; font-size: 0.8rem;">
              <!-- Preenchido dinamicamente via JS -->
            </div>
          </div>
        </div>

      </div>

      <!-- Rodapé -->
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeReportSettingsModal()">
          Cancelar
        </button>
        <button type="submit" class="btn btn-primary" style="padding: 10px 20px;">
          <?= icon('check', 16) ?>
          <span>Salvar Configurações</span>
        </button>
      </div>
    </form>
  </div>
</div>

<script>
window.filterRedivisionUsers = function(changeSelection) {
  if (changeSelection === undefined) changeSelection = true;
  var filterEl = document.getElementById('redivisionProfileFilter');
  var prof = filterEl ? filterEl.value.trim() : '';
  var searchEl = document.getElementById('redivisionUserSearch');
  var search = searchEl ? searchEl.value.toLowerCase().trim() : '';

  var items = document.querySelectorAll('#redivisionTaxadoresList .redivision-taxador-item');

  items.forEach(function(item) {
    var itemProf = (item.getAttribute('data-profile') || '').trim();
    var itemSearch = (item.getAttribute('data-search') || '').toLowerCase();

    // Quando filtrar pelo perfil, deve aparecer APENAS os usuários com aquele perfil!
    var matchProfile = (!prof || itemProf.toLowerCase() === prof.toLowerCase());
    var matchSearch = (!search || itemSearch.indexOf(search) !== -1);

    if (matchProfile && matchSearch) {
      item.style.setProperty('display', 'flex', 'important');
      if (changeSelection && prof) {
        var cb = item.querySelector('.redivision-taxador-cb');
        if (cb) cb.checked = true;
      }
    } else {
      item.style.setProperty('display', 'none', 'important');
      if (changeSelection && prof) {
        var cb = item.querySelector('.redivision-taxador-cb');
        if (cb) cb.checked = false;
      }
    }
  });

  if (typeof recalculateRedivisionPreview === 'function') {
    recalculateRedivisionPreview();
  }
};

window.selectVisibleRedivisionTaxadores = function(selectAll) {
  var items = document.querySelectorAll('#redivisionTaxadoresList .redivision-taxador-item');
  items.forEach(function(item) {
    if (item.style.display !== 'none') {
      var cb = item.querySelector('.redivision-taxador-cb');
      if (cb) cb.checked = selectAll;
    }
  });
  if (typeof recalculateRedivisionPreview === 'function') {
    recalculateRedivisionPreview();
  }
};

window.filterAllowedViewersList = function() {
  var filterEl = document.getElementById('allowedViewerProfileFilter');
  var prof = filterEl ? filterEl.value.trim().toLowerCase() : '';
  var searchEl = document.getElementById('allowedViewerSearch');
  var search = searchEl ? searchEl.value.toLowerCase().trim() : '';

  var items = document.querySelectorAll('#allowedViewersList .allowed-viewer-item');
  items.forEach(function(item) {
    var itemProf = (item.getAttribute('data-profile') || '').trim().toLowerCase();
    var itemSearch = (item.getAttribute('data-search') || '').toLowerCase();

    var matchesProf = !prof || (itemProf === prof);
    var matchesSearch = !search || itemSearch.indexOf(search) !== -1;

    if (matchesProf && matchesSearch) {
      item.style.setProperty('display', 'flex', 'important');
    } else {
      item.style.setProperty('display', 'none', 'important');
    }
  });
};

window.selectAllAllowedViewers = function(selectAll) {
  var items = document.querySelectorAll('#allowedViewersList .allowed-viewer-item');
  items.forEach(function(item) {
    if (item.style.display !== 'none') {
      var cb = item.querySelector('.allowed-viewer-cb');
      if (cb) cb.checked = selectAll;
    }
  });
  if (window.updateSelectedViewersCount) window.updateSelectedViewersCount();
};

window.updateSelectedViewersCount = function() {
  var count = document.querySelectorAll('#allowedViewersList .allowed-viewer-cb:checked').length;
  var badge = document.getElementById('selectedViewersCountBadge');
  if (badge) {
    badge.textContent = count + ' selecionado' + (count === 1 ? '' : 's');
  }
};
</script>
