<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
include("../config/db.php");

date_default_timezone_set('Asia/Kuala_Lumpur');

/* =========================
   ADMIN SECURITY CHECK
========================= */
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

$message = "";

/* =========================
   AJAX: ADMIN TOGGLE ATTENDANCE
========================= */
if (isset($_POST['ajax_toggle_attendance'])) {
    $sid = (int)$_POST['session_id'];
    $new_status = $_POST['status'] === 'absent' ? 'absent' : 'present';
    
    // Admin bypasses time locks
    $upd = $conn->prepare("UPDATE tutor_sessions SET attendance_status=? WHERE session_id=?");
    $upd->bind_param("si", $new_status, $sid);
    $upd->execute();
    echo "success";
    exit;
}

/* =========================
   AJAX: FIND BEST FIT TIMINGS
========================= */
if (isset($_POST['ajax_find_slots'])) {
    header('Content-Type: application/json');
    $tutor_id = (int)$_POST['tutor_id'];
    $tutee_ids = isset($_POST['tutee_ids']) ? json_decode($_POST['tutee_ids'], true) : array();

    if (!$tutor_id || empty($tutee_ids)) {
        echo json_encode(array()); exit;
    }

    $all_users = $tutee_ids;
    $all_users[] = $tutor_id;
    $in_clause = implode(',', array_map('intval', $all_users));

    // Fetch availability for everyone selected
    $res = $conn->query("SELECT user_id, week_start, day_of_week, time_slot FROM availability WHERE user_id IN ($in_clause)");
    
    $avail = array();
    while($r = $res->fetch_assoc()) {
        $avail[$r['user_id']][$r['week_start']][$r['day_of_week']][] = trim($r['time_slot']);
    }

    $common_slots = array();
    if (isset($avail[$tutor_id])) {
        foreach ($avail[$tutor_id] as $week => $days) {
            foreach ($days as $day => $slots) {
                foreach ($slots as $slot) {
                    // Check if EVERY selected tutee also has this exact 30-min slot
                    $all_have = true;
                    foreach ($tutee_ids as $tid) {
                        if (!isset($avail[$tid][$week][$day]) || !in_array($slot, $avail[$tid][$week][$day])) {
                            $all_have = false;
                            break;
                        }
                    }
                    
                    if ($all_have) {
                        // Calculate actual date string from week_start and day_of_week
                        $dateObj = new DateTime($week);
                        $dayIndex = array('Monday'=>0,'Tuesday'=>1,'Wednesday'=>2,'Thursday'=>3,'Friday'=>4, 'Saturday'=>5, 'Sunday'=>6);
                        if (isset($dayIndex[$day])) {
                            $dateObj->modify('+' . $dayIndex[$day] . ' days');
                            $actual_date = $dateObj->format('Y-m-d');
                            $common_slots[$actual_date][] = $slot;
                        }
                    }
                }
            }
        }
    }

    // Merge consecutive 30 min slots into larger blocks for the UI
    $recommended = array();
    $current_date = date('Y-m-d');
    
    foreach ($common_slots as $date => $slots) {
        if ($date < $current_date) continue; // Skip past dates
        
        $parsed = array();
        foreach($slots as $s) {
            list($st, $en) = explode('-', $s);
            $parsed[] = array(strtotime(trim($st)), strtotime(trim($en)));
        }
        // Sort by time
        usort($parsed, function($a, $b) { return $a[0] - $b[0]; });

        $merged = array();
        $cur = $parsed[0];
        for ($i=1; $i<count($parsed); $i++) {
            if ($parsed[$i][0] <= $cur[1]) {
                $cur[1] = max($cur[1], $parsed[$i][1]); // Extend block
            } else {
                $merged[] = $cur;
                $cur = $parsed[$i];
            }
        }
        $merged[] = $cur;

        foreach ($merged as $m) {
            $recommended[] = array(
                'date' => $date,
                'date_formatted' => date('d M Y (l)', strtotime($date)),
                'start' => date('H:i', $m[0]),
                'end' => date('H:i', $m[1]),
                'label' => date('h:i A', $m[0]) . ' - ' . date('h:i A', $m[1])
            );
        }
    }

    // Sort by chronological order
    usort($recommended, function($a, $b) {
        return strtotime($a['date'] . ' ' . $a['start']) - strtotime($b['date'] . ' ' . $b['start']);
    });

    echo json_encode(array_values($recommended));
    exit;
}

/* =========================
   ADMIN ACTION HANDLING (EDIT/DELETE/ADD)
========================= */
if (isset($_POST['cancel_session'])) {
    $sid = (int) $_POST['session_id'];
    $stmt = $conn->prepare("UPDATE tutor_sessions SET status = 'cancelled' WHERE session_id = ? AND status = 'scheduled'");
    $stmt->bind_param("i", $sid);
    $stmt->execute();
    $stmt->close();
    $message = "Session cancelled successfully.";
}
if (isset($_POST['cancel_group'])) {
    $gid = (int)$_POST['group_id'];
    $conn->query("UPDATE tutor_sessions SET status='cancelled' WHERE group_id=$gid AND status='scheduled'");
    $message = "Entire group session cancelled.";
}
if (isset($_POST['update_group'])) {
    $gid   = (int)$_POST['group_id'];
    $date  = $_POST['session_date']; 
    $start = $_POST['start_time']; 
    $end   = $_POST['end_time']; 
    $venue = trim($_POST['venue']);
    $u = $conn->prepare("UPDATE tutor_sessions SET session_date=?, start_time=?, end_time=?, venue=? WHERE group_id=? AND status='scheduled'");
    $u->bind_param("ssssi", $date, $start, $end, $venue, $gid); 
    $u->execute(); $u->close();
    $message = "Group schedule updated successfully.";
}
if (isset($_POST['update_individual'])) {
    $sid   = (int)$_POST['session_id'];
    $date  = $_POST['session_date']; 
    $start = $_POST['start_time']; 
    $end   = $_POST['end_time']; 
    $venue = trim($_POST['venue']);
    $u = $conn->prepare("UPDATE tutor_sessions SET session_date=?, start_time=?, end_time=?, venue=? WHERE session_id=? AND status='scheduled'");
    $u->bind_param("ssssi", $date, $start, $end, $venue, $sid); 
    $u->execute(); $u->close();
    $message = "Session schedule updated successfully.";
}
if (isset($_POST['remove_tutee'])) {
    $remove_sid = (int)$_POST['remove_sid'];
    $gid = !empty($_POST['group_id']) ? (int)$_POST['group_id'] : null;
    if ($gid) {
        $conn->query("DELETE FROM tutor_sessions WHERE session_id=$remove_sid");
        $c_res = $conn->query("SELECT session_id FROM tutor_sessions WHERE group_id=$gid");
        if ($c_res->num_rows == 1) {
            $last_row = $c_res->fetch_assoc();
            $conn->query("UPDATE tutor_sessions SET group_id=NULL WHERE session_id=".$last_row['session_id']);
        }
        $message = "Student removed from the group.";
    } else {
        $conn->query("UPDATE tutor_sessions SET status='cancelled' WHERE session_id=$remove_sid AND status='scheduled'");
        $message = "Session cancelled (student removed).";
    }
}
if (isset($_POST['add_tutee'])) {
    $base_sid = (int)$_POST['base_sid'];
    $new_tutee_id = (int)$_POST['new_tutee_id'];
    $s_res = $conn->query("SELECT * FROM tutor_sessions WHERE session_id=$base_sid");
    if ($s_res->num_rows > 0) {
        $base = $s_res->fetch_assoc(); $gid = $base['group_id'];
        if (tb_has_booking_conflict($conn, (int)$base['tutor_id'], $new_tutee_id, $base['session_date'], $base['start_time'], $base['end_time'], $base_sid)) {
            $message = "Cannot add student — time conflict with an existing session or pending request.";
        } else {
            if (!$gid) { $gid = time(); $conn->query("UPDATE tutor_sessions SET group_id=$gid WHERE session_id=$base_sid"); }
            $ins = $conn->prepare("INSERT INTO tutor_sessions (group_id, session_date, start_time, end_time, venue, status, subject, tutor_id, tutee_id) VALUES (?,?,?,?,?,?,?,?,?)");
            $status = 'scheduled'; 
            $ins->bind_param("issssssii", $gid, $base['session_date'], $base['start_time'], $base['end_time'], $base['venue'], $status, $base['subject'], $base['tutor_id'], $new_tutee_id);
            $ins->execute(); $message = "Student successfully added to session.";
        }
    }
}

