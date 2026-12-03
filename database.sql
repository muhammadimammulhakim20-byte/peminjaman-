-- Database Peminjaman Alat Jaringan  (versi 2: multi-barang, login user, pengingat)
-- INSTALASI BARU saja. Kalau database lama sudah berisi data, pakai upgrade.sql.
-- Import: sudo mysql < database.sql   (atau lewat tab Import di phpMyAdmin)

CREATE DATABASE IF NOT EXISTS peminjaman_db
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE peminjaman_db;

CREATE TABLE IF NOT EXISTS admin (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(50)  NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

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

CREATE TABLE IF NOT EXISTS barang (
  id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS peminjaman (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pengguna_id      INT UNSIGNED NULL,
  nama             VARCHAR(100) NOT NULL,
  kelas            VARCHAR(30)  NOT NULL,
  no_telepon       VARCHAR(20)  NOT NULL,
  email            VARCHAR(120) NULL,
  dokumentasi      VARCHAR(255) NULL,
  guru_mapel       VARCHAR(100) NOT NULL,
  ruangan          VARCHAR(50)  NOT NULL,
  status           ENUM('Dipinjam','Dikembalikan') NOT NULL DEFAULT 'Dipinjam',
  tanggal_pinjam   DATETIME NOT NULL,
  tanggal_kembali  DATETIME NULL,
  tanggal_pakai    DATE NULL,
  jam_mulai        TIME NULL,
  jam_selesai      TIME NULL,
  batas_kembali    DATETIME NULL,
  pengingat_at     DATETIME NULL,
  pengingat_status VARCHAR(255) NULL,
  INDEX idx_status (status),
  INDEX idx_tanggal (tanggal_pinjam),
  INDEX idx_batas (status, batas_kembali)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS peminjaman_item (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  peminjaman_id INT UNSIGNED NOT NULL,
  barang_id     INT UNSIGNED NOT NULL,
  jumlah        SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  INDEX idx_pem (peminjaman_id),
  CONSTRAINT fk_item_peminjaman FOREIGN KEY (peminjaman_id) REFERENCES peminjaman(id) ON DELETE CASCADE,
  CONSTRAINT fk_item_barang     FOREIGN KEY (barang_id)     REFERENCES barang(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pengaturan (
  k VARCHAR(50)  NOT NULL PRIMARY KEY,
  v VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

INSERT IGNORE INTO pengaturan (k, v) VALUES ('pengingat_aktif', '1'), ('last_auto_run', '0');

INSERT IGNORE INTO barang (nama) VALUES
  ('Switch Manageable'),
  ('Switch Unmanageable'),
  ('Router'),
  ('Access Point TP-Link'),
  ('Access Point D-Link'),
  ('Access Point Tenda'),
  ('Access Point UniFi'),
  ('Kabel Straight'),
  ('Laptop'),
  ('OLT'),
  ('ODP'),
  ('HTB'),
  ('Kabel Fiber Optic');
