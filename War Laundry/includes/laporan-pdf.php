<?php
/*
 * ==========================================================================
 * Pembuat PDF laporan War Laundry dengan library FPDF (folder FPDF/).
 * ==========================================================================
 * Cara kerja FPDF singkatnya:
 *   - Kita membuat kelas turunan FPDF lalu mengisi method Header() dan Footer().
 *     FPDF memanggil keduanya OTOMATIS setiap kali halaman baru dibuat (AddPage),
 *     jadi kop dan nomor halaman selalu muncul di setiap halaman.
 *   - Teks dicetak dengan Cell(lebar, tinggi, teks, garis, pindah_baris, rata, isi_warna).
 *   - AliasNbPages() membuat penanda "{nb}" yang diganti jumlah halaman total
 *     saat PDF selesai dibuat => "Halaman 1 dari 3".
 *   - FPDF tidak mendukung UTF-8, sehingga semua teks diubah dulu ke windows-1252
 *     lewat method teks() sebelum dicetak.
 *
 * Tabel dibuat oleh method tabel(): judul kolom tebal berlatar biru muda,
 * baris selang-seling, teks panjang dibungkus ke baris berikutnya di dalam sel,
 * dan bila halaman penuh, tabel pindah ke halaman baru dengan judul kolom diulang.
 */

require_once __DIR__ . '/../FPDF/fpdf.php';

class LaporanPdf extends FPDF
{
    const MARGIN      = 12;   // mm, kiri/kanan/atas
    const TINGGI_BARIS = 5.5; // mm, tinggi satu baris teks di dalam tabel
    const MAKS_BARIS  = 3;    // teks yang lebih dari 3 baris dipotong dengan "..."
    const RUANG_TABEL = 24;   // mm, ruang minimal judul kolom + 1 baris isi (agar tidak terpisah)

    // Warna tema aplikasi (lihat assets/css/style.css)
    const BIRU       = [37, 106, 235];   // #256AEB
    const BIRU_MUDA  = [234, 242, 254];  // #EAF2FE latar judul kolom
    const SELANG     = [247, 249, 252];  // latar baris genap
    const TOTAL      = [225, 234, 250];  // latar baris total
    const GARIS      = [225, 231, 242];  // #E1E7F2
    const TEKS       = [31, 41, 55];     // #1F2937
    const ABU        = [107, 114, 128];  // #6B7280

    private $jenisLaporan;
    private $labelPeriode;
    private $dicetakOleh;
    private $waktuCetak;

    public function __construct(string $jenisLaporan, string $labelPeriode, string $dicetakOleh, string $waktuCetak)
    {
        parent::__construct('L', 'mm', 'A4');           // A4 landscape
        $this->jenisLaporan = $jenisLaporan;
        $this->labelPeriode = $labelPeriode;
        $this->dicetakOleh  = $dicetakOleh;
        $this->waktuCetak   = $waktuCetak;

        $this->SetMargins(self::MARGIN, self::MARGIN, self::MARGIN);
        $this->SetAutoPageBreak(true, 18);               // sisakan 18 mm di bawah untuk footer
        $this->AliasNbPages();                           // "{nb}" => jumlah halaman total
        $this->SetTitle($this->teks('Laporan ' . $jenisLaporan . ' War Laundry'));
        $this->SetAuthor($this->teks($dicetakOleh));
        $this->SetCreator('War Laundry');
    }

    /** UTF-8 => windows-1252 agar karakter seperti "–" dan "×" tidak rusak di FPDF. */
    public function teks($teks): string
    {
        $hasil = @iconv('UTF-8', 'windows-1252//TRANSLIT', (string) $teks);
        if ($hasil === false) {
            // Cadangan bila iconv gagal: buang karakter yang tidak dikenal
            $hasil = preg_replace('/[^\x20-\x7E]/', '?', (string) $teks);
        }
        return $hasil;
    }

    private function warnaTeks(array $rgb): void { $this->SetTextColor($rgb[0], $rgb[1], $rgb[2]); }
    private function warnaIsi(array $rgb): void  { $this->SetFillColor($rgb[0], $rgb[1], $rgb[2]); }
    private function warnaGaris(array $rgb): void { $this->SetDrawColor($rgb[0], $rgb[1], $rgb[2]); }

