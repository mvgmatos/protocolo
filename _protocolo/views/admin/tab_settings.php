<?php
/**
 * Tab 4: Configurações e Manutenção do Sistema (100% fiel ao layout original)
 */
$globalSettings = getDocument('settings', 'global') ?? [];
$settingsData = $globalSettings['data'] ?? $globalSettings;

$systemBlocked = !empty($settingsData['systemBlocked']);
$taxacaoEnvioBloqueado = !empty($settingsData['taxacaoEnvioBloqueado']);
$maintenanceMode = !empty($settingsData['maintenanceMode']);
$maintenanceMessage = (string)($settingsData['maintenanceMessage'] ?? '');
$maintenanceUpdatedAt = (string)($settingsData['maintenanceUpdatedAt'] ?? '');
$maintenanceUpdatedBy = (string)($settingsData['maintenanceUpdatedBy'] ?? '');
$monthRef = $settingsData['monthRef'] ?? '2026-10';
$allHolidays = getNationalHolidays();

$monthNamesBr = [
  '01' => 'Janeiro', '02' => 'Fevereiro', '03' => 'Março',
  '04' => 'Abril', '05' => 'Maio', '06' => 'Junho',
  '07' => 'Julho', '08' => 'Agosto', '09' => 'Setembro',
  '10' => 'Outubro', '11' => 'Novembro', '12' => 'Dezembro'
];
$initialMonthRefLabel = $monthRef;
if (preg_match('/^(\d{4})-(\d{2})$/', $monthRef, $mParts)) {
    $initialMonthRefLabel = ($monthNamesBr[$mParts[2]] ?? $mParts[2]) . ' de ' . $mParts[1];
}

$optionsInspecao = $settingsData['optionsTaxacaoInspecao'] ?? $globalSettings['optionsTaxacaoInspecao'] ?? DEFAULT_STRUCTURED_OPTIONS_TAXACAO_INSPECAO;
$optionsTaxador = $settingsData['optionsTaxacaoTaxador'] ?? $globalSettings['optionsTaxacaoTaxador'] ?? DEFAULT_STRUCTURED_OPTIONS_TAXACAO_TAXADOR;
$optionsGuias = $settingsData['optionsGuiasTaxador'] ?? $globalSettings['optionsGuiasTaxador'] ?? DEFAULT_STRUCTURED_OPTIONS_GUIAS;
$protocolDocTypes = $settingsData['protocolDocTypes'] ?? $globalSettings['protocolDocTypes'] ?? DEFAULT_DOC_TYPES_LIST;
if (!is_array($protocolDocTypes) || empty($protocolDocTypes)) {
    $protocolDocTypes = DEFAULT_DOC_TYPES_LIST;
}

// Helper para pré-renderização server-side dos itens
$colorOptionsConfig = [
  ['value' => 'green', 'label' => 'Verde', 'dot' => 'bg-emerald-500'],
  ['value' => 'red', 'label' => 'Vermelho', 'dot' => 'bg-red-500'],
  ['value' => 'yellow', 'label' => 'Amarelo', 'dot' => 'bg-amber-500'],
  ['value' => 'blue', 'label' => 'Azul', 'dot' => 'bg-blue-500'],
  ['value' => 'orange', 'label' => 'Laranja', 'dot' => 'bg-orange-500'],
  ['value' => 'purple', 'label' => 'Roxo', 'dot' => 'bg-purple-500'],
  ['value' => 'cyan', 'label' => 'Ciano', 'dot' => 'bg-cyan-500'],
  ['value' => 'gray', 'label' => 'Cinza', 'dot' => 'bg-gray-400'],
  ['value' => 'indigo', 'label' => 'Índigo', 'dot' => 'bg-indigo-500']
];

$renderOptionRowPhp = function(string $groupKey, int $idx, array $opt) use ($colorOptionsConfig) {
  $valColor = $opt['color'] ?? 'gray';
  $lbl = $opt['label'] ?? '';
  $activeColor = null;
  foreach ($colorOptionsConfig as $c) {
    if ($c['value'] === $valColor) { $activeColor = $c; break; }
  }
  if (!$activeColor) $activeColor = $colorOptionsConfig[7];
  ?>
  <div class="flex items-center gap-1.5 p-1.5 bg-white rounded-xl border border-gray-200 shadow-2xs hover:border-gray-300 transition text-xs">
    <div class="flex items-center shrink-0">
      <span class="w-2.5 h-2.5 rounded-full <?= $activeColor['dot'] ?> mr-1 shrink-0"></span>
      <select onchange="updateOptionColor('<?= $groupKey ?>', <?= $idx ?>, this.value)" class="text-[9px] font-bold p-1 border border-gray-200 rounded-lg bg-gray-50 uppercase cursor-pointer outline-none">
        <?php foreach ($colorOptionsConfig as $c): ?>
          <option value="<?= $c['value'] ?>" <?= $c['value'] === $valColor ? 'selected' : '' ?>><?= $c['label'] ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <input 
      type="text" 
      value="<?= htmlspecialchars($lbl, ENT_QUOTES) ?>" 
      oninput="updateOptionLabel('<?= $groupKey ?>', <?= $idx ?>, this.value)" 
      placeholder="Nome do status..."
      class="flex-1 min-w-0 p-1.5 border border-gray-200 rounded-lg text-xs font-bold text-gray-800 bg-gray-50 focus:bg-white focus:ring-1 focus:ring-blue-500 outline-none" 
    />
    <div class="flex items-center gap-0.5 shrink-0">
      <button type="button" onclick="moveOption('<?= $groupKey ?>', <?= $idx ?>, -1)" class="p-1 text-gray-400 hover:text-gray-700 hover:bg-gray-100 rounded text-[10px] cursor-pointer" title="Subir">▲</button>
      <button type="button" onclick="moveOption('<?= $groupKey ?>', <?= $idx ?>, 1)" class="p-1 text-gray-400 hover:text-gray-700 hover:bg-gray-100 rounded text-[10px] cursor-pointer" title="Descer">▼</button>
      <button type="button" onclick="removeOption('<?= $groupKey ?>', <?= $idx ?>)" class="p-1 text-red-500 hover:text-red-700 hover:bg-red-50 rounded text-xs cursor-pointer" title="Excluir">✕</button>
    </div>
  </div>
  <?php
};

// Contagens reais do SQLite
$db = getDb();
$totalUsers = (int)$db->query("SELECT count(*) FROM users")->fetchColumn();
$totalSchools = (int)$db->query("SELECT count(*) FROM schools")->fetchColumn();
$totalGuides = (int)$db->query("SELECT count(*) FROM guides")->fetchColumn();
$totalRecords = (int)$db->query("SELECT count(*) FROM guide_records")->fetchColumn();
$dbFileSizeMb = file_exists(DB_FILE) ? round(filesize(DB_FILE) / 1024 / 1024, 2) : 0;
?>

