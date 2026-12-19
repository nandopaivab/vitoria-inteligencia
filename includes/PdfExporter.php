<?php
declare(strict_types=1);

/**
 * Gerador leve de relatórios PDF 1.4 em PHP puro (sem dependências externas / Composer).
 * Compatível com qualquer hospedagem compartilhada Plesk com PHP 8.2+.
 * Suporta caracteres acentuados em português via WinAnsiEncoding, paginação automática e tabelas.
 */
final class PdfExporter
{
    private float $pageW;
    private float $pageH;
    private float $marginL = 36.0;
    private float $marginR = 36.0;
    private float $marginT = 42.0;
    private float $marginB = 46.0;

    /** @var array<int, string> */
    private array $pages = [];
    private string $currentStream = '';
    private float $cursorY = 0.0;

    private string $title = '';
    private string $subtitle = '';
    private string $institution = '';
    private string $footerNote = 'Documento gerencial protegido — dados pessoais minimizados conforme LGPD (Lei nº 13.709/2018).';

    public function __construct(string $orientation = 'L')
    {
        // A4 em pontos (595.28 x 841.89)
        if (strtoupper($orientation) === 'P') {
            $this->pageW = 595.28;
            $this->pageH = 841.89;
        } else {
            $this->pageW = 841.89;
            $this->pageH = 595.28;
        }
    }

    public function setMetadata(string $institution, string $title, string $subtitle = ''): void
    {
        $this->institution = $institution;
        $this->title = $title;
        $this->subtitle = $subtitle;
    }

    /**
     * Gera o conteúdo binário de um relatório tabular completo.
     *
     * @param array<int, string> $headers
     * @param array<int, array<int, string>> $rows
     * @param array<int, float> $colWeights Proporções das colunas (opcional)
     * @param array<string, string> $summaryItems KPIs de resumo no topo
     */
    public function buildTableReport(array $headers, array $rows, array $colWeights = [], array $summaryItems = []): string
    {
        $this->pages = [];
        $this->startNewPage();

        // Resumo executivo (se houver)
        if (!empty($summaryItems)) {
            $usableW = $this->pageW - $this->marginL - $this->marginR;
            $count = count($summaryItems);
            $boxW = ($usableW - (8 * ($count - 1))) / max(1, $count);
            $boxH = 38.0;
            $x = $this->marginL;

            foreach ($summaryItems as $label => $value) {
                $this->drawRect($x, $this->cursorY, $boxW, $boxH, [0.95, 0.96, 0.98], [0.82, 0.85, 0.90]);
                $this->drawText($x + 8, $this->cursorY + 13, $this->truncate($label, $boxW - 14, 7.5), 7.5, 'F1', [0.35, 0.42, 0.50]);
                $this->drawText($x + 8, $this->cursorY + 28, $this->truncate($value, $boxW - 14, 12.0), 12.0, 'F2', [0.06, 0.16, 0.26]);
                $x += $boxW + 8;
            }
            $this->cursorY += $boxH + 14;
        }

        // Cálculo de larguras das colunas
        $usableW = $this->pageW - $this->marginL - $this->marginR;
        $numCols = count($headers);
        if (empty($colWeights) || count($colWeights) !== $numCols) {
            $colWeights = array_fill(0, max(1, $numCols), 1.0);
        }
        $sumW = array_sum($colWeights) ?: 1.0;
        $colWidths = array_map(static fn(float $w): float => ($w / $sumW) * $usableW, $colWeights);

        $this->drawTableHeader($headers, $colWidths);

        if (empty($rows)) {
            $this->drawRect($this->marginL, $this->cursorY, $usableW, 24.0, [0.99, 0.99, 0.99], [0.88, 0.90, 0.93]);
            $this->drawText($this->marginL + 10, $this->cursorY + 15, 'Nenhum registro encontrado para os filtros aplicados.', 9.0, 'F1', [0.40, 0.45, 0.52]);
            $this->cursorY += 24.0;
        } else {
            $rowIdx = 0;
            foreach ($rows as $row) {
                $cellsLines = [];
                $maxLines = 1;
                foreach ($colWidths as $i => $cw) {
                    $txt = (string)($row[$i] ?? '');
                    $wrapped = $this->wrapText($txt, $cw - 10, 8.0);
                    $cellsLines[$i] = $wrapped;
                    if (count($wrapped) > $maxLines) {
                        $maxLines = count($wrapped);
                    }
                }
                $lineH = 11.0;
                $rowH = max(19.0, ($maxLines * $lineH) + 8.0);

                if ($this->cursorY + $rowH > ($this->pageH - $this->marginB)) {
                    $this->finishCurrentPage();
                    $this->startNewPage();
                    $this->drawTableHeader($headers, $colWidths);
                }

                $fill = ($rowIdx % 2 === 1) ? [0.97, 0.98, 0.99] : [1.0, 1.0, 1.0];
                $x = $this->marginL;
                $this->drawRect($x, $this->cursorY, $usableW, $rowH, $fill, [0.87, 0.89, 0.92]);

                foreach ($colWidths as $i => $cw) {
                    $yText = $this->cursorY + 12.0;
                    foreach ($cellsLines[$i] as $ln) {
                        $this->drawText($x + 5, $yText, $ln, 8.0, 'F1', [0.12, 0.16, 0.22]);
                        $yText += $lineH;
                    }
                    $x += $cw;
                }

                $this->cursorY += $rowH;
                $rowIdx++;
            }
        }

        $this->finishCurrentPage();
        return $this->compilePdf();
    }

