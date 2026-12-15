<?php
// =====================================================================
// penjual_pesanan.php — halaman PESANAN MASUK untuk penjual.
// Ini halaman utama penjual setelah login (lihat dashboard.php).
// Alur status yang ditangani penjual:
//   menunggu_pengiriman --(Terima & Siapkan)--> disiapkan
//   disiapkan           --(Kirim + nomor resi)--> dikirim
//   menunggu/disiapkan  --(Batalkan)--> dibatalkan (stok dikembalikan)
// SEMUA query dibatasi WHERE penjual_id = ? milik penjual yang login,
// jadi penjual hanya melihat & mengubah pesanannya sendiri.
// Setiap UPDATE juga memakai syarat status lama (WHERE status = ...)
// supaya pesanan tidak bisa "dilompati" statusnya. Contohnya tombol
// kirim hanya jalan bila status sekarang benar-benar "disiapkan".
// =====================================================================
require_once __DIR__ . '/../Koneksi/koneksi.php';
require_once __DIR__ . '/../functions.php';

require_role(['penjual']); // halaman khusus penjual
$pageTitle = 'Pesanan Masuk';
$penjualId = (int)$_SESSION['user']['id'];

// ---------------------------------------------------------------------
// Bagian 1: proses aksi penjual (POST), lalu redirect (pola PRG).
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi      = (string)($_POST['aksi'] ?? '');
    $pesananId = (int)($_POST['pesanan_id'] ?? 0);

    if ($aksi === 'siapkan') {
        // Penjual menerima pesanan -> mulai menyiapkan barang.
        $stmt = $pdo->prepare(
            "UPDATE pesanan SET status = 'disiapkan'
              WHERE id = ? AND penjual_id = ? AND status = 'menunggu_pengiriman'"
        );
        $stmt->execute([$pesananId, $penjualId]);

        flash(
            $stmt->rowCount() > 0 ? 'success' : 'warning',
            $stmt->rowCount() > 0
                ? 'Pesanan #' . $pesananId . ' diterima. Silakan siapkan barangnya.'
                : 'Pesanan tidak bisa disiapkan (status sudah berubah / bukan milik Anda).'
        );
    }

    if ($aksi === 'kirim') {
        $resi = trim((string)($_POST['nomor_resi'] ?? ''));
        if ($resi === '') {
            flash('danger', 'Nomor resi wajib diisi sebelum mengirim.');
            redirect('penjual_pesanan.php');
        }

        $stmt = $pdo->prepare(
            "UPDATE pesanan SET status = 'dikirim', nomor_resi = ?
              WHERE id = ? AND penjual_id = ? AND status = 'disiapkan'"
        );
        $stmt->execute([$resi, $pesananId, $penjualId]);

        flash(
            $stmt->rowCount() > 0 ? 'success' : 'warning',
            $stmt->rowCount() > 0
                ? 'Pesanan #' . $pesananId . ' dikirim dengan resi ' . $resi . '.'
                : 'Pesanan tidak bisa dikirim (status harus "Disiapkan").'
        );
    }

    if ($aksi === 'batalkan') {
        try {
            $pdo->beginTransaction();

            // Kunci baris pesanan ini dulu, lalu cek status & pemiliknya.
            $stmt = $pdo->prepare('SELECT * FROM pesanan WHERE id = ? AND penjual_id = ? FOR UPDATE');
            $stmt->execute([$pesananId, $penjualId]);
            $pesanan = $stmt->fetch();

            if (!$pesanan || !in_array($pesanan['status'], ['menunggu_pengiriman', 'disiapkan'], true)) {
                throw new RuntimeException('Pesanan tidak bisa dibatalkan pada status ini.');
            }

            // Pesanan sudah dibayar -> stok barang harus dikembalikan.
            // (Fungsi ini ada di functions.php, dipakai juga admin.)
            kembalikan_stok($pdo, $pesananId);

            $upd = $pdo->prepare("UPDATE pesanan SET status = 'dibatalkan' WHERE id = ?");
            $upd->execute([$pesananId]);
            $pdo->commit();

            flash('success', 'Pesanan #' . $pesananId . ' dibatalkan, stok dikembalikan.');
        } catch (RuntimeException $e) {
            $pdo->rollBack();
            flash('warning', $e->getMessage());
        }
    }

    redirect('penjual_pesanan.php');
}

