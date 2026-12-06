<?php
session_start();
include("../config/db.php");

// Force strict Malaysia timezone
date_default_timezone_set('Asia/Kuala_Lumpur');
$malaysia_today = date('Y-m-d'); // Fetch strict Malaysia date

// This check allows the tutee session to exist alongside a tutor session
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'tutee') {
    header("Location: ../auth/login.php");
    exit();
}

$tutee_id = (int)$_SESSION['user_id'];

// 1. Fetch Tutee Info
$stmt = $conn->prepare("SELECT u.full_name, u.email, u.phone, u.program, u.semester, u.profile_image FROM users u WHERE u.user_id = ?");
$stmt->bind_param("i", $tutee_id);
$stmt->execute();
$stmt->bind_result($full_name, $email, $phone, $program, $semester, $profile_image);
$stmt->fetch();
$stmt->close();

// 2. Fetch Learning Goals
$learning_subjects = array();
$subStmt = $conn->prepare("SELECT subjects FROM tutee_details WHERE user_id = ?");
$subStmt->bind_param("i", $tutee_id);
$subStmt->execute();
$subStmt->bind_result($subs_string);
if ($subStmt->fetch() && !empty($subs_string)) {
    $learning_subjects = explode(',', $subs_string);
}
$subStmt->close();

$profileImg = !empty($profile_image) ? "../uploads/profile/" . $profile_image . '?t=' . time() : "../assets/default_profile.png";

// 3. Helper for counts (Using PHP's strict timezone date)
function countSessions($conn, $tutee_id, $condition) {
    $res = $conn->query("SELECT COUNT(DISTINCT session_id) AS total FROM tutor_sessions WHERE tutee_id = $tutee_id $condition");
    return ($res && $row = $res->fetch_assoc()) ? $row['total'] : 0;
}
$upcoming_count  = countSessions($conn, $tutee_id, "AND status='scheduled' AND session_date >= '$malaysia_today'");
$today_count     = countSessions($conn, $tutee_id, "AND status='scheduled' AND session_date = '$malaysia_today'");
$completed_count = countSessions($conn, $tutee_id, "AND status='completed'");

