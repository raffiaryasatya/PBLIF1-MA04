
<?php
// Tambah Pelanggan: menyimpan data pelanggan baru.
require_once __DIR__ . '/includes/auth.php';

$user = wajib_peran('petugas');
$pdo  = db();

$errors = [];
$nama = '';
$telepon = '';
$alamat = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();

    $nama    = trim(input_post('nama'));
    $telepon = trim(input_post('telepon'));
    $alamat  = trim(input_post('alamat'));

    // Validasi nama
    if ($nama === '') {
        $errors[] = 'Nama pelanggan wajib diisi.';
    } elseif (mb_strlen($nama) > 100) {
        $errors[] = 'Nama pelanggan maksimal 100 karakter.';
    }

    // Validasi nomor telepon
    if ($telepon === '') {
        $errors[] = 'Nomor telepon wajib diisi.';
    } elseif (!preg_match('/^\+?[0-9]{8,16}$/', $telepon)) {
        $errors[] = 'Nomor telepon harus berisi 8–16 angka dan boleh diawali tanda +.';
    }

    // Validasi alamat
    if ($alamat === '') {
        $errors[] = 'Alamat pelanggan wajib diisi.';
    } elseif (mb_strlen($alamat) > 255) {
        $errors[] = 'Alamat maksimal 255 karakter.';
    }

    // Periksa nomor telepon yang sudah terdaftar
    if (!$errors) {
        $stmt = $pdo->prepare(
            'SELECT id FROM pelanggan WHERE telepon = ? LIMIT 1'
        );
        $stmt->execute([$telepon]);

        if ($stmt->fetch()) {
            $errors[] = 'Nomor telepon sudah terdaftar. Gunakan nomor telepon lain.';
        }
    }

    // Simpan pelanggan baru
    if (!$errors) {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO pelanggan (nama, telepon, alamat)
                 VALUES (?, ?, ?)'
            );

            $stmt->execute([$nama, $telepon, $alamat]);

            set_flash('success', 'Data pelanggan berhasil ditambahkan.');
            redirect('data-pelanggan.php');

        } catch (PDOException $e) {
            $errors[] = 'Data pelanggan gagal disimpan. Silakan coba kembali.';
        }
    }
}

$judul   = 'Tambah Pelanggan';
$halaman = 'data-pelanggan';

require __DIR__ . '/includes/header.php';
?>

<div class="page-head">
  <h1 class="page-title">Tambah Pelanggan</h1>
  <p class="page-sub">
    Masukkan informasi pelanggan baru War Laundry.
  </p>
</div>

<div class="card section-card">
  <div class="card-body">

    <h2 class="section-title">Formulir pelanggan</h2>
    <p class="section-sub">
      Lengkapi informasi pelanggan dengan benar.
    </p>

    <?php if ($errors): ?>
      <div class="alert alert-danger" role="alert">
        <strong>Data belum dapat disimpan:</strong>
        <ul class="mb-0 mt-2">
          <?php foreach ($errors as $error): ?>
            <li><?= e($error) ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <form method="post" action="tambah-pelanggan.php">
      <?= csrf_field() ?>

      <div class="mb-3">
        <label for="nama" class="form-label">Nama pelanggan</label>
        <input
          type="text"
          class="form-control"
          id="nama"
          name="nama"
          maxlength="100"
          placeholder="Masukkan nama pelanggan"
          value="<?= e($nama) ?>"
          required
        >
      </div>

      <div class="mb-3">
        <label for="telepon" class="form-label">Nomor telepon</label>
        <input
          type="tel"
          class="form-control"
          id="telepon"
          name="telepon"
          maxlength="17"
          placeholder="Contoh: 081234567890"
          value="<?= e($telepon) ?>"
          required
        >
        <div class="form-text">
          Nomor telepon harus berbeda dari pelanggan yang sudah terdaftar.
        </div>
      </div>

      <div class="mb-4">
        <label for="alamat" class="form-label">Alamat pelanggan</label>
        <textarea
          class="form-control"
          id="alamat"
          name="alamat"
          rows="3"
          maxlength="255"
          placeholder="Masukkan alamat lengkap pelanggan"
          required
        ><?= e($alamat) ?></textarea>
      </div>

      <div class="d-flex flex-wrap gap-2">
        <button type="submit" class="btn btn-primary">
          <i class="bi bi-check2-circle me-1"></i>Simpan Pelanggan
        </button>

        <a href="data-pelanggan.php" class="btn btn-outline-secondary">
          Batal
        </a>
      </div>

    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
