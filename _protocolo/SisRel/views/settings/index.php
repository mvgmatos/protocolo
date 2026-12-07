<?php
declare(strict_types=1);

namespace SisRel;

require_once __DIR__ . '/../layout/icons.php';

$settings = $storage->getSettings();
?>

<div style="max-width: 680px; margin: 0 auto; display: flex; flex-direction: column; gap: 20px;">
  <div style="background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-lg); padding: 22px 28px; box-shadow: var(--shadow-md);">
    <h1 style="font-size: 1.45rem; font-weight: 800; letter-spacing: -0.02em; margin-bottom: 4px; display: flex; align-items: center; gap: 10px;">
      <?= icon('settings', 22, '', 'color: #06b6d4;') ?>
      <span>Configurações do Sistema</span>
    </h1>
    <p style="font-size: 0.85rem; color: var(--text-muted);">
      Personalização geral de parâmetros e identidade do SisRel.
    </p>
  </div>

  <div style="background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-lg); padding: 24px 28px; box-shadow: var(--shadow-sm);">
    <form method="POST" action="<?= htmlspecialchars($baseUrl) ?>/?action=save_settings">
      <div class="form-group">
        <label class="form-label" for="settingAppName">Nome da Aplicação</label>
        <input type="text" id="settingAppName" name="appName" class="form-input" value="<?= htmlspecialchars($settings['appName'] ?? 'SisRel') ?>" required />
      </div>

      <div class="form-group">
        <label class="form-label" for="settingAppSubtitle">Subtítulo / Descrição</label>
        <input type="text" id="settingAppSubtitle" name="appSubtitle" class="form-input" value="<?= htmlspecialchars($settings['appSubtitle'] ?? 'Sistema Integrado de Análise e Gestão de Relatórios & Planilhas') ?>" required />
      </div>

      <div class="form-group">
        <label class="form-label" for="settingAdminEmail">E-mail do Administrador Geral</label>
        <input type="email" id="settingAdminEmail" class="form-input" value="<?= htmlspecialchars(Storage::GENERAL_ADMIN_EMAIL) ?>" disabled style="opacity: 0.7; cursor: not-allowed;" />
        <span style="font-size: 0.72rem; color: var(--text-dim); margin-top: 4px;">
          O Administrador Geral possui privilégio irrestrito e imutável no sistema.
        </span>
      </div>

      <div style="display: flex; justify-content: flex-end; margin-top: 24px; padding-top: 18px; border-top: 1px solid var(--border-subtle);">
        <button type="submit" class="btn btn-primary" style="padding: 10px 20px;">
          <?= icon('check', 16) ?>
          <span>Salvar Parâmetros</span>
        </button>
      </div>
    </form>
  </div>
</div>
