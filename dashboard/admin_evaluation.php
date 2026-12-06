<?php
session_start();
include("../config/db.php");

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

/* =========================
   FETCH FILTER DATA
========================= */
$tutors = array();
$tutees = array();

$resTutors = $conn->query("SELECT user_id, full_name FROM users WHERE role='tutor' ORDER BY full_name");
while ($r = $resTutors->fetch_assoc()) {
    $tutors[] = $r;
}

$resTutees = $conn->query("SELECT user_id, full_name FROM users WHERE role='tutee' ORDER BY full_name");
while ($r = $resTutees->fetch_assoc()) {
    $tutees[] = $r;
}

$selectedTutor = isset($_GET['tutor']) ? $_GET['tutor'] : 'all';
$selectedTutee = isset($_GET['tutee']) ? $_GET['tutee'] : 'all';

/* =========================
   HELPER FOR SCORE COLORS
========================= */
function getScoreColor($score) {
    if ($score === null || $score === '-') return "background:#f8fafc; color:#64748b; border-color:#e2e8f0;";
    if ($score >= 4) return "background:#dcfce7; color:#15803d; border-color:#bbf7d0;"; // Green
    if ($score >= 3) return "background:#fef9c3; color:#b45309; border-color:#fde047;"; // Yellow
    return "background:#fee2e2; color:#dc2626; border-color:#fecaca;"; // Red
}

/* =========================
   FETCH EVALUATIONS & GROUP BY SESSION
========================= */
$groupedEvals = array();

$sql = "
SELECT 
    te.session_id,
    ts.group_id,
    ts.subject,
    ts.session_date,
    ts.start_time,
    ts.end_time,
    t.full_name AS tutor_name,
    u.full_name AS tutee_name,

    te.punctuality AS tutor_punctuality,
    te.helpfulness,
    te.knowledge,
    te.preparation,
    te.comments AS tutor_comments,

    te2.punctuality AS tutee_punctuality,
    te2.attentiveness,
    te2.questions,
    te2.interest,
    te2.understanding,
    te2.comments AS tutee_comments,

    te.created_at

FROM tutor_evaluations te
JOIN users t ON te.tutor_id = t.user_id
JOIN users u ON te.tutee_id = u.user_id
LEFT JOIN tutor_sessions ts ON te.session_id = ts.session_id

LEFT JOIN tutee_evaluations te2 
    ON te.session_id = te2.session_id 
    AND te.tutor_id = te2.tutor_id 
    AND te.tutee_id = te2.tutee_id

WHERE 1=1
";

if ($selectedTutor !== 'all') {
    $sql .= " AND te.tutor_id = " . intval($selectedTutor);
}

if ($selectedTutee !== 'all') {
    $sql .= " AND te.tutee_id = " . intval($selectedTutee);
}

// Order primarily by session date so groups appear chronologically 
$sql .= " ORDER BY ts.session_date DESC, ts.start_time DESC, te.created_at DESC";

