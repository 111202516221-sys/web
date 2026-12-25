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
$kategori = trim((string)($_GET['kategori'] ?? ''));
$daftarKategori = kategori_produk();
$aliasKategori = [
    'pan' => 'wajan',
    'frying pan' => 'wajan',
    'cookware' => 'wajan',
    'knife' => 'pisau',
    'knives' => 'pisau',
    'spoon' => 'alat_dapur',
    'spoons' => 'alat_dapur',
    'sendok' => 'alat_dapur',
    'electronic' => 'elektronik_gas',
    'electronics' => 'elektronik_gas',
    'gas' => 'elektronik_gas',
    'electronics and gas' => 'elektronik_gas',
    'electronic and gas' => 'elektronik_gas',
];
if (!array_key_exists($kategori, $daftarKategori)) {
    $kategori = '';
}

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
    $sql .= ' AND (p.nama LIKE ? OR p.deskripsi LIKE ? OR p.subkategori LIKE ? OR p.kategori LIKE ?';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
    $alias = $aliasKategori[mb_strtolower($q)] ?? null;
    if ($alias !== null) {
        $sql .= ' OR p.kategori = ?';
        $params[] = $alias;
    }
    $sql .= ')';
}
if ($kategori !== '') {
    $sql .= ' AND p.kategori = ?';
    $params[] = $kategori;
}
$sql .= " ORDER BY CASE WHEN p.subkategori IS NULL OR TRIM(p.subkategori) = '' THEN 0 ELSE 1 END,
                   p.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$produks = $stmt->fetchAll();
$produkUtama = array_values(array_filter($produks, static function ($produk): bool {
    return trim((string)($produk['subkategori'] ?? '')) === '';
}));
$produkSubkategori = array_values(array_filter($produks, static function ($produk): bool {
    return trim((string)($produk['subkategori'] ?? '')) !== '';
}));

include __DIR__ . '/../Navbar/header.php';
?>
<!-- ===================== HERO / JUDUL ===================== -->
<div class="p-3 mb-3 rounded shadow-sm text-center">
  <h1 class="text-center p-4 mb-3">Selamat Berbelanja di Kitchen Station</h1>
  <form method="get" class="row g-2 justify-content-center mx-auto" style="max-width: 900px;">
    <div class="col-md-6">
      <label class="visually-hidden" for="cariProduk">Cari produk</label>
      <input class="form-control" id="cariProduk" type="search" name="q" placeholder="Cari nama, deskripsi, atau subkategori..."
             value="<?= e($q) ?>">
    </div>
    <div class="col-md-4">
      <label class="visually-hidden" for="kategoriProduk">Kategori produk</label>
      <select class="form-select" id="kategoriProduk" name="kategori">
        <option value="">Semua kategori</option>
        <?php foreach ($daftarKategori as $kode => $label): ?>
          <option value="<?= e($kode) ?>" <?= $kategori === $kode ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2 d-grid">
      <button class="btn btn-primary" type="submit"><i class="bi bi-search"></i> Cari</button>
    </div>
  </form>
</div>

<?php if ($q === '' && $kategori === ''): ?>
  <?php include __DIR__ . '/banner_produk.php'; ?>
<?php endif; ?>

<!-- ===================== GRID PRODUK ===================== -->
<?php if (!$produks): ?>
  <div class="alert alert-warning text-center">
    Belum ada produk yang cocok<?= $q !== '' ? ' dengan pencarian "' . e($q) . '"' : '' ?>
    <?= $kategori !== '' ? ' dalam kategori ' . e($daftarKategori[$kategori]) : '' ?>.
    <?php if ($q !== '' || $kategori !== ''): ?>
      <a class="alert-link" href="index.php">Lihat semua produk</a>
    <?php endif; ?>
  </div>
<?php else: ?>
  <?php foreach ([
      ['judul' => 'Produk utama', 'daftar' => $produkUtama],
      ['judul' => 'Produk berdasarkan subkategori', 'daftar' => $produkSubkategori],
  ] as $kelompok): ?>
    <?php if ($kelompok['daftar']): ?>
      <?php if ($produkSubkategori && $kelompok['judul'] === 'Produk berdasarkan subkategori'): ?>
        <h2 class="h4 mt-5 mb-3"><?= e($kelompok['judul']) ?></h2>
      <?php elseif ($produkSubkategori): ?>
        <h2 class="h4 mt-4 mb-3"><?= e($kelompok['judul']) ?></h2>
      <?php endif; ?>
      <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-4 g-4">
        <?php foreach ($kelompok['daftar'] as $p): ?>
          <div class="col">
            <div class="card h-100 shadow-sm">
              <?php if (!empty($p['gambar'])): ?>
                <img src="../img/produk/<?= e($p['gambar']) ?>" class="card-img-top"
                     alt="<?= e($p['nama']) ?>" style="height:180px; object-fit:cover;">
              <?php else: ?>
                <div class="bg-secondary text-white d-flex align-items-center justify-content-center"
                     style="height:180px;">
                  <i class="bi bi-image" style="font-size:3rem;"></i>
                </div>
              <?php endif; ?>

              <div class="card-body d-flex flex-column">
                <h5 class="card-title"><?= e($p['nama']) ?></h5>
                <div class="mb-2">
                  <span class="badge badge-category"><?= e($daftarKategori[$p['kategori']] ?? 'Peralatan Dapur') ?></span>
                  <?php if (!empty($p['subkategori'])): ?>
                    <span class="badge text-bg-info"><?= e($p['subkategori']) ?></span>
                  <?php endif; ?>
                </div>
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
  <?php endforeach; ?>
<?php endif; ?>

<?php include __DIR__ . '/../Navbar/footer.php'; ?>
