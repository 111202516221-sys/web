<?php
// =====================================================================
// index.php — halaman HOME / KATALOG PRODUK (halaman publik).
// Siapa pun bisa melihat daftar produk tanpa login.
// Tombol "Tambah ke Keranjang" hanya muncul untuk pembeli yang sudah
// login; pengunjung lain cukup membuka detail produk.
// Pencarian: ketik kata kunci di kotak search (query-string ?q=...).
// =====================================================================
// Aset banner produk (hanya dipakai halaman ini).
$extraCss = '../assets/banner_produk.css';
$extraJs  = '../assets/banner_produk.js';

require_once __DIR__ . '/../Koneksi/koneksi.php';
require_once __DIR__ . '/../functions.php';

$pageTitle = 'Home';

// Kata kunci pencarian dari URL (boleh kosong).
$q = trim((string)($_GET['q'] ?? ''));

// ---------------------------------------------------------------------
// Ambil produk yang aktif. WHERE p.aktif = 1 artinya produk yang
// dimatikan penjual/admin tidak tampil di katalog.
// Kalau ada kata kunci, saring nama/deskripsi dengan LIKE.
// Tanda ? tetap dipakai agar kata kunci tidak bisa menyusup ke SQL.
// ---------------------------------------------------------------------
$sql = 'SELECT p.*, u.nama AS nama_penjual
          FROM produk p
          JOIN users u ON u.id = p.penjual_id
         WHERE p.aktif = 1';
$params = [];
if ($q !== '') {
    $sql .= ' AND (p.nama LIKE ? OR p.deskripsi LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
$sql .= ' ORDER BY p.created_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$produks = $stmt->fetchAll();

include __DIR__ . '/../Navbar/header.php';
?>
<!-- ===================== HERO / JUDUL ===================== -->
<div class="p-3 mb-3 bg-white rounded shadow-sm text-center">
  <h1 class="text-center p-4 mb-3">Selamat Berbelanja di Toko Online</h1>
  <!-- Form pencarian: method GET agar kata kunci terlihat di URL (?q=...) -->
  <form method="get" class="d-flex justify-content-center">
    <div class="input-group" style="max-width: 520px;">
      <input class="form-control" type="search" name="q" placeholder="Cari produk..."
             value="<?= e($q) ?>">
      <button class="btn btn-primary" type="submit"><i class="bi bi-search"></i> Cari</button>
    </div>
  </form>
</div>

<?php if ($q === ''): ?>
  <?php include __DIR__ . '/banner_produk.php'; ?>
<?php endif; ?>

<!-- ===================== GRID PRODUK ===================== -->
<?php if (!$produks): ?>
  <div class="alert alert-warning text-center">
    Belum ada produk yang cocok<?= $q !== '' ? ' dengan pencarian "' . e($q) . '"' : '' ?>.
    <?php if ($q !== ''): ?>
      <a class="alert-link" href="index.php">Lihat semua produk</a>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-4 g-4">
    <?php foreach ($produks as $p): ?>
      <div class="col">
        <div class="card h-100 shadow-sm">
          <?php if (!empty($p['gambar'])): ?>
            <img src="../img/produk/<?= e($p['gambar']) ?>" class="card-img-top"
                 alt="<?= e($p['nama']) ?>" style="height:180px; object-fit:cover;">
          <?php else: ?>
            <!-- Tampilan pengganti kalau penjual belum upload gambar -->
            <div class="bg-secondary text-white d-flex align-items-center justify-content-center"
                 style="height:180px;">
              <i class="bi bi-image" style="font-size:3rem;"></i>
            </div>
          <?php endif; ?>

          <div class="card-body d-flex flex-column">
            <h5 class="card-title"><?= e($p['nama']) ?></h5>
            <p class="card-text text-muted small flex-grow-1">
              <?= e(mb_strimwidth((string)($p['deskripsi'] ?? ''), 0, 90, '...')) ?>
            </p>
            <p class="mb-1"><strong><?= rupiah((int)$p['harga']) ?></strong></p>
            <p class="mb-2 small">
              Stok: <?= (int)$p['stok'] > 0
                  ? '<span class="badge bg-success">' . (int)$p['stok'] . '</span>'
                  : '<span class="badge bg-danger">Habis</span>' ?>
              <span class="text-muted">· oleh <?= e($p['nama_penjual']) ?></span>
            </p>

            <div class="d-grid gap-2">
              <a class="btn btn-outline-primary btn-sm" href="../Saller/produk_detail.php?id=<?= (int)$p['id'] ?>">
                <i class="bi bi-eye"></i> Lihat Detail
              </a>

              <?php if (is_role('pembeli') && (int)$p['stok'] > 0): ?>
                <!-- Kirim ke keranjang.php aksi "tambah" (POST, bukan GET,
                     supaya tidak bisa dibatalkan/divalidasi dari URL). -->
                <form method="post" action="keranjang.php">
                  <?= csrf_field() ?>
                  <input type="hidden" name="aksi" value="tambah">
                  <input type="hidden" name="produk_id" value="<?= (int)$p['id'] ?>">
                  <input type="hidden" name="jumlah" value="1">
                  <button class="btn btn-primary btn-sm w-100" type="submit">
                    <i class="bi bi-cart-plus"></i> Tambah ke Keranjang
                  </button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/../Navbar/footer.php'; ?>
