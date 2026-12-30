<?php
require_once 'config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: login.php");
    exit;
}

$message = '';
$error = '';

// Detect packages table name safely
$packages_table = 'safari_packages';
try {
    $pdo->query("SELECT 1 FROM safari_packages LIMIT 1");
} catch (PDOException $e) {
    try {
        $pdo->query("SELECT 1 FROM packages LIMIT 1");
        $packages_table = 'packages';
    } catch (PDOException $e2) {
        $packages_table = 'safari_packages';
    }
}

function getTableColumns(PDO $pdo, string $table): array {
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM `{$table}`");
        $cols = [];
        foreach ($stmt->fetchAll() as $col) {
            if (!empty($col['Field'])) {
                $cols[] = $col['Field'];
            }
        }
        return $cols;
    } catch (PDOException $e) {
        return [];
    }
}

function ensureAttractionImageColumn(PDO $pdo, array &$attraction_cols): void {
    if (empty($attraction_cols)) {
        return;
    }
    $hasImgCol = in_array('image_url', $attraction_cols, true)
        || in_array('image', $attraction_cols, true)
        || in_array('image_path', $attraction_cols, true)
        || in_array('photo', $attraction_cols, true);

    if (!$hasImgCol) {
        try {
            $pdo->exec("ALTER TABLE attractions ADD COLUMN image_url VARCHAR(255) DEFAULT NULL");
            $attraction_cols = getTableColumns($pdo, 'attractions');
        } catch (PDOException $e) {
            // Leave as-is if altered externally
        }
    }
}

function normalizeAssetPath(string $path): string {
    $path = trim(str_replace('\\', '/', $path));
    if ($path === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $clean = ltrim($path, '/');
    if (strpos($clean, 'assets/') === 0) {
        return $clean;
    }
    return 'assets/images/' . $clean;
}

/**
 * Handles file upload from device, base64 camera snapshot, or existing asset path.
 * Supports images, animations (GIF/WebP), and videos (MP4/WebM/MOV/OGG).
 */
function handleMediaInput(string $fileFieldName, string $cameraBase64Field, string $fallbackAssetInput, string &$errMsg): string {
    $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR;
    if (!is_dir($uploadDir)) {
        if (!@mkdir($uploadDir, 0777, true) && !is_dir($uploadDir)) {
            $errMsg = "Upload folder assets/images/ does not exist and could not be created.";
            return '';
        }
    }

    if (!is_writable($uploadDir)) {
        @chmod($uploadDir, 0777);
    }

    $allowedExtensions = [
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif',
        'mp4', 'webm', 'mov', 'ogg'
    ];

    if (!empty($_FILES[$fileFieldName]['name']) && (int)$_FILES[$fileFieldName]['error'] !== UPLOAD_ERR_NO_FILE) {
        $code = (int)$_FILES[$fileFieldName]['error'];
        if ($code !== UPLOAD_ERR_OK) {
            $uploadErrors = [
                UPLOAD_ERR_INI_SIZE   => 'File exceeds upload_max_filesize in php.ini.',
                UPLOAD_ERR_FORM_SIZE  => 'File exceeds MAX_FILE_SIZE in the form.',
                UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded.',
                UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary upload folder on server.',
                UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
                UPLOAD_ERR_EXTENSION  => 'A PHP extension stopped the file upload.',
            ];
            $errMsg = $uploadErrors[$code] ?? "Upload failed with error code {$code}.";
            return '';
        }

        $origName = basename($_FILES[$fileFieldName]['name']);
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExtensions, true)) {
            $errMsg = "Unsupported file type (.{$ext}). Allowed: JPG, PNG, GIF, WEBP, MP4, WEBM, MOV, OGG.";
            return '';
        }

        $safeBase = preg_replace('/[^A-Za-z0-9_-]/', '_', pathinfo($origName, PATHINFO_FILENAME));
        if ($safeBase === '') {
            $safeBase = 'media';
        }
        $newFilename = $safeBase . '_' . date('Ymd_His') . '_' . random_int(100, 999) . '.' . $ext;
        $targetPath = $uploadDir . $newFilename;

        if (!is_uploaded_file($_FILES[$fileFieldName]['tmp_name']) || !move_uploaded_file($_FILES[$fileFieldName]['tmp_name'], $targetPath)) {
            $errMsg = "Could not move uploaded file to assets/images/{$newFilename}. Check folder permissions.";
            return '';
        }

        return 'assets/images/' . $newFilename;
    }

    $cameraData = trim($_POST[$cameraBase64Field] ?? '');
    if ($cameraData !== '') {
        if (!preg_match('#^data:image/(jpeg|jpg|png|webp);base64,(.+)$#i', $cameraData, $matches)) {
            $errMsg = "Camera snapshot format was not recognized.";
            return '';
        }
        $imgExt = strtolower($matches[1]);
        if ($imgExt === 'jpeg') {
            $imgExt = 'jpg';
        }
        $decoded = base64_decode($matches[2], true);
        if ($decoded === false) {
            $errMsg = "Failed to decode captured camera photo.";
            return '';
        }
        $camFilename = 'camera_' . date('Ymd_His') . '_' . random_int(100, 999) . '.' . $imgExt;
        $camPath = $uploadDir . $camFilename;
        if (file_put_contents($camPath, $decoded) === false) {
            $errMsg = "Could not save camera photo to assets/images/{$camFilename}.";
            return '';
        }
        return 'assets/images/' . $camFilename;
    }

    return normalizeAssetPath($fallbackAssetInput);
}

$attraction_cols = getTableColumns($pdo, 'attractions');
ensureAttractionImageColumn($pdo, $attraction_cols);
$package_cols = getTableColumns($pdo, $packages_table);
$gallery_cols = getTableColumns($pdo, 'gallery');

$attPkCol = in_array('attraction_id', $attraction_cols, true) ? 'attraction_id' : 'id';
$attTitleCol = in_array('title', $attraction_cols, true) ? 'title'
    : (in_array('name', $attraction_cols, true) ? 'name' : '');
$attLocCol = in_array('location', $attraction_cols, true) ? 'location'
    : (in_array('sector', $attraction_cols, true) ? 'sector' : '');
