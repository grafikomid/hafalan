<?php
// hafalan/pengampu/setoran_add.php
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

// Ambil data ustadz
$query = $db->prepare("SELECT * FROM ustadz WHERE user_id = ?");
$query->execute([$_SESSION['user_id']]);
$ustadz = $query->fetch();

if (!$ustadz) {
    header("Location: setoran.php");
    exit();
}

// Cek parameter santri_id (opsional, untuk redirect dari detail santri)
$santri_id_param = isset($_GET['santri_id']) ? intval($_GET['santri_id']) : null;
$redirect_from = isset($_GET['from']) ? $_GET['from'] : '';

// Ambil data santri jika ada parameter
$selected_santri = null;
if ($santri_id_param) {
    $query_santri = $db->prepare("SELECT * FROM santri WHERE id = ? AND status = 'aktif'");
    $query_santri->execute([$santri_id_param]);
    $selected_santri = $query_santri->fetch();
}

// Inisialisasi variabel
$message = '';
$message_type = '';

// Handle form submission untuk tambah setoran
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_setoran') {
    $santri_id = $_POST['santri_id'];
    $surat = $_POST['surat'];
    $ayat_awal = $_POST['ayat_awal'];
    $ayat_akhir = $_POST['ayat_akhir'];
    $juz = $_POST['juz'];
    $nilai = $_POST['nilai'];
    $catatan = $_POST['catatan'];
    $tanggal_setor = $_POST['tanggal_setor'];
    $kirim_wa = isset($_POST['kirim_wa']) ? 1 : 0;
    $redirect_url = isset($_POST['redirect_url']) ? $_POST['redirect_url'] : 'setoran.php';
    
    // Validasi
    $errors = [];
    if (empty($santri_id)) $errors[] = "Santri harus dipilih";
    if (empty($surat)) $errors[] = "Surat harus diisi";
    if (empty($nilai)) $errors[] = "Nilai harus diisi";
    if (!is_numeric($nilai) || $nilai < 0 || $nilai > 100) $errors[] = "Nilai harus antara 0-100";
    if (empty($tanggal_setor)) $errors[] = "Tanggal setor harus diisi";
    
    if (empty($errors)) {
        try {
            // Insert ke database
            $query_insert = $db->prepare("
                INSERT INTO setoran_hafalan 
                (santri_id, ustadz_id, surat, ayat_awal, ayat_akhir, juz, nilai, catatan, tanggal_setor, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $success = $query_insert->execute([
                $santri_id,
                $ustadz['id'],
                $surat,
                $ayat_awal,
                $ayat_akhir,
                $juz,
                $nilai,
                $catatan,
                $tanggal_setor
            ]);
            
            if ($success) {
                $setoran_id = $db->lastInsertId();
                
                // Kirim notifikasi WA jika dipilih
                $wa_message = '';
                if ($kirim_wa) {
                    $wa_sent = sendWhatsAppNotification($santri_id, $surat, $ayat_awal, $ayat_akhir, $juz, $nilai, $catatan, $tanggal_setor, $ustadz['id']);
                    if ($wa_sent['success']) {
                        $wa_message = " Notifikasi WA berhasil dikirim ke wali murid.";
                    } else {
                        $wa_message = " Gagal mengirim notifikasi WA: " . $wa_sent['message'];
                    }
                }
                
                $_SESSION['success_message'] = "Setoran hafalan berhasil ditambahkan!" . $wa_message;
                
                // Redirect sesuai asal
                if ($redirect_url === 'santri_detail.php' && $santri_id) {
                    header("Location: santri_detail.php?id=" . $santri_id);
                } else {
                    header("Location: setoran.php");
                }
                exit();
            } else {
                $message = "Gagal menambahkan setoran hafalan";
                $message_type = "danger";
            }
        } catch (Exception $e) {
            $message = "Error: " . $e->getMessage();
            $message_type = "danger";
        }
    } else {
        $message = implode("<br>", $errors);
        $message_type = "danger";
    }
}

// Ambil daftar santri untuk dropdown
$query_santri_list = $db->prepare("
    SELECT s.* FROM santri s 
    LEFT JOIN kelas k ON s.kelas = k.nama_kelas 
    WHERE (k.ustadz_id = ? OR s.status = 'aktif') AND s.status = 'aktif'
    ORDER BY s.nama_lengkap ASC
");
$query_santri_list->execute([$ustadz['id']]);
$santri_list = $query_santri_list->fetchAll();

// Daftar surat Al-Quran
$surat_list = [
    "Al-Fatihah", "Al-Baqarah", "Ali 'Imran", "An-Nisa'", "Al-Ma'idah",
    "Al-An'am", "Al-A'raf", "Al-Anfal", "At-Taubah", "Yunus",
    "Hud", "Yusuf", "Ar-Ra'd", "Ibrahim", "Al-Hijr",
    "An-Nahl", "Al-Isra'", "Al-Kahf", "Maryam", "Taha",
    "Al-Anbiya'", "Al-Hajj", "Al-Mu'minun", "An-Nur", "Al-Furqan",
    "Asy-Syu'ara'", "An-Naml", "Al-Qasas", "Al-'Ankabut", "Ar-Rum",
    "Luqman", "As-Sajdah", "Al-Ahzab", "Saba'", "Fatir",
    "Yasin", "As-Saffat", "Sad", "Az-Zumar", "Ghafir",
    "Fussilat", "Asy-Syura", "Az-Zukhruf", "Ad-Dukhan", "Al-Jasiyah",
    "Al-Ahqaf", "Muhammad", "Al-Fath", "Al-Hujurat", "Qaf",
    "Az-Zariyat", "At-Tur", "An-Najm", "Al-Qamar", "Ar-Rahman",
    "Al-Waqi'ah", "Al-Hadid", "Al-Mujadilah", "Al-Hasyr", "Al-Mumtahanah",
    "As-Saff", "Al-Jumu'ah", "Al-Munafiqun", "At-Taghabun", "At-Talaq",
    "At-Tahrim", "Al-Mulk", "Al-Qalam", "Al-Haqqah", "Al-Ma'arij",
    "Nuh", "Al-Jinn", "Al-Muzzammil", "Al-Muddaththir", "Al-Qiyamah",
    "Al-Insan", "Al-Mursalat", "An-Naba'", "An-Nazi'at", "'Abasa",
    "At-Takwir", "Al-Infitar", "Al-Mutaffifin", "Al-Insyiqaq", "Al-Buruj",
    "At-Tariq", "Al-A'la", "Al-Ghasyiyah", "Al-Fajr", "Al-Balad",
    "Asy-Syams", "Al-Lail", "Ad-Duha", "Asy-Syarh", "At-Tin",
    "Al-'Alaq", "Al-Qadr", "Al-Bayyinah", "Az-Zalzalah", "Al-'Adiyat",
    "Al-Qari'ah", "At-Takathur", "Al-'Asr", "Al-Humazah", "Al-Fil",
    "Quraisy", "Al-Ma'un", "Al-Kausar", "Al-Kafirun", "An-Nasr",
    "Al-Lahab", "Al-Ikhlas", "Al-Falaq", "An-Nas"
];

// Fungsi untuk mengirim notifikasi WA
function sendWhatsAppNotification($santri_id, $surat, $ayat_awal, $ayat_akhir, $juz, $nilai, $catatan, $tanggal_setor, $ustadz_id) {
    global $db;
    
    $query_santri = $db->prepare("SELECT s.nama_lengkap, s.telepon_wali, s.wali_murid FROM santri s WHERE s.id = ? LIMIT 1");
    $query_santri->execute([$santri_id]);
    $santri_data = $query_santri->fetch();
    
    if (!$santri_data || empty($santri_data['telepon_wali'])) {
        return ['success' => false, 'message' => 'Nomor wali murid tidak ditemukan'];
    }
    
    $query_ustadz = $db->prepare("SELECT nama_lengkap FROM ustadz WHERE id = ? LIMIT 1");
    $query_ustadz->execute([$ustadz_id]);
    $ustadz_data = $query_ustadz->fetch();
    
    $phone = $santri_data['telepon_wali'];
    $phone = preg_replace('/[^0-9]/', '', $phone);
    
    if (substr($phone, 0, 1) == '0') {
        $phone = '62' . substr($phone, 1);
    }
    if (substr($phone, 0, 2) != '62') {
        $phone = '62' . $phone;
    }
    $phone = '+' . $phone;
    
    if ($nilai >= 90) {
        $kategori = "Sangat Baik 🎉";
        $emoji = "⭐";
    } elseif ($nilai >= 80) {
        $kategori = "Baik 👍";
        $emoji = "✅";
    } elseif ($nilai >= 70) {
        $kategori = "Cukup 👌";
        $emoji = "📘";
    } else {
        $kategori = "Perlu Bimbingan 📝";
        $emoji = "⚠️";
    }
    
    $tanggal_indonesia = date('d F Y', strtotime($tanggal_setor));
    
    $message = "*📖 NOTIFIKASI SETORAN HAFALAN AL-QURAN*\n\n";
    $message .= "Assalamu'alaikum warahmatullahi wabarakatuh\n\n";
    $message .= "*Santri:* " . $santri_data['nama_lengkap'] . "\n";
    $message .= "*Materi:* " . $surat . " (Ayat " . $ayat_awal . "-" . $ayat_akhir . ")\n";
    if ($juz) $message .= "*Juz:* " . $juz . "\n";
    $message .= "*Nilai:* " . $nilai . " " . $emoji . " (" . $kategori . ")\n";
    $message .= "*Penguji:* " . ($ustadz_data['nama_lengkap'] ?? 'Ustadz') . "\n";
    $message .= "*Tanggal:* " . $tanggal_indonesia . "\n\n";
    if (!empty(trim($catatan))) $message .= "*Catatan Ustadz:*\n" . $catatan . "\n\n";
    $message .= "Wassalamu'alaikum warahmatullahi wabarakatuh\n\n";
    $message .= "_Pesan otomatis dari Sistem Hafalan Madrasah Al-Quran_";
    
    $query_settings = $db->query("SELECT * FROM pengaturan WHERE id = 1 LIMIT 1");
    $settings = $query_settings->fetch();
    
    $api_key = trim($settings['wa_api_key'] ?? '');
    $api_url = trim($settings['wa_api_url'] ?? 'https://api.sidobe.com/wa/v1/send-message');
    
    if (empty($api_key)) {
        return ['success' => false, 'message' => 'Pengaturan API WhatsApp belum diatur'];
    }
    
    $api_data = ['phone' => $phone, 'message' => $message];
    
    try {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $api_url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'X-Secret-Key: ' . $api_key]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($api_data));
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);
        
        $query_log = $db->prepare("INSERT INTO wa_notifikasi_log (santri_id, nomor_tujuan, pesan, status, response, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
        
        $status = 'failed';
        $error_msg = '';
        
        if ($curl_error) {
            $error_msg = "CURL Error: " . $curl_error;
        } elseif ($response) {
            $response_data = json_decode($response, true);
            if ($http_code == 200 || $http_code == 201) {
                if ((isset($response_data['is_success']) && $response_data['is_success'] === true) ||
                    (isset($response_data['success']) && $response_data['success'] === true) ||
                    (isset($response_data['status']) && $response_data['status'] === 'success')) {
                    $status = 'success';
                } else {
                    $error_msg = "Response format tidak dikenali";
                }
            } elseif ($http_code == 401) {
                $error_msg = "Error 401 Unauthorized: API Key tidak valid";
            } else {
                $error_msg = "Error HTTP $http_code";
            }
        } else {
            $error_msg = "No response from server";
        }
        
        $query_log->execute([$santri_id, $phone, substr($message, 0, 500), $status, $response . ($error_msg ? "\n\nError: " . $error_msg : '')]);
        
        return ($status == 'success') ? ['success' => true, 'message' => 'Notifikasi berhasil dikirim'] : ['success' => false, 'message' => $error_msg ?: 'Gagal mengirim notifikasi'];
        
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Error sistem: ' . $e->getMessage()];
    }
}

