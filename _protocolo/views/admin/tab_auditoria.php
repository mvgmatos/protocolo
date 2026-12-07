<?php
/**
 * Tab 10: Auditoria do Sistema (Exclusivo para Administradores)
 * Consulta ao banco separado data/audit.sqlite
 */
if (!isset($currentUser) || ($currentUser['role'] ?? '') !== 'Administrador') {
    echo '<div class="p-8 text-center text-red-600 font-bold bg-white rounded-2xl border border-red-200">Acesso restrito a administradores.</div>';
    return;
}

require_once __DIR__ . '/../../lib/audit.php';

$page = max(1, (int)($_GET['audit_page'] ?? 1));
$perPage = 50;
$offset = ($page - 1) * $perPage;

$filters = [
    'date_from'   => trim((string)($_GET['audit_from'] ?? '')),
    'date_to'     => trim((string)($_GET['audit_to'] ?? '')),
    'module'      => trim((string)($_GET['audit_module'] ?? '')),
    'action'      => trim((string)($_GET['audit_action'] ?? '')),
    'user_email'  => trim((string)($_GET['audit_user'] ?? '')),
    'school_code' => trim((string)($_GET['audit_school'] ?? '')),
    'search'      => trim((string)($_GET['audit_search'] ?? '')),
];

$auditResult = queryAuditLogs($filters, $perPage, $offset);
$auditRows = $auditResult['rows'] ?? [];
$auditTotal = (int)($auditResult['total'] ?? 0);
$totalPages = max(1, (int)ceil($auditTotal / $perPage));

$distinctModules = getAuditDistinctValues('module');
$distinctActions = getAuditDistinctValues('action');

$schoolMap = [];
foreach ($schools as $s) {
    $c = strval($s['code'] ?? '');
    if ($c !== '') {
        $schoolMap[$c] = $s['name'] ?? $c;
    }
}

function getAuditActionBadgeClass(string $action): string {
    return match(strtoupper($action)) {
        'CREATE'          => 'bg-emerald-100 text-emerald-900 border-emerald-300',
        'UPDATE'          => 'bg-blue-100 text-blue-900 border-blue-300',
        'DELETE', 'PURGE' => 'bg-red-100 text-red-900 border-red-300',
        'ANALYZE'         => 'bg-amber-100 text-amber-900 border-amber-300',
        'SIGN'            => 'bg-indigo-100 text-indigo-900 border-indigo-300',
        'ARCHIVE'         => 'bg-purple-100 text-purple-900 border-purple-300',
        'LOGIN', 'LOGOUT' => 'bg-gray-100 text-gray-800 border-gray-300',
        'PASSWORD_CHANGE', 'PASSWORD_RESET' => 'bg-orange-100 text-orange-900 border-orange-300',
        default           => 'bg-gray-100 text-gray-800 border-gray-300',
    };
}
?>

