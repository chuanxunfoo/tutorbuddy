<?php
session_start();
include("../config/db.php");

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'tutor') {
    header("Location: ../auth/login.php");
    exit();
}

$tutor_id = $_SESSION['user_id'];
$tutor_name = $_SESSION['name'];
$message = "";

if (isset($_POST['save_schedule'])) {

    $tutee_name = trim($_POST['tutee_name']);
    $subject = trim($_POST['subject']);
    $lecturer = trim($_POST['subject_lecturer']);
    $pre = trim($_POST['pre_result']);
    $post = trim($_POST['post_result']);

    $stmt = $conn->prepare("
        INSERT INTO tutoring_schedule 
        (tutor_id, tutor_name, tutee_name, subject, subject_lecturer, pre_result, post_result)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->bind_param(
        "issssss",
        $tutor_id,
        $tutor_name,
        $tutee_name,
        $subject,
        $lecturer,
        $pre,
        $post
    );

    if ($stmt->execute()) {
        $message = "✅ Schedule saved successfully.";
    } else {
        $message = "❌ Failed to save schedule.";
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
<title>Tutoring Schedule | TutorBuddy</title>
<style>
body { font-family: Arial; background: #f4f6f8; }
.container {
    max-width: 800px;
    background: #fff;
    margin: 30px auto;
    padding: 25px;
    border-radius: 8px;
}
h2 { color: #007BFF; }
label { font-weight: bold; }
input {
    width: 100%;
    padding: 10px;
    margin-bottom: 15px;
}
button {
    background: #007BFF;
    color: #fff;
    padding: 10px;
    border: none;
    width: 100%;
}
.message { font-weight: bold; margin-bottom: 15px; }
</style>
</head>

<body>

<div class="container">
<h2>Peer-to-Peer Tutoring Schedule Form</h2>

<?php if ($message != "") echo "<p class='message'>$message</p>"; ?>

<form method="POST">

<label>Tutor Name</label>
<input type="text" value="<?php echo htmlspecialchars($tutor_name); ?>" disabled>

<label>Peer Tutee Name *</label>
<input type="text" name="tutee_name" required>

<label>Subject Tutored *</label>
<input type="text" name="subject" required>

<label>Subject Lecturer Name *</label>
<input type="text" name="subject_lecturer" required>

<label>Result (Before Tutoring)</label>
<input type="text" name="pre_result">

<label>Result (After 8 Sessions)</label>
<input type="text" name="post_result">

<button type="submit" name="save_schedule">Save Schedule</button>

</form>

<br>
<a href="tutor_dashboard.php"><- Back to Dashboard</a>

</div>
</body>
</html>
