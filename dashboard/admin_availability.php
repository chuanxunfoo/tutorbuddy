<?php
session_start();
include("../config/db.php");

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

$today = new DateTime('today');
if (isset($_GET['week']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['week'])) {
    $weekStart = new DateTime($_GET['week']);
    $weekStart->modify('monday this week');
} else {
    $weekStart = new DateTime('monday this week');
}
$weekEnd = clone $weekStart;
$weekEnd->modify('+6 days');
$week_start = $weekStart->format('Y-m-d');
$week_end = $weekEnd->format('Y-m-d');
$isPastWeek = ($weekEnd < $today);
$isFutureWeek = ($weekStart > $today);
$prevWeek = clone $weekStart; $prevWeek->modify('-7 days');
$nextWeek = clone $weekStart; $nextWeek->modify('+7 days');
$thisWeek = new DateTime('monday this week');

$roleFilter = isset($_GET['role']) ? $_GET['role'] : 'all';
if (!in_array($roleFilter, array('all', 'tutor', 'tutee'), true)) $roleFilter = 'all';

$days = array('Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday');

$sql = "
    SELECT a.user_id, u.full_name, u.program, a.role, a.day_of_week, a.time_slot
    FROM availability a
    INNER JOIN users u ON u.user_id = a.user_id
    WHERE a.week_start = ?
";
$types = 's';
$params = array($week_start);
if ($roleFilter !== 'all') {
    $sql .= " AND a.role = ?";
    $types .= 's';
    $params[] = $roleFilter;
}
$sql .= " ORDER BY a.role, u.full_name, FIELD(a.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday'), a.time_slot";

$stmt = $conn->prepare($sql);
if ($roleFilter !== 'all') {
    $stmt->bind_param($types, $params[0], $params[1]);
} else {
    $stmt->bind_param($types, $params[0]);
}
$stmt->execute();
$res = $stmt->get_result();

$people = array();
while ($row = $res->fetch_assoc()) {
    $uid = (int)$row['user_id'];
    if (!isset($people[$uid])) {
        $people[$uid] = array(
            'user_id' => $uid,
            'full_name' => $row['full_name'],
            'program' => $row['program'],
            'role' => $row['role'],
            'days' => array()
        );
    }
    $people[$uid]['days'][$row['day_of_week']][] = $row['time_slot'];
}
$stmt->close();