if (isset($_POST['create_session'])) {
    $tutor_id = (int) $_POST['tutor_id'];
    $tutee_ids = isset($_POST['tutee_ids']) ? $_POST['tutee_ids'] : array();
    $subject  = trim($_POST['subject']);
    $venue    = trim($_POST['venue']);
    $date     = $_POST['date'];
    $start    = $_POST['start'];
    $end      = $_POST['end'];
    
    if (empty($tutee_ids)) {
        $message = "Please select at least one tutee.";
    } elseif (count($tutee_ids) > 10) {
        $message = "A group cannot exceed 10 tutees.";
    } elseif (strtotime($end) <= strtotime($start)) {
        $message = "End time must be after start time.";
    } else {
        $blocked = false;
        foreach ($tutee_ids as $t_id) {
            if (tb_has_booking_conflict($conn, $tutor_id, (int)$t_id, $date, $start, $end)) {
                $blocked = true;
                break;
            }
        }
        if ($blocked) {
            $message = "Time conflict detected for tutor or one of the selected students.";
        } else {
            $group_id = (count($tutee_ids) > 1) ? time() : NULL;
            $status = 'scheduled';
            $stmt = $conn->prepare("INSERT INTO tutor_sessions (group_id, session_date, start_time, end_time, venue, status, subject, tutor_id, tutee_id) VALUES (?,?,?,?,?,?,?,?,?)");
            foreach ($tutee_ids as $t_id) {
                $t_id_int = (int)$t_id;
                $stmt->bind_param("issssssii", $group_id, $date, $start, $end, $venue, $status, $subject, $tutor_id, $t_id_int);
                $stmt->execute();
            }
            $stmt->close();
            $message = "Session created successfully.";
        }
    }
}

/* =========================
   FILTER LOGIC
========================= */
$statusFilter  = isset($_GET['status']) ? $_GET['status'] : '';
$searchSub     = isset($_GET['search_subject']) ? trim($_GET['search_subject']) : '';
$programFilter = isset($_GET['program']) ? $_GET['program'] : '';

$where = array();
$params = array();
$types = "";

if ($statusFilter !== "") { $where[] = "ts.status = ?"; $params[] = $statusFilter; $types .= "s"; }
if ($searchSub !== "") { $where[] = "ts.subject LIKE ?"; $params[] = "%$searchSub%"; $types .= "s"; }
if ($programFilter !== "") { $where[] = "tutor.program = ?"; $params[] = $programFilter; $types .= "s"; }

/* =========================
   FETCH SESSIONS (ADMIN LEVEL)
========================= */
$sql = "SELECT ts.session_id, ts.group_id, ts.session_date, ts.start_time, ts.end_time, ts.venue, ts.status, ts.subject, 
               IFNULL(ts.attendance_status, 'present') as att_status, 
               tutor.full_name, tutor.program, tutee.full_name, ts.tutee_id, ts.tutor_id 
        FROM tutor_sessions ts 
        JOIN users tutor ON ts.tutor_id = tutor.user_id 
        JOIN users tutee ON ts.tutee_id = tutee.user_id";
if (!empty($where)) { $sql .= " WHERE " . implode(" AND ", $where); }
$sql .= " ORDER BY ts.session_date DESC, ts.start_time ASC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $refs = array(); $refs[] = &$types;
    foreach ($params as $k => $v) { $refs[] = &$params[$k]; }
    call_user_func_array(array($stmt, 'bind_param'), $refs);
}
$stmt->execute();
$stmt->bind_result($sid, $gid, $date, $start, $end, $venue, $status, $subject, $att_status, $t_name, $t_prog, $te_name, $te_id, $t_id);

$groupedSessions = array(); 
$individualSessions = array();

while ($stmt->fetch()) {
    $row = array(
        'session_id' => $sid, 'group_id' => $gid, 'session_date' => $date, 'start_time' => $start,
        'end_time' => $end, 'venue' => $venue, 'status' => $status, 'subject' => $subject,
        'tutor_name' => $t_name, 'tutor_program' => $t_prog, 'tutee_name' => $te_name, 'attendance' => $att_status,
        'tutee_id' => $te_id, 'tutor_id' => $t_id
    );
    if ($gid) {
        if (!isset($groupedSessions[$gid])) { 
            $groupedSessions[$gid] = $row; 
            $groupedSessions[$gid]['tutees'] = array(); 
            $groupedSessions[$gid]['session_ids'] = array(); 
        }
        $groupedSessions[$gid]['session_ids'][] = $sid;
        $groupedSessions[$gid]['tutees'][] = array('sid' => $sid, 'name' => $te_name, 'attendance' => $att_status, 'uid' => $te_id);
    } else { 
        $individualSessions[] = $row; 
    }
}
$stmt->close();

/* DROPDOWN DATA FOR FILTERS & FORM */
$programs = array();
$prog_res = $conn->query("SELECT DISTINCT program FROM users WHERE program != '' ORDER BY program ASC");
while($pr = $prog_res->fetch_assoc()){ $programs[] = $pr['program']; }

$tutees_list = array();
$tr = $conn->query("SELECT user_id, full_name, program FROM users WHERE role='tutee' AND is_approved=1 ORDER BY full_name");
while($r = $tr->fetch_assoc()){ $tutees_list[] = $r; }

