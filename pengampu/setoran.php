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

// Ambil data ustadz
$query = $db->prepare("SELECT * FROM ustadz WHERE user_id = ?");
$query->execute([$_SESSION['user_id']]);
$ustadz = $query->fetch();

if (!$ustadz) {
    header("Location: setoran.php");
    exit();
}

// Handle form actions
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
    
    // Validasi
    $errors = [];
    if (empty($santri_id)) $errors[] = "Santri harus dipilih";
    if (empty($surat)) $errors[] = "Surat harus diisi";
    if (empty($nilai)) $errors[] = "Nilai harus diisi";
    if (!is_numeric($nilai) || $nilai < 0 || $nilai > 100) $errors[] = "Nilai harus antara 0-100";
    
    if (empty($errors)) {
        try {
            $query_insert = $db->prepare("
                INSERT INTO setoran_hafalan 
                (santri_id, ustadz_id, surat, ayat_awal, ayat_akhir, juz, nilai, catatan, tanggal_setor, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $success = $query_insert->execute([
                $santri_id, $ustadz['id'], $surat, $ayat_awal, $ayat_akhir,
                $juz, $nilai, $catatan, $tanggal_setor
            ]);
            
            if ($success) {
                $setoran_id = $db->lastInsertId();
                
                if ($kirim_wa) {
                    $wa_sent = sendWhatsAppNotification($santri_id, $surat, $ayat_awal, $ayat_akhir, $juz, $nilai, $catatan, $tanggal_setor, $ustadz['id']);
                    if ($wa_sent['success']) {
                        $message .= " Notifikasi WA berhasil dikirim ke wali murid.";
                    } else {
                        $message .= " Gagal mengirim notifikasi WA: " . $wa_sent['message'];
                    }
                }
                
                $message = "Setoran hafalan berhasil ditambahkan!" . $message;
                $message_type = "success";
                $_POST = [];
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

// Handle delete setoran
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $setoran_id = $_GET['delete'];
    
    $query_delete = $db->prepare("DELETE FROM setoran_hafalan WHERE id = ? AND ustadz_id = ?");
    $success = $query_delete->execute([$setoran_id, $ustadz['id']]);
    
    if ($success) {
        $message = "Setoran hafalan berhasil dihapus!";
        $message_type = "success";
    } else {
        $message = "Gagal menghapus setoran hafalan";
        $message_type = "danger";
    }
}

// Handle filter
$search = isset($_GET['search']) ? $_GET['search'] : '';
$filter_bulan = isset($_GET['bulan']) ? $_GET['bulan'] : date('Y-m');
$filter_santri = isset($_GET['santri']) ? $_GET['santri'] : '';

// Build query dengan filter
$sql = "SELECT sh.*, s.nama_lengkap as nama_santri, s.nis, s.kelas, s.telepon_wali
        FROM setoran_hafalan sh
        LEFT JOIN santri s ON sh.santri_id = s.id
        WHERE sh.ustadz_id = ?";
        
$params = [$ustadz['id']];

if (!empty($search)) {
    $sql .= " AND (sh.surat LIKE ? OR s.nama_lengkap LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($filter_bulan)) {
    $sql .= " AND DATE_FORMAT(sh.tanggal_setor, '%Y-%m') = ?";
    $params[] = $filter_bulan;
}

if (!empty($filter_santri) && $filter_santri != 'all') {
    $sql .= " AND sh.santri_id = ?";
    $params[] = $filter_santri;
}

$sql .= " ORDER BY sh.tanggal_setor DESC, sh.created_at DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$setoran_list = $stmt->fetchAll();

// Ambil daftar santri untuk filter
$query_santri_filter = $db->prepare("
    SELECT DISTINCT s.id, s.nama_lengkap 
    FROM setoran_hafalan sh
    LEFT JOIN santri s ON sh.santri_id = s.id
    WHERE sh.ustadz_id = ?
    ORDER BY s.nama_lengkap ASC
");
$query_santri_filter->execute([$ustadz['id']]);
$santri_filter = $query_santri_filter->fetchAll();

// Ambil daftar santri untuk form tambah
$query_santri_list = $db->prepare("
    SELECT s.* FROM santri s 
    LEFT JOIN kelas k ON s.kelas = k.nama_kelas 
    WHERE (k.ustadz_id = ? OR s.status = 'aktif') AND s.status = 'aktif'
    ORDER BY s.nama_lengkap ASC
");
$query_santri_list->execute([$ustadz['id']]);
$santri_list = $query_santri_list->fetchAll();

// Hitung statistik
$total_setoran = count($setoran_list);
$excellent_count = 0;
$good_count = 0;
$average_count = 0;

foreach ($setoran_list as $setoran) {
    if ($setoran['nilai'] >= 90) $excellent_count++;
    elseif ($setoran['nilai'] >= 80) $good_count++;
    elseif ($setoran['nilai'] >= 70) $average_count++;
}

// Generate bulan options
$bulan_options = [];
for ($i = -6; $i <= 0; $i++) {
    $date = strtotime($i . " months");
    $bulan_options[date('Y-m', $date)] = date('F Y', $date);
}
$bulan_options = array_reverse($bulan_options, true);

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
    
    $phone = preg_replace('/[^0-9]/', '', $santri_data['telepon_wali']);
    if (substr($phone, 0, 1) == '0') $phone = '62' . substr($phone, 1);
    if (substr($phone, 0, 2) != '62') $phone = '62' . $phone;
    $phone = '+' . $phone;
    
    if ($nilai >= 90) { $kategori = "Sangat Baik 🎉"; $emoji = "⭐"; }
    elseif ($nilai >= 80) { $kategori = "Baik 👍"; $emoji = "✅"; }
    elseif ($nilai >= 70) { $kategori = "Cukup 👌"; $emoji = "📘"; }
    else { $kategori = "Perlu Bimbingan 📝"; $emoji = "⚠️"; }
    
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
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes, viewport-fit=cover">
    <title>Setoran Hafalan - Sistem Hafalan Quran</title>
    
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
        .btn-success { background: var(--success); color: white; }
        .btn-success:hover { background: #059669; }
        .btn-outline { background: transparent; border: 1px solid var(--danger); color: var(--danger); }
        .btn-outline:hover { background: rgba(230,57,70,0.1); }
        .btn-sm { padding: 4px 10px; font-size: 12px; }
        
        /* Filter Bar */
        .filter-bar {
            background: white;
            border-radius: var(--border-radius);
            padding: 16px 20px;
            margin-bottom: 20px;
        }
        .filter-group { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 12px; }
        .filter-select {
            padding: 8px 12px;
            border: 1px solid var(--light-gray);
            border-radius: 8px;
            font-size: 13px;
            flex: 1;
            min-width: 120px;
        }
        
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
        
        /* Table dengan Garis Pemisah */
        .table-wrapper { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { border: 1px solid #ddd; padding: 10px 12px; text-align: left; vertical-align: middle; }
        th { background: #f8fafc; font-weight: 600; }
        tr:hover { background: #f8fafc; }
        
        /* Badges */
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
        
        /* Action Buttons */
        .action-btns { display: flex; gap: 6px; flex-wrap: wrap; }
        .action-btn {
            width: 32px; height: 32px; border-radius: 6px;
            display: flex; align-items: center; justify-content: center;
            border: 1px solid var(--light-gray);
            background: white;
            cursor: pointer;
            color: var(--gray);
            text-decoration: none;
        }
        .action-btn:hover { border-color: var(--primary); color: var(--primary); }
        
        /* Santri Info */
        .santri-info { display: flex; align-items: center; gap: 10px; }
        .santri-avatar {
            width: 36px; height: 36px; border-radius: 50%;
            background: var(--primary); color: white;
            display: flex; align-items: center; justify-content: center;
            font-weight: 600; font-size: 14px;
            flex-shrink: 0;
        }
        .santri-details .name { font-weight: 600; margin-bottom: 2px; }
        .santri-details .info { font-size: 11px; color: var(--gray); }
        
        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 2000;
            align-items: center;
            justify-content: center;
        }
        .modal.show {
            display: flex;
        }
        .modal-container {
            background: white;
            border-radius: var(--border-radius);
            width: 90%;
            max-width: 600px;
            max-height: 90vh;
            overflow-y: auto;
        }
        .modal-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            padding: 16px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .modal-title { font-size: 18px; font-weight: 600; margin: 0; }
        .modal-close { background: none; border: none; color: white; font-size: 20px; cursor: pointer; }
        .modal-body { padding: 20px; }
        .modal-footer {
            padding: 16px 20px;
            border-top: 1px solid var(--light-gray);
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        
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
        
        .row { display: flex; flex-wrap: wrap; margin: 0 -8px; }
        .col { padding: 0 8px; flex: 1; min-width: 150px; }
        
        /* Alert */
        .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; }
        .alert-success { background: rgba(16,185,129,0.1); color: var(--success); border-left: 4px solid var(--success); }
        .alert-danger { background: rgba(230,57,70,0.1); color: var(--danger); border-left: 4px solid var(--danger); }
        
        /* Empty State */
        .empty-state { text-align: center; padding: 40px; color: var(--gray); }
        .empty-state i { font-size: 48px; margin-bottom: 12px; opacity: 0.5; }
        .text-center { text-align: center; }
        .text-muted { color: var(--gray); }
        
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
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
        }
        
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .dashboard-header { flex-direction: column; align-items: flex-start; }
            .header-actions { width: 100%; justify-content: flex-start; }
            .filter-group { flex-direction: column; }
            .filter-select { width: 100%; }
            .row { flex-direction: column; }
            .col { margin-bottom: 12px; }
            .action-btns { flex-direction: row; }
            .card-header { flex-direction: column; align-items: flex-start; }
            th:nth-child(3), td:nth-child(3),
            th:nth-child(6), td:nth-child(6) { display: none; }
        }
        
        @media (max-width: 576px) {
            .stats-grid { grid-template-columns: 1fr; }
            .modal-container { width: 95%; }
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
                    <h1>Setoran Hafalan</h1>
                    <p>Kelola setoran hafalan santri yang Anda bimbing</p>
                </div>
                <div class="header-actions">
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
            
            <!-- Stats -->
            <div class="stats-grid">
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-book"></i></div><div class="stat-number"><?php echo $total_setoran; ?></div><div class="stat-label">Total Setoran</div></div>
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-star"></i></div><div class="stat-number"><?php echo $excellent_count; ?></div><div class="stat-label">Nilai ≥ 90</div></div>
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-thumbs-up"></i></div><div class="stat-number"><?php echo $good_count; ?></div><div class="stat-label">Nilai 80-89</div></div>
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-chart-line"></i></div><div class="stat-number"><?php echo $average_count; ?></div><div class="stat-label">Nilai 70-79</div></div>
            </div>
            
            <!-- Filter -->
            <div class="card">
                <div class="card-header"><h3 class="card-title"><i class="fas fa-filter"></i> Filter Setoran</h3></div>
                <div class="card-body">
                    <form method="GET" action="">
                        <div class="row">
                            <div class="col">
                                <input type="text" class="form-control" name="search" placeholder="Cari nama santri atau surat..." value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <div class="col">
                                <select class="form-select" name="bulan">
                                    <?php foreach ($bulan_options as $value => $label): ?>
                                        <option value="<?php echo $value; ?>" <?php echo $filter_bulan == $value ? 'selected' : ''; ?>><?php echo $label; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col">
                                <select class="form-select" name="santri">
                                    <option value="all">Semua Santri</option>
                                    <?php foreach ($santri_filter as $santri): ?>
                                        <option value="<?php echo $santri['id']; ?>" <?php echo $filter_santri == $santri['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($santri['nama_lengkap']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col">
                                <div class="filter-group" style="margin-top: 0;">
                                    <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Filter</button>
                                    <a href="setoran.php" class="btn btn-outline"><i class="fas fa-redo"></i> Reset</a>
                                    <button type="button" class="btn btn-success" onclick="openModal()"><i class="fas fa-plus"></i> Tambah</button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Data Table -->
            <div class="card">
                <div class="card-header"><h3 class="card-title"><i class="fas fa-list"></i> Daftar Setoran Hafalan <span class="badge badge-primary" style="margin-left: 10px;"><?php echo $total_setoran; ?> Setoran</span></h3></div>
                <div class="card-body">
                    <?php if ($total_setoran > 0): ?>
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr><th>No</th><th>Santri</th><th>Surat</th><th>Nilai</th><th>Tanggal</th><th>Aksi</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($setoran_list as $index => $setoran): 
                                    $nilai = $setoran['nilai'];
                                    if ($nilai >= 90) $nilaiClass = 'badge-success';
                                    elseif ($nilai >= 80) $nilaiClass = 'badge-primary';
                                    elseif ($nilai >= 70) $nilaiClass = 'badge-warning';
                                    else $nilaiClass = 'badge-danger';
                                ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td>
                                        <div class="santri-info">
                                            <div class="santri-avatar"><?php echo strtoupper(substr($setoran['nama_santri'], 0, 1)); ?></div>
                                            <div class="santri-details">
                                                <div class="name"><?php echo htmlspecialchars($setoran['nama_santri']); ?></div>
                                                <div class="info">NIS: <?php echo $setoran['nis']; ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($setoran['surat']); ?></strong><br>
                                        <small class="text-muted">Ayat <?php echo $setoran['ayat_awal']; ?>-<?php echo $setoran['ayat_akhir']; ?></small>
                                    </td>
                                    <td><span class="badge <?php echo $nilaiClass; ?>"><?php echo $nilai; ?></span></td>
                                    <td><?php echo date('d/m/Y', strtotime($setoran['tanggal_setor'])); ?><br><small class="text-muted"><?php echo date('H:i', strtotime($setoran['created_at'])); ?></small></td>
                                    <td>
                                        <div class="action-btns">
                                            <a href="setoran_edit.php?id=<?php echo $setoran['id']; ?>" class="action-btn" title="Edit"><i class="fas fa-edit"></i></a>
                                            <a href="?delete=<?php echo $setoran['id']; ?>" class="action-btn" title="Hapus" onclick="return confirm('Yakin ingin menghapus setoran ini?')"><i class="fas fa-trash"></i></a>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-inbox"></i>
                        <p>Belum ada data setoran hafalan</p>
                        <button class="btn btn-primary" onclick="openModal()">Tambah Setoran</button>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
    
    <!-- Modal Tambah -->
    <div id="modalTambah" class="modal">
        <div class="modal-container">
            <div class="modal-header">
                <h3 class="modal-title"><i class="fas fa-plus-circle"></i> Tambah Setoran Hafalan</h3>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <form method="POST" action="" id="formTambah">
                <input type="hidden" name="action" value="add_setoran">
                <div class="modal-body">
                    <div class="row">
                        <div class="col">
                            <div class="form-group">
                                <label class="form-label required">Santri</label>
                                <select name="santri_id" class="form-select" required>
                                    <option value="">Pilih Santri</option>
                                    <?php foreach ($santri_list as $santri): ?>
                                        <option value="<?php echo $santri['id']; ?>"><?php echo htmlspecialchars($santri['nama_lengkap'] . ' (' . $santri['nis'] . ')'); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col">
                            <div class="form-group">
                                <label class="form-label required">Tanggal Setor</label>
                                <input type="date" name="tanggal_setor" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col">
                            <div class="form-group">
                                <label class="form-label required">Surat</label>
                                <select name="surat" class="form-select" required>
                                    <option value="">Pilih Surat</option>
                                    <?php foreach ($surat_list as $surat): ?>
                                        <option value="<?php echo htmlspecialchars($surat); ?>"><?php echo htmlspecialchars($surat); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col">
                            <div class="form-group">
                                <label class="form-label">Juz</label>
                                <input type="number" name="juz" class="form-control" min="1" max="30" placeholder="Juz">
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col">
                            <div class="form-group">
                                <label class="form-label">Ayat Awal</label>
                                <input type="number" name="ayat_awal" class="form-control" min="1" value="1">
                            </div>
                        </div>
                        <div class="col">
                            <div class="form-group">
                                <label class="form-label">Ayat Akhir</label>
                                <input type="number" name="ayat_akhir" class="form-control" min="1" value="1">
                            </div>
                        </div>
                        <div class="col">
                            <div class="form-group">
                                <label class="form-label required">Nilai</label>
                                <input type="number" name="nilai" class="form-control" min="0" max="100" step="0.1" required>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="kirim_wa" id="kirim_wa">
                            <label class="form-check-label" for="kirim_wa">Kirim notifikasi ke WhatsApp wali murid</label>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Catatan</label>
                        <textarea name="catatan" class="form-control" rows="3" placeholder="Catatan evaluasi hafalan..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal()">Batal</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button>
                </div>
            </form>
        </div>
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
        
        function openModal() {
            document.getElementById('modalTambah').classList.add('show');
            document.getElementById('formTambah').reset();
            document.querySelector('input[name="tanggal_setor"]').value = new Date().toISOString().split('T')[0];
            document.body.style.overflow = 'hidden';
        }
        
        function closeModal() {
            document.getElementById('modalTambah').classList.remove('show');
            document.body.style.overflow = 'auto';
        }
        
        // Close modal when clicking outside
        document.getElementById('modalTambah').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });
        
        document.getElementById('formTambah')?.addEventListener('submit', function(e) {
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
    </script>
</body>
</html>