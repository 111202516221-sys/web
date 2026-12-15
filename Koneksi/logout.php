<?php
// =====================================================================
// logout.php — keluar akun: hapus semua data session, lalu ke Home.
// Untuk project sekolah, logout lewat link (GET) seperti di navbar
// sudah cukup. Kalau mau lebih ketat, ubah link-nya jadi form POST
// + csrf_field(), lalu tambahkan csrf_check() di sini.
// =====================================================================
require_once __DIR__ . '/functions.php'; // fungsi ini sekaligus menjalankan session_start()

// Kosongkan lalu hancurkan session (user dianggap belum login lagi).
$_SESSION = [];
session_destroy();

// Buat session baru hanya untuk menaruh pesan "berhasil logout"
// yang akan ditampilkan sekali di halaman Home.
session_start();
flash('success', 'Anda sudah logout. Sampai jumpa!');

header('Location: Index/index.php');
exit;
