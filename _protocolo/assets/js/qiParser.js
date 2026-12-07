/**
 * SISAP - Leitor e Parser de Quadro Informativo (QI) em PDF
 * Compatível com navegador e Node.js
 */

const clean = (value) => (value || '').replace(/\s+/g, ' ').trim();
const lineText = (line) => line.items.map((item) => item.str).join(' ');
const onlyDigits = (value) => (value || '').replace(/\D/g, '');

function toIsoDate(value) {
  const match = clean(value).match(/(\d{1,2})\/(\d{1,2})\/(\d{4})/);
  if (!match) return '';
  const [, day, month, year] = match;
  return `${year}-${month.padStart(2, '0')}-${day.padStart(2, '0')}`;
}

function romanToNumber(value) {
  const roman = clean(value).toUpperCase();
  const map = {
    I: '1',
    II: '2',
    III: '3',
    IV: '4',
    V: '5',
    VI: '6',
    VII: '7',
    VIII: '8',
    IX: '9',
    X: '10',
  };
  return map[roman] || onlyDigits(roman);
}

function buildLines(items) {
  const sorted = [...items].sort((a, b) => b.y - a.y || a.x - b.x);
  const lines = [];

  for (const item of sorted) {
    const line = lines.find((candidate) => Math.abs(candidate.y - item.y) <= 3);
    if (line) {
      line.items.push(item);
    } else {
      lines.push({ y: item.y, items: [item] });
    }
  }

  for (const line of lines) {
    line.items.sort((a, b) => a.x - b.x);
  }

  return lines.sort((a, b) => b.y - a.y);
}

function findLine(lines, required) {
  return lines.find((line) => {
    const text = lineText(line);
    return required.every((part) => text.includes(part));
  });
}

function nextLine(lines, line, predicate) {
  const index = lines.indexOf(line);
  if (index < 0) return undefined;
  for (let i = index + 1; i < lines.length; i += 1) {
    const candidate = lines[i];
    if (!candidate.items.length) continue;
    if (predicate && !predicate(candidate)) continue;
    return candidate;
  }
  return undefined;
}

function assignByNearest(values, headers) {
  const result = new Map();
  if (!headers.length) return result;

  for (const value of values) {
    let best = headers[0];
    let bestDistance = Number.POSITIVE_INFINITY;
    for (const header of headers) {
      const distance = Math.abs(header.x - value.x);
      if (distance < bestDistance) {
        bestDistance = distance;
        best = header;
      }
    }
    const key = clean(best.str);
    const current = result.get(key);
    result.set(key, current ? `${current} ${value.str}` : value.str);
  }

  return result;
}

function groupRowsByY(items, tolerance = 4) {
  const sorted = [...items].sort((a, b) => b.y - a.y || a.x - b.x);
  const rows = [];

  for (const item of sorted) {
    const row = rows.find((candidate) => Math.abs(candidate[0].y - item.y) <= tolerance);
    if (row) row.push(item);
    else rows.push([item]);
  }

  for (const row of rows) row.sort((a, b) => a.x - b.x);
  return rows;
}

function mapTableRows(items, columns) {
  if (!columns.length) return [];

  return groupRowsByY(items)
    .map((row) => {
      const result = {};

      for (const item of row) {
        const value = clean(item.str);
        if (!value) continue;

        const center = item.x + (item.width || 0) / 2;
        let column = columns.find((candidate) => center >= candidate.start && center < candidate.end);

        if (!column) {
          column = [...columns].sort(
            (a, b) =>
              Math.abs((a.start + a.end) / 2 - center) - Math.abs((b.start + b.end) / 2 - center)
          )[0];
        }

        const current = result[column.key];
        result[column.key] = current ? `${current} ${value}` : value;
      }

      return result;
    })
    .filter((row) => Object.values(row).some((value) => value));
}

const CARGA_HORARIA_COLUMNS = [
  { start: 420.6, end: 486.4, key: 'tipo' },
  { start: 486.4, end: 552.3, key: 'nivel' },
  { start: 552.3, end: 618.2, key: 'modalidade' },
  { start: 618.2, end: 700.5, key: 'materia' },
  { start: 700.5, end: 766.4, key: 'aulas' },
  { start: 766.4, end: 900, key: 'turno' },
];

const SUBSTITUIDO_COLUMNS = [
  { start: 0, end: 157.1, key: 'codigoGrupo' },
  { start: 157.1, end: 288.8, key: 'codigoNatureza' },
  { start: 288.8, end: 354.7, key: 'unidade' },
  { start: 354.7, end: 420.6, key: 'masp' },
  { start: 420.6, end: 659.4, key: 'nome' },
  { start: 659.4, end: 700.5, key: 'admissao' },
  { start: 700.5, end: 741.7, key: 'naturezaGrupo' },
  { start: 741.7, end: 782.9, key: 'naturezaCodigo' },
  { start: 782.9, end: 900, key: 'cargo' },
];

