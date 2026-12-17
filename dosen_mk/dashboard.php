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

// Izinkan role 'dosen_mk' atau 'dosen'
$role = $_SESSION['role'] ?? '';
if (!in_array($role, ['dosen_mk', 'dosen'])) {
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

$cols_dk   = get_cols($conn, 'dosen_kelas');
$cols_kp   = get_cols($conn, 'kelas_perkuliahan');
$cols_mk   = get_cols($conn, 'mata_kuliah');
$cols_mhs  = get_cols($conn, 'mahasiswa_kelas');
$cols_lew  = get_cols($conn, 'laporan_early_warning');
$cols_kat  = get_cols($conn, 'kategori_masalah');

// Ambil daftar level risiko untuk input skor risiko
$levels = [];
try {
    $q_level = mysqli_query($conn, "SELECT * FROM level_risiko ORDER BY id_risiko ASC");
    if ($q_level) {
        while ($lv = mysqli_fetch_assoc($q_level)) {
            $levels[] = $lv;
        }
    }
} catch (Throwable $e) {}

// 1. Ambil Daftar Kelas yang Diampu Dosen Ini
$kelas_list = [];
try {
    $kol_kelas_nama = in_array('nama_kelas', $cols_kp) ? "kp.nama_kelas" : (in_array('kelas', $cols_kp) ? "kp.kelas" : "'A'");
    $kol_sks        = in_array('sks', $cols_mk) ? "mk.sks" : "3";
    $join_dk        = in_array('id_dosen_kelas', $cols_dk) ? "dk.id_dosen_kelas," : "0 AS id_dosen_kelas,";

    $q_kelas = "SELECT $join_dk kp.id_kelas, kp.kode_mk, $kol_kelas_nama AS nama_kelas, mk.nama_mk, $kol_sks AS sks
                FROM dosen_kelas dk
                JOIN kelas_perkuliahan kp ON dk.id_kelas = kp.id_kelas
                JOIN mata_kuliah mk ON kp.kode_mk = mk.kode_mk
                WHERE dk.nidn = '$nidn'
                ORDER BY mk.nama_mk ASC";
    $res_kelas = mysqli_query($conn, $q_kelas);
    if ($res_kelas) {
        while ($k = mysqli_fetch_assoc($res_kelas)) {
            $kelas_list[] = $k;
        }
    }
} catch (Throwable $e) {}

// 2. Ambil Daftar Mahasiswa di Kelas yang Diampu Dosen Ini
$mhs_kelas_list = [];
try {
    $kol_kelas_nama = in_array('nama_kelas', $cols_kp) ? "kp.nama_kelas" : "'A'";
    $q_mhs = "SELECT mk_mhs.nim, m.nama, kp.id_kelas, mk.kode_mk, mk.nama_mk, $kol_kelas_nama AS nama_kelas,
                     rsr.id_risiko, rsr.skor_risiko, rsr.catatan_penetapan, lr.nama_level
              FROM mahasiswa_kelas mk_mhs
              JOIN kelas_perkuliahan kp ON mk_mhs.id_kelas = kp.id_kelas
              JOIN dosen_kelas dk ON kp.id_kelas = dk.id_kelas
              JOIN mata_kuliah mk ON kp.kode_mk = mk.kode_mk
              JOIN mahasiswa m ON mk_mhs.nim = m.nim
              LEFT JOIN riwayat_status_risiko rsr ON m.nim = rsr.nim AND rsr.id_ta = 5
              LEFT JOIN level_risiko lr ON rsr.id_risiko = lr.id_risiko
              WHERE dk.nidn = '$nidn'
              ORDER BY mk.nama_mk ASC, m.nama ASC";
    $res_mhs = mysqli_query($conn, $q_mhs);
    if ($res_mhs) {
        while ($m = mysqli_fetch_assoc($res_mhs)) {
            $mhs_kelas_list[] = $m;
        }
    }
} catch (Throwable $e) {}

// 3. Ambil Kategori Masalah (jika tabelnya ada)
$kategori_list = [];
try {
    if (!empty($cols_kat)) {
        $q_kat = mysqli_query($conn, "SELECT * FROM kategori_masalah ORDER BY id_kategori ASC");
        if ($q_kat) {
            while ($kat = mysqli_fetch_assoc($q_kat)) {
                $kategori_list[] = $kat;
            }
        }
    }
} catch (Throwable $e) {}

// 4. Ambil Riwayat Laporan Early Warning yang Dibuat Dosen Ini
$riwayat_laporan = [];
try {
    $where_pelapor = "1=1";
    $join_dk_lew   = "";
    if (in_array('nidn_pelapor', $cols_lew)) {
        $where_pelapor = "lew.nidn_pelapor = '$nidn'";
    } elseif (in_array('nidn', $cols_lew)) {
        $where_pelapor = "lew.nidn = '$nidn'";
    } elseif (in_array('id_dosen_kelas', $cols_lew)) {
        $join_dk_lew   = "JOIN dosen_kelas dk ON lew.id_dosen_kelas = dk.id_dosen_kelas";
        $where_pelapor = "dk.nidn = '$nidn'";
    }

    $join_mk_lew = "";
    $sel_mk      = "'-' AS nama_mk";
    if (in_array('id_kelas', $cols_lew)) {
        $join_mk_lew = "LEFT JOIN kelas_perkuliahan kp ON lew.id_kelas = kp.id_kelas LEFT JOIN mata_kuliah mk ON kp.kode_mk = mk.kode_mk";
        $sel_mk      = "mk.nama_mk";
    } elseif (in_array('id_dosen_kelas', $cols_lew) && $join_dk_lew !== "") {
        $join_mk_lew = "LEFT JOIN kelas_perkuliahan kp ON dk.id_kelas = kp.id_kelas LEFT JOIN mata_kuliah mk ON kp.kode_mk = mk.kode_mk";
        $sel_mk      = "mk.nama_mk";
    }

    $q_lap = "SELECT lew.*, m.nama AS nama_mhs, $sel_mk
              FROM laporan_early_warning lew
              JOIN mahasiswa m ON lew.nim = m.nim
              $join_dk_lew
              $join_mk_lew
              WHERE $where_pelapor
              ORDER BY lew.id_laporan DESC";
    $res_lap = mysqli_query($conn, $q_lap);
    if ($res_lap) {
        while ($lp = mysqli_fetch_assoc($res_lap)) {
            $riwayat_laporan[] = $lp;
        }
    }
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Dosen Mata Kuliah - AEWS UPI</title>
    <link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="theme-dosen-mk">

<nav class="navbar navbar-expand-lg aews-navbar sticky-top">
    <div class="container-fluid px-4">
        <a href="dashboard.php" class="aews-brand">
            <div class="aews-brand-icon">
                <i class="bi bi-journal-bookmark-fill"></i>
            </div>
            <div>
                <div class="aews-brand-title">AEWS UPI</div>
                <div class="aews-brand-sub">Portal Dosen Mata Kuliah</div>
            </div>
        </a>
        <div class="ms-auto d-flex align-items-center gap-2 gap-md-3">
            <div class="aews-user-pill">
                <span class="aews-avatar"><?= strtoupper(substr($_SESSION['nama_lengkap'] ?? 'D', 0, 1)) ?></span>
                <span class="d-none d-sm-inline">Selamat datang, <strong><?= htmlspecialchars($_SESSION['nama_lengkap'] ?? 'Dosen Pengampu') ?></strong></span>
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
                <i class="bi bi-easel2-fill"></i> Dosen Pengampu Mata Kuliah
            </span>
            <h4 class="fw-bold mb-1">Pemantauan Kelas &amp; Early Warning</h4>
            <p class="text-muted small mb-0">Laporkan kendala kehadiran atau nilai mahasiswa di kelas Anda langsung ke Dosen Wali terkait.</p>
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

    <!-- Kartu Ringkasan -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card aews-stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="aews-stat-label">Kelas Diampu Semester Ini</div>
                        <div class="aews-stat-value text-dark"><?= count($kelas_list) ?> <span class="fs-6 fw-medium text-muted">Kelas</span></div>
                    </div>
                    <div class="aews-stat-icon icon-soft-purple">
                        <i class="bi bi-collection-fill"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card aews-stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="aews-stat-label">Total Mahasiswa di Kelas</div>
                        <div class="aews-stat-value text-dark"><?= count($mhs_kelas_list) ?> <span class="fs-6 fw-medium text-muted">Mahasiswa</span></div>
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
                        <div class="aews-stat-label">Laporan Early Warning Terkirim</div>
                        <div class="aews-stat-value text-danger"><?= count($riwayat_laporan) ?> <span class="fs-6 fw-medium text-muted">Laporan</span></div>
                    </div>
                    <div class="aews-stat-icon icon-soft-danger">
                        <i class="bi bi-megaphone-fill"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Navigasi Tab -->
    <ul class="nav nav-tabs aews-nav-tabs mb-3" role="tablist">
        <li class="nav-item">
            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-lapor" type="button">
                <i class="bi bi-send-exclamation-fill"></i>
                <span>1. Buat Laporan Early Warning</span>
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-mahasiswa" type="button">
                <i class="bi bi-list-check"></i>
                <span>2. Daftar Mahasiswa &amp; Kelas Ampuan</span>
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-riwayat" type="button">
                <i class="bi bi-clock-history"></i>
                <span>3. Riwayat Laporan Terkirim</span>
                <span class="badge rounded-pill bg-danger ms-1"><?= count($riwayat_laporan) ?></span>
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <!-- TAB 1: FORM LAPORAN EARLY WARNING -->
        <div class="tab-pane fade show active" id="tab-lapor">
            <div class="row g-4">
                <div class="col-lg-6">
                    <div class="card aews-card">
                        <div class="card-header">
                            <h6 class="fw-bold mb-0"><i class="bi bi-exclamation-diamond-fill text-danger me-2"></i>Kirim Peringatan Dini ke Dosen Wali</h6>
                        </div>
                        <div class="card-body p-4">
                            <p class="text-muted small mb-3">Gunakan form ini jika terdapat mahasiswa dengan kehadiran rendah, nilai anjlok, atau kendala perkuliahan.</p>
                            
                            <form action="proses_mk.php" method="POST">
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold text-secondary">Pilih Mahasiswa &amp; Mata Kuliah</label>
                                    <select name="mhs_kelas" class="form-select form-select-sm" required>
                                        <option value="">-- Pilih Mahasiswa di Kelas Anda --</option>
                                        <?php foreach ($mhs_kelas_list as $mk_mhs): ?>
                                            <option value="<?= $mk_mhs['nim'] ?>|<?= $mk_mhs['id_kelas'] ?>">
                                                [<?= htmlspecialchars($mk_mhs['nama_mk']) ?> - Kls <?= htmlspecialchars($mk_mhs['nama_kelas']) ?>] <?= $mk_mhs['nim'] ?> - <?= htmlspecialchars($mk_mhs['nama']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <?php if (!empty($kategori_list)): ?>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold text-secondary">Kategori Masalah</label>
                                    <select name="id_kategori" class="form-select form-select-sm" required>
                                        <?php foreach ($kategori_list as $kat): ?>
                                            <?php $nama_kat = $kat['nama_kategori'] ?? ($kat['kategori'] ?? 'Kategori #' . $kat['id_kategori']); ?>
                                            <option value="<?= $kat['id_kategori'] ?>"><?= htmlspecialchars($nama_kat) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <?php endif; ?>

                                <div class="row g-2 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label small fw-semibold text-secondary">Tingkat Urgensi / Prioritas</label>
                                        <select name="tingkat_urgensi" class="form-select form-select-sm">
                                            <option value="Sedang">Sedang (Perlu Pantauan)</option>
                                            <option value="Tinggi">Tinggi (Segera Ditindaklanjuti)</option>
                                            <option value="Kritis">Kritis (Terancam Tidak Lulus)</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-semibold text-secondary">Tanggal Laporan</label>
                                        <input type="date" name="tanggal_laporan" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label small fw-semibold text-secondary">Deskripsi Permasalahan Detail</label>
                                    <textarea name="deskripsi_laporan" rows="4" class="form-control form-control-sm" placeholder="Contoh: Mahasiswa sudah 4x berturut-turut tidak hadir tanpa keterangan dan tidak mengumpulkan tugas proyek UTS." required></textarea>
                                </div>

                                <button type="submit" name="kirim_laporan" class="btn btn-danger btn-sm w-100 py-2">
                                    <i class="bi bi-send-fill me-1"></i> Kirim Laporan Early Warning
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card aews-card">
                        <div class="card-header">
                            <h6 class="fw-bold mb-0"><i class="bi bi-diagram-2-fill text-primary me-2"></i>Alur Penanganan Early Warning</h6>
                        </div>
                        <div class="card-body p-4">
                            <ul class="aews-step-list small text-muted">
                                <li>
                                    <span class="aews-step-num">1</span>
                                    <div><strong class="text-dark">Identifikasi di Kelas</strong><br>Dosen Mata Kuliah mengidentifikasi mahasiswa bermasalah (kehadiran &lt; 75%, nilai kuis/UTS rendah, atau tidak aktif).</div>
                                </li>
                                <li>
                                    <span class="aews-step-num">2</span>
                                    <div><strong class="text-dark">Diteruskan ke Dosen Wali</strong><br>Laporan otomatis muncul pada dashboard Dosen Wali masing-masing mahasiswa.</div>
                                </li>
                                <li>
                                    <span class="aews-step-num">3</span>
                                    <div><strong class="text-dark">Tindak Lanjut &amp; Bimbingan</strong><br>Dosen Wali memanggil mahasiswa untuk sesi bimbingan dan memperbarui status tindak lanjut (<em>Baru &rarr; Diproses &rarr; Selesai</em>).</div>
                                </li>
                                <li>
                                    <span class="aews-step-num">4</span>
                                    <div><strong class="text-dark">Pemantauan Progres</strong><br>Anda dapat memantau progres penanganan laporan Anda pada tab <strong>Riwayat Laporan Terkirim</strong>.</div>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 2: DAFTAR MAHASISWA & KELAS AMPUAN -->
        <div class="tab-pane fade" id="tab-mahasiswa">
            <div class="card aews-card">
                <div class="card-header d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
                    <div>
                        <h6 class="fw-bold mb-0">Mahasiswa Peserta Mata Kuliah Anda</h6>
                        <span class="text-muted" style="font-size: 0.78rem;">Input atau perbarui skor risiko akademik mahasiswa di kelas Anda.</span>
                    </div>
                    <div class="aews-search-wrap">
                        <i class="bi bi-search"></i>
                        <input type="text" class="form-control form-control-sm" placeholder="Cari mata kuliah, NIM, nama..." data-table-search="#tableMkMhs">
                    </div>
                </div>
                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover aews-table align-middle small" id="tableMkMhs">
                        <thead>
                            <tr>
                                <th class="ps-3">No</th>
                                <th>Mata Kuliah</th>
                                <th>Kelas</th>
                                <th>NIM</th>
                                <th>Nama Mahasiswa</th>
                                <th>Status Risiko Terkini</th>
                                <th class="pe-3 text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $modals_risiko = '';
                            if (empty($mhs_kelas_list)): ?>
                                <tr data-empty-row><td colspan="7" class="aews-empty"><i class="bi bi-inbox"></i>Belum ada data mahasiswa pada kelas yang Anda ampu.</td></tr>
                            <?php else: $no = 1; foreach ($mhs_kelas_list as $m): ?>
                                <?php
                                    $badge = 'secondary';
                                    if (($m['nama_level'] ?? '') === 'Aman') $badge = 'success';
                                    elseif (($m['nama_level'] ?? '') === 'Pantauan') $badge = 'info text-dark';
                                    elseif (($m['nama_level'] ?? '') === 'Waspada') $badge = 'warning text-dark';
                                    elseif (in_array(($m['nama_level'] ?? ''), ['Kritis', 'Sangat Kritis'])) $badge = 'danger';
                                    $modal_id = 'modalRisiko_' . preg_replace('/[^A-Za-z0-9_-]/', '', $m['nim']) . '_' . (int) $m['id_kelas'];
                                ?>
                                <tr>
                                    <td class="ps-3 text-muted"><?= $no++ ?></td>
                                    <td><span class="fw-bold text-primary"><?= htmlspecialchars($m['kode_mk']) ?></span> — <?= htmlspecialchars($m['nama_mk']) ?></td>
                                    <td><span class="badge bg-secondary-subtle text-secondary">Kelas <?= htmlspecialchars($m['nama_kelas']) ?></span></td>
                                    <td><span class="nim-chip"><?= htmlspecialchars($m['nim']) ?></span></td>
                                    <td class="fw-semibold text-dark"><?= htmlspecialchars($m['nama']) ?></td>
                                    <td>
                                        <?php if (!empty($m['nama_level'])): ?>
                                            <span class="badge bg-<?= $badge ?>"><?= $m['nama_level'] ?> (Skor: <?= $m['skor_risiko'] ?>)</span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-dark border">Normal / Belum Dievaluasi</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="pe-3 text-end text-nowrap">
                                        <button type="button" class="btn btn-primary btn-sm px-2 py-1"
                                                data-bs-toggle="modal"
                                                data-bs-target="#<?= $modal_id ?>">
                                            <i class="bi bi-sliders2 me-1"></i>Input Skor
                                        </button>
                                    </td>
                                </tr>
                                <?php
                                    $opt_lvl = '';
                                    foreach ($levels as $lv) {
                                        $sel = ($lv['id_risiko'] == ($m['id_risiko'] ?? 0)) ? 'selected' : '';
                                        $opt_lvl .= '<option value="' . $lv['id_risiko'] . '" ' . $sel . '>' . htmlspecialchars($lv['nama_level']) . '</option>';
                                    }
                                    $modals_risiko .= '
                                    <div class="modal fade" id="' . $modal_id . '" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <form action="proses_mk.php" method="POST" class="modal-content">
                                                <div class="modal-header">
                                                    <h6 class="modal-title fw-bold"><i class="bi bi-activity text-primary me-2"></i>Input Skor Risiko — ' . htmlspecialchars($m['nama']) . '</h6>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body p-4">
                                                    <input type="hidden" name="nim" value="' . htmlspecialchars($m['nim']) . '">
                                                    <div class="mb-3">
                                                        <label class="form-label small fw-semibold text-secondary">Level Risiko</label>
                                                        <select name="id_risiko" class="form-select form-select-sm" required>' . $opt_lvl . '</select>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label small fw-semibold text-secondary">Skor Risiko (0 - 100)</label>
                                                        <input type="number" name="skor_risiko" min="0" max="100" class="form-control form-control-sm" value="' . ($m['skor_risiko'] ?? 20) . '" required>
                                                    </div>
                                                    <div class="mb-1">
                                                        <label class="form-label small fw-semibold text-secondary">Catatan Penetapan</label>
                                                        <textarea name="catatan_penetapan" rows="3" class="form-control form-control-sm" placeholder="Contoh: Nilai UTS rendah dan absensi < 75% pada mata kuliah ini..." required>' . htmlspecialchars($m['catatan_penetapan'] ?? '') . '</textarea>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-light border btn-sm" data-bs-dismiss="modal">Batal</button>
                                                    <button type="submit" name="simpan_risiko" class="btn btn-primary btn-sm px-3">Simpan Skor Risiko</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>';
                                endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?= $modals_risiko ?>
        </div>

        <!-- TAB 3: RIWAYAT LAPORAN TERKIRIM -->
        <div class="tab-pane fade" id="tab-riwayat">
            <div class="card aews-card">
                <div class="card-header d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
                    <h6 class="fw-bold mb-0">Riwayat Laporan Early Warning yang Anda Kirim</h6>
                    <div class="aews-search-wrap">
                        <i class="bi bi-search"></i>
                        <input type="text" class="form-control form-control-sm" placeholder="Cari mahasiswa atau masalah..." data-table-search="#tableMkRiwayat">
                    </div>
                </div>
                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover aews-table align-middle small" id="tableMkRiwayat">
                        <thead>
                            <tr>
                                <th class="ps-3">Tanggal</th>
                                <th>Mahasiswa</th>
                                <th>Mata Kuliah</th>
                                <th>Deskripsi Masalah</th>
                                <th class="pe-3">Status Tindak Lanjut Dosen Wali</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($riwayat_laporan)): ?>
                                <tr data-empty-row><td colspan="5" class="aews-empty"><i class="bi bi-clipboard-check"></i>Anda belum pernah mengirim laporan Early Warning.</td></tr>
                            <?php else: foreach ($riwayat_laporan as $lp): ?>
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
                                    <td><?= htmlspecialchars($lp['nama_mk'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($desk) ?></td>
                                    <td class="pe-3"><span class="badge bg-<?= $st_badge ?>"><?= htmlspecialchars($st_val) ?></span></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/app.js"></script>
</body>
</html>