<?php

namespace App\Services;

use ZipArchive;

class SimpleXlsxImporter
{
    /**
     * Parse an uploaded .xlsx or .csv file into an array of rows (each row is a 0-indexed array of cell strings).
     *
     * @param string $filePath
     * @param string|null $extension
     * @return array<int, array<int, string>>
     */
    public static function parse(string $filePath, ?string $extension = null): array
    {
        $ext = strtolower($extension ?? pathinfo($filePath, PATHINFO_EXTENSION));

        if ($ext === 'csv' || $ext === 'txt') {
            return self::parseCsv($filePath);
        }

        return self::parseXlsx($filePath);
    }

    private static function parseCsv(string $filePath): array
    {
        $rows = [];
        if (($handle = fopen($filePath, 'r')) !== false) {
            // Detect delimiter (; or ,)
            $firstLine = fgets($handle);
            rewind($handle);
            $delimiter = (substr_count((string) $firstLine, ';') > substr_count((string) $firstLine, ',')) ? ';' : ',';

            while (($data = fgetcsv($handle, 0, $delimiter)) !== false) {
                // Remove UTF-8 BOM from first cell if present
                if (! empty($data) && isset($data[0])) {
                    $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $data[0]);
                }
                $rows[] = array_map(fn ($v) => trim((string) $v), $data);
            }
            fclose($handle);
        }

        return $rows;
    }

    private static function parseXlsx(string $filePath): array
    {
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new \RuntimeException('File Excel (.xlsx) tidak valid atau rusak.');
        }

        // 1. Load sharedStrings.xml if present (Excel uses sharedStrings when saving)
        $sharedStrings = [];
        $sharedStringsXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedStringsXml !== false) {
            $ssDoc = @simplexml_load_string($sharedStringsXml);
            if ($ssDoc !== false) {
                foreach ($ssDoc->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } elseif (isset($si->r)) {
                        $text = '';
                        foreach ($si->r as $run) {
                            $text .= (string) $run->t;
                        }
                        $sharedStrings[] = $text;
                    } else {
                        $sharedStrings[] = '';
                    }
                }
            }
        }

        // 2. Load first worksheet (xl/worksheets/sheet1.xml)
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if ($sheetXml === false) {
            throw new \RuntimeException('Sheet utama (sheet1) tidak ditemukan di dalam file Excel.');
        }

        $sheetDoc = @simplexml_load_string($sheetXml);
        if ($sheetDoc === false || ! isset($sheetDoc->sheetData)) {
            throw new \RuntimeException('Struktur XML di dalam file Excel tidak dapat dibaca.');
        }

        $rows = [];
        foreach ($sheetDoc->sheetData->row as $row) {
            $rowCells = [];
            $maxColIndex = 0;

            foreach ($row->c as $c) {
                $cellRef = (string) $c['r']; // e.g., A1, B2
                $colLetters = preg_replace('/[0-9]+/', '', $cellRef);
                $colIdx = self::columnLetterToIndex($colLetters); // 0-based
                $maxColIndex = max($maxColIndex, $colIdx);

                $type = (string) $c['t'];
                $val = '';

                if ($type === 's') {
                    // Shared string index
                    $ssIdx = (int) $c->v;
                    $val = $sharedStrings[$ssIdx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $val = isset($c->is->t) ? (string) $c->is->t : '';
                } else {
                    $val = isset($c->v) ? (string) $c->v : '';
                }

                $rowCells[$colIdx] = trim($val);
            }

            if (! empty($rowCells)) {
                $normalizedRow = [];
                for ($i = 0; $i <= max($maxColIndex, 12); $i++) {
                    $normalizedRow[$i] = $rowCells[$i] ?? '';
                }
                $rows[] = $normalizedRow;
            }
        }

        return $rows;
    }

    private static function columnLetterToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $len = strlen($letters);
        $index = 0;
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - 64);
        }

        return max(0, $index - 1);
    }
}
