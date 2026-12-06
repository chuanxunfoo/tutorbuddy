<?php
session_start();
include("../config/db.php");

/* =========================
   SECURITY CHECK
========================= */
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'tutee') {
    header("Location: ../auth/login.php");
    exit();
}

$tutee_id = (int) $_SESSION['user_id'];

/* --- Helper Function for Dynamic Score Coloring --- */
function getScoreColors($s) {
    if ($s <= 2) return array('text' => '#dc2626', 'bg' => '#fef2f2', 'border' => '#fecaca'); 
    if ($s == 3) return array('text' => '#d97706', 'bg' => '#fffbeb', 'border' => '#fde68a'); 
    return array('text' => '#059669', 'bg' => '#f0fdf4', 'border' => '#a7f3d0'); 
}

/* =========================
   1. HANDLE FORM SUBMISSION (Tutee Evaluating Tutor)
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_evaluation'])) {
    $stmt = $conn->prepare("INSERT INTO tutor_evaluations (session_id, tutee_id, tutor_id, punctuality, helpfulness, knowledge, preparation, comments) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("iiiiiiis", $_POST['session_id'], $tutee_id, $_POST['tutor_id'], $_POST['punctuality'], $_POST['helpfulness'], $_POST['knowledge'], $_POST['preparation'], $_POST['comments']);
    if ($stmt->execute()) {
        header("Location: tutee_evaluation.php?success=1");
        exit();
    }
    $stmt->close();
}

/* =========================
   2. FETCH PENDING EVALUATIONS (Filtered for 'present' only)
========================= */
$pending_evals = array();
$pending = $conn->prepare("
    SELECT ts.session_id, ts.subject, ts.session_date, ts.start_time, ts.end_time, u.user_id, u.full_name, u.profile_image
    FROM tutor_sessions ts
    JOIN users u ON ts.tutor_id = u.user_id
    WHERE ts.tutee_id = ? 
      AND ts.status = 'completed'
      AND IFNULL(ts.attendance_status, 'present') = 'present'
      AND ts.session_id NOT IN (SELECT session_id FROM tutor_evaluations)
    ORDER BY ts.session_date DESC
");
$pending->bind_param("i", $tutee_id);
$pending->execute();
$pending->bind_result($sid, $sub, $date, $start, $end, $tid, $tname, $timg);
while ($pending->fetch()) {
    $pending_evals[] = array('sid'=>$sid, 'subject'=>$sub, 'date'=>$date, 'start'=>$start, 'end'=>$end, 'tid'=>$tid, 'full_name'=>$tname, 'profile_image'=>$timg);
}
$pending->close();

/* =========================
   3. FETCH TUTOR ASSESSMENTS (Sent by Tutee to Tutor)
========================= */
$tutorAssessments = array(); 
$history = $conn->prepare("
    SELECT u.full_name, u.profile_image, ts.subject, ts.session_date, ts.start_time, ts.end_time,
           e.punctuality, e.helpfulness, e.knowledge, e.preparation, e.comments
    FROM tutor_evaluations e
    JOIN tutor_sessions ts ON e.session_id = ts.session_id
    JOIN users u ON e.tutor_id = u.user_id
    WHERE e.tutee_id = ?
    ORDER BY ts.session_date DESC
");
$history->bind_param("i", $tutee_id);
$history->execute();
$history->bind_result($htname, $htimg, $hsub, $hdate, $hstart, $hend, $hp, $hh, $hk, $hpr, $hc);
while ($history->fetch()) {
    $tutorAssessments[] = array('tname'=>$htname, 'timg'=>$htimg, 'sub'=>$hsub, 'date'=>$hdate, 'start'=>$hstart, 'end'=>$hend, 'p'=>$hp, 'h'=>$hh, 'k'=>$hk, 'pr'=>$hpr, 'c'=>$hc);
}
$history->close();

/* =========================
   4. FETCH MY PERFORMANCE (Received from Tutor)
========================= */
$myPerformance = array(); 
$rec = $conn->prepare("
    SELECT u.full_name, u.profile_image, ts.subject, ts.session_date, ts.start_time, ts.end_time,
           e.punctuality, e.attentiveness, e.questions, e.interest, e.understanding, e.comments
    FROM tutee_evaluations e
    JOIN tutor_sessions ts ON e.session_id = ts.session_id
    JOIN users u ON e.tutor_id = u.user_id
    WHERE e.tutee_id = ?
    ORDER BY ts.session_date DESC
");
$rec->bind_param("i", $tutee_id);
$rec->execute();
$rec->bind_result($rtname, $rtimg, $rsub, $rdate, $rstart, $rend, $rp, $ra, $rq, $ri, $ru, $rc);
while ($rec->fetch()) {
    $myPerformance[] = array('rtname'=>$rtname, 'rtimg'=>$rtimg, 'sub'=>$rsub, 'date'=>$rdate, 'start'=>$rstart, 'end'=>$rend, 'p'=>$rp, 'ra'=>$ra, 'rq'=>$rq, 'ri'=>$ri, 'ru'=>$ru, 'rc'=>$rc);
}
$rec->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Evaluation Hub | TutorBuddy</title>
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
            
            --shadow-sm: 0 4px 6px -1px rgba(0,0,0,0.05);
            --shadow-md: 0 10px 15px -3px rgba(0,0,0,0.05);
            --shadow-lg: 0 20px 25px -5px rgba(0,0,0,0.1);
            --shadow-hover: 0 20px 25px -5px rgba(245, 158, 11, 0.15);
            
            --success: #10b981;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--background); color: var(--text-main); -webkit-font-smoothing: antialiased; overflow-x: hidden;}
        .layout { display: flex; min-height: 100vh; }

        /* --- SIDEBAR --- */
        .sidebar { 
            width: var(--sidebar-width); background: var(--sidebar-bg); color: var(--sidebar-text); 
            display: flex; flex-direction: column; padding: 32px 20px; position: fixed; height: 100vh; z-index: 1000; 
            box-shadow: 4px 0 20px rgba(245, 158, 11, 0.15); 
        }
        .sidebar.collapsed { width: var(--sidebar-collapsed-width); padding: 32px 16px; }
        .nav-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 40px; padding: 0 10px; }
        .nav-brand { font-size: 1.4rem; font-weight: 900; color: #fff; letter-spacing: -0.02em; text-shadow: 1px 1px 2px rgba(0,0,0,0.1); }
        .nav-brand span { color: var(--sidebar-text); text-shadow: none; }
        .sidebar.collapsed .nav-brand { display: none; }
        
        .toggle-btn { background: rgba(255,255,255,0.25); border: none; color: var(--sidebar-text); width: 36px; height: 36px; border-radius: 10px; cursor: pointer; display: flex; align-items: center; justify-content: center; backdrop-filter: blur(4px); }
        .toggle-btn:hover { background: rgba(255,255,255,0.4); transform: scale(1.05); }

        .nav-menu { flex: 1; overflow-y: auto; }
        .nav-item { display: flex; align-items: center; gap: 14px; padding: 14px 16px; color: var(--sidebar-text-muted); text-decoration: none; border-radius: 14px; font-size: 0.9rem; font-weight: 700; margin-bottom: 6px; position: relative;}
        .nav-item i { min-width: 22px; font-size: 1.1rem; text-align: center; }
        .sidebar.collapsed .nav-item span { display: none; }
        .nav-item:hover { color: var(--sidebar-text); background: rgba(255,255,255,0.3); transform: translateX(5px); }
        .nav-item.active { background: #ffffff; color: var(--primary-dark); box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        .nav-item.active::before { content: ''; position: absolute; left: -20px; top: 20%; height: 60%; width: 4px; background: #ffffff; border-radius: 0 4px 4px 0; }
        
        .nav-footer { margin-top: auto; padding-top: 15px; border-top: 1px solid rgba(0,0,0,0.05); }

        /* --- MAIN --- */
        .main-content { flex: 1; padding: 40px 5%; margin-left: var(--sidebar-width); width: 100%; position: relative;}
        .layout.sidebar-collapsed .main-content { margin-left: var(--sidebar-collapsed-width); }

        .header-section { margin-bottom: 32px; }
        .header-section h1 { font-size: 2.2rem; font-weight: 800; color: var(--text-main); letter-spacing: -0.02em; }
        .header-section p { color: var(--text-muted); font-size: 1.05rem; font-weight: 500; margin-top: 4px; }

        /* HERO SECTION */
        .hero-banner {
            position: relative; 
            background: linear-gradient(135deg, rgba(66, 32, 6, 0.85) 0%, rgba(245, 158, 11, 0.8) 100%), 
                        url('https://thumbs.dreamstime.com/b/two-teenage-friends-students-sitting-grass-laptop-backyard-guy-girl-years-old-study-together-friendship-youth-256790696.jpg') center/cover no-repeat;
            color: white; padding: 60px 40px; border-radius: 28px; margin-bottom: 40px; box-shadow: var(--shadow-lg); overflow: hidden; display: flex; flex-direction: column; align-items: center; text-align: center;
        }
        
        .hero-banner::before {
            content: "\f005"; /* FontAwesome Star */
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

        /* SEARCH & TABS */
        .controls-container { display: flex; flex-direction: column; align-items: center; gap: 20px; margin-bottom: 40px; }
        .search-bar { width: 100%; max-width: 600px; padding: 14px 22px; border: 1.5px solid var(--border); border-radius: 16px; background: #fff; font-family: inherit; font-size: 0.9rem; outline: none; transition: 0.3s; }
        .search-bar:focus { border-color: var(--primary); box-shadow: 0 0 0 5px var(--primary-light); }
        
        .tab-nav { display: flex; gap: 10px; background: #fff; padding: 8px; border-radius: 20px; border: 1px solid var(--border); box-shadow: var(--shadow-sm); flex-wrap: wrap; justify-content: center;}
        .tab-btn { padding: 12px 28px; border: none; border-radius: 14px; font-weight: 800; cursor: pointer; font-size: 0.9rem; color: var(--text-muted); background: transparent; transition: 0.2s;}
        .tab-btn.active { background: var(--primary-light); color: var(--primary-dark); box-shadow: 0 4px 12px rgba(245, 158, 11, 0.15); }
        .tab-btn:hover:not(.active) { color: var(--text-main); }

        /* BENTO CARDS */
        .grid-layout { display: grid; grid-template-columns: repeat(auto-fill, minmax(350px, 1fr)); gap: 30px; }
        .bento-card { background: #fff; border: 1px solid var(--border); border-radius: 28px; padding: 35px 25px; display: flex; flex-direction: column; align-items: center; text-align: center; position: relative; overflow: hidden; transition: 0.4s; box-shadow: var(--shadow-sm);}
        .bento-card:hover { transform: translateY(-8px); box-shadow: var(--shadow-hover); border-color: var(--primary-light); }
        .bento-card::before { content: ''; position: absolute; top: 0; left: 0; width: 100%; height: 5px; background: var(--primary); opacity: 0.8; transition: 0.3s;}
        .bento-card:hover::before { height: 8px; opacity: 1; }
        
        .bento-card.success-border::before { background: var(--success); }

        .firework-canvas { position: absolute; top: 0; left: 0; width: 100%; height: 100%; pointer-events: none; z-index: 0; }

        .avatar { width: 90px; height: 90px; border-radius: 50%; object-fit: cover; margin-bottom: 15px; border: 4px solid #fff; box-shadow: 0 8px 20px rgba(0,0,0,0.1); z-index: 1; }
        .prog-tag { font-size: 0.7rem; font-weight: 800; color: var(--primary-dark); background: var(--primary-light); padding: 5px 12px; border-radius: 100px; margin-bottom: 12px; text-transform: uppercase; z-index: 1; }
        .subject-badge { background: var(--text-main); color: #fff; padding: 6px 16px; border-radius: 100px; font-size: 0.7rem; font-weight: 800; text-transform: uppercase; margin-bottom: 20px; z-index: 1; }
        
        .card-meta { width: 100%; background: var(--background); border-radius: 16px; padding: 15px; margin-bottom: 20px; border: 1px dashed var(--border); z-index: 1; }
        .meta-line { font-size: 0.8rem; font-weight: 700; color: var(--text-muted); display: flex; align-items: center; justify-content: center; gap: 8px; margin-bottom: 4px; }
        .meta-line i { color: var(--primary-dark); }

        .mini-metrics { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; width: 100%; margin-bottom: 20px; z-index: 1; }
        .mini-box { padding: 12px; border-radius: 16px; border: 2px solid transparent; text-align: center; }
        .mini-label { display: block; font-size: 0.6rem; font-weight: 800; text-transform: uppercase; margin-bottom: 4px; }
        .mini-val { font-size: 1.2rem; font-weight: 800; }

        .card-comment { font-size: 0.85rem; color: #475569; font-style: italic; background: #fff; padding: 18px; border-radius: 18px; border: 1px solid var(--border); width: 100%; margin-top: 10px; z-index: 1; line-height: 1.6; }
        
        .btn-rate { width: 100%; padding: 16px; background: var(--text-main); color: #fff; border: none; border-radius: 16px; font-weight: 800; cursor: pointer; margin-top: auto; font-size: 0.95rem; z-index: 1; transition: 0.3s;}
        .btn-rate:hover { background: var(--primary); transform: translateY(-2px); box-shadow: 0 8px 15px rgba(245, 158, 11, 0.25);}

        /* MODAL */
        .modal { display:none; position:fixed; z-index:2000; left:0; top:0; width:100%; height:100%; background:rgba(15, 23, 42, 0.85); backdrop-filter: blur(8px); }
        .modal-content { background: white; width: 95%; max-width: 550px; margin: 5vh auto; border-radius: 32px; padding: 45px; animation: modalPop 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275); position: relative; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.5);}
        @keyframes modalPop { from { transform: scale(0.8); opacity: 0; } to { transform: scale(1); opacity: 1; } }
        .form-grid { display:grid; grid-template-columns: 1fr 1fr; gap:20px; margin-bottom:25px; }
        .form-group label { display:block; font-size:0.75rem; font-weight:800; margin-bottom:8px; color:var(--text-muted); text-transform:uppercase; }
        .form-group select, .form-group textarea { width:100%; padding:14px; border:1.5px solid var(--border); border-radius: 12px; font-family: inherit; font-size: 0.9rem; outline: none; background: var(--background); font-weight: 600; transition: 0.2s;}
        .form-group select:focus, .form-group textarea:focus { border-color: var(--primary); background: #fff; box-shadow: 0 0 0 4px var(--primary-light);}
    </style>
</head>
<body>

<?php if(isset($_GET['success'])): ?>
    <div class="alert-toast" id="autoAlert">
        <i class="fa-solid fa-check"></i><span>Evaluation submitted successfully!</span>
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
            <a href="tutee_my_schedule.php" class="nav-item"><i class="fa-solid fa-calendar-check"></i> <span>My Learning</span></a>
            <a href="tutee_requests.php" class="nav-item"><i class="fa-solid fa-envelope"></i> <span>Requests</span></a>
            <a href="tutee_evaluation.php" class="nav-item active"><i class="fa-solid fa-star"></i> <span>Evaluation</span></a>
        </nav>
        <div class="nav-footer">
            <a href="tutee_profile.php" class="nav-item"><i class="fa-solid fa-user-circle"></i> <span>Profile Settings</span></a>
            <a href="../auth/logout.php" class="nav-item" style="color: #713f12;"><i class="fa-solid fa-door-open"></i> <span>Logout</span></a>
        </div>

    </aside>

    <main class="main-content">
        <div class="header-section">
            <h1>Evaluation Center</h1>
            <p>Provide feedback on your learning experience and review performance assessments.</p>
        </div>

        <section class="hero-banner">
            <div class="hero-icon"><i class="fa-solid fa-star-half-stroke"></i></div>
            <h2>Performance & Insights</h2>
            <p>Assess your tutors' effectiveness and review your own academic progression feedback to ensure high-quality peer mentoring.</p>
        </section>

        <div class="controls-container">
            <div class="search-container" style="position: relative; width: 100%; max-width: 600px;">
                <i class="fa-solid fa-magnifying-glass" style="position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: var(--primary); font-size: 1rem;"></i>
                <input type="text" class="search-bar" id="globalSearch" placeholder="Search by name, program, or subject across all tabs..." onkeyup="filterEvaluations()" style="padding-left: 45px;">
            </div>
            
            <div class="tab-nav">
                <button class="tab-btn active" onclick="switchTab('pending', this)">Pending (<?php echo count($pending_evals); ?>)</button>
                <button class="tab-btn" onclick="switchTab('tutee-assessments', this)">Tutor Assessments</button>
                <button class="tab-btn" onclick="switchTab('my-performance', this)">My Performance</button>
            </div>
        </div>

        <div id="pending" class="tab-content">
            <?php if (empty($pending_evals)): ?>
                <div style="text-align:center; padding:100px 20px; background:#fff; border-radius:32px; border:2px dashed var(--border);">
                    <i class="fa-solid fa-circle-check" style="font-size:4rem; color:var(--success); margin-bottom:20px; opacity:0.2;"></i>
                    <h3 style="font-weight: 800; font-size: 1.5rem; color: var(--text-main);">All Caught Up!</h3>
                    <p style="color: var(--text-muted); font-size: 1rem;">You have no pending tutor evaluations.</p>
                </div>
            <?php else: ?>
                <div class="grid-layout">
                    <?php foreach ($pending_evals as $p): ?>
                        <div class="bento-card eval-card">
                            <img src="<?php echo !empty($p['profile_image']) ? "../uploads/profile/".$p['profile_image'] : "../assets/default_profile.png"; ?>" class="avatar">
                            <div class="subject-badge"><?php echo htmlspecialchars($p['subject']); ?></div>
                            <div style="font-weight:800; font-size:1.2rem; margin-bottom:15px; color: var(--text-main);"><?php echo htmlspecialchars($p['full_name']); ?></div>
                            <div class="card-meta">
                                <div class="meta-line"><i class="fa-regular fa-calendar"></i> <?php echo date("D, d M Y", strtotime($p['date'])); ?></div>
                                <div class="meta-line"><i class="fa-regular fa-clock"></i> <?php echo date("h:i A", strtotime($p['start']))." - ".date("h:i A", strtotime($p['end'])); ?></div>
                            </div>
                            <button class="btn-rate" onclick="openEvalModal(<?php echo $p['sid'].','.$p['tid']; ?>, '<?php echo addslashes($p['full_name']); ?>')">Rate Tutor</button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div id="tutee-assessments" class="tab-content" style="display:none;">
            <?php if (empty($tutorAssessments)): ?>
                <div style="text-align:center; padding:100px 20px; background:#fff; border-radius:32px; border:2px dashed var(--border);">
                    <i class="fa-regular fa-star" style="font-size:4rem; color:var(--primary); margin-bottom:20px; opacity:0.2;"></i>
                    <h3 style="font-weight: 800; font-size: 1.5rem; color: var(--text-main);">No Ratings Yet</h3>
                    <p style="color: var(--text-muted); font-size: 1rem;">Complete more sessions and evaluate your tutors to see history here.</p>
                </div>
            <?php else: ?>
                <div class="grid-layout">
                    <?php foreach ($tutorAssessments as $h): ?>
                        <div class="bento-card eval-card">
                            <img src="<?php echo !empty($h['timg']) ? "../uploads/profile/".$h['timg'] : "../assets/default_profile.png"; ?>" class="avatar">
                            <div class="subject-badge" style="background:var(--primary-light); color:var(--primary-dark); border:none;"><?php echo htmlspecialchars($h['sub']); ?></div>
                            <div style="font-weight:800; font-size:1.1rem; margin-bottom:15px; color: var(--text-main);"><?php echo htmlspecialchars($h['tname']); ?></div>
                            
                            <div class="mini-metrics">
                                <?php 
                                $m=array('Punc'=>$h['p'],'Help'=>$h['h'],'Know'=>$h['k'],'Prep'=>$h['pr']); 
                                foreach($m as $k=>$v): 
                                    $c=getScoreColors($v); 
                                ?>
                                    <div class="mini-box" style="background:<?php echo $c['bg']; ?>; border:1px solid <?php echo $c['border']; ?>;">
                                        <span class="mini-label" style="color:<?php echo $c['text']; ?>;"><?php echo $k; ?></span>
                                        <span class="mini-val" style="color:<?php echo $c['text']; ?>;"><?php echo $v; ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="card-meta">
                                <div class="meta-line"><i class="fa-regular fa-calendar"></i> <?php echo date("D, d M Y", strtotime($h['date'])); ?></div>
                                <div class="meta-line"><i class="fa-regular fa-clock"></i> <?php echo date("h:i A", strtotime($h['start']))." - ".date("h:i A", strtotime($h['end'])); ?></div>
                            </div>
                            <?php if(!empty($h['c'])): ?><div class="card-comment">"<?php echo htmlspecialchars($h['c']); ?>"</div><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div id="my-performance" class="tab-content" style="display:none;">
            <?php if (empty($myPerformance)): ?>
                <div style="text-align:center; padding:100px 20px; background:#fff; border-radius:32px; border:2px dashed var(--border);">
                    <i class="fa-solid fa-list-check" style="font-size:4rem; color:var(--success); margin-bottom:20px; opacity:0.2;"></i>
                    <h3 style="font-weight: 800; font-size: 1.5rem; color: var(--text-main);">No Performance Data Yet</h3>
                    <p style="color: var(--text-muted); font-size: 1rem;">Tutors will evaluate your performance after sessions are completed.</p>
                </div>
            <?php else: ?>
                <div class="grid-layout">
                    <?php foreach ($myPerformance as $r): 
                        $avg = ($r['p'] + $r['ra'] + $r['rq'] + $r['ri'] + $r['ru']) / 5;
                    ?>
                        <div class="bento-card eval-card success-border">
                            <?php if($avg >= 4.8): ?><canvas class="firework-canvas"></canvas><div style="position:absolute; top:20px; left:20px; color:#f59e0b; font-size:1.5rem; z-index:2;"><i class="fa-solid fa-crown"></i></div><?php endif; ?>
                            
                            <img src="<?php echo !empty($r['rtimg']) ? "../uploads/profile/".$r['rtimg'] : "../assets/default_profile.png"; ?>" class="avatar">
                            <div class="subject-badge" style="background:#f0fdf4; color:#10b981; border:none;"><?php echo htmlspecialchars($r['sub']); ?></div>
                            
                            <div style="font-weight:800; font-size:1.1rem; margin-bottom:15px; color: var(--text-main);"><?php echo htmlspecialchars($r['rtname']); ?></div>
                            
                            <div class="mini-metrics">
                                <?php 
                                $m=array('Punc'=>$r['p'],'Attn'=>$r['ra'],'Qsts'=>$r['rq'],'Undr'=>$r['ru']); 
                                foreach($m as $k=>$v): 
                                    $c=getScoreColors($v); 
                                ?>
                                    <div class="mini-box" style="background:<?php echo $c['bg']; ?>; border:1px solid <?php echo $c['border']; ?>;">
                                        <span class="mini-label" style="color:<?php echo $c['text']; ?>;"><?php echo $k; ?></span>
                                        <span class="mini-val" style="color:<?php echo $c['text']; ?>;"><?php echo $v; ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="card-meta">
                                <div class="meta-line"><i class="fa-regular fa-calendar"></i> <?php echo date("D, d M Y", strtotime($r['date'])); ?></div>
                                <div class="meta-line"><i class="fa-regular fa-clock"></i> <?php echo date("h:i A", strtotime($r['start']))." - ".date("h:i A", strtotime($r['end'])); ?></div>
                            </div>
                            
                            <?php if(!empty($r['rc'])): ?><div class="card-comment" style="background:#f0fdf4; border-color:#d1fae5;">"<?php echo htmlspecialchars($r['rc']); ?>"</div><?php endif; ?>
                            <div style="font-size:0.65rem; color:var(--text-muted); margin-top:15px; font-weight:800; text-transform:uppercase;">Evaluated By <?php echo htmlspecialchars($r['rtname']); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>
</div>

<div id="evalModal" class="modal">
    <div class="modal-content">
        <h3 id="modalTitle" style="font-weight:800; font-size:1.8rem; margin-bottom:8px; color: var(--text-main);">Evaluate Tutor</h3>
        <p style="color:var(--text-muted); font-size:0.85rem; margin-bottom:25px; font-weight: 500;">Rate the tutor based on today's session performance.</p>
        <form method="POST">
            <input type="hidden" name="session_id" id="modal_sid">
            <input type="hidden" name="tutor_id" id="modal_tid">
            <div class="form-grid">
                <div class="form-group">
                    <label>Punctuality</label>
                    <select name="punctuality">
                        <?php for($i=5;$i>=1;$i--) echo "<option value='$i'>$i Stars</option>"; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Helpfulness</label>
                    <select name="helpfulness">
                        <?php for($i=5;$i>=1;$i--) echo "<option value='$i'>$i Stars</option>"; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Knowledge</label>
                    <select name="knowledge">
                        <?php for($i=5;$i>=1;$i--) echo "<option value='$i'>$i Stars</option>"; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Preparation</label>
                    <select name="preparation">
                        <?php for($i=5;$i>=1;$i--) echo "<option value='$i'>$i Stars</option>"; ?>
                    </select>
                </div>
            </div>
            <div class="form-group" style="margin-top:10px;">
                <label>Comments</label>
                <textarea name="comments" rows="3" placeholder="Additional feedback..."></textarea>
            </div>
            <div style="display:flex; gap:15px; margin-top:35px;">
                <button type="button" class="btn-rate" style="background:#f1f5f9; color:#0f172a;" onclick="closeModal()">Cancel</button>
                <button type="submit" name="submit_evaluation" class="btn-rate" style="background:var(--primary); color:white;">Submit Rating</button>
            </div>
        </form>
    </div>
</div>

<script>
window.onload = () => { 
    if(document.getElementById('autoAlert')) setTimeout(()=>document.getElementById('autoAlert').remove(), 4500); 
    // Init fireworks if the default tab has them
    initFireworks();
};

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

function switchTab(id, btn) {
    document.querySelectorAll('.tab-content').forEach(function(t) { t.style.display = 'none'; });
    document.querySelectorAll('.tab-btn').forEach(function(b) { b.classList.remove('active'); });
    document.getElementById(id).style.display = 'block';
    btn.classList.add('active');
    
    if(id === 'my-performance' || id === 'reviews') setTimeout(initFireworks, 100);
}

function filterEvaluations() {
    let query = document.getElementById('globalSearch').value.toLowerCase();
    document.querySelectorAll('.eval-card').forEach(card => {
        let text = card.innerText.toLowerCase();
        card.style.display = text.includes(query) ? "" : "none";
    });
}

function openEvalModal(sid, tid, name) {
    document.getElementById('modal_sid').value = sid;
    document.getElementById('modal_tid').value = tid;
    document.getElementById('modalTitle').innerText = "Evaluate " + name;
    document.getElementById('evalModal').style.display = 'block';
}

function closeModal() { 
    document.getElementById('evalModal').style.display = 'none'; 
}

window.onclick = function(e) { 
    if(e.target.className == 'modal') closeModal(); 
}

/* LEGIT GOLDEN FIREWORKS LOGIC */
function initFireworks() {
    const canvases = document.querySelectorAll('.firework-canvas');
    canvases.forEach(canvas => {
        const ctx = canvas.getContext('2d');
        let width, height;
        let particles = [];
        let rocket = null;

        function resize() {
            width = canvas.width = canvas.parentElement.offsetWidth;
            height = canvas.height = canvas.parentElement.offsetHeight;
        }
        resize();

        class Particle {
            constructor(x, y, color, speed, angle) {
                this.x = x; this.y = y;
                this.color = color;
                this.velocity = { x: Math.cos(angle) * speed, y: Math.sin(angle) * speed };
                this.friction = 0.95;
                this.gravity = 0.12;
                this.life = 1;
                this.decay = Math.random() * 0.01 + 0.008;
            }
            draw() {
                ctx.save();
                ctx.globalAlpha = this.life;
                ctx.beginPath();
                ctx.arc(this.x, this.y, Math.random() * 2 + 1, 0, Math.PI * 2);
                ctx.fillStyle = this.color;
                ctx.shadowBlur = 15;
                ctx.shadowColor = "gold";
                ctx.fill();
                ctx.restore();
            }
            update() {
                this.velocity.x *= this.friction;
                this.velocity.y *= this.friction;
                this.velocity.y += this.gravity;
                this.x += this.velocity.x;
                this.y += this.velocity.y;
                this.life -= this.decay;
            }
        }

        function launchRocket() {
            rocket = { 
                x: width / 2, 
                y: height, 
                vy: -Math.random() * 3 - 6, 
                exploded: false 
            };
        }

        function createExplosion(x, y) {
            for (let i = 0; i < 80; i++) {
                const speed = Math.random() * 7 + 2;
                const angle = Math.random() * Math.PI * 2;
                const goldColors = ["#FFD700", "#FFF8DC", "#FFDF00", "#DBAC34", "#E5B80B"];
                const color = goldColors[Math.floor(Math.random() * goldColors.length)];
                particles.push(new Particle(x, y, color, speed, angle));
            }
        }

        function animate() {
            ctx.clearRect(0, 0, width, height);
            
            // Rocket Logic
            if (!rocket && particles.length === 0) launchRocket();

            if (rocket && !rocket.exploded) {
                rocket.y += rocket.vy;
                ctx.fillStyle = "#FFD700";
                ctx.shadowBlur = 10;
                ctx.shadowColor = "white";
                ctx.beginPath();
                ctx.arc(rocket.x, rocket.y, 2.5, 0, 7);
                ctx.fill();
                
                // Apex check
                if (rocket.y < height * 0.35) {
                    rocket.exploded = true;
                    createExplosion(rocket.x, rocket.y);
                    rocket = null;
                }
            }

            // Particle Logic
            particles.forEach((p, i) => {
                p.update();
                p.draw();
                if (p.life <= 0) particles.splice(i, 1);
            });

            requestAnimationFrame(animate);
        }
        animate();
    });
}
</script>
</body>
</html>