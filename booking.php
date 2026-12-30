<?php
require_once 'config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php?redirect=booking.php");
    exit;
}

$attractions = $pdo->query("SELECT attraction_id, title FROM attractions ORDER BY attraction_id ASC")->fetchAll();
$selected_id = isset($_GET['attraction_id']) ? (int)$_GET['attraction_id'] : 0;
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $attraction_id = (int)($_POST['attraction_id'] ?? 0);
    $visit_date = trim($_POST['visit_date'] ?? '');
    $guests = (int)($_POST['guests'] ?? 0);
    $package_type = trim($_POST['package_type'] ?? '');
    $notes = trim($_POST['special_notes'] ?? '');

    if ($attraction_id > 0 && $visit_date !== '' && $guests > 0 && $package_type !== '') {
        $stmt = $pdo->prepare("
            INSERT INTO bookings (user_id, attraction_id, visit_date, guests, package_type, special_notes)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$_SESSION['user_id'], $attraction_id, $visit_date, $guests, $package_type, $notes]);
        $message = "<div class='alert alert-success'>Safari booking submitted! View details on your <a href='dashboard.php'>Dashboard</a>.</div>";
    } else {
        $message = "<div class='alert alert-error'>Please fill in all required booking fields accurately.</div>";
    }
}

include 'includes/header.php';
?>

<section class="section">
    <div class="container">
        <div class="form-card">
            <h2 style="margin-bottom: 1rem; color: var(--primary);">Book Your QENP Safari</h2>
            <?= $message ?>
            <form method="POST" action="booking.php">
                <div class="form-group">
                    <label for="attraction_id">Primary Attraction Site</label>
                    <select name="attraction_id" id="attraction_id" required>
                        <?php foreach ($attractions as $attr): ?>
                            <option value="<?= (int)$attr['attraction_id'] ?>" <?= ((int)$attr['attraction_id'] === $selected_id) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($attr['title']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="package_type">Safari Package</label>
                    <select name="package_type" id="package_type" required>
                        <option value="Half-Day Excursion ($65)">Half-Day Excursion ($65/person)</option>
                        <option value="Full-Day Ishasha Safari ($140)">Full-Day Ishasha Safari ($140/person)</option>
                        <option value="3-Day All 7 Sites Expedition ($380)">3-Day All Sites Expedition ($380/person)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="visit_date">Preferred Visit Date</label>
                    <input type="date" name="visit_date" id="visit_date" required>
                </div>
                <div class="form-group">
                    <label for="guests">Number of Visitors</label>
                    <input type="number" name="guests" id="guests" min="1" max="20" value="1" required>
                </div>
                <div class="form-group">
                    <label for="special_notes">Special Requests (Optional)</label>
                    <textarea name="special_notes" id="special_notes" rows="3" placeholder="e.g., Birding binoculars needed, vegetarian meals..."></textarea>
                </div>
                <button type="submit" class="btn-primary" style="width: 100%;">Confirm Booking</button>
            </form>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>