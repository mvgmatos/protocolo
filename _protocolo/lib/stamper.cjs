const fs = require('fs');
const path = require('path');
const { PDFDocument, rgb, StandardFonts, degrees } = require('pdf-lib');

const sanitizeText = (txt) => {
  return (txt || '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[^\x20-\x7E]/g, ' ')
    .trim();
};

async function stampDoc(doc) {
  if (!doc.filePath && !doc.fileName) return;

  const uploadDir = path.resolve(__dirname, '..', 'uploads', 'taxacao');
  if (!fs.existsSync(uploadDir)) {
    fs.mkdirSync(uploadDir, { recursive: true });
  }

  const cleanFileName = doc.fileName || path.basename(doc.filePath);
  doc.filePath = path.join(uploadDir, cleanFileName);

  const matrizesDir = path.join(uploadDir, 'matrizes');
  const dotMatrizesDir = path.join(uploadDir, '.matrizes');
  if (!fs.existsSync(matrizesDir)) {
    try { fs.mkdirSync(matrizesDir, { recursive: true }); } catch (e) {}
  }
  if (!fs.existsSync(dotMatrizesDir)) {
    try { fs.mkdirSync(dotMatrizesDir, { recursive: true }); } catch (e) {}
  }

  let origPath = '';
  if (fs.existsSync(path.join(matrizesDir, cleanFileName))) {
    origPath = path.join(matrizesDir, cleanFileName);
  } else if (fs.existsSync(path.join(dotMatrizesDir, cleanFileName))) {
    origPath = path.join(dotMatrizesDir, cleanFileName);
  } else {
    const legacyOrig1 = path.join(uploadDir, cleanFileName.replace(/\.pdf$/i, '_orig.pdf'));
    const docId = cleanFileName.split('_')[0];
    const legacyOrig2 = path.join(uploadDir, cleanFileName.replace(new RegExp(`^${docId}_`), `${docId}_orig_`));

    if (fs.existsSync(legacyOrig1)) {
      origPath = legacyOrig1;
    } else if (fs.existsSync(legacyOrig2)) {
      origPath = legacyOrig2;
    } else if (fs.existsSync(doc.filePath)) {
      try {
        fs.copyFileSync(doc.filePath, path.join(matrizesDir, cleanFileName));
        fs.copyFileSync(doc.filePath, path.join(dotMatrizesDir, cleanFileName));
        origPath = path.join(matrizesDir, cleanFileName);
      } catch (e) {
        origPath = doc.filePath;
      }
    }
  }

  if (!origPath || !fs.existsSync(origPath)) return;

  const origBytes = fs.readFileSync(origPath);

  const hasInspSig = !!(doc.signatureInsp && typeof doc.signatureInsp === 'object' && (doc.signatureInsp.status || doc.signatureInsp.userName));
  const hasTaxSig = !!(doc.signatureTax && typeof doc.signatureTax === 'object' && (doc.signatureTax.status || doc.signatureTax.userName));

  if (!hasInspSig && !hasTaxSig) {
    fs.writeFileSync(doc.filePath, origBytes);
    return;
  }

  const pdfDoc = await PDFDocument.load(origBytes, { ignoreEncryption: true });
  const fontBold = await pdfDoc.embedStandardFont(StandardFonts.HelveticaBold);
  const fontRegular = await pdfDoc.embedStandardFont(StandardFonts.Helvetica);

  const pageCount = pdfDoc.getPageCount();
  if (pageCount === 0) return;

  const drawRotatedStampOnPage = (page, sig, cfg) => {
    const { width: mW, height: mH } = page.getSize();
    const rawAngle = (page.getRotation && typeof page.getRotation === 'function')
      ? (page.getRotation().angle || 0)
      : 0;
    const rot = ((rawAngle % 360) + 360) % 360;
    const isSwapped = (rot === 90 || rot === 270);
    const visW = isSwapped ? mH : mW;
    const visH = isSwapped ? mW : mH;

    const stampW = Math.min(270, visW - 20);
    const stampH = 48;
    const isNarrow = visW < 560;

    let vx, vy;
    if (sig.leftPct !== undefined && sig.topPct !== undefined) {
      vx = (sig.leftPct / 100) * visW;
      vy = (sig.topPct / 100) * visH;
    } else {
      vx = cfg.defaultLeft(visW, stampW, isNarrow);
      vy = visH - stampH - cfg.defaultBottom(isNarrow);
    }
    vx = Math.max(0, Math.min(vx, visW - stampW));
    vy = Math.max(0, Math.min(vy, visH - stampH));

    let px, py, stampDeg, toPdfPoint;
    if (rot === 90) {
      px = vy + stampH;
      py = vx;
      stampDeg = 90;
      toPdfPoint = (u, v) => ({ x: px - v, y: py + u });
    } else if (rot === 180) {
      px = mW - vx;
      py = vy + stampH;
      stampDeg = 180;
      toPdfPoint = (u, v) => ({ x: px - u, y: py - v });
    } else if (rot === 270) {
      px = mW - (vy + stampH);
      py = mH - vx;
      stampDeg = -90;
      toPdfPoint = (u, v) => ({ x: px + v, y: py - u });
    } else {
      px = vx;
      py = mH - (vy + stampH);
      stampDeg = 0;
      toPdfPoint = (u, v) => ({ x: px + u, y: py + v });
    }

    const rotOpt = degrees(stampDeg);
    const bgPt = toPdfPoint(0, 0);
    page.drawRectangle({
      x: bgPt.x, y: bgPt.y, width: stampW, height: stampH, rotate: rotOpt,
      color: cfg.bgColor, borderColor: cfg.borderColor, borderWidth: 1.2, opacity: 0.95
    });

    const barPt = toPdfPoint(0, 0);
    page.drawRectangle({
      x: barPt.x, y: barPt.y, width: 5, height: stampH, rotate: rotOpt,
      color: cfg.borderColor
    });

    let localY = stampH - 10;
    cfg.lines.forEach((line, idx) => {
      const pt = toPdfPoint(10, localY);
      page.drawText(line.text, {
        x: pt.x, y: pt.y, size: line.size,
        font: line.bold ? fontBold : fontRegular,
        color: line.color, rotate: rotOpt
      });
      localY -= (idx === 0 ? 9 : 8);
    });
  };

  // 1. Carimbo da Inspeção Escolar
  if (hasInspSig && doc.signatureInsp) {
    const sig = doc.signatureInsp;
    const pageIdx = Math.min(Math.max(0, sig.pageIndex ?? 0), pageCount - 1);
    drawRotatedStampOnPage(pdfDoc.getPage(pageIdx), sig, {
      defaultLeft: () => 20,
      defaultBottom: (isNarrow) => (isNarrow && hasTaxSig ? 74 : 16),
      bgColor: rgb(0.96, 0.98, 1),
      borderColor: rgb(0.2, 0.35, 0.7),
      lines: [
        { text: 'VALIDACAO DIGITAL - INSPECAO ESCOLAR', size: 6.2, bold: true, color: rgb(0.12, 0.25, 0.6) },
        { text: `Assinado por: ${sanitizeText(sig.userName || 'Inspetor Responsavel').substring(0, 36)}`, size: 5.8, bold: false, color: rgb(0.1, 0.1, 0.1) },
        { text: `MASP: ${sanitizeText(sig.masp || '-')} | Data: ${sanitizeText(sig.date || '')}`, size: 5.3, bold: false, color: rgb(0.25, 0.25, 0.25) },
        { text: `Status: ${sanitizeText(sig.status || 'Doc. Validado').substring(0, 24)} | Cod: ${sanitizeText(sig.hash || `INSP-${doc.id}`)}`, size: 5.3, bold: true, color: rgb(0.12, 0.45, 0.25) }
      ]
    });
  }

  // 2. Carimbo da Taxação SRE Januária
  if (hasTaxSig && doc.signatureTax) {
    const sig = doc.signatureTax;
    const pageIdx = Math.min(Math.max(0, sig.pageIndex ?? 0), pageCount - 1);
    const taxPrefix = sig.role === 'Apoio SISAP' ? 'Apoio SISAP' : 'Taxado por';
    drawRotatedStampOnPage(pdfDoc.getPage(pageIdx), sig, {
      defaultLeft: (visW, stampW, isNarrow) => (isNarrow ? 20 : (visW - stampW - 20)),
      defaultBottom: () => 16,
      bgColor: rgb(1, 0.96, 0.97),
      borderColor: rgb(0.75, 0.15, 0.25),
      lines: [
        { text: 'VALIDACAO DIGITAL - TAXACAO SRE JANUARIA', size: 6.2, bold: true, color: rgb(0.65, 0.1, 0.2) },
        { text: `${taxPrefix}: ${sanitizeText(sig.userName || 'Taxador Responsavel').substring(0, 36)}`, size: 5.8, bold: false, color: rgb(0.1, 0.1, 0.1) },
        { text: `MASP: ${sanitizeText(sig.masp || '-')} | Data: ${sanitizeText(sig.date || '')}`, size: 5.3, bold: false, color: rgb(0.25, 0.25, 0.25) },
        { text: `Status: ${sanitizeText(sig.status || 'Taxado').substring(0, 24)} | Cod: ${sanitizeText(sig.hash || `TAX-${doc.id}`)}`, size: 5.3, bold: true, color: rgb(0.65, 0.1, 0.2) }
      ]
    });
  }

  const modifiedBytes = await pdfDoc.save();
  console.log('Writing stamped PDF to:', doc.filePath, 'Length:', modifiedBytes.length);
  fs.writeFileSync(doc.filePath, modifiedBytes);
}

const inputPath = process.argv[2];
if (inputPath && fs.existsSync(inputPath)) {
  try {
    const raw = fs.readFileSync(inputPath, 'utf8');
    const docData = JSON.parse(raw);
    stampDoc(docData)
      .then(() => {
        console.log('STAMP_OK');
        process.exit(0);
      })
      .catch(err => {
        console.error(err);
        process.exit(1);
      });
  } catch (e) {
    console.error(e);
    process.exit(1);
  }
}
