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

$message = "";

/* =========================
   APPROVE USER
========================= */
if (isset($_POST['approve_user'])) {
    $uid = (int) $_POST['user_id'];
    $a = $conn->prepare("UPDATE users SET is_approved = 1 WHERE user_id = ?");
    $a->bind_param("i", $uid);
    $a->execute();
    $a->close();
    $message = "User approved successfully.";
}

/* =========================
   REJECT/DELETE USER
========================= */
if (isset($_POST['reject_user']) || isset($_POST['delete_user'])) {
    $uid = (int) $_POST['user_id'];
    if ($uid !== (int)$_SESSION['user_id']) {
        $r = $conn->prepare("DELETE FROM users WHERE user_id = ?");
        $r->bind_param("i", $uid);
        $r->execute();
        $r->close();
        $message = "User removed successfully.";
    }
}

/* =========================
   FILTER INPUTS
========================= */
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$statusFilter = isset($_GET['status']) ? $_GET['status'] : 'pending';

/* =========================
   BUILD QUERY
========================= */
$where = array();
$params = array();
$types = "";

if ($search !== "") {
    $where[] = "(u.full_name LIKE ? OR u.email LIKE ?)";
    $like = "%" . $search . "%";
    $params[] = $like; $params[] = $like;
    $types .= "ss";
}

if ($statusFilter === "approved") {
    $where[] = "u.is_approved = 1";
} elseif ($statusFilter === "pending") {
    $where[] = "u.is_approved = 0";
}

$sql = "
SELECT 
    u.user_id, u.full_name, u.email, u.role, u.program, u.semester, u.phone, u.gender, u.created_at, u.is_approved, u.profile_image,
    GROUP_CONCAT(DISTINCT ts.subject SEPARATOR ', ') AS tutor_subject,
    MAX(td.results) AS tutor_results,
    MAX(ttd.subjects) AS tutee_subject,
    MAX(ttd.results) AS tutee_results
FROM users u
LEFT JOIN tutor_details td ON u.user_id = td.user_id
LEFT JOIN tutor_subjects ts ON u.user_id = ts.tutor_id
LEFT JOIN tutee_details ttd ON u.user_id = ttd.user_id
";

