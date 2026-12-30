<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

$today = date('Y-m-d');
$labStart = getLabStartTime();
$stats = getDashboardStats();
$requestedDays = (int)($_GET['days'] ?? 7);
$trendDays = in_array($requestedDays, [7, 14, 30], true) ? $requestedDays : 7;
$trendData = getDailyAttendanceTrend($trendDays);

$stmtTodayDetails = $pdo->prepare("
    SELECT s.nim, s.name, a.attended_at, a.check_out, a.status
    FROM attendance a
    JOIN students s ON s.id = a.student_id
    WHERE DATE(a.attended_at) = ?
    ORDER BY a.attended_at DESC
");
$stmtTodayDetails->execute([$today]);
$todayDetails = $stmtTodayDetails->fetchAll(PDO::FETCH_ASSOC);

$onTimeToday = 0;
$lateToday = 0;
foreach ($todayDetails as $rec) {
    if (isAttendanceLate($rec['attended_at'], $labStart)) {
        $lateToday++;
    } else {
        $onTimeToday++;
    }
}

$activePage = 'dashboard';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Dashboard Admin — SILAB TIF UNISSULA</title>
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
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
            <div>
                <h1 class="h4 fw-bold mb-1">Dashboard Analitik</h1>
                <p class="text-muted small mb-0">
                    Pantauan presensi laboratorium • Jam masuk lab: <strong class="font-mono-num"><?= htmlspecialchars($labStart) ?> WIB</strong>
                </p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <a href="../pages/register.php" class="btn btn-brand btn-sm px-3 py-2 d-inline-flex align-items-center gap-2">
                    <i class="bi bi-person-plus-fill"></i>
                    <span>Registrasi Mahasiswa</span>
                </a>
                <a href="records.php?view=monthly" class="btn btn-soft btn-sm px-3 py-2 d-inline-flex align-items-center gap-2">
                    <i class="bi bi-file-earmark-bar-graph"></i>
                    <span>Rekap Bulanan</span>
                </a>
            </div>
        </div>

        <!-- 4 KPI Metrics -->
        <section class="row g-3 mb-4" aria-label="Ringkasan Statistik">
            <div class="col-6 col-lg-3">
                <div class="kpi-card">
                    <div class="kpi-icon indigo">
                        <i class="bi bi-people-fill"></i>
                    </div>
                    <div>
                        <div class="kpi-label">Total Mahasiswa</div>
                        <div class="kpi-value"><?= $stats['total_students'] ?></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="kpi-card">
                    <div class="kpi-icon emerald">
                        <i class="bi bi-person-check-fill"></i>
                    </div>
                    <div>
                        <div class="kpi-label">Hadir Hari Ini</div>
                        <div class="kpi-value"><?= $stats['today_attendance'] ?></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="kpi-card">
                    <div class="kpi-icon amber">
                        <i class="bi bi-alarm-fill"></i>
                    </div>
                    <div>
                        <div class="kpi-label">Tepat / Terlambat</div>
                        <div class="kpi-value"><?= $onTimeToday ?> <span class="fs-6 text-muted fw-semibold">/ <?= $lateToday ?></span></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="kpi-card">
                    <div class="kpi-icon sky">
                        <i class="bi bi-journal-text"></i>
                    </div>
                    <div>
                        <div class="kpi-label">Total Presensi</div>
                        <div class="kpi-value"><?= $stats['total_records'] ?></div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Attendance Trend Chart -->
        <div class="modern-card mb-4">
            <div class="modern-card-header flex-wrap">
                <div>
                    <h2 class="h6 fw-bold mb-0 d-flex align-items-center gap-2">
                        <i class="bi bi-bar-chart-line-fill text-primary"></i>
                        <span>Tren Kehadiran (<?= $trendDays ?> Hari Terakhir)</span>
                    </h2>
                    <span class="small text-muted">Perbandingan presensi tepat waktu vs terlambat</span>
                </div>
                <div class="btn-group btn-group-sm" role="group" aria-label="Rentang hari grafik">
                    <a href="dashboard.php?days=7" class="btn <?= $trendDays === 7 ? 'btn-brand' : 'btn-soft' ?>">7 Hari</a>
                    <a href="dashboard.php?days=14" class="btn <?= $trendDays === 14 ? 'btn-brand' : 'btn-soft' ?>">14 Hari</a>
                    <a href="dashboard.php?days=30" class="btn <?= $trendDays === 30 ? 'btn-brand' : 'btn-soft' ?>">30 Hari</a>
                </div>
            </div>
            <div class="modern-card-body">
                <div style="position: relative; height: 260px;">
                    <canvas id="attendanceTrendChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Today's Attendance Table -->
        <div class="modern-card">
            <div class="modern-card-header flex-wrap">
                <div>
                    <h2 class="h6 fw-bold mb-0 d-flex align-items-center gap-2">
                        <i class="bi bi-calendar-check text-primary"></i>
                        <span>Presensi Hari Ini</span>
                    </h2>
                    <span class="small text-muted"><?= date('l, d M Y') ?></span>
                </div>
                <span class="badge rounded-pill text-bg-light border"><?= count($todayDetails) ?> catatan</span>
            </div>
            <div class="table-responsive">
                <table class="table modern-table align-middle">
                    <thead>
                        <tr>
                            <th>NIM</th>
                            <th>Nama Mahasiswa</th>
                            <th>Check In</th>
                            <th>Check Out</th>
                            <th>Durasi</th>
                            <th>Ketepatan</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($todayDetails)): ?>
                            <tr>
                                <td colspan="7">
                                    <div class="empty-state">
                                        <i class="bi bi-inbox"></i>
                                        <div class="fw-semibold text-dark mb-1">Belum ada presensi hari ini</div>
                                        <p class="small mb-0">Data presensi mahasiswa yang melakukan pemindaian wajah hari ini akan muncul di sini.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($todayDetails as $record):
                                $late = isAttendanceLate($record['attended_at'], $labStart);
                                $duration = formatAttendanceDuration($record['attended_at'], $record['check_out']);
                            ?>
                                <tr>
                                    <td class="font-mono-num fw-semibold"><?= htmlspecialchars($record['nim']) ?></td>
                                    <td class="fw-medium"><?= htmlspecialchars($record['name']) ?></td>
                                    <td class="font-mono-num"><?= date('H:i:s', strtotime($record['attended_at'])) ?></td>
                                    <td class="font-mono-num"><?= $record['check_out'] ? date('H:i:s', strtotime($record['check_out'])) : '—' ?></td>
                                    <td class="font-mono-num small"><?= htmlspecialchars($duration) ?></td>
                                    <td>
                                        <span class="punctuality-pill <?= $late ? 'late' : 'ontime' ?>">
                                            <?= $late ? 'Terlambat' : 'Tepat Waktu' ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="status-pill <?= $record['status'] === 'masuk' ? 'masuk' : 'keluar' ?>">
                                            <i class="bi <?= $record['status'] === 'masuk' ? 'bi-box-arrow-in-right' : 'bi-box-arrow-right' ?>"></i>
                                            <?= htmlspecialchars($record['status']) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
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
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script>
        const trendData = <?= json_encode($trendData) ?>;
        let trendChart = null;

        function renderTrendChart() {
            const ctx = document.getElementById('attendanceTrendChart');
            if (!ctx) return;
            const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
            const tickColor = isDark ? '#94a3b8' : '#64748b';
            const gridColor = isDark ? 'rgba(148,163,184,0.14)' : 'rgba(15,23,42,0.07)';

            if (trendChart) trendChart.destroy();
            trendChart = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: trendData.map(d => d.label),
                    datasets: [
                        {
                            label: 'Tepat Waktu',
                            data: trendData.map(d => d.on_time),
                            backgroundColor: 'rgba(16, 185, 129, 0.85)',
                            borderRadius: 6,
                            maxBarThickness: 32
                        },
                        {
                            label: 'Terlambat',
                            data: trendData.map(d => d.late),
                            backgroundColor: 'rgba(245, 158, 11, 0.85)',
                            borderRadius: 6,
                            maxBarThickness: 32
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'top',
                            labels: { color: tickColor, usePointStyle: true, boxWidth: 8 }
                        }
                    },
                    scales: {
                        x: {
                            stacked: true,
                            grid: { display: false },
                            ticks: { color: tickColor }
                        },
                        y: {
                            stacked: true,
                            beginAtZero: true,
                            ticks: { stepSize: 1, precision: 0, color: tickColor },
                            grid: { color: gridColor }
                        }
                    }
                }
            });
        }

        renderTrendChart();
        window.addEventListener('silab-theme-change', renderTrendChart);
    </script>
</body>
</html>
