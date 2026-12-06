<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
include("../config/db.php");

/* =========================
   ADMIN SECURITY CHECK
========================= */
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

/* =========================
   1. TUTORS: TOP RATED
========================= */
$tutorsTopRated = array();
$sql1 = "
    SELECT u.user_id, u.full_name, u.program, u.profile_image,
           (SELECT GROUP_CONCAT(DISTINCT subject SEPARATOR ', ') FROM tutor_subjects WHERE tutor_id = u.user_id) as subjects,
           AVG((te.punctuality + te.helpfulness + te.knowledge + te.preparation) / 4.0) AS metric_val
    FROM tutor_evaluations te
    JOIN users u ON te.tutor_id = u.user_id
    WHERE u.is_approved = 1
    GROUP BY u.user_id, u.full_name, u.program, u.profile_image
    HAVING COUNT(te.session_id) > 0
    ORDER BY metric_val DESC
    LIMIT 10
";
$res1 = $conn->query($sql1);
if ($res1) { while ($row = $res1->fetch_assoc()) { $tutorsTopRated[] = $row; } }

/* =========================
   2. TUTORS: MOST HOURS
========================= */
$tutorsMostHours = array();
$sql2 = "
    SELECT u.user_id, u.full_name, u.program, u.profile_image,
           (SELECT GROUP_CONCAT(DISTINCT subject SEPARATOR ', ') FROM tutor_subjects WHERE tutor_id = u.user_id) as subjects,
           ROUND(SUM(TIME_TO_SEC(TIMEDIFF(s.end_time, s.start_time))/3600), 1) AS metric_val
    FROM tutor_sessions s
    JOIN users u ON s.tutor_id = u.user_id
    WHERE u.is_approved = 1 AND s.status = 'completed' AND IFNULL(s.attendance_status, 'present') = 'present'
    GROUP BY u.user_id, u.full_name, u.program, u.profile_image
    HAVING metric_val > 0
    ORDER BY metric_val DESC
    LIMIT 10
";
$res2 = $conn->query($sql2);
if ($res2) { while ($row = $res2->fetch_assoc()) { $tutorsMostHours[] = $row; } }

/* =========================
   3. TUTEES: RISING STARS
========================= */
$tuteesRising = array();
$sql3 = "
    SELECT u.user_id, u.full_name, u.program, u.profile_image,
           ter.subject as subjects, ter.pre_grade as pre, ter.post_grade as post,
        (
            CASE ter.post_grade WHEN 'A+' THEN 9 WHEN 'A' THEN 8 WHEN 'B+' THEN 7 WHEN 'B' THEN 6 WHEN 'C+' THEN 5 WHEN 'C' THEN 4 WHEN 'D+' THEN 3 WHEN 'D' THEN 2 WHEN 'F' THEN 1 WHEN 'F*' THEN 1 ELSE 0 END
            -
            CASE ter.pre_grade WHEN 'A+' THEN 9 WHEN 'A' THEN 8 WHEN 'B+' THEN 7 WHEN 'B' THEN 6 WHEN 'C+' THEN 5 WHEN 'C' THEN 4 WHEN 'D+' THEN 3 WHEN 'D' THEN 2 WHEN 'F' THEN 1 WHEN 'F*' THEN 1 ELSE 0 END
        ) AS metric_val
    FROM tutee_exam_results ter
    JOIN users u ON ter.tutee_id = u.user_id
    WHERE u.is_approved = 1 AND ter.post_grade != '' AND ter.pre_grade != ''
    HAVING metric_val > 0
    ORDER BY metric_val DESC, u.full_name ASC
    LIMIT 10
";
$res3 = $conn->query($sql3);
if ($res3) { while ($row = $res3->fetch_assoc()) { $tuteesRising[] = $row; } }

/* =========================
   4. TUTEES: TOP RATED
========================= */
$tuteesTopRated = array();
$sql4 = "
    SELECT u.user_id, u.full_name, u.program, u.profile_image,
           (SELECT GROUP_CONCAT(DISTINCT subject SEPARATOR ', ') FROM tutor_sessions WHERE tutee_id = u.user_id) as subjects,
           AVG((te.punctuality + te.attentiveness + te.questions + te.interest + te.understanding) / 5.0) AS metric_val
    FROM tutee_evaluations te
    JOIN users u ON te.tutee_id = u.user_id
    WHERE u.is_approved = 1
    GROUP BY u.user_id, u.full_name, u.program, u.profile_image
    HAVING COUNT(te.session_id) > 0
    ORDER BY metric_val DESC
    LIMIT 10
