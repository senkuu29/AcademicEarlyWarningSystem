<?php
$host = "localhost";
$user = "root";
$pass = ""; // Sesuaikan jika MySQL/XAMPP pakai password
$db   = "aews_db";

$conn = mysqli_connect($host, $user, $pass, $db);

if (!$conn) {
    die("Koneksi ke database gagal: " . mysqli_connect_error());
}
mysqli_set_charset($conn, "utf8mb4");
?>