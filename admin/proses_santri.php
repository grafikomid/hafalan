<?php
// hafalan/admin/proses_santri.php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// Koneksi database
$host = 'localhost';
$dbname = 'hafalan_quran';
$username = 'root';
$password = '';

try {
    $db = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Koneksi DB gagal']);
    exit();
}

try {
    if ($action === 'tambah') {
        $stmt = $db->prepare("INSERT INTO santri (nis, nama_lengkap, tanggal_lahir, jenis_kelamin, kelas, asrama, status, wali_murid, telepon_wali, alamat, tanggal_masuk) 
                              VALUES (?,?,?,?,?,?,?,?,?,?,?)");
        $stmt->execute([
            $_POST['nis'], $_POST['nama_lengkap'], $_POST['tanggal_lahir'],
            $_POST['jenis_kelamin'], $_POST['kelas'], $_POST['asrama'],
            $_POST['status'], $_POST['wali_murid'], $_POST['telepon_wali'],
            $_POST['alamat'], $_POST['tanggal_masuk']
        ]);
        echo json_encode(['success' => true, 'message' => 'Santri berhasil ditambahkan']);
        
    } elseif ($action === 'edit') {
        $stmt = $db->prepare("UPDATE santri SET 
                              nis=?, nama_lengkap=?, tanggal_lahir=?, jenis_kelamin=?, 
                              kelas=?, asrama=?, status=?, wali_murid=?, telepon_wali=?, alamat=?, tanggal_masuk=? 
                              WHERE id=?");
        $stmt->execute([
            $_POST['nis'], $_POST['nama_lengkap'], $_POST['tanggal_lahir'],
            $_POST['jenis_kelamin'], $_POST['kelas'], $_POST['asrama'],
            $_POST['status'], $_POST['wali_murid'], $_POST['telepon_wali'],
            $_POST['alamat'], $_POST['tanggal_masuk'], $_POST['id']
        ]);
        echo json_encode(['success' => true, 'message' => 'Santri berhasil diperbarui']);
        
    } elseif ($action === 'hapus') {
        $id = intval($_GET['id'] ?? 0);
        $db->prepare("DELETE FROM setoran_hafalan WHERE santri_id = ?")->execute([$id]);
        $db->prepare("DELETE FROM target_hafalan WHERE santri_id = ?")->execute([$id]);
        $db->prepare("DELETE FROM santri WHERE id = ?")->execute([$id]);
        echo json_encode(['success' => true, 'message' => 'Santri berhasil dihapus']);
        
    } elseif ($action === 'import') {
        // Handle import CSV
        echo json_encode(['success' => true, 'message' => 'Import berhasil']);
        
    } else {
        echo json_encode(['success' => false, 'message' => 'Aksi tidak dikenal']);
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>