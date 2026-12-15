<?php
// =====================================================================
// admin_pesanan.php — ADMIN melihat SEMUA pesanan (pembeli & penjual).
// Aksi admin untuk pesanan bermasalah:
//   batalkan : status apa pun kecuali selesai/dibatalkan bisa
//              dibatalkan admin. Kalau pesanan sudah dibayar,
//              stok barang otomatis dikembalikan.
//   hapus    : HANYA pesanan yang belum pernah dibayar berhasil
//              (menunggu_pembayaran / pembayaran_gagal / dibatalkan
//              tanpa pembayaran berhasil). Pesanan yang sudah ada
//              uangnya tidak boleh hilang dari sistem.
// Filter status lewat dropdown (?status=...).
// =====================================================================
require_once __DIR__ . '/../Koneksi/koneksi.php';
require_once __DIR__ . '/../functions.php';

require_role(['admin']); // halaman khusus admin
$pageTitle = 'Semua Pesanan';

// Status yang artinya uang SUDAH masuk (stok sudah dikurangi saat itu).
$statusSudahDibayar = ['menunggu_pengiriman', 'disiapkan', 'dikirim', 'selesai'];

// ---------------------------------------------------------------------
// Bagian 1: proses aksi admin (POST), lalu redirect (pola PRG).
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi      = (string)($_POST['aksi'] ?? '');
    $pesananId = (int)($_POST['pesanan_id'] ?? 0);

    if ($aksi === 'batalkan') {
        try {
            $pdo->beginTransaction();

            // Kunci & ambil pesanan untuk mengecek statusnya sekarang.
            $stmt = $pdo->prepare('SELECT * FROM pesanan WHERE id = ? FOR UPDATE');
            $stmt->execute([$pesananId]);
            $pesanan = $stmt->fetch();

            if (!$pesanan) {
                throw new RuntimeException('Pesanan tidak ditemukan.');
            }
            if (in_array($pesanan['status'], ['selesai', 'dibatalkan'], true)) {
                throw new RuntimeException('Pesanan yang sudah selesai/dibatalkan tidak bisa dibatalkan lagi.');
            }

            // Sudah dibayar? Kembalikan stoknya (fungsi di functions.php).
            if (in_array($pesanan['status'], $statusSudahDibayar, true)) {
                kembalikan_stok($pdo, $pesananId);
            }

            $upd = $pdo->prepare("UPDATE pesanan SET status = 'dibatalkan' WHERE id = ?");
            $upd->execute([$pesananId]);
            $pdo->commit();

            flash('success', 'Pesanan #' . $pesananId . ' dibatalkan oleh admin.');
        } catch (RuntimeException $e) {
            $pdo->rollBack();
            flash('warning', $e->getMessage());
        }
    }

    if ($aksi === 'hapus') {
        // Ambil pesanan + hitung pembayaran berhasilnya sebagai pengaman.
        $stmt = $pdo->prepare('SELECT * FROM pesanan WHERE id = ?');
        $stmt->execute([$pesananId]);
        $pesanan = $stmt->fetch();

        $cekBayar = $pdo->prepare(
            "SELECT COUNT(*) FROM pembayaran WHERE pesanan_id = ? AND status = 'berhasil'"
        );
        $cekBayar->execute([$pesananId]);
        $pernahDibayar = (int)$cekBayar->fetchColumn() > 0;

        if (!$pesanan) {
            flash('danger', 'Pesanan tidak ditemukan.');
        } elseif ($pernahDibayar || in_array($pesanan['status'], $statusSudahDibayar, true)) {
            // Ada uang masuk -> pesanan TIDAK boleh dihapus dari sistem.
            flash('warning', 'Pesanan ini sudah pernah dibayar berhasil, jadi tidak bisa dihapus. Gunakan Batalkan bila perlu.');
        } else {
            // Belum pernah dibayar -> aman dihapus. Isi barang & riwayat
            // pembayaran gagal miliknya ikut terhapus (ON DELETE CASCADE).
            $del = $pdo->prepare('DELETE FROM pesanan WHERE id = ?');
            $del->execute([$pesananId]);
            flash('success', 'Pesanan #' . $pesananId . ' berhasil dihapus permanen.');
        }
    }

    redirect('admin_pesanan.php');
}

