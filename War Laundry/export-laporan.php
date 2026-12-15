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
$data    = data_laporan($pdo, $mulai, $akhir);
$ps      = $data['ps'];
$jenis   = JENIS_LAPORAN[$periode['jenis']];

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
    ['Total pemasukan',      ['v' => $data['pemasukan'], 's' => 'rupiah']],
    ['Pemasukan tunai',      ['v' => $data['bayar']['tunai'], 's' => 'rupiah']],
    ['Pemasukan transfer',   ['v' => $data['bayar']['transfer'], 's' => 'rupiah']],
    ['Jumlah pesanan masuk', ['v' => (int) $ps['jumlah'], 's' => 'angka']],
    ['Total berat (kg)',     ['v' => (float) $ps['berat'], 's' => 'kg']],
    ['Total tagihan',        ['v' => (int) $ps['total'], 's' => 'rupiah']],
    ['Sisa tagihan',         ['v' => (int) $ps['sisa'], 's' => 'rupiah']],
    [],
    [['v' => 'Pemasukan dihitung dari tanggal pembayaran; jumlah pesanan dari tanggal masuk.', 's' => 'miring']],
];

$excel = new XlsxSederhana();
$excel->tambahSheet('Ringkasan', $ringkasan, [26, 34]);

/* ------------------------------------- Sheet Rincian Harian (mingguan & bulanan) */
if (in_array($periode['jenis'], ['mingguan', 'bulanan'], true)) {
    $baris = [
        [['v' => 'Rincian per hari – ' . $periode['label'], 's' => 'judul']],
        [],
        array_map(function ($j) { return ['v' => $j, 's' => 'header']; },
            ['Tanggal', 'Hari', 'Pesanan masuk', 'Berat (kg)', 'Total tagihan', 'Pemasukan']),
    ];
    $tot = ['pesanan' => 0, 'berat' => 0.0, 'tagihan' => 0, 'pemasukan' => 0];
    foreach ($data['harian'] as $h) {
        $baris[] = [
            ['v' => XlsxSederhana::tanggalExcel($h['tanggal']), 's' => 'tanggal'],
            NAMA_HARI[(int) date('w', strtotime($h['tanggal']))],
            ['v' => $h['pesanan'], 's' => 'angka'],
            ['v' => $h['berat'], 's' => 'kg'],
            ['v' => $h['tagihan'], 's' => 'rupiah'],
            ['v' => $h['pemasukan'], 's' => 'rupiah'],
        ];
        foreach ($tot as $k => $_) {
            $tot[$k] += $h[$k];
        }
    }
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
$tot = ['berat' => 0.0, 'total' => 0, 'dibayar' => 0, 'sisa' => 0];
foreach (pesanan_periode($pdo, $mulai, $akhir) as $p) {
    $total   = (int) $p['total'];
    $dibayar = (int) $p['dibayar'];
    $baris[] = [
        $p['kode'],
        ['v' => XlsxSederhana::tanggalExcel($p['created_at']), 's' => 'tanggal_jam'],
        $p['pelanggan'],
        $p['layanan'],
        ['v' => (float) $p['berat'], 's' => 'kg'],
        ['v' => (int) $p['tarif'], 's' => 'rupiah'],
        ['v' => $total, 's' => 'rupiah'],
        ['v' => $dibayar, 's' => 'rupiah'],
        ['v' => max(0, $total - $dibayar), 's' => 'rupiah'],
        $p['metode'] ? ucwords($p['metode']) : '–',
        $dibayar >= $total ? 'Lunas' : 'Belum lunas',
        label_status($p['status']),
    ];
    $tot['berat']   += (float) $p['berat'];
    $tot['total']   += $total;
    $tot['dibayar'] += $dibayar;
    $tot['sisa']    += max(0, $total - $dibayar);
}
if (count($baris) === 3) {
    $baris[] = [['v' => 'Tidak ada pesanan masuk pada periode ini.', 's' => 'miring']];
} else {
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
$tot = ['jumlah' => 0, 'berat' => 0.0, 'total' => 0];
foreach (rekap_layanan($pdo, $mulai, $akhir) as $l) {
    $baris[] = [
        $l['nama'],
        ['v' => (int) $l['jumlah'], 's' => 'angka'],
        ['v' => (float) $l['berat'], 's' => 'kg'],
        ['v' => (int) $l['total'], 's' => 'rupiah'],
    ];
    $tot['jumlah'] += (int) $l['jumlah'];
    $tot['berat']  += (float) $l['berat'];
    $tot['total']  += (int) $l['total'];
}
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