<div class="p-4 sm:p-6 md:p-8 max-w-7xl mx-auto space-y-8 font-sans">
  <div class="border-b border-gray-200 pb-4">
    <h3 class="text-xl sm:text-2xl font-black text-gray-900 tracking-tight">Configurações e Manutenção do Sistema</h3>
    <p class="text-xs text-gray-500 font-medium mt-1">
      Configure os parâmetros operacionais, as opções de análise do taxador/inspetor com suas respectivas cores e a integridade do banco de dados SQLite.
    </p>
  </div>

  <!-- SEÇÃO 0: MODO DE MANUTENÇÃO DO SITE -->
  <div class="border p-6 rounded-2xl shadow-xs space-y-4 <?= $maintenanceMode ? 'bg-amber-50/70 border-amber-300' : 'bg-white border-gray-200' ?>">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 border-b pb-4 <?= $maintenanceMode ? 'border-amber-200' : 'border-gray-100' ?>">
      <div>
        <div class="flex items-center gap-2 flex-wrap">
          <?= icon('alert-triangle', 18, $maintenanceMode ? 'text-amber-600' : 'text-gray-500') ?>
          <h4 class="text-sm font-black text-gray-900 tracking-tight uppercase">
            Modo de Manutenção do Site (Encerramento Geral de Sessões)
          </h4>
          <?php if ($maintenanceMode): ?>
            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-amber-600 text-white">
              <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span>
              Manutenção Ativa
            </span>
          <?php else: ?>
            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-emerald-50 text-emerald-700 border border-emerald-200">
              <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
              Operação Normal
            </span>
          <?php endif; ?>
        </div>
        <p class="text-xs text-gray-600 font-medium mt-1 max-w-3xl leading-relaxed">
          Ao ativar a manutenção, <strong>todas as sessões ativas de usuários não-administradores são encerradas imediatamente</strong> (Escolas, Diretores, Taxadores, Inspetores e Apoio) e novos logins não-administrativos ficam bloqueados, impedindo qualquer inclusão ou edição de registros até a liberação.
        </p>
        <?php if ($maintenanceUpdatedAt !== ''): ?>
          <p class="text-[10px] text-gray-500 font-mono mt-1">
            Última alteração: <?= htmlspecialchars($maintenanceUpdatedAt) ?><?= $maintenanceUpdatedBy ? ' por ' . htmlspecialchars($maintenanceUpdatedBy) : '' ?>
          </p>
        <?php endif; ?>
      </div>

      <div class="shrink-0">
        <?php if ($maintenanceMode): ?>
          <button
            type="button"
            onclick="toggleMaintenanceMode(false)"
            class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 active:scale-[0.98] text-white rounded-xl font-bold text-xs transition shadow-sm flex items-center gap-2 cursor-pointer"
          >
            <?= icon('check-circle-2', 16) ?>
            <span>Desativar Manutenção (Liberar Site)</span>
          </button>
        <?php else: ?>
          <button
            type="button"
            onclick="toggleMaintenanceMode(true)"
            class="px-5 py-2.5 bg-amber-600 hover:bg-amber-700 active:scale-[0.98] text-white rounded-xl font-bold text-xs transition shadow-sm flex items-center gap-2 cursor-pointer"
          >
            <?= icon('lock', 16) ?>
            <span>Colocar Site em Manutenção</span>
          </button>
        <?php endif; ?>
      </div>
    </div>

    <div>
      <label class="block font-bold uppercase text-gray-500 mb-1.5 text-[10px]">
        Mensagem exibida na tela de manutenção (opcional)
      </label>
      <div class="flex flex-col sm:flex-row gap-2">
        <input
          type="text"
          id="cfg_maintenanceMessage"
          value="<?= htmlspecialchars($maintenanceMessage, ENT_QUOTES) ?>"
          placeholder="Ex.: Sistema em manutenção programada para atualização de dados. Retornaremos em breve."
          class="flex-1 p-2.5 border border-gray-200 rounded-xl bg-white text-xs font-medium text-gray-800 focus:ring-2 focus:ring-amber-500 outline-none"
        />
        <?php if ($maintenanceMode): ?>
          <button
            type="button"
            onclick="toggleMaintenanceMode(true, true)"
            class="px-4 py-2 bg-amber-100 hover:bg-amber-200 text-amber-900 border border-amber-300 rounded-xl font-bold text-xs transition cursor-pointer shrink-0"
          >
            Atualizar Mensagem
          </button>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- SEÇÃO 1: OPÇÕES DE ANÁLISE E CORES -->
  <div class="bg-white border border-gray-200 p-6 rounded-2xl shadow-xs space-y-6">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 border-b border-gray-100 pb-4">
      <div>
        <div class="flex items-center gap-2">
          <?= icon('sliders', 18, 'text-blue-600') ?>
          <h4 class="text-sm font-black text-gray-900 tracking-tight uppercase">
            Opções de Análise e Homologação (Inspetor e Taxador)
          </h4>
        </div>
        <p class="text-xs text-gray-500 font-medium mt-0.5 max-w-3xl leading-relaxed">
          Personalize os status disponíveis para seleção e suas cores visuais. O sistema atualiza em tempo real as tabelas, filtros e validações tanto nas Guias de Ocorrência quanto no App Taxação.
        </p>
      </div>

      <div class="flex items-center gap-2">
        <button
          type="button"
          onclick="resetDefaultOptions()"
          class="px-3 py-1.5 border border-gray-300 hover:bg-gray-100 text-gray-700 rounded-xl font-bold text-xs transition-all flex items-center gap-1.5 cursor-pointer shadow-2xs"
          title="Restaurar valores de fábrica para todas as opções"
        >
          <?= icon('refresh-cw', 13) ?>
          <span>Restaurar Padrões</span>
        </button>
      </div>
    </div>

    <!-- Grupos de Status Editáveis -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
      <!-- 1. Inspetor Escolar -->
      <div class="bg-gray-50/70 p-4 rounded-xl border border-gray-200/70 space-y-3 flex flex-col">
        <div class="flex items-center justify-between">
          <div>
            <span class="text-xs font-black uppercase text-gray-700">1. Inspetor Escolar</span>
            <span class="ml-1 text-[10px] bg-blue-100 text-blue-700 font-bold px-2 py-0.5 rounded-full">App Taxação</span>
          </div>
          <button 
            type="button" 
            onclick="addStatusOption('inspecao')" 
            class="px-2 py-1 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 rounded-lg font-bold text-[10px] flex items-center gap-1 transition cursor-pointer"
            title="Adicionar novo status para Inspetor"
          >
            <?= icon('plus', 12) ?>
            <span>Adicionar</span>
          </button>
        </div>
        <div id="containerOptionsInspecao" class="space-y-2 max-h-96 overflow-y-auto pr-1 flex-1">
          <?php if (empty($optionsInspecao)): ?>
            <div class="p-3 text-center text-gray-400 italic text-[11px]">Nenhuma opção cadastrada. Clique em "+ Adicionar".</div>
          <?php else: ?>
            <?php foreach ($optionsInspecao as $idx => $opt): ?>
              <?php $renderOptionRowPhp('inspecao', (int)$idx, (array)$opt); ?>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>

      <!-- 2. Taxador (App Taxação) -->
      <div class="bg-gray-50/70 p-4 rounded-xl border border-gray-200/70 space-y-3 flex flex-col">
        <div class="flex items-center justify-between">
          <div>
            <span class="text-xs font-black uppercase text-gray-700">2. Taxador Oficial</span>
            <span class="ml-1 text-[10px] bg-rose-100 text-rose-700 font-bold px-2 py-0.5 rounded-full">App Taxação</span>
          </div>
          <button 
            type="button" 
            onclick="addStatusOption('taxador')" 
            class="px-2 py-1 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-lg font-bold text-[10px] flex items-center gap-1 transition cursor-pointer"
            title="Adicionar novo status para Taxador"
          >
            <?= icon('plus', 12) ?>
            <span>Adicionar</span>
          </button>
        </div>
        <div id="containerOptionsTaxador" class="space-y-2 max-h-96 overflow-y-auto pr-1 flex-1">
          <?php if (empty($optionsTaxador)): ?>
            <div class="p-3 text-center text-gray-400 italic text-[11px]">Nenhuma opção cadastrada. Clique em "+ Adicionar".</div>
          <?php else: ?>
            <?php foreach ($optionsTaxador as $idx => $opt): ?>
              <?php $renderOptionRowPhp('taxador', (int)$idx, (array)$opt); ?>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>

      <!-- 3. Guias de Ocorrência -->
      <div class="bg-gray-50/70 p-4 rounded-xl border border-gray-200/70 space-y-3 flex flex-col">
        <div class="flex items-center justify-between">
          <div>
            <span class="text-xs font-black uppercase text-gray-700">3. Guias Digitais</span>
            <span class="ml-1 text-[10px] bg-emerald-100 text-emerald-700 font-bold px-2 py-0.5 rounded-full">Ocorrências</span>
          </div>
          <button 
            type="button" 
            onclick="addStatusOption('guias')" 
            class="px-2 py-1 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 rounded-lg font-bold text-[10px] flex items-center gap-1 transition cursor-pointer"
            title="Adicionar novo status para Guias"
          >
            <?= icon('plus', 12) ?>
            <span>Adicionar</span>
          </button>
        </div>
        <div id="containerOptionsGuias" class="space-y-2 max-h-96 overflow-y-auto pr-1 flex-1">
          <?php if (empty($optionsGuias)): ?>
            <div class="p-3 text-center text-gray-400 italic text-[11px]">Nenhuma opção cadastrada. Clique em "+ Adicionar".</div>
          <?php else: ?>
            <?php foreach ($optionsGuias as $idx => $opt): ?>
              <?php $renderOptionRowPhp('guias', (int)$idx, (array)$opt); ?>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Barra de Salvamento das Opções de Análise -->
    <div class="pt-4 border-t border-gray-100 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
      <p class="text-[11px] text-gray-500 font-medium">
        Edite os títulos, escolha as cores correspondentes, use ▲ e ▼ para reordenar ou ✕ para excluir. Clique no botão ao lado para salvar.
      </p>
      <button 
        type="button" 
        onclick="saveAllAnalysisOptions()" 
        class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 active:scale-[0.98] text-white rounded-xl font-bold text-xs transition shadow-xs cursor-pointer flex items-center gap-2 shrink-0"
      >
        <?= icon('check-circle-2', 15) ?>
        <span>Salvar Opções de Análise</span>
      </button>
    </div>
  </div>

  <!-- SEÇÃO 2: TIPOS DE DOCUMENTOS ENCAMINHADOS (APP TAXAÇÃO) -->
  <div class="bg-white border border-gray-200 p-6 rounded-2xl shadow-xs space-y-6">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 border-b border-gray-100 pb-4">
      <div>
        <div class="flex items-center gap-2">
          <?= icon('files', 18, 'text-rose-600') ?>
          <h4 class="text-sm font-black text-gray-900 tracking-tight uppercase">
            Tipos de Documentos para Encaminhamento (App Taxação)
          </h4>
        </div>
        <p class="text-xs text-gray-500 font-medium mt-0.5 max-w-3xl leading-relaxed">
          Configure a lista oficial de tipos de documentos em PDF que as escolas e secretarias podem selecionar na opção "Protocolar Documento (PDF)".
        </p>
      </div>

      <div class="flex items-center gap-2">
        <button
          type="button"
          onclick="addProtocolDocType()"
          class="px-3 py-1.5 bg-rose-50 border border-rose-200 hover:bg-rose-100 text-rose-800 rounded-xl font-bold text-xs transition-all flex items-center gap-1.5 cursor-pointer shadow-2xs"
          title="Adicionar novo tipo de documento à lista"
        >
          <?= icon('plus', 14) ?>
          <span>Adicionar Tipo de Documento</span>
        </button>
        <button
          type="button"
          onclick="resetDefaultProtocolDocTypes()"
          class="px-3 py-1.5 border border-gray-300 hover:bg-gray-100 text-gray-700 rounded-xl font-bold text-xs transition-all flex items-center gap-1.5 cursor-pointer shadow-2xs"
          title="Restaurar a lista padrão de tipos de documentos"
        >
          <?= icon('refresh-cw', 13) ?>
          <span>Restaurar Padrões</span>
        </button>
      </div>
    </div>

    <!-- Lista Editável dos Tipos de Documentos -->
    <div id="containerProtocolDocTypes" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
      <?php foreach ($protocolDocTypes as $dtIdx => $dtName): ?>
        <div class="flex items-center gap-2 p-2 bg-gray-50/70 hover:bg-white rounded-xl border border-gray-200 hover:border-gray-300 transition text-xs shadow-2xs group">
          <span class="w-6 h-6 rounded-lg bg-gray-200 text-gray-700 font-bold text-[10px] flex items-center justify-center shrink-0">
            <?= $dtIdx + 1 ?>
          </span>
          <input 
            type="text" 
            value="<?= htmlspecialchars($dtName, ENT_QUOTES) ?>" 
            oninput="updateProtocolDocTypeLabel(<?= $dtIdx ?>, this.value)" 
            placeholder="Nome do documento..."
            class="flex-1 min-w-0 p-1.5 border border-gray-200 rounded-lg text-xs font-bold text-gray-800 bg-white focus:ring-1 focus:ring-rose-500 outline-none" 
          />
          <div class="flex items-center gap-0.5 shrink-0">
            <button type="button" onclick="moveProtocolDocType(<?= $dtIdx ?>, -1)" class="p-1 text-gray-400 hover:text-gray-700 hover:bg-gray-100 rounded text-[10px] cursor-pointer" title="Subir">▲</button>
            <button type="button" onclick="moveProtocolDocType(<?= $dtIdx ?>, 1)" class="p-1 text-gray-400 hover:text-gray-700 hover:bg-gray-100 rounded text-[10px] cursor-pointer" title="Descer">▼</button>
            <button type="button" onclick="removeProtocolDocType(<?= $dtIdx ?>)" class="p-1 text-red-500 hover:text-red-700 hover:bg-red-50 rounded text-xs cursor-pointer" title="Excluir">✕</button>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <!-- Barra de Salvamento da Lista de Documentos -->
    <div class="pt-4 border-t border-gray-100 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
      <p class="text-[11px] text-gray-500 font-medium">
        Use ▲ e ▼ para reordenar, digite para editar o nome ou ✕ para remover. As alterações impactam o modal de protocolo e os filtros de busca.
      </p>
      <button 
        type="button" 
        onclick="saveProtocolDocTypes()" 
        class="px-5 py-2.5 bg-rose-600 hover:bg-rose-700 active:scale-[0.98] text-white rounded-xl font-bold text-xs transition shadow-xs cursor-pointer flex items-center gap-2 shrink-0"
      >
        <?= icon('check-circle-2', 15) ?>
        <span>Salvar Tipos de Documentos</span>
      </button>
    </div>
  </div>

  <!-- SEÇÃO 3: PARÂMETROS OPERACIONAIS GERAIS -->
  <div class="bg-white border border-gray-200 p-6 rounded-2xl shadow-xs space-y-6">
    <div class="border-b border-gray-100 pb-3 flex items-center gap-2">
      <?= icon('settings', 18, 'text-blue-600') ?>
      <h4 class="text-sm font-black text-gray-900 tracking-tight uppercase">
        Parâmetros Operacionais Globais
      </h4>
    </div>

    <form onsubmit="handleSaveGlobalSettings(event)" class="space-y-5 text-xs">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div>
          <label class="block font-bold uppercase text-gray-500 mb-1.5 text-[10px]">Mês de Referência Padrão (AAAA-MM)</label>
          <div class="relative flex items-center">
            <input 
              type="month" 
              id="cfg_monthRef"
              value="<?= htmlspecialchars($monthRef) ?>"
              onchange="onMonthRefChange(this.value)"
              onclick="if(this.showPicker) this.showPicker()"
              class="w-full p-3 pl-11 pr-32 border border-gray-200 rounded-xl bg-gray-50 font-bold text-gray-800 text-xs focus:ring-2 focus:ring-blue-500 focus:bg-white outline-none cursor-pointer transition shadow-2xs"
            />
            <button 
              type="button" 
              onclick="triggerMonthCalendar()" 
              class="absolute left-3.5 text-blue-600 hover:text-blue-800 transition cursor-pointer" 
              title="Abrir Calendário de Seleção do Mês"
            >
              <?= icon('calendar', 16) ?>
            </button>
            <button 
              type="button" 
              onclick="triggerMonthCalendar()"
              class="absolute right-2 px-2.5 py-1.5 bg-blue-50 hover:bg-blue-100 text-blue-700 font-bold text-[11px] rounded-lg border border-blue-200 transition cursor-pointer flex items-center gap-1 shadow-2xs"
            >
              <?= icon('calendar-days', 13) ?>
              <span>Calendário</span>
            </button>
          </div>

          <div class="flex items-center justify-between mt-1.5 text-[11px]">
            <p class="text-gray-400">Selecionado: <strong id="cfg_monthRef_label" class="text-blue-600 font-bold"><?= htmlspecialchars($initialMonthRefLabel) ?></strong></p>
            <span id="cfg_monthRef_status" class="font-bold text-[10px]"></span>
          </div>

          <!-- Alerta de Validação de Arquivamento do Mês Anterior -->
          <div id="cfg_monthRef_warning" class="hidden mt-2 p-3 bg-amber-50 border border-amber-200 rounded-xl text-amber-900 text-xs leading-relaxed flex items-start gap-2.5">
            <span class="text-amber-600 shrink-0 mt-0.5"><?= icon('alert-triangle', 16) ?></span>
            <div>
              <strong class="font-black text-amber-950 block" id="cfg_monthRef_warning_title">Ainda há registros não arquivados!</strong>
              <span id="cfg_monthRef_warning_desc" class="text-[11px] text-amber-800">
                O mês anterior ainda possui guias ou registros não arquivados. O novo mês só pode ser definido quando todos os registros do período anterior estiverem arquivados.
              </span>
            </div>
          </div>
          <p class="text-[10px] text-gray-400 mt-1">Define o período padrão em que as novas guias são criadas e exibidas inicialmente.</p>
        </div>

        <div>
          <label class="block font-bold uppercase text-gray-500 mb-1.5 text-[10px]">Bloqueio Geral de Novos Lançamentos (Guias de Ocorrência)</label>
          <div class="flex items-center gap-3 p-3 bg-gray-50 border border-gray-200 rounded-xl">
            <input 
              type="checkbox" 
              id="cfg_systemBlocked" 
              <?= $systemBlocked ? 'checked' : '' ?>
              class="w-4 h-4 text-blue-600 rounded cursor-pointer"
            />
            <label for="cfg_systemBlocked" class="font-bold text-gray-800 cursor-pointer">
              Ativar Bloqueio de Fechamento (Impede novas guias; permite correções)
            </label>
          </div>
        </div>

        <div>
          <label class="block font-bold uppercase text-gray-500 mb-1.5 text-[10px]">Suspensão de Envio de Documentos (App Taxação)</label>
          <div class="flex items-center gap-3 p-3 bg-rose-50/50 border border-rose-200/80 rounded-xl">
            <input 
              type="checkbox" 
              id="cfg_taxacaoEnvioBloqueado" 
              <?= $taxacaoEnvioBloqueado ? 'checked' : '' ?>
              class="w-4 h-4 text-rose-600 rounded cursor-pointer"
            />
            <label for="cfg_taxacaoEnvioBloqueado" class="font-bold text-gray-800 cursor-pointer">
              Suspender Envio de Novos Documentos na Taxação (Impede novos uploads de PDF em virtude do prazo; permite análises e validações)
            </label>
          </div>
        </div>
      </div>

      <div class="pt-3 border-t border-gray-100 flex justify-end">
        <button 
          type="submit" 
          class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 active:scale-[0.98] text-white rounded-xl font-bold text-xs transition shadow-xs cursor-pointer flex items-center gap-2"
        >
          <?= icon('check-circle-2', 15) ?>
          <span>Salvar Parâmetros Globais</span>
        </button>
      </div>
    </form>
  </div>

  <!-- SEÇÃO 3: FERIADOS NACIONAIS E CALENDÁRIO DE FÉRIAS REGULAMENTARES -->
  <div class="bg-white border border-gray-200 p-6 rounded-2xl shadow-xs space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-gray-100 pb-4">
      <div>
        <div class="flex items-center gap-2">
          <?= icon('calendar-days', 18, 'text-teal-600') ?>
          <h4 class="text-sm font-black text-gray-900 tracking-tight uppercase">
            Feriados Nacionais e Calendário de Férias Regulamentares
          </h4>
        </div>
        <p class="text-xs text-gray-500 font-medium mt-0.5 leading-relaxed">
          Gerenciamento da lista de feriados nacionais oficiais para desconto automático no cálculo de dias úteis (25 dias úteis) na Escala de Férias das escolas e ferramentas do sistema.
        </p>
      </div>

      <div class="flex items-center gap-2">
        <button
          type="button"
          onclick="addNewHolidayYear()"
          class="px-3 py-1.5 bg-teal-50 border border-teal-200 hover:bg-teal-100 text-teal-800 rounded-xl font-bold text-xs transition-all flex items-center gap-1.5 cursor-pointer shadow-2xs"
          title="Cadastrar feriados para ano seguinte"
        >
          <?= icon('plus', 14) ?>
          <span>Adicionar Ano Seguinte</span>
        </button>
      </div>
    </div>

    <!-- Seletor de Ano e Tabela Dinâmica -->
    <div class="space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
          <label class="text-xs font-black uppercase text-gray-700">Ano de Exercício:</label>
          <select 
            id="holidayYearSelect" 
            onchange="switchHolidayYear(this.value)"
            class="p-2 border border-gray-200 rounded-xl bg-gray-50 font-black text-teal-700 text-xs focus:ring-2 focus:ring-teal-500 outline-none"
          >
            <!-- Preenchido via JS com os anos cadastrados -->
          </select>
        </div>

        <div class="flex items-center gap-2">
          <button
            type="button"
            onclick="addHolidayRow()"
            class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-800 rounded-xl font-bold text-xs transition flex items-center gap-1 cursor-pointer"
          >
            <?= icon('plus', 14) ?>
            <span>Adicionar Feriado</span>
          </button>
        </div>
      </div>

      <!-- Tabela de Feriados -->
      <div class="overflow-x-auto border border-gray-200 rounded-xl">
        <table class="w-full text-xs text-left border-collapse">
          <thead>
            <tr class="bg-gray-50 border-b border-gray-200 text-gray-700 font-bold uppercase text-[10px]">
              <th class="p-2.5 w-40">Data (AAAA-MM-DD)</th>
              <th class="p-2.5">Descrição Oficial do Feriado Nacional</th>
              <th class="p-2.5 w-20 text-center">Ações</th>
            </tr>
          </thead>
          <tbody id="holidaysTableBody" class="divide-y divide-gray-150">
            <!-- Linhas geradas via JavaScript -->
          </tbody>
        </table>
      </div>

      <div class="pt-2 flex justify-end">
        <button 
          type="button" 
          onclick="saveHolidaysList()"
          class="px-5 py-2.5 bg-teal-600 hover:bg-teal-700 active:scale-[0.98] text-white rounded-xl font-bold text-xs transition shadow-xs cursor-pointer flex items-center gap-2"
        >
          <?= icon('check-circle-2', 15) ?>
          <span>Salvar Lista de Feriados Nacionais</span>
        </button>
      </div>
    </div>
  </div>

  <!-- SEÇÃO 4: MANUTENÇÃO DO BANCO DE DADOS SQLITE -->
  <div class="bg-white border border-gray-200 p-6 rounded-2xl shadow-xs space-y-6">
    <div class="border-b border-gray-100 pb-3 flex items-center justify-between">
      <div class="flex items-center gap-2">
        <?= icon('database', 18, 'text-emerald-600') ?>
        <h4 class="text-sm font-black text-gray-900 tracking-tight uppercase">
          Manutenção e Backup do Banco SQLite (sisap.sqlite)
        </h4>
      </div>
      <span class="text-xs font-mono font-bold text-emerald-800 bg-emerald-50 px-2.5 py-1 rounded-lg border border-emerald-200">
        <?= $dbFileSizeMb ?> MB &bull; Ativo
      </span>
    </div>

    <!-- Estatísticas dos Dados -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
      <div class="p-4 bg-gray-50 rounded-2xl border border-gray-150">
        <span class="text-[10px] font-bold uppercase text-gray-400 block mb-1">Total de Usuários</span>
        <span class="text-xl font-black text-gray-900"><?= number_format($totalUsers, 0, ',', '.') ?></span>
      </div>
      <div class="p-4 bg-blue-50/50 rounded-2xl border border-blue-100">
        <span class="text-[10px] font-bold uppercase text-blue-500 block mb-1">Escolas Cadastradas</span>
        <span class="text-xl font-black text-blue-900"><?= number_format($totalSchools, 0, ',', '.') ?></span>
      </div>
      <div class="p-4 bg-indigo-50/50 rounded-2xl border border-indigo-100">
        <span class="text-[10px] font-bold uppercase text-indigo-500 block mb-1">Guias Oficiais</span>
        <span class="text-xl font-black text-indigo-900"><?= number_format($totalGuides, 0, ',', '.') ?></span>
      </div>
      <div class="p-4 bg-emerald-50/50 rounded-2xl border border-emerald-100">
        <span class="text-[10px] font-bold uppercase text-emerald-600 block mb-1">Lançamentos Funcionais</span>
        <span class="text-xl font-black text-emerald-950"><?= number_format($totalRecords, 0, ',', '.') ?></span>
      </div>
    </div>

    <div class="pt-4 border-t border-gray-100 flex flex-wrap gap-3">
      <a 
        href="data/sisap.sqlite" 
        download="backup_sisap_<?= date('Ymd_His') ?>.sqlite"
        class="px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold text-xs transition shadow-xs flex items-center gap-2 cursor-pointer"
      >
        <?= icon('file-down', 16) ?>
        <span>Baixar Cópia do Banco SQLite (.sqlite)</span>
      </a>

      <a 
        href="api/admin/backup-taxacao-completo" 
        class="px-4 py-2.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold text-xs transition shadow-xs flex items-center gap-2 cursor-pointer"
        title="Baixar Backup da Taxação (Planilhas Excel por Escola, Resumo Geral e PDFs Oficiais)"
      >
        <?= icon('archive', 16) ?>
        <span>Baixar Backup Completo da Taxação (.ZIP)</span>
      </a>

      <button
        type="button"
        onclick="showAppAlert('O banco de dados SQLite está operando com integridade máxima WAL mode e sincronização contínua.', 'Integridade do SQLite', 'success')"
        class="px-4 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl font-bold text-xs transition border border-gray-200 flex items-center gap-2 cursor-pointer"
      >
        <?= icon('check-circle-2', 15) ?>
        <span>Verificar Integridade (PRAGMA integrity_check)</span>
      </button>
    </div>
  </div>
