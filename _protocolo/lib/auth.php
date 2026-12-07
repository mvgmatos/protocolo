<?php
/**
 * Camada de Autenticação e Controle de Acesso (RBAC)
 */

require_once __DIR__ . '/db.php';

function getBearerToken(): ?string {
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
    if (!empty($_COOKIE['sisap_token'])) {
        return (string)$_COOKIE['sisap_token'];
    }
    if (!empty($_SESSION['sisap_token'])) {
        return (string)$_SESSION['sisap_token'];
    }
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    $auth = $headers['Authorization'] ?? $headers['authorization'] ?? ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if (preg_match('/Bearer\s+(\S+)/i', $auth, $matches)) {
        return $matches[1];
    }
    // Suporte também via query parameter ?token=... para visualização de arquivos PDF
    if (!empty($_GET['token'])) {
        return (string)$_GET['token'];
    }
    return null;
}

function getMaintenanceInfo(): array {
    try {
        $doc = getDocument('settings', 'global');
        $data = $doc['data'] ?? $doc ?? [];
        return [
            'enabled' => !empty($data['maintenanceMode']),
            'message' => trim((string)($data['maintenanceMessage'] ?? '')),
            'updatedAt' => (string)($data['maintenanceUpdatedAt'] ?? ''),
            'updatedBy' => (string)($data['maintenanceUpdatedBy'] ?? ''),
        ];
    } catch (Throwable $e) {
        return ['enabled' => false, 'message' => '', 'updatedAt' => '', 'updatedBy' => ''];
    }
}

function isMaintenanceMode(): bool {
    $info = getMaintenanceInfo();
    return !empty($info['enabled']);
}

function getAuthenticatedUser(): ?array {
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
    $maintenanceActive = isMaintenanceMode();
    $token = getBearerToken();
    if ($token) {
        $u = getSessionUser($token);
        if ($u) {
            if (!($u['isActive'] ?? true)) {
                deleteSession($token);
                unset($_SESSION['sisap_user'], $_SESSION['sisap_token']);
                return null;
            }
            if ($maintenanceActive && ($u['role'] ?? '') !== 'Administrador') {
                deleteSession($token);
                unset($_SESSION['sisap_user'], $_SESSION['sisap_token'], $_SESSION['sisap_active_route'], $_SESSION['sisrel_user']);
                if (!headers_sent() && !empty($_COOKIE['sisap_token'])) {
                    setcookie('sisap_token', '', time() - 3600, '/');
                }
                return null;
            }
            return $u;
        }
    }
    if (!empty($_SESSION['sisap_user']) && is_array($_SESSION['sisap_user'])) {
        $u = getUserByEmail($_SESSION['sisap_user']['email'] ?? '');
        if (!$u || !($u['isActive'] ?? true)) {
            unset($_SESSION['sisap_user'], $_SESSION['sisap_token']);
            return null;
        }
        if ($maintenanceActive && ($u['role'] ?? '') !== 'Administrador') {
            unset($_SESSION['sisap_user'], $_SESSION['sisap_token'], $_SESSION['sisap_active_route'], $_SESSION['sisrel_user']);
            if (!headers_sent() && !empty($_COOKIE['sisap_token'])) {
                setcookie('sisap_token', '', time() - 3600, '/');
            }
            return null;
        }
        return $u;
    }
    return null;
}

function requireAuth(): array {
    $user = getAuthenticatedUser();
    if (!$user) {
        http_response_code(401);
        echo json_encode(['error' => 'Sessão expirada ou não autenticada. Faça login novamente.']);
        exit;
    }
    return $user;
}

function requireAdmin(): array {
    $user = requireAuth();
    if ($user['role'] !== 'Administrador') {
        http_response_code(403);
        echo json_encode(['error' => 'Acesso restrito a administradores.']);
        exit;
    }
    return $user;
}

function isSystemBlocked(): bool {
    try {
        $doc = getDocument('settings', 'system_lock');
        return !empty($doc['data']['blocked']);
    } catch (Exception $e) {
        return false;
    }
}

