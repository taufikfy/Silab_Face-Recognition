<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/functions.php';

$response = ['status' => 'error', 'message' => 'Request tidak valid.'];
$cooldownSeconds = getCooldownSeconds();
$labStart = getLabStartTime();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nim = trim($_POST['identity'] ?? '');
    $action = $_POST['action'] ?? 'auto';

    if ($nim !== '') {
        $student = getStudentByNIM($nim);
        if ($student) {
            if ($action === 'auto') {
                $response = autoAttend($student['id'], $cooldownSeconds);
            } elseif ($action === 'checkin') {
                $response = checkIn($student['id']);
                $response['action_taken'] = 'checkin';
            } elseif ($action === 'checkout') {
                $response = checkOut($student['id']);
                $response['action_taken'] = 'checkout';
            } else {
                $response = ['status' => 'error', 'message' => 'Aksi tidak valid.'];
            }

            $response['stats'] = getDashboardStats();
            $recentRows = getRecentAttendanceToday(5);
            $response['recent'] = array_map(function ($row) use ($labStart) {
                return [
                    'nim' => $row['nim'],
                    'name' => $row['name'],
                    'status' => $row['status'],
                    'is_late' => isAttendanceLate($row['attended_at'], $labStart),
                    'time' => date('H:i', strtotime($row['check_out'] ?: $row['attended_at'])),
                ];
            }, $recentRows);
        } else {
            $response = [
                'status' => 'error',
                'action_taken' => 'not_registered',
                'message' => "Mahasiswa dengan NIM {$nim} belum terdaftar di database. Admin dapat menyinkronkan folder faces/."
            ];
        }
    } else {
        $response = ['status' => 'error', 'message' => 'Data identitas tidak lengkap.'];
    }
}

echo json_encode($response);
?>
