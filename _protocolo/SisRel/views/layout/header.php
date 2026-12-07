<?php
declare(strict_types=1);

namespace SisRel;

require_once __DIR__ . '/icons.php';

$user = Auth::user();
$settings = $storage->getSettings();
$currentTab = $_GET['tab'] ?? 'reports';
$activeReportId = $_GET['report'] ?? null;

// Busca informações do perfil do usuário para exibir badge e cor
$profiles = $storage->getProfiles();
$userProfile = null;
foreach ($profiles['profiles'] as $p) {
    if ($p['id'] === ($user['profileId'] ?? '')) {
        $userProfile = $p;
        break;
    }
}
$profileColor = $userProfile['color'] ?? '#6366f1';
$profileName = $userProfile['name'] ?? ($user['role'] ?? 'Usuário');

$canManageUsers = !empty($user['isGeneralAdmin']) || ($user['role'] ?? '') === 'Administrador' || Auth::hasPermission('manageUsers', $storage);
$canManageReports = Auth::hasPermission('createReports', $storage);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= htmlspecialchars($settings['appName'] ?? 'SisRel') ?> - Gestão e Análise de Relatórios</title>
  <meta name="description" content="<?= htmlspecialchars($settings['appSubtitle'] ?? 'Sistema Integrado de Análise e Gestão de Relatórios & Planilhas') ?>" />

  <!-- Fontes do Google -->
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet" />

  <!-- Estilos e Design System Nativos em CSS Puro -->
  <link rel="stylesheet" href="<?= htmlspecialchars($baseUrl) ?>/assets/css/app.css?v=<?= file_exists(__DIR__ . '/../../assets/css/app.css') ? filemtime(__DIR__ . '/../../assets/css/app.css') : time() ?>" />

  <!-- Variáveis globais para JS -->
  <script>
    window.__SISREL_BASE_URL__ = <?= json_encode($baseUrl) ?>;
    window.__SISREL_API_BASE__ = <?= json_encode($apiBaseUrl) ?>;
    window.__CURRENT_USER__ = <?= json_encode($user) ?>;
    window.__IS_ADMIN__ = <?= json_encode(Auth::isAdmin()) ?>;
    window.__CURRENT_TAB__ = <?= json_encode($currentTab) ?>;

    // Garante que a barra do navegador sempre exiba index.php na subpasta atual (Padrão SISAP)
    (function() {
      if (window.history && window.history.replaceState) {
        var targetUrl = <?= json_encode(($baseUrl ? ($baseUrl . '/') : '') . 'index.php') ?>;
        if (window.location.search || !window.location.pathname.endsWith('/index.php')) {
          window.history.replaceState({}, document.title, targetUrl);
        }
      }
    })();
    window.addEventListener('pageshow', function(e) {
      if (e.persisted) {
        window.location.reload();
      }
    });
  </script>
