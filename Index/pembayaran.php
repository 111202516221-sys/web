<?php
// =====================================================================
// pembayaran.php — halaman BAYAR satu pesanan (?id=123).
// ---------------------------------------------------------------------
// PENTING: pembayaran di project ini masih SIMULASI (buatan sendiri),
// bukan payment gateway asli (Midtrans/Xendit/dll). Aturannya dibuat
// sederhana supaya alur "gagal" dan "berhasil" bisa dicoba:
//   - Transfer Bank / E-Wallet  -> pembayaran BERHASIL
//   - Kartu Uji Gagal           -> pembayaran GAGAL (selalu)
// Hasilnya:
//   BERHASIL -> status pesanan jadi "menunggu_pengiriman",
//               stok produk dikurangi, pembeli menunggu penjual kirim.
//   GAGAL    -> status pesanan jadi "pembayaran_gagal", tampilkan
//               peringatan, pembeli boleh menekan tombol bayar lagi.
// Setiap percobaan dicatat ke tabel pembayaran (riwayat bayar).
// Kalau nanti mau pakai gateway asli, ganti isi "Bagian 1" di bawah
// dengan memanggil API gateway; sisanya (status & stok) tetap sama.
// =====================================================================
require_once __DIR__ . '/../Koneksi/koneksi.php';
require_once __DIR__ . '/../functions.php';

require_role(['pembeli']); // halaman khusus pembeli
$pageTitle = 'Pembayaran';
$pembeliId = (int)$_SESSION['user']['id'];

// Daftar metode pembayaran simulasi: kunci = yang tersimpan di database.
$metodes = [
    'transfer_bank' => 'Transfer Bank (simulasi berhasil)',
    'e_wallet'      => 'E-Wallet (simulasi berhasil)',
    'kartu_gagal'   => 'Kartu Uji Gagal (simulasi gagal)',
];

// ---------------------------------------------------------------------
// Ambil pesanan dari URL. Wajib milik pembeli yang login:
// WHERE pembeli_id = ? membuat orang lain tidak bisa membayar /
// melihat pesanan orang lain hanya dengan menebak nomor pesanan.
// ---------------------------------------------------------------------
$pesananId = (int)($_GET['id'] ?? 0);
if ($pesananId <= 0) {
    flash('warning', 'Pesanan tidak ditemukan.');
    redirect('../Saller/pesanan_saya.php');
}

$stmt = $pdo->prepare(
    'SELECT p.*, u.nama AS nama_penjual
       FROM pesanan p JOIN users u ON u.id = p.penjual_id
      WHERE p.id = ? AND p.pembeli_id = ?'
);
$stmt->execute([$pesananId, $pembeliId]);
$pesanan = $stmt->fetch();

if (!$pesanan) {
    flash('warning', 'Pesanan tidak ditemukan.');
    redirect('../Saller/pesanan_saya.php');
}

// Ingat daftar barang pesanan untuk ditampilkan & untuk kurangi stok.
$stmtItem = $pdo->prepare('SELECT * FROM pesanan_item WHERE pesanan_id = ?');
$stmtItem->execute([$pesananId]);
$items = $stmtItem->fetchAll();

// Pesanan hanya bisa dibayar kalau statusnya masih bisa dibayar.
$bisaDibayar = in_array($pesanan['status'], ['menunggu_pembayaran', 'pembayaran_gagal'], true);

