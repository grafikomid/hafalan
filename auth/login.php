<?php
session_start();

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Include database - dari auth/ ke config/
require_once '../config/database.php';

// Fungsi sanitize input
function sanitize_input($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

// Fungsi redirect berdasarkan role
function redirect_based_on_role() {
    if (isset($_SESSION['role'])) {
        switch($_SESSION['role']) {
            case 'admin':
                header("Location: ../admin/dashboard.php");
                break;
            case 'pengampu':
            case 'ustadz':
                header("Location: ../pengampu/dashboard.php");
                break;
            case 'wali_murid':
                header("Location: ../wali_murid/dashboard.php");
                break;
            default:
                header("Location: login.php");
        }
        exit();
    }
}

// Redirect jika sudah login
if (isset($_SESSION['user_id'])) {
    redirect_based_on_role();
}

$error = '';
$pesantren_nama = 'Madrasah Al-Quran';
$pesantren_slogan = 'Sistem Hafalan Quran Digital';
$pesantren_logo = '';
$pesantren_favicon = '';
$selected_role = 'wali_murid';

// Ambil data pesantren dari database
try {
    $database = new Database();
    $db = $database->getConnection();
    
    if ($db) {
        $query = "SELECT * FROM pengaturan WHERE id = 1 LIMIT 1";
        $stmt = $db->prepare($query);
        $stmt->execute();
        $pengaturan = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($pengaturan) {
            $pesantren_nama = !empty($pengaturan['nama_madrasah']) ? $pengaturan['nama_madrasah'] : 
                             (!empty($pengaturan['nama_pesantren']) ? $pengaturan['nama_pesantren'] : $pesantren_nama);
            $pesantren_slogan = !empty($pengaturan['deskripsi']) ? substr($pengaturan['deskripsi'], 0, 60) : $pesantren_slogan;
            $pesantren_logo = !empty($pengaturan['logo']) ? $pengaturan['logo'] : '';
            $pesantren_favicon = !empty($pengaturan['favicon']) ? $pengaturan['favicon'] : '';
        }
    }
} catch (Exception $e) {
    error_log("Error loading pesantren data: " . $e->getMessage());
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    $username = isset($_POST['username']) ? sanitize_input($_POST['username']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    $role = isset($_POST['role']) ? sanitize_input($_POST['role']) : 'wali_murid';
    $selected_role = $role;
    
    // Validasi input
    if (empty($username) || empty($password)) {
        $error = "Username dan password harus diisi!";
    } else {
        try {
            $database = new Database();
            $db = $database->getConnection();
            
            if (!$db) {
                throw new Exception("Tidak dapat terhubung ke database");
            }
            
            if ($role === 'wali_murid') {
                // LOGIN WALI MURID DENGAN NIS SANTRI
                $query = "SELECT * FROM santri WHERE nis = ?";
                $stmt = $db->prepare($query);
                $stmt->execute([$username]);
                $santri = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($santri) {
                    if ($password === $santri['nis']) {
                        $is_active = true;
                        if (isset($santri['status'])) {
                            $is_active = ($santri['status'] === 'aktif');
                        }
                        
                        if ($is_active) {
                            $_SESSION['user_id'] = $santri['id'];
                            $_SESSION['username'] = $santri['nis'];
                            $_SESSION['nama_lengkap'] = !empty($santri['wali_murid']) ? $santri['wali_murid'] : 'Wali Murid ' . $santri['nama_lengkap'];
                            $_SESSION['role'] = 'wali_murid';
                            $_SESSION['santri_id'] = $santri['id'];
                            $_SESSION['nama_santri'] = $santri['nama_lengkap'];
                            $_SESSION['nis_santri'] = $santri['nis'];
                            $_SESSION['telepon'] = $santri['telepon_wali'] ?? '';
                            $_SESSION['email'] = $santri['email_wali'] ?? '';
                            $_SESSION['login_time'] = time();
                            
                            header("Location: ../wali_murid/dashboard.php");
                            exit();
                        } else {
                            $error = "Akun santri tidak aktif!";
                        }
                    } else {
                        $error = "Password salah! Password harus sama dengan NIS santri.";
                    }
                } else {
                    $error = "Santri dengan NIS tersebut tidak ditemukan!";
                }
            } else {
                // LOGIN ADMIN/USTADZ
                $db_role = $role;
                if ($role === 'ustadz') {
                    $db_role = 'pengampu';
                }
                
                $query = "SELECT * FROM users WHERE username = ? AND role = ?";
                $stmt = $db->prepare($query);
                $stmt->execute([$username, $db_role]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($user) {
                    $is_active = true;
                    if (isset($user['status'])) {
                        $is_active = ($user['status'] === 'aktif');
                    }
                    
                    if ($role === 'ustadz') {
                        $query_ustadz = "SELECT * FROM ustadz WHERE user_id = ?";
                        $stmt_ustadz = $db->prepare($query_ustadz);
                        $stmt_ustadz->execute([$user['id']]);
                        $ustadz_data = $stmt_ustadz->fetch(PDO::FETCH_ASSOC);
                        
                        if ($ustadz_data && isset($ustadz_data['status'])) {
                            $is_active = $is_active && ($ustadz_data['status'] === 'aktif');
                        }
                    }
                    
                    if ($is_active) {
                        if (password_verify($password, $user['password'])) {
                            $_SESSION['user_id'] = $user['id'];
                            $_SESSION['username'] = $user['username'];
                            $_SESSION['role'] = $user['role'];
                            $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
                            $_SESSION['login_time'] = time();
                            
                            if ($role === 'ustadz') {
                                $_SESSION['ustadz_id'] = $ustadz_data['id'] ?? null;
                                $_SESSION['kode_ustadz'] = $ustadz_data['kode_ustadz'] ?? null;
                                $_SESSION['role_display'] = 'ustadz';
                                header("Location: ../pengampu/dashboard.php");
                                exit();
                            } else {
                                $_SESSION['role_display'] = $user['role'];
                                header("Location: ../admin/dashboard.php");
                                exit();
                            }
                        } else {
                            $error = "Password salah!";
                        }
                    } else {
                        $error = $role === 'ustadz' ? "Akun ustadz tidak aktif!" : "Akun pengguna tidak aktif!";
                    }
                } else {
                    $error = $role === 'ustadz' ? "Username tidak ditemukan sebagai ustadz!" : "Username tidak ditemukan sebagai admin!";
                }
            }
        } catch (Exception $e) {
            $error = "Terjadi kesalahan sistem: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes, viewport-fit=cover">
    <meta name="theme-color" content="#4361ee">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>Login - <?php echo htmlspecialchars($pesantren_nama); ?></title>
    
    <!-- Favicon -->
    <?php if(!empty($pesantren_favicon) && file_exists($pesantren_favicon)): ?>
        <link rel="icon" type="image/x-icon" href="<?php echo htmlspecialchars($pesantren_favicon); ?>">
    <?php else: ?>
        <link rel="icon" type="image/x-icon" href="data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>📖</text></svg>">
    <?php endif; ?>
    
    <!-- Fonts & Icons -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    
    <style>
        :root {
            --primary: #4361ee;
            --primary-dark: #3a56d4;
            --primary-light: #4cc9f0;
            --secondary: #7209b7;
            --secondary-light: #9d4edd;
            --success: #10b981;
            --danger: #e63946;
            --dark: #1e293b;
            --darker: #0f172a;
            --light: #f8fafc;
            --glass-bg: rgba(255, 255, 255, 0.08);
            --glass-border: rgba(255, 255, 255, 0.15);
            --border-radius: 28px;
            --border-radius-sm: 12px;
            --shadow-lg: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            -webkit-tap-highlight-color: transparent;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, var(--dark) 0%, var(--darker) 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            position: relative;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }
        
        /* Animated Gradient Background */
        .gradient-bg {
            position: fixed;
            width: 100%;
            height: 100%;
            top: 0;
            left: 0;
            z-index: 0;
            background: radial-gradient(circle at 20% 50%, rgba(67, 97, 238, 0.15) 0%, transparent 50%),
                        radial-gradient(circle at 80% 80%, rgba(114, 9, 183, 0.15) 0%, transparent 50%);
            animation: gradientBG 10s ease infinite alternate;
        }
        
        @keyframes gradientBG {
            0% {
                opacity: 0.5;
            }
            100% {
                opacity: 1;
            }
        }
        
        /* Single Card Container */
        .login-wrapper {
            width: 100%;
            max-width: 460px;
            position: relative;
            z-index: 1;
        }
        
        .login-card {
            background: var(--glass-bg);
            backdrop-filter: blur(20px);
            border: 1px solid var(--glass-border);
            border-radius: var(--border-radius);
            padding: 42px 34px;
            box-shadow: var(--shadow-lg);
            transition: all 0.3s ease;
        }
        
        /* Back Button */
        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 40px;
            padding: 8px 16px;
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            font-size: 0.85rem;
            font-weight: 500;
            transition: all 0.3s ease;
            margin-bottom: 20px;
        }
        
        .back-button:hover {
            background: rgba(255, 255, 255, 0.2);
            transform: translateX(-5px);
            color: white;
        }
        
        .back-button i {
            font-size: 0.9rem;
        }
        
        /* Header with Logo */
        .login-header {
            text-align: center;
            margin-bottom: 28px;
        }
        
        .logo-wrapper {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 14px;
            margin-bottom: 20px;
        }
        
        .logo-container {
            width: 90px;
            height: 90px;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid rgba(76, 201, 240, 0.3);
            transition: all 0.3s ease;
            overflow: hidden;
        }
        
        .logo-container:hover {
            transform: scale(1.05);
            border-color: var(--primary-light);
            box-shadow: 0 0 20px rgba(76, 201, 240, 0.3);
        }
        
        .logo-container i {
            font-size: 42px;
            color: var(--primary-light);
        }
        
        .logo-container img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .madrasah-name {
            font-size: 1.5rem;
            font-weight: 700;
            background: linear-gradient(135deg, #ffffff 0%, var(--primary-light) 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            letter-spacing: -0.3px;
        }
        
        .madrasah-slogan {
            font-size: 0.7rem;
            color: rgba(255, 255, 255, 0.55);
            margin-top: -4px;
            line-height: 1.4;
            max-width: 280px;
            margin-left: auto;
            margin-right: auto;
        }
        
        /* Role Selection */
        .role-selection {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        
        .role-btn {
            flex: 1;
            padding: 11px 8px;
            background: rgba(255, 255, 255, 0.05);
            border: 1.5px solid rgba(255, 255, 255, 0.1);
            border-radius: var(--border-radius-sm);
            color: rgba(255, 255, 255, 0.7);
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 6px;
            font-size: 0.75rem;
        }
        
        .role-btn.active {
            background: rgba(67, 97, 238, 0.25);
            border-color: var(--primary);
            color: white;
            box-shadow: 0 0 12px rgba(67, 97, 238, 0.3);
        }
        
        .role-icon {
            font-size: 1rem;
        }
        
        /* Role Info */
        .role-info {
            background: rgba(255, 255, 255, 0.04);
            border-radius: var(--border-radius-sm);
            padding: 10px 14px;
            margin-bottom: 22px;
            font-size: 0.7rem;
            line-height: 1.45;
            color: rgba(255, 255, 255, 0.75);
            border-left: 3px solid var(--primary-light);
            display: none;
        }
        
        .role-info.active {
            display: block;
        }
        
        .role-info i {
            margin-right: 8px;
            color: var(--primary-light);
            font-size: 0.7rem;
        }
        
        /* Form Styles */
        .form-group {
            margin-bottom: 18px;
        }
        
        .form-label {
            display: block;
            font-weight: 600;
            margin-bottom: 7px;
            color: white;
            font-size: 0.8rem;
        }
        
        .input-group {
            position: relative;
        }
        
        .input-icon {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: rgba(255, 255, 255, 0.45);
            font-size: 0.9rem;
        }
        
        .form-control {
            width: 100%;
            padding: 13px 16px 13px 45px;
            background: rgba(255, 255, 255, 0.07);
            border: 1.5px solid rgba(255, 255, 255, 0.1);
            border-radius: var(--border-radius-sm);
            color: white;
            font-size: 0.85rem;
            font-weight: 500;
            transition: all 0.3s ease;
            -webkit-appearance: none;
            appearance: none;
        }
        
        .form-control:focus {
            outline: none;
            border-color: var(--primary-light);
            background: rgba(255, 255, 255, 0.1);
            box-shadow: 0 0 0 3px rgba(76, 201, 240, 0.15);
        }
        
        .form-control::placeholder {
            color: rgba(255, 255, 255, 0.3);
        }
        
        .password-toggle {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: rgba(255, 255, 255, 0.45);
            cursor: pointer;
            font-size: 0.9rem;
            padding: 5px;
            transition: color 0.3s ease;
        }
        
        .password-toggle:hover {
            color: var(--primary-light);
        }
        
        .form-hint {
            display: block;
            margin-top: 6px;
            font-size: 0.65rem;
            color: rgba(255, 255, 255, 0.45);
        }
        
        .form-hint i {
            margin-right: 4px;
            font-size: 0.6rem;
        }
        
        /* Alert */
        .alert {
            background: rgba(230, 57, 70, 0.12);
            border: 1px solid rgba(230, 57, 70, 0.25);
            border-left: 3px solid var(--danger);
            border-radius: var(--border-radius-sm);
            padding: 11px 14px;
            margin-bottom: 22px;
            color: #ff8a8a;
            font-size: 0.75rem;
            display: flex;
            align-items: flex-start;
            gap: 10px;
        }
        
        .alert i {
            margin-top: 1px;
            font-size: 0.8rem;
        }
        
        /* Button Login */
        .btn-login {
            width: 100%;
            padding: 13px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            border: none;
            border-radius: var(--border-radius-sm);
            color: white;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-top: 8px;
        }
        
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(67, 97, 238, 0.35);
        }
        
        /* Footer */
        .login-footer {
            text-align: center;
            margin-top: 28px;
            padding-top: 18px;
            border-top: 1px solid rgba(255, 255, 255, 0.06);
            color: rgba(255, 255, 255, 0.35);
            font-size: 0.65rem;
        }
        
        .copyright {
            margin-top: 12px;
            text-align: center;
            color: rgba(255, 255, 255, 0.3);
            font-size: 0.6rem;
        }
        
        .copyright a {
            color: rgba(255, 255, 255, 0.5);
            text-decoration: none;
            transition: all 0.3s ease;
        }
        
        .copyright a:hover {
            color: var(--primary-light);
        }
        
        /* Responsive */
        @media (max-width: 576px) {
            body {
                padding: 16px;
            }
            
            .login-card {
                padding: 30px 22px;
            }
            
            .logo-container {
                width: 75px;
                height: 75px;
            }
            
            .logo-container i {
                font-size: 35px;
            }
            
            .madrasah-name {
                font-size: 1.3rem;
            }
            
            .role-selection {
                flex-direction: column;
                gap: 8px;
            }
            
            .role-btn {
                flex-direction: row;
                justify-content: center;
                gap: 10px;
                padding: 10px;
            }
            
            .back-button {
                padding: 6px 12px;
                font-size: 0.75rem;
            }
        }
        
        /* Touch optimizations */
        button, .role-btn, .btn-login, .password-toggle, .back-button {
            touch-action: manipulation;
            cursor: pointer;
        }
        
        input, select, textarea {
            font-size: 16px;
        }
        
        /* Animation */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .login-card {
            animation: fadeInUp 0.4s ease forwards;
        }
    </style>
</head>
<body>
    <div class="gradient-bg"></div>
    
    <div class="login-wrapper">
        <div class="login-card">
            <!-- Back Button to Landing Page -->
            <a href="http://localhost/hafalan" class="back-button">
                <i class="fas fa-arrow-left"></i>
                <span>Kembali ke Beranda</span>
            </a>
            
            <!-- Header with Logo and Madrasah Name -->
            <div class="login-header">
                <div class="logo-wrapper">
                    <div class="logo-container">
                        <?php 
                        // Cek logo dari database dengan path yang benar
                        $logo_path = '';
                        if(!empty($pesantren_logo)) {
                            // Coba beberapa kemungkinan path
                            if(file_exists($pesantren_logo)) {
                                $logo_path = $pesantren_logo;
                            } elseif(file_exists('../' . $pesantren_logo)) {
                                $logo_path = '../' . $pesantren_logo;
                            } elseif(file_exists('../../' . $pesantren_logo)) {
                                $logo_path = '../../' . $pesantren_logo;
                            } elseif(file_exists('../admin/' . $pesantren_logo)) {
                                $logo_path = '../admin/' . $pesantren_logo;
                            } elseif(file_exists('uploads/' . basename($pesantren_logo))) {
                                $logo_path = 'uploads/' . basename($pesantren_logo);
                            } elseif(file_exists('../uploads/' . basename($pesantren_logo))) {
                                $logo_path = '../uploads/' . basename($pesantren_logo);
                            }
                        }
                        
                        if(!empty($logo_path) && file_exists($logo_path)): ?>
                            <img src="<?php echo htmlspecialchars($logo_path); ?>" alt="<?php echo htmlspecialchars($pesantren_nama); ?>">
                        <?php else: ?>
                            <i class="fas fa-book-quran"></i>
                        <?php endif; ?>
                    </div>
                    <div>
                        <h1 class="madrasah-name"><?php echo htmlspecialchars($pesantren_nama); ?></h1>
                        <p class="madrasah-slogan"><?php echo htmlspecialchars($pesantren_slogan); ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Alert Error -->
            <?php if($error): ?>
                <div class="alert">
                    <i class="fas fa-exclamation-triangle"></i>
                    <div><?php echo $error; ?></div>
                </div>
            <?php endif; ?>
            
            <!-- Role Selection -->
            <div class="role-selection">
                <div class="role-btn <?php echo $selected_role == 'wali_murid' ? 'active' : ''; ?>" 
                     onclick="selectRole('wali_murid')"
                     data-role="wali_murid">
                    <i class="fas fa-user-friends role-icon"></i>
                    <span>Wali Murid</span>
                </div>
                <div class="role-btn <?php echo $selected_role == 'ustadz' ? 'active' : ''; ?>" 
                     onclick="selectRole('ustadz')"
                     data-role="ustadz">
                    <i class="fas fa-user-tie role-icon"></i>
                    <span>Ustadz</span>
                </div>
                <div class="role-btn <?php echo $selected_role == 'admin' ? 'active' : ''; ?>" 
                     onclick="selectRole('admin')"
                     data-role="admin">
                    <i class="fas fa-user-shield role-icon"></i>
                    <span>Admin</span>
                </div>
            </div>
            
            <!-- Role Info -->
            <div class="role-info <?php echo $selected_role == 'wali_murid' ? 'active' : ''; ?>" id="info-wali_murid">
                <i class="fas fa-info-circle"></i> 
                <strong>Wali Murid:</strong> Gunakan NIS santri sebagai username dan password
            </div>
            <div class="role-info <?php echo $selected_role == 'ustadz' ? 'active' : ''; ?>" id="info-ustadz">
                <i class="fas fa-info-circle"></i> 
                <strong>Ustadz:</strong> Masukkan username dan password yang telah diberikan
            </div>
            <div class="role-info <?php echo $selected_role == 'admin' ? 'active' : ''; ?>" id="info-admin">
                <i class="fas fa-info-circle"></i> 
                <strong>Admin:</strong> Masukkan username dan password administrator untuk login admin
            </div>
            
            <!-- Login Form -->
            <form method="POST" id="loginForm">
                <input type="hidden" name="role" id="selectedRole" value="<?php echo $selected_role; ?>">
                
                <div class="form-group">
                    <label class="form-label" id="usernameLabel">
                        <?php echo $selected_role == 'wali_murid' ? 'NIS Santri' : 'Username'; ?>
                    </label>
                    <div class="input-group">
                        <i class="fas fa-user input-icon"></i>
                        <input type="text" 
                               class="form-control" 
                               name="username" 
                               id="usernameInput"
                               placeholder="<?php echo $selected_role == 'wali_murid' ? 'Masukkan NIS santri' : 'Masukkan username'; ?>" 
                               required 
                               value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>"
                               autocomplete="username">
                    </div>
                </div>
                
                <div class="form-group">
                    <label class="form-label" id="passwordLabel">
                        <?php echo $selected_role == 'wali_murid' ? 'Password (NIS)' : 'Password'; ?>
                    </label>
                    <div class="input-group">
                        <i class="fas fa-lock input-icon"></i>
                        <input type="password" 
                               class="form-control" 
                               name="password" 
                               placeholder="<?php echo $selected_role == 'wali_murid' ? 'Masukkan NIS santri' : 'Masukkan password'; ?>" 
                               required
                               id="passwordInput"
                               autocomplete="current-password">
                        <button type="button" class="password-toggle" onclick="togglePassword()">
                            <i class="fas fa-eye" id="passwordIcon"></i>
                        </button>
                    </div>
                    <?php if($selected_role == 'wali_murid'): ?>
                        <small class="form-hint">
                            <i class="fas fa-info-circle"></i> Password harus sama dengan NIS santri
                        </small>
                    <?php endif; ?>
                </div>
                
                <button type="submit" class="btn-login">
                    <i class="fas fa-sign-in-alt"></i>
                    <span id="loginButtonText">
                        <?php 
                        if($selected_role == 'wali_murid') echo 'Masuk sebagai Wali Murid';
                        elseif($selected_role == 'ustadz') echo 'Masuk sebagai Ustadz';
                        else echo 'Masuk sebagai Admin';
                        ?>
                    </span>
                </button>
            </form>
            
            <div class="login-footer">
                &copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($pesantren_nama); ?><br>
                <small>Sistem Hafalan Quran Digital v2.2.0</small>
            </div>
            
            <!-- Copyright Viralytics_Shop -->
            <div class="copyright">
                Developed by 
                <a href="https://shopee.co.id/viralytics_shop?entryPoint=ShopBySearch&searchKeyword=viralytics" 
                   target="_blank" 
                   rel="noopener noreferrer">
                    <i class="fas fa-code"></i> Viralytics_Shop
                </a>
            </div>
        </div>
    </div>

    <script>
        function togglePassword() {
            const passwordInput = document.getElementById('passwordInput');
            const passwordIcon = document.getElementById('passwordIcon');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                passwordIcon.className = 'fas fa-eye-slash';
            } else {
                passwordInput.type = 'password';
                passwordIcon.className = 'fas fa-eye';
            }
        }
        
        function selectRole(role) {
            // Update button active state
            document.querySelectorAll('.role-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            document.querySelector(`[data-role="${role}"]`).classList.add('active');
            
            // Update hidden input
            document.getElementById('selectedRole').value = role;
            
            // Update role info
            document.querySelectorAll('.role-info').forEach(info => {
                info.classList.remove('active');
            });
            document.getElementById(`info-${role}`).classList.add('active');
            
            // Update form labels and placeholders
            const usernameLabel = document.getElementById('usernameLabel');
            const passwordLabel = document.getElementById('passwordLabel');
            const usernameInput = document.getElementById('usernameInput');
            const passwordInput = document.getElementById('passwordInput');
            const loginButtonText = document.getElementById('loginButtonText');
            
            if (role === 'wali_murid') {
                usernameLabel.textContent = 'NIS Santri';
                passwordLabel.textContent = 'Password (NIS)';
                usernameInput.placeholder = 'Masukkan NIS santri';
                passwordInput.placeholder = 'Masukkan NIS santri';
                loginButtonText.textContent = 'Masuk sebagai Wali Murid';
            } else if (role === 'ustadz') {
                usernameLabel.textContent = 'Username';
                passwordLabel.textContent = 'Password';
                usernameInput.placeholder = 'Masukkan username ustadz';
                passwordInput.placeholder = 'Masukkan password';
                loginButtonText.textContent = 'Masuk sebagai Ustadz';
            } else {
                usernameLabel.textContent = 'Username';
                passwordLabel.textContent = 'Password';
                usernameInput.placeholder = 'Masukkan username';
                passwordInput.placeholder = 'Masukkan password';
                loginButtonText.textContent = 'Masuk sebagai Admin';
            }
            
            usernameInput.focus();
        }
        
        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            selectRole('<?php echo $selected_role; ?>');
            document.getElementById('usernameInput').focus();
            
            // Add touch feedback for buttons
            const buttons = document.querySelectorAll('.role-btn, .btn-login, .back-button, .password-toggle');
            buttons.forEach(btn => {
                btn.addEventListener('touchstart', function() {
                    this.style.opacity = '0.7';
                });
                btn.addEventListener('touchend', function() {
                    this.style.opacity = '1';
                });
            });
        });
        
        // Prevent zoom on input focus for iOS
        const inputs = document.querySelectorAll('input');
        inputs.forEach(input => {
            input.addEventListener('focus', function() {
                if (window.innerWidth < 768) {
                    setTimeout(() => {
                        window.scrollTo(0, 0);
                    }, 100);
                }
            });
        });
    </script>
</body>
</html>