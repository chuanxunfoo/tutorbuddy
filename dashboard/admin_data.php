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
        $message = 'Spreadsheet sync is off. Set SHEETS_WEBHOOK_URL and SHEETS_SYNC_ENABLED=true on Railway Variables first.';
    } else {
        $users = $conn->query("SELECT user_id, full_name, email, role, program, semester, is_approved FROM users ORDER BY user_id");
        if ($users) while ($u = $users->fetch_assoc()) {
            tb_sheets_log_user('snapshot', $u);
        }
        $reqs = $conn->query("SELECT request_id, tutee_id, tutor_id, subject, preferred_date, preferred_start, preferred_end, status, session_type FROM tutor_requests ORDER BY request_id");
        if ($reqs) while ($r = $reqs->fetch_assoc()) {
            tb_sheets_log_request('snapshot', $r);
        }
        $sess = $conn->query("SELECT session_id, group_id, tutor_id, tutee_id, subject, session_date, start_time, end_time, venue, status FROM tutor_sessions ORDER BY session_id");
        if ($sess) while ($s = $sess->fetch_assoc()) {
            tb_sheets_log_session('snapshot', $s);
        }
        $te = $conn->query("SELECT tutee_id, tutor_id, subject, program, exam_name, pre_grade, post_grade, total_hours_upto_exam, exam_date FROM tutee_exam_results ORDER BY exam_result_id");
        if ($te) while ($e = $te->fetch_assoc()) {
            tb_sheets_log_exam('snapshot_tutee', array(
                'role' => 'tutee', 'user_id' => $e['tutee_id'], 'peer_id' => $e['tutor_id'],
                'subject' => $e['subject'], 'program' => $e['program'], 'exam_name' => $e['exam_name'],
                'pre_grade' => $e['pre_grade'], 'post_grade' => $e['post_grade'],
                'hours' => $e['total_hours_upto_exam'], 'exam_date' => $e['exam_date']
            ));
        }
        $tr = $conn->query("SELECT tutor_id, subject, program, exam_name, pre_grade, post_grade, total_hours_upto_exam, exam_date FROM tutor_exam_results ORDER BY exam_result_id");
        if ($tr) while ($e = $tr->fetch_assoc()) {
            tb_sheets_log_exam('snapshot_tutor', array(
                'role' => 'tutor', 'user_id' => $e['tutor_id'], 'peer_id' => '',
                'subject' => $e['subject'], 'program' => $e['program'], 'exam_name' => $e['exam_name'],
                'pre_grade' => $e['pre_grade'], 'post_grade' => $e['post_grade'],
                'hours' => $e['total_hours_upto_exam'], 'exam_date' => $e['exam_date']
            ));
        }
        $message = 'Snapshot pushed to your private Google Sheet (Users, Requests, Sessions, ExamResults).';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Control | TutorBuddy Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/app.css">
    <style>
      body { margin:0; }
      .wrap { max-width: 820px; margin: 0 auto; padding: 2rem 1.25rem 3rem; }
      .card { background:#fff; border:1px solid var(--tb-line); border-radius:20px; padding:1.75rem; box-shadow: var(--tb-shadow); }
      .pill { display:inline-block; padding:4px 10px; border-radius:999px; font-size:.75rem; font-weight:800; background:<?php echo $sync_enabled ? '#dcfce7' : '#fee2e2'; ?>; color:<?php echo $sync_enabled ? '#166534' : '#991b1b'; ?>; }
      .ok { background:#ecfdf5; color:#065f46; padding:12px 16px; border-radius:12px; margin:16px 0; font-weight:600; }
      ol { color: var(--tb-ink-soft); line-height:1.7; }
      code { background:#f1f5f9; padding:0.1rem 0.35rem; border-radius:6px; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <h1 style="margin-top:0;">Admin data & spreadsheet sync</h1>
        <p style="color:var(--tb-muted);">Only admins can open this page. Students never see MySQL or your Google Sheet.</p>
        <p>Spreadsheet sync: <span class="pill"><?php echo $sync_enabled ? 'ON' : 'OFF'; ?></span></p>
        <?php if ($message): ?><div class="ok"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>

        <h3>Turn on auto-sync for the lecturer sheet</h3>
        <ol>
            <li>Create a Google Spreadsheet (private).</li>
            <li>Extensions → Apps Script → paste <code>scripts/google_sheets_sync.gs</code> → Save.</li>
            <li>Deploy → New deployment → Web app → Execute as Me → Who has access: Anyone.</li>
            <li>Copy the Web App URL into Railway <strong>tutorbuddy Variables</strong>:
                <br><code>SHEETS_WEBHOOK_URL=https://script.google.com/macros/s/…/exec</code>
                <br><code>SHEETS_SYNC_ENABLED=true</code>
            </li>
            <li>New registrations, bookings, sessions, and exam results append automatically. Use the button below for a full refresh.</li>
        </ol>

        <form method="post" style="margin-top:1rem;">
            <button class="tb-btn tb-btn-primary" type="submit" name="push_snapshot" value="1">Push full snapshot to Google Sheet</button>
        </form>

        <p style="margin-top:1.5rem; display:flex; gap:1rem; flex-wrap:wrap;">
            <a href="admin_results.php">Exam results analytics</a>
            <a href="admin_dashboard.php">← Admin dashboard</a>
        </p>
    </div>
</div>
</body>
</html>