    public function outputDownload(string $filename, string $binaryPdf): never
    {
        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) ?: 'relatorio.pdf';
        if (!str_ends_with(strtolower($safeName), '.pdf')) {
            $safeName .= '.pdf';
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Content-Length: ' . strlen($binaryPdf));
        header('Cache-Control: private, max-age=0, must-revalidate');
        echo $binaryPdf;
        exit;
    }

    private function startNewPage(): void
    {
        $this->currentStream = '';
        $usableW = $this->pageW - $this->marginL - $this->marginR;

        // Faixa institucional superior
        $this->drawRect($this->marginL, 26.0, $usableW, 44.0, [0.06, 0.16, 0.26], null);
        $this->drawText($this->marginL + 12, 43.0, $this->institution ?: 'SGT — Gestão Territorial e Administrativa', 10.5, 'F2', [1.0, 1.0, 1.0]);
        $this->drawText($this->marginL + 12, 58.0, $this->title, 12.5, 'F2', [0.85, 0.96, 0.92]);

        $dateStr = 'Emitido em ' . date('d/m/Y H:i');
        $dateW = $this->estimateWidth($dateStr, 8.0);
        $this->drawText($this->pageW - $this->marginR - $dateW - 10, 44.0, $dateStr, 8.0, 'F1', [0.80, 0.86, 0.92]);

        $this->cursorY = 78.0;
        if ($this->subtitle !== '') {
            $this->drawText($this->marginL, $this->cursorY + 6, $this->subtitle, 8.5, 'F1', [0.35, 0.42, 0.50]);
            $this->cursorY += 18.0;
        }
    }

    /**
     * @param array<int, string> $headers
     * @param array<int, float> $colWidths
     */
    private function drawTableHeader(array $headers, array $colWidths): void
    {
        $usableW = array_sum($colWidths);
        $h = 22.0;
        $this->drawRect($this->marginL, $this->cursorY, $usableW, $h, [0.05, 0.49, 0.40], null);
        $x = $this->marginL;
        foreach ($headers as $i => $hdr) {
            $cw = $colWidths[$i] ?? 80.0;
            $this->drawText($x + 5, $this->cursorY + 14.0, $this->truncate($hdr, $cw - 10, 8.5), 8.5, 'F2', [1.0, 1.0, 1.0]);
            $x += $cw;
        }
        $this->cursorY += $h;
    }

    private function finishCurrentPage(): void
    {
        $this->pages[] = $this->currentStream;
        $this->currentStream = '';
    }

    /**
     * @param array<int, float>|null $fillRgb
     * @param array<int, float>|null $strokeRgb
     */
    private function drawRect(float $x, float $topY, float $w, float $h, ?array $fillRgb, ?array $strokeRgb): void
    {
        $pdfY = $this->pageH - $topY - $h;
        $cmd = "q\n";
        if ($fillRgb !== null) {
            $cmd .= sprintf("%.3F %.3F %.3F rg\n", $fillRgb[0], $fillRgb[1], $fillRgb[2]);
        }
        if ($strokeRgb !== null) {
            $cmd .= sprintf("%.3F %.3F %.3F RG 0.5 w\n", $strokeRgb[0], $strokeRgb[1], $strokeRgb[2]);
        }
        $op = ($fillRgb !== null && $strokeRgb !== null) ? 'B' : ($fillRgb !== null ? 'f' : 'S');
        $cmd .= sprintf("%.2F %.2F %.2F %.2F re %s\nQ\n", $x, $pdfY, $w, $h, $op);
        $this->currentStream .= $cmd;
    }

