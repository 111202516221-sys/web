<?php
// =====================================================================
// register.php — halaman DAFTAR akun baru (pembeli / penjual).
// Alur: isi form -> cek -> simpan user (password di-hash) -> ke login.
// CATATAN AMAN: role 'admin' sengaja TIDAK bisa dipilih di sini.
// Admin hanya dibuat manual lewat database.sql, supaya sembarang
// orang tidak bisa mendaftarkan diri jadi admin.
// =====================================================================
require_once __DIR__ . '/../Koneksi/koneksi.php';
require_once __DIR__ . '/../functions.php';

// Kalau sudah login, tidak perlu daftar lagi.
if (current_user()) {
    redirect('../Koneksi/dashboard.php');
}

$pageTitle = 'Daftar';
$errors = [];   // daftar pesan error untuk ditampilkan di form
$old = ['nama' => '', 'username' => '', 'email' => '', 'role' => 'pembeli'];

// ---------------------------------------------------------------------
// Bagian 1: proses form saat tombol "Daftar" ditekan (method POST).
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); // wajib: cek token keamanan form

    // Ambil & rapikan input. (string) agar tidak error kalau kosong.
    $nama     = trim((string)($_POST['nama'] ?? ''));
    $username = trim((string)($_POST['username'] ?? ''));
    $email    = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $konfirm  = (string)($_POST['konfirmasi_password'] ?? '');
    $role     = (string)($_POST['role'] ?? 'pembeli');

    // Simpan untuk mengisi ulang form kalau ada error (kecuali password).
    $old = compact('nama', 'username', 'email', 'role');

    // --- Validasi satu per satu, kumpulkan semua error ---
    if ($nama === '') {
        $errors[] = 'Nama wajib diisi.';
    }
    if (!preg_match('/^[A-Za-z0-9_]{3,50}$/', $username)) {
        $errors[] = 'Username hanya boleh huruf, angka, dan garis bawah (3-50 karakter).';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Format email tidak benar.';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Password minimal 6 karakter.';
    }
    if ($password !== $konfirm) {
        $errors[] = 'Konfirmasi password tidak sama.';
    }
    if (!in_array($role, ['pembeli', 'penjual'], true)) {
        $errors[] = 'Role tidak valid.';
        $role = 'pembeli';
    }

    // --- Cek username/email belum dipakai (query memakai ? = aman) ---
    if (!$errors) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? OR email = ?');
        $stmt->execute([$username, $email]);
        if ($stmt->fetch()) {
            $errors[] = 'Username atau email sudah dipakai. Pakai yang lain.';
        }
    }

    // --- Kalau bersih, simpan user baru ---
    if (!$errors) {
        $stmt = $pdo->prepare(
            'INSERT INTO users (nama, username, email, password_hash, role)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $nama,
            $username,
            $email,
            password_hash($password, PASSWORD_DEFAULT), // jangan simpan password asli!
            $role,
        ]);

        flash('success', 'Akun berhasil dibuat. Silakan login.');
        redirect('../Koneksi/login.php');
    }
}

include __DIR__ . '/../Navbar/header.php';
?>
<!-- ===================== FORM DAFTAR ===================== -->
<div class="row justify-content-center">
  <div class="col-md-6">
    <div class="card shadow-sm">
      <div class="card-body p-4">
        <h3 class="card-title mb-3"><i class="bi bi-person-plus"></i> Daftar Akun</h3>

        <?php if ($errors): ?>
          <div class="alert alert-danger">
            <ul class="mb-0">
              <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <form method="post" autocomplete="off">
          <?= csrf_field() ?>

          <div class="mb-3">
            <label class="form-label" for="nama">Nama Lengkap</label>
            <input class="form-control" id="nama" name="nama" required
                   value="<?= e($old['nama']) ?>">
          </div>

          <div class="mb-3">
            <label class="form-label" for="username">Username</label>
            <input class="form-control" id="username" name="username" required
                   value="<?= e($old['username']) ?>">
          </div>

          <div class="mb-3">
            <label class="form-label" for="email">Email</label>
            <input class="form-control" type="email" id="email" name="email" required
                   value="<?= e($old['email']) ?>">
          </div>

          <div class="mb-3">
            <label class="form-label" for="role">Daftar sebagai</label>
            <select class="form-select" id="role" name="role">
              <option value="pembeli" <?= $old['role'] === 'pembeli' ? 'selected' : '' ?>>Pembeli</option>
              <option value="penjual" <?= $old['role'] === 'penjual' ? 'selected' : '' ?>>Penjual</option>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label" for="password">Password</label>
            <input class="form-control" type="password" id="password" name="password" required>
          </div>

          <div class="mb-3">
            <label class="form-label" for="konfirmasi_password">Konfirmasi Password</label>
            <input class="form-control" type="password" id="konfirmasi_password"
                   name="konfirmasi_password" required>
          </div>

          <button class="btn btn-primary w-100" type="submit">Daftar</button>
        </form>

        <p class="text-center mt-3 mb-0">
          Sudah punya akun? <a href="../Koneksi/login.php">Login di sini</a>
        </p>
      </div>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../Navbar/footer.php'; ?>
