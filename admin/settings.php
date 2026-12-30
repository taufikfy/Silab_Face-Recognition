<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

$settingsMsg = '';
$settingsType = 'success';
$passwordMsg = '';
$passwordType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    $formType = $_POST['form_type'] ?? '';

    if (!verifyCsrfToken($csrf)) {
        $settingsMsg = "Sesi keamanan tidak valid. Silakan muat ulang halaman.";
        $settingsType = 'danger';
    } elseif ($formType === 'lab_settings') {
        $labStart = trim($_POST['lab_start_time'] ?? '08:00');
        $cooldown = (int)($_POST['cooldown_seconds'] ?? 60);
        $autoScan = isset($_POST['auto_scan_enabled']) ? '1' : '0';
        $antiSpoof = isset($_POST['anti_spoof_enabled']) ? '1' : '0';

        if (!preg_match('/^\d{2}:\d{2}$/', $labStart)) {
            $settingsMsg = "Format jam masuk tidak valid (gunakan HH:MM).";
            $settingsType = 'danger';
        } elseif ($cooldown < 0 || $cooldown > 86400) {
            $settingsMsg = "Jeda cooldown harus antara 0 hingga 86400 detik.";
            $settingsType = 'danger';
        } else {
            setSetting('lab_start_time', $labStart);
            setSetting('cooldown_seconds', (string)$cooldown);
            setSetting('auto_scan_enabled', $autoScan);
            setSetting('anti_spoof_enabled', $antiSpoof);
            $settingsMsg = "Pengaturan presensi lab berhasil disimpan.";
            $settingsType = 'success';
        }
    } elseif ($formType === 'change_password') {
        $curr = $_POST['current_password'] ?? '';
        $newPass = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if ($newPass !== $confirm) {
            $passwordMsg = "Konfirmasi password baru tidak cocok.";
            $passwordType = 'danger';
        } else {
            $res = updateAdminPassword($_SESSION['admin_username'] ?? 'admin', $curr, $newPass);
            $passwordMsg = $res['message'];
            $passwordType = $res['ok'] ? 'success' : 'danger';
        }
    }
}

// Baca nilai terbaru langsung dari DB
$stmtCfg = $pdo->query("SELECT setting_key, setting_value FROM settings");
$cfgMap = $stmtCfg ? $stmtCfg->fetchAll(PDO::FETCH_KEY_PAIR) : [];
$currentLabStart = $cfgMap['lab_start_time'] ?? getLabStartTime();
$currentCooldown = isset($cfgMap['cooldown_seconds']) ? (int)$cfgMap['cooldown_seconds'] : getCooldownSeconds();
$currentAutoScan = ($cfgMap['auto_scan_enabled'] ?? '1') === '1';
$currentAntiSpoof = ($cfgMap['anti_spoof_enabled'] ?? '1') === '1';
$activePage = 'settings';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Pengaturan — SILAB TIF UNISSULA</title>
    <script>
        (function(){const t=localStorage.getItem('silab_theme');if(t==='dark')document.documentElement.setAttribute('data-theme','dark');})();
    </script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet" />
    <link href="../assets/css/style.css?v=2" rel="stylesheet" />