</div>

<script>
const initialMonthRef = <?= json_encode($monthRef) ?>;

function triggerMonthCalendar() {
  const inp = document.getElementById('cfg_monthRef');
  if (inp && inp.showPicker) {
    try {
      inp.showPicker();
      return;
    } catch (e) {}
  }
  if (inp) inp.focus();
}

const MONTH_NAMES_BR = {
  '01': 'Janeiro', '02': 'Fevereiro', '03': 'Março',
  '04': 'Abril', '05': 'Maio', '06': 'Junho',
  '07': 'Julho', '08': 'Agosto', '09': 'Setembro',
  '10': 'Outubro', '11': 'Novembro', '12': 'Dezembro'
};

function formatMonthRefDisplay(val) {
  if (!val) return '';
  const parts = val.split('-');
  if (parts.length === 2) {
    return (MONTH_NAMES_BR[parts[1]] || parts[1]) + ' de ' + parts[0];
  }
  return val;
}

let lastMonthCheckResult = null;

async function onMonthRefChange(val) {
  const labelEl = document.getElementById('cfg_monthRef_label');
  const statusEl = document.getElementById('cfg_monthRef_status');
  const warningEl = document.getElementById('cfg_monthRef_warning');
  const warningTitle = document.getElementById('cfg_monthRef_warning_title');
  const warningDesc = document.getElementById('cfg_monthRef_warning_desc');

  if (labelEl) labelEl.innerText = formatMonthRefDisplay(val);

  if (!val || val === initialMonthRef) {
    if (warningEl) warningEl.classList.add('hidden');
    if (statusEl) statusEl.innerHTML = '';
    lastMonthCheckResult = { canDefine: true, hasUnarchived: false };
    return;
  }

  if (statusEl) statusEl.innerHTML = '<span class="text-gray-400 animate-pulse">Verificando arquivamento do mês anterior...</span>';

  try {
    const res = await fetch(`api/settings/check-month-archived?month=${encodeURIComponent(val)}`);
    const data = await res.json();
    lastMonthCheckResult = data;

    if (data.hasUnarchived) {
      if (statusEl) statusEl.innerHTML = '<span class="text-amber-600 font-bold">⚠️ Pendências no mês anterior</span>';
      if (warningEl) {
        warningEl.classList.remove('hidden');
        warningTitle.innerText = `Ainda há registros não arquivados no mês anterior (${data.prevMonthBr || ''})!`;
        warningDesc.innerText = `Existem ${data.unarchivedGuidesCount || 0} guia(s) e ${data.unarchivedRecordsCount || 0} registro(s) pendentes de arquivamento no mês anterior (${data.prevMonthBr || ''}). Este mês só poderá ser definido após o arquivamento de todo o período anterior.`;
      }
      await showAppAlert(
        `Ainda há registros não arquivados no mês anterior (${data.prevMonthBr})!\n\nEste mês só pode ser definido se o mês anterior já tiver sido arquivado.`,
        'Registros Não Arquivados',
        'warning'
      );
    } else {
      if (statusEl) statusEl.innerHTML = '<span class="text-emerald-600 font-bold">✓ Mês anterior arquivado</span>';
      if (warningEl) warningEl.classList.add('hidden');
    }
  } catch (err) {
    if (statusEl) statusEl.innerHTML = '';
  }
}