function ensureWriteAllowed(array $user, string $collection, string $id, $data = null, bool $isDelete = false): void {
    if ($user['role'] === 'Administrador') {
        return;
    }

    if ($user['mustChangePassword'] ?? false) {
        throw new Exception('É necessário alterar a senha inicial antes de realizar alterações no sistema.', 403);
    }

    if ($collection === 'settings') {
        throw new Exception('Apenas administradores podem alterar configurações do sistema.', 403);
    }

    if ($collection === 'notices') {
        if (!in_array($user['role'], ['Administrador', 'Apoio Admin'])) {
            throw new Exception('Apenas administradores e apoio admin podem gerenciar avisos gerais.', 403);
        }
        return;
    }

    if ($collection === 'users') {
        if ($user['role'] !== 'Apoio Admin') {
            throw new Exception('Apenas administradores e apoio admin podem alterar usuários.', 403);
        }
        if ($isDelete) {
            throw new Exception('O perfil Apoio Admin não tem permissão para excluir usuários.', 403);
        }
        $target = getUserByEmail($id);
        if ($target && $target['role'] === 'Administrador') {
            throw new Exception('O perfil Apoio Admin não tem permissão para editar usuários administradores.', 403);
        }
        if (!empty($data['role']) && $data['role'] === 'Administrador') {
            throw new Exception('O perfil Apoio Admin não tem permissão para conceder perfil de Administrador.', 403);
        }
        return;
    }

    if ($collection === 'schools') {
        if ($user['role'] !== 'Apoio Admin') {
            throw new Exception('Apenas administradores e apoio admin podem alterar o cadastro de escolas.', 403);
        }
        if ($isDelete) {
            throw new Exception('O perfil Apoio Admin não tem permissão para excluir escolas.', 403);
        }
        return;
    }

    if ($collection === 'guides') {
        if (in_array($user['role'], ['Apoio Admin', 'Apoio SISAP', 'Apoio', 'Inspetor'])) {
            throw new Exception('O perfil ' . $user['role'] . ' tem acesso somente leitura ou restrito às guias de ocorrência.', 403);
        }
        if ($user['role'] === 'Taxador') {
            $existing = getDocument('guides', $id);
            $schoolCode = (string)($data['schoolCode'] ?? $data['school']['code'] ?? $existing['data']['schoolCode'] ?? $existing['data']['school']['code'] ?? '');
            $userSchools = getUserAssignedSchoolCodes($user);
            $isAssignedTestSchool = $schoolCode !== ''
                && in_array($schoolCode, $userSchools)
                && isTestSchool($data['school'] ?? ($existing['data']['school'] ?? null), $schoolCode);
            if (!$isAssignedTestSchool) {
                throw new Exception('O perfil Taxador não tem permissão para inserir, editar ou excluir registros da guia. Utilize apenas a análise (AÇÕES e OBS).', 403);
            }
        }

        if (isSystemBlocked()) {
            throw new Exception('O preenchimento e alteração de guias estão temporariamente bloqueados pela administração.', 403);
        }

        $existing = getDocument('guides', $id);
        if ($existing && !empty($existing['data']['isArchived'])) {
            throw new Exception('Esta guia de ocorrência já foi homologada e arquivada e não pode mais ser alterada.', 403);
        }

        $schoolCode = (string)($data['schoolCode'] ?? $data['school']['code'] ?? $existing['data']['schoolCode'] ?? $existing['data']['school']['code'] ?? '');
        $userSchools = getUserAssignedSchoolCodes($user);

        if ($schoolCode && !in_array($schoolCode, $userSchools)) {
            throw new Exception('Você não tem permissão para alterar guias desta escola.', 403);
        }
        return;
    }

    if ($collection === 'pdf_signatures') {
        if (in_array($user['role'], ['Apoio Admin', 'Apoio SISAP', 'Apoio'])) {
            throw new Exception('O perfil ' . $user['role'] . ' não tem permissão para emitir ou gerenciar assinaturas digitais.', 403);
        }
        return;
    }
}
