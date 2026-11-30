<?php
// hafalan/admin/proses_ustadz.php
session_start();

// Aktifkan error reporting untuk debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Cek session dan role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

// Include konfigurasi database
require_once '../config/database.php';

// Set header JSON
header('Content-Type: application/json');

// Inisialisasi database
try {
    $database = new Database();
    $db = $database->getConnection();
    
    if (!$db) {
        throw new Exception('Koneksi database gagal');
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Database connection error: ' . $e->getMessage()]);
    exit();
}

// Get action from POST or GET
$action = $_POST['action'] ?? $_GET['action'] ?? '';

// Log untuk debugging
error_log("Action: " . $action);
error_log("POST: " . print_r($_POST, true));
error_log("GET: " . print_r($_GET, true));

// Validasi CSRF token untuk hapus via GET
if ($action === 'hapus') {
    $csrf_token = $_GET['csrf_token'] ?? $_POST['csrf_token'] ?? '';
    if (empty($csrf_token) || $csrf_token !== $_SESSION['csrf_token']) {
        echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
        exit();
    }
}

// Validasi CSRF untuk POST actions
if (($action === 'tambah' || $action === 'edit') && 
    (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
    exit();
}

try {
    if ($action === 'tambah') {
        // VALIDASI INPUT TAMBAH
        $errors = [];
        
        $required = ['kode_ustadz', 'nama_lengkap', 'username', 'spesialisasi', 'status'];
        foreach ($required as $field) {
            if (empty($_POST[$field])) {
                $errors[] = ['field' => $field, 'message' => ucfirst(str_replace('_', ' ', $field)) . ' harus diisi'];
            }
        }
        
        if (empty($_POST['password']) || strlen($_POST['password']) < 6) {
            $errors[] = ['field' => 'password', 'message' => 'Password minimal 6 karakter'];
        }
        
        if (!empty($_POST['email']) && !filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = ['field' => 'email', 'message' => 'Format email tidak valid'];
        }
        
        // Cek username unik
        if (!empty($_POST['username'])) {
            $query = "SELECT id FROM users WHERE username = :username";
            $stmt = $db->prepare($query);
            $stmt->execute([':username' => $_POST['username']]);
            if ($stmt->rowCount() > 0) {
                $errors[] = ['field' => 'username', 'message' => 'Username sudah digunakan'];
            }
        }
        
        // Cek kode ustadz unik
        if (!empty($_POST['kode_ustadz'])) {
            $query = "SELECT id FROM ustadz WHERE kode_ustadz = :kode_ustadz";
            $stmt = $db->prepare($query);
            $stmt->execute([':kode_ustadz' => $_POST['kode_ustadz']]);
            if ($stmt->rowCount() > 0) {
                $errors[] = ['field' => 'kode_ustadz', 'message' => 'Kode ustadz sudah digunakan'];
            }
        }
        
        if (!empty($errors)) {
            echo json_encode(['success' => false, 'message' => 'Validasi gagal', 'errors' => $errors]);
            exit();
        }
        
        // Mulai transaksi
        $db->beginTransaction();
        
        // Insert ke users
        $hashed_password = password_hash($_POST['password'], PASSWORD_DEFAULT);
        $query_user = "INSERT INTO users (username, password, email, role, nama_lengkap, created_at) 
                      VALUES (:username, :password, :email, 'pengampu', :nama_lengkap, NOW())";
        $stmt_user = $db->prepare($query_user);
        $stmt_user->execute([
            ':username' => $_POST['username'],
            ':password' => $hashed_password,
            ':email' => $_POST['email'],
            ':nama_lengkap' => $_POST['nama_lengkap']
        ]);
        $user_id = $db->lastInsertId();
        
        // Insert ke ustadz
        $query_ustadz = "INSERT INTO ustadz (user_id, kode_ustadz, nama_lengkap, spesialisasi, telepon, informasi_tambahan, status, created_at) 
                        VALUES (:user_id, :kode_ustadz, :nama_lengkap, :spesialisasi, :telepon, :informasi_tambahan, :status, NOW())";
        $stmt_ustadz = $db->prepare($query_ustadz);
        $stmt_ustadz->execute([
            ':user_id' => $user_id,
            ':kode_ustadz' => $_POST['kode_ustadz'],
            ':nama_lengkap' => $_POST['nama_lengkap'],
            ':spesialisasi' => $_POST['spesialisasi'],
            ':telepon' => $_POST['telepon'],
            ':informasi_tambahan' => $_POST['informasi_tambahan'],
            ':status' => $_POST['status']
        ]);
        
        $db->commit();
        echo json_encode(['success' => true, 'message' => 'Ustadz berhasil ditambahkan']);
        
    } elseif ($action === 'edit') {
        // VALIDASI INPUT EDIT
        $errors = [];
        
        if (empty($_POST['id']) || !is_numeric($_POST['id'])) {
            $errors[] = ['field' => 'id', 'message' => 'ID tidak valid'];
        }
        
        $required = ['kode_ustadz', 'nama_lengkap', 'username', 'spesialisasi', 'status'];
        foreach ($required as $field) {
            if (empty($_POST[$field])) {
                $errors[] = ['field' => $field, 'message' => ucfirst(str_replace('_', ' ', $field)) . ' harus diisi'];
            }
        }
        
        if (!empty($_POST['email']) && !filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = ['field' => 'email', 'message' => 'Format email tidak valid'];
        }
        
        if (!empty($errors)) {
            echo json_encode(['success' => false, 'message' => 'Validasi gagal', 'errors' => $errors]);
            exit();
        }
        
        $id = intval($_POST['id']);
        
        // Cek apakah ustadz ada
        $check = $db->prepare("SELECT user_id FROM ustadz WHERE id = :id");
        $check->execute([':id' => $id]);
        if ($check->rowCount() == 0) {
            echo json_encode(['success' => false, 'message' => 'Data ustadz tidak ditemukan']);
            exit();
        }
        $user_id = $check->fetch(PDO::FETCH_ASSOC)['user_id'];
        
        $db->beginTransaction();
        
        // Update users
        if (!empty($_POST['password'])) {
            $hashed_password = password_hash($_POST['password'], PASSWORD_DEFAULT);
            $query_user = "UPDATE users SET username = :username, password = :password, email = :email, nama_lengkap = :nama_lengkap WHERE id = :user_id";
            $stmt_user = $db->prepare($query_user);
            $stmt_user->execute([
                ':username' => $_POST['username'],
                ':password' => $hashed_password,
                ':email' => $_POST['email'],
                ':nama_lengkap' => $_POST['nama_lengkap'],
                ':user_id' => $user_id
            ]);
        } else {
            $query_user = "UPDATE users SET username = :username, email = :email, nama_lengkap = :nama_lengkap WHERE id = :user_id";
            $stmt_user = $db->prepare($query_user);
            $stmt_user->execute([
                ':username' => $_POST['username'],
                ':email' => $_POST['email'],
                ':nama_lengkap' => $_POST['nama_lengkap'],
                ':user_id' => $user_id
            ]);
        }
        
        // Update ustadz
        $query_ustadz = "UPDATE ustadz SET kode_ustadz = :kode_ustadz, nama_lengkap = :nama_lengkap, spesialisasi = :spesialisasi, 
                        telepon = :telepon, informasi_tambahan = :informasi_tambahan, status = :status WHERE id = :id";
        $stmt_ustadz = $db->prepare($query_ustadz);
        $stmt_ustadz->execute([
            ':kode_ustadz' => $_POST['kode_ustadz'],
            ':nama_lengkap' => $_POST['nama_lengkap'],
            ':spesialisasi' => $_POST['spesialisasi'],
            ':telepon' => $_POST['telepon'],
            ':informasi_tambahan' => $_POST['informasi_tambahan'],
            ':status' => $_POST['status'],
            ':id' => $id
        ]);
        
        $db->commit();
        echo json_encode(['success' => true, 'message' => 'Ustadz berhasil diperbarui']);
        
    } elseif ($action === 'hapus') {
        // Handle DELETE
        $id = isset($_GET['id']) ? intval($_GET['id']) : (isset($_POST['id']) ? intval($_POST['id']) : 0);
        
        error_log("Menghapus ustadz dengan ID: " . $id);
        
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'ID tidak valid']);
            exit();
        }
        
        // Cek apakah ustadz ada
        $check = $db->prepare("SELECT u.id, u.user_id, u.nama_lengkap 
                               FROM ustadz u 
                               WHERE u.id = :id");
        $check->execute([':id' => $id]);
        
        error_log("Jumlah data ditemukan: " . $check->rowCount());
        
        if ($check->rowCount() == 0) {
            echo json_encode(['success' => false, 'message' => 'Data ustadz dengan ID ' . $id . ' tidak ditemukan']);
            exit();
        }
        
        $ustadz = $check->fetch(PDO::FETCH_ASSOC);
        $user_id = $ustadz['user_id'];
        $nama_ustadz = $ustadz['nama_lengkap'];
        
        error_log("Menghapus ustadz: " . $nama_ustadz . " (ID: $id, User ID: $user_id)");
        
        // Mulai transaksi
        $db->beginTransaction();
        
        try {
            // Hapus dari ustadz
            $delete_ustadz = $db->prepare("DELETE FROM ustadz WHERE id = :id");
            $delete_ustadz->execute([':id' => $id]);
            
            // Hapus dari users
            $delete_user = $db->prepare("DELETE FROM users WHERE id = :user_id");
            $delete_user->execute([':user_id' => $user_id]);
            
            $db->commit();
            
            error_log("Berhasil menghapus ustadz: " . $nama_ustadz);
            echo json_encode(['success' => true, 'message' => 'Ustadz "' . $nama_ustadz . '" berhasil dihapus']);
            
        } catch (Exception $e) {
            $db->rollBack();
            error_log("Error saat menghapus: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Gagal menghapus: ' . $e->getMessage()]);
        }
        
    } else {
        echo json_encode(['success' => false, 'message' => 'Action "' . $action . '" tidak dikenal']);
    }
    
} catch (Exception $e) {
    error_log("Database error in proses_ustadz.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan server: ' . $e->getMessage()]);
}
?>