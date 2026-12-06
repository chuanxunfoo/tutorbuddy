<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
include("../config/db.php");
require_once __DIR__ . '/../includes/booking_helpers.php';
require_once __DIR__ . '/../includes/sheets_sync.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$role    = $_SESSION['role'];
$filter_subject = isset($_GET['subject']) ? trim($_GET['subject']) : '';
$selectedWeek = isset($_GET['week_start']) ? $_GET['week_start'] : '';
$duplicate_error = false;
$conflict_error = false;

/* =========================
   POST HANDLING (BOOK/ARRANGE)
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $other_id = ($role === 'tutee') ? (int)$_POST['tutor_id'] : (int)$_POST['tutee_id'];
    $subject  = isset($_POST['subject']) ? trim($_POST['subject']) : '';
    $date     = isset($_POST['date']) ? trim($_POST['date']) : '';
    $start    = isset($_POST['start']) ? trim($_POST['start']) : '';
    $end      = isset($_POST['end']) ? trim($_POST['end']) : '';

    $start_sql = date('H:i:s', strtotime($start));
    $end_sql   = date('H:i:s', strtotime($end));

    // Block invalid ranges and any overlapping session OR pending request
    $bad_range = (strtotime($end_sql) <= strtotime($start_sql));
    $tutor_id_chk = ($role === 'tutor') ? $user_id : $other_id;
    $tutee_id_chk = ($role === 'tutee') ? $user_id : $other_id;
    $clash = $bad_range || tb_has_booking_conflict($conn, $tutor_id_chk, $tutee_id_chk, $date, $start_sql, $end_sql);

    if ($clash) {
        $conflict_error = true;
    } elseif (isset($_POST['request_session']) && $role === 'tutee') {
        $stmt = $conn->prepare("INSERT IGNORE INTO tutor_requests (tutee_id, tutor_id, subject, preferred_date, preferred_start, preferred_end, status, created_at) VALUES (?, ?, ?, ?, ?, ?, 'pending', NOW())");
        $stmt->bind_param("iissss", $user_id, $other_id, $subject, $date, $start_sql, $end_sql);
        $stmt->execute();
        if ($stmt->affected_rows > 0) {
            $rid = $stmt->insert_id;
            $stmt->close();
            tb_sheets_log_request('created', array(
                'request_id' => $rid, 'tutee_id' => $user_id, 'tutor_id' => $other_id,
                'subject' => $subject, 'preferred_date' => $date, 'preferred_start' => $start_sql,
                'preferred_end' => $end_sql, 'status' => 'pending', 'session_type' => 'individual'
            ));
            header("Location: tutee_requests.php");
            exit();
        }
        $duplicate_error = true;
        $stmt->close();
    } elseif (isset($_POST['schedule_session']) && $role === 'tutor') {
        $stmt = $conn->prepare("INSERT IGNORE INTO tutor_requests (tutee_id, tutor_id, subject, preferred_date, preferred_start, preferred_end, status, created_at) VALUES (?, ?, ?, ?, ?, ?, 'pending', NOW())");
        $stmt->bind_param("iissss", $other_id, $user_id, $subject, $date, $start_sql, $end_sql);
        $stmt->execute();
        if ($stmt->affected_rows > 0) {
            $rid = $stmt->insert_id;
            $stmt->close();
            tb_sheets_log_request('created', array(
                'request_id' => $rid, 'tutee_id' => $other_id, 'tutor_id' => $user_id,
                'subject' => $subject, 'preferred_date' => $date, 'preferred_start' => $start_sql,
                'preferred_end' => $end_sql, 'status' => 'pending', 'session_type' => 'individual'
            ));
            header("Location: tutor_requests.php");
            exit();
        }
        $duplicate_error = true;
        $stmt->close();
    }
}

/* =========================
   WEEK HANDLING (Fixed to default to Current Week)
========================= */
$weeks = array();
$sql = "SELECT DISTINCT week_start FROM availability ORDER BY week_start ASC";
$result = $conn->query($sql);
while ($row = $result->fetch_assoc()) { $weeks[] = $row['week_start']; }

// Find the exact Monday of the current week
$today = new DateTime();
$today->setTime(0,0,0);
$w = (int)$today->format('w'); // 0 (Sun) to 6 (Sat)
$offset = ($w == 0) ? 6 : $w - 1; // Mon=0, Tue=1... Sun=6
$thisMonday = clone $today;
$thisMonday->modify("-$offset days");
$thisMondayStr = $thisMonday->format('Y-m-d');

