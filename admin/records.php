<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

$view = ($_GET['view'] ?? 'daily') === 'monthly' ? 'monthly' : 'daily';
$dateFilter = trim($_GET['date'] ?? '');
$monthFilter = preg_match('/^\d{4}-\d{2}$/', $_GET['month'] ?? '') ? $_GET['month'] : date('Y-m');
$search = trim($_GET['q'] ?? '');
$labStart = getLabStartTime();

if ($view === 'monthly') {
    $monthlyRecap = getMonthlyRecap($monthFilter, $search);
    if (isset($_GET['export']) && $_GET['export'] === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="rekap_bulanan_' . $monthFilter . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Bulan', 'NIM', 'Nama', 'Total Hadir', 'Tepat Waktu', 'Terlambat', 'Rata-rata Masuk', 'Total Durasi']);
        foreach ($monthlyRecap as $r) {
            fputcsv($out, [
                $monthFilter,
                $r['nim'],
                $r['name'],
                $r['total_days'],
                $r['on_time_days'],
                $r['late_days'],
                $r['avg_checkin'],
                $r['total_duration'],
            ]);
        }
        fclose($out);
        exit;
    }
} else {
    $records = getAttendanceHistory($dateFilter, $search);
    if (isset($_GET['export']) && $_GET['export'] === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="riwayat_presensi_' . date('Ymd_His') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Tanggal', 'NIM', 'Nama', 'Check In', 'Check Out', 'Durasi', 'Ketepatan', 'Status']);
        foreach ($records as $r) {
            fputcsv($out, [
                date('Y-m-d', strtotime($r['attended_at'])),
                $r['nim'],
                $r['name'],
                date('H:i:s', strtotime($r['attended_at'])),
                $r['check_out'] ? date('H:i:s', strtotime($r['check_out'])) : '-',
                formatAttendanceDuration($r['attended_at'], $r['check_out']),
                isAttendanceLate($r['attended_at'], $labStart) ? 'Terlambat' : 'Tepat Waktu',
                $r['status'],
            ]);
        }
        fclose($out);
        exit;
    }
}

$exportQuery = $view === 'monthly'
    ? http_build_query(['view' => 'monthly', 'month' => $monthFilter, 'q' => $search, 'export' => 'csv'])
    : http_build_query(['view' => 'daily', 'date' => $dateFilter, 'q' => $search, 'export' => 'csv']);
