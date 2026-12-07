<?php
declare(strict_types=1);

namespace SisRel;

require_once __DIR__ . '/../layout/icons.php';
?>

<div id="manualTaxadorModal" class="modal-overlay" style="display: none;" onclick="closeManualTaxadorModal(event)">
  <div class="modal-container" style="max-width: 720px; width: 95%;" onclick="event.stopPropagation()">
    <!-- Header do Modal -->
    <div class="modal-header">
      <div style="display: flex; align-items: center; gap: 10px;">
        <div style="width: 36px; height: 36px; border-radius: var(--radius-md); background: linear-gradient(135deg, #f59e0b, #d97706); display: flex; align-items: center; justify-content: center; color: #fff;">
          <?= icon('user-check', 18) ?>
        </div>
        <div>
          <h2 style="font-size: 1.15rem; font-weight: 700;">Atribuição Manual de Taxadores</h2>
          <p id="unassignedCountSubtitle" style="font-size: 0.78rem; color: var(--text-muted);">
            Registros pendentes sem taxador responsável
          </p>
        </div>
      </div>
      <button type="button" class="btn btn-icon" onclick="closeManualTaxadorModal()" title="Fechar">
        <?= icon('x', 18) ?>
      </button>
    </div>

    <!-- Informações e Destaque -->
    <div style="padding: 16px 24px 0;">
      <div style="padding: 12px 16px; background: rgba(245, 158, 11, 0.08); border: 1px solid rgba(245, 158, 11, 0.25); border-radius: var(--radius-md); display: flex; align-items: flex-start; gap: 10px; font-size: 0.825rem; color: var(--text-main); line-height: 1.45;">
        <span style="color: #f59e0b; display: flex; margin-top: 2px;">
          <?= icon('alert-circle', 16) ?>
        </span>
        <div>
          Estes registros resultaram da <strong>sobra da divisão</strong> na criação do relatório (por não dar divisão exata). Defina abaixo o taxador responsável para cada registro individualmente ou aplique em lote.
        </div>
      </div>

      <!-- Atribuição em Lote Rápida -->
      <div style="display: flex; align-items: center; gap: 10px; margin-top: 14px; padding: 10px 14px; background: rgba(255, 255, 255, 0.02); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); flex-wrap: wrap;">
        <span style="font-size: 0.8rem; font-weight: 600; color: var(--text-muted); white-space: nowrap;">
          Atribuir em Lote a Todos:
        </span>
        <select id="batchTaxadorSelect" class="form-select" style="flex: 1; min-width: 180px; height: 34px; font-size: 0.8rem;">
          <option value="">Selecione um Taxador...</option>
        </select>
        <button type="button" class="btn btn-secondary" style="padding: 6px 14px; font-size: 0.8rem;" onclick="applyBatchTaxador()">
          <?= icon('check', 14) ?> Aplicar a Todos
        </button>
      </div>
    </div>

    <!-- Lista de Registros sem Taxador -->
    <div class="modal-body" style="max-height: 50vh; overflow-y: auto; padding: 16px 24px;">
      <div id="unassignedRowsList" style="display: flex; flex-direction: column; gap: 8px;">
        <!-- Preenchido via JS -->
      </div>
    </div>

    <!-- Rodapé -->
    <div class="modal-footer">
      <button type="button" class="btn btn-secondary" onclick="closeManualTaxadorModal()">
        Cancelar
      </button>
      <button type="button" class="btn btn-primary" onclick="saveManualTaxadorAssignments()">
        <?= icon('check', 16) ?>
        <span>Salvar Atribuições</span>
      </button>
    </div>
  </div>
</div>
