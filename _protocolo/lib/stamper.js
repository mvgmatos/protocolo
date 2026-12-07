const fs = require('fs');
const path = require('path');
const { PDFDocument, rgb, StandardFonts } = require('pdf-lib');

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

  const matrizesDir = path.join(uploadDir, '.matrizes');
  if (!fs.existsSync(matrizesDir)) {
    try { fs.mkdirSync(matrizesDir, { recursive: true }); } catch (e) {}
  }

  let origPath = path.join(matrizesDir, cleanFileName);
  if (!fs.existsSync(origPath)) {
    const legacyOrig1 = path.join(uploadDir, cleanFileName.replace(/\.pdf$/i, '_orig.pdf'));
    const docId = cleanFileName.split('_')[0];
    const legacyOrig2 = path.join(uploadDir, cleanFileName.replace(new RegExp(`^${docId}_`), `${docId}_orig_`));

    if (fs.existsSync(legacyOrig1)) {
      origPath = legacyOrig1;
    } else if (fs.existsSync(legacyOrig2)) {
      origPath = legacyOrig2;
    } else if (fs.existsSync(doc.filePath)) {
      try {
        fs.copyFileSync(doc.filePath, origPath);
      } catch (e) {
        origPath = doc.filePath;
      }
    }
  }

  if (!fs.existsSync(origPath)) return;

  const origBytes = fs.readFileSync(origPath);

  const hasInspSig = !!doc.signatureInsp;
  const hasTaxSig = !!doc.signatureTax;

  if (!hasInspSig && !hasTaxSig) {
    fs.writeFileSync(doc.filePath, origBytes);
    return;
  }

  const pdfDoc = await PDFDocument.load(origBytes, { ignoreEncryption: true });
  const fontBold = await pdfDoc.embedStandardFont(StandardFonts.HelveticaBold);
  const fontRegular = await pdfDoc.embedStandardFont(StandardFonts.Helvetica);

  const pageCount = pdfDoc.getPageCount();
  if (pageCount === 0) return;

  // 1. Carimbo da Inspeção Escolar
  if (hasInspSig && doc.signatureInsp) {
    const sig = doc.signatureInsp;
    const pageIdx = Math.min(Math.max(0, sig.pageIndex ?? 0), pageCount - 1);
    const inspPage = pdfDoc.getPage(pageIdx);
    const { width: pWidth, height: pHeight } = inspPage.getSize();

    const stampW = Math.min(270, pWidth - 20);
    const stampH = 48;
    const isNarrow = pWidth < 560;

    let x, y;
    if (sig.leftPct !== undefined && sig.topPct !== undefined) {
      x = (sig.leftPct / 100) * pWidth;
      y = ((100 - sig.topPct) / 100) * pHeight - stampH;
    } else {
      x = 20;
      y = isNarrow && hasTaxSig ? 74 : 16;
    }

    x = Math.max(0, Math.min(x, pWidth - stampW));
    y = Math.max(0, Math.min(y, pHeight - stampH));

    inspPage.drawRectangle({
      x,
      y,
      width: stampW,
      height: stampH,
      color: rgb(0.96, 0.98, 1),
      borderColor: rgb(0.2, 0.35, 0.7),
      borderWidth: 1.2,
      opacity: 0.95
    });

    inspPage.drawRectangle({
      x,
      y,
      width: 5,
      height: stampH,
      color: rgb(0.2, 0.35, 0.7)
    });

    const textX = x + 10;
    let textY = y + stampH - 10;

    inspPage.drawText('VALIDACAO DIGITAL - INSPECAO ESCOLAR', {
      x: textX,
      y: textY,
      size: 6.2,
      font: fontBold,
      color: rgb(0.12, 0.25, 0.6)
    });

    textY -= 9;
    const cleanName = sanitizeText(sig.userName || 'Inspetor Responsavel');
    inspPage.drawText(`Assinado por: ${cleanName.substring(0, 36)}`, {
      x: textX,
      y: textY,
      size: 5.8,
      font: fontRegular,
      color: rgb(0.1, 0.1, 0.1)
    });

    textY -= 8;
    const cleanMasp = sanitizeText(sig.masp || '-');
    const cleanDate = sanitizeText(sig.date || '');
    inspPage.drawText(`MASP: ${cleanMasp} | Data: ${cleanDate}`, {
      x: textX,
      y: textY,
      size: 5.3,
      font: fontRegular,
      color: rgb(0.25, 0.25, 0.25)
    });

    textY -= 8;
    const cleanStatus = sanitizeText(sig.status || doc.inspecaoStatus || 'Validado');
    const cleanHash = sanitizeText(sig.hash || `INSP-${doc.id}`);
    inspPage.drawText(`Status: ${cleanStatus.substring(0, 24)} | Cod: ${cleanHash}`, {
      x: textX,
      y: textY,
      size: 5.3,
      font: fontBold,
      color: rgb(0.12, 0.45, 0.25)
    });
  }

  // 2. Carimbo da Taxação SRE Januária
  if (hasTaxSig && doc.signatureTax) {
    const sig = doc.signatureTax;
    const pageIdx = Math.min(Math.max(0, sig.pageIndex ?? 0), pageCount - 1);
    const taxPage = pdfDoc.getPage(pageIdx);
    const { width: pWidth, height: pHeight } = taxPage.getSize();

    const stampW = Math.min(270, pWidth - 20);
    const stampH = 48;
    const isNarrow = pWidth < 560;

    let x, y;
    if (sig.leftPct !== undefined && sig.topPct !== undefined) {
      x = (sig.leftPct / 100) * pWidth;
      y = ((100 - sig.topPct) / 100) * pHeight - stampH;
    } else {
      x = isNarrow ? 20 : (pWidth - stampW - 20);
      y = 16;
    }

    x = Math.max(0, Math.min(x, pWidth - stampW));
    y = Math.max(0, Math.min(y, pHeight - stampH));

    taxPage.drawRectangle({
      x,
      y,
      width: stampW,
      height: stampH,
      color: rgb(1, 0.96, 0.97),
      borderColor: rgb(0.75, 0.15, 0.25),
      borderWidth: 1.2,
      opacity: 0.95
    });

    taxPage.drawRectangle({
      x,
      y,
      width: 5,
      height: stampH,
      color: rgb(0.75, 0.15, 0.25)
    });

    const textX = x + 10;
    let textY = y + stampH - 10;

    taxPage.drawText('VALIDACAO DIGITAL - TAXACAO SRE JANUARIA', {
      x: textX,
      y: textY,
      size: 6.2,
      font: fontBold,
      color: rgb(0.65, 0.1, 0.2)
    });

    textY -= 9;
    const cleanName = sanitizeText(sig.userName || 'Taxador Responsavel');
    taxPage.drawText(`Taxado por: ${cleanName.substring(0, 36)}`, {
      x: textX,
      y: textY,
      size: 5.8,
      font: fontRegular,
      color: rgb(0.1, 0.1, 0.1)
    });

    textY -= 8;
    const cleanMasp = sanitizeText(sig.masp || '-');
    const cleanDate = sanitizeText(sig.date || '');
    taxPage.drawText(`MASP: ${cleanMasp} | Data: ${cleanDate}`, {
      x: textX,
      y: textY,
      size: 5.3,
      font: fontRegular,
      color: rgb(0.25, 0.25, 0.25)
    });

    textY -= 8;
    const cleanStatus = sanitizeText(sig.status || doc.taxacaoStatus || 'Taxado');
    const cleanHash = sanitizeText(sig.hash || `TAX-${doc.id}`);
    taxPage.drawText(`Status: ${cleanStatus.substring(0, 24)} | Cod: ${cleanHash}`, {
      x: textX,
      y: textY,
      size: 5.3,
      font: fontBold,
      color: rgb(0.65, 0.1, 0.2)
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
