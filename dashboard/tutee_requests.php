<?php
session_start();
include("../config/db.php");

// Force strict Malaysia timezone
date_default_timezone_set('Asia/Kuala_Lumpur');

/* =========================
   SECURITY CHECK
========================= */
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'tutee') {
    header("Location: ../auth/login.php");
    exit();
}

$tutee_id = (int) $_SESSION['user_id'];

/* =========================
   FETCH TUTEE REQUESTS WITH REAL-TIME STATUS & MODIFIED TIMES
========================= */
$active_requests = array();
$archived_requests = array();
$notification_count = 0; // NEW: Track if tutor has updated any request statuses

// Using Intelligent Subquery to link the request to the actual modified session
$stmt = $conn->prepare("
    SELECT 
        tr.request_id,
        tr.subject,
        tr.status AS request_status,
        tr.preferred_date,
        tr.preferred_start,
        tr.preferred_end,
        tr.created_at,
        u.full_name AS tutor_name,
        u.profile_image AS tutor_img,
        ts.status AS session_status,
        ts.session_date,
        ts.start_time,
        ts.end_time,
        ts.venue
    FROM tutor_requests tr
    LEFT JOIN users u ON u.user_id = tr.tutor_id
    LEFT JOIN tutor_sessions ts ON ts.session_id = (
        SELECT session_id FROM tutor_sessions s
        WHERE s.tutee_id = tr.tutee_id 
          AND s.tutor_id = tr.tutor_id 
          AND s.subject = tr.subject
          AND tr.status != 'pending' -- Only look for a session if the request isn't pending anymore
        ORDER BY ABS(DATEDIFF(s.session_date, tr.preferred_date)) ASC
        LIMIT 1
    )
    WHERE tr.tutee_id = ?
    ORDER BY tr.created_at DESC
");

$stmt->bind_param("i", $tutee_id);
$stmt->execute();
$stmt->bind_result($rid, $sub, $req_st, $p_date, $p_start, $p_end, $created, $tutor_name, $tutor_img, $sess_st, $sess_date, $sess_start, $sess_end, $sess_venue);

$current_datetime = date('Y-m-d H:i:s');

while ($stmt->fetch()) {
    // If it's a pending request, there is no session date yet, so strictly use the requested date
    if ($req_st === 'pending') {
        $final_date = $p_date;
        $final_start = $p_start;
        $final_end = $p_end;
        $final_venue = "To Be Determined";
        $true_status = 'pending';
    } else {
        // Override requested times with actual session times if modified by tutor
        $final_date = $sess_date ? $sess_date : $p_date;
        $final_start = $sess_start ? $sess_start : $p_start;
        $final_end = $sess_end ? $sess_end : $p_end;
        $final_venue = $sess_venue ? $sess_venue : "TBD";
        // Determine the true status: if a session exists, its status overrides the request status
        $true_status = $sess_st ? $sess_st : $req_st;
    }

    $req_end_datetime = $final_date . ' ' . $final_end;

    // INTELLIGENT TIME CHECK:
    // If the session end time has passed in Malaysia time...
    if ($req_end_datetime < $current_datetime) {
        // And it wasn't explicitly cancelled or rejected...
        if ($true_status !== 'rejected' && $true_status !== 'cancelled') {
            // Force it to be Completed (or Expired if it was still pending)
            $true_status = ($true_status === 'pending') ? 'expired' : 'completed';
        }
    }

    $req = array(
        'id' => $rid,
        'subject' => $sub,
        'status' => $true_status,
        'date' => $final_date ? date("d M Y", strtotime($final_date)) : "Flexible Date",
        'time' => ($final_start && $final_end) ? substr($final_start,0,5) . " - " . substr($final_end,0,5) : "Flexible Time",
        'venue' => $final_venue,
        'created' => date("d M Y", strtotime($created)),
        'tutor' => $tutor_name ? $tutor_name : "Tutor not assigned",
        'tutor_img' => !empty($tutor_img) ? "../uploads/profile/".$tutor_img : "../assets/default_profile.png"
    );

    // Group into the correct UI section
    if ($true_status === 'rejected' || $true_status === 'completed' || $true_status === 'cancelled' || $true_status === 'expired') {
        $archived_requests[] = $req;
    } else {
        // Captures future 'pending', 'accepted', 'scheduled'
        $active_requests[] = $req;
        
        // NEW: If the status is no longer pending, it means the tutor took action. Show notification!
        if ($true_status !== 'pending') {
            $notification_count++;
        }
    }
}
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Requests | TutorBuddy</title>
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
        .main-content { flex: 1; padding: 40px 5%; margin-left: var(--sidebar-width); width: 100%; }
        .layout.sidebar-collapsed .main-content { margin-left: var(--sidebar-collapsed-width); }

        .header-section { margin-bottom: 32px; }
        .header-section h1 { font-size: 2.2rem; font-weight: 800; color: var(--text-main); letter-spacing: -0.02em; }
        .header-section p { color: var(--text-muted); font-size: 1.05rem; font-weight: 500; margin-top: 4px; }

        /* --- HERO BANNER (IMMERSIVE & CENTERED) --- */
        .hero-banner {
            position: relative;
            background: linear-gradient(135deg, rgba(66, 32, 6, 0.85) 0%, rgba(245, 158, 11, 0.8) 100%), 
                        url('https://images.unsplash.com/photo-1523240795612-9a054b0db644?auto=format&fit=crop&w=2000&q=80') center/cover no-repeat;
            color: white; padding: 60px 40px; border-radius: 28px; margin-bottom: 40px;
            box-shadow: var(--shadow-lg); overflow: hidden; 
            display: flex; flex-direction: column; align-items: center; text-align: center;
        }
        
        .hero-banner::before {
            content: "\f1d8"; /* FontAwesome Paper Plane */
            font-family: "Font Awesome 6 Free"; font-weight: 900; position: absolute;
            font-size: 14rem; color: white; opacity: 0.08; right: -20px; bottom: -40px; transform: rotate(-15deg); pointer-events: none;
        }

        .hero-icon {
            width: 60px; height: 60px; background: rgba(255, 255, 255, 0.2); backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.4); border-radius: 18px; display: flex; align-items: center; justify-content: center;
            font-size: 1.8rem; color: #fff; margin-bottom: 20px; z-index: 1;
        }

        .hero-banner h2 { font-size: 1.8rem; font-weight: 800; margin-bottom: 12px; letter-spacing: -0.01em; position: relative; z-index: 1;}
        .hero-banner p { color: #fef3c7; font-size: 1.05rem; font-weight: 500; max-width: 600px; margin: 0 auto; line-height: 1.6; position: relative; z-index: 1;}

        .section-title { font-size: 1.25rem; font-weight: 800; margin: 40px 0 20px; color: var(--text-main); display: flex; align-items: center; gap: 12px; }
        .section-title i { background: var(--primary-light); color: var(--primary-dark); padding: 8px; border-radius: 10px; font-size: 1.1rem; }

        /* --- CARDS (BENTO STYLE) --- */
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(360px, 1fr)); gap: 28px; }
        
        .req-card { 
            background: var(--surface); border: 1px solid var(--border); border-radius: 24px; padding: 30px; 
            position: relative; display: flex; flex-direction: column; box-shadow: var(--shadow-sm); overflow: hidden;
            transition: 0.3s ease;
        }
        .req-card::before { content: ''; position: absolute; top: 0; left: 0; width: 100%; height: 5px; background: var(--primary); }
        .req-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-lg); border-color: var(--primary-light); }

        .status-badge { position: absolute; top: 20px; right: 20px; padding: 6px 14px; border-radius: 100px; font-size: 0.7rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em; }
        
        .st-pending { background: #fffbeb; color: #b45309; }
        .st-accepted, .st-scheduled { background: #dcfce7; color: #15803d; }
        .st-rejected, .st-cancelled, .st-expired { background: #fee2e2; color: #dc2626; }
        .st-completed { background: #f1f5f9; color: #475569; }

        .req-subject { font-size: 1.25rem; font-weight: 800; color: var(--text-main); margin-bottom: 15px; display: block; }
        
        .tutor-row { display: flex; align-items: center; gap: 14px; margin-bottom: 24px; }
        .avatar { width: 50px; height: 50px; border-radius: 50%; object-fit: cover; border: 2px solid var(--primary-light); box-shadow: var(--shadow-sm); flex-shrink: 0; }
        
        .tutor-info span { font-size: 0.75rem; font-weight: 800; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 2px; display: block;}
        .tutor-info strong { font-weight: 800; font-size: 1rem; color: var(--text-main); line-height: 1.2; }

        .meta-box { background: var(--background); border-radius: 16px; padding: 18px; border: 1px dashed var(--border); }
        .meta-item { display: flex; align-items: center; gap: 12px; font-size: 0.9rem; font-weight: 600; margin-bottom: 10px; color: var(--text-main); }
        .meta-item:last-child { margin-bottom: 0; }
        .meta-item i { color: var(--primary-dark); font-size: 1rem; width: 16px; text-align: center; }

        .empty-state { text-align: center; padding: 60px 20px; background: var(--surface); border-radius: 28px; border: 2px dashed var(--border); color: var(--text-muted); grid-column: 1 / -1;}
        .empty-state i { font-size: 3.5rem; margin-bottom: 20px; opacity: 0.3; color: var(--primary); }
        .empty-state h3 { font-size: 1.5rem; color: var(--text-main); margin-bottom: 10px; font-weight: 800; }

        /* --- ARCHIVE SECTION --- */
        .archive-header { 
            background: #fff; border: 1px solid var(--border); padding: 22px 30px; border-radius: 20px; 
            font-weight: 800; cursor: pointer; margin-top: 60px; display: flex; justify-content: space-between; 
            align-items: center; color: var(--text-main); box-shadow: var(--shadow-sm); transition: 0.2s;
        }
        .archive-header:hover { border-color: var(--primary); background: var(--primary-light); color: var(--primary-dark);}
        .archive-content { display: none; margin-top: 30px; }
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
            <a href="tutee_my_schedule.php" class="nav-item"><i class="fa-solid fa-calendar-check"></i> <span>My Learning</span></a>
            
            <a href="tutee_requests.php" class="nav-item active">
                <i class="fa-solid fa-envelope"></i> <span>Requests</span>
                <?php if ($notification_count > 0): ?>
                    <i class="fa-solid fa-bell nav-badge-bell"></i>
                <?php endif; ?>
            </a>
            
            <a href="tutee_evaluation.php" class="nav-item"><i class="fa-solid fa-star"></i> <span>Evaluation</span></a>
        </nav>
        <div class="nav-footer">
            <a href="tutee_profile.php" class="nav-item"><i class="fa-solid fa-user-circle"></i> <span>Profile Settings</span></a>
            <a href="../auth/logout.php" class="nav-item" style="color: #713f12;"><i class="fa-solid fa-door-open"></i> <span>Logout</span></a>
        </div>
    </aside>

    <main class="main-content">
        <div class="header-section">
            <h1>My Requests</h1>
            <p>Track the status of your tutoring bookings and review historical sessions.</p>
        </div>

        <section class="hero-banner">
            <div class="hero-icon"><i class="fa-solid fa-paper-plane"></i></div>
            <h2>Request Tracking Hub</h2>
            <p>Monitor your active mentorship requests. Tutors will review your bookings and accept or propose alternative timings based on their availability.</p>
        </section>

        <div class="section-title"><i class="fa-solid fa-hourglass-half"></i> Active Bookings</div>
        
        <div class="grid">
            <?php if (empty($active_requests)): ?>
                <div class="empty-state">
                    <i class="fa-solid fa-envelope-open"></i>
                    <h3>No Active Requests</h3>
                    <p>You currently have no pending bookings. Head over to the Connect page to find a tutor!</p>
                </div>
            <?php else: ?>
                <?php foreach ($active_requests as $r): ?>
                <div class="req-card">
                    <span class="status-badge st-<?php echo strtolower($r['status']); ?>"><?php echo ucfirst($r['status']); ?></span>
                    <span class="req-subject"><?php echo htmlspecialchars($r['subject']); ?></span>
                    <div class="tutor-row">
                        <img src="<?php echo $r['tutor_img']; ?>" class="avatar">
                        <div class="tutor-info">
                            <span>Mentored by</span>
                            <strong><?php echo htmlspecialchars($r['tutor']); ?></strong>
                        </div>
                    </div>
                    <div class="meta-box">
                        <div class="meta-item"><i class="fa-regular fa-calendar-check"></i> <?php echo $r['date']; ?></div>
                        <div class="meta-item"><i class="fa-regular fa-clock"></i> <?php echo $r['time']; ?></div>
                        <div class="meta-item"><i class="fa-solid fa-location-dot"></i> <?php echo htmlspecialchars($r['venue']); ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="archive-header" onclick="toggleArchive()">
            <span><i class="fa-solid fa-box-archive" style="margin-right:10px; color: var(--primary-dark);"></i> Completed & Cancelled History</span>
            <i class="fa-solid fa-chevron-down" id="archiveIcon"></i>
        </div>

        <div class="archive-content" id="archiveBox">
            <div class="grid">
                <?php if (empty($archived_requests)): ?>
                    <div class="empty-state" style="padding: 40px 20px;">
                        <i class="fa-solid fa-folder-open" style="font-size: 2.5rem;"></i>
                        <h3 style="font-size: 1.2rem;">Archive Empty</h3>
                        <p>No historical requests found.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($archived_requests as $r): ?>
                    <div class="req-card" style="opacity: 0.85;">
                        <span class="status-badge st-<?php echo strtolower($r['status']); ?>"><?php echo ucfirst($r['status']); ?></span>
                        <span class="req-subject"><?php echo htmlspecialchars($r['subject']); ?></span>
                        
                        <div class="tutor-row" style="margin-bottom: 15px;">
                            <img src="<?php echo $r['tutor_img']; ?>" class="avatar" style="width: 35px; height: 35px;">
                            <div class="tutor-info">
                                <strong style="font-size: 0.9rem;"><?php echo htmlspecialchars($r['tutor']); ?></strong>
                            </div>
                        </div>

                        <div class="meta-box" style="padding: 12px; margin-bottom: 0;">
                            <div class="meta-item" style="font-size: 0.8rem;"><i class="fa-regular fa-calendar-xmark"></i> <?php echo $r['date']; ?></div>
                            <div class="meta-item" style="font-size: 0.8rem;"><i class="fa-regular fa-clock"></i> <?php echo $r['time']; ?></div>
                            <div class="meta-item" style="font-size: 0.8rem;"><i class="fa-solid fa-location-dot"></i> <?php echo htmlspecialchars($r['venue']); ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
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

function toggleArchive() {
    const box = document.getElementById('archiveBox');
    const icon = document.getElementById('archiveIcon');
    const isHidden = (box.style.display === "none" || box.style.display === "");
    
    box.style.display = isHidden ? "block" : "none";
    icon.style.transform = isHidden ? "rotate(180deg)" : "rotate(0deg)";
}
</script>
</body>
</html>