</head>
<body class="<?= (!empty($activeReportId) || isset($reportData)) ? 'is-report-viewer' : '' ?>">
  <div class="app-container">
    <!-- Header Principal -->
    <header class="app-header">
      <div class="app-header-inner">
        <!-- Logo e Título -->
        <div style="display: flex; align-items: center; gap: 20px;">
          <a href="<?= htmlspecialchars($baseUrl) ?>/index.php?tab=reports" class="brand-group" style="text-decoration: none;">
            <div class="brand-icon">
              <?= icon('file-spreadsheet', 22) ?>
            </div>
            <div>
              <div class="brand-title"><?= htmlspecialchars($settings['appName'] ?? 'SisRel') ?></div>
              <div class="brand-subtitle"><?= htmlspecialchars($settings['appSubtitle'] ?? 'Análise de Relatórios') ?></div>
            </div>
          </a>

          <?php if ($activeReportId && isset($reportData)): ?>
            <div class="header-breadcrumb" style="display: flex; align-items: center; gap: 8px; font-size: 0.85rem; color: var(--text-muted);">
              <span>/</span>
              <a href="<?= htmlspecialchars($baseUrl) ?>/index.php?tab=reports" style="color: var(--text-muted); text-decoration: none; display: flex; align-items: center; gap: 4px;">
                <?= icon('arrow-left', 14) ?> <span>Relatórios</span>
              </a>
              <span>/</span>
              <span style="color: var(--text-main); font-weight: 600; max-width: 280px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                <?= htmlspecialchars($reportData['title'] ?? $activeReportId) ?>
              </span>
            </div>
          <?php endif; ?>
        </div>

        <!-- Navegação Principal -->
        <nav class="header-nav" style="display: flex; align-items: center; gap: 8px;">
          <a href="../index.php?view=home" class="btn btn-secondary" style="background: rgba(255, 255, 255, 0.06); border-color: rgba(255, 255, 255, 0.15); color: #cbd5e1; text-decoration: none; display: flex; align-items: center; gap: 6px;" title="Retornar à página inicial do SISAP">
            <?= icon('arrow-left', 14) ?>
            <span>Portal SISAP</span>
          </a>

          <a href="<?= htmlspecialchars($baseUrl) ?>/index.php?tab=reports" class="btn <?= ($currentTab === 'reports' && !$activeReportId) ? 'btn-secondary' : 'btn-icon' ?>" style="<?= ($currentTab === 'reports' && !$activeReportId) ? 'background: rgba(99, 102, 241, 0.15); border-color: rgba(99, 102, 241, 0.3); color: #fff;' : '' ?>">
            <?= icon('file-spreadsheet', 16) ?>
            <span>Relatórios</span>
          </a>

          <?php if ($canManageUsers): ?>
            <a href="<?= htmlspecialchars($baseUrl) ?>/index.php?tab=users" class="btn <?= ($currentTab === 'users') ? 'btn-secondary' : 'btn-icon' ?>" style="<?= ($currentTab === 'users') ? 'background: rgba(99, 102, 241, 0.15); border-color: rgba(99, 102, 241, 0.3); color: #fff;' : '' ?>">
              <?= icon('users', 16) ?>
              <span>Usuários</span>
            </a>

            <a href="<?= htmlspecialchars($baseUrl) ?>/index.php?tab=profiles" class="btn <?= ($currentTab === 'profiles') ? 'btn-secondary' : 'btn-icon' ?>" style="<?= ($currentTab === 'profiles') ? 'background: rgba(99, 102, 241, 0.15); border-color: rgba(99, 102, 241, 0.3); color: #fff;' : '' ?>">
              <?= icon('shield', 16) ?>
              <span>Perfis</span>
            </a>
          <?php endif; ?>

          <?php if (!empty($user['isGeneralAdmin'])): ?>
            <a href="<?= htmlspecialchars($baseUrl) ?>/index.php?tab=settings" class="btn <?= ($currentTab === 'settings') ? 'btn-secondary' : 'btn-icon' ?>" style="<?= ($currentTab === 'settings') ? 'background: rgba(99, 102, 241, 0.15); border-color: rgba(99, 102, 241, 0.3); color: #fff;' : '' ?>">
              <?= icon('settings', 16) ?>
              <span>Configurações</span>
            </a>
          <?php endif; ?>
        </nav>

        <!-- Informações do Usuário e Logout -->
        <div style="display: flex; align-items: center; gap: 14px;">
          <div style="display: flex; align-items: center; gap: 10px; background: rgba(255, 255, 255, 0.04); border: 1px solid var(--border-subtle); padding: 5px 12px; border-radius: var(--radius-full);">
            <div style="width: 30px; height: 30px; border-radius: 50%; background: <?= htmlspecialchars($profileColor) ?>; display: flex; align-items: center; justify-content: center; color: #fff; font-weight: 700; font-size: 0.8rem; overflow: hidden;">
              <?php if (!empty($user['avatar'])): ?>
                <img src="<?= htmlspecialchars($user['avatar']) ?>" alt="Avatar" style="width: 100%; height: 100%; object-fit: cover;" onerror="this.style.display='none'" />
              <?php else: ?>
                <?= strtoupper(substr($user['name'] ?? 'U', 0, 1)) ?>
              <?php endif; ?>
            </div>
            <div class="header-user-details" style="display: flex; flex-direction: column; text-align: left;">
              <span style="font-size: 0.82rem; font-weight: 700; color: var(--text-main); line-height: 1.1;">
                <?= htmlspecialchars($user['name'] ?? 'Usuário') ?>
              </span>
              <span style="font-size: 0.7rem; color: <?= htmlspecialchars($profileColor) ?>; font-weight: 600;">
                <?= htmlspecialchars($profileName) ?>
              </span>
            </div>
          </div>

          <a href="<?= htmlspecialchars($baseUrl) ?>/index.php?action=logout" class="btn btn-icon" title="Encerrar Sessão" style="color: #ef4444;" onclick="event.preventDefault(); showAppConfirm('Deseja realmente sair do sistema SisRel?', 'Encerrar Sessão', 'warning', 'Sim, Sair', 'Cancelar').then(ok => { if (ok) window.location.href = this.href; });">
            <?= icon('log-out', 18) ?>
          </a>
        </div>
      </div>
    </header>

    <!-- Conteúdo Principal -->
    <main class="main-content">
