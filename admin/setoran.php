<?php
// hafalan/admin/setoran.php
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
    
    // Ambil data pengaturan
    $pengaturan = [];
    $query_pengaturan = "SELECT * FROM pengaturan LIMIT 1";
    $stmt_pengaturan = $db->prepare($query_pengaturan);
    $stmt_pengaturan->execute();
    $pengaturan = $stmt_pengaturan->fetch(PDO::FETCH_ASSOC);
    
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
    
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="laporan_setoran_' . date('Y-m-d') . '.xls"');
    
    echo '<html>';
    echo '<head><meta charset="UTF-8"><title>Laporan Setoran Hafalan</title></head>';
    echo '<body>';
    
    // Kop Surat Excel
    echo '<table width="100%" style="margin-bottom:20px;">';
    echo '<tr>';
    echo '<td width="100" align="center">';
    if (!empty($pengaturan['logo']) && file_exists('../' . $pengaturan['logo'])) {
        echo '<img src="../' . htmlspecialchars($pengaturan['logo']) . '" width="80">';
    }
    echo '</td>';
    echo '<td align="center">';
    echo '<h2>' . htmlspecialchars($pengaturan['nama_madrasah'] ?? 'MADRASAH AL-QURAN') . '</h2>';
    echo '<p>' . htmlspecialchars($pengaturan['alamat'] ?? 'Jl. Pendidikan No. 123, Kota Madani') . '</p>';
    echo '<p>Telp: ' . htmlspecialchars($pengaturan['telepon'] ?? '-') . ' | Email: ' . htmlspecialchars($pengaturan['email'] ?? '-') . '</p>';
    echo '</td>';
    echo '</tr>';
    echo '</table>';
    echo '<hr style="border:1px solid #000;">';
    
    echo '<h3 align="center" style="margin-top:20px;">LAPORAN SETORAN HAFALAN</h3>';
    echo '<p align="center">Periode: Semua Data | Tanggal Cetak: ' . date('d/m/Y H:i:s') . '</p>';
    
    echo '<table border="1" cellpadding="6" cellspacing="0" style="border-collapse:collapse; width:100%;">';
    echo '<thead>';
    echo '<tr bgcolor="#CCCCCC">';
    echo '<th><b>No</b></th>';
    echo '<th><b>Tanggal Setor</b></th>';
    echo '<th><b>Nama Santri</b></th>';
    echo '<th><b>NIS</b></th>';
    echo '<th><b>Kelas</b></th>';
    echo '<th><b>Surat</b></th>';
    echo '<th><b>Juz</b></th>';
    echo '<th><b>Ayat</b></th>';
    echo '<th><b>Nilai</b></th>';
    echo '<th><b>Ustadz</b></th>';
    echo '<th><b>Catatan</b></th>';
    echo '</tr>';
    echo '</thead>';
    echo '<tbody>';
    
    $no = 1;
    foreach ($data as $row) {
        $ayat = '';
        if ($row['ayat_awal'] && $row['ayat_akhir']) {
            $ayat = $row['ayat_awal'] . '-' . $row['ayat_akhir'];
        } elseif ($row['ayat_awal']) {
            $ayat = $row['ayat_awal'];
        } else {
            $ayat = '-';
        }
        
        echo '<tr>';
        echo '<td align="center">' . $no++ . '</td>';
        echo '<td align="center">' . date('d/m/Y', strtotime($row['tanggal_setor'])) . '</td>';
        echo '<td>' . htmlspecialchars($row['nama_santri'] ?? '-') . '</td>';
        echo '<td>' . htmlspecialchars($row['nis'] ?? '-') . '</td>';
        echo '<td>' . htmlspecialchars($row['kelas'] ?? '-') . '</td>';
        echo '<td>' . htmlspecialchars($row['surat'] ?? '-') . '</td>';
        echo '<td align="center">' . ($row['juz'] ?? '-') . '</td>';
        echo '<td align="center">' . $ayat . '</td>';
        echo '<td align="center">' . ($row['nilai'] ? number_format($row['nilai'], 1) : '-') . '</td>';
        echo '<td>' . htmlspecialchars($row['nama_ustadz'] ?? '-') . '</td>';
        echo '<td>' . htmlspecialchars($row['catatan'] ?? '-') . '</td>';
        echo '</tr>';
    }
    
    echo '</tbody>';
    echo '</table>';
    echo '<br><br>';
    echo '<table width="100%">';
    echo '<tr>';
    echo '<td width="60%"></td>';
    echo '<td align="center">';
    echo 'Kepala Madrasah,<br><br><br><br>';
    echo '<u>' . htmlspecialchars($pengaturan['kepala_madrasah'] ?? '_________________________') . '</u><br>';
    echo 'NIP. ' . htmlspecialchars($pengaturan['nip_kepala'] ?? '_________________________');
    echo '</td>';
    echo '</tr>';
    echo '</table>';
    echo '</body></html>';
    exit();
}

