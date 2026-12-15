<?php
// =====================================================================
// admin_dashboard.php — halaman utama ADMIN (ringkasan toko).
// Isinya hanya laporan hitungan (COUNT/SUM), tidak mengubah data.
// Admin mengelola data lewat halaman lain:
//   admin_user.php    -> kelola penjual & semua user
//   admin_produk.php  -> semua produk (nonaktifkan / hapus)
//   admin_pesanan.php -> semua pesanan   (batalkan / hapus yang aman)
// =====================================================================
require_once __DIR__ . '/../Koneksi/koneksi.php';
require_once __DIR__ . '/../functions.php';

require_role(['admin']); // halaman khusus admin
$pageTitle = 'Dashboard Admin';

// ---------------------------------------------------------------------
// Hitung-hitung untuk kartu ringkasan.
// COALESCE(..., 0) membuat hasil SUM yang kosong menjadi angka 0,
// bukan NULL, supaya tidak error saat ditampilkan.
// ---------------------------------------------------------------------
function hitung_satu(PDO $pdo, string $sql, array $params = []): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

  $jumlahPembeli  = hitung_satu($pdo, "SELECT COUNT(*) FROM users WHERE role = 'pembeli'");
  $jumlahPenjual  = hitung_satu($pdo, "SELECT COUNT(*) FROM users WHERE role = 'penjual'");
  $jumlahProduk   = hitung_satu($pdo, 'SELECT COUNT(*) FROM produk WHERE aktif = 1');
  $jumlahPesanan  = hitung_satu($pdo, 'SELECT COUNT(*) FROM pesanan');

// Pendapatan hanya dari pesanan yang SUDAH dibayar berhasil
// (status menunggu_pengiriman ke atas), bukan yang belum/gagal bayar.
$pendapatan = hitung_satu(
    $pdo,
    "SELECT COALESCE(SUM(total), 0) FROM pesanan
      WHERE status IN ('menunggu_pengiriman', 'disiapkan', 'dikirim', 'selesai')"
);

// Jumlah pesanan per status untuk tabel di bawah.
$perStatus = [];
$stmt = $pdo->query('SELECT status, COUNT(*) AS jumlah FROM pesanan GROUP BY status');
foreach ($stmt->fetchAll() as $row) {
    $perStatus[$row['status']] = (int)$row['jumlah'];
}

include __DIR__ . '/../Navbar/header.php';
?>
<!-- ===================== KARTU RINGKASAN ===================== -->
<h2 class="mb-3"><i class="bi bi-speedometer2"></i> Dashboard Admin</h2>

<div class="row row-cols-1 row-cols-md-3 row-cols-lg-5 g-3 mb-4">
  <?php
  // Daftar kartu: [label, angka, ikon, tautan]
  $kartus = [
    ['Pembeli', $jumlahPembeli, 'bi-person', 'admin_user.php?role=pembeli'],
    ['Penjual', $jumlahPenjual, 'bi-shop', 'admin_user.php?role=penjual'],
    ['Produk Aktif', $jumlahProduk, 'bi-box-seam', 'admin_produk.php'],
    ['Total Pesanan', $jumlahPesanan, 'bi-receipt', 'admin_pesanan.php'],
    ['Pendapatan (sudah dibayar)', rupiah($pendapatan), 'bi-cash-stack', 'admin_pesanan.php'],
  ];
  foreach ($kartus as [$label, $angka, $ikon, $tautan]):
  ?>
    <div class="col">
      <a class="text-decoration-none" href="<?= e($tautan) ?>">
        <div class="card shadow-sm h-100">
          <div class="card-body text-center">
            <i class="bi <?= e($ikon) ?> fs-2 text-primary"></i>
            <p class="fs-4 fw-bold mb-0"><?= e(is_int($angka) ? number_format($angka, 0, ',', '.') : $angka) ?></p>
            <p class="text-muted mb-0"><?= e($label) ?></p>
          </div>
        </div>
      </a>
    </div>
  <?php endforeach; ?>
</div>

<!-- ===================== PESANAN PER STATUS ===================== -->
<div class="card shadow-sm" style="max-width:520px;">
  <div class="card-body">
    <h5 class="card-title">Pesanan per Status</h5>
    <?php if (!$perStatus): ?>
      <p class="text-muted mb-0">Belum ada pesanan sama sekali.</p>
    <?php else: ?>
      <ul class="list-group list-group-flush">
        <?php foreach ($perStatus as $status => $jumlah): ?>
          <li class="list-group-item d-flex justify-content-between align-items-center">
            <span class="badge <?= e(status_label($status)['class']) ?>">
              <?= e(status_label($status)['label']) ?>
            </span>
            <strong><?= (int)$jumlah ?></strong>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</div>

<?php include __DIR__ . '/../Navbar/footer.php'; ?>
