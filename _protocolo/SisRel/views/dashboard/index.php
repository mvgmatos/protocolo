<?php
declare(strict_types=1);

namespace SisRel;

require_once __DIR__ . '/../layout/icons.php';

$reportsData = $storage->getReportsIndex()['reports'] ?? [];
$usersData = $storage->getUsers()['users'] ?? [];
$currentUser = Auth::user();

$canCreate = Auth::isAdmin();
$canDelete = Auth::isAdmin();
$canLock = Auth::isAdmin();
$canAssign = Auth::isAdmin();

// Filtra relatórios que o usuário tem permissão de visualizar
$visibleReports = [];
foreach ($reportsData as $rep) {
    if (Auth::canAccessReport($rep, $storage)) {
        $visibleReports[] = $rep;
    }
}

// Métricas do Dashboard
$totalVisible = count($visibleReports);
$editableCount = 0;
$lockedCount = 0;
$myCount = 0;
$userEmail = strtolower($currentUser['email'] ?? '');

foreach ($visibleReports as $r) {
    if (!empty($r['isEditable'])) {
        $editableCount++;
    } else {
        $lockedCount++;
    }

    $assigned = array_map('strtolower', $r['assignedUserEmails'] ?? []);
    if (in_array($userEmail, $assigned, true)) {
        $myCount++;
    }
}
?>

<!-- Banner do Dashboard -->
<div class="dashboard-banner" style="background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-lg); padding: 24px 28px; margin-bottom: 24px; display: flex; align-items: center; justify-content: space-between; box-shadow: var(--shadow-md);">
  <div>
    <h1 style="font-size: 1.5rem; font-weight: 800; letter-spacing: -0.02em; margin-bottom: 6px; display: flex; align-items: center; gap: 10px;">
      <span>Painel de Relatórios & Planilhas</span>
      <span class="badge badge-neutral" style="font-size: 0.75rem;">SRE Januária</span>
    </h1>
    <p style="font-size: 0.85rem; color: var(--text-muted);">
      Gerencie, acompanhe e edite as tabelas de dados, prazos e atribuições de taxadores.
    </p>
  </div>

  <div class="dashboard-banner-actions" style="display: flex; align-items: center; gap: 12px;">
    <?php if ($canCreate): ?>
      <button type="button" class="btn btn-primary" onclick="openNewReportModal()">
        <?= icon('plus', 18) ?>
        <span>Novo Relatório</span>
      </button>
    <?php endif; ?>
  </div>
</div>

<!-- Grid de Métricas / Cards de Estatística -->
<div class="dashboard-stats-grid" style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 24px;">
  <div style="background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); padding: 18px 20px;">
    <div style="display: flex; align-items: center; justify-content: space-between; color: var(--text-muted); font-size: 0.8rem; font-weight: 600; margin-bottom: 8px;">
      <span>Total de Relatórios</span>
      <?= icon('file-spreadsheet', 18, '', 'color: #6366f1;') ?>
    </div>
    <div style="font-size: 1.8rem; font-weight: 800; color: #fff;"><?= $totalVisible ?></div>
  </div>

  <div style="background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); padding: 18px 20px;">
    <div style="display: flex; align-items: center; justify-content: space-between; color: var(--text-muted); font-size: 0.8rem; font-weight: 600; margin-bottom: 8px;">
      <span>Em Andamento (Liberados)</span>
      <?= icon('unlock', 18, '', 'color: #10b981;') ?>
    </div>
    <div style="font-size: 1.8rem; font-weight: 800; color: #10b981;"><?= $editableCount ?></div>
  </div>

  <div style="background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); padding: 18px 20px;">
    <div style="display: flex; align-items: center; justify-content: space-between; color: var(--text-muted); font-size: 0.8rem; font-weight: 600; margin-bottom: 8px;">
      <span>Bloqueados / Concluídos</span>
      <?= icon('lock', 18, '', 'color: #ef4444;') ?>
    </div>
    <div style="font-size: 1.8rem; font-weight: 800; color: #f87171;"><?= $lockedCount ?></div>
  </div>

  <div style="background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); padding: 18px 20px;">
    <div style="display: flex; align-items: center; justify-content: space-between; color: var(--text-muted); font-size: 0.8rem; font-weight: 600; margin-bottom: 8px;">
      <span>Atribuídos a Mim</span>
      <?= icon('user-check', 18, '', 'color: #f59e0b;') ?>
    </div>
    <div style="font-size: 1.8rem; font-weight: 800; color: #fbbf24;"><?= $myCount ?></div>
  </div>
</div>

