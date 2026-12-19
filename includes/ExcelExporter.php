<?php
declare(strict_types=1);

/**
 * Exportador de planilhas Excel (.xlsx nativo via ZipArchive, com fallback SpreadsheetML .xls).
 * Zero dependências externas, compatível com Plesk/hospedagem compartilhada.
 */
final class ExcelExporter
{
    /**
     * Envia planilha para download direto no navegador.
     *
     * @param string $filenameBase Nome base sem extensão
     * @param string $sheetTitle Título da aba
     * @param string $reportTitle Título do cabeçalho
     * @param string $subtitle Subtítulo/filtros aplicados
     * @param array<int, string> $headers Cabeçalhos das colunas
     * @param array<int, array<int, string|int|float|null>> $rows Linhas de dados
     */
    public static function download(
        string $filenameBase,
        string $sheetTitle,
        string $reportTitle,
        string $subtitle,
        array $headers,
        array $rows
    ): never {
        $safeBase = preg_replace('/[^a-zA-Z0-9_-]/', '_', $filenameBase) ?: 'relatorio';

        if (class_exists('ZipArchive')) {
            $binary = self::buildXlsx($sheetTitle, $reportTitle, $subtitle, $headers, $rows);
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $safeBase . '.xlsx"');
            header('Content-Length: ' . strlen($binary));
            header('Cache-Control: private, max-age=0, must-revalidate');
            echo $binary;
            exit;
        }

