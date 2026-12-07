<?php
/**
 * Tab 6: Painel de Monitoramento de Usuários (100% fiel ao layout original)
 */
if (($currentUser['role'] ?? '') !== 'Administrador') {
    echo '<div class="p-8 text-center"><p class="text-gray-500 font-bold">Informação de usuários online e monitoramento restrita exclusivamente ao Administrador.</p></div>';
    return;
}

$onlineMap = listPresence();
$onlineUsers = [];
foreach ($users as $u) {
    if (!empty($onlineMap[$u['email']]['isOnline']) || !empty($u['isOnline'])) {
        $onlineUsers[] = $u;
    }
}
?>
<div class="p-6 md:p-8 space-y-8 font-sans">
  <div class="bg-white p-6 rounded-2xl border border-gray-150 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
    <div>
      <h3 class="text-xl font-bold text-gray-800 flex items-center gap-2">
        <span class="text-blue-500 animate-pulse"><?= icon('activity', 22) ?></span>
        <span>Painel de Monitoramento de Usuários</span>
      </h3>
      <p class="text-xs text-gray-500 font-medium mt-1">Acompanhe quem está online na plataforma e visualize os históricos de acessos institucionais.</p>
    </div>

    <div class="bg-green-50 rounded-xl p-4 border border-green-200 flex items-center gap-3">
      <span class="relative flex h-2.5 w-2.5">
        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
        <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-green-500"></span>
      </span>
      <div class="space-y-0.5">
        <p class="text-xs font-bold text-green-900">Conectado ao Banco de Dados</p>
        <p class="text-[10px] text-green-700 font-medium">Sincronização ativa via servidor SQLite (sisap.sqlite).</p>
      </div>
    </div>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
    <!-- Coluna 1: Usuários Ativos Agora -->
    <div class="lg:col-span-1 bg-gray-50/70 rounded-2xl p-6 border border-gray-150">
      <h4 class="text-xs font-black uppercase text-gray-500 tracking-wider mb-4 flex items-center justify-between">
        <span>Ativos Agora</span>
        <span class="bg-green-100 text-green-700 text-[10px] px-2.5 py-0.5 rounded-full font-black animate-pulse">
          <?= count($onlineUsers) ?> Online
        </span>
      </h4>

      <div class="space-y-3 max-h-[500px] overflow-y-auto pr-1">
        <?php if (!empty($onlineUsers)): ?>
          <?php foreach ($onlineUsers as $onU): ?>
            <div class="bg-white p-3.5 rounded-xl border border-gray-150 flex items-center justify-between shadow-2xs">
              <div class="flex items-center gap-3">
                <span class="relative flex h-2.5 w-2.5">
                  <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
                  <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-green-500"></span>
                </span>
                <div>
                  <p class="text-xs font-bold text-gray-900 line-clamp-1"><?= htmlspecialchars($onU['name']) ?></p>
                  <p class="text-[10px] text-gray-500 font-medium line-clamp-1"><?= htmlspecialchars($onU['email']) ?></p>
                </div>
              </div>
              <span class="text-[9px] font-black uppercase bg-blue-50 text-blue-700 px-2 py-0.5 rounded-md border border-blue-200">
                <?= htmlspecialchars($onU['role']) ?>
              </span>
            </div>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="text-center py-10 text-gray-400 text-xs italic">
            Nenhum outro usuário ativo no momento.
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Coluna 2: Todos os Usuários e Histórico de Acessos -->
    <div class="lg:col-span-2 space-y-4">
      <h4 class="text-xs font-black uppercase text-gray-500 tracking-wider">
        Últimos Acessos ao Sistema
      </h4>

      <div class="space-y-4 max-h-[600px] overflow-y-auto pr-1">
        <?php foreach ($users as $user): 
          $isOnline = in_array($user['email'], array_column($onlineUsers, 'email'));
          $accesses = $user['lastAccesses'] ?? [];
        ?>
          <div class="bg-white rounded-xl border border-gray-150 p-5 shadow-2xs space-y-3">
            <div class="flex justify-between items-start gap-4 flex-wrap">
              <div>
                <div class="flex items-center gap-2">
                  <h5 class="font-bold text-gray-900 text-xs sm:text-sm"><?= htmlspecialchars($user['name']) ?></h5>
                  <?php if ($isOnline): ?>
                    <span class="bg-green-100 text-green-700 text-[9px] px-1.5 py-0.5 rounded font-black flex items-center gap-1">
                      <span class="h-1.5 w-1.5 rounded-full bg-green-500"></span>
                      ONLINE
                    </span>
                  <?php else: ?>
                    <span class="bg-gray-100 text-gray-500 text-[9px] px-1.5 py-0.5 rounded font-bold">
                      OFFLINE
                    </span>
                  <?php endif; ?>
                </div>
                <p class="text-[11px] text-gray-400 font-medium mt-0.5"><?= htmlspecialchars($user['email']) ?> &bull; MASP: <?= htmlspecialchars($user['masp'] ?: "N/D") ?></p>
              </div>
              <span class="text-[10px] bg-gray-50 text-gray-700 font-bold px-2.5 py-1 rounded-lg border border-gray-200">
                <?= htmlspecialchars($user['role']) ?>
              </span>
            </div>

            <div class="space-y-1.5 pt-2 border-t border-gray-100">
              <p class="text-[9px] font-black uppercase text-gray-400 tracking-wider">Últimos históricos de acessos (máx. 5)</p>
              <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                <?php if (!empty($accesses)): ?>
                  <?php foreach (array_slice($accesses, 0, 5) as $acc): ?>
                    <div class="bg-gray-50 p-2 rounded-lg border border-gray-150 text-[11px] flex justify-between items-center gap-2">
                      <div class="flex items-center gap-1.5 text-gray-700 font-medium">
                        <?= icon('clock', 12, 'text-gray-400') ?>
                        <span><?= htmlspecialchars($acc['timestamp'] ?? '—') ?></span>
                      </div>
                      <span class="text-[10px] text-gray-400 font-medium truncate max-w-[130px]">
                        <?= htmlspecialchars($acc['deviceInfo'] ?? 'Navegador') ?>
                      </span>
                    </div>
                  <?php endforeach; ?>
                <?php else: ?>
                  <p class="text-[11px] text-gray-400 italic py-1 col-span-2">Nenhum histórico registrado.</p>
                <?php endif; ?>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>
