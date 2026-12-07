<script>
/**
 * SISAP - Motor de Preenchimento da Guia de Ocorrência (JavaScript)
 * 100% compatível com a lógica oficial e geração de textos do original
 */

const currentGuideType = <?= json_encode($guide['type'] ?? 'Contratações') ?>;
const guideId = <?= json_encode($guide['id'] ?? '') ?>;
const currentGuideSchoolName = <?= json_encode($guide['school']['name'] ?? ($guide['schoolName'] ?? ($school['name'] ?? ''))) ?>;
let isCargaHorariaVisible = false;
let currentEditingRecordObs = '';

// Utilitários de Formatação
function normalizeMasp(value) {
  return (value || '').replace(/\D/g, '').slice(0, 8);
}

function formatMasp(value) {
  const digits = normalizeMasp(value);
  if (digits.length > 7) {
    return digits.slice(0, 1) + '.' + digits.slice(1, 4) + '.' + digits.slice(4, 7) + '-' + digits.slice(7);
  }
  if (digits.length > 6) {
    return digits.slice(0, 3) + '.' + digits.slice(3, 6) + '-' + digits.slice(6);
  }
  return digits;
}

function maskMaspInput(el) {
  el.value = formatMasp(el.value);
}

function formatNatureza(value) {
  const digits = (value || '').replace(/\D/g, '').slice(0, 5);
  if (digits.length <= 2) return digits;
  return digits.slice(0, 2) + '-' + digits.slice(2);
}

function maskNaturezaInput(el) {
  el.value = formatNatureza(el.value);
}

function formatDateDisplay(dateStr) {
  if (!dateStr) return '';
  const parts = dateStr.split('-');
  if (parts.length === 3) {
    return parts[2] + '/' + parts[1] + '/' + parts[0];
  }
  return dateStr;
}

function syncAdmPreview() {
  const el = document.getElementById('rec_adm');
  const admVal = el && el.value ? el.value : 'ADM';
  const p = document.getElementById('contratacao_adm_preview');
  if (p) p.innerText = admVal;
  const movP = document.getElementById('mov_adm_preview');
  if (movP) movP.innerText = el && el.value ? el.value : 'Admissão';
  triggerLivePreview();
}

function syncMaspPreview() {
  triggerLivePreview();
}

function syncNomePreview() {
  triggerLivePreview();
}

function syncCargoSelect() {
  const val = document.getElementById('rec_cargo_select').value;
  document.getElementById('rec_cargo').value = val;
  const p = document.getElementById('contratacao_cargo_preview');
  if (p) p.innerText = val || 'Cargo';
  const movCargoP = document.getElementById('mov_cargo_preview');
  if (movCargoP) movCargoP.innerText = val || 'Cargo';
  triggerLivePreview();
  refreshCargaHorariaRows();
}

function syncCargoInput() {
  const val = document.getElementById('rec_cargo').value;
  const p = document.getElementById('contratacao_cargo_preview');
  if (p) p.innerText = val || 'Cargo';
  const movCargoP = document.getElementById('mov_cargo_preview');
  if (movCargoP) movCargoP.innerText = val || 'Cargo';
  triggerLivePreview();
  refreshCargaHorariaRows();
}

function getCargoOptionsForContratacao(tipo) {
  const isMagisterio = [
    'Contrato magistério',
    'Altera contrato magistério',
    'Manutenção de carga horária - Contrato magistério',
    'Dispensa - Contrato magistério',
    'Prorrogação de contrato magistério'
  ].includes(tipo);

  const isAdministrativo = [
    'Contrato administrativo', 
    'Prorrogação de contrato administrativo', 
    'Altera contrato administrativo',
    'Manutenção de carga horária - Contrato administrativo',
    'Dispensa - Contrato administrativo'
  ].includes(tipo);

  if (isMagisterio) return ['PEBD1A', 'PEBS1A', 'EEBD1A', 'ANEID1A'];
  if (isAdministrativo) return ['ATBA', 'ASBA', 'AEBA', 'ANEA'];
  return ['PEBD1A', 'PEBS1A', 'EEBD1A', 'ANEID1A', 'ATBA', 'ASBA', 'AEBA', 'ANEA'];
}

function updateContratacaoCargoDropdown(tipo) {
  const selectWrapper = document.getElementById('cargoSelectWrapper');
  const inputWrapper = document.getElementById('cargoInputWrapper');
  const select = document.getElementById('rec_cargo_select');
  if (!selectWrapper || !inputWrapper || !select) return;

  const textCargos = ['Nomeação', 'Dispensa - Função gratificada', 'Dispensa - Cargo em comissão', 'Exoneração'];
  if (textCargos.includes(tipo)) {
    selectWrapper.classList.add('hidden');
    inputWrapper.classList.remove('hidden');
  } else {
    inputWrapper.classList.add('hidden');
    selectWrapper.classList.remove('hidden');
    const options = getCargoOptionsForContratacao(tipo);
    const curVal = document.getElementById('rec_cargo').value;
    select.innerHTML = '<option value="">Selecione o Cargo</option>';
    options.forEach(opt => {
      const o = document.createElement('option');
      o.value = opt;
      o.text = opt;
      if (opt === curVal) o.selected = true;
      select.appendChild(o);
    });
  }
}

// -----------------------------------------------------------------------------
// Controladores de Mudança de Campos Específicos
// -----------------------------------------------------------------------------
function handleContratacaoTipoChange() {
  const tipoEl = document.getElementById('contratacao_tipo');
  if (!tipoEl) return;
  const tipo = tipoEl.value;
  updateContratacaoCargoDropdown(tipo);

  const manutRow = document.getElementById('contratacaoManutencaoRow');
  const dispRow = document.getElementById('contratacaoDispensaRow');
  const exonNomeacaoRow = document.getElementById('contratacaoExonNomeacaoRow');
  const padraoRow = document.getElementById('contratacaoPadraoRow');
  const subBox = document.getElementById('contratacaoSubstituidoBox');
  const pubBox = document.getElementById('contratacaoPublicacaoBox');
  const dataFimWrapper = document.getElementById('contratacaoDataFimWrapper');
  const periodoLabel = document.getElementById('contratacaoPeriodoLabel');

  // Reseta visibilidade
  if (manutRow) manutRow.classList.add('hidden');
  if (dispRow) dispRow.classList.add('hidden');
  if (exonNomeacaoRow) exonNomeacaoRow.classList.add('hidden');
  if (padraoRow) padraoRow.classList.remove('hidden');
  if (pubBox) pubBox.classList.add('hidden');
  if (dataFimWrapper) dataFimWrapper.classList.remove('hidden');
  if (periodoLabel) periodoLabel.innerText = 'NO PERÍODO DE';

  if (tipo.startsWith('Manutenção')) {
    if (manutRow) manutRow.classList.remove('hidden');
    if (padraoRow) padraoRow.classList.add('hidden');
    const elManut = document.getElementById('contratacao_natureza_manut');
    if (elManut) elManut.value = '11-';
  } else if (tipo.startsWith('Dispensa')) {
    if (dispRow) dispRow.classList.remove('hidden');
    if (padraoRow) padraoRow.classList.add('hidden');
    if (dataFimWrapper) dataFimWrapper.classList.add('hidden');
    if (periodoLabel) periodoLabel.innerText = 'A PARTIR DE';

    const natCol = document.getElementById('contratacaoDispensaNaturezaCol');
    if (tipo.includes('Função gratificada') || tipo.includes('Cargo em comissão')) {
      if (natCol) natCol.classList.add('hidden');
      if (pubBox) pubBox.classList.remove('hidden');
    } else {
      if (natCol) natCol.classList.remove('hidden');
      const elDisp = document.getElementById('contratacao_natureza_dispensa');
      if (elDisp) elDisp.value = tipo.includes('magistério') ? '10-' : '75-';
    }
  } else if (tipo === 'Exoneração' || tipo === 'Nomeação') {
    if (exonNomeacaoRow) exonNomeacaoRow.classList.remove('hidden');
    if (padraoRow) padraoRow.classList.add('hidden');
    if (pubBox) pubBox.classList.remove('hidden');
    if (dataFimWrapper) dataFimWrapper.classList.add('hidden');
    if (periodoLabel) periodoLabel.innerText = 'A PARTIR DE';

    const subTipoSelect = document.getElementById('contratacao_sub_tipo');
    if (subTipoSelect) {
      if (tipo === 'Exoneração') {
        subTipoSelect.innerHTML = `
          <option value="do cargo de provimento efetivo">do cargo de provimento efetivo</option>
          <option value="do cargo de provimento em comissão">do cargo de provimento em comissão</option>
        `;
      } else {
        subTipoSelect.innerHTML = `
          <option value="para o cargo de provimento efetivo">para o cargo de provimento efetivo</option>
          <option value="para o cargo de provimento em comissão">para o cargo de provimento em comissão</option>
        `;
      }
    }
    handleSubTipoChange();
  } else {
    // Contratos normais
    const natCol = document.getElementById('contratacaoNaturezaPadraoCol');
    if (!tipo) {
      if (natCol) natCol.classList.add('hidden');
      if (document.getElementById('contratacao_natureza_padrao')) {
        document.getElementById('contratacao_natureza_padrao').value = '';
      }
      if (document.getElementById('contratacao_tipo_vaga')) {
        document.getElementById('contratacao_tipo_vaga').value = '';
      }
    } else {
      if (natCol) natCol.classList.remove('hidden');
      if (tipo === 'Contrato magistério' || tipo === 'Altera contrato magistério') {
        document.getElementById('contratacao_natureza_padrao').value = '07-';
      } else if (tipo === 'Prorrogação de contrato magistério') {
        document.getElementById('contratacao_natureza_padrao').value = '07-501';
        document.getElementById('contratacao_tipo_vaga').value = 'em substituição';
      } else if (tipo === 'Contrato administrativo' || tipo === 'Altera contrato administrativo' || tipo === 'Prorrogação de contrato administrativo') {
        document.getElementById('contratacao_natureza_padrao').value = '74-';
      }
    }
  }

  handleTipoVagaChange();
  triggerLivePreview();
  refreshCargaHorariaRows();
}

function handleSubTipoChange() {
  const tipo = document.getElementById('contratacao_tipo').value;
  const subTipo = document.getElementById('contratacao_sub_tipo')?.value || '';
  const posseCol = document.getElementById('contratacaoPosseCol');
  const exercicioCol = document.getElementById('contratacaoExercicioCol');

  if (tipo === 'Nomeação' && subTipo === 'para o cargo de provimento efetivo') {
    if (posseCol) posseCol.classList.remove('hidden');
    if (exercicioCol) exercicioCol.classList.remove('hidden');
  } else {
    if (posseCol) posseCol.classList.add('hidden');
    if (exercicioCol) exercicioCol.classList.add('hidden');
  }
}

function handleTipoVagaChange() {
  const tipo = document.getElementById('contratacao_tipo').value;
  const isManut = tipo.startsWith('Manutenção');
  const isSubManut = isManut && document.getElementById('contratacao_is_substituicao_manut')?.checked;
  const tipoVaga = document.getElementById('contratacao_tipo_vaga')?.value;
  const subBox = document.getElementById('contratacaoSubstituidoBox');

  if (subBox) {
    if (isSubManut || (!isManut && tipoVaga === 'em substituição')) {
      subBox.classList.remove('hidden');
    } else {
      subBox.classList.add('hidden');
    }
  }
}

function toggleContratacaoSubstituido() {
  handleTipoVagaChange();
}

// -----------------------------------------------------------------------------
// Sub-tabela de Carga Horária / Informações
// -----------------------------------------------------------------------------
function getActiveCargoValue() {
  const cargoSelectWrap = document.getElementById('cargoSelectWrapper');
  const isCargoSelect = cargoSelectWrap && !cargoSelectWrap.classList.contains('hidden');
  if (isCargoSelect) {
    return (document.getElementById('rec_cargo_select')?.value || document.getElementById('rec_cargo')?.value || '').toUpperCase().trim();
  }
  return (document.getElementById('rec_cargo')?.value || document.getElementById('rec_cargo_select')?.value || '').toUpperCase().trim();
}

function isAdministrativoRecord() {
  const cargo = getActiveCargoValue();
  if (cargo) {
    if (cargo.includes('EEB') || cargo.includes('ANEID')) return true;
    if (cargo.includes('ATB') || cargo.includes('ASB') || cargo.includes('AEB')) return true;
    if (cargo === 'ANEA' || cargo.startsWith('ANE-') || cargo === 'ANE' || cargo.startsWith('ANE ')) return true;
    if (cargo.includes('PEB')) return false;
  }

  const tipoContratacao = (document.getElementById('contratacao_tipo')?.value || '').toLowerCase();
  if (tipoContratacao) {
    if (tipoContratacao.includes('administrativo')) return true;
    if (tipoContratacao.includes('magistério')) return false;
  }

  return false;
}

function hasAejInCargaHoraria(row = {}) {
  const aej = Number(document.getElementById('ch_aej_horas')?.value || 0);
  const ecAej = Number(document.getElementById('ch_ec_aej_horas')?.value || 0);
  if (aej > 0 || ecAej > 0) return true;
  if (row && (row.classif || row.ident)) return true;
  return false;
}

function refreshCargaHorariaRows() {
  const container = document.getElementById('cargaHorariaRowsContainer');
  if (!container || container.children.length === 0) return;
  const currentData = [];
  container.querySelectorAll('.ch-row-card').forEach(div => {
    currentData.push({
      tipo: div.querySelector('.row_tipo')?.value?.trim() || '',
      nivel: div.querySelector('.row_nivel')?.value?.trim() || '',
      modalidade: div.querySelector('.row_modalidade')?.value?.trim() || '',
      materia: div.querySelector('.row_materia')?.value?.trim() || '',
      aulas: div.querySelector('.row_aulas')?.value?.trim() || '',
      turno: div.querySelector('.row_turno')?.value?.trim() || '',
      classif: div.querySelector('.row_classif')?.value?.trim() || '',
      ident: div.querySelector('.row_ident')?.value?.trim() || ''
    });
  });
  container.innerHTML = '';
  if (currentData.length > 0) {
    currentData.forEach(row => addCargaHorariaRow(row));
  } else {
    addCargaHorariaRow();
  }
}

function toggleCargaHorariaTable() {
  if (currentGuideType !== 'Contratações' && currentGuideType !== 'Alteração de Carga horária' && currentGuideType !== 'Movimentações') {
    return;
  }
  isCargaHorariaVisible = !isCargaHorariaVisible;
  const wrapper = document.getElementById('cargaHorariaTableWrapper');
  const labels = document.querySelectorAll('#btnCargaHorariaLabel, #btnCargaHorariaLabelMov');
  if (wrapper) {
    wrapper.classList.toggle('hidden', !isCargaHorariaVisible);
  }
  labels.forEach(lbl => {
    lbl.innerText = isCargaHorariaVisible ? '+ Ocultar Carga Horária' : '+ Informar Carga Horária';
  });

  const container = document.getElementById('cargaHorariaRowsContainer');
  if (isCargaHorariaVisible && container && container.children.length === 0) {
    addCargaHorariaRow();
  }
}

function toggleFaltaManualMonth() {
  const monthInput = document.getElementById('falta_mes_ano');
  const manualInput = document.getElementById('falta_mes_ano_manual');
  if (!monthInput || !manualInput) return;
  const isManual = manualInput.classList.contains('hidden');
  if (isManual) {
    manualInput.classList.remove('hidden');
    monthInput.classList.add('hidden');
    manualInput.focus();
  } else {
    manualInput.classList.add('hidden');
    monthInput.classList.remove('hidden');
  }
  triggerLivePreview();
}

