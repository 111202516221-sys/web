<?php
// =====================================================================
// penjual_produk.php — halaman PRODUK SAYA milik penjual (CRUD).
//   Create : isi form atas -> Simpan = produk baru
//   Read   : tabel daftar produk sendiri di bawah
//   Update : klik "Edit" -> form yang sama terisi -> Simpan berubah
//   Delete : tombol hapus (dengan pengaman, lihat bagian hapus)
//
// SEMUA query di sini dibatasi WHERE penjual_id = ? milik penjual yang
// login. Artinya penjual tidak bisa mengubah/menghapus produk penjual
// lain walau menebak nomor id produknya.
//
// Upload gambar: hanya JPG/PNG/WebP, maks 2 MB, nama file dibuat acak
// dan disimpan ke folder img/produk/. Kalau tidak upload gambar,
// produk tetap bisa disimpan (gambar = NULL, tampil placeholder).
// =====================================================================
require_once __DIR__ . '/../Koneksi/koneksi.php';
require_once __DIR__ . '/../functions.php';

require_role(['penjual']); // halaman khusus penjual
$pageTitle = 'Produk Saya';
$penjualId = (int)$_SESSION['user']['id'];

// ---------------------------------------------------------------------
// Fungsi lokal: proses file gambar yang diupload.
// Mengembalikan nama file tersimpan, atau null kalau tidak ada file.
// Melempar RuntimeException dengan pesan ramah kalau file ditolak.
// ---------------------------------------------------------------------
function proses_upload_gambar(): ?string
{
    $file = $_FILES['gambar'] ?? null;

    // Tidak ada file yang dipilih (form tetap boleh disimpan).
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload gambar gagal. Coba file lain.');
    }
    if ($file['size'] > 2 * 1024 * 1024) { // maks 2 MB
        throw new RuntimeException('Ukuran gambar melebihi 2 MB.');
    }

    // Periksa tipe asli file (bukan hanya ekstensi) dengan mime_content_type.
    $tipeDiizinkan = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = mime_content_type($file['tmp_name']);
    if (!isset($tipeDiizinkan[$mime])) {
        throw new RuntimeException('Format gambar harus JPG, PNG, atau WebP.');
    }

    // Nama file acak supaya tidak bentrok & tidak bisa ditebak orang lain.
    $namaBaru = bin2hex(random_bytes(8)) . '.' . $tipeDiizinkan[$mime];
    $tujuan = __DIR__ . '/img/produk/' . $namaBaru;

    if (!move_uploaded_file($file['tmp_name'], $tujuan)) {
        throw new RuntimeException('Gambar gagal disimpan ke server.');
    }
    return $namaBaru;
}

