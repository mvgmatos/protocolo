<?php
declare(strict_types=1);

namespace SisRel;

require_once __DIR__ . '/../layout/icons.php';
?>

<div id="assignModal" class="modal-overlay" style="display: none;" onclick="closeAssignModal(event)">
  <div class="modal-container" style="max-width: 520px; width: 95%;" onclick="event.stopPropagation()">
    <div class="modal-header">
      <div style="display: flex; align-items: center; gap: 10px;">
        <div style="width: 36px; height: 36px; border-radius: var(--radius-md); background: rgba(99, 102, 241, 0.15); display: flex; align-items: center; justify-content: center; color: #818cf8;">
          <?= icon('users', 18) ?>
        </div>
        <div>
          <h2 style="font-size: 1.15rem; font-weight: 700;">Atribuir Usuários ao Relatório</h2>
          <p id="assignModalReportTitle" style="font-size: 0.78rem; color: var(--text-muted);"></p>
        </div>
      </div>
      <button type="button" class="btn btn-icon" onclick="closeAssignModal()" title="Fechar">
        <?= icon('x', 18) ?>
      </button>
    </div>

    <form id="assignModalForm" onsubmit="submitReportAssignments(event)">
      <input type="hidden" id="assignModalReportId" value="" />
      
      <div class="modal-body" style="display: flex; flex-direction: column; gap: 14px;">
        <p style="font-size: 0.8rem; color: var(--text-muted);">
          Selecione quais usuários terão permissão de acesso e edição a esta planilha:
        </p>

        <div id="assignUsersList" style="display: flex; flex-direction: column; gap: 6px; max-height: 240px; overflow-y: auto; background: rgba(0, 0, 0, 0.2); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); padding: 10px;">
          <!-- Preenchido dinamicamente via JS -->
        </div>

        <div style="display: flex; gap: 8px;">
          <input 
            type="email" 
            id="customAssignEmail" 
            class="form-input" 
            placeholder="Adicionar outro e-mail com permissão..." 
            style="height: 34px; font-size: 0.8rem;" 
          />
          <button type="button" class="btn btn-secondary" style="padding: 4px 12px; font-size: 0.78rem;" onclick="addCustomAssignEmail()">
            <?= icon('plus', 14) ?> Adicionar
          </button>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeAssignModal()">
          Cancelar
        </button>
        <button type="submit" class="btn btn-primary">
          Salvar Permissões
        </button>
      </div>
    </form>
  </div>
</div>
