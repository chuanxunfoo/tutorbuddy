<?php
session_start();
include("../config/db.php");

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'tutor') {
    header("Location: ../auth/login.php");
    exit();
}

$session_id  = intval($_GET['session_id']);
$schedule_id = intval($_GET['schedule_id']);

$stmt = $conn->prepare("DELETE FROM tutoring_sessions WHERE session_id = ?");
$stmt->bind_param("i", $session_id);
$stmt->execute();

header("Location: tutor_sessions.php?schedule_id=$schedule_id");
exit();