$attImgCol = in_array('image_url', $attraction_cols, true) ? 'image_url'
    : (in_array('image', $attraction_cols, true) ? 'image'
    : (in_array('image_path', $attraction_cols, true) ? 'image_path'
    : (in_array('photo', $attraction_cols, true) ? 'photo' : '')));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_booking') {
        $booking_id = (int)($_POST['booking_id'] ?? 0);
        $new_status = trim($_POST['status'] ?? '');
        $allowed_statuses = ['Pending', 'Confirmed', 'Cancelled'];

        if ($booking_id > 0 && in_array($new_status, $allowed_statuses, true)) {
            try {
                $stmt = $pdo->prepare("UPDATE bookings SET status = ? WHERE booking_id = ?");
                $stmt->execute([$new_status, $booking_id]);
                $message = "Booking #QENP-{$booking_id} updated to {$new_status}.";
            } catch (PDOException $e) {
                $error = "Could not update booking: " . $e->getMessage();
            }
        }
    }

    if ($action === 'delete_booking') {
        $booking_id = (int)($_POST['booking_id'] ?? 0);
        if ($booking_id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM bookings WHERE booking_id = ?");
                $stmt->execute([$booking_id]);
                $message = "Booking #QENP-{$booking_id} removed.";
            } catch (PDOException $e) {
                $error = "Could not delete booking: " . $e->getMessage();
            }
        }
    }

    // Update an existing attraction and its details + optional new media
    if ($action === 'update_attraction') {
        $edit_id = (int)($_POST['edit_attraction_id'] ?? 0);
        $title = trim($_POST['edit_title'] ?? '');
        $location = trim($_POST['edit_location'] ?? '');
        $highlights = trim($_POST['edit_highlights'] ?? '');
        $best_time = trim($_POST['edit_best_time'] ?? '');
        $description = trim($_POST['edit_description'] ?? '');
        $existing_media = trim($_POST['existing_media'] ?? '');

        $mediaErr = '';
        $newMediaPath = handleMediaInput('edit_media_file', 'edit_camera_data', $_POST['edit_image_path'] ?? '', $mediaErr);
        $finalMedia = ($newMediaPath !== '') ? $newMediaPath : $existing_media;

        if ($mediaErr !== '') {
            $error = $mediaErr;
        } elseif ($edit_id <= 0 || $title === '' || $description === '') {
            $error = "Valid attraction selection, title, and description are required to update.";
        } else {
            $full_description = $description;
            $extra_parts = [];
            if ($highlights !== '') {
                $extra_parts[] = "Highlights: " . $highlights;
            }
            if ($best_time !== '') {
                $extra_parts[] = "Best Time: " . $best_time;
            }

            $updateSets = [];
            $updateParams = [];

            if ($attTitleCol !== '') {
                $updateSets[] = "`{$attTitleCol}` = ?";
                $updateParams[] = $title;
            }

            if ($location !== '') {
                if ($attLocCol !== '') {
                    $updateSets[] = "`{$attLocCol}` = ?";
                    $updateParams[] = $location;
                } else {
                    array_unshift($extra_parts, "Sector/Location: " . $location);
                }
            } elseif ($attLocCol !== '') {
                $updateSets[] = "`{$attLocCol}` = ?";
                $updateParams[] = '';
            }

            if (in_array('highlights', $attraction_cols, true)) {
                $updateSets[] = "`highlights` = ?";
                $updateParams[] = $highlights;
            } elseif ($highlights !== '') {
                $extra_parts[] = "Highlights: " . $highlights;
            }

            if (in_array('best_time', $attraction_cols, true)) {
                $updateSets[] = "`best_time` = ?";
                $updateParams[] = $best_time;
            } elseif ($best_time !== '') {
                $extra_parts[] = "Best Time: " . $best_time;
            }

            if (!empty($extra_parts)) {
                $full_description .= " | " . implode(" | ", $extra_parts);
            }

            if (in_array('description', $attraction_cols, true)) {
                $updateSets[] = "`description` = ?";
                $updateParams[] = $full_description;
            }

            if ($attImgCol !== '' && $finalMedia !== '') {
                $updateSets[] = "`{$attImgCol}` = ?";
                $updateParams[] = $finalMedia;
            }

            if (!empty($updateSets)) {
                try {
                    $updateParams[] = $edit_id;
                    $sql = "UPDATE attractions SET " . implode(', ', $updateSets) . " WHERE `{$attPkCol}` = ?";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($updateParams);
                    $message = "Attraction \"{$title}\" and its details were updated.";
                } catch (PDOException $e) {
                    $error = "Failed to update attraction: " . $e->getMessage();
                }
            }
        }
    }

    if ($action === 'save_studio_entry') {
        $entry_mode = $_POST['entry_mode'] ?? 'attraction';

        if ($entry_mode === 'attraction') {
            $title = trim($_POST['att_title'] ?? '');
            $location = trim($_POST['att_location'] ?? '');
            $highlights = trim($_POST['att_highlights'] ?? '');
            $best_time = trim($_POST['att_best_time'] ?? '');
            $description = trim($_POST['att_description'] ?? '');

            $mediaErr = '';
            $mediaPath = handleMediaInput('att_media_file', 'att_camera_data', $_POST['att_image_path'] ?? '', $mediaErr);

            if ($mediaErr !== '') {
                $error = $mediaErr;
            } elseif ($title === '' || $description === '') {
                $error = "Attraction title and detailed description are required.";
            } else {
                $full_description = $description;
                $extra_parts = [];
                if ($highlights !== '') {
                    $extra_parts[] = "Highlights: " . $highlights;
                }
                if ($best_time !== '') {
                    $extra_parts[] = "Best Time: " . $best_time;
                }

                $locInDedicatedCol = ($location !== '' && $attLocCol !== '');
                if ($location !== '' && !$locInDedicatedCol) {
                    array_unshift($extra_parts, "Sector/Location: " . $location);
                }

                $highlightsInDedicatedCol = ($highlights !== '' && in_array('highlights', $attraction_cols, true));
                if ($highlights !== '' && !$highlightsInDedicatedCol) {
                    $extra_parts[] = "Highlights: " . $highlights;
                }

                $bestTimeInDedicatedCol = ($best_time !== '' && in_array('best_time', $attraction_cols, true));
                if ($best_time !== '' && !$bestTimeInDedicatedCol) {
                    $extra_parts[] = "Best Time: " . $best_time;
                }

                if (!empty($extra_parts)) {
                    $full_description .= " | " . implode(" | ", $extra_parts);
                }

                try {
                    $existingId = null;
                    if ($attTitleCol !== '') {
                        $checkStmt = $pdo->prepare("SELECT `{$attPkCol}` FROM attractions WHERE LOWER(`{$attTitleCol}`) = LOWER(?) LIMIT 1");
                        $checkStmt->execute([$title]);
                        $found = $checkStmt->fetch();
                        if ($found && isset($found[$attPkCol])) {
                            $existingId = (int)$found[$attPkCol];
                        }
                    }

                    if ($existingId !== null) {
                        $updateSets = [];
                        $updateParams = [];

                        if ($locInDedicatedCol) {
                            $updateSets[] = "`{$attLocCol}` = ?";
                            $updateParams[] = $location;
                        }
                        if ($highlightsInDedicatedCol) {
                            $updateSets[] = "`highlights` = ?";
                            $updateParams[] = $highlights;
                        }
                        if ($bestTimeInDedicatedCol) {
                            $updateSets[] = "`best_time` = ?";
                            $updateParams[] = $best_time;
                        }
                        if (in_array('description', $attraction_cols, true)) {
                            $updateSets[] = "`description` = ?";
                            $updateParams[] = $full_description;
                        }
                        if ($attImgCol !== '' && $mediaPath !== '') {
                            $updateSets[] = "`{$attImgCol}` = ?";
                            $updateParams[] = $mediaPath;
                        }

                        if (!empty($updateSets)) {
                            $updateParams[] = $existingId;
                            $updSql = "UPDATE attractions SET " . implode(', ', $updateSets) . " WHERE `{$attPkCol}` = ?";
                            $updStmt = $pdo->prepare($updSql);
                            $updStmt->execute($updateParams);
                            $message = "Updated existing attraction \"{$title}\"" . ($mediaPath !== '' ? " with media ({$mediaPath})." : ".");
                        } else {
                            $message = "Attraction \"{$title}\" already exists.";
                        }
                    } else {
                        $insertCols = [];
                        $placeholders = [];
                        $params = [];

                        if ($attTitleCol !== '') {
                            $insertCols[] = "`{$attTitleCol}`";
                            $placeholders[] = '?';
                            $params[] = $title;
                        }
                        if ($locInDedicatedCol) {
                            $insertCols[] = "`{$attLocCol}`";
                            $placeholders[] = '?';
                            $params[] = $location;
                        }
                        if ($highlightsInDedicatedCol) {
                            $insertCols[] = "`highlights`";
                            $placeholders[] = '?';
                            $params[] = $highlights;
                        }
                        if ($bestTimeInDedicatedCol) {
                            $insertCols[] = "`best_time`";
                            $placeholders[] = '?';
                            $params[] = $best_time;
                        }
                        if (in_array('description', $attraction_cols, true)) {
                            $insertCols[] = "`description`";
                            $placeholders[] = '?';
                            $params[] = $full_description;
                        }
                        if ($attImgCol !== '' && $mediaPath !== '') {
                            $insertCols[] = "`{$attImgCol}`";
                            $placeholders[] = '?';
                            $params[] = $mediaPath;
                        }

                        if (!empty($insertCols)) {
                            $sql = "INSERT INTO attractions (" . implode(', ', $insertCols) . ") VALUES (" . implode(', ', $placeholders) . ")";
                            $stmt = $pdo->prepare($sql);
                            $stmt->execute($params);
                            $message = "Attraction \"{$title}\" saved" . ($mediaPath !== '' ? " with media ({$mediaPath})." : ".");
                        }
                    }
                } catch (PDOException $e) {
                    $error = "Failed to save attraction: " . $e->getMessage();
                }
            }
        } elseif ($entry_mode === 'gallery') {
            $g_title = trim($_POST['gallery_title'] ?? '');
            $g_caption = trim($_POST['gallery_caption'] ?? '');

            $mediaErr = '';
            $g_media = handleMediaInput('gallery_media_file', 'gallery_camera_data', $_POST['gallery_image_path'] ?? '', $mediaErr);

            if ($mediaErr !== '') {
                $error = $mediaErr;
            } elseif ($g_title === '' || $g_media === '') {
                $error = "Media title and an uploaded file, camera snapshot, or asset filename are required.";
            } else {
                $cols = [];
                $vals = [];
                $params = [];

                if (in_array('title', $gallery_cols, true)) {
                    $cols[] = 'title'; $vals[] = '?'; $params[] = $g_title;
                } elseif (in_array('name', $gallery_cols, true)) {
                    $cols[] = 'name'; $vals[] = '?'; $params[] = $g_title;
                }

                if ($g_caption !== '') {
                    if (in_array('caption', $gallery_cols, true)) {
                        $cols[] = 'caption'; $vals[] = '?'; $params[] = $g_caption;
                    } elseif (in_array('description', $gallery_cols, true)) {
                        $cols[] = 'description'; $vals[] = '?'; $params[] = $g_caption;
                    }
                }

                if (in_array('image_url', $gallery_cols, true)) {
                    $cols[] = 'image_url'; $vals[] = '?'; $params[] = $g_media;
                } elseif (in_array('image', $gallery_cols, true)) {
                    $cols[] = 'image'; $vals[] = '?'; $params[] = $g_media;
                }

                if (!empty($cols)) {
                    try {
                        $sql = "INSERT INTO gallery (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ")";
                        $stmt = $pdo->prepare($sql);
                        $stmt->execute($params);
                        $message = "Gallery media \"{$g_title}\" saved to {$g_media}.";
                    } catch (PDOException $e) {
                        $error = "Could not save gallery media: " . $e->getMessage();
                    }
                } else {
                    $message = "Media file stored at {$g_media} (ready in assets/images/).";
                }
            }
        }
    }

    if ($action === 'delete_attraction') {
        $att_id = (int)($_POST['attraction_id'] ?? 0);
        if ($att_id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM attractions WHERE `{$attPkCol}` = ?");
                $stmt->execute([$att_id]);
                $message = "Attraction removed.";
            } catch (PDOException $e) {
                $error = "Could not delete attraction: " . $e->getMessage();
            }
        }
    }

    if ($action === 'add_package') {
        $pkg_name = trim($_POST['package_name'] ?? '');
        $pkg_desc = trim($_POST['description'] ?? '');
        $pkg_price = (float)($_POST['price'] ?? 0);
        $pkg_duration = trim($_POST['duration'] ?? 'Half Day');

        if ($pkg_name === '' || $pkg_desc === '' || $pkg_price <= 0) {
            $error = "Please provide a valid package name, description, and price.";
        } else {
            $cols = [];
            $vals = [];
            $params = [];

            if (in_array('package_name', $package_cols, true)) {
                $cols[] = 'package_name'; $vals[] = '?'; $params[] = $pkg_name;
            } elseif (in_array('title', $package_cols, true)) {
                $cols[] = 'title'; $vals[] = '?'; $params[] = $pkg_name;
            } elseif (in_array('name', $package_cols, true)) {
                $cols[] = 'name'; $vals[] = '?'; $params[] = $pkg_name;
            }

            if (in_array('description', $package_cols, true)) {
                $cols[] = 'description'; $vals[] = '?'; $params[] = $pkg_desc;
            }

            if (in_array('price', $package_cols, true)) {
                $cols[] = 'price'; $vals[] = '?'; $params[] = $pkg_price;
            }

            if (in_array('duration', $package_cols, true)) {
                $cols[] = 'duration'; $vals[] = '?'; $params[] = $pkg_duration;
            }

            if (!empty($cols)) {
                try {
                    $sql = "INSERT INTO `{$packages_table}` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ")";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($params);
                    $message = "Safari package \"{$pkg_name}\" added.";
                } catch (PDOException $e) {
                    $error = "Could not add package: " . $e->getMessage();
                }
            }
        }
    }

    if ($action === 'delete_package') {
        $pkg_id = (int)($_POST['package_id'] ?? 0);
        $pk = in_array('package_id', $package_cols, true) ? 'package_id' : 'id';
        if ($pkg_id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM `{$packages_table}` WHERE `{$pk}` = ?");
                $stmt->execute([$pkg_id]);
                $message = "Safari package deleted.";
            } catch (PDOException $e) {
                $error = "Could not delete package: " . $e->getMessage();
            }
        }
    }
}

