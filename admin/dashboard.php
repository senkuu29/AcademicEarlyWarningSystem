<?php
require_once '../auth/cek_akses.php';
require_once '../config/koneksi.php';
wajib_role('admin_prodi');

// buat ngitung total yang di kartu atas
$total_mhs   = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS jml FROM mahasiswa"))['jml'];
$mhs_kritis  = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS jml FROM riwayat_status_risiko WHERE id_risiko IN (4,5)"))['jml'];
$lap_baru    = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS jml FROM laporan_early_warning WHERE status_tindak_lanjut = 'Baru'"))['jml'];
$total_sp    = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS jml FROM surat_peringatan"))['jml'];

// mengambil data dropdown prodi dan dosen
$list_prodi  = mysqli_query($conn, "SELECT * FROM prodi ORDER BY nama_prodi ASC");
$list_dosen  = mysqli_query($conn, "SELECT * FROM dosen ORDER BY nama_dosen ASC");
$dosen_arr   = [];
while ($d = mysqli_fetch_assoc($list_dosen)) {
    $dosen_arr[] = $d;
}

// buat ngambil data Mahasiswa + Plotting Dosen Wali + Status Risiko Terbaru
$q_mhs = "SELECT m.*, p.nama_prodi, pp.id_plotting, pp.nidn, d.nama_dosen, lr.nama_level, rsr.skor_risiko
          FROM mahasiswa m
          LEFT JOIN prodi p ON m.kode_prodi = p.kode_prodi
          LEFT JOIN plotting_perwalian pp ON m.nim = pp.nim AND pp.status_perwalian = 'Aktif'
          LEFT JOIN dosen d ON pp.nidn = d.nidn
          LEFT JOIN riwayat_status_risiko rsr ON m.nim = rsr.nim AND rsr.id_ta = 5
          LEFT JOIN level_risiko lr ON rsr.id_risiko = lr.id_risiko
          ORDER BY m.nama ASC";
$data_mhs = mysqli_query($conn, $q_mhs);

// buat ngambil data Mahasiswa Berisiko Tinggi untuk Penerbitan SP
$q_risiko = "SELECT rsr.id_riwayat, m.nim, m.nama, lr.nama_level, rsr.skor_risiko
             FROM riwayat_status_risiko rsr
             JOIN mahasiswa m ON rsr.nim = m.nim
             JOIN level_risiko lr ON rsr.id_risiko = lr.id_risiko
             WHERE rsr.id_risiko IN (3, 4, 5)
             ORDER BY rsr.skor_risiko DESC, m.nama ASC";
$data_risiko = mysqli_query($conn, $q_risiko);

// buat ngambil surat Peringatan Terbit
$q_sp = "SELECT sp.*, m.nim, m.nama, ap.nama_admin
         FROM surat_peringatan sp
         JOIN riwayat_status_risiko rsr ON sp.id_riwayat = rsr.id_riwayat
         JOIN mahasiswa m ON rsr.nim = m.nim
         JOIN admin_prodi ap ON sp.id_admin = ap.id_admin
         ORDER BY sp.tanggal_terbit DESC, sp.nomor_sp DESC";
$data_sp = mysqli_query($conn, $q_sp);
?>


<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin Prodi - AEWS UPI</title>
    <link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="theme-admin">

<!-- navbar -->
<nav class="navbar navbar-expand-lg aews-navbar sticky-top">
    <div class="container-fluid px-4">
        <a href="dashboard.php" class="aews-brand">
            <div class="aews-brand-icon">
                <i class="bi bi-mortarboard-fill"></i>
            </div>
            <div>
                <div class="aews-brand-title">AEWS UPI</div>
                <div class="aews-brand-sub">Panel Admin Program Studi</div>
            </div>
        </a>
        <div class="ms-auto d-flex align-items-center gap-2 gap-md-3">
            <div class="aews-user-pill">
                <span class="aews-avatar"><?= strtoupper(substr($_SESSION['nama_lengkap'] ?? 'A', 0, 1)) ?></span>
                <span class="d-none d-sm-inline">Halo, <strong><?= htmlspecialchars($_SESSION['nama_lengkap']) ?></strong></span>
            </div>
            <a href="../auth/logout.php" class="btn btn-logout-pill">
                <i class="bi bi-box-arrow-right me-1"></i>Logout
            </a>
        </div>
    </div>
</nav>

