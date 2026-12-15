<?php
// =====================================================================
// pesanan_saya.php — daftar pesanan milik PEMBELI yang sedang login.
// Tiga aksi untuk pembeli, semuanya lewat POST + redirect (pola PRG):
//   bayar    : hanya tautan ke pembayaran.php (bukan aksi di sini)
//   batalkan : hanya untuk pesanan yang BELUM dibayar
//              (menunggu_pembayaran / pembayaran_gagal). Stok belum
//              dikurangi untuk status ini, jadi aman dibatalkan.
//   terima   : pesanan yang sedang "dikirim" -> "selesai"
// Setiap query SELALU memakai WHERE pembeli_id = ? milik user login,
// agar pembeli tidak bisa mengubah pesanan orang lain.
// =====================================================================
require_once __DIR__ . '/../Koneksi/koneksi.php';
require_once __DIR__ . '/../functions.php';

require_role(['pembeli']); // halaman khusus pembeli
$pageTitle = 'Pesanan Saya';
$pembeliId = (int)$_SESSION['user']['id'];

// ---------------------------------------------------------------------
// Bagian 1: proses aksi pembeli (POST), lalu redirect ke halaman ini.
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi      = (string)($_POST['aksi'] ?? '');
    $pesananId = (int)($_POST['pesanan_id'] ?? 0);

    if ($aksi === 'batalkan') {
        // UPDATE bersyarat: hanya jalan kalau statusnya memang masih
        // bisa dibatalkan. rowCount() memberi tahu apakah berhasil.
        $stmt = $pdo->prepare(
            "UPDATE pesanan SET status = 'dibatalkan'
              WHERE id = ? AND pembeli_id = ?
                AND status IN ('menunggu_pembayaran', 'pembayaran_gagal')"
        );
        $stmt->execute([$pesananId, $pembeliId]);

        if ($stmt->rowCount() > 0) {
            flash('success', 'Pesanan #' . $pesananId . ' dibatalkan.');
        } else {
            flash('warning', 'Pesanan tidak bisa dibatalkan (mungkin sudah dibayar atau bukan milik Anda).');
        }
    }

    if ($aksi === 'terima') {
        $stmt = $pdo->prepare(
            "UPDATE pesanan SET status = 'selesai'
              WHERE id = ? AND pembeli_id = ? AND status = 'dikirim'"
        );
        $stmt->execute([$pesananId, $pembeliId]);

        if ($stmt->rowCount() > 0) {
            flash('success', 'Pesanan #' . $pesananId . ' selesai. Terima kasih sudah belanja!');
        } else {
            flash('warning', 'Pesanan belum bisa dikonfirmasi diterima.');
        }
    }

    redirect('pesanan_saya.php');
}

// ---------------------------------------------------------------------
// Bagian 2: ambil semua pesanan pembeli ini (terbaru di atas).
// ---------------------------------------------------------------------
$stmt = $pdo->prepare(
    'SELECT p.*, u.nama AS nama_penjual
       FROM pesanan p JOIN users u ON u.id = p.penjual_id
      WHERE p.pembeli_id = ?
      ORDER BY p.created_at DESC, p.id DESC'
);
$stmt->execute([$pembeliId]);
$pesanans = $stmt->fetchAll();

// Ambil isi barang tiap pesanan. Untuk project kecil, query per
// pesanan seperti ini cukup dan mudah dibaca. Kalau pesanan sudah
// ribuan, baru pertimbangkan JOIN semua sekaligus.
$stmtItem = $pdo->prepare('SELECT * FROM pesanan_item WHERE pesanan_id = ?');
$itemsPerPesanan = [];
foreach ($pesanans as $pesanan) {
    $stmtItem->execute([(int)$pesanan['id']]);
    $itemsPerPesanan[(int)$pesanan['id']] = $stmtItem->fetchAll();
}

