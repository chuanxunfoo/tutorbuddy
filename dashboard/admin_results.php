<?php
session_start();
include("../config/db.php");
require_once __DIR__ . '/../includes/auth_guard.php';
tb_require_admin();

$tutee_rows = array();
$q1 = $conn->query("
    SELECT ter.exam_result_id, ter.exam_date, ter.subject, ter.exam_name, ter.pre_grade, ter.post_grade,
           ter.total_hours_upto_exam, ter.program,
           te.full_name AS tutee_name, tu.full_name AS tutor_name
    FROM tutee_exam_results ter
    LEFT JOIN users te ON te.user_id = ter.tutee_id
    LEFT JOIN users tu ON tu.user_id = ter.tutor_id
    ORDER BY ter.exam_date DESC, ter.exam_result_id DESC
    LIMIT 200
");
if ($q1) while ($r = $q1->fetch_assoc()) $tutee_rows[] = $r;

$tutor_rows = array();
$q2 = $conn->query("
    SELECT tr.exam_result_id, tr.exam_date, tr.subject, tr.exam_name, tr.pre_grade, tr.post_grade,
           tr.total_hours_upto_exam, tr.program, u.full_name AS tutor_name
    FROM tutor_exam_results tr
    LEFT JOIN users u ON u.user_id = tr.tutor_id
    ORDER BY tr.exam_date DESC, tr.exam_result_id DESC
    LIMIT 200
");
if ($q2) while ($r = $q2->fetch_assoc()) $tutor_rows[] = $r;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exam Results Analytics | TutorBuddy Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/app.css">
    <style>
      body { margin:0; }
      .wrap { max-width: 1100px; margin: 0 auto; padding: 2rem 1.25rem 3rem; }
      .tb-table { width:100%; border-collapse: collapse; background:#fff; border:1px solid var(--tb-line); border-radius:16px; overflow:hidden; box-shadow: var(--tb-shadow); }
      .tb-table th, .tb-table td { padding: 0.85rem 0.9rem; text-align:left; border-bottom:1px solid var(--tb-line); font-size:0.9rem; color: var(--tb-ink); }
      .tb-table th { background:#f4f7f5; font-size:0.75rem; text-transform:uppercase; letter-spacing:.04em; color: var(--tb-muted); }
      .gain { color: var(--tb-ok); font-weight:700; }
      .nav-top { display:flex; justify-content:space-between; align-items:center; gap:1rem; margin-bottom:1.5rem; flex-wrap:wrap; }
    </style>
</head>
<body>
<div class="wrap">
  <div class="nav-top">
    <div>
      <h1 style="margin:0;">Exam results & analysis</h1>
      <p style="margin:0.35rem 0 0; color:var(--tb-muted);">Tutee gains and tutor-recorded outcomes for lecturer review.</p>
    </div>
    <div style="display:flex; gap:0.6rem; flex-wrap:wrap;">
      <a class="tb-btn tb-btn-soft" href="admin_dashboard.php">Dashboard</a>
      <a class="tb-btn tb-btn-soft" href="admin_data.php">Sheets sync</a>
    </div>
  </div>

  <h2 style="margin:1.5rem 0 0.75rem; font-size:1.2rem;">Tutee results</h2>
  <div style="overflow:auto;">
    <table class="tb-table">
      <thead>
        <tr>
          <th>Date</th><th>Tutee</th><th>Tutor</th><th>Subject</th><th>Exam</th><th>Before</th><th>After</th><th>Hours</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($tutee_rows)): ?>
          <tr><td colspan="8" style="color:var(--tb-muted);">No tutee exam results yet.</td></tr>
        <?php else: foreach ($tutee_rows as $r): ?>
          <tr>
            <td><?php echo htmlspecialchars($r['exam_date']); ?></td>
            <td><?php echo htmlspecialchars($r['tutee_name'] ?: '—'); ?></td>
            <td><?php echo htmlspecialchars($r['tutor_name'] ?: '—'); ?></td>
            <td><?php echo htmlspecialchars($r['subject']); ?></td>
            <td><?php echo htmlspecialchars($r['exam_name']); ?></td>
            <td><?php echo htmlspecialchars($r['pre_grade']); ?></td>
            <td class="gain"><?php echo htmlspecialchars($r['post_grade']); ?></td>
            <td><?php echo number_format((float)$r['total_hours_upto_exam'], 1); ?>h</td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

  <h2 style="margin:2rem 0 0.75rem; font-size:1.2rem;">Tutor-recorded results</h2>
  <div style="overflow:auto;">
    <table class="tb-table">
      <thead>
        <tr>
          <th>Date</th><th>Tutor</th><th>Subject</th><th>Exam</th><th>Before</th><th>After</th><th>Hours</th><th>Program</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($tutor_rows)): ?>
          <tr><td colspan="8" style="color:var(--tb-muted);">No tutor exam results yet.</td></tr>
        <?php else: foreach ($tutor_rows as $r): ?>
          <tr>
            <td><?php echo htmlspecialchars($r['exam_date']); ?></td>
            <td><?php echo htmlspecialchars($r['tutor_name'] ?: '—'); ?></td>
            <td><?php echo htmlspecialchars($r['subject']); ?></td>
            <td><?php echo htmlspecialchars($r['exam_name']); ?></td>
            <td><?php echo htmlspecialchars($r['pre_grade']); ?></td>
            <td class="gain"><?php echo htmlspecialchars($r['post_grade']); ?></td>
            <td><?php echo number_format((float)$r['total_hours_upto_exam'], 1); ?>h</td>
            <td><?php echo htmlspecialchars($r['program']); ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
</body>
</html>
