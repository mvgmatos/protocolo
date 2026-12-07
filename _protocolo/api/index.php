<?php
/**
 * Router Central da API REST em PHP
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/audit.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/pdf_stamper.php';
require_once __DIR__ . '/../lib/pdf_export.php';
require_once __DIR__ . '/../lib/SimpleXlsx.php';

// Cabeçalhos de Segurança e Prevenção Estrita de Cache
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: no-store, no-cache, must-revalidate, proxy-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

// CORS para suportar desenvolvimento e chamadas internas
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Extrai e normaliza a rota dinamicamente (suporta raiz e subpastas como /protocolo, /NovaGuia, etc.)
$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($uri, PHP_URL_PATH) ?? '/';

if (preg_match('#/api(?:/index\.php)?(/.*)?$#i', $path, $matches)) {
    $path = $matches[1] ?? '/';
} else {
    $path = preg_replace('#^.*?/index\.php#i', '', $path);
}

$path = '/' . ltrim($path, '/');
if ($path === '' || $path === '/') {
    $path = '/health';
}

// Decodifica JSON do corpo da requisição
$rawInput = file_get_contents('php://input');
$body = safeJsonDecode($rawInput, []);

function jsonResponse($data, int $statusCode = 200): void {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function errorResponse(string $message, int $statusCode = 500): void {
    jsonResponse(['error' => $message], $statusCode);
}

try {
    /* --------------------------------------------------------------------- */
    /* Health & Status                                                       */
    /* --------------------------------------------------------------------- */
    if ($path === '/health' && $method === 'GET') {
        jsonResponse(['ok' => true, 'database' => 'sqlite', 'engine' => 'php', 'maintenance' => isMaintenanceMode()]);
    }

    /* --------------------------------------------------------------------- */
    /* Bloqueio Global de Manutenção (Somente Administrador acessa a API)    */
    /* --------------------------------------------------------------------- */
    if (isMaintenanceMode() && !in_array($path, ['/health', '/auth/login', '/auth/logout'], true)) {
        $maintUser = getAuthenticatedUser();
        if (!$maintUser || ($maintUser['role'] ?? '') !== 'Administrador') {
            header('X-SISAP-Maintenance: 1');
            $mInfo = getMaintenanceInfo();
            $mMsg = $mInfo['message'] !== '' ? $mInfo['message'] : 'Sistema em manutenção programada. Somente administradores têm acesso no momento.';
            jsonResponse(['error' => $mMsg, 'maintenance' => true], 503);
        }
    }

    /* --------------------------------------------------------------------- */
    /* Eventos em Tempo Real (SSE)                                           */
    /* --------------------------------------------------------------------- */
    if ($path === '/events' && $method === 'GET') {
        $user = getAuthenticatedUser();
        if (!$user) errorResponse('Sessão expirada ou não autenticada.', 401);

        header('Content-Type: text/event-stream');
        header('Cache-Control: no-cache, no-transform');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no');
        echo ": conectado\n\n";
        if (ob_get_level() > 0) ob_flush();
        flush();

        // Pings periódicos
        for ($i = 0; $i < 6; $i++) {
            if (connection_aborted()) break;
            sleep(5);
            echo ": ping\n\n";
            if (ob_get_level() > 0) ob_flush();
            flush();
        }
        exit;
    }

    /* --------------------------------------------------------------------- */
    /* Autenticação                                                          */
    /* --------------------------------------------------------------------- */
    if ($path === '/auth/login' && $method === 'POST') {
        $login = trim((string)($body['login'] ?? ($body['email'] ?? '')));
        $password = (string)($body['password'] ?? '');

        if (!$login || !$password) {
            errorResponse('Informe o login e a senha.', 400);
        }
        if (strlen($password) > 128) {
            errorResponse('A senha fornecida excede o tamanho máximo permitido.', 400);
        }

        $user = findUserByLogin($login);
        if (!$user) {
            errorResponse('Login ou senha inválidos.', 401);
        }

        if (isMaintenanceMode() && ($user['role'] ?? '') !== 'Administrador') {
            header('X-SISAP-Maintenance: 1');
            $mInfo = getMaintenanceInfo();
            $mMsg = $mInfo['message'] !== '' ? $mInfo['message'] : 'O sistema está em manutenção programada. No momento, apenas administradores têm acesso.';
            jsonResponse(['error' => $mMsg, 'maintenance' => true], 503);
        }

        if (!($user['isActive'] ?? true)) {
            errorResponse('Acesso desativado. Este usuário está temporariamente suspenso ou inativo. Contate o administrador.', 403);
        }

        $hash = getPasswordHash($user['email']);
        if (!$hash || !verifyPassword($password, $hash)) {
            errorResponse('Login ou senha inválidos.', 401);
        }

        $token = createSession($user['id']);
        setUserPresence($user['email'], true);
        logAudit('auth', 'LOGIN', $user, ['summary' => 'Login realizado via API']);

        jsonResponse([
            'token' => $token,
            'user' => getUserByEmail($user['email'])
        ]);
    }

    if ($path === '/auth/me' && $method === 'GET') {
        $user = requireAuth();
        jsonResponse(['user' => getUserByEmail($user['email'])]);
    }

    if ($path === '/auth/logout' && $method === 'POST') {
        $token = getBearerToken();
        $user = getAuthenticatedUser();
        if ($user) setUserPresence($user['email'], false);
        if ($token) deleteSession($token);
        jsonResponse(['ok' => true]);
    }

    if ($path === '/auth/change-password' && $method === 'POST') {
        $user = requireAuth();
        $newPassword = (string)($body['newPassword'] ?? '');
        if (strlen($newPassword) < 6) {
            errorResponse('A nova senha deve ter pelo menos 6 caracteres.', 400);
        }
        if ($newPassword === DEFAULT_PASSWORD) {
            errorResponse('A nova senha deve ser diferente da senha inicial (123456).', 400);
        }
        $updated = updateUserPassword($user['email'], $newPassword, false);
        deleteUserSessions($user['email'], getBearerToken());
        logAudit('auth', 'PASSWORD_CHANGE', $user, ['entityId' => $user['email'], 'summary' => 'Senha alterada pelo usuário']);
        jsonResponse(['user' => $updated]);
    }

    if (preg_match('#^/auth/reset-password/(.+)$#', $path, $m) && $method === 'POST') {
        $adminUser = requireAdmin();
        $email = urldecode($m[1]);
        $target = getUserByEmail($email);
        if (!$target) errorResponse('Usuário não encontrado.', 404);
        $updated = resetUserPassword($target['email']);
        deleteUserSessions($target['email']);
        logAudit('users', 'PASSWORD_RESET', $adminUser, ['entityId' => $target['email'], 'summary' => 'Senha redefinida para o padrão por administrador: ' . $target['email']]);
        jsonResponse(['user' => $updated, 'defaultPassword' => DEFAULT_PASSWORD]);
    }

    /* --------------------------------------------------------------------- */
    /* Presença                                                              */
    /* --------------------------------------------------------------------- */
    if ($path === '/presence') {
        $user = requireAuth();
        if ($method === 'POST') {
            setUserPresence($user['email'], ($body['online'] ?? true) !== false);
            jsonResponse(['ok' => true]);
        }
        if ($method === 'GET') {
            if ($user['role'] !== 'Administrador') {
                jsonResponse(['statuses' => []]);
            }
            jsonResponse(['statuses' => listPresence()]);
        }
    }

    /* --------------------------------------------------------------------- */
    /* Coleções e Documentos                                                 */
    /* --------------------------------------------------------------------- */
    if (preg_match('#^/docs/([^/]+)$#', $path, $m)) {
        $collection = $m[1];
        if ($method === 'GET') {
            $user = requireAuth();
            if ($collection === 'users' && !in_array($user['role'], ['Administrador', 'Apoio Admin'])) {
                errorResponse('Apenas administradores e apoio admin podem listar os usuários do sistema.', 403);
            }

            $filters = [];
            if (!empty($_GET['filters'])) {
                $filters = safeJsonDecode($_GET['filters'], []);
            }

            if ($collection === 'guides') {
                if (in_array($user['role'], ['Apoio SISAP', 'Apoio'])) {
                    errorResponse('O perfil Apoio SISAP não tem permissão para acessar guias de ocorrência.', 403);
                }
                if (!in_array($user['role'], ['Administrador', 'Apoio Admin'])) {
                    $userSchools = getUserAssignedSchoolCodes($user);
                    if (empty($userSchools)) {
                        jsonResponse(['docs' => []]);
                    }
                    $filters[] = ['field' => 'schoolCode', 'op' => 'in', 'value' => $userSchools];
                }
            }

            $docs = listDocuments($collection, $filters);
            jsonResponse(['docs' => $docs]);
        }

        if ($method === 'POST') {
            $user = requireAuth();
            if ($collection === 'users') {
                errorResponse('Informe o e-mail do usuário.', 400);
            }
            $id = generateId();
            ensureWriteAllowed($user, $collection, $id, $body['data'] ?? [], false);
            $doc = setDocument($collection, $id, $body['data'] ?? []);
            logAudit($collection, 'CREATE', $user, [
                'entityId' => $id,
                'schoolCode' => (string)($body['data']['schoolCode'] ?? $body['data']['code'] ?? ''),
                'summary' => "Documento criado em {$collection} ({$id})",
                'after' => $doc['data'] ?? $doc
            ]);
            jsonResponse($doc, 201);
        }
    }

    if (preg_match('#^/docs/([^/]+)/(.+)$#', $path, $m)) {
        $collection = $m[1];
        $id = urldecode($m[2]);

        if ($method === 'GET') {
            $user = getAuthenticatedUser();
            if (!in_array($collection, ['guides', 'pdf_signatures'])) {
                if (!$user) errorResponse('Sessão expirada ou não autenticada. Faça login novamente.', 401);
                if ($collection === 'users' && !in_array($user['role'], ['Administrador', 'Apoio Admin']) && strtolower(trim($id)) !== strtolower(trim($user['email']))) {
                    errorResponse('Você não tem permissão para consultar este usuário.', 403);
                }
            }

            $doc = getDocument($collection, $id);
            if (!$doc) errorResponse('Documento não encontrado.', 404);

            if ($collection === 'guides') {
                if ($user && in_array($user['role'], ['Apoio SISAP', 'Apoio'])) {
                    errorResponse('O perfil Apoio SISAP não tem permissão para acessar guias de ocorrência.', 403);
                }
                if (!$user && empty($doc['data']['signature'])) {
                    errorResponse('Esta guia de ocorrência ainda não foi assinada digitalmente e não possui validação oficial.', 400);
                }
            }

            jsonResponse(['id' => $doc['id'], 'data' => $doc['data']]);
        }

        if ($method === 'PUT') {
            $user = requireAuth();
            $merge = !empty($body['merge']) || $user['role'] === 'Apoio Admin';
            ensureWriteAllowed($user, $collection, $id, $body['data'] ?? [], false);

            if ($collection === 'settings' && $id === 'global') {
                $newData = $body['data'] ?? [];
                if (!empty($newData['monthRef'])) {
                    $newMonth = trim((string)$newData['monthRef']);
                    $currentGlobal = getDocument('settings', 'global');
                    $currentMonth = $currentGlobal['data']['monthRef'] ?? '';
                    if ($newMonth !== $currentMonth) {
                        $check = checkMonthUnarchivedRecords($newMonth);
                        if (!empty($check['hasUnarchived'])) {
                            errorResponse("Não é possível definir o mês de referência para {$newMonth}. Ainda há registros não arquivados no mês anterior ({$check['prevMonthBr']}).", 400);
                        }
                    }
                }
            }

            $beforeDoc = getDocument($collection, $id);
            $doc = setDocument($collection, $id, $body['data'] ?? [], $merge);
            logAudit($collection, $beforeDoc ? 'UPDATE' : 'CREATE', $user, [
                'entityId' => $id,
                'schoolCode' => (string)($doc['data']['schoolCode'] ?? $doc['data']['code'] ?? $beforeDoc['data']['schoolCode'] ?? ''),
                'summary' => ($beforeDoc ? 'Atualização' : 'Criação') . " em {$collection} ({$id})",
                'before' => $beforeDoc['data'] ?? null,
                'after' => $doc['data'] ?? $doc
            ]);
            jsonResponse($doc);
        }

        if ($method === 'PATCH') {
            $user = requireAuth();
            ensureWriteAllowed($user, $collection, $id, $body['data'] ?? [], false);
            $beforeDoc = getDocument($collection, $id);
            $doc = updateDocument($collection, $id, $body['data'] ?? []);
            if (!$doc) errorResponse('Documento não encontrado.', 404);
            logAudit($collection, 'UPDATE', $user, [
                'entityId' => $id,
                'schoolCode' => (string)($doc['data']['schoolCode'] ?? $doc['data']['code'] ?? ''),
                'summary' => "Atualização parcial em {$collection} ({$id})",
                'before' => $beforeDoc['data'] ?? null,
                'after' => $doc['data'] ?? $doc
            ]);
            jsonResponse($doc);
        }

        if ($method === 'DELETE') {
            $user = requireAuth();
            ensureWriteAllowed($user, $collection, $id, null, true);
            $beforeDoc = getDocument($collection, $id);
            $removed = deleteDocument($collection, $id);
            if ($removed) {
                logAudit($collection, 'DELETE', $user, [
                    'entityId' => $id,
                    'schoolCode' => (string)($beforeDoc['data']['schoolCode'] ?? $beforeDoc['data']['code'] ?? ''),
                    'summary' => "Exclusão em {$collection} ({$id})",
                    'before' => $beforeDoc['data'] ?? null
                ]);
            }
            jsonResponse(['removed' => $removed]);
        }
    }

    /* --------------------------------------------------------------------- */
    /* Lote / Batch                                                          */
    /* --------------------------------------------------------------------- */
    if ($path === '/batch' && $method === 'POST') {
        $user = requireAuth();
        $ops = is_array($body['ops'] ?? null) ? $body['ops'] : [];

        $auditEntries = [];
        $db = getDb();
        $db->beginTransaction();
        try {
            foreach ($ops as $op) {
                $coll = $op['collection'] ?? '';
                $id = (string)($op['id'] ?? '');
                $type = $op['type'] ?? 'set';
                $beforeDoc = getDocument($coll, $id);
                if ($type === 'delete') {
                    ensureWriteAllowed($user, $coll, $id, null, true);
                    deleteDocument($coll, $id);
                    $auditEntries[] = [$coll, 'DELETE', $id, $beforeDoc['data'] ?? null, null];
                } else if ($type === 'update') {
                    ensureWriteAllowed($user, $coll, $id, $op['data'] ?? [], false);
                    $afterDoc = updateDocument($coll, $id, $op['data'] ?? []);
                    $auditEntries[] = [$coll, 'UPDATE', $id, $beforeDoc['data'] ?? null, $afterDoc['data'] ?? ($op['data'] ?? null)];
                } else {
                    ensureWriteAllowed($user, $coll, $id, $op['data'] ?? [], false);
                    $afterDoc = setDocument($coll, $id, $op['data'] ?? [], !empty($op['merge']));
                    $auditEntries[] = [$coll, $beforeDoc ? 'UPDATE' : 'CREATE', $id, $beforeDoc['data'] ?? null, $afterDoc['data'] ?? ($op['data'] ?? null)];
                }
            }
            $db->commit();
        } catch (Exception $e) {
            $db->rollBack();
            throw $e;
        }

        foreach ($auditEntries as [$coll, $act, $entId, $bef, $aft]) {
            logAudit($coll, $act, $user, [
                'entityId' => $entId,
                'schoolCode' => (string)($aft['schoolCode'] ?? $aft['code'] ?? $bef['schoolCode'] ?? $bef['code'] ?? ''),
                'summary' => "Operação em lote ({$act}) em {$coll} ({$entId})",
                'before' => $bef,
                'after' => $aft
            ]);
        }

        jsonResponse(['ok' => true]);
    }

    /* --------------------------------------------------------------------- */
    /* Registros de Guia de Ocorrência (guide_records)                       */
    /* --------------------------------------------------------------------- */
    if (preg_match('#^/records/masp/(.+)$#', $path, $m) && $method === 'GET') {
        $user = requireAuth();
        if ($user['role'] === 'Apoio') errorResponse('Acesso não permitido para o perfil Apoio.', 403);
        $masp = urldecode($m[1]);
        $records = listRecordsByMasp($masp);
        if ($user['role'] !== 'Administrador') {
            $userSchools = array_map('strval', $user['assignedSchools'] ?? []);
            $records = array_values(array_filter($records, function($r) use ($userSchools) {
                $s = (string)($r['schoolCode'] ?? $r['school_code'] ?? '');
                return in_array($s, $userSchools);
            }));
        }
        jsonResponse(['masp' => $masp, 'records' => $records]);
    }

    if (preg_match('#^/records/(.+)$#', $path, $m)) {
        $id = urldecode($m[1]);
        $user = requireAuth();

        if ($method === 'GET') {
            if ($user['role'] === 'Apoio') errorResponse('Acesso não permitido para o perfil Apoio.', 403);
            $record = getSingleRecord($id);
            if (!$record) errorResponse('Registro não encontrado.', 404);
            jsonResponse(['record' => $record]);
        }

        if ($method === 'PATCH') {
            if (in_array($user['role'], ['Apoio Admin', 'Apoio SISAP', 'Apoio', 'Inspetor', 'Taxador'])) {
                errorResponse('Acesso não permitido para o perfil ' . $user['role'] . '.', 403);
            }
            $record = getSingleRecord($id);
            if (!$record) errorResponse('Registro não encontrado.', 404);
            if ($user['role'] !== 'Administrador' && trim((string)($record['status'] ?? '')) !== '') {
                errorResponse('Este registro já foi analisado pelo taxador e não pode ser editado. Solicite ao taxador que retire a marcação do registro.', 403);
            }

            $patch = $body['data'] ?? $body['record'] ?? $body;
            $updated = updateRecordPartial($id, $patch);
            jsonResponse(['record' => $updated]);
        }

        if ($method === 'DELETE') {
            if (in_array($user['role'], ['Apoio Admin', 'Apoio SISAP', 'Apoio', 'Inspetor', 'Taxador'])) {
                errorResponse('Acesso não permitido para o perfil ' . $user['role'] . '.', 403);
            }
            $record = getSingleRecord($id);
            if ($record && $user['role'] !== 'Administrador' && trim((string)($record['status'] ?? '')) !== '') {
                errorResponse('Este registro já foi analisado pelo taxador e não pode ser excluído. Solicite ao taxador que retire a marcação do registro.', 403);
            }
            $removed = deleteGuideRecord($id);
            jsonResponse(['removed' => $removed]);
        }
    }

    if (preg_match('#^/guides/([^/]+)/records$#', $path, $m)) {
        $guideId = urldecode($m[1]);
        $user = requireAuth();
        if (in_array($user['role'], ['Apoio SISAP', 'Apoio'])) errorResponse('Acesso não permitido para o perfil Apoio SISAP.', 403);

        if ($method === 'GET') {
            $guideDoc = getDocument('guides', $guideId);
            if (!$guideDoc) errorResponse('Guia não encontrada.', 404);

            if (!in_array($user['role'], ['Administrador', 'Apoio Admin'])) {
                $gData = $guideDoc['data'] ?? [];
                $gSchool = strval($gData['schoolCode'] ?? ($gData['school']['code'] ?? ''));
                $userSchools = getUserAssignedSchoolCodes($user);
                if ($gSchool && !in_array($gSchool, $userSchools)) {
                    errorResponse('Você não tem permissão para acessar registros desta escola.', 403);
                }
            }

            $records = getGuideRecords($guideId);
            jsonResponse(['records' => $records]);
        }

        if ($method === 'POST') {
            if (in_array($user['role'], ['Apoio Admin', 'Apoio SISAP', 'Apoio', 'Inspetor'])) {
                errorResponse('O perfil ' . $user['role'] . ' tem acesso somente leitura ou restrito às guias de ocorrência.', 403);
            }
            $record = $body['record'] ?? $body['data'] ?? $body;
            if (!$record) errorResponse('Dados do registro são obrigatórios.', 400);

            if ($user['role'] === 'Taxador') {
                $existingGuideForCheck = getDocument('guides', $guideId);
                $gDataCheck = $existingGuideForCheck['data'] ?? ($body['guideData'] ?? []);
                $checkSchool = (string)($record['schoolCode'] ?? $gDataCheck['schoolCode'] ?? ($gDataCheck['school']['code'] ?? ''));
                $userSchools = getUserAssignedSchoolCodes($user);
                $isAllowedTestSchool = $checkSchool !== ''
                    && in_array($checkSchool, $userSchools)
                    && isTestSchool($gDataCheck['school'] ?? null, $checkSchool);
                if (!$isAllowedTestSchool) {
                    errorResponse('O perfil Taxador não tem permissão para inserir ou editar registros da guia. Utilize apenas a análise (AÇÕES e OBS).', 403);
                }
            }

            $guideDoc = getDocument('guides', $guideId);
            if (!$guideDoc) {
                // Cria a guia no banco apenas no momento em que o primeiro registro é salvo
                $gData = $body['guideData'] ?? [];
                if (empty($gData) || !is_array($gData)) {
                    $schoolCode = (string)($record['schoolCode'] ?? '');
                    $schoolObj = $schoolCode ? getSchool($schoolCode) : null;
                    $canBeResponsible = !in_array($user['role'] ?? '', ['Taxador', 'Inspetor', 'Apoio']);
                    $gData = [
                        'id' => $guideId,
                        'number' => '01',
                        'type' => (string)($record['guideType'] ?? 'Contratações'),
                        'schoolCode' => $schoolCode,
                        'school' => $schoolObj,
                        'monthRef' => (string)($record['monthRef'] ?? '10/2026'),
                        'records' => [],
                        'directorName' => $schoolObj['directorName'] ?? 'Diretor',
                        'directorMasp' => $schoolObj['directorMasp'] ?? '',
                        'responsibleName' => $canBeResponsible ? ($user['name'] ?? 'Secretaria') : 'Secretaria',
                        'responsibleMasp' => $canBeResponsible ? ($user['masp'] ?? '') : '',
                        'date' => date('d/m/Y'),
                        'records_count' => 0
                    ];
                }
                $gData['id'] = $guideId;
                $gData['number'] = '01'; // Número padrão oficial do documento
                $gData['records'] = [];
                $gData['records_count'] = 0;
                setDocument('guides', $guideId, $gData);
                $guideDoc = getDocument('guides', $guideId);
            }

            if (!empty($guideDoc['data']['isArchived'])) {
                errorResponse('Não é permitido adicionar registros a uma guia homologada e arquivada.', 403);
            }

            $gData = $guideDoc['data'] ?? [];
            if (empty($record['schoolCode'])) $record['schoolCode'] = (string)($gData['schoolCode'] ?? ($gData['school']['code'] ?? ''));
            if (empty($record['monthRef'])) $record['monthRef'] = (string)($gData['monthRef'] ?? '');
            if (empty($record['guideType'])) $record['guideType'] = (string)($gData['type'] ?? '');

            if ($user['role'] !== 'Administrador') {
                $userSchools = getUserAssignedSchoolCodes($user);
                $checkSchool = (string)($record['schoolCode'] ?? '');
                if ($checkSchool && !in_array($checkSchool, $userSchools)) {
                    errorResponse('Você não tem permissão para adicionar registros para esta escola.', 403);
                }
            }

            $nowBrazil = new DateTime('now', new DateTimeZone('America/Sao_Paulo'));
            $nowStr = $nowBrazil->format('d/m/Y \à\s H:i');

            $isNewRecord = true;
            $beforeRecord = null;
            if (!empty($record['id'])) {
                $existing = getSingleRecord($record['id']);
                if ($existing) {
                    if ($user['role'] !== 'Administrador' && trim((string)($existing['status'] ?? '')) !== '') {
                        errorResponse('Este registro já foi analisado pelo taxador e não pode ser editado. Solicite ao taxador que retire a marcação do registro.', 403);
                    }
                    $isNewRecord = false;
                    $beforeRecord = $existing;
                    $record['insertedBy'] = $existing['insertedBy'] ?? ($record['insertedBy'] ?? $user['email']);
                    $record['inclusionDate'] = $existing['inclusionDate'] ?? ($record['inclusionDate'] ?? $nowStr);
                    $record['editedBy'] = $user['email'];
                    $record['editDate'] = $nowStr;
                    if (!isset($record['status'])) $record['status'] = $existing['status'] ?? null;
                    if (!isset($record['obs'])) $record['obs'] = $existing['obs'] ?? '';
                    if (!isset($record['analyzedBy'])) $record['analyzedBy'] = $existing['analyzedBy'] ?? null;
                    if (!isset($record['analysisDate'])) $record['analysisDate'] = $existing['analysisDate'] ?? null;
                    if (!isset($record['analysisEditedBy'])) $record['analysisEditedBy'] = $existing['analysisEditedBy'] ?? null;
                    if (!isset($record['analysisEditDate'])) $record['analysisEditDate'] = $existing['analysisEditDate'] ?? null;
                }
            } else {
                $record['id'] = generateId();
                $record['insertedBy'] = $user['email'];
                $record['inclusionDate'] = $nowStr;
            }

            $saved = upsertRecord($guideId, $record);
            logAudit('guides', $isNewRecord ? 'CREATE' : 'UPDATE', $user, [
                'entityId' => (string)($saved['id'] ?? $record['id']),
                'schoolCode' => (string)($record['schoolCode'] ?? ''),
                'summary' => ($isNewRecord ? 'Inclusão' : 'Edição') . " de registro na guia {$guideId} (" . ($record['nome'] ?? $record['masp'] ?? '') . ")",
                'before' => $beforeRecord,
                'after' => $saved
            ]);
            jsonResponse(['ok' => true, 'record' => $saved], 200);
        }
    }

    if (preg_match('#^/guides/([^/]+)/records/([^/]+)/analyze$#', $path, $m) && $method === 'POST') {
        $user = requireAuth();
        if (!in_array($user['role'], ['Taxador', 'Administrador'])) {
            errorResponse('Apenas Taxador ou Administrador podem registrar análise.', 403);
        }
        $guideId = urldecode($m[1]);
        $recordId = urldecode($m[2]);

        $guideDoc = getDocument('guides', $guideId);
        if (!$guideDoc) errorResponse('Guia não encontrada.', 404);

        if ($user['role'] !== 'Administrador') {
            $gData = $guideDoc['data'] ?? [];
            $gSchool = strval($gData['schoolCode'] ?? ($gData['school']['code'] ?? ''));
            $userSchools = getUserAssignedSchoolCodes($user);
            if ($gSchool && !in_array($gSchool, $userSchools)) {
                errorResponse('Você não tem permissão para analisar registros desta escola.', 403);
            }
        }

        $status = trim((string)($body['status'] ?? ''));
        $obs = trim((string)($body['obs'] ?? ''));
        $now = new DateTime('now', new DateTimeZone('America/Sao_Paulo'));
        $nowStr = $now->format('d/m/Y \à\s H:i');

        $existing = getSingleRecord($recordId);
        $patch = [
            'status' => $status,
            'obs' => $obs,
        ];
        if ($status === '') {
            $patch['analyzedBy'] = null;
            $patch['analysisDate'] = null;
            $patch['analysisEditedBy'] = null;
            $patch['analysisEditDate'] = null;
        } elseif ($existing && !empty($existing['analyzedBy'])) {
            $patch['analysisEditedBy'] = $user['email'];
            $patch['analysisEditDate'] = $nowStr;
        } else {
            $patch['analyzedBy'] = $user['email'];
            $patch['analysisDate'] = $nowStr;
        }
        $updated = updateRecordPartial($recordId, $patch);
        if (!$updated) errorResponse('Registro não encontrado.', 404);

        $allRecords = getGuideRecords($guideId);
        updateDocument('guides', $guideId, ['records' => $allRecords, 'records_count' => count($allRecords)]);

        logAudit('guides', 'ANALYZE', $user, [
            'entityId' => $recordId,
            'schoolCode' => (string)($guideDoc['data']['schoolCode'] ?? ($guideDoc['data']['school']['code'] ?? '')),
            'summary' => "Análise de registro na guia {$guideId}: status '{$status}'",
            'before' => $existing ? ['status' => $existing['status'] ?? '', 'obs' => $existing['obs'] ?? ''] : null,
            'after' => ['status' => $status, 'obs' => $obs]
        ]);

        jsonResponse(['ok' => true, 'record' => $updated]);
    }

    if (preg_match('#^/guides/([^/]+)/records/([^/]+)$#', $path, $m) && $method === 'DELETE') {
        $user = requireAuth();
        if (in_array($user['role'], ['Apoio Admin', 'Apoio SISAP', 'Apoio', 'Inspetor'])) {
            errorResponse('O perfil ' . $user['role'] . ' tem acesso somente leitura ou restrito às guias de ocorrência.', 403);
        }
        $guideId = urldecode($m[1]);
        $recordId = urldecode($m[2]);

        $guideDoc = getDocument('guides', $guideId);
        if (!$guideDoc) errorResponse('Guia não encontrada.', 404);

        $gData = $guideDoc['data'] ?? [];
        $gSchool = strval($gData['schoolCode'] ?? ($gData['school']['code'] ?? ''));

        if ($user['role'] !== 'Administrador') {
            $userSchools = getUserAssignedSchoolCodes($user);
            if ($gSchool && !in_array($gSchool, $userSchools)) {
                errorResponse('Você não tem permissão para excluir registros desta escola.', 403);
            }
        }

        if ($user['role'] === 'Taxador' && !isTestSchool($gData['school'] ?? null, $gSchool)) {
            errorResponse('O perfil Taxador não tem permissão para excluir registros da guia.', 403);
        }

        if (!empty($guideDoc['data']['isArchived'])) {
            errorResponse('Não é permitido excluir registros de guia homologada e arquivada.', 403);
        }

        $beforeRecord = getSingleRecord($recordId);
        if (!$beforeRecord) errorResponse('Registro não encontrado.', 404);
        if ($user['role'] !== 'Administrador' && trim((string)($beforeRecord['status'] ?? '')) !== '') {
            errorResponse('Este registro já foi analisado pelo taxador e não pode ser excluído. Solicite ao taxador que retire a marcação do registro.', 403);
        }
        $removed = deleteGuideRecord($recordId);
        if (!$removed) errorResponse('Registro não encontrado.', 404);

        logAudit('guides', 'DELETE', $user, [
            'entityId' => $recordId,
            'schoolCode' => $gSchool,
            'summary' => "Exclusão de registro na guia {$guideId} (" . ($beforeRecord['nome'] ?? $beforeRecord['masp'] ?? '') . ")",
            'before' => $beforeRecord
        ]);

        $remaining = getGuideRecords($guideId);
        $guideDeleted = false;
        if (empty($remaining)) {
            deleteDocument('guides', $guideId);
            $guideDeleted = true;
        }

        jsonResponse(['ok' => true, 'removed' => $removed, 'guideDeleted' => $guideDeleted]);
    }

    if (preg_match('#^/guides/([^/]+)/sign$#', $path, $m) && $method === 'POST') {
        $user = requireAuth();
        if (!in_array($user['role'], ['Diretor', 'Administrador'])) {
            errorResponse('Apenas o Diretor Escolar ou Administrador podem assinar a guia.', 403);
        }
        $guideId = urldecode($m[1]);
        $guideDoc = getDocument('guides', $guideId);
        if (!$guideDoc) errorResponse('Guia não encontrada.', 404);

        if ($user['role'] !== 'Administrador') {
            $gData = $guideDoc['data'] ?? [];
            $gSchool = strval($gData['schoolCode'] ?? ($gData['school']['code'] ?? ''));
            $userSchools = getUserAssignedSchoolCodes($user);
            if ($gSchool && !in_array($gSchool, $userSchools)) {
                errorResponse('Você não tem permissão para assinar guias desta escola.', 403);
            }
        }

        $now = new DateTime('now', new DateTimeZone('America/Sao_Paulo'));
        $dateStr = $now->format('d/m/Y H:i:s');
        $resolvedDirMasp = !empty($user['masp']) ? $user['masp'] : ($guideDoc['data']['directorMasp'] ?? '');
        if (empty($resolvedDirMasp)) {
            $gSchool = (string)($guideDoc['data']['schoolCode'] ?? ($guideDoc['data']['school']['code'] ?? ''));
            if ($gSchool) {
                $sch = getSchoolByCode($gSchool);
                if ($sch && !empty($sch['directorMasp'])) {
                    $resolvedDirMasp = $sch['directorMasp'];
                }
            }
        }
        $signature = [
            'userName' => $user['name'],
            'masp' => $resolvedDirMasp,
            'role' => $user['role'] === 'Administrador' ? 'Administrador' : 'Diretor Escolar',
            'email' => $user['email'],
            'date' => $dateStr,
            'timestamp' => $now->format('Y-m-d\TH:i:s.v\Z'),
            'hash' => strtoupper(substr(md5($guideId . $user['email'] . time()), 0, 8))
        ];

        $patch = [
            'signature' => $signature,
            'directorName' => $user['name'],
            'directorMasp' => $resolvedDirMasp,
            'updatedAt' => nowIso()
        ];
        updateDocument('guides', $guideId, $patch);
        logAudit('guides', 'SIGN', $user, [
            'entityId' => $guideId,
            'schoolCode' => (string)($guideDoc['data']['schoolCode'] ?? ($guideDoc['data']['school']['code'] ?? '')),
            'summary' => "Assinatura digital na guia {$guideId}",
            'after' => $signature
        ]);
        jsonResponse(['ok' => true, 'signature' => $signature]);
    }

    if (preg_match('#^/guides/([^/]+)/archive$#', $path, $m) && $method === 'POST') {
        $user = requireAuth();
        if (!in_array($user['role'], ['Taxador', 'Administrador'])) {
            errorResponse('Apenas Taxador ou Administrador podem arquivar a guia.', 403);
        }
        $guideId = urldecode($m[1]);
        $guideDoc = getDocument('guides', $guideId);
        if (!$guideDoc) errorResponse('Guia não encontrada.', 404);

        if ($user['role'] !== 'Administrador') {
            $gData = $guideDoc['data'] ?? [];
            $gSchool = strval($gData['schoolCode'] ?? ($gData['school']['code'] ?? ''));
            $userSchools = getUserAssignedSchoolCodes($user);
            if ($gSchool && !in_array($gSchool, $userSchools)) {
                errorResponse('Você não tem permissão para arquivar guias desta escola.', 403);
            }
        }

        $now = new DateTime('now', new DateTimeZone('America/Sao_Paulo'));
        $patch = [
            'isArchived' => true,
            'archivedAt' => $now->format('Y-m-d\TH:i:s.v\Z'),
            'archivedBy' => $user['email'],
            'archivedMonth' => $guideDoc['data']['monthRef'] ?? null,
            'updatedAt' => nowIso()
        ];
        updateDocument('guides', $guideId, $patch);
        logAudit('guides', 'ARCHIVE', $user, [
            'entityId' => $guideId,
            'schoolCode' => (string)($guideDoc['data']['schoolCode'] ?? ($guideDoc['data']['school']['code'] ?? '')),
            'summary' => "Arquivamento da guia {$guideId}",
            'after' => $patch
        ]);
        jsonResponse(['ok' => true]);
    }

    if ($path === '/settings/check-month-archived' && $method === 'GET') {
        requireAuth();
        $targetMonth = trim($_GET['month'] ?? '');
        if (empty($targetMonth)) {
            errorResponse('Mês de referência não informado.', 400);
        }
        $check = checkMonthUnarchivedRecords($targetMonth);
        jsonResponse($check);
    }

    if ($path === '/guide-months' && $method === 'GET') {
        requireAuth();
        $months = getDistinctGuideMonths();
        jsonResponse(['ok' => true, 'months' => $months]);
    }

    /* --------------------------------------------------------------------- */
    /* Usuários (REST endpoints diretos)                                     */
    /* --------------------------------------------------------------------- */
    if ($path === '/users' && $method === 'POST') {
        $user = requireAuth();
        if ($user['role'] !== 'Administrador') {
            errorResponse('Apenas administradores podem cadastrar novos usuários.', 403);
        }
        $email = cleanEmail($body['email'] ?? '');
        if (empty($email)) errorResponse('E-mail do usuário é obrigatório.', 400);

        $existing = getUserByEmail($email);
        if ($existing) errorResponse('Já existe um usuário cadastrado com este e-mail.', 409);

        $newUser = upsertUser($email, [
            'name' => trim((string)($body['name'] ?? '')),
            'email' => $email,
            'role' => trim((string)($body['role'] ?? 'Escola')),
            'masp' => trim((string)($body['masp'] ?? '')),
            'password' => (string)($body['password'] ?? DEFAULT_PASSWORD),
            'mustChangePassword' => true,
            'isActive' => isset($body['isActive']) ? (bool)$body['isActive'] : true,
        ]);
        $roleName = $newUser['data']['role'] ?? ($body['role'] ?? 'Escola');
        logAudit('users', 'CREATE', $user, [
            'entityId' => $email,
            'summary' => "Usuário criado: {$email} ({$roleName})",
            'after' => $newUser['data'] ?? $newUser
        ]);
        jsonResponse(['ok' => true, 'user' => $newUser['data'] ?? $newUser], 201);
    }

    /* --------------------------------------------------------------------- */
    /* Ação em lote: Ativação / Desativação de Usuários                      */
    /* --------------------------------------------------------------------- */
    if ($path === '/users/batch-status' && $method === 'POST') {
        $currentUser = requireAdmin();
        $emails = (array)($body['emails'] ?? []);
        $targetActive = isset($body['active']) ? (bool)$body['active'] : (isset($body['isActive']) ? (bool)$body['isActive'] : null);

        if ($targetActive === null) {
            errorResponse('O status alvo (active: true/false) é obrigatório.', 400);
        }

        if (empty($emails)) {
            errorResponse('Nenhum usuário foi selecionado.', 400);
        }

        $currentAdminEmail = cleanEmail($currentUser['email'] ?? '');
        $updatedCount = 0;
        $errors = [];
        $skippedSelf = false;

        foreach ($emails as $email) {
            $clean = cleanEmail((string)$email);
            if (empty($clean)) continue;

            // Se for desativação, nunca desativa a si próprio por segurança
            if (!$targetActive && $clean === $currentAdminEmail) {
                $skippedSelf = true;
                continue;
            }

            try {
                setUserActiveStatus($clean, $targetActive);
                $updatedCount++;
            } catch (Throwable $e) {
                $errors[] = "$clean: " . $e->getMessage();
            }
        }

        logAudit('users', 'UPDATE', $currentUser, [
            'entityId' => implode(',', $emails),
            'summary' => ($targetActive ? 'Ativação' : 'Desativação') . " em lote de {$updatedCount} usuário(s)",
            'after' => ['active' => $targetActive, 'emails' => $emails, 'updatedCount' => $updatedCount]
        ]);

        jsonResponse([
            'ok' => true,
            'updatedCount' => $updatedCount,
            'skippedSelf' => $skippedSelf,
            'errors' => $errors
        ]);
    }

    if (preg_match('#^/users/([^/]+)/toggle-status$#', $path, $m) && $method === 'POST') {
        $adminUser = requireAdmin();
        $targetEmail = urldecode($m[1]);
        $activeVal = isset($body['active']) ? (bool)$body['active'] : (isset($body['isActive']) ? (bool)$body['isActive'] : null);
        $updated = setUserActiveStatus($targetEmail, $activeVal);
        logAudit('users', 'UPDATE', $adminUser, [
            'entityId' => $targetEmail,
            'summary' => 'Status do usuário ' . $targetEmail . ' alterado para ' . (!empty($updated['isActive']) ? 'Ativo' : 'Inativo'),
            'after' => ['isActive' => (bool)$updated['isActive']]
        ]);
        jsonResponse(['ok' => true, 'user' => $updated, 'isActive' => (bool)$updated['isActive']]);
    }

    if (preg_match('#^/users/([^/]+)/status$#', $path, $m) && in_array($method, ['POST', 'PATCH', 'PUT'])) {
        $adminUser = requireAdmin();
        $targetEmail = urldecode($m[1]);
        $activeVal = isset($body['active']) ? (bool)$body['active'] : (isset($body['isActive']) ? (bool)$body['isActive'] : null);
        $updated = setUserActiveStatus($targetEmail, $activeVal);
        logAudit('users', 'UPDATE', $adminUser, [
            'entityId' => $targetEmail,
            'summary' => 'Status do usuário ' . $targetEmail . ' alterado para ' . (!empty($updated['isActive']) ? 'Ativo' : 'Inativo'),
            'after' => ['isActive' => (bool)$updated['isActive']]
        ]);
        jsonResponse(['ok' => true, 'user' => $updated, 'isActive' => (bool)$updated['isActive']]);
    }

    if (preg_match('#^/users/([^/]+)/reset-password$#', $path, $m) && $method === 'POST') {
        requireAdmin();
        $targetEmail = urldecode($m[1]);
        $updated = resetUserPassword($targetEmail);
        jsonResponse(['ok' => true, 'user' => $updated, 'defaultPassword' => DEFAULT_PASSWORD]);
    }

    if (preg_match('#^/users/([^/]+)$#', $path, $m) && $method === 'DELETE') {
        requireAdmin();
        $targetId = urldecode($m[1]);
        $removed = deleteUser($targetId);
        jsonResponse(['ok' => true, 'removed' => $removed]);
    }

    /* --------------------------------------------------------------------- */
    /* Exportação de Guia em PDF (A3 Paisagem)                               */
    /* --------------------------------------------------------------------- */
    if ($path === '/export-guide-pdf' && $method === 'POST') {
        $user = requireAuth();
        if ($user['role'] === 'Apoio') errorResponse('Acesso não permitido para o perfil Apoio.', 403);

        $html = (string)($body['html'] ?? '');
        $fileName = (string)($body['fileName'] ?? 'Guia_Ocorrencia_A3');
        if (empty($html)) errorResponse('Conteúdo HTML da guia não fornecido.', 400);

        $tempPdf = tempnam(sys_get_temp_dir(), 'pdf_a3_') . '.pdf';
        $success = renderHtmlToPdf($html, $tempPdf);
        if (!$success || !file_exists($tempPdf)) {
            errorResponse('Erro na geração do arquivo PDF.', 500);
        }

        $safeName = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $fileName) . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Content-Length: ' . filesize($tempPdf));
        readfile($tempPdf);
        @unlink($tempPdf);
        exit;
    }

    /* --------------------------------------------------------------------- */
    /* Backup Administrativo                                                 */
    /* --------------------------------------------------------------------- */
    if ($path === '/admin/backup' && $method === 'POST') {
        requireAdmin();
        $backup = createDatabaseBackup();
        jsonResponse(['ok' => true, 'backup' => $backup]);
    }

    /* --------------------------------------------------------------------- */
    /* Backup Completo da Taxação (Planilhas Excel por Escola, Resumo Geral e PDFs) */
    /* --------------------------------------------------------------------- */
    if (($path === '/admin/backup-taxacao-completo' || $path === '/admin/backup-taxacao') && ($method === 'GET' || $method === 'HEAD')) {
        requireAdmin();

        if (!class_exists('ZipArchive')) {
            errorResponse('Extensão ZipArchive não disponível no servidor PHP.', 500);
        }

        $schools = listSchools();
        $docs = listTaxDocs([], 'ASC');

        $schoolNameToCodeMap = [];
        $schoolsByCode = [];
        foreach ($schools as $s) {
            $code = strval($s['code'] ?? $s['id']);
            $schoolsByCode[$code] = $s;
            if (!empty($s['name'])) {
                $schoolNameToCodeMap[mb_strtolower(trim($s['name']))] = $code;
            }
        }

        // Agrupa documentos por código de escola
        $docsBySchool = [];
        foreach ($docs as $d) {
            $code = resolveTaxDocSchoolCode($d, $schoolNameToCodeMap);
            if (!isset($docsBySchool[$code])) {
                $docsBySchool[$code] = [];
            }
            $docsBySchool[$code][] = $d;
        }

        $zipFileName = 'backup_taxacao_completo_' . date('Ymd_His') . '.zip';
        $zipPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $zipFileName;

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            errorResponse('Não foi possível gerar o arquivo ZIP de backup.', 500);
        }

        // 1. Planilha Geral de Resumo dos Dados por Escola
        $resumoHeaders = [
            'Código da Escola',
            'Nome da Escola',
            'Município',
            'Documentos Encaminhados',
            'Aguardando Análise',
            'Conferidos / Analisados',
            'Taxados'
        ];

        $resumoRows = [];
        $totDocs = 0;
        $totAguardando = 0;
        $totAnalisados = 0;
        $totTaxados = 0;

        foreach ($schools as $s) {
            $code = strval($s['code'] ?? $s['id']);
            $schoolDocs = $docsBySchool[$code] ?? [];
            $docCount = count($schoolDocs);

            $aguardando = 0;
            $analisados = 0;
            $taxados = 0;

            foreach ($schoolDocs as $sd) {
                $insp = trim($sd['inspecaoStatus'] ?? ($sd['colunaL'] ?? ($sd['pdfInspecaoStatus'] ?? '')));
                $tax = trim($sd['taxacaoStatus'] ?? ($sd['colunaO'] ?? ($sd['pdfTaxacaoStatus'] ?? '')));

                if ($tax && $tax !== 'Pendente' && $tax !== 'Aguardando Análise') {
                    $taxados++;
                } elseif ($insp && $insp !== 'Pendente' && $insp !== 'Aguardando Análise') {
                    $analisados++;
                } else {
                    $aguardando++;
                }
            }

            $totDocs += $docCount;
            $totAguardando += $aguardando;
            $totAnalisados += $analisados;
            $totTaxados += $taxados;

            $resumoRows[] = [
                $code,
                mb_strtoupper((string)($s['name'] ?? '')),
                mb_strtoupper((string)($s['municipality'] ?? '')),
                $docCount,
                $aguardando,
                $analisados,
                $taxados
            ];
        }

        $resumoRows[] = [
            'TOTAL GERAL',
            'TODAS AS ESCOLAS CADASTRADAS (' . count($schools) . ')',
            '—',
            $totDocs,
            $totAguardando,
            $totAnalisados,
            $totTaxados
        ];

        $resumoXlsx = SimpleXlsx::create($resumoHeaders, $resumoRows, 'Resumo Geral');
        $zip->addFromString('00_Resumo_Geral_Taxacao.xlsx', $resumoXlsx);

        // 2. Planilhas Individuais para cada Escola com Documentos
        // Mapeamento de usuários para exibir o Login (mais curto) nas colunas de autenticação
        $nameToLoginMap = [];
        try {
            $userStmt = $db->query("SELECT login, name, email FROM users");
            while ($u = $userStmt->fetch()) {
                $uLogin = trim((string)($u['login'] ?? ''));
                $uName = trim((string)($u['name'] ?? ''));
                $uEmail = trim((string)($u['email'] ?? ''));
                if ($uLogin === '' && $uEmail !== '') {
                    $uLogin = explode('@', $uEmail)[0];
                }
                if ($uLogin !== '') {
                    $nameToLoginMap[mb_strtolower($uLogin)] = $uLogin;
                    if ($uName !== '') {
                        $nameToLoginMap[mb_strtolower($uName)] = $uLogin;
                    }
                    if ($uEmail !== '') {
                        $nameToLoginMap[mb_strtolower($uEmail)] = $uLogin;
                    }
                }
            }
        } catch (Exception $e) {}

        $formatAuthForExcel = function(string $authStr) use ($nameToLoginMap): string {
            $authStr = trim($authStr);
            if ($authStr === '' || $authStr === '—') return '—';
            if (strpos($authStr, ' em ') !== false) {
                [$uPart, $dPart] = explode(' em ', $authStr, 2);
                $uPartTrim = trim($uPart);
                $uPartLower = mb_strtolower($uPartTrim);
                $login = $nameToLoginMap[$uPartLower] ?? $uPartTrim;
                return $login . ' em ' . trim($dPart);
            }
            $lower = mb_strtolower($authStr);
            return $nameToLoginMap[$lower] ?? $authStr;
        };

        $escolaHeaders = [
            'Nº',
            'Data/Hora Envio',
            'Email Remetente',
            'Tipo do Documento',
            'Servidor',
            'MASP',
            'ADM',
            'Documento PDF',
            'Status Inspeção',
            'AUTH INSP',
            'Status Taxação',
            'AUTH TAX',
            'Observações'
        ];

        foreach ($docsBySchool as $code => $schoolDocs) {
            $schoolInfo = $schoolsByCode[$code] ?? null;
            $schoolName = $schoolInfo ? ($schoolInfo['name'] ?? $code) : ($schoolDocs[0]['schoolName'] ?? $code);
            $cleanSchoolName = preg_replace('/[^\w\-]/u', '_', $schoolName);
            $cleanSchoolName = trim(preg_replace('/_+/', '_', $cleanSchoolName), '_');

            $rows = [];
            foreach ($schoolDocs as $d) {
                $seqId = $d['seqId'] ?? $d['id'];
                $dt = $d['dataHora'] ?? '';
                $email = $d['email'] ?? '';
                $tipoDoc = $d['tipoDoc'] ?? '';
                $servidor = mb_strtoupper((string)($d['servidor'] ?? ''));
                $masp = $d['masp'] ?? '';
                $adm = $d['adm'] ?? '01';
                $fileName = $d['fileName'] ?? '';
                $inspStatus = $d['inspecaoStatus'] ?? ($d['colunaL'] ?? '');
                $authInsp = $formatAuthForExcel((string)($d['authInsp'] ?? ($d['colunaM'] ?? '')));
                $taxStatus = $d['taxacaoStatus'] ?? ($d['colunaO'] ?? '');
                $authTax = $formatAuthForExcel((string)($d['authTax'] ?? ($d['colunaP'] ?? '')));
                $obs = $d['coluna8'] ?? '';

                $rows[] = [
                    $seqId,
                    $dt,
                    $email,
                    $tipoDoc,
                    $servidor,
                    $masp,
                    $adm,
                    $fileName,
                    $inspStatus ?: 'Aguardando Análise',
                    $authInsp ?: '—',
                    $taxStatus ?: 'Aguardando Análise',
                    $authTax ?: '—',
                    $obs
                ];
            }

            $escolaXlsx = SimpleXlsx::create($escolaHeaders, $rows, 'Taxação');
            $zip->addFromString("Planilhas_Escolas/Escola_{$code}_{$cleanSchoolName}.xlsx", $escolaXlsx);
        }

        // 3. Documentos PDF Oficiais (exatamente os arquivos carimbados ativos da visualização)
        foreach ($docs as $d) {
            $pdfPath = $d['filePath'] ?? '';
            if (empty($pdfPath) || !file_exists($pdfPath)) {
                $fallback = UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . ($d['fileName'] ?? '');
                if (file_exists($fallback)) {
                    $pdfPath = $fallback;
                }
            }

            if (!empty($pdfPath) && file_exists($pdfPath)) {
                $entryName = $d['fileName'] ?: basename($pdfPath);
                $zip->addFile($pdfPath, "Documentos_PDF/" . $entryName);
            }
        }

        $zip->close();

        if (!file_exists($zipPath) || filesize($zipPath) === 0) {
            errorResponse('Erro ao compilar o arquivo ZIP de backup da taxação.', 500);
        }

        if (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $zipFileName . '"');
        header('Content-Length: ' . filesize($zipPath));
        header('Cache-Control: private, max-age=0, must-revalidate');

        readfile($zipPath);
        @unlink($zipPath);
        exit;
    }

    /* --------------------------------------------------------------------- */
    /* Exclusão Geral da Taxação (Purge Seguro com Confirmação Tripla)       */
    /* --------------------------------------------------------------------- */
    if ($path === '/admin/taxacao/purge' && $method === 'POST') {
        $adminUser = requireAdmin();

        $confirmText = trim((string)($body['confirmText'] ?? ''));
        if ($confirmText !== 'EXCLUIR TAXACAO') {
            errorResponse('Palavra de confirmação inválida. A operação foi cancelada por segurança.', 400);
        }

        $result = purgeAllTaxDocs();
        logAudit('taxacao', 'PURGE', $adminUser, [
            'summary' => "Exclusão geral da Taxação ({$result['deletedRecords']} registros, {$result['deletedFiles']} arquivos)",
            'after' => $result
        ]);
        jsonResponse([
            'ok' => true,
            'deletedRecords' => $result['deletedRecords'],
            'deletedFiles' => $result['deletedFiles'],
            'message' => "Exclusão concluída com sucesso! {$result['deletedRecords']} registro(s) e {$result['deletedFiles']} arquivo(s) foram apagados definitivamente."
        ]);
    }

    /* --------------------------------------------------------------------- */
    /* Controle de Modo de Manutenção do Sistema (Admin)                     */
    /* --------------------------------------------------------------------- */
    if ($path === '/admin/maintenance' && $method === 'POST') {
        $adminUser = requireAdmin();

        $globalSettings = getDocument('settings', 'global') ?? [];
        $currentData = $globalSettings['data'] ?? $globalSettings;
        $currentState = !empty($currentData['maintenanceMode']);
        $newState = isset($body['enabled']) ? (bool)$body['enabled'] : !$currentState;
        $customMsg = array_key_exists('message', $body)
            ? trim((string)$body['message'])
            : trim((string)($currentData['maintenanceMessage'] ?? ''));

        $nowStr = (new DateTime('now', new DateTimeZone('America/Sao_Paulo')))->format('d/m/Y H:i:s');
        $patch = [
            'maintenanceMode' => $newState,
            'maintenanceMessage' => $customMsg,
            'maintenanceUpdatedAt' => $nowStr,
            'maintenanceUpdatedBy' => $adminUser['email'] ?? '',
        ];
        setDocument('settings', 'global', $patch, true);

        $terminatedCount = 0;
        if ($newState) {
            $terminatedCount = terminateNonAdminSessions();
        }

        logAudit('settings', $newState ? 'MAINTENANCE_ON' : 'MAINTENANCE_OFF', $adminUser, [
            'entityId' => 'global',
            'summary' => $newState
                ? "Modo manutenção ATIVADO ({$terminatedCount} sessão(ões) não-administrativa(s) encerrada(s))"
                : 'Modo manutenção DESATIVADO (sistema liberado)',
            'before' => ['maintenanceMode' => $currentState],
            'after' => array_merge($patch, ['terminatedSessions' => $terminatedCount])
        ]);

        jsonResponse([
            'ok' => true,
            'maintenanceMode' => $newState,
            'maintenanceMessage' => $customMsg,
            'terminatedSessions' => $terminatedCount,
            'message' => $newState
                ? "Site colocado em manutenção com sucesso! {$terminatedCount} sessão(ões) ativa(s) de usuários foram encerradas."
                : 'Modo de manutenção desativado! O acesso ao sistema foi liberado novamente.'
        ]);
    }

    /* --------------------------------------------------------------------- */
    /* Controle de Suspensão de Envio de Documentos na Taxação (Admin)       */
    /* --------------------------------------------------------------------- */
    if ($path === '/admin/taxacao/toggle-envio' && $method === 'POST') {
        $adminUser = requireAdmin();

        $globalSettings = getDocument('settings', 'global') ?? [];
        $currentData = $globalSettings['data'] ?? $globalSettings;
        $currentState = !empty($currentData['taxacaoEnvioBloqueado']);
        $newState = isset($body['bloqueado']) ? (bool)$body['bloqueado'] : !$currentState;

        setDocument('settings', 'global', ['taxacaoEnvioBloqueado' => $newState], true);
        logAudit('taxacao', 'UPDATE', $adminUser, [
            'entityId' => 'global',
            'summary' => 'Envio de documentos na Taxação ' . ($newState ? 'suspenso' : 'liberado'),
            'before' => ['taxacaoEnvioBloqueado' => $currentState],
            'after' => ['taxacaoEnvioBloqueado' => $newState]
        ]);

        jsonResponse([
            'ok' => true,
            'taxacaoEnvioBloqueado' => $newState,
            'message' => $newState 
                ? 'O envio de novos documentos para a taxação foi suspenso com sucesso.' 
                : 'O envio de novos documentos para a taxação foi liberado com sucesso.'
        ]);
    }

    /* --------------------------------------------------------------------- */
    /* Módulo de Taxação                                                     */
    /* --------------------------------------------------------------------- */
    if ($path === '/taxacao-docs' && $method === 'GET') {
        $user = requireAuth();

        if (in_array($user['role'], ['Administrador', 'Apoio Admin', 'Apoio SISAP'])) {
            jsonResponse(['docs' => listTaxDocs()]);
        }

        $userSchools = getUserAssignedSchoolCodes($user);
        $userEmail = cleanEmail($user['email'] ?? '');
        $allDocs = listTaxDocs();
        $schoolNameToCodeMap = null;
        $filtered = [];
        foreach ($allDocs as $d) {
            $dSchool = resolveTaxDocSchoolCode($d, $schoolNameToCodeMap);
            $dEmail = cleanEmail($d['email'] ?? '');
            if (($dSchool !== '' && in_array($dSchool, $userSchools)) || ($userEmail !== '' && $dEmail === $userEmail)) {
                $filtered[] = $d;
            }
        }

        jsonResponse(['docs' => $filtered]);
    }

    if ($path === '/taxacao-docs' && $method === 'POST') {
        $user = requireAuth();
        if (!in_array($user['role'], ['Escola', 'Diretor', 'Administrador'])) {
            errorResponse('Apenas os perfis Escola, Diretor e Administrador podem protocolar documentos no App Taxação.', 403);
        }

        $schoolCode = $_POST['schoolCode'] ?? ($body['schoolCode'] ?? null);
        $schoolName = $_POST['escola'] ?? ($_POST['schoolName'] ?? ($body['schoolName'] ?? null));
        if (empty($schoolCode) && !empty($schoolName)) {
            if (preg_match('#^(\d+)\s*-\s*(.+)$#', $schoolName, $matches)) {
                $schoolCode = $matches[1];
                $schoolName = $matches[2];
            } else {
                $schoolCode = $schoolName;
            }
        }
        if (empty($schoolName)) {
            $schoolName = $schoolCode;
        }

        if ($user['role'] !== 'Administrador') {
            $globalSettings = getDocument('settings', 'global') ?? [];
            $settingsData = $globalSettings['data'] ?? $globalSettings;
            if (!empty($settingsData['taxacaoEnvioBloqueado'])) {
                errorResponse('O envio de novos documentos para a taxação está temporariamente suspenso pela administração em virtude do encerramento do prazo.', 403);
            }

            $userSchools = getUserAssignedSchoolCodes($user);
            if (!in_array(strval($schoolCode), $userSchools)) {
                errorResponse('Você não tem permissão para protocolar documentos para esta escola.', 403);
            }
        }

        $tipoDoc = $_POST['tipoDoc'] ?? ($body['tipoDoc'] ?? null);
        $servidor = $_POST['servidor'] ?? ($body['servidor'] ?? null);
        $masp = $_POST['masp'] ?? ($body['masp'] ?? null);
        $adm = $_POST['adm'] ?? ($body['adm'] ?? '01');
        $coluna8 = $_POST['coluna8'] ?? ($body['coluna8'] ?? '');

        // Obtém o buffer do PDF via upload multipart ($_FILES) ou base64 ($body)
        $buffer = null;
        $uploadedFileName = '';
        if (!empty($_FILES['file']['tmp_name']) && (is_uploaded_file($_FILES['file']['tmp_name']) || file_exists($_FILES['file']['tmp_name']))) {
            $buffer = file_get_contents($_FILES['file']['tmp_name']);
            $uploadedFileName = $_FILES['file']['name'] ?? '';
        } elseif (!empty($_FILES['pdf_file']['tmp_name']) && (is_uploaded_file($_FILES['pdf_file']['tmp_name']) || file_exists($_FILES['pdf_file']['tmp_name']))) {
            $buffer = file_get_contents($_FILES['pdf_file']['tmp_name']);
            $uploadedFileName = $_FILES['pdf_file']['name'] ?? '';
        } elseif (!empty($body['pdfBase64'])) {
            $cleanBase64 = preg_replace('#^data:application/pdf;base64,#i', '', (string)$body['pdfBase64']);
            $buffer = base64_decode($cleanBase64);
        }

        // Trava de segurança: Tamanho máximo de 8MB (8.388.608 bytes)
        $maxSizeBytes = 8 * 1024 * 1024;
        if (!empty($buffer) && strlen($buffer) > $maxSizeBytes) {
            errorResponse('O documento excede o tamanho máximo permitido de 8MB.', 400);
        }

        // Trava de segurança: O tipo de arquivo obrigatório é PDF
        if ($uploadedFileName && strtolower(pathinfo($uploadedFileName, PATHINFO_EXTENSION)) !== 'pdf') {
            errorResponse('O envio do documento deve ser obrigatoriamente no formato PDF.', 400);
        }

        $isEscalaFerias = (stripos($tipoDoc, 'escala') !== false && (stripos($tipoDoc, 'férias') !== false || stripos($tipoDoc, 'ferias') !== false));

        if ($isEscalaFerias) {
            $servidor = '';
            $masp = '';
            $adm = '';
            if (!$schoolCode || !$tipoDoc || empty($buffer)) {
                errorResponse('Preencha a escola, tipo de documento e anexe o arquivo PDF.', 400);
            }
        } else {
            if (!$schoolCode || !$tipoDoc || !$servidor || !$masp || empty($buffer)) {
                errorResponse('Preencha todos os campos obrigatórios e anexe o arquivo PDF.', 400);
            }
        }

        if (substr($buffer, 0, 4) !== '%PDF') {
            errorResponse('O arquivo enviado não possui formato PDF válido.', 400);
        }

        $nextSeqId = getNextTaxDocSeqId();
        $docId = (string)$nextSeqId;

        $cleanTipo = sanitizeFileNamePart($tipoDoc);
        if ($isEscalaFerias) {
            $cleanSchool = sanitizeFileNamePart($schoolName);
            $fileName = "{$nextSeqId}_{$cleanTipo}_{$cleanSchool}.pdf";
        } else {
            $cleanServidor = sanitizeFileNamePart($servidor);
            $fileName = "{$nextSeqId}_{$cleanTipo}_{$cleanServidor}.pdf";
        }
        $filePath = UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . $fileName;

        // Salva o PDF ativo oficial diretamente na raiz de uploads/taxacao/
        file_put_contents($filePath, $buffer);

        // Salva a cópia matriz (limpa/original para re-carimbagem) nas subpastas matrizes/ e .matrizes/
        $matrizesDir = UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . 'matrizes';
        $dotMatrizesDir = UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . '.matrizes';
        if (!is_dir($matrizesDir)) {
            @mkdir($matrizesDir, 0777, true);
        }
        if (!is_dir($dotMatrizesDir)) {
            @mkdir($dotMatrizesDir, 0777, true);
        }
        $matrizFilePath = $matrizesDir . DIRECTORY_SEPARATOR . $fileName;
        file_put_contents($matrizFilePath, $buffer);
        file_put_contents($dotMatrizesDir . DIRECTORY_SEPARATOR . $fileName, $buffer);
        $origFilePath = $matrizFilePath;

        $dataHora = (new DateTime())->format('d/m/Y H:i:s');

        $created = insertTaxDoc([
            'id' => $docId,
            'seqId' => $nextSeqId,
            'schoolCode' => (string)$schoolCode,
            'schoolName' => (string)$schoolName,
            'dataHora' => $dataHora,
            'email' => cleanEmail($user['email']),
            'tipoDoc' => trim((string)$tipoDoc),
            'servidor' => trim((string)$servidor),
            'masp' => trim((string)$masp),
            'adm' => trim((string)$adm),
            'coluna8' => trim((string)$coluna8),
            'driveLink' => "api/taxacao-docs/{$docId}/file",
            'fileName' => $fileName,
            'filePath' => $filePath,
            'originalFilePath' => $origFilePath,
            'inspecaoStatus' => '',
            'authInsp' => '',
            'taxacaoStatus' => '',
            'authTax' => '',
        ]);

        logAudit('taxacao', 'CREATE', $user, [
            'entityId' => $docId,
            'schoolCode' => (string)$schoolCode,
            'summary' => "Documento protocolado na Taxação: {$tipoDoc} - " . ($servidor ?: $schoolName),
            'after' => $created
        ]);

        jsonResponse($created, 201);
    }

    if ($path === '/taxacao-docs/paginated' && $method === 'GET') {
        $user = requireAuth();
        $userRole = $user['role'] ?? 'Escola';
        $userEmail = cleanEmail($user['email'] ?? '');
        $userSchools = in_array($userRole, ['Administrador', 'Apoio Admin', 'Apoio SISAP'], true)
            ? []
            : getUserAssignedSchoolCodes($user);

        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(200, (int)($_GET['limit'] ?? 100)));

        $result = queryTaxDocsPaginated([
            'user' => $user,
            'page' => $page,
            'perPage' => $perPage,
            'order' => $_GET['order'] ?? 'ASC',
            'search' => (string)($_GET['search'] ?? ''),
            'school' => (string)($_GET['school'] ?? ''),
            'tipoDoc' => (string)($_GET['tipoDoc'] ?? ''),
            'inspStatus' => (string)($_GET['inspStatus'] ?? ''),
            'taxStatus' => (string)($_GET['taxStatus'] ?? ''),
        ]);

        $allSchools = listSchools();
        $schoolMunicipalityMap = [];
        $schoolNameToCodeMap = [];
        foreach ($allSchools as $s) {
            $code = strval($s['code'] ?? '');
            $name = trim($s['name'] ?? '');
            if ($code !== '') {
                $schoolNameToCodeMap[mb_strtolower($name)] = $code;
                $schoolNameToCodeMap[mb_strtolower($code . ' - ' . $name)] = $code;
                $schoolNameToCodeMap[$code] = $code;
            }
            $muni = trim($s['municipality'] ?? '');
            if ($muni !== '') {
                $schoolMunicipalityMap[$code] = $muni;
                $schoolMunicipalityMap[mb_strtolower($name)] = $muni;
            }
        }

        foreach ($result['docs'] as &$d) {
            $sc = strval($d['schoolCode'] ?? '');
            if ($sc === '') {
                $sc = resolveTaxDocSchoolCode($d, $schoolNameToCodeMap);
            }
            $escolaName = $d['escola'] ?? ($d['schoolName'] ?? '');
            $d['schoolCode'] = $sc;
            $d['municipio'] = $schoolMunicipalityMap[$sc] ?? $schoolMunicipalityMap[mb_strtolower(trim($escolaName))] ?? ($d['municipio'] ?? ($d['municipality'] ?? ''));

            $rowDocEmail = cleanEmail($d['email'] ?? '');
            $isRowAssignedSchool = ($sc !== '' && in_array($sc, $userSchools, true));
            $isRowProtocolOwner = ($userEmail !== '' && $rowDocEmail === $userEmail);
            $d['canEditThisDoc'] = in_array($userRole, ['Escola', 'Diretor', 'Administrador'], true)
                && ($userRole === 'Administrador' || $isRowAssignedSchool || $isRowProtocolOwner);
        }
        unset($d);

        jsonResponse($result);
    }

    if (preg_match('#^/taxacao-docs/([^/]+)$#', $path, $m)) {
        $id = urldecode($m[1]);
        $user = requireAuth();

        if ($method === 'PATCH') {
            $existing = getTaxDoc($id);
            if (!$existing) errorResponse('Documento de taxação não encontrado.', 404);

            if (!in_array($user['role'], ['Administrador', 'Apoio SISAP'])) {
                $userSchools = getUserAssignedSchoolCodes($user);
                $docSchool = resolveTaxDocSchoolCode($existing);
                $isOwner = cleanEmail($existing['email'] ?? '') === cleanEmail($user['email'] ?? '');
                if (!in_array($docSchool, $userSchools) && !$isOwner) {
                    errorResponse('Você não tem permissão para alterar documentos desta escola.', 403);
                }
            }

            $updates = [];
            $currentUserLogin = !empty($user['login']) ? $user['login'] : (!empty($user['email']) ? explode('@', $user['email'])[0] : $user['name']);

            if (array_key_exists('inspecaoStatus', $body) || array_key_exists('pdfInspecaoStatus', $body)) {
                if (!in_array($user['role'], ['Administrador', 'Inspetor'])) {
                    errorResponse('Apenas administradores e inspetores podem atualizar o status da Inspeção.', 403);
                }
                $rawVal = array_key_exists('inspecaoStatus', $body) ? $body['inspecaoStatus'] : $body['pdfInspecaoStatus'];
                $val = trim((string)$rawVal);
                $isBlank = empty($val) || $val === 'Não Analisado' || $val === 'Sem Análise' || $val === 'Aguardando Análise' || $val === 'Pendente' || strpos($val, 'Retirar marcação') !== false;
                $finalStatus = $isBlank ? '' : $val;
                $updates['inspecaoStatus'] = $finalStatus;
                $updates['pdfInspecaoStatus'] = $finalStatus;
                $updates['authInsp'] = $isBlank ? '' : ($body['authInsp'] ?? ($currentUserLogin . ' em ' . (new DateTime())->format('d/m/Y H:i:s')));
                $updates['maspInsp'] = $isBlank ? '' : (!empty($user['masp']) ? $user['masp'] : ($body['maspInsp'] ?? ''));
                if ($isBlank || $val !== 'Doc. Validado') {
                    if (!array_key_exists('signatureInsp', $body) || empty($body['signatureInsp'])) {
                        $updates['signatureInsp'] = null;
                    }
                }
            }

            if (array_key_exists('signatureInsp', $body)) {
                if (!in_array($user['role'], ['Administrador', 'Inspetor'])) {
                    errorResponse('Apenas administradores e inspetores podem atualizar a assinatura da Inspeção.', 403);
                }
                $sig = $body['signatureInsp'];
                if ($sig === null || empty($sig)) {
                    $updates['signatureInsp'] = null;
                } elseif (is_array($sig)) {
                    $sigStatus = !empty($sig['status']) ? $sig['status'] : 'Doc. Validado';
                    $sig['status'] = $sigStatus;
                    if (empty($sig['masp']) && !empty($user['masp'])) {
                        $sig['masp'] = $user['masp'];
                    }
                    $updates['inspecaoStatus'] = $sigStatus;
                    $updates['pdfInspecaoStatus'] = $sigStatus;
                    $sigDate = !empty($sig['date']) ? $sig['date'] : (new DateTime())->format('d/m/Y H:i:s');
                    $updates['authInsp'] = $body['authInsp'] ?? ($currentUserLogin . ' em ' . $sigDate);
                    $updates['maspInsp'] = !empty($sig['masp']) ? $sig['masp'] : (!empty($user['masp']) ? $user['masp'] : '');
                    $updates['signatureInsp'] = $sig;
                }
            }

            if (array_key_exists('taxacaoStatus', $body) || array_key_exists('pdfTaxacaoStatus', $body)) {
                if (!in_array($user['role'], ['Administrador', 'Taxador', 'Apoio SISAP'])) {
                    errorResponse('Apenas administradores, taxadores e Apoio SISAP podem atualizar o status da Taxação.', 403);
                }
                $rawVal = array_key_exists('taxacaoStatus', $body) ? $body['taxacaoStatus'] : $body['pdfTaxacaoStatus'];
                $val = trim((string)$rawVal);
                $isBlank = empty($val) || $val === 'Não Analisado' || $val === 'Sem Análise' || $val === 'Aguardando Análise' || $val === 'Pendente' || strpos($val, 'Retirar marcação') !== false;
                if ($user['role'] === 'Apoio SISAP') {
                    if (!$isBlank && $val !== 'PASEP Gerado') {
                        errorResponse('O perfil Apoio SISAP só tem permissão para marcar a opção "PASEP Gerado".', 403);
                    }
                    if ($isBlank && !empty($existing['taxacaoStatus']) && $existing['taxacaoStatus'] !== 'PASEP Gerado') {
                        errorResponse('O perfil Apoio SISAP não pode remover análises que não sejam "PASEP Gerado".', 403);
                    }
                }
                $taxAuthorLabel = ($user['role'] === 'Apoio SISAP')
                    ? ('Apoio SISAP - ' . (!empty($user['name']) ? $user['name'] : $currentUserLogin))
                    : $currentUserLogin;
                $finalStatus = $isBlank ? '' : $val;
                $updates['taxacaoStatus'] = $finalStatus;
                $updates['pdfTaxacaoStatus'] = $finalStatus;
                $updates['authTax'] = $isBlank ? '' : ($body['authTax'] ?? ($taxAuthorLabel . ' em ' . (new DateTime())->format('d/m/Y H:i:s')));
                $updates['maspTax'] = $isBlank ? '' : (!empty($user['masp']) ? $user['masp'] : ($body['maspTax'] ?? ''));
                if ($isBlank || ($val !== 'Taxado' && $val !== 'PASEP Gerado')) {
                    if (!array_key_exists('signatureTax', $body) || empty($body['signatureTax'])) {
                        $updates['signatureTax'] = null;
                    }
                }
            }

            if (array_key_exists('signatureTax', $body)) {
                if (!in_array($user['role'], ['Administrador', 'Taxador', 'Apoio SISAP'])) {
                    errorResponse('Apenas administradores, taxadores e Apoio SISAP podem atualizar a assinatura da Taxação.', 403);
                }
                $sig = $body['signatureTax'];
                if ($user['role'] === 'Apoio SISAP') {
                    if (is_array($sig) && ($sig['status'] ?? '') !== 'PASEP Gerado') {
                        errorResponse('O perfil Apoio SISAP só tem permissão para validar a opção "PASEP Gerado".', 403);
                    }
                    if ($sig === null && !empty($existing['taxacaoStatus']) && $existing['taxacaoStatus'] !== 'PASEP Gerado') {
                        errorResponse('O perfil Apoio SISAP não pode remover assinaturas que não sejam "PASEP Gerado".', 403);
                    }
                }
                if ($sig === null || empty($sig)) {
                    $updates['signatureTax'] = null;
                } elseif (is_array($sig)) {
                    $sigStatus = !empty($sig['status']) ? $sig['status'] : 'Taxado';
                    $sig['status'] = $sigStatus;
                    if (empty($sig['masp']) && !empty($user['masp'])) {
                        $sig['masp'] = $user['masp'];
                    }
                    $updates['taxacaoStatus'] = $sigStatus;
                    $updates['pdfTaxacaoStatus'] = $sigStatus;
                    $sigDate = !empty($sig['date']) ? $sig['date'] : (new DateTime())->format('d/m/Y H:i:s');
                    $taxAuthorLabel = ($user['role'] === 'Apoio SISAP')
                        ? ('Apoio SISAP - ' . (!empty($user['name']) ? $user['name'] : $currentUserLogin))
                        : $currentUserLogin;
                    $updates['authTax'] = $body['authTax'] ?? ($taxAuthorLabel . ' em ' . $sigDate);
                    $updates['maspTax'] = !empty($sig['masp']) ? $sig['masp'] : (!empty($user['masp']) ? $user['masp'] : '');
                    $updates['signatureTax'] = $sig;
                }
            }

            if (isset($body['coluna8'])) $updates['coluna8'] = $body['coluna8'];
            if (isset($body['observacoes']) && is_array($body['observacoes'])) $updates['observacoes'] = $body['observacoes'];

            $updated = updateTaxDoc($id, $updates);
            if ($updated) {
                // Se o cliente (navegador) enviou o PDF já carimbado via pdf-lib:
                $savedFromClient = false;
                if (!empty($body['stampedPdfBase64'])) {
                    $pdfBin = base64_decode((string)$body['stampedPdfBase64']);
                    if ($pdfBin && substr($pdfBin, 0, 4) === '%PDF') {
                        $targetPath = UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . ($updated['fileName'] ?? basename($updated['filePath'] ?? ''));
                        file_put_contents($targetPath, $pdfBin);
                        @chmod($targetPath, 0666);
                        @touch($targetPath);
                        $savedFromClient = true;
                    }
                }

                if (!$savedFromClient) {
                    try {
                        restampTaxDocPdf($updated);
                    } catch (Exception $e) {}
                }
            }

            logAudit('taxacao', 'ANALYZE', $user, [
                'entityId' => $id,
                'schoolCode' => resolveTaxDocSchoolCode($existing),
                'summary' => "Atualização/análise no documento #{$id} da Taxação",
                'before' => [
                    'inspecaoStatus' => $existing['inspecaoStatus'] ?? '',
                    'taxacaoStatus' => $existing['taxacaoStatus'] ?? '',
                    'pdfInspecaoStatus' => $existing['pdfInspecaoStatus'] ?? '',
                    'pdfTaxacaoStatus' => $existing['pdfTaxacaoStatus'] ?? ''
                ],
                'after' => $updates
            ]);

            jsonResponse($updated);
        }

        if ($method === 'DELETE') {
            if ($user['role'] !== 'Administrador') {
                errorResponse('Apenas administradores podem excluir documentos de taxação.', 403);
            }
            $beforeDoc = getTaxDoc($id);
            $ok = deleteTaxDoc($id);
            if (!$ok) errorResponse('Documento não encontrado.', 404);
            logAudit('taxacao', 'DELETE', $user, [
                'entityId' => $id,
                'schoolCode' => $beforeDoc ? resolveTaxDocSchoolCode($beforeDoc) : '',
                'summary' => "Exclusão do documento #{$id} da Taxação (" . ($beforeDoc['tipoDoc'] ?? '') . ")",
                'before' => $beforeDoc
            ]);
            jsonResponse(['success' => true, 'message' => 'Documento excluído com sucesso.']);
        }
    }

    /* --------------------------------------------------------------------- */
    /* Retificação / Edição de Registro do Protocolo de Taxação pelas Escolas */
    /* --------------------------------------------------------------------- */
    if (preg_match('#^/taxacao-docs/([^/]+)/edit$#', $path, $m) && $method === 'POST') {
        $id = urldecode($m[1]);
        $user = requireAuth();
        $existing = getTaxDoc($id);
        if (!$existing) errorResponse('Documento não encontrado.', 404);

        if (!in_array($user['role'], ['Administrador', 'Escola', 'Diretor'])) {
            errorResponse('Seu perfil não tem permissão para editar registros de protocolo.', 403);
        }

        if ($user['role'] !== 'Administrador') {
            $userSchools = array_map('strval', getUserAssignedSchoolCodes($user));
            $docSchool = strval(resolveTaxDocSchoolCode($existing));
            $isOwner = (cleanEmail($existing['email'] ?? '') !== '' && cleanEmail($existing['email'] ?? '') === cleanEmail($user['email'] ?? ''));
            $hasSchoolAccess = ($docSchool !== '' && in_array($docSchool, $userSchools, true));
            if (!$hasSchoolAccess && !$isOwner) {
                errorResponse('Você não tem permissão para editar documentos desta escola.', 403);
            }
        }

        // REGRA DE BLOQUEIO: Não pode ser editado se for marcado pelo taxador como "Taxado"
        $taxStatus = trim((string)($existing['taxacaoStatus'] ?? ($existing['pdfTaxacaoStatus'] ?? ($existing['colunaO'] ?? ''))));
        if ($taxStatus === 'Taxado' && $user['role'] !== 'Administrador') {
            errorResponse('Este documento já foi marcado como "Taxado" pelo taxador e não pode mais ser editado.', 403);
        }

        // Dados submetidos
        $schoolCode = trim((string)($_POST['schoolCode'] ?? ($body['schoolCode'] ?? '')));
        $schoolName = trim((string)($_POST['escola'] ?? ($_POST['schoolName'] ?? ($body['schoolName'] ?? ''))));
        if (empty($schoolCode) && !empty($schoolName)) {
            if (preg_match('#^(\d+)\s*-\s*(.+)$#', $schoolName, $matches)) {
                $schoolCode = $matches[1];
                $schoolName = $matches[2];
            } else {
                $schoolCode = $schoolName;
            }
        }
        if (empty($schoolName)) $schoolName = $existing['schoolName'] ?? ($existing['escola'] ?? $schoolCode);
        if (empty($schoolCode)) $schoolCode = $existing['schoolCode'] ?? '';

        $tipoDoc = trim((string)($_POST['tipoDoc'] ?? ($body['tipoDoc'] ?? ($existing['tipoDoc'] ?? ''))));
        $isEscala = (stripos($tipoDoc, 'escala') !== false && (stripos($tipoDoc, 'férias') !== false || stripos($tipoDoc, 'ferias') !== false));

        $servidor = $isEscala ? '' : trim((string)($_POST['servidor'] ?? ($body['servidor'] ?? ($existing['servidor'] ?? ''))));
        $masp = $isEscala ? '' : trim((string)($_POST['masp'] ?? ($body['masp'] ?? ($existing['masp'] ?? ''))));
        $adm = $isEscala ? '' : trim((string)($_POST['adm'] ?? ($body['adm'] ?? ($existing['adm'] ?? '01'))));
        $coluna8 = trim((string)($_POST['coluna8'] ?? ($body['coluna8'] ?? ($existing['coluna8'] ?? ''))));

        // Validação obrigatória para documentos nominados
        if (!$isEscala) {
            if (empty($servidor)) errorResponse('O nome do servidor é obrigatório.', 400);
            if (empty($masp)) errorResponse('O MASP do servidor é obrigatório.', 400);
        }

        // Substituição opcional de arquivo PDF
        $hasNewFile = false;
        $uploadedFileName = '';
        $newFilePath = null;
        $newFileName = null;

        if (!empty($_FILES['file']['tmp_name']) && (is_uploaded_file($_FILES['file']['tmp_name']) || file_exists($_FILES['file']['tmp_name']))) {
            $buffer = file_get_contents($_FILES['file']['tmp_name']);
            $uploadedFileName = $_FILES['file']['name'] ?? '';
            if (!preg_match('/\.pdf$/i', $uploadedFileName) || substr($buffer, 0, 4) !== '%PDF') {
                errorResponse('O arquivo anexado deve ser um documento PDF válido.', 400);
            }
            if (strlen($buffer) > 8 * 1024 * 1024) {
                errorResponse('O arquivo PDF excede o limite máximo permitido de 8MB.', 400);
            }

            $cleanTipo = sanitizeFileNamePart($tipoDoc);
            $cleanSchool = sanitizeFileNamePart($schoolName);
            $cleanServidor = sanitizeFileNamePart($servidor);
            $seqId = $existing['seqId'] ?? $existing['seq_id'] ?? $id;

            if ($isEscala) {
                $newFileName = "{$seqId}_{$cleanTipo}_{$cleanSchool}.pdf";
            } else {
                $newFileName = "{$seqId}_{$cleanTipo}_{$cleanServidor}.pdf";
            }

            $targetPath = UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . $newFileName;
            file_put_contents($targetPath, $buffer);
            @chmod($targetPath, 0666);

            $matrizesDir = UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . 'matrizes';
            if (!is_dir($matrizesDir)) @mkdir($matrizesDir, 0777, true);
            file_put_contents($matrizesDir . DIRECTORY_SEPARATOR . $newFileName, $buffer);

            $dotMatrizesDir = UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . '.matrizes';
            if (!is_dir($dotMatrizesDir)) @mkdir($dotMatrizesDir, 0777, true);
            file_put_contents($dotMatrizesDir . DIRECTORY_SEPARATOR . $newFileName, $buffer);

            if (!empty($existing['fileName']) && $existing['fileName'] !== $newFileName) {
                $oldMain = UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . $existing['fileName'];
                if (file_exists($oldMain)) @unlink($oldMain);
                $oldM1 = $matrizesDir . DIRECTORY_SEPARATOR . $existing['fileName'];
                if (file_exists($oldM1)) @unlink($oldM1);
                $oldM2 = $dotMatrizesDir . DIRECTORY_SEPARATOR . $existing['fileName'];
                if (file_exists($oldM2)) @unlink($oldM2);
            }

            $hasNewFile = true;
            $newFilePath = $targetPath;
        }

        // Mapeamento e comparação detalhada das alterações (Diffs)
        $diffs = [];
        $oldSchool = trim((string)($existing['schoolName'] ?? ($existing['escola'] ?? '')));
        if ($schoolName !== '' && $schoolName !== $oldSchool) {
            $diffs[] = "Escola: de \"{$oldSchool}\" para \"{$schoolName}\"";
        }
        $oldTipo = trim((string)($existing['tipoDoc'] ?? ''));
        if ($tipoDoc !== '' && $tipoDoc !== $oldTipo) {
            $diffs[] = "Tipo de Documento: de \"{$oldTipo}\" para \"{$tipoDoc}\"";
        }
        $oldServidor = trim((string)($existing['servidor'] ?? ''));
        if ($servidor !== $oldServidor) {
            $diffs[] = "Servidor: de \"{$oldServidor}\" para \"{$servidor}\"";
        }
        $oldMasp = trim((string)($existing['masp'] ?? ''));
        if ($masp !== $oldMasp) {
            $diffs[] = "MASP: de \"{$oldMasp}\" para \"{$masp}\"";
        }
        $oldAdm = trim((string)($existing['adm'] ?? '01'));
        if ($adm !== $oldAdm) {
            $diffs[] = "Admissão: de \"{$oldAdm}\" para \"{$adm}\"";
        }
        $oldColuna8 = trim((string)($existing['coluna8'] ?? ''));
        if ($coluna8 !== $oldColuna8) {
            $diffs[] = "Obs. Inicial: de \"{$oldColuna8}\" para \"{$coluna8}\"";
        }

        $hadPrevInsp = (!empty($existing['inspecaoStatus']) && $existing['inspecaoStatus'] !== 'Pendente' && $existing['inspecaoStatus'] !== 'Aguardando Análise')
                    || (!empty($existing['signatureInsp']));
        $hadPrevTax = (!empty($existing['taxacaoStatus']) && $existing['taxacaoStatus'] !== 'Pendente' && $existing['taxacaoStatus'] !== 'Aguardando Análise')
                    || (!empty($existing['signatureTax']));

        if ($hasNewFile) {
            $diffs[] = "Arquivo PDF substituído por: \"{$uploadedFileName}\" (novo documento anexado)";
        }

        if ($hadPrevInsp || $hadPrevTax || $hasNewFile) {
            $diffs[] = "Status de análise da Inspeção e Taxação reiniciados para o padrão (Aguardando Análise)";
        }

        $nowSp = new DateTime('now', new DateTimeZone('America/Sao_Paulo'));
        $dataHoraStr = $nowSp->format('d/m/Y H:i:s');
        $userIdent = $user['name'] ?: $user['email'];
        if (!empty($user['masp'])) $userIdent .= ' (MASP: ' . $user['masp'] . ')';

        $currentObs = $existing['observacoes'] ?? [];
        if (!is_array($currentObs)) $currentObs = [];

        // Registro obrigatório no histórico de observações sobre quem, quando e o que alterou
        if (!empty($diffs)) {
            $motivoRetificacao = $hasNewFile ? 'Substituição de arquivo PDF e retificação cadastral' : 'Retificação cadastral dos dados do protocolo';
            $textoObs = "✏️ Registro retificado no sistema por {$userIdent} em {$dataHoraStr} ({$motivoRetificacao}):\n• " . implode("\n• ", $diffs);
            $novaObs = [
                'id' => 'obs_' . time() . '_' . substr(md5(random_bytes(6)), 0, 5),
                'autorNome' => $user['name'] ?: $user['email'],
                'autorEmail' => $user['email'],
                'autorRole' => $user['role'] ?: 'Escola',
                'texto' => $textoObs,
                'dataHora' => $dataHoraStr,
                'mencionados' => null,
            ];
            $currentObs[] = $novaObs;
        }

        $updates = [
            'schoolCode' => $schoolCode,
            'school_code' => $schoolCode,
            'schoolName' => $schoolName,
            'school_name' => $schoolName,
            'escola' => $schoolName,
            'tipoDoc' => $tipoDoc,
            'tipo_doc' => $tipoDoc,
            'servidor' => $servidor,
            'masp' => $masp,
            'adm' => $adm,
            'coluna8' => $coluna8,
            'observacoes' => $currentObs,
            'retificadoEm' => $dataHoraStr,
            'retificadoPor' => $userIdent,

            // REINICIALIZAÇÃO COMPLETA DOS CAMPOS DE ANÁLISE AO PADRÃO INICIAL
            'inspecaoStatus' => '',
            'inspecao_status' => '',
            'colunaL' => '',
            'pdfInspecaoStatus' => '',
            'authInsp' => '',
            'auth_insp' => '',
            'colunaM' => '',
            'maspInsp' => '',
            'signatureInsp' => null,

            'taxacaoStatus' => '',
            'taxacao_status' => '',
            'colunaO' => '',
            'pdfTaxacaoStatus' => '',
            'authTax' => '',
            'auth_tax' => '',
            'colunaP' => '',
            'maspTax' => '',
            'signatureTax' => null,
        ];

        if ($hasNewFile && $newFilePath && $newFileName) {
            $updates['fileName'] = $newFileName;
            $updates['file_name'] = $newFileName;
            $updates['filePath'] = $newFilePath;
            $updates['file_path'] = $newFilePath;
            $updates['originalFilePath'] = $newFilePath;
            $updates['driveLink'] = "api/taxacao-docs/{$id}/file";
        }

        $updatedDoc = updateTaxDoc($id, $updates);

        // Se o PDF não foi substituído mas possuía carimbos prévios, restaura o PDF limpo da matriz
        if (!$hasNewFile && $updatedDoc) {
            try {
                restampTaxDocPdf($updatedDoc);
            } catch (Throwable $e) {}
        }

        logAudit('taxacao', 'UPDATE', $user, [
            'entityId' => $id,
            'schoolCode' => $schoolCode,
            'summary' => "Registro #{$id} retificado por {$user['name']} em {$dataHoraStr}",
            'before' => [
                'schoolName' => $oldSchool,
                'tipoDoc' => $oldTipo,
                'servidor' => $oldServidor,
                'masp' => $oldMasp,
                'adm' => $oldAdm,
                'coluna8' => $oldColuna8,
            ],
            'after' => [
                'schoolName' => $schoolName,
                'tipoDoc' => $tipoDoc,
                'servidor' => $servidor,
                'masp' => $masp,
                'adm' => $adm,
                'coluna8' => $coluna8,
                'diffs' => $diffs
            ]
        ]);

        jsonResponse([
            'ok' => true,
            'success' => true,
            'doc' => $updatedDoc,
            'diffs' => $diffs,
            'observacao' => !empty($novaObs) ? $novaObs : null
        ]);
    }

    if (preg_match('#^/taxacao-docs/([^/]+)/file$#', $path, $m) && ($method === 'GET' || $method === 'HEAD')) {
        $user = getAuthenticatedUser();
        if (!$user) errorResponse('Acesso não autenticado para visualizar o arquivo.', 401);

        $id = urldecode($m[1]);
        $doc = getTaxDoc($id);
        if (!$doc) errorResponse('Documento não encontrado.', 404);

        if (!in_array($user['role'], ['Administrador', 'Apoio Admin', 'Apoio SISAP'])) {
            $userSchools = getUserAssignedSchoolCodes($user);
            $docSchool = resolveTaxDocSchoolCode($doc);
            $isOwner = cleanEmail($doc['email'] ?? '') === cleanEmail($user['email'] ?? '');
            if (!in_array($docSchool, $userSchools) && !$isOwner) {
                errorResponse('Você não tem permissão para visualizar arquivos desta escola.', 403);
            }
        }

        $filePath = $doc['filePath'] ?? '';
        if (!empty($_GET['matrix'])) {
            $fName = $doc['fileName'] ?? basename($filePath);
            $idPrefix = strtok($fName, '_');
            $matrizesDir = UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . 'matrizes';
            $dotMatrizesDir = UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . '.matrizes';
            $cand1 = $matrizesDir . DIRECTORY_SEPARATOR . $fName;
            $cand2 = $dotMatrizesDir . DIRECTORY_SEPARATOR . $fName;
            if (file_exists($cand1) && filesize($cand1) > 0) {
                $filePath = $cand1;
            } elseif (file_exists($cand2) && filesize($cand2) > 0) {
                $filePath = $cand2;
            } elseif ($idPrefix) {
                $glob1 = glob($matrizesDir . DIRECTORY_SEPARATOR . $idPrefix . '_*.pdf');
                if (!empty($glob1) && file_exists($glob1[0]) && filesize($glob1[0]) > 0) {
                    $filePath = $glob1[0];
                } else {
                    $glob2 = glob($dotMatrizesDir . DIRECTORY_SEPARATOR . $idPrefix . '_*.pdf');
                    if (!empty($glob2) && file_exists($glob2[0]) && filesize($glob2[0]) > 0) {
                        $filePath = $glob2[0];
                    }
                }
            }
        }

        if (empty($filePath) || !file_exists($filePath)) {
            $fallback = UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . ($doc['fileName'] ?? '');
            if (file_exists($fallback)) {
                $filePath = $fallback;
            } else {
                $idPrefix = strtok($doc['fileName'] ?? '', '_');
                $globActive = $idPrefix ? glob(UPLOADS_TAXACAO_DIR . DIRECTORY_SEPARATOR . $idPrefix . '_*.pdf') : [];
                if (!empty($globActive) && file_exists($globActive[0]) && filesize($globActive[0]) > 0) {
                    $filePath = $globActive[0];
                } else {
                    errorResponse('Arquivo físico não encontrado no servidor.', 404);
                }
            }
        }

        if (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . rawurlencode($doc['fileName']) . '"');
        header('Content-Length: ' . filesize($filePath));
        header('Accept-Ranges: bytes');
        header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');

        if ($method === 'GET') {
            readfile($filePath);
        }
        exit;
    }

    if (preg_match('#^/taxacao-docs/([^/]+)/observacoes$#', $path, $m) && $method === 'POST') {
        $user = requireAuth();
        $id = urldecode($m[1]);
        $doc = getTaxDoc($id);
        if (!$doc) errorResponse('Documento não encontrado.', 404);

        if (!in_array($user['role'], ['Administrador', 'Apoio SISAP'])) {
            $userSchools = getUserAssignedSchoolCodes($user);
            $docSchool = resolveTaxDocSchoolCode($doc);
            $isOwner = cleanEmail($doc['email'] ?? '') === cleanEmail($user['email'] ?? '');
            if (!in_array($docSchool, $userSchools) && !$isOwner) {
                errorResponse('Você não tem permissão para adicionar observações a documentos desta escola.', 403);
            }
        }

        $texto = trim((string)($body['texto'] ?? ''));
        if (empty($texto)) errorResponse('O texto da observação não pode ser vazio.', 400);

        $mencionados = [];
        if (!empty($body['mencionados']) && is_array($body['mencionados'])) {
            foreach ($body['mencionados'] as $mItem) {
                if (!empty($mItem['email'])) {
                    $mencionados[] = [
                        'email' => cleanEmail($mItem['email']),
                        'name' => trim((string)($mItem['name'] ?? $mItem['email'])),
                        'role' => (string)($mItem['role'] ?? ''),
                        'lidoEm' => null,
                    ];
                }
            }
        }

        $nowSp = new DateTime('now', new DateTimeZone('America/Sao_Paulo'));
        $novaObs = [
            'id' => 'obs_' . time() . '_' . substr(md5(random_bytes(6)), 0, 5),
            'autorNome' => $user['name'] ?: $user['email'],
            'autorEmail' => $user['email'],
            'autorRole' => $user['role'] ?: 'Usuário',
            'texto' => $texto,
            'dataHora' => $nowSp->format('d/m/Y H:i:s'),
            'mencionados' => !empty($mencionados) ? $mencionados : null,
        ];

        $currentObs = $doc['observacoes'] ?? [];
        if (!is_array($currentObs)) $currentObs = [];
        $currentObs[] = $novaObs;

        $updated = updateTaxDoc($id, ['observacoes' => $currentObs]);
        jsonResponse([
            'ok' => true,
            'success' => true,
            'id' => $novaObs['id'],
            'observation' => $novaObs,
            'doc' => $updated
        ], 201);
    }

    if (preg_match('#^/taxacao-docs/([^/]+)/observacoes/(.+)$#', $path, $m) && $method === 'DELETE') {
        $user = requireAuth();
        if ($user['role'] !== 'Administrador') {
            errorResponse('Apenas administradores podem excluir observações.', 403);
        }
        $id = urldecode($m[1]);
        $obsId = urldecode($m[2]);
        $doc = getTaxDoc($id);
        if (!$doc) errorResponse('Documento não encontrado.', 404);

        $currentObs = $doc['observacoes'] ?? [];
        $filtered = array_values(array_filter($currentObs, function($o, $idx) use ($obsId) {
            return ($o['id'] ?? '') !== $obsId && (string)$idx !== $obsId;
        }, ARRAY_FILTER_USE_BOTH));

        $updated = updateTaxDoc($id, ['observacoes' => $filtered]);
        jsonResponse([
            'ok' => true,
            'success' => true,
            'message' => 'Observação excluída com sucesso.',
            'doc' => $updated
        ]);
    }

    if (preg_match('#^/taxacao/school-users/(.+)$#', $path, $m) && $method === 'GET') {
        $user = requireAuth();
        $code = urldecode($m[1]);
        jsonResponse(['users' => getAssignedUsersForSchool($code)]);
    }

    if ($path === '/taxacao/notifications' && $method === 'GET') {
        $user = requireAuth();
        $notifications = getUserTaxNotifications($user['email']);
        $unread = count(array_filter($notifications, fn($n) => empty($n['lido'])));
        jsonResponse(['unreadCount' => $unread, 'notifications' => $notifications]);
    }

    if (preg_match('#^/taxacao/notifications/([^/]+)/([^/]+)/read$#', $path, $m) && $method === 'POST') {
        $user = requireAuth();
        $docId = urldecode($m[1]);
        $obsId = urldecode($m[2]);
        jsonResponse(markTaxObservationRead($docId, $obsId, $user['email']));
    }

    if ($path === '/taxacao/notifications/read-all' && $method === 'POST') {
        $user = requireAuth();
        jsonResponse(['success' => true, 'totalUpdated' => markAllTaxObservationsRead($user['email'])]);
    }

    /* --------------------------------------------------------------------- */
    /* Escala de Férias                                                      */
    /* --------------------------------------------------------------------- */
    $requireEscalaSchoolAccess = function(string $sCode): array {
        $u = requireAuth();
        if (!in_array($u['role'], ['Administrador', 'Apoio Admin'])) {
            $userSchools = getUserAssignedSchoolCodes($u);
            if (!in_array(strval($sCode), $userSchools)) {
                errorResponse('Você não tem permissão para acessar a escala de férias desta escola.', 403);
            }
        }
        return $u;
    };

    $requireEscalaWriteAccess = function(string $sCode, ?string $ano = null) use ($requireEscalaSchoolAccess): array {
        $u = $requireEscalaSchoolAccess($sCode);
        $isTaxadorTeste = ($u['role'] === 'Taxador' && isTestSchool(null, $sCode));
        if (!in_array($u['role'], ['Administrador', 'Diretor', 'Escola']) && !$isTaxadorTeste) {
            errorResponse('Apenas os perfis Escola, Diretor e Administrador podem alterar registros na escala de férias.', 403);
        }
        return $u;
    };

    if (preg_match('#^/escala/([^/]+)$#', $path, $m) && $method === 'GET') {
        $schoolCode = urldecode($m[1]);
        $requireEscalaSchoolAccess($schoolCode);
        $ano = $_GET['ano'] ?? '2027';
        jsonResponse([
            'success' => true,
            'config' => getEscalaConfig($schoolCode, $ano),
            'servidores' => listEscalaServidores($schoolCode, $ano),
        ]);
    }

    if (preg_match('#^/escala/([^/]+)/config$#', $path, $m) && $method === 'PUT') {
        $schoolCode = urldecode($m[1]);
        $ano = (string)($body['ano'] ?? '2027');
        $escalaUser = $requireEscalaWriteAccess($schoolCode, $ano);
        $beforeCfg = getEscalaConfig($schoolCode, $ano);
        $updated = saveEscalaConfig($schoolCode, $body);
        clearEscalaSignature($schoolCode, $ano);
        logAudit('escala_ferias', 'UPDATE', $escalaUser, [
            'entityId' => "{$schoolCode}:{$ano}",
            'schoolCode' => $schoolCode,
            'summary' => "Configuração da Escala de Férias atualizada ({$schoolCode} / {$ano})",
            'before' => $beforeCfg,
            'after' => $updated
        ]);
        jsonResponse(['success' => true, 'config' => $updated]);
    }

    if (preg_match('#^/escala/([^/]+)/servidores$#', $path, $m) && $method === 'POST') {
        $schoolCode = urldecode($m[1]);
        $ano = (string)($body['ano'] ?? '2027');
        $escalaUser = $requireEscalaWriteAccess($schoolCode, $ano);
        $body['schoolCode'] = $schoolCode;
        $isNewSrv = empty($body['id']);
        $saved = saveEscalaServidor($body);
        updateEscalaResponsibleIfAllowed($schoolCode, $ano, $escalaUser);
        clearEscalaSignature($schoolCode, $ano);
        logAudit('escala_ferias', $isNewSrv ? 'CREATE' : 'UPDATE', $escalaUser, [
            'entityId' => (string)($saved['id'] ?? ($body['id'] ?? '')),
            'schoolCode' => $schoolCode,
            'summary' => ($isNewSrv ? 'Inclusão' : 'Edição') . " de servidor na Escala de Férias ({$schoolCode}): " . ($body['nome'] ?? $body['masp'] ?? ''),
            'after' => $saved
        ]);
        jsonResponse(['success' => true, 'servidor' => $saved]);
    }

    if (preg_match('#^/escala/([^/]+)/servidores/([^/]+)$#', $path, $m) && $method === 'DELETE') {
        $schoolCode = urldecode($m[1]);
        $ano = (string)($_GET['ano'] ?? ($body['ano'] ?? '2027'));
        $escalaUser = $requireEscalaWriteAccess($schoolCode, $ano);
        $id = urldecode($m[2]);
        $ok = deleteEscalaServidor($id, $schoolCode);
        if (!$ok) errorResponse('Servidor não encontrado na escala desta escola.', 404);
        updateEscalaResponsibleIfAllowed($schoolCode, $ano, $escalaUser);
        clearEscalaSignature($schoolCode, $ano);
        logAudit('escala_ferias', 'DELETE', $escalaUser, [
            'entityId' => $id,
            'schoolCode' => $schoolCode,
            'summary' => "Exclusão de servidor ({$id}) na Escala de Férias ({$schoolCode})"
        ]);
        jsonResponse(['success' => true, 'message' => 'Servidor removido com sucesso.']);
    }

    if (preg_match('#^/escala/([^/]+)/servidores/reorder$#', $path, $m) && $method === 'POST') {
        $schoolCode = urldecode($m[1]);
        $ano = (string)($body['ano'] ?? '2027');
        $escalaUser = $requireEscalaWriteAccess($schoolCode, $ano);
        $id = (string)($body['id'] ?? '');
        $dir = (int)($body['direction'] ?? 0);
        $ok = moveEscalaServidor($id, $schoolCode, $ano, $dir);
        updateEscalaResponsibleIfAllowed($schoolCode, $ano, $escalaUser);
        clearEscalaSignature($schoolCode, $ano);
        jsonResponse(['success' => $ok]);
    }

    if (preg_match('#^/escala/([^/]+)/servidores/([^/]+)/move$#', $path, $m) && $method === 'POST') {
        $schoolCode = urldecode($m[1]);
        $ano = (string)($body['ano'] ?? '2027');
        $escalaUser = $requireEscalaWriteAccess($schoolCode, $ano);
        $id = urldecode($m[2]);
        $dir = (int)($body['direction'] ?? 0);
        $ok = moveEscalaServidor($id, $schoolCode, $ano, $dir);
        updateEscalaResponsibleIfAllowed($schoolCode, $ano, $escalaUser);
        clearEscalaSignature($schoolCode, $ano);
        jsonResponse(['success' => $ok]);
    }

    if (preg_match('#^/escala/([^/]+)/sign$#', $path, $m) && $method === 'POST') {
        $schoolCode = urldecode($m[1]);
        $user = $requireEscalaSchoolAccess($schoolCode);
        if (!in_array($user['role'], ['Diretor', 'Administrador'])) {
            errorResponse('Apenas o Diretor Escolar ou Administrador podem assinar a escala de férias.', 403);
        }
        $ano = (string)($body['ano'] ?? ($_GET['ano'] ?? '2027'));
        $sig = signEscalaConfig($schoolCode, $ano, $user);
        logAudit('escala_ferias', 'SIGN', $user, [
            'entityId' => "{$schoolCode}:{$ano}",
            'schoolCode' => $schoolCode,
            'summary' => "Assinatura digital da Escala de Férias ({$schoolCode} / {$ano})",
            'after' => $sig
        ]);
        jsonResponse(['ok' => true, 'signature' => $sig]);
    }

    if ($path === '/holidays' && $method === 'GET') {
        $year = $_GET['year'] ?? null;
        jsonResponse(['ok' => true, 'holidays' => getNationalHolidays($year)]);
    }

    if ($path === '/holidays' && $method === 'POST') {
        $user = requireAuth();
        if (!in_array($user['role'], ['Administrador', 'Apoio Admin'])) {
            errorResponse('Apenas o Administrador pode atualizar os feriados nacionais.', 403);
        }
        $holidays = $body['holidays'] ?? [];
        if (!is_array($holidays)) errorResponse('Formato inválido de feriados.', 400);
        saveNationalHolidays($holidays);
        logAudit('holidays', 'UPDATE', $user, [
            'summary' => 'Atualização da lista de feriados nacionais (' . count($holidays) . ' registros)',
            'after' => ['count' => count($holidays)]
        ]);
        jsonResponse(['ok' => true, 'message' => 'Feriados salvos com sucesso!']);
    }

    if ($path === '/admin/audit' && $method === 'GET') {
        requireAdmin();
        $limit = max(1, min(500, (int)($_GET['limit'] ?? 50)));
        $offset = max(0, (int)($_GET['offset'] ?? 0));
        $filters = [
            'date_from' => $_GET['date_from'] ?? '',
            'date_to' => $_GET['date_to'] ?? '',
            'user_email' => $_GET['user_email'] ?? '',
            'module' => $_GET['module'] ?? '',
            'action' => $_GET['action'] ?? '',
            'school_code' => $_GET['school_code'] ?? '',
            'search' => $_GET['search'] ?? '',
        ];
        jsonResponse(queryAuditLogs($filters, $limit, $offset));
    }

    if (preg_match('#^/escala/([^/]+)/import$#', $path, $m) && $method === 'POST') {
        $schoolCode = urldecode($m[1]);
        $requireEscalaWriteAccess($schoolCode);
        importEscalaBackup($schoolCode, $body['config'] ?? [], $body['servidores'] ?? []);
        jsonResponse(['success' => true, 'message' => 'Escala importada com sucesso!']);
    }

    /* --------------------------------------------------------------------- */
    /* Rota desconhecida                                                     */
    /* --------------------------------------------------------------------- */
    errorResponse("Endpoint não encontrado: {$method} {$path}", 404);

} catch (Throwable $e) {
    $code = $e->getCode();
    if ($code < 400 || $code > 599) $code = 500;
    errorResponse($e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine(), $code);
}
