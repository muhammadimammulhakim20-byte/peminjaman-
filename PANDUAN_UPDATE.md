# Panduan Update ke Versi 2

Fitur baru di versi 2:

1. User **wajib login** (username + password minimal 8 karakter) sebelum meminjam. Ada halaman **Daftar**.
2. Tab/tautan **Admin tidak tampil** di halaman user.
3. Satu peminjaman bisa berisi **sampai 20 baris barang** (tiap baris: barang + jumlah).
4. Form ditambah **email**, **tanggal pemakaian**, **jam mulai** dan **jam selesai**.
5. **Pengingat otomatis lewat email** saat jam selesai terlewat dan barang belum dikembalikan. Admin punya halaman **Pengingat**, tombol **Kirim pesan/Kirim ulang**, dan tombol **WhatsApp** siap kirim.
6. Admin: halaman **Pengguna** (tambah, ganti password, hapus akun), status **Terlambat** di dashboard, filter, dan ekspor.

Fitur lama (status Dipinjam/Dikembalikan, foto dokumentasi, filter, ekspor CSV, login admin) tetap ada. Data peminjaman lama **dipindahkan otomatis**, tidak hilang.

---

## A. Update dari versi 1 (XAMPP atau Debian)

### 1. Backup dulu (wajib)
- **XAMPP**: phpMyAdmin → klik `peminjaman_db` → tab **Export** → **Export**. Salin juga folder `htdocs\peminjaman`.
- **Debian**:
  ```bash
  mysqldump peminjaman_db > ~/backup-sebelum-v2.sql
  cp -r /var/www/html/peminjaman ~/backup-peminjaman-v1
  ```

### 2. Salin file baru
Ekstrak `peminjaman-v2-update.zip`, lalu salin isinya **menimpa** folder `peminjaman` kamu.
Paket update ini **tidak berisi `includes/config.php`** dan foto di `uploads/`, jadi pengaturan database dan foto lama aman. Pastikan tidak ada folder `peminjaman` bersarang (`peminjaman\peminjaman`).

Di Debian, setelah upload via FileZilla:
```bash
chown -R ftpuser:www-data /var/www/html/peminjaman
chown -R www-data:www-data /var/www/html/peminjaman/uploads
```

### 3. Upgrade database
- **XAMPP / phpMyAdmin**: klik database `peminjaman_db` di kiri → tab **Import** → pilih `upgrade.sql` → **Import**.
- **Debian**: gunakan akun root (user `peminjam_user` tidak punya hak mengubah tabel):
  ```bash
  sudo mysql peminjaman_db < /var/www/html/peminjaman/upgrade.sql
  ```
Aman dijalankan ulang. Kalau website menampilkan *"Database belum di-upgrade"*, berarti langkah ini belum berhasil.

> `upgrade.sql` memakai sintaks MariaDB 10.x (bawaan XAMPP dan Debian 10). Karena itu **backup di langkah 1 wajib**.

### 4. Buat akun
- Siswa bisa **mendaftar sendiri** di `http://alamat-server/peminjaman/daftar.php`.
- Atau admin menambah akun di menu **Pengguna**.
- Mau menutup pendaftaran mandiri? Di `includes/config_fitur.php` ubah `USER_REGISTRASI` menjadi `false`.
- Peminjaman lama tetap tampil. Data lama tidak punya email dan jam, jadi tidak pernah diingatkan.

### 5. Coba
1. Buka `http://alamat-server/peminjaman/`, harus muncul halaman **Masuk**.
2. Daftar, masuk, lalu coba pinjam dengan beberapa barang.
3. Login admin di `/admin/login.php` seperti biasa.

---

## B. Instalasi baru (tanpa data lama)
Gunakan `peminjaman-v2-lengkap.zip`, ikuti `PANDUAN_DEBIAN.md`, tetapi import **`database.sql`** (versi baru) dan **tidak perlu** `upgrade.sql`.

