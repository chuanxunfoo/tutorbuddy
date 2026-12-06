<?php
session_start();
include("../config/db.php");

/* =========================
   SECURITY CHECK
========================= */
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'tutee') {
    header("Location: ../auth/login.php");
    exit();
}

$tutee_id = (int) $_SESSION['user_id'];

/* =========================
   GET & SANITIZE INPUT
========================= */
$subject = isset($_POST['subject']) ? trim($_POST['subject']) : '';
$learning_goals = isset($_POST['learning_goals']) ? trim($_POST['learning_goals']) : '';

if ($subject === '') {
    die("Subject is required.");
}

/* =========================
   PHASE 1: FETCH MATCHING TUTORS
========================= */
$tutor_ids = array();

$tutor_stmt = $conn->prepare("
    SELECT tutor_id 
    FROM tutor_subjects 
    WHERE subject = ?
");

if (!$tutor_stmt) {
    die("Prepare failed (tutor lookup): " . $conn->error);
}

$tutor_stmt->bind_param("s", $subject);
$tutor_stmt->execute();
$tutor_stmt->bind_result($tutor_id);

while ($tutor_stmt->fetch()) {
    $tutor_ids[] = $tutor_id;
}

$tutor_stmt->close();

/* =========================
   IF NO TUTORS FOUND
========================= */
if (count($tutor_ids) === 0) {
    header("Location: tutee_requests.php?no_tutor=1");
    exit();
}

/* =========================
   PHASE 2: INSERT REQUESTS
========================= */
$insert_stmt = $conn->prepare("
    INSERT INTO tutor_requests 
    (tutee_id, subject, learning_goals, tutor_id, status)
    VALUES (?, ?, ?, ?, 'pending')
");

if (!$insert_stmt) {
    die("Prepare failed (insert request): " . $conn->error);
}

foreach ($tutor_ids as $tid) {
    $insert_stmt->bind_param(
        "issi",
        $tutee_id,
        $subject,
        $learning_goals,
        $tid
    );
    $insert_stmt->execute();
}

$insert_stmt->close();

/* =========================
   REDIRECT BACK
========================= */
header("Location: tutee_requests.php?success=1");
exit();
?>