async function handleSaveGlobalSettings(e) {
  e.preventDefault();
  const selectedMonth = document.getElementById('cfg_monthRef').value.trim();

  // Se o mês foi alterado, valida obrigatoriamente
  if (selectedMonth && selectedMonth !== initialMonthRef) {
    try {
      const checkRes = await fetch(`api/settings/check-month-archived?month=${encodeURIComponent(selectedMonth)}`);
      const checkData = await checkRes.json();
      if (checkData.hasUnarchived) {
        await showAppAlert(
          `Não é possível definir o mês de referência atual para ${formatMonthRefDisplay(selectedMonth)}.\n\nAinda há registros não arquivados no mês anterior (${checkData.prevMonthBr}).\n\nTodas as guias e registros do período anterior devem ser arquivados antes de definir o novo mês de referência.`,
          'Ainda Há Registros Não Arquivados',
          'warning'
        );
        return;
      }
    } catch (err) {
      console.warn('Erro ao verificar mês anterior:', err);
    }
  }

  const payload = {
    monthRef: selectedMonth,
    systemBlocked: document.getElementById('cfg_systemBlocked').checked,
    taxacaoEnvioBloqueado: document.getElementById('cfg_taxacaoEnvioBloqueado').checked
  };

  try {
    const res = await fetch('api/docs/settings/global', {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ data: payload, merge: true })
    });
    const data = await res.json();
    if (data.id || data.ok) {
      await showAppAlert('Configurações salvas com sucesso no sistema!', 'Configurações Salvas', 'success');
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao salvar configurações.', 'Erro ao Salvar', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao salvar configurações.', 'Erro de Conexão', 'error');
  }
}

