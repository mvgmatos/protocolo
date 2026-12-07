<?php
/**
 * SisRel - Sistema Integrado de Análise e Gestão de Relatórios
 * Classe de Gerenciamento de Sessão e Autenticação
 */

declare(strict_types=1);

namespace SisRel;

require_once __DIR__ . '/Storage.php';

class Auth
{
    private static bool $sessionStarted = false;

    public static function init(): void
    {
        if (self::$sessionStarted) {
            return;
        }

        if (session_status() === PHP_SESSION_NONE) {
            if (!headers_sent()) {
                @ini_set('session.cookie_httponly', '1');
                @ini_set('session.use_only_cookies', '1');
            }
            @session_start();
        }

        self::$sessionStarted = true;
    }

    /**
     * Retorna o usuário logado atualmente na sessão
     */
    public static function user(): ?array
    {
        self::init();
        $resolved = null;
        $storage = new Storage();

        if (!empty($_SESSION['sisrel_user']) && is_array($_SESSION['sisrel_user'])) {
            $resolved = $_SESSION['sisrel_user'];
        }

        // Herda sessão ativa do portal SISAP (NovaGuia)
        if (!$resolved && !empty($_SESSION['sisap_user']) && is_array($_SESSION['sisap_user'])) {
            $u = $_SESSION['sisap_user'];
            if ((isset($u['is_active']) && (int)$u['is_active'] === 0) || (isset($u['isActive']) && !$u['isActive'])) {
                unset($_SESSION['sisrel_user'], $_SESSION['sisap_user']);
                return null;
            }
            $formatted = $storage->formatSisapUser($_SESSION['sisap_user']);
            $_SESSION['sisrel_user'] = $formatted;
            $resolved = $formatted;
        }

        // Herda sessão via cookie sisap_token do portal
        if (!$resolved && !empty($_COOKIE['sisap_token'])) {
            $sisapUser = $storage->findSisapUserByToken((string)$_COOKIE['sisap_token']);
            if ($sisapUser) {
                $formatted = $storage->formatSisapUser($sisapUser);
                $_SESSION['sisrel_user'] = $formatted;
                $resolved = $formatted;
            }
        }

        if ($resolved) {
            if (($resolved['status'] ?? 'active') !== 'active') {
                unset($_SESSION['sisrel_user'], $_SESSION['sisap_user'], $_SESSION['sisap_token'], $_SESSION['sisap_active_route']);
                return null;
            }
            $maint = $storage->getSisapMaintenanceInfo();
            if (!empty($maint['enabled'])) {
                $role = $resolved['role'] ?? ($resolved['profileId'] ?? '');
                $isAdminUser = !empty($resolved['isGeneralAdmin']) || $role === 'Administrador';
                if (!$isAdminUser) {
                    unset($_SESSION['sisrel_user'], $_SESSION['sisap_user'], $_SESSION['sisap_token'], $_SESSION['sisap_active_route']);
                    return null;
                }
            }
            return $resolved;
        }

        return null;
    }

    /**
     * Verifica se há usuário logado
     */
    public static function check(): bool
    {
        return self::user() !== null;
    }

    /**
     * Retorna se o usuário logado precisa alterar a senha no 1º acesso
     */
    public static function mustChangePassword(): bool
    {
        $u = self::user();
        if (!$u) return false;
        return !empty($u['mustChangePassword']);
    }

    /**
     * Autentica por e-mail e senha
     */
    public static function login(string $email, string $password, Storage $storage): array
    {
        self::init();

        $user = $storage->authenticate($email, $password);
        if (!$user) {
            throw new \Exception('E-mail ou senha incorretos.');
        }

        $maint = $storage->getSisapMaintenanceInfo();
        if (!empty($maint['enabled'])) {
            $role = $user['role'] ?? ($user['profileId'] ?? '');
            $isAdminUser = !empty($user['isGeneralAdmin']) || $role === 'Administrador';
            if (!$isAdminUser) {
                throw new \Exception('O sistema encontra-se em manutenção programada. No momento, apenas administradores têm acesso.');
            }
        }

        // Salva na sessão
        $_SESSION['sisrel_user'] = $user;
        $_SESSION['sisrel_logged_at'] = time();

        return $user;
    }

    /**
     * Atualiza dados do usuário na sessão ativa
     */
    public static function refreshUser(Storage $storage): ?array
    {
        self::init();
        $curr = self::user();
        if (!$curr) return null;

        $users = $storage->getUsers();
        foreach ($users['users'] as $u) {
            if ($u['id'] === $curr['id'] || strtolower($u['email']) === strtolower($curr['email'])) {
                $safe = $u;
                unset($safe['password']);
                $_SESSION['sisrel_user'] = $safe;
                return $safe;
            }
        }
        return $curr;
    }