const SUBSTITUIDO_HEADER_LABELS = new Set([
  'Código Grupo',
  'Código Natureza',
  'Unidade',
  'Administrativa',
  'Unidade Administrativa',
  'MASP / DV',
  'Nome',
  'Nº',
  'Admissão',
  'Natureza',
  'Grupo',
  'Código',
  'Cargo',
]);

function countOpaquePixels(image) {
  const data = image?.data;
  const width = Number(image?.width || 0);
  const height = Number(image?.height || 0);
  if (!data || !width || !height) return 0;

  const total = width * height;
  const channels = Math.max(1, Math.round(data.length / total));
  let count = 0;

  for (let index = 0; index < total; index += 1) {
    const offset = index * channels;
    if (channels >= 4) {
      if (data[offset + 3] > 32) count += 1;
    } else if (data[offset] < 128) {
      count += 1;
    }
  }

  return count;
}

function extractCheckboxImages(opList, pdfjs, page) {
  const images = [];
  let lastTransform = null;

  for (let index = 0; index < opList.fnArray.length; index += 1) {
    const fn = opList.fnArray[index];

    if (fn === pdfjs.OPS.transform) {
      const transform = opList.argsArray[index];
      if (Array.isArray(transform) && transform.length >= 6) lastTransform = transform;
      continue;
    }

    if (fn !== pdfjs.OPS.paintImageXObject) continue;

    const args = opList.argsArray[index];
    const name = String(args?.[0] || '');
    const width = Number(args?.[1] || 0);
    const height = Number(args?.[2] || 0);

    // As caixas de seleção do QI são imagens de 25 x 25 px.
    if (!lastTransform || width !== 25 || height !== 25) continue;

    let checked = null;
    try {
      const image = page.objs.get(name);
      const opaque = countOpaquePixels(image);
      if (opaque > 0) {
        // A caixa marcada possui o traço interno; a vazia tem apenas o contorno.
        checked = opaque > 55;
      }
    } catch {
      checked = null;
    }

    images.push({
      name,
      x: lastTransform[4],
      y: lastTransform[5],
      checked,
    });
  }

  return images;
}

function checkedImageName(images) {
  if (!images.length) return null;

  const counts = new Map();
  const verdicts = new Map();
  for (const image of images) {
    counts.set(image.name, (counts.get(image.name) || 0) + 1);
    if (image.checked === true) verdicts.set(image.name, (verdicts.get(image.name) || 0) + 1);
    else if (image.checked === false) verdicts.set(image.name, (verdicts.get(image.name) || 0) - 1);
  }

  if (counts.size === 2) {
    const entries = Array.from(counts.entries());
    const states = entries.map(([name]) => {
      const balance = verdicts.get(name) || 0;
      return { name, state: balance > 0 ? 'checked' : balance < 0 ? 'unchecked' : 'unknown' };
    });
    const checked = states.filter((state) => state.state === 'checked');
    const unchecked = states.filter((state) => state.state === 'unchecked');
    if (checked.length === 1 && unchecked.length === 1) return checked[0].name;

    const sorted = [...entries].sort((a, b) => a[1] - b[1]);
    if (sorted[0][1] !== sorted[1][1]) return sorted[0][0];
  }

  const byOpacity = images.filter((image) => image.checked === true);
  if (byOpacity.length && byOpacity.length < images.length) {
    const names = new Map();
    for (const image of byOpacity) names.set(image.name, (names.get(image.name) || 0) + 1);
    return Array.from(names.entries()).sort((a, b) => b[1] - a[1])[0][0];
  }

  return null;
}

function isCheckedOption(option, images, checkedName) {
  const candidates = images
    .map((image) => ({
      image,
      distance: Math.min(
        Math.abs(image.x - (option.x + option.width)),
        Math.abs(image.x - option.x)
      ),
    }))
    .filter(({ image, distance }) => distance < 12 && Math.abs(image.y - option.y) < 18)
    .sort((a, b) => a.distance - b.distance);

  const image = candidates[0]?.image;
  if (!image) return null;
  if (checkedName) return image.name === checkedName;
  return image.checked;
}

function optionCode(label) {
  const match = clean(label).match(/^(\d+)/);
  return match ? match[1] : '';
}

function cargoFamily(qi) {
  const symbol = (qi.cargoSimbolo || qi.cargo || '').toUpperCase();
  if (/^(PEB|EEB|ANEI)/.test(symbol)) return 'magisterio';
  if (/^(ATB|ASB|AEB|ANE)/.test(symbol)) return 'administrativo';
  return '';
}

