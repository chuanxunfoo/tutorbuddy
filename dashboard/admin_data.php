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
$detail_lines = array();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['push_snapshot'])) {
    if (!$sync_enabled) {
        $message_type = 'err';
        $message = 'Spreadsheet sync is OFF. Add Railway variables SHEETS_WEBHOOK_URL and SHEETS_SYNC_ENABLED=true, then redeploy.';
    } else {
        $probe = tb_sheets_request(array(
            'mode' => 'replace',
            'sheet' => 'Analytics',
            'headers' => array('Metric', 'Value', 'Notes'),
            'rows' => array(array('Connection Probe', date('Y-m-d H:i:s'), 'If you see this tab, webhook works')),
        ));
        if (empty($probe['ok'])) {
            $message_type = 'err';
            $message = 'Google webhook failed: ' . (!empty($probe['error']) ? $probe['error'] : ('HTTP ' . $probe['http'])) .
                '. Paste the latest google_sheets_sync.gs, Deploy → New deployment, set Who has access = Anyone, then update SHEETS_WEBHOOK_URL.';
        } else {
            @set_time_limit(120);
            $report = tb_sheets_sync_full_workbook($conn);
            $detail_lines = $report['details'];
            if ($report['fail'] > 0) {
                $message_type = 'err';
                $message = "Partial sync: {$report['ok']} sheets ok, {$report['fail']} failed. Refresh Google Sheets and check bottom tabs.";
            } else {
                $message_type = 'ok';
                $message = "Full workbook synced ({$report['ok']} sheets). Refresh Google Sheets — use the tabs at the bottom (Users, Tutor_Details, Tutee_Details, Availability, Sessions, Exam results, Analytics…).";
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
      .wrap { max-width: 860px; margin: 0 auto; padding: 2rem 1.25rem 3rem; }
      .card { background:#fff; border:1px solid var(--tb-line); border-radius:20px; padding:1.75rem; box-shadow: var(--tb-shadow); }
      .pill { display:inline-block; padding:4px 10px; border-radius:999px; font-size:.75rem; font-weight:800; background:<?php echo $sync_enabled ? '#dcfce7' : '#fee2e2'; ?>; color:<?php echo $sync_enabled ? '#166534' : '#991b1b'; ?>; }
      .ok { background:#ecfdf5; color:#065f46; padding:12px 16px; border-radius:12px; margin:16px 0; font-weight:600; }
      .err { background:#fef2f2; color:#991b1b; padding:12px 16px; border-radius:12px; margin:16px 0; font-weight:600; }
      ol, ul { color: var(--tb-ink-soft); line-height:1.7; }
      code { background:#f1f5f9; padding:0.1rem 0.35rem; border-radius:6px; word-break: break-all; }
      .tabs { display:flex; flex-wrap:wrap; gap:0.4rem; margin:0.75rem 0 0; }
      .tabs span { background:#f4f7f5; border:1px solid var(--tb-line); border-radius:999px; padding:0.25rem 0.65rem; font-size:0.78rem; font-weight:600; color:var(--tb-ink-soft); }
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <h1 style="margin-top:0;">Admin spreadsheet workbook</h1>
        <p style="color:var(--tb-muted);">One private Google Sheet for the lecturer: every tutor/tutee profile, availability, bookings, sessions, results, evaluations, and summary analytics.</p>
        <p>Sync status: <span class="pill"><?php echo $sync_enabled ? 'ON' : 'OFF'; ?></span></p>
        <?php if ($message): ?>
          <div class="<?php echo $message_type === 'ok' ? 'ok' : 'err'; ?>"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>
        <?php if (!empty($detail_lines)): ?>
          <ul>
            <?php foreach ($detail_lines as $line): ?>
              <li><?php echo htmlspecialchars($line); ?></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>

        <h3>What gets written (organized tabs)</h3>
        <div class="tabs">
          <span>Users</span>
          <span>Tutor_Details</span>
          <span>Tutee_Details</span>
          <span>Availability</span>
          <span>Requests</span>
          <span>Sessions</span>
          <span>Exam_Results_Tutee</span>
          <span>Exam_Results_Tutor</span>
          <span>Tutor_Evaluations</span>
          <span>Tutee_Evaluations</span>
          <span>Analytics</span>
        </div>
        <p style="color:var(--tb-muted); font-size:0.92rem;">Each Push <strong>replaces</strong> those tabs with the latest database (clean lecturer view, not endless appends).</p>

        <h3>First-time setup</h3>
        <ol>
            <li>Open your <strong>TutorBuddy Database</strong> Google Sheet.</li>
            <li><strong>Extensions → Apps Script</strong> → replace code with <code>scripts/google_sheets_sync.gs</code> → Save.</li>
            <li>Run <code>testWrite</code> once (allow permissions). A Users tab should appear.</li>
            <li><strong>Deploy → New deployment → Web app</strong> → Execute as Me → Who has access: <strong>Anyone</strong> → Deploy.</li>
            <li>Copy the <code>/exec</code> URL into Railway Variables:<br>
                <code>SHEETS_WEBHOOK_URL=…/exec</code><br>
                <code>SHEETS_SYNC_ENABLED=true</code></li>
            <li>Open the URL in a browser — it must say sync is live for your sheet name.</li>
            <li>Click the button below, then refresh Sheets and check the <strong>bottom tabs</strong>.</li>
        </ol>

        <form method="post" style="margin-top:1rem;">
            <button class="tb-btn tb-btn-primary" type="submit" name="push_snapshot" value="1">Push full workbook to Google Sheet</button>
        </form>

        <p style="margin-top:1.5rem; display:flex; gap:1rem; flex-wrap:wrap;">
            <a href="admin_results.php">In-app exam analytics</a>
            <a href="admin_dashboard.php">← Admin dashboard</a>
        </p>
    </div>
</div>
</body>
</html>