    /** Lebar area tulis (lebar kertas dikurangi margin kiri & kanan). */
    public function lebarIsi(): float
    {
        return $this->GetPageWidth() - 2 * self::MARGIN;
    }

    /* ------------------------------------------------------------ Kop & kaki */

    /** Dipanggil otomatis oleh FPDF di awal SETIAP halaman. */
    public function Header()
    {
        $lebar = $this->lebarIsi();

        // Kiri: nama usaha. Kanan: jenis laporan + periode.
        $this->SetFont('Helvetica', 'B', 16);
        $this->warnaTeks(self::BIRU);
        $this->Cell($lebar / 2, 8, $this->teks('War Laundry'), 0, 0, 'L');

        $this->SetFont('Helvetica', 'B', 12);
        $this->warnaTeks(self::TEKS);
        $this->Cell($lebar / 2, 8, $this->teks('Laporan ' . $this->jenisLaporan), 0, 1, 'R');

        $this->SetFont('Helvetica', '', 9);
        $this->warnaTeks(self::ABU);
        $this->Cell($lebar / 2, 5, $this->teks('Laporan pemasukan dan pesanan'), 0, 0, 'L');
        $this->Cell($lebar / 2, 5, $this->teks('Periode: ' . $this->labelPeriode), 0, 1, 'R');

        // Garis biru di bawah kop
        $this->warnaGaris(self::BIRU);
        $this->SetLineWidth(0.6);
        $y = $this->GetY() + 2;
        $this->Line(self::MARGIN, $y, self::MARGIN + $lebar, $y);
        $this->SetLineWidth(0.2);
        $this->SetY($y + 5);
        $this->warnaTeks(self::TEKS);
    }

    /** Dipanggil otomatis oleh FPDF di akhir SETIAP halaman. */
    public function Footer()
    {
        $lebar = $this->lebarIsi();
        $this->SetY(-13);
        $this->warnaGaris(self::GARIS);
        $this->Line(self::MARGIN, $this->GetY(), self::MARGIN + $lebar, $this->GetY());
        $this->Ln(2);

        $this->SetFont('Helvetica', '', 8);
        $this->warnaTeks(self::ABU);
        $this->Cell($lebar / 2, 5, $this->teks('Dicetak oleh ' . $this->dicetakOleh . ' pada ' . $this->waktuCetak), 0, 0, 'L');
        // {nb} diganti jumlah halaman total oleh FPDF saat dokumen ditutup
        $this->Cell($lebar / 2, 5, $this->teks('Halaman ' . $this->PageNo() . ' dari {nb}'), 0, 0, 'R');
    }

    /* ------------------------------------------------------- Bagian & catatan */

    /** Pindah halaman jika sisa ruang kurang dari $tinggi mm. */
    private function pastikanMuat(float $tinggi): void
    {
        if ($this->GetY() + $tinggi > $this->PageBreakTrigger) {
            $this->AddPage($this->CurOrientation);
        }
    }

    /**
     * Judul bagian, misalnya "Ringkasan". Jika di bawahnya tidak cukup ruang untuk
     * judul kolom + 1 baris tabel, pindah halaman dulu supaya judul tidak tertinggal
     * sendirian di dasar halaman.
     */
    public function judulBagian(string $judul, string $keterangan = ''): void
    {
        // judul (7) + keterangan (~5) + jarak (2) + judul kolom & 1 baris isi
        $this->pastikanMuat(14 + self::RUANG_TABEL);
        $this->SetFont('Helvetica', 'B', 12);
        $this->warnaTeks(self::TEKS);
        $this->Cell(0, 7, $this->teks($judul), 0, 1, 'L');
        if ($keterangan !== '') {
            $this->SetFont('Helvetica', '', 8.5);
            $this->warnaTeks(self::ABU);
            $this->MultiCell(0, 4.5, $this->teks($keterangan), 0, 'L');
        }
        $this->Ln(2);
        $this->warnaTeks(self::TEKS);
    }