function composeCargo(qi) {
  const symbol = (qi.cargoSimbolo || '').toUpperCase();
  const level = (qi.cargoNivel || '').toUpperCase();
  const grade = (qi.cargoGrau || '').toUpperCase();

  if (!symbol) return (qi.cargoCodigo || '').toUpperCase();

  let levelSuffix = level;
  if (level.startsWith(symbol)) levelSuffix = level.slice(symbol.length);
  if (!levelSuffix && level) levelSuffix = level;
  if (/^[IVXLCDM]+$/.test(levelSuffix)) levelSuffix = romanToNumber(levelSuffix);

  if (cargoFamily(qi) === 'administrativo') levelSuffix = '';

  return `${symbol}${levelSuffix}${grade}`;
}

const PRORROGACAO_ADMIN_CODIGOS = [
  '425', '426', '427', '428', '429', '432', '437', '438',
  '439', '440', '441', '442', '522', '524', '527', '529'
];

function mapContratacao(qi) {
  const motivo = Number(qi.motivoCodigo);
  const situacao = Number(qi.situacaoCodigo);
  const family = cargoFamily(qi);
  const isAdministrativo = family === 'administrativo';
  const isMagisterio = family === 'magisterio' || !isAdministrativo;

  // Analisa primeira natureza do campo 16 (Grupo Natureza)
  const rawGrupo = String(qi.grupoNatureza || '').trim();
  let cleanGrupo = rawGrupo.replace(/^0+/, ''); // '07' -> '7', '7' -> '7', '11' -> '11', '74' -> '74'
  let paddedGrupo = rawGrupo ? (/^\d$/.test(rawGrupo) ? `0${rawGrupo}` : rawGrupo) : '';
  let cleanCodigo = String(qi.codigoNatureza || '').trim();
  let normCodigo = cleanCodigo.replace(/^0+/, '');
  let fullNat = (paddedGrupo && cleanCodigo) ? `${paddedGrupo}-${cleanCodigo}` : String(qi.natureza || '').trim();

  // Se grupo ou código não foram capturados separadamente mas qi.natureza existe (ex: "74-425" ou "07-501")
  if ((!paddedGrupo || !cleanCodigo) && qi.natureza) {
    const parts = String(qi.natureza).trim().split(/[-/\s]+/);
    if (parts.length >= 2) {
      const g = parts[0].trim().replace(/^0+/, '');
      if (!cleanGrupo) cleanGrupo = g;
      if (!paddedGrupo) paddedGrupo = /^\d$/.test(g) ? `0${g}` : g;
      if (!cleanCodigo) cleanCodigo = parts[1].trim();
      normCodigo = cleanCodigo.replace(/^0+/, '');
      fullNat = `${paddedGrupo}-${cleanCodigo}`;
    } else if (parts.length === 1) {
      const code = parts[0].trim().replace(/^0+/, '');
      if (code === '501') {
        cleanGrupo = '7';
        paddedGrupo = '07';
        cleanCodigo = '501';
        normCodigo = '501';
        fullNat = '07-501';
      } else if (PRORROGACAO_ADMIN_CODIGOS.includes(code)) {
        cleanGrupo = '74';
        paddedGrupo = '74';
        cleanCodigo = code;
        normCodigo = code;
        fullNat = `74-${code}`;
      }
    }
  }

  const isProrrogacaoMagisterio =
    ((paddedGrupo === '07' || cleanGrupo === '7') && (normCodigo === '501' || cleanCodigo === '501')) ||
    fullNat === '07-501' ||
    fullNat === '7-501' ||
    String(qi.natureza || '').trim() === '07-501' ||
    String(qi.natureza || '').trim() === '7-501';

  const isProrrogacaoAdmin =
    (paddedGrupo === '74' || cleanGrupo === '74' || fullNat.startsWith('74-') || String(qi.natureza || '').trim().startsWith('74-')) &&
    (PRORROGACAO_ADMIN_CODIGOS.includes(normCodigo) ||
     PRORROGACAO_ADMIN_CODIGOS.includes(cleanCodigo) ||
     PRORROGACAO_ADMIN_CODIGOS.some((c) => fullNat === `74-${c}` || fullNat.endsWith(`-${c}`) || String(qi.natureza || '').trim().endsWith(`-${c}`)));

  let tipoContratacao = '';
  let subTipo = '';
  let tipoVaga = 'em cargo vago';
  const hasSubstituto = !!qi.temSubstituido;

  // Prioridade 1: Identificação de Prorrogações de Contrato por Natureza
  if (isProrrogacaoMagisterio) {
    tipoContratacao = 'Prorrogação de contrato magistério';
    tipoVaga = 'em substituição';
  } else if (isProrrogacaoAdmin) {
    tipoContratacao = 'Prorrogação de contrato administrativo';
    tipoVaga = hasSubstituto ? 'em substituição' : 'em cargo vago';
  } else if (motivo === 2) {
    // Dispensa: sem forma de dispensa (definida pela natureza)
    tipoContratacao = isAdministrativo ? 'Dispensa - Contrato administrativo' : 'Dispensa - Contrato magistério';
    tipoVaga = '';
  } else if (motivo === 3) {
    if (situacao === 2 || situacao === 3) {
      tipoContratacao = 'Exoneração';
      subTipo = 'do cargo de provimento efetivo';
    } else {
      tipoContratacao = 'Nomeação';
      subTipo = 'para o cargo de provimento efetivo';
    }
    tipoVaga = '';
  } else {
    // Campo 16 Grupo Natureza:
    // 1. Grupo 11-XXX: Manutenção de carga horária (somente se a primeira natureza for grupo 11)
    if (paddedGrupo === '11' || cleanGrupo === '11') {
      tipoContratacao = isAdministrativo
        ? 'Manutenção de carga horária - Contrato administrativo'
        : 'Manutenção de carga horária - Contrato magistério';
      tipoVaga = hasSubstituto ? 'em substituição' : '';
    }
    // 2. Primeira natureza no grupo 7: Contrato magistério
    else if (paddedGrupo === '07' || cleanGrupo === '7') {
      tipoContratacao = 'Contrato magistério';
      tipoVaga = hasSubstituto ? 'em substituição' : 'em cargo vago';
    }
    // 3. Primeira natureza no grupo 74: Contrato administrativo
    else if (paddedGrupo === '74' || cleanGrupo === '74') {
      tipoContratacao = 'Contrato administrativo';
      tipoVaga = hasSubstituto ? 'em substituição' : 'em cargo vago';
    }
    // 4. Demais situações ou fallback por situação / motivo
    else {
      if (situacao === 2 || situacao === 3) {
        tipoContratacao = isAdministrativo ? 'Altera contrato administrativo' : 'Altera contrato magistério';
      } else {
        tipoContratacao = isAdministrativo ? 'Contrato administrativo' : 'Contrato magistério';
      }
      tipoVaga = hasSubstituto ? 'em substituição' : 'em cargo vago';
    }
  }

  const isDispensa = tipoContratacao.startsWith('Dispensa');
  const isNomeacaoExoneracao = tipoContratacao === 'Nomeação' || tipoContratacao === 'Exoneração';
  if (isDispensa || isNomeacaoExoneracao || !tipoContratacao) {
    tipoVaga = '';
  }

  return {
    tipoContratacao,
    tipoVaga,
    subTipo,
    formaDispensa: '',
  };
}

