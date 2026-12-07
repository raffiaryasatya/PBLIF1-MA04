
<?php
// Data Pelanggan: menampilkan seluruh pelanggan, pencarian, dan pagination.
require_once __DIR__ . '/includes/auth.php';

$user = wajib_peran('petugas');
$pdo  = db();

const PELANGGAN_PER_HALAMAN = 10;

// Membaca pencarian dari URL
$cari = trim(input_get('cari'));
$hal  = max(1, (int) input_get('hal'));

// Menyiapkan kondisi pencarian
$where  = '';
$params = [];

if ($cari !== '') {
    $where = ' WHERE nama LIKE ? OR telepon LIKE ? OR alamat LIKE ?';
    $pola  = '%' . addcslashes($cari, '%_\\') . '%';
    $params = [$pola, $pola, $pola];
}

// Menghitung seluruh pelanggan sesuai pencarian
$stmt = $pdo->prepare("SELECT COUNT(*) FROM pelanggan" . $where);
$stmt->execute($params);
$jumlah = (int) $stmt->fetchColumn();

// Menghitung ringkasan pelanggan
$total_pelanggan = (int) $pdo->query(
    'SELECT COUNT(*) FROM pelanggan'
)->fetchColumn();

$punya_pesanan = (int) $pdo->query(
    'SELECT COUNT(DISTINCT pelanggan_id) FROM pesanan'
)->fetchColumn();

$belum_pesanan = $total_pelanggan - $punya_pesanan;

// Pagination
$total_hal = max(1, (int) ceil($jumlah / PELANGGAN_PER_HALAMAN));
$hal       = min($hal, $total_hal);
$offset    = ($hal - 1) * PELANGGAN_PER_HALAMAN;

// Mengambil data pelanggan
$sql = "SELECT p.id, p.nama, p.telepon, p.alamat, p.created_at,
               COUNT(o.id) AS jumlah_pesanan
        FROM pelanggan p
        LEFT JOIN pesanan o ON o.pelanggan_id = p.id";

if ($cari !== '') {
    $sql .= ' WHERE p.nama LIKE ? OR p.telepon LIKE ? OR p.alamat LIKE ?';
}

$sql .= " GROUP BY p.id, p.nama, p.telepon, p.alamat, p.created_at
          ORDER BY p.nama ASC
          LIMIT " . PELANGGAN_PER_HALAMAN . " OFFSET " . (int) $offset;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$daftar = $stmt->fetchAll();

// Membuat URL pagination dengan pencarian yang sama
function url_pelanggan_hal(int $nomor): string
{
    global $cari;

    $q = array_filter([
        'cari' => $cari,
        'hal'  => $nomor > 1 ? $nomor : ''
    ]);

    return 'data-pelanggan.php' .
        ($q ? '?' . http_build_query($q) : '');
}

$judul   = 'Data Pelanggan';
$halaman = 'data-pelanggan';

require __DIR__ . '/includes/header.php';
?>

<div class="page-head d-flex justify-content-between align-items-start flex-wrap gap-3">
  <div>
    <h1 class="page-title">Data Pelanggan</h1>
    <p class="page-sub">
      Kelola dan lihat informasi pelanggan War Laundry.
    </p>
  </div>

  <a href="tambah-pelanggan.php" class="btn btn-primary">
    <i class="bi bi-plus-lg me-1"></i>Tambah Pelanggan
  </a>
</div>

<!-- Ringkasan pelanggan -->
<div class="row g-3 mb-4">

  <div class="col-md-4">
    <div class="card stat-card h-100">
      <div class="card-body">
        <div class="stat-label">Total pelanggan</div>
        <div class="stat-value"><?= $total_pelanggan ?></div>
        <div class="stat-sub">Seluruh data pelanggan</div>
      </div>
    </div>
  </div>

  <div class="col-md-4">
    <div class="card stat-card h-100">
      <div class="card-body">
        <div class="stat-label">Pelanggan dengan pesanan</div>
        <div class="stat-value"><?= $punya_pesanan ?></div>
        <div class="stat-sub">Pernah melakukan pemesanan</div>
      </div>
    </div>
  </div>

  <div class="col-md-4">
    <div class="card stat-card h-100">
      <div class="card-body">
        <div class="stat-label">Belum memiliki pesanan</div>
        <div class="stat-value"><?= $belum_pesanan ?></div>
        <div class="stat-sub">Belum pernah melakukan pemesanan</div>
      </div>
    </div>
  </div>

