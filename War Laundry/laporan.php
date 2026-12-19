<?php
// Laporan Pemilik: jenis laporan Harian / Mingguan / Bulanan / Rentang tanggal (GET).
// Pemasukan dihitung dari tanggal bayar, jumlah pesanan dari tanggal masuk.
// Perhitungan periode & query ada di includes/laporan-data.php (dipakai juga oleh export Excel & PDF).
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/laporan-data.php';
$user = wajib_peran('pemilik');
$pdo  = db();

$periode = periode_laporan($_GET);
if (!$periode['valid']) {
    set_flash('danger', 'Periode tidak valid, laporan ditampilkan untuk hari ini.');
}
$jenis = $periode['jenis'];
$mulai = $periode['mulai'];
$akhir = $periode['akhir'];
$nilai = $periode['nilai'];
$periode_label = $periode['label'];

// Satu sumber data yang sama dengan export Excel & PDF (includes/laporan-data.php)
$laporan      = laporan_lengkap($pdo, $periode);
$bayar        = $laporan['bayar'];
$pemasukan    = $laporan['ringkasan']['pemasukan'];
$jumlah_bayar = $laporan['jumlah_bayar'];
$ps           = $laporan['ps'];
$transaksi    = $laporan['transaksi'];

// Rincian per hari untuk laporan mingguan, bulanan, dan rentang lebih dari 1 hari
$pakai_rincian = $laporan['pakai_rincian'];
$harian        = $laporan['harian'];
$total_harian  = $laporan['total_harian'];

$url_excel = 'export-laporan.php?' . http_build_query($periode['param']);
$url_pdf   = 'export-laporan-pdf.php?' . http_build_query($periode['param']);
$ada_data  = $laporan['ada_data'];

$judul   = 'Laporan';
$halaman = 'laporan';
require __DIR__ . '/includes/header.php';
?>

    <div class="page-head d-flex justify-content-between align-items-start flex-wrap gap-3">
      <div>
        <h1 class="page-title">Laporan Pemilik</h1>
        <p class="page-sub">Laporan <?= e(strtolower(JENIS_LAPORAN[$jenis])) ?> penerimaan dan ringkasan pesanan &middot; Periode <span id="periodeLabel"><?= e($periode_label) ?></span></p>
      </div>
      <div class="d-flex flex-wrap gap-2 no-print">
        <a class="btn btn-outline-primary" id="unduhExcel" href="<?= e($url_excel) ?>"><i class="bi bi-file-earmark-excel me-1"></i>Unduh Excel</a>
        <a class="btn btn-outline-primary" id="unduhPdf" href="<?= e($url_pdf) ?>"><i class="bi bi-file-earmark-pdf me-1"></i>Unduh PDF</a>
        <button type="button" class="btn btn-primary" id="cetakLaporan"><i class="bi bi-printer me-1"></i>Cetak laporan</button>
      </div>
    </div>
    <div class="card section-card mb-4 no-print"><div class="card-body">
      <h2 class="section-title">Filter periode</h2>
      <p class="section-sub">Pemasukan mengikuti tanggal pembayaran; jumlah pesanan mengikuti tanggal masuk. Laporan mingguan dihitung Senin sampai Minggu.</p>
      <form id="periodeForm" class="needs-validation" method="get" action="laporan.php" novalidate>
        <input type="hidden" name="jenis" id="jenisInput" value="<?= e($jenis) ?>">
        <div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="Jenis laporan">
<?php foreach (JENIS_LAPORAN as $kunci => $label_jenis): ?>
          <button type="button" class="chip<?= $jenis === $kunci ? ' active' : '' ?>" data-jenis-chip="<?= e($kunci) ?>" aria-pressed="<?= $jenis === $kunci ? 'true' : 'false' ?>"><?= e($label_jenis) ?></button>
