<?php
session_start();

// Cek role dan login
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'pengampu') {
    header("Location: ../auth/login.php");
    exit();
}

// Include database untuk data
require_once '../config/database.php';
$database = new Database();
$db = $database->getConnection();

// Ambil data ustadz berdasarkan user_id
$query = $db->prepare("SELECT * FROM ustadz WHERE user_id = ?");
$query->execute([$_SESSION['user_id']]);
$ustadz = $query->fetch();

// Jika ustadz tidak ditemukan, redirect
if (!$ustadz) {
    header("Location: ../auth/login.php");
    exit();
}

// Handle filter
$filter_bulan = isset($_GET['bulan']) ? $_GET['bulan'] : date('Y-m');
$filter_tahun = isset($_GET['tahun']) ? $_GET['tahun'] : date('Y');
$filter_santri = isset($_GET['santri']) ? $_GET['santri'] : '';
$filter_jenis = isset($_GET['jenis']) ? $_GET['jenis'] : 'setoran';

// Handle generate PDF (sama seperti sebelumnya)
if (isset($_GET['generate_pdf'])) {
    require_once('../tcpdf/tcpdf.php');
    
    $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(15, 15, 15);
    $pdf->SetAutoPageBreak(TRUE, 15);
    $pdf->AddPage();
    
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->Cell(0, 10, 'LAPORAN HAFALAN AL-QURAN', 0, 1, 'C');
    $pdf->SetFont('helvetica', '', 10);
    $pdf->Cell(0, 6, 'Nama Ustadz: ' . $ustadz['nama_lengkap'], 0, 1);
    $pdf->Cell(0, 6, 'Bulan: ' . date('F Y', strtotime($filter_bulan . '-01')), 0, 1);
    
    if ($filter_santri != '') {
        $query_santri_pdf = $db->prepare("SELECT nama_lengkap FROM santri WHERE id = ?");
        $query_santri_pdf->execute([$filter_santri]);
        $santri_pdf = $query_santri_pdf->fetch();
        if ($santri_pdf) {
            $pdf->Cell(0, 6, 'Santri: ' . $santri_pdf['nama_lengkap'], 0, 1);
        }
    }
    
    $pdf->Cell(0, 6, 'Tanggal Cetak: ' . date('d/m/Y H:i:s'), 0, 1);
    $pdf->Ln(5);
    
    $sql = "SELECT sh.*, s.nama_lengkap as nama_santri, s.nis, s.kelas
            FROM setoran_hafalan sh
            LEFT JOIN santri s ON sh.santri_id = s.id
            WHERE sh.ustadz_id = ?
            AND DATE_FORMAT(sh.tanggal_setor, '%Y-%m') = ?";
    
    $params = [$ustadz['id'], $filter_bulan];
    
    if ($filter_santri != '') {
        $sql .= " AND sh.santri_id = ?";
        $params[] = $filter_santri;
    }
    
    $sql .= " ORDER BY sh.tanggal_setor DESC, s.nama_lengkap ASC";
    
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $data_laporan = $stmt->fetchAll();
    
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->Cell(0, 10, 'LAPORAN SETORAN HAFALAN', 0, 1, 'C');
    
    if (count($data_laporan) > 0) {
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->SetFillColor(230, 230, 230);
        $pdf->Cell(8, 8, 'No', 1, 0, 'C', 1);
        $pdf->Cell(45, 8, 'Nama Santri', 1, 0, 'C', 1);
        $pdf->Cell(20, 8, 'Kelas', 1, 0, 'C', 1);
        $pdf->Cell(45, 8, 'Surat', 1, 0, 'C', 1);
        $pdf->Cell(18, 8, 'Ayat', 1, 0, 'C', 1);
        $pdf->Cell(15, 8, 'Juz', 1, 0, 'C', 1);
        $pdf->Cell(15, 8, 'Nilai', 1, 0, 'C', 1);
        $pdf->Cell(20, 8, 'Tanggal', 1, 1, 'C', 1);
        
        $pdf->SetFont('helvetica', '', 9);
        $no = 1;
        foreach ($data_laporan as $data) {
            $pdf->Cell(8, 7, $no, 1, 0, 'C');
            $pdf->Cell(45, 7, $data['nama_santri'], 1, 0);
            $pdf->Cell(20, 7, $data['kelas'] ?? '-', 1, 0);
            $pdf->Cell(45, 7, $data['surat'], 1, 0);
            $pdf->Cell(18, 7, $data['ayat_awal'] . '-' . $data['ayat_akhir'], 1, 0, 'C');
            $pdf->Cell(15, 7, $data['juz'] ?: '-', 1, 0, 'C');
            $pdf->Cell(15, 7, $data['nilai'], 1, 0, 'C');
            $pdf->Cell(20, 7, date('d/m/Y', strtotime($data['tanggal_setor'])), 1, 1, 'C');
            $no++;
        }
    } else {
        $pdf->Cell(0, 10, 'Tidak ada data setoran untuk filter yang dipilih', 0, 1, 'C');
    }
    
    $pdf->Output('laporan_hafalan_' . date('Ymd_His') . '.pdf', 'D');
    exit;
}