</div>

<!-- Pencarian dan daftar pelanggan -->
<div class="card section-card mb-4">
  <div class="card-body">

    <h2 class="section-title">Daftar pelanggan</h2>
    <p class="section-sub">
      Cari pelanggan berdasarkan nama, nomor telepon, atau alamat.
    </p>

    <form method="get" action="data-pelanggan.php" class="mb-3">
      <div class="row g-2">
        <div class="col-md-9">
          <input
            type="search"
            class="form-control"
            name="cari"
            placeholder="Cari nama, nomor telepon, atau alamat..."
            value="<?= e($cari) ?>"
          >
        </div>
        <div class="col-md-3 d-flex gap-2">
          <button type="submit" class="btn btn-primary flex-grow-1">
            <i class="bi bi-search me-1"></i>Cari
          </button>
          <a href="data-pelanggan.php" class="btn btn-outline-secondary">
            Reset
          </a>
        </div>
      </div>
    </form>

    <p class="section-sub mb-3">
      Menampilkan <?= count($daftar) ?> dari <?= $jumlah ?> pelanggan.
    </p>

    <div class="table-responsive">
      <table class="table table-hover align-middle app-table">
        <thead>
          <tr>
            <th>No.</th>
            <th>Nama pelanggan</th>
            <th>Nomor telepon</th>
            <th>Alamat</th>
            <th>Jumlah pesanan</th>
            <th>Tanggal terdaftar</th>
          </tr>
        </thead>

        <tbody>
          <?php foreach ($daftar as $i => $p): ?>
          <tr>
            <td><?= $offset + $i + 1 ?></td>
            <td class="fw-semibold"><?= e($p['nama']) ?></td>
            <td><?= e($p['telepon']) ?></td>
            <td><?= e($p['alamat']) ?></td>
            <td><?= (int) $p['jumlah_pesanan'] ?> pesanan</td>
            <td><?= e(tanggal_pendek($p['created_at'])) ?></td>
          </tr>
          <?php endforeach; ?>

          <?php if (!$daftar): ?>
          <tr>
            <td colspan="6" class="text-center text-secondary py-4">
              Data pelanggan tidak ditemukan.
            </td>
          </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- Pagination -->
    <?php if ($total_hal > 1): ?>
    <nav class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3"
         aria-label="Navigasi halaman">

      <span class="text-secondary small">
        Menampilkan <?= $offset + 1 ?>
        &ndash;<?= $offset + count($daftar) ?>
        dari <?= $jumlah ?> pelanggan
      </span>

      <ul class="pagination pagination-sm mb-0">

        <?php if ($hal > 1): ?>
        <li class="page-item">
          <a class="page-link" href="<?= e(url_pelanggan_hal($hal - 1)) ?>">
            Sebelumnya
          </a>
        </li>
        <?php else: ?>
        <li class="page-item disabled">
          <span class="page-link">Sebelumnya</span>
        </li>
        <?php endif; ?>

        <?php for ($i = 1; $i <= $total_hal; $i++): ?>
          <?php if ($i === $hal): ?>
          <li class="page-item active">
            <span class="page-link"><?= $i ?></span>
          </li>
          <?php else: ?>
          <li class="page-item">
            <a class="page-link" href="<?= e(url_pelanggan_hal($i)) ?>">
              <?= $i ?>
            </a>
          </li>
          <?php endif; ?>
        <?php endfor; ?>

        <?php if ($hal < $total_hal): ?>
        <li class="page-item">
          <a class="page-link" href="<?= e(url_pelanggan_hal($hal + 1)) ?>">
            Berikutnya
          </a>
        </li>
        <?php else: ?>
        <li class="page-item disabled">
          <span class="page-link">Berikutnya</span>
        </li>
        <?php endif; ?>

      </ul>
    </nav>
    <?php endif; ?>

  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