$tutors_list = array();
$tur = $conn->query("SELECT user_id, full_name, program FROM users WHERE role='tutor' AND is_approved=1 ORDER BY full_name");
while($r = $tur->fetch_assoc()){ $tutors_list[] = $r; }
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <title>Sessions | TutorBuddy Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root {
            /* THEME: Admin Crimson */
            --primary: #e11d48; 
            --primary-dark: #be123c; 
            --primary-soft: #ffe4e6;
            --bg-main: #f8fafc; 
            --surface: #ffffff; 
            --border: #e2e8f0;
            --text-main: #0f172a; 
            --text-muted: #64748b;
            
            --sidebar-bg: linear-gradient(180deg, #4c0519 0%, #881337 100%); 
            --sidebar-text: #fecdd3;
            --sidebar-text-active: #ffffff;
            --sidebar-hover: rgba(255,255,255,0.1);
            --sidebar-brand: #ffffff;
            --sidebar-brand-hl: #fb7185;
            
            --sidebar-width: 280px; 
            --sidebar-collapsed-width: 88px;
            
            --shadow-sm: 0 4px 6px -1px rgba(0,0,0,0.05);
            --shadow-md: 0 10px 15px -3px rgba(0,0,0,0.05);
            --shadow-lg: 0 20px 25px -5px rgba(0,0,0,0.1);
            
            --success: #10b981;
            --danger: #ef4444;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--bg-main); color: var(--text-main); -webkit-font-smoothing: antialiased; }
        .layout { display: flex; min-height: 100vh; }

        /* --- SIDEBAR --- */
        .sidebar { width: var(--sidebar-width); background: var(--sidebar-bg); display: flex; flex-direction: column; padding: 32px 20px; position: fixed; height: 100vh; z-index: 1000; box-shadow: 4px 0 20px rgba(0,0,0,0.05); border-right: 1px solid rgba(255,255,255,0.05); }
        .sidebar.collapsed { width: var(--sidebar-collapsed-width); padding: 32px 16px; }
        
        .nav-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 40px; padding: 0 10px; }
        .nav-brand { font-size: 1.4rem; font-weight: 900; color: var(--sidebar-brand); letter-spacing: -0.02em; text-shadow: 1px 1px 2px rgba(0,0,0,0.2); white-space: nowrap; overflow: hidden; }
        .nav-brand span { color: var(--sidebar-brand-hl); }
        .sidebar.collapsed .nav-brand { opacity: 0; width: 0; }
        
        .toggle-btn { background: rgba(255,255,255,0.15); border: none; color: #fff; width: 36px; height: 36px; border-radius: 10px; cursor: pointer; display: flex; align-items: center; justify-content: center; backdrop-filter: blur(4px); }
        .toggle-btn:hover { background: rgba(255,255,255,0.25); transform: scale(1.05); }

        .nav-menu { flex: 1; overflow-y: auto; }
        .nav-item { display: flex; align-items: center; gap: 14px; padding: 14px 16px; color: var(--sidebar-text); text-decoration: none; border-radius: 14px; font-size: 0.9rem; font-weight: 700; margin-bottom: 6px; position: relative; }
        .nav-item i { min-width: 22px; font-size: 1.1rem; text-align: center; }
        .sidebar.collapsed .nav-item span { display: none; }
        .nav-item:hover { background: var(--sidebar-hover); color: var(--sidebar-text-active); transform: translateX(5px); }
        .nav-item.active { background: var(--primary); color: #fff; box-shadow: 0 4px 12px rgba(225, 29, 72, 0.3); }
        .nav-item.active::before { content: ''; position: absolute; left: -20px; top: 20%; height: 60%; width: 4px; background: #fff; border-radius: 0 4px 4px 0; }
        
        .nav-footer { margin-top: auto; padding-top: 20px; border-top: 1px solid rgba(255,255,255,0.1); }

        /* --- MAIN CONTENT --- */
        .main-content { flex: 1; padding: 40px 5%; margin-left: var(--sidebar-width); width: 100%; }
        .layout.sidebar-collapsed .main-content { margin-left: var(--sidebar-collapsed-width); }

        .header-section { margin-bottom: 32px; }
        .header-section h1 { font-size: 2.2rem; font-weight: 800; color: var(--text-main); letter-spacing: -0.02em; }
        .header-section p { color: var(--text-muted); font-size: 1.05rem; font-weight: 500; margin-top: 4px; }

        /* --- UPGRADED HERO SECTION --- */
        .hero-banner {
            position: relative; 
            background: linear-gradient(135deg, rgba(76, 5, 25, 0.85) 0%, rgba(225, 29, 72, 0.8) 100%), 
                        url('https://media.istockphoto.com/photos/mixed-race-students-studying-together-picture-id628194080?k=6&m=628194080&s=612x612&w=0&h=gCFC_HaSpZRu8QdwEbYnxAO3tYnPueYbgCd4LuO1RQc=') center/cover no-repeat;
            color: white; padding: 60px 40px; border-radius: 28px; margin-bottom: 40px; box-shadow: var(--shadow-lg); overflow: hidden; 
            display: flex; flex-direction: column; align-items: center; text-align: center;
        }
        
        .hero-banner::before {
            content: "\f073"; /* FontAwesome Calendar */
            font-family: "Font Awesome 6 Free"; font-weight: 900; position: absolute;
            font-size: 14rem; color: white; opacity: 0.05; right: -20px; bottom: -40px; transform: rotate(-15deg); pointer-events: none;
        }

        .hero-icon {
            width: 60px; height: 60px; background: rgba(255, 255, 255, 0.2); backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.4); border-radius: 18px; display: flex; align-items: center; justify-content: center;
            font-size: 1.8rem; color: #fff; margin-bottom: 20px; z-index: 1;
        }

        .hero-banner h2 { font-size: 1.8rem; font-weight: 800; margin-bottom: 12px; letter-spacing: -0.01em; position: relative; z-index: 1;}
        .hero-banner p { color: var(--primary-soft); font-size: 1.05rem; font-weight: 500; max-width: 600px; margin: 0 auto; line-height: 1.6; position: relative; z-index: 1;}

        /* --- TOAST ALERT --- */
        .alert-toast { position: fixed; top: 30px; right: 30px; z-index: 9999; background: var(--text-main); color: white; padding: 16px 24px; border-radius: 16px; box-shadow: var(--shadow-lg); display: flex; align-items: center; gap: 14px; font-weight: 700; animation: slideInRight 0.5s forwards, fadeOut 0.5s ease-in 4.5s forwards; }
        @keyframes slideInRight { from { transform: translateX(120%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        @keyframes fadeOut { from { opacity: 1; transform: translateY(0); } to { opacity: 0; transform: translateY(-20px); visibility: hidden; } }

        /* --- FILTERS --- */
        .filter-panel { background: var(--surface); padding: 24px; border-radius: 20px; border: 1px solid var(--border); display: flex; gap: 15px; margin-bottom: 40px; box-shadow: var(--shadow-sm); align-items: center; flex-wrap: wrap;}
        .filter-panel input, .filter-panel select { padding: 14px 18px; border: 1.5px solid var(--border); border-radius: 14px; font-family: inherit; font-size: 0.9rem; font-weight: 600; outline: none; background: var(--bg-main); transition: 0.2s; color: var(--text-main); }
        .filter-panel input:focus, .filter-panel select:focus { border-color: var(--primary); background: #fff; box-shadow: 0 0 0 4px var(--primary-soft);}
        .filter-panel input { flex: 2; min-width: 250px;}
        
        .btn-filter { background: var(--text-main); color: #fff; border: none; padding: 0 24px; border-radius: 14px; font-weight: 800; cursor: pointer; height: 48px; display: inline-flex; align-items: center; justify-content: center; transition: 0.2s;}
        .btn-filter:hover { background: #000; transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.15);}

        .btn-reset { 
            background: #fee2e2; color: #dc2626; text-decoration: none; padding: 0 24px; height: 48px;
            border-radius: 14px; font-weight: 800; font-size: 0.9rem; display: flex; 
            align-items: center; gap: 8px; transition: 0.2s; border: 1px solid #fecaca; white-space: nowrap;
        }
        .btn-reset:hover { background: #fecaca; transform: translateY(-2px); }

        /* --- TABS --- */
        .tab-nav { display: flex; gap: 10px; background: #fff; padding: 8px; border-radius: 20px; border: 1px solid var(--border); box-shadow: var(--shadow-sm); width: fit-content; margin-bottom: 30px; }
        .tab-btn { padding: 12px 28px; border: none; border-radius: 14px; font-weight: 800; cursor: pointer; font-size: 0.9rem; color: var(--text-muted); background: transparent; transition: 0.2s;}
        .tab-btn.active { background: var(--primary); color: #fff; box-shadow: 0 8px 15px rgba(225, 29, 72, 0.25); }
        .tab-btn:hover:not(.active) { color: var(--text-main); }

        /* --- TABLES --- */
        .section-card { background: #fff; border-radius: 28px; border: 1px solid var(--border); padding: 35px; box-shadow: var(--shadow-sm); margin-bottom: 25px; overflow-x: auto; }
        table { width: 100%; border-collapse: separate; border-spacing: 0; min-width: 900px;}
        th { text-align: left; padding: 0 15px 12px; font-size: 0.75rem; font-weight: 800; color: var(--text-muted); text-transform: uppercase; border-bottom: 2px dashed var(--border); letter-spacing: 0.05em; }
        td { padding: 20px 15px; font-size: 0.9rem; border-bottom: 1px solid #f8fafc; font-weight: 600; vertical-align: middle;}
        tbody tr { transition: 0.2s; }
        tbody tr:hover { background: #fcfdfa; transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.02); border-radius: 12px; }
        
        .badge { padding: 6px 14px; border-radius: 100px; font-size: 0.75rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em;}
        .scheduled { background: #e0f2fe; color: #0369a1; }
        .completed { background: #dcfce7; color: #15803d; }
        .cancelled { background: #f1f5f9; color: #475569; }
        .prog-badge { background: var(--primary-soft); color: var(--primary-dark); padding: 4px 10px; border-radius: 8px; font-size: 0.7rem; font-weight: 800; display: inline-block; margin-top: 6px; }
        
        /* TUTEE PILL & CONTAINER */
        .tutee-list-container { display: flex; flex-wrap: wrap; gap: 8px; max-width: 350px; }
        .tutee-pill { display: inline-flex; align-items: center; background: #fff; padding: 6px 14px; border-radius: 100px; font-size: 0.8rem; font-weight: 700; border: 1px solid var(--border); color: var(--text-main); transition: 0.2s;}
        .tutee-pill i { color: var(--text-muted); margin-right: 8px; font-size: 0.75rem; }
        
        .tutee-pill.pill-absent { background: #fef2f2; border-color: #fecaca; color: #dc2626; }
        .tutee-pill.pill-absent i { color: #dc2626; }
        .absent-label { font-size: 0.65rem; background: #dc2626; color: white; padding: 3px 8px; border-radius: 6px; font-weight: 800; margin-left: 8px; letter-spacing: 0.5px;}

        /* Admin Interactive specific */
        .interactive { cursor: pointer; }
        .interactive:hover { border-color: var(--primary); }

        .btn-remove-tutee { background: transparent; border: none; color: #ef4444; margin-left: 6px; cursor: pointer; border-radius: 50%; width: 22px; height: 22px; display: inline-flex; align-items: center; justify-content: center; transition: 0.2s;}
        .btn-remove-tutee:hover { background: #fee2e2; transform: scale(1.1);}

        /* Management Inline Forms */
        .edit-form { display: flex; flex-direction: column; gap: 12px; background: #fff; border: 1px dashed var(--border); padding: 15px; border-radius: 16px; min-width: 250px;}
        .inline-edit-input { border: 1px solid var(--border); padding: 10px 12px; border-radius: 10px; font-size: 0.85rem; font-weight: 600; width: 100%; outline: none; font-family: inherit;}
        .inline-edit-input:focus { border-color: var(--primary); box-shadow: 0 0 0 3px var(--primary-soft); }
        
        /* Time Input Grid */
        .time-edit-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .time-edit-grid label { font-size: 0.65rem; font-weight: 800; color: var(--text-muted); text-transform: uppercase; margin-bottom: 4px; display: block; }

        /* Button Layout with Gap */
        .action-grid { display: flex; gap: 12px; margin-top: 5px; }
        .btn-mgmt { flex: 1; padding: 10px; border-radius: 10px; border: none; cursor: pointer; font-size: 0.8rem; font-weight: 800; display: flex; align-items: center; justify-content: center; gap: 8px; transition: 0.2s;}
        .btn-save { background: var(--primary-soft); color: var(--primary-dark); }
        .btn-save:hover { background: var(--primary); color: white; }
        .btn-delete { background: #fee2e2; color: #dc2626; }
        .btn-delete:hover { background: var(--danger); color: white; }

        .add-tutee-btn { font-size: 0.75rem; font-weight: 800; background: #fff; color: var(--primary); border: 2px dashed var(--primary-soft); padding: 8px 12px; border-radius: 100px; cursor: pointer; transition: 0.2s; display: inline-flex; align-items: center; gap: 6px; margin-top: 8px; width: 100%; justify-content: center;}
        .add-tutee-btn:hover { background: var(--primary-soft); }
        .add-tutee-form { display: none; margin-top: 12px; flex-direction: column; gap: 8px; background: var(--bg-main); padding: 12px; border-radius: 12px; border: 1px solid var(--border);}
        
        /* --- BENTO FORM STRUCTURE --- */
        .form-card { background: #fff; border-radius: 28px; border: 1px solid var(--border); padding: 45px; box-shadow: var(--shadow-md); max-width: 900px; margin: 0 auto; }
        .form-section { background: var(--bg-main); border: 1px dashed var(--border); border-radius: 20px; padding: 30px; margin-bottom: 25px; }
        .section-label { font-size: 0.85rem; font-weight: 800; text-transform: uppercase; color: var(--text-main); display: flex; align-items: center; gap: 10px; margin-bottom: 20px; letter-spacing: 0.05em;}
        .section-label i { color: var(--primary); font-size: 1rem;}
        
        .field-group { display: flex; flex-direction: column; gap: 8px; margin-bottom: 20px; }
        .field-group label { font-size: 0.85rem; font-weight: 800; color: var(--text-muted); display:flex; justify-content: space-between;}
        .form-input { padding: 14px 18px; border: 1.5px solid var(--border); border-radius: 14px; font-family: inherit; font-size: 0.95rem; font-weight: 600; background: #fff; outline: none; transition: 0.2s;}
        .form-input:focus { border-color: var(--primary); box-shadow: 0 0 0 4px var(--primary-soft); }

        .tutee-box { background: #fff; border: 1.5px solid var(--border); border-radius: 16px; padding: 18px; max-height: 280px; overflow-y: auto; }
        .tutee-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 12px; }
        .tutee-item { display: flex; align-items: center; gap: 12px; padding: 14px; border-radius: 12px; border: 1.5px solid var(--border); cursor: pointer; background: var(--bg-main); transition: 0.2s;}
        .tutee-item:hover { border-color: var(--primary-soft); }
        .tutee-item:has(input:checked) { border-color: var(--primary); background: var(--primary-soft); }
        
        .btn-submit { background: var(--text-main); color: #fff; padding: 18px; border: none; border-radius: 16px; font-weight: 800; cursor: pointer; width: 100%; font-size: 1.05rem; margin-top: 15px; transition: 0.2s;}
        .btn-submit:hover { background: var(--primary); transform: translateY(-2px); box-shadow: 0 8px 20px rgba(225, 29, 72, 0.25);}
        
        .find-fit-btn { background: #fff; color: var(--primary-dark); padding: 0 24px; border-radius: 14px; border: 1.5px solid var(--border); font-weight: 800; cursor: pointer; transition: 0.2s; display: inline-flex; align-items: center; gap: 8px; font-size: 0.9rem;}
        .find-fit-btn:hover { background: var(--primary); color: #fff; border-color: var(--primary); transform: translateY(-2px); box-shadow: 0 4px 12px rgba(225, 29, 72, 0.2);}
    </style>
</head>
<body>

<?php if ($message) { ?>
    <div class="alert-toast" id="autoAlert">
        <i class="fa-solid fa-circle-check"></i>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
<?php } ?>

<div class="layout" id="layout">
    <aside class="sidebar" id="sidebar">
        <div class="nav-header">
            <div class="nav-brand">Tutor<span>Buddy</span></div>
            <button class="toggle-btn" onclick="toggleSidebar()"><i class="fa-solid fa-chevron-left" id="toggleIcon"></i></button>
        </div>
        <nav class="nav-menu">
            <a href="admin_dashboard.php" class="nav-item"><i class="fa-solid fa-chart-pie"></i> <span>Dashboard</span></a>
            <a href="admin_users.php" class="nav-item"><i class="fa-solid fa-users"></i> <span>Manage Users</span></a>
            <a href="admin_availability.php" class="nav-item"><i class="fa-solid fa-clock"></i> <span>Availability</span></a>
            <a href="admin_sessions.php" class="nav-item active"><i class="fa-solid fa-calendar-check"></i> <span>Sessions</span></a>
            <a href="admin_reports.php" class="nav-item"><i class="fa-solid fa-file-lines"></i> <span>Reports</span></a>
            <a href="admin_evaluation.php" class="nav-item"><i class="fa-solid fa-star"></i> <span>Evaluations</span></a>
            <a href="admin_achievements.php" class="nav-item"><i class="fa-solid fa-trophy"></i> <span>Achievements</span></a>
        </nav>
        <div class="nav-footer"><a href="../auth/logout.php" class="nav-item" style="color: #fb7185;"><i class="fa-solid fa-power-off"></i> <span>Logout</span></a></div>
    </aside>

    <main class="main-content">
        <div class="header-section">
            <h1>Session Management</h1>
            <p>Maintain academic standards by scheduling and monitoring mentorship across all programs.</p>
        </div>

        <section class="hero-banner">
            <div class="hero-icon"><i class="fa-solid fa-calendar-days"></i></div>
            <h2>Mentorship Schedule Center</h2>
            <p>Oversee all active, pending, and completed tutoring sessions. Intervene when necessary or manually create new optimized learning blocks using the intelligent scheduler.</p>
        </section>

        <section class="filter-panel">
            <form method="GET" style="display:flex; width:100%; gap:15px; align-items:center;">
                <input type="text" name="search_subject" placeholder="Search by Subject..." value="<?php echo htmlspecialchars($searchSub); ?>">
                <select name="program">
                    <option value="">All Programs</option>
                    <?php foreach($programs as $p): ?>
                        <option value="<?php echo htmlspecialchars($p); ?>" <?php if($programFilter == $p) echo 'selected'; ?>><?php echo htmlspecialchars($p); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="status">
                    <option value="">All Statuses</option>
                    <option value="scheduled" <?php if($statusFilter=='scheduled') echo 'selected'; ?>>Scheduled</option>
                    <option value="completed" <?php if($statusFilter=='completed') echo 'selected'; ?>>Completed</option>
                    <option value="cancelled" <?php if($statusFilter=='cancelled') echo 'selected'; ?>>Cancelled</option>
                </select>
                <button type="submit" class="btn-filter"><i class="fa-solid fa-filter" style="margin-right: 8px;"></i> Apply Filter</button>
                
                <?php if($statusFilter !== '' || $searchSub !== '' || $programFilter !== ''): ?>
                    <a href="admin_sessions.php" class="btn-reset" title="Clear Filters"><i class="fa-solid fa-rotate-right"></i> Reset</a>
                <?php endif; ?>
            </form>
        </section>

        <div class="tab-nav">
            <button class="tab-btn active" onclick="switchTab('group', this)">Group (<?php echo count($groupedSessions); ?>)</button>
            <button class="tab-btn" onclick="switchTab('individual', this)">Individual (<?php echo count($individualSessions); ?>)</button>
            <button class="tab-btn" onclick="switchTab('add', this)">+ New Session</button>
        </div>

        <div id="group" class="tab-content">
            <div class="section-card">
                <table>
                    <thead><tr><th>Subject</th><th>Venue</th><th>Schedule</th><th>Tutor</th><th>Tutees</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                        <?php if(empty($groupedSessions)): ?>
                            <tr><td colspan="7" style="text-align:center; padding:60px; color:var(--text-muted); font-weight: 600;"><i class="fa-solid fa-folder-open" style="font-size: 2rem; margin-bottom: 10px; display: block; opacity: 0.3;"></i>No group sessions found.</td></tr>
                        <?php else: ?>
                            <?php foreach($groupedSessions as $gs): ?>
                            <tr>
                                <td><div style="font-weight:800; font-size:1rem; color:var(--text-main);"><?php echo htmlspecialchars($gs['subject']); ?></div><span class="prog-badge"><?php echo htmlspecialchars($gs['tutor_program']); ?></span></td>
                                <td style="font-weight:700;"><i class="fa-solid fa-location-dot" style="color:var(--primary); margin-right: 6px;"></i> <?php echo htmlspecialchars($gs['venue']); ?></td>
                                <td><div style="font-weight:800; color:var(--text-main); margin-bottom:4px;"><?php echo date("d M Y", strtotime($gs['session_date'])); ?></div><small style="color:var(--text-muted); font-weight:700;"><i class="fa-regular fa-clock" style="margin-right:4px;"></i><?php echo substr($gs['start_time'],0,5); ?> - <?php echo substr($gs['end_time'],0,5); ?></small></td>
                                <td style="font-weight:800; color:var(--primary-dark);"><?php echo htmlspecialchars($gs['tutor_name']); ?></td>
                                
                                <td>
                                    <div class="tutee-list-container">
                                        <?php foreach($gs['tutees'] as $t): 
                                            $isAbsent = ($t['attendance'] === 'absent');
                                            $pillClass = $isAbsent ? 'tutee-pill pill-absent' : 'tutee-pill';
                                        ?>
                                            <span class="<?php echo $pillClass; ?> interactive" onclick="toggleAttendance(<?php echo $t['sid']; ?>, this)" title="Click to toggle attendance">
                                                <i class="fa-solid fa-user<?php echo $isAbsent ? '-slash' : ''; ?>"></i> 
                                                <?php echo htmlspecialchars($t['name']); ?>
                                                <?php if($gs['status'] == 'scheduled'): ?>
                                                    <form method="post" style="display:inline;" onsubmit="event.stopPropagation(); return confirm('Remove student?');">
                                                        <input type="hidden" name="remove_sid" value="<?php echo $t['sid']; ?>">
                                                        <input type="hidden" name="group_id" value="<?php echo $gs['group_id']; ?>">
                                                        <button type="submit" name="remove_tutee" class="btn-remove-tutee" title="Remove Student"><i class="fa-solid fa-xmark"></i></button>
                                                    </form>
                                                <?php endif; ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php if($gs['status'] == 'scheduled'): ?>
                                        <button class="add-tutee-btn" onclick="toggleAddForm('add-grp-<?php echo $gs['group_id']; ?>')"><i class="fa-solid fa-plus"></i> Add Student</button>
                                        <form id="add-grp-<?php echo $gs['group_id']; ?>" class="add-tutee-form" method="post">
                                            <input type="hidden" name="base_sid" value="<?php echo $gs['session_ids'][0]; ?>">
                                            <select name="new_tutee_id" class="inline-edit-input" style="background:#fff;" required>
                                                <option value="">Select student...</option>
                                                <?php foreach($tutees_list as $tl): 
                                                    $alreadyIn = false; foreach($gs['tutees'] as $ex) { if($ex['uid']==$tl['user_id']) $alreadyIn=true; }
                                                    if(!$alreadyIn): ?>
                                                    <option value="<?php echo $tl['user_id']; ?>"><?php echo htmlspecialchars($tl['full_name']); ?></option>
                                                <?php endif; endforeach; ?>
                                            </select>
                                            <button type="submit" name="add_tutee" class="btn-filter" style="width:100%; height:36px; padding:0; font-size:0.8rem; margin-top:5px;">Confirm Add</button>
                                        </form>
                                    <?php endif; ?>
                                </td>

                                <td><span class="badge <?php echo $gs['status']; ?>"><?php echo $gs['status']; ?></span></td>
                                
                                <td style="min-width: 250px;">
                                    <?php if($gs['status'] == 'scheduled'): ?>
                                        <form method="post" class="edit-form">
                                            <input type="hidden" name="group_id" value="<?php echo $gs['group_id']; ?>">
                                            <div>
                                                <label style="font-size:0.65rem; font-weight:800; color:var(--text-muted); text-transform:uppercase;">Date</label>
                                                <input type="date" name="session_date" class="inline-edit-input" value="<?php echo $gs['session_date']; ?>">
                                            </div>
                                            <div class="time-edit-grid">
                                                <div>
                                                    <label>Start</label>
                                                    <input type="time" name="start_time" class="inline-edit-input" value="<?php echo $gs['start_time']; ?>">
                                                </div>
                                                <div>
                                                    <label>End</label>
                                                    <input type="time" name="end_time" class="inline-edit-input" value="<?php echo $gs['end_time']; ?>">
                                                </div>
                                            </div>
                                            <div>
                                                <label style="font-size:0.65rem; font-weight:800; color:var(--text-muted); text-transform:uppercase;">Venue</label>
                                                <input type="text" name="venue" class="inline-edit-input" value="<?php echo htmlspecialchars($gs['venue']); ?>">
                                            </div>
                                            <div class="action-grid">
                                                <button type="submit" name="update_group" class="btn-mgmt btn-save"><i class="fa-solid fa-rotate"></i> Update</button>
                                                <button type="submit" name="cancel_group" class="btn-mgmt btn-delete" onclick="return confirm('Cancel this entire group session?');"><i class="fa-solid fa-ban"></i> Drop</button>
                                            </div>
                                        </form>
                                    <?php else: ?>
                                        <span style="color:var(--text-muted); font-size:0.8rem; font-weight:700;">No actions available</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div id="individual" class="tab-content" style="display:none;">
            <div class="section-card">
                <table>
                    <thead><tr><th>Subject</th><th>Venue</th><th>Schedule</th><th>Tutor</th><th>Tutee</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                        <?php if(empty($individualSessions)): ?>
                            <tr><td colspan="7" style="text-align:center; padding:60px; color:var(--text-muted); font-weight: 600;"><i class="fa-solid fa-folder-open" style="font-size: 2rem; margin-bottom: 10px; display: block; opacity: 0.3;"></i>No individual sessions found.</td></tr>
                        <?php else: ?>
                            <?php foreach($individualSessions as $s): ?>
                            <tr>
                                <td><div style="font-weight:800; font-size:1rem; color:var(--text-main);"><?php echo htmlspecialchars($s['subject']); ?></div><span class="prog-badge"><?php echo htmlspecialchars($s['tutor_program']); ?></span></td>
                                <td style="font-weight:700;"><i class="fa-solid fa-location-dot" style="color:var(--primary); margin-right: 6px;"></i> <?php echo htmlspecialchars($s['venue']); ?></td>
                                <td><div style="font-weight:800; color:var(--text-main); margin-bottom:4px;"><?php echo date("d M Y", strtotime($s['session_date'])); ?></div><small style="color:var(--text-muted); font-weight:700;"><i class="fa-regular fa-clock" style="margin-right:4px;"></i><?php echo substr($s['start_time'],0,5); ?> - <?php echo substr($s['end_time'],0,5); ?></small></td>
                                <td style="font-weight:800; color:var(--primary-dark);"><?php echo htmlspecialchars($s['tutor_name']); ?></td>
                                
                                <td>
                                    <?php 
                                        $isAbsent = ($s['attendance'] === 'absent');
                                        $pillClass = $isAbsent ? 'tutee-pill pill-absent' : 'tutee-pill';
                                    ?>
                                    <span class="<?php echo $pillClass; ?> interactive" onclick="toggleAttendance(<?php echo $s['session_id']; ?>, this)" title="Click to toggle attendance">
                                        <i class="fa-solid fa-user<?php echo $isAbsent ? '-slash' : ''; ?>"></i> 
                                        <?php echo htmlspecialchars($s['tutee_name']); ?>
                                        <?php if($s['status'] == 'scheduled'): ?>
                                            <form method="post" style="display:inline;" onsubmit="event.stopPropagation(); return confirm('Remove student?');">
                                                <input type="hidden" name="remove_sid" value="<?php echo $s['session_id']; ?>">
                                                <button type="submit" name="remove_tutee" class="btn-remove-tutee" title="Cancel Session"><i class="fa-solid fa-xmark"></i></button>
                                            </form>
                                        <?php endif; ?>
                                    </span>
                                    <?php if($s['status'] == 'scheduled'): ?>
                                        <button class="add-tutee-btn" onclick="toggleAddForm('add-ind-<?php echo $s['session_id']; ?>')" style="margin-top:8px;"><i class="fa-solid fa-plus"></i> Add Student</button>
                                        <form id="add-ind-<?php echo $s['session_id']; ?>" class="add-tutee-form" method="post">
                                            <input type="hidden" name="base_sid" value="<?php echo $s['session_id']; ?>">
                                            <select name="new_tutee_id" class="inline-edit-input" style="background:#fff;" required>
                                                <option value="">Select student...</option>
                                                <?php foreach($tutees_list as $tl): if($tl['user_id'] != $s['tutee_id']): ?>
                                                    <option value="<?php echo $tl['user_id']; ?>"><?php echo htmlspecialchars($tl['full_name']); ?></option>
                                                <?php endif; endforeach; ?>
                                            </select>
                                            <button type="submit" name="add_tutee" class="btn-filter" style="width:100%; height:36px; padding:0; font-size:0.8rem; margin-top:5px;">Form Group</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                                
                                <td><span class="badge <?php echo $s['status']; ?>"><?php echo $s['status']; ?></span></td>
                                
                                <td style="min-width: 250px;">
                                    <?php if($s['status'] == 'scheduled'): ?>
                                        <form method="post" class="edit-form">
                                            <input type="hidden" name="session_id" value="<?php echo $s['session_id']; ?>">
                                            <div>
                                                <label style="font-size:0.65rem; font-weight:800; color:var(--text-muted); text-transform:uppercase;">Date</label>
                                                <input type="date" name="session_date" class="inline-edit-input" value="<?php echo $s['session_date']; ?>">
                                            </div>
                                            <div class="time-edit-grid">
                                                <div>
                                                    <label>Start</label>
                                                    <input type="time" name="start_time" class="inline-edit-input" value="<?php echo $s['start_time']; ?>">
                                                </div>
                                                <div>
                                                    <label>End</label>
                                                    <input type="time" name="end_time" class="inline-edit-input" value="<?php echo $s['end_time']; ?>">
                                                </div>
                                            </div>
                                            <div>
                                                <label style="font-size:0.65rem; font-weight:800; color:var(--text-muted); text-transform:uppercase;">Venue</label>
                                                <input type="text" name="venue" class="inline-edit-input" value="<?php echo htmlspecialchars($s['venue']); ?>">
                                            </div>
                                            <div class="action-grid">
                                                <button type="submit" name="update_individual" class="btn-mgmt btn-save"><i class="fa-solid fa-rotate"></i> Update</button>
                                                <button type="submit" name="cancel_session" class="btn-mgmt btn-delete" onclick="return confirm('Cancel this session?');"><i class="fa-solid fa-ban"></i> Drop</button>
                                            </div>
                                        </form>
                                    <?php else: ?>
                                        <span style="color:var(--text-muted); font-size:0.8rem; font-weight:700;">No actions available</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div id="add" class="tab-content" style="display:none;">
            <div class="form-card">
                <form method="POST" id="createSessionForm">
                    <div class="form-section">
                        <div class="section-label"><i class="fa-solid fa-filter"></i> Program Filter</div>
                        <div class="field-group">
                            <label>Filter Mentors & Students by Program</label>
                            <select id="programFilter" class="form-input" onchange="applyProgramFilter()" style="border-color: var(--primary);">
                                <option value="">-- Show All Programs --</option>
                                <?php foreach($programs as $p): ?>
                                    <option value="<?php echo htmlspecialchars($p); ?>"><?php echo htmlspecialchars($p); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="section-label"><i class="fa-solid fa-user-plus"></i> Select Participants</div>
                        <div class="field-group">
                            <label>Assign Mentor (Tutor)</label>
                            <select name="tutor_id" id="tutorSelect" class="form-input" required onchange="resetTimings()">
                                <option value="">-- Choose Tutor --</option>
                                <?php foreach($tutors_list as $tl): ?>
                                    <option value="<?php echo $tl['user_id']; ?>" data-program="<?php echo htmlspecialchars($tl['program']); ?>">
                                        <?php echo htmlspecialchars($tl['full_name']); ?> (<?php echo htmlspecialchars($tl['program']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field-group">
                            <label>Select Students (Tutees) <small style="color:var(--primary); font-weight: 800;">- Max 10</small></label>
                            <div class="tutee-box">
                                <div class="tutee-grid">
                                    <?php foreach($tutees_list as $tel): ?>
                                        <label class="tutee-item" data-program="<?php echo htmlspecialchars($tel['program']); ?>" for="tutee_<?php echo $tel['user_id']; ?>">
                                            <input type="checkbox" name="tutee_ids[]" value="<?php echo $tel['user_id']; ?>" id="tutee_<?php echo $tel['user_id']; ?>" class="tutee-cb" onchange="resetTimings()">
                                            <div><div style="font-weight: 800; color: var(--text-main); font-size: 0.9rem;"><?php echo htmlspecialchars($tel['full_name']); ?></div><small style="color:var(--text-muted); font-weight:700;"><?php echo htmlspecialchars($tel['program']); ?></small></div>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="section-label"><i class="fa-solid fa-calendar-plus"></i> Intelligent Scheduling</div>
                        
                        <div class="field-group">
                            <label>Recommended Availability <span style="font-weight: 600; font-size: 0.75rem; color: var(--text-muted);">Find a time everyone is free</span></label>
                            <div style="display: flex; gap: 15px;">
                                <button type="button" class="find-fit-btn" onclick="fetchBestFits()">
                                    <i class="fa-solid fa-wand-magic-sparkles"></i> Find Best Fit
                                </button>
                                <select id="recommendedSlots" class="form-input" style="flex: 1;" onchange="applyRecommendedSlot()">
                                    <option value="">-- Click 'Find Best Fit' to scan schedules --</option>
                                </select>
                            </div>
                            <small id="slotMsg" style="color: var(--primary-dark); font-weight: 700; margin-top: 8px; display: block;"></small>
                        </div>

                        <hr style="border: none; border-top: 2px dashed var(--border); margin: 30px 0;">

                        <div class="section-label"><i class="fa-solid fa-map-location-dot"></i> Manual Details Override</div>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                            <div class="field-group" style="grid-column: span 2;"><label>Subject Title</label><input type="text" name="subject" class="form-input" required></div>
                            <div class="field-group"><label>Venue</label><input type="text" name="venue" class="form-input" required></div>
                            <div class="field-group"><label>Date</label><input type="date" name="date" id="sessDate" class="form-input" required></div>
                            <div class="field-group"><label>Start Time</label><input type="time" name="start" id="sessStart" class="form-input" required></div>
                            <div class="field-group"><label>End Time</label><input type="time" name="end" id="sessEnd" class="form-input" required></div>
                        </div>
                    </div>
                    <button type="submit" name="create_session" class="btn-submit">Schedule Session</button>
                </form>
            </div>
        </div>
    </main>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => { 
    if (document.getElementById('autoAlert')) {
        setTimeout(() => document.getElementById('autoAlert').remove(), 4500); 
    }
});

function toggleSidebar(){
    document.getElementById('sidebar').classList.toggle('collapsed');
    document.getElementById('layout').classList.toggle('sidebar-collapsed');
    document.getElementById('toggleIcon').classList.toggle('fa-chevron-right');
}

function switchTab(id, btn) {
    document.querySelectorAll('.tab-content').forEach(t => t.style.display = 'none');
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    document.getElementById(id).style.display = 'block';
    btn.classList.add('active');
}

function toggleAddForm(formId) {
    const form = document.getElementById(formId);
    form.style.display = (form.style.display === 'none' || form.style.display === '') ? 'flex' : 'none';
}

function toggleAttendance(sessionId, element) {
    const isAbsent = element.classList.contains('pill-absent');
    const newStatus = isAbsent ? 'present' : 'absent';
    
    // Optimistic UI update for immediate feedback
    if(isAbsent) {
        element.classList.remove('pill-absent');
        element.querySelector('i').classList.remove('fa-user-slash');
        element.querySelector('i').classList.add('fa-user');
    } else {
        element.classList.add('pill-absent');
        element.querySelector('i').classList.remove('fa-user');
        element.querySelector('i').classList.add('fa-user-slash');
    }

    const xhr = new XMLHttpRequest();
    xhr.open("POST", "", true);
    xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
    xhr.onreadystatechange = function () {
        if (xhr.readyState === 4 && xhr.status === 200 && xhr.responseText !== 'success') {
            // If AJAX fails, revert the optimistic update
            alert("Error updating attendance.");
            element.classList.toggle('pill-absent');
        }
    };
    xhr.send("ajax_toggle_attendance=1&session_id=" + sessionId + "&status=" + newStatus);
}

// Ensure max 10 tutees are checked
const checkboxes = document.querySelectorAll('.tutee-cb');
checkboxes.forEach(cb => {
    cb.addEventListener('change', function() {
        if (document.querySelectorAll('.tutee-cb:checked').length > 10) { this.checked = false; alert("Max 10 students allowed."); }
    });
});

// Program Filter Logic
function applyProgramFilter() {
    const prog = document.getElementById('programFilter').value;
    
    // Filter Tutors
    const tutorSelect = document.getElementById('tutorSelect');
    Array.from(tutorSelect.options).forEach(opt => {
        if(opt.value === "") return; 
        if(prog === "" || opt.getAttribute('data-program') === prog) {
            opt.style.display = '';
        } else {
            opt.style.display = 'none';
        }
    });
    tutorSelect.value = ""; // Reset tutor selection

    // Filter Tutees
    const tutees = document.querySelectorAll('.tutee-item');
    tutees.forEach(t => {
        if(prog === "" || t.getAttribute('data-program') === prog) {
            t.style.display = 'flex';
        } else {
            t.style.display = 'none';
            t.querySelector('input').checked = false; // Uncheck hidden students
        }
    });

    resetTimings();
}

function resetTimings() {
    document.getElementById('recommendedSlots').innerHTML = '<option value="">-- Click \'Find Best Fit\' to scan schedules --</option>';
    document.getElementById('slotMsg').innerText = '';
}

// AJAX: Find Best Fit Timings
function fetchBestFits() {
    const tutor_id = document.getElementById('tutorSelect').value;
    const tutee_cbs = document.querySelectorAll('.tutee-cb:checked');
    const tutee_ids = Array.from(tutee_cbs).map(cb => cb.value);

    const slotSelect = document.getElementById('recommendedSlots');
    const msg = document.getElementById('slotMsg');

    if(!tutor_id || tutee_ids.length === 0) {
        alert("Please select 1 Tutor and at least 1 Student first.");
        return;
    }

    slotSelect.innerHTML = '<option value="">Scanning schedules...</option>';
    msg.innerText = "";
    msg.style.color = "var(--primary-dark)";

    const formData = new FormData();
    formData.append('ajax_find_slots', 1);
    formData.append('tutor_id', tutor_id);
    formData.append('tutee_ids', JSON.stringify(tutee_ids));

    fetch('admin_sessions.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if(data.length === 0) {
            slotSelect.innerHTML = '<option value="">No common slots found.</option>';
            msg.innerText = "No exact matching time slots found. You must set the time manually below.";
            msg.style.color = "var(--primary)"; 
        } else {
            slotSelect.innerHTML = '<option value="">-- Select a Recommended Slot --</option>';
            data.forEach(slot => {
                const opt = document.createElement('option');
                opt.value = slot.date + '|' + slot.start + '|' + slot.end;
                opt.textContent = slot.date_formatted + ' : ' + slot.label;
                slotSelect.appendChild(opt);
            });
            msg.innerText = "Found " + data.length + " perfectly matching time slot(s)!";
            msg.style.color = "var(--success)";
        }
    })
    .catch(err => {
        slotSelect.innerHTML = '<option value="">Error loading slots.</option>';
        console.error(err);
    });
}

// Apply the recommended slot to the manual fields
function applyRecommendedSlot() {
    const val = document.getElementById('recommendedSlots').value;
    if(val) {
        const parts = val.split('|');
        document.getElementById('sessDate').value = parts[0];
        document.getElementById('sessStart').value = parts[1];
        document.getElementById('sessEnd').value = parts[2];
        
        // Add a quick visual highlight to show they updated
        const inputs = [document.getElementById('sessDate'), document.getElementById('sessStart'), document.getElementById('sessEnd')];
        inputs.forEach(el => {
            el.style.backgroundColor = "var(--primary-soft)";
            el.style.borderColor = "var(--primary)";
            setTimeout(() => { 
                el.style.backgroundColor = "#fff"; 
                el.style.borderColor = "var(--border)";
            }, 800);
        });
    }
}
</script>
</body>
</html>