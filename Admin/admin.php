<?php
// =====================================================================
// admin.php — file lama dari Daily Journal (sudah diarsipkan).
// File ini sekarang hanya pengalihan: siapa pun yang membuka
// admin.php diarahkan ke dashboard.php, yang akan meneruskan ke
// halaman utama sesuai role (admin/pembeli/penjual) setelah login.
// ===================================================================== *//
require_once __DIR__ . '/../functions.php';
redirect('../Koneksi/dashboard.php');
