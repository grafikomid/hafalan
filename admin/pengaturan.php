<?php
// hafalan/admin/pengaturan.php
session_start();

// Cek session dan role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

// Include konfigurasi database
require_once '../config/database.php';

// Set judul halaman
$page_title = "Pengaturan Sistem";

// Waktu salam
$hour = date('H');
if ($hour < 11) {
    $greeting = 'Selamat Pagi';
} elseif ($hour < 15) {
    $greeting = 'Selamat Siang';
} elseif ($hour < 19) {
    $greeting = 'Selamat Sore';
} else {
    $greeting = 'Selamat Malam';
}

// Inisialisasi database
$database = new Database();
$db = $database->getConnection();

if (!$db) {
    die("Error: Tidak dapat terhubung ke database. Periksa konfigurasi database.");
}

// Ambil data pengaturan
$pengaturan = [];
$success_message = '';
$error_message = '';

try {
    $query = "SELECT * FROM pengaturan LIMIT 1";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $pengaturan = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Jika tidak ada data, buat data default
    if (!$pengaturan) {
        $pengaturan = [
            'id' => null,
            'nama_madrasah' => 'Madrasah Al-Quran',
            'alamat' => 'Jl. Pendidikan No. 123, Kota Madani',
            'telepon' => '(021) 1234-5678',
            'email' => 'info@madrasahquran.id',
            'website' => 'www.madrasahquran.id',
            'tahun_ajaran' => date('Y') . '/' . (date('Y') + 1),
            'logo' => '',
            'kepala_madrasah' => 'Dr. Ahmad Syafii, M.Ag',
            'nip_kepala' => '196712312345678901',
            'deskripsi' => 'Madrasah Tahfidz Al-Quran terbaik dengan sistem pembelajaran modern dan berbasis teknologi.',
            'wa_api_key' => '',
            'wa_api_url' => 'https://api.sidobe.com/wa/v1/send-message',
            'wa_default_number' => '',
            'sidobe_device_id' => '',
            'sidobe_sender_name' => 'Madrasah Al-Quran'
        ];
    } else {
        // Pastikan field SIDOBE ada
        if (!isset($pengaturan['sidobe_device_id'])) {
            $pengaturan['sidobe_device_id'] = '';
        }
        if (!isset($pengaturan['sidobe_sender_name'])) {
            $pengaturan['sidobe_sender_name'] = $pengaturan['nama_madrasah'] ?? 'Madrasah Al-Quran';
        }
        
        // Set default Sidobe URL jika kosong
        if (empty($pengaturan['wa_api_url'])) {
            $pengaturan['wa_api_url'] = 'https://api.sidobe.com/wa/v1/send-message';
        }
    }
} catch (Exception $e) {
    $error_message = "Database error: " . $e->getMessage();
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Update profil madrasah
    if (isset($_POST['update_profil'])) {
        try {
            $nama_madrasah = trim($_POST['nama_madrasah']);
            $alamat = trim($_POST['alamat']);
            $telepon = trim($_POST['telepon']);
            $email = trim($_POST['email']);
            $website = trim($_POST['website']);
            $tahun_ajaran = trim($_POST['tahun_ajaran']);
            $kepala_madrasah = trim($_POST['kepala_madrasah']);
            $nip_kepala = trim($_POST['nip_kepala']);
            $deskripsi = trim($_POST['deskripsi']);
            
            // Handle logo upload
            $logo = $pengaturan['logo'] ?? '';
            if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = dirname(__DIR__) . '/uploads/logo/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $file_name = basename($_FILES['logo']['name']);
                $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                $allowed_ext = ['jpg', 'jpeg', 'png', 'gif', 'svg'];
                
                if (in_array($file_ext, $allowed_ext)) {
                    $new_file_name = 'logo_' . time() . '.' . $file_ext;
                    $target_file = $upload_dir . $new_file_name;
                    
                    if (move_uploaded_file($_FILES['logo']['tmp_name'], $target_file)) {
                        // Hapus logo lama jika ada
                        if ($logo && file_exists(dirname(__DIR__) . '/' . $logo)) {
                            unlink(dirname(__DIR__) . '/' . $logo);
                        }
                        $logo = 'uploads/logo/' . $new_file_name;
                    }
                }
            }
            
            // Update data pengaturan
            if ($pengaturan['id']) {
                $query = "UPDATE pengaturan SET 
                          nama_madrasah = :nama_madrasah,
                          alamat = :alamat,
                          telepon = :telepon,
                          email = :email,
                          website = :website,
                          tahun_ajaran = :tahun_ajaran,
                          logo = :logo,
                          kepala_madrasah = :kepala_madrasah,
                          nip_kepala = :nip_kepala,
                          deskripsi = :deskripsi,
                          updated_at = NOW()
                          WHERE id = :id";
                
                $stmt = $db->prepare($query);
                $stmt->execute([
                    ':nama_madrasah' => $nama_madrasah,
                    ':alamat' => $alamat,
                    ':telepon' => $telepon,
                    ':email' => $email,
                    ':website' => $website,
                    ':tahun_ajaran' => $tahun_ajaran,
                    ':logo' => $logo,
                    ':kepala_madrasah' => $kepala_madrasah,
                    ':nip_kepala' => $nip_kepala,
                    ':deskripsi' => $deskripsi,
                    ':id' => $pengaturan['id']
                ]);
            } else {
                $query = "INSERT INTO pengaturan 
                          (nama_madrasah, alamat, telepon, email, website, 
                           tahun_ajaran, logo, kepala_madrasah, nip_kepala, deskripsi, created_at) 
                          VALUES 
                          (:nama_madrasah, :alamat, :telepon, :email, :website, 
                           :tahun_ajaran, :logo, :kepala_madrasah, :nip_kepala, :deskripsi, NOW())";
                
                $stmt = $db->prepare($query);
                $stmt->execute([
                    ':nama_madrasah' => $nama_madrasah,
                    ':alamat' => $alamat,
                    ':telepon' => $telepon,
                    ':email' => $email,
                    ':website' => $website,
                    ':tahun_ajaran' => $tahun_ajaran,
                    ':logo' => $logo,
                    ':kepala_madrasah' => $kepala_madrasah,
                    ':nip_kepala' => $nip_kepala,
                    ':deskripsi' => $deskripsi
                ]);
            }
            
            $success_message = "Profil madrasah berhasil diperbarui!";
            
            // Refresh data
            $query = "SELECT * FROM pengaturan LIMIT 1";
            $stmt = $db->prepare($query);
            $stmt->execute();
            $pengaturan = $stmt->fetch(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            $error_message = "Error: " . $e->getMessage();
        }
    }
    
    // Update WhatsApp API settings
    if (isset($_POST['update_wa_api'])) {
        try {
            $wa_api_key = trim($_POST['wa_api_key']);
            $wa_api_url = trim($_POST['wa_api_url']);
            $wa_default_number = trim($_POST['wa_default_number']);
            $sidobe_device_id = trim($_POST['sidobe_device_id'] ?? '');
            $sidobe_sender_name = trim($_POST['sidobe_sender_name'] ?? '');
            
            if ($pengaturan['id']) {
                $query = "UPDATE pengaturan SET 
                          wa_api_key = :wa_api_key,
                          wa_api_url = :wa_api_url,
                          wa_default_number = :wa_default_number,
                          sidobe_device_id = :sidobe_device_id,
                          sidobe_sender_name = :sidobe_sender_name,
                          updated_at = NOW()
                          WHERE id = :id";
                
                $stmt = $db->prepare($query);
                $stmt->execute([
                    ':wa_api_key' => $wa_api_key,
                    ':wa_api_url' => $wa_api_url,
                    ':wa_default_number' => $wa_default_number,
                    ':sidobe_device_id' => $sidobe_device_id,
                    ':sidobe_sender_name' => $sidobe_sender_name,
                    ':id' => $pengaturan['id']
                ]);
                
                $success_message = "Pengaturan Sidobe WhatsApp API berhasil diperbarui!";
                
                // Refresh data
                $query = "SELECT * FROM pengaturan LIMIT 1";
                $stmt = $db->prepare($query);
                $stmt->execute();
                $pengaturan = $stmt->fetch(PDO::FETCH_ASSOC);
            }
            
        } catch (Exception $e) {
            $error_message = "Error: " . $e->getMessage();
        }
    }
    
    // Test WhatsApp API
    if (isset($_POST['test_wa_api'])) {
        try {
            $test_number = trim($_POST['test_number']);
            $test_message = trim($_POST['test_message']);
            
            if (empty($test_number) || empty($test_message)) {
                $error_message = "Nomor dan pesan test harus diisi!";
            } elseif (empty($pengaturan['wa_api_key'])) {
                $error_message = "API Key WhatsApp harus diisi terlebih dahulu!";
            } else {
                $api_url = 'https://api.sidobe.com/wa/v1/send-message';
                $api_key = $pengaturan['wa_api_key'];
                
                // Format nomor
                $test_number = preg_replace('/[^0-9]/', '', $test_number);
                if (substr($test_number, 0, 1) === '0') {
                    $test_number = '62' . substr($test_number, 1);
                } elseif (substr($test_number, 0, 2) !== '62') {
                    $test_number = '62' . $test_number;
                }
                $test_number = '+' . $test_number;
                
                $data = [
                    'phone' => $test_number,
                    'message' => $test_message
                ];
                
                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $api_url);
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    'Content-Type: application/json',
                    'X-Secret-Key: ' . $api_key
                ]);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
                curl_setopt($ch, CURLOPT_TIMEOUT, 15);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
                
                $response = curl_exec($ch);
                $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $curl_error = curl_error($ch);
                curl_close($ch);
                
                if ($curl_error) {
                    $error_message = "❌ Gagal terhubung ke server SIDOBE: " . $curl_error;
                } elseif ($response) {
                    $response_data = json_decode($response, true);
                    
                    if ($http_code == 200 || $http_code == 201) {
                        if (isset($response_data['is_success']) && $response_data['is_success'] === true) {
                            $success_message = "✅ Pesan test berhasil dikirim ke " . $test_number . "!";
                        } elseif (isset($response_data['success']) && $response_data['success'] === true) {
                            $success_message = "✅ Pesan test berhasil dikirim ke " . $test_number . "!";
                        } elseif (isset($response_data['status']) && $response_data['status'] === 'success') {
                            $success_message = "✅ Pesan test berhasil dikirim ke " . $test_number . "!";
                        } else {
                            $error_message = "❌ Response tidak dikenali dari server SIDOBE.<br>HTTP Code: $http_code";
                        }
                    } elseif ($http_code == 401) {
                        $error_message = "❌ Error 401 Unauthorized: API Key tidak valid atau kadaluarsa.<br>Silakan generate API Key baru di dashboard Sidobe.";
                    } else {
                        $error_message = "❌ Error HTTP $http_code dari server SIDOBE.";
                    }
                } else {
                    $error_message = "❌ Tidak ada response dari server SIDOBE.";
                }
            }
            
        } catch (Exception $e) {
            $error_message = "❌ Exception: " . $e->getMessage();
        }
    }
    
    // Ubah password
    if (isset($_POST['ubah_password'])) {
        try {
            $password_lama = $_POST['password_lama'];
            $password_baru = $_POST['password_baru'];
            $konfirmasi_password = $_POST['konfirmasi_password'];
            
            if (empty($password_lama) || empty($password_baru) || empty($konfirmasi_password)) {
                $error_message = "Semua field password harus diisi!";
            } elseif ($password_baru !== $konfirmasi_password) {
                $error_message = "Password baru dan konfirmasi password tidak cocok!";
            } elseif (strlen($password_baru) < 6) {
                $error_message = "Password baru minimal 6 karakter!";
            } else {
                $query = "SELECT id, password FROM users WHERE id = :user_id";
                $stmt = $db->prepare($query);
                $stmt->execute([':user_id' => $_SESSION['user_id']]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($user && password_verify($password_lama, $user['password'])) {
                    $hashed_password = password_hash($password_baru, PASSWORD_DEFAULT);
                    $query = "UPDATE users SET password = :password WHERE id = :user_id";
                    $stmt = $db->prepare($query);
                    $stmt->execute([
                        ':password' => $hashed_password,
                        ':user_id' => $_SESSION['user_id']
                    ]);
                    $success_message = "Password berhasil diubah!";
                } else {
                    $error_message = "Password lama tidak sesuai!";
                }
            }
        } catch (Exception $e) {
            $error_message = "Error: " . $e->getMessage();
        }
    }
    
    // Reset data
    if (isset($_POST['reset_data'])) {
        $_SESSION['reset_confirm'] = true;
        $success_message = "Permintaan reset data telah diterima. Silakan konfirmasi di bagian Reset Data.";
    }
    
    // Konfirmasi reset data
    if (isset($_POST['confirm_reset'])) {
        try {
            $confirm_text = $_POST['confirm_text'] ?? '';
            
            if ($confirm_text !== 'RESET') {
                $error_message = "Konfirmasi gagal! Silakan ketik 'RESET' dengan huruf besar.";
            } else {
                $db->beginTransaction();
                
                try {
                    $tables_to_reset = ['setoran_hafalan', 'target_hafalan', 'wa_notifikasi_log'];
                    
                    foreach ($tables_to_reset as $table) {
                        try {
                            $query = "TRUNCATE TABLE $table";
                            $db->exec($query);
                        } catch (Exception $e) {
                            $query = "DELETE FROM $table";
                            $db->exec($query);
                        }
                    }
                    
                    $db->commit();
                    unset($_SESSION['reset_confirm']);
                    $success_message = "✅ Data berhasil direset! Semua data setoran, target, dan log notifikasi telah dihapus.";
                    
                    // Refresh data pengaturan
                    $query = "SELECT * FROM pengaturan LIMIT 1";
                    $stmt = $db->prepare($query);
                    $stmt->execute();
                    $pengaturan = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                } catch (Exception $e) {
                    $db->rollBack();
                    throw new Exception("Gagal mereset data: " . $e->getMessage());
                }
            }
        } catch (Exception $e) {
            $error_message = "❌ Error: " . $e->getMessage();
        }
    }
}

