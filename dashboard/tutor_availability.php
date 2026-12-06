<?php
session_start();
include("../config/db.php");

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'tutor') {
    header("Location: ../auth/login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$role = $_SESSION['role'];

/* =========================
   WEEK HANDLING (Backend Intact)
========================= */
if (isset($_GET['week'])) {
    $weekStart = new DateTime($_GET['week']);
} else {
    $weekStart = new DateTime();
    $weekStart->modify('monday this week');
}
$weekEnd = clone $weekStart;
$weekEnd->modify('+6 days');
$week_start = $weekStart->format('Y-m-d');
$week_end   = $weekEnd->format('Y-m-d');
$today = new DateTime();
$today->setTime(0,0,0);
$isPastWeek = ($weekEnd < $today);

/* Auto-fill empty future weeks from last week's slots (no manual re-tick) */
require_once __DIR__ . '/../includes/booking_helpers.php';
$carried = 0;
if (!$isPastWeek) {
    $carried = tb_carry_forward_availability($conn, $user_id, $role, $week_start, $week_end);
}
$prevWeek = clone $weekStart;
$prevWeek->modify('-7 days');
$nextWeek = clone $weekStart;
$nextWeek->modify('+7 days');

/* =========================
   AJAX TOGGLE SLOT (Backend Intact)
========================= */
if (!$isPastWeek && isset($_POST['day']) && isset($_POST['time'])) {
    $day  = $_POST['day'];
    $time = $_POST['time'];

    $check = $conn->prepare("SELECT availability_id FROM availability WHERE user_id=? AND role=? AND week_start=? AND day_of_week=? AND time_slot=?");
    $check->bind_param("issss", $user_id, $role, $week_start, $day, $time);
    $check->execute();
    $check->store_result();

    if ($check->num_rows > 0) {
        $del = $conn->prepare("DELETE FROM availability WHERE user_id=? AND role=? AND week_start=? AND day_of_week=? AND time_slot=?");
        $del->bind_param("issss", $user_id, $role, $week_start, $day, $time);
        $del->execute();
        $del->close();
    } else {
        $ins = $conn->prepare("INSERT INTO availability (user_id, role, week_start, week_end, day_of_week, time_slot) VALUES (?,?,?,?,?,?)");
        $ins->bind_param("isssss", $user_id, $role, $week_start, $week_end, $day, $time);
        $ins->execute();
        $ins->close();
    }
    $check->close();
    exit();
}

/* =========================
   FETCH EXISTING SLOTS (Backend Intact)
========================= */
$existing = array();
$res = $conn->prepare("SELECT day_of_week, time_slot FROM availability WHERE user_id=? AND role=? AND week_start=?");
$res->bind_param("iss", $user_id, $role, $week_start);
$res->execute();
$res->bind_result($d, $t);
while ($res->fetch()) {
    if (!isset($existing[$d])) $existing[$d] = array();
    array_push($existing[$d], $t);
}
$res->close();

$days = array("Monday","Tuesday","Wednesday","Thursday","Friday");
$times = array(
    "08:30 - 09:00","09:00 - 09:30","09:30 - 10:00","10:00 - 10:30",
    "10:30 - 11:00","11:00 - 11:30","11:30 - 12:00","12:00 - 12:30",
    "12:30 - 13:00","13:00 - 13:30","13:30 - 14:00","14:00 - 14:30",
    "14:30 - 15:00","15:00 - 15:30","15:30 - 16:00","16:00 - 16:30"
);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Availability | TutorBuddy</title>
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
            display: flex; flex-direction: column; padding: 32px 20px; position: fixed; height: 100vh; z-index: 1000;
            border-right: 1px solid rgba(255,255,255,0.05);
        }
        .sidebar.collapsed { width: var(--sidebar-collapsed-width); padding: 32px 16px; }
        .nav-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 40px; padding: 0 10px; }
        .nav-brand { font-size: 1.4rem; font-weight: 800; white-space: nowrap; overflow: hidden; letter-spacing: -0.02em; }
        .sidebar.collapsed .nav-brand { opacity: 0; width: 0; }
        .nav-brand span { color: #66a3ff; }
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

        /* --- HERO BANNER (IMMERSIVE & CENTERED) --- */
        .hero-banner {
            position: relative;
            background: linear-gradient(135deg, rgba(10, 25, 47, 0.85) 0%, rgba(0, 98, 255, 0.75) 100%), 
                        url('https://images.unsplash.com/photo-1434030216411-0b793f4b4173?auto=format&fit=crop&w=2000&q=80') center/cover no-repeat;
            color: white; padding: 60px 40px; border-radius: 28px; margin-bottom: 35px;
            box-shadow: var(--shadow-lg); overflow: hidden; 
            display: flex; flex-direction: column; align-items: center; text-align: center;
        }
        
        .hero-banner::before {
            content: "\f017"; /* FontAwesome Clock */
            font-family: "Font Awesome 6 Free"; font-weight: 900; position: absolute;
            font-size: 12rem; color: white; opacity: 0.05; right: -20px; bottom: -40px; transform: rotate(-15deg); pointer-events: none;
        }

        .hero-icon {
            width: 60px; height: 60px; background: rgba(255, 255, 255, 0.2); backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.4); border-radius: 18px; display: flex; align-items: center; justify-content: center;
            font-size: 1.8rem; color: #fff; margin-bottom: 20px; z-index: 1;
        }

        .hero-banner h2 { font-size: 1.8rem; font-weight: 800; margin-bottom: 12px; letter-spacing: -0.01em; position: relative; z-index: 1;}
        .hero-banner p { color: #e2e8f0; font-size: 1.05rem; font-weight: 500; max-width: 600px; margin: 0 auto; line-height: 1.6; position: relative; z-index: 1;}

        /* WEEK SELECTOR */
        .week-nav { 
            display: flex; justify-content: space-between; align-items: center; 
            margin-bottom: 24px; background: rgba(255, 255, 255, 0.9); backdrop-filter: blur(10px);
            padding: 16px 24px; border-radius: 16px; border: 1px solid var(--border); box-shadow: var(--shadow-sm);
        }
        .week-btn { 
            text-decoration: none; font-size: 0.9rem; font-weight: 700; color: var(--text-main); 
            padding: 12px 20px; border-radius: 12px; border: 1px solid var(--border); background: #fff;
            display: flex; align-items: center; gap: 8px; transition: 0.2s;
        }
        .week-btn:hover { background: var(--primary); color: white; border-color: var(--primary); transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0, 98, 255, 0.2); }
        .week-title { font-size: 1.1rem; font-weight: 800; color: var(--text-main); display: flex; align-items: center; gap: 12px; }
        .week-title i { color: var(--primary); font-size: 1.3rem;}

        /* SCHEDULER GRID */
        .scheduler-card { 
            background: var(--surface); border: 1px solid var(--border); border-radius: 24px; 
            padding: 35px; box-shadow: var(--shadow-md); overflow-x: auto;
        }
        .grid-container { display: grid; grid-template-columns: 140px repeat(5, 1fr); gap: 14px; min-width: 850px; }
        
        .grid-label { 
            font-size: 0.75rem; font-weight: 800; color: var(--text-muted); text-transform: uppercase; 
            letter-spacing: 1px; text-align: center; padding-bottom: 15px; border-bottom: 2px dashed var(--border); margin-bottom: 10px;
        }
        .time-label { 
            font-size: 0.85rem; font-weight: 700; color: var(--text-main); 
            display: flex; align-items: center; justify-content: center; background: var(--background); border-radius: 12px;
        }
        
        .slot { 
            height: 50px; border-radius: 12px; border: 2px solid #e2e8f0; background: #f8fafc; 
            cursor: pointer; position: relative; transition: 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .slot:hover:not(.disabled) { border-color: var(--primary-light); background: var(--primary-light); transform: scale(1.05); z-index: 10; }
        
        .slot.active { 
            background: var(--primary); border-color: var(--primary); 
            box-shadow: 0 8px 15px rgba(0, 98, 255, 0.3); transform: scale(1.02);
        }
        .slot.active::after { 
            content: "\f00c"; font-family: "Font Awesome 6 Free"; font-weight: 900; color: white; 
            position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); font-size: 1rem; 
        }
        .slot.disabled { background: #e2e8f0; cursor: not-allowed; opacity: 0.5; border-color: #cbd5e1;}

        .notice-bar { 
            margin-top: 30px; display: flex; justify-content: space-between; align-items: center; 
            background: #fff; padding: 20px 28px; border-radius: 16px; border: 1px solid var(--border);
            border-left: 6px solid var(--primary); box-shadow: var(--shadow-sm);
        }
        .notice-text { font-size: 0.95rem; color: var(--text-main); font-weight: 600; display: flex; align-items: center; gap: 12px;}
        .btn-finalize { 
            padding: 14px 30px; background: var(--primary); color: white; border: none; 
            border-radius: 12px; font-weight: 800; cursor: pointer; font-size: 0.95rem;
            box-shadow: 0 4px 15px rgba(0, 98, 255, 0.25); transition: 0.2s;
        }
        .btn-finalize:hover { background: var(--primary-dark); transform: translateY(-2px); box-shadow: 0 8px 20px rgba(0, 98, 255, 0.35); }

        /* --- TOAST ALERT --- */
        .custom-toast { position: fixed; top: 30px; right: 30px; z-index: 9999; background: var(--text-main); color: white; padding: 16px 24px; border-radius: 16px; box-shadow: var(--shadow-lg); display: flex; align-items: center; gap: 14px; font-weight: 700; transform: translateX(150%); opacity: 0; transition: all 0.5s cubic-bezier(0.4, 0, 0.2, 1); }
        .custom-toast.show { transform: translateX(0); opacity: 1; }

    </style>
</head>

<body>

<div class="custom-toast" id="customAlert">
    <i class="fa-solid fa-circle-check" style="color: #4ade80; font-size: 1.2rem;"></i>
    <span>Schedule successfully confirmed!</span>
</div>

<div class="layout" id="layout">
    <aside class="sidebar" id="sidebar">
        <div class="nav-header">
            <div class="nav-brand">Tutor<span>Buddy</span></div>
            <button class="toggle-btn" onclick="toggleSidebar()"><i class="fa-solid fa-bars-staggered" id="toggleIcon"></i></button>
        </div>
        <nav class="nav-menu">
            <a href="tutor_dashboard.php" class="nav-item"><i class="fa-solid fa-house"></i> <span>Dashboard</span></a>
            <a href="tutor_guidelines.php" class="nav-item"><i class="fa-solid fa-book-open"></i> <span>Guidelines</span></a>
            <a href="tutor_availability.php" class="nav-item active"><i class="fa-solid fa-clock"></i> <span>Availability</span></a>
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
            <h1>Tutor Availability</h1>
            <p>Manage and update your weekly mentoring schedule</p>
        </div>

        <section class="hero-banner">
            <div class="hero-icon"><i class="fa-regular fa-calendar-check"></i></div>
            <h2>Availability Manager</h2>
            <p>Past weeks are view-only. Current and future weeks can be edited in advance for planning.</p>
        </section>

        <?php
        $thisWeekMon = new DateTime('monday this week');
        $plus1 = clone $thisWeekMon; $plus1->modify('+7 days');
        $plus2 = clone $thisWeekMon; $plus2->modify('+14 days');
        $plus3 = clone $thisWeekMon; $plus3->modify('+21 days');
        ?>
        <div class="week-nav" style="flex-wrap:wrap; gap:12px;">
            <a href="?week=<?php echo $prevWeek->format('Y-m-d'); ?>" class="week-btn"><i class="fa-solid fa-chevron-left"></i> Previous Week</a>
            <div class="week-title">
                <i class="fa-solid fa-calendar-day"></i>
                <?php echo $weekStart->format('d M'); ?> - <?php echo $weekEnd->format('d M Y'); ?>
                <?php if ($isPastWeek): ?>
                    <span style="color:#b91c1c; font-size:0.75rem; margin-left:10px; background:#fee2e2; padding:4px 10px; border-radius:100px;">PAST - VIEW ONLY</span>
                <?php elseif ($weekStart > $today): ?>
                    <span style="color:#3730a3; font-size:0.75rem; margin-left:10px; background:#e0e7ff; padding:4px 10px; border-radius:100px;">FUTURE - EDITABLE</span>
                <?php else: ?>
                    <span style="color:#047857; font-size:0.75rem; margin-left:10px; background:#dcfce7; padding:4px 10px; border-radius:100px;">THIS WEEK</span>
                <?php endif; ?>
            </div>
            <a href="?week=<?php echo $nextWeek->format('Y-m-d'); ?>" class="week-btn">Next Week <i class="fa-solid fa-chevron-right"></i></a>
            <a href="?week=<?php echo $thisWeekMon->format('Y-m-d'); ?>" class="week-btn">This week</a>
            <a href="?week=<?php echo $plus1->format('Y-m-d'); ?>" class="week-btn">+1 week</a>
            <a href="?week=<?php echo $plus2->format('Y-m-d'); ?>" class="week-btn">+2 weeks</a>
            <a href="?week=<?php echo $plus3->format('Y-m-d'); ?>" class="week-btn">+3 weeks</a>
        </div>

        <div class="scheduler-card">
            
            <div class="grid-container">
                <div class="grid-label">Duration</div>
                <?php foreach($days as $d) echo "<div class='grid-label'>$d</div>"; ?>

                <?php
                foreach($times as $time){
                    echo "<div class='time-label'>$time</div>";
                    foreach($days as $day){
                        $active = (isset($existing[$day]) && in_array($time,$existing[$day]));
                        $cls = $active ? "active" : "";
                        if($isPastWeek) $cls .= " disabled";

                        echo "<div class='slot $cls'"
                            .(!$isPastWeek ? " onclick=\"toggleSlot('$day','$time',this)\"" : "")
                            ."></div>";
                    }
                }
                ?>
            </div>
        </div>

        <div class="notice-bar">
            <div class="notice-text">
                <?php if ($isPastWeek): ?>
                    <i class="fa-solid fa-lock" style="color:#b91c1c; font-size:1.5rem;"></i>
                    This week has ended. You can review slots but cannot edit them.
                <?php else: ?>
                    <i class="fa-solid fa-circle-check" style="color: var(--primary); font-size: 1.5rem;"></i>
                    Click slots to edit. Use Next Week / +1-+3 weeks to plan ahead. Changes save instantly.
                <?php endif; ?>
            </div>
            <?php if (!$isPastWeek): ?>
            <button class="btn-finalize" onclick="showConfirmation()">Confirm Selection</button>
            <?php endif; ?>
        </div>
    </main>
</div>

<script>
function showConfirmation() {
    const alertBox = document.getElementById('customAlert');
    alertBox.classList.add('show');
    
    // Auto-hide after 3.5 seconds
    setTimeout(() => {
        alertBox.classList.remove('show');
    }, 3500);
}

function toggleSlot(day,time,el){
    var xhr=new XMLHttpRequest();
    xhr.open("POST","",true);
    xhr.setRequestHeader("Content-Type","application/x-www-form-urlencoded");
    xhr.send("day="+day+"&time="+time);
    el.classList.toggle("active");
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