// ==================== HANDLE EXPORT PDF ====================
if (isset($_GET['export_pdf'])) {
    require_once '../config/database.php';
    $database = new Database();
    $db = $database->getConnection();
    
    // Ambil data pengaturan
    $pengaturan = [];
    $query_pengaturan = "SELECT * FROM pengaturan LIMIT 1";
    $stmt_pengaturan = $db->prepare($query_pengaturan);
    $stmt_pengaturan->execute();
    $pengaturan = $stmt_pengaturan->fetch(PDO::FETCH_ASSOC);
    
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
    
    header('Content-Type: text/html');
    echo '<!DOCTYPE html>';
    echo '<html>';
    echo '<head>';
    echo '<meta charset="UTF-8">';
    echo '<title>Laporan Setoran Hafalan</title>';
    echo '<style>
            * { margin: 0; padding: 0; box-sizing: border-box; }
            body { 
                font-family: "Times New Roman", Arial, serif; 
                margin: 15px; 
                font-size: 11pt;
            }
            .kop-surat {
                text-align: center;
                border-bottom: 2px solid #000;
                padding-bottom: 10px;
                margin-bottom: 15px;
            }
            .kop-surat h1 {
                font-size: 18pt;
                margin: 5px 0;
            }
            .kop-surat p {
                font-size: 10pt;
                margin: 3px 0;
            }
            .judul {
                text-align: center;
                margin: 15px 0;
            }
            .judul h2 {
                font-size: 14pt;
                text-decoration: underline;
                margin: 5px 0;
            }
            table {
                width: 100%;
                border-collapse: collapse;
                margin: 10px 0;
                font-size: 10pt;
            }
            th, td {
                border: 1px solid #000;
                padding: 6px 4px;
                vertical-align: top;
            }
            th {
                background-color: #d9e1f2;
                font-weight: bold;
                text-align: center;
            }
            .text-center { text-align: center; }
            .footer {
                margin-top: 30px;
                position: relative;
            }
            .ttd {
                position: absolute;
                right: 0;
                text-align: center;
                width: 250px;
                margin-top: 20px;
            }
            .no-print { display: none; }
            @media print {
                .no-print { display: none; }
                body { margin: 0; }
            }
          </style>';
    echo '</head>';
    echo '<body>';
    
    // Tombol cetak (tidak muncul saat print)
    echo '<div class="no-print" style="text-align:center; margin-bottom:15px; padding:10px; background:#f0f0f0;">';
    echo '<button onclick="window.print()" style="padding:8px 16px; font-size:12px; cursor:pointer;">🖨️ CETAK / SIMPAN PDF</button>';
    echo ' <button onclick="window.close()" style="padding:8px 16px; font-size:12px; cursor:pointer;">❌ TUTUP</button>';
    echo '</div>';
    
    // Kop Surat
    echo '<div class="kop-surat">';
    echo '<h1>' . htmlspecialchars($pengaturan['nama_madrasah'] ?? 'MADRASAH AL-QURAN') . '</h1>';
    echo '<p>' . htmlspecialchars($pengaturan['alamat'] ?? 'Jl. Pendidikan No. 123, Kota Madani') . '</p>';
    echo '<p>Telp: ' . htmlspecialchars($pengaturan['telepon'] ?? '-') . ' | Email: ' . htmlspecialchars($pengaturan['email'] ?? '-') . '</p>';
    echo '</div>';
    
    // Judul Laporan
    echo '<div class="judul">';
    echo '<h2>LAPORAN SETORAN HAFALAN</h2>';
    echo '<p>Periode: Semua Data</p>';
    echo '<p>Tanggal Cetak: ' . date('d/m/Y H:i:s') . '</p>';
    echo '</div>';
    
    // Tabel Data
    echo '<table>';
    echo '<thead>';
    echo '<tr>';
    echo '<th width="5%">No</th>';
    echo '<th width="12%">Tanggal</th>';
    echo '<th width="20%">Santri</th>';
    echo '<th width="18%">Surat</th>';
    echo '<th width="8%">Juz</th>';
    echo '<th width="10%">Ayat</th>';
    echo '<th width="10%">Nilai</th>';
    echo '<th width="17%">Ustadz</th>';
    echo '</tr>';
    echo '</thead>';
    echo '<tbody>';
    
    $no = 1;
    foreach ($data as $row) {
        $ayat = '';
        if ($row['ayat_awal'] && $row['ayat_akhir']) {
            $ayat = $row['ayat_awal'] . '-' . $row['ayat_akhir'];
        } elseif ($row['ayat_awal']) {
            $ayat = $row['ayat_awal'];
        } else {
            $ayat = '-';
        }
        
        $nilai = $row['nilai'] ? number_format($row['nilai'], 1) : '-';
        $nilaiStyle = '';
        if ($row['nilai'] >= 85) $nilaiStyle = 'color:green; font-weight:bold;';
        elseif ($row['nilai'] >= 70) $nilaiStyle = 'color:orange;';
        elseif ($row['nilai'] > 0) $nilaiStyle = 'color:red;';
        
        echo '<tr>';
        echo '<td class="text-center">' . $no++ . '</td>';
        echo '<td class="text-center">' . date('d/m/Y', strtotime($row['tanggal_setor'])) . '<br><small>' . date('H:i', strtotime($row['created_at'])) . '</small>' . '</td>';
        echo '<td><strong>' . htmlspecialchars($row['nama_santri'] ?? '-') . '</strong><br><small>NIS: ' . htmlspecialchars($row['nis'] ?? '-') . ' | ' . htmlspecialchars($row['kelas'] ?? '-') . '</small></td>';
        echo '<td>' . htmlspecialchars($row['surat'] ?? '-') . '</td>';
        echo '<td class="text-center">Juz ' . ($row['juz'] ?? '-') . '</td>';
        echo '<td class="text-center">' . $ayat . '</td>';
        echo '<td class="text-center" style="' . $nilaiStyle . '">' . $nilai . '</td>';
        echo '<td>' . htmlspecialchars($row['nama_ustadz'] ?? '-') . '<br><small>' . htmlspecialchars($row['kode_ustadz'] ?? '') . '</small></td>';
        echo '</tr>';
    }
    
    if (empty($data)) {
        echo '<tr>';
        echo '<td colspan="8" style="text-align:center; padding:30px;">Belum ada data setoran hafalan</td>';
        echo '</tr>';
    }
    
    echo '</tbody>';
    echo '</table>';
    
    // Tanda Tangan
    echo '<div class="footer">';
    echo '<div class="ttd">';
    echo '<p>Kepala Madrasah,</p>';
    echo '<br><br><br>';
    echo '<p><u>' . htmlspecialchars($pengaturan['kepala_madrasah'] ?? '_________________________') . '</u></p>';
    echo '<p>NIP. ' . htmlspecialchars($pengaturan['nip_kepala'] ?? '_________________________') . '</p>';
    echo '</div>';
    echo '</div>';
    
    echo '<div style="clear:both;"></div>';
    echo '<script>setTimeout(function(){ window.print(); }, 500);</script>';
    echo '</body></html>';
    exit();
}

