<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../config/koneksi.php';

$role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['login']) || !in_array($role, ['dosen_mk', 'dosen'])) {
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

if (isset($_POST['kirim_laporan'])) {
    $cols_lew    = get_cols($conn, 'laporan_early_warning');
    list($nim, $id_kelas) = explode('|', $_POST['mhs_kelas']);
    $nim         = mysqli_real_escape_string($conn, $nim);
    $id_kelas    = (int) $id_kelas;
    $id_kategori = (int) ($_POST['id_kategori'] ?? 1);
    $urgensi     = mysqli_real_escape_string($conn, $_POST['tingkat_urgensi'] ?? 'Sedang');
    $tanggal     = mysqli_real_escape_string($conn, $_POST['tanggal_laporan']);
    $deskripsi   = mysqli_real_escape_string($conn, trim($_POST['deskripsi_laporan']));

    try {
        // Cari id_dosen_kelas jika tabel laporan_early_warning menggunakan FK ke dosen_kelas
        $id_dosen_kelas = 0;
        if (in_array('id_dosen_kelas', $cols_lew)) {
            $q_dk = mysqli_query($conn, "SELECT id_dosen_kelas FROM dosen_kelas WHERE nidn = '$nidn' AND id_kelas = $id_kelas LIMIT 1");
            if ($r_dk = mysqli_fetch_assoc($q_dk)) {
                $id_dosen_kelas = (int) $r_dk['id_dosen_kelas'];
            }
        }

        $fields = [];
        $vals   = [];

        if (in_array('nim', $cols_lew))                  { $fields[] = 'nim';                  $vals[] = "'$nim'"; }
        if (in_array('id_kelas', $cols_lew))             { $fields[] = 'id_kelas';             $vals[] = $id_kelas; }
        if (in_array('id_dosen_kelas', $cols_lew))       { $fields[] = 'id_dosen_kelas';       $vals[] = $id_dosen_kelas; }
        if (in_array('nidn_pelapor', $cols_lew))         { $fields[] = 'nidn_pelapor';         $vals[] = "'$nidn'"; }
        if (in_array('nidn', $cols_lew))                 { $fields[] = 'nidn';                 $vals[] = "'$nidn'"; }
        if (in_array('id_kategori', $cols_lew))          { $fields[] = 'id_kategori';          $vals[] = $id_kategori; }
        if (in_array('tingkat_urgensi', $cols_lew))      { $fields[] = 'tingkat_urgensi';      $vals[] = "'$urgensi'"; }
        if (in_array('prioritas', $cols_lew))            { $fields[] = 'prioritas';            $vals[] = "'$urgensi'"; }
        if (in_array('tanggal_laporan', $cols_lew))      { $fields[] = 'tanggal_laporan';      $vals[] = "'$tanggal'"; }
        if (in_array('tanggal_lapor', $cols_lew))        { $fields[] = 'tanggal_lapor';        $vals[] = "'$tanggal'"; }
        if (in_array('deskripsi_laporan', $cols_lew))    { $fields[] = 'deskripsi_laporan';    $vals[] = "'$deskripsi'"; }
        if (in_array('deskripsi_kendala', $cols_lew))    { $fields[] = 'deskripsi_kendala';    $vals[] = "'$deskripsi'"; }
        if (in_array('catatan_laporan', $cols_lew))      { $fields[] = 'catatan_laporan';      $vals[] = "'$deskripsi'"; }
        if (in_array('keterangan', $cols_lew))           { $fields[] = 'keterangan';           $vals[] = "'$deskripsi'"; }
        if (in_array('status_tindak_lanjut', $cols_lew)) { $fields[] = 'status_tindak_lanjut'; $vals[] = "'Baru'"; }

        $q = "INSERT INTO laporan_early_warning (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $vals) . ")";
        mysqli_query($conn, $q);

        header("Location: dashboard.php?status=sukses&msg=" . urlencode("Laporan Early Warning untuk mahasiswa NIM $nim berhasil dikirim ke Dosen Wali!"));
    } catch (Throwable $e) {
        header("Location: dashboard.php?status=error&msg=" . urlencode("Gagal mengirim laporan: " . $e->getMessage()));
    }
    exit;
}

// INPUT / PERBARUI SKOR RISIKO MAHASISWA (KHUSUS DOSEN MATA KULIAH)
if (isset($_POST['simpan_risiko'])) {
    $nim         = mysqli_real_escape_string($conn, trim($_POST['nim']));
    $id_risiko   = (int) $_POST['id_risiko'];
    $skor_risiko = max(0, min(100, (int) $_POST['skor_risiko']));
    $catatan     = mysqli_real_escape_string($conn, trim($_POST['catatan_penetapan'] ?? ''));
    $id_ta       = 5;

    try {
        // Pastikan mahasiswa memang peserta kelas yang diampu dosen MK ini
        $cek_kelas = mysqli_query($conn, "SELECT 1 FROM mahasiswa_kelas mk_mhs
                                          JOIN dosen_kelas dk ON mk_mhs.id_kelas = dk.id_kelas
                                          WHERE mk_mhs.nim = '$nim' AND dk.nidn = '$nidn' LIMIT 1");
        if (!$cek_kelas || mysqli_num_rows($cek_kelas) === 0) {
            throw new Exception("Mahasiswa NIM $nim tidak terdaftar di kelas yang Anda ampu.");
        }

        $cek = mysqli_query($conn, "SELECT id_riwayat FROM riwayat_status_risiko WHERE nim = '$nim' AND id_ta = $id_ta");
        if ($cek && mysqli_num_rows($cek) > 0) {
            $row = mysqli_fetch_assoc($cek);
            $id_riwayat = (int) $row['id_riwayat'];
            $q = "UPDATE riwayat_status_risiko
                  SET id_risiko = $id_risiko, skor_risiko = $skor_risiko, tanggal_penetapan = CURDATE(), catatan_penetapan = '$catatan'
                  WHERE id_riwayat = $id_riwayat";
        } else {
            $q = "INSERT INTO riwayat_status_risiko (nim, id_risiko, id_ta, tanggal_penetapan, skor_risiko, catatan_penetapan)
                  VALUES ('$nim', $id_risiko, $id_ta, CURDATE(), $skor_risiko, '$catatan')";
        }
        mysqli_query($conn, $q);
        header("Location: dashboard.php?status=sukses&msg=" . urlencode("Skor risiko mahasiswa NIM $nim berhasil disimpan!"));
    } catch (Throwable $e) {
        header("Location: dashboard.php?status=error&msg=" . urlencode("Gagal menyimpan skor risiko: " . $e->getMessage()));
    }
    exit;
}
?>