<div class="space-y-6 font-sans">
  <!-- Cabeçalho e Filtros -->
  <div class="bg-white p-6 rounded-2xl border border-gray-150 shadow-xs space-y-5">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
      <div>
        <h3 class="text-lg font-bold text-gray-900 flex items-center gap-2">
          <span class="text-indigo-600"><?= icon('history', 20) ?></span>
          <span>Auditoria e Rastreamento de Alterações</span>
        </h3>
        <p class="text-xs text-gray-500 font-medium mt-0.5">
          Registro isolado em <code class="bg-gray-100 px-1.5 py-0.5 rounded text-[11px] font-mono text-gray-700">data/audit.sqlite</code> com todas as ações e alterações realizadas pelos usuários.
        </p>
      </div>
      <div class="flex items-center gap-2">
        <span class="px-3 py-1.5 bg-indigo-50 text-indigo-800 border border-indigo-200 rounded-xl text-xs font-bold">
          Total encontrado: <?= number_format($auditTotal, 0, ',', '.') ?> registro(s)
        </span>
        <button
          type="button"
          onclick="window.location.reload()"
          class="px-3.5 py-2 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 rounded-xl font-bold text-xs shadow-2xs transition flex items-center gap-1.5 cursor-pointer"
        >
          <?= icon('refresh-cw', 14) ?>
          <span>Atualizar</span>
        </button>
      </div>
    </div>

    <!-- Formulário de Filtros -->
    <form method="GET" action="index.php" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7 gap-3 items-end">
      <input type="hidden" name="view" value="admin" />
      <input type="hidden" name="tab" value="auditoria" />

      <div>
        <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">Data Início</label>
        <input type="date" name="audit_from" value="<?= htmlspecialchars($filters['date_from']) ?>" class="w-full p-2 border border-gray-200 rounded-xl text-xs bg-white" />
      </div>

      <div>
        <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">Data Fim</label>
        <input type="date" name="audit_to" value="<?= htmlspecialchars($filters['date_to']) ?>" class="w-full p-2 border border-gray-200 rounded-xl text-xs bg-white" />
      </div>

      <div>
        <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">Módulo</label>
        <select name="audit_module" class="w-full p-2 border border-gray-200 rounded-xl text-xs font-bold bg-white">
          <option value="">Todos</option>
          <?php foreach ($distinctModules as $mod): ?>
            <option value="<?= htmlspecialchars($mod) ?>" <?= $filters['module'] === $mod ? 'selected' : '' ?>>
              <?= htmlspecialchars($mod) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">Ação</label>
        <select name="audit_action" class="w-full p-2 border border-gray-200 rounded-xl text-xs font-bold bg-white">
          <option value="">Todas</option>
          <?php foreach ($distinctActions as $act): ?>
            <option value="<?= htmlspecialchars($act) ?>" <?= $filters['action'] === $act ? 'selected' : '' ?>>
              <?= htmlspecialchars($act) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">Cód. Escola</label>
        <input type="text" name="audit_school" placeholder="Ex: 205532" value="<?= htmlspecialchars($filters['school_code']) ?>" class="w-full p-2 border border-gray-200 rounded-xl text-xs bg-white" />
      </div>

      <div>
        <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">Pesquisar (Usuário, ID, Texto)</label>
        <input type="text" name="audit_search" placeholder="Nome, e-mail, resumo..." value="<?= htmlspecialchars($filters['search']) ?>" class="w-full p-2 border border-gray-200 rounded-xl text-xs bg-white" />
      </div>

      <div class="flex items-center gap-2">
        <button type="submit" class="flex-1 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl font-bold text-xs shadow-xs transition cursor-pointer">
          Filtrar
        </button>
        <a href="index.php?view=admin&tab=auditoria" class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl font-bold text-xs transition">
          Limpar
        </a>
      </div>
    </form>
  </div>

  <!-- Tabela de Registros de Auditoria -->
  <div class="bg-white rounded-2xl border border-gray-150 shadow-xs overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse text-xs">
        <thead>
          <tr class="bg-gray-50 border-b border-gray-200 text-[10px] font-black uppercase text-gray-500 tracking-wider">
            <th class="py-3 px-4 whitespace-nowrap">Data / Hora</th>
            <th class="py-3 px-3">Usuário / Perfil</th>
            <th class="py-3 px-3">Módulo</th>
            <th class="py-3 px-3 text-center">Ação</th>
            <th class="py-3 px-3">Escola</th>
            <th class="py-3 px-4">Resumo da Alteração</th>
            <th class="py-3 px-3 text-center">IP</th>
            <th class="py-3 px-4 text-right">Detalhes</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php if (!empty($auditRows)): ?>
            <?php foreach ($auditRows as $row):
              $badgeClass = getAuditActionBadgeClass((string)($row['action'] ?? ''));
              $sCode = trim((string)($row['school_code'] ?? ''));
              $sName = $sCode !== '' ? ($schoolMap[$sCode] ?? $sCode) : '—';
              $hasPayload = !empty($row['before_data']) || !empty($row['after_data']);
            ?>
            <tr class="hover:bg-blue-50/25 transition-colors">
              <td class="py-2.5 px-4 font-mono text-[11px] text-gray-700 whitespace-nowrap">
                <?= htmlspecialchars($row['created_at'] ?? '') ?>
              </td>
              <td class="py-2.5 px-3">
                <div class="font-bold text-gray-900 leading-tight"><?= htmlspecialchars($row['user_name'] ?: ($row['user_email'] ?: 'Sistema')) ?></div>
                <div class="text-[10px] text-gray-500 font-medium">
                  <?= htmlspecialchars($row['user_email'] ?? '') ?>
                  <?php if (!empty($row['user_role'])): ?>
                    &bull; <span class="font-bold text-indigo-700"><?= htmlspecialchars($row['user_role']) ?></span>
                  <?php endif; ?>
                </div>
              </td>
              <td class="py-2.5 px-3 font-mono font-bold text-gray-700">
                <?= htmlspecialchars($row['module'] ?? '') ?>
              </td>
              <td class="py-2.5 px-3 text-center">
                <span class="inline-block px-2 py-0.5 rounded text-[10px] font-black uppercase border <?= $badgeClass ?>">
                  <?= htmlspecialchars($row['action'] ?? '') ?>
                </span>
              </td>
              <td class="py-2.5 px-3 max-w-[180px] truncate" title="<?= htmlspecialchars($sCode ? "{$sCode} - {$sName}" : '—') ?>">
                <?php if ($sCode): ?>
                  <span class="font-mono font-bold text-gray-700"><?= htmlspecialchars($sCode) ?></span>
                  <span class="text-[10px] text-gray-500 block truncate"><?= htmlspecialchars($sName) ?></span>
                <?php else: ?>
                  <span class="text-gray-400">—</span>
                <?php endif; ?>
              </td>
              <td class="py-2.5 px-4 text-gray-800 font-medium max-w-[360px]">
                <div class="line-clamp-2"><?= htmlspecialchars($row['summary'] ?? '') ?></div>
                <?php if (!empty($row['entity_id'])): ?>
                  <span class="text-[10px] font-mono text-gray-400">ID: <?= htmlspecialchars($row['entity_id']) ?></span>
                <?php endif; ?>
              </td>
              <td class="py-2.5 px-3 text-center font-mono text-[10px] text-gray-500 whitespace-nowrap">
                <?= htmlspecialchars($row['ip_address'] ?: '—') ?>
              </td>
              <td class="py-2.5 px-4 text-right whitespace-nowrap">
                <?php if ($hasPayload): ?>
                  <button
                    type="button"
                    onclick='openAuditDetailModal(<?= json_encode($row, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>)'
                    class="px-2.5 py-1 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 rounded-lg text-[11px] font-bold transition cursor-pointer"
                  >
                    Ver Antes / Depois
                  </button>
                <?php else: ?>
                  <span class="text-[10px] text-gray-400 italic">Sem dados</span>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="8" class="py-12 text-center text-gray-400 italic">
                Nenhum registro de auditoria encontrado para os filtros informados.
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- Paginação -->
    <?php if ($totalPages > 1): ?>
    <div class="p-4 bg-gray-50 border-t border-gray-200 flex items-center justify-between text-xs">
      <span class="text-gray-600 font-medium">
        Página <strong><?= $page ?></strong> de <strong><?= $totalPages ?></strong>
      </span>
      <div class="flex items-center gap-2">
        <?php
          $baseQuery = array_filter([
              'view' => 'admin',
              'tab' => 'auditoria',
              'audit_from' => $filters['date_from'],
              'audit_to' => $filters['date_to'],
              'audit_module' => $filters['module'],
              'audit_action' => $filters['action'],
              'audit_school' => $filters['school_code'],
              'audit_search' => $filters['search'],
          ], fn($v) => $v !== '');
        ?>
        <?php if ($page > 1): ?>
          <a href="index.php?<?= http_build_query(array_merge($baseQuery, ['audit_page' => $page - 1])) ?>" class="px-3 py-1.5 bg-white border border-gray-300 rounded-lg font-bold text-gray-700 hover:bg-gray-100">
            Anterior
          </a>
        <?php endif; ?>
        <?php if ($page < $totalPages): ?>
          <a href="index.php?<?= http_build_query(array_merge($baseQuery, ['audit_page' => $page + 1])) ?>" class="px-3 py-1.5 bg-white border border-gray-300 rounded-lg font-bold text-gray-700 hover:bg-gray-100">
            Próxima
          </a>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- Modal de Detalhes (Antes / Depois) -->
