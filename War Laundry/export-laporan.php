<?php
// Unduh laporan dalam format Excel (.xlsx) asli. Khusus Pemilik.

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/laporan-data.php';
require_once __DIR__ . '/includes/xlsx.php';

$user = wajib_peran('pemilik');   // belum login / petugas => dialihkan

if (!class_exists('ZipArchive')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('File Excel tidak bisa dibuat karena ekstensi zip PHP belum aktif. '
        . 'Aktifkan extension=zip di C:\xampp\php\php.ini lalu restart Apache.');
}

$pdo     = db();
$periode = periode_laporan($_GET);
$mulai   = $periode['mulai'];
$akhir   = $periode['akhir'];
// Satu sumber data yang sama dengan halaman laporan & PDF (includes/laporan-data.php)
$laporan = laporan_lengkap($pdo, $periode);
$r       = $laporan['ringkasan'];
$jenis   = $laporan['jenis_label'];

/* ------------------------------------------------------------ Sheet Ringkasan */
$ringkasan = [
    [['v' => 'Laporan War Laundry', 's' => 'judul']],
    [],
    ['Jenis laporan', $jenis],
    ['Periode', $periode['label']],
    ['Tanggal mulai', ['v' => XlsxSederhana::tanggalExcel($mulai), 's' => 'tanggal']],
    ['Tanggal akhir', ['v' => XlsxSederhana::tanggalExcel($akhir), 's' => 'tanggal']],
    ['Dicetak oleh', $user['nama']],
    ['Waktu cetak', ['v' => XlsxSederhana::tanggalExcel(date('Y-m-d H:i:s')), 's' => 'tanggal_jam']],
    [],
    [['v' => 'Uraian', 's' => 'header'], ['v' => 'Nilai', 's' => 'header']],
    ['Total pemasukan',      ['v' => $r['pemasukan'], 's' => 'rupiah']],
    ['Pemasukan tunai',      ['v' => $r['tunai'], 's' => 'rupiah']],
    ['Pemasukan transfer',   ['v' => $r['transfer'], 's' => 'rupiah']],
    ['Jumlah pesanan masuk', ['v' => $r['jumlah_pesanan'], 's' => 'angka']],
    ['Total berat (kg)',     ['v' => $r['berat'], 's' => 'kg']],
    ['Total tagihan',        ['v' => $r['tagihan'], 's' => 'rupiah']],
    ['Sisa tagihan',         ['v' => $r['sisa'], 's' => 'rupiah']],
    [],
    [['v' => 'Pemasukan dihitung dari tanggal pembayaran; jumlah pesanan dari tanggal masuk.', 's' => 'miring']],
];

$excel = new XlsxSederhana();
$excel->tambahSheet('Ringkasan', $ringkasan, [26, 34]);

/* ---------------------- Sheet Rincian Harian (mingguan, bulanan, rentang > 1 hari) */
if ($laporan['pakai_rincian']) {
    $baris = [
        [['v' => 'Rincian per hari – ' . $periode['label'], 's' => 'judul']],
        [],
        array_map(function ($j) { return ['v' => $j, 's' => 'header']; },
            ['Tanggal', 'Hari', 'Pesanan masuk', 'Berat (kg)', 'Total tagihan', 'Pemasukan']),
    ];
    foreach ($laporan['harian'] as $h) {
        $baris[] = [
            ['v' => XlsxSederhana::tanggalExcel($h['tanggal']), 's' => 'tanggal'],
            NAMA_HARI[(int) date('w', strtotime($h['tanggal']))],
            ['v' => $h['pesanan'], 's' => 'angka'],
            ['v' => $h['berat'], 's' => 'kg'],
            ['v' => $h['tagihan'], 's' => 'rupiah'],
            ['v' => $h['pemasukan'], 's' => 'rupiah'],
        ];
    }
    $tot = $laporan['total_harian'];
    $baris[] = [
        ['v' => 'Total', 's' => 'total'], ['v' => '', 's' => 'total'],
        ['v' => $tot['pesanan'], 's' => 'total_angka'],
        ['v' => $tot['berat'], 's' => 'total_kg'],
        ['v' => $tot['tagihan'], 's' => 'total_rupiah'],
        ['v' => $tot['pemasukan'], 's' => 'total_rupiah'],
    ];
    $excel->tambahSheet('Rincian Harian', $baris, [14, 10, 15, 12, 16, 16]);
}

