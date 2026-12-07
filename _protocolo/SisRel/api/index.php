<?php
/**
 * SisRel - API RESTful
 */

declare(strict_types=1);

date_default_timezone_set('America/Sao_Paulo');

require_once __DIR__ . '/../backend/Storage.php';
require_once __DIR__ . '/../backend/Auth.php';

use SisRel\Storage;
use SisRel\Auth;

// Headers Anti-Cache e CORS
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, proxy-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('Surrogate-Control: no-store');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, Cache-Control, Pragma, X-HTTP-Method-Override');

// Trata preflight CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Inicializa Storage
try {
    $storage = new Storage();
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Falha ao inicializar armazenamento: ' . $e->getMessage()]);
    exit;
}

// Helper de resposta JSON
function jsonResponse($data, int $statusCode = 200): void {
    http_response_code($statusCode);
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Lê o corpo da requisição JSON se houver
$rawInput = file_get_contents('php://input');
$body = [];
if (!empty($rawInput)) {
    $decoded = json_decode($rawInput, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        $body = $decoded;
    }
}

// Trata método e suporte a HTTP Method Override para servidores Hostinger / Apache / ModSecurity
$rawMethod = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$overrideMethod = $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? null;
if (!$overrideMethod && !empty($_POST['_method'])) {
    $overrideMethod = $_POST['_method'];
}
if (!$overrideMethod && !empty($body['_method'])) {
    $overrideMethod = $body['_method'];
}

$method = $rawMethod;
if ($rawMethod === 'POST' && $overrideMethod) {
    $method = strtoupper((string)$overrideMethod);
}

// Normaliza o caminho do recurso
$path = '';
if (!empty($_SERVER['PATH_INFO'])) {
    $path = trim($_SERVER['PATH_INFO'], '/');
} elseif (!empty($_SERVER['REDIRECT_PATH_INFO'])) {
    $path = trim($_SERVER['REDIRECT_PATH_INFO'], '/');
} else {
    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
    // Remove qualquer prefixo da aplicação até o segmento /api
    $path = preg_replace('#^.*?/api(/(index|reports|users|profiles|settings)\.php)?/?#i', '', $uri);
    $path = trim($path, '/');
}

// Fallback por Query String (?route=... ou ?path=...)
if ($path === '' || $path === 'index.php' || preg_match('/^(reports|users|profiles|settings)\.php$/i', $path)) {
    if (!empty($_GET['route'])) {
        $path = trim((string)$_GET['route'], '/');
    } elseif (!empty($_GET['path'])) {
        $path = trim((string)$_GET['path'], '/');
    }
}

// Remove query parameters residuais se houver
$path = preg_replace('/\?.*$/', '', $path);
$segments = $path !== '' ? explode('/', $path) : [];

// Suporte para quando Apache MultiViews direciona diretamente para reports.php, users.php, etc.
if (!empty($_SERVER['SISREL_RESOURCE_OVERRIDE'])) {
    $forcedResource = $_SERVER['SISREL_RESOURCE_OVERRIDE'];
    if (($segments[0] ?? '') !== $forcedResource) {
        array_unshift($segments, $forcedResource);
    }
}

// Inicia sessão para suporte a autenticação local se necessário
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

$resource = $segments[0] ?? '';
$id = $segments[1] ?? null;
$action = $segments[2] ?? null;

$maint = $storage->getSisapMaintenanceInfo();
if (!empty($maint['enabled']) && !Auth::isAdmin()) {
    header('X-SISAP-Maintenance: 1');
    jsonResponse([
        'error' => $maint['message'] !== '' ? $maint['message'] : 'Sistema em manutenção programada. Aguarde a conclusão dos trabalhos.',
        'maintenance' => true
    ], 503);
}

try {
    // ==========================================
    // ROTAS DE RELATÓRIOS (/api/reports)
    // ==========================================
    if ($resource === 'reports') {
        // Limpar todos - Apenas Administrador
        if ($id === 'wipe-all' && $method === 'POST') {
            if (!Auth::isAdmin()) {
                jsonResponse(['error' => 'Apenas o administrador pode limpar relatórios.'], 403);
            }
            $count = $storage->wipeAllReports();
            jsonResponse([
                'success' => true,
                'count' => $count,
                'message' => 'Todos os relatórios foram limpos do disco.'
            ]);
        }

        // Listar relatórios (índice)
        if ($id === null && $method === 'GET') {
            $data = $storage->getReportsIndex();
            $filtered = [];
            foreach (($data['reports'] ?? []) as $rep) {
                if (Auth::canAccessReport($rep, $storage)) {
                    $filtered[] = $rep;
                }
            }
            jsonResponse(['reports' => $filtered, 'updatedAt' => $data['updatedAt'] ?? date('c')]);
        }

        // Criar relatório - Apenas Administrador
        if ($id === null && $method === 'POST') {
            if (!Auth::isAdmin()) {
                jsonResponse(['error' => 'Apenas o administrador pode criar novos relatórios.'], 403);
            }

            if (empty($body['title'])) {
                jsonResponse(['error' => 'O título do relatório é obrigatório.'], 400);
            }

            $tableId = trim((string)($body['id'] ?? ''));
            $tableId = preg_replace('/\.json$/i', '', $tableId);
            if (empty($tableId) || preg_match('/^(rel|rep)-\d+$/i', $tableId)) {
                $tableId = $storage->generateTableId($body['tableName'] ?? ($body['title'] ?? ''));
            }

            $newReport = [
                'id' => $tableId,
                'tableName' => $body['tableName'] ?? ($body['title'] ?? $tableId),
                'title' => $body['title'],
                'description' => $body['description'] ?? '',
                'instructions' => $body['instructions'] ?? '',
                'deadline' => $body['deadline'] ?? '',
                'isEditable' => isset($body['isEditable']) ? (bool)$body['isEditable'] : true,
                'createdAt' => $body['createdAt'] ?? date('c'),
                'updatedAt' => date('c'),
                'fileName' => $body['fileName'] ?? 'Planilha_Importada.xlsx',
                'columns' => $body['columns'] ?? [],
                'rows' => $body['rows'] ?? [],
                'assignedUserEmails' => $body['assignedUserEmails'] ?? [],
                'assignedUserNames' => $body['assignedUserNames'] ?? [],
                'allowedViewers' => $body['allowedViewers'] ?? [],
                'createdBy' => $body['createdBy'] ?? '',
            ];

            if (!empty($body['enableTaxadorDivision']) && !empty($body['selectedTaxadores'])) {
                $storage->applyTaxadorDivision($newReport, (array)$body['selectedTaxadores'], true);
            }

            $saved = $storage->saveReport($newReport);
            jsonResponse($saved, 201);
        }

        // Alternar trava de edição (/api/reports/:id/lock) - Apenas Administrador
        if ($id !== null && $action === 'lock' && in_array($method, ['POST', 'PATCH', 'PUT'])) {
            if (!Auth::isAdmin()) {
                jsonResponse(['error' => 'Apenas o administrador pode bloquear ou desbloquear relatórios.'], 403);
            }
            $isEditable = !empty($body['isEditable']);
            $updated = $storage->toggleReportLock($id, $isEditable);
            if (!$updated) {
                jsonResponse(['error' => 'Relatório não encontrado.'], 404);
            }
            jsonResponse($updated);
        }

        // Atribuir usuários (/api/reports/:id/assignments) - Apenas o administrador pode editar atribuições
        if ($id !== null && $action === 'assignments' && in_array($method, ['POST', 'PUT', 'PATCH'])) {
            if (!Auth::isAdmin()) {
                jsonResponse(['error' => 'Apenas o administrador pode editar a relação de atribuição de taxadores.'], 403);
            }
            $emails = $body['assignedUserEmails'] ?? [];
            $names = $body['assignedUserNames'] ?? [];
            $updated = $storage->updateReportAssignments($id, (array)$emails, (array)$names);
            if (!$updated) {
                jsonResponse(['error' => 'Relatório não encontrado.'], 404);
            }
            jsonResponse($updated);
        }

        // Atualizar células de uma única linha (/api/reports/:id/row) - Salvamento individual concorrente
        if ($id !== null && $action === 'row' && in_array($method, ['POST', 'PUT', 'PATCH'])) {
            if (Auth::hasPermission('readOnlyReports', $storage)) {
                jsonResponse(['error' => 'Acesso em modo somente leitura. Alterações não permitidas.'], 403);
            }
            $existing = $storage->getReportById($id);
            if (!$existing) {
                jsonResponse(['error' => 'Relatório não encontrado.'], 404);
            }
            if (!Auth::canAccessReport($existing, $storage)) {
                jsonResponse(['error' => 'Você não tem permissão para acessar este relatório.'], 403);
            }
            $reportEditable = !isset($existing['isEditable']) || !empty($existing['isEditable']);
            if (!$reportEditable && !Auth::isAdmin()) {
                jsonResponse(['error' => 'Este relatório está bloqueado para edição.'], 403);
            }

            $rowId = trim((string)($body['rowId'] ?? ''));
            $inputCells = $body['cells'] ?? [];
            if ($rowId === '' || !is_array($inputCells)) {
                jsonResponse(['error' => 'Dados do registro inválidos.'], 400);
            }

            $targetRow = null;
            foreach (($existing['rows'] ?? []) as $exR) {
                if ((string)($exR['id'] ?? '') === $rowId) {
                    $targetRow = $exR;
                    break;
                }
            }
            if (!$targetRow) {
                jsonResponse(['error' => 'Registro não encontrado na planilha.'], 404);
            }
            if (!empty($targetRow['locked'])) {
                jsonResponse(['error' => 'Este registro está bloqueado para edição.'], 403);
            }

            $lockedCols = [];
            $analiseColIds = [];
            foreach (($existing['columns'] ?? []) as $c) {
                $cid = trim((string)($c['id'] ?? ''));
                $lbl = trim((string)($c['label'] ?? ''));
                if (!empty($c['locked'])) {
                    $lockedCols[$cid] = true;
                }
                if (preg_match('/an[aá]lise(\s+do\s+taxador)?/i', $lbl) || preg_match('/an[aá]lise/i', $cid)) {
                    $analiseColIds[$cid] = true;
                }
            }

            $safeUpdates = [];
            if (Auth::isAdmin()) {
                foreach ($inputCells as $colId => $val) {
                    if (empty($lockedCols[(string)$colId])) {
                        $safeUpdates[(string)$colId] = $val;
                    }
                }
            } else {
                $user = Auth::user();
                $userRole = strtolower(trim((string)($user['role'] ?? ($user['profileId'] ?? ''))));
                if (in_array($userRole, ['taxador', 'taxadores'], true)) {
                    $taxadorColId = null;
                    foreach (($existing['columns'] ?? []) as $c) {
                        $cLabel = $c['label'] ?? '';
                        $cId = $c['id'] ?? '';
                        if ($cId === 'taxador_responsavel' || preg_match('/taxador/i', $cLabel) || preg_match('/respons[aá]vel/i', $cLabel)) {
                            $taxadorColId = $cId;
                            break;
                        }
                    }
                    $userName = strtolower(trim((string)($user['name'] ?? '')));
                    $userEmail = strtolower(trim((string)($user['email'] ?? '')));
                    $userMasp = strtolower(trim((string)($user['masp'] ?? '')));
                    $currentTaxVal = $taxadorColId ? strtolower(trim((string)($targetRow['cells'][$taxadorColId] ?? ''))) : '';
                    $isMyRow = ($currentTaxVal !== '' && (
                        $currentTaxVal === $userName ||
                        ($userName !== '' && (str_contains($userName, $currentTaxVal) || str_contains($currentTaxVal, $userName))) ||
                        $currentTaxVal === $userEmail ||
                        ($userMasp !== '' && str_contains($currentTaxVal, $userMasp))
                    ));
                    if (!$isMyRow) {
                        jsonResponse(['error' => 'Você só pode editar registros atribuídos ao seu nome.'], 403);
                    }
                    foreach ($inputCells as $colId => $val) {
                        $cid = (string)$colId;
                        if (!empty($analiseColIds[$cid]) && empty($lockedCols[$cid])) {
                            $safeUpdates[$cid] = $val;
                        }
                    }
                } else {
                    foreach ($inputCells as $colId => $val) {
                        if (empty($lockedCols[(string)$colId])) {
                            $safeUpdates[(string)$colId] = $val;
                        }
                    }
                }
            }

            if (empty($safeUpdates)) {
                jsonResponse(['error' => 'Nenhuma coluna editável informada para este registro.'], 403);
            }

            $result = $storage->updateReportRowCells($id, $rowId, $safeUpdates);
            if (!$result) {
                jsonResponse(['error' => 'Falha ao salvar registro.'], 500);
            }
            jsonResponse(['ok' => true, 'row' => $result]);
        }

        // Obter relatório individual
        if ($id !== null && $action === null && $method === 'GET') {
            $report = $storage->getReportById($id);
            if (!$report) {
                jsonResponse(['error' => 'Relatório não encontrado.'], 404);
            }
            if (!Auth::canAccessReport($report, $storage)) {
                jsonResponse(['error' => 'Você não tem permissão para visualizar este relatório.'], 403);
            }
            jsonResponse($report);
        }

        // Atualizar relatório completo
        if ($id !== null && $action === null && in_array($method, ['PUT', 'POST'])) {
            if (Auth::hasPermission('readOnlyReports', $storage)) {
                jsonResponse(['error' => 'Acesso em modo somente leitura. Alterações não permitidas.'], 403);
            }
            $existing = $storage->getReportById($id);
            if (!$existing) {
                jsonResponse(['error' => 'Relatório não encontrado.'], 404);
            }

            if (!Auth::isAdmin()) {
                $user = Auth::user();
                $userRole = strtolower($user['role'] ?? ($user['profileId'] ?? ''));

                // Preserva metadados, colunas e larguras (apenas Administrador pode editar largura e relação de colunas)
                $body['title'] = $existing['title'];
                $body['tableName'] = $existing['tableName'] ?? ($existing['id'] ?? $id);
                $body['description'] = $existing['description'] ?? '';
                $body['instructions'] = $existing['instructions'] ?? '';
                $body['deadline'] = $existing['deadline'] ?? '';
                $body['isEditable'] = $existing['isEditable'] ?? true;
                $body['assignedUserEmails'] = $existing['assignedUserEmails'] ?? [];
                $body['assignedUserNames'] = $existing['assignedUserNames'] ?? [];
                $body['allowedViewers'] = $existing['allowedViewers'] ?? [];
                $body['columns'] = $existing['columns'] ?? [];
                $body['ctrlWidths'] = $existing['ctrlWidths'] ?? [];
                $body['taxadorDivisionEnabled'] = $existing['taxadorDivisionEnabled'] ?? 0;
                $body['selectedTaxadores'] = $existing['selectedTaxadores'] ?? [];

                // Se o perfil for Taxador:
                // Só pode editar nas linhas atribuídas ao seu usuário E somente nas colunas marcadas como "Análise" ou "Análise do taxador"
                if ($userRole === 'taxador') {
                    // Localiza coluna de taxador responsável
                    $taxadorColId = null;
                    foreach ($existing['columns'] as $c) {
                        $cLabel = $c['label'] ?? '';
                        $cId = $c['id'] ?? '';
                        if ($cId === 'taxador_responsavel' || preg_match('/taxador/i', $cLabel) || preg_match('/respons[aá]vel/i', $cLabel)) {
                            $taxadorColId = $cId;
                            break;
                        }
                    }

                    // Localiza colunas de Análise ("Análise" ou "Análise do taxador")
                    $analiseColIds = [];
                    foreach ($existing['columns'] as $c) {
                        $lbl = trim($c['label'] ?? '');
                        $cid = trim($c['id'] ?? '');
                        if (preg_match('/an[aá]lise(\s+do\s+taxador)?/i', $lbl) || preg_match('/an[aá]lise/i', $cid)) {
                            $analiseColIds[$cid] = true;
                        }
                    }

                    $userName = strtolower(trim($user['name'] ?? ''));
                    $userEmail = strtolower(trim($user['email'] ?? ''));
                    $userMasp = trim($user['masp'] ?? '');

                    // Mapeia linhas submetidas pelo cliente por ID
                    $inputRowsById = [];
                    foreach (($body['rows'] ?? []) as $inR) {
                        $rId = (string)($inR['id'] ?? '');
                        if ($rId !== '') {
                            $inputRowsById[$rId] = $inR;
                        }
                    }

                    // Processa apenas as linhas existentes na planilha oficial
                    $filteredRows = [];
                    foreach (($existing['rows'] ?? []) as $exR) {
                        $rId = (string)($exR['id'] ?? '');
                        $inR = $inputRowsById[$rId] ?? null;

                        if (!$inR) {
                            $filteredRows[] = $exR;
                            continue;
                        }

                        // Verifica se esta linha foi atribuída ao taxador logado
                        $currentTaxVal = $taxadorColId ? strtolower(trim((string)($exR['cells'][$taxadorColId] ?? ''))) : '';
                        $isMyRow = ($currentTaxVal !== '' && (
                            $currentTaxVal === $userName ||
                            ($userName !== '' && (str_contains($userName, $currentTaxVal) || str_contains($currentTaxVal, $userName))) ||
                            $currentTaxVal === $userEmail ||
                            ($userMasp !== '' && strpos($currentTaxVal, strtolower($userMasp)) !== false)
                        ));

                        $safeCells = $exR['cells'] ?? [];
                        $reportEditable = !isset($existing['isEditable']) || !empty($existing['isEditable']);
                        $rowLocked = !empty($exR['locked']);
                        if ($isMyRow && $reportEditable && !$rowLocked) {
                            // Só permite alterar colunas que correspondam a "Análise" ou "Análise do taxador" e não estejam travadas
                            $lockedCols = [];
                            foreach (($existing['columns'] ?? []) as $colDef) {
                                if (!empty($colDef['locked'])) {
                                    $lockedCols[(string)($colDef['id'] ?? '')] = true;
                                }
                            }
                            foreach ($analiseColIds as $aColId => $_) {
                                if (empty($lockedCols[$aColId]) && isset($inR['cells'][$aColId])) {
                                    $safeCells[$aColId] = $inR['cells'][$aColId];
                                }
                            }
                        }

                        $safeRow = $exR;
                        $safeRow['cells'] = $safeCells;
                        // Impede que o taxador altere travas, visibilidade ou taxador_responsavel da linha
                        $filteredRows[] = $safeRow;
                    }

                    $body['rows'] = $filteredRows;
                }
            }
            $body['id'] = $id;
            $saved = $storage->saveReport($body);
            jsonResponse($saved);
        }

        // Upload de arquivo para uma célula (/api/reports/:id/upload)
        if ($id !== null && $action === 'upload' && $method === 'POST') {
            if (Auth::hasPermission('readOnlyReports', $storage)) {
                jsonResponse(['error' => 'Acesso em modo somente leitura. Envio de arquivos não permitido.'], 403);
            }
            $rowId = trim($_POST['rowId'] ?? ($body['rowId'] ?? ''));
            $colId = trim($_POST['colId'] ?? ($body['colId'] ?? ''));
            if (empty($rowId) || empty($colId)) {
                jsonResponse(['error' => 'Identificador de linha (rowId) e coluna (colId) são obrigatórios.'], 400);
            }
            if (!Auth::isAdmin()) {
                $rep = $storage->getReportById($id);
                $user = Auth::user();
                $userRole = strtolower(trim((string)($user['role'] ?? ($user['profileId'] ?? ''))));
                if (!$rep || !Auth::canAccessReport($rep, $storage)) {
                    jsonResponse(['error' => 'Sem permissão para alterar este relatório.'], 403);
                }
                if (in_array($userRole, ['taxador', 'taxadores'], true)) {
                    $isAnalise = false;
                    $taxColId = null;
                    foreach (($rep['columns'] ?? []) as $c) {
                        $cid = trim((string)($c['id'] ?? ''));
                        $lbl = trim((string)($c['label'] ?? ''));
                        if ($cid === $colId && (preg_match('/an[aá]lise(\s+do\s+taxador)?/i', $lbl) || preg_match('/an[aá]lise/i', $cid))) {
                            $isAnalise = true;
                        }
                        if ($taxColId === null && ($cid === 'taxador_responsavel' || preg_match('/taxador/i', $lbl) || preg_match('/respons[aá]vel/i', $lbl))) {
                            $taxColId = $cid;
                        }
                    }
                    $isMyRow = false;
                    $uName = strtolower(trim((string)($user['name'] ?? '')));
                    $uEmail = strtolower(trim((string)($user['email'] ?? '')));
                    $uMasp = strtolower(trim((string)($user['masp'] ?? '')));
                    foreach (($rep['rows'] ?? []) as $r) {
                        if ((string)($r['id'] ?? '') === $rowId) {
                            $val = $taxColId ? strtolower(trim((string)($r['cells'][$taxColId] ?? ''))) : '';
                            if ($val !== '' && (($uName !== '' && (str_contains($uName, $val) || str_contains($val, $uName))) || ($uEmail !== '' && str_contains($val, $uEmail)) || ($uMasp !== '' && str_contains($val, $uMasp)))) {
                                $isMyRow = true;
                            }
                            break;
                        }
                    }
                    if (!$isAnalise || !$isMyRow) {
                        jsonResponse(['error' => 'Taxador só pode anexar arquivos na coluna de Análise dos registros associados ao seu nome.'], 403);
                    }
                }
            }
            if (empty($_FILES['file'])) {
                jsonResponse(['error' => 'Nenhum arquivo enviado via upload.'], 400);
            }
            $sessUser = Auth::user();
            $attachment = $storage->saveUploadedFile($id, $rowId, $colId, $_FILES['file'], $sessUser);
            jsonResponse([
                'success' => true,
                'message' => 'Arquivo anexado com sucesso!',
                'attachment' => $attachment,
            ]);
        }

        // Excluir relatório fisicamente do disco - Apenas Administrador
        if ($id !== null && $action === null && $method === 'DELETE') {
            if (!Auth::isAdmin()) {
                jsonResponse(['error' => 'Apenas o administrador pode excluir relatórios.'], 403);
            }
            $storage->deleteReport($id);
            jsonResponse([
                'success' => true,
                'message' => 'Relatório e arquivos correspondentes excluídos com sucesso.',
                'id' => $id,
            ]);
        }
    }

    // ==========================================
    // ROTAS DE PERFIS (/api/profiles e /api/perfis)
    // ==========================================
    if ($resource === 'profiles' || $resource === 'perfis') {
        if ($id === null && $method === 'GET') {
            jsonResponse($storage->getProfiles());
        }

        if (!Auth::isAdmin()) {
            jsonResponse(['error' => 'Apenas o administrador pode gerenciar perfis de acesso.'], 403);
        }

        if ($id === null && $method === 'POST') {
            if (isset($body['profiles']) && is_array($body['profiles'])) {
                $storage->saveProfiles($body);
                jsonResponse(['success' => true, 'message' => 'Perfis sincronizados com sucesso.']);
            }
            $created = $storage->createProfile($body);
            jsonResponse($created, 201);
        }

        if ($id !== null && in_array($method, ['PUT', 'POST'])) {
            $updated = $storage->updateProfile($id, $body);
            if (!$updated) {
                jsonResponse(['error' => 'Perfil não encontrado.'], 404);
            }
            jsonResponse($updated);
        }

        if ($id !== null && $method === 'DELETE') {
            try {
                $success = $storage->deleteProfile($id);
                if (!$success) {
                    jsonResponse(['error' => 'Perfil não encontrado para exclusão.'], 404);
                }
                jsonResponse(['success' => true, 'message' => 'Perfil removido com sucesso.']);
            } catch (\Throwable $e) {
                jsonResponse(['error' => $e->getMessage()], 400);
            }
        }
    }

    // ==========================================
    // ROTAS DE USUÁRIOS (/api/users)
    // ==========================================
    if ($resource === 'users') {
        if ($id === null && $method === 'GET') {
            jsonResponse($storage->getUsers());
        }

        if (!Auth::isAdmin()) {
            jsonResponse(['error' => 'Apenas o administrador pode gerenciar usuários.'], 403);
        }

        if ($id === null && $method === 'POST') {
            if (isset($body['users']) && is_array($body['users'])) {
                $storage->saveUsers($body);
                jsonResponse(['success' => true, 'message' => 'Usuários sincronizados com sucesso.']);
            }
            $created = $storage->createUser($body);
            jsonResponse($created, 201);
        }

        if ($id !== null && in_array($method, ['PUT', 'POST'])) {
            $updated = $storage->updateUser($id, $body);
            if (!$updated) {
                jsonResponse(['error' => 'Usuário não encontrado.'], 404);
            }
            jsonResponse($updated);
        }

        if ($id !== null && $method === 'DELETE') {
            $success = $storage->deleteUser($id);
            if (!$success) {
                jsonResponse(['error' => 'Não é possível excluir o Administrador Geral ou o último usuário do sistema.'], 400);
            }
            jsonResponse(['success' => true, 'message' => 'Usuário removido com sucesso.']);
        }
    }

    // ==========================================
    // PARÂMETROS / SETTINGS (/api/settings)
    // ==========================================
    if ($resource === 'settings') {
        if ($method === 'GET') {
            jsonResponse($storage->getSettings());
        }
        if ($method === 'POST' || $method === 'PUT') {
            if (!Auth::isAdmin()) {
                jsonResponse(['error' => 'Apenas o administrador pode alterar configurações do SisRel.'], 403);
            }
            $storage->saveSettings($body);
            jsonResponse(['success' => true, 'settings' => $storage->getSettings()]);
        }
    }

    // ==========================================
    // AUTENTICAÇÃO POR EMAIL E SENHA (/api/auth)
    // ==========================================
    if ($resource === 'auth') {
        $sub = $id;

        // Obter sessão atual
        if ($sub === 'session' && $method === 'GET') {
            $sessUser = $_SESSION['sisrel_user'] ?? null;
            jsonResponse([
                'authenticated' => !empty($sessUser),
                'user' => $sessUser
            ]);
        }

        // Login com e-mail e senha
        if ($sub === 'login' && $method === 'POST') {
            $email = trim($body['email'] ?? '');
            $password = trim($body['password'] ?? '');

            if (empty($email) || empty($password)) {
                jsonResponse(['error' => 'Informe o e-mail e a senha de acesso.'], 400);
            }

            try {
                $user = $storage->authenticate($email, $password);
                if (!$user) {
                    jsonResponse(['error' => 'E-mail ou senha incorretos. A senha padrão inicial é 123456.'], 401);
                }

                $_SESSION['sisrel_user'] = $user;
                jsonResponse([
                    'success' => true,
                    'user' => $user,
                    'mustChangePassword' => !empty($user['mustChangePassword'])
                ]);
            } catch (\Exception $e) {
                jsonResponse(['error' => $e->getMessage()], 403);
            }
        }

        // Alteração de senha (obrigatória no 1º acesso ou sob demanda)
        if ($sub === 'change-password' && $method === 'POST') {
            $userId = trim($body['userId'] ?? '');
            $currentPassword = trim($body['currentPassword'] ?? '');
            $newPassword = trim($body['newPassword'] ?? '');

            // Se não informou userId, tenta pegar da sessão
            if (empty($userId) && !empty($_SESSION['sisrel_user']['id'])) {
                $userId = $_SESSION['sisrel_user']['id'];
            }

            if (empty($userId) || empty($currentPassword) || empty($newPassword)) {
                jsonResponse(['error' => 'Preencha todos os campos obrigatórios (senha atual e nova senha).'], 400);
            }

            try {
                $updatedUser = $storage->changePassword($userId, $currentPassword, $newPassword);
                $_SESSION['sisrel_user'] = $updatedUser;
                jsonResponse([
                    'success' => true,
                    'message' => 'Senha alterada com sucesso!',
                    'user' => $updatedUser
                ]);
            } catch (\Exception $e) {
                jsonResponse(['error' => $e->getMessage()], 400);
            }
        }

        // Logout
        if ($sub === 'logout' && $method === 'POST') {
            unset($_SESSION['sisrel_user']);
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_destroy();
            }
            jsonResponse(['success' => true, 'message' => 'Desconectado com sucesso.']);
        }
    }

    // ==========================================
    // ANEXOS E ARQUIVOS (/api/attachments)
    // ==========================================
    if ($resource === 'attachments') {
        $attachmentId = (int)$id;
        if ($attachmentId <= 0) {
            jsonResponse(['error' => 'ID de anexo inválido.'], 400);
        }

        // Download ou visualização de anexo
        if ($method === 'GET') {
            $att = $storage->getAttachment($attachmentId);
            if (!$att || empty($att['existsOnDisk'])) {
                jsonResponse(['error' => 'Arquivo anexado não foi encontrado no disco.'], 404);
            }

            $download = isset($_GET['download']) && $_GET['download'] === '1';
            $disposition = $download ? 'attachment' : 'inline';

            header_remove('Content-Type');
            header('Content-Type: ' . $att['mimeType']);
            header('Content-Length: ' . (string)$att['fileSize']);
            header('Content-Disposition: ' . $disposition . '; filename="' . rawurlencode($att['originalName']) . '"');
            header('Cache-Control: private, max-age=86400');
            readfile($att['fullPath']);
            exit;
        }

        // Excluir anexo
        if ($method === 'DELETE') {
            $storage->deleteAttachment($attachmentId);
            jsonResponse(['success' => true, 'message' => 'Anexo excluído com sucesso.']);
        }
    }

    // ==========================================
    // HEALTH CHECK (/api/health ou /api/ping)
    // ==========================================
    if ($resource === 'health' || $resource === 'ping' || $resource === '') {
        $dataDir = dirname(__DIR__) . '/data';
        $dbFile = $dataDir . '/sisrel.db';
        $uploadsDir = $dataDir . '/uploads';

        $isDataWritable = is_dir($dataDir) && is_writable($dataDir);
        $isDbWritable = file_exists($dbFile) ? is_writable($dbFile) : $isDataWritable;
        $isUploadsWritable = is_dir($uploadsDir) && is_writable($uploadsDir);

        $permissionOk = $isDataWritable && $isDbWritable && $isUploadsWritable;

        jsonResponse([
            'status' => $permissionOk ? 'ok' : 'warning_permissions',
            'app' => 'SisRel PHP Backend',
            'time' => date('c'),
            'php_version' => PHP_VERSION,
            'storage' => 'sqlite',
            'method_detected' => $method,
            'permissions' => [
                'data_dir_writable' => $isDataWritable,
                'db_file_writable' => $isDbWritable,
                'uploads_dir_writable' => $isUploadsWritable,
            ],
            'instructions' => $permissionOk ? 'Todas as permissões do SQLite e Anexos estão corretas.' : 'Atenção: A pasta data/ ou o banco de dados não possuem permissão de escrita. No Gerenciador de Arquivos da Hostinger, altere a permissão da pasta data/ para 775 ou 777 e do arquivo sisrel.db para 664 ou 666.',
            'endpoints' => [
                '/api/reports',
                '/api/users',
                '/api/profiles',
                '/api/settings',
                '/api/auth/session',
                '/api/attachments'
            ]
        ]);
    }

    // Rota não encontrada
    jsonResponse([
        'error' => "Rota desconhecida: {$method} /api/{$path}",
        'resource' => $resource,
        'path' => $path
    ], 404);

} catch (\Throwable $e) {
    jsonResponse([
        'error' => 'Erro interno do servidor PHP: ' . $e->getMessage(),
        'file' => basename($e->getFile()),
        'line' => $e->getLine()
    ], 500);
}
