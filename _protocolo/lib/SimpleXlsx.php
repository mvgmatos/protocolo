<?php
declare(strict_types=1);

/**
 * Gerador ultraleve e nativo de planilhas Excel (.xlsx) OpenXML
 * Zero dependências externas, compatibilidade total com Microsoft Excel, LibreOffice e Google Sheets.
 */
class SimpleXlsx {

    /**
     * Gera um arquivo .xlsx a partir de linhas de dados e cabeçalhos.
     *
     * @param array $headers Cabeçalhos da tabela (ex: ['Nº', 'Data/Hora', ...])
     * @param array $rows Matriz com as linhas de dados
     * @param string $sheetName Nome da aba
     * @return string Conteúdo binário do arquivo .xlsx
     */
    public static function create(array $headers, array $rows, string $sheetName = 'Dados'): string {
        $tempFile = tempnam(sys_get_temp_dir(), 'xlsx_');
        $zip = new ZipArchive();
        if ($zip->open($tempFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Não foi possível criar o arquivo temporário XLSX.");
        }

        // 1. [Content_Types].xml
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" .
            '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' .
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' .
            '<Default Extension="xml" ContentType="application/xml"/>' .
            '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' .
            '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' .
            '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' .
            '</Types>';
        $zip->addFromString('[Content_Types].xml', $contentTypes);

        // 2. _rels/.rels
        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" .
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' .
            '</Relationships>';
        $zip->addFromString('_rels/.rels', $rels);

        // 3. xl/_rels/workbook.xml.rels
        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" .
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>' .
            '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>' .
            '</Relationships>';
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);

        // 4. xl/workbook.xml
        $cleanSheetName = htmlspecialchars(mb_substr($sheetName, 0, 31), ENT_XML1, 'UTF-8');
        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" .
            '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' .
            '<sheets>' .
            '<sheet name="' . $cleanSheetName . '" sheetId="1" r:id="rId1"/>' .
            '</sheets>' .
            '</workbook>';
        $zip->addFromString('xl/workbook.xml', $workbook);

        // 5. xl/styles.xml
        // Estilo 0: Normal
        // Estilo 1: Header (Azul Escuro #1E3A8A, Texto Branco Negrito)
        // Estilo 2: Zebra par (#F8FAFC)
        // Estilo 3: Zebra ímpar (#FFFFFF)
        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" .
            '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' .
            '<fonts count="2">' .
            '<font><sz val="10"/><color theme="1"/><name val="Calibri"/><family val="2"/></font>' .
            '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>' .
            '</fonts>' .
            '<fills count="4">' .
            '<fill><patternFill patternType="none"/></fill>' .
            '<fill><patternFill patternType="gray125"/></fill>' .
            '<fill><patternFill patternType="solid"><fgColor rgb="FF1E3A8A"/></patternFill></fill>' . // Header
            '<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/></patternFill></fill>' . // Linha alternada
            '</fills>' .
            '<borders count="2">' .
            '<border><left/><right/><top/><bottom/><diagonal/></border>' .
            '<border>' .
            '<left style="thin"><color rgb="FFE2E8F0"/></left>' .
            '<right style="thin"><color rgb="FFE2E8F0"/></right>' .
            '<top style="thin"><color rgb="FFE2E8F0"/></top>' .
            '<bottom style="thin"><color rgb="FFE2E8F0"/></bottom>' .
            '</border>' .
            '</borders>' .
            '<cellStyleXfs count="1">' .
            '<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>' .
            '</cellStyleXfs>' .
            '<cellXfs count="4">' .
            '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1"/>' . // 0: Normal
            '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>' . // 1: Header
            '<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>' . // 2: Zebra
            '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>' . // 3: Branco
            '</cellXfs>' .
            '</styleSheet>';
        $zip->addFromString('xl/styles.xml', $styles);

        // 6. xl/worksheets/sheet1.xml
        $colWidths = [];
        $totalCols = count($headers);
        for ($c = 0; $c < $totalCols; $c++) {
            $colWidths[$c] = mb_strlen((string)($headers[$c] ?? '')) + 4;
        }

        // Calcula largura aproximada de cada coluna com base nos dados
        foreach ($rows as $row) {
            $colIdx = 0;
            foreach ($row as $val) {
                $len = mb_strlen((string)$val) + 3;
                if (!isset($colWidths[$colIdx]) || $len > $colWidths[$colIdx]) {
                    $colWidths[$colIdx] = min($len, 65);
                }
                $colIdx++;
            }
        }

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" .
            '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' .
            '<cols>';
        foreach ($colWidths as $idx => $w) {
            $colNum = $idx + 1;
            $widthVal = max(11, $w);
            $sheetXml .= '<col min="' . $colNum . '" max="' . $colNum . '" width="' . $widthVal . '" customWidth="1"/>';
        }
        $sheetXml .= '</cols><sheetData>';

        // Linha 1: Cabeçalhos
        $rowIndex = 1;
        $sheetXml .= '<row r="1" ht="28" customHeight="1">';
        foreach ($headers as $colIdx => $hText) {
            $cellRef = self::colName($colIdx) . $rowIndex;
            $sheetXml .= '<c r="' . $cellRef . '" s="1" t="inlineStr"><is><t>' . htmlspecialchars((string)$hText, ENT_XML1, 'UTF-8') . '</t></is></c>';
        }
        $sheetXml .= '</row>';

        // Linhas de Dados
        foreach ($rows as $row) {
            $rowIndex++;
            $styleId = ($rowIndex % 2 === 0) ? '2' : '3';
            $sheetXml .= '<row r="' . $rowIndex . '" ht="22" customHeight="1">';
            $colIdx = 0;
            foreach ($row as $cellVal) {
                $cellRef = self::colName($colIdx) . $rowIndex;
                $valStr = (string)$cellVal;
                $sheetXml .= '<c r="' . $cellRef . '" s="' . $styleId . '" t="inlineStr"><is><t>' . htmlspecialchars($valStr, ENT_XML1, 'UTF-8') . '</t></is></c>';
                $colIdx++;
            }
            $sheetXml .= '</row>';
        }

        $sheetXml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);

        $zip->close();
        $content = file_get_contents($tempFile);
        @unlink($tempFile);

        return $content;
    }

    /**
     * Converte índice 0-based para nome de coluna Excel (0 -> A, 25 -> Z, 26 -> AA...)
     */
    public static function colName(int $index): string {
        $name = '';
        while ($index >= 0) {
            $name = chr(($index % 26) + 65) . $name;
            $index = intdiv($index, 26) - 1;
        }
        return $name;
    }
}
