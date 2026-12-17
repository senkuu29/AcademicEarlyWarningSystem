<?php
require_once '../auth/cek_akses.php';
require_once '../config/koneksi.php';

// Sesuaikan role masing-masing folder:
// 'admin_prodi' | 'dosen_wali' | 'dosen_mk' | 'mahasiswa' | 'konselor'
wajib_role('konselor'); 
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Konselor - AEWS UPI</title>
    <link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="theme-konselor">
<nav class="navbar navbar-expand-lg aews-navbar sticky-top">
    <div class="container-fluid px-4">
        <a href="dashboard.php" class="aews-brand">
            <div class="aews-brand-icon">
                <i class="bi bi-heart-pulse-fill"></i>
            </div>
            <div>
                <div class="aews-brand-title">AEWS UPI</div>
                <div class="aews-brand-sub">Portal Konselor Akademik</div>
            </div>
        </a>
        <div class="ms-auto d-flex align-items-center gap-2 gap-md-3">
            <div class="aews-user-pill">
                <span class="aews-avatar"><?= strtoupper(substr($_SESSION['nama_lengkap'] ?? 'K', 0, 1)) ?></span>
                <span class="d-none d-sm-inline">Halo, <strong><?= htmlspecialchars($_SESSION['nama_lengkap']) ?></strong> (<?= $_SESSION['role'] ?>)</span>
            </div>
            <a href="../auth/logout.php" class="btn btn-logout-pill">
                <i class="bi bi-box-arrow-right me-1"></i>Logout
            </a>
        </div>
    </div>
</nav>

<div class="container py-4">
    <div class="aews-page-header">
        <span class="aews-role-badge mb-2">
            <i class="bi bi-person-heart"></i> <?= strtoupper(str_replace('_', ' ', $_SESSION['role'])) ?>
        </span>
        <h4 class="fw-bold mb-1">Selamat Datang di Dashboard <?= strtoupper(str_replace('_', ' ', $_SESSION['role'])) ?></h4>
        <p class="text-muted small mb-0">Autentikasi dan pembatasan hak akses (RBAC) berhasil berjalan.</p>
    </div>

    <div class="card aews-card p-4">
        <div class="d-flex align-items-center gap-3">
            <div class="aews-stat-icon icon-soft-purple">
                <i class="bi bi-shield-check"></i>
            </div>
            <div>
                <h6 class="fw-bold mb-1">Sesi Konselor Aktif</h6>
                <p class="text-muted small mb-0">Anda masuk sebagai <strong><?= htmlspecialchars($_SESSION['nama_lengkap']) ?></strong>. Halaman ini siap dikembangkan untuk rujukan konseling mahasiswa.</p>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>