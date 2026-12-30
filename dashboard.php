<?php
require_once 'config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'] ?? 'Guest';

$stmt = $pdo->prepare("
    SELECT 
        b.booking_id,
        COALESCE(a.title, b.attraction_name, 'Safari Excursion') AS attraction_site,
        COALESCE(p.package_name, b.package_name, b.package_type, 'Standard Safari') AS package_title,
        COALESCE(p.price, b.total_price, 0) AS package_price,
        b.visit_date,
        b.guests,
        b.status
    FROM bookings b
    LEFT JOIN attractions a ON b.attraction_id = a.attraction_id
    LEFT JOIN safari_packages p ON b.package_id = p.package_id
    WHERE b.user_id = ?
    ORDER BY b.visit_date DESC, b.booking_id DESC
");
$stmt->execute([$user_id]);
$bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

include 'includes/header.php';
?>

<style>
    .dashboard-section {
        padding: 3rem 0;
        color: #000000;
    }

    .dashboard-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 1rem;
        margin-bottom: 1.5rem;
    }

    .dashboard-header h1,
    .dashboard-subtitle,
    .dashboard-table td,
    .dashboard-accent,
    .dashboard-link {
        color: #000000 !important;
        font-weight: 700 !important;
    }

    .dashboard-subtitle {
        font-size: 1.15rem;
        margin-bottom: 1.25rem;
    }

    .dashboard-table-wrapper {
        width: 100%;
        overflow-x: auto;
        background: #ffffff;
        border-radius: 6px;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
    }

    .dashboard-table {
        width: 100%;
        border-collapse: collapse;
        text-align: left;
    }

    .dashboard-table thead th {
        background-color: #1d442b;
        color: #ffffff;
        font-weight: 700;
        padding: 1rem 1.25rem;
    }

    .dashboard-table tbody td {
        padding: 1rem 1.25rem;
        border-bottom: 1px solid #e5e7eb;
        color: #000000;
        font-weight: 700;
    }

    .status-badge {
        display: inline-block;
        padding: 0.35rem 0.75rem;
        border-radius: 4px;
        font-size: 0.875rem;
        font-weight: 700;
        color: #000000;
        background-color: #e6f4ea;
        border: 1px solid #000000;
    }

    .status-badge.pending {
        background-color: #fef3c7;
        color: #000000;
    }

    .status-badge.cancelled {
        background-color: #fee2e2;
        color: #000000;
    }

    .empty-bookings {
        padding: 2rem;
        background: #ffffff;
        border: 1px solid #d1d5db;
        border-radius: 6px;
        color: #000000;
        font-weight: 700;
    }
</style>

<section class="dashboard-section">
    <div class="container">
        <div class="dashboard-header">
            <h1>Welcome, <?= htmlspecialchars($full_name) ?></h1>
            <a href="booking.php" class="btn-primary">+ New Safari Booking</a>
        </div>

        <h2 class="dashboard-subtitle">Your Safari Reservations</h2>

        <?php if (empty($bookings)): ?>
            <div class="empty-bookings">
                You do not have any safari reservations yet. <a href="booking.php" class="dashboard-link">Book your first safari excursion</a>.
            </div>
        <?php else: ?>
            <div class="dashboard-table-wrapper">
                <table class="dashboard-table">
                    <thead>
                        <tr>
                            <th>Booking ID</th>
                            <th>Attraction Site</th>
                            <th>Package</th>
                            <th>Visit Date</th>
                            <th>Guests</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bookings as $row): ?>
                            <?php
                                $status_text = ucfirst(strtolower($row['status'] ?? 'Confirmed'));
                                $status_class = strtolower($status_text);
                            ?>
                            <tr>
                                <td>#QENP-<?= htmlspecialchars((string)$row['booking_id']) ?></td>
                                <td><?= htmlspecialchars($row['attraction_site']) ?></td>
                                <td>
                                    <?= htmlspecialchars($row['package_title']) ?>
                                    <?php if ((float)$row['package_price'] > 0): ?>
                                        ($<?= number_format((float)$row['package_price'], 0) ?>)
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($row['visit_date']) ?></td>
                                <td><?= htmlspecialchars((string)$row['guests']) ?></td>
                                <td>
                                    <span class="status-badge <?= htmlspecialchars($status_class) ?>">
                                        <?= htmlspecialchars($status_text) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
```[cite: 5, 9]