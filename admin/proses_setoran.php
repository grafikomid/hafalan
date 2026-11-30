<?php
// hafalan/admin/proses_setoran.php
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
        
        // Required fields
        $required = ['santri_id', 'ustadz_id', 'surat', 'juz', 'tanggal_setor'];
        foreach ($required as $field) {
            if (empty($_POST[$field])) {
                $errors[] = ['field' => $field, 'message' => ucfirst(str_replace('_', ' ', $field)) . ' harus diisi'];
            }
        }
        
        // Validasi nilai
        if (!empty($_POST['nilai'])) {
            $nilai = floatval($_POST['nilai']);
            if ($nilai < 0 || $nilai > 100) {
                $errors[] = ['field' => 'nilai', 'message' => 'Nilai harus antara 0-100'];
            }
        }
        
        // Validasi ayat
        if (!empty($_POST['ayat_awal']) && !empty($_POST['ayat_akhir'])) {
            $ayat_awal = intval($_POST['ayat_awal']);
            $ayat_akhir = intval($_POST['ayat_akhir']);
            if ($ayat_awal > $ayat_akhir) {
                $errors[] = ['field' => 'ayat_awal', 'message' => 'Ayat awal tidak boleh lebih besar dari ayat akhir'];
                $errors[] = ['field' => 'ayat_akhir', 'message' => 'Ayat akhir tidak boleh lebih kecil dari ayat awal'];
            }
        }
        
        // Validasi tanggal tidak boleh melebihi hari ini
        $today = date('Y-m-d');
        if (!empty($_POST['tanggal_setor']) && $_POST['tanggal_setor'] > $today) {
            $errors[] = ['field' => 'tanggal_setor', 'message' => 'Tanggal setoran tidak boleh melebihi hari ini'];
        }
        
        // Jika ada error, return error
        if (!empty($errors)) {
            echo json_encode(['success' => false, 'message' => 'Validasi gagal', 'errors' => $errors]);
            exit();
        }
        
        // INSERT DATA
        $query = "INSERT INTO setoran_hafalan 
                  (santri_id, ustadz_id, surat, ayat_awal, ayat_akhir, juz, nilai, catatan, tanggal_setor) 
                  VALUES (:santri_id, :ustadz_id, :surat, :ayat_awal, :ayat_akhir, :juz, :nilai, :catatan, :tanggal_setor)";
        
        $stmt = $db->prepare($query);
        
        $stmt->bindParam(':santri_id', $_POST['santri_id']);
        $stmt->bindParam(':ustadz_id', $_POST['ustadz_id']);
        $stmt->bindParam(':surat', $_POST['surat']);
        
        $ayat_awal = !empty($_POST['ayat_awal']) ? $_POST['ayat_awal'] : null;
        $stmt->bindParam(':ayat_awal', $ayat_awal);
        
        $ayat_akhir = !empty($_POST['ayat_akhir']) ? $_POST['ayat_akhir'] : null;
        $stmt->bindParam(':ayat_akhir', $ayat_akhir);
        
        $stmt->bindParam(':juz', $_POST['juz']);
        
        $nilai = !empty($_POST['nilai']) ? $_POST['nilai'] : null;
        $stmt->bindParam(':nilai', $nilai);
        
        $catatan = !empty($_POST['catatan']) ? $_POST['catatan'] : null;
        $stmt->bindParam(':catatan', $catatan);
        
        $stmt->bindParam(':tanggal_setor', $_POST['tanggal_setor']);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Setoran berhasil ditambahkan']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Gagal menambahkan setoran']);
        }
        
    } elseif ($action === 'edit') {
        // VALIDASI INPUT untuk edit
        $errors = [];
        
        // Required fields
        $required = ['id', 'santri_id', 'ustadz_id', 'surat', 'juz', 'tanggal_setor'];
        foreach ($required as $field) {
            if (empty($_POST[$field])) {
                $errors[] = ['field' => $field, 'message' => ucfirst(str_replace('_', ' ', $field)) . ' harus diisi'];
            }
        }
        
        // Validasi ID
        if (!is_numeric($_POST['id'])) {
            $errors[] = ['field' => 'id', 'message' => 'ID tidak valid'];
        }
        
        // Validasi nilai
        if (!empty($_POST['nilai'])) {
            $nilai = floatval($_POST['nilai']);
            if ($nilai < 0 || $nilai > 100) {
                $errors[] = ['field' => 'nilai', 'message' => 'Nilai harus antara 0-100'];
            }
        }
        
        // Validasi ayat
        if (!empty($_POST['ayat_awal']) && !empty($_POST['ayat_akhir'])) {
            $ayat_awal = intval($_POST['ayat_awal']);
            $ayat_akhir = intval($_POST['ayat_akhir']);
            if ($ayat_awal > $ayat_akhir) {
                $errors[] = ['field' => 'ayat_awal', 'message' => 'Ayat awal tidak boleh lebih besar dari ayat akhir'];
                $errors[] = ['field' => 'ayat_akhir', 'message' => 'Ayat akhir tidak boleh lebih kecil dari ayat awal'];
            }
        }
        
        // Validasi tanggal tidak boleh melebihi hari ini
        $today = date('Y-m-d');
        if (!empty($_POST['tanggal_setor']) && $_POST['tanggal_setor'] > $today) {
            $errors[] = ['field' => 'tanggal_setor', 'message' => 'Tanggal setoran tidak boleh melebihi hari ini'];
        }
        
        // Jika ada error, return error
        if (!empty($errors)) {
            echo json_encode(['success' => false, 'message' => 'Validasi gagal', 'errors' => $errors]);
            exit();
        }
        
        // UPDATE DATA
        $query = "UPDATE setoran_hafalan SET 
                  santri_id = :santri_id,
                  ustadz_id = :ustadz_id,
                  surat = :surat,
                  ayat_awal = :ayat_awal,
                  ayat_akhir = :ayat_akhir,
                  juz = :juz,
                  nilai = :nilai,
                  catatan = :catatan,
                  tanggal_setor = :tanggal_setor
                  WHERE id = :id";
        
        $stmt = $db->prepare($query);
        
        $stmt->bindParam(':id', $_POST['id']);
        $stmt->bindParam(':santri_id', $_POST['santri_id']);
        $stmt->bindParam(':ustadz_id', $_POST['ustadz_id']);
        $stmt->bindParam(':surat', $_POST['surat']);
        
        $ayat_awal = !empty($_POST['ayat_awal']) ? $_POST['ayat_awal'] : null;
        $stmt->bindParam(':ayat_awal', $ayat_awal);
        
        $ayat_akhir = !empty($_POST['ayat_akhir']) ? $_POST['ayat_akhir'] : null;
        $stmt->bindParam(':ayat_akhir', $ayat_akhir);
        
        $stmt->bindParam(':juz', $_POST['juz']);
        
        $nilai = !empty($_POST['nilai']) ? $_POST['nilai'] : null;
        $stmt->bindParam(':nilai', $nilai);
        
        $catatan = !empty($_POST['catatan']) ? $_POST['catatan'] : null;
        $stmt->bindParam(':catatan', $catatan);
        
        $stmt->bindParam(':tanggal_setor', $_POST['tanggal_setor']);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Setoran berhasil diperbarui']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Gagal memperbarui setoran']);
        }
        
    } elseif ($action === 'hapus') {
        // VALIDASI untuk hapus
        if (!isset($_POST['id']) || !is_numeric($_POST['id'])) {
            echo json_encode(['success' => false, 'message' => 'ID tidak valid']);
            exit();
        }
        
        $id = intval($_POST['id']);
        
        // DELETE DATA
        $query = "DELETE FROM setoran_hafalan WHERE id = :id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Setoran berhasil dihapus']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Gagal menghapus setoran']);
        }
        
    } else {
        echo json_encode(['success' => false, 'message' => 'Action tidak valid']);
    }
    
} catch (Exception $e) {
    error_log("Database error in proses_setoran.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan server: ' . $e->getMessage()]);
}