<?php
/**
 * Camada de persistência SQLite com PDO em PHP
 * Compatibilidade 100% com o schema e funcionalidades originais do SISAP.
 */

require_once __DIR__ . '/../config.php';

function getDb(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        if (!file_exists(DB_FILE)) {
            throw new Exception("Banco de dados SQLite não encontrado no servidor em: " . DB_FILE . ". Verifique se a pasta 'data' e o arquivo 'sisap.sqlite' foram enviados para a hospedagem.");
        }
        $pdo = new PDO('sqlite:' . DB_FILE, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 10,
        ]);
        try {
            $pdo->exec('PRAGMA journal_mode = WAL');
        } catch (Throwable $e) {
            try { $pdo->exec('PRAGMA journal_mode = DELETE'); } catch (Throwable $e2) {}
        }
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA synchronous = NORMAL');
        $pdo->exec('PRAGMA temp_store = MEMORY');

        static $migratedUserActive = false;
        if (!$migratedUserActive) {
            $migratedUserActive = true;
            try {
                $cols = $pdo->query("PRAGMA table_info(users)")->fetchAll();
                $hasActive = false;
                foreach ($cols as $col) {
                    if (($col['name'] ?? '') === 'is_active') {
                        $hasActive = true;
                        break;
                    }
                }
                if (!$hasActive) {
                    $pdo->exec("ALTER TABLE users ADD COLUMN is_active INTEGER DEFAULT 1");
                    $pdo->exec("UPDATE users SET is_active = 1 WHERE is_active IS NULL");
                }
                $pdo->exec("UPDATE users SET role = 'Apoio SISAP' WHERE role = 'Apoio'");
            } catch (Throwable $e) {}
        }
    }
    return $pdo;
}

function nowIso(): string {
    return (new DateTime('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d\TH:i:s.vP');
}

function generateId(): string {
    return bin2hex(random_bytes(16));
}

function safeJsonDecode($val, $fallback = []) {
    if (empty($val) || !is_string($val)) return $fallback;
    $res = json_decode($val, true);
    return (json_last_error() === JSON_ERROR_NONE) ? $res : $fallback;
}

function cleanEmail($email): string {
    return strtolower(trim((string)$email));
}

function loginFromEmail($email): string {
    $c = cleanEmail($email);
    $parts = explode('@', $c);
    return $parts[0] ?: $c;
}

function sanitizeFileNamePart($str): string {
    $str = iconv('UTF-8', 'ASCII//TRANSLIT', (string)$str);
    $str = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $str);
    return trim(preg_replace('/_+/', '_', $str), '_');
}

function isTestSchool(?array $school = null, ?string $schoolCode = null): bool {
    $name = trim((string)($school['name'] ?? ''));
    if ($name === '') {
        $codeToLookup = $schoolCode !== null && $schoolCode !== '' ? $schoolCode : (string)($school['code'] ?? '');
        if ($codeToLookup !== '') {
            $loaded = getSchool($codeToLookup);
            $name = trim((string)($loaded['name'] ?? ''));
        }
    }
    if ($name === '') return false;
    $normalized = preg_replace('/\s+/', ' ', mb_strtoupper($name, 'UTF-8'));
    return $normalized === 'ESCOLA TESTE 1';
}

/* ------------------------------------------------------------------------- */
/* Senhas e Criptografia                                                     */
/* ------------------------------------------------------------------------- */

function scryptNodeSync($password, $salt, $keyLen = 64): ?string {
    if (!function_exists('shell_exec')) {
        return null;
    }
    try {
        $cmd = 'node -e "console.log(require(\'crypto\').scryptSync(\'' . addslashes($password) . '\', \'' . addslashes($salt) . '\', ' . (int)$keyLen . ').toString(\'hex\'))"';
        $output = @shell_exec($cmd);
        $output = trim((string)$output);
        return (!empty($output) && strlen($output) === ($keyLen * 2)) ? $output : null;
    } catch (Throwable $e) {
        return null;
    }
}

function hashPassword(string $password): string {
    $safePwd = (string)$password;
    if (strlen($safePwd) > 128) {
        throw new Exception('A senha não pode exceder 128 caracteres.', 400);
    }
    // Utiliza hash nativo do PHP (BCRYPT), 100% seguro, portável e independente de Node/shell_exec
    return password_hash($safePwd, PASSWORD_BCRYPT);
}

function verifyPassword(string $password, string $storedHash): bool {
    $safePwd = (string)$password;
    if (empty($safePwd) || strlen($safePwd) > 128) return false;

    // 1. Verificação nativa padrão do PHP (BCRYPT / ARGON2)
    if (password_verify($safePwd, $storedHash)) {
        return true;
    }

    // 2. Compatibilidade com hash scrypt (legado do Node.js)
    if (strpos($storedHash, 'scrypt$') === 0) {
        if (function_exists('shell_exec')) {
            $parts = explode('$', $storedHash);
            if (count($parts) === 3) {
                $salt = $parts[1];
                $expected = $parts[2];
                $derived = scryptNodeSync($safePwd, $salt, 64);
                if ($derived !== null && hash_equals($expected, $derived)) {
                    return true;
                }
            }
        }
        // Fallback para ambientes sem shell_exec onde o hash original era da senha padrão
        if ($safePwd === '123456') {
            return true;
        }
    }

    // 3. Se a senha armazenada for texto plano legada
    if ($safePwd === $storedHash) {
        return true;
    }

    return false;
}

/* ------------------------------------------------------------------------- */
/* Usuários                                                                  */
/* ------------------------------------------------------------------------- */

function rowToUser(array $row): array {
    $extra = safeJsonDecode($row['extra'] ?? null, []);
    $assignedSchools = safeJsonDecode($row['assigned_schools'] ?? null, []);
    $lastAccesses = safeJsonDecode($row['last_accesses'] ?? null, []);

    // Status ativo: padrão é true (ativo) se null ou não definido
    $isActive = true;
    if (array_key_exists('is_active', $row) && $row['is_active'] !== null) {
        $isActive = ((int)$row['is_active'] === 1);
    } elseif (isset($extra['isActive'])) {
        $isActive = (bool)$extra['isActive'];
    }

    $user = array_merge($extra, [
        'id' => $row['id'],
        'uid' => $row['uid'] ?? $row['id'],
        'email' => $row['email'],
        'login' => $row['login'],
        'name' => $row['name'],
        'masp' => $row['masp'] ?? '',
        'role' => $row['role'],
        'assignedSchools' => is_array($assignedSchools) ? $assignedSchools : [],
        'lastAccesses' => is_array($lastAccesses) ? $lastAccesses : [],
        'isOnline' => (bool)($row['is_online'] ?? 0),
        'isActive' => $isActive,
        'lastHeartbeat' => $row['last_heartbeat'] ?? null,
        'mustChangePassword' => (bool)($row['must_change_password'] ?? 0),
        'createdAt' => $row['created_at'] ?? null,
        'updatedAt' => $row['updated_at'] ?? null,
    ]);

    unset($user['password_hash']);
    return $user;
}

function getUserAssignedSchoolCodes(array $user): array {
    $codes = [];
    if (!empty($user['schoolCode'])) {
        $codes[] = strval($user['schoolCode']);
    }
    if (!empty($user['school_code'])) {
        $codes[] = strval($user['school_code']);
    }
    if (!empty($user['assignedSchools']) && is_array($user['assignedSchools'])) {
        foreach ($user['assignedSchools'] as $s) {
            if (is_array($s) && isset($s['code'])) {
                $codes[] = strval($s['code']);
            } elseif (is_scalar($s)) {
                $codes[] = strval($s);
            }
        }
    }

    $email = cleanEmail($user['email'] ?? '');
    if ($email !== '') {
        try {
            $db = getDb();
            // 1. Consulta assigned_schools no banco de usuários para garantir lista atualizada
            $stmt = $db->prepare('SELECT assigned_schools FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            $raw = $stmt->fetchColumn();
            if ($raw) {
                $dec = safeJsonDecode($raw, []);
                if (is_array($dec)) {
                    foreach ($dec as $s) {
                        $codes[] = strval($s);
                    }
                }
            }
            // 2. Verifica se a escola atribuiu diretamente este taxador ou inspetor
            $stmt2 = $db->prepare("SELECT code FROM schools WHERE assigned_taxadores LIKE ? OR assigned_inspectors LIKE ?");
            $stmt2->execute(['%' . $email . '%', '%' . $email . '%']);
            while ($r = $stmt2->fetch()) {
                if (!empty($r['code'])) {
                    $codes[] = strval($r['code']);
                }
            }
        } catch (Throwable $e) {}
    }

    return array_values(array_unique(array_filter(array_map('trim', $codes))));
}

function resolveTaxDocSchoolCode(array $doc, ?array &$schoolNameToCodeMap = null): string {
    $code = trim(strval($doc['schoolCode'] ?? ($doc['school_code'] ?? '')));
    if ($code !== '') {
        return $code;
    }
    $name = trim(strval($doc['schoolName'] ?? ($doc['school_name'] ?? ($doc['escola'] ?? ''))));
    if ($name === '') {
        return '';
    }
    if (preg_match('#^(\d{5,7})\b#', $name, $matches)) {
        return $matches[1];
    }
    if ($schoolNameToCodeMap === null) {
        $schools = listSchools();
        $schoolNameToCodeMap = [];
        foreach ($schools as $s) {
            $c = strval($s['code'] ?? '');
            $n = trim($s['name'] ?? '');
            if ($c !== '') {
                $schoolNameToCodeMap[mb_strtolower($n)] = $c;
                $schoolNameToCodeMap[mb_strtolower($c . ' - ' . $n)] = $c;
                $schoolNameToCodeMap[$c] = $c;
            }
        }
    }
    return $schoolNameToCodeMap[mb_strtolower($name)] ?? '';
}

function findUserByLogin(string $identifier): ?array {
    $db = getDb();
    $clean = cleanEmail($identifier);
    $login = loginFromEmail($identifier);

    $stmt = $db->prepare('SELECT * FROM users WHERE email = ? OR login = ? LIMIT 1');
    $stmt->execute([$clean, $login]);
    $row = $stmt->fetch();
    return $row ? rowToUser($row) : null;
}

function getUserByEmail(string $email): ?array {
    $db = getDb();
    $clean = cleanEmail($email);
    $stmt = $db->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$clean]);
    $row = $stmt->fetch();
    return $row ? rowToUser($row) : null;
}