<!-- Barra de Filtros e Busca -->
<div class="dashboard-filters" style="background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); padding: 14px 18px; margin-bottom: 24px; display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap;">
  <div style="display: flex; align-items: center; gap: 12px; flex: 1; min-width: 260px;">
    <div style="position: relative; width: 100%; max-width: 380px;">
      <span style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-dim); display: flex;">
        <?= icon('search', 16) ?>
      </span>
      <input 
        type="text" 
        id="reportSearchInput" 
        class="form-input" 
        placeholder="Buscar por título ou tabela..." 
        style="padding-left: 36px; height: 38px;" 
        oninput="filterReportCards()" 
      />
    </div>
  </div>

  <div style="display: flex; align-items: center; gap: 12px;">
    <select id="reportStatusFilter" class="form-select" style="height: 38px; width: auto; font-size: 0.825rem;" onchange="filterReportCards()">
      <option value="all">Todos os Status</option>
      <option value="unlocked">Liberados para Edição</option>
      <option value="locked">Bloqueados</option>
    </select>

    <select id="reportUserFilter" class="form-select" style="height: 38px; width: auto; font-size: 0.825rem;" onchange="filterReportCards()">
      <option value="all">Todas as Atribuições</option>
      <option value="mine">Atribuídos a Mim</option>
    </select>
  </div>
</div>

