<?php
declare(strict_types=1);

namespace SisRel;

require_once __DIR__ . '/../layout/icons.php';

$settings = $storage->getSettings();
$usersList = $storage->getTaxadores();
$errorMessage = $loginError ?? null;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= htmlspecialchars($settings['appName'] ?? 'SisRel') ?> - Acesso ao Sistema</title>
  
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="<?= htmlspecialchars($baseUrl) ?>/assets/css/app.css" />

  <script>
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

  <style>
    body {
      display: flex;
      align-items: center;
      justify-content: center;
      min-height: 100vh;
      background: #0b0f19;
      background-image: 
        radial-gradient(at 0% 0%, rgba(99, 102, 241, 0.15) 0px, transparent 50%),
        radial-gradient(at 100% 100%, rgba(6, 182, 212, 0.12) 0px, transparent 50%);
      padding: 20px;
    }
    .login-container {
      width: 100%;
      max-width: 440px;
      background: rgba(18, 24, 38, 0.85);
      backdrop-filter: blur(16px);
      border: 1px solid rgba(255, 255, 255, 0.1);
      border-radius: var(--radius-lg);
      box-shadow: 0 20px 40px -15px rgba(0, 0, 0, 0.6);
      padding: 36px 32px;
      animation: scaleUp 0.3s cubic-bezier(0.16, 1, 0.3, 1);
    }
  </style>
</head>
<body>
  <div class="login-container">
    <!-- Cabeçalho do Login -->
    <div style="text-align: center; margin-bottom: 28px;">
      <div style="width: 58px; height: 58px; border-radius: 16px; background: var(--gradient-brand); display: flex; align-items: center; justify-content: center; color: #fff; margin: 0 auto 16px; box-shadow: 0 8px 24px rgba(99, 102, 241, 0.4);">
        <?= icon('file-spreadsheet', 30) ?>
      </div>
      <h1 style="font-size: 1.6rem; font-weight: 800; letter-spacing: -0.02em; margin-bottom: 6px;">
        <?= htmlspecialchars($settings['appName'] ?? 'SisRel') ?>
      </h1>
      <p style="font-size: 0.85rem; color: var(--text-muted);">
        <?= htmlspecialchars($settings['appSubtitle'] ?? 'Sistema Integrado de Análise e Gestão de Relatórios') ?>
      </p>
    </div>

    <?php if ($errorMessage): ?>
      <div style="background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.3); border-radius: var(--radius-md); padding: 12px 14px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; color: #fca5a5; font-size: 0.85rem;">
        <?= icon('alert-circle', 18, '', 'flex-shrink: 0;') ?>
        <div><?= htmlspecialchars($errorMessage) ?></div>
      </div>
    <?php endif; ?>

    <!-- Formulário de Login -->
    <form method="POST" action="<?= htmlspecialchars($baseUrl) ?>/?action=login">
      <div class="form-group">
        <label class="form-label" for="login_email">E-mail de Acesso</label>
        <div style="position: relative;">
          <input 
            type="email" 
            id="login_email" 
            name="email" 
            class="form-input" 
            placeholder="seu.email@exemplo.com" 
            required 
            value="<?= htmlspecialchars($_POST['email'] ?? Storage::GENERAL_ADMIN_EMAIL) ?>" 
            autofocus 
          />
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="login_password">Senha</label>
        <input 
          type="password" 
          id="login_password" 
          name="password" 
          class="form-input" 
          placeholder="••••••" 
          required 
          value="123456" 
        />
        <span style="font-size: 0.72rem; color: var(--text-dim); margin-top: 4px;">
          Senha padrão inicial: <strong style="color: #a5b4fc;">123456</strong>
        </span>
      </div>

      <button type="submit" class="btn btn-primary" style="width: 100%; padding: 12px; font-size: 0.95rem; margin-top: 8px;">
        Entrar no Sistema
      </button>

      <div style="text-align: center; margin-top: 14px;">
        <a href="../index.php?view=home" style="color: var(--text-dim); font-size: 0.8rem; text-decoration: none; display: inline-flex; align-items: center; gap: 6px;">
          <?= icon('arrow-left', 14) ?> <span>Voltar ao Portal SISAP</span>
        </a>
      </div>
    </form>

    <!-- Preenchimento Rápido com 1 Clique para Teste / Desenvolvimento -->
    <?php if (!empty($usersList)): ?>
      <div style="margin-top: 28px; padding-top: 20px; border-top: 1px solid var(--border-subtle);">
        <div style="font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.05em; color: var(--text-dim); font-weight: 700; margin-bottom: 12px; display: flex; align-items: center; gap: 6px;">
          <?= icon('user', 14) ?> Preenchimento Rápido (Contas Registradas):
        </div>
        <div style="display: flex; flex-direction: column; gap: 8px; max-height: 180px; overflow-y: auto; padding-right: 4px;">
          <?php foreach ($usersList as $u): ?>
            <button 
              type="button" 
              class="btn btn-secondary" 
              style="justify-content: flex-start; padding: 8px 12px; font-size: 0.8rem; width: 100%;"
              onclick="fillAccount('<?= htmlspecialchars($u['email']) ?>')"
            >
              <div style="width: 8px; height: 8px; border-radius: 50%; background: <?= !empty($u['isGeneralAdmin']) ? '#6366f1' : '#10b981' ?>;"></div>
              <div style="text-align: left; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                <strong><?= htmlspecialchars($u['name']) ?></strong> 
                <span style="color: var(--text-dim); font-size: 0.72rem;">(<?= htmlspecialchars($u['email']) ?>)</span>
              </div>
            </button>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <script>
    function fillAccount(email) {
      document.getElementById('login_email').value = email;
      document.getElementById('login_password').value = '123456';
      document.getElementById('login_password').focus();
    }
  </script>
</body>
</html>
