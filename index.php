<?php
session_start();

// Jika sudah login, langsung arahkan ke dashboard masing-masing
if (isset($_SESSION['login']) && $_SESSION['login'] === true) {
    $routes = [
        'admin_prodi' => 'admin/dashboard.php',
        'dosen_wali'  => 'dosen_wali/dashboard.php',
        'dosen_mk'    => 'dosen_mk/dashboard.php',
        'mahasiswa'   => 'mahasiswa/dashboard.php',
        'konselor'    => 'konselor/dashboard.php',
    ];
    if (isset($routes[$_SESSION['role']])) {
        header("Location: " . $routes[$_SESSION['role']]);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Academic Early Warning System (AEWS)</title>
    <link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body class="login-shell">
<div class="container">
    <div class="row justify-content-center">
        <div class="col-lg-9 col-xl-8">
            <div class="row g-0 login-wrapper">
                <!-- Panel Kiri: Identitas Ringkas -->
                <div class="col-md-5 login-hero d-none d-md-flex">
                    <div>
                        <div class="d-inline-flex align-items-center gap-2 mb-4">
                            <div class="aews-brand-icon" style="width: 38px; height: 38px; font-size: 1.1rem;">
                                <i class="bi bi-mortarboard-fill"></i>
                            </div>
                            <span class="fw-semibold small" style="letter-spacing: 0.04em; color: rgba(255,255,255,0.9);">AEWS UPI</span>
                        </div>
                        <h3 class="fw-bold mb-2" style="letter-spacing: -0.02em; line-height: 1.25;">
                            Academic Early Warning System
                        </h3>
                        <p class="small mb-0" style="color: rgba(255,255,255,0.72); line-height: 1.6;">
                            Pemantauan dini &amp; perwalian akademik terintegrasi.
                        </p>
                    </div>

                    <div class="pt-3 mt-5 border-top border-white border-opacity-10" style="font-size: 0.75rem; color: rgba(255,255,255,0.55);">
                        &copy; Dden Ahmad
                    </div>
                </div>

                <!-- Panel Kanan: Form Login -->
                <div class="col-md-7 login-form-pane d-flex flex-column justify-content-center">
                    <div class="mb-4">
                        <div class="d-flex d-md-none align-items-center gap-2 mb-3">
                            <div class="aews-brand-icon" style="background: var(--role-primary); width: 34px; height: 34px; font-size: 0.95rem;">
                                <i class="bi bi-mortarboard-fill"></i>
                            </div>
                            <span class="fw-bold text-dark">AEWS UPI</span>
                        </div>
                        <h4 class="fw-bold text-dark mb-1">Masuk ke Akun</h4>
                        <p class="text-muted small mb-0">Gunakan Username atau NIM yang terdaftar.</p>
                    </div>

                    <?php if (isset($_GET['pesan'])): ?>
                        <?php if ($_GET['pesan'] === 'gagal'): ?>
                            <div class="alert alert-danger aews-alert alert-dismissible fade show py-2 px-3 small d-flex align-items-center justify-content-between gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <i class="bi bi-exclamation-circle-fill"></i>
                                    <span>Username atau password salah!</span>
                                </div>
                                <button type="button" class="btn-close position-static p-1" data-bs-dismiss="alert" aria-label="Tutup"></button>
                            </div>
                        <?php elseif ($_GET['pesan'] === 'belum_login'): ?>
                            <div class="alert alert-warning aews-alert alert-dismissible fade show py-2 px-3 small d-flex align-items-center justify-content-between gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <i class="bi bi-exclamation-triangle-fill"></i>
                                    <span>Silakan login terlebih dahulu.</span>
                                </div>
                                <button type="button" class="btn-close position-static p-1" data-bs-dismiss="alert" aria-label="Tutup"></button>
                            </div>
                        <?php elseif ($_GET['pesan'] === 'akses_ditolak'): ?>
                            <div class="alert alert-danger aews-alert alert-dismissible fade show py-2 px-3 small d-flex align-items-center justify-content-between gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <i class="bi bi-shield-x"></i>
                                    <span>Akses ditolak! Anda tidak memiliki izin untuk halaman tersebut.</span>
                                </div>
                                <button type="button" class="btn-close position-static p-1" data-bs-dismiss="alert" aria-label="Tutup"></button>
                            </div>
                        <?php elseif ($_GET['pesan'] === 'logout'): ?>
                            <div class="alert alert-success aews-alert aews-auto-dismiss alert-dismissible fade show py-2 px-3 small d-flex align-items-center justify-content-between gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <i class="bi bi-check-circle-fill"></i>
                                    <span>Anda telah berhasil logout.</span>
                                </div>
                                <button type="button" class="btn-close position-static p-1" data-bs-dismiss="alert" aria-label="Tutup"></button>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>

                    <form action="auth/login_proses.php" method="POST" class="mt-1">
                        <div class="mb-3">
                            <label class="form-label fw-semibold small text-secondary">Username / NIM</label>
                            <div class="input-icon-group">
                                <i class="bi bi-person input-icon-left"></i>
                                <input type="text" name="username" class="form-control" placeholder="Masukkan username atau NIM" required autofocus>
                            </div>
                        </div>
                        <div class="mb-4">
                            <label class="form-label fw-semibold small text-secondary">Password</label>
                            <div class="input-icon-group">
                                <i class="bi bi-lock input-icon-left"></i>
                                <input type="password" name="password" id="loginPassword" class="form-control pe-5" placeholder="Masukkan password" required>
                                <button type="button" id="togglePasswordBtn" class="btn-toggle-pw" aria-label="Tampilkan password">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold shadow-sm d-flex align-items-center justify-content-center gap-2">
                            <span>Masuk ke Sistem</span>
                            <i class="bi bi-arrow-right"></i>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="assets/js/app.js"></script>
</body>
</html>