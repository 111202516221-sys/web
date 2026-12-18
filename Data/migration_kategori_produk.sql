-- Jalankan satu kali pada database toko_online yang sudah terpasang.
-- Migrasi ini tidak menghapus data produk.
ALTER TABLE produk
  ADD COLUMN kategori VARCHAR(30) NOT NULL DEFAULT 'alat_dapur' AFTER deskripsi,
  ADD COLUMN subkategori VARCHAR(100) NULL AFTER kategori;

UPDATE produk
   SET kategori = CASE
     WHEN CONCAT_WS(' ', nama, deskripsi) REGEXP 'pisau|knife' THEN 'pisau'
     WHEN CONCAT_WS(' ', nama, deskripsi) REGEXP 'kompor|gas|rice cooker|elektrik' THEN 'elektronik_gas'
     WHEN CONCAT_WS(' ', nama, deskripsi) REGEXP 'wajan|pan|cookware' THEN 'wajan'
     ELSE 'alat_dapur'
   END;
