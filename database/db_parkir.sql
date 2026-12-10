-- ============================================================================
-- DATABASE: db_parkir — RuangParkir ("Berbagi Ruang, Parkir Lebih Tenang.")
-- Sistem Web Responsif (PWA) Marketplace Lahan Parkir Berbasis Komunitas
-- Skema Relasional Normalisasi 3NF (10 Tabel Inti — Fokus Layanan Parkir 3 Pihak)
-- Skema Tarif & Bagi Hasil: 40% Pemilik : 30% Juru Parkir : 30% Platform
-- + Booking Fee (Motor Rp1.000 / Mobil Rp2.000) + Membership 30 Hari (Motor Rp210.000 / Mobil Rp430.000)
-- ============================================================================

SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS `db_parkir`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `db_parkir`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `password_resets`;
DROP TABLE IF EXISTS `payment_orders`;
DROP TABLE IF EXISTS `withdrawals`;
DROP TABLE IF EXISTS `bookmarks`;
DROP TABLE IF EXISTS `wallet_transactions`;
DROP TABLE IF EXISTS `reviews`;
DROP TABLE IF EXISTS `bookings`;
DROP TABLE IF EXISTS `ruangpass_subscriptions`;
DROP TABLE IF EXISTS `umkm_merchants`;
DROP TABLE IF EXISTS `parking_spots`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. TABEL PENGGUNA (3 Peran RBAC: DRIVER, LANDOWNER, ATTENDANT + Profil Standar Lengkap)
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role` ENUM('DRIVER','LANDOWNER','ATTENDANT') NOT NULL DEFAULT 'DRIVER',
  `name` VARCHAR(100) NOT NULL,
  `phone` VARCHAR(25) NOT NULL,
  `email` VARCHAR(120) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `avatar_text` VARCHAR(5) NOT NULL DEFAULT 'RP',
  `subtitle` VARCHAR(160) DEFAULT NULL,
  `nik_ktp` VARCHAR(20) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `default_vehicle_type` ENUM('MOTOR','MOBIL') DEFAULT 'MOTOR',
  `default_plate` VARCHAR(20) DEFAULT NULL,
  `vehicle_model` VARCHAR(80) DEFAULT NULL,
  `attendant_code` VARCHAR(20) DEFAULT NULL,
  `shift_schedule` VARCHAR(60) DEFAULT NULL,
  `active_spot_id` INT UNSIGNED DEFAULT NULL,
  `bank_info` VARCHAR(140) DEFAULT NULL,
  `is_verified` TINYINT(1) NOT NULL DEFAULT 1,
  `wallet_balance` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_phone` (`phone`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. TABEL PEMULIHAN KATA SANDI (OTP 6-DIGIT LUPA KATA SANDI)
CREATE TABLE `password_resets` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `reset_code` VARCHAR(10) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `used_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pr_user` (`user_id`, `used_at`),
  CONSTRAINT `fk_pr_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. TABEL LAHAN / GARASI WARGA
CREATE TABLE `parking_spots` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `landowner_id` INT UNSIGNED NOT NULL,
  `attendant_id` INT UNSIGNED DEFAULT NULL,
  `name` VARCHAR(150) NOT NULL,
  `short_name` VARCHAR(60) NOT NULL,
  `category` ENUM('Mobil','Motor','Campuran') NOT NULL DEFAULT 'Mobil',
  `address` TEXT NOT NULL,
  `access_note` TEXT DEFAULT NULL,
  `distance_m` INT NOT NULL DEFAULT 200,
  `slots_car` INT NOT NULL DEFAULT 4,
  `slots_bike` INT NOT NULL DEFAULT 8,
  `occupied_car` INT NOT NULL DEFAULT 0,
  `occupied_bike` INT NOT NULL DEFAULT 0,
  `price_motor` INT NOT NULL DEFAULT 3000,
  `price_mobil` INT NOT NULL DEFAULT 8000,
  `jukir_label` VARCHAR(100) NOT NULL,
  `jukir_phone` VARCHAR(25) NOT NULL,
  `facilities_json` TEXT NOT NULL,
  `photo_url` VARCHAR(255) NOT NULL,
  `map_top` VARCHAR(10) NOT NULL DEFAULT '35%',
  `map_left` VARCHAR(10) NOT NULL DEFAULT '18%',
  `latitude` DECIMAL(10,7) NOT NULL DEFAULT -7.9428000,
  `longitude` DECIMAL(10,7) NOT NULL DEFAULT 112.6163000,
  `rating_avg` DECIMAL(3,2) NOT NULL DEFAULT 4.90,
  `reviews_count` INT NOT NULL DEFAULT 0,
  `is_open` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_spots_landowner` (`landowner_id`),
  KEY `idx_spots_attendant` (`attendant_id`),
  CONSTRAINT `fk_spots_landowner` FOREIGN KEY (`landowner_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_spots_attendant` FOREIGN KEY (`attendant_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. TABEL LANGGANAN MEMBERSHIP BULANAN (MOTOR Rp210.000 & MOBIL Rp430.000 / 30 HARI • 6 JAM/HARI)
CREATE TABLE `ruangpass_subscriptions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `vehicle_type` ENUM('MOTOR','MOBIL') NOT NULL DEFAULT 'MOTOR',
  `price_paid` INT NOT NULL DEFAULT 210000,
  `total_quota` INT NOT NULL DEFAULT 30,
  `remaining_quota` INT NOT NULL DEFAULT 30,
  `landowner_pool` INT NOT NULL DEFAULT 72000,
  `jukir_pool` INT NOT NULL DEFAULT 54000,
  `platform_margin` INT NOT NULL DEFAULT 84000,
  `payment_method` ENUM('SALDO','QRIS') NOT NULL DEFAULT 'SALDO',
  `status` ENUM('ACTIVE','EXPIRED','DEPLETED') NOT NULL DEFAULT 'ACTIVE',
  `starts_at` DATETIME NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rp_user_status` (`user_id`, `vehicle_type`, `status`),
  CONSTRAINT `fk_rp_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. TABEL BOOKING & TRANSAKSI PARKIR (ARGOMETER SERVER-SIDE & SPLIT 40:30:30 + BOOKING FEE MOTOR Rp1.000 / MOBIL Rp2.000)
CREATE TABLE `bookings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_code` VARCHAR(20) NOT NULL,
  `driver_id` INT UNSIGNED NOT NULL,
  `spot_id` INT UNSIGNED NOT NULL,
  `attendant_id` INT UNSIGNED DEFAULT NULL,
  `vehicle_type` ENUM('MOBIL','MOTOR') NOT NULL,
  `vehicle_label` VARCHAR(80) NOT NULL DEFAULT 'Kendaraan Pribadi',
  `plate_number` VARCHAR(25) NOT NULL,
  `slot_label` VARCHAR(25) NOT NULL,
  `planned_duration_hours` INT NOT NULL DEFAULT 3,
  `payment_method` ENUM('SALDO','QRIS','RUANGPASS') NOT NULL DEFAULT 'SALDO',
  `promo_code` VARCHAR(30) DEFAULT NULL,
  `used_ruangpass` TINYINT(1) NOT NULL DEFAULT 0,
  `ruangpass_id` INT UNSIGNED DEFAULT NULL,
  `base_parking_tariff` INT NOT NULL DEFAULT 8000,
  `platform_fee` INT NOT NULL DEFAULT 2000,
  `overstay_hours` INT NOT NULL DEFAULT 0,
  `overstay_fee` INT NOT NULL DEFAULT 0,
  `total_user_paid` INT NOT NULL DEFAULT 10000,
  `share_landowner` INT NOT NULL DEFAULT 0,
  `share_jukir` INT NOT NULL DEFAULT 0,
  `share_platform` INT NOT NULL DEFAULT 0,
  `status` ENUM('WAITING_CHECKIN','ACTIVE','FINISHED','CANCELLED') NOT NULL DEFAULT 'WAITING_CHECKIN',
  `checked_in_at` DATETIME DEFAULT NULL,
  `checked_out_at` DATETIME DEFAULT NULL,
  `actual_duration_label` VARCHAR(50) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bookings_code` (`booking_code`),
  KEY `idx_bookings_driver` (`driver_id`),
  KEY `idx_bookings_spot_status` (`spot_id`, `status`),
  CONSTRAINT `fk_bookings_driver` FOREIGN KEY (`driver_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bookings_spot` FOREIGN KEY (`spot_id`) REFERENCES `parking_spots`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bookings_attendant` FOREIGN KEY (`attendant_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_bookings_rp` FOREIGN KEY (`ruangpass_id`) REFERENCES `ruangpass_subscriptions`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. TABEL ULASAN & QUALITY CONTROL (BINTANG 1–5; qc_flag=1 BILA RATING < 3)
CREATE TABLE `reviews` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` INT UNSIGNED NOT NULL,
  `spot_id` INT UNSIGNED NOT NULL,
  `driver_id` INT UNSIGNED NOT NULL,
  `rating` TINYINT UNSIGNED NOT NULL,
  `feedback_tags` VARCHAR(255) DEFAULT NULL,
  `comment` TEXT DEFAULT NULL,
  `qc_flag` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reviews_booking` (`booking_id`),
  KEY `idx_reviews_spot` (`spot_id`),
  CONSTRAINT `fk_reviews_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reviews_spot` FOREIGN KEY (`spot_id`) REFERENCES `parking_spots`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reviews_driver` FOREIGN KEY (`driver_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. TABEL LOG KEUANGAN / DOMPET (AUDIT TRAIL TRANSAKSI & BAGI HASIL)
CREATE TABLE `wallet_transactions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `booking_id` INT UNSIGNED DEFAULT NULL,
  `tx_type` ENUM('TOPUP','BOOKING_PAY','OVERSTAY_PAY','RUANGPASS_BUY','REVENUE_SHARE','WITHDRAW') NOT NULL,
  `amount` INT NOT NULL,
  `balance_after` INT NOT NULL,
  `description` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_wtx_user` (`user_id`, `created_at`),
  CONSTRAINT `fk_wtx_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_wtx_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. TABEL FAVORIT / BOOKMARK GARASI
CREATE TABLE `bookmarks` (
  `user_id` INT UNSIGNED NOT NULL,
  `spot_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`, `spot_id`),
  CONSTRAINT `fk_bm_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bm_spot` FOREIGN KEY (`spot_id`) REFERENCES `parking_spots`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. TABEL PENCAIRAN DANA MITRA PEMILIK LAHAN & JURU PARKIR (MIN. Rp50.000)
CREATE TABLE `withdrawals` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `amount` INT NOT NULL,
  `bank_account` VARCHAR(140) NOT NULL,
  `status` ENUM('PROCESSED','PENDING') NOT NULL DEFAULT 'PROCESSED',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_wd_user` (`user_id`),
  CONSTRAINT `fk_wd_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. TABEL TRANSAKSI PAYMENT GATEWAY MIDTRANS SNAP (BOOKING, TOPUP, RUANGPASS)
CREATE TABLE `payment_orders` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` VARCHAR(60) NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `purpose` ENUM('BOOKING','TOPUP','RUANGPASS') NOT NULL,
  `amount` INT NOT NULL,
  `snap_token` VARCHAR(120) DEFAULT NULL,
  `redirect_url` VARCHAR(255) DEFAULT NULL,
  `payload_json` TEXT DEFAULT NULL,
  `midtrans_status` VARCHAR(30) NOT NULL DEFAULT 'PENDING',
  `payment_type` VARCHAR(40) DEFAULT NULL,
  `booking_id` INT UNSIGNED DEFAULT NULL,
  `settled_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_po_order_id` (`order_id`),
  KEY `idx_po_user` (`user_id`, `created_at`),
  CONSTRAINT `fk_po_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_po_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- DATA OPERASIONAL KOTA MALANG (16 AKUN TERDAFTAR, 8 TITIK LAHAN, TRANSAKSI RIIL)
-- Kata sandi/PIN awal seluruh akun terdaftar: 123456 (bcrypt hash)
-- ============================================================================

INSERT INTO `users` (`id`, `role`, `name`, `phone`, `email`, `password_hash`, `avatar_text`, `subtitle`, `nik_ktp`, `address`, `default_vehicle_type`, `default_plate`, `vehicle_model`, `attendant_code`, `shift_schedule`, `bank_info`, `is_verified`, `wallet_balance`) VALUES
-- PENGEMUDI (6 Akun Aktif Kota Malang)
(1,  'DRIVER',    'Rizky Pratama',          '081298765432', 'rizky.pratama@gmail.com',      '$2y$10$9U2VCOMoL0a8SZE5.P6JpeVCfQsieZbBxCf.GcmLnlL.YRmkx51N2', 'RP', 'Pengemudi Mobil & Motor • Lowokwaru',      NULL,               'Jl. Bunga Coklat No. 14, Lowokwaru, Malang',       'MOBIL', 'N 1234 ABC', 'Honda HR-V E CVT Putih',   NULL,    NULL,                      NULL,                                        1, 525000),
(4,  'DRIVER',    'Nadia Putri Maharani',   '085711223344', 'nadia.maharani@gmail.com',     '$2y$10$9U2VCOMoL0a8SZE5.P6JpeVCfQsieZbBxCf.GcmLnlL.YRmkx51N2', 'NM', 'Member Motor Aktif • Mahasiswi UB',        NULL,               'Jl. Kerto Raharjo No. 28, Ketawanggede, Malang',   'MOTOR', 'N 4582 ABX', 'Honda Vario 160 ABS Merah',NULL,    NULL,                      NULL,                                        1, 145000),
(5,  'DRIVER',    'Dimas Adi Saputra',      '082133445566', 'dimas.saputra@gmail.com',      '$2y$10$9U2VCOMoL0a8SZE5.P6JpeVCfQsieZbBxCf.GcmLnlL.YRmkx51N2', 'DS', 'Pengemudi Mobil • Karyawan Swasta',        NULL,               'Jl. Candi Mendut Selatan No. 9, Blimbing, Malang', 'MOBIL', 'N 1789 KLM', 'Toyota Avanza Veloz Hitam',NULL,    NULL,                      NULL,                                        1, 550000),
(6,  'DRIVER',    'Aulia Rahmawati',        '085644556677', 'aulia.rahmawati@gmail.com',    '$2y$10$9U2VCOMoL0a8SZE5.P6JpeVCfQsieZbBxCf.GcmLnlL.YRmkx51N2', 'AR', 'Member Motor Aktif • Mahasiswi Polinema',  NULL,               'Jl. Simpang Remujung No. 11, Jatimulyo, Malang',   'MOTOR', 'N 3219 BDE', 'Yamaha NMAX 155 Abu-abu',  NULL,    NULL,                      NULL,                                        1,  85000),
(7,  'DRIVER',    'Fajar Nugroho',          '081355667788', 'fajar.nugroho@gmail.com',      '$2y$10$9U2VCOMoL0a8SZE5.P6JpeVCfQsieZbBxCf.GcmLnlL.YRmkx51N2', 'FN', 'Pengemudi Motor • Area Sumbersari',        NULL,               'Jl. Bendungan Sutami No. 52, Sumbersari, Malang',  'MOTOR', 'N 6741 EFG', 'Honda Scoopy Prestige',    NULL,    NULL,                      NULL,                                        1, 248000),
(8,  'DRIVER',    'Salsa Permatasari',      '087766778899', 'salsa.permatasari@gmail.com',  '$2y$10$9U2VCOMoL0a8SZE5.P6JpeVCfQsieZbBxCf.GcmLnlL.YRmkx51N2', 'SP', 'Member Mobil Aktif • Area Dieng & Klojen', NULL,               'Jl. Raya Tidar Permai Blok B-4, Sukun, Malang',    'MOBIL', 'N 1094 GHI', 'Honda Brio RS Kuning',     NULL,    NULL,                      NULL,                                        1, 180000),

-- PEMILIK LAHAN (5 Mitra Warga Terverifikasi)
(2,  'LANDOWNER', 'Budi Santoso',           '081122334455', 'budi.santoso@gmail.com',       '$2y$10$9U2VCOMoL0a8SZE5.P6JpeVCfQsieZbBxCf.GcmLnlL.YRmkx51N2', 'BS', 'Mitra Pemilik Lahan • Koridor Soehat',     '3573051204750001', 'Jl. Soekarno Hatta No. 45, Lowokwaru, Malang',     NULL,    NULL,         NULL,                       NULL,    NULL,                      'BCA 8820-192-331 a.n. Budi Santoso',        1, 485000),
(9,  'LANDOWNER', 'Rina Kusumawati',        '081234567801', 'rina.kusumawati@gmail.com',    '$2y$10$9U2VCOMoL0a8SZE5.P6JpeVCfQsieZbBxCf.GcmLnlL.YRmkx51N2', 'RK', 'Mitra Pemilik Lahan • Dinoyo & Dieng',     '3573055408800003', 'Jl. MT Haryono Gg. VIII No. 12, Dinoyo, Malang',   NULL,    NULL,         NULL,                       NULL,    NULL,                      'BRI 0051-01-024588-50-2 a.n. Rina Kusumawati', 1, 320000),
(10, 'LANDOWNER', 'Hendra Wijaya',          '081234567802', 'hendra.wijaya@gmail.com',      '$2y$10$9U2VCOMoL0a8SZE5.P6JpeVCfQsieZbBxCf.GcmLnlL.YRmkx51N2', 'HW', 'Mitra Pemilik Lahan • Area Merbabu',       '3573011806780002', 'Jl. Merbabu No. 18, Oro-oro Dowo, Klojen, Malang', NULL,    NULL,         NULL,                       NULL,    NULL,                      'Mandiri 144-00-1982734-1 a.n. Hendra Wijaya', 1, 265000),
(11, 'LANDOWNER', 'Siti Aminah',            '081234567803', 'siti.aminah.mlg@gmail.com',    '$2y$10$9U2VCOMoL0a8SZE5.P6JpeVCfQsieZbBxCf.GcmLnlL.YRmkx51N2', 'SA', 'Mitra Pemilik Lahan • Kayutangan',         '3573016203720004', 'Jl. Jend. Basuki Rahmat No. 62, Klojen, Malang',   NULL,    NULL,         NULL,                       NULL,    NULL,                      'BNI 0452-881-920 a.n. Siti Aminah',         1, 410000),
(12, 'LANDOWNER', 'Agus Setiawan',          '081234567804', 'agus.setiawan.mlg@gmail.com',  '$2y$10$9U2VCOMoL0a8SZE5.P6JpeVCfQsieZbBxCf.GcmLnlL.YRmkx51N2', 'AS', 'Mitra Pemilik Lahan • Veteran & Sigura',   '3573050911760005', 'Jl. Veteran No. 29, Penanggungan, Klojen, Malang', NULL,    NULL,         NULL,                       NULL,    NULL,                      'BCA 3850-441-902 a.n. Agus Setiawan',       1, 290000),

-- JURU PARKIR LOKAL (5 Petugas Lapangan Ber-ID Resmi)
(3,  'ATTENDANT', 'Slamet Riyadi',          '087899887766', 'slamet.riyadi@gmail.com',      '$2y$10$9U2VCOMoL0a8SZE5.P6JpeVCfQsieZbBxCf.GcmLnlL.YRmkx51N2', 'SR', 'Juru Parkir Resmi (ID: JK-01) • Soehat',   '3573051502840002', 'Jl. Pisang Kipas Dalam No. 7, Jatimulyo, Malang',  NULL,    NULL,         NULL,                       'JK-01', 'Shift Pagi (07:00–15:00)', 'DANA / BRI 0878-9988-7766 (Slamet Riyadi)', 1, 142500),
(13, 'ATTENDANT', 'Bagus Prakoso',          '087811223301', 'bagus.prakoso@gmail.com',      '$2y$10$9U2VCOMoL0a8SZE5.P6JpeVCfQsieZbBxCf.GcmLnlL.YRmkx51N2', 'BP', 'Juru Parkir Resmi (ID: JK-02) • Dinoyo',   '3573052207890001', 'Jl. Gajayana Gg. III No. 19, Dinoyo, Malang',      NULL,    NULL,         NULL,                       'JK-02', 'Shift Siang (15:00–23:00)','GoPay / BCA 0878-1122-3301 (Bagus Prakoso)',1, 118000),
(14, 'ATTENDANT', 'Dedi Kurniawan',         '087811223302', 'dedi.kurniawan@gmail.com',     '$2y$10$9U2VCOMoL0a8SZE5.P6JpeVCfQsieZbBxCf.GcmLnlL.YRmkx51N2', 'DK', 'Juru Parkir Resmi (ID: JK-03) • Merbabu',  '3573010409860003', 'Jl. Semeru Gg. II No. 6, Klojen, Malang',          NULL,    NULL,         NULL,                       'JK-03', 'Shift Penuh (08:00–20:00)','DANA 0878-1122-3302 (Dedi Kurniawan)',      1,  96000),
(15, 'ATTENDANT', 'Eko Prasetyo',           '087811223303', 'eko.prasetyo@gmail.com',       '$2y$10$9U2VCOMoL0a8SZE5.P6JpeVCfQsieZbBxCf.GcmLnlL.YRmkx51N2', 'EP', 'Juru Parkir Resmi (ID: JK-04) • Kayutangan','3573011905820004','Jl. Arif Rahman Hakim No. 21, Klojen, Malang',     NULL,    NULL,         NULL,                       'JK-04', 'Shift Siang (14:00–22:00)','OVO / BRI 0878-1122-3303 (Eko Prasetyo)',   1, 154000),
(16, 'ATTENDANT', 'Wahyu Hidayat',          '087811223304', 'wahyu.hidayat@gmail.com',      '$2y$10$9U2VCOMoL0a8SZE5.P6JpeVCfQsieZbBxCf.GcmLnlL.YRmkx51N2', 'WH', 'Juru Parkir Resmi (ID: JK-05) • Veteran',  '3573052811900001', 'Jl. Sumbersari Gg. IV No. 15, Lowokwaru, Malang',  NULL,    NULL,         NULL,                       'JK-05', 'Shift Pagi (07:00–16:00)', 'DANA 0878-1122-3304 (Wahyu Hidayat)',       1, 108500);

-- 8 TITIK LAHAN PARKIR NYATA DI KORIDOR PADAT KOTA MALANG
INSERT INTO `parking_spots` (`id`, `landowner_id`, `attendant_id`, `name`, `short_name`, `category`, `address`, `access_note`, `distance_m`, `slots_car`, `slots_bike`, `occupied_car`, `occupied_bike`, `price_motor`, `price_mobil`, `jukir_label`, `jukir_phone`, `facilities_json`, `photo_url`, `map_top`, `map_left`, `latitude`, `longitude`, `rating_avg`, `reviews_count`, `is_open`) VALUES
(1, 2, 3, 'Garasi Keluarga Pak Budi — Soekarno Hatta No. 45', 'Garasi Pak Budi', 'Mobil',
 'Jl. Soekarno Hatta No. 45, Lowokwaru, Kota Malang',
 'Masuk 30m dari Jl. Soekarno Hatta tepat sebelah minimarket, pagar hijau tua berplang resmi RuangParkir.',
 180, 5, 12, 2, 2, 3000, 8000, 'Slamet Riyadi (ID: JK-01)', '0878-9988-7766',
 '["CCTV 24 Jam","Kanopi Beratap","Akses Jalan Lebar","Dijaga Jukir Resmi"]',
 'https://images.unsplash.com/photo-1590674899484-d5640e854abe?w=700&auto=format&fit=crop&q=80',
 '35%', '18%', -7.9438000, 112.6164000, 4.92, 48, 1),

(2, 9, 13, 'Halaman Bu Rina — MT Haryono Dinoyo (Dekat UB)', 'Halaman Bu Rina', 'Mobil',
 'Jl. MT Haryono Gg. VIII No. 12, Dinoyo, Lowokwaru, Malang',
 'Masuk Gang VIII seberang gerbang barat UB, rumah berkanopi abu-abu 45m dari jalan raya.',
 320, 4, 10, 0, 1, 3000, 8000, 'Bagus Prakoso (ID: JK-02)', '0878-1122-3301',
 '["Gerbang Tertutup","Penerangan LED","Dijaga Jukir Resmi","Lantai Paving"]',
 'https://images.unsplash.com/photo-1506521781263-d8422e82f27a?w=700&auto=format&fit=crop&q=80',
 '46%', '30%', -7.9472000, 112.6122000, 4.85, 34, 1),

(3, 10, 14, 'Lahan Parkir Pak Hendra — Jl. Merbabu No. 18', 'Lahan Merbabu', 'Motor',
 'Jl. Merbabu No. 18, Oro-oro Dowo, Klojen, Kota Malang',
 'Halaman samping rumah nomor 18 dekat deretan kafe & kuliner Merbabu, khusus sepeda motor.',
 540, 0, 16, 0, 0, 3000, 8000, 'Dedi Kurniawan (ID: JK-03)', '0878-1122-3302',
 '["Khusus Roda Dua","Kanopi Penuh","Penerangan Terang","Dekat Pusat Kuliner"]',
 'https://images.unsplash.com/photo-1568605117036-5fe5e7bab0b7?w=700&auto=format&fit=crop&q=80',
 '65%', '58%', -7.9708000, 112.6256000, 4.80, 29, 1),

(4, 11, 15, 'Pelataran Ruko Bu Siti — Kayutangan Heritage', 'Ruko Kayutangan', 'Mobil',
 'Jl. Jenderal Basuki Rahmat No. 62, Kauman, Klojen, Malang',
 'Akses masuk melalui sisi samping ruko batik Kayutangan, muat mobil MPV/SUV & motor.',
 820, 6, 15, 0, 0, 3000, 8000, 'Eko Prasetyo (ID: JK-04)', '0878-1122-3303',
 '["CCTV 24 Jam","Akses Utama Lebar","Dekat Kayutangan","Dijaga Jukir Resmi"]',
 'https://images.unsplash.com/photo-1573348722427-f1d6819fdf98?w=700&auto=format&fit=crop&q=80',
 '74%', '66%', -7.9814000, 112.6305000, 4.90, 52, 1),

(5, 12, 16, 'Garasi Pak Agus — Jl. Veteran No. 29 (UM & UB)', 'Garasi Veteran', 'Mobil',
 'Jl. Veteran No. 29, Penanggungan, Klojen, Kota Malang',
 'Seberang gerbang selatan UB / dekat Matos & UM, akses masuk rata bebas banjir.',
 490, 4, 12, 0, 0, 3000, 8000, 'Wahyu Hidayat (ID: JK-05)', '0878-1122-3304',
 '["Dekat Kampus UM & UB","Kanopi Beratap","CCTV 24 Jam","Dijaga Jukir Resmi"]',
 'https://images.unsplash.com/photo-1470224114660-3f6686c562eb?w=700&auto=format&fit=crop&q=80',
 '54%', '42%', -7.9554000, 112.6152000, 4.88, 27, 1),

(6, 12, 16, 'Halaman Griya Damai — Sigura-gura Barat No. 14', 'Griya Sigura', 'Motor',
 'Jl. Sigura-gura Barat No. 14, Sumbersari, Lowokwaru, Malang',
 'Halaman rumah pagar hitam 50m dari pertigaan Sigura-gura, sangat cocok untuk komuter motor.',
 610, 0, 18, 0, 0, 3000, 8000, 'Wahyu Hidayat (ID: JK-05)', '0878-1122-3304',
 '["Khusus Roda Dua","CCTV 24 Jam","Kanopi Penuh","Akses 24 Jam"]',
 'https://images.unsplash.com/photo-1558981806-ec527fa84c39?w=700&auto=format&fit=crop&q=80',
 '56%', '22%', -7.9578000, 112.6075000, 4.86, 23, 1),

(7, 2, 3, 'Garasi Ruko Pak Budi II — Polinema Soehat Blok C-7', 'Ruko Polinema', 'Mobil',
 'Jl. Soekarno Hatta Indah Blok C-7, Mojolangu, Lowokwaru, Malang',
 '150m utara gerbang Polinema, pelataran ruko berpaving luas & mudah manuver.',
 290, 5, 10, 0, 0, 3000, 8000, 'Slamet Riyadi (ID: JK-01)', '0878-9988-7766',
 '["Dekat Polinema","Lantai Paving Luas","Penerangan LED","Dijaga Jukir Resmi"]',
 'https://images.unsplash.com/photo-1590674899484-d5640e854abe?w=700&auto=format&fit=crop&q=80',
 '28%', '34%', -7.9395000, 112.6198000, 4.91, 19, 1),

(8, 9, 13, 'Lahan Parkir Bu Rina II — Raya Dieng No. 34', 'Lahan Dieng', 'Mobil',
 'Jl. Raya Dieng No. 34, Pisang Candi, Sukun, Kota Malang',
 'Halaman depan paviliun Jl. Raya Dieng dekat kawasan kafe & kuliner Dieng, akses langsung jalan utama.',
 940, 4, 10, 0, 0, 3000, 8000, 'Bagus Prakoso (ID: JK-02)', '0878-1122-3301',
 '["Akses Jalan Utama","Kanopi Beratap","CCTV 24 Jam","Dijaga Jukir Resmi"]',
 'https://images.unsplash.com/photo-1506521781263-d8422e82f27a?w=700&auto=format&fit=crop&q=80',
 '70%', '26%', -7.9735000, 112.6104000, 4.84, 21, 1);

-- POS JAGA AKTIF DEFAULT UNTUK MASING-MASING JURU PARKIR (DAPAT DIGANTI SAAT ROLLING SHIFT)
UPDATE `users` SET `active_spot_id` = 1 WHERE `id` = 3;
UPDATE `users` SET `active_spot_id` = 2 WHERE `id` = 13;
UPDATE `users` SET `active_spot_id` = 3 WHERE `id` = 14;
UPDATE `users` SET `active_spot_id` = 4 WHERE `id` = 15;
UPDATE `users` SET `active_spot_id` = 5 WHERE `id` = 16;

-- LANGGANAN MEMBERSHIP BULANAN AKTIF (MOTOR Rp210.000 & MOBIL Rp430.000 / 30 HARI • 6 JAM/HARI — 40:30:30)
INSERT INTO `ruangpass_subscriptions` (`id`, `user_id`, `vehicle_type`, `price_paid`, `total_quota`, `remaining_quota`, `landowner_pool`, `jukir_pool`, `platform_margin`, `payment_method`, `status`, `starts_at`, `expires_at`) VALUES
(1, 4, 'MOTOR', 210000, 30, 24,  72000,  54000,  84000, 'SALDO', 'ACTIVE', DATE_SUB(NOW(), INTERVAL 6 DAY),  DATE_ADD(NOW(), INTERVAL 24 DAY)),
(2, 6, 'MOTOR', 210000, 30, 19,  72000,  54000,  84000, 'QRIS',  'ACTIVE', DATE_SUB(NOW(), INTERVAL 11 DAY), DATE_ADD(NOW(), INTERVAL 19 DAY)),
(3, 8, 'MOBIL', 430000, 30, 26, 156000, 117000, 157000, 'SALDO', 'ACTIVE', DATE_SUB(NOW(), INTERVAL 4 DAY),  DATE_ADD(NOW(), INTERVAL 26 DAY));

-- BOOKING RIIL: ANTREAN MASUK (2), PARKIR AKTIF REAL-TIME (3 — TERMASUK FLAT & OVERSTAY NYATA!), RIWAYAT SELESAI (11)
INSERT INTO `bookings` (`id`, `booking_code`, `driver_id`, `spot_id`, `attendant_id`, `vehicle_type`, `vehicle_label`, `plate_number`, `slot_label`, `planned_duration_hours`, `payment_method`, `promo_code`, `used_ruangpass`, `ruangpass_id`, `base_parking_tariff`, `platform_fee`, `overstay_hours`, `overstay_fee`, `total_user_paid`, `share_landowner`, `share_jukir`, `share_platform`, `status`, `checked_in_at`, `checked_out_at`, `actual_duration_label`, `created_at`) VALUES
-- 2 Antrean Menunggu Check-In (siap dipindai langsung di Pos Pak Slamet JK-01)
(1,  'RP-90101', 5, 1, 3,  'MOBIL', 'Toyota Avanza Veloz Hitam', 'N 1789 KLM', 'Slot A-03', 3, 'SALDO',     NULL, 0, NULL, 8000, 2000, 0, 0, 10000, 0,    0,    0,    'WAITING_CHECKIN', NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 12 MINUTE)),
(2,  'RP-90102', 6, 1, 3,  'MOTOR', 'Yamaha NMAX 155 Abu-abu',   'N 3219 BDE', 'Slot M-03', 6, 'RUANGPASS', NULL, 1, 2,    0,    0,    0, 0, 0,     0,    0,    0,    'WAITING_CHECKIN', NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 8 MINUTE)),

-- 3 Kendaraan Sedang Terparkir Aktif (waktu masuk riil untuk argometer server-side)
-- RP-90201: Parkir 1j 42m lalu (dalam batas flat 3 jam -> Rp0 overstay saat check-out; Mobil Reguler Rp10.000)
(3,  'RP-90201', 8, 1, 3,  'MOBIL', 'Honda Brio RS Kuning',      'N 1094 GHI', 'Slot A-01', 3, 'SALDO',     NULL, 0, NULL, 8000, 2000, 0, 0, 10000, 0,    0,    0,    'ACTIVE', DATE_SUB(NOW(), INTERVAL 102 MINUTE), NULL, NULL, DATE_SUB(NOW(), INTERVAL 110 MINUTE)),
-- RP-90202: Parkir 4j 35m lalu (melewati 3 jam -> otomatis +2 jam overstay Rp2.000 saat check-out!)
(4,  'RP-90202', 7, 1, 3,  'MOTOR', 'Honda Scoopy Prestige',     'N 6741 EFG', 'Slot M-01', 5, 'SALDO',     NULL, 0, NULL, 3000, 1000, 0, 0, 4000,  0,    0,    0,    'ACTIVE', DATE_SUB(NOW(), INTERVAL 275 MINUTE), NULL, NULL, DATE_SUB(NOW(), INTERVAL 285 MINUTE)),
-- RP-90203: Parkir 45 menit lalu dengan Membership Motor di Pos Pak Bagus (Spot #2 — batas 6 jam/hari)
(5,  'RP-90203', 4, 2, 13, 'MOTOR', 'Honda Vario 160 ABS Merah', 'N 4582 ABX', 'Slot M-01', 6, 'RUANGPASS', NULL, 1, 1,    0,    0,    0, 0, 0,     0,    0,    0,    'ACTIVE', DATE_SUB(NOW(), INTERVAL 45 MINUTE),  NULL, NULL, DATE_SUB(NOW(), INTERVAL 50 MINUTE)),

-- 11 Transaksi Selesai (40:30:30 + Booking Fee Motor Rp1.000 / Mobil Rp2.000 & Membership 30 Hari 40:30:30)
(6,  'RP-88412', 1, 1, 3,  'MOBIL', 'Honda HR-V E CVT Putih',    'N 1234 ABC', 'Slot A-02', 3, 'SALDO',     NULL, 0, NULL, 8000, 2000, 0, 0, 10000, 3200, 2400, 4400, 'FINISHED', DATE_SUB(NOW(), INTERVAL 26 HOUR),  DATE_SUB(NOW(), INTERVAL 24 HOUR),  '2j 0m (Flat)',    DATE_SUB(NOW(), INTERVAL 27 HOUR)),
(7,  'RP-87905', 1, 4, 15, 'MOBIL', 'Honda HR-V E CVT Putih',    'N 1234 ABC', 'Slot A-01', 5, 'SALDO',     NULL, 0, NULL, 8000, 2000, 2, 2000, 12000, 4000, 3000, 5000, 'FINISHED', DATE_SUB(NOW(), INTERVAL 52 HOUR),  DATE_SUB(NOW(), INTERVAL 47 HOUR),  '5j 0m (+2 Jam)',  DATE_SUB(NOW(), INTERVAL 53 HOUR)),
(8,  'RP-87410', 1, 2, 13, 'MOTOR', 'Honda Vario 125 Hitam',     'N 1234 ABC', 'Slot M-04', 3, 'QRIS',      NULL, 0, NULL, 3000, 1000, 0, 0, 4000,  1200,  900, 1900, 'FINISHED', DATE_SUB(NOW(), INTERVAL 76 HOUR),  DATE_SUB(NOW(), INTERVAL 74 HOUR),  '1j 50m (Flat)',   DATE_SUB(NOW(), INTERVAL 77 HOUR)),
(9,  'RP-86921', 4, 1, 3,  'MOTOR', 'Honda Vario 160 ABS Merah', 'N 4582 ABX', 'Slot M-02', 6, 'RUANGPASS', NULL, 1, 1,    0,    0,    0, 0, 0,     2400, 1800,    0, 'FINISHED', DATE_SUB(NOW(), INTERVAL 30 HOUR),  DATE_SUB(NOW(), INTERVAL 26 HOUR),  '4j 0m (Paket 6j)',DATE_SUB(NOW(), INTERVAL 31 HOUR)),
(10, 'RP-86408', 4, 5, 16, 'MOTOR', 'Honda Vario 160 ABS Merah', 'N 4582 ABX', 'Slot M-05', 7, 'RUANGPASS', NULL, 1, 1,    0,    0,    1, 1000, 1000, 2800, 2100,  300, 'FINISHED', DATE_SUB(NOW(), INTERVAL 55 HOUR),  DATE_SUB(NOW(), INTERVAL 48 HOUR),  '7j 0m (+1 Jam)',  DATE_SUB(NOW(), INTERVAL 56 HOUR)),
(11, 'RP-85990', 5, 4, 15, 'MOBIL', 'Toyota Avanza Veloz Hitam', 'N 1789 KLM', 'Slot A-04', 3, 'QRIS',      NULL, 0, NULL, 8000, 2000, 0, 0, 10000, 3200, 2400, 4400, 'FINISHED', DATE_SUB(NOW(), INTERVAL 40 HOUR),  DATE_SUB(NOW(), INTERVAL 38 HOUR),  '2j 15m (Flat)',   DATE_SUB(NOW(), INTERVAL 41 HOUR)),
(12, 'RP-85514', 6, 7, 3,  'MOTOR', 'Yamaha NMAX 155 Abu-abu',   'N 3219 BDE', 'Slot M-01', 6, 'RUANGPASS', NULL, 1, 2,    0,    0,    0, 0, 0,     2400, 1800,    0, 'FINISHED', DATE_SUB(NOW(), INTERVAL 35 HOUR),  DATE_SUB(NOW(), INTERVAL 30 HOUR),  '5j 0m (Paket 6j)',DATE_SUB(NOW(), INTERVAL 36 HOUR)),
(13, 'RP-85102', 7, 3, 14, 'MOTOR', 'Honda Scoopy Prestige',     'N 6741 EFG', 'Slot M-06', 5, 'SALDO',     NULL, 0, NULL, 3000, 1000, 2, 2000, 6000, 2000, 1500, 2500, 'FINISHED', DATE_SUB(NOW(), INTERVAL 48 HOUR),  DATE_SUB(NOW(), INTERVAL 43 HOUR),  '5j 0m (+2 Jam)',  DATE_SUB(NOW(), INTERVAL 49 HOUR)),
(14, 'RP-84831', 8, 8, 13, 'MOBIL', 'Honda Brio RS Kuning',      'N 1094 GHI', 'Slot A-02', 6, 'RUANGPASS', NULL, 1, 3,    0,    0,    0, 0, 0,     5200, 3900,    0, 'FINISHED', DATE_SUB(NOW(), INTERVAL 62 HOUR),  DATE_SUB(NOW(), INTERVAL 57 HOUR),  '5j 0m (Paket 6j)',DATE_SUB(NOW(), INTERVAL 63 HOUR)),
(15, 'RP-84320', 5, 5, 16, 'MOBIL', 'Toyota Avanza Veloz Hitam', 'N 1789 KLM', 'Slot A-03', 4, 'SALDO',     NULL, 0, NULL, 8000, 2000, 1, 1000, 11000, 3600, 2700, 4700, 'FINISHED', DATE_SUB(NOW(), INTERVAL 84 HOUR),  DATE_SUB(NOW(), INTERVAL 80 HOUR),  '4j 0m (+1 Jam)',  DATE_SUB(NOW(), INTERVAL 85 HOUR)),
(16, 'RP-83915', 7, 6, 16, 'MOTOR', 'Honda Scoopy Prestige',     'N 6741 EFG', 'Slot M-03', 3, 'SALDO',     'HEMAT1K', 0, NULL, 3000, 0, 0, 0, 3000, 1200, 900, 900, 'FINISHED', DATE_SUB(NOW(), INTERVAL 96 HOUR),  DATE_SUB(NOW(), INTERVAL 94 HOUR),  '1j 40m (Flat)',   DATE_SUB(NOW(), INTERVAL 97 HOUR));

-- ULASAN PENGGUNA NYATA (10 Review Terverifikasi)
INSERT INTO `reviews` (`booking_id`, `spot_id`, `driver_id`, `rating`, `feedback_tags`, `comment`, `qc_flag`, `created_at`) VALUES
(6,  1, 1, 5, 'Jukir Ramah,Aman & Terjaga,Garasi Bersih',   'Garasi luas, berkanopi, Pak Slamet ramah banget bantu arahkan keluar ke Soehat.', 0, DATE_SUB(NOW(), INTERVAL 23 HOUR)),
(7,  4, 1, 5, 'Akses Mudah,Aman & Terjaga',                 'Sangat menolong kalau mau ke Kayutangan sore hari tanpa muter-muter cari parkir.', 0, DATE_SUB(NOW(), INTERVAL 46 HOUR)),
(8,  2, 1, 5, 'Jukir Ramah,Akses Mudah',                    'Dekat sekali dengan gerbang UB, gang mudah ditemukan dan gerbang tertutup aman.', 0, DATE_SUB(NOW(), INTERVAL 73 HOUR)),
(9,  1, 4, 5, 'Jukir Ramah,Garasi Bersih',                  'Pakai RuangPass super cepat tinggal scan QR, tidak perlu keluarkan uang tunai.',  0, DATE_SUB(NOW(), INTERVAL 27 HOUR)),
(10, 5, 4, 5, 'Aman & Terjaga,Akses Mudah',                 'Lokasi strategis dekat UB & Matos, overstay 1 jam juga cuma Rp1.000 transparan.', 0, DATE_SUB(NOW(), INTERVAL 50 HOUR)),
(11, 4, 5, 5, 'Aman & Terjaga,Jukir Ramah',                 'Pelataran luas muat Avanza dengan nyaman, Pak Eko sigap membantu parkir.',        0, DATE_SUB(NOW(), INTERVAL 37 HOUR)),
(12, 7, 6, 5, 'Akses Mudah,Garasi Bersih',                  'Sangat dekat Polinema, cocok buat mahasiswa yang kuliah tiap hari.',              0, DATE_SUB(NOW(), INTERVAL 32 HOUR)),
(13, 3, 7, 4, 'Akses Mudah,Aman & Terjaga',                 'Kanopi penuh tidak kehujanan waktu nongkrong di area Merbabu.',                   0, DATE_SUB(NOW(), INTERVAL 42 HOUR)),
(14, 8, 8, 5, 'Garasi Bersih,Jukir Ramah',                  'Akses langsung jalan Raya Dieng, penerangan malam sangat terang.',                0, DATE_SUB(NOW(), INTERVAL 59 HOUR)),
(15, 5, 5, 5, 'Aman & Terjaga,Akses Mudah',                 'CCTV aktif dan bebas ribut soal tarif karena semua tercatat di aplikasi.',        0, DATE_SUB(NOW(), INTERVAL 79 HOUR));

-- BOOKMARK FAVORIT PENGGUNA
INSERT INTO `bookmarks` (`user_id`, `spot_id`) VALUES
(1, 1), (1, 4), (4, 1), (4, 2), (5, 4), (6, 7);

-- RIWAYAT TRANSAKSI DOMPET & BAGI HASIL (AUDIT TRAIL 40:30:30)
INSERT INTO `wallet_transactions` (`user_id`, `booking_id`, `tx_type`, `amount`, `balance_after`, `description`, `created_at`) VALUES
(1,  NULL, 'TOPUP',          551000, 551000, 'Top Up Saldo RuangPay via Midtrans QRIS',                                   DATE_SUB(NOW(), INTERVAL 80 HOUR)),
(1,  8,    'BOOKING_PAY',     -4000, 547000, 'Pembayaran Parkir #RP-87410 (Motor Flat 3 Jam + Booking Fee Rp1.000)',      DATE_SUB(NOW(), INTERVAL 77 HOUR)),
(1,  7,    'BOOKING_PAY',    -10000, 537000, 'Deposit Parkir #RP-87905 (Mobil Flat 3 Jam + Booking Fee Rp2.000)',         DATE_SUB(NOW(), INTERVAL 53 HOUR)),
(1,  7,    'OVERSTAY_PAY',    -2000, 535000, 'Pelunasan Overstay #RP-87905 (+2 Jam)',                                     DATE_SUB(NOW(), INTERVAL 47 HOUR)),
(1,  6,    'BOOKING_PAY',    -10000, 525000, 'Pembayaran Parkir #RP-88412 (Mobil Flat 3 Jam + Booking Fee Rp2.000)',      DATE_SUB(NOW(), INTERVAL 27 HOUR)),

(4,  NULL, 'TOPUP',          356000, 356000, 'Top Up Saldo RuangPay via Transfer Virtual Account',                        DATE_SUB(NOW(), INTERVAL 7 DAY)),
(4,  NULL, 'RUANGPASS_BUY', -210000, 146000, 'Pembelian Membership Motor (30 Hari • Patokan 6 Jam/Hari)',                 DATE_SUB(NOW(), INTERVAL 6 DAY)),
(4,  10,   'OVERSTAY_PAY',    -1000, 145000, 'Pelunasan Overstay #RP-86408 (+1 Jam di luar patokan 6 jam/hari)',          DATE_SUB(NOW(), INTERVAL 51 HOUR)),

(8,  NULL, 'TOPUP',          610000, 610000, 'Top Up Saldo RuangPay via Midtrans Virtual Account',                        DATE_SUB(NOW(), INTERVAL 5 DAY)),
(8,  NULL, 'RUANGPASS_BUY', -430000, 180000, 'Pembelian Membership Mobil (30 Hari • Patokan 6 Jam/Hari)',                 DATE_SUB(NOW(), INTERVAL 4 DAY)),

(2,  6,    'REVENUE_SHARE',    3200, 480200, 'Bagi Hasil Pemilik 40% Transaksi #RP-88412 (Garasi Pak Budi)',              DATE_SUB(NOW(), INTERVAL 24 HOUR)),
(2,  9,    'REVENUE_SHARE',    2400, 482600, 'Alokasi Pool Membership Motor Pemilik Rp2.400 Transaksi #RP-86921',         DATE_SUB(NOW(), INTERVAL 28 HOUR)),
(2,  12,   'REVENUE_SHARE',    2400, 485000, 'Alokasi Pool Membership Motor Pemilik Rp2.400 Transaksi #RP-85514',         DATE_SUB(NOW(), INTERVAL 33 HOUR)),
(2,  NULL, 'WITHDRAW',      -200000, 477000, 'Pencairan Saldo Mitra ke BCA 8820-192-331 a.n. Budi Santoso',               DATE_SUB(NOW(), INTERVAL 4 DAY)),

(9,  8,    'REVENUE_SHARE',    1200, 314800, 'Bagi Hasil Pemilik 40% Transaksi #RP-87410 (Halaman Bu Rina)',              DATE_SUB(NOW(), INTERVAL 74 HOUR)),
(9,  14,   'REVENUE_SHARE',    5200, 320000, 'Alokasi Pool Membership Mobil Pemilik Rp5.200 Transaksi #RP-84831',         DATE_SUB(NOW(), INTERVAL 60 HOUR)),

(11, 7,    'REVENUE_SHARE',    4000, 406800, 'Bagi Hasil Pemilik 40% Transaksi #RP-87905 (Ruko Kayutangan)',              DATE_SUB(NOW(), INTERVAL 47 HOUR)),
(11, 11,   'REVENUE_SHARE',    3200, 410000, 'Bagi Hasil Pemilik 40% Transaksi #RP-85990 (Ruko Kayutangan)',              DATE_SUB(NOW(), INTERVAL 38 HOUR)),

(3,  6,    'REVENUE_SHARE',    2400, 138900, 'Upah Bagi Hasil Jukir 30% Transaksi #RP-88412',                             DATE_SUB(NOW(), INTERVAL 24 HOUR)),
(3,  9,    'REVENUE_SHARE',    1800, 140700, 'Alokasi Pool Membership Motor Jukir Rp1.800 Transaksi #RP-86921',           DATE_SUB(NOW(), INTERVAL 28 HOUR)),
(3,  12,   'REVENUE_SHARE',    1800, 142500, 'Alokasi Pool Membership Motor Jukir Rp1.800 Transaksi #RP-85514',           DATE_SUB(NOW(), INTERVAL 33 HOUR)),

(15, 7,    'REVENUE_SHARE',    3000, 151600, 'Upah Bagi Hasil Jukir 30% Transaksi #RP-87905',                             DATE_SUB(NOW(), INTERVAL 47 HOUR)),
(15, 11,   'REVENUE_SHARE',    2400, 154000, 'Upah Bagi Hasil Jukir 30% Transaksi #RP-85990',                             DATE_SUB(NOW(), INTERVAL 38 HOUR));

-- RIWAYAT PENCAIRAN DANA MITRA
INSERT INTO `withdrawals` (`user_id`, `amount`, `bank_account`, `status`, `created_at`) VALUES
(2,  200000, 'BCA 8820-192-331 a.n. Budi Santoso',        'PROCESSED', DATE_SUB(NOW(), INTERVAL 4 DAY)),
(9,  150000, 'BRI 0051-01-024588-50-2 a.n. Rina Kusumawati','PROCESSED', DATE_SUB(NOW(), INTERVAL 5 DAY)),
(11, 180000, 'BNI 0452-881-920 a.n. Siti Aminah',         'PROCESSED', DATE_SUB(NOW(), INTERVAL 3 DAY)),
(3,  100000, 'DANA / BRI 0878-9988-7766 (Slamet Riyadi)', 'PROCESSED', DATE_SUB(NOW(), INTERVAL 6 DAY));
