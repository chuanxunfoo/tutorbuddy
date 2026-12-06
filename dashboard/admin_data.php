<?php
session_start();
include("../config/db.php");
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/sheets_sync.php';

tb_require_admin();

$message = '';
$message_type = 'ok';
$sync_enabled = tb_sheets_enabled();
$webhook = trim((string)tb_env('SHEETS_WEBHOOK_URL', ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['push_snapshot'])) {
    if (!$sync_enabled) {
        $message_type = 'err';
        $message = 'Spreadsheet sync is OFF. Add Railway variables SHEETS_WEBHOOK_URL and SHEETS_SYNC_ENABLED=true, then redeploy.';
    } else {
        $ok = 0;
        $fail = 0;
        $last_error = '';

        // Probe webhook first
        $probe = tb_sheets_push_detailed('Users', array(
            'probe', '0', 'Connection Probe', 'probe@tutorbuddy.local', 'admin', '-', '0', '1', date('Y-m-d H:i:s')
        ));
        if (!$probe['ok']) {
            $message_type = 'err';
            $message = 'Google webhook failed: ' . ($probe['error'] !== '' ? $probe['error'] : ('HTTP ' . $probe['http'])) .
                '. Open your Web App URL in a browser — it should say “TutorBuddy Sheets sync is live…”. Then redeploy the Apps Script from THIS spreadsheet (Extensions → Apps Script).';
        } else {
            $ok = 1;
            $users = $conn->query("SELECT user_id, full_name, email, role, program, semester, is_approved FROM users ORDER BY user_id");
            if ($users) while ($u = $users->fetch_assoc()) {
                if (tb_sheets_log_user('snapshot', $u)) $ok++; else { $fail++; $last_error = 'Users row failed'; }
            }
            $reqs = $conn->query("SELECT request_id, tutee_id, tutor_id, subject, preferred_date, preferred_start, preferred_end, status, session_type FROM tutor_requests ORDER BY request_id");
            if ($reqs) while ($r = $reqs->fetch_assoc()) {
                if (tb_sheets_log_request('snapshot', $r)) $ok++; else { $fail++; $last_error = 'Requests row failed'; }
            }
            $sess = $conn->query("SELECT session_id, group_id, tutor_id, tutee_id, subject, session_date, start_time, end_time, venue, status FROM tutor_sessions ORDER BY session_id");
            if ($sess) while ($s = $sess->fetch_assoc()) {
                if (tb_sheets_log_session('snapshot', $s)) $ok++; else { $fail++; $last_error = 'Sessions row failed'; }
            }
            $te = $conn->query("SELECT tutee_id, tutor_id, subject, program, exam_name, pre_grade, post_grade, total_hours_upto_exam, exam_date FROM tutee_exam_results ORDER BY exam_result_id");
            if ($te) while ($e = $te->fetch_assoc()) {
                $good = tb_sheets_log_exam('snapshot_tutee', array(
                    'role' => 'tutee', 'user_id' => $e['tutee_id'], 'peer_id' => $e['tutor_id'],
                    'subject' => $e['subject'], 'program' => $e['program'], 'exam_name' => $e['exam_name'],
                    'pre_grade' => $e['pre_grade'], 'post_grade' => $e['post_grade'],
                    'hours' => $e['total_hours_upto_exam'], 'exam_date' => $e['exam_date']
                ));
                if ($good) $ok++; else { $fail++; $last_error = 'ExamResults row failed'; }
            }
            $tr = $conn->query("SELECT tutor_id, subject, program, exam_name, pre_grade, post_grade, total_hours_upto_exam, exam_date FROM tutor_exam_results ORDER BY exam_result_id");
            if ($tr) while ($e = $tr->fetch_assoc()) {
                $good = tb_sheets_log_exam('snapshot_tutor', array(
                    'role' => 'tutor', 'user_id' => $e['tutor_id'], 'peer_id' => '',
                    'subject' => $e['subject'], 'program' => $e['program'], 'exam_name' => $e['exam_name'],
                    'pre_grade' => $e['pre_grade'], 'post_grade' => $e['post_grade'],
                    'hours' => $e['total_hours_upto_exam'], 'exam_date' => $e['exam_date']
                ));
                if ($good) $ok++; else { $fail++; $last_error = 'ExamResults row failed'; }
            }

            if ($fail > 0) {
                $message_type = 'err';
                $message = "Partial sync: {$ok} ok, {$fail} failed. " . ($last_error ? $last_error . '. ' : '') . 'Check Apps Script → Executions for errors.';
            } else {
                $message_type = 'ok';
                $message = "Synced {$ok} rows. Refresh Google Sheets — look for tabs Users / Requests / Sessions / ExamResults (bottom of the spreadsheet).";
            }
        }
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
      .err { background:#fef2f2; color:#991b1b; padding:12px 16px; border-radius:12px; margin:16px 0; font-weight:600; }
      ol { color: var(--tb-ink-soft); line-height:1.7; }
      code { background:#f1f5f9; padding:0.1rem 0.35rem; border-radius:6px; word-break: break-all; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <h1 style="margin-top:0;">Admin data & spreadsheet sync</h1>
        <p style="color:var(--tb-muted);">Only admins can open this page. Students never see MySQL or your Google Sheet.</p>
        <p>Spreadsheet sync: <span class="pill"><?php echo $sync_enabled ? 'ON' : 'OFF'; ?></span>
          <?php if ($webhook): ?>
            <br><small style="color:var(--tb-muted);">Webhook: <code><?php echo htmlspecialchars(substr($webhook, 0, 48)); ?>…</code></small>
          <?php endif; ?>
        </p>
        <?php if ($message): ?>
          <div class="<?php echo $message_type === 'ok' ? 'ok' : 'err'; ?>"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>

        <h3>Fix empty sheet (do these in order)</h3>
        <ol>
            <li>Open <strong>TutorBuddy Database</strong> in Google Sheets.</li>
            <li><strong>Extensions → Apps Script</strong> (must be from this file, not a separate project).</li>
            <li>Replace all code with <code>scripts/google_sheets_sync.gs</code> → Save.</li>
            <li>In the editor, run function <code>testWrite</code> once (Run ▶). Allow permissions. You should see a row appear on a <strong>Users</strong> tab.</li>
            <li><strong>Deploy → New deployment → Web app</strong><br>
                Execute as: <strong>Me</strong><br>
                Who has access: <strong>Anyone</strong><br>
                Deploy → copy the URL ending in <code>/exec</code></li>
            <li>Paste that URL in Railway → tutorbuddy → Variables:<br>
                <code>SHEETS_WEBHOOK_URL=…/exec</code><br>
                <code>SHEETS_SYNC_ENABLED=true</code></li>
            <li>Open the Web App URL in your browser. It must say: <em>TutorBuddy Sheets sync is live for: TutorBuddy Database</em></li>
            <li>Come back here and click Push again. Then check the <strong>bottom tabs</strong> (Users, Requests…), not only Sheet1.</li>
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
