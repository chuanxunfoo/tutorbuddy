<?php
session_start();
include("../config/db.php");

// This check allows the tutor session to exist alongside a tutee session
if (!isset($_SESSION['tutor_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$tutor_id = (int)$_SESSION['tutor_id'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tutor Guidelines | TutorBuddy</title>

    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        :root {
            /* THEME: Bright Educational Cobalt Blue */
            --primary: #0062ff; 
            --primary-light: #e5f0ff;
            --primary-dark: #004acc;
            --accent: #00b4d8; 
            
            --surface: #ffffff;
            --background: #f4f7f9;
            --text-main: #0f172a;
            --text-muted: #64748b;
            --border: #e2e8f0;
            
            /* Deep, sleek academic navy for the sidebar */
            --sidebar-bg: linear-gradient(180deg, #0a192f 0%, #002b5e 100%);
            --sidebar-width: 280px;
            --sidebar-collapsed-width: 88px;
            
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.05);
            --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.05), 0 2px 4px -1px rgba(0,0,0,0.03);
            --shadow-lg: 0 10px 25px -3px rgba(0,0,0,0.05), 0 4px 6px -2px rgba(0,0,0,0.03);
            --shadow-hover: 0 20px 25px -5px rgba(0, 98, 255, 0.15), 0 10px 10px -5px rgba(0, 98, 255, 0.05);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--background); color: var(--text-main); -webkit-font-smoothing: antialiased; }

        .layout { display: flex; min-height: 100vh; }

        /* --- SIDEBAR --- */
        .sidebar { 
            width: var(--sidebar-width); background: var(--sidebar-bg); color: #fff; 
            display: flex; flex-direction: column; padding: 32px 20px; position: fixed;
            height: 100vh; z-index: 1000; border-right: 1px solid rgba(255,255,255,0.05);
        }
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
        .nav-item.active::before { content: ''; position: absolute; left: -20px; top: 20%; height: 60%; width: 4px; background: #fff; border-radius: 0 4px 4px 0; }

        .nav-footer { border-top: 1px solid rgba(255,255,255,0.1); padding-top: 20px; margin-top: auto; }

        /* --- MAIN CONTENT --- */
        .main-content { flex: 1; padding: 40px 5%; margin-left: var(--sidebar-width); width: 100%; }
        .layout.sidebar-collapsed .main-content { margin-left: var(--sidebar-collapsed-width); }

        .header-section { margin-bottom: 32px; }
        .header-section h1 { font-size: 2.2rem; font-weight: 800; color: var(--text-main); letter-spacing: -0.02em; }
        .header-section p { color: var(--text-muted); font-size: 1.05rem; font-weight: 500; margin-top: 4px; }

        /* --- HERO BANNER (IMMERSIVE) --- */
        .hero-banner {
            position: relative;
            background: linear-gradient(135deg, rgba(10, 25, 47, 0.85) 0%, rgba(0, 98, 255, 0.75) 100%), 
                        url('https://images.unsplash.com/photo-1524178232363-1fb2b075b655?auto=format&fit=crop&w=2000&q=80') center/cover no-repeat;
            color: white;
            padding: 60px 40px;
            border-radius: 28px;
            text-align: center;
            margin-bottom: 40px;
            box-shadow: var(--shadow-lg);
            overflow: hidden;
            display: flex; flex-direction: column; align-items: center; justify-content: center;
        }
        
        .hero-banner::before {
            content: "\f5da"; /* FontAwesome Book Reader icon */
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            position: absolute;
            font-size: 12rem;
            color: white;
            opacity: 0.05;
            right: -20px;
            bottom: -40px;
            transform: rotate(-15deg);
            pointer-events: none;
        }

        .hero-icon {
            width: 60px; height: 60px;
            background: rgba(255, 255, 255, 0.2);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.4);
            border-radius: 18px;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.8rem; margin-bottom: 20px; color: #fff;
        }

        .hero-banner h2 { font-size: 1.8rem; margin-bottom: 12px; font-weight: 800; letter-spacing: -0.01em; position: relative; z-index: 1;}
        .hero-banner p { color: #e2e8f0; font-size: 1.05rem; font-weight: 500; max-width: 700px; margin: 0 auto; line-height: 1.6; position: relative; z-index: 1;}

        /* --- GUIDELINES GRID --- */
        .guidelines-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 24px;
        }

        .guide-card {
            background: var(--surface);
            padding: 32px 24px;
            border-radius: 24px;
            border: 1px solid var(--border);
            position: relative;
            box-shadow: var(--shadow-sm);
            overflow: hidden;
            z-index: 1;
        }
        
        .guide-card::before {
            content: ''; position: absolute; top: 0; left: 0; width: 100%; height: 4px; 
            background: var(--primary); opacity: 0; transition: 0.3s ease;
        }
        
        .guide-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-hover); border-color: var(--primary-light); }
        .guide-card:hover::before { opacity: 1; }

        /* Colorful Accent Icons */
        .icon-box {
            width: 48px; height: 48px; border-radius: 14px;
            display: flex; align-items: center; justify-content: center;
            margin-bottom: 20px; font-size: 1.3rem; transition: transform 0.3s;
        }
        .guide-card:hover .icon-box { transform: scale(1.1) rotate(5deg); }

        .icon-blue { background: #e0e7ff; color: #4f46e5; }
        .icon-emerald { background: #d1fae5; color: #059669; }
        .icon-indigo { background: #e0e7ff; color: #4338ca; }
        .icon-rose { background: #ffe4e6; color: #e11d48; }
        .icon-amber { background: #fef3c7; color: #d97706; }
        .icon-teal { background: #ccfbf1; color: #0d9488; }
        .icon-purple { background: #f3e8ff; color: #7e22ce; }
        .icon-orange { background: #ffedd5; color: #ea580c; }
        .icon-cyan { background: #cffafe; color: #0891b2; }
        .icon-pink { background: #fce7f3; color: #db2777; }

        .guide-card h3 { font-size: 1.1rem; font-weight: 800; margin-bottom: 12px; color: var(--text-main); }
        .guide-card p { font-size: 0.95rem; line-height: 1.6; color: var(--text-muted); font-weight: 500;}

        /* --- NOTICE BOX --- */
        .policy-notice {
            margin-top: 40px;
            padding: 24px 30px;
            background: linear-gradient(to right, #fffbeb, #ffffff);
            border: 1px solid #fde68a;
            border-left: 6px solid #f59e0b;
            border-radius: 16px;
            color: #92400e;
            display: flex;
            align-items: center;
            gap: 20px;
            box-shadow: var(--shadow-sm);
        }
        .policy-notice i { font-size: 1.8rem; color: #f59e0b; }
        .policy-notice span { font-size: 0.95rem; font-weight: 600; line-height: 1.5; }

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
            <a href="tutor_guidelines.php" class="nav-item active"><i class="fa-solid fa-book-open"></i> <span>Guidelines</span></a>
            <a href="tutor_availability.php" class="nav-item"><i class="fa-solid fa-clock"></i> <span>Availability</span></a>
            <a href="connect.php" class="nav-item"><i class="fa-solid fa-user-plus"></i> <span>Find Tutees</span></a>
            <a href="tutor_my_schedule.php" class="nav-item"><i class="fa-solid fa-calendar-check"></i> <span>My Schedule</span></a>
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
            <h1>Tutor Guidelines</h1>
            <p>Please read carefully before conducting any tutoring sessions</p>
        </div>

        <section class="hero-banner">
            <div class="hero-icon"><i class="fa-solid fa-lightbulb"></i></div>
            <h2>Be a Tutor Who Inspires</h2>
            <p>Your professionalism, responsibility, and attitude directly impact your tutee¡¯s success.</p>
        </section>

        <div class="guidelines-grid">
            <div class="guide-card">
                <div class="icon-box icon-blue"><i class="fa-solid fa-handshake"></i></div>
                <h3>1. Professional Conduct</h3>
                <p>Respect your tutee.</p>
            </div>

            <div class="guide-card">
                <div class="icon-box icon-emerald"><i class="fa-solid fa-file-signature"></i></div>
                <h3>2. Administrative Duty</h3>
                <p>Fill out the peer-to-peer tutoring schedule form honestly.</p>
            </div>

            <div class="guide-card">
                <div class="icon-box icon-indigo"><i class="fa-solid fa-book-open-reader"></i></div>
                <h3>3. Preparation</h3>
                <p>Prepare in advance before tutoring your tutees.</p>
            </div>

            <div class="guide-card">
                <div class="icon-box icon-rose"><i class="fa-solid fa-person-chalkboard"></i></div>
                <h3>4. Seek Guidance</h3>
                <p>Consult your subject lecturer if you are not sure how to answer your tutee¡¯s questions.</p>
            </div>

            <div class="guide-card">
                <div class="icon-box icon-amber"><i class="fa-solid fa-hourglass-half"></i></div>
                <h3>5. Session Duration</h3>
                <p>Keep your tutoring session to 1 hour per session.</p>
            </div>

            <div class="guide-card">
                <div class="icon-box icon-teal"><i class="fa-solid fa-bullhorn"></i></div>
                <h3>6. Escalate Issues</h3>
                <p>Communicate with your subject lecturer or peer-to-peer tutoring lecturer in charge if your tutee is overly relying on you or is late with no good reason.</p>
            </div>

            <div class="guide-card">
                <div class="icon-box icon-purple"><i class="fa-solid fa-clock"></i></div>
                <h3>7. Punctuality</h3>
                <p>Be punctual for all tutoring sessions.</p>
            </div>

            <div class="guide-card">
                <div class="icon-box icon-orange"><i class="fa-solid fa-building-columns"></i></div>
                <h3>8. Venue & Timeframes</h3>
                <p>All tutoring sessions should be run on campus. You are advised to schedule your tutoring sessions between Monday and Friday (8:30am to 4:30pm).</p>
            </div>

            <div class="guide-card">
                <div class="icon-box icon-cyan"><i class="fa-solid fa-calendar-week"></i></div>
                <h3>9. Session Frequency</h3>
                <p>Keep your tutoring session to once a week so that you will have time to prepare for the next lesson.</p>
            </div>

            <div class="guide-card">
                <div class="icon-box icon-pink"><i class="fa-solid fa-scale-balanced"></i></div>
                <h3>10. Fair Evaluation</h3>
                <p>Assess your tutee's performance honestly.</p>
            </div>
        </div>

        <div class="policy-notice">
            <i class="fa-solid fa-circle-exclamation"></i>
            <span>Failure to follow these guidelines may result in removal from the peer tutoring programme and loss of certification or rewards.</span>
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