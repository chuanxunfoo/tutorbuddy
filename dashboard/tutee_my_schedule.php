<?php
session_start();
include("../config/db.php");

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* =========================
   SECURITY CHECK
========================= */
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'tutee') {
    header("Location: ../auth/login.php");
    exit();
}

$tutee_id = (int) $_SESSION['user_id'];

/* =========================
   FETCH EVALUATED SESSIONS
========================= */
$evaluatedSessions = array();
$evalStmt = $conn->prepare("SELECT session_id FROM tutor_evaluations WHERE tutee_id=?");
$evalStmt->bind_param("i", $tutee_id);
$evalStmt->execute();
$evalStmt->bind_result($eval_sid);
while ($evalStmt->fetch()) {
    $evaluatedSessions[] = (int)$eval_sid;
}
$evalStmt->close();

/* =========================
   FETCH ALL SESSIONS
========================= */
$sessions = array();
$pending_feedback_count = 0;
$upcoming_sessions_count = 0; // NEW: Track scheduled sessions for the notification

$stmt = $conn->prepare("
    SELECT 
        ts.session_id,
        ts.group_id,
        ts.session_date,
        ts.start_time,
        ts.end_time,
        ts.subject,
        ts.venue,
        ts.status,
        IFNULL(ts.attendance_status, 'present') as att_status,
        u.full_name,
        u.profile_image
    FROM tutor_sessions ts
    JOIN users u ON ts.tutor_id = u.user_id
    WHERE ts.tutee_id = ?
    ORDER BY ts.session_date DESC, ts.start_time DESC
");
$stmt->bind_param("i", $tutee_id);
$stmt->execute();
$stmt->bind_result($sid, $group_id, $date, $start, $end, $subject, $venue, $status, $att_status, $tutor_name, $tutor_img);

while ($stmt->fetch()) {
    $is_evaluated = in_array($sid, $evaluatedSessions);
    
    // If absent, they don't need to give feedback
    $needs_feedback = ($status === 'completed' && $att_status !== 'absent' && !$is_evaluated);
    
    if ($needs_feedback) $pending_feedback_count++;
    
    // NEW: Count scheduled sessions to trigger the bell notification
    if ($status === 'scheduled') {
        $upcoming_sessions_count++;
    }

    // Override display status if absent
    $display_status = ($att_status === 'absent') ? 'absent' : $status;

    $sessions[] = array(
        "sid"             => $sid,
        "type"            => $group_id ? "Group" : "1-on-1",
        "date"            => date("M d, Y", strtotime($date)),
        "time"            => date("h:i A", strtotime($start)) . " - " . date("h:i A", strtotime($end)),
        "subject"         => $subject,
        "venue"           => $venue,
        "status"          => $display_status, // Use the overridden status for styling
        "raw_status"      => $status, // Keep raw status for filtering logic
        "tutor"           => $tutor_name,
        "tutor_img"       => !empty($tutor_img) ? "../uploads/profile/".$tutor_img : "../assets/default_profile.png",
        "needs_feedback"  => $needs_feedback,
        "is_evaluated"    => $is_evaluated
    );
}
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Schedule | TutorBuddy</title>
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
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--background); color: var(--text-main); -webkit-font-smoothing: antialiased; overflow-x: hidden; }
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
        
        /* --- NEW: NOTIFICATION BELL WITH SWAY ANIMATION --- */
        @keyframes bell-sway {
            0% { transform: rotate(0); }
            15% { transform: rotate(15deg); }
            30% { transform: rotate(-15deg); }
            45% { transform: rotate(10deg); }
            60% { transform: rotate(-10deg); }
            75% { transform: rotate(5deg); }
            85% { transform: rotate(-5deg); }
            100% { transform: rotate(0); }
        }

        .nav-badge-bell { 
            color: #ef4444; 
            margin-left: auto; 
            font-size: 1.1rem !important; 
            animation: bell-sway 2s infinite ease-in-out;
            transform-origin: top center;
            filter: drop-shadow(0 0 6px rgba(239, 68, 68, 0.5));
        }
        .sidebar.collapsed .nav-badge-bell { display: none; }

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

        /* --- HERO BANNER (IMMERSIVE) --- */
        .hero-banner {
            position: relative;
            background: linear-gradient(135deg, rgba(66, 32, 6, 0.85) 0%, rgba(245, 158, 11, 0.8) 100%), 
                        url('https://images.unsplash.com/photo-1531482615713-2afd69097998?auto=format&fit=crop&w=2000&q=80') center/cover no-repeat;
            color: white; padding: 60px 40px; border-radius: 28px; margin-bottom: 40px;
            box-shadow: var(--shadow-lg); overflow: hidden; display: flex; flex-direction: column; align-items: center; text-align: center;
        }
        
        .hero-banner::before {
            content: "\f073"; /* FontAwesome Calendar */
            font-family: "Font Awesome 6 Free"; font-weight: 900; position: absolute;
            font-size: 12rem; color: white; opacity: 0.05; right: -20px; bottom: -40px; transform: rotate(-15deg); pointer-events: none;
        }

        .hero-icon {
            width: 60px; height: 60px; background: rgba(255, 255, 255, 0.2); backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.4); border-radius: 18px; display: flex; align-items: center; justify-content: center;
            font-size: 1.8rem; color: #fff; margin-bottom: 20px; z-index: 1;
        }

        .hero-banner h2 { font-size: 1.8rem; font-weight: 800; margin-bottom: 12px; letter-spacing: -0.01em; position: relative; z-index: 1;}
        .hero-banner p { color: #fef3c7; font-size: 1.05rem; font-weight: 500; max-width: 600px; margin: 0 auto; line-height: 1.6; position: relative; z-index: 1;}

        /* --- QUICK FILTER TABS --- */
        .filter-container { display: flex; gap: 12px; margin-bottom: 25px; flex-wrap: wrap; align-items: center; }
        .filter-btn { 
            padding: 12px 20px; border-radius: 14px; border: 1.5px solid var(--border); background: white;
            font-size: 0.9rem; font-weight: 700; color: var(--text-muted); cursor: pointer; display: flex; align-items: center; gap: 8px;
            transition: 0.2s; box-shadow: var(--shadow-sm);
        }
        .filter-btn:hover { border-color: var(--primary); color: var(--text-main); transform: translateY(-2px);}
        .filter-btn.active { background: var(--primary-light); border-color: var(--primary); color: var(--primary-dark); box-shadow: 0 4px 12px rgba(245, 158, 11, 0.15);}
        .feedback-badge { background: #ef4444; color: white; font-size: 0.7rem; font-weight: 800; padding: 2px 8px; border-radius: 100px; margin-left: 4px; box-shadow: 0 2px 4px rgba(239, 68, 68, 0.3);}

        /* --- TABLE SECTION --- */
        .section-card { background: var(--surface); border: 1px solid var(--border); border-radius: 28px; box-shadow: var(--shadow-md); margin-bottom: 40px; overflow: hidden; }
        .section-title { padding: 24px 30px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px;}
        .section-title h2 { font-size: 1.3rem; font-weight: 800; display: flex; align-items: center; gap: 12px; color: var(--text-main); margin: 0;}
        .section-title h2 i { color: var(--primary-dark); background: var(--primary-light); padding: 10px; border-radius: 12px; font-size: 1.1rem;}

        /* Live Search Bar */
        .search-container { position: relative; width: 100%; max-width: 350px; }
        .search-container i { position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: var(--primary); font-size: 1rem; }
        .search-bar { 
            width: 100%; padding: 12px 20px 12px 45px; border-radius: 14px; border: 1.5px solid var(--border); 
            background: var(--background); font-size: 0.9rem; font-weight: 600; outline: none; color: var(--text-main); 
            font-family: inherit; transition: 0.3s;
        }
        .search-bar:focus { border-color: var(--primary); box-shadow: 0 0 0 4px var(--primary-light); background: #fff;}

        .table-container { width: 100%; overflow-x: auto; }
        .table { width: 100%; border-collapse: collapse; min-width: 1000px; }
        .table th { text-align: left; padding: 18px 30px; font-size: 0.75rem; font-weight: 800; color: var(--text-muted); text-transform: uppercase; background: var(--background); border-bottom: 1px solid var(--border); letter-spacing: 0.05em;}
        .table td { padding: 24px 30px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; font-size: 0.95rem;}
        tbody tr { transition: 0.2s; }
        tbody tr:hover { background: #fcfdfa; } /* Slight warm tint */

        .user-row { display: flex; align-items: center; gap: 14px; }
        .avatar { width: 42px; height: 42px; border-radius: 50%; object-fit: cover; border: 2px solid var(--primary-light); }
        
        .time-date { font-weight: 800; display: block; margin-bottom: 4px; color: var(--text-main); }
        .time-span { font-size: 0.85rem; color: var(--text-muted); font-weight: 600; display: flex; align-items: center; gap: 6px; }

        .type-badge { font-size: 0.75rem; font-weight: 800; color: var(--primary-dark); background: var(--primary-light); padding: 6px 12px; border-radius: 100px; text-transform: uppercase; letter-spacing: 0.05em; display: inline-block;}

        .status-pill { padding: 6px 14px; border-radius: 100px; font-size: 0.75rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em; display: inline-flex; align-items: center; gap: 6px;}
        .status-scheduled { background: var(--primary-light); color: var(--primary-dark); }
        .status-completed { background: #dcfce7; color: #16a34a; }
        .status-cancelled { background: #f1f5f9; color: #64748b; }
        .status-absent { background: #fee2e2; color: #dc2626; }

        .btn-eval { background: #10b981; color: white; padding: 10px 18px; border-radius: 12px; font-weight: 800; text-decoration: none; font-size: 0.85rem; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 12px rgba(16, 185, 129, 0.2); transition: 0.2s;}
        .btn-eval:hover { background: #059669; transform: translateY(-2px); box-shadow: 0 6px 15px rgba(16, 185, 129, 0.3);}
        .evaluated { color: #10b981; font-weight: 800; font-size: 0.85rem; display: inline-flex; align-items: center; gap: 6px;}

        .empty-state { text-align: center; padding: 60px 20px; color: var(--text-muted); }
        .empty-state i { font-size: 3.5rem; margin-bottom: 20px; color: var(--primary); opacity: 0.3; }
        .empty-state h3 { font-size: 1.5rem; color: var(--text-main); font-weight: 800; margin-bottom: 10px;}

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
            <a href="tutee_guidelines.php" class="nav-item"><i class="fa-solid fa-book-open"></i> <span>Guidelines</span></a>
            <a href="tutee_availability.php" class="nav-item"><i class="fa-solid fa-clock"></i> <span>Availability</span></a>
            <a href="connect.php" class="nav-item"><i class="fa-solid fa-users"></i> <span>Find Tutor</span></a>
            
            <a href="tutee_my_schedule.php" class="nav-item active">
                <i class="fa-solid fa-calendar-check"></i> <span>My Learning</span>
                <?php if ($upcoming_sessions_count > 0): ?>
                    <i class="fa-solid fa-bell nav-badge-bell"></i>
                <?php endif; ?>
            </a>
            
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
            <h1>My Schedule</h1>
            <p>Monitor your upcoming commitments and academic progress.</p>
        </div>

        <section class="hero-banner">
            <div class="hero-icon"><i class="fa-solid fa-calendar-check"></i></div>
            <h2>Session Management Hub</h2>
            <p>View all your confirmed tutoring sessions, check venue details, and provide essential feedback to your peer mentors after every completed class.</p>
        </section>

        <div class="filter-container">
            <button class="filter-btn active" onclick="setFilter('all', this)"><i class="fa-solid fa-layer-group"></i> All Sessions</button>
            <button class="filter-btn" onclick="setFilter('pending', this)">
                <i class="fa-solid fa-comment-dots"></i> Pending Feedback
                <?php if($pending_feedback_count > 0): ?>
                    <span class="feedback-badge"><?php echo $pending_feedback_count; ?></span>
                <?php endif; ?>
            </button>
            <button class="filter-btn" onclick="setFilter('scheduled', this)"><i class="fa-solid fa-calendar-day"></i> Upcoming</button>
            <button class="filter-btn" onclick="setFilter('completed', this)"><i class="fa-solid fa-check-double"></i> Completed</button>
        </div>

        <section class="section-card">
            <div class="section-title">
                <h2><i class="fa-solid fa-list-check"></i> Learning Roster</h2>
                <div class="search-container">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" id="liveSearch" class="search-bar" placeholder="Search by tutor, subject, or venue..." onkeyup="applyFilters()">
                </div>
            </div>
            
            <div class="table-container">
                <table class="table" id="sessionTable">
                    <thead>
                        <tr>
                            <th>Tutor</th>
                            <th>Subject</th>
                            <th>Schedule</th>
                            <th>Location</th>
                            <th>Type</th>
                            <th>Status</th>
                            <th>Evaluation</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(empty($sessions)): ?>
                            <tr id="empty-state-row">
                                <td colspan="7" style="border: none;">
                                    <div class="empty-state">
                                        <i class="fa-regular fa-folder-open"></i>
                                        <h3>No Sessions Found</h3>
                                        <p>You don't have any recorded sessions right now.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <tr id="no-results-row" style="display: none;">
                                <td colspan="7" style="border: none;">
                                    <div class="empty-state">
                                        <i class="fa-solid fa-magnifying-glass"></i>
                                        <h3>No Matching Data</h3>
                                        <p>Try adjusting your search or filter criteria.</p>
                                    </div>
                                </td>
                            </tr>

                            <?php foreach ($sessions as $s): ?>
                            <tr class="session-row" 
                                data-status="<?php echo $s['raw_status']; ?>" 
                                data-feedback="<?php echo $s['needs_feedback'] ? 'true' : 'false'; ?>">
                                <td>
                                    <div class="user-row">
                                        <img src="<?php echo htmlspecialchars($s['tutor_img']); ?>" class="avatar">
                                        <strong style="color: var(--text-main); font-size: 1rem;"><?php echo htmlspecialchars($s['tutor']); ?></strong>
                                    </div>
                                </td>
                                <td style="font-weight: 800; color: var(--primary-dark);"><?php echo htmlspecialchars($s['subject']); ?></td>
                                <td>
                                    <span class="time-date"><?php echo $s['date']; ?></span>
                                    <span class="time-span"><i class="fa-regular fa-clock"></i> <?php echo $s['time']; ?></span>
                                </td>
                                <td style="color: var(--text-muted); font-weight: 600;"><i class="fa-solid fa-map-pin" style="color: var(--primary); margin-right: 6px;"></i> <?php echo htmlspecialchars($s['venue']); ?></td>
                                <td><span class="type-badge"><?php echo $s['type']; ?></span></td>
                                <td><span class="status-pill status-<?php echo strtolower($s['status']); ?>"><?php echo ucfirst($s['status']); ?></span></td>
                                <td>
                                    <?php if ($s['needs_feedback']): ?>
                                        <a href="tutee_evaluation.php?session_id=<?php echo $s['sid']; ?>" class="btn-eval">
                                            <i class="fa-solid fa-pen-to-square"></i> Feedback
                                        </a>
                                    <?php elseif ($s['is_evaluated']): ?>
                                        <span class="evaluated"><i class="fa-solid fa-circle-check"></i> Reviewed</span>
                                    <?php else: ?>
                                        <span style="color: var(--text-muted); font-weight: 600; opacity: 0.5;">¡ª</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>

<script>
// State variables to combine Button Filter and Text Search
let currentFilter = 'all';

function setFilter(filterType, btn) {
    // Update active button UI
    const btns = document.querySelectorAll('.filter-btn');
    btns.forEach(b => b.classList.remove('active'));
    btn.classList.add('active');

    // Update state and apply
    currentFilter = filterType;
    applyFilters();
}

function applyFilters() {
    const rows = document.querySelectorAll('.session-row');
    const query = document.getElementById('liveSearch').value.toLowerCase();
    let hasVisibleRows = false;

    rows.forEach(row => {
        const status = row.getAttribute('data-status'); 
        const feedback = row.getAttribute('data-feedback'); 
        const text = row.textContent.toLowerCase();

        // 1. Check Button Filter Logic
        let matchesFilter = false;
        if (currentFilter === 'all') {
            matchesFilter = true;
        } else if (currentFilter === 'pending') {
            matchesFilter = (feedback === 'true');
        } else if (currentFilter === 'scheduled') {
            matchesFilter = (status === 'scheduled');
        } else if (currentFilter === 'completed') {
            matchesFilter = (status === 'completed');
        }

        // 2. Check Text Search Logic
        let matchesSearch = text.includes(query);

        // 3. Apply Visibility
        if (matchesFilter && matchesSearch) {
            row.style.display = '';
            hasVisibleRows = true;
        } else {
            row.style.display = 'none';
        }
    });

    // Handle "No Results" row visibility
    const noResultsRow = document.getElementById('no-results-row');
    const emptyStateRow = document.getElementById('empty-state-row'); // If completely empty from DB
    
    if (noResultsRow && !emptyStateRow) {
        noResultsRow.style.display = hasVisibleRows ? 'none' : 'table-row';
    }
}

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