$res = $conn->query($sql);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        // Create a unique key for the session (Use group_id if it's a group, otherwise session_id)
        $groupKey = $row['group_id'] ? 'G_' . $row['group_id'] : 'S_' . $row['session_id'];
        
        if (!isset($groupedEvals[$groupKey])) {
            $groupedEvals[$groupKey] = array(
                'is_group' => $row['group_id'] ? true : false,
                'subject' => $row['subject'],
                'session_date' => $row['session_date'],
                'start_time' => $row['start_time'],
                'end_time' => $row['end_time'],
                'tutor_name' => $row['tutor_name'],
                'evaluations' => array()
            );
        }
        $groupedEvals[$groupKey]['evaluations'][] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <title>Evaluations | TutorBuddy Admin</title>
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
                        url('https://images.unsplash.com/photo-1517245386807-bb43f82c33c4?auto=format&fit=crop&w=2000&q=80') center/cover no-repeat;
            color: white; padding: 60px 40px; border-radius: 28px; margin-bottom: 40px; box-shadow: var(--shadow-lg); overflow: hidden; 
            display: flex; flex-direction: column; align-items: center; text-align: center;
        }
        
        .hero-banner::before {
            content: "\f086"; /* FontAwesome Comments */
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

        /* --- SESSION GROUP CONTAINER --- */
        .session-group-container { background: var(--surface); border: 1px solid var(--border); border-radius: 28px; padding: 35px; box-shadow: var(--shadow-sm); margin-bottom: 40px; }
        .session-group-header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px dashed var(--border); padding-bottom: 20px; margin-bottom: 30px; flex-wrap: wrap; gap: 15px; }
        
        .session-title-block { display: flex; flex-direction: column; gap: 8px; }
        .session-group-title { font-size: 1.4rem; font-weight: 800; color: var(--text-main); display: flex; align-items: center; gap: 12px; }
        .session-type-badge { font-size: 0.7rem; font-weight: 800; text-transform: uppercase; padding: 6px 12px; border-radius: 8px; letter-spacing: 0.05em; }
        .type-group { background: #e0e7ff; color: #4338ca; }
        .type-single { background: var(--primary-soft); color: var(--primary-dark); }
        
        .session-meta-grid { display: flex; gap: 20px; font-size: 0.9rem; font-weight: 700; color: var(--text-muted); align-items: center; flex-wrap: wrap;}
        .session-meta-item { display: flex; align-items: center; gap: 8px; background: var(--bg-main); padding: 8px 16px; border-radius: 12px; border: 1px solid var(--border);}
        .session-meta-item i { color: var(--primary); }

        /* --- EVALUATION CARDS (Nested) --- */
        .eval-grid { display: grid; grid-template-columns: 1fr; gap: 25px; }
        
        .eval-card { background: #fff; border-radius: 20px; border: 1px solid var(--border); padding: 25px; display: flex; flex-direction: column; gap: 25px; transition: 0.3s;}
        .eval-card:hover { border-color: var(--primary-soft); box-shadow: var(--shadow-md); transform: translateY(-2px);}
        
        .eval-header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px;}
        .pairing-badge { display: flex; align-items: center; gap: 10px; background: var(--bg-main); border: 1px solid var(--border); padding: 8px 18px; border-radius: 100px; }
        .pairing-badge span { font-weight: 800; font-size: 1rem; color: var(--text-main); }
        .pairing-badge i { color: var(--primary); font-size: 1rem;}
        
        .eval-date { font-size: 0.8rem; font-weight: 700; color: var(--text-muted); display: flex; align-items: center; gap: 6px;}

        .eval-body { display: grid; grid-template-columns: 1fr 1fr; gap: 30px; }
        @media (max-width: 1024px) { .eval-body { grid-template-columns: 1fr; } }
        
        .side-panel { border-radius: 16px; padding: 20px; border: 1px solid var(--border); position: relative;}
        .tutor-side { background: #f8fafc; border-top: 4px solid #3b82f6; }
        .tutee-side { background: #fffbeb; border-top: 4px solid #f59e0b; }

        .side-title { font-size: 0.95rem; font-weight: 800; margin-bottom: 15px; display: flex; align-items: center; justify-content: space-between; }
        .tutor-side .side-title { color: #1e3a8a; }
        .tutee-side .side-title { color: #92400e; }
        .rater-tag { font-size: 0.65rem; font-weight: 800; text-transform: uppercase; padding: 4px 10px; border-radius: 8px; letter-spacing: 0.05em;}
        .tutor-side .rater-tag { background: #dbeafe; color: #1e40af;}
        .tutee-side .rater-tag { background: #fef3c7; color: #9a3412;}

        .score-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(60px, 1fr)); gap: 10px; margin-bottom: 15px; }
        .score-box { background: #fff; padding: 10px; border-radius: 12px; text-align: center; border: 1px solid var(--border); display: flex; flex-direction: column; gap: 4px; box-shadow: var(--shadow-sm);}
        .score-label { font-size: 0.6rem; font-weight: 800; text-transform: uppercase; color: var(--text-muted); letter-spacing: 0.05em;}
        .score-val { font-size: 1.1rem; font-weight: 900; }

        .avg-box { border-width: 2px; }

        .comment-box { background: #fff; padding: 16px 20px; border-radius: 14px; font-size: 0.85rem; font-style: italic; color: #475569; border: 1px solid var(--border); position: relative; line-height: 1.5; font-weight: 500;}
        .comment-box::before { content: '\f10d'; font-family: "Font Awesome 6 Free"; font-weight: 900; position: absolute; top: 10px; left: 15px; color: var(--border); font-size: 1.4rem; opacity: 0.4; }
        .comment-text { position: relative; z-index: 1; padding-left: 25px; }

        .pending-box { text-align: center; padding: 30px 20px; font-size: 0.9rem; font-weight: 700; color: var(--text-muted); border: 2px dashed var(--border); border-radius: 14px; background: #fff; opacity: 0.7;}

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
            <a href="admin_availability.php" class="nav-item"><i class="fa-solid fa-clock"></i> <span>Availability</span></a>
            <a href="admin_sessions.php" class="nav-item"><i class="fa-solid fa-calendar-check"></i> <span>Sessions</span></a>
            <a href="admin_reports.php" class="nav-item"><i class="fa-solid fa-file-lines"></i> <span>Reports</span></a>
            <a href="admin_evaluation.php" class="nav-item active"><i class="fa-solid fa-star"></i> <span>Evaluations</span></a>
            <a href="admin_achievements.php" class="nav-item"><i class="fa-solid fa-trophy"></i> <span>Achievements</span></a>
        </nav>
        
        <div class="nav-footer">
            <a href="../auth/logout.php" class="nav-item" style="color: #fb7185;"><i class="fa-solid fa-power-off"></i> <span>Logout</span></a>
        </div>
    </aside>

    <main class="main-content">
        <div class="header-section">
            <h1>Session Evaluations</h1>
            <p>Review feedback exchanged between tutors and tutees to ensure a high standard of academic collaboration.</p>
        </div>

        <section class="hero-banner">
            <div class="hero-icon"><i class="fa-solid fa-star-half-stroke"></i></div>
            <h2>Quality Control Center</h2>
            <p>Monitor the ratings and written feedback provided after every completed session. Use this data to identify top-performing tutors or address potential mentorship issues early.</p>
        </section>

        <section class="filter-panel">
            <label style="font-size:0.85rem; font-weight:800; color:var(--text-main); margin-right: 5px;"><i class="fa-solid fa-filter" style="color:var(--primary); margin-right:5px;"></i> Active Filters:</label>
            <form method="GET" style="display:flex; gap:12px; flex:1; align-items:center; flex-wrap: wrap;">
                <select name="tutor" onchange="this.form.submit()">
                    <option value="all">All Tutors</option>
                    <?php foreach($tutors as $t): ?>
                        <option value="<?php echo $t['user_id']; ?>" <?php if($selectedTutor == $t['user_id']) echo "selected"; ?>>
                            <?php echo htmlspecialchars($t['full_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="tutee" onchange="this.form.submit()">
                    <option value="all">All Tutees</option>
                    <?php foreach($tutees as $t): ?>
                        <option value="<?php echo $t['user_id']; ?>" <?php if($selectedTutee == $t['user_id']) echo "selected"; ?>>
                            <?php echo htmlspecialchars($t['full_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <noscript><button type="submit" class="btn-filter">Apply Filter</button></noscript>
                
                <?php if($selectedTutor !== 'all' || $selectedTutee !== 'all'): ?>
                    <a href="admin_evaluation.php" class="btn-reset" title="Clear Filters"><i class="fa-solid fa-rotate-right"></i> Reset Filters</a>
                <?php endif; ?>
            </form>
        </section>

        <?php if(empty($groupedEvals)): ?>
            <div style="text-align:center; padding: 80px; background:var(--surface); border-radius:28px; border:2px dashed var(--border); box-shadow: var(--shadow-sm);">
                <i class="fa-regular fa-folder-open" style="font-size:4rem; color:var(--primary); opacity:0.2; margin-bottom:20px;"></i>
                <h3 style="color:var(--text-main); font-weight: 800; font-size: 1.5rem; margin-bottom: 8px;">No evaluations found.</h3>
                <p style="color: var(--text-muted); font-size: 1.05rem;">Try adjusting your filters or wait for users to complete a session.</p>
            </div>
        <?php else: ?>
            
            <?php foreach($groupedEvals as $group): ?>
                <div class="session-group-container">
                    
                    <div class="session-group-header">
                        <div class="session-title-block">
                            <div class="session-group-title">
                                <i class="fa-solid fa-book-open" style="color: var(--primary);"></i> 
                                <?php echo $group['subject'] ? htmlspecialchars($group['subject']) : 'General Session'; ?>
                            </div>
                            <span class="session-type-badge <?php echo $group['is_group'] ? 'type-group' : 'type-single'; ?>">
                                <?php echo $group['is_group'] ? '<i class="fa-solid fa-users" style="margin-right:4px;"></i> Group Session' : '<i class="fa-solid fa-user" style="margin-right:4px;"></i> Individual Session'; ?>
                            </span>
                        </div>
                        
                        <div class="session-meta-grid">
                            <div class="session-meta-item">
                                <i class="fa-solid fa-chalkboard-user"></i>
                                <span>Tutor: <strong style="color: var(--text-main);"><?php echo htmlspecialchars($group['tutor_name']); ?></strong></span>
                            </div>
                            <div class="session-meta-item">
                                <i class="fa-regular fa-calendar-check"></i>
                                <span><?php echo $group['session_date'] ? date("d M Y", strtotime($group['session_date'])) : 'Unknown Date'; ?></span>
                            </div>
                            <div class="session-meta-item">
                                <i class="fa-regular fa-clock"></i>
                                <span><?php echo $group['start_time'] ? substr($group['start_time'],0,5) . ' - ' . substr($group['end_time'],0,5) : '--:--'; ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="eval-grid">
                        <?php foreach($group['evaluations'] as $e): 
                            // Calculate Tutee's rating of the Tutor
                            $tutorAvg = round(($e['tutor_punctuality'] + $e['helpfulness'] + $e['knowledge'] + $e['preparation']) / 4, 1);
                            $tutorColor = getScoreColor($tutorAvg);

                            // Calculate Tutor's rating of the Tutee
                            if ($e['tutee_punctuality'] !== null) {
                                $tuteeAvg = round(($e['tutee_punctuality'] + $e['attentiveness'] + $e['questions'] + $e['interest'] + $e['understanding']) / 5, 1);
                                $tuteeColor = getScoreColor($tuteeAvg);
                            } else {
                                $tuteeAvg = '-';
                                $tuteeColor = getScoreColor(null);
                            }
                        ?>
                            <div class="eval-card">
                                <div class="eval-header">
                                    <div class="pairing-badge">
                                        <i class="fa-solid fa-user-graduate"></i>
                                        <span>Tutee: <?php echo htmlspecialchars($e['tutee_name']); ?></span>
                                    </div>
                                    <div class="eval-date"><i class="fa-solid fa-pen-to-square"></i> Evaluated: <?php echo date("d M Y", strtotime($e['created_at'])); ?></div>
                                </div>

                                <div class="eval-body">
                                    <div class="side-panel tutor-side">
                                        <div class="side-title">
                                            <span><i class="fa-solid fa-chalkboard-user"></i> Tutor Performance</span>
                                            <span class="rater-tag">Rated by Tutee</span>
                                        </div>
                                        
                                        <div class="score-grid">
                                            <div class="score-box"><span class="score-label">Punc</span><span class="score-val" style="color: #1e293b;"><?php echo $e['tutor_punctuality']; ?></span></div>
                                            <div class="score-box"><span class="score-label">Help</span><span class="score-val" style="color: #1e293b;"><?php echo $e['helpfulness']; ?></span></div>
                                            <div class="score-box"><span class="score-label">Know</span><span class="score-val" style="color: #1e293b;"><?php echo $e['knowledge']; ?></span></div>
                                            <div class="score-box"><span class="score-label">Prep</span><span class="score-val" style="color: #1e293b;"><?php echo $e['preparation']; ?></span></div>
                                            <div class="score-box avg-box" style="<?php echo $tutorColor; ?>">
                                                <span class="score-label" style="color:inherit;">Average</span>
                                                <span class="score-val"><?php echo $tutorAvg; ?></span>
                                            </div>
                                        </div>
                                        
                                        <?php if(!empty($e['tutor_comments'])): ?>
                                            <div class="comment-box"><div class="comment-text"><?php echo htmlspecialchars($e['tutor_comments']); ?></div></div>
                                        <?php endif; ?>
                                    </div>

                                    <div class="side-panel tutee-side">
                                        <div class="side-title">
                                            <span><i class="fa-solid fa-user-graduate"></i> Tutee Performance</span>
                                            <span class="rater-tag">Rated by Tutor</span>
                                        </div>
                                        
                                        <?php if($e['tutee_punctuality'] !== null): ?>
                                            <div class="score-grid">
                                                <div class="score-box"><span class="score-label">Punc</span><span class="score-val" style="color: #1e293b;"><?php echo $e['tutee_punctuality']; ?></span></div>
                                                <div class="score-box"><span class="score-label">Attn</span><span class="score-val" style="color: #1e293b;"><?php echo $e['attentiveness']; ?></span></div>
                                                <div class="score-box"><span class="score-label">Qsts</span><span class="score-val" style="color: #1e293b;"><?php echo $e['questions']; ?></span></div>
                                                <div class="score-box"><span class="score-label">Intr</span><span class="score-val" style="color: #1e293b;"><?php echo $e['interest']; ?></span></div>
                                                <div class="score-box"><span class="score-label">Undr</span><span class="score-val" style="color: #1e293b;"><?php echo $e['understanding']; ?></span></div>
                                                <div class="score-box avg-box" style="<?php echo $tuteeColor; ?>">
                                                    <span class="score-label" style="color:inherit;">Average</span>
                                                    <span class="score-val"><?php echo $tuteeAvg; ?></span>
                                                </div>
                                            </div>
                                            <?php if(!empty($e['tutee_comments'])): ?>
                                                <div class="comment-box" style="background:#fff;"><div class="comment-text"><?php echo htmlspecialchars($e['tutee_comments']); ?></div></div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <div class="pending-box">
                                                <i class="fa-regular fa-clock" style="font-size:2rem; margin-bottom:12px; display:block; opacity: 0.3;"></i>
                                                Tutor has not submitted an assessment yet.
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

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