$tutorCount = 0;
$tuteeCount = 0;
foreach ($people as $p) {
    if ($p['role'] === 'tutor') $tutorCount++;
    if ($p['role'] === 'tutee') $tuteeCount++;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Availability by Week | TutorBuddy Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root {
            --primary: #e11d48;
            --primary-soft: #ffe4e6;
            --bg-main: #f8fafc;
            --text-main: #0f172a;
            --text-muted: #475569;
            --border: #e2e8f0;
            --sidebar-bg: linear-gradient(180deg, #4c0519 0%, #881337 100%);
            --sidebar-width: 280px;
            --sidebar-collapsed-width: 88px;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--bg-main); color: var(--text-main); }
        .layout { display: flex; min-height: 100vh; }
        .sidebar { width: var(--sidebar-width); background: var(--sidebar-bg); color: #fff; display: flex; flex-direction: column; padding: 32px 20px; position: fixed; height: 100vh; z-index: 1000; }
        .sidebar.collapsed { width: var(--sidebar-collapsed-width); }
        .nav-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 40px; padding: 0 10px; }
        .nav-brand { font-size: 1.4rem; font-weight: 900; }
        .nav-brand span { color: #fb7185; }
        .sidebar.collapsed .nav-brand { opacity: 0; width: 0; }
        .toggle-btn { background: rgba(255,255,255,0.15); border: none; color: #fff; width: 36px; height: 36px; border-radius: 10px; cursor: pointer; }
        .nav-item { display: flex; align-items: center; gap: 14px; padding: 14px 16px; color: #fecdd3; text-decoration: none; border-radius: 14px; font-weight: 700; margin-bottom: 6px; }
        .nav-item.active, .nav-item:hover { background: var(--primary); color: #fff; }
        .sidebar.collapsed .nav-item span { display: none; }
        .nav-footer { margin-top: auto; padding-top: 20px; border-top: 1px solid rgba(255,255,255,0.1); }
        .main-content { flex: 1; padding: 40px 5%; margin-left: var(--sidebar-width); }
        .layout.sidebar-collapsed .main-content { margin-left: var(--sidebar-collapsed-width); }
        .header-section { margin-bottom: 24px; }
        .header-section h1 { font-size: 2rem; font-weight: 800; }
        .header-section p { color: var(--text-muted); margin-top: 4px; }
        .hero-banner { color: #fff; padding: 48px 36px; border-radius: 24px; margin-bottom: 28px; text-align: center; }
        .hero-banner h2 { margin-bottom: 8px; }
        .controls { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; margin-bottom: 20px; background: #fff; border: 1px solid var(--border); border-radius: 16px; padding: 14px 18px; }
        .week-nav { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
        .week-btn, .chip {
            display: inline-flex; align-items: center; gap: 8px; padding: 10px 14px; border-radius: 12px;
            border: 1px solid var(--border); background: #fff; color: var(--text-main); text-decoration: none; font-weight: 700; font-size: 0.9rem;
        }
        .week-btn:hover, .chip:hover, .chip.active { background: var(--primary); color: #fff; border-color: var(--primary); }
        .week-title { font-weight: 800; display: flex; align-items: center; gap: 10px; }
        .badge { padding: 4px 10px; border-radius: 999px; font-size: 0.72rem; font-weight: 800; }
        .badge-past { background: #fee2e2; color: #b91c1c; }
        .badge-current { background: #dcfce7; color: #047857; }
        .badge-future { background: #e0e7ff; color: #3730a3; }
        .stats { display: grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap: 14px; margin-bottom: 22px; }
        .stat { background: #fff; border: 1px solid var(--border); border-radius: 16px; padding: 18px; }
        .stat h3 { color: var(--text-muted); font-size: 0.85rem; margin-bottom: 6px; }
        .stat p { font-size: 1.6rem; font-weight: 800; }
        .person-card { background: #fff; border: 1px solid var(--border); border-radius: 18px; padding: 20px; margin-bottom: 14px; }
        .person-head { display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
        .person-head h3 { font-size: 1.05rem; }
        .person-head small { color: var(--text-muted); font-weight: 600; }
        .role-pill { padding: 4px 10px; border-radius: 999px; font-size: 0.75rem; font-weight: 800; text-transform: uppercase; }
        .role-tutor { background: #e0e7ff; color: #3730a3; }
        .role-tutee { background: #fef3c7; color: #b45309; }
        .day-grid { display: grid; grid-template-columns: repeat(5, minmax(0,1fr)); gap: 10px; }
        .day-box { background: #f8fafc; border: 1px solid var(--border); border-radius: 12px; padding: 12px; min-height: 88px; }
        .day-box strong { display: block; font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.04em; color: var(--text-muted); margin-bottom: 8px; }
        .slot-range { display: block; font-size: 0.86rem; font-weight: 700; color: var(--text-main); margin-bottom: 4px; }
        .empty { color: #94a3b8; font-size: 0.82rem; font-weight: 600; }
        .empty-state { text-align: center; padding: 48px 20px; background: #fff; border: 1px solid var(--border); border-radius: 18px; color: var(--text-muted); font-weight: 600; }
        @media (max-width: 1100px) {
            .day-grid { grid-template-columns: 1fr 1fr; }
            .stats { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<div class="layout" id="layout">
    <aside class="sidebar" id="sidebar">
        <div class="nav-header">
            <div class="nav-brand">Tutor<span>Buddy</span></div>
            <button class="toggle-btn" onclick="toggleSidebar()"><i class="fa-solid fa-bars-staggered" id="toggleIcon"></i></button>
        </div>
        <nav class="nav-menu">
            <a href="admin_dashboard.php" class="nav-item"><i class="fa-solid fa-chart-pie"></i> <span>Dashboard</span></a>
            <a href="admin_users.php" class="nav-item"><i class="fa-solid fa-users"></i> <span>Manage Users</span></a>
            <a href="admin_availability.php" class="nav-item active"><i class="fa-solid fa-clock"></i> <span>Availability</span></a>
            <a href="admin_sessions.php" class="nav-item"><i class="fa-solid fa-calendar-check"></i> <span>Sessions</span></a>
            <a href="admin_reports.php" class="nav-item"><i class="fa-solid fa-file-lines"></i> <span>Reports</span></a>
            <a href="admin_results.php" class="nav-item"><i class="fa-solid fa-chart-line"></i> <span>Exam Results</span></a>
            <a href="admin_data.php" class="nav-item"><i class="fa-solid fa-shield-halved"></i> <span>Data Control</span></a>
            <a href="admin_evaluation.php" class="nav-item"><i class="fa-solid fa-star"></i> <span>Evaluations</span></a>
            <a href="admin_achievements.php" class="nav-item"><i class="fa-solid fa-trophy"></i> <span>Achievements</span></a>
        </nav>
        <div class="nav-footer">
            <a href="../auth/logout.php" class="nav-item" style="color:#fb7185;"><i class="fa-solid fa-power-off"></i> <span>Logout</span></a>
        </div>
    </aside>

    <main class="main-content">
        <div class="header-section">
            <h1>Weekly Availability</h1>
            <p>Browse tutor and tutee free times by week. Past weeks are historical only.</p>
        </div>

        <section class="hero-banner">
            <h2>Organised by week</h2>
            <p>Each person shows merged time ranges for Mon-Fri so lecturers can scan schedules quickly.</p>
        </section>

        <div class="controls">
            <div class="week-nav">
                <a class="week-btn" href="?week=<?php echo $prevWeek->format('Y-m-d'); ?>&role=<?php echo urlencode($roleFilter); ?>"><i class="fa-solid fa-chevron-left"></i> Previous</a>
                <div class="week-title">
                    <i class="fa-solid fa-calendar-week" style="color:var(--primary);"></i>
                    <?php echo htmlspecialchars(tb_format_week_label($week_start, $week_end)); ?>
                    <?php if ($isPastWeek): ?>
                        <span class="badge badge-past">PAST - VIEW ONLY</span>
                    <?php elseif ($isFutureWeek): ?>
                        <span class="badge badge-future">FUTURE PLANNING</span>
                    <?php else: ?>
                        <span class="badge badge-current">THIS WEEK</span>
                    <?php endif; ?>
                </div>
                <a class="week-btn" href="?week=<?php echo $nextWeek->format('Y-m-d'); ?>&role=<?php echo urlencode($roleFilter); ?>">Next <i class="fa-solid fa-chevron-right"></i></a>
                <a class="week-btn" href="?week=<?php echo $thisWeek->format('Y-m-d'); ?>&role=<?php echo urlencode($roleFilter); ?>">This week</a>
            </div>
            <div class="week-nav">
                <a class="chip <?php echo $roleFilter==='all'?'active':''; ?>" href="?week=<?php echo $week_start; ?>&role=all">All</a>
                <a class="chip <?php echo $roleFilter==='tutor'?'active':''; ?>" href="?week=<?php echo $week_start; ?>&role=tutor">Tutors</a>
                <a class="chip <?php echo $roleFilter==='tutee'?'active':''; ?>" href="?week=<?php echo $week_start; ?>&role=tutee">Tutees</a>
            </div>
        </div>

        <div class="stats">
            <div class="stat"><h3>People with slots</h3><p><?php echo count($people); ?></p></div>
            <div class="stat"><h3>Tutors</h3><p><?php echo $tutorCount; ?></p></div>
            <div class="stat"><h3>Tutees</h3><p><?php echo $tuteeCount; ?></p></div>
        </div>

        <?php if (empty($people)): ?>
            <div class="empty-state">No availability saved for this week yet.</div>
        <?php else: ?>
            <?php foreach ($people as $person): ?>
                <article class="person-card">
                    <div class="person-head">
                        <div>
                            <h3><?php echo htmlspecialchars($person['full_name']); ?></h3>
                            <small><?php echo htmlspecialchars($person['program'] ?: 'Program not set'); ?></small>
                        </div>
                        <span class="role-pill <?php echo $person['role'] === 'tutor' ? 'role-tutor' : 'role-tutee'; ?>">
                            <?php echo htmlspecialchars($person['role']); ?>
                        </span>
                    </div>
                    <div class="day-grid">
                        <?php foreach ($days as $day):
                            $ranges = tb_merge_slot_ranges(isset($person['days'][$day]) ? $person['days'][$day] : array());
                        ?>
                            <div class="day-box">
                                <strong><?php echo $day; ?></strong>
                                <?php if (empty($ranges)): ?>
                                    <span class="empty">No slots</span>
                                <?php else: ?>
                                    <?php foreach ($ranges as $range): ?>
                                        <span class="slot-range"><?php echo htmlspecialchars($range); ?></span>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>
</div>
<script>
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('collapsed');
    document.getElementById('layout').classList.toggle('sidebar-collapsed');
    const icon = document.getElementById('toggleIcon');
    if (document.getElementById('sidebar').classList.contains('collapsed')) {
        icon.classList.replace('fa-bars-staggered', 'fa-chevron-right');
    } else {
        icon.classList.replace('fa-chevron-right', 'fa-bars-staggered');
    }
}
</script>
</body>
</html>
