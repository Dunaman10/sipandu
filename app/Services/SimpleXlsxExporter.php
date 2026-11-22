<?php

namespace App\Services;

use ZipArchive;

class SimpleXlsxExporter
{
    /**
     * Generate an XLSX file from tabular data and stream it as an HTTP download response.
     *
     * @param string $filename e.g. "Data_Warga_RT03.xlsx"
     * @param string $sheetTitle e.g. "Data Warga"
     * @param array<int, string> $headers e.g. ['No', 'Nama Lengkap', 'NIK']
     * @param array<int, array<int, mixed>> $rows e.g. [[1, 'Ahmad', '327401...']]
     */
    public static function download(string $filename, string $sheetTitle, array $headers, array $rows)
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'xlsx_');
        unlink($tmpFile); // remove 0-byte file to prevent PHP 8.3 deprecation warning

        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal membuat file arsip XLSX.');
        }

        // [Content_Types].xml
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
        $zip->addFromString('[Content_Types].xml', $contentTypes);

        // _rels/.rels
        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
        $zip->addFromString('_rels/.rels', $rootRels);

        // xl/workbook.xml
        $cleanSheetTitle = htmlspecialchars(mb_substr($sheetTitle, 0, 31), ENT_XML1, 'UTF-8');
        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>'
            . '<sheet name="' . $cleanSheetTitle . '" sheetId="1" r:id="rId1"/>'
            . '</sheets>'
            . '</workbook>';
        $zip->addFromString('xl/workbook.xml', $workbook);

        // xl/_rels/workbook.xml.rels
        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);

        // xl/styles.xml
        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2">'
            . '<font><sz val="10"/><name val="Arial"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Arial"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1F2937"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left style="thin"/><right style="thin"/><top style="thin"/><bottom style="thin"/></border>'
            . '</borders>'
            . '<cellStyleXfs count="1">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>'
            . '</cellStyleXfs>'
            . '<cellXfs count="2">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            . '</cellXfs>'
            . '</styleSheet>';
        $zip->addFromString('xl/styles.xml', $styles);

        // xl/worksheets/sheet1.xml
        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetData>';

        $rowIndex = 1;

        // Header row (style index 1 = bold white on dark)
        $sheetXml .= '<row r="' . $rowIndex . '">';
        foreach ($headers as $colIndex => $headerText) {
            $colLetter = self::columnIndexToLetter($colIndex + 1);
            $cellRef = $colLetter . $rowIndex;
            $valEscaped = htmlspecialchars((string) $headerText, ENT_XML1, 'UTF-8');
            $sheetXml .= '<c r="' . $cellRef . '" t="inlineStr" s="1"><is><t>' . $valEscaped . '</t></is></c>';
        }
        $sheetXml .= '</row>';

        // Data rows (style index 0 = normal border)
        foreach ($rows as $row) {
            $rowIndex++;
            $sheetXml .= '<row r="' . $rowIndex . '">';
            $colIndex = 1;
            foreach ($row as $cellVal) {
                $colLetter = self::columnIndexToLetter($colIndex);
                $cellRef = $colLetter . $rowIndex;

                if (is_int($cellVal) || (is_numeric($cellVal) && !preg_match('/^0\d+/', (string) $cellVal) && strlen((string)$cellVal) < 15)) {
                    // numeric cell
                    $sheetXml .= '<c r="' . $cellRef . '" s="0"><v>' . $cellVal . '</v></c>';
                } else {
                    // string cell (NIK, KK, labels)
                    $valEscaped = htmlspecialchars((string) ($cellVal ?? ''), ENT_XML1, 'UTF-8');
                    $sheetXml .= '<c r="' . $cellRef . '" t="inlineStr" s="0"><is><t>' . $valEscaped . '</t></is></c>';
                }
                $colIndex++;
            }
            $sheetXml .= '</row>';
        }

        $sheetXml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);

        $zip->close();

        return response()->download($tmpFile, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-cache, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Generate a multi-sheet or custom styled template XLSX file for Warga Import.
     */
    public static function downloadTemplateWarga(string $filename)
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'xlsx_tpl_');
        unlink($tmpFile);

        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal membuat file template XLSX.');
        }

        // [Content_Types].xml (2 sheets: Form Input Warga & Panduan Pengisian)
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
        $zip->addFromString('[Content_Types].xml', $contentTypes);

        // _rels/.rels
        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
        $zip->addFromString('_rels/.rels', $rootRels);

        // xl/workbook.xml
        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>'
            . '<sheet name="Input Data Warga" sheetId="1" r:id="rId1"/>'
            . '<sheet name="Panduan Pengisian" sheetId="2" r:id="rId2"/>'
            . '</sheets>'
            . '</workbook>';
        $zip->addFromString('xl/workbook.xml', $workbook);

        // xl/_rels/workbook.xml.rels
        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);

        // xl/styles.xml
        // Style 0: Normal data cell (Text format @ so NIK/KK never turn into E+15 scientific notation)
        // Style 1: Main Header (Blue Brand #2563EB, Bold White)
        // Style 2: Sub-header hint row (Light Blue #EFF6FF, Italic Gray)
        // Style 3: Title Banner (Bold 12pt)
        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1">'
            . '<numFmt numFmtId="164" formatCode="@"/>'
            . '</numFmts>'
            . '<fonts count="4">'
            . '<font><sz val="10"/><name val="Arial"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Arial"/></font>'
            . '<font><i/><sz val="9"/><color rgb="FF1E40AF"/><name val="Arial"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FF111827"/><name val="Arial"/></font>'
            . '</fonts>'
            . '<fills count="4">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF2563EB"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFDBEAFE"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left style="thin"/><right style="thin"/><top style="thin"/><bottom style="thin"/></border>'
            . '</borders>'
            . '<cellStyleXfs count="1">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>'
            . '</cellStyleXfs>'
            . '<cellXfs count="4">'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>'
            . '<xf numFmtId="164" fontId="1" fillId="2" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1"/>'
            . '<xf numFmtId="164" fontId="2" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1"/>'
            . '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '</cellXfs>'
            . '</styleSheet>';
        $zip->addFromString('xl/styles.xml', $styles);

        $headers = [
            'NIK (16 Digit) *',
            'No. KK (16 Digit) *',
            'Nama Lengkap *',
            'Hubungan Keluarga *',
            'Jenis Kelamin (L/P) *',
            'Agama *',
            'Tempat Lahir',
            'Tanggal Lahir (YYYY-MM-DD) *',
            'Alamat Blok / Rumah *',
            'Status KTP (Ada/Belum) *',
            'Pekerjaan (Khusus Kepala KK)',
            'Penghasilan Rp (Khusus Kepala KK)',
            'Status Rumah (Khusus Kepala KK)',
            'Keterangan / Hubungan KK',
        ];

        $hints = [
            'Wajib 16 angka',
            'Wajib 16 angka',
            'Sesuai KTP/KK',
            'Kepala Keluarga / Istri / Anak / Lainnya',
            'Isi L atau P',
            'Islam / Kristen Protestan / Katolik / Hindu / Buddha / Konghucu',
            'Contoh: Tangerang',
            'Contoh: 1985-04-20 atau 20/04/1985',
            'Contoh: Blok A1 No. 05',
            'Isi Ada atau Belum',
            'Selain Kepala KK boleh dikosongkan',
            'Angka saja tanpa titik (Contoh: 3500000). Selain Kepala KK kosongkan',
            'Milik Sendiri / Sewa Kontrak / Menumpang',
            'Contoh: Istri dari Bpk. Hendra (Boleh kosong)',
        ];

        $exampleRows = [
            [
                '3274011504850091',
                '3274011508100099',
                'CONTOH: Hendra Wijaya (Hapus/Ganti baris contoh ini)',
                'Kepala Keluarga',
                'L',
                'Islam',
                'Tangerang',
                '1985-04-15',
                'Blok A3 No. 12',
                'Ada',
                'Karyawan Swasta',
                '4500000',
                'Milik Sendiri',
                'Kepala keluarga (Contoh pengisian)',
            ],
            [
                '3274015008880092',
                '3274011508100099',
                'CONTOH: Lestari Putri (Hapus/Ganti baris contoh ini)',
                'Istri',
                'P',
                'Islam',
                'Jakarta',
                '1988-08-10',
                'Blok A3 No. 12',
                'Ada',
                '',
                '',
                '',
                'Istri dari Hendra Wijaya',
            ],
            [
                '3274011201150093',
                '3274011508100099',
                'CONTOH: Raffi Wijaya (Hapus/Ganti baris contoh ini)',
                'Anak',
                'L',
                'Islam',
                'Tangerang Selatan',
                '2015-01-12',
                'Blok A3 No. 12',
                'Belum',
                '',
                '',
                '',
                'Anak pertama dari Hendra Wijaya',
            ],
        ];

        // Build Sheet 1 XML with custom column widths so it looks neat right when opened
        $sheet1Xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<cols>'
            . '<col min="1" max="2" width="22" customWidth="1"/>'
            . '<col min="3" max="3" width="32" customWidth="1"/>'
            . '<col min="4" max="4" width="24" customWidth="1"/>'
            . '<col min="5" max="6" width="20" customWidth="1"/>'
            . '<col min="7" max="8" width="26" customWidth="1"/>'
            . '<col min="9" max="10" width="24" customWidth="1"/>'
            . '<col min="11" max="13" width="30" customWidth="1"/>'
            . '<col min="14" max="14" width="35" customWidth="1"/>'
            . '</cols>'
            . '<sheetData>';

        // Row 1: Headers (Style 1)
        $sheet1Xml .= '<row r="1">';
        foreach ($headers as $idx => $hText) {
            $colLetter = self::columnIndexToLetter($idx + 1);
            $sheet1Xml .= '<c r="' . $colLetter . '1" t="inlineStr" s="1"><is><t>' . htmlspecialchars($hText, ENT_XML1, 'UTF-8') . '</t></is></c>';
        }
        $sheet1Xml .= '</row>';

        // Row 2: Hints (Style 2)
        $sheet1Xml .= '<row r="2">';
        foreach ($hints as $idx => $hintText) {
            $colLetter = self::columnIndexToLetter($idx + 1);
            $sheet1Xml .= '<c r="' . $colLetter . '2" t="inlineStr" s="2"><is><t>' . htmlspecialchars($hintText, ENT_XML1, 'UTF-8') . '</t></is></c>';
        }
        $sheet1Xml .= '</row>';

        // Row 3..5: Example rows (Style 0 - Text format)
        $rNum = 2;
        foreach ($exampleRows as $exRow) {
            $rNum++;
            $sheet1Xml .= '<row r="' . $rNum . '">';
            foreach ($exRow as $idx => $val) {
                $colLetter = self::columnIndexToLetter($idx + 1);
                $sheet1Xml .= '<c r="' . $colLetter . $rNum . '" t="inlineStr" s="0"><is><t>' . htmlspecialchars($val, ENT_XML1, 'UTF-8') . '</t></is></c>';
            }
            $sheet1Xml .= '</row>';
        }

        // Pre-format 30 blank rows with Style 0 (@ text format) so user typing 16-digit NIK doesn't get scientific notation
        for ($blank = 1; $blank <= 30; $blank++) {
            $rNum++;
            $sheet1Xml .= '<row r="' . $rNum . '">';
            for ($c = 1; $c <= count($headers); $c++) {
                $colLetter = self::columnIndexToLetter($c);
                $sheet1Xml .= '<c r="' . $colLetter . $rNum . '" t="inlineStr" s="0"><is><t></t></is></c>';
            }
            $sheet1Xml .= '</row>';
        }

        $sheet1Xml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet1Xml);

        // Build Sheet 2: Panduan Pengisian Singkat & Jelas untuk Orang Awam
        $guideRows = [
            ['PANDUAN MUDAH PENGISIAN TEMPLATE IMPORT DATA WARGA RT 03'],
            [''],
            ['1. ATURAN UMUM'],
            ['- Isi data warga pada tab sheet pertama bernama "Input Data Warga" mulai dari Baris ke-3.'],
            ['- Baris CONTOH (Hendra Wijaya, Lestari Putri, Raffi Wijaya) boleh dihapus atau langsung ditimpa dengan data warga asli.'],
            ['- Urutan pengisian dalam 1 Kartu Keluarga (KK): Pastikan baris "Kepala Keluarga" ditulis terlebih dahulu sebelum Istri / Anak.'],
            [''],
            ['2. PENJELASAN KOLOM WAJIB (TANDA *)'],
            ['- NIK (16 Digit): Masukkan 16 angka NIK tanpa spasi.'],
            ['- No. KK (16 Digit): Masukkan 16 angka Nomor Kartu Keluarga tanpa spasi.'],
            ['- Hubungan Keluarga: Pilih salah satu -> Kepala Keluarga, Istri, Anak, atau Lainnya.'],
            ['- Jenis Kelamin: Ketik L (untuk Laki-laki) atau P (untuk Perempuan).'],
            ['- Tanggal Lahir: Format Tahun-Bulan-Tanggal (contoh: 1985-04-15) atau Tanggal/Bulan/Tahun (contoh: 15/04/1985).'],
            ['- Status KTP: Ketik Ada (jika sudah punya KTP) atau Belum (jika anak-anak/belum punya KTP).'],
            [''],
            ['3. KHUSUS ANGGOTA KELUARGA (ISTRI / ANAK / LAINNYA)'],
            ['- Kolom Pekerjaan, Penghasilan Bulanan (Rp), dan Status Rumah TIDAK PERLU DIISI untuk Istri / Anak.'],
            ['- Sistem akan otomatis mengambil patokan Skor Ekonomi & Status Rumah dari Kepala Keluarga pada Nomor KK yang sama.'],
            ['- Jika kolom Keterangan dikosongkan, sistem otomatis mengisi: "Istri dari [Nama Kepala KK]" atau "Anak dari [Nama Kepala KK]".'],
        ];

        $sheet2Xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<cols><col min="1" max="1" width="110" customWidth="1"/></cols>'
            . '<sheetData>';
        foreach ($guideRows as $gIdx => $gRow) {
            $r = $gIdx + 1;
            $style = in_array($r, [1, 3, 8, 16]) ? '3' : '0';
            $text = htmlspecialchars($gRow[0] ?? '', ENT_XML1, 'UTF-8');
            $sheet2Xml .= '<row r="' . $r . '"><c r="A' . $r . '" t="inlineStr" s="' . $style . '"><is><t>' . $text . '</t></is></c></row>';
        }
        $sheet2Xml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet2.xml', $sheet2Xml);

        $zip->close();

        return response()->download($tmpFile, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-cache, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Convert 1-based column index to letter (1 -> A, 27 -> AA, etc.)
     */
    private static function columnIndexToLetter(int $colIndex): string
    {
        $letter = '';
        while ($colIndex > 0) {
            $mod = ($colIndex - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $colIndex = (int) (($colIndex - $mod) / 26);
        }
        return $letter;
    }
}

