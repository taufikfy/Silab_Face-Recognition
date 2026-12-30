<?php
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $payload = json_decode($raw ?: '', true);
    $nim = trim((string) ($payload['nim'] ?? ''));
    $descriptors = $payload['descriptors'] ?? null;

    if ($nim !== '' && is_array($descriptors) && !empty($descriptors)) {
        // Only cache descriptor if the student doesn't already have one stored
        $existing = getStudentWithDescriptorByNIM($nim);
        if ($existing && empty($existing['face_descriptor'])) {
            $ok = updateStudentFaceDescriptor($nim, json_encode($descriptors));
            echo json_encode(['ok' => $ok]);
            exit;
        }
    }
    echo json_encode(['ok' => false]);
    exit;
}

$rows = getAllStudentsWithDescriptors();
$items = [];

foreach ($rows as $row) {
    $photo = trim((string) ($row['photo'] ?? ''));
    $photoUrl = '';
    if (str_starts_with($photo, 'data:image/')) {
        $photoUrl = $photo;
    } elseif ($photo !== '') {
        $safeFile = basename($photo);
        if (is_file(__DIR__ . '/../faces/' . $safeFile)) {
            $photoUrl = 'faces/' . rawurlencode($safeFile);
        }
    }

    $descriptors = [];
    if (!empty($row['face_descriptor'])) {
        $decoded = json_decode((string) $row['face_descriptor'], true);
        if (is_array($decoded)) {
            // Support either [[...128 floats...], ...] or single [...128 floats...]
            if (isset($decoded[0]) && is_array($decoded[0])) {
                $descriptors = $decoded;
            } elseif (count($decoded) === 128) {
                $descriptors = [$decoded];
            }
        }
    }

    $items[] = [
        'id'          => (int) $row['id'],
        'nim'         => (string) $row['nim'],
        'name'        => (string) $row['name'],
        'photo_url'   => $photoUrl,
        'descriptors' => $descriptors,
    ];
}

echo json_encode([
    'status'   => 'ok',
    'count'    => count($items),
    'students' => $items,
]);
