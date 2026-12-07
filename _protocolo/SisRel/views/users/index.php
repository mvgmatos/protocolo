<?php
declare(strict_types=1);

namespace SisRel;

require_once __DIR__ . '/../layout/icons.php';

$usersList = $storage->getUsers()['users'] ?? [];
$profilesList = $storage->getProfiles()['profiles'] ?? [];
$currentUser = Auth::user();

// Mapeia perfis por ID
$profilesMap = [];
foreach ($profilesList as $p) {
    $profilesMap[$p['id']] = $p;
}
?>

<div style="display: flex; flex-direction: column; gap: 20px;">
  <!-- Banner Informativo de Gestão de Usuários Centralizada -->
  <div style="background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-lg); padding: 22px 28px; display: flex; align-items: center; justify-content: space-between; box-shadow: var(--shadow-md); flex-wrap: wrap; gap: 16px;">
    <div>
      <h1 style="font-size: 1.45rem; font-weight: 800; letter-spacing: -0.02em; margin-bottom: 4px; display: flex; align-items: center; gap: 10px;">
        <?= icon('users', 22, '', 'color: #6366f1;') ?>
        <span>Usuários do Sistema (Integrado ao SISAP)</span>
      </h1>
      <p style="font-size: 0.85rem; color: var(--text-muted);">
        A criação, alteração e controle de contas são centralizados no <strong>Painel do SISAP</strong>. No SisRel é realizada a <strong>atribuição e divisão de relatórios</strong>.
      </p>
    </div>

    <!-- Botão de Acesso Direto ao Painel Admin do SISAP -->
    <a href="../index.php?view=admin" class="btn btn-primary" style="display: flex; align-items: center; gap: 8px; text-decoration: none;" title="Abrir Painel Oficial de Gestão de Usuários do SISAP">
      <?= icon('settings', 16) ?>
      <span>Gerenciar Usuários no SISAP</span>
    </a>
  </div>

  <!-- Barra de Filtros: Busca Automática por Nome/Email/MASP e Filtro por Perfil -->
  <div style="background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-lg); padding: 16px 20px; display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap;">
    <div style="display: flex; align-items: center; gap: 14px; flex: 1; max-width: 680px; flex-wrap: wrap;">
      
      <!-- Campo de Busca com Filtro Automático ao Digitar -->
      <div style="position: relative; flex: 1; min-width: 260px;">
        <span style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-dim); pointer-events: none; display: flex; align-items: center;">
          <?= icon('search', 16) ?>
        </span>
        <input 
          type="text" 
          id="sisrelUserSearch" 
          placeholder="Pesquisar por nome, e-mail ou MASP..." 
          class="form-input" 
          style="padding-left: 38px; height: 38px; font-size: 0.82rem; width: 100%;"
          oninput="filterSisrelUsers()"
        />
      </div>

      <!-- Filtro por Perfil -->
      <div style="position: relative; width: 220px;">
        <span style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-dim); pointer-events: none; display: flex; align-items: center;">
          <?= icon('filter', 14) ?>
        </span>
        <select 
          id="sisrelUserRoleFilter" 
          class="form-select" 
          style="padding-left: 34px; height: 38px; font-size: 0.82rem; width: 100%; cursor: pointer;"
          onchange="filterSisrelUsers()"
        >
          <option value="all">Todos os Perfis</option>
          <option value="Administrador">Administrador</option>
          <option value="Taxador">Taxador</option>
          <option value="Apoio">Apoio</option>
          <option value="Inspetor">Inspetor</option>
          <option value="Diretor">Diretor</option>
          <option value="Escola">Escola</option>
        </select>
      </div>

    </div>

    <!-- Contador Dinâmico de Usuários -->
    <div>
      <span id="userCountBadge" class="badge badge-neutral" style="font-size: 0.78rem; font-weight: 700; color: #a5b4fc; background: rgba(99, 102, 241, 0.15); border: 1px solid rgba(99, 102, 241, 0.3); padding: 6px 14px; border-radius: var(--radius-full);">
        Total: <?= count($usersList) ?> usuários
      </span>
    </div>
  </div>

  <!-- Tabela de Usuários com Linhas Filtráveis -->
  <div style="background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-lg); overflow: hidden; box-shadow: var(--shadow-sm);">
    <div style="overflow-x: auto; max-height: calc(100vh - 340px); overflow-y: auto;">
      <table style="width: 100%; border-collapse: collapse; font-size: 0.85rem; text-align: left;">
        <thead style="background: var(--bg-table-header); border-bottom: 1px solid var(--border-subtle); position: sticky; top: 0; z-index: 5;">
          <tr>
            <th style="padding: 12px 18px; font-weight: 700; color: var(--text-muted);">Usuário / Servidor</th>
            <th style="padding: 12px 18px; font-weight: 700; color: var(--text-muted); width: 130px;">MASP</th>
            <th style="padding: 12px 18px; font-weight: 700; color: var(--text-muted);">E-mail Institucional</th>
            <th style="padding: 12px 18px; font-weight: 700; color: var(--text-muted); width: 150px;">Perfil de Acesso</th>
            <th style="padding: 12px 18px; font-weight: 700; color: var(--text-muted); width: 110px;">Status</th>
            <th style="padding: 12px 18px; font-weight: 700; color: var(--text-muted); text-align: right; width: 180px;">Atribuição SisRel</th>
          </tr>
        </thead>
        <tbody id="sisrelUsersTableBody">
          <?php foreach ($usersList as $u): ?>
            <?php
              $profileKey = $u['profileId'] ?? ($u['role'] ?? 'Escola');
              $prof = $profilesMap[$profileKey] ?? null;
              $pColor = $prof['color'] ?? '#6366f1';
              $pName = $prof['name'] ?? $profileKey;
              $isGeneralAdmin = !empty($u['isGeneralAdmin']);
              $masp = $u['masp'] ?? '';
            ?>
            <tr 
              class="sisrel-user-row"
              data-name="<?= htmlspecialchars(strtolower($u['name'] ?? '')) ?>"
              data-email="<?= htmlspecialchars(strtolower($u['email'] ?? '')) ?>"
              data-masp="<?= htmlspecialchars(strtolower($masp)) ?>"
              data-profile="<?= htmlspecialchars(strtolower($profileKey)) ?>"
              style="border-bottom: 1px solid var(--border-subtle); transition: background 0.15s ease;"
            >
              <!-- Nome / Avatar -->
              <td style="padding: 12px 18px;">
                <div style="display: flex; align-items: center; gap: 10px;">
                  <div style="width: 32px; height: 32px; border-radius: 50%; background: <?= htmlspecialchars($pColor) ?>; display: flex; align-items: center; justify-content: center; color: #fff; font-weight: 700; font-size: 0.78rem; shrink-0;">
                    <?= strtoupper(substr($u['name'] ?? 'U', 0, 1)) ?>
                  </div>
                  <div>
                    <strong style="color: #fff; display: block; line-height: 1.2;"><?= htmlspecialchars($u['name']) ?></strong>
                    <?php if ($isGeneralAdmin): ?>
                      <span style="font-size: 0.7rem; color: #818cf8; font-weight: 600;">Administrador Geral</span>
                    <?php endif; ?>
                  </div>
                </div>
              </td>

              <!-- MASP -->
              <td style="padding: 12px 18px; font-family: var(--font-mono); font-size: 0.8rem; color: var(--text-main);">
                <?= htmlspecialchars($masp ?: '-') ?>
              </td>

              <!-- E-mail -->
              <td style="padding: 12px 18px; color: var(--text-muted); font-family: var(--font-mono); font-size: 0.8rem;">
                <?= htmlspecialchars($u['email']) ?>
              </td>

              <!-- Perfil -->
              <td style="padding: 12px 18px;">
                <span class="badge" style="background: <?= htmlspecialchars($pColor) ?>22; color: <?= htmlspecialchars($pColor) ?>; border-color: <?= htmlspecialchars($pColor) ?>55; font-weight: 700;">
                  <?= htmlspecialchars($pName) ?>
                </span>
              </td>

              <!-- Status -->
              <td style="padding: 12px 18px;">
                <?php if (($u['status'] ?? 'active') === 'active'): ?>
                  <span class="badge badge-success">Ativo</span>
                <?php else: ?>
                  <span class="badge badge-danger">Inativo</span>
                <?php endif; ?>
              </td>

              <!-- Atribuição no SisRel -->
              <td style="padding: 12px 18px; text-align: right;">
                <span class="badge badge-neutral" style="font-size: 0.7rem; color: #94a3b8;">
                  Habilitado para Relatórios
                </span>
              </td>
            </tr>
          <?php endforeach; ?>

          <!-- Linha para quando nenhum usuário corresponder ao filtro -->
          <tr id="noUsersFoundRow" style="display: none;">
            <td colspan="6" style="padding: 40px 20px; text-align: center; color: var(--text-dim);">
              <div style="display: flex; flex-direction: column; align-items: center; gap: 8px;">
                <?= icon('search', 28, '', 'color: var(--text-dim);') ?>
                <strong style="font-size: 0.95rem; color: #fff;">Nenhum usuário encontrado</strong>
                <span style="font-size: 0.8rem;">Tente ajustar o termo de pesquisa ou o filtro de perfil.</span>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Script de Filtro Instantâneo em Tempo Real -->
