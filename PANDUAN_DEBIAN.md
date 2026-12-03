# Panduan Pasang Website Peminjaman di Debian 10

Asumsi: web server **Apache2**, PHP 7.3, MariaDB, dan FTP sudah terpasang (vsftpd/proftpd).
Ganti `192.168.1.10` dengan IP server kamu dan `ftpuser` dengan user FTP yang kamu pakai di FileZilla.
Jalankan perintah sebagai `root` (atau tambahkan `sudo`).

---

## 0. Kalau `apt update` error 404 (Debian 10 sudah EOL)

Repository Debian 10 sudah dipindah ke arsip. Edit `/etc/apt/sources.list`:

```bash
sed -i 's|security.debian.org/debian-security|archive.debian.org/debian-security|g; s|deb.debian.org|archive.debian.org|g' /etc/apt/sources.list
sed -i '/buster-updates/d' /etc/apt/sources.list
echo 'Acquire::Check-Valid-Until "false";' > /etc/apt/apt.conf.d/99no-check-valid
apt update
```

> Debian 10 tidak lagi mendapat update keamanan. Aman untuk jaringan lokal/lab, tapi jangan dibuka langsung ke internet.

## 1. Cek paket PHP

```bash
apt install -y php php-mysql libapache2-mod-php
php -v                      # harus PHP 7.3.x
php -m | grep -i pdo_mysql  # harus muncul pdo_mysql
```

## 2. Buat folder website

Kita taruh di `/var/www/html/peminjaman` (alamat: `http://192.168.1.10/peminjaman`).

```bash
mkdir -p /var/www/html/peminjaman

# user FTP boleh menulis, Apache (www-data) boleh membaca
chown -R ftpuser:www-data /var/www/html/peminjaman
find /var/www/html/peminjaman -type d -exec chmod 2775 {} \;
find /var/www/html/peminjaman -type f -exec chmod 664 {} \;
```

Kalau di FileZilla kamu tidak bisa masuk ke folder itu (FTP dikunci ke home user), arahkan home user FTP ke sana:

```bash
usermod -d /var/www/html/peminjaman ftpuser
```

Pada vsftpd dengan `chroot_local_user=YES`, tambahkan `allow_writeable_chroot=YES` di `/etc/vsftpd.conf`, lalu `systemctl restart vsftpd`.

## 3. Upload kode lewat FileZilla

1. Buka FileZilla → Host: `192.168.1.10`, user `ftpuser`, password, port `21` → **Quickconnect**.
2. Panel kanan (server) masuk ke `/var/www/html/peminjaman`.
3. Panel kiri (komputer) pilih isi folder `peminjaman` hasil unduhan, lalu **seret semua isinya** ke panel kanan:

```
peminjaman/
├── index.php            ← halaman user
├── database.sql
├── assets/style.css
├── admin/               ← login, dashboard, ekspor
├── includes/            ← config.php & fungsi
├── tools/               ← buat_admin.php, rekap.py
└── uploads/             ← foto dokumentasi
```

> Folder `uploads/` jangan ditimpa/dihapus saat upload ulang, karena berisi foto peminjaman.

Setelah upload, beri folder `uploads` izin tulis untuk Apache:

```bash
chown -R www-data:www-data /var/www/html/peminjaman/uploads
chmod 2775 /var/www/html/peminjaman/uploads
usermod -aG www-data ftpuser      # supaya ftpuser tetap bisa melihat/menghapus foto
```

## 4. Siapkan database

```bash
# a) buat database + tabel + daftar barang
mysql < /var/www/html/peminjaman/database.sql

# b) buat user khusus aplikasi (jangan pakai root)
mysql
```

Di prompt MariaDB (ganti passwordnya):

```sql
CREATE USER 'peminjam_user'@'localhost' IDENTIFIED BY 'PasswordKuat_123';
GRANT SELECT, INSERT, UPDATE, DELETE ON peminjaman_db.* TO 'peminjam_user'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

Isi password yang sama di `includes/config.php`:

```bash
nano /var/www/html/peminjaman/includes/config.php   # ubah DB_PASS
```

Ingin menambah barang baru? Cukup:

```sql
INSERT INTO barang (nama) VALUES ('Crimping Tool');
```

## 5. Buat akun admin

```bash
php /var/www/html/peminjaman/tools/buat_admin.php admin
```

Masukkan password (minimal 8 karakter). Perintah yang sama dipakai untuk **reset password** admin.

## 6. Naikkan batas upload foto

Bawaan PHP hanya 2 MB, sedangkan foto HP biasanya 3–5 MB.

```bash
nano /etc/php/7.3/apache2/php.ini
```

Ubah:

```
upload_max_filesize = 6M
post_max_size = 8M
```

## 7. Konfigurasi Apache

Buat file pengaturan keamanan folder:

```bash
nano /etc/apache2/conf-available/peminjaman.conf
```

Isi:

```apache
<Directory /var/www/html/peminjaman/includes>
    Require all denied
