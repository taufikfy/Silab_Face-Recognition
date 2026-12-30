<?php
require_once __DIR__ . '/includes/functions.php';

$stats = getDashboardStats();
$recentAttendance = getRecentAttendanceToday(5);
$deepfaceApiUrl = trim((string) (getenv('DEEPFACE_API_URL') ?: ''));
$useDeepfaceApi = $deepfaceApiUrl !== '';
$deepfaceHealthUrl = $useDeepfaceApi
    ? (getenv('DEEPFACE_HEALTH_URL') ?: preg_replace('#/verify$#', '/health', $deepfaceApiUrl))
    : '';
$cooldownSeconds = getCooldownSeconds();
$labStartTime = getLabStartTime();
$autoScanEnabled = isAutoScanEnabled();
$antiSpoofEnabled = isAntiSpoofEnabled();
$serverTimeIso = date('c');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>SILAB TIF UNISSULA — Presensi Wajah Otomatis</title>
    <script>
        (function(){const t=localStorage.getItem('silab_theme');if(t==='dark')document.documentElement.setAttribute('data-theme','dark');})();
    </script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet" />
    <link href="assets/css/style.css?v=3" rel="stylesheet" />
</head>
<body>
    <!-- Sticky Frosted Navbar -->
    <header class="app-navbar">
        <div class="container d-flex align-items-center justify-content-between gap-2 flex-wrap">
            <a class="brand-wrap" href="index.php">
                <span class="brand-icon" aria-hidden="true">
                    <i class="bi bi-person-bounding-box"></i>
                </span>
                <span>
                    <span class="brand-title">SILAB TIF UNISSULA</span>
                    <span class="brand-subtitle">Sistem Presensi Wajah</span>
                </span>
            </a>

            <div class="d-flex align-items-center gap-2 ms-auto flex-wrap justify-content-end">
                <span id="api-status-pill" class="api-status-pill" title="Status DeepFace Python API">
                    <span class="api-dot" aria-hidden="true"></span>
                    <span id="api-status-text">Mengecek API...</span>
                </span>
                <div class="live-clock-pill d-none d-lg-inline-flex" title="Waktu Server (WIB)">
                    <span class="live-dot" aria-hidden="true"></span>
                    <span id="live-clock" class="font-mono-num"><?= date('d M Y • H:i:s') ?> WIB</span>
                </div>
                <button type="button" id="kioskFullscreenBtn" class="btn btn-soft btn-sm px-2 d-none d-md-inline-flex align-items-center justify-content-center" style="min-height:40px;min-width:40px;" title="Mode Fullscreen Kiosk" aria-label="Mode Fullscreen Kiosk">
                    <i class="bi bi-arrows-fullscreen"></i>
                </button>
                <button type="button" id="themeToggleBtn" class="btn btn-soft btn-sm px-2 d-inline-flex align-items-center justify-content-center" style="min-height:40px;min-width:40px;" title="Ganti tema Gelap / Terang" aria-label="Ganti tema Gelap atau Terang">
                    <i class="bi bi-moon-stars-fill"></i>
                </button>
                <a href="pages/register.php" class="nav-pill-link d-none d-sm-inline-flex">
                    <i class="bi bi-person-plus"></i>
                    <span>Registrasi</span>
                </a>
                <a href="pages/login.php" class="btn btn-brand btn-sm px-3 py-2 d-inline-flex align-items-center gap-2">
                    <i class="bi bi-shield-lock"></i>
                    <span>Admin</span>
                </a>
            </div>
        </div>
    </header>

    <main class="container py-3 py-md-4">
        <!-- Mobile Live Clock Bar -->
        <div class="d-flex d-lg-none justify-content-between align-items-center mb-3 gap-2 flex-wrap">
            <div class="live-clock-pill">
                <span class="live-dot" aria-hidden="true"></span>
                <span id="live-clock-mobile" class="font-mono-num"><?= date('d M Y • H:i:s') ?> WIB</span>
            </div>
            <a href="pages/register.php" class="btn btn-soft btn-sm d-sm-none">
                <i class="bi bi-person-plus me-1"></i>Registrasi
            </a>
        </div>

        <!-- KPI Stats Strip -->
        <section class="row g-2 g-md-3 mb-4 kpi-grid-mobile" aria-label="Statistik Presensi">
            <div class="col-4">
                <div class="kpi-card">
                    <div class="kpi-icon indigo">
                        <i class="bi bi-people-fill"></i>
                    </div>
                    <div>
                        <div class="kpi-label">Total Mahasiswa</div>
                        <div class="kpi-value" id="stat-students"><?= $stats['total_students'] ?></div>
                    </div>
                </div>
            </div>
            <div class="col-4">
                <div class="kpi-card">
                    <div class="kpi-icon emerald">
                        <i class="bi bi-person-check-fill"></i>
                    </div>
                    <div>
                        <div class="kpi-label">Hadir Hari Ini</div>
                        <div class="kpi-value" id="stat-today"><?= $stats['today_attendance'] ?></div>
                    </div>
                </div>
            </div>
            <div class="col-4">
                <div class="kpi-card">
                    <div class="kpi-icon sky">
                        <i class="bi bi-journal-check"></i>
                    </div>
                    <div>
                        <div class="kpi-label">Total Presensi</div>
                        <div class="kpi-value" id="stat-total"><?= $stats['total_records'] ?></div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Main Workspace Grid -->
        <div class="row g-4 align-items-start">
            <!-- Left Column: Unified Auto Face Scanner -->
            <div class="col-lg-7">
                <div class="modern-card">
                    <div class="modern-card-header flex-nowrap">
                        <div class="min-w-0">
                            <h1 class="h5 fw-bold mb-0">Presensi Wajah Otomatis</h1>
                            <p class="text-muted small mb-0">Masuk &amp; Keluar otomatis • Jam masuk lab <span class="font-mono-num fw-semibold"><?= htmlspecialchars($labStartTime) ?></span></p>
                        </div>
                        <button
                            type="button"
                            id="soundToggleBtn"
                            class="btn btn-soft btn-sm px-3 d-inline-flex align-items-center gap-2 flex-shrink-0"
                            style="min-height: 40px;"
                            title="Klik untuk aktifkan / matikan suara notifikasi"
                            aria-label="Aktifkan atau matikan suara notifikasi"
                        >
                            <i class="bi bi-volume-up-fill text-primary"></i>
                            <span id="soundToggleLabel" class="small fw-semibold d-none d-sm-inline">Suara Aktif</span>
                        </button>
                    </div>

                    <div class="modern-card-body">
                        <div class="camera-stage">
                            <div id="video-viewport" class="video-container mb-3">
                                <span id="camera-mode-badge" class="camera-badge">
                                    <span class="live-dot" aria-hidden="true"></span>
                                    <span>Auto-Scan Aktif</span>
                                </span>
                                <span id="liveness-badge" class="camera-badge-right">
                                    <i class="bi bi-shield-check text-info"></i>
                                    <span>Anti-Spoof Aktif</span>
                                </span>

                                <video id="video-main" autoplay muted playsinline></video>
                                <canvas id="canvas-main"></canvas>

                                <div class="scan-overlay" aria-hidden="true">
                                    <div class="scan-frame">
                                        <span class="scan-corner-bl"></span>
                                        <span class="scan-corner-br"></span>
                                    </div>
                                </div>

                                <div class="scan-progress-track" aria-hidden="true">
                                    <div id="scan-progress-bar" class="scan-progress-bar"></div>
                                </div>
                            </div>

                            <div id="status-main" class="status-banner info mb-3" role="status">
                                <i class="bi bi-hourglass-split"></i>
                                <span>Memuat kamera &amp; model deteksi wajah...</span>
                            </div>

                            <!-- Live Scan Result Feedback Card -->
                            <div id="result-main" class="mb-3"></div>

                            <!-- Manual Fallback Action Button -->
                            <button id="btn-scan-manual" class="btn btn-brand btn-action w-100" disabled>
                                <i class="bi bi-camera-fill"></i>
                                <span>Pindai Sekarang (Manual)</span>
                            </button>
                            <p id="scanner-hint" class="small text-muted text-center mt-2 mb-0">
                                Hadapkan wajah ke kamera lalu kedipkan mata sekali untuk verifikasi otomatis (anti-spoofing).
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Registration CTA + Live Activity + Guide -->
            <div class="col-lg-5 d-flex flex-column gap-4">
                <!-- Registration Hero CTA -->
                <div class="hero-cta-card">
                    <div class="d-flex align-items-start justify-content-between gap-3 mb-2">
                        <div>
                            <span class="badge bg-white bg-opacity-25 text-white mb-2">Mahasiswa Baru</span>
                            <h2 class="h5 fw-bold mb-1">Belum Terdaftar di Sistem?</h2>
                            <p class="small mb-3 text-white-50">
                                Daftarkan NIM, nama lengkap, dan hingga 3 sudut foto wajah agar akurasi pengenalan maksimal.
                            </p>
                        </div>
                        <i class="bi bi-person-badge fs-1 text-white-50 d-none d-sm-block" aria-hidden="true"></i>
                    </div>
                    <a href="pages/register.php" class="btn btn-light w-100 d-inline-flex align-items-center justify-content-center gap-2">
                        <i class="bi bi-person-plus-fill"></i>
                        <span>Daftar Mahasiswa Baru</span>
                    </a>
                </div>

                <!-- Today's Live Recent Attendance Feed -->
                <div class="modern-card">
                    <div class="modern-card-header">
                        <h2 class="h6 fw-bold mb-0 d-flex align-items-center gap-2">
                            <i class="bi bi-clock-history text-primary"></i>
                            <span>Aktivitas Hari Ini</span>
                        </h2>
                        <span id="recent-count-badge" class="badge rounded-pill text-bg-light border"><?= count($recentAttendance) ?> terbaru</span>
                    </div>
                    <div class="modern-card-body" id="recent-activity-list">
                        <?php if (empty($recentAttendance)): ?>
                            <div class="empty-state py-3">
                                <i class="bi bi-calendar2-check"></i>
                                <p class="small mb-0">Belum ada presensi tercatat hari ini.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($recentAttendance as $row):
                                $initials = strtoupper(substr(trim($row['name']), 0, 2));
                                $isLate = isAttendanceLate($row['attended_at'], $labStartTime);
                            ?>
                                <div class="activity-item">
                                    <div class="d-flex align-items-center gap-3 min-w-0">
                                        <span class="avatar-initials"><?= htmlspecialchars($initials) ?></span>
                                        <div class="text-truncate">
                                            <div class="fw-semibold text-truncate"><?= htmlspecialchars($row['name']) ?></div>
                                            <div class="small text-muted font-mono-num">
                                                <?= htmlspecialchars($row['nim']) ?>
                                                <?php if ($isLate): ?>
                                                    <span class="punctuality-pill late ms-1">Terlambat</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="text-end flex-shrink-0">
                                        <span class="status-pill <?= $row['status'] === 'masuk' ? 'masuk' : 'keluar' ?>">
                                            <?= htmlspecialchars($row['status']) ?>
                                        </span>
                                        <div class="small text-muted font-mono-num mt-1">
                                            <?= date('H:i', strtotime($row['check_out'] ?: $row['attended_at'])) ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Quick Guide -->
                <div class="modern-card">
                    <div class="modern-card-header">
                        <h2 class="h6 fw-bold mb-0 d-flex align-items-center gap-2">
                            <i class="bi bi-lightbulb text-warning"></i>
                            <span>Cara Kerja Otomatis</span>
                        </h2>
                    </div>
                    <div class="modern-card-body">
                        <ul class="step-list">
                            <li>
                                <span class="step-num">1</span>
                                <span>Hadapkan wajah ke kamera lalu <strong>kedipkan mata sekali</strong> (anti-spoofing mencegah foto palsu).</span>
                            </li>
                            <li>
                                <span class="step-num">2</span>
                                <span>Scan pertama hari ini otomatis dicatat <strong>Masuk</strong>, dan scan berikutnya otomatis <strong>Keluar</strong> dengan suara notifikasi.</span>
                            </li>
                            <li>
                                <span class="step-num">3</span>
                                <span>Jeda pengaman <strong><?= $cooldownSeconds >= 60 ? round($cooldownSeconds / 60) . ' menit' : $cooldownSeconds . ' detik' ?></strong> mencegah <em>double-scan</em> tidak sengaja.</span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <footer class="app-footer">
        <div class="container d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
            <span>&copy; <?= date('Y') ?> SILAB Teknik Informatika UNISSULA</span>
            <span>Sistem Presensi Wajah Otomatis • Anti-Spoofing &amp; Hands-Free</span>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/face-api.js@0.22.2/dist/face-api.js"></script>

    <script>
        const USE_DEEPFACE_API = <?= json_encode($useDeepfaceApi) ?>;
        const DEEPFACE_API_URL = <?= json_encode($deepfaceApiUrl, JSON_UNESCAPED_SLASHES) ?>;
        const DEEPFACE_HEALTH_URL = <?= json_encode($deepfaceHealthUrl, JSON_UNESCAPED_SLASHES) ?>;
        let browserFaceMatcher = null;
        let browserStudentMap = {};
        let recognitionLoaded = false;

        function setApiStatusPill(state, text) {
            const pill = document.getElementById('api-status-pill');
            const label = document.getElementById('api-status-text');
            if (pill) pill.className = `api-status-pill ${state}`;
            if (label) label.textContent = text;
        }

        // ===== Dark Mode & Fullscreen Kiosk Controls =====
        (function initThemeAndKiosk() {
            const themeBtn = document.getElementById('themeToggleBtn');
            const fsBtn = document.getElementById('kioskFullscreenBtn');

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

            if (fsBtn && document.documentElement.requestFullscreen) {
                fsBtn.addEventListener('click', () => {
                    if (!document.fullscreenElement) {
                        document.documentElement.requestFullscreen().catch(() => {});
                    } else {
                        document.exitFullscreen().catch(() => {});
                    }
                });
                document.addEventListener('fullscreenchange', () => {
                    const icon = fsBtn.querySelector('i');
                    icon.className = document.fullscreenElement ? 'bi bi-fullscreen-exit text-primary' : 'bi bi-arrows-fullscreen';
                });
            }
        })();

        // ===== Live API Health Monitor =====
        (function initApiHealthMonitor() {
            if (!USE_DEEPFACE_API) {
                setApiStatusPill('warming', 'Memuat Browser FaceNet...');
                return;
            }

            async function checkHealth() {
                try {
                    const ctrl = new AbortController();
                    const timer = setTimeout(() => ctrl.abort(), 3500);
                    const res = await fetch(DEEPFACE_HEALTH_URL, { signal: ctrl.signal });
                    clearTimeout(timer);
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    const data = await res.json();
                    if (data.model_ready) {
                        setApiStatusPill('online', `AI Online • ${data.model || 'DeepFace'}`);
                    } else {
                        setApiStatusPill('warming', `Memuat ${data.model || 'Model'}...`);
                    }
                } catch (e) {
                    setApiStatusPill('offline', 'AI Offline');
                }
            }
            checkHealth();
            setInterval(checkHealth, 15000);
        })();

        async function loadImageElement(src) {
            return new Promise((resolve, reject) => {
                const img = new Image();
                img.crossOrigin = 'anonymous';
                img.onload = () => resolve(img);
                img.onerror = reject;
                img.src = src;
            });
        }

        async function buildBrowserFaceMatcher() {
            if (USE_DEEPFACE_API || !recognitionLoaded) return;
            try {
                const res = await fetch('pages/faces_api.php', { cache: 'no-store' });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const payload = await res.json();
                const students = Array.isArray(payload.students) ? payload.students : [];
                const labeled = [];
                browserStudentMap = {};

                for (const st of students) {
                    browserStudentMap[st.nim] = st;
                    let vectors = [];
                    if (Array.isArray(st.descriptors) && st.descriptors.length > 0) {
                        vectors = st.descriptors
                            .filter(d => Array.isArray(d) && d.length === 128)
                            .map(d => new Float32Array(d));
                    } else if (st.photo_url) {
                        try {
                            const img = await loadImageElement(st.photo_url);
                            const det = await faceapi
                                .detectSingleFace(img, new faceapi.TinyFaceDetectorOptions({ scoreThreshold: 0.35 }))
                                .withFaceLandmarks(true)
                                .withFaceDescriptor();
                            if (det && det.descriptor) {
                                vectors = [det.descriptor];
                                // Cache 128-D descriptor back to Neon DB so future visits load instantaneously
                                fetch('pages/faces_api.php', {
                                    method: 'POST',
                                    headers: { 'Content-Type': 'application/json' },
                                    body: JSON.stringify({
                                        nim: st.nim,
                                        descriptors: [Array.from(det.descriptor, v => Math.round(v * 100000) / 100000)]
                                    })
                                }).catch(() => {});
                            }
                        } catch (imgErr) {
                            console.warn('Skip face seed image:', st.nim, imgErr);
                        }
                    }

                    if (vectors.length > 0) {
                        labeled.push(new faceapi.LabeledFaceDescriptors(st.nim, vectors));
                    }
                }

                browserFaceMatcher = labeled.length > 0
                    ? new faceapi.FaceMatcher(labeled, 0.56)
                    : null;

                setApiStatusPill('online', `AI Online • FaceNet (${labeled.length} wajah)`);
            } catch (err) {
                console.error('Failed to build browser face matcher:', err);
                setApiStatusPill('offline', 'AI Gagal Dimuat');
            }
        }

        async function verifyFaceInBrowser(captureCanvas, imageDataUrl) {
            if (!recognitionLoaded) {
                return { status: 'error', message: 'Model FaceNet browser masih dimuat. Tunggu sebentar lalu coba lagi.' };
            }
            if (!browserFaceMatcher) {
                await buildBrowserFaceMatcher();
            }
            const det = await faceapi
                .detectSingleFace(captureCanvas, new faceapi.TinyFaceDetectorOptions({ scoreThreshold: 0.45 }))
                .withFaceLandmarks(true)
                .withFaceDescriptor();

            if (!det || !det.descriptor) {
                return { status: 'error', message: 'Wajah tidak terdeteksi jelas di kamera. Pastikan pencahayaan cukup.' };
            }

            if (!browserFaceMatcher) {
                return { status: 'error', message: 'Belum ada wajah mahasiswa terdaftar. Silakan registrasi wajah terlebih dahulu.' };
            }

            const best = browserFaceMatcher.findBestMatch(det.descriptor);
            const rawB64 = imageDataUrl.split(',')[1] || '';
            if (!best || best.label === 'unknown') {
                return {
                    status: 'error',
                    message: 'Wajah tidak cocok dengan mahasiswa terdaftar. Klik menu Registrasi di kanan atas untuk mendaftarkan wajah Anda.',
                    framed_image: rawB64
                };
            }

            const matched = browserStudentMap[best.label] || {};
            return {
                status: 'success',
                identity: best.label,
                name: matched.name || best.label,
                distance: best.distance,
                framed_image: rawB64
            };
        }

        // ===== Live Server-Synced Clock (WIB) =====
        (function initLiveClock() {
            const serverStart = new Date(<?= json_encode($serverTimeIso) ?>).getTime();
            const clientStart = Date.now();
            const desktopClock = document.getElementById('live-clock');
            const mobileClock = document.getElementById('live-clock-mobile');
            const formatter = new Intl.DateTimeFormat('id-ID', {
                day: '2-digit',
                month: 'short',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hour12: false,
                timeZone: 'Asia/Jakarta'
            });

            function updateClock() {
                const now = new Date(serverStart + (Date.now() - clientStart));
                const formatted = formatter.format(now).replace(',', ' •') + ' WIB';
                if (desktopClock) desktopClock.textContent = formatted;
                if (mobileClock) mobileClock.textContent = formatted;
            }
            updateClock();
            setInterval(updateClock, 1000);
        })();

        // ===== State Kiosk Auto-Scanner + Liveness (Anti-Spoof) =====
        const REQUIRED_STABLE_FRAMES = 5;
        const DETECT_INTERVAL_MS = 140;
        const SUCCESS_COOLDOWN_MS = 4500;
        const RETRY_COOLDOWN_MS = 2800;

        let autoMode = <?= json_encode($autoScanEnabled) ?>;
        let livenessMode = <?= json_encode($antiSpoofEnabled) ?>;
        let soundEnabled = true;
        let modelsLoaded = false;
        let landmarksLoaded = false;
        let cameraReady = false;
        let isDetectingFrame = false;
        let isProcessing = false;
        let stableFrames = 0;
        let cooldownUntil = 0;
        let cooldownTotalMs = SUCCESS_COOLDOWN_MS;
        let activeStream = null;
        let detectionTimer = null;

        // Liveness tracker (Eye Aspect Ratio blink + subtle head yaw)
        let livenessState = {
            maxEar: 0,
            minEar: 1,
            sawBlinkDip: false,
            minYaw: 1,
            maxYaw: 0,
            passed: false
        };

        function resetLiveness() {
            livenessState = { maxEar: 0, minEar: 1, sawBlinkDip: false, minYaw: 1, maxYaw: 0, passed: false };
        }

        function distPt(a, b) {
            return Math.hypot(a.x - b.x, a.y - b.y);
        }

        function computeEAR(eye) {
            if (!eye || eye.length < 6) return 0.3;
            const v1 = distPt(eye[1], eye[5]);
            const v2 = distPt(eye[2], eye[4]);
            const h = distPt(eye[0], eye[3]);
            return h > 0 ? (v1 + v2) / (2.0 * h) : 0.3;
        }

        const videoEl = document.getElementById('video-main');
        const canvasEl = document.getElementById('canvas-main');
        const viewportEl = document.getElementById('video-viewport');
        const modeBadgeEl = document.getElementById('camera-mode-badge');
        const livenessBadgeEl = document.getElementById('liveness-badge');
        const progressBarEl = document.getElementById('scan-progress-bar');
        const statusEl = document.getElementById('status-main');
        const resultEl = document.getElementById('result-main');
        const btnManual = document.getElementById('btn-scan-manual');
        const soundToggleBtn = document.getElementById('soundToggleBtn');
        const soundToggleLabel = document.getElementById('soundToggleLabel');
        const scannerHintEl = document.getElementById('scanner-hint');

        // ===== Audio & Voice Announcement Engine (Chime + TTS Bahasa Indonesia) =====
        let sharedAudioCtx = null;
        let preferredVoice = null;

        function ensureAudioContext() {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return null;
            if (!sharedAudioCtx) {
                sharedAudioCtx = new AudioCtx();
            }
            if (sharedAudioCtx.state === 'suspended') {
                sharedAudioCtx.resume().catch(() => {});
            }
            return sharedAudioCtx;
        }

        function loadPreferredVoice() {
            if (!('speechSynthesis' in window)) return;
            const voices = window.speechSynthesis.getVoices() || [];
            preferredVoice =
                voices.find(v => /^id[-_]/i.test(v.lang) && /google|gadis|ardi|natural|online/i.test(v.name)) ||
                voices.find(v => /^id[-_]/i.test(v.lang)) ||
                voices.find(v => /indonesia/i.test(v.name)) ||
                null;
        }

        if ('speechSynthesis' in window) {
            loadPreferredVoice();
            window.speechSynthesis.onvoiceschanged = loadPreferredVoice;
        }

        ['click', 'keydown', 'touchstart'].forEach(evt => {
            window.addEventListener(evt, () => {
                ensureAudioContext();
                loadPreferredVoice();
            }, { once: true, passive: true });
        });

        function playChime(type) {
            if (!soundEnabled) return;
            try {
                const ctx = ensureAudioContext();
                if (!ctx) return;
                const now = ctx.currentTime;
                const notes = type === 'checkin'
                    ? [523.25, 659.25, 783.99, 1046.5]
                    : type === 'checkout'
                        ? [783.99, 659.25, 523.25]
                        : [330.0, 293.66];

                notes.forEach((freq, idx) => {
                    const osc = ctx.createOscillator();
                    const gain = ctx.createGain();
                    osc.type = type === 'warn' ? 'triangle' : 'sine';
                    const start = now + idx * 0.1;
                    osc.frequency.setValueAtTime(freq, start);
                    gain.gain.setValueAtTime(0.001, start);
                    gain.gain.exponentialRampToValueAtTime(0.18, start + 0.02);
                    gain.gain.exponentialRampToValueAtTime(0.001, start + 0.24);
                    osc.connect(gain);
                    gain.connect(ctx.destination);
                    osc.start(start);
                    osc.stop(start + 0.26);
                });
            } catch (e) {}
        }

        function speakText(text) {
            if (!soundEnabled || !('speechSynthesis' in window) || !text) return;
            try {
                window.speechSynthesis.cancel();
                const utterance = new SpeechSynthesisUtterance(text);
                utterance.lang = 'id-ID';
                utterance.rate = 1.02;
                utterance.pitch = 1.04;
                utterance.volume = 1.0;
                if (!preferredVoice) loadPreferredVoice();
                if (preferredVoice) utterance.voice = preferredVoice;
                window.speechSynthesis.speak(utterance);
            } catch (e) {}
        }

        function announceAttendance(type, studentName = '') {
            if (!soundEnabled) return;
            playChime(type);
            const cleanName = String(studentName || '').trim();
            let speech = '';
            if (type === 'checkin') {
                speech = cleanName
                    ? `Absen masuk berhasil. Selamat datang, ${cleanName}.`
                    : 'Absen masuk berhasil. Selamat datang.';
            } else if (type === 'checkout') {
                speech = cleanName
                    ? `Absen keluar berhasil. Sampai jumpa, ${cleanName}.`
                    : 'Absen keluar berhasil. Sampai jumpa.';
            } else if (type === 'cooldown') {
                speech = cleanName
                    ? `${cleanName} sudah tercatat absen masuk.`
                    : 'Anda sudah tercatat absen masuk.';
            } else if (type === 'completed') {
                speech = 'Presensi masuk dan keluar hari ini sudah selesai.';
            }
            if (speech) {
                setTimeout(() => speakText(speech), 280);
            }
        }

        function escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function setViewportState(stateClass) {
            viewportEl.classList.remove('state-locking', 'state-verifying', 'state-success-in', 'state-success-out', 'state-warn');
            if (stateClass) viewportEl.classList.add(stateClass);
        }

        function setModeBadge(dotColor, label) {
            modeBadgeEl.innerHTML = `<span class="live-dot" style="background:${dotColor};" aria-hidden="true"></span><span>${escapeHtml(label)}</span>`;
        }

        function setStatusBanner(type, iconClass, message) {
            statusEl.className = `status-banner ${type} mb-3`;
            statusEl.innerHTML = `<i class="bi ${iconClass}"></i><span>${message}</span>`;
        }

        function setProgress(percent, variant = '') {
            progressBarEl.style.width = `${Math.max(0, Math.min(100, percent))}%`;
            progressBarEl.className = `scan-progress-bar ${variant}`.trim();
        }

        function renderResultCard({ variant, badgeText, badgeClass, extraBadgeHtml = '', name, nim, time, message, framedImage }) {
            const thumbHtml = framedImage
                ? `<img src="data:image/jpeg;base64,${framedImage}" alt="Wajah terverifikasi" class="scan-result-thumb" />`
                : `<div class="avatar-initials" style="width:52px;height:52px;font-size:1.2rem;"><i class="bi bi-person-bounding-box"></i></div>`;

            const identityHtml = name
                ? `<div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                       <span class="fw-bold text-dark">${escapeHtml(name)}</span>
                       ${nim ? `<span class="small text-muted font-mono-num">(${escapeHtml(nim)})</span>` : ''}
                   </div>`
                : '';

            resultEl.innerHTML = `
                <div class="scan-result-card ${variant}">
                    ${thumbHtml}
                    <div class="min-w-0 flex-grow-1">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-1 flex-wrap">
                            <div class="d-flex align-items-center gap-1 flex-wrap">
                                <span class="status-pill ${badgeClass}">${badgeText}</span>
                                ${extraBadgeHtml}
                            </div>
                            ${time ? `<span class="small text-muted font-mono-num">${escapeHtml(time)} WIB</span>` : ''}
                        </div>
                        ${identityHtml}
                        <div class="small text-secondary">${message}</div>
                    </div>
                </div>
            `;
        }

        function updateLiveDashboard(stats, recent) {
            if (stats) {
                const elStudents = document.getElementById('stat-students');
                const elToday = document.getElementById('stat-today');
                const elTotal = document.getElementById('stat-total');
                if (elStudents) elStudents.textContent = stats.total_students;
                if (elToday) elToday.textContent = stats.today_attendance;
                if (elTotal) elTotal.textContent = stats.total_records;
            }

            if (Array.isArray(recent)) {
                const countBadge = document.getElementById('recent-count-badge');
                const listContainer = document.getElementById('recent-activity-list');
                if (countBadge) countBadge.textContent = `${recent.length} terbaru`;

                if (!listContainer) return;
                if (recent.length === 0) {
                    listContainer.innerHTML = `
                        <div class="empty-state py-3">
                            <i class="bi bi-calendar2-check"></i>
                            <p class="small mb-0">Belum ada presensi tercatat hari ini.</p>
                        </div>`;
                    return;
                }

                listContainer.innerHTML = recent.map(item => {
                    const initials = (item.name || '?').trim().slice(0, 2).toUpperCase();
                    const pillClass = item.status === 'masuk' ? 'masuk' : 'keluar';
                    const lateTag = item.is_late ? `<span class="punctuality-pill late ms-1">Terlambat</span>` : '';
                    return `
                        <div class="activity-item">
                            <div class="d-flex align-items-center gap-3 min-w-0">
                                <span class="avatar-initials">${escapeHtml(initials)}</span>
                                <div class="text-truncate">
                                    <div class="fw-semibold text-truncate">${escapeHtml(item.name)}</div>
                                    <div class="small text-muted font-mono-num">${escapeHtml(item.nim)}${lateTag}</div>
                                </div>
                            </div>
                            <div class="text-end flex-shrink-0">
                                <span class="status-pill ${pillClass}">${escapeHtml(item.status)}</span>
                                <div class="small text-muted font-mono-num mt-1">${escapeHtml(item.time)}</div>
                            </div>
                        </div>`;
                }).join('');
            }
        }

        function syncCanvasDimensions() {
            const width = viewportEl.offsetWidth || 480;
            const height = viewportEl.offsetHeight || 360;
            videoEl.width = width;
            videoEl.height = height;
            canvasEl.width = width;
            canvasEl.height = height;
            return { width, height };
        }

        function setIdleUi() {
            setViewportState('');
            setProgress(0);
            resetLiveness();
            if (!cameraReady) return;
            livenessBadgeEl.innerHTML = livenessMode && landmarksLoaded
                ? '<i class="bi bi-shield-check text-info"></i><span>Anti-Spoof Aktif</span>'
                : '<i class="bi bi-magic"></i><span>Auto Masuk / Keluar</span>';

            if (autoMode) {
                setModeBadge('#10b981', 'Auto-Scan Aktif');
                if (livenessMode && landmarksLoaded) {
                    setStatusBanner('success', 'bi-eye', 'Mode otomatis + Anti-Spoof aktif — hadapkan wajah ke kamera.');
                    scannerHintEl.textContent = 'Hadapkan wajah ke kamera lalu kedipkan mata sekali untuk verifikasi otomatis (anti-spoofing).';
                } else {
                    setStatusBanner('success', 'bi-person-bounding-box', 'Mode otomatis aktif — arahkan wajah ke bingkai kamera.');
                    scannerHintEl.textContent = 'Arahkan wajah ke bingkai untuk presensi otomatis, atau klik tombol di atas kapan saja.';
                }
            } else {
                setModeBadge('#94a3b8', 'Mode Manual');
                setStatusBanner('info', 'bi-hand-index-thumb', 'Mode manual aktif — klik tombol Pindai Sekarang untuk presensi.');
                scannerHintEl.textContent = 'Mode otomatis nonaktif. Klik tombol Pindai Sekarang untuk mencatat Masuk / Keluar secara otomatis.';
            }
        }

        function startCooldown(durationMs) {
            cooldownTotalMs = durationMs;
            cooldownUntil = Date.now() + durationMs;
            stableFrames = 0;
            resetLiveness();
        }

        async function captureAndVerify() {
            if (isProcessing || !cameraReady || !videoEl.srcObject) return;

            isProcessing = true;
            stableFrames = 0;
            resetLiveness();
            setViewportState('state-verifying');
            setModeBadge('#fbbf24', 'Memverifikasi...');
            setProgress(100);
            setStatusBanner('warning', 'bi-cpu', 'Memverifikasi identitas wajah...');
            btnManual.disabled = true;
            btnManual.innerHTML = `<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span><span>Memverifikasi wajah...</span>`;

            const captureCanvas = document.createElement('canvas');
            captureCanvas.width = videoEl.videoWidth || 480;
            captureCanvas.height = videoEl.videoHeight || 360;
            captureCanvas.getContext('2d').drawImage(videoEl, 0, 0, captureCanvas.width, captureCanvas.height);
            const imageData = captureCanvas.toDataURL('image/jpeg', 0.92);

            try {
                let verifyData;
                if (USE_DEEPFACE_API) {
                    const verifyRes = await fetch(DEEPFACE_API_URL, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ image: imageData.split(',')[1] })
                    });
                    verifyData = await verifyRes.json();
                } else {
                    verifyData = await verifyFaceInBrowser(captureCanvas, imageData);
                }

                if (verifyData.status !== 'success') {
                    setViewportState('state-warn');
                    playChime('warn');
                    setStatusBanner('danger', 'bi-exclamation-triangle-fill', 'Wajah tidak dikenali. Silakan posisikan ulang wajah.');
                    renderResultCard({
                        variant: 'error',
                        badgeText: '<i class="bi bi-x-circle"></i> Tidak Dikenali',
                        badgeClass: 'keluar',
                        message: escapeHtml(verifyData.message || 'Wajah tidak terdaftar atau kurang jelas.'),
                        framedImage: verifyData.framed_image || ''
                    });
                    startCooldown(RETRY_COOLDOWN_MS);
                    return;
                }

                const formData = new FormData();
                formData.append('identity', verifyData.identity);
                formData.append('action', 'auto');

                const attRes = await fetch('pages/attendance.php', {
                    method: 'POST',
                    body: formData
                });
                const attData = await attRes.json();

                updateLiveDashboard(attData.stats, attData.recent);

                const studentName = attData.student?.name || verifyData.name || 'Mahasiswa';
                const studentNim = attData.student?.nim || verifyData.identity || '';

                if (attData.action_taken === 'checkin') {
                    setViewportState('state-success-in');
                    setProgress(100, 'success');
                    announceAttendance('checkin', studentName);
                    const punctBadge = attData.is_late
                        ? '<span class="punctuality-pill late"><i class="bi bi-clock"></i> Terlambat</span>'
                        : '<span class="punctuality-pill ontime"><i class="bi bi-check-circle"></i> Tepat Waktu</span>';
                    setStatusBanner('success', 'bi-check-circle-fill', `Presensi MASUK berhasil dicatat untuk ${escapeHtml(studentName)}.`);
                    renderResultCard({
                        variant: 'checkin',
                        badgeText: '<i class="bi bi-box-arrow-in-right"></i> PRESENSI MASUK',
                        badgeClass: 'masuk',
                        extraBadgeHtml: punctBadge,
                        name: studentName,
                        nim: studentNim,
                        time: attData.time || '',
                        message: attData.message,
                        framedImage: verifyData.framed_image || ''
                    });
                    startCooldown(SUCCESS_COOLDOWN_MS);
                } else if (attData.action_taken === 'checkout') {
                    setViewportState('state-success-out');
                    announceAttendance('checkout', studentName);
                    const durBadge = attData.duration
                        ? `<span class="punctuality-pill ontime"><i class="bi bi-hourglass-bottom"></i> ${escapeHtml(attData.duration)}</span>`
                        : '';
                    setStatusBanner('success', 'bi-check2-all', `Presensi KELUAR berhasil dicatat untuk ${escapeHtml(studentName)}.`);
                    renderResultCard({
                        variant: 'checkout',
                        badgeText: '<i class="bi bi-box-arrow-right"></i> PRESENSI KELUAR',
                        badgeClass: 'keluar',
                        extraBadgeHtml: durBadge,
                        name: studentName,
                        nim: studentNim,
                        time: attData.time || '',
                        message: attData.message,
                        framedImage: verifyData.framed_image || ''
                    });
                    startCooldown(SUCCESS_COOLDOWN_MS);
                } else if (attData.action_taken === 'cooldown') {
                    setViewportState('state-warn');
                    announceAttendance('cooldown', studentName);
                    setStatusBanner('warning', 'bi-hourglass-split', `Jeda aktif — presensi keluar tersedia dalam ${attData.remaining_seconds} detik.`);
                    renderResultCard({
                        variant: 'cooldown',
                        badgeText: '<i class="bi bi-shield-check"></i> SUDAH MASUK (JEDA)',
                        badgeClass: 'keluar',
                        name: studentName,
                        nim: studentNim,
                        time: attData.time || '',
                        message: attData.message,
                        framedImage: verifyData.framed_image || ''
                    });
                    startCooldown(SUCCESS_COOLDOWN_MS);
                } else if (attData.action_taken === 'completed') {
                    setViewportState('state-warn');
                    announceAttendance('completed', studentName);
                    setStatusBanner('info', 'bi-info-circle-fill', `${escapeHtml(studentName)} sudah selesai presensi hari ini.`);
                    renderResultCard({
                        variant: 'info',
                        badgeText: '<i class="bi bi-check2-circle"></i> SELESAI HARI INI',
                        badgeClass: 'keluar',
                        name: studentName,
                        nim: studentNim,
                        time: attData.time || '',
                        message: attData.message,
                        framedImage: verifyData.framed_image || ''
                    });
                    startCooldown(SUCCESS_COOLDOWN_MS);
                } else {
                    setViewportState('state-warn');
                    playChime('warn');
                    setStatusBanner('danger', 'bi-exclamation-circle-fill', 'Presensi gagal disimpan.');
                    renderResultCard({
                        variant: 'error',
                        badgeText: '<i class="bi bi-exclamation-triangle"></i> Gagal',
                        badgeClass: 'keluar',
                        name: studentName,
                        nim: studentNim,
                        message: attData.message || 'Terjadi kesalahan saat mencatat presensi.',
                        framedImage: verifyData.framed_image || ''
                    });
                    startCooldown(RETRY_COOLDOWN_MS);
                }
            } catch (error) {
                console.error('Auto-verify error:', error);
                setViewportState('state-warn');
                setStatusBanner('danger', 'bi-wifi-off', 'Gagal menghubungi server verifikasi wajah.');
                renderResultCard({
                    variant: 'error',
                    badgeText: '<i class="bi bi-wifi-off"></i> Koneksi Terputus',
                    badgeClass: 'keluar',
                    message: 'Pastikan layanan DeepFace API sedang berjalan.'
                });
                startCooldown(RETRY_COOLDOWN_MS);
            } finally {
                isProcessing = false;
                btnManual.disabled = !cameraReady;
                btnManual.innerHTML = `<i class="bi bi-camera-fill"></i><span>Pindai Sekarang (Manual)</span>`;
            }
        }

        async function runDetectionTick() {
            if (!cameraReady || !videoEl.srcObject || videoEl.paused || videoEl.ended || !modelsLoaded || isDetectingFrame) {
                return;
            }
            isDetectingFrame = true;
            try {
                const displaySize = { width: canvasEl.width, height: canvasEl.height };
                if (displaySize.width === 0 || displaySize.height === 0) return;

                faceapi.matchDimensions(canvasEl, displaySize);
                const opts = new faceapi.TinyFaceDetectorOptions({ scoreThreshold: 0.55 });
                const useLiveness = autoMode && livenessMode && landmarksLoaded && !isProcessing && Date.now() >= cooldownUntil;

                let primaryDet = null;
                let resizedList = [];

                if (useLiveness) {
                    const detWithLandmarks = await faceapi.detectSingleFace(videoEl, opts).withFaceLandmarks(true);
                    if (detWithLandmarks) {
                        const resized = faceapi.resizeResults(detWithLandmarks, displaySize);
                        primaryDet = resized;
                        resizedList = [resized.detection];
                    }
                } else {
                    const detections = await faceapi.detectAllFaces(videoEl, opts);
                    resizedList = faceapi.resizeResults(detections, displaySize);
                }

                const ctx = canvasEl.getContext('2d');
                ctx.clearRect(0, 0, canvasEl.width, canvasEl.height);
                faceapi.draw.drawDetections(canvasEl, resizedList);

                if (isProcessing) return;

                const now = Date.now();
                if (now < cooldownUntil) {
                    const remainingMs = cooldownUntil - now;
                    const remainingSec = Math.ceil(remainingMs / 1000);
                    setProgress((remainingMs / cooldownTotalMs) * 100, 'cooldown');
                    setModeBadge('#6366f1', `Jeda ${remainingSec}d`);
                    return;
                } else if (cooldownUntil > 0) {
                    cooldownUntil = 0;
                    setIdleUi();
                }

                if (!autoMode) {
                    stableFrames = 0;
                    setProgress(0);
                    return;
                }

                const minFaceWidth = displaySize.width * 0.16;
                const validBox = resizedList.find(d => d.box && d.box.width >= minFaceWidth);

                if (!validBox) {
                    if (stableFrames > 0 || livenessState.maxEar > 0) {
                        stableFrames = 0;
                        setIdleUi();
                    }
                    return;
                }

                stableFrames += 1;

                // Mode Anti-Spoof (Liveness via kedip mata / gerakan ringan kepala)
                if (useLiveness && primaryDet && primaryDet.landmarks) {
                    const lm = primaryDet.landmarks;
                    const leftEar = computeEAR(lm.getLeftEye());
                    const rightEar = computeEAR(lm.getRightEye());
                    const avgEar = (leftEar + rightEar) / 2;
                    const nose = lm.getNose();
                    const noseTip = nose[3] || nose[0];
                    const yaw = validBox.box.width > 0 ? (noseTip.x - validBox.box.x) / validBox.box.width : 0.5;

                    livenessState.maxEar = Math.max(livenessState.maxEar, avgEar);
                    livenessState.minEar = Math.min(livenessState.minEar, avgEar);
                    livenessState.minYaw = Math.min(livenessState.minYaw, yaw);
                    livenessState.maxYaw = Math.max(livenessState.maxYaw, yaw);

                    const blinkDrop = livenessState.maxEar - avgEar;
                    if (blinkDrop > 0.045 || avgEar < 0.24) {
                        livenessState.sawBlinkDip = true;
                    }
                    const blinkCompleted = livenessState.sawBlinkDip && avgEar >= livenessState.maxEar - 0.03;
                    const naturalHeadMotion = (livenessState.maxYaw - livenessState.minYaw) > 0.06;

                    if (stableFrames >= 3 && (blinkCompleted || naturalHeadMotion)) {
                        livenessState.passed = true;
                    }

                    if (livenessState.passed) {
                        setProgress(100, 'success');
                        setStatusBanner('success', 'bi-shield-check', 'Liveness terverifikasi! Memindai wajah...');
                        captureAndVerify();
                    } else {
                        setViewportState('state-locking');
                        setModeBadge('#38bdf8', 'Cek Liveness...');
                        setProgress(Math.min(70, 35 + stableFrames * 5));
                        setStatusBanner('info', 'bi-eye', 'Wajah terkunci — kedipkan mata sekali atau gerakkan kepala sedikit.');
                    }
                } else {
                    const progressPct = Math.min(100, (stableFrames / REQUIRED_STABLE_FRAMES) * 100);
                    setViewportState('state-locking');
                    setModeBadge('#38bdf8', 'Mengunci Wajah...');
                    setProgress(progressPct);
                    setStatusBanner('info', 'bi-bounding-box', 'Wajah terdeteksi — tahan posisi sebentar...');

                    if (stableFrames >= REQUIRED_STABLE_FRAMES) {
                        captureAndVerify();
                    }
                }
            } catch (err) {
                console.error('Detection loop error:', err);
            } finally {
                isDetectingFrame = false;
            }
        }

        async function initApp() {
            const weightsUri = 'https://raw.githubusercontent.com/justadudewhohacks/face-api.js/refs/heads/master/weights';
            try {
                await faceapi.nets.tinyFaceDetector.loadFromUri(weightsUri);
                modelsLoaded = true;
                try {
                    await faceapi.nets.faceLandmark68TinyNet.loadFromUri(weightsUri);
                    landmarksLoaded = true;
                } catch (lmErr) {
                    console.warn('Landmark model unavailable, falling back to basic auto-scan:', lmErr);
                    landmarksLoaded = false;
                    livenessMode = false;
                }
                if (!USE_DEEPFACE_API) {
                    faceapi.nets.faceRecognitionNet.loadFromUri(weightsUri)
                        .then(() => {
                            recognitionLoaded = true;
                            return buildBrowserFaceMatcher();
                        })
                        .catch((recErr) => {
                            console.error('Failed to load faceRecognitionNet:', recErr);
                            setApiStatusPill('offline', 'AI Browser Gagal');
                        });
                }
            } catch (error) {
                console.error('Failed to load Face-API models:', error);
                autoMode = false;
                livenessMode = false;
            }

            try {
                activeStream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 } }
                });
                videoEl.srcObject = activeStream;
                cameraReady = true;
                btnManual.disabled = false;

                videoEl.onloadedmetadata = () => {
                    syncCanvasDimensions();
                    setIdleUi();
                    if (detectionTimer) clearInterval(detectionTimer);
                    detectionTimer = setInterval(runDetectionTick, DETECT_INTERVAL_MS);
                };
            } catch (error) {
                console.error('Error accessing camera:', error);
                cameraReady = false;
                btnManual.disabled = true;
                setModeBadge('#e11d48', 'Kamera Nonaktif');
                setStatusBanner('danger', 'bi-camera-video-off-fill', 'Kamera tidak dapat diakses. Periksa izin kamera browser Anda.');
            }
        }

        soundToggleBtn.addEventListener('click', () => {
            soundEnabled = !soundEnabled;
            const icon = soundToggleBtn.querySelector('i');
            icon.className = soundEnabled ? 'bi bi-volume-up-fill text-primary' : 'bi bi-volume-mute-fill text-muted';
            if (soundToggleLabel) {
                soundToggleLabel.textContent = soundEnabled ? 'Suara Aktif' : 'Suara Mati';
            }
            if (!soundEnabled && 'speechSynthesis' in window) {
                window.speechSynthesis.cancel();
            } else if (soundEnabled) {
                ensureAudioContext();
                playChime('checkin');
                setTimeout(() => speakText('Suara presensi aktif.'), 260);
            }
        });

        btnManual.addEventListener('click', () => {
            cooldownUntil = 0;
            captureAndVerify();
        });

        let resizeTimer;
        window.addEventListener('resize', () => {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(() => {
                if (cameraReady) syncCanvasDimensions();
            }, 150);
        });

        window.addEventListener('beforeunload', () => {
            if (detectionTimer) clearInterval(detectionTimer);
            if (activeStream) activeStream.getTracks().forEach(t => t.stop());
        });

        window.addEventListener('load', initApp);
    </script>
</body>
</html>
