<?php
session_start();
include("../config/db.php");

// Force strict Malaysia timezone for accurate time comparisons
date_default_timezone_set('Asia/Kuala_Lumpur');
$current_time = date('Y-m-d H:i:s'); 
$current_timestamp = time();

if (!isset($_SESSION['tutor_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$tutor_id = (int)$_SESSION['tutor_id'];
$message = "";

/* =========================
   AUTO-CREATE ATTENDANCE COLUMN IF MISSING
========================= */
$colCheck = $conn->query("SHOW COLUMNS FROM tutor_sessions LIKE 'attendance_status'");
if ($colCheck->num_rows == 0) {
    $conn->query("ALTER TABLE tutor_sessions ADD attendance_status ENUM('present', 'absent') DEFAULT 'present'");
}

/* =========================
   TOGGLE ATTENDANCE (AJAX)
========================= */
if (isset($_POST['ajax_toggle_attendance'])) {
    $sid = (int)$_POST['session_id'];
    $new_status = $_POST['status'] === 'absent' ? 'absent' : 'present';
    $chk = $conn->prepare("SELECT COUNT(*) FROM tutor_sessions WHERE session_id=? AND tutor_id=? AND CONCAT(session_date, ' ', start_time) <= ? AND DATE_ADD(CONCAT(session_date, ' ', end_time), INTERVAL 30 MINUTE) >= ?");
    $chk->bind_param("iiss", $sid, $tutor_id, $current_time, $current_time);
    $chk->execute();
    $chk->bind_result($valid);
    $chk->fetch();
    $chk->close();
    if ($valid > 0) {
        $upd = $conn->prepare("UPDATE tutor_sessions SET attendance_status=? WHERE session_id=? AND tutor_id=?");
        $upd->bind_param("sii", $new_status, $sid, $tutor_id);
        $upd->execute();
        echo "success";
    } else { echo "invalid_time"; }
    exit;
}

/* =========================
   AUTO COMPLETE SESSIONS
========================= */
$conn->query("UPDATE tutor_sessions SET status='completed' WHERE tutor_id=$tutor_id AND status='scheduled' AND DATE_ADD(CONCAT(session_date, ' ', end_time), INTERVAL 30 MINUTE) <= '$current_time'");

/* =========================
   ACTION HANDLERS
========================= */
if (isset($_POST['cancel_group'])) {
    $gid = (int)$_POST['group_id'];
    $conn->query("UPDATE tutor_sessions SET status='cancelled' WHERE group_id=$gid AND tutor_id=$tutor_id AND status='scheduled'");
    $message = "Group session successfully cancelled.";
}
if (isset($_POST['cancel_individual'])) {
    $sid = (int)$_POST['session_id'];
    $conn->query("UPDATE tutor_sessions SET status='cancelled' WHERE session_id=$sid AND tutor_id=$tutor_id AND status='scheduled'");
    $message = "Session successfully cancelled.";
}
if (isset($_POST['update_group'])) {
    $gid   = (int)$_POST['group_id'];
    $date  = $_POST['session_date']; 
    $start = $_POST['start_time']; 
    $end   = $_POST['end_time']; 
    $venue = trim($_POST['venue']);
    $u = $conn->prepare("UPDATE tutor_sessions SET session_date=?, start_time=?, end_time=?, venue=? WHERE group_id=? AND tutor_id=? AND status='scheduled'");
    $u->bind_param("ssssii", $date, $start, $end, $venue, $gid, $tutor_id); $u->execute(); $u->close();
    $message = "Group schedule updated successfully.";
}
if (isset($_POST['update_individual'])) {
    $sid   = (int)$_POST['session_id'];
    $date  = $_POST['session_date']; 
    $start = $_POST['start_time']; 
    $end   = $_POST['end_time']; 
    $venue = trim($_POST['venue']);
    $u = $conn->prepare("UPDATE tutor_sessions SET session_date=?, start_time=?, end_time=?, venue=? WHERE session_id=? AND tutor_id=? AND status='scheduled'");
    $u->bind_param("ssssii", $date, $start, $end, $venue, $sid, $tutor_id); $u->execute(); $u->close();
    $message = "Session schedule updated successfully.";
}
if (isset($_POST['remove_tutee'])) {
    $remove_sid = (int)$_POST['remove_sid'];
    $gid = !empty($_POST['group_id']) ? (int)$_POST['group_id'] : null;
    if ($gid) {
        $conn->query("DELETE FROM tutor_sessions WHERE session_id=$remove_sid AND tutor_id=$tutor_id");
        $c_res = $conn->query("SELECT session_id FROM tutor_sessions WHERE group_id=$gid");
        if ($c_res->num_rows == 1) {
            $last_row = $c_res->fetch_assoc();
            $conn->query("UPDATE tutor_sessions SET group_id=NULL WHERE session_id=".$last_row['session_id']);
        }
        $message = "Student removed from the group.";
    } else {
        $conn->query("UPDATE tutor_sessions SET status='cancelled' WHERE session_id=$remove_sid AND tutor_id=$tutor_id AND status='scheduled'");
        $message = "Session cancelled (student removed).";
    }
}
if (isset($_POST['add_tutee'])) {
    $base_sid = (int)$_POST['base_sid'];
    $new_tutee_id = (int)$_POST['new_tutee_id'];
    $s_res = $conn->query("SELECT * FROM tutor_sessions WHERE session_id=$base_sid AND tutor_id=$tutor_id");
    if ($s_res->num_rows > 0) {
        $base = $s_res->fetch_assoc(); $gid = $base['group_id'];
        if (!$gid) { $gid = time(); $conn->query("UPDATE tutor_sessions SET group_id=$gid WHERE session_id=$base_sid"); }
        $ins = $conn->prepare("INSERT INTO tutor_sessions (group_id, session_date, start_time, end_time, venue, status, subject, tutor_id, tutee_id) VALUES (?,?,?,?,?,?,?,?,?)");
        $status = 'scheduled'; $ins->bind_param("issssssii", $gid, $base['session_date'], $base['start_time'], $base['end_time'], $base['venue'], $status, $base['subject'], $tutor_id, $new_tutee_id);
        $ins->execute(); $message = "Student successfully added to session.";
    }
}

/* =========================
   FETCHING DATA
========================= */
$tuteesList = array();
$t_res = $conn->query("SELECT u.user_id, u.full_name, td.subjects FROM users u LEFT JOIN tutee_details td ON u.user_id = td.user_id WHERE u.role='tutee' AND u.is_approved=1 ORDER BY u.full_name");
while ($r = $t_res->fetch_assoc()) { $tuteesList[] = $r; }

$tuteeAvails = array();
$avail_res = $conn->query("SELECT a.user_id, a.day_of_week, a.time_slot, a.week_start FROM availability a JOIN users u ON a.user_id = u.user_id WHERE u.role = 'tutee' AND u.is_approved = 1");
while ($ar = $avail_res->fetch_assoc()) { $tuteeAvails[$ar['user_id']][] = $ar; }

function isTuteeAvailable($tutee_id, $session_date, $start_time, $end_time, $tuteeAvails) {
    if (!isset($tuteeAvails[$tutee_id])) return false;
    $dayOfWeek = date('l', strtotime($session_date)); 
    $s_start = strtotime($start_time); $s_end = strtotime($end_time);
    $w = date('w', strtotime($session_date)); $offset = ($w == 0) ? 6 : $w - 1;
    $session_week_start = date('Y-m-d', strtotime("-$offset days", strtotime($session_date)));
    $intervals = array();
    foreach ($tuteeAvails[$tutee_id] as $av) {
        if ($av['day_of_week'] === $dayOfWeek && $av['week_start'] === $session_week_start) {
            $parts = explode('-', $av['time_slot']);
            if (count($parts) == 2) { $intervals[] = array(strtotime(trim($parts[0])), strtotime(trim($parts[1]))); }
        }
    }
    if (empty($intervals)) return false;
    usort($intervals, function($a, $b) { return $a[0] - $b[0]; });
    $merged = array(); $current = $intervals[0];
    for ($i = 1; $i < count($intervals); $i++) {
        if ($intervals[$i][0] <= $current[1]) { if ($intervals[$i][1] > $current[1]) $current[1] = $intervals[$i][1]; }
        else { $merged[] = $current; $current = $intervals[$i]; }
    }
    $merged[] = $current;
    foreach ($merged as $block) { if ($block[0] <= $s_start && $block[1] >= $s_end) return true; }
    return false;
}

$evaluatedSessions = array();
$evalStmt = $conn->prepare("SELECT session_id FROM tutee_evaluations WHERE tutor_id=?");
$evalStmt->bind_param("i", $tutor_id); $evalStmt->execute(); $evalStmt->bind_result($eval_sid);
while ($evalStmt->fetch()) { $evaluatedSessions[] = (int)$eval_sid; }
$evalStmt->close();

$groupedSessions = array();
$stmt = $conn->prepare("SELECT ts.session_id, ts.group_id, ts.subject, ts.session_date, ts.start_time, ts.end_time, ts.venue, ts.status, ts.tutee_id, u.full_name, IFNULL(ts.attendance_status, 'present') as att_status FROM tutor_sessions ts LEFT JOIN users u ON ts.tutee_id = u.user_id WHERE ts.tutor_id=? AND ts.group_id IS NOT NULL ORDER BY ts.session_date DESC, ts.start_time DESC");
$stmt->bind_param("i", $tutor_id); $stmt->execute(); $stmt->bind_result($sid, $gid, $subject, $date, $start, $end, $venue, $status, $tutee_id, $tutee_name, $att_status);
while ($stmt->fetch()) {
    if(!isset($groupedSessions[$gid])){ $groupedSessions[$gid] = array('group_id' => $gid, 'subject' => $subject, 'date' => $date, 'start' => $start, 'end' => $end, 'venue' => $venue, 'status' => $status, 'session_ids' => array(), 'tutees' => array()); }
    $groupedSessions[$gid]['session_ids'][] = $sid;
    if ($tutee_id) { $groupedSessions[$gid]['tutees'][] = array('sid' => $sid, 'name' => $tutee_name, 'uid' => $tutee_id, 'att' => $att_status); }
}
$stmt->close();

$individualSessions = array();
$stmt2 = $conn->prepare("SELECT ts.session_id, ts.subject, ts.session_date, ts.start_time, ts.end_time, ts.venue, ts.status, ts.tutee_id, u.full_name, IFNULL(ts.attendance_status, 'present') as att_status FROM tutor_sessions ts LEFT JOIN users u ON ts.tutee_id = u.user_id WHERE ts.tutor_id=? AND ts.group_id IS NULL ORDER BY ts.session_date DESC, ts.start_time DESC");
$stmt2->bind_param("i", $tutor_id); $stmt2->execute(); $stmt2->bind_result($sid, $subject, $date, $start, $end, $venue, $status, $tutee_id, $tutee_name, $att_status);
while ($stmt2->fetch()) { $individualSessions[] = array('sid' => $sid, 'subject' => $subject, 'date' => $date, 'start' => $start, 'end' => $end, 'venue' => $venue, 'status' => $status, 'tutee_id' => $tutee_id, 'tutee_name' => $tutee_name, 'att' => $att_status); }
$stmt2->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Schedule | TutorBuddy</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    
    <style>
        :root {
            --primary: #0062ff; --primary-light: #e5f0ff; --primary-dark: #004acc;
            --surface: #ffffff; --background: #f4f7f9; --text-main: #0f172a;
            --text-muted: #64748b; --border: #e2e8f0;
            --sidebar-bg: linear-gradient(180deg, #0a192f 0%, #002b5e 100%);
            --sidebar-width: 280px; --sidebar-collapsed-width: 88px;
            --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.05); --shadow-lg: 0 10px 25px -3px rgba(0,0,0,0.05);
            --success: #16a34a; --danger: #ef4444;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--background); color: var(--text-main); -webkit-font-smoothing: antialiased; overflow-x: hidden;}
        .layout { display: flex; min-height: 100vh; }

        /* --- SIDEBAR --- */
        .sidebar { width: var(--sidebar-width); background: var(--sidebar-bg); color: #fff; display: flex; flex-direction: column; padding: 32px 20px; position: fixed; height: 100vh; z-index: 1000; border-right: 1px solid rgba(255,255,255,0.05); }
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
        .nav-item:hover { color: #fff; background: rgba(255,255,255,0.08); transform: translateX(5px); }
        .nav-item.active { background: var(--primary); color: #fff; box-shadow: 0 4px 12px rgba(0, 98, 255, 0.3); }
        .nav-footer { border-top: 1px solid rgba(255,255,255,0.1); padding-top: 20px; margin-top: auto; }

        /* --- MAIN --- */
        .main-content { flex: 1; padding: 40px 5%; margin-left: var(--sidebar-width); width: 100%; position: relative;}
        .layout.sidebar-collapsed .main-content { margin-left: var(--sidebar-collapsed-width); }

        .header-section { margin-bottom: 32px; }
        .header-section h1 { font-size: 2.2rem; font-weight: 800; color: var(--text-main); letter-spacing: -0.02em; }
        .header-section p { color: var(--text-muted); font-size: 1.05rem; font-weight: 500; margin-top: 4px; }

        .hero-banner {
            position: relative; background: linear-gradient(135deg, rgba(10, 25, 47, 0.85) 0%, rgba(0, 98, 255, 0.75) 100%), url('https://images.unsplash.com/photo-1531482615713-2afd69097998?auto=format&fit=crop&w=2000&q=80') center/cover;
            color: white; padding: 60px 40px; border-radius: 28px; margin-bottom: 40px; box-shadow: var(--shadow-lg); overflow: hidden; display: flex; flex-direction: column; align-items: center; text-align: center;
        }
        .hero-icon { width: 60px; height: 60px; background: rgba(255, 255, 255, 0.2); backdrop-filter: blur(10px); border: 1px solid rgba(255,255,255,0.4); border-radius: 18px; display: flex; align-items: center; justify-content: center; font-size: 1.8rem; color: #fff; margin-bottom: 20px; z-index: 1; }
        .hero-banner h2 { font-size: 1.8rem; font-weight: 800; margin-bottom: 12px; letter-spacing: -0.01em; position: relative; z-index: 1;}
        .hero-banner p { color: #e2e8f0; font-size: 1.05rem; font-weight: 500; max-width: 600px; margin: 0 auto; line-height: 1.6; position: relative; z-index: 1;}

        /* --- SEARCH FILTER --- */
        .search-container { margin-top: 15px; width: 100%; }
        .search-bar { width: 100%; max-width: 600px; padding: 14px 22px; border: 1.5px solid var(--border); border-radius: 16px; background: #fff; font-family: inherit; font-size: 0.9rem; outline: none; transition: 0.3s; }
        .search-bar:focus { border-color: var(--primary); box-shadow: 0 0 0 5px var(--primary-light); }

        /* --- TABLES --- */
        .section-card { background: var(--surface); border: 1px solid var(--border); border-radius: 24px; box-shadow: var(--shadow-md); margin-bottom: 40px; overflow: hidden; }
        .section-title { padding: 24px 30px; border-bottom: 1px solid var(--border); display: flex; flex-direction: column; align-items: flex-start; gap: 10px; }
        .section-title h2 { font-size: 1.25rem; font-weight: 800; display: flex; align-items: center; gap: 12px; color: var(--text-main); }
        .section-title i { color: var(--primary); }

        .table-container { width: 100%; overflow-x: auto; }
        .table { width: 100%; border-collapse: collapse; min-width: 1100px; }
        .table th { text-align: left; padding: 18px 30px; font-size: 0.75rem; font-weight: 800; color: var(--text-muted); text-transform: uppercase; background: var(--background); border-bottom: 1px solid var(--border); }
        .table td { padding: 24px 30px; border-bottom: 1px solid #f1f5f9; vertical-align: top; font-size: 0.9rem;}

        .time-date { font-weight: 800; display: block; margin-bottom: 4px; color: var(--text-main); }
        .time-span { font-size: 0.85rem; color: var(--text-muted); font-weight: 600; display: flex; align-items: center; gap: 5px; }
        
        .badge { padding: 6px 16px; border-radius: 100px; font-size: 0.75rem; font-weight: 800; text-transform: uppercase; display: inline-flex; align-items: center; gap: 6px; }
        .badge.scheduled { background: var(--primary-light); color: var(--primary-dark); }
        .badge.completed { background: #dcfce7; color: #16a34a; }
        .badge.cancelled { background: #fee2e2; color: #dc2626; }

        .tutee-pill { background: var(--background); padding: 7px 14px; border-radius: 12px; font-size: 0.85rem; font-weight: 700; border: 1px solid var(--border); display: inline-flex; align-items: center; margin-right: 6px; margin-bottom: 6px;}
        .tutee-pill.absent { background: #fef2f2; color: var(--danger); border-color: #fecaca; }
        .tutee-pill.absent::after { content: 'ABSENT'; margin-left: 8px; background: var(--danger); color: #fff; font-size: 0.6rem; padding: 2px 6px; border-radius: 50px; }
        .tutee-pill.interactive { cursor: pointer; }
        .btn-remove-tutee { background: transparent; border: none; color: #ef4444; margin-left: 6px; cursor: pointer; border-radius: 50%; width: 22px; height: 22px; display: inline-flex; align-items: center; justify-content: center; transition: 0.2s;}
        .btn-remove-tutee:hover { background: #fee2e2; transform: scale(1.1);}

        /* Management Inline Forms */
        .edit-form { display: flex; flex-direction: column; gap: 12px; background: #fff; border: 1px dashed var(--border); padding: 15px; border-radius: 16px; }
        .inline-edit-input { border: 1px solid var(--border); padding: 10px 12px; border-radius: 10px; font-size: 0.85rem; font-weight: 600; width: 100%; outline: none; font-family: inherit;}
        .inline-edit-input:focus { border-color: var(--primary); box-shadow: 0 0 0 3px var(--primary-light); }
        
        /* Time Input Grid */
        .time-edit-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .time-edit-grid label { font-size: 0.65rem; font-weight: 800; color: var(--text-muted); text-transform: uppercase; margin-bottom: 4px; display: block; }

        /* Button Layout with Gap */
        .action-grid { display: flex; gap: 12px; margin-top: 5px; }
        .btn-mgmt { flex: 1; padding: 10px; border-radius: 10px; border: none; cursor: pointer; font-size: 0.8rem; font-weight: 800; display: flex; align-items: center; justify-content: center; gap: 8px;}
        .btn-save { background: var(--primary-light); color: var(--primary-dark); }
        .btn-save:hover { background: var(--primary); color: white; }
        .btn-delete { background: #fee2e2; color: #dc2626; }
        .btn-delete:hover { background: var(--danger); color: white; }

        .add-tutee-btn { font-size: 0.75rem; font-weight: 800; background: #fff; color: var(--primary); border: 2px dashed var(--primary-light); padding: 8px 12px; border-radius: 100px; cursor: pointer; transition: 0.2s; display: inline-flex; align-items: center; gap: 6px; margin-top: 8px; width: 100%; justify-content: center;}
        .add-tutee-form { display: none; margin-top: 12px; flex-direction: column; gap: 8px; background: var(--background); padding: 12px; border-radius: 12px; border: 1px solid var(--border);}
        .btn-eval { background: var(--success); color: white; padding: 10px 16px; border-radius: 12px; font-weight: 800; text-decoration: none; font-size: 0.8rem; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 12px rgba(22,163,74,0.2); }
        .btn-view-all { background: transparent; border: 2px solid var(--primary-light); color: var(--primary-dark); padding: 12px 32px; border-radius: 100px; font-weight: 800; cursor: pointer; margin: 20px auto; display: block;}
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
            <a href="tutor_dashboard.php" class="nav-item"><i class="fa-solid fa-house"></i> <span>Dashboard</span></a>
            <a href="tutor_guidelines.php" class="nav-item"><i class="fa-solid fa-book-open"></i> <span>Guidelines</span></a>
            <a href="tutor_availability.php" class="nav-item"><i class="fa-solid fa-clock"></i> <span>Availability</span></a>
            <a href="connect.php" class="nav-item"><i class="fa-solid fa-user-plus"></i> <span>Find Tutees</span></a>
            <a href="tutor_my_schedule.php" class="nav-item active"><i class="fa-solid fa-calendar-check"></i> <span>My Schedule</span></a>
            <a href="tutor_requests.php" class="nav-item"><i class="fa-solid fa-message"></i> <span>Requests</span></a>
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
        <div class="header-section">
            <h1>My Schedule</h1>
            <p>Monitor your upcoming commitments and academic progress.</p>
        </div>

        <section class="hero-banner">
            <div class="hero-icon"><i class="fa-solid fa-calendar-check"></i></div>
            <h2>Session Management Hub</h2>
            <p>Maintain your mentoring commitment effortlessly. Reschedule sessions, track student attendance, or form group learning sessions.</p>
        </section>

        <section class="section-card">
            <div class="section-title">
                <h2><i class="fa-solid fa-people-group"></i> Group Learning Sessions</h2>
                <div class="search-container">
                    <input type="text" class="search-bar" placeholder="Search groups..." onkeyup="liveSearch('group-table', this.value)">
                </div>
            </div>
            <div class="table-container">
                <table class="table" id="group-table">
                    <thead>
                        <tr><th>Subject</th><th>Schedule</th><th>Students</th><th>Venue</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php if(empty($groupedSessions)): ?>
                            <tr><td colspan="6" style="text-align:center; padding:50px; color:var(--text-muted);">No group sessions found.</td></tr>
                        <?php else: $i=0; foreach($groupedSessions as $gs): 
                            $rowStyle = ($i >= 5) ? 'display: none;' : '';
                            $canTakeAttendance = ($gs['status'] === 'scheduled' && $current_timestamp >= strtotime($gs['date'].' '.$gs['start']) && $current_timestamp <= strtotime($gs['date'].' '.$gs['end']) + 1800);
                        ?>
                            <tr class="<?php echo ($i >= 5) ? 'hidden-group-row' : ''; ?>" style="<?php echo $rowStyle; ?>">
                                <td class="col-subject"><?php echo htmlspecialchars($gs['subject']); ?></td>
                                <td class="col-time">
                                    <span class="time-date"><?php echo date("M d, Y", strtotime($gs['date'])); ?></span>
                                    <span class="time-span"><i class="fa-regular fa-clock"></i> <?php echo date("h:i A", strtotime($gs['start'])); ?></span>
                                </td>
                                <td class="col-tutees">
                                    <div style="display: flex; flex-wrap: wrap; gap: 6px;">
                                        <?php foreach($gs['tutees'] as $t): ?>
                                            <span class="tutee-pill <?php echo ($t['att']==='absent'?'absent':''); ?> <?php echo ($canTakeAttendance?'interactive':''); ?>" <?php if($canTakeAttendance) echo "onclick=\"toggleAttendance({$t['sid']}, this)\""; ?>>
                                                <?php echo htmlspecialchars($t['name']); ?>
                                                <?php if($gs['status'] == 'scheduled' && !$canTakeAttendance): ?>
                                                    <form method="post" style="display:inline;" onsubmit="event.stopPropagation(); return confirm('Remove student?');">
                                                        <input type="hidden" name="remove_sid" value="<?php echo $t['sid']; ?>"><input type="hidden" name="group_id" value="<?php echo $gs['group_id']; ?>">
                                                        <button type="submit" name="remove_tutee" class="btn-remove-tutee"><i class="fa-solid fa-xmark"></i></button>
                                                    </form>
                                                <?php endif; ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php if($gs['status'] == 'scheduled' && !$canTakeAttendance): ?>
                                        <button class="add-tutee-btn" onclick="toggleAddForm('add-grp-<?php echo $gs['group_id']; ?>')"><i class="fa-solid fa-plus"></i> Add Student</button>
                                        <form id="add-grp-<?php echo $gs['group_id']; ?>" class="add-tutee-form" method="post">
                                            <input type="hidden" name="base_sid" value="<?php echo $gs['session_ids'][0]; ?>">
                                            <select name="new_tutee_id" class="inline-edit-input" style="background:#fff;" required>
                                                <option value="">Select student...</option>
                                                <?php foreach($tuteesList as $tl): 
                                                    $alreadyIn = false; foreach($gs['tutees'] as $ex) { if($ex['uid']==$tl['user_id']) $alreadyIn=true; }
                                                    if(!$alreadyIn && isTuteeAvailable($tl['user_id'],$gs['date'],$gs['start'],$gs['end'],$tuteeAvails)): ?>
                                                    <option value="<?php echo $tl['user_id']; ?>"><?php echo htmlspecialchars($tl['full_name']); ?></option>
                                                <?php endif; endforeach; ?>
                                            </select>
                                            <button type="submit" name="add_tutee" class="btn-mgmt btn-save" style="width:100%; margin-top:5px;">Confirm Add</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                                <td class="col-venue"><?php echo htmlspecialchars($gs['venue']); ?></td>
                                <td class="col-status"><span class="badge <?php echo $gs['status']; ?>"><?php echo ucfirst($gs['status']); ?></span></td>
                                <td class="col-actions">
                                    <?php if($gs['status'] == 'scheduled'): ?>
                                        <form method="post" class="edit-form">
                                            <input type="hidden" name="group_id" value="<?php echo $gs['group_id']; ?>">
                                            <div>
                                                <label style="font-size:0.65rem; font-weight:800; color:var(--text-muted); text-transform:uppercase;">Date</label>
                                                <input type="date" name="session_date" class="inline-edit-input" value="<?php echo $gs['date']; ?>">
                                            </div>
                                            <div class="time-edit-grid">
                                                <div>
                                                    <label>Start</label>
                                                    <input type="time" name="start_time" class="inline-edit-input" value="<?php echo $gs['start']; ?>">
                                                </div>
                                                <div>
                                                    <label>End</label>
                                                    <input type="time" name="end_time" class="inline-edit-input" value="<?php echo $gs['end']; ?>">
                                                </div>
                                            </div>
                                            <div>
                                                <label style="font-size:0.65rem; font-weight:800; color:var(--text-muted); text-transform:uppercase;">Venue</label>
                                                <input type="text" name="venue" class="inline-edit-input" value="<?php echo htmlspecialchars($gs['venue']); ?>">
                                            </div>
                                            <div class="action-grid">
                                                <button class="btn-mgmt btn-save" name="update_group"><i class="fa-solid fa-rotate"></i> Update</button>
                                                <button class="btn-mgmt btn-delete" name="cancel_group"><i class="fa-solid fa-ban"></i> Cancel</button>
                                            </div>
                                        </form>
                                    <?php elseif($gs['status'] == 'completed'): 
                                        $hasUnev = false; foreach ($gs['session_ids'] as $sid) { if (!in_array($sid, $evaluatedSessions)) { $hasUnev = true; $unevSid = $sid; break; } }
                                        if ($hasUnev): ?>
                                            <a href="tutor_evaluation.php?session_id=<?php echo $unevSid; ?>" class="btn-eval"><i class="fa-solid fa-clipboard-check"></i> Evaluate</a>
                                        <?php else: ?>
                                            <span style="color:var(--success); font-weight:800; font-size:0.75rem;"><i class="fa-solid fa-check-double"></i> EVALUATED</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php $i++; endforeach; endif; ?>
                    </tbody>
                </table>
                <?php if (count($groupedSessions) > 5): ?><button class="btn-view-all" onclick="toggleRows('group', this)">See All Sessions</button><?php endif; ?>
            </div>
        </section>

        <section class="section-card">
            <div class="section-title">
                <h2><i class="fa-solid fa-user-graduate"></i> Individual Sessions</h2>
                <div class="search-container">
                    <input type="text" class="search-bar" placeholder="Search individual sessions..." onkeyup="liveSearch('ind-table', this.value)">
                </div>
            </div>
            <div class="table-container">
                <table class="table ind-table" id="ind-table">
                    <thead>
                        <tr><th>Subject</th><th>Schedule</th><th>Student</th><th>Venue</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php if(empty($individualSessions)): ?>
                            <tr><td colspan="6" style="text-align:center; padding:50px; color:var(--text-muted);">No individual sessions found.</td></tr>
                        <?php else: $j=0; foreach($individualSessions as $s): 
                            $rowStyle = ($j >= 5) ? 'display: none;' : '';
                            $canTakeAttendance = ($s['status'] === 'scheduled' && $current_timestamp >= strtotime($s['date'].' '.$s['start']) && $current_timestamp <= strtotime($s['date'].' '.$s['end']) + 1800);
                        ?>
                            <tr class="<?php echo ($j >= 5) ? 'hidden-ind-row' : ''; ?>" style="<?php echo $rowStyle; ?>">
                                <td class="col-subject"><?php echo htmlspecialchars($s['subject']); ?></td>
                                <td class="col-time">
                                    <span class="time-date"><?php echo date("M d, Y", strtotime($s['date'])); ?></span>
                                    <span class="time-span"><i class="fa-regular fa-clock"></i> <?php echo date("h:i A", strtotime($s['start'])); ?></span>
                                </td>
                                <td class="col-tutees">
                                    <span class="tutee-pill <?php echo ($s['att']==='absent'?'absent':''); ?> <?php echo ($canTakeAttendance?'interactive':''); ?>" <?php if($canTakeAttendance) echo "onclick=\"toggleAttendance({$s['sid']}, this)\"" ?>>
                                        <?php echo htmlspecialchars($s['tutee_name']); ?>
                                        <?php if($s['status'] == 'scheduled' && !$canTakeAttendance): ?>
                                            <form method="post" style="display:inline;" onsubmit="event.stopPropagation(); return confirm('Remove student?');">
                                                <input type="hidden" name="remove_sid" value="<?php echo $s['sid']; ?>">
                                                <button type="submit" name="remove_tutee" class="btn-remove-tutee"><i class="fa-solid fa-xmark"></i></button>
                                            </form>
                                        <?php endif; ?>
                                    </span>
                                    <?php if($s['status'] == 'scheduled' && !$canTakeAttendance): ?>
                                        <button class="add-tutee-btn" onclick="toggleAddForm('add-ind-<?php echo $s['sid']; ?>')"><i class="fa-solid fa-plus"></i> Add Student</button>
                                        <form id="add-ind-<?php echo $s['sid']; ?>" class="add-tutee-form" method="post">
                                            <input type="hidden" name="base_sid" value="<?php echo $s['sid']; ?>">
                                            <select name="new_tutee_id" class="inline-edit-input" style="background:#fff;" required>
                                                <option value="">Select student...</option>
                                                <?php foreach($tuteesList as $tl): if($tl['user_id'] != $s['tutee_id'] && isTuteeAvailable($tl['user_id'],$s['date'],$s['start'],$s['end'],$tuteeAvails)): ?>
                                                    <option value="<?php echo $tl['user_id']; ?>"><?php echo htmlspecialchars($tl['full_name']); ?></option>
                                                <?php endif; endforeach; ?>
                                            </select>
                                            <button type="submit" name="add_tutee" class="btn-mgmt btn-save" style="width:100%; margin-top:5px;">Form Group</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                                <td class="col-venue"><?php echo htmlspecialchars($s['venue']); ?></td>
                                <td class="col-status"><span class="badge <?php echo $s['status']; ?>"><?php echo ucfirst($s['status']); ?></span></td>
                                <td class="col-actions">
                                    <?php if($s['status'] == 'scheduled'): ?>
                                        <form method="post" class="edit-form">
                                            <input type="hidden" name="session_id" value="<?php echo $s['sid']; ?>">
                                            <div>
                                                <label style="font-size:0.65rem; font-weight:800; color:var(--text-muted); text-transform:uppercase;">Date</label>
                                                <input type="date" name="session_date" class="inline-edit-input" value="<?php echo $s['date']; ?>">
                                            </div>
                                            <div class="time-edit-grid">
                                                <div>
                                                    <label>Start</label>
                                                    <input type="time" name="start_time" class="inline-edit-input" value="<?php echo $s['start']; ?>">
                                                </div>
                                                <div>
                                                    <label>End</label>
                                                    <input type="time" name="end_time" class="inline-edit-input" value="<?php echo $s['end']; ?>">
                                                </div>
                                            </div>
                                            <div>
                                                <label style="font-size:0.65rem; font-weight:800; color:var(--text-muted); text-transform:uppercase;">Venue</label>
                                                <input type="text" name="venue" class="inline-edit-input" value="<?php echo htmlspecialchars($s['venue']); ?>">
                                            </div>
                                            <div class="action-grid">
                                                <button class="btn-mgmt btn-save" name="update_individual"><i class="fa-solid fa-rotate"></i> Update</button>
                                                <button class="btn-mgmt btn-delete" name="cancel_individual"><i class="fa-solid fa-ban"></i> Cancel</button>
                                            </div>
                                        </form>
                                    <?php elseif($s['status'] == 'completed'): ?>
                                        <?php if (!in_array($s['sid'], $evaluatedSessions)): ?>
                                            <a href="tutor_evaluation.php?session_id=<?php echo $s['sid']; ?>" class="btn-eval"><i class="fa-solid fa-clipboard-check"></i> Evaluate</a>
                                        <?php else: ?>
                                            <span style="color:var(--success); font-weight:800; font-size:0.75rem;"><i class="fa-solid fa-check-double"></i> EVALUATED</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php $j++; endforeach; endif; ?>
                    </tbody>
                </table>
                <?php if (count($individualSessions) > 5): ?><button class="btn-view-all" onclick="toggleRows('ind', this)">See All Sessions</button><?php endif; ?>
            </div>
        </section>
    </main>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => { if (document.getElementById('autoAlert')) setTimeout(() => document.getElementById('autoAlert').remove(), 5000); });

function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('collapsed');
    document.getElementById('layout').classList.toggle('sidebar-collapsed');
    document.getElementById('toggleIcon').classList.toggle('fa-chevron-right');
}

function liveSearch(tableId, query) {
    const table = document.getElementById(tableId);
    const rows = table.getElementsByTagName('tr');
    let found = false;
    const lowerQuery = query.toLowerCase();

    for (let i = 1; i < rows.length; i++) {
        const text = rows[i].textContent.toLowerCase();
        if (text.includes(lowerQuery)) {
            rows[i].style.display = "";
            found = true;
        } else {
            rows[i].style.display = "none";
        }
    }
}

function toggleRows(type, btn) {
    const rows = document.querySelectorAll('.hidden-' + type + '-row');
    const isHidden = rows[0].style.display === 'none';
    rows.forEach(r => r.style.display = isHidden ? 'table-row' : 'none');
    btn.innerText = isHidden ? 'Hide Older Sessions' : 'See All Sessions';
}

function toggleAddForm(formId) {
    const form = document.getElementById(formId);
    form.style.display = (form.style.display === 'none' || form.style.display === '') ? 'flex' : 'none';
}

function toggleAttendance(sessionId, element) {
    const isAbsent = element.classList.contains('absent');
    const newStatus = isAbsent ? 'present' : 'absent';
    element.classList.toggle('absent');
    const xhr = new XMLHttpRequest();
    xhr.open("POST", "", true);
    xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
    xhr.onreadystatechange = function () {
        if (xhr.readyState === 4 && xhr.status === 200 && xhr.responseText !== 'success') {
            alert("Attendance window expired.");
            element.classList.toggle('absent');
        }
    };
    xhr.send("ajax_toggle_attendance=1&session_id=" + sessionId + "&status=" + newStatus);
}
</script>
</body>
</html>