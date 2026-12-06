<?php
session_start();
include("../config/db.php");

/* =========================
   SECURITY CHECK
========================= */
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'tutor') {
    header("Location: ../auth/login.php");
    exit();
}

$tutor_id = (int) $_SESSION['user_id'];

/* =========================
   HANDLE ACCEPT / REJECT
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action     = isset($_POST['action']) ? $_POST['action'] : '';
    $request_id = isset($_POST['request_id']) ? (int) $_POST['request_id'] : 0;

    if ($action === 'accept') {

        $stmtFetch = $conn->prepare("
            SELECT tutee_id, subject 
            FROM tutor_requests 
            WHERE request_id = ?
        ");
        $stmtFetch->bind_param("i", $request_id);
        $stmtFetch->execute();
        $stmtFetch->bind_result($tutee_id, $subject);
        $stmtFetch->fetch();
        $stmtFetch->close();

        $stmt = $conn->prepare("
            UPDATE tutor_requests
            SET status = 'accepted', tutor_id = ?
            WHERE request_id = ?
        ");
        $stmt->bind_param("ii", $tutor_id, $request_id);
        $stmt->execute();
        $stmt->close();

        header("Location: tutor_schedule_session.php?tutee_id=$tutee_id&subject=" . urlencode($subject));
        exit();
    }

    if ($action === 'reject') {

        $stmt = $conn->prepare("
            UPDATE tutor_requests
            SET status = 'rejected'
            WHERE request_id = ?
        ");
        $stmt->bind_param("i", $request_id);
        $stmt->execute();
        $stmt->close();

        header("Location: tutor_requests.php");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Tutor Requests | TutorBuddy</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">

<style>
body { margin:0; font-family:'Poppins',sans-serif; background:#f4f6f8; }
.wrapper { display:flex; min-height:100vh; }
.sidebar{width:250px;background:#8B0000;color:#fff;padding:20px;position:relative}
.sidebar.collapsed{width:70px}
.toggle-btn{position:absolute;top:15px;right:-15px;background:#8B0000;width:30px;height:30px;border-radius:50%;display:flex;align-items:center;justify-content:center;cursor:pointer}
.brand{text-align:center;font-size:22px;font-weight:700;margin-bottom:30px}
.menu a{display:flex;gap:12px;padding:10px;color:#fff;text-decoration:none;border-radius:6px;margin-bottom:10px}
.menu a:hover{background:#a30000}
.sidebar.collapsed .text{display:none}
.main { flex:1; padding:30px; }
.page-title { font-size:28px; color:#8B0000; font-weight:700; margin-bottom:8px; }
.subtitle { background:#ffe6e6; padding:15px; border-radius:12px; margin-bottom:25px; font-weight:500; }
.requests-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(320px, 1fr)); gap:20px; }
.request-card { background:#fff; padding:25px; border-radius:14px; box-shadow:0 10px 25px rgba(0,0,0,0.1); }
.subject-badge { display:inline-block; padding:6px 14px; border-radius:20px; background:#8B0000; color:#fff; font-size:13px; font-weight:600; margin-bottom:12px; }
.learning-goals { background:#f9f9f9; padding:12px; border-radius:10px; margin:12px 0; font-size:14px; }
.actions { display:flex; gap:12px; margin-top:18px; }
.actions button { flex:1; padding:12px; border:none; border-radius:25px; font-weight:600; cursor:pointer; }
.accept { background:#28a745; color:white; }
.reject { background:#f1f1f1; color:#555; }
.empty { text-align:center; font-style:italic; color:#777; margin-top:40px; }
</style>
</head>

<body>
<div class="wrapper">

<!-- SIDEBAR -->
<div class="sidebar" id="sidebar">
    <div class="toggle-btn" onclick="toggleSidebar()" id="toggleIcon">◀</div>
    <div class="brand">👨‍🏫 Tutor</div>
    <div class="menu">
        <a href="tutor_dashboard.php">🏠 <span class="text">Home</span></a>
        <a href="tutor_guidelines.php">📖 <span class="text">Guidelines</span></a>
        <a href="tutor_my_schedule.php">🗓️ <span class="text">My Schedule</span></a>
        <a href="tutor_requests.php">📩 <span class="text">Requests</span></a>
        <a href="tutor_evaluation.php">⭐ <span class="text">Evaluation</span></a>
        <a href="tutor_rewards.php">🏆 <span class="text">Rewards</span></a>
        <a href="tutor_profile.php">👤 <span class="text">Profile</span></a>
        <a href="../auth/logout.php">🚪 <span class="text">Logout</span></a>
    </div>
</div>

<!-- MAIN -->
<div class="main">
<div class="page-title">📥 Tutoring Requests</div>
<div class="subtitle">
    These requests match your registered subjects. Accept to schedule a session or reject if unavailable.
</div>

<div class="requests-grid">

<?php
$stmt = $conn->prepare("
    SELECT 
        tr.request_id,
        tr.subject,
        tr.learning_goals,
        tr.created_at,
        u.full_name
    FROM tutor_requests tr
    JOIN users u ON tr.tutee_id = u.user_id
    JOIN tutor_subjects ts ON ts.subject = tr.subject
    WHERE ts.tutor_id = ?
      AND tr.status = 'pending'
      AND tr.learning_goals IS NOT NULL
      AND tr.learning_goals != ''
    ORDER BY tr.created_at ASC
");

$stmt->bind_param("i", $tutor_id);
$stmt->execute();
$stmt->bind_result(
    $request_id,
    $subject,
    $learning_goals,
    $created_at,
    $tutee_name
);

$found = false;

while ($stmt->fetch()):
$found = true;
?>

<div class="request-card">
    <span class="subject-badge"><?php echo htmlspecialchars($subject); ?></span>

    <div class="learning-goals">
        <strong>Learning Goals:</strong><br>
        <?php echo nl2br(htmlspecialchars($learning_goals)); ?>
    </div>

    <p><strong>Tutee:</strong> <?php echo htmlspecialchars($tutee_name); ?></p>
    <p><strong>Requested on:</strong> <?php echo date("d M Y", strtotime($created_at)); ?></p>

    <div class="actions">
        <form method="post">
            <input type="hidden" name="request_id" value="<?php echo $request_id; ?>">
            <button class="accept" name="action" value="accept">Accept & Schedule</button>
        </form>
        <form method="post">
            <input type="hidden" name="request_id" value="<?php echo $request_id; ?>">
            <button class="reject" name="action" value="reject">Reject</button>
        </form>
    </div>
</div>

<?php endwhile; $stmt->close(); ?>

</div>

<?php if (!$found): ?>
<p class="empty">No matching tutoring requests at the moment 🌱</p>
<?php endif; ?>

</div>
</div>

<script>
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const icon = document.getElementById('toggleIcon');
    sidebar.classList.toggle('collapsed');
    icon.textContent = sidebar.classList.contains('collapsed') ? '▶' : '◀';
}
</script>

</body>
</html>
