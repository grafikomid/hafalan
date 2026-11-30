<?php
// hafalan/admin/proses_import_santri.php
session_start();

// Cek session dan role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
    exit();
}

// Cek CSRF token
if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Token keamanan tidak valid']);
    exit();
}

// Include konfigurasi database
require_once '../config/database.php';

// Set header untuk JSON
header('Content-Type: application/json');

// Fungsi untuk response JSON
function jsonResponse($success, $message = '', $data = []) {
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ]);
    exit();
}

// Cek apakah file diupload
if (!isset($_FILES['file_excel']) || $_FILES['file_excel']['error'] != UPLOAD_ERR_OK) {
    jsonResponse(false, 'File Excel tidak ditemukan atau error');
}

$file_tmp = $_FILES['file_excel']['tmp_name'];
$file_name = $_FILES['file_excel']['name'];
$file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

// Validasi ekstensi file
$allowed_ext = ['csv', 'xls', 'xlsx'];
if (!in_array($file_ext, $allowed_ext)) {
    jsonResponse(false, 'Format file tidak didukung. Gunakan CSV, XLS, atau XLSX');
}

// Validasi ukuran file (max 5MB)
if ($_FILES['file_excel']['size'] > 5 * 1024 * 1024) {
    jsonResponse(false, 'Ukuran file terlalu besar. Maksimal 5MB');
}

