<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$current_page = basename($_SERVER['PHP_SELF']);
$user_role = $_SESSION['role'] ?? 'tourist';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Queen Elizabeth National Park | Tourism &amp; Safaris</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="navbar">
    <div class="container nav-container">
        <a href="index.php" class="logo">QENP <span>Safaris</span></a>
        <nav class="nav-links" id="navLinks">
            <a href="index.php" class="<?= $current_page === 'index.php' ? 'active' : '' ?>">Home</a>
            <a href="attractions.php" class="<?= $current_page === 'attractions.php' ? 'active' : '' ?>">Attractions</a>
            <a href="safari_packages.php" class="<?= $current_page === 'safari_packages.php' ? 'active' : '' ?>">Packages</a>
            <a href="gallery.php" class="<?= $current_page === 'gallery.php' ? 'active' : '' ?>">Gallery</a>
            <a href="booking.php" class="<?= $current_page === 'booking.php' ? 'active' : '' ?>">Book Safari</a>
            <a href="contact.php" class="<?= $current_page === 'contact.php' ? 'active' : '' ?>">Contact</a>
            <?php if (isset($_SESSION['user_id'])): ?>
                <?php if ($user_role === 'admin'): ?>
                    <a href="admin_dashboard.php" class="btn-nav">Admin Panel</a>
                <?php else: ?>
                    <a href="dashboard.php" class="btn-nav">My Dashboard</a>
                <?php endif; ?>
                <a href="logout.php" class="btn-nav-outline">Logout</a>
            <?php else: ?>
                <a href="login.php" class="btn-nav">Login</a>
                <a href="signup.php" class="btn-nav-outline">Sign Up</a>
            <?php endif; ?>
        </nav>
        <button class="menu-toggle" id="menuToggle" aria-label="Toggle Menu">&#9776;</button>
    </div>
</header>
<main>