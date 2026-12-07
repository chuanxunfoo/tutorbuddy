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
        $message = 'Sync is off. Add SHEETS_WEBHOOK_URL and SHEETS_SYNC_ENABLED=true in Railway, then redeploy.';
    } else {
        $probe = tb_sheets_request(array(
            'mode' => 'replace',
            'sheet' => 'Analytics',
            'headers' => array('Metric', 'Value', 'Notes'),
            'rows' => array(array('Connection Probe', date('Y-m-d H:i:s'), 'Webhook OK')),
        ));
        if (empty($probe['ok'])) {
            $message_type = 'err';
            $hint = !empty($probe['error']) ? $probe['error'] : ('HTTP ' . $probe['http']);
            if (strpos($hint, '404') !== false) {
                $message = 'Webhook URL not found (404). Deploy a new Web App and paste the fresh /exec link into Railway.';
            } elseif (strpos($hint, '405') !== false || stripos($hint, 'Wrong URL') !== false || stripos($hint, 'googleusercontent') !== false) {
                $message = 'Wrong webhook URL. Do not copy the browser address after opening the link. In Apps Script use Deploy → Manage deployments → copy the URL that ends with /exec, then update SHEETS_WEBHOOK_URL in Railway.';
            } else {
                $message = 'Google webhook failed: ' . $hint;
            }
        } else {
            @set_time_limit(120);
            $report = tb_sheets_sync_full_workbook($conn);
            $detail_lines = $report['details'];
            if ($report['fail'] > 0) {
                $message_type = 'err';
                $message = "Partial sync — {$report['ok']} sheets ok, {$report['fail']} failed.";
            } else {
                $message_type = 'ok';
                $message = "Workbook updated ({$report['ok']} sheets). Refresh Google Sheets and check the tabs at the bottom.";
            }
        }
    }
}