// ---------------------------------------------------------------------
// Bagian 1: proses aksi POST (simpan / hapus / aktif-nonaktifkan).
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = (string)($_POST['aksi'] ?? '');

    // ----- Aksi SIMPAN: tambah produk baru atau ubah yang lama -----
    if ($aksi === 'simpan') {
        $produkId  = (int)($_POST['produk_id'] ?? 0); // 0 = produk baru
        $nama      = trim((string)($_POST['nama'] ?? ''));
        $deskripsi = trim((string)($_POST['deskripsi'] ?? ''));
        $harga     = (int)($_POST['harga'] ?? 0);
        $stok      = (int)($_POST['stok'] ?? 0);

        if ($nama === '' || $harga < 0 || $stok < 0) {
            flash('danger', 'Nama wajib diisi, harga dan stok tidak boleh negatif.');
            redirect('penjual_produk.php' . ($produkId > 0 ? '?edit=' . $produkId : ''));
        }

        try {
            $gambarBaru = proses_upload_gambar();
        } catch (RuntimeException $e) {
            flash('danger', $e->getMessage());
            redirect('penjual_produk.php' . ($produkId > 0 ? '?edit=' . $produkId : ''));
        }

        if ($produkId > 0) {
            // UPDATE produk sendiri. Gambar hanya diganti kalau ada upload baru.
            if ($gambarBaru !== null) {
                $stmt = $pdo->prepare(
                    'UPDATE produk SET nama = ?, deskripsi = ?, harga = ?, stok = ?, gambar = ?
                      WHERE id = ? AND penjual_id = ?'
                );
                $stmt->execute([$nama, $deskripsi, $harga, $stok, $gambarBaru, $produkId, $penjualId]);
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE produk SET nama = ?, deskripsi = ?, harga = ?, stok = ?
                      WHERE id = ? AND penjual_id = ?'
                );
                $stmt->execute([$nama, $deskripsi, $harga, $stok, $produkId, $penjualId]);
            }
            flash('success', 'Produk berhasil diperbarui.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO produk (penjual_id, nama, deskripsi, harga, stok, gambar)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$penjualId, $nama, $deskripsi, $harga, $stok, $gambarBaru]);
            flash('success', 'Produk baru berhasil ditambahkan.');
        }
        redirect('penjual_produk.php');
    }

    // ----- Aksi HAPUS: dengan pengaman -----
    if ($aksi === 'hapus') {
        $produkId = (int)($_POST['produk_id'] ?? 0);

        // Produk yang sudah pernah dipesan TIDAK dihapus permanen dari
        // database, karena riwayat pesanan penjual/pembeli/admin masih
        // membutuhkannya. Sebagai gantinya produk dinonaktifkan
        // (aktif = 0) sehingga hilang dari katalog tapi data aman.
        $cek = $pdo->prepare('SELECT COUNT(*) FROM pesanan_item WHERE produk_id = ?');
        $cek->execute([$produkId]);
        $pernahDipesan = (int)$cek->fetchColumn() > 0;

        if ($pernahDipesan) {
            $stmt = $pdo->prepare('UPDATE produk SET aktif = 0 WHERE id = ? AND penjual_id = ?');
            $stmt->execute([$produkId, $penjualId]);
            flash('warning', 'Produk sudah pernah dipesan, jadi hanya dinonaktifkan (tidak dihapus permanen) agar riwayat aman.');
        } else {
            // Belum pernah dipesan -> aman dihapus permanen.
            $stmt = $pdo->prepare('DELETE FROM produk WHERE id = ? AND penjual_id = ?');
            $stmt->execute([$produkId, $penjualId]);
            flash('success', 'Produk berhasil dihapus permanen.');
        }
        redirect('penjual_produk.php');
    }

    // ----- Aksi AKTIF / NONAKTIF: sembunyikan atau tampilkan lagi -----
    if ($aksi === 'toggle_aktif') {
        $produkId = (int)($_POST['produk_id'] ?? 0);
        $stmt = $pdo->prepare('UPDATE produk SET aktif = 1 - aktif WHERE id = ? AND penjual_id = ?');
        $stmt->execute([$produkId, $penjualId]);
        flash('success', 'Status produk diperbarui.');
        redirect('penjual_produk.php');
    }

    redirect('penjual_produk.php');
}

// ---------------------------------------------------------------------
// Bagian 2: siapkan data untuk ditampilkan (GET).
// $sedangEdit terisi kalau URL mengandung ?edit=<id> milik penjual ini.
// ---------------------------------------------------------------------
$sedangEdit = null;
$editId = (int)($_GET['edit'] ?? 0);
if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM produk WHERE id = ? AND penjual_id = ?');
    $stmt->execute([$editId, $penjualId]);
    $sedangEdit = $stmt->fetch() ?: null;
}

// Daftar produk sendiri, terbaru di atas.
$stmt = $pdo->prepare('SELECT * FROM produk WHERE penjual_id = ? ORDER BY created_at DESC, id DESC');
$stmt->execute([$penjualId]);
$produks = $stmt->fetchAll();

include __DIR__ . '/../Navbar/header.php';
?>
<!-- ===================== FORM TAMBAH / EDIT ===================== -->
<h2 class="mb-3"><i class="bi bi-box-seam"></i> Produk Saya</h2>

