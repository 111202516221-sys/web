

DROP DATABASE IF EXISTS toko_online;
CREATE DATABASE toko_online CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE toko_online;

CREATE TABLE users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nama          VARCHAR(100) NOT NULL,
  username      VARCHAR(50)  NOT NULL,
  email         VARCHAR(100) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('admin','penjual','pembeli') NOT NULL,
  aktif         TINYINT(1)   NOT NULL DEFAULT 1,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_username (username),
  UNIQUE KEY uq_email (email)
) ENGINE=InnoDB;

CREATE TABLE produk (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  penjual_id  INT UNSIGNED NOT NULL,
  nama        VARCHAR(150) NOT NULL,
  deskripsi   TEXT NULL,
  kategori    VARCHAR(30) NOT NULL DEFAULT 'alat_dapur',
  subkategori VARCHAR(100) NULL,
  harga       INT UNSIGNED NOT NULL,
  stok        INT UNSIGNED NOT NULL DEFAULT 0,
  gambar      VARCHAR(255) NULL,
  aktif       TINYINT(1) NOT NULL DEFAULT 1,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_penjual (penjual_id),
  CONSTRAINT fk_produk_penjual FOREIGN KEY (penjual_id)
    REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE keranjang (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  pembeli_id INT UNSIGNED NOT NULL,
  produk_id  INT UNSIGNED NOT NULL,
  jumlah     INT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_keranjang (pembeli_id, produk_id),
  CONSTRAINT fk_keranjang_pembeli FOREIGN KEY (pembeli_id)
    REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_keranjang_produk FOREIGN KEY (produk_id)
    REFERENCES produk (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE pesanan (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  pembeli_id        INT UNSIGNED NOT NULL,
  penjual_id        INT UNSIGNED NOT NULL,
  total             INT UNSIGNED NOT NULL,
  status            ENUM('menunggu_pembayaran','pembayaran_gagal',
                         'menunggu_pengiriman','disiapkan','dikirim',
                         'selesai','dibatalkan')
                    NOT NULL DEFAULT 'menunggu_pembayaran',
  metode_pembayaran VARCHAR(50) NULL,
  alamat            TEXT NOT NULL,
  catatan           VARCHAR(255) NULL,
  nomor_resi        VARCHAR(100) NULL,
  created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                    ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pembeli (pembeli_id),
  KEY idx_penjual (penjual_id),
  CONSTRAINT fk_pesanan_pembeli FOREIGN KEY (pembeli_id)
    REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT fk_pesanan_penjual FOREIGN KEY (penjual_id)
    REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB;


CREATE TABLE pesanan_item (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  pesanan_id  INT UNSIGNED NOT NULL,
  produk_id   INT UNSIGNED NULL,
  nama_produk VARCHAR(150) NOT NULL,
  harga       INT UNSIGNED NOT NULL,
  jumlah      INT UNSIGNED NOT NULL,
  subtotal    INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  KEY idx_pesanan (pesanan_id),
  CONSTRAINT fk_item_pesanan FOREIGN KEY (pesanan_id)
    REFERENCES pesanan (id) ON DELETE CASCADE,
  CONSTRAINT fk_item_produk FOREIGN KEY (produk_id)
    REFERENCES produk (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE pembayaran (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  pesanan_id INT UNSIGNED NOT NULL,
  metode     VARCHAR(50) NOT NULL,
  jumlah     INT UNSIGNED NOT NULL,
  status     ENUM('berhasil','gagal') NOT NULL,
  keterangan VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pembayaran_pesanan (pesanan_id),
  CONSTRAINT fk_pembayaran_pesanan FOREIGN KEY (pesanan_id)
    REFERENCES pesanan (id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO users (id, nama, username, email, password_hash, role) VALUES
(1, 'Admin Toko',   'admin',   'admin@toko.local',
 '$2y$12$DBFnv1yNBXDgHWwH2TjXqeB/rwBCGUEmTNjjZBT6EdipkuvgHyoGu', 'admin'),
(2, 'Sinta Penjual','penjual', 'penjual@toko.local',
 '$2y$12$XGBChnIVd2vFpnOZs521QOZzku0b793iZwiwVT9cq0lDh5nVexnHW', 'penjual'),
(3, 'Budi Pembeli', 'pembeli', 'pembeli@toko.local',
 '$2y$12$AXG5T.4wMQxP3080OPXBjeIPCQdcX658pM3KWXPkYJIcgmppmECju', 'pembeli'),
(4, 'Raka Penjual', 'penjual2','penjual2@toko.local',
 '$2y$12$XGBChnIVd2vFpnOZs521QOZzku0b793iZwiwVT9cq0lDh5nVexnHW', 'penjual');

INSERT INTO produk (penjual_id, nama, deskripsi, kategori, harga, stok, gambar) VALUES
(2, 'Sepatu Lari Ringan', 'Sepatu nyaman untuk lari pagi dan jalan jauh.', 'alat_dapur', 250000, 10, 'banner-1.jpg'),
(2, 'Tas Ransel Kanvas',  'Tas ransel kuat bahan kanvas, muat laptop 14 inci.', 'alat_dapur', 180000, 7, 'banner-2.jpg'),
(2, 'Botol Minum 1L',     'Botol minum plastik food-grade 1 liter.', 'alat_dapur', 35000, 25, 'banner-3.jpg'),
(4, 'Kaos Polos Cotton',  'Kaos cotton combed 30s, tidak mudah melar.', 'alat_dapur', 75000, 20, NULL),
(4, 'Topi Baseball',      'Topi baseball adjustable strap.', 'alat_dapur', 50000, 15, NULL);

-- Peralatan masak (data tambahan)
INSERT INTO produk (penjual_id, nama, deskripsi, kategori, harga, stok, gambar, aktif) VALUES
(2, 'Kompor Portable Myvo',
 'Kompor portable 2 mata yang ringan dan mudah dibawa. Cocok untuk masak sederhana di luar rumah, kos, atau saat darurat.',
 'elektronik_gas', 189000, 12, 'kompor-myvo.png', 1),
(2, 'Wajan Nonstick Sinclair',
 'Wajan anti lengket dengan coating Teflon, cocok untuk menggoreng, menumis, dan memasak nasi. Badan aluminium dengan pegangan nyaman.',
 'wajan', 129000, 15, 'teflon-senclair.png', 1),
(2, 'Parutan Keju',
 'Parutan kecil berbahan stainless steel untuk parutan keju, sayur, dan bahan tambahan. Ukuran praktis dan mudah disimpan di dapur.',
 'alat_dapur', 19000, 40, 'parutan-keju.png', 1),
(2, 'Pisau Dapur 20 cm',
 'Pisau dapur dengan bilah stainless steel dan pegangan nyaman. Cocok untuk memotong sayur, daging, dan lain-lain.',
 'pisau', 59000, 25, 'pisau-dapur.png', 1),
(2, 'Rice Cooker Advance',
 'Rice cooker elektrik 1,5 liter (3 cup) dengan penghangat dan timer. Cocok untuk memasak nasi sehari-hari untuk keluarga kecil.',
 'elektronik_gas', 249000, 10, 'rice-cooker-advance.png', 1);
