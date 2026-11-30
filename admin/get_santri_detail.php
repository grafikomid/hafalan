<?php
// hafalan/admin/get_santri_detail.php
session_start();
header('Content-Type: application/json');

// Cek login
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) {
    echo json_encode(['success' => false, 'message' => 'ID tidak valid']);
    exit();
}

// Koneksi database manual
$host = 'localhost';
$dbname = 'hafalan_quran';
$username = 'root';
$password = '';

$db = new mysqli($host, $username, $password, $dbname);

if ($db->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Koneksi DB gagal: ' . $db->connect_error]);
    exit();
}

$db->set_charset("utf8");

// 1. Ambil data santri
$result = $db->query("SELECT * FROM santri WHERE id = $id");
$santri = $result->fetch_assoc();

if (!$santri) {
    echo json_encode(['success' => false, 'message' => 'Santri tidak ditemukan']);
    exit();
}

// 2. Ambil riwayat setoran
$setoran = [];
$result2 = $db->query("SELECT sh.*, u.nama_lengkap as nama_ustadz 
                       FROM setoran_hafalan sh 
                       LEFT JOIN ustadz u ON sh.ustadz_id = u.id 
                       WHERE sh.santri_id = $id 
                       ORDER BY sh.tanggal_setor DESC 
                       LIMIT 10");

while ($row = $result2->fetch_assoc()) {
    $setoran[] = $row;
}

// 3. Statistik
$result3 = $db->query("SELECT 
                       COUNT(*) as total_setoran,
                       COALESCE(ROUND(AVG(nilai), 2), 0) as rata_nilai,
                       COALESCE(SUM(juz), 0) as total_juz,
                       COUNT(DISTINCT surat) as total_surat
                       FROM setoran_hafalan WHERE santri_id = $id");
$stats = $result3->fetch_assoc();

// 4. Surat terbanyak
$result4 = $db->query("SELECT surat, COUNT(*) as total 
                       FROM setoran_hafalan 
                       WHERE santri_id = $id AND surat IS NOT NULL 
                       GROUP BY surat ORDER BY total DESC LIMIT 1");
$surat_terbanyak = $result4->fetch_assoc();

// 5. Bulan teraktif
$result5 = $db->query("SELECT DATE_FORMAT(tanggal_setor, '%M %Y') as bulan, COUNT(*) as total 
                       FROM setoran_hafalan WHERE santri_id = $id
                       GROUP BY DATE_FORMAT(tanggal_setor, '%Y-%m') 
                       ORDER BY total DESC LIMIT 1");
$bulan_teraktif = $result5->fetch_assoc();

// 6. Chart data (6 bulan terakhir)
$result6 = $db->query("SELECT DATE_FORMAT(tanggal_setor, '%b %Y') as bulan, COUNT(*) as total
                       FROM setoran_hafalan WHERE santri_id = $id
                       GROUP BY DATE_FORMAT(tanggal_setor, '%Y-%m')
                       ORDER BY MIN(tanggal_setor) DESC LIMIT 6");
$chart_data = [];
while ($row = $result6->fetch_assoc()) {
    $chart_data[] = $row;
}

// 7. Target terbaru
$result7 = $db->query("SELECT * FROM target_hafalan WHERE santri_id = $id ORDER BY tanggal_target DESC LIMIT 1");
$target = $result7->fetch_assoc();

// Kirim response JSON
echo json_encode([
    'success' => true,
    'santri' => $santri,
    'setoran' => $setoran,
    'statistik' => [
        'total_setoran' => intval($stats['total_setoran'] ?? 0),
        'rata_nilai' => number_format($stats['rata_nilai'] ?? 0, 2),
        'total_juz' => intval($stats['total_juz'] ?? 0),
        'total_surat' => intval($stats['total_surat'] ?? 0),
        'surat_terbanyak' => $surat_terbanyak['surat'] ?? '-',
        'bulan_teraktif' => $bulan_teraktif['bulan'] ?? '-'
    ],
    'chart_data' => [
        'labels' => array_reverse(array_column($chart_data, 'bulan')),
        'totals' => array_reverse(array_column($chart_data, 'total'))
    ],
    'target' => $target ?: null
]);

$db->close();
?>