// Tentukan URL redirect
$redirect_url = isset($_SERVER['HTTP_REFERER']) ? basename($_SERVER['HTTP_REFERER']) : 'setoran.php';
if (strpos($redirect_url, 'santri_detail') !== false) {
    $redirect_url = 'santri_detail.php';
} else {
    $redirect_url = 'setoran.php';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes, viewport-fit=cover">
    <title>Tambah Setoran - Sistem Hafalan Quran</title>
    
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
        .btn-secondary { background: var(--gray); color: white; }
        .btn-secondary:hover { background: #475569; }
        
        /* Back Button */
        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            font-weight: 500;
            font-size: 13px;
        }
        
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
        
        /* Alert */
        .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; }
        .alert-success { background: rgba(16,185,129,0.1); color: var(--success); border-left: 4px solid var(--success); }
        .alert-danger { background: rgba(230,57,70,0.1); color: var(--danger); border-left: 4px solid var(--danger); }
        
        /* Form */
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
        
        /* Row/Col */
        .row { display: flex; flex-wrap: wrap; margin: 0 -8px; }
        .col { padding: 0 8px; flex: 1; min-width: 150px; }
        
        /* Santri Info */
        .santri-info {
            background: #f8fafc;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
            border: 1px solid var(--light-gray);
        }
        .santri-info h5 { font-size: 13px; font-weight: 600; margin-bottom: 10px; color: var(--primary); }
        .santri-details { display: flex; flex-wrap: wrap; gap: 15px; }
        .santri-item { display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--gray); }
        .santri-item i { color: var(--primary); width: 16px; }
        .santri-item strong { color: var(--dark); font-weight: 600; }
        
        /* Checkbox */
        .form-check { display: flex; align-items: center; gap: 8px; }
        .form-check-input { width: 16px; height: 16px; margin: 0; cursor: pointer; }
        .form-check-label { font-size: 13px; font-weight: 500; cursor: pointer; }
        
        /* Action Buttons */
        .action-buttons { display: flex; gap: 12px; margin-top: 20px; flex-wrap: wrap; }
        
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
            .sidebar { transform: translateX(-100%); transition: transform 0.3s ease; }
            .sidebar.active { transform: translateX(0); }
            .main-content { margin-left: 0; padding: 70px 16px 16px; }
        }
        
        @media (max-width: 768px) {
            .dashboard-header { flex-direction: column; align-items: flex-start; }
            .header-actions { width: 100%; justify-content: flex-start; }
            .row { flex-direction: column; }
            .col { margin-bottom: 12px; }
            .santri-details { flex-direction: column; gap: 8px; }
            .action-buttons { flex-direction: column; }
            .action-buttons .btn { width: 100%; justify-content: center; }
        }
        
        @media (max-width: 576px) {
            .main-content { padding: 70px 12px 12px; }
        }
        
        /* Text Muted */
        .text-muted { color: var(--gray); font-size: 11px; margin-top: 4px; display: block; }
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
                <div class="nav-item"><a href="setoran.php" class="nav-link active"><i class="fas fa-book-quran nav-icon"></i> Setoran Hafalan</a></div>
                <div class="nav-item"><a href="target.php" class="nav-link"><i class="fas fa-bullseye nav-icon"></i> Target Hafalan</a></div>
                <div class="nav-item"><a href="laporan.php" class="nav-link"><i class="fas fa-chart-bar nav-icon"></i> Laporan</a></div>
                <div class="nav-item"><a href="profile.php" class="nav-link"><i class="fas fa-user-cog nav-icon"></i> Profile</a></div>
            </nav>
        </aside>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Header -->
            <div class="dashboard-header">
                <div class="header-title">
                    <h1>Tambah Setoran Hafalan</h1>
                    <p>Catat setoran hafalan santri baru</p>
                </div>
                <div class="header-actions">
                    <a href="<?php echo $redirect_url == 'santri_detail.php' && $santri_id_param ? 'santri_detail.php?id=' . $santri_id_param : 'setoran.php'; ?>" class="back-btn btn btn-outline">
                        <i class="fas fa-arrow-left"></i> Kembali
                    </a>
                    <a href="../auth/logout.php" class="btn btn-outline" onclick="return confirm('Yakin ingin keluar?')">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
            
            <!-- Message Alert -->
            <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <i class="fas fa-<?php echo $message_type == 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i> <?php echo $message; ?>
            </div>
            <?php endif; ?>
            
            <!-- Add Form -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-plus-circle"></i> Form Tambah Setoran Hafalan</h3>
                </div>
                <div class="card-body">
                    <!-- Informasi Santri (jika dipilih dari detail) -->
                    <?php if ($selected_santri): ?>
                    <div class="santri-info">
                        <h5><i class="fas fa-user-graduate"></i> Santri yang akan disetor</h5>
                        <div class="santri-details">
                            <div class="santri-item"><i class="fas fa-user"></i> <span>Nama: <strong><?php echo htmlspecialchars($selected_santri['nama_lengkap']); ?></strong></span></div>
                            <div class="santri-item"><i class="fas fa-id-card"></i> <span>NIS: <strong><?php echo $selected_santri['nis']; ?></strong></span></div>
                            <div class="santri-item"><i class="fas fa-school"></i> <span>Kelas: <strong><?php echo $selected_santri['kelas'] ?: '-'; ?></strong></span></div>
                            <div class="santri-item"><i class="fas fa-user-friends"></i> <span>Wali: <strong><?php echo htmlspecialchars($selected_santri['wali_murid'] ?? '-'); ?></strong></span></div>
                            <div class="santri-item"><i class="fas fa-phone"></i> <span>Telp Wali: <strong><?php echo $selected_santri['telepon_wali'] ?? '-'; ?></strong></span></div>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Form -->
                    <form method="POST" action="" id="addSetoranForm">
                        <input type="hidden" name="action" value="add_setoran">
                        <input type="hidden" name="redirect_url" value="<?php echo $redirect_url; ?>">
                        
                        <div class="row">
                            <div class="col">
                                <div class="form-group">
                                    <label class="form-label required">Santri</label>
                                    <select class="form-select" name="santri_id" required <?php echo $selected_santri ? 'disabled' : ''; ?>>
                                        <option value="">Pilih Santri</option>
                                        <?php foreach ($santri_list as $santri): ?>
                                            <option value="<?php echo $santri['id']; ?>" <?php echo ($selected_santri && $selected_santri['id'] == $santri['id']) ? 'selected' : ''; ?>>
                                                <?php echo $santri['nama_lengkap']; ?> (<?php echo $santri['nis']; ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if ($selected_santri): ?>
                                    <input type="hidden" name="santri_id" value="<?php echo $selected_santri['id']; ?>">
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="col">
                                <div class="form-group">
                                    <label class="form-label required">Tanggal Setor</label>
                                    <input type="date" class="form-control" name="tanggal_setor" value="<?php echo date('Y-m-d'); ?>" required>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col">
                                <div class="form-group">
                                    <label class="form-label required">Surat</label>
                                    <select class="form-select" name="surat" required>
                                        <option value="">Pilih Surat</option>
                                        <?php foreach ($surat_list as $surat): ?>
                                            <option value="<?php echo $surat; ?>"><?php echo $surat; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col">
                                <div class="form-group">
                                    <label class="form-label">Juz</label>
                                    <input type="number" class="form-control" name="juz" min="1" max="30" placeholder="Contoh: 1">
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col">
                                <div class="form-group">
                                    <label class="form-label">Ayat Awal</label>
                                    <input type="number" class="form-control" name="ayat_awal" min="1" value="1" placeholder="1">
                                </div>
                            </div>
                            <div class="col">
                                <div class="form-group">
                                    <label class="form-label">Ayat Akhir</label>
                                    <input type="number" class="form-control" name="ayat_akhir" min="1" value="1" placeholder="1">
                                </div>
                            </div>
                            <div class="col">
                                <div class="form-group">
                                    <label class="form-label required">Nilai</label>
                                    <input type="number" class="form-control" name="nilai" min="0" max="100" step="0.1" required>
                                    <small class="text-muted">Nilai antara 0-100</small>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="kirim_wa" id="kirim_wa">
                                <label class="form-check-label" for="kirim_wa">Kirim notifikasi ke WhatsApp wali murid</label>
                            </div>
                            <small class="text-muted">Notifikasi akan dikirim setelah setoran disimpan</small>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Catatan</label>
                            <textarea class="form-control" name="catatan" rows="4" placeholder="Masukkan catatan atau evaluasi hafalan..."></textarea>
                        </div>
                        
                        <div class="action-buttons">
                            <a href="<?php echo $redirect_url == 'santri_detail.php' && $santri_id_param ? 'santri_detail.php?id=' . $santri_id_param : 'setoran.php'; ?>" class="btn btn-outline"><i class="fas fa-times"></i> Batal</a>
                            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Simpan Setoran</button>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>
    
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
        
        // Form validation
        document.getElementById('addSetoranForm').addEventListener('submit', function(e) {
            const nilai = document.querySelector('input[name="nilai"]').value;
            const ayatAwal = document.querySelector('input[name="ayat_awal"]').value;
            const ayatAkhir = document.querySelector('input[name="ayat_akhir"]').value;
            
            if (nilai < 0 || nilai > 100) {
                e.preventDefault();
                alert('Nilai harus antara 0-100');
                return false;
            }
            
            if (parseInt(ayatAkhir) < parseInt(ayatAwal) && ayatAkhir > 0 && ayatAwal > 0) {
                e.preventDefault();
                alert('Ayat akhir harus lebih besar atau sama dengan ayat awal');
                return false;
            }
            
            return true;
        });
        
        // Real-time validation for nilai
        document.querySelector('input[name="nilai"]').addEventListener('input', function() {
            const nilai = this.value;
            if (nilai < 0 || nilai > 100) {
                this.style.borderColor = '#e63946';
            } else {
                this.style.borderColor = '';
            }
        });
        
        // Auto-adjust ayat akhir if less than ayat awal
        document.querySelector('input[name="ayat_awal"]').addEventListener('input', function() {
            const ayatAwal = parseInt(this.value) || 0;
            const ayatAkhirInput = document.querySelector('input[name="ayat_akhir"]');
            const ayatAkhir = parseInt(ayatAkhirInput.value) || 0;
            
            if (ayatAwal > ayatAkhir && ayatAkhir > 0) {
                ayatAkhirInput.value = ayatAwal;
            }
        });
        
        // Clear validation on click
        document.querySelectorAll('.form-control, .form-select').forEach(input => {
            input.addEventListener('click', function() {
                this.style.borderColor = '';
            });
        });
    </script>
</body>
</html>