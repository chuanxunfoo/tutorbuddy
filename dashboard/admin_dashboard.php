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

$admin_id = (int)$_SESSION['user_id'];

/* =========================
   FETCH SYSTEM STATISTICS
========================= */
$tutor_count = 0; 
$tutee_count = 0; 
$pending_users = 0;

// Fetch User Stats
$res = $conn->query("SELECT role, is_approved, COUNT(*) as cnt FROM users GROUP BY role, is_approved");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        if ($row['is_approved'] == 0 && $row['role'] !== 'admin') {
            $pending_users += $row['cnt'];
        } else if ($row['is_approved'] == 1) {
            if ($row['role'] == 'tutor') $tutor_count += $row['cnt'];
            if ($row['role'] == 'tutee') $tutee_count += $row['cnt'];
        }
    }
}

// Session stats — unique events (group sessions count once), same as tutor dashboard
$completed_sessions = tb_count_sessions($conn, 'admin', 0, "AND status='completed'");
$upcoming_sessions  = tb_count_sessions($conn, 'admin', 0, "AND status='scheduled'");


// Fetch Recent Registrations (Last 5)
$recent_users = array();
$res3 = $conn->query("SELECT user_id, full_name, role, created_at, is_approved FROM users WHERE role != 'admin' ORDER BY created_at DESC LIMIT 5");
if ($res3) {
    while($row = $res3->fetch_assoc()) {
        $recent_users[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | TutorBuddy</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    
    <style>
        /* =========================
           ADMIN DESIGN (CRIMSON/BURGUNDY)
        ========================= */
        :root {
            --primary: #e11d48;       /* Crimson Red */
            --primary-dark: #be123c; 
            --primary-soft: #ffe4e6; 
            --bg-main: #f8fafc;
            --surface: #ffffff;
            --border-color: #e2e8f0;
            --text-main: #0f172a;
            --text-muted: #64748b;
            
            --sidebar-bg: linear-gradient(180deg, #4c0519 0%, #881337 100%);    /* Deep Burgundy */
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
        }

        * { margin: 0; padding: 0; box-sizing: border-box; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--bg-main); color: var(--text-main); -webkit-font-smoothing: antialiased; overflow-x: hidden; }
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
        
        /* --- HERO BANNER (IMMERSIVE & CENTERED) --- */
        .hero-banner {
            position: relative; 
            background: linear-gradient(135deg, rgba(76, 5, 25, 0.85) 0%, rgba(225, 29, 72, 0.8) 100%), 
                        url('https://images.unsplash.com/photo-1551434678-e076c223a692?auto=format&fit=crop&w=2000&q=80') center/cover no-repeat;
            color: white; padding: 60px 40px; border-radius: 28px; margin-bottom: 40px; box-shadow: var(--shadow-lg); overflow: hidden; 
            display: flex; flex-direction: column; align-items: center; text-align: center;
        }
        
        .hero-banner::before {
            content: "\f085"; /* FontAwesome Cogs */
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

        /* --- BENTO STATS GRID --- */
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 24px; margin-bottom: 40px; }
        .stat-card { 
            background: var(--surface); padding: 28px; border-radius: 24px; 
            border: 1px solid var(--border-color); border-bottom: 4px solid var(--primary); 
            display: flex; align-items: center; gap: 20px; box-shadow: var(--shadow-sm); position: relative;
        }
        .stat-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-md); border-color: #fca5a5; }
        
        .stat-icon { width: 60px; height: 60px; border-radius: 16px; background: var(--primary-soft); color: var(--primary); display: flex; align-items: center; justify-content: center; font-size: 1.8rem; }
        .stat-info { display: flex; flex-direction: column; }
        .stat-info h3 { font-size: 0.8rem; font-weight: 800; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 4px; }
        .stat-info p { font-size: 2.2rem; font-weight: 900; color: var(--text-main); margin: 0; line-height: 1; }
        
        .stat-alert { border-bottom-color: #f59e0b; }
        .stat-alert .stat-icon { background: #fef3c7; color: #d97706; }
        .stat-success { border-bottom-color: #10b981; }
        .stat-success .stat-icon { background: #d1fae5; color: #10b981; }

        /* --- DASHBOARD SECTIONS --- */
        .dashboard-columns { display: grid; grid-template-columns: 2fr 1fr; gap: 30px; align-items: start; }
        @media (max-width: 1024px) { .dashboard-columns { grid-template-columns: 1fr; } }
        
        .section-card { background: var(--surface); border: 1px solid var(--border-color); border-radius: 28px; padding: 35px; box-shadow: var(--shadow-md); }
        .section-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; }
        .section-header h2 { font-size: 1.3rem; font-weight: 800; color: var(--text-main); display: flex; align-items: center; gap: 12px; margin: 0;}
        .section-header h2 i { color: var(--primary); background: var(--primary-soft); padding: 10px; border-radius: 12px; font-size: 1.1rem; }
        
        /* Table */
        table { width: 100%; border-collapse: separate; border-spacing: 0; }
        th { text-align: left; padding: 0 15px 12px; font-size: 0.75rem; font-weight: 800; color: var(--text-muted); text-transform: uppercase; border-bottom: 2px dashed var(--border-color); letter-spacing: 0.05em;}
        td { padding: 20px 15px; font-size: 0.9rem; font-weight: 600; border-bottom: 1px solid #f8fafc; vertical-align: middle; }
        tbody tr { transition: 0.2s; }
        tbody tr:hover { background: #fcfdfa; transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.02); border-radius: 12px; }
        
        .role-badge { padding: 6px 14px; border-radius: 100px; font-size: 0.75rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em; }
        .role-tutor { background: #eff6ff; color: #2563eb; }
        .role-tutee { background: #fffbeb; color: #d97706; }
        
        .status-badge { padding: 6px 14px; border-radius: 100px; font-size: 0.75rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em; }
        .status-approved { background: #dcfce7; color: #16a34a; }
        .status-pending { background: #fee2e2; color: #dc2626; }

        /* Quick Actions */
        .action-grid { display: flex; flex-direction: column; gap: 16px; }
        .action-btn { 
            display: flex; align-items: center; gap: 16px; padding: 20px; 
            background: var(--bg-main); border: 1px solid var(--border-color); border-radius: 16px; 
            text-decoration: none; color: var(--text-main); font-weight: 700; font-size: 0.95rem; transition: 0.3s; 
        }
        .action-btn i { font-size: 1.4rem; color: var(--primary-dark); width: 30px; text-align: center; }
        .action-btn:hover { border-color: var(--primary); background: #fff; transform: translateY(-3px); box-shadow: var(--shadow-sm); }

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
            <a href="admin_dashboard.php" class="nav-item active"><i class="fa-solid fa-chart-pie"></i> <span>Dashboard</span></a>
            <a href="admin_users.php" class="nav-item"><i class="fa-solid fa-users"></i> <span>Manage Users</span></a>
            <a href="admin_availability.php" class="nav-item"><i class="fa-solid fa-clock"></i> <span>Availability</span></a>
            <a href="admin_sessions.php" class="nav-item"><i class="fa-solid fa-calendar-check"></i> <span>Sessions</span></a>
            <a href="admin_reports.php" class="nav-item"><i class="fa-solid fa-file-lines"></i> <span>Reports</span></a>
            <a href="admin_results.php" class="nav-item"><i class="fa-solid fa-chart-line"></i> <span>Exam Results</span></a>
            <a href="admin_data.php" class="nav-item"><i class="fa-solid fa-shield-halved"></i> <span>Data Control</span></a>
            <a href="admin_evaluation.php" class="nav-item"><i class="fa-solid fa-star"></i> <span>Evaluations</span></a>
            <a href="admin_achievements.php" class="nav-item"><i class="fa-solid fa-trophy"></i> <span>Achievements</span></a>
        </nav>
        
        <div class="nav-footer">
            <a href="../auth/logout.php" class="nav-item" style="color: #fb7185;"><i class="fa-solid fa-power-off"></i> <span>Logout</span></a>
        </div>
    </aside>

    <main class="main-content">
        <div class="header-section">
            <h1>Admin Control Panel</h1>
            <p>Manage users, oversee mentoring sessions, and monitor system health.</p>
        </div>

        <section class="hero-banner">
            <div class="hero-icon"><i class="fa-solid fa-shield-halved"></i></div>
            <h2>System Overview</h2>
            <p>Welcome back to the command center. Review today's active sessions, pending approvals, and overall platform statistics.</p>
        </section>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon"><i class="fa-solid fa-chalkboard-user"></i></div>
                <div class="stat-info">
                    <h3>Active Tutors</h3>
                    <p><?php echo $tutor_count; ?></p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon" style="background:#fffbeb; color:#d97706;"><i class="fa-solid fa-user-graduate"></i></div>
                <div class="stat-info">
                    <h3>Active Tutees</h3>
                    <p><?php echo $tutee_count; ?></p>
                </div>
            </div>

            <div class="stat-card <?php echo ($pending_users > 0) ? 'stat-alert' : ''; ?>">
                <div class="stat-icon"><i class="fa-solid fa-user-clock"></i></div>
                <div class="stat-info">
                    <h3>Pending Approvals</h3>
                    <p><?php echo $pending_users; ?></p>
                </div>
            </div>

            <div class="stat-card stat-success">
                <div class="stat-icon"><i class="fa-solid fa-check-double"></i></div>
                <div class="stat-info">
                    <h3>Completed Sessions</h3>
                    <p><?php echo $completed_sessions; ?></p>
                </div>
            </div>
        </div>

        <div class="dashboard-columns">
            
            <div class="section-card">
                <div class="section-header">
                    <h2><i class="fa-solid fa-clock-rotate-left"></i> Recent Registrations</h2>
                    <a href="admin_users.php" style="font-size:0.85rem; font-weight:800; color:var(--primary); text-decoration:none; padding: 6px 14px; background: var(--primary-soft); border-radius: 100px;">View All</a>
                </div>
                
                <div style="overflow-x: auto;">
                    <?php if (empty($recent_users)): ?>
                        <div style="text-align:center; padding: 40px; color:var(--text-muted); font-weight: 600;">No recent registrations.</div>
                    <?php else: ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>User Name</th>
                                    <th>Role</th>
                                    <th>Date Joined</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($recent_users as $ru): ?>
                                    <tr>
                                        <td style="color:var(--text-main); font-weight:800;"><?php echo htmlspecialchars($ru['full_name']); ?></td>
                                        <td>
                                            <span class="role-badge <?php echo ($ru['role'] == 'tutor') ? 'role-tutor' : 'role-tutee'; ?>">
                                                <?php echo htmlspecialchars($ru['role']); ?>
                                            </span>
                                        </td>
                                        <td style="color: var(--text-muted); font-weight: 600;"><?php echo date("d M Y", strtotime($ru['created_at'])); ?></td>
                                        <td>
                                            <span class="status-badge <?php echo ($ru['is_approved'] == 1) ? 'status-approved' : 'status-pending'; ?>">
                                                <?php echo ($ru['is_approved'] == 1) ? 'Approved' : 'Pending'; ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>

            <div class="section-card">
                <div class="section-header">
                    <h2><i class="fa-solid fa-bolt"></i> Quick Actions</h2>
                </div>
                <div class="action-grid">
                    <a href="admin_users.php" class="action-btn">
                        <i class="fa-solid fa-user-check"></i>
                        Review Pending Users
                        <?php if($pending_users > 0): ?>
                            <span style="margin-left:auto; background:var(--primary); color:white; padding:4px 12px; border-radius:100px; font-size:0.75rem; font-weight: 800;"><?php echo $pending_users; ?> New</span>
                        <?php endif; ?>
                    </a>
                    <a href="admin_account.php" class="action-btn">
                        <i class="fa-solid fa-shield-halved"></i>
                        Security &amp; Database Backup
                    </a>
                    <a href="admin_availability.php" class="action-btn">
                        <i class="fa-solid fa-clock"></i>
                        Browse Weekly Availability
                    </a>
                    <a href="admin_sessions.php" class="action-btn">
                        <i class="fa-solid fa-calendar-days"></i>
                        Monitor Active Sessions
                    </a>
                    <a href="admin_reports.php" class="action-btn">
                        <i class="fa-solid fa-chart-pie"></i>
                        Generate System Report
                    </a>
                    <a href="admin_evaluation.php" class="action-btn">
                        <i class="fa-solid fa-star-half-stroke"></i>
                        Review Feedback
                    </a>
                </div>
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