// ---------------------------------------------------------------------
// Bagian 2: tampilkan pesanan masuk (GET).
// Boleh disaring berdasarkan status lewat dropdown (?status=...).
// ---------------------------------------------------------------------
$statusFilter = trim((string)($_GET['status'] ?? ''));
$statusValid = ['', 'menunggu_pengiriman', 'disiapkan', 'dikirim', 'selesai', 'pembayaran_gagal', 'menunggu_pembayaran', 'dibatalkan'];
if (!in_array($statusFilter, $statusValid, true)) {
    $statusFilter = '';
}

$sql = 'SELECT p.*, u.nama AS nama_pembeli
          FROM pesanan p JOIN users u ON u.id = p.pembeli_id
         WHERE p.penjual_id = ?';
$params = [$penjualId];
if ($statusFilter !== '') {
    $sql .= ' AND p.status = ?';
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
<!-- ===================== PESANAN MASUK ===================== -->
<h2 class="mb-3"><i class="bi bi-inbox"></i> Pesanan Masuk</h2>

<!-- Form filter status: method GET agar pilihan tampil di URL -->
<form method="get" class="row g-2 mb-3" style="max-width:420px;">
  <div class="col-auto">
    <select class="form-select" name="status">
      <option value="">Semua Status</option>
      <?php foreach (['menunggu_pengiriman','disiapkan','dikirim','selesai','dibatalkan'] as $s): ?>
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
          Pembeli: <strong><?= e($pesanan['nama_pembeli']) ?></strong><br>
          Alamat kirim: <?= e($pesanan['alamat']) ?>
          <?php if (!empty($pesanan['catatan'])): ?>
            <br>Catatan: <?= e($pesanan['catatan']) ?>
          <?php endif; ?>
          <?php if (!empty($pesanan['nomor_resi'])): ?>
            <br>Resi: <strong><?= e($pesanan['nomor_resi']) ?></strong>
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

        <!-- Tombol aksi penjual, muncul sesuai status pesanan -->
        <?php if ($pesanan['status'] === 'menunggu_pengiriman'): ?>
          <div class="d-flex flex-wrap gap-2">
            <form method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="aksi" value="siapkan">
              <input type="hidden" name="pesanan_id" value="<?= (int)$pesanan['id'] ?>">
              <button class="btn btn-primary btn-sm" type="submit">
                <i class="bi bi-check-circle"></i> Terima &amp; Siapkan Barang
              </button>
            </form>
            <form method="post" onsubmit="return confirm('Batalkan pesanan ini? Stok akan dikembalikan.');">
              <?= csrf_field() ?>
              <input type="hidden" name="aksi" value="batalkan">
              <input type="hidden" name="pesanan_id" value="<?= (int)$pesanan['id'] ?>">
              <button class="btn btn-outline-danger btn-sm" type="submit">Batalkan</button>
            </form>
          </div>

        <?php elseif ($pesanan['status'] === 'disiapkan'): ?>
          <form method="post" class="d-flex flex-wrap gap-2 align-items-end">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="kirim">
            <input type="hidden" name="pesanan_id" value="<?= (int)$pesanan['id'] ?>">
            <div>
              <label class="form-label small mb-1" for="resi_<?= (int)$pesanan['id'] ?>">Nomor Resi</label>
              <input class="form-control form-control-sm" id="resi_<?= (int)$pesanan['id'] ?>"
                     name="nomor_resi" required maxlength="100" placeholder="Isi nomor resi pengiriman">
            </div>
            <button class="btn btn-success btn-sm" type="submit">
              <i class="bi bi-truck"></i> Kirim Pesanan
            </button>
            <button class="btn btn-outline-danger btn-sm" type="submit"
                    form="formBatalkan<?= (int)$pesanan['id'] ?>">Batalkan</button>
          </form>
          <!-- Form batalkan terpisah agar tidak tercampur dengan form kirim -->
          <form id="formBatalkan<?= (int)$pesanan['id'] ?>" method="post" class="d-none"
                onsubmit="return confirm('Batalkan pesanan ini? Stok akan dikembalikan.');">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="batalkan">
            <input type="hidden" name="pesanan_id" value="<?= (int)$pesanan['id'] ?>">
          </form>

        <?php elseif ($pesanan['status'] === 'dikirim'): ?>
          <span class="text-muted small">Pesanan sudah dikirim. Menunggu pembeli mengonfirmasi penerimaan.</span>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
<?php endif; ?>

<?php include __DIR__ . '/../Navbar/footer.php'; ?>