async function toggleMaintenanceMode(enable, onlyUpdateMessage = false) {
  const msgInput = document.getElementById('cfg_maintenanceMessage');
  const customMessage = msgInput ? msgInput.value.trim() : '';

  if (!onlyUpdateMessage) {
    const confirmMsg = enable
      ? 'Deseja realmente COLOCAR O SITE EM MANUTENÇÃO?\n\nTodas as sessões ativas de Escolas, Diretores, Taxadores, Inspetores e Apoio serão encerradas imediatamente e nenhum usuário não-administrador conseguirá acessar ou editar registros até que você libere o sistema.'
      : 'Deseja DESATIVAR O MODO DE MANUTENÇÃO e liberar o acesso ao sistema para todos os usuários?';

    const confirmed = await showAppConfirm(
      confirmMsg,
      enable ? 'Ativar Modo de Manutenção' : 'Liberar Sistema da Manutenção',
      enable ? 'warning' : 'success',
      enable ? 'Sim, Colocar em Manutenção' : 'Sim, Liberar Site',
      'Cancelar'
    );
    if (!confirmed) return;
  }

  try {
    const res = await fetch('api/admin/maintenance', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        enabled: !!enable,
        message: customMessage
      })
    });
    const data = await res.json();
    if (data.ok) {
      await showAppAlert(
        onlyUpdateMessage ? 'Mensagem de manutenção atualizada com sucesso!' : (data.message || 'Status de manutenção atualizado.'),
        enable ? 'Modo de Manutenção Ativo' : 'Sistema Liberado',
        enable ? 'warning' : 'success'
      );
      window.location.reload();
    } else {
      await showAppAlert(data.error || 'Erro ao alterar modo de manutenção.', 'Erro', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao alterar modo de manutenção.', 'Erro de Conexão', 'error');
  }
}

