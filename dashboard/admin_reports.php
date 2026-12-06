<?php
session_start();
include("../config/db.php");

/* =========================
   ADMIN SECURITY CHECK
========================= */
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

$message = "";

/* =========================
   AUTO-CREATE REMARK COLUMN IF MISSING
========================= */
$colCheck = $conn->query("SHOW COLUMNS FROM tutor_sessions LIKE 'admin_remark'");
if ($colCheck->num_rows == 0) {
    $conn->query("ALTER TABLE tutor_sessions ADD admin_remark TEXT NULL");
}

/* =========================
   AJAX: UPDATE ADMIN REMARK
========================= */
if (isset($_POST['ajax_update_remark'])) {
    $tutor_id = (int)$_POST['tutor_id'];
    $tutee_id = (int)$_POST['tutee_id'];
    $subject = $_POST['subject'];
    $remark = trim($_POST['remark']);
    
    $stmt = $conn->prepare("UPDATE tutor_sessions SET admin_remark = ? WHERE tutor_id = ? AND tutee_id = ? AND subject = ?");
    $stmt->bind_param("siis", $remark, $tutor_id, $tutee_id, $subject);
    $stmt->execute();
    $stmt->close();
    echo "success";
    exit();
}

/* =========================
   POST: OVERRIDE EXAM RECORDS
========================= */
if (isset($_POST['update_records'])) {
    $tutor_id  = (int)$_POST['edit_tutor_id'];
    $tutee_id  = (int)$_POST['edit_tutee_id'];
    $subject   = $_POST['edit_subject'];
    
    $exam_name = trim($_POST['exam_name']);
    $tut_pre   = $_POST['tut_pre'] !== '' ? $_POST['tut_pre'] : NULL;
    $tut_post  = $_POST['tut_post'] !== '' ? $_POST['tut_post'] : NULL;
    $tut_hrs   = (float)$_POST['tut_hrs'];

    $tue_pre   = $_POST['tue_pre'] !== '' ? $_POST['tue_pre'] : NULL;
    $tue_post  = $_POST['tue_post'] !== '' ? $_POST['tue_post'] : NULL;
    $tue_hrs   = (float)$_POST['tue_hrs'];

    // 1. Handle Tutor Record
    $chk1 = $conn->prepare("SELECT tutor_id FROM tutor_exam_results WHERE tutor_id=? AND subject=?");
    $chk1->bind_param("is", $tutor_id, $subject);
    $chk1->execute();
    $chk1->store_result();
    $tut_exists = $chk1->num_rows > 0;
    $chk1->close();

    if ($tut_exists) {
        $u1 = $conn->prepare("UPDATE tutor_exam_results SET exam_name=?, pre_grade=?, post_grade=?, total_hours_upto_exam=? WHERE tutor_id=? AND subject=?");
        $u1->bind_param("sssdis", $exam_name, $tut_pre, $tut_post, $tut_hrs, $tutor_id, $subject);
        $u1->execute();
        $u1->close();
    } else {
        $i1 = $conn->prepare("INSERT INTO tutor_exam_results (tutor_id, subject, exam_name, pre_grade, post_grade, total_hours_upto_exam) VALUES (?, ?, ?, ?, ?, ?)");
        $i1->bind_param("issssd", $tutor_id, $subject, $exam_name, $tut_pre, $tut_post, $tut_hrs);
        $i1->execute();
        $i1->close();
    }

    // 2. Handle Tutee Record
    if ($tutee_id > 0) {
        $chk2 = $conn->prepare("SELECT tutee_id FROM tutee_exam_results WHERE tutee_id=? AND tutor_id=? AND subject=?");
        $chk2->bind_param("iis", $tutee_id, $tutor_id, $subject);
        $chk2->execute();
        $chk2->store_result();
        $tue_exists = $chk2->num_rows > 0;
        $chk2->close();

        if ($tue_exists) {
            $u2 = $conn->prepare("UPDATE tutee_exam_results SET exam_name=?, pre_grade=?, post_grade=?, total_hours_upto_exam=? WHERE tutee_id=? AND tutor_id=? AND subject=?");
            $u2->bind_param("sssdiis", $exam_name, $tue_pre, $tue_post, $tue_hrs, $tutee_id, $tutor_id, $subject);
            $u2->execute();
            $u2->close();
        } else {
            $i2 = $conn->prepare("INSERT INTO tutee_exam_results (tutee_id, tutor_id, subject, exam_name, pre_grade, post_grade, total_hours_upto_exam) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $i2->bind_param("iissssd", $tutee_id, $tutor_id, $subject, $exam_name, $tue_pre, $tue_post, $tue_hrs);
            $i2->execute();
            $i2->close();
        }
    }
    
    $message = "Records updated successfully.";
}

/* =========================
   GRADE MAPPING & STYLING
========================= */
$gradeMap = array(
    "A+" => 9, "A" => 8, "B+" => 7, "B" => 6,
    "C+" => 5, "C" => 4, "D+" => 3, "D" => 2,
    "F" => 1, "F*" => 1
);
$gradeLabels = array("F","D","D+","C","C+","B","B+","A","A+");
$possibleGrades = array("A+", "A", "B+", "B", "C+", "C", "D+", "D", "F");

function getGradeClass($grade) {
    if (!$grade) return 'grade-none';
    if (strpos($grade, 'A') !== false) return 'grade-a';
    if (strpos($grade, 'B') !== false) return 'grade-b';
    if (strpos($grade, 'C') !== false) return 'grade-c';
    if (strpos($grade, 'D') !== false) return 'grade-d';
    if (strpos($grade, 'F') !== false) return 'grade-f';
    return 'grade-none';
}

/* =========================
   FETCH FILTERS (FIXED T_WHILE ISSUE)
========================= */
$tutors = array();
$tutorRes = $conn->query("SELECT user_id, full_name FROM users WHERE role='tutor' AND is_approved=1 ORDER BY full_name");
if ($tutorRes) { 
    while ($t = $tutorRes->fetch_assoc()) { 
        $tutors[] = $t; 
    } 
}

$subjects = array();
$subRes = $conn->query("SELECT DISTINCT subject FROM tutor_sessions WHERE subject IS NOT NULL AND subject != '' ORDER BY subject");
if ($subRes) { 
    while ($s = $subRes->fetch_assoc()) { 
        $subjects[] = $s['subject']; 
    } 
}

$programs = array();
$progRes = $conn->query("SELECT DISTINCT program FROM users WHERE program IS NOT NULL AND program != '' ORDER BY program");
if ($progRes) { 
    while ($p = $progRes->fetch_assoc()) { 
        $programs[] = $p['program']; 
    } 
}

$selectedTutor = isset($_GET['tutor']) ? $_GET['tutor'] : 'all';
$selectedSubject = isset($_GET['subject']) ? $_GET['subject'] : 'all';
$selectedProgram = isset($_GET['program']) ? $_GET['program'] : 'all';

/* =========================
   FETCH MENTORSHIP DATA & AUTO-CALCULATE HOURS
========================= */
$results = array();

$sql = "
SELECT 
    tut.user_id AS tutor_id,
    tut.full_name AS tutor_name,
    tut.program AS tutor_program,
    ts.subject,
    MAX(ts.admin_remark) AS admin_remark,
    tue.user_id AS tutee_id,
    tue.full_name AS tutee_name,
    tue.program AS tutee_program,
    MAX(COALESCE(ter.exam_name, uer.exam_name)) AS exam_name,
    MAX(ter.pre_grade) AS tutor_pre,
    MAX(ter.post_grade) AS tutor_post,
    MAX(ter.total_hours_upto_exam) AS tutor_hours,
    MAX(uer.pre_grade) AS tutee_pre,
    MAX(uer.post_grade) AS tutee_post,
    MAX(uer.total_hours_upto_exam) AS tutee_hours,
    SUM(
        CASE 
            WHEN ts.status = 'completed' AND IFNULL(ts.attendance_status, 'present') = 'present' 
            THEN TIME_TO_SEC(TIMEDIFF(ts.end_time, ts.start_time)) / 3600 
            ELSE 0 
        END
    ) AS calc_hours
FROM users tut
LEFT JOIN tutor_sessions ts ON tut.user_id = ts.tutor_id
LEFT JOIN users tue ON ts.tutee_id = tue.user_id AND tue.is_approved = 1 AND tue.role = 'tutee'
LEFT JOIN tutor_exam_results ter ON tut.user_id = ter.tutor_id AND ts.subject = ter.subject
LEFT JOIN tutee_exam_results uer ON tue.user_id = uer.tutee_id AND tut.user_id = uer.tutor_id AND ts.subject = uer.subject
WHERE tut.role = 'tutor' AND tut.is_approved = 1
";

if ($selectedTutor !== 'all') { 
    $sql .= " AND tut.user_id = ".intval($selectedTutor); 
}
if ($selectedSubject !== 'all') { 
    $sql .= " AND ts.subject = '" . $conn->real_escape_string($selectedSubject) . "'"; 
}
if ($selectedProgram !== 'all') {
    $escapedProg = $conn->real_escape_string($selectedProgram);
    $sql .= " AND (tut.program = '$escapedProg' OR tue.program = '$escapedProg')";
}

$sql .= " GROUP BY tut.user_id, tue.user_id, ts.subject ORDER BY tut.full_name, tue.full_name";

$res = $conn->query($sql);
if ($res) { 
    while ($row = $res->fetch_assoc()) { 
        $results[] = $row; 
    } 
}

/* =========================
   CHART AGGREGATION
========================= */
$labels = array();
$tutorPre = array(); 
$tutorPost = array();
$tuteePre = array(); 
$tuteePost = array();

foreach ($results as $r) {
    if (!empty($r['subject'])) {
        $tutee = !empty($r['tutee_name']) ? $r['tutee_name'] : "No Tutee";
        $label = $r['tutor_name']." & ".$tutee." (".$r['subject'].")";
        
        if (!in_array($label, $labels)) {
            $labels[] = $label;
            $tutorPre[]  = isset($gradeMap[$r['tutor_pre']])  ? $gradeMap[$r['tutor_pre']]  : 0;
            $tutorPost[] = isset($gradeMap[$r['tutor_post']]) ? $gradeMap[$r['tutor_post']] : 0;
            $tuteePre[]  = isset($gradeMap[$r['tutee_pre']])  ? $gradeMap[$r['tutee_pre']]  : 0;
            $tuteePost[] = isset($gradeMap[$r['tutee_post']]) ? $gradeMap[$r['tutee_post']] : 0;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <title>Academic Reports | TutorBuddy Admin</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
        .main-content { flex: 1; padding: 40px 5%; margin-left: var(--sidebar-width); width: 100%; position: relative; }
        .layout.sidebar-collapsed .main-content { margin-left: var(--sidebar-collapsed-width); }

        .header-section { margin-bottom: 32px; }
        .header-section h1 { font-size: 2.2rem; font-weight: 800; color: var(--text-main); letter-spacing: -0.02em; }
        .header-section p { color: var(--text-muted); font-size: 1.05rem; font-weight: 500; margin-top: 4px; }

        /* --- HERO BANNER (IMMERSIVE) --- */
        .hero-banner {
            position: relative; 
            background: linear-gradient(135deg, rgba(76, 5, 25, 0.85) 0%, rgba(225, 29, 72, 0.8) 100%), 
                        url('https://images.unsplash.com/photo-1551288049-bebda4e38f71?auto=format&fit=crop&w=2000&q=80') center/cover no-repeat;
            color: white; padding: 60px 40px; border-radius: 28px; margin-bottom: 40px; box-shadow: var(--shadow-lg); overflow: hidden; 
            display: flex; flex-direction: column; align-items: center; text-align: center;
        }
        
        .hero-banner::before {
            content: "\f201"; /* FontAwesome Chart-Line */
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
        .alert-toast { position: fixed; top: 30px; right: 30px; z-index: 9999; background: var(--success); color: white; padding: 16px 24px; border-radius: 16px; box-shadow: var(--shadow-lg); display: flex; align-items: center; gap: 14px; font-weight: 700; animation: slideInRight 0.5s forwards, fadeOut 0.5s ease-in 4.5s forwards; }
        @keyframes slideInRight { from { transform: translateX(120%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        @keyframes fadeOut { from { opacity: 1; transform: translateY(0); } to { opacity: 0; transform: translateY(-20px); visibility: hidden; } }

        /* --- FILTERS --- */
        .filter-panel { background: var(--surface); padding: 24px; border-radius: 20px; border: 1px solid var(--border); display: flex; gap: 15px; margin-bottom: 40px; box-shadow: var(--shadow-sm); align-items: center; flex-wrap: wrap;}
        .filter-panel select { padding: 14px 18px; border: 1.5px solid var(--border); border-radius: 14px; font-family: inherit; font-size: 0.9rem; font-weight: 600; outline: none; background: var(--bg-main); transition: 0.2s; color: var(--text-main); flex: 1; min-width: 200px;}
        .filter-panel select:focus { border-color: var(--primary); background: #fff; box-shadow: 0 0 0 4px var(--primary-soft);}
        
        .btn-filter { background: var(--text-main); color: #fff; border: none; padding: 0 24px; border-radius: 14px; font-weight: 800; cursor: pointer; height: 48px; display: inline-flex; align-items: center; justify-content: center; transition: 0.2s;}
        .btn-filter:hover { background: #000; transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.15);}

        .btn-reset { 
            background: #fee2e2; color: #dc2626; text-decoration: none; padding: 0 24px; height: 48px;
            border-radius: 14px; font-weight: 800; font-size: 0.9rem; display: flex; 
            align-items: center; gap: 8px; transition: 0.2s; border: 1px solid #fecaca; white-space: nowrap;
        }
        .btn-reset:hover { background: #fecaca; transform: translateY(-2px); }

        /* --- CARDS & CHARTS --- */
        .section-card { background: var(--surface); border-radius: 28px; border: 1px solid var(--border); padding: 35px; box-shadow: var(--shadow-sm); margin-bottom: 30px; overflow-x: auto; }
        .section-title { font-size: 1.3rem; font-weight: 800; color: var(--text-main); margin-bottom: 25px; display: flex; align-items: center; gap: 12px; }
        .section-title i { color: var(--primary); background: var(--primary-soft); padding: 10px; border-radius: 12px; font-size: 1.1rem;}
        
        .chart-container { position: relative; height: 400px; width: 100%; }

        /* --- TABLES --- */
        .table-wrapper { overflow-x: auto; border: 1px solid var(--border); border-radius: 16px; background: #fff;}
        table { width: 100%; border-collapse: collapse; min-width: 1100px; }
        th { text-align: left; padding: 18px 15px; font-size: 0.75rem; color: var(--text-muted); text-transform: uppercase; border-bottom: 2px dashed var(--border); font-weight: 800; letter-spacing: 0.05em;}
        td { padding: 15px; font-size: 0.9rem; border-bottom: 1px solid var(--bg-main); vertical-align: middle; font-weight: 600;}
        tbody tr:hover { background: #fcfdfa; }
        
        .table-group-header th { background: var(--bg-main); text-align: center; color: var(--text-main); font-weight: 800; border-right: 2px solid #fff; padding: 12px;}
        .col-divider { border-right: 2px solid var(--bg-main); }

        .prog-sub { display: block; font-size: 0.65rem; font-weight: 800; color: var(--text-muted); text-transform: uppercase; margin-top: 4px; letter-spacing: 0.05em;}
        
        .grade-badge { padding: 6px 12px; border-radius: 8px; font-size: 0.8rem; font-weight: 800; display: inline-block; text-align: center; min-width: 40px; }
        .grade-a { background: #dcfce7; color: #15803d; }
        .grade-b { background: #e0f2fe; color: #0369a1; }
        .grade-c { background: #fef9c3; color: #b45309; }
        .grade-d { background: #ffedd5; color: #a16207; }
        .grade-f { background: #fee2e2; color: #dc2626; }
        .grade-none { background: #f1f5f9; color: #94a3b8; font-size: 0.7rem; }

        .hours-badge { background: #f8fafc; border: 1px solid var(--border); padding: 6px 10px; border-radius: 8px; font-size: 0.8rem; font-weight: 800; color: var(--text-main); }
        
        .row-cb { width: 18px; height: 18px; cursor: pointer; accent-color: var(--primary); }
        
        /* Inline Editable Remark */
        .editable-remark { display: inline-flex; align-items: center; justify-content: space-between; padding: 8px 14px; background: #f8fafc; border-radius: 10px; border: 1px dashed #cbd5e1; cursor: pointer; color: #475569; font-size: 0.85rem; font-weight: 600; transition: 0.2s; width: 180px;}
        .editable-remark span { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 130px;}
        .editable-remark:hover { border-color: var(--primary); background: var(--primary-soft); color: var(--primary-dark); }
        
        .btn-edit-record { background: transparent; border: 1.5px solid var(--border); color: var(--text-muted); width: 38px; height: 38px; border-radius: 10px; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: 0.2s; }
        .btn-edit-record:hover { background: var(--primary-soft); color: var(--primary); border-color: var(--primary); transform: translateY(-2px);}

        /* Stats Panel Bento */
        .stats-panel { display: flex; gap: 20px; margin-top: 30px; flex-wrap: wrap;}
        .stat-box { flex: 1; min-width: 200px; border-radius: 20px; padding: 25px; text-align: center; transition: 0.3s; box-shadow: var(--shadow-sm);}
        .stat-box:hover { transform: translateY(-4px); box-shadow: var(--shadow-md);}
        .stat-box.blue { background: #eff6ff; border: 1px solid #bfdbfe; }
        .stat-box.green { background: #f0fdf4; border: 1px solid #bbf7d0; }
        .stat-box.amber { background: #fffbeb; border: 1px solid #fde68a; }
        .stat-title { font-size: 0.8rem; font-weight: 800; text-transform: uppercase; margin-bottom: 8px; opacity: 0.8; letter-spacing: 0.05em;}
        .stat-val { font-size: 2.5rem; font-weight: 900; line-height: 1;}

        /* Quick Edit Modal */
        .modal { display:none; position:fixed; z-index:2000; left:0; top:0; width:100%; height:100%; background:rgba(15,23,42,0.85); backdrop-filter: blur(8px); align-items: center; justify-content: center;}
        .modal-content { background:white; width:90%; max-width:600px; border-radius:32px; padding:45px; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.5); animation: modalPop 0.3s ease-out;}
        @keyframes modalPop { from { transform: scale(0.9); opacity: 0; } to { transform: scale(1); opacity: 1; } }
        
        .modal-header { margin-bottom: 25px; border-bottom: 1px solid var(--border); padding-bottom: 20px; }
        .modal-header h3 { font-size: 1.5rem; font-weight: 800; color: var(--text-main); margin-bottom: 8px;}
        .modal-header p { font-size: 0.95rem; color: var(--text-muted); font-weight: 500;}
        
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 25px; }
        .form-group label { display: block; font-size: 0.8rem; font-weight: 800; color: var(--text-muted); margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.05em;}
        .form-input { width: 100%; padding: 14px 16px; border: 1.5px solid var(--border); border-radius: 12px; font-family: inherit; font-size: 0.95rem; font-weight: 600; outline: none; background: var(--bg-main); transition: 0.2s;}
        .form-input:focus { border-color: var(--primary); background: #fff; box-shadow: 0 0 0 4px var(--primary-soft);}
        
        .section-divider { grid-column: span 2; font-size: 0.85rem; font-weight: 800; color: var(--primary-dark); margin-top: 10px; padding-bottom: 8px; border-bottom: 2px dashed var(--border); text-transform: uppercase; letter-spacing: 0.05em;}
        
        .modal-actions { display: flex; gap: 15px; margin-top: 35px; }
        .btn-cancel { flex: 1; padding: 16px; background: #f1f5f9; border: none; border-radius: 14px; font-weight: 800; color: var(--text-muted); cursor: pointer; transition: 0.2s; font-size: 0.95rem;}
        .btn-cancel:hover { background: #e2e8f0; color: var(--text-main);}
        .btn-save { flex: 2; padding: 16px; background: var(--text-main); border: none; border-radius: 14px; font-weight: 800; color: #fff; cursor: pointer; transition: 0.2s; font-size: 0.95rem;}
        .btn-save:hover { background: var(--primary); transform: translateY(-2px); box-shadow: 0 8px 15px rgba(225, 29, 72, 0.25);}
    </style>
</head>
<body>

<?php if ($message): ?>
    <div class="alert-toast" id="autoAlert">
        <i class="fa-solid fa-circle-check"></i>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
<?php endif; ?>

<div class="layout" id="layout">
    
    <aside class="sidebar" id="sidebar">
        <div class="nav-header">
            <div class="nav-brand">Tutor<span>Buddy</span></div>
            <button class="toggle-btn" onclick="toggleSidebar()"><i class="fa-solid fa-bars-staggered" id="toggleIcon"></i></button>
        </div>

        <nav class="nav-menu">
            <a href="admin_dashboard.php" class="nav-item"><i class="fa-solid fa-chart-pie"></i> <span>Dashboard</span></a>
            <a href="admin_users.php" class="nav-item"><i class="fa-solid fa-users"></i> <span>Manage Users</span></a>
            <a href="admin_availability.php" class="nav-item"><i class="fa-solid fa-clock"></i> <span>Availability</span></a>
            <a href="admin_sessions.php" class="nav-item"><i class="fa-solid fa-calendar-check"></i> <span>Sessions</span></a>
            <a href="admin_reports.php" class="nav-item active"><i class="fa-solid fa-file-lines"></i> <span>Reports</span></a>
            <a href="admin_evaluation.php" class="nav-item"><i class="fa-solid fa-star"></i> <span>Evaluations</span></a>
            <a href="admin_achievements.php" class="nav-item"><i class="fa-solid fa-trophy"></i> <span>Achievements</span></a>
        </nav>
        
        <div class="nav-footer">
            <a href="../auth/logout.php" class="nav-item" style="color: #fb7185;"><i class="fa-solid fa-power-off"></i> <span>Logout</span></a>
        </div>
    </aside>

    <main class="main-content">
        <div class="header-section">
            <h1>Academic Performance Reports</h1>
            <p>Analyze mentorship impact. This table pairs all approved tutors with their tutees based on session schedules.</p>
        </div>

        <section class="hero-banner">
            <div class="hero-icon"><i class="fa-solid fa-ranking-star"></i></div>
            <h2>Impact & Progress Tracking</h2>
            <p>Monitor grade improvements and calculate exact study hours. Use the interactive table below to measure the true effectiveness of your peer mentoring program.</p>
        </section>

        <section class="filter-panel">
            <label style="font-size:0.85rem; font-weight:800; color:var(--text-main); margin-right: 5px;"><i class="fa-solid fa-filter" style="color:var(--primary); margin-right:5px;"></i> Advanced Filters:</label>
            <form method="GET" style="display:flex; gap:12px; flex:1; align-items: center; flex-wrap:wrap;">
                
                <select name="program" onchange="this.form.submit()">
                    <option value="all">All Programs</option>
                    <?php foreach($programs as $p): ?>
                        <option value="<?php echo htmlspecialchars($p); ?>" <?php if($selectedProgram == $p) echo "selected"; ?>>
                            <?php echo htmlspecialchars($p); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="tutor" onchange="this.form.submit()">
                    <option value="all">All Tutors</option>
                    <?php foreach($tutors as $t): ?>
                        <option value="<?php echo $t['user_id']; ?>" <?php if($selectedTutor == $t['user_id']) echo "selected"; ?>>
                            <?php echo htmlspecialchars($t['full_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="subject" onchange="this.form.submit()">
                    <option value="all">All Subjects</option>
                    <?php foreach($subjects as $sub): ?>
                        <option value="<?php echo htmlspecialchars($sub); ?>" <?php if($selectedSubject === $sub) echo "selected"; ?>>
                            <?php echo htmlspecialchars($sub); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <noscript><button type="submit" class="btn-filter">Apply</button></noscript>
                
                <?php if($selectedTutor !== 'all' || $selectedSubject !== 'all' || $selectedProgram !== 'all'): ?>
                    <a href="admin_reports.php" class="btn-reset" title="Clear Filters"><i class="fa-solid fa-rotate-right"></i> Reset</a>
                <?php endif; ?>
            </form>
        </section>

        <div class="section-card">
            <div class="section-title"><i class="fa-solid fa-chart-column"></i> Grade Progression Analytics</div>
            <?php if(empty($labels)): ?>
                <div style="text-align:center; padding: 60px 20px; color:var(--text-muted);">
                    <i class="fa-solid fa-chart-bar" style="font-size:3.5rem; opacity:0.15; margin-bottom:20px; color: var(--primary);"></i>
                    <h3 style="font-weight: 800; font-size: 1.5rem; color: var(--text-main); margin-bottom: 8px;">No Data Available</h3>
                    <p>Not enough submitted exam data to generate a progression chart.</p>
                </div>
            <?php else: ?>
                <div class="chart-container">
                    <canvas id="gradeChart"></canvas>
                </div>
            <?php endif; ?>
        </div>

        <div class="section-card">
            <div class="section-title" style="justify-content: space-between;">
                <div><i class="fa-solid fa-table-list"></i> Comprehensive Mentorship Records</div>
                <div style="font-size: 0.85rem; font-weight: 700; color: var(--primary-dark); background: var(--primary-soft); padding: 8px 16px; border-radius: 100px;">
                    <i class="fa-solid fa-square-check"></i> Select rows to calculate impact
                </div>
            </div>
            
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr class="table-group-header">
                            <th colspan="4" style="border-radius: 16px 0 0 0;">Session Focus</th>
                            <th colspan="3" style="background:#eff6ff; color:#1e3a8a; border-right: 2px solid #fff;">Tutor Performance</th>
                            <th colspan="3" style="background:#fffbeb; color:#92400e; border-right: 2px solid #fff;">Tutee Performance</th>
                            <th style="background:var(--bg-main); border-radius: 0 16px 0 0;"></th>
                        </tr>
                        <tr>
                            <th style="width: 50px; text-align: center;"><input type="checkbox" id="selectAll" class="row-cb" onclick="toggleAll(this)"></th>
                            <th>Subject & Exam</th>
                            <th>Tutor / Tutee Pairing</th>
                            <th class="col-divider">Admin Remark</th>
                            
                            <th>Pre</th>
                            <th>Post</th>
                            <th class="col-divider">Hrs</th>
                            
                            <th>Pre</th>
                            <th>Post</th>
                            <th>Hrs</th>
                            <th style="text-align:center;">Edit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(empty($results)): ?>
                            <tr><td colspan="11" style="text-align:center; padding:60px 20px; color:var(--text-muted); font-weight: 600;"><i class="fa-solid fa-folder-open" style="font-size: 2rem; opacity: 0.3; margin-bottom: 10px; display: block;"></i>No records found for this filter.</td></tr>
                        <?php else: ?>
                            <?php foreach($results as $r): 
                                // Auto-Calculated Hours vs User-Submitted Hours
                                $calc = round((float)$r['calc_hours'], 1);
                                $disp_tut_hrs = isset($r['tutor_hours']) && $r['tutor_hours'] !== null ? $r['tutor_hours'] : $calc;
                                $disp_tue_hrs = isset($r['tutee_hours']) && $r['tutee_hours'] !== null ? $r['tutee_hours'] : $calc;

                                $tuteePreVal = isset($gradeMap[$r['tutee_pre']]) ? $gradeMap[$r['tutee_pre']] : 0;
                                $tuteePostVal = isset($gradeMap[$r['tutee_post']]) ? $gradeMap[$r['tutee_post']] : 0;
                                
                                $escapedSub = addslashes($r['subject']);
                                $spanId = "rem_" . $r['tutor_id'] . "_" . $r['tutee_id'] . "_" . preg_replace('/\s+/', '', $r['subject']);
                                
                                // JSON payload for easy modal population
                                $modalData = htmlspecialchars(json_encode(array(
                                    'tut_id' => $r['tutor_id'], 'tue_id' => $r['tutee_id'],
                                    'tut_name' => $r['tutor_name'], 'tue_name' => $r['tutee_name'],
                                    'subject' => $r['subject'], 'exam' => $r['exam_name'],
                                    'tut_pre' => $r['tutor_pre'], 'tut_post' => $r['tutor_post'], 'tut_hrs' => $disp_tut_hrs,
                                    'tue_pre' => $r['tutee_pre'], 'tue_post' => $r['tutee_post'], 'tue_hrs' => $disp_tue_hrs
                                )));
                            ?>
                                <tr>
                                    <td style="text-align: center;">
                                        <?php if ($tuteePostVal > 0): ?>
                                            <input type="checkbox" class="row-cb data-cb" 
                                                data-pre="<?php echo $tuteePreVal; ?>" 
                                                data-post="<?php echo $tuteePostVal; ?>" 
                                                onchange="calculateStats()">
                                        <?php else: ?>
                                            <input type="checkbox" disabled title="No post-grade data yet" style="opacity: 0.4;">
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div style="font-weight:800; color:var(--text-main); font-size: 1rem;"><?php echo $r['subject'] ? htmlspecialchars($r['subject']) : '<span style="color:#cbd5e1; font-weight:600;">No Sessions Yet</span>'; ?></div>
                                        <div style="font-size:0.8rem; color:var(--text-muted); margin-top:6px; font-weight: 600;">
                                            <i class="fa-solid fa-file-signature"></i> <?php echo $r['exam_name'] ? htmlspecialchars($r['exam_name']) : 'Exam Info Pending'; ?>
                                        </div>
                                    </td>
                                    
                                    <td>
                                        <div style="font-weight:800; color:#1e3a8a;"><i class="fa-solid fa-chalkboard-user" style="color: #3b82f6; width: 20px;"></i> <?php echo htmlspecialchars($r['tutor_name']); ?> <span class="prog-sub" style="display:inline; margin-left: 6px;"><?php echo htmlspecialchars($r['tutor_program']); ?></span></div>
                                        <div style="font-weight:800; color:#92400e; margin-top:8px;"><i class="fa-solid fa-user-graduate" style="color: #d97706; width: 20px;"></i> <?php echo $r['tutee_name'] ? htmlspecialchars($r['tutee_name']).' <span class="prog-sub" style="display:inline; margin-left: 6px;">'.htmlspecialchars($r['tutee_program']).'</span>' : '<span style="color:#cbd5e1;">Unassigned</span>'; ?></div>
                                    </td>

                                    <td class="col-divider">
                                        <div class="editable-remark" title="Click to Edit" onclick="editRemark(<?php echo $r['tutor_id']; ?>, <?php echo $r['tutee_id'] ? $r['tutee_id'] : 0; ?>, '<?php echo $escapedSub; ?>', '<?php echo $spanId; ?>', '<?php echo addslashes($r['admin_remark'] ?: ''); ?>')">
                                            <span id="<?php echo $spanId; ?>"><?php echo $r['admin_remark'] ? htmlspecialchars($r['admin_remark']) : '-'; ?></span>
                                            <i class="fa-solid fa-pen" style="opacity:0.4;"></i>
                                        </div>
                                    </td>

                                    <td><span class="grade-badge <?php echo getGradeClass($r['tutor_pre']); ?>"><?php echo $r['tutor_pre'] ?: '-'; ?></span></td>
                                    <td><span class="grade-badge <?php echo getGradeClass($r['tutor_post']); ?>"><?php echo $r['tutor_post'] ?: '-'; ?></span></td>
                                    <td class="col-divider"><span class="hours-badge"><i class="fa-regular fa-clock" style="color:var(--text-muted); margin-right: 4px;"></i> <?php echo $disp_tut_hrs; ?></span></td>

                                    <td><span class="grade-badge <?php echo getGradeClass($r['tutee_pre']); ?>"><?php echo $r['tutee_pre'] ?: '-'; ?></span></td>
                                    <td><span class="grade-badge <?php echo getGradeClass($r['tutee_post']); ?>"><?php echo $r['tutee_post'] ?: '-'; ?></span></td>
                                    <td><span class="hours-badge"><i class="fa-regular fa-clock" style="color:var(--text-muted); margin-right: 4px;"></i> <?php echo $disp_tue_hrs; ?></span></td>
                                    
                                    <td style="text-align:center;">
                                        <button class="btn-edit-record" onclick="openEditModal(<?php echo $modalData; ?>)" title="Override Records">
                                            <i class="fa-solid fa-pen-to-square"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="stats-panel">
                <div class="stat-box blue">
                    <div class="stat-title" style="color: #1e3a8a;">Selected Tutees</div>
                    <div class="stat-val" id="statSelected" style="color: #1d4ed8;">0</div>
                </div>
                <div class="stat-box green">
                    <div class="stat-title" style="color: #166534;">Passing Rate (�� D)</div>
                    <div class="stat-val" id="statPass" style="color: #15803d;">0%</div>
                </div>
                <div class="stat-box amber">
                    <div class="stat-title" style="color: #92400e;">Improvement Rate</div>
                    <div class="stat-val" id="statImprove" style="color: #b45309;">0%</div>
                </div>
            </div>
        </div>

    </main>
</div>

<div id="editModal" class="modal" style="display:none;">
    <div class="modal-content">
        <div class="modal-header">
            <h3 id="modalTitle">Edit Exam Records</h3>
            <p id="modalSubtext">Modify grades and study hours directly.</p>
        </div>
        <form method="POST">
            <input type="hidden" name="edit_tutor_id" id="edit_tut_id">
            <input type="hidden" name="edit_tutee_id" id="edit_tue_id">
            <input type="hidden" name="edit_subject" id="edit_sub">

            <div class="form-grid">
                <div class="form-group" style="grid-column: span 2;">
                    <label>Exam Name</label>
                    <input type="text" name="exam_name" id="inp_exam" class="form-input" placeholder="e.g. Final Exam 2026">
                </div>

                <div class="section-divider">Tutor's Records</div>
                <div class="form-group">
                    <label>Pre-Grade</label>
                    <select name="tut_pre" id="inp_tut_pre" class="form-input">
                        <option value="">-- Select --</option>
                        <?php foreach($possibleGrades as $g) echo "<option value=\"$g\">$g</option>"; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Post-Grade</label>
                    <select name="tut_post" id="inp_tut_post" class="form-input">
                        <option value="">-- Select --</option>
                        <?php foreach($possibleGrades as $g) echo "<option value=\"$g\">$g</option>"; ?>
                    </select>
                </div>
                <div class="form-group" style="grid-column: span 2;">
                    <label>Tutor Study Hours</label>
                    <input type="number" name="tut_hrs" id="inp_tut_hrs" class="form-input" min="0" step="0.5">
                </div>

                <div class="section-divider" style="color: #d97706;">Tutee's Records</div>
                <div class="form-group">
                    <label>Pre-Grade</label>
                    <select name="tue_pre" id="inp_tue_pre" class="form-input">
                        <option value="">-- Select --</option>
                        <?php foreach($possibleGrades as $g) echo "<option value=\"$g\">$g</option>"; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Post-Grade</label>
                    <select name="tue_post" id="inp_tue_post" class="form-input">
                        <option value="">-- Select --</option>
                        <?php foreach($possibleGrades as $g) echo "<option value=\"$g\">$g</option>"; ?>
                    </select>
                </div>
                <div class="form-group" style="grid-column: span 2;">
                    <label>Tutee Study Hours</label>
                    <input type="number" name="tue_hrs" id="inp_tue_hrs" class="form-input" min="0" step="0.5">
                </div>
            </div>

            <div class="modal-actions">
                <button type="button" class="btn-cancel" onclick="closeEditModal()">Cancel</button>
                <button type="submit" name="update_records" class="btn-save">Save Changes</button>
            </div>
        </form>
    </div>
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

// --- Checkbox & Statistics Logic ---
function calculateStats() {
    const checkedBoxes = document.querySelectorAll('.data-cb:checked');
    let total = checkedBoxes.length;
    let passed = 0;
    let improved = 0;

    checkedBoxes.forEach(cb => {
        let pre = parseInt(cb.getAttribute('data-pre'));
        let post = parseInt(cb.getAttribute('data-post'));

        // Pass threshold: Grade D (index 2) or higher
        if (post >= 2) passed++;
        
        // Improvement: Post > Pre (must have valid pre-grade to measure improvement)
        if (pre > 0 && post > pre) improved++;
    });

    document.getElementById('statSelected').innerText = total;
    document.getElementById('statPass').innerText = total > 0 ? Math.round((passed/total)*100) + '%' : '0%';
    document.getElementById('statImprove').innerText = total > 0 ? Math.round((improved/total)*100) + '%' : '0%';
}

function toggleAll(source) {
    const cbs = document.querySelectorAll('.data-cb:not([disabled])');
    cbs.forEach(cb => cb.checked = source.checked);
    calculateStats();
}
calculateStats(); // Init

// --- Edit Modal Logic ---
function openEditModal(data) {
    document.getElementById('modalTitle').innerText = "Edit " + data.subject;
    document.getElementById('modalSubtext').innerText = data.tut_name + " (Tutor) & " + (data.tue_name ? data.tue_name : "Unassigned") + " (Tutee)";
    
    document.getElementById('edit_tut_id').value = data.tut_id;
    document.getElementById('edit_tue_id').value = data.tue_id ? data.tue_id : 0;
    document.getElementById('edit_sub').value = data.subject;
    
    document.getElementById('inp_exam').value = data.exam || '';
    document.getElementById('inp_tut_pre').value = data.tut_pre || '';
    document.getElementById('inp_tut_post').value = data.tut_post || '';
    // Use the calculated hours payload for prepopulation!
    document.getElementById('inp_tut_hrs').value = data.tut_hrs || 0; 
    
    document.getElementById('inp_tue_pre').value = data.tue_pre || '';
    document.getElementById('inp_tue_post').value = data.tue_post || '';
    // Use the calculated hours payload for prepopulation!
    document.getElementById('inp_tue_hrs').value = data.tue_hrs || 0;

    document.getElementById('editModal').style.display = 'flex';
}

function closeEditModal() {
    document.getElementById('editModal').style.display = 'none';
}
window.onclick = function(e) { if(e.target.id == 'editModal') closeEditModal(); }

// --- AJAX Editable Remark Logic ---
function editRemark(tutorId, tuteeId, subject, spanId, currentRemark) {
    let newRemark = prompt("Enter an admin remark:", currentRemark);
    
    if (newRemark !== null) {
        const formData = new FormData();
        formData.append('ajax_update_remark', 1);
        formData.append('tutor_id', tutorId);
        formData.append('tutee_id', tuteeId);
        formData.append('subject', subject);
        formData.append('remark', newRemark);

        fetch('admin_reports.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.text())
        .then(data => {
            if (data.trim() === 'success') {
                document.getElementById(spanId).innerText = newRemark.trim() === '' ? '-' : newRemark;
                document.getElementById(spanId).parentElement.style.backgroundColor = '#dcfce7';
                document.getElementById(spanId).parentElement.style.borderColor = '#16a34a';
                setTimeout(() => { 
                    document.getElementById(spanId).parentElement.style.backgroundColor = '#f8fafc'; 
                    document.getElementById(spanId).parentElement.style.borderColor = '#cbd5e1'; 
                }, 800);
            } else {
                alert("An error occurred while saving the remark.");
            }
        })
        .catch(err => console.error(err));
    }
}

// --- Chart.js Rendering ---
<?php if(!empty($labels)): ?>
document.addEventListener('DOMContentLoaded', function() {
    Chart.defaults.font.family = "'Plus Jakarta Sans', sans-serif";
    
    new Chart(document.getElementById('gradeChart'), {
        type: 'bar',
        data: {
            labels: <?php echo json_encode($labels); ?>,
            datasets: [
                { label: 'Tutor Pre', data: <?php echo json_encode($tutorPre); ?>, backgroundColor: '#93c5fd', borderRadius: 6 },
                { label: 'Tutor Post', data: <?php echo json_encode($tutorPost); ?>, backgroundColor: '#2563eb', borderRadius: 6 },
                { label: 'Tutee Pre', data: <?php echo json_encode($tuteePre); ?>, backgroundColor: '#fde68a', borderRadius: 6 },
                { label: 'Tutee Post', data: <?php echo json_encode($tuteePost); ?>, backgroundColor: '#d97706', borderRadius: 6 }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: { 
                legend: { position: 'top', labels: { font: { weight: '800' }, usePointStyle: true } },
                tooltip: {
                    backgroundColor: '#0f172a', padding: 12, cornerRadius: 8,
                    titleFont: { size: 14, weight: 'bold' },
                    bodyFont: { size: 13, weight: 'bold' },
                    callbacks: {
                        label: function(context) {
                            let val = context.raw;
                            let labels = <?php echo json_encode($gradeLabels); ?>;
                            let gradeStr = labels[val-1] ? labels[val-1] : val;
                            if (val === 0) gradeStr = 'No Data';
                            return context.dataset.label + ': ' + gradeStr;
                        }
                    }
                }
            },
            scales: {
                x: { grid: { display: false, drawBorder: false }, ticks: { font: {weight: '700'}, color: '#0f172a'} },
                y: {
                    min: 0, max: 9, grid: { color: '#f1f5f9', drawBorder: false },
                    ticks: { stepSize: 1, font: {weight: '800'}, color: '#64748b', callback: function(val) { var labels = <?php echo json_encode($gradeLabels); ?>; return labels[val-1] ? labels[val-1] : ''; } }
                }
            }
        }
    });
});
<?php endif; ?>
</script>

</body>
</html>