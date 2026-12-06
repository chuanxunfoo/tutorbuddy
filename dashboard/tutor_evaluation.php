<?php
session_start();
include("../config/db.php");

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'tutor') {
    header("Location: ../auth/login.php");
    exit();
}

$tutor_id = (int)$_SESSION['user_id'];
$message = "";

/* --- Handle Evaluation Submission --- */
if(isset($_POST['submit_evaluation'])){
    $sid = (int)$_POST['session_id'];
    $uid = (int)$_POST['tutee_id'];
    $p = (int)$_POST['punctuality'];
    $a = (int)$_POST['attentiveness'];
    $q = (int)$_POST['questions'];
    $i = (int)$_POST['interest'];
    $u = (int)$_POST['understanding'];
    $c = trim($_POST['comments']);

    $ins = $conn->prepare("INSERT INTO tutee_evaluations (session_id, tutor_id, tutee_id, punctuality, attentiveness, questions, interest, understanding, comments, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
    $ins->bind_param("iiiiiiiis", $sid, $tutor_id, $uid, $p, $a, $q, $i, $u, $c);
    if($ins->execute()){ 
        $message = "Evaluation submitted successfully!"; 
    }
    $ins->close();
}

/* =========================
   DATA FETCHING
========================= */
// 1. Pending (Added: Program & Timing)
$pending_evals = array();
$stmt_p = $conn->prepare("
    SELECT ts.session_id, ts.subject, ts.session_date, ts.start_time, ts.end_time, u.user_id, u.full_name, u.profile_image, u.program 
    FROM tutor_sessions ts 
    JOIN users u ON ts.tutee_id = u.user_id 
    LEFT JOIN tutee_evaluations e ON ts.session_id = e.session_id 
    WHERE ts.tutor_id = ? AND ts.status = 'completed' AND IFNULL(ts.attendance_status, 'present') = 'present' AND e.evaluation_id IS NULL 
    ORDER BY ts.session_date DESC
");
$stmt_p->bind_param("i", $tutor_id);
$stmt_p->execute();
$stmt_p->bind_result($psid, $psub, $pdate, $pstart, $pend, $puid, $pname, $pimg, $pprog);
while ($stmt_p->fetch()) { 
    $pending_evals[] = array('sid'=>$psid, 'sub'=>$psub, 'date'=>$pdate, 'start'=>$pstart, 'end'=>$pend, 'uid'=>$puid, 'name'=>$pname, 'img'=>$pimg, 'prog'=>$pprog); 
}
$stmt_p->close();

// 2. My Ratings (From Tutees)
$my_reviews = array();
$stmt_r = $conn->prepare("SELECT te.punctuality, te.helpfulness, te.knowledge, te.preparation, te.comments, u.full_name, u.profile_image, u.program, ts.subject, ts.session_date, ts.start_time, ts.end_time FROM tutor_evaluations te JOIN users u ON te.tutee_id = u.user_id JOIN tutor_sessions ts ON te.session_id = ts.session_id WHERE te.tutor_id = ? ORDER BY ts.session_date DESC");
$stmt_r->bind_param("i", $tutor_id);
$stmt_r->execute();
$stmt_r->bind_result($rp, $rh, $rk, $rpr, $rc, $rtn, $rti, $rtp, $rs, $rd, $rst, $ret);
while ($stmt_r->fetch()) { 
    $avg = ($rp + $rh + $rk + $rpr) / 4;
    $my_reviews[] = array('p'=>$rp, 'h'=>$rh, 'k'=>$rk, 'pr'=>$rpr, 'comm'=>$rc, 'name'=>$rtn, 'img'=>$rti, 'prog'=>$rtp, 'sub'=>$rs, 'date'=>$rd, 'start'=>$rst, 'end'=>$ret, 'avg' => $avg); 
}
$stmt_r->close();

// 3. Students I Rated (By Tutor)
$my_assessments = array();
$stmt_a = $conn->prepare("SELECT e.punctuality, e.attentiveness, e.questions, e.interest, e.understanding, e.comments, u.full_name, u.profile_image, u.program, ts.subject, ts.session_date, ts.start_time, ts.end_time FROM tutee_evaluations e JOIN users u ON e.tutee_id = u.user_id JOIN tutor_sessions ts ON e.session_id = ts.session_id WHERE e.tutor_id = ? ORDER BY ts.session_date DESC");
$stmt_a->bind_param("i", $tutor_id);
$stmt_a->execute();
$stmt_a->bind_result($ap, $aa, $aq, $ai, $au, $ac, $afn, $afi, $afp, $asub, $adate, $ast, $aet);
while ($stmt_a->fetch()) { 
    $my_assessments[] = array('p'=>$ap, 'a'=>$aa, 'q'=>$aq, 'i'=>$ai, 'u'=>$au, 'comm'=>$ac, 'name'=>$afn, 'img'=>$afi, 'prog'=>$afp, 'sub'=>$asub, 'date'=>$adate, 'start'=>$ast, 'end'=>$aet); 
}
$stmt_a->close();

function getScoreColors($s) {
    if ($s <= 2) return array('text' => '#ef4444', 'bg' => '#fee2e2', 'border' => '#fecaca'); 
    if ($s <= 3) return array('text' => '#f59e0b', 'bg' => '#fffbeb', 'border' => '#fde68a'); 
    return array('text' => '#10b981', 'bg' => '#ecfdf5', 'border' => '#d1fae5'); 
}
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
            --primary: #0062ff; --primary-light: #e5f0ff; --primary-dark: #004acc;
            --surface: #ffffff; --background: #f4f7f9; --text-main: #0f172a;
            --text-muted: #64748b; --border: #e2e8f0;
            --sidebar-bg: linear-gradient(180deg, #0a192f 0%, #002b5e 100%);
            --sidebar-width: 280px; --sidebar-collapsed-width: 88px;
            --shadow-lg: 0 10px 25px -3px rgba(0,0,0,0.05);
            --success: #16a34a;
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
        .nav-item { display: flex; align-items: center; gap: 14px; padding: 14px 16px; color: #94a3b8; text-decoration: none; border-radius: 14px; font-size: 0.9rem; font-weight: 600; margin-bottom: 6px; }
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

        /* FIXED CSS FOR BACKGROUND IMAGE */
        .hero-banner {
            position: relative; 
            background-image: linear-gradient(135deg, rgba(10, 25, 47, 0.85) 0%, rgba(0, 98, 255, 0.75) 100%), 
                              url('https://images.unsplash.com/photo-1522071820081-009f0129c71c?auto=format&fit=crop&w=2000&q=80');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            
            color: white; padding: 60px 40px; border-radius: 28px; margin-bottom: 40px; box-shadow: var(--shadow-lg); overflow: hidden; 
            display: flex; flex-direction: column; align-items: center; text-align: center;
        }
        .hero-icon { width: 60px; height: 60px; background: rgba(255, 255, 255, 0.2); backdrop-filter: blur(10px); border: 1px solid rgba(255,255,255,0.4); border-radius: 18px; display: flex; align-items: center; justify-content: center; font-size: 1.8rem; color: #fff; margin-bottom: 20px; z-index: 1; }
        .hero-banner h2 { font-size: 1.8rem; font-weight: 800; margin-bottom: 12px; letter-spacing: -0.01em; position: relative; z-index: 1;}
        .hero-banner p { color: #e2e8f0; font-size: 1.05rem; font-weight: 500; max-width: 600px; margin: 0 auto; line-height: 1.6; position: relative; z-index: 1;}

        /* TOAST ALERT */
        .alert-toast { position: fixed; top: 30px; right: 30px; z-index: 9999; background: var(--success); color: white; padding: 16px 24px; border-radius: 16px; box-shadow: 0 10px 25px rgba(22, 163, 74, 0.3); display: flex; align-items: center; gap: 14px; font-weight: 700; animation: slideInRight 0.5s forwards, fadeOut 0.5s ease-in 4.5s forwards; }
        @keyframes slideInRight { from { transform: translateX(120%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        @keyframes fadeOut { from { opacity: 1; transform: translateY(0); } to { opacity: 0; transform: translateY(-20px); visibility: hidden; } }

        /* SEARCH & TABS */
        .controls-container { display: flex; flex-direction: column; align-items: center; gap: 20px; margin-bottom: 40px; }
        .search-bar { width: 100%; max-width: 600px; padding: 14px 22px; border: 1.5px solid var(--border); border-radius: 16px; background: #fff; font-family: inherit; font-size: 0.9rem; outline: none; transition: 0.3s; }
        .search-bar:focus { border-color: var(--primary); box-shadow: 0 0 0 5px var(--primary-light); }
        .tab-nav { display: flex; gap: 10px; background: #fff; padding: 8px; border-radius: 20px; border: 1px solid var(--border); box-shadow: var(--shadow-lg); }
        .tab-btn { padding: 12px 28px; border: none; border-radius: 14px; font-weight: 800; cursor: pointer; font-size: 0.9rem; color: var(--text-muted); background: transparent; }
        .tab-btn.active { background: var(--primary); color: #fff; box-shadow: 0 8px 15px rgba(0, 98, 255, 0.2); }

        /* BENTO CARDS */
        .grid-layout { display: grid; grid-template-columns: repeat(auto-fill, minmax(350px, 1fr)); gap: 30px; }
        .bento-card { background: #fff; border: 1px solid var(--border); border-radius: 28px; padding: 35px 25px; display: flex; flex-direction: column; align-items: center; text-align: center; position: relative; overflow: hidden; transition: 0.4s; }
        .bento-card:hover { transform: translateY(-8px); box-shadow: 0 20px 40px rgba(0,0,0,0.05); border-color: var(--primary-light); }
        .firework-canvas { position: absolute; top: 0; left: 0; width: 100%; height: 100%; pointer-events: none; z-index: 0; }

        .avatar { width: 90px; height: 90px; border-radius: 50%; object-fit: cover; margin-bottom: 15px; border: 4px solid #fff; box-shadow: 0 8px 20px rgba(0,0,0,0.1); z-index: 1; }
        .prog-tag { font-size: 0.7rem; font-weight: 800; color: var(--primary-dark); background: var(--primary-light); padding: 5px 12px; border-radius: 100px; margin-bottom: 12px; text-transform: uppercase; z-index: 1; }
        .subject-badge { background: #0f172a; color: #fff; padding: 6px 16px; border-radius: 100px; font-size: 0.7rem; font-weight: 800; text-transform: uppercase; margin-bottom: 20px; z-index: 1; }
        
        .card-meta { width: 100%; background: var(--background); border-radius: 16px; padding: 15px; margin-bottom: 20px; border: 1px dashed var(--border); z-index: 1; }
        .meta-line { font-size: 0.8rem; font-weight: 700; color: var(--text-muted); display: flex; align-items: center; justify-content: center; gap: 8px; margin-bottom: 4px; }

        .mini-metrics { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; width: 100%; margin-bottom: 20px; z-index: 1; }
        .mini-box { padding: 12px; border-radius: 16px; border: 2px solid transparent; text-align: center; }
        .mini-label { display: block; font-size: 0.6rem; font-weight: 800; text-transform: uppercase; margin-bottom: 4px; }
        .mini-val { font-size: 1.2rem; font-weight: 800; }

        .card-comment { font-size: 0.85rem; color: #475569; font-style: italic; background: #fff; padding: 18px; border-radius: 18px; border: 1px solid var(--border); width: 100%; margin-top: 10px; z-index: 1; line-height: 1.6; }
        .btn-rate { width: 100%; padding: 16px; background: var(--text-main); color: #fff; border: none; border-radius: 16px; font-weight: 800; cursor: pointer; margin-top: auto; font-size: 0.95rem; z-index: 1; transition: 0.2s;}
        .btn-rate:hover { background: #000; transform: scale(1.02); }

        /* MODAL */
        .modal { display:none; position:fixed; z-index:2000; left:0; top:0; width:100%; height:100%; background:rgba(10, 25, 47, 0.85); backdrop-filter: blur(10px); }
        .modal-content { background: white; width: 95%; max-width: 550px; margin: 5vh auto; border-radius: 32px; padding: 45px; animation: modalPop 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275); position: relative;}
        @keyframes modalPop { from { transform: scale(0.8); opacity: 0; } to { transform: scale(1); opacity: 1; } }
        .form-grid { display:grid; grid-template-columns: 1fr 1fr; gap:20px; margin-bottom:25px; }
        .form-group label { display:block; font-size:0.75rem; font-weight:800; margin-bottom:8px; color:var(--text-muted); text-transform:uppercase; }
        .form-group select, .form-group textarea { width:100%; padding:14px; border:1.5px solid var(--border); border-radius: 12px; font-family: inherit; font-size: 0.9rem; outline: none; background: var(--background); font-weight: 600; }
        .form-group select:focus, .form-group textarea:focus { border-color: var(--primary); background: #fff;}
    </style>
</head>
<body>

<?php if($message): ?>
    <div class="alert-toast" id="autoAlert">
        <i class="fa-solid fa-check"></i><span><?php echo $message; ?></span>
    </div>
<?php endif; ?>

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
            <a href="tutor_my_schedule.php" class="nav-item"><i class="fa-solid fa-calendar-check"></i> <span>My Schedule</span></a>
            <a href="tutor_requests.php" class="nav-item"><i class="fa-solid fa-message"></i> <span>Requests</span></a>
            <a href="tutor_evaluation.php" class="nav-item active"><i class="fa-solid fa-star"></i> <span>Evaluation</span></a>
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
            <h1>Evaluation Center</h1>
            <p>Maintain academic excellence through constructive feedback and performance tracking.</p>
        </div>

        <section class="hero-banner">
            <div class="hero-icon"><i class="fa-solid fa-award"></i></div>
            <h2>Performance & Insights</h2>
            <p>Assess your students' engagement and review your own session ratings to ensure high-quality peer mentoring.</p>
        </section>

        <div class="controls-container">
            <input type="text" class="search-bar" id="globalSearch" placeholder="Search by student name, program, or subject across all tabs..." onkeyup="filterEvaluations()">
            <div class="tab-nav">
                <button class="tab-btn active" onclick="switchTab('pending', this)">Pending (<?php echo count($pending_evals); ?>)</button>
                <button class="tab-btn" onclick="switchTab('assessments', this)">Students I Rated</button>
                <button class="tab-btn" onclick="switchTab('reviews', this)">My Ratings</button>
            </div>
        </div>

        <div id="pending" class="tab-content">
            <?php if (empty($pending_evals)): ?>
                <div style="text-align:center; padding:100px 20px; background:#fff; border-radius:32px; border:2px dashed var(--border);">
                    <i class="fa-solid fa-circle-check" style="font-size:4rem; color:var(--primary); margin-bottom:20px; opacity:0.2;"></i>
                    <h3 style="font-weight: 800; font-size: 1.5rem; color: var(--text-main);">All Caught Up!</h3>
                    <p style="color: var(--text-muted); font-size: 1rem;">You have no pending student assessments.</p>
                </div>
            <?php else: ?>
                <div class="grid-layout">
                    <?php foreach ($pending_evals as $p): ?>
                        <div class="bento-card eval-card">
                            <img src="<?php echo !empty($p['img']) ? "../uploads/profile/".$p['img'] : "../assets/default_profile.png"; ?>" class="avatar">
                            <span class="prog-tag"><?php echo htmlspecialchars($p['prog']); ?></span>
                            <div class="subject-badge"><?php echo htmlspecialchars($p['sub']); ?></div>
                            <div style="font-weight:800; font-size:1.2rem; margin-bottom:15px; color:var(--text-main);"><?php echo htmlspecialchars($p['name']); ?></div>
                            <div class="card-meta">
                                <div class="meta-line"><i class="fa-regular fa-calendar"></i> <?php echo date("D, d M Y", strtotime($p['date'])); ?></div>
                                <div class="meta-line"><i class="fa-regular fa-clock"></i> <?php echo date("h:i A", strtotime($p['start']))." - ".date("h:i A", strtotime($p['end'])); ?></div>
                            </div>
                            <button class="btn-rate" onclick="openEvalModal(<?php echo $p['sid']; ?>, <?php echo $p['uid']; ?>, '<?php echo addslashes(htmlspecialchars($p['name'])); ?>')">Rate Student</button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div id="reviews" class="tab-content" style="display:none;">
            <?php if (empty($my_reviews)): ?>
                <div style="text-align:center; padding:100px 20px; background:#fff; border-radius:32px; border:2px dashed var(--border);">
                    <i class="fa-regular fa-star" style="font-size:4rem; color:var(--primary); margin-bottom:20px; opacity:0.2;"></i>
                    <h3 style="font-weight: 800; font-size: 1.5rem; color: var(--text-main);">No Ratings Yet</h3>
                    <p style="color: var(--text-muted); font-size: 1rem;">Complete more sessions to start receiving feedback from your students.</p>
                </div>
            <?php else: ?>
                <div class="grid-layout">
                    <?php foreach ($my_reviews as $rev): ?>
                        <div class="bento-card eval-card">
                            <?php if($rev['avg'] >= 4.8): ?><canvas class="firework-canvas"></canvas><div style="position:absolute; top:20px; left:20px; color:#f59e0b; font-size:1.5rem; z-index:2;"><i class="fa-solid fa-crown"></i></div><?php endif; ?>
                            
                            <img src="<?php echo !empty($rev['img']) ? "../uploads/profile/".$rev['img'] : "../assets/default_profile.png"; ?>" class="avatar">
                            <span class="prog-tag"><?php echo htmlspecialchars($rev['prog']); ?></span>
                            <div class="subject-badge" style="background:#f0fdf4; color:#10b981;"><?php echo htmlspecialchars($rev['sub']); ?></div>
                            <div style="font-weight:800; font-size:1rem; margin-bottom:15px; color:var(--text-main);">Review from <?php echo htmlspecialchars($rev['name']); ?></div>
                            
                            <div class="mini-metrics">
                                <?php 
                                $m=array('Know'=>$rev['k'],'Help'=>$rev['h'],'Prep'=>$rev['pr'],'Punc'=>$rev['p']); 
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
                                <div class="meta-line"><i class="fa-regular fa-calendar"></i> <?php echo date("D, d M Y", strtotime($rev['date'])); ?></div>
                                <div class="meta-line"><i class="fa-regular fa-clock"></i> <?php echo date("h:i A", strtotime($rev['start']))." - ".date("h:i A", strtotime($rev['end'])); ?></div>
                            </div>
                            <?php if(!empty($rev['comm'])): ?><div class="card-comment">"<?php echo htmlspecialchars($rev['comm']); ?>"</div><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div id="assessments" class="tab-content" style="display:none;">
            <?php if (empty($my_assessments)): ?>
                <div style="text-align:center; padding:100px 20px; background:#fff; border-radius:32px; border:2px dashed var(--border);">
                    <i class="fa-solid fa-list-check" style="font-size:4rem; color:var(--primary); margin-bottom:20px; opacity:0.2;"></i>
                    <h3 style="font-weight: 800; font-size: 1.5rem; color: var(--text-main);">No Assessments Yet</h3>
                    <p style="color: var(--text-muted); font-size: 1rem;">You haven't submitted any feedback for your students.</p>
                </div>
            <?php else: ?>
                <div class="grid-layout">
                    <?php foreach ($my_assessments as $a): ?>
                        <div class="bento-card eval-card">
                            <img src="<?php echo !empty($a['img']) ? "../uploads/profile/".$a['img'] : "../assets/default_profile.png"; ?>" class="avatar">
                            <span class="prog-tag"><?php echo htmlspecialchars($a['prog']); ?></span>
                            <div class="subject-badge"><?php echo htmlspecialchars($a['sub']); ?></div>
                            <div style="font-weight:800; font-size:1.1rem; margin-bottom:15px; color:var(--text-main);"><?php echo htmlspecialchars($a['name']); ?></div>
                            
                            <div class="mini-metrics">
                                <?php 
                                $m=array('Attn'=>$a['a'],'Und'=>$a['u'],'Punc'=>$a['p'],'Int'=>$a['i']); 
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
                                <div class="meta-line"><i class="fa-regular fa-calendar"></i> <?php echo date("D, d M Y", strtotime($a['date'])); ?></div>
                                <div class="meta-line"><i class="fa-regular fa-clock"></i> <?php echo date("h:i A", strtotime($a['start']))." - ".date("h:i A", strtotime($a['end'])); ?></div>
                            </div>
                            <?php if(!empty($a['comm'])): ?><div class="card-comment">"<?php echo htmlspecialchars($a['comm']); ?>"</div><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>
</div>

<div id="evalModal" class="modal">
    <div class="modal-content">
        <h3 id="modalTitle" style="font-weight:800; font-size:1.8rem; margin-bottom:25px; color:var(--text-main);">Evaluate Student</h3>
        <form method="POST">
            <input type="hidden" name="session_id" id="modal_sid">
            <input type="hidden" name="tutee_id" id="modal_uid">
            
            <div class="form-grid">
                <div class="form-group">
                    <label>Punctuality</label>
                    <select name="punctuality">
                        <?php for($i=5; $i>=1; $i--): ?>
                            <option value="<?php echo $i; ?>"><?php echo $i; ?> Stars</option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Attentiveness</label>
                    <select name="attentiveness">
                        <?php for($i=5; $i>=1; $i--): ?>
                            <option value="<?php echo $i; ?>"><?php echo $i; ?> Stars</option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Engagement</label>
                    <select name="questions">
                        <?php for($i=5; $i>=1; $i--): ?>
                            <option value="<?php echo $i; ?>"><?php echo $i; ?> Stars</option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Interest</label>
                    <select name="interest">
                        <?php for($i=5; $i>=1; $i--): ?>
                            <option value="<?php echo $i; ?>"><?php echo $i; ?> Stars</option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="form-group" style="grid-column: span 2;">
                    <label>Understanding</label>
                    <select name="understanding">
                        <?php for($i=5; $i>=1; $i--): ?>
                            <option value="<?php echo $i; ?>"><?php echo $i; ?> Stars</option>
                        <?php endfor; ?>
                    </select>
                </div>
            </div>
            
            <div class="form-group">
                <label>Comments</label>
                <textarea name="comments" rows="3" placeholder="Session feedback..."></textarea>
            </div>
            
            <div style="display:flex; gap:15px; margin-top:35px;">
                <button type="button" class="btn-rate" style="background:#f1f5f9; color:#0f172a;" onclick="closeModal()">Cancel</button>
                <button type="submit" name="submit_evaluation" class="btn-rate" style="background:var(--primary);">Submit Rating</button>
            </div>
        </form>
    </div>
</div>

<script>
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    sidebar.classList.toggle('collapsed');
    document.getElementById('layout').classList.toggle('sidebar-collapsed');
}

function switchTab(id, btn) {
    document.querySelectorAll('.tab-content').forEach(t => t.style.display = 'none');
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    document.getElementById(id).style.display = 'block';
    btn.classList.add('active');
    
    // Relaunch fireworks if moving to My Ratings tab
    if(id === 'reviews') setTimeout(initFireworks, 100);
}

function filterEvaluations() {
    let query = document.getElementById('globalSearch').value.toLowerCase();
    document.querySelectorAll('.eval-card').forEach(card => {
        let text = card.innerText.toLowerCase();
        card.style.display = text.includes(query) ? "" : "none";
    });
}

function openEvalModal(sid, uid, name) {
    document.getElementById('modal_sid').value = sid;
    document.getElementById('modal_uid').value = uid;
    document.getElementById('modalTitle').innerText = "Evaluate " + name;
    document.getElementById('evalModal').style.display = 'block';
}

function closeModal() { 
    document.getElementById('evalModal').style.display = 'none'; 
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

window.onload = () => { 
    if(document.getElementById('autoAlert')) setTimeout(()=>document.getElementById('autoAlert').remove(), 5000); 
    initFireworks(); 
};
</script>
</body>
</html>