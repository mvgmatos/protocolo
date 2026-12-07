<?php
/**
 * Camada de Auditoria em Banco SQLite Exclusivo (data/audit.sqlite)
 * Registra alterações realizadas pelos usuários sem disputar lock com o sisap.sqlite.
 */

require_once __DIR__ . '/../config.php';

function getAuditDb(): PDO {
    static $auditPdo = null;
    if ($auditPdo === null) {
        if (!is_dir(DATA_DIR)) {
            @mkdir(DATA_DIR, 0777, true);
        }
        $auditPdo = new PDO('sqlite:' . AUDIT_DB_FILE, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 10,
        ]);
        try {
            $auditPdo->exec('PRAGMA journal_mode = WAL');
        } catch (Throwable $e) {
            try { $auditPdo->exec('PRAGMA journal_mode = DELETE'); } catch (Throwable $e2) {}
        }
        $auditPdo->exec('PRAGMA busy_timeout = 5000');
        $auditPdo->exec('PRAGMA synchronous = NORMAL');
        $auditPdo->exec('PRAGMA temp_store = MEMORY');

        $auditPdo->exec("
            CREATE TABLE IF NOT EXISTS audit_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                created_at TEXT NOT NULL,
                user_id TEXT DEFAULT '',
                user_email TEXT DEFAULT '',
                user_name TEXT DEFAULT '',
                user_role TEXT DEFAULT '',
                ip_address TEXT DEFAULT '',
                module TEXT NOT NULL,
                action TEXT NOT NULL,
                entity_id TEXT DEFAULT '',
                school_code TEXT DEFAULT '',
                summary TEXT DEFAULT '',
                before_data TEXT DEFAULT NULL,
                after_data TEXT DEFAULT NULL
            )
        ");

        $auditPdo->exec("CREATE INDEX IF NOT EXISTS idx_audit_created_at ON audit_logs(created_at DESC)");
        $auditPdo->exec("CREATE INDEX IF NOT EXISTS idx_audit_user_email ON audit_logs(user_email)");
        $auditPdo->exec("CREATE INDEX IF NOT EXISTS idx_audit_module ON audit_logs(module)");
        $auditPdo->exec("CREATE INDEX IF NOT EXISTS idx_audit_action ON audit_logs(action)");
        $auditPdo->exec("CREATE INDEX IF NOT EXISTS idx_audit_school_code ON audit_logs(school_code)");
    }
    return $auditPdo;
}

function getAuditClientIp(): string {
    $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    if ($forwarded !== '') {
        $parts = explode(',', $forwarded);
        return trim((string)$parts[0]);
    }
    return trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
}

function sanitizeAuditValue($val, int $depth = 0) {
    if ($depth > 6) {
        return '[...aninhado]';
    }
    if (is_array($val)) {
        $sensitiveKeys = ['password', 'password_hash', 'newpassword', 'confirmpassword', 'token', 'sisap_token', 'pdfbase64'];
        $out = [];
        foreach ($val as $k => $v) {
            $kLower = strtolower((string)$k);
            if (in_array($kLower, $sensitiveKeys, true)) {
                $out[$k] = '[OCULTO]';
                continue;
            }
            $out[$k] = sanitizeAuditValue($v, $depth + 1);
        }
        return $out;
    }
    if (is_string($val) && strlen($val) > 4000) {
        return substr($val, 0, 4000) . '... [truncado]';
    }
    return $val;
}

function encodeAuditJson($data): ?string {
    if ($data === null) return null;
    $clean = sanitizeAuditValue($data);
    $json = json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return $json !== false ? $json : null;
}

function logAudit(string $module, string $action, ?array $user = null, array $opts = []): void {
    try {
        $db = getAuditDb();
        $now = (new DateTime('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d H:i:s');

        $stmt = $db->prepare("
            INSERT INTO audit_logs (
                created_at, user_id, user_email, user_name, user_role, ip_address,
                module, action, entity_id, school_code, summary, before_data, after_data
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $now,
            (string)($user['id'] ?? $user['uid'] ?? ''),
            (string)($user['email'] ?? ($opts['userEmail'] ?? '')),
            (string)($user['name'] ?? ($opts['userName'] ?? '')),
            (string)($user['role'] ?? ($opts['userRole'] ?? '')),
            getAuditClientIp(),
            $module,
            strtoupper($action),
            (string)($opts['entityId'] ?? ''),
            (string)($opts['schoolCode'] ?? ''),
            (string)($opts['summary'] ?? ''),
            isset($opts['before']) ? encodeAuditJson($opts['before']) : null,
            isset($opts['after']) ? encodeAuditJson($opts['after']) : null,
        ]);
    } catch (Throwable $e) {
        @error_log('[SISAP Audit] Falha ao gravar log: ' . $e->getMessage());
    }
}

function queryAuditLogs(array $filters = [], int $limit = 50, int $offset = 0): array {
    $db = getAuditDb();
    $where = [];
    $params = [];

    if (!empty($filters['date_from'])) {
        $where[] = 'created_at >= ?';
        $params[] = trim((string)$filters['date_from']) . ' 00:00:00';
    }
    if (!empty($filters['date_to'])) {
        $where[] = 'created_at <= ?';
        $params[] = trim((string)$filters['date_to']) . ' 23:59:59';
    }
    if (!empty($filters['user_email'])) {
        $where[] = 'LOWER(user_email) = LOWER(?)';
        $params[] = trim((string)$filters['user_email']);
    }
    if (!empty($filters['module'])) {
        $where[] = 'module = ?';
        $params[] = trim((string)$filters['module']);
    }
    if (!empty($filters['action'])) {
        $where[] = 'action = ?';
        $params[] = strtoupper(trim((string)$filters['action']));
    }
    if (!empty($filters['school_code'])) {
        $where[] = 'school_code = ?';
        $params[] = trim((string)$filters['school_code']);
    }
    if (!empty($filters['search'])) {
        $term = '%' . trim((string)$filters['search']) . '%';
        $where[] = '(summary LIKE ? OR entity_id LIKE ? OR user_name LIKE ? OR user_email LIKE ? OR school_code LIKE ?)';
        $params[] = $term;
        $params[] = $term;
        $params[] = $term;
        $params[] = $term;
        $params[] = $term;
    }

    $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

    $countStmt = $db->prepare("SELECT COUNT(*) FROM audit_logs {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $limit = max(1, min(500, $limit));
    $offset = max(0, $offset);

    $dataStmt = $db->prepare("SELECT * FROM audit_logs {$whereSql} ORDER BY id DESC LIMIT {$limit} OFFSET {$offset}");
    $dataStmt->execute($params);
    $rows = $dataStmt->fetchAll();

    return [
        'rows' => $rows,
        'total' => $total
    ];
}

function getAuditDistinctValues(string $column): array {
    $allowed = ['module', 'action', 'user_email', 'school_code'];
    if (!in_array($column, $allowed, true)) return [];
    $db = getAuditDb();
    $stmt = $db->query("SELECT DISTINCT {$column} FROM audit_logs WHERE {$column} IS NOT NULL AND {$column} != '' ORDER BY {$column} ASC");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
}
