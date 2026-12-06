<?php
session_start();
include("../config/db.php");

// Security check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'tutor') {
    header("Location: ../auth/login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];

// ------------------- PROFILE INFO -------------------
$stmt = $conn->prepare("SELECT full_name, profile_image FROM users WHERE user_id=?");
$stmt->bind_param("i",$user_id);
$stmt->execute();
$stmt->bind_result($full_name, $profile_image);
$stmt->fetch();
$stmt->close();

// ------------------- GRADE MAP & HELPER -------------------
$gradeMap = array("A+" => 9, "A" => 8, "B+" => 7, "B" => 6, "C+" => 5, "C" => 4, "D+" => 3, "D" => 2, "F" => 1, "F*" => 1);
$gradeLabels = array("F","D","D+","C","C+","B","B+","A","A+");

function getGradeClass($grade) {
    if (!$grade) return 'grade-none';
    if (strpos($grade, 'A') !== false) return 'grade-a';
    if (strpos($grade, 'B') !== false) return 'grade-b';
    if (strpos($grade, 'C') !== false) return 'grade-c';
    if (strpos($grade, 'D') !== false) return 'grade-d';
    if (strpos($grade, 'F') !== false) return 'grade-f';
    return 'grade-none';
}

// ------------------- FETCH TOTAL SESSIONS -------------------
// Count distinct group sessions OR individual sessions so groups only count as 1
$completed_sessions = 0;
$cnt = $conn->prepare("SELECT COUNT(DISTINCT IFNULL(group_id, session_id)) FROM tutor_sessions WHERE tutor_id=? AND status='completed'");
$cnt->bind_param("i", $user_id);
$cnt->execute();
$cnt->bind_result($completed_sessions);
$cnt->fetch();
$cnt->close();

// ------------------- FETCH TOTAL UNIQUE TUTEES -------------------
$total_tutees = 0;
$cnt2 = $conn->prepare("SELECT COUNT(DISTINCT tutee_id) FROM tutor_sessions WHERE tutor_id=? AND status='completed'");
$cnt2->bind_param("i",$user_id);
$cnt2->execute();
$cnt2->bind_result($total_tutees);
$cnt2->fetch();
$cnt2->close();

// ------------------- FETCH RECENT TUTEE RESULTS -------------------
$recentResults = array();
$subjects = array();

// Data arrays for the Bar Chart
$chartLabels = array();
$chartPre = array();
$chartPost = array();
$chartSubjects = array();
$chartPrograms = array();

$stmt = $conn->prepare("
    SELECT ter.tutee_id, u.full_name, ter.exam_name, ter.pre_grade, ter.post_grade, ter.exam_date,
           ter.total_hours_upto_exam, ter.subject, ter.program
    FROM tutee_exam_results ter
    JOIN users u ON ter.tutee_id = u.user_id
    WHERE ter.tutor_id = ?
    ORDER BY ter.exam_date DESC
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stmt->bind_result($tid, $tuteeName, $exam, $pre, $post, $date, $total_hours, $subject, $program);

$impact_score = 0;
$total_exams = 0;

while ($stmt->fetch()) {
    $recentResults[] = array(
        "tutee_id" => $tid, "tutee_name" => $tuteeName, "exam" => $exam, "pre" => $pre, 
        "post" => $post, "date" => $date, "hours" => $total_hours, "subject" => $subject, "program" => $program
    );

    if (!in_array($subject, $subjects)) {
        $subjects[] = $subject;
    }

    $preVal = isset($gradeMap[$pre]) ? $gradeMap[$pre] : 0;
    $postVal = isset($gradeMap[$post]) ? $gradeMap[$post] : 0;

    $chartLabels[] = $tuteeName . " (" . $exam . ")";
    $chartPre[]  = $preVal;
    $chartPost[] = $postVal;
    $chartSubjects[] = $subject;
    $chartPrograms[] = $program;

    // Tally up exams where the post-grade is higher than the pre-grade
    if($postVal > $preVal) $impact_score++;
    $total_exams++;
}
$stmt->close();

// Calculate Improvement Rate Percentage
$improvement_rate = 0;
$impact_class = "impact-med"; // Default

if($total_exams > 0) {
    $ratio = $impact_score / $total_exams;
    $improvement_rate = round($ratio * 100);
    
    // Assign color class based on percentage success
    if($improvement_rate >= 75) { 
        $impact_class = "impact-high"; // Purple/Excellent
    } elseif($improvement_rate >= 40) { 
        $impact_class = "impact-med"; // Amber/Moderate
    } else { 
        $impact_class = "impact-low"; // Red/Needs Attention
    }
}
$display_rate = ($total_exams > 0) ? $improvement_rate . "%" : "N/A";

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analytics | TutorBuddy</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --primary: #0062ff; --primary-light: #e5f0ff; --primary-dark: #004acc;
            --surface: #ffffff; --background: #f4f7f9; --text-main: #0f172a;
            --text-muted: #64748b; --border: #e2e8f0;
            --sidebar-bg: linear-gradient(180deg, #0a192f 0%, #002b5e 100%);
            --shadow-sm: 0 4px 6px -1px rgba(0,0,0,0.05);
            --shadow-md: 0 10px 15px -3px rgba(0,0,0,0.05);
            --shadow-lg: 0 20px 25px -5px rgba(0,0,0,0.1);
        }

        * { box-sizing: border-box; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); margin: 0; padding: 0; }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--background); color: var(--text-main); -webkit-font-smoothing: antialiased; overflow-x: hidden; }
        .layout { display: flex; min-height: 100vh; }

        /* --- SIDEBAR --- */
        .sidebar { width: 280px; background: var(--sidebar-bg); color: #fff; display: flex; flex-direction: column; padding: 32px 20px; position: fixed; height: 100vh; z-index: 1000; border-right: 1px solid rgba(255,255,255,0.05); }
        .sidebar.collapsed { width: 88px; padding: 32px 16px; }
        .nav-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 40px; padding: 0 10px; }
        .nav-brand { font-size: 1.4rem; font-weight: 800; white-space: nowrap; overflow: hidden; letter-spacing: -0.02em; }
        .nav-brand span { color: #66a3ff; }
        .sidebar.collapsed .nav-brand { opacity: 0; width: 0; }
        .toggle-btn { background: rgba(255,255,255,0.1); border: none; color: #fff; width: 36px; height: 36px; border-radius: 10px; cursor: pointer; display: flex; align-items: center; justify-content: center; backdrop-filter: blur(4px); }
        .nav-menu { flex: 1; }
        .nav-item { display: flex; align-items: center; gap: 14px; padding: 14px 16px; color: #94a3b8; text-decoration: none; border-radius: 14px; font-size: 0.9rem; font-weight: 600; margin-bottom: 6px; }
        .nav-item i { min-width: 22px; font-size: 1.1rem; text-align: center; }
        .sidebar.collapsed .nav-item span { display: none; }
        .nav-item:hover { color: #fff; background: rgba(255,255,255,0.08); transform: translateX(5px); }
        .nav-item.active { background: var(--primary); color: #fff; box-shadow: 0 4px 12px rgba(0, 98, 255, 0.3); }
        .nav-footer { border-top: 1px solid rgba(255,255,255,0.1); padding-top: 20px; margin-top: auto; }

        /* --- MAIN CONTENT --- */
        .main-content { flex: 1; padding: 40px 5%; margin-left: 280px; width: 100%; position: relative;}
        .layout.sidebar-collapsed .main-content { margin-left: 88px; }

        .header-section { margin-bottom: 32px; }
        .header-section h1 { font-size: 2.2rem; font-weight: 800; color: var(--text-main); letter-spacing: -0.02em; }
        .header-section p { color: var(--text-muted); font-size: 1.05rem; font-weight: 500; margin-top: 4px; }

        /* --- IMMERSIVE HERO --- */
        .hero-banner {
            position: relative; 
            background-image: linear-gradient(135deg, rgba(10, 25, 47, 0.9) 0%, rgba(0, 98, 255, 0.75) 100%), 
                              url('https://images.unsplash.com/photo-1551288049-bebda4e38f71?auto=format&fit=crop&w=2000&q=80');
            background-size: cover; background-position: center; background-repeat: no-repeat;
            color: white; padding: 60px 40px; border-radius: 28px; margin-bottom: 40px; box-shadow: var(--shadow-lg); overflow: hidden; 
            display: flex; flex-direction: column; align-items: center; text-align: center;
        }
        .hero-icon { width: 60px; height: 60px; background: rgba(255, 255, 255, 0.2); backdrop-filter: blur(10px); border: 1px solid rgba(255,255,255,0.4); border-radius: 18px; display: flex; align-items: center; justify-content: center; font-size: 1.8rem; color: #fff; margin-bottom: 20px; z-index: 1; }
        .hero-banner h2 { font-size: 1.8rem; font-weight: 800; margin-bottom: 12px; letter-spacing: -0.01em; position: relative; z-index: 1;}
        .hero-banner p { color: #e2e8f0; font-size: 1.05rem; font-weight: 500; max-width: 600px; margin: 0 auto; line-height: 1.6; position: relative; z-index: 1;}

        /* --- VIBRANT METRICS (BENTO GRID) --- */
        .bento-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 24px; margin-bottom: 40px; }
        
        .metric-card { 
            background: #fff; padding: 28px; border-radius: 24px; border: 1px solid var(--border); 
            display: flex; align-items: center; gap: 24px; box-shadow: var(--shadow-md);
            position: relative; overflow: hidden; transition: 0.3s;
        }
        .metric-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-lg); }
        .metric-card::before { content: ''; position: absolute; top: 0; left: 0; width: 6px; height: 100%; }
        
        .card-sessions::before { background: var(--primary); }
        .card-students::before { background: #10b981; }
        .card-impact::before { background: #8b5cf6; }

        .metric-icon { 
            width: 64px; height: 64px; border-radius: 20px; display: flex; align-items: center; justify-content: center; font-size: 1.8rem; 
        }
        .card-sessions .metric-icon { background: var(--primary-light); color: var(--primary); }
        .card-students .metric-icon { background: #d1fae5; color: #10b981; }
        
        .impact-high { background: #ede9fe; color: #8b5cf6; }
        .impact-med { background: #fef3c7; color: #f59e0b; }
        .impact-low { background: #fee2e2; color: #ef4444; }

        .metric-data h2 { margin: 0; font-size: 2.2rem; font-weight: 900; color: var(--text-main); letter-spacing: -0.02em; line-height: 1.1;}
        .metric-data p { margin: 0; font-size: 0.8rem; font-weight: 800; color: var(--text-muted); text-transform: uppercase; letter-spacing: 1px; margin-top: 6px;}

        /* --- PREMIUM CHART AREA --- */
        .chart-card { background: #fff; border-radius: 28px; border: 1px solid var(--border); padding: 35px; margin-bottom: 40px; box-shadow: var(--shadow-md); }
        .chart-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; flex-wrap: wrap; gap: 15px;}
        .chart-header h3 { font-size: 1.4rem; font-weight: 800; display: flex; align-items: center; gap: 12px; margin: 0; color: var(--text-main); }
        .chart-header h3 i { color: var(--primary); background: var(--primary-light); padding: 10px; border-radius: 12px; font-size: 1.1rem;}
        
        /* INTELLIGENT SEARCH INPUT */
        .intelligent-search {
            position: relative;
            width: 100%;
            max-width: 400px;
        }
        .intelligent-search i {
            position: absolute;
            left: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--primary);
            font-size: 1rem;
        }
        .search-bar { 
            width: 100%; padding: 12px 20px 12px 45px; border-radius: 16px; border: 1.5px solid var(--border); 
            background: #f8fafc; font-size: 0.9rem; font-weight: 600; outline: none; color: var(--text-main); 
            font-family: inherit; transition: 0.3s;
        }
        .search-bar:focus { border-color: var(--primary); box-shadow: 0 0 0 4px var(--primary-light); background: #fff;}

        .chart-container { position: relative; height: 350px; width: 100%; }

        /* --- INTERACTIVE DATA TABLE --- */
        .table-card { background: #fff; border-radius: 28px; border: 1px solid var(--border); padding: 35px 35px 20px; box-shadow: var(--shadow-md); }
        .table-header { margin-bottom: 25px; }
        .table-header h3 { font-size: 1.4rem; font-weight: 800; display: flex; align-items: center; gap: 12px; margin: 0; color: var(--text-main); }
        .table-header h3 i { color: #10b981; background: #d1fae5; padding: 10px; border-radius: 12px; font-size: 1.1rem; }
        
        .table-wrapper { width: 100%; overflow-x: auto; padding-bottom: 15px;}
        table { width: 100%; border-collapse: separate; border-spacing: 0 10px; min-width: 900px; }
        
        th { text-align: left; padding: 0 25px 10px; font-size: 0.75rem; font-weight: 800; color: var(--text-muted); text-transform: uppercase; letter-spacing: 1px; border-bottom: 2px dashed var(--border); }
        
        /* Floating Row Effect */
        tbody tr { background: var(--background); transition: 0.3s; }
        tbody tr:hover { transform: translateY(-3px) scale(1.01); box-shadow: 0 10px 20px rgba(0,0,0,0.06); background: #fff; }
        td { padding: 20px 25px; font-size: 0.95rem; vertical-align: middle; border-top: 1px solid var(--border); border-bottom: 1px solid var(--border); }
        td:first-child { border-left: 1px solid var(--border); border-top-left-radius: 16px; border-bottom-left-radius: 16px; }
        td:last-child { border-right: 1px solid var(--border); border-top-right-radius: 16px; border-bottom-right-radius: 16px; }
        
        /* VIBRANT BADGES */
        .grade-badge { padding: 6px 14px; border-radius: 100px; font-weight: 900; font-size: 0.8rem; text-align: center; display: inline-flex; align-items: center; justify-content: center; min-width: 45px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border: 1px solid rgba(0,0,0,0.05);}
        .grade-a { background: #10b981; color: #fff; } /* Emerald */
        .grade-b { background: var(--primary); color: #fff; } /* Cobalt */
        .grade-c { background: #f59e0b; color: #fff; } /* Amber */
        .grade-d { background: #f97316; color: #fff; } /* Orange */
        .grade-f { background: #ef4444; color: #fff; } /* Red */
        .grade-none { background: #e2e8f0; color: #64748b; box-shadow: none; border: none;}
        
        .empty-state { text-align: center; padding: 60px 20px; color: var(--text-muted); background: var(--background); border-radius: 20px; border: 2px dashed var(--border);}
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
            <a href="tutor_dashboard.php" class="nav-item"><i class="fa-solid fa-house"></i> <span>Dashboard</span></a>
            <a href="tutor_guidelines.php" class="nav-item"><i class="fa-solid fa-book-open"></i> <span>Guidelines</span></a>
            <a href="tutor_availability.php" class="nav-item"><i class="fa-solid fa-clock"></i> <span>Availability</span></a>
            <a href="connect.php" class="nav-item"><i class="fa-solid fa-user-plus"></i> <span>Find Tutees</span></a>
            <a href="tutor_my_schedule.php" class="nav-item"><i class="fa-solid fa-calendar-check"></i> <span>My Schedule</span></a>
            <a href="tutor_requests.php" class="nav-item"><i class="fa-solid fa-message"></i> <span>Requests</span></a>
            <a href="tutor_evaluation.php" class="nav-item"><i class="fa-solid fa-star"></i> <span>Evaluation</span></a>
            <a href="tutor_rewards.php" class="nav-item"><i class="fa-solid fa-award"></i> <span>Rewards</span></a>
            <a href="tutor_stats.php" class="nav-item active"><i class="fa-solid fa-chart-line"></i> <span>My Stats</span></a>
        </nav>
        <div class="nav-footer">
            <a href="tutor_profile.php" class="nav-item"><i class="fa-solid fa-user-circle"></i> <span>Profile Settings</span></a>
            <a href="../auth/logout.php" class="nav-item" style="color: #fda4af;"><i class="fa-solid fa-door-open"></i> <span>Logout</span></a>
        </div>
    </aside>

    <main class="main-content">
        
        <div class="header-section">
            <h1>Mentorship Analytics</h1>
            <p>Visualize your teaching impact and track your students' academic progression.</p>
        </div>

        <section class="hero-banner">
            <div class="hero-icon"><i class="fa-solid fa-chart-line"></i></div>
            <h2>Measure Your Impact</h2>
            <p>Data-driven insights into your tutoring performance. See how your dedicated hours translate directly into your students' grade improvements.</p>
        </section>

        <div class="bento-grid">
            <div class="metric-card card-sessions">
                <div class="metric-icon"><i class="fa-solid fa-check-double"></i></div>
                <div class="metric-data">
                    <h2><?php echo $completed_sessions; ?></h2>
                    <p>Completed Sessions</p>
                </div>
            </div>
            <div class="metric-card card-students">
                <div class="metric-icon"><i class="fa-solid fa-users"></i></div>
                <div class="metric-data">
                    <h2><?php echo $total_tutees; ?></h2>
                    <p>Students Helped</p>
                </div>
            </div>
            <div class="metric-card card-impact">
                <div class="metric-icon <?php echo $impact_class; ?>"><i class="fa-solid fa-arrow-trend-up"></i></div>
                <div class="metric-data">
                    <h2><?php echo $display_rate; ?></h2>
                    <p>Improvement Rate</p>
                </div>
            </div>
        </div>

        <div class="chart-card">
            <div class="chart-header">
                <h3><i class="fa-solid fa-chart-column"></i> Grade Progression Curve</h3>
                
                <div class="intelligent-search">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" id="chartSearch" class="search-bar" placeholder="Search by name, subject, program or grade...">
                </div>
            </div>
            
            <?php if(empty($chartLabels)): ?>
                <div class="empty-state">
                    <i class="fa-solid fa-chart-pie"></i>
                    <h3>Not Enough Data</h3>
                    <p>Complete more sessions and wait for student exam results to view progression charts.</p>
                </div>
            <?php else: ?>
                <div class="chart-container">
                    <canvas id="barChart"></canvas>
                </div>
            <?php endif; ?>
        </div>

        <div class="table-card">
            <div class="table-header">
                <h3><i class="fa-solid fa-table-list"></i> Historical Result Log</h3>
            </div>
            <div class="table-wrapper">
                <table id="resultTable">
                    <thead>
                        <tr>
                            <th>Student Information</th>
                            <th>Subject & Exam</th>
                            <th style="text-align:center;">Initial Grade</th>
                            <th style="text-align:center;">Final Grade</th>
                            <th style="text-align:center;">Study Hours</th>
                            <th>Date Recorded</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(empty($recentResults)): ?>
                            <tr class="empty-row">
                                <td colspan="6" style="padding:0; border:none; background: transparent;">
                                    <div class="empty-state" style="margin-top: 20px;">
                                        <i class="fa-solid fa-folder-open"></i>
                                        <h3>No Historical Results Found</h3>
                                        <p>Student exam results will automatically appear here once updated.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach($recentResults as $r): ?>
                            <tr class="data-row">
                                <td>
                                    <div style="font-weight: 800; color: var(--text-main); font-size: 1rem;"><?php echo htmlspecialchars($r['tutee_name']); ?></div>
                                    <div style="font-size: 0.75rem; color: var(--text-muted); font-weight: 700; margin-top:4px; text-transform:uppercase; letter-spacing: 0.5px;"><?php echo htmlspecialchars($r['program']); ?></div>
                                </td>
                                <td>
                                    <div style="font-weight: 800; color: var(--primary-dark);"><?php echo htmlspecialchars($r['subject']); ?></div>
                                    <div style="font-size: 0.8rem; font-weight: 600; color: var(--text-muted); margin-top:4px;"><i class="fa-solid fa-file-signature" style="margin-right: 4px;"></i> <?php echo htmlspecialchars($r['exam']); ?></div>
                                </td>
                                <td style="text-align:center;">
                                    <span class="grade-badge <?php echo getGradeClass($r['pre']); ?>"><?php echo $r['pre'] ?: '-'; ?></span>
                                </td>
                                <td style="text-align:center;">
                                    <span class="grade-badge <?php echo getGradeClass($r['post']); ?>"><?php echo $r['post'] ?: '-'; ?></span>
                                </td>
                                <td style="text-align:center;">
                                    <span style="background:var(--background); color: var(--text-main); padding:6px 12px; border-radius:10px; font-weight:800; font-size:0.85rem; border:1px dashed #cbd5e1; display:inline-block;">
                                        <i class="fa-regular fa-clock" style="color:var(--primary); margin-right:4px;"></i> <?php echo $r['hours'] ?: '0'; ?> hrs
                                    </span>
                                </td>
                                <td style="color: var(--text-muted); font-size: 0.85rem; font-weight: 600;">
                                    <?php echo date('d M Y', strtotime($r['date'])); ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
                <div id="table-no-results" class="empty-state" style="display:none; margin-top:20px;">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <h3>No Matching Data</h3>
                    <p>Try adjusting your search query.</p>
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

<?php if(!empty($chartLabels)): ?>
    // Store original data for JS Intelligent Filtering
    const originalLabels = <?php echo json_encode($chartLabels); ?>;
    const originalPre = <?php echo json_encode($chartPre); ?>;
    const originalPost = <?php echo json_encode($chartPost); ?>;
    const originalSubjects = <?php echo json_encode($chartSubjects); ?>;
    const originalPrograms = <?php echo json_encode($chartPrograms); ?>;
    
    const gradeLabelsMap = <?php echo json_encode($gradeLabels); ?>;
    const gradeMapFlip = <?php echo json_encode(array_flip($gradeMap)); ?>;

    var ctx = document.getElementById('barChart').getContext('2d');
    
    // Create Beautiful Gradients for Bars
    var gradientPre = ctx.createLinearGradient(0, 0, 0, 400);
    gradientPre.addColorStop(0, '#94a3b8'); // Slate 400
    gradientPre.addColorStop(1, '#e2e8f0'); // Slate 200

    var gradientPost = ctx.createLinearGradient(0, 0, 0, 400);
    gradientPost.addColorStop(0, '#0062ff'); // Primary Cobalt
    gradientPost.addColorStop(1, '#60a5fa'); // Blue 400

    var barChart = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: originalLabels,
            datasets: [
                {
                    label: 'Initial Grade',
                    data: originalPre,
                    backgroundColor: gradientPre,
                    borderRadius: 6,
                    borderSkipped: false,
                    barPercentage: 0.6,
                    categoryPercentage: 0.8
                },
                {
                    label: 'Final Grade',
                    data: originalPost,
                    backgroundColor: gradientPost,
                    borderRadius: 6,
                    borderSkipped: false,
                    barPercentage: 0.6,
                    categoryPercentage: 0.8
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { 
                    position: 'top', 
                    align: 'end',
                    labels: { usePointStyle: true, pointStyle: 'circle', boxWidth: 8, font: { weight: '800', family: "'Plus Jakarta Sans', sans-serif", size: 12 }, color: '#0f172a' } 
                },
                tooltip: {
                    backgroundColor: 'rgba(15, 23, 42, 0.95)',
                    padding: 16,
                    titleFont: { family: "'Plus Jakarta Sans', sans-serif", size: 14, weight: '800' },
                    bodyFont: { family: "'Plus Jakarta Sans', sans-serif", size: 13, weight: '600' },
                    cornerRadius: 12,
                    displayColors: true,
                    boxPadding: 6,
                    callbacks: {
                        label: function(context) {
                            let val = context.raw;
                            let gradeStr = gradeMapFlip[val] || val;
                            if (val === 0) gradeStr = 'N/A';
                            return context.dataset.label + ": " + gradeStr;
                        }
                    }
                }
            },
            scales: {
                x: { 
                    grid: { display: false }, 
                    ticks: { font: { weight: '700', family: "'Plus Jakarta Sans', sans-serif" }, color: '#64748b' } 
                },
                y: {
                    min: 0, max: 9,
                    grid: { color: '#f1f5f9', drawBorder: false },
                    ticks: {
                        stepSize: 1,
                        font: { weight: '800', family: "'Plus Jakarta Sans', sans-serif" },
                        color: '#94a3b8',
                        callback: function(val) {
                            return gradeLabelsMap[val-1] || '';
                        }
                    }
                }
            }
        }
    });

    // Handle Dual Intelligent Filtering (Chart + Table)
    const searchInput = document.getElementById('chartSearch');
    if(searchInput) {
        searchInput.addEventListener('keyup', function() {
            const query = this.value.toLowerCase();
            
            // 1. Filter Chart Data
            let newLabels = [];
            let newPre = [];
            let newPost = [];

            for(let i = 0; i < originalLabels.length; i++) {
                // Combine Name, Subject, and Program for the search payload
                const searchableText = (originalLabels[i] + ' ' + originalSubjects[i] + ' ' + originalPrograms[i]).toLowerCase();
                
                if (searchableText.includes(query)) {
                    newLabels.push(originalLabels[i]);
                    newPre.push(originalPre[i]);
                    newPost.push(originalPost[i]);
                }
            }

            barChart.data.labels = newLabels;
            barChart.data.datasets[0].data = newPre;
            barChart.data.datasets[1].data = newPost;
            barChart.update();

            // 2. Filter Table Rows
            const tableRows = document.querySelectorAll('.data-row');
            let tableHasResults = false;
            
            tableRows.forEach(row => {
                const rowText = row.innerText.toLowerCase();
                if(rowText.includes(query)) {
                    row.style.display = '';
                    tableHasResults = true;
                } else {
                    row.style.display = 'none';
                }
            });

            // Handle Empty Table State
            const noResultsMsg = document.getElementById('table-no-results');
            if(noResultsMsg) {
                noResultsMsg.style.display = tableHasResults || query === '' ? 'none' : 'block';
            }
        });
    }
<?php endif; ?>
</script>
</body>
</html>