if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " GROUP BY u.user_id, u.full_name, u.email, u.role, u.program, u.semester, u.phone, u.gender, u.created_at, u.is_approved, u.profile_image
ORDER BY u.created_at DESC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $refs = array();
    $refs[] = &$types;
    foreach ($params as $key => $value) { $refs[] = &$params[$key]; }
    call_user_func_array(array($stmt, 'bind_param'), $refs);
}
$stmt->execute();
$stmt->bind_result($uid, $name, $email, $role, $program, $semester, $phone, $gender, $created, $isApproved, $pimg, $tSub, $tRes, $teSub, $teRes);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <title>User Management | TutorBuddy Admin</title>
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
            content: "\f500"; /* FontAwesome User-Friends */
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

        /* --- TOAST ALERT --- */
        .alert-toast { position: fixed; top: 30px; right: 30px; z-index: 9999; background: var(--text-main); color: white; padding: 16px 24px; border-radius: 16px; box-shadow: var(--shadow-lg); display: flex; align-items: center; gap: 14px; font-weight: 700; animation: slideInRight 0.5s forwards, fadeOut 0.5s ease-in 4.5s forwards; }
        @keyframes slideInRight { from { transform: translateX(120%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        @keyframes fadeOut { from { opacity: 1; transform: translateY(0); } to { opacity: 0; transform: translateY(-20px); visibility: hidden; } }

        /* --- FILTERS --- */
        .filter-panel { background: var(--surface); padding: 24px; border-radius: 20px; border: 1px solid var(--border-color); display: flex; gap: 15px; margin-bottom: 40px; box-shadow: var(--shadow-sm); flex-wrap: wrap;}
        .filter-panel input, .filter-panel select { padding: 14px 18px; border: 1.5px solid var(--border-color); border-radius: 14px; font-family: inherit; font-size: 0.9rem; font-weight: 600; outline: none; background: var(--bg-main); transition: 0.2s; color: var(--text-main); }
        .filter-panel input:focus, .filter-panel select:focus { border-color: var(--primary); background: #fff; box-shadow: 0 0 0 4px var(--primary-soft);}
        .filter-panel input { flex: 1; min-width: 250px;}
        
        .btn-filter { background: var(--text-main); color: #fff; border: none; padding: 0 24px; border-radius: 14px; font-weight: 800; cursor: pointer; transition: 0.2s;}
        .btn-filter:hover { background: #000; transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.15);}
        
        .btn-reset { 
            background: #fee2e2; color: #dc2626; text-decoration: none; padding: 0 24px; height: 100%;
            border-radius: 14px; font-weight: 800; font-size: 0.9rem; display: flex; 
            align-items: center; gap: 8px; transition: 0.2s; border: 1px solid #fecaca; white-space: nowrap;
        }
        .btn-reset:hover { background: #fecaca; transform: translateY(-2px); }

        /* --- GRID & CARDS --- */
        .user-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(340px, 1fr)); gap: 28px; }
        
        .user-card { 
            background: var(--surface); border-radius: 24px; border: 1px solid var(--border-color); padding: 35px 25px 25px; 
            position: relative; display: flex; flex-direction: column; box-shadow: var(--shadow-sm); overflow: hidden;
        }
        .user-card::before { content: ''; position: absolute; top: 0; left: 0; width: 100%; height: 5px; background: var(--primary); opacity: 0.8; transition: 0.3s; }
        .user-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-md); border-color: #fca5a5; }
        .user-card:hover::before { height: 8px; opacity: 1; }
        
        .role-tag { position: absolute; top: 20px; right: 20px; padding: 6px 14px; border-radius: 100px; font-size: 0.7rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em; }
        .tutor-tag { background: #eff6ff; color: #2563eb; }
        .tutee-tag { background: #fffbeb; color: #d97706; }
        .admin-tag { background: #f1f5f9; color: #475569; }

        .user-avatar { width: 85px; height: 85px; border-radius: 50%; object-fit: cover; margin-bottom: 20px; border: 3px solid #fff; box-shadow: 0 5px 15px rgba(0,0,0,0.1); }
        .user-name { font-size: 1.25rem; font-weight: 800; margin-bottom: 4px; color: var(--text-main); }
        .user-email { font-size: 0.85rem; color: var(--text-muted); font-weight: 500; margin-bottom: 20px; word-break: break-all; }

        .info-row { display: flex; align-items: center; gap: 10px; font-size: 0.85rem; color: var(--text-main); margin-bottom: 8px; font-weight: 600; }
        .info-row i { color: var(--primary); width: 16px; text-align: center; font-size: 0.9rem; }

        .bento-info { background: var(--bg-main); border-radius: 16px; padding: 16px; margin: 15px 0 20px; border: 1px dashed var(--border-color); display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .bento-item { display: flex; flex-direction: column; }
        .bento-title { font-size: 0.65rem; font-weight: 800; text-transform: uppercase; color: var(--text-muted); margin-bottom: 4px; letter-spacing: 0.05em;}
        .bento-val { font-size: 0.9rem; font-weight: 800; color: var(--text-main); }

        .card-footer { margin-top: auto; padding-top: 20px; display: flex; gap: 12px; border-top: 1px dashed var(--border-color); }
        .btn-action { flex: 1; padding: 12px; border: none; border-radius: 12px; font-size: 0.85rem; font-weight: 800; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; transition: 0.2s;}
        
        .btn-approve { background: #dcfce7; color: #166534; }
        .btn-approve:hover { background: #16a34a; color: white;}
        
        .btn-reject { background: #fee2e2; color: #dc2626; }
        .btn-reject:hover { background: #dc2626; color: white;}
        
        .btn-delete { background: var(--bg-main); color: var(--text-muted); width: 100%; margin-top: 10px; border: 1px solid var(--border-color);}
        .btn-delete:hover { background: var(--primary); color: #fff; border-color: var(--primary);}

        .empty-state { text-align: center; padding: 80px 20px; color: var(--text-muted); grid-column: 1 / -1; background: var(--surface); border-radius: 28px; border: 2px dashed var(--border-color);}
        .empty-state i { font-size: 4rem; margin-bottom: 20px; opacity: 0.2; color: var(--primary); }
        .empty-state h3 { font-size: 1.5rem; color: var(--text-main); margin-bottom: 8px; font-weight: 800; }
    </style>
</head>
<body>

<?php if ($message) { ?>
    <div class="alert-toast" id="autoAlert">
        <i class="fa-solid fa-circle-check" style="color:var(--success);"></i>
        <span><?php echo $message; ?></span>
    </div>
<?php } ?>

<div class="layout" id="layout">
    
    <aside class="sidebar" id="sidebar">
        <div class="nav-header">
            <div class="nav-brand">Tutor<span>Buddy</span></div>
            <button class="toggle-btn" onclick="toggleSidebar()"><i class="fa-solid fa-bars-staggered" id="toggleIcon"></i></button>
        </div>

        <nav class="nav-menu">
            <a href="admin_dashboard.php" class="nav-item"><i class="fa-solid fa-chart-pie"></i> <span>Dashboard</span></a>
            <a href="admin_users.php" class="nav-item active"><i class="fa-solid fa-users"></i> <span>Manage Users</span></a>
            <a href="admin_availability.php" class="nav-item"><i class="fa-solid fa-clock"></i> <span>Availability</span></a>
            <a href="admin_sessions.php" class="nav-item"><i class="fa-solid fa-calendar-check"></i> <span>Sessions</span></a>
            <a href="admin_reports.php" class="nav-item"><i class="fa-solid fa-file-lines"></i> <span>Reports</span></a>
            <a href="admin_evaluation.php" class="nav-item"><i class="fa-solid fa-star"></i> <span>Evaluations</span></a>
            <a href="admin_achievements.php" class="nav-item"><i class="fa-solid fa-trophy"></i> <span>Achievements</span></a>
        </nav>
        
        <div class="nav-footer">
            <a href="../auth/logout.php" class="nav-item" style="color: #fb7185;"><i class="fa-solid fa-power-off"></i> <span>Logout</span></a>
        </div>
    </aside>

    <main class="main-content">
        <div class="header-section">
            <h1>User Management</h1>
            <p>Approve applications, manage accounts, and control platform access.</p>
        </div>

        <section class="hero-banner">
            <div class="hero-icon"><i class="fa-solid fa-users-gear"></i></div>
            <h2>Community Control Center</h2>
            <p>Review and verify new user accounts before they can access the TutorBuddy platform. Ensure all academic details are accurate to maintain mentoring quality.</p>
        </section>

        <section class="filter-panel">
            <form method="GET" style="display:flex; width:100%; gap:15px; align-items:stretch;">
                <input type="text" name="search" placeholder="Search by student name or email..." value="<?php echo htmlspecialchars($search); ?>">
                <select name="status">
                    <option value="pending" <?php if ($statusFilter=="pending") echo "selected"; ?>>Pending Approval</option>
                    <option value="approved" <?php if ($statusFilter=="approved") echo "selected"; ?>>Approved Users</option>
                    <option value="all" <?php if ($statusFilter=="all") echo "selected"; ?>>All Users</option>
                </select>
                <button type="submit" class="btn-filter"><i class="fa-solid fa-filter"></i> Apply Filter</button>
                
                <?php if ($search !== '' || (isset($_GET['status']) && $_GET['status'] !== 'pending')) { ?>
                    <a href="admin_users.php" class="btn-reset" title="Clear Filters"><i class="fa-solid fa-rotate-right"></i> Reset</a>
                <?php } ?>
            </form>
        </section>

        <div class="user-grid">
            <?php
            $found = false;
            while ($stmt->fetch()) {
                $found = true;
                $subject = ($role === 'tutor') ? $tSub : $teSub;
                $results = ($role === 'tutor') ? $tRes : $teRes;
                $avatar = !empty($pimg) ? "../uploads/profile/".$pimg : "../assets/default_profile.png";
            ?>
            <div class="user-card">
                <span class="role-tag <?php echo $role; ?>-tag"><?php echo ucfirst($role); ?></span>
                
                <img src="<?php echo $avatar; ?>" class="user-avatar">
                <h3 class="user-name"><?php echo htmlspecialchars($name); ?></h3>
                <p class="user-email"><?php echo htmlspecialchars($email); ?></p>

                <div class="info-row"><i class="fa-solid fa-graduation-cap"></i> <?php echo htmlspecialchars($program); ?> (Sem <?php echo htmlspecialchars($semester); ?>)</div>
                <div class="info-row"><i class="fa-solid fa-phone"></i> <?php echo htmlspecialchars($phone); ?></div>
                <div class="info-row"><i class="fa-solid fa-venus-mars"></i> <?php echo htmlspecialchars(ucfirst($gender)); ?></div>

                <div class="bento-info">
                    <div class="bento-item">
                        <span class="bento-title">Subject</span>
                        <span class="bento-val"><?php echo !empty($subject) ? htmlspecialchars($subject) : 'N/A'; ?></span>
                    </div>
                    <div class="bento-item">
                        <span class="bento-title">Pre-Result</span>
                        <span class="bento-val" style="color:var(--primary);"><?php echo !empty($results) ? htmlspecialchars($results) : 'N/A'; ?></span>
                    </div>
                </div>

                <div style="margin-top:auto; color: var(--text-muted); font-size: 0.75rem; font-weight: 700; text-align: center; margin-bottom: 10px;">
                    <i class="fa-solid fa-calendar-day"></i> Joined: <?php echo date("d M Y", strtotime($created)); ?>
                </div>

                <div class="card-footer">
                    <?php if (!$isApproved) { ?>
                        <div style="display:flex; gap:12px; width:100%;">
                            <form method="POST" style="flex:1">
                                <input type="hidden" name="user_id" value="<?php echo $uid; ?>">
                                <button class="btn-action btn-approve" name="approve_user"><i class="fa-solid fa-check"></i> Approve</button>
                            </form>
                            <form method="POST" style="flex:1">
                                <input type="hidden" name="user_id" value="<?php echo $uid; ?>">
                                <button class="btn-action btn-reject" name="reject_user" onclick="return confirm('Reject this application?')"><i class="fa-solid fa-xmark"></i> Reject</button>
                            </form>
                        </div>
                    <?php } elseif ($role !== 'admin') { ?>
                        <form method="POST" style="width:100%">
                            <input type="hidden" name="user_id" value="<?php echo $uid; ?>">
                            <button class="btn-action btn-delete" name="delete_user" onclick="return confirm('Permanently delete this user?')"><i class="fa-solid fa-trash-can"></i> Delete Account</button>
                        </form>
                    <?php } else { ?>
                        <div style="width:100%; text-align:center; font-size:0.75rem; font-weight:800; color:var(--text-muted); padding: 10px 0;"><i class="fa-solid fa-shield-halved"></i> SYSTEM ADMINISTRATOR</div>
                    <?php } ?>
                </div>
            </div>
            <?php } ?>
        </div>

        <?php if (!$found) { ?>
            <div class="empty-state">
                <i class="fa-solid fa-user-slash"></i>
                <h3>No Users Found</h3>
                <p>No user accounts match your current search and filter criteria.</p>
            </div>
        <?php } ?>
    </main>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => { 
    if (document.getElementById('autoAlert')) {
        setTimeout(() => document.getElementById('autoAlert').remove(), 4500); 
    }
});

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
<?php $stmt->close(); ?>