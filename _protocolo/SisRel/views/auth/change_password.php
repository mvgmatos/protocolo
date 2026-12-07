<?php
declare(strict_types=1);

namespace SisRel;

require_once __DIR__ . '/../layout/icons.php';

$user = Auth::user();
$errorMessage = $changeError ?? null;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Definição Obrigatória de Nova Senha - SisRel</title>
  
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />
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
        radial-gradient(at 0% 0%, rgba(245, 158, 11, 0.12) 0px, transparent 50%),
        radial-gradient(at 100% 100%, rgba(99, 102, 241, 0.12) 0px, transparent 50%);
      padding: 20px;
    }
    .change-container {
      width: 100%;
      max-width: 460px;
      background: rgba(18, 24, 38, 0.9);
      backdrop-filter: blur(16px);
      border: 1px solid rgba(245, 158, 11, 0.3);
      border-radius: var(--radius-lg);
      box-shadow: 0 20px 40px -15px rgba(0, 0, 0, 0.7);
      padding: 36px 32px;
      animation: scaleUp 0.3s cubic-bezier(0.16, 1, 0.3, 1);
    }
  </style>
</head>
<body>
  <div class="change-container">
    <div style="text-align: center; margin-bottom: 24px;">
      <div style="width: 56px; height: 56px; border-radius: 16px; background: linear-gradient(135deg, #f59e0b, #d97706); display: flex; align-items: center; justify-content: center; color: #fff; margin: 0 auto 16px; box-shadow: 0 8px 24px rgba(245, 158, 11, 0.35);">
        <?= icon('key', 28) ?>
      </div>
      <h1 style="font-size: 1.45rem; font-weight: 800; letter-spacing: -0.02em; margin-bottom: 6px;">
        Primeiro Acesso ao Sistema
      </h1>
      <p style="font-size: 0.85rem; color: var(--text-muted);">
        Olá, <strong><?= htmlspecialchars($user['name'] ?? 'Usuário') ?></strong>. Para sua segurança, defina sua nova senha pessoal antes de acessar as planilhas.
      </p>
    </div>

    <?php if ($errorMessage): ?>
      <div style="background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.3); border-radius: var(--radius-md); padding: 12px 14px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; color: #fca5a5; font-size: 0.85rem;">
        <?= icon('alert-circle', 18, '', 'flex-shrink: 0;') ?>
        <div><?= htmlspecialchars($errorMessage) ?></div>
      </div>
    <?php endif; ?>

    <form method="POST" action="<?= htmlspecialchars($baseUrl) ?>/?action=change_password">
      <div class="form-group">
        <label class="form-label" for="current_password">Senha Atual (Padrão Inicial)</label>
        <input 
          type="password" 
          id="current_password" 
          name="current_password" 
          class="form-input" 
          required 
          value="123456" 
        />
      </div>

      <div class="form-group">
        <label class="form-label" for="new_password">Nova Senha Pessoal</label>
        <input 
          type="password" 
          id="new_password" 
          name="new_password" 
          class="form-input" 
          placeholder="Mínimo 6 caracteres" 
          minlength="6" 
          required 
          autofocus 
        />
        <span style="font-size: 0.72rem; color: var(--text-dim); margin-top: 4px;">
          Deve ser diferente de 123456 e conter pelo menos 6 dígitos.
        </span>
      </div>

      <div class="form-group">
        <label class="form-label" for="confirm_password">Confirmar Nova Senha</label>
        <input 
          type="password" 
          id="confirm_password" 
          name="confirm_password" 
          class="form-input" 
          placeholder="Repita a nova senha" 
          minlength="6" 
          required 
        />
      </div>

      <button type="submit" class="btn btn-primary" style="width: 100%; padding: 12px; font-size: 0.95rem; margin-top: 10px; background: linear-gradient(135deg, #f59e0b, #d97706);">
        Salvar Senha e Acessar Relatórios
      </button>

      <div style="text-align: center; margin-top: 16px;">
        <a href="<?= htmlspecialchars($baseUrl) ?>/?action=logout" style="font-size: 0.8rem; color: var(--text-dim);">
          Cancelar e Sair
        </a>
      </div>
    </form>
  </div>
</body>
</html>
