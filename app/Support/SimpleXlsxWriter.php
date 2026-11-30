<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Penulis .xlsx minimal (tanpa dependensi tambahan). Mendukung beberapa sheet,
 * baris judul tebal dengan freeze pane, angka/rupiah sebagai angka, dan lebar kolom otomatis.
 *
 * $writer = new SimpleXlsxWriter;
 * $writer->addSheet('Proposal', ['Kode', 'Dana'], [['PDP-1', 10000000]], moneyColumns: [1]);
 * $path = $writer->save();
 */
class SimpleXlsxWriter
{
    /**
     * @var list<array{name: string, headers: list<string>, rows: list<list<mixed>>, money: list<int>}>
     */
    private array $sheets = [];

    /**
     * @param  list<string>  $headers
     * @param  iterable<list<mixed>>  $rows
     * @param  list<int>  $moneyColumns  indeks kolom (0-based) yang diformat ribuan
     */
    public function addSheet(string $name, array $headers, iterable $rows, array $moneyColumns = []): self
    {
        $name = mb_substr(trim(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $name)), 0, 31) ?: 'Sheet'.(count($this->sheets) + 1);

        $this->sheets[] = [
            'name' => $name,
            'headers' => $headers,
            'rows' => is_array($rows) ? array_values($rows) : iterator_to_array($rows, false),
            'money' => $moneyColumns,
        ];

        return $this;
    }

    /**
     * Simpan ke berkas sementara dan kembalikan path-nya.
     */
    public function save(?string $path = null): string
    {
        if ($this->sheets === []) {
            $this->addSheet('Sheet1', [], []);
        }

        $path ??= tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Tidak dapat membuat berkas {$path}.");
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypes());
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', $this->workbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelations());
        $zip->addFromString('xl/styles.xml', $this->styles());

        foreach ($this->sheets as $index => $sheet) {
            $zip->addFromString('xl/worksheets/sheet'.($index + 1).'.xml', $this->worksheet($sheet));
        }

        $zip->close();

        return $path;
    }

    private function contentTypes(): string
    {
        $sheets = '';
        foreach (array_keys($this->sheets) as $index) {
            $sheets .= '<Override PartName="/xl/worksheets/sheet'.($index + 1).'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$sheets.'</Types>';
    }

    private function workbook(): string
    {
        $sheets = '';
        foreach ($this->sheets as $index => $sheet) {
            $sheets .= '<sheet name="'.$this->escape($sheet['name']).'" sheetId="'.($index + 1).'" r:id="rId'.($index + 1).'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$sheets.'</sheets></workbook>';
    }

    private function workbookRelations(): string
    {
        $relations = '';
        foreach (array_keys($this->sheets) as $index) {
            $relations .= '<Relationship Id="rId'.($index + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.($index + 1).'.xml"/>';
        }
        $relations .= '<Relationship Id="rId'.(count($this->sheets) + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$relations.'</Relationships>';
    }

    /**
     * Gaya: 0 = biasa, 1 = judul tebal berlatar, 2 = angka ribuan, 3 = teks terbungkus.
     */
    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0"/></numFmts>'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFE0E7FF"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left style="thin"><color rgb="FFCBD5E1"/></left><right style="thin"><color rgb="FFCBD5E1"/></right><top style="thin"><color rgb="FFCBD5E1"/></top><bottom style="thin"><color rgb="FFCBD5E1"/></bottom><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="4">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"><alignment vertical="top"/></xf>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"><alignment vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"><alignment vertical="top"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
            .'</cellXfs></styleSheet>';
    }

    /**
     * @param  array{name: string, headers: list<string>, rows: list<list<mixed>>, money: list<int>}  $sheet
     */
    private function worksheet(array $sheet): string
    {
        $widths = [];
        $xmlRows = '';
        $rowNumber = 0;

        foreach ([$sheet['headers'], ...$sheet['rows']] as $row) {
            $rowNumber++;
            $cells = '';

            foreach (array_values($row) as $column => $value) {
                $reference = $this->columnLetter($column).$rowNumber;
                $text = is_scalar($value) ? (string) $value : '';
                $widths[$column] = max($widths[$column] ?? 8, min(60, mb_strlen($text) + 2));

                if ($rowNumber === 1) {
                    $cells .= '<c r="'.$reference.'" t="inlineStr" s="1"><is><t>'.$this->escape($text).'</t></is></c>';
                } elseif ($value === null || $value === '') {
                    $cells .= '<c r="'.$reference.'" s="0"/>';
                } elseif (is_int($value) || is_float($value)) {
                    $style = in_array($column, $sheet['money'], true) ? 2 : 0;
                    $cells .= '<c r="'.$reference.'" s="'.$style.'"><v>'.$value.'</v></c>';
                } else {
                    $style = mb_strlen($text) > 60 ? 3 : 0;
                    $cells .= '<c r="'.$reference.'" t="inlineStr" s="'.$style.'"><is><t xml:space="preserve">'.$this->escape($text).'</t></is></c>';
                }
            }

            $xmlRows .= '<row r="'.$rowNumber.'">'.$cells.'</row>';
        }

        $cols = '';
        foreach ($widths as $column => $width) {
            $cols .= '<col min="'.($column + 1).'" max="'.($column + 1).'" width="'.$width.'" customWidth="1"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .($cols !== '' ? '<cols>'.$cols.'</cols>' : '')
            .'<sheetData>'.$xmlRows.'</sheetData></worksheet>';
    }

    private function columnLetter(int $index): string
    {
        $letter = '';
        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $letter = chr(65 + ($index - 1) % 26).$letter;
        }

        return $letter;
    }

    private function escape(string $value): string
    {
        // Hapus karakter kontrol yang tidak valid di XML.
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value) ?? '';

        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
