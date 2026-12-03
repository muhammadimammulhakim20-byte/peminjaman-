-- UPGRADE dari versi 1 ke versi 2 (data peminjaman lama TETAP DIPERTAHANKAN)
--
-- WAJIB: backup dulu (phpMyAdmin > pilih peminjaman_db > Export, atau:
--        mysqldump peminjaman_db > backup-sebelum-upgrade.sql)
--
-- Cara pakai:
--   phpMyAdmin : pilih database peminjaman_db > tab Import > pilih upgrade.sql
--   Debian     : sudo mysql peminjaman_db < upgrade.sql      (pakai akun root, bukan peminjam_user)
--
-- Aman dijalankan lebih dari sekali.

-- 1) Tabel baru ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS pengguna (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(50)  NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  nama          VARCHAR(100) NOT NULL,
  kelas         VARCHAR(30)  NOT NULL DEFAULT '',
  no_telepon    VARCHAR(20)  NOT NULL DEFAULT '',
  email         VARCHAR(120) NOT NULL DEFAULT '',
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pengaturan (
  k VARCHAR(50)  NOT NULL PRIMARY KEY,
  v VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

INSERT IGNORE INTO pengaturan (k, v) VALUES ('pengingat_aktif', '1'), ('last_auto_run', '0');

-- 2) Kolom baru di tabel peminjaman -------------------------------------------
ALTER TABLE peminjaman
  ADD COLUMN IF NOT EXISTS pengguna_id      INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS email            VARCHAR(120) NULL,
  ADD COLUMN IF NOT EXISTS tanggal_pakai    DATE NULL,
  ADD COLUMN IF NOT EXISTS jam_mulai        TIME NULL,
  ADD COLUMN IF NOT EXISTS jam_selesai      TIME NULL,
  ADD COLUMN IF NOT EXISTS batas_kembali    DATETIME NULL,
  ADD COLUMN IF NOT EXISTS pengingat_at     DATETIME NULL,
  ADD COLUMN IF NOT EXISTS pengingat_status VARCHAR(255) NULL;

-- 3) Tabel daftar barang per peminjaman (maks. 20 baris per transaksi, diatur di aplikasi)
CREATE TABLE IF NOT EXISTS peminjaman_item (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  peminjaman_id INT UNSIGNED NOT NULL,
  barang_id     INT UNSIGNED NOT NULL,
  jumlah        SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  INDEX idx_pem (peminjaman_id),
  CONSTRAINT fk_item_peminjaman FOREIGN KEY (peminjaman_id) REFERENCES peminjaman(id) ON DELETE CASCADE,
  CONSTRAINT fk_item_barang     FOREIGN KEY (barang_id)     REFERENCES barang(id)
) ENGINE=InnoDB;

-- 4) Pindahkan barang lama (1 barang per transaksi) ke tabel baru -------------
INSERT INTO peminjaman_item (peminjaman_id, barang_id, jumlah)
SELECT p.id, p.barang_id, p.jumlah
FROM peminjaman p
WHERE p.barang_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM peminjaman_item i WHERE i.peminjaman_id = p.id);

-- 5) Kolom barang_id & jumlah lama tidak dipakai lagi: dibiarkan ada, tapi boleh kosong
ALTER TABLE peminjaman DROP FOREIGN KEY IF EXISTS fk_peminjaman_barang;
ALTER TABLE peminjaman
  MODIFY COLUMN barang_id INT UNSIGNED NULL,
  MODIFY COLUMN jumlah    SMALLINT UNSIGNED NULL;

-- 6) Index untuk pencarian peminjaman terlambat --------------------------------
ALTER TABLE peminjaman ADD INDEX IF NOT EXISTS idx_batas (status, batas_kembali);
