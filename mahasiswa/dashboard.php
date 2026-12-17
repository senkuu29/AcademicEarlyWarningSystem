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
if (($_SESSION['role'] ?? '') !== 'mahasiswa') {
    header("Location: ../index.php?pesan=akses_ditolak");
    exit;
}

$nim = $_SESSION['nim'] ?? ($_SESSION['username'] ?? '');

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
$cols_kues = get_cols($conn, 'kuesioner_evaluasi_diri');

// 1. Profil Mahasiswa, Dosen Wali & Status Risiko Terkini
$profil = null;
try {
    $q_profil = "SELECT m.*, p.nama_prodi, d.nama_dosen AS nama_wali, d.nidn AS nidn_wali,
                        pp.id_plotting, rsr.skor_risiko, rsr.tanggal_penetapan, rsr.catatan_penetapan, lr.nama_level
                 FROM mahasiswa m
                 LEFT JOIN prodi p ON m.kode_prodi = p.kode_prodi
                 LEFT JOIN plotting_perwalian pp ON m.nim = pp.nim AND pp.status_perwalian = 'Aktif'
                 LEFT JOIN dosen d ON pp.nidn = d.nidn
                 LEFT JOIN riwayat_status_risiko rsr ON m.nim = rsr.nim AND rsr.id_ta = 5
                 LEFT JOIN level_risiko lr ON rsr.id_risiko = lr.id_risiko
                 WHERE m.nim = '$nim' LIMIT 1";
    $res_p = mysqli_query($conn, $q_profil);
    if ($res_p) {
        $profil = mysqli_fetch_assoc($res_p);
    }
} catch (Throwable $e) {}

// 2. Laporan Early Warning Mahasiswa Ini
$laporan_list = [];
try {
    $join_mk = "";
    $sel_mk  = "'-' AS nama_mk";
    if (in_array('id_kelas', $cols_lew)) {
        $join_mk = "LEFT JOIN kelas_perkuliahan kp ON lew.id_kelas = kp.id_kelas LEFT JOIN mata_kuliah mk ON kp.kode_mk = mk.kode_mk";
        $sel_mk  = "mk.nama_mk";
    } elseif (in_array('id_dosen_kelas', $cols_lew)) {
        $join_mk = "LEFT JOIN dosen_kelas dk ON lew.id_dosen_kelas = dk.id_dosen_kelas LEFT JOIN kelas_perkuliahan kp ON dk.id_kelas = kp.id_kelas LEFT JOIN mata_kuliah mk ON kp.kode_mk = mk.kode_mk";
        $sel_mk  = "mk.nama_mk";
    }
    $q_lap = "SELECT lew.*, $sel_mk FROM laporan_early_warning lew $join_mk WHERE lew.nim = '$nim' ORDER BY lew.id_laporan DESC";
    $res_lap = mysqli_query($conn, $q_lap);
    if ($res_lap) {
        while ($lp = mysqli_fetch_assoc($res_lap)) {
            $laporan_list[] = $lp;
        }
    }
} catch (Throwable $e) {}