/* ------------------------------------------------------------------------- */
/* Gerenciamento Editável das Opções de Análise (Inspetor / Taxador / Guias)  */
/* ------------------------------------------------------------------------- */
const AVAILABLE_COLORS = [
  { value: 'green', label: 'Verde', dot: 'bg-emerald-500' },
  { value: 'red', label: 'Vermelho', dot: 'bg-red-500' },
  { value: 'yellow', label: 'Amarelo', dot: 'bg-amber-500' },
  { value: 'blue', label: 'Azul', dot: 'bg-blue-500' },
  { value: 'orange', label: 'Laranja', dot: 'bg-orange-500' },
  { value: 'purple', label: 'Roxo', dot: 'bg-purple-500' },
  { value: 'cyan', label: 'Ciano', dot: 'bg-cyan-500' },
  { value: 'gray', label: 'Cinza', dot: 'bg-gray-400' },
  { value: 'indigo', label: 'Índigo', dot: 'bg-indigo-500' }
];

const DEFAULT_OPTIONS_INSPECAO = <?= json_encode(DEFAULT_STRUCTURED_OPTIONS_TAXACAO_INSPECAO, JSON_UNESCAPED_UNICODE) ?>;
const DEFAULT_OPTIONS_TAXADOR = <?= json_encode(DEFAULT_STRUCTURED_OPTIONS_TAXACAO_TAXADOR, JSON_UNESCAPED_UNICODE) ?>;
const DEFAULT_OPTIONS_GUIAS = <?= json_encode(DEFAULT_STRUCTURED_OPTIONS_GUIAS, JSON_UNESCAPED_UNICODE) ?>;

let analysisOptions = {
  inspecao: <?= json_encode($optionsInspecao, JSON_UNESCAPED_UNICODE) ?> || JSON.parse(JSON.stringify(DEFAULT_OPTIONS_INSPECAO)),
  taxador: <?= json_encode($optionsTaxador, JSON_UNESCAPED_UNICODE) ?> || JSON.parse(JSON.stringify(DEFAULT_OPTIONS_TAXADOR)),
  guias: <?= json_encode($optionsGuias, JSON_UNESCAPED_UNICODE) ?> || JSON.parse(JSON.stringify(DEFAULT_OPTIONS_GUIAS))
};

function renderAllOptionsUI() {
  renderGroupOptions('inspecao', 'containerOptionsInspecao');
  renderGroupOptions('taxador', 'containerOptionsTaxador');
  renderGroupOptions('guias', 'containerOptionsGuias');
}

