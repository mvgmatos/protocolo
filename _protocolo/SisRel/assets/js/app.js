/**
 * SisRel - JavaScript Nativo (Vanilla JS)
 * Suporta Excel via SheetJS, edição em grade de planilha, divisão de taxadores e modais.
 */

(function () {
  'use strict';

  // ==========================================
  // ESTADO GLOBAL DO CLIENTE
  // ==========================================
  let parsedExcelData = null;
  let customTaxadoresList = [];
  let reportModified = false;
  let manualTaxadorAssignments = {};

  // Helper universal de requisições com compatibilidade total para hospedagens compartilhadas (Hostinger)
  // Transforma automaticamente PUT/DELETE/PATCH em POST com Method Override para contornar bloqueios do ModSecurity
  async function apiFetch(url, options = {}) {
    options = Object.assign({}, options);
    options.headers = Object.assign({}, options.headers || {});

    const origMethod = (options.method || 'GET').toUpperCase();

    if (['PUT', 'PATCH', 'DELETE'].includes(origMethod)) {
      options.method = 'POST';
      options.headers['X-HTTP-Method-Override'] = origMethod;

      if (options.body && typeof options.body === 'string') {
        try {
          const parsed = JSON.parse(options.body);
          if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) {
            parsed._method = origMethod;
            options.body = JSON.stringify(parsed);
          }
        } catch (e) {}
      } else if (options.body instanceof FormData) {
        options.body.append('_method', origMethod);
      } else if (!options.body) {
        options.headers['Content-Type'] = 'application/json';
        options.body = JSON.stringify({ _method: origMethod });
      }
    }

    return await fetch(url, options);
  }

  function reloadSisRelView() {
    const base = window.__SISREL_BASE_URL__ || '';
    if (window.__CURRENT_REPORT__ && window.__CURRENT_REPORT__.id) {
      window.location.href = base + '/index.php?tab=reports&report=' + encodeURIComponent(window.__CURRENT_REPORT__.id);
      return;
    }
    if (window.__CURRENT_TAB__) {
      window.location.href = base + '/index.php?tab=' + encodeURIComponent(window.__CURRENT_TAB__);
      return;
    }
    window.location.reload();
  }

  async function getApiErrorMessage(res, defaultMsg = 'Erro na requisição') {
    try {
      const data = await res.json();
      return data.error || data.message || defaultMsg;
    } catch (e) {
      try {
        const text = await res.text();
        return (text && text.length < 200) ? text : (defaultMsg + ' (Status ' + res.status + ')');
      } catch (e2) {
        return defaultMsg + ' (Status ' + res.status + ')';
      }
    }
  }

  // ==========================================
  // HELPERS DE MODAIS
  // ==========================================
  window.openModal = function (id) {
    const el = document.getElementById(id);
    if (el) {
      el.style.display = 'flex';
      document.body.style.overflow = 'hidden';
    }
  };

  window.closeModal = function (id) {
    const el = document.getElementById(id);
    if (el) {
      el.style.display = 'none';
      document.body.style.overflow = '';
    }
  };

  // ==========================================
  // NOVO RELATÓRIO & UPLOAD DE EXCEL
  // ==========================================
  window.openNewReportModal = function () {
    if (!window.__IS_ADMIN__) {
      alert('Apenas o administrador pode criar novos relatórios.');
      return;
    }
    parsedExcelData = null;
    customTaxadoresList = [];
    const errorEl = document.getElementById('newReportError');
    if (errorEl) errorEl.style.display = 'none';

    const form = document.getElementById('newReportForm');
    if (form) form.reset();

    const previewCard = document.getElementById('filePreviewCard');
    const dropzoneContent = document.getElementById('dropzoneContent');
    if (previewCard) previewCard.style.display = 'none';
    if (dropzoneContent) dropzoneContent.style.display = 'block';

    const divisionSection = document.getElementById('taxadorDivisionSection');
    const enableCheckbox = document.getElementById('enableTaxadorDivision');
    if (divisionSection) divisionSection.style.display = 'none';
    if (enableCheckbox) enableCheckbox.checked = false;

    // Reseta filtros de servidores e marca Taxadores por padrão
    const profFilter = document.getElementById('divisionProfileFilter');
    if (profFilter) profFilter.value = 'Taxador';
    const userSearch = document.getElementById('divisionUserSearch');
    if (userSearch) userSearch.value = '';

    document.querySelectorAll('#taxadoresListContainer .taxador-checkbox-item').forEach(item => {
      const isTaxador = (item.dataset.profile || '').toLowerCase() === 'taxador';
      const cb = item.querySelector('.taxador-selector-checkbox');
      if (cb) cb.checked = isTaxador;
    });

    if (window.filterDivisionUsers) {
      window.filterDivisionUsers();
    }

    openModal('newReportModal');
  };

  window.closeNewReportModal = function (e) {
    if (e && e.target !== e.currentTarget) return;
    closeModal('newReportModal');
  };

  window.handleReportTitleInput = function (val) {
    const tableNameInput = document.getElementById('reportTableName');
    if (tableNameInput && (!tableNameInput.dataset.manual || tableNameInput.dataset.manual === 'false')) {
      tableNameInput.value = generateTableId(val);
    }
  };

  function generateTableId(title) {
    if (!title || !title.trim()) return 'tabela_dados';
    let clean = title.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    clean = clean.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').substring(0, 50);
    if (clean.startsWith('tabela_') || clean.startsWith('relatorio_')) return clean;
    return 'tabela_' + (clean || 'dados');
  }

  // Drag & Drop do Excel
  window.handleExcelDragOver = function (e) {
    e.preventDefault();
    e.stopPropagation();
    const dropzone = document.getElementById('excelDropzone');
    if (dropzone) dropzone.classList.add('active');
  };

  window.handleExcelDragLeave = function (e) {
    e.preventDefault();
    e.stopPropagation();
    const dropzone = document.getElementById('excelDropzone');
    if (dropzone) dropzone.classList.remove('active');
  };

  window.handleExcelDrop = function (e) {
    e.preventDefault();
    e.stopPropagation();
    const dropzone = document.getElementById('excelDropzone');
    if (dropzone) dropzone.classList.remove('active');
    if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
      processExcelFile(e.dataTransfer.files[0]);
    }
  };

  window.handleExcelFileSelect = function (files) {
    if (files && files.length > 0) {
      processExcelFile(files[0]);
    }
  };

  function processExcelFile(file) {
    const reader = new FileReader();
    reader.onload = function (e) {
      try {
        const buffer = e.target.result;
        if (typeof XLSX === 'undefined') {
          throw new Error('A biblioteca SheetJS (XLSX) não foi carregada.');
        }

        const u8 = new Uint8Array(buffer);
        const workbook = XLSX.read(u8, {
          type: 'array',
          cellNF: true,
          cellText: false,
          cellDates: false,
          dateNF: 'dd/mm/yyyy',
          codepage: 65001
        });
        const sheetName = workbook.SheetNames[0];
        const sheet = workbook.Sheets[sheetName];
        const jsonData = XLSX.utils.sheet_to_json(sheet, {
          header: 1,
          defval: '',
          raw: false,
          dateNF: 'dd/mm/yyyy'
        });

        if (!jsonData || jsonData.length === 0) {
          throw new Error('A planilha está vazia.');
        }

        const range = sheet['!ref'] ? XLSX.utils.decode_range(sheet['!ref']) : { s: { r: 0, c: 0 } };
        const startRow = range.s ? range.s.r : 0;
        const startCol = range.s ? range.s.c : 0;

        // 1ª linha: Cabeçalhos
        const headerRow = jsonData[0];
        const rawColumns = [];
        const usedColIds = {};
        headerRow.forEach((colName, idx) => {
          const colLabel = String(colName || '').trim() || `Coluna ${idx + 1}`;
          let baseId = 'col_' + colLabel.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
          if (!baseId || baseId === 'col_') baseId = `col_${idx + 1}`;
          let colId = baseId;
          if (usedColIds[colId]) {
            usedColIds[colId] += 1;
            colId = `${baseId}_${usedColIds[colId]}`;
          } else {
            usedColIds[colId] = 1;
          }
          rawColumns.push({
            id: colId,
            label: colLabel,
            type: 'text',
            width: Math.min(Math.max(colLabel.length * 11, 140), 380),
            hidden: false
          });
        });

        const pad2 = (n) => String(n).padStart(2, '0');
        const formatExcelDateCell = (rawCell) => {
          if (!rawCell) return null;
          if (rawCell.t === 'd' && rawCell.v instanceof Date && !isNaN(rawCell.v.getTime())) {
            const dt = rawCell.v;
            const dStr = `${pad2(dt.getDate())}/${pad2(dt.getMonth() + 1)}/${dt.getFullYear()}`;
            if (dt.getHours() || dt.getMinutes() || dt.getSeconds()) {
              return `${dStr} ${pad2(dt.getHours())}:${pad2(dt.getMinutes())}${dt.getSeconds() ? ':' + pad2(dt.getSeconds()) : ''}`;
            }
            return dStr;
          }
          if (rawCell.t === 'n' && rawCell.z && XLSX.SSF && typeof XLSX.SSF.is_date === 'function' && XLSX.SSF.is_date(rawCell.z)) {
            const parsed = XLSX.SSF.parse_date_code(rawCell.v);
            if (parsed && parsed.y && parsed.m && parsed.d) {
              const dStr = `${pad2(parsed.d)}/${pad2(parsed.m)}/${parsed.y}`;
              if (parsed.H || parsed.M || parsed.S) {
                return `${dStr} ${pad2(parsed.H)}:${pad2(parsed.M)}${parsed.S ? ':' + pad2(parsed.S) : ''}`;
              }
              return dStr;
            }
          }
          return null;
        };

        // Demais linhas: Dados fiéis à planilha de origem (datas em DD/MM/AAAA, moedas, zeros à esquerda, etc.)
        const rows = [];
        for (let r = 1; r < jsonData.length; r++) {
          const rowData = jsonData[r];
          // Ignora linhas totalmente vazias
          if (rowData.every(val => String(val).trim() === '')) continue;

          const cells = {};
          rawColumns.forEach((col, cIdx) => {
            const addr = XLSX.utils.encode_cell({ r: startRow + r, c: startCol + cIdx });
            const rawCell = sheet[addr];
            const brDate = formatExcelDateCell(rawCell);
            if (brDate !== null) {
              cells[col.id] = brDate;
            } else {
              let cellText = rowData[cIdx] !== undefined ? String(rowData[cIdx]) : '';
              if (rawCell && typeof rawCell.w === 'string' && rawCell.w.trim() !== '') {
                cellText = rawCell.w;
              }
              cells[col.id] = cellText.trim();
            }
          });

          rows.push({
            id: `row_${r}`,
            hidden: false,
            cells: cells
          });
        }

        parsedExcelData = {
          fileName: file.name,
          columns: rawColumns,
          rows: rows
        };

        // Atualiza UI de Prévia
        const dropzoneContent = document.getElementById('dropzoneContent');
        const previewCard = document.getElementById('filePreviewCard');
        if (dropzoneContent) dropzoneContent.style.display = 'none';
        if (previewCard) previewCard.style.display = 'block';

        const nameEl = document.getElementById('previewFileName');
        const rowEl = document.getElementById('previewRowCount');
        const colEl = document.getElementById('previewColCount');
        const sumEl = document.getElementById('previewColsSummary');

        if (nameEl) nameEl.textContent = file.name;
        if (rowEl) rowEl.textContent = rows.length;
        if (colEl) colEl.textContent = rawColumns.length;
        if (sumEl) sumEl.textContent = 'Colunas: ' + rawColumns.map(c => c.label).slice(0, 6).join(', ') + (rawColumns.length > 6 ? '...' : '');

        // Sugere Título se estiver em branco
        const titleInput = document.getElementById('reportTitle');
        if (titleInput && !titleInput.value.trim()) {
          const cleanName = file.name.replace(/\.[^/.]+$/, '').replace(/[_\\-]/g, ' ');
          const sug = cleanName.charAt(0).toUpperCase() + cleanName.slice(1);
          titleInput.value = sug;
          handleReportTitleInput(sug);
        }

        // Atualiza cálculo da divisão
        recalculateDivisionPreview();

      } catch (err) {
        console.error('Erro ao processar planilha:', err);
        const errEl = document.getElementById('newReportError');
        const errTxt = document.getElementById('newReportErrorText');
        if (errEl && errTxt) {
          errTxt.textContent = err.message || 'Falha ao ler planilha Excel.';
          errEl.style.display = 'flex';
        }
      }
    };
    reader.readAsArrayBuffer(file);
  }

  window.clearLoadedFile = function (e) {
    if (e) { e.preventDefault(); e.stopPropagation(); }
    parsedExcelData = null;
    const dropzoneContent = document.getElementById('dropzoneContent');
    const previewCard = document.getElementById('filePreviewCard');
    const fileInput = document.getElementById('excelFileInput');

    if (dropzoneContent) dropzoneContent.style.display = 'block';
    if (previewCard) previewCard.style.display = 'none';
    if (fileInput) fileInput.value = '';

    recalculateDivisionPreview();
  };

  window.useSampleTemplate = function () {
    const sampleCols = [
      { id: 'col_masp', label: 'Masp/Admissão', type: 'text', width: 140, hidden: false },
      { id: 'col_nome', label: 'Nome do Servidor', type: 'text', width: 260, hidden: false },
      { id: 'col_cargo', label: 'Cargo/Função', type: 'text', width: 200, hidden: false },
      { id: 'col_unidade', label: 'Unidade de Lotação', type: 'text', width: 240, hidden: false },
      { id: 'col_municipio', label: 'Município', type: 'text', width: 180, hidden: false },
      { id: 'col_situacao', label: 'Situação Funcional', type: 'text', width: 180, hidden: false }
    ];

    const sampleRows = [];
    for (let i = 1; i <= 15; i++) {
      sampleRows.push({
        id: `row_${i}`,
        hidden: false,
        cells: {
          col_masp: `1000${i}0-1`,
          col_nome: `SERVIDOR MODELO DE EXEMPLO ${i}`,
          col_cargo: 'ANALISTA EDUCACIONAL',
          col_unidade: 'SRE - REGIONAL MODELO',
          col_municipio: 'MINAS GERAIS',
          col_situacao: 'EFETIVO'
        }
      });
    }

    parsedExcelData = {
      fileName: 'Modelo_Padrao_SisRel.xlsx',
      columns: sampleCols,
      rows: sampleRows
    };

    const dropzoneContent = document.getElementById('dropzoneContent');
    const previewCard = document.getElementById('filePreviewCard');
    if (dropzoneContent) dropzoneContent.style.display = 'none';
    if (previewCard) previewCard.style.display = 'block';

    document.getElementById('previewFileName').textContent = 'Modelo_Padrao_SisRel.xlsx';
    document.getElementById('previewRowCount').textContent = sampleRows.length;
    document.getElementById('previewColCount').textContent = sampleCols.length;
    document.getElementById('previewColsSummary').textContent = 'Colunas: ' + sampleCols.map(c => c.label).join(', ');

    const titleInput = document.getElementById('reportTitle');
    if (titleInput && !titleInput.value.trim()) {
      titleInput.value = 'Relatório Geral de Servidores';
      handleReportTitleInput('Relatório Geral de Servidores');
    }

    recalculateDivisionPreview();
  };

  // ==========================================
  // CONFIGURAÇÃO DA DIVISÃO POR TAXADOR
  // ==========================================
  window.toggleTaxadorDivisionSection = function (checked) {
    const sec = document.getElementById('taxadorDivisionSection');
    if (sec) {
      sec.style.display = checked ? 'block' : 'none';
      if (checked) {
        if (window.filterDivisionUsers) window.filterDivisionUsers();
        recalculateDivisionPreview();
      }
    }
  };

  window.filterDivisionUsers = function (changeSelection) {
    if (changeSelection === undefined) changeSelection = true;
    const filterEl = document.getElementById('divisionProfileFilter');
    const prof = filterEl ? filterEl.value.trim().toLowerCase() : '';
    const searchEl = document.getElementById('divisionUserSearch');
    const search = searchEl ? searchEl.value.toLowerCase().trim() : '';
    const items = document.querySelectorAll('#taxadoresListContainer .taxador-checkbox-item');

    let visibleCount = 0;
    items.forEach(item => {
      const itemProf = (item.dataset.profile || '').trim().toLowerCase();
      const itemSearch = (item.dataset.search || '').toLowerCase();

      // Quando filtrar pelo perfil, deve aparecer APENAS os usuários com aquele perfil!
      const matchesProf = !prof || (itemProf === prof);
      const matchesSearch = !search || itemSearch.includes(search);

      if (matchesProf && matchesSearch) {
        item.style.setProperty('display', 'flex', 'important');
        visibleCount++;
        if (changeSelection && prof) {
          const cb = item.querySelector('.taxador-selector-checkbox');
          if (cb) cb.checked = true;
        }
      } else {
        item.style.setProperty('display', 'none', 'important');
        if (changeSelection && prof) {
          const cb = item.querySelector('.taxador-selector-checkbox');
          if (cb) cb.checked = false;
        }
      }
    });

    if (window.updateDivisionCounters) window.updateDivisionCounters();
    recalculateDivisionPreview();
  };

  window.selectVisibleTaxadores = function (selectAll) {
    const items = document.querySelectorAll('#taxadoresListContainer .taxador-checkbox-item');
    items.forEach(item => {
      if (item.style.display !== 'none') {
        const cb = item.querySelector('.taxador-selector-checkbox');
        if (cb) cb.checked = selectAll;
      }
    });
    recalculateDivisionPreview();
  };

  window.selectAllTaxadores = function (selectAll) {
    document.querySelectorAll('.taxador-selector-checkbox').forEach(cb => {
      cb.checked = selectAll;
    });
    recalculateDivisionPreview();
  };

  window.updateDivisionCounters = function () {
    const checkedBoxes = document.querySelectorAll('.taxador-selector-checkbox:checked');
    const counterEl = document.getElementById('divisionSelectedCounter');
    if (counterEl) {
      counterEl.textContent = `${checkedBoxes.length} selecionado(s)`;
    }
  };

  window.addCustomTaxador = function () {
    const input = document.getElementById('customTaxadorName');
    if (!input) return;
    const name = input.value.trim();
    if (!name) return;

    const container = document.getElementById('taxadoresListContainer');
    if (!container) return;

    const id = 'custom_taxador_' + Date.now();
    const label = document.createElement('label');
    label.className = 'taxador-checkbox-item';
    label.dataset.profile = 'Avulso';
    label.dataset.search = name.toLowerCase();
    label.style.cssText = 'display: flex; align-items: center; justify-content: space-between; padding: 6px 10px; border-radius: var(--radius-sm); background: rgba(245, 158, 11, 0.08); cursor: pointer; transition: var(--transition);';
    label.innerHTML = `
      <div style="display: flex; align-items: center; gap: 10px;">
        <input type="checkbox" class="taxador-selector-checkbox" value="${id}" data-name="${name}" data-email="" checked style="accent-color: #f59e0b; width: 16px; height: 16px;" onchange="recalculateDivisionPreview()" />
        <div>
          <strong style="font-size: 0.82rem; color: #fff;">${name}</strong>
          <span style="font-size: 0.72rem; color: #fbbf24; margin-left: 6px;">(Adicionado)</span>
        </div>
      </div>
      <span class="badge badge-warning" style="font-size: 0.68rem;">Taxador Avulso</span>
    `;

    container.appendChild(label);
    input.value = '';
    recalculateDivisionPreview();
  };

  window.recalculateDivisionPreview = function () {
    if (window.updateDivisionCounters) window.updateDivisionCounters();
    const detailsEl = document.getElementById('divisionSummaryDetails');
    if (!detailsEl) return;

    const checkedBoxes = Array.from(document.querySelectorAll('.taxador-selector-checkbox:checked'));
    const totalTaxadores = checkedBoxes.length;
    const totalRows = parsedExcelData && parsedExcelData.rows ? parsedExcelData.rows.length : 0;

    if (totalTaxadores === 0) {
      detailsEl.innerHTML = '<span style="color: #f87171;">⚠️ Nenhum taxador selecionado. Marque ao menos 1 taxador para aplicar a divisão.</span>';
      return;
    }

    if (totalRows === 0) {
      detailsEl.innerHTML = `<strong>${totalTaxadores}</strong> taxador(es) selecionado(s). Carregue uma planilha para ver a quantidade exata de linhas por pessoa.`;
      return;
    }

    const perTaxador = Math.floor(totalRows / totalTaxadores);
    const sobra = totalRows % totalTaxadores;

    let html = `
      <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px; margin-bottom: 8px;">
        <div style="background: rgba(0,0,0,0.25); padding: 8px 10px; border-radius: 6px;">
          <span style="color: var(--text-dim); display: block; font-size: 0.72rem;">Total Registros</span>
          <strong style="color: #fff; font-size: 1.05rem;">${totalRows}</strong>
        </div>
        <div style="background: rgba(0,0,0,0.25); padding: 8px 10px; border-radius: 6px;">
          <span style="color: var(--text-dim); display: block; font-size: 0.72rem;">Taxadores</span>
          <strong style="color: #a5b4fc; font-size: 1.05rem;">${totalTaxadores}</strong>
        </div>
        <div style="background: rgba(0,0,0,0.25); padding: 8px 10px; border-radius: 6px;">
          <span style="color: var(--text-dim); display: block; font-size: 0.72rem;">Por Taxador</span>
          <strong style="color: #34d399; font-size: 1.05rem;">${perTaxador} registros</strong>
        </div>
        <div style="background: rgba(0,0,0,0.25); padding: 8px 10px; border-radius: 6px;">
          <span style="color: var(--text-dim); display: block; font-size: 0.72rem;">Sobra Manual</span>
          <strong style="color: ${sobra > 0 ? '#fbbf24' : '#94a3b8'}; font-size: 1.05rem;">${sobra} sem atribuição</strong>
        </div>
      </div>
    `;

    if (sobra > 0) {
      html += `
        <div style="color: #fde68a; font-size: 0.78rem;">
          &bull; Cada um dos <strong>${totalTaxadores}</strong> taxadores receberá exatamente <strong>${perTaxador}</strong> registros.<br/>
          &bull; Os <strong>${sobra}</strong> registros restantes ficarão <em>sem taxador atribuído</em> para que você faça a distribuição manual.
        </div>
      `;
    } else {
      html += `
        <div style="color: #a7f3d0; font-size: 0.78rem;">
          &bull; Divisão perfeitamente exata! Cada taxador receberá exatamente <strong>${perTaxador}</strong> registros (sobra: 0).
        </div>
      `;
    }

    detailsEl.innerHTML = html;
  };

  // Submissão da Criação do Relatório
  window.submitNewReport = async function (e) {
    e.preventDefault();
    if (!window.__IS_ADMIN__) {
      alert('Apenas o administrador pode criar novos relatórios.');
      return;
    }
    const btn = document.getElementById('btnSubmitReport');
    const errEl = document.getElementById('newReportError');
    const errTxt = document.getElementById('newReportErrorText');
    if (errEl) errEl.style.display = 'none';

    if (!parsedExcelData || !parsedExcelData.rows || parsedExcelData.rows.length === 0) {
      if (errEl && errTxt) {
        errTxt.textContent = 'Por favor, selecione uma planilha Excel válida ou utilize o modelo padrão.';
        errEl.style.display = 'flex';
      }
      return;
    }

    const title = document.getElementById('reportTitle').value.trim();
    const tableName = document.getElementById('reportTableName').value.trim() || generateTableId(title);
    const deadline = document.getElementById('reportDeadline').value;
    const isEditable = document.getElementById('reportIsEditable').checked;
    const description = document.getElementById('reportDescription').value.trim();
    const instructions = document.getElementById('reportInstructions').value.trim();

    // Taxadores selecionados
    const enableDivision = document.getElementById('enableTaxadorDivision').checked;
    const selectedTaxadores = [];
    if (enableDivision) {
      document.querySelectorAll('.taxador-selector-checkbox:checked').forEach(cb => {
        selectedTaxadores.push({
          id: cb.value,
          name: cb.dataset.name,
          email: cb.dataset.email || ''
        });
      });

      if (selectedTaxadores.length === 0) {
        if (errEl && errTxt) {
          errTxt.textContent = 'A opção de divisão está ativada, mas nenhum taxador foi selecionado.';
          errEl.style.display = 'flex';
        }
        return;
      }
    }

    btn.disabled = true;
    btn.innerHTML = 'Processando e Salvando...';

    try {
      const allowedViewers = [];
      document.querySelectorAll('#newAllowedViewersList .new-allowed-viewer-cb:checked').forEach(cb => {
        const email = (cb.dataset.email || cb.value || '').toLowerCase().trim();
        if (email && !allowedViewers.includes(email)) {
          allowedViewers.push(email);
        }
      });

      const payload = {
        title: title,
        tableName: tableName,
        deadline: deadline,
        isEditable: isEditable,
        description: description,
        instructions: instructions,
        fileName: parsedExcelData.fileName,
        columns: parsedExcelData.columns,
        rows: parsedExcelData.rows,
        enableTaxadorDivision: enableDivision,
        selectedTaxadores: selectedTaxadores,
        allowedViewers: allowedViewers,
        createdBy: window.__CURRENT_USER__ ? window.__CURRENT_USER__.email : ''
      };

      const res = await apiFetch(window.__SISREL_API_BASE__ + '/reports', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });

      if (!res.ok) {
        const errorMsg = await getApiErrorMessage(res, 'Erro ao salvar relatório no servidor.');
        throw new Error(errorMsg);
      }
      const json = await res.json();

      // Redireciona diretamente para a nova planilha criada!
      window.location.href = window.__SISREL_BASE_URL__ + '/index.php?report=' + encodeURIComponent(json.id);

    } catch (err) {
      console.error(err);
      btn.disabled = false;
      btn.innerHTML = 'Criar Relatório';
      if (errEl && errTxt) {
        errTxt.textContent = err.message || 'Falha ao salvar relatório.';
        errEl.style.display = 'flex';
      }
    }
  };

  // ==========================================
  // DASHBOARD: ATRIBUIÇÃO DE ACESSO & TRAVA
  // ==========================================
  window.filterReportCards = function () {
    const q = (document.getElementById('reportSearchInput')?.value || '').toLowerCase().trim();
    const status = document.getElementById('reportStatusFilter')?.value || 'all';
    const userFilter = document.getElementById('reportUserFilter')?.value || 'all';

    document.querySelectorAll('.report-card').forEach(card => {
      const title = card.dataset.title || '';
      const table = card.dataset.table || '';
      const isLocked = card.dataset.locked === '1';
      const isMine = card.dataset.mine === '1';

      let matchSearch = !q || title.includes(q) || table.includes(q);
      let matchStatus = (status === 'all') || (status === 'locked' && isLocked) || (status === 'unlocked' && !isLocked);
      let matchUser = (userFilter === 'all') || (userFilter === 'mine' && isMine);

      card.style.display = (matchSearch && matchStatus && matchUser) ? 'flex' : 'none';
    });
  };

  window.toggleReportLock = async function (reportId, currentIsLocked) {
    const newEditable = currentIsLocked ? true : false;
    try {
      const res = await apiFetch(window.__SISREL_API_BASE__ + '/reports/' + encodeURIComponent(reportId) + '/lock', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ isEditable: newEditable })
      });
      if (!res.ok) {
        const errorMsg = await getApiErrorMessage(res, 'Falha ao alternar trava.');
        throw new Error(errorMsg);
      }
      reloadSisRelView();
    } catch (err) {
      alert('Erro ao alterar status de trava: ' + err.message);
    }
  };

  window.deleteReport = async function (reportId, reportTitle) {
    const confirmed = await showAppConfirm(
      `Deseja realmente EXCLUIR DEFINITIVAMENTE o relatório "${reportTitle}" e todos os seus registros do disco?`,
      'Excluir Relatório',
      'danger',
      'Sim, Excluir',
      'Cancelar'
    );
    if (!confirmed) {
      return;
    }

    try {
      const res = await apiFetch(window.__SISREL_API_BASE__ + '/reports/' + encodeURIComponent(reportId), {
        method: 'DELETE'
      });
      if (!res.ok) {
        const errorMsg = await getApiErrorMessage(res, 'Falha ao excluir relatório.');
        throw new Error(errorMsg);
      }
      window.location.href = window.__SISREL_BASE_URL__ + '/index.php?tab=reports';
    } catch (err) {
      alert('Erro ao excluir: ' + err.message);
    }
  };

  window.openAssignModal = function (reportId, title, currentEmails) {
    document.getElementById('assignModalReportId').value = reportId;
    document.getElementById('assignModalReportTitle').textContent = title;

    const list = document.getElementById('assignUsersList');
    list.innerHTML = 'Carregando lista de usuários...';
    openModal('assignModal');

    // Carrega usuários da API
    fetch(window.__SISREL_API_BASE__ + '/users')
      .then(res => res.json())
      .then(data => {
        const users = data.users || [];
        const currentLower = (currentEmails || []).map(e => String(e).toLowerCase().trim());
        list.innerHTML = '';

        users.forEach(u => {
          const emailClean = (u.email || '').toLowerCase().trim();
          const isChecked = currentLower.includes(emailClean);

          const item = document.createElement('label');
          item.style.cssText = 'display: flex; align-items: center; justify-content: space-between; padding: 6px 10px; border-radius: var(--radius-sm); background: rgba(255, 255, 255, 0.03); cursor: pointer;';
          item.innerHTML = `
            <div style="display: flex; align-items: center; gap: 10px;">
              <input type="checkbox" class="assign-user-checkbox" value="${emailClean}" data-name="${u.name}" ${isChecked ? 'checked' : ''} style="accent-color: #6366f1; width: 16px; height: 16px;" />
              <div>
                <strong style="font-size: 0.82rem; color: #fff;">${u.name}</strong>
                <span style="font-size: 0.72rem; color: var(--text-dim); margin-left: 6px;">(${emailClean})</span>
              </div>
            </div>
            <span class="badge badge-neutral" style="font-size: 0.68rem;">${u.profileId || ''}</span>
          `;
          list.appendChild(item);
        });
      })
      .catch(err => {
        list.innerHTML = '<span style="color: #ef4444;">Erro ao carregar usuários.</span>';
      });
  };

  window.closeAssignModal = function (e) {
    if (e && e.target !== e.currentTarget) return;
    closeModal('assignModal');
  };

  window.addCustomAssignEmail = function () {
    const input = document.getElementById('customAssignEmail');
    const email = (input.value || '').trim().toLowerCase();
    if (!email || !email.includes('@')) return;

    const list = document.getElementById('assignUsersList');
    const item = document.createElement('label');
    item.style.cssText = 'display: flex; align-items: center; justify-content: space-between; padding: 6px 10px; border-radius: var(--radius-sm); background: rgba(99, 102, 241, 0.08); cursor: pointer;';
    item.innerHTML = `
      <div style="display: flex; align-items: center; gap: 10px;">
        <input type="checkbox" class="assign-user-checkbox" value="${email}" data-name="${email}" checked style="accent-color: #6366f1; width: 16px; height: 16px;" />
        <div>
          <strong style="font-size: 0.82rem; color: #fff;">${email}</strong>
        </div>
      </div>
      <span class="badge badge-warning" style="font-size: 0.68rem;">Avulso</span>
    `;
    list.appendChild(item);
    input.value = '';
  };

  window.submitReportAssignments = async function (e) {
    e.preventDefault();
    const reportId = document.getElementById('assignModalReportId').value;
    const emails = [];
    const names = [];

    document.querySelectorAll('.assign-user-checkbox:checked').forEach(cb => {
      emails.push(cb.value);
      names.push(cb.dataset.name || cb.value);
    });

    try {
      const res = await apiFetch(window.__SISREL_API_BASE__ + '/reports/' + encodeURIComponent(reportId) + '/assignments', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ assignedUserEmails: emails, assignedUserNames: names })
      });
      if (!res.ok) {
        const errorMsg = await getApiErrorMessage(res, 'Falha ao salvar permissões.');
        throw new Error(errorMsg);
      }
      closeAssignModal();
      window.location.reload();
    } catch (err) {
      alert('Erro ao salvar permissões: ' + err.message);
    }
  };

  // ==========================================
  // VISUALIZADOR DE PLANILHA (REPORT VIEWER)
  // ==========================================
  window.handleCellBlur = function (element, rowId, colId) {
    const newVal = element.innerText.trim();
    if (!window.__CURRENT_REPORT__) return;

    // Regra Taxador: só edita coluna de Análise nas linhas atribuídas a ele
    if (window.__IS_TAXADOR__) {
      const isAnalise = Array.isArray(window.__ANALISE_COL_IDS__) && window.__ANALISE_COL_IDS__.includes(colId);
      const tr = document.getElementById(rowId);
      const isMine = tr && tr.dataset.mine === '1';
      if (!isAnalise || !isMine) {
        return;
      }
    }

    const rows = window.__CURRENT_REPORT__.rows || [];
    const row = rows.find(r => r.id === rowId);
    if (row) {
      if (!row.cells) row.cells = {};
      const oldVal = row.cells[colId] || '';
      if (oldVal !== newVal) {
        row.cells[colId] = newVal;
        markReportModified();
      }
    }
  };

  window.handleCellKeyDown = function (e, element) {
    if (e.key === 'Enter') {
      e.preventDefault();
      element.blur();
    }
  };

  window.changeRowTaxador = async function (rowId, taxadorName) {
    if (!window.__IS_ADMIN__) {
      alert('Apenas o administrador pode editar a relação de atribuição de taxadores.');
      return;
    }
    if (!window.__CURRENT_REPORT__) {
      alert('Dados do relatório não carregados. Recarregue a página.');
      return;
    }
    const taxadorColId = window.__TAXADOR_COL_ID__ || 'taxador_responsavel';
    const rows = window.__CURRENT_REPORT__.rows || [];
    const row = rows.find(r => String(r.id) === String(rowId));

    if (!row) {
      alert('Não foi possível localizar o registro para atualizar o taxador.');
      return;
    }

    if (!row.cells) row.cells = {};
    row.cells[taxadorColId] = taxadorName;

    // Garante que o taxador selecionado passe a constar nas opções da coluna
    if (taxadorName) {
      const col = (window.__CURRENT_REPORT__.columns || []).find(
        c => c.id === taxadorColId || /taxador/i.test(c.label || '') || /respons[aá]vel/i.test(c.label || '')
      );
      if (col) {
        if (!Array.isArray(col.options)) col.options = [];
        if (!col.options.includes(taxadorName)) {
          col.options.push(taxadorName);
        }
      }
    }

    markReportModified();

    // Atualiza atributo no elemento TR
    const tr = document.getElementById(String(rowId));
    if (tr) {
      tr.dataset.taxador = (taxadorName || '').toLowerCase().trim();
    }

    // Salva e recarrega para manter tudo 100% sincronizado
    await saveAllReportChanges();
  };

  window.toggleRowLock = function (rowId) {
    if (!window.__IS_ADMIN__) return;
    if (!window.__CURRENT_REPORT__) {
      alert('Dados do relatório não carregados. Recarregue a página.');
      return;
    }
    const rows = window.__CURRENT_REPORT__.rows || [];
    const row = rows.find(r => r.id === rowId);
    if (row) {
      row.locked = !row.locked;
      markReportModified();
      saveAllReportChanges();
    }
  };

  window.toggleColumnLock = function (colId) {
    if (!window.__IS_ADMIN__) return;
    if (!window.__CURRENT_REPORT__) {
      alert('Dados do relatório não carregados. Recarregue a página.');
      return;
    }
    const cols = window.__CURRENT_REPORT__.columns || [];
    const col = cols.find(c => c.id === colId);
    if (col) {
      col.locked = !col.locked;
      markReportModified();
      saveAllReportChanges();
    }
  };

  // Ocultar Coluna
  window.hideColumn = function (colId) {
    if (!window.__IS_ADMIN__) return;
    if (!window.__CURRENT_REPORT__) {
      alert('Dados do relatório não carregados. Recarregue a página.');
      return;
    }
    const cols = window.__CURRENT_REPORT__.columns || [];
    const col = cols.find(c => c.id === colId);
    if (col) {
      col.hidden = true;
      markReportModified();
      saveAllReportChanges();
    }
  };

  // Reexibir Todas as Colunas Ocultas
  window.restoreHiddenColumns = function () {
    if (!window.__IS_ADMIN__) return;
    if (!window.__CURRENT_REPORT__) return;
    let count = 0;
    (window.__CURRENT_REPORT__.columns || []).forEach(c => {
      if (c.hidden) {
        c.hidden = false;
        count++;
      }
    });
    if (count > 0) {
      markReportModified();
      saveAllReportChanges();
    }
  };

  // Ocultar Linha
  window.hideRow = function (rowId) {
    if (!window.__IS_ADMIN__) return;
    if (!window.__CURRENT_REPORT__) return;
    const rows = window.__CURRENT_REPORT__.rows || [];
    const row = rows.find(r => r.id === rowId);
    if (row) {
      row.hidden = true;
      const tr = document.getElementById(rowId);
      if (tr) tr.style.display = 'none';
      markReportModified();
      saveAllReportChanges();
    }
  };

  // Reexibir Todas as Linhas Ocultas
  window.restoreHiddenRows = function () {
    if (!window.__IS_ADMIN__) return;
    if (!window.__CURRENT_REPORT__) return;
    let count = 0;
    (window.__CURRENT_REPORT__.rows || []).forEach(r => {
      if (r.hidden) {
        r.hidden = false;
        count++;
      }
    });
    if (count > 0) {
      markReportModified();
      saveAllReportChanges();
    }
  };

  // Alteração de Célula com Lista de Seleção (Dropdown)
  window.handleSelectCellChange = function (selectEl, rowId, colId) {
    const newVal = selectEl.value;
    if (!window.__CURRENT_REPORT__) return;

    // Regra Taxador: só edita coluna de Análise nas linhas atribuídas a ele
    if (window.__IS_TAXADOR__) {
      const isAnalise = Array.isArray(window.__ANALISE_COL_IDS__) && window.__ANALISE_COL_IDS__.includes(colId);
      const tr = document.getElementById(rowId);
      const isMine = tr && tr.dataset.mine === '1';
      if (!isAnalise || !isMine) {
        return;
      }
    }

    const rows = window.__CURRENT_REPORT__.rows || [];
    const row = rows.find(r => r.id === rowId);
    if (row) {
      if (!row.cells) row.cells = {};
      row.cells[colId] = newVal;
      markReportModified();
    }
  };

  function markReportModified() {
    reportModified = true;
    const btn = document.getElementById('btnSaveReportChanges');
    if (btn) {
      btn.style.opacity = '1';
      btn.style.pointerEvents = 'auto';
      btn.classList.add('pulse');
    }
  }

  function findAnaliseCellInput(rowId, colId) {
    return Array.from(document.querySelectorAll('.analise-row-input')).find(
      el => String(el.dataset.rowId) === String(rowId) && String(el.dataset.colId) === String(colId)
    ) || null;
  }

  function findAnaliseSaveButton(rowId, colId) {
    return Array.from(document.querySelectorAll('.btn-row-save-analise')).find(
      el => String(el.dataset.saveRow) === String(rowId) && String(el.dataset.saveCol) === String(colId)
    ) || null;
  }

  window.markRowAnaliseDirty = function (rowId, colId) {
    const saveBtn = findAnaliseSaveButton(rowId, colId);
    if (saveBtn) {
      saveBtn.style.display = 'inline-flex';
    }
  };

  window.focusRowAnaliseCell = function (rowId, colId) {
    const inputEl = findAnaliseCellInput(rowId, colId);
    if (inputEl) {
      inputEl.focus();
      if (inputEl.getAttribute('contenteditable') === 'true') {
        try {
          const range = document.createRange();
          const sel = window.getSelection();
          range.selectNodeContents(inputEl);
          range.collapse(false);
          sel.removeAllRanges();
          sel.addRange(range);
        } catch (e) {}
      }
    }
    window.markRowAnaliseDirty(rowId, colId);
  };

  window.saveSingleRowAnalise = async function (rowId, colId, btnEl) {
    if (!window.__CURRENT_REPORT__ || !window.__CURRENT_REPORT__.id) return;
    const inputEl = findAnaliseCellInput(rowId, colId);
    if (!inputEl) return;

    const newVal = (inputEl.tagName === 'SELECT')
      ? String(inputEl.value || '').trim()
      : String(inputEl.innerText || '').trim();

    const saveBtn = btnEl || findAnaliseSaveButton(rowId, colId);
    const origHtml = saveBtn ? saveBtn.innerHTML : '';
    if (saveBtn) {
      saveBtn.disabled = true;
      saveBtn.innerHTML = '...';
    }

    try {
      const res = await apiFetch(
        window.__SISREL_API_BASE__ + '/reports/' + encodeURIComponent(window.__CURRENT_REPORT__.id) + '/row',
        {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            rowId: String(rowId),
            cells: { [colId]: newVal }
          })
        }
      );

      if (!res.ok) {
        const errorMsg = await getApiErrorMessage(res, 'Falha ao salvar registro.');
        throw new Error(errorMsg);
      }

      const rows = window.__CURRENT_REPORT__.rows || [];
      const row = rows.find(r => String(r.id) === String(rowId));
      if (row) {
        if (!row.cells) row.cells = {};
        row.cells[colId] = newVal;
      }

      if (saveBtn) {
        saveBtn.innerHTML = '✓';
        setTimeout(() => {
          saveBtn.style.display = 'none';
          saveBtn.innerHTML = origHtml;
          saveBtn.disabled = false;
        }, 900);
      }

      const anyOtherDirty = Array.from(document.querySelectorAll('.btn-row-save-analise'))
        .some(b => b !== saveBtn && b.style.display !== 'none');
      if (!anyOtherDirty) {
        reportModified = false;
        const mainBtn = document.getElementById('btnSaveReportChanges');
        if (mainBtn) {
          mainBtn.style.opacity = '0.6';
          mainBtn.style.pointerEvents = 'none';
          mainBtn.classList.remove('pulse');
        }
      }
    } catch (err) {
      alert('Erro ao salvar registro: ' + err.message);
      if (saveBtn) {
        saveBtn.innerHTML = origHtml;
        saveBtn.disabled = false;
      }
    }
  };

  window.saveAllReportChanges = async function () {
    if (!window.__CURRENT_REPORT__) return;
    const btn = document.getElementById('btnSaveReportChanges');
    if (btn) {
      btn.innerHTML = 'Salvando...';
      btn.disabled = true;
    }

    try {
      const res = await apiFetch(window.__SISREL_API_BASE__ + '/reports/' + encodeURIComponent(window.__CURRENT_REPORT__.id), {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(window.__CURRENT_REPORT__)
      });

      if (!res.ok) {
        const errorMsg = await getApiErrorMessage(res, 'Falha ao salvar no servidor.');
        throw new Error(errorMsg);
      }

      reportModified = false;
      if (btn) {
        btn.innerHTML = '✓ Salvo com Sucesso';
      }
      setTimeout(() => {
        reloadSisRelView();
      }, 250);
    } catch (err) {
      alert('Erro ao salvar alterações na planilha: ' + err.message);
      if (btn) {
        btn.innerHTML = 'Salvar Alterações';
        btn.disabled = false;
      }
    }
  };

  window.handleTableSearch = function (q) {
    const cleanQ = (q || '').toLowerCase().trim();
    document.querySelectorAll('#spreadsheetBody tr').forEach(tr => {
      const text = tr.innerText.toLowerCase();
      tr.style.display = (!cleanQ || text.includes(cleanQ)) ? '' : 'none';
    });
  };

  window.handleTaxadorFilterChange = function (val) {
    const cleanVal = (val || '').toLowerCase().trim();
    const currentUser = window.__CURRENT_USER__ ? (window.__CURRENT_USER__.name || '').toLowerCase().trim() : '';

    document.querySelectorAll('#spreadsheetBody tr').forEach(tr => {
      const rowTaxador = (tr.dataset.taxador || '').toLowerCase().trim();

      if (cleanVal === 'all') {
        tr.style.display = '';
      } else if (cleanVal === 'mine') {
        const isMine = tr.dataset.mine === '1' || (rowTaxador !== '' && currentUser !== '' && (rowTaxador === currentUser || currentUser.includes(rowTaxador) || rowTaxador.includes(currentUser)));
        tr.style.display = isMine ? '' : 'none';
      } else if (cleanVal === 'unassigned') {
        tr.style.display = (rowTaxador === '') ? '' : 'none';
      } else {
        tr.style.display = (rowTaxador === cleanVal) ? '' : 'none';
      }
    });
  };

  // Exportação para Excel (.xlsx) nativa
  window.exportReportToExcel = function () {
    if (!window.__CURRENT_REPORT__ || typeof XLSX === 'undefined') {
      alert('Não foi possível exportar a planilha.');
      return;
    }

    const report = window.__CURRENT_REPORT__;
    const cols = (report.columns || []).filter(c => !c.hidden);
    const rows = (report.rows || []).filter(r => !r.hidden);

    const aoa = [];
    // Cabeçalho
    aoa.push(cols.map(c => c.label));

    // Linhas
    rows.forEach(r => {
      const rowArr = [];
      cols.forEach(c => {
        rowArr.push(r.cells ? (r.cells[c.id] || '') : '');
      });
      aoa.push(rowArr);
    });

    const ws = XLSX.utils.aoa_to_sheet(aoa);
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Relatório');

    const fileName = (report.title || 'Relatorio').replace(/[^a-zA-Z0-9_\-\s]/g, '') + '.xlsx';
    XLSX.writeFile(wb, fileName);
  };

  // Exportação para HTML Nativa (Documento completo, estilizado e pronto para impressão/PDF)
  window.exportReportToHTML = function () {
    if (!window.__CURRENT_REPORT__) {
      alert('Não foi possível exportar a planilha.');
      return;
    }

    const report = window.__CURRENT_REPORT__;
    const cols = (report.columns || []).filter(c => !c.hidden);
    const rows = (report.rows || []).filter(r => !r.hidden);
    const dateNow = new Date().toLocaleDateString('pt-BR');

    let headersHtml = cols.map(c => `<th style="padding: 10px 12px; background: #131b2e; color: #94a3b8; font-weight: 700; border-bottom: 2px solid #2d3748; border-right: 1px solid #1e293b; text-align: left; font-size: 12px;">${c.label}</th>`).join('');

    let rowsHtml = '';
    rows.forEach((r, idx) => {
      const bg = idx % 2 === 0 ? '#0f172a' : '#131c33';
      let cellsHtml = cols.map(c => {
        const val = r.cells ? (r.cells[c.id] || '') : '';
        const isTax = c.id === (window.__TAXADOR_COL_ID__ || 'taxador_responsavel');
        if (isTax && val) {
          return `<td style="padding: 8px 10px; border-bottom: 1px solid #1e293b; border-right: 1px solid #1e293b; font-size: 12px;"><span style="background: rgba(245, 158, 11, 0.15); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.3); border-radius: 9999px; padding: 2px 8px; font-weight: 600; font-size: 11px;">${val}</span></td>`;
        }
        return `<td style="padding: 8px 10px; border-bottom: 1px solid #1e293b; border-right: 1px solid #1e293b; font-size: 12px; color: #f8fafc;">${val || '-'}</td>`;
      }).join('');

      rowsHtml += `<tr style="background: ${bg};"><td style="padding: 8px 6px; text-align: center; color: #64748b; font-size: 11px; border-bottom: 1px solid #1e293b; border-right: 1px solid #1e293b; font-family: monospace;">${idx + 1}</td>${cellsHtml}</tr>`;
    });

    const fullHtml = `<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>${report.title || 'Relatório'} - SisRel</title>
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&family=JetBrains+Mono:wght@400;600&display=swap');
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; background: #0b0f19; color: #f8fafc; padding: 32px 24px; line-height: 1.5; }
    .container { max-width: 96%; margin: 0 auto; }
    .header-card { background: #121826; border: 1px solid #1e293b; border-radius: 12px; padding: 24px; margin-bottom: 24px; }
    .badge { display: inline-flex; align-items: center; padding: 4px 10px; border-radius: 9999px; font-size: 12px; font-weight: 600; }
    .table-container { background: #121826; border: 1px solid #1e293b; border-radius: 12px; overflow-x: auto; margin-bottom: 24px; }
    table { width: 100%; border-collapse: collapse; }
    .no-print-bar { display: flex; justify-content: flex-end; gap: 12px; margin-bottom: 16px; }
    .btn { background: #6366f1; color: #fff; border: none; padding: 8px 16px; border-radius: 8px; font-weight: 600; cursor: pointer; text-decoration: none; font-size: 13px; }
    @media print {
      body { background: #fff !important; color: #000 !important; padding: 0; }
      .no-print-bar { display: none !important; }
      .header-card, .table-container { background: #fff !important; border: 1px solid #ccc !important; box-shadow: none !important; }
      th { background: #f1f5f9 !important; color: #000 !important; border-bottom: 2px solid #000 !important; border-right: 1px solid #ccc !important; }
      td { color: #000 !important; border-bottom: 1px solid #ccc !important; border-right: 1px solid #ccc !important; }
      tr { background: #fff !important; }
    }
  </style>
</head>
<body>
  <div class="container">
    <div class="no-print-bar">
      <button class="btn" onclick="window.print()">🖨️ Imprimir / Salvar em PDF</button>
    </div>
    <div class="header-card">
      <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap;">
        <div>
          <h1 style="font-size: 24px; font-weight: 800; margin-bottom: 6px;">${report.title || 'Relatório de Dados'}</h1>
          <div style="font-family: 'JetBrains Mono', monospace; font-size: 12px; color: #94a3b8;">
            Tabela: <strong>${report.tableName || report.id}</strong> &bull; Gerado em: ${dateNow}
          </div>
        </div>
        <div style="display: flex; gap: 8px;">
          ${report.deadline ? `<span class="badge" style="background: rgba(245, 158, 11, 0.15); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.3);">Prazo: ${report.deadline}</span>` : ''}
          <span class="badge" style="background: rgba(99, 102, 241, 0.15); color: #818cf8; border: 1px solid rgba(99, 102, 241, 0.3);">${rows.length} registros</span>
        </div>
      </div>
      ${report.description ? `<p style="font-size: 13px; color: #94a3b8; margin-top: 12px;">${report.description}</p>` : ''}
    </div>

    <div class="table-container">
      <table>
        <thead>
          <tr>
            <th style="width: 45px; text-align: center; padding: 10px 4px; background: #131b2e; color: #64748b; font-weight: 700; border-bottom: 2px solid #2d3748; border-right: 1px solid #1e293b; font-size: 11px;">#</th>
            ${headersHtml}
          </tr>
        </thead>
        <tbody>
          ${rowsHtml}
        </tbody>
      </table>
    </div>

    <div style="text-align: center; font-size: 11px; color: #64748b; margin-top: 20px;">
      SisRel &bull; Sistema Integrado de Análise e Gestão de Relatórios &bull; Exportado em formato HTML autônomo
    </div>
  </div>
</body>
</html>`;

    const blob = new Blob([fullHtml], { type: 'text/html;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = (report.title || 'Relatorio').replace(/[^a-zA-Z0-9_\-\s]/g, '') + '.html';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  };

  // Inserir Nova Linha na Planilha
  window.addNewRowToReport = function () {
    if (!window.__IS_ADMIN__) {
      alert('Apenas o administrador pode inserir novas linhas na planilha.');
      return;
    }
    if (!window.__CURRENT_REPORT__) return;
    const rep = window.__CURRENT_REPORT__;
    if (!rep.rows) rep.rows = [];
    if (!rep.columns) rep.columns = [];

    const newRowId = 'row_' + Date.now();
    const newCells = {};

    rep.columns.forEach(c => {
      newCells[c.id] = '';
    });

    const newRow = {
      id: newRowId,
      hidden: false,
      cells: newCells
    };

    rep.rows.push(newRow);
    markReportModified();
    saveAllReportChanges();
  };

  // Excluir Linha da Planilha
  window.deleteRowFromReport = async function (rowId) {
    if (!window.__IS_ADMIN__) {
      alert('Apenas o administrador pode remover linhas da planilha.');
      return;
    }
    if (!window.__CURRENT_REPORT__) return;
    const confirmed = await showAppConfirm('Deseja realmente remover esta linha da planilha?', 'Remover Linha', 'danger', 'Sim, Remover', 'Cancelar');
    if (!confirmed) return;

    const rep = window.__CURRENT_REPORT__;
    rep.rows = (rep.rows || []).filter(r => r.id !== rowId);

    const tr = document.getElementById(rowId);
    if (tr) tr.remove();

    markReportModified();
    saveAllReportChanges();
  };

  // ==========================================
  // MODAL DE CONFIGURAÇÕES DO RELATÓRIO & REDIVISÃO
  // ==========================================
  window.openReportSettingsModal = function () {
    if (!window.__IS_ADMIN__) {
      alert('Acesso negado: apenas o Administrador pode acessar ou alterar as configurações do relatório.');
      return;
    }
    if (!window.__CURRENT_REPORT__) return;
    const rep = window.__CURRENT_REPORT__;

    const titleEl = document.getElementById('settingsReportTitle');
    const tableEl = document.getElementById('settingsReportTableName');
    const deadEl = document.getElementById('settingsReportDeadline');
    const editEl = document.getElementById('settingsReportIsEditable');
    const descEl = document.getElementById('settingsReportDescription');
    const instEl = document.getElementById('settingsReportInstructions');

    if (titleEl) titleEl.value = rep.title || '';
    if (tableEl) tableEl.value = rep.tableName || rep.id || '';
    if (deadEl) deadEl.value = rep.deadline || '';
    if (editEl) editEl.checked = rep.isEditable !== false;
    if (descEl) descEl.value = rep.description || '';
    if (instEl) instEl.value = rep.instructions || '';

    const redivCb = document.getElementById('enableRedivision');
    if (redivCb) redivCb.checked = false;
    toggleRedivisionSection(false);

    // Reseta filtros de servidores na redivisão
    const redivProfFilter = document.getElementById('redivisionProfileFilter');
    if (redivProfFilter) redivProfFilter.value = 'Taxador';
    const redivUserSearch = document.getElementById('redivisionUserSearch');
    if (redivUserSearch) redivUserSearch.value = '';

    document.querySelectorAll('#redivisionTaxadoresList .redivision-taxador-item').forEach(item => {
      const isTaxador = (item.dataset.profile || '').toLowerCase() === 'taxador';
      const cb = item.querySelector('.redivision-taxador-cb');
      if (cb) cb.checked = isTaxador;
    });

    if (window.filterRedivisionUsers) {
      window.filterRedivisionUsers();
    }

    // Popula outros usuários liberados para visualização
    const allowed = Array.isArray(rep.allowedViewers) ? rep.allowedViewers.map(e => String(e).toLowerCase().trim()) : [];
    document.querySelectorAll('#allowedViewersList .allowed-viewer-cb').forEach(cb => {
      const email = (cb.dataset.email || cb.value || '').toLowerCase().trim();
      cb.checked = allowed.includes(email);
    });
    if (window.updateSelectedViewersCount) window.updateSelectedViewersCount();
    if (window.filterAllowedViewersList) window.filterAllowedViewersList();

    openModal('reportSettingsModal');
  };

  window.closeReportSettingsModal = function (e) {
    if (e && e.target !== e.currentTarget) return;
    closeModal('reportSettingsModal');
  };

  window.toggleRedivisionSection = function (checked) {
    const sec = document.getElementById('redivisionSection');
    if (sec) {
      sec.style.display = checked ? 'block' : 'none';
      if (checked) recalculateRedivisionPreview();
    }
  };

  window.filterRedivisionUsers = function (changeSelection) {
    if (changeSelection === undefined) changeSelection = true;
    const filterEl = document.getElementById('redivisionProfileFilter');
    const prof = filterEl ? filterEl.value.trim().toLowerCase() : '';
    const searchEl = document.getElementById('redivisionUserSearch');
    const search = searchEl ? searchEl.value.toLowerCase().trim() : '';
    const items = document.querySelectorAll('#redivisionTaxadoresList .redivision-taxador-item');

    items.forEach(item => {
      const itemProf = (item.dataset.profile || '').trim().toLowerCase();
      const itemSearch = (item.dataset.search || '').toLowerCase();

      // Quando filtrar pelo perfil, deve aparecer APENAS os usuários com aquele perfil!
      const matchesProf = !prof || (itemProf === prof);
      const matchesSearch = !search || itemSearch.includes(search);

      if (matchesProf && matchesSearch) {
        item.style.setProperty('display', 'flex', 'important');
        if (changeSelection && prof) {
          const cb = item.querySelector('.redivision-taxador-cb');
          if (cb) cb.checked = true;
        }
      } else {
        item.style.setProperty('display', 'none', 'important');
        if (changeSelection && prof) {
          const cb = item.querySelector('.redivision-taxador-cb');
          if (cb) cb.checked = false;
        }
      }
    });

    recalculateRedivisionPreview();
  };

  window.selectVisibleRedivisionTaxadores = function (selectAll) {
    const items = document.querySelectorAll('#redivisionTaxadoresList .redivision-taxador-item');
    items.forEach(item => {
      if (item.style.display !== 'none') {
        const cb = item.querySelector('.redivision-taxador-cb');
        if (cb) cb.checked = selectAll;
      }
    });
    recalculateRedivisionPreview();
  };

  window.selectAllRedivisionTaxadores = function (selectAll) {
    document.querySelectorAll('.redivision-taxador-cb').forEach(cb => cb.checked = selectAll);
    recalculateRedivisionPreview();
  };

  window.recalculateRedivisionPreview = function () {
    const box = document.getElementById('redivisionPreviewBox');
    if (!box || !window.__CURRENT_REPORT__) return;

    const checked = Array.from(document.querySelectorAll('.redivision-taxador-cb:checked'));
    const totalTax = checked.length;
    const totalRows = (window.__CURRENT_REPORT__.rows || []).length;

    if (totalTax === 0) {
      box.innerHTML = '<span style="color: #f87171;">⚠️ Marque ao menos 1 taxador para aplicar a divisão.</span>';
      return;
    }

    const perTax = Math.floor(totalRows / totalTax);
    const sobra = totalRows % totalTax;

    box.innerHTML = `
      <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-bottom: 6px;">
        <div>Total: <strong>${totalRows}</strong></div>
        <div>Taxadores: <strong style="color: #a5b4fc;">${totalTax}</strong></div>
        <div>Por Taxador: <strong style="color: #34d399;">${perTax}</strong></div>
        <div>Sobras: <strong style="color: #fbbf24;">${sobra}</strong></div>
      </div>
      <div style="font-size: 0.75rem; color: var(--text-muted);">
        Cada um receberá <strong>${perTax}</strong> registros por igual. Os <strong>${sobra}</strong> registros excedentes ficarão sem atribuição para distribuição manual posterior.
      </div>
    `;
  };

  window.submitReportSettings = async function (e) {
    e.preventDefault();
    if (!window.__CURRENT_REPORT__) return;

    const rep = window.__CURRENT_REPORT__;
    rep.title = document.getElementById('settingsReportTitle').value.trim();
    rep.tableName = document.getElementById('settingsReportTableName').value.trim();
    rep.deadline = document.getElementById('settingsReportDeadline').value;
    rep.isEditable = document.getElementById('settingsReportIsEditable').checked;
    rep.description = document.getElementById('settingsReportDescription').value.trim();
    rep.instructions = document.getElementById('settingsReportInstructions').value.trim();

    // Aplica Redivisão se estiver marcada
    const redivCb = document.getElementById('enableRedivision');
    if (redivCb && redivCb.checked) {
      const selected = [];
      document.querySelectorAll('.redivision-taxador-cb:checked').forEach(cb => {
        selected.push({
          id: cb.value,
          name: cb.dataset.name,
          email: cb.dataset.email || ''
        });
      });

      if (selected.length === 0) {
        alert('Selecione ao menos 1 taxador participante da divisão.');
        return;
      }

      const getTwoFirstNames = (fullName) => {
        const parts = String(fullName || '').trim().split(/\s+/).filter(Boolean);
        return parts.slice(0, 2).join(' ');
      };

      const taxadorColId = window.__TAXADOR_COL_ID__ || 'taxador_responsavel';
      const taxadorNames = selected.map(s => getTwoFirstNames(s.name)).filter(Boolean);

      // Garante que a coluna de taxador existe
      let col = (rep.columns || []).find(c => c.id === taxadorColId || /taxador/i.test(c.label));
      if (!col) {
        col = {
          id: taxadorColId,
          label: 'Taxador Responsável',
          type: 'select',
          options: taxadorNames,
          width: 220,
          hidden: false
        };
        rep.columns.push(col); // Colunas adicionais adicionadas sempre ao final!
      } else {
        const merged = Array.from(new Set([...(col.options || []), ...taxadorNames]));
        col.options = merged;
        col.type = 'select';
      }

      const rows = rep.rows || [];
      const totalRows = rows.length;
      const totalTax = selected.length;
      const perTaxador = Math.floor(totalRows / totalTax);

      // 1. Atribui registros por igual
      selected.forEach((tax, tIdx) => {
        const shortName = getTwoFirstNames(tax.name);
        for (let r = 0; r < perTaxador; r++) {
          const rowIdx = (tIdx * perTaxador) + r;
          if (rows[rowIdx]) {
            if (!rows[rowIdx].cells) rows[rowIdx].cells = {};
            rows[rowIdx].cells[taxadorColId] = shortName;
          }
        }
      });

      // 2. Registros que sobrarem ficam SEM atribuição para atribuição manual
      for (let r = totalTax * perTaxador; r < totalRows; r++) {
        if (rows[r]) {
          if (!rows[r].cells) rows[r].cells = {};
          rows[r].cells[taxadorColId] = ''; // Sobra manual!
        }
      }

      // 3. Atualiza emails atribuídos com permissão de acesso
      const assignedEmails = new Set(rep.assignedUserEmails || []);
      selected.forEach(s => {
        if (s.email && s.email.includes('@')) {
          assignedEmails.add(s.email.toLowerCase().trim());
        }
      });
      rep.assignedUserEmails = Array.from(assignedEmails);
    }

    // Coleta outros usuários liberados para visualização
    const allowedViewers = [];
    document.querySelectorAll('#allowedViewersList .allowed-viewer-cb:checked').forEach(cb => {
      const email = (cb.dataset.email || cb.value || '').toLowerCase().trim();
      if (email && !allowedViewers.includes(email)) {
        allowedViewers.push(email);
      }
    });
    rep.allowedViewers = allowedViewers;

    closeReportSettingsModal();
    saveAllReportChanges();
  };

  function syncSpreadsheetTableWidth() {
    const table = document.getElementById('spreadsheetTable');
    if (!table) return;
    let total = 0;
    const cols = table.querySelectorAll('colgroup col');
    if (cols.length > 0) {
      cols.forEach(c => {
        const w = parseFloat(c.style.width || c.getBoundingClientRect().width || 0);
        if (!isNaN(w) && w > 0) total += w;
      });
    } else {
      table.querySelectorAll('thead th').forEach(th => {
        const w = parseFloat(th.style.width || th.getBoundingClientRect().width || 0);
        if (!isNaN(w) && w > 0) total += w;
      });
    }
    if (total > 0) {
      table.style.width = Math.round(total) + 'px';
    }
  }

  // Redimensionamento de Coluna Preciso e 100% Alinhado ao Cursor do Mouse
  window.initColResize = function (e, colId) {
    if (!window.__IS_ADMIN__) return;
    e.preventDefault();
    e.stopPropagation();

    const th = Array.from(document.querySelectorAll('#spreadsheetTable thead th')).find(el => el.dataset.colId === colId);
    if (!th) return;

    const colElem = document.getElementById(`col_elem_${colId}`);
    const isControlCol = colId.startsWith('_ctrl_');
    const minWidth = isControlCol ? 20 : 30;

    const startX = e.clientX;
    const startWidth = th.getBoundingClientRect().width;

    const handle = th.querySelector('.col-resize-handle');
    if (handle) handle.classList.add('active');

    document.body.style.cursor = 'col-resize';
    document.body.style.userSelect = 'none';

    // Cria/exibe linha guia visual vertical
    let guide = document.getElementById('tableResizeGuide');
    if (!guide) {
      guide = document.createElement('div');
      guide.id = 'tableResizeGuide';
      guide.style.cssText = 'position: fixed; top: 0; bottom: 0; width: 2px; background: #6366f1; box-shadow: 0 0 10px #6366f1, 0 0 4px #818cf8; z-index: 99999; pointer-events: none; display: none;';
      document.body.appendChild(guide);
    }
    guide.style.left = e.clientX + 'px';
    guide.style.display = 'block';

    let currentWidth = Math.round(startWidth);

    function applyWidth(w) {
      th.style.setProperty('width', w + 'px', 'important');
      th.style.setProperty('max-width', w + 'px', 'important');
      th.style.setProperty('min-width', w + 'px', 'important');
      if (colElem) {
        colElem.style.setProperty('width', w + 'px', 'important');
      }
      syncSpreadsheetTableWidth();
    }

    function onMouseMove(moveEvent) {
      moveEvent.preventDefault();
      const deltaX = moveEvent.clientX - startX;
      currentWidth = Math.max(minWidth, Math.round(startWidth + deltaX));
      guide.style.left = moveEvent.clientX + 'px';
      applyWidth(currentWidth);
    }

    async function onMouseUp() {
      document.removeEventListener('mousemove', onMouseMove);
      document.removeEventListener('mouseup', onMouseUp);

      if (handle) handle.classList.remove('active');
      if (guide) guide.style.display = 'none';
      document.body.style.cursor = '';
      document.body.style.userSelect = '';

      applyWidth(currentWidth);

      // Salva no objeto do relatório em memória
      if (window.__CURRENT_REPORT__) {
        if (isControlCol) {
          window.__CURRENT_REPORT__.ctrlWidths = window.__CURRENT_REPORT__.ctrlWidths || {};
          window.__CURRENT_REPORT__.ctrlWidths[colId] = currentWidth;
          try {
            const storeKey = 'sisrel_ctrl_widths_' + (window.__CURRENT_REPORT__.id || 'global');
            const stored = JSON.parse(localStorage.getItem(storeKey) || '{}');
            stored[colId] = currentWidth;
            localStorage.setItem(storeKey, JSON.stringify(stored));
          } catch (err) {}
        } else {
          const col = (window.__CURRENT_REPORT__.columns || []).find(c => c.id === colId);
          if (col) {
            col.width = currentWidth;
          }
        }

        markReportModified();

        // Salva automaticamente a nova largura da coluna no backend
        try {
          const res = await apiFetch(window.__SISREL_API_BASE__ + '/reports/' + encodeURIComponent(window.__CURRENT_REPORT__.id), {
            method: 'PUT',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(window.__CURRENT_REPORT__)
          });
          if (!res.ok) {
            const errMsg = await getApiErrorMessage(res, 'Falha ao salvar largura da coluna.');
            console.error(errMsg);
          } else {
            reportModified = false;
            const btn = document.getElementById('btnSaveReportChanges');
            if (btn) {
              btn.style.opacity = '0.6';
              btn.style.pointerEvents = 'none';
              btn.classList.remove('pulse');
            }
          }
        } catch (err) {
          console.error('Falha ao salvar largura da coluna:', err);
        }
      }
    }

    document.addEventListener('mousemove', onMouseMove, { passive: false });
    document.addEventListener('mouseup', onMouseUp);
  };

  // Alinhamento de Coluna (Esquerda / Centro / Direita) - Apenas Administrador
  window.setColumnAlignment = async function (colId, align) {
    if (!window.__IS_ADMIN__) return;
    if (!window.__CURRENT_REPORT__) {
      alert('Dados do relatório não carregados. Recarregue a página.');
      return;
    }
    if (!['left', 'center', 'right'].includes(align)) return;

    const col = (window.__CURRENT_REPORT__.columns || []).find(c => c.id === colId);
    if (!col) return;
    col.align = align;

    const th = Array.from(document.querySelectorAll('#spreadsheetTable thead th')).find(el => el.dataset.colId === colId);
    if (th) {
      const lbl = th.querySelector('.th-label-text');
      if (lbl) lbl.style.textAlign = align;
      th.querySelectorAll('.col-align-btn').forEach(b => {
        b.classList.toggle('active', b.dataset.align === align);
      });
    }

    Array.from(document.querySelectorAll('#spreadsheetBody td')).forEach(td => {
      if (td.dataset.colId === colId) {
        td.style.textAlign = align;
      }
    });

    try {
      const res = await apiFetch(window.__SISREL_API_BASE__ + '/reports/' + encodeURIComponent(window.__CURRENT_REPORT__.id), {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(window.__CURRENT_REPORT__)
      });
      if (!res.ok) {
        const errMsg = await getApiErrorMessage(res, 'Falha ao salvar alinhamento da coluna.');
        alert(errMsg);
      }
    } catch (err) {
      console.error('Falha ao salvar alinhamento da coluna:', err);
    }
  };

  // Ajuste Automático ao Conteúdo ao Dar Duplo Clique no Separador da Coluna
  window.autoFitColumn = async function (colId) {
    if (!window.__IS_ADMIN__) return;
    const isControlCol = colId.startsWith('_ctrl_');
    if (isControlCol) {
      const defaults = {
        '_ctrl_index': 46,
        '_ctrl_lock': 36,
        '_ctrl_hide': 36,
        '_ctrl_delete': 36
      };
      const defW = defaults[colId] || 36;
      const th = document.querySelector(`th[data-col-id="${colId}"]`);
      const colElem = document.getElementById(`col_elem_${colId}`);
      if (th) {
        th.style.width = defW + 'px';
        th.style.maxWidth = defW + 'px';
        th.style.minWidth = defW + 'px';
      }
      if (colElem) colElem.style.width = defW + 'px';
      if (window.__CURRENT_REPORT__) {
        window.__CURRENT_REPORT__.ctrlWidths = window.__CURRENT_REPORT__.ctrlWidths || {};
        window.__CURRENT_REPORT__.ctrlWidths[colId] = defW;
        try {
          const storeKey = 'sisrel_ctrl_widths_' + (window.__CURRENT_REPORT__.id || 'global');
          const stored = JSON.parse(localStorage.getItem(storeKey) || '{}');
          stored[colId] = defW;
          localStorage.setItem(storeKey, JSON.stringify(stored));
        } catch (e) {}
        markReportModified();
        try {
          await apiFetch(window.__SISREL_API_BASE__ + '/reports/' + encodeURIComponent(window.__CURRENT_REPORT__.id), {
            method: 'PUT',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(window.__CURRENT_REPORT__)
          });
        } catch (err) {}
      }
      return;
    }

    const th = document.querySelector(`th[data-col-id="${colId}"]`);
    if (!th) return;
    const colElem = document.getElementById(`col_elem_${colId}`);
    const cells = document.querySelectorAll(`td[data-col-id="${colId}"]`);

    let maxLen = (th.innerText || '').trim().length;
    cells.forEach(td => {
      const len = (td.innerText || '').trim().length;
      if (len > maxLen) maxLen = len;
    });

    const newWidth = Math.min(Math.max(maxLen * 9 + 40, 80), 600);
    th.style.width = newWidth + 'px';
    th.style.maxWidth = newWidth + 'px';
    th.style.minWidth = newWidth + 'px';
    if (colElem) colElem.style.width = newWidth + 'px';
    syncSpreadsheetTableWidth();

    if (window.__CURRENT_REPORT__) {
      const col = (window.__CURRENT_REPORT__.columns || []).find(c => c.id === colId);
      if (col) {
        col.width = newWidth;
        markReportModified();
        try {
          await apiFetch(window.__SISREL_API_BASE__ + '/reports/' + encodeURIComponent(window.__CURRENT_REPORT__.id), {
            method: 'PUT',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(window.__CURRENT_REPORT__)
          });
        } catch (err) {
          console.error(err);
        }
      }
    }
  };

  // ==========================================
  // MODAL DE ATRIBUIÇÃO MANUAL DE TAXADORES
  // ==========================================
  window.openManualTaxadorModal = function () {
    if (!window.__IS_ADMIN__) {
      alert('Apenas o administrador pode editar a relação de atribuição de taxadores.');
      return;
    }
    if (!window.__CURRENT_REPORT__) return;
    const report = window.__CURRENT_REPORT__;
    const taxadorColId = window.__TAXADOR_COL_ID__ || 'taxador_responsavel';
    const rows = report.rows || [];
    const availableTaxadores = window.__AVAILABLE_TAXADORES__ || [];

    // Filtra linhas sem taxador
    const unassigned = rows.filter(r => {
      const val = r.cells ? String(r.cells[taxadorColId] || '').trim() : '';
      return val === '';
    });

    const countSub = document.getElementById('unassignedCountSubtitle');
    if (countSub) {
      countSub.textContent = `${unassigned.length} registro(s) pendente(s) sem taxador responsável`;
    }

    // Preenche seletor em lote
    const batchSelect = document.getElementById('batchTaxadorSelect');
    if (batchSelect) {
      batchSelect.innerHTML = '<option value="">Selecione um Taxador...</option>';
      availableTaxadores.forEach(tName => {
        const opt = document.createElement('option');
        opt.value = tName;
        opt.textContent = tName;
        batchSelect.appendChild(opt);
      });
    }

    // Constrói lista de registros pendentes
    const list = document.getElementById('unassignedRowsList');
    if (!list) return;

    manualTaxadorAssignments = {};
    list.innerHTML = '';

    if (unassigned.length === 0) {
      list.innerHTML = `
        <div style="text-align: center; padding: 30px; color: #34d399; font-size: 0.9rem;">
          ✓ Todos os registros já possuem taxadores responsáveis atribuídos! Não há sobras pendentes.
        </div>
      `;
    } else {
      unassigned.forEach((r, idx) => {
        // Encontra os 3 primeiros campos legíveis para identificar a linha
        const cols = (report.columns || []).filter(c => c.id !== taxadorColId && !c.hidden).slice(0, 3);
        const details = cols.map(c => `<strong>${c.label}:</strong> ${r.cells ? (r.cells[c.id] || '-') : '-'}`).join(' &bull; ');

        const item = document.createElement('div');
        item.style.cssText = 'display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 14px; background: rgba(255, 255, 255, 0.03); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); flex-wrap: wrap;';

        let optsHtml = '<option value="">-- Selecione o Taxador --</option>';
        availableTaxadores.forEach(tName => {
          optsHtml += `<option value="${tName}">${tName}</option>`;
        });

        item.innerHTML = `
          <div style="flex: 1; min-width: 200px;">
            <div style="font-size: 0.75rem; color: #fbbf24; font-weight: 700; margin-bottom: 2px;">
              Registro #${idx + 1} (${r.id})
            </div>
            <div style="font-size: 0.78rem; color: var(--text-muted); line-height: 1.35;">
              ${details || 'Sem identificadores'}
            </div>
          </div>
          <select class="form-select manual-taxador-row-select" data-row-id="${r.id}" style="height: 34px; font-size: 0.8rem; width: 220px;" onchange="handleManualRowSelect('${r.id}', this.value)">
            ${optsHtml}
          </select>
        `;
        list.appendChild(item);
      });
    }

    openModal('manualTaxadorModal');
  };

  window.closeManualTaxadorModal = function (e) {
    if (e && e.target !== e.currentTarget) return;
    closeModal('manualTaxadorModal');
  };

  window.handleManualRowSelect = function (rowId, val) {
    manualTaxadorAssignments[rowId] = val;
  };

  window.applyBatchTaxador = function () {
    const batchSelect = document.getElementById('batchTaxadorSelect');
    const val = batchSelect ? batchSelect.value : '';
    if (!val) {
      alert('Selecione um taxador no campo ao lado para aplicar a todos.');
      return;
    }

    document.querySelectorAll('.manual-taxador-row-select').forEach(sel => {
      sel.value = val;
      const rowId = sel.dataset.rowId;
      if (rowId) {
        manualTaxadorAssignments[rowId] = val;
      }
    });
  };

  window.saveManualTaxadorAssignments = function () {
    if (!window.__IS_ADMIN__) {
      alert('Apenas o administrador pode editar a relação de atribuição de taxadores.');
      return;
    }
    if (!window.__CURRENT_REPORT__) return;
    const report = window.__CURRENT_REPORT__;
    const taxadorColId = window.__TAXADOR_COL_ID__ || 'taxador_responsavel';
    const rows = report.rows || [];

    let countApplied = 0;
    Object.keys(manualTaxadorAssignments).forEach(rowId => {
      const val = manualTaxadorAssignments[rowId];
      if (val) {
        const row = rows.find(r => r.id === rowId);
        if (row) {
          if (!row.cells) row.cells = {};
          row.cells[taxadorColId] = val;
          countApplied++;
        }
      }
    });

    if (countApplied > 0) {
      markReportModified();
      saveAllReportChanges();
    } else {
      closeManualTaxadorModal();
    }
  };

  // ==========================================
  // MODAL DE CONFIGURAÇÃO DE COLUNAS
  // ==========================================
  window.openColumnConfigModal = function () {
    if (!window.__IS_ADMIN__) return;
    if (!window.__CURRENT_REPORT__) return;
    const cols = window.__CURRENT_REPORT__.columns || [];
    const container = document.getElementById('columnsListContainer');
    if (!container) return;

    container.innerHTML = '';
    cols.forEach((c, idx) => {
      const item = document.createElement('div');
      item.style.cssText = 'display: flex; align-items: center; justify-content: space-between; padding: 8px 10px; border-radius: var(--radius-sm); background: rgba(255, 255, 255, 0.03); border: 1px solid var(--border-subtle); gap: 10px;';
      item.innerHTML = `
        <div style="display: flex; align-items: center; gap: 8px; flex: 1;">
          <input type="checkbox" class="col-visible-cb" data-col-id="${c.id}" ${!c.hidden ? 'checked' : ''} style="accent-color: #6366f1; width: 16px; height: 16px;" title="Exibir/Ocultar coluna" />
          <strong style="font-size: 0.82rem; color: #fff;">${c.label}</strong>
          <span style="font-size: 0.7rem; color: var(--text-dim); font-family: var(--font-mono);">(${c.id})</span>
        </div>
        
        <div style="display: flex; align-items: center; gap: 6px;">
          <select class="form-select col-align-select" data-col-id="${c.id}" style="width: 92px; height: 26px; padding: 2px 6px; font-size: 0.72rem;" title="Alinhamento da coluna">
            <option value="left" ${(c.align || 'left') === 'left' ? 'selected' : ''}>Esquerda</option>
            <option value="center" ${c.align === 'center' ? 'selected' : ''}>Centro</option>
            <option value="right" ${c.align === 'right' ? 'selected' : ''}>Direita</option>
          </select>
          <input type="number" class="form-input col-width-input" data-col-id="${c.id}" value="${parseInt(c.width || 180, 10)}" min="40" max="1200" step="10" style="width: 70px; height: 26px; padding: 2px 6px; font-size: 0.72rem; text-align: right;" title="Largura da coluna em pixels" />
          <span style="font-size: 0.68rem; color: var(--text-dim);">px</span>
          <span class="badge badge-neutral" style="font-size: 0.65rem;">${c.type || 'text'}</span>
          
          <!-- Mover para Cima -->
          <button type="button" class="btn btn-icon" style="padding: 2px 5px; font-size: 0.75rem;" onclick="moveColumn(${idx}, -1)" ${idx === 0 ? 'disabled' : ''} title="Mover para esquerda">
            ▲
          </button>

          <!-- Mover para Baixo -->
          <button type="button" class="btn btn-icon" style="padding: 2px 5px; font-size: 0.75rem;" onclick="moveColumn(${idx}, 1)" ${idx === cols.length - 1 ? 'disabled' : ''} title="Mover para direita">
            ▼
          </button>

          <!-- Excluir Coluna -->
          <button type="button" class="btn btn-icon" style="padding: 2px 5px; color: #ef4444;" onclick="deleteColumnFromReport('${c.id}', '${c.label}')" title="Excluir Coluna">
            ✕
          </button>
        </div>
      `;
      container.appendChild(item);
    });

    openModal('columnConfigModal');
  };

  window.closeColumnConfigModal = function (e) {
    if (e && e.target !== e.currentTarget) return;
    closeModal('columnConfigModal');
  };

  window.moveColumn = function (index, direction) {
    if (!window.__CURRENT_REPORT__) return;
    const cols = window.__CURRENT_REPORT__.columns || [];
    const target = index + direction;
    if (target < 0 || target >= cols.length) return;

    const temp = cols[index];
    cols[index] = cols[target];
    cols[target] = temp;

    openColumnConfigModal();
    markReportModified();
  };

  window.deleteColumnFromReport = async function (colId, label) {
    if (!window.__CURRENT_REPORT__) return;
    const confirmed = await showAppConfirm(`Deseja realmente remover a coluna "${label}" da planilha?`, 'Remover Coluna', 'danger', 'Sim, Remover', 'Cancelar');
    if (!confirmed) return;

    window.__CURRENT_REPORT__.columns = (window.__CURRENT_REPORT__.columns || []).filter(c => c.id !== colId);
    openColumnConfigModal();
    markReportModified();
  };

  window.toggleNewColumnOptions = function (type) {
    const group = document.getElementById('newColumnOptionsGroup');
    if (group) {
      group.style.display = (type === 'select') ? 'block' : 'none';
    }
  };

  window.addNewColumnToReport = function () {
    const labelInput = document.getElementById('newColumnLabel');
    const typeSelect = document.getElementById('newColumnType');
    const label = (labelInput.value || '').trim();
    if (!label) {
      alert('Informe o título da nova coluna.');
      return;
    }

    if (!window.__CURRENT_REPORT__) return;
    const colId = 'col_' + label.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '_').substring(0, 30);

    const colType = typeSelect.value || 'text';
    let optionsList = [];

    if (colType === 'select') {
      const optionsInput = document.getElementById('newColumnOptions');
      const rawOpts = (optionsInput ? optionsInput.value : '').split(/[\n,]+/);
      optionsList = rawOpts.map(o => o.trim()).filter(o => o.length > 0);
      if (optionsList.length === 0) {
        alert('Para criar uma coluna de Seleção (Dropdown), cadastre ao menos uma opção no campo de opções.');
        return;
      }
    }

    const newCol = {
      id: colId,
      label: label,
      type: colType,
      options: optionsList,
      width: 180,
      hidden: false
    };

    if (!window.__CURRENT_REPORT__.columns) window.__CURRENT_REPORT__.columns = [];
    window.__CURRENT_REPORT__.columns.push(newCol);

    // Inicializa células vazias para a nova coluna em todas as linhas
    (window.__CURRENT_REPORT__.rows || []).forEach(r => {
      if (!r.cells) r.cells = {};
      r.cells[colId] = '';
    });

    labelInput.value = '';
    const optionsInput = document.getElementById('newColumnOptions');
    if (optionsInput) optionsInput.value = '';
    typeSelect.value = 'text';
    toggleNewColumnOptions('text');

    openColumnConfigModal();
    markReportModified();
  };

  window.saveColumnConfig = function () {
    if (!window.__CURRENT_REPORT__) return;
    const cols = window.__CURRENT_REPORT__.columns || [];

    document.querySelectorAll('.col-visible-cb').forEach(cb => {
      const colId = cb.dataset.colId;
      const col = cols.find(c => c.id === colId);
      if (col) {
        col.hidden = !cb.checked;
      }
    });

    document.querySelectorAll('.col-width-input').forEach(inp => {
      const colId = inp.dataset.colId;
      const col = cols.find(c => c.id === colId);
      const val = parseInt(inp.value, 10);
      if (col && !isNaN(val)) {
        col.width = Math.max(40, Math.min(1200, val));
      }
    });

    document.querySelectorAll('.col-align-select').forEach(sel => {
      const colId = sel.dataset.colId;
      const col = cols.find(c => c.id === colId);
      if (col && ['left', 'center', 'right'].includes(sel.value)) {
        col.align = sel.value;
      }
    });

    closeColumnConfigModal();
    markReportModified();
    saveAllReportChanges();
  };

  // ==========================================
  // GESTÃO DE USUÁRIOS
  // ==========================================
  window.openUserModal = function () {
    document.getElementById('userModalTitle').textContent = 'Novo Usuário';
    document.getElementById('userFormId').value = '';
    document.getElementById('userFormName').value = '';
    document.getElementById('userFormEmail').value = '';
    document.getElementById('userFormEmail').disabled = false;
    document.getElementById('userFormStatus').value = 'active';
    document.getElementById('userPasswordNotice').style.display = 'block';
    openModal('userModal');
  };

  window.closeUserModal = function (e) {
    if (e && e.target !== e.currentTarget) return;
    closeModal('userModal');
  };

  window.editUser = function (u) {
    document.getElementById('userModalTitle').textContent = 'Editar Usuário';
    document.getElementById('userFormId').value = u.id;
    document.getElementById('userFormName').value = u.name;
    document.getElementById('userFormEmail').value = u.email;
    document.getElementById('userFormEmail').disabled = !!u.isGeneralAdmin;
    document.getElementById('userFormProfile').value = u.profileId || 'visualizador';
    document.getElementById('userFormStatus').value = u.status || 'active';
    document.getElementById('userPasswordNotice').style.display = 'none';
    openModal('userModal');
  };

  window.submitUserForm = async function (e) {
    e.preventDefault();
    const id = document.getElementById('userFormId').value;
    const name = document.getElementById('userFormName').value.trim();
    const email = document.getElementById('userFormEmail').value.trim();
    const profileId = document.getElementById('userFormProfile').value;
    const status = document.getElementById('userFormStatus').value;

    const payload = {
      name: name,
      email: email,
      profileId: profileId,
      status: status
    };

    try {
      const url = id 
        ? (window.__SISREL_API_BASE__ + '/users/' + encodeURIComponent(id))
        : (window.__SISREL_API_BASE__ + '/users');
      const method = id ? 'PUT' : 'POST';

      const res = await apiFetch(url, {
        method: method,
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });

      if (!res.ok) {
        const errorMsg = await getApiErrorMessage(res, 'Falha ao salvar usuário.');
        throw new Error(errorMsg);
      }

      closeUserModal();
      window.location.reload();
    } catch (err) {
      alert('Erro: ' + err.message);
    }
  };

  window.resetUserPassword = async function (userId, userName) {
    const confirmed = await showAppConfirm(
      `Deseja redefinir a senha do usuário "${userName}" para a senha padrão "123456"?\n\nO usuário deverá definir uma nova senha no próximo acesso.`,
      'Redefinir Senha',
      'warning',
      'Sim, Redefinir',
      'Cancelar'
    );
    if (!confirmed) {
      return;
    }

    try {
      const res = await apiFetch(window.__SISREL_API_BASE__ + '/users/' + encodeURIComponent(userId), {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ password: '123456', mustChangePassword: true })
      });
      if (!res.ok) {
        const errorMsg = await getApiErrorMessage(res, 'Falha ao resetar senha.');
        throw new Error(errorMsg);
      }
      await showAppAlert(`Senha de "${userName}" resetada com sucesso para 123456.`, 'Senha Redefinida', 'success');
      window.location.reload();
    } catch (err) {
      await showAppAlert('Erro ao redefinir senha: ' + err.message, 'Erro', 'error');
    }
  };

  window.deleteUser = async function (userId, userName) {
    const confirmed = await showAppConfirm(
      `Deseja realmente EXCLUIR o usuário "${userName}" do sistema?`,
      'Excluir Usuário',
      'danger',
      'Sim, Excluir',
      'Cancelar'
    );
    if (!confirmed) {
      return;
    }

    try {
      const res = await apiFetch(window.__SISREL_API_BASE__ + '/users/' + encodeURIComponent(userId), {
        method: 'DELETE'
      });
      if (!res.ok) {
        const errorMsg = await getApiErrorMessage(res, 'Falha ao excluir usuário.');
        throw new Error(errorMsg);
      }
      await showAppAlert(`Usuário "${userName}" excluído com sucesso.`, 'Usuário Excluído', 'success');
      window.location.reload();
    } catch (err) {
      await showAppAlert('Erro ao excluir usuário: ' + err.message, 'Erro', 'error');
    }
  };

  // ==========================================
  // GESTÃO DE PERFIS DE ACESSO
  // ==========================================
  window.openProfileModal = function (prof) {
    const modalTitle = document.getElementById('profileModalTitle');
    const idInput = document.getElementById('profileFormId');
    const nameInput = document.getElementById('profileFormName');
    const descInput = document.getElementById('profileFormDescription');
    const colorInput = document.getElementById('profileFormColor');

    if (!modalTitle || !idInput || !nameInput) return;

    if (prof) {
      modalTitle.textContent = `Editar Perfil: ${prof.name}`;
      idInput.value = prof.id;
      nameInput.value = prof.name;
      descInput.value = prof.description || '';
      colorInput.value = prof.color || '#6366f1';

      const perms = prof.permissions || {};
      document.querySelectorAll('.profile-perm-cb').forEach(cb => {
        const key = cb.dataset.perm;
        cb.checked = !!perms[key];
      });
    } else {
      modalTitle.textContent = 'Novo Perfil de Acesso';
      idInput.value = '';
      nameInput.value = '';
      descInput.value = '';
      colorInput.value = '#6366f1';

      document.querySelectorAll('.profile-perm-cb').forEach(cb => {
        const key = cb.dataset.perm;
        cb.checked = (key === 'editCells' || key === 'exportExcel');
      });
    }

    openModal('profileModal');
  };

  window.closeProfileModal = function (e) {
    if (e && e.target !== e.currentTarget) return;
    closeModal('profileModal');
  };

  window.saveProfileForm = async function (e) {
    e.preventDefault();
    const id = document.getElementById('profileFormId').value.trim();
    const name = document.getElementById('profileFormName').value.trim();
    const description = document.getElementById('profileFormDescription').value.trim();
    const color = document.getElementById('profileFormColor').value;

    if (!name) {
      alert('Informe o nome do perfil.');
      return;
    }

    const permissions = {};
    document.querySelectorAll('.profile-perm-cb').forEach(cb => {
      permissions[cb.dataset.perm] = cb.checked;
    });

    const payload = { name, description, color, permissions };
    const btn = document.getElementById('btnSaveProfile');
    if (btn) btn.disabled = true;

    try {
      let res;
      if (id) {
        res = await apiFetch(`${window.__SISREL_API_BASE__}/profiles/${encodeURIComponent(id)}`, {
          method: 'PUT',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload),
        });
      } else {
        res = await apiFetch(`${window.__SISREL_API_BASE__}/profiles`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload),
        });
      }

      if (!res.ok) {
        const errorMsg = await getApiErrorMessage(res, 'Falha ao salvar perfil.');
        throw new Error(errorMsg);
      }

      closeProfileModal();
      window.location.reload();
    } catch (err) {
      alert('Erro ao salvar perfil: ' + err.message);
      if (btn) btn.disabled = false;
    }
  };

  window.deleteProfile = async function (profileId, profileName) {
    const confirmed = await showAppConfirm(
      `Deseja realmente EXCLUIR o perfil "${profileName}"? Esta ação não poderá ser desfeita.`,
      'Excluir Perfil',
      'danger',
      'Sim, Excluir',
      'Cancelar'
    );
    if (!confirmed) {
      return;
    }

    try {
      const res = await apiFetch(`${window.__SISREL_API_BASE__}/profiles/${encodeURIComponent(profileId)}`, {
        method: 'DELETE',
      });
      if (!res.ok) {
        const errorMsg = await getApiErrorMessage(res, 'Falha ao excluir perfil.');
        throw new Error(errorMsg);
      }
      await showAppAlert(`Perfil "${profileName}" excluído com sucesso.`, 'Perfil Excluído', 'success');
      window.location.reload();
    } catch (err) {
      await showAppAlert('Erro ao excluir perfil: ' + err.message, 'Erro', 'error');
    }
  };

  // ==========================================
  // GESTÃO DE ARQUIVOS E ANEXOS EM CÉLULAS (SQLITE + UPLOADS)
  // ==========================================
  let activeUploadCell = null;

  window.triggerCellFileUpload = function (rowId, colId) {
    activeUploadCell = { rowId, colId };
    const input = document.getElementById('cellAttachmentFileInput');
    if (input) {
      input.value = '';
      input.click();
    }
  };

  window.handleCellFileSelected = async function (event) {
    const file = event.target.files && event.target.files[0];
    if (!file || !activeUploadCell) return;

    const { rowId, colId } = activeUploadCell;
    const reportId = window.__CURRENT_REPORT__?.id || window.__REPORT_DATA__?.id || (new URLSearchParams(window.location.search)).get('report') || (new URLSearchParams(window.location.search)).get('id');
    if (!reportId) {
      alert('Relatório não identificado.');
      return;
    }

    const formData = new FormData();
    formData.append('file', file);
    formData.append('rowId', rowId);
    formData.append('colId', colId);

    const cellTd = document.querySelector(`td[data-row-id="${rowId}"][data-col-id="${colId}"]`);
    let originalHtml = '';
    if (cellTd) {
      originalHtml = cellTd.innerHTML;
      cellTd.innerHTML = `<span style="font-size:0.75rem; color:#818cf8; display:inline-flex; align-items:center; gap:4px;">Enviando ${escapeHtml(file.name)}...</span>`;
    }

    try {
      const res = await apiFetch(`${window.__SISREL_API_BASE__}/reports/${encodeURIComponent(reportId)}/upload`, {
        method: 'POST',
        body: formData,
      });

      const json = await res.json();
      if (!res.ok || !json.success) {
        throw new Error(json.error || 'Falha ao enviar arquivo.');
      }

      const att = json.attachment;
      if (cellTd) {
        const isPdf = (att.ext || '').toLowerCase() === 'pdf';
        cellTd.innerHTML = `
          <div style="display: flex; align-items: center; justify-content: space-between; gap: 6px; flex-wrap: wrap;">
            <button 
              type="button" 
              class="badge" 
              style="display: inline-flex; align-items: center; gap: 4px; text-decoration: none; background: ${isPdf ? 'rgba(239, 68, 68, 0.15)' : 'rgba(59, 130, 246, 0.15)'}; color: ${isPdf ? '#fca5a5' : '#93c5fd'}; border: 1px solid ${isPdf ? 'rgba(239, 68, 68, 0.3)' : 'rgba(59, 130, 246, 0.3)'}; font-size: 0.72rem; max-width: 180px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; cursor: pointer;"
              onclick="openSisRelFileViewer('${escapeHtml(att.url)}', '${escapeHtml(att.name)}', '${isPdf ? 'pdf' : (att.ext || '')}')"
              title="${escapeHtml(att.name)} - Visualizar documento no sistema"
            >
              <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/></svg>
              <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">${escapeHtml(att.name)}</span>
            </button>
            <button 
              type="button" 
              class="btn-icon" 
              style="color: #ef4444; padding: 2px;" 
              onclick="removeCellAttachment(${att.attachmentId}, '${escapeHtml(rowId)}', '${escapeHtml(colId)}')"
              title="Remover anexo"
            >
              <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
            </button>
          </div>
        `;
      }

      const rep = window.__CURRENT_REPORT__ || window.__REPORT_DATA__;
      if (rep && rep.rows) {
        const row = rep.rows.find(r => r.id === rowId);
        if (row) {
          row.cells = row.cells || {};
          row.cells[colId] = att;
        }
      }
    } catch (err) {
      alert('Erro no envio do arquivo: ' + err.message);
      if (cellTd) {
        cellTd.innerHTML = originalHtml;
      }
    } finally {
      activeUploadCell = null;
    }
  };

  window.removeCellAttachment = async function (attachmentId, rowId, colId) {
    const confirmed = await showAppConfirm(
      'Deseja realmente remover este arquivo anexo da célula? O arquivo será excluído com segurança do disco.',
      'Remover Anexo',
      'danger',
      'Sim, Remover',
      'Cancelar'
    );
    if (!confirmed) {
      return;
    }

    try {
      const res = await apiFetch(`${window.__SISREL_API_BASE__}/attachments/${encodeURIComponent(attachmentId)}`, {
        method: 'DELETE',
      });
      if (!res.ok) {
        const errorMsg = await getApiErrorMessage(res, 'Falha ao remover arquivo.');
        throw new Error(errorMsg);
      }

      const cellTd = document.querySelector(`td[data-row-id="${rowId}"][data-col-id="${colId}"]`);
      if (cellTd) {
        cellTd.innerHTML = `
          <button 
            type="button" 
            class="btn btn-outline" 
            style="padding: 2px 8px; font-size: 0.72rem; height: 26px; border-style: dashed; gap: 4px; width: 100%; justify-content: center;"
            onclick="triggerCellFileUpload('${escapeHtml(rowId)}', '${escapeHtml(colId)}')"
            title="Anexar arquivo PDF ou documento nesta célula"
          >
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l8.57-8.57A4 4 0 1 1 18 8.84l-8.59 8.57a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg> Anexar...
          </button>
        `;
      }

      const rep = window.__CURRENT_REPORT__ || window.__REPORT_DATA__;
      if (rep && rep.rows) {
        const row = rep.rows.find(r => r.id === rowId);
        if (row && row.cells) {
          delete row.cells[colId];
        }
      }
    } catch (err) {
      alert('Erro ao excluir anexo: ' + err.message);
    }
  };

  // ==========================================
  // VISUALIZADOR SEGURO DE ARQUIVOS (MODAL INTEGRADO)
  // ==========================================
  let currentViewerFileUrl = null;
  let currentViewerFileName = null;

  window.openSisRelFileViewer = function (url, title, fileType) {
    if (!url) return;
    currentViewerFileUrl = url;
    currentViewerFileName = title || 'documento';

    const modal = document.getElementById('sisrelFileViewerModal');
    if (!modal) return;

    const titleEl = document.getElementById('fileViewerTitle');
    if (titleEl) titleEl.textContent = currentViewerFileName;

    const iframe = document.getElementById('fileViewerIframe');
    const imgWrapper = document.getElementById('fileViewerImageWrapper');
    const img = document.getElementById('fileViewerImage');
    const loading = document.getElementById('fileViewerLoading');
    const fallback = document.getElementById('fileViewerFallback');

    if (loading) loading.style.display = 'flex';
    if (iframe) { iframe.style.display = 'none'; iframe.src = 'about:blank'; }
    if (imgWrapper) imgWrapper.style.display = 'none';
    if (fallback) fallback.style.display = 'none';

    // Determina o tipo e a URL final de renderização
    let displayUrl = url;
    const isGoogleDrive = url.includes('drive.google.com');
    if (isGoogleDrive) {
      // Converte links do Google Drive (/view, /edit, etc.) para /preview integrado
      displayUrl = url.replace(/\/view(\?.*)?$/, '/preview')
                      .replace(/\/edit(\?.*)?$/, '/preview');
      if (!displayUrl.includes('/preview')) {
        if (displayUrl.includes('/file/d/')) {
          displayUrl = displayUrl.split('?')[0] + '/preview';
        }
      }
    }

    const cleanUrl = url.split('?')[0].split('#')[0];
    const ext = (fileType || cleanUrl.split('.').pop() || '').toLowerCase();
    const isImage = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg'].includes(ext);

    if (isImage) {
      if (img) {
        img.onload = () => { if (loading) loading.style.display = 'none'; };
        img.onerror = () => {
          if (loading) loading.style.display = 'none';
          if (fallback) fallback.style.display = 'block';
        };
        img.src = displayUrl;
      }
      if (imgWrapper) imgWrapper.style.display = 'flex';
    } else {
      // PDF ou Documento via Iframe seguro
      if (iframe) {
        iframe.onload = () => { if (loading) loading.style.display = 'none'; };
        iframe.onerror = () => {
          if (loading) loading.style.display = 'none';
          if (fallback) fallback.style.display = 'block';
        };
        iframe.src = displayUrl;
        iframe.style.display = 'block';
      }
    }

    openModal('sisrelFileViewerModal');
  };

  window.downloadViewerFile = function () {
    if (!currentViewerFileUrl) return;
    const a = document.createElement('a');
    a.href = currentViewerFileUrl;
    a.download = currentViewerFileName || 'arquivo';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
  };

  window.editUrlCell = function (btn, rowId, colId, currentVal) {
    const parent = btn.closest('td');
    if (!parent) return;
    parent.innerHTML = `
      <div 
        class="spreadsheet-cell editable-cell" 
        contenteditable="true" 
        onblur="handleCellBlur(this, '${escapeHtml(rowId)}', '${escapeHtml(colId)}')"
        onkeydown="handleCellKeyDown(event, this)"
        style="min-height: 22px; outline: none; border-radius: 4px; padding: 2px 4px; white-space: normal; word-break: break-word; overflow-wrap: anywhere; cursor: text;"
      >${escapeHtml(currentVal)}</div>
    `;
    const div = parent.querySelector('.spreadsheet-cell');
    if (div) {
      div.focus();
    }
  };

  // ==========================================
  // RESPONSIVIDADE E ROLAGEM HORIZONTAL FIXA NA TELA
  // ==========================================
  window.adjustReportTableHeight = function () {
    const wrapper = document.getElementById('reportTableWrapper');
    if (!wrapper) return;
    
    const rect = wrapper.getBoundingClientRect();
    const availableHeight = window.innerHeight - rect.top - 12;
    if (availableHeight > 180) {
      wrapper.style.height = availableHeight + 'px';
      wrapper.style.maxHeight = availableHeight + 'px';
    }
  };

  function applyStoredControlWidths() {
    if (!window.__CURRENT_REPORT__ || !window.__CURRENT_REPORT__.id) return;
    try {
      const storeKey = 'sisrel_ctrl_widths_' + window.__CURRENT_REPORT__.id;
      const stored = JSON.parse(localStorage.getItem(storeKey) || '{}');
      let changed = false;
      Object.keys(stored).forEach(colId => {
        const w = parseInt(stored[colId], 10);
        if (!isNaN(w) && w >= 20) {
          const th = document.querySelector(`th[data-col-id="${colId}"]`);
          const colElem = document.getElementById(`col_elem_${colId}`);
          if (th) {
            th.style.width = w + 'px';
            th.style.maxWidth = w + 'px';
            changed = true;
          }
          if (colElem) {
            colElem.style.width = w + 'px';
          }
        }
      });
      if (changed) syncSpreadsheetTableWidth();
    } catch (e) {}
  }

  window.addEventListener('resize', window.adjustReportTableHeight);
  window.addEventListener('orientationchange', window.adjustReportTableHeight);
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      applyStoredControlWidths();
      window.adjustReportTableHeight();
    });
  } else {
    applyStoredControlWidths();
    setTimeout(window.adjustReportTableHeight, 50);
    setTimeout(window.adjustReportTableHeight, 300);
  }

})();