---

## C. Mengaktifkan pengiriman email sungguhan

Secara bawaan `MAIL_MODE = 'log'`: pesan **hanya dicatat** di `includes/mail.log` (mode uji), belum dikirim.

Contoh memakai **Gmail**:
1. Akun Google pengirim: aktifkan **Verifikasi 2 langkah**, lalu buat **App Password** (sandi aplikasi, 16 karakter) di pengaturan akun Google.
2. Edit `includes/config_fitur.php`:
   ```php
   define('MAIL_MODE', 'smtp');
   define('MAIL_FROM', 'akunkamu@gmail.com');
   define('SMTP_HOST', 'smtp.gmail.com');
   define('SMTP_PORT', 465);
   define('SMTP_SECURE', 'ssl');
   define('SMTP_USER', 'akunkamu@gmail.com');
   define('SMTP_PASS', 'abcdefghijklmnop');   // App Password, bukan password login
   ```
3. Login admin → menu **Pengingat** → isi **Kirim Email Uji** dengan emailmu → cek kotak masuk (dan folder Spam).

Hal yang perlu diperhatikan:
- Server harus bisa keluar ke internet di port 465 (atau 587 dengan `SMTP_SECURE = 'tls'`).
- Error `certificate verify failed` di XAMPP: ubah `SMTP_VERIFY_TLS` menjadi `false` (cukup untuk jaringan lokal/lab).
- Jaringan sekolah tanpa internet: pakai server email lokal (isi `SMTP_HOST` dan `SMTP_PORT` miliknya), atau tetap pakai tombol **WhatsApp** manual.
- Password SMTP tersimpan di `config_fitur.php`. File itu dilindungi `includes/.htaccess`, jangan ditaruh di luar folder `includes`.
- Bagian SMTP belum bisa diuji dengan Gmail sungguhan saat pengembangan, jadi **selalu coba Email Uji dulu** sebelum dipakai ke siswa.

### WhatsApp otomatis?
Sejak v2.2 bisa, lewat layanan pihak ketiga (Fonnte). Lihat bagian **I** di bawah. Tombol **WhatsApp** manual (membuka chat dengan teks terisi) tetap ada sebagai cadangan gratis.

---

## D. Cara kerja pengingat otomatis

- Pesan dikirim **satu kali** per peminjaman, saat status masih **Dipinjam** dan jam selesai sudah lewat.
- Pengecekan berjalan otomatis setiap ada halaman website yang dibuka, dan tiap 1 menit selama halaman admin terbuka. Jedanya diatur `PENGINGAT_JEDA` (bawaan 60 detik).
- Admin bisa mematikan/menyalakannya di menu **Pengingat**, atau mengirim ulang manual per peminjaman.
- **Kelemahan:** kalau tidak ada yang membuka website sama sekali, tidak ada pengecekan. Supaya tetap jalan, pasang jadwal (opsional):
  - **Windows (Task Scheduler)**, tiap 5 menit:
    `C:\xampp\php\php.exe C:\xampp\htdocs\peminjaman\tools\kirim_pengingat.php`
  - **Debian (`crontab -e`)**:
    ```
    */5 * * * * /usr/bin/php /var/www/html/peminjaman/tools/kirim_pengingat.php
    ```
  Aman dijalankan bersamaan dengan pengecekan otomatis, karena tiap peminjaman tetap hanya diingatkan sekali.

---

## E. Soal "tab admin disembunyikan"

Tautan admin sudah hilang dari semua halaman user. Halaman admin tetap ada di `/admin/login.php`, jadi siapa pun yang tahu alamatnya masih bisa membuka halaman login (tetap butuh username dan password). Tambahan opsional:
- Jangan bagikan alamat `/admin/` ke siswa dan gunakan password admin yang kuat.
- Di Apache, batasi `/admin` hanya untuk IP komputer teknisi:
  ```apache
  <Directory /var/www/html/peminjaman/admin>
      Require ip 192.168.1.5
  </Directory>
  ```

