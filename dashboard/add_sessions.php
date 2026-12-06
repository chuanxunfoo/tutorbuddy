<?php
session_start();
include("../config/db.php");

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'tutor') {
    header("Location: ../auth/login.php");
    exit();
}

$schedule_id = isset($_GET['schedule_id']) ? intval($_GET['schedule_id']) : 0;

if (isset($_POST['add'])) {

    $no    = intval($_POST['session_no']);
    $date  = $_POST['session_date'];
    $time  = $_POST['session_time'];
    $venue = trim($_POST['venue']);
    $topic = trim($_POST['topic']);

    $stmt = $conn->prepare("
        INSERT INTO tutoring_sessions
        (schedule_id, session_no, session_date, session_time, venue, topic)
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    $stmt->bind_param("iissss", $schedule_id, $no, $date, $time, $venue, $topic);
    $stmt->execute();

    header("Location: tutor_sessions.php?schedule_id=$schedule_id");
    exit();
}
?>

<!DOCTYPE html>
<html>
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
<title>Add Session</title>
<style>
body { font-family: Arial; background:#f4f6f8; }
.container { max-width:600px; background:#fff; margin:40px auto; padding:20px; border-radius:8px; }
input, textarea {
    width:100%;
    padding:10px;
    margin-bottom:15px;
}
button {
    background:#007BFF;
    color:#fff;
    padding:10px;
    border:none;
    width:100%;
}
</style>
</head>

<body>
<div class="container">
<h2>Add Tutoring Session</h2>

<form method="POST">

<label>Session Number *</label>
<input type="number" name="session_no" required>

<label>Date *</label>
<input type="date" name="session_date" required>

<label>Time *</label>
<input type="text" name="session_time" placeholder="e.g. 2:00pm - 3:00pm" required>

<label>Venue *</label>
<input type="text" name="venue" placeholder="Campus / Room" required>

<label>Topic / Question Discussed *</label>
<textarea name="topic" required></textarea>

<button type="submit" name="add">Save Session</button>

</form>
</div>
</body>
</html>
