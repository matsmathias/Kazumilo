<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$host = 'sql301.infinityfree.com';
$dbname = 'if0_43805419_db';
$username = 'if0_43805419';
$password = ''; // Default empty password for XAMPP/WAMP

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}
?>
