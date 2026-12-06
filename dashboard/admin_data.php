<?php
session_start();
include("../config/db.php");
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/sheets_sync.php';

tb_require_admin();

$message = '';
$sync_enabled = tb_sheets_enabled();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['push_snapshot'])) {
    if (!$sync_enabled) {
        $message = 'Spreadsheet sync is off. Set SHEETS_WEBHOOK_URL and SHEETS_SYNC_ENABLED=true in .env first.';
    } else {
        $users = $conn->query("SELECT user_id, full_name, email, role, program, semester, is_approved FROM users ORDER BY user_id");
        while ($u = $users->fetch_assoc()) {
            tb_sheets_log_user('snapshot', $u);
        }
        $reqs = $conn->query("SELECT request_id, tutee_id, tutor_id, subject, preferred_date, preferred_start, preferred_end, status, session_type FROM tutor_requests ORDER BY request_id");
        while ($r = $reqs->fetch_assoc()) {
            tb_sheets_log_request('snapshot', $r);
        }
        $sess = $conn->query("SELECT session_id, group_id, tutor_id, tutee_id, subject, session_date, start_time, end_time, venue, status FROM tutor_sessions ORDER BY session_id");
        while ($s = $sess->fetch_assoc()) {
            tb_sheets_log_session('snapshot', $s);
        }
        $message = 'Snapshot pushed to your private Google Sheet. Students cannot access this data.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Control | TutorBuddy Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background:#f8fafc; margin:0; color:#0f172a; }
        .wrap { max-width: 820px; margin: 40px auto; padding: 0 20px; }
        .card { background:#fff; border:1px solid #e2e8f0; border-radius:20px; padding:32px; box-shadow:0 10px 25px rgba(15,23,42,.05); }
        h1 { margin:0 0 8px; font-size:1.8rem; }
        p { color:#64748b; line-height:1.6; }
        .ok { background:#ecfdf5; color:#065f46; padding:12px 16px; border-radius:12px; margin:16px 0; font-weight:600; }
        .btn { display:inline-block; margin-top:12px; background:#0f172a; color:#fff; border:0; padding:14px 22px; border-radius:12px; font-weight:700; cursor:pointer; }
        .btn:hover { background:#1e293b; }
        a { color:#2563eb; font-weight:600; text-decoration:none; }
        ul { color:#334155; line-height:1.7; }
        .pill { display:inline-block; padding:4px 10px; border-radius:999px; font-size:.75rem; font-weight:800; background:<?php echo $sync_enabled ? '#dcfce7' : '#fee2e2'; ?>; color:<?php echo $sync_enabled ? '#166534' : '#991b1b'; ?>; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <h1>Admin Data Control</h1>
        <p>Only the admin account can open this page. Students never see MySQL, phpMyAdmin, or your Google Sheet.</p>
        <p>Spreadsheet sync status: <span class="pill"><?php echo $sync_enabled ? 'ON' : 'OFF'; ?></span></p>
        <?php if ($message): ?><div class="ok"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>

        <h3>What is protected</h3>
        <ul>
            <li>Database password stays in server <code>.env</code> (not in the browser)</li>
            <li><code>/config</code>, <code>.env</code>, and <code>.sql</code> files are blocked from public URLs</li>
            <li>Admin dashboards require <code>role = admin</code></li>
            <li>Optional Google Sheet is private to the Google account that owns it</li>
        </ul>

        <form method="post">
            <button class="btn" type="submit" name="push_snapshot" value="1">Push full snapshot to Google Sheet</button>
        </form>
        <p style="margin-top:24px;"><a href="admin_dashboard.php">← Back to Admin Dashboard</a></p>
    </div>
</div>
</body>
</html>
