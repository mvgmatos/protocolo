<?php
declare(strict_types=1);

namespace SisRel;

require_once __DIR__ . '/../layout/icons.php';
?>

<!-- Modal de Gerenciamento e Inserção de Colunas -->
<div id="columnConfigModal" class="modal-overlay" style="display: none;" onclick="closeColumnConfigModal(event)">
  <div class="modal-container" style="max-width: 620px; width: 95%;" onclick="event.stopPropagation()">
    <div class="modal-header">
      <div style="display: flex; align-items: center; gap: 10px;">
        <div style="width: 36px; height: 36px; border-radius: var(--radius-md); background: rgba(99, 102, 241, 0.15); display: flex; align-items: center; justify-content: center; color: #818cf8;">
          <?= icon('columns', 18) ?>
        </div>
        <div>
          <h2 style="font-size: 1.15rem; font-weight: 700;">Gerenciar e Inserir Colunas</h2>
          <p style="font-size: 0.78rem; color: var(--text-muted);">
            Adicione novas colunas, altere a ordem ou oculte campos da planilha.
          </p>
        </div>
      </div>
      <button type="button" class="btn btn-icon" onclick="closeColumnConfigModal()" title="Fechar">
        <?= icon('x', 18) ?>
      </button>
    </div>

    <div class="modal-body" style="display: flex; flex-direction: column; gap: 16px;">
      
      <!-- Seção: Adicionar Nova Coluna -->
      <div style="background: rgba(99, 102, 241, 0.06); border: 1px solid rgba(99, 102, 241, 0.25); border-radius: var(--radius-md); padding: 14px 16px;">
        <strong style="font-size: 0.85rem; color: #fff; display: block; margin-bottom: 8px;">
          <?= icon('plus', 14) ?> Inserir Nova Coluna:
        </strong>
        <div style="display: grid; grid-template-columns: 1.4fr 1fr auto; gap: 8px;">
          <input type="text" id="newColumnLabel" class="form-input" placeholder="Título da nova coluna..." style="height: 36px; font-size: 0.825rem;" />
          <select id="newColumnType" class="form-select" style="height: 36px; font-size: 0.825rem;" onchange="toggleNewColumnOptions(this.value)">
            <option value="text">Texto</option>
            <option value="number">Número</option>
            <option value="date">Data</option>
            <option value="select">Seleção (Dropdown)</option>
            <option value="file">Arquivo / PDF (Upload)</option>
          </select>
          <button type="button" class="btn btn-primary" style="height: 36px; padding: 0 16px; font-size: 0.825rem;" onclick="addNewColumnToReport()">
            <?= icon('plus', 14) ?> Inserir
          </button>
        </div>

        <!-- Opções para Coluna do tipo Seleção (Dropdown) -->
        <div id="newColumnOptionsGroup" style="display: none; margin-top: 10px;">
          <label style="font-size: 0.75rem; color: #a5b4fc; font-weight: 600; display: block; margin-bottom: 4px;">
            Opções da Lista de Seleção (cadastre as opções separadas por vírgula ou uma por linha):
          </label>
          <textarea 
            id="newColumnOptions" 
            class="form-input" 
            rows="2" 
            placeholder="Ex: Aprovado, Em Análise, Rejeitado, Pendente" 
            style="font-size: 0.8rem; resize: vertical;"
          ></textarea>
        </div>
      </div>

      <!-- Lista de Colunas Atuais com Reordenação e Exclusão -->
      <div>
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px;">
          <span style="font-size: 0.75rem; font-weight: 700; color: var(--text-dim); text-transform: uppercase;">
            Colunas da Planilha (Visibilidade e Ordem):
          </span>
          <span style="font-size: 0.72rem; color: var(--text-dim);">
            Use as setas para mover a ordem das colunas
          </span>
        </div>

        <div id="columnsListContainer" style="display: flex; flex-direction: column; gap: 6px; max-height: 280px; overflow-y: auto; background: rgba(0, 0, 0, 0.2); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); padding: 10px;">
          <!-- Preenchido dinamicamente via JS -->
        </div>
      </div>
    </div>

    <div class="modal-footer">
      <button type="button" class="btn btn-secondary" onclick="closeColumnConfigModal()">
        Cancelar
      </button>
      <button type="button" class="btn btn-primary" onclick="saveColumnConfig()">
        <?= icon('check', 16) ?> Salvar Alterações de Colunas
      </button>
    </div>
  </div>
</div>