function addCargaHorariaRow(row = {}) {
  const container = document.getElementById('cargaHorariaRowsContainer');
  if (!container) return;
  const idx = container.children.length;
  const isAdm = isAdministrativoRecord();
  const showAejCols = hasAejInCargaHoraria(row);
  const isMov = currentGuideType === 'Movimentações';

  const aejFieldsHtml = showAejCols ? `
        <div style="flex: 1; min-width: 70px;">
          <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">CLASSIF.</label>
          <input 
            type="text" 
            class="row_classif w-full p-2 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs text-center uppercase transition" 
            placeholder="Classif." 
            value="${row.classif || ''}" 
            oninput="this.value = this.value.toUpperCase()" 
          />
        </div>
        <div style="flex: 1; min-width: 70px;">
          <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">IDENT.</label>
          <input 
            type="text" 
            class="row_ident w-full p-2 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs text-center uppercase transition" 
            placeholder="Ident." 
            value="${row.ident || ''}" 
            oninput="this.value = this.value.toUpperCase()" 
          />
        </div>
  ` : '';

  const div = document.createElement('div');
  div.className = 'ch-row-card p-3 sm:p-4 bg-white rounded-2xl border border-gray-200 shadow-2xs relative group space-y-2 overflow-x-auto';

  let fieldsHtml = '';
  if (isAdm) {
    // Administrativo: Fica em UMA ÚNICA LINHA HORIZONTAL com TIPO, NÍVEL, HORAS e TURNO (+ CLASSIF./IDENT. se AEJ), estritamente numéricos!
    fieldsHtml = `
      <div class="ch-row-flex" style="display: flex !important; flex-direction: row !important; flex-wrap: nowrap !important; align-items: flex-end !important; gap: 8px !important; width: 100% !important;">
        <div style="flex: 1.5; min-width: 80px;">
          <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">TIPO</label>
          <input 
            type="text" 
            inputmode="numeric" 
            pattern="[0-9]*" 
            class="row_tipo w-full p-2 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs font-bold text-center transition" 
            placeholder="Cód." 
            value="${row.tipo || ''}" 
            oninput="this.value = this.value.replace(/\\D/g, '')" 
          />
        </div>
        <div style="flex: 1; min-width: 60px;">
          <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">NÍVEL</label>
          <input 
            type="text" 
            inputmode="numeric" 
            pattern="[0-9]*" 
            class="row_nivel w-full p-2 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs text-center transition" 
            placeholder="Cód." 
            value="${row.nivel || ''}" 
            oninput="this.value = this.value.replace(/\\D/g, '')" 
          />
        </div>
        <div style="flex: 1; min-width: 60px;">
          <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">HORAS</label>
          <input 
            type="text" 
            inputmode="numeric" 
            pattern="[0-9]*" 
            class="row_aulas w-full p-2 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs font-bold text-center transition" 
            placeholder="Horas" 
            value="${row.aulas || ''}" 
            oninput="this.value = this.value.replace(/\\D/g, '')" 
          />
        </div>
        <div style="flex: 1.2; min-width: 80px;">
          <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">TURNO</label>
          <input 
            type="text" 
            inputmode="numeric" 
            pattern="[0-9]*" 
            class="row_turno w-full p-2 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs text-center transition" 
            placeholder="Cód." 
            value="${row.turno || ''}" 
            oninput="this.value = this.value.replace(/\\D/g, '')" 
          />
        </div>
        ${aejFieldsHtml}
      </div>
    `;
  } else {
    // Magistério / PEB: Fica em UMA ÚNICA LINHA HORIZONTAL com TIPO, NÍVEL, MODALIDADE, MATÉRIA, AULAS e TURNO (+ CLASSIF./IDENT. se AEJ)
    fieldsHtml = `
      <div class="ch-row-flex" style="display: flex !important; flex-direction: row !important; flex-wrap: nowrap !important; align-items: flex-end !important; gap: 8px !important; width: 100% !important;">
        <div style="flex: 1.2; min-width: 70px;">
          <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">TIPO</label>
          <input 
            type="text" 
            inputmode="numeric" 
            pattern="[0-9]*" 
            class="row_tipo w-full p-2 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs font-bold text-center transition" 
            placeholder="Cód." 
            value="${row.tipo || ''}" 
            oninput="this.value = this.value.replace(/\\D/g, '')" 
          />
        </div>
        <div style="flex: 0.8; min-width: 55px;">
          <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">NÍVEL</label>
          <input 
            type="text" 
            inputmode="numeric" 
            pattern="[0-9]*" 
            class="row_nivel w-full p-2 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs text-center transition" 
            placeholder="Cód." 
            value="${row.nivel || ''}" 
            oninput="this.value = this.value.replace(/\\D/g, '')" 
          />
        </div>
        <div style="flex: 1.8; min-width: 110px;">
          <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">MODALIDADE</label>
          <input 
            type="text" 
            inputmode="numeric" 
            pattern="[0-9]*" 
            class="row_modalidade w-full p-2 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs text-center transition" 
            placeholder="Cód. Mod." 
            value="${row.modalidade || ''}" 
            oninput="this.value = this.value.replace(/\\D/g, '')" 
          />
        </div>
        <div style="flex: 1.8; min-width: 110px;">
          <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">MATÉRIA</label>
          <input 
            type="text" 
            inputmode="numeric" 
            pattern="[0-9]*" 
            class="row_materia w-full p-2 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs text-center transition" 
            placeholder="Cód. Matéria" 
            value="${row.materia || ''}" 
            oninput="this.value = this.value.replace(/\\D/g, '')" 
          />
        </div>
        <div style="flex: 0.9; min-width: 65px;">
          <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">AULAS</label>
          <input 
            type="number" 
            min="0"
            class="row_aulas w-full p-2 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs font-bold text-center transition" 
            placeholder="0" 
            value="${row.aulas !== undefined && row.aulas !== '' ? row.aulas : '0'}" 
          />
        </div>
        <div style="flex: 1.1; min-width: 75px;">
          <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">TURNO</label>
          <input 
            type="text" 
            inputmode="numeric" 
            pattern="[0-9]*" 
            class="row_turno w-full p-2 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs text-center transition" 
            placeholder="Cód." 
            value="${row.turno || ''}" 
            oninput="this.value = this.value.replace(/\\D/g, '')" 
          />
        </div>
        ${aejFieldsHtml}
      </div>
    `;
  }

  div.innerHTML = `
    <div class="flex justify-between items-center pb-1.5 border-b border-gray-100">
      <span class="text-[10px] font-bold uppercase tracking-wider text-blue-700">Registro #${idx + 1} (${isAdm ? 'Administrativo' : 'Magistério / PEB'})</span>
      ${idx > 0 ? `<button type="button" onclick="removeCargaHorariaRow(this)" class="text-red-500 hover:text-red-700 text-xs font-bold cursor-pointer transition">Excluir Linha</button>` : ''}
    </div>
    ${fieldsHtml}
  `;

  container.appendChild(div);
}

function removeCargaHorariaRow(btn) {
  const rowDiv = btn.closest('.ch-row-card');
  if (rowDiv) rowDiv.remove();
  const container = document.getElementById('cargaHorariaRowsContainer');
  if (container) {
    const isAdm = isAdministrativoRecord();
    container.querySelectorAll('.ch-row-card').forEach((card, index) => {
      const headerSpan = card.querySelector('span');
      if (headerSpan) {
        headerSpan.innerText = `Registro #${index + 1} (${isAdm ? 'Administrativo' : 'Magistério / PEB'})`;
      }
    });
  }
}

function getCargaHorariaTableData() {
  if (currentGuideType !== 'Contratações' && currentGuideType !== 'Alteração de Carga horária' && currentGuideType !== 'Movimentações') {
    return [];
  }
  const container = document.getElementById('cargaHorariaRowsContainer');
  if (!container) return [];
  const rows = [];
  const isAdm = isAdministrativoRecord();
  container.querySelectorAll('.ch-row-card').forEach(div => {
    const aulas = div.querySelector('.row_aulas')?.value?.trim() || '';
    const tipo = div.querySelector('.row_tipo')?.value?.trim() || '';
    if (aulas || tipo) {
      rows.push({
        tipo: tipo,
        nivel: div.querySelector('.row_nivel')?.value?.trim() || '',
        modalidade: isAdm ? '' : (div.querySelector('.row_modalidade')?.value?.trim() || ''),
        materia: isAdm ? '' : (div.querySelector('.row_materia')?.value?.trim() || ''),
        aulas: aulas,
        turno: div.querySelector('.row_turno')?.value?.trim() || '',
        classif: div.querySelector('.row_classif')?.value?.trim() || '',
        ident: div.querySelector('.row_ident')?.value?.trim() || ''
      });
    }
  });
  return rows;
}

// -----------------------------------------------------------------------------
// Faltas: Controladores
// -----------------------------------------------------------------------------
function handleFaltaTipoChange() {
  const tipo = document.getElementById('falta_tipo')?.value || '';
  const reposicaoCol = document.getElementById('faltaReposicaoMesAnoCol');
  const substBox = document.getElementById('faltaSubstituidoBox');

  if (reposicaoCol) {
    reposicaoCol.classList.toggle('hidden', !tipo.toLowerCase().includes('reposição'));
  }
  if (substBox) {
    substBox.classList.toggle('hidden', !tipo.includes('12 - Reposição Subst.'));
  }
}

function handleFaltaTipoRegistroChange() {
  const magChecked = document.querySelector('input[name="falta_tipo_registro"]:checked')?.value === 'MAG';
  const magHours = document.getElementById('faltaMagHoursRow');
  const admDays = document.getElementById('faltaAdmDaysRow');

  if (magHours) magHours.classList.toggle('hidden', !magChecked);
  if (admDays) admDays.classList.toggle('hidden', magChecked);
}

const FALTA_TYPE_OPTIONS = [
  'Falta Tipo 01 - Exercício',
  'Falta Tipo 02 - Greve com desconto',
  'Falta Tipo 04 - Reposição',
  'Falta Tipo 05 - Reposição Afast. Legal',
  'Falta Tipo 06 - Inclusão indevida',
  'Falta Tipo 11 - Reposição Própria',
  'Falta Tipo 12 - Reposição Subst.',
  'Falta Tipo 22 - Anistia lei 21.710/2015',
  'Falta Tipo 23 - Greve sem desconto',
  'Falta Tipo 24 - Reposição greve',
  'Falta Tipo 27 - Folga Justiça Eleitoral',
  'Falta Tipo 28 - Paralisação',
  'Falta Tipo 29 - Reposição paralisação'
];

let additionalFaltas = [];

function addAdditionalFaltaRow(data = {}) {
  const primaryReg = document.querySelector('input[name="falta_tipo_registro"]:checked')?.value || 'MAG';
  const primaryMesAno = document.getElementById('falta_mes_ano_manual')?.value || document.getElementById('falta_mes_ano')?.value || '';
  const defaultItem = {
    tipoFalta: data.tipoFalta || '',
    mesAno: data.mesAno || primaryMesAno,
    isManualMonth: !!data.isManualMonth,
    tipoRegistro: data.tipoRegistro || primaryReg,
    rb: data.rb || '',
    aec: data.aec || '',
    aej: data.aej || '',
    dias: data.dias || '',
    reposicaoMesAno: data.reposicaoMesAno || '',
    substituidoMasp: data.substituidoMasp || '',
    substituidoAdm: data.substituidoAdm || '01',
    substituidoGN: data.substituidoGN || ''
  };
  additionalFaltas.push(defaultItem);
  renderAdditionalFaltas();
  triggerLivePreview();
}

function removeAdditionalFaltaRow(index) {
  additionalFaltas.splice(index, 1);
  renderAdditionalFaltas();
  triggerLivePreview();
}

function toggleAdditionalFaltaManualMonth(index) {
  if (!additionalFaltas[index]) return;
  additionalFaltas[index].isManualMonth = !additionalFaltas[index].isManualMonth;
  renderAdditionalFaltas();
  triggerLivePreview();
}

function updateAdditionalFalta(index, fields, reRender = true) {
  if (!additionalFaltas[index]) return;
  Object.assign(additionalFaltas[index], fields);
  if (reRender) {
    renderAdditionalFaltas();
  } else {
    const previewEl = document.getElementById(`add_falta_live_preview_${index}`);
    if (previewEl) {
      const txt = generateFaltaText(additionalFaltas[index]);
      previewEl.innerHTML = '<strong class="font-bold not-italic">Pré-visualização:</strong> ' + (txt ? txt : '<span class="text-gray-400 font-normal">Preencha os campos para visualizar a redação.</span>');
    }
  }
  triggerLivePreview();
}

function renderAdditionalFaltas() {
  const container = document.getElementById('additionalFaltasContainer');
  if (!container) return;
  container.innerHTML = '';

  additionalFaltas.forEach((f, index) => {
    const card = document.createElement('div');
    card.className = 'p-4 bg-amber-50/70 border border-amber-300 rounded-2xl space-y-3 relative';
    
    const tipo = f.tipoFalta || '';
    const isReposicao = tipo.toLowerCase().includes('reposição');
    const isSubst12 = tipo.includes('12 - Reposição Subst.');
    const isMag = (f.tipoRegistro || 'MAG') === 'MAG';
    const isManualMonth = !!f.isManualMonth;
    const previewText = generateFaltaText(f);

    card.innerHTML = `
      <div class="flex justify-between items-center pb-2 border-b border-amber-200">
        <span class="text-xs font-black text-amber-900 uppercase tracking-tight">REGISTRO ADICIONAL #${index + 2} PARA O MESMO SERVIDOR</span>
        <button 
          type="button" 
          onclick="removeAdditionalFaltaRow(${index})" 
          class="flex items-center gap-1 text-red-600 hover:text-red-800 font-bold text-xs cursor-pointer transition active:scale-95"
          title="Remover este registro adicional"
        >
          <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18m-2 0v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6m3 0V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>
          <span>Remover #${index + 2}</span>
        </button>
      </div>

      <!-- Linha 1: Tipo de Falta e Mês/Ano (lado a lado em linha única) -->
      <div class="flex flex-row flex-nowrap gap-2.5 items-start w-full">
        <div class="flex-1 min-w-0">
          <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1">
            TIPO DE FALTA
          </label>
          <select 
            id="add_falta_tipo_${index}" 
            class="w-full p-2 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs font-bold text-gray-800"
            onchange="updateAdditionalFalta(${index}, { tipoFalta: this.value })"
          >
            <option value="">Selecione</option>
            ${FALTA_TYPE_OPTIONS.map(opt => `<option value="${opt}" ${tipo === opt ? 'selected' : ''}>${opt}</option>`).join('')}
          </select>
        </div>

        <div class="w-[420px] shrink-0">
          <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1">MÊS/ANO</label>
          <div class="flex items-center gap-2">
            <span class="text-xs text-gray-500 font-medium shrink-0">referente ao mês</span>
            <input 
              type="month" 
              id="add_falta_mes_ano_${index}" 
              class="${isManualMonth ? 'hidden' : ''} flex-1 min-w-[140px] p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-medium text-gray-700 focus:ring-2 focus:ring-blue-500 outline-none" 
              value="${!isManualMonth ? (f.mesAno || '') : ''}"
              onchange="updateAdditionalFalta(${index}, { mesAno: this.value }, false)" 
            />
            <input 
              type="text" 
              id="add_falta_mes_ano_manual_${index}" 
              placeholder="MM/AAAA"
              class="${isManualMonth ? '' : 'hidden'} flex-1 min-w-[120px] p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-bold text-center text-gray-700 focus:ring-2 focus:ring-blue-500 outline-none" 
              value="${isManualMonth ? (f.mesAno || '') : ''}"
              oninput="updateAdditionalFalta(${index}, { mesAno: this.value }, false)" 
            />
            <button 
              type="button" 
              onclick="toggleAdditionalFaltaManualMonth(${index})" 
              class="inline-flex items-center gap-1.5 px-3 py-1.5 border border-gray-300 rounded-xl bg-white text-xs font-bold text-gray-700 hover:bg-gray-50 shadow-2xs transition shrink-0 cursor-pointer"
              title="Alternar entre seletor de calendário e digitação manual"
            >
              <svg class="w-3.5 h-3.5 text-gray-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
              <span>Mês/Ano Manual</span>
            </button>
          </div>
          <p class="text-[10px] text-gray-400 mt-1">Para informar o mês de referência, clique no calendário ou no botão Mês/Ano Manual</p>
        </div>
      </div>

      <!-- Mês/Ano de Reposição (condicional) -->
      <div id="add_falta_reposicao_col_${index}" class="${isReposicao ? '' : 'hidden'}">
        <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">Mês/Ano da Reposição</label>
        <input 
          type="month" 
          id="add_falta_reposicao_mes_ano_${index}" 
          class="w-full max-w-xs p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-bold" 
          value="${f.reposicaoMesAno || ''}"
          onchange="updateAdditionalFalta(${index}, { reposicaoMesAno: this.value }, false)" 
        />
      </div>

      <!-- Linha 2: Tipo de Registro e Horas/Aulas em Container Verde Claro -->
      <div class="p-2 bg-emerald-50/40 border border-emerald-200/80 rounded-xl flex flex-row flex-nowrap items-end gap-3 w-full">
        <div class="flex items-center gap-3 shrink-0 py-1.5">
          <span class="text-[10px] font-black uppercase text-gray-700">TIPO DE REGISTRO:</span>
          <label class="flex items-center gap-1.5 cursor-pointer text-xs font-bold text-gray-700">
            <input 
              type="radio" 
              name="add_falta_tipo_registro_${index}" 
              value="MAG" 
              ${isMag ? 'checked' : ''} 
              onchange="updateAdditionalFalta(${index}, { tipoRegistro: 'MAG' })" 
              class="text-blue-600" 
            />
            <span>MAG</span>
          </label>
          <label class="flex items-center gap-1.5 cursor-pointer text-xs font-bold text-gray-700">
            <input 
              type="radio" 
              name="add_falta_tipo_registro_${index}" 
              value="ADM" 
              ${!isMag ? 'checked' : ''} 
              onchange="updateAdditionalFalta(${index}, { tipoRegistro: 'ADM' })" 
              class="text-blue-600" 
            />
            <span>ADM</span>
          </label>
        </div>

        <!-- Campos MAG: RB / AEC / AEJ -->
        <div id="add_falta_mag_row_${index}" class="${isMag ? '' : 'hidden'} flex-1 grid grid-cols-3 gap-3">
          <div>
            <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">RB (HORAS/AULAS)</label>
            <input 
              type="number" 
              min="0" 
              max="16" 
              id="add_falta_rb_${index}"
              placeholder="RB" 
              class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-bold text-center" 
              value="${f.rb || ''}"
              oninput="updateAdditionalFalta(${index}, { rb: this.value }, false)" 
            />
          </div>
          <div>
            <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">AEC (HORAS/AULAS)</label>
            <input 
              type="number" 
              min="0" 
              max="9" 
              id="add_falta_aec_${index}"
              placeholder="AEC" 
              class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-bold text-center" 
              value="${f.aec || ''}"
              oninput="updateAdditionalFalta(${index}, { aec: this.value }, false)" 
            />
          </div>
          <div>
            <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">AEJ (HORAS/AULAS)</label>
            <input 
              type="number" 
              min="0" 
              max="16" 
              id="add_falta_aej_${index}"
              placeholder="AEJ" 
              class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-bold text-center" 
              value="${f.aej || ''}"
              oninput="updateAdditionalFalta(${index}, { aej: this.value }, false)" 
            />
          </div>
        </div>

        <!-- Campos ADM: Dias -->
        <div id="add_falta_adm_row_${index}" class="${!isMag ? '' : 'hidden'} flex-1 max-w-xs">
          <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">NÚMERO DE DIAS</label>
          <input 
            type="number" 
            min="1" 
            max="31" 
            id="add_falta_dias_${index}"
            placeholder="Dias" 
            class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-bold text-center" 
            value="${f.dias || ''}"
            oninput="updateAdditionalFalta(${index}, { dias: this.value }, false)" 
          />
        </div>
      </div>

      <!-- Substituído em Falta 12 (condicional) -->
      <div id="add_falta_subst_box_${index}" class="${isSubst12 ? '' : 'hidden'} p-3.5 bg-blue-50/70 border border-blue-200 rounded-xl space-y-2">
        <p class="text-[11px] font-black uppercase text-blue-800">Dados do Substituído (Reposição Subst.):</p>
        <div class="grid grid-cols-3 gap-3">
          <div>
            <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">MASP</label>
            <input 
              type="text" 
              id="add_falta_subst_masp_${index}"
              placeholder="0.000.000-0" 
              class="w-full p-2 border rounded-lg bg-white text-xs font-mono font-bold" 
              value="${f.substituidoMasp || ''}"
              oninput="maskMaspInput(this); updateAdditionalFalta(${index}, { substituidoMasp: this.value }, false)" 
            />
          </div>
          <div>
            <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">Admissão</label>
            <select 
              class="w-full p-2 border rounded-lg bg-white text-xs font-bold" 
              onchange="updateAdditionalFalta(${index}, { substituidoAdm: this.value }, false)"
            >
              ${[1,2,3,4,5,6,7,8,9,10].map(a => {
                const val = String(a).padStart(2, '0');
                return `<option value="${val}" ${(f.substituidoAdm || '01') === val ? 'selected' : ''}>${val}</option>`;
              }).join('')}
            </select>
          </div>
          <div>
            <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">GN Substituição</label>
            <input 
              type="text" 
              placeholder="GN" 
              class="w-full p-2 border rounded-lg bg-white text-xs font-mono font-bold" 
              value="${f.substituidoGN || ''}"
              oninput="updateAdditionalFalta(${index}, { substituidoGN: this.value }, false)" 
            />
          </div>
        </div>
      </div>

      <!-- Linha 3: Pré-visualização Verde Oficial para este registro adicional -->
      <div class="p-3 bg-emerald-50/60 border border-emerald-200 rounded-xl space-y-0.5">
        <p class="text-[10px] font-black uppercase tracking-wider text-emerald-700">PRÉ-VISUALIZAÇÃO:</p>
        <p id="add_falta_live_preview_${index}" class="text-xs text-emerald-800 font-bold italic leading-relaxed">
          <strong class="font-bold not-italic">Pré-visualização:</strong> ${previewText ? previewText : '<span class="text-gray-400 font-normal">Preencha os campos para visualizar a redação.</span>'}
        </p>
      </div>
    `;
    container.appendChild(card);
  });
}