    /**
     * Altera a senha e remove mustChangePassword
     */
    public static function changePassword(string $currentPassword, string $newPassword, Storage $storage): array
    {
        self::init();
        $user = self::user();
        if (!$user) {
            throw new \Exception('Nenhum usuário logado na sessão.');
        }

        $updated = $storage->changePassword($user['id'], $currentPassword, $newPassword);
        $_SESSION['sisrel_user'] = $updated;
        return $updated;
    }

    /**
     * Encerra a sessão
     */
    public static function logout(): void
    {
        self::init();
        unset($_SESSION['sisrel_user'], $_SESSION['sisrel_logged_at']);
        session_destroy();
    }

    /**
     * Verifica permissão granular do usuário ativo
     */
    public static function hasPermission(string $permission, Storage $storage): bool
    {
        $user = self::user();
        if (!$user) return false;

        // Administrador tem todas as permissões (exceto somente leitura)
        if (self::isAdmin()) {
            return $permission !== 'readOnlyReports';
        }

        $profileId = strtolower(trim((string)($user['profileId'] ?? ($user['role'] ?? ''))));
        $profiles = $storage->getProfiles();

        foreach ($profiles['profiles'] as $p) {
            if (strtolower(trim((string)$p['id'])) === $profileId) {
                return !empty($p['permissions'][$permission]);
            }
        }

        return false;
    }

    /**
     * Verifica se o usuário autenticado é Administrador
     */
    public static function isAdmin(): bool
    {
        $user = self::user();
        if (!$user) return false;

        $role = $user['role'] ?? ($user['profileId'] ?? '');
        return !empty($user['isGeneralAdmin']) 
            || in_array($role, ['Administrador', 'admin', 'coordinator', 'coordenador'], true)
            || strtolower($user['email'] ?? '') === strtolower(Storage::GENERAL_ADMIN_EMAIL);
    }

    /**
     * Verifica se o usuário tem permissão para visualizar/editar um relatório específico
     */
    public static function canAccessReport(array $report, Storage $storage): bool
    {
        $user = self::user();
        if (!$user) return false;

        $role = $user['role'] ?? ($user['profileId'] ?? '');
        $userEmail = strtolower(trim($user['email'] ?? ''));

        // Administrador Geral / Administrador da regional
        if (self::isAdmin()) {
            return true;
        }

        $assigned = array_map('strtolower', array_map('trim', $report['assignedUserEmails'] ?? []));
        $assignedNames = array_map('strtolower', array_map('trim', $report['assignedUserNames'] ?? []));
        $allowed = array_map('strtolower', array_map('trim', $report['allowedViewers'] ?? []));
        $userName = strtolower(trim((string)($user['name'] ?? '')));
        $userMasp = strtolower(trim((string)($user['masp'] ?? '')));

        // Taxador: apenas acessa relatórios em que está atribuído ou possui registros associados ao seu nome
        if (in_array(strtolower($role), ['taxador', 'taxadores'], true)) {
            if (in_array($userEmail, $assigned, true) || in_array($userEmail, $allowed, true)) {
                return true;
            }
            if ($userName !== '' && in_array($userName, $assignedNames, true)) {
                return true;
            }
            if (!empty($report['rows']) && is_array($report['rows'])) {
                $taxColId = 'taxador_responsavel';
                foreach (($report['columns'] ?? []) as $c) {
                    if (($c['id'] ?? '') === 'taxador_responsavel' || preg_match('/taxador/i', $c['label'] ?? '') || preg_match('/respons[aá]vel/i', $c['label'] ?? '')) {
                        $taxColId = $c['id'];
                        break;
                    }
                }
                foreach ($report['rows'] as $row) {
                    $val = strtolower(trim((string)($row['cells'][$taxColId] ?? '')));
                    if ($val === '') continue;
                    if (($userName !== '' && (str_contains($userName, $val) || str_contains($val, $userName)))
                        || ($userEmail !== '' && str_contains($val, $userEmail))
                        || ($userMasp !== '' && str_contains($val, $userMasp))) {
                        return true;
                    }
                }
            }
            return false;
        }

        // Escola, Diretor, Inspetor, Apoio e demais perfis:
        // Só visualizam quando o relatório é liberado para consulta (allowedViewers ou assignedUserEmails)
        return in_array($userEmail, $allowed, true) || in_array($userEmail, $assigned, true);
    }
}
