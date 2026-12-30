<?php
include 'includes/header.php';
$feedback = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['sender_name']);
    $email = trim($_POST['sender_email']);
    $subject = trim($_POST['subject']);
    $msg = trim($_POST['message']);

    if ($name && filter_var($email, FILTER_VALIDATE_EMAIL) && $subject && $msg) {
        $stmt = $pdo->prepare("INSERT INTO inquiries (sender_name, sender_email, subject, message) VALUES (?, ?, ?, ?)");
        $stmt->execute([$name, $email, $subject, $msg]);
        $feedback = "<div class='alert alert-success'>Thank you! Your inquiry has been received by our park team.</div>";
    } else {
        $feedback = "<div class='alert alert-error'>Please complete all fields with a valid email address.</div>";
    }
}
?>

<section class="section">
    <div class="container">
        <div class="form-card">
            <h2 style="margin-bottom: 1rem; color: var(--primary);">Contact Park Rangers & Support</h2>
            <?= $feedback ?>
            <form method="POST" action="contact.php">
                <div class="form-group">
                    <label for="sender_name">Full Name</label>
                    <input type="text" name="sender_name" id="sender_name" required>
                </div>
                <div class="form-group">
                    <label for="sender_email">Email Address</label>
                    <input type="email" name="sender_email" id="sender_email" required>
                </div>
                <div class="form-group">
                    <label for="subject">Subject</label>
                    <input type="text" name="subject" id="subject" required>
                </div>
                <div class="form-group">
                    <label for="message">Message</label>
                    <textarea name="message" id="message" rows="4" required></textarea>
                </div>
                <button type="submit" class="btn-primary" style="width: 100%;">Send Message</button>
            </form>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>