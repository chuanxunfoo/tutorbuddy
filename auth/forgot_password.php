<?php
session_start();
include("../config/db.php");

$error = "";
$success = "";

if (isset($_POST['reset_password'])) {
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $phone_in = isset($_POST['phone']) ? preg_replace('/\D+/', '', $_POST['phone']) : '';
    $new_password = isset($_POST['new_password']) ? $_POST['new_password'] : '';
    $confirm_password = isset($_POST['confirm_password']) ? $_POST['confirm_password'] : '';

    if ($new_password !== $confirm_password) {
        $error = "Passwords do not match.";
    } elseif (strlen($new_password) < 8) {
        $error = "Password must be at least 8 characters.";
    } else {
        // Student accounts only: must match registered email AND phone. Admin resets are done by admin.
        $stmt = $conn->prepare("SELECT user_id, role, phone FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->bind_result($reset_uid, $reset_role, $reset_phone);
        $found = $stmt->fetch();
        $stmt->close();

        $phone_db = preg_replace('/\D+/', '', (string)($found ? $reset_phone : ''));
        $verified = $found
            && $reset_role !== 'admin'
            && $phone_db !== ''
            && $phone_in !== ''
            && hash_equals($phone_db, $phone_in);

        if ($verified) {
            $hashed = tb_password_hash($new_password);
            $update = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ?");
            $update->bind_param("si", $hashed, $reset_uid);
            if ($update->execute()) {
                header("Location: login.php?reset=success");
                exit();
            }
            $error = "Failed to update password. Try again.";
            $update->close();
        } else {
            // Same message for every failure so emails cannot be probed
            $error = "Could not verify those details. Check your email and registered phone number, or ask your lecturer/admin.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password | TutorBuddy</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    
    <style>
        :root {
            --primary: #10b981; 
            --dark: #1e293b;
            --bg: #f8fafc;
            --text-main: #334155;
            --text-muted: #64748b;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg);
            background-image: 
                radial-gradient(at 0% 0%, hsla(161, 64%, 90%, 1) 0, transparent 50%), 
                radial-gradient(at 100% 100%, hsla(217, 32%, 90%, 1) 0, transparent 50%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            color: var(--text-main);
            padding: 20px;
        }

        .container { width: 100%; max-width: 400px; }

        .card {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(12px);
            padding: 40px;
            border-radius: 24px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.4);
            text-align: center;
        }

        .icon-circle {
            width: 60px; height: 60px;
            background: rgba(16, 185, 129, 0.1);
            color: var(--primary);
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.5rem; margin: 0 auto 20px;
        }

        h1 { font-size: 1.5rem; font-weight: 800; color: var(--dark); margin-bottom: 10px; letter-spacing: -0.025em; }
        p { font-size: 0.9rem; color: var(--text-muted); margin-bottom: 30px; line-height: 1.5; }

        .alert { padding: 12px; border-radius: 12px; font-size: 0.85rem; font-weight: 600; margin-bottom: 20px; text-align: left; color: #be123c; background: #fff1f2; border: 1px solid #fecdd3; }

        .form-group { margin-bottom: 18px; text-align: left; }
        .form-group label { display: block; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 6px; color: var(--text-muted); }

        .input-wrapper { position: relative; }
        .input-wrapper i.field-icon { position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: var(--text-muted); font-size: 0.9rem; }

        input { width: 100%; padding: 12px 45px 12px 44px; border-radius: 12px; border: 1.5px solid #e2e8f0; background: white; font-size: 0.95rem; outline: none; transition: 0.2s; }
        input:focus { border-color: var(--primary); box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.1); }

        /* Eye Button Styles */
        .eye-btn {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--text-muted);
            cursor: pointer;
            padding: 4px;
            font-size: 1rem;
            z-index: 10;
        }

        .btn { width: 100%; padding: 14px; background: var(--dark); color: white; font-size: 0.95rem; font-weight: 700; border: none; border-radius: 12px; cursor: pointer; transition: all 0.2s; margin-top: 10px; }
        .btn:hover { background: #000; transform: translateY(-1px); box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1); }

        .footer-link { margin-top: 24px; font-size: 0.85rem; color: var(--text-muted); font-weight: 500; }
        .footer-link a { color: var(--primary); text-decoration: none; font-weight: 700; }
    </style>
</head>
<body>

<div class="container">
    <div class="card">
        <div class="icon-circle">
            <i class="fa-solid fa-shield-halved"></i>
        </div>
        <h1>Reset Password</h1>
        <p>Confirm your email and registered phone number to set a new password.</p>

        <?php if ($error): ?>
            <div class="alert"><i class="fa-solid fa-circle-exclamation"></i> <?php echo $error; ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="form-group">
                <label>Registered Email</label>
                <div class="input-wrapper">
                    <i class="fa-solid fa-envelope field-icon"></i>
                    <input type="email" name="email" placeholder="name@imail.sunway.edu.my" required>
                </div>
            </div>

            <div class="form-group">
                <label>Registered Phone Number</label>
                <div class="input-wrapper">
                    <i class="fa-solid fa-phone field-icon"></i>
                    <input type="tel" name="phone" placeholder="Phone used at registration" required>
                </div>
            </div>

            <div class="form-group">
                <label>New Password</label>
                <div class="input-wrapper">
                    <i class="fa-solid fa-lock field-icon"></i>
                    <input type="password" id="new_password" name="new_password" placeholder="••••••••" required>
                    <button type="button" class="eye-btn" onclick="togglePassword('new_password', 'eye1')">
                        <i class="fa-solid fa-eye" id="eye1"></i>
                    </button>
                </div>
            </div>

            <div class="form-group">
                <label>Confirm Password</label>
                <div class="input-wrapper">
                    <i class="fa-solid fa-check-double field-icon"></i>
                    <input type="password" id="confirm_password" name="confirm_password" placeholder="••••••••" required>
                    <button type="button" class="eye-btn" onclick="togglePassword('confirm_password', 'eye2')">
                        <i class="fa-solid fa-eye" id="eye2"></i>
                    </button>
                </div>
            </div>

            <button type="submit" name="reset_password" class="btn">Update Password</button>
        </form>

        <p class="footer-link">
            Nevermind? <a href="login.php">Back to login</a>
        </p>
    </div>
</div>

<script>
function togglePassword(inputId, eyeId) {
    const pwd = document.getElementById(inputId);
    const icon = document.getElementById(eyeId);
    
    if (pwd.type === 'password') {
        pwd.type = 'text';
        icon.classList.replace('fa-eye', 'fa-eye-slash');
    } else {
        pwd.type = 'password';
        icon.classList.replace('fa-eye-slash', 'fa-eye');
    }
}
</script>

</body>
</html>