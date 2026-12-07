<?php
/**
 * SISAP - Guia de Ocorrência Digital & Módulo de Taxação
 * Ponto de Entrada Principal (PHP Nativo)
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/icons.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/audit.php';
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/constants.php';

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_lifetime', '0');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    @session_start();
}

// Prevenção estrita de cache para carregar dados sempre atualizados
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

$scriptDir = dirname($_SERVER['SCRIPT_NAME'] ?? '/');
$basePath = rtrim(str_replace('\\', '/', $scriptDir), '/');
$baseHref = $basePath ? ($basePath . '/') : '/';

$action = $_GET['action'] ?? '';
$loginError = '';
$pwdError = '';

/* ------------------------------------------------------------------------- */
/* Ação: Logout                                                              */
/* ------------------------------------------------------------------------- */
if ($action === 'logout') {
    $logoutUser = getAuthenticatedUser();
    $token = getBearerToken();
    if ($logoutUser) {
        logAudit('auth', 'LOGOUT', $logoutUser, ['summary' => 'Logout realizado pelo usuário']);
    }
    if ($token) {
        deleteSession($token);
    }
    setcookie('sisap_token', '', time() - 3600, '/');
    unset($_SESSION['sisap_token']);
    unset($_SESSION['sisap_active_route']);
    unset($_SESSION['sisap_user']);
    @session_destroy();
    header('Location: index.php?view=login');
    exit;
}

