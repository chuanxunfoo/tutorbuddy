<?php
session_start();
include("../config/db.php");
require_once __DIR__ . '/../includes/auth_guard.php';

tb_require_admin();

$admin_id = tb_current_user_id();
$message = '';
$type = 'ok';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current = isset($_POST['current_password']) ? $_POST['current_password'] : '';
    $new = isset($_POST['new_password']) ? $_POST['new_password'] : '';
    $confirm = isset($_POST['confirm_password']) ? $_POST['confirm_password'] : '';

    $stmt = $conn->prepare("SELECT password FROM users WHERE user_id=? AND role='admin' LIMIT 1");
    $stmt->bind_param("i", $admin_id);
    $stmt->execute();
    $stmt->bind_result($stored);
    $has = $stmt->fetch();
    $stmt->close();

    if (!$has || !tb_password_verify($current, $stored)) {
        $type = 'err';
        $message = 'Current password is incorrect.';
    } elseif (strlen($new) < 10) {
        $type = 'err';
        $message = 'Use at least 10 characters for the admin password.';
    } elseif ($new !== $confirm) {
        $type = 'err';
        $message = 'New passwords do not match.';
    } else {
        $hash = tb_password_hash($new);
        $u = $conn->prepare("UPDATE users SET password=? WHERE user_id=?");
        $u->bind_param("si", $hash, $admin_id);
        if ($u->execute()) {
            $message = 'Admin password updated.';
        } else {
            $type = 'err';
            $message = 'Could not update password.';
        }
        $u->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Security | TutorBuddy</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/app.css">
    <style>
      body { margin: 0; min-height: 100vh; }
      .page { max-width: 720px; margin: 0 auto; padding: 2rem 1.25rem 3rem; }
      .panel { background: #fff; border: 1px solid var(--tb-line); border-radius: 20px; padding: 1.5rem; box-shadow: var(--tb-shadow); margin-bottom: 1rem; }
      .panel h2 { margin: 0 0 0.75rem; font-size: 1.15rem; }
      .panel p { color: #3f534c; line-height: 1.5; margin: 0 0 1rem; }
      .field { margin-bottom: 0.9rem; }
      .field label { display: block; font-weight: 700; font-size: 0.85rem; margin-bottom: 0.35rem; color: var(--tb-ink); }
      .field input { width: 100%; padding: 0.75rem 0.9rem; border-radius: 12px; border: 1.5px solid var(--tb-line); font-size: 0.95rem; }
      .alert { border-radius: 14px; padding: 0.85rem 1rem; margin-bottom: 1rem; font-weight: 600; }
      .alert.ok { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
      .alert.err { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
      .actions { display: flex; flex-wrap: wrap; gap: 0.65rem; margin-top: 1rem; }
      code { background: #eef4f1; padding: 2px 6px; border-radius: 6px; }
    </style>
</head>
<body>
<div class="page">
    <h1 style="margin:0 0 0.35rem;">Admin security &amp; backups</h1>
    <p style="margin:0 0 1.25rem;color:#3f534c;">Keep the pilot safe: strong admin password and regular database backups.</p>

    <?php if ($message): ?>
        <div class="alert <?php echo $type === 'ok' ? 'ok' : 'err'; ?>"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <section class="panel">
        <h2><i class="fa-solid fa-key"></i> Change admin password</h2>
        <form method="post" autocomplete="off">
            <div class="field"><label>Current password</label><input type="password" name="current_password" required></div>
            <div class="field"><label>New password (10+ characters)</label><input type="password" name="new_password" required minlength="10"></div>
            <div class="field"><label>Confirm new password</label><input type="password" name="confirm_password" required minlength="10"></div>
            <button class="tb-btn tb-btn-primary" type="submit" name="change_password" value="1">Update password</button>
        </form>
    </section>

    <section class="panel">
        <h2><i class="fa-solid fa-database"></i> Download database backup</h2>
        <p>Downloads one <code>.sql</code> file with every table (users, availability, sessions, results, evaluations). Do this before the pilot and every week.</p>
        <form method="post" action="admin_backup.php">
            <button class="tb-btn tb-btn-primary" type="submit"><i class="fa-solid fa-download"></i> Download backup (.sql)</button>
        </form>
    </section>

    <div class="actions">
        <a class="tb-btn tb-btn-soft" href="admin_dashboard.php">Dashboard</a>
        <a class="tb-btn tb-btn-soft" href="admin_data.php">Spreadsheet sync</a>
    </div>
</div>
</body>
</html>