// 4. Fetch Sessions (Using PHP's strict timezone date)
$sessions = array();
$stmt = $conn->prepare("
    SELECT ts.session_id, ts.session_date, ts.start_time, ts.end_time, ts.subject, ts.venue, u.full_name, ts.group_id 
    FROM tutor_sessions ts 
    JOIN users u ON ts.tutor_id = u.user_id 
    WHERE ts.tutee_id = ? AND ts.status = 'scheduled' AND ts.session_date >= ? 
    ORDER BY ts.session_date ASC, ts.start_time ASC 
    LIMIT 5
");
$stmt->bind_param("is", $tutee_id, $malaysia_today);
$stmt->execute();
$stmt->bind_result($session_id, $date, $start, $end, $subject, $venue, $tutor_name, $group_id);
while ($stmt->fetch()) {
    $days_left = (strtotime($date) - strtotime($malaysia_today)) / 86400;
    $urgency = ($days_left == 0) ? "today" : "upcoming";
    $sessions[] = array(
        "id" => $session_id, 
        "date" => $date,
        "start" => $start,
        "end" => $end,
        "subject" => $subject,
        "venue" => $venue,
        "tutor" => $tutor_name,
        "urgency" => $urgency,
        "is_group" => $group_id ? true : false
    );
}
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tutee Dashboard | TutorBuddy</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    
    <style>
        :root {
            /* THEME: Bright Educational Yellow */
            --primary: #f59e0b; /* Amber 500 */
            --primary-light: #fef3c7; /* Amber 100 */
            --primary-dark: #b45309; /* Amber 700 */
            --accent: #fbb6ce; 
            
            --surface: #ffffff;
            --background: #f8fafc;
            --text-main: #0f172a;
            --text-muted: #64748b;
            --border: #e2e8f0;
            
            /* Deep, sleek warm sidebar */
            --sidebar-bg: linear-gradient(180deg, #facc15 0%, #f59e0b 100%);
            --sidebar-text: #422006;
            --sidebar-text-muted: #713f12;
            --sidebar-width: 280px;
            --sidebar-collapsed-width: 88px;
            
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.05);
            --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.05), 0 2px 4px -1px rgba(0,0,0,0.03);
            --shadow-lg: 0 10px 25px -3px rgba(0,0,0,0.05), 0 4px 6px -2px rgba(0,0,0,0.03);
            --shadow-hover: 0 20px 25px -5px rgba(245, 158, 11, 0.15), 0 10px 10px -5px rgba(245, 158, 11, 0.05);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--background); color: var(--text-main); -webkit-font-smoothing: antialiased; }

        .layout { display: flex; min-height: 100vh; }

        /* --- SIDEBAR --- */
        .sidebar { 
            width: var(--sidebar-width); background: var(--sidebar-bg); color: var(--sidebar-text); 
            display: flex; flex-direction: column; padding: 32px 20px; position: fixed;
            height: 100vh; z-index: 1000; box-shadow: 4px 0 20px rgba(245, 158, 11, 0.15);
        }
        .sidebar.collapsed { width: var(--sidebar-collapsed-width); padding: 32px 16px; }

        .nav-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 40px; padding: 0 10px; }
        .nav-brand { font-size: 1.4rem; font-weight: 900; white-space: nowrap; overflow: hidden; letter-spacing: -0.02em; color: var(--sidebar-text); }
        .nav-brand span { color: #ffffff; text-shadow: 0 2px 4px rgba(0,0,0,0.1);}
        .sidebar.collapsed .nav-brand { opacity: 0; width: 0; }

        .toggle-btn { background: rgba(255,255,255,0.25); border: none; color: var(--sidebar-text); width: 36px; height: 36px; border-radius: 10px; cursor: pointer; display: flex; align-items: center; justify-content: center; backdrop-filter: blur(4px); }
        .toggle-btn:hover { background: rgba(255,255,255,0.4); transform: scale(1.05); }

        .nav-menu { flex: 1; }
        .nav-item { display: flex; align-items: center; gap: 14px; padding: 14px 16px; color: var(--sidebar-text-muted); text-decoration: none; border-radius: 14px; font-size: 0.9rem; font-weight: 700; margin-bottom: 6px; position: relative;}
        .nav-item i { min-width: 22px; font-size: 1.1rem; text-align: center; }
        .sidebar.collapsed .nav-item span { display: none; }
        
        .nav-item:hover { color: var(--sidebar-text); background: rgba(255,255,255,0.3); transform: translateX(5px); }
        .nav-item.active { background: #ffffff; color: var(--primary-dark); box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        .nav-item.active::before { content: ''; position: absolute; left: -20px; top: 20%; height: 60%; width: 4px; background: #ffffff; border-radius: 0 4px 4px 0; }

        .nav-footer { border-top: 1px solid rgba(0,0,0,0.05); padding-top: 20px; margin-top: auto; }

        /* --- MAIN CONTENT --- */
        .main-content { flex: 1; padding: 40px 5%; margin-left: var(--sidebar-width); width: 100%; }
        .layout.sidebar-collapsed .main-content { margin-left: var(--sidebar-collapsed-width); }
        
        .greeting { font-size: 2rem; font-weight: 800; margin-bottom: 8px; letter-spacing: -0.02em; color: var(--text-main); }
        .subtitle { color: var(--text-muted); font-size: 1.05rem; font-weight: 500; margin-bottom: 35px; }

        /* --- HERO PROFILE CARD (GLASSMORPHISM) --- */
        .profile-hero { 
            position: relative; border-radius: 28px; padding: 40px; margin-bottom: 35px;
            display: grid; grid-template-columns: auto 1fr auto; gap: 35px; align-items: center;
            background: linear-gradient(135deg, #fffbeb 0%, #ffffff 100%);
            border: 1px solid rgba(245, 158, 11, 0.2);
            box-shadow: var(--shadow-lg);
            overflow: hidden;
        }
        /* Decorative Background Elements */
        .profile-hero::before { content: ''; position: absolute; top: -50px; right: -50px; width: 250px; height: 250px; background: linear-gradient(135deg, #fde68a 0%, #f59e0b 100%); border-radius: 50%; opacity: 0.15; z-index: 0; }
        .profile-hero::after { content: ''; position: absolute; bottom: -80px; right: 150px; width: 180px; height: 180px; background: linear-gradient(135deg, #fef3c7 0%, #fbbf24 100%); border-radius: 50%; opacity: 0.2; z-index: 0; }
        
        .profile-content { position: relative; z-index: 1; }
        
        .profile-img { width: 110px; height: 110px; border-radius: 50%; object-fit: cover; border: 4px solid #fff; box-shadow: 0 10px 25px rgba(245, 158, 11, 0.2); position: relative; z-index: 1;}
        
        .program-tag { font-size: 0.75rem; font-weight: 800; color: var(--primary-dark); text-transform: uppercase; letter-spacing: 0.08em; background: #fff; padding: 6px 14px; border-radius: 100px; display: inline-block; margin-bottom: 12px; box-shadow: var(--shadow-sm);}
        
        .info-grid { display: flex; gap: 25px; margin-top: 16px; flex-wrap: wrap;}
        .info-item { display: flex; align-items: center; gap: 8px; font-size: 0.9rem; font-weight: 600; color: #334155; background: rgba(255,255,255,0.6); padding: 8px 16px; border-radius: 12px; backdrop-filter: blur(10px); }
        .info-item i { color: var(--primary-dark); }

        .profile-actions { display: flex; flex-direction: column; gap: 12px; position: relative; z-index: 1; }
        
        .btn { padding: 12px 24px; border-radius: 12px; font-size: 0.9rem; font-weight: 700; cursor: pointer; border: none; text-decoration: none; text-align: center; display: inline-flex; align-items: center; justify-content: center; gap: 10px; }
        .btn-primary { background: var(--primary); color: #fff; box-shadow: 0 4px 15px rgba(245, 158, 11, 0.25); text-shadow: 0 1px 2px rgba(0,0,0,0.1); }
        .btn-primary:hover { background: var(--primary-dark); transform: translateY(-2px); box-shadow: 0 8px 25px rgba(245, 158, 11, 0.35); }
        .btn-outline { background: #fff; color: var(--text-main); box-shadow: var(--shadow-sm); border: 1px solid transparent;}
        .btn-outline:hover { background: var(--background); border-color: var(--border); transform: translateY(-2px); }

        /* --- STATS CARDS --- */
        .stats-wrapper { display: grid; grid-template-columns: repeat(3, 1fr); gap: 24px; margin-bottom: 40px; }
        .stat-card { 
            background: var(--surface); padding: 28px 24px; border-radius: 24px; 
            border: 1px solid var(--border); box-shadow: var(--shadow-sm);
            display: flex; align-items: flex-start; justify-content: space-between;
        }
        .stat-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-hover); border-color: var(--primary-light); }
        
        .stat-info { display: flex; flex-direction: column; }
        .stat-label { font-size: 0.8rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 8px;}
        .stat-val { font-size: 2.5rem; font-weight: 800; color: var(--text-main); line-height: 1; }
        
        .stat-icon { width: 56px; height: 56px; border-radius: 18px; display: grid; place-items: center; font-size: 1.5rem; }
        .icon-yellow { background: var(--primary-light); color: var(--primary-dark); }
        .icon-rose { background: #ffe4e6; color: #e11d48; }
        .icon-emerald { background: #d1fae5; color: #059669; }

        /* Animation for the bell */
        @keyframes bell-jiggle {
            0% { transform: rotate(0); }
            15% { transform: rotate(15deg); }
            30% { transform: rotate(-15deg); }
            45% { transform: rotate(10deg); }
            60% { transform: rotate(-10deg); }
            75% { transform: rotate(5deg); }
            85% { transform: rotate(-5deg); }
            100% { transform: rotate(0); }
        }
        .bell-ringing { animation: bell-jiggle 2s infinite ease-in-out; transform-origin: top center; display: inline-block; }

        /* --- SCHEDULE TABLE --- */
        .schedule-section { background: var(--surface); border: 1px solid var(--border); border-radius: 24px; box-shadow: var(--shadow-sm); overflow: hidden; }
        .section-header { padding: 24px 30px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; background: #fff; }
        .section-header h3 { font-size: 1.15rem; font-weight: 800; display: flex; align-items: center; gap: 10px; color: var(--text-main);}
        .section-header h3 i { color: var(--primary-dark); }

        table { width: 100%; border-collapse: separate; border-spacing: 0; }
        th { background: var(--background); text-align: left; padding: 18px 30px; font-size: 0.75rem; font-weight: 800; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.05em;}
        td { padding: 20px 30px; border-bottom: 1px solid #f1f5f9; font-size: 0.9rem; font-weight: 500; vertical-align: middle; }
        tbody tr { transition: 0.2s; }
        tbody tr:hover { background: #fcfdfa; } /* Very slight yellow tint on hover */
        tbody tr:last-child td { border-bottom: none; }

        .time-block { display: flex; flex-direction: column; gap: 4px; }
        .date-text { font-weight: 700; color: var(--text-main); }
        .time-text { font-size: 0.8rem; color: var(--text-muted); font-weight: 600;}

        /* Modern Group/Individual Display */
        .tutee-block { display: flex; align-items: center; gap: 12px; }
        .tutee-icon-wrapper { width: 40px; height: 40px; border-radius: 12px; background: var(--primary-light); color: var(--primary-dark); display: grid; place-items: center; font-size: 1rem; }
        
        .status-pill { padding: 6px 14px; border-radius: 8px; font-size: 0.75rem; font-weight: 700; display: inline-flex; align-items: center; gap: 6px; }
        .status-today { background: #fee2e2; color: #b91c1c; }
        .status-today::before { content:''; width:6px; height:6px; border-radius:50%; background:#ef4444; }
        .status-upcoming { background: #f0fdf4; color: #166534; }
        .status-upcoming::before { content:''; width:6px; height:6px; border-radius:50%; background:#22c55e; }
        
        @media (max-width: 900px) {
            .profile-hero { grid-template-columns: 1fr; text-align: center; }
            .profile-img { margin: 0 auto; }
            .info-grid { justify-content: center; }
            .stats-wrapper { grid-template-columns: 1fr; }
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
            <a href="tutee_dashboard.php" class="nav-item active"><i class="fa-solid fa-house"></i> <span>Dashboard</span></a>
            <a href="tutee_guidelines.php" class="nav-item"><i class="fa-solid fa-book-open"></i> <span>Guidelines</span></a>
            <a href="tutee_availability.php" class="nav-item"><i class="fa-solid fa-clock"></i> <span>Availability</span></a>
            <a href="connect.php" class="nav-item"><i class="fa-solid fa-users"></i> <span>Find Tutor</span></a>
            <a href="tutee_my_schedule.php" class="nav-item"><i class="fa-solid fa-calendar-check"></i> <span>My Learning</span></a>
            <a href="tutee_requests.php" class="nav-item"><i class="fa-solid fa-envelope"></i> <span>Requests</span></a>
            <a href="tutee_evaluation.php" class="nav-item"><i class="fa-solid fa-star"></i> <span>Evaluation</span></a>
        </nav>
        <div class="nav-footer">
            <a href="tutee_profile.php" class="nav-item"><i class="fa-solid fa-user-circle"></i> <span>Profile Settings</span></a>
            <a href="../auth/logout.php" class="nav-item" style="color: #713f12;"><i class="fa-solid fa-door-open"></i> <span>Logout</span></a>
        </div>
    </aside>

    <main class="main-content">
        <div style="margin-bottom: 35px;">
            <h1 class="greeting">Learning Overview</h1>
            <p class="subtitle">Welcome back, <?php echo htmlspecialchars($full_name); ?>. Here is a summary of your scheduled learning and academic goals.</p>
        </div>

        <section class="profile-hero">
            <img src="<?php echo htmlspecialchars($profileImg); ?>" class="profile-img">
            <div class="profile-content">
                <span class="program-tag"><?php echo htmlspecialchars($program); ?> • Sem <?php echo htmlspecialchars($semester); ?></span>
                <h2 style="font-size: 1.5rem; font-weight: 800; color: var(--text-main);"><?php echo htmlspecialchars($full_name); ?></h2>
                <div class="info-grid">
                    <div class="info-item"><i class="fa-solid fa-envelope"></i> <?php echo htmlspecialchars($email); ?></div>
                    <div class="info-item"><i class="fa-solid fa-book-bookmark"></i> Active Goals: <?php echo !empty($learning_subjects) ? implode(", ", array_map('htmlspecialchars', $learning_subjects)) : "General Studies"; ?></div>
                </div>
            </div>
            <div class="profile-actions">
                <a href="tutee_availability.php" class="btn btn-primary"><i class="fa-solid fa-calendar-plus"></i> Update Availability</a>
                <a href="tutee_profile.php" class="btn btn-outline"><i class="fa-solid fa-gear"></i> Account Settings</a>
            </div>
        </section>

        <div class="stats-wrapper">
            <div class="stat-card">
                <div class="stat-info">
                    <span class="stat-label">Upcoming Lessons</span>
                    <span class="stat-val"><?php echo $upcoming_count; ?></span>
                </div>
                <div class="stat-icon icon-yellow"><i class="fa-solid fa-calendar-days"></i></div>
            </div>
            <div class="stat-card">
                <div class="stat-info">
                    <span class="stat-label">Lessons Today</span>
                    <span class="stat-val" style="color: var(--primary-dark);"><?php echo $today_count; ?></span>
                </div>
                <div class="stat-icon icon-rose"><i class="fa-solid fa-bell <?php echo ($today_count > 0) ? 'bell-ringing' : ''; ?>"></i></div>
            </div>
            <div class="stat-card">
                <div class="stat-info">
                    <span class="stat-label">Hours Completed</span>
                    <span class="stat-val"><?php echo $completed_count; ?></span>
                </div>
                <div class="stat-icon icon-emerald"><i class="fa-solid fa-check-double"></i></div>
            </div>
        </div>

        <section class="schedule-section">
            <div class="section-header">
                <h3><i class="fa-solid fa-list-check"></i> Next Up on Your Schedule</h3>
                <a href="tutee_my_schedule.php" class="btn btn-outline" style="padding: 8px 16px; font-size: 0.8rem; border-radius: 8px;">See Full Schedule</a>
            </div>
            
            <div style="overflow-x: auto;">
                <?php if (count($sessions) === 0): ?>
                    <div style="text-align:center; padding: 60px 20px; color: var(--text-muted);">
                        <div style="background: var(--background); width: 80px; height: 80px; border-radius: 50%; display: grid; place-items: center; margin: 0 auto 15px;">
                            <i class="fa-regular fa-calendar-xmark" style="font-size:2rem; color: #cbd5e1;"></i>
                        </div>
                        <h4 style="color: var(--text-main); margin-bottom: 5px;">Your schedule is clear!</h4>
                        <p style="font-size: 0.9rem;">You don't have any upcoming sessions scheduled right now.</p>
                    </div>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Date & Time</th>
                                <th>Subject Focus</th>
                                <th>Your Tutor</th>
                                <th>Location</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sessions as $s): ?>
                                <tr>
                                    <td>
                                        <div class="time-block">
                                            <span class="date-text"><?php echo date("l, d M", strtotime($s['date'])); ?></span>
                                            <span class="time-text"><?php echo date("h:i A", strtotime($s['start'])) . " - " . date("h:i A", strtotime($s['end'])); ?></span>
                                        </div>
                                    </td>
                                    <td><strong style="color: var(--primary-dark);"><?php echo htmlspecialchars($s['subject']); ?></strong></td>
                                    <td>
                                        <div class="tutee-block">
                                            <?php if ($s['is_group']): ?>
                                                <div class="tutee-icon-wrapper"><i class="fa-solid fa-users"></i></div>
                                                <div style="display:flex; flex-direction:column; gap:2px;">
                                                    <span style="font-weight: 800; color: var(--text-main); font-size: 0.85rem;"><?php echo htmlspecialchars($s['tutor']); ?></span>
                                                    <span style="font-size: 0.7rem; color: var(--text-muted); font-weight: 700; text-transform: uppercase;">Group Session</span>
                                                </div>
                                            <?php else: ?>
                                                <div class="tutee-icon-wrapper"><i class="fa-solid fa-chalkboard-user"></i></div>
                                                <div style="display:flex; flex-direction:column; gap:2px;">
                                                    <span style="font-weight: 800; color: var(--text-main); font-size: 0.85rem;"><?php echo htmlspecialchars($s['tutor']); ?></span>
                                                    <span style="font-size: 0.7rem; color: var(--text-muted); font-weight: 700; text-transform: uppercase;">1-on-1 Session</span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td style="color: var(--text-muted); font-weight: 600;"><i class="fa-solid fa-map-pin" style="margin-right: 6px; color: var(--primary-dark);"></i> <?php echo htmlspecialchars($s['venue']); ?></td>
                                    <td>
                                        <span class="status-pill <?php echo ($s['urgency'] == 'today') ? 'status-today' : 'status-upcoming'; ?>">
                                            <?php echo ($s['urgency'] == 'today') ? 'Happening Today' : 'Upcoming'; ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </section>
    </main>
</div>

<script>
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const layout = document.getElementById('layout');
    const icon = document.getElementById('toggleIcon');
    
    sidebar.classList.toggle('collapsed');
    layout.classList.toggle('sidebar-collapsed');
    
    if (sidebar.classList.contains('collapsed')) {
        icon.classList.replace('fa-bars-staggered', 'fa-chevron-right');
    } else {
        icon.classList.replace('fa-chevron-right', 'fa-bars-staggered');
    }
}
</script>
</body>
</html>