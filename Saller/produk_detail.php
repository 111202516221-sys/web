<?php
// =====================================================================
// produk_detail.php — halaman DETAIL satu produk (?id=123).
// Pembeli bisa memilih jumlah lalu menekan "Tambah ke Keranjang".
// Proses tambah itu dilakukan file ini sendiri (method POST) sebelum
// HTML ditampilkan: pola yang sama dipakai hampir semua halaman:
//   1) proses POST dulu (di atas), 2) redirect, 3) baru tampilkan HTML.
// =====================================================================
require_once __DIR__ . '/../Koneksi/koneksi.php';
require_once __DIR__ . '/../functions.php';

$pageTitle = 'Detail Produk';

// ---------------------------------------------------------------------
// Bagian 0: ambil id produk dari URL & pastikan produknya ada.
// (int) memaksa nilai jadi angka, jadi ?id=abc atau ?id=1 OR 1=1 aman.
// ---------------------------------------------------------------------
$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    flash('warning', 'Produk tidak ditemukan.');
    redirect('../Index/index.php');
}

$stmt = $pdo->prepare(
    'SELECT p.*, u.nama AS nama_penjual
       FROM produk p JOIN users u ON u.id = p.penjual_id
      WHERE p.id = ? AND p.aktif = 1'
);
$stmt->execute([$id]);
$produk = $stmt->fetch();

if (!$produk) {
    flash('warning', 'Produk tidak ditemukan atau sudah tidak dijual.');
    redirect('../Index/index.php');
}

// ---------------------------------------------------------------------
// Bagian 1: proses "Tambah ke Keranjang" (POST dari form di bawah).
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_role(['pembeli']); // hanya pembeli yang boleh belanja
    csrf_check();

    $jumlah = (int)($_POST['jumlah'] ?? 1);
    if ($jumlah < 1) {
        $jumlah = 1;
    }

    // Cek jumlah yang sudah ada di keranjang + yang baru diminta.
    // Totalnya tidak boleh melebihi stok produk.
    $cek = $pdo->prepare('SELECT jumlah FROM keranjang WHERE pembeli_id = ? AND produk_id = ?');
    $cek->execute([$_SESSION['user']['id'], $id]);
    $sudahAda = (int)($cek->fetchColumn() ?: 0);

    if ($sudahAda + $jumlah > (int)$produk['stok']) {
        flash('danger', 'Jumlah melebihi stok yang tersedia (' . (int)$produk['stok'] . ').');
        redirect('produk_detail.php?id=' . $id);
    }

    // Upsert: kalau produk sudah ada di keranjang, tambahkan jumlahnya;
    // kalau belum, buat baris baru. (Kunci unik ada di tabel keranjang.)
    $stmt = $pdo->prepare(
        'INSERT INTO keranjang (pembeli_id, produk_id, jumlah)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE jumlah = jumlah + VALUES(jumlah)'
    );
    $stmt->execute([$_SESSION['user']['id'], $id, $jumlah]);

    flash('success', 'Produk ditambahkan ke keranjang.');
    redirect('../Index/keranjang.php'); // pola PRG: setelah POST selalu redirect
}

include __DIR__ . '/../Navbar/header.php';
?>
<!-- ===================== DETAIL PRODUK ===================== -->
<a class="btn btn-outline-secondary btn-sm mb-3" href="<?= e(app_url('Index/index.php')) ?>">
  <i class="bi bi-arrow-left"></i> Kembali ke Katalog
</a>

<div class="card shadow-sm">
  <div class="row g-0">
    <div class="col-md-5">
      <?php if (!empty($produk['gambar'])): ?>
        <img src="../img/produk/<?= e($produk['gambar']) ?>" class="img-fluid h-100"
             alt="<?= e($produk['nama']) ?>" style="object-fit:cover;">
      <?php else: ?>
        <div class="bg-secondary text-white d-flex align-items-center justify-content-center h-100"
             style="min-height:260px;">
          <i class="bi bi-image" style="font-size:4rem;"></i>
        </div>
      <?php endif; ?>
    </div>

    <div class="col-md-7">
      <div class="card-body">
        <h3 class="card-title"><?= e($produk['nama']) ?></h3>
        <p class="text-muted">Dijual oleh <strong><?= e($produk['nama_penjual']) ?></strong></p>
        <h4 class="text-primary"><?= rupiah((int)$produk['harga']) ?></h4>
        <p><?= nl2br(e($produk['deskripsi'] ?? '')) ?></p>
        <p>
          Stok: <?= (int)$produk['stok'] > 0
              ? '<span class="badge bg-success">' . (int)$produk['stok'] . ' tersedia</span>'
              : '<span class="badge bg-danger">Stok habis</span>' ?>
        </p>

        <?php if (is_role('pembeli')): ?>
          <?php if ((int)$produk['stok'] > 0): ?>
            <form method="post" class="row g-2 align-items-end" style="max-width:380px;">
              <?= csrf_field() ?>
              <div class="col-auto">
                <label class="form-label" for="jumlah">Jumlah</label>
                <input class="form-control" type="number" id="jumlah" name="jumlah"
                       value="1" min="1" max="<?= (int)$produk['stok'] ?>" required>
              </div>
              <div class="col-auto">
                <button class="btn btn-primary" type="submit">
                  <i class="bi bi-cart-plus"></i> Tambah ke Keranjang
                </button>
              </div>
            </form>
          <?php else: ?>
            <div class="alert alert-warning mb-0">Produk ini sedang habis. Coba lagi nanti.</div>
          <?php endif; ?>
        <?php elseif (!current_user()): ?>
<a class="btn btn-primary" href="<?= e(app_url('Koneksi/login.php')) ?>">Login untuk Membeli</a>
        <?php else: ?>
          <p class="text-muted mb-0">Akun <?= e($_SESSION['user']['role']) ?> tidak bisa membeli. Login dengan akun pembeli.</p>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../Navbar/footer.php'; ?>