try {
    $database = new Database();
    $db = $database->getConnection();
    
    $imported = 0;
    $updated = 0;
    $skipped = 0;
    $errors = [];
    
    $update_existing = isset($_POST['update_existing']) ? (int)$_POST['update_existing'] : 0;
    
    // Baca file CSV
    if ($file_ext === 'csv') {
        // Baca beberapa baris pertama untuk deteksi delimiter
        $file_content = file_get_contents($file_tmp);
        
        // Deteksi delimiter (cek mana yang lebih sering muncul: koma atau titik koma)
        $comma_count = substr_count($file_content, ',');
        $semicolon_count = substr_count($file_content, ';');
        
        $delimiter = ($semicolon_count > $comma_count) ? ';' : ',';
        
        // Buka file dengan delimiter yang terdeteksi
        $file = fopen($file_tmp, 'r');
        
        // Jika delimiter titik koma, gunakan itu
        if ($delimiter === ';') {
            // Baca header dengan delimiter titik koma
            $headers = fgetcsv($file, 0, ';');
        } else {
            // Default delimiter koma
            $headers = fgetcsv($file);
        }
        
        if (!$headers || empty($headers[0])) {
            fclose($file);
            jsonResponse(false, 'File CSV kosong atau format tidak valid. Pastikan menggunakan template yang disediakan.');
        }
        
        // Debug: Log header yang terbaca
        error_log("Headers detected: " . implode(', ', $headers));
        error_log("Delimiter used: " . $delimiter);
        
        // Normalize headers (hapus spasi, ubah ke lowercase)
        $normalized_headers = array_map(function($header) {
            return trim(strtolower($header));
        }, $headers);
        
        // Mapping kolom berdasarkan header yang dinormalisasi
        $column_mapping = [];
        $column_index = 0;
        
        foreach ($normalized_headers as $index => $header) {
            // Debug: Log setiap header
            error_log("Processing header $index: '$header'");
            
            // Pencarian fleksibel untuk berbagai nama kolom
            if (strpos($header, 'nis') !== false || strpos($header, 'nomor induk') !== false) {
                $column_mapping['nis'] = $index;
                error_log("Mapped 'nis' to index $index");
            } elseif (strpos($header, 'nama') !== false) {
                $column_mapping['nama_lengkap'] = $index;
                error_log("Mapped 'nama_lengkap' to index $index");
            } elseif (strpos($header, 'kelas') !== false) {
                $column_mapping['kelas'] = $index;
                error_log("Mapped 'kelas' to index $index");
            } elseif (strpos($header, 'asrama') !== false) {
                $column_mapping['asrama'] = $index;
                error_log("Mapped 'asrama' to index $index");
            } elseif (strpos($header, 'wali') !== false) {
                $column_mapping['wali_murid'] = $index;
                error_log("Mapped 'wali_murid' to index $index");
            } elseif (strpos($header, 'telepon') !== false || strpos($header, 'telp') !== false) {
                $column_mapping['telepon_wali'] = $index;
                error_log("Mapped 'telepon_wali' to index $index");
            } elseif (strpos($header, 'status') !== false) {
                $column_mapping['status'] = $index;
                error_log("Mapped 'status' to index $index");
            } elseif (strpos($header, 'tanggal masuk') !== false || strpos($header, 'tgl masuk') !== false) {
                $column_mapping['tanggal_masuk'] = $index;
                error_log("Mapped 'tanggal_masuk' to index $index");
            }
            
            $column_index++;
        }
        
        // Debug: Log final mapping
        error_log("Final column mapping: " . print_r($column_mapping, true));
        
        // Cek kolom wajib
        $required_columns = ['nis', 'nama_lengkap', 'kelas', 'asrama'];
        $missing_columns = [];
        
        foreach ($required_columns as $col) {
            if (!isset($column_mapping[$col])) {
                $missing_columns[] = $col;
            }
        }
        
        if (!empty($missing_columns)) {
            fclose($file);
            $header_list = implode(', ', $headers);
            $message = "Kolom wajib tidak ditemukan: " . implode(', ', $missing_columns) . 
                      ". Kolom yang terbaca: $header_list. Pastikan menggunakan template yang disediakan.";
            jsonResponse(false, $message);
        }
        
        $line_number = 1; // Mulai dari 1 karena header line 1
        
        while (($row = ($delimiter === ';' ? fgetcsv($file, 0, ';') : fgetcsv($file))) !== FALSE) {
            $line_number++;
            
            // Skip baris kosong
            if (count($row) == 1 && empty(trim($row[0]))) {
                continue;
            }
            
            if (count($row) < count($required_columns)) {
                $row_data = implode(', ', $row);
                $errors[] = "Line $line_number: Data tidak lengkap (" . count($row) . " kolom). Data: $row_data";
                $skipped++;
                continue;
            }
            
            // Parse data dari CSV berdasarkan mapping
            $nis = isset($column_mapping['nis']) ? trim($row[$column_mapping['nis']]) : '';
            $nama_lengkap = isset($column_mapping['nama_lengkap']) ? trim($row[$column_mapping['nama_lengkap']]) : '';
            $kelas = isset($column_mapping['kelas']) ? trim($row[$column_mapping['kelas']]) : '';
            $asrama = isset($column_mapping['asrama']) ? trim($row[$column_mapping['asrama']]) : '';
            $wali_murid = isset($column_mapping['wali_murid']) ? trim($row[$column_mapping['wali_murid']]) : '';
            $telepon_wali = isset($column_mapping['telepon_wali']) ? trim($row[$column_mapping['telepon_wali']]) : '';
            $status = isset($column_mapping['status']) ? trim($row[$column_mapping['status']]) : 'aktif';
            $tanggal_masuk = isset($column_mapping['tanggal_masuk']) ? trim($row[$column_mapping['tanggal_masuk']]) : date('Y-m-d');
            
            // Debug: Log data yang dibaca
            error_log("Line $line_number - NIS: '$nis', Nama: '$nama_lengkap'");
            
            // Validasi data wajib
            if (empty($nis) || empty($nama_lengkap) || empty($kelas) || empty($asrama)) {
                $errors[] = "Line $line_number: Data wajib tidak lengkap (NIS: $nis, Nama: $nama_lengkap, Kelas: $kelas, Asrama: $asrama)";
                $skipped++;
                continue;
            }
            
            // Cek duplikat NIS
            $check_query = "SELECT id FROM santri WHERE nis = ?";
            $check_stmt = $db->prepare($check_query);
            $check_stmt->execute([$nis]);
            
            if ($check_stmt->rowCount() > 0) {
                if ($update_existing) {
                    // Update data yang sudah ada
                    $query = "UPDATE santri SET 
                              nama_lengkap = ?, 
                              kelas = ?, 
                              asrama = ?, 
                              wali_murid = ?, 
                              telepon_wali = ?, 
                              status = ?, 
                              tanggal_masuk = ?,
                              updated_at = NOW()
                              WHERE nis = ?";
                    
                    $stmt = $db->prepare($query);
                    $success = $stmt->execute([
                        $nama_lengkap,
                        $kelas,
                        $asrama,
                        $wali_murid,
                        $telepon_wali,
                        $status,
                        $tanggal_masuk,
                        $nis
                    ]);
                    
                    if ($success) {
                        $updated++;
                    } else {
                        $errors[] = "Line $line_number: Gagal update data NIS $nis";
                        $skipped++;
                    }
                } else {
                    $skipped++;
                    $errors[] = "Line $line_number: NIS $nis sudah ada (dilewati)";
                }
                continue;
            }
            
            // Insert ke database
            $query = "INSERT INTO santri (nis, nama_lengkap, kelas, asrama, wali_murid, telepon_wali, 
                      status, tanggal_masuk, created_at) 
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())";
            
            $stmt = $db->prepare($query);
            $success = $stmt->execute([
                $nis,
                $nama_lengkap,
                $kelas,
                $asrama,
                $wali_murid,
                $telepon_wali,
                $status,
                $tanggal_masuk
            ]);
            
            if ($success) {
                $imported++;
            } else {
                $errors[] = "Line $line_number: Gagal insert data NIS $nis";
                $skipped++;
            }
        }
        
        fclose($file);
    } else {
        // Untuk file Excel (XLS/XLSX)
        jsonResponse(false, 'Untuk file Excel (XLS/XLSX), gunakan format CSV untuk sekarang.');
    }
    
    // Result message
    $message = "Import selesai: ";
    $parts = [];
    
    if ($imported > 0) {
        $parts[] = "$imported data baru";
    }
    
    if ($updated > 0) {
        $parts[] = "$updated data diperbarui";
    }
    
    if ($skipped > 0) {
        $parts[] = "$skipped data dilewati";
    }
    
    $message .= implode(', ', $parts);
    
    if (!empty($errors)) {
        $message .= ". Terdapat " . count($errors) . " error";
    }
    
    jsonResponse(true, $message, [
        'imported' => $imported,
        'updated' => $updated,
        'skipped' => $skipped,
        'total_errors' => count($errors),
        'errors' => array_slice($errors, 0, 10) // Limit errors untuk response
    ]);
    
} catch (Exception $e) {
    jsonResponse(false, 'Error saat mengimport data: ' . $e->getMessage());
}
?>