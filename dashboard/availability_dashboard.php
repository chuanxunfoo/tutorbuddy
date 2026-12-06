<?php
session_start();
include("../config/db.php");

/* =========================
   SECURITY CHECK
========================= */
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$user_id = (int) $_SESSION['user_id'];
$role    = $_SESSION['role']; // tutor | tutee

/* =========================
   SUBJECT FILTER
========================= */
$filter_subject = isset($_GET['subject']) ? trim($_GET['subject']) : "";

/* =========================
   FETCH OPPONENT PROFILES
========================= */
$profiles = array();

if ($role === 'tutor') {

    // Tutor sees TUTEES
    $sql = "
        SELECT 
            u.user_id,
            u.full_name,
            u.program,
            u.profile_image,
            td.subjects,
            td.results
        FROM users u
        JOIN tutee_details td ON u.user_id = td.user_id
        WHERE u.role = 'tutee'
    ";

    if ($filter_subject !== "") {
        $sql .= " AND td.subjects LIKE ?";
    }

    $stmt = $conn->prepare($sql);

    if ($filter_subject !== "") {
        $like = "%" . $filter_subject . "%";
        $stmt->bind_param("s", $like);
    }

} else {

    // Tutee sees TUTORS
    $sql = "
        SELECT 
            u.user_id,
            u.full_name,
            u.program,
            u.profile_image,
            GROUP_CONCAT(ts.subject SEPARATOR ', ') AS subjects
        FROM users u
        JOIN tutor_subjects ts ON u.user_id = ts.tutor_id
        WHERE u.role = 'tutor'
    ";

    if ($filter_subject !== "") {
        $sql .= " AND ts.subject LIKE ?";
    }

    $sql .= " GROUP BY u.user_id, u.full_name, u.program, u.profile_image";

    $stmt = $conn->prepare($sql);

    if ($filter_subject !== "") {
        $like = "%" . $filter_subject . "%";
        $stmt->bind_param("s", $like);
    }
}

$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $profiles[] = $row;
}
$stmt->close();

/* =========================
   FETCH SUBJECT LIST (FILTER DROPDOWN)
========================= */
$subjects = array();

