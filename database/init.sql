CREATE DATABASE IF NOT EXISTS project_wisata
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE project_wisata;

DROP TABLE IF EXISTS rate_limits;
DROP TABLE IF EXISTS log_api;
DROP TABLE IF EXISTS ulasan;
DROP TABLE IF EXISTS wisata;
DROP TABLE IF EXISTS users;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(100) NOT NULL,
  username VARCHAR(30) NOT NULL UNIQUE,
  email VARCHAR(120) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin', 'pengelola', 'wisatawan') NOT NULL DEFAULT 'wisatawan',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE wisata (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(150) NOT NULL,
  lokasi VARCHAR(200) NOT NULL,
  latitude DECIMAL(9,6) NULL,
  longitude DECIMAL(9,6) NULL,
  harga_tiket INT UNSIGNED NOT NULL DEFAULT 0,
  deskripsi TEXT NULL,
  dibuat_oleh INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_wisata_user FOREIGN KEY (dibuat_oleh) REFERENCES users(id)
);

CREATE TABLE ulasan (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  wisata_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  rating TINYINT UNSIGNED NOT NULL,
  komentar TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_ulasan_wisata FOREIGN KEY (wisata_id) REFERENCES wisata(id) ON DELETE CASCADE,
  CONSTRAINT fk_ulasan_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE log_api (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  waktu TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  method VARCHAR(10) NOT NULL,
  path VARCHAR(255) NOT NULL,
  status_code SMALLINT UNSIGNED NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  username VARCHAR(30) NULL,
  durasi_ms INT UNSIGNED NOT NULL DEFAULT 0,
  external_api_status VARCHAR(50) NULL
);

CREATE TABLE rate_limits (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip_address VARCHAR(45) NOT NULL,
  endpoint VARCHAR(100) NOT NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 1,
  window_start TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_ip_endpoint (ip_address, endpoint)
);

-- Ganti hash placeholder di bawah dengan hasil password_hash() asli sebelum uji login
INSERT INTO users (nama, username, email, password_hash, role) VALUES
('Admin Sistem', 'admin01', 'admin@example.test', '$2y$10$REPLACE_WITH_REAL_HASH_ADMIN', 'admin'),
('Pengelola Wisata', 'pengelola01', 'pengelola@example.test', '$2y$10$4HKMrfRQRFxIV089i5jEnuJuvJqTJKGjuoCA1rH.BB.3BTNR0x6TO', 'pengelola'),
('Wisatawan Uji', 'wisatawan01', 'wisatawan@example.test', '$2y$10$REPLACE_WITH_REAL_HASH_USR', 'wisatawan');
('Aprilia12', 'aprilia01', 'aprilia123@gmail.com', '$2y$10$WQhqvRjP6ECpazOrG5lRWOcynNJ0VSKCjtXtMhiVWBs2Fm7SO9B2u', 'admin'),
('Nahwaatika', 'Nahwaatika01', 'nahwaatika12@gmail.com', '$2y$10$BScC9G2Kd.x12ZP95g99kehJAXxpKQysiMDyLwSY3h.8jZE/t0cPO', 'wisatawan');

INSERT INTO wisata (nama, lokasi, latitude, longitude, harga_tiket, deskripsi, dibuat_oleh) VALUES
('Pantai Kartini', 'Jepara, Jawa Tengah', -6.583000, 110.642000, 15000, 'Wisata pesisir dan edukasi bahari.', 2),
('Rawa Pening', 'Semarang, Jawa Tengah', -7.283000, 110.435000, 10000, 'Danau alami dengan pemandangan perbukitan.', 2);

INSERT INTO ulasan (wisata_id, user_id, rating, komentar) VALUES
(1, 3, 5, 'Tempatnya bersih dan cocok untuk keluarga.');