<?php endforeach; ?>
        </div>
        <div class="row g-3 align-items-end">
          <!-- Hanya kelompok isian jenis yang aktif yang ditampilkan & dikirim (lainnya disabled) -->
          <div class="col-md-4" data-jenis-grup="harian"<?= $jenis === 'harian' ? '' : ' hidden' ?>>
            <label for="tglHarian" class="form-label">Tanggal</label>
            <input type="date" class="form-control" id="tglHarian" name="tanggal" value="<?= e($nilai['tanggal']) ?>" required<?= $jenis === 'harian' ? '' : ' disabled' ?>>
            <div class="invalid-feedback">Pilih tanggal laporan.</div>
          </div>
          <div class="col-md-4" data-jenis-grup="mingguan"<?= $jenis === 'mingguan' ? '' : ' hidden' ?>>
            <label for="mingguInput" class="form-label">Minggu (Senin–Minggu)</label>
            <input type="week" class="form-control" id="mingguInput" name="minggu" value="<?= e($nilai['minggu']) ?>" placeholder="2026-W50" required<?= $jenis === 'mingguan' ? '' : ' disabled' ?>>
            <div class="invalid-feedback">Pilih minggu laporan.</div>
          </div>
          <div class="col-md-4" data-jenis-grup="bulanan"<?= $jenis === 'bulanan' ? '' : ' hidden' ?>>
            <label for="bulanInput" class="form-label">Bulan</label>
            <input type="month" class="form-control" id="bulanInput" name="bulan" value="<?= e($nilai['bulan']) ?>" placeholder="2026-12" required<?= $jenis === 'bulanan' ? '' : ' disabled' ?>>
            <div class="invalid-feedback">Pilih bulan dan tahun laporan.</div>
          </div>
          <div class="col-md-4" data-jenis-grup="rentang"<?= $jenis === 'rentang' ? '' : ' hidden' ?>>
            <label for="tglMulai" class="form-label">Tanggal mulai</label>
            <input type="date" class="form-control" id="tglMulai" name="mulai" value="<?= e($nilai['mulai']) ?>" required<?= $jenis === 'rentang' ? '' : ' disabled' ?>>
            <div class="invalid-feedback">Tanggal mulai wajib diisi.</div>
          </div>
          <div class="col-md-4" data-jenis-grup="rentang"<?= $jenis === 'rentang' ? '' : ' hidden' ?>>
            <label for="tglAkhir" class="form-label">Tanggal akhir</label>
            <input type="date" class="form-control" id="tglAkhir" name="akhir" value="<?= e($nilai['akhir']) ?>" required<?= $jenis === 'rentang' ? '' : ' disabled' ?>>
            <div class="invalid-feedback" id="akhirFb">Tanggal akhir wajib diisi.</div>
          </div>
          <div class="col-md-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary">Tampilkan</button>
            <button type="button" class="btn btn-outline-secondary" id="resetPeriode">Atur ulang</button>
          </div>
        </div>
      </form>
    </div></div>

    <div id="laporanKosong" class="alert alert-warning"<?= $ada_data ? ' hidden' : '' ?>>Data tidak ditemukan untuk periode yang dipilih.</div>

    <div id="laporanData" class="print-area"<?= $ada_data ? '' : ' hidden' ?>>
      <div class="row g-3 mb-4">
        <div class="col-md-4"><div class="card stat-card stat-highlight h-100"><div class="card-body">
          <div class="stat-label">Total pemasukan</div><div class="stat-value"><?= e(rupiah($pemasukan)) ?></div><div class="stat-sub">Tunai <?= e(rupiah($bayar['tunai'])) ?> + transfer <?= e(rupiah($bayar['transfer'])) ?></div></div></div></div>
        <div class="col-md-4"><div class="card stat-card h-100"><div class="card-body">
          <div class="stat-label">Total tagihan</div><div class="stat-value"><?= e(rupiah($ps['total'])) ?></div><div class="stat-sub"><?= (int) $ps['jumlah'] ?> pesanan diterima dalam periode</div></div></div></div>
        <div class="col-md-4"><div class="card stat-card h-100"><div class="card-body">
          <div class="stat-label">Sisa tagihan</div><div class="stat-value"><?= e(rupiah($ps['sisa'])) ?></div><div class="stat-sub"><?= (int) $ps['belum'] ?> pesanan belum lunas</div></div></div></div>
      </div>

<?php if ($pakai_rincian): ?>
      <div class="card section-card mb-4"><div class="card-body">
        <h2 class="section-title">Rincian per hari</h2>
        <p class="section-sub">Pesanan masuk, berat, dan tagihan menurut tanggal masuk; pemasukan menurut tanggal pembayaran.</p>
        <div class="table-responsive">
          <table class="table table-hover align-middle app-table" id="rincianHarian">
            <thead><tr><th>Tanggal</th><th class="text-end">Pesanan masuk</th><th class="text-end">Berat (kg)</th><th class="text-end">Total tagihan</th><th class="text-end">Pemasukan</th></tr></thead>
            <tbody>