$total_users = 0;
$total_bookings = 0;
$total_attractions = 0;
$total_packages = 0;
$confirmed_revenue = 0.0;

try { $total_users = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn(); } catch (PDOException $e) {}
try { $total_bookings = (int)$pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn(); } catch (PDOException $e) {}
try { $total_attractions = (int)$pdo->query("SELECT COUNT(*) FROM attractions")->fetchColumn(); } catch (PDOException $e) {}
try { $total_packages = (int)$pdo->query("SELECT COUNT(*) FROM `{$packages_table}`")->fetchColumn(); } catch (PDOException $e) {}

$bookings = [];
try {
    $bookings = $pdo->query("
        SELECT 
            b.booking_id,
            COALESCE(u.full_name, u.name, 'Guest Visitor') AS tourist_name,
            COALESCE(u.email, '') AS tourist_email,
            COALESCE(u.phone, '') AS tourist_phone,
            COALESCE(a.title, a.name, b.attraction_name, 'Safari Excursion') AS attraction_site,
            COALESCE(p.package_name, p.title, b.package_name, 'Standard Safari') AS package_title,
            COALESCE(p.price, b.total_price, 0) AS unit_price,
            b.visit_date,
            b.guests,
            b.status
        FROM bookings b
        LEFT JOIN users u ON b.user_id = u.user_id
        LEFT JOIN attractions a ON b.attraction_id = a.attraction_id
        LEFT JOIN `{$packages_table}` p ON b.package_id = p.package_id
        ORDER BY b.booking_id DESC
    ")->fetchAll();
} catch (PDOException $e) {
    try {
        $bookings = $pdo->query("SELECT * FROM bookings ORDER BY booking_id DESC")->fetchAll();
    } catch (PDOException $e2) {
        $bookings = [];
    }
}

foreach ($bookings as $bRow) {
    if (strtolower($bRow['status'] ?? '') === 'confirmed') {
        $guestsCount = max(1, (int)($bRow['guests'] ?? 1));
        $priceVal = (float)($bRow['unit_price'] ?? 0);
        $confirmed_revenue += ($priceVal * $guestsCount);
    }
}

$attractions_list = [];
try { $attractions_list = $pdo->query("SELECT * FROM attractions")->fetchAll(); } catch (PDOException $e) {}

$packages_list = [];
try { $packages_list = $pdo->query("SELECT * FROM `{$packages_table}`")->fetchAll(); } catch (PDOException $e) {}

include 'includes/header.php';
?>

<style>
    .admin-section,
    .admin-section h1,
    .admin-section h2,
    .admin-section h3,
    .admin-section p,
    .admin-section td,
    .admin-section small,
    .admin-section label,
    .admin-section input,
    .admin-section select,
    .admin-section textarea,
    .admin-section a:not(.btn-primary):not(.btn-secondary) {
        color: #000000 !important;
        font-weight: 700 !important;
    }

    .admin-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 1rem;
        margin-bottom: 1.5rem;
    }

    .admin-actions {
        display: flex;
        gap: 0.75rem;
        flex-wrap: wrap;
    }

    .stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(185px, 1fr));
        gap: 1.2rem;
        margin-bottom: 2.2rem;
    }

    .stat-card {
        background: #ffffff;
        border: 1px solid #d1d5db;
        border-left: 5px solid #1d442b;
        border-radius: 6px;
        padding: 1.15rem;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
    }

    .stat-card .stat-number {
        font-size: 1.75rem;
        margin-top: 0.3rem;
    }

    .studio-window {
        background: #ffffff;
        border: 2px solid #1d442b;
        border-radius: 8px;
        box-shadow: 0 6px 20px rgba(0, 0, 0, 0.08);
        overflow: hidden;
        margin-top: 2.25rem;
    }

    .studio-topbar {
        background-color: #1d442b;
        padding: 1rem 1.5rem;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 1rem;
    }

    .studio-topbar h2 {
        color: #ffffff !important;
        margin: 0;
        font-size: 1.35rem;
    }

    .studio-tabs {
        display: flex;
        gap: 0.6rem;
        flex-wrap: wrap;
    }

    .studio-tab-btn {
        background-color: #ffffff;
        color: #000000 !important;
        font-weight: 700 !important;
        border: 1px solid #000000;
        padding: 0.5rem 1rem;
        border-radius: 5px;
        cursor: pointer;
    }

    .studio-tab-btn.active {
        background-color: #d9a066;
        color: #000000 !important;
    }

    .studio-body {
        padding: 1.75rem;
    }

    .studio-pane {
        display: none;
    }

    .studio-pane.active {
        display: block;
    }

    .edit-drawer-box {
        background-color: #fdfaf5;
        border: 2px solid #d9a066;
        border-radius: 8px;
        padding: 1.5rem;
        margin-top: 1.5rem;
        display: none;
    }

    .edit-drawer-box.open {
        display: block;
    }

    .media-capture-box {
        background-color: #f8f9fa;
        border: 1px solid #000000;
        border-radius: 6px;
        padding: 1rem;
        margin-bottom: 1.1rem;
    }

    .camera-controls {
        display: flex;
        gap: 0.6rem;
        flex-wrap: wrap;
        margin-top: 0.6rem;
    }

    .camera-stage {
        margin-top: 0.75rem;
        display: none;
    }

    .camera-stage video,
    .camera-stage img,
    .camera-stage canvas {
        max-width: 100%;
        width: 340px;
        border: 2px solid #000000;
        border-radius: 6px;
        display: block;
        margin-top: 0.5rem;
    }

    .admin-grid-two {
        display: grid;
        grid-template-columns: 1.25fr 1fr;
        gap: 1.75rem;
        align-items: start;
        margin-top: 2.25rem;
    }

    @media (max-width: 920px) {
        .admin-grid-two {
            grid-template-columns: 1fr;
        }
    }

    .admin-panel-box {
        background: #ffffff;
        border: 1px solid #d1d5db;
        border-radius: 6px;
        padding: 1.5rem;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
    }

    .admin-table-wrapper {
        width: 100%;
        overflow-x: auto;
        background: #ffffff;
        border-radius: 6px;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
    }

    .admin-table {
        width: 100%;
        border-collapse: collapse;
        text-align: left;
    }

    .admin-table thead th {
        background-color: #1d442b;
        color: #ffffff !important;
        font-weight: 700;
        padding: 0.9rem 1rem;
    }

    .admin-table tbody td {
        padding: 0.85rem 1rem;
        border-bottom: 1px solid #e5e7eb;
    }

    .action-row {
        display: flex;
        align-items: center;
        gap: 0.45rem;
        flex-wrap: wrap;
    }

    .status-select {
        padding: 0.35rem 0.6rem;
        border: 1px solid #000000;
        border-radius: 4px;
        background-color: #ffffff;
    }

    .btn-update,
    .btn-mini {
        background-color: #d9a066;
        color: #000000 !important;
        font-weight: 700 !important;
        border: 1px solid #000000;
        padding: 0.4rem 0.75rem;
        border-radius: 4px;
        cursor: pointer;
    }

    .btn-delete {
        background-color: #ffffff;
        color: #000000 !important;
        font-weight: 700 !important;
        border: 1px solid #000000;
        padding: 0.35rem 0.7rem;
        border-radius: 4px;
        cursor: pointer;
    }
