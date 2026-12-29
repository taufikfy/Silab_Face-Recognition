<?php
// admin/_navbar.php — Shared frosted navbar for Admin Suite
$activePage = $activePage ?? 'dashboard';
$adminName = $_SESSION['admin_username'] ?? 'Admin';
?>
<header class="app-navbar">
    <div class="container d-flex align-items-center justify-content-between gap-2 flex-wrap">
        <a class="brand-wrap" href="dashboard.php">
            <span class="brand-icon" aria-hidden="true">
                <i class="bi bi-speedometer2"></i>
            </span>
            <span>
                <span class="brand-title">SILAB Admin</span>
                <span class="brand-subtitle">TIF UNISSULA</span>
            </span>
        </a>

        <nav class="admin-nav order-3 order-lg-2" aria-label="Navigasi Admin">
            <a href="dashboard.php" class="nav-pill-link <?= $activePage === 'dashboard' ? 'active' : '' ?>">
                <i class="bi bi-grid-1x2<?= $activePage === 'dashboard' ? '-fill' : '' ?>"></i>
                <span>Dashboard</span>
            </a>
            <a href="students.php" class="nav-pill-link <?= $activePage === 'students' ? 'active' : '' ?>">
                <i class="bi bi-people<?= $activePage === 'students' ? '-fill' : '' ?>"></i>
                <span>Mahasiswa</span>
            </a>
            <a href="records.php" class="nav-pill-link <?= $activePage === 'records' ? 'active' : '' ?>">
                <i class="bi bi-clock-history"></i>
                <span>Riwayat &amp; Rekap</span>
            </a>
            <a href="settings.php" class="nav-pill-link <?= $activePage === 'settings' ? 'active' : '' ?>">
                <i class="bi bi-gear<?= $activePage === 'settings' ? '-fill' : '' ?>"></i>
                <span>Pengaturan</span>
            </a>
            <a href="../index.php" class="nav-pill-link">
                <i class="bi bi-camera-video"></i>
                <span>Presensi</span>
            </a>
        </nav>

        <div class="d-flex align-items-center gap-2 order-2 order-lg-3">
            <button type="button" id="themeToggleBtn" class="btn btn-soft btn-sm px-2" style="min-height:38px;min-width:38px;" title="Ganti tema Gelap / Terang" aria-label="Ganti tema Gelap atau Terang">
                <i class="bi bi-moon-stars-fill"></i>
            </button>
            <span class="badge rounded-pill text-bg-light border px-3 py-2 d-none d-sm-inline-flex align-items-center gap-1">
                <i class="bi bi-person-circle text-primary"></i>
                <span><?= htmlspecialchars($adminName) ?></span>
            </span>
            <a href="logout.php" class="btn btn-outline-danger btn-sm px-3 py-2 d-inline-flex align-items-center gap-1">
                <i class="bi bi-box-arrow-right"></i>
                <span>Logout</span>
            </a>
        </div>
    </div>
</header>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const btn = document.getElementById('themeToggleBtn');
    if (!btn) return;
    function syncIcon() {
        const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        btn.querySelector('i').className = isDark ? 'bi bi-sun-fill text-warning' : 'bi bi-moon-stars-fill';
    }
    syncIcon();
    btn.addEventListener('click', () => {
        const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        if (isDark) {
            document.documentElement.removeAttribute('data-theme');
            localStorage.setItem('silab_theme', 'light');
        } else {
            document.documentElement.setAttribute('data-theme', 'dark');
            localStorage.setItem('silab_theme', 'dark');
        }
        syncIcon();
        window.dispatchEvent(new CustomEvent('silab-theme-change'));
    });
});
</script>