// -----------------------------------------------------------------------------
// Afastamentos: Controladores
// -----------------------------------------------------------------------------
function handleAfastTipoChange() {
  const tipo = document.getElementById('afast_tipo')?.value || '';
  const dataFimCol = document.getElementById('afastDataFimCol');
  const mesesCol = document.getElementById('afastMesesCol');
  const diasCol = document.getElementById('afastDiasCol');
  const pubCol = document.getElementById('afastPublicacaoCol');
  const quinBox = document.getElementById('afastQuinquenioBox');
  const feriasRegBox = document.getElementById('afastFeriasRegBox');
  const disposicaoBox = document.getElementById('afastDisposicaoBox');

  // Reseta visibilidade de todos os blocos opcionais
  if (dataFimCol) dataFimCol.classList.add('hidden');
  if (mesesCol) mesesCol.classList.add('hidden');
  if (diasCol) diasCol.classList.add('hidden');
  if (pubCol) pubCol.classList.add('hidden');
  if (quinBox) quinBox.classList.add('hidden');
  if (feriasRegBox) feriasRegBox.classList.add('hidden');
  if (disposicaoBox) disposicaoBox.classList.add('hidden');

  if (!tipo) return;

  if (tipo === 'Férias prêmio afastamento') {
    // Férias prêmio: dias, meses ou meses e dias + 7 checkboxes de quinquênio + publicação (opcional)
    if (mesesCol) mesesCol.classList.remove('hidden');
    if (diasCol) diasCol.classList.remove('hidden');
    if (quinBox) quinBox.classList.remove('hidden');
    if (pubCol) pubCol.classList.remove('hidden');
  } else if (tipo === 'Afastamento preliminar à aposentadoria' || tipo === 'Licença para tratar de interesse particular') {
    // Afastamento preliminar e Licença particular: apenas início e publicação (sem meses, dias ou quinquênio)
    if (pubCol) pubCol.classList.remove('hidden');
  } else if (tipo === 'Afastamento para frequentar curso de formação') {
    // Curso de formação: início, data fim opcional e publicação
    if (dataFimCol) dataFimCol.classList.remove('hidden');
    if (pubCol) pubCol.classList.remove('hidden');
  } else if (tipo === 'Férias regulamentares') {
    // Férias regulamentares: apenas início e a lógica dos dois períodos (sem meses, dias, quinquênio, publicação)
    if (feriasRegBox) feriasRegBox.classList.remove('hidden');
  } else if (tipo === 'Disposição sem ônus') {
    // Disposição sem ônus: apenas início e box de órgão / publicação própria (sem meses, dias, quinquênio)
    if (disposicaoBox) disposicaoBox.classList.remove('hidden');
  } else if (tipo === 'Perícia médica solicitada pelo servidor ao INSS' || tipo === 'Retorno INSS') {
    // Apenas data de início
  } else {
    // Padrão de preenchimento: TIPO, DATA INÍCIO, DIAS e PUBLICADO EM
    if (diasCol) diasCol.classList.remove('hidden');
    if (pubCol) pubCol.classList.remove('hidden');
  }
}

function handleDiasUteisChange() {
  const val = document.getElementById('afast_dias_uteis')?.value || '';
  const restCol = document.getElementById('afastRestanteDiasCol');
  const dateCol = document.getElementById('afastRestanteDataCol');
  const restInput = document.getElementById('afast_restante_dias');

  if (val === '10' || val === '15') {
    if (restCol) restCol.classList.remove('hidden');
    if (dateCol) dateCol.classList.remove('hidden');
    if (restInput) restInput.value = val === '10' ? '15' : '10';
  } else {
    if (restCol) restCol.classList.add('hidden');
    if (dateCol) dateCol.classList.add('hidden');
    if (restInput) restInput.value = '';
  }
}

let additionalAfastamentos = [];

const AFASTAMENTO_TYPE_OPTIONS = [
  'Licença para tratamento de saúde',
  'Férias prêmio afastamento',
  'Licença gestação',
  'Licença maternidade',
  'Prorrogação de licença maternidade',
  'Ampliação de licença maternidade',
  'Afastamento por motivo de luto',
  'Afastamento por motivo de casamento',
  'Afastamento preliminar à aposentadoria',
  'Licença paternidade',
  'Afastamento para frequentar curso de formação',
  'Afastamento para campanha eleitoral',
  'Férias regulamentares',
  'Licença para tratar de interesse particular',
  'Disposição sem ônus',
  'Perícia médica solicitada pelo servidor ao INSS',
  'Retorno INSS'
];

function addAdditionalAfastamentoRow(data = {}) {
  const defaultItem = {
    tipoAfastamento: data.tipoAfastamento || '',
    dataInicio: data.dataInicio || '',
    dataFim: data.dataFim || '',
    numeroDias: data.numeroDias || '',
    meses: data.meses || '',
    dataPublicacao: data.dataPublicacao || '',
    quinquenios: Array.isArray(data.quinquenios) ? data.quinquenios : [],
    orgao: data.orgao || '',
    publicacaoDisposicao: data.publicacaoDisposicao || '',
    feriasAcao: data.feriasAcao || 'inclusao',
    diasUteis: data.diasUteis || '',
    restanteDias: data.restanteDias || '',
    restanteDataInicio: data.restanteDataInicio || ''
  };
  additionalAfastamentos.push(defaultItem);
  renderAdditionalAfastamentos();
  triggerLivePreview();
}

function removeAdditionalAfastamentoRow(index) {
  additionalAfastamentos.splice(index, 1);
  renderAdditionalAfastamentos();
  triggerLivePreview();
}

function updateAdditionalAfastamento(index, fields, reRender = true) {
  if (!additionalAfastamentos[index]) return;
  Object.assign(additionalAfastamentos[index], fields);
  if (reRender) {
    renderAdditionalAfastamentos();
  } else {
    const previewEl = document.getElementById(`add_afast_live_preview_${index}`);
    if (previewEl) {
      const txt = generateAfastamentoText(additionalAfastamentos[index]);
      previewEl.innerHTML = '<strong class="font-bold not-italic">Pré-visualização:</strong> ' + (txt ? txt : '<span class="text-gray-400 font-normal">Preencha os campos para visualizar a redação.</span>');
    }
  }
  triggerLivePreview();
}

function toggleAdditionalAfastQuinquenio(index, q) {
  if (!additionalAfastamentos[index]) return;
  const list = additionalAfastamentos[index].quinquenios || [];
  const idx = list.indexOf(q);
  if (idx > -1) {
    list.splice(idx, 1);
  } else {
    list.push(q);
    list.sort();
  }
  additionalAfastamentos[index].quinquenios = list;
  const previewEl = document.getElementById(`add_afast_live_preview_${index}`);
  if (previewEl) {
    const txt = generateAfastamentoText(additionalAfastamentos[index]);
    previewEl.innerHTML = '<strong class="font-bold not-italic">Pré-visualização:</strong> ' + (txt ? txt : '<span class="text-gray-400 font-normal">Preencha os campos para visualizar a redação.</span>');
  }
  triggerLivePreview();
}

function handleAdditionalDiasUteisChange(index, val) {
  if (!additionalAfastamentos[index]) return;
  const restante = val === '10' ? '15' : (val === '15' ? '10' : '');
  updateAdditionalAfastamento(index, {
    diasUteis: val,
    restanteDias: restante
  }, true);
}

function renderAdditionalAfastamentos() {
  const container = document.getElementById('additionalAfastamentosContainer');
  if (!container) return;
  container.innerHTML = '';

  additionalAfastamentos.forEach((a, index) => {
    const card = document.createElement('div');
    card.className = 'p-4 bg-amber-50/70 border border-amber-300 rounded-2xl space-y-3 relative';
    
    const tipo = a.tipoAfastamento || '';
    const isFeriasPremio = tipo === 'Férias prêmio afastamento';
    const isPreliminarOuPart = (tipo === 'Afastamento preliminar à aposentadoria' || tipo === 'Licença para tratar de interesse particular');
    const isFeriasReg = tipo === 'Férias regulamentares';
    const isDisposicao = tipo === 'Disposição sem ônus';
    const isInss = (tipo === 'Perícia médica solicitada pelo servidor ao INSS' || tipo === 'Retorno INSS');
    const isCursoFormacao = (tipo === 'Afastamento para frequentar curso de formação');
    
    const showInicio = true;
    const showDataFim = isCursoFormacao;
    const showMeses = isFeriasPremio;
    const showDias = (!isPreliminarOuPart && !isFeriasReg && !isDisposicao && !isInss && !isCursoFormacao);
    const showPublicacao = (!isFeriasReg && !isDisposicao && !isInss);

    const previewText = generateAfastamentoText(a);

    card.innerHTML = `
      <div class="flex justify-between items-center pb-2 border-b border-amber-200">
        <span class="text-xs font-black text-amber-900 uppercase tracking-tight">AFASTAMENTO ADICIONAL #${index + 2} PARA O MESMO SERVIDOR</span>
        <button 
          type="button" 
          onclick="removeAdditionalAfastamentoRow(${index})" 
          class="flex items-center gap-1 text-red-600 hover:text-red-800 font-bold text-xs cursor-pointer transition active:scale-95"
          title="Remover este afastamento adicional"
        >
          <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18m-2 0v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6m3 0V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>
          <span>Remover #${index + 2}</span>
        </button>
      </div>

      <!-- Linha Única: Tipo de Afastamento, Data Início, Meses, Dias, Publicado em -->
      <div class="flex flex-row flex-nowrap gap-2.5 items-end w-full">
        <div class="flex-1 min-w-[200px]">
          <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1 truncate">
            TIPO DE AFASTAMENTO
          </label>
          <select 
            id="add_afast_tipo_${index}" 
            class="w-full p-2 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-blue-500 outline-none text-xs font-bold text-gray-800"
            onchange="updateAdditionalAfastamento(${index}, { tipoAfastamento: this.value })"
          >
            <option value="">Selecione</option>
            ${AFASTAMENTO_TYPE_OPTIONS.map(opt => `<option value="${opt}" ${tipo === opt ? 'selected' : ''}>${opt}</option>`).join('')}
          </select>
        </div>

        <div class="w-36 sm:w-40 shrink-0">
          <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1 truncate">DATA INÍCIO <span class="text-red-500">*</span></label>
          <input 
            type="date" 
            id="add_afast_inicio_${index}" 
            class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-medium text-gray-700" 
            value="${a.dataInicio || ''}"
            onchange="updateAdditionalAfastamento(${index}, { dataInicio: this.value }, false)" 
          />
        </div>

        <div class="${showDataFim ? '' : 'hidden'} w-36 sm:w-40 shrink-0">
          <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1 truncate">DATA FIM <span class="text-[9px] text-gray-400 font-normal">(Opcional)</span></label>
          <input 
            type="date" 
            id="add_afast_fim_${index}" 
            class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-medium text-gray-700" 
            value="${a.dataFim || ''}"
            onchange="updateAdditionalAfastamento(${index}, { dataFim: this.value }, false)" 
          />
        </div>

        <div class="${showMeses ? '' : 'hidden'} w-20 shrink-0">
          <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1 text-center">MESES</label>
          <input 
            type="number" 
            min="0" 
            id="add_afast_meses_${index}" 
            placeholder="Ex: 1" 
            class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-bold text-center" 
            value="${a.meses || ''}"
            oninput="updateAdditionalAfastamento(${index}, { meses: this.value }, false)" 
          />
        </div>

        <div class="${showDias ? '' : 'hidden'} w-20 shrink-0">
          <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1 text-center">DIAS</label>
          <input 
            type="number" 
            min="1" 
            id="add_afast_dias_${index}" 
            placeholder="Ex: 15" 
            class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-bold text-center" 
            value="${a.numeroDias || ''}"
            oninput="updateAdditionalAfastamento(${index}, { numeroDias: this.value }, false)" 
          />
        </div>

        <div class="${showPublicacao ? '' : 'hidden'} w-36 sm:w-40 shrink-0">
          <label class="block text-[10px] font-bold uppercase text-gray-600 mb-1 truncate">PUBLICADO EM <span class="text-[9px] text-gray-400 font-normal">(Opcional)</span></label>
          <input 
            type="date" 
            id="add_afast_pub_${index}" 
            class="w-full p-1.5 border border-gray-300 rounded-xl bg-white text-xs font-medium text-gray-700" 
            value="${a.dataPublicacao || ''}"
            onchange="updateAdditionalAfastamento(${index}, { dataPublicacao: this.value }, false)" 
          />
        </div>
      </div>

      <!-- Box de Quinquênios (se Férias prêmio afastamento) -->
      <div class="${isFeriasPremio ? '' : 'hidden'} p-3 bg-amber-50/70 border border-amber-300 rounded-2xl space-y-1.5">
        <label class="block text-[10px] font-bold uppercase text-amber-900">
          QUINQUÊNIO(S) DE EXERCÍCIO DE REFERÊNCIA: <span class="text-red-500">*</span>
        </label>
        <div class="flex flex-wrap items-center gap-2">
          ${['1º', '2º', '3º', '4º', '5º', '6º', '7º'].map(q => `
            <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-amber-200 hover:border-amber-400 bg-white text-xs font-bold text-gray-800 cursor-pointer shadow-2xs transition select-none">
              <input 
                type="checkbox" 
                value="${q}" 
                ${(a.quinquenios || []).includes(q) ? 'checked' : ''} 
                onchange="toggleAdditionalAfastQuinquenio(${index}, '${q}')"
                class="w-4 h-4 text-amber-600 rounded cursor-pointer" 
              />
              <span>${q}</span>
            </label>
          `).join('')}
        </div>
      </div>

      <!-- Box de Férias Regulamentares (se Férias regulamentares) -->
      <div class="${isFeriasReg ? '' : 'hidden'} p-3 bg-white border border-gray-200 rounded-xl space-y-3">
        <div class="flex items-center gap-2">
          <input 
            type="checkbox" 
            id="add_afast_ferias_acao_${index}" 
            ${a.feriasAcao === 'alteracao' ? 'checked' : ''} 
            class="w-4 h-4 text-blue-600 rounded" 
            onchange="updateAdditionalAfastamento(${index}, { feriasAcao: this.checked ? 'alteracao' : 'inclusao' })" 
          />
          <label for="add_afast_ferias_acao_${index}" class="text-xs font-bold text-gray-700 uppercase cursor-pointer">
            Alteração de férias regulamentares? (Desmarcado = Inclusão)
          </label>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <div>
            <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">Dias Úteis</label>
            <select 
              id="add_afast_dias_uteis_${index}" 
              class="w-full p-2 border rounded-lg bg-white text-xs font-bold" 
              onchange="handleAdditionalDiasUteisChange(${index}, this.value)"
            >
              <option value="">Selecione...</option>
              <option value="10" ${a.diasUteis === '10' ? 'selected' : ''}>10</option>
              <option value="15" ${a.diasUteis === '15' ? 'selected' : ''}>15</option>
              <option value="25" ${a.diasUteis === '25' ? 'selected' : ''}>25</option>
            </select>
          </div>
          <div class="${(a.diasUteis === '10' || a.diasUteis === '15') ? '' : 'hidden'}">
            <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">Restante (Dias Úteis)</label>
            <input type="text" class="w-full p-2 border rounded-lg bg-gray-100 text-xs font-bold" value="${a.restanteDias || ''}" readonly />
          </div>
          <div class="${(a.diasUteis === '10' || a.diasUteis === '15') ? '' : 'hidden'}">
            <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">Data Início do Restante</label>
            <input 
              type="date" 
              class="w-full p-2 border rounded-lg bg-white text-xs" 
              value="${a.restanteDataInicio || ''}" 
              onchange="updateAdditionalAfastamento(${index}, { restanteDataInicio: this.value }, false)" 
            />
          </div>
        </div>
      </div>

      <!-- Box de Disposição sem Ônus (se Disposição sem ônus) -->
      <div class="${isDisposicao ? '' : 'hidden'} p-3 bg-white border border-gray-200 rounded-xl space-y-3">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">Órgão de Destino</label>
            <input 
              type="text" 
              placeholder="Ex: Secretaria de Saúde" 
              class="w-full p-2 border rounded-lg bg-white text-xs font-bold uppercase" 
              value="${a.orgao || ''}"
              oninput="this.value = this.value.toUpperCase(); updateAdditionalAfastamento(${index}, { orgao: this.value }, false)" 
            />
          </div>
          <div>
            <label class="block text-[9px] font-bold uppercase text-gray-500 mb-1">Publicação no MG</label>
            <input 
              type="date" 
              class="w-full p-2 border rounded-lg bg-white text-xs" 
              value="${a.publicacaoDisposicao || ''}"
              onchange="updateAdditionalAfastamento(${index}, { publicacaoDisposicao: this.value }, false)" 
            />
          </div>
        </div>
      </div>

      <!-- Linha 3: Pré-visualização Verde Oficial para este afastamento adicional -->
      <div class="p-3 bg-emerald-50/60 border border-emerald-200 rounded-xl space-y-0.5">
        <p class="text-[10px] font-black uppercase tracking-wider text-emerald-700">PRÉ-VISUALIZAÇÃO:</p>
        <p id="add_afast_live_preview_${index}" class="text-xs text-emerald-800 font-bold italic leading-relaxed">
          <strong class="font-bold not-italic">Pré-visualização:</strong> ${previewText ? previewText : '<span class="text-gray-400 font-normal">Preencha os campos para visualizar a redação.</span>'}
        </p>
      </div>
    `;
    container.appendChild(card);
  });
}

