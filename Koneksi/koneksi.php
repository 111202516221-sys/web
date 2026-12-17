<?php
$host = 'localhost';
$port = '3306';              // port [mysqld] di my.ini XAMPP komputer ini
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