function parseQiItems(items, checkboxes = []) {
  const lines = buildLines(items.filter((item) => clean(item.str)));

  const data = {
    codigoMunicipio: '',
    codigoUnidade: '',
    descricaoUnidade: '',
    tipologia: '',
    motivo: '',
    motivoCodigo: '',
    motivoOpcoes: [],
    situacao: '',
    situacaoCodigo: '',
    situacaoOpcoes: [],
    nome: '',
    masp: '',
    maspDv: '',
    admissao: '',
    situacaoFuncional: '',
    codigoRecebimento: '',
    cargoCodigo: '',
    cargoSimbolo: '',
    cargoNivel: '',
    cargoGrau: '',
    cargoCategoria: '',
    situacaoExercicio: '',
    localLotacaoMunicipio: '',
    localLotacaoUnidade: '',
    localExercicioMunicipio: '',
    localExercicioUnidade: '',
    zonaRural: '',
    grupoNatureza: '',
    codigoNatureza: '',
    natureza: '',
    dataInicio: '',
    dataFim: '',
    cargaTipo: '',
    cargaNivel: '',
    cargaModalidade: '',
    cargaMateria: '',
    cargaAulas: '',
    cargaTurno: '',
    cargas: [],
    substituidoNome: '',
    substituidoMasp: '',
    substituidoAdmissao: '',
    substituidoCargo: '',
    substituidoGrupo: '',
    substituidoCodigoGrupo: '',
    substituidoCodigoNatureza: '',
    substituidos: [],
    temSubstituido: false,
    dataGeracao: '',
    diretorNome: '',
    diretorMasp: '',
    inspetorNome: '',
    inspetorMasp: '',
    cargo: '',
    tipoContratacao: '',
    tipoVaga: '',
    subTipo: '',
    formaDispensa: '',
    observacoes: [],
  };

  /* 1 a 4 - Município, unidade administrativa, descrição e tipologia */
  const unitHeader = findLine(lines, [
    'Código Município',
    'Código Unidade Administrativa',
    'Descrição Unidade Administrativa',
  ]);

  if (unitHeader) {
    const headers = unitHeader.items.filter((item) =>
      /Código Município|Código Unidade Administrativa|Descrição Unidade Administrativa|Tipologia/.test(item.str)
    );
    const values = nextLine(lines, unitHeader);
    if (values) {
      const mapped = assignByNearest(values.items, headers);
      data.codigoMunicipio = clean(mapped.get('Código Município') || '');
      data.codigoUnidade = clean(mapped.get('Código Unidade Administrativa') || '');
      data.descricaoUnidade = clean(mapped.get('Descrição Unidade Administrativa') || '');
      data.tipologia = clean(mapped.get('Tipologia') || '');
    }
  }

  /* 5 e 6 - Motivo e situação (com as caixas de seleção) */
  const reasonHeader = findLine(lines, ['Motivo', 'Situação']);
  if (reasonHeader) {
    const values = nextLine(lines, reasonHeader);
    if (values) {
      const motivoItems = values.items.filter((item) => item.x < 420 && /^\d+/.test(clean(item.str)));
      const situacaoItems = values.items.filter((item) => item.x >= 420 && /^\d+/.test(clean(item.str)));
      data.motivoOpcoes = motivoItems.map((item) => clean(item.str));
      data.situacaoOpcoes = situacaoItems.map((item) => clean(item.str));

      const images = checkboxes.filter((image) => Math.abs(image.y - values.y) < 22);
      const checkedName = checkedImageName(images);

      const checkedMotivo = motivoItems.find((item) => isCheckedOption(item, images, checkedName) === true);
      const checkedSituacao = situacaoItems.find((item) => isCheckedOption(item, images, checkedName) === true);

      if (checkedMotivo) {
        data.motivo = clean(checkedMotivo.str);
        data.motivoCodigo = optionCode(checkedMotivo.str);
      }
      if (checkedSituacao) {
        data.situacao = clean(checkedSituacao.str);
        data.situacaoCodigo = optionCode(checkedSituacao.str);
      }

      data.__checkedImageName = checkedName || '';
    }
  }

  /* 7 a 9 - Servidor, MASP/DV e admissão */
  const servantHeader = findLine(lines, ['Nome do Servidor', 'MASP / DV', 'Nº Admissão']);
  if (servantHeader) {
    const headers = servantHeader.items.filter((item) =>
      /Nome do Servidor|MASP \/ DV|Nº Admissão/.test(item.str)
    );
    const values = nextLine(lines, servantHeader);
    if (values) {
      const mapped = assignByNearest(values.items, headers);
      data.nome = clean(mapped.get('Nome do Servidor') || '');
      data.masp = onlyDigits(mapped.get('MASP / DV') || '');
      data.admissao = onlyDigits(mapped.get('Nº Admissão') || '');
    }
  }

  if (data.masp.length > 1) {
    data.maspDv = data.masp.slice(-1);
  }

  /* 10 a 12 - Situação funcional, recebimento e dados do cargo */
  const functionalHeader = findLine(lines, ['Situação Funcional', 'Código Recebimento', 'Dados Cargo']);
  if (functionalHeader) {
    const subHeader = nextLine(lines, functionalHeader);
    const values = subHeader ? nextLine(lines, subHeader) : undefined;
    const cargoValuesLine = values ? nextLine(lines, values) : undefined;

    if (values) {
      for (const item of values.items) {
        if (item.x < 174) data.situacaoFuncional = clean(item.str);
        else if (item.x < 338) data.codigoRecebimento = clean(item.str);
        else if (!data.cargoCodigo) data.cargoCodigo = clean(item.str);
      }
    }

    if (subHeader && cargoValuesLine) {
      const headers = subHeader.items.filter((item) =>
        /^(Código|Símbolo|Nível|Grau|Categoria Profissional)$/.test(clean(item.str))
      );
      const cargoValues = cargoValuesLine.items.filter((item) => clean(item.str));

      if (headers.length && cargoValues.length) {
        const mapped = assignByNearest(cargoValues, headers);
        const valueOf = (header) => clean(mapped.get(header) || '');

        data.cargoCodigo = valueOf('Código') || data.cargoCodigo;
        data.cargoSimbolo = valueOf('Símbolo');
        data.cargoNivel = valueOf('Nível');
        data.cargoGrau = valueOf('Grau');
        data.cargoCategoria = valueOf('Categoria Profissional');
      }
    }
  }

  /* 13 a 15 - Situação de exercício e locais */
  const locationHeader = findLine(lines, [
    'Situação de Exercício',
    'Local - Lotação',
    'Local Exercício',
  ]);

  if (locationHeader) {
    const subHeader = nextLine(lines, locationHeader);
    const firstValues = subHeader ? nextLine(lines, subHeader) : undefined;
    const secondValues = firstValues ? nextLine(lines, firstValues) : undefined;

    const subHeaders = subHeader?.items || [];
    const localExercicioHeader = subHeaders.find((item) => clean(item.str) === 'Local Exercício');
    const zonaRuralHeader = subHeaders.find((item) => clean(item.str) === 'Zona Rural');

    const allValues = [...(firstValues?.items || []), ...(secondValues?.items || [])];
    const checkedZoneName = data.__checkedImageName || '';

    for (const item of allValues) {
      const value = clean(item.str);
      if (!value) continue;

      if (item.x < 174) {
        data.situacaoExercicio = value;
        continue;
      }

      if (zonaRuralHeader && item.x >= 700) {
        if (!data.zonaRural) {
          const images = checkboxes.filter((image) => Math.abs(image.y - item.y) < 22);
          const checked = isCheckedOption(item, images, checkedZoneName || null);
          if (checked === true) data.zonaRural = value;
        }
        continue;
      }

      if (item.x < (localExercicioHeader?.x || 434)) {
        if (!data.localLotacaoMunicipio) data.localLotacaoMunicipio = value;
        else if (!data.localLotacaoUnidade) data.localLotacaoUnidade = value;
      } else {
        if (!data.localExercicioMunicipio) data.localExercicioMunicipio = value;
        else if (!data.localExercicioUnidade) data.localExercicioUnidade = value;
      }
    }
  }

  /* 16 a 18 - Natureza, período e carga horária */
  const natureHeader = findLine(lines, ['Grupo Natureza', 'Período', 'Carga Horária']);
  const substituidoHeader = findLine(lines, ['Dados do Substituído']);

  if (natureHeader) {
    const subHeader = nextLine(lines, natureHeader);
    const values = subHeader ? nextLine(lines, subHeader) : undefined;

    if (subHeader) {
      const cargaBottom = substituidoHeader ? substituidoHeader.y + 4 : subHeader.y - 80;
      const cargaItems = items.filter(
        (item) =>
          clean(item.str) &&
          item.x >= CARGA_HORARIA_COLUMNS[0].start &&
          item.x <= 900 &&
          item.y < subHeader.y - 3 &&
          item.y > cargaBottom
      );

      data.cargas = mapTableRows(cargaItems, CARGA_HORARIA_COLUMNS).map((row) => ({
        tipo: clean(row.tipo || ''),
        nivel: clean(row.nivel || ''),
        modalidade: clean(row.modalidade || ''),
        materia: clean(row.materia || ''),
        aulas: clean(row.aulas || ''),
        turno: clean(row.turno || ''),
      }));

      const firstCarga = data.cargas[0];
      if (firstCarga) {
        data.cargaTipo = firstCarga.tipo;
        data.cargaNivel = firstCarga.nivel;
        data.cargaModalidade = firstCarga.modalidade;
        data.cargaMateria = firstCarga.materia;
        data.cargaAulas = firstCarga.aulas;
        data.cargaTurno = firstCarga.turno;
      }

      if (!data.cargas.length && values) {
        const headers = subHeader.items.filter((item) =>
          /Código Grupo|Código Natureza|Início|Término|Tipo|Nível|Modalidade|Matéria|Qtd\. Aulas|Turno/.test(
            clean(item.str)
          )
        );
        const mapped = assignByNearest(values.items, headers);

        data.grupoNatureza = clean(mapped.get('Código Grupo') || '');
        data.codigoNatureza = clean(mapped.get('Código Natureza') || '');
        data.dataInicio = toIsoDate(mapped.get('Início') || '');
        data.dataFim = toIsoDate(mapped.get('Término') || '');
        data.cargaTipo = clean(mapped.get('Tipo') || '');
        data.cargaNivel = clean(mapped.get('Nível') || '');
        data.cargaModalidade = clean(mapped.get('Modalidade') || '');
        data.cargaMateria = clean(mapped.get('Matéria') || '');
        data.cargaAulas = clean(mapped.get('Qtd. Aulas') || '');
        data.cargaTurno = clean(mapped.get('Turno') || '');

        if (
          [
            data.cargaTipo,
            data.cargaNivel,
            data.cargaModalidade,
            data.cargaMateria,
            data.cargaAulas,
            data.cargaTurno,
          ].some(Boolean)
        ) {
          data.cargas = [{
            tipo: data.cargaTipo,
            nivel: data.cargaNivel,
            modalidade: data.cargaModalidade,
            materia: data.cargaMateria,
            aulas: data.cargaAulas,
            turno: data.cargaTurno,
          }];
        }
      }

      if (values) {
        const natureHeaders = subHeader.items.filter((item) =>
          /^(Código Grupo|Código Natureza|Início|Término)$/.test(clean(item.str))
        );
        const mapped = assignByNearest(
          values.items.filter((item) => item.x < CARGA_HORARIA_COLUMNS[0].start),
          natureHeaders
        );
        data.grupoNatureza = clean(mapped.get('Código Grupo') || '');
        data.codigoNatureza = clean(mapped.get('Código Natureza') || '');
        data.dataInicio = toIsoDate(mapped.get('Início') || '');
        data.dataFim = toIsoDate(mapped.get('Término') || '');
      }
    }
  }

  const cleanGrp = String(data.grupoNatureza || '').trim();
  const cleanCod = String(data.codigoNatureza || '').trim();
  let normGrp = /^\d$/.test(cleanGrp) ? `0${cleanGrp}` : cleanGrp;
  if (!normGrp && cleanCod) {
    if (cleanCod === '501') {
      normGrp = '07';
      data.grupoNatureza = '07';
    } else if (PRORROGACAO_ADMIN_CODIGOS.includes(cleanCod)) {
      normGrp = '74';
      data.grupoNatureza = '74';
    }
  }
  if (normGrp && cleanCod) {
    data.natureza = `${normGrp}-${cleanCod}`;
  } else {
    data.natureza = normGrp || cleanCod || '';
  }

  /* 19 - Dados do Substituído */
  if (substituidoHeader) {
    const headerLines = lines.filter(
      (line) =>
        line !== substituidoHeader &&
        line.y < substituidoHeader.y &&
        line.y > substituidoHeader.y - 35
    );
    const headerBottom = headerLines.length
      ? Math.min(...headerLines.map((line) => line.y))
      : substituidoHeader.y - 26;

    const substituidoItems = items.filter(
      (item) =>
        clean(item.str) &&
        !SUBSTITUIDO_HEADER_LABELS.has(clean(item.str)) &&
        item.y < headerBottom - 1 &&
        item.y > substituidoHeader.y - 72 &&
        item.x >= 0 &&
        item.x <= 900
    );

    data.substituidos = mapTableRows(substituidoItems, SUBSTITUIDO_COLUMNS).map((row) => ({
      codigoGrupo: clean(row.codigoGrupo || ''),
      codigoNatureza: clean(row.codigoNatureza || ''),
      unidade: clean(row.unidade || ''),
      masp: onlyDigits(row.masp || ''),
      nome: clean(row.nome || ''),
      admissao: onlyDigits(row.admissao || ''),
      naturezaGrupo: clean(row.naturezaGrupo || ''),
      naturezaCodigo: clean(row.naturezaCodigo || ''),
      cargo: clean(row.cargo || ''),
    }));

    data.temSubstituido = data.substituidos.length > 0;

    const firstSubstituido = data.substituidos[0];
    if (firstSubstituido) {
      data.substituidoNome = firstSubstituido.nome;
      data.substituidoMasp = firstSubstituido.masp;
      data.substituidoAdmissao = firstSubstituido.admissao;
      data.substituidoCargo = firstSubstituido.cargo;
      data.substituidoCodigoGrupo = firstSubstituido.codigoGrupo;
      data.substituidoCodigoNatureza = firstSubstituido.codigoNatureza;
      data.substituidoGrupo = firstSubstituido.naturezaGrupo;
    }

    if (data.substituidos.length > 1) {
      data.observacoes.push(
        'O campo 19 (Dados do Substituído) possui mais de uma linha. A guia utilizará os dados da primeira linha.'
      );
    }

    if (data.temSubstituido && (!data.substituidoNome || !data.substituidoMasp)) {
      data.observacoes.push(
        'O campo 19 (Dados do Substituído) está preenchido, mas o nome ou o MASP do substituído não foi localizado por completo.'
      );
    }
  }

  /* Assinaturas / validações */
  const findLabel = (text) => lines.flatMap((line) => line.items).find((item) => clean(item.str).includes(text));

  const valueAbove = (label, minX = 0) => {
    if (!label) return [];
    return items
      .filter(
        (item) =>
          clean(item.str) &&
          item.y > label.y &&
          item.y < label.y + 28 &&
          item.x >= minX
      )
      .sort((a, b) => a.x - b.x);
  };

  const generationLabel = findLabel('Data de Geração do QI');
  const generationValues = valueAbove(generationLabel);
  data.dataGeracao = clean(generationValues[0]?.str || '');

  const directorLabel = findLabel('Validado pelo Diretor da Escola');
  const directorValues = valueAbove(directorLabel, directorLabel ? directorLabel.x - 30 : 0);
  if (directorValues.length) {
    const name = directorValues.find((item) => item.x < 700);
    const masp = directorValues.find((item) => item.x >= 700);
    data.diretorNome = clean(name?.str || '');
    data.diretorMasp = onlyDigits(masp?.str || '');
  }

  const inspectorLabel = findLabel('Validado pelo Inspetor');
  const inspectorValues = valueAbove(inspectorLabel, inspectorLabel ? inspectorLabel.x - 30 : 0);
  if (inspectorValues.length) {
    const name = inspectorValues.find((item) => item.x < 700);
    const masp = inspectorValues.find((item) => item.x >= 700);
    data.inspetorNome = clean(name?.str || '');
    data.inspetorMasp = onlyDigits(masp?.str || '');
  }

  /* Cargo e enquadramento */
  data.cargo = composeCargo(data);
  const mapped = mapContratacao(data);
  data.tipoContratacao = mapped.tipoContratacao;
  data.tipoVaga = mapped.tipoVaga;
  data.subTipo = mapped.subTipo;
  data.formaDispensa = mapped.formaDispensa;

  if (!data.motivoCodigo) {
    data.observacoes.push('Não foi possível identificar o Motivo marcado no QI. Confirme o tipo de contratação.');
  }
  if (!data.situacaoCodigo) {
    data.observacoes.push('Não foi possível identificar a Situação marcada no QI. Confirme o enquadramento.');
  }
  if (!data.nome) {
    data.observacoes.push('O nome do servidor não foi localizado no QI.');
  }
  if (!data.masp) {
    data.observacoes.push('O MASP do servidor não foi localizado no QI.');
  }
  if (!data.dataInicio || !data.dataFim) {
    data.observacoes.push('O período de vigência não foi localizado por completo no QI.');
  }

  delete data.__checkedImageName;
  return data;
}

