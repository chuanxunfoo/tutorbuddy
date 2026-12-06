<?php
session_start();
include("../config/db.php");

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'tutor') {
    header("Location: ../auth/login.php");
    exit();
}

$tutor_id = (int)$_SESSION['user_id'];

/* =========================
   FETCH TOTAL STAMPS (Global Hours)
   Logic: 1 Hour = 1 Stamp (Grouping by group_id or session_id)
========================= */
$total_hours_res = $conn->query("
    SELECT COUNT(DISTINCT IFNULL(group_id, session_id)) 
    FROM tutor_sessions 
    WHERE tutor_id = $tutor_id AND status = 'completed'
");
$total_row = $total_hours_res->fetch_row();
$total_stamps = $total_row[0]; 

/* =========================
   FETCH SUBJECT DATA
========================= */
$subject_data = array();
$sub_stmt = $conn->prepare("SELECT subject FROM tutor_subjects WHERE tutor_id = ?");
$sub_stmt->bind_param("i", $tutor_id);
$sub_stmt->execute();
$sub_stmt->bind_result($sub_name);
while ($sub_stmt->fetch()) {
    $subject_data[$sub_name] = 0; 
}
$sub_stmt->close();

foreach ($subject_data as $name => $count) {
    $count_stmt = $conn->prepare("
        SELECT COUNT(DISTINCT IFNULL(group_id, session_id)) 
        FROM tutor_sessions 
        WHERE tutor_id = ? AND subject = ? AND status = 'completed'
    ");
    $count_stmt->bind_param("is", $tutor_id, $name);
    $count_stmt->execute();
    $count_stmt->bind_result($sub_count);
    $count_stmt->fetch();
    $subject_data[$name] = $sub_count;
    $count_stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rewards | TutorBuddy</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    
    <style>
        :root {
            --primary: #0062ff; --primary-light: #e5f0ff; --primary-dark: #004acc;
            --gold: #ffb800; --gold-dark: #b8860b;
            --surface: #ffffff; --background: #f1f5f9; --text-main: #0f172a;
            --text-muted: #64748b; --border: #e2e8f0;
            --sidebar-bg: linear-gradient(180deg, #0a192f 0%, #002b5e 100%);
            --sidebar-width: 280px; --sidebar-collapsed-width: 88px;
            --shadow-lg: 0 25px 50px -12px rgba(0, 0, 0, 0.1);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--background); color: var(--text-main); -webkit-font-smoothing: antialiased; }
        .layout { display: flex; min-height: 100vh; }

        /* --- SIDEBAR --- */
        .sidebar { width: var(--sidebar-width); background: var(--sidebar-bg); color: #fff; display: flex; flex-direction: column; padding: 32px 20px; position: fixed; height: 100vh; z-index: 1000; border-right: 1px solid rgba(255,255,255,0.05); }
        .sidebar.collapsed { width: 88px; padding: 32px 16px; }
        .nav-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 40px; padding: 0 10px; }
        .nav-brand { font-size: 1.4rem; font-weight: 800; white-space: nowrap; overflow: hidden; letter-spacing: -0.02em; }
        .nav-brand span { color: #66a3ff; }
        .sidebar.collapsed .nav-brand { opacity: 0; width: 0; }
        .toggle-btn { background: rgba(255,255,255,0.1); border: none; color: #fff; width: 36px; height: 36px; border-radius: 10px; cursor: pointer; display: flex; align-items: center; justify-content: center; backdrop-filter: blur(4px); }
        .toggle-btn:hover { background: var(--primary); transform: scale(1.05); }
        .nav-menu { flex: 1; }
        .nav-item { display: flex; align-items: center; gap: 14px; padding: 14px 16px; color: #94a3b8; text-decoration: none; border-radius: 14px; font-size: 0.9rem; font-weight: 600; margin-bottom: 6px; }
        .nav-item i { min-width: 22px; font-size: 1.1rem; text-align: center; }
        .nav-item:hover { color: #fff; background: rgba(255,255,255,0.08); transform: translateX(5px); }
        .nav-item.active { background: var(--primary); color: #fff; box-shadow: 0 4px 12px rgba(0, 98, 255, 0.3); }
        .nav-footer { border-top: 1px solid rgba(255,255,255,0.1); padding-top: 20px; margin-top: auto; }

        /* --- MAIN --- */
        .main-content { flex: 1; padding: 40px 5%; margin-left: 280px; width: 100%; position: relative;}
        .layout.sidebar-collapsed .main-content { margin-left: 88px; }

        .header-section { margin-bottom: 32px; }
        .header-section h1 { font-size: 2.2rem; font-weight: 800; color: var(--text-main); letter-spacing: -0.02em; }
        .header-section p { color: var(--text-muted); font-size: 1.05rem; font-weight: 500; margin-top: 4px; }

        /* EXACT HERO DESIGN FROM REQUESTS PAGE */
        .hero-banner {
            position: relative; 
            background: linear-gradient(135deg, rgba(10, 25, 47, 0.85) 0%, rgba(0, 98, 255, 0.75) 100%), 
                        url('https://images.unsplash.com/photo-1517245386807-bb43f82c33c4?auto=format&fit=crop&w=2000&q=80') center/cover no-repeat;
            color: white; padding: 60px 40px; border-radius: 28px; margin-bottom: 40px; box-shadow: var(--shadow-lg); overflow: hidden; 
            display: flex; flex-direction: column; align-items: center; text-align: center;
        }
        .hero-icon { 
            width: 60px; height: 60px; background: rgba(255, 255, 255, 0.2); backdrop-filter: blur(10px); 
            border: 1px solid rgba(255,255,255,0.4); border-radius: 18px; display: flex; align-items: center; justify-content: center; 
            font-size: 1.8rem; color: #fff; margin-bottom: 20px; z-index: 1; 
        }
        .hero-banner h2 { font-size: 1.8rem; font-weight: 800; margin-bottom: 12px; letter-spacing: -0.01em; position: relative; z-index: 1;}
        .hero-banner p { color: #e2e8f0; font-size: 1.05rem; font-weight: 500; max-width: 600px; margin: 0 auto; line-height: 1.6; position: relative; z-index: 1;}

        /* --- DETACHED ANALYTICS BAR --- */
        .analytics-bar { 
            background: #fff; padding: 35px; border-radius: 28px; border: 1px solid var(--border); 
            display: flex; align-items: center; justify-content: space-between; margin-bottom: 50px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.05); width: 100%; position: relative;
        }
        .analytic-item { text-align: center; flex: 1; }
        .analytic-item:not(:last-child) { border-right: 1.5px solid var(--border); }
        .analytic-val { display: block; font-size: 2.5rem; font-weight: 900; color: var(--text-main); line-height: 1; }
        .analytic-label { font-size: 0.8rem; font-weight: 800; color: var(--text-muted); text-transform: uppercase; letter-spacing: 1.5px; margin-top: 8px; display: block; }
        .analytic-highlight { color: var(--primary); }

        /* --- HORIZONTAL STAMP SHEETS --- */
        .sheets-stack { display: flex; flex-direction: column; gap: 40px; }
        .stamp-sheet { 
            background: #fff; border-radius: 35px; padding: 45px; border: 1.5px solid var(--border); 
            box-shadow: 0 10px 30px rgba(0,0,0,0.03); width: 100%; position: relative;
            background-image: radial-gradient(var(--border) 1px, transparent 1px); background-size: 30px 30px;
        }
        .stamp-sheet::before {
            content: ''; position: absolute; left: 0; top: 0; width: 8px; height: 100%; background: var(--primary);
        }

        .sheet-info { margin-bottom: 35px; }
        .sheet-info h3 { font-size: 1.6rem; font-weight: 800; color: var(--text-main); letter-spacing: -0.02em; }
        .sheet-info p { font-size: 0.9rem; color: var(--primary); font-weight: 700; text-transform: uppercase; letter-spacing: 1px; }

        /* Horizontal Scrolling Stamps */
        .stamps-wrapper { 
            display: flex; gap: 20px; overflow-x: auto; padding: 10px 5px 25px; 
            scrollbar-width: thin; scrollbar-color: var(--primary-light) transparent;
        }
        .stamps-wrapper::-webkit-scrollbar { height: 6px; }
        .stamps-wrapper::-webkit-scrollbar-thumb { background: var(--primary-light); border-radius: 10px; }

        .stamp-slot { 
            min-width: 130px; height: 130px; border-radius: 24px; background: #f8fafc; 
            border: 2.5px dashed #cbd5e1; display: flex; flex-direction: column; align-items: center; justify-content: center; 
            position: relative; flex-shrink: 0;
        }

        /* THE ACADEMIC WAX SEAL */
        .stamp {
            width: 95px; height: 95px; 
            background: radial-gradient(circle at 30% 30%, var(--primary) 0%, var(--primary-dark) 100%); 
            border-radius: 50%; border: 4px double var(--gold);
            display: flex; align-items: center; justify-content: center;
            color: var(--gold); font-size: 1.8rem;
            box-shadow: 0 12px 25px rgba(0, 98, 255, 0.4), inset 0 0 20px rgba(0,0,0,0.3);
            animation: stampDrop 0.6s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards;
            position: relative;
        }
        .stamp::after {
            content: 'VERIFIED'; position: absolute; font-size: 0.5rem; font-weight: 900; 
            bottom: 12px; color: rgba(255,255,255,0.7); letter-spacing: 1px;
        }

        @keyframes stampDrop { from { transform: scale(3) rotate(-15deg); opacity: 0; } to { transform: scale(1) rotate(0deg); opacity: 1; } }

        .stamp-shimmer {
            position: absolute; top: 0; left: 0; width: 100%; height: 100%;
            background: linear-gradient(135deg, transparent 40%, rgba(255,215,0,0.3) 50%, transparent 60%);
            background-size: 200% 200%; animation: shimmer 4s infinite; border-radius: 50%;
        }
        @keyframes shimmer { 0% { background-position: -100% -100%; } 100% { background-position: 100% 100%; } }

        .slot-label { margin-top: 8px; font-size: 0.75rem; font-weight: 800; color: #cbd5e1; text-transform: uppercase; }

        .tip-card { 
            margin-top: 60px; background: #0f172a; color: #fff; padding: 35px; border-radius: 30px; 
            display: flex; align-items: center; gap: 25px; box-shadow: var(--shadow-lg);
        }
        .tip-card i { font-size: 2.5rem; color: var(--gold); }
        .tip-card h4 { font-weight: 800; font-size: 1.1rem; margin-bottom: 5px; }
        .tip-card p { font-size: 0.95rem; color: #94a3b8; line-height: 1.6; }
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
            <a href="tutor_my_schedule.php" class="nav-item"><i class="fa-solid fa-calendar-check"></i> <span>My Schedule</span></a>
            <a href="tutor_requests.php" class="nav-item"><i class="fa-solid fa-message"></i> <span>Requests</span></a>
            <a href="tutor_evaluation.php" class="nav-item"><i class="fa-solid fa-star"></i> <span>Evaluation</span></a>
            <a href="tutor_rewards.php" class="nav-item active"><i class="fa-solid fa-award"></i> <span>Rewards</span></a>
            <a href="tutor_stats.php" class="nav-item"><i class="fa-solid fa-chart-line"></i> <span>My Stats</span></a>
        </nav>
        <div class="nav-footer">
            <a href="tutor_profile.php" class="nav-item"><i class="fa-solid fa-user-circle"></i> <span>Profile Settings</span></a>
            <a href="../auth/logout.php" class="nav-item" style="color: #fda4af;"><i class="fa-solid fa-door-open"></i> <span>Logout</span></a>
        </div>
    </aside>

    <main class="main-content">
        <div class="header-section">
            <h1>Tutor Achievement Hub</h1>
            <p>Your professional teaching journey, visualized through earned milestones.</p>
        </div>

        <section class="hero-banner">
            <div class="hero-icon"><i class="fa-solid fa-medal"></i></div>
            <h2>The Mentorship Collection</h2>
            <p>Every stamp in your collection represents one verified hour of academic guidance. Collect stamps across all your subjects to build a prestigious teaching portfolio.</p>
        </section>

        <div class="analytics-bar">
            <div class="analytic-item">
                <span class="analytic-val analytic-highlight"><?php echo $total_stamps; ?></span>
                <span class="analytic-label">Total Teaching Hours</span>
            </div>
            <div class="analytic-item">
                <span class="analytic-val" style="color: var(--gold);">
                    <?php 
                        if($total_stamps >= 50) echo "Elite Scholar";
                        elseif($total_stamps >= 20) echo "Master Tutor";
                        elseif($total_stamps >= 10) echo "Senior Mentor";
                        else echo "Rising Star";
                    ?>
                </span>
                <span class="analytic-label">Tutor Prestige Rank</span>
            </div>
            <div class="analytic-item">
                <span class="analytic-val"><?php echo count($subject_data); ?></span>
                <span class="analytic-label">Active Subjects</span>
            </div>
            <div class="analytic-item">
                <span class="analytic-val" style="font-size: 1.2rem; margin-top: 10px;">1H = 1 STAMP</span>
                <span class="analytic-label">Reward Standard</span>
            </div>
        </div>

        <div class="sheets-stack">
            <?php foreach ($subject_data as $subject => $count): ?>
                <div class="stamp-sheet">
                    <div class="sheet-info">
                        <p>Academic Passport</p>
                        <h3><?php echo htmlspecialchars($subject); ?> Mastery</h3>
                    </div>

                    <div class="stamps-wrapper">
                        <?php 
                        // Show a grid of at least 10 slots
                        $slots_to_show = max(10, $count + 2);
                        for ($i = 1; $i <= $slots_to_show; $i++): 
                        ?>
                            <div class="stamp-slot">
                                <?php if ($i <= $count): ?>
                                    <div class="stamp">
                                        <div class="stamp-shimmer"></div>
                                        <i class="fa-solid fa-fire-burner"></i>
                                    </div>
                                <?php else: ?>
                                    <div style="font-size: 1.5rem; color: #e2e8f0;"><i class="fa-solid fa-fingerprint"></i></div>
                                <?php endif; ?>
                                <span class="slot-label"><?php echo $i; ?> Hour</span>
                            </div>
                        <?php endfor; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="tip-card">
            <i class="fa-solid fa-certificate"></i>
            <div>
                <h4>Official Recognition</h4>
                <p>These digital stamps serve as the primary record for your teaching contribution. Once you reach specific university milestones, you are eligible to claim a high-quality physical <strong>Certificate of Excellence</strong> from the Peer Tutoring Management Office.</p>
            </div>
        </div>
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