</style>

<section class="section admin-section">
    <div class="container">
        <div class="admin-header">
            <div>
                <h1>Admin Control Panel</h1>
                <p>Full control over bookings, attractions &amp; details editing, gallery media, and safari packages.</p>
            </div>
            <div class="admin-actions">
                <a href="attractions.php" class="btn-secondary">Attractions Page</a>
                <a href="safari_packages.php" class="btn-secondary">Packages Page</a>
                <a href="gallery.php" class="btn-secondary">Gallery Page</a>
                <a href="booking.php" class="btn-primary">+ Book Safari</a>
            </div>
        </div>

        <?php if ($message !== ''): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card">
                <div>Total Bookings</div>
                <div class="stat-number"><?= $total_bookings ?></div>
            </div>
            <div class="stat-card">
                <div>Confirmed Value</div>
                <div class="stat-number">$<?= number_format($confirmed_revenue, 0) ?></div>
            </div>
            <div class="stat-card">
                <div>Registered Tourists</div>
                <div class="stat-number"><?= $total_users ?></div>
            </div>
            <div class="stat-card">
                <div>Attraction Sites</div>
                <div class="stat-number"><?= $total_attractions ?></div>
            </div>
            <div class="stat-card">
                <div>Safari Packages</div>
                <div class="stat-number"><?= $total_packages ?></div>
            </div>
        </div>

        <!-- BOOKINGS CONTROL -->
        <h2 style="margin-bottom: 1rem;">Manage Safari Bookings</h2>
        <?php if (empty($bookings)): ?>
            <div class="alert">No bookings found yet.</div>
        <?php else: ?>
            <div class="admin-table-wrapper">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Tourist</th>
                            <th>Contact</th>
                            <th>Attraction</th>
                            <th>Package</th>
                            <th>Visit Date</th>
                            <th>Guests</th>
                            <th>Status</th>
                            <th>Controls</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bookings as $row): ?>
                            <?php
                                $bId = $row['booking_id'] ?? $row['id'] ?? 0;
                                $currentStatus = ucfirst(strtolower($row['status'] ?? 'Pending'));
                            ?>
                            <tr>
                                <td>#QENP-<?= htmlspecialchars((string)$bId) ?></td>
                                <td><?= htmlspecialchars($row['tourist_name'] ?? 'Guest') ?></td>
                                <td>
                                    <?= htmlspecialchars($row['tourist_email'] ?? '') ?>
                                    <?php if (!empty($row['tourist_phone'])): ?>
                                        <br><?= htmlspecialchars($row['tourist_phone']) ?>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($row['attraction_site'] ?? 'Safari') ?></td>
                                <td><?= htmlspecialchars($row['package_title'] ?? 'Standard') ?></td>
                                <td><?= htmlspecialchars($row['visit_date'] ?? '') ?></td>
                                <td><?= htmlspecialchars((string)($row['guests'] ?? 1)) ?></td>
                                <td><?= htmlspecialchars($currentStatus) ?></td>
                                <td>
                                    <div class="action-row">
                                        <form method="POST" class="action-row">
                                            <input type="hidden" name="action" value="update_booking">
                                            <input type="hidden" name="booking_id" value="<?= htmlspecialchars((string)$bId) ?>">
                                            <select name="status" class="status-select">
                                                <option value="Pending" <?= $currentStatus === 'Pending' ? 'selected' : '' ?>>Pending</option>
                                                <option value="Confirmed" <?= $currentStatus === 'Confirmed' ? 'selected' : '' ?>>Confirmed</option>
                                                <option value="Cancelled" <?= $currentStatus === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
                                            </select>
                                            <button type="submit" class="btn-update">Save</button>
                                        </form>
                                        <form method="POST" onsubmit="return confirm('Delete this booking?');">
                                            <input type="hidden" name="action" value="delete_booking">
                                            <input type="hidden" name="booking_id" value="<?= htmlspecialchars((string)$bId) ?>">
                                            <button type="submit" class="btn-delete">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <!-- ATTRACTIONS TABLE WITH EDIT & DELETE CONTROLS -->
        <div class="admin-panel-box" style="margin-top: 2.25rem;" id="attractions-manager">
            <h2 style="margin-bottom: 1rem;">Park Attractions &amp; Details (Edit / Delete)</h2>
            <?php if (empty($attractions_list)): ?>
                <p>No attractions added yet. Use the studio below to add one.</p>
            <?php else: ?>
                <div class="admin-table-wrapper">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Attraction &amp; Details</th>
                                <th>Media File</th>
                                <th>Controls</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($attractions_list as $att): ?>
                                <?php
                                    $attId = (int)($att[$attPkCol] ?? $att['attraction_id'] ?? $att['id'] ?? 0);
                                    $attTitle = $att[$attTitleCol] ?? $att['title'] ?? $att['name'] ?? 'Attraction';
                                    $attLoc = ($attLocCol !== '') ? ($att[$attLocCol] ?? '') : ($att['location'] ?? $att['sector'] ?? '');
                                    $attHighlights = $att['highlights'] ?? '';
                                    $attBestTime = $att['best_time'] ?? '';
                                    $attDesc = $att['description'] ?? '';
                                    $attImg = ($attImgCol !== '') ? ($att[$attImgCol] ?? '') : ($att['image_url'] ?? $att['image'] ?? '');
                                ?>
                                <tr>
                                    <td>
                                        <div><?= htmlspecialchars($attTitle) ?></div>
                                        <?php if ($attLoc !== ''): ?>
                                            <small>Sector / Location: <?= htmlspecialchars($attLoc) ?></small><br>
                                        <?php endif; ?>
                                        <?php if ($attHighlights !== ''): ?>
                                            <small>Highlights: <?= htmlspecialchars($attHighlights) ?></small><br>
                                        <?php endif; ?>
                                        <?php if ($attBestTime !== ''): ?>
                                            <small>Best Time: <?= htmlspecialchars($attBestTime) ?></small><br>
                                        <?php endif; ?>
                                        <small><?= htmlspecialchars($attDesc) ?></small>
                                    </td>
                                    <td><?= htmlspecialchars($attImg !== '' ? $attImg : 'None') ?></td>
                                    <td>
                                        <div class="action-row">
                                            <button
                                                type="button"
                                                class="btn-mini"
                                                data-id="<?= $attId ?>"
                                                data-title="<?= htmlspecialchars($attTitle, ENT_QUOTES) ?>"
                                                data-location="<?= htmlspecialchars($attLoc, ENT_QUOTES) ?>"
                                                data-highlights="<?= htmlspecialchars($attHighlights, ENT_QUOTES) ?>"
                                                data-best-time="<?= htmlspecialchars($attBestTime, ENT_QUOTES) ?>"
                                                data-description="<?= htmlspecialchars($attDesc, ENT_QUOTES) ?>"
                                                data-media="<?= htmlspecialchars($attImg, ENT_QUOTES) ?>"
                                                onclick="openEditAttraction(this)">
                                                Edit Details
                                            </button>
                                            <form method="POST" onsubmit="return confirm('Remove this attraction?');">
                                                <input type="hidden" name="action" value="delete_attraction">
                                                <input type="hidden" name="attraction_id" value="<?= $attId ?>">
                                                <button type="submit" class="btn-delete">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <!-- EDIT ATTRACTION & DETAILS EDITOR -->
            <div id="edit-attraction-drawer" class="edit-drawer-box">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:1rem; margin-bottom:1rem; flex-wrap:wrap;">
                    <h3 style="margin:0;">Edit Attraction &amp; Details</h3>
                    <button type="button" class="btn-delete" onclick="closeEditAttraction()">Cancel Edit</button>
                </div>

                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="update_attraction">
                    <input type="hidden" name="edit_attraction_id" id="edit_attraction_id">
                    <input type="hidden" name="existing_media" id="existing_media">
                    <input type="hidden" name="edit_camera_data" id="edit_camera_data">

                    <div class="form-group">
                        <label for="edit_title">Attraction Name / Title</label>
                        <input type="text" id="edit_title" name="edit_title" required>
                    </div>

                    <div class="form-group">
                        <label for="edit_location">Park Sector / Location</label>
                        <input type="text" id="edit_location" name="edit_location">
                    </div>

                    <div class="form-group">
                        <label for="edit_highlights">Key Wildlife &amp; Features</label>
                        <input type="text" id="edit_highlights" name="edit_highlights">
                    </div>

                    <div class="form-group">
                        <label for="edit_best_time">Best Time to Visit</label>
                        <input type="text" id="edit_best_time" name="edit_best_time">
                    </div>

                    <div class="media-capture-box">
                        <label>Update Media (Optional — Leave Blank to Keep Current Media)</label>
                        <div style="margin-top:0.35rem;"><small id="edit_current_media_label">Current: None</small></div>

                        <div class="form-group" style="margin-top: 0.6rem;">
                            <label for="edit_media_file">Upload New File (Image, GIF Animation, or Video)</label>
                            <input type="file" id="edit_media_file" name="edit_media_file" accept="image/*,video/*,.gif">
                        </div>

                        <div class="camera-controls">
                            <button type="button" class="btn-mini" onclick="startCamera('edit')">Open Device Camera</button>
                            <button type="button" class="btn-mini" onclick="capturePhoto('edit')">Capture New Photo</button>
                            <button type="button" class="btn-delete" onclick="stopCamera('edit')">Stop Camera</button>
                        </div>

                        <div id="edit-camera-stage" class="camera-stage">
                            <video id="edit-video" autoplay playsinline></video>
                            <canvas id="edit-canvas" style="display:none;"></canvas>
                            <img id="edit-preview" alt="Captured Edit Preview" style="display:none;">
                            <div id="edit-cam-status" style="margin-top: 0.4rem;"></div>
                        </div>

                        <div class="form-group" style="margin-top: 0.85rem; margin-bottom: 0;">
                            <label for="edit_image_path">Or Set Asset Filename (in assets/images/)</label>
                            <input type="text" id="edit_image_path" name="edit_image_path" placeholder="Leave blank to keep existing">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="edit_description">Detailed Description</label>
                        <textarea id="edit_description" name="edit_description" rows="3" required></textarea>
                    </div>

                    <button type="submit" class="btn-primary" style="width: 100%;">Save Attraction Changes</button>
                </form>
            </div>
        </div>

        <!-- UNIFIED STUDIO WINDOW: ADD ATTRACTION (+ DETAILS) & GALLERY MEDIA -->
        <div class="studio-window">
            <div class="studio-topbar">
                <h2>Attraction &amp; Gallery Media Studio</h2>
                <div class="studio-tabs">
                    <button type="button" class="studio-tab-btn active" onclick="switchStudioTab('attraction', this)">
                        Add Attraction (+ Details)
                    </button>
                    <button type="button" class="studio-tab-btn" onclick="switchStudioTab('gallery', this)">
                        Add Gallery Media (Images / Animations / Videos)
                    </button>
                </div>
            </div>

            <div class="studio-body">
                <div id="pane-attraction" class="studio-pane active">
                    <form method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="save_studio_entry">
                        <input type="hidden" name="entry_mode" value="attraction">
                        <input type="hidden" name="att_camera_data" id="att_camera_data">

                        <div class="form-group">
                            <label for="att_title">Attraction Name / Title</label>
                            <input type="text" id="att_title" name="att_title" placeholder="e.g. Ishasha Tree-Climbing Lions Sector" required>
                        </div>

                        <div class="form-group">
                            <label for="att_location">Park Sector / Location</label>
                            <input type="text" id="att_location" name="att_location" placeholder="e.g. Southern Sector, Kanungu / Rukungiri">
                        </div>

                        <div class="form-group">
                            <label for="att_highlights">Key Wildlife &amp; Features</label>
                            <input type="text" id="att_highlights" name="att_highlights" placeholder="e.g. Fig tree lions, topis, savannah plains">
                        </div>

                        <div class="form-group">
                            <label for="att_best_time">Best Time to Visit</label>
                            <input type="text" id="att_best_time" name="att_best_time" placeholder="e.g. Morning and late afternoon game drives">
                        </div>

                        <div class="media-capture-box">
                            <label>Attraction Media (Upload from Device, Capture via Camera, or Enter Asset Filename)</label>
                            <div class="form-group" style="margin-top: 0.5rem;">
                                <label for="att_media_file">Upload File (Image, GIF Animation, or Video)</label>
                                <input type="file" id="att_media_file" name="att_media_file" accept="image/*,video/*,.gif">
                            </div>

                            <div class="camera-controls">
                                <button type="button" class="btn-mini" onclick="startCamera('att')">Open Device Camera</button>
                                <button type="button" class="btn-mini" onclick="capturePhoto('att')">Capture Photo</button>
                                <button type="button" class="btn-delete" onclick="stopCamera('att')">Stop Camera</button>
                            </div>

                            <div id="att-camera-stage" class="camera-stage">
                                <video id="att-video" autoplay playsinline></video>
                                <canvas id="att-canvas" style="display:none;"></canvas>
                                <img id="att-preview" alt="Captured Attraction Preview" style="display:none;">
                                <div id="att-cam-status" style="margin-top: 0.4rem;"></div>
                            </div>

                            <div class="form-group" style="margin-top: 0.85rem; margin-bottom: 0;">
                                <label for="att_image_path">Or Existing Asset Filename (in assets/images/)</label>
                                <input type="text" id="att_image_path" name="att_image_path" placeholder="e.g. tree-climbing-lions.jpg">
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="att_description">Detailed Description</label>
                            <textarea id="att_description" name="att_description" rows="3" placeholder="Full attraction description, ecosystem notes, and visitor details..." required></textarea>
                        </div>

                        <button type="submit" class="btn-primary" style="width: 100%;">Save Attraction &amp; Details</button>
                    </form>
                </div>

                <div id="pane-gallery" class="studio-pane">
                    <form method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="save_studio_entry">
                        <input type="hidden" name="entry_mode" value="gallery">
                        <input type="hidden" name="gallery_camera_data" id="gallery_camera_data">

                        <div class="form-group">
                            <label for="gallery_title">Media Title</label>
                            <input type="text" id="gallery_title" name="gallery_title" placeholder="e.g. Hippos Along Kazinga Channel">
                        </div>

                        <div class="media-capture-box">
                            <label>Attach Photo, Animation (GIF/WebP), or Video (MP4/WebM/MOV)</label>
                            <div class="form-group" style="margin-top: 0.5rem;">
                                <label for="gallery_media_file">Upload File from Any Connected or Local Device</label>
                                <input type="file" id="gallery_media_file" name="gallery_media_file" accept="image/*,video/*,.gif">
                            </div>

                            <div class="camera-controls">
                                <button type="button" class="btn-mini" onclick="startCamera('gallery')">Open Device Camera</button>
                                <button type="button" class="btn-mini" onclick="capturePhoto('gallery')">Capture Picture</button>
                                <button type="button" class="btn-delete" onclick="stopCamera('gallery')">Stop Camera</button>
                            </div>

                            <div id="gallery-camera-stage" class="camera-stage">
                                <video id="gallery-video" autoplay playsinline></video>
                                <canvas id="gallery-canvas" style="display:none;"></canvas>
                                <img id="gallery-preview" alt="Captured Gallery Preview" style="display:none;">
                                <div id="gallery-cam-status" style="margin-top: 0.4rem;"></div>
                            </div>

                            <div class="form-group" style="margin-top: 0.85rem; margin-bottom: 0;">
                                <label for="gallery_image_path">Or Existing Asset Filename (in assets/images/)</label>
                                <input type="text" id="gallery_image_path" name="gallery_image_path" placeholder="e.g. kazinga-channel.jpg or safari-clip.mp4">
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="gallery_caption">Caption / Feature Notes</label>
                            <textarea id="gallery_caption" name="gallery_caption" rows="3" placeholder="Describe the wildlife moment, animation, or video scene..."></textarea>
                        </div>

                        <button type="submit" class="btn-primary" style="width: 100%;">Save Media to Gallery</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- SAFARI PACKAGES -->
        <div class="admin-grid-two">
            <div class="admin-panel-box">
                <h2 style="margin-bottom: 1rem;">Safari Packages</h2>
                <?php if (empty($packages_list)): ?>
                    <p>No safari packages created yet.</p>
                <?php else: ?>
                    <div class="admin-table-wrapper">
                        <table class="admin-table">
                            <thead>
                                <tr>
                                    <th>Package</th>
                                    <th>Duration</th>
                                    <th>Price</th>
                                    <th>Control</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($packages_list as $pkg): ?>
                                    <?php $pkgId = $pkg['package_id'] ?? $pkg['id'] ?? 0; ?>
                                    <tr>
                                        <td>
                                            <?= htmlspecialchars($pkg['package_name'] ?? $pkg['title'] ?? $pkg['name'] ?? 'Package') ?>
                                            <br><small><?= htmlspecialchars($pkg['description'] ?? '') ?></small>
                                        </td>
                                        <td><?= htmlspecialchars($pkg['duration'] ?? 'Half Day') ?></td>
                                        <td>$<?= number_format((float)($pkg['price'] ?? 0), 2) ?></td>
                                        <td>
                                            <form method="POST" onsubmit="return confirm('Delete this package?');">
                                                <input type="hidden" name="action" value="delete_package">
                                                <input type="hidden" name="package_id" value="<?= htmlspecialchars((string)$pkgId) ?>">
                                                <button type="submit" class="btn-delete">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <div class="admin-panel-box">
                <h2 style="margin-bottom: 1rem;">Add Safari Package</h2>
                <form method="POST">
                    <input type="hidden" name="action" value="add_package">
                    <div class="form-group">
                        <label for="package_name">Package Name</label>
                        <input type="text" id="package_name" name="package_name" placeholder="e.g. Kazinga Channel Boat Safari" required>
                    </div>
                    <div class="form-group">
                        <label for="duration">Duration</label>
                        <input type="text" id="duration" name="duration" value="Half Day" required>
                    </div>
                    <div class="form-group">
                        <label for="price">Price Per Person (USD)</label>
                        <input type="number" step="0.01" min="1" id="price" name="price" placeholder="75.00" required>
                    </div>
                    <div class="form-group">
                        <label for="pkg_description">Package Details &amp; Itinerary</label>
                        <textarea id="pkg_description" name="description" rows="2" placeholder="Includes boat guide, park entry notes..." required></textarea>
                    </div>
                    <button type="submit" class="btn-primary" style="width: 100%;">Add Safari Package</button>
                </form>
            </div>
        </div>
    </div>