    /** Kotak catatan (dipakai untuk "Tidak ada data pada periode ini."). */
    public function catatan(string $pesan): void
    {
        $this->pastikanMuat(12);
        $this->SetFont('Helvetica', 'I', 10);
        $this->warnaIsi([255, 248, 225]);
        $this->warnaGaris([249, 191, 36]);
        $this->warnaTeks([120, 85, 0]);
        $this->Cell(0, 10, $this->teks($pesan), 1, 1, 'C', true);
        $this->warnaTeks(self::TEKS);
        $this->Ln(4);
    }

    /* ----------------------------------------------------------------- Tabel */

    /**
     * Pecah teks menjadi beberapa baris agar muat di sel selebar $lebar mm
     * (teks sudah dalam windows-1252, font sudah di-set). Kata yang terlalu
     * panjang dipotong per huruf. Lebih dari MAKS_BARIS baris => diakhiri "...".
     */
    private function pecahBaris(string $teks, float $lebar): array
    {
        $ruang = $lebar - 2 * $this->cMargin;            // cMargin = jarak teks ke tepi sel
        $baris = [];
        $kini  = '';
        foreach (preg_split('/\s+/', trim($teks)) as $kata) {
            $coba = $kini === '' ? $kata : $kini . ' ' . $kata;
            if ($this->GetStringWidth($coba) <= $ruang) {
                $kini = $coba;
                continue;
            }
            if ($kini !== '') {
                $baris[] = $kini;
            }
            // Kata tunggal yang lebih lebar dari sel: potong per huruf
            while ($this->GetStringWidth($kata) > $ruang && strlen($kata) > 1) {
                $n = strlen($kata);
                while ($n > 1 && $this->GetStringWidth(substr($kata, 0, $n)) > $ruang) {
                    $n--;
                }
                $baris[] = substr($kata, 0, $n);
                $kata = substr($kata, $n);
            }
            $kini = $kata;
        }
        $baris[] = $kini;

        if (count($baris) > self::MAKS_BARIS) {
            $baris = array_slice($baris, 0, self::MAKS_BARIS);
            $akhir = $baris[self::MAKS_BARIS - 1];
            while ($akhir !== '' && $this->GetStringWidth($akhir . '...') > $ruang) {
                $akhir = substr($akhir, 0, -1);
            }
            $baris[self::MAKS_BARIS - 1] = rtrim($akhir) . '...';
        }
        return $baris;
    }