// 3. Riwayat Sesi Bimbingan Mahasiswa Ini
$sesi_list = [];
try {
    if (in_array('id_plotting', $cols_sesi)) {
        $q_sesi = "SELECT sb.* FROM sesi_bimbingan sb
                   JOIN plotting_perwalian pp ON sb.id_plotting = pp.id_plotting
                   WHERE pp.nim = '$nim' ORDER BY sb.id_sesi DESC";
    } elseif (in_array('nim', $cols_sesi)) {
        $q_sesi = "SELECT sb.* FROM sesi_bimbingan sb WHERE sb.nim = '$nim' ORDER BY sb.id_sesi DESC";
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

// 4. Riwayat Rekomendasi KRS Mahasiswa Ini
$krs_list = [];
try {
    if (in_array('id_sesi', $cols_krs)) {
        $join_sb = in_array('id_plotting', $cols_sesi)
            ? "JOIN plotting_perwalian pp ON sb.id_plotting = pp.id_plotting WHERE pp.nim = '$nim'"
            : "WHERE sb.nim = '$nim'";
        $sel_tgl_sb = in_array('tanggal_bimbingan', $cols_sesi)
            ? "sb.tanggal_bimbingan"
            : (in_array('tanggal_realisasi', $cols_sesi) ? "sb.tanggal_realisasi AS tanggal_bimbingan" : "'-' AS tanggal_bimbingan");
        $q_krs = "SELECT rk.*, $sel_tgl_sb FROM rekomendasi_krs rk
                  JOIN sesi_bimbingan sb ON rk.id_sesi = sb.id_sesi $join_sb ORDER BY rk.id_rekomendasi DESC";
    } elseif (in_array('id_plotting', $cols_krs)) {
        $q_krs = "SELECT rk.* FROM rekomendasi_krs rk
                  JOIN plotting_perwalian pp ON rk.id_plotting = pp.id_plotting
                  WHERE pp.nim = '$nim' ORDER BY rk.id_rekomendasi DESC";
    } elseif (in_array('nim', $cols_krs)) {
        $q_krs = "SELECT rk.* FROM rekomendasi_krs rk WHERE rk.nim = '$nim' ORDER BY rk.id_rekomendasi DESC";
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

// 5. Riwayat Kuesioner Evaluasi Diri
$kues_list = [];
try {
    if (!empty($cols_kues) && in_array('nim', $cols_kues)) {
        $q_kues = mysqli_query($conn, "SELECT * FROM kuesioner_evaluasi_diri WHERE nim = '$nim' ORDER BY 1 DESC");
        if ($q_kues) {
            while ($ku = mysqli_fetch_assoc($q_kues)) {
                $kues_list[] = $ku;
            }
        }
    }
} catch (Throwable $e) {}

$badge_risiko = 'secondary';
$lvl_nama = $profil['nama_level'] ?? 'Belum Dievaluasi';
if ($lvl_nama === 'Aman') $badge_risiko = 'success';
elseif ($lvl_nama === 'Pantauan') $badge_risiko = 'info';
elseif ($lvl_nama === 'Waspada') $badge_risiko = 'warning text-dark';
elseif (in_array($lvl_nama, ['Kritis', 'Sangat Kritis'])) $badge_risiko = 'danger';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Mahasiswa - AEWS UPI</title>
    <link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="theme-mahasiswa">

<nav class="navbar navbar-expand-lg aews-navbar sticky-top">
    <div class="container-fluid px-4">
        <a href="dashboard.php" class="aews-brand">
            <div class="aews-brand-icon">
                <i class="bi bi-backpack2-fill"></i>
            </div>
            <div>
                <div class="aews-brand-title">AEWS UPI</div>
                <div class="aews-brand-sub">Portal Akademik Mahasiswa</div>
            </div>
        </a>
        <div class="ms-auto d-flex align-items-center gap-2 gap-md-3">
            <div class="aews-user-pill">
                <span class="aews-avatar"><?= strtoupper(substr($profil['nama'] ?? ($_SESSION['nama_lengkap'] ?? $nim), 0, 1)) ?></span>
                <span class="d-none d-sm-inline">Halo, <strong><?= htmlspecialchars($profil['nama'] ?? ($_SESSION['nama_lengkap'] ?? $nim)) ?></strong> (<?= htmlspecialchars($nim) ?>)</span>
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
                <i class="bi bi-person-badge-fill"></i> Mahasiswa Aktif &bull; NIM <?= htmlspecialchars($nim) ?>
            </span>
            <h4 class="fw-bold mb-1">Pantauan Studi &amp; Evaluasi Mandiri</h4>
            <p class="text-muted small mb-0">Cek status risiko akademik, catatan peringatan dini, arahan KRS dari Dosen Wali, dan isi evaluasi diri berkala.</p>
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

    <!-- Kartu Ringkasan Status Akademik -->
    <div class="row g-3 mb-4">
        <div class="col-lg-4">
            <div class="card aews-stat-card">
                <div class="d-flex justify-content-between align-items-start gap-3">
                    <div>
                        <div class="aews-stat-label">Status Risiko Akademik</div>
                        <div class="mt-2 d-flex align-items-center flex-wrap gap-2">
                            <span class="badge bg-<?= $badge_risiko ?> fs-6"><?= htmlspecialchars($lvl_nama) ?></span>
                            <?php if (isset($profil['skor_risiko'])): ?>
                                <span class="small fw-semibold text-muted">(Skor: <?= $profil['skor_risiko'] ?>/100)</span>
                            <?php endif; ?>
                        </div>
                        <div class="small text-muted mt-2">
                            Catatan: <?= htmlspecialchars($profil['catatan_penetapan'] ?? 'Belum ada catatan evaluasi.') ?>
                        </div>
                    </div>
                    <div class="aews-stat-icon icon-soft-success">
                        <i class="bi bi-shield-check"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card aews-stat-card">
                <div class="d-flex justify-content-between align-items-start gap-3">
                    <div>
                        <div class="aews-stat-label">Dosen Pembimbing Akademik (Wali)</div>
                        <div class="fs-6 fw-bold text-dark mt-2"><?= htmlspecialchars($profil['nama_wali'] ?? 'Belum Di-plotting') ?></div>
                        <div class="small text-muted mt-1">
                            NIDN: <?= htmlspecialchars($profil['nidn_wali'] ?? '-') ?><br>
                            Prodi: <?= htmlspecialchars($profil['nama_prodi'] ?? 'Pendidikan Ilmu Komputer') ?>
                        </div>
                    </div>
                    <div class="aews-stat-icon icon-soft-primary">
                        <i class="bi bi-person-vcard-fill"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card aews-stat-card">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <div class="aews-stat-label mb-0">Peringatan Dini &amp; Rekomendasi</div>
                    <div class="aews-stat-icon icon-soft-warning" style="width: 36px; height: 36px; font-size: 1rem; border-radius: 10px;">
                        <i class="bi bi-bell-fill"></i>
                    </div>
                </div>
                <div class="aews-mini-stat-grid">
                    <div class="aews-mini-stat">
                        <div class="aews-mini-stat-val <?= count($laporan_list) > 0 ? 'text-danger' : 'text-dark' ?>">
                            <?= count($laporan_list) ?>
                        </div>
                        <div class="aews-mini-stat-label">Peringatan</div>
                    </div>
                    <div class="aews-mini-stat">
                        <div class="aews-mini-stat-val text-primary">
                            <?= count($krs_list) ?>
                        </div>
                        <div class="aews-mini-stat-label">Rek. KRS</div>
                    </div>
                    <div class="aews-mini-stat">
                        <div class="aews-mini-stat-val text-success">
                            <?= count($sesi_list) ?><span class="fs-6 fw-semibold">x</span>
                        </div>
                        <div class="aews-mini-stat-label">Bimbingan</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Navigasi Tab -->
    <ul class="nav nav-tabs aews-nav-tabs mb-3" role="tablist">
        <li class="nav-item">
            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-peringatan" type="button">
                <i class="bi bi-exclamation-circle-fill"></i>
                <span>1. Peringatan Dini &amp; Rekomendasi KRS</span>
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-bimbingan" type="button">
                <i class="bi bi-chat-left-text-fill"></i>
                <span>2. Riwayat Bimbingan Perwalian</span>
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-kuesioner" type="button">
                <i class="bi bi-clipboard2-pulse-fill"></i>
                <span>3. Isi Evaluasi Diri Mandiri</span>
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <!-- TAB 1: PERINGATAN DINI & REKOMENDASI KRS -->
        <div class="tab-pane fade show active" id="tab-peringatan">
            <div class="row g-4">
                <div class="col-lg-6">
                    <div class="card aews-card h-100">
                        <div class="card-header">
                            <h6 class="fw-bold mb-0 text-danger"><i class="bi bi-exclamation-triangle-fill me-2"></i>Catatan Peringatan Dini (Early Warning)</h6>
                        </div>
                        <div class="card-body p-0 table-responsive">
                            <table class="table table-hover aews-table table-sm small align-middle">
                                <thead>
                                    <tr>
                                        <th class="ps-3">Tanggal</th>
                                        <th>Mata Kuliah</th>
                                        <th>Keterangan</th>
                                        <th class="pe-3">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($laporan_list)): ?>
                                        <tr><td colspan="4" class="aews-empty"><i class="bi bi-emoji-smile"></i>Tidak ada catatan peringatan dini. Pertahankan prestasimu!</td></tr>
                                    <?php else: foreach ($laporan_list as $lp): ?>
                                        <?php
                                            $st_val = $lp['status_tindak_lanjut'] ?? 'Baru';
                                            $st_b = $st_val === 'Selesai' ? 'success' : ($st_val === 'Diproses' ? 'warning text-dark' : 'danger');
                                            $desk = $lp['deskripsi_laporan'] ?? ($lp['catatan_laporan'] ?? ($lp['keterangan'] ?? '-'));
                                        ?>
                                        <tr>
                                            <td class="ps-3 text-nowrap"><?= htmlspecialchars($lp['tanggal_laporan'] ?? '-') ?></td>
                                            <td class="fw-semibold text-dark"><?= htmlspecialchars($lp['nama_mk'] ?? '-') ?></td>
                                            <td><?= htmlspecialchars($desk) ?></td>
                                            <td class="pe-3"><span class="badge bg-<?= $st_b ?>"><?= htmlspecialchars($st_val) ?></span></td>
                                        </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card aews-card h-100">
                        <div class="card-header">
                            <h6 class="fw-bold mb-0 text-primary"><i class="bi bi-card-checklist me-2"></i>Rekomendasi KRS dari Dosen Wali</h6>
                        </div>
                        <div class="card-body p-0 table-responsive">
                            <table class="table table-hover aews-table table-sm small align-middle">
                                <thead>
                                    <tr>
                                        <th class="ps-3">Tanggal</th>
                                        <th>Batas Maks. SKS</th>
                                        <th class="pe-3">Arahan &amp; Catatan Dosen Wali</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($krs_list)): ?>
                                        <tr><td colspan="3" class="aews-empty"><i class="bi bi-journal-text"></i>Belum ada rekomendasi KRS khusus dari Dosen Wali.</td></tr>
                                    <?php else: foreach ($krs_list as $k): ?>
                                        <tr>
                                            <td class="ps-3 text-nowrap"><?= htmlspecialchars($k['tanggal_rekomendasi'] ?? ($k['tanggal_bimbingan'] ?? '-')) ?></td>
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

        <!-- TAB 2: RIWAYAT BIMBINGAN PERWALIAN -->
        <div class="tab-pane fade" id="tab-bimbingan">
            <div class="card aews-card">
                <div class="card-header">
                    <h6 class="fw-bold mb-0"><i class="bi bi-clock-history text-success me-2"></i>Log Sesi Bimbingan dengan Dosen Wali</h6>
                </div>
                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover aews-table table-sm small align-middle">
                        <thead>
                            <tr>
                                <th class="ps-3">Tanggal</th>
                                <th>Metode</th>
                                <th>Topik Pembahasan</th>
                                <th class="pe-3">Hasil / Kesepakatan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($sesi_list)): ?>
                                <tr><td colspan="4" class="aews-empty"><i class="bi bi-chat-dots"></i>Belum ada riwayat sesi bimbingan tercatat.</td></tr>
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
                                    <td><span class="badge bg-info-subtle text-info-emphasis"><?= htmlspecialchars($metode_sesi) ?></span></td>
                                    <td class="fw-semibold text-dark"><?= htmlspecialchars($topik_sesi !== '' ? $topik_sesi : '-') ?></td>
                                    <td class="pe-3"><?= htmlspecialchars($hasil_sesi) ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB 3: KUESIONER EVALUASI DIRI -->
        <div class="tab-pane fade" id="tab-kuesioner">
            <div class="row g-4">
                <div class="col-lg-5">
                    <div class="card aews-card">
                        <div class="card-header">
                            <h6 class="fw-bold mb-0"><i class="bi bi-pencil-square text-success me-2"></i>Form Evaluasi Diri Mahasiswa</h6>
                        </div>
                        <div class="card-body p-4">
                            <p class="text-muted small mb-3">Sampaikan kondisi perkuliahan atau kendala yang sedang kamu alami agar Dosen Wali dapat membantu.</p>
                            <form action="proses_mhs.php" method="POST">
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold text-secondary">Kendala Utama yang Dirasakan</label>
                                    <select name="kendala_utama" class="form-select form-select-sm" required>
                                        <option value="Tidak Ada Kendala">Tidak Ada Kendala (Aman)</option>
                                        <option value="Kesulitan Memahami Materi">Kesulitan Memahami Materi Kuliah</option>
                                        <option value="Manajemen Waktu / Organisasi">Manajemen Waktu / Kesibukan Luar</option>
                                        <option value="Kendala Perangkat / Laptop / Internet">Kendala Perangkat / Laptop / Internet</option>
                                        <option value="Kesehatan / Kondisi Pribadi">Kesehatan / Kondisi Keluarga</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold text-secondary">Tingkat Stres / Beban Kuliah (1 - 5)</label>
                                    <select name="tingkat_beban" class="form-select form-select-sm">
                                        <option value="1">1 - Sangat Ringan</option>
                                        <option value="2">2 - Ringan</option>
                                        <option value="3" selected>3 - Cukup Terkendali</option>
                                        <option value="4">4 - Berat / Mulai Kewalahan</option>
                                        <option value="5">5 - Sangat Berat / Butuh Bimbingan</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold text-secondary">Ceritakan Kondisi / Harapan Bimbingan</label>
                                    <textarea name="catatan_mahasiswa" rows="3" class="form-control form-control-sm" placeholder="Contoh: Laptop sempat rusak sehingga tugas Basis Data tertinggal..." required></textarea>
                                </div>
                                <button type="submit" name="simpan_evaluasi" class="btn btn-success btn-sm w-100 py-2">
                                    <i class="bi bi-send-check-fill me-1"></i> Kirim Evaluasi Diri
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="card aews-card">
                        <div class="card-header">
                            <h6 class="fw-bold mb-0"><i class="bi bi-clock-history text-success me-2"></i>Riwayat Pengisian Evaluasi Diri</h6>
                        </div>
                        <div class="card-body p-0 table-responsive">
                            <table class="table table-hover aews-table table-sm small align-middle">
                                <thead>
                                    <tr>
                                        <th class="ps-3">Tanggal</th>
                                        <th class="pe-3">Kendala / Ringkasan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($kues_list)): ?>
                                        <tr><td colspan="2" class="aews-empty"><i class="bi bi-clipboard"></i>Belum ada riwayat pengisian evaluasi diri.</td></tr>
                                    <?php else: foreach ($kues_list as $ku): ?>
                                        <?php
                                            $tgl_ku     = $ku['tanggal_isi'] ?? ($ku['tanggal_pengisian'] ?? ($ku['tanggal'] ?? '-'));
                                            $stres_ku   = $ku['tingkat_stres'] ?? ($ku['tingkat_beban'] ?? ($ku['skor_stres'] ?? null));
                                            $target_ip  = $ku['target_ip'] ?? null;
                                            $kendala_ku = trim((string) ($ku['kendala_utama'] ?? ''));
                                            $catatan_ku = trim((string) ($ku['catatan_mahasiswa'] ?? ($ku['keterangan'] ?? ($ku['jawaban'] ?? ''))));

                                            // Rapikan jika catatan tersimpan dalam format "[Kendala | Beban: X/5] Catatan" atau "[Kendala] Catatan"
                                            if ($catatan_ku !== '' && preg_match('/^\[(.*?)(?:\s*\|\s*Beban:\s*(\d+)\/5)?\]\s*(.*)$/s', $catatan_ku, $m_ku)) {
                                                if ($kendala_ku === '') $kendala_ku = trim($m_ku[1]);
                                                if ($stres_ku === null && !empty($m_ku[2])) $stres_ku = (int) $m_ku[2];
                                                $catatan_ku = trim($m_ku[3]);
                                            } elseif ($kendala_ku !== '' && $catatan_ku === '' && preg_match('/^\[(.*?)\]\s*(.*)$/s', $kendala_ku, $m_ku2)) {
                                                $kendala_ku = trim($m_ku2[1]);
                                                $catatan_ku = trim($m_ku2[2]);
                                            }

                                            $stres_int   = is_numeric($stres_ku) ? (int) $stres_ku : null;
                                            $stres_badge = 'bg-secondary-subtle text-secondary';
                                            $stres_label = '';
                                            if ($stres_int !== null) {
                                                if ($stres_int <= 2) {
                                                    $stres_badge = 'bg-success-subtle text-success';
                                                    $stres_label = 'Ringan';
                                                } elseif ($stres_int === 3) {
                                                    $stres_badge = 'bg-warning-subtle text-warning-emphasis';
                                                    $stres_label = 'Sedang';
                                                } else {
                                                    $stres_badge = 'bg-danger-subtle text-danger';
                                                    $stres_label = 'Berat';
                                                }
                                            }
                                        ?>
                                        <tr>
                                            <td class="ps-3 text-nowrap align-top pt-3">
                                                <span class="nim-chip"><?= htmlspecialchars($tgl_ku) ?></span>
                                            </td>
                                            <td class="pe-3 py-3">
                                                <?php if ($stres_int !== null || ($target_ip !== null && $target_ip !== '')): ?>
                                                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                                        <?php if ($stres_int !== null): ?>
                                                            <span class="badge <?= $stres_badge ?>">
                                                                <i class="bi bi-activity me-1"></i>Stres: <?= $stres_int ?>/5 (<?= $stres_label ?>)
                                                            </span>
                                                        <?php endif; ?>
                                                        <?php if ($target_ip !== null && $target_ip !== ''): ?>
                                                            <span class="badge bg-primary-subtle text-primary">
                                                                <i class="bi bi-bullseye me-1"></i>Target IP: <?= htmlspecialchars($target_ip) ?>
                                                            </span>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if ($kendala_ku !== ''): ?>
                                                    <div class="fw-semibold text-dark"><?= htmlspecialchars($kendala_ku) ?></div>
                                                <?php endif; ?>
                                                <?php if ($catatan_ku !== '' && $catatan_ku !== $kendala_ku): ?>
                                                    <div class="text-muted mt-1" style="line-height: 1.5;"><?= nl2br(htmlspecialchars($catatan_ku)) ?></div>
                                                <?php elseif ($kendala_ku === '' && $catatan_ku === ''): ?>
                                                    <span class="text-muted fst-italic">Tidak ada catatan tambahan.</span>
                                                <?php endif; ?>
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
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/app.js"></script>
</body>
</html>