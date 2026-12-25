<?php

function app_base_path(): string{
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $base = str_replace('\\', '/', dirname(dirname($script)));
    return $base === '.' || $base === '/' ? '' : rtrim($base, '/');
}

// ---------------------------------------------------------------------
// Session: login disimpan di session. session_start() hanya boleh
// dipanggil sekali dan harus sebelum ada output HTML apa pun.
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.use_strict_mode', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => app_base_path() . '/',
            'secure' => !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

// ---------------------------------------------------------------------
// e() : "escape" teks sebelum ditampilkan ke HTML.
// WAJIB dipakai setiap mencetak data dari database/input user
// (nama produk, alamat, nama user, dll) supaya tidak bisa disusupi kode jahat. 
    function e($value): string{
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }

// URL aplikasi otomatis menyesuaikan lokasi instalasi:
    function app_url(string $path): string{
        return app_base_path() . '/' . ltrim($path, '/');
    }

    function kategori_produk(): array{
        return [
            'pisau' => 'Pisau',
            'wajan' => 'Wajan / Cookware',
            'elektronik_gas' => 'Elektronik & Gas',
            'alat_dapur' => 'Sendok & Peralatan Dapur',
        ];
    }

// ---------------------------------------------------------------------
// mencegah website lain mengirim form diam-diam atas nama user yang sedang login.
// Setiap form POST wajib memanggil fungsi dan mencetaknya sebagai input hidden di dalam form,
    function csrf_token(): string{
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    function csrf_field(): string{
        return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
    }

    function csrf_check(): void{
        $token = $_POST['csrf_token'] ?? '';
        if (!hash_equals(csrf_token(), (string)$token)) {
            http_response_code(403);
            die('Token keamanan tidak valid. Kembali ke halaman sebelumnya lalu coba lagi.');
        }
    }

// ---------------------------------------------------------------------
// Flash message: pesan sekali-tampil setelah redirect.
// Contoh: flash('success', 'Pesanan berhasil dibuat.');
//         flash('danger', 'Stok tidak mencukupi.');
// Pesan akan dicetak oleh header.php lalu otomatis dihapus.
    function flash(string $type, string $message): void{
        $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
    }

    function get_flashes(): array{
        $flashes = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']); // pesan hanya tampil satu kali
        return $flashes;
    }

// ---------------------------------------------------------------------
// Redirect singkat. Selalu "exit" setelah redirect supaya kode di bawahnya tidak ikut jalan.
    function redirect(string $url): void{
        header('Location: ' . $url);
        exit;
    }

// ---------------------------------------------------------------------
// Data user yang sedang login (diisi saat login berhasil).
    function current_user(): ?array{
        return $_SESSION['user'] ?? null;
    }

    function is_role(string $role): bool{
        return isset($_SESSION['user']['role']) && $_SESSION['user']['role'] === $role;
    }

// ---------------------------------------------------------------------
// require_login(): halaman privat harus memanggil ini paling atas.
// Belum login -> dilempar ke login.php.
// require_role(['pembeli']): hanya role tertentu yang boleh masuk.
// Role lain -> dilempar ke dashboard.php (dashboard akan mengarahkan
// lagi ke halaman utama sesuai rolenya masing-masing).
    function require_login(): void{
        if (!current_user()) {
            flash('warning', 'Silakan login dulu untuk melanjutkan.');
            redirect(app_url('Koneksi/login.php'));
        }
    }

    function require_role(array $roles): void{
        require_login();
        if (!in_array($_SESSION['user']['role'], $roles, true)) {
            flash('danger', 'Halaman itu khusus untuk: ' . implode(', ', $roles) . '.');
            redirect(app_url('Koneksi/dashboard.php'));
        }
    }

// ---------------------------------------------------------------------
// Format uang: rupiah(250000) -> "Rp250.000"
    function rupiah(int $angka): string{
        return 'Rp' . number_format($angka, 0, ',', '.');
    }

// ---------------------------------------------------------------------
// Label status pesanan dalam Bahasa Indonesia + warna badge Bootstrap.
// Dipakai di pesanan_saya.php, penjual_pesanan.php, admin_pesanan.php.
    function status_label(string $status): array{
        $map = [
            'menunggu_pembayaran' => ['label' => 'Menunggu Pembayaran', 'class' => 'bg-warning text-dark'],
            'pembayaran_gagal'    => ['label' => 'Pembayaran Gagal',    'class' => 'bg-danger'],
            'menunggu_pengiriman' => ['label' => 'Menunggu Pengiriman', 'class' => 'bg-primary'],
            'disiapkan'           => ['label' => 'Sedang Disiapkan',    'class' => 'bg-info text-dark'],
            'dikirim'             => ['label' => 'Dikirim',             'class' => 'bg-success'],
            'selesai'             => ['label' => 'Selesai',             'class' => 'bg-secondary'],
            'dibatalkan'          => ['label' => 'Dibatalkan',          'class' => 'bg-dark'],
        ];
        return $map[$status] ?? ['label' => $status, 'class' => 'bg-secondary'];
    }

// ---------------------------------------------------------------------
// Jumlah isi keranjang untuk badge di navbar (pembeli saja).
// Mengembalikan 0 kalau bukan pembeli / belum login.
    function cart_count(PDO $pdo): int{
        if (!is_role('pembeli')) {
            return 0;
        }
        $stmt = $pdo->prepare('SELECT COALESCE(SUM(jumlah), 0) FROM keranjang WHERE pembeli_id = ?');
        $stmt->execute([$_SESSION['user']['id']]);
        return (int)$stmt->fetchColumn();
    }

// ---------------------------------------------------------------------
// kembalikan_stok(): dipakai saat pesanan yang SUDAH DIBAYAR dibatalkan.
// Stok produk ditambah kembali sebesar jumlah barang di pesanan itu.
// PENTING: panggil fungsi ini di dalam transaction bersamaan dengan
// perubahan status pesanan, supaya tidak setengah jalan.
    function kembalikan_stok(PDO $pdo, int $pesananId): void{
        $stmt = $pdo->prepare(
            'SELECT produk_id, jumlah FROM pesanan_item
            WHERE pesanan_id = ? AND produk_id IS NOT NULL'
        );
        $stmt->execute([$pesananId]);
        $items = $stmt->fetchAll();

        $update = $pdo->prepare('UPDATE produk SET stok = stok + ? WHERE id = ?');
        foreach ($items as $item) {
            $update->execute([(int)$item['jumlah'], (int)$item['produk_id']]);
        }
    }
