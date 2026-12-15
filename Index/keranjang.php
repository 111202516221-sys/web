<?php
// =====================================================================
// keranjang.php — halaman KERANJANG milik pembeli yang login.
// Semua perubahan keranjang lewat file ini (method POST):
//   aksi=tambah : tambah produk (dari Home / detail produk)
//   aksi=ubah   : ganti jumlah satu baris keranjang
//   aksi=hapus  : buang satu baris keranjang
// Setelah setiap POST kita redirect ke halaman ini lagi
// (pola PRG: Post-Redirect-Get) supaya refresh halaman tidak
// mengirim data yang sama dua kali.
// =====================================================================
require_once __DIR__ . '/../Koneksi/koneksi.php';
require_once __DIR__ . '/../functions.php';

require_role(['pembeli']); // halaman khusus pembeli
$pageTitle = 'Keranjang';
$pembeliId = (int)$_SESSION['user']['id'];

// ---------------------------------------------------------------------
// Bagian 1: proses SEMUA aksi POST, lalu redirect (pola PRG).
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = (string)($_POST['aksi'] ?? '');

    if ($aksi === 'tambah') {
        $produkId = (int)($_POST['produk_id'] ?? 0);
        $jumlah   = max(1, (int)($_POST['jumlah'] ?? 1));

        // Ambil produk; keranjang hanya boleh berisi produk aktif.
        $stmt = $pdo->prepare('SELECT * FROM produk WHERE id = ? AND aktif = 1');
        $stmt->execute([$produkId]);
        $produk = $stmt->fetch();

        if (!$produk) {
            flash('danger', 'Produk tidak ditemukan.');
            redirect('index.php');
        }

        // Jumlah lama di keranjang + jumlah baru tidak boleh > stok.
        $cek = $pdo->prepare('SELECT jumlah FROM keranjang WHERE pembeli_id = ? AND produk_id = ?');
        $cek->execute([$pembeliId, $produkId]);
        $sudahAda = (int)($cek->fetchColumn() ?: 0);

        if ($sudahAda + $jumlah > (int)$produk['stok']) {
            flash('danger', 'Jumlah melebihi stok "' . $produk['nama'] . '".');
            redirect('keranjang.php');
        }

        // Upsert: sudah ada -> jumlah ditambah; belum ada -> buat baru.
        $stmt = $pdo->prepare(
            'INSERT INTO keranjang (pembeli_id, produk_id, jumlah)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE jumlah = jumlah + VALUES(jumlah)'
        );
        $stmt->execute([$pembeliId, $produkId, $jumlah]);
        flash('success', 'Produk ditambahkan ke keranjang.');
    }

    if ($aksi === 'ubah') {
        $keranjangId = (int)($_POST['keranjang_id'] ?? 0);
        $jumlah      = (int)($_POST['jumlah'] ?? 0);

        // Ambil baris keranjang MILIK pembeli ini + stok produknya.
        // WHERE pembeli_id = ? wajib ada, supaya tidak bisa mengubah
        // keranjang milik orang lain hanya dengan menebak id.
        $stmt = $pdo->prepare(
            'SELECT k.*, p.stok FROM keranjang k
               JOIN produk p ON p.id = k.produk_id
              WHERE k.id = ? AND k.pembeli_id = ?'
        );
        $stmt->execute([$keranjangId, $pembeliId]);
        $baris = $stmt->fetch();

        if (!$baris) {
            flash('danger', 'Item keranjang tidak ditemukan.');
        } elseif ($jumlah <= 0) {
            // Jumlah 0 berarti hapus item.
            $del = $pdo->prepare('DELETE FROM keranjang WHERE id = ? AND pembeli_id = ?');
            $del->execute([$keranjangId, $pembeliId]);
            flash('success', 'Item dihapus dari keranjang.');
        } elseif ($jumlah > (int)$baris['stok']) {
            flash('danger', 'Jumlah melebihi stok yang tersedia.');
        } else {
            $upd = $pdo->prepare('UPDATE keranjang SET jumlah = ? WHERE id = ? AND pembeli_id = ?');
            $upd->execute([$jumlah, $keranjangId, $pembeliId]);
            flash('success', 'Jumlah keranjang diperbarui.');
        }
    }

    if ($aksi === 'hapus') {
        $keranjangId = (int)($_POST['keranjang_id'] ?? 0);
        $del = $pdo->prepare('DELETE FROM keranjang WHERE id = ? AND pembeli_id = ?');
        $del->execute([$keranjangId, $pembeliId]);
        flash('success', 'Item dihapus dari keranjang.');
    }

    redirect('keranjang.php'); // selesai POST -> kembali ke tampilan
}

