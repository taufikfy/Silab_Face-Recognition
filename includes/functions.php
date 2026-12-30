<?php
// includes/functions.php
require_once __DIR__ . '/../config/database.php';

// ===== Session & CSRF Helpers =====
function ensureSessionStarted() {
    global $pdo, $silabDbSchema, $silabUseNeonSessions;
    if (session_status() === PHP_SESSION_NONE) {
        if (!empty($silabUseNeonSessions) && isset($pdo) && $pdo instanceof PDO) {
            require_once __DIR__ . '/session_handler.php';
            session_name('silab_session');
            session_set_save_handler(new SilabNeonSessionHandler($pdo, $silabDbSchema ?? 'silab', 7200), true);
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || (bool) getenv('VERCEL');
        session_set_cookie_params([
            'lifetime' => 7200,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function csrfToken() {
    ensureSessionStarted();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken($token) {
    ensureSessionStarted();
    if (empty($_SESSION['csrf_token']) || !is_string($token) || $token === '') {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

// ===== Settings Helpers =====
function getSetting($key, $default = '') {
    global $pdo;
    static $cache = [];
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        $val = $stmt->fetchColumn();
        if ($val !== false) {
            $cache[$key] = $val;
            return $val;
        }
    } catch (PDOException $e) {
        // Fallback ke default jika tabel settings belum dimigrasi
    }
    return $default;
}

function setSetting($key, $value) {
    global $pdo;
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'pgsql') {
        $stmt = $pdo->prepare("
            INSERT INTO settings (setting_key, setting_value, updated_at)
            VALUES (?, ?, CURRENT_TIMESTAMP)
            ON CONFLICT (setting_key) DO UPDATE
            SET setting_value = EXCLUDED.setting_value, updated_at = CURRENT_TIMESTAMP
        ");
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO settings (setting_key, setting_value)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ");
    }
    return $stmt->execute([$key, (string)$value]);
}

function getLabStartTime() {
    $envDefault = getenv('LAB_START_TIME') ?: '08:00';
    $val = getSetting('lab_start_time', $envDefault);
    return preg_match('/^\d{2}:\d{2}$/', $val) ? $val : '08:00';
}

function getCooldownSeconds() {
    $envDefault = getenv('ATTENDANCE_COOLDOWN_SECONDS');
    $fallback = ($envDefault !== false && is_numeric($envDefault)) ? (int)$envDefault : 60;
    $val = getSetting('cooldown_seconds', (string)$fallback);
    return is_numeric($val) ? max(0, (int)$val) : 60;
}

function isAutoScanEnabled() {
    return getSetting('auto_scan_enabled', '1') === '1';
}

function isAntiSpoofEnabled() {
    return getSetting('anti_spoof_enabled', '1') === '1';
}

// ===== Punctuality & Duration Helpers =====
function isAttendanceLate($attendedAt, $labStartTime = null) {
    if (empty($attendedAt)) {
        return false;
    }
    $start = $labStartTime ?: getLabStartTime();
    return date('H:i', strtotime($attendedAt)) > $start;
}

function getDurationMinutes($attendedAt, $checkOut) {
    if (empty($attendedAt) || empty($checkOut)) {
        return 0;
    }
    $diff = strtotime($checkOut) - strtotime($attendedAt);
    return $diff > 0 ? (int)floor($diff / 60) : 0;
}

function formatAttendanceDuration($attendedAt, $checkOut) {
    if (empty($attendedAt) || empty($checkOut)) {
        return '—';
    }
    $diff = strtotime($checkOut) - strtotime($attendedAt);
    if ($diff <= 0) {
        return '< 1m';
    }
    $hours = (int)floor($diff / 3600);
    $mins = (int)floor(($diff % 3600) / 60);
    if ($hours > 0) {
        return "{$hours}j {$mins}m";
    }
    return $mins > 0 ? "{$mins}m" : '< 1m';
}

// ===== Student CRUD & Faces Sync =====
function clearDeepFaceCache() {
    $facesDir = __DIR__ . '/../faces';
    foreach (glob($facesDir . '/*.pkl') ?: [] as $pklFile) {
        @unlink($pklFile);
    }
}

function sanitizeFilenamePart($str) {
    $clean = preg_replace('/\s+/', '_', trim($str));
    $clean = preg_replace('/[^A-Za-z0-9_]+/', '_', $clean);
    return trim($clean, '_') ?: 'Mahasiswa';
}

function registerStudent($nim, $name, $photoFilename, $faceDescriptor = null) {
    global $pdo;
    try {
        if ($faceDescriptor !== null && $faceDescriptor !== '') {
            $stmt = $pdo->prepare("INSERT INTO students (nim, name, photo, face_descriptor) VALUES (?, ?, ?, ?)");
            return $stmt->execute([$nim, $name, $photoFilename, $faceDescriptor]);
        }
        $stmt = $pdo->prepare("INSERT INTO students (nim, name, photo) VALUES (?, ?, ?)");
        return $stmt->execute([$nim, $name, $photoFilename]);
    } catch (PDOException $e) {
        error_log("Error registering student: " . $e->getMessage());
        return false;
    }
}

function getStudentWithDescriptorByNIM($nim) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT id, nim, name, photo, face_descriptor FROM students WHERE nim = ?");
    $stmt->execute([$nim]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function getAllStudentsWithDescriptors() {
    global $pdo;
    return $pdo->query("SELECT id, nim, name, photo, face_descriptor FROM students ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
}

function updateStudentFaceDescriptor($nim, $descriptorJson) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("UPDATE students SET face_descriptor = ? WHERE nim = ?");
        return $stmt->execute([$descriptorJson, $nim]);
    } catch (PDOException $e) {
        return false;
    }
}

function getStudentByNIM($nim) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT id, nim, name, photo FROM students WHERE nim = ?");
    $stmt->execute([$nim]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function getStudentById($id) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT id, nim, name, photo, ragister_at FROM students WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function getAllStudents($search = '') {
    global $pdo;
    $search = trim($search);
    if ($search !== '') {
        $like = '%' . $search . '%';
        $stmt = $pdo->prepare("
            SELECT id, nim, name, photo, ragister_at
            FROM students
            WHERE LOWER(nim) LIKE LOWER(?) OR LOWER(name) LIKE LOWER(?)
            ORDER BY id DESC
        ");
        $stmt->execute([$like, $like]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    return $pdo->query("SELECT id, nim, name, photo, ragister_at FROM students ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
}

function getStudentPhotoCount($nim, $photo = '') {
    if (is_string($photo) && str_starts_with($photo, 'data:image/')) {
        return 1;
    }
    $facesDir = __DIR__ . '/../faces';
    $safeNim = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$nim);
    if ($safeNim === '') {
        return 0;
    }
    $files = glob($facesDir . '/' . $safeNim . '_*.{jpg,jpeg,png,JPG,JPEG,PNG}', GLOB_BRACE) ?: [];
    return count($files);
}

function deleteStudent($id) {
    global $pdo;
    $student = getStudentById($id);
    if (!$student) {
        return false;
    }
    try {
        $stmt = $pdo->prepare("DELETE FROM students WHERE id = ?");
        if ($stmt->execute([$id])) {
            $facesDir = __DIR__ . '/../faces';
            if (!empty($student['photo'])) {
                $photoPath = $facesDir . '/' . basename($student['photo']);
                if (is_file($photoPath)) {
                    @unlink($photoPath);
                }
            }
            $safeNim = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$student['nim']);
            if ($safeNim !== '') {
                foreach (glob($facesDir . '/' . $safeNim . '_*.{jpg,jpeg,png,JPG,JPEG,PNG}', GLOB_BRACE) ?: [] as $f) {
                    @unlink($f);
                }
            }
            clearDeepFaceCache();
            return true;
        }
        return false;
    } catch (PDOException $e) {
        error_log("Error deleting student: " . $e->getMessage());
        return false;
    }
}

function updateStudent($id, $newNim, $newName, $uploadedFile = null) {
    global $pdo;
    $student = getStudentById($id);
    if (!$student) {
        return ['ok' => false, 'message' => 'Data mahasiswa tidak ditemukan.'];
    }

    $newNim = trim($newNim);
    $newName = trim($newName);
    if ($newNim === '' || $newName === '') {
        return ['ok' => false, 'message' => 'NIM dan nama wajib diisi.'];
    }

    // Cek duplikasi NIM jika berubah
    if ($newNim !== $student['nim']) {
        $chk = $pdo->prepare("SELECT COUNT(*) FROM students WHERE nim = ? AND id <> ?");
        $chk->execute([$newNim, $id]);
        if ((int)$chk->fetchColumn() > 0) {
            return ['ok' => false, 'message' => "NIM '{$newNim}' sudah digunakan oleh mahasiswa lain."];
        }
    }

    $facesDir = __DIR__ . '/../faces';
    $oldNim = $student['nim'];
    $cleanName = sanitizeFilenamePart($newName);
    $newPrimaryPhoto = $newNim . '_' . $cleanName . '.jpg';
    $photosChanged = false;

    // Jika ada foto baru diunggah
    if ($uploadedFile && isset($uploadedFile['error']) && $uploadedFile['error'] === UPLOAD_ERR_OK) {
        $tmpPath = $uploadedFile['tmp_name'];
        $imgInfo = @getimagesize($tmpPath);
        if (!$imgInfo) {
            return ['ok' => false, 'message' => 'File yang diunggah bukan gambar yang valid.'];
        }
        // Hapus foto lama milik mahasiswa ini
        $safeOldNim = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$oldNim);
        if ($safeOldNim !== '') {
            foreach (glob($facesDir . '/' . $safeOldNim . '_*.{jpg,jpeg,png,JPG,JPEG,PNG}', GLOB_BRACE) ?: [] as $f) {
                @unlink($f);
            }
        }
        if (is_writable($facesDir)) {
            if (!move_uploaded_file($tmpPath, $facesDir . '/' . $newPrimaryPhoto)) {
                return ['ok' => false, 'message' => 'Gagal menyimpan foto wajah baru.'];
            }
        } else {
            $rawBytes = @file_get_contents($tmpPath);
            if ($rawBytes === false) {
                return ['ok' => false, 'message' => 'Gagal membaca foto wajah baru.'];
            }
            $mime = $imgInfo['mime'] ?? 'image/jpeg';
            $newPrimaryPhoto = 'data:' . $mime . ';base64,' . base64_encode($rawBytes);
        }
        $photosChanged = true;
    } elseif ($newNim !== $oldNim || $newName !== $student['name']) {
        // Rename foto-foto yang sudah ada agar NIM & nama tetap sinkron dengan DeepFace
        $safeOldNim = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$oldNim);
        $existingPhotos = $safeOldNim !== ''
            ? (glob($facesDir . '/' . $safeOldNim . '_*.{jpg,jpeg,png,JPG,JPEG,PNG}', GLOB_BRACE) ?: [])
            : [];
        sort($existingPhotos);
        $idx = 0;
        foreach ($existingPhotos as $oldPath) {
            $idx++;
            $ext = strtolower(pathinfo($oldPath, PATHINFO_EXTENSION)) ?: 'jpg';
            $targetName = $idx === 1
                ? "{$newNim}_{$cleanName}.{$ext}"
                : "{$newNim}_{$cleanName}__{$idx}.{$ext}";
            if ($idx === 1) {
                $newPrimaryPhoto = $targetName;
            }
            if (basename($oldPath) !== $targetName) {
                @rename($oldPath, $facesDir . '/' . $targetName);
                $photosChanged = true;
            }
        }
        if ($idx === 0) {
            $newPrimaryPhoto = $student['photo'];
        }
    } else {
        $newPrimaryPhoto = $student['photo'];
    }

    try {
        $stmt = $pdo->prepare("UPDATE students SET nim = ?, name = ?, photo = ? WHERE id = ?");
        $stmt->execute([$newNim, $newName, $newPrimaryPhoto, $id]);
        if ($photosChanged) {
            clearDeepFaceCache();
        }
        return ['ok' => true, 'message' => "Data mahasiswa '{$newName}' berhasil diperbarui."];
    } catch (PDOException $e) {
        return ['ok' => false, 'message' => 'Database error: ' . $e->getMessage()];
    }
}

function syncFacesFolder() {
    global $pdo;
    $facesDir = __DIR__ . '/../faces';
    $files = glob($facesDir . '/*.{jpg,jpeg,png,JPG,JPEG,PNG}', GLOB_BRACE) ?: [];
    sort($files);

    $imported = [];
    $seenNims = [];

    foreach ($files as $filePath) {
        $filename = basename($filePath);
        $baseNoExt = pathinfo($filename, PATHINFO_FILENAME);
        $parts = explode('_', $baseNoExt);
        if (count($parts) < 2) {
            continue;
        }
        $nim = trim($parts[0]);
        if ($nim === '' || isset($seenNims[$nim])) {
            continue;
        }
        $seenNims[$nim] = true;

        // Bersihkan akhiran multi-foto (__2, __3)
        $rawName = implode('_', array_slice($parts, 1));
        $rawName = preg_replace('/__\d+$/', '', $rawName);
        $name = trim(str_replace('_', ' ', $rawName)) ?: 'Mahasiswa';

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE nim = ?");
        $stmt->execute([$nim]);
        if ((int)$stmt->fetchColumn() === 0) {
            if (registerStudent($nim, $name, $filename)) {
                $imported[] = "{$nim} ({$name})";
            }
        }
    }

    return [
        'count' => count($imported),
        'imported' => $imported,
    ];
}

// ===== Attendance Logic =====
function checkIn($studentId) {
    global $pdo;
    $current_date = date('Y-m-d');
    $current_time = date('Y-m-d H:i:s');

    $stmt_check = $pdo->prepare("SELECT id, check_out FROM attendance WHERE student_id = ? AND DATE(attended_at) = ?");
    $stmt_check->execute([$studentId, $current_date]);
    $existing_record = $stmt_check->fetch(PDO::FETCH_ASSOC);

    if ($existing_record) {
        if ($existing_record['check_out'] === null) {
            return ['status' => 'info', 'message' => 'Anda sudah presensi masuk hari ini dan belum keluar.'];
        }
        return ['status' => 'info', 'message' => 'Anda sudah presensi masuk dan keluar hari ini.'];
    }

    try {
        $stmt = $pdo->prepare("INSERT INTO attendance (student_id, attended_at, status) VALUES (?, ?, ?)");
        if ($stmt->execute([$studentId, $current_time, 'masuk'])) {
            $student_data = getStudentById($studentId);
            $student_name = $student_data ? $student_data['name'] : 'Mahasiswa';
            return ['status' => 'success', 'message' => 'Presensi masuk berhasil! Selamat datang, ' . htmlspecialchars($student_name) . '.'];
        }
        return ['status' => 'error', 'message' => 'Gagal menyimpan presensi masuk.'];
    } catch (PDOException $e) {
        return ['status' => 'error', 'message' => 'Database Error: ' . $e->getMessage()];
    }
}

function checkOut($studentId) {
    global $pdo;
    $current_date = date('Y-m-d');
    $current_time = date('Y-m-d H:i:s');

    $stmt = $pdo->prepare("SELECT id, attended_at, check_out FROM attendance WHERE student_id = ? AND DATE(attended_at) = ? AND check_out IS NULL ORDER BY attended_at DESC LIMIT 1");
    $stmt->execute([$studentId, $current_date]);
    $record_to_update = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$record_to_update) {
        $stmt_check_any_today = $pdo->prepare("SELECT id, check_out FROM attendance WHERE student_id = ? AND DATE(attended_at) = ? ORDER BY attended_at DESC LIMIT 1");
        $stmt_check_any_today->execute([$studentId, $current_date]);
        $any_record_today = $stmt_check_any_today->fetch(PDO::FETCH_ASSOC);

        if (!$any_record_today) {
            return ['status' => 'info', 'message' => 'Anda belum presensi masuk hari ini.'];
        } elseif ($any_record_today['check_out'] !== null) {
            return ['status' => 'info', 'message' => 'Anda sudah presensi keluar hari ini.'];
        }
        return ['status' => 'error', 'message' => 'Tidak dapat melakukan presensi keluar.'];
    }

    try {
        $stmt = $pdo->prepare("UPDATE attendance SET check_out = ?, status = ? WHERE id = ?");
        if ($stmt->execute([$current_time, 'keluar', $record_to_update['id']])) {
            $student_data = getStudentById($studentId);
            $student_name = $student_data ? $student_data['name'] : 'Mahasiswa';
            return ['status' => 'success', 'message' => 'Presensi keluar berhasil! Sampai jumpa lagi, ' . htmlspecialchars($student_name) . '.'];
        }
        return ['status' => 'error', 'message' => 'Gagal menyimpan presensi keluar.'];
    } catch (PDOException $e) {
        return ['status' => 'error', 'message' => 'Database Error: ' . $e->getMessage()];
    }
}

function autoAttend($studentId, $cooldownSeconds = null) {
    global $pdo;
    $cooldown = $cooldownSeconds !== null ? max(0, (int)$cooldownSeconds) : getCooldownSeconds();
    $labStart = getLabStartTime();
    $current_date = date('Y-m-d');
    $current_time = date('Y-m-d H:i:s');
    $student_data = getStudentById($studentId);
    $student_name = $student_data ? $student_data['name'] : 'Mahasiswa';
    $student_nim = $student_data ? ($student_data['nim'] ?? '') : '';

    $stmt_check = $pdo->prepare("
        SELECT id, attended_at, check_out, status
        FROM attendance
        WHERE student_id = ? AND DATE(attended_at) = ?
        ORDER BY attended_at DESC
        LIMIT 1
    ");
    $stmt_check->execute([$studentId, $current_date]);
    $existing = $stmt_check->fetch(PDO::FETCH_ASSOC);

    if (!$existing) {
        try {
            $stmt = $pdo->prepare("INSERT INTO attendance (student_id, attended_at, status) VALUES (?, ?, ?)");
            if ($stmt->execute([$studentId, $current_time, 'masuk'])) {
                $isLate = isAttendanceLate($current_time, $labStart);
                return [
                    'status' => 'success',
                    'action_taken' => 'checkin',
                    'is_late' => $isLate,
                    'punctuality' => $isLate ? 'Terlambat' : 'Tepat Waktu',
                    'time' => date('H:i:s', strtotime($current_time)),
                    'student' => ['nim' => $student_nim, 'name' => $student_name],
                    'message' => 'Presensi MASUK berhasil! Selamat datang, ' . htmlspecialchars($student_name) . '.',
                ];
            }
            return ['status' => 'error', 'action_taken' => 'error', 'message' => 'Gagal menyimpan presensi masuk.'];
        } catch (PDOException $e) {
            return ['status' => 'error', 'action_taken' => 'error', 'message' => 'Database Error: ' . $e->getMessage()];
        }
    }

    if ($existing['check_out'] === null) {
        $elapsed = strtotime($current_time) - strtotime($existing['attended_at']);
        if ($elapsed < $cooldown) {
            $remaining = max(1, (int)($cooldown - $elapsed));
            return [
                'status' => 'cooldown',
                'action_taken' => 'cooldown',
                'remaining_seconds' => $remaining,
                'time' => date('H:i:s', strtotime($existing['attended_at'])),
                'student' => ['nim' => $student_nim, 'name' => $student_name],
                'message' => htmlspecialchars($student_name) . " sudah tercatat MASUK. Presensi keluar otomatis aktif dalam {$remaining} detik.",
            ];
        }

        try {
            $stmt = $pdo->prepare("UPDATE attendance SET check_out = ?, status = ? WHERE id = ?");
            if ($stmt->execute([$current_time, 'keluar', $existing['id']])) {
                $duration = formatAttendanceDuration($existing['attended_at'], $current_time);
                return [
                    'status' => 'success',
                    'action_taken' => 'checkout',
                    'duration' => $duration,
                    'time' => date('H:i:s', strtotime($current_time)),
                    'student' => ['nim' => $student_nim, 'name' => $student_name],
                    'message' => 'Presensi KELUAR berhasil! Sampai jumpa, ' . htmlspecialchars($student_name) . " (Durasi: {$duration}).",
                ];
            }
            return ['status' => 'error', 'action_taken' => 'error', 'message' => 'Gagal menyimpan presensi keluar.'];
        } catch (PDOException $e) {
            return ['status' => 'error', 'action_taken' => 'error', 'message' => 'Database Error: ' . $e->getMessage()];
        }
    }

    return [
        'status' => 'info',
        'action_taken' => 'completed',
        'time' => date('H:i:s', strtotime($existing['check_out'])),
        'student' => ['nim' => $student_nim, 'name' => $student_name],
        'message' => htmlspecialchars($student_name) . ' sudah menyelesaikan presensi masuk dan keluar hari ini.',
    ];
}

// ===== Admin Authentication (Database + password_verify) =====
function adminLogin($username, $password) {
    global $pdo;
    $username = trim((string)$username);
    if ($username === '' || $password === '') {
        return false;
    }
    try {
        $stmt = $pdo->prepare("SELECT id, username, password FROM admins WHERE username = ? LIMIT 1");
        $stmt->execute([$username]);
        $admin = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($admin && password_verify($password, $admin['password'])) {
            return ['id' => $admin['id'], 'username' => $admin['username']];
        }
    } catch (PDOException $e) {
        error_log("Admin login query error: " . $e->getMessage());
    }
    return false;
}

function updateAdminPassword($username, $currentPassword, $newPassword) {
    global $pdo;
    if (strlen($newPassword) < 6) {
        return ['ok' => false, 'message' => 'Password baru minimal 6 karakter.'];
    }
    $admin = adminLogin($username, $currentPassword);
    if (!$admin) {
        return ['ok' => false, 'message' => 'Password saat ini tidak sesuai.'];
    }
    try {
        $hash = password_hash($newPassword, PASSWORD_BCRYPT);
        $stmt = $pdo->prepare("UPDATE admins SET password = ? WHERE id = ?");
        $stmt->execute([$hash, $admin['id']]);
        return ['ok' => true, 'message' => 'Password admin berhasil diperbarui.'];
    } catch (PDOException $e) {
        return ['ok' => false, 'message' => 'Gagal mengubah password: ' . $e->getMessage()];
    }
}

// ===== Dashboard Stats, Analytics & Reports =====
function getDashboardStats() {
    global $pdo;
    $today = date('Y-m-d');
    $totalStudents = (int)$pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
    $stmtToday = $pdo->prepare("SELECT COUNT(DISTINCT student_id) FROM attendance WHERE DATE(attended_at) = ?");
    $stmtToday->execute([$today]);
    $todayAttendance = (int)$stmtToday->fetchColumn();
    $totalRecords = (int)$pdo->query("SELECT COUNT(*) FROM attendance")->fetchColumn();

    return [
        'total_students' => $totalStudents,
        'today_attendance' => $todayAttendance,
        'total_records' => $totalRecords,
    ];
}

function getRecentAttendanceToday($limit = 6) {
    global $pdo;
    $today = date('Y-m-d');
    $limit = max(1, (int)$limit);
    $stmt = $pdo->prepare("
        SELECT a.id, a.attended_at, a.check_out, a.status, s.nim, s.name
        FROM attendance a
        JOIN students s ON a.student_id = s.id
        WHERE DATE(a.attended_at) = ?
        ORDER BY COALESCE(a.check_out, a.attended_at) DESC
        LIMIT {$limit}
    ");
    $stmt->execute([$today]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getAttendanceRecords($filter = []) {
    global $pdo;
    $date = $filter['attended_at'] ?? date('Y-m-d');
    $stmt = $pdo->prepare("
        SELECT a.id, a.student_id, a.attended_at, a.check_out, s.name, s.nim, a.status
        FROM attendance a
        JOIN students s ON a.student_id = s.id
        WHERE DATE(a.attended_at) = ?
        ORDER BY a.attended_at ASC
    ");
    $stmt->execute([$date]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getAttendanceHistory($date = '', $search = '') {
    global $pdo;
    $conditions = [];
    $params = [];

    if ($date !== '') {
        $conditions[] = "DATE(a.attended_at) = ?";
        $params[] = $date;
    }
    if (trim($search) !== '') {
        $like = '%' . trim($search) . '%';
        $conditions[] = "(LOWER(s.nim) LIKE LOWER(?) OR LOWER(s.name) LIKE LOWER(?))";
        $params[] = $like;
        $params[] = $like;
    }

    $where = $conditions ? ('WHERE ' . implode(' AND ', $conditions)) : '';
    $stmt = $pdo->prepare("
        SELECT a.id, a.student_id, a.attended_at, a.check_out, a.status, s.nim, s.name
        FROM attendance a
        JOIN students s ON a.student_id = s.id
        {$where}
        ORDER BY a.attended_at DESC
        LIMIT 300
    ");
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getDailyAttendanceTrend($days = 7) {
    global $pdo;
    $days = max(3, min(30, (int)$days));
    $labStart = getLabStartTime();
    $startDate = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));

    $stmt = $pdo->prepare("
        SELECT DATE(attended_at) AS att_date, attended_at
        FROM attendance
        WHERE DATE(attended_at) >= ?
        ORDER BY attended_at ASC
    ");
    $stmt->execute([$startDate]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $buckets = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-{$i} days"));
        $buckets[$d] = [
            'date' => $d,
            'label' => date('d M', strtotime($d)),
            'total' => 0,
            'on_time' => 0,
            'late' => 0,
        ];
    }

    foreach ($rows as $r) {
        $d = $r['att_date'];
        if (!isset($buckets[$d])) {
            continue;
        }
        $buckets[$d]['total']++;
        if (isAttendanceLate($r['attended_at'], $labStart)) {
            $buckets[$d]['late']++;
        } else {
            $buckets[$d]['on_time']++;
        }
    }

    return array_values($buckets);
}

function getMonthlyRecap($yearMonth, $search = '') {
    global $pdo;
    if (!preg_match('/^\d{4}-\d{2}$/', $yearMonth)) {
        $yearMonth = date('Y-m');
    }
    $labStart = getLabStartTime();
    $monthStart = $yearMonth . '-01';
    $monthEnd = date('Y-m-t', strtotime($monthStart));

    $students = getAllStudents($search);
    $stmt = $pdo->prepare("
        SELECT student_id, attended_at, check_out
        FROM attendance
        WHERE DATE(attended_at) BETWEEN ? AND ?
    ");
    $stmt->execute([$monthStart, $monthEnd]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $byStudent = [];
    foreach ($rows as $r) {
        $sid = (int)$r['student_id'];
        if (!isset($byStudent[$sid])) {
            $byStudent[$sid] = [
                'total_days' => 0,
                'on_time_days' => 0,
                'late_days' => 0,
                'total_minutes' => 0,
                'checkin_secs_sum' => 0,
            ];
        }
        $byStudent[$sid]['total_days']++;
        if (isAttendanceLate($r['attended_at'], $labStart)) {
            $byStudent[$sid]['late_days']++;
        } else {
            $byStudent[$sid]['on_time_days']++;
        }
        $byStudent[$sid]['total_minutes'] += getDurationMinutes($r['attended_at'], $r['check_out']);
        $ts = strtotime($r['attended_at']);
        $byStudent[$sid]['checkin_secs_sum'] += ((int)date('H', $ts) * 3600) + ((int)date('i', $ts) * 60) + (int)date('s', $ts);
    }

    $recap = [];
    foreach ($students as $s) {
        $sid = (int)$s['id'];
        $agg = $byStudent[$sid] ?? [
            'total_days' => 0,
            'on_time_days' => 0,
            'late_days' => 0,
            'total_minutes' => 0,
            'checkin_secs_sum' => 0,
        ];
        $avgCheckin = '—';
        if ($agg['total_days'] > 0) {
            $avgSec = (int)round($agg['checkin_secs_sum'] / $agg['total_days']);
            $avgCheckin = sprintf('%02d:%02d', floor($avgSec / 3600), floor(($avgSec % 3600) / 60));
        }
        $hrs = (int)floor($agg['total_minutes'] / 60);
        $mins = $agg['total_minutes'] % 60;
        $totalDur = $agg['total_minutes'] > 0 ? ($hrs > 0 ? "{$hrs}j {$mins}m" : "{$mins}m") : '—';

        $recap[] = [
            'id' => $sid,
            'nim' => $s['nim'],
            'name' => $s['name'],
            'total_days' => $agg['total_days'],
            'on_time_days' => $agg['on_time_days'],
            'late_days' => $agg['late_days'],
            'total_duration' => $totalDur,
            'avg_checkin' => $avgCheckin,
        ];
    }

    usort($recap, function ($a, $b) {
        return $b['total_days'] <=> $a['total_days'] ?: strcmp($a['name'], $b['name']);
    });

    return $recap;
}
?>
