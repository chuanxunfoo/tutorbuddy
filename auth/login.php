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
    <title>Login | TutorBuddy</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root {
            --primary: #2563eb;
            --dark: #0f172a;
            --bg: #f8fafc;
            --text-main: #1e293b;
            --text-muted: #64748b;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg);
            background-image: 
                radial-gradient(at 0% 0%, hsla(217, 100%, 95%, 1) 0, transparent 50%), 
                radial-gradient(at 100% 100%, hsla(217, 100%, 90%, 1) 0, transparent 50%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .login-card {
            background: white;
            padding: 40px;
            border-radius: 24px;
            width: 100%;
            max-width: 400px;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            text-align: center;
        }

        .logo { font-size: 1.6rem; font-weight: 800; color: var(--dark); margin-bottom: 8px; letter-spacing: -1px; }
        .logo span { color: var(--primary); }
        .subtitle { color: var(--text-muted); font-size: 0.9rem; margin-bottom: 35px; font-weight: 500; }

        .alert { 
            background: #fee2e2; color: #dc2626; padding: 12px; border-radius: 14px; 
            font-size: 0.85rem; font-weight: 600; margin-bottom: 25px; text-align: left;
            display: flex; align-items: center; gap: 10px; border: 1px solid #fecaca;
        }

        .form-group { margin-bottom: 22px; text-align: left; }
        .form-group label { display: block; font-size: 0.7rem; font-weight: 800; text-transform: uppercase; color: var(--text-muted); margin-bottom: 8px; letter-spacing: 0.5px; }

        .input-wrapper { position: relative; display: flex; align-items: center; }
        .input-wrapper i.field-icon { position: absolute; left: 16px; color: #94a3b8; font-size: 1rem; }
        
        input { 
            width: 100%; padding: 13px 45px 13px 46px; border-radius: 14px; 
            border: 1.5px solid #e2e8f0; font-family: inherit; font-size: 0.95rem; 
            outline: none; transition: all 0.2s ease; background: #fcfdfe;
        }
        input:focus { border-color: var(--primary); background: #fff; box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1); }

        .eye-btn {
            position: absolute; right: 16px; background: none; border: none; 
            color: #94a3b8; cursor: pointer; padding: 0; display: flex; 
            align-items: center; justify-content: center; z-index: 10;
        }
        .eye-btn:hover { color: var(--primary); }

        .btn-login { 
            width: 100%; padding: 15px; background: var(--dark); color: white; 
            border: none; border-radius: 14px; font-weight: 700; cursor: pointer; 
            transition: all 0.2s; margin-top: 10px; font-size: 1rem;
        }
        .btn-login:hover { background: #000; transform: translateY(-1px); box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1); }

        .footer-text { margin-top: 30px; font-size: 0.85rem; color: var(--text-muted); font-weight: 500; }
        .footer-text a { color: var(--primary); text-decoration: none; font-weight: 700; }
        .footer-text a:hover { text-decoration: underline; }
    </style>
</head>
<body>

<div class="login-card">
    <div class="logo">Tutor<span>Buddy</span></div>
    <p class="subtitle">Welcome back! Please login.</p>

    <?php if ($error): ?>
        <div class="alert"><i class="fa-solid fa-circle-exclamation"></i> <?php echo $error; ?></div>
    <?php endif; ?>

    <form method="POST" action="">
        <div class="form-group">
            <label>Email Address</label>
            <div class="input-wrapper">
                <i class="fa-solid fa-envelope field-icon"></i>
                <input type="text" name="email" placeholder="name@imail.sunway.edu.my" required autocomplete="username">
            </div>
        </div>

        <div class="form-group">
            <label>Password</label>
            <div class="input-wrapper">
                <i class="fa-solid fa-lock field-icon"></i>
                <input type="password" name="password" id="passwordField" placeholder="••••••••" required>
                <button type="button" id="togglePassword" class="eye-btn">
                    <i class="fa-solid fa-eye" id="eyeIcon"></i>
                </button>
            </div>
        </div>

        <button type="submit" name="login" class="btn-login">Sign In</button>
    </form>

    <div class="footer-text">
        <a href="forgot_password.php" style="display: block; margin-bottom: 15px; font-weight: 600; font-size: 0.8rem;">Forgot your password?</a>
        Don't have an account? <a href="register.php">Sign up</a>
    </div>
</div>

<script>
    const togglePassword = document.querySelector('#togglePassword');
    const password = document.querySelector('#passwordField');

    togglePassword.addEventListener('click', function () {
        const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
        password.setAttribute('type', type);
        
        const icon = this.querySelector('i');
        icon.classList.toggle('fa-eye');
        icon.classList.toggle('fa-eye-slash');
    });
</script>

</body>
</html>