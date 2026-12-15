<?php
// =====================================================================
// checkout.php — mengubah isi KERANJANG menjadi PESANAN.
// Alur yang terjadi di sini:
//   1. Pembeli mengisi alamat & catatan, lalu menekan "Buat Pesanan".
//   2. Semua isi keranjang dicek ulang (masih aktif? stok cukup?).
//   3. Isi keranjang dipecah per PENJUAL: satu penjual = satu pesanan,
//      masing-masing statusnya "menunggu_pembayaran".
//   4. Keranjang dikosongkan. Tiap pesanan dibayar terpisah di
//      halaman pembayaran.php.
// Semuanya dibungkus SATU transaction: kalau ada langkah yang gagal,
// tidak ada pesanan setengah jadi yang tersimpan di database.
// Stok BELUM dikurangi di sini; stok dikurangi saat pembayaran
// berhasil (lihat pembayaran.php) karena pembayaran bisa saja gagal.
// =====================================================================
require_once __DIR__ . '/../Koneksi/koneksi.php';
require_once __DIR__ . '/../functions.php';

require_role(['pembeli']); // halaman khusus pembeli
$pageTitle = 'Checkout';
$pembeliId = (int)$_SESSION['user']['id'];

// ---------------------------------------------------------------------
// Fungsi kecil lokal: ambil isi keranjang pembeli ini + data produk.
// Dipakai untuk tampilan (GET) dan saat memproses pesanan (POST).
// ---------------------------------------------------------------------
function ambil_keranjang(PDO $pdo, int $pembeliId): array
{
    $stmt = $pdo->prepare(
        'SELECT k.produk_id, k.jumlah, p.penjual_id, p.nama, p.harga, p.stok, p.aktif
           FROM keranjang k
           JOIN produk p ON p.id = k.produk_id
          WHERE k.pembeli_id = ?
          ORDER BY p.penjual_id'
    );
    $stmt->execute([$pembeliId]);
    return $stmt->fetchAll();
}

// ---------------------------------------------------------------------
// Bagian 1: proses pembuatan pesanan (POST).
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $alamat  = trim((string)($_POST['alamat'] ?? ''));
    $catatan = trim((string)($_POST['catatan'] ?? ''));

    if ($alamat === '') {
        flash('danger', 'Alamat pengiriman wajib diisi.');
        redirect('checkout.php');
    }

    try {
        // Mulai transaction: semua INSERT berhasil, atau semua batal.
        $pdo->beginTransaction();

        $items = ambil_keranjang($pdo, $pembeliId);
        if (!$items) {
            throw new RuntimeException('Keranjang kosong.');
        }

        // Cek ulang tiap barang: produk harus masih aktif & stok cukup.
        // (Stok bisa berubah karena dibeli orang lain selagi kita di keranjang.)
        foreach ($items as $item) {
            if ((int)$item['aktif'] !== 1) {
                throw new RuntimeException('Produk "' . $item['nama'] . '" sudah tidak dijual.');
            }
            if ((int)$item['jumlah'] > (int)$item['stok']) {
                throw new RuntimeException('Stok "' . $item['nama'] . '" tidak mencukupi.');
            }
        }

        // Kelompokkan barang berdasarkan penjual_id.
        // Hasil: [ penjual_id => [isi barang...], ... ]
        $perPenjual = [];
        foreach ($items as $item) {
            $perPenjual[(int)$item['penjual_id']][] = $item;
        }

        // Buat SATU pesanan untuk tiap penjual.
        foreach ($perPenjual as $penjualId => $isiPesanan) {
            $total = 0;
            foreach ($isiPesanan as $item) {
                $total += (int)$item['harga'] * (int)$item['jumlah'];
            }

            $stmt = $pdo->prepare(
                'INSERT INTO pesanan (pembeli_id, penjual_id, total, alamat, catatan)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$pembeliId, $penjualId, $total, $alamat, $catatan ?: null]);
            $pesananId = (int)$pdo->lastInsertId();

            // Simpan barang-barang pesanan. nama & harga disalin apa adanya
            // (snapshot), supaya pesanan lama tetap benar walau harga
            // produk nantinya diubah penjual.
            $stmtItem = $pdo->prepare(
                'INSERT INTO pesanan_item (pesanan_id, produk_id, nama_produk, harga, jumlah, subtotal)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            foreach ($isiPesanan as $item) {
                $stmtItem->execute([
                    $pesananId,
                    (int)$item['produk_id'],
                    $item['nama'],
                    (int)$item['harga'],
                    (int)$item['jumlah'],
                    (int)$item['harga'] * (int)$item['jumlah'],
                ]);
            }
        }

        // Pesanan sudah jadi, keranjang dikosongkan.
        $kosong = $pdo->prepare('DELETE FROM keranjang WHERE pembeli_id = ?');
        $kosong->execute([$pembeliId]);

        $pdo->commit(); // simpan semua perubahan sekaligus

        flash('success', 'Pesanan berhasil dibuat. Silakan bayar di daftar Pesanan Saya.');
        redirect('../Saller/pesanan_saya.php');
    } catch (RuntimeException $e) {
        $pdo->rollBack(); // batalkan semua, jangan ada yang tersimpan
        flash('danger', 'Checkout gagal: ' . $e->getMessage());
        redirect('checkout.php');
    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log('Checkout gagal: ' . $e->getMessage()); // detail dicatat di log server
        flash('danger', 'Checkout gagal karena masalah server. Coba lagi sebentar.');
        redirect('checkout.php');
    }
}

