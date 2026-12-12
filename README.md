# RuangParkir — Aplikasi Web Responsif (PWA) Marketplace Parkir Komunitas

**"Berbagi Ruang, Parkir Lebih Tenang."**  
Sistem aplikasi web responsif berbasis **PHP 8 + MySQL (`db_parkir`) + Leaflet Maps + Midtrans Snap Sandbox** untuk proyek UAS Mata Kuliah **Technopreneurship (SSI4143)** — Universitas Ma Chung.

**Tim Penyusun:**
- **Rachel Widya Fernanda** (122310019 — Akuntansi)
- **Marcell Chandra Kenchana** (322310015 — Sistem Informasi)

---

## Ringkasan Model Bisnis & Tarif Final UAS (40:30:30)
- **Skema Bagi Hasil**: **40% Pemilik Lahan : 30% Juru Parkir : 30% Platform** (fokus layanan parkir inti, tanpa modul iklan UMKM).
- **Tarif Reguler Flat 3 Jam Awal**:
  - **Motor**: Tarif parkir `Rp3.000` + Booking Fee `Rp1.000` = **Rp4.000** (`Pemilik Rp1.200 | Jukir Rp900 | Platform Rp1.900`).
  - **Mobil**: Tarif parkir `Rp8.000` + Booking Fee `Rp2.000` = **Rp10.000** (`Pemilik Rp3.200 | Jukir Rp2.400 | Platform Rp4.400`).
  - **Overstay**: `+Rp1.000 / jam` (pembulatan ke atas) dihitung otomatis oleh argometer server saat *Scan Keluar*.
- **Paket Membership Bulanan (30 Hari • Patokan 6 Jam/Hari • Bebas Booking Fee Harian)**:
  - **Motor — Rp210.000/bulan** (Bundel Rp180.000 dibagi `40:30:30` + Biaya Member Rp20.000 + Layanan Rp10.000 → settlement `Rp2.400` Pemilik & `Rp1.800` Jukir per sesi).
  - **Mobil — Rp430.000/bulan** (Bundel Rp390.000 dibagi `40:30:30` + Biaya Member Rp25.000 + Layanan Rp15.000 → settlement `Rp5.200` Pemilik & `Rp3.900` Jukir per sesi).

---

## Fitur Utama Sistem
- **Peta Interaktif Leaflet.js + OpenStreetMap + GPS Geolocation**: 8 titik garasi warga/ruko nyata Kota Malang dengan **8 foto lokasi lokal unik** (`assets/spots/spot-1.jpg` s/d `spot-8.jpg`), filter kendaraan, tombol **Lokasi Saya (GPS)**, serta **Rute Google Maps**.
- **Payment Gateway Midtrans Snap (Sandbox)**: Terintegrasi langsung di [api/midtrans.php](api/midtrans.php) untuk pembayaran reservasi parkir, Top Up RuangPay, dan pembelian Membership Bulanan (QRIS / GoPay / VA Bank), lengkap dengan verifikasi status & Webhook SHA-512.
- **Upload & Ganti Foto Lokasi Garasi (Pemilik Lahan)**: Form **Daftarkan Lahan Baru** dan **Edit Garasi** mendukung unggah foto fisik lokasi garasi (JPG/PNG/WebP, maks. 5 MB) beserta pratinjau langsung (`assets/uploads/`), kontrol sakelar Buka/Tutup lahan, penugasan Juru Parkir, dan tarik dana bagi hasil 40%.
- **E-Ticket QR & Argometer Real-Time dengan Pengingat Waktu**: Menampilkan kode QR unik yang bisa dipindai kamera Jukir (`jsQR`) atau verifikasi kode booking cadangan, tombol **Hubungi Jukir**, hitung mundur sisa kuota flat, **pengingat otomatis 15 menit sebelum batas habis**, dan notifikasi estimasi *overstay* secara langsung.
- **Autentikasi, RBAC 3 Peran & Tombol Login Cepat**: Login/registrasi `bcrypt`, lupa kata sandi, 3 peran terpisah (`DRIVER`, `LANDOWNER`, `ATTENDANT`), tampilan **Web Responsif + tombol Mode HP (`390×844`)**, serta tombol **Reset Database** 1-klik khusus localhost untuk mengembalikan data awal.

---

## Cara Menjalankan Secara Lokal (XAMPP)
1. Clone repositori ini ke folder `htdocs` XAMPP Anda:
   ```bash
   cd C:\xampp\htdocs
   git clone https://github.com/Marcell151/Technopreneurship-Ruangparkir.git technopreneurship-ruangparkir
   ```
2. Aktifkan **Apache** dan **MySQL** melalui XAMPP Control Panel.
3. Buka **phpMyAdmin** (`http://localhost/phpmyadmin`), klik tab **Import**, lalu pilih file:
   ```text
   database/db_parkir.sql
   ```
   *(Skrip otomatis membuat database `db_parkir` beserta 16 akun terdaftar, 8 titik lahan Malang, langganan Membership, dan transaksi contoh.)*
4. Buka browser dan akses:
   ```text
   http://localhost/technopreneurship-ruangparkir/
   ```
   *(Konfigurasi koneksi default XAMPP `127.0.0.1` / user `root` / password kosong dan Midtrans Sandbox sudah siap pakai langsung tanpa setup `.env` tambahan.)*

---

## Akun Uji Cepat di Database (`Kata Sandi / PIN: 123456`)
Tersedia juga tombol **Akses Cepat 1-Klik** langsung pada halaman Login:

| Peran | Nama | Nomor HP | Email | Keterangan |
|---|---|---|---|---|
| **Pengemudi (Driver)** | Rizky Pratama | `081298765432` | `rizky.pratama@gmail.com` | Pengguna reguler mobil/motor (Saldo Rp525.000) |
| **Pengemudi (Member Motor)** | Nadia Putri Maharani | `085711223344` | `nadia.maharani@gmail.com` | Member Motor Rp210.000 aktif |
| **Pengemudi (Member Mobil)** | Salsa Permatasari | `087766778899` | `salsa.permatasari@gmail.com` | Member Mobil Rp430.000 aktif |
| **Pemilik Lahan** | Budi Santoso | `081122334455` | `budi.santoso@gmail.com` | Pemilik Garasi Soekarno Hatta & Ruko Polinema |
| **Juru Parkir (Jukir)** | Slamet Riyadi (`JK-01`) | `087899887766` | `slamet.riyadi@gmail.com` | Pos Jaga Koridor Soekarno Hatta (2 antrean siap scan) |

---

## Tautan Purwarupa Interaktif (GitHub Pages)
Untuk melihat versi purwarupa antarmuka daring (*standalone prototype*) tanpa instalasi lokal, kunjungi:  
https://marcell151.github.io/Technopreneurship-Ruangparkir-Prototype/
