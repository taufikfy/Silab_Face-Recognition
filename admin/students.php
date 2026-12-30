<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    $action = $_POST['form_action'] ?? '';

    if (!verifyCsrfToken($csrf)) {
        $message = "Sesi keamanan tidak valid. Silakan muat ulang halaman.";
        $messageType = 'danger';
    } elseif ($action === 'delete' && isset($_POST['delete_id'])) {
        $deleteId = (int)$_POST['delete_id'];
        if ($deleteId > 0 && deleteStudent($deleteId)) {
            $message = "Data mahasiswa dan seluruh foto wajahnya berhasil dihapus.";
            $messageType = 'success';
        } else {
            $message = "Gagal menghapus data mahasiswa.";
            $messageType = 'danger';
        }
    } elseif ($action === 'edit' && isset($_POST['edit_id'])) {
        $editId = (int)$_POST['edit_id'];
        $editNim = $_POST['edit_nim'] ?? '';
        $editName = $_POST['edit_name'] ?? '';
        $photoFile = $_FILES['edit_photo'] ?? null;
        $res = updateStudent($editId, $editNim, $editName, $photoFile);
        $message = $res['message'];
        $messageType = $res['ok'] ? 'success' : 'danger';
    } elseif ($action === 'sync_faces') {
        $syncRes = syncFacesFolder();
        if ($syncRes['count'] > 0) {
            $message = "Berhasil menyinkronkan {$syncRes['count']} mahasiswa dari folder faces/: " . implode(', ', $syncRes['imported']);
            $messageType = 'success';
        } else {
            $message = "Semua foto valid di folder faces/ sudah terdaftar di database.";
            $messageType = 'info';
        }
    }
}

$search = trim($_GET['q'] ?? '');
$students = getAllStudents($search);
$activePage = 'students';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Kelola Mahasiswa — SILAB TIF UNISSULA</title>
    <script>
        (function(){const t=localStorage.getItem('silab_theme');if(t==='dark')document.documentElement.setAttribute('data-theme','dark');})();
    </script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet" />
    <link href="../assets/css/style.css?v=3" rel="stylesheet" />
