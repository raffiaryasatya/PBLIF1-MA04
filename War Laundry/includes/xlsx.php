<?php
/*
 * ==========================================================================
 * Pembuat file Excel (.xlsx) sederhana TANPA library luar.
 * ==========================================================================
 * File .xlsx sebenarnya adalah file ZIP berisi beberapa file XML
 * (standar Office Open XML). Kelas ini menulis XML-XML itu sebagai teks,
 * lalu membungkusnya dengan ZipArchive (bawaan PHP, extension=zip).
 *
 * Isi ZIP yang dibuat:
 *   [Content_Types].xml          daftar jenis setiap file di dalam ZIP
 *   _rels/.rels                  "pintu masuk": menunjuk ke xl/workbook.xml
 *   xl/workbook.xml              daftar nama sheet
 *   xl/_rels/workbook.xml.rels   menghubungkan tiap sheet ke file worksheet-nya
 *   xl/styles.xml                gaya sel: font tebal, warna latar, format Rupiah/tanggal
 *   xl/worksheets/sheetN.xml     isi tiap sheet (baris dan sel)
 *
 * Cara pakai:
 *   $x = new XlsxSederhana();
 *   $x->tambahSheet('Ringkasan', [
 *       [['v' => 'Judul', 's' => 'judul']],
 *       ['Total pemasukan', ['v' => 176000, 's' => 'rupiah']],
 *   ], [30, 18]);                       // lebar kolom (opsional)
 *   $x->simpan('C:/temp/laporan.xlsx');
 *
 * Setiap sel boleh berupa:
 *   - string / int / float biasa  -> teks atau angka tanpa format khusus
 *   - null                        -> sel kosong
 *   - ['v' => nilai, 's' => gaya] -> nilai dengan gaya (lihat konstanta GAYA)
 * Gaya angka (rupiah, kg, angka, tanggal...) SELALU disimpan sebagai angka,
 * sehingga di Excel bisa dijumlah (SUM) dan diurutkan.
 */

class XlsxSederhana
{
    /*
     * Nama gaya => nomor urut di <cellXfs> pada styles.xml.
     * Urutan ini HARUS sama dengan urutan <xf> di method stylesXml().
     */
    const GAYA = [
        'biasa'          => 0,
        'judul'          => 1,  // teks tebal besar
        'header'         => 2,  // judul kolom tabel: tebal + latar biru lembut + garis
        'tebal'          => 3,
        'rupiah'         => 4,  // "Rp"#,##0
        'kg'             => 5,  // #,##0.00
        'angka'          => 6,  // #,##0
        'tanggal'        => 7,  // dd/mm/yyyy
        'tanggal_jam'    => 8,  // dd/mm/yyyy hh:mm
        'total'          => 9,  // teks baris total: tebal + latar abu lembut
        'total_rupiah'   => 10,
        'total_kg'       => 11,
        'total_angka'    => 12,
        'miring'         => 13, // catatan kecil abu-abu
    ];

    /** Gaya yang nilainya angka (bukan teks). */
    const GAYA_ANGKA = ['rupiah', 'kg', 'angka', 'tanggal', 'tanggal_jam',
                        'total_rupiah', 'total_kg', 'total_angka'];

    /** @var array<int, array{nama:string, baris:array, lebar:array}> */
    private $sheets = [];

    /* ------------------------------------------------------------ API publik */

    /** Tambah satu sheet. $baris = array of array sel, $lebar = lebar kolom A, B, C... */
    public function tambahSheet(string $nama, array $baris, array $lebar = []): void
    {
        $this->sheets[] = ['nama' => $this->namaSheetAman($nama), 'baris' => $baris, 'lebar' => $lebar];
    }

