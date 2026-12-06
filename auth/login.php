<?php
session_start();
include("../config/db.php");

$error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['login'])) {
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    if (empty($email) || empty($password)) {
        $error = "Please fill in all fields.";
    } else {
        // MD5 hashing to match your database standard
        $hashed_password = md5($password);

        // Fetching 'is_approved' from the database
        $stmt = $conn->prepare("SELECT user_id, full_name, role, password, is_approved FROM users WHERE email = ? LIMIT 1");
        
        if (!$stmt) {
            die("MySQL Prepare Error: " . $conn->error);
        }

        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();
        
        // Binding the new 'is_approved' variable
        $stmt->bind_result($db_id, $db_name, $db_role, $db_pass, $db_is_approved);

        if ($stmt->fetch()) {
            if ($hashed_password === $db_pass) {
                // Close statement to free up resources
                $stmt->close();

                // --- MULTI-ROLE SESSION BUCKETS ---
                $_SESSION['user_id'] = $db_id;
                $_SESSION['full_name'] = $db_name;
                $_SESSION['role'] = $db_role;

                // --- BULLETPROOF APPROVAL CHECK LOGIC ---
                // Admins bypass the check entirely.
                if ($db_role === 'admin') {
                    header("Location: ../dashboard/admin_dashboard.php");
                    exit();
                }

                // If they are NOT an admin, explicitly check if is_approved is exactly 1.
                // Using (int) forces any string "1", "0", or NULL to become an integer.
                if ((int)$db_is_approved === 1) {
                    // They are approved, send to correct dashboard
                    if ($db_role === 'tutor') {
                        $_SESSION['tutor_id'] = $db_id;
                        header("Location: ../dashboard/tutor_dashboard.php");
                    } else {
                        $_SESSION['tutee_id'] = $db_id;
                        header("Location: ../dashboard/tutee_dashboard.php");
                    }
                    exit();
                } else {
                    // They are NOT approved (it is 0, 2, NULL, or anything else)
                    header("Location: application_status.php");
                    exit();
                }
                
            } else {
                $error = "Invalid email or password.";
            }
        } else {
            $error = "No account found with that email.";
        }
        $stmt->close();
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
        .tb-field .input-wrap { position: relative; }
        .tb-field .input-wrap i.lead { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #8aa399; }
        .tb-field .input-wrap input { padding-left: 2.5rem; padding-right: 2.6rem; }
        .tb-field .eye {
            position: absolute; right: 12px; top: 50%; transform: translateY(-50%);
            border: 0; background: transparent; color: #8aa399; cursor: pointer;
        }
        .tb-auth-card .tb-btn-primary { width: 100%; margin-top: 0.35rem; }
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

            <?php if ($error): ?>
                <div class="tb-alert"><i class="fa-solid fa-circle-exclamation"></i> <?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="tb-field">
                    <label for="email">Email</label>
                    <div class="input-wrap">
                        <i class="fa-solid fa-envelope lead"></i>
                        <input id="email" type="text" name="email" placeholder="name@imail.sunway.edu.my" required autocomplete="username">
                    </div>
                </div>
                <div class="tb-field">
                    <label for="passwordField">Password</label>
                    <div class="input-wrap">
                        <i class="fa-solid fa-lock lead"></i>
                        <input type="password" name="password" id="passwordField" placeholder="••••••••" required>
                        <button type="button" id="togglePassword" class="eye" aria-label="Show password">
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
<script>
    document.getElementById('togglePassword').addEventListener('click', function () {
        const field = document.getElementById('passwordField');
        const show = field.getAttribute('type') === 'password';
        field.setAttribute('type', show ? 'text' : 'password');
        this.querySelector('i').classList.toggle('fa-eye');
        this.querySelector('i').classList.toggle('fa-eye-slash');
    });
</script>
</body>
</html>
