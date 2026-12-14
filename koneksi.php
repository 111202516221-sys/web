<?php
// =====================================================================
// koneksi.php — satu-satunya tempat mengatur koneksi ke database.
// File lain cukup menulis:
//     require_once __DIR__ . '/koneksi.php';
// lalu memakai variabel $pdo untuk query.
//
// Kita pakai PDO (bukan mysqli) karena:
//   1. Semua query bisa memakai "prepared statement" (?) yang aman
//      dari SQL Injection. Tanda ? di query akan diisi aman oleh PDO.
//   2. Kalau error query, muncul pengecualian (exception) yang jelas.
//
// CARA EDIT AMAN:
//   - Ganti password/port di bawah ini sesuai XAMPP kamu.
//   - Di komputer ini file C:\xampp\mysql\bin\my.ini mengatur server
//     MySQL XAMPP berjalan di port 3307 (bagian [mysqld]). Port 3306
//     di komputer ini dipakai program MySQL lain yang bukan XAMPP.
//   - Kalau XAMPP kamu beda, sesuaikan angka port di bawah ini.
// =====================================================================

$host = 'localhost';
$port = '3307';              // port [mysqld] di my.ini XAMPP komputer ini
$user = 'root';              // user bawaan XAMPP
$pass = '';                  // password bawaan XAMPP biasanya kosong
$db   = 'toko_online';       // nama database dari file database.sql

$dsn = "mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4";

try {
    $pdo = new PDO($dsn, $user, $pass, [
        // Kalau query salah, langsung lempar Exception (mudah dilacak).
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        // Hasil query langsung berbentuk array asosiatif ['kolom' => nilai].
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        // Prepared statement asli ke server, bukan ditiru PHP.
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    // Jangan tampilkan detail error asli ke pengunjung (bisa membocorkan
    // nama database/user). Untuk belajar, pesan ini cukup memberi petunjuk.
    die('Koneksi database gagal. Pastikan MySQL (XAMPP) menyala dan database '
        . 'toko_online sudah di-import dari file database.sql.');
}