$activePage = 'records';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Riwayat &amp; Rekap Presensi — SILAB TIF UNISSULA</title>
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
        <!-- Print-Only Formal Header -->
        <div class="print-only-header">
            <h2 class="h5 fw-bold mb-1">LAPORAN PRESENSI LABORATORIUM — SILAB TIF UNISSULA</h2>
            <p class="small mb-0">
                Jenis: <?= $view === 'monthly' ? "Rekap Bulanan ({$monthFilter})" : ('Log Harian' . ($dateFilter ? " ({$dateFilter})" : ' (Semua Tanggal)')) ?>
                • Jam Masuk Lab: <?= htmlspecialchars($labStart) ?> WIB
                • Dicetak: <?= date('d M Y H:i') ?> WIB
            </p>
        </div>

        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4 no-print">
            <div>
                <h1 class="h4 fw-bold mb-1">Riwayat &amp; Rekap Presensi</h1>
                <p class="text-muted small mb-0">Pantau log harian, durasi kehadiran, ketepatan waktu, dan rekap bulanan siap cetak.</p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <a href="records.php?<?= htmlspecialchars($exportQuery) ?>" class="btn btn-soft btn-sm px-3 py-2 d-inline-flex align-items-center gap-2">
                    <i class="bi bi-file-earmark-spreadsheet"></i>
                    <span>Export CSV</span>
                </a>
                <button type="button" onclick="window.print()" class="btn btn-brand btn-sm px-3 py-2 d-inline-flex align-items-center gap-2">
                    <i class="bi bi-printer-fill"></i>
                    <span>Cetak / PDF</span>
                </button>
            </div>
        </div>

        <!-- View Mode Tabs -->
        <ul class="nav nav-tabs mb-4 no-print">
            <li class="nav-item">
                <a class="nav-link fw-semibold <?= $view === 'daily' ? 'active' : '' ?>" href="records.php?view=daily">
                    <i class="bi bi-list-check me-1"></i>Log Harian
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link fw-semibold <?= $view === 'monthly' ? 'active' : '' ?>" href="records.php?view=monthly">
                    <i class="bi bi-calendar3 me-1"></i>Rekap Bulanan
                </a>
            </li>
        </ul>

        <!-- Filter Bar -->
        <div class="modern-card mb-4 no-print">
            <div class="modern-card-body py-3">
                <form method="get" class="row g-2 align-items-end">
                    <input type="hidden" name="view" value="<?= htmlspecialchars($view) ?>" />
                    <?php if ($view === 'monthly'): ?>
                        <div class="col-12 col-sm-4 col-md-3">
                            <label for="month" class="form-label small mb-1">Bulan</label>
                            <input type="month" class="form-control" id="month" name="month" value="<?= htmlspecialchars($monthFilter) ?>" />
                        </div>
                    <?php else: ?>
                        <div class="col-12 col-sm-4 col-md-3">
                            <label for="date" class="form-label small mb-1">Tanggal</label>
                            <input type="date" class="form-control" id="date" name="date" value="<?= htmlspecialchars($dateFilter) ?>" />
                        </div>
                    <?php endif; ?>
                    <div class="col-12 col-sm-5 col-md-5">
                        <label for="q" class="form-label small mb-1">Cari NIM / Nama</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control" id="q" name="q" placeholder="Ketik NIM atau nama..." value="<?= htmlspecialchars($search) ?>" />
                        </div>
                    </div>
                    <div class="col-12 col-sm-auto d-grid">
                        <button type="submit" class="btn btn-brand px-3" style="min-height: 44px;">Terapkan</button>
                    </div>
                    <?php if ($dateFilter !== '' || $search !== ''): ?>
                        <div class="col-12 col-sm-auto d-grid">
                            <a href="records.php?view=<?= htmlspecialchars($view) ?>" class="btn btn-soft px-3 d-inline-flex align-items-center justify-content-center" style="min-height: 44px;">Reset</a>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <?php if ($view === 'monthly'): ?>
            <!-- Monthly Recap Table -->
            <div class="modern-card">
                <div class="modern-card-header">
                    <h2 class="h6 fw-bold mb-0">Rekap Kehadiran — <?= date('F Y', strtotime($monthFilter . '-01')) ?></h2>
                    <span class="badge rounded-pill text-bg-light border"><?= count($monthlyRecap) ?> mahasiswa</span>
                </div>
                <div class="table-responsive">
                    <table class="table modern-table align-middle">
                        <thead>
                            <tr>
                                <th>NIM</th>
                                <th>Nama Mahasiswa</th>
                                <th>Total Hadir</th>
                                <th>Tepat Waktu</th>
                                <th>Terlambat</th>
                                <th>Rata-rata Masuk</th>
                                <th>Total Durasi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($monthlyRecap)): ?>
                                <tr>
                                    <td colspan="7">
                                        <div class="empty-state">
                                            <i class="bi bi-calendar-x"></i>
                                            <div class="fw-semibold text-dark mb-1">Belum ada data rekap</div>
                                            <p class="small mb-0">Belum ada mahasiswa atau catatan presensi untuk bulan ini.</p>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($monthlyRecap as $row): ?>
                                    <tr>
                                        <td class="font-mono-num fw-semibold"><?= htmlspecialchars($row['nim']) ?></td>
                                        <td class="fw-medium"><?= htmlspecialchars($row['name']) ?></td>
                                        <td class="font-mono-num fw-bold"><?= (int)$row['total_days'] ?> hari</td>
                                        <td><span class="punctuality-pill ontime font-mono-num"><?= (int)$row['on_time_days'] ?></span></td>
                                        <td><span class="punctuality-pill late font-mono-num"><?= (int)$row['late_days'] ?></span></td>
                                        <td class="font-mono-num"><?= htmlspecialchars($row['avg_checkin']) ?></td>
                                        <td class="font-mono-num"><?= htmlspecialchars($row['total_duration']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php else: ?>
            <!-- Daily Attendance Log Table -->
            <div class="modern-card">
                <div class="modern-card-header">
                    <h2 class="h6 fw-bold mb-0">Log Kehadiran Harian</h2>
                    <span class="badge rounded-pill text-bg-light border"><?= count($records) ?> catatan</span>
                </div>
                <div class="table-responsive">
                    <table class="table modern-table align-middle">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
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
                            <?php if (empty($records)): ?>
                                <tr>
                                    <td colspan="8">
                                        <div class="empty-state">
                                            <i class="bi bi-calendar-x"></i>
                                            <div class="fw-semibold text-dark mb-1">Tidak ada data presensi</div>
                                            <p class="small mb-0">Belum ada catatan kehadiran yang cocok dengan filter saat ini.</p>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($records as $record):
                                    $late = isAttendanceLate($record['attended_at'], $labStart);
                                    $duration = formatAttendanceDuration($record['attended_at'], $record['check_out']);
                                ?>
                                    <tr>
                                        <td class="font-mono-num small text-muted"><?= date('d M Y', strtotime($record['attended_at'])) ?></td>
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
        <?php endif; ?>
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
