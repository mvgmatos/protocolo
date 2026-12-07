<?php
declare(strict_types=1);

namespace SisRel;

require_once __DIR__ . '/../layout/icons.php';

$currentUser = Auth::user();
$isReadOnlyProfile = Auth::hasPermission('readOnlyReports', $storage);
$canEditCells = Auth::hasPermission('editCells', $storage) && !$isReadOnlyProfile;
$canManageCols = Auth::hasPermission('manageColumns', $storage) && !$isReadOnlyProfile;
$canLock = Auth::hasPermission('toggleReportLock', $storage) && !$isReadOnlyProfile;
$canLockRowsAndCols = Auth::hasPermission('lockRowsAndCols', $storage) && !$isReadOnlyProfile;
$canExport = Auth::hasPermission('exportExcel', $storage);
$isAdmin = Auth::isAdmin();

$isLocked = empty($reportData['isEditable']);
$columns = $reportData['columns'] ?? [];
$rows = $reportData['rows'] ?? [];

// Identifica se existe coluna de Taxador Responsável
$taxadorColId = null;
$taxadorCol = null;
foreach ($columns as $c) {
    if ($c['id'] === 'taxador_responsavel' || preg_match('/taxador/i', $c['label'] ?? '') || preg_match('/respons[aá]vel/i', $c['label'] ?? '')) {
        $taxadorColId = $c['id'];
        $taxadorCol = $c;
        break;
    }
}

// Perfil do usuário e identificação de colunas de Análise
$userRole = $currentUser['role'] ?? ($currentUser['profileId'] ?? '');
$isTaxador = !$isAdmin && in_array(strtolower($userRole), ['taxador', 'taxadores'], true);

$isRowAssignedToUser = static function (array $row, ?string $taxColId, array $user): bool {
    if ($taxColId === null) return false;
    $curTax = trim((string)($row['cells'][$taxColId] ?? ''));
    if ($curTax === '') return false;
    $curTaxLower = strtolower($curTax);
    $userNameLower = strtolower(trim((string)($user['name'] ?? '')));
    $userEmailLower = strtolower(trim((string)($user['email'] ?? '')));
    $userMasp = strtolower(trim((string)($user['masp'] ?? '')));
    if ($userNameLower !== '' && (str_contains($userNameLower, $curTaxLower) || str_contains($curTaxLower, $userNameLower))) {
        return true;
    }
    if ($userEmailLower !== '' && str_contains($curTaxLower, $userEmailLower)) {
        return true;
    }
    if ($userMasp !== '' && str_contains($curTaxLower, $userMasp)) {
        return true;
    }
    return false;
};

// Taxador visualiza todos os registros do relatório, mas só edita as linhas atribuídas ao seu nome (coluna de Análise)

// Localiza todas as colunas marcadas como "Análise" ou "Análise do taxador"
$analiseColIds = [];
foreach ($columns as $c) {
    $lbl = trim($c['label'] ?? '');
    $cid = trim($c['id'] ?? '');
    if (preg_match('/an[aá]lise(\s+do\s+taxador)?/i', $lbl) || preg_match('/an[aá]lise/i', $cid)) {
        $analiseColIds[] = $cid;
    }
}