<div class="container-fluid px-4 py-4">

    <!-- Page Header -->
    <div class="aews-page-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
        <div>
            <span class="aews-role-badge mb-2">
                <i class="bi bi-building-gear"></i> Administrator Prodi
            </span>
            <h4 class="fw-bold mb-1">Dashboard Monitoring &amp; Perwalian</h4>
            <p class="text-muted small mb-0">Kelola data mahasiswa, plotting dosen wali aktif, serta penerbitan Surat Peringatan (SP).</p>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-primary btn-sm px-3 py-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalTambahMhs">
                <i class="bi bi-person-plus-fill me-1"></i> Tambah Mahasiswa &amp; Plotting
            </button>
        </div>
    </div>

    <!-- Notifikasi Alert -->
    <?php if (isset($_GET['msg'])): ?>
        <?php $is_sukses = ($_GET['status'] ?? '') === 'sukses'; ?>
        <div class="alert alert-<?= $is_sukses ? 'success' : 'danger' ?> aews-alert <?= $is_sukses ? 'aews-auto-dismiss' : '' ?> alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
            <i class="bi bi-<?= $is_sukses ? 'check-circle-fill' : 'exclamation-octagon-fill' ?>"></i>
            <div><?= htmlspecialchars($_GET['msg']) ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- kartu Statistik -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="card aews-stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="aews-stat-label">Total Mahasiswa</div>
                        <div class="aews-stat-value text-dark"><?= $total_mhs ?> <span class="fs-6 fw-medium text-muted">Mhs</span></div>
                    </div>
                    <div class="aews-stat-icon icon-soft-primary">
                        <i class="bi bi-people-fill"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card aews-stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="aews-stat-label">Risiko Kritis / Sangat Kritis</div>
                        <div class="aews-stat-value text-danger"><?= $mhs_kritis ?> <span class="fs-6 fw-medium text-muted">Mhs</span></div>
                    </div>
                    <div class="aews-stat-icon icon-soft-danger">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card aews-stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="aews-stat-label">Laporan Early Warning Baru</div>
                        <div class="aews-stat-value text-warning"><?= $lap_baru ?> <span class="fs-6 fw-medium text-muted">Laporan</span></div>
                    </div>
                    <div class="aews-stat-icon icon-soft-warning">
                        <i class="bi bi-bell-fill"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card aews-stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="aews-stat-label">Surat Peringatan Terbit</div>
                        <div class="aews-stat-value text-dark"><?= $total_sp ?> <span class="fs-6 fw-medium text-muted">Surat</span></div>
                    </div>
                    <div class="aews-stat-icon icon-soft-dark">
                        <i class="bi bi-file-earmark-text-fill"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Navigasi Tab Fitur Admin -->
    <ul class="nav nav-tabs aews-nav-tabs mb-3" id="adminTab" role="tablist">
        <!-- tab mahasiswa -->
        <li class="nav-item">
            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-mhs" type="button">
                <i class="bi bi-diagram-3-fill"></i>
                <span>1. Data Mahasiswa &amp; Plotting Perwalian</span>
            </button>
        </li>
        <!-- tab sp -->
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-sp" type="button">
                <i class="bi bi-file-earmark-medical-fill"></i>
                <span>2. Penerbitan Surat Peringatan (SP)</span>
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <!-- TAB 1: DATA MAHASISWA & PLOTTING PERWALIAN -->
        <div class="tab-pane fade show active" id="tab-mhs">
            <div class="card aews-card">
                <div class="card-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                    <div>
                        <h6 class="mb-0 fw-bold">Daftar Mahasiswa &amp; Dosen Wali Aktif</h6>
                        <span class="text-muted" style="font-size: 0.78rem;">Pantau plotting wali dan status risiko akademik tiap mahasiswa.</span>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <div class="aews-search-wrap">
                            <i class="bi bi-search"></i>
                            <input type="text" class="form-control form-control-sm" placeholder="Cari NIM, nama, dosen..." data-table-search="#tableAdminMhs">
                        </div>
                        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalTambahMhs">
                            <i class="bi bi-plus-lg me-1"></i> Tambah Mahasiswa
                        </button>
                    </div>
                </div>
                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover aews-table align-middle small" id="tableAdminMhs">
                        <thead>
                            <tr>
                                <th class="ps-3">No</th>
                                <th>NIM</th>
                                <th>Nama Mahasiswa</th>
                                <th>Prodi</th>
                                <th>Dosen Wali</th>
                                <th>Status Risiko</th>
                                <th class="pe-3 text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $no = 1; 
                            $modals_wali = '';
                            // buat mengatur warna menggunakan bootstrap bagian status resiko
                            while ($row = mysqli_fetch_assoc($data_mhs)): 
                                $badge = 'secondary';
                                if ($row['nama_level'] === 'Aman') $badge = 'success';
                                elseif ($row['nama_level'] === 'Pantauan') $badge = 'info text-dark';
                                elseif ($row['nama_level'] === 'Waspada') $badge = 'warning text-dark';
                                elseif (in_array($row['nama_level'], ['Kritis', 'Sangat Kritis'])) $badge = 'danger';
                            ?>
                            <tr>
                                <!-- disini isinya (data mahasiswa) -->
                                <td class="ps-3 text-muted"><?= $no++ ?></td>
                                <td><span class="nim-chip"><?= htmlspecialchars($row['nim']) ?></span></td>
                                <td class="fw-semibold text-dark"><?= htmlspecialchars($row['nama']) ?></td>
                                <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($row['kode_prodi']) ?></span></td>
                                <td>
                                    <?php if (!empty($row['nama_dosen'])): ?>
                                        <span class="text-dark"><?= htmlspecialchars($row['nama_dosen']) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted fst-italic">Belum Diplot</span>
                                    <?php endif; ?>
                                </td>
                                <!-- status resiko -->
                                <td>
                                    <?php if ($row['nama_level']): ?>
                                        <span class="badge bg-<?= $badge ?>"><?= $row['nama_level'] ?> (Skor: <?= $row['skor_risiko'] ?>)</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-subtle text-secondary">Belum Dievaluasi</span>
                                    <?php endif; ?>
                                </td>
                                <td class="pe-3 text-end text-nowrap">
                                    <?php if ($row['id_plotting']): ?>
                                    <!-- tombol ganti wali -->
                                    <button type="button" class="btn btn-outline-primary btn-sm px-2 py-1"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalEditWali<?= $row['id_plotting'] ?>">
                                        <i class="bi bi-arrow-left-right me-1"></i>Ganti Wali
                                    </button>
                                    <?php endif; ?>
                                    <!-- tombol hapus -->
                                    <a href="proses_admin.php?hapus_mhs=<?= $row['nim'] ?>"
                                       onclick="return confirm('Yakin ingin menghapus mahasiswa <?= htmlspecialchars($row['nama']) ?>?')"
                                       class="btn btn-outline-danger btn-sm px-2 py-1">
                                        <i class="bi bi-trash"></i>
                                    </a>
                                </td>
                            </tr>
                            <?php
                            // modal ketika mau ganti walidosen
                                if ($row['id_plotting']) {
                                    $options = '';
                                    foreach ($dosen_arr as $dsn) {
                                        $sel = ($dsn['nidn'] === $row['nidn']) ? 'selected' : '';
                                        $options .= '<option value="' . htmlspecialchars($dsn['nidn']) . '" ' . $sel . '>'
                                                  . htmlspecialchars($dsn['nama_dosen']) . ' (' . htmlspecialchars($dsn['kode_prodi']) . ')</option>';
                                    }
                                    $modals_wali .= '
                                    <div class="modal fade" id="modalEditWali' . $row['id_plotting'] . '" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <form action="proses_admin.php" method="POST" class="modal-content">
                                                <div class="modal-header">
                                                    <h6 class="modal-title fw-bold"><i class="bi bi-person-gear me-2 text-primary"></i>Ganti Dosen Wali — ' . htmlspecialchars($row['nama']) . '</h6>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body p-4">
                                                    <input type="hidden" name="id_plotting" value="' . $row['id_plotting'] . '">
                                                    <label class="form-label small fw-semibold text-secondary">Pilih Dosen Wali Baru</label>
                                                    <select name="nidn_baru" class="form-select" required>' . $options . '</select>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-light border btn-sm" data-bs-dismiss="modal">Batal</button>
                                                    <button type="submit" name="update_plotting" class="btn btn-primary btn-sm px-3">Simpan Perubahan</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>';
                                }
                            endwhile; 
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?= $modals_wali ?>
        </div>

        <!-- TAB 2: PENERBITAN SURAT PERINGATAN (SP) -->
        <div class="tab-pane fade" id="tab-sp">
            <div class="row g-4">
                <div class="col-lg-4">
                    <!-- section penerbitan sp -->
                    <div class="card aews-card">
                        <div class="card-header">
                            <h6 class="fw-bold mb-0"><i class="bi bi-file-earmark-plus text-danger me-2"></i>Terbitkan Surat Peringatan</h6>
                        </div>
                        <div class="card-body p-4">
                            <form action="proses_admin.php" method="POST">
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold text-secondary">Nomor Surat Peringatan</label>
                                    <input type="text" name="nomor_sp" class="form-control form-control-sm" placeholder="Contoh: 009/SP/PILKOM/XII/2026" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold text-secondary">Mahasiswa (Status Risiko)</label>
                                    <select name="id_riwayat" class="form-select form-select-sm" required>
                                        <option value="">-- Pilih Mahasiswa Berisiko --</option>
                                        <?php while ($r = mysqli_fetch_assoc($data_risiko)): ?>
                                            <option value="<?= $r['id_riwayat'] ?>">
                                                <?= $r['nim'] ?> - <?= htmlspecialchars($r['nama']) ?> [<?= $r['nama_level'] ?>]
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="row g-2 mb-3">
                                    <div class="col-md-4">
                                        <label class="form-label small fw-semibold text-secondary">Tingkat SP</label>
                                        <select name="tingkat_sp" class="form-select form-select-sm">
                                            <option value="1">SP 1</option>
                                            <option value="2">SP 2</option>
                                            <option value="3">SP 3</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-semibold text-secondary">Tgl Terbit</label>
                                        <input type="date" name="tanggal_terbit" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-semibold text-secondary">Batas Respon</label>
                                        <input type="date" name="batas_waktu_respon" class="form-control form-control-sm" value="<?= date('Y-m-d', strtotime('+14 days')) ?>" required>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold text-secondary">Alasan Penerbitan SP</label>
                                    <textarea name="alasan_sp" rows="3" class="form-control form-control-sm" placeholder="Tuliskan alasan akademik/kehadiran..." required></textarea>
                                </div>
                                <button type="submit" name="terbitkan_sp" class="btn btn-danger btn-sm w-100 py-2">
                                    <i class="bi bi-send-fill me-1"></i> Terbitkan Surat Peringatan
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card aews-card">
                        <div class="card-header d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
                            <h6 class="fw-bold mb-0"><i class="bi bi-clock-history text-primary me-2"></i>Riwayat Surat Peringatan Diterbitkan</h6>
                            <div class="aews-search-wrap">
                                <i class="bi bi-search"></i>
                                <input type="text" class="form-control form-control-sm" placeholder="Cari nomor SP atau nama..." data-table-search="#tableAdminSp">
                            </div>
                        </div>
                        <div class="card-body p-0 table-responsive">
                            <table class="table table-hover aews-table table-sm small align-middle" id="tableAdminSp">
                                <thead>
                                    <tr>
                                        <th class="ps-3">Nomor SP</th>
                                        <th>Mahasiswa</th>
                                        <th>Tingkat</th>
                                        <th>Tgl Terbit</th>
                                        <th>Batas Respon</th>
                                        <th class="pe-3">Penerbit</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <!-- nganbil data yang resiko sp nya tinggi -->
                                    <?php while ($sp = mysqli_fetch_assoc($data_sp)): ?>
                                    <tr>
                                        <td class="ps-3 fw-semibold text-dark"><?= htmlspecialchars($sp['nomor_sp']) ?></td>
                                        <td><span class="nim-chip me-1"><?= $sp['nim'] ?></span> <?= htmlspecialchars($sp['nama']) ?></td>
                                        <td><span class="badge bg-danger">SP <?= $sp['tingkat_sp'] ?></span></td>
                                        <td><?= $sp['tanggal_terbit'] ?></td>
                                        <td><?= $sp['batas_waktu_respon'] ?></td>
                                        <td class="pe-3"><?= htmlspecialchars($sp['nama_admin']) ?></td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Tambah Mahasiswa Baru + Auto Plotting + Auto User -->
