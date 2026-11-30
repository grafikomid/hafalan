<?php
// hafalan/admin/export_setoran_pdf.php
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

// Set header untuk download
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="laporan_setoran_' . date('Y-m-d') . '.pdf"');

// Gunakan library sederhana untuk PDF (dompdf jika ada)
// Atau redirect ke halaman HTML untuk print
echo '<!DOCTYPE html>';
echo '<html>';
echo '<head>';
echo '<meta charset="UTF-8">';
echo '<title>Laporan Setoran Hafalan</title>';
echo '<style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        h2 { text-align: center; }
        table { border-collapse: collapse; width: 100%; margin-top: 20px; }
        th, td { border: 1px solid #000; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; }
        .text-center { text-align: center; }
        .footer { margin-top: 30px; text-align: right; }
      </style>';
echo '</head>';
echo '<body>';
echo '<h2>LAPORAN SETORAN HAFALAN</h2>';
echo '<p align="center">Tanggal Cetak: ' . date('d/m/Y H:i:s') . '</p>';
echo '<table>';
echo '<thead>';
echo '<tr>';
echo '<th>No</th>';
echo '<th>Tanggal</th>';
echo '<th>Santri</th>';
echo '<th>Surat</th>';
echo '<th>Juz</th>';
echo '<th>Nilai</th>';
echo '<th>Ustadz</th>';
echo '</tr>';
echo '</thead>';
echo '<tbody>';

$no = 1;
foreach ($data as $row) {
    echo '<tr>';
    echo '<td align="center">' . $no++ . '</td>';
    echo '<td align="center">' . date('d/m/Y', strtotime($row['tanggal_setor'])) . '</td>';
    echo '<td>' . htmlspecialchars($row['nama_santri']) . '</td>';
    echo '<td>' . htmlspecialchars($row['surat']) . '</td>';
    echo '<td align="center">Juz ' . ($row['juz'] ?? '-') . '</td>';
    echo '<td align="center">' . ($row['nilai'] ? number_format($row['nilai'], 1) : '-') . '</td>';
    echo '<td>' . htmlspecialchars($row['nama_ustadz']) . '</td>';
    echo '</tr>';
}

echo '</tbody>';
echo '</table>';
echo '<div class="footer">';
echo '<p>Dicetak oleh: Administrator</p>';
echo '</div>';
echo '</body>';
echo '</html>';
echo '<script>window.print();</script>';
?>