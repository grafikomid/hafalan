<?php
// hafalan/admin/export_setoran_excel.php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

require_once '../config/database.php';

$database = new Database();
$db = $database->getConnection();

if (!$db) {
    die("Koneksi database gagal");
}

// Ambil data setoran
$query = "SELECT sh.*, 
         s.nama_lengkap as nama_santri,
         s.nis,
         s.kelas,
         u.nama_lengkap as nama_ustadz,
         u.kode_ustadz
  FROM setoran_hafalan sh
  LEFT JOIN santri s ON sh.santri_id = s.id
  LEFT JOIN ustadz u ON sh.ustadz_id = u.id
  ORDER BY sh.tanggal_setor DESC, sh.created_at DESC";
$stmt = $db->prepare($query);
$stmt->execute();
$data = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Set header untuk Excel
header('Content-Type: application/vnd.ms-excel');
header('Content-Disposition: attachment; filename="laporan_setoran_' . date('Y-m-d') . '.xls"');

// Buat tabel HTML untuk Excel
echo '<html>';
echo '<head>';
echo '<meta charset="UTF-8">';
echo '<title>Laporan Setoran Hafalan</title>';
echo '</head>';
echo '<body>';
echo '<h2 align="center">LAPORAN SETORAN HAFALAN</h2>';
echo '<p align="center">Tanggal Cetak: ' . date('d/m/Y H:i:s') . '</p>';
echo '<table border="1" cellpadding="5" cellspacing="0" style="border-collapse:collapse;">';
echo '<thead>';
echo '<tr bgcolor="#CCCCCC">';
echo '<th><b>No</b></th>';
echo '<th><b>Tanggal Setor</b></th>';
echo '<th><b>Nama Santri</b></th>';
echo '<th><b>NIS</b></th>';
echo '<th><b>Kelas</b></th>';
echo '<th><b>Surat</b></th>';
echo '<th><b>Juz</b></th>';
echo '<th><b>Ayat Awal</b></th>';
echo '<th><b>Ayat Akhir</b></th>';
echo '<th><b>Nilai</b></th>';
echo '<th><b>Ustadz</b></th>';
echo '<th><b>Catatan</b></th>';
echo '</tr>';
echo '</thead>';
echo '<tbody>';

$no = 1;
foreach ($data as $row) {
    echo '<tr>';
    echo '<td align="center">' . $no++ . '</td>';
    echo '<td align="center">' . date('d/m/Y', strtotime($row['tanggal_setor'])) . '</td>';
    echo '<td>' . htmlspecialchars($row['nama_santri']) . '</td>';
    echo '<td>' . htmlspecialchars($row['nis']) . '</td>';
    echo '<td>' . htmlspecialchars($row['kelas']) . '</td>';
    echo '<td>' . htmlspecialchars($row['surat']) . '</td>';
    echo '<td align="center">' . ($row['juz'] ?? '-') . '</td>';
    echo '<td align="center">' . ($row['ayat_awal'] ?? '-') . '</td>';
    echo '<td align="center">' . ($row['ayat_akhir'] ?? '-') . '</td>';
    echo '<td align="center">' . ($row['nilai'] ? number_format($row['nilai'], 1) : '-') . '</td>';
    echo '<td>' . htmlspecialchars($row['nama_ustadz']) . '</td>';
    echo '<td>' . htmlspecialchars($row['catatan'] ?? '-') . '</td>';
    echo '</tr>';
}

echo '</tbody>';
echo '</table>';
echo '<br><br>';
echo '<p align="right">Dicetak oleh: Administrator</p>';
echo '</body>';
echo '</html>';
?>