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

$status = 'pending';
if ((int)$isApproved === 1) $status = 'approved';
elseif ((int)$isApproved === 2) $status = 'rejected';

$dash = '../dashboard/' . ($role === 'tutor' ? 'tutor_dashboard.php' : ($role === 'admin' ? 'admin_dashboard.php' : 'tutee_dashboard.php'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Application status | TutorBuddy</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/app.css">
</head>
<body>
<div class="tb-auth">
    <aside class="tb-auth-visual">
        <a class="tb-brand" href="../index.php">Tutor<span>Buddy</span></a>
        <div>
            <h2>Your application is in review.</h2>
            <p>Admins approve tutors and tutees before booking opens. You’ll land on your dashboard once approved.</p>
        </div>
        <p style="opacity:.7;font-size:.85rem;">Campus peer tutoring · secure onboarding</p>
    </aside>
    <main class="tb-auth-panel">
        <div class="tb-auth-card" style="text-align:center;">
            <?php if ($status === 'pending'): ?>
                <div style="width:72px;height:72px;border-radius:50%;margin:0 auto 1rem;display:grid;place-items:center;background:#fff7ed;color:#b45309;font-size:1.6rem;">
                    <i class="fa-solid fa-hourglass-half"></i>
                </div>
                <h1>Under review</h1>
                <p class="sub">Hi <?php echo htmlspecialchars($name); ?>. Your <?php echo htmlspecialchars($role); ?> application is waiting for admin approval.</p>
                <span class="tb-badge tb-badge-pending">Pending</span>
            <?php elseif ($status === 'rejected'): ?>
                <div style="width:72px;height:72px;border-radius:50%;margin:0 auto 1rem;display:grid;place-items:center;background:#fef2f2;color:#b91c1c;font-size:1.6rem;">
                    <i class="fa-solid fa-circle-xmark"></i>
                </div>
                <h1>Not approved</h1>
                <p class="sub">Hi <?php echo htmlspecialchars($name); ?>. Please contact your lecturer / admin for next steps.</p>
                <span class="tb-badge tb-badge-rejected">Rejected</span>
            <?php else: ?>
                <div style="width:72px;height:72px;border-radius:50%;margin:0 auto 1rem;display:grid;place-items:center;background:#ecfdf5;color:#047857;font-size:1.6rem;">
                    <i class="fa-solid fa-circle-check"></i>
                </div>
                <h1>You're approved</h1>
                <p class="sub">Welcome, <?php echo htmlspecialchars($name); ?>. Your account is active.</p>
                <a class="tb-btn tb-btn-primary" style="width:100%;margin-top:1rem;" href="<?php echo htmlspecialchars($dash); ?>">Open dashboard</a>
            <?php endif; ?>

            <div class="tb-auth-links" style="display:flex;gap:1rem;justify-content:center;flex-wrap:wrap;">
                <a href="logout.php">Sign out</a>
                <a href="../index.php">Home</a>
            </div>
        </div>
    </main>
</div>
</body>
</html>
