<?php
session_start();
include("../config/db.php");

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'tutee') {
    header("Location: ../auth/login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];

/* =========================
   UPDATE PROFILE IMAGE
========================= */
$uploadDir = "../uploads/profile/";
$photo_error = '';

if (isset($_POST['upload_photo']) && isset($_FILES['profile_image'])) {
    list($okUp, $upResult) = tb_save_profile_upload($_FILES['profile_image'], 'tutee', $user_id, $uploadDir);
    if ($okUp) {
        $stmt = $conn->prepare("UPDATE users SET profile_image=? WHERE user_id=?");
        $stmt->bind_param("si", $upResult, $user_id);
        $stmt->execute();
        $stmt->close();
        header("Location: tutee_profile.php?success=photo");
        exit();
    }
    $photo_error = $upResult;
}

/* =========================
   UPDATE PROFILE DETAILS
========================= */
if (isset($_POST['save_profile'])) {
    require_once __DIR__ . '/../includes/sheets_sync.php';
    $full_name = trim($_POST['full_name']);
    $phone     = trim($_POST['phone']);
    $program   = trim($_POST['program']);
    $semester  = trim($_POST['semester']);
    $gender    = trim($_POST['gender']);
    $teacher   = trim($_POST['subject_teacher']);
    $results   = trim($_POST['results']);
    $subjects  = trim($_POST['subjects']);

    $upd = $conn->prepare("UPDATE users SET full_name=?, phone=?, program=?, semester=?, gender=? WHERE user_id=?");
    $upd->bind_param("sssssi", $full_name, $phone, $program, $semester, $gender, $user_id);
    $upd->execute();
    $upd->close();

    $chk = $conn->prepare("SELECT COUNT(*) FROM tutee_details WHERE user_id=?");
    $chk->bind_param("i", $user_id);
    $chk->execute();
    $chk->bind_result($tdCount);
    $chk->fetch();
    $chk->close();
    if ((int)$tdCount > 0) {
        $td = $conn->prepare("UPDATE tutee_details SET subject_teacher=?, results=?, subjects=? WHERE user_id=?");
        $td->bind_param("sssi", $teacher, $results, $subjects, $user_id);
        $td->execute();
        $td->close();
    } else {
        $td = $conn->prepare("INSERT INTO tutee_details (user_id, subjects, results, subject_teacher, preferred_tutor) VALUES (?, ?, ?, ?, '')");
        $td->bind_param("isss", $user_id, $subjects, $results, $teacher);
        $td->execute();
        $td->close();
    }

    tb_sheets_log_user('profile_updated', array(
        'user_id' => $user_id, 'full_name' => $full_name, 'email' => '', 'role' => 'tutee',
        'program' => $program, 'semester' => $semester, 'is_approved' => 1
    ));
    $_SESSION['full_name'] = $full_name;
    header("Location: tutee_profile.php?success=profile");
    exit();
}

/* =========================
   SUBMIT EXAM RESULT
========================= */
if (isset($_POST['submit_exam_result'])) {
    require_once __DIR__ . '/../includes/sheets_sync.php';

    $tutee_id   = $user_id;
    $subject    = trim($_POST['subject']);
    $tutor_id   = (int)$_POST['tutor_id'];
    $exam_name  = trim($_POST['exam_name']);
    $exam_date  = $_POST['exam_date'];
    $pre_grade  = trim($_POST['pre_grade']);
    $post_grade = trim($_POST['post_grade']);

    $progStmt = $conn->prepare("SELECT program FROM users WHERE user_id=?");
    $progStmt->bind_param("i", $user_id);
    $progStmt->execute();
    $progStmt->bind_result($program_val);
    $progStmt->fetch();
    $progStmt->close();

    $total_hours = 0.0;
    $sessionsStmt = $conn->prepare("SELECT start_time, end_time FROM tutor_sessions WHERE tutee_id = ? AND subject = ? AND status = 'completed' AND session_date <= ?");
    $sessionsStmt->bind_param("iss", $tutee_id, $subject, $exam_date);
    $sessionsStmt->execute();
    $sessionsStmt->bind_result($st, $et);
    while ($sessionsStmt->fetch()) {
        if ($st && $et) {
            $total_hours += (strtotime($et) - strtotime($st)) / 3600;
        }
    }
    $sessionsStmt->close();

    $insertStmt = $conn->prepare("INSERT INTO tutee_exam_results (tutee_id, tutor_id, subject, program, exam_name, pre_grade, post_grade, total_hours_upto_exam, exam_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $insertStmt->bind_param("iisssssds", $tutee_id, $tutor_id, $subject, $program_val, $exam_name, $pre_grade, $post_grade, $total_hours, $exam_date);
    $insertStmt->execute();
    $insertStmt->close();

    if (function_exists('tb_sheets_log_exam')) {
        tb_sheets_log_exam('tutee_result', array(
            'role' => 'tutee', 'user_id' => $tutee_id, 'peer_id' => $tutor_id, 'subject' => $subject,
            'program' => $program_val, 'exam_name' => $exam_name, 'pre_grade' => $pre_grade,
            'post_grade' => $post_grade, 'hours' => $total_hours, 'exam_date' => $exam_date
        ));
    }

    header("Location: tutee_profile.php?success=result");
    exit();
}

/* =========================
   FETCH DATA
========================= */
// Fetch Main User Data
$stmt = $conn->prepare("SELECT full_name, gender, email, phone, program, semester, profile_image FROM users WHERE user_id=?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stmt->bind_result($full_name, $gender, $email, $phone, $program, $semester, $profile_image);
$stmt->fetch();
$stmt->close();

// Fetch Tutee Details (Pre-grade and Lecturer/Teacher)
$details = $conn->prepare("SELECT results, subject_teacher, subjects FROM tutee_details WHERE user_id=?");
$details->bind_param("i", $user_id);
$details->execute();
$details->bind_result($result_pre, $lecturer_name, $subjects_csv);
$details->fetch();
$details->close();

$result_pre = $result_pre ?: '';
$subjects_csv = $subjects_csv ?: '';
$lecturer_name = !empty($lecturer_name) ? $lecturer_name : '';

$exam_history = array();
$eh = $conn->prepare("SELECT ter.subject, ter.exam_name, ter.exam_date, ter.pre_grade, ter.post_grade, ter.total_hours_upto_exam, u.full_name FROM tutee_exam_results ter LEFT JOIN users u ON u.user_id=ter.tutor_id WHERE ter.tutee_id=? ORDER BY ter.exam_date DESC, ter.exam_result_id DESC LIMIT 8");
if ($eh) {
    $eh->bind_param("i", $user_id);
    $eh->execute();
    $eh->bind_result($eh_sub, $eh_name, $eh_date, $eh_pre, $eh_post, $eh_hrs, $eh_tutor);
    while ($eh->fetch()) {
        $exam_history[] = array($eh_sub, $eh_name, $eh_date, $eh_pre, $eh_post, $eh_hrs, $eh_tutor);
    }
    $eh->close();
}

/* =========================
   AVAILABILITY & DATES LOGIC
========================= */
/* Live from DB — same source as Availability page */
$weekMon = new DateTime('monday this week');
$current_week_start = $weekMon->format('Y-m-d');
$nextWeekMon = clone $weekMon;
$nextWeekMon->modify('+7 days');
$next_week_start = $nextWeekMon->format('Y-m-d');

$day_dates = array();
$clone_date = clone $weekMon;
$days = array('Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday');
foreach ($days as $day) {
    $day_dates[$day] = $clone_date->format('d M');
    $clone_date->modify('+1 day');
}

$availability = tb_fetch_availability_map($conn, $user_id, $current_week_start);
$availability_next = tb_fetch_availability_map($conn, $user_id, $next_week_start);
foreach (array_keys($availability) as $d) {
    if (!in_array($d, $days, true)) unset($availability[$d]);
}
foreach (array_keys($availability_next) as $d) {
    if (!in_array($d, $days, true)) unset($availability_next[$d]);
}

$profileImg = $profile_image ? "../uploads/profile/".$profile_image : "../assets/default_profile.png";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile Settings | TutorBuddy</title>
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
            
            --success: #10b981; --warning: #f59e0b;
            --shadow-sm: 0 4px 6px -1px rgba(0,0,0,0.05);
            --shadow-md: 0 10px 15px -3px rgba(0,0,0,0.05);
            --shadow-lg: 0 20px 25px -5px rgba(0,0,0,0.1);
        }

        * { box-sizing: border-box; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); margin: 0; padding: 0; }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--background); color: var(--text-main); -webkit-font-smoothing: antialiased; overflow-x: hidden; }
        .layout { display: flex; min-height: 100vh; }

        /* --- SIDEBAR --- */
        .sidebar { width: var(--sidebar-width); background: var(--sidebar-bg); color: var(--sidebar-text); display: flex; flex-direction: column; padding: 32px 20px; position: fixed; height: 100vh; z-index: 1000; box-shadow: 4px 0 20px rgba(245, 158, 11, 0.15); }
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
        .main-content { flex: 1; padding: 40px 5%; margin-left: var(--sidebar-width); width: 100%; position: relative;}
        .layout.sidebar-collapsed .main-content { margin-left: var(--sidebar-collapsed-width); }

        .header-section { margin-bottom: 32px; }
        .header-section h1 { font-size: 2.2rem; font-weight: 800; color: var(--text-main); letter-spacing: -0.02em; }
        .header-section p { color: var(--text-muted); font-size: 1.05rem; font-weight: 500; margin-top: 4px; }

        /* --- HERO BANNER --- */
        .hero-banner {
            position: relative; 
            background: linear-gradient(135deg, rgba(66, 32, 6, 0.85) 0%, rgba(245, 158, 11, 0.8) 100%), 
                        url('https://images.unsplash.com/photo-1522202176988-66273c2fd55f?auto=format&fit=crop&w=2000&q=80') center/cover no-repeat;
            color: white; padding: 60px 40px; border-radius: 28px; margin-bottom: 40px; box-shadow: var(--shadow-lg); overflow: hidden; 
            display: flex; flex-direction: column; align-items: center; text-align: center;
        }
        .hero-banner::before {
            content: "\f2c2"; /* FontAwesome ID Card */
            font-family: "Font Awesome 6 Free"; font-weight: 900; position: absolute;
            font-size: 14rem; color: white; opacity: 0.08; right: -20px; bottom: -40px; transform: rotate(-15deg); pointer-events: none;
        }
        
        .hero-icon { width: 60px; height: 60px; background: rgba(255, 255, 255, 0.2); backdrop-filter: blur(10px); border: 1px solid rgba(255,255,255,0.4); border-radius: 18px; display: flex; align-items: center; justify-content: center; font-size: 1.8rem; color: #fff; margin-bottom: 20px; z-index: 1; }
        .hero-banner h2 { font-size: 1.8rem; font-weight: 800; margin-bottom: 12px; letter-spacing: -0.01em; position: relative; z-index: 1;}
        .hero-banner p { color: #fef3c7; font-size: 1.05rem; font-weight: 500; max-width: 600px; margin: 0 auto; line-height: 1.6; position: relative; z-index: 1;}

        /* TOAST ALERT */
        .alert-toast { position: fixed; top: 30px; right: 30px; z-index: 9999; background: var(--success); color: white; padding: 16px 24px; border-radius: 16px; box-shadow: 0 10px 25px rgba(16, 185, 129, 0.3); display: flex; align-items: center; gap: 14px; font-weight: 700; animation: slideInRight 0.5s forwards, fadeOut 0.5s ease-in 4.5s forwards; }
        @keyframes slideInRight { from { transform: translateX(120%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        @keyframes fadeOut { from { opacity: 1; transform: translateY(0); } to { opacity: 0; transform: translateY(-20px); visibility: hidden; } }

        /* --- PROFILE GRID --- */
        .profile-container { display: grid; grid-template-columns: 340px 1fr; gap: 30px; align-items: stretch; }

        /* IDENTITY CARD */
        .card-identity { background: var(--surface); height: 100%; display: flex; flex-direction: column; border-radius: 28px; padding: 40px 24px; text-align: center; border: 1px solid var(--border); box-shadow: var(--shadow-md); position: relative; overflow: hidden; }
        .card-identity::before { content: ''; position: absolute; top: 0; left: 0; width: 100%; height: 120px; background: linear-gradient(135deg, var(--primary-light), #fff); z-index: 0; border-bottom: 1px dashed var(--border);}
        
        .avatar-container { position: relative; width: 160px; height: 160px; margin: 0 auto 20px; z-index: 1; }
        .avatar-img { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; border: 6px solid var(--surface); box-shadow: 0 10px 20px rgba(245, 158, 11, 0.15); }
        .cam-btn { position: absolute; bottom: 5px; right: 5px; background: var(--primary); color: white; width: 42px; height: 42px; border-radius: 50%; border: 3px solid var(--surface); display: flex; align-items: center; justify-content: center; cursor: pointer; box-shadow: 0 4px 10px rgba(245, 158, 11, 0.3); transition: 0.3s; }
        .cam-btn:hover { background: #000; transform: scale(1.1); }

        .card-identity h2 { position: relative; z-index: 1; margin:0; font-size:1.5rem; font-weight: 800; color:var(--text-main); letter-spacing: -0.02em; }
        .card-identity p { position: relative; z-index: 1; color:var(--primary-dark); font-size:0.85rem; font-weight:700; margin-top:5px; text-transform: uppercase; letter-spacing: 1px;}
        
        .stat-bento { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-top: auto; padding-top: 30px; position: relative; z-index: 1;}
        .stat-box { background: var(--background); padding: 15px; border-radius: 20px; border: 1px dashed #cbd5e1; }
        .stat-box small { display: block; font-size: 0.65rem; font-weight: 800; color: var(--text-muted); text-transform: uppercase; margin-bottom: 5px; }
        .stat-box b { font-size: 1.2rem; color: var(--text-main); font-weight: 900;}

        /* INFO CARD (BENTO) */
        .card-info { background: var(--surface); height: 100%; display: flex; flex-direction: column; border-radius: 28px; padding: 40px; border: 1px solid var(--border); box-shadow: var(--shadow-md); }
        .card-title { font-size: 1.4rem; font-weight: 800; color: var(--text-main); margin-bottom: 25px; display: flex; align-items: center; gap: 12px; }
        .card-title i { background: var(--primary-light); color: var(--primary-dark); padding: 10px; border-radius: 12px; font-size: 1.1rem; }

        .grid-info { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; flex: 1;}
        .info-group { display: flex; align-items: center; gap: 15px; padding: 20px; background: var(--background); border-radius: 20px; border: 1px solid var(--border); transition: 0.3s; }
        .info-group:hover { transform: translateY(-3px); box-shadow: var(--shadow-sm); border-color: var(--primary-light); background: #fff;}
        
        .info-icon { width: 45px; height: 45px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; flex-shrink: 0; }
        .icon-name { background: #e0e7ff; color: #059669; }
        .icon-email { background: #e0f2fe; color: #0284c7; }
        .icon-prog { background: #fae8ff; color: #7e22ce; }
        .icon-phone { background: #ffedd5; color: #ea580c; }
        .icon-ref { background: #fef3c7; color: #d97706; }
        .icon-gender { background: #fce7f3; color: #c026d3; }

        .info-text label { display: block; font-size: 0.7rem; font-weight: 800; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px; }
        .info-text p { margin: 0; font-weight: 700; color: var(--text-main); font-size: 0.95rem; word-break: break-word;}

        /* --- PERFORMANCE & AVAILABILITY --- */
        .performance-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 30px; margin-top: 30px; align-items: stretch;}
        
        /* EXAM FORM (DARK UI) */
        .card-action { background: #0f172a; height: 100%; display: flex; flex-direction: column; border-radius: 28px; padding: 40px; color: #fff; box-shadow: var(--shadow-lg); position: relative; overflow: hidden;}
        .card-action::before { content: ''; position: absolute; top: -50px; right: -50px; width: 150px; height: 150px; background: var(--primary); border-radius: 50%; filter: blur(50px); opacity: 0.4; pointer-events: none;}
        .card-action h3 { margin: 0 0 25px; font-weight: 800; font-size: 1.4rem; display: flex; align-items: center; gap: 12px; position: relative; z-index: 1;}
        .card-action h3 i { color: var(--primary); background: rgba(245, 158, 11, 0.15); padding: 10px; border-radius: 12px; font-size: 1.1rem; }

        .card-action form { display: flex; flex-direction: column; flex: 1; position: relative; z-index: 1; }
        .exam-form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 35px; }
        .exam-form-grid label { font-size: 0.75rem; font-weight: 800; color: #94a3b8; display: block; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.5px;}
        
        .exam-form-grid select, .exam-form-grid input { 
            width: 100%; padding: 14px 16px; border-radius: 14px; 
            border: 1px solid rgba(255,255,255,0.1); 
            background: rgba(255,255,255,0.05); 
            color: #ffffff; font-family: inherit; font-size: 0.9rem; font-weight: 600; outline: none; transition: 0.3s;
        }
        .exam-form-grid select:focus, .exam-form-grid input:focus { border-color: var(--primary); background: rgba(255,255,255,0.1); box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.2); }
        .exam-form-grid select option { background-color: #1e293b; color: #ffffff; }
        .exam-form-grid input::-webkit-calendar-picker-indicator { filter: invert(1); cursor: pointer; }

        .full-row { grid-column: span 2; }
        .btn-save-result { 
            width: 100%; padding: 16px; border-radius: 14px; border: none; 
            background: var(--primary); color: #fff; font-weight: 800; font-size: 0.95rem; margin-top: auto; 
            cursor: pointer; transition: 0.3s; box-shadow: 0 8px 20px rgba(245, 158, 11, 0.3); text-shadow: 0 1px 2px rgba(0,0,0,0.1);
        }
        .btn-save-result:hover { background: var(--primary-dark); transform: translateY(-2px); }

        /* AVAILABILITY CARD */
        .card-availability { background: #fff; height: 100%; display: flex; flex-direction: column; border-radius: 28px; padding: 40px; border: 1px solid var(--border); box-shadow: var(--shadow-md); }
        .av-row { display: flex; align-items: center; justify-content: space-between; padding: 16px 0; border-bottom: 1px dashed var(--border); }
        .av-row:last-child { border-bottom: none; }
        
        .day-label-group { display: flex; flex-direction: column; min-width: 90px; }
        .day-label { font-weight: 800; color: var(--text-main); font-size: 0.95rem; }
        .date-label { font-size: 0.7rem; color: var(--text-muted); font-weight: 700; text-transform: uppercase; margin-top: 2px;}
        
        .slots-container { display: flex; flex-wrap: wrap; gap: 8px; justify-content: flex-end; flex: 1;}
        .slot-pill { background: var(--primary-light); color: var(--primary-dark); padding: 6px 14px; border-radius: 10px; font-size: 0.8rem; font-weight: 800; border: 1px solid rgba(245, 158, 11, 0.2); }

        @media (max-width: 1100px) {
            .profile-container, .performance-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

<?php if (!empty($photo_error)): ?>
    <div class="alert-toast" id="autoAlert" style="background:#b91c1c;">
        <i class="fa-solid fa-circle-exclamation"></i>
        <span><?php echo htmlspecialchars($photo_error); ?></span>
    </div>
<?php elseif(isset($_GET['success'])): ?>
    <div class="alert-toast" id="autoAlert">
        <i class="fa-solid fa-circle-check"></i>
        <span><?php
            if ($_GET['success'] === 'photo') echo 'Profile photo updated successfully!';
            elseif ($_GET['success'] === 'profile') echo 'Profile saved to the database!';
            else echo 'Exam milestone successfully recorded!';
        ?></span>
    </div>
<?php endif; ?>

<div class="layout" id="layout">
    <aside class="sidebar" id="sidebar">
        <div class="nav-header">
            <div class="nav-brand">Tutor<span>Buddy</span></div>
            <button class="toggle-btn" onclick="toggleSidebar()"><i class="fa-solid fa-bars-staggered" id="toggleIcon"></i></button>
        </div>
        <nav class="nav-menu">
            <a href="tutee_dashboard.php" class="nav-item"><i class="fa-solid fa-house"></i> <span>Dashboard</span></a>
            <a href="tutee_guidelines.php" class="nav-item"><i class="fa-solid fa-book-open"></i> <span>Guidelines</span></a>
            <a href="tutee_availability.php" class="nav-item"><i class="fa-solid fa-clock"></i> <span>Availability</span></a>
            <a href="connect.php" class="nav-item"><i class="fa-solid fa-users"></i> <span>Find Tutor</span></a>
            <a href="tutee_requests.php" class="nav-item"><i class="fa-solid fa-envelope"></i> <span>Requests</span></a>
            <a href="tutee_my_schedule.php" class="nav-item"><i class="fa-solid fa-calendar-check"></i> <span>My Learning</span></a>
            <a href="tutee_evaluation.php" class="nav-item"><i class="fa-solid fa-star"></i> <span>Evaluation</span></a>
        </nav>
        <div class="nav-footer">
            <a href="tutee_profile.php" class="nav-item active"><i class="fa-solid fa-user-circle"></i> <span>Profile Settings</span></a>
            <a href="../auth/logout.php" class="nav-item" style="color:#713f12;"><i class="fa-solid fa-door-open"></i> <span>Logout</span></a>
        </div>
    </aside>

    <main class="main-content">
        
        <div class="header-section">
            <h1>Profile & Settings</h1>
            <p>Manage your academic records, personal information, and learning availability.</p>
        </div>

        <section class="hero-banner">
            <div class="hero-icon"><i class="fa-solid fa-id-card"></i></div>
            <h2>Your Learner Profile</h2>
            <p>Keep your academic information up to date so your assigned tutors understand your exact qualifications and needs.</p>
        </section>

        <div class="profile-container">
            <div class="card-identity">
                <form method="post" enctype="multipart/form-data" id="photoForm">
                    <div class="avatar-container">
                        <img src="<?php echo $profileImg; ?>" class="avatar-img">
                        <label class="cam-btn" title="Update Profile Picture">
                            <i class="fa-solid fa-camera"></i>
                            <input type="file" name="profile_image" style="display:none" accept="image/*" onchange="document.getElementById('photoForm').submit();">
                            <input type="hidden" name="upload_photo" value="1">
                        </label>
                    </div>
                </form>
                <h2><?php echo htmlspecialchars($full_name); ?></h2>
                <p><i class="fa-solid fa-graduation-cap" style="margin-right:4px;"></i> Registered Tutee</p>
                
                <div class="stat-bento">
                    <div class="stat-box">
                        <small>Current Semester</small>
                        <b><?php echo htmlspecialchars($semester); ?></b>
                    </div>
                    <div class="stat-box">
                        <small>Academic Standing</small>
                        <b><?php echo htmlspecialchars($result_pre); ?></b>
                    </div>
                </div>
            </div>

            <div class="card-info">
                <h3 class="card-title"><i class="fa-solid fa-address-card"></i> Edit profile</h3>
                <form method="post" class="tb-form-grid" style="margin-top:0.5rem;">
                    <div class="tb-field">
                        <label for="full_name">Full name</label>
                        <input id="full_name" type="text" name="full_name" value="<?php echo htmlspecialchars($full_name); ?>" placeholder="e.g. Alex Tan Wei Ming" required>
                    </div>
                    <div class="tb-field">
                        <label for="phone">Phone</label>
                        <input id="phone" type="text" name="phone" value="<?php echo htmlspecialchars($phone); ?>" placeholder="e.g. 012-3456789" required>
                    </div>
                    <div class="tb-field tb-span-2">
                        <label>Email (read-only)</label>
                        <input type="text" value="<?php echo htmlspecialchars($email); ?>" disabled>
                        <span class="tb-hint">Contact admin if you need to change email.</span>
                    </div>
                    <div class="tb-field">
                        <label for="program">Program</label>
                        <input id="program" type="text" name="program" value="<?php echo htmlspecialchars($program); ?>" placeholder="e.g. BSc Computer Science" required>
                    </div>
                    <div class="tb-field">
                        <label for="semester">Semester</label>
                        <select id="semester" name="semester" required>
                            <?php for ($i=1;$i<=8;$i++): ?>
                            <option value="<?php echo $i; ?>" <?php echo ((string)$semester===(string)$i)?'selected':''; ?>><?php echo $i; ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="tb-field">
                        <label for="gender">Gender</label>
                        <select id="gender" name="gender" required>
                            <option value="Male" <?php echo $gender==='Male'?'selected':''; ?>>Male</option>
                            <option value="Female" <?php echo $gender==='Female'?'selected':''; ?>>Female</option>
                        </select>
                    </div>
                    <div class="tb-field">
                        <label for="subject_teacher">Subject teacher</label>
                        <input id="subject_teacher" type="text" name="subject_teacher" value="<?php echo htmlspecialchars($lecturer_name); ?>" placeholder="e.g. Ms. Priya Nair">
                    </div>
                    <div class="tb-field tb-span-2">
                        <label for="subjects">Subjects needing help</label>
                        <input id="subjects" type="text" name="subjects" value="<?php echo htmlspecialchars($subjects_csv); ?>" placeholder="e.g. Data Structures, Statistics">
                    </div>
                    <div class="tb-field tb-span-2">
                        <label for="results">Current standing</label>
                        <textarea id="results" name="results" rows="2" placeholder="e.g. Currently struggling with linked lists"><?php echo htmlspecialchars($result_pre); ?></textarea>
                    </div>
                    <div class="tb-span-2">
                        <button type="submit" name="save_profile" class="tb-btn tb-btn-primary" value="1"><i class="fa-solid fa-floppy-disk"></i> Save profile</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="performance-grid">
            <div class="card-action">
                <h3><i class="fa-solid fa-file-contract"></i> Record Latest Exam Result</h3>
                <form method="post">
                    <div class="exam-form-grid">
                        <div class="full-row">
                            <label>Mentorship Subject</label>
                            <select name="subject" required>
                                <option value="" disabled selected>Select Subject...</option>
                                <?php
                                $subRes = $conn->prepare("SELECT DISTINCT subject FROM tutor_sessions WHERE tutee_id=?");
                                $subRes->bind_param("i", $user_id); 
                                $subRes->execute(); 
                                $subRes->bind_result($sb);
                                while($subRes->fetch()) echo "<option value='".htmlspecialchars($sb)."'>".htmlspecialchars($sb)."</option>";
                                $subRes->close();
                                ?>
                            </select>
                        </div>
                        <div class="full-row">
                            <label>Mentored By (Select Tutor)</label>
                            <select name="tutor_id" required>
                                <option value="" disabled selected>Select Tutor...</option>
                                <?php
                                $tutRes = $conn->prepare("SELECT DISTINCT u.user_id, u.full_name FROM tutor_sessions ts JOIN users u ON ts.tutor_id=u.user_id WHERE ts.tutee_id=?");
                                $tutRes->bind_param("i", $user_id); 
                                $tutRes->execute(); 
                                $tutRes->bind_result($tid, $tn);
                                while($tutRes->fetch()) echo "<option value='$tid'>$tn</option>";
                                $tutRes->close();
                                ?>
                            </select>
                        </div>
                        <div>
                            <label>Assessment Title</label>
                            <input type="text" name="exam_name" placeholder="e.g. Midterm 1" required>
                        </div>
                        <div>
                            <label>Date of Assessment</label>
                            <input type="date" name="exam_date" required>
                        </div>
                        <div>
                            <label>Initial Grade (Before)</label>
                            <select name="pre_grade" required>
                                <option value="" disabled selected>Select Grade...</option>
                                <?php $gs = array('A+','A','B+','B','C+','C','D+','D','F'); foreach($gs as $g) echo "<option value='$g'>$g</option>"; ?>
                            </select>
                        </div>
                        <div>
                            <label>Final Grade (After)</label>
                            <select name="post_grade" required>
                                <option value="" disabled selected>Select Grade...</option>
                                <?php foreach($gs as $g) echo "<option value='$g'>$g</option>"; ?>
                            </select>
                        </div>
                    </div>
                    <button type="submit" name="submit_exam_result" class="btn-save-result"><i class="fa-solid fa-upload" style="margin-right:8px;"></i> Submit official result</button>
                </form>
                <?php if (!empty($exam_history)): ?>
                <div style="margin-top:1.25rem; position:relative; z-index:1;">
                    <h4 style="margin:0 0 0.6rem; font-size:0.95rem; color:#0f172a;">Your recent results</h4>
                    <div style="display:grid; gap:0.5rem;">
                        <?php foreach ($exam_history as $row): ?>
                        <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:0.7rem 0.85rem;font-size:0.86rem;color:#0f172a;">
                            <strong><?php echo htmlspecialchars($row[0]); ?></strong> · <?php echo htmlspecialchars($row[1]); ?>
                            <span style="color:#64748b;"> · <?php echo htmlspecialchars($row[2]); ?></span><br>
                            <?php echo htmlspecialchars($row[3]); ?> → <strong><?php echo htmlspecialchars($row[4]); ?></strong>
                            <span style="color:#64748b;"> · with <?php echo htmlspecialchars($row[6] ?: 'tutor'); ?> · <?php echo number_format((float)$row[5],1); ?>h</span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <div class="card-availability">
                <div class="card-title" style="margin-bottom: 5px;"><i class="fa-solid fa-calendar-week"></i> Weekly Roster</div>
                <p style="font-size: 0.85rem; color: var(--text-muted); font-weight: 600; margin-bottom: 18px; border-bottom: 2px dashed var(--border); padding-bottom: 15px;">
                    Live from your Availability page · This week <?php echo htmlspecialchars(tb_format_week_label($current_week_start)); ?>
                    <a href="tutee_availability.php" style="margin-left:8px;color:var(--primary);font-weight:800;text-decoration:none;">Edit</a>
                </p>
                
                <div style="flex:1;">
                    <?php
                    $dayOrder = array('Monday','Tuesday','Wednesday','Thursday','Friday');
                    $hasAny = false;
                    foreach ($dayOrder as $day_name) {
                        $raw = isset($availability[$day_name]) ? $availability[$day_name] : array();
                        $ranges = tb_merge_slot_ranges($raw);
                        if (!$ranges) continue;
                        $hasAny = true;
                    ?>
                            <div class="av-row">
                                <div class="day-label-group">
                                    <span class="day-label"><?php echo $day_name; ?></span>
                                    <span class="date-label"><?php echo isset($day_dates[$day_name]) ? $day_dates[$day_name] : ''; ?></span>
                                </div>
                                <div class="slots-container">
                                    <?php foreach ($ranges as $slot) echo "<span class='slot-pill'><i class='fa-regular fa-clock' style='margin-right:4px; opacity:0.7;'></i>".htmlspecialchars($slot)."</span>"; ?>
                                </div>
                            </div>
                    <?php } ?>
                    <?php if (!$hasAny): ?>
                        <div style="text-align:center; padding: 40px 20px;">
                            <i class="fa-solid fa-calendar-xmark" style="font-size: 3rem; color: var(--primary); opacity: 0.2; margin-bottom: 15px;"></i>
                            <h4 style="font-weight: 800; color: var(--text-main); margin-bottom: 5px;">No Slots Configured</h4>
                            <p style="color: var(--text-muted); font-size: 0.9rem;">Set your free time in the Availability tab.</p>
                        </div>
                    <?php else: ?>
                        <?php
                        $nextHas = false;
                        foreach ($dayOrder as $d) {
                            if (!empty($availability_next[$d])) { $nextHas = true; break; }
                        }
                        if ($nextHas):
                        ?>
                        <div style="margin-top:18px;padding-top:14px;border-top:1px dashed var(--border);">
                            <p style="font-size:0.8rem;font-weight:800;color:var(--text-muted);margin-bottom:10px;">Next week also planned</p>
                            <?php foreach ($dayOrder as $day_name):
                                $ranges = tb_merge_slot_ranges(isset($availability_next[$day_name]) ? $availability_next[$day_name] : array());
                                if (!$ranges) continue;
                            ?>
                            <div class="av-row">
                                <div class="day-label-group">
                                    <span class="day-label"><?php echo $day_name; ?></span>
                                </div>
                                <div class="slots-container">
                                    <?php foreach ($ranges as $slot) echo "<span class='slot-pill'><i class='fa-regular fa-clock' style='margin-right:4px; opacity:0.7;'></i>".htmlspecialchars($slot)."</span>"; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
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