// -----------------------------------------------------------------------------
// Alteração de Carga Horária: Controladores
// -----------------------------------------------------------------------------
function handleChSubstChange() {
  const isSub = document.getElementById('ch_is_substituicao')?.checked;
  const box = document.getElementById('chSubstituidoBox');
  if (box) box.classList.toggle('hidden', !isSub);
  handleChTipoChange();
}

function handleChTipoChange() {
  const tipo = document.getElementById('ch_tipo_alteracao')?.value || '';
  const isSub = document.getElementById('ch_is_substituicao')?.checked;
  const normalCol = document.getElementById('chDataNormalCol');
  const periodoCol = document.getElementById('chDataPeriodoSubstCol');
  const aejBox = document.getElementById('chDispensaAejBox');

  const isSubPeriod = isSub && ['Incluir carga horária', 'Alterar carga horária', 'Incluir AEJ'].includes(tipo);
  if (normalCol) normalCol.classList.toggle('hidden', isSubPeriod);
  if (periodoCol) periodoCol.classList.toggle('hidden', !isSubPeriod);

  if (aejBox) aejBox.classList.toggle('hidden', tipo !== 'Dispensa de AEJ');
}

function handleEcHoursChange() {
  const val = Number(document.getElementById('ch_ec_horas')?.value || 0);
  const diffBox = document.getElementById('chDataDiffEcBox');
  if (diffBox) diffBox.classList.toggle('hidden', val <= 0);
  checkPrevidenciaVisibility();
}

function handleTemDataDifEc() {
  const checked = document.getElementById('ch_tem_data_dif_ec')?.checked;
  const input = document.getElementById('ch_data_dif_ec');
  if (input) input.classList.toggle('hidden', !checked);
}

function handleAejHoursChange() {
  const aej = Number(document.getElementById('ch_aej_horas')?.value || 0);
  const ecAej = Number(document.getElementById('ch_ec_aej_horas')?.value || 0);
  const diffBox = document.getElementById('chDataDiffAejBox');
  if (diffBox) diffBox.classList.toggle('hidden', (aej <= 0 && ecAej <= 0));
  checkPrevidenciaVisibility();
  refreshCargaHorariaRows();
}

function handleTemDataDifAej() {
  const checked = document.getElementById('ch_tem_data_dif_aej')?.checked;
  const input = document.getElementById('ch_data_dif_aej');
  if (input) input.classList.toggle('hidden', !checked);
}

function checkPrevidenciaVisibility() {
  const ec = Number(document.getElementById('ch_ec_horas')?.value || 0);
  const aej = Number(document.getElementById('ch_aej_horas')?.value || 0);
  const ecAej = Number(document.getElementById('ch_ec_aej_horas')?.value || 0);
  const showBox = ec > 0 || aej > 0 || ecAej > 0;

  const box = document.getElementById('chContribuicaoBox');
  if (box) box.classList.toggle('hidden', !showBox);
}

let currentChContribuicaoAec = null;
let currentChContribuicaoAej = null;

function toggleChContribuicaoAec(radio) {
  if (currentChContribuicaoAec === radio.value) {
    radio.checked = false;
    currentChContribuicaoAec = null;
  } else {
    currentChContribuicaoAec = radio.value;
  }
  triggerLivePreview();
}

function toggleChContribuicaoAej(radio) {
  if (currentChContribuicaoAej === radio.value) {
    radio.checked = false;
    currentChContribuicaoAej = null;
  } else {
    currentChContribuicaoAej = radio.value;
  }
  triggerLivePreview();
}

function handleChExcedenteChange() {
  const checked = document.getElementById('ch_is_excedente')?.checked;
  const box = document.getElementById('chExcedenteBox');
  if (box) box.classList.toggle('hidden', !checked);
}

function handleChComplementando() {
  const val = document.getElementById('ch_complementando')?.value;
  const unInput = document.getElementById('ch_unidade_excedente');
  if (unInput && val === 'Não') unInput.value = '';
}

// -----------------------------------------------------------------------------
// Geração Oficial de Redação (100% Fiel ao React original)
// -----------------------------------------------------------------------------
function generateContratacaoText() {
  const tipo = document.getElementById('contratacao_tipo')?.value || '';
  if (!tipo) return '';

  const cargo = document.getElementById('rec_cargo')?.value || '';
  const adm = document.getElementById('rec_adm')?.value || '';
  const dataInicio = document.getElementById('contratacao_data_inicio')?.value || '';
  const dataFim = document.getElementById('contratacao_data_fim')?.value || '';
  const publicacao = document.getElementById('contratacao_publicacao')?.value || '';

  if (tipo.startsWith('Manutenção de carga horária')) {
    const isMagOuAdm = tipo.includes('magistério') || tipo.includes('administrativo');
    const nat = document.getElementById('contratacao_natureza_manut')?.value || '';
    const isSub = document.getElementById('contratacao_is_substituicao_manut')?.checked;

    let t = tipo;
    if (isMagOuAdm && nat) t += `, Natureza: ${nat},`;
    t += ` no período de ${formatDateDisplay(dataInicio)} a ${formatDateDisplay(dataFim)}, cargo ${cargo}, admissão ${adm}`;
    if (isSub) {
      const sMasp = document.getElementById('contratacao_subst_masp')?.value || '';
      const sAdm = document.getElementById('contratacao_subst_adm')?.value || '01';
      const sCargo = document.getElementById('contratacao_subst_cargo')?.value || '';
      const sGN = document.getElementById('contratacao_subst_gn')?.value || '';
      t += `, em substituição, Dados do substituído: Masp ${sMasp}, admissão ${sAdm}, cargo ${sCargo}, GN Substituição ${sGN}`;
    }
    return t;
  }

  if (tipo.startsWith('Dispensa')) {
    const isFgCc = tipo.includes('Função gratificada') || tipo.includes('Cargo em comissão');
    const pubText = isFgCc ? `, conforme MG de ${publicacao ? formatDateDisplay(publicacao) : 'aguardando publicação'}` : '';
    const nat = document.getElementById('contratacao_natureza_dispensa')?.value || '';

    let t = tipo;
    if (nat && !isFgCc) t += `, Natureza: ${nat},`;
    t += ` ac/ de ${formatDateDisplay(dataInicio)}, cargo ${cargo}, admissão ${adm}${pubText}`;
    return t;
  }

  if (tipo === 'Exoneração') {
    const subTipo = document.getElementById('contratacao_sub_tipo')?.value || 'do cargo de provimento efetivo';
    const pubText = `, ${publicacao ? formatDateDisplay(publicacao) : 'aguardando publicação'}`;
    return `${tipo} ${subTipo} ac/ de ${formatDateDisplay(dataInicio)}, cargo ${cargo}, admissão ${adm}${pubText}`;
  }

  if (tipo === 'Nomeação') {
    const subTipo = document.getElementById('contratacao_sub_tipo')?.value || 'para o cargo de provimento efetivo';
    if (subTipo === 'para o cargo de provimento efetivo') {
      const pubText = publicacao ? formatDateDisplay(publicacao) : 'aguardando publicação';
      const posse = document.getElementById('contratacao_data_posse')?.value || '';
      const exercicio = document.getElementById('contratacao_data_exercicio')?.value || '';
      return `${tipo} ${subTipo}, conforme ato publicado no MG de ${pubText}, cargo ${cargo}, admissão ${adm}, posse em ${formatDateDisplay(posse)}, exercício em ${formatDateDisplay(exercicio)}`;
    }
    return `${tipo} ${subTipo} ac/ de ${formatDateDisplay(dataInicio)}, cargo ${cargo}, admissão ${adm}, publicado em ${formatDateDisplay(publicacao)}`;
  }

  // Contratos padrão
  const tipoVaga = document.getElementById('contratacao_tipo_vaga')?.value || '';
  const nat = document.getElementById('contratacao_natureza_padrao')?.value || '';
  let text = `${tipo} ${tipoVaga}`;
  if (nat) text += `, Natureza: ${nat},`;
  text += ` no período de ${formatDateDisplay(dataInicio)} a ${formatDateDisplay(dataFim)}, cargo ${cargo}, admissão ${adm}`;

  if (tipoVaga === 'em substituição') {
    const sMasp = document.getElementById('contratacao_subst_masp')?.value || '';
    const sAdm = document.getElementById('contratacao_subst_adm')?.value || '01';
    const sCargo = document.getElementById('contratacao_subst_cargo')?.value || '';
    const sGN = document.getElementById('contratacao_subst_gn')?.value || '';
    text += `, Dados do substituído: Masp ${sMasp}, admissão ${sAdm}, cargo ${sCargo}, GN Substituição ${sGN}`;
  }
  return text;
}

function generateFaltaText(customData = null) {
  let tipo, mesAno, reg, rb, aec, aej, dias, sMasp, sAdm, sGN, repMesAno;

  if (customData) {
    tipo = customData.tipoFalta || '';
    mesAno = customData.mesAno || '';
    reg = customData.tipoRegistro || 'MAG';
    rb = customData.rb || '';
    aec = customData.aec || '';
    aej = customData.aej || '';
    dias = customData.dias || '';
    sMasp = customData.substituidoMasp || '';
    sAdm = customData.substituidoAdm || '01';
    sGN = customData.substituidoGN || '';
    repMesAno = customData.reposicaoMesAno || '';
  } else {
    tipo = document.getElementById('falta_tipo')?.value || '';
    const manualEl = document.getElementById('falta_mes_ano_manual');
    const manualVal = manualEl && !manualEl.classList.contains('hidden') ? manualEl.value.trim() : '';
    mesAno = manualVal || document.getElementById('falta_mes_ano')?.value || '';
    reg = document.querySelector('input[name="falta_tipo_registro"]:checked')?.value || 'MAG';
    rb = document.getElementById('falta_rb')?.value || '';
    aec = document.getElementById('falta_aec')?.value || '';
    aej = document.getElementById('falta_aej')?.value || '';
    dias = document.getElementById('falta_dias')?.value || '';
    sMasp = document.getElementById('falta_subst_masp')?.value || '';
    sAdm = document.getElementById('falta_subst_adm')?.value || '01';
    sGN = document.getElementById('falta_subst_gn')?.value || '';
    repMesAno = document.getElementById('falta_reposicao_mes_ano')?.value || '';
  }

  if (!tipo || !mesAno) return '';

  let formattedMes = mesAno;
  if (mesAno.includes('-')) {
    const [y, m] = mesAno.split('-');
    formattedMes = `${m}/${y}`;
  }
  const regNormalized = reg || 'MAG';

  let text = `Incluir ${tipo} referente ao mês ${formattedMes} (${regNormalized})`;
  if (regNormalized === 'MAG') {
    const parts = [];
    if (rb) parts.push(`RB: ${rb} h/a`);
    if (aec) parts.push(`AEC: ${aec} h/a`);
    if (aej) parts.push(`AEJ: ${aej} h/a`);
    if (parts.length > 0) text += ` - ${parts.join(', ')}`;
  } else {
    if (dias) text += ` - Dias: ${dias}`;
  }

  if (tipo.includes('12 - Reposição Subst.')) {
    text += `, Dados do substituído: Masp ${sMasp}, admissão ${sAdm}, GN Substituição ${sGN}`;
  }

  if (tipo.toLowerCase().includes('reposição') && repMesAno) {
    let repFormatted = repMesAno;
    if (repMesAno.includes('-')) {
      const [ry, rm] = repMesAno.split('-');
      repFormatted = `${rm}/${ry}`;
    }
    text += `, repostos em ${repFormatted}`;
  }

  return text;
}

function generateMovimentacaoText() {
  const tipo = document.getElementById('mov_tipo')?.value || '';
  const dataMG = document.getElementById('mov_data_mg')?.value || '';
  const exercicio = document.getElementById('mov_data_exercicio')?.value || '';
  const cargo = document.getElementById('rec_cargo')?.value || '';
  const adm = document.getElementById('rec_adm')?.value || '';
  const comAlteracao = document.getElementById('mov_com_alteracao_carga')?.checked;

  if (!tipo) return '';
  let text = `Incluir ${tipo} conforme MG de ${formatDateDisplay(dataMG)}`;
  if (comAlteracao) text += `, com alteração de carga horária`;
  text += `, cargo ${cargo}, admissão ${adm}, exercício em ${formatDateDisplay(exercicio)}`;
  return text;
}

function generateAfastamentoText(customData = null) {
  const tipo = customData ? (customData.tipoAfastamento || '') : (document.getElementById('afast_tipo')?.value || '');
  const dataInicio = customData ? (customData.dataInicio || '') : (document.getElementById('afast_data_inicio')?.value || '');
  if (!tipo) return '';

  const pub = customData ? (customData.dataPublicacao || '') : (document.getElementById('afast_publicacao')?.value || '');
  const pubText = pub ? `MG de ${formatDateDisplay(pub)}` : 'aguardando publicação';

  if (tipo === 'Férias prêmio afastamento') {
    const meses = customData ? (customData.meses || '') : (document.getElementById('afast_meses')?.value || '');
    const dias = customData ? (customData.numeroDias || '') : (document.getElementById('afast_dias')?.value || '');
    const selectedQuins = customData 
      ? (Array.isArray(customData.quinquenios) ? customData.quinquenios : [])
      : Array.from(document.querySelectorAll('input[name="afast_quinquenio_chk"]:checked')).map(el => el.value);
    
    let quinText = '';
    if (selectedQuins.length === 1) {
      quinText = `referente ao ${selectedQuins[0]} quinquênio`;
    } else if (selectedQuins.length > 1) {
      const last = selectedQuins[selectedQuins.length - 1];
      const initial = selectedQuins.slice(0, -1).join(', ');
      quinText = `referente aos ${initial} e ${last} quinquênios`;
    } else {
      quinText = 'referente ao ___ quinquênio';
    }

    const tempoParts = [];
    if (meses) tempoParts.push(`${meses} ${parseInt(meses) === 1 ? 'mês' : 'meses'}`);
    if (dias) tempoParts.push(`${dias} ${parseInt(dias) === 1 ? 'dia' : 'dias'}`);
    const tempoText = tempoParts.join(' e ') || '___ dias';

    const pubFeriasText = pub ? `publicado no MG de ${formatDateDisplay(pub)}` : 'aguardando publicação';
    return `Incluir ${tipo}, ${tempoText}, ${quinText}, ac/ de ${formatDateDisplay(dataInicio)}, ${pubFeriasText}`;
  }

  if (tipo === 'Afastamento preliminar à aposentadoria') {
    return `Incluir ${tipo} ac/ de ${formatDateDisplay(dataInicio)}, ${pubText}`;
  }

  if (tipo === 'Licença para tratar de interesse particular') {
    return `Incluir ${tipo}, ac/ de ${formatDateDisplay(dataInicio)}, conforme publicação no ${pubText}`;
  }

  if (tipo === 'Férias regulamentares') {
    const isAlteracao = customData ? (customData.feriasAcao === 'alteracao') : document.getElementById('afast_ferias_acao')?.checked;
    const dias = customData ? (customData.diasUteis || '') : (document.getElementById('afast_dias_uteis')?.value || '');
    if (dias === '25') {
      return isAlteracao 
        ? `Alterar férias regulamentares para 25 dias úteis ac/ de ${formatDateDisplay(dataInicio)}`
        : `Incluir férias regulamentares, por 25 dias úteis ac/ de ${formatDateDisplay(dataInicio)}`;
    }
    let text = isAlteracao
      ? `Alterar férias regulamentares para ${dias || '___'} dias úteis (1º período) ac/ de ${formatDateDisplay(dataInicio)}`
      : `Incluir férias regulamentares, por ${dias || '___'} dias úteis (1º período) ac/ de ${formatDateDisplay(dataInicio)}`;

    const restDias = customData ? (customData.restanteDias || '') : document.getElementById('afast_restante_dias')?.value;
    const restData = customData ? (customData.restanteDataInicio || '') : document.getElementById('afast_restante_data_inicio')?.value;
    if (restDias && restData) {
      text += `; e ${restDias} dias úteis (2º período) ac/ de ${formatDateDisplay(restData)}`;
    }
    return text;
  }

  if (tipo === 'Disposição sem ônus') {
    const orgao = customData ? (customData.orgao || '___') : (document.getElementById('afast_orgao')?.value || '___');
    const pubDisp = customData ? (customData.publicacaoDisposicao || '') : document.getElementById('afast_publicacao_disposicao')?.value;
    const pubDispText = pubDisp ? `MG de ${formatDateDisplay(pubDisp)}` : 'aguardando publicação';
    return `Incluir ${tipo}, junto à(ao) ${orgao}, ac/ de ${formatDateDisplay(dataInicio)}, conforme publicação no ${pubDispText}`;
  }

  if (tipo === 'Retorno INSS' || tipo === 'Perícia médica solicitada pelo servidor ao INSS') {
    return `Incluir ${tipo}, ac/ de ${formatDateDisplay(dataInicio)}`;
  }

  if (tipo === 'Afastamento para frequentar curso de formação') {
    const dataFim = customData ? (customData.dataFim || '') : (document.getElementById('afast_data_fim')?.value || '');
    if (dataFim) {
      return `Incluir ${tipo}, no período de ${formatDateDisplay(dataInicio)} a ${formatDateDisplay(dataFim)}, ${pubText}`;
    }
    return `Incluir ${tipo}, ac/ de ${formatDateDisplay(dataInicio)}, ${pubText}`;
  }

  // Padrão de preenchimento para todos os outros afastamentos
  const dias = customData ? (customData.numeroDias || '___') : (document.getElementById('afast_dias')?.value || '___');
  return `Incluir ${tipo} por ${dias} dias ac/ de ${formatDateDisplay(dataInicio)}, ${pubText}`;
}