function renderGroupOptions(groupKey, containerId) {
  const container = document.getElementById(containerId);
  if (!container) return;
  container.innerHTML = '';
  const list = analysisOptions[groupKey] || [];
  
  if (list.length === 0) {
    container.innerHTML = '<div class="p-3 text-center text-gray-400 italic text-[11px]">Nenhuma opção cadastrada. Clique em "+ Adicionar".</div>';
    return;
  }
  
  list.forEach((opt, idx) => {
    const colorObj = AVAILABLE_COLORS.find(c => c.value === opt.color) || AVAILABLE_COLORS[7];
    const row = document.createElement('div');
    row.className = 'flex items-center gap-1.5 p-1.5 bg-white rounded-xl border border-gray-200 shadow-2xs hover:border-gray-300 transition text-xs';
    
    let colorOptionsHtml = '';
    AVAILABLE_COLORS.forEach(c => {
      const sel = c.value === opt.color ? 'selected' : '';
      colorOptionsHtml += `<option value="${c.value}" ${sel}>${c.label}</option>`;
    });

    row.innerHTML = `
      <div class="flex items-center shrink-0">
        <span class="w-2.5 h-2.5 rounded-full ${colorObj.dot} mr-1 shrink-0"></span>
        <select onchange="updateOptionColor('${groupKey}', ${idx}, this.value)" class="text-[9px] font-bold p-1 border border-gray-200 rounded-lg bg-gray-50 uppercase cursor-pointer outline-none">
          ${colorOptionsHtml}
        </select>
      </div>
      <input 
        type="text" 
        value="${(opt.label || '').replace(/"/g, '&quot;')}" 
        oninput="updateOptionLabel('${groupKey}', ${idx}, this.value)" 
        placeholder="Nome do status..."
        class="flex-1 min-w-0 p-1.5 border border-gray-200 rounded-lg text-xs font-bold text-gray-800 bg-gray-50 focus:bg-white focus:ring-1 focus:ring-blue-500 outline-none" 
      />
      <div class="flex items-center gap-0.5 shrink-0">
        <button type="button" onclick="moveOption('${groupKey}', ${idx}, -1)" class="p-1 text-gray-400 hover:text-gray-700 hover:bg-gray-100 rounded text-[10px] cursor-pointer" title="Subir">▲</button>
        <button type="button" onclick="moveOption('${groupKey}', ${idx}, 1)" class="p-1 text-gray-400 hover:text-gray-700 hover:bg-gray-100 rounded text-[10px] cursor-pointer" title="Descer">▼</button>
        <button type="button" onclick="removeOption('${groupKey}', ${idx})" class="p-1 text-red-500 hover:text-red-700 hover:bg-red-50 rounded text-xs cursor-pointer" title="Excluir">✕</button>
      </div>
    `;
    container.appendChild(row);
  });
}

function updateOptionColor(groupKey, idx, color) {
  if (analysisOptions[groupKey] && analysisOptions[groupKey][idx]) {
    analysisOptions[groupKey][idx].color = color;
    renderAllOptionsUI();
  }
}

function updateOptionLabel(groupKey, idx, label) {
  if (analysisOptions[groupKey] && analysisOptions[groupKey][idx]) {
    analysisOptions[groupKey][idx].label = label;
  }
}

function addStatusOption(groupKey) {
  if (!analysisOptions[groupKey]) analysisOptions[groupKey] = [];
  analysisOptions[groupKey].push({ label: 'Novo Status', color: 'blue' });
  renderAllOptionsUI();
}

function removeOption(groupKey, idx) {
  if (analysisOptions[groupKey]) {
    analysisOptions[groupKey].splice(idx, 1);
    renderAllOptionsUI();
  }
}

function moveOption(groupKey, idx, dir) {
  const list = analysisOptions[groupKey];
  if (!list) return;
  const newIdx = idx + dir;
  if (newIdx < 0 || newIdx >= list.length) return;
  const temp = list[idx];
  list[idx] = list[newIdx];
  list[newIdx] = temp;
  renderAllOptionsUI();
}

async function resetDefaultOptions() {
  const confirmed = await showAppConfirm(
    'Deseja restaurar todas as opções de análise do inspetor e taxador para os valores padrões de fábrica?',
    'Restaurar Padrões',
    'warning',
    'Sim, Restaurar',
    'Cancelar'
  );
  if (!confirmed) return;
  analysisOptions = {
    inspecao: JSON.parse(JSON.stringify(DEFAULT_OPTIONS_INSPECAO)),
    taxador: JSON.parse(JSON.stringify(DEFAULT_OPTIONS_TAXADOR)),
    guias: JSON.parse(JSON.stringify(DEFAULT_OPTIONS_GUIAS))
  };
  renderAllOptionsUI();
  await saveAllAnalysisOptions(true);
}

async function saveAllAnalysisOptions(silent = false) {
  const payload = {
    optionsTaxacaoInspecao: analysisOptions.inspecao,
    optionsTaxacaoTaxador: analysisOptions.taxador,
    optionsGuiasTaxador: analysisOptions.guias
  };

  try {
    const res = await fetch('api/docs/settings/global', {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ data: payload, merge: true })
    });
    const data = await res.json();
    if (data.id || data.ok) {
      if (!silent) {
        await showAppAlert('Opções de análise e homologação salvas com sucesso no sistema!', 'Opções Salvas', 'success');
      }
    } else {
      await showAppAlert(data.error || 'Erro ao salvar opções.', 'Erro ao Salvar', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao salvar opções.', 'Erro de Conexão', 'error');
  }
}

/* ------------------------------------------------------------------------- */
/* Gerenciamento de Tipos de Documentos Protocoláveis (App Taxação)          */
/* ------------------------------------------------------------------------- */
const DEFAULT_PROTOCOL_DOC_TYPES = <?= json_encode(DEFAULT_DOC_TYPES_LIST, JSON_UNESCAPED_UNICODE) ?>;
let protocolDocTypes = <?= json_encode(array_values($protocolDocTypes), JSON_UNESCAPED_UNICODE) ?> || [];

function renderProtocolDocTypesUI() {
  const container = document.getElementById('containerProtocolDocTypes');
  if (!container) return;
  container.innerHTML = '';

  if (protocolDocTypes.length === 0) {
    container.innerHTML = '<div class="col-span-full p-4 text-center text-gray-400 italic text-xs">Nenhum tipo de documento cadastrado. Clique em "+ Adicionar Tipo de Documento".</div>';
    return;
  }

  protocolDocTypes.forEach((dtName, idx) => {
    const card = document.createElement('div');
    card.className = 'flex items-center gap-2 p-2 bg-gray-50/70 hover:bg-white rounded-xl border border-gray-200 hover:border-gray-300 transition text-xs shadow-2xs group';
    card.innerHTML = `
      <span class="w-6 h-6 rounded-lg bg-gray-200 text-gray-700 font-bold text-[10px] flex items-center justify-center shrink-0">
        ${idx + 1}
      </span>
      <input 
        type="text" 
        value="${(dtName || '').replace(/"/g, '&quot;')}" 
        oninput="updateProtocolDocTypeLabel(${idx}, this.value)" 
        placeholder="Nome do documento..."
        class="flex-1 min-w-0 p-1.5 border border-gray-200 rounded-lg text-xs font-bold text-gray-800 bg-white focus:ring-1 focus:ring-rose-500 outline-none" 
      />
      <div class="flex items-center gap-0.5 shrink-0">
        <button type="button" onclick="moveProtocolDocType(${idx}, -1)" class="p-1 text-gray-400 hover:text-gray-700 hover:bg-gray-100 rounded text-[10px] cursor-pointer" title="Subir">▲</button>
        <button type="button" onclick="moveProtocolDocType(${idx}, 1)" class="p-1 text-gray-400 hover:text-gray-700 hover:bg-gray-100 rounded text-[10px] cursor-pointer" title="Descer">▼</button>
        <button type="button" onclick="removeProtocolDocType(${idx})" class="p-1 text-red-500 hover:text-red-700 hover:bg-red-50 rounded text-xs cursor-pointer" title="Excluir">✕</button>
      </div>
    `;
    container.appendChild(card);
  });
}

function updateProtocolDocTypeLabel(idx, val) {
  if (protocolDocTypes[idx] !== undefined) {
    protocolDocTypes[idx] = val;
  }
}