";
$res4 = $conn->query($sql4);
if ($res4) { while ($row = $res4->fetch_assoc()) { $tuteesTopRated[] = $row; } }
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <title>Achievement Board | TutorBuddy Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    
    <script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.6.0/dist/confetti.browser.min.js"></script>

    <style>
        :root {
            /* THEME: Admin Crimson */
            --primary: #e11d48; 
            --primary-dark: #be123c; 
            --bg-main: #f8fafc; 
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
            
            /* Leaderboard Specifics - Changed from Blue to Deep Burgundy */
            --card-bg: linear-gradient(180deg, #4c0519 0%, #2a030e 100%); 
            --card-text: #f8fafc;
            --card-muted: #fecdd3;
            --gold: #fbbf24;
            --silver: #cbd5e1;
            --bronze: #d97706;
            
            --shadow-lg: 0 20px 25px -5px rgba(0,0,0,0.1);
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

        /* ADDED: Standard Header Section */
        .header-section { margin-bottom: 32px; display: flex; justify-content: space-between; align-items: flex-end;}
        .header-section h1 { font-size: 2.2rem; font-weight: 800; color: var(--text-main); letter-spacing: -0.02em; }
        .header-section p { color: var(--text-muted); font-size: 1.05rem; font-weight: 500; margin-top: 4px; }
        
        .btn-export { background: var(--text-main); color: #fff; border: none; padding: 14px 28px; border-radius: 14px; font-weight: 800; cursor: pointer; transition: 0.2s; font-size: 0.95rem; display: flex; align-items: center; gap: 8px;}
        .btn-export:hover { background: var(--primary); transform: translateY(-2px); box-shadow: 0 8px 15px rgba(225, 29, 72, 0.25);}

        /* --- HERO BANNER (IMMERSIVE) --- */
        .hero-banner {
            position: relative; 
            background: linear-gradient(135deg, rgba(76, 5, 25, 0.85) 0%, rgba(225, 29, 72, 0.8) 100%), 
                        url('https://images.unsplash.com/photo-1523240795612-9a054b0db644?auto=format&fit=crop&w=2000&q=80') center/cover no-repeat;
            color: white; padding: 60px 40px; border-radius: 28px; margin-bottom: 40px; box-shadow: var(--shadow-lg); overflow: hidden; 
            display: flex; flex-direction: column; align-items: center; text-align: center;
        }
        
        .hero-banner::before {
            content: "\f091"; /* FontAwesome Trophy */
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

        /* --- LEADERBOARD CARDS --- */
        .leaderboard-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 30px; }
        @media (max-width: 1300px) { .leaderboard-grid { grid-template-columns: 1fr; } }

        /* The Card Background uses the Deep Burgundy Theme now */
        .board-card { background: var(--card-bg); border-radius: 28px; box-shadow: 0 15px 35px rgba(225, 29, 72, 0.15); overflow: hidden; display: flex; flex-direction: column; position: relative; border: 1px solid rgba(255,255,255,0.1); }
        
        /* CARD HEADER (Tabs) */
        .board-header { padding: 30px; border-bottom: 1px solid rgba(255,255,255,0.1); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px;}
        .board-header h2 { font-size: 1.3rem; font-weight: 800; color: var(--card-text); margin: 0; display: flex; align-items: center; gap: 12px; }
        
        .filter-tabs { display: flex; background: rgba(0,0,0,0.2); padding: 6px; border-radius: 14px; border: 1px solid rgba(255,255,255,0.05); }
        .tab-btn { background: transparent; color: var(--card-muted); border: none; padding: 10px 18px; font-size: 0.8rem; font-weight: 800; border-radius: 10px; cursor: pointer; transition: 0.3s; }
        .tab-btn.active { background: rgba(255,255,255,0.15); color: #fff; box-shadow: 0 4px 6px rgba(0,0,0,0.2); }

        /* --- PODIUM SECTION --- */
        .podium-section { padding: 50px 20px 30px 20px; position: relative; background: radial-gradient(circle at top, rgba(255,255,255,0.05), transparent); }
        .podium-container { display: flex; align-items: flex-end; justify-content: center; gap: 15px; height: 240px; }
        
        .podium-step { display: flex; flex-direction: column; align-items: center; width: 130px; position: relative; }
        .step-1 { order: 2; z-index: 10; margin-bottom: 45px; transform: scale(1.15); }
        .step-2 { order: 1; margin-bottom: 10px; }
        .step-3 { order: 3; margin-bottom: 10px; }

        .avatar-wrap { position: relative; margin-bottom: 18px; }
        .avatar-img { width: 90px; height: 90px; border-radius: 50%; object-fit: cover; background: #4c0519; display: block; }
        
        /* Medals and Borders */
        .wrap-gold .avatar-img { border: 4px solid var(--gold); box-shadow: 0 0 25px rgba(251, 191, 36, 0.4); }
        .wrap-silver .avatar-img { width: 80px; height: 80px; border: 4px solid var(--silver); box-shadow: 0 0 15px rgba(203, 213, 225, 0.3); }
        .wrap-bronze .avatar-img { width: 80px; height: 80px; border: 4px solid var(--bronze); box-shadow: 0 0 15px rgba(217, 119, 6, 0.3); }

        /* Fancy Awards */
        .award-icon { position: absolute; bottom: -12px; left: 50%; transform: translateX(-50%); font-size: 1.6rem; filter: drop-shadow(0 4px 6px rgba(0,0,0,0.4)); z-index: 5; }
        .wrap-gold .award-icon { color: var(--gold); font-size: 1.9rem; bottom: -15px; }
        .wrap-silver .award-icon { color: var(--silver); }
        .wrap-bronze .award-icon { color: var(--bronze); }
        
        .crown-icon { position: absolute; top: -25px; left: 50%; transform: translateX(-50%) rotate(10deg); color: var(--gold); font-size: 2.2rem; filter: drop-shadow(0 2px 4px rgba(0,0,0,0.5)); z-index: 5; }

        .podium-name { font-size: 1rem; font-weight: 800; color: #fff; line-height: 1.2; text-shadow: 0 2px 4px rgba(0,0,0,0.5); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 120px; text-align: center; }
        .podium-prog { font-size: 0.7rem; font-weight: 700; color: var(--card-muted); margin: 4px 0; text-transform: uppercase; }
        .podium-score { font-size: 0.85rem; font-weight: 800; color: #fff; background: rgba(255,255,255,0.1); padding: 6px 14px; border-radius: 100px; border: 1px solid rgba(255,255,255,0.1); display: inline-flex; align-items: center; gap: 5px;}
        .wrap-gold ~ .podium-score { background: rgba(251, 191, 36, 0.2); color: var(--gold); border-color: rgba(251, 191, 36, 0.4); }

        /* --- LIST SECTION (4TH - 10TH) --- */
        .list-section { padding: 0 25px 25px 25px; }
        .rank-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 10px; }
        .rank-item { display: flex; align-items: center; padding: 14px 18px; background: rgba(0,0,0,0.15); border: 1px solid rgba(255,255,255,0.05); border-radius: 16px; gap: 15px; }
        .rank-item:hover { background: rgba(0,0,0,0.3); transform: translateX(5px); border-color: rgba(255,255,255,0.1); }

        .list-rank-num { font-size: 1.1rem; font-weight: 900; color: rgba(255,255,255,0.3); width: 30px; text-align: center; }
        .list-avatar { width: 50px; height: 50px; border-radius: 50%; object-fit: cover; border: 2px solid rgba(255,255,255,0.2); }
        
        .list-details { flex: 1; display: flex; flex-direction: column; gap: 3px; overflow: hidden; }
        .list-name { font-size: 1rem; font-weight: 800; color: #fff; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .list-meta { font-size: 0.75rem; font-weight: 600; color: var(--card-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        
        .list-score-box { text-align: right; }
        .list-score-val { font-size: 1.2rem; font-weight: 900; color: #fff; display: inline-flex; align-items: center; gap: 4px;}

        /* Made jump badge a soft red/pink to match the theme */
        .jump-badge { display: inline-flex; align-items: center; gap: 5px; background: rgba(251, 113, 133, 0.2); color: #fda4af; padding: 6px 12px; border-radius: 100px; font-weight: 800; font-size: 0.9rem; border: 1px solid rgba(251, 113, 133, 0.3); }
        .prog-sub { color: #fecdd3; font-size: 0.7rem; margin-left: 6px; opacity: 0.8;}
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
            <a href="admin_evaluation.php" class="nav-item"><i class="fa-solid fa-star"></i> <span>Evaluations</span></a>
            <a href="admin_achievements.php" class="nav-item active"><i class="fa-solid fa-trophy"></i> <span>Achievements</span></a>
        </nav>
        <div class="nav-footer">
            <a href="../auth/logout.php" class="nav-item" style="color: #fb7185;"><i class="fa-solid fa-power-off"></i> <span>Logout</span></a>
        </div>
    </aside>

    <main class="main-content">
        <div class="header-section">
            <div>
                <h1>Achievements & Leaderboards</h1>
                <p>Recognize top performing tutors and tutees across the platform.</p>
            </div>
            <button class="btn-export" onclick="window.print()"><i class="fa-solid fa-download"></i> Export Rankings</button>
        </div>

        <section class="hero-banner">
            <div class="hero-icon"><i class="fa-solid fa-ranking-star"></i></div>
            <h2>Achievement Leaderboards</h2>
            <p>Recognizing outstanding contributions. Switch tabs on the boards below to explore different performance metrics across the TutorBuddy platform.</p>
        </section>

        <div class="leaderboard-grid">
            
            <div class="board-card">
                <div class="board-header">
                    <h2 style="color: #60a5fa;"><i class="fa-solid fa-chalkboard-user"></i> Tutor Excellence</h2>
                    <div class="filter-tabs">
                        <button class="tab-btn active" onclick="switchTutorTab('rating', this)">Top Rated</button>
                        <button class="tab-btn" onclick="switchTutorTab('hours', this)">Most Active</button>
                    </div>
                </div>
                <div id="tutor-content">
                    </div>
            </div>

            <div class="board-card">
                <div class="board-header">
                    <h2 style="color: #fbbf24;"><i class="fa-solid fa-user-graduate"></i> Student Success</h2>
                    <div class="filter-tabs">
                        <button class="tab-btn active" onclick="switchTuteeTab('rising', this)">Rising Stars</button>
                        <button class="tab-btn" onclick="switchTuteeTab('rating', this)">Top Rated</button>
                    </div>
                </div>
                <div id="tutee-content">
                    </div>
            </div>

        </div>
    </main>
</div>

<script>
function toggleSidebar(){
    document.getElementById('sidebar').classList.toggle('collapsed');
    document.getElementById('layout').classList.toggle('sidebar-collapsed');
    document.getElementById('toggleIcon').classList.toggle('fa-chevron-right');
}

// Fire Balanced Big Scale Confetti
window.addEventListener('load', () => {
    // Determine Main Content Center
    const sidebar = document.getElementById('sidebar');
    const sidebarWidth = sidebar.classList.contains('collapsed') ? 88 : 280;
    const viewportWidth = window.innerWidth;
    const contentWidth = viewportWidth - sidebarWidth;
    
    // Calculate central origin point (ignoring sidebar)
    const centralX = (sidebarWidth + (contentWidth / 2)) / viewportWidth;

    // Big central burst
    confetti({ particleCount: 150, spread: 100, origin: { x: centralX, y: 0.65 }, colors: ['#fbbf24', '#e11d48', '#ffffff', '#60a5fa'] });

    // Staggered cannons from the visible center area
    setTimeout(() => {
        confetti({ particleCount: 70, angle: 60, spread: 60, origin: { x: (sidebarWidth + (contentWidth * 0.25)) / viewportWidth, y: 0.8 }, scalar: 1.2, colors: ['#fbbf24', '#ffffff'] });
        confetti({ particleCount: 70, angle: 120, spread: 60, origin: { x: (sidebarWidth + (contentWidth * 0.75)) / viewportWidth, y: 0.8 }, scalar: 1.2, colors: ['#60a5fa', '#ffffff'] });
    }, 250);

    // Final slow fall burst
    setTimeout(() => {
        confetti({ particleCount: 80, spread: 180, origin: { x: centralX, y: 0.3 }, gravity: 0.8, scalar: 0.9, colors: ['#e11d48', '#fbbf24', '#60a5fa'] });
    }, 700);
});

// JSON Data from PHP
const dataTutorRating = <?php echo json_encode($tutorsTopRated); ?>;
const dataTutorHours = <?php echo json_encode($tutorsMostHours); ?>;
const dataTuteeRising = <?php echo json_encode($tuteesRising); ?>;
const dataTuteeRating = <?php echo json_encode($tuteesTopRated); ?>;

// Helper Functions
function getAvatar(img) { return img ? "../uploads/profile/" + img : "../assets/default_profile.png"; }
function getFirstName(name) { return name ? name.split(' ')[0] : 'TBA'; }

// Pad data ensures podium never breaks
function padData(data) {
    let padded = [...data];
    while(padded.length < 3) {
        padded.push({ is_empty: true, full_name: 'TBA', program: '-', subjects: '-', metric_val: '-' });
    }
    return padded;
}

// Format score based on metric type
function formatScore(val, type, row) {
    if (val === '-') return '-';
    if (type === 'rating') return `<i class="fa-solid fa-star" style="color:#fbbf24;"></i> ${Number(val).toFixed(1)}`;
    if (type === 'hours') return `<i class="fa-regular fa-clock"></i> ${val}h`;
    if (type === 'rising') return `<i class="fa-solid fa-arrow-up"></i> ${val}`;
    return val;
}

function renderBoard(containerId, rawData, type) {
    const data = padData(rawData);

    // --- PODIUM HTML ---
    let podiumHtml = `
        <div class="podium-step step-2">
            <div class="avatar-wrap wrap-silver">
                ${!data[1].is_empty ? '<i class="fa-solid fa-award award-icon"></i>' : ''}
                <img src="${getAvatar(data[1].profile_image)}" class="avatar-img">
            </div>
            <div class="podium-name">${getFirstName(data[1].full_name)}</div>
            <div class="podium-prog">${data[1].program}</div>
            <div class="podium-score">${formatScore(data[1].metric_val, type, data[1])}</div>
        </div>
        <div class="podium-step step-1">
            <div class="avatar-wrap wrap-gold">
                ${!data[0].is_empty ? '<i class="fa-solid fa-crown crown-icon"></i><i class="fa-solid fa-award award-icon"></i>' : ''}
                <img src="${getAvatar(data[0].profile_image)}" class="avatar-img">
            </div>
            <div class="podium-name">${getFirstName(data[0].full_name)}</div>
            <div class="podium-prog">${data[0].program}</div>
            <div class="podium-score">${formatScore(data[0].metric_val, type, data[0])}</div>
        </div>
        <div class="podium-step step-3">
            <div class="avatar-wrap wrap-bronze">
                ${!data[2].is_empty ? '<i class="fa-solid fa-award award-icon"></i>' : ''}
                <img src="${getAvatar(data[2].profile_image)}" class="avatar-img">
            </div>
            <div class="podium-name">${getFirstName(data[2].full_name)}</div>
            <div class="podium-prog">${data[2].program}</div>
            <div class="podium-score">${formatScore(data[2].metric_val, type, data[2])}</div>
        </div>
    `;

    // --- LIST HTML (4th to 10th) - Shared Dark Theme ---
    let listHtml = '';
    for (let i = 3; i < data.length; i++) {
        if (data[i].is_empty) continue;
        
        let extraInfo = '';
        if(type === 'rising' && data[i].pre) extraInfo = `<div style="margin-top:4px; font-size:0.7rem; color:#94a3b8;">${data[i].pre} <i class="fa-solid fa-arrow-right" style="margin:0 4px;"></i> ${data[i].post}</div>`;

        listHtml += `
            <li class="rank-item">
                <div class="list-rank-num">${i + 1}</div>
                <img src="${getAvatar(data[i].profile_image)}" class="list-avatar">
                <div class="list-details">
                    <div class="list-name">${data[i].full_name} <span class="prog-sub">${data[i].program}</span></div>
                    <div class="list-meta">${data[i].subjects ? data[i].subjects : 'General'}</div>
                </div>
                <div class="list-score-box">
                    <div class="${type==='rising' ? 'jump-badge' : 'list-score-val'}">${formatScore(data[i].metric_val, type, data[i])}</div>
                    ${extraInfo}
                </div>
            </li>
        `;
    }

    document.getElementById(containerId).innerHTML = `
        <div class="podium-section">
            <div class="podium-container">${podiumHtml}</div>
        </div>
        ${listHtml ? `<div class="list-section"><ul class="rank-list">${listHtml}</ul></div>` : ''}
    `;
}

// Intelligent Switching Logic
function switchTutorTab(type, btn) {
    btn.parentElement.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    renderBoard('tutor-content', type === 'rating' ? dataTutorRating : dataTutorHours, type);
}

function switchTuteeTab(type, btn) {
    btn.parentElement.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    renderBoard('tutee-content', type === 'rising' ? dataTuteeRising : dataTuteeRating, type);
}

// Initialize Boards (Pre-pad data)
switchTutorTab('rating', document.querySelector('#tutor-content').previousElementSibling.querySelector('.tab-btn.active'));
switchTuteeTab('rising', document.querySelector('#tutee-content').previousElementSibling.querySelector('.tab-btn.active'));

</script>
</body>
</html>