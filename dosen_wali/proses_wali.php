<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../config/koneksi.php';

if (!isset($_SESSION['login']) || ($_SESSION['role'] ?? '') !== 'dosen_wali') {
    header("Location: ../index.php?pesan=akses_ditolak");
    exit;
}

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

function resolve_id_jadwal($conn, $nidn_wali, $tanggal) {
    $nidn_safe = mysqli_real_escape_string($conn, $nidn_wali);
    if ($nidn_safe !== '') {
        $q_jw = mysqli_query($conn, "SELECT id_jadwal FROM jadwal_perwalian WHERE nidn = '$nidn_safe' ORDER BY id_jadwal DESC LIMIT 1");
        if ($q_jw && ($rw = mysqli_fetch_assoc($q_jw))) {
            return (int) $rw['id_jadwal'];
        }
    }

    // Buat jadwal perwalian otomatis jika dosen wali belum punya jadwal
    $q_per = mysqli_query($conn, "SELECT id_periode FROM periode_perwalian ORDER BY id_periode DESC LIMIT 1");
    $id_periode = ($q_per && ($rp = mysqli_fetch_assoc($q_per))) ? (int) $rp['id_periode'] : 0;

    if ($id_periode === 0) {
        $q_ta = mysqli_query($conn, "SELECT id_ta FROM tahun_akademik ORDER BY status_aktif DESC, id_ta DESC LIMIT 1");
        $id_ta = ($q_ta && ($rt = mysqli_fetch_assoc($q_ta))) ? (int) $rt['id_ta'] : 0;
        if ($id_ta > 0 && mysqli_query($conn, "INSERT INTO periode_perwalian (id_ta, nama_periode, tanggal_buka, tanggal_tutup) VALUES ($id_ta, 'Perwalian Semester Aktif', '$tanggal', DATE_ADD('$tanggal', INTERVAL 30 DAY))")) {
            $id_periode = (int) mysqli_insert_id($conn);
        }
    }

    if ($id_periode > 0 && $nidn_safe !== '') {
        $q_ins = "INSERT INTO jadwal_perwalian (id_periode, nidn, tanggal, jam_mulai, jam_selesai, lokasi_atau_link, kuota)
                  VALUES ($id_periode, '$nidn_safe', '$tanggal', '09:00:00', '11:00:00', 'Ruang Dosen / Daring', 15)";
        if (mysqli_query($conn, $q_ins)) {
            return (int) mysqli_insert_id($conn);
        }
    }

    $q_any = mysqli_query($conn, "SELECT id_jadwal FROM jadwal_perwalian ORDER BY id_jadwal DESC LIMIT 1");
    if ($q_any && ($ra = mysqli_fetch_assoc($q_any))) {
        return (int) $ra['id_jadwal'];
    }
    return 1;
}