<?php foreach ($harian as $h): ?>
<tr<?= $h['pesanan'] === 0 && $h['pemasukan'] === 0 ? ' class="text-secondary"' : '' ?>><td><?= e(tanggal_indo($h['tanggal'], false, true)) ?></td><td class="text-end"><?= $h['pesanan'] ?></td><td class="text-end"><?= e(format_kg($h['berat'])) ?></td><td class="text-end"><?= e(rupiah($h['tagihan'])) ?></td><td class="text-end"><?= e(rupiah($h['pemasukan'])) ?></td></tr>
<?php endforeach; ?>
            </tbody>
            <tfoot><tr class="fw-semibold"><td>Total</td><td class="text-end"><?= $total_harian['pesanan'] ?></td><td class="text-end"><?= e(format_kg($total_harian['berat'])) ?></td><td class="text-end"><?= e(rupiah($total_harian['tagihan'])) ?></td><td class="text-end"><?= e(rupiah($total_harian['pemasukan'])) ?></td></tr></tfoot>
          </table>
        </div>
      </div></div>
<?php endif; ?>

      <div class="card section-card mb-4"><div class="card-body">
        <h2 class="section-title">Transaksi dan pembayaran</h2>
        <p class="section-sub">Semua pesanan masuk dan pembayaran pada <?= e($periode_label) ?>. Nilai Rp0 belum dihitung sebagai pemasukan.</p>
        <div class="table-responsive">
          <table class="table table-hover align-middle app-table">
            <thead><tr><th>No. pesanan</th><th>Pelanggan</th><th>Waktu bayar</th><th>Tagihan</th><th>Diterima</th><th>Metode</th><th>Pembayaran</th></tr></thead>
            <tbody>
<?php foreach ($transaksi as $t): ?>
<tr><td class="fw-semibold"><?= e($t['kode']) ?></td><td><?= e($t['nama']) ?></td><td><?= $t['waktu'] ? e($mulai === $akhir ? date('H.i', strtotime($t['waktu'])) : tanggal_pendek($t['waktu'])) : '&ndash;' ?></td><td><?= e(rupiah($t['total'])) ?></td><td><?= e(rupiah($t['nominal'])) ?></td><td><?= $t['metode'] ? e(ucfirst($t['metode'])) : '&ndash;' ?></td><td><?= badge_bayar($t['total'], $t['dibayar']) ?></td></tr>
<?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="d-flex justify-content-between flex-wrap gap-2 mt-2">
          <span class="text-secondary small"><?= (int) $ps['jumlah'] ?> pesanan &middot; <?= $jumlah_bayar ?> pembayaran diterima</span>
          <span class="fw-semibold">Total pemasukan: <?= e(rupiah($pemasukan)) ?></span>
        </div>
      </div></div>

      <div class="row g-3">
        <div class="col-lg-6"><div class="card section-card h-100"><div class="card-body">
          <h2 class="section-title">Ringkasan pesanan</h2>
          <ul class="list-unstyled kv-list mb-0">
            <li><span>Pesanan masuk / berat</span><span class="fw-semibold"><?= (int) $ps['jumlah'] ?> pesanan / <?= e(format_kg($ps['berat'])) ?> kg</span></li>
            <li><span>Pekerjaan aktif</span><span class="fw-semibold"><?= (int) $ps['aktif'] ?> pesanan</span></li>
            <li><span>Selesai dan diambil</span><span class="fw-semibold"><?= (int) $ps['selesai'] ?></span></li>
          </ul>
        </div></div></div>
        <div class="col-lg-6"><div class="card section-card h-100"><div class="card-body">
          <h2 class="section-title">Rekonsiliasi pembayaran</h2>
          <ul class="list-unstyled kv-list">
            <li><span>Lunas</span><span class="fw-semibold"><?= (int) $ps['lunas'] ?> pesanan &middot; <?= e(rupiah($ps['total_lunas'])) ?></span></li>
            <li><span>Belum lunas</span><span class="fw-semibold"><?= (int) $ps['belum'] ?> pesanan &middot; <?= e(rupiah($ps['total_belum'])) ?></span></li>
          </ul>
          <p class="text-secondary small mb-0"><?= e(rupiah($ps['total_lunas'])) ?> + <?= e(rupiah($ps['total_belum'])) ?> = <?= e(rupiah($ps['total'])) ?> total tagihan. Sisa yang belum dibayar <?= e(rupiah($ps['sisa'])) ?>.</p>
        </div></div></div>
      </div>
    </div>

<?php require __DIR__ . '/includes/footer.php'; ?>
