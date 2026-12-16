
<?php
// Data Layanan: menampilkan, mencari, dan menghapus jenis layanan.
require_once __DIR__ . '/includes/auth.php';

$user = wajib_peran('petugas');
$pdo  = db();

/* ------------------------------ Proses Hapus */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();

    $aksi = input_post('aksi');
    $id   = (int) input_post('id');

    if ($aksi === 'hapus' && $id > 0) {
        // Memastikan layanan tersedia
        $stmt = $pdo->prepare(
            'SELECT id FROM layanan WHERE id = ?'
        );
        $stmt->execute([$id]);

        if (!$stmt->fetch()) {
            set_flash('danger', 'Data layanan tidak ditemukan.');
            redirect('data-layanan.php');
        }

        // Memeriksa apakah layanan sudah digunakan dalam pesanan
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM pesanan WHERE layanan_id = ?'
        );
        $stmt->execute([$id]);
        $jumlah_pesanan = (int) $stmt->fetchColumn();

        if ($jumlah_pesanan > 0) {
            // Layanan yang sudah digunakan tidak dihapus,
            // tetapi dinonaktifkan agar riwayat pesanan tetap aman.
            $stmt = $pdo->prepare(
                'UPDATE layanan SET aktif = 0 WHERE id = ?'
            );
            $stmt->execute([$id]);

            set_flash(
                'success',
                'Layanan sudah digunakan dalam pesanan, sehingga dinonaktifkan dan tidak dihapus.'
            );
        } else {
            // Menghapus layanan yang belum digunakan
            try {
                $stmt = $pdo->prepare(
                    'DELETE FROM layanan WHERE id = ?'
                );
                $stmt->execute([$id]);

                set_flash('success', 'Layanan berhasil dihapus.');
            } catch (PDOException $e) {
                set_flash(
                    'danger',
                    'Layanan tidak dapat dihapus karena masih digunakan oleh data lain.'
                );
            }
        }
    } else {
        set_flash('danger', 'Permintaan penghapusan tidak valid.');
    }

    redirect('data-layanan.php');
}

/* ------------------------------ Pencarian */
$cari = trim(input_get('cari'));

$where  = '';
$params = [];

if ($cari !== '') {
    $where = ' WHERE nama LIKE ?';
    $pola = '%' . addcslashes($cari, '%_\\') . '%';
    $params = [$pola];
}

// Menghitung jumlah layanan
$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM layanan' . $where
);
$stmt->execute($params);
$jumlah = (int) $stmt->fetchColumn();

// Ringkasan layanan
$total_layanan = (int) $pdo->query(
    'SELECT COUNT(*) FROM layanan'
)->fetchColumn();

$layanan_aktif = (int) $pdo->query(
    'SELECT COUNT(*) FROM layanan WHERE aktif = 1'
)->fetchColumn();

$layanan_nonaktif = $total_layanan - $layanan_aktif;

// Mengambil daftar layanan
$stmt = $pdo->prepare(
    'SELECT id, nama, tarif_per_kg, durasi_hari, aktif
     FROM layanan' . $where . '
     ORDER BY nama ASC'
);
$stmt->execute($params);
$daftar = $stmt->fetchAll();

$judul   = 'Data Layanan';
$halaman = 'data-layanan';

require __DIR__ . '/includes/header.php';
?>

<div class="page-head d-flex justify-content-between align-items-start flex-wrap gap-3">
  <div>
    <h1 class="page-title">Data Layanan</h1>
    <p class="page-sub">
      Kelola informasi jenis layanan dan tarif War Laundry.
    </p>
  </div>

  <a href="tambah-layanan.php" class="btn btn-primary">
    <i class="bi bi-plus-lg me-1"></i>Tambah Layanan
  </a>
</div>

<!-- Ringkasan layanan -->
<div class="row g-3 mb-4">

  <div class="col-md-4">
    <div class="card stat-card h-100">
      <div class="card-body">
        <div class="stat-label">Total layanan</div>
        <div class="stat-value"><?= $total_layanan ?></div>
        <div class="stat-sub">Seluruh jenis layanan</div>
      </div>
    </div>
  </div>

  <div class="col-md-4">
    <div class="card stat-card h-100">
      <div class="card-body">
        <div class="stat-label">Layanan aktif</div>
        <div class="stat-value"><?= $layanan_aktif ?></div>
        <div class="stat-sub">Tersedia untuk pesanan baru</div>
      </div>
    </div>
  </div>

  <div class="col-md-4">
    <div class="card stat-card h-100">
      <div class="card-body">
        <div class="stat-label">Layanan nonaktif</div>
        <div class="stat-value"><?= $layanan_nonaktif ?></div>
        <div class="stat-sub">Tidak tersedia untuk pesanan baru</div>
      </div>
    </div>
  </div>

</div>

<!-- Pencarian dan daftar layanan -->
<div class="card section-card mb-4">
  <div class="card-body">

    <h2 class="section-title">Daftar layanan</h2>
    <p class="section-sub">
      Cari layanan berdasarkan nama layanan.
    </p>

    <form method="get" action="data-layanan.php" class="mb-3">
      <div class="row g-2">
        <div class="col-md-9">
          <input
            type="search"
            class="form-control"
            name="cari"
            placeholder="Cari nama layanan..."
            value="<?= e($cari) ?>"
          >
        </div>

        <div class="col-md-3 d-flex gap-2">
          <button type="submit" class="btn btn-primary flex-grow-1">
            <i class="bi bi-search me-1"></i>Cari
          </button>

          <a href="data-layanan.php" class="btn btn-outline-secondary">
            Reset
          </a>
        </div>
      </div>
    </form>

    <p class="section-sub mb-3">
      Menampilkan <?= count($daftar) ?> dari <?= $jumlah ?> layanan.
    </p>

    <div class="table-responsive">
      <table class="table table-hover align-middle app-table">
        <thead>
          <tr>
            <th>No.</th>
            <th>Nama layanan</th>
            <th>Harga / kg</th>
            <th>Estimasi hari</th>
            <th>Status</th>
            <th>Aksi</th>
          </tr>
        </thead>

        <tbody>
          <?php foreach ($daftar as $i => $l): ?>
          <tr>
            <td><?= $i + 1 ?></td>
            <td class="fw-semibold"><?= e($l['nama']) ?></td>
            <td><?= e(rupiah($l['tarif_per_kg'])) ?></td>
            <td><?= (int) $l['durasi_hari'] ?> hari</td>
            <td><?= badge_aktif($l['aktif']) ?></td>
            <td>
              <a
                href="ubah-layanan.php?id=<?= (int) $l['id'] ?>"
                class="link-action"
                >Ubah
              </a>

              <span class="text-secondary mx-1">|</span>

              <form
                method="post"
                action="data-layanan.php"
                class="d-inline"
                onsubmit="return confirm('Yakin ingin menghapus atau menonaktifkan layanan ini?');"
              >
                <?= csrf_field() ?>

                <input type="hidden" name="aksi" value="hapus">
                <input
                  type="hidden"
                  name="id"
                  value="<?= (int) $l['id'] ?>"
                >

                <button
                  type="submit"
                  class="btn btn-link link-action text-danger p-0 border-0"
                >Hapus</button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>

          <?php if (!$daftar): ?>
          <tr>
            <td colspan="6" class="text-center text-secondary py-4">
              Data layanan tidak ditemukan.
            </td>
          </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
