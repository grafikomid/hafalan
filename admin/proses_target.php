<?php
// hafalan/admin/proses_target.php
session_start();

// Cek session dan role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

// Validasi CSRF token
if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
    exit();
}

// Include konfigurasi database
require_once '../config/database.php';

// Set header JSON
header('Content-Type: application/json');

// Inisialisasi database
$database = new Database();
$db = $database->getConnection();

// Get action
$action = $_POST['action'] ?? '';

try {
    if ($action === 'tambah') {
        // VALIDASI INPUT
        $errors = [];
        
        // Get target type
        $target_type = $_POST['target_type'] ?? 'santri';
        
        if ($target_type === 'santri') {
            // Validasi untuk target per santri
            if (empty($_POST['santri_id'])) {
                $errors[] = ['field' => 'santri_id', 'message' => 'Santri harus dipilih'];
            }
        } else {
            // Validasi untuk target per kelas
            if (empty($_POST['target_kelas'])) {
                $errors[] = ['field' => 'kelas', 'message' => 'Kelas harus dipilih'];
            }
        }
        
        // Validasi required fields
        $required = ['target_juz', 'tanggal_target', 'status'];
        foreach ($required as $field) {
            if (empty($_POST[$field])) {
                $errors[] = ['field' => $field, 'message' => ucfirst(str_replace('_', ' ', $field)) . ' harus diisi'];
            }
        }
        
        // Validasi tanggal target tidak boleh kurang dari hari ini
        $today = date('Y-m-d');
        if (!empty($_POST['tanggal_target']) && $_POST['tanggal_target'] < $today) {
            $errors[] = ['field' => 'tanggal_target', 'message' => 'Tanggal target tidak boleh kurang dari hari ini'];
        }
        
        // Jika ada error, return error
        if (!empty($errors)) {
            echo json_encode(['success' => false, 'message' => 'Validasi gagal', 'errors' => $errors]);
            exit();
        }
        
        // INSERT DATA berdasarkan tipe target
        if ($target_type === 'santri') {
            // Target per santri
            $query = "INSERT INTO target_hafalan 
                     (santri_id, target_juz, target_surat, tanggal_target, status, created_at) 
                     VALUES (:santri_id, :target_juz, :target_surat, :tanggal_target, :status, NOW())";
            
            $stmt = $db->prepare($query);
            $stmt->bindParam(':santri_id', $_POST['santri_id']);
            $stmt->bindParam(':target_juz', $_POST['target_juz']);
            $stmt->bindParam(':target_surat', $_POST['target_surat']);
            $stmt->bindParam(':tanggal_target', $_POST['tanggal_target']);
            $stmt->bindParam(':status', $_POST['status']);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Target hafalan berhasil ditambahkan']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Gagal menambahkan target hafalan']);
            }
        } else {
            // Target per kelas (massal)
            $target_kelas = $_POST['target_kelas'];
            $count_inserted = 0;
            $count_skipped = 0;
            
            // Ambil semua santri di kelas tersebut
            $query_santri = "SELECT id FROM santri WHERE kelas = :kelas AND status = 'aktif'";
            $stmt_santri = $db->prepare($query_santri);
            $stmt_santri->bindParam(':kelas', $target_kelas);
            $stmt_santri->execute();
            $santri_list = $stmt_santri->fetchAll(PDO::FETCH_ASSOC);
            
            if (empty($santri_list)) {
                echo json_encode(['success' => false, 'message' => 'Tidak ada santri di kelas ini']);
                exit();
            }
            
            // Insert target untuk setiap santri
            $query_insert = "INSERT INTO target_hafalan 
                           (santri_id, target_juz, target_surat, tanggal_target, status, created_at) 
                           VALUES (:santri_id, :target_juz, :target_surat, :tanggal_target, :status, NOW())";
            
            $stmt_insert = $db->prepare($query_insert);
            
            foreach ($santri_list as $santri) {
                try {
                    $stmt_insert->bindParam(':santri_id', $santri['id']);
                    $stmt_insert->bindParam(':target_juz', $_POST['target_juz']);
                    $stmt_insert->bindParam(':target_surat', $_POST['target_surat']);
                    $stmt_insert->bindParam(':tanggal_target', $_POST['tanggal_target']);
                    $stmt_insert->bindParam(':status', $_POST['status']);
                    
                    if ($stmt_insert->execute()) {
                        $count_inserted++;
                    } else {
                        $count_skipped++;
                    }
                } catch (Exception $e) {
                    $count_skipped++;
                }
            }
            
            echo json_encode([
                'success' => true, 
                'message' => "Berhasil membuat $count_inserted target hafalan" . 
                           ($count_skipped > 0 ? " ($count_skipped santri gagal)" : "")
            ]);
        }
        
    } elseif ($action === 'edit') {
        // VALIDASI INPUT untuk edit
        $errors = [];
        
        // Validasi ID
        if (empty($_POST['id']) || !is_numeric($_POST['id'])) {
            $errors[] = ['field' => 'id', 'message' => 'ID tidak valid'];
        }
        
        // Validasi required fields
        $required = ['target_juz', 'tanggal_target', 'status'];
        foreach ($required as $field) {
            if (empty($_POST[$field])) {
                $errors[] = ['field' => $field, 'message' => ucfirst(str_replace('_', ' ', $field)) . ' harus diisi'];
            }
        }
        
        // Validasi tanggal target tidak boleh kurang dari hari ini
        $today = date('Y-m-d');
        if (!empty($_POST['tanggal_target']) && $_POST['tanggal_target'] < $today) {
            $errors[] = ['field' => 'tanggal_target', 'message' => 'Tanggal target tidak boleh kurang dari hari ini'];
        }
        
        // Jika ada error, return error
        if (!empty($errors)) {
            echo json_encode(['success' => false, 'message' => 'Validasi gagal', 'errors' => $errors]);
            exit();
        }
        
        // UPDATE DATA
        $query = "UPDATE target_hafalan SET 
                 target_juz = :target_juz,
                 target_surat = :target_surat,
                 tanggal_target = :tanggal_target,
                 status = :status,
                 updated_at = NOW()
                 WHERE id = :id";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':id', $_POST['id']);
        $stmt->bindParam(':target_juz', $_POST['target_juz']);
        $stmt->bindParam(':target_surat', $_POST['target_surat']);
        $stmt->bindParam(':tanggal_target', $_POST['tanggal_target']);
        $stmt->bindParam(':status', $_POST['status']);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Target hafalan berhasil diperbarui']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Gagal memperbarui target hafalan']);
        }
        
    } elseif ($action === 'bulk') {
        // VALIDASI INPUT untuk target massal
        $errors = [];
        
        // Validasi required fields
        $required = ['kelas', 'target_juz', 'tanggal_target', 'status'];
        foreach ($required as $field) {
            if (empty($_POST[$field])) {
                $errors[] = ['field' => $field, 'message' => ucfirst(str_replace('_', ' ', $field)) . ' harus diisi'];
            }
        }
        
        // Validasi tanggal target tidak boleh kurang dari hari ini
        $today = date('Y-m-d');
        if (!empty($_POST['tanggal_target']) && $_POST['tanggal_target'] < $today) {
            $errors[] = ['field' => 'tanggal_target', 'message' => 'Tanggal target tidak boleh kurang dari hari ini'];
        }
        
        // Jika ada error, return error
        if (!empty($errors)) {
            echo json_encode(['success' => false, 'message' => 'Validasi gagal', 'errors' => $errors]);
            exit();
        }
        
        $kelas = $_POST['kelas'];
        $count_inserted = 0;
        $count_skipped = 0;
        
        // Ambil semua santri di kelas tersebut
        $query_santri = "SELECT id FROM santri WHERE kelas = :kelas AND status = 'aktif'";
        $stmt_santri = $db->prepare($query_santri);
        $stmt_santri->bindParam(':kelas', $kelas);
        $stmt_santri->execute();
        $santri_list = $stmt_santri->fetchAll(PDO::FETCH_ASSOC);
        
        if (empty($santri_list)) {
            echo json_encode(['success' => false, 'message' => 'Tidak ada santri di kelas ini']);
            exit();
        }
        
        // Insert target untuk setiap santri
        $query_insert = "INSERT INTO target_hafalan 
                       (santri_id, target_juz, target_surat, tanggal_target, status, created_at) 
                       VALUES (:santri_id, :target_juz, :target_surat, :tanggal_target, :status, NOW())";
        
        $stmt_insert = $db->prepare($query_insert);
        
        foreach ($santri_list as $santri) {
            try {
                $stmt_insert->bindParam(':santri_id', $santri['id']);
                $stmt_insert->bindParam(':target_juz', $_POST['target_juz']);
                $stmt_insert->bindParam(':target_surat', $_POST['target_surat']);
                $stmt_insert->bindParam(':tanggal_target', $_POST['tanggal_target']);
                $stmt_insert->bindParam(':status', $_POST['status']);
                
                if ($stmt_insert->execute()) {
                    $count_inserted++;
                } else {
                    $count_skipped++;
                }
            } catch (Exception $e) {
                $count_skipped++;
            }
        }
        
        echo json_encode([
            'success' => true, 
            'message' => "Berhasil membuat $count_inserted target hafalan" . 
                       ($count_skipped > 0 ? " ($count_skipped santri gagal)" : "")
        ]);
        
    } elseif ($action === 'hapus') {
        // VALIDASI untuk hapus
        if (!isset($_POST['id']) || !is_numeric($_POST['id'])) {
            echo json_encode(['success' => false, 'message' => 'ID tidak valid']);
            exit();
        }
        
        $id = intval($_POST['id']);
        
        // DELETE DATA
        $query = "DELETE FROM target_hafalan WHERE id = :id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Target hafalan berhasil dihapus']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Gagal menghapus target hafalan']);
        }
        
    } else {
        echo json_encode(['success' => false, 'message' => 'Action tidak valid']);
    }
    
} catch (Exception $e) {
    error_log("Database error in proses_target.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan server: ' . $e->getMessage()]);
}