function generateCargaHorariaText() {
  const tipo = document.getElementById('ch_tipo_alteracao')?.value || '';
  if (!tipo) return '';

  const isSub = document.getElementById('ch_is_substituicao')?.checked;
  const isSubPeriod = isSub && ['Incluir carga horária', 'Alterar carga horária', 'Incluir AEJ'].includes(tipo);

  let text = '';
  if (tipo === 'Dispensa de AEJ') {
    const nat = document.getElementById('ch_natureza_dispensa_aej')?.value || '';
    const dt = document.getElementById('ch_data_alteracao')?.value || '';
    text = `Dispensa de AEJ (Nat ${nat}) a partir de ${formatDateDisplay(dt)}`;
  } else if (isSubPeriod) {
    const ini = document.getElementById('ch_data_inicio_subst')?.value || '';
    const fim = document.getElementById('ch_data_fim_subst')?.value || '';
    text = `${tipo} no período de ${formatDateDisplay(ini)} a ${formatDateDisplay(fim)}`;
  } else {
    const dt = document.getElementById('ch_data_alteracao')?.value || '';
    text = `${tipo} a partir de ${formatDateDisplay(dt)}`;
  }

  const parts = [];
  const rb = document.getElementById('ch_rb_horas')?.value;
  const ec = document.getElementById('ch_ec_horas')?.value;
  const aej = document.getElementById('ch_aej_horas')?.value;
  const ecAej = document.getElementById('ch_ec_aej_horas')?.value;

  if (rb) parts.push(`RB: ${rb} h/a`);
  if (ec) {
    let ecText = `EC: ${ec} h/a`;
    if (document.getElementById('ch_tem_data_dif_ec')?.checked) {
      const dt = document.getElementById('ch_data_dif_ec')?.value;
      if (dt) ecText += ` ac/ ${formatDateDisplay(dt)}`;
    }
    if (document.getElementById('ch_sem_vinculacao')?.checked) ecText += ' (Sem vinculação financeira)';
    parts.push(ecText);
  }
  if (aej) {
    let aejText = `AEJ: ${aej} h/a`;
    if (document.getElementById('ch_tem_data_dif_aej')?.checked) {
      const dt = document.getElementById('ch_data_dif_aej')?.value;
      if (dt) aejText += ` ac/ ${formatDateDisplay(dt)}`;
    }
    parts.push(aejText);
  }
  if (ecAej) {
    let ecAejText = `EC AEJ: ${ecAej} h/a`;
    if (document.getElementById('ch_tem_data_dif_aej')?.checked) {
      const dt = document.getElementById('ch_data_dif_aej')?.value;
      if (dt) ecAejText += ` ac/ ${formatDateDisplay(dt)}`;
    }
    parts.push(ecAejText);
  }

  if (parts.length > 0) text += ` (${parts.join(', ')})`;

  if (isSub) {
    const sMasp = document.getElementById('ch_subst_masp')?.value;
    const sAdm = document.getElementById('ch_subst_adm')?.value;
    const sGN = document.getElementById('ch_subst_gn')?.value;
    const sParts = [];
    if (sMasp) sParts.push(`Masp ${sMasp}`);
    if (sAdm) sParts.push(`adm. ${sAdm}`);
    if (sGN) sParts.push(`GN ${sGN}`);
    if (sParts.length > 0) text += `, em substituição (${sParts.join(', ')})`;
  }

  if (document.getElementById('ch_is_excedente')?.checked) {
    const tipoExc = document.getElementById('ch_tipo_excedente')?.value === 'total' ? 'Excedente Total' : 'Excedente Parcial';
    let excInfo = tipoExc;
    if (document.getElementById('ch_complementando')?.value === 'Sim') {
      const un = document.getElementById('ch_unidade_excedente')?.value;
      if (un) excInfo += ` - Complementando em: ${un}`;
    }
    text += ` - ${excInfo}`;
  }

  const contribAec = document.querySelector('input[name="ch_contribuicao_aec"]:checked')?.value;
  if (contribAec === 'com') text += ', AEC com contribuição previdenciária';
  else if (contribAec === 'sem') text += ', AEC sem contribuição previdenciária';

  const contribAej = document.querySelector('input[name="ch_contribuicao_aej"]:checked')?.value;
  if (contribAej === 'com') text += ', AEJ com contribuição previdenciária';
  else if (contribAej === 'sem') text += ', AEJ sem contribuição previdenciária';

  return text;
}

function triggerLivePreview() {
  if (currentGuideType === 'Contratações') {
    const el = document.getElementById('contratacao_live_preview');
    if (el) {
      const txt = generateContratacaoText();
      el.innerHTML = '<strong class="font-bold not-italic">Redação na Guia:</strong>' + (txt ? ' ' + txt : '');
    }
  } else if (currentGuideType === 'Faltas') {
    const el = document.getElementById('falta_live_preview');
    if (el) {
      const txt = generateFaltaText();
      el.innerHTML = '<strong class="font-bold not-italic">Pré-visualização:</strong>' + (txt ? ' ' + txt : '');
    }
    if (Array.isArray(additionalFaltas)) {
      additionalFaltas.forEach((f, idx) => {
        const addEl = document.getElementById(`add_falta_live_preview_${idx}`);
        if (addEl) {
          const addTxt = generateFaltaText(f);
          addEl.innerHTML = '<strong class="font-bold not-italic">Pré-visualização:</strong> ' + (addTxt ? addTxt : '<span class="text-gray-400 font-normal">Preencha os campos para visualizar a redação.</span>');
        }
      });
    }
  } else if (currentGuideType === 'Movimentações') {
    const el = document.getElementById('mov_live_preview');
    if (el) {
      const txt = generateMovimentacaoText();
      el.innerHTML = '<strong class="font-bold not-italic">Pré-visualização:</strong>' + (txt ? ' ' + txt : '');
    }
  } else if (currentGuideType === 'Afastamentos') {
    const el = document.getElementById('afast_live_preview');
    if (el) {
      const txt = generateAfastamentoText();
      el.innerHTML = '<strong class="font-bold not-italic">Pré-visualização:</strong>' + (txt ? ' ' + txt : '');
    }
    if (Array.isArray(additionalAfastamentos)) {
      additionalAfastamentos.forEach((a, idx) => {
        const addEl = document.getElementById(`add_afast_live_preview_${idx}`);
        if (addEl) {
          const addTxt = generateAfastamentoText(a);
          addEl.innerHTML = '<strong class="font-bold not-italic">Pré-visualização:</strong> ' + (addTxt ? addTxt : '<span class="text-gray-400 font-normal">Preencha os campos para visualizar a redação.</span>');
        }
      });
    }
  } else if (currentGuideType === 'Alteração de Carga horária') {
    const el = document.getElementById('ch_live_preview');
    if (el) el.innerText = generateCargaHorariaText() || 'Preencha os campos para visualizar a redação.';
  }
}

// -----------------------------------------------------------------------------
// Abertura e Fechamento do Modal
// -----------------------------------------------------------------------------
function openNewRecordModal() {
  clearAllFieldErrors();
  document.getElementById('modalRecordTitle').innerText = 'Inserir Novo Registro';
  document.getElementById('btnSubmitRecord').innerText = 'Inserir na Guia';
  document.getElementById('rec_id').value = '';
  document.getElementById('rec_masp').value = '';
  document.getElementById('rec_adm').value = '';
  document.getElementById('rec_nome').value = '';
  document.getElementById('rec_cargo').value = '';
  if (document.getElementById('rec_cargo_select')) document.getElementById('rec_cargo_select').value = '';
  document.getElementById('rec_exe').value = '';
  document.getElementById('rec_afa').value = '';
  currentEditingRecordObs = '';
  if (document.getElementById('rec_obs')) document.getElementById('rec_obs').value = '';
  if (document.getElementById('rec_info_text')) document.getElementById('rec_info_text').value = '';

  // Reseta Contratações
  if (document.getElementById('contratacao_tipo')) {
    document.getElementById('contratacao_tipo').value = '';
    handleContratacaoTipoChange();
  }

  // Reseta Faltas
  if (document.getElementById('falta_tipo')) {
    document.getElementById('falta_tipo').value = '';
    document.getElementById('falta_mes_ano').value = '';
    if (document.getElementById('falta_mes_ano_manual')) {
      document.getElementById('falta_mes_ano_manual').value = '';
      document.getElementById('falta_mes_ano_manual').classList.add('hidden');
      document.getElementById('falta_mes_ano').classList.remove('hidden');
    }
    if (document.getElementById('falta_rb')) document.getElementById('falta_rb').value = '';
    if (document.getElementById('falta_aec')) document.getElementById('falta_aec').value = '';
    if (document.getElementById('falta_aej')) document.getElementById('falta_aej').value = '';
    if (document.getElementById('falta_dias')) document.getElementById('falta_dias').value = '';
    additionalFaltas = [];
    renderAdditionalFaltas();
    handleFaltaTipoChange();
  }

  // Reseta Movimentações
  if (document.getElementById('mov_tipo')) {
    document.getElementById('mov_tipo').value = '';
    document.getElementById('mov_data_mg').value = '';
    document.getElementById('mov_com_alteracao_carga').checked = false;
    document.getElementById('mov_data_exercicio').value = '';
    if (document.getElementById('mov_cargo_preview')) document.getElementById('mov_cargo_preview').innerText = 'Cargo';
    if (document.getElementById('mov_adm_preview')) document.getElementById('mov_adm_preview').innerText = 'Admissão';
  }

  // Reseta Afastamentos
  if (document.getElementById('afast_tipo')) {
    document.getElementById('afast_tipo').value = '';
    document.getElementById('afast_data_inicio').value = '';
    if (document.getElementById('afast_data_fim')) document.getElementById('afast_data_fim').value = '';
    if (document.getElementById('afast_meses')) document.getElementById('afast_meses').value = '';
    if (document.getElementById('afast_dias')) document.getElementById('afast_dias').value = '';
    if (document.getElementById('afast_quinquenio')) document.getElementById('afast_quinquenio').value = '';
    if (document.getElementById('afast_publicacao')) document.getElementById('afast_publicacao').value = '';
    document.querySelectorAll('input[name="afast_quinquenio_chk"]').forEach(chk => { chk.checked = false; });
    additionalAfastamentos = [];
    renderAdditionalAfastamentos();
    handleAfastTipoChange();
  }

  // Reseta Carga Horária
  if (document.getElementById('ch_tipo_alteracao')) {
    document.getElementById('ch_tipo_alteracao').value = '';
    document.getElementById('ch_is_substituicao').checked = false;
    handleChSubstChange();
    document.querySelectorAll('input[name="ch_contribuicao_aec"]').forEach(r => { r.checked = false; });
    document.querySelectorAll('input[name="ch_contribuicao_aej"]').forEach(r => { r.checked = false; });
    currentChContribuicaoAec = null;
    currentChContribuicaoAej = null;
  }

  // Reseta Tabela de Carga Horária
  isCargaHorariaVisible = false;
  const wrapper = document.getElementById('cargaHorariaTableWrapper');
  if (wrapper) wrapper.classList.add('hidden');
  const container = document.getElementById('cargaHorariaRowsContainer');
  if (container) container.innerHTML = '';
  const labels = document.querySelectorAll('#btnCargaHorariaLabel, #btnCargaHorariaLabelMov');
  labels.forEach(lbl => { lbl.innerText = '+ Informar Carga Horária'; });

  // Reseta Importador de QI
  const qiStatusBox = document.getElementById('qiStatusBox');
  if (qiStatusBox) qiStatusBox.classList.add('hidden');
  const qiErrorBox = document.getElementById('qiErrorBox');
  if (qiErrorBox) { qiErrorBox.classList.add('hidden'); qiErrorBox.innerText = ''; }
  const qiWarningsBox = document.getElementById('qiWarningsBox');
  if (qiWarningsBox) { qiWarningsBox.classList.add('hidden'); qiWarningsBox.innerHTML = ''; }
  const qiSummaryGrid = document.getElementById('qiSummaryGrid');
  if (qiSummaryGrid) { qiSummaryGrid.classList.add('hidden'); qiSummaryGrid.innerHTML = ''; }
  const qiBtnLabel = document.getElementById('qiBtnLabel');
  if (qiBtnLabel) qiBtnLabel.innerText = 'Selecionar QI';
  const qiFileInput = document.getElementById('qiFileInput');
  if (qiFileInput) qiFileInput.value = '';

  syncAdmPreview();
  triggerLivePreview();
  const modal = document.getElementById('modalRecord');
  if (modal) {
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    modal.style.display = 'flex';
    const body = document.getElementById('recordModalBody');
    if (body) body.scrollTop = 0;
  }
}

