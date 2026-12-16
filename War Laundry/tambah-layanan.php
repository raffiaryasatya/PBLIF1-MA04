
<?php
// Tambah Jenis Layanan
require_once __DIR__ . '/includes/auth.php';

$user = wajib_peran('petugas');
$pdo  = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();

    $nama = trim(input_post('nama'));
    $tarif = input_post('tarif');
    $hari = input_post('hari');

    if ($nama === '' || mb_strlen($nama) > 100) {
        set_flash('danger', 'Nama layanan wajib diisi (maksimal 100 karakter).');
    } elseif (!ctype_digit($tarif) || (int) $tarif < 500 ||
              (int) $tarif % 500 !== 0 || (int) $tarif > 1000000) {
        set_flash('danger', 'Tarif minimal Rp500 dan kelipatan Rp500.');
    } elseif (!ctype_digit($hari) || (int) $hari < 1 ||
              (int) $hari > 30) {
        set_flash('danger', 'Durasi harus 1–30 hari.');
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO layanan
             (nama, tarif_per_kg, durasi_hari, tanpa_cuci, aktif)
             VALUES (?, ?, ?, 0, 1)'
        );

        $stmt->execute([
            $nama,
            (int) $tarif,
            (int) $hari
        ]);

        set_flash('success', 'Layanan baru berhasil ditambahkan.');
        redirect('data-layanan.php');
    }
}

$judul = 'Tambah Layanan';
$halaman = 'data-layanan';

require __DIR__ . '/includes/header.php';
?>

<div class="page-head">
  <h1 class="page-title">Tambah Layanan</h1>
  <p class="page-sub">Masukkan informasi jenis layanan baru.</p>
</div>

<div class="card section-card">
  <div class="card-body">

    <form method="post" action="tambah-layanan.php">
      <?= csrf_field() ?>

      <div class="mb-3">
        <label for="nama" class="form-label">Nama layanan *</label>
        <input
          type="text"
          class="form-control"
          id="nama"
          name="nama"
          maxlength="100"
          required
        >
      </div>

      <div class="mb-3">
        <label for="tarif" class="form-label">Harga per kg (Rp) *</label>
        <input
          type="number"
          class="form-control"
          id="tarif"
          name="tarif"
          min="500"
          max="1000000"
          step="500"
          required
        >
      </div>

      <div class="mb-3">
        <label for="hari" class="form-label">Estimasi hari *</label>
        <input
          type="number"
          class="form-control"
          id="hari"
          name="hari"
          min="1"
          max="30"
          required
        >
      </div>

      <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary">
          <i class="bi bi-save me-1"></i>Simpan
        </button>

        <a href="data-layanan.php" class="btn btn-outline-secondary">
          Batal
        </a>
      </div>

    </form>

  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
