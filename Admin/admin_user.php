<?php
// =====================================================================
// admin_user.php — ADMIN mengelola data PENJUAL dan semua user.
// Aksi yang tersedia:
//   nonaktifkan / aktifkan lagi : akun ditandai aktif = 0 / 1.
//                                  Cara AMAN untuk "menghapus" penjual
//                                  bermasalah tanpa merusak riwayat.
//   hapus permanen              : hanya boleh untuk akun yang bersih
//                                  (bukan admin, bukan diri sendiri,
//                                  tidak punya produk & pesanan).
//                                  Kalau masih punya riwayat, hapus
//                                  DITOLAK dan admin disarankan memakai
//                                  nonaktifkan. Ini pengaman dari
//                                  foreign key RESTRICT di database.
// Filter role lewat URL: ?role=penjual / pembeli / admin
// =====================================================================
require_once __DIR__ . '/../Koneksi/koneksi.php';
require_once __DIR__ . '/../functions.php';

require_role(['admin']); // halaman khusus admin
$pageTitle = 'Kelola User';
$adminId = (int)$_SESSION['user']['id'];

// ---------------------------------------------------------------------
// Bagian 1: proses aksi admin (POST), lalu redirect (pola PRG).
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
      $aksi   = (string)($_POST['aksi'] ?? '');
      $userId = (int)($_POST['user_id'] ?? 0);

    // Cari user target lebih dulu untuk semua pengecekan pengaman.
      $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
      $stmt->execute([$userId]);
      $target = $stmt->fetch();

    if (!$target){
        flash('danger', 'User tidak ditemukan.');
        redirect('admin_user.php');
    }

    // PENGAMAN 1: admin tidak boleh menonaktifkan/menghapus dirinya sendiri.
    if ($userId === $adminId){
        flash('danger', 'Anda tidak bisa mengubah akun Anda sendiri dari halaman ini.');
        redirect('admin_user.php');
    }

    // PENGAMAN 2: akun admin lain juga tidak disentuh dari halaman ini.
    if ($target['role'] === 'admin'){
        flash('danger', 'Akun admin tidak bisa dinonaktifkan/dihapus dari halaman ini.');
        redirect('admin_user.php');
    }

    if ($aksi === 'toggle_aktif'){
        $aktifBaru = (int)$target['aktif'] === 1 ? 0 : 1;

        $pdo->beginTransaction();
        $upd = $pdo->prepare('UPDATE users SET aktif = ? WHERE id = ?');
        $upd->execute([$aktifBaru, $userId]);

        // Kalau penjual dinonaktifkan, produk-produknya ikut disembunyikan
        // dari katalog. Kalau diaktifkan lagi, produk dibiarkan apa adanya
        // (penjual bisa mengaktifkan sendiri produk yang memang diinginkan).
        if ($target['role'] === 'penjual' && $aktifBaru === 0){
            $updProduk = $pdo->prepare('UPDATE produk SET aktif = 0 WHERE penjual_id = ?');
            $updProduk->execute([$userId]);
        }

        $pdo->commit();

        flash('success', 'Akun ' . $target['username'] . ($aktifBaru === 1 ? ' diaktifkan kembali.' : ' dinonaktifkan.'));
        redirect('admin_user.php');
    }

    if ($aksi === 'hapus') {
        // PENGAMAN 3: cek riwayat. Akun yang sudah punya produk/pesanan
        // tidak boleh hilang permanen atau riwayat ikut rusak.
        $cekProduk = $pdo->prepare('SELECT COUNT(*) FROM produk WHERE penjual_id = ?');
        $cekProduk->execute([$userId]);
        $punyaProduk = (int)$cekProduk->fetchColumn() > 0;

        $cekPesanan = $pdo->prepare(
            'SELECT COUNT(*) FROM pesanan WHERE pembeli_id = ? OR penjual_id = ?'
        );
        $cekPesanan->execute([$userId, $userId]);
        $punyaPesanan = (int)$cekPesanan->fetchColumn() > 0;

        if ($punyaProduk || $punyaPesanan) {
            flash(
                'warning',
                'Akun ' . $target['username'] . ' tidak bisa dihapus permanen karena masih punya produk/pesanan. '
                . 'Gunakan tombol Nonaktifkan sebagai gantinya.'
            );
            redirect('admin_user.php');
        }
        
        // Bersih -> aman dihapus permanen (isi keranjangnya ikut terhapus
        // otomatis oleh database lewat ON DELETE CASCADE).
        $del = $pdo->prepare('DELETE FROM users WHERE id = ?');
        $del->execute([$userId]);
        flash('success', 'Akun ' . $target['username'] . ' berhasil dihapus permanen.');
        redirect('admin_user.php');
    }

    redirect('admin_user.php');
}