<div class="modal fade" id="modalTambahMhs" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="proses_admin.php" method="POST" class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-person-plus-fill text-primary me-2"></i>Tambah Mahasiswa Baru &amp; Plotting</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold text-secondary">NIM</label>
                        <input type="text" name="nim" class="form-control form-control-sm" placeholder="Contoh: 2509001" required>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small fw-semibold text-secondary">Program Studi</label>
                        <select name="kode_prodi" class="form-select form-select-sm" required>
                            <?php while ($p = mysqli_fetch_assoc($list_prodi)): ?>
                                <option value="<?= $p['kode_prodi'] ?>" <?= $p['kode_prodi'] === 'PILKOM' ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($p['nama_prodi']) ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold text-secondary">Nama Lengkap Mahasiswa</label>
                    <input type="text" name="nama" class="form-control form-control-sm" required>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-secondary">Angkatan</label>
                        <input type="number" name="angkatan" class="form-control form-control-sm" value="2025" required>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold text-secondary">No. HP / WhatsApp</label>
                        <input type="text" name="no_hp" class="form-control form-control-sm" placeholder="0857...">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold text-secondary">Email UPI</label>
                    <input type="email" name="email" class="form-control form-control-sm" placeholder="nim@upi.edu" required>
                </div>
                <div class="mb-1">
                    <label class="form-label small fw-semibold text-secondary">Plotting Dosen Wali</label>
                    <select name="nidn_wali" class="form-select form-select-sm" required>
                        <?php foreach ($dosen_arr as $dsn): ?>
                            <option value="<?= $dsn['nidn'] ?>" <?= $dsn['nidn'] === '0010108010' ? 'selected' : '' ?>>
                                <?= htmlspecialchars($dsn['nama_dosen']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" name="tambah_mahasiswa" class="btn btn-primary btn-sm px-3">
                    <i class="bi bi-check2-circle me-1"></i> Simpan &amp; Buat Akun
                </button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/app.js"></script>
</body>
</html>