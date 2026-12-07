<?php
/**
 * SISAP - Impressão Oficial e Exportação A3 Paisagem (PHP)
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

if (isMaintenanceMode()) {
    $maintUser = getAuthenticatedUser();
    if (!$maintUser || ($maintUser['role'] ?? '') !== 'Administrador') {
        http_response_code(503);
        header('X-SISAP-Maintenance: 1');
        echo '<p style="font-family:sans-serif;padding:20px;">Sistema em manutenção programada. Acesso restrito a administradores.</p>';
        exit;
    }
}

$guideType = trim($_GET['type'] ?? '');
$schoolCode = trim($_GET['school'] ?? '');
$monthRef = trim($_GET['month'] ?? '');

$guide = null;
if ($guideType && $schoolCode) {
    $guidesDocs = listDocuments('guides');
    foreach ($guidesDocs as $gDoc) {
        $g = $gDoc['data'] ?? [];
        $gSchool = strval($g['schoolCode'] ?? ($g['school']['code'] ?? ''));
        if (($g['type'] ?? '') === $guideType && $gSchool === strval($schoolCode)) {
            if (!$monthRef || ($g['monthRef'] ?? '') === $monthRef) {
                $guide = $g;
                $guide['id'] = $gDoc['id'];
                break;
            }
        }
    }
}

if (!$guide) {
    echo '<p style="font-family:sans-serif;padding:20px;">Guia não localizada para exportação.</p>';
    exit;
}

$school = getSchool($schoolCode) ?? ($guide['school'] ?? []);
$records = $guide['records'] ?? [];
$pdfScriptDir = dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$pdfBasePath = rtrim(str_replace('\\', '/', $pdfScriptDir), '/');
$pdfScheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') ? 'https' : 'http';
$pdfHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
$guideVerificationUrl = $pdfScheme . '://' . $pdfHost . $pdfBasePath . '/?verify=' . urlencode($guide['id']);
$verificationHash = strtoupper(substr(md5($guide['id'] . ($guide['signature']['date'] ?? '')), 0, 8));
$verificationCode = 'SISAP-' . strtoupper(substr($guide['id'], 0, 8)) . '-' . $verificationHash;

function formatMaspA3($masp) {
    $d = preg_replace('/\D/', '', (string)$masp);
    if (strlen($d) === 8) {
        return substr($d, 0, 1) . '.' . substr($d, 1, 3) . '.' . substr($d, 4, 3) . '-' . substr($d, 7);
    } elseif (strlen($d) === 7) {
        return substr($d, 0, 3) . '.' . substr($d, 3, 3) . '-' . substr($d, 6);
    }
    return $masp;
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <title>Guia de Ocorrência Nº <?= htmlspecialchars($guide['number'] ?? '01') ?> - Impressão Oficial</title>
  <link rel="stylesheet" href="../assets/css/app.css">
  <style>
    @page {
      size: landscape;
      margin: 4mm 5mm 9mm 5mm;
      @bottom-right {
        content: "Página " counter(page) " de " counter(pages);
        font-family: Arial, Helvetica, sans-serif;
        font-size: 8.5pt;
        font-weight: bold;
        color: #111827;
      }
    }
    html, body {
      background: white !important;
      color: black !important;
      font-family: Arial, Helvetica, sans-serif !important;
      margin: 0 !important;
      padding: 0 !important;
      width: 100% !important;
      font-size: 11px !important;
      -webkit-print-color-adjust: exact !important;
      print-color-adjust: exact !important;
    }
    table {
      width: 100% !important;
      border-collapse: collapse !important;
      page-break-inside: auto;
    }
    tr {
      page-break-inside: avoid;
    }
    thead {
      display: table-header-group;
    }
    table, th, td {
      border-color: #111827 !important;
    }
  </style>
</head>
<body class="p-0 m-0 bg-white" onload="window.print()">

  <div class="w-full bg-white p-0 m-0">
    <!-- Header Image/Logo -->
    <div class="flex items-start justify-between border-b-2 border-gray-900 pb-3 mb-2">
      <div class="flex items-start gap-3">
        <div class="w-16 h-16 bg-white shrink-0 -mt-1 flex items-center justify-center">
          <img src="../brasao_mg.jpg" alt="Brasão MG" class="w-full h-full object-contain" />
        </div>
        <div class="flex flex-col pt-0.5">
          <h1 class="text-[13px] font-black uppercase text-gray-900 leading-tight">Estado de Minas Gerais</h1>
          <h2 class="text-[11px] font-bold uppercase text-gray-800 leading-tight">Secretaria de Estado de Educação</h2>
          <h3 class="text-[11px] font-bold uppercase text-gray-600 leading-tight">SRE DE JANUÁRIA - SISAP</h3>
        </div>
      </div>

      <div class="text-center px-4 flex-1">
        <h2 class="text-[23px] font-black uppercase tracking-tight text-gray-900 leading-none">
          Guia de Ocorrência Nº <?= htmlspecialchars($guide['number'] ?? '01') ?>
        </h2>
        <p class="text-[9px] font-bold text-gray-600 mt-1 uppercase tracking-[0.3em]">
          (DA ESCOLA PARA A SRE)
        </p>
      </div>

      <div class="text-right flex flex-col gap-0.5">
        <div class="text-[10px] font-bold text-gray-700 uppercase">
          <p class="bg-white px-2 py-0.5 border border-gray-900 rounded-xs text-[11px]">
            Mês/Ano Ref: <span class="text-gray-900 font-black"><?= htmlspecialchars($guide['monthRef']) ?></span>
          </p>
          <p class="mt-1 text-[11px] print:hidden" style="display:none;">Página: 01 de 01</p>
        </div>
      </div>
    </div>

    <!-- Identificação da Escola -->
    <div class="mb-2 text-[13px] font-black uppercase bg-gray-50 px-3 py-1.5 border border-gray-300">
      ESCOLA: <?= htmlspecialchars($school['name']) ?> | CÓDIGO: <?= htmlspecialchars($school['code']) ?> | MUNICÍPIO: <?= htmlspecialchars($school['municipality']) ?>
    </div>

    <p class="text-[11px] italic text-gray-600 mb-2">
      Encaminhamos a Guia de Ocorrência de <?= htmlspecialchars($guide['type']) ?>, com as informações abaixo relacionadas, para inclusão no SISAP.
    </p>

    <!-- Tabela 14 Colunas -->
    <table class="w-full border-collapse border border-gray-400 text-[11px]">
      <thead>
        <tr class="bg-gray-100 font-black uppercase text-center">
          <th class="border border-gray-400 py-1 px-2 w-[100px]">MASP</th>
          <th class="border border-gray-400 py-1 px-1 w-[32px]">ADM</th>
          <th class="border border-gray-400 py-1 px-2 w-[280px] text-left">NOME</th>
          <th class="border border-gray-400 py-1 px-1 w-[60px]">CARGO</th>
          <th class="border border-gray-400 p-0 w-[80px]">
            <div class="py-0.5 border-b border-gray-400">CÓD.SIT</div>
            <div class="flex text-[9px]">
              <span class="flex-1 border-r border-gray-400">EXE</span>
              <span class="flex-1">AFA</span>
            </div>
          </th>
          <th class="border border-gray-400 py-1 px-2 text-left">INFORMAÇÕES</th>
          <th class="border border-gray-400 py-1 px-2 w-[180px] text-left">OBS.</th>
          <th class="border border-gray-400 py-1 px-2 w-[120px]">INSERIDO POR</th>
          <th class="border border-gray-400 py-1 px-2 w-[110px]">AÇÕES</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($records as $r): 
          $masp = formatMaspA3($r['masp'] ?? '');
          $adm = $r['adm'] ?? '01';
          $nome = mb_strtoupper($r['nome'] ?? '');
          $cargo = mb_strtoupper($r['cargo'] ?? '');
          $exe = $r['codSitExe'] ?? '';
          $afa = $r['codSitAfa'] ?? '';
          $infoText = $r['informacoesText'] ?? '';
          $obs = $r['obs'] ?? '';
          $insertedBy = $r['insertedBy'] ?? '';
          $inclusionDate = $r['inclusionDate'] ?? '';
          $editedBy = $r['editedBy'] ?? '';
          $editDate = $r['editDate'] ?? '';
          $status = $r['status'] ?? '';
        ?>
        <tr class="text-center font-medium">
          <td class="border border-gray-400 py-1 px-1.5 font-mono font-bold"><?= htmlspecialchars($masp) ?></td>
          <td class="border border-gray-400 py-1 px-1 font-bold"><?= htmlspecialchars($adm) ?></td>
          <td class="border border-gray-400 py-1 px-2 text-left font-bold uppercase"><?= htmlspecialchars($nome) ?></td>
          <td class="border border-gray-400 py-1 px-1 font-bold"><?= htmlspecialchars($cargo) ?></td>
          <td class="border border-gray-400 p-0">
            <div class="flex h-full font-bold">
              <div class="flex-1 border-r border-gray-400 py-1"><?= htmlspecialchars($exe) ?></div>
              <div class="flex-1 py-1"><?= htmlspecialchars($afa) ?></div>
            </div>
          </td>
          <td class="border border-gray-400 py-1 px-2 text-left leading-relaxed">
            <p class="whitespace-pre-wrap font-medium text-gray-900 mb-1"><?= htmlspecialchars($infoText) ?></p>
            <?php 
              $infoTable = $r['informacoesTable'] ?? [];
              $isCargaGuide = in_array($guide['type'] ?? '', ['Contratações', 'Alteração de Carga horária', 'Movimentações']);
              if ($isCargaGuide && !empty($infoTable)):
                $isSubAdm = false;
                $upperCargo = mb_strtoupper($cargo);
                if (str_contains($upperCargo, 'ATB') || str_contains($upperCargo, 'ASB') || str_contains($upperCargo, 'AEB') || $upperCargo === 'ANEA' || str_contains($upperCargo, 'EEB') || str_contains($upperCargo, 'ANEID')) {
                  $isSubAdm = true;
                } else {
                  $hasModMat = false;
                  foreach ($infoTable as $st) {
                    if (!empty($st['modalidade']) || !empty($st['materia'])) {
                      $hasModMat = true;
                      break;
                    }
                  }
                  if (!$hasModMat) $isSubAdm = true;
                }
                $hasAejCols = (!empty($r['cargaHorariaData']['aejHoras']) && floatval($r['cargaHorariaData']['aejHoras']) > 0)
                           || (!empty($r['cargaHorariaData']['ecAejHoras']) && floatval($r['cargaHorariaData']['ecAejHoras']) > 0);
                if (!$hasAejCols) {
                  foreach ($infoTable as $st) {
                    if (!empty($st['classif']) || !empty($st['ident'])) {
                      $hasAejCols = true;
                      break;
                    }
                  }
                }
            ?>
              <?php if ($isSubAdm): ?>
                <table class="w-full border-collapse border border-gray-400 text-[9px] mt-1 leading-tight">
                  <thead>
                    <tr class="bg-gray-100 font-bold text-center">
                      <th class="border border-gray-400 py-0.5 px-1">Tipo</th>
                      <th class="border border-gray-400 py-0.5 px-1">Nível</th>
                      <th class="border border-gray-400 py-0.5 px-1">Horas</th>
                      <th class="border border-gray-400 py-0.5 px-1">Turno</th>
                      <?php if ($hasAejCols): ?>
                        <th class="border border-gray-400 py-0.5 px-1">Classif.</th>
                        <th class="border border-gray-400 py-0.5 px-1">Ident.</th>
                      <?php endif; ?>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($infoTable as $sub): ?>
                      <tr class="text-center font-medium">
                        <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['tipo'] ?? '') ?></td>
                        <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['nivel'] ?? '') ?></td>
                        <td class="border border-gray-400 py-0.5 px-1 font-bold"><?= htmlspecialchars($sub['aulas'] ?? '') ?></td>
                        <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['turno'] ?? '') ?></td>
                        <?php if ($hasAejCols): ?>
                          <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['classif'] ?? '') ?></td>
                          <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['ident'] ?? '') ?></td>
                        <?php endif; ?>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              <?php else: ?>
                <table class="w-full border-collapse border border-gray-400 text-[9px] mt-1 leading-tight">
                  <thead>
                    <tr class="bg-gray-100 font-bold text-center">
                      <th class="border border-gray-400 py-0.5 px-1">Tipo</th>
                      <th class="border border-gray-400 py-0.5 px-1">Nível</th>
                      <th class="border border-gray-400 py-0.5 px-1">Modalidade</th>
                      <th class="border border-gray-400 py-0.5 px-1">Matéria</th>
                      <th class="border border-gray-400 py-0.5 px-1">Aulas</th>
                      <th class="border border-gray-400 py-0.5 px-1">Turno</th>
                      <?php if ($hasAejCols): ?>
                        <th class="border border-gray-400 py-0.5 px-1">Classif.</th>
                        <th class="border border-gray-400 py-0.5 px-1">Ident.</th>
                      <?php endif; ?>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($infoTable as $sub): ?>
                      <tr class="text-center font-medium">
                        <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['tipo'] ?? '') ?></td>
                        <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['nivel'] ?? '') ?></td>
                        <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['modalidade'] ?? '') ?></td>
                        <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['materia'] ?? '') ?></td>
                        <td class="border border-gray-400 py-0.5 px-1 font-bold"><?= htmlspecialchars($sub['aulas'] ?? '') ?></td>
                        <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['turno'] ?? '') ?></td>
                        <?php if ($hasAejCols): ?>
                          <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['classif'] ?? '') ?></td>
                          <td class="border border-gray-400 py-0.5 px-1"><?= htmlspecialchars($sub['ident'] ?? '') ?></td>
                        <?php endif; ?>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              <?php endif; ?>
            <?php endif; ?>
          </td>
          <td class="border border-gray-400 py-1 px-2 text-left italic text-blue-800"><?= htmlspecialchars($obs) ?></td>
          <td class="border border-gray-400 py-1 px-1 text-[9px]">
            <div class="font-bold"><?= htmlspecialchars(strtolower($insertedBy)) ?></div>
            <div class="text-gray-500 font-bold"><?= htmlspecialchars($inclusionDate) ?></div>
            <?php if (!empty($editedBy)): ?>
              <div class="mt-0.5 pt-0.5 border-t border-dashed border-gray-300">
                <span class="text-[8px] text-gray-500 font-semibold block">Alt por:</span>
                <div class="font-bold"><?= htmlspecialchars(strtolower($editedBy)) ?></div>
                <div class="text-gray-500 font-bold"><?= htmlspecialchars($editDate) ?></div>
              </div>
            <?php endif; ?>
          </td>
          <td class="border border-gray-400 py-1 px-1 font-black text-[9px] uppercase">
            <?= htmlspecialchars($status ?: '—') ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($records)): ?>
        <tr>
          <td colspan="9" class="border border-gray-400 p-6 text-center text-gray-400 italic">Nenhum registro inserido nesta guia.</td>
        </tr>
        <?php endif; ?>
      </tbody>
    </table>

    <!-- Rodapé Oficial e Assinatura -->
    <div class="mt-4 pt-3 border-t border-gray-300 text-[11px]">
      <div class="grid grid-cols-2 gap-4 mb-3">
        <p>NOME E MASP LEGÍVEL DO DIRETOR: <strong><?= htmlspecialchars($guide['directorName'] ?? ($guide['signature']['userName'] ?? ($school['directorName'] ?? ''))) ?> - <?= htmlspecialchars(formatMaspA3($guide['directorMasp'] ?? ($guide['signature']['masp'] ?? ($school['directorMasp'] ?? '')))) ?> - DATA: <?= htmlspecialchars($guide['date'] ?? date('d/m/Y')) ?></strong></p>
        <p>RESPONSÁVEL PELO PREENCHIMENTO: <strong><?= htmlspecialchars($guide['responsibleName'] ?? '') ?> - <?= htmlspecialchars(formatMaspA3($guide['responsibleMasp'] ?? '')) ?> - DATA: <?= htmlspecialchars($guide['date'] ?? date('d/m/Y')) ?></strong></p>
      </div>

      <div class="mt-4 flex items-center">
        <div class="flex-1 flex items-center gap-4">
          <span class="whitespace-nowrap font-bold">ASSINATURA DO DIRETOR COM CARIMBO:</span>
          <div class="flex-1 border-b border-gray-400 min-h-[48px] flex items-center">
            <?php if (!empty($guide['signature'])): 
              $sig = $guide['signature'];
              $sigMasp = !empty($sig['masp']) ? $sig['masp'] : (!empty($guide['directorMasp']) ? $guide['directorMasp'] : ($school['directorMasp'] ?? ''));
            ?>
              <div class="flex items-center gap-6 py-1">
                <div class="border-2 border-blue-600 rounded-xl p-2.5 bg-blue-50/90 flex items-center gap-3 min-w-[280px]">
                  <div>
                    <p class="text-[7px] font-black uppercase text-blue-800">Documento Assinado Digitalmente</p>
                    <p class="text-[11px] font-black text-gray-950 leading-tight"><?= htmlspecialchars($sig['userName']) ?></p>
                    <?php if (!empty($sigMasp)): ?>
                    <p class="text-[8px] font-black text-blue-950 leading-tight">MASP: <?= htmlspecialchars(formatMaspA3($sigMasp)) ?></p>
                    <?php endif; ?>
                    <p class="text-[8px] font-bold text-blue-900"><?= htmlspecialchars($sig['role']) ?> &bull; <?= htmlspecialchars($sig['date']) ?></p>
                  </div>
                </div>

                <div class="border border-gray-300 p-1 bg-white rounded shadow-2xs flex flex-col items-center">
                  <div id="qrcodeBox" class="w-16 h-16"></div>
                  <p class="text-[6px] text-gray-500 font-mono font-bold mt-0.5 uppercase"><?= htmlspecialchars($verificationCode) ?></p>
                </div>
              </div>
            <?php else: ?>
              <span class="text-gray-300 tracking-tighter w-full block">_________________________________________________________________________________________________________</span>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>

  <script src="../assets/js/qrcode.min.js"></script>
  <script>
    window.addEventListener('DOMContentLoaded', function() {
      const qrBox = document.getElementById('qrcodeBox');
      if (qrBox && window.QRCode) {
        new QRCode(qrBox, {
          text: <?= json_encode($guideVerificationUrl) ?>,
          width: 64,
          height: 64,
          correctLevel: QRCode.CorrectLevel.H
        });
      }
    });
  </script>
</body>
</html>
