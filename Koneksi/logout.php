<?php

require_once __DIR__ . '/../functions.php'; // fungsi ini sekaligus menjalankan session_start()

// Kosongkan lalu hancurkan session (user dianggap belum login lagi).
$_SESSION = [];
session_destroy();

// Buat session baru hanya untuk menaruh pesan "berhasil logout"
// yang akan ditampilkan sekali di halaman Home.
session_start();
flash('success', 'Anda sudah logout. Sampai jumpa!');

header('Location: ../Index/index.php');
exit;