    /** Tulis file .xlsx ke $path. Melempar RuntimeException bila gagal. */
    public function simpan(string $path): void
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('Ekstensi zip PHP belum aktif.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('File Excel tidak bisa dibuat.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $zip->addFromString('_rels/.rels', $this->relsXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        foreach ($this->sheets as $i => $sheet) {
            $zip->addFromString('xl/worksheets/sheet' . ($i + 1) . '.xml', $this->sheetXml($sheet));
        }
        $zip->close();
    }

    /**
     * Ubah tanggal "2026-12-14" atau "2026-12-14 08:30:00" menjadi nomor seri tanggal Excel.
     * Excel menyimpan tanggal sebagai jumlah hari sejak 30 Desember 1899
     * (bagian desimal = jam). 25569 = nomor seri untuk 1 Januari 1970.
     */
    public static function tanggalExcel(string $tanggal): float
    {
        $t = new DateTimeImmutable($tanggal, new DateTimeZone('UTC'));   // UTC agar jam tidak bergeser
        return round($t->getTimestamp() / 86400 + 25569, 6);
    }

    /* ----------------------------------------------------- Bantuan umum */

    /** Escape teks untuk XML (&, <, >, ", ') dan buang karakter kontrol yang dilarang XML. */
    private function esc($teks): string
    {
        $teks = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', (string) $teks) ?? '';
        return htmlspecialchars($teks, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /** Nomor kolom ke huruf: 1 => A, 26 => Z, 27 => AA. */
    private function hurufKolom(int $n): string
    {
        $huruf = '';
        while ($n > 0) {
            $sisa  = ($n - 1) % 26;
            $huruf = chr(65 + $sisa) . $huruf;
            $n     = intdiv($n - 1, 26);
        }
        return $huruf;
    }

    /** Nama sheet Excel: maks. 31 karakter dan tanpa \ / ? * [ ] : */
    private function namaSheetAman(string $nama): string
    {
        $nama = trim(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $nama));
        return mb_substr($nama === '' ? 'Sheet' : $nama, 0, 31);
    }

    /** Angka ke teks XML dengan titik desimal (tidak terpengaruh locale). */
    private function teksAngka($n): string
    {
        if (is_int($n)) {
            return (string) $n;
        }
        $teks = rtrim(rtrim(number_format((float) $n, 6, '.', ''), '0'), '.');
        return $teks === '' || $teks === '-0' ? '0' : $teks;
    }

    /* ----------------------------------------------------- Bagian-bagian XML */

    private function contentTypesXml(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        foreach ($this->sheets as $i => $_) {
            $xml .= '<Override PartName="/xl/worksheets/sheet' . ($i + 1) . '.xml" '
                . 'ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        return $xml . '</Types>';
    }

    private function relsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function workbookXml(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
        foreach ($this->sheets as $i => $sheet) {
            $no = $i + 1;
            $xml .= '<sheet name="' . $this->esc($sheet['nama']) . '" sheetId="' . $no . '" r:id="rId' . $no . '"/>';
        }
        return $xml . '</sheets></workbook>';
    }

    private function workbookRelsXml(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        foreach ($this->sheets as $i => $_) {
            $no = $i + 1;
            $xml .= '<Relationship Id="rId' . $no . '" '
                . 'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" '
                . 'Target="worksheets/sheet' . $no . '.xml"/>';
        }
        // styles.xml mendapat Id setelah semua sheet
        $xml .= '<Relationship Id="rId' . (count($this->sheets) + 1) . '" '
            . 'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        return $xml . '</Relationships>';
    }

    /**
     * Gaya sel. Excel menyusun gaya dari beberapa daftar:
     *   numFmts : format angka buatan sendiri (Id mulai 164)
     *   fonts   : 0 biasa, 1 tebal, 2 tebal besar, 3 miring abu-abu
     *   fills   : 0 & 1 wajib ada (none, gray125), 2 biru lembut, 3 abu lembut
     *   borders : 0 tanpa garis, 1 garis tipis di semua sisi
     *   cellXfs : kombinasi di atas; urutannya = konstanta GAYA
     */
    private function stylesXml(): string
    {
        // xf(numFmtId, fontId, fillId, borderId)
        $xf = function (int $fmt, int $font, int $fill, int $border): string {
            return '<xf numFmtId="' . $fmt . '" fontId="' . $font . '" fillId="' . $fill . '" borderId="' . $border . '" xfId="0"'
                . ($fmt ? ' applyNumberFormat="1"' : '') . ($font ? ' applyFont="1"' : '')
                . ($fill ? ' applyFill="1"' : '') . ($border ? ' applyBorder="1"' : '') . '/>';
        };

        $cellXfs = [
            $xf(0, 0, 0, 0),     // 0 biasa
            $xf(0, 2, 0, 0),     // 1 judul
            $xf(0, 1, 2, 1),     // 2 header tabel
            $xf(0, 1, 0, 0),     // 3 tebal
            $xf(164, 0, 0, 0),   // 4 rupiah
            $xf(165, 0, 0, 0),   // 5 kg (2 desimal)
            $xf(3, 0, 0, 0),     // 6 angka bulat (format bawaan 3 = #,##0)
            $xf(166, 0, 0, 0),   // 7 tanggal
            $xf(167, 0, 0, 0),   // 8 tanggal + jam
            $xf(0, 1, 3, 1),     // 9 total (teks)
            $xf(164, 1, 3, 1),   // 10 total rupiah
            $xf(165, 1, 3, 1),   // 11 total kg
            $xf(3, 1, 3, 1),     // 12 total angka
            $xf(0, 3, 0, 0),     // 13 miring
        ];

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="4">'
            . '<numFmt numFmtId="164" formatCode="&quot;Rp&quot;#,##0"/>'
            . '<numFmt numFmtId="165" formatCode="#,##0.00"/>'
            . '<numFmt numFmtId="166" formatCode="dd/mm/yyyy"/>'
            . '<numFmt numFmtId="167" formatCode="dd/mm/yyyy hh:mm"/>'
            . '</numFmts>'
            . '<fonts count="4">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="14"/><color rgb="FF1E4FB8"/><name val="Calibri"/></font>'
            . '<font><i/><sz val="10"/><color rgb="FF6B7280"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="4">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFDCE8FB"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF1F3F6"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left style="thin"><color rgb="FFC9D3E0"/></left><right style="thin"><color rgb="FFC9D3E0"/></right>'
            . '<top style="thin"><color rgb="FFC9D3E0"/></top><bottom style="thin"><color rgb="FFC9D3E0"/></bottom><diagonal/></border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="' . count($cellXfs) . '">' . implode('', $cellXfs) . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    /** Isi satu worksheet: lebar kolom lalu baris-baris data. */
    private function sheetXml(array $sheet): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';

        // Lebar kolom (satuan = kira-kira jumlah karakter)
        if ($sheet['lebar']) {
            $xml .= '<cols>';
            foreach (array_values($sheet['lebar']) as $i => $lebar) {
                $xml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $this->teksAngka((float) $lebar) . '" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }

        $xml .= '<sheetData>';
        foreach (array_values($sheet['baris']) as $r => $baris) {
            $noBaris = $r + 1;
            $xml .= '<row r="' . $noBaris . '">';
            foreach (array_values($baris) as $k => $sel) {
                $xml .= $this->selXml($this->hurufKolom($k + 1) . $noBaris, $sel);
            }
            $xml .= '</row>';
        }
        return $xml . '</sheetData></worksheet>';
    }

    /** Satu sel <c>. Angka => <v>, teks => inline string <is><t>. */
    private function selXml(string $ref, $sel): string
    {
        $gaya = 'biasa';
        if (is_array($sel)) {
            $gaya = $sel['s'] ?? 'biasa';
            $sel  = $sel['v'] ?? null;
        }
        $s = self::GAYA[$gaya] ?? 0;
        $atrGaya = $s ? ' s="' . $s . '"' : '';

        if ($sel === null || $sel === '') {
            return $s ? '<c r="' . $ref . '"' . $atrGaya . '/>' : '';   // sel kosong (tetap bergaya)
        }

        // Gaya angka atau nilai int/float => disimpan sebagai ANGKA
        if (in_array($gaya, self::GAYA_ANGKA, true) || is_int($sel) || is_float($sel)) {
            return '<c r="' . $ref . '"' . $atrGaya . '><v>' . $this->teksAngka(is_int($sel) ? $sel : (float) $sel) . '</v></c>';
        }

        // Selain itu teks (inline string, tidak perlu file sharedStrings.xml)
        return '<c r="' . $ref . '"' . $atrGaya . ' t="inlineStr"><is><t xml:space="preserve">'
            . $this->esc($sel) . '</t></is></c>';
    }
}