function openEditRecordModal(r) {
  clearAllFieldErrors();
  document.getElementById('modalRecordTitle').innerText = 'Editar Registro';
  document.getElementById('btnSubmitRecord').innerText = 'Salvar Alterações';
  document.getElementById('rec_id').value = r.id || '';
  document.getElementById('rec_masp').value = formatMasp(r.masp || '');
  document.getElementById('rec_adm').value = r.adm || '01';
  document.getElementById('rec_nome').value = r.nome || '';
  document.getElementById('rec_cargo').value = r.cargo || '';
  document.getElementById('rec_exe').value = r.codSitExe || '';
  document.getElementById('rec_afa').value = r.codSitAfa || '';
  currentEditingRecordObs = r.obs || '';
  if (document.getElementById('rec_obs')) document.getElementById('rec_obs').value = r.obs || '';
  if (document.getElementById('rec_info_text')) document.getElementById('rec_info_text').value = r.informacoesText || '';

  // Carrega dados de Contratação
  if (r.contratacaoData && document.getElementById('contratacao_tipo')) {
    const cd = r.contratacaoData;
    document.getElementById('contratacao_tipo').value = cd.tipoContratacao || '';
    handleContratacaoTipoChange();

    if (document.getElementById('contratacao_natureza_padrao')) document.getElementById('contratacao_natureza_padrao').value = cd.natureza || '';
    if (document.getElementById('contratacao_natureza_manut')) document.getElementById('contratacao_natureza_manut').value = cd.natureza || '';
    if (document.getElementById('contratacao_natureza_dispensa')) document.getElementById('contratacao_natureza_dispensa').value = cd.natureza || '';
    if (document.getElementById('contratacao_tipo_vaga')) document.getElementById('contratacao_tipo_vaga').value = cd.tipoVaga || '';
    if (document.getElementById('contratacao_sub_tipo')) document.getElementById('contratacao_sub_tipo').value = cd.subTipo || '';
    if (document.getElementById('contratacao_forma_dispensa')) document.getElementById('contratacao_forma_dispensa').value = cd.formaDispensa || '';
    if (document.getElementById('contratacao_is_substituicao_manut')) document.getElementById('contratacao_is_substituicao_manut').checked = !!cd.isSubstituicao;
    if (document.getElementById('contratacao_subst_masp')) document.getElementById('contratacao_subst_masp').value = formatMasp(cd.substituidoMasp || '');
    if (document.getElementById('contratacao_subst_adm')) document.getElementById('contratacao_subst_adm').value = cd.substituidoAdm || '01';
    if (document.getElementById('contratacao_subst_cargo')) document.getElementById('contratacao_subst_cargo').value = cd.substituidoCargo || '';
    if (document.getElementById('contratacao_subst_gn')) document.getElementById('contratacao_subst_gn').value = cd.substituidoGN || '';
    if (document.getElementById('contratacao_data_inicio')) document.getElementById('contratacao_data_inicio').value = cd.dataInicio || '';
    if (document.getElementById('contratacao_data_fim')) document.getElementById('contratacao_data_fim').value = cd.dataFim || '';
    if (document.getElementById('contratacao_publicacao')) document.getElementById('contratacao_publicacao').value = cd.publicacao || '';
    if (document.getElementById('contratacao_data_posse')) document.getElementById('contratacao_data_posse').value = cd.dataPosse || '';
    if (document.getElementById('contratacao_data_exercicio')) document.getElementById('contratacao_data_exercicio').value = cd.dataExercicio || '';
    handleTipoVagaChange();
  }

  // Carrega dados de Faltas
  if (r.faltaData && document.getElementById('falta_tipo')) {
    const fd = r.faltaData;
    document.getElementById('falta_tipo').value = fd.tipoFalta || '';
    document.getElementById('falta_mes_ano').value = fd.mesAno || '';
    if (document.getElementById('falta_reposicao_mes_ano')) document.getElementById('falta_reposicao_mes_ano').value = fd.reposicaoMesAno || '';
    const regRadio = document.querySelector(`input[name="falta_tipo_registro"][value="${fd.tipoRegistro || 'MAG'}"]`);
    if (regRadio) regRadio.checked = true;
    handleFaltaTipoRegistroChange();

    if (document.getElementById('falta_dias')) document.getElementById('falta_dias').value = fd.dias || '';
    if (document.getElementById('falta_rb')) document.getElementById('falta_rb').value = fd.rb || '';
    if (document.getElementById('falta_aec')) document.getElementById('falta_aec').value = fd.aec || '';
    if (document.getElementById('falta_aej')) document.getElementById('falta_aej').value = fd.aej || '';
    if (document.getElementById('falta_subst_masp')) document.getElementById('falta_subst_masp').value = formatMasp(fd.substituidoMasp || '');
    if (document.getElementById('falta_subst_adm')) document.getElementById('falta_subst_adm').value = fd.substituidoAdm || '01';
    if (document.getElementById('falta_subst_gn')) document.getElementById('falta_subst_gn').value = fd.substituidoGN || '';
    handleFaltaTipoChange();

    additionalFaltas = Array.isArray(fd.additionalFaltas) ? fd.additionalFaltas : [];
    renderAdditionalFaltas();
  }

  // Carrega dados de Movimentações
  if (r.movimentacaoData && document.getElementById('mov_tipo')) {
    const md = r.movimentacaoData;
    document.getElementById('mov_tipo').value = md.tipoMovimentacao || '';
    document.getElementById('mov_data_mg').value = md.dataMG || '';
    document.getElementById('mov_com_alteracao_carga').checked = !!md.comAlteracaoCargaHoraria;
    document.getElementById('mov_data_exercicio').value = md.dataExercicio || '';
  }

  // Carrega dados de Afastamentos
  if (r.afastamentoData && document.getElementById('afast_tipo')) {
    const ad = r.afastamentoData;
    document.getElementById('afast_tipo').value = ad.tipoAfastamento || '';
    document.getElementById('afast_data_inicio').value = ad.dataInicio || '';
    if (document.getElementById('afast_data_fim')) document.getElementById('afast_data_fim').value = ad.dataFim || '';
    handleAfastTipoChange();

    if (document.getElementById('afast_dias')) document.getElementById('afast_dias').value = ad.numeroDias || '';
    if (document.getElementById('afast_publicacao')) document.getElementById('afast_publicacao').value = ad.dataPublicacao || '';
    if (document.getElementById('afast_meses')) document.getElementById('afast_meses').value = ad.meses || '';
    if (document.getElementById('afast_ferias_acao')) document.getElementById('afast_ferias_acao').checked = (ad.feriasAcao === 'alteracao');
    if (document.getElementById('afast_dias_uteis')) document.getElementById('afast_dias_uteis').value = ad.numeroDias || '';
    handleDiasUteisChange();
    if (document.getElementById('afast_restante_dias')) document.getElementById('afast_restante_dias').value = ad.restanteDias || '';
    if (document.getElementById('afast_restante_data_inicio')) document.getElementById('afast_restante_data_inicio').value = ad.restanteDataInicio || '';
    if (document.getElementById('afast_orgao')) document.getElementById('afast_orgao').value = ad.orgao || '';
    if (document.getElementById('afast_publicacao_disposicao')) document.getElementById('afast_publicacao_disposicao').value = ad.dataPublicacao || '';

    // Carrega checkboxes de quinquênio
    const quins = Array.isArray(ad.quinquenios) ? ad.quinquenios : (typeof ad.quinquenio === 'string' ? ad.quinquenio.split(/[\s,]+/) : []);
    document.querySelectorAll('input[name="afast_quinquenio_chk"]').forEach(chk => {
      chk.checked = quins.some(q => q && (chk.value === q || chk.value.includes(q.replace(/[^\dº]/g, ''))));
    });

    additionalAfastamentos = Array.isArray(ad.additionalAfastamentos) ? ad.additionalAfastamentos : [];
    renderAdditionalAfastamentos();
  }

  // Carrega dados de Alteração de Carga Horária
  if (r.cargaHorariaData && document.getElementById('ch_tipo_alteracao')) {
    const ch = r.cargaHorariaData;
    document.getElementById('ch_is_substituicao').checked = !!ch.isSubstituicao;
    handleChSubstChange();

    if (document.getElementById('ch_subst_masp')) document.getElementById('ch_subst_masp').value = formatMasp(ch.substituidoMasp || '');
    if (document.getElementById('ch_subst_adm')) document.getElementById('ch_subst_adm').value = ch.substituidoAdm || '01';
    if (document.getElementById('ch_subst_gn')) document.getElementById('ch_subst_gn').value = ch.substituidoGN || '';
    document.getElementById('ch_tipo_alteracao').value = ch.tipoAlteracao || '';
    handleChTipoChange();

    if (document.getElementById('ch_data_alteracao')) document.getElementById('ch_data_alteracao').value = ch.dataAlteracao || '';
    if (document.getElementById('ch_data_inicio_subst')) document.getElementById('ch_data_inicio_subst').value = ch.dataInicioSubst || '';
    if (document.getElementById('ch_data_fim_subst')) document.getElementById('ch_data_fim_subst').value = ch.dataFimSubst || '';
    if (document.getElementById('ch_natureza_dispensa_aej')) document.getElementById('ch_natureza_dispensa_aej').value = ch.naturezaDispensaAEJ || '';
    if (document.getElementById('ch_rb_horas')) document.getElementById('ch_rb_horas').value = ch.rbHoras || '';
    if (document.getElementById('ch_ec_horas')) document.getElementById('ch_ec_horas').value = ch.ecHoras || '';
    handleEcHoursChange();

    if (document.getElementById('ch_tem_data_dif_ec')) document.getElementById('ch_tem_data_dif_ec').checked = !!ch.temDataDiferenteEC;
    handleTemDataDifEc();
    if (document.getElementById('ch_data_dif_ec')) document.getElementById('ch_data_dif_ec').value = ch.dataDiferenteEC || '';

    if (document.getElementById('ch_sem_vinculacao')) document.getElementById('ch_sem_vinculacao').checked = !!ch.semVinculacaoFinanceira;
    if (document.getElementById('ch_is_excedente')) document.getElementById('ch_is_excedente').checked = !!ch.isExcedente;
    handleChExcedenteChange();

    if (document.getElementById('ch_tipo_excedente')) document.getElementById('ch_tipo_excedente').value = ch.tipoExcedente || 'parcial';
    if (document.getElementById('ch_complementando')) document.getElementById('ch_complementando').value = ch.complementandoOutraUnidade || 'Não';
    handleChComplementando();
    if (document.getElementById('ch_unidade_excedente')) document.getElementById('ch_unidade_excedente').value = ch.unidadeExcedente || '';

    if (document.getElementById('ch_aej_horas')) document.getElementById('ch_aej_horas').value = ch.aejHoras || '';
    if (document.getElementById('ch_ec_aej_horas')) document.getElementById('ch_ec_aej_horas').value = ch.ecAejHoras || '';
    handleAejHoursChange();

    if (document.getElementById('ch_tem_data_dif_aej')) document.getElementById('ch_tem_data_dif_aej').checked = !!ch.temDataDiferenteAEJ;
    handleTemDataDifAej();
    if (document.getElementById('ch_data_dif_aej')) document.getElementById('ch_data_dif_aej').value = ch.dataDiferenteAEJ || '';

    const valContribAec = ch.contribuicaoPrevidenciariaAEC || (Number(ch.ecHoras || 0) > 0 ? (ch.contribuicaoPrevidenciaria || '') : '');
    const valContribAej = ch.contribuicaoPrevidenciariaAEJ || ((Number(ch.aejHoras || 0) > 0 || Number(ch.ecAejHoras || 0) > 0) ? (ch.contribuicaoPrevidenciaria || '') : '');

    document.querySelectorAll('input[name="ch_contribuicao_aec"]').forEach(r => { r.checked = false; });
    currentChContribuicaoAec = null;
    if (valContribAec) {
      const radioAec = document.querySelector(`input[name="ch_contribuicao_aec"][value="${valContribAec}"]`);
      if (radioAec) {
        radioAec.checked = true;
        currentChContribuicaoAec = valContribAec;
      }
    }

    document.querySelectorAll('input[name="ch_contribuicao_aej"]').forEach(r => { r.checked = false; });
    currentChContribuicaoAej = null;
    if (valContribAej) {
      const radioAej = document.querySelector(`input[name="ch_contribuicao_aej"][value="${valContribAej}"]`);
      if (radioAej) {
        radioAej.checked = true;
        currentChContribuicaoAej = valContribAej;
      }
    }
  }

  // Carrega linhas da Sub-Tabela de Carga Horária (Apenas para Contratações e Alteração de Carga horária)
  const isCargaGuide = (currentGuideType === 'Contratações' || currentGuideType === 'Alteração de Carga horária' || currentGuideType === 'Movimentações');
  const container = document.getElementById('cargaHorariaRowsContainer');
  if (container) container.innerHTML = '';
  if (isCargaGuide && Array.isArray(r.informacoesTable) && r.informacoesTable.length > 0) {
    isCargaHorariaVisible = true;
    const wrapper = document.getElementById('cargaHorariaTableWrapper');
    if (wrapper) wrapper.classList.remove('hidden');
    const labels = document.querySelectorAll('#btnCargaHorariaLabel, #btnCargaHorariaLabelMov');
    labels.forEach(lbl => { lbl.innerText = 'Ocultar Carga Horária'; });
    r.informacoesTable.forEach(row => addCargaHorariaRow(row));
  } else {
    isCargaHorariaVisible = false;
    const wrapper = document.getElementById('cargaHorariaTableWrapper');
    if (wrapper) wrapper.classList.add('hidden');
    const labels = document.querySelectorAll('#btnCargaHorariaLabel, #btnCargaHorariaLabelMov');
    labels.forEach(lbl => { lbl.innerText = 'Informar Carga Horária'; });
  }

  syncAdmPreview();
  syncCargoInput();
  triggerLivePreview();
  const modal = document.getElementById('modalRecord');
  if (modal) {
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    modal.style.display = 'flex';
    const body = document.getElementById('recordModalBody');
    if (body) body.scrollTop = 0;
  }
}

function closeRecordModal() {
  clearAllFieldErrors();
  const modal = document.getElementById('modalRecord');
  if (modal) {
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    modal.style.display = 'none';
  }
}

// Fechamento intuitivo com tecla ESC
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape' || e.key === 'Esc') {
    closeRecordModal();
  }
});

// -----------------------------------------------------------------------------
// -----------------------------------------------------------------------------
// Sistema de Validação Visual de Campos Obrigatórios
// -----------------------------------------------------------------------------
function clearAllFieldErrors() {
  document.querySelectorAll('#recordForm .field-invalid').forEach(el => {
    el.classList.remove('field-invalid');
    el.style.removeProperty('border-color');
    el.style.removeProperty('background-color');
    el.style.removeProperty('box-shadow');
  });
  document.querySelectorAll('#recordForm .field-error-msg').forEach(el => el.remove());
  const banner = document.getElementById('recordModalValidationBanner');
  if (banner) banner.remove();
}

function markFieldInvalid(fieldOrId, message = 'Campo obrigatório') {
  const el = typeof fieldOrId === 'string' ? document.getElementById(fieldOrId) : fieldOrId;
  if (!el) return null;

  el.classList.add('field-invalid');
  el.style.setProperty('border-color', '#ef4444', 'important');
  el.style.setProperty('background-color', '#fef2f2', 'important');
  el.style.setProperty('box-shadow', '0 0 0 3px rgba(239, 68, 68, 0.35)', 'important');

  // Adiciona a etiqueta de erro abaixo do campo
  let parent = el.parentElement;
  if (parent && !parent.querySelector('.field-error-msg')) {
    const errorSpan = document.createElement('span');
    errorSpan.className = 'field-error-msg text-[10px] font-bold text-red-600 flex items-center gap-1 mt-1 leading-tight animate-pulse';
    errorSpan.innerHTML = `<svg class="w-3 h-3 text-red-600 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg><span>${message}</span>`;
    parent.appendChild(errorSpan);
  }

  // Remove destaque no momento em que o usuário interage
  const clearHandler = () => {
    el.classList.remove('field-invalid');
    el.style.removeProperty('border-color');
    el.style.removeProperty('background-color');
    el.style.removeProperty('box-shadow');
    if (parent) {
      const msg = parent.querySelector('.field-error-msg');
      if (msg) msg.remove();
    }
    el.removeEventListener('input', clearHandler);
    el.removeEventListener('change', clearHandler);
  };
  el.addEventListener('input', clearHandler);
  el.addEventListener('change', clearHandler);

  return el;
}

function handleValidationFailure(invalidFields) {
  if (!invalidFields || invalidFields.length === 0) return;

  const body = document.getElementById('recordModalBody');
  if (body) {
    let banner = document.getElementById('recordModalValidationBanner');
    if (!banner) {
      banner = document.createElement('div');
      banner.id = 'recordModalValidationBanner';
      banner.className = 'p-3 bg-red-50 border-2 border-red-500 rounded-2xl flex items-center gap-3 text-red-900 text-xs font-bold mb-4 shadow-sm';
      banner.innerHTML = `
        <div class="w-8 h-8 rounded-xl bg-red-600 text-white flex items-center justify-center shrink-0 shadow-xs">
          <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
            <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
          </svg>
        </div>
        <div>
          <p class="font-bold text-red-900 text-sm">Atenção: Campos obrigatórios não preenchidos!</p>
          <p class="text-[11px] text-red-700 font-semibold mt-0.5">Por favor, preencha os campos destacados em vermelho abaixo antes de inserir o registro na guia.</p>
        </div>
      `;
      body.insertBefore(banner, body.firstChild);
    }
  }

  // Foca e rola até o primeiro campo inválido
  const firstInvalid = invalidFields[0];
  if (firstInvalid) {
    firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
    try { firstInvalid.focus(); } catch (err) {}
  }

  if (typeof showAppAlert === 'function') {
    showAppAlert('Existem campos obrigatórios não preenchidos. Por favor, verifique os campos destacados em vermelho.', 'Campos Obrigatórios', 'warning');
  } else {
    alert('Existem campos obrigatórios não preenchidos. Por favor, verifique os campos destacados em vermelho.');
  }
}