function build_sesi_payload($conn, $cols_sesi, $id_plotting, $nim, $nidn_wali, $tanggal, $metode, $topik, $hasil) {
    $fields = [];
    $vals   = [];
    $gabungan = ($topik !== '' && $hasil !== '') ? "[$topik] $hasil" : ($topik !== '' ? $topik : $hasil);
    $gabungan_esc = mysqli_real_escape_string($conn, $gabungan);
    $topik_esc    = mysqli_real_escape_string($conn, $topik);
    $hasil_esc    = mysqli_real_escape_string($conn, $hasil);
    $jenis_sesi   = ($metode === 'Tatap Muka') ? 'Tatap Muka' : 'Daring';

    $q_per = mysqli_query($conn, "SELECT id_periode FROM periode_perwalian ORDER BY id_periode DESC LIMIT 1");
    $id_periode = ($q_per && ($p = mysqli_fetch_assoc($q_per))) ? (int) $p['id_periode'] : 1;

    if (in_array('id_plotting', $cols_sesi))       { $fields[] = 'id_plotting';       $vals[] = $id_plotting; }
    if (in_array('id_jadwal', $cols_sesi))         { $fields[] = 'id_jadwal';         $vals[] = resolve_id_jadwal($conn, $nidn_wali, $tanggal); }
    if (in_array('nim', $cols_sesi))               { $fields[] = 'nim';               $vals[] = "'$nim'"; }
    if (in_array('id_periode', $cols_sesi))        { $fields[] = 'id_periode';        $vals[] = $id_periode; }
    if (in_array('tanggal_bimbingan', $cols_sesi)) { $fields[] = 'tanggal_bimbingan'; $vals[] = "'$tanggal'"; }
    if (in_array('tanggal_realisasi', $cols_sesi)) { $fields[] = 'tanggal_realisasi'; $vals[] = "'$tanggal'"; }
    if (in_array('metode_bimbingan', $cols_sesi))  { $fields[] = 'metode_bimbingan';  $vals[] = "'$metode'"; }
    if (in_array('jenis_sesi', $cols_sesi))        { $fields[] = 'jenis_sesi';        $vals[] = "'$jenis_sesi'"; }
    if (in_array('topik_bimbingan', $cols_sesi))   { $fields[] = 'topik_bimbingan';   $vals[] = "'$topik_esc'"; }
    if (in_array('hasil_bimbingan', $cols_sesi))   { $fields[] = 'hasil_bimbingan';   $vals[] = "'$hasil_esc'"; }
    if (in_array('ringkasan_hasil', $cols_sesi))   { $fields[] = 'ringkasan_hasil';   $vals[] = "'$gabungan_esc'"; }
    if (in_array('status_kehadiran', $cols_sesi))  { $fields[] = 'status_kehadiran';  $vals[] = "'Hadir'"; }
    if (in_array('status_sesi', $cols_sesi))       { $fields[] = 'status_sesi';       $vals[] = "'Selesai'"; }

    return [$fields, $vals];
}

// 1. TETAPKAN / PERBARUI STATUS RISIKO MAHASISWA (DINONAKTIFKAN: KHUSUS DOSEN MK)
if (isset($_POST['simpan_risiko'])) {
    header("Location: dashboard.php?status=error&msg=" . urlencode("Input skor risiko hanya dapat dilakukan oleh Dosen Mata Kuliah."));
    exit;
}

// 2. UPDATE STATUS LAPORAN EARLY WARNING
if (isset($_POST['update_laporan'])) {
    $id_laporan = (int) $_POST['id_laporan'];
    $status_tl  = mysqli_real_escape_string($conn, $_POST['status_tindak_lanjut']);

    try {
        $q = "UPDATE laporan_early_warning SET status_tindak_lanjut = '$status_tl' WHERE id_laporan = $id_laporan";
        mysqli_query($conn, $q);
        header("Location: dashboard.php?status=sukses&msg=" . urlencode("Status laporan Early Warning #$id_laporan diubah menjadi $status_tl."));
    } catch (Throwable $e) {
        header("Location: dashboard.php?status=error&msg=" . urlencode("Gagal memperbarui status laporan: " . $e->getMessage()));
    }
    exit;
}

// 3. CATAT SESI BIMBINGAN PERWALIAN
if (isset($_POST['simpan_bimbingan'])) {
    $cols_sesi   = get_cols($conn, 'sesi_bimbingan');
    list($id_plotting, $nim) = explode('|', $_POST['mhs_pilih']);
    $id_plotting = (int) $id_plotting;
    $nim         = mysqli_real_escape_string($conn, $nim);
    $nidn_wali   = $_SESSION['nidn'] ?? '';
    $tanggal     = mysqli_real_escape_string($conn, $_POST['tanggal_bimbingan']);
    $metode      = mysqli_real_escape_string($conn, $_POST['metode_bimbingan']);
    $topik       = trim($_POST['topik_bimbingan']);
    $hasil       = trim($_POST['hasil_bimbingan']);

    try {
        list($fields, $vals) = build_sesi_payload($conn, $cols_sesi, $id_plotting, $nim, $nidn_wali, $tanggal, $metode, $topik, $hasil);
        $q = "INSERT INTO sesi_bimbingan (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $vals) . ")";
        mysqli_query($conn, $q);
        header("Location: dashboard.php?status=sukses&msg=" . urlencode("Catatan sesi bimbingan berhasil disimpan!"));
    } catch (Throwable $e) {
        header("Location: dashboard.php?status=error&msg=" . urlencode("Gagal menyimpan sesi bimbingan: " . $e->getMessage()));
    }
    exit;
}

