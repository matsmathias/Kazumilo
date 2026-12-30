<?php
require_once 'config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$error = '';
$recovery_message = '';
$recovery_error = '';
$show_forgot_window = false;
$prefill_identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'login';

    if ($action === 'forgot_email') {
        $show_forgot_window = true;
        $identifier = trim($_POST['recovery_identifier'] ?? '');
        $prefill_identifier = $identifier;

        if ($identifier === '') {
            $recovery_error = "Please enter your registered email address or phone number.";
        } else {
            $stmt = $pdo->prepare("SELECT user_id, full_name, email, phone FROM users WHERE email = ? OR phone = ? LIMIT 1");
            $stmt->execute([$identifier, $identifier]);
            $found_user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($found_user) {
                $masked_email = $found_user['email'];
                $parts = explode('@', $masked_email);
                if (count($parts) === 2) {
                    $name_part = $parts[0];
                    $domain_part = $parts[1];
                    $visible = mb_substr($name_part, 0, min(2, mb_strlen($name_part)));
                    $masked_email = $visible . str_repeat('*', max(2, mb_strlen($name_part) - mb_strlen($visible))) . '@' . $domain_part;
                }

                $recovery_message = "Account found for " . htmlspecialchars($found_user['full_name']) . " (Email: " . htmlspecialchars($masked_email) . "). Enter your new password below to reset it.";
            } else {
                $recovery_error = "No account matched that email address or phone number.";
            }
        }
    } elseif ($action === 'reset_password') {
        $show_forgot_window = true;
        $identifier = trim($_POST['recovery_identifier'] ?? '');
        $prefill_identifier = $identifier;
        $new_password = $_POST['new_password'] ?? '';
        $confirm_new_password = $_POST['confirm_new_password'] ?? '';

        if ($identifier === '') {
            $recovery_error = "Please enter your registered email address or phone number first.";
        } elseif (strlen($new_password) < 6) {
            $recovery_error = "New password must be at least 6 characters long.";
        } elseif ($new_password !== $confirm_new_password) {
            $recovery_error = "New passwords do not match.";
        } else {
            $stmt = $pdo->prepare("SELECT user_id FROM users WHERE email = ? OR phone = ? LIMIT 1");
            $stmt->execute([$identifier, $identifier]);
            $found_user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($found_user) {
                $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
                $update = $pdo->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?");
                $update->execute([$new_hash, $found_user['user_id']]);
                $recovery_message = "Password updated successfully. Click Back to Login to sign in with your new password.";
            } else {
                $recovery_error = "No account matched that email address or phone number.";
            }
        }
    } else {
        $login_input = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($login_input === '' || $password === '') {
            $error = "Please enter both your email/phone and password.";
        } else {
            $stmt = $pdo->prepare("SELECT user_id, full_name, email, phone, password_hash, role FROM users WHERE email = ? OR phone = ? LIMIT 1");
            $stmt->execute([$login_input, $login_input]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($password, $user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['phone'] = $user['phone'];
                $_SESSION['role'] = $user['role'] ?? 'tourist';

                if ($_SESSION['role'] === 'admin') {
                    header("Location: admin_dashboard.php");
                } else {
                    header("Location: dashboard.php");
                }
                exit;
            } else {
                $error = "Invalid email/phone number or password.";
            }
        }
    }
}

include 'includes/header.php';
?>