// ---------------------------------------------------------------------
// Bagian 1: proses pembayaran (POST). Semua dalam satu transaction.
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $metode = (string)($_POST['metode'] ?? '');
    if (!isset($metodes[$metode])) {
        flash('danger', 'Metode pembayaran tidak valid.');
        redirect('pembayaran.php?id=' . $pesananId);
    }
    if (!$bisaDibayar) {
        flash('warning', 'Pesanan ini sudah tidak bisa dibayar (status: '
            . status_label($pesanan['status'])['label'] . ').');
        redirect('../Saller/pesanan_saya.php');
    }

    // Hasil simulasi: hanya "kartu_gagal" yang menghasilkan gagal.
    $berhasil = ($metode !== 'kartu_gagal');

    try {
        $pdo->beginTransaction();

        // Catat percobaan pembayaran ini (berhasil/gagal) ke tabel pembayaran.
        $stmtBayar = $pdo->prepare(
            'INSERT INTO pembayaran (pesanan_id, metode, jumlah, status, keterangan)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmtBayar->execute([
            $pesananId,
            $metode,
            (int)$pesanan['total'],
            $berhasil ? 'berhasil' : 'gagal',
            $berhasil ? 'Pembayaran simulasi berhasil.' : 'Pembayaran simulasi gagal (ditolak).',
        ]);

        if (!$berhasil) {
            // --- Jalur GAGAL: tandai pesanan, jaga stok tetap utuh ---
            $upd = $pdo->prepare(
                "UPDATE pesanan SET status = 'pembayaran_gagal', metode_pembayaran = ?
                  WHERE id = ? AND pembeli_id = ?"
            );
            $upd->execute([$metode, $pesananId, $pembeliId]);
            $pdo->commit();

            // Peringatan sesuai flowchart, lalu kembali ke halaman bayar
            // agar pembeli bisa langsung mencoba lagi.
            flash('danger', 'Pembayaran gagal. Silakan periksa metode pembayaran lalu coba lagi.');
            redirect('pembayaran.php?id=' . $pesananId);
        }

        // --- Jalur BERHASIL: stok dikurangi di sini (bukan saat checkout) ---
        // Cek dan kurangi stok tiap barang. Kalau stok ternyata kurang
        // (dibeli orang lain lebih dulu), batalkan SEMUA pembayaran ini.
        $kurangi = $pdo->prepare(
            'UPDATE produk SET stok = stok - ? WHERE id = ? AND stok >= ?'
        );
        foreach ($items as $item) {
            if ($item['produk_id'] === null) {
                continue; // produk sudah dihapus admin; tidak ada stok dikurangi
            }
            $kurangi->execute([(int)$item['jumlah'], (int)$item['produk_id'], (int)$item['jumlah']]);
            if ($kurangi->rowCount() === 0) {
                throw new RuntimeException('Stok "' . $item['nama_produk'] . '" tidak mencukupi.');
            }
        }

        $upd = $pdo->prepare(
            "UPDATE pesanan SET status = 'menunggu_pengiriman', metode_pembayaran = ?
              WHERE id = ? AND pembeli_id = ?"
        );
        $upd->execute([$metode, $pesananId, $pembeliId]);
        $pdo->commit();

        flash('success', 'Pembayaran berhasil! Pesanan menunggu penjual menyiapkan & mengirim barang.');
        redirect('../Saller/pesanan_saya.php');
    } catch (RuntimeException $e) {
        $pdo->rollBack();
        flash('danger', 'Pembayaran gagal: ' . $e->getMessage());
        redirect('pembayaran.php?id=' . $pesananId);
    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log('Pembayaran gagal: ' . $e->getMessage());
        flash('danger', 'Pembayaran gagal karena masalah server. Coba lagi sebentar.');
        redirect('pembayaran.php?id=' . $pesananId);
    }
}

include __DIR__ . '/../Navbar/header.php';
$labelStatus = status_label($pesanan['status']);
?>
<!-- ===================== HALAMAN BAYAR ===================== -->
<h2 class="mb-3"><i class="bi bi-credit-card"></i> Pembayaran Pesanan #<?= (int)$pesanan['id'] ?></h2>

<div class="row">
  <div class="col-md-7">
    <div class="card shadow-sm mb-3">
      <div class="card-body">
        <h5 class="card-title">Rincian Pesanan</h5>
        <p class="mb-1">Penjual: <strong><?= e($pesanan['nama_penjual']) ?></strong></p>
        <p class="mb-1">
          Status:
          <span class="badge <?= e($labelStatus['class']) ?>"><?= e($labelStatus['label']) ?></span>
        </p>
        <p class="text-muted small">Alamat: <?= e($pesanan['alamat']) ?></p>

        <ul class="list-group list-group-flush">
          <?php foreach ($items as $item): ?>
            <li class="list-group-item d-flex justify-content-between">
              <span><?= e($item['nama_produk']) ?> × <?= (int)$item['jumlah'] ?></span>
              <strong><?= rupiah((int)$item['subtotal']) ?></strong>
            </li>
          <?php endforeach; ?>
        </ul>
        <p class="text-end fw-bold mt-2 mb-0">Total bayar: <?= rupiah((int)$pesanan['total']) ?></p>
      </div>
    </div>
  </div>

  <div class="col-md-5">
    <div class="card shadow-sm">
      <div class="card-body">
        <h5 class="card-title">Pilih Metode Pembayaran</h5>

        <?php if (!$bisaDibayar): ?>
          <div class="alert alert-info mb-0">
            Pesanan ini tidak bisa dibayar lagi karena statusnya
            "<strong><?= e($labelStatus['label']) ?></strong>".
            <br><a class="alert-link" href="../Saller/pesanan_saya.php">Kembali ke Pesanan Saya</a>
          </div>
        <?php else: ?>
          <?php if ($pesanan['status'] === 'pembayaran_gagal'): ?>
            <div class="alert alert-danger">
              Percobaan pembayaran terakhir gagal. Silakan coba metode lain.
            </div>
          <?php endif; ?>

          <form method="post">
            <?= csrf_field() ?>
            <?php foreach ($metodes as $kunci => $namaMetode): ?>
              <div class="form-check mb-2">
                <input class="form-check-input" type="radio" name="metode"
                       id="metode_<?= e($kunci) ?>" value="<?= e($kunci) ?>"
                       <?= $kunci === 'transfer_bank' ? 'checked' : '' ?>>
                <label class="form-check-label" for="metode_<?= e($kunci) ?>">
                  <?= e($namaMetode) ?>
                </label>
              </div>
            <?php endforeach; ?>

            <button class="btn btn-success w-100 mt-2" type="submit">
              <i class="bi bi-lock"></i> Bayar <?= rupiah((int)$pesanan['total']) ?>
            </button>
            <p class="small text-muted mt-2 mb-0">
              Ini simulasi: tidak ada uang asli yang berpindah.
            </p>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../Navbar/footer.php'; ?>