/**
 * Lê um QI em PDF e devolve os dados mapeados para a guia.
 */
async function parseQiPdf(source) {
  let pdfjs = typeof window !== 'undefined' ? window.pdfjsLib : null;
  if (!pdfjs) {
    try {
      pdfjs = await import('./pdf.js');
    } catch (err) {
      console.warn('Erro ao carregar pdf.js local:', err);
    }
  }

  if (!pdfjs) {
    throw new Error('Biblioteca PDF.js não encontrada para processar o QI.');
  }

  // Configura worker
  if (!pdfjs.GlobalWorkerOptions.workerSrc) {
    if (typeof window !== 'undefined' && window.location) {
      const basePath = (window.__API_BASE__ ? window.__API_BASE__.replace(/\/api$/, '') : '') || '';
      pdfjs.GlobalWorkerOptions.workerSrc = new URL(basePath + '/assets/js/pdf.worker.mjs', window.location.href).href;
    }
  }

  let data;
  if (typeof Buffer !== 'undefined' && Buffer.isBuffer(source)) {
    data = new Uint8Array(source.buffer, source.byteOffset, source.byteLength);
  } else if (source instanceof Uint8Array) {
    data = new Uint8Array(source.buffer, source.byteOffset, source.byteLength);
  } else if (source instanceof ArrayBuffer) {
    data = new Uint8Array(source);
  } else if (source && typeof source.arrayBuffer === 'function') {
    data = new Uint8Array(await source.arrayBuffer());
  } else {
    throw new Error('Fonte de dados do PDF inválida.');
  }

  const loadingTask = pdfjs.getDocument({ data, useSystemFonts: true });
  const pdf = await loadingTask.promise;

  try {
    const items = [];
    const checkboxes = [];

    for (let pageNumber = 1; pageNumber <= pdf.numPages; pageNumber += 1) {
      const page = await pdf.getPage(pageNumber);
      const text = await page.getTextContent();

      for (const raw of text.items) {
        const str = clean(raw?.str || '');
        if (!str) continue;
        const transform = raw.transform || [];
        items.push({
          str,
          x: Number(transform[4] || 0),
          y: Number(transform[5] || 0),
          width: Number(raw.width || 0),
          height: Number(raw.height || 0),
        });
      }

      try {
        const opList = await page.getOperatorList();
        checkboxes.push(...extractCheckboxImages(opList, pdfjs, page));
      } catch (opErr) {
        console.warn('Não foi possível ler operadores gráficos da página', pageNumber, opErr);
      }
    }

    return parseQiItems(items, checkboxes);
  } finally {
    try {
      await loadingTask.destroy();
    } catch (_) {}
  }
}

if (typeof window !== 'undefined') {
  window.parseQiPdf = parseQiPdf;
  window.parseQiItems = parseQiItems;
  window.mapContratacao = mapContratacao;
}
if (typeof globalThis !== 'undefined') {
  globalThis.parseQiPdf = parseQiPdf;
  globalThis.parseQiItems = parseQiItems;
  globalThis.mapContratacao = mapContratacao;
}

export { parseQiPdf, parseQiItems, mapContratacao };
