<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../config/koneksi.php';

if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header("Location: ../index.php?pesan=belum_login");
    exit;
}
if (($_SESSION['role'] ?? '') !== 'dosen_wali') {
    header("Location: ../index.php?pesan=akses_ditolak");
    exit;
}

$nidn = $_SESSION['nidn'] ?? '';

function get_cols($conn, $table) {
    $cols = [];
    try {
        $res = mysqli_query($conn, "SHOW COLUMNS FROM `$table`");
        if ($res) {
            while ($r = mysqli_fetch_assoc($res)) {
                $cols[] = $r['Field'];
            }
        }
    } catch (Throwable $e) {}
    return $cols;
}

$cols_lew  = get_cols($conn, 'laporan_early_warning');
$cols_sesi = get_cols($conn, 'sesi_bimbingan');
$cols_krs  = get_cols($conn, 'rekomendasi_krs');

// Ambil daftar level risiko
$levels = [];
try {
    $q_level = mysqli_query($conn, "SELECT * FROM level_risiko ORDER BY id_risiko ASC");
    if ($q_level) {
        while ($lv = mysqli_fetch_assoc($q_level)) {
            $levels[] = $lv;
        }
    }
} catch (Throwable $e) {}

// 1. Query Mahasiswa Bimbingan
$mhs_list = [];
$jml_waspada_kritis = 0;
try {
    $q_bimbingan = "SELECT pp.id_plotting, m.nim, m.nama, m.angkatan, m.no_hp, p.nama_prodi,
                           rsr.id_risiko, rsr.skor_risiko, rsr.tanggal_penetapan, rsr.catatan_penetapan, lr.nama_level
                    FROM plotting_perwalian pp
                    JOIN mahasiswa m ON pp.nim = m.nim
                    LEFT JOIN prodi p ON m.kode_prodi = p.kode_prodi
                    LEFT JOIN riwayat_status_risiko rsr ON m.nim = rsr.nim AND rsr.id_ta = 5
                    LEFT JOIN level_risiko lr ON rsr.id_risiko = lr.id_risiko
                    WHERE pp.nidn = '$nidn' AND pp.status_perwalian = 'Aktif'
                    ORDER BY rsr.skor_risiko DESC, m.nama ASC";
    $res_bimbingan = mysqli_query($conn, $q_bimbingan);
    if ($res_bimbingan) {
        while ($row = mysqli_fetch_assoc($res_bimbingan)) {
            $mhs_list[] = $row;
            if (in_array($row['id_risiko'] ?? 0, [3, 4, 5])) {
                $jml_waspada_kritis++;
            }
        }
    }
} catch (Throwable $e) {}