// ---------------------------------------------------------------------
// Bagian 2: tampilkan isi keranjang (untuk request GET).
// Urutkan per penjual karena saat checkout pesanan dipecah per penjual.
// ---------------------------------------------------------------------
$stmt = $pdo->prepare(
    'SELECT k.id AS keranjang_id, k.jumlah, k.produk_id,
            p.nama, p.harga, p.stok, p.gambar, u.nama AS nama_penjual
       FROM keranjang k
       JOIN produk p ON p.id = k.produk_id
       JOIN users u  ON u.id = p.penjual_id
      WHERE k.pembeli_id = ?
      ORDER BY p.penjual_id, p.nama'
);
$stmt->execute([$pembeliId]);
$items = $stmt->fetchAll();

$total = 0;
foreach ($items as $item) {
    $total += (int)$item['harga'] * (int)$item['jumlah'];
}

include __DIR__ . '/../Navbar/header.php';
?>
<!-- ===================== ISI KERANJANG ===================== -->
<h2 class="mb-3"><i class="bi bi-cart"></i> Keranjang Saya</h2>

<?php if (!$items): ?>
  <div class="alert alert-warning text-center">
    Keranjang masih kosong.
    <a class="alert-link" href="index.php">Belanja dulu di katalog</a>
  </div>
<?php else: ?>
  <div class="table-responsive">
    <table class="table table-striped align-middle bg-white shadow-sm">
      <thead>
        <tr>
          <th>Produk</th><th>Penjual</th><th>Harga</th>
          <th style="width:190px;">Jumlah</th><th>Subtotal</th><th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($items as $item): ?>
          <tr>
            <td>
              <a href="../Saller/produk_detail.php?id=<?= (int)$item['produk_id'] ?>">
                <?= e($item['nama']) ?>
              </a>
            </td>
            <td><?= e($item['nama_penjual']) ?></td>
            <td><?= rupiah((int)$item['harga']) ?></td>
            <td>
              <!-- Form ubah jumlah: tekan "Ubah" setelah mengganti angka -->
              <form method="post" class="d-flex gap-1">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="ubah">
                <input type="hidden" name="keranjang_id" value="<?= (int)$item['keranjang_id'] ?>">
                <input class="form-control form-control-sm" type="number" name="jumlah"
                       value="<?= (int)$item['jumlah'] ?>" min="0" max="<?= (int)$item['stok'] ?>">
                <button class="btn btn-sm btn-outline-primary" type="submit">Ubah</button>
              </form>
            </td>
            <td><?= rupiah((int)$item['harga'] * (int)$item['jumlah']) ?></td>
            <td>
              <!-- Form hapus item -->
              <form method="post" onsubmit="return confirm('Hapus item ini dari keranjang?');">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="hapus">
                <input type="hidden" name="keranjang_id" value="<?= (int)$item['keranjang_id'] ?>">
                <button class="btn btn-sm btn-outline-danger" type="submit">
                  <i class="bi bi-trash"></i>
                </button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <th colspan="4" class="text-end">Total (belum termasuk ongkir)</th>
          <th colspan="2"><?= rupiah($total) ?></th>
        </tr>
      </tfoot>
    </table>
  </div>

  <p class="text-muted small">
    Catatan: saat checkout, pesanan otomatis dipecah per penjual
    (satu penjual = satu pesanan) supaya tiap penjual hanya menangani barangnya sendiri.
  </p>

  <div class="d-flex gap-2">
    <a class="btn btn-outline-secondary" href="index.php">Lanjut Belanja</a>
    <a class="btn btn-primary" href="checkout.php">
      <i class="bi bi-bag-check"></i> Checkout
    </a>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/../Navbar/footer.php'; ?>