// Generate CSRF token
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Include konfigurasi database
require_once '../config/database.php';

// Inisialisasi database
$database = new Database();
$db = $database->getConnection();

if (!$db) {
    die("Koneksi database gagal");
}

// Waktu salam
$hour = date('H');
if ($hour < 11) $greeting = 'Selamat Pagi';
elseif ($hour < 15) $greeting = 'Selamat Siang';
elseif ($hour < 19) $greeting = 'Selamat Sore';
else $greeting = 'Selamat Malam';

// Ambil data pengaturan untuk kop surat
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
        'logo' => ''
    ];
}

// Ambil nama admin dari session
if (!isset($_SESSION['nama_lengkap']) || empty($_SESSION['nama_lengkap'])) {
    try {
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

// Ambil data setoran hafalan
$setoran_list = [];
$total_setoran = 0;
$rata_nilai = 0;

try {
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
    $setoran_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $total_setoran = count($setoran_list);

    $total_nilai = 0;
    $count_nilai = 0;
    foreach ($setoran_list as $setoran) {
        if ($setoran['nilai']) {
            $total_nilai += $setoran['nilai'];
            $count_nilai++;
        }
    }
    $rata_nilai = $count_nilai > 0 ? number_format($total_nilai / $count_nilai, 2) : '0.00';

} catch (Exception $e) {
    $error = "Database error: " . $e->getMessage();
}

// Ambil data santri untuk dropdown
$santri_list = [];
try {
    $query_santri = "SELECT id, nis, nama_lengkap, kelas FROM santri WHERE status = 'aktif' ORDER BY nama_lengkap";
    $stmt_santri = $db->prepare($query_santri);
    $stmt_santri->execute();
    $santri_list = $stmt_santri->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $error_santri = "Error: " . $e->getMessage();
}

// Ambil data ustadz untuk dropdown
$ustadz_list = [];
try {
    $query_ustadz = "SELECT id, kode_ustadz, nama_lengkap FROM ustadz WHERE status = 'aktif' ORDER BY nama_lengkap";
    $stmt_ustadz = $db->prepare($query_ustadz);
    $stmt_ustadz->execute();
    $ustadz_list = $stmt_ustadz->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $error_ustadz = "Error: " . $e->getMessage();
}

// Daftar surat Al-Quran
$surat_list = [
    'Al-Fatihah', 'Al-Baqarah', 'Ali Imran', 'An-Nisa', 'Al-Maidah',
    'Al-Anam', 'Al-Araf', 'Al-Anfal', 'At-Taubah', 'Yunus',
    'Hud', 'Yusuf', 'Ar-Rad', 'Ibrahim', 'Al-Hijr',
    'An-Nahl', 'Al-Isra', 'Al-Kahf', 'Maryam', 'Taha',
    'Al-Anbiya', 'Al-Hajj', 'Al-Muminun', 'An-Nur', 'Al-Furqan',
    'Asy-Syura', 'An-Naml', 'Al-Qasas', 'Al-Ankabut', 'Ar-Rum',
    'Luqman', 'As-Sajdah', 'Al-Ahzab', 'Saba', 'Fatir',
    'Yasin', 'As-Saffat', 'Sad', 'Az-Zumar', 'Ghafir',
    'Fussilat', 'Asy-Syura', 'Az-Zukhruf', 'Ad-Dukhan', 'Al-Jasiyah',
    'Al-Ahqaf', 'Muhammad', 'Al-Fath', 'Al-Hujurat', 'Qaf',
    'Az-Zariyat', 'At-Tur', 'An-Najm', 'Al-Qamar', 'Ar-Rahman',
    'Al-Waqiah', 'Al-Hadid', 'Al-Mujadilah', 'Al-Hasyr', 'Al-Mumtahanah',
    'As-Saff', 'Al-Jumuah', 'Al-Munafiqun', 'At-Taghabun', 'At-Talaq',
    'At-Tahrim', 'Al-Mulk', 'Al-Qalam', 'Al-Haqqah', 'Al-Maarij',
    'Nuh', 'Al-Jinn', 'Al-Muzzammil', 'Al-Muddaththir', 'Al-Qiyamah',
    'Al-Insan', 'Al-Mursalat', 'An-Naba', 'An-Naziat', 'Abasa',
    'At-Takwir', 'Al-Infitar', 'Al-Mutaffifin', 'Al-Insyiqaq', 'Al-Buruj',
    'At-Tariq', 'Al-Ala', 'Al-Ghasyiyah', 'Al-Fajr', 'Al-Balad',
    'Asy-Syams', 'Al-Lail', 'Ad-Duha', 'Al-Insyirah', 'At-Tin',
    'Al-Alaq', 'Al-Qadr', 'Al-Bayyinah', 'Az-Zalzalah', 'Al-Adiyat',
    'Al-Qariah', 'At-Takathur', 'Al-Asr', 'Al-Humazah', 'Al-Fil',
    'Quraisy', 'Al-Maun', 'Al-Kautsar', 'Al-Kafirun', 'An-Nasr',
    'Al-Lahab', 'Al-Ikhlas', 'Al-Falaq', 'An-Nas'
];

$juz_list = range(1, 30);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
    <title>Setoran Hafalan - <?php echo $nama_admin; ?></title>
    
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    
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
        }
        .btn-primary { background: var(--primary); color: white; }
        .btn-primary:hover { background: var(--primary-dark); }
        .btn-success { background: var(--success); color: white; }
        .btn-success:hover { background: #0d9668; }
        .btn-outline { background: transparent; border: 1px solid var(--danger); color: var(--danger); }
        .btn-outline:hover { background: rgba(230,57,70,0.1); }
        .btn-excel { background: #1f7b4d; color: white; }
        .btn-excel:hover { background: #145c38; }
        .btn-pdf { background: #d9534f; color: white; }
        .btn-pdf:hover { background: #c9302c; }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 20px;
        }
        
        .stat-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 16px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: var(--shadow);
        }
        .stat-number { font-size: 28px; font-weight: 700; color: var(--dark); }
        .stat-label { font-size: 12px; color: var(--gray); margin-top: 4px; }
        .stat-icon { font-size: 32px; color: var(--primary); opacity: 0.7; }
        
        .filter-bar {
            background: white;
            border-radius: var(--border-radius);
            padding: 16px 20px;
            margin-bottom: 20px;
        }
        
        .search-box { position: relative; margin-bottom: 16px; }
        .search-box i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--gray); }
        .search-input { padding: 10px 12px 10px 35px; border: 1px solid var(--light-gray); border-radius: 8px; font-size: 13px; width: 100%; }
        
        .filter-group {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }
        .filter-select {
            padding: 8px 12px;
            border: 1px solid var(--light-gray);
            border-radius: 8px;
            font-size: 13px;
            flex: 1;
            min-width: 150px;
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
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        
        .card-title { font-size: 16px; font-weight: 600; display: flex; align-items: center; gap: 8px; }
        .badge-count { background: rgba(255,255,255,0.2); padding: 2px 8px; border-radius: 20px; font-size: 12px; }
        
        .table-wrapper { overflow-x: auto; }
        table { 
            width: 100%; 
            border-collapse: collapse; 
            font-size: 13px;
            border: 1px solid #dee2e6;
        }
        th { 
            text-align: left;
            padding: 14px 16px;
            background: #f8fafc;
            font-weight: 600;
            border: 1px solid #dee2e6;
        }
        td { 
            padding: 12px 16px;
            border: 1px solid #dee2e6;
            vertical-align: middle;
        }
        tr:hover { background: #f8fafc; }
        
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        .badge-success { background: rgba(16,185,129,0.1); color: var(--success); }
        .badge-danger { background: rgba(230,57,70,0.1); color: var(--danger); }
        .badge-warning { background: rgba(245,158,11,0.1); color: var(--warning); }
        .badge-info { background: rgba(6,182,212,0.1); color: var(--info); }
        .badge-primary { background: rgba(67,97,238,0.1); color: var(--primary); }
        .badge-gray { background: rgba(100,116,139,0.1); color: var(--gray); }
        
        .action-btns { display: flex; gap: 6px; }
        .action-btn {
            width: 32px; height: 32px; border-radius: 6px;
            display: flex; align-items: center; justify-content: center;
            border: 1px solid var(--light-gray);
            background: white;
            cursor: pointer;
            color: var(--gray);
        }
        .action-btn:hover { border-color: var(--primary); color: var(--primary); }
        
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0; left: 0;
            width: 100%; height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 2000;
        }
        .modal-overlay.active { display: block; }
        
        .modal {
            position: fixed;
            top: 50%; left: 50%;
            transform: translate(-50%, -50%);
            background: white;
            border-radius: var(--border-radius);
            width: 90%;
            max-width: 700px;
            max-height: 90vh;
            overflow-y: auto;
            z-index: 2001;
        }
        
        .modal-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            padding: 16px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .modal-title { font-size: 18px; font-weight: 600; }
        .modal-close { background: none; border: none; color: white; font-size: 20px; cursor: pointer; }
        .modal-body { padding: 20px; }
        .modal-footer {
            padding: 16px 20px;
            border-top: 1px solid var(--light-gray);
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        
        .form-row { display: flex; flex-wrap: wrap; margin: 0 -8px; }
        .form-col { flex: 1; padding: 0 8px; min-width: 200px; }
        .form-group { margin-bottom: 16px; }
        .form-label { display: block; font-weight: 600; margin-bottom: 6px; font-size: 13px; }
        .form-label.required::after { content: " *"; color: var(--danger); }
        .form-control, .form-select {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid var(--light-gray);
            border-radius: 8px;
            font-size: 13px;
        }
        .form-control:focus, .form-select:focus { outline: none; border-color: var(--primary); }
        textarea.form-control { resize: vertical; }
        
        .detail-section {
            background: #f8fafc;
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 16px;
        }
        .detail-section h4 { font-size: 14px; margin-bottom: 12px; color: var(--dark); }
        .detail-label { font-size: 12px; color: var(--gray); margin-bottom: 2px; }
        .detail-value { font-size: 14px; font-weight: 500; margin-bottom: 10px; }
        
        .empty-state { text-align: center; padding: 40px; color: var(--gray); }
        .empty-state i { font-size: 48px; margin-bottom: 12px; opacity: 0.5; }
        
        .mobile-menu-toggle {
            position: fixed; top: 16px; left: 16px; z-index: 1100;
            width: 40px; height: 40px; border-radius: 8px;
            background: var(--primary); color: white; border: none;
            cursor: pointer; display: none; font-size: 18px;
        }
        
        @media (max-width: 992px) {
            .mobile-menu-toggle { display: flex; align-items: center; justify-content: center; }
            .sidebar { transform: translateX(-100%); }
            .sidebar.active { transform: translateX(0); }
            .main-content { margin-left: 0; padding: 70px 16px 16px; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
        }
        
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: 1fr; }
            .dashboard-header { flex-direction: column; align-items: flex-start; }
            .card-header { flex-direction: column; align-items: flex-start; }
            .filter-group { flex-direction: column; }
            .filter-select { width: 100%; }
            .modal { width: 95%; }
            th:nth-child(4), td:nth-child(4),
            th:nth-child(6), td:nth-child(6) { display: none; }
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
                <div class="nav-item"><a href="setoran.php" class="nav-link active"><i class="fas fa-book-quran nav-icon"></i> Setoran Hafalan</a></div>
                <div class="nav-item"><a href="target.php" class="nav-link"><i class="fas fa-bullseye nav-icon"></i> Target Hafalan</a></div>
                <div class="nav-item"><a href="laporan.php" class="nav-link"><i class="fas fa-chart-bar nav-icon"></i> Laporan</a></div>
                <div class="nav-item"><a href="pengaturan.php" class="nav-link"><i class="fas fa-cog nav-icon"></i> Pengaturan</a></div>
            </nav>
        </aside>
        
        <!-- Main Content -->
        <main class="main-content">
            <div class="dashboard-header">
                <div class="header-title">
                    <h1><?php echo $greeting; ?>, <?php echo $nama_admin; ?></h1>
                    <p>Manajemen Setoran Hafalan • <?php echo $tanggal_lengkap; ?></p>
                </div>
                <div class="header-actions">
                    <button class="btn btn-primary" onclick="openTambahModal()">
                        <i class="fas fa-plus"></i> Tambah Setoran
                    </button>
                    <a href="?export_excel=1" class="btn btn-excel" target="_blank">
                        <i class="fas fa-file-excel"></i> Export Excel
                    </a>
                    <a href="?export_pdf=1" class="btn btn-pdf" target="_blank">
                        <i class="fas fa-file-pdf"></i> Export PDF
                    </a>
                    <a href="../auth/logout.php" class="btn btn-outline" onclick="return confirm('Yakin ingin keluar?')">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
            
            <div class="stats-grid">
                <div class="stat-card">
                    <div><div class="stat-number"><?php echo $total_setoran; ?></div><div class="stat-label">Total Setoran</div></div>
                    <div class="stat-icon"><i class="fas fa-book-open"></i></div>
                </div>
                <div class="stat-card">
                    <div><div class="stat-number"><?php echo $rata_nilai; ?></div><div class="stat-label">Rata-rata Nilai</div></div>
                    <div class="stat-icon"><i class="fas fa-star"></i></div>
                </div>
                <div class="stat-card">
                    <div><div class="stat-number"><?php echo count($santri_list); ?></div><div class="stat-label">Santri Aktif</div></div>
                    <div class="stat-icon"><i class="fas fa-users"></i></div>
                </div>
                <div class="stat-card">
                    <div><div class="stat-number"><?php echo count($ustadz_list); ?></div><div class="stat-label">Ustadz Aktif</div></div>
                    <div class="stat-icon"><i class="fas fa-chalkboard-user"></i></div>
                </div>
            </div>
            
            <div class="filter-bar">
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" class="search-input" placeholder="Cari nama santri, surat, atau NIS...">
                </div>
                <div class="filter-group">
                    <select id="filterSantri" class="filter-select">
                        <option value="">Semua Santri</option>
                        <?php foreach ($santri_list as $santri): ?>
                            <option value="<?php echo $santri['id']; ?>"><?php echo htmlspecialchars($santri['nama_lengkap']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select id="filterUstadz" class="filter-select">
                        <option value="">Semua Ustadz</option>
                        <?php foreach ($ustadz_list as $ustadz): ?>
                            <option value="<?php echo $ustadz['id']; ?>"><?php echo htmlspecialchars($ustadz['nama_lengkap']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select id="filterJuz" class="filter-select">
                        <option value="">Semua Juz</option>
                        <?php for ($i = 1; $i <= 30; $i++): ?>
                            <option value="<?php echo $i; ?>">Juz <?php echo $i; ?></option>
                        <?php endfor; ?>
                    </select>
                    <button id="resetFilter" class="btn" style="background: #f1f5f9;"><i class="fas fa-redo"></i> Reset</button>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title"><i class="fas fa-list"></i> Daftar Setoran Hafalan <span class="badge-count" id="totalCount"><?php echo $total_setoran; ?> Setoran</span></h2>
                </div>
                <div class="table-wrapper">
                    <table id="setoranTable">
                        <thead>
                            <tr><th>No</th><th>Tanggal</th><th>Santri</th><th>Surat</th><th>Juz</th><th>Nilai</th><th>Aksi</th></tr>
                        </thead>
                        <tbody>
                            <?php if (empty($setoran_list)): ?>
                                <tr><td colspan="7" class="empty-state"><i class="fas fa-inbox"></i><p>Belum ada data setoran hafalan</p><button class="btn btn-primary" onclick="openTambahModal()" style="margin-top:10px;">Tambah Setoran</button></td></tr>
                            <?php else: ?>
                                <?php foreach ($setoran_list as $index => $setoran): ?>
                                    <tr data-santri-id="<?php echo $setoran['santri_id']; ?>"
                                        data-ustadz-id="<?php echo $setoran['ustadz_id']; ?>"
                                        data-juz="<?php echo $setoran['juz']; ?>"
                                        data-search="<?php echo strtolower(htmlspecialchars($setoran['nama_santri'] . ' ' . $setoran['nis'] . ' ' . $setoran['surat'])); ?>">
                                        <td><?php echo $index + 1; ?></td>
                                        <td><?php echo date('d/m/Y', strtotime($setoran['tanggal_setor'])); ?><br><small><?php echo date('H:i', strtotime($setoran['created_at'])); ?></small></td>
                                        <td><strong><?php echo htmlspecialchars($setoran['nama_santri']); ?></strong><br><small><?php echo htmlspecialchars($setoran['nis']); ?> | <?php echo htmlspecialchars($setoran['kelas']); ?></small><br><small>Ustadz: <?php echo htmlspecialchars($setoran['nama_ustadz']); ?></small></td>
                                        <td><span class="badge badge-primary"><?php echo htmlspecialchars($setoran['surat']); ?></span><br><?php if ($setoran['ayat_awal'] && $setoran['ayat_akhir']): ?><small><?php echo $setoran['ayat_awal']; ?>-<?php echo $setoran['ayat_akhir']; ?></small><?php endif; ?></td>
                                        <td><span class="badge badge-info">Juz <?php echo $setoran['juz']; ?></span></td>
                                        <td><?php if ($setoran['nilai']): $badge = $setoran['nilai'] >= 80 ? 'badge-success' : ($setoran['nilai'] >= 70 ? 'badge-warning' : 'badge-danger'); ?><span class="badge <?php echo $badge; ?>"><?php echo number_format($setoran['nilai'], 1); ?></span><?php else: ?><span class="badge badge-gray">Belum dinilai</span><?php endif; ?></td>
                                        <td><div class="action-btns">
                                            <button class="action-btn" onclick="viewSetoran(<?php echo $setoran['id']; ?>)" title="Detail"><i class="fas fa-eye"></i></button>
                                            <button class="action-btn" onclick="editSetoran(<?php echo $setoran['id']; ?>)" title="Edit"><i class="fas fa-edit"></i></button>
                                            <button class="action-btn" onclick="deleteSetoran(<?php echo $setoran['id']; ?>, '<?php echo addslashes(htmlspecialchars($setoran['nama_santri'])); ?>', '<?php echo addslashes(htmlspecialchars($setoran['surat'])); ?>')" title="Hapus"><i class="fas fa-trash"></i></button>
                                        </div></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
    
    <!-- Modal Tambah -->
    <div id="modalTambah" class="modal-overlay">
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-title"><i class="fas fa-plus-circle"></i> Tambah Setoran Hafalan</h3>
                <button class="modal-close" onclick="closeModal('modalTambah')">&times;</button>
            </div>
            <form id="formTambah">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="action" value="tambah">
                    
                    <div class="form-row">
                        <div class="form-col">
                            <div class="form-group">
                                <label class="form-label required">Santri</label>
                                <select name="santri_id" id="santri_id" class="form-select" required>
                                    <option value="">Pilih Santri</option>
                                    <?php foreach ($santri_list as $santri): ?>
                                        <option value="<?php echo $santri['id']; ?>"><?php echo htmlspecialchars($santri['nama_lengkap'] . ' (' . $santri['nis'] . ')'); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-col">
                            <div class="form-group">
                                <label class="form-label required">Ustadz Penguji</label>
                                <select name="ustadz_id" id="ustadz_id" class="form-select" required>
                                    <option value="">Pilih Ustadz</option>
                                    <?php foreach ($ustadz_list as $ustadz): ?>
                                        <option value="<?php echo $ustadz['id']; ?>"><?php echo htmlspecialchars($ustadz['nama_lengkap'] . ' (' . $ustadz['kode_ustadz'] . ')'); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-col">
                            <div class="form-group">
                                <label class="form-label required">Tanggal Setoran</label>
                                <input type="date" name="tanggal_setor" id="tanggal_setor" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                        </div>
                        <div class="form-col">
                            <div class="form-group">
                                <label class="form-label">Nilai (0-100)</label>
                                <input type="number" name="nilai" id="nilai" class="form-control" min="0" max="100" step="0.01" placeholder="Contoh: 85.5">
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-col">
                            <div class="form-group">
                                <label class="form-label required">Surat</label>
                                <select name="surat" id="surat" class="form-select" required>
                                    <option value="">Pilih Surat</option>
                                    <?php foreach ($surat_list as $surat): ?>
                                        <option value="<?php echo htmlspecialchars($surat); ?>"><?php echo htmlspecialchars($surat); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-col">
                            <div class="form-group">
                                <label class="form-label required">Juz</label>
                                <select name="juz" id="juz" class="form-select" required>
                                    <option value="">Pilih Juz</option>
                                    <?php for ($i = 1; $i <= 30; $i++): ?>
                                        <option value="<?php echo $i; ?>">Juz <?php echo $i; ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-col">
                            <div class="form-group">
                                <label class="form-label">Ayat Awal</label>
                                <input type="number" name="ayat_awal" id="ayat_awal" class="form-control" min="1" placeholder="Contoh: 1">
                            </div>
                        </div>
                        <div class="form-col">
                            <div class="form-group">
                                <label class="form-label">Ayat Akhir</label>
                                <input type="number" name="ayat_akhir" id="ayat_akhir" class="form-control" min="1" placeholder="Contoh: 10">
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Catatan</label>
                        <textarea name="catatan" id="catatan" class="form-control" rows="3" placeholder="Catatan evaluasi hafalan..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('modalTambah')">Batal</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Modal Edit -->
    <div id="modalEdit" class="modal-overlay">
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-title"><i class="fas fa-edit"></i> Edit Setoran Hafalan</h3>
                <button class="modal-close" onclick="closeModal('modalEdit')">&times;</button>
            </div>
            <form id="formEdit">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" id="edit_id">
                    
                    <div class="form-row">
                        <div class="form-col">
                            <div class="form-group">
                                <label class="form-label required">Santri</label>
                                <select name="santri_id" id="edit_santri_id" class="form-select" required>
                                    <option value="">Pilih Santri</option>
                                    <?php foreach ($santri_list as $santri): ?>
                                        <option value="<?php echo $santri['id']; ?>"><?php echo htmlspecialchars($santri['nama_lengkap'] . ' (' . $santri['nis'] . ')'); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-col">
                            <div class="form-group">
                                <label class="form-label required">Ustadz Penguji</label>
                                <select name="ustadz_id" id="edit_ustadz_id" class="form-select" required>
                                    <option value="">Pilih Ustadz</option>
                                    <?php foreach ($ustadz_list as $ustadz): ?>
                                        <option value="<?php echo $ustadz['id']; ?>"><?php echo htmlspecialchars($ustadz['nama_lengkap'] . ' (' . $ustadz['kode_ustadz'] . ')'); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-col">
                            <div class="form-group">
                                <label class="form-label required">Tanggal Setoran</label>
                                <input type="date" name="tanggal_setor" id="edit_tanggal_setor" class="form-control" required>
                            </div>
                        </div>
                        <div class="form-col">
                            <div class="form-group">
                                <label class="form-label">Nilai (0-100)</label>
                                <input type="number" name="nilai" id="edit_nilai" class="form-control" min="0" max="100" step="0.01" placeholder="Contoh: 85.5">
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-col">
                            <div class="form-group">
                                <label class="form-label required">Surat</label>
                                <select name="surat" id="edit_surat" class="form-select" required>
                                    <option value="">Pilih Surat</option>
                                    <?php foreach ($surat_list as $surat): ?>
                                        <option value="<?php echo htmlspecialchars($surat); ?>"><?php echo htmlspecialchars($surat); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-col">
                            <div class="form-group">
                                <label class="form-label required">Juz</label>
                                <select name="juz" id="edit_juz" class="form-select" required>
                                    <option value="">Pilih Juz</option>
                                    <?php for ($i = 1; $i <= 30; $i++): ?>
                                        <option value="<?php echo $i; ?>">Juz <?php echo $i; ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-col">
                            <div class="form-group">
                                <label class="form-label">Ayat Awal</label>
                                <input type="number" name="ayat_awal" id="edit_ayat_awal" class="form-control" min="1" placeholder="Contoh: 1">
                            </div>
                        </div>
                        <div class="form-col">
                            <div class="form-group">
                                <label class="form-label">Ayat Akhir</label>
                                <input type="number" name="ayat_akhir" id="edit_ayat_akhir" class="form-control" min="1" placeholder="Contoh: 10">
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Catatan</label>
                        <textarea name="catatan" id="edit_catatan" class="form-control" rows="3" placeholder="Catatan evaluasi hafalan..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('modalEdit')">Batal</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Update</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Modal Detail -->
    <div id="modalDetail" class="modal-overlay">
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-title"><i class="fas fa-eye"></i> Detail Setoran Hafalan</h3>
                <button class="modal-close" onclick="closeModal('modalDetail')">&times;</button>
            </div>
            <div class="modal-body" id="detailContent">
                <div class="text-center" style="padding:20px;"><i class="fas fa-spinner fa-pulse"></i> Memuat data...</div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary" onclick="closeModal('modalDetail')">Tutup</button>
            </div>
        </div>
    </div>
    
    <!-- Modal Delete -->
    <div id="modalDelete" class="modal-overlay">
        <div class="modal" style="max-width:450px;">
            <div class="modal-header">
                <h3 class="modal-title"><i class="fas fa-trash"></i> Konfirmasi Hapus</h3>
                <button class="modal-close" onclick="closeModal('modalDelete')">&times;</button>
            </div>
            <div class="modal-body">
                <div class="text-center">
                    <i class="fas fa-exclamation-triangle" style="font-size:48px;color:var(--warning);"></i>
                    <h4>Hapus Setoran Hafalan?</h4>
                    <p id="deleteMessage">Apakah Anda yakin ingin menghapus data ini?</p>
                    <p class="detail-label">Data yang dihapus tidak dapat dikembalikan.</p>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-outline" onclick="closeModal('modalDelete')">Batal</button>
                <a href="#" id="deleteLink" class="btn btn-primary" style="background:var(--danger);"><i class="fas fa-trash"></i> Hapus</a>
            </div>
        </div>
    </div>
    
    <script>
        const csrfToken = '<?php echo $csrf_token; ?>';
        
        function toggleSidebar() {
            document.getElementById('mainSidebar').classList.toggle('active');
        }
        
        document.addEventListener('click', function(e) {
            const sidebar = document.getElementById('mainSidebar');
            const toggle = document.querySelector('.mobile-menu-toggle');
            if (window.innerWidth < 992 && sidebar && sidebar.classList.contains('active')) {
                if (!sidebar.contains(e.target) && !toggle.contains(e.target)) {
                    sidebar.classList.remove('active');
                }
            }
        });
        
        function openModal(modalId) {
            document.getElementById(modalId).classList.add('active');
            document.body.style.overflow = 'hidden';
        }
        
        function closeModal(modalId) {
            document.getElementById(modalId).classList.remove('active');
            document.body.style.overflow = 'auto';
        }
        
        document.querySelectorAll('.modal-overlay').forEach(modal => {
            modal.addEventListener('click', function(e) {
                if (e.target === this) closeModal(this.id);
            });
        });
        
        function openTambahModal() {
            document.getElementById('formTambah').reset();
            document.getElementById('tanggal_setor').value = new Date().toISOString().split('T')[0];
            openModal('modalTambah');
        }
        
        async function editSetoran(id) {
            try {
                const response = await fetch(`get_setoran_detail.php?id=${id}`);
                const data = await response.json();
                if (data.success && data.setoran) {
                    const s = data.setoran;
                    document.getElementById('edit_id').value = s.id;
                    document.getElementById('edit_santri_id').value = s.santri_id;
                    document.getElementById('edit_ustadz_id').value = s.ustadz_id;
                    document.getElementById('edit_tanggal_setor').value = s.tanggal_setor;
                    document.getElementById('edit_nilai').value = s.nilai || '';
                    document.getElementById('edit_surat').value = s.surat;
                    document.getElementById('edit_juz').value = s.juz;
                    document.getElementById('edit_ayat_awal').value = s.ayat_awal || '';
                    document.getElementById('edit_ayat_akhir').value = s.ayat_akhir || '';
                    document.getElementById('edit_catatan').value = s.catatan || '';
                    openModal('modalEdit');
                } else {
                    alert('Gagal memuat data setoran');
                }
            } catch (error) {
                alert('Terjadi kesalahan');
            }
        }
        
        async function viewSetoran(id) {
            try {
                openModal('modalDetail');
                const response = await fetch(`get_setoran_detail.php?id=${id}`);
                const data = await response.json();
                const content = document.getElementById('detailContent');
                if (data.success && data.setoran) {
                    const s = data.setoran;
                    const nilaiText = s.nilai ? `<span class="badge ${s.nilai >= 80 ? 'badge-success' : (s.nilai >= 70 ? 'badge-warning' : 'badge-danger')}">${s.nilai}</span>` : '<span class="badge badge-gray">Belum dinilai</span>';
                    content.innerHTML = `
                        <div class="detail-section"><h4>Informasi Setoran</h4>
                        <div class="detail-label">Tanggal Setoran</div><div class="detail-value">${s.tanggal_setor}</div>
                        <div class="detail-label">Surat</div><div class="detail-value">${s.surat}</div>
                        <div class="detail-label">Juz</div><div class="detail-value">Juz ${s.juz}</div>
                        ${s.ayat_awal || s.ayat_akhir ? `<div class="detail-label">Ayat</div><div class="detail-value">${s.ayat_awal || ''} - ${s.ayat_akhir || ''}</div>` : ''}
                        <div class="detail-label">Nilai</div><div class="detail-value">${nilaiText}</div>
                        ${s.catatan ? `<div class="detail-label">Catatan</div><div class="detail-value">${s.catatan}</div>` : ''}</div>
                        <div class="detail-section"><h4>Informasi Santri</h4>
                        <div class="detail-label">Nama Santri</div><div class="detail-value">${s.nama_santri}</div>
                        <div class="detail-label">NIS</div><div class="detail-value">${s.nis || '-'}</div></div>
                        <div class="detail-section"><h4>Informasi Ustadz</h4>
                        <div class="detail-label">Nama Ustadz</div><div class="detail-value">${s.nama_ustadz}</div>
                        <div class="detail-label">Kode Ustadz</div><div class="detail-value">${s.kode_ustadz || '-'}</div></div>`;
                } else {
                    content.innerHTML = `<div class="text-center">Gagal memuat数据</div>`;
                }
            } catch (error) {
                document.getElementById('detailContent').innerHTML = `<div class="text-center">Terjadi kesalahan</div>`;
            }
        }
        
        function deleteSetoran(id, nama, surat) {
            document.getElementById('deleteMessage').innerHTML = `Apakah Anda yakin ingin menghapus setoran "<strong>${surat}</strong>" oleh <strong>${nama}</strong>?`;
            document.getElementById('deleteLink').href = `proses_setoran.php?action=hapus&id=${id}&csrf_token=${csrfToken}`;
            openModal('modalDelete');
        }
        
        document.getElementById('formTambah').addEventListener('submit', async function(e) {
            e.preventDefault();
            const submitBtn = this.querySelector('button[type="submit"]');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-pulse"></i> Menyimpan...';
            submitBtn.disabled = true;
            const formData = new FormData(this);
            try {
                const response = await fetch('proses_setoran.php', { method: 'POST', body: formData });
                const data = await response.json();
                if (data.success) {
                    alert('Setoran berhasil ditambahkan!');
                    location.reload();
                } else {
                    alert('Error: ' + (data.message || 'Gagal menyimpan data'));
                }
            } catch (error) {
                alert('Terjadi kesalahan saat menyimpan数据');
            } finally {
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
            }
        });
        
        document.getElementById('formEdit').addEventListener('submit', async function(e) {
            e.preventDefault();
            const submitBtn = this.querySelector('button[type="submit"]');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-pulse"></i> Menyimpan...';
            submitBtn.disabled = true;
            const formData = new FormData(this);
            try {
                const response = await fetch('proses_setoran.php', { method: 'POST', body: formData });
                const data = await response.json();
                if (data.success) {
                    alert('Setoran berhasil diperbarui!');
                    location.reload();
                } else {
                    alert('Error: ' + (data.message || 'Gagal menyimpan数据'));
                }
            } catch (error) {
                alert('Terjadi kesalahan saat menyimpan数据');
            } finally {
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
            }
        });
        
        function filterTable() {
            const searchTerm = document.getElementById('searchInput').value.toLowerCase();
            const santriFilter = document.getElementById('filterSantri').value;
            const ustadzFilter = document.getElementById('filterUstadz').value;
            const juzFilter = document.getElementById('filterJuz').value;
            const rows = document.querySelectorAll('#setoranTable tbody tr[data-santri-id]');
            let visibleCount = 0;
            rows.forEach(row => {
                const santriId = row.getAttribute('data-santri-id');
                const ustadzId = row.getAttribute('data-ustadz-id');
                const juz = row.getAttribute('data-juz');
                const searchText = row.getAttribute('data-search') || '';
                const show = (searchTerm === '' || searchText.includes(searchTerm)) &&
                            (santriFilter === '' || santriId === santriFilter) &&
                            (ustadzFilter === '' || ustadzId === ustadzFilter) &&
                            (juzFilter === '' || juz === juzFilter);
                row.style.display = show ? '' : 'none';
                if (show) visibleCount++;
            });
            document.getElementById('totalCount').textContent = visibleCount + ' Setoran';
        }
        
        document.getElementById('searchInput').addEventListener('input', filterTable);
        document.getElementById('filterSantri').addEventListener('change', filterTable);
        document.getElementById('filterUstadz').addEventListener('change', filterTable);
        document.getElementById('filterJuz').addEventListener('change', filterTable);
        document.getElementById('resetFilter').addEventListener('click', function() {
            document.getElementById('searchInput').value = '';
            document.getElementById('filterSantri').value = '';
            document.getElementById('filterUstadz').value = '';
            document.getElementById('filterJuz').value = '';
            filterTable();
        });
        filterTable();
    </script>
</body>
</html>