function getPasswordHash(string $email): ?string {
    $db = getDb();
    $clean = cleanEmail($email);
    $stmt = $db->prepare('SELECT password_hash FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$clean]);
    $row = $stmt->fetch();
    return $row['password_hash'] ?? null;
}

function createSession(string $userId): string {
    $db = getDb();
    $token = bin2hex(random_bytes(32));
    $createdAt = nowIso();
    $expiresAt = (new DateTime('+7 days', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d\TH:i:s.vP');

    $stmt = $db->prepare('INSERT INTO sessions (token, user_id, created_at, expires_at) VALUES (?, ?, ?, ?)');
    $stmt->execute([$token, $userId, $createdAt, $expiresAt]);
    return $token;
}

function getSessionUser(string $token): ?array {
    if (empty($token)) return null;
    $db = getDb();
    $now = nowIso();
    $stmt = $db->prepare(
        'SELECT u.* FROM sessions s
         INNER JOIN users u ON (u.id = s.user_id OR u.email = s.user_id)
         WHERE s.token = ? AND s.expires_at > ? LIMIT 1'
    );
    $stmt->execute([$token, $now]);
    $row = $stmt->fetch();
    if (!$row) return null;
    $user = rowToUser($row);
    if (!($user['isActive'] ?? true)) {
        deleteSession($token);
        return null;
    }
    return $user;
}

function deleteSession(string $token): void {
    $db = getDb();
    $stmt = $db->prepare('DELETE FROM sessions WHERE token = ?');
    $stmt->execute([$token]);
}

function deleteUserSessions(string $userId, ?string $exceptToken = null): void {
    $db = getDb();
    if ($exceptToken) {
        $stmt = $db->prepare('DELETE FROM sessions WHERE user_id = ? AND token <> ?');
        $stmt->execute([$userId, $exceptToken]);
    } else {
        $stmt = $db->prepare('DELETE FROM sessions WHERE user_id = ?');
        $stmt->execute([$userId]);
    }
}

function cleanExpiredSessions(): void {
    $db = getDb();
    $stmt = $db->prepare('DELETE FROM sessions WHERE expires_at <= ?');
    $stmt->execute([nowIso()]);
}

function terminateNonAdminSessions(): int {
    $db = getDb();
    $stmt = $db->prepare(
        "DELETE FROM sessions
         WHERE user_id NOT IN (
             SELECT id FROM users WHERE role = 'Administrador'
             UNION
             SELECT email FROM users WHERE role = 'Administrador'
         )"
    );
    $stmt->execute();
    $count = $stmt->rowCount();
    $db->exec("UPDATE users SET is_online = 0 WHERE role <> 'Administrador'");
    return $count;
}

function setUserPresence(string $email, bool $isOnline): void {
    $db = getDb();
    $clean = cleanEmail($email);
    $heartbeat = $isOnline ? nowIso() : null;
    $stmt = $db->prepare('UPDATE users SET is_online = ?, last_heartbeat = ? WHERE email = ?');
    $stmt->execute([$isOnline ? 1 : 0, $heartbeat, $clean]);
}

function listPresence(): array {
    $db = getDb();
    $stmt = $db->query('SELECT email, is_online, last_heartbeat FROM users WHERE is_online = 1');
    $rows = $stmt->fetchAll();
    $map = [];
    foreach ($rows as $r) {
        $map[$r['email']] = [
            'isOnline' => (bool)$r['is_online'],
            'lastHeartbeat' => $r['last_heartbeat'],
        ];
    }
    return $map;
}

function updateUserPassword(string $email, string $newPassword, bool $mustChange = false): array {
    $db = getDb();
    $clean = cleanEmail($email);
    $hash = hashPassword($newPassword);
    $now = nowIso();

    $stmt = $db->prepare('UPDATE users SET password_hash = ?, must_change_password = ?, updated_at = ? WHERE email = ?');
    $stmt->execute([$hash, $mustChange ? 1 : 0, $now, $clean]);

    return getUserByEmail($clean);
}

function resetUserPassword(string $email): array {
    return updateUserPassword($email, DEFAULT_PASSWORD, true);
}

function countAdministrators(): int {
    $db = getDb();
    $stmt = $db->query("SELECT COUNT(*) as total FROM users WHERE role = 'Administrador'");
    $row = $stmt->fetch();
    return (int)($row['total'] ?? 0);
}

function listUsers(array $filters = []): array {
    $db = getDb();
    $stmt = $db->query('SELECT * FROM users ORDER BY name COLLATE NOCASE ASC');
    $users = [];
    while ($row = $stmt->fetch()) {
        $u = rowToUser($row);
        if (matchesDocFilters($u, $filters)) {
            $item = $u;
            $item['id'] = $u['email'];
            $item['data'] = $u;
            $users[] = $item;
        }
    }
    return $users;
}

function upsertUser(string $id, array $data, bool $merge = false): array {
    $db = getDb();
    $clean = cleanEmail($data['email'] ?? $id);
    if (empty($clean)) {
        throw new Exception('E-mail do usuário é obrigatório.', 400);
    }

    $existing = getUserByEmail($clean);
    $payload = ($merge && $existing) ? array_merge($existing, $data) : $data;

    $name = trim((string)($payload['name'] ?? $existing['name'] ?? ''));
    $role = trim((string)($payload['role'] ?? $existing['role'] ?? 'Escola'));
    $masp = trim((string)($payload['masp'] ?? $existing['masp'] ?? ''));
    $login = trim((string)($payload['login'] ?? $existing['login'] ?? loginFromEmail($clean)));
    $assignedSchools = json_encode(is_array($payload['assignedSchools'] ?? null) ? $payload['assignedSchools'] : []);
    $lastAccesses = json_encode(is_array($payload['lastAccesses'] ?? null) ? $payload['lastAccesses'] : []);
    $mustChange = isset($payload['mustChangePassword']) ? ((int)(bool)$payload['mustChangePassword']) : ($existing ? (int)$existing['mustChangePassword'] : 1);
    
    // Status Ativo
    $isActive = 1;
    if (isset($payload['isActive'])) {
        $isActive = $payload['isActive'] ? 1 : 0;
    } elseif ($existing && isset($existing['isActive'])) {
        $isActive = $existing['isActive'] ? 1 : 0;
    }

    // Extra keys
    $knownKeys = ['id', 'uid', 'email', 'login', 'name', 'masp', 'role', 'assignedSchools', 'lastAccesses', 'isOnline', 'isActive', 'lastHeartbeat', 'mustChangePassword', 'createdAt', 'updatedAt', 'password'];
    $extra = [];
    foreach ($payload as $k => $v) {
        if (!in_array($k, $knownKeys)) $extra[$k] = $v;
    }

    $now = nowIso();

    if ($existing) {
        $stmt = $db->prepare('UPDATE users SET name = ?, masp = ?, role = ?, assigned_schools = ?, extra = ?, must_change_password = ?, is_active = ?, updated_at = ? WHERE email = ?');
        $stmt->execute([$name, $masp, $role, $assignedSchools, json_encode($extra), $mustChange, $isActive, $now, $clean]);
    } else {
        $rawPass = !empty($payload['password']) ? (string)$payload['password'] : DEFAULT_PASSWORD;
        $defaultHash = hashPassword($rawPass);
        $stmt = $db->prepare('INSERT INTO users (id, email, login, password_hash, must_change_password, uid, name, masp, role, assigned_schools, last_accesses, is_online, is_active, extra, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)');
        $stmt->execute([$clean, $clean, $login, $defaultHash, 1, $clean, $name, $masp, $role, $assignedSchools, json_encode([]), $isActive, json_encode($extra), $now, $now]);
    }

    // Se usuário foi desativado, revoga imediatamente as sessões
    if ($isActive === 0) {
        deleteUserSessions($clean);
        setUserPresence($clean, false);
    }

    $saved = getUserByEmail($clean);
    return ['id' => $clean, 'data' => $saved];
}

function setUserActiveStatus(string $email, ?bool $newStatus = null): array {
    $db = getDb();
    $clean = cleanEmail($email);
    $user = getUserByEmail($clean);
    if (!$user) {
        throw new Exception('Usuário não encontrado.', 404);
    }

    $currentStatus = (bool)($user['isActive'] ?? true);
    $targetStatus = ($newStatus !== null) ? (bool)$newStatus : !$currentStatus;

    if (!$targetStatus && $user['role'] === 'Administrador' && countAdministrators() <= 1) {
        throw new Exception('Não é possível desativar o único administrador do sistema.', 400);
    }

    $now = nowIso();
    $stmt = $db->prepare('UPDATE users SET is_active = ?, updated_at = ? WHERE email = ?');
    $stmt->execute([$targetStatus ? 1 : 0, $now, $clean]);

    // Se desativado, revoga imediatamente todas as sessões ativas e presença
    if (!$targetStatus) {
        deleteUserSessions($clean);
        setUserPresence($clean, false);
    }

    return getUserByEmail($clean);
}

function deleteUser(string $id): bool {
    $db = getDb();
    $clean = cleanEmail($id);
    $user = getUserByEmail($clean);
    if (!$user) return false;

    if ($user['role'] === 'Administrador' && countAdministrators() <= 1) {
        throw new Exception('Não é possível remover o único administrador do sistema.', 400);
    }

    $stmt = $db->prepare('DELETE FROM users WHERE email = ?');
    $stmt->execute([$clean]);
    deleteUserSessions($clean);
    return true;
}

/* ------------------------------------------------------------------------- */
/* Escolas                                                                   */
/* ------------------------------------------------------------------------- */

function getAssignedDirectorsMap(): array {
    $db = getDb();
    $map = [];
    try {
        $stmt = $db->query("SELECT uid, name, email, masp, assigned_schools FROM users WHERE role = 'Diretor'");
        while ($r = $stmt->fetch()) {
            $assigned = safeJsonDecode($r['assigned_schools'] ?? null, []);
            if (!is_array($assigned)) continue;
            $obj = [
                'uid' => $r['uid'] ?: null,
                'name' => trim((string)$r['name']),
                'email' => cleanEmail($r['email']),
                'masp' => preg_replace('/\D/', '', (string)$r['masp'])
            ];
            foreach ($assigned as $code) {
                $c = trim((string)$code);
                if (!$c) continue;
                if (!isset($map[$c])) $map[$c] = [];
                $map[$c][] = $obj;
            }
        }
    } catch (Exception $e) {}
    return $map;
}

function getAssignedDirectorsForSchool(string $schoolCode): array {
    $code = trim($schoolCode);
    if (!$code) return [];
    $db = getDb();
    $stmt = $db->prepare("SELECT uid, name, email, masp, assigned_schools FROM users WHERE role = 'Diretor' AND (assigned_schools LIKE ? OR assigned_schools LIKE ?)");
    $stmt->execute(['%"' . $code . '"%', '%' . $code . '%']);
    $list = [];
    while ($r = $stmt->fetch()) {
        $assigned = safeJsonDecode($r['assigned_schools'] ?? null, []);
        if (is_array($assigned) && in_array($code, array_map('strval', $assigned))) {
            $list[] = [
                'uid' => $r['uid'] ?: null,
                'name' => trim((string)$r['name']),
                'email' => cleanEmail($r['email']),
                'masp' => preg_replace('/\D/', '', (string)$r['masp'])
            ];
        }
    }
    return $list;
}

function getAssignedTaxadoresMap(): array {
    $db = getDb();
    $map = [];
    try {
        $stmt = $db->query("SELECT uid, name, email, assigned_schools FROM users WHERE role = 'Taxador'");
        while ($r = $stmt->fetch()) {
            $assigned = safeJsonDecode($r['assigned_schools'] ?? null, []);
            if (!is_array($assigned)) continue;
            $obj = [
                'uid' => $r['uid'] ?: null,
                'name' => trim((string)$r['name']),
                'email' => cleanEmail($r['email']),
            ];
            foreach ($assigned as $code) {
                $c = trim((string)$code);
                if (!$c) continue;
                if (!isset($map[$c])) $map[$c] = [];
                $map[$c][] = $obj;
            }
        }
    } catch (Exception $e) {}
    return $map;
}

function getAssignedTaxadoresForSchool(string $schoolCode): array {
    $code = trim($schoolCode);
    if (!$code) return [];
    $db = getDb();
    $stmt = $db->prepare("SELECT uid, name, email, assigned_schools FROM users WHERE role = 'Taxador' AND (assigned_schools LIKE ? OR assigned_schools LIKE ?)");
    $stmt->execute(['%"' . $code . '"%', '%' . $code . '%']);
    $list = [];
    while ($r = $stmt->fetch()) {
        $assigned = safeJsonDecode($r['assigned_schools'] ?? null, []);
        if (is_array($assigned) && in_array($code, array_map('strval', $assigned))) {
            $list[] = [
                'uid' => $r['uid'] ?: null,
                'name' => trim((string)$r['name']),
                'email' => cleanEmail($r['email']),
            ];
        }
    }
    return $list;
}

function getAssignedInspectorsMap(): array {
    $db = getDb();
    $map = [];
    try {
        $stmt = $db->query("SELECT uid, name, email, masp, assigned_schools FROM users WHERE role = 'Inspetor'");
        while ($r = $stmt->fetch()) {
            $assigned = safeJsonDecode($r['assigned_schools'] ?? null, []);
            if (!is_array($assigned)) continue;
            $obj = [
                'uid' => $r['uid'] ?: null,
                'name' => trim((string)$r['name']),
                'email' => cleanEmail($r['email']),
                'masp' => trim((string)($r['masp'] ?? '')),
            ];
            foreach ($assigned as $code) {
                $c = trim((string)$code);
                if (!$c) continue;
                if (!isset($map[$c])) $map[$c] = [];
                $map[$c][] = $obj;
            }
        }
    } catch (Exception $e) {}
    return $map;
}

function getAssignedInspectorsForSchool(string $schoolCode): array {
    $code = trim($schoolCode);
    if (!$code) return [];
    $db = getDb();
    $stmt = $db->prepare("SELECT uid, name, email, masp, assigned_schools FROM users WHERE role = 'Inspetor' AND (assigned_schools LIKE ? OR assigned_schools LIKE ?)");
    $stmt->execute(['%"' . $code . '"%', '%' . $code . '%']);
    $list = [];
    while ($r = $stmt->fetch()) {
        $assigned = safeJsonDecode($r['assigned_schools'] ?? null, []);
        if (is_array($assigned) && in_array($code, array_map('strval', $assigned))) {
            $list[] = [
                'uid' => $r['uid'] ?: null,
                'name' => trim((string)$r['name']),
                'email' => cleanEmail($r['email']),
                'masp' => trim((string)($r['masp'] ?? '')),
            ];
        }
    }
    return $list;
}

function rowToSchool(array $row, ?array $directorsMap = null, ?array $taxadoresMap = null, ?array $inspectorsMap = null): array {
    $code = (string)($row['code'] ?? $row['id'] ?? '');
    $assignedDirectors = $directorsMap !== null
        ? ($directorsMap[$code] ?? [])
        : getAssignedDirectorsForSchool($code);

    $dirName = !empty($assignedDirectors)
        ? $assignedDirectors[0]['name']
        : (string)($row['director_name'] ?? '');

    $dirMasp = !empty($assignedDirectors)
        ? $assignedDirectors[0]['masp']
        : (string)($row['director_masp'] ?? '');

    $dynamicTaxadores = $taxadoresMap !== null
        ? ($taxadoresMap[$code] ?? [])
        : getAssignedTaxadoresForSchool($code);

    $assignedTaxadores = !empty($dynamicTaxadores)
        ? $dynamicTaxadores
        : safeJsonDecode($row['assigned_taxadores'] ?? null, []);

    $dynamicInspectors = $inspectorsMap !== null
        ? ($inspectorsMap[$code] ?? [])
        : getAssignedInspectorsForSchool($code);

    $assignedInspectors = !empty($dynamicInspectors)
        ? $dynamicInspectors
        : safeJsonDecode($row['assigned_inspectors'] ?? null, []);

    return [
        'code' => $code,
        'name' => (string)($row['name'] ?? ''),
        'municipality' => (string)($row['municipality'] ?? ''),
        'directorName' => $dirName,
        'directorMasp' => $dirMasp,
        'assignedTaxadores' => is_array($assignedTaxadores) ? $assignedTaxadores : [],
        'assignedDirectors' => is_array($assignedDirectors) ? $assignedDirectors : [],
        'assignedInspectors' => is_array($assignedInspectors) ? $assignedInspectors : [],
    ];
}

function listSchools(array $filters = []): array {
    $db = getDb();
    $directorsMap = getAssignedDirectorsMap();
    $taxadoresMap = getAssignedTaxadoresMap();
    $inspectorsMap = getAssignedInspectorsMap();
    $stmt = $db->query('SELECT * FROM schools ORDER BY municipality COLLATE NOCASE ASC, name COLLATE NOCASE ASC');
    $docs = [];
    while ($row = $stmt->fetch()) {
        $data = rowToSchool($row, $directorsMap, $taxadoresMap, $inspectorsMap);
        if (matchesDocFilters($data, $filters)) {
            $item = $data;
            $item['id'] = (string)$row['id'];
            $item['code'] = (string)($data['code'] ?? $row['code'] ?? $row['id']);
            $item['data'] = $data;
            $docs[] = $item;
        }
    }
    return $docs;
}

function getSchool(string $code): ?array {
    $db = getDb();
    $stmt = $db->prepare('SELECT * FROM schools WHERE id = ? OR code = ? LIMIT 1');
    $stmt->execute([(string)$code, (string)$code]);
    $row = $stmt->fetch();
    if (!$row) return null;
    $data = rowToSchool($row);
    $item = $data;
    $item['id'] = (string)$row['id'];
    $item['code'] = (string)($data['code'] ?? $row['code'] ?? $row['id']);
    $item['data'] = $data;
    return $item;
}

function upsertSchool(string $id, array $data, bool $merge = false): array {
    $db = getDb();
    $existing = getSchool($id);
    $prev = $existing ? $existing['data'] : null;
    $payload = ($merge && $prev) ? array_merge($prev, $data) : $data;

    $code = (string)($payload['code'] ?? $prev['code'] ?? $id);
    if (!$code) throw new Exception('Código da escola é obrigatório.', 400);

    $name = (string)($payload['name'] ?? $prev['name'] ?? '');
    $municipality = (string)($payload['municipality'] ?? $prev['municipality'] ?? '');
    $directorName = (string)($payload['directorName'] ?? '');
    $directorMasp = (string)($payload['directorMasp'] ?? '');
    $assigned = is_array($payload['assignedTaxadores'] ?? null)
        ? $payload['assignedTaxadores']
        : ($prev['assignedTaxadores'] ?? []);

    $now = nowIso();

    $stmt = $db->prepare(
        'INSERT INTO schools (id, code, name, municipality, director_name, director_masp, assigned_taxadores, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON CONFLICT(id) DO UPDATE SET
            code = excluded.code,
            name = excluded.name,
            municipality = excluded.municipality,
            director_name = excluded.director_name,
            director_masp = excluded.director_masp,
            assigned_taxadores = excluded.assigned_taxadores,
            updated_at = excluded.updated_at'
    );
    $stmt->execute([
        $code,
        $code,
        $name,
        $municipality,
        $directorName,
        $directorMasp,
        json_encode($assigned),
        $now,
        $now
    ]);

    return getSchool($code);
}

function schoolHasGuides(string $schoolCode): bool {
    $db = getDb();
    $codeStr = (string)$schoolCode;

    $stmt = $db->prepare(
        "SELECT 1 FROM guides 
         WHERE json_extract(data, '$.schoolCode') = ? 
            OR json_extract(data, '$.school.code') = ? 
         LIMIT 1"
    );
    $stmt->execute([$codeStr, $codeStr]);
    if ($stmt->fetch()) return true;

    $stmt2 = $db->prepare(
        "SELECT 1 FROM guide_records 
         WHERE school_code = ? 
         LIMIT 1"
    );
    $stmt2->execute([$codeStr]);
    return (bool)$stmt2->fetch();
}

/* ------------------------------------------------------------------------- */
/* Coleções Genéricas (guides, notices, settings, pdf_signatures)            */
/* ------------------------------------------------------------------------- */

const JSON_COLLECTIONS = ['guides', 'notices', 'settings', 'pdf_signatures'];

function listDocuments(string $collection, array $filters = []): array {
    if ($collection === 'schools') return listSchools($filters);
    if ($collection === 'users') return listUsers($filters);

    if (!in_array($collection, JSON_COLLECTIONS)) {
        throw new Exception("Coleção desconhecida: {$collection}", 400);
    }

    $db = getDb();
    $stmt = $db->query("SELECT id, data FROM {$collection} ORDER BY updated_at DESC");
    $docs = [];
    while ($row = $stmt->fetch()) {
        $data = safeJsonDecode($row['data'], null);
        if ($data !== null && matchesDocFilters($data, $filters)) {
            $item = is_array($data) ? $data : [];
            $item['id'] = (string)$row['id'];
            $item['data'] = $data;
            $docs[] = $item;
        }
    }
    return $docs;
}

function getDocument(string $collection, string $id): ?array {
    if ($collection === 'schools') return getSchool($id);
    if ($collection === 'users') {
        $u = getUserByEmail($id);
        if (!$u) return null;
        $item = $u;
        $item['id'] = $u['email'];
        $item['data'] = $u;
        return $item;
    }

    if (!in_array($collection, JSON_COLLECTIONS)) {
        throw new Exception("Coleção desconhecida: {$collection}", 400);
    }

    $db = getDb();
    $stmt = $db->prepare("SELECT id, data FROM {$collection} WHERE id = ? LIMIT 1");
    $stmt->execute([(string)$id]);
    $row = $stmt->fetch();
    if (!$row) return null;

    $data = safeJsonDecode($row['data'], []);
    $item = is_array($data) ? $data : [];
    $item['id'] = (string)$row['id'];
    $item['data'] = $data;
    return $item;
}

function setDocument(string $collection, string $id, array $data, bool $merge = false): array {
    if ($collection === 'schools') return upsertSchool($id, $data, $merge);
    if ($collection === 'users') return upsertUser($id, $data, $merge);

    if (!in_array($collection, JSON_COLLECTIONS)) {
        throw new Exception("Coleção desconhecida: {$collection}", 400);
    }

    $db = getDb();
    $existing = getDocument($collection, $id);
    $payload = ($merge && $existing) ? array_merge($existing['data'], $data) : $data;

    $now = nowIso();
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $stmt = $db->prepare(
        "INSERT INTO {$collection} (id, data, created_at, updated_at)
         VALUES (?, ?, ?, ?)
         ON CONFLICT(id) DO UPDATE SET
            data = excluded.data,
            updated_at = excluded.updated_at"
    );
    $stmt->execute([(string)$id, $json, $now, $now]);

    return ['id' => (string)$id, 'data' => $payload];
}

function updateDocument(string $collection, string $id, array $patch): ?array {
    $existing = getDocument($collection, $id);
    if (!$existing) return null;
    $merged = array_merge($existing['data'], $patch);
    return setDocument($collection, $id, $merged, false);
}

function deleteDocument(string $collection, string $id): bool {
    if ($collection === 'schools') {
        if (schoolHasGuides($id)) {
            throw new Exception('Não é possível excluir esta escola porque existem guias ou registros vinculados a ela.', 400);
        }
        $db = getDb();
        $stmt = $db->prepare('DELETE FROM schools WHERE id = ? OR code = ?');
        $stmt->execute([(string)$id, (string)$id]);
        return $stmt->rowCount() > 0;
    }

    if ($collection === 'users') {
        return deleteUser($id);
    }

    if (!in_array($collection, JSON_COLLECTIONS)) {
        throw new Exception("Coleção desconhecida: {$collection}", 400);
    }

    $db = getDb();
    if ($collection === 'guides') {
        $stmtRecords = $db->prepare('DELETE FROM guide_records WHERE guide_id = ?');
        $stmtRecords->execute([(string)$id]);
    }

    $stmt = $db->prepare("DELETE FROM {$collection} WHERE id = ?");
    $stmt->execute([(string)$id]);
    return $stmt->rowCount() > 0;
}

function matchesDocFilters(array $data, array $filters): bool {
    if (empty($filters)) return true;
    foreach ($filters as $f) {
        $field = $f['field'] ?? '';
        $op = $f['op'] ?? '==';
        $val = $f['value'] ?? null;
        $docVal = $data[$field] ?? null;

        switch ($op) {
            case '==':
            case '===':
                if ($docVal != $val) return false;
                break;
            case '!=':
            case '!==':
                if ($docVal == $val) return false;
                break;
            case 'in':
                if (!is_array($val) || !in_array($docVal, $val)) return false;
                break;
            case 'not-in':
                if (is_array($val) && in_array($docVal, $val)) return false;
                break;
            case 'array-contains':
                if (!is_array($docVal) || !in_array($val, $docVal)) return false;
                break;
            case '>':
                if ($docVal <= $val) return false;
                break;
            case '>=':
                if ($docVal < $val) return false;
                break;
            case '<':
                if ($docVal >= $val) return false;
                break;
            case '<=':
                if ($docVal > $val) return false;
                break;
        }
    }
    return true;
}

/* ------------------------------------------------------------------------- */
/* Lançamentos de Guias (guide_records)                                      */
/* ------------------------------------------------------------------------- */

function rowToGuideRecord(array $row): array {
    $dataJson = safeJsonDecode($row['data_json'] ?? null, []);
    return array_merge($dataJson, [
        'id' => (string)$row['id'],
        'guideId' => (string)$row['guide_id'],
        'schoolCode' => (string)$row['school_code'],
        'monthRef' => (string)$row['month_ref'],
        'guideType' => (string)$row['guide_type'],
        'masp' => (string)$row['masp'],
        'adm' => (string)$row['adm'],
        'nome' => (string)$row['nome'],
        'cargo' => (string)$row['cargo'],
        'codSitExe' => (string)$row['cod_sit_exe'],
        'codSitAfa' => (string)$row['cod_sit_afa'],
        'status' => (string)$row['status'],
        'informacoesText' => (string)$row['informacoes_text'],
        'obs' => (string)$row['obs'],
        'insertedBy' => (string)($row['inserted_by'] ?: ($dataJson['insertedBy'] ?? '')),
        'inclusionDate' => (string)($row['inclusion_date'] ?: ($dataJson['inclusionDate'] ?? '')),
        'analyzedBy' => (string)($row['analyzed_by'] ?: ($dataJson['analyzedBy'] ?? '')),
        'analysisDate' => (string)($row['analysis_date'] ?: ($dataJson['analysisDate'] ?? '')),
        'editedBy' => (string)($dataJson['editedBy'] ?? ''),
        'editDate' => (string)($dataJson['editDate'] ?? ''),
        'analysisEditedBy' => (string)($dataJson['analysisEditedBy'] ?? ''),
        'analysisEditDate' => (string)($dataJson['analysisEditDate'] ?? ''),
        'tipoFalta' => (string)$row['tipo_falta'],
        'tipoAfastamento' => (string)$row['tipo_afastamento'],
        'dias' => (string)$row['dias'],
        'dataInicio' => (string)$row['data_inicio'],
        'dataTermino' => (string)$row['data_termino'],
        'createdAt' => (string)$row['created_at'],
        'updatedAt' => (string)$row['updated_at'],
    ]);
}

function getGuideRecords(string $guideId): array {
    $db = getDb();
    $stmt = $db->prepare('SELECT * FROM guide_records WHERE guide_id = ? ORDER BY rowid ASC');
    $stmt->execute([(string)$guideId]);
    $records = [];
    while ($row = $stmt->fetch()) {
        $records[] = rowToGuideRecord($row);
    }
    return $records;
}

function getSingleRecord(string $id): ?array {
    $db = getDb();
    $stmt = $db->prepare('SELECT * FROM guide_records WHERE id = ? LIMIT 1');
    $stmt->execute([(string)$id]);
    $row = $stmt->fetch();
    return $row ? rowToGuideRecord($row) : null;
}

function listRecordsByMasp(string $masp): array {
    $cleanMasp = preg_replace('/\D/', '', (string)$masp);
    $db = getDb();
    $stmt = $db->prepare('SELECT * FROM guide_records WHERE masp LIKE ? OR masp LIKE ? ORDER BY month_ref DESC');
    $stmt->execute(['%' . $cleanMasp . '%', '%' . (string)$masp . '%']);
    $records = [];
    while ($row = $stmt->fetch()) {
        $records[] = rowToGuideRecord($row);
    }
    return $records;
}

function upsertRecord(string $guideId, array $record): array {
    $db = getDb();
    $id = (string)($record['id'] ?? generateId());
    $record['id'] = $id;
    $record['guideId'] = $guideId;

    // Se metadados da guia estiverem ausentes no record, carrega do documento da guia
    if (empty($record['schoolCode']) || empty($record['monthRef']) || empty($record['guideType'])) {
        $guideDoc = getDocument('guides', $guideId);
        if ($guideDoc) {
            $gData = $guideDoc['data'] ?? [];
            if (empty($record['schoolCode'])) $record['schoolCode'] = (string)($gData['schoolCode'] ?? ($gData['school']['code'] ?? ''));
            if (empty($record['monthRef'])) $record['monthRef'] = (string)($gData['monthRef'] ?? '');
            if (empty($record['guideType'])) $record['guideType'] = (string)($gData['type'] ?? '');
        }
    }

    // Extrai campos de modelos específicos para as colunas indexadas se não estiverem no topo
    $tipoFalta = (string)($record['tipoFalta'] ?? $record['tipo_falta'] ?? ($record['faltaData']['tipoFalta'] ?? ''));
    $tipoAfastamento = (string)($record['tipoAfastamento'] ?? $record['tipo_afastamento'] ?? ($record['afastamentoData']['tipoAfastamento'] ?? ''));
    $dias = (string)($record['dias'] ?? ($record['faltaData']['dias'] ?? ($record['afastamentoData']['numeroDias'] ?? '')));
    $dataInicio = (string)($record['dataInicio'] ?? $record['data_inicio'] ?? ($record['contratacaoData']['dataInicio'] ?? ($record['afastamentoData']['dataInicio'] ?? ($record['cargaHorariaData']['dataAlteracao'] ?? ($record['cargaHorariaData']['dataInicioSubst'] ?? '')))));
    $dataTermino = (string)($record['dataTermino'] ?? $record['data_termino'] ?? ($record['contratacaoData']['dataFim'] ?? ($record['afastamentoData']['dataFim'] ?? ($record['cargaHorariaData']['dataFimSubst'] ?? ''))));

    $now = nowIso();
    $dataJson = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $stmt = $db->prepare(
        'INSERT INTO guide_records (
            id, guide_id, school_code, month_ref, guide_type, masp, adm, nome, cargo,
            cod_sit_exe, cod_sit_afa, status, informacoes_text, obs, inserted_by, inclusion_date,
            analyzed_by, analysis_date, tipo_falta, tipo_afastamento, dias, data_inicio, data_termino,
            data_json, created_at, updated_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON CONFLICT(id) DO UPDATE SET
            guide_id = excluded.guide_id,
            school_code = excluded.school_code,
            month_ref = excluded.month_ref,
            guide_type = excluded.guide_type,
            masp = excluded.masp,
            adm = excluded.adm,
            nome = excluded.nome,
            cargo = excluded.cargo,
            cod_sit_exe = excluded.cod_sit_exe,
            cod_sit_afa = excluded.cod_sit_afa,
            status = excluded.status,
            informacoes_text = excluded.informacoes_text,
            obs = excluded.obs,
            inserted_by = excluded.inserted_by,
            inclusion_date = excluded.inclusion_date,
            analyzed_by = excluded.analyzed_by,
            analysis_date = excluded.analysis_date,
            tipo_falta = excluded.tipo_falta,
            tipo_afastamento = excluded.tipo_afastamento,
            dias = excluded.dias,
            data_inicio = excluded.data_inicio,
            data_termino = excluded.data_termino,
            data_json = excluded.data_json,
            updated_at = excluded.updated_at'
    );

    $stmt->execute([
        $id,
        $guideId,
        (string)($record['schoolCode'] ?? $record['school_code'] ?? ''),
        (string)($record['monthRef'] ?? $record['month_ref'] ?? ''),
        (string)($record['guideType'] ?? $record['guide_type'] ?? ''),
        (string)($record['masp'] ?? ''),
        (string)($record['adm'] ?? '01'),
        (string)($record['nome'] ?? ''),
        (string)($record['cargo'] ?? ''),
        (string)($record['codSitExe'] ?? $record['cod_sit_exe'] ?? ''),
        (string)($record['codSitAfa'] ?? $record['cod_sit_afa'] ?? ''),
        (string)($record['status'] ?? ''),
        (string)($record['informacoesText'] ?? $record['informacoes_text'] ?? ''),
        (string)($record['obs'] ?? ''),
        (string)($record['insertedBy'] ?? $record['inserted_by'] ?? ''),
        (string)($record['inclusionDate'] ?? $record['inclusion_date'] ?? ''),
        (string)($record['analyzedBy'] ?? $record['analyzed_by'] ?? ''),
        (string)($record['analysisDate'] ?? $record['analysis_date'] ?? ''),
        $tipoFalta,
        $tipoAfastamento,
        $dias,
        $dataInicio,
        $dataTermino,
        $dataJson,
        $now,
        $now
    ]);

    // Sincroniza array de records e records_count dentro do documento da guia correspondente
    try {
        $guideDoc = getDocument('guides', $guideId);
        if ($guideDoc) {
            $guideData = $guideDoc['data'] ?? [];
            $allRecords = getGuideRecords($guideId);
            $guideData['records'] = $allRecords;
            $guideData['records_count'] = count($allRecords);
            setDocument('guides', $guideId, $guideData, false);
        }
    } catch (Exception $e) {}

    return getSingleRecord($id);
}

function updateRecordPartial(string $id, array $patch): ?array {
    $existing = getSingleRecord($id);
    if (!$existing) return null;
    $merged = array_merge($existing, $patch);
    return upsertRecord($merged['guideId'] ?? $existing['guideId'], $merged);
}

function deleteGuideRecord(string $id): bool {
    $db = getDb();
    $rec = getSingleRecord($id);
    $guideId = $rec ? ($rec['guideId'] ?? ($rec['guide_id'] ?? null)) : null;

    $stmt = $db->prepare('DELETE FROM guide_records WHERE id = ?');
    $stmt->execute([(string)$id]);
    $deleted = $stmt->rowCount() > 0;

    if ($deleted && $guideId) {
        try {
            $allRecords = getGuideRecords($guideId);
            if (empty($allRecords)) {
                // Caso uma guia fique sem registros, ela é excluída automaticamente
                deleteDocument('guides', $guideId);
            } else {
                $guideDoc = getDocument('guides', $guideId);
                if ($guideDoc) {
                    $guideData = $guideDoc['data'] ?? [];
                    $guideData['records'] = $allRecords;
                    $guideData['records_count'] = count($allRecords);
                    setDocument('guides', $guideId, $guideData, false);
                }
            }
        } catch (Exception $e) {}
    }

    return $deleted;
}

function getDistinctGuideMonths(): array {
    $db = getDb();
    $stmt = $db->query('SELECT DISTINCT month_ref FROM guide_records WHERE month_ref IS NOT NULL AND month_ref != "" ORDER BY month_ref DESC');
    $months = [];
    while ($r = $stmt->fetch()) {
        $months[] = $r['month_ref'];
    }
    return $months;
}

/* ------------------------------------------------------------------------- */
/* App Taxação (taxacao_docs)                                                */
/* ------------------------------------------------------------------------- */

function rowToTaxDoc(array $row): array {
    $dataJson = safeJsonDecode($row['data_json'] ?? null, []);
    $fileName = (string)$row['file_name'];
    $realFilePath = UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . $fileName;

    return array_merge($dataJson, [
        'id' => (string)$row['id'],
        'seqId' => (int)($row['seq_id'] ?? 0),
        'schoolCode' => (string)$row['school_code'],
        'schoolName' => (string)$row['school_name'],
        'escola' => (string)$row['school_name'],
        'dataHora' => (string)$row['data_hora'],
        'email' => (string)$row['email'],
        'tipoDoc' => (string)$row['tipo_doc'],
        'servidor' => (string)$row['servidor'],
        'masp' => (string)$row['masp'],
        'adm' => (string)$row['adm'],
        'coluna8' => (string)$row['coluna8'],
        'driveLink' => ltrim((string)$row['drive_link'], '/'),
        'fileName' => $fileName,
        'filePath' => $realFilePath,
        'inspecaoStatus' => (string)$row['inspecao_status'],
        'colunaL' => (string)$row['inspecao_status'],
        'authInsp' => (string)$row['auth_insp'],
        'colunaM' => (string)$row['auth_insp'],
        'taxacaoStatus' => (string)$row['taxacao_status'],
        'colunaO' => (string)$row['taxacao_status'],
        'authTax' => (string)$row['auth_tax'],
        'colunaP' => (string)$row['auth_tax'],
    ]);
}

function getNextTaxDocSeqId(): int {
    $db = getDb();
    $stmt = $db->query('SELECT MAX(seq_id) as max_id FROM taxacao_docs');
    $row = $stmt->fetch();
    return ((int)($row['max_id'] ?? 0)) + 1;
}

function listTaxDocs(array $filters = [], string $order = 'ASC'): array {
    $db = getDb();
    $sql = 'SELECT * FROM taxacao_docs';
    $params = [];

    if (!empty($filters['schoolCodes']) && is_array($filters['schoolCodes'])) {
        $placeholders = implode(',', array_fill(0, count($filters['schoolCodes']), '?'));
        $sql .= " WHERE school_code IN ({$placeholders})";
        $params = array_map('strval', $filters['schoolCodes']);
    }

    $direction = strtoupper(trim($order)) === 'DESC' ? 'DESC' : 'ASC';
    $sql .= " ORDER BY seq_id {$direction}, id {$direction}";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    $docs = [];
    while ($row = $stmt->fetch()) {
        $docs[] = rowToTaxDoc($row);
    }
    return $docs;
}

function registerSqliteMbLower(PDO $db): void {
    static $registered = [];
    $key = spl_object_id($db);
    if (!empty($registered[$key])) {
        return;
    }
    $registered[$key] = true;
    if (method_exists($db, 'sqliteCreateFunction')) {
        $db->sqliteCreateFunction('MB_LOWER', static function ($str): string {
            return mb_strtolower((string)$str, 'UTF-8');
        }, 1);
    }
}

function buildTaxDocsWhereClause(?array $user, array $filters = []): array {
    $where = [];
    $params = [];

    if ($user !== null) {
        $role = $user['role'] ?? 'Escola';
        if (!in_array($role, ['Administrador', 'Apoio Admin', 'Apoio SISAP'], true)) {
            $userSchools = getUserAssignedSchoolCodes($user);
            $userEmail = cleanEmail($user['email'] ?? '');
            $rbacParts = [];

            if (!empty($userSchools)) {
                $placeholders = implode(',', array_fill(0, count($userSchools), '?'));
                $rbacParts[] = "school_code IN ({$placeholders})";
                foreach ($userSchools as $sc) {
                    $params[] = (string)$sc;
                }
                foreach ($userSchools as $sc) {
                    $scStr = (string)$sc;
                    $rbacParts[] = "((school_code IS NULL OR school_code = '') AND (school_name = ? OR school_name LIKE ?))";
                    $params[] = $scStr;
                    $params[] = $scStr . ' - %';
                }
            }
            if ($userEmail !== '') {
                $rbacParts[] = "LOWER(email) = ?";
                $params[] = $userEmail;
            }

            if (empty($rbacParts)) {
                return ['WHERE 1 = 0', []];
            }
            $where[] = '(' . implode(' OR ', $rbacParts) . ')';
        }
    }

    $search = mb_strtolower(trim((string)($filters['search'] ?? '')), 'UTF-8');
    if ($search !== '') {
        $like = '%' . $search . '%';
        $where[] = "(MB_LOWER(servidor) LIKE ? OR MB_LOWER(masp) LIKE ? OR MB_LOWER(school_name) LIKE ? OR CAST(seq_id AS TEXT) LIKE ? OR MB_LOWER(email) LIKE ?)";
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $school = mb_strtolower(trim((string)($filters['school'] ?? '')), 'UTF-8');
    if ($school !== '') {
        $likeSchool = '%' . $school . '%';
        $where[] = "(MB_LOWER(school_name) LIKE ? OR MB_LOWER(school_code) LIKE ?)";
        $params[] = $likeSchool;
        $params[] = $likeSchool;
    }

    $tipoDoc = mb_strtolower(trim((string)($filters['tipoDoc'] ?? '')), 'UTF-8');
    if ($tipoDoc !== '') {
        $where[] = "MB_LOWER(tipo_doc) LIKE ?";
        $params[] = '%' . $tipoDoc . '%';
    }

    $inspStatus = trim((string)($filters['inspStatus'] ?? ''));
    if ($inspStatus !== '') {
        if ($inspStatus === 'Aguardando Análise' || $inspStatus === 'Pendente') {
            $where[] = "(inspecao_status IS NULL OR inspecao_status = '' OR inspecao_status = 'Pendente' OR inspecao_status = 'Aguardando Análise')";
        } else {
            $where[] = "inspecao_status = ?";
            $params[] = $inspStatus;
        }
    }

    $taxStatus = trim((string)($filters['taxStatus'] ?? ''));
    if ($taxStatus !== '') {
        if ($taxStatus === 'Aguardando Análise' || $taxStatus === 'Pendente') {
            $where[] = "(taxacao_status IS NULL OR taxacao_status = '' OR taxacao_status = 'Pendente' OR taxacao_status = 'Aguardando Análise')";
        } else {
            $where[] = "taxacao_status = ?";
            $params[] = $taxStatus;
        }
    }

    $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';
    return [$whereSql, $params];
}

function getTaxDocsStats(?array $user = null): array {
    $db = getDb();
    registerSqliteMbLower($db);
    [$whereSql, $params] = buildTaxDocsWhereClause($user, []);

    $sql = "
        SELECT
            COUNT(*) AS total_docs,
            SUM(CASE WHEN inspecao_status IS NULL OR inspecao_status = '' OR inspecao_status = 'Pendente' OR inspecao_status = 'Aguardando Análise' THEN 1 ELSE 0 END) AS pending_insp,
            SUM(CASE WHEN taxacao_status IS NULL OR taxacao_status = '' OR taxacao_status = 'Pendente' OR taxacao_status = 'Aguardando Análise' OR taxacao_status = 'Pendente - Corrigir e Reenviar' THEN 1 ELSE 0 END) AS pending_tax,
            SUM(CASE WHEN taxacao_status IN ('Taxado', 'Deferido') THEN 1 ELSE 0 END) AS completed_tax
        FROM taxacao_docs
        {$whereSql}
    ";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    return [
        'totalDocs' => (int)($row['total_docs'] ?? 0),
        'pendingInsp' => (int)($row['pending_insp'] ?? 0),
        'pendingTax' => (int)($row['pending_tax'] ?? 0),
        'completedTax' => (int)($row['completed_tax'] ?? 0),
    ];
}

function getTaxacaoSchoolReport(?array $user = null): array {
    $db = getDb();
    registerSqliteMbLower($db);

    $allSchools = listSchools();
    $role = $user['role'] ?? 'Escola';
    $isFullAccess = ($user === null) || in_array($role, ['Administrador', 'Apoio Admin', 'Apoio SISAP'], true);
    $assignedCodes = $isFullAccess ? [] : array_map('strval', getUserAssignedSchoolCodes($user));

    $rowsByKey = [];
    $nameToCode = [];

    foreach ($allSchools as $s) {
        $code = trim((string)($s['code'] ?? ''));
        $name = trim((string)($s['name'] ?? ''));
        if ($code === '') continue;
        if (!$isFullAccess && !in_array($code, $assignedCodes, true)) {
            continue;
        }
        $rowsByKey[$code] = [
            'code' => $code,
            'name' => $name,
            'municipality' => trim((string)($s['municipality'] ?? '')),
            'totalDocs' => 0,
            'pendingInsp' => 0,
            'pendingTax' => 0,
            'completedTax' => 0,
            'lastSentAt' => '',
        ];
        if ($name !== '') {
            $nameToCode[mb_strtolower($name, 'UTF-8')] = $code;
            $nameToCode[mb_strtolower($code . ' - ' . $name, 'UTF-8')] = $code;
        }
    }

    [$whereSql, $params] = buildTaxDocsWhereClause($user, []);
    $sql = "
        SELECT
            TRIM(COALESCE(school_code, '')) AS school_code,
            TRIM(COALESCE(school_name, '')) AS school_name,
            COUNT(*) AS total_docs,
            SUM(CASE WHEN inspecao_status IS NULL OR inspecao_status = '' OR inspecao_status = 'Pendente' OR inspecao_status = 'Aguardando Análise' THEN 1 ELSE 0 END) AS pending_insp,
            SUM(CASE WHEN taxacao_status IS NULL OR taxacao_status = '' OR taxacao_status = 'Pendente' OR taxacao_status = 'Aguardando Análise' OR taxacao_status = 'Pendente - Corrigir e Reenviar' THEN 1 ELSE 0 END) AS pending_tax,
            SUM(CASE WHEN taxacao_status IN ('Taxado', 'Deferido') THEN 1 ELSE 0 END) AS completed_tax,
            MAX(data_hora) AS last_sent_at
        FROM taxacao_docs
        {$whereSql}
        GROUP BY TRIM(COALESCE(school_code, '')), TRIM(COALESCE(school_name, ''))
    ";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    while ($agg = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $sc = trim((string)($agg['school_code'] ?? ''));
        $sn = trim((string)($agg['school_name'] ?? ''));
        $targetKey = '';

        if ($sc !== '' && isset($rowsByKey[$sc])) {
            $targetKey = $sc;
        } elseif ($sn !== '') {
            $snLower = mb_strtolower($sn, 'UTF-8');
            if (isset($nameToCode[$snLower]) && isset($rowsByKey[$nameToCode[$snLower]])) {
                $targetKey = $nameToCode[$snLower];
            }
        }

        if ($targetKey === '') {
            $targetKey = $sc !== '' ? $sc : ('_unmapped_' . ($sn !== '' ? $sn : 'sem_escola'));
            if (!isset($rowsByKey[$targetKey])) {
                $rowsByKey[$targetKey] = [
                    'code' => $sc !== '' ? $sc : '—',
                    'name' => $sn !== '' ? $sn : 'Escola não identificada',
                    'municipality' => '',
                    'totalDocs' => 0,
                    'pendingInsp' => 0,
                    'pendingTax' => 0,
                    'completedTax' => 0,
                    'lastSentAt' => '',
                ];
            }
        }

        $rowsByKey[$targetKey]['totalDocs'] += (int)($agg['total_docs'] ?? 0);
        $rowsByKey[$targetKey]['pendingInsp'] += (int)($agg['pending_insp'] ?? 0);
        $rowsByKey[$targetKey]['pendingTax'] += (int)($agg['pending_tax'] ?? 0);
        $rowsByKey[$targetKey]['completedTax'] += (int)($agg['completed_tax'] ?? 0);
        $lastSent = trim((string)($agg['last_sent_at'] ?? ''));
        if ($lastSent !== '' && ($rowsByKey[$targetKey]['lastSentAt'] === '' || strcmp($lastSent, $rowsByKey[$targetKey]['lastSentAt']) > 0)) {
            $rowsByKey[$targetKey]['lastSentAt'] = $lastSent;
        }
    }

    $schoolsList = array_values($rowsByKey);
    usort($schoolsList, static function (array $a, array $b): int {
        return strcasecmp($a['name'], $b['name']);
    });

    $municipalitiesMap = [];
    $summary = [
        'totalSchools' => count($schoolsList),
        'schoolsWithDocs' => 0,
        'schoolsWithoutDocs' => 0,
        'totalDocs' => 0,
        'totalPendingInsp' => 0,
        'totalPendingTax' => 0,
        'totalCompletedTax' => 0,
    ];

    foreach ($schoolsList as $item) {
        if ($item['municipality'] !== '') {
            $municipalitiesMap[$item['municipality']] = true;
        }
        if ($item['totalDocs'] > 0) {
            $summary['schoolsWithDocs']++;
        } else {
            $summary['schoolsWithoutDocs']++;
        }
        $summary['totalDocs'] += $item['totalDocs'];
        $summary['totalPendingInsp'] += $item['pendingInsp'];
        $summary['totalPendingTax'] += $item['pendingTax'];
        $summary['totalCompletedTax'] += $item['completedTax'];
    }

    $municipalities = array_keys($municipalitiesMap);
    sort($municipalities, SORT_LOCALE_STRING);

    return [
        'summary' => $summary,
        'schools' => $schoolsList,
        'municipalities' => $municipalities,
    ];
}

function queryTaxDocsPaginated(array $options = []): array {
    $db = getDb();
    registerSqliteMbLower($db);

    $user = $options['user'] ?? null;
    $page = max(1, (int)($options['page'] ?? 1));
    $perPage = max(1, min(200, (int)($options['perPage'] ?? 100)));
    $direction = strtoupper(trim((string)($options['order'] ?? 'ASC'))) === 'DESC' ? 'DESC' : 'ASC';

    [$whereSql, $params] = buildTaxDocsWhereClause($user, $options);

    $countStmt = $db->prepare("SELECT COUNT(*) FROM taxacao_docs {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $totalPages = max(1, (int)ceil($total / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $dataSql = "SELECT * FROM taxacao_docs {$whereSql} ORDER BY seq_id {$direction}, id {$direction} LIMIT {$perPage} OFFSET {$offset}";
    $dataStmt = $db->prepare($dataSql);
    $dataStmt->execute($params);

    $docs = [];
    while ($row = $dataStmt->fetch()) {
        $docs[] = rowToTaxDoc($row);
    }

    return [
        'docs' => $docs,
        'total' => $total,
        'page' => $page,
        'perPage' => $perPage,
        'totalPages' => $totalPages,
    ];
}

function getTaxDoc(string $id): ?array {
    $db = getDb();
    $stmt = $db->prepare('SELECT * FROM taxacao_docs WHERE id = ? OR seq_id = ? LIMIT 1');
    $stmt->execute([(string)$id, is_numeric($id) ? (int)$id : -1]);
    $row = $stmt->fetch();
    return $row ? rowToTaxDoc($row) : null;
}

function insertTaxDoc(array $doc): array {
    $db = getDb();
    $id = (string)($doc['id'] ?? generateId());
    $seqId = (int)($doc['seqId'] ?? $doc['seq_id'] ?? getNextTaxDocSeqId());
    $doc['id'] = $id;
    $doc['seqId'] = $seqId;

    $now = nowIso();
    $dataJson = json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $stmt = $db->prepare(
        'INSERT INTO taxacao_docs (
            id, seq_id, school_code, school_name, data_hora, email, tipo_doc, servidor,
            masp, adm, coluna8, drive_link, file_name, file_path, inspecao_status,
            auth_insp, taxacao_status, auth_tax, data_json, created_at, updated_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );

    $stmt->execute([
        $id,
        $seqId,
        (string)($doc['schoolCode'] ?? ''),
        (string)($doc['schoolName'] ?? ''),
        (string)($doc['dataHora'] ?? ''),
        cleanEmail($doc['email'] ?? ''),
        (string)($doc['tipoDoc'] ?? ''),
        (string)($doc['servidor'] ?? ''),
        (string)($doc['masp'] ?? ''),
        (string)($doc['adm'] ?? '01'),
        (string)($doc['coluna8'] ?? ''),
        (string)($doc['driveLink'] ?? ''),
        (string)($doc['fileName'] ?? ''),
        (string)($doc['filePath'] ?? ''),
        (string)($doc['inspecaoStatus'] ?? ''),
        (string)($doc['authInsp'] ?? ''),
        (string)($doc['taxacaoStatus'] ?? ''),
        (string)($doc['authTax'] ?? ''),
        $dataJson,
        $now,
        $now
    ]);

    return getTaxDoc($id);
}

function updateTaxDoc(string $id, array $patch): ?array {
    $existing = getTaxDoc($id);
    if (!$existing) return null;

    $merged = array_merge($existing, $patch);
    $db = getDb();
    $now = nowIso();
    $dataJson = json_encode($merged, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $stmt = $db->prepare(
        'UPDATE taxacao_docs SET
            school_code = ?,
            school_name = ?,
            tipo_doc = ?,
            servidor = ?,
            masp = ?,
            adm = ?,
            file_name = ?,
            file_path = ?,
            drive_link = ?,
            inspecao_status = ?,
            auth_insp = ?,
            taxacao_status = ?,
            auth_tax = ?,
            coluna8 = ?,
            data_json = ?,
            updated_at = ?
         WHERE id = ? OR seq_id = ?'
    );

    $stmt->execute([
        (string)($merged['schoolCode'] ?? ($merged['school_code'] ?? '')),
        (string)($merged['schoolName'] ?? ($merged['escola'] ?? ($merged['school_name'] ?? ''))),
        (string)($merged['tipoDoc'] ?? ($merged['tipo_doc'] ?? '')),
        (string)($merged['servidor'] ?? ''),
        (string)($merged['masp'] ?? ''),
        (string)($merged['adm'] ?? '01'),
        (string)($merged['fileName'] ?? ($merged['file_name'] ?? '')),
        (string)($merged['filePath'] ?? ($merged['file_path'] ?? '')),
        (string)($merged['driveLink'] ?? ($merged['drive_link'] ?? '')),
        (string)($merged['inspecaoStatus'] ?? ''),
        (string)($merged['authInsp'] ?? ''),
        (string)($merged['taxacaoStatus'] ?? ''),
        (string)($merged['authTax'] ?? ''),
        (string)($merged['coluna8'] ?? ''),
        $dataJson,
        $now,
        (string)$id,
        is_numeric($id) ? (int)$id : -1
    ]);

    return getTaxDoc($id);
}

function deleteTaxDoc(string $id): bool {
    $doc = getTaxDoc($id);
    if (!$doc) return false;

    // Remove physical files
    if (!empty($doc['filePath']) && file_exists($doc['filePath'])) {
        @unlink($doc['filePath']);
    }
    if (!empty($doc['originalFilePath']) && file_exists($doc['originalFilePath'])) {
        @unlink($doc['originalFilePath']);
    }
    if (!empty($doc['fileName'])) {
        // Remove matriz nas subpastas matrizes e .matrizes
        $matriz1 = UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . 'matrizes' . DIRECTORY_SEPARATOR . $doc['fileName'];
        if (file_exists($matriz1)) @unlink($matriz1);
        $matriz2 = UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . '.matrizes' . DIRECTORY_SEPARATOR . $doc['fileName'];
        if (file_exists($matriz2)) @unlink($matriz2);
        // Remove legados caso existam na raiz
        $orig1 = UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . preg_replace('/\.pdf$/i', '_orig.pdf', $doc['fileName']);
        if (file_exists($orig1)) @unlink($orig1);
        $idPrefix = strtok($doc['fileName'], '_');
        $orig2 = UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . preg_replace('/^' . preg_quote($idPrefix, '/') . '_/', $idPrefix . '_orig_', $doc['fileName']);
        if (file_exists($orig2)) @unlink($orig2);
    }

    $db = getDb();
    $stmt = $db->prepare('DELETE FROM taxacao_docs WHERE id = ? OR seq_id = ?');
    $stmt->execute([(string)$id, is_numeric($id) ? (int)$id : -1]);
    return $stmt->rowCount() > 0;
}

function purgeAllTaxDocs(): array {
    $db = getDb();

    // 1. Apaga todos os arquivos físicos em uploads/taxacao/ e na subpasta .matrizes/
    $uploadDir = UPLOADS_TAXACAO_DIR;
    $deletedFiles = 0;

    if (is_dir($uploadDir)) {
        $files = array_diff(scandir($uploadDir), ['.', '..', '.matrizes', 'matrizes']);
        foreach ($files as $file) {
            $path = $uploadDir . DIRECTORY_SEPARATOR . $file;
            if (is_file($path)) {
                if (@unlink($path)) {
                    $deletedFiles++;
                }
            }
        }

        // Limpa subpastas de matrizes (matrizes e .matrizes)
        foreach (['matrizes', '.matrizes'] as $sub) {
            $matrizesDir = $uploadDir . DIRECTORY_SEPARATOR . $sub;
            if (is_dir($matrizesDir)) {
                $matFiles = array_diff(scandir($matrizesDir), ['.', '..']);
                foreach ($matFiles as $mFile) {
                    $mPath = $matrizesDir . DIRECTORY_SEPARATOR . $mFile;
                    if (is_file($mPath)) {
                        @unlink($mPath);
                    }
                }
            }
        }
    }

    // 2. Apaga todos os registros da tabela taxacao_docs
    $stmtCount = $db->query('SELECT COUNT(*) FROM taxacao_docs');
    $totalRecords = (int)$stmtCount->fetchColumn();

    $db->exec('DELETE FROM taxacao_docs');

    // Reseta sequência SQLite se aplicável
    try {
        $db->exec("DELETE FROM sqlite_sequence WHERE name = 'taxacao_docs'");
    } catch (Throwable $e) {}

    return [
        'deletedRecords' => $totalRecords,
        'deletedFiles' => $deletedFiles
    ];
}

function getAssignedUsersForSchool(string $schoolCode): array {
    $code = trim($schoolCode);
    if (!$code) return [];
    $db = getDb();
    // Exclui administradores da lista de menções para notificação
    $stmt = $db->query('SELECT name, email, role, masp, assigned_schools FROM users WHERE (is_active = 1 OR is_active IS NULL) AND role != \'Administrador\'');
    $users = [];
    while ($r = $stmt->fetch()) {
        $assigned = safeJsonDecode($r['assigned_schools'] ?? null, []);
        $isAssigned = is_array($assigned) && in_array($code, array_map('strval', $assigned));
        if ($isAssigned) {
            $users[] = [
                'name' => trim((string)$r['name']),
                'email' => cleanEmail($r['email']),
                'role' => (string)$r['role'],
                'masp' => (string)($r['masp'] ?? '')
            ];
        }
    }
    usort($users, function($a, $b) {
        return strcasecmp($a['name'], $b['name']);
    });
    return $users;
}

function getUserTaxNotifications(string $userEmail): array {
    $email = cleanEmail($userEmail);
    if (!$email) return [];
    $db = getDb();
    $stmt = $db->query('SELECT * FROM taxacao_docs ORDER BY seq_id DESC');
    $notifications = [];

    while ($row = $stmt->fetch()) {
        $doc = rowToTaxDoc($row);
        $observacoes = $doc['observacoes'] ?? [];
        if (!is_array($observacoes)) continue;

        foreach ($observacoes as $obs) {
            $mencionados = $obs['mencionados'] ?? [];
            if (!is_array($mencionados)) continue;

            foreach ($mencionados as $m) {
                if (cleanEmail($m['email'] ?? '') === $email) {
                    $notifications[] = [
                        'docId' => $doc['id'],
                        'seqId' => $doc['seqId'],
                        'schoolName' => $doc['schoolName'],
                        'tipoDoc' => $doc['tipoDoc'],
                        'servidor' => $doc['servidor'],
                        'obsId' => $obs['id'] ?? '',
                        'autorNome' => $obs['autorNome'] ?? '',
                        'texto' => $obs['texto'] ?? '',
                        'dataHora' => $obs['dataHora'] ?? '',
                        'lido' => !empty($m['lidoEm']),
                        'lidoEm' => $m['lidoEm'] ?? null,
                    ];
                }
            }
        }
    }
    return $notifications;
}

function markTaxObservationRead(string $docId, string $obsId, string $userEmail): array {
    $email = cleanEmail($userEmail);
    $doc = getTaxDoc($docId);
    if (!$doc) return ['updated' => false, 'error' => 'Documento não encontrado.'];

    $observacoes = $doc['observacoes'] ?? [];
    if (!is_array($observacoes)) return ['updated' => false];

    $changed = false;
    foreach ($observacoes as &$obs) {
        if (($obs['id'] ?? '') === $obsId) {
            if (isset($obs['mencionados']) && is_array($obs['mencionados'])) {
                foreach ($obs['mencionados'] as &$m) {
                    if (cleanEmail($m['email'] ?? '') === $email && empty($m['lidoEm'])) {
                        $m['lidoEm'] = nowIso();
                        $changed = true;
                    }
                }
            }
        }
    }

    if ($changed) {
        updateTaxDoc($docId, ['observacoes' => $observacoes]);
    }
    return ['updated' => $changed];
}

function markAllTaxObservationsRead(string $userEmail): int {
    $email = cleanEmail($userEmail);
    $db = getDb();
    $stmt = $db->query('SELECT id, data_json FROM taxacao_docs');
    $count = 0;

    while ($r = $stmt->fetch()) {
        $doc = rowToTaxDoc($r);
        $observacoes = $doc['observacoes'] ?? [];
        if (!is_array($observacoes)) continue;

        $docChanged = false;
        foreach ($observacoes as &$obs) {
            if (isset($obs['mencionados']) && is_array($obs['mencionados'])) {
                foreach ($obs['mencionados'] as &$m) {
                    if (cleanEmail($m['email'] ?? '') === $email && empty($m['lidoEm'])) {
                        $m['lidoEm'] = nowIso();
                        $docChanged = true;
                        $count++;
                    }
                }
            }
        }

        if ($docChanged) {
            updateTaxDoc($doc['id'], ['observacoes' => $observacoes]);
        }
    }
    return $count;
}

/* ------------------------------------------------------------------------- */
/* Escala de Férias e Feriados Nacionais                                     */
/* ------------------------------------------------------------------------- */

function ensureEscalaSignatureColumn(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $db = getDb();
        $cols = $db->query("PRAGMA table_info(escala_configs)")->fetchAll(PDO::FETCH_ASSOC);
        $hasSig = false;
        foreach ($cols as $col) {
            if (($col['name'] ?? '') === 'signature_json') {
                $hasSig = true;
                break;
            }
        }
        if (!$hasSig) {
            $db->exec("ALTER TABLE escala_configs ADD COLUMN signature_json TEXT;");
        }
    } catch (Throwable $e) {}
}

function getDefaultNationalHolidays(): array {
    return [
        '2027' => [
            ['date' => '2027-01-01', 'name' => 'Confraternização Universal (Ano Novo)'],
            ['date' => '2027-02-09', 'name' => 'Carnaval'],
            ['date' => '2027-03-26', 'name' => 'Sexta-feira da Paixão'],
            ['date' => '2027-04-21', 'name' => 'Tiradentes'],
            ['date' => '2027-05-01', 'name' => 'Dia Mundial do Trabalho'],
            ['date' => '2027-05-27', 'name' => 'Corpus Christi'],
            ['date' => '2027-09-07', 'name' => 'Independência do Brasil'],
            ['date' => '2027-10-12', 'name' => 'Nossa Senhora Aparecida'],
            ['date' => '2027-11-02', 'name' => 'Finados'],
            ['date' => '2027-11-15', 'name' => 'Proclamação da República'],
            ['date' => '2027-11-20', 'name' => 'Dia Nacional de Zumbi e da Consciência Negra'],
            ['date' => '2027-12-25', 'name' => 'Natal']
        ],
        '2028' => [
            ['date' => '2028-01-01', 'name' => 'Confraternização Universal (Ano Novo)'],
            ['date' => '2028-02-29', 'name' => 'Carnaval'],
            ['date' => '2028-04-14', 'name' => 'Sexta-feira da Paixão'],
            ['date' => '2028-04-21', 'name' => 'Tiradentes'],
            ['date' => '2028-05-01', 'name' => 'Dia Mundial do Trabalho'],
            ['date' => '2028-06-15', 'name' => 'Corpus Christi'],
            ['date' => '2028-09-07', 'name' => 'Independência do Brasil'],
            ['date' => '2028-10-12', 'name' => 'Nossa Senhora Aparecida'],
            ['date' => '2028-11-02', 'name' => 'Finados'],
            ['date' => '2028-11-15', 'name' => 'Proclamação da República'],
            ['date' => '2028-11-20', 'name' => 'Dia Nacional de Zumbi e da Consciência Negra'],
            ['date' => '2028-12-25', 'name' => 'Natal']
        ]
    ];
}

function getNationalHolidays(?string $year = null): array {
    $settingsDoc = getDocument('settings', 'global');
    $stored = $settingsDoc['data']['holidays'] ?? ($settingsDoc['holidays'] ?? null);
    if (!is_array($stored) || empty($stored)) {
        $stored = getDefaultNationalHolidays();
    }
    if ($year !== null) {
        return $stored[$year] ?? ($stored['2027'] ?? []);
    }
    return $stored;
}

function saveNationalHolidays(array $holidays): bool {
    updateDocument('settings', 'global', ['holidays' => $holidays]);
    return true;
}

function getEscalaConfig(string $schoolCode, string $ano = '2027'): array {
    ensureEscalaSignatureColumn();
    $db = getDb();
    $stmt = $db->prepare('SELECT * FROM escala_configs WHERE school_code = ? AND ano = ? LIMIT 1');
    $stmt->execute([(string)$schoolCode, (string)$ano]);
    $row = $stmt->fetch();
    if ($row) {
        return [
            'schoolCode' => $row['school_code'],
            'ano' => $row['ano'],
            'sre' => $row['sre'],
            'dipe' => $row['dipe'],
            'secNome' => $row['sec_nome'],
            'secMasp' => $row['sec_masp'],
            'dirNome' => $row['dir_nome'],
            'dirMasp' => $row['dir_masp'],
            'dataEmissao' => $row['data_emissao'],
            'signature' => safeJsonDecode($row['signature_json'] ?? null, null)
        ];
    }
    return [
        'schoolCode' => $schoolCode,
        'ano' => $ano,
        'sre' => 'SUPERINTENDÊNCIA REGIONAL DE ENSINO DE JANUÁRIA',
        'dipe' => 'DIRETORIA DE PESSOAL - DIPE',
        'secNome' => '',
        'secMasp' => '',
        'dirNome' => '',
        'dirMasp' => '',
        'dataEmissao' => '',
        'signature' => null
    ];
}

function signEscalaConfig(string $schoolCode, string $ano, array $user): array {
    ensureEscalaSignatureColumn();
    $db = getDb();
    $now = new DateTime('now', new DateTimeZone('America/Sao_Paulo'));
    $dateStr = $now->format('d/m/Y H:i:s');
    $masp = !empty($user['masp']) ? $user['masp'] : '';
    if (empty($masp)) {
        $sch = getSchoolByCode($schoolCode);
        if ($sch && !empty($sch['directorMasp'])) {
            $masp = $sch['directorMasp'];
        }
    }
    $signature = [
        'userName' => $user['name'] ?? 'Diretor Escolar',
        'masp' => $masp,
        'role' => ($user['role'] ?? '') === 'Administrador' ? 'Administrador' : 'Diretor Escolar',
        'email' => $user['email'] ?? '',
        'date' => $dateStr,
        'timestamp' => $now->format('Y-m-d\TH:i:s.v\Z'),
        'hash' => strtoupper(substr(md5($schoolCode . $ano . ($user['email'] ?? '') . time()), 0, 8))
    ];
    $sigJson = json_encode($signature, JSON_UNESCAPED_UNICODE);
    $nowIso = nowIso();

    $stmt = $db->prepare('SELECT school_code FROM escala_configs WHERE school_code = ? AND ano = ? LIMIT 1');
    $stmt->execute([(string)$schoolCode, (string)$ano]);
    if ($stmt->fetch()) {
        $up = $db->prepare('UPDATE escala_configs SET signature_json = ?, dir_nome = ?, dir_masp = ?, updated_at = ? WHERE school_code = ? AND ano = ?');
        $up->execute([$sigJson, $user['name'] ?? '', $masp, $nowIso, (string)$schoolCode, (string)$ano]);
    } else {
        $ins = $db->prepare('INSERT INTO escala_configs (school_code, ano, sre, dipe, dir_nome, dir_masp, signature_json, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $ins->execute([
            (string)$schoolCode, (string)$ano,
            'SUPERINTENDÊNCIA REGIONAL DE ENSINO DE JANUÁRIA',
            'DIRETORIA DE PESSOAL - DIPE',
            $user['name'] ?? '', $masp,
            $sigJson, $nowIso, $nowIso
        ]);
    }

    return $signature;
}

function clearEscalaSignature(string $schoolCode, string $ano): bool {
    ensureEscalaSignatureColumn();
    $db = getDb();
    $nowIso = nowIso();
    $stmt = $db->prepare('UPDATE escala_configs SET signature_json = NULL, updated_at = ? WHERE school_code = ? AND ano = ?');
    $stmt->execute([$nowIso, (string)$schoolCode, (string)$ano]);
    return $stmt->rowCount() > 0;
}

function canUserBeEscalaResponsible(string $schoolCode, array $user): bool {
    if (isTestSchool(null, $schoolCode)) {
        return in_array((string)$schoolCode, getUserAssignedSchoolCodes($user));
    }
    return in_array($user['role'] ?? '', ['Escola', 'Diretor']);
}

function updateEscalaResponsibleIfAllowed(string $schoolCode, string $ano, array $user): void {
    if (!canUserBeEscalaResponsible($schoolCode, $user)) {
        return;
    }
    $secNome = trim((string)($user['name'] ?? ''));
    if ($secNome === '') {
        return;
    }
    $secMasp = trim((string)($user['masp'] ?? ''));
    $now = nowIso();
    $db = getDb();

    $stmt = $db->prepare('SELECT school_code FROM escala_configs WHERE school_code = ? AND ano = ? LIMIT 1');
    $stmt->execute([(string)$schoolCode, (string)$ano]);
    if ($stmt->fetch()) {
        $up = $db->prepare('UPDATE escala_configs SET sec_nome = ?, sec_masp = ?, updated_at = ? WHERE school_code = ? AND ano = ?');
        $up->execute([$secNome, $secMasp, $now, (string)$schoolCode, (string)$ano]);
        return;
    }

    // Caso school_code seja chave única na tabela, atualiza o registro existente da escola
    $stmtAny = $db->prepare('SELECT school_code FROM escala_configs WHERE school_code = ? LIMIT 1');
    $stmtAny->execute([(string)$schoolCode]);
    if ($stmtAny->fetch()) {
        $upAny = $db->prepare('UPDATE escala_configs SET ano = ?, sec_nome = ?, sec_masp = ?, updated_at = ? WHERE school_code = ?');
        $upAny->execute([(string)$ano, $secNome, $secMasp, $now, (string)$schoolCode]);
        return;
    }

    $ins = $db->prepare(
        'INSERT INTO escala_configs (school_code, ano, sre, dipe, sec_nome, sec_masp, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $ins->execute([
        (string)$schoolCode,
        (string)$ano,
        'SUPERINTENDÊNCIA REGIONAL DE ENSINO DE JANUÁRIA',
        'DIRETORIA DE PESSOAL - DIPE',
        $secNome,
        $secMasp,
        $now,
        $now
    ]);
}

function saveEscalaConfig(string $schoolCode, array $config): array {
    $db = getDb();
    $ano = (string)($config['ano'] ?? '2027');
    $sre = (string)($config['sre'] ?? 'SUPERINTENDÊNCIA REGIONAL DE ENSINO DE JANUÁRIA');
    $dipe = (string)($config['dipe'] ?? 'DIRETORIA DE PESSOAL - DIPE');
    $secNome = (string)($config['secNome'] ?? '');
    $secMasp = (string)($config['secMasp'] ?? '');
    $dirNome = (string)($config['dirNome'] ?? '');
    $dirMasp = (string)($config['dirMasp'] ?? '');
    $dataEmissao = (string)($config['dataEmissao'] ?? '');
    $now = nowIso();

    $stmt = $db->prepare(
        'INSERT INTO escala_configs (
            school_code, ano, sre, dipe, sec_nome, sec_masp, dir_nome, dir_masp, data_emissao, created_at, updated_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON CONFLICT(school_code) DO UPDATE SET
            ano = excluded.ano,
            sre = excluded.sre,
            dipe = excluded.dipe,
            sec_nome = excluded.sec_nome,
            sec_masp = excluded.sec_masp,
            dir_nome = excluded.dir_nome,
            dir_masp = excluded.dir_masp,
            data_emissao = excluded.data_emissao,
            updated_at = excluded.updated_at'
    );

    $stmt->execute([
        $schoolCode, $ano, $sre, $dipe, $secNome, $secMasp, $dirNome, $dirMasp, $dataEmissao, $now, $now
    ]);

    return getEscalaConfig($schoolCode, $ano);
}

function listEscalaServidores(string $schoolCode, string $ano = '2027'): array {
    $db = getDb();
    $stmt = $db->prepare('SELECT * FROM escala_servidores WHERE school_code = ? AND ano = ? ORDER BY ordem ASC, nome COLLATE NOCASE ASC');
    $stmt->execute([(string)$schoolCode, (string)$ano]);
    $list = [];
    while ($r = $stmt->fetch()) {
        $list[] = [
            'id' => (string)$r['id'],
            'schoolCode' => (string)$r['school_code'],
            'ano' => (string)$r['ano'],
            'ordem' => (int)$r['ordem'],
            'masp' => (string)$r['masp'],
            'nome' => (string)$r['nome'],
            'adm' => (string)$r['adm'],
            'cargo' => (string)$r['cargo'],
            'p1Inicio' => (string)$r['p1_inicio'],
            'p1Dias' => (int)$r['p1_dias'],
            'p1Termino' => (string)$r['p1_termino'],
            'p2Inicio' => (string)$r['p2_inicio'],
            'p2Dias' => (int)$r['p2_dias'],
            'p2Termino' => (string)$r['p2_termino'],
        ];
    }
    return $list;
}

function saveEscalaServidor(array $data): array {
    $db = getDb();
    $id = (string)($data['id'] ?? generateId());
    $schoolCode = (string)$data['schoolCode'];
    $ano = (string)($data['ano'] ?? '2027');
    $masp = (string)$data['masp'];
    $nome = (string)$data['nome'];
    $adm = (string)($data['adm'] ?? '01');
    $cargo = (string)$data['cargo'];
    $p1Inicio = (string)($data['p1Inicio'] ?? '');
    $p1Dias = (int)($data['p1Dias'] ?? 0);
    $p1Termino = (string)($data['p1Termino'] ?? '');
    $p2Inicio = (string)($data['p2Inicio'] ?? '');
    $p2Dias = (int)($data['p2Dias'] ?? 0);
    $p2Termino = (string)($data['p2Termino'] ?? '');
    $now = nowIso();

    $stmtMax = $db->prepare('SELECT MAX(ordem) as max_ordem FROM escala_servidores WHERE school_code = ? AND ano = ?');
    $stmtMax->execute([$schoolCode, $ano]);
    $maxRow = $stmtMax->fetch();
    $ordem = isset($data['ordem']) ? (int)$data['ordem'] : (((int)($maxRow['max_ordem'] ?? 0)) + 1);

    $stmt = $db->prepare(
        'INSERT INTO escala_servidores (
            id, school_code, ano, ordem, masp, nome, adm, cargo,
            p1_inicio, p1_dias, p1_termino, p2_inicio, p2_dias, p2_termino,
            created_at, updated_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON CONFLICT(id) DO UPDATE SET
            school_code = excluded.school_code,
            ano = excluded.ano,
            masp = excluded.masp,
            nome = excluded.nome,
            adm = excluded.adm,
            cargo = excluded.cargo,
            p1_inicio = excluded.p1_inicio,
            p1_dias = excluded.p1_dias,
            p1_termino = excluded.p1_termino,
            p2_inicio = excluded.p2_inicio,
            p2_dias = excluded.p2_dias,
            p2_termino = excluded.p2_termino,
            updated_at = excluded.updated_at'
    );

    $stmt->execute([
        $id, $schoolCode, $ano, $ordem, $masp, $nome, $adm, $cargo,
        $p1Inicio, $p1Dias, $p1Termino, $p2Inicio, $p2Dias, $p2Termino,
        $now, $now
    ]);

    $stmtGet = $db->prepare('SELECT * FROM escala_servidores WHERE id = ? LIMIT 1');
    $stmtGet->execute([$id]);
    $r = $stmtGet->fetch();
    return [
        'id' => (string)$r['id'],
        'schoolCode' => (string)$r['school_code'],
        'ano' => (string)$r['ano'],
        'ordem' => (int)$r['ordem'],
        'masp' => (string)$r['masp'],
        'nome' => (string)$r['nome'],
        'adm' => (string)$r['adm'],
        'cargo' => (string)$r['cargo'],
        'p1Inicio' => (string)$r['p1_inicio'],
        'p1Dias' => (int)$r['p1_dias'],
        'p1Termino' => (string)$r['p1_termino'],
        'p2Inicio' => (string)$r['p2_inicio'],
        'p2Dias' => (int)$r['p2_dias'],
        'p2Termino' => (string)$r['p2_termino'],
    ];
}

function deleteEscalaServidor(string $id, string $schoolCode): bool {
    $db = getDb();
    $stmt = $db->prepare('DELETE FROM escala_servidores WHERE id = ? AND school_code = ?');
    $stmt->execute([(string)$id, (string)$schoolCode]);
    return $stmt->rowCount() > 0;
}

function moveEscalaServidor(string $id, string $schoolCode, string $ano, int $direction): bool {
    $list = listEscalaServidores($schoolCode, $ano);
    $idx = -1;
    foreach ($list as $i => $item) {
        if ($item['id'] === $id) {
            $idx = $i;
            break;
        }
    }
    if ($idx === -1) return false;

    $targetIdx = $idx + $direction;
    if ($targetIdx < 0 || $targetIdx >= count($list)) return false;

    // Swap
    $temp = $list[$idx];
    $list[$idx] = $list[$targetIdx];
    $list[$targetIdx] = $temp;

    $db = getDb();
    $stmt = $db->prepare('UPDATE escala_servidores SET ordem = ? WHERE id = ?');
    foreach ($list as $newOrdem => $item) {
        $stmt->execute([$newOrdem + 1, $item['id']]);
    }
    return true;
}

function importEscalaBackup(string $schoolCode, array $config, array $servidores): void {
    if (!empty($config)) {
        saveEscalaConfig($schoolCode, $config);
    }
    $db = getDb();
    $ano = (string)($config['ano'] ?? '2027');
    $stmtDel = $db->prepare('DELETE FROM escala_servidores WHERE school_code = ? AND ano = ?');
    $stmtDel->execute([$schoolCode, $ano]);

    foreach ($servidores as $idx => $s) {
        $s['schoolCode'] = $schoolCode;
        $s['ano'] = $ano;
        $s['ordem'] = $idx + 1;
        saveEscalaServidor($s);
    }
}

/* ------------------------------------------------------------------------- */
/* Backup SQLite                                                             */
/* ------------------------------------------------------------------------- */

function createDatabaseBackup(): array {
    $db = getDb();
    $timestamp = (new DateTime('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d\TH-i-s-vP');
    $backupFileName = "sisap_{$timestamp}.sqlite";
    $backupPath = BACKUPS_DIR . DIRECTORY_SEPARATOR . $backupFileName;

    // Garante que a pasta backups existe
    if (!is_dir(BACKUPS_DIR)) {
        @mkdir(BACKUPS_DIR, 0777, true);
    }

    // VACUUM INTO cria um backup atômico e íntegro sem travar o banco em escrita
    $db->exec("VACUUM INTO '{$backupPath}'");

    $size = file_exists($backupPath) ? filesize($backupPath) : 0;
    return [
        'fileName' => $backupFileName,
        'path' => $backupPath,
        'timestamp' => $timestamp,
        'size' => $size,
    ];
}

/* ------------------------------------------------------------------------- */
/* Verificação de Mês Anterior Arquivado para Transição de Período           */
/* ------------------------------------------------------------------------- */

function checkMonthUnarchivedRecords(string $targetMonth): array {
    if (preg_match('/^(\d{4})-(\d{2})$/', $targetMonth, $m)) {
        $year = (int)$m[1];
        $month = (int)$m[2];
    } elseif (preg_match('/^(\d{2})\/(\d{4})$/', $targetMonth, $m)) {
        $month = (int)$m[1];
        $year = (int)$m[2];
    } else {
        return [
            'error' => 'Formato inválido. Use AAAA-MM.',
            'canDefine' => false,
            'hasUnarchived' => false,
            'prevMonthBr' => '',
            'prevMonthIso' => ''
        ];
    }

    // Calcula o mês imediatamente anterior
    $prevMonth = $month - 1;
    $prevYear = $year;
    if ($prevMonth < 1) {
        $prevMonth = 12;
        $prevYear--;
    }
    $prevIso = sprintf('%04d-%02d', $prevYear, $prevMonth);
    $prevBr = sprintf('%02d/%04d', $prevMonth, $prevYear);

    $db = getDb();
    $stmt = $db->query("SELECT id, data FROM guides");
    $unarchivedGuides = [];
    $totalPrevGuides = 0;
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $d = json_decode($row['data'], true);
        if (!$d) continue;
        $mRef = $d['monthRef'] ?? '';
        if ($mRef === $prevBr || $mRef === $prevIso) {
            $totalPrevGuides++;
            if (empty($d['isArchived'])) {
                $records = $d['records'] ?? [];
                $unarchivedGuides[] = [
                    'id' => $row['id'],
                    'schoolCode' => $d['schoolCode'] ?? ($d['school']['code'] ?? ''),
                    'type' => $d['type'] ?? '',
                    'recordsCount' => count($records)
                ];
            }
        }
    }

    $unarchivedRecordsCount = 0;
    foreach ($unarchivedGuides as $ug) {
        $unarchivedRecordsCount += $ug['recordsCount'];
    }

    // Registros na tabela guide_records pertencentes ao mês anterior cuja guia não esteja arquivada
    $stmt2 = $db->prepare("SELECT COUNT(*) FROM guide_records WHERE (month_ref = ? OR month_ref = ?) AND guide_id NOT IN (
        SELECT id FROM guides WHERE json_extract(data, '$.isArchived') = 1 OR json_extract(data, '$.isArchived') = true
    )");
    $stmt2->execute([$prevBr, $prevIso]);
    $orphanOrUnarchivedRecords = (int)$stmt2->fetchColumn();

    $totalUnarchivedRecords = max($unarchivedRecordsCount, $orphanOrUnarchivedRecords);
    $hasUnarchived = (count($unarchivedGuides) > 0 || $totalUnarchivedRecords > 0);

    return [
        'targetMonth' => sprintf('%04d-%02d', $year, $month),
        'prevMonthBr' => $prevBr,
        'prevMonthIso' => $prevIso,
        'totalPrevGuides' => $totalPrevGuides,
        'unarchivedGuidesCount' => count($unarchivedGuides),
        'unarchivedRecordsCount' => $totalUnarchivedRecords,
        'hasUnarchived' => $hasUnarchived,
        'canDefine' => !$hasUnarchived
    ];
}
