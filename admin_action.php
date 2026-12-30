<?php
require_once 'config/db.php';
require_once 'includes/admin_auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: admin_dashboard.php");
    exit;
}

$action = $_POST['action'] ?? '';

try {
    // 1. Update or delete a safari booking
    if ($action === 'update_booking') {
        $booking_id = (int)($_POST['booking_id'] ?? 0);
        $status = $_POST['status'] ?? 'Pending';
        $allowed_statuses = ['Pending', 'Confirmed', 'Cancelled'];

        if ($booking_id > 0 && in_array($status, $allowed_statuses, true)) {
            $stmt = $pdo->prepare("UPDATE bookings SET status = ? WHERE booking_id = ?");
            $stmt->execute([$status, $booking_id]);
            $_SESSION['admin_flash'] = "Booking #QENP-{$booking_id} updated to {$status}.";
        }
    } elseif ($action === 'delete_booking') {
        $booking_id = (int)($_POST['booking_id'] ?? 0);
        if ($booking_id > 0) {
            $stmt = $pdo->prepare("DELETE FROM bookings WHERE booking_id = ?");
            $stmt->execute([$booking_id]);
            $_SESSION['admin_flash'] = "Booking #QENP-{$booking_id} deleted.";
        }
    }

    // 2. Add a new wildlife / nature attraction site
    elseif ($action === 'add_attraction') {
        $title = trim($_POST['title'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $sector = trim($_POST['sector'] ?? '');
        $short_desc = trim($_POST['short_desc'] ?? '');
        $full_desc = trim($_POST['full_desc'] ?? '');
        $best_time = trim($_POST['best_time'] ?? '');

        if (!$title || !$category || !$sector || !$short_desc || !$full_desc || !$best_time) {
            throw new Exception("All attraction text fields are required.");
        }

        if (!isset($_FILES['site_image']) || $_FILES['site_image']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception("Please upload a valid site image.");
        }

        $allowed_mimes = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp'
        ];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $_FILES['site_image']['tmp_name']);
        finfo_close($finfo);

        if (!isset($allowed_mimes[$mime])) {
            throw new Exception("Only JPG, PNG, and WebP images are allowed.");
        }

        if ($_FILES['site_image']['size'] > 4 * 1024 * 1024) {
            throw new Exception("Image size must be 4 MB or less.");
        }

        $upload_dir = __DIR__ . '/assets/images/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }

        $slug = preg_replace('/[^a-z0-9]+/i', '_', strtolower($title));
        $filename = trim($slug, '_') . '_' . time() . '.' . $allowed_mimes[$mime];
        $destination = $upload_dir . $filename;
        $db_path = 'assets/images/' . $filename;

        if (!move_uploaded_file($_FILES['site_image']['tmp_name'], $destination)) {
            throw new Exception("Failed to save uploaded image to server.");
        }

        $stmt = $pdo->prepare("
            INSERT INTO attractions (title, category, sector, short_desc, full_desc, image_path, best_time)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$title, $category, $sector, $short_desc, $full_desc, $db_path, $best_time]);
        $_SESSION['admin_flash'] = "New wildlife site \"{$title}\" added to the catalog.";
    }

    // 3. Reply to a visitor inquiry
    elseif ($action === 'reply_inquiry') {
        $inquiry_id = (int)($_POST['inquiry_id'] ?? 0);
        $admin_reply = trim($_POST['admin_reply'] ?? '');

        if ($inquiry_id > 0 && $admin_reply !== '') {
            $stmt = $pdo->prepare("
                UPDATE inquiries
                SET admin_reply = ?, status = 'Replied', replied_at = NOW()
                WHERE inquiry_id = ?
            ");
            $stmt->execute([$admin_reply, $inquiry_id]);
            $_SESSION['admin_flash'] = "Reply saved for inquiry #{$inquiry_id}.";
        } else {
            throw new Exception("Reply message cannot be empty.");
        }
    }
} catch (Exception $e) {
    $_SESSION['admin_error'] = $e->getMessage();
}

header("Location: admin_dashboard.php");
exit;