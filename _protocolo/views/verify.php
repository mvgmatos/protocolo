<?php
/**
 * SISAP - Certificado Público de Validação de Autenticidade Digital (PHP)
 */

require_once __DIR__ . '/../includes/icons.php';
require_once __DIR__ . '/../lib/db.php';

$verifyId = trim($_GET['verify'] ?? '');
$guide = null;
$isEscala = false;
$escalaConfig = null;

if ($verifyId) {
    if (str_starts_with($verifyId, 'escala_')) {
        $isEscala = true;
        $parts = explode('_', $verifyId);
        $sc = $parts[1] ?? '';
        $yr = $parts[2] ?? '2027';
        $escalaConfig = getEscalaConfig($sc, $yr);
        $school = getSchool($sc) ?? ['name' => "Escola $sc", 'code' => $sc];
        $isSigned = !empty($escalaConfig['signature']);
        $sig = $escalaConfig['signature'] ?? [];
        $verificationHash = strtoupper(substr(md5($sc . $yr . ($sig['date'] ?? '')), 0, 8));
        $verificationCode = 'SISAP-ESC-' . $sc . '-' . $verificationHash;
    } else {
        $gDoc = getDocument('guides', $verifyId);
        if ($gDoc) {
            $guide = $gDoc['data'] ?? [];
            $guide['id'] = $verifyId;
        }
        $isSigned = !empty($guide['signature']);
        $sig = $guide['signature'] ?? [];
        $school = $guide['school'] ?? [];
        $verificationHash = strtoupper(substr(md5(($guide['id'] ?? '') . ($sig['date'] ?? '')), 0, 8));
        $verificationCode = 'SISAP-' . strtoupper(substr($guide['id'] ?? '00000000', 0, 8)) . '-' . $verificationHash;
    }
}
?>

<div class="min-h-[80vh] flex items-center justify-center p-4">
  <div class="bg-white rounded-3xl border border-gray-200 shadow-xl max-w-xl w-full p-6 sm:p-8 text-center space-y-6">
    
    <div class="flex items-center justify-center gap-3 border-b border-gray-150 pb-4">
      <div class="w-14 h-14 bg-white p-1 rounded-xl border border-gray-200 flex items-center justify-center shrink-0">
        <img src="brasao_mg.jpg" alt="Brasão MG" class="w-full h-full object-contain" />
      </div>
      <div class="text-left">
        <h2 class="text-xs font-black uppercase text-gray-400 tracking-wider">Estado de Minas Gerais</h2>
        <h3 class="text-sm font-black text-gray-900 leading-tight">Secretaria de Estado de Educação</h3>
        <p class="text-[11px] font-bold text-gray-600">SRE Januária &bull; SISAP Digital</p>
      </div>
    </div>

    <?php if (($guide || $isEscala) && $isSigned): ?>
      <div class="w-16 h-16 bg-emerald-50 text-emerald-600 rounded-3xl flex items-center justify-center mx-auto shadow-sm">
        <?= icon('shield-check', 36) ?>
      </div>

      <div>
        <span class="inline-block px-3 py-1 rounded-full bg-emerald-100 text-emerald-900 font-black uppercase text-xs tracking-wider border border-emerald-300">
          Documento Autêntico e Homologado
        </span>
        <h2 class="text-xl font-black text-gray-900 mt-2">Certificado de Assinatura Digital</h2>
        <p class="text-xs text-gray-500 font-medium mt-1">Este documento foi emitido e assinado eletronicamente com validade jurídica oficial.</p>
      </div>

      <div class="bg-gray-50 rounded-2xl p-4 text-xs text-left space-y-2.5 border border-gray-200">
        <div class="flex justify-between border-b border-gray-200 pb-1.5">
          <span class="font-bold text-gray-500">Documento:</span>
          <?php if ($isEscala): ?>
            <span class="font-black text-gray-900">Escala de Férias Regulamentares (Exercício <?= htmlspecialchars($yr) ?>)</span>
          <?php else: ?>
            <span class="font-black text-gray-900">Guia de Ocorrência Nº <?= htmlspecialchars($guide['number'] ?? '01') ?> (<?= htmlspecialchars($guide['type'] ?? '') ?>)</span>
          <?php endif; ?>
        </div>
        <div class="flex justify-between border-b border-gray-200 pb-1.5">
          <span class="font-bold text-gray-500"><?= $isEscala ? 'Ano de Fruição:' : 'Mês de Referência:' ?></span>
          <span class="font-mono font-bold text-blue-700"><?= htmlspecialchars($isEscala ? $yr : ($guide['monthRef'] ?? '—')) ?></span>
        </div>
        <div class="flex justify-between border-b border-gray-200 pb-1.5">
          <span class="font-bold text-gray-500">Escola:</span>
          <span class="font-bold text-gray-900"><?= htmlspecialchars($school['name'] ?? '—') ?></span>
        </div>
        <div class="flex justify-between border-b border-gray-200 pb-1.5">
          <span class="font-bold text-gray-500">Assinado por:</span>
          <span class="font-black text-gray-900"><?= htmlspecialchars($sig['userName'] ?? 'Diretor') ?> (<?= htmlspecialchars($sig['role'] ?? 'Diretor') ?>)</span>
        </div>
        <div class="flex justify-between border-b border-gray-200 pb-1.5">
          <span class="font-bold text-gray-500">Data da Assinatura:</span>
          <span class="font-mono font-bold text-gray-800"><?= htmlspecialchars($sig['date'] ?? '—') ?></span>
        </div>
        <div class="flex justify-between pt-1">
          <span class="font-bold text-gray-500">Código de Validação:</span>
          <span class="font-mono font-black text-gray-900"><?= htmlspecialchars($verificationCode) ?></span>
        </div>
      </div>

    <?php elseif (($guide || $isEscala) && !$isSigned): ?>
      <div class="w-16 h-16 bg-amber-50 text-amber-600 rounded-3xl flex items-center justify-center mx-auto">
        <?= icon('alert-triangle', 36) ?>
      </div>
      <div>
        <span class="inline-block px-3 py-1 rounded-full bg-amber-100 text-amber-900 font-black uppercase text-xs tracking-wider border border-amber-300">
          Documento Pendente de Assinatura
        </span>
        <h2 class="text-xl font-black text-gray-900 mt-2">Documento Não Homologado</h2>
        <p class="text-xs text-gray-500 font-medium mt-1">Este documento foi registrado pela escola, mas ainda aguarda a assinatura digital do Diretor Escolar.</p>
      </div>

    <?php else: ?>
      <div class="w-16 h-16 bg-red-50 text-red-600 rounded-3xl flex items-center justify-center mx-auto">
        <?= icon('x-circle', 36) ?>
      </div>
      <div>
        <h2 class="text-xl font-black text-red-700">Documento Não Localizado</h2>
        <p class="text-xs text-gray-500 font-medium mt-1">O código de validação fornecido não corresponde a nenhuma Guia de Ocorrência registrada no SISAP.</p>
      </div>
    <?php endif; ?>

    <div class="pt-4 border-t border-gray-150">
      <a href="index.php" class="inline-block px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold text-xs shadow-xs transition">
        Acessar Portal SISAP Digital
      </a>
    </div>

  </div>
</div>
