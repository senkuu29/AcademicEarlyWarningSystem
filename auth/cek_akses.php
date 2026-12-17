<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function wajib_role($role_diizinkan) {
    if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
        header("Location: ../index.php?pesan=belum_login");
        exit;
    }
    if ($_SESSION['role'] !== $role_diizinkan) {
        header("Location: ../index.php?pesan=akses_ditolak");
        exit;
    }
}
?>