</Directory>
<Directory /var/www/html/peminjaman/tools>
    Require all denied
</Directory>
<Directory /var/www/html/peminjaman/uploads>
    Options -Indexes
    <FilesMatch "\.(php|phtml|php[0-9]|phar)$">
        Require all denied
    </FilesMatch>
</Directory>
```

Aktifkan:

```bash
a2enconf peminjaman
apache2ctl configtest      # harus "Syntax OK"
systemctl restart apache2
```

> Pakai **nginx**? Blok `includes/` dan `tools/` dengan `location ~ ^/peminjaman/(includes|tools)/ { deny all; }` dan larang eksekusi PHP di `uploads/`. File `.htaccess` hanya berlaku di Apache.

## 8. Coba website

- Halaman user: `http://192.168.1.10/peminjaman/`
- Halaman admin: `http://192.168.1.10/peminjaman/admin/login.php`

## 9. (Opsional) Pakai nama domain lewat DNS lokal

Di zona BIND kamu (contoh `/etc/bind/db.sekolah.local`) tambahkan:

```
peminjaman   IN   A   192.168.1.10
```

Naikkan angka **serial**, lalu:

```bash
named-checkzone sekolah.local /etc/bind/db.sekolah.local
systemctl reload bind9
```

Agar bisa dibuka tanpa `/peminjaman`, buat virtual host:

```bash
nano /etc/apache2/sites-available/peminjaman.conf
```

```apache
<VirtualHost *:80>
    ServerName peminjaman.sekolah.local
    DocumentRoot /var/www/html/peminjaman
    ErrorLog ${APACHE_LOG_DIR}/peminjaman_error.log
</VirtualHost>
```

```bash
a2ensite peminjaman && systemctl reload apache2
```

## 10. Rekap dengan Python

```bash
apt install -y python3-pymysql
python3 /var/www/html/peminjaman/tools/rekap.py --bulan 2026-11
```

Hasil: ringkasan per barang dan per kelas di terminal + file `rekap-2026-11.csv`.
Rekap lengkap per transaksi tetap bisa diunduh admin lewat tombol **Ekspor Rekap** di dashboard (CSV, dibuka langsung di Excel).

## 11. Backup rutin

```bash
mysqldump peminjaman_db > ~/backup-peminjaman-$(date +%F).sql
cp -r /var/www/html/peminjaman/uploads ~/backup-uploads-$(date +%F)
```

---

## Troubleshooting

| Gejala | Penyebab & solusi |
|---|---|
| Halaman putih / error 500 | Lihat `tail -n 30 /var/log/apache2/error.log` |
| "Tidak dapat terhubung ke database" | Cek `DB_USER`/`DB_PASS` di `config.php`, pastikan langkah 4 sudah dijalankan |
| `could not find driver` | `apt install php-mysql && systemctl restart apache2` |
| Upload foto gagal / "folder belum bisa ditulis" | Ulangi izin folder `uploads` di langkah 3 |
| "Ukuran data melebihi batas server" | Langkah 6 belum dilakukan, lalu `systemctl restart apache2` |
| Tidak bisa upload via FileZilla | Cek izin folder (langkah 2) dan pengaturan chroot FTP |
| Login admin selalu salah | Jalankan ulang `tools/buat_admin.php admin` untuk reset password |

## Keamanan singkat

- Jangan pakai user `root` MariaDB di `config.php`.
- Pakai password admin yang kuat dan jangan dibagikan ke siswa.
- Jika diakses di luar jaringan lokal, pasang HTTPS (Let's Encrypt) dan batasi akses `/admin` berdasarkan IP.

---

## Tambahan versi 2

- Instalasi baru: import `database.sql` (skema terbaru). Update dari versi 1: lihat **PANDUAN_UPDATE.md**.
- Buat akun admin seperti sebelumnya (`php tools/buat_admin.php admin`). Akun peminjam dibuat lewat halaman Daftar atau menu Pengguna.
- Pengingat email: atur `includes/config_fitur.php` (lihat PANDUAN_UPDATE.md bagian C). Pastikan folder `includes/` bisa ditulis Apache hanya jika memakai `MAIL_MODE = 'log'` (file `mail.log`).
- Opsional, pengingat tetap jalan walau website tidak dibuka (`crontab -e`):
  ```
  */5 * * * * /usr/bin/php /var/www/html/peminjaman/tools/kirim_pengingat.php
  ```