// Jika ada parameter cancel di URL
if (isset($_GET['cancel']) && $_GET['cancel'] === 'reset') {
    unset($_SESSION['reset_confirm']);
    header("Location: pengaturan.php#reset");
    exit();
}

// Ambil informasi sistem
$system_info = [
    'php_version' => PHP_VERSION,
    'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
    'database_driver' => 'MySQL/MariaDB',
    'app_version' => '2.1.0',
    'total_santri' => 0,
    'total_ustadz' => 0,
    'total_setoran' => 0,
    'total_target' => 0,
    'total_notifikasi' => 0
];

try {
    $query_santri = "SELECT COUNT(*) as total FROM santri";
    $stmt_santri = $db->prepare($query_santri);
    $stmt_santri->execute();
    $system_info['total_santri'] = $stmt_santri->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
    
    $query_ustadz = "SELECT COUNT(*) as total FROM ustadz";
    $stmt_ustadz = $db->prepare($query_ustadz);
    $stmt_ustadz->execute();
    $system_info['total_ustadz'] = $stmt_ustadz->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
    
    $query_setoran = "SELECT COUNT(*) as total FROM setoran_hafalan";
    $stmt_setoran = $db->prepare($query_setoran);
    $stmt_setoran->execute();
    $system_info['total_setoran'] = $stmt_setoran->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
    
    $query_target = "SELECT COUNT(*) as total FROM target_hafalan";
    $stmt_target = $db->prepare($query_target);
    $stmt_target->execute();
    $system_info['total_target'] = $stmt_target->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
    
    $query_notifikasi = "SELECT COUNT(*) as total FROM wa_notifikasi_log";
    $stmt_notifikasi = $db->prepare($query_notifikasi);
    $stmt_notifikasi->execute();
    $system_info['total_notifikasi'] = $stmt_notifikasi->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
} catch (Exception $e) {
    // Ignore
}