<script>
  function filterSisrelUsers() {
    const searchInput = document.getElementById('sisrelUserSearch');
    const roleSelect = document.getElementById('sisrelUserRoleFilter');
    const countBadge = document.getElementById('userCountBadge');
    const noResultsRow = document.getElementById('noUsersFoundRow');

    const term = (searchInput ? searchInput.value : '').toLowerCase().trim();
    const selectedProfile = (roleSelect ? roleSelect.value : 'all').toLowerCase().trim();

    const rows = document.querySelectorAll('.sisrel-user-row');
    let visibleCount = 0;

    rows.forEach(function(row) {
      const name = row.getAttribute('data-name') || '';
      const email = row.getAttribute('data-email') || '';
      const masp = row.getAttribute('data-masp') || '';
      const profile = row.getAttribute('data-profile') || '';

      const matchesSearch = !term || name.includes(term) || email.includes(term) || masp.includes(term);
      const matchesProfile = (selectedProfile === 'all') || (profile === selectedProfile);

      if (matchesSearch && matchesProfile) {
        row.style.display = '';
        visibleCount++;
      } else {
        row.style.display = 'none';
      }
    });

    if (countBadge) {
      countBadge.textContent = visibleCount + ' usuário(s) encontrado(s)';
    }

    if (noResultsRow) {
      noResultsRow.style.display = (visibleCount === 0) ? '' : 'none';
    }
  }
</script>