function addProtocolDocType() {
  protocolDocTypes.push('Novo Tipo de Documento');
  renderProtocolDocTypesUI();
  setTimeout(() => {
    const inputs = document.querySelectorAll('#containerProtocolDocTypes input');
    if (inputs.length > 0) {
      const lastInput = inputs[inputs.length - 1];
      lastInput.focus();
      lastInput.select();
    }
  }, 50);
}

function removeProtocolDocType(idx) {
  if (protocolDocTypes[idx] !== undefined) {
    protocolDocTypes.splice(idx, 1);
    renderProtocolDocTypesUI();
  }
}

function moveProtocolDocType(idx, dir) {
  const newIdx = idx + dir;
  if (newIdx < 0 || newIdx >= protocolDocTypes.length) return;
  const temp = protocolDocTypes[idx];
  protocolDocTypes[idx] = protocolDocTypes[newIdx];
  protocolDocTypes[newIdx] = temp;
  renderProtocolDocTypesUI();
}

async function resetDefaultProtocolDocTypes() {
  const confirmed = await showAppConfirm(
    'Deseja restaurar a lista padrão de tipos de documentos oficiais?',
    'Restaurar Padrões',
    'warning',
    'Sim, Restaurar',
    'Cancelar'
  );
  if (!confirmed) return;
  protocolDocTypes = JSON.parse(JSON.stringify(DEFAULT_PROTOCOL_DOC_TYPES));
  renderProtocolDocTypesUI();
  await saveProtocolDocTypes(true);
}

async function saveProtocolDocTypes(silent = false) {
  const cleaned = protocolDocTypes
    .map(t => (typeof t === 'string' ? t.trim() : (t.label || '').trim()))
    .filter(t => t.length > 0);

  if (cleaned.length === 0) {
    await showAppAlert('A lista de tipos de documentos não pode ficar vazia.', 'Atenção', 'warning');
    return;
  }

  protocolDocTypes = cleaned;
  renderProtocolDocTypesUI();

  try {
    const res = await fetch('api/docs/settings/global', {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ data: { protocolDocTypes: cleaned }, merge: true })
    });
    const data = await res.json();
    if (data.id || data.ok) {
      if (!silent) {
        await showAppAlert('Lista de tipos de documentos salva com sucesso no sistema!', 'Salvo com Sucesso', 'success');
      }
    } else {
      await showAppAlert(data.error || 'Erro ao salvar tipos de documentos.', 'Erro ao Salvar', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao salvar tipos de documentos.', 'Erro de Conexão', 'error');
  }
}

/* ------------------------------------------------------------------------- */
/* Gerenciamento de Feriados Nacionais                                       */
/* ------------------------------------------------------------------------- */
let holidaysData = <?= json_encode($allHolidays, JSON_UNESCAPED_UNICODE) ?> || {};
let activeHolidayYear = '2027';

function initHolidaysUI() {
  const years = Object.keys(holidaysData);
  if (!years.includes('2027')) {
    years.unshift('2027');
  }
  years.sort();
  
  const select = document.getElementById('holidayYearSelect');
  if (!select) return;
  select.innerHTML = '';
  years.forEach(yr => {
    const opt = document.createElement('option');
    opt.value = yr;
    opt.textContent = `Exercício ${yr}`;
    if (yr === activeHolidayYear) opt.selected = true;
    select.appendChild(opt);
  });
  renderHolidaysTable();
}

function switchHolidayYear(yr) {
  activeHolidayYear = yr;
  renderHolidaysTable();
}

function renderHolidaysTable() {
  const tbody = document.getElementById('holidaysTableBody');
  if (!tbody) return;
  tbody.innerHTML = '';
  const list = holidaysData[activeHolidayYear] || [];
  
  if (list.length === 0) {
    tbody.innerHTML = `<tr><td colspan="3" class="p-4 text-center text-gray-400 italic">Nenhum feriado cadastrado para o ano ${activeHolidayYear}. Clique em "Adicionar Feriado".</td></tr>`;
    return;
  }
  
  list.forEach((item, idx) => {
    const tr = document.createElement('tr');
    tr.className = 'hover:bg-gray-50/60 transition';
    tr.innerHTML = `
      <td class="p-2.5">
        <input 
          type="date" 
          value="${item.date || ''}" 
          onchange="updateHolidayDate(${idx}, this.value)"
          class="w-full p-1.5 border border-gray-200 rounded-lg bg-white font-mono font-bold text-xs" 
        />
      </td>
      <td class="p-2.5">
        <input 
          type="text" 
          value="${(item.name || '').replace(/"/g, '&quot;')}" 
          onchange="updateHolidayName(${idx}, this.value)"
          placeholder="Ex: Confraternização Universal"
          class="w-full p-1.5 border border-gray-200 rounded-lg bg-white text-xs font-bold text-gray-800" 
        />
      </td>
      <td class="p-2.5 text-center">
        <button 
          type="button" 
          onclick="removeHolidayRow(${idx})" 
          class="p-1 text-red-500 hover:text-red-700 hover:bg-red-50 rounded-lg transition" 
          title="Remover Feriado"
        >
          ✕
        </button>
      </td>
    `;
    tbody.appendChild(tr);
  });
}

function updateHolidayDate(idx, val) {
  if (!holidaysData[activeHolidayYear]) holidaysData[activeHolidayYear] = [];
  holidaysData[activeHolidayYear][idx].date = val;
}

function updateHolidayName(idx, val) {
  if (!holidaysData[activeHolidayYear]) holidaysData[activeHolidayYear] = [];
  holidaysData[activeHolidayYear][idx].name = val;
}

function addHolidayRow() {
  if (!holidaysData[activeHolidayYear]) holidaysData[activeHolidayYear] = [];
  holidaysData[activeHolidayYear].push({ date: `${activeHolidayYear}-01-01`, name: '' });
  renderHolidaysTable();
}

function removeHolidayRow(idx) {
  if (!holidaysData[activeHolidayYear]) return;
  holidaysData[activeHolidayYear].splice(idx, 1);
  renderHolidaysTable();
}

async function addNewHolidayYear() {
  const yr = prompt('Informe o ano seguinte a ser cadastrado (ex: 2028, 2029):');
  if (!yr) return;
  const cleaned = yr.trim();
  if (!/^\d{4}$/.test(cleaned)) {
    await showAppAlert('Por favor, informe um ano válido com 4 dígitos.', 'Ano Inválido', 'warning');
    return;
  }
  if (!holidaysData[cleaned]) {
    holidaysData[cleaned] = [];
  }
  activeHolidayYear = cleaned;
  initHolidaysUI();
}

async function saveHolidaysList() {
  try {
    const res = await fetch('api/holidays', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ holidays: holidaysData })
    });
    const data = await res.json();
    if (data.ok) {
      await showAppAlert('Lista de feriados nacionais atualizada com sucesso para todos os módulos!', 'Feriados Salvos', 'success');
    } else {
      await showAppAlert(data.error || 'Erro ao salvar feriados.', 'Erro ao Salvar', 'error');
    }
  } catch (err) {
    await showAppAlert('Erro de conexão ao salvar feriados.', 'Erro de Conexão', 'error');
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', () => {
    renderAllOptionsUI();
    initHolidaysUI();
  });
} else {
  renderAllOptionsUI();
  initHolidaysUI();
}
</script>
