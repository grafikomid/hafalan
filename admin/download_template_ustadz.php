<?php
// hafalan/admin/download_template_ustadz.php
session_start();

// Cek session dan role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

// Buat data template
$template_data = [
    ['kode_ustadz', 'nama_lengkap', 'spesialisasi', 'telepon', 'status', 'email', 'username', 'password'],
    ['UST001', 'Ustadz Ahmad', 'Tahfidz', '08123456789', 'aktif', 'ahmad@madrasah.sch.id', 'ustadz.ahmad', 'password123'],
    ['UST002', 'Ustadz Siti', 'Tajwid', '08234567890', 'aktif', 'siti@madrasah.sch.id', 'ustadz.siti', 'password123'],
    ['UST003', 'Ustadz Budi', 'Qiraat', '08345678901', 'aktif', 'budi@madrasah.sch.id', 'ustadz.budi', 'password123']
];

// Headers untuk download file CSV dengan delimiter titik koma
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=template_ustadz.csv');

// Output file CSV dengan titik koma sebagai delimiter
$output = fopen('php://output', 'w');
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM untuk Excel

foreach ($template_data as $row) {
    // Gunakan titik koma sebagai delimiter
    fputcsv($output, $row, ';');
}

fclose($output);
exit();
?>