<div id="modalAuditDetail" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs">
  <div class="bg-white rounded-3xl max-w-4xl w-full max-h-[90vh] shadow-2xl border border-gray-200 flex flex-col overflow-hidden">
    <div class="p-5 border-b border-gray-200 flex items-center justify-between bg-indigo-50/50">
      <div>
        <h3 class="text-base font-black text-gray-900">Detalhes do Registro de Auditoria</h3>
        <p id="auditDetailSubtitle" class="text-xs text-gray-500 font-medium mt-0.5"></p>
      </div>
      <button type="button" onclick="closeAuditDetailModal()" class="text-gray-400 hover:text-gray-700 p-2 rounded-xl cursor-pointer">
        <?= icon('x', 20) ?>
      </button>
    </div>

    <div class="p-6 overflow-y-auto grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
      <div class="space-y-1.5">
        <span class="text-[10px] font-black uppercase tracking-wider text-red-700 bg-red-50 px-2 py-0.5 rounded border border-red-200 inline-block">Antes da Alteração</span>
        <pre id="auditDetailBefore" class="p-3 bg-gray-900 text-gray-100 rounded-xl overflow-x-auto text-[11px] font-mono max-h-[55vh] whitespace-pre-wrap break-all"></pre>
      </div>
      <div class="space-y-1.5">
        <span class="text-[10px] font-black uppercase tracking-wider text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200 inline-block">Depois da Alteração</span>
        <pre id="auditDetailAfter" class="p-3 bg-gray-900 text-gray-100 rounded-xl overflow-x-auto text-[11px] font-mono max-h-[55vh] whitespace-pre-wrap break-all"></pre>
      </div>
    </div>

    <div class="p-4 bg-gray-50 border-t border-gray-200 text-right">
      <button type="button" onclick="closeAuditDetailModal()" class="px-5 py-2 bg-gray-200 hover:bg-gray-300 text-gray-800 rounded-xl text-xs font-bold transition cursor-pointer">
        Fechar
      </button>
    </div>
  </div>
</div>

<script>
function formatAuditJsonText(raw) {
  if (!raw) return '— Sem dados anteriores / não aplicável —';
  try {
    const obj = typeof raw === 'string' ? JSON.parse(raw) : raw;
    return JSON.stringify(obj, null, 2);
  } catch (e) {
    return String(raw);
  }
}

function openAuditDetailModal(row) {
  const modal = document.getElementById('modalAuditDetail');
  if (!modal) return;
  document.getElementById('auditDetailSubtitle').innerText =
    `${row.created_at || ''} • ${row.user_name || row.user_email || 'Sistema'} • ${row.module || ''} (${row.action || ''}) • IP: ${row.ip_address || '—'}`;
  document.getElementById('auditDetailBefore').textContent = formatAuditJsonText(row.before_data);
  document.getElementById('auditDetailAfter').textContent = formatAuditJsonText(row.after_data);
  modal.classList.remove('hidden');
}

function closeAuditDetailModal() {
  const modal = document.getElementById('modalAuditDetail');
  if (modal) modal.classList.add('hidden');
}
</script>
