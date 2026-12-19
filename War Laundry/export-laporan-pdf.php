<?php
// Unduh laporan dalam format PDF (FPDF). Khusus Pemilik.
// Isi dan urutan sama dengan file Excel (export-laporan.php):
//   a. Ringkasan  b. Rincian per hari (mingguan/bulanan/rentang > 1 hari)  c. Transaksi  d. Per layanan
// Datanya dari laporan_lengkap() di includes/laporan-data.php, sama dengan halaman & Excel.

ob_start();   // tampung output tak sengaja (spasi/BOM) agar tidak merusak file PDF

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/laporan-data.php';
require_once __DIR__ . '/includes/laporan-pdf.php';

$user = wajib_peran('pemilik');   // belum login / petugas => dialihkan

$pdo     = db();
$periode = periode_laporan($_GET);
$laporan = laporan_lengkap($pdo, $periode);
$r       = $laporan['ringkasan'];

// "Harian", "Mingguan", "Bulanan", "Rentang"
$jenis = ucfirst($periode['jenis']);

$pdf = new LaporanPdf($jenis, $periode['label'], $user['nama'], tanggal_indo(date('Y-m-d H:i:s'), true));
$pdf->AddPage();   // FPDF otomatis memanggil Header() di sini

if (!$laporan['ada_data']) {
    $pdf->catatan('Tidak ada data pada periode ini.');
}

/* ------------------------------------------------------------ a. Ringkasan */
$pdf->judulBagian('Ringkasan', 'Pemasukan dihitung dari tanggal pembayaran; jumlah pesanan dari tanggal masuk.');
$pdf->tabel(
    [
        ['judul' => 'Uraian', 'lebar' => 80, 'rata' => 'L'],
        ['judul' => 'Nilai',  'lebar' => 60, 'rata' => 'R'],
    ],
    [
        ['Total pemasukan',      rupiah($r['pemasukan'])],
        ['Pemasukan tunai',      rupiah($r['tunai'])],
        ['Pemasukan transfer',   rupiah($r['transfer'])],
        ['Jumlah pesanan masuk', number_format($r['jumlah_pesanan'], 0, ',', '.')],
        ['Total berat',          pdf_kg($r['berat'])],
        ['Total tagihan',        rupiah($r['tagihan'])],
        ['Sisa tagihan',         rupiah($r['sisa'])],
    ]
);

/* --------------------- b. Rincian per hari (mingguan, bulanan, rentang > 1 hari) */
if ($laporan['pakai_rincian']) {
    $baris = [];
    foreach ($laporan['harian'] as $h) {
        $baris[] = [
            tanggal_indo($h['tanggal'], false, true),     // "Senin, 16 November 2026"
            number_format($h['pesanan'], 0, ',', '.'),
            pdf_kg($h['berat']),
            rupiah($h['tagihan']),
            rupiah($h['pemasukan']),
        ];
    }
    $t = $laporan['total_harian'];
    $pdf->judulBagian('Rincian per hari', 'Pesanan, berat, dan tagihan menurut tanggal masuk; pemasukan menurut tanggal pembayaran.');
    $pdf->tabel(
        [
            ['judul' => 'Tanggal',        'lebar' => 70, 'rata' => 'L'],
            ['judul' => 'Jumlah pesanan', 'lebar' => 32, 'rata' => 'R'],
            ['judul' => 'Berat (kg)',     'lebar' => 32, 'rata' => 'R'],
            ['judul' => 'Total tagihan',  'lebar' => 40, 'rata' => 'R'],
            ['judul' => 'Pemasukan',      'lebar' => 40, 'rata' => 'R'],
        ],
        $baris,
        ['Total', number_format($t['pesanan'], 0, ',', '.'), pdf_kg($t['berat']), rupiah($t['tagihan']), rupiah($t['pemasukan'])]
    );
}

/* ------------------------------------------------------------ c. Transaksi */
$baris = [];
foreach ($laporan['pesanan'] as $p) {
    $baris[] = [
        $p['kode'],
        pdf_tanggal_jam($p['created_at']),
        $p['pelanggan'],
        $p['layanan'],
        pdf_kg($p['berat']),
        rupiah($p['tarif']),
        rupiah($p['total']),
        rupiah($p['dibayar']),
        rupiah($p['sisa']),
        $p['metode'],
        $p['status_bayar'],
        $p['status_proses'],
    ];
}
$t = $laporan['total_pesanan'];
$pdf->judulBagian('Transaksi', 'Semua pesanan yang masuk pada periode ini.');
$pdf->tabel(
    [   // total lebar 273 mm = lebar A4 landscape (297) - margin 2 x 12
        ['judul' => 'No. pesanan',   'lebar' => 20, 'rata' => 'L'],
        ['judul' => 'Tanggal masuk', 'lebar' => 30, 'rata' => 'L'],
        ['judul' => 'Pelanggan',     'lebar' => 32, 'rata' => 'L'],
        ['judul' => 'Layanan',       'lebar' => 26, 'rata' => 'L'],
        ['judul' => 'Berat',         'lebar' => 17, 'rata' => 'R'],
        ['judul' => 'Tarif/kg',      'lebar' => 19, 'rata' => 'R'],
        ['judul' => 'Total tagihan', 'lebar' => 23, 'rata' => 'R'],
        ['judul' => 'Sudah dibayar', 'lebar' => 23, 'rata' => 'R'],
        ['judul' => 'Sisa',          'lebar' => 21, 'rata' => 'R'],
        ['judul' => 'Metode',        'lebar' => 21, 'rata' => 'L'],
        ['judul' => 'Status bayar',  'lebar' => 20, 'rata' => 'L'],
        ['judul' => 'Status proses', 'lebar' => 21, 'rata' => 'L'],
    ],
    $baris,
    $baris === [] ? null
        : ['Total', '', '', '', pdf_kg($t['berat']), '', rupiah($t['total']), rupiah($t['dibayar']), rupiah($t['sisa']), '', '', ''],
    'Tidak ada data pada periode ini.',
    8.5
);

/* --------------------------------------------------------- d. Per layanan */
$baris = [];
foreach ($laporan['layanan'] as $l) {
    $baris[] = [$l['nama'], number_format($l['jumlah'], 0, ',', '.'), pdf_kg($l['berat']), rupiah($l['total'])];
}
$t = $laporan['total_layanan'];
$pdf->judulBagian('Per layanan', 'Rekap pesanan masuk menurut jenis layanan.');
$pdf->tabel(
    [
        ['judul' => 'Layanan',        'lebar' => 80, 'rata' => 'L'],
        ['judul' => 'Jumlah pesanan', 'lebar' => 40, 'rata' => 'R'],
        ['judul' => 'Total berat',    'lebar' => 40, 'rata' => 'R'],
        ['judul' => 'Total tagihan',  'lebar' => 45, 'rata' => 'R'],
    ],
    $baris,
    ['Total', number_format($t['jumlah'], 0, ',', '.'), pdf_kg($t['berat']), rupiah($t['total'])]
);

/* ------------------------------------------------------------- Kirim file */
// Buang semua output yang sempat tertampung, supaya yang terkirim hanya isi PDF
while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
$pdf->Output('D', 'Laporan-' . $periode['nama_file'] . '.pdf');   // D = download
exit;