</head>
<body>
    <?php include __DIR__ . '/_navbar.php'; ?>

    <main class="container py-4">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
            <div>
                <h1 class="h4 fw-bold mb-1">Kelola Mahasiswa</h1>
                <p class="text-muted small mb-0">Kelola profil mahasiswa, edit identitas/foto, atau sinkronkan folder <code>faces/</code>.</p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <form method="post" class="d-inline">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>" />
                    <input type="hidden" name="form_action" value="sync_faces" />
                    <button type="submit" class="btn btn-soft btn-sm px-3 py-2 d-inline-flex align-items-center gap-2">
                        <i class="bi bi-arrow-repeat"></i>
                        <span>Sinkronkan faces/</span>
                    </button>
                </form>
                <a href="../pages/register.php" class="btn btn-brand btn-sm px-3 py-2 d-inline-flex align-items-center gap-2">
                    <i class="bi bi-person-plus-fill"></i>
                    <span>Tambah Mahasiswa</span>
                </a>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="status-banner <?= $messageType ?> justify-content-start mb-4" role="status">
                <i class="bi <?= $messageType === 'success' ? 'bi-check-circle-fill' : ($messageType === 'info' ? 'bi-info-circle-fill' : 'bi-exclamation-triangle-fill') ?>"></i>
                <span><?= htmlspecialchars($message) ?></span>
            </div>
        <?php endif; ?>

        <!-- Search Card -->
        <div class="modern-card mb-4">
            <div class="modern-card-body py-3">
                <form method="get" class="row g-2 align-items-center">
                    <div class="col-sm-8 col-md-6">
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                            <input
                                type="text"
                                class="form-control"
                                name="q"
                                placeholder="Cari berdasarkan NIM atau nama mahasiswa..."
                                value="<?= htmlspecialchars($search) ?>"
                            />
                        </div>
                    </div>
                    <div class="col-12 col-sm-auto d-grid">
                        <button type="submit" class="btn btn-brand px-3" style="min-height: 44px;">Cari</button>
                    </div>
                    <?php if ($search !== ''): ?>
                        <div class="col-12 col-sm-auto d-grid">
                            <a href="students.php" class="btn btn-soft px-3 d-inline-flex align-items-center justify-content-center" style="min-height: 44px;">Reset</a>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <!-- Students Table -->
        <div class="modern-card">
            <div class="modern-card-header">
                <h2 class="h6 fw-bold mb-0">Daftar Mahasiswa</h2>
                <span class="badge rounded-pill text-bg-light border"><?= count($students) ?> mahasiswa</span>
            </div>
            <div class="table-responsive">
                <table class="table modern-table align-middle">
                    <thead>
                        <tr>
                            <th>Foto</th>
                            <th>NIM</th>
                            <th>Nama Lengkap</th>
                            <th>Sampel Wajah</th>
                            <th>Tanggal Daftar</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($students)): ?>
                            <tr>
                                <td colspan="6">
                                    <div class="empty-state">
                                        <i class="bi bi-people"></i>
                                        <div class="fw-semibold text-dark mb-1">
                                            <?= $search !== '' ? 'Mahasiswa tidak ditemukan' : 'Belum ada mahasiswa terdaftar' ?>
                                        </div>
                                        <p class="small mb-3">
                                            <?= $search !== '' ? 'Coba kata kunci pencarian lain.' : 'Tambahkan mahasiswa baru atau klik Sinkronkan faces/ untuk mengimpor foto yang sudah ada.' ?>
                                        </p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($students as $student):
                                $rawPhoto = trim((string) ($student['photo'] ?? ''));
                                $isDataUri = str_starts_with($rawPhoto, 'data:image/');
                                $photoFile = $isDataUri ? '' : basename($rawPhoto);
                                $photoExists = $isDataUri || ($photoFile !== '' && is_file(__DIR__ . '/../faces/' . $photoFile));
                                $photoSrc = $isDataUri ? $rawPhoto : '../faces/' . rawurlencode($photoFile);
                                $initials = strtoupper(substr(trim($student['name']), 0, 2));
                                $photoCount = getStudentPhotoCount($student['nim'], $rawPhoto);
                            ?>
                                <tr>
                                    <td>
                                        <?php if ($photoExists): ?>
                                            <img src="<?= htmlspecialchars($photoSrc) ?>" alt="<?= htmlspecialchars($student['name']) ?>" class="student-thumb" />
                                        <?php else: ?>
                                            <span class="avatar-initials"><?= htmlspecialchars($initials) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="font-mono-num fw-semibold"><?= htmlspecialchars($student['nim']) ?></td>
                                    <td class="fw-medium"><?= htmlspecialchars($student['name']) ?></td>
                                    <td>
                                        <span class="badge rounded-pill text-bg-light border font-mono-num">
                                            <i class="bi bi-images me-1 text-primary"></i><?= $photoCount ?> foto
                                        </span>
                                    </td>
                                    <td class="small text-muted font-mono-num">
                                        <?= !empty($student['ragister_at']) ? date('d M Y H:i', strtotime($student['ragister_at'])) : '—' ?>
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <button
                                            type="button"
                                            class="btn btn-soft btn-sm me-1 btn-edit-student"
                                            data-id="<?= (int)$student['id'] ?>"
                                            data-nim="<?= htmlspecialchars($student['nim']) ?>"
                                            data-name="<?= htmlspecialchars($student['name']) ?>"
                                        >
                                            <i class="bi bi-pencil-square"></i>
                                            <span class="d-none d-sm-inline ms-1">Edit</span>
                                        </button>
                                        <form method="post" class="d-inline" onsubmit="return confirm('Hapus mahasiswa <?= htmlspecialchars($student['name'], ENT_QUOTES) ?> beserta semua foto wajahnya?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>" />
                                            <input type="hidden" name="form_action" value="delete" />
                                            <input type="hidden" name="delete_id" value="<?= (int)$student['id'] ?>" />
                                            <button type="submit" class="btn btn-outline-danger btn-sm">
                                                <i class="bi bi-trash3"></i>
                                                <span class="d-none d-sm-inline ms-1">Hapus</span>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <!-- Edit Student Modal -->
    <div class="modal fade" id="editStudentModal" tabindex="-1" aria-labelledby="editStudentModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>" />
                    <input type="hidden" name="form_action" value="edit" />
                    <input type="hidden" name="edit_id" id="edit_id" />

                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" id="editStudentModalLabel">Edit Data Mahasiswa</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="edit_nim" class="form-label">NIM</label>
                            <input type="text" class="form-control font-mono-num" id="edit_nim" name="edit_nim" required />
                        </div>
                        <div class="mb-3">
                            <label for="edit_name" class="form-label">Nama Lengkap</label>
                            <input type="text" class="form-control" id="edit_name" name="edit_name" required />
                        </div>
                        <div class="mb-2">
                            <label for="edit_photo" class="form-label">Ganti Foto Wajah (Opsional)</label>
                            <input type="file" class="form-control" id="edit_photo" name="edit_photo" accept="image/jpeg,image/png" />
                            <div class="form-text">Kosongkan jika tidak ingin mengganti foto. Mengubah NIM/nama otomatis menyinkronkan nama file foto.</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-brand">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <footer class="app-footer">
        <div class="container d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
            <span>&copy; <?= date('Y') ?> SILAB Teknik Informatika UNISSULA</span>
            <span>Panel Administrasi Presensi Wajah</span>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const modalEl = document.getElementById('editStudentModal');
            const editModal = new bootstrap.Modal(modalEl);

            document.querySelectorAll('.btn-edit-student').forEach(btn => {
                btn.addEventListener('click', () => {
                    document.getElementById('edit_id').value = btn.dataset.id;
                    document.getElementById('edit_nim').value = btn.dataset.nim;
                    document.getElementById('edit_name').value = btn.dataset.name;
                    document.getElementById('edit_photo').value = '';
                    editModal.show();
                });
            });
        });
    </script>
</body>
</html>
