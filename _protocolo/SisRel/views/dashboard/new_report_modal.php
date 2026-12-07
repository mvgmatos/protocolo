<?php
declare(strict_types=1);

namespace SisRel;

require_once __DIR__ . '/../layout/icons.php';

$allUsersList = $storage->getUsers()['users'] ?? [];
$profilesList = $storage->getProfiles()['profiles'] ?? [];
$profileCounts = [];
foreach ($allUsersList as $u) {
    $pKey = $u['profileId'] ?? ($u['role'] ?? 'Outros');
    $profileCounts[$pKey] = ($profileCounts[$pKey] ?? 0) + 1;
}
$defaultDeadline = date('Y-m-d', strtotime('+15 days'));
?>

<div id="newReportModal" class="modal-overlay" style="display: none;" onclick="closeNewReportModal(event)">
  <div class="modal-container" style="max-width: 720px; width: 95%;" onclick="event.stopPropagation()">
    <!-- Header do Modal -->
    <div class="modal-header">
      <div style="display: flex; align-items: center; gap: 10px;">
        <div style="width: 36px; height: 36px; border-radius: var(--radius-md); background: var(--gradient-brand); display: flex; align-items: center; justify-content: center; color: #fff;">
          <?= icon('plus', 20) ?>
        </div>
        <div>
          <h2 style="font-size: 1.15rem; font-weight: 700;">Adicionar Novo Relatório</h2>
          <p style="font-size: 0.78rem; color: var(--text-muted);">
            Importe uma planilha Excel (.xlsx, .csv) e configure prazos e taxadores responsáveis.
          </p>
        </div>
      </div>
      <button type="button" class="btn btn-icon" onclick="closeNewReportModal()" title="Fechar">
        <?= icon('x', 18) ?>
      </button>
    </div>

    <!-- Formulário -->
    <form id="newReportForm" onsubmit="submitNewReport(event)">
      <div class="modal-body" style="display: flex; flex-direction: column; gap: 18px; max-height: calc(85vh - 130px); overflow-y: auto; padding-right: 8px;">
        
        <!-- Mensagem de Erro se houver -->
        <div id="newReportError" style="display: none; background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.3); border-radius: var(--radius-md); padding: 12px 14px; color: #fca5a5; font-size: 0.85rem; align-items: center; gap: 10px;">
          <?= icon('alert-circle', 18, '', 'flex-shrink: 0;') ?>
          <span id="newReportErrorText"></span>
        </div>

        <!-- Linha 1: Título e Nome da Tabela -->
        <div style="display: grid; grid-template-columns: 1.4fr 1fr; gap: 14px;">
          <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label" for="reportTitle">Título do Relatório *</label>
            <input 
              type="text" 
              id="reportTitle" 
              class="form-input" 
              placeholder="Ex: S R E - JANUARIA AEB" 
              required 
              oninput="handleReportTitleInput(this.value)"
            />
          </div>

          <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label" for="reportTableName">Identificador da Tabela</label>
            <input 
              type="text" 
              id="reportTableName" 
              class="form-input" 
              style="font-family: var(--font-mono); font-size: 0.8rem;" 
              placeholder="tabela_nome_relatorio" 
              required 
            />
          </div>
        </div>

        <!-- Linha 2: Prazo e Permissão -->
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
          <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label" for="reportDeadline">Prazo Limite para Preenchimento *</label>
            <input 
              type="date" 
              id="reportDeadline" 
              class="form-input" 
              value="<?= $defaultDeadline ?>" 
              required 
            />
          </div>

          <div class="form-group" style="margin-bottom: 0; justify-content: center;">
            <label class="form-label" style="margin-bottom: 8px;">Status Inicial de Edição</label>
            <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.85rem; color: var(--text-main);">
              <input type="checkbox" id="reportIsEditable" checked style="accent-color: #6366f1; width: 16px; height: 16px;" />
              <span>Liberado para preenchimento imediato</span>
            </label>
          </div>
        </div>

        <!-- Linha 3: Descrição e Instruções -->
        <div class="form-group" style="margin-bottom: 0;">
          <label class="form-label" for="reportDescription">Descrição / Resumo (Opcional)</label>
          <input 
            type="text" 
            id="reportDescription" 
            class="form-input" 
            placeholder="Breve resumo sobre a finalidade deste relatório..." 
          />
        </div>

        <div class="form-group" style="margin-bottom: 0;">
          <label class="form-label" for="reportInstructions">Instruções aos Analistas e Taxadores (Opcional)</label>
          <textarea 
            id="reportInstructions" 
            class="form-textarea" 
            rows="2" 
            placeholder="Orientações e regras para análise e conferência dos dados..."
          ></textarea>
        </div>

        <!-- Área de Upload de Arquivo Excel / CSV -->
        <div>
          <label class="form-label" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
            <span>Planilha de Dados (.xlsx, .xls ou .csv) *</span>
            <button type="button" class="btn btn-icon" style="font-size: 0.72rem; padding: 2px 6px; color: #a5b4fc;" onclick="useSampleTemplate()">
              Usar Modelo Padrão em Branco
            </button>
          </label>

          <div 
            id="excelDropzone" 
            class="dropzone" 
            onclick="document.getElementById('excelFileInput').click()"
            ondragover="handleExcelDragOver(event)"
            ondragleave="handleExcelDragLeave(event)"
            ondrop="handleExcelDrop(event)"
          >
            <input 
              type="file" 
              id="excelFileInput" 
              accept=".xlsx, .xls, .csv" 
              style="display: none;" 
              onchange="handleExcelFileSelect(this.files)" 
            />
            <div id="dropzoneContent">
              <div style="width: 44px; height: 44px; border-radius: 12px; background: rgba(99, 102, 241, 0.15); display: flex; align-items: center; justify-content: center; margin: 0 auto 10px; color: #818cf8;">
                <?= icon('upload', 22) ?>
              </div>
              <div style="font-size: 0.9rem; font-weight: 600; color: var(--text-main); margin-bottom: 4px;">
                Clique para selecionar ou arraste sua planilha Excel aqui
              </div>
              <div style="font-size: 0.75rem; color: var(--text-dim);">
                Formatos aceitos: Microsoft Excel (.xlsx, .xls) ou Texto Separado por Vírgulas (.csv)
              </div>
            </div>

            <!-- Preview do Arquivo Carregado -->
            <div id="filePreviewCard" style="display: none; background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.25); border-radius: var(--radius-md); padding: 12px 16px; text-align: left;">
              <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px;">
                <div style="display: flex; align-items: center; gap: 8px; font-weight: 700; color: #34d399; font-size: 0.88rem;">
                  <?= icon('check-circle', 16) ?>
                  <span id="previewFileName">planilha.xlsx</span>
                </div>
                <button type="button" class="btn btn-icon" style="padding: 2px 6px; color: #f87171;" onclick="clearLoadedFile(event)">
                  <?= icon('x', 14) ?>
                </button>
              </div>
              <div style="display: flex; gap: 14px; font-size: 0.78rem; color: var(--text-muted);">
                <span><strong id="previewRowCount" style="color: #fff;">0</strong> linhas identificadas</span>
                <span><strong id="previewColCount" style="color: #fff;">0</strong> colunas identificadas</span>
              </div>
              <div id="previewColsSummary" style="font-size: 0.72rem; color: var(--text-dim); margin-top: 6px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"></div>
            </div>
          </div>
        </div>

        <!-- ========================================================================= -->
        <!-- SEÇÃO: DIVISÃO DE REGISTROS ENTRE OS TAXADORES RESPONSÁVEIS              -->
        <!-- ========================================================================= -->
        <div style="background: rgba(245, 158, 11, 0.05); border: 1px solid rgba(245, 158, 11, 0.25); border-radius: var(--radius-lg); padding: 18px 20px;">
          <!-- Switch de ativação da divisão -->
          <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 8px;">
            <div style="display: flex; align-items: center; gap: 10px;">
              <div style="width: 32px; height: 32px; border-radius: var(--radius-sm); background: linear-gradient(135deg, #f59e0b, #d97706); display: flex; align-items: center; justify-content: center; color: #fff;">
                <?= icon('user-check', 16) ?>
              </div>
              <div>
                <strong style="font-size: 0.92rem; color: #fff;">Divisão entre os Taxadores Responsáveis</strong>
                <div style="font-size: 0.75rem; color: var(--text-muted);">
                  Distribuição igualitária dos registros da planilha entre os taxadores selecionados
                </div>
              </div>
            </div>

            <!-- Checkbox de Ativação -->
            <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.85rem; font-weight: 700; color: #fbbf24;">
              <input 
                type="checkbox" 
                id="enableTaxadorDivision" 
                style="accent-color: #f59e0b; width: 18px; height: 18px; cursor: pointer;" 
                onchange="toggleTaxadorDivisionSection(this.checked)" 
              />
              <span>Ativar Divisão</span>
            </label>
          </div>

          <!-- Conteúdo da Divisão (Mostrado quando ativado) -->
          <div id="taxadorDivisionSection" style="display: none; margin-top: 14px; padding-top: 14px; border-top: 1px solid rgba(245, 158, 11, 0.2);">
            
            <p style="font-size: 0.8rem; color: var(--text-muted); line-height: 1.45; margin-bottom: 12px;">
              Selecione quais os taxadores farão parte da divisão. A distribuição será calculada <strong>por igual</strong>. Os registros que sobrarem (quando a divisão não for exata) <strong>ficarão sem atribuição</strong> para que seja feita de forma manual pelo Coordenador.
            </p>

            <!-- Filtro de Servidores por Perfil e Campo de Busca -->
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 12px; background: rgba(0, 0, 0, 0.15); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); padding: 10px 12px;">
              <div>
                <label class="form-label" for="divisionProfileFilter" style="font-size: 0.72rem; margin-bottom: 4px; text-transform: uppercase; letter-spacing: 0.04em;">
                  Filtrar por Perfil:
                </label>
                <select 
                  id="divisionProfileFilter" 
                  class="form-select" 
                  style="height: 32px; font-size: 0.78rem; padding: 2px 8px;"
                  onchange="filterDivisionUsers(true)"
                >
                  <option value="">Todos os Perfis (<?= count($allUsersList) ?>)</option>
                  <?php foreach ($profilesList as $prof): ?>
                    <?php $pId = $prof['id']; $cnt = $profileCounts[$pId] ?? 0; ?>
                    <option value="<?= htmlspecialchars($pId) ?>" <?= ($pId === 'Taxador') ? 'selected' : '' ?>>
                      <?= htmlspecialchars($prof['name']) ?> (<?= $cnt ?>)
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div>
                <label class="form-label" for="divisionUserSearch" style="font-size: 0.72rem; margin-bottom: 4px; text-transform: uppercase; letter-spacing: 0.04em;">
                  Buscar Servidor:
                </label>
                <div style="position: relative;">
                  <input 
                    type="text" 
                    id="divisionUserSearch" 
                    class="form-input" 
                    placeholder="Nome, MASP ou e-mail..." 
                    style="height: 32px; font-size: 0.78rem; padding-left: 28px;" 
                    oninput="filterDivisionUsers(false)" 
                  />
                  <span style="position: absolute; left: 8px; top: 50%; transform: translateY(-50%); color: var(--text-dim); display: flex;">
                    <?= icon('search', 13) ?>
                  </span>
                </div>
              </div>
            </div>

            <!-- Ações rápidas de seleção e contador -->
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; flex-wrap: wrap; gap: 8px;">
              <div style="display: flex; align-items: center; gap: 8px;">
                <span style="font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: var(--text-dim);">
                  Servidores Participantes:
                </span>
                <span id="divisionSelectedCounter" class="badge" style="background: rgba(245, 158, 11, 0.15); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.3); font-size: 0.7rem; font-family: var(--font-mono);">
                  <?= $profileCounts['Taxador'] ?? 0 ?> no perfil
                </span>
              </div>
              <div style="display: flex; gap: 6px;">
                <button type="button" class="btn btn-secondary" style="font-size: 0.72rem; padding: 2px 8px; height: 26px;" onclick="selectVisibleTaxadores(true)" title="Marcar todos os servidores visíveis no filtro atual">
                  Marcar Visíveis
                </button>
                <button type="button" class="btn btn-secondary" style="font-size: 0.72rem; padding: 2px 8px; height: 26px;" onclick="selectVisibleTaxadores(false)" title="Desmarcar todos os servidores visíveis no filtro atual">
                  Desmarcar Visíveis
                </button>
              </div>
            </div>

            <!-- Lista de Taxadores com Checkboxes -->
            <div id="taxadoresListContainer" style="display: flex; flex-direction: column; gap: 6px; max-height: 200px; overflow-y: auto; padding-right: 4px; background: rgba(0, 0, 0, 0.2); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); padding: 10px;">
              <?php foreach ($allUsersList as $u): ?>
                <?php 
                  $uProf = $u['profileId'] ?? ($u['role'] ?? '');
                  $isTaxadorDefault = ($uProf === 'Taxador');
                ?>
                <label 
                  class="taxador-checkbox-item" 
                  data-profile="<?= htmlspecialchars($uProf) ?>"
                  data-search="<?= strtolower(htmlspecialchars($u['name'] . ' ' . $u['email'] . ' ' . ($u['masp'] ?? ''))) ?>"
                  style="display: <?= $isTaxadorDefault ? 'flex' : 'none' ?> !important; align-items: center; justify-content: space-between; padding: 6px 10px; border-radius: var(--radius-sm); background: rgba(255, 255, 255, 0.03); cursor: pointer; transition: var(--transition);"
                >
                  <div style="display: flex; align-items: center; gap: 10px;">
                    <input 
                      type="checkbox" 
                      class="taxador-selector-checkbox" 
                      value="<?= htmlspecialchars($u['id']) ?>" 
                      data-name="<?= htmlspecialchars($u['name']) ?>" 
                      data-email="<?= htmlspecialchars($u['email']) ?>" 
                      <?= $isTaxadorDefault ? 'checked' : '' ?>
                      style="accent-color: #f59e0b; width: 16px; height: 16px;" 
                      onchange="recalculateDivisionPreview()" 
                    />
                    <div>
                      <strong style="font-size: 0.82rem; color: #fff;"><?= htmlspecialchars($u['name']) ?></strong>
                      <?php if (!empty($u['masp'])): ?>
                        <span style="font-size: 0.7rem; color: #38bdf8; margin-left: 4px; font-family: var(--font-mono); font-weight: 600;">[<?= htmlspecialchars($u['masp']) ?>]</span>
                      <?php endif; ?>
                      <span style="font-size: 0.72rem; color: var(--text-dim); margin-left: 6px;">(<?= htmlspecialchars($u['email']) ?>)</span>
                    </div>
                  </div>
                  <span class="badge badge-neutral" style="font-size: 0.68rem;">
                    <?= htmlspecialchars($uProf) ?>
                  </span>
                </label>
              <?php endforeach; ?>
            </div>

            <!-- Adicionar Taxador Avulso -->
            <div style="display: flex; gap: 8px; margin-top: 10px;">
              <input 
                type="text" 
                id="customTaxadorName" 
                class="form-input" 
                placeholder="Adicionar outro taxador pelo nome..." 
                style="height: 32px; font-size: 0.8rem;" 
              />
              <button type="button" class="btn btn-secondary" style="padding: 4px 12px; font-size: 0.78rem;" onclick="addCustomTaxador()">
                <?= icon('plus', 14) ?> Adicionar
              </button>
            </div>

            <!-- Painel Informativo de Cálculo da Divisão -->
            <div id="divisionSummaryBanner" style="margin-top: 14px; background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.3); border-radius: var(--radius-md); padding: 12px 14px; font-size: 0.8rem; color: var(--text-main);">
              <div style="display: flex; align-items: center; gap: 8px; font-weight: 700; color: #fbbf24; margin-bottom: 4px;">
                <?= icon('sparkles', 16) ?>
                <span>Simulação da Distribuição de Registros</span>
              </div>
              <div id="divisionSummaryDetails" style="font-size: 0.78rem; color: var(--text-muted); line-height: 1.5;">
                Carregue uma planilha para visualizar a quantidade exata por taxador e os registros que sobrarão sem atribuição.
              </div>
            </div>

          </div>
        </div>

        <!-- ========================================================================= -->
        <!-- SEÇÃO: OUTROS USUÁRIOS LIBERADOS PARA VISUALIZAR O RELATÓRIO             -->
        <!-- ========================================================================= -->
        <div style="background: rgba(99, 102, 241, 0.05); border: 1px solid rgba(99, 102, 241, 0.25); border-radius: var(--radius-lg); padding: 16px 18px;">
          <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 10px;">
            <div style="display: flex; align-items: center; gap: 10px;">
              <div style="width: 32px; height: 32px; border-radius: var(--radius-sm); background: linear-gradient(135deg, #6366f1, #4f46e5); display: flex; align-items: center; justify-content: center; color: #fff;">
                <?= icon('eye', 16) ?>
              </div>
              <div>
                <strong style="font-size: 0.92rem; color: #fff;">Outros Usuários com Permissão de Visualização</strong>
                <div style="font-size: 0.75rem; color: var(--text-muted);">
                  Usuários com perfil Escola, Diretor e Inspetor só podem ver o relatório se selecionados abaixo
                </div>
              </div>
            </div>
            <span id="newReportSelectedViewersBadge" class="badge badge-neutral" style="font-size: 0.72rem; color: #a5b4fc;">
              0 selecionados
            </span>
          </div>

          <!-- Filtros de Busca e Perfil -->
          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 10px; background: rgba(0, 0, 0, 0.15); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); padding: 8px 10px;">
            <div>
              <label class="form-label" for="newAllowedViewerProfileFilter" style="font-size: 0.7rem; margin-bottom: 2px;">
                Filtrar por Perfil:
              </label>
              <select 
                id="newAllowedViewerProfileFilter" 
                class="form-select" 
                style="height: 30px; font-size: 0.75rem; padding: 2px 6px;"
                onchange="filterNewAllowedViewersList()"
              >
                <option value="">Todos os Perfis (<?= count($allUsersList) ?>)</option>
                <?php foreach ($profilesList as $prof): ?>
                  <?php $pId = $prof['id']; $cnt = $profileCounts[$pId] ?? 0; ?>
                  <option value="<?= htmlspecialchars($pId) ?>">
                    <?= htmlspecialchars($prof['name']) ?> (<?= $cnt ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div>
              <label class="form-label" for="newAllowedViewerSearch" style="font-size: 0.7rem; margin-bottom: 2px;">
                Buscar Servidor:
              </label>
              <div style="position: relative;">
                <input 
                  type="text" 
                  id="newAllowedViewerSearch" 
                  class="form-input" 
                  placeholder="Nome, MASP, e-mail..." 
                  style="height: 30px; font-size: 0.75rem; padding-left: 26px;" 
                  oninput="filterNewAllowedViewersList()" 
                />
                <span style="position: absolute; left: 8px; top: 50%; transform: translateY(-50%); color: var(--text-dim); display: flex;">
                  <?= icon('search', 12) ?>
                </span>
              </div>
            </div>
          </div>

          <!-- Ações Rápidas de Seleção -->
          <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; flex-wrap: wrap; gap: 6px;">
            <span style="font-size: 0.75rem; font-weight: 700; color: var(--text-dim); text-transform: uppercase;">
              Servidores Cadastrados:
            </span>
            <div style="display: flex; gap: 6px;">
              <button type="button" class="btn btn-secondary" style="font-size: 0.7rem; padding: 2px 6px; height: 24px;" onclick="selectAllNewAllowedViewers(true)" title="Marcar visíveis">
                Marcar Visíveis
              </button>
              <button type="button" class="btn btn-secondary" style="font-size: 0.7rem; padding: 2px 6px; height: 24px;" onclick="selectAllNewAllowedViewers(false)" title="Desmarcar visíveis">
                Desmarcar Visíveis
              </button>
            </div>
          </div>

          <!-- Lista de Usuários Liberados -->
          <div id="newAllowedViewersList" style="display: flex; flex-direction: column; gap: 6px; max-height: 180px; overflow-y: auto; background: rgba(0, 0, 0, 0.25); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); padding: 8px;">
            <?php foreach ($allUsersList as $u): ?>
              <?php 
                $uProf = $u['profileId'] ?? ($u['role'] ?? '');
              ?>
              <label 
                class="new-allowed-viewer-item" 
                data-profile="<?= htmlspecialchars($uProf) ?>"
                data-search="<?= strtolower(htmlspecialchars($u['name'] . ' ' . $u['email'] . ' ' . ($u['masp'] ?? ''))) ?>"
                style="display: flex; align-items: center; justify-content: space-between; padding: 6px 8px; border-radius: 4px; background: rgba(255, 255, 255, 0.03); cursor: pointer;"
              >
                <div style="display: flex; align-items: center; gap: 8px;">
                  <input 
                    type="checkbox" 
                    class="new-allowed-viewer-cb" 
                    value="<?= htmlspecialchars($u['email']) ?>" 
                    data-id="<?= htmlspecialchars($u['id']) ?>" 
                    data-name="<?= htmlspecialchars($u['name']) ?>" 
                    data-email="<?= htmlspecialchars($u['email']) ?>" 
                    data-role="<?= htmlspecialchars($uProf) ?>" 
                    style="accent-color: #6366f1; width: 16px; height: 16px;" 
                    onchange="updateNewSelectedViewersCount()" 
                  />
                  <strong style="font-size: 0.8rem; color: #fff;"><?= htmlspecialchars($u['name']) ?></strong>
                  <?php if (!empty($u['masp'])): ?>
                    <span style="font-size: 0.68rem; color: #38bdf8; font-family: var(--font-mono); font-weight: 600;">[<?= htmlspecialchars($u['masp']) ?>]</span>
                  <?php endif; ?>
                  <span style="font-size: 0.7rem; color: var(--text-dim);">(<?= htmlspecialchars($u['email']) ?>)</span>
                </div>
                <span class="badge badge-neutral" style="font-size: 0.65rem;">
                  <?= htmlspecialchars($uProf) ?>
                </span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

      </div>

      <!-- Rodapé do Modal -->
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeNewReportModal()">
          Cancelar
        </button>
        <button type="submit" id="btnSubmitReport" class="btn btn-primary" style="padding: 10px 20px;">
          <?= icon('plus', 16) ?>
          <span>Criar Relatório</span>
        </button>
      </div>
    </form>
  </div>
</div>

<script>
window.filterDivisionUsers = function(changeSelection) {
  if (changeSelection === undefined) changeSelection = true;
  var filterEl = document.getElementById('divisionProfileFilter');
  var prof = filterEl ? filterEl.value.trim() : '';
  var searchEl = document.getElementById('divisionUserSearch');
  var search = searchEl ? searchEl.value.toLowerCase().trim() : '';

  var items = document.querySelectorAll('#taxadoresListContainer .taxador-checkbox-item');
  var visibleCount = 0;

  items.forEach(function(item) {
    var itemProf = (item.getAttribute('data-profile') || '').trim();
    var itemSearch = (item.getAttribute('data-search') || '').toLowerCase();

    // Quando filtrar pelo perfil, deve aparecer APENAS os usuários com aquele perfil!
    var matchProfile = (!prof || itemProf.toLowerCase() === prof.toLowerCase());
    var matchSearch = (!search || itemSearch.indexOf(search) !== -1);

    if (matchProfile && matchSearch) {
      item.style.setProperty('display', 'flex', 'important');
      visibleCount++;
      if (changeSelection && prof) {
        var cb = item.querySelector('.taxador-selector-checkbox');
        if (cb) cb.checked = true;
      }
    } else {
      item.style.setProperty('display', 'none', 'important');
      if (changeSelection && prof) {
        var cb = item.querySelector('.taxador-selector-checkbox');
        if (cb) cb.checked = false;
      }
    }
  });

  var counterEl = document.getElementById('divisionSelectedCounter');
  if (counterEl) {
    var checkedCount = document.querySelectorAll('.taxador-selector-checkbox:checked').length;
    counterEl.textContent = visibleCount + ' no perfil (' + checkedCount + ' marcados)';
  }

  if (typeof recalculateDivisionPreview === 'function') {
    recalculateDivisionPreview();
  }
};

window.selectVisibleTaxadores = function(selectAll) {
  var items = document.querySelectorAll('#taxadoresListContainer .taxador-checkbox-item');
  items.forEach(function(item) {
    if (item.style.display !== 'none') {
      var cb = item.querySelector('.taxador-selector-checkbox');
      if (cb) cb.checked = selectAll;
    }
  });
  if (typeof recalculateDivisionPreview === 'function') {
    recalculateDivisionPreview();
  }
};

window.filterNewAllowedViewersList = function() {
  var filterEl = document.getElementById('newAllowedViewerProfileFilter');
  var prof = filterEl ? filterEl.value.trim().toLowerCase() : '';
  var searchEl = document.getElementById('newAllowedViewerSearch');
  var search = searchEl ? searchEl.value.toLowerCase().trim() : '';

  var items = document.querySelectorAll('#newAllowedViewersList .new-allowed-viewer-item');
  items.forEach(function(item) {
    var itemProf = (item.getAttribute('data-profile') || '').trim().toLowerCase();
    var itemSearch = (item.getAttribute('data-search') || '').toLowerCase();

    var matchesProf = !prof || (itemProf === prof);
    var matchesSearch = !search || itemSearch.indexOf(search) !== -1;

    if (matchesProf && matchesSearch) {
      item.style.setProperty('display', 'flex', 'important');
    } else {
      item.style.setProperty('display', 'none', 'important');
    }
  });
};

window.selectAllNewAllowedViewers = function(selectAll) {
  var items = document.querySelectorAll('#newAllowedViewersList .new-allowed-viewer-item');
  items.forEach(function(item) {
    if (item.style.display !== 'none') {
      var cb = item.querySelector('.new-allowed-viewer-cb');
      if (cb) cb.checked = selectAll;
    }
  });
  if (window.updateNewSelectedViewersCount) window.updateNewSelectedViewersCount();
};

window.updateNewSelectedViewersCount = function() {
  var count = document.querySelectorAll('#newAllowedViewersList .new-allowed-viewer-cb:checked').length;
  var badge = document.getElementById('newReportSelectedViewersBadge');
  if (badge) {
    badge.textContent = count + ' selecionado' + (count === 1 ? '' : 's');
  }
};
</script>
