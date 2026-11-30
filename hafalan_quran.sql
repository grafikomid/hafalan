-- phpMyAdmin SQL Dump
-- version 4.8.5
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Waktu pembuatan: 26 Apr 2026 pada 11.45
-- Versi server: 10.1.38-MariaDB
-- Versi PHP: 7.3.2

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET AUTOCOMMIT = 0;
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `hafalan_quran`
--

-- --------------------------------------------------------

--
-- Struktur dari tabel `asrama`
--

CREATE TABLE `asrama` (
  `id` int(11) NOT NULL,
  `nama` varchar(50) NOT NULL,
  `kapasitas` int(11) DEFAULT '10',
  `keterangan` text,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

--
-- Dumping data untuk tabel `asrama`
--

INSERT INTO `asrama` (`id`, `nama`, `kapasitas`, `keterangan`, `created_at`, `updated_at`) VALUES
(1, 'Asrama Putra A', 10, NULL, '2025-12-01 09:03:55', '2025-12-31 14:24:08'),
(2, 'Asrama Putra B', 10, NULL, '2025-12-01 09:03:55', '2025-12-31 14:24:08'),
(3, 'Asrama Putri A', 10, NULL, '2025-12-01 09:03:55', '2025-12-31 14:24:08'),
(4, 'Asrama Putri B', 10, NULL, '2025-12-01 09:03:55', '2025-12-31 14:24:08'),
(5, 'Asrama Tahfidz', 10, NULL, '2025-12-01 09:03:55', '2025-12-31 14:24:08');

-- --------------------------------------------------------

--
-- Struktur dari tabel `kelas`
--

CREATE TABLE `kelas` (
  `id` int(11) NOT NULL,
  `nama_kelas` varchar(50) NOT NULL,
  `ustadz_id` int(11) DEFAULT NULL,
  `tingkat` varchar(20) DEFAULT NULL,
  `tahun_ajaran` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struktur dari tabel `pengaturan`
--

CREATE TABLE `pengaturan` (
  `id` int(11) NOT NULL,
  `nama_madrasah` varchar(200) DEFAULT NULL,
  `logo` varchar(255) DEFAULT NULL,
  `tahun_ajaran` varchar(20) DEFAULT NULL,
  `alamat` text,
  `telepon` varchar(20) DEFAULT NULL,
  `email` varchar(100) DEFAULT 'info@madrasahquran.id',
  `website` varchar(100) DEFAULT 'www.madrasahquran.id',
  `kepala_madrasah` varchar(100) DEFAULT 'Dr. Ahmad Syafii, M.Ag',
  `nip_kepala` varchar(50) DEFAULT '196712312345678901',
  `deskripsi` text,
  `wa_api_key` varchar(255) DEFAULT NULL,
  `wa_api_url` varchar(255) DEFAULT NULL,
  `wa_default_number` varchar(20) DEFAULT NULL,
  `sidobe_device_id` varchar(100) DEFAULT NULL,
  `sidobe_sender_name` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

--
-- Dumping data untuk tabel `pengaturan`
--

INSERT INTO `pengaturan` (`id`, `nama_madrasah`, `logo`, `tahun_ajaran`, `alamat`, `telepon`, `email`, `website`, `kepala_madrasah`, `nip_kepala`, `deskripsi`, `wa_api_key`, `wa_api_url`, `wa_default_number`, `sidobe_device_id`, `sidobe_sender_name`, `created_at`, `updated_at`) VALUES
(1, 'Madrasah Al-Quran', 'uploads/logo/logo_1766462124.png', '2025/2026', 'Jl. Pendidikan No. 123, Kota Madani', '(021) 1234-5678', 'info@madrasahquran.id', 'www.madrasahquran.id', 'Dr. Ahmad Syafii, M.Ag', '196712312345678901', 'Madrasah Tahfidz Al-Quran terbaik dengan sistem pembelajaran modern dan berbasis teknologi.', 'GIeeuuiGoNEwokyWXpsRMWy', 'https://api.sidobe.com/wa/v1/send-message', '6282131290542', '', 'Madrasah Al-Quran', '2025-12-11 17:15:54', '2026-04-26 09:44:44');

-- --------------------------------------------------------

--
-- Struktur dari tabel `santri`
--

CREATE TABLE `santri` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `ustadz_id` int(11) DEFAULT NULL,
  `nis` varchar(20) DEFAULT NULL,
  `nama_lengkap` varchar(100) NOT NULL,
  `tanggal_lahir` date DEFAULT NULL,
  `jenis_kelamin` enum('L','P') DEFAULT NULL,
  `asrama` varchar(50) DEFAULT NULL,
  `kelas` varchar(50) DEFAULT NULL,
  `status` enum('aktif','nonaktif') DEFAULT 'aktif',
  `wali_murid` varchar(100) DEFAULT NULL,
  `telepon_wali` varchar(20) DEFAULT NULL,
  `alamat` text,
  `tanggal_masuk` date DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struktur dari tabel `setoran_hafalan`
--

CREATE TABLE `setoran_hafalan` (
  `id` int(11) NOT NULL,
  `santri_id` int(11) DEFAULT NULL,
  `ustadz_id` int(11) DEFAULT NULL,
  `surat` varchar(100) NOT NULL,
  `ayat_awal` int(11) DEFAULT NULL,
  `ayat_akhir` int(11) DEFAULT NULL,
  `juz` int(11) DEFAULT NULL,
  `nilai` decimal(4,2) DEFAULT NULL,
  `catatan` text,
  `tanggal_setor` date DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struktur dari tabel `target_hafalan`
--

CREATE TABLE `target_hafalan` (
  `id` int(11) NOT NULL,
  `kelas_id` int(11) DEFAULT NULL,
  `santri_id` int(11) DEFAULT NULL,
  `target_juz` int(11) DEFAULT NULL,
  `target_surat` varchar(100) DEFAULT NULL,
  `tanggal_target` date DEFAULT NULL,
  `status` enum('belum','selesai') DEFAULT 'belum',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struktur dari tabel `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','pengampu','wali_murid') NOT NULL,
  `santri_id` int(11) DEFAULT NULL,
  `nama_lengkap` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

--
-- Dumping data untuk tabel `users`
--

INSERT INTO `users` (`id`, `username`, `password`, `role`, `santri_id`, `nama_lengkap`, `email`, `created_at`) VALUES
(7, 'admin', '$2y$10$poe8SCZ9nk2JaoAkEN8h7OUok4Ng6YkezFVReowVpxQg5xWuttArS', 'admin', NULL, 'Administrator', 'admin@madrasah.sch.id', '2025-12-01 03:09:56'),
(8, 'ustadz', '$2y$10$Rcq3jAWrB0XtbmkjSEbjwemKNPpZ4b.mFKb2A6vPtXt25qLSCZ2gm', 'pengampu', NULL, 'Ustadz Ahmad', 'ustadz@madrasah.sch.id', '2025-12-01 03:09:56'),
(9, 'wali', '$2y$10$Rcq3jAWrB0XtbmkjSEbjwemKNPpZ4b.mFKb2A6vPtXt25qLSCZ2gm', 'wali_murid', NULL, 'Wali Murid', 'wali@madrasah.sch.id', '2025-12-01 03:09:56'),
(15, 'wali_santri1', '$2y$10$Rcq3jAWrB0XtbmkjSEbjwemKNPpZ4b.mFKb2A6vPtXt25qLSCZ2gm', 'wali_murid', NULL, 'Wali Lutfiarega', 'wali1@example.com', '2025-12-22 09:21:24');

-- --------------------------------------------------------

--
-- Struktur dari tabel `ustadz`
--

CREATE TABLE `ustadz` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `kode_ustadz` varchar(20) DEFAULT NULL,
  `nama_lengkap` varchar(100) NOT NULL,
  `spesialisasi` varchar(100) DEFAULT NULL,
  `telepon` varchar(20) DEFAULT NULL,
  `informasi_tambahan` text,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `status` enum('aktif','nonaktif') DEFAULT 'aktif'
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struktur dari tabel `wa_notifikasi_log`
--

CREATE TABLE `wa_notifikasi_log` (
  `id` int(11) NOT NULL,
  `santri_id` int(11) DEFAULT NULL,
  `nomor_tujuan` varchar(20) DEFAULT NULL,
  `pesan` text,
  `status` enum('success','failed') DEFAULT 'failed',
  `response` text,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

--
-- Indexes for dumped tables
--

--
-- Indeks untuk tabel `asrama`
--
ALTER TABLE `asrama`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `kelas`
--
ALTER TABLE `kelas`
  ADD PRIMARY KEY (`id`),
  ADD KEY `ustadz_id` (`ustadz_id`);

--
-- Indeks untuk tabel `pengaturan`
--
ALTER TABLE `pengaturan`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `santri`
--
ALTER TABLE `santri`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `nis` (`nis`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `fk_santri_ustadz` (`ustadz_id`);

--
-- Indeks untuk tabel `setoran_hafalan`
--
ALTER TABLE `setoran_hafalan`
  ADD PRIMARY KEY (`id`),
  ADD KEY `santri_id` (`santri_id`),
  ADD KEY `ustadz_id` (`ustadz_id`);

--
-- Indeks untuk tabel `target_hafalan`
--
ALTER TABLE `target_hafalan`
  ADD PRIMARY KEY (`id`),
  ADD KEY `kelas_id` (`kelas_id`),
  ADD KEY `santri_id` (`santri_id`);

--
-- Indeks untuk tabel `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indeks untuk tabel `ustadz`
--
ALTER TABLE `ustadz`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `kode_ustadz` (`kode_ustadz`),
  ADD KEY `user_id` (`user_id`);

--
-- Indeks untuk tabel `wa_notifikasi_log`
--
ALTER TABLE `wa_notifikasi_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `santri_id` (`santri_id`);

--
-- AUTO_INCREMENT untuk tabel yang dibuang
--

--
-- AUTO_INCREMENT untuk tabel `asrama`
--
ALTER TABLE `asrama`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT untuk tabel `kelas`
--
ALTER TABLE `kelas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `pengaturan`
--
ALTER TABLE `pengaturan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT untuk tabel `santri`
--
ALTER TABLE `santri`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT untuk tabel `setoran_hafalan`
--
ALTER TABLE `setoran_hafalan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `target_hafalan`
--
ALTER TABLE `target_hafalan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=25;

--
-- AUTO_INCREMENT untuk tabel `ustadz`
--
ALTER TABLE `ustadz`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT untuk tabel `wa_notifikasi_log`
--
ALTER TABLE `wa_notifikasi_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Ketidakleluasaan untuk tabel pelimpahan (Dumped Tables)
--

--
-- Ketidakleluasaan untuk tabel `kelas`
--
ALTER TABLE `kelas`
  ADD CONSTRAINT `kelas_ibfk_1` FOREIGN KEY (`ustadz_id`) REFERENCES `ustadz` (`id`);

--
-- Ketidakleluasaan untuk tabel `santri`
--
ALTER TABLE `santri`
  ADD CONSTRAINT `fk_santri_ustadz` FOREIGN KEY (`ustadz_id`) REFERENCES `ustadz` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `santri_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Ketidakleluasaan untuk tabel `setoran_hafalan`
--
ALTER TABLE `setoran_hafalan`
  ADD CONSTRAINT `setoran_hafalan_ibfk_1` FOREIGN KEY (`santri_id`) REFERENCES `santri` (`id`),
  ADD CONSTRAINT `setoran_hafalan_ibfk_2` FOREIGN KEY (`ustadz_id`) REFERENCES `ustadz` (`id`);

--
-- Ketidakleluasaan untuk tabel `target_hafalan`
--
ALTER TABLE `target_hafalan`
  ADD CONSTRAINT `target_hafalan_ibfk_1` FOREIGN KEY (`kelas_id`) REFERENCES `kelas` (`id`),
  ADD CONSTRAINT `target_hafalan_ibfk_2` FOREIGN KEY (`santri_id`) REFERENCES `santri` (`id`);

--
-- Ketidakleluasaan untuk tabel `ustadz`
--
ALTER TABLE `ustadz`
  ADD CONSTRAINT `ustadz_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Ketidakleluasaan untuk tabel `wa_notifikasi_log`
--
ALTER TABLE `wa_notifikasi_log`
  ADD CONSTRAINT `wa_notifikasi_log_ibfk_1` FOREIGN KEY (`santri_id`) REFERENCES `santri` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
