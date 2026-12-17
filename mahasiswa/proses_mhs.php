<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../config/koneksi.php';

if (!isset($_SESSION['login']) || ($_SESSION['role'] ?? '') !== 'mahasiswa') {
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

if (isset($_POST['simpan_evaluasi'])) {
    $cols_kues = get_cols($conn, 'kuesioner_evaluasi_diri');
    $kendala_raw = trim($_POST['kendala_utama']);
    $beban       = (int) $_POST['tingkat_beban'];
    $catatan_raw = trim($_POST['catatan_mahasiswa']);
    $kendala     = mysqli_real_escape_string($conn, $kendala_raw);
    $kendala_full = mysqli_real_escape_string($conn, $catatan_raw !== '' ? "[$kendala_raw] $catatan_raw" : $kendala_raw);
    $gabungan    = mysqli_real_escape_string($conn, "[$kendala_raw | Beban: $beban/5] $catatan_raw");
    $id_ta       = 5;

    try {
        $q_per = mysqli_query($conn, "SELECT id_periode FROM periode_perwalian ORDER BY id_periode DESC LIMIT 1");
        $id_periode = ($q_per && ($rp = mysqli_fetch_assoc($q_per))) ? (int) $rp['id_periode'] : 1;

        $has_note_col = in_array('catatan_mahasiswa', $cols_kues) || in_array('keterangan', $cols_kues) || in_array('jawaban', $cols_kues);

        $fields = [];
        $vals   = [];

        if (in_array('nim', $cols_kues))               { $fields[] = 'nim';               $vals[] = "'$nim'"; }
        if (in_array('id_periode', $cols_kues))        { $fields[] = 'id_periode';        $vals[] = $id_periode; }
        if (in_array('id_ta', $cols_kues))             { $fields[] = 'id_ta';             $vals[] = $id_ta; }
        if (in_array('tanggal_isi', $cols_kues))       { $fields[] = 'tanggal_isi';       $vals[] = "CURDATE()"; }
        if (in_array('tanggal_pengisian', $cols_kues)) { $fields[] = 'tanggal_pengisian'; $vals[] = "CURDATE()"; }
        if (in_array('tanggal', $cols_kues))           { $fields[] = 'tanggal';           $vals[] = "CURDATE()"; }
        if (in_array('tingkat_stres', $cols_kues))     { $fields[] = 'tingkat_stres';     $vals[] = $beban; }
        if (in_array('tingkat_beban', $cols_kues))     { $fields[] = 'tingkat_beban';     $vals[] = $beban; }
        if (in_array('skor_stres', $cols_kues))        { $fields[] = 'skor_stres';        $vals[] = $beban; }
        if (in_array('kendala_utama', $cols_kues))     { $fields[] = 'kendala_utama';     $vals[] = $has_note_col ? "'$kendala'" : "'$kendala_full'"; }
        if (in_array('catatan_mahasiswa', $cols_kues)) { $fields[] = 'catatan_mahasiswa'; $vals[] = "'$gabungan'"; }
        if (in_array('keterangan', $cols_kues))        { $fields[] = 'keterangan';        $vals[] = "'$gabungan'"; }
        if (in_array('jawaban', $cols_kues))           { $fields[] = 'jawaban';           $vals[] = "'$gabungan'"; }

        if (!empty($fields)) {
            $q = "INSERT INTO kuesioner_evaluasi_diri (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $vals) . ")";
            mysqli_query($conn, $q);
        }

        header("Location: dashboard.php?status=sukses&msg=" . urlencode("Evaluasi diri mandiri berhasil dikirim ke sistem!"));
    } catch (Throwable $e) {
        header("Location: dashboard.php?status=error&msg=" . urlencode("Gagal menyimpan evaluasi diri: " . $e->getMessage()));
    }
    exit;
}
?>