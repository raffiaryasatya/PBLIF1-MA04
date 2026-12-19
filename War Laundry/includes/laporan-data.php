<?php
// Fungsi bersama untuk laporan.php, export-laporan.php (Excel), dan export-laporan-pdf.php (PDF):
//   1. periode_laporan() : ubah parameter GET (jenis, tanggal, minggu, bulan, mulai, akhir)
//                          menjadi tanggal mulai & akhir + label yang ramah dibaca.
//   2. data_laporan()    : semua angka laporan untuk periode itu (query PDO prepared).
//   3. laporan_lengkap() : SATU SUMBER DATA siap pakai (ringkasan, rincian, transaksi, per layanan).
// Aturan: pemasukan dihitung dari tanggal PEMBAYARAN, jumlah pesanan dari tanggal MASUK.

const JENIS_LAPORAN = [
    'harian'   => 'Harian',
    'mingguan' => 'Mingguan',
    'bulanan'  => 'Bulanan',
    'rentang'  => 'Rentang tanggal',
];

/** "2026-W50" => objek tanggal Senin minggu itu (ISO-8601), atau null jika tidak valid. */
function senin_dari_minggu(string $teks): ?DateTimeImmutable
{
    if (!preg_match('/^(\d{4})-W(\d{2})$/', $teks, $m)) {
        return null;
    }
    $senin = (new DateTimeImmutable('today'))->setISODate((int) $m[1], (int) $m[2], 1);
    // Tolak minggu yang tidak ada (misal W54); setISODate akan "melompat" ke tahun lain
    return $senin->format('o-\WW') === $teks ? $senin : null;
}

/** Label rentang singkat: "14–20 Desember 2026", "30 November – 6 Desember 2026". */
function label_rentang(string $mulai, string $akhir): string
{
    [$y1, $m1, $d1] = array_map('intval', explode('-', $mulai));
    [$y2, $m2, $d2] = array_map('intval', explode('-', $akhir));
    if ($y1 === $y2 && $m1 === $m2) {
        return $d1 . '–' . $d2 . ' ' . NAMA_BULAN[$m1] . ' ' . $y1;
    }
    if ($y1 === $y2) {
        return $d1 . ' ' . NAMA_BULAN[$m1] . ' – ' . $d2 . ' ' . NAMA_BULAN[$m2] . ' ' . $y1;
    }
    return tanggal_indo($mulai) . ' – ' . tanggal_indo($akhir);
}

/**
 * Baca filter periode dari $get (biasanya $_GET) lalu hitung tanggal mulai & akhir.
 * Input yang tidak valid diganti hari ini, dan 'valid' bernilai false.
 *
 * Hasil: jenis, mulai, akhir (Y-m-d), label, nilai (isian form), param (untuk URL),
 *        nama_file (akhiran nama file Excel), valid.
 */
