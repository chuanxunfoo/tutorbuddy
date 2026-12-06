<?php
session_start();
include("../config/db.php");

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'tutor') {
    header("Location: ../auth/login.php");
    exit();
}

$schedule_id = isset($_GET['schedule_id']) ? intval($_GET['schedule_id']) : 0;

// Fetch schedule info
$stmt = $conn->prepare("SELECT * FROM tutoring_schedule WHERE schedule_id = ?");
$stmt->bind_param("i", $schedule_id);
$stmt->execute();
$schedule = $stmt->get_result()->fetch_assoc();

if (!$schedule) {
    die("Schedule not found.");
}

// Fetch sessions
$stmt = $conn->prepare("
    SELECT * FROM tutoring_sessions 
    WHERE schedule_id = ?
    ORDER BY session_no ASC
");
$stmt->bind_param("i", $schedule_id);
$stmt->execute();
$sessions = $stmt->get_result();
?>

<!DOCTYPE html>
<html>
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
<title>Session Log | TutorBuddy</title>
<style>
body { font-family: Arial; background:#f4f6f8; padding:20px; }
.container { max-width: 1000px; background:#fff; margin:auto; padding:20px; border-radius:8px; }
table { width:100%; border-collapse: collapse; margin-top:20px; }
th, td { border:1px solid #ddd; padding:10px; text-align:center; }
th { background:#007BFF; color:#fff; }
a.btn {
    padding:6px 10px;
    background:#007BFF;
    color:#fff;
    text-decoration:none;
    border-radius:4px;
}
a.delete { background:#dc3545; }
</style>
</head>

<body>

<div class="container">
<h2>Tutoring Session Log</h2>

<p><strong>Tutor:</strong> <?php echo htmlspecialchars($schedule['tutor_name']); ?></p>
<p><strong>Tutee:</strong> <?php echo htmlspecialchars($schedule['tutee_name']); ?></p>
<p><strong>Subject:</strong> <?php echo htmlspecialchars($schedule['subject']); ?></p>

<a href="add_session.php?schedule_id=<?php echo $schedule_id; ?>" class="btn">+ Add Session</a>

<table>
<tr>
    <th>Session No</th>
    <th>Date</th>
    <th>Time</th>
    <th>Venue</th>
    <th>Topic / Question Discussed</th>
    <th>Action</th>
</tr>

<?php if ($sessions->num_rows > 0) { ?>
    <?php while ($row = $sessions->fetch_assoc()) { ?>
    <tr>
        <td><?php echo $row['session_no']; ?></td>
        <td><?php echo $row['session_date']; ?></td>
        <td><?php echo $row['session_time']; ?></td>
        <td><?php echo htmlspecialchars($row['venue']); ?></td>
        <td><?php echo htmlspecialchars($row['topic']); ?></td>
        <td>
            <a class="btn delete" 
               href="delete_session.php?session_id=<?php echo $row['session_id']; ?>&schedule_id=<?php echo $schedule_id; ?>"
               onclick="return confirm('Delete this session?')">
               Delete
            </a>
        </td>
    </tr>
    <?php } ?>
<?php } else { ?>
<tr>
    <td colspan="6">No sessions recorded yet.</td>
</tr>
<?php } ?>

</table>

<br>
<a href="tutor_dashboard.php">← Back to Dashboard</a>

</div>
</body>
</html>
