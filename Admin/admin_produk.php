<?php
// =====================================================================
// admin_produk.php — ADMIN melihat SEMUA produk dari semua penjual.
// Aksi admin untuk produk bermasalah:
//   nonaktifkan / aktifkan : produk hilang/tampil lagi di katalog
//   hapus                  : produk yang belum pernah dipesan dihapus
//                            permanen; yang sudah pernah dipesan hanya
//                            dinonaktifkan supaya riwayat pesanan aman
//                            (aturan yang sama seperti di penjual).
// Pencarian nama produk lewat ?q=... seperti di halaman Home.
// =====================================================================
require_once __DIR__ . '/../Koneksi/koneksi.php';
require_once __DIR__ . '/../functions.php';

require_role(['admin']); // halaman khusus admin
$pageTitle = 'Semua Produk';

// ---------------------------------------------------------------------
// Bagian 1: proses aksi admin (POST), lalu redirect (pola PRG).
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi     = (string)($_POST['aksi'] ?? '');
    $produkId = (int)($_POST['produk_id'] ?? 0);

    if ($aksi === 'toggle_aktif') {
        $stmt = $pdo->prepare('UPDATE produk SET aktif = 1 - aktif WHERE id = ?');
        $stmt->execute([$produkId]);
        flash('success', 'Status produk berhasil diubah.');
    }

    if ($aksi === 'hapus') {
        // Cek dulu: produk ini pernah muncul di pesanan orang?
        $cek = $pdo->prepare('SELECT COUNT(*) FROM pesanan_item WHERE produk_id = ?');
        $cek->execute([$produkId]);
        $pernahDipesan = (int)$cek->fetchColumn() > 0;

        if ($pernahDipesan) {
            // Sudah jadi riwayat transaksi -> sembunyikan saja.
            $stmt = $pdo->prepare('UPDATE produk SET aktif = 0 WHERE id = ?');
            $stmt->execute([$produkId]);
            flash('warning', 'Produk sudah pernah dipesan, jadi hanya dinonaktifkan (tidak dihapus permanen) agar riwayat aman.');
        } else {
            $stmt = $pdo->prepare('DELETE FROM produk WHERE id = ?');
            $stmt->execute([$produkId]);
            flash('success', 'Produk berhasil dihapus permanen.');
        }
    }

    redirect('admin_produk.php');
}

// ---------------------------------------------------------------------
// Bagian 2: daftar semua produk (GET), boleh dicari dengan ?q=...
// ---------------------------------------------------------------------
$q = trim((string)($_GET['q'] ?? ''));

$sql = 'SELECT p.*, u.nama AS nama_penjual, u.aktif AS penjual_aktif
          FROM produk p JOIN users u ON u.id = p.penjual_id';
$params = [];
if ($q !== '') {
    $sql .= ' WHERE p.nama LIKE ? OR p.deskripsi LIKE ?';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
$sql .= ' ORDER BY p.created_at DESC, p.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$produks = $stmt->fetchAll();

include __DIR__ . '/../Navbar/header.php';
?>
<!-- ===================== SEMUA PRODUK ===================== -->
<h2 class="mb-3"><i class="bi bi-box-seam"></i> Semua Produk</h2>

<form method="get" class="d-flex mb-3" style="max-width:420px;">
  <div class="input-group">
    <input class="form-control" type="search" name="q" placeholder="Cari produk..."
           value="<?= e($q) ?>">
    <button class="btn btn-primary" type="submit"><i class="bi bi-search"></i> Cari</button>
  </div>
</form>

<div class="card shadow-sm">
  <div class="card-body">
    <?php if (!$produks): ?>
      <p class="text-muted mb-0">Tidak ada produk yang cocok.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead>
            <tr><th>Nama</th><th>Penjual</th><th>Harga</th><th>Stok</th><th>Status</th><th style="width:230px;">Aksi</th></tr>
          </thead>
          <tbody>
            <?php foreach ($produks as $p): ?>
              <tr>
                <td>
                  <a href="../Saller/produk_detail.php?id=<?= (int)$p['id'] ?>"><?= e($p['nama']) ?></a>
                </td>
                <td>
                  <?= e($p['nama_penjual']) ?>
                  <?php if ((int)$p['penjual_aktif'] !== 1): ?>
                    <span class="badge bg-danger">penjual nonaktif</span>
                  <?php endif; ?>
                </td>
                <td><?= rupiah((int)$p['harga']) ?></td>
                <td><?= (int)$p['stok'] ?></td>
                <td>
                  <?= (int)$p['aktif'] === 1
                      ? '<span class="badge bg-success">Aktif</span>'
                      : '<span class="badge bg-secondary">Nonaktif</span>' ?>
                </td>
                <td>
                  <div class="d-flex flex-wrap gap-1">
                    <form method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="aksi" value="toggle_aktif">
                      <input type="hidden" name="produk_id" value="<?= (int)$p['id'] ?>">
                      <button class="btn btn-sm btn-outline-warning" type="submit">
                        <?= (int)$p['aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>
                      </button>
                    </form>
                    <form method="post" onsubmit="return confirm('Hapus/nonaktifkan produk <?= e(addslashes($p['nama'])) ?>?');">
                      <?= csrf_field() ?>
                      <input type="hidden" name="aksi" value="hapus">
                      <input type="hidden" name="produk_id" value="<?= (int)$p['id'] ?>">
                      <button class="btn btn-sm btn-outline-danger" type="submit">
                        <i class="bi bi-trash"></i> Hapus
                      </button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php include __DIR__ . '/../Navbar/footer.php'; ?>