// -----------------------------------------------------------------------------
// Validação Rigorosa e Salvamento no SQLite
// -----------------------------------------------------------------------------
async function saveRecordForm(e) {
  e.preventDefault();

  clearAllFieldErrors();
  const invalidFields = [];

  function addError(idOrEl, msg) {
    const el = markFieldInvalid(idOrEl, msg);
    if (el && !invalidFields.includes(el)) {
      invalidFields.push(el);
    }
  }

  // 1. Dados básicos obrigatórios em todas as guias
  const masp = document.getElementById('rec_masp').value.trim();
  const adm = document.getElementById('rec_adm').value;
  const nome = document.getElementById('rec_nome').value.trim();
  const exe = document.getElementById('rec_exe').value.trim();
  const afa = document.getElementById('rec_afa').value.trim();
  const obs = (document.getElementById('rec_obs')?.value || currentEditingRecordObs || '').trim();
  const recId = document.getElementById('rec_id').value;

  if (!masp) {
    addError('rec_masp', 'MASP obrigatório');
  }
  if (!adm) {
    addError('rec_adm', 'Selecione a ADM');
  }
  if (!nome) {
    addError('rec_nome', 'Nome completo obrigatório');
  }

  // Cargo: Em contratações pode ser select ou input
  let cargo = '';
  if (currentGuideType === 'Contratações') {
    const cargoSelectWrap = document.getElementById('cargoSelectWrapper');
    const isCargoSelect = cargoSelectWrap && !cargoSelectWrap.classList.contains('hidden');
    cargo = (isCargoSelect ? document.getElementById('rec_cargo_select')?.value : document.getElementById('rec_cargo')?.value || '').trim();
    if (!cargo) {
      if (isCargoSelect) {
        addError('rec_cargo_select', 'Selecione o Cargo');
      } else {
        addError('rec_cargo', 'Informe o Cargo');
      }
    }
  } else {
    cargo = (document.getElementById('rec_cargo')?.value || '').trim();
    if (!cargo) {
      addError('rec_cargo', 'Informe o Cargo');
    }
  }

  if (!exe) {
    addError('rec_exe', 'Cód. EXE obrigatório');
  }

  let infoText = '';
  let contratacaoData = null;
  let faltaData = null;
  let movimentacaoData = null;
  let afastamentoData = null;
  let cargaHorariaData = null;

  // 2. Validação por modelo de guia
  if (currentGuideType === 'Contratações') {
    const tipo = document.getElementById('contratacao_tipo').value;
    if (!tipo) {
      addError('contratacao_tipo', 'Selecione o tipo de contratação');
    }

    const needsTipoVaga = tipo && !tipo.startsWith('Dispensa') && tipo !== 'Exoneração' && tipo !== 'Nomeação' && !tipo.startsWith('Manutenção');
    const tipoVaga = document.getElementById('contratacao_tipo_vaga')?.value;
    if (needsTipoVaga && !tipoVaga) {
      addError('contratacao_tipo_vaga', 'Selecione o tipo de vaga');
    }

    const dataInicio = document.getElementById('contratacao_data_inicio')?.value;
    if (!dataInicio) {
      addError('contratacao_data_inicio', 'Informe a data');
    }

    const dataFimWrapper = document.getElementById('contratacaoDataFimWrapper');
    if (dataFimWrapper && !dataFimWrapper.classList.contains('hidden')) {
      const dataFim = document.getElementById('contratacao_data_fim')?.value;
      if (!dataFim) {
        addError('contratacao_data_fim', 'Informe a data fim');
      }
    }

    // Natureza de acordo com o tipo
    if (tipo) {
      if (tipo.startsWith('Manutenção')) {
        const elManut = document.getElementById('contratacao_natureza_manut');
        if (!elManut?.value || elManut.value === '11-' || elManut.value.length < 5) {
          addError('contratacao_natureza_manut', 'Informe a Natureza');
        }
      } else if (tipo.startsWith('Dispensa')) {
        const dispCol = document.getElementById('contratacaoDispensaNaturezaCol');
        if (dispCol && !dispCol.classList.contains('hidden')) {
          const elDisp = document.getElementById('contratacao_natureza_dispensa');
          if (!elDisp?.value || elDisp.value.length < 3) {
            addError('contratacao_natureza_dispensa', 'Informe a Natureza');
          }
        }
      } else if (tipo !== 'Exoneração' && tipo !== 'Nomeação') {
        const elPadrao = document.getElementById('contratacao_natureza_padrao');
        if (!elPadrao?.value || elPadrao.value === '07-' || elPadrao.value === '74-' || elPadrao.value.length < 5) {
          addError('contratacao_natureza_padrao', 'Informe a Natureza');
        }
      }
    }

    if (tipo === 'Nomeação') {
      const pub = document.getElementById('contratacao_publicacao')?.value;
      if (!pub) {
        addError('contratacao_publicacao', 'Informe a publicação');
      }
      const subTipo = document.getElementById('contratacao_sub_tipo')?.value;
      if (subTipo === 'para o cargo de provimento efetivo') {
        if (!document.getElementById('contratacao_data_posse')?.value) {
          addError('contratacao_data_posse', 'Informe a data de posse');
        }
        if (!document.getElementById('contratacao_data_exercicio')?.value) {
          addError('contratacao_data_exercicio', 'Informe a data de exercício');
        }
      }
    }

    const isSubst = document.getElementById('contratacao_is_substituicao_manut')?.checked || tipoVaga === 'em substituição';
    if (isSubst && !document.getElementById('contratacao_subst_masp')?.value) {
      addError('contratacao_subst_masp', 'Informe o MASP do substituído');
    }

    infoText = generateContratacaoText();
    contratacaoData = {
      tipoContratacao: tipo,
      tipoVaga: tipoVaga || '',
      subTipo: document.getElementById('contratacao_sub_tipo')?.value || '',
      formaDispensa: document.getElementById('contratacao_forma_dispensa')?.value || '',
      isSubstituicao: isSubst,
      substituidoMasp: document.getElementById('contratacao_subst_masp')?.value || '',
      substituidoAdm: document.getElementById('contratacao_subst_adm')?.value || '01',
      substituidoGN: document.getElementById('contratacao_subst_gn')?.value || '',
      substituidoCargo: document.getElementById('contratacao_subst_cargo')?.value || '',
      dataInicio: dataInicio || '',
      dataFim: document.getElementById('contratacao_data_fim')?.value || '',
      cargo: cargo,
      admissao: adm,
      natureza: document.getElementById('contratacao_natureza_padrao')?.value || document.getElementById('contratacao_natureza_manut')?.value || document.getElementById('contratacao_natureza_dispensa')?.value || '',
      publicacao: document.getElementById('contratacao_publicacao')?.value || '',
      dataPosse: document.getElementById('contratacao_data_posse')?.value || '',
      dataExercicio: document.getElementById('contratacao_data_exercicio')?.value || ''
    };
  } else if (currentGuideType === 'Faltas') {
    const tipoFalta = document.getElementById('falta_tipo')?.value;
    if (!tipoFalta) {
      addError('falta_tipo', 'Selecione o tipo de falta');
    }
    const manualEl = document.getElementById('falta_mes_ano_manual');
    const manualActive = manualEl && !manualEl.classList.contains('hidden');
    const mesAno = manualActive ? manualEl.value.trim() : document.getElementById('falta_mes_ano')?.value || '';
    if (!mesAno) {
      addError(manualActive ? 'falta_mes_ano_manual' : 'falta_mes_ano', 'Informe o Mês/Ano');
    }
    if (tipoFalta && tipoFalta.toLowerCase().includes('reposição') && !document.getElementById('falta_reposicao_mes_ano')?.value) {
      addError('falta_reposicao_mes_ano', 'Informe o Mês/Ano de reposição');
    }
    if (tipoFalta && tipoFalta.includes('12') && !document.getElementById('falta_subst_masp')?.value) {
      addError('falta_subst_masp', 'Informe o substituído');
    }

    const regTipo = document.querySelector('input[name="falta_tipo_registro"]:checked')?.value || 'MAG';
    if (regTipo === 'MAG') {
      const rb = parseFloat(document.getElementById('falta_rb')?.value) || 0;
      const aec = parseFloat(document.getElementById('falta_aec')?.value) || 0;
      const aej = parseFloat(document.getElementById('falta_aej')?.value) || 0;
      if (rb <= 0 && aec <= 0 && aej <= 0) {
        addError('falta_rb', 'Informe horas (RB, AEC ou AEJ)');
      }
    } else {
      const dias = parseFloat(document.getElementById('falta_dias')?.value) || 0;
      if (dias <= 0) {
        addError('falta_dias', 'Informe o número de dias');
      }
    }

    for (let i = 0; i < additionalFaltas.length; i++) {
      const af = additionalFaltas[i];
      const num = i + 2;
      if (!af.tipoFalta) {
        addError(`add_falta_tipo_${i}`, `Selecione o tipo (#${num})`);
      }
      if (!af.mesAno) {
        const isMan = !!af.isManualMonth;
        addError(isMan ? `add_falta_mes_ano_manual_${i}` : `add_falta_mes_ano_${i}`, `Informe o Mês/Ano (#${num})`);
      }
      if (af.tipoFalta && af.tipoFalta.toLowerCase().includes('reposição') && !af.reposicaoMesAno) {
        addError(`add_falta_reposicao_mes_ano_${i}`, `Informe a reposição (#${num})`);
      }
      if (af.tipoFalta && af.tipoFalta.includes('12') && !af.substituidoMasp) {
        addError(`add_falta_subst_masp_${i}`, `Informe o substituído (#${num})`);
      }
      if ((af.tipoRegistro || 'MAG') === 'MAG') {
        const rb = parseFloat(af.rb) || 0;
        const aec = parseFloat(af.aec) || 0;
        const aej = parseFloat(af.aej) || 0;
        if (rb <= 0 && aec <= 0 && aej <= 0) {
          addError(`add_falta_rb_${i}`, `Informe horas (#${num})`);
        }
      } else {
        const dias = parseFloat(af.dias) || 0;
        if (dias <= 0) {
          addError(`add_falta_dias_${i}`, `Informe os dias (#${num})`);
        }
      }
    }

    const allFaltaTexts = [generateFaltaText(), ...additionalFaltas.map(f => generateFaltaText(f))].filter(Boolean);
    infoText = allFaltaTexts.join('\n');
    faltaData = {
      tipoFalta: tipoFalta,
      mesAno: mesAno,
      tipoRegistro: regTipo,
      dias: document.getElementById('falta_dias')?.value || '',
      rb: document.getElementById('falta_rb')?.value || '',
      aec: document.getElementById('falta_aec')?.value || '',
      aej: document.getElementById('falta_aej')?.value || '',
      reposicaoMesAno: document.getElementById('falta_reposicao_mes_ano')?.value || '',
      substituidoMasp: document.getElementById('falta_subst_masp')?.value || '',
      substituidoAdm: document.getElementById('falta_subst_adm')?.value || '01',
      substituidoGN: document.getElementById('falta_subst_gn')?.value || '',
      additionalFaltas: additionalFaltas
    };
  } else if (currentGuideType === 'Movimentações') {
    const tipo = document.getElementById('mov_tipo')?.value;
    if (!tipo) {
      addError('mov_tipo', 'Selecione a movimentação');
    }
    const dataMG = document.getElementById('mov_data_mg')?.value;
    if (!dataMG) {
      addError('mov_data_mg', 'Informe a data MG');
    }
    const dataExercicio = document.getElementById('mov_data_exercicio')?.value;
    if (!dataExercicio) {
      addError('mov_data_exercicio', 'Informe a data de exercício');
    }

    infoText = generateMovimentacaoText();
    movimentacaoData = {
      tipoMovimentacao: tipo,
      dataMG: dataMG || '',
      comAlteracaoCargaHoraria: !!document.getElementById('mov_com_alteracao_carga')?.checked,
      cargo: cargo,
      admissao: adm,
      dataExercicio: dataExercicio || ''
    };
  } else if (currentGuideType === 'Afastamentos') {
    const tipo = document.getElementById('afast_tipo')?.value;
    if (!tipo) {
      addError('afast_tipo', 'Selecione o afastamento');
    }
    const dataInicio = document.getElementById('afast_data_inicio')?.value;
    if (!dataInicio) {
      addError('afast_data_inicio', 'Informe a data de início');
    }

    const selectedQuins = Array.from(document.querySelectorAll('input[name="afast_quinquenio_chk"]:checked')).map(el => el.value);

    // Validações por tipo de afastamento
    if (tipo) {
      if (tipo === 'Férias prêmio afastamento') {
        const meses = document.getElementById('afast_meses')?.value;
        const dias = document.getElementById('afast_dias')?.value;
        if (!meses && !dias) {
          addError('afast_meses', 'Informe meses ou dias');
        }
        if (selectedQuins.length === 0) {
          addError(document.getElementById('afastQuinquenioBox'), 'Selecione ao menos um quinquênio');
        }
      } else if (tipo === 'Férias regulamentares') {
        const diasUteis = document.getElementById('afast_dias_uteis')?.value;
        if (!diasUteis) {
          addError('afast_dias_uteis', 'Selecione os dias úteis');
        } else if ((diasUteis === '10' || diasUteis === '15') && !document.getElementById('afast_restante_data_inicio')?.value) {
          addError('afast_restante_data_inicio', 'Informe a data do 2º período');
        }
      } else if (tipo === 'Disposição sem ônus') {
        if (!document.getElementById('afast_orgao')?.value.trim()) {
          addError('afast_orgao', 'Informe o órgão de destino');
        }
      } else if (tipo !== 'Afastamento preliminar à aposentadoria' && tipo !== 'Licença para tratar de interesse particular' && tipo !== 'Perícia médica solicitada pelo servidor ao INSS' && tipo !== 'Retorno INSS' && tipo !== 'Afastamento para frequentar curso de formação') {
        // Padrão de preenchimento: Dias obrigatório
        if (!document.getElementById('afast_dias')?.value) {
          addError('afast_dias', 'Informe o número de dias');
        }
      }
    }

    const allAfastTexts = [generateAfastamentoText(), ...additionalAfastamentos.map(a => generateAfastamentoText(a))].filter(Boolean);
    infoText = allAfastTexts.join('\n');

    afastamentoData = {
      tipoAfastamento: tipo,
      dataInicio: dataInicio,
      dataFim: document.getElementById('afast_data_fim')?.value || '',
      numeroDias: document.getElementById('afast_dias')?.value || document.getElementById('afast_dias_uteis')?.value || '',
      dataPublicacao: document.getElementById('afast_publicacao')?.value || document.getElementById('afast_publicacao_disposicao')?.value || '',
      meses: document.getElementById('afast_meses')?.value || '',
      quinquenio: selectedQuins.join(', '),
      quinquenios: selectedQuins,
      orgao: document.getElementById('afast_orgao')?.value || '',
      restanteDias: document.getElementById('afast_restante_dias')?.value || '',
      restanteDataInicio: document.getElementById('afast_restante_data_inicio')?.value || '',
      feriasAcao: document.getElementById('afast_ferias_acao')?.checked ? 'alteracao' : 'inclusao',
      additionalAfastamentos: additionalAfastamentos
    };
  } else if (currentGuideType === 'Alteração de Carga horária') {
    const tipo = document.getElementById('ch_tipo_alteracao')?.value;
    if (!tipo) {
      addError('ch_tipo_alteracao', 'Selecione a alteração');
    }

    const isSubst = !!document.getElementById('ch_is_substituicao')?.checked;
    if (isSubst) {
      if (!document.getElementById('ch_subst_masp')?.value) {
        addError('ch_subst_masp', 'Informe o substituído');
      }
      if (!document.getElementById('ch_data_inicio_subst')?.value) {
        addError('ch_data_inicio_subst', 'Informe o início');
      }
      if (!document.getElementById('ch_data_fim_subst')?.value) {
        addError('ch_data_fim_subst', 'Informe o término');
      }
    } else {
      if (!document.getElementById('ch_data_alteracao')?.value) {
        addError('ch_data_alteracao', 'Informe a data');
      }
    }

    const rb = parseFloat(document.getElementById('ch_rb_horas')?.value) || 0;
    const ec = parseFloat(document.getElementById('ch_ec_horas')?.value) || 0;
    const aej = parseFloat(document.getElementById('ch_aej_horas')?.value) || 0;
    const ecAej = parseFloat(document.getElementById('ch_ec_aej_horas')?.value) || 0;
    const hasTable = getCargaHorariaTableData().length > 0;
    if (rb <= 0 && ec <= 0 && aej <= 0 && ecAej <= 0 && !hasTable) {
      addError('ch_rb_horas', 'Informe a carga horária');
    }

    infoText = generateCargaHorariaText();
    cargaHorariaData = {
      isSubstituicao: isSubst,
      substituidoMasp: document.getElementById('ch_subst_masp')?.value || '',
      substituidoAdm: document.getElementById('ch_subst_adm')?.value || '01',
      substituidoGN: document.getElementById('ch_subst_gn')?.value || '',
      tipoAlteracao: tipo,
      dataAlteracao: document.getElementById('ch_data_alteracao')?.value || '',
      dataInicioSubst: document.getElementById('ch_data_inicio_subst')?.value || '',
      dataFimSubst: document.getElementById('ch_data_fim_subst')?.value || '',
      naturezaDispensaAEJ: document.getElementById('ch_natureza_dispensa_aej')?.value || '',
      rbHoras: document.getElementById('ch_rb_horas')?.value || '',
      ecHoras: document.getElementById('ch_ec_horas')?.value || '',
      temDataDiferenteEC: !!document.getElementById('ch_tem_data_dif_ec')?.checked,
      dataDiferenteEC: document.getElementById('ch_data_dif_ec')?.value || '',
      semVinculacaoFinanceira: !!document.getElementById('ch_sem_vinculacao')?.checked,
      isExcedente: !!document.getElementById('ch_is_excedente')?.checked,
      tipoExcedente: document.getElementById('ch_tipo_excedente')?.value || '',
      complementandoOutraUnidade: document.getElementById('ch_complementando')?.value || '',
      unidadeExcedente: document.getElementById('ch_unidade_excedente')?.value || '',
      aejHoras: document.getElementById('ch_aej_horas')?.value || '',
      ecAejHoras: document.getElementById('ch_ec_aej_horas')?.value || '',
      temDataDiferenteAEJ: !!document.getElementById('ch_tem_data_dif_aej')?.checked,
      dataDiferenteAEJ: document.getElementById('ch_data_dif_aej')?.value || '',
      contribuicaoPrevidenciariaAEC: document.querySelector('input[name="ch_contribuicao_aec"]:checked')?.value || '',
      contribuicaoPrevidenciariaAEJ: document.querySelector('input[name="ch_contribuicao_aej"]:checked')?.value || ''
    };
  } else {
    infoText = document.getElementById('rec_info_text')?.value || '';
    if (!infoText.trim()) {
      addError('rec_info_text', 'Texto descritivo obrigatório');
    }
  }

  // 3. SE HOUVER CAMPOS INVÁLIDOS, INTERROMPE O SALVAMENTO E DESTACA NA TELA
  if (invalidFields.length > 0) {
    handleValidationFailure(invalidFields);
    return;
  }

  const isCargaGuide = (currentGuideType === 'Contratações' || currentGuideType === 'Alteração de Carga horária' || currentGuideType === 'Movimentações');
  const infoTable = isCargaGuide ? getCargaHorariaTableData() : [];

  const recordPayload = {
    id: recId || undefined,
    masp: normalizeMasp(masp),
    adm: adm,
    nome: nome.toUpperCase(),
    cargo: cargo.toUpperCase(),
    codSitExe: exe,
    codSitAfa: afa,
    informacoesText: infoText,
    informacoesTable: infoTable,
    contratacaoData: contratacaoData,
    faltaData: faltaData,
    movimentacaoData: movimentacaoData,
    afastamentoData: afastamentoData,
    cargaHorariaData: cargaHorariaData,
    obs: obs
  };

  const btn = document.getElementById('btnSubmitRecord');
  const originalText = btn.innerText;
  btn.innerText = 'Salvando no Banco...';
  btn.disabled = true;

  try {
    const res = await fetch(`api/guides/${guideId}/records`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        record: recordPayload,
        guideData: <?= json_encode($guide) ?>
      })
    });
    const data = await res.json();
    if (data.ok || data.record) {
      window.location.reload();
    } else {
      alert(data.error || 'Erro ao gravar registro.');
      btn.innerText = originalText;
      btn.disabled = false;
    }
  } catch (err) {
    console.error(err);
    alert('Erro de conexão ao salvar registro.');
    btn.innerText = originalText;
    btn.disabled = false;
  }
}