---

## F. Masalah umum

| Gejala | Solusi |
|---|---|
| "Database belum di-upgrade ke versi baru" | Import `upgrade.sql` (langkah A.3) |
| Error saat import `upgrade.sql` di phpMyAdmin | Kirim pesan errornya. Jangan jalankan ulang berkali-kali sebelum dicek |
| Halaman user langsung ke halaman Masuk | Normal. Daftar dulu atau minta akun ke admin |
| Tidak bisa masuk admin | Akun admin tidak berubah. Reset: `php tools/buat_admin.php admin` |
| Email Uji: "login SMTP ditolak" | Cek `SMTP_USER` dan `SMTP_PASS` (harus App Password Gmail) |
| Email Uji: "tidak bisa terhubung ke ..." | Server tidak bisa ke internet atau port diblokir firewall |
| Status pengingat "dicatat di log" | `MAIL_MODE` masih `'log'`, ubah ke `'smtp'` |
| Tombol "+ Tambah barang" tidak bekerja | Muat ulang halaman dengan **Ctrl + Shift + R** (file `assets/app.js` baru) |

## Kembali ke versi 1
Hapus database `peminjaman_db`, import backup dari langkah A.1, dan kembalikan folder backup.

---

## G. Pengaturan Email lewat halaman admin (v2.1)

Akun Gmail pengirim sekarang bisa diisi di browser, tanpa edit file:

1. Login admin → menu **Pengaturan Email**.
2. Pilih mode **Kirim sungguhan (SMTP / Gmail)**.
3. Isi **Gmail pengirim** dan **Sandi aplikasi** (16 huruf; spasi dibuang otomatis).
4. Klik **Simpan Pengaturan**, lalu **Kirim Email Uji** ke emailmu.

Hal yang perlu diketahui:
- Email **peminjam** tidak perlu diatur di sini. Itu diisi siswa sendiri di form dan otomatis tersimpan.
- Yang diisi di sini hanya **satu akun pengirim**, cukup sekali.
- Nilai di halaman ini **menimpa** `includes/config_fitur.php`. Kalau belum pernah disimpan di sini, tetap dipakai nilai dari file, jadi update ini tidak mengubah apa pun sampai kamu menyimpannya.
- Sandi aplikasi tersimpan di **database** dan tidak pernah ditampilkan lagi (kolom hanya menulis "tersimpan"). Kolom sandi dikosongkan saat menyimpan = sandi lama dipertahankan.
- Tombol **Kembalikan ke pengaturan file** menghapus pengaturan dari halaman ini dan kembali memakai `config_fitur.php`.
- Tidak ada perubahan struktur database di versi ini, jadi `upgrade.sql` tidak perlu dijalankan lagi.

Cara update dari v2: ekstrak `peminjaman-v2.1-update.zip` ke folder yang berisi `peminjaman`, lalu pilih **Replace**. Paket ini tidak berisi `config.php` dan `config_fitur.php`, jadi pengaturanmu aman.


---

## H. Hapus data setelah rekap (v2.2)

Supaya database tidak penuh, admin bisa menghapus data peminjaman yang **sudah dikembalikan**.

**Hapus satu data:** di Dashboard, baris berstatus *Dikembalikan* punya tombol **🗑 Hapus** (ada konfirmasi).

**Hapus massal:** klik **🗑 Bersihkan Data** di Dashboard, lalu:
1. Pilih batas tanggal (data dengan tanggal pinjam sampai tanggal itu).
2. Klik **Pratinjau**, halaman menampilkan berapa data dan foto yang akan dihapus.
3. **Ekspor rekap dulu** (tombol ada di halaman itu), lalu centang "Saya sudah mengekspor rekap", ketik **HAPUS**, dan konfirmasi.