// Ambil daftar santri untuk filter
$query_santri = $db->prepare("
    SELECT DISTINCT s.id, s.nama_lengkap 
    FROM santri s
    INNER JOIN setoran_hafalan sh ON s.id = sh.santri_id
    WHERE sh.ustadz_id = ?
    AND s.status = 'aktif'
    ORDER BY s.nama_lengkap ASC
");
$query_santri->execute([$ustadz['id']]);
$santri_list = $query_santri->fetchAll();

// Generate bulan options
$bulan_options = [];
for ($i = -12; $i <= 0; $i++) {
    $date = strtotime($i . " months");
    $bulan_options[date('Y-m', $date)] = date('F Y', $date);
}
$bulan_options = array_reverse($bulan_options, true);

// Generate tahun options
$tahun_options = [];
$current_year = date('Y');
for ($i = -5; $i <= 0; $i++) {
    $year = $current_year + $i;
    $tahun_options[$year] = $year;
}
$tahun_options = array_reverse($tahun_options, true);

// Statistik Setoran
$sql_setoran = "SELECT 
                COUNT(*) as total_setoran,
                AVG(nilai) as rata_nilai,
                COUNT(DISTINCT santri_id) as jumlah_santri
                FROM setoran_hafalan 
                WHERE ustadz_id = ?
                AND DATE_FORMAT(tanggal_setor, '%Y-%m') = ?";
                
$params_setoran = [$ustadz['id'], $filter_bulan];
if ($filter_santri != '') {
    $sql_setoran .= " AND santri_id = ?";
    $params_setoran[] = $filter_santri;
}

$stmt_setoran = $db->prepare($sql_setoran);
$stmt_setoran->execute($params_setoran);
$stats_setoran = $stmt_setoran->fetch();

// Statistik Target
$sql_target = "SELECT 
               COUNT(*) as total_target,
               SUM(CASE WHEN status = 'selesai' THEN 1 ELSE 0 END) as selesai,
               SUM(CASE WHEN status = 'belum' THEN 1 ELSE 0 END) as belum
               FROM target_hafalan 
               WHERE santri_id IN (
                    SELECT DISTINCT santri_id FROM setoran_hafalan 
                    WHERE ustadz_id = ?
               )
               AND DATE_FORMAT(tanggal_target, '%Y-%m') = ?";
               
$params_target = [$ustadz['id'], $filter_bulan];
if ($filter_santri != '') {
    $sql_target .= " AND santri_id = ?";
    $params_target[] = $filter_santri;
}

$stmt_target = $db->prepare($sql_target);
$stmt_target->execute($params_target);
$stats_target = $stmt_target->fetch();

// Top Santri
$sql_top_santri = "SELECT s.nama_lengkap, AVG(sh.nilai) as rata_nilai, COUNT(sh.id) as jumlah_setoran
                   FROM setoran_hafalan sh
                   LEFT JOIN santri s ON sh.santri_id = s.id
                   WHERE sh.ustadz_id = ?
                   AND DATE_FORMAT(sh.tanggal_setor, '%Y-%m') = ?";
                   
$params_top_santri = [$ustadz['id'], $filter_bulan];
if ($filter_santri != '') {
    $sql_top_santri .= " AND sh.santri_id = ?";
    $params_top_santri[] = $filter_santri;
}

$sql_top_santri .= " GROUP BY sh.santri_id
                     ORDER BY rata_nilai DESC
                     LIMIT 5";

$stmt_top_santri = $db->prepare($sql_top_santri);
$stmt_top_santri->execute($params_top_santri);
$top_santri = $stmt_top_santri->fetchAll();

// Top Surat
$sql_top_surat = "SELECT surat, COUNT(*) as jumlah_setoran, AVG(nilai) as rata_nilai
                  FROM setoran_hafalan 
                  WHERE ustadz_id = ?
                  AND DATE_FORMAT(tanggal_setor, '%Y-%m') = ?";
                  
$params_top_surat = [$ustadz['id'], $filter_bulan];
if ($filter_santri != '') {
    $sql_top_surat .= " AND santri_id = ?";
    $params_top_surat[] = $filter_santri;
}

$sql_top_surat .= " GROUP BY surat
                    ORDER BY jumlah_setoran DESC
                    LIMIT 5";

$stmt_top_surat = $db->prepare($sql_top_surat);
$stmt_top_surat->execute($params_top_surat);
$top_surat = $stmt_top_surat->fetchAll();

// Data untuk chart performa mingguan
$sql_chart = "SELECT 
              WEEK(tanggal_setor, 1) - WEEK(DATE_SUB(tanggal_setor, INTERVAL DAYOFMONTH(tanggal_setor)-1 DAY), 1) + 1 as minggu,
              COUNT(*) as jumlah_setoran,
              AVG(nilai) as rata_nilai
              FROM setoran_hafalan 
              WHERE ustadz_id = ?
              AND DATE_FORMAT(tanggal_setor, '%Y-%m') = ?";
              
$params_chart = [$ustadz['id'], $filter_bulan];
if ($filter_santri != '') {
    $sql_chart .= " AND santri_id = ?";
    $params_chart[] = $filter_santri;
}

$sql_chart .= " GROUP BY minggu
                ORDER BY minggu";

$stmt_chart = $db->prepare($sql_chart);
$stmt_chart->execute($params_chart);
$chart_data = $stmt_chart->fetchAll();

// Data distribusi nilai
$sql_distribusi = "SELECT 
                   CASE 
                       WHEN nilai >= 90 THEN 'Excellent (90-100)'
                       WHEN nilai >= 80 THEN 'Good (80-89)'
                       WHEN nilai >= 70 THEN 'Average (70-79)'
                       ELSE 'Poor (<70)'
                   END as kategori,
                   COUNT(*) as jumlah
                   FROM setoran_hafalan 
                   WHERE ustadz_id = ?
                   AND DATE_FORMAT(tanggal_setor, '%Y-%m') = ?";
                   
$params_distribusi = [$ustadz['id'], $filter_bulan];
if ($filter_santri != '') {
    $sql_distribusi .= " AND santri_id = ?";
    $params_distribusi[] = $filter_santri;
}

$sql_distribusi .= " GROUP BY kategori";

$stmt_distribusi = $db->prepare($sql_distribusi);
$stmt_distribusi->execute($params_distribusi);
$distribusi_data = $stmt_distribusi->fetchAll();

// Inisialisasi data chart
$chart_labels = ['Minggu 1', 'Minggu 2', 'Minggu 3', 'Minggu 4'];
$chart_setoran = [0, 0, 0, 0];
$chart_nilai = [0, 0, 0, 0];

foreach ($chart_data as $data) {
    $minggu = intval($data['minggu']);
    if ($minggu >= 1 && $minggu <= 4) {
        $chart_setoran[$minggu - 1] = $data['jumlah_setoran'];
        $chart_nilai[$minggu - 1] = round($data['rata_nilai'], 1);
    }
}

// Inisialisasi data distribusi
$distribusi_labels = ['Excellent (90-100)', 'Good (80-89)', 'Average (70-79)', 'Poor (<70)'];
$distribusi_values = [0, 0, 0, 0];

foreach ($distribusi_data as $data) {
    if ($data['kategori'] == 'Excellent (90-100)') $distribusi_values[0] = $data['jumlah'];
    elseif ($data['kategori'] == 'Good (80-89)') $distribusi_values[1] = $data['jumlah'];
    elseif ($data['kategori'] == 'Average (70-79)') $distribusi_values[2] = $data['jumlah'];
    elseif ($data['kategori'] == 'Poor (<70)') $distribusi_values[3] = $data['jumlah'];
}

// Jika tidak ada santri di daftar, ambil semua santri aktif
if (empty($santri_list)) {
    $query_all_santri = $db->prepare("
        SELECT id, nama_lengkap 
        FROM santri 
        WHERE status = 'aktif'
        ORDER BY nama_lengkap ASC
    ");
    $query_all_santri->execute();
    $santri_list = $query_all_santri->fetchAll();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes, viewport-fit=cover">
    <title>Laporan - Sistem Hafalan Quran</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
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
        
        /* Layout */
        .dashboard-wrapper { display: flex; min-height: 100vh; }
        
        /* Sidebar */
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
        
        /* Main Content */
        .main-content { flex: 1; margin-left: 260px; padding: 20px; min-height: 100vh; }
        
        /* Header */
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
        
        /* Buttons */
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
        .btn-outline { background: transparent; border: 1px solid var(--danger); color: var(--danger); }
        .btn-outline:hover { background: rgba(230,57,70,0.1); }
        .btn-pdf { background: #e63946; color: white; }
        .btn-pdf:hover { background: #c82333; }
        
        /* Filter Card */
        .filter-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 20px;
            box-shadow: var(--shadow);
            margin-bottom: 20px;
        }
        .filter-card h5 { font-weight: 600; font-size: 14px; margin-bottom: 15px; display: flex; align-items: center; gap: 8px; }
        .filter-card h5 i { color: var(--primary); }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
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
        
        /* Card */
        .card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            overflow: hidden;
            margin-bottom: 20px;
        }
        .card-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            padding: 16px 20px;
        }
        .card-title { font-size: 16px; font-weight: 600; display: flex; align-items: center; gap: 8px; margin: 0; }
        .card-body { padding: 20px; }
        
        /* Chart Container */
        .chart-container { height: 280px; position: relative; }
        
        /* Top List */
        .top-item {
            display: flex;
            align-items: center;
            padding: 12px 0;
            border-bottom: 1px solid var(--light-gray);
        }
        .top-item:last-child { border-bottom: none; }
        .rank {
            width: 32px; height: 32px;
            border-radius: 50%;
            background: var(--light-gray);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            margin-right: 12px;
            flex-shrink: 0;
        }
        .rank-1 { background: rgba(245,158,11,0.1); color: var(--warning); }
        .rank-2 { background: rgba(100,116,139,0.1); color: var(--gray); }
        .rank-3 { background: rgba(139,92,246,0.1); color: #8b5cf6; }
        .top-details { flex: 1; }
        .top-name { font-weight: 500; margin-bottom: 2px; }
        .top-info { font-size: 11px; color: var(--gray); }
        .top-value { font-weight: 700; color: var(--primary); }
        
        /* Badge */
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        .badge-success { background: rgba(16,185,129,0.1); color: var(--success); border: 1px solid var(--success); }
        .badge-primary { background: rgba(67,97,238,0.1); color: var(--primary); border: 1px solid var(--primary); }
        .badge-warning { background: rgba(245,158,11,0.1); color: var(--warning); border: 1px solid var(--warning); }
        .badge-danger { background: rgba(230,57,70,0.1); color: var(--danger); border: 1px solid var(--danger); }
        
        /* Row/Col */
        .row { display: flex; flex-wrap: wrap; margin: 0 -10px; }
        .col { padding: 0 10px; flex: 1; min-width: 200px; }
        
        /* Form */
        .form-control, .form-select {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid var(--light-gray);
            border-radius: 8px;
            font-size: 13px;
        }
        .form-control:focus, .form-select:focus { outline: none; border-color: var(--primary); }
        
        /* Empty State */
        .empty-state { text-align: center; padding: 40px; color: var(--gray); }
        .empty-state i { font-size: 48px; margin-bottom: 12px; opacity: 0.5; }
        .text-center { text-align: center; }
        .text-muted { color: var(--gray); }
        
        /* Filter Group */
        .filter-group { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 12px; }
        
        /* Mobile Menu Toggle */
        .mobile-menu-toggle {
            position: fixed; top: 16px; left: 16px; z-index: 1100;
            width: 40px; height: 40px; border-radius: 8px;
            background: var(--primary); color: white; border: none;
            cursor: pointer; display: none; font-size: 18px;
        }
        
        /* Responsive */
        @media (max-width: 992px) {
            .mobile-menu-toggle { display: flex; align-items: center; justify-content: center; }
            .sidebar { transform: translateX(-100%); }
            .sidebar.active { transform: translateX(0); }
            .main-content { margin-left: 0; padding: 70px 16px 16px; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
        }
        
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .dashboard-header { flex-direction: column; align-items: flex-start; }
            .header-actions { width: 100%; justify-content: flex-start; }
            .filter-group { flex-direction: column; }
            .filter-group .btn { width: 100%; justify-content: center; }
            .row { flex-direction: column; }
            .col { margin-bottom: 16px; }
            .chart-container { height: 220px; }
        }
        
        @media (max-width: 576px) {
            .stats-grid { grid-template-columns: 1fr; }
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
                <small>Ustadz / Pengampu</small>
            </div>
            <nav class="sidebar-nav">
                <div class="nav-item"><a href="dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt nav-icon"></i> Dashboard</a></div>
                <div class="nav-item"><a href="santri.php" class="nav-link"><i class="fas fa-users nav-icon"></i> Data Santri</a></div>
                <div class="nav-item"><a href="setoran.php" class="nav-link"><i class="fas fa-book-quran nav-icon"></i> Setoran Hafalan</a></div>
                <div class="nav-item"><a href="target.php" class="nav-link"><i class="fas fa-bullseye nav-icon"></i> Target Hafalan</a></div>
                <div class="nav-item"><a href="laporan.php" class="nav-link active"><i class="fas fa-chart-bar nav-icon"></i> Laporan</a></div>
                <div class="nav-item"><a href="profile.php" class="nav-link"><i class="fas fa-user-cog nav-icon"></i> Profile</a></div>
            </nav>
        </aside>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Header -->
            <div class="dashboard-header">
                <div class="header-title">
                    <h1>Laporan Hafalan</h1>
                    <p>Analisis dan statistik setoran hafalan santri</p>
                    <?php if ($filter_santri != ''): 
                        $query_santri_nama = $db->prepare("SELECT nama_lengkap FROM santri WHERE id = ?");
                        $query_santri_nama->execute([$filter_santri]);
                        $santri_nama = $query_santri_nama->fetch();
                        if ($santri_nama):
                    ?>
                    <small class="text-muted"><i class="fas fa-user-circle"></i> Filter aktif: <?php echo $santri_nama['nama_lengkap']; ?></small>
                    <?php endif; endif; ?>
                </div>
                <div class="header-actions">
                    <a href="../auth/logout.php" class="btn btn-outline" onclick="return confirm('Yakin ingin keluar?')">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
            
            <!-- Filter Card -->
            <div class="filter-card">
                <h5><i class="fas fa-filter"></i> Filter Laporan</h5>
                <form method="GET" action="" id="filterForm">
                    <div class="row">
                        <div class="col">
                            <select class="form-select" name="bulan">
                                <?php foreach ($bulan_options as $value => $label): ?>
                                    <option value="<?php echo $value; ?>" <?php echo $filter_bulan == $value ? 'selected' : ''; ?>><?php echo $label; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col">
                            <select class="form-select" name="tahun">
                                <?php foreach ($tahun_options as $year): ?>
                                    <option value="<?php echo $year; ?>" <?php echo $filter_tahun == $year ? 'selected' : ''; ?>><?php echo $year; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col">
                            <select class="form-select" name="santri">
                                <option value="">Semua Santri</option>
                                <?php foreach ($santri_list as $santri): ?>
                                    <option value="<?php echo $santri['id']; ?>" <?php echo $filter_santri == $santri['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($santri['nama_lengkap']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col">
                            <div class="filter-group" style="margin-top: 0;">
                                <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Filter</button>
                                <a href="laporan.php" class="btn btn-outline"><i class="fas fa-redo"></i> Reset</a>
                                <a href="?generate_pdf=1&bulan=<?php echo $filter_bulan; ?>&tahun=<?php echo $filter_tahun; ?>&santri=<?php echo $filter_santri; ?>" class="btn btn-pdf" target="_blank"><i class="fas fa-file-pdf"></i> PDF</a>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Stats -->
            <div class="stats-grid">
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-book"></i></div><div class="stat-number"><?php echo $stats_setoran['total_setoran'] ?? 0; ?></div><div class="stat-label">Total Setoran</div></div>
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-star"></i></div><div class="stat-number"><?php echo number_format($stats_setoran['rata_nilai'] ?? 0, 1); ?></div><div class="stat-label">Rata-rata Nilai</div></div>
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-users"></i></div><div class="stat-number"><?php echo $filter_santri != '' ? '1' : ($stats_setoran['jumlah_santri'] ?? 0); ?></div><div class="stat-label">Santri</div></div>
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-bullseye"></i></div><div class="stat-number"><?php echo $stats_target['total_target'] ?? 0; ?></div><div class="stat-label">Total Target</div></div>
            </div>
            
            <!-- Row 1: Grafik Performa + Top Santri -->
            <div class="row">
                <div class="col">
                    <div class="card">
                        <div class="card-header"><h3 class="card-title"><i class="fas fa-chart-line"></i> Grafik Performa Hafalan</h3></div>
                        <div class="card-body">
                            <div class="chart-container">
                                <canvas id="performanceChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col">
                    <div class="card">
                        <div class="card-header"><h3 class="card-title"><i class="fas fa-trophy"></i> Top 5 Santri</h3></div>
                        <div class="card-body">
                            <?php if (count($top_santri) > 0): ?>
                                <?php foreach ($top_santri as $index => $santri): ?>
                                <div class="top-item">
                                    <div class="rank rank-<?php echo $index + 1; ?>"><?php echo $index + 1; ?></div>
                                    <div class="top-details">
                                        <div class="top-name"><?php echo htmlspecialchars($santri['nama_lengkap']); ?></div>
                                        <div class="top-info"><?php echo $santri['jumlah_setoran']; ?> setoran</div>
                                    </div>
                                    <div class="top-value"><?php echo number_format($santri['rata_nilai'], 1); ?></div>
                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                            <div class="empty-state"><i class="fas fa-user-slash"></i><p>Belum ada data setoran</p></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Row 2: Top Surat + Distribusi Nilai -->
            <div class="row">
                <div class="col">
                    <div class="card">
                        <div class="card-header"><h3 class="card-title"><i class="fas fa-quran"></i> Top 5 Surat</h3></div>
                        <div class="card-body">
                            <?php if (count($top_surat) > 0): ?>
                                <?php foreach ($top_surat as $index => $surat): ?>
                                <div class="top-item">
                                    <div class="rank rank-<?php echo $index + 1; ?>"><?php echo $index + 1; ?></div>
                                    <div class="top-details">
                                        <div class="top-name"><?php echo htmlspecialchars($surat['surat']); ?></div>
                                        <div class="top-info">Rata-rata: <?php echo number_format($surat['rata_nilai'], 1); ?></div>
                                    </div>
                                    <div class="top-value"><?php echo $surat['jumlah_setoran']; ?>x</div>
                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                            <div class="empty-state"><i class="fas fa-book"></i><p>Belum ada data surat</p></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="col">
                    <div class="card">
                        <div class="card-header"><h3 class="card-title"><i class="fas fa-chart-pie"></i> Distribusi Nilai</h3></div>
                        <div class="card-body">
                            <?php if (array_sum($distribusi_values) > 0): ?>
                            <div class="chart-container">
                                <canvas id="distributionChart"></canvas>
                            </div>
                            <?php else: ?>
                            <div class="empty-state"><i class="fas fa-chart-pie"></i><p>Belum ada data nilai</p></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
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
        
        // Update PDF link when filter changes
        document.getElementById('filterForm').addEventListener('change', function() {
            const bulan = document.querySelector('select[name="bulan"]').value;
            const tahun = document.querySelector('select[name="tahun"]').value;
            const santri = document.querySelector('select[name="santri"]').value;
            const pdfBtn = document.querySelector('.btn-pdf');
            pdfBtn.href = '?generate_pdf=1&bulan=' + bulan + '&tahun=' + tahun + '&santri=' + santri;
        });
        
        // Chart Performa (Line Chart)
        const perfCtx = document.getElementById('performanceChart').getContext('2d');
        const chartLabels = <?php echo json_encode($chart_labels); ?>;
        const chartSetoran = <?php echo json_encode($chart_setoran); ?>;
        const chartNilai = <?php echo json_encode($chart_nilai); ?>;
        
        <?php if (array_sum($chart_setoran) > 0 || array_sum($chart_nilai) > 0): ?>
        new Chart(perfCtx, {
            type: 'line',
            data: {
                labels: chartLabels,
                datasets: [{
                    label: 'Jumlah Setoran',
                    data: chartSetoran,
                    borderColor: '#4361ee',
                    backgroundColor: 'rgba(67, 97, 238, 0.1)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.3,
                    pointBackgroundColor: '#4361ee',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointRadius: 3,
                    yAxisID: 'y'
                }, {
                    label: 'Rata-rata Nilai',
                    data: chartNilai,
                    borderColor: '#10b981',
                    backgroundColor: 'rgba(16, 185, 129, 0.1)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.3,
                    pointBackgroundColor: '#10b981',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointRadius: 3,
                    yAxisID: 'y1'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'top', labels: { font: { size: 11 } } },
                    tooltip: { mode: 'index', intersect: false }
                },
                scales: {
                    y: { beginAtZero: true, title: { display: true, text: 'Jumlah Setoran', font: { size: 10 } }, grid: { color: '#e2e8f0' } },
                    y1: { beginAtZero: true, position: 'right', title: { display: true, text: 'Rata-rata Nilai', font: { size: 10 } }, grid: { drawOnChartArea: false }, max: 100 },
                    x: { grid: { display: false }, title: { display: true, text: 'Minggu', font: { size: 10 } } }
                }
            }
        });
        <?php endif; ?>
        
        // Chart Distribusi Nilai (Doughnut Chart)
        const distCtx = document.getElementById('distributionChart').getContext('2d');
        const distribusiLabels = <?php echo json_encode($distribusi_labels); ?>;
        const distribusiValues = <?php echo json_encode($distribusi_values); ?>;
        
        <?php if (array_sum($distribusi_values) > 0): ?>
        new Chart(distCtx, {
            type: 'doughnut',
            data: {
                labels: distribusiLabels,
                datasets: [{
                    data: distribusiValues,
                    backgroundColor: ['#10b981', '#4361ee', '#f59e0b', '#e63946'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '60%',
                plugins: {
                    legend: { position: 'bottom', labels: { font: { size: 10 }, boxWidth: 10, usePointStyle: true } },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const total = distribusiValues.reduce((a, b) => a + b, 0);
                                const percentage = total > 0 ? ((context.parsed / total) * 100).toFixed(1) : 0;
                                return context.label + ': ' + context.parsed + ' setoran (' + percentage + '%)';
                            }
                        }
                    }
                }
            }
        });
        <?php endif; ?>
    </script>
</body>
</html>