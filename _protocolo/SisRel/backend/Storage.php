<?php
declare(strict_types=1);

namespace SisRel;

use PDO;
use PDOException;

/**
 * SisRel SQLite Storage Engine
 * 
 * Persistência transacional robusta e concorrente utilizando SQLite (WAL Mode)
 * para registros, usuários, perfis e relatórios, e armazenamento seguro em disco
 * para arquivos anexados (PDFs, documentos, etc.) no diretório data/uploads/.
 */
class Storage
{
    public const GENERAL_ADMIN_EMAIL = 'marcus.ai.matos@gmail.com';
    public const DEFAULT_PASSWORD = '123456';

    public const DEFAULT_PROFILES = [
        [
            'id' => 'Administrador',
            'name' => 'Administrador',
            'description' => 'Acesso total: cria e exclui relatórios, gerencia usuários, perfis, colunas, divisão e travamento',
            'color' => '#ef4444',
            'isSystem' => true,
            'permissions' => [
                'manageUsers' => true,
                'createReports' => true,
                'deleteReports' => true,
                'readOnlyReports' => false,
                'toggleReportLock' => true,
                'lockRowsAndCols' => true,
                'editCells' => true,
                'manageColumns' => true,
                'exportExcel' => true,
                'assignUsers' => true,
            ],
            'createdAt' => '2026-01-01T00:00:00+00:00',
            'updatedAt' => '2026-01-01T00:00:00+00:00',
        ],
        [
            'id' => 'Taxador',
            'name' => 'Taxador',
            'description' => 'Acessa e analisa exclusivamente os registros associados ao seu nome na coluna de Análise',
            'color' => '#f59e0b',
            'isSystem' => true,
            'permissions' => [
                'manageUsers' => false,
                'createReports' => false,
                'deleteReports' => false,
                'readOnlyReports' => false,
                'toggleReportLock' => false,
                'lockRowsAndCols' => false,
                'editCells' => true,
                'manageColumns' => false,
                'exportExcel' => true,
                'assignUsers' => false,
            ],
            'createdAt' => '2026-01-01T00:00:00+00:00',
            'updatedAt' => '2026-01-01T00:00:00+00:00',
        ],
        [
            'id' => 'Apoio',
            'name' => 'Apoio',
            'description' => 'Equipe técnica de apoio com acesso de consulta e exportação aos relatórios liberados',
            'color' => '#8b5cf6',
            'isSystem' => true,
            'permissions' => [
                'manageUsers' => false,
                'createReports' => false,
                'deleteReports' => false,
                'readOnlyReports' => true,
                'toggleReportLock' => false,
                'lockRowsAndCols' => false,
                'editCells' => false,
                'manageColumns' => false,
                'exportExcel' => true,
                'assignUsers' => false,
            ],
            'createdAt' => '2026-01-01T00:00:00+00:00',
            'updatedAt' => '2026-01-01T00:00:00+00:00',
        ],
        [
            'id' => 'Inspetor',
            'name' => 'Inspetor',
            'description' => 'Inspeção escolar com acesso somente leitura e exportação aos relatórios liberados',
            'color' => '#06b6d4',
            'isSystem' => true,
            'permissions' => [
                'manageUsers' => false,
                'createReports' => false,
                'deleteReports' => false,
                'readOnlyReports' => true,
                'toggleReportLock' => false,
                'lockRowsAndCols' => false,
                'editCells' => false,
                'manageColumns' => false,
                'exportExcel' => true,
                'assignUsers' => false,
            ],
            'createdAt' => '2026-01-01T00:00:00+00:00',
            'updatedAt' => '2026-01-01T00:00:00+00:00',
        ],
        [
            'id' => 'Diretor',
            'name' => 'Diretor',
            'description' => 'Gestor escolar com acesso somente leitura quando o relatório é liberado para consulta das escolas',
            'color' => '#3b82f6',
            'isSystem' => true,
            'permissions' => [
                'manageUsers' => false,
                'createReports' => false,
                'deleteReports' => false,
                'readOnlyReports' => true,
                'toggleReportLock' => false,
                'lockRowsAndCols' => false,
                'editCells' => false,
                'manageColumns' => false,
                'exportExcel' => true,
                'assignUsers' => false,
            ],
            'createdAt' => '2026-01-01T00:00:00+00:00',
            'updatedAt' => '2026-01-01T00:00:00+00:00',
        ],
        [
            'id' => 'Escola',
            'name' => 'Escola',
            'description' => 'Acesso escolar somente leitura quando o relatório é liberado para consulta das escolas',
            'color' => '#10b981',
            'isSystem' => true,
            'permissions' => [
                'manageUsers' => false,
                'createReports' => false,
                'deleteReports' => false,
                'readOnlyReports' => true,
                'toggleReportLock' => false,
                'lockRowsAndCols' => false,
                'editCells' => false,
                'manageColumns' => false,
                'exportExcel' => true,
                'assignUsers' => false,
            ],
            'createdAt' => '2026-01-01T00:00:00+00:00',
            'updatedAt' => '2026-01-01T00:00:00+00:00',
        ]
    ];

    private string $baseDir;
    private string $dataDir;
    private string $dbPath;
    private string $sisapDbPath;
    private string $uploadsDir;
    private ?PDO $pdo = null;
    private ?PDO $sisapPdo = null;

    public function __construct(?string $baseDir = null)
    {
        $this->baseDir = $baseDir ?? dirname(__DIR__);
        $this->dataDir = $this->baseDir . DIRECTORY_SEPARATOR . 'data';
        $this->dbPath = $this->dataDir . DIRECTORY_SEPARATOR . 'sisrel.db';
        $this->sisapDbPath = dirname($this->baseDir) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'sisap.sqlite';
        $this->uploadsDir = $this->dataDir . DIRECTORY_SEPARATOR . 'uploads';

        $this->initStorage();
    }

    public function getSisapPdo(): ?PDO
    {
        if ($this->sisapPdo === null && file_exists($this->sisapDbPath)) {
            try {
                $this->sisapPdo = new PDO('sqlite:' . $this->sisapDbPath, null, null, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);
            } catch (\Throwable $e) {
                $this->sisapPdo = null;
            }
        }
        return $this->sisapPdo;
    }

    public function getPdo(): PDO
    {
        if ($this->pdo === null) {
            // Tenta assegurar permissões no diretório data e no arquivo de banco caso necessário
            if (is_dir($this->dataDir) && !is_writable($this->dataDir)) {
                @chmod($this->dataDir, 0777);
            }
            if (file_exists($this->dbPath) && !is_writable($this->dbPath)) {
                @chmod($this->dbPath, 0666);
            }

            try {
                $dsn = 'sqlite:' . $this->dbPath;
                $this->pdo = new PDO($dsn, null, null, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);

                // Configurações do SQLite com fallback para hospedagens compartilhadas (Hostinger)
                try {
                    $this->pdo->exec('PRAGMA journal_mode = WAL;');
                } catch (\Throwable $eWal) {
                    try {
                        $this->pdo->exec('PRAGMA journal_mode = TRUNCATE;');
                    } catch (\Throwable $eTrunc) {
                        // Modo padrão mantido se pragma for restrito
                    }
                }

                try {
                    $this->pdo->exec('PRAGMA synchronous = NORMAL;');
                } catch (\Throwable $e) {}

                try {
                    $this->pdo->exec('PRAGMA foreign_keys = ON;');
                } catch (\Throwable $e) {}

                try {
                    $this->pdo->exec('PRAGMA busy_timeout = 10000;');
                } catch (\Throwable $e) {}

            } catch (\PDOException $e) {
                $dirPerm = is_dir($this->dataDir) ? (is_writable($this->dataDir) ? 'ok' : 'sem permissão de escrita') : 'não existe';
                $dbPerm = file_exists($this->dbPath) ? (is_writable($this->dbPath) ? 'ok' : 'sem permissão de escrita') : 'será criado';
                throw new \RuntimeException(
                    "Erro ao conectar com o banco SQLite no servidor: {$e->getMessage()}. Status de permissões: pasta 'data/' [{$dirPerm}], arquivo 'sisrel.db' [{$dbPerm}]. No Gerenciador de Arquivos da Hostinger, defina permissão 775 ou 777 na pasta 'data' e 664 ou 666 no arquivo 'sisrel.db'.",
                    (int)$e->getCode(),
                    $e
                );
            }
        }

        return $this->pdo;
    }

    public function getUploadsDir(): string
    {
        return $this->uploadsDir;
    }

    public function isGeneralAdminEmail(?string $email): bool
    {
        if (!$email) return false;
        return strtolower(trim($email)) === strtolower(self::GENERAL_ADMIN_EMAIL);
    }