$res = $conn->query("
    SELECT DISTINCT subject FROM tutor_subjects
    ORDER BY subject ASC
");

while ($r = $res->fetch_assoc()) {
    $subjects[] = $r['subject'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
<meta charset="UTF-8">
<title>Connect | TutorBuddy</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">

<style>
body{margin:0;font-family:Poppins;background:#f4f6f8}
.wrapper{display:flex;min-height:100vh}

/* ===== SHARED ===== */
.main{flex:1;padding:30px}
h1{margin-bottom:15px}

.card{
    background:#fff;
    padding:20px;
    border-radius:16px;
    box-shadow:0 8px 20px rgba(0,0,0,.08);
    margin-bottom:20px
}

.profile-grid{
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(260px,1fr));
    gap:20px
}

.profile-card{
    text-align:center;
    padding:20px
}

.avatar{
    width:90px;
    height:90px;
    border-radius:50%;
    object-fit:cover;
    margin-bottom:10px
}

.btn{
    display:inline-block;
    margin-top:10px;
    padding:8px 18px;
    border-radius:20px;
    color:#fff;
    text-decoration:none;
    font-size:14px
}

/* ===== ROLE COLORS ===== */
<?php if ($role === 'tutor'): ?>
.sidebar{width:250px;background:#8B0000;color:#fff;padding:20px;position:relative}
.brand,h1{color:#8B0000}
.btn{background:#8B0000}
.btn:hover{background:#a30000}
<?php else: ?>
.sidebar{width:250px;background:#1f7aec;color:#fff;padding:20px;position:relative}
.brand,h1{color:#1f7aec}
.btn{background:#1f7aec}
.btn:hover{background:#1665c1}
<?php endif; ?>

.sidebar.collapsed{width:70px}
.toggle-btn{
    position:absolute;top:15px;right:-15px;
    width:30px;height:30px;border-radius:50%;
    background:inherit;color:#fff;
    display:flex;align-items:center;justify-content:center;
    cursor:pointer
}
.menu a{
    display:flex;gap:12px;padding:10px;
    color:#fff;text-decoration:none;border-radius:6px;
    margin-bottom:10px
}
.menu a:hover{background:rgba(255,255,255,.15)}
.sidebar.collapsed .text{display:none}
</style>
</head>

<body>
<div class="wrapper">

<?php if ($role === 'tutor'): ?>
<!-- TUTOR SIDEBAR -->
<div class="sidebar" id="sidebar">
<div class="toggle-btn" onclick="toggleSidebar()" id="toggleIcon">◀</div>
<div class="brand">👨‍🏫 Tutor</div>
<div class="menu">
<a href="tutor_dashboard.php">🏠 <span class="text">Home</span></a>
<a href="tutor_availability.php">⏰ <span class="text">Availability</span></a>
<a href="connect.php" class="active">🤝 <span class="text">Find Tutees</span></a>
<a href="tutor_my_schedule.php">🗓️ <span class="text">My Schedule</span></a>
<a href="tutor_profile.php">👤 <span class="text">Profile</span></a>
<a href="../auth/logout.php">🚪 <span class="text">Logout</span></a>
</div>
</div>
<?php else: ?>
<!-- TUTEE SIDEBAR -->
<div class="sidebar" id="sidebar">
<div class="toggle-btn" onclick="toggleSidebar()" id="toggleIcon">◀</div>
<div class="brand">🎓 Tutee</div>
<div class="menu">
<a href="tutee_dashboard.php">🏠 <span class="text">Home</span></a>
<a href="tutee_availability.php">⏰ <span class="text">Availability</span></a>
<a href="connect.php" class="active">🤝 <span class="text">Find Tutors</span></a>
<a href="tutee_my_schedule.php">🗓️ <span class="text">My Learning</span></a>
<a href="tutee_profile.php">👤 <span class="text">Profile</span></a>
<a href="../auth/logout.php">🚪 <span class="text">Logout</span></a>
</div>
</div>
<?php endif; ?>

<div class="main">

<h1><?php echo ($role === 'tutor') ? "Available Tutees" : "Available Tutors"; ?></h1>

<!-- SUBJECT FILTER -->
<div class="card">
<form method="get">
<select name="subject">
<option value="">All Subjects</option>
<?php foreach ($subjects as $s): ?>
<option value="<?php echo htmlspecialchars($s); ?>"
<?php if ($filter_subject === $s) echo "selected"; ?>>
<?php echo htmlspecialchars($s); ?>
</option>
<?php endforeach; ?>
</select>
<button class="btn">Filter</button>
</form>
</div>

<!-- PROFILES -->
<div class="profile-grid">

<?php if (count($profiles) === 0): ?>
<p>No matching profiles found.</p>
<?php endif; ?>

<?php foreach ($profiles as $p): ?>
<div class="card profile-card">
<img src="<?php
echo !empty($p['profile_image'])
? "../uploads/profile/" . $p['profile_image']
: "../assets/default_profile.png";
?>" class="avatar">

<h3><?php echo htmlspecialchars($p['full_name']); ?></h3>
<p><?php echo htmlspecialchars($p['program']); ?></p>

<p><b>Subjects:</b>
<?php
echo htmlspecialchars(
$role === 'tutor' ? $p['subjects'] : $p['subjects']
);
?>
</p>

<a href="request_session.php?user_id=<?php echo $p['user_id']; ?>" class="btn">
Request Session
</a>
</div>
<?php endforeach; ?>

</div>
</div>
</div>

<script>
function toggleSidebar(){
    const s=document.getElementById('sidebar');
    const i=document.getElementById('toggleIcon');
    s.classList.toggle('collapsed');
    i.textContent=s.classList.contains('collapsed')?'▶':'◀';
}
</script>

</body>
</html>
