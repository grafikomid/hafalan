<?php
// hafalan/admin/download_template.php
session_start();

// Cek session dan role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

// Create CSV template
$csv_data = "NIS;Nama Lengkap;Tanggal Lahir;Jenis Kelamin;Kelas;Asrama;Status;Wali Murid;Telepon Wali;Alamat;Tanggal Masuk\n";
$csv_data .= "1001;Ahmad Santoso;2010-05-15;L;7A;Asrama Putra A;aktif;Budi Santoso;081234567890;Jl. Merdeka No. 1;2025-01-01\n";
$csv_data .= "1002;Siti Aisyah;2011-08-20;P;6B;Asrama Putri A;aktif;Rahmat Hidayat;082345678901;Jl. Jendral Sudirman No. 45;2025-01-01\n";
$csv_data .= "1003;Muhammad Rizki;2010-11-30;L;8A;Asrama Putra B;aktif;Hendra Wijaya;083456789012;Jl. Gatot Subroto No. 12;2025-01-01\n";
$csv_data .= "1004;Fatimah Azzahra;2011-03-25;P;7B;Asrama Putri B;aktif;Suryadi;084567890123;Jl. Diponegoro No. 8;2025-01-01\n";
$csv_data .= "1005;Abdullah Rahman;2010-09-18;L;9A;Asrama Tahfidz;aktif;Ahmad Fauzi;085678901234;Jl. Ahmad Yani No. 45;2025-01-01";

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="template_santri.csv"');
echo $csv_data;
exit();