<div class="card shadow-sm mb-4">
  <div class="card-body">
    <h5 class="card-title">
      <?= $sedangEdit ? 'Edit Produk' : 'Tambah Produk Baru' ?>
    </h5>

    <!-- enctype wajib ada supaya file gambar ikut terkirim -->
    <form method="post" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="simpan">
      <input type="hidden" name="produk_id" value="<?= $sedangEdit ? (int)$sedangEdit['id'] : 0 ?>">

      <div class="mb-3">
        <label class="form-label" for="nama">Nama Produk *</label>
        <input class="form-control" id="nama" name="nama" required maxlength="150"
               value="<?= e($sedangEdit['nama'] ?? '') ?>">
      </div>

      <div class="mb-3">
        <label class="form-label" for="deskripsi">Deskripsi</label>
        <textarea class="form-control" id="deskripsi" name="deskripsi" rows="3"><?= e($sedangEdit['deskripsi'] ?? '') ?></textarea>
      </div>

      <div class="row">
        <div class="col-md-6 mb-3">
          <label class="form-label" for="harga">Harga (Rp) *</label>
          <input class="form-control" type="number" id="harga" name="harga" required min="0"
                 value="<?= e($sedangEdit['harga'] ?? '') ?>">
        </div>
        <div class="col-md-6 mb-3">
          <label class="form-label" for="stok">Stok *</label>
          <input class="form-control" type="number" id="stok" name="stok" required min="0"
                 value="<?= e($sedangEdit['stok'] ?? 0) ?>">
        </div>
      </div>

      <div class="mb-3">
        <label class="form-label" for="gambar">Gambar Produk (JPG/PNG/WebP, maks 2 MB)</label>
        <input class="form-control" type="file" id="gambar" name="gambar" accept=".jpg,.jpeg,.png,.webp">
        <?php if ($sedangEdit && !empty($sedangEdit['gambar'])): ?>
          <div class="form-text">
            Gambar sekarang: <strong><?= e($sedangEdit['gambar']) ?></strong>
            (kosongkan upload kalau tidak ingin mengganti)
          </div>
        <?php endif; ?>
      </div>

      <button class="btn btn-primary" type="submit">
        <i class="bi bi-save"></i> <?= $sedangEdit ? 'Simpan Perubahan' : 'Tambah Produk' ?>
      </button>
      <?php if ($sedangEdit): ?>
        <a class="btn btn-outline-secondary" href="penjual_produk.php">Batal Edit / Tambah Baru</a>
      <?php endif; ?>
    </form>
  </div>
</div>

<!-- ===================== DAFTAR PRODUK SENDIRI ===================== -->
<div class="card shadow-sm">
  <div class="card-body">
    <h5 class="card-title">Daftar Produk Anda</h5>
    <?php if (!$produks): ?>
      <p class="text-muted mb-0">Belum ada produk. Isi form di atas untuk menambah produk pertama Anda.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead>
            <tr><th>Gambar</th><th>Nama</th><th>Harga</th><th>Stok</th><th>Status</th><th style="width:260px;">Aksi</th></tr>
          </thead>
          <tbody>
            <?php foreach ($produks as $p): ?>
              <tr>
                <td style="width:70px;">
                  <?php if (!empty($p['gambar'])): ?>
                    <img src="img/produk/<?= e($p['gambar']) ?>" alt=""
                         style="width:56px; height:56px; object-fit:cover;" class="rounded">
                  <?php else: ?>
                    <span class="text-muted"><i class="bi bi-image fs-4"></i></span>
                  <?php endif; ?>
                </td>
                <td><?= e($p['nama']) ?></td>
                <td><?= rupiah((int)$p['harga']) ?></td>
                <td><?= (int)$p['stok'] ?></td>
                <td>
                  <?= (int)$p['aktif'] === 1
                      ? '<span class="badge bg-success">Aktif</span>'
                      : '<span class="badge bg-secondary">Nonaktif</span>' ?>
                </td>
                <td>
                  <div class="d-flex flex-wrap gap-1">
                    <a class="btn btn-sm btn-outline-primary"
                       href="penjual_produk.php?edit=<?= (int)$p['id'] ?>">
                      <i class="bi bi-pencil"></i> Edit
                    </a>

                    <form method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="aksi" value="toggle_aktif">
                      <input type="hidden" name="produk_id" value="<?= (int)$p['id'] ?>">
                      <button class="btn btn-sm btn-outline-warning" type="submit">
                        <?= (int)$p['aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>
                      </button>
                    </form>

                    <form method="post" onsubmit="return confirm('Hapus/nonaktifkan produk ini?');">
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