$tabs = array(
    array('Users', 'All accounts'),
    array('Tutor_Details', 'Subjects & credentials'),
    array('Tutee_Details', 'Learning needs'),
    array('Availability', 'Weekly slots'),
    array('Requests', 'Bookings'),
    array('Sessions', 'Schedule history'),
    array('Exam results', 'Tutor & tutee grades'),
    array('Evaluations', 'Feedback scores'),
    array('Analytics', 'Summary metrics'),
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Control | TutorBuddy</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/app.css">
    <style>
      body { margin: 0; min-height: 100vh; }
      .page {
        max-width: 920px;
        margin: 0 auto;
        padding: 2rem 1.25rem 3rem;
      }
      .top {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 1rem;
        flex-wrap: wrap;
        margin-bottom: 1.5rem;
      }
      .top h1 { margin: 0 0 0.35rem; font-size: 1.85rem; }
      .top p { margin: 0; color: var(--tb-muted); max-width: 36rem; line-height: 1.5; }
      .status {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
        padding: 0.45rem 0.85rem;
        border-radius: 999px;
        font-size: 0.8rem;
        font-weight: 700;
        border: 1px solid var(--tb-line);
        background: #fff;
      }
      .dot {
        width: 8px; height: 8px; border-radius: 50%;
        background: <?php echo $sync_enabled ? '#047857' : '#b91c1c'; ?>;
      }
      .grid {
        display: grid;
        grid-template-columns: 1.15fr 0.85fr;
        gap: 1rem;
      }
      @media (max-width: 820px) {
        .grid { grid-template-columns: 1fr; }
      }
      .panel {
        background: #fff;
        border: 1px solid var(--tb-line);
        border-radius: 20px;
        padding: 1.35rem 1.4rem;
        box-shadow: var(--tb-shadow);
      }
      .panel h2 {
        margin: 0 0 0.85rem;
        font-size: 1.1rem;
      }
      .alert {
        border-radius: 14px;
        padding: 0.9rem 1rem;
        margin-bottom: 1rem;
        font-size: 0.92rem;
        font-weight: 600;
        line-height: 1.45;
      }
      .alert.ok { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
      .alert.err { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
      .tab-list {
        display: grid;
        gap: 0.55rem;
      }
      .tab-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 0.75rem;
        padding: 0.7rem 0.85rem;
        border-radius: 12px;
        background: #f7faf8;
        border: 1px solid #e7eee9;
      }
      .tab-item strong { font-size: 0.9rem; color: var(--tb-ink); }
      .tab-item span { font-size: 0.8rem; color: var(--tb-muted); }
      .steps {
        display: grid;
        gap: 0.75rem;
        margin: 0;
        padding: 0;
        list-style: none;
        counter-reset: step;
      }
      .steps li {
        display: grid;
        grid-template-columns: 28px 1fr;
        gap: 0.7rem;
        align-items: start;
        color: var(--tb-ink-soft);
        font-size: 0.92rem;
        line-height: 1.45;
      }
      .steps li::before {
        counter-increment: step;
        content: counter(step);
        width: 28px; height: 28px;
        border-radius: 50%;
        background: var(--tb-accent-soft);
        color: var(--tb-accent-deep);
        display: grid;
        place-items: center;
        font-size: 0.78rem;
        font-weight: 800;
      }
      .actions {
        display: flex;
        flex-wrap: wrap;
        gap: 0.65rem;
        margin-top: 1.1rem;
      }
      .meta {
        margin-top: 0.9rem;
        font-size: 0.8rem;
        color: var(--tb-muted);
        word-break: break-all;
      }
      .details {
        margin: 0.75rem 0 0;
        padding-left: 1.1rem;
        color: var(--tb-muted);
        font-size: 0.85rem;
      }
    </style>
</head>
<body>
  <div class="page">
    <div class="top">
      <div>
        <h1>Spreadsheet sync</h1>
        <p>Push tutor &amp; tutee data into your private Google Sheet for lecturer review.</p>
      </div>
      <div class="status"><span class="dot"></span><?php echo $sync_enabled ? 'Connected' : 'Not connected'; ?></div>
    </div>

    <?php if ($message): ?>
      <div class="alert <?php echo $message_type === 'ok' ? 'ok' : 'err'; ?>"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>
    <?php if (!empty($detail_lines)): ?>
      <ul class="details">
        <?php foreach ($detail_lines as $line): ?>
          <li><?php echo htmlspecialchars($line); ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <div class="grid">
      <section class="panel">
        <h2>Push workbook</h2>
        <p style="margin:0 0 1rem; color:var(--tb-muted); font-size:0.92rem;">
          Replaces sheet tabs with the latest profiles, availability, sessions, results, and analytics.
        </p>
        <form method="post">
          <button class="tb-btn tb-btn-primary" type="submit" name="push_snapshot" value="1" <?php echo $sync_enabled ? '' : 'disabled'; ?>>
            <i class="fa-solid fa-cloud-arrow-up"></i> Push to Google Sheet
          </button>
        </form>
        <?php if ($webhook): ?>
          <p class="meta">Webhook set · <?php echo htmlspecialchars(substr($webhook, 0, 56)); ?>…</p>
        <?php else: ?>
          <p class="meta">No webhook URL in Railway yet.</p>
        <?php endif; ?>
        <div class="actions">
          <a class="tb-btn tb-btn-soft" href="admin_results.php">Exam analytics</a>
          <a class="tb-btn tb-btn-soft" href="admin_account.php">Security &amp; backup</a>
          <a class="tb-btn tb-btn-soft" href="admin_dashboard.php">Dashboard</a>
        </div>
      </section>

      <section class="panel">
        <h2>Included tabs</h2>
        <div class="tab-list">
          <?php foreach ($tabs as $t): ?>
            <div class="tab-item">
              <strong><?php echo htmlspecialchars($t[0]); ?></strong>
              <span><?php echo htmlspecialchars($t[1]); ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
    </div>

    <section class="panel" style="margin-top:1rem;">
      <h2>Connect once</h2>
      <ol class="steps">
        <li>In your Google Sheet: Extensions → Apps Script → paste <code>google_sheets_sync.gs</code> → Save.</li>
        <li>Run <code>testWrite</code>, then Deploy → New deployment → Web app → access <strong>Anyone</strong>.</li>
        <li>Copy the <code>/exec</code> URL into Railway as <code>SHEETS_WEBHOOK_URL</code> and set <code>SHEETS_SYNC_ENABLED=true</code>.</li>
        <li>Open the URL in a browser — it must say sync is live — then Push again.</li>
      </ol>
    </section>
  </div>
</body>
</html>