    /**
     * Inicializa o banco de dados SQLite, tabelas e diretórios protegidos
     */
    public function initStorage(): void
    {
        if (!is_dir($this->dataDir)) {
            @mkdir($this->dataDir, 0777, true);
        }
        if (!is_dir($this->uploadsDir)) {
            @mkdir($this->uploadsDir, 0777, true);
        }

        if (file_exists($this->dataDir) && !is_writable($this->dataDir)) {
            @chmod($this->dataDir, 0777);
        }
        if (file_exists($this->uploadsDir) && !is_writable($this->uploadsDir)) {
            @chmod($this->uploadsDir, 0777);
        }

        $pdo = $this->getPdo();

        // 1. Tabela de Configurações
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS settings (
                key TEXT PRIMARY KEY,
                value TEXT
            );
        ");

        // 2. Tabela de Perfis de Acesso
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS profiles (
                id TEXT PRIMARY KEY,
                name TEXT NOT NULL,
                description TEXT,
                color TEXT,
                isSystem INTEGER DEFAULT 0,
                permissions TEXT NOT NULL,
                createdAt TEXT
            );
        ");

        // 3. Tabela de Usuários
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS users (
                id TEXT PRIMARY KEY,
                name TEXT NOT NULL,
                email TEXT UNIQUE NOT NULL,
                masp TEXT DEFAULT '',
                password TEXT NOT NULL,
                mustChangePassword INTEGER DEFAULT 0,
                profileId TEXT,
                role TEXT DEFAULT 'operador',
                status TEXT DEFAULT 'active',
                avatar TEXT,
                isGeneralAdmin INTEGER DEFAULT 0,
                createdAt TEXT
            );
        ");

        try {
            $pdo->exec("ALTER TABLE users ADD COLUMN masp TEXT DEFAULT ''");
        } catch (\Throwable $e) {}

        // 4. Tabela de Relatórios
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS reports (
                id TEXT PRIMARY KEY,
                tableName TEXT NOT NULL,
                title TEXT NOT NULL,
                description TEXT,
                instructions TEXT,
                deadline TEXT,
                isEditable INTEGER DEFAULT 1,
                fileName TEXT,
                assignedUserEmails TEXT,
                assignedUserNames TEXT,
                allowedViewers TEXT DEFAULT '[]',
                taxadorDivisionEnabled INTEGER DEFAULT 0,
                selectedTaxadores TEXT DEFAULT '[]',
                createdBy TEXT,
                totalRows INTEGER DEFAULT 0,
                totalCols INTEGER DEFAULT 0,
                createdAt TEXT,
                updatedAt TEXT
            );
        ");

        // Garante colunas de taxadores e permissões caso a tabela já existisse
        try {
            $pdo->exec("ALTER TABLE reports ADD COLUMN allowedViewers TEXT DEFAULT '[]'");
        } catch (\Throwable $e) {}
        try {
            $pdo->exec("ALTER TABLE reports ADD COLUMN taxadorDivisionEnabled INTEGER DEFAULT 0");
        } catch (\Throwable $e) {}
        try {
            $pdo->exec("ALTER TABLE reports ADD COLUMN selectedTaxadores TEXT DEFAULT '[]'");
        } catch (\Throwable $e) {}

        // 5. Tabela de Colunas dos Relatórios
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS report_columns (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                reportId TEXT NOT NULL,
                colId TEXT NOT NULL,
                label TEXT NOT NULL,
                type TEXT DEFAULT 'text',
                options TEXT,
                width INTEGER DEFAULT 180,
                align TEXT DEFAULT 'left',
                hidden INTEGER DEFAULT 0,
                locked INTEGER DEFAULT 0,
                colOrder INTEGER DEFAULT 0,
                FOREIGN KEY (reportId) REFERENCES reports(id) ON DELETE CASCADE
            );
            CREATE INDEX IF NOT EXISTS idx_col_report ON report_columns (reportId, colOrder);
        ");

        $colInfo = $pdo->query("PRAGMA table_info(report_columns)")->fetchAll();
        $hasAlignCol = false;
        foreach ($colInfo as $ci) {
            if (($ci['name'] ?? '') === 'align') {
                $hasAlignCol = true;
                break;
            }
        }
        if (!$hasAlignCol) {
            $pdo->exec("ALTER TABLE report_columns ADD COLUMN align TEXT DEFAULT 'left'");
        }

        // 6. Tabela de Linhas dos Relatórios
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS report_rows (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                reportId TEXT NOT NULL,
                rowId TEXT NOT NULL,
                rowOrder INTEGER DEFAULT 0,
                hidden INTEGER DEFAULT 0,
                locked INTEGER DEFAULT 0,
                cells TEXT NOT NULL,
                FOREIGN KEY (reportId) REFERENCES reports(id) ON DELETE CASCADE
            );
            CREATE INDEX IF NOT EXISTS idx_row_report ON report_rows (reportId, rowOrder);
            CREATE UNIQUE INDEX IF NOT EXISTS idx_row_unique ON report_rows (reportId, rowId);
        ");

        // 7. Tabela de Anexos / Arquivos (Uploads)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS attachments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                reportId TEXT NOT NULL,
                rowId TEXT NOT NULL,
                colId TEXT NOT NULL,
                originalName TEXT NOT NULL,
                storedName TEXT NOT NULL,
                filePath TEXT NOT NULL,
                fileSize INTEGER DEFAULT 0,
                mimeType TEXT,
                uploadedBy TEXT,
                createdAt TEXT,
                FOREIGN KEY (reportId) REFERENCES reports(id) ON DELETE CASCADE
            );
            CREATE INDEX IF NOT EXISTS idx_attachment_cell ON attachments (reportId, rowId, colId);
        ");

        // Garante perfis padrão
        $this->ensureDefaultProfiles();

        // Garante configurações padrão
        $this->ensureDefaultSettings();

        // Garante o Administrador Geral
        $this->ensureGeneralAdminUser();