Aturan keamanan:
- Hanya data berstatus **Dikembalikan** yang bisa dihapus. Yang masih dipinjam atau terlambat tidak pernah ikut terhapus.
- Foto dokumentasi ikut dihapus dari folder `uploads`.
- Penghapusan **permanen**, tidak bisa dibatalkan. Simpan file rekap (Excel) sebelum menghapus.
- Tidak ada perubahan struktur database.

---

## I. Pengingat WhatsApp otomatis (v2.2)

Pengingat keterlambatan kini bisa dikirim juga lewat **WhatsApp ke nomor telepon peminjam**, bersamaan dengan email. Email dan WhatsApp berjalan terpisah: kalau salah satu gagal, yang lain tetap dikirim.

Cara menyiapkan:
1. Daftar di **fonnte.com**, tambah **device**, lalu **scan QR** dengan WhatsApp di HP pengirim.
2. Login admin, buka menu **Pengaturan WA**.
3. Tempel **token** device, centang **Kirim pengingat WhatsApp otomatis**, klik **Simpan Pengaturan**.
4. Isi nomormu di **Kirim WhatsApp Uji**, pastikan pesan masuk.

Hal yang perlu diketahui:
- Fonnte adalah layanan **pihak ketiga, tidak resmi dari WhatsApp**, dan ada biaya atau batas kuota (cek paket terbaru di situsnya).
- Pakai **nomor khusus lab**, bukan nomor pribadi. Pengiriman otomatis bisa membuat nomor dibatasi WhatsApp.
- Nomor peminjam diubah otomatis ke format internasional (`0812...` menjadi `62812...`). Nomor yang tidak valid dicatat sebagai gagal di kolom *Pesan*.
- Pesan dikirim **sekali** per peminjaman terlambat. Admin masih bisa **Kirim ulang** dari Dashboard atau halaman Pengingat.
- Kolom *Pesan* menampilkan hasil per jalur, misalnya `Email: ... | WA: terkirim`.
- Token disimpan di database dan tidak pernah ditampilkan lagi. Tombol **Hapus token** menghapusnya dan mematikan WhatsApp otomatis.
- Komputer/XAMPP perlu terhubung internet. Pengiriman nyata ke Fonnte belum bisa diuji dari lingkungan pengembangan, jadi **selalu coba WhatsApp Uji dulu**.
- Tidak ada perubahan struktur database.

Cara update dari v2.1: ekstrak `peminjaman-v2.2-update.zip` ke folder yang berisi `peminjaman`, pilih **Replace**. Paket ini tidak berisi `config.php`, `config_fitur.php`, atau folder `uploads`.


---

## J. Ekspor rekap berbentuk tabel Excel (v2.2.1)

Tombol **⬇ Ekspor Rekap (Excel)** sekarang menghasilkan file **.xlsx** yang langsung rapi saat dibuka (tidak perlu Text to Columns):
- Kolom terpisah: No, Nama, Kelas, No Telepon, Email, Barang, Total Unit, Guru Mapel, Ruangan, Foto, Tanggal Pinjam, Tanggal Pakai, Jam Pakai, Status, Tanggal Kembali, Pesan Pengingat.
- Barang tampil satu per baris (`Router ×1`), status berwarna (hijau Dikembalikan, kuning Dipinjam, merah Terlambat), baris judul beku dan bisa difilter.
- **Foto dokumentasi ikut tertanam** sebagai gambar kecil, jadi tetap ada di rekap walau foto aslinya nanti dihapus dari server. Foto dikecilkan otomatis agar file tidak besar (maks. 1500 foto per file).
- Nomor telepon tersimpan sebagai teks, angka 0 di depan tidak hilang.
- Filter di Dashboard (status, tanggal, pencarian) ikut berlaku saat ekspor.
- Tombol **CSV** kecil di sampingnya tetap ada sebagai cadangan. Bila PHP tidak punya ekstensi zip, ekspor otomatis jatuh ke CSV.
- Tidak ada perubahan database.


---