// ---------------------------------------------------------------------
// Bagian 2: daftar semua pesanan (GET), boleh difilter status.
// ---------------------------------------------------------------------
$statusFilter = trim((string)($_GET['status'] ?? ''));
$statusValid = ['', 'menunggu_pembayaran', 'pembayaran_gagal', 'menunggu_pengiriman',
                'disiapkan', 'dikirim', 'selesai', 'dibatalkan'];
if (!in_array($statusFilter, $statusValid, true)) {
    $statusFilter = '';
}

$sql = 'SELECT p.*, b.nama AS nama_pembeli, j.nama AS nama_penjual
          FROM pesanan p
          JOIN users b ON b.id = p.pembeli_id
          JOIN users j ON j.id = p.penjual_id';
$params = [];
if ($statusFilter !== '') {
    $sql .= ' WHERE p.status = ?';
    $params[] = $statusFilter;
}
$sql .= ' ORDER BY p.created_at DESC, p.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$pesanans = $stmt->fetchAll();

// Isi barang tiap pesanan (query per pesanan; cukup untuk skala kecil).
$stmtItem = $pdo->prepare('SELECT * FROM pesanan_item WHERE pesanan_id = ?');
$itemsPerPesanan = [];
foreach ($pesanans as $pesanan) {
    $stmtItem->execute([(int)$pesanan['id']]);
    $itemsPerPesanan[(int)$pesanan['id']] = $stmtItem->fetchAll();
}

include __DIR__ . '/../Navbar/header.php';
?>
<!-- ===================== SEMUA PESANAN ===================== -->
<h2 class="mb-3"><i class="bi bi-receipt"></i> Semua Pesanan</h2>

<form method="get" class="row g-2 mb-3" style="max-width:420px;">
  <div class="col-auto">
    <select class="form-select" name="status">
      <option value="">Semua Status</option>
      <?php foreach (array_slice($statusValid, 1) as $s): ?>
        <option value="<?= e($s) ?>" <?= $statusFilter === $s ? 'selected' : '' ?>>
          <?= e(status_label($s)['label']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-auto">
    <button class="btn btn-outline-primary" type="submit">Filter</button>
  </div>
</form>

<?php if (!$pesanans): ?>
  <div class="alert alert-warning text-center">
    Belum ada pesanan<?= $statusFilter !== '' ? ' dengan status ini' : '' ?>.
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

        <p class="mb-1 small">
          Pembeli: <strong><?= e($pesanan['nama_pembeli']) ?></strong> ·
          Penjual: <strong><?= e($pesanan['nama_penjual']) ?></strong>
          <?php if (!empty($pesanan['nomor_resi'])): ?>
            · Resi: <strong><?= e($pesanan['nomor_resi']) ?></strong>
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

        <div class="d-flex flex-wrap gap-2">
          <?php if (!in_array($pesanan['status'], ['selesai', 'dibatalkan'], true)): ?>
            <form method="post" onsubmit="return confirm('Batalkan pesanan #<?= (int)$pesanan['id'] ?>?');">
              <?= csrf_field() ?>
              <input type="hidden" name="aksi" value="batalkan">
              <input type="hidden" name="pesanan_id" value="<?= (int)$pesanan['id'] ?>">
              <button class="btn btn-outline-danger btn-sm" type="submit">Batalkan Pesanan</button>
            </form>
          <?php endif; ?>

          <form method="post" onsubmit="return confirm('Hapus permanen pesanan #<?= (int)$pesanan['id'] ?>? Hanya bisa untuk pesanan yang belum pernah dibayar.');">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="hapus">
            <input type="hidden" name="pesanan_id" value="<?= (int)$pesanan['id'] ?>">
            <button class="btn btn-outline-dark btn-sm" type="submit">
              <i class="bi bi-trash"></i> Hapus Pesanan
            </button>
          </form>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
<?php endif; ?>

<?php include __DIR__ . '/../Navbar/footer.php'; ?>