// Format tanggal Indonesia
$hari_indonesia = ['Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'];
$bulan_indonesia = ['January' => 'Januari', 'February' => 'Februari', 'March' => 'Maret', 'April' => 'April', 'May' => 'Mei', 'June' => 'Juni', 'July' => 'Juli', 'August' => 'Agustus', 'September' => 'September', 'October' => 'Oktober', 'November' => 'November', 'December' => 'Desember'];
$tanggal_lengkap = $hari_indonesia[date('l')] . ', ' . date('d') . ' ' . $bulan_indonesia[date('F')] . ' ' . date('Y');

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
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
    <title>Pengaturan Sistem - <?php echo $nama_admin; ?></title>
    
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
            transition: all 0.3s ease;
        }
        .btn-primary { background: var(--primary); color: white; }
        .btn-primary:hover { background: var(--primary-dark); }
        .btn-success { background: var(--success); color: white; }
        .btn-success:hover { background: #059669; }
        .btn-danger { background: var(--danger); color: white; }
        .btn-danger:hover { background: #c82333; }
        .btn-outline { background: transparent; border: 1px solid var(--danger); color: var(--danger); }
        .btn-outline:hover { background: rgba(230,57,70,0.1); }
        .btn-whatsapp { background: #25D366; color: white; }
        .btn-whatsapp:hover { background: #128C7E; }
        
        /* Tabs */
        .tabs {
            display: flex;
            background: white;
            border-radius: var(--border-radius);
            padding: 8px;
            margin-bottom: 20px;
            gap: 8px;
            flex-wrap: wrap;
            box-shadow: var(--shadow);
        }
        .tab-btn {
            padding: 12px 24px;
            background: transparent;
            border: none;
            border-radius: var(--border-radius-sm);
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.3s ease;
            color: var(--gray);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .tab-btn i { font-size: 16px; }
        .tab-btn:hover { background: var(--light-gray); color: var(--dark); }
        .tab-btn.active {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
        }
        .tab-content { display: none; }
        .tab-content.active { display: block; }
        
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
        .card-title { font-size: 16px; font-weight: 600; display: flex; align-items: center; gap: 8px; }
        .card-body { padding: 20px; }
        
        /* Form Controls */
        .form-group { margin-bottom: 16px; }
        .form-label { display: block; font-weight: 600; margin-bottom: 6px; font-size: 13px; }
        .form-label.required::after { content: " *"; color: var(--danger); }
        .form-control, .form-select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid var(--light-gray);
            border-radius: 8px;
            font-size: 13px;
            transition: all 0.3s ease;
        }
        .form-control:focus, .form-select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(67,97,238,0.1);
        }
        textarea.form-control { resize: vertical; }
        
        /* Grid */
        .row { display: flex; flex-wrap: wrap; margin: 0 -10px; }
        .col { padding: 0 10px; flex: 1; min-width: 200px; }
        
        /* Logo Preview */
        .logo-preview {
            width: 120px;
            height: 120px;
            border: 2px solid var(--light-gray);
            border-radius: 12px;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f8fafc;
            margin-bottom: 12px;
        }
        .logo-preview img { max-width: 100%; max-height: 100%; object-fit: contain; }
        .logo-preview i { font-size: 48px; color: var(--gray); }
        
        /* File Upload */
        .file-upload {
            border: 2px dashed var(--light-gray);
            border-radius: 8px;
            padding: 16px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .file-upload:hover { border-color: var(--primary); background: rgba(67,97,238,0.05); }
        .file-upload i { font-size: 24px; color: var(--gray); margin-bottom: 8px; }
        .file-upload p { font-size: 12px; color: var(--gray); margin: 0; }
        
        /* Info Grid */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 20px;
        }
        .info-card {
            background: #f8fafc;
            border-radius: 8px;
            padding: 16px;
            text-align: center;
            border-left: 4px solid var(--primary);
        }
        .info-card.whatsapp { border-left-color: #25D366; }
        .info-card.danger { border-left-color: var(--danger); }
        .info-label { font-size: 11px; color: var(--gray); text-transform: uppercase; letter-spacing: 0.5px; }
        .info-value { font-size: 20px; font-weight: 700; margin-top: 4px; }
        .info-value.success { color: var(--success); }
        .info-value.danger { color: var(--danger); }
        .info-value.warning { color: var(--warning); }
        
        /* Alert */
        .alert {
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .alert-success { background: rgba(16,185,129,0.1); color: var(--success); border-left: 4px solid var(--success); }
        .alert-danger { background: rgba(230,57,70,0.1); color: var(--danger); border-left: 4px solid var(--danger); }
        .alert-warning { background: rgba(245,158,11,0.1); color: var(--warning); border-left: 4px solid var(--warning); }
        .alert-info { background: rgba(6,182,212,0.1); color: var(--info); border-left: 4px solid var(--info); }
        
        /* Danger Zone */
        .danger-zone {
            border: 2px solid rgba(230,57,70,0.3);
            border-radius: 12px;
            padding: 20px;
            background: rgba(230,57,70,0.05);
            margin-top: 20px;
        }
        .danger-zone h4 { color: var(--danger); margin-bottom: 12px; display: flex; align-items: center; gap: 8px; }
        
        /* WhatsApp Test Section */
        .whatsapp-test {
            background: rgba(37,211,102,0.05);
            border: 1px solid rgba(37,211,102,0.2);
            border-radius: 12px;
            padding: 20px;
            margin-top: 20px;
        }
        .whatsapp-test h4 { color: #128C7E; margin-bottom: 16px; display: flex; align-items: center; gap: 8px; }
        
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
            .tabs { flex-direction: column; }
            .tab-btn { justify-content: center; }
            .row { flex-direction: column; }
            .col { margin-bottom: 16px; }
            .info-grid { grid-template-columns: 1fr; }
        }
        
        @media (max-width: 480px) {
            .header-actions { width: 100%; }
            .header-actions .btn { flex: 1; justify-content: center; }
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
                <div class="nav-item"><a href="laporan.php" class="nav-link"><i class="fas fa-chart-bar nav-icon"></i> Laporan</a></div>
                <div class="nav-item"><a href="pengaturan.php" class="nav-link active"><i class="fas fa-cog nav-icon"></i> Pengaturan</a></div>
            </nav>
        </aside>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Header -->
            <div class="dashboard-header">
                <div class="header-title">
                    <h1><?php echo $greeting; ?>, <?php echo $nama_admin; ?></h1>
                    <p>Pengaturan Sistem • <?php echo $tanggal_lengkap; ?></p>
                </div>
                <div class="header-actions">
                    <a href="../auth/logout.php" class="btn btn-outline" onclick="return confirm('Yakin ingin keluar?')">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
            
            <!-- Alert Messages -->
            <?php if ($success_message): ?>
                <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo $success_message; ?></div>
            <?php endif; ?>
            <?php if ($error_message): ?>
                <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?></div>
            <?php endif; ?>
            
            <!-- Tabs -->
            <div class="tabs">
                <button class="tab-btn active" onclick="showTab('profil')"><i class="fas fa-school"></i> Profil Madrasah</button>
                <button class="tab-btn" onclick="showTab('whatsapp')"><i class="fab fa-whatsapp"></i> WhatsApp API</button>
                <button class="tab-btn" onclick="showTab('password')"><i class="fas fa-key"></i> Ubah Password</button>
                <button class="tab-btn" onclick="showTab('reset')"><i class="fas fa-trash-alt"></i> Reset Data</button>
                <button class="tab-btn" onclick="showTab('system')"><i class="fas fa-info-circle"></i> Informasi Sistem</button>
            </div>
            
            <!-- Tab 1: Profil Madrasah -->
            <div id="tab-profil" class="tab-content active">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-school"></i> Profil Madrasah</h3>
                    </div>
                    <div class="card-body">
                        <form method="POST" enctype="multipart/form-data">
                            <div class="row">
                                <div class="col">
                                    <div class="form-group">
                                        <label class="form-label">Logo Madrasah</label>
                                        <div class="logo-preview">
                                            <?php if (!empty($pengaturan['logo']) && file_exists(dirname(__DIR__) . '/' . $pengaturan['logo'])): ?>
                                                <img src="../<?php echo htmlspecialchars($pengaturan['logo']); ?>" alt="Logo">
                                            <?php else: ?>
                                                <i class="fas fa-school"></i>
                                            <?php endif; ?>
                                        </div>
                                        <div class="file-upload" onclick="document.getElementById('logo').click()">
                                            <i class="fas fa-cloud-upload-alt"></i>
                                            <p>Klik untuk ganti logo</p>
                                            <input type="file" id="logo" name="logo" accept=".jpg,.jpeg,.png,.gif,.svg" style="display: none;" onchange="previewLogo(this)">
                                        </div>
                                    </div>
                                </div>
                                <div class="col">
                                    <div class="form-group">
                                        <label class="form-label required">Nama Madrasah</label>
                                        <input type="text" class="form-control" name="nama_madrasah" required value="<?php echo htmlspecialchars($pengaturan['nama_madrasah'] ?? ''); ?>">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label required">Alamat</label>
                                        <textarea class="form-control" name="alamat" rows="3" required><?php echo htmlspecialchars($pengaturan['alamat'] ?? ''); ?></textarea>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label required">Telepon</label>
                                        <input type="text" class="form-control" name="telepon" required value="<?php echo htmlspecialchars($pengaturan['telepon'] ?? ''); ?>">
                                    </div>
                                </div>
                                <div class="col">
                                    <div class="form-group">
                                        <label class="form-label required">Email</label>
                                        <input type="email" class="form-control" name="email" required value="<?php echo htmlspecialchars($pengaturan['email'] ?? ''); ?>">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Website</label>
                                        <input type="text" class="form-control" name="website" value="<?php echo htmlspecialchars($pengaturan['website'] ?? ''); ?>">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label required">Tahun Ajaran</label>
                                        <input type="text" class="form-control" name="tahun_ajaran" required value="<?php echo htmlspecialchars($pengaturan['tahun_ajaran'] ?? ''); ?>">
                                    </div>
                                </div>
                                <div class="col">
                                    <div class="form-group">
                                        <label class="form-label required">Nama Kepala Madrasah</label>
                                        <input type="text" class="form-control" name="kepala_madrasah" required value="<?php echo htmlspecialchars($pengaturan['kepala_madrasah'] ?? ''); ?>">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">NIP Kepala Madrasah</label>
                                        <input type="text" class="form-control" name="nip_kepala" value="<?php echo htmlspecialchars($pengaturan['nip_kepala'] ?? ''); ?>">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label required">Deskripsi</label>
                                        <textarea class="form-control" name="deskripsi" rows="3" required><?php echo htmlspecialchars($pengaturan['deskripsi'] ?? ''); ?></textarea>
                                    </div>
                                </div>
                            </div>
                            <div style="display: flex; justify-content: flex-end;">
                                <button type="submit" name="update_profil" class="btn btn-primary"><i class="fas fa-save"></i> Simpan Perubahan</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
            <!-- Tab 2: WhatsApp API -->
            <div id="tab-whatsapp" class="tab-content">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fab fa-whatsapp"></i> Pengaturan Sidobe WhatsApp API</h3>
                    </div>
                    <div class="card-body">
                        <!-- Status Info -->
                        <div class="info-grid">
                            <div class="info-card whatsapp">
                                <div class="info-label">Status API</div>
                                <div class="info-value <?php echo (!empty($pengaturan['wa_api_key'])) ? 'success' : 'danger'; ?>">
                                    <?php echo (!empty($pengaturan['wa_api_key'])) ? '✓ Terhubung' : '✗ Belum Diatur'; ?>
                                </div>
                            </div>
                            <div class="info-card">
                                <div class="info-label">API Key</div>
                                <div class="info-value">
                                    <?php if (!empty($pengaturan['wa_api_key'])): ?>
                                        <?php echo substr($pengaturan['wa_api_key'], 0, 10); ?>...
                                    <?php else: ?>
                                        <span class="danger">Belum diatur</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="info-card">
                                <div class="info-label">Nomor Default</div>
                                <div class="info-value">
                                    <?php echo !empty($pengaturan['wa_default_number']) ? htmlspecialchars($pengaturan['wa_default_number']) : '-'; ?>
                                </div>
                            </div>
                        </div>
                        
                        <form method="POST">
                            <div class="row">
                                <div class="col">
                                    <div class="form-group">
                                        <label class="form-label required">Sidobe API Key</label>
                                        <input type="text" class="form-control" name="wa_api_key" value="<?php echo htmlspecialchars($pengaturan['wa_api_key'] ?? ''); ?>" placeholder="Masukkan API Key dari dashboard Sidobe" required>
                                        <small class="text-muted">Dapatkan API Key dari <a href="https://sidobe.com" target="_blank">sidobe.com</a> → Menu API / WhatsApp Gateway</small>
                                    </div>
                                </div>
                                <div class="col">
                                    <div class="form-group">
                                        <label class="form-label required">API URL</label>
                                        <input type="url" class="form-control" name="wa_api_url" value="<?php echo htmlspecialchars($pengaturan['wa_api_url'] ?? 'https://api.sidobe.com/wa/v1/send-message'); ?>" required>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col">
                                    <div class="form-group">
                                        <label class="form-label">Device ID (Optional)</label>
                                        <input type="text" class="form-control" name="sidobe_device_id" value="<?php echo htmlspecialchars($pengaturan['sidobe_device_id'] ?? ''); ?>" placeholder="device-123456">
                                    </div>
                                </div>
                                <div class="col">
                                    <div class="form-group">
                                        <label class="form-label">Nama Pengirim</label>
                                        <input type="text" class="form-control" name="sidobe_sender_name" value="<?php echo htmlspecialchars($pengaturan['sidobe_sender_name'] ?? ($pengaturan['nama_madrasah'] ?? 'Madrasah Al-Quran')); ?>">
                                    </div>
                                </div>
                                <div class="col">
                                    <div class="form-group">
                                        <label class="form-label">Nomor WhatsApp Default</label>
                                        <input type="text" class="form-control" name="wa_default_number" value="<?php echo htmlspecialchars($pengaturan['wa_default_number'] ?? ''); ?>" placeholder="6281234567890">
                                        <small>Format: 6281234567890 (tanpa +)</small>
                                    </div>
                                </div>
                            </div>
                            <div style="display: flex; justify-content: flex-end;">
                                <button type="submit" name="update_wa_api" class="btn btn-whatsapp"><i class="fab fa-whatsapp"></i> Simpan Pengaturan</button>
                            </div>
                        </form>
                        
                        <!-- Test Section -->
                        <div class="whatsapp-test">
                            <h4><i class="fas fa-vial"></i> Test Kirim Pesan</h4>
                            <form method="POST">
                                <div class="row">
                                    <div class="col">
                                        <div class="form-group">
                                            <label class="form-label required">Nomor Tujuan</label>
                                            <input type="text" class="form-control" name="test_number" value="<?php echo htmlspecialchars($pengaturan['wa_default_number'] ?? ''); ?>" placeholder="6281234567890" required>
                                        </div>
                                    </div>
                                    <div class="col">
                                        <div class="form-group">
                                            <label class="form-label required">Pesan Test</label>
                                            <textarea class="form-control" name="test_message" rows="3" required>Assalamu'alaikum Warahmatullahi Wabarakatuh!

Ini adalah pesan test dari Sistem Hafalan Quran.

✅ Madrasah: <?php echo htmlspecialchars($pengaturan['nama_madrasah'] ?? 'Madrasah Al-Quran'); ?>
✅ Tanggal: <?php echo date('d F Y'); ?>
✅ Waktu: <?php echo date('H:i:s'); ?>

Wassalamu'alaikum Warahmatullahi Wabarakatuh</textarea>
                                        </div>
                                    </div>
                                </div>
                                <div style="display: flex; justify-content: flex-end;">
                                    <button type="submit" name="test_wa_api" class="btn btn-success"><i class="fas fa-paper-plane"></i> Kirim Test</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Tab 3: Ubah Password -->
            <div id="tab-password" class="tab-content">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-key"></i> Ubah Password</h3>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="row">
                                <div class="col">
                                    <div class="form-group">
                                        <label class="form-label required">Password Lama</label>
                                        <input type="password" class="form-control" name="password_lama" required>
                                    </div>
                                </div>
                                <div class="col">
                                    <div class="form-group">
                                        <label class="form-label required">Password Baru</label>
                                        <input type="password" class="form-control" name="password_baru" required>
                                        <small>Minimal 6 karakter</small>
                                    </div>
                                </div>
                                <div class="col">
                                    <div class="form-group">
                                        <label class="form-label required">Konfirmasi Password Baru</label>
                                        <input type="password" class="form-control" name="konfirmasi_password" required>
                                    </div>
                                </div>
                            </div>
                            <div style="display: flex; justify-content: flex-end;">
                                <button type="submit" name="ubah_password" class="btn btn-primary"><i class="fas fa-key"></i> Ubah Password</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
            <!-- Tab 4: Reset Data -->
            <div id="tab-reset" class="tab-content">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-trash-alt"></i> Reset Data Sistem</h3>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i>
                            <strong>PERINGATAN:</strong> Fitur ini akan menghapus semua data setoran hafalan, target hafalan, dan log notifikasi WhatsApp. Tindakan ini tidak dapat dibatalkan!
                        </div>
                        
                        <!-- Statistik -->
                        <div class="info-grid">
                            <div class="info-card"><div class="info-label">Total Santri</div><div class="info-value"><?php echo $system_info['total_santri']; ?></div></div>
                            <div class="info-card"><div class="info-label">Total Ustadz</div><div class="info-value"><?php echo $system_info['total_ustadz']; ?></div></div>
                            <div class="info-card"><div class="info-label">Total Setoran</div><div class="info-value"><?php echo $system_info['total_setoran']; ?></div></div>
                            <div class="info-card"><div class="info-label">Total Target</div><div class="info-value"><?php echo $system_info['total_target']; ?></div></div>
                            <div class="info-card"><div class="info-label">Total Notifikasi</div><div class="info-value"><?php echo $system_info['total_notifikasi']; ?></div></div>
                        </div>
                        
                        <?php if (isset($_SESSION['reset_confirm']) && $_SESSION['reset_confirm']): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-circle"></i>
                                <strong>KONFIRMASI RESET DATA:</strong> Anda yakin ingin mereset semua data?
                            </div>
                            <form method="POST">
                                <div class="form-group">
                                    <label class="form-label required">Ketik "RESET" untuk konfirmasi</label>
                                    <input type="text" class="form-control" name="confirm_text" required placeholder="Ketik RESET di sini">
                                </div>
                                <div style="display: flex; justify-content: space-between; gap: 10px;">
                                    <a href="pengaturan.php?cancel=reset" class="btn btn-outline"><i class="fas fa-times"></i> Batal</a>
                                    <button type="submit" name="confirm_reset" class="btn btn-danger"><i class="fas fa-trash-alt"></i> Konfirmasi Reset</button>
                                </div>
                            </form>
                        <?php else: ?>
                            <div class="danger-zone">
                                <h4><i class="fas fa-radiation-alt"></i> Zona Berbahaya</h4>
                                <p class="text-muted">Reset data akan menghapus semua data setoran, target, dan log notifikasi.</p>
                                <form method="POST">
                                    <button type="submit" name="reset_data" class="btn btn-danger" onclick="return confirm('⚠️ PERINGATAN!\n\nAnda akan mereset semua data sistem.\nTindakan ini TIDAK DAPAT DIBATALKAN!\n\nApakah Anda yakin ingin melanjutkan?')">
                                        <i class="fas fa-trash-alt"></i> Reset Semua Data
                                    </button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Tab 5: Informasi Sistem -->
            <div id="tab-system" class="tab-content">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-info-circle"></i> Informasi Sistem</h3>
                    </div>
                    <div class="card-body">
                        <div class="info-grid">
                            <div class="info-card"><div class="info-label">Versi Aplikasi</div><div class="info-value"><?php echo $system_info['app_version']; ?></div></div>
                            <div class="info-card"><div class="info-label">Versi PHP</div><div class="info-value"><?php echo $system_info['php_version']; ?></div></div>
                            <div class="info-card"><div class="info-label">Database</div><div class="info-value"><?php echo $system_info['database_driver']; ?></div></div>
                            <div class="info-card"><div class="info-label">Tahun Ajaran</div><div class="info-value"><?php echo htmlspecialchars($pengaturan['tahun_ajaran'] ?? '-'); ?></div></div>
                            <div class="info-card"><div class="info-label">Status WA API</div><div class="info-value <?php echo (!empty($pengaturan['wa_api_key'])) ? 'success' : 'danger'; ?>"><?php echo (!empty($pengaturan['wa_api_key'])) ? 'Terhubung' : 'Belum Diatur'; ?></div></div>
                        </div>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle"></i>
                            <strong>Informasi:</strong> Sistem Hafalan Quran versi <?php echo $system_info['app_version']; ?> dikembangkan untuk madrasah tahfidz.
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
    
    <script>
        // Toggle sidebar mobile
        function toggleSidebar() {
            document.getElementById('mainSidebar').classList.toggle('active');
        }
        
        // Close sidebar on outside click
        document.addEventListener('click', function(e) {
            const sidebar = document.getElementById('mainSidebar');
            const toggle = document.querySelector('.mobile-menu-toggle');
            if (window.innerWidth < 992 && sidebar && sidebar.classList.contains('active')) {
                if (!sidebar.contains(e.target) && !toggle.contains(e.target)) {
                    sidebar.classList.remove('active');
                }
            }
        });
        
        // Tab functionality
        function showTab(tabName) {
            document.querySelectorAll('.tab-content').forEach(tab => tab.classList.remove('active'));
            document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
            document.getElementById(`tab-${tabName}`).classList.add('active');
            event.currentTarget.classList.add('active');
        }
        
        // Logo preview
        function previewLogo(input) {
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const preview = document.querySelector('.logo-preview');
                    preview.innerHTML = `<img src="${e.target.result}" alt="Logo Preview">`;
                }
                reader.readAsDataURL(input.files[0]);
            }
        }
        
        // Check URL hash for tab navigation
        const hash = window.location.hash.substring(1);
        if (hash && ['profil', 'whatsapp', 'password', 'reset', 'system'].includes(hash)) {
            const tab = document.querySelector(`.tab-btn:has(i.${hash === 'whatsapp' ? 'fa-whatsapp' : (hash === 'profil' ? 'fa-school' : (hash === 'password' ? 'fa-key' : (hash === 'reset' ? 'fa-trash-alt' : 'fa-info-circle')))}`);
            if (tab) tab.click();
        }
        
        // Auto switch to WhatsApp tab after form submission
        <?php if (isset($_POST['update_wa_api']) || isset($_POST['test_wa_api'])): ?>
        setTimeout(() => {
            const whatsappTab = document.querySelector('.tab-btn:has(.fa-whatsapp)');
            if (whatsappTab) whatsappTab.click();
        }, 100);
        <?php endif; ?>
        
        <?php if (isset($_SESSION['reset_confirm']) && $_SESSION['reset_confirm']): ?>
        setTimeout(() => {
            const resetTab = document.querySelector('.tab-btn:has(.fa-trash-alt)');
            if (resetTab) resetTab.click();
        }, 100);
        <?php endif; ?>
    </script>
</body>
</html>