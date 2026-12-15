<?php
// =====================================================================
// dashboard.php — "pintu tengah" setelah login.
// Tugasnya hanya SATU: melihat role user lalu meneruskan ke halaman
// utama masing-masing:
//   admin   -> admin_dashboard.php
//   penjual -> penjual_pesanan.php (pesanan yang harus ditangani)
//   pembeli -> index.php (katalog / Home)
// Kalau kamu mau mengganti halaman awal setelah login, ubah alamat
// di switch bawah ini saja — tempatnya memang disengaja satu di sini.
// =====================================================================
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/../functions.php';

require_login(); // belum login -> dilempar ke login.php

switch ($_SESSION['user']['role']) {
    case 'admin':
        redirect('admin_dashboard.php');
        break;
    case 'penjual':
        redirect('penjual_pesanan.php');
        break;
    default: // pembeli
        redirect('index.php');
}
