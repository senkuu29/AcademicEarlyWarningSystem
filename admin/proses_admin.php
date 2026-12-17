<?php
require_once '../auth/cek_akses.php';
require_once '../config/koneksi.php';
wajib_role('admin_prodi');

$id_admin = $_SESSION['id_admin'];

// TAMBAH MAHASISWA BARU + PLOTTING PERWALIAN + AKUN USERS
if (isset($_POST['tambah_mahasiswa'])) {
    $nim        = mysqli_real_escape_string($conn, trim($_POST['nim']));
    $nama       = mysqli_real_escape_string($conn, trim($_POST['nama']));
    $kode_prodi = mysqli_real_escape_string($conn, $_POST['kode_prodi']);
    $angkatan   = (int) $_POST['angkatan'];
    $no_hp      = mysqli_real_escape_string($conn, trim($_POST['no_hp']));
    $email      = mysqli_real_escape_string($conn, trim($_POST['email']));
    $nidn_wali  = mysqli_real_escape_string($conn, $_POST['nidn_wali']);
    $tgl_mulai  = date('Y-m-d');

    mysqli_begin_transaction($conn);
    try {
        // Insert ke tabel mahasiswa
        $q1 = "INSERT INTO mahasiswa (nim, kode_prodi, nama, angkatan, status_aktif, no_hp, email)
               VALUES ('$nim', '$kode_prodi', '$nama', $angkatan, 'Aktif', '$no_hp', '$email')";
        if (!mysqli_query($conn, $q1)) {
            throw new Exception("Gagal menyimpan data mahasiswa (NIM/Email mungkin sudah ada).");
        }

        // Insert ke tabel plotting_perwalian
        $q2 = "INSERT INTO plotting_perwalian (nim, nidn, id_admin, tanggal_mulai, status_perwalian)
               VALUES ('$nim', '$nidn_wali', $id_admin, '$tgl_mulai', 'Aktif')";
        if (!mysqli_query($conn, $q2)) {
            throw new Exception("Gagal melakukan plotting perwalian.");
        }

        // Insert otomatis ke tabel users agar mahasiswa bisa langsung login pakai NIM
        $q3 = "INSERT INTO users (username, password, role, nim, status_akun)
               VALUES ('$nim', '123456', 'mahasiswa', '$nim', 'Aktif')";
        if (!mysqli_query($conn, $q3)) {
            throw new Exception("Gagal membuat akun login mahasiswa.");
        }

        mysqli_commit($conn);
        header("Location: dashboard.php?status=sukses&msg=" . urlencode("Mahasiswa $nama ($nim), Plotting Perwalian, dan Akun Login berhasil dibuat!"));
    } catch (Exception $e) {
        mysqli_rollback($conn);
        header("Location: dashboard.php?status=error&msg=" . urlencode($e->getMessage()));
    }
    exit;
}

// 2. UPDATE DOSEN WALI (PLOTTING PERWALIAN)
if (isset($_POST['update_plotting'])) {
    $id_plotting = (int) $_POST['id_plotting'];
    $nidn_baru   = mysqli_real_escape_string($conn, trim($_POST['nidn_baru']));

    $q = "UPDATE plotting_perwalian 
          SET nidn = '$nidn_baru', id_admin = $id_admin 
          WHERE id_plotting = $id_plotting";

    if (mysqli_query($conn, $q)) {
        // Pastikan akun dosen tersebut memiliki role dosen_wali agar bisa membuka menu perwalian
        mysqli_query($conn, "UPDATE users SET role = 'dosen_wali' WHERE nidn = '$nidn_baru' AND role = 'dosen_mk'");
        header("Location: dashboard.php?status=sukses&msg=" . urlencode("Dosen Wali berhasil diperbarui!"));
    } else {
        header("Location: dashboard.php?status=error&msg=" . urlencode("Gagal memperbarui Dosen Wali: " . mysqli_error($conn)));
    }
    exit;
}

// 3. TERBITKAN SURAT PERINGATAN (SP)
if (isset($_POST['terbitkan_sp'])) {
    $nomor_sp    = mysqli_real_escape_string($conn, trim($_POST['nomor_sp']));
    $id_riwayat  = (int) $_POST['id_riwayat'];
    $tingkat_sp  = (int) $_POST['tingkat_sp'];
    $tgl_terbit  = mysqli_real_escape_string($conn, $_POST['tanggal_terbit']);
    $batas_resp  = mysqli_real_escape_string($conn, $_POST['batas_waktu_respon']);
    $alasan_sp   = mysqli_real_escape_string($conn, trim($_POST['alasan_sp']));

    $q = "INSERT INTO surat_peringatan (nomor_sp, id_riwayat, id_admin, tingkat_sp, tanggal_terbit, alasan_sp, batas_waktu_respon)
          VALUES ('$nomor_sp', $id_riwayat, $id_admin, $tingkat_sp, '$tgl_terbit', '$alasan_sp', '$batas_resp')";
    if (mysqli_query($conn, $q)) {
        header("Location: dashboard.php?status=sukses&msg=" . urlencode("Surat Peringatan $nomor_sp berhasil diterbitkan!"));
    } else {
        header("Location: dashboard.php?status=error&msg=" . urlencode("Gagal menerbitkan SP. Pastikan Nomor SP belum digunakan."));
    }
    exit;
}

// 4. HAPUS MAHASISWA
if (isset($_GET['hapus_mhs'])) {
    $nim = mysqli_real_escape_string($conn, $_GET['hapus_mhs']);
    mysqli_query($conn, "DELETE FROM users WHERE nim = '$nim'");
    if (mysqli_query($conn, "DELETE FROM mahasiswa WHERE nim = '$nim'")) {
        header("Location: dashboard.php?status=sukses&msg=" . urlencode("Data mahasiswa NIM $nim berhasil dihapus."));
    } else {
        header("Location: dashboard.php?status=error&msg=" . urlencode("Gagal menghapus data mahasiswa."));
    }
    exit;
}
?>