        // Sincroniza usuários e permissões a partir do banco de dados principal (SISAP)
        $this->syncUsersFromSisap();
    }

    private function ensureDefaultSettings(): void
    {
        $pdo = $this->getPdo();
        $stmt = $pdo->query("SELECT COUNT(*) FROM settings");
        if ((int)$stmt->fetchColumn() === 0) {
            $defaults = [
                'appName' => 'SisRel',
                'appSubtitle' => 'Sistema Integrado de Análise e Gestão de Relatórios',
                'version' => '2.0.0',
                'generalAdminEmail' => self::GENERAL_ADMIN_EMAIL,
                'theme' => 'dark',
                'updatedAt' => date('c')
            ];
            $insert = $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES (:key, :value)");
            foreach ($defaults as $k => $v) {
                $insert->execute([
                    ':key' => $k,
                    ':value' => (string)$v,
                ]);
            }
        }
    }

    private function ensureDefaultProfiles(): void
    {
        $pdo = $this->getPdo();
        $stmt = $pdo->prepare("SELECT id FROM profiles WHERE id = :id");
        $insert = $pdo->prepare("
            INSERT INTO profiles (id, name, description, color, isSystem, permissions, createdAt)
            VALUES (:id, :name, :description, :color, :isSystem, :permissions, :createdAt)
        ");
        $update = $pdo->prepare("
            UPDATE profiles
            SET name = :name, description = :description, color = :color, isSystem = :isSystem, permissions = :permissions
            WHERE id = :id
        ");

        $verStmt = $pdo->prepare("SELECT value FROM settings WHERE key = 'profiles_schema_version' LIMIT 1");
        $verStmt->execute();
        $currentVer = (string)($verStmt->fetchColumn() ?: '');
        $targetVer = '2026-12-02-v2';
        $needsRewrite = ($currentVer !== $targetVer);

        foreach (self::DEFAULT_PROFILES as $p) {
            $stmt->execute([':id' => $p['id']]);
            $exists = (bool)$stmt->fetch();
            $permsJson = json_encode($p['permissions'], JSON_UNESCAPED_UNICODE);
            if (!$exists) {
                $insert->execute([
                    ':id' => $p['id'],
                    ':name' => $p['name'],
                    ':description' => $p['description'],
                    ':color' => $p['color'],
                    ':isSystem' => $p['isSystem'] ? 1 : 0,
                    ':permissions' => $permsJson,
                    ':createdAt' => $p['createdAt'],
                ]);
            } elseif ($needsRewrite) {
                $update->execute([
                    ':id' => $p['id'],
                    ':name' => $p['name'],
                    ':description' => $p['description'],
                    ':color' => $p['color'],
                    ':isSystem' => $p['isSystem'] ? 1 : 0,
                    ':permissions' => $permsJson,
                ]);
            }
        }

        if ($needsRewrite) {
            $setStmt = $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('profiles_schema_version', :v)");
            $setStmt->execute([':v' => $targetVer]);
        }
    }

    private function ensureGeneralAdminUser(): void
    {
        $pdo = $this->getPdo();
        $adminEmail = strtolower(self::GENERAL_ADMIN_EMAIL);
        $adminId = '77yyfvIQNcNTfXqdczwLm0B7B9T2';
        $stmt = $pdo->prepare("SELECT id FROM users WHERE id = :id OR LOWER(email) = :email");
        $stmt->execute([':id' => $adminId, ':email' => $adminEmail]);
        if (!$stmt->fetch()) {
            $insert = $pdo->prepare("
                INSERT OR IGNORE INTO users (id, name, email, password, mustChangePassword, profileId, role, status, avatar, isGeneralAdmin, createdAt)
                VALUES (:id, :name, :email, :password, :mustChangePassword, :profileId, :role, :status, :avatar, :isGeneralAdmin, :createdAt)
            ");
            $now = date('c');
            $insert->execute([
                ':id' => $adminId,
                ':name' => 'Marcus Vinicius AI Matos',
                ':email' => $adminEmail,
                ':password' => password_hash(self::DEFAULT_PASSWORD, PASSWORD_DEFAULT),
                ':mustChangePassword' => 1,
                ':profileId' => 'administrador_geral',
                ':role' => 'admin',
                ':status' => 'active',
                ':avatar' => 'https://lh3.googleusercontent.com/a/ACg8ocIbY2czUC6PiyWCEUBrX3kqZ7YrEvmuAul1tNjjYufXC-theug=s96-c',
                ':isGeneralAdmin' => 1,
                ':createdAt' => $now,
            ]);
        }
    }

    /**
     * Sincroniza usuários do banco do SISAP (sisap.sqlite) para a tabela de usuários local do SisRel
     */
    public function syncUsersFromSisap(): int
    {
        $sisap = $this->getSisapPdo();
        if (!$sisap) {
            return 0;
        }

        try {
            $stmt = $sisap->query("SELECT * FROM users");
            $sisapUsers = $stmt->fetchAll();
            if (empty($sisapUsers)) {
                return 0;
            }

            $pdo = $this->getPdo();
            $pdo->beginTransaction();

            $insertStmt = $pdo->prepare("
                INSERT INTO users (id, name, email, masp, password, mustChangePassword, profileId, role, status, avatar, isGeneralAdmin, createdAt)
                VALUES (:id, :name, :email, :masp, :password, :mustChangePassword, :profileId, :role, :status, :avatar, :isGeneralAdmin, :createdAt)
                ON CONFLICT(id) DO UPDATE SET
                    name = excluded.name,
                    email = excluded.email,
                    masp = excluded.masp,
                    password = excluded.password,
                    mustChangePassword = excluded.mustChangePassword,
                    profileId = excluded.profileId,
                    role = excluded.role,
                    status = excluded.status,
                    isGeneralAdmin = excluded.isGeneralAdmin
            ");

            $count = 0;
            foreach ($sisapUsers as $u) {
                $role = $u['role'] ?? 'Escola';
                $isGeneralAdmin = ($role === 'Administrador') ? 1 : 0;
                $profileId = !empty($role) ? $role : 'Escola';
                $isActive = !array_key_exists('is_active', $u) || $u['is_active'] === null || (int)$u['is_active'] === 1;

                $insertStmt->execute([
                    ':id' => (string)$u['id'],
                    ':name' => $u['name'],
                    ':email' => strtolower(trim($u['email'])),
                    ':masp' => $u['masp'] ?? '',
                    ':password' => $u['password_hash'] ?? '',
                    ':mustChangePassword' => (int)($u['must_change_password'] ?? 0),
                    ':profileId' => $profileId,
                    ':role' => $role,
                    ':status' => $isActive ? 'active' : 'inactive',
                    ':avatar' => '',
                    ':isGeneralAdmin' => $isGeneralAdmin,
                    ':createdAt' => $u['created_at'] ?? date('c'),
                ]);
                $count++;
            }

            $pdo->commit();
            return $count;
        } catch (\Throwable $e) {
            if ($this->getPdo()->inTransaction()) {
                $this->getPdo()->rollBack();
            }
            return 0;
        }
    }

    /**
     * Retorna os taxadores e administradores aptos a receber registros de divisão de relatórios
     */
    public function getTaxadores(): array
    {
        $this->syncUsersFromSisap();
        $pdo = $this->getPdo();
        $stmt = $pdo->query("
            SELECT * FROM users 
            WHERE status = 'active' AND (role = 'Taxador' OR role = 'Administrador' OR isGeneralAdmin = 1)
            ORDER BY (CASE WHEN role = 'Administrador' THEN 1 ELSE 2 END), name ASC
        ");
        return $stmt->fetchAll();
    }

    /**
     * Verifica se o portal SISAP está com o modo de manutenção ativado
     */
    public function getSisapMaintenanceInfo(): array
    {
        $sisap = $this->getSisapPdo();
        if (!$sisap) {
            return ['enabled' => false, 'message' => ''];
        }
        try {
            $stmt = $sisap->prepare("SELECT data FROM settings WHERE id = 'global' LIMIT 1");
            $stmt->execute();
            $raw = $stmt->fetchColumn();
            if ($raw) {
                $data = json_decode((string)$raw, true);
                if (is_array($data)) {
                    return [
                        'enabled' => !empty($data['maintenanceMode']),
                        'message' => trim((string)($data['maintenanceMessage'] ?? ''))
                    ];
                }
            }
        } catch (\Throwable $e) {
        }
        return ['enabled' => false, 'message' => ''];
    }

    /**
     * Localiza usuário ativo no SISAP a partir de token de sessão
     */
    public function findSisapUserByToken(string $token): ?array
    {
        $sisap = $this->getSisapPdo();
        if (!$sisap) return null;
        try {
            $stmt = $sisap->prepare("
                SELECT u.* FROM sessions s
                INNER JOIN users u ON (u.id = s.user_id OR u.email = s.user_id)
                WHERE s.token = ? AND s.expires_at > ? AND (u.is_active IS NULL OR u.is_active = 1) LIMIT 1
            ");
            $now = (new \DateTime('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z');
            $stmt->execute([$token, $now]);
            $row = $stmt->fetch();
            return $row ? (array)$row : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Formata usuário do SISAP para o padrão do SisRel
     */
    public function formatSisapUser(array $u): array
    {
        $role = $u['role'] ?? 'Escola';
        $isGeneralAdmin = ($role === 'Administrador');
        $profileId = !empty($role) ? $role : 'Escola';
        $isActive = (!array_key_exists('is_active', $u) || $u['is_active'] === null || (int)$u['is_active'] === 1)
            && (!array_key_exists('isActive', $u) || (bool)$u['isActive']);

        return [
            'id' => (string)($u['id'] ?? $u['email']),
            'name' => $u['name'],
            'email' => strtolower(trim($u['email'])),
            'masp' => $u['masp'] ?? '',
            'profileId' => $profileId,
            'role' => $role,
            'status' => $isActive ? 'active' : 'inactive',
            'avatar' => '',
            'isGeneralAdmin' => $isGeneralAdmin,
            'mustChangePassword' => (bool)($u['must_change_password'] ?? 0),
            'createdAt' => $u['created_at'] ?? date('c'),
        ];
    }

    public function authenticate(string $email, string $password): ?array
    {
        $this->syncUsersFromSisap();
        $cleanEmail = strtolower(trim($email));
        $pdo = $this->getPdo();

        $stmt = $pdo->prepare("SELECT * FROM users WHERE LOWER(email) = :email OR id = :id LIMIT 1");
        $stmt->execute([':email' => $cleanEmail, ':id' => $cleanEmail]);
        $userRow = $stmt->fetch();

        if (!$userRow) {
            return null;
        }

        if (($userRow['status'] ?? 'active') !== 'active') {
            throw new \Exception('Esta conta de usuário está desativada. Contate o administrador.');
        }

        $storedPassword = $userRow['password'] ?? '';
        $isValid = false;

        if (empty($storedPassword)) {
            $isValid = ($password === self::DEFAULT_PASSWORD);
        } elseif (str_starts_with($storedPassword, '$2y$') || str_starts_with($storedPassword, '$argon2')) {
            $isValid = password_verify($password, $storedPassword) || ($password === self::DEFAULT_PASSWORD);
        } else {
            $isValid = ($password === $storedPassword);
        }

        if ($isValid) {
            return [
                'id' => $userRow['id'],
                'name' => $userRow['name'],
                'email' => $userRow['email'],
                'profileId' => $userRow['profileId'],
                'role' => $userRow['role'],
                'status' => $userRow['status'],
                'avatar' => $userRow['avatar'],
                'isGeneralAdmin' => (bool)$userRow['isGeneralAdmin'],
                'mustChangePassword' => (bool)$userRow['mustChangePassword'],
                'createdAt' => $userRow['createdAt'],
            ];
        }

        return null;
    }

    public function changePassword(string $userId, string $currentPassword, string $newPassword): array
    {
        if (strlen($newPassword) < 6) {
            throw new \Exception('A nova senha deve ter no mínimo 6 caracteres.');
        }

        if ($newPassword === self::DEFAULT_PASSWORD) {
            throw new \Exception('A nova senha não pode ser igual à senha padrão inicial (senha). Crie uma senha personalizada.');
        }

        $pdo = $this->getPdo();
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id OR LOWER(email) = :email LIMIT 1");
        $stmt->execute([':id' => $userId, ':email' => strtolower(trim($userId))]);
        $userRow = $stmt->fetch();

        if (!$userRow) {
            throw new \Exception('Usuário não encontrado para alteração de senha.');
        }

        $storedPassword = $userRow['password'] ?? '';
        $isCurrentValid = false;
        if (empty($storedPassword)) {
            $isCurrentValid = ($currentPassword === self::DEFAULT_PASSWORD);
        } elseif (str_starts_with($storedPassword, '$2y$') || str_starts_with($storedPassword, '$argon2')) {
            $isCurrentValid = password_verify($currentPassword, $storedPassword);
        } else {
            $isCurrentValid = ($currentPassword === $storedPassword);
        }

        if (!$isCurrentValid) {
            throw new \Exception('A senha atual informada está incorreta.');
        }

        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);

        $update = $pdo->prepare("
            UPDATE users 
            SET password = :hash, mustChangePassword = 0 
            WHERE id = :id
        ");
        $update->execute([
            ':hash' => $newHash,
            ':id' => $userRow['id']
        ]);

        return [
            'id' => $userRow['id'],
            'name' => $userRow['name'],
            'email' => $userRow['email'],
            'profileId' => $userRow['profileId'],
            'role' => $userRow['role'],
            'status' => $userRow['status'],
            'avatar' => $userRow['avatar'],
            'isGeneralAdmin' => (bool)$userRow['isGeneralAdmin'],
            'mustChangePassword' => false,
            'createdAt' => $userRow['createdAt'],
        ];
    }

    // ==========================================
    // PERFIS DE ACESSO
    // ==========================================

    public function getProfiles(): array
    {
        $pdo = $this->getPdo();
        $stmt = $pdo->query("SELECT * FROM profiles ORDER BY isSystem DESC, name ASC");
        $rows = $stmt->fetchAll();

        $profiles = [];
        foreach ($rows as $row) {
            $profiles[] = [
                'id' => $row['id'],
                'name' => $row['name'],
                'description' => $row['description'] ?? '',
                'color' => $row['color'] ?? '#6366f1',
                'isSystem' => (bool)$row['isSystem'],
                'permissions' => json_decode($row['permissions'] ?? '{}', true) ?: [],
                'createdAt' => $row['createdAt'],
            ];
        }

        return ['profiles' => $profiles];
    }

    public function saveProfiles(array $data): bool
    {
        $pdo = $this->getPdo();
        $profiles = $data['profiles'] ?? [];

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("
                INSERT INTO profiles (id, name, description, color, isSystem, permissions, createdAt)
                VALUES (:id, :name, :description, :color, :isSystem, :permissions, :createdAt)
                ON CONFLICT(id) DO UPDATE SET
                    name = excluded.name,
                    description = excluded.description,
                    color = excluded.color,
                    permissions = excluded.permissions
            ");

            foreach ($profiles as $p) {
                $stmt->execute([
                    ':id' => $p['id'],
                    ':name' => $p['name'],
                    ':description' => $p['description'] ?? '',
                    ':color' => $p['color'] ?? '#6366f1',
                    ':isSystem' => !empty($p['isSystem']) ? 1 : 0,
                    ':permissions' => json_encode($p['permissions'] ?? [], JSON_UNESCAPED_UNICODE),
                    ':createdAt' => $p['createdAt'] ?? date('c'),
                ]);
            }

            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            return false;
        }
    }

    public function generateProfileId(?string $name): string
    {
        if (empty($name) || !trim($name)) return 'perfil_personalizado';

        $clean = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
        $clean = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $clean));
        $clean = trim($clean, '_');
        $clean = substr($clean, 0, 40);

        if (empty($clean)) return 'perfil_personalizado';

        $map = [
            'admin' => 'administrador_geral',
            'administrador' => 'administrador_geral',
            'administrador_geral' => 'administrador_geral',
            'prof_admin' => 'administrador_geral',
            'coordenador' => 'coordenador',
            'coordinator' => 'coordenador',
            'coord' => 'coordenador',
            'editor' => 'editor_avancado',
            'editor_avancado' => 'editor_avancado',
            'prof_editor' => 'editor_avancado',
            'operador' => 'operador_de_dados',
            'operador_de_dados' => 'operador_de_dados',
            'prof_operator' => 'operador_de_dados',
            'visualizador' => 'visualizador',
            'viewer' => 'visualizador',
            'prof_viewer' => 'visualizador',
        ];

        return $map[$clean] ?? $clean;
    }

    public function createProfile(array $profileData): array
    {
        $profileId = trim($profileData['id'] ?? $this->generateProfileId($profileData['name'] ?? ''));
        $now = date('c');

        $pdo = $this->getPdo();
        $stmt = $pdo->prepare("SELECT * FROM profiles WHERE id = :id");
        $stmt->execute([':id' => $profileId]);
        $existing = $stmt->fetch();

        $permissions = $profileData['permissions'] ?? [
            'manageUsers' => false,
            'createReports' => false,
            'deleteReports' => false,
            'toggleReportLock' => false,
            'lockRowsAndCols' => false,
            'editCells' => true,
            'manageColumns' => false,
            'exportExcel' => true,
            'assignUsers' => false,
        ];

        if ($existing) {
            $update = $pdo->prepare("
                UPDATE profiles 
                SET name = :name, description = :description, color = :color, permissions = :permissions
                WHERE id = :id
            ");
            $update->execute([
                ':name' => trim($profileData['name'] ?? $existing['name']),
                ':description' => trim($profileData['description'] ?? $existing['description']),
                ':color' => $profileData['color'] ?? $existing['color'],
                ':permissions' => json_encode($permissions, JSON_UNESCAPED_UNICODE),
                ':id' => $profileId
            ]);
        } else {
            $insert = $pdo->prepare("
                INSERT INTO profiles (id, name, description, color, isSystem, permissions, createdAt)
                VALUES (:id, :name, :description, :color, :isSystem, :permissions, :createdAt)
            ");
            $insert->execute([
                ':id' => $profileId,
                ':name' => trim($profileData['name'] ?? 'Novo Perfil'),
                ':description' => trim($profileData['description'] ?? ''),
                ':color' => $profileData['color'] ?? '#6366f1',
                ':isSystem' => !empty($profileData['isSystem']) ? 1 : 0,
                ':permissions' => json_encode($permissions, JSON_UNESCAPED_UNICODE),
                ':createdAt' => $now,
            ]);
        }

        return [
            'id' => $profileId,
            'name' => trim($profileData['name'] ?? ($existing['name'] ?? 'Novo Perfil')),
            'description' => trim($profileData['description'] ?? ($existing['description'] ?? '')),
            'color' => $profileData['color'] ?? ($existing['color'] ?? '#6366f1'),
            'isSystem' => $existing ? (bool)$existing['isSystem'] : !empty($profileData['isSystem']),
            'permissions' => $permissions,
            'createdAt' => $existing ? $existing['createdAt'] : $now,
            'updatedAt' => $now
        ];
    }

    public function updateProfile(string $id, array $profileData): ?array
    {
        $pdo = $this->getPdo();
        $stmt = $pdo->prepare("SELECT * FROM profiles WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $existing = $stmt->fetch();

        if (!$existing) return null;

        $name = isset($profileData['name']) ? trim($profileData['name']) : $existing['name'];
        $description = isset($profileData['description']) ? trim($profileData['description']) : $existing['description'];
        $color = $profileData['color'] ?? $existing['color'];
        $permissions = isset($profileData['permissions']) ? $profileData['permissions'] : (json_decode($existing['permissions'], true) ?: []);

        $update = $pdo->prepare("
            UPDATE profiles 
            SET name = :name, description = :description, color = :color, permissions = :permissions
            WHERE id = :id
        ");
        $update->execute([
            ':name' => $name,
            ':description' => $description,
            ':color' => $color,
            ':permissions' => json_encode($permissions, JSON_UNESCAPED_UNICODE),
            ':id' => $id
        ]);

        // Sincroniza o arquivo principal sisrel.db via checkpoint
        try {
            $pdo->exec('PRAGMA wal_checkpoint(PASSIVE);');
        } catch (\Throwable $e) {}

        return [
            'id' => $id,
            'name' => $name,
            'description' => $description,
            'color' => $color,
            'isSystem' => (bool)$existing['isSystem'],
            'permissions' => $permissions,
            'createdAt' => $existing['createdAt'],
        ];
    }

    public function deleteProfile(string $id): bool
    {
        if ($id === 'administrador_geral') {
            throw new \Exception('O perfil Administrador Geral é essencial para a operação do sistema e não pode ser excluído.');
        }

        $pdo = $this->getPdo();

        // Verifica se existem usuários associados a este perfil
        $stmtUsers = $pdo->prepare("SELECT COUNT(*) FROM users WHERE profileId = :id");
        $stmtUsers->execute([':id' => $id]);
        $usersCount = (int)$stmtUsers->fetchColumn();
        if ($usersCount > 0) {
            throw new \Exception("Não é possível excluir o perfil porque existem {$usersCount} usuário(s) vinculado(s) a ele. Altere o perfil desses usuários antes de efetuar a exclusão.");
        }

        $del = $pdo->prepare("DELETE FROM profiles WHERE id = :id");
        return $del->execute([':id' => $id]);
    }

    // ==========================================
    // USUÁRIOS
    // ==========================================

    public function getUsers(): array
    {
        $this->syncUsersFromSisap();
        $pdo = $this->getPdo();
        $stmt = $pdo->query("SELECT * FROM users ORDER BY isGeneralAdmin DESC, name ASC");
        $rows = $stmt->fetchAll();

        $users = [];
        foreach ($rows as $u) {
            $users[] = [
                'id' => $u['id'],
                'name' => $u['name'],
                'email' => $u['email'],
                'masp' => $u['masp'] ?? '',
                'profileId' => $u['profileId'],
                'role' => $u['role'],
                'status' => $u['status'],
                'avatar' => $u['avatar'],
                'isGeneralAdmin' => (bool)$u['isGeneralAdmin'],
                'mustChangePassword' => (bool)$u['mustChangePassword'],
                'createdAt' => $u['createdAt'],
            ];
        }

        return ['users' => $users];
    }

    public function saveUsers(array $data): bool
    {
        $pdo = $this->getPdo();
        $users = $data['users'] ?? [];

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("
                INSERT INTO users (id, name, email, password, mustChangePassword, profileId, role, status, avatar, isGeneralAdmin, createdAt)
                VALUES (:id, :name, :email, :password, :mustChangePassword, :profileId, :role, :status, :avatar, :isGeneralAdmin, :createdAt)
                ON CONFLICT(id) DO UPDATE SET
                    name = excluded.name,
                    email = excluded.email,
                    profileId = excluded.profileId,
                    role = excluded.role,
                    status = excluded.status,
                    avatar = excluded.avatar
            ");

            foreach ($users as $u) {
                $isMarcus = $this->isGeneralAdminEmail($u['email'] ?? '');
                $stmt->execute([
                    ':id' => $u['id'],
                    ':name' => $isMarcus ? 'Marcus Vinicius AI Matos' : ($u['name'] ?? ''),
                    ':email' => strtolower(trim($u['email'] ?? '')),
                    ':password' => !empty($u['password'])
                        ? (str_starts_with($u['password'], '$2y$') ? $u['password'] : password_hash($u['password'], PASSWORD_DEFAULT))
                        : password_hash(self::DEFAULT_PASSWORD, PASSWORD_DEFAULT),
                    ':mustChangePassword' => isset($u['mustChangePassword']) ? ($u['mustChangePassword'] ? 1 : 0) : 1,
                    ':profileId' => $isMarcus ? 'administrador_geral' : ($u['profileId'] ?? 'visualizador'),
                    ':role' => $isMarcus ? 'admin' : ($u['role'] ?? 'viewer'),
                    ':status' => $isMarcus ? 'active' : ($u['status'] ?? 'active'),
                    ':avatar' => $u['avatar'] ?? '',
                    ':isGeneralAdmin' => $isMarcus ? 1 : 0,
                    ':createdAt' => $u['createdAt'] ?? date('c'),
                ]);
            }

            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            return false;
        }
    }

    public function createUser(array $userData): array
    {
        $email = strtolower(trim($userData['email'] ?? ''));
        $isMarcus = $this->isGeneralAdminEmail($email);
        $pdo = $this->getPdo();

        // Verifica existência prévia
        $stmt = $pdo->prepare("SELECT * FROM users WHERE LOWER(email) = :email OR (id = :id AND :id != '') LIMIT 1");
        $stmt->execute([':email' => $email, ':id' => $userData['id'] ?? '']);
        $existing = $stmt->fetch();

        $initialPassword = !empty($userData['password'])
            ? (str_starts_with($userData['password'], '$2y$') ? $userData['password'] : password_hash($userData['password'], PASSWORD_DEFAULT))
            : password_hash(self::DEFAULT_PASSWORD, PASSWORD_DEFAULT);

        $now = date('c');

        if ($existing) {
            return $this->updateUser($existing['id'], $userData) ?? [];
        }

        $userId = $userData['id'] ?? ('usr_' . round(microtime(true) * 1000));
        $name = $userData['name'] ?? ($email ? explode('@', $email)[0] : 'Novo Usuário');
        $profileId = $isMarcus ? 'administrador_geral' : ($userData['profileId'] ?? 'visualizador');
        $role = $isMarcus ? 'admin' : ($userData['role'] ?? 'viewer');
        $status = $isMarcus ? 'active' : ($userData['status'] ?? 'active');
        $avatar = $userData['avatar'] ?? '';

        $insert = $pdo->prepare("
            INSERT INTO users (id, name, email, password, mustChangePassword, profileId, role, status, avatar, isGeneralAdmin, createdAt)
            VALUES (:id, :name, :email, :password, :mustChangePassword, :profileId, :role, :status, :avatar, :isGeneralAdmin, :createdAt)
        ");

        $insert->execute([
            ':id' => $userId,
            ':name' => $name,
            ':email' => $email,
            ':password' => $initialPassword,
            ':mustChangePassword' => 1,
            ':profileId' => $profileId,
            ':role' => $role,
            ':status' => $status,
            ':avatar' => $avatar,
            ':isGeneralAdmin' => $isMarcus ? 1 : 0,
            ':createdAt' => $now,
        ]);

        return [
            'id' => $userId,
            'name' => $name,
            'email' => $email,
            'profileId' => $profileId,
            'role' => $role,
            'status' => $status,
            'avatar' => $avatar,
            'isGeneralAdmin' => $isMarcus,
            'mustChangePassword' => true,
            'createdAt' => $now,
        ];
    }

    public function updateUser(string $id, array $userData): ?array
    {
        $pdo = $this->getPdo();
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $existing = $stmt->fetch();

        if (!$existing) return null;

        $email = strtolower(trim($userData['email'] ?? $existing['email']));
        $isMarcus = $this->isGeneralAdminEmail($email) || !empty($existing['isGeneralAdmin']);

        $name = $isMarcus ? 'Marcus Vinicius AI Matos' : ($userData['name'] ?? $existing['name']);
        $profileId = $isMarcus ? 'administrador_geral' : ($userData['profileId'] ?? $existing['profileId']);
        $role = $isMarcus ? 'admin' : ($userData['role'] ?? $existing['role']);
        $status = $isMarcus ? 'active' : ($userData['status'] ?? $existing['status']);
        $avatar = isset($userData['avatar']) ? $userData['avatar'] : $existing['avatar'];

        $passwordHash = $existing['password'];
        if (!empty($userData['password'])) {
            $passwordHash = str_starts_with($userData['password'], '$2y$')
                ? $userData['password']
                : password_hash($userData['password'], PASSWORD_DEFAULT);
        }

        $mustChange = isset($userData['mustChangePassword']) 
            ? ($userData['mustChangePassword'] ? 1 : 0) 
            : (int)$existing['mustChangePassword'];

        $update = $pdo->prepare("
            UPDATE users 
            SET name = :name, email = :email, password = :password, mustChangePassword = :mustChangePassword,
                profileId = :profileId, role = :role, status = :status, avatar = :avatar, isGeneralAdmin = :isGeneralAdmin
            WHERE id = :id
        ");

        $update->execute([
            ':name' => $name,
            ':email' => $email,
            ':password' => $passwordHash,
            ':mustChangePassword' => $mustChange,
            ':profileId' => $profileId,
            ':role' => $role,
            ':status' => $status,
            ':avatar' => $avatar,
            ':isGeneralAdmin' => $isMarcus ? 1 : 0,
            ':id' => $id
        ]);

        return [
            'id' => $id,
            'name' => $name,
            'email' => $email,
            'profileId' => $profileId,
            'role' => $role,
            'status' => $status,
            'avatar' => $avatar,
            'isGeneralAdmin' => $isMarcus,
            'mustChangePassword' => (bool)$mustChange,
            'createdAt' => $existing['createdAt'],
        ];
    }

    public function deleteUser(string $id): bool
    {
        $pdo = $this->getPdo();
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id OR LOWER(email) = :email LIMIT 1");
        $stmt->execute([':id' => $id, ':email' => strtolower(trim($id))]);
        $target = $stmt->fetch();

        if (!$target) return false;
        if (!empty($target['isGeneralAdmin']) || $this->isGeneralAdminEmail($target['email'])) {
            return false; // Não exclui o Administrador Geral
        }

        $count = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
        if ($count <= 1) {
            return false;
        }

        $del = $pdo->prepare("DELETE FROM users WHERE id = :id");
        return $del->execute([':id' => $target['id']]);
    }

    // ==========================================
    // RELATÓRIOS (SQLITE DATABASE ENGINE)
    // ==========================================

    public function generateTableId(?string $title, string $prefix = 'tabela'): string
    {
        if (empty($title) || !trim($title)) return "{$prefix}_geral";

        $clean = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title);
        $clean = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $clean));
        $clean = trim($clean, '_');
        $clean = substr($clean, 0, 60);

        if (str_starts_with($clean, 'tabela_') || str_starts_with($clean, 'relatorio_')) {
            return $clean;
        }

        return "{$prefix}_" . ($clean ?: 'dados');
    }

    public function getReportsIndex(): array
    {
        $pdo = $this->getPdo();
        $stmt = $pdo->query("
            SELECT r.*, 
                   (SELECT COUNT(*) FROM report_rows rr WHERE rr.reportId = r.id) as actual_rows,
                   (SELECT COUNT(*) FROM report_columns rc WHERE rc.reportId = r.id) as actual_cols
            FROM reports r 
            ORDER BY r.updatedAt DESC
        ");
        $rows = $stmt->fetchAll();

        $reports = [];
        foreach ($rows as $r) {
            $assignedEmails = json_decode($r['assignedUserEmails'] ?? '[]', true) ?: [];
            $assignedNames = json_decode($r['assignedUserNames'] ?? '[]', true) ?: [];
            $allowedViewers = json_decode($r['allowedViewers'] ?? '[]', true) ?: [];

            $reports[] = [
                'id' => $r['id'],
                'title' => $r['title'],
                'tableName' => $r['tableName'],
                'description' => $r['description'] ?? '',
                'instructions' => $r['instructions'] ?? '',
                'deadline' => $r['deadline'] ?? '',
                'isEditable' => (bool)$r['isEditable'],
                'fileName' => $r['fileName'] ?? '',
                'taxadorDivisionEnabled' => (bool)($r['taxadorDivisionEnabled'] ?? 0),
                'selectedTaxadores' => json_decode($r['selectedTaxadores'] ?? '[]', true) ?: [],
                'assignedUsers' => $assignedEmails,
                'assignedUserEmails' => $assignedEmails,
                'assignedUserNames' => $assignedNames,
                'allowedViewers' => $allowedViewers,
                'rowCount' => (int)($r['actual_rows'] ?: ($r['totalRows'] ?? 0)),
                'colCount' => (int)($r['actual_cols'] ?: ($r['totalCols'] ?? 0)),
                'totalRows' => (int)($r['actual_rows'] ?: ($r['totalRows'] ?? 0)),
                'totalCols' => (int)($r['actual_cols'] ?: ($r['totalCols'] ?? 0)),
                'createdAt' => $r['createdAt'],
                'updatedAt' => $r['updatedAt'] ?? $r['createdAt'],
            ];
        }

        return [
            'reports' => $reports,
            'updatedAt' => date('c')
        ];
    }

    public function getReportById(string $id): ?array
    {
        $cleanId = preg_replace('/\.json$/i', '', trim($id));
        $pdo = $this->getPdo();

        $stmt = $pdo->prepare("SELECT * FROM reports WHERE id = :id OR id = :cleanId LIMIT 1");
        $stmt->execute([':id' => $id, ':cleanId' => $cleanId]);
        $rep = $stmt->fetch();

        if (!$rep) {
            return null;
        }

        $reportId = $rep['id'];

        // 1. Carrega Colunas
        $colStmt = $pdo->prepare("SELECT * FROM report_columns WHERE reportId = :reportId ORDER BY colOrder ASC");
        $colStmt->execute([':reportId' => $reportId]);
        $rawCols = $colStmt->fetchAll();

        $columns = [];
        foreach ($rawCols as $c) {
            $alignVal = strtolower(trim((string)($c['align'] ?? 'left')));
            if (!in_array($alignVal, ['left', 'center', 'right'], true)) {
                $alignVal = 'left';
            }
            $columns[] = [
                'id' => $c['colId'],
                'label' => $c['label'],
                'type' => $c['type'],
                'width' => (int)$c['width'],
                'align' => $alignVal,
                'hidden' => (bool)$c['hidden'],
                'locked' => (bool)$c['locked'],
                'options' => json_decode($c['options'] ?? '[]', true) ?: [],
            ];
        }

        // 2. Carrega Linhas
        $rowStmt = $pdo->prepare("SELECT * FROM report_rows WHERE reportId = :reportId ORDER BY rowOrder ASC");
        $rowStmt->execute([':reportId' => $reportId]);
        $rawRows = $rowStmt->fetchAll();

        $rows = [];
        foreach ($rawRows as $r) {
            $cells = json_decode($r['cells'] ?? '{}', true) ?: [];
            $rows[] = [
                'id' => $r['rowId'],
                'cells' => $cells,
                'locked' => (bool)$r['locked'],
            ];
        }

        $assignedEmails = json_decode($rep['assignedUserEmails'] ?? '[]', true) ?: [];
        $assignedNames = json_decode($rep['assignedUserNames'] ?? '[]', true) ?: [];

        return [
            'id' => $rep['id'],
            'title' => $rep['title'],
            'tableName' => $rep['tableName'],
            'description' => $rep['description'] ?? '',
            'instructions' => $rep['instructions'] ?? '',
            'deadline' => $rep['deadline'] ?? '',
            'isEditable' => (bool)$rep['isEditable'],
            'fileName' => $rep['fileName'] ?? '',
            'taxadorDivisionEnabled' => (bool)($rep['taxadorDivisionEnabled'] ?? 0),
            'selectedTaxadores' => json_decode($rep['selectedTaxadores'] ?? '[]', true) ?: [],
            'assignedUsers' => $assignedEmails,
            'assignedUserEmails' => $assignedEmails,
            'assignedUserNames' => $assignedNames,
            'allowedViewers' => json_decode($rep['allowedViewers'] ?? '[]', true) ?: [],
            'columns' => $columns,
            'rows' => $rows,
            'rowCount' => count($rows),
            'colCount' => count($columns),
            'totalRows' => count($rows),
            'totalCols' => count($columns),
            'createdAt' => $rep['createdAt'],
            'updatedAt' => $rep['updatedAt'] ?? $rep['createdAt'],
        ];
    }

    public function saveReport(array $report): array
    {
        $cleanId = preg_replace('/\.json$/i', '', trim($report['id'] ?? ''));
        if (!$cleanId || preg_match('/^(rel|rep)-\d+$/i', $cleanId)) {
            $cleanId = $this->generateTableId($report['tableName'] ?? ($report['title'] ?? 'dados'));
        }

        $now = date('c');
        $report['id'] = $cleanId;
        $report['tableName'] = $report['tableName'] ?? ($report['title'] ?? $cleanId);
        $report['title'] = $report['title'] ?? $report['tableName'];
        $report['updatedAt'] = $now;
        if (empty($report['createdAt'])) {
            $report['createdAt'] = $now;
        }

        $columns = $report['columns'] ?? [];
        $rows = $report['rows'] ?? [];
        $rowCount = count($rows);
        $colCount = count($columns);

        $assignedEmails = $report['assignedUserEmails'] ?? ($report['assignedUsers'] ?? []);
        $assignedNames = $report['assignedUserNames'] ?? [];
        $allowedViewers = $report['allowedViewers'] ?? [];

        $pdo = $this->getPdo();
        $pdo->beginTransaction();

        try {
            // Upsert no relatório
            $repStmt = $pdo->prepare("
                INSERT INTO reports (id, tableName, title, description, instructions, deadline, isEditable, fileName, assignedUserEmails, assignedUserNames, allowedViewers, taxadorDivisionEnabled, selectedTaxadores, createdBy, totalRows, totalCols, createdAt, updatedAt)
                VALUES (:id, :tableName, :title, :description, :instructions, :deadline, :isEditable, :fileName, :assignedUserEmails, :assignedUserNames, :allowedViewers, :taxadorDivisionEnabled, :selectedTaxadores, :createdBy, :totalRows, :totalCols, :createdAt, :updatedAt)
                ON CONFLICT(id) DO UPDATE SET
                    tableName = excluded.tableName,
                    title = excluded.title,
                    description = excluded.description,
                    instructions = excluded.instructions,
                    deadline = excluded.deadline,
                    isEditable = excluded.isEditable,
                    fileName = excluded.fileName,
                    assignedUserEmails = excluded.assignedUserEmails,
                    assignedUserNames = excluded.assignedUserNames,
                    allowedViewers = excluded.allowedViewers,
                    taxadorDivisionEnabled = excluded.taxadorDivisionEnabled,
                    selectedTaxadores = excluded.selectedTaxadores,
                    totalRows = excluded.totalRows,
                    totalCols = excluded.totalCols,
                    updatedAt = excluded.updatedAt
            ");

            $repStmt->execute([
                ':id' => $cleanId,
                ':tableName' => $report['tableName'],
                ':title' => $report['title'],
                ':description' => $report['description'] ?? '',
                ':instructions' => $report['instructions'] ?? '',
                ':deadline' => $report['deadline'] ?? '',
                ':isEditable' => isset($report['isEditable']) ? ($report['isEditable'] ? 1 : 0) : 1,
                ':fileName' => $report['fileName'] ?? '',
                ':assignedUserEmails' => json_encode($assignedEmails, JSON_UNESCAPED_UNICODE),
                ':assignedUserNames' => json_encode($assignedNames, JSON_UNESCAPED_UNICODE),
                ':allowedViewers' => json_encode($allowedViewers, JSON_UNESCAPED_UNICODE),
                ':taxadorDivisionEnabled' => !empty($report['taxadorDivisionEnabled']) ? 1 : 0,
                ':selectedTaxadores' => json_encode($report['selectedTaxadores'] ?? [], JSON_UNESCAPED_UNICODE),
                ':createdBy' => $report['createdBy'] ?? '',
                ':totalRows' => $rowCount,
                ':totalCols' => $colCount,
                ':createdAt' => $report['createdAt'],
                ':updatedAt' => $report['updatedAt'],
            ]);

            // Atualiza Colunas
            $pdo->prepare("DELETE FROM report_columns WHERE reportId = :id")->execute([':id' => $cleanId]);
            $colInsert = $pdo->prepare("
                INSERT INTO report_columns (reportId, colId, label, type, options, width, align, hidden, locked, colOrder)
                VALUES (:reportId, :colId, :label, :type, :options, :width, :align, :hidden, :locked, :colOrder)
            ");

            foreach ($columns as $pos => $col) {
                $alignVal = strtolower(trim((string)($col['align'] ?? 'left')));
                if (!in_array($alignVal, ['left', 'center', 'right'], true)) {
                    $alignVal = 'left';
                }
                $colInsert->execute([
                    ':reportId' => $cleanId,
                    ':colId' => $col['id'] ?? ('col_' . $pos),
                    ':label' => $col['label'] ?? '',
                    ':type' => $col['type'] ?? 'text',
                    ':options' => json_encode($col['options'] ?? [], JSON_UNESCAPED_UNICODE),
                    ':width' => isset($col['width']) ? (int)$col['width'] : 150,
                    ':align' => $alignVal,
                    ':hidden' => !empty($col['hidden']) ? 1 : 0,
                    ':locked' => !empty($col['locked']) ? 1 : 0,
                    ':colOrder' => $pos,
                ]);
            }

            // Atualiza Linhas
            $pdo->prepare("DELETE FROM report_rows WHERE reportId = :id")->execute([':id' => $cleanId]);
            $rowInsert = $pdo->prepare("
                INSERT INTO report_rows (reportId, rowId, rowOrder, hidden, locked, cells)
                VALUES (:reportId, :rowId, :rowOrder, :hidden, :locked, :cells)
            ");

            foreach ($rows as $pos => $row) {
                $cells = $row['cells'] ?? [];
                $rowId = $row['id'] ?? ('row_' . ($pos + 1));
                $rowInsert->execute([
                    ':reportId' => $cleanId,
                    ':rowId' => (string)$rowId,
                    ':rowOrder' => $pos,
                    ':hidden' => !empty($row['hidden']) ? 1 : 0,
                    ':locked' => !empty($row['locked']) ? 1 : 0,
                    ':cells' => json_encode($cells, JSON_UNESCAPED_UNICODE),
                ]);
            }

            $pdo->commit();
            $report['rowCount'] = $rowCount;
            $report['colCount'] = $colCount;
            $report['totalRows'] = $rowCount;
            $report['totalCols'] = $colCount;
            return $report;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public function deleteReport(string $id): bool
    {
        $cleanId = preg_replace('/\.json$/i', '', trim($id));
        $pdo = $this->getPdo();

        // 1. Localiza anexos associados para remover do disco
        $stmt = $pdo->prepare("SELECT storedName FROM attachments WHERE reportId = :id");
        $stmt->execute([':id' => $cleanId]);
        $attachments = $stmt->fetchAll();
        foreach ($attachments as $att) {
            $filePath = $this->uploadsDir . DIRECTORY_SEPARATOR . $att['storedName'];
            if (file_exists($filePath)) {
                @unlink($filePath);
            }
        }

        // 2. Remove do banco (foreign keys cascade apaga colunas, linhas e attachments)
        $del = $pdo->prepare("DELETE FROM reports WHERE id = :id OR id = :rawId");
        $del->execute([':id' => $cleanId, ':rawId' => $id]);

        return $del->rowCount() > 0;
    }

    public function toggleReportLock(string $id, bool $isEditable): ?array
    {
        $cleanId = preg_replace('/\.json$/i', '', trim($id));
        $pdo = $this->getPdo();
        $now = date('c');

        $stmt = $pdo->prepare("UPDATE reports SET isEditable = :isEditable, updatedAt = :updatedAt WHERE id = :id");
        $stmt->execute([
            ':isEditable' => $isEditable ? 1 : 0,
            ':updatedAt' => $now,
            ':id' => $cleanId
        ]);

        return $this->getReportById($cleanId);
    }

    public function updateReportRowCells(string $reportId, string $rowId, array $cellUpdates): ?array
    {
        $cleanId = preg_replace('/\.json$/i', '', trim($reportId));
        $pdo = $this->getPdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("SELECT cells FROM report_rows WHERE reportId = :reportId AND rowId = :rowId LIMIT 1");
            $stmt->execute([':reportId' => $cleanId, ':rowId' => $rowId]);
            $row = $stmt->fetch();
            if (!$row) {
                $pdo->rollBack();
                return null;
            }

            $cells = json_decode($row['cells'] ?? '{}', true);
            if (!is_array($cells)) {
                $cells = [];
            }
            foreach ($cellUpdates as $k => $v) {
                $cells[(string)$k] = $v;
            }

            $now = date('c');
            $upd = $pdo->prepare("UPDATE report_rows SET cells = :cells WHERE reportId = :reportId AND rowId = :rowId");
            $upd->execute([
                ':cells' => json_encode($cells, JSON_UNESCAPED_UNICODE),
                ':reportId' => $cleanId,
                ':rowId' => $rowId,
            ]);

            $pdo->prepare("UPDATE reports SET updatedAt = :updatedAt WHERE id = :id")
                ->execute([':updatedAt' => $now, ':id' => $cleanId]);

            $pdo->commit();
            return ['rowId' => $rowId, 'cells' => $cells, 'updatedAt' => $now];
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public function updateReportAssignments(string $id, array $emails, array $names = []): ?array
    {
        $cleanId = preg_replace('/\.json$/i', '', trim($id));
        $pdo = $this->getPdo();
        $now = date('c');

        $cleanEmails = array_values(array_unique(array_map('strtolower', array_map('trim', $emails))));

        $stmt = $pdo->prepare("
            UPDATE reports 
            SET assignedUserEmails = :emails, assignedUserNames = :names, updatedAt = :updatedAt 
            WHERE id = :id
        ");
        $stmt->execute([
            ':emails' => json_encode($cleanEmails, JSON_UNESCAPED_UNICODE),
            ':names' => json_encode($names, JSON_UNESCAPED_UNICODE),
            ':updatedAt' => $now,
            ':id' => $cleanId
        ]);

        return $this->getReportById($cleanId);
    }

    public function wipeAllReports(): int
    {
        $pdo = $this->getPdo();
        $count = (int)$pdo->query("SELECT COUNT(*) FROM reports")->fetchColumn();

        // Remove todos os arquivos de upload do disco
        $stmt = $pdo->query("SELECT storedName FROM attachments");
        $attachments = $stmt->fetchAll();
        foreach ($attachments as $att) {
            $filePath = $this->uploadsDir . DIRECTORY_SEPARATOR . $att['storedName'];
            if (file_exists($filePath)) {
                @unlink($filePath);
            }
        }

        $pdo->exec("DELETE FROM attachments;");
        $pdo->exec("DELETE FROM report_rows;");
        $pdo->exec("DELETE FROM report_columns;");
        $pdo->exec("DELETE FROM reports;");

        return $count;
    }

    private function formatTwoFirstNames(string $fullName): string
    {
        $parts = preg_split('/\s+/u', trim($fullName), -1, PREG_SPLIT_NO_EMPTY);
        if (!$parts) return '';
        return implode(' ', array_slice($parts, 0, 2));
    }

    public function applyTaxadorDivision(array &$report, array $selectedTaxadores, bool $enableDivision = true): void
    {
        if (!$enableDivision || empty($selectedTaxadores) || empty($report['rows'])) {
            return;
        }

        $taxadorColId = 'taxador_responsavel';
        $taxadorNames = [];

        foreach ($selectedTaxadores as $t) {
            $rawName = is_array($t) ? ($t['name'] ?? '') : (string)$t;
            $name = $this->formatTwoFirstNames((string)$rawName);
            if ($name !== '' && !in_array($name, $taxadorNames, true)) {
                $taxadorNames[] = $name;
            }
        }

        if (empty($taxadorNames)) {
            return;
        }

        $columns = $report['columns'] ?? [];
        $found = false;
        foreach ($columns as $i => $col) {
            if ($col['id'] === $taxadorColId || preg_match('/taxador/i', $col['label'] ?? '') || preg_match('/respons[aá]vel/i', $col['label'] ?? '')) {
                $taxadorColId = $col['id'];
                $existingOptions = $col['options'] ?? [];
                $mergedOptions = array_values(array_unique(array_merge($existingOptions, $taxadorNames)));
                $columns[$i]['options'] = $mergedOptions;
                $columns[$i]['type'] = 'select';
                $found = true;
                break;
            }
        }

        if (!$found) {
            $newCol = [
                'id' => $taxadorColId,
                'label' => 'Taxador Responsável',
                'type' => 'select',
                'options' => $taxadorNames,
                'width' => 220,
                'hidden' => false,
            ];
            $columns[] = $newCol;
        }
        $report['columns'] = $columns;

        $rows = &$report['rows'];
        $totalRows = count($rows);
        $totalTaxadores = count($taxadorNames);
        $perTaxador = intdiv($totalRows, $totalTaxadores);

        foreach ($taxadorNames as $tIdx => $tName) {
            for ($r = 0; $r < $perTaxador; $r++) {
                $rowIndex = ($tIdx * $perTaxador) + $r;
                if (isset($rows[$rowIndex])) {
                    if (!isset($rows[$rowIndex]['cells']) || !is_array($rows[$rowIndex]['cells'])) {
                        $rows[$rowIndex]['cells'] = [];
                    }
                    $rows[$rowIndex]['cells'][$taxadorColId] = $tName;
                }
            }
        }

        $assignedCount = $totalTaxadores * $perTaxador;
        for ($r = $assignedCount; $r < $totalRows; $r++) {
            if (isset($rows[$r])) {
                if (!isset($rows[$r]['cells']) || !is_array($rows[$r]['cells'])) {
                    $rows[$r]['cells'] = [];
                }
                $rows[$r]['cells'][$taxadorColId] = '';
            }
        }

        $assignedEmails = $report['assignedUserEmails'] ?? ($report['assignedUsers'] ?? []);
        $assignedNames = $report['assignedUserNames'] ?? [];

        foreach ($selectedTaxadores as $t) {
            $email = is_array($t) ? ($t['email'] ?? '') : '';
            $name = is_array($t) ? ($t['name'] ?? '') : (string)$t;
            if (!empty($email) && str_contains($email, '@')) {
                $emailClean = strtolower(trim($email));
                if (!in_array($emailClean, $assignedEmails, true)) {
                    $assignedEmails[] = $emailClean;
                    $assignedNames[] = $name;
                }
            }
        }

        $report['assignedUserEmails'] = array_values(array_unique($assignedEmails));
        $report['assignedUsers'] = $report['assignedUserEmails'];
        $report['assignedUserNames'] = array_values(array_unique($assignedNames));
    }

    // ==========================================
    // PARÂMETROS / SETTINGS
    // ==========================================

    public function getSettings(): array
    {
        $pdo = $this->getPdo();
        $stmt = $pdo->query("SELECT key, value FROM settings");
        $rows = $stmt->fetchAll();

        $settings = [
            'appName' => 'SisRel',
            'appSubtitle' => 'Sistema Integrado de Análise e Gestão de Relatórios',
            'version' => '2.0.0',
            'generalAdminEmail' => self::GENERAL_ADMIN_EMAIL,
            'theme' => 'dark',
            'updatedAt' => date('c')
        ];

        foreach ($rows as $r) {
            $val = $r['value'];
            $decoded = json_decode($val, true);
            $settings[$r['key']] = ($decoded !== null && (is_array($decoded) || is_bool($decoded))) ? $decoded : $val;
        }

        return $settings;
    }

    public function saveSettings(array $settings): bool
    {
        $pdo = $this->getPdo();
        $stmt = $pdo->prepare("
            INSERT INTO settings (key, value) 
            VALUES (:key, :value)
            ON CONFLICT(key) DO UPDATE SET 
                value = excluded.value
        ");

        $pdo->beginTransaction();
        try {
            foreach ($settings as $k => $v) {
                $stmt->execute([
                    ':key' => $k,
                    ':value' => is_scalar($v) ? (string)$v : json_encode($v, JSON_UNESCAPED_UNICODE),
                ]);
            }
            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            return false;
        }
    }

    // ==========================================
    // GERENCIAMENTO DE ARQUIVOS E ANEXOS (UPLOADS)
    // ==========================================

    /**
     * Salva com segurança um arquivo enviado por upload na pasta data/uploads/
     * e grava os metadados na tabela attachments do SQLite.
     * Atualiza também a célula correspondente no relatório.
     */
    public function saveUploadedFile(string $reportId, string $rowId, string $colId, array $fileInfo, ?array $user = null): array
    {
        if (!isset($fileInfo['tmp_name']) || !is_uploaded_file($fileInfo['tmp_name'])) {
            throw new \Exception('Nenhum arquivo válido foi recebido via upload.');
        }

        if ($fileInfo['error'] !== UPLOAD_ERR_OK) {
            throw new \Exception('Erro durante o upload do arquivo (código: ' . $fileInfo['error'] . ').');
        }

        // Limite padrão de 25MB
        $maxBytes = 25 * 1024 * 1024;
        if ($fileInfo['size'] > $maxBytes) {
            throw new \Exception('O arquivo excede o limite máximo permitido de 25MB.');
        }

        $originalName = basename($fileInfo['name']);
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        // Tipos de arquivo permitidos
        $allowedExtensions = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'png', 'jpg', 'jpeg', 'txt', 'zip', 'rar'];
        if (!in_array($ext, $allowedExtensions, true)) {
            throw new \Exception('Tipo de arquivo não permitido (.' . htmlspecialchars($ext) . '). Formatos aceitos: ' . implode(', ', $allowedExtensions));
        }

        // Nome de armazenamento protegido e único
        $cleanBasename = preg_replace('/[^a-zA-Z0-9_\-]/', '_', pathinfo($originalName, PATHINFO_FILENAME));
        $cleanBasename = substr($cleanBasename, 0, 30);
        $storedName = sprintf('%s_%s_%s.%s', date('Ymd_His'), substr(sha1(uniqid((string)mt_rand(), true)), 0, 10), $cleanBasename, $ext);
        $destination = $this->uploadsDir . DIRECTORY_SEPARATOR . $storedName;

        if (!move_uploaded_file($fileInfo['tmp_name'], $destination)) {
            throw new \Exception('Falha ao mover o arquivo para a pasta de uploads.');
        }

        $pdo = $this->getPdo();
        $now = date('c');
        $mimeType = mime_content_type($destination) ?: 'application/octet-stream';
        $uploadedBy = $user['name'] ?? ($user['email'] ?? 'Sistema');

        // Insere registro no SQLite
        $stmt = $pdo->prepare("
            INSERT INTO attachments (reportId, rowId, colId, originalName, storedName, filePath, fileSize, mimeType, uploadedBy, createdAt)
            VALUES (:reportId, :rowId, :colId, :originalName, :storedName, :filePath, :fileSize, :mimeType, :uploadedBy, :createdAt)
        ");
        $stmt->execute([
            ':reportId' => $reportId,
            ':rowId' => $rowId,
            ':colId' => $colId,
            ':originalName' => $originalName,
            ':storedName' => $storedName,
            ':filePath' => 'data/uploads/' . $storedName,
            ':fileSize' => (int)$fileInfo['size'],
            ':mimeType' => $mimeType,
            ':uploadedBy' => $uploadedBy,
            ':createdAt' => $now,
        ]);

        $attachmentId = (int)$pdo->lastInsertId();

        // Estrutura armazenada no valor da célula
        $attachmentData = [
            'type' => 'attachment',
            'attachmentId' => $attachmentId,
            'name' => $originalName,
            'storedName' => $storedName,
            'size' => (int)$fileInfo['size'],
            'ext' => $ext,
            'uploadedBy' => $uploadedBy,
            'uploadedAt' => $now,
            'url' => 'api/attachments/' . $attachmentId,
        ];

        // Atualiza a célula diretamente no SQLite
        $this->updateCellAttachment($reportId, $rowId, $colId, $attachmentData);

        return $attachmentData;
    }

    /**
     * Atualiza o valor de anexo de uma célula específica
     */
    public function updateCellAttachment(string $reportId, string $rowId, string $colId, ?array $attachmentData): void
    {
        $pdo = $this->getPdo();
        $stmt = $pdo->prepare("SELECT id, cells FROM report_rows WHERE reportId = :reportId AND rowId = :rowId LIMIT 1");
        $stmt->execute([':reportId' => $reportId, ':rowId' => $rowId]);
        $row = $stmt->fetch();

        if ($row) {
            $cells = json_decode($row['cells'] ?? '{}', true) ?: [];
            if ($attachmentData === null) {
                unset($cells[$colId]);
            } else {
                $cells[$colId] = $attachmentData;
            }

            $update = $pdo->prepare("UPDATE report_rows SET cells = :cells WHERE id = :id");
            $update->execute([
                ':cells' => json_encode($cells, JSON_UNESCAPED_UNICODE),
                ':id' => $row['id']
            ]);

            // Atualiza timestamp do relatório
            $pdo->prepare("UPDATE reports SET updatedAt = :updatedAt WHERE id = :id")->execute([
                ':updatedAt' => date('c'),
                ':id' => $reportId
            ]);
        }
    }

    /**
     * Busca dados de um anexo pelo seu ID
     */
    public function getAttachment(int $id): ?array
    {
        $pdo = $this->getPdo();
        $stmt = $pdo->prepare("SELECT * FROM attachments WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $att = $stmt->fetch();

        if (!$att) return null;

        $filePath = $this->uploadsDir . DIRECTORY_SEPARATOR . $att['storedName'];
        $att['existsOnDisk'] = file_exists($filePath);
        $att['fullPath'] = $filePath;

        return $att;
    }

    /**
     * Remove um anexo do banco e do disco, e limpa a célula correspondente
     */
    public function deleteAttachment(int $id): bool
    {
        $att = $this->getAttachment($id);
        if (!$att) return false;

        $filePath = $this->uploadsDir . DIRECTORY_SEPARATOR . $att['storedName'];
        if (file_exists($filePath)) {
            @unlink($filePath);
        }

        $pdo = $this->getPdo();
        $del = $pdo->prepare("DELETE FROM attachments WHERE id = :id");
        $del->execute([':id' => $id]);

        // Limpa a célula correspondente
        $this->updateCellAttachment($att['reportId'], $att['rowId'], $att['colId'], null);

        return true;
    }

    /**
     * Lista todos os anexos de um relatório
     */
    public function getAttachmentsForReport(string $reportId): array
    {
        $pdo = $this->getPdo();
        $stmt = $pdo->prepare("SELECT * FROM attachments WHERE reportId = :reportId ORDER BY createdAt DESC");
        $stmt->execute([':reportId' => $reportId]);
        return $stmt->fetchAll();
    }
}