<!-- Grid de Relatórios -->
<div id="reportsContainer" class="dashboard-reports-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(360px, 1fr)); gap: 20px;">
  <?php if (empty($visibleReports)): ?>
    <div style="grid-column: 1 / -1; text-align: center; padding: 60px 20px; background: var(--bg-card); border: 1px dashed var(--border-subtle); border-radius: var(--radius-lg);">
      <div style="width: 50px; height: 50px; border-radius: 50%; background: rgba(255, 255, 255, 0.04); display: flex; align-items: center; justify-content: center; margin: 0 auto 16px; color: var(--text-dim);">
        <?= icon('file-spreadsheet', 24) ?>
      </div>
      <h3 style="font-size: 1.15rem; font-weight: 700; margin-bottom: 6px;">Nenhum relatório encontrado</h3>
      <p style="font-size: 0.85rem; color: var(--text-muted); max-width: 420px; margin: 0 auto 20px;">
        Nenhuma planilha foi adicionada ainda ou você não possui atribuição de acesso aos relatórios existentes.
      </p>
      <?php if ($canCreate): ?>
        <button type="button" class="btn btn-primary" onclick="openNewReportModal()">
          <?= icon('plus', 16) ?>
          <span>Adicionar Primeiro Relatório</span>
        </button>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <?php foreach ($visibleReports as $rep): ?>
      <?php
        $isLocked = empty($rep['isEditable']);
        $assignedEmails = array_map('strtolower', $rep['assignedUserEmails'] ?? []);
        $isAssignedToMe = in_array($userEmail, $assignedEmails, true);
        $deadline = $rep['deadline'] ?? '';
      ?>
      <div 
        class="report-card" 
        data-title="<?= strtolower(htmlspecialchars($rep['title'] ?? '')) ?>" 
        data-table="<?= strtolower(htmlspecialchars($rep['tableName'] ?? '')) ?>" 
        data-locked="<?= $isLocked ? '1' : '0' ?>" 
        data-mine="<?= $isAssignedToMe ? '1' : '0' ?>" 
        style="background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-lg); padding: 22px; display: flex; flex-direction: column; justify-content: space-between; transition: var(--transition); box-shadow: var(--shadow-sm);"
      >
        <div>
          <!-- Header do Card -->
          <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 12px;">
            <div style="display: flex; align-items: center; gap: 10px;">
              <div style="width: 40px; height: 40px; border-radius: var(--radius-md); background: rgba(99, 102, 241, 0.12); border: 1px solid rgba(99, 102, 241, 0.25); display: flex; align-items: center; justify-content: center; color: #818cf8; flex-shrink: 0;">
                <?= icon('file-spreadsheet', 20) ?>
              </div>
              <div>
                <h3 style="font-size: 1.05rem; font-weight: 700; line-height: 1.25; margin-bottom: 3px;">
                  <a href="<?= htmlspecialchars($baseUrl) ?>/index.php?report=<?= urlencode($rep['id']) ?>" style="color: #fff; text-decoration: none;">
                    <?= htmlspecialchars($rep['title']) ?>
                  </a>
                </h3>
                <div style="font-family: var(--font-mono); font-size: 0.72rem; color: var(--text-dim);">
                  <?= htmlspecialchars($rep['tableName']) ?>
                </div>
              </div>
            </div>

            <!-- Badge de Status -->
            <?php if ($isLocked): ?>
              <span class="badge badge-danger" title="Edição bloqueada">
                <?= icon('lock', 12) ?> Bloqueado
              </span>
            <?php else: ?>
              <span class="badge badge-success" title="Liberado para preenchimento">
                <?= icon('unlock', 12) ?> Liberado
              </span>
            <?php endif; ?>
          </div>

          <?php if (!empty($rep['description'])): ?>
            <p style="font-size: 0.825rem; color: var(--text-muted); margin-bottom: 14px; line-height: 1.4; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">
              <?= htmlspecialchars($rep['description']) ?>
            </p>
          <?php endif; ?>

          <!-- Metadados / Detalhes -->
          <div style="display: flex; align-items: center; gap: 14px; margin-bottom: 16px; font-size: 0.78rem; color: var(--text-dim); flex-wrap: wrap;">
            <span style="display: flex; align-items: center; gap: 5px;">
              <?= icon('file-text', 14) ?>
              <strong><?= (int)($rep['totalRows'] ?? 0) ?></strong> linhas
            </span>
            <span style="display: flex; align-items: center; gap: 5px;">
              <?= icon('columns', 14) ?>
              <strong><?= (int)($rep['totalCols'] ?? 0) ?></strong> colunas
            </span>
            <?php if ($deadline): ?>
              <span style="display: flex; align-items: center; gap: 5px; color: #fbbf24;">
                <?= icon('calendar', 14) ?>
                Prazo: <?= date('d/m/Y', strtotime($deadline)) ?>
              </span>
            <?php endif; ?>
          </div>

          <!-- Usuários Atribuídos -->
          <div style="margin-bottom: 18px; padding-top: 12px; border-top: 1px solid var(--border-subtle); display: flex; align-items: center; justify-content: space-between;">
            <div style="font-size: 0.75rem; color: var(--text-muted); display: flex; align-items: center; gap: 6px;">
              <?= icon('users', 14) ?>
              <span><?= count($rep['assignedUserEmails'] ?? []) ?> usuário(s) com acesso</span>
            </div>
            <?php if ($canAssign): ?>
              <button 
                type="button" 
                class="btn btn-icon" 
                style="padding: 4px 8px; font-size: 0.72rem; color: #a5b4fc;"
                onclick="openAssignModal(<?= htmlspecialchars(json_encode($rep['id'])) ?>, <?= htmlspecialchars(json_encode($rep['title'])) ?>, <?= htmlspecialchars(json_encode($rep['assignedUserEmails'] ?? [])) ?>)"
                title="Atribuir Usuários"
              >
                Gerenciar Acesso
              </button>
            <?php endif; ?>
          </div>
        </div>

        <!-- Ações do Card -->
        <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-top: auto; padding-top: 14px; border-top: 1px solid var(--border-subtle);">
          <a href="<?= htmlspecialchars($baseUrl) ?>/index.php?report=<?= urlencode($rep['id']) ?>" class="btn btn-primary" style="flex: 1; justify-content: center; font-size: 0.85rem; padding: 8px 14px;">
            <?= icon('eye', 16) ?>
            <span>Abrir Planilha</span>
          </a>

          <?php if ($canLock): ?>
            <button 
              type="button" 
              class="btn btn-secondary btn-icon" 
              onclick="toggleReportLock('<?= htmlspecialchars($rep['id']) ?>', <?= $isLocked ? 'true' : 'false' ?>)" 
              title="<?= $isLocked ? 'Desbloquear edição da planilha' : 'Bloquear edição da planilha' ?>"
              style="<?= $isLocked ? 'color: #34d399;' : 'color: #f87171;' ?>"
            >
              <?= icon($isLocked ? 'unlock' : 'lock', 16) ?>
            </button>
          <?php endif; ?>

          <?php if ($canDelete): ?>
            <button 
              type="button" 
              class="btn btn-secondary btn-icon" 
              onclick="deleteReport('<?= htmlspecialchars($rep['id']) ?>', '<?= htmlspecialchars(addslashes($rep['title'])) ?>')" 
              title="Excluir Relatório"
              style="color: #ef4444;"
            >
              <?= icon('trash-2', 16) ?>
            </button>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<!-- Inclusão dos Modais do Dashboard -->
<?php if ($canCreate): require_once __DIR__ . '/new_report_modal.php'; endif; ?>
<?php if ($canAssign): require_once __DIR__ . '/assign_modal.php'; endif; ?>
