<?php
declare(strict_types=1);

namespace SisRel;

require_once __DIR__ . '/../layout/icons.php';

$profilesList = $storage->getProfiles()['profiles'] ?? [];
$canManageProfiles = !empty($currentUser['isGeneralAdmin']) || ($currentUser['role'] ?? '') === 'Administrador' || Auth::hasPermission('manageUsers', $storage);

$permissionDefinitions = [
    'createReports' => [
        'label' => 'Criar Novos Relatórios',
        'desc' => 'Permite importar planilhas e criar novas tabelas no sistema'
    ],
    'deleteReports' => [
        'label' => 'Excluir Relatórios',
        'desc' => 'Permite apagar relatórios e arquivos anexados'
    ],
    'readOnlyReports' => [
        'label' => 'Somente Leitura nos Relatórios',
        'desc' => 'Permite consultar e visualizar dados dos relatórios sem permissão de alterar valores'
    ],
    'toggleReportLock' => [
        'label' => 'Bloquear/Desbloquear Planilha',
        'desc' => 'Pode travar a edição geral do relatório para finalização'
    ],
    'lockRowsAndCols' => [
        'label' => 'Travar Linhas e Colunas',
        'desc' => 'Pode bloquear linhas ou colunas específicas individualmente'
    ],
    'editCells' => [
        'label' => 'Editar Células de Dados',
        'desc' => 'Permite alterar valores e textos nas células da planilha'
    ],
    'manageColumns' => [
        'label' => 'Gerenciar/Adicionar Colunas',
        'desc' => 'Pode inserir novas colunas, alterar larguras e ocultar campos'
    ],
    'exportExcel' => [
        'label' => 'Exportar para Excel (.xlsx)',
        'desc' => 'Permite baixar a planilha preenchida em formato Excel'
    ],
    'assignUsers' => [
        'label' => 'Atribuir Usuários',
        'desc' => 'Pode definir quais operadores têm acesso a cada relatório'
    ],
    'manageUsers' => [
        'label' => 'Gerenciar Usuários e Perfis',
        'desc' => 'Controle total de contas, senhas e matriz de perfis'
    ],
];
?>