    /**
     * @param array<int, float> $rgb
     */
    private function drawText(float $x, float $topY, string $text, float $fontSize, string $fontRef, array $rgb): void
    {
        $pdfY = $this->pageH - $topY;
        $encoded = $this->escapePdfText($this->utf8ToWinAnsi($text));
        $this->currentStream .= sprintf(
            "BT %.3F %.3F %.3F rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n",
            $rgb[0],
            $rgb[1],
            $rgb[2],
            $fontRef,
            $fontSize,
            $x,
            $pdfY,
            $encoded
        );
    }

    private function estimateWidth(string $text, float $fontSize): float
    {
        return mb_strlen($text, 'UTF-8') * ($fontSize * 0.50);
    }

    private function truncate(string $text, float $maxWidth, float $fontSize): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');
        $maxChars = max(4, (int)floor($maxWidth / ($fontSize * 0.52)));
        if (mb_strlen($text, 'UTF-8') <= $maxChars) {
            return $text;
        }
        return mb_substr($text, 0, $maxChars - 1, 'UTF-8') . '…';
    }

    /**
     * @return array<int, string>
     */
    private function wrapText(string $text, float $maxWidth, float $fontSize): array
    {
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');
        if ($text === '') {
            return ['—'];
        }
        $maxChars = max(6, (int)floor($maxWidth / ($fontSize * 0.52)));
        $words = explode(' ', $text);
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            if (mb_strlen($word, 'UTF-8') > $maxChars) {
                if ($current !== '') {
                    $lines[] = $current;
                    $current = '';
                }
                while (mb_strlen($word, 'UTF-8') > $maxChars) {
                    $lines[] = mb_substr($word, 0, $maxChars, 'UTF-8');
                    $word = mb_substr($word, $maxChars, null, 'UTF-8');
                }
                $current = $word;
                continue;
            }
            $candidate = $current === '' ? $word : ($current . ' ' . $word);
            if (mb_strlen($candidate, 'UTF-8') <= $maxChars) {
                $current = $candidate;
            } else {
                $lines[] = $current;
                $current = $word;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }
        return array_slice($lines, 0, 6);
    }

    private function utf8ToWinAnsi(string $text): string
    {
        if (function_exists('iconv')) {
            $conv = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
            if ($conv !== false) {
                return $conv;
            }
        }
        if (function_exists('mb_convert_encoding')) {
            return (string)mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
        }
        return preg_replace('/[^\x20-\x7E]/', '?', $text) ?? $text;
    }

    private function escapePdfText(string $raw): string
    {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $raw);
    }

    private function compilePdf(): string
    {
        $totalPages = count($this->pages);
        $objects = [];

        // 1: Catalog, 2: Pages, 3: Helvetica, 4: Helvetica-Bold
        $objects[1] = '';
        $objects[2] = '';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        $pageObjIds = [];
        $nextId = 5;

        foreach ($this->pages as $idx => $stream) {
            $pageNum = $idx + 1;
            $footerY = $this->pageH - 22.0;

            // Adiciona rodapé institucional e numeração de página
            $footerStream = $stream;
            $lineY = 34.0;
            $footerStream .= sprintf(
                "q 0.82 0.85 0.90 RG 0.5 w %.2F %.2F m %.2F %.2F l S Q\n",
                $this->marginL,
                $lineY,
                $this->pageW - $this->marginR,
                $lineY
            );
            $noteEsc = $this->escapePdfText($this->utf8ToWinAnsi($this->footerNote));
            $pageLabel = $this->escapePdfText($this->utf8ToWinAnsi("Página {$pageNum} de {$totalPages}"));
            $footerStream .= sprintf(
                "BT 0.42 0.48 0.55 rg /F1 7.5 Tf %.2F %.2F Td (%s) Tj ET\n",
                $this->marginL,
                20.0,
                $noteEsc
            );
            $footerStream .= sprintf(
                "BT 0.42 0.48 0.55 rg /F1 7.5 Tf %.2F %.2F Td (%s) Tj ET\n",
                $this->pageW - $this->marginR - 72.0,
                20.0,
                $pageLabel
            );

            $contentId = $nextId++;
            $pageId = $nextId++;
            $pageObjIds[] = $pageId;

            $objects[$contentId] = "<< /Length " . strlen($footerStream) . " >>\nstream\n" . $footerStream . "\nendstream";
            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                $this->pageW,
                $this->pageH,
                $contentId
            );
        }

        $kids = implode(' ', array_map(static fn(int $id): string => "{$id} 0 R", $pageObjIds));
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = "<< /Type /Pages /Kids [{$kids}] /Count {$totalPages} >>";

        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefPos = strlen($pdf);
        $countObj = count($objects) + 1;
        $pdf .= "xref\n0 {$countObj}\n0000000000 65535 f \n";
        for ($i = 1; $i < $countObj; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }

        $pdf .= "trailer\n<< /Size {$countObj} /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";
        return $pdf;
    }
}