</head>
<body>
    <?php include __DIR__ . '/_navbar.php'; ?>

    <main class="container py-4">
        <div class="mb-4">
            <h1 class="h4 fw-bold mb-1">Pengaturan Sistem</h1>
            <p class="text-muted small mb-0">Atur batas jam masuk laboratorium, jeda anti double-scan, dan keamanan akun administrator.</p>
        </div>

        <div class="row g-4 align-items-start">
            <!-- Left: Lab Attendance Settings -->
            <div class="col-lg-6">
                <div class="modern-card">
                    <div class="modern-card-header">
                        <h2 class="h6 fw-bold mb-0 d-flex align-items-center gap-2">
                            <i class="bi bi-sliders text-primary"></i>
                            <span>Aturan Presensi Lab</span>
                        </h2>
                    </div>
                    <div class="modern-card-body">
                        <?php if ($settingsMsg): ?>
                            <div class="status-banner <?= $settingsType ?> justify-content-start mb-3" role="status">
                                <i class="bi <?= $settingsType === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?>"></i>
                                <span><?= htmlspecialchars($settingsMsg) ?></span>
                            </div>
                        <?php endif; ?>

                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>" />
                            <input type="hidden" name="form_type" value="lab_settings" />

                            <div class="mb-3">
                                <label for="lab_start_time" class="form-label">Batas Jam Masuk (WIB)</label>
                                <input
                                    type="time"
                                    class="form-control font-mono-num"
                                    id="lab_start_time"
                                    name="lab_start_time"
                                    value="<?= htmlspecialchars($currentLabStart) ?>"
                                    required
                                />
                                <div class="form-text">Mahasiswa yang check-in melewati jam ini otomatis ditandai <strong>Terlambat</strong>.</div>
                            </div>

                            <div class="mb-3">
                                <label for="cooldown_seconds" class="form-label">Jeda Minimal Masuk → Keluar (detik)</label>
                                <input
                                    type="number"
                                    class="form-control font-mono-num"
                                    id="cooldown_seconds"
                                    name="cooldown_seconds"
                                    min="0"
                                    max="86400"
                                    value="<?= (int)$currentCooldown ?>"
                                    required
                                />
                                <div class="form-text">Contoh: <code>60</code> (1 menit) untuk demo/pengujian, atau <code>900</code> (15 menit) untuk operasional harian.</div>
                            </div>

                            <div class="border rounded-3 p-3 mb-4" style="border-color: var(--border-color) !important; background: var(--bg-subtle);">
                                <div class="form-check form-switch mb-2">
                                    <input class="form-check-input" type="checkbox" role="switch" id="auto_scan_enabled" name="auto_scan_enabled" <?= $currentAutoScan ? 'checked' : '' ?> />
                                    <label class="form-check-label fw-semibold" for="auto_scan_enabled">Auto-Scan Otomatis (Hands-Free)</label>
                                    <div class="form-text mt-0">Kamera otomatis memindai wajah saat mahasiswa berdiri di depan kamera.</div>
                                </div>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="anti_spoof_enabled" name="anti_spoof_enabled" <?= $currentAntiSpoof ? 'checked' : '' ?> />
                                    <label class="form-check-label fw-semibold" for="anti_spoof_enabled">Anti-Spoofing (Liveness Kedip Mata)</label>
                                    <div class="form-text mt-0">Wajib kedip mata atau gerak kepala ringan untuk mencegah presensi pakai foto/HP.</div>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-brand btn-action w-100">
                                <i class="bi bi-check2-circle"></i>
                                <span>Simpan Pengaturan Lab</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Right: Change Admin Password -->
            <div class="col-lg-6">
                <div class="modern-card">
                    <div class="modern-card-header">
                        <h2 class="h6 fw-bold mb-0 d-flex align-items-center gap-2">
                            <i class="bi bi-shield-lock-fill text-primary"></i>
                            <span>Ganti Password Admin</span>
                        </h2>
                    </div>
                    <div class="modern-card-body">
                        <?php if ($passwordMsg): ?>
                            <div class="status-banner <?= $passwordType ?> justify-content-start mb-3" role="status">
                                <i class="bi <?= $passwordType === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?>"></i>
                                <span><?= htmlspecialchars($passwordMsg) ?></span>
                            </div>
                        <?php endif; ?>

                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>" />
                            <input type="hidden" name="form_type" value="change_password" />

                            <div class="mb-3">
                                <label for="current_password" class="form-label">Password Saat Ini</label>
                                <input type="password" class="form-control" id="current_password" name="current_password" required />
                            </div>

                            <div class="mb-3">
                                <label for="new_password" class="form-label">Password Baru</label>
                                <input type="password" class="form-control" id="new_password" name="new_password" minlength="6" required />
                                <div class="form-text">Minimal 6 karakter. Disimpan aman dengan hash bcrypt.</div>
                            </div>

                            <div class="mb-4">
                                <label for="confirm_password" class="form-label">Konfirmasi Password Baru</label>
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" minlength="6" required />
                            </div>

                            <button type="submit" class="btn btn-brand btn-action w-100">
                                <i class="bi bi-key-fill"></i>
                                <span>Perbarui Password</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <footer class="app-footer">
        <div class="container d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
            <span>&copy; <?= date('Y') ?> SILAB Teknik Informatika UNISSULA</span>
            <span>Panel Administrasi Presensi Wajah</span>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