## K. Tampilan baru: tema gelap, logo SMKN 13, dan beranda 3D (v3)

**Yang baru**
- **`beranda.html`**: halaman depan satu file (HTML + CSS + Three.js dari CDN) dengan objek 3D perangkat jaringan, latar `#1B1B1B`, aksen oranye ke emas, tombol kaca (glassmorphism), dan bagian Fitur serta Cara Meminjam.
  - Objek miring mengikuti kursor dengan efek pegas halus, dan lampu oranye mengikuti kursor.
  - Saat di-scroll, objek zoom-in perlahan dan bergeser ke kiri, sementara teks muncul di kanan.
  - Kanvas responsif (desktop dan HP) dan pixel ratio dibatasi maksimal 2.
- **Semua halaman PHP** (login, daftar, peminjaman, dan seluruh halaman admin) kini bertema gelap oranye dengan **logo SMKN 13** di bagian atas. Logo juga jadi ikon tab browser.
- Menu **Beranda** ditambahkan untuk pengguna. Halaman admin tidak ditautkan dari beranda.

**Cara pasang**
1. Ekstrak `peminjaman-v3-update.zip` ke `D:\xampp\htdocs` dan pilih **Replace** (tidak menimpa `config.php`, `config_fitur.php`, `uploads`).
2. Buka `http://localhost:8080/peminjaman/beranda.html`. Tekan **Ctrl + Shift + R** agar CSS baru terbaca.
3. Tidak ada perubahan database.

**Catatan**
- Three.js dimuat dari internet (cdnjs). Bila internet mati, beranda tetap tampil tanpa objek 3D.
- Bila ingin beranda ini jadi halaman pertama saat membuka `http://localhost:8080/peminjaman/`, beri tahu agar saya buatkan pengalihannya.


---

## L. Beranda jadi halaman pertama + khusus jurusan TKJ (v3.1)

**Beranda jadi halaman pertama**
- File baru `.htaccess` di folder `peminjaman` berisi `DirectoryIndex beranda.html index.php`. Sekarang membuka `http://localhost:8080/peminjaman/` langsung menampilkan beranda 3D. Alamat `.../index.php`, `.../login.php`, dan lainnya tetap bekerja seperti biasa.
- Alamatnya memakai port **8080** (sesuai pengaturan Apache-mu). Bila port diubah kembali ke 80, cukup `http://localhost/peminjaman/`.
- Setelah menimpa file, **restart tidak perlu**. Tekan **Ctrl + Shift + R** di browser.
- Bila beranda belum muncul (masih halaman login), `.htaccess` diabaikan Apache. Buka `D:\xampp\apache\conf\httpd.conf`, cari `DirectoryIndex` dan ubah menjadi `DirectoryIndex beranda.html index.php index.html`, lalu **Stop dan Start** Apache di XAMPP.
- Di Debian: aktifkan `AllowOverride All` untuk folder situs, atau taruh baris `DirectoryIndex` yang sama di konfigurasi virtual host, lalu `systemctl reload apache2`.

**Khusus jurusan TKJ**
- Teks di beranda diganti: "Khusus Jurusan TKJ" dan penjelasan Teknik Komputer dan Jaringan.
- Pendaftaran akun dan pengisian form peminjaman sekarang **hanya menerima kelas yang memuat "TKJ"** (huruf besar/kecil bebas), contoh `XI TKJ 1`, `xii tkj 2`. Kelas lain, misalnya `XI RPL 1`, ditolak dengan pesan yang jelas.
- Data peminjaman dan akun yang sudah ada tidak berubah. Akun lama yang kelasnya tidak memuat TKJ baru kena pesan ini saat meminjam, dan bisa memperbaiki kelasnya langsung di form.
- Ini pembatasan lewat isian kelas, jadi belum bisa mencegah siswa yang sengaja menulis "TKJ". Kalau perlu, admin bisa memeriksa kolom Kelas di Dashboard.