/* ----------------------------------------------------------- Sheet Transaksi */
$baris = [
    [['v' => 'Pesanan masuk – ' . $periode['label'], 's' => 'judul']],
    [],
    array_map(function ($j) { return ['v' => $j, 's' => 'header']; },
        ['No. pesanan', 'Tanggal masuk', 'Pelanggan', 'Layanan', 'Berat (kg)', 'Tarif/kg',
         'Total tagihan', 'Sudah dibayar', 'Sisa', 'Metode pembayaran', 'Status bayar', 'Status proses']),
];
foreach ($laporan['pesanan'] as $p) {
    $baris[] = [
        $p['kode'],
        ['v' => XlsxSederhana::tanggalExcel($p['created_at']), 's' => 'tanggal_jam'],
        $p['pelanggan'],
        $p['layanan'],
        ['v' => $p['berat'], 's' => 'kg'],
        ['v' => $p['tarif'], 's' => 'rupiah'],
        ['v' => $p['total'], 's' => 'rupiah'],
        ['v' => $p['dibayar'], 's' => 'rupiah'],
        ['v' => $p['sisa'], 's' => 'rupiah'],
        $p['metode'],
        $p['status_bayar'],
        $p['status_proses'],
    ];
}
if ($laporan['pesanan'] === []) {
    $baris[] = [['v' => 'Tidak ada pesanan masuk pada periode ini.', 's' => 'miring']];
} else {
    $tot = $laporan['total_pesanan'];
    $baris[] = [
        ['v' => 'Total', 's' => 'total'], ['v' => '', 's' => 'total'], ['v' => '', 's' => 'total'], ['v' => '', 's' => 'total'],
        ['v' => $tot['berat'], 's' => 'total_kg'], ['v' => '', 's' => 'total'],
        ['v' => $tot['total'], 's' => 'total_rupiah'],
        ['v' => $tot['dibayar'], 's' => 'total_rupiah'],
        ['v' => $tot['sisa'], 's' => 'total_rupiah'],
        ['v' => '', 's' => 'total'], ['v' => '', 's' => 'total'], ['v' => '', 's' => 'total'],
    ];
}
$excel->tambahSheet('Transaksi', $baris, [13, 17, 22, 16, 11, 11, 15, 15, 13, 20, 13, 14]);

/* --------------------------------------------------------- Sheet Per Layanan */
$baris = [
    [['v' => 'Rekap per layanan – ' . $periode['label'], 's' => 'judul']],
    [],
    array_map(function ($j) { return ['v' => $j, 's' => 'header']; },
        ['Layanan', 'Jumlah pesanan', 'Total berat (kg)', 'Total tagihan']),
];
foreach ($laporan['layanan'] as $l) {
    $baris[] = [
        $l['nama'],
        ['v' => $l['jumlah'], 's' => 'angka'],
        ['v' => $l['berat'], 's' => 'kg'],
        ['v' => $l['total'], 's' => 'rupiah'],
    ];
}
$tot = $laporan['total_layanan'];
$baris[] = [
    ['v' => 'Total', 's' => 'total'],
    ['v' => $tot['jumlah'], 's' => 'total_angka'],
    ['v' => $tot['berat'], 's' => 'total_kg'],
    ['v' => $tot['total'], 's' => 'total_rupiah'],
];
$excel->tambahSheet('Per Layanan', $baris, [22, 16, 17, 16]);

/* ------------------------------------------------------------- Kirim file */
$tmp = tempnam(sys_get_temp_dir(), 'xlsx');
try {
    $excel->simpan($tmp);
} catch (RuntimeException $e) {
    @unlink($tmp);
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Gagal membuat file Excel: ' . $e->getMessage());
}

// Buang semua output yang mungkin sudah tertampung (spasi, BOM, dll.) agar file tidak rusak
while (ob_get_level() > 0) {
    ob_end_clean();
}

$nama_file = 'Laporan-' . $periode['nama_file'] . '.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $nama_file . '"');
header('Content-Length: ' . filesize($tmp));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($tmp);
unlink($tmp);
exit;
