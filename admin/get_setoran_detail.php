<?php
// hafalan/admin/get_setoran_detail.php
session_start();

// Cek session dan role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

// Include konfigurasi database
require_once '../config/database.php';

// Set header JSON
header('Content-Type: application/json');

// Validasi ID parameter
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    echo json_encode(['success' => false, 'message' => 'ID setoran tidak valid']);
    exit();
}

$id = intval($_GET['id']);

// Inisialisasi database
$database = new Database();
$db = $database->getConnection();

try {
    // Query untuk mendapatkan detail setoran
    $query = "SELECT sh.*, 
                     s.nama_lengkap as nama_santri,
                     s.nis,
                     u.nama_lengkap as nama_ustadz,
                     u.kode_ustadz
              FROM setoran_hafalan sh
              LEFT JOIN santri s ON sh.santri_id = s.id
              LEFT JOIN ustadz u ON sh.ustadz_id = u.id
              WHERE sh.id = :id";

    $stmt = $db->prepare($query);
    $stmt->bindParam(':id', $id, PDO::PARAM_INT);
    $stmt->execute();
    
    $setoran = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($setoran) {
        // Format data untuk response
        $response = [
            'success' => true,
            'setoran' => [
                'id' => $setoran['id'],
                'santri_id' => $setoran['santri_id'],
                'ustadz_id' => $setoran['ustadz_id'],
                'surat' => $setoran['surat'],
                'ayat_awal' => $setoran['ayat_awal'],
                'ayat_akhir' => $setoran['ayat_akhir'],
                'juz' => $setoran['juz'],
                'nilai' => $setoran['nilai'],
                'catatan' => $setoran['catatan'],
                'tanggal_setor' => $setoran['tanggal_setor'],
                'nama_santri' => $setoran['nama_santri'],
                'nama_ustadz' => $setoran['nama_ustadz']
            ]
        ];
        
        echo json_encode($response);
    } else {
        echo json_encode(['success' => false, 'message' => 'Data setoran tidak ditemukan']);
    }
    
} catch (Exception $e) {
    error_log("Database error in get_setoran_detail.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan server: ' . $e->getMessage()]);
}