function periode_laporan(array $get): array
{
    $ambil = function (string $k) use ($get): string {
        return isset($get[$k]) && is_string($get[$k]) ? trim($get[$k]) : '';
    };

    $hari_ini = new DateTimeImmutable('today');
    $jenis    = $ambil('jenis');
    // Tautan lama (?mulai=..&akhir=..) tanpa "jenis" tetap dianggap rentang tanggal
    if ($jenis === '') {
        $jenis = ($ambil('mulai') !== '' || $ambil('akhir') !== '') ? 'rentang' : 'harian';
    }
    $valid = isset(JENIS_LAPORAN[$jenis]);
    if (!$valid) {
        $jenis = 'harian';
    }

    // Nilai awal setiap isian form (dipakai juga saat pindah jenis laporan)
    $nilai = [
        'tanggal' => $hari_ini->format('Y-m-d'),
        'minggu'  => $hari_ini->format('o-\WW'),
        'bulan'   => $hari_ini->format('Y-m'),
        'mulai'   => $hari_ini->format('Y-m-d'),
        'akhir'   => $hari_ini->format('Y-m-d'),
    ];

    switch ($jenis) {
        case 'mingguan':
            // Boleh "2026-W50" (input week) atau tanggal biasa (dihitung ke minggunya)
            $teks  = $ambil('minggu');
            $senin = tanggal_valid($teks)
                ? new DateTimeImmutable($teks . ' -' . ((int) date('N', strtotime($teks)) - 1) . ' days')
                : senin_dari_minggu($teks);
            if (!$senin) {
                $valid = $valid && $teks === '';
                $senin = $hari_ini->modify('-' . ((int) $hari_ini->format('N') - 1) . ' days');
            }
            $minggu = $senin->modify('+6 days');
            $nilai['minggu'] = $senin->format('o-\WW');
            $mulai = $senin->format('Y-m-d');
            $akhir = $minggu->format('Y-m-d');
            $label = 'Minggu ' . label_rentang($mulai, $akhir);
            $param = ['jenis' => 'mingguan', 'minggu' => $nilai['minggu']];
            $nama_file = 'Mingguan-' . $nilai['minggu'];
            break;

        case 'bulanan':
            $teks  = $ambil('bulan');
            $awal  = DateTimeImmutable::createFromFormat('!Y-m', $teks);
            if (!$awal || $awal->format('Y-m') !== $teks) {
                $valid = $valid && $teks === '';
                $awal  = $hari_ini->modify('first day of this month');
            }
            $nilai['bulan'] = $awal->format('Y-m');
            $mulai = $awal->format('Y-m-01');
            $akhir = $awal->format('Y-m-t');                 // t = jumlah hari bulan itu
            $label = NAMA_BULAN[(int) $awal->format('n')] . ' ' . $awal->format('Y');
            $param = ['jenis' => 'bulanan', 'bulan' => $nilai['bulan']];
            $nama_file = 'Bulanan-' . $nilai['bulan'];
            break;

        case 'rentang':
            $mulai = $ambil('mulai');
            $akhir = $ambil('akhir');
            if (!tanggal_valid($mulai) || !tanggal_valid($akhir) || $mulai > $akhir) {
                $valid = false;
                $mulai = $akhir = $hari_ini->format('Y-m-d');
            }
            $nilai['mulai'] = $mulai;
            $nilai['akhir'] = $akhir;
            $label = $mulai === $akhir ? tanggal_indo($mulai, false, true) : label_rentang($mulai, $akhir);
            $param = ['jenis' => 'rentang', 'mulai' => $mulai, 'akhir' => $akhir];
            $nama_file = $mulai === $akhir ? 'Rentang-' . $mulai : 'Rentang-' . $mulai . '_sd_' . $akhir;
            break;

        default: // harian
            $teks = $ambil('tanggal');
            if (!tanggal_valid($teks)) {
                $valid = $valid && $teks === '';
                $teks  = $hari_ini->format('Y-m-d');
            }
            $nilai['tanggal'] = $teks;
            $mulai = $akhir = $teks;
            $label = tanggal_indo($teks, false, true);       // "Senin, 14 Desember 2026"
            $param = ['jenis' => 'harian', 'tanggal' => $teks];
            $nama_file = 'Harian-' . $teks;
    }

    return compact('jenis', 'mulai', 'akhir', 'label', 'nilai', 'param', 'nama_file', 'valid');
}

