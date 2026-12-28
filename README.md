# project_tws-23670108 — API Destinasi Wisata (`project_wisata`)

REST API full-stack berbasis PHP Native (PDO) + MySQL/MariaDB dengan autentikasi JWT (HS256), Role-Based Access Control (`admin`, `pengelola`, `wisatawan`), rate limiting, pencatatan log ke database (`log_api`), integrasi data cuaca Open-Meteo (dengan cache fallback), dokumentasi OpenAPI/Swagger, dan antarmuka web (`client/`).

## Struktur Folder

| File / Folder | Fungsi |
|---|---|
| `database/init.sql` | Skema tabel dan data awal untuk database `project_wisata` |
| `server/` | Router (`index.php`), `.htaccess`, koneksi PDO & pembacaan `.env` (`koneksi.php`), JWT (`jwt.php`), helper/RBAC/logging (`fungsi.php`), dan `router.php` |
| `client/` | Client web (`index.html`, `app.js`) untuk autentikasi, CRUD wisata, ulasan, cek cuaca, dan panel admin |
| `docs/` | `openapi.yaml` dan `swagger/index.html` (Swagger UI) |
| `postman/` | Ekspor koleksi Postman (`.postman_collection.json` untuk admin dan user) |
| `Dockerfile` | Image API (PHP 8.3 + Apache + `pdo_mysql` + `curl` + `mod_rewrite`) |
| `docker-compose.yml` | Konfigurasi opsional container `db` (MariaDB), `api`, dan `phpmyadmin` |
| `.env.example` → `.env` | Konfigurasi kredensial DB, secret JWT, dan API cuaca (jangan unggah `.env` asli) |

## Menjalankan di XAMPP (Utama)

1. Salin konfigurasi contoh ke `.env` lalu sesuaikan kredensial lokal:
   ```powershell
   cd D:\xampp\htdocs\project_tws-23670108
   copy .env.example .env