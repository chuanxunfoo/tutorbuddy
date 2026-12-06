<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
include("../config/db.php");

// Strict Timezone
date_default_timezone_set('Asia/Kuala_Lumpur');

if (!isset($_SESSION['tutor_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$tutor_id = (int)$_SESSION['tutor_id'];

/* =========================
   HANDLE ACTIONS
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : '';
    $request_id = isset($_POST['request_id']) ? (int)$_POST['request_id'] : 0;

    if ($action === 'reject' && $request_id > 0) {
        $stmt = $conn->prepare("UPDATE tutor_requests SET status='rejected' WHERE request_id=? AND tutor_id=?");
        $stmt->bind_param("ii", $request_id, $tutor_id);
        $stmt->execute(); 
        $stmt->close();
        header("Location: tutor_requests.php"); 
        exit();
    }
}

/* =========================
   INTELLIGENT REQUEST FETCHING
   Uses DATEDIFF to precisely match requests to their actual sessions, preserving history
========================= */
$sql = "
    SELECT 
        tr.request_id, tr.tutee_id, tr.subject, tr.preferred_date, tr.preferred_start, tr.preferred_end, 
        tr.created_at, tr.status AS request_status, 
        u.full_name, u.program, u.profile_image,
        ts.status AS session_status, ts.session_date, ts.start_time, ts.end_time
    FROM tutor_requests tr 
    LEFT JOIN users u ON tr.tutee_id = u.user_id 
    LEFT JOIN tutor_sessions ts ON ts.session_id = (
        SELECT session_id FROM tutor_sessions s
        WHERE s.tutee_id = tr.tutee_id 
          AND s.tutor_id = tr.tutor_id 
          AND s.subject = tr.subject
          AND tr.status != 'pending' -- Only look for a session if the request isn't pending anymore
        ORDER BY ABS(DATEDIFF(s.session_date, tr.preferred_date)) ASC
        LIMIT 1
    )
    WHERE tr.tutor_id = ? 
    ORDER BY tr.preferred_date DESC, tr.preferred_start DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $tutor_id);
$stmt->execute();
$stmt->bind_result($rid, $tid, $sub, $pref_d, $pref_s, $pref_e, $c, $req_st, $name, $prog, $img, $sess_st, $sess_d, $sess_s, $sess_e);

$now = date("Y-m-d H:i:s");
$all_processed = array();

while ($stmt->fetch()) {
    
    if ($req_st === 'pending') {
        // If it's a pending request, there is no session date yet, so strictly use the requested date
        $final_date = $pref_d;
        $final_start = $pref_s;
        $final_end = $pref_e;
        $true_status = 'pending';
    } else {
        // If student was added to a session, use the actual session's time!
        $final_date = $sess_d ? $sess_d : $pref_d;
        $final_start = $sess_s ? $sess_s : $pref_s;
        $final_end = $sess_e ? $sess_e : $pref_e;
        // Session status overrides request status
        $true_status = $sess_st ? $sess_st : $req_st;
    }

    // Auto-Expire / Auto-Complete based on current time
    $req_end_datetime = $final_date . ' ' . $final_end;
    if ($req_end_datetime < $now) {
        if ($true_status !== 'rejected' && $true_status !== 'cancelled') {
             $true_status = ($true_status === 'pending') ? 'expired' : 'completed';
        }
    }

    $all_processed[] = array(
        'request_id' => $rid, 'tutee_id' => $tid, 'subject' => $sub, 
        'date' => $final_date, 'start' => $final_start, 'end' => $final_end, 
        'status' => $true_status, 'full_name' => $name, 'program' => $prog, 'profile_image' => $img
    );
}
$stmt->close();

/* =========================
   DISTRIBUTE INTO SECTIONS
========================= */
$active_groups = array();
$active_singles = array();
$historical_slots = array();
$slot_counts = array();

// 1. Count Active Slots to Detect Groups
foreach ($all_processed as $r) {
    if (in_array($r['status'], array('pending', 'scheduled', 'accepted'))) {
        $key = $r['subject'].'|'.$r['date'].'|'.$r['start'].'|'.$r['end'];
        if(!isset($slot_counts[$key])) $slot_counts[$key] = 0;
        $slot_counts[$key]++;
    }
}

// 2. Distribute Cards
foreach ($all_processed as $r) {
    $key = $r['subject'].'|'.$r['date'].'|'.$r['start'].'|'.$r['end'];
    $st = $r['status'];

    if (in_array($st, array('pending', 'scheduled', 'accepted'))) {
        // ACTIVE INBOX (Groups & Singles combined naturally)
        if ($slot_counts[$key] >= 2) {
            if (!isset($active_groups[$key])) {
                $active_groups[$key] = array('subject'=>$r['subject'], 'date'=>$r['date'], 'start'=>$r['start'], 'end'=>$r['end'], 'status'=>'pending', 'members'=>array());
            }
            $active_groups[$key]['members'][$r['tutee_id']] = $r;
            // If any member is scheduled, the group adopts scheduled status visually
            if ($st === 'scheduled' || $st === 'accepted') $active_groups[$key]['status'] = 'scheduled';
        } else {
            $active_singles[] = $r;
        }
    } else {
        // HISTORICAL ARCHIVE
        $h_key = $key.'|'.$st;
        if (!isset($historical_slots[$h_key])) {
            $historical_slots[$h_key] = array('subject'=>$r['subject'], 'date'=>$r['date'], 'start'=>$r['start'], 'end'=>$r['end'], 'status'=>$st, 'members'=>array());
        }
        $historical_slots[$h_key]['members'][$r['tutee_id']] = $r;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Requests | TutorBuddy</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root {
            --primary: #0062ff; --primary-light: #e5f0ff; --primary-dark: #004acc;
            --surface: #ffffff; --background: #f4f7f9; --text-main: #0f172a;
            --text-muted: #64748b; --border: #e2e8f0;
            --sidebar-bg: linear-gradient(180deg, #0a192f 0%, #002b5e 100%);
            --sidebar-width: 280px; --sidebar-collapsed-width: 88px;
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.05);
            --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.05);
            --shadow-lg: 0 10px 25px -3px rgba(0,0,0,0.05);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--background); color: var(--text-main); -webkit-font-smoothing: antialiased; }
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
        .nav-item { display: flex; align-items: center; gap: 14px; padding: 14px 16px; color: #94a3b8; text-decoration: none; border-radius: 14px; font-size: 0.9rem; font-weight: 600; margin-bottom: 6px; position: relative;}
        .nav-item i { min-width: 22px; font-size: 1.1rem; text-align: center; }
        .sidebar.collapsed .nav-item span { display: none; }
        .nav-item:hover { color: #fff; background: rgba(255,255,255,0.08); transform: translateX(5px); }
        .nav-item.active { background: var(--primary); color: #fff; box-shadow: 0 4px 12px rgba(0, 98, 255, 0.3); }
        .nav-footer { border-top: 1px solid rgba(255,255,255,0.1); padding-top: 20px; margin-top: auto; }

        /* --- MAIN --- */
        .main-content { flex: 1; padding: 40px 5%; margin-left: var(--sidebar-width); width: 100%; }
        .layout.sidebar-collapsed .main-content { margin-left: var(--sidebar-collapsed-width); }

        .header-section { margin-bottom: 32px; }
        .header-section h1 { font-size: 2.2rem; font-weight: 800; color: var(--text-main); letter-spacing: -0.02em; }
        .header-section p { color: var(--text-muted); font-size: 1.05rem; font-weight: 500; margin-top: 4px; }

        .hero-banner {
            position: relative; background: linear-gradient(135deg, rgba(10, 25, 47, 0.85) 0%, rgba(0, 98, 255, 0.75) 100%), url('https://images.unsplash.com/photo-1517245386807-bb43f82c33c4?auto=format&fit=crop&w=2000&q=80') center/cover;
            color: white; padding: 60px 40px; border-radius: 28px; margin-bottom: 40px; box-shadow: var(--shadow-lg); overflow: hidden; display: flex; flex-direction: column; align-items: center; text-align: center;
        }
        .hero-icon { width: 60px; height: 60px; background: rgba(255, 255, 255, 0.2); backdrop-filter: blur(10px); border: 1px solid rgba(255,255,255,0.4); border-radius: 18px; display: flex; align-items: center; justify-content: center; font-size: 1.8rem; color: #fff; margin-bottom: 20px; z-index: 1; }
        .hero-banner h2 { font-size: 1.8rem; font-weight: 800; margin-bottom: 12px; letter-spacing: -0.01em; position: relative; z-index: 1;}
        .hero-banner p { color: #e2e8f0; font-size: 1.05rem; font-weight: 500; max-width: 600px; margin: 0 auto; line-height: 1.6; position: relative; z-index: 1;}

        .section-title { font-size: 1.25rem; font-weight: 800; margin: 40px 0 20px; color: var(--text-main); display: flex; align-items: center; gap: 12px; }
        .section-title i { background: var(--primary-light); color: var(--primary); padding: 8px; border-radius: 10px; font-size: 1.1rem; }

        /* --- CARDS --- */
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(360px, 1fr)); gap: 28px; }
        .req-card { 
            background: var(--surface); border: 1px solid var(--border); border-radius: 24px; padding: 30px; 
            position: relative; display: flex; flex-direction: column; box-shadow: var(--shadow-sm); overflow: hidden;
        }
        .req-card::before { content: ''; position: absolute; top: 0; left: 0; width: 100%; height: 5px; }
        .req-card.group-card::before { background: #4f46e5; }
        .req-card.single-card::before { background: var(--primary); }
        .req-card.history-card::before { background: #94a3b8; }
        .req-card.active-schedule::before { background: #10b981; } /* Green for Active Schedule */
        .req-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-lg); border-color: var(--primary-light); }

        .badge { position: absolute; top: 20px; right: 20px; padding: 6px 14px; border-radius: 100px; font-size: 0.7rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em; }
        
        /* Updated Dynamic Color Coding */
        .st-pending { background: #fffbeb; color: #b45309; }
        .st-scheduled, .st-accepted { background: #dbeafe; color: #1e40af; } 
        .st-rejected, .st-cancelled, .st-expired { background: #fee2e2; color: #dc2626; }
        .st-completed { background: #dcfce7; color: #15803d; } 

        .req-subject { font-size: 1.25rem; font-weight: 800; color: var(--text-main); margin-bottom: 15px; display: block; }
        
        .user-row { display: flex; align-items: center; gap: 14px; margin-bottom: 24px; }
        .avatar { width: 50px; height: 50px; border-radius: 50%; object-fit: cover; border: 2px solid #fff; box-shadow: var(--shadow-sm); flex-shrink: 0; }
        .avatar-small { width: 35px; height: 35px; border-radius: 50%; object-fit: cover; border: 2px solid #fff; margin-left: -12px; box-shadow: var(--shadow-sm); flex-shrink: 0; }
        .avatar-small:first-child { margin-left: 0; }
        .user-name { font-weight: 800; font-size: 1rem; color: var(--text-main); line-height: 1.2; }

        .meta-box { background: var(--background); border-radius: 16px; padding: 18px; margin-bottom: 24px; border: 1px dashed var(--border); }
        .meta-item { display: flex; align-items: center; gap: 12px; font-size: 0.9rem; font-weight: 600; margin-bottom: 10px; color: var(--text-main); }
        .meta-item:last-child { margin-bottom: 0; }
        .meta-item i { color: var(--primary); font-size: 1rem; width: 16px; text-align: center; }

        .chip-container { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 20px; }
        .chip { background: #fff; padding: 6px 14px; border-radius: 10px; font-size: 0.8rem; font-weight: 700; color: #334155; border: 1px solid var(--border); box-shadow: var(--shadow-sm); }

        .card-actions { display: flex; gap: 12px; margin-top: auto; }
        .btn { flex: 1; padding: 14px; border-radius: 14px; font-size: 0.9rem; font-weight: 800; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; border: none; text-decoration: none; }
        .btn-primary { background: var(--primary); color: white; }
        .btn-ghost { background: var(--background); color: var(--text-main); border: 1px solid var(--border); }
        .btn-schedule { background: #f8fafc; color: var(--primary); border: 1px solid var(--primary); }
        .btn-schedule:hover { background: var(--primary-light); }

        .empty-state { text-align: center; padding: 60px 20px; background: var(--surface); border-radius: 28px; border: 2px dashed var(--border); color: var(--text-muted); grid-column: 1 / -1;}
        .empty-state i { font-size: 3.5rem; margin-bottom: 20px; opacity: 0.3; color: var(--primary); }
        .empty-state h3 { font-size: 1.5rem; color: var(--text-main); margin-bottom: 10px; font-weight: 800; }

        /* --- ARCHIVE SECTION --- */
        .archive-header { background: #fff; border: 1px solid var(--border); padding: 22px 30px; border-radius: 20px; font-weight: 800; cursor: pointer; margin-top: 60px; display: flex; justify-content: space-between; align-items: center; color: var(--text-main); box-shadow: var(--shadow-sm); transition: 0.2s;}
        .archive-header:hover { border-color: var(--primary); background: var(--primary-light); }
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
            <a href="tutor_dashboard.php" class="nav-item"><i class="fa-solid fa-house"></i> <span>Dashboard</span></a>
            <a href="tutor_guidelines.php" class="nav-item"><i class="fa-solid fa-book-open"></i> <span>Guidelines</span></a>
            <a href="tutor_availability.php" class="nav-item"><i class="fa-solid fa-clock"></i> <span>Availability</span></a>
            <a href="connect.php" class="nav-item"><i class="fa-solid fa-user-plus"></i> <span>Find Tutees</span></a>
            <a href="tutor_my_schedule.php" class="nav-item"><i class="fa-solid fa-calendar-alt"></i> <span>My Schedule</span></a>
            <a href="tutor_requests.php" class="nav-item active"><i class="fa-solid fa-message"></i> <span>Requests</span></a>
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
            <h1>Tutoring Requests</h1>
            <p>Review incoming mentorship requests and manage groupable sessions.</p>
        </div>

        <section class="hero-banner">
            <div class="hero-icon"><i class="fa-solid fa-inbox"></i></div>
            <h2>Mentorship Inbox</h2>
            <p>Combine individual requests into efficient group sessions or accept personalized 1-on-1 tutoring directly.</p>
        </section>

        <div class="section-title"><i class="fa-solid fa-layer-group"></i> Active Group Sessions & Slots </div>
        <div class="grid">
            <?php if (!empty($active_groups)): ?>
                <?php foreach ($active_groups as $g): 
                    $ids = array(); 
                    $has_pending = false;
                    foreach ($g['members'] as $m) { 
                        $ids[] = $m['tutee_id']; 
                        if ($m['status'] === 'pending') $has_pending = true;
                    }
                    $status_class = 'st-' . strtolower($g['status']);
                ?>
                <div class="req-card <?php echo $g['status'] === 'scheduled' ? 'active-schedule' : 'group-card'; ?>">
                    <span class="badge <?php echo $status_class; ?>"><?php echo ucfirst($g['status']); ?> Group</span>
                    <span class="req-subject"><?php echo htmlspecialchars($g['subject']); ?></span>
                    
                    <div class="user-row" style="margin-bottom:15px;">
                        <div style="display:flex;">
                            <?php foreach($g['members'] as $m): ?>
                                <img src="<?php echo !empty($m['profile_image']) ? "../uploads/profile/".$m['profile_image'] : "../assets/default_profile.png"; ?>" class="avatar-small" title="<?php echo htmlspecialchars($m['full_name']); ?>">
                            <?php endforeach; ?>
                        </div>
                        <div style="margin-left:12px;">
                            <div class="user-name" style="font-size:0.85rem;"><?php echo count($g['members']); ?> Students</div>
                            <div style="font-size:0.7rem; color:var(--text-muted); font-weight:600;">Group Session</div>
                        </div>
                    </div>

                    <div class="meta-box" style="padding:12px;">
                        <div class="meta-item" style="font-size:0.8rem;"><i class="fa-regular fa-calendar-check" <?php if($g['status']==='scheduled') echo 'style="color:#10b981;"'; ?>></i> <?php echo date("D, d M Y", strtotime($g['date'])); ?></div>
                        <div class="meta-item" style="font-size:0.8rem;"><i class="fa-regular fa-clock" <?php if($g['status']==='scheduled') echo 'style="color:#10b981;"'; ?>></i> <?php echo date("h:i A", strtotime($g['start'])); ?> - <?php echo date("h:i A", strtotime($g['end'])); ?></div>
                    </div>
                    
                    <div class="chip-container">
                        <?php foreach ($g['members'] as $m): ?>
                            <span class="chip"><i class="fa-solid fa-user-graduate" style="font-size:0.7rem; margin-right:5px;"></i> <?php echo htmlspecialchars($m['full_name']); ?></span>
                        <?php endforeach; ?>
                    </div>

                    <div class="card-actions">
                        <?php if ($has_pending): ?>
                            <a class="btn btn-primary" href="tutor_schedule_session.php?mode=group&subject=<?php echo urlencode($g['subject']); ?>&date=<?php echo urlencode($g['date']); ?>&start=<?php echo urlencode($g['start']); ?>&end=<?php echo urlencode($g['end']); ?>&tutees=<?php echo urlencode(implode(',', $ids)); ?>&from=tutor_requests">
                                <i class="fa-solid fa-users-rectangle"></i> Finalize Group
                            </a>
                        <?php else: ?>
                            <a href="tutor_my_schedule.php" class="btn btn-schedule" style="width:100%;"><i class="fa-solid fa-calendar-check"></i> View Schedule</a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fa-solid fa-people-arrows"></i>
                    <h3>No groupable slots</h3>
                    <p>When multiple students request the same subject at the same time, they'll appear here.</p>
                </div>
            <?php endif; ?>
        </div>

        <div class="section-title"><i class="fa-solid fa-user-plus"></i> Active Individual Requests</div>
        <div class="grid">
            <?php if (!empty($active_singles)): ?>
                <?php foreach ($active_singles as $r): 
                    $status_class = 'st-' . strtolower($r['status']);
                ?>
                <div class="req-card <?php echo $r['status'] === 'scheduled' ? 'active-schedule' : 'single-card'; ?>">
                    <span class="badge <?php echo $status_class; ?>"><?php echo ucfirst($r['status']); ?></span>
                    <span class="req-subject"><?php echo htmlspecialchars($r['subject']); ?></span>
                    <div class="user-row">
                        <img src="<?php echo !empty($r['profile_image']) ? "../uploads/profile/".$r['profile_image'] : "../assets/default_profile.png"; ?>" class="avatar">
                        <div>
                            <span class="user-name"><?php echo htmlspecialchars($r['full_name']); ?></span>
                            <div style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600;"><?php echo htmlspecialchars($r['program']); ?></div>
                        </div>
                    </div>
                    <div class="meta-box">
                        <div class="meta-item"><i class="fa-regular fa-calendar" <?php if($r['status']==='scheduled') echo 'style="color:#10b981;"'; ?>></i> <?php echo date("l, d M Y", strtotime($r['date'])); ?></div>
                        <div class="meta-item"><i class="fa-regular fa-clock" <?php if($r['status']==='scheduled') echo 'style="color:#10b981;"'; ?>></i> <?php echo date("h:i A", strtotime($r['start'])); ?> - <?php echo date("h:i A", strtotime($r['end'])); ?></div>
                    </div>
                    
                    <div class="card-actions">
                        <?php if ($r['status'] === 'pending'): ?>
                            <a href="tutor_schedule_session.php?mode=single&request_id=<?php echo $r['request_id']; ?>&tutee_id=<?php echo $r['tutee_id']; ?>&subject=<?php echo urlencode($r['subject']); ?>&date=<?php echo $r['date']; ?>&start=<?php echo $r['start']; ?>&end=<?php echo $r['end']; ?>&from=tutor_requests" class="btn btn-primary"><i class="fa-solid fa-check"></i> Accept</a>
                            <form method="post" style="flex:1;"><input type="hidden" name="request_id" value="<?php echo $r['request_id']; ?>"><button type="submit" name="action" value="reject" class="btn btn-ghost" style="width:100%;"><i class="fa-solid fa-xmark"></i> Decline</button></form>
                        <?php else: ?>
                            <a href="tutor_my_schedule.php" class="btn btn-schedule" style="width:100%;"><i class="fa-solid fa-calendar-check"></i> View Schedule</a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state"><i class="fa-solid fa-envelope-open"></i><h3>Inbox Clear</h3><p>You have no active individual tutoring requests.</p></div>
            <?php endif; ?>
        </div>

        <div class="archive-header" onclick="togglePast()">
            <span><i class="fa-solid fa-box-archive" style="margin-right:10px; color: var(--primary);"></i> Completed & Cancelled History</span>
            <i class="fa-solid fa-chevron-down" id="pastIcon"></i>
        </div>
        
        <div class="archive-content" id="pastBox">
            <div class="grid">
                <?php
                if (empty($historical_slots)): ?>
                    <div class="empty-state" style="padding: 40px 20px; grid-column: 1 / -1;">
                        <i class="fa-solid fa-folder-open" style="font-size: 2.5rem;"></i>
                        <h3 style="font-size: 1.2rem;">Archive Empty</h3>
                        <p>No historical requests found.</p>
                    </div>
                <?php else: 
                    foreach ($historical_slots as $slot):
                        $members = $slot['members'];
                        $is_group = count($members) > 1;
                        
                        $display_status = ucfirst($slot['status']);
                        $status_class = 'st-' . strtolower($slot['status']);

                        if ($is_group) {
                ?>
                            <div class="req-card history-card" style="opacity:0.85;">
                                <span class="badge <?php echo $status_class; ?>"><?php echo $display_status; ?></span>
                                <span class="req-subject"><?php echo htmlspecialchars($slot['subject']); ?></span>
                                
                                <div class="user-row" style="margin-bottom:15px;">
                                    <div style="display:flex;">
                                        <?php foreach($members as $m): ?>
                                            <img src="<?php echo !empty($m['profile_image']) ? "../uploads/profile/".$m['profile_image'] : "../assets/default_profile.png"; ?>" class="avatar-small" title="<?php echo htmlspecialchars($m['full_name']); ?>">
                                        <?php endforeach; ?>
                                    </div>
                                    <div style="margin-left:12px;">
                                        <div class="user-name" style="font-size:0.85rem;"><?php echo count($members); ?> Students</div>
                                        <div style="font-size:0.7rem; color:var(--text-muted); font-weight:600;">Group Session</div>
                                    </div>
                                </div>

                                <div class="meta-box" style="padding:12px; margin-bottom: 10px;">
                                    <div class="meta-item" style="font-size:0.8rem;"><i class="fa-solid fa-calendar-day"></i> <?php echo date("D, d M Y", strtotime($slot['date'])); ?></div>
                                    <div class="meta-item" style="font-size:0.8rem;"><i class="fa-solid fa-clock"></i> <?php echo date("h:i A", strtotime($slot['start'])); ?> - <?php echo date("h:i A", strtotime($slot['end'])); ?></div>
                                </div>
                                
                                <div class="chip-container" style="margin-bottom:0;">
                                    <?php foreach($members as $m) echo "<span class='chip' style='font-size:0.65rem;'>".htmlspecialchars($m['full_name'])."</span>"; ?>
                                </div>
                            </div>
                <?php 
                        } else { 
                            // Individual session
                            reset($members);
                            $m = current($members);
                ?>
                            <div class="req-card history-card" style="opacity:0.85;">
                                <span class="badge <?php echo $status_class; ?>"><?php echo $display_status; ?></span>
                                <span class="req-subject"><?php echo htmlspecialchars($slot['subject']); ?></span>
                                
                                <div class="user-row" style="margin-bottom:15px;">
                                    <img src="<?php echo !empty($m['profile_image']) ? "../uploads/profile/".$m['profile_image'] : "../assets/default_profile.png"; ?>" class="avatar">
                                    <div>
                                        <span class="user-name"><?php echo htmlspecialchars($m['full_name']); ?></span>
                                        <div style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600;"><?php echo htmlspecialchars($m['program']); ?></div>
                                    </div>
                                </div>

                                <div class="meta-box" style="padding:12px; margin-bottom: 0;">
                                    <div class="meta-item" style="font-size:0.8rem;"><i class="fa-solid fa-calendar-day"></i> <?php echo date("D, d M Y", strtotime($slot['date'])); ?></div>
                                    <div class="meta-item" style="font-size:0.8rem;"><i class="fa-solid fa-clock"></i> <?php echo date("h:i A", strtotime($slot['start'])); ?> - <?php echo date("h:i A", strtotime($slot['end'])); ?></div>
                                </div>
                            </div>
                <?php 
                        }
                    endforeach; 
                endif; 
                ?>
            </div>
        </div>
    </main>
</div>

<script>
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const icon = document.getElementById('toggleIcon');
    sidebar.classList.toggle('collapsed');
    icon.classList.toggle('fa-chevron-right');
}
function togglePast() {
    const p = document.getElementById('pastBox');
    const icon = document.getElementById('pastIcon');
    const isHidden = (p.style.display === "none" || p.style.display === "");
    p.style.display = isHidden ? "block" : "none";
    icon.style.transform = isHidden ? "rotate(180deg)" : "rotate(0deg)";
}
</script>
</body>
</html>