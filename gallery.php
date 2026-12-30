<?php
require_once 'config/db.php';

$gallery_items = [];
$loaded_paths = [];

// Helper to resolve image paths against assets/images/ and assets/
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

// 1. Load records from database (gallery table first, fallback to attractions)
$db_rows = [];
try {
    $db_rows = $pdo->query("SELECT * FROM gallery ORDER BY id DESC")->fetchAll();
} catch (PDOException $e) {
    try {
        $db_rows = $pdo->query("SELECT * FROM attractions")->fetchAll();
    } catch (PDOException $e2) {
        $db_rows = [];
    }
}

foreach ($db_rows as $row) {
    $raw_image = $row['image_url'] ?? $row['image'] ?? $row['image_path'] ?? $row['photo'] ?? '';
    $resolved = resolveAssetImage($raw_image);

    if ($resolved !== '' && (preg_match('#^https?://#i', $resolved) || file_exists($resolved))) {
        $normalized = strtolower(str_replace('\\', '/', $resolved));
        if (!in_array($normalized, $loaded_paths, true)) {
            $loaded_paths[] = $normalized;
            $gallery_items[] = [
                'title' => $row['title'] ?? $row['name'] ?? 'Queen Elizabeth National Park',
                'caption' => $row['caption'] ?? $row['description'] ?? '',
                'image' => $resolved
            ];
        }
    }
}

// 2. Automatically scan assets/images/ and assets/ for any local image files
$scan_dirs = ['assets/images', 'assets'];
$allowed_ext = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

foreach ($scan_dirs as $dir) {
    if (!is_dir($dir)) {
        continue;
    }
    $files = scandir($dir);
    foreach ($files as $file) {
        if ($file === '.' || $file === '..') {
            continue;
        }
        $full_path = $dir . '/' . $file;
        if (!is_file($full_path)) {
            continue;
        }
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed_ext, true)) {
            continue;
        }

        $normalized = strtolower(str_replace('\\', '/', $full_path));
        if (!in_array($normalized, $loaded_paths, true)) {
            $loaded_paths[] = $normalized;
            $clean_name = pathinfo($file, PATHINFO_FILENAME);
            $clean_title = ucwords(str_replace(['-', '_'], ' ', $clean_name));

            $gallery_items[] = [
                'title' => $clean_title,
                'caption' => 'Queen Elizabeth National Park',
                'image' => $full_path
            ];
        }
    }
}

include 'includes/header.php';
?>

<style>
    .gallery-section,
    .gallery-section .section-header h2,
    .gallery-section .section-header p,
    .gallery-section .card-body h3,
    .gallery-section .card-body p {
        color: #000000 !important;
        font-weight: 700 !important;
    }

    .gallery-card-img {
        width: 100%;
        height: 230px;
        object-fit: cover;
        display: block;
    }
</style>

<section class="section gallery-section">
    <div class="container">
        <div class="section-header">
            <h2>Park Gallery</h2>
            <p>Moments from Queen Elizabeth National Park across wildlife, channels, and crater lakes.</p>
        </div>

        <?php if (empty($gallery_items)): ?>
            <p>No gallery photos found. Add your images (.jpg, .png, .webp) into <code>assets/images/</code>.</p>
        <?php else: ?>
            <div class="card-grid">
                <?php foreach ($gallery_items as $item): ?>
                    <div class="card">
                        <img src="<?= htmlspecialchars($item['image']) ?>" alt="<?= htmlspecialchars($item['title']) ?>" class="gallery-card-img">
                        <div class="card-body">
                            <h3><?= htmlspecialchars($item['title']) ?></h3>
                            <?php if (!empty($item['caption'])): ?>
                                <p><?= htmlspecialchars($item['caption']) ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php include 'includes/footer.php'; ?>