// 4. SIMPAN REKOMENDASI KRS
if (isset($_POST['simpan_krs'])) {
    $cols_krs    = get_cols($conn, 'rekomendasi_krs');
    $cols_sesi   = get_cols($conn, 'sesi_bimbingan');
    list($id_plotting, $nim) = explode('|', $_POST['mhs_pilih']);
    $id_plotting = (int) $id_plotting;
    $nim         = mysqli_real_escape_string($conn, $nim);
    $nidn_wali   = $_SESSION['nidn'] ?? '';
    $maks_sks    = (int) $_POST['maks_sks'];
    $catatan_krs = mysqli_real_escape_string($conn, trim($_POST['catatan_rekomendasi']));
    $id_ta       = 5;

    try {
        $fields = [];
        $vals   = [];

        // Jika rekomendasi_krs terhubung lewat id_sesi, cari sesi yang belum punya rekomendasi atau buatkan baru
        if (in_array('id_sesi', $cols_krs)) {
            $where_sb = in_array('id_plotting', $cols_sesi) ? "sb.id_plotting = $id_plotting" : "sb.nim = '$nim'";
            $q_sb = mysqli_query($conn, "SELECT sb.id_sesi FROM sesi_bimbingan sb
                                         LEFT JOIN rekomendasi_krs rk ON sb.id_sesi = rk.id_sesi
                                         WHERE $where_sb AND rk.id_rekomendasi IS NULL
                                         ORDER BY sb.id_sesi DESC LIMIT 1");
            if ($q_sb && ($row_sb = mysqli_fetch_assoc($q_sb))) {
                $id_sesi = (int) $row_sb['id_sesi'];
            } else {
                list($f_sb, $v_sb) = build_sesi_payload($conn, $cols_sesi, $id_plotting, $nim, $nidn_wali, date('Y-m-d'), 'Tatap Muka', 'Perwalian KRS', 'Penerbitan rekomendasi KRS');
                mysqli_query($conn, "INSERT INTO sesi_bimbingan (" . implode(', ', $f_sb) . ") VALUES (" . implode(', ', $v_sb) . ")");
                $id_sesi = (int) mysqli_insert_id($conn);
            }
            $fields[] = 'id_sesi';
            $vals[]   = $id_sesi;
        }

        if (in_array('id_plotting', $cols_krs))         { $fields[] = 'id_plotting';         $vals[] = $id_plotting; }
        if (in_array('nim', $cols_krs))                 { $fields[] = 'nim';                 $vals[] = "'$nim'"; }
        if (in_array('id_ta', $cols_krs))               { $fields[] = 'id_ta';               $vals[] = $id_ta; }
        if (in_array('maks_sks', $cols_krs))            { $fields[] = 'maks_sks';            $vals[] = $maks_sks; }
        if (in_array('maks_sks_diizinkan', $cols_krs))  { $fields[] = 'maks_sks_diizinkan';  $vals[] = $maks_sks; }
        if (in_array('batas_sks', $cols_krs))           { $fields[] = 'batas_sks';           $vals[] = $maks_sks; }
        if (in_array('catatan_rekomendasi', $cols_krs)) { $fields[] = 'catatan_rekomendasi'; $vals[] = "'$catatan_krs'"; }
        if (in_array('catatan_dosen', $cols_krs))       { $fields[] = 'catatan_dosen';       $vals[] = "'$catatan_krs'"; }
        if (in_array('rekomendasi', $cols_krs))         { $fields[] = 'rekomendasi';         $vals[] = "'$catatan_krs'"; }
        if (in_array('status_approval', $cols_krs))     { $fields[] = 'status_approval';     $vals[] = "'Disetujui'"; }
        if (in_array('tanggal_rekomendasi', $cols_krs)) { $fields[] = 'tanggal_rekomendasi'; $vals[] = "CURDATE()"; }

        $q = "INSERT INTO rekomendasi_krs (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $vals) . ")";
        mysqli_query($conn, $q);
        header("Location: dashboard.php?status=sukses&msg=" . urlencode("Rekomendasi KRS berhasil diterbitkan!"));
    } catch (Throwable $e) {
        header("Location: dashboard.php?status=error&msg=" . urlencode("Gagal menyimpan rekomendasi KRS: " . $e->getMessage()));
    }
    exit;
}
?>