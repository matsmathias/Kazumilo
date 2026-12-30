<?php
require_once 'config/db.php';
include 'includes/header.php';

// Helper to resolve image paths from assets/images/ or assets/
function resolveAssetImage(string $path): string {
    $path = trim($path);
    if ($path === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $path) || file_exists($path)) {
        return $path;
    }
    if (file_exists('assets/images/' . ltrim($path, '/'))) {
        return 'assets/images/' . ltrim($path, '/');
    }
    if (file_exists('assets/' . ltrim($path, '/'))) {
        return 'assets/' . ltrim($path, '/');
    }
    return $path;
}

// Automatically find the climbing lions image for the hero background
$hero_bg = 'assets/images/tree-climbing-lions.jpg';
$search_dirs = ['assets/images', 'assets'];
$allowed_ext = ['jpg', 'jpeg', 'png', 'webp'];

foreach ($search_dirs as $dir) {
    if (!is_dir($dir)) {
        continue;
    }
    foreach (scandir($dir) as $file) {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (in_array($ext, $allowed_ext, true) && stripos($file, 'lion') !== false) {
            $hero_bg = $dir . '/' . $file;
            break 2;
        }
    }
}

$attractions = [];
try {
    $attractions = $pdo->query("SELECT * FROM attractions LIMIT 3")->fetchAll();
} catch (PDOException $e) {
    $attractions = [];
}

$packages = [];
try {
    $packages = $pdo->query("SELECT * FROM safari_packages LIMIT 3")->fetchAll();
} catch (PDOException $e) {
    try {
        $packages = $pdo->query("SELECT * FROM packages LIMIT 3")->fetchAll();
    } catch (PDOException $e2) {
        $packages = [];
    }
}
?>

<style>
    .hero-lions {
        background: linear-gradient(rgba(15, 35, 22, 0.65), rgba(15, 35, 22, 0.72)),
                    url('<?= htmlspecialchars($hero_bg, ENT_QUOTES) ?>') center/cover no-repeat !important;
        min-height: 460px;
        display: flex;
        align-items: center;
        color: #ffffff;
        padding: 5rem 0;
        text-align: center;
    }

    .hero-lions .hero-content h1,
    .hero-lions .hero-content p {
        color: #ffffff !important;
        text-shadow: 0 2px 8px rgba(0, 0, 0, 0.65);
    }

    .home-section,
    .home-section .section-header h2,
    .home-section .section-header p,
    .home-section .card-body h3,
    .home-section .card-body p,
    .home-section .price,
    .home-section .price strong,
    .home-section .btn-link,
    .home-section .btn-link:visited,
    .home-section a:not(.btn-primary):not(.btn-secondary),
    .home-section a:not(.btn-primary):not(.btn-secondary):visited {
        color: #000000 !important;
        font-weight: 700 !important;
    }

    .home-section .btn-link:hover,
    .home-section a:not(.btn-primary):not(.btn-secondary):hover {
        color: #000000 !important;
        text-decoration: underline;
    }
</style>

<section class="hero hero-lions">
    <div class="container hero-content">
        <h1>Explore Queen Elizabeth National Park</h1>
        <p>Discover tree-climbing lions in Ishasha, boat cruises on Kazinga Channel, crater lakes, and rich savannah wildlife in Western Uganda.</p>
        <div class="hero-actions">
            <a href="safari_packages.php" class="btn-primary">Explore Safari Packages</a>
            <a href="booking.php" class="btn-secondary">Book Your Safari</a>
        </div>
    </div>
</section>

<section class="section home-section">
    <div class="container">
        <div class="section-header">
            <h2>Featured Attraction Sites</h2>
            <p>Iconic ecosystems and wildlife habitats across the park.</p>
        </div>
        <div class="card-grid">
            <?php foreach ($attractions as $item): ?>
                <?php
                    $title = $item['title'] ?? $item['name'] ?? $item['attraction_name'] ?? 'Attraction Site';
                    $rawImage = $item['image_url'] ?? $item['image'] ?? $item['image_path'] ?? $item['photo'] ?? '';
                    $imgSrc = resolveAssetImage($rawImage);
                ?>
                <div class="card">
                    <?php if ($imgSrc !== ''): ?>
                        <img src="<?= htmlspecialchars($imgSrc) ?>" alt="<?= htmlspecialchars($title) ?>" class="card-img" onerror="this.style.display='none';">
                    <?php endif; ?>
                    <div class="card-body">
                        <h3><?= htmlspecialchars($title) ?></h3>
                        <p><?= htmlspecialchars($item['description'] ?? '') ?></p>
                        <a href="attractions.php" class="btn-link">View All Attractions &rarr;</a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="section section-alt home-section">
    <div class="container">
        <div class="section-header">
            <h2>Popular Safari Packages</h2>
            <p>Curated guided experiences for solo travelers, families, and groups.</p>
        </div>
        <div class="card-grid">
            <?php foreach ($packages as $pkg): ?>
                <div class="card">
                    <div class="card-body">
                        <h3><?= htmlspecialchars($pkg['package_name'] ?? $pkg['title'] ?? $pkg['name'] ?? 'Safari Package') ?></h3>
                        <p><?= htmlspecialchars($pkg['description'] ?? '') ?></p>
                        <?php if (isset($pkg['price'])): ?>
                            <p class="price"><strong>$<?= number_format((float)$pkg['price'], 2) ?></strong> per person</p>
                        <?php endif; ?>
                        <a href="booking.php" class="btn-primary">Book Now</a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>