/** Semua data laporan untuk tanggal $mulai s.d. $akhir (format Y-m-d). */
function data_laporan(PDO $pdo, string $mulai, string $akhir): array
{
    /* ---------------------------------- Pemasukan per metode (tanggal pembayaran) */
    $stmt = $pdo->prepare('SELECT metode, COUNT(*) AS jumlah, SUM(nominal) AS nominal FROM pembayaran
                           WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY metode');
    $stmt->execute([$mulai, $akhir]);
    $bayar = ['tunai' => 0, 'transfer' => 0];
    $jumlah_bayar = 0;
    foreach ($stmt->fetchAll() as $r) {
        $bayar[$r['metode']] = (int) $r['nominal'];
        $jumlah_bayar += (int) $r['jumlah'];
    }

    /* ------------------------------------------- Ringkasan pesanan (tanggal masuk) */
    $stmt = $pdo->prepare("SELECT COUNT(*) AS jumlah,
                                  COALESCE(SUM(berat), 0) AS berat,
                                  COALESCE(SUM(total), 0) AS total,
                                  COALESCE(SUM(status <> 'selesai'), 0) AS aktif,
                                  COALESCE(SUM(status = 'selesai'), 0) AS selesai,
                                  COALESCE(SUM(dibayar >= total), 0) AS lunas,
                                  COALESCE(SUM(CASE WHEN dibayar >= total THEN total ELSE 0 END), 0) AS total_lunas,
                                  COALESCE(SUM(dibayar < total), 0) AS belum,
                                  COALESCE(SUM(CASE WHEN dibayar < total THEN total ELSE 0 END), 0) AS total_belum,
                                  COALESCE(SUM(total - dibayar), 0) AS sisa
                           FROM pesanan WHERE DATE(created_at) BETWEEN ? AND ?");
    $stmt->execute([$mulai, $akhir]);
    $ps = $stmt->fetch();

    /* -------------------- Tabel transaksi halaman: pembayaran + pesanan tanpa bayar */
    // a) setiap pembayaran dalam periode
    $stmt = $pdo->prepare('SELECT p.kode, pl.nama, b.created_at AS waktu, p.total, b.nominal, b.metode, p.dibayar
                           FROM pembayaran b
                           JOIN pesanan p ON p.id = b.pesanan_id
                           JOIN pelanggan pl ON pl.id = p.pelanggan_id
                           WHERE DATE(b.created_at) BETWEEN ? AND ?');
    $stmt->execute([$mulai, $akhir]);
    $transaksi = $stmt->fetchAll();

    // b) pesanan yang masuk dalam periode tetapi belum ada pembayaran di periode ini
    $stmt = $pdo->prepare('SELECT p.kode, pl.nama, NULL AS waktu, p.total, 0 AS nominal, NULL AS metode, p.dibayar
                           FROM pesanan p
                           JOIN pelanggan pl ON pl.id = p.pelanggan_id
                           WHERE DATE(p.created_at) BETWEEN ? AND ?
                           AND NOT EXISTS (SELECT 1 FROM pembayaran b WHERE b.pesanan_id = p.id
                                           AND DATE(b.created_at) BETWEEN ? AND ?)');
    $stmt->execute([$mulai, $akhir, $mulai, $akhir]);
    $transaksi = array_merge($transaksi, $stmt->fetchAll());

    // Urutkan: kode terbaru di atas, lalu waktu bayar
    usort($transaksi, function ($a, $b) {
        return [$b['kode'], $a['waktu']] <=> [$a['kode'], $b['waktu']];
    });

    /* ------------------------------------------------------------- Rincian per hari */
    // Siapkan satu baris untuk setiap tanggal (hari tanpa transaksi tetap muncul dengan 0)
    $harian = [];
    $hari   = new DateTimeImmutable($mulai);
    $batas  = new DateTimeImmutable($akhir);
    while ($hari <= $batas) {
        $harian[$hari->format('Y-m-d')] = ['tanggal' => $hari->format('Y-m-d'),
            'pesanan' => 0, 'berat' => 0.0, 'tagihan' => 0, 'pemasukan' => 0];
        $hari = $hari->modify('+1 day');
    }

    $stmt = $pdo->prepare('SELECT DATE(created_at) AS tgl, COUNT(*) AS n, SUM(berat) AS berat, SUM(total) AS total
                           FROM pesanan WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY DATE(created_at)');
    $stmt->execute([$mulai, $akhir]);
    foreach ($stmt->fetchAll() as $r) {
        $harian[$r['tgl']]['pesanan'] = (int) $r['n'];
        $harian[$r['tgl']]['berat']   = (float) $r['berat'];
        $harian[$r['tgl']]['tagihan'] = (int) $r['total'];
    }

    $stmt = $pdo->prepare('SELECT DATE(created_at) AS tgl, SUM(nominal) AS nominal
                           FROM pembayaran WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY DATE(created_at)');
    $stmt->execute([$mulai, $akhir]);
    foreach ($stmt->fetchAll() as $r) {
        $harian[$r['tgl']]['pemasukan'] = (int) $r['nominal'];
    }
    $harian = array_values($harian);

    return [
        'bayar'        => $bayar,
        'pemasukan'    => $bayar['tunai'] + $bayar['transfer'],
        'jumlah_bayar' => $jumlah_bayar,
        'ps'           => $ps,
        'transaksi'    => $transaksi,
        'harian'       => $harian,
    ];
}

/** Daftar pesanan yang MASUK dalam periode, lengkap untuk sheet "Transaksi" di Excel. */
function pesanan_periode(PDO $pdo, string $mulai, string $akhir): array
{
    $stmt = $pdo->prepare("SELECT p.kode, p.created_at, pl.nama AS pelanggan, l.nama AS layanan,
                                  p.berat, p.tarif, p.total, p.dibayar, p.status,
                                  (SELECT GROUP_CONCAT(DISTINCT b.metode ORDER BY b.metode SEPARATOR ', ')
                                   FROM pembayaran b WHERE b.pesanan_id = p.id) AS metode
                           FROM pesanan p
                           JOIN pelanggan pl ON pl.id = p.pelanggan_id
                           JOIN layanan l    ON l.id  = p.layanan_id
                           WHERE DATE(p.created_at) BETWEEN ? AND ?
                           ORDER BY p.created_at, p.kode");
    $stmt->execute([$mulai, $akhir]);
    return $stmt->fetchAll();
}

/** Rekap per layanan (semua layanan tampil, yang tanpa pesanan bernilai 0). */
function rekap_layanan(PDO $pdo, string $mulai, string $akhir): array
{
    $stmt = $pdo->prepare('SELECT l.nama, COUNT(p.id) AS jumlah,
                                  COALESCE(SUM(p.berat), 0) AS berat, COALESCE(SUM(p.total), 0) AS total
                           FROM layanan l
                           LEFT JOIN pesanan p ON p.layanan_id = l.id AND DATE(p.created_at) BETWEEN ? AND ?
                           GROUP BY l.id, l.nama
                           ORDER BY l.id');
    $stmt->execute([$mulai, $akhir]);
    return $stmt->fetchAll();
}

/** Rincian per hari dipakai untuk mingguan, bulanan, dan rentang lebih dari 1 hari. */
function pakai_rincian_harian(array $periode): bool
{
    return in_array($periode['jenis'], ['mingguan', 'bulanan'], true)
        || ($periode['jenis'] === 'rentang' && $periode['mulai'] !== $periode['akhir']);
}

/**
 * SATU SUMBER DATA untuk halaman laporan, export Excel, dan export PDF.
 * $periode adalah hasil periode_laporan($_GET). Semua angka & baris tabel disiapkan di sini,
 * sehingga ketiga tampilan selalu menampilkan angka yang sama.
 *
 * Hasil (array):
 *   periode, jenis_label        : info periode ("Harian", "Mingguan", ...)
 *   ringkasan                   : pemasukan, tunai, transfer, jumlah_pesanan, berat, tagihan, sisa
 *   ps, bayar, jumlah_bayar     : angka mentah ringkasan (dipakai kartu di halaman)
 *   transaksi                   : baris tabel "Transaksi dan pembayaran" di halaman
 *   pakai_rincian, harian, total_harian
 *   pesanan, total_pesanan      : daftar pesanan masuk (sheet/tabel "Transaksi" di Excel & PDF)
 *   layanan, total_layanan      : rekap per layanan
 *   ada_data                    : false jika tidak ada pesanan maupun pembayaran
 */
function laporan_lengkap(PDO $pdo, array $periode): array
{
    $mulai = $periode['mulai'];
    $akhir = $periode['akhir'];
    $data  = data_laporan($pdo, $mulai, $akhir);
    $ps    = $data['ps'];

    $ringkasan = [
        'pemasukan'      => (int) $data['pemasukan'],
        'tunai'          => (int) $data['bayar']['tunai'],
        'transfer'       => (int) $data['bayar']['transfer'],
        'jumlah_pesanan' => (int) $ps['jumlah'],
        'berat'          => (float) $ps['berat'],
        'tagihan'        => (int) $ps['total'],
        'sisa'           => (int) $ps['sisa'],
    ];

    // Rincian per hari + baris total
    $total_harian = ['pesanan' => 0, 'berat' => 0.0, 'tagihan' => 0, 'pemasukan' => 0];
    foreach ($data['harian'] as $h) {
        foreach ($total_harian as $k => $_) {
            $total_harian[$k] += $h[$k];
        }
    }

    // Daftar pesanan masuk (sudah dirapikan: angka bertipe angka, sisa & status bayar dihitung)
    $pesanan = [];
    $total_pesanan = ['berat' => 0.0, 'total' => 0, 'dibayar' => 0, 'sisa' => 0];
    foreach (pesanan_periode($pdo, $mulai, $akhir) as $p) {
        $total   = (int) $p['total'];
        $dibayar = (int) $p['dibayar'];
        $baris = [
            'kode'          => $p['kode'],
            'created_at'    => $p['created_at'],
            'pelanggan'     => $p['pelanggan'],
            'layanan'       => $p['layanan'],
            'berat'         => (float) $p['berat'],
            'tarif'         => (int) $p['tarif'],
            'total'         => $total,
            'dibayar'       => $dibayar,
            'sisa'          => max(0, $total - $dibayar),
            'metode'        => $p['metode'] ? ucwords($p['metode']) : '–',
            'status_bayar'  => $dibayar >= $total ? 'Lunas' : 'Belum lunas',
            'status_proses' => label_status($p['status']),
        ];
        $pesanan[] = $baris;
        foreach ($total_pesanan as $k => $_) {
            $total_pesanan[$k] += $baris[$k];
        }
    }

    // Rekap per layanan + baris total
    $layanan = [];
    $total_layanan = ['jumlah' => 0, 'berat' => 0.0, 'total' => 0];
    foreach (rekap_layanan($pdo, $mulai, $akhir) as $l) {
        $baris = ['nama' => $l['nama'], 'jumlah' => (int) $l['jumlah'],
                  'berat' => (float) $l['berat'], 'total' => (int) $l['total']];
        $layanan[] = $baris;
        foreach ($total_layanan as $k => $_) {
            $total_layanan[$k] += $baris[$k];
        }
    }

    return [
        'periode'       => $periode,
        'jenis_label'   => JENIS_LAPORAN[$periode['jenis']],
        'ringkasan'     => $ringkasan,
        'ps'            => $ps,
        'bayar'         => $data['bayar'],
        'jumlah_bayar'  => $data['jumlah_bayar'],
        'transaksi'     => $data['transaksi'],
        'pakai_rincian' => pakai_rincian_harian($periode),
        'harian'        => $data['harian'],
        'total_harian'  => $total_harian,
        'pesanan'       => $pesanan,
        'total_pesanan' => $total_pesanan,
        'layanan'       => $layanan,
        'total_layanan' => $total_layanan,
        'ada_data'      => $data['transaksi'] !== [],
    ];
}
