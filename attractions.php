<?php
require_once 'config/db.php';

function resolveAttractionMedia(string $path): string {
    $path = trim(str_replace('\\', '/', $path));
    if ($path === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $clean = ltrim($path, '/');
    if (file_exists($clean)) {
        return $clean;
    }
    if (file_exists('assets/images/' . $clean)) {
        return 'assets/images/' . $clean;
    }
    if (file_exists('assets/' . $clean)) {
        return 'assets/' . $clean;
    }
    return $clean;
}

function isVideoMedia(string $path): bool {
    $cleanPath = parse_url($path, PHP_URL_PATH) ?? $path;
    $ext = strtolower(pathinfo($cleanPath, PATHINFO_EXTENSION));
    return in_array($ext, ['mp4', 'webm', 'ogg', 'ogv', 'mov'], true);
}

function getVideoMimeType(string $path): string {
    $cleanPath = parse_url($path, PHP_URL_PATH) ?? $path;
    $ext = strtolower(pathinfo($cleanPath, PATHINFO_EXTENSION));
    return match ($ext) {
        'webm' => 'video/webm',
        'ogg', 'ogv' => 'video/ogg',
        'mov' => 'video/quicktime',
        default => 'video/mp4',
    };
}

$attractions = [];
try {
    $attractions = $pdo->query("SELECT * FROM attractions")->fetchAll();
} catch (PDOException $e) {
    $attractions = [];
}

include 'includes/header.php';
?>

<style>
    .attractions-section,
    .attractions-section .section-header h2,
    .attractions-section .section-header p,
    .attractions-section .card-body h3,
    .attractions-section .card-body p,
    .attractions-section .attraction-meta,
    .attractions-section .media-badge {
        color: #000000 !important;
        font-weight: 700 !important;
    }

    .attraction-media-frame {
        position: relative;
        width: 100%;
        height: 230px;
        background-color: #14301e;
        overflow: hidden;
    }

    .attraction-media-frame img,
    .attraction-media-frame video {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }

    .media-badge {
        position: absolute;
        top: 10px;
        right: 10px;
        background-color: #d9a066;
        border: 1px solid #000000;
        padding: 0.2rem 0.6rem;
        border-radius: 4px;
        font-size: 0.78rem;
    }
</style>

<section class="section attractions-section">
    <div class="container">
        <div class="section-header">
            <h2>Queen Elizabeth National Park Attractions &amp; Species</h2>
            <p>Explore park sectors, wildlife species, habitats, photos, animations, and field videos.</p>
        </div>

        <?php if (empty($attractions)): ?>
            <p>No attraction sites or species available at the moment.</p>
        <?php else: ?>
            <div class="card-grid">
                <?php foreach ($attractions as $item): ?>
                    <?php
                        $title = $item['title'] ?? $item['name'] ?? $item['attraction_name'] ?? 'Attraction / Species';
                        $rawMedia = $item['image_url'] ?? $item['image'] ?? $item['image_path'] ?? $item['photo'] ?? $item['media_url'] ?? '';
                        $mediaSrc = resolveAttractionMedia($rawMedia);
                        $location = $item['location'] ?? $item['sector'] ?? '';
                        $isVideo = ($mediaSrc !== '' && isVideoMedia($mediaSrc));
                        $ext = strtolower(pathinfo(parse_url($mediaSrc, PHP_URL_PATH) ?? $mediaSrc, PATHINFO_EXTENSION));
                        $mediaLabel = $isVideo ? 'VIDEO' : ($ext === 'gif' ? 'ANIMATION' : 'PHOTO');
                    ?>
                    <div class="card">
                        <?php if ($mediaSrc !== ''): ?>
                            <div class="attraction-media-frame">
                                <span class="media-badge"><?= htmlspecialchars($mediaLabel) ?></span>
                                <?php if ($isVideo): ?>
                                    <video controls preload="metadata" playsinline>
                                        <source src="<?= htmlspecialchars($mediaSrc) ?>" type="<?= htmlspecialchars(getVideoMimeType($mediaSrc)) ?>">
                                        Your browser does not support video playback.
                                    </video>
                                <?php else: ?>
                                    <img src="<?= htmlspecialchars($mediaSrc) ?>" alt="<?= htmlspecialchars($title) ?>" onerror="this.closest('.attraction-media-frame').style.display='none';">
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <div class="card-body">
                            <h3><?= htmlspecialchars($title) ?></h3>
                            <?php if (!empty($location)): ?>
                                <p class="attraction-meta">Sector / Location: <?= htmlspecialchars($location) ?></p>
                            <?php endif; ?>
                            <p><?= htmlspecialchars($item['description'] ?? '') ?></p>
                            <a href="booking.php" class="btn-primary" style="margin-top: 0.75rem;">Book Visit</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php include 'includes/footer.php'; ?>