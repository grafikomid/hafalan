<?php
// hafalan/admin/laporan.php
session_start();

// Cek session dan role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

// ==================== HANDLE EXPORT EXCEL ====================
if (isset($_GET['export_excel'])) {
    require_once '../config/database.php';
    $database = new Database();
    $db = $database->getConnection();
    
    $bulan = isset($_GET['bulan']) ? intval($_GET['bulan']) : intval(date('m'));
    $tahun = isset($_GET['tahun']) ? intval($_GET['tahun']) : intval(date('Y'));
    
    $pengaturan = [];
    $query_pengaturan = "SELECT * FROM pengaturan LIMIT 1";
    $stmt_pengaturan = $db->prepare($query_pengaturan);
    $stmt_pengaturan->execute();
    $pengaturan = $stmt_pengaturan->fetch(PDO::FETCH_ASSOC);
    
    $nama_bulan = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
    ];
    
    $query_stats = "SELECT COUNT(*) as total FROM santri WHERE status = 'aktif'";
    $stmt_stats = $db->prepare($query_stats);
    $stmt_stats->execute();
    $total_santri = $stmt_stats->fetch(PDO::FETCH_ASSOC)['total'];
    
    $query_stats = "SELECT COUNT(*) as total FROM ustadz WHERE status = 'aktif'";
    $stmt_stats = $db->prepare($query_stats);
    $stmt_stats->execute();
    $total_ustadz = $stmt_stats->fetch(PDO::FETCH_ASSOC)['total'];
    
    $query_stats = "SELECT COUNT(*) as total, AVG(nilai) as rata_nilai 
                    FROM setoran_hafalan 
                    WHERE MONTH(tanggal_setor) = :bulan AND YEAR(tanggal_setor) = :tahun";
    $stmt_stats = $db->prepare($query_stats);
    $stmt_stats->execute([':bulan' => $bulan, ':tahun' => $tahun]);
    $data_stats = $stmt_stats->fetch(PDO::FETCH_ASSOC);
    $total_setoran = $data_stats['total'] ?: 0;
    $rata_nilai = $data_stats['rata_nilai'] ? number_format($data_stats['rata_nilai'], 2) : '0';
    
    $query_stats = "SELECT COUNT(*) as total FROM target_hafalan 
                    WHERE status = 'selesai' 
                    AND MONTH(tanggal_target) = :bulan AND YEAR(tanggal_target) = :tahun";
    $stmt_stats = $db->prepare($query_stats);
    $stmt_stats->execute([':bulan' => $bulan, ':tahun' => $tahun]);
    $target_selesai = $stmt_stats->fetch(PDO::FETCH_ASSOC)['total'];
    
    $query = "SELECT sh.*, s.nama_lengkap as nama_santri, s.nis, s.kelas, u.nama_lengkap as nama_ustadz, u.kode_ustadz
              FROM setoran_hafalan sh
              LEFT JOIN santri s ON sh.santri_id = s.id
              LEFT JOIN ustadz u ON sh.ustadz_id = u.id
              WHERE MONTH(sh.tanggal_setor) = :bulan AND YEAR(sh.tanggal_setor) = :tahun
              ORDER BY sh.tanggal_setor DESC, sh.created_at DESC";
    $stmt = $db->prepare($query);
    $stmt->execute([':bulan' => $bulan, ':tahun' => $tahun]);
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="laporan_hafalan_' . $nama_bulan[$bulan] . '_' . $tahun . '.xls"');
    
    echo '<html><head><meta charset="UTF-8"><title>Laporan Hafalan</title></head><body>';
    echo '<table width="100%" style="margin-bottom:20px;">';
    echo '<tr><td width="100" align="center">';
    if (!empty($pengaturan['logo']) && file_exists('../' . $pengaturan['logo'])) {
        echo '<img src="../' . htmlspecialchars($pengaturan['logo']) . '" width="80">';
    }
    echo '</td><td align="center">';
    echo '<h2>' . htmlspecialchars($pengaturan['nama_madrasah'] ?? 'MADRASAH AL-QURAN') . '</h2>';
    echo '<p>' . htmlspecialchars($pengaturan['alamat'] ?? 'Jl. Pendidikan No. 123, Kota Madani') . '</p>';
    echo '<p>Telp: ' . htmlspecialchars($pengaturan['telepon'] ?? '-') . ' | Email: ' . htmlspecialchars($pengaturan['email'] ?? '-') . '</p>';
    echo '</td></tr></table><hr>';
    
    echo '<h3 align="center">LAPORAN HAFALAN QURAN</h3>';
    echo '<p align="center">Periode: ' . $nama_bulan[$bulan] . ' ' . $tahun . ' | Tanggal Cetak: ' . date('d/m/Y H:i:s') . '</p>';
    
    echo '<table border="1" cellpadding="6" cellspacing="0" style="border-collapse:collapse; width:100%; margin-bottom:20px;">';
    echo '<tr bgcolor="#4361ee" style="color:white;"><th colspan="2">RINGKASAN STATISTIK</th></tr>';
    echo '<tr><td width="50%">Total Santri Aktif</td><td align="center">' . $total_santri . '</td></tr>';
    echo '<tr><td>Total Ustadz Aktif</td><td align="center">' . $total_ustadz . '</td></tr>';
    echo '<tr><td>Total Setoran</td><td align="center">' . $total_setoran . ' setoran</td></tr>';
    echo '<tr><td>Rata-rata Nilai</td><td align="center">' . $rata_nilai . '</td></tr>';
    echo '<tr><td>Target Tercapai</td><td align="center">' . $target_selesai . ' target</td></tr>';
    echo '</table>';
    
    echo '<table border="1" cellpadding="6" cellspacing="0" style="border-collapse:collapse; width:100%;">';
    echo '<thead><tr bgcolor="#CCCCCC"><th>No</th><th>Tanggal</th><th>NIS</th><th>Nama Santri</th><th>Kelas</th><th>Surat</th><th>Juz</th><th>Ayat</th><th>Nilai</th><th>Ustadz</th><th>Catatan</th></tr></thead><tbody>';
    $no = 1;
    foreach ($data as $row) {
        $ayat = ($row['ayat_awal'] && $row['ayat_akhir']) ? $row['ayat_awal'] . '-' . $row['ayat_akhir'] : ($row['ayat_awal'] ?? '-');
        $nilai = $row['nilai'] ? number_format($row['nilai'], 1) : '-';
        echo '<tr><td align="center">' . $no++ . '</td>';
        echo '<td align="center">' . date('d/m/Y', strtotime($row['tanggal_setor'])) . '<br><small>' . date('H:i', strtotime($row['created_at'])) . '</small></td>';
        echo '<td>' . htmlspecialchars($row['nis'] ?? '-') . '</td>';
        echo '<td>' . htmlspecialchars($row['nama_santri'] ?? '-') . '</td>';
        echo '<td>' . htmlspecialchars($row['kelas'] ?? '-') . '</td>';
        echo '<td>' . htmlspecialchars($row['surat'] ?? '-') . '</td>';
        echo '<td align="center">' . ($row['juz'] ?? '-') . '</td>';
        echo '<td align="center">' . $ayat . '</td>';
        echo '<td align="center">' . $nilai . '</td>';
        echo '<td>' . htmlspecialchars($row['nama_ustadz'] ?? '-') . '</td>';
        echo '<td>' . htmlspecialchars($row['catatan'] ?? '-') . '</td></tr>';
    }
    if (empty($data)) echo '<tr><td colspan="11" align="center">Tidak ada data setoran untuk periode ini</td></tr>';
    echo '</tbody></table>';
    
    echo '<br><br><table width="100%"><tr><td width="60%"></td><td align="center">Kepala Madrasah,<br><br><br><br><u>' . htmlspecialchars($pengaturan['kepala_madrasah'] ?? '_________________________') . '</u><br>NIP. ' . htmlspecialchars($pengaturan['nip_kepala'] ?? '_________________________') . '</td></tr></table>';
    echo '</body></html>';
    exit();
}

