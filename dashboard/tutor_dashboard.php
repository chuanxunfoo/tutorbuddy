<?php
session_start();
include("../config/db.php");

// This check allows the tutor session to exist alongside a tutee session
if (!isset($_SESSION['tutor_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$tutor_id = (int)$_SESSION['tutor_id'];

// Force strict Malaysia timezone for PHP
date_default_timezone_set('Asia/Kuala_Lumpur');
$malaysia_today = date('Y-m-d'); // Fetch strict Malaysia date to bypass MySQL timezone mismatch

// 1. Fetch Tutor Profile
$stmt = $conn->prepare("SELECT u.full_name, u.email, u.phone, u.program, u.semester, u.profile_image FROM users u WHERE u.user_id = ?");
$stmt->bind_param("i", $tutor_id);
$stmt->execute();
$stmt->bind_result($full_name, $email, $phone, $program, $semester, $profile_image);
$stmt->fetch();
$stmt->close();

// 2. Fetch Subjects
$subjects = array();
$subStmt = $conn->prepare("SELECT subject FROM tutor_subjects WHERE tutor_id = ?");
$subStmt->bind_param("i", $tutor_id);
$subStmt->execute();
$subStmt->bind_result($subject);
while ($subStmt->fetch()) { 
    $subjects[] = $subject; 
}
$subStmt->close();

$profileImg = !empty($profile_image) ? "../uploads/profile/" . $profile_image . '?t=' . time() : "../assets/default_profile.png";

// 3. Stats Function (UPDATED: Uses PHP's strict Malaysia date, not CURDATE())
function countSessions($conn, $tutor_id, $condition) {
    $res = $conn->query("SELECT COUNT(DISTINCT IFNULL(group_id, session_id)) AS total FROM tutor_sessions WHERE tutor_id = $tutor_id $condition");
    return ($res && $row = $res->fetch_assoc()) ? $row['total'] : 0;
}

$upcoming_count  = countSessions($conn, $tutor_id, "AND status='scheduled' AND session_date >= '$malaysia_today'");
$today_count      = countSessions($conn, $tutor_id, "AND status='scheduled' AND session_date = '$malaysia_today'");
$completed_count = countSessions($conn, $tutor_id, "AND status='completed'");

// 4. Fetch Upcoming Sessions & Group Them Intelligence (UPDATED TO BYPASS MYSQL CURDATE)
$stmt = $conn->prepare("
    SELECT ts.session_id, ts.group_id, ts.session_date, ts.start_time, ts.end_time, ts.subject, ts.venue, u.full_name 
    FROM tutor_sessions ts 
    JOIN users u ON ts.tutee_id = u.user_id 
    WHERE ts.tutor_id = ? AND ts.status = 'scheduled' AND ts.session_date >= ? 
    ORDER BY ts.session_date ASC, ts.start_time ASC
");
$stmt->bind_param("is", $tutor_id, $malaysia_today);
$stmt->execute();
$stmt->bind_result($session_id, $group_id, $date, $start, $end, $subject, $venue, $tutee_name);

$grouped_sessions = array();

while ($stmt->fetch()) {
    $days_left = (strtotime($date) - strtotime($malaysia_today)) / 86400;
    $urgency = ($days_left == 0) ? "today" : "upcoming";
    
    // Create a unique key. If it's a group session, group by group_id. If individual, group by session_id.
    $unique_key = $group_id ? 'g_' . $group_id : 's_' . $session_id;

    if (!isset($grouped_sessions[$unique_key])) {
        $grouped_sessions[$unique_key] = array(
            "date" => $date,
            "start" => $start,
            "end" => $end,
            "subject" => $subject,
            "venue" => $venue,
            "tutees" => array($tutee_name),
            "urgency" => $urgency,
            "is_group" => $group_id ? true : false
        );
    } else {
        // If the group already exists in the array, just append the new student's name
        $grouped_sessions[$unique_key]["tutees"][] = $tutee_name;
    }
}
$stmt->close();

// 5. Fetch Pending Requests Count for Notification Badge
$reqStmt = $conn->prepare("SELECT COUNT(*) FROM tutor_requests WHERE tutor_id = ? AND status = 'pending'");
$reqStmt->bind_param("i", $tutor_id);
$reqStmt->execute();
$reqStmt->bind_result($pending_requests_count);
$reqStmt->fetch();
$reqStmt->close();

// Limit to the top 5 upcoming unique sessions (whether group or individual)
$sessions = array_slice(array_values($grouped_sessions), 0, 5);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tutor Dashboard | TutorBuddy</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    
    <style>
        :root {
            /* THEME: Bright Educational Cobalt Blue */
            --primary: #0062ff; 
            --primary-light: #e5f0ff;
            --primary-dark: #004acc;
            --accent: #00b4d8; 
            
            --surface: #ffffff;
            --background: #f4f7f9;
            --text-main: #0f172a;
            --text-muted: #64748b;
            --border: #e2e8f0;
            
            /* Deep, sleek academic navy for the sidebar */
            --sidebar-bg: linear-gradient(180deg, #0a192f 0%, #002b5e 100%);
            --sidebar-width: 280px;
            --sidebar-collapsed-width: 88px;
            
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.05);
            --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.05), 0 2px 4px -1px rgba(0,0,0,0.03);
            --shadow-lg: 0 10px 25px -3px rgba(0,0,0,0.05), 0 4px 6px -2px rgba(0,0,0,0.03);
            --shadow-hover: 0 20px 25px -5px rgba(0, 98, 255, 0.15), 0 10px 10px -5px rgba(0, 98, 255, 0.05);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--background); color: var(--text-main); -webkit-font-smoothing: antialiased; }

        .layout { display: flex; min-height: 100vh; }

        /* --- SIDEBAR --- */
        .sidebar { 
            width: var(--sidebar-width); background: var(--sidebar-bg); color: #fff; 
            display: flex; flex-direction: column; padding: 32px 20px; position: fixed;
            height: 100vh; z-index: 1000; border-right: 1px solid rgba(255,255,255,0.05);
        }
        .sidebar.collapsed { width: var(--sidebar-collapsed-width); padding: 32px 16px; }

        .nav-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 40px; padding: 0 10px; }
        .nav-brand { font-size: 1.4rem; font-weight: 800; white-space: nowrap; overflow: hidden; letter-spacing: -0.02em; }
        .nav-brand span { color: #66a3ff; }
        .sidebar.collapsed .nav-brand { opacity: 0; width: 0; }

        .toggle-btn { background: rgba(255,255,255,0.1); border: none; color: #fff; width: 36px; height: 36px; border-radius: 10px; cursor: pointer; display: flex; align-items: center; justify-content: center; backdrop-filter: blur(4px); }
        .toggle-btn:hover { background: var(--primary); transform: scale(1.05); }

        .nav-menu { flex: 1; }
        .nav-item { display: flex; align-items: center; gap: 14px; padding: 14px 16px; color: #94a3b8; text-decoration: none; border-radius: 14px; font-size: 0.9rem; font-weight: 600; margin-bottom: 6px; position: relative;}
        .nav-item i { min-width: 22px; font-size: 1.1rem; text-align: center; }
        .sidebar.collapsed .nav-item span { display: none; }
        
        /* --- UPGRADED NOTIFICATION BADGE WITH SWAY & PULSE ANIMATION --- */
        @keyframes badge-pulse-sway {
            0% { transform: scale(1) rotate(0deg); box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.7); }
            25% { transform: scale(1.1) rotate(-8deg); box-shadow: 0 0 0 4px rgba(239, 68, 68, 0.3); }
            50% { transform: scale(1.1) rotate(8deg); box-shadow: 0 0 0 8px rgba(239, 68, 68, 0); }
            75% { transform: scale(1.1) rotate(-8deg); box-shadow: 0 0 0 0 rgba(239, 68, 68, 0); }
            100% { transform: scale(1) rotate(0deg); box-shadow: 0 0 0 0 rgba(239, 68, 68, 0); }
        }

        .nav-badge { 
            background: #ef4444; 
            color: white; 
            font-size: 0.75rem; 
            font-weight: 800; 
            padding: 4px 8px; 
            border-radius: 50px; 
            margin-left: auto; 
            line-height: 1;
            box-shadow: 0 2px 5px rgba(239, 68, 68, 0.5);
            display: inline-block;
            transform-origin: center;
            animation: badge-pulse-sway 2s infinite ease-in-out;
        }
        .sidebar.collapsed .nav-badge { display: none; }

        .nav-item:hover { color: #fff; background: rgba(255,255,255,0.08); transform: translateX(5px); }
        .nav-item.active { background: var(--primary); color: #fff; box-shadow: 0 4px 12px rgba(0, 98, 255, 0.3); }
        .nav-item.active::before { content: ''; position: absolute; left: -20px; top: 20%; height: 60%; width: 4px; background: #fff; border-radius: 0 4px 4px 0; }

        .nav-footer { border-top: 1px solid rgba(255,255,255,0.1); padding-top: 20px; margin-top: auto; }

        /* --- MAIN CONTENT --- */
        .main-content { flex: 1; padding: 40px 5%; margin-left: var(--sidebar-width); width: 100%; }
        .layout.sidebar-collapsed .main-content { margin-left: var(--sidebar-collapsed-width); }
        
        .greeting { font-size: 2rem; font-weight: 800; margin-bottom: 8px; letter-spacing: -0.02em; color: var(--text-main); }
        .subtitle { color: var(--text-muted); font-size: 1.05rem; font-weight: 500; margin-bottom: 35px; }

        /* --- HERO PROFILE CARD (GLASSMORPHISM) --- */
        .profile-hero { 
            position: relative; border-radius: 28px; padding: 40px; margin-bottom: 35px;
            display: grid; grid-template-columns: auto 1fr auto; gap: 35px; align-items: center;
            background: linear-gradient(135deg, #e5f0ff 0%, #ffffff 100%);
            border: 1px solid rgba(255,255,255,0.6);
            box-shadow: var(--shadow-lg);
            overflow: hidden;
        }
        /* Decorative Background Elements */
        .profile-hero::before { content: ''; position: absolute; top: -50px; right: -50px; width: 250px; height: 250px; background: linear-gradient(135deg, #99c2ff 0%, #3385ff 100%); border-radius: 50%; opacity: 0.2; z-index: 0; }
        .profile-hero::after { content: ''; position: absolute; bottom: -80px; right: 150px; width: 180px; height: 180px; background: linear-gradient(135deg, #ccf0ff 0%, #00b4d8 100%); border-radius: 50%; opacity: 0.15; z-index: 0; }
        
        .profile-content { position: relative; z-index: 1; }
        
        .profile-img { width: 110px; height: 110px; border-radius: 50%; object-fit: cover; border: 4px solid #fff; box-shadow: 0 10px 25px rgba(0, 98, 255, 0.2); position: relative; z-index: 1;}
        
        .program-tag { font-size: 0.75rem; font-weight: 800; color: var(--primary-dark); text-transform: uppercase; letter-spacing: 0.08em; background: #fff; padding: 6px 14px; border-radius: 100px; display: inline-block; margin-bottom: 12px; box-shadow: var(--shadow-sm);}
        
        .info-grid { display: flex; gap: 25px; margin-top: 16px; flex-wrap: wrap;}
        .info-item { display: flex; align-items: center; gap: 8px; font-size: 0.9rem; font-weight: 600; color: #334155; background: rgba(255,255,255,0.6); padding: 8px 16px; border-radius: 12px; backdrop-filter: blur(10px); }
        .info-item i { color: var(--primary); }

        .profile-actions { display: flex; flex-direction: column; gap: 12px; position: relative; z-index: 1; }
        
        .btn { padding: 12px 24px; border-radius: 12px; font-size: 0.9rem; font-weight: 700; cursor: pointer; border: none; text-decoration: none; text-align: center; display: inline-flex; align-items: center; justify-content: center; gap: 10px; }
        .btn-primary { background: var(--primary); color: #fff; box-shadow: 0 4px 15px rgba(0, 98, 255, 0.25); }
        .btn-primary:hover { background: var(--primary-dark); transform: translateY(-2px); box-shadow: 0 8px 25px rgba(0, 98, 255, 0.35); }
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
        .icon-blue { background: #e5f0ff; color: #0062ff; }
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
        .section-header h3 { font-size: 1.15rem; font-weight: 800; display: flex; align-items: center; gap: 10px;}
        .section-header h3 i { color: var(--primary); }

        table { width: 100%; border-collapse: separate; border-spacing: 0; }
        th { background: var(--background); text-align: left; padding: 18px 30px; font-size: 0.75rem; font-weight: 800; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.05em;}
        td { padding: 20px 30px; border-bottom: 1px solid #f1f5f9; font-size: 0.9rem; font-weight: 500; vertical-align: middle; }
        tbody tr { transition: 0.2s; }
        tbody tr:hover { background: #f4f7f9; }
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
        .status-upcoming { background: #f1f5f9; color: #475569; }
        .status-upcoming::before { content:''; width:6px; height:6px; border-radius:50%; background:#94a3b8; }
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
            <a href="tutor_dashboard.php" class="nav-item active"><i class="fa-solid fa-house"></i> <span>Dashboard</span></a>
            <a href="tutor_guidelines.php" class="nav-item"><i class="fa-solid fa-book-open"></i> <span>Guidelines</span></a>
            <a href="tutor_availability.php" class="nav-item"><i class="fa-solid fa-clock"></i> <span>Availability</span></a>
            <a href="connect.php" class="nav-item"><i class="fa-solid fa-user-plus"></i> <span>Find Tutees</span></a>
            <a href="tutor_my_schedule.php" class="nav-item"><i class="fa-solid fa-calendar-check"></i> <span>My Schedule</span></a>
            
            <a href="tutor_requests.php" class="nav-item">
                <i class="fa-solid fa-message"></i> <span>Requests</span>
                <?php if ($pending_requests_count > 0): ?>
                    <span class="nav-badge"><?php echo $pending_requests_count; ?></span>
                <?php endif; ?>
            </a>
            
            <a href="tutor_evaluation.php" class="nav-item"><i class="fa-solid fa-star"></i> <span>Evaluation</span></a>
            <a href="tutor_rewards.php" class="nav-item"><i class="fa-solid fa-award"></i> <span>Rewards</span></a>
            <a href="tutor_stats.php" class="nav-item"><i class="fa-solid fa-chart-line"></i> <span>My Stats</span></a>
        </nav>
        <div class="nav-footer">
            <a href="tutor_profile.php" class="nav-item"><i class="fa-solid fa-user-circle"></i> <span>Profile Settings</span></a>
            <a href="../auth/logout.php" class="nav-item" style="color: #fda4af;"><i class="fa-solid fa-door-open"></i> <span>Logout</span></a>
        </div>
    </aside>

    <main class="main-content">
        <div style="margin-bottom: 35px;">
            <h1 class="greeting">Dashboard Overview</h1>
            <p class="subtitle">Welcome, <?php echo htmlspecialchars($full_name); ?>. Here is a summary of your scheduled mentorships and active duties.</p>
        </div>

        <section class="profile-hero">
            <img src="<?php echo htmlspecialchars($profileImg); ?>" class="profile-img">
            <div class="profile-content">
                <span class="program-tag"><?php echo htmlspecialchars($program); ?> • Sem <?php echo htmlspecialchars($semester); ?></span>
                <h2 style="font-size: 1.5rem; font-weight: 800; color: #0a192f;"><?php echo htmlspecialchars($full_name); ?></h2>
                <div class="info-grid">
                    <div class="info-item"><i class="fa-solid fa-envelope"></i> <?php echo htmlspecialchars($email); ?></div>
                    <div class="info-item"><i class="fa-solid fa-graduation-cap"></i> <?php echo !empty($subjects) ? implode(", ", array_map('htmlspecialchars', $subjects)) : "Generalist"; ?></div>
                </div>
            </div>
            <div class="profile-actions">
                <a href="tutor_availability.php" class="btn btn-primary"><i class="fa-solid fa-calendar-plus"></i> Update Availability</a>
                <a href="tutor_profile.php" class="btn btn-outline"><i class="fa-solid fa-gear"></i> Account Settings</a>
            </div>
        </section>

        <div class="stats-wrapper">
            <div class="stat-card">
                <div class="stat-info">
                    <span class="stat-label">Upcoming Sessions</span>
                    <span class="stat-val"><?php echo $upcoming_count; ?></span>
                </div>
                <div class="stat-icon icon-blue"><i class="fa-solid fa-calendar-days"></i></div>
            </div>
            <div class="stat-card">
                <div class="stat-info">
                    <span class="stat-label">Scheduled Today</span>
                    <span class="stat-val" style="color: var(--primary);"><?php echo $today_count; ?></span>
                </div>
                <div class="stat-icon icon-rose"><i class="fa-solid fa-bell <?php echo ($today_count > 0) ? 'bell-ringing' : ''; ?>"></i></div>
            </div>
            <div class="stat-card">
                <div class="stat-info">
                    <span class="stat-label">Completed Sessions</span>
                    <span class="stat-val"><?php echo $completed_count; ?></span>
                </div>
                <div class="stat-icon icon-emerald"><i class="fa-solid fa-check-double"></i></div>
            </div>
        </div>

        <section class="schedule-section">
            <div class="section-header">
                <h3><i class="fa-solid fa-list-check"></i> Next Up on Your Schedule</h3>
                <a href="tutor_my_schedule.php" class="btn btn-outline" style="padding: 8px 16px; font-size: 0.8rem; border-radius: 8px;">See Full Schedule</a>
            </div>
            
            <div style="overflow-x: auto;">
                <?php if (count($sessions) === 0): ?>
                    <div style="text-align:center; padding: 60px 20px; color: var(--text-muted);">
                        <div style="background: var(--background); width: 80px; height: 80px; border-radius: 50%; display: grid; place-items: center; margin: 0 auto 15px;">
                            <i class="fa-regular fa-calendar-xmark" style="font-size:2rem; color: #94a3b8;"></i>
                        </div>
                        <h4 style="color: var(--text-main); margin-bottom: 5px;">Your schedule is clear!</h4>
                        <p style="font-size: 0.9rem;">You don't have any upcoming sessions right now.</p>
                    </div>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Date & Time</th>
                                <th>Subject Focus</th>
                                <th>Mentee(s)</th>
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
                                                    <span style="font-weight: 800; color: var(--text-main); font-size: 0.85rem;">Group Session (<?php echo count($s['tutees']); ?> Students)</span>
                                                    <span style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600;"><?php echo htmlspecialchars(implode(', ', $s['tutees'])); ?></span>
                                                </div>
                                            <?php else: ?>
                                                <div class="tutee-icon-wrapper"><i class="fa-solid fa-user-graduate"></i></div>
                                                <span style="font-weight: 700; color: var(--text-main);"><?php echo htmlspecialchars($s['tutees'][0]); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td style="color: var(--text-muted); font-weight: 600;"><i class="fa-solid fa-map-pin" style="margin-right: 6px; color: var(--primary);"></i> <?php echo htmlspecialchars($s['venue']); ?></td>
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