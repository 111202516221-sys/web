<?php
// =====================================================================
// login.php — halaman LOGIN untuk semua role (pembeli/penjual/admin).
// Alur: isi username+password -> cocokkan hash di database ->
// simpan identitas di session -> diarahkan dashboard.php, dan
// dashboard.php yang meneruskan ke halaman utama sesuai role.
// Berbeda dengan kode lama: password sekarang dicek dengan
// password_verify() dan role ikut disimpan, jadi satu halaman login
// bisa melayani 3 peran sekaligus.
// =====================================================================
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/../functions.php';

// Sudah login? Langsung ke dashboard.
if (current_user()) {
    redirect('dashboard.php');
}

$pageTitle = 'Login';
$error = '';
$usernameOld = '';

// ---------------------------------------------------------------------
// Bagian 1: proses form saat tombol "Login" ditekan (method POST).
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); // wajib: cek token keamanan form

    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $usernameOld = $username;

    // Cari user berdasarkan username. Tanda ? membuat query ini aman
    // dari SQL Injection (input tidak pernah menyatu dengan SQL).
    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    // password_verify membandingkan password asli dengan hash di DB.
    if ($user && password_verify($password, $user['password_hash'])) {
        if ((int)$user['aktif'] !== 1) {
            // Akun dimatikan admin (kolom aktif = 0). Tidak boleh masuk.
            $error = 'Akun ini dinonaktifkan. Hubungi admin toko.';
        } else {
            // Ganti ID session (cegah session fixation), lalu simpan
            // identitas user yang dipakai semua halaman setelah login.
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id'       => (int)$user['id'],
                'nama'     => $user['nama'],
                'username' => $user['username'],
                'email'    => $user['email'],
                'role'     => $user['role'],
            ];
            flash('success', 'Login berhasil. Selamat datang, ' . $user['nama'] . '!');
            redirect('dashboard.php');
        }
    } else {
        // Sengaja pesan generik: jangan beri tahu bagian mana yang salah
        // (username atau password), supaya tidak membantu penyerang.
        $error = 'Username atau password salah.';
    }
}

include __DIR__ . '/../Navbar/header.php';
?>
<!-- ===================== FORM LOGIN ===================== -->
<div class="row justify-content-center">
  <div class="col-md-5">
    <div class="card shadow-sm">
      <div class="card-body p-4">
        <h3 class="card-title mb-3"><i class="bi bi-box-arrow-in-right"></i> Login</h3>

        <?php if ($error): ?>
          <div class="alert alert-danger"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" autocomplete="off">
          <?= csrf_field() ?>

          <div class="mb-3">
            <label class="form-label" for="username">Username</label>
            <input class="form-control" id="username" name="username" required
                   value="<?= e($usernameOld) ?>">
          </div>

          <div class="mb-3">
            <label class="form-label" for="password">Password</label>
            <input class="form-control" type="password" id="password" name="password" required>
          </div>

          <button class="btn btn-primary w-100" type="submit">Login</button>
        </form>

        <p class="text-center mt-3 mb-0">
          Belum punya akun? <a href="register.php">Daftar di sini</a>
        </p>

        <!-- Info akun contoh, hanya untuk mempermudah mencoba aplikasi. -->
        <hr>
        <p class="small text-muted mb-0">
          Akun contoh: <code>admin/admin123</code> ·
          <code>penjual/penjual123</code> ·
          <code>pembeli/pembeli123</code>
        </p>
      </div>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../Navbar/footer.php'; ?>
