<?php
require_once __DIR__ . '/../includes/functions.php';

ensureSessionStarted();

if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    header("Location: ../admin/dashboard.php");
    exit;
}

$error = '';
$usernameVal = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $usernameVal = $username;

    if (!verifyCsrfToken($csrf)) {
        $error = "Sesi keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.";
    } else {
        $admin = adminLogin($username, $password);

        if ($admin) {
            session_regenerate_id(true);
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_id'] = $admin['id'];
            $_SESSION['admin_username'] = $admin['username'];
            header("Location: ../admin/dashboard.php");
            exit;
        } else {
            $error = "Username atau password tidak valid.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Admin Login — SILAB TIF UNISSULA</title>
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
                    <span class="brand-subtitle">Portal Administrator</span>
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
            </div>
        </div>
    </header>

    <main class="auth-stage">
        <div class="auth-card">
            <div class="text-center mb-4">
                <div class="brand-icon mx-auto mb-3" style="width: 54px; height: 54px; font-size: 1.5rem; border-radius: 1rem;">
                    <i class="bi bi-shield-lock-fill"></i>
                </div>
                <h1 class="h4 fw-bold mb-1">Masuk sebagai Admin</h1>
                <p class="text-muted small mb-0">Kelola data mahasiswa, pengaturan lab, dan laporan presensi.</p>
            </div>

            <?php if ($error): ?>
                <div class="status-banner danger justify-content-start mb-3" role="alert">
                    <i class="bi bi-exclamation-circle-fill"></i>
                    <span><?= htmlspecialchars($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="post" novalidate>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>" />

                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-person"></i></span>
                        <input
                            type="text"
                            class="form-control"
                            id="username"
                            name="username"
                            placeholder="Masukkan username admin"
                            value="<?= htmlspecialchars($usernameVal) ?>"
                            autocomplete="username"
                            required
                            autofocus
                        />
                    </div>
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label">Password</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-key"></i></span>
                        <input
                            type="password"
                            class="form-control"
                            id="password"
                            name="password"
                            placeholder="Masukkan password"
                            autocomplete="current-password"
                            required
                        />
                        <button
                            class="btn btn-soft"
                            type="button"
                            id="togglePassword"
                            aria-label="Tampilkan atau sembunyikan password"
                        >
                            <i class="bi bi-eye-slash"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-brand btn-action w-100">
                    <i class="bi bi-box-arrow-in-right"></i>
                    <span>Masuk ke Dashboard</span>
                </button>
            </form>

            <form method="post" class="mt-2">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>" />
                <input type="hidden" name="username" value="admin" />
                <input type="hidden" name="password" value="admin123" />
                <button type="submit" class="btn btn-soft btn-action w-100">
                    <i class="bi bi-stars text-primary"></i>
                    <span>Login Demo Admin (1 Klik)</span>
                </button>
            </form>

            <div class="text-center mt-4 pt-3 border-top">
                <a href="../index.php" class="text-decoration-none small fw-semibold text-secondary">
                    <i class="bi bi-house-door me-1"></i>Kembali ke Halaman Presensi
                </a>
            </div>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const togglePassword = document.getElementById('togglePassword');
            const password = document.getElementById('password');
            const icon = togglePassword.querySelector('i');

            togglePassword.addEventListener('click', () => {
                const isPassword = password.getAttribute('type') === 'password';
                password.setAttribute('type', isPassword ? 'text' : 'password');
                icon.classList.toggle('bi-eye-slash', !isPassword);
                icon.classList.toggle('bi-eye', isPassword);
            });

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
        });
    </script>
</body>
</html>
