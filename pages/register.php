<?php
require_once __DIR__ . '/../includes/functions.php';

ensureSessionStarted();

$error = '';
$success = '';
$nimValue = '';
$nameValue = '';
$deepfaceValidateUrl = trim((string) (getenv('DEEPFACE_VALIDATE_URL') ?: ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    $nim = trim($_POST['nim'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $photosRaw = [
        $_POST['face_data_1'] ?? ($_POST['face_data'] ?? ''),
        $_POST['face_data_2'] ?? '',
        $_POST['face_data_3'] ?? '',
    ];
    $descriptorsRaw = trim((string) ($_POST['face_descriptors'] ?? ''));
    $descriptorJson = null;
    if ($descriptorsRaw !== '') {
        $decodedDesc = json_decode($descriptorsRaw, true);
        if (is_array($decodedDesc) && !empty($decodedDesc)) {
            $descriptorJson = json_encode(array_values($decodedDesc));
        }
    }
    $nimValue = $nim;
    $nameValue = $name;

    if (!verifyCsrfToken($csrf)) {
        $error = "Sesi keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.";
    } elseif (empty($nim) || empty($name) || empty($photosRaw[0])) {
        $error = "NIM, nama lengkap, dan minimal 1 foto wajah (Depan) wajib diisi.";
    } else {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE nim = ?");
        $stmt->execute([$nim]);
        if ((int)$stmt->fetchColumn() > 0) {
            $error = "NIM '$nim' sudah terdaftar. Silakan gunakan NIM lain.";
        } else {
            $cleanName = sanitizeFilenamePart($name);
            $savedFiles = [];
            $primaryFilename = '';
            $facesDir = __DIR__ . '/../faces';
            $canWriteDisk = is_dir($facesDir) && is_writable($facesDir) && !getenv('VERCEL');
            $countSaved = 0;

            foreach ($photosRaw as $idx => $b64) {
                $b64 = trim($b64);
                if ($b64 === '') {
                    continue;
                }
                $cleanB64 = preg_replace('#^data:image/\w+;base64,#i', '', $b64);
                $cleanB64 = str_replace(' ', '+', $cleanB64);
                $decoded = base64_decode($cleanB64, true);
                if ($decoded === false || strlen($decoded) < 100) {
                    continue;
                }

                if ($canWriteDisk) {
                    $slotNum = $idx + 1;
                    $filename = $slotNum === 1
                        ? "{$nim}_{$cleanName}.jpg"
                        : "{$nim}_{$cleanName}__{$slotNum}.jpg";
                    $targetPath = $facesDir . '/' . $filename;
                    if (@file_put_contents($targetPath, $decoded) !== false) {
                        $savedFiles[] = $targetPath;
                        $countSaved++;
                        if ($primaryFilename === '') {
                            $primaryFilename = $filename;
                        }
                    }
                } else {
                    $countSaved++;
                    if ($primaryFilename === '') {
                        $primaryFilename = 'data:image/jpeg;base64,' . $cleanB64;
                    }
                }
            }

            if ($primaryFilename !== '') {
                if (registerStudent($nim, $name, $primaryFilename, $descriptorJson)) {
                    clearDeepFaceCache();
                    $success = "Mahasiswa '$name' (NIM: $nim) berhasil diregistrasi dengan {$countSaved} foto wajah!";
                    $nimValue = '';
                    $nameValue = '';
                } else {
                    $error = "Gagal menyimpan data ke database.";
                    foreach ($savedFiles as $path) {
                        @unlink($path);
                    }
                }
            } else {
                $error = "Gagal menyimpan foto wajah. Pastikan foto berhasil diambil lalu coba lagi.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Registrasi Mahasiswa — SILAB TIF UNISSULA</title>
    <script>
        (function(){const t=localStorage.getItem('silab_theme');if(t==='dark')document.documentElement.setAttribute('data-theme','dark');})();
    </script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet" />
    <link href="../assets/css/style.css?v=3" rel="stylesheet" />
</head>
<body>
    <header class="app-navbar">
        <div class="container d-flex align-items-center justify-content-between gap-2">
            <a class="brand-wrap" href="../index.php">
                <span class="brand-icon" aria-hidden="true">
                    <i class="bi bi-person-bounding-box"></i>
                </span>
                <span>
                    <span class="brand-title">SILAB TIF UNISSULA</span>
                    <span class="brand-subtitle">Registrasi Mahasiswa</span>
                </span>
            </a>

            <div class="d-flex align-items-center gap-2">
                <button type="button" id="themeToggleBtn" class="btn btn-soft btn-sm px-2" style="min-height:40px;min-width:40px;" title="Ganti tema Gelap / Terang" aria-label="Ganti tema Gelap atau Terang">
                    <i class="bi bi-moon-stars-fill"></i>
                </button>
                <a href="../index.php" class="nav-pill-link flex-shrink-0 text-nowrap">
                    <i class="bi bi-arrow-left"></i>
                    <span>Kembali<span class="d-none d-sm-inline"> ke Presensi</span></span>
                </a>
                <a href="login.php" class="btn btn-brand btn-sm px-3 py-2 d-none d-sm-inline-flex align-items-center gap-2">
                    <i class="bi bi-shield-lock"></i>
                    <span>Admin</span>
                </a>
            </div>
        </div>
    </header>

    <main class="container py-4">
        <div class="mb-4">
            <h1 class="h4 fw-bold mb-1">Pendaftaran Mahasiswa Baru</h1>
            <p class="text-muted small mb-0">Ambil 1–3 sudut foto wajah yang tervalidasi AI (Depan, Agak Kiri, Agak Kanan) untuk akurasi pengenalan tertinggi.</p>
        </div>

        <?php if ($error): ?>
            <div class="status-banner danger justify-content-start mb-4" role="alert">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <span><?= htmlspecialchars($error) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="status-banner success justify-content-between flex-wrap mb-4" role="status">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-check-circle-fill"></i>
                    <span><?= htmlspecialchars($success) ?></span>
                </div>
                <a href="../index.php" class="btn btn-sm btn-success px-3">Lanjut ke Presensi</a>
            </div>
        <?php endif; ?>

        <form method="post" id="registration-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>" />
            <input type="hidden" id="face_data_1" name="face_data_1" />
            <input type="hidden" id="face_data_2" name="face_data_2" />
            <input type="hidden" id="face_data_3" name="face_data_3" />
            <input type="hidden" id="face_descriptors" name="face_descriptors" />

            <div class="row g-4 align-items-start">
                <!-- Left: Student Identity Form -->
                <div class="col-lg-5">
                    <div class="modern-card">
                        <div class="modern-card-header">
                            <h2 class="h6 fw-bold mb-0 d-flex align-items-center gap-2">
                                <i class="bi bi-person-vcard text-primary"></i>
                                <span>Data Identitas</span>
                            </h2>
                        </div>
                        <div class="modern-card-body">
                            <div class="mb-3">
                                <label for="nim" class="form-label">Nomor Induk Mahasiswa (NIM)</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-hash"></i></span>
                                    <input
                                        type="text"
                                        class="form-control font-mono-num"
                                        id="nim"
                                        name="nim"
                                        placeholder="Contoh: 32602200027"
                                        value="<?= htmlspecialchars($nimValue) ?>"
                                        required
                                    />
                                </div>
                            </div>

                            <div class="mb-4">
                                <label for="name" class="form-label">Nama Lengkap</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-person"></i></span>
                                    <input
                                        type="text"
                                        class="form-control"
                                        id="name"
                                        name="name"
                                        placeholder="Masukkan nama lengkap mahasiswa"
                                        value="<?= htmlspecialchars($nameValue) ?>"
                                        required
                                    />
                                </div>
                            </div>

                            <!-- 3-Angle Slot Thumbnails -->
                            <div class="mb-4">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="form-label mb-0">Slot Foto Wajah (1 wajib, 3 disarankan)</span>
                                    <span id="photo-count-badge" class="badge rounded-pill text-bg-light border">0 / 3</span>
                                </div>
                                <div class="angle-grid">
                                    <div class="angle-slot active" data-slot="1" id="slot-card-1">
                                        <button type="button" class="angle-retake-btn d-none" data-clear="1" title="Hapus slot 1">&times;</button>
                                        <div class="angle-slot-thumb" id="slot-thumb-1"><i class="bi bi-person-fill"></i></div>
                                        <div class="angle-slot-label">1. Depan *</div>
                                    </div>
                                    <div class="angle-slot" data-slot="2" id="slot-card-2">
                                        <button type="button" class="angle-retake-btn d-none" data-clear="2" title="Hapus slot 2">&times;</button>
                                        <div class="angle-slot-thumb" id="slot-thumb-2"><i class="bi bi-arrow-left-circle"></i></div>
                                        <div class="angle-slot-label">2. Agak Kiri</div>
                                    </div>
                                    <div class="angle-slot" data-slot="3" id="slot-card-3">
                                        <button type="button" class="angle-retake-btn d-none" data-clear="3" title="Hapus slot 3">&times;</button>
                                        <div class="angle-slot-thumb" id="slot-thumb-3"><i class="bi bi-arrow-right-circle"></i></div>
                                        <div class="angle-slot-label">3. Agak Kanan</div>
                                    </div>
                                </div>
                            </div>

                            <button type="submit" id="register-btn" class="btn btn-brand btn-action w-100" disabled>
                                <i class="bi bi-person-check-fill"></i>
                                <span>Simpan &amp; Daftarkan Mahasiswa</span>
                            </button>

                            <p class="small text-muted text-center mt-3 mb-0">
                                Minimal foto <strong>1. Depan</strong> harus tervalidasi wajah sebelum mendaftar.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Right: Live Face-Validated Capture -->
                <div class="col-lg-7">
                    <div class="modern-card">
                        <div class="modern-card-header flex-wrap">
                            <h2 class="h6 fw-bold mb-0 d-flex align-items-center gap-2">
                                <i class="bi bi-camera-fill text-primary"></i>
                                <span>Kamera &amp; Validasi Wajah</span>
                            </h2>
                            <span id="live-face-pill" class="badge rounded-pill text-bg-light border">Memuat detektor...</span>
                        </div>
                        <div class="modern-card-body">
                            <div class="camera-stage">
                                <div class="video-container mb-3" id="reg-viewport">
                                    <span class="camera-badge" id="slot-guide-badge">
                                        <span class="live-dot" aria-hidden="true"></span>
                                        <span>Target: 1. Hadap Depan</span>
                                    </span>
                                    <video id="video" autoplay muted playsinline></video>
                                    <canvas id="canvas"></canvas>
                                    <div class="scan-overlay" aria-hidden="true">
                                        <div class="scan-frame">
                                            <span class="scan-corner-bl"></span>
                                            <span class="scan-corner-br"></span>
                                        </div>
                                    </div>
                                </div>

                                <div id="detection-status" class="status-banner info mb-3" role="status">
                                    <i class="bi bi-camera-video"></i>
                                    <span>Menghubungkan ke kamera...</span>
                                </div>

                                <button type="button" id="capture-btn" class="btn btn-brand btn-action w-100" disabled>
                                    <i class="bi bi-camera-fill"></i>
                                    <span id="capture-btn-label">Ambil Foto 1 (Hadap Depan)</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </main>

    <footer class="app-footer">
        <div class="container d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
            <span>&copy; <?= date('Y') ?> SILAB Teknik Informatika UNISSULA</span>
            <span>Multi-Angle Face Registration &amp; AI Face Validation</span>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/face-api.js@0.22.2/dist/face-api.js"></script>
    <script>
        const VALIDATE_API_URL = <?= json_encode($deepfaceValidateUrl, JSON_UNESCAPED_SLASHES) ?>;

        document.addEventListener('DOMContentLoaded', () => {
            const themeBtn = document.getElementById('themeToggleBtn');
            function syncThemeIcon() {
                const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
                themeBtn.querySelector('i').className = isDark ? 'bi bi-sun-fill text-warning' : 'bi bi-moon-stars-fill';
            }
            syncThemeIcon();
            themeBtn.addEventListener('click', () => {
                const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
                if (isDark) {
                    document.documentElement.removeAttribute('data-theme');
                    localStorage.setItem('silab_theme', 'light');
                } else {
                    document.documentElement.setAttribute('data-theme', 'dark');
                    localStorage.setItem('silab_theme', 'dark');
                }
                syncThemeIcon();
            });

            const video = document.getElementById('video');
            const canvas = document.getElementById('canvas');
            const viewport = document.getElementById('reg-viewport');
            const detectionStatus = document.getElementById('detection-status');
            const liveFacePill = document.getElementById('live-face-pill');
            const slotGuideBadge = document.getElementById('slot-guide-badge');
            const photoCountBadge = document.getElementById('photo-count-badge');
            const captureBtn = document.getElementById('capture-btn');
            const captureBtnLabel = document.getElementById('capture-btn-label');
            const registerBtn = document.getElementById('register-btn');

            const slotTitles = {
                1: '1. Hadap Depan',
                2: '2. Sedikit ke Kiri',
                3: '3. Sedikit ke Kanan'
            };

            let activeSlot = 1;
            let capturedSlots = { 1: '', 2: '', 3: '' };
            let capturedDescriptors = { 1: null, 2: null, 3: null };
            let modelsLoaded = false;
            let recognitionReady = false;
            let lastFaceCount = -1;
            let detectTimer = null;
            let detecting = false;

            function syncDescriptorsInput() {
                const list = [1, 2, 3].map(s => capturedDescriptors[s]).filter(Boolean);
                const el = document.getElementById('face_descriptors');
                if (el) el.value = list.length ? JSON.stringify(list) : '';
            }

            function setStatus(type, icon, text) {
                detectionStatus.className = `status-banner ${type} mb-3`;
                detectionStatus.innerHTML = `<i class="bi ${icon}"></i><span>${text}</span>`;
            }

            function refreshSlotsUI() {
                let count = 0;
                [1, 2, 3].forEach(slot => {
                    const card = document.getElementById(`slot-card-${slot}`);
                    const thumb = document.getElementById(`slot-thumb-${slot}`);
                    const clearBtn = card.querySelector('.angle-retake-btn');
                    const input = document.getElementById(`face_data_${slot}`);
                    const data = capturedSlots[slot];
                    input.value = data;

                    card.classList.remove('active', 'captured');
                    if (data) {
                        count++;
                        card.classList.add('captured');
                        thumb.innerHTML = `<img src="${data}" alt="Foto sudut ${slot}" />`;
                        clearBtn.classList.remove('d-none');
                    } else {
                        const icons = { 1: 'bi-person-fill', 2: 'bi-arrow-left-circle', 3: 'bi-arrow-right-circle' };
                        thumb.innerHTML = `<i class="bi ${icons[slot]}"></i>`;
                        clearBtn.classList.add('d-none');
                    }
                    if (slot === activeSlot) {
                        card.classList.add('active');
                    }
                });

                photoCountBadge.textContent = `${count} / 3`;
                slotGuideBadge.innerHTML = `<span class="live-dot" aria-hidden="true"></span><span>Target: ${slotTitles[activeSlot]}</span>`;
                captureBtnLabel.textContent = capturedSlots[activeSlot]
                    ? `Ambil Ulang Foto ${activeSlot} (${slotTitles[activeSlot].slice(3)})`
                    : `Ambil Foto ${activeSlot} (${slotTitles[activeSlot].slice(3)})`;
                registerBtn.disabled = !capturedSlots[1];
            }

            document.querySelectorAll('.angle-slot').forEach(el => {
                el.addEventListener('click', (e) => {
                    if (e.target.closest('.angle-retake-btn')) return;
                    activeSlot = parseInt(el.dataset.slot, 10);
                    refreshSlotsUI();
                });
            });

            document.querySelectorAll('.angle-retake-btn').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const slot = parseInt(btn.dataset.clear, 10);
                    capturedSlots[slot] = '';
                    capturedDescriptors[slot] = null;
                    syncDescriptorsInput();
                    activeSlot = slot;
                    refreshSlotsUI();
                });
            });

            async function initCameraAndModels() {
                const weightsUri = 'https://raw.githubusercontent.com/justadudewhohacks/face-api.js/refs/heads/master/weights';
                try {
                    await faceapi.nets.tinyFaceDetector.loadFromUri(weightsUri);
                    modelsLoaded = true;
                    Promise.all([
                        faceapi.nets.faceLandmark68TinyNet.loadFromUri(weightsUri),
                        faceapi.nets.faceRecognitionNet.loadFromUri(weightsUri)
                    ]).then(() => {
                        recognitionReady = true;
                    }).catch(() => {
                        recognitionReady = false;
                    });
                } catch (e) {
                    liveFacePill.textContent = 'Validasi Kamera';
                }

                try {
                    const stream = await navigator.mediaDevices.getUserMedia({
                        video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 } }
                    });
                    video.srcObject = stream;
                    setStatus('success', 'bi-check-circle-fill', 'Kamera siap. Pastikan 1 wajah terlihat jelas di tengah bingkai.');
                    captureBtn.disabled = false;

                    video.onloadedmetadata = () => {
                        canvas.width = viewport.offsetWidth || 480;
                        canvas.height = viewport.offsetHeight || 360;
                        if (modelsLoaded) {
                            detectTimer = setInterval(async () => {
                                if (detecting || !video.srcObject) return;
                                detecting = true;
                                try {
                                    const size = { width: canvas.width, height: canvas.height };
                                    faceapi.matchDimensions(canvas, size);
                                    const dets = await faceapi.detectAllFaces(video, new faceapi.TinyFaceDetectorOptions({ scoreThreshold: 0.5 }));
                                    const resized = faceapi.resizeResults(dets, size);
                                    const ctx = canvas.getContext('2d');
                                    ctx.clearRect(0, 0, canvas.width, canvas.height);
                                    faceapi.draw.drawDetections(canvas, resized);
                                    lastFaceCount = resized.length;

                                    if (resized.length === 1) {
                                        liveFacePill.className = 'badge rounded-pill text-bg-success';
                                        liveFacePill.textContent = '1 Wajah Terdeteksi';
                                    } else if (resized.length > 1) {
                                        liveFacePill.className = 'badge rounded-pill text-bg-danger';
                                        liveFacePill.textContent = `${resized.length} Wajah (Maks 1)`;
                                    } else {
                                        liveFacePill.className = 'badge rounded-pill text-bg-warning';
                                        liveFacePill.textContent = 'Wajah Belum Terdeteksi';
                                    }
                                } finally {
                                    detecting = false;
                                }
                            }, 200);
                        }
                    };
                } catch (err) {
                    setStatus('danger', 'bi-camera-video-off-fill', 'Tidak dapat mengakses kamera. Pastikan izin kamera aktif.');
                    captureBtn.disabled = true;
                }
            }

            captureBtn.addEventListener('click', async () => {
                if (!(video.videoWidth > 0 && video.videoHeight > 0)) {
                    setStatus('warning', 'bi-hourglass-split', 'Kamera masih memuat...');
                    return;
                }
                if (modelsLoaded && lastFaceCount === 0) {
                    setStatus('danger', 'bi-exclamation-triangle-fill', 'Wajah tidak terdeteksi! Arahkan wajah ke bingkai kamera.');
                    return;
                }
                if (modelsLoaded && lastFaceCount > 1) {
                    setStatus('danger', 'bi-people-fill', 'Terdeteksi lebih dari 1 wajah. Pastikan hanya 1 orang di depan kamera.');
                    return;
                }

                const offCanvas = document.createElement('canvas');
                const maxDim = 420;
                const scale = Math.min(1, maxDim / Math.max(video.videoWidth, video.videoHeight));
                offCanvas.width = Math.round(video.videoWidth * scale);
                offCanvas.height = Math.round(video.videoHeight * scale);
                const ctx = offCanvas.getContext('2d');
                ctx.translate(offCanvas.width, 0);
                ctx.scale(-1, 1);
                ctx.drawImage(video, 0, 0, offCanvas.width, offCanvas.height);
                const imageData = offCanvas.toDataURL('image/jpeg', 0.84);

                captureBtn.disabled = true;
                const prevText = captureBtnLabel.textContent;
                captureBtnLabel.textContent = 'Mengekstrak fitur wajah AI...';

                // Ekstrak 128-D face embedding di browser (untuk Face Recognition live tanpa server GPU)
                let descriptorArr = null;
                if (recognitionReady) {
                    try {
                        const det = await faceapi
                            .detectSingleFace(offCanvas, new faceapi.TinyFaceDetectorOptions({ scoreThreshold: 0.45 }))
                            .withFaceLandmarks(true)
                            .withFaceDescriptor();
                        if (det && det.descriptor) {
                            descriptorArr = Array.from(det.descriptor, v => Math.round(v * 100000) / 100000);
                        }
                    } catch (e) {
                        descriptorArr = null;
                    }
                }

                // Validasi server via Flask /validate-face (hanya jika DEEPFACE_VALIDATE_URL dikonfigurasi)
                let serverValid = true;
                let serverMsg = '';
                if (VALIDATE_API_URL) {
                    try {
                        const res = await fetch(VALIDATE_API_URL, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ image: imageData.split(',')[1] })
                        });
                        if (res.ok) {
                            const vData = await res.json();
                            serverValid = !!vData.valid;
                            serverMsg = vData.message || '';
                        }
                    } catch (e) {
                        // Fallback ke validasi client face-api.js
                    }
                }

                captureBtn.disabled = false;
                captureBtnLabel.textContent = prevText;

                if (!serverValid) {
                    setStatus('danger', 'bi-exclamation-triangle-fill', serverMsg || 'Foto wajah tidak valid. Silakan ulangi.');
                    return;
                }

                capturedSlots[activeSlot] = imageData;
                capturedDescriptors[activeSlot] = descriptorArr;
                syncDescriptorsInput();
                setStatus('success', 'bi-patch-check-fill', `Foto ${slotTitles[activeSlot]} berhasil diambil & diekstrak fitur AI-nya!`);

                // Otomatis pindah ke slot berikutnya yang masih kosong
                const nextEmpty = [1, 2, 3].find(s => !capturedSlots[s]);
                if (nextEmpty) {
                    activeSlot = nextEmpty;
                }
                refreshSlotsUI();
            });

            window.addEventListener('beforeunload', () => {
                if (detectTimer) clearInterval(detectTimer);
                if (video.srcObject) video.srcObject.getTracks().forEach(t => t.stop());
            });

            refreshSlotsUI();
            initCameraAndModels();
        });
    </script>
</body>
</html>
