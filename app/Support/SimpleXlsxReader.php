<?php

namespace App\Support;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Pembaca .xlsx minimal (tanpa dependensi tambahan) untuk mengambil nilai dan rumus sel.
 * Cukup untuk membaca instrumen TKT; tidak menghitung rumus.
 */
class SimpleXlsxReader
{
    private const MAIN_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * @var list<string>
     */
    private array $sharedStrings = [];

    /**
     * @var array<string, string> [nama sheet => path xml di dalam arsip]
     */
    private array $sheets = [];

    public function __construct(private readonly string $path)
    {
        $zip = $this->open();

        $this->sharedStrings = $this->readSharedStrings($zip);
        $this->sheets = $this->readSheetPaths($zip);

        $zip->close();
    }

    /**
     * @return list<string>
     */
    public function sheetNames(): array
    {
        return array_keys($this->sheets);
    }

    /**
     * Sel sebuah sheet: [nomor baris => [kolom => ['value' => mixed, 'formula' => ?string]]].
     *
     * @return array<int, array<string, array{value: string|float|null, formula: ?string}>>
     */
    public function rows(string $sheetName): array
    {
        if (! isset($this->sheets[$sheetName])) {
            throw new RuntimeException("Sheet \"{$sheetName}\" tidak ditemukan.");
        }

        $zip = $this->open();
        $xml = $this->xml($zip, $this->sheets[$sheetName]);
        $zip->close();

        $rows = [];

        foreach ($xml->sheetData->row as $row) {
            foreach ($row->c as $cell) {
                preg_match('/^([A-Z]+)(\d+)$/', (string) $cell['r'], $match);
                [, $column, $rowNumber] = $match;

                $rows[(int) $rowNumber][$column] = [
                    'value' => $this->cellValue($cell),
                    'formula' => isset($cell->f) && (string) $cell->f !== '' ? '='.(string) $cell->f : null,
                ];
            }
        }

        ksort($rows);

        return $rows;
    }

    private function open(): ZipArchive
    {
        $zip = new ZipArchive;

        if ($zip->open($this->path) !== true) {
            throw new RuntimeException("Berkas \"{$this->path}\" bukan .xlsx yang valid.");
        }

        return $zip;
    }

    private function xml(ZipArchive $zip, string $entry): SimpleXMLElement
    {
        $content = $zip->getFromName($entry);

        if ($content === false) {
            throw new RuntimeException("Bagian \"{$entry}\" tidak ditemukan di dalam berkas.");
        }

        return new SimpleXMLElement($content);
    }

    /**
     * @return list<string>
     */
    private function readSharedStrings(ZipArchive $zip): array
    {
        if ($zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }

        $strings = [];

        foreach ($this->xml($zip, 'xl/sharedStrings.xml')->si as $item) {
            $strings[] = $this->richText($item);
        }

        return $strings;
    }

    /**
     * @return array<string, string>
     */
    private function readSheetPaths(ZipArchive $zip): array
    {
        $targets = [];
        foreach ($this->xml($zip, 'xl/_rels/workbook.xml.rels')->Relationship as $relationship) {
            $targets[(string) $relationship['Id']] = ltrim((string) $relationship['Target'], '/');
        }

        $sheets = [];
        foreach ($this->xml($zip, 'xl/workbook.xml')->sheets->sheet as $sheet) {
            $relationId = (string) $sheet->attributes(self::REL_NS)['id'];
            $target = $targets[$relationId] ?? null;

            if ($target !== null) {
                $sheets[(string) $sheet['name']] = str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
            }
        }

        return $sheets;
    }

    private function cellValue(SimpleXMLElement $cell): string|float|null
    {
        $type = (string) $cell['t'];

        return match ($type) {
            's' => $this->sharedStrings[(int) $cell->v] ?? null,
            'inlineStr' => $this->richText($cell->is),
            'str', 'e' => isset($cell->v) ? (string) $cell->v : null,
            'b' => isset($cell->v) ? (float) $cell->v : null,
            default => isset($cell->v) && (string) $cell->v !== '' ? (float) $cell->v : null,
        };
    }

    private function richText(SimpleXMLElement $item): string
    {
        if (isset($item->t)) {
            return (string) $item->t;
        }

        $text = '';
        foreach ($item->r as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }
}