// ---------------------------------------------------------------------
// Bagian 2: tampilkan ringkasan keranjang + form alamat (GET).
// ---------------------------------------------------------------------
$items = ambil_keranjang($pdo, $pembeliId);
$total = 0;
foreach ($items as $item) {
    $total += (int)$item['harga'] * (int)$item['jumlah'];
}

include __DIR__ . '/../Navbar/header.php';
?>
<!-- ===================== RINGKASAN & FORM CHECKOUT ===================== -->
<h2 class="mb-3"><i class="bi bi-bag-check"></i> Checkout</h2>

<?php if (!$items): ?>
  <div class="alert alert-warning">
    Keranjang kosong, belum ada yang bisa di-checkout.
    <a class="alert-link" href="index.php">Belanja dulu</a>
  </div>
<?php else: ?>
  <div class="row">
    <div class="col-md-7">
      <div class="card shadow-sm mb-3">
        <div class="card-body">
          <h5 class="card-title">Barang yang dibeli</h5>
          <ul class="list-group list-group-flush">
            <?php foreach ($items as $item): ?>
              <li class="list-group-item d-flex justify-content-between">
                <span><?= e($item['nama']) ?> × <?= (int)$item['jumlah'] ?></span>
                <strong><?= rupiah((int)$item['harga'] * (int)$item['jumlah']) ?></strong>
              </li>
            <?php endforeach; ?>
          </ul>
          <p class="text-end fw-bold mt-2 mb-0">Total: <?= rupiah($total) ?></p>
          <p class="small text-muted mb-0">
            Ongkir belum dihitung (project ini belum memakai API ongkir).
          </p>
        </div>
      </div>
    </div>

    <div class="col-md-5">
      <div class="card shadow-sm">
        <div class="card-body">
          <h5 class="card-title">Alamat Pengiriman</h5>
          <form method="post">
            <?= csrf_field() ?>
            <div class="mb-3">
              <label class="form-label" for="alamat">Alamat lengkap *</label>
              <textarea class="form-control" id="alamat" name="alamat" rows="3" required
                        placeholder="Nama jalan, nomor rumah, RT/RW, kota, kode pos"></textarea>
            </div>
            <div class="mb-3">
              <label class="form-label" for="catatan">Catatan untuk penjual (opsional)</label>
              <input class="form-control" id="catatan" name="catatan" maxlength="255"
                     placeholder="Contoh: titip di satpam">
            </div>
            <button class="btn btn-primary w-100" type="submit">
              <i class="bi bi-check-circle"></i> Buat Pesanan
            </button>
          </form>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/../Navbar/footer.php'; ?>
