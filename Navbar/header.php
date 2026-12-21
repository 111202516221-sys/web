<?php
// =====================================================================
// header.php — bagian ATAS semua halaman (navbar + pesan flash).
// Halaman lain meng-include file ini SETELAH memproses POST/redirect,
// contoh di paling bawah bagian PHP halaman:
//     include __DIR__ . '/header.php';
// Variabel opsional: $pageTitle untuk judul tab browser.
// File ini sengaja hanya urusan tampilan. Jangan taruh query berat
// di sini. Satu-satunya query kecil adalah jumlah isi keranjang.
// =====================================================================
$pageTitle = $pageTitle ?? 'Toko Online';
$user = current_user();

// Badge angka keranjang hanya relevan untuk pembeli yang login.
$keranjangCount = 0;
if ($user && $user['role'] === 'pembeli' && isset($pdo)) {
    $keranjangCount = cart_count($pdo);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> — Toko Online</title>
  <script src="<?= e(app_url('assets/theme.js')) ?>"></script>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <link href="<?= e(app_url('assets/theme.css')) ?>" rel="stylesheet">
<?php if (!empty($extraCss)): ?>
  <link href="<?= htmlspecialchars((string)$extraCss, ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
  <?php endif; ?>
</head>
<body class="d-flex flex-column min-vh-100">

<!-- ===================== NAVBAR ===================== -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark sticky-top">
  <div class="container">
<a class="navbar-brand fw-bold" href="<?= e(app_url('Index/index.php')) ?>">
      <i class="bi bi-shop"></i> Toko Online
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse"
            data-bs-target="#navbarUtama" aria-controls="navbarUtama"
            aria-expanded="false" aria-label="Buka menu">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="navbarUtama">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item">
<a class="nav-link" href="<?= e(app_url('Index/index.php')) ?>">Home</a>
        </li>

        <?php if ($user && $user['role'] === 'pembeli'): ?>
          <!-- Menu khusus PEMBELI -->
          <li class="nav-item">
<a class="nav-link" href="<?= e(app_url('Index/keranjang.php')) ?>">
              <i class="bi bi-cart"></i> Keranjang
              <?php if ($keranjangCount > 0): ?>
                <span class="badge bg-danger"><?= $keranjangCount ?></span>
              <?php endif; ?>
            </a>
          </li>
          <li class="nav-item">
<a class="nav-link" href="<?= e(app_url('Saller/pesanan_saya.php')) ?>">
              <i class="bi bi-bag-check"></i> Pesanan Saya
            </a>
          </li>
        <?php endif; ?>

        <?php if ($user && $user['role'] === 'penjual'): ?>
          <!-- Menu khusus PENJUAL -->
          <li class="nav-item">
<a class="nav-link" href="<?= e(app_url('Saller/penjual_produk.php')) ?>">
              <i class="bi bi-box-seam"></i> Produk Saya
            </a>
          </li>
          <li class="nav-item">
<a class="nav-link" href="<?= e(app_url('Saller/penjual_pesanan.php')) ?>">
              <i class="bi bi-inbox"></i> Pesanan Masuk
            </a>
          </li>
        <?php endif; ?>

<!-- Menu khusus ADMIN -->
        <?php if ($user && $user['role'] === 'admin'): ?>
          <li class="nav-item">
<a class="nav-link" href="<?= e(app_url('Admin/admin_dashboard.php')) ?>">
              <i class="bi bi-speedometer2"></i> Dashboard Admin
            </a>
          </li>
          <li class="nav-item">
<a class="nav-link" href="<?= e(app_url('Admin/admin_user.php')) ?>">
              <i class="bi bi-people"></i> Kelola Penjual &amp; User
            </a>
          </li>
          <li class="nav-item">
<a class="nav-link" href="<?= e(app_url('Admin/admin_produk.php')) ?>">
              <i class="bi bi-box-seam"></i> Semua Produk
            </a>
          </li>
          <li class="nav-item">
<a class="nav-link" href="<?= e(app_url('Admin/admin_pesanan.php')) ?>">
              <i class="bi bi-receipt"></i> Semua Pesanan
            </a>
          </li>
        <?php endif; ?>
      </ul>

      <ul class="navbar-nav ms-auto align-items-lg-center">
        <li class="nav-item me-lg-2 mb-2 mb-lg-0">
          <button class="btn btn-outline-light btn-sm" type="button"
                  data-theme-toggle aria-pressed="false" aria-label="Ubah mode warna">
            <i class="bi bi-moon-stars" aria-hidden="true"></i> Gelap
          </button>
        </li>
        <?php if ($user): ?>
          <li class="nav-item me-2 text-light small">
            Halo, <strong><?= e($user['nama']) ?></strong>
            <span class="badge bg-secondary text-capitalize"><?= e($user['role']) ?></span>
          </li>
          <li class="nav-item">
<a class="btn btn-outline-light btn-sm" href="<?= e(app_url('Koneksi/logout.php')) ?>">
              <i class="bi bi-box-arrow-right"></i> Logout
            </a>
          </li>
        <?php else: ?>
          <li class="nav-item me-2">
<a class="nav-link" href="<?= e(app_url('Koneksi/login.php')) ?>">Login</a>
          </li>
          <li class="nav-item">
<a class="btn btn-primary btn-sm" href="<?= e(app_url('Index/register.php')) ?>">Daftar</a>
          </li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>
<!-- =================== /NAVBAR =================== -->

<!-- Pesan flash (mis. "Pembayaran gagal") dicetak di sini lalu hilang. -->
<main class="container flex-grow-1 py-5">
  <?php foreach (get_flashes() as $flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
      <?= e($flash['message']) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
  <?php endforeach; ?>
