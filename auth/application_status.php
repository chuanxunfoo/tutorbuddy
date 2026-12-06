<?php
session_start();
include("../config/db.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$stmt = $conn->prepare("SELECT full_name, is_approved, role FROM users WHERE user_id = ?");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$stmt->bind_result($name, $isApproved, $role);
$stmt->fetch();
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Application Status | TutorBuddy</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    
    <style>
        :root {
            --primary: #10b981; /* Emerald */
            --dark: #1e293b;
            --bg: #f8fafc;
            --text-main: #334155;
            --text-muted: #64748b;
            --pending: #f59e0b;
            --rejected: #e11d48;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg);
            background-image: 
                radial-gradient(at 0% 0%, hsla(161, 64%, 90%, 1) 0, transparent 50%), 
                radial-gradient(at 100% 100%, hsla(217, 32%, 90%, 1) 0, transparent 50%);
            height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            color: var(--text-main);
        }

        .container {
            width: 100%;
            max-width: 480px;
            padding: 20px;
        }

        .status-card {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(12px);
            padding: 50px 40px;
            border-radius: 32px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.4);
            text-align: center;
        }

        .icon-wrapper {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            margin: 0 auto 25px;
        }

        /* Dynamic Status Colors */
        .status-pending .icon-wrapper { background: #fffbeb; color: var(--pending); }
        .status-approved .icon-wrapper { background: #f0fdf4; color: var(--primary); }
        .status-rejected .icon-wrapper { background: #fff1f2; color: var(--rejected); }

        h1 {
            font-size: 1.5rem;
            font-weight: 800;
            color: var(--dark);
            margin-bottom: 12px;
            letter-spacing: -0.025em;
        }

        .status-badge {
            display: inline-block;
            padding: 6px 16px;
            border-radius: 100px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 20px;
        }

        .status-pending .status-badge { background: #fef3c7; color: #92400e; }
        .status-approved .status-badge { background: #dcfce7; color: #15803d; }
        .status-rejected .status-badge { background: #fee2e2; color: #991b1b; }

        p {
            color: var(--text-muted);
            line-height: 1.6;
            font-size: 0.95rem;
            margin-bottom: 35px;
        }

        .actions {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .btn {
            padding: 14px 24px;
            border-radius: 12px;
            text-decoration: none;
            font-weight: 700;
            font-size: 0.9rem;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .btn-primary {
            background: var(--dark);
            color: white;
        }

        .btn-primary:hover {
            background: #000;
            transform: translateY(-2px);
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
        }

        .btn-secondary {
            background: white;
            color: var(--text-main);
            border: 1.5px solid #e2e8f0;
        }

        .btn-secondary:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
        }
    </style>
</head>
<body>

<div class="container">
    <?php 
        $statusClass = "status-pending";
        $icon = "fa-hourglass-half";
        if ((int)$isApproved === 1) { $statusClass = "status-approved"; $icon = "fa-circle-check"; }
        elseif ((int)$isApproved === 2) { $statusClass = "status-rejected"; $icon = "fa-circle-xmark"; }
    ?>

    <div class="status-card <?php echo $statusClass; ?>">
        <div class="icon-wrapper">
            <i class="fa-solid <?php echo $icon; ?>"></i>
        </div>
        
        <h1>Hi, <?php echo htmlspecialchars($name); ?> 👋</h1>

        <?php if ((int)$isApproved === 0): ?>
            <span class="status-badge">Under Review</span>
            <p>Your application is currently being reviewed by our administration team. You will receive access to the platform shortly.</p>

        <?php elseif ((int)$isApproved === 2): ?>
            <span class="status-badge">Not Approved</span>
            <p>We regret to inform you that your application was not approved at this time. Please contact support if you believe this is an error.</p>

        <?php else: ?>
            <span class="status-badge">Account Active</span>
            <p>Congratulations! Your account has been verified. You can now access your personalized dashboard.</p>
            <div class="actions" style="margin-bottom: 12px;">
                <a class="btn btn-primary" href="../dashboard/<?php echo $role; ?>_dashboard.php">
                    <i class="fa-solid fa-gauge-high"></i> Enter Dashboard
                </a>
            </div>
        <?php endif; ?>

        <div class="actions">
            <a class="btn btn-secondary" href="logout.php">
                <i class="fa-solid fa-lock"></i> Back to Login
            </a>
            <a class="btn btn-secondary" href="../index.php">
                <i class="fa-solid fa-house"></i> Home
            </a>
        </div>
    </div>
</div>

</body>
</html>