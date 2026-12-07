<?php
/**
 * SISAP - Easy PDF (PHP)
 * Ferramenta Oficial de Manipulação e Otimização de Documentos PDF da SRE
 */

require_once __DIR__ . '/../includes/icons.php';
require_once __DIR__ . '/../lib/auth.php';

$currentUser = getAuthenticatedUser();
if (!$currentUser) {
    header('Location: index.php?view=login');
    exit;
}
?>

<div class="max-w-5xl mx-auto p-4 sm:p-8 w-full">

  <div class="flex items-center gap-3 mb-8">
    <a href="index.php?view=home" class="p-2.5 bg-white border border-gray-200 rounded-2xl text-gray-500 hover:text-blue-600 transition shadow-2xs">
      <?= icon('chevron-left', 20) ?>
    </a>
    <div>
      <h1 class="text-2xl sm:text-3xl font-black text-gray-900 tracking-tight flex items-center gap-2.5">
        <?= icon('file-down', 26) ?>
        <span>Easy PDF &bull; Ferramenta Documental</span>
      </h1>
      <p class="text-xs text-gray-500 font-medium">Manipulação de arquivos PDF da pasta funcional e relatórios do SISAP</p>
    </div>
  </div>

  <div class="bg-white rounded-3xl border border-gray-200 p-8 shadow-sm text-center max-w-2xl mx-auto">
    <div class="w-16 h-16 bg-blue-50 text-blue-600 rounded-3xl flex items-center justify-center mx-auto mb-4">
      <?= icon('file-spreadsheet', 32) ?>
    </div>
    <h3 class="text-lg font-black text-gray-900 mb-2">Central Easy PDF SISAP</h3>
    <p class="text-xs text-gray-500 leading-relaxed max-w-md mx-auto mb-6">
      Utilize o módulo de visualização do App Taxação para analisar, visualizar páginas em alta definição e aplicar selos físicos com código de validação e QR Code.
    </p>

    <div class="flex justify-center gap-3">
      <a href="index.php?view=taxacao" class="px-5 py-2.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold text-xs shadow-xs transition flex items-center gap-2">
        <?= icon('currency-real', 16) ?>
        <span>Acessar App Taxação</span>
      </a>
      <a href="index.php?view=home" class="px-5 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl font-bold text-xs transition">
        Voltar ao Portal
      </a>
    </div>
  </div>

</div>