// 2. Query Laporan Early Warning
$jml_lap_baru = 0;
$laporan_list = [];
try {
    $join_dosen_lew = "";
    $sel_pelapor    = "'-' AS pelapor";
    if (in_array('nidn_pelapor', $cols_lew)) {
        $join_dosen_lew = "LEFT JOIN dosen d ON lew.nidn_pelapor = d.nidn";
        $sel_pelapor    = "d.nama_dosen AS pelapor";
    } elseif (in_array('nidn', $cols_lew)) {
        $join_dosen_lew = "LEFT JOIN dosen d ON lew.nidn = d.nidn";
        $sel_pelapor    = "d.nama_dosen AS pelapor";
    } elseif (in_array('id_dosen_kelas', $cols_lew)) {
        $join_dosen_lew = "LEFT JOIN dosen_kelas dk ON lew.id_dosen_kelas = dk.id_dosen_kelas LEFT JOIN dosen d ON dk.nidn = d.nidn";
        $sel_pelapor    = "d.nama_dosen AS pelapor";
    }

    $join_mk_lew = "";
    $sel_mk      = "'-' AS nama_mk";
    if (in_array('id_kelas', $cols_lew)) {
        $join_mk_lew = "LEFT JOIN kelas_perkuliahan kp ON lew.id_kelas = kp.id_kelas LEFT JOIN mata_kuliah mk ON kp.kode_mk = mk.kode_mk";
        $sel_mk      = "mk.nama_mk";
    } elseif (in_array('id_dosen_kelas', $cols_lew)) {
        $join_mk_lew = "LEFT JOIN kelas_perkuliahan kp ON dk.id_kelas = kp.id_kelas LEFT JOIN mata_kuliah mk ON kp.kode_mk = mk.kode_mk";
        $sel_mk      = "mk.nama_mk";
    }

    $order_lew = in_array('tanggal_laporan', $cols_lew) ? "lew.tanggal_laporan DESC" : "lew.id_laporan DESC";

    $q_laporan = "SELECT lew.*, m.nim, m.nama AS nama_mhs, $sel_pelapor, $sel_mk
                  FROM laporan_early_warning lew
                  JOIN plotting_perwalian pp ON lew.nim = pp.nim AND pp.status_perwalian = 'Aktif'
                  JOIN mahasiswa m ON lew.nim = m.nim
                  $join_dosen_lew
                  $join_mk_lew
                  WHERE pp.nidn = '$nidn'
                  ORDER BY $order_lew";
    $res_laporan = mysqli_query($conn, $q_laporan);
    if ($res_laporan) {
        while ($lp = mysqli_fetch_assoc($res_laporan)) {
            $laporan_list[] = $lp;
            if (($lp['status_tindak_lanjut'] ?? '') === 'Baru') $jml_lap_baru++;
        }
    }
} catch (Throwable $e) {}

// 3. Query Riwayat Sesi Bimbingan
$sesi_list = [];
try {
    if (in_array('id_plotting', $cols_sesi)) {
        $q_sesi = "SELECT sb.*, m.nim, m.nama
                   FROM sesi_bimbingan sb
                   JOIN plotting_perwalian pp ON sb.id_plotting = pp.id_plotting
                   JOIN mahasiswa m ON pp.nim = m.nim
                   WHERE pp.nidn = '$nidn'
                   ORDER BY sb.id_sesi DESC";
    } elseif (in_array('nim', $cols_sesi)) {
        $q_sesi = "SELECT sb.*, m.nim, m.nama
                   FROM sesi_bimbingan sb
                   JOIN plotting_perwalian pp ON sb.nim = pp.nim AND pp.status_perwalian = 'Aktif'
                   JOIN mahasiswa m ON sb.nim = m.nim
                   WHERE pp.nidn = '$nidn'
                   ORDER BY sb.id_sesi DESC";
    } else {
        $q_sesi = "";
    }
    if ($q_sesi !== "") {
        $res_sesi = mysqli_query($conn, $q_sesi);
        while ($s = mysqli_fetch_assoc($res_sesi)) {
            $sesi_list[] = $s;
        }
    }
} catch (Throwable $e) {}

