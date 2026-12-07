<?php
session_start();
include("../config/db.php");

$error = "";
$registered = isset($_GET['registered']) && $_GET['registered'] === 'success';

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['login'])) {
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    if (empty($email) || empty($password)) {
        $error = "Please fill in all fields.";
    } else {
        try {
            $stmt = $conn->prepare("SELECT user_id, full_name, role, password, is_approved FROM users WHERE email = ? LIMIT 1");
            if (!$stmt) {
                tb_bootstrap_schema_if_needed($conn);
                $stmt = $conn->prepare("SELECT user_id, full_name, role, password, is_approved FROM users WHERE email = ? LIMIT 1");
            }
            if (!$stmt) {
                throw new Exception("Database not ready");
            }

            $stmt->bind_param("s", $email);
            $stmt->execute();
            $stmt->store_result();
            $stmt->bind_result($db_id, $db_name, $db_role, $db_pass, $db_is_approved);

            if ($stmt->fetch()) {
                if (tb_password_verify($password, $db_pass)) {
                    $stmt->close();
                    tb_password_upgrade_if_needed($conn, $db_id, $password, $db_pass);
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $db_id;
                    $_SESSION['full_name'] = $db_name;
                    $_SESSION['role'] = $db_role;

                    if ($db_role === 'admin') {
                        header("Location: ../dashboard/admin_dashboard.php");
                        exit();
                    }

                    if ((int)$db_is_approved === 1) {
                        if ($db_role === 'tutor') {
                            $_SESSION['tutor_id'] = $db_id;
                            header("Location: ../dashboard/tutor_dashboard.php");
                        } else {
                            $_SESSION['tutee_id'] = $db_id;
                            header("Location: ../dashboard/tutee_dashboard.php");
                        }
                        exit();
                    }

                    header("Location: application_status.php");
                    exit();
                }
                $error = "Invalid email or password.";
            } else {
                $error = "No account found with that email.";
            }
            $stmt->close();
        } catch (Throwable $e) {
            tb_bootstrap_schema_if_needed($conn);
            $error = "Database was resetting. Please try signing in again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign in | TutorBuddy</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/app.css">
    <style>
      .tb-auth-card .tb-btn-primary { width: 100%; margin-top: 0.35rem; }
      .tb-success {
        background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0;
        border-radius: 12px; padding: 0.75rem 0.9rem; margin-bottom: 1rem; font-size: 0.92rem;
      }
    </style>
</head>
<body>
<div class="tb-auth">
    <aside class="tb-auth-visual">
        <a class="tb-brand" href="../index.php">Tutor<span>Buddy</span></a>
        <div>
            <h2>Sign in and pick up where your schedule left off.</h2>
            <p>Requests, sessions, and statuses stay synced for tutors, tutees, and admins.</p>
        </div>
        <p style="opacity:.7;font-size:.85rem;">Campus peer tutoring · conflict-safe booking</p>
    </aside>

    <main class="tb-auth-panel">
        <div class="tb-auth-card">
            <h1>Welcome back</h1>
            <p class="sub">Use your TutorBuddy email to continue.</p>

            <?php if ($registered): ?>
                <div class="tb-success">Account created. Sign in after an admin approves you.</div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="tb-alert"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="tb-field">
                    <label for="email">Email</label>
                    <input id="email" type="text" name="email" placeholder="e.g. name@imail.sunway.edu.my or tutorbuddy@admin" required autocomplete="username">
                    <span class="tb-hint">Campus email for students · admin uses tutorbuddy@admin</span>
                </div>
                <div class="tb-field">
                    <label for="passwordField">Password</label>
                    <div class="tb-pw" data-tb-password>
                        <input type="password" name="password" id="passwordField" placeholder="Enter your password" required>
                        <button type="button" class="tb-pw-toggle" data-tb-toggle aria-label="Show password" aria-pressed="false">
                            <i class="fa-solid fa-eye"></i>
                        </button>
                    </div>
                </div>
                <button type="submit" name="login" class="tb-btn tb-btn-primary">Sign in</button>
            </form>

            <div class="tb-auth-links">
                <a href="forgot_password.php">Forgot password?</a><br><br>
                New here? <a href="register.php">Create an account</a>
            </div>
        </div>
    </main>
</div>
<script src="../assets/js/forms.js"></script>
</body>
</html>
