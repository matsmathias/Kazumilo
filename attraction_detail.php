<?php
include 'includes/header.php';
$id = isset($_GET['id']) ? (int)$_GET['id'] : 1;
$stmt = $pdo->prepare("SELECT * FROM attractions WHERE attraction_id = ?");
$stmt->execute([$id]);
$site = $stmt->fetch();

if (!$site) {
    echo "<div class='container section'><p>Attraction not found.</p></div>";
    include 'includes/footer.php';
    exit;
}
?>

<section class="section">
    <div class="container">
        <div class="card" style="max-width: 900px; margin: 0 auto;">
            <img src="<?= htmlspecialchars($site['image_path']) ?>" alt="<?= htmlspecialchars($site['title']) ?>" style="height: 400px;">
            <div class="card-body">
                <div>
                    <span class="badge"><?= htmlspecialchars($site['category']) ?></span>
                    <span class="badge">Sector: <?= htmlspecialchars($site['sector']) ?></span>
                    <h2 style="margin: 0.5rem 0 1rem; color: var(--primary);"><?= htmlspecialchars($site['title']) ?></h2>
                    <p style="margin-bottom: 1rem; font-size: 1.05rem;"><?= nl2br(htmlspecialchars($site['full_desc'])) ?></p>
                    <p><strong>Recommended Visiting Period:</strong> <?= htmlspecialchars($site['best_time']) ?></p>
                </div>
                <div style="margin-top: 1.5rem;">
                    <a href="booking.php?attraction_id=<?= $site['attraction_id'] ?>" class="btn-primary">Book Excursion to This Site</a>
                    <a href="attractions.php" class="btn-outline" style="color: var(--primary); margin-left: 10px;">Back to All Sites</a>
                </div>
            </div>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>