/* ------------------------------------------------------------------------- */
/* Ação: Login                                                               */
/* ------------------------------------------------------------------------- */
if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim((string)($_POST['login'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if (!$login || !$password) {
        $loginError = 'Por favor, informe o usuário e a senha.';
    } else {
        try {
            $user = findUserByLogin($login);
            if (!$user) {
                $loginError = 'Usuário não encontrado.';
            } elseif (isMaintenanceMode() && ($user['role'] ?? '') !== 'Administrador') {
                $mInfo = getMaintenanceInfo();
                $loginError = $mInfo['message'] !== ''
                    ? $mInfo['message']
                    : 'O sistema encontra-se em manutenção programada. No momento, apenas administradores têm acesso.';
            } elseif (!($user['isActive'] ?? true)) {
                $loginError = 'Acesso desativado. Este usuário está temporariamente suspenso ou inativo. Contate o administrador.';
            } else {
                $storedHash = getPasswordHash($user['email']);
                if (!$storedHash || !verifyPassword($password, $storedHash)) {
                    $loginError = 'Senha incorreta.';
                } else {
                    // Sucesso na autenticação
                    $token = createSession($user['id']);
                    setcookie('sisap_token', $token, 0, '/', '', false, true);
                    $_SESSION['sisap_token'] = $token;
                    $_SESSION['sisap_user'] = $user;
                    $_SESSION['sisap_show_pinned_notices'] = true;
                    logAudit('auth', 'LOGIN', $user, ['summary' => 'Login realizado no portal']);

                    if (!empty($user['mustChangePassword'])) {
                        header('Location: index.php?view=change_password');
                        exit;
                    }
                    header('Location: index.php?view=home');
                    exit;
                }
            }
        } catch (Throwable $e) {
            $loginError = 'Erro no banco de dados / servidor: ' . $e->getMessage();
        }
    }
}

/* ------------------------------------------------------------------------- */
/* Ação: Alteração Obrigatória de Senha                                      */
/* ------------------------------------------------------------------------- */
if ($action === 'change_password' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $currentUser = getAuthenticatedUser();
    if (!$currentUser) {
        header('Location: index.php?view=login');
        exit;
    }

    $newPassword = (string)($_POST['new_password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');

    if (strlen($newPassword) < 6) {
        $pwdError = 'A nova senha deve possuir no mínimo 6 caracteres.';
    } elseif ($newPassword !== $confirmPassword) {
        $pwdError = 'As senhas informadas não coincidem.';
    } elseif ($newPassword === '123456') {
        $pwdError = 'Por segurança, a nova senha não pode ser a senha padrão 123456.';
    } else {
        updateUserPassword($currentUser['email'], $newPassword, false);
        $_SESSION['sisap_show_pinned_notices'] = true;
        logAudit('auth', 'PASSWORD_CHANGE', $currentUser, ['entityId' => $currentUser['email'], 'summary' => 'Alteração de senha realizada']);
        header('Location: index.php?view=home');
        exit;
    }
}

// Verifica usuário autenticado
$currentUser = getAuthenticatedUser();
if ($currentUser && empty($_SESSION['sisap_user'])) {
    $_SESSION['sisap_user'] = $currentUser;
}

/* ------------------------------------------------------------------------- */
/* Roteamento Público de Verificação de Autenticidade                        */
/* (Bloqueado durante manutenção para usuários não-administradores)          */
/* ------------------------------------------------------------------------- */
if (isset($_GET['verify']) && (!isMaintenanceMode() || ($currentUser && ($currentUser['role'] ?? '') === 'Administrador'))) {
    ?>
    <!doctype html>
    <html lang="pt-BR">
      <head>
        <meta charset="UTF-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <base href="<?= htmlspecialchars($baseHref, ENT_QUOTES, 'UTF-8') ?>" />
        <title>Autenticidade de Documento - SISAP Digital</title>
        <link rel="stylesheet" href="assets/css/app.css?v=<?= filemtime(__DIR__ . '/assets/css/app.css') ?>" />
      </head>
      <body class="bg-gray-100 text-gray-900 antialiased selection:bg-blue-500 selection:text-white">
        <?php require_once __DIR__ . '/views/verify.php'; ?>
        <script src="assets/js/lucide.min.js"></script>
        <script>if (window.lucide) lucide.createIcons();</script>
      </body>
    </html>
    <?php
    exit;
}

/* ------------------------------------------------------------------------- */
/* Se não autenticado -> Exibe Tela de Manutenção ou Tela de Login           */
/* ------------------------------------------------------------------------- */
if (!$currentUser) {
    $maintenanceInfo = getMaintenanceInfo();
    $isInMaintenance = !empty($maintenanceInfo['enabled']);
    ?>
    <!doctype html>
    <html lang="pt-BR">
      <head>
        <meta charset="UTF-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <base href="<?= htmlspecialchars($baseHref, ENT_QUOTES, 'UTF-8') ?>" />
        <title><?= $isInMaintenance ? 'Sistema em Manutenção - SISAP Digital' : 'Login - SISAP Guia de Ocorrência Digital' ?></title>
        <link rel="stylesheet" href="assets/css/app.css?v=<?= filemtime(__DIR__ . '/assets/css/app.css') ?>" />
        <script>
          try {
            sessionStorage.removeItem('sisap_tab_session');
            sessionStorage.removeItem('sisap_token');
            localStorage.removeItem('sisap_token');
            localStorage.removeItem('sisap_auth_token');
            localStorage.removeItem('sisap_user');
          } catch(e) {}
          window.addEventListener('pageshow', function(e) {
            if (e.persisted) {
              window.location.reload();
            }
          });
          if (window.history && window.history.replaceState) {
            var targetUrl = <?= json_encode($baseHref . 'index.php') ?>;
            if (window.location.search || !window.location.pathname.endsWith('/index.php')) {
              window.history.replaceState({}, document.title, targetUrl);
            }
          }
        </script>
      </head>
      <body class="bg-gray-50 text-gray-900 antialiased selection:bg-blue-500 selection:text-white">
        <?php
        if ($isInMaintenance) {
            require_once __DIR__ . '/views/maintenance.php';
        } else {
            require_once __DIR__ . '/views/login.php';
        }
        ?>
        <script src="assets/js/lucide.min.js"></script>
        <script>if (window.lucide) lucide.createIcons();</script>
      </body>
    </html>
    <?php
    exit;
}

/* ------------------------------------------------------------------------- */
/* Bloqueio defensivo absoluto em Modo Manutenção                            */
/* ------------------------------------------------------------------------- */
if (isMaintenanceMode() && ($currentUser['role'] ?? '') !== 'Administrador') {
    unset($_SESSION['sisap_user'], $_SESSION['sisap_token'], $_SESSION['sisap_active_route'], $_SESSION['sisrel_user']);
    if (!headers_sent() && !empty($_COOKIE['sisap_token'])) {
        setcookie('sisap_token', '', time() - 3600, '/');
    }
    header('Location: index.php');
    exit;
}

/* ------------------------------------------------------------------------- */
/* Se deve alterar senha -> Exibe Tela de Alteração de Senha                 */
/* ------------------------------------------------------------------------- */
if (!empty($currentUser['mustChangePassword']) || ($_GET['view'] ?? '') === 'change_password') {
    ?>
    <!doctype html>
    <html lang="pt-BR">
      <head>
        <meta charset="UTF-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <base href="<?= htmlspecialchars($baseHref, ENT_QUOTES, 'UTF-8') ?>" />
        <title>Alteração de Senha - SISAP Digital</title>
        <link rel="stylesheet" href="assets/css/app.css?v=<?= filemtime(__DIR__ . '/assets/css/app.css') ?>" />
        <script>
          if (window.history && window.history.replaceState) {
            var targetUrl = <?= json_encode($baseHref . 'index.php') ?>;
            if (window.location.search || !window.location.pathname.endsWith('/index.php')) {
              window.history.replaceState({}, document.title, targetUrl);
            }
          }
        </script>
      </head>
      <body class="bg-gray-50 text-gray-900 antialiased selection:bg-blue-500 selection:text-white">
        <?php require_once __DIR__ . '/views/change_password.php'; ?>
        <script src="assets/js/lucide.min.js"></script>
        <script>if (window.lucide) lucide.createIcons();</script>
      </body>
    </html>
    <?php
    exit;
}

/* ------------------------------------------------------------------------- */
/* Usuário Autenticado -> Roteamento de Módulos                              */
/* ------------------------------------------------------------------------- */

// Se há uma rota vinda explicitamente por GET, atualiza a sessão
if (isset($_GET['view'])) {
    $_SESSION['sisap_active_route'] = [
        'view' => $_GET['view'],
        'query' => $_GET
    ];
    $view = $_GET['view'];
} elseif (!empty($_SESSION['sisap_active_route']) && !isset($_GET['action'])) {
    // Se acessou index.php diretamente sem parâmetros (ex: F5 ou navegação direta), recupera da sessão
    $savedRoute = $_SESSION['sisap_active_route'];
    $_GET = array_merge($_GET, $savedRoute['query'] ?? []);
    $view = $savedRoute['view'] ?? 'home';
} else {
    $view = 'home';
    $_SESSION['sisap_active_route'] = [
        'view' => 'home',
        'query' => ['view' => 'home']
    ];
}

if ($view === 'sisrel') {
    header('Location: SisRel/');
    exit;
}

$viewsMap = [
    'home' => 'views/home.php',
    'schools' => 'views/schools.php',
    'school' => 'views/school.php',
    'guide' => 'views/guide.php',
    'taxacao' => 'views/taxacao.php',
    'taxacao_relatorio' => 'views/taxacao_relatorio.php',
    'escala_ferias' => 'views/escala_ferias.php',
    'ferramentas' => 'views/ferramentas.php',
    'easypdf' => 'views/easypdf.php',
    'avisos' => 'views/avisos.php',
    'admin' => 'views/admin.php',
];

$viewFile = $viewsMap[$view] ?? 'views/home.php';
?>
<!doctype html>
<html lang="pt-BR">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <base href="<?= htmlspecialchars($baseHref, ENT_QUOTES, 'UTF-8') ?>" />
    <meta name="description" content="Sistema digital integrado para gerenciamento de guias de ocorrência e taxação escolar da SRE Januária." />
    <title>SISAP - Guia de Ocorrência Digital & Módulo de Taxação</title>
    
    <!-- Folha de Estilos Oficial Tailwind CSS -->
    <link rel="stylesheet" href="assets/css/app.css?v=<?= filemtime(__DIR__ . '/assets/css/app.css') ?>" />

    <script>
      // Garante que a barra do navegador sempre exiba index.php na subpasta atual
      (function() {
        if (window.history && window.history.replaceState) {
          var targetUrl = <?= json_encode($baseHref . 'index.php') ?>;
          if (window.location.search || !window.location.pathname.endsWith('/index.php')) {
            window.history.replaceState({}, document.title, targetUrl);
          }
        }
      })();
      // Roteador de API transparente para chamadas AJAX em subpastas WAMP
      (function() {
        var appBase = <?= json_encode($basePath) ?>;
        var apiPrefix = appBase ? (appBase + '/api') : '/api';
        window.__API_BASE__ = apiPrefix;

        var origFetch = window.fetch;
        window.fetch = function(input, init) {
          if (typeof input === 'string') {
            if (input.startsWith('/api/')) {
              input = apiPrefix + input.substring(4);
            } else if (input.startsWith('api/')) {
              input = apiPrefix + '/' + input.substring(4);
            }
          }
          return origFetch.call(this, input, init).then(function(res) {
            try {
              if (res && res.headers && res.headers.get('X-SISAP-Maintenance') === '1') {
                sessionStorage.removeItem('sisap_tab_session');
                sessionStorage.removeItem('sisap_token');
                window.location.replace(<?= json_encode($baseHref . 'index.php') ?>);
              }
            } catch (e) {}
            return res;
          });
        };
      })();

      // Token e isolamento de sessão estrito por aba
      window.CURRENT_SESSION_TOKEN = <?= json_encode($_SESSION['sisap_token'] ?? ($_COOKIE['sisap_token'] ?? '')) ?>;
      try {
        if (window.CURRENT_SESSION_TOKEN) {
          sessionStorage.setItem('sisap_token', window.CURRENT_SESSION_TOKEN);
        }
        localStorage.removeItem('sisap_token');
        localStorage.removeItem('sisap_auth_token');
        localStorage.removeItem('sisap_user');
      } catch(e) {}

      window.getAuthToken = function() {
        return window.CURRENT_SESSION_TOKEN || sessionStorage.getItem('sisap_token') || '';
      };

      // Prevenção de BFCache (Voltar/Avançar no navegador restaurando dados em cache)
      window.addEventListener('pageshow', function(e) {
        if (e.persisted) {
          window.location.reload();
        }
      });

      // Se a aba foi fechada e reaberta, encerra sessão como se tivesse saído do sistema
      (function() {
        try {
          var hasTabSession = sessionStorage.getItem('sisap_tab_session');
          if (hasTabSession === 'active') {
            return;
          }

          var tabAcknowledged = false;
          var bc = null;
          try {
            if (typeof BroadcastChannel !== 'undefined') {
              bc = new BroadcastChannel('sisap_tab_channel');
              bc.onmessage = function(ev) {
                if (ev && ev.data && ev.data.type === 'PONG_ACTIVE') {
                  tabAcknowledged = true;
                  try {
                    sessionStorage.setItem('sisap_tab_session', 'active');
                  } catch(err) {}
                }
              };
              bc.postMessage({ type: 'PING_ACTIVE' });
            }
          } catch(err) {}

          setTimeout(function() {
            if (!sessionStorage.getItem('sisap_tab_session') && !tabAcknowledged) {
              window.location.replace('index.php?action=logout');
            }
          }, 80);
        } catch(e) {}
      })();

      // Responde a outras abas abertas pelo mesmo usuário durante a navegação
      try {
        if (typeof BroadcastChannel !== 'undefined') {
          var activeTabBc = new BroadcastChannel('sisap_tab_channel');
          activeTabBc.onmessage = function(ev) {
            if (ev && ev.data && ev.data.type === 'PING_ACTIVE') {
              if (sessionStorage.getItem('sisap_tab_session') === 'active') {
                try {
                  activeTabBc.postMessage({ type: 'PONG_ACTIVE' });
                } catch(err) {}
              }
            }
          };
        }
      } catch(e) {}
    </script>
  </head>
  <body class="bg-gray-50 text-gray-900 antialiased selection:bg-blue-500 selection:text-white min-h-screen flex flex-col">
    
    <!-- Cabeçalho Institucional -->
    <?php require_once __DIR__ . '/includes/header.php'; ?>

    <!-- Conteúdo da Visão Ativa -->
    <main class="flex-1">
      <?php 
      try {
          if (!file_exists(__DIR__ . '/' . $viewFile)) {
              throw new Exception("Arquivo de visualização não encontrado: " . $viewFile);
          }
          require_once __DIR__ . '/' . $viewFile;
      } catch (Throwable $e) {
          echo '<div class="max-w-4xl mx-auto my-10 p-6 bg-red-50 border border-red-200 rounded-2xl text-red-800">';
          echo '<h3 class="text-base font-bold mb-2">Erro ao carregar a página</h3>';
          echo '<p class="text-xs mb-3">' . htmlspecialchars($e->getMessage()) . '</p>';
          echo '<pre class="text-[11px] p-3 bg-red-100 rounded-lg overflow-x-auto">' . htmlspecialchars($e->getTraceAsString()) . '</pre>';
          echo '</div>';
      }
      ?>
    </main>

    <!-- Rodapé e Modais Globais -->
    <?php require_once __DIR__ . '/includes/footer.php'; ?>
  </body>
</html>