<section class="section">
    <div class="container">
        <div class="form-card">
            <div id="loginBoxView" style="display: <?= $show_forgot_window ? 'none' : 'block' ?>;">
                <h2 style="margin-bottom: 1rem; color: var(--primary);">Login to Your Account</h2>

                <?php if (isset($_GET['registered'])): ?>
                    <div class="alert alert-success">Account created successfully. Please log in.</div>
                <?php endif; ?>

                <?php if (isset($_GET['error']) && $_GET['error'] === 'admin_only'): ?>
                    <div class="alert alert-error">Administrator access is required to view that page.</div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>

                <form method="POST" action="login.php">
                    <input type="hidden" name="action" value="login">

                    <div class="form-group">
                        <label for="email">Email Address or Phone Number</label>
                        <input type="text" name="email" id="email" placeholder="Enter email or +256..." value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="password">Password</label>
                        <div class="password-wrapper">
                            <input type="password" name="password" id="password" placeholder="Show password" required>
                            <button type="button" class="toggle-password" data-target="password" aria-label="Show or hide password" aria-pressed="false">
                                &#128065;
                            </button>
                        </div>
                    </div>

                    <div style="display: flex; justify-content: flex-end; margin-bottom: 1rem;">
                        <button type="button" id="openForgotWindowBtn" class="btn-secondary" style="padding: 0.45rem 0.9rem; font-size: 0.9rem;">
                            Forgot email.
                        </button>
                    </div>

                    <button type="submit" class="btn-primary" style="width: 100%;">Login</button>
                </form>

                <p style="margin-top: 1rem; text-align: center;">Don't have an account? <a href="signup.php">Sign up here</a></p>
            </div>

            <div id="forgotWindowBox" style="display: <?= $show_forgot_window ? 'block' : 'none' ?>;">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; margin-bottom: 1rem;">
                    <h2 style="margin: 0; color: var(--primary); font-size: 1.35rem;">Account &amp; Password Recovery</h2>
                    <button type="button" id="backToLoginBtn" class="btn-secondary" style="padding: 0.4rem 0.8rem; font-size: 0.85rem;">
                        Back to Login
                    </button>
                </div>

                <?php if ($recovery_error): ?>
                    <div class="alert alert-error"><?= htmlspecialchars($recovery_error) ?></div>
                <?php endif; ?>

                <?php if ($recovery_message): ?>
                    <div class="alert alert-success"><?= htmlspecialchars($recovery_message) ?></div>
                <?php endif; ?>

                <form method="POST" action="login.php" style="margin-bottom: 1.25rem; padding-bottom: 1.25rem; border-bottom: 1px solid #e2e8f0;">
                    <input type="hidden" name="action" value="forgot_email">
                    <div class="form-group">
                        <label for="recovery_identifier">Email or Phone Number</label>
                        <input type="text" name="recovery_identifier" id="recovery_identifier" placeholder="Enter your email or +256..." value="<?= htmlspecialchars($prefill_identifier) ?>" required>
                    </div>
                    <button type="submit" class="btn-secondary" style="width: 100%;">Find Account</button>
                </form>

                <form method="POST" action="login.php">
                    <input type="hidden" name="action" value="reset_password">
                    <div class="form-group">
                        <label for="reset_identifier">Registered Email or Phone Number</label>
                        <input type="text" name="recovery_identifier" id="reset_identifier" placeholder="Enter your email or +256..." value="<?= htmlspecialchars($prefill_identifier) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="new_password">New Password</label>
                        <div class="password-wrapper">
                            <input type="password" name="new_password" id="new_password" placeholder="Show password" required>
                            <button type="button" class="toggle-password" data-target="new_password" aria-label="Show or hide password" aria-pressed="false">
                                &#128065;
                            </button>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="confirm_new_password">Confirm New Password</label>
                        <div class="password-wrapper">
                            <input type="password" name="confirm_new_password" id="confirm_new_password" placeholder="Show password" required>
                            <button type="button" class="toggle-password" data-target="confirm_new_password" aria-label="Show or hide password" aria-pressed="false">
                                &#128065;
                            </button>
                        </div>
                    </div>
                    <button type="submit" class="btn-primary" style="width: 100%;">Update Password</button>
                </form>
            </div>
        </div>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const loginBoxView = document.getElementById('loginBoxView');
    const forgotWindowBox = document.getElementById('forgotWindowBox');
    const openForgotBtn = document.getElementById('openForgotWindowBtn');
    const backToLoginBtn = document.getElementById('backToLoginBtn');

    if (openForgotBtn && backToLoginBtn && loginBoxView && forgotWindowBox) {
        openForgotBtn.addEventListener('click', () => {
            loginBoxView.style.display = 'none';
            forgotWindowBox.style.display = 'block';
            const recoveryInput = document.getElementById('recovery_identifier');
            if (recoveryInput) recoveryInput.focus();
        });

        backToLoginBtn.addEventListener('click', () => {
            forgotWindowBox.style.display = 'none';
            loginBoxView.style.display = 'block';
            const loginEmail = document.getElementById('email');
            if (loginEmail) loginEmail.focus();
        });
    }

    const toggleButtons = document.querySelectorAll('.toggle-password');
    toggleButtons.forEach(btn => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-target');
            const input = document.getElementById(targetId);
            if (input) {
                const isHidden = input.type === 'password';
                input.type = isHidden ? 'text' : 'password';
                btn.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
                btn.innerHTML = isHidden ? '&#128584;' : '&#128065;';
            }
        });
    });
});
</script>

<?php include 'includes/footer.php'; ?>