// 4. Query Riwayat Rekomendasi KRS (Dukung relasi via id_sesi, id_plotting, maupun nim)
$krs_list = [];
try {
    if (in_array('id_sesi', $cols_krs)) {
        $join_sb = in_array('id_plotting', $cols_sesi)
            ? "JOIN plotting_perwalian pp ON sb.id_plotting = pp.id_plotting JOIN mahasiswa m ON pp.nim = m.nim"
            : "JOIN plotting_perwalian pp ON sb.nim = pp.nim AND pp.status_perwalian = 'Aktif' JOIN mahasiswa m ON sb.nim = m.nim";
        $sel_tgl_sb = in_array('tanggal_bimbingan', $cols_sesi)
            ? "sb.tanggal_bimbingan"
            : (in_array('tanggal_realisasi', $cols_sesi) ? "sb.tanggal_realisasi AS tanggal_bimbingan" : "'-' AS tanggal_bimbingan");
        $q_krs = "SELECT rk.*, m.nim, m.nama, $sel_tgl_sb
                  FROM rekomendasi_krs rk
                  JOIN sesi_bimbingan sb ON rk.id_sesi = sb.id_sesi
                  $join_sb
                  WHERE pp.nidn = '$nidn'
                  ORDER BY rk.id_rekomendasi DESC";
    } elseif (in_array('id_plotting', $cols_krs)) {
        $q_krs = "SELECT rk.*, m.nim, m.nama
                  FROM rekomendasi_krs rk
                  JOIN plotting_perwalian pp ON rk.id_plotting = pp.id_plotting
                  JOIN mahasiswa m ON pp.nim = m.nim
                  WHERE pp.nidn = '$nidn'
                  ORDER BY rk.id_rekomendasi DESC";
    } elseif (in_array('nim', $cols_krs)) {
        $q_krs = "SELECT rk.*, m.nim, m.nama
                  FROM rekomendasi_krs rk
                  JOIN plotting_perwalian pp ON rk.nim = pp.nim AND pp.status_perwalian = 'Aktif'
                  JOIN mahasiswa m ON rk.nim = m.nim
                  WHERE pp.nidn = '$nidn'
                  ORDER BY rk.id_rekomendasi DESC";
    } else {
        $q_krs = "";
    }
    if ($q_krs !== "") {
        $res_krs = mysqli_query($conn, $q_krs);
        while ($k = mysqli_fetch_assoc($res_krs)) {
            $krs_list[] = $k;
        }
    }
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Dosen Wali - AEWS UPI</title>
    <link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="theme-dosen-wali">

<nav class="navbar navbar-expand-lg aews-navbar sticky-top">
    <div class="container-fluid px-4">
        <a href="dashboard.php" class="aews-brand">
            <div class="aews-brand-icon">
                <i class="bi bi-person-workspace"></i>
            </div>
            <div>
                <div class="aews-brand-title">AEWS UPI</div>
                <div class="aews-brand-sub">Portal Dosen Pembimbing Akademik (Wali)</div>
            </div>
        </a>
        <div class="ms-auto d-flex align-items-center gap-2 gap-md-3">
            <div class="aews-user-pill">
                <span class="aews-avatar"><?= strtoupper(substr($_SESSION['nama_lengkap'] ?? 'D', 0, 1)) ?></span>
                <span class="d-none d-sm-inline">Selamat datang, <strong><?= htmlspecialchars($_SESSION['nama_lengkap'] ?? 'Dosen Wali') ?></strong></span>
            </div>
            <a href="../auth/logout.php" class="btn btn-logout-pill">
                <i class="bi bi-box-arrow-right me-1"></i>Logout
            </a>
        </div>
    </div>
</nav>

<div class="container-fluid px-4 py-4">

    <div class="aews-page-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
        <div>
            <span class="aews-role-badge mb-2">
                <i class="bi bi-shield-check"></i> Dosen Pembimbing Akademik
            </span>
            <h4 class="fw-bold mb-1">Perwalian &amp; Tindak Lanjut Early Warning</h4>
            <p class="text-muted small mb-0">Pantau status risiko anak wali, tangani laporan dosen MK, catat sesi bimbingan, dan terbitkan rekomendasi KRS.</p>
        </div>
    </div>

    <?php if (isset($_GET['msg'])): ?>
        <?php $is_sukses = ($_GET['status'] ?? '') === 'sukses'; ?>
        <div class="alert alert-<?= $is_sukses ? 'success' : 'danger' ?> aews-alert <?= $is_sukses ? 'aews-auto-dismiss' : '' ?> alert-dismissible fade show d-flex align-items-center gap-2">
            <i class="bi bi-<?= $is_sukses ? 'check-circle-fill' : 'exclamation-octagon-fill' ?>"></i>
            <div><?= htmlspecialchars($_GET['msg']) ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Kartu Statistik -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card aews-stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="aews-stat-label">Mahasiswa Perwalian Aktif</div>
                        <div class="aews-stat-value text-dark"><?= count($mhs_list) ?> <span class="fs-6 fw-medium text-muted">Mahasiswa</span></div>
                    </div>
                    <div class="aews-stat-icon icon-soft-info">
                        <i class="bi bi-people-fill"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card aews-stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="aews-stat-label">Perlu Perhatian (Waspada / Kritis)</div>
                        <div class="aews-stat-value text-danger"><?= $jml_waspada_kritis ?> <span class="fs-6 fw-medium text-muted">Mahasiswa</span></div>
                    </div>
                    <div class="aews-stat-icon icon-soft-danger">
                        <i class="bi bi-heart-pulse-fill"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card aews-stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="aews-stat-label">Laporan Early Warning Baru</div>
                        <div class="aews-stat-value text-warning"><?= $jml_lap_baru ?> <span class="fs-6 fw-medium text-muted">Laporan Masuk</span></div>
                    </div>
                    <div class="aews-stat-icon icon-soft-warning">
                        <i class="bi bi-bell-fill"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Navigasi Tab -->
    <ul class="nav nav-tabs aews-nav-tabs mb-3" role="tablist">
        <li class="nav-item">
            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-bimbingan" type="button">
                <i class="bi bi-person-lines-fill"></i>
                <span>1. Mahasiswa Bimbingan &amp; Risiko</span>
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-laporan" type="button">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <span>2. Laporan Early Warning</span>
                <?php if ($jml_lap_baru > 0): ?>
                    <span class="badge rounded-pill bg-danger ms-1"><?= $jml_lap_baru ?> Baru</span>
                <?php endif; ?>
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-sesi" type="button">
                <i class="bi bi-journal-check"></i>
                <span>3. Catat Sesi Bimbingan</span>
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-krs" type="button">
                <i class="bi bi-card-checklist"></i>
                <span>4. Rekomendasi KRS</span>
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <!-- TAB 1: MAHASISWA BIMBINGAN -->
        <div class="tab-pane fade show active" id="tab-bimbingan">
            <div class="card aews-card">
                <div class="card-header d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
                    <div>
                        <h6 class="mb-0 fw-bold">Daftar Mahasiswa Anak Wali</h6>
                        <span class="text-muted" style="font-size: 0.78rem;">Status &amp; skor risiko diinput oleh Dosen Mata Kuliah pengampu kelas.</span>
                    </div>
                    <div class="aews-search-wrap">
                        <i class="bi bi-search"></i>
                        <input type="text" class="form-control form-control-sm" placeholder="Cari NIM, nama, status..." data-table-search="#tableWaliMhs">
                    </div>
                </div>
                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover aews-table align-middle small" id="tableWaliMhs">
                        <thead>
                            <tr>
                                <th class="ps-3">No</th>
                                <th>NIM</th>
                                <th>Nama Mahasiswa</th>
                                <th>Angkatan</th>
                                <th>Status Risiko</th>
                                <th class="pe-3">Catatan Penetapan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $no = 1;
                            foreach ($mhs_list as $m): 
                                $badge = 'secondary';
                                if (($m['nama_level'] ?? '') === 'Aman') $badge = 'success';
                                elseif (($m['nama_level'] ?? '') === 'Pantauan') $badge = 'info text-dark';
                                elseif (($m['nama_level'] ?? '') === 'Waspada') $badge = 'warning text-dark';
                                elseif (in_array(($m['nama_level'] ?? ''), ['Kritis', 'Sangat Kritis'])) $badge = 'danger';
                            ?>
                            <tr>
                                <td class="ps-3 text-muted"><?= $no++ ?></td>
                                <td><span class="nim-chip"><?= htmlspecialchars($m['nim']) ?></span></td>
                                <td class="fw-semibold text-dark"><?= htmlspecialchars($m['nama']) ?></td>
                                <td><span class="badge bg-light text-dark border"><?= $m['angkatan'] ?></span></td>
                                <td>
                                    <?php if (!empty($m['nama_level'])): ?>
                                        <span class="badge bg-<?= $badge ?>"><?= $m['nama_level'] ?> (Skor: <?= $m['skor_risiko'] ?>)</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-subtle text-secondary">Belum Dievaluasi</span>
                                    <?php endif; ?>
                                </td>
                                <td class="pe-3 text-muted"><?= htmlspecialchars($m['catatan_penetapan'] ?? '-') ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB 2: LAPORAN EARLY WARNING MASUK -->
        <div class="tab-pane fade" id="tab-laporan">
            <div class="card aews-card">
                <div class="card-header d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
                    <h6 class="fw-bold mb-0"><i class="bi bi-inbox-fill text-warning me-2"></i>Laporan Early Warning dari Dosen Mata Kuliah</h6>
                    <div class="aews-search-wrap">
                        <i class="bi bi-search"></i>
                        <input type="text" class="form-control form-control-sm" placeholder="Cari mahasiswa, MK, pelapor..." data-table-search="#tableWaliLaporan">
                    </div>
                </div>
                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover aews-table align-middle small" id="tableWaliLaporan">
                        <thead>
                            <tr>
                                <th class="ps-3">Tanggal</th>
                                <th>Mahasiswa</th>
                                <th>Mata Kuliah &amp; Pelapor</th>
                                <th>Deskripsi Masalah</th>
                                <th>Status</th>
                                <th class="pe-3">Tindak Lanjut</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($laporan_list)): ?>
                                <tr data-empty-row><td colspan="6" class="aews-empty"><i class="bi bi-check2-all"></i>Belum ada laporan Early Warning untuk mahasiswa bimbingan Anda.</td></tr>
                            <?php else: foreach ($laporan_list as $lp): ?>
                                <?php
                                    $st_val = $lp['status_tindak_lanjut'] ?? 'Baru';
                                    $st_badge = 'danger';
                                    if ($st_val === 'Diproses') $st_badge = 'warning text-dark';
                                    elseif ($st_val === 'Selesai') $st_badge = 'success';
                                    $desk = $lp['deskripsi_laporan'] ?? ($lp['catatan_laporan'] ?? ($lp['keterangan'] ?? '-'));
                                ?>
                                <tr>
                                    <td class="ps-3 text-nowrap"><?= htmlspecialchars($lp['tanggal_laporan'] ?? '-') ?></td>
                                    <td><span class="nim-chip me-1"><?= $lp['nim'] ?></span><div class="fw-semibold text-dark mt-1"><?= htmlspecialchars($lp['nama_mhs']) ?></div></td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars($lp['nama_mk'] ?? '-') ?></div>
                                        <span class="text-muted">Oleh: <?= htmlspecialchars($lp['pelapor'] ?? '-') ?></span>
                                    </td>
                                    <td><?= htmlspecialchars($desk) ?></td>
                                    <td><span class="badge bg-<?= $st_badge ?>"><?= htmlspecialchars($st_val) ?></span></td>
                                    <td class="pe-3">
                                        <form action="proses_wali.php" method="POST" class="d-flex gap-1 align-items-center">
                                            <input type="hidden" name="id_laporan" value="<?= $lp['id_laporan'] ?>">
                                            <select name="status_tindak_lanjut" class="form-select form-select-sm" style="min-width: 110px;">
                                                <option value="Baru" <?= $st_val === 'Baru' ? 'selected' : '' ?>>Baru</option>
                                                <option value="Diproses" <?= $st_val === 'Diproses' ? 'selected' : '' ?>>Diproses</option>
                                                <option value="Selesai" <?= $st_val === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
                                            </select>
                                            <button type="submit" name="update_laporan" class="btn btn-dark btn-sm px-2">Ubah</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB 3: SESI BIMBINGAN PERWALIAN -->
        <div class="tab-pane fade" id="tab-sesi">
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card aews-card">
                        <div class="card-header">
                            <h6 class="fw-bold mb-0"><i class="bi bi-journal-plus text-primary me-2"></i>Catat Sesi Bimbingan Baru</h6>
                        </div>
                        <div class="card-body p-4">
                            <form action="proses_wali.php" method="POST">
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold text-secondary">Pilih Mahasiswa</label>
                                    <select name="mhs_pilih" class="form-select form-select-sm" required>
                                        <option value="">-- Pilih Mahasiswa Bimbingan --</option>
                                        <?php foreach ($mhs_list as $m): ?>
                                            <option value="<?= $m['id_plotting'] ?>|<?= $m['nim'] ?>"><?= $m['nim'] ?> - <?= htmlspecialchars($m['nama']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="row g-2 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label small fw-semibold text-secondary">Tanggal</label>
                                        <input type="date" name="tanggal_bimbingan" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-semibold text-secondary">Metode</label>
                                        <select name="metode_bimbingan" class="form-select form-select-sm">
                                            <option value="Tatap Muka">Tatap Muka</option>
                                            <option value="Daring / Zoom">Daring / Zoom</option>
                                            <option value="Chat / WhatsApp">Chat / WhatsApp</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold text-secondary">Topik Bimbingan</label>
                                    <input type="text" name="topik_bimbingan" class="form-control form-control-sm" placeholder="Contoh: Evaluasi Kehadiran &amp; Nilai UTS" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold text-secondary">Hasil / Kesepakatan Bimbingan</label>
                                    <textarea name="hasil_bimbingan" rows="3" class="form-control form-control-sm" required></textarea>
                                </div>
                                <button type="submit" name="simpan_bimbingan" class="btn btn-primary btn-sm w-100 py-2">
                                    <i class="bi bi-save2 me-1"></i> Simpan Catatan Bimbingan
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card aews-card">
                        <div class="card-header d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
                            <h6 class="fw-bold mb-0"><i class="bi bi-clock-history text-primary me-2"></i>Riwayat Sesi Bimbingan</h6>
                            <div class="aews-search-wrap">
                                <i class="bi bi-search"></i>
                                <input type="text" class="form-control form-control-sm" placeholder="Cari mahasiswa atau topik..." data-table-search="#tableWaliSesi">
                            </div>
                        </div>
                        <div class="card-body p-0 table-responsive">
                            <table class="table table-hover aews-table table-sm small align-middle" id="tableWaliSesi">
                                <thead>
                                    <tr>
                                        <th class="ps-3">Tanggal</th>
                                        <th>Mahasiswa</th>
                                        <th>Metode</th>
                                        <th class="pe-3">Topik &amp; Hasil Bimbingan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($sesi_list)): ?>
                                        <tr data-empty-row><td colspan="4" class="aews-empty"><i class="bi bi-journal-x"></i>Belum ada riwayat sesi bimbingan.</td></tr>
                                    <?php else: foreach ($sesi_list as $s): ?>
                                    <?php
                                        $tgl_sesi    = $s['tanggal_bimbingan'] ?? ($s['tanggal_realisasi'] ?? '-');
                                        $metode_sesi = $s['metode_bimbingan'] ?? ($s['jenis_sesi'] ?? '-');
                                        $topik_sesi  = $s['topik_bimbingan'] ?? '';
                                        $hasil_sesi  = $s['hasil_bimbingan'] ?? ($s['ringkasan_hasil'] ?? '-');
                                        if ($topik_sesi === '' && preg_match('/^\[(.*?)\]\s*(.*)$/s', $hasil_sesi, $m_split)) {
                                            $topik_sesi = $m_split[1];
                                            $hasil_sesi = $m_split[2];
                                        }
                                    ?>
                                    <tr>
                                        <td class="ps-3 text-nowrap"><?= htmlspecialchars($tgl_sesi) ?></td>
                                        <td><span class="nim-chip me-1"><?= $s['nim'] ?></span><div class="fw-semibold text-dark mt-1"><?= htmlspecialchars($s['nama']) ?></div></td>
                                        <td><span class="badge bg-info-subtle text-info-emphasis"><?= htmlspecialchars($metode_sesi) ?></span></td>
                                        <td class="pe-3">
                                            <?php if ($topik_sesi !== ''): ?>
                                                <div class="fw-semibold text-dark"><?= htmlspecialchars($topik_sesi) ?></div>
                                            <?php endif; ?>
                                            <span class="text-muted"><?= htmlspecialchars($hasil_sesi) ?></span>
                                        </td>
                                    </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 4: REKOMENDASI KRS -->
        <div class="tab-pane fade" id="tab-krs">
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card aews-card">
                        <div class="card-header">
                            <h6 class="fw-bold mb-0"><i class="bi bi-patch-check-fill text-success me-2"></i>Buat Rekomendasi KRS</h6>
                        </div>
                        <div class="card-body p-4">
                            <form action="proses_wali.php" method="POST">
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold text-secondary">Pilih Mahasiswa</label>
                                    <select name="mhs_pilih" class="form-select form-select-sm" required>
                                        <option value="">-- Pilih Mahasiswa Bimbingan --</option>
                                        <?php foreach ($mhs_list as $m): ?>
                                            <option value="<?= $m['id_plotting'] ?>|<?= $m['nim'] ?>"><?= $m['nim'] ?> - <?= htmlspecialchars($m['nama']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold text-secondary">Batas Maksimal SKS</label>
                                    <input type="number" name="maks_sks" min="12" max="24" value="20" class="form-control form-control-sm" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold text-secondary">Catatan Rekomendasi Mata Kuliah</label>
                                    <textarea name="catatan_rekomendasi" rows="3" class="form-control form-control-sm" placeholder="Contoh: Wajib mengulang Basis Data, maksimal ambil 20 SKS..." required></textarea>
                                </div>
                                <button type="submit" name="simpan_krs" class="btn btn-success btn-sm w-100 py-2">
                                    <i class="bi bi-check2-square me-1"></i> Terbitkan Rekomendasi KRS
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card aews-card">
                        <div class="card-header d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
                            <h6 class="fw-bold mb-0"><i class="bi bi-card-list text-success me-2"></i>Riwayat Rekomendasi KRS</h6>
                            <div class="aews-search-wrap">
                                <i class="bi bi-search"></i>
                                <input type="text" class="form-control form-control-sm" placeholder="Cari mahasiswa atau catatan..." data-table-search="#tableWaliKrs">
                            </div>
                        </div>
                        <div class="card-body p-0 table-responsive">
                            <table class="table table-hover aews-table table-sm small align-middle" id="tableWaliKrs">
                                <thead>
                                    <tr>
                                        <th class="ps-3">Tanggal</th>
                                        <th>Mahasiswa</th>
                                        <th>Maks. SKS</th>
                                        <th class="pe-3">Catatan Rekomendasi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($krs_list)): ?>
                                        <tr data-empty-row><td colspan="4" class="aews-empty"><i class="bi bi-card-text"></i>Belum ada riwayat rekomendasi KRS.</td></tr>
                                    <?php else: foreach ($krs_list as $k): ?>
                                    <tr>
                                        <td class="ps-3 text-nowrap"><?= htmlspecialchars($k['tanggal_rekomendasi'] ?? ($k['tanggal_bimbingan'] ?? '-')) ?></td>
                                        <td><span class="nim-chip me-1"><?= $k['nim'] ?></span> <?= htmlspecialchars($k['nama']) ?></td>
                                        <td><span class="badge bg-primary"><?= $k['maks_sks'] ?? ($k['maks_sks_diizinkan'] ?? ($k['batas_sks'] ?? '-')) ?> SKS</span></td>
                                        <td class="pe-3"><?= htmlspecialchars($k['catatan_rekomendasi'] ?? ($k['catatan_dosen'] ?? ($k['rekomendasi'] ?? '-'))) ?></td>
                                    </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/app.js"></script>
</body>
</html>