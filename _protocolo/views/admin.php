<?php
/**
 * SISAP - Painel Administrativo Geral (100% PHP)
 * Renders all 9 official tabs identical to the original React administration view:
 * 1. Usuários (users)
 * 2. Escolas (schools)
 * 3. Atribuições (assignments)
 * 4. Configurações (settings)
 * 5. Manual de Preenchimento (manual)
 * 6. Monitoramento (monitoramento)
 * 7. Painel dos Taxadores (taxadores)
 * 8. Relatório Consolidado (consolidado_taxacao)
 * 9. Planilha de Guias (guias_geral)
 */

require_once __DIR__ . '/../includes/icons.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/constants.php';

$currentUser = getAuthenticatedUser();
if (!$currentUser || !in_array($currentUser['role'], ['Administrador', 'Apoio Admin'])) {
    header('Location: index.php?view=home');
    exit;
}

$users = listUsers();
$schools = listSchools();

// Perfis disponíveis
$roles = ['Administrador', 'Diretor', 'Escola', 'Taxador', 'Inspetor', 'Apoio Admin', 'Apoio SISAP'];

// Configuração completa das 9 abas oficiais
$tabsConfig = [
    'users' => [
        'id' => 'users',
        'label' => 'Usuários',
        'icon' => 'users',
        'file' => 'tab_users.php',
        'adminOnly' => true,
    ],
    'schools' => [
        'id' => 'schools',
        'label' => 'Escolas',
        'icon' => 'school',
        'file' => 'tab_schools.php',
        'adminOnly' => true,
    ],
    'assignments' => [
        'id' => 'assignments',
        'label' => 'Atribuições',
        'icon' => 'shield',
        'file' => 'tab_assignments.php',
        'adminOnly' => false,
    ],
    'settings' => [
        'id' => 'settings',
        'label' => 'Configurações',
        'icon' => 'settings',
        'file' => 'tab_settings.php',
        'adminOnly' => true,
    ],
    'manual' => [
        'id' => 'manual',
        'label' => 'Manual de Preenchimento',
        'icon' => 'book-open',
        'file' => 'tab_manual.php',
        'adminOnly' => true,
    ],
    'monitoramento' => [
        'id' => 'monitoramento',
        'label' => 'Monitoramento',
        'icon' => 'activity',
        'file' => 'tab_monitoramento.php',
        'adminOnly' => true,
    ],
    'taxadores' => [
        'id' => 'taxadores',
        'label' => 'Painel dos Taxadores',
        'icon' => 'layout',
        'file' => 'tab_taxadores.php',
        'adminOnly' => true,
    ],
    'consolidado_taxacao' => [
        'id' => 'consolidado_taxacao',
        'label' => 'Relatório Consolidado',
        'icon' => 'bar-chart-2',
        'file' => 'tab_consolidado.php',
        'adminOnly' => true,
    ],
    'guias_geral' => [
        'id' => 'guias_geral',
        'label' => 'Planilha de Guias',
        'icon' => 'file-spreadsheet',
        'file' => 'tab_guias_geral.php',
        'adminOnly' => true,
    ],
    'auditoria' => [
        'id' => 'auditoria',
        'label' => 'Auditoria',
        'icon' => 'history',
        'file' => 'tab_auditoria.php',
        'adminOnly' => true,
    ],
];

// Validação da aba ativa por perfil
$requestedTab = $_GET['tab'] ?? ($currentUser['role'] === 'Apoio Admin' ? 'assignments' : 'users');
if ($currentUser['role'] === 'Apoio Admin') {
    $activeTab = 'assignments';
} else {
    $activeTab = array_key_exists($requestedTab, $tabsConfig) ? $requestedTab : 'users';
}

$currentTabInfo = $tabsConfig[$activeTab] ?? $tabsConfig['users'];
?>

<div class="max-w-[1920px] mx-auto p-4 sm:p-8 w-full print:p-0 print:m-0 print:max-w-none">
  <!-- Cabeçalho Principal (idêntico ao original) -->
  <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-8 print:hidden">
    <div>
      <h1 class="text-3xl font-bold tracking-tight font-sans text-gray-900">
        <?= $currentUser['role'] === 'Apoio Admin' ? 'Atribuição de Escolas' : 'Administração do Sistema' ?>
      </h1>
      <p class="text-gray-500 font-medium">
        <?= $currentUser['role'] === 'Apoio Admin' 
          ? 'Gerencie a vinculação de usuários e taxadores às escolas estaduais.' 
          : 'Gerencie usuários, escolas e atribuições.' ?>
      </p>
    </div>
    <div class="flex flex-wrap items-center gap-2.5">
      <a 
        href="index.php?view=schools"
        class="px-4 py-2.5 bg-blue-50 text-blue-700 hover:bg-blue-100 active:scale-[0.98] border border-blue-200 rounded-xl transition-all flex items-center gap-1.5 font-bold text-xs shadow-xs cursor-pointer"
        title="Retornar ao Painel de Guias de Ocorrência"
      >
        <?= icon('file-text', 16) ?>
        <span>Voltar às Guias</span>
      </a>
      <a 
        href="index.php?view=taxacao"
        class="px-4 py-2.5 bg-rose-50 text-rose-700 hover:bg-rose-100 active:scale-[0.98] border border-rose-200 rounded-xl transition-all flex items-center gap-1.5 font-bold text-xs shadow-xs cursor-pointer"
        title="Retornar ao App Taxação"
      >
        <?= icon('currency-real', 16) ?>
        <span>Voltar ao App Taxação</span>
      </a>
      <a 
        href="index.php?view=escala_ferias"
        class="px-4 py-2.5 bg-emerald-50 text-emerald-700 hover:bg-emerald-100 active:scale-[0.98] border border-emerald-200 rounded-xl transition-all flex items-center gap-1.5 font-bold text-xs shadow-xs cursor-pointer"
        title="Retornar à Escala de Férias"
      >
        <?= icon('calendar-days', 16) ?>
        <span>Voltar à Escala de Férias</span>
      </a>
    </div>
  </div>

  <!-- Barra de Abas Oficial com todos os 9 módulos -->
  <div class="flex items-center gap-1 sm:gap-2 mb-6 border-b border-gray-200 overflow-x-auto print:hidden">
    <?php foreach ($tabsConfig as $tabKey => $tab): ?>
      <?php if ($currentUser['role'] === 'Apoio Admin' && $tab['adminOnly']) continue; ?>
      <?php $isActive = ($activeTab === $tabKey); ?>
      <a 
        href="index.php?view=admin&tab=<?= urlencode($tabKey) ?>"
        class="pb-2.5 px-3 md:px-3.5 font-semibold text-xs md:text-sm transition-all relative shrink-0 cursor-pointer whitespace-nowrap flex items-center gap-1.5 <?= $isActive ? 'text-blue-600 border-b-2 border-blue-600 font-bold' : 'text-gray-500 hover:text-gray-700' ?>"
      >
        <span class="shrink-0 flex items-center justify-center"><?= icon($tab['icon'], 16) ?></span>
        <span><?= htmlspecialchars($tab['label']) ?></span>
      </a>
    <?php endforeach; ?>
  </div>

  <!-- Conteúdo da Aba Ativa -->
  <div>
    <?php 
    $tabFilePath = __DIR__ . '/admin/' . $currentTabInfo['file'];
    if (file_exists($tabFilePath)) {
        require $tabFilePath;
    } else {
        echo '<div class="p-8 text-center text-gray-500 bg-white rounded-2xl border border-gray-200">Aba em desenvolvimento.</div>';
    }
    ?>
  </div>
</div>