// -----------------------------------------------------------------------------
// Manipulação de Uploads QI / Escala de Férias
// -----------------------------------------------------------------------------
async function handleQiUpload(e) {
  const file = e.target.files?.[0];
  if (!file) return;

  const statusBox = document.getElementById('qiStatusBox');
  const nameSpan = document.getElementById('qiFileName');
  const label = document.getElementById('qiBtnLabel');
  const errorBox = document.getElementById('qiErrorBox');
  const warningsBox = document.getElementById('qiWarningsBox');
  const summaryGrid = document.getElementById('qiSummaryGrid');

  if (label) label.innerText = 'Lendo QI...';
  if (statusBox) statusBox.classList.add('hidden');
  if (errorBox) {
    errorBox.classList.add('hidden');
    errorBox.innerText = '';
  }
  if (warningsBox) {
    warningsBox.classList.add('hidden');
    warningsBox.innerHTML = '';
  }
  if (summaryGrid) {
    summaryGrid.classList.add('hidden');
    summaryGrid.innerHTML = '';
  }

  try {
    const mod = await import('./assets/js/qiParser.js?v=' + Date.now());
    const parseFn = mod.parseQiPdf || window.parseQiPdf;

    if (!parseFn) {
      throw new Error('Módulo leitor de QI não disponível.');
    }

    const qi = await parseFn(file);
    if (!qi) {
      throw new Error('Falha ao processar arquivo.');
    }

    // Sucesso na leitura
    if (label) label.innerText = 'Selecionar QI';
    if (statusBox) statusBox.classList.remove('hidden');
    if (nameSpan) nameSpan.innerText = file.name;

    // Aplica os dados nos campos do modal
    applyQiData(qi);

    // Trata observações e avisos de conferência
    const warnings = [...(qi.observacoes || [])];
    const normalizeSchoolName = (val) => (val || '')
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .replace(/\s+/g, ' ')
      .trim()
      .toUpperCase();

    if (
      qi.descricaoUnidade &&
      currentGuideSchoolName &&
      normalizeSchoolName(qi.descricaoUnidade) !== normalizeSchoolName(currentGuideSchoolName)
    ) {
      warnings.push(`A unidade administrativa do QI (${qi.descricaoUnidade}) é diferente da escola selecionada (${currentGuideSchoolName}).`);
    }

    if (warnings.length > 0 && warningsBox) {
      warningsBox.classList.remove('hidden');
      warningsBox.innerHTML = warnings.map(w => `
        <p class="flex items-start gap-2 text-[11px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
          <svg class="shrink-0 mt-0.5 w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
          <span>${w}</span>
        </p>
      `).join('');
    }

    // Renderiza o grid de resumo com as informações do QI
    if (summaryGrid) {
      summaryGrid.classList.remove('hidden');
      renderQiSummaryGrid(qi, summaryGrid);
    }

  } catch (err) {
    console.error('Erro ao ler o QI:', err);
    if (label) label.innerText = 'Selecionar QI';
    if (errorBox) {
      errorBox.classList.remove('hidden');
      errorBox.innerText = 'Não foi possível ler o QI. ' + (err.message ? `(${err.message}) ` : '') + 'Verifique se o arquivo é um Quadro Informativo (QI) em PDF válido.';
    }
  } finally {
    e.target.value = '';
  }
}

function renderQiSummaryGrid(qi, container) {
  const periodText = qi.dataInicio 
    ? (qi.dataInicio.split('-').reverse().join('/') + ' a ' + (qi.dataFim ? qi.dataFim.split('-').reverse().join('/') : '—'))
    : '—';

  const cargaRows = (qi.cargas && qi.cargas.length ? qi.cargas : [{
    tipo: qi.cargaTipo,
    nivel: qi.cargaNivel,
    modalidade: qi.cargaModalidade,
    materia: qi.cargaMateria,
    aulas: qi.cargaAulas,
    turno: qi.cargaTurno
  }]).filter(r => Object.values(r).some(Boolean));

  const cargaHtml = cargaRows.map(row => {
    const parts = [
      row.tipo && `Tipo ${row.tipo}`,
      row.nivel && `Nível ${row.nivel}`,
      row.modalidade && `Modalidade ${row.modalidade}`,
      row.materia && `Matéria ${row.materia}`,
      row.aulas && `${row.aulas} aulas`,
      row.turno && `Turno ${row.turno}`
    ].filter(Boolean);
    return `<p class="text-[11px] font-bold text-blue-950 truncate">${parts.join(' • ') || '—'}</p>`;
  }).join('');

  let substituidoHtml = '';
  if (qi.temSubstituido && qi.substituidos && qi.substituidos.length > 0) {
    const subRowsHtml = qi.substituidos.map(sub => {
      const parts = [
        sub.nome || 'Nome não localizado',
        sub.masp && `MASP ${formatMasp(sub.masp)}`,
        sub.admissao && `Admissão ${sub.admissao}`,
        sub.cargo && `Cargo ${sub.cargo}`,
        sub.naturezaGrupo && `Natureza ${sub.naturezaGrupo}${sub.naturezaCodigo ? `-${sub.naturezaCodigo}` : ''}`
      ].filter(Boolean);
      return `<p class="text-[11px] font-bold text-indigo-950 truncate">${parts.join(' • ')}</p>`;
    }).join('');

    substituidoHtml = `
      <div class="rounded-lg bg-indigo-50/70 border border-indigo-100 px-2.5 py-2 col-span-2 sm:col-span-4">
        <p class="text-[9px] font-bold uppercase tracking-wider text-indigo-500">
          Dados do Substituído (campo 19)${qi.substituidos.length > 1 ? ` — ${qi.substituidos.length} linhas` : ''}
        </p>
        <div class="space-y-0.5 mt-0.5">
          ${subRowsHtml}
        </div>
      </div>
    `;
  }

  container.innerHTML = `
    <div class="rounded-lg bg-white/80 border border-blue-100 px-2.5 py-2">
      <p class="text-[9px] font-bold uppercase tracking-wider text-blue-500">Motivo</p>
      <p class="text-[11px] font-bold text-blue-950 truncate" title="${qi.motivo || 'Não identificado'}">
        ${qi.motivo || 'Não identificado'}
      </p>
    </div>
    <div class="rounded-lg bg-white/80 border border-blue-100 px-2.5 py-2">
      <p class="text-[9px] font-bold uppercase tracking-wider text-blue-500">Situação</p>
      <p class="text-[11px] font-bold text-blue-950 truncate" title="${qi.situacao || 'Não identificada'}">
        ${qi.situacao || 'Não identificada'}
      </p>
    </div>
    <div class="rounded-lg bg-white/80 border border-blue-100 px-2.5 py-2">
      <p class="text-[9px] font-bold uppercase tracking-wider text-blue-500">Cargo</p>
      <p class="text-[11px] font-bold text-blue-950 truncate" title="${qi.cargo || '—'}">
        ${qi.cargo || '—'}
      </p>
    </div>
    <div class="rounded-lg bg-white/80 border border-blue-100 px-2.5 py-2">
      <p class="text-[9px] font-bold uppercase tracking-wider text-blue-500">Admissão</p>
      <p class="text-[11px] font-bold text-blue-950">${qi.admissao || '—'}</p>
    </div>
    <div class="rounded-lg bg-white/80 border border-blue-100 px-2.5 py-2 col-span-2">
      <p class="text-[9px] font-bold uppercase tracking-wider text-blue-500">Servidor</p>
      <p class="text-[11px] font-bold text-blue-950 truncate" title="${qi.nome || '—'}">
        ${qi.nome || '—'}
      </p>
    </div>
    <div class="rounded-lg bg-white/80 border border-blue-100 px-2.5 py-2">
      <p class="text-[9px] font-bold uppercase tracking-wider text-blue-500">MASP</p>
      <p class="text-[11px] font-bold text-blue-950">${formatMasp(qi.masp || '') || '—'}</p>
    </div>
    <div class="rounded-lg bg-white/80 border border-blue-100 px-2.5 py-2">
      <p class="text-[9px] font-bold uppercase tracking-wider text-blue-500">Período</p>
      <p class="text-[11px] font-bold text-blue-950 truncate">${periodText}</p>
    </div>
    <div class="rounded-lg bg-white/80 border border-blue-100 px-2.5 py-2 col-span-2 sm:col-span-4">
      <p class="text-[9px] font-bold uppercase tracking-wider text-blue-500">
        Carga horária do QI${cargaRows.length > 1 ? ` (${cargaRows.length} linhas)` : ''}
      </p>
      <div class="space-y-0.5 mt-0.5">
        ${cargaHtml || '<p class="text-[11px] font-bold text-blue-950 truncate">—</p>'}
      </div>
    </div>
    ${substituidoHtml}
  `;
}

function applyQiData(qi) {
  const cargo = qi.cargo || qi.cargoSimbolo || '';
  const admissao = qi.admissao || '01';

  const firstSubstituido = qi.substituidos?.[0];
  const substituidoDigitos = normalizeMasp(firstSubstituido?.masp || qi.substituidoMasp || '');
  const hasSubstituto = Boolean(
    qi.temSubstituido ||
    (substituidoDigitos && substituidoDigitos !== normalizeMasp(qi.masp || ''))
  );

  const substituidoGrupo = firstSubstituido?.naturezaGrupo || qi.substituidoGrupo || '';
  const substituidoCodigoNatureza = firstSubstituido?.naturezaCodigo || '';
  const substituidoGN =
    substituidoGrupo.includes('-') || !substituidoCodigoNatureza
      ? substituidoGrupo
      : `${substituidoGrupo}-${substituidoCodigoNatureza}`;

  // Força detecção de prorrogação se a natureza for 07-501 ou um dos 16 códigos administrativos
  const PRORROGACAO_ADMIN_CODIGOS = [
    '425', '426', '427', '428', '429', '432', '437', '438',
    '439', '440', '441', '442', '522', '524', '527', '529'
  ];
  const fullNatStr = String(qi.natureza || '').trim();
  const codNatStr = String(qi.codigoNatureza || '').trim().replace(/^0+/, '');
  const grpNatStr = String(qi.grupoNatureza || '').trim().replace(/^0+/, '');

  const isProrrogMag =
    (grpNatStr === '7' && codNatStr === '501') ||
    fullNatStr === '07-501' || fullNatStr === '7-501' ||
    codNatStr === '501' || fullNatStr.includes('501');

  const isProrrogAdm =
    (grpNatStr === '74' || fullNatStr.startsWith('74-') || fullNatStr.startsWith('74 -')) &&
    (PRORROGACAO_ADMIN_CODIGOS.includes(codNatStr) || PRORROGACAO_ADMIN_CODIGOS.some(c => fullNatStr.includes(c)));

  if (isProrrogMag) {
    qi.tipoContratacao = 'Prorrogação de contrato magistério';
    qi.tipoVaga = 'em substituição';
    if (!qi.natureza) qi.natureza = '07-501';
  } else if (isProrrogAdm) {
    qi.tipoContratacao = 'Prorrogação de contrato administrativo';
    qi.tipoVaga = hasSubstituto ? 'em substituição' : 'em cargo vago';
    if (!qi.natureza) qi.natureza = `74-${codNatStr}`;
  }

  const cargaRows = (qi.cargas && qi.cargas.length
    ? qi.cargas
    : [{
        tipo: qi.cargaTipo || '',
        nivel: qi.cargaNivel || '',
        modalidade: qi.cargaModalidade || '',
        materia: qi.cargaMateria || '',
        aulas: qi.cargaAulas || '',
        turno: qi.cargaTurno || ''
      }]
  ).filter(row => Object.values(row).some(Boolean));

  // 1. Dados Pessoais / Identificação
  const maspInput = document.getElementById('rec_masp');
  if (maspInput) {
    maspInput.value = formatMasp(qi.masp || '');
    syncMaspPreview();
  }

  const admInput = document.getElementById('rec_adm');
  if (admInput) {
    admInput.value = admissao;
    syncAdmPreview();
  }

  const nomeInput = document.getElementById('rec_nome');
  if (nomeInput) {
    nomeInput.value = qi.nome || '';
    syncNomePreview();
  }

  // 2. Tipo de Contratação
  const tipoSelect = document.getElementById('contratacao_tipo');
  if (tipoSelect && qi.tipoContratacao) {
    let matched = false;
    for (let i = 0; i < tipoSelect.options.length; i++) {
      if (tipoSelect.options[i].value.toLowerCase() === qi.tipoContratacao.toLowerCase()) {
        tipoSelect.selectedIndex = i;
        matched = true;
        break;
      }
    }
    if (!matched) {
      tipoSelect.value = qi.tipoContratacao;
    }
  }
  handleContratacaoTipoChange();

  // 3. Cargo (após atualizar as opções do cargo baseado no tipo)
  const cargoInput = document.getElementById('rec_cargo');
  if (cargoInput) {
    cargoInput.value = cargo;
  }
  const cargoSelect = document.getElementById('rec_cargo_select');
  if (cargoSelect) {
    let found = false;
    for (let i = 0; i < cargoSelect.options.length; i++) {
      if (cargoSelect.options[i].value === cargo) {
        cargoSelect.selectedIndex = i;
        found = true;
        break;
      }
    }
    if (!found && cargo) {
      const opt = document.createElement('option');
      opt.value = cargo;
      opt.text = cargo;
      cargoSelect.appendChild(opt);
      cargoSelect.value = cargo;
    }
  }
  syncCargoInput();

  // 4. Códigos de Exercício e Afastamento
  const sitExe = document.getElementById('rec_exe') || document.getElementById('rec_cod_sit_exe');
  if (sitExe) {
    sitExe.value = qi.situacaoExercicio || '';
  }
  const sitAfa = document.getElementById('rec_afa') || document.getElementById('rec_cod_sit_afa');
  if (sitAfa) {
    sitAfa.value = '';
  }

  // 5. Tipo de Vaga e Subtipo
  const tipoVagaSelect = document.getElementById('contratacao_tipo_vaga');
  if (tipoVagaSelect) {
    if (qi.tipoVaga) {
      tipoVagaSelect.value = qi.tipoVaga;
    } else if (hasSubstituto) {
      tipoVagaSelect.value = 'em substituição';
    } else {
      tipoVagaSelect.value = 'em cargo vago';
    }
  }
  handleTipoVagaChange();

  const subTipoSelect = document.getElementById('contratacao_sub_tipo');
  if (subTipoSelect && qi.subTipo) {
    subTipoSelect.value = qi.subTipo;
    handleSubTipoChange();
  }

  const formaDispSelect = document.getElementById('contratacao_forma_dispensa');
  if (formaDispSelect) {
    formaDispSelect.value = qi.formaDispensa || '';
  }

  // 6. Dados do Substituído
  const substCheck = document.getElementById('contratacao_is_substituicao_manut');
  if (substCheck) {
    substCheck.checked = hasSubstituto;
  }
  if (document.getElementById('contratacao_subst_masp')) {
    document.getElementById('contratacao_subst_masp').value = substituidoDigitos ? formatMasp(substituidoDigitos) : '';
  }
  if (document.getElementById('contratacao_subst_adm')) {
    document.getElementById('contratacao_subst_adm').value = firstSubstituido?.admissao || qi.substituidoAdmissao || '01';
  }
  if (document.getElementById('contratacao_subst_gn')) {
    document.getElementById('contratacao_subst_gn').value = substituidoGN;
  }
  if (document.getElementById('contratacao_subst_cargo')) {
    document.getElementById('contratacao_subst_cargo').value = firstSubstituido?.cargo || qi.substituidoCargo || '';
  }
  toggleContratacaoSubstituido();

  // 7. Período
  if (document.getElementById('contratacao_data_inicio')) {
    document.getElementById('contratacao_data_inicio').value = qi.dataInicio || '';
  }
  if (document.getElementById('contratacao_data_fim')) {
    document.getElementById('contratacao_data_fim').value = qi.dataFim || '';
  }

  // 8. Natureza
  const natValue = qi.natureza || (qi.grupoNatureza && qi.codigoNatureza ? `${qi.grupoNatureza}-${qi.codigoNatureza}` : '');
  if (natValue) {
    if (document.getElementById('contratacao_natureza_padrao')) {
      document.getElementById('contratacao_natureza_padrao').value = natValue;
    }
    if (document.getElementById('contratacao_natureza_dispensa')) {
      document.getElementById('contratacao_natureza_dispensa').value = natValue;
    }
    if (document.getElementById('contratacao_natureza_manut')) {
      document.getElementById('contratacao_natureza_manut').value = natValue;
    }
  }

  // 9. Carga Horária (Sub-tabela de Informações)
  const container = document.getElementById('cargaHorariaRowsContainer');
  if (container) {
    container.innerHTML = '';
    if (cargaRows.length > 0) {
      isCargaHorariaVisible = true;
      const wrapper = document.getElementById('cargaHorariaTableWrapper');
      if (wrapper) wrapper.classList.remove('hidden');
      const labels = document.querySelectorAll('#btnCargaHorariaLabel');
      labels.forEach(lbl => { lbl.innerText = 'Ocultar Carga Horária'; });
      cargaRows.forEach(row => addCargaHorariaRow(row));
    } else {
      isCargaHorariaVisible = false;
      const wrapper = document.getElementById('cargaHorariaTableWrapper');
      if (wrapper) wrapper.classList.add('hidden');
      const labels = document.querySelectorAll('#btnCargaHorariaLabel');
      labels.forEach(lbl => { lbl.innerText = '+ Adicionar Carga Horária'; });
    }
  }

  // 10. Atualiza visualização prévia da ocorrência
  triggerLivePreview();
}

function handleEscalaUpload(e) {
  const file = e.target.files?.[0];
  if (!file) return;
  const statusBox = document.getElementById('escalaStatusBox');
  const nameSpan = document.getElementById('escalaFileName');
  const label = document.getElementById('escalaBtnLabel');

  if (label) label.innerText = 'Lendo Escala...';
  if (statusBox) statusBox.classList.remove('hidden');
  if (nameSpan) nameSpan.innerText = file.name + ' (Processando leitura...)';

  const reader = new FileReader();
  reader.onload = function() {
    if (label) label.innerText = 'Escala Selecionada';
    if (nameSpan) nameSpan.innerText = file.name + ' (Escala lida com sucesso)';
    alert('Escala de Férias "' + file.name + '" carregada com sucesso.');
  };
  reader.onerror = function() {
    alert('Não foi possível processar o arquivo da escala.');
    if (label) label.innerText = 'Selecionar Escala (PDF)';
  };
  reader.readAsArrayBuffer(file);
}
</script>
