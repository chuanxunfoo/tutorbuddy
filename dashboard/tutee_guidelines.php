<?php
session_start();
include("../config/db.php");

// This check allows the tutee session to exist alongside a tutor session
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'tutee') {
    header("Location: ../auth/login.php");
    exit();
}

$tutee_id = (int)$_SESSION['user_id'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tutee Guidelines | TutorBuddy</title>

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
            
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.05);
            --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.05), 0 2px 4px -1px rgba(0,0,0,0.03);
            --shadow-lg: 0 10px 25px -3px rgba(0,0,0,0.05), 0 4px 6px -2px rgba(0,0,0,0.03);
            --shadow-hover: 0 20px 25px -5px rgba(245, 158, 11, 0.15), 0 10px 10px -5px rgba(245, 158, 11, 0.05);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--background); color: var(--text-main); -webkit-font-smoothing: antialiased; }

        .layout { display: flex; min-height: 100vh; }

        /* --- SIDEBAR --- */
        .sidebar { 
            width: var(--sidebar-width); background: var(--sidebar-bg); color: var(--sidebar-text); 
            display: flex; flex-direction: column; padding: 32px 20px; position: fixed;
            height: 100vh; z-index: 1000; box-shadow: 4px 0 20px rgba(245, 158, 11, 0.15);
        }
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
        .main-content { flex: 1; padding: 40px 5%; margin-left: var(--sidebar-width); width: 100%; }
        .layout.sidebar-collapsed .main-content { margin-left: var(--sidebar-collapsed-width); }

        .header-section { margin-bottom: 32px; }
        .header-section h1 { font-size: 2.2rem; font-weight: 800; color: var(--text-main); letter-spacing: -0.02em; }
        .header-section p { color: var(--text-muted); font-size: 1.05rem; font-weight: 500; margin-top: 4px; }

        /* --- HERO BANNER (IMMERSIVE) --- */
        .hero-banner {
            position: relative;
            background: linear-gradient(135deg, rgba(66, 32, 6, 0.85) 0%, rgba(245, 158, 11, 0.8) 100%), 
                        url('https://images.unsplash.com/photo-1523240795612-9a054b0db644?auto=format&fit=crop&w=2000&q=80') center/cover no-repeat;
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
            content: "\f518"; /* FontAwesome book-open icon */
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            position: absolute;
            font-size: 14rem;
            color: white;
            opacity: 0.08;
            left: -20px;
            top: -40px;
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
        .hero-banner p { color: #fef3c7; font-size: 1.05rem; font-weight: 500; max-width: 700px; margin: 0 auto; line-height: 1.6; position: relative; z-index: 1;}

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

        .icon-amber { background: #fef3c7; color: #d97706; }
        .icon-emerald { background: #d1fae5; color: #059669; }
        .icon-rose { background: #ffe4e6; color: #e11d48; }
        .icon-blue { background: #e0e7ff; color: #4f46e5; }
        .icon-purple { background: #f3e8ff; color: #7e22ce; }
        .icon-cyan { background: #cffafe; color: #0891b2; }
        .icon-teal { background: #ccfbf1; color: #0d9488; }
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
            <a href="tutee_dashboard.php" class="nav-item"><i class="fa-solid fa-house"></i> <span>Dashboard</span></a>
            <a href="tutee_guidelines.php" class="nav-item active"><i class="fa-solid fa-book-open"></i> <span>Guidelines</span></a>
            <a href="tutee_availability.php" class="nav-item"><i class="fa-solid fa-clock"></i> <span>Availability</span></a>
            <a href="connect.php" class="nav-item"><i class="fa-solid fa-users"></i> <span>Find Tutor</span></a>
            <a href="tutee_my_schedule.php" class="nav-item"><i class="fa-solid fa-calendar-check"></i> <span>My Learning</span></a>
            <a href="tutee_requests.php" class="nav-item"><i class="fa-solid fa-envelope"></i> <span>Requests</span></a>
            <a href="tutee_evaluation.php" class="nav-item"><i class="fa-solid fa-star"></i> <span>Evaluation</span></a>
        </nav>
        <div class="nav-footer">
            <a href="tutee_profile.php" class="nav-item"><i class="fa-solid fa-user-circle"></i> <span>Profile Settings</span></a>
            <a href="../auth/logout.php" class="nav-item" style="color: #713f12;"><i class="fa-solid fa-door-open"></i> <span>Logout</span></a>
        </div>
    </aside>

    <main class="main-content">
        <div class="header-section">
            <h1>Learning Guidelines</h1>
            <p>Ensure a successful tutoring experience by following these simple rules.</p>
        </div>

        <section class="hero-banner">
            <div class="hero-icon"><i class="fa-solid fa-graduation-cap"></i></div>
            <h2>Be a Responsible Learner</h2>
            <p>Your commitment, preparation, and attitude form the foundation of a highly effective peer-to-peer mentorship session.</p>
        </section>

        <div class="guidelines-grid">
            <div class="guide-card">
                <div class="icon-box icon-blue"><i class="fa-solid fa-handshake"></i></div>
                <h3>1. Mutual Respect</h3>
                <p>Always respect your tutor's time and expertise. Communicate politely and professionally during all interactions.</p>
            </div>

            <div class="guide-card">
                <div class="icon-box icon-amber"><i class="fa-solid fa-book-bookmark"></i></div>
                <h3>2. Academic Preparation</h3>
                <p>Review learning materials beforehand and identify the specific topics or questions you need help with.</p>
            </div>

            <div class="guide-card">
                <div class="icon-box icon-rose"><i class="fa-solid fa-ban"></i></div>
                <h3>3. No Class Skipping</h3>
                <p>You must not intentionally skip official classes and expect your peer tutors to reteach missed core content.</p>
            </div>

            <div class="guide-card">
                <div class="icon-box icon-emerald"><i class="fa-solid fa-clock"></i></div>
                <h3>4. Strict Punctuality</h3>
                <p>Arrive on time for every scheduled tutoring session to maximize the effectiveness of your learning hour.</p>
            </div>

            <div class="guide-card">
                <div class="icon-box icon-cyan"><i class="fa-solid fa-location-dot"></i></div>
                <h3>5. Approved Locations</h3>
                <p>For safety and focus, all peer tutoring sessions must be conducted <strong>on campus</strong> or via official online tools.</p>
            </div>

            <div class="guide-card">
                <div class="icon-box icon-purple"><i class="fa-solid fa-calendar-check"></i></div>
                <h3>6. Allowed Timeframes</h3>
                <p>Sessions are permitted only during regular academic hours: <strong>Monday¨CFriday, 8:30 AM ¨C 4:30 PM</strong>.</p>
            </div>

            <div class="guide-card">
                <div class="icon-box icon-teal"><i class="fa-solid fa-comment-slash"></i></div>
                <h3>7. Respect Boundaries</h3>
                <p>Tutors are fellow students. They are not required or expected to respond to academic queries outside of your scheduled sessions.</p>
            </div>

            <div class="guide-card">
                <div class="icon-box icon-pink"><i class="fa-solid fa-star-half-stroke"></i></div>
                <h3>8. Honest Evaluation</h3>
                <p>Evaluate your tutor fairly and honestly after completing sessions to help us maintain a high standard of peer education.</p>
            </div>
        </div>

        <div class="policy-notice">
            <i class="fa-solid fa-circle-exclamation"></i>
            <span>Failure to follow these guidelines may affect your eligibility to request future peer tutoring sessions and learning rewards.</span>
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