        // Fallback SpreadsheetML 2003 (abre nativamente no Excel e LibreOffice)
        $xml = self::buildSpreadsheetMl($sheetTitle, $reportTitle, $subtitle, $headers, $rows);
        header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $safeBase . '.xls"');
        header('Cache-Control: private, max-age=0, must-revalidate');
        echo $xml;
        exit;
    }

    /**
     * @param array<int, string> $headers
     * @param array<int, array<int, string|int|float|null>> $rows
     */
    public static function buildXlsx(
        string $sheetTitle,
        string $reportTitle,
        string $subtitle,
        array $headers,
        array $rows
    ): string {
        $tmpFile = tempnam(sys_get_temp_dir(), 'sgt_xlsx_');
        if ($tmpFile === false) {
            throw new RuntimeException('Não foi possível criar arquivo temporário para exportação Excel.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpFile);
            throw new RuntimeException('Falha ao inicializar arquivo XLSX.');
        }

        $cleanSheet = preg_replace('#[\\\\/?*\[\]:]#', '', $sheetTitle) ?: 'Relatorio';
        $cleanSheet = mb_substr($cleanSheet, 0, 31, 'UTF-8');

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>');

        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>');

        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>');

        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <sheets>
    <sheet name="' . self::xmlEsc($cleanSheet) . '" sheetId="1" r:id="rId1"/>
  </sheets>
</workbook>');

        // Estilos: 0=Normal, 1=Título, 2=Subtítulo, 3=Cabeçalho tabela, 4=Rodapé LGPD
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <fonts count="4">
    <font><sz val="10"/><name val="Calibri"/><color rgb="FF1E293B"/></font>
    <font><b/><sz val="13"/><name val="Calibri"/><color rgb="FF0F2942"/></font>
    <font><b/><sz val="10"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font>
    <font><i/><sz val="9"/><name val="Calibri"/><color rgb="FF64748B"/></font>
  </fonts>
  <fills count="3">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF0F2942"/><bgColor indexed="64"/></patternFill></fill>
  </fills>
  <borders count="2">
    <border><left/><right/><top/><bottom/><diagonal/></border>
    <border>
      <left style="thin"><color rgb="FFD8E0E8"/></left>
      <right style="thin"><color rgb="FFD8E0E8"/></right>
      <top style="thin"><color rgb="FFD8E0E8"/></top>
      <bottom style="thin"><color rgb="FFD8E0E8"/></bottom>
      <diagonal/>
    </border>
  </borders>
  <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
  <cellXfs count="5">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0"/>
    <xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0"/>
    <xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0"/>
  </cellXfs>
</styleSheet>');

        // Calcular larguras aproximadas
        $colCount = max(1, count($headers));
        $maxLens = array_fill(0, $colCount, 14);
        foreach ($headers as $i => $h) {
            $maxLens[$i] = max($maxLens[$i], mb_strlen((string)$h, 'UTF-8') + 4);
        }
        foreach ($rows as $row) {
            foreach ($row as $i => $val) {
                $len = min(55, mb_strlen((string)($val ?? ''), 'UTF-8') + 3);
                if (isset($maxLens[$i]) && $len > $maxLens[$i]) {
                    $maxLens[$i] = $len;
                }
            }
        }

        $colsXml = '<cols>';
        foreach ($maxLens as $i => $w) {
            $idx = $i + 1;
            $colsXml .= '<col min="' . $idx . '" max="' . $idx . '" width="' . $w . '" customWidth="1"/>';
        }
        $colsXml .= '</cols>';

        $sheetRows = [];
        $r = 1;
        $sheetRows[] = self::xmlRow($r++, [$reportTitle], 1);
        $sheetRows[] = self::xmlRow($r++, [$subtitle . ' — Emitido em ' . date('d/m/Y H:i')], 2);
        $r++; // linha em branco
        $sheetRows[] = self::xmlRow($r++, $headers, 3);

        foreach ($rows as $row) {
            $sheetRows[] = self::xmlRow($r++, $row, 0);
        }

        $r++;
        $sheetRows[] = self::xmlRow($r++, ['Aviso LGPD: Relatório gerencial com proteção de dados pessoais (Lei nº 13.709/2018).'], 4);

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  ' . $colsXml . '
  <sheetData>' . implode('', $sheetRows) . '</sheetData>
</worksheet>';

        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $binary = (string)file_get_contents($tmpFile);
        @unlink($tmpFile);
        return $binary;
    }

    /**
     * @param array<int, string|int|float|null> $cells
     */
    private static function xmlRow(int $rowNum, array $cells, int $styleIdx): string
    {
        $out = '<row r="' . $rowNum . '">';
        foreach (array_values($cells) as $colIdx => $value) {
            $ref = self::colLetter($colIdx) . $rowNum;
            if (is_int($value) || is_float($value)) {
                $out .= '<c r="' . $ref . '" s="' . $styleIdx . '"><v>' . $value . '</v></c>';
            } else {
                $str = (string)($value ?? '');
                // Proteção contra Excel Formula Injection (CSV/XLSX injection)
                if ($str !== '' && in_array($str[0], ['=', '+', '-', '@'], true)) {
                    $str = "'" . $str;
                }
                $out .= '<c r="' . $ref . '" t="inlineStr" s="' . $styleIdx . '"><is><t xml:space="preserve">' . self::xmlEsc($str) . '</t></is></c>';
            }
        }
        $out .= '</row>';
        return $out;
    }

    private static function colLetter(int $index): string
    {
        $letter = '';
        $n = $index + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letter = chr(65 + $rem) . $letter;
            $n = intdiv($n - 1, 26);
        }
        return $letter;
    }

    /**
     * @param array<int, string> $headers
     * @param array<int, array<int, string|int|float|null>> $rows
     */
    private static function buildSpreadsheetMl(
        string $sheetTitle,
        string $reportTitle,
        string $subtitle,
        array $headers,
        array $rows
    ): string {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<?mso-application progid="Excel.Sheet"?>' . "\n";
        $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';
        $xml .= '<Worksheet ss:Name="' . self::xmlEsc(mb_substr($sheetTitle, 0, 31, 'UTF-8')) . '"><Table>';
        $xml .= '<Row><Cell><Data ss:Type="String">' . self::xmlEsc($reportTitle) . '</Data></Cell></Row>';
        $xml .= '<Row><Cell><Data ss:Type="String">' . self::xmlEsc($subtitle) . '</Data></Cell></Row>';
        $xml .= '<Row>';
        foreach ($headers as $h) {
            $xml .= '<Cell><Data ss:Type="String">' . self::xmlEsc($h) . '</Data></Cell>';
        }
        $xml .= '</Row>';
        foreach ($rows as $row) {
            $xml .= '<Row>';
            foreach ($row as $v) {
                $s = (string)($v ?? '');
                if ($s !== '' && in_array($s[0], ['=', '+', '-', '@'], true)) {
                    $s = "'" . $s;
                }
                $type = (is_int($v) || is_float($v)) ? 'Number' : 'String';
                $xml .= '<Cell><Data ss:Type="' . $type . '">' . self::xmlEsc($s) . '</Data></Cell>';
            }
            $xml .= '</Row>';
        }
        $xml .= '</Table></Worksheet></Workbook>';
        return $xml;
    }

    private static function xmlEsc(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