    /**
     * Cetak satu baris tabel. Tinggi baris mengikuti sel dengan teks terbanyak.
     * $gaya: 'kepala' (judul kolom), 'isi', 'isi_selang', atau 'total'.
     */
    private function barisTabel(array $kolom, array $nilai, string $gaya, float $ukuranFont, bool $bolehPindah = true): void
    {
        $tebal = in_array($gaya, ['kepala', 'total'], true);
        $this->SetFont('Helvetica', $tebal ? 'B' : '', $ukuranFont);

        // 1) Pecah teks setiap sel lalu cari jumlah baris terbanyak
        //    Kolom angka (rata kanan) tidak dibungkus: bila terlalu lebar, hurufnya dikecilkan.
        $isiSel = [];
        $ukuran = [];
        $maks   = 1;
        foreach ($kolom as $i => $k) {
            $teks = $this->teks($nilai[$i] ?? '');
            $ukuran[$i] = $ukuranFont;
            if ($k['rata'] === 'R' && $gaya !== 'kepala') {
                while ($ukuran[$i] > 5 && $this->GetStringWidth($teks) > $k['lebar'] - 2 * $this->cMargin) {
                    $ukuran[$i] -= 0.5;
                    $this->SetFontSize($ukuran[$i]);
                }
                $this->SetFontSize($ukuranFont);
                $isiSel[$i] = [$teks];
            } else {
                $isiSel[$i] = $this->pecahBaris($teks, $k['lebar']);
            }
            $maks = max($maks, count($isiSel[$i]));
        }
        $tinggi = $maks * self::TINGGI_BARIS + 1;

        // 2) Tidak muat di halaman ini? Pindah halaman & ulangi judul kolom
        if ($bolehPindah && $this->GetY() + $tinggi > $this->PageBreakTrigger) {
            $this->AddPage($this->CurOrientation);
            if ($gaya !== 'kepala') {
                $this->barisTabel($kolom, array_column($kolom, 'judul'), 'kepala', $ukuranFont, false);
                $this->SetFont('Helvetica', $tebal ? 'B' : '', $ukuranFont);
            }
        }

        // 3) Warna sesuai gaya baris
        $warna = ['kepala' => self::BIRU_MUDA, 'total' => self::TOTAL,
                  'isi_selang' => self::SELANG, 'isi' => [255, 255, 255]][$gaya];
        $this->warnaIsi($warna);
        $this->warnaGaris(self::GARIS);
        $this->warnaTeks($gaya === 'kepala' ? [30, 64, 140] : self::TEKS);

        // 4) Gambar kotak tiap sel, lalu tulis teksnya baris demi baris (rata tengah vertikal)
        $x = $this->lMargin;
        $y = $this->GetY();
        foreach ($kolom as $i => $k) {
            $this->Rect($x, $y, $k['lebar'], $tinggi, 'DF');
            $rata   = $gaya === 'kepala' ? ($k['rata'] === 'R' ? 'R' : ($k['rata'] === 'C' ? 'C' : 'L')) : $k['rata'];
            $atas   = $y + ($tinggi - count($isiSel[$i]) * self::TINGGI_BARIS) / 2;
            $this->SetFontSize($ukuran[$i]);
            foreach ($isiSel[$i] as $n => $teksBaris) {
                $this->SetXY($x, $atas + $n * self::TINGGI_BARIS);
                $this->Cell($k['lebar'], self::TINGGI_BARIS, $teksBaris, 0, 0, $rata);
            }
            $x += $k['lebar'];
        }
        $this->SetFontSize($ukuranFont);
        $this->SetXY($this->lMargin, $y + $tinggi);
    }

    /**
     * Cetak tabel lengkap.
     * $kolom : [['judul' => 'Pelanggan', 'lebar' => 30, 'rata' => 'L'|'R'|'C'], ...]  (lebar dalam mm)
     * $baris : array of array nilai (teks yang sudah diformat), urutan sesuai $kolom
     * $total : baris total (opsional), dicetak tebal dengan latar berbeda
     * $kosong: pesan bila $baris kosong
     */
    public function tabel(array $kolom, array $baris, ?array $total = null, string $kosong = '', float $ukuranFont = 9): void
    {
        $kolom = array_values($kolom);
        // Judul kolom jangan tertinggal sendirian di dasar halaman: harus muat bersama 1 baris isi
        $this->pastikanMuat(self::RUANG_TABEL);
        $this->barisTabel($kolom, array_column($kolom, 'judul'), 'kepala', $ukuranFont);

        if ($baris === [] && $kosong !== '') {
            $lebar = array_sum(array_column($kolom, 'lebar'));
            $this->barisTabel([['lebar' => $lebar, 'rata' => 'C', 'judul' => '']], [$kosong], 'isi', $ukuranFont);
        }
        foreach (array_values($baris) as $n => $isi) {
            $this->barisTabel($kolom, array_values($isi), $n % 2 === 1 ? 'isi_selang' : 'isi', $ukuranFont);
        }
        if ($total !== null) {
            $this->barisTabel($kolom, array_values($total), 'total', $ukuranFont);
        }
        $this->Ln(7);
    }
}

/* --------------------------------------------------- Format angka & tanggal */

/** 4.5 => "4,5 kg" */
function pdf_kg($berat): string
{
    return format_kg($berat) . ' kg';
}

/** "2026-11-22 10:05:00" => "22 Nov 2026, 10.05" (singkat agar muat di kolom) */
function pdf_tanggal_jam($waktu): string
{
    $t = strtotime((string) $waktu);
    return date('j', $t) . ' ' . substr(NAMA_BULAN[(int) date('n', $t)], 0, 3) . ' ' . date('Y, H.i', $t);
}