include __DIR__ . '/../Navbar/header.php';
?>
<!-- ===================== DAFTAR PESANAN SAYA ===================== -->
<h2 class="mb-3"><i class="bi bi-bag-check"></i> Pesanan Saya</h2>

<?php if (!$pesanans): ?>
  <div class="alert alert-warning text-center">
    Belum ada pesanan. <a class="alert-link" href="../Index/index.php">Mulai belanja di katalog</a>
  </div>
<?php else: ?>
  <?php foreach ($pesanans as $pesanan): ?>
    <?php $label = status_label($pesanan['status']); ?>
    <div class="card shadow-sm mb-3">
      <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
          <h5 class="mb-0">
            Pesanan #<?= (int)$pesanan['id'] ?>
            <small class="text-muted fs-6">· <?= e(date('d M Y H:i', strtotime($pesanan['created_at']))) ?></small>
          </h5>
          <span class="badge <?= e($label['class']) ?>"><?= e($label['label']) ?></span>
        </div>

        <p class="mb-1 small text-muted">
          Penjual: <strong class="text-dark"><?= e($pesanan['nama_penjual']) ?></strong>
          <?php if (!empty($pesanan['nomor_resi'])): ?>
            · Resi: <strong class="text-dark"><?= e($pesanan['nomor_resi']) ?></strong>
          <?php endif; ?>
          <?php if (!empty($pesanan['metode_pembayaran'])): ?>
            · Metode: <?= e($pesanan['metode_pembayaran']) ?>
          <?php endif; ?>
        </p>

        <ul class="list-group list-group-flush mb-2">
          <?php foreach ($itemsPerPesanan[(int)$pesanan['id']] as $item): ?>
            <li class="list-group-item d-flex justify-content-between py-1">
              <span><?= e($item['nama_produk']) ?> × <?= (int)$item['jumlah'] ?></span>
              <span><?= rupiah((int)$item['subtotal']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>

        <p class="fw-bold mb-2">Total: <?= rupiah((int)$pesanan['total']) ?></p>

        <!-- Tombol aksi berubah mengikuti status pesanan -->
        <div class="d-flex flex-wrap gap-2">
          <?php if (in_array($pesanan['status'], ['menunggu_pembayaran', 'pembayaran_gagal'], true)): ?>
            <a class="btn btn-success btn-sm" href="../Index/pembayaran.php?id=<?= (int)$pesanan['id'] ?>">
              <i class="bi bi-credit-card"></i>
              <?= $pesanan['status'] === 'pembayaran_gagal' ? 'Coba Bayar Lagi' : 'Bayar Sekarang' ?>
            </a>
            <form method="post" onsubmit="return confirm('Batalkan pesanan ini?');">
              <?= csrf_field() ?>
              <input type="hidden" name="aksi" value="batalkan">
              <input type="hidden" name="pesanan_id" value="<?= (int)$pesanan['id'] ?>">
              <button class="btn btn-outline-danger btn-sm" type="submit">Batalkan Pesanan</button>
            </form>

          <?php elseif ($pesanan['status'] === 'dikirim'): ?>
            <form method="post" onsubmit="return confirm('Konfirmasi barang sudah diterima?');">
              <?= csrf_field() ?>
              <input type="hidden" name="aksi" value="terima">
              <input type="hidden" name="pesanan_id" value="<?= (int)$pesanan['id'] ?>">
              <button class="btn btn-success btn-sm" type="submit">
                <i class="bi bi-check-circle"></i> Konfirmasi Barang Diterima
              </button>
            </form>

          <?php elseif ($pesanan['status'] === 'menunggu_pengiriman'): ?>
            <span class="text-muted small">Pembayaran berhasil. Menunggu penjual menyiapkan barang.</span>
          <?php elseif ($pesanan['status'] === 'disiapkan'): ?>
            <span class="text-muted small">Penjual sedang menyiapkan barang Anda.</span>
          <?php endif; ?>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
<?php endif; ?>

<?php include __DIR__ . '/../Navbar/footer.php'; ?>
