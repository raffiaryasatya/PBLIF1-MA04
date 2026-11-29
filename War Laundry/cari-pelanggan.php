<?php
// Cari pelanggan lama (yang sudah pernah memesan) untuk halaman Pesanan Baru.
// Dipanggil oleh app.js dengan fetch, hasilnya JSON:
//   cari-pelanggan.php?q=dewi  =>  [{"id":2,"nama":"Dewi Lestari",...}, ...]
require_once __DIR__ . '/includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');               // data pelanggan tidak disimpan di cache browser
header('X-Content-Type-Options: nosniff');

/** Kirim JSON lalu hentikan skrip. */
function kirim_json($data, int $kode = 200): void
{
    http_response_code($kode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Halaman ini dipanggil lewat fetch, jadi tidak dialihkan ke login.php (seperti wajib_peran),
// melainkan dibalas kode error + JSON. Aturannya sama: harus login, akun aktif, peran petugas.
$user = user_login();
if (!$user || !akun_aktif($user['id'])) {
    kirim_json(['error' => 'Silakan masuk terlebih dahulu.'], 401);
}
if ($user['peran'] !== 'petugas') {
    kirim_json(['error' => 'Fitur ini hanya untuk ' . LABEL_PERAN['petugas'] . '.'], 403);
}

$q = mb_substr(input_get('q'), 0, 100);
if (mb_strlen($q) < 2) {
    kirim_json([]);                              // kata kunci terlalu pendek: hasil kosong
}

// Karakter % dan _ punya arti khusus di LIKE, jadi di-escape agar dicari apa adanya
$pola_nama = '%' . addcslashes($q, '%_\\') . '%';

// Telepon disimpan hanya angka (dan +), jadi "0812 3456" dicari sebagai "08123456".
// Jika kata kunci tidak mengandung angka, pencarian telepon dimatikan.
$angka       = preg_replace('/[^0-9+]/', '', $q);
$pola_telp   = '%' . addcslashes($angka, '%_\\') . '%';
$cari_telp   = strlen($angka) >= 2 ? 1 : 0;

// JOIN dengan pesanan => hanya pelanggan yang punya minimal 1 pesanan
$stmt = db()->prepare(
    'SELECT p.id, p.nama, p.telepon, p.alamat,
            COUNT(o.id)       AS jumlah_pesanan,
            MAX(o.created_at) AS pesanan_terakhir
       FROM pelanggan p
       JOIN pesanan o ON o.pelanggan_id = p.id
      WHERE p.nama LIKE ? OR (? = 1 AND p.telepon LIKE ?)
   GROUP BY p.id, p.nama, p.telepon, p.alamat
   ORDER BY pesanan_terakhir DESC
      LIMIT 10'
);
$stmt->execute([$pola_nama, $cari_telp, $pola_telp]);

$hasil = [];
foreach ($stmt->fetchAll() as $r) {
    $t = strtotime($r['pesanan_terakhir']);
    $hasil[] = [
        'id'               => (int) $r['id'],
        'nama'             => $r['nama'],
        'telepon'          => $r['telepon'],
        'alamat'           => $r['alamat'],
        'jumlah_pesanan'   => (int) $r['jumlah_pesanan'],
        'pesanan_terakhir' => $r['pesanan_terakhir'],
        // contoh: "19 Okt 2026"
        'terakhir_teks'    => date('j', $t) . ' ' . substr(NAMA_BULAN[(int) date('n', $t)], 0, 3) . ' ' . date('Y', $t),
    ];
}

kirim_json($hasil);
