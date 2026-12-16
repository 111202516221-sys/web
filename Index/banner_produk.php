<?php
// =====================================================================
// banner_produk.php — banner gambar produk untuk halaman depan.
//
// Data diambil dari tabel produk, dengan filter:
//   - aktif = 1          : produk yang dimatikan penjual/admin tidak muncul
//   - stok > 0           : produk habis tidak muncul
//   - gambar tidak kosong: produk tanpa foto tidak muncul
//
// Jadi data uji atau produk "samsek" yang belum punya foto (atau
// sudah nonaktif) tidak akan ikut tampil. Kalau ada nama produk
// tertentu yang mau dikecualikan, tambahkan kondisi AND p.nama <> '...'
// di query ini.
// =====================================================================

$banners = $pdo->query(
    "SELECT p.id, p.nama, p.gambar
       FROM produk p
      WHERE p.aktif = 1
        AND p.stok > 0
        AND p.gambar IS NOT NULL
        AND TRIM(p.gambar) <> ''
      ORDER BY p.created_at DESC, p.id DESC
      LIMIT 8"
)->fetchAll();
?>

<h1 id="bannerProdukJudul" class="banner-produk__title text-center">Produk unggulan</h1>

<?php if (!$banners): ?>
  <div class="alert alert-light border mb-0" role="status">
    <i class="bi bi-image me-2 text-muted"></i>
    Belum ada produk aktif yang punya gambar untuk banner.
    Produk tanpa foto atau stok 0 tidak ditampilkan.
  </div>
<?php else: ?>
  <section class="banner-produk" aria-labelledby="bannerProdukJudul">
    <div class="banner-produk__frame"
         data-banner-produk
         role="region"
         aria-roledescription="carousel"
         aria-label="Produk unggulan"
         tabindex="0">

      <div class="banner-produk__track">
        <?php foreach ($banners as $i => $b): ?>
          <div class="banner-produk__slide"
               aria-hidden="<?= $i === 0 ? 'false' : 'true' ?>"
               <?= $i === 0 ? '' : 'inert' ?>>
            <a class="banner-produk__media"
               href="../Saller/produk_detail.php?id=<?= (int)$b['id'] ?>"
               aria-label="Lihat detail produk: <?= e($b['nama']) ?>">
              <img src="../img/produk/<?= e($b['gambar']) ?>" alt="" draggable="false">
              <div class="banner-produk__scrim"></div>
            </a>
            <div class="banner-produk__caption">
              <p class="banner-produk__name"><?= e($b['nama']) ?></p>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <?php if (count($banners) > 1): ?>
        <button class="banner-produk__nav banner-produk__nav--prev"
                type="button" data-banner-prev aria-label="Produk sebelumnya">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
               stroke-width="2" aria-hidden="true" focusable="false">
            <path d="M15 5l-7 7 7 7" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
        </button>
        <button class="banner-produk__nav banner-produk__nav--next"
                type="button" data-banner-next aria-label="Produk berikutnya">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
               stroke-width="2" aria-hidden="true" focusable="false">
            <path d="M9 5l7 7-7 7" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
        </button>
      <?php endif; ?>

      <p class="visually-hidden" data-banner-status aria-live="polite"></p>
    </div>
  </section>
<?php endif; ?>