// Determine what the DEFAULT week should be
$defaultWeekStart = null;
if (in_array($thisMondayStr, $weeks)) {
    // Current week exists in database
    $defaultWeekStart = $thisMondayStr;
} else {
    // Fallback: find the next closest future week
    foreach ($weeks as $wk) {
        if ($wk >= $thisMondayStr) {
            $defaultWeekStart = $wk;
            break;
        }
    }
    // Final fallback: just use the last available week or current Monday
    if (!$defaultWeekStart) $defaultWeekStart = !empty($weeks) ? end($weeks) : $thisMondayStr;
}

// Assign Current Week Start based on User Filter OR Default
if ($selectedWeek && in_array($selectedWeek, $weeks)) {
    $currentWeekStart = $selectedWeek;
} else {
    $currentWeekStart = $defaultWeekStart;
}

/* Time helpers live in includes/booking_helpers.php */
function generateOneHourSlotsFromSlots($slots) {
    return tb_generate_one_hour_slots($slots);
}

/* =========================
   FETCH PROFILES (APPROVED ONLY)
========================= */
$profiles = array();
$subjects_list = array();

if ($role === 'tutor') {
    $sql = "SELECT u.user_id, u.full_name, u.program, u.profile_image, IFNULL(td.subjects,''), IFNULL(td.results,''), IFNULL(td.subject_teacher,'') 
            FROM users u 
            LEFT JOIN tutee_details td ON u.user_id = td.user_id 
            WHERE u.role='tutee' AND u.is_approved = 1";
            
    if ($filter_subject !== "") $sql .= " AND td.subjects LIKE ?";
    $stmt = $conn->prepare($sql);
    if ($filter_subject !== "") { $like = "%".$filter_subject."%"; $stmt->bind_param("s", $like); }
    $stmt->execute();
    $stmt->bind_result($uid, $fname, $prog, $pimg, $subs, $res, $lect);
    while ($stmt->fetch()) {
        $profiles[$uid] = array('user_id'=>$uid, 'full_name'=>$fname, 'program'=>$prog, 'profile_image'=>$pimg, 'subjects'=>$subs, 'results'=>$res, 'lecturer'=>$lect, 'availability'=>array());
        if (!empty($subs)){ foreach(explode(',',$subs) as $s){ $subjects_list[trim($s)]=true; } }
    }
} else {
    $sql = "SELECT u.user_id, u.full_name, u.program, u.profile_image, 
            (SELECT GROUP_CONCAT(subject SEPARATOR ', ') FROM tutor_subjects WHERE tutor_id = u.user_id),
            'A+', 
            IFNULL(td.referee, 'N/A')
            FROM users u 
            LEFT JOIN tutor_details td ON u.user_id = td.user_id
            WHERE u.role='tutor' AND u.is_approved = 1";
            
    if ($filter_subject !== "") $sql .= " AND EXISTS (SELECT 1 FROM tutor_subjects ts WHERE ts.tutor_id = u.user_id AND ts.subject LIKE ?)";
    $stmt = $conn->prepare($sql);
    if ($filter_subject !== "") { $like = "%".$filter_subject."%"; $stmt->bind_param("s", $like); }
    $stmt->execute();
    $stmt->bind_result($uid, $fname, $prog, $pimg, $subs, $res, $lect);
    while ($stmt->fetch()) {
        $profiles[$uid] = array('user_id'=>$uid, 'full_name'=>$fname, 'program'=>$prog, 'profile_image'=>$pimg, 'subjects'=>$subs, 'results'=>$res, 'lecturer'=>$lect, 'availability'=>array());
        if (!empty($subs)){ foreach(explode(',',$subs) as $s){ $subjects_list[trim($s)]=true; } }
    }
}
$stmt->close();
$subjects_list = array_keys($subjects_list);

/* FETCH AVAILABILITY — then keep only slots that OVERLAP with the logged-in user */
$my_raw_by_day = tb_fetch_availability_map($conn, $user_id, $currentWeekStart);