</section>

<script>
const activeStreams = {};

function openEditAttraction(btn) {
    const drawer = document.getElementById('edit-attraction-drawer');
    document.getElementById('edit_attraction_id').value = btn.getAttribute('data-id') || '';
    document.getElementById('edit_title').value = btn.getAttribute('data-title') || '';
    document.getElementById('edit_location').value = btn.getAttribute('data-location') || '';
    document.getElementById('edit_highlights').value = btn.getAttribute('data-highlights') || '';
    document.getElementById('edit_best_time').value = btn.getAttribute('data-best-time') || '';
    document.getElementById('edit_description').value = btn.getAttribute('data-description') || '';

    const mediaVal = btn.getAttribute('data-media') || '';
    document.getElementById('existing_media').value = mediaVal;
    document.getElementById('edit_image_path').value = '';
    document.getElementById('edit_camera_data').value = '';
    document.getElementById('edit_current_media_label').textContent = 'Current Media: ' + (mediaVal || 'None');

    const preview = document.getElementById('edit-preview');
    if (preview) {
        preview.style.display = 'none';
        preview.src = '';
    }

    drawer.classList.add('open');
    drawer.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function closeEditAttraction() {
    stopCamera('edit');
    const drawer = document.getElementById('edit-attraction-drawer');
    if (drawer) {
        drawer.classList.remove('open');
    }
}

function switchStudioTab(tabName, btnElement) {
    document.querySelectorAll('.studio-pane').forEach(pane => pane.classList.remove('active'));
    document.querySelectorAll('.studio-tab-btn').forEach(btn => btn.classList.remove('active'));

    const targetPane = document.getElementById('pane-' + tabName);
    if (targetPane) {
        targetPane.classList.add('active');
    }
    if (btnElement) {
        btnElement.classList.add('active');
    }
}

async function startCamera(prefix) {
    const stage = document.getElementById(prefix + '-camera-stage');
    const video = document.getElementById(prefix + '-video');
    const status = document.getElementById(prefix + '-cam-status');

    stage.style.display = 'block';
    status.textContent = 'Requesting camera access...';

    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        status.textContent = 'Live browser camera requires HTTPS or localhost; you can also choose a file from your device above.';
        return;
    }

    try {
        stopCamera(prefix);
        const stream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: 'environment' },
            audio: false
        });
        activeStreams[prefix] = stream;
        video.srcObject = stream;
        video.style.display = 'block';
        status.textContent = 'Camera active. Click "Capture Photo" to take a picture.';
    } catch (err) {
        status.textContent = 'Camera unavailable or permission denied: ' + err.message;
    }
}

function capturePhoto(prefix) {
    const video = document.getElementById(prefix + '-video');
    const canvas = document.getElementById(prefix + '-canvas');
    const preview = document.getElementById(prefix + '-preview');
    const hiddenInput = document.getElementById(prefix + '_camera_data');
    const status = document.getElementById(prefix + '-cam-status');

    if (!video.srcObject) {
        status.textContent = 'Start the camera first before capturing a photo.';
        return;
    }

    canvas.width = video.videoWidth || 640;
    canvas.height = video.videoHeight || 480;
    const ctx = canvas.getContext('2d');
    ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

    const dataUrl = canvas.toDataURL('image/jpeg', 0.9);
    hiddenInput.value = dataUrl;
    preview.src = dataUrl;
    preview.style.display = 'block';
    status.textContent = 'Picture captured and ready to save into assets/images/.';
}

function stopCamera(prefix) {
    const stream = activeStreams[prefix];
    if (stream) {
        stream.getTracks().forEach(track => track.stop());
        delete activeStreams[prefix];
    }
    const video = document.getElementById(prefix + '-video');
    if (video) {
        video.srcObject = null;
    }
}
</script>

<?php include 'includes/footer.php'; ?>