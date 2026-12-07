<?php
/**
 * SisRel - Sistema Integrado de Análise e Gestão de Relatórios & Planilhas
 * Aplicação Web com Gestão Segura de Dados e Uploads
 */

declare(strict_types=1);

date_default_timezone_set('America/Sao_Paulo');

require_once __DIR__ . '/backend/Storage.php';
require_once __DIR__ . '/backend/Auth.php';

use SisRel\Storage;
use SisRel\Auth;

// Inicializa Armazenamento SQLite e Sessão
$storage = new Storage();
Auth::init();

// Determina Base URL da aplicação
$scriptName = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
$baseDir = rtrim(dirname($scriptName), '/\\');
$baseUrl = ($baseDir === '' || $baseDir === '/') ? '' : $baseDir;
$apiBaseUrl = $baseUrl . '/api';

// ==========================================
// PROCESSAMENTO DE AÇÕES (POST / GET)
// ==========================================
$action = $_GET['action'] ?? null;
$loginError = null;
$changeError = null;

// Ação: Logout
if ($action === 'logout') {
    unset($_SESSION['sisrel_active_route']);
    Auth::logout();
    header("Location: {$baseUrl}/index.php");
    exit;
}

// Ação: Login
if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    try {
        Auth::login($email, $password, $storage);
        unset($_SESSION['sisrel_active_route']);
        header("Location: {$baseUrl}/index.php");
        exit;
    } catch (\Throwable $e) {
        $loginError = $e->getMessage();
    }
}

// Ação: Alteração Obrigatória de Senha
if ($action === 'change_password' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = (string)($_POST['current_password'] ?? '');
    $new = (string)($_POST['new_password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');

    if ($new !== $confirm) {
        $changeError = 'A nova senha e a confirmação não coincidem.';
    } else {
        try {
            Auth::changePassword($current, $new, $storage);
            header("Location: {$baseUrl}/index.php");
            exit;
        } catch (\Throwable $e) {
            $changeError = $e->getMessage();
        }
    }
}

// Ação: Salvar Configurações
if ($action === 'save_settings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (Auth::check() && !empty(Auth::user()['isGeneralAdmin'])) {
        $storage->saveSettings([
            'appName' => trim($_POST['appName'] ?? 'SisRel'),
            'appSubtitle' => trim($_POST['appSubtitle'] ?? 'Sistema Integrado de Análise e Gestão de Relatórios & Planilhas')
        ]);
    }
    header("Location: {$baseUrl}/index.php?tab=settings");
    exit;
}

// ==========================================
// VERIFICAÇÃO DE AUTENTICAÇÃO E ROTEAMENTO
// ==========================================

// Se não estiver logado -> exibe Login (ou redireciona para tela de manutenção do portal)
if (!Auth::check()) {
    $maint = $storage->getSisapMaintenanceInfo();
    if (!empty($maint['enabled'])) {
        header("Location: ../index.php");
        exit;
    }
    require __DIR__ . '/views/auth/login.php';
    exit;
}

// Se estiver logado com flag de troca de senha -> exige nova senha
if (Auth::mustChangePassword()) {
    require __DIR__ . '/views/auth/change_password.php';
    exit;
}

// ==========================================
// ROTEAMENTO DE SESSÃO TRANSPARENTE (PADRÃO SISAP: SEMPRE index.php NA BARRA)
// ==========================================
$currentUser = Auth::user();
$activeReportId = null;
$currentTab = 'reports';

// Se há uma rota vinda explicitamente por GET, atualiza a sessão
if (isset($_GET['report'])) {
    $activeReportId = trim((string)$_GET['report']);
    $currentTab = 'reports';
    $_SESSION['sisrel_active_route'] = [
        'type' => 'report',
        'report' => $activeReportId,
        'tab' => 'reports',
        'query' => $_GET
    ];
} elseif (isset($_GET['tab'])) {
    $activeReportId = null;
    $currentTab = trim((string)$_GET['tab']);
    $_SESSION['sisrel_active_route'] = [
        'type' => 'tab',
        'tab' => $currentTab,
        'report' => null,
        'query' => $_GET
    ];
} elseif (!empty($_SESSION['sisrel_active_route']) && !isset($_GET['action'])) {
    // Se acessou index.php diretamente sem parâmetros (ex: F5, reload ou navegação direta), recupera da sessão
    $savedRoute = $_SESSION['sisrel_active_route'];
    $_GET = array_merge($_GET, $savedRoute['query'] ?? []);
    if (($savedRoute['type'] ?? '') === 'report') {
        $activeReportId = $savedRoute['report'] ?? null;
        $currentTab = 'reports';
    } else {
        $activeReportId = null;
        $currentTab = $savedRoute['tab'] ?? 'reports';
    }
} else {
    $activeReportId = null;
    $currentTab = 'reports';
    $_SESSION['sisrel_active_route'] = [
        'type' => 'tab',
        'tab' => 'reports',
        'report' => null,
        'query' => ['tab' => 'reports']
    ];
}

// Se acessou uma planilha específica (?report=ID)
if ($activeReportId) {
    $reportData = $storage->getReportById($activeReportId);
    if (!$reportData) {
        unset($_SESSION['sisrel_active_route']);
        header("Location: {$baseUrl}/index.php");
        exit;
    }

    if (!Auth::canAccessReport($reportData, $storage)) {
        http_response_code(403);
        echo "<div style='background:#0b0f19;color:#fff;font-family:sans-serif;padding:40px;text-align:center;'><h2>Acesso Negado</h2><p>Você não possui atribuição de acesso a este relatório.</p><a href='{$baseUrl}/index.php' style='color:#6366f1;'>Voltar ao Painel</a></div>";
        exit;
    }

    // Renderiza Visualizador de Planilha
    require __DIR__ . '/views/layout/header.php';
    require __DIR__ . '/views/reports/viewer.php';
    require __DIR__ . '/views/layout/footer.php';
    exit;
}

// Renderiza a Tab Solicitada
require __DIR__ . '/views/layout/header.php';

switch ($currentTab) {
    case 'users':
        if (!empty($currentUser['isGeneralAdmin']) || ($currentUser['role'] ?? '') === 'Administrador' || Auth::hasPermission('manageUsers', $storage)) {
            require __DIR__ . '/views/users/index.php';
        } else {
            require __DIR__ . '/views/dashboard/index.php';
        }
        break;

    case 'profiles':
        if (!empty($currentUser['isGeneralAdmin']) || ($currentUser['role'] ?? '') === 'Administrador' || Auth::hasPermission('manageUsers', $storage)) {
            require __DIR__ . '/views/profiles/index.php';
        } else {
            require __DIR__ . '/views/dashboard/index.php';
        }
        break;

    case 'settings':
        if (!empty($currentUser['isGeneralAdmin'])) {
            require __DIR__ . '/views/settings/index.php';
        } else {
            require __DIR__ . '/views/dashboard/index.php';
        }
        break;

    case 'reports':
    default:
        require __DIR__ . '/views/dashboard/index.php';
        break;
}

require __DIR__ . '/views/layout/footer.php';
