<?php
session_start();
require_once '../config/koneksi.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = mysqli_real_escape_string($conn, trim($_POST['username']));
    $password = trim($_POST['password']);

    $query = "SELECT u.*, 
                     a.nama_admin, a.jabatan AS jabatan_admin, a.kode_prodi AS prodi_admin,
                     d.nama_dosen,
                     m.nama AS nama_mhs,
                     k.nama_konselor
              FROM users u
              LEFT JOIN admin_prodi a ON u.id_admin = a.id_admin
              LEFT JOIN dosen d ON u.nidn = d.nidn
              LEFT JOIN mahasiswa m ON u.nim = m.nim
              LEFT JOIN konselor k ON u.id_konselor = k.id_konselor
              WHERE u.username = '$username' AND u.status_akun = 'Aktif'
              LIMIT 1";

    $result = mysqli_query($conn, $query);

    if ($result && mysqli_num_rows($result) === 1) {
        $user = mysqli_fetch_assoc($result);

        // Cocokkan password (mendukung plain dummy '123456' maupun password_hash)
        if ($password === $user['password'] || password_verify($password, $user['password'])) {
            $_SESSION['login'] = true;
            $_SESSION['id_user'] = $user['id_user'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];

            // Simpan identitas spesifik sesuai role
            if ($user['role'] === 'admin_prodi') {
                $_SESSION['nama_lengkap'] = $user['nama_admin'];
                $_SESSION['id_admin'] = $user['id_admin'];
                header("Location: ../admin/dashboard.php");
            } elseif ($user['role'] === 'dosen_wali') {
                $_SESSION['nama_lengkap'] = $user['nama_dosen'];
                $_SESSION['nidn'] = $user['nidn'];
                header("Location: ../dosen_wali/dashboard.php");
            } elseif ($user['role'] === 'dosen_mk') {
                $_SESSION['nama_lengkap'] = $user['nama_dosen'];
                $_SESSION['nidn'] = $user['nidn'];
                header("Location: ../dosen_mk/dashboard.php");
            } elseif ($user['role'] === 'mahasiswa') {
                $_SESSION['nama_lengkap'] = $user['nama_mhs'];
                $_SESSION['nim'] = $user['nim'];
                header("Location: ../mahasiswa/dashboard.php");
            } elseif ($user['role'] === 'konselor') {
                $_SESSION['nama_lengkap'] = $user['nama_konselor'];
                $_SESSION['id_konselor'] = $user['id_konselor'];
                header("Location: ../konselor/dashboard.php");
            }
            exit;
        }
    }

    header("Location: ../index.php?pesan=gagal");
    exit;
}
?>