if (!empty($profiles)){
    $ids = array_keys($profiles);
    $placeholders = implode(',', array_fill(0,count($ids),'?'));
    $sql = "SELECT user_id, week_start, day_of_week, time_slot FROM availability WHERE user_id IN ($placeholders) AND week_start = ? ORDER BY FIELD(day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday'), time_slot ASC";
    $stmt = $conn->prepare($sql);
    $types = str_repeat('i',count($ids)).'s';
    $bindParams = array($types);
    foreach($ids as $id) $bindParams[] = $id;
    $bindParams[] = $currentWeekStart;
    $refs = array(); foreach($bindParams as $k => $v) $refs[$k] = &$bindParams[$k];
    call_user_func_array(array($stmt, 'bind_param'), $refs);
    $stmt->execute();
    $stmt->bind_result($uid, $week, $day, $slot);

    $other_raw = array();
    while ($stmt->fetch()){
        $other_raw[$uid][$day][] = $slot;
    }
    $stmt->close();

    $dayIndex = array('Monday'=>0,'Tuesday'=>1,'Wednesday'=>2,'Thursday'=>3,'Friday'=>4);
    foreach ($other_raw as $uid => $byDay) {
        $overlap = tb_generate_overlapping_one_hour_slots($byDay, $my_raw_by_day);
        // If viewer has no availability set yet, fall back to the other person's slots
        // so new users can still browse — but prefer true overlap when both exist.
        $use = !empty($my_raw_by_day) ? $overlap : array();
        if (empty($my_raw_by_day)) {
            foreach ($byDay as $d => $slots) {
                $use[$d] = tb_generate_one_hour_slots($slots);
            }
        }
        foreach ($use as $day => $hourSlots) {
            if (!isset($dayIndex[$day])) continue;
            $dateObj = new DateTime($currentWeekStart);
            $dateObj->modify('+'.$dayIndex[$day].' days');
            $dateKey = $dateObj->format('Y-m-d');
            $tutor_for_slot = ($role === 'tutor') ? $user_id : (int)$uid;
            $tutee_for_slot = ($role === 'tutee') ? $user_id : (int)$uid;
            $openSlots = tb_filter_open_slots($conn, $tutor_for_slot, $tutee_for_slot, $dateKey, $hourSlots);
            foreach ($openSlots as $hs) {
                $profiles[$uid]['availability'][$day][$dateKey][] = $hs;
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connect | TutorBuddy</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    
    <style>
        <?php if ($role === 'tutor'): ?>
            /* =========================
               TUTOR DESIGN (COBALT BLUE)
            ========================= */
            :root {
                --primary: #0062ff; 
                --primary-light: #e5f0ff;
                --primary-dark: #004acc;
                --accent: #00b4d8; 
                
                --surface: #ffffff;
                --background: #f4f7f9;
                --text-main: #0f172a;
                --text-muted: #64748b;
                --border: #e2e8f0;
                
                --sidebar-bg: linear-gradient(180deg, #0a192f 0%, #002b5e 100%);
                --sidebar-text: #ffffff;
                --sidebar-text-muted: #94a3b8;
                --sidebar-text-active: #ffffff;
                --sidebar-hover: rgba(255,255,255,0.08);
                --sidebar-width: 280px;
                --sidebar-collapsed-width: 88px;
                
                --shadow-sm: 0 1px 3px rgba(0,0,0,0.05);
                --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.05), 0 2px 4px -1px rgba(0,0,0,0.03);
                --shadow-lg: 0 10px 25px -3px rgba(0,0,0,0.05), 0 4px 6px -2px rgba(0,0,0,0.03);
                --shadow-hover: 0 20px 25px -5px rgba(0, 98, 255, 0.15), 0 10px 10px -5px rgba(0, 98, 255, 0.05);

                --btn-bg: var(--primary);
                --btn-text: #ffffff;
                --btn-hover: var(--primary-dark);

                --reset-bg: #fee2e2;
                --reset-text: #dc2626;
                --reset-border: #fecaca;
                --reset-hover: #fca5a5;
                
                --hero-bg: linear-gradient(135deg, rgba(10, 25, 47, 0.85) 0%, rgba(0, 98, 255, 0.75) 100%), url('https://images.unsplash.com/photo-1434030216411-0b793f4b4173?auto=format&fit=crop&w=2000&q=80');
            }
        <?php else: ?>
            /* =========================
               TUTEE DESIGN (BRIGHT EDUCATIONAL YELLOW)
            ========================= */
            :root {
                --primary: #f59e0b; 
                --primary-light: #fef3c7;
                --primary-dark: #b45309;
                --accent: #fbb6ce; 
                
                --surface: #ffffff;
                --background: #f8fafc;
                --text-main: #0f172a;
                --text-muted: #64748b;
                --border: #e2e8f0;
                
                --sidebar-bg: linear-gradient(180deg, #facc15 0%, #f59e0b 100%);
                --sidebar-text: #422006;
                --sidebar-text-muted: #713f12;
                --sidebar-text-active: #b45309;
                --sidebar-hover: rgba(255,255,255,0.3);
                --sidebar-width: 280px;
                --sidebar-collapsed-width: 88px;
                
                --shadow-sm: 0 1px 3px rgba(0,0,0,0.05);
                --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.05), 0 2px 4px -1px rgba(0,0,0,0.03);
                --shadow-lg: 0 10px 25px -3px rgba(0,0,0,0.05), 0 4px 6px -2px rgba(0,0,0,0.03);
                --shadow-hover: 0 20px 25px -5px rgba(245, 158, 11, 0.15), 0 10px 10px -5px rgba(245, 158, 11, 0.05);

                --btn-bg: var(--primary);
                --btn-text: #ffffff;
                --btn-hover: var(--primary-dark);

                --reset-bg: #fee2e2;
                --reset-text: #dc2626;
                --reset-border: #fecaca;
                --reset-hover: #fca5a5;
                
                --hero-bg: linear-gradient(135deg, rgba(66, 32, 6, 0.85) 0%, rgba(245, 158, 11, 0.8) 100%), url('https://images.unsplash.com/photo-1522202176988-66273c2fd55f?auto=format&fit=crop&w=2000&q=80');
            }
        <?php endif; ?>

        * { margin: 0; padding: 0; box-sizing: border-box; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--background); color: var(--text-main); -webkit-font-smoothing: antialiased; overflow-x: hidden; }
        .layout { display: flex; min-height: 100vh; }

        /* --- SIDEBAR --- */
        .sidebar { 
            width: var(--sidebar-width); background: var(--sidebar-bg); color: var(--sidebar-text); 
            display: flex; flex-direction: column; padding: 32px 20px; position: fixed; height: 100vh; z-index: 1000;
            border-right: 1px solid rgba(255,255,255,0.05);
            <?php if($role === 'tutee') echo "box-shadow: 4px 0 20px rgba(245, 158, 11, 0.15);"; ?>
        }
        .sidebar.collapsed { width: var(--sidebar-collapsed-width); padding: 32px 16px; }

        .nav-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 40px; padding: 0 10px; }
        
        <?php if ($role === 'tutor'): ?>
            .nav-brand { font-size: 1.4rem; font-weight: 800; white-space: nowrap; overflow: hidden; letter-spacing: -0.02em; color: #fff;}
            .nav-brand span { color: #66a3ff; }
        <?php else: ?>
            .nav-brand { font-size: 1.4rem; font-weight: 900; white-space: nowrap; overflow: hidden; letter-spacing: -0.02em; color: var(--sidebar-text); }
            .nav-brand span { color: #ffffff; text-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        <?php endif; ?>
        
        .sidebar.collapsed .nav-brand { opacity: 0; width: 0; }

        .toggle-btn { background: rgba(255,255,255,0.2); border: none; color: var(--sidebar-text); width: 36px; height: 36px; border-radius: 10px; cursor: pointer; display: flex; align-items: center; justify-content: center; backdrop-filter: blur(4px); }
        .toggle-btn:hover { background: <?php echo ($role === 'tutor') ? 'var(--primary)' : 'rgba(255,255,255,0.4)'; ?>; transform: scale(1.05); }

        .nav-menu { flex: 1; }
        .nav-item { display: flex; align-items: center; gap: 14px; padding: 14px 16px; color: var(--sidebar-text-muted); text-decoration: none; border-radius: 14px; font-size: 0.9rem; font-weight: <?php echo ($role==='tutor') ? '600' : '700'; ?>; margin-bottom: 6px; position: relative;}
        .nav-item i { min-width: 22px; font-size: 1.1rem; text-align: center; }
        .sidebar.collapsed .nav-item span { display: none; }
        
        .nav-item:hover { color: var(--sidebar-text); background: var(--sidebar-hover); transform: translateX(5px); }
        
        <?php if($role === 'tutor'): ?>
            .nav-item.active { background: var(--primary); color: #fff; box-shadow: 0 4px 12px rgba(0, 98, 255, 0.3); }
        <?php else: ?>
            .nav-item.active { background: #ffffff; color: var(--sidebar-text-active); box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        <?php endif; ?>
        
        .nav-item.active::before { content: ''; position: absolute; left: -20px; top: 20%; height: 60%; width: 4px; background: #fff; border-radius: 0 4px 4px 0; }
        .nav-footer { border-top: 1px solid rgba(0,0,0,0.05); padding-top: 20px; margin-top: auto; }

        /* --- MAIN CONTENT --- */
        .main-content { flex: 1; padding: 40px 5%; margin-left: var(--sidebar-width); width: 100%; }
        .layout.sidebar-collapsed .main-content { margin-left: var(--sidebar-collapsed-width); }
        
        .header-section { margin-bottom: 32px; }
        .header-section h1 { font-size: 2.2rem; font-weight: 800; color: var(--text-main); letter-spacing: -0.02em; }
        .header-section p { color: var(--text-muted); font-size: 1.05rem; font-weight: 500; margin-top: 4px; }
        
        /* --- HERO BANNER (IMMERSIVE & CENTERED) --- */
        .hero-banner {
            position: relative;
            background: var(--hero-bg);
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            color: white; padding: 60px 40px; border-radius: 28px; margin-bottom: 40px;
            box-shadow: var(--shadow-lg); overflow: hidden; 
            display: flex; flex-direction: column; align-items: center; text-align: center;
        }
        
        .hero-banner::before {
            content: "<?php echo ($role === 'tutor') ? '\f017' : '\f0c0'; ?>"; 
            font-family: "Font Awesome 6 Free"; font-weight: 900; position: absolute;
            font-size: 12rem; color: white; opacity: 0.05; right: -20px; bottom: -40px; transform: rotate(-15deg); pointer-events: none;
        }

        .hero-icon {
            width: 60px; height: 60px; background: rgba(255, 255, 255, 0.2); backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.4); border-radius: 18px; display: flex; align-items: center; justify-content: center;
            font-size: 1.8rem; color: #fff; margin-bottom: 20px; z-index: 1;
        }

        .hero-banner h2 { font-size: 1.8rem; font-weight: 800; margin-bottom: 12px; letter-spacing: -0.01em; position: relative; z-index: 1;}
        .hero-banner p { color: <?php echo ($role === 'tutor') ? '#e2e8f0' : '#fef3c7'; ?>; font-size: 1.05rem; font-weight: 500; max-width: 600px; margin: 0 auto; line-height: 1.6; position: relative; z-index: 1;}

        /* --- FILTERS --- */
        .filter-panel { 
            background: var(--surface); border: 1px solid var(--border); border-radius: 20px; 
            padding: 24px; display: flex; gap: 16px; align-items: center; margin-bottom: 40px; 
            box-shadow: var(--shadow-sm); flex-wrap: wrap;
        }
        .filter-panel select { 
            flex: 1; min-width: 200px; padding: 14px 16px; border: 1.5px solid var(--border); border-radius: 12px; 
            font-size: 0.9rem; font-weight: 600; color: var(--text-main); background: var(--background); 
            outline: none; transition: 0.2s; font-family: inherit;
        }
        .filter-panel select:focus { border-color: var(--primary); box-shadow: 0 0 0 4px var(--primary-light); background: #fff;}
        
        .btn-filter { 
            padding: 14px 28px; background: var(--text-main); color: white; border: none; border-radius: 12px; 
            font-weight: 700; cursor: pointer; transition: 0.2s; font-size: 0.9rem; display: flex; align-items: center; gap: 8px;
        }
        .btn-filter:hover { background: #000; transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.15);}

        .btn-reset { 
            background: var(--reset-bg); color: var(--reset-text); border: 1px solid var(--reset-border);
            text-decoration: none; padding: 14px 24px; border-radius: 12px; font-weight: 700; 
            font-size: 0.9rem; display: flex; align-items: center; gap: 8px; transition: 0.2s; 
            white-space: nowrap; height: 100%;
        }
        .btn-reset:hover { background: var(--reset-hover); transform: translateY(-2px); }

        /* --- PROFILE GRID --- */
        .profile-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 28px; }
        
        .profile-card { 
            background: var(--surface); border: 1px solid var(--border); border-radius: 24px; padding: 35px 24px 24px; 
            text-align: center; display: flex; flex-direction: column; align-items: center; transition: 0.3s; 
            position: relative; overflow: hidden; box-shadow: var(--shadow-sm);
        }
        .profile-card::before {
            content: ''; position: absolute; top: 0; left: 0; width: 100%; height: 6px; 
            background: var(--primary); opacity: 0.8; transition: 0.3s ease;
        }
        .profile-card:hover { border-color: var(--primary-light); box-shadow: var(--shadow-hover); transform: translateY(-5px); }
        .profile-card:hover::before { height: 8px; opacity: 1; }

        .avatar { 
            width: 96px; height: 96px; border-radius: 50%; object-fit: cover; 
            border: 4px solid var(--surface); box-shadow: 0 8px 20px rgba(0,0,0,0.1); 
            margin-bottom: 20px; z-index: 1;
        }
        
        .prog-tag { 
            font-size: 0.75rem; font-weight: 800; color: var(--primary-dark); background: var(--primary-light); 
            padding: 6px 14px; border-radius: 100px; text-transform: uppercase; margin-bottom: 12px; letter-spacing: 0.05em;
        }
        
        .profile-card h3 { font-size: 1.25rem; font-weight: 800; margin-bottom: 20px; color: var(--text-main); }

        .info-box { 
            width: 100%; margin-bottom: 24px; background: var(--background); border-radius: 16px; 
            padding: 16px; border: 1px dashed var(--border); 
        }
        .info-row { display: flex; justify-content: space-between; padding: 8px 0; font-size: 0.85rem; align-items: center;}
        .info-row span:first-child { color: var(--text-muted); font-weight: 700; text-transform: uppercase; font-size: 0.7rem; letter-spacing: 0.05em;}
        .info-row span:last-child { font-weight: 700; color: var(--text-main); text-align: right; }

        .form-select { 
            width: 100%; padding: 14px 16px; border: 1.5px solid var(--border); border-radius: 12px; 
            font-weight: 600; font-size: 0.9rem; margin-bottom: 12px; background: #fff; color: var(--text-main); 
            outline:none; transition: 0.2s; font-family: inherit;
        }
        .form-select:focus { border-color: var(--primary); box-shadow: 0 0 0 4px var(--primary-light); }
        
        .btn-action { 
            width: 100%; padding: 16px; background: var(--btn-bg); color: var(--btn-text); border: none; 
            border-radius: 14px; font-weight: 800; font-size: 0.95rem; cursor: pointer; transition: 0.3s; 
            display: flex; justify-content: center; align-items: center; gap: 10px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .btn-action:hover { 
            background: var(--btn-hover); transform: translateY(-2px); box-shadow: 0 8px 20px rgba(0,0,0,0.15);
            color: #fff;
        }

        /* --- TOAST ALERT --- */
        .custom-toast { position: fixed; top: 30px; right: 30px; z-index: 9999; background: var(--text-main); color: white; padding: 16px 24px; border-radius: 16px; box-shadow: var(--shadow-lg); display: flex; align-items: center; gap: 14px; font-weight: 700; transform: translateX(150%); opacity: 0; transition: all 0.5s cubic-bezier(0.4, 0, 0.2, 1); }
        .custom-toast.show { transform: translateX(0); opacity: 1; }

    </style>
</head>
<body>

<?php if ($duplicate_error || $conflict_error): ?>
<div class="custom-toast show" id="errorAlert">
    <i class="fa-solid fa-circle-exclamation" style="color: #ef4444; font-size: 1.2rem;"></i>
    <span><?php echo $conflict_error
        ? 'That time clashes with an existing session (or the end time is invalid). Pick another slot.'
        : 'You have already submitted a request for this exact time and subject!'; ?></span>
</div>
<?php endif; ?>

<div class="layout" id="layout">
    
    <aside class="sidebar" id="sidebar">
        <div class="nav-header">
            <div class="nav-brand">Tutor<span>Buddy</span></div>
            <button class="toggle-btn" onclick="toggleSidebar()"><i class="fa-solid fa-bars-staggered" id="toggleIcon"></i></button>
        </div>

        <nav class="nav-menu">
            <?php if ($role === 'tutor'): ?>
                <a href="tutor_dashboard.php" class="nav-item"><i class="fa-solid fa-house"></i> <span>Dashboard</span></a>
                <a href="tutor_guidelines.php" class="nav-item"><i class="fa-solid fa-book-open"></i> <span>Guidelines</span></a>
                <a href="tutor_availability.php" class="nav-item"><i class="fa-solid fa-clock"></i> <span>Availability</span></a>
                <a href="connect.php" class="nav-item active"><i class="fa-solid fa-users"></i> <span>Find Tutees</span></a>
                <a href="tutor_my_schedule.php" class="nav-item"><i class="fa-solid fa-calendar-alt"></i> <span>My Schedule</span></a>
                <a href="tutor_requests.php" class="nav-item"><i class="fa-solid fa-envelope"></i> <span>Requests</span></a>
                <a href="tutor_evaluation.php" class="nav-item"><i class="fa-solid fa-star"></i> <span>Evaluation</span></a>
                <a href="tutor_rewards.php" class="nav-item"><i class="fa-solid fa-award"></i> <span>Rewards</span></a>
                <a href="tutor_stats.php" class="nav-item"><i class="fa-solid fa-chart-line"></i> <span>My Stats</span></a>
            <?php else: ?>
                <a href="tutee_dashboard.php" class="nav-item"><i class="fa-solid fa-house"></i> <span>Dashboard</span></a>
                <a href="tutee_guidelines.php" class="nav-item"><i class="fa-solid fa-book-open"></i> <span>Guidelines</span></a>
                <a href="tutee_availability.php" class="nav-item"><i class="fa-solid fa-clock"></i> <span>Availability</span></a>
                <a href="connect.php" class="nav-item active"><i class="fa-solid fa-users"></i> <span>Find Tutor</span></a>
                <a href="tutee_my_schedule.php" class="nav-item"><i class="fa-solid fa-calendar-check"></i> <span>My Learning</span></a>
                <a href="tutee_requests.php" class="nav-item"><i class="fa-solid fa-envelope"></i> <span>Requests</span></a>
                <a href="tutee_evaluation.php" class="nav-item"><i class="fa-solid fa-star"></i> <span>Evaluation</span></a>
            <?php endif; ?>
        </nav>
        
        <div class="nav-footer">
            <?php if ($role === 'tutor'): ?>
                <a href="tutor_profile.php" class="nav-item"><i class="fa-solid fa-user-gear"></i> <span>Profile Settings</span></a>
                <a href="../auth/logout.php" class="nav-item" style="color: #ef4444;"><i class="fa-solid fa-door-open"></i> <span>Logout</span></a>
            <?php else: ?>
                <a href="tutee_profile.php" class="nav-item"><i class="fa-solid fa-user-circle"></i> <span>Profile Settings</span></a>
                <a href="../auth/logout.php" class="nav-item" style="color: #713f12;"><i class="fa-solid fa-door-open"></i> <span>Logout</span></a>
            <?php endif; ?>
        </div>
    </aside>

    <main class="main-content">
        
        <div class="header-section">
            <h1><?php echo ($role === 'tutor') ? "Discover Tutees" : "Find a Tutor"; ?></h1>
            <p><?php echo ($role === 'tutor') ? "Connect with students who need your academic expertise." : "Connect with peer mentors to guide your academic journey."; ?></p>
        </div>

        <section class="hero-banner">
            <div class="hero-icon">
                <i class="<?php echo ($role === 'tutor') ? 'fa-solid fa-users' : 'fa-solid fa-chalkboard-user'; ?>"></i>
            </div>
            <h2><?php echo ($role === 'tutor') ? "Find Your Next Mentee" : "Find Your Mentor"; ?></h2>
            <p><?php echo ($role === 'tutor') ? "Browse available students, view their academic needs, and arrange your upcoming mentorship sessions to help them succeed." : "Search for qualified peer mentors to guide you through your academic journey. Book a session that fits your schedule."; ?></p>
        </section>

        <section class="filter-panel">
            <form method="get" style="display:flex; width:100%; gap:15px; align-items:center; flex-wrap: wrap;">
                <select name="subject">
                    <option value="">All Subjects</option>
                    <?php foreach($subjects_list as $s): ?>
                        <option value="<?php echo htmlspecialchars($s); ?>" <?php if($filter_subject==$s) echo "selected"; ?>><?php echo htmlspecialchars($s); ?></option>
                    <?php endforeach; ?>
                </select>

                <select name="week_start">
                    <?php foreach($weeks as $w): 
                          $selected = ($currentWeekStart==$w) ? "selected" : "";
                    ?>
                        <option value="<?php echo $w; ?>" <?php echo $selected; ?>>Week of <?php echo date('M d, Y', strtotime($w)); ?></option>
                    <?php endforeach; ?>
                </select>
                
                <button class="btn-filter"><i class="fa-solid fa-filter"></i> Apply Filters</button>
                
                <?php if ($filter_subject !== "" || $currentWeekStart !== $defaultWeekStart): ?>
                    <a href="connect.php" class="btn-reset" title="Clear Filters"><i class="fa-solid fa-rotate-right"></i> Reset</a>
                <?php endif; ?>

            </form>
        </section>

        <section class="profile-grid">
            <?php if (empty($profiles)): ?>
                <div style="grid-column: 1 / -1; text-align: center; padding: 80px 20px; background:var(--surface); border-radius:24px; border:1px solid var(--border); color: var(--text-muted); box-shadow: var(--shadow-sm);">
                    <i class="fa-solid fa-user-slash" style="font-size: 3.5rem; margin-bottom: 20px; opacity: 0.2; color: var(--primary);"></i>
                    <h3 style="color:var(--text-main); margin-bottom:8px; font-size: 1.5rem; font-weight: 800;">No Results Found</h3>
                    <p style="font-size: 1.05rem;">No approved <?php echo ($role === 'tutor') ? "Tutees" : "Tutors"; ?> match your current filters.</p>
                </div>
            <?php endif; ?>

            <?php foreach($profiles as $p): ?>
                <div class="profile-card">
                    <img src="<?php echo !empty($p['profile_image']) ? "../uploads/profile/".$p['profile_image'] : "../assets/default_profile.png"; ?>" class="avatar">
                    <span class="prog-tag"><?php echo htmlspecialchars($p['program']); ?></span>
                    <h3><?php echo htmlspecialchars($p['full_name']); ?></h3>
                    
                    <div class="info-box">
                        <div class="info-row"><span>Subject(s)</span> <span><?php echo htmlspecialchars($p['subjects']); ?></span></div>
                        <?php if ($role === 'tutor'): ?>
                            <div class="info-row"><span>Pre-Grade</span> <span style="color:#059669; background:#d1fae5; padding:4px 10px; border-radius:8px; font-size: 0.8rem;"><?php echo htmlspecialchars($p['results']); ?></span></div>
                        <?php else: ?>
                            <div class="info-row"><span>Tutor Grade</span> <span style="color:#059669; background:#d1fae5; padding:4px 10px; border-radius:8px; font-size: 0.8rem;"><?php echo htmlspecialchars($p['results']); ?></span></div>
                        <?php endif; ?>
                        <div class="info-row"><span>Lecturer</span> <span><?php echo htmlspecialchars($p['lecturer']); ?></span></div>
                    </div>

                    <div style="width:100%; margin-top: auto;">
                        <form method="post">
                            <input type="hidden" name="<?php echo ($role==='tutee')?'tutor_id':'tutee_id'; ?>" value="<?php echo (int)$p['user_id']; ?>">
                            
                            <?php 
                                $user_subjects = array_filter(array_map('trim', explode(',', $p['subjects']))); 
                                if (count($user_subjects) > 1): 
                            ?>
                                <select name="subject" class="form-select" required>
                                    <option value="">-- Select Subject --</option>
                                    <?php foreach($user_subjects as $sub): ?>
                                        <option value="<?php echo htmlspecialchars($sub); ?>"><?php echo htmlspecialchars($sub); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php else: ?>
                                <input type="hidden" name="subject" value="<?php echo htmlspecialchars($p['subjects']); ?>">
                            <?php endif; ?>
                            
                            <input type="hidden" name="date" id="date_<?php echo $p['user_id']; ?>">
                            <input type="hidden" name="start" id="start_<?php echo $p['user_id']; ?>">
                            <input type="hidden" name="end" id="end_<?php echo $p['user_id']; ?>">

                            <select class="form-select" required onchange="splitTime(this, <?php echo $p['user_id']; ?>)">
                                <option value="">-- Select Available Time Slot --</option>
                                <?php
                                $day_order = array('Monday','Tuesday','Wednesday','Thursday','Friday');
                                foreach ($day_order as $day) {
                                    if (!isset($p['availability'][$day])) continue;
                                    foreach ($p['availability'][$day] as $date => $hourSlots) {
                                        // Slots are already 1-hour overlaps from booking helpers
                                        $hourSlots = array_values(array_unique($hourSlots));
                                        if (empty($hourSlots)) continue;
                                        echo '<optgroup label="'.date('D, M d', strtotime($date)).'">';
                                        foreach ($hourSlots as $slot) {
                                            echo '<option value="'.htmlspecialchars($date.'|'.$slot).'">'.$slot.'</option>';
                                        }
                                        echo '</optgroup>';
                                    }
                                }
                                ?>
                            </select>

                            <button type="submit" name="<?php echo ($role==='tutor')?'schedule_session':'request_session'; ?>" class="btn-action">
                                <i class="fa-solid fa-calendar-plus"></i> <?php echo ($role==='tutor')?'Arrange Session':'Book Session'; ?>
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </section>
    </main>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => { 
    if (document.getElementById('errorAlert')) {
        setTimeout(() => document.getElementById('errorAlert').classList.remove('show'), 5000); 
    }
});

function splitTime(select, uid) {
    var val = select.value;
    if (!val) return;
    var parts = val.split('|');
    document.getElementById('date_' + uid).value = parts[0];
    var time = parts[1].split('-');
    document.getElementById('start_' + uid).value = time[0];
    document.getElementById('end_' + uid).value = time[1];
}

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