// ==================== HANDLE EXPORT PDF ====================
if (isset($_GET['export_pdf'])) {
    require_once '../config/database.php';
    $database = new Database();
    $db = $database->getConnection();
    
    $bulan = isset($_GET['bulan']) ? intval($_GET['bulan']) : intval(date('m'));
    $tahun = isset($_GET['tahun']) ? intval($_GET['tahun']) : intval(date('Y'));
    
    $pengaturan = [];
    $query_pengaturan = "SELECT * FROM pengaturan LIMIT 1";
    $stmt_pengaturan = $db->prepare($query_pengaturan);
    $stmt_pengaturan->execute();
    $pengaturan = $stmt_pengaturan->fetch(PDO::FETCH_ASSOC);
    
    $nama_bulan = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
    ];
    
    $query_stats = "SELECT COUNT(*) as total FROM santri WHERE status = 'aktif'";
    $stmt_stats = $db->prepare($query_stats);
    $stmt_stats->execute();
    $total_santri = $stmt_stats->fetch(PDO::FETCH_ASSOC)['total'];
    
    $query_stats = "SELECT COUNT(*) as total FROM ustadz WHERE status = 'aktif'";
    $stmt_stats = $db->prepare($query_stats);
    $stmt_stats->execute();
    $total_ustadz = $stmt_stats->fetch(PDO::FETCH_ASSOC)['total'];
    
    $query_stats = "SELECT COUNT(*) as total, AVG(nilai) as rata_nilai 
                    FROM setoran_hafalan 
                    WHERE MONTH(tanggal_setor) = :bulan AND YEAR(tanggal_setor) = :tahun";
    $stmt_stats = $db->prepare($query_stats);
    $stmt_stats->execute([':bulan' => $bulan, ':tahun' => $tahun]);
    $data_stats = $stmt_stats->fetch(PDO::FETCH_ASSOC);
    $total_setoran = $data_stats['total'] ?: 0;
    $rata_nilai = $data_stats['rata_nilai'] ? number_format($data_stats['rata_nilai'], 2) : '0';
    
    $query_stats = "SELECT COUNT(*) as total FROM target_hafalan 
                    WHERE status = 'selesai' 
                    AND MONTH(tanggal_target) = :bulan AND YEAR(tanggal_target) = :tahun";
    $stmt_stats = $db->prepare($query_stats);
    $stmt_stats->execute([':bulan' => $bulan, ':tahun' => $tahun]);
    $target_selesai = $stmt_stats->fetch(PDO::FETCH_ASSOC)['total'];
    
    $query = "SELECT sh.*, s.nama_lengkap as nama_santri, s.nis, s.kelas, u.nama_lengkap as nama_ustadz, u.kode_ustadz
              FROM setoran_hafalan sh
              LEFT JOIN santri s ON sh.santri_id = s.id
              LEFT JOIN ustadz u ON sh.ustadz_id = u.id
              WHERE MONTH(sh.tanggal_setor) = :bulan AND YEAR(sh.tanggal_setor) = :tahun
              ORDER BY sh.tanggal_setor DESC, sh.created_at DESC";
    $stmt = $db->prepare($query);
    $stmt->execute([':bulan' => $bulan, ':tahun' => $tahun]);
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    header('Content-Type: text/html');
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8">';
    echo '<title>Laporan Hafalan - ' . $nama_bulan[$bulan] . ' ' . $tahun . '</title>';
    echo '<style>
            * { margin: 0; padding: 0; box-sizing: border-box; }
            body { font-family: "Times New Roman", Arial, serif; margin: 15px; font-size: 11pt; }
            .kop-surat { text-align: center; border-bottom: 2px solid #000; padding-bottom: 10px; margin-bottom: 15px; }
            .kop-surat h1 { font-size: 18pt; margin: 5px 0; }
            .kop-surat p { font-size: 10pt; margin: 3px 0; }
            .judul { text-align: center; margin: 15px 0; }
            .judul h2 { font-size: 14pt; text-decoration: underline; margin: 5px 0; }
            table { width: 100%; border-collapse: collapse; margin: 10px 0; font-size: 10pt; }
            th, td { border: 1px solid #000; padding: 6px 4px; vertical-align: top; }
            th { background-color: #4361ee; color: white; font-weight: bold; text-align: center; }
            .text-center { text-align: center; }
            .no-print { display: none; }
            @media print { .no-print { display: none; } body { margin: 0; } th { background-color: #4361ee !important; color: white !important; } }
          </style>';
    echo '</head><body>';
    
    echo '<div class="no-print" style="text-align:center; margin-bottom:15px; padding:10px; background:#f0f0f0;">';
    echo '<button onclick="window.print()" style="padding:8px 16px; font-size:12px; cursor:pointer; margin-right:10px;"><i class="fas fa-print"></i> 🖨️ CETAK / SIMPAN PDF</button>';
    echo '<button onclick="window.close()" style="padding:8px 16px; font-size:12px; cursor:pointer;">❌ TUTUP</button>';
    echo '</div>';
    
    echo '<div class="kop-surat">';
    if (!empty($pengaturan['logo']) && file_exists('../' . $pengaturan['logo'])) {
        echo '<img src="../' . htmlspecialchars($pengaturan['logo']) . '" height="60"><br>';
    }
    echo '<h1>' . htmlspecialchars($pengaturan['nama_madrasah'] ?? 'MADRASAH AL-QURAN') . '</h1>';
    echo '<p>' . htmlspecialchars($pengaturan['alamat'] ?? 'Jl. Pendidikan No. 123, Kota Madani') . '</p>';
    echo '<p>Telp: ' . htmlspecialchars($pengaturan['telepon'] ?? '-') . ' | Email: ' . htmlspecialchars($pengaturan['email'] ?? '-') . '</p>';
    echo '</div>';
    
    echo '<div class="judul"><h2>LAPORAN HAFALAN QURAN</h2>';
    echo '<p>Periode: ' . $nama_bulan[$bulan] . ' ' . $tahun . '</p>';
    echo '<p>Tanggal Cetak: ' . date('d/m/Y H:i:s') . '</p></div>';
    
    echo '<h3>A. RINGKASAN STATISTIK</h3>';
    echo '<table border="1" cellpadding="6" style="margin-bottom:20px;">';
    echo '<tr><th width="50%">Keterangan</th><th>Jumlah</th></tr>';
    echo '<tr><td>Total Santri Aktif</td><td class="text-center">' . $total_santri . '</td></tr>';
    echo '<tr><td>Total Ustadz Aktif</td><td class="text-center">' . $total_ustadz . '</td></tr>';
    echo '<tr><td>Total Setoran</td><td class="text-center">' . $total_setoran . ' setoran</td></tr>';
    echo '<tr><td>Rata-rata Nilai</td><td class="text-center">' . $rata_nilai . '</td></tr>';
    echo '<tr><td>Target Tercapai</td><td class="text-center">' . $target_selesai . ' target</td></tr>';
    echo '</table>';
    
    echo '<h3>B. DETAIL SETORAN HAFALAN</h3>';
    echo '<table border="1" cellpadding="5">';
    echo '<thead><tr><th width="5%">No</th><th width="12%">Tanggal</th><th width="10%">NIS</th><th width="18%">Nama Santri</th><th width="10%">Kelas</th><th width="18%">Surat</th><th width="8%">Juz</th><th width="10%">Ayat</th><th width="8%">Nilai</th><th width="15%">Ustadz</th></tr></thead><tbody>';
    $no = 1;
    foreach ($data as $row) {
        $ayat = ($row['ayat_awal'] && $row['ayat_akhir']) ? $row['ayat_awal'] . '-' . $row['ayat_akhir'] : ($row['ayat_awal'] ?? '-');
        $nilai = $row['nilai'] ? number_format($row['nilai'], 1) : '-';
        $nilaiStyle = '';
        if ($row['nilai'] >= 85) $nilaiStyle = 'color:green; font-weight:bold;';
        elseif ($row['nilai'] >= 70) $nilaiStyle = 'color:orange;';
        elseif ($row['nilai'] > 0) $nilaiStyle = 'color:red;';
        
        echo '<tr>';
        echo '<td class="text-center">' . $no++ . '</td>';
        echo '<td class="text-center">' . date('d/m/Y', strtotime($row['tanggal_setor'])) . '<br><small>' . date('H:i', strtotime($row['created_at'])) . '</small></td>';
        echo '<td>' . htmlspecialchars($row['nis'] ?? '-') . '</td>';
        echo '<td><strong>' . htmlspecialchars($row['nama_santri'] ?? '-') . '</strong></td>';
        echo '<td>' . htmlspecialchars($row['kelas'] ?? '-') . '</td>';
        echo '<td>' . htmlspecialchars($row['surat'] ?? '-') . '</td>';
        echo '<td class="text-center">Juz ' . ($row['juz'] ?? '-') . '</td>';
        echo '<td class="text-center">' . $ayat . '</td>';
        echo '<td class="text-center" style="' . $nilaiStyle . '">' . $nilai . '</td>';
        echo '<td>' . htmlspecialchars($row['nama_ustadz'] ?? '-') . '<br><small>' . htmlspecialchars($row['kode_ustadz'] ?? '') . '</small></td>';
        echo '</tr>';
    }
    if (empty($data)) echo '<tr><td colspan="10" style="text-align:center; padding:30px;">Tidak ada data setoran untuk periode ini</td></tr>';
    echo '</tbody></table>';
    
    echo '<div style="margin-top:30px; position:relative;"><div style="position:absolute; right:0; text-align:center; width:250px;">';
    echo '<p>Kepala Madrasah,</p><br><br><br>';
    echo '<p><u>' . htmlspecialchars($pengaturan['kepala_madrasah'] ?? '_________________________') . '</u></p>';
    echo '<p>NIP. ' . htmlspecialchars($pengaturan['nip_kepala'] ?? '_________________________') . '</p>';
    echo '</div></div>';
    echo '<div style="clear:both;"></div>';
    echo '<script>setTimeout(function(){ window.print(); }, 500);</script>';
    echo '</body></html>';
    exit();
}

// Include konfigurasi database
require_once '../config/database.php';

// Waktu salam
$hour = date('H');
if ($hour < 11) $greeting = 'Selamat Pagi';
elseif ($hour < 15) $greeting = 'Selamat Siang';
elseif ($hour < 19) $greeting = 'Selamat Sore';
else $greeting = 'Selamat Malam';

// Ambil nama admin dari session
if (!isset($_SESSION['nama_lengkap']) || empty($_SESSION['nama_lengkap'])) {
    try {
        $database = new Database();
        $db = $database->getConnection();
        $query = "SELECT nama_lengkap FROM users WHERE id = :user_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $_SESSION['nama_lengkap'] = $result ? $result['nama_lengkap'] : 'Administrator';
    } catch (Exception $e) {
        $_SESSION['nama_lengkap'] = 'Administrator';
    }
}
$nama_admin = htmlspecialchars($_SESSION['nama_lengkap']);

// Format tanggal Indonesia
$hari_indonesia = ['Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'];
$bulan_indonesia = ['January' => 'Januari', 'February' => 'Februari', 'March' => 'Maret', 'April' => 'April', 'May' => 'Mei', 'June' => 'Juni', 'July' => 'Juli', 'August' => 'Agustus', 'September' => 'September', 'October' => 'Oktober', 'November' => 'November', 'December' => 'Desember'];
$tanggal_lengkap = $hari_indonesia[date('l')] . ', ' . date('d') . ' ' . $bulan_indonesia[date('F')] . ' ' . date('Y');

// Inisialisasi database
$database = new Database();
$db = $database->getConnection();

if (!$db) {
    die("Koneksi database gagal");
}

// Ambil data pengaturan
$pengaturan = [];
try {
    $query_pengaturan = "SELECT * FROM pengaturan LIMIT 1";
    $stmt_pengaturan = $db->prepare($query_pengaturan);
    $stmt_pengaturan->execute();
    $pengaturan = $stmt_pengaturan->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $pengaturan = [
        'nama_madrasah' => 'Madrasah Al-Quran',
        'alamat' => 'Jl. Pendidikan No. 123, Kota Madani',
        'telepon' => '(021) 1234-5678',
        'email' => 'info@madrasahquran.id',
        'tahun_ajaran' => date('Y') . '/' . (date('Y') + 1)
    ];
}

// Default periode
$bulan_sekarang = intval(date('m'));
$tahun_sekarang = intval(date('Y'));
$bulan_terpilih = isset($_GET['bulan']) ? intval($_GET['bulan']) : $bulan_sekarang;
$tahun_terpilih = isset($_GET['tahun']) ? intval($_GET['tahun']) : $tahun_sekarang;

$nama_bulan = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];

// Ambil statistik
$stats = [];
try {
    $query = "SELECT COUNT(*) as total FROM santri WHERE status = 'aktif'";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $stats['total_santri'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    $query = "SELECT COUNT(*) as total FROM ustadz WHERE status = 'aktif'";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $stats['total_ustadz'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    $query = "SELECT COUNT(*) as total, AVG(nilai) as rata_nilai 
              FROM setoran_hafalan 
              WHERE MONTH(tanggal_setor) = :bulan AND YEAR(tanggal_setor) = :tahun";
    $stmt = $db->prepare($query);
    $stmt->execute([':bulan' => $bulan_terpilih, ':tahun' => $tahun_terpilih]);
    $data = $stmt->fetch(PDO::FETCH_ASSOC);
    $stats['total_setoran'] = $data['total'] ?: 0;
    $stats['rata_nilai'] = $data['rata_nilai'] ? number_format($data['rata_nilai'], 2) : '0.00';

    $query = "SELECT COUNT(*) as total FROM target_hafalan 
              WHERE status = 'selesai' 
              AND MONTH(tanggal_target) = :bulan AND YEAR(tanggal_target) = :tahun";
    $stmt = $db->prepare($query);
    $stmt->execute([':bulan' => $bulan_terpilih, ':tahun' => $tahun_terpilih]);
    $stats['target_selesai'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    $query = "SELECT s.nama_lengkap, s.nis, COUNT(sh.id) as total_setoran
              FROM setoran_hafalan sh
              JOIN santri s ON sh.santri_id = s.id
              WHERE MONTH(sh.tanggal_setor) = :bulan AND YEAR(sh.tanggal_setor) = :tahun
              GROUP BY s.id
              ORDER BY total_setoran DESC
              LIMIT 5";
    $stmt = $db->prepare($query);
    $stmt->execute([':bulan' => $bulan_terpilih, ':tahun' => $tahun_terpilih]);
    $stats['top_santri'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $query = "SELECT DAY(tanggal_setor) as hari, COUNT(*) as jumlah
              FROM setoran_hafalan
              WHERE MONTH(tanggal_setor) = :bulan AND YEAR(tanggal_setor) = :tahun
              GROUP BY DAY(tanggal_setor) ORDER BY hari";
    $stmt = $db->prepare($query);
    $stmt->execute([':bulan' => $bulan_terpilih, ':tahun' => $tahun_terpilih]);
    $chart_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $stats['chart_labels'] = [];
    $stats['chart_data'] = [];
    $days_in_month = cal_days_in_month(CAL_GREGORIAN, $bulan_terpilih, $tahun_terpilih);
    for ($i = 1; $i <= $days_in_month; $i++) {
        $found = false;
        foreach ($chart_data as $chart) {
            if ($chart['hari'] == $i) {
                $stats['chart_data'][] = $chart['jumlah'];
                $found = true;
                break;
            }
        }
        if (!$found) $stats['chart_data'][] = 0;
        $stats['chart_labels'][] = $i;
    }
    
    $query_detail = "SELECT sh.id, s.nama_lengkap, s.nis, s.kelas, sh.surat, sh.ayat_awal, sh.ayat_akhir, 
                            sh.juz, sh.nilai, sh.catatan, sh.tanggal_setor, u.nama_lengkap as ustadz_name, u.kode_ustadz,
                            sh.created_at
                     FROM setoran_hafalan sh
                     JOIN santri s ON sh.santri_id = s.id
                     LEFT JOIN ustadz u ON sh.ustadz_id = u.id
                     WHERE MONTH(sh.tanggal_setor) = :bulan AND YEAR(sh.tanggal_setor) = :tahun
                     ORDER BY sh.tanggal_setor DESC";
    $stmt_detail = $db->prepare($query_detail);
    $stmt_detail->execute([':bulan' => $bulan_terpilih, ':tahun' => $tahun_terpilih]);
    $stats['detail_setoran'] = $stmt_detail->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    $error = "Database error: " . $e->getMessage();
}

// Tahun options
$tahun_options = [];
for ($i = 0; $i < 5; $i++) {
    $tahun_options[] = $tahun_sekarang - $i;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes, viewport-fit=cover">
    <title>Laporan & Analisis - <?php echo $nama_admin; ?></title>
    
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        :root {
            --primary: #4361ee;
            --primary-dark: #3a56d4;
            --secondary: #7209b7;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #e63946;
            --info: #06b6d4;
            --dark: #1e293b;
            --gray: #64748b;
            --light-gray: #e2e8f0;
            --border-radius: 12px;
            --border-radius-sm: 8px;
            --shadow: 0 1px 3px rgba(0,0,0,0.08);
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: #f1f5f9;
            color: var(--dark);
            font-size: 14px;
            line-height: 1.5;
        }
        
        .dashboard-wrapper { display: flex; min-height: 100vh; }
        
        .sidebar {
            width: 260px;
            background: linear-gradient(180deg, #1e293b 0%, #0f172a 100%);
            color: white;
            position: fixed;
            height: 100vh;
            z-index: 1000;
            overflow-y: auto;
        }
        
        .sidebar-header { padding: 24px 20px; text-align: center; border-bottom: 1px solid rgba(255,255,255,0.1); }
        .sidebar-header .logo { font-size: 40px; margin-bottom: 10px; }
        .sidebar-header h5 { font-size: 16px; font-weight: 600; margin-bottom: 4px; }
        .sidebar-header small { font-size: 12px; opacity: 0.7; }
        
        .sidebar-nav { padding: 16px 12px; }
        .nav-item { margin-bottom: 4px; }
        .nav-link {
            display: flex;
            align-items: center;
            padding: 10px 12px;
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            border-radius: 8px;
            gap: 10px;
            font-size: 14px;
        }
        .nav-link:hover { background: rgba(255,255,255,0.1); color: white; }
        .nav-link.active { background: var(--primary); color: white; }
        .nav-icon { width: 20px; text-align: center; }
        
        .main-content { flex: 1; margin-left: 260px; padding: 20px; min-height: 100vh; }
        
        .dashboard-header {
            background: white;
            border-radius: var(--border-radius);
            padding: 20px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }
        .header-title h1 { font-size: 22px; font-weight: 700; margin-bottom: 4px; }
        .header-title p { font-size: 13px; color: var(--gray); }
        .header-actions { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
        
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            border-radius: 8px;
            font-weight: 500;
            font-size: 13px;
            cursor: pointer;
            border: none;
            text-decoration: none;
            transition: all 0.3s ease;
        }
        .btn-primary { background: var(--primary); color: white; }
        .btn-primary:hover { background: var(--primary-dark); }
        .btn-excel { background: #1f7b4d; color: white; }
        .btn-excel:hover { background: #145c38; }
        .btn-pdf { background: #d9534f; color: white; }
        .btn-pdf:hover { background: #c9302c; }
        .btn-outline { background: transparent; border: 1px solid var(--danger); color: var(--danger); }
        .btn-outline:hover { background: rgba(230,57,70,0.1); }
        
        .filter-bar {
            background: white;
            border-radius: var(--border-radius);
            padding: 16px 20px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }
        .filter-group { display: flex; gap: 10px; flex-wrap: wrap; }
        .filter-select {
            padding: 8px 12px;
            border: 1px solid var(--light-gray);
            border-radius: 8px;
            font-size: 13px;
            flex: 1;
            min-width: 100px;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 16px;
            margin-bottom: 20px;
        }
        .stat-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 16px;
            text-align: center;
            box-shadow: var(--shadow);
        }
        .stat-number { font-size: 28px; font-weight: 700; color: var(--primary); }
        .stat-label { font-size: 12px; color: var(--gray); margin-top: 4px; }
        .stat-icon { font-size: 24px; color: var(--primary); margin-bottom: 8px; }
        
        .report-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            overflow: hidden;
        }
        .card-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            padding: 16px 20px;
        }
        .card-title { font-size: 16px; font-weight: 600; display: flex; align-items: center; gap: 8px; }
        .card-body { padding: 20px; }
        
        .chart-container { height: 280px; position: relative; }
        
        .table-wrapper { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { border: 1px solid #ddd; padding: 10px 12px; text-align: left; vertical-align: middle; }
        th { background: #f8fafc; font-weight: 600; }
        tr:hover { background: #f8fafc; }
        
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        .badge-success { background: rgba(16,185,129,0.1); color: var(--success); border: 1px solid var(--success); }
        .badge-primary { background: rgba(67,97,238,0.1); color: var(--primary); border: 1px solid var(--primary); }
        .badge-info { background: rgba(6,182,212,0.1); color: var(--info); border: 1px solid var(--info); }
        .badge-warning { background: rgba(245,158,11,0.1); color: var(--warning); border: 1px solid var(--warning); }
        .badge-danger { background: rgba(230,57,70,0.1); color: var(--danger); border: 1px solid var(--danger); }
        
        .tips-box {
            background: rgba(6,182,212,0.1);
            border-left: 4px solid var(--info);
            padding: 16px;
            border-radius: 8px;
            margin-top: 16px;
        }
        
        .download-group {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        .detail-section { margin-top: 20px; }
        .text-center { text-align: center; }
        
        .mobile-menu-toggle {
            position: fixed; top: 16px; left: 16px; z-index: 1100;
            width: 40px; height: 40px; border-radius: 8px;
            background: var(--primary); color: white; border: none;
            cursor: pointer; display: none; font-size: 18px;
        }
        
        @media (max-width: 992px) {
            .mobile-menu-toggle { display: flex; align-items: center; justify-content: center; }
            .sidebar { transform: translateX(-100%); transition: transform 0.3s ease; }
            .sidebar.active { transform: translateX(0); }
            .main-content { margin-left: 0; padding: 70px 16px 16px; }
            .stats-grid { grid-template-columns: repeat(3, 1fr); }
            .report-grid { grid-template-columns: 1fr; }
            .filter-bar { flex-direction: column; align-items: flex-start; }
            .filter-group { width: 100%; }
            .filter-select { width: 100%; }
            .download-group { width: 100%; justify-content: flex-start; }
        }
        
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .dashboard-header { flex-direction: column; align-items: flex-start; }
            .header-actions { width: 100%; justify-content: flex-start; }
            .header-actions .btn { flex: 1; justify-content: center; }
            .download-group { flex-direction: column; }
            .download-group .btn { width: 100%; justify-content: center; }
            th:nth-child(4), td:nth-child(4),
            th:nth-child(7), td:nth-child(7),
            th:nth-child(8), td:nth-child(8) { display: none; }
        }
        
        @media (max-width: 576px) {
            .stats-grid { grid-template-columns: 1fr; }
            .chart-container { height: 220px; }
        }
    </style>
</head>
<body>
    <button class="mobile-menu-toggle" onclick="toggleSidebar()">
        <i class="fas fa-bars"></i>
    </button>

    <div class="dashboard-wrapper">
        <!-- Sidebar -->
        <aside class="sidebar" id="mainSidebar">
            <div class="sidebar-header">
                <div class="logo"><i class="fas fa-book-quran"></i></div>
                <h5>Sistem Hafalan Quran</h5>
                <small>Administrator</small>
            </div>
            <nav class="sidebar-nav">
                <div class="nav-item"><a href="dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt nav-icon"></i> Dashboard</a></div>
                <div class="nav-item"><a href="santri.php" class="nav-link"><i class="fas fa-users nav-icon"></i> Data Santri</a></div>
                <div class="nav-item"><a href="ustadz.php" class="nav-link"><i class="fas fa-user-tie nav-icon"></i> Data Ustadz</a></div>
                <div class="nav-item"><a href="setoran.php" class="nav-link"><i class="fas fa-book-quran nav-icon"></i> Setoran Hafalan</a></div>
                <div class="nav-item"><a href="target.php" class="nav-link"><i class="fas fa-bullseye nav-icon"></i> Target Hafalan</a></div>
                <div class="nav-item"><a href="laporan.php" class="nav-link active"><i class="fas fa-chart-bar nav-icon"></i> Laporan</a></div>
                <div class="nav-item"><a href="pengaturan.php" class="nav-link"><i class="fas fa-cog nav-icon"></i> Pengaturan</a></div>
            </nav>
        </aside>
        
        <!-- Main Content -->
        <main class="main-content">
            <div class="dashboard-header">
                <div class="header-title">
                    <h1><?php echo $greeting; ?>, <?php echo $nama_admin; ?></h1>
                    <p>Laporan & Analisis Hafalan • <?php echo $tanggal_lengkap; ?></p>
                </div>
                <div class="header-actions">
                    <a href="../auth/logout.php" class="btn btn-outline" onclick="return confirm('Yakin ingin keluar?')">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
            
            <!-- Filter Periode -->
            <div class="filter-bar">
                <div class="filter-group">
                    <select id="filterBulan" class="filter-select">
                        <?php foreach ($nama_bulan as $num => $nama): ?>
                            <option value="<?php echo $num; ?>" <?php echo $bulan_terpilih == $num ? 'selected' : ''; ?>><?php echo $nama; ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select id="filterTahun" class="filter-select">
                        <?php foreach ($tahun_options as $tahun): ?>
                            <option value="<?php echo $tahun; ?>" <?php echo $tahun_terpilih == $tahun ? 'selected' : ''; ?>><?php echo $tahun; ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button id="applyFilter" class="btn btn-primary"><i class="fas fa-filter"></i> Filter</button>
                </div>
                <div class="download-group">
                    <a href="?export_excel=1&bulan=<?php echo $bulan_terpilih; ?>&tahun=<?php echo $tahun_terpilih; ?>" class="btn btn-excel" target="_blank"><i class="fas fa-file-excel"></i> Export Excel</a>
                    <a href="?export_pdf=1&bulan=<?php echo $bulan_terpilih; ?>&tahun=<?php echo $tahun_terpilih; ?>" class="btn btn-pdf" target="_blank"><i class="fas fa-file-pdf"></i> Export PDF</a>
                </div>
            </div>
            
            <!-- Statistik -->
            <div class="stats-grid">
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-users"></i></div><div class="stat-number"><?php echo $stats['total_santri']; ?></div><div class="stat-label">Santri Aktif</div></div>
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-user-tie"></i></div><div class="stat-number"><?php echo $stats['total_ustadz']; ?></div><div class="stat-label">Ustadz Aktif</div></div>
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-book-quran"></i></div><div class="stat-number"><?php echo $stats['total_setoran']; ?></div><div class="stat-label">Total Setoran</div></div>
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-star"></i></div><div class="stat-number"><?php echo $stats['rata_nilai']; ?></div><div class="stat-label">Rata-rata Nilai</div></div>
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-bullseye"></i></div><div class="stat-number"><?php echo $stats['target_selesai']; ?></div><div class="stat-label">Target Tercapai</div></div>
            </div>
            
            <!-- Grafik & Top Santri -->
            <div class="report-grid">
                <div class="card">
                    <div class="card-header"><h3 class="card-title"><i class="fas fa-chart-line"></i> Grafik Setoran Harian</h3></div>
                    <div class="card-body">
                        <div class="chart-container"><canvas id="setoranChart"></canvas></div>
                        <div class="tips-box"><small><i class="fas fa-info-circle"></i> Periode: <?php echo $nama_bulan[$bulan_terpilih]; ?> <?php echo $tahun_terpilih; ?></small></div>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-header"><h3 class="card-title"><i class="fas fa-trophy"></i> Top 5 Santri Teraktif</h3></div>
                    <div class="card-body">
                        <div class="table-wrapper">
                            <table>
                                <thead><tr><th>#</th><th>Nama Santri</th><th>NIS</th><th>Setoran</th></tr></thead>
                                <tbody>
                                    <?php if (empty($stats['top_santri'])): ?>
                                        <tr><td colspan="4" class="text-center">Belum ada data</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($stats['top_santri'] as $index => $s): ?>
                                            <tr>
                                                <td><?php echo $index + 1; ?></td>
                                                <td><strong><?php echo htmlspecialchars($s['nama_lengkap']); ?></strong></td>
                                                <td><span class="badge badge-primary"><?php echo htmlspecialchars($s['nis']); ?></span></td>
                                                <td><span class="badge badge-success"><?php echo $s['total_setoran']; ?> kali</span></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Detail Setoran -->
            <div class="card detail-section">
                <div class="card-header"><h3 class="card-title"><i class="fas fa-list"></i> Detail Setoran Hafalan</h3></div>
                <div class="card-body">
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr><th>No</th><th>Tanggal</th><th>NIS</th><th>Nama Santri</th><th>Kelas</th><th>Surat</th><th>Juz</th><th>Ayat</th><th>Nilai</th><th>Ustadz</th></tr>
                            </thead>
                            <tbody>
                                <?php if (empty($stats['detail_setoran'])): ?>
                                    <tr><td colspan="10" class="text-center">Belum ada data setoran untuk periode ini</td></tr>
                                <?php else: ?>
                                    <?php foreach ($stats['detail_setoran'] as $index => $ds): ?>
                                        <?php
                                        $ayat_text = '';
                                        if ($ds['ayat_awal'] && $ds['ayat_akhir']) $ayat_text = $ds['ayat_awal'] . '-' . $ds['ayat_akhir'];
                                        elseif ($ds['ayat_awal']) $ayat_text = $ds['ayat_awal'];
                                        else $ayat_text = '-';
                                        
                                        $nilai = $ds['nilai'] ? number_format($ds['nilai'], 1) : '-';
                                        $nilaiClass = '';
                                        if ($ds['nilai'] >= 85) $nilaiClass = 'badge-success';
                                        elseif ($ds['nilai'] >= 70) $nilaiClass = 'badge-warning';
                                        elseif ($ds['nilai'] > 0) $nilaiClass = 'badge-danger';
                                        else $nilaiClass = 'badge-gray';
                                        ?>
                                        <tr>
                                            <td><?php echo $index + 1; ?></td>
                                            <td><?php echo date('d/m/Y', strtotime($ds['tanggal_setor'])); ?><br><small><?php echo date('H:i', strtotime($ds['created_at'])); ?></small></td>
                                            <td><?php echo htmlspecialchars($ds['nis'] ?? '-'); ?></td>
                                            <td><strong><?php echo htmlspecialchars($ds['nama_lengkap']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($ds['kelas'] ?? '-'); ?></td>
                                            <td><span class="badge badge-primary"><?php echo htmlspecialchars($ds['surat']); ?></span></td>
                                            <td><span class="badge badge-info">Juz <?php echo $ds['juz']; ?></span></td>
                                            <td><?php echo $ayat_text; ?></td>
                                            <td><span class="badge <?php echo $nilaiClass; ?>"><?php echo $nilai; ?></span></td>
                                            <td><?php echo htmlspecialchars($ds['ustadz_name'] ?? '-'); ?><br><small><?php echo htmlspecialchars($ds['kode_ustadz'] ?? ''); ?></small></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>
    </div>
    
    <script>
        new Chart(document.getElementById('setoranChart').getContext('2d'), {
            type: 'line',
            data: {
                labels: <?php echo json_encode($stats['chart_labels']); ?>,
                datasets: [{
                    label: 'Jumlah Setoran',
                    data: <?php echo json_encode($stats['chart_data']); ?>,
                    borderColor: '#4361ee',
                    backgroundColor: 'rgba(67, 97, 238, 0.1)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.3,
                    pointBackgroundColor: '#4361ee',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointRadius: 3
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'top' }, tooltip: { mode: 'index', intersect: false } },
                scales: { y: { beginAtZero: true, grid: { color: '#e2e8f0' }, title: { display: true, text: 'Jumlah Setoran' } }, x: { grid: { display: false }, title: { display: true, text: 'Tanggal' } } }
            }
        });
        
        function toggleSidebar() { document.getElementById('mainSidebar').classList.toggle('active'); }
        
        document.addEventListener('click', function(e) {
            const sidebar = document.getElementById('mainSidebar');
            const toggle = document.querySelector('.mobile-menu-toggle');
            if (window.innerWidth < 992 && sidebar && sidebar.classList.contains('active')) {
                if (!sidebar.contains(e.target) && !toggle.contains(e.target)) sidebar.classList.remove('active');
            }
        });
        
        document.getElementById('applyFilter').addEventListener('click', function() {
            window.location.href = 'laporan.php?bulan=' + document.getElementById('filterBulan').value + '&tahun=' + document.getElementById('filterTahun').value;
        });
    </script>
</body>
</html>