// Contagem de registros sem taxador (sobras da divisão) apenas se a coluna de taxador existir
$unassignedCount = 0;
$allTaxadorNames = [];
if ($taxadorCol !== null) {
    if (!empty($taxadorCol['options'])) {
        $allTaxadorNames = $taxadorCol['options'];
    }
    foreach ($rows as $r) {
        $val = trim((string)($r['cells'][$taxadorColId] ?? ''));
        if ($val === '') {
            $unassignedCount++;
        } elseif (!in_array($val, $allTaxadorNames, true)) {
            $allTaxadorNames[] = $val;
        }
    }
    if ($isAdmin && isset($storage)) {
        $allUsersData = $storage->getUsers();
        $existingLower = array_map(static fn($n) => mb_strtolower(trim((string)$n), 'UTF-8'), $allTaxadorNames);
        foreach (($allUsersData['users'] ?? []) as $u) {
            if (($u['status'] ?? 'active') !== 'active') continue;
            $uRole = strtolower(trim((string)($u['role'] ?? ($u['profileId'] ?? ''))));
            if (!in_array($uRole, ['taxador', 'taxadores'], true)) continue;
            $parts = preg_split('/\s+/u', trim((string)($u['name'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
            if (!$parts) continue;
            $shortName = implode(' ', array_slice($parts, 0, 2));
            if ($shortName !== '' && !in_array(mb_strtolower($shortName, 'UTF-8'), $existingLower, true)) {
                $allTaxadorNames[] = $shortName;
                $existingLower[] = mb_strtolower($shortName, 'UTF-8');
            }
        }
    }
}

$hiddenColsCount = 0;
foreach ($columns as $c) {
    if (!empty($c['hidden'])) $hiddenColsCount++;
}

$hiddenRowsCount = 0;
foreach ($rows as $r) {
    if (!empty($r['hidden'])) $hiddenRowsCount++;
}

// Larguras das colunas de controle (ordem, travar, ocultar, excluir)
$ctrlWidths = $reportData['ctrlWidths'] ?? [];
$wIndex = (int)($ctrlWidths['_ctrl_index'] ?? 46);
$wLock = (int)($ctrlWidths['_ctrl_lock'] ?? 36);
$wHide = (int)($ctrlWidths['_ctrl_hide'] ?? 36);
$wDelete = (int)($ctrlWidths['_ctrl_delete'] ?? 36);

$totalTableWidth = $wIndex;
if ($isAdmin) {
    $totalTableWidth += $wLock + $wHide;
    if (!$isLocked) {
        $totalTableWidth += $wDelete;
    }
}
foreach ($columns as $c) {
    if (!empty($c['hidden'])) continue;
    $totalTableWidth += max(30, (int)($c['width'] ?? 180));
}
?>

<!-- Injeção dos Dados do Relatório para manipulação em Vanilla JS -->
<script>
  window.__CURRENT_REPORT__ = <?= json_encode($reportData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?: 'null' ?>;
  window.__TAXADOR_COL_ID__ = <?= json_encode($taxadorColId, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?: 'null' ?>;
  window.__AVAILABLE_TAXADORES__ = <?= json_encode($allTaxadorNames, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?: '[]' ?>;
  window.__CAN_EDIT_CELLS__ = <?= json_encode($canEditCells && !$isLocked) ?>;
  window.__IS_ADMIN__ = <?= json_encode($isAdmin) ?>;
  window.__IS_TAXADOR__ = <?= json_encode($isTaxador) ?>;
  window.__ANALISE_COL_IDS__ = <?= json_encode($analiseColIds, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?: '[]' ?>;
</script>

<div class="report-viewer-container" style="display: flex; flex-direction: column; gap: 8px;">
  
  <!-- Barra de Ferramentas Superior Compacta (TableToolbar) -->
  <div style="background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-lg); padding: 10px 14px; box-shadow: var(--shadow-md);">
    
    <!-- Linha Superior da Barra: Título e Status -->
    <div class="table-toolbar-top" style="display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 8px; flex-wrap: wrap;">
      <div style="display: flex; align-items: center; gap: 10px; min-width: 0;">
        <a href="<?= htmlspecialchars($baseUrl) ?>/index.php?tab=reports" class="btn btn-secondary btn-icon" style="width: 30px; height: 30px; padding: 0;" title="Voltar ao Painel">
          <?= icon('arrow-left', 15) ?>
        </a>
        <div style="min-width: 0;">
          <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            <h1 style="font-size: 1.05rem; font-weight: 800; letter-spacing: -0.02em; margin: 0;">
              <?= htmlspecialchars($reportData['title'] ?? 'Visualizador de Relatório') ?>
            </h1>
            <?php if ($isLocked): ?>
              <span class="badge badge-danger" style="font-size: 0.68rem; padding: 2px 7px;">
                <?= icon('lock', 11) ?> Bloqueado
              </span>
            <?php elseif ($isReadOnlyProfile): ?>
              <span class="badge" style="background: rgba(6, 182, 212, 0.15); color: #38bdf8; border: 1px solid rgba(6, 182, 212, 0.3); font-size: 0.68rem; padding: 2px 7px;">
                <?= icon('eye', 11) ?> Somente Leitura
              </span>
            <?php else: ?>
              <span class="badge badge-success" style="font-size: 0.68rem; padding: 2px 7px;">
                <?= icon('unlock', 11) ?> Liberado para Edição
              </span>
            <?php endif; ?>
          </div>
          <div style="font-family: var(--font-mono); font-size: 0.68rem; color: var(--text-dim); margin-top: 1px;">
            ID: <strong><?= htmlspecialchars($reportData['tableName'] ?? $reportData['id']) ?></strong>
            <?php if (!empty($reportData['deadline'])): ?>
              &bull; Prazo: <span style="color: #fbbf24; font-weight: 600;"><?= date('d/m/Y', strtotime($reportData['deadline'])) ?></span>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- Ações Rápidas: Orientações, Trava Geral, Exportação e Salvar -->
      <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
        <?php if (!empty($reportData['instructions'])): ?>
          <button
            type="button"
            class="btn btn-secondary"
            onclick="openModal('instructionsModal')"
            title="Ler orientações para preenchimento deste relatório"
            style="height: 30px; padding: 0 10px; font-size: 0.74rem; background: rgba(99, 102, 241, 0.14); border-color: rgba(99, 102, 241, 0.4); color: #a5b4fc;"
          >
            <?= icon('file-text', 14) ?>
            <span>Orientações</span>
          </button>
        <?php endif; ?>

        <?php if ($canLock): ?>
          <button 
            type="button" 
            class="btn btn-secondary" 
            onclick="toggleReportLock('<?= htmlspecialchars($reportData['id']) ?>', <?= $isLocked ? 'true' : 'false' ?>)"
            style="height: 30px; padding: 0 10px; font-size: 0.74rem; <?= $isLocked ? 'color: #34d399; border-color: rgba(52, 211, 153, 0.3);' : 'color: #f87171; border-color: rgba(248, 113, 113, 0.3);' ?>"
          >
            <?= icon($isLocked ? 'unlock' : 'lock', 14) ?>
            <span><?= $isLocked ? 'Desbloquear Planilha' : 'Bloquear Planilha' ?></span>
          </button>
        <?php endif; ?>

        <!-- Configurações do Relatório (inclusive redivisão) - Exclusivo Administrador -->
        <?php if ($isAdmin): ?>
          <button 
            type="button" 
            class="btn btn-secondary" 
            onclick="openReportSettingsModal()" 
            title="Editar parâmetros, prazo e redividir taxadores"
            style="height: 30px; padding: 0 10px; font-size: 0.74rem;"
          >
            <?= icon('settings', 14) ?>
            <span>Configurações</span>
          </button>
        <?php endif; ?>

        <!-- Exportação -->
        <?php if ($canExport): ?>
          <button type="button" class="btn btn-secondary" onclick="exportReportToExcel()" title="Baixar como arquivo Excel (.xlsx)" style="height: 30px; padding: 0 10px; font-size: 0.74rem;">
            <?= icon('download', 14) ?>
            <span>Exportar XLSX</span>
          </button>

          <button type="button" class="btn btn-secondary" onclick="exportReportToHTML()" title="Baixar como relatório HTML completo para visualização e impressão" style="height: 30px; padding: 0 10px; font-size: 0.74rem; color: #38bdf8; border-color: rgba(56, 189, 248, 0.3);">
            <?= icon('file-text', 14) ?>
            <span>Exportar HTML</span>
          </button>
        <?php endif; ?>

        <?php if ($canEditCells): ?>
          <button type="button" id="btnSaveReportChanges" class="btn btn-primary" onclick="saveAllReportChanges()" style="height: 30px; padding: 0 12px; font-size: 0.74rem; opacity: 0.6; pointer-events: none;">
            <?= icon('check', 14) ?>
            <span>Salvar Alterações</span>
          </button>
        <?php endif; ?>
      </div>
    </div>

    <!-- Linha Inferior da Barra: Filtros, Busca e Botão de Atribuição Manual -->
    <div class="table-toolbar-actions" style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; padding-top: 8px; border-top: 1px solid var(--border-subtle);">
      
      <div style="display: flex; align-items: center; gap: 10px; flex: 1; flex-wrap: wrap;">
        <!-- Busca Rápida nas Células -->
        <div style="position: relative; width: 100%; max-width: 260px;">
          <span style="position: absolute; left: 10px; top: 50%; transform: translateY(-50%); color: var(--text-dim); display: flex;">
            <?= icon('search', 14) ?>
          </span>
          <input 
            type="text" 
            id="tableSearchInput" 
            class="form-input" 
            placeholder="Buscar nas células..." 
            style="padding-left: 32px; height: 34px; font-size: 0.8rem;" 
            oninput="handleTableSearch(this.value)" 
          />
        </div>

        <?php if ($taxadorCol !== null): ?>
          <!-- Filtro por Taxador Responsável -->
          <div style="display: flex; align-items: center; gap: 6px;">
            <span style="font-size: 0.78rem; color: var(--text-muted); font-weight: 600;">Taxador:</span>
            <select id="tableTaxadorFilter" class="form-select" style="height: 34px; font-size: 0.8rem; width: auto;" onchange="handleTaxadorFilterChange(this.value)">
              <option value="all">Todos os Registros (<?= count($rows) ?>)</option>
              <option value="mine">Meus Registros Atribuídos</option>
              <option value="unassigned" style="color: #fbbf24; font-weight: 700;">
                Sem Taxador / Pendentes (<?= $unassignedCount ?>)
              </option>
              <?php foreach ($allTaxadorNames as $tName): ?>
                <option value="<?= htmlspecialchars($tName) ?>"><?= htmlspecialchars($tName) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <?php if ($isAdmin): ?>
            <!-- Botão de Atribuição Manual de Taxadores com Destaque (Apenas Administrador) -->
            <button 
              type="button" 
              id="btnManualTaxadorModal"
              class="btn <?= $unassignedCount > 0 ? 'btn-secondary' : 'btn-secondary' ?>" 
              onclick="openManualTaxadorModal()"
              style="height: 34px; font-size: 0.78rem; <?= $unassignedCount > 0 ? 'background: rgba(245, 158, 11, 0.15); border-color: rgba(245, 158, 11, 0.4); color: #fbbf24;' : '' ?>"
              title="Atribuir taxador responsável aos registros pendentes que sobraram da divisão"
            >
              <?= icon('user-check', 16) ?>
              <span>Atribuição Manual de Taxadores</span>
              <?php if ($unassignedCount > 0): ?>
                <span class="badge badge-warning" style="padding: 2px 6px; font-size: 0.7rem;">
                  <?= $unassignedCount ?> pendente(s)
                </span>
              <?php endif; ?>
            </button>
          <?php endif; ?>
        <?php endif; ?>

        <?php if ($isTaxador): ?>
          <div style="display: flex; align-items: center; gap: 6px;">
            <span class="badge" style="background: rgba(16, 185, 129, 0.15); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.3); font-size: 0.75rem; padding: 4px 10px;">
              <?= icon('shield', 13) ?> Taxador: Visualização completa &bull; Edição liberada apenas nos seus registros (coluna de Análise)
            </span>
          </div>
        <?php endif; ?>
      </div>

      <div style="display: flex; align-items: center; gap: 8px;">
        <?php if ($isAdmin && $hiddenRowsCount > 0): ?>
          <button 
            type="button" 
            class="btn btn-secondary" 
            style="height: 34px; font-size: 0.78rem; color: #38bdf8; border-color: rgba(56, 189, 248, 0.4);" 
            onclick="restoreHiddenRows()" 
            title="Reexibir todas as <?= $hiddenRowsCount ?> linhas ocultadas"
          >
            <?= icon('eye', 14) ?>
            <span>Reexibir Linhas (<?= $hiddenRowsCount ?>)</span>
          </button>
        <?php endif; ?>

        <?php if ($isAdmin && $hiddenColsCount > 0): ?>
          <button 
            type="button" 
            class="btn btn-secondary" 
            style="height: 34px; font-size: 0.78rem; color: #a78bfa; border-color: rgba(167, 139, 250, 0.4);" 
            onclick="restoreHiddenColumns()" 
            title="Reexibir todas as <?= $hiddenColsCount ?> colunas ocultadas"
          >
            <?= icon('eye', 14) ?>
            <span>Reexibir Colunas (<?= $hiddenColsCount ?>)</span>
          </button>
        <?php endif; ?>

        <?php if ($isAdmin && !$isLocked): ?>
          <button 
            type="button" 
            class="btn btn-secondary" 
            style="height: 34px; font-size: 0.78rem; color: #34d399; border-color: rgba(52, 211, 153, 0.35);" 
            onclick="addNewRowToReport()" 
            title="Inserir um novo registro no final da planilha"
          >
            <?= icon('plus', 15) ?>
            <span>Nova Linha</span>
          </button>
        <?php endif; ?>

        <?php if ($isAdmin): ?>
          <button type="button" class="btn btn-secondary" style="height: 34px; font-size: 0.78rem;" onclick="openColumnConfigModal()">
            <?= icon('columns', 15) ?>
            <span>Gerenciar / Inserir Colunas</span>
          </button>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Orientações para Preenchimento exibidas em modal compacto via botão na barra -->

  <!-- Contêiner da Planilha / Grid estilo Excel (Responsivo e com Scroll Horizontal Sempre Visível) -->
  <div 
    id="reportTableWrapper" 
    class="report-table-container"
  >
    <table id="spreadsheetTable" style="width: <?= (int)$totalTableWidth ?>px; border-collapse: separate; border-spacing: 0; font-size: 0.825rem; text-align: left; table-layout: fixed;">
      <!-- Definições de Largura de Coluna (ColGroup para ajuste dinâmico a 60fps) -->
      <colgroup id="spreadsheetColgroup">
        <col id="col_elem__ctrl_index" style="width: <?= $wIndex ?>px;">
        <?php if ($isAdmin): ?>
          <col id="col_elem__ctrl_lock" style="width: <?= $wLock ?>px;">
          <col id="col_elem__ctrl_hide" style="width: <?= $wHide ?>px;">
        <?php endif; ?>
        <?php if ($isAdmin && !$isLocked): ?>
          <col id="col_elem__ctrl_delete" style="width: <?= $wDelete ?>px;">
        <?php endif; ?>
        <?php foreach ($columns as $c): ?>
          <?php if (!empty($c['hidden'])) continue; ?>
          <col id="col_elem_<?= htmlspecialchars($c['id']) ?>" style="width: <?= (int)($c['width'] ?? 180) ?>px;">
        <?php endforeach; ?>
      </colgroup>

      <!-- Cabeçalho das Colunas -->
      <thead style="position: sticky; top: 0; z-index: 20; background: var(--bg-table-header);">
        <tr>
          <!-- Coluna # de Linha -->
          <th 
            data-col-id="_ctrl_index" 
            style="width: <?= $wIndex ?>px; text-align: center; padding: 10px 4px; border-bottom: 2px solid var(--border-subtle); border-right: 1px solid var(--border-subtle); color: var(--text-dim); font-size: 0.75rem; font-weight: 700; user-select: none; position: relative; overflow: visible !important;"
          >
            <span>#</span>
            <?php if ($isAdmin): ?>
              <div 
                class="col-resize-handle" 
                onmousedown="initColResize(event, '_ctrl_index')"
                ondblclick="autoFitColumn('_ctrl_index')"
                title="Arraste para redimensionar esta coluna"
              ></div>
            <?php endif; ?>
          </th>

          <?php if ($isAdmin): ?>
            <!-- Trava de Linha -->
            <th 
              data-col-id="_ctrl_lock" 
              style="width: <?= $wLock ?>px; text-align: center; padding: 10px 2px; border-bottom: 2px solid var(--border-subtle); border-right: 1px solid var(--border-subtle); color: var(--text-dim); user-select: none; position: relative; overflow: visible !important;" 
              title="Travar linha"
            >
              <span><?= icon('lock', 13) ?></span>
              <div 
                class="col-resize-handle" 
                onmousedown="initColResize(event, '_ctrl_lock')"
                ondblclick="autoFitColumn('_ctrl_lock')"
                title="Arraste para redimensionar esta coluna"
              ></div>
            </th>

            <!-- Ocultar Linha -->
            <th 
              data-col-id="_ctrl_hide" 
              style="width: <?= $wHide ?>px; text-align: center; padding: 10px 2px; border-bottom: 2px solid var(--border-subtle); border-right: 1px solid var(--border-subtle); color: var(--text-dim); user-select: none; position: relative; overflow: visible !important;" 
              title="Ocultar linha"
            >
              <span><?= icon('eye-off', 13) ?></span>
              <div 
                class="col-resize-handle" 
                onmousedown="initColResize(event, '_ctrl_hide')"
                ondblclick="autoFitColumn('_ctrl_hide')"
                title="Arraste para redimensionar esta coluna"
              ></div>
            </th>
          <?php endif; ?>

          <!-- Excluir Linha -->
          <?php if ($isAdmin && !$isLocked): ?>
            <th 
              data-col-id="_ctrl_delete" 
              style="width: <?= $wDelete ?>px; text-align: center; padding: 10px 2px; border-bottom: 2px solid var(--border-subtle); border-right: 1px solid var(--border-subtle); color: var(--text-dim); user-select: none; position: relative; overflow: visible !important;" 
              title="Excluir linha"
            >
              <span><?= icon('trash-2', 13) ?></span>
              <div 
                class="col-resize-handle" 
                onmousedown="initColResize(event, '_ctrl_delete')"
                ondblclick="autoFitColumn('_ctrl_delete')"
                title="Arraste para redimensionar esta coluna"
              ></div>
            </th>
          <?php endif; ?>

          <!-- Colunas de Dados -->
          <?php foreach ($columns as $cIdx => $col): ?>
            <?php 
              if (!empty($col['hidden'])) continue; 
              $isColLocked = !empty($col['locked']);
              $colWidth = (int)($col['width'] ?? 180);
              $colAlign = strtolower(trim((string)($col['align'] ?? 'left')));
              if (!in_array($colAlign, ['left', 'center', 'right'], true)) $colAlign = 'left';
              $isTaxadorCol = ($taxadorColId !== null && $col['id'] === $taxadorColId);
              $isAnaliseCol = in_array($col['id'], $analiseColIds, true);
            ?>
            <th 
              data-col-id="<?= htmlspecialchars($col['id']) ?>" 
              style="width: <?= $colWidth ?>px; padding: 8px 10px 6px 8px; vertical-align: middle; border-bottom: 2px solid <?= $isAnaliseCol ? '#10b981' : 'var(--border-subtle)' ?>; border-right: 1px solid var(--border-subtle); position: relative; user-select: none; overflow: visible !important; <?= $isTaxadorCol ? 'background: rgba(245, 158, 11, 0.08); color: #fbbf24;' : ($isAnaliseCol ? 'background: rgba(16, 185, 129, 0.08);' : '') ?>"
            >
              <div class="th-content-wrapper">
                <span class="th-label-text" style="text-align: <?= $colAlign ?>;" title="<?= htmlspecialchars($col['label']) ?>">
                  <?= htmlspecialchars($col['label']) ?>
                  <?php if ($isAnaliseCol): ?>
                    <span class="badge" style="background: rgba(16, 185, 129, 0.2); color: #34d399; font-size: 0.65rem; margin-left: 4px; padding: 1px 4px;">Análise</span>
                  <?php endif; ?>
                </span>
                
                <div class="th-actions-wrapper">
                  <?php if ($isAdmin): ?>
                    <!-- Alinhamento da Coluna (Esquerda / Centro / Direita) -->
                    <div style="display: inline-flex; align-items: center; gap: 1px; margin-right: auto;" title="Alinhamento da coluna">
                      <button type="button" class="col-align-btn <?= $colAlign === 'left' ? 'active' : '' ?>" data-align="left" onclick="setColumnAlignment('<?= htmlspecialchars($col['id']) ?>', 'left')" title="Alinhar à esquerda">E</button>
                      <button type="button" class="col-align-btn <?= $colAlign === 'center' ? 'active' : '' ?>" data-align="center" onclick="setColumnAlignment('<?= htmlspecialchars($col['id']) ?>', 'center')" title="Centralizar">C</button>
                      <button type="button" class="col-align-btn <?= $colAlign === 'right' ? 'active' : '' ?>" data-align="right" onclick="setColumnAlignment('<?= htmlspecialchars($col['id']) ?>', 'right')" title="Alinhar à direita">D</button>
                    </div>

                    <!-- Botão Ocultar Coluna (Apenas Administrador) -->
                    <button 
                      type="button" 
                      class="btn-icon" 
                      style="padding: 2px; color: var(--text-dim); transition: color 0.15s ease;" 
                      onclick="hideColumn('<?= htmlspecialchars($col['id']) ?>')"
                      title="Ocultar coluna &quot;<?= htmlspecialchars($col['label']) ?>&quot;"
                      onmouseover="this.style.color='#f87171'" 
                      onmouseout="this.style.color='var(--text-dim)'"
                    >
                      <?= icon('eye-off', 12) ?>
                    </button>

                    <!-- Botão Bloquear Coluna (Apenas Administrador) -->
                    <button 
                      type="button" 
                      class="btn-icon" 
                      style="padding: 2px; color: <?= $isColLocked ? '#f87171' : 'var(--text-dim)' ?>;" 
                      onclick="toggleColumnLock('<?= htmlspecialchars($col['id']) ?>')"
                      title="<?= $isColLocked ? 'Desbloquear esta coluna' : 'Bloquear esta coluna' ?>"
                    >
                      <?= icon($isColLocked ? 'lock' : 'unlock', 12) ?>
                    </button>
                  <?php endif; ?>
                </div>
              </div>

              <?php if ($isAdmin): ?>
                <!-- Handle de Redimensionamento Livre (Apenas Administrador) -->
                <div 
                  class="col-resize-handle" 
                  onmousedown="initColResize(event, '<?= htmlspecialchars($col['id']) ?>')"
                  ondblclick="autoFitColumn('<?= htmlspecialchars($col['id']) ?>')"
                  title="Arraste para redimensionar livremente ou dê 2 cliques para auto-ajustar"
                ></div>
              <?php endif; ?>
            </th>
          <?php endforeach; ?>
        </tr>
      </thead>

      <!-- Linhas de Dados -->
      <tbody id="spreadsheetBody">
        <?php foreach ($rows as $rIdx => $row): ?>
          <?php 
            if (!empty($row['hidden'])) continue;
            $rowId = $row['id'] ?? ('row_' . ($rIdx + 1));
            $isRowLocked = !empty($row['locked']);
            $currentTaxadorVal = ($taxadorColId !== null) ? trim((string)($row['cells'][$taxadorColId] ?? '')) : '';
            
            // Verificação abrangente se a linha pertence ao usuário logado
            $isMyRow = false;
            if ($currentTaxadorVal !== '') {
              $curTaxLower = strtolower($currentTaxadorVal);
              $userNameLower = strtolower($currentUser['name'] ?? '');
              $userEmailLower = strtolower($currentUser['email'] ?? '');
              $userMasp = trim((string)($currentUser['masp'] ?? ''));
              if ($userNameLower !== '' && (strpos($userNameLower, $curTaxLower) !== false || strpos($curTaxLower, $userNameLower) !== false)) {
                $isMyRow = true;
              } elseif ($userEmailLower !== '' && strpos($curTaxLower, $userEmailLower) !== false) {
                $isMyRow = true;
              } elseif ($userMasp !== '' && strpos($curTaxLower, $userMasp) !== false) {
                $isMyRow = true;
              }
            }
          ?>
          <tr 
            id="<?= htmlspecialchars($rowId) ?>" 
            data-row-id="<?= htmlspecialchars($rowId) ?>" 
            data-taxador="<?= htmlspecialchars(strtolower($currentTaxadorVal)) ?>" 
            data-mine="<?= $isMyRow ? '1' : '0' ?>" 
            style="background: <?= ($isTaxador && $isMyRow) ? 'rgba(16, 185, 129, 0.04)' : (($rIdx % 2 === 0) ? 'var(--bg-table-row)' : 'var(--bg-table-row-alt)') ?>; transition: background 0.15s ease;"
          >
            <!-- Número da Linha -->
            <td data-col-id="_ctrl_index" style="text-align: center; padding: 8px 4px; border-bottom: 1px solid var(--border-subtle); border-right: 1px solid var(--border-subtle); color: var(--text-dim); font-size: 0.72rem; font-family: var(--font-mono); user-select: none; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
              <?= $rIdx + 1 ?>
            </td>

            <?php if ($isAdmin): ?>
              <!-- Trava de Linha (Apenas Administrador) -->
              <td data-col-id="_ctrl_lock" style="text-align: center; padding: 8px 2px; border-bottom: 1px solid var(--border-subtle); border-right: 1px solid var(--border-subtle); overflow: hidden;">
                <button 
                  type="button" 
                  class="btn-icon" 
                  style="padding: 2px; color: <?= $isRowLocked ? '#f87171' : 'var(--text-dim)' ?>;" 
                  onclick="toggleRowLock('<?= htmlspecialchars($rowId) ?>')"
                  title="<?= $isRowLocked ? 'Desbloquear esta linha' : 'Bloquear esta linha' ?>"
                >
                  <?= icon($isRowLocked ? 'lock' : 'unlock', 12) ?>
                </button>
              </td>

              <!-- Ocultar Linha (Apenas Administrador) -->
              <td data-col-id="_ctrl_hide" style="text-align: center; padding: 6px 2px; border-bottom: 1px solid var(--border-subtle); border-right: 1px solid var(--border-subtle); overflow: hidden;">
                <button 
                  type="button" 
                  class="btn-icon" 
                  style="padding: 2px; color: var(--text-dim); transition: color 0.15s ease;" 
                  onclick="hideRow('<?= htmlspecialchars($rowId) ?>')"
                  title="Ocultar esta linha"
                  onmouseover="this.style.color='#fbbf24'" 
                  onmouseout="this.style.color='var(--text-dim)'"
                >
                  <?= icon('eye-off', 13) ?>
                </button>
              </td>
            <?php endif; ?>

            <!-- Excluir Linha -->
            <?php if ($isAdmin && !$isLocked): ?>
              <td data-col-id="_ctrl_delete" style="text-align: center; padding: 6px 2px; border-bottom: 1px solid var(--border-subtle); border-right: 1px solid var(--border-subtle); overflow: hidden;">
                <button 
                  type="button" 
                  class="btn-icon" 
                  style="padding: 2px; color: #ef4444;" 
                  onclick="deleteRowFromReport('<?= htmlspecialchars($rowId) ?>')" 
                  title="Excluir esta linha"
                >
                  <?= icon('x', 14) ?>
                </button>
              </td>
            <?php endif; ?>

            <!-- Células de Dados -->
            <?php foreach ($columns as $col): ?>
              <?php 
                if (!empty($col['hidden'])) continue; 
                $colId = $col['id'];
                $val = $row['cells'][$colId] ?? '';
                $isColLocked = !empty($col['locked']);
                $isAnaliseCol = in_array($colId, $analiseColIds, true);
                $isTaxadorCol = ($taxadorColId !== null && $colId === $taxadorColId);
                $colWidth = (int)($col['width'] ?? 180);
                $colAlign = strtolower(trim((string)($col['align'] ?? 'left')));
                if (!in_array($colAlign, ['left', 'center', 'right'], true)) $colAlign = 'left';

                // Regra de Permissões:
                // Administrador: edita tudo que não estiver travado.
                // Taxador: edita SOMENTE a coluna de Análise nas linhas atribuídas a ele.
                // Outros perfis: dependem de $canEditCells
                if ($isAdmin) {
                  $cellEditable = !$isLocked && !$isRowLocked && !$isColLocked;
                } elseif ($isTaxador) {
                  $cellEditable = $isMyRow && $isAnaliseCol && !$isLocked && !$isRowLocked && !$isColLocked;
                } else {
                  $cellEditable = $canEditCells && !$isLocked && !$isRowLocked && !$isColLocked;
                }
                $cellLocked = !$cellEditable;
              ?>
              <td 
                data-col-id="<?= htmlspecialchars($colId) ?>" 
                data-row-id="<?= htmlspecialchars($rowId) ?>" 
                style="padding: 6px 10px; border-bottom: 1px solid var(--border-subtle); border-right: 1px solid var(--border-subtle); position: relative; vertical-align: top; text-align: <?= $colAlign ?>; white-space: normal; word-break: break-word; overflow-wrap: anywhere; <?= ($isTaxador && $cellEditable) ? 'background: rgba(16, 185, 129, 0.07); outline: 1px dashed rgba(16, 185, 129, 0.35);' : ($cellLocked ? 'background: rgba(0, 0, 0, 0.15);' : '') ?>"
              >
                <?php if ($isTaxadorCol): ?>
                  <!-- Célula de Taxador Responsável Especial -->
                  <?php if (!empty($val)): ?>
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 6px; flex-wrap: wrap;">
                      <span class="badge" style="background: rgba(245, 158, 11, 0.15); color: #fbbf24; border-color: rgba(245, 158, 11, 0.3); font-size: 0.75rem; white-space: normal; word-break: break-word;">
                        <?= htmlspecialchars($val) ?>
                      </span>
                      <?php if ($isAdmin && !$isLocked && !$isRowLocked && !$isColLocked): ?>
                        <select 
                          class="form-select" 
                          style="height: 24px; padding: 0 4px; font-size: 0.7rem; width: 22px; opacity: 0.5;" 
                          onchange="changeRowTaxador('<?= htmlspecialchars($rowId) ?>', this.value)" 
                          title="Alterar Taxador Responsável"
                        >
                          <option value="">-- Alterar Taxador --</option>
                          <?php foreach ($allTaxadorNames as $tOpt): ?>
                            <option value="<?= htmlspecialchars($tOpt) ?>" <?= ($tOpt === $val) ? 'selected' : '' ?>><?= htmlspecialchars($tOpt) ?></option>
                          <?php endforeach; ?>
                        </select>
                      <?php endif; ?>
                    </div>
                  <?php else: ?>
                    <?php if ($isAdmin && !$isLocked && !$isRowLocked && !$isColLocked): ?>
                      <!-- Vazio / Sem Atribuição -> Permite ao coordenador/admin atribuir na própria célula -->
                      <div style="display: flex; align-items: center; gap: 6px;">
                        <select 
                          class="form-select" 
                          style="height: 28px; padding: 2px 8px; font-size: 0.75rem; border-style: dashed; border-color: rgba(245, 158, 11, 0.5); background: rgba(245, 158, 11, 0.08); color: #fbbf24; white-space: normal;"
                          onchange="changeRowTaxador('<?= htmlspecialchars($rowId) ?>', this.value)"
                        >
                          <option value="">+ Atribuir Taxador...</option>
                          <?php foreach ($allTaxadorNames as $tOpt): ?>
                            <option value="<?= htmlspecialchars($tOpt) ?>"><?= htmlspecialchars($tOpt) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                    <?php else: ?>
                      <span style="color: var(--text-dim); font-size: 0.75rem; font-style: italic;">Não atribuído</span>
                    <?php endif; ?>
                  <?php endif; ?>

                <?php elseif (($col['type'] ?? '') === 'select' && !empty($col['options'])): ?>
                  <!-- Célula de Seleção (Dropdown) configurada -->
                  <?php if ($cellLocked): ?>
                    <div style="font-size: 0.8rem; padding: 2px 4px; color: var(--text-muted); white-space: normal; word-break: break-word;">
                      <?= htmlspecialchars((string)$val) ?: '-' ?>
                    </div>
                  <?php else: ?>
                    <?php $showAnaliseControls = $isAnaliseCol && !$cellLocked; ?>
                    <div class="analise-cell-wrap" style="<?= $showAnaliseControls ? 'display: flex; align-items: center; gap: 6px;' : '' ?>">
                      <select 
                        class="form-select analise-row-input" 
                        data-row-id="<?= htmlspecialchars($rowId) ?>"
                        data-col-id="<?= htmlspecialchars($colId) ?>"
                        style="height: auto; min-height: 28px; padding: 2px 6px; font-size: 0.78rem; width: 100%; border-radius: 4px; white-space: normal; <?= $showAnaliseControls ? 'flex: 1; min-width: 0;' : '' ?>" 
                        onchange="handleSelectCellChange(this, '<?= htmlspecialchars($rowId) ?>', '<?= htmlspecialchars($colId) ?>')<?= $showAnaliseControls ? "; markRowAnaliseDirty('" . htmlspecialchars($rowId) . "', '" . htmlspecialchars($colId) . "')" : '' ?>"
                      >
                        <option value="">-- Selecione --</option>
                        <?php foreach ($col['options'] as $opt): ?>
                          <option value="<?= htmlspecialchars((string)$opt) ?>" <?= ((string)$opt === (string)$val) ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string)$opt) ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                      <?php if ($showAnaliseControls): ?>
                        <div style="display: inline-flex; align-items: center; gap: 3px; flex-shrink: 0;">
                          <button type="button" class="btn-icon btn-row-edit-analise" onclick="focusRowAnaliseCell('<?= htmlspecialchars($rowId) ?>', '<?= htmlspecialchars($colId) ?>')" title="Editar análise deste registro" style="padding: 4px; color: #93c5fd; background: rgba(59, 130, 246, 0.14); border: 1px solid rgba(59, 130, 246, 0.3); border-radius: 6px; cursor: pointer;">
                            <?= icon('edit-2', 12) ?>
                          </button>
                          <button type="button" class="btn-icon btn-row-save-analise" data-save-row="<?= htmlspecialchars($rowId) ?>" data-save-col="<?= htmlspecialchars($colId) ?>" onclick="saveSingleRowAnalise('<?= htmlspecialchars($rowId) ?>', '<?= htmlspecialchars($colId) ?>', this)" title="Salvar este registro individualmente" style="display: none; padding: 4px 6px; color: #34d399; background: rgba(16, 185, 129, 0.2); border: 1px solid rgba(16, 185, 129, 0.5); border-radius: 6px; cursor: pointer; align-items: center; gap: 3px; font-size: 0.7rem; font-weight: 700;">
                            <?= icon('check', 13) ?>
                          </button>
                        </div>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>

                <?php elseif (($col['type'] ?? '') === 'file' || (is_array($val) && ($val['type'] ?? '') === 'attachment')): ?>
                  <!-- Célula de Arquivo / PDF (Upload Seguro SQLite) -->
                  <?php 
                    $isAttachment = is_array($val) && ($val['type'] ?? '') === 'attachment';
                    $attName = $isAttachment ? ($val['name'] ?? 'Arquivo') : '';
                    $attUrl = $isAttachment ? ($val['url'] ?? ('api/attachments/' . ($val['attachmentId'] ?? ''))) : '';
                    $attExt = $isAttachment ? strtolower($val['ext'] ?? 'file') : '';
                    $attId = $isAttachment ? ($val['attachmentId'] ?? 0) : 0;
                    $isPdf = ($attExt === 'pdf');
                  ?>
                  <?php if ($isAttachment): ?>
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 6px; flex-wrap: wrap;">
                      <button 
                        type="button" 
                        class="badge" 
                        style="display: inline-flex; align-items: center; gap: 4px; text-decoration: none; background: <?= $isPdf ? 'rgba(239, 68, 68, 0.15)' : 'rgba(59, 130, 246, 0.15)' ?>; color: <?= $isPdf ? '#fca5a5' : '#93c5fd' ?>; border: 1px solid <?= $isPdf ? 'rgba(239, 68, 68, 0.3)' : 'rgba(59, 130, 246, 0.3)' ?>; font-size: 0.72rem; max-width: 180px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; cursor: pointer; transition: filter 0.15s ease;"
                        onclick="openSisRelFileViewer('<?= htmlspecialchars($attUrl) ?>', '<?= htmlspecialchars(addslashes($attName)) ?>', '<?= $isPdf ? 'pdf' : $attExt ?>')"
                        title="<?= htmlspecialchars($attName) ?> - Clique para visualizar no sistema"
                      >
                        <?= icon($isPdf ? 'file-text' : 'paperclip', 12) ?>
                        <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"><?= htmlspecialchars($attName) ?></span>
                      </button>
                      <?php if (!$cellLocked): ?>
                        <button 
                          type="button" 
                          class="btn-icon" 
                          style="color: #ef4444; padding: 2px;" 
                          onclick="removeCellAttachment(<?= (int)$attId ?>, '<?= htmlspecialchars($rowId) ?>', '<?= htmlspecialchars($colId) ?>')"
                          title="Remover anexo"
                        >
                          <?= icon('x', 12) ?>
                        </button>
                      <?php endif; ?>
                    </div>
                  <?php else: ?>
                    <?php if (!$cellLocked): ?>
                      <button 
                        type="button" 
                        class="btn btn-outline" 
                        style="padding: 2px 8px; font-size: 0.72rem; height: 26px; border-style: dashed; gap: 4px; width: 100%; justify-content: center;"
                        onclick="triggerCellFileUpload('<?= htmlspecialchars($rowId) ?>', '<?= htmlspecialchars($colId) ?>')"
                        title="Anexar arquivo PDF ou documento nesta célula"
                      >
                        <?= icon('paperclip', 12) ?> Anexar...
                      </button>
                    <?php else: ?>
                      <span style="color: var(--text-dim); font-size: 0.75rem;">-</span>
                    <?php endif; ?>
                  <?php endif; ?>

                <?php else: ?>
                  <!-- Célula de Dados Comum -->
                  <?php
                    $isUrlVal = is_string($val) && (
                      preg_match('/^https?:\/\//i', trim($val)) || 
                      strpos($val, 'drive.google.com') !== false
                    );
                  ?>
                  <?php if ($isUrlVal): ?>
                    <!-- Link / URL de Arquivo -> Botão Seguro sem expor link na barra do navegador -->
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 6px;">
                      <button 
                        type="button" 
                        class="badge" 
                        style="display: inline-flex; align-items: center; gap: 4px; background: rgba(59, 130, 246, 0.15); color: #93c5fd; border: 1px solid rgba(59, 130, 246, 0.3); font-size: 0.72rem; padding: 2px 8px; border-radius: 6px; cursor: pointer; max-width: 100%; transition: all 0.15s ease;"
                        onclick="openSisRelFileViewer('<?= htmlspecialchars($val) ?>', '<?= htmlspecialchars(addslashes($col['label'] ?? 'Documento')) ?>', 'pdf')"
                        title="Visualizar documento no sistema (sem expor link na barra do navegador)"
                      >
                        <?= icon('file-text', 12) ?>
                        <span style="font-weight: 600;">Ver Documento</span>
                      </button>
                      <?php if (!$cellLocked): ?>
                        <button 
                          type="button" 
                          class="btn-icon" 
                          style="color: var(--text-dim); padding: 2px;" 
                          onclick="editUrlCell(this, '<?= htmlspecialchars($rowId) ?>', '<?= htmlspecialchars($colId) ?>', '<?= htmlspecialchars(addslashes($val)) ?>')"
                          title="Editar link URL"
                        >
                          <?= icon('edit-2', 11) ?>
                        </button>
                      <?php endif; ?>
                    </div>
                  <?php else: ?>
                    <?php $showAnaliseControls = $isAnaliseCol && !$cellLocked; ?>
                    <div class="analise-cell-wrap" style="<?= $showAnaliseControls ? 'display: flex; align-items: flex-start; gap: 6px;' : '' ?>">
                      <div 
                        class="spreadsheet-cell <?= $cellLocked ? 'locked-cell' : 'editable-cell' ?> <?= $showAnaliseControls ? 'analise-row-input' : '' ?>" 
                        data-row-id="<?= htmlspecialchars($rowId) ?>"
                        data-col-id="<?= htmlspecialchars($colId) ?>"
                        contenteditable="<?= $cellLocked ? 'false' : 'true' ?>" 
                        <?= $showAnaliseControls ? "oninput=\"markRowAnaliseDirty('" . htmlspecialchars($rowId) . "', '" . htmlspecialchars($colId) . "')\"" : '' ?>
                        onblur="handleCellBlur(this, '<?= htmlspecialchars($rowId) ?>', '<?= htmlspecialchars($colId) ?>')"
                        onkeydown="handleCellKeyDown(event, this)"
                        style="min-height: 22px; outline: none; border-radius: 4px; padding: 2px 4px; white-space: normal; word-break: break-word; overflow-wrap: anywhere; <?= $showAnaliseControls ? 'flex: 1; min-width: 0;' : '' ?> <?= $cellLocked ? 'color: var(--text-muted); cursor: not-allowed;' : 'cursor: text;' ?>"
                      ><?= htmlspecialchars((string)$val) ?></div>
                      <?php if ($showAnaliseControls): ?>
                        <div style="display: inline-flex; align-items: center; gap: 3px; flex-shrink: 0;">
                          <button type="button" class="btn-icon btn-row-edit-analise" onclick="focusRowAnaliseCell('<?= htmlspecialchars($rowId) ?>', '<?= htmlspecialchars($colId) ?>')" title="Editar análise deste registro" style="padding: 4px; color: #93c5fd; background: rgba(59, 130, 246, 0.14); border: 1px solid rgba(59, 130, 246, 0.3); border-radius: 6px; cursor: pointer;">
                            <?= icon('edit-2', 12) ?>
                          </button>
                          <button type="button" class="btn-icon btn-row-save-analise" data-save-row="<?= htmlspecialchars($rowId) ?>" data-save-col="<?= htmlspecialchars($colId) ?>" onclick="saveSingleRowAnalise('<?= htmlspecialchars($rowId) ?>', '<?= htmlspecialchars($colId) ?>', this)" title="Salvar este registro individualmente" style="display: none; padding: 4px 6px; color: #34d399; background: rgba(16, 185, 129, 0.2); border: 1px solid rgba(16, 185, 129, 0.5); border-radius: 6px; cursor: pointer; align-items: center; gap: 3px; font-size: 0.7rem; font-weight: 700;">
                            <?= icon('check', 13) ?>
                          </button>
                        </div>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>
                <?php endif; ?>
              </td>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Input oculto para upload de arquivo na célula -->
<input type="file" id="cellAttachmentFileInput" style="display: none;" onchange="handleCellFileSelected(event)" accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.png,.jpg,.jpeg,.txt,.zip,.rar" />

<!-- Modais do Relatório -->
<?php if (!empty($reportData['instructions'])): ?>
<div id="instructionsModal" class="modal-overlay" style="display: none;" onclick="if(event.target === this) closeModal('instructionsModal')">
  <div class="modal-container" style="max-width: 620px; width: 95%;" onclick="event.stopPropagation()">
    <div class="modal-header">
      <div style="display: flex; align-items: center; gap: 10px;">
        <div style="width: 34px; height: 34px; border-radius: var(--radius-md); background: rgba(99, 102, 241, 0.15); display: flex; align-items: center; justify-content: center; color: #818cf8;">
          <?= icon('file-text', 18) ?>
        </div>
        <div>
          <h2 style="font-size: 1.05rem; font-weight: 700;">Orientações para Preenchimento</h2>
          <p style="font-size: 0.74rem; color: var(--text-muted);"><?= htmlspecialchars($reportData['title'] ?? 'Relatório') ?></p>
        </div>
      </div>
      <button type="button" class="btn btn-icon" onclick="closeModal('instructionsModal')" title="Fechar">
        <?= icon('x', 18) ?>
      </button>
    </div>
    <div class="modal-body" style="max-height: 60vh; overflow-y: auto; font-size: 0.86rem; color: var(--text-main); line-height: 1.6;">
      <?= nl2br(htmlspecialchars($reportData['instructions'])) ?>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-primary" onclick="closeModal('instructionsModal')">
        <?= icon('check', 15) ?> Entendi
      </button>
    </div>
  </div>
</div>
<?php endif; ?>
<?php require_once __DIR__ . '/file_viewer_modal.php'; ?>
<?php if ($isAdmin): ?>
  <?php require_once __DIR__ . '/manual_taxador_modal.php'; ?>
  <?php require_once __DIR__ . '/column_modal.php'; ?>
  <?php require_once __DIR__ . '/settings_modal.php'; ?>
<?php endif; ?>