// ---------------------------------------------------------------------
// Bagian 2: daftar user (GET), boleh difilter per role.
// Kolom jumlah_produk & jumlah_pesanan memakai subquery agar admin
// langsung tahu akun mana yang masih punya riwayat.
// ---------------------------------------------------------------------
$filterRole = trim((string)($_GET['role'] ?? ''));
if (!in_array($filterRole, ['', 'admin', 'penjual', 'pembeli'], true)) {
    $filterRole = '';
}

$sql = 'SELECT u.*,
               (SELECT COUNT(*) FROM produk p WHERE p.penjual_id = u.id) AS jumlah_produk,
               (SELECT COUNT(*) FROM pesanan ps
                 WHERE ps.pembeli_id = u.id OR ps.penjual_id = u.id) AS jumlah_pesanan
          FROM users u';
$params = [];
if ($filterRole !== '') {
    $sql .= ' WHERE u.role = ?';
    $params[] = $filterRole;
}
$sql .= ' ORDER BY u.role, u.username';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

include __DIR__ . '/../Navbar/header.php';
?>
<!-- ===================== DAFTAR USER ===================== -->
<h2 class="mb-3"><i class="bi bi-people"></i> Kelola Penjual &amp; User</h2>

<!-- Tautan filter role -->
<div class="mb-3">
  <?php foreach (['' => 'Semua', 'penjual' => 'Penjual', 'pembeli' => 'Pembeli', 'admin' => 'Admin'] as $nilai => $label): ?>
    <a class="btn btn-sm <?= $filterRole === $nilai ? 'btn-primary' : 'btn-outline-primary' ?>"
       href="admin_user.php<?= $nilai !== '' ? '?role=' . e($nilai) : '' ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</div>

<div class="card shadow-sm">
  <div class="card-body">
    <?php if (!$users): ?>
      <p class="text-muted mb-0">Tidak ada user pada filter ini.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead>
            <tr>
              <th>Nama</th><th>Username</th><th>Email</th><th>Role</th>
              <th>Produk</th><th>Pesanan</th><th>Status</th><th style="width:250px;">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($users as $u): ?>
              <tr>
                <td><?= e($u['nama']) ?></td>
                <td><?= e($u['username']) ?></td>
                <td><?= e($u['email']) ?></td>
                <td><span class="badge bg-secondary text-capitalize"><?= e($u['role']) ?></span></td>
                <td><?= (int)$u['jumlah_produk'] ?></td>
                <td><?= (int)$u['jumlah_pesanan'] ?></td>
                <td>
                  <?= (int)$u['aktif'] === 1
                      ? '<span class="badge bg-success">Aktif</span>'
                      : '<span class="badge bg-danger">Nonaktif</span>' ?>
                </td>
                <td>
                  <?php if ((int)$u['id'] === $adminId): ?>
                    <span class="text-muted small">Akun Anda (admin)</span>
                  <?php elseif ($u['role'] === 'admin'): ?>
                    <span class="text-muted small">Admin lain (terkunci)</span>
                  <?php else: ?>
                    <div class="d-flex flex-wrap gap-1">
                      <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="toggle_aktif">
                        <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                        <button class="btn btn-sm btn-outline-warning" type="submit">
                          <?= (int)$u['aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>
                        </button>
                      </form>
                      <form method="post" onsubmit="return confirm('Hapus permanen akun <?= e(addslashes($u['username'])) ?>? Akun yang punya produk/pesanan akan ditolak sistem.');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="hapus">
                        <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                        <button class="btn btn-sm btn-outline-danger" type="submit">
                          <i class="bi bi-trash"></i> Hapus Permanen
                        </button>
                      </form>
                    </div>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<p class="text-muted small mt-3">
  Keterangan: akun dengan produk/pesanan tidak bisa dihapus permanen demi menjaga
  riwayat transaksi. Untuk penjual bermasalah, gunakan <strong>Nonaktifkan</strong> —
  produknya otomatis disembunyikan dari katalog dan penjual tidak bisa login.
</p>
<?php include __DIR__ . '/../Navbar/footer.php'; ?>