<div style="display: flex; flex-direction: column; gap: 20px;">
  <!-- Banner de Gestão de Perfis -->
  <div style="background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-lg); padding: 22px 28px; display: flex; align-items: center; justify-content: space-between; box-shadow: var(--shadow-md); flex-wrap: wrap; gap: 16px;">
    <div>
      <h1 style="font-size: 1.45rem; font-weight: 800; letter-spacing: -0.02em; margin-bottom: 4px; display: flex; align-items: center; gap: 10px;">
        <?= icon('shield', 22, '', 'color: #8b5cf6;') ?>
        <span>Gerenciamento de Perfis de Acesso</span>
      </h1>
      <p style="font-size: 0.85rem; color: var(--text-muted);">
        Definição granular de permissões operacionais do sistema SisRel. Crie, edite e personalize os níveis de acesso.
      </p>
    </div>

    <?php if ($canManageProfiles): ?>
      <button type="button" class="btn btn-primary" onclick="openProfileModal()">
        <?= icon('plus', 16) ?>
        <span>Novo Perfil</span>
      </button>
    <?php endif; ?>
  </div>

  <!-- Cards de Perfis e Permissões -->
  <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(360px, 1fr)); gap: 20px;">
    <?php foreach ($profilesList as $prof): ?>
      <?php
        $pColor = $prof['color'] ?? '#6366f1';
        $perms = $prof['permissions'] ?? [];
        $isGeneralAdminProf = ($prof['id'] === 'administrador_geral');
      ?>
      <div style="background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-lg); padding: 22px; display: flex; flex-direction: column; justify-content: space-between; box-shadow: var(--shadow-sm); transition: transform 0.15s ease, border-color 0.15s ease;">
        <div>
          <!-- Header do Card -->
          <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; gap: 10px;">
            <div style="display: flex; align-items: center; gap: 10px;">
              <div style="width: 16px; height: 16px; border-radius: 4px; background: <?= htmlspecialchars($pColor) ?>; box-shadow: 0 0 10px <?= htmlspecialchars($pColor) ?>55;"></div>
              <h3 style="font-size: 1.1rem; font-weight: 700; color: #fff;">
                <?= htmlspecialchars($prof['name']) ?>
              </h3>
            </div>

            <!-- Botões de Ação do Perfil -->
            <div style="display: flex; align-items: center; gap: 6px;">
              <?php if ($isGeneralAdminProf): ?>
                <span class="badge" style="background: rgba(239, 68, 68, 0.15); color: #f87171; border-color: rgba(239, 68, 68, 0.3); font-size: 0.68rem;">Sistema</span>
              <?php else: ?>
                <span class="badge badge-neutral" style="font-size: 0.68rem;"><?= htmlspecialchars($prof['id']) ?></span>
              <?php endif; ?>

              <?php if ($canManageProfiles): ?>
                <button 
                  type="button" 
                  class="btn btn-secondary btn-icon" 
                  style="width: 30px; height: 30px; padding: 0;"
                  onclick='openProfileModal(<?= json_encode($prof, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)' 
                  title="Editar Perfil"
                >
                  <?= icon('edit', 14) ?>
                </button>

                <?php if (!$isGeneralAdminProf): ?>
                  <button 
                    type="button" 
                    class="btn btn-secondary btn-icon" 
                    style="width: 30px; height: 30px; padding: 0; color: #ef4444;"
                    onclick="deleteProfile('<?= htmlspecialchars($prof['id']) ?>', '<?= htmlspecialchars(addslashes($prof['name'])) ?>')" 
                    title="Excluir Perfil"
                  >
                    <?= icon('trash-2', 14) ?>
                  </button>
                <?php endif; ?>
              <?php endif; ?>
            </div>
          </div>

          <p style="font-size: 0.8rem; color: var(--text-muted); margin-bottom: 18px; line-height: 1.45; min-height: 38px;">
            <?= htmlspecialchars($prof['description'] ?: 'Perfil operacional com permissões customizadas de acesso ao sistema.') ?>
          </p>

          <!-- Matriz de Permissões do Perfil -->
          <div style="padding-top: 14px; border-top: 1px solid var(--border-subtle); display: flex; flex-direction: column; gap: 7px;">
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 4px;">
              <span style="font-size: 0.72rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: var(--text-dim);">
                Permissões Atribuídas:
              </span>
              <?php
                $activeCount = count(array_filter($perms));
                $totalCount = count($permissionDefinitions);
              ?>
              <span style="font-size: 0.72rem; color: var(--text-muted); font-family: var(--font-mono);">
                <?= $activeCount ?> / <?= $totalCount ?> ativas
              </span>
            </div>

            <?php foreach ($permissionDefinitions as $permKey => $permInfo): ?>
              <?php $hasPerm = !empty($perms[$permKey]); ?>
              <div style="display: flex; align-items: center; justify-content: space-between; font-size: 0.78rem; padding: 3px 0; border-bottom: 1px dashed rgba(255, 255, 255, 0.04);">
                <span style="color: <?= $hasPerm ? 'var(--text-main)' : 'var(--text-dim)' ?>;" title="<?= htmlspecialchars($permInfo['desc']) ?>">
                  <?= htmlspecialchars($permInfo['label']) ?>
                </span>
                <?php if ($hasPerm): ?>
                  <span style="color: #34d399; display: flex;"><?= icon('check', 14) ?></span>
                <?php else: ?>
                  <span style="color: rgba(255, 255, 255, 0.15); display: flex;"><?= icon('x', 14) ?></span>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL DE CADASTRO E EDIÇÃO DE PERFIL                                      -->
<!-- ========================================================================= -->
<div id="profileModal" class="modal-overlay" style="display: none;" onclick="closeProfileModal(event)">
  <div class="modal-container" style="max-width: 600px; width: 95%; max-height: 90vh; display: flex; flex-direction: column;" onclick="event.stopPropagation()">
    <div class="modal-header">
      <div style="display: flex; align-items: center; gap: 10px;">
        <div style="width: 36px; height: 36px; border-radius: var(--radius-md); background: rgba(139, 92, 246, 0.15); display: flex; align-items: center; justify-content: center; color: #a78bfa;">
          <?= icon('shield', 18) ?>
        </div>
        <div>
          <h2 id="profileModalTitle" style="font-size: 1.15rem; font-weight: 700;">Novo Perfil de Acesso</h2>
          <p style="font-size: 0.78rem; color: var(--text-muted);">
            Configure as permissões e o nível de acesso operacional deste perfil.
          </p>
        </div>
      </div>
      <button type="button" class="btn btn-icon" onclick="closeProfileModal()" title="Fechar">
        <?= icon('x', 18) ?>
      </button>
    </div>

    <form id="profileForm" onsubmit="saveProfileForm(event)" style="display: flex; flex-direction: column; flex: 1; overflow: hidden;">
      <input type="hidden" id="profileFormId" value="" />

      <div class="modal-body" style="overflow-y: auto; padding: 18px 24px; display: flex; flex-direction: column; gap: 16px;">
        
        <!-- Nome do Perfil -->
        <div class="form-group" style="margin-bottom: 0;">
          <label class="form-label" for="profileFormName">Nome do Perfil *</label>
          <input 
            type="text" 
            id="profileFormName" 
            class="form-input" 
            required 
            placeholder="Ex: Auditor Fiscal, Supervisor de Campo..." 
          />
        </div>

        <!-- Descrição -->
        <div class="form-group" style="margin-bottom: 0;">
          <label class="form-label" for="profileFormDescription">Descrição da Função</label>
          <textarea 
            id="profileFormDescription" 
            class="form-textarea" 
            rows="2" 
            placeholder="Descreva as responsabilidades e escopo de atuação deste perfil..."
          ></textarea>
        </div>

        <!-- Cor de Destaque -->
        <div class="form-group" style="margin-bottom: 0;">
          <label class="form-label">Cor de Identificação</label>
          <div style="display: flex; align-items: center; gap: 10px;">
            <input 
              type="color" 
              id="profileFormColor" 
              value="#6366f1" 
              style="width: 44px; height: 36px; padding: 2px; border-radius: var(--radius-md); border: 1px solid var(--border-subtle); background: var(--bg-card); cursor: pointer;" 
            />
            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
              <?php foreach (['#ef4444', '#f59e0b', '#10b981', '#3b82f6', '#8b5cf6', '#ec4899', '#64748b'] as $presetColor): ?>
                <button 
                  type="button" 
                  style="width: 24px; height: 24px; border-radius: 50%; background: <?= $presetColor ?>; border: 2px solid transparent; cursor: pointer; transition: transform 0.1s ease;" 
                  onmouseover="this.style.transform='scale(1.15)'" 
                  onmouseout="this.style.transform='scale(1)'"
                  onclick="document.getElementById('profileFormColor').value = '<?= $presetColor ?>'"
                  title="Selecionar <?= $presetColor ?>"
                ></button>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <!-- Matriz de Permissões -->
        <div>
          <label class="form-label" style="margin-bottom: 8px;">Permissões do Perfil</label>
          <div style="background: rgba(0, 0, 0, 0.25); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); padding: 10px 14px; display: flex; flex-direction: column; gap: 10px;">
            <?php foreach ($permissionDefinitions as $permKey => $permInfo): ?>
              <label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer; padding: 6px 0; border-bottom: 1px dashed rgba(255, 255, 255, 0.05);">
                <input 
                  type="checkbox" 
                  id="perm_<?= $permKey ?>" 
                  class="profile-perm-cb" 
                  data-perm="<?= $permKey ?>" 
                  style="margin-top: 3px; accent-color: #8b5cf6; width: 16px; height: 16px; cursor: pointer;" 
                />
                <div style="flex: 1;">
                  <strong style="font-size: 0.825rem; color: #fff; display: block;">
                    <?= htmlspecialchars($permInfo['label']) ?>
                  </strong>
                  <span style="font-size: 0.72rem; color: var(--text-dim); line-height: 1.3; display: block;">
                    <?= htmlspecialchars($permInfo['desc']) ?>
                  </span>
                </div>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

      </div>

      <div class="modal-footer" style="padding: 16px 24px;">
        <button type="button" class="btn btn-secondary" onclick="closeProfileModal()">
          Cancelar
        </button>
        <button type="submit" id="btnSaveProfile" class="btn btn-primary" style="padding: 10px 22px;">
          <?= icon('check', 16) ?>
          <span>Salvar Perfil</span>
        </button>
      </div>
    </form>
  </div>
</div>
