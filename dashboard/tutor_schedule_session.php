<?php
session_start();
include("../config/db.php");
require_once __DIR__ . '/../includes/booking_helpers.php';
require_once __DIR__ . '/../includes/sheets_sync.php';

if (!isset($_SESSION['tutor_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$tutor_id = (int)$_SESSION['tutor_id'];

/* =========================
   BULLETPROOF PARAMETER HANDLING
========================= */
$mode        = isset($_GET['mode']) ? $_GET['mode'] : 'single';
$request_id  = isset($_GET['request_id']) ? (int) $_GET['request_id'] : 0;
$from        = isset($_GET['from']) ? $_GET['from'] : 'tutor_requests';

$subject = '';
$date = '';
$start = '';
$end = '';
$tutees = array();

if ($mode === 'group') {
    // Group logic aggregates multiple requests, so we must rely on GET parameters
    $subject     = isset($_GET['subject']) ? trim($_GET['subject']) : '';
    $date        = (!empty($_GET['date'])) ? trim($_GET['date']) : '';
    $start       = (!empty($_GET['start'])) ? trim($_GET['start']) : '';
    $end         = (!empty($_GET['end'])) ? trim($_GET['end']) : '';
    
    $tutee_ids = isset($_GET['tutees']) ? $_GET['tutees'] : '';
    if ($tutee_ids === '') {
        die("⚠️ Error: No students selected for the group session.");
    }
    $tutees = array_filter(array_map('intval', explode(',', $tutee_ids)));
    
} else {
    // SINGLE LOGIC - Fetch safely, allowing empty subjects (General Sessions)
    $tutee_id = isset($_GET['tutee_id']) ? (int)$_GET['tutee_id'] : 0;
    $subject  = isset($_GET['subject']) ? trim($_GET['subject']) : null;
    $date     = isset($_GET['date']) ? trim($_GET['date']) : null;
    $start    = isset($_GET['start']) ? trim($_GET['start']) : null;
    $end      = isset($_GET['end']) ? trim($_GET['end']) : null;
    
    if ($request_id > 0) {
        $stmt = $conn->prepare("SELECT tutee_id, subject, preferred_date, preferred_start, preferred_end FROM tutor_requests WHERE request_id=?");
        $stmt->bind_param("i", $request_id);
        $stmt->execute();
        $stmt->bind_result($db_tid, $db_sub, $db_date, $db_start, $db_end);
        if ($stmt->fetch()) {
            if (!$tutee_id) $tutee_id = $db_tid;
            if ($subject === null) $subject = (string)$db_sub;
            if ($date === null) $date = (string)$db_date;
            if ($start === null) $start = (string)$db_start;
            if ($end === null) $end = (string)$db_end;
        }
        $stmt->close();
    }
    
    // Convert any remaining nulls to empty strings safely
    $subject = (string)$subject;
    $date = (string)$date;
    $start = (string)$start;
    $end = (string)$end;

    // Only fail if the actual Student ID is missing
    if (!$tutee_id) {
        die("<div style='padding:40px; font-family:sans-serif; background:#f8fafc; height:100vh; display:flex; justify-content:center; align-items:center;'>
                <div style='background:#fff; padding:40px; border-radius:20px; box-shadow:0 10px 25px rgba(0,0,0,0.1); max-width:500px;'>
                    <h2 style='color:#ef4444; margin-top:0;'>⚠️ Diagnostic Error</h2>
                    <p style='color:#64748b;'>The scheduling page did not receive the required student information.</p>
                    <div style='background:#f1f5f9; padding:20px; border-radius:12px; margin-bottom:20px;'>
                        <b>Diagnostic Data:</b><br><br>
                        Mode: " . htmlspecialchars($mode) . "<br>
                        Request ID: " . $request_id . "<br>
                        Tutee ID: " . $tutee_id . "<br>
                    </div>
                    <a href='tutor_requests.php' style='display:inline-block; padding:12px 24px; background:#2563eb; color:#fff; text-decoration:none; border-radius:10px; font-weight:bold;'>Return to Requests</a>
                </div>
             </div>");
    }
    $tutees[] = $tutee_id;
}

/* FETCH DATE/TIME IF MISSING */
$is_flexible = false;
if (empty($date) || empty($start) || empty($end)) {
    $is_flexible = true;
}

if (!$is_flexible) {
    $date  = date("Y-m-d", strtotime($date));
    $start = date("H:i:s", strtotime($start));
    $end   = date("H:i:s", strtotime($end));
}

/* FETCH TUTEE INFO */
$tutee_info = array();
foreach ($tutees as $tid) {
    $stmt = $conn->prepare("SELECT full_name, program FROM users WHERE user_id=? AND role='tutee'");
    $stmt->bind_param("i", $tid);
    $stmt->execute();
    $stmt->bind_result($name, $program);
    $stmt->fetch();
    $stmt->close();
    if ($name) $tutee_info[] = array('id' => $tid, 'name' => $name, 'program' => $program ?: 'Unknown');
}

if (empty($tutee_info)) die("⚠️ Invalid tutee selected.");

/* SESSION NUMBER LOGIC */
$session_numbers = array();
foreach ($tutees as $tid) {
    $stmt = $conn->prepare("SELECT COALESCE(MAX(session_number), 0) FROM tutor_sessions WHERE tutor_id=? AND tutee_id=? AND subject=?");
    $stmt->bind_param("iis", $tutor_id, $tid, $subject);
    $stmt->execute(); $stmt->bind_result($last_sn); $stmt->fetch(); $stmt->close();
    $session_numbers[$tid] = $last_sn + 1;
}

/* HANDLE SUBMIT */
if (isset($_POST['schedule'])) {
    $venue = isset($_POST['venue']) ? trim($_POST['venue']) : '';
    if ($venue === '') die("⚠️ Venue is required.");

    // Capture the manually inputted date/time if it was flexible
    if ($is_flexible) {
        $date = isset($_POST['manual_date']) ? $_POST['manual_date'] : '';
        $start = isset($_POST['manual_start']) ? $_POST['manual_start'] : '';
        $end = isset($_POST['manual_end']) ? $_POST['manual_end'] : '';
        
        if ($date === '' || $start === '' || $end === '') die("⚠️ Date and Time are required.");
        
        $date  = date("Y-m-d", strtotime($date));
        $start = date("H:i:s", strtotime($start));
        $end   = date("H:i:s", strtotime($end));
    }

    // Conflict checks — sessions + pending requests for tutor and every tutee
    if (strtotime($end) <= strtotime($start)) {
        die("Invalid time range. End time must be after start time.");
    }
    foreach ($tutees as $tid) {
        if (tb_has_booking_conflict($conn, $tutor_id, $tid, $date, $start, $end, 0, $request_id)) {
            die("Time conflict detected. This window is already booked or has a pending request.");
        }
    }

    $conn->begin_transaction();
    try {
        $group_id = null;
        if ($mode === 'group') {
            $res = $conn->query("SELECT IFNULL(MAX(group_id), 0) FROM tutor_sessions");
            $row = $res->fetch_row();
            $group_id = (int)$row[0] + 1;
        }

        $created_by_tutee = array();
        foreach ($tutees as $tid) {
            $stmt = $conn->prepare("INSERT INTO tutor_sessions (tutor_id, tutee_id, subject, session_number, session_date, start_time, end_time, venue, status, group_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'scheduled', ?, NOW())");
            $stmt->bind_param("iisissssi", $tutor_id, $tid, $subject, $session_numbers[$tid], $date, $start, $end, $venue, $group_id);
            $stmt->execute();
            $newSid = (int)$stmt->insert_id;
            $stmt->close();
            $created_by_tutee[$tid] = $newSid;
            tb_sheets_log_session('scheduled', array(
                'session_id' => $newSid, 'group_id' => $group_id, 'tutor_id' => $tutor_id, 'tutee_id' => $tid,
                'subject' => $subject, 'session_date' => $date, 'start_time' => $start, 'end_time' => $end,
                'venue' => $venue, 'status' => 'scheduled'
            ));
        }

        // Link requests → sessions so every dashboard reads the same record
        if ($mode === 'single' && $request_id > 0) {
            $sid = reset($created_by_tutee);
            $stmt = $conn->prepare("UPDATE tutor_requests SET status='scheduled', session_type='individual', session_id=? WHERE request_id=? AND tutor_id=?");
            $stmt->bind_param("iii", $sid, $request_id, $tutor_id);
            $stmt->execute();
            $stmt->close();
        } else if ($mode === 'group') {
            foreach ($created_by_tutee as $tid => $sid) {
                $stmt = $conn->prepare("UPDATE tutor_requests SET status='scheduled', session_type='group', session_id=? WHERE tutor_id=? AND tutee_id=? AND subject=? AND preferred_date=? AND preferred_start=? AND preferred_end=? AND status='pending'");
                $stmt->bind_param("iiissss", $sid, $tutor_id, $tid, $subject, $date, $start, $end);
                $stmt->execute();
                $stmt->close();
            }
        }

        $conn->commit();
    } catch (Exception $e) {
        $conn->rollback();
        die("Could not schedule session. Please try again.");
    }

    header("Location: tutor_my_schedule.php?scheduled=1");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <title>Finalize Schedule | TutorBuddy</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root {
            --primary: #2563eb;
            --dark-navy: #0f172a;
            --bg: #f8fafc;
            --surface: #ffffff;
            --border: #e2e8f0;
            --text-main: #1e293b;
            --text-muted: #64748b;
        }

        body { margin:0; font-family:'Inter', sans-serif; background: var(--bg); color: var(--text-main); -webkit-font-smoothing: antialiased; }
        .container { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        
        .schedule-card {
            background: var(--surface); width: 100%; max-width: 550px; padding: 40px; border-radius: 24px;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
            border: 1px solid var(--border);
        }

        .header { text-align: center; margin-bottom: 30px; }
        .header h1 { font-size: 1.75rem; font-weight: 800; color: var(--dark-navy); margin: 0; letter-spacing: -0.02em; }
        .header p { color: var(--text-muted); margin-top: 8px; font-weight: 500; }

        .summary-box {
            background: #f8fafc; border: 1px solid var(--border); border-radius: 16px; padding: 24px; margin-bottom: 30px;
        }
        .summary-item { display: flex; justify-content: space-between; margin-bottom: 12px; font-size: 0.9rem; }
        .summary-item:last-child { margin-bottom: 0; border-top: 1px solid var(--border); padding-top: 12px; margin-top: 12px; }
        .label { color: var(--text-muted); font-weight: 600; }
        .value { color: var(--dark-navy); font-weight: 700; text-align: right; }

        .mode-badge {
            display: inline-block; padding: 4px 12px; border-radius: 100px; font-size: 0.7rem; font-weight: 800;
            text-transform: uppercase; margin-bottom: 15px;
            background: <?php echo ($mode === 'group') ? '#eff6ff' : '#f0fdf4'; ?>;
            color: <?php echo ($mode === 'group') ? '#2563eb' : '#16a34a'; ?>;
        }

        .form-group { margin-bottom: 24px; }
        .form-group label { display: block; font-size: 0.85rem; font-weight: 700; color: var(--dark-navy); margin-bottom: 8px; }
        .form-group input {
            width: 100%; padding: 14px 18px; border-radius: 12px; border: 2px solid var(--border); box-sizing: border-box;
            font-family: inherit; font-size: 1rem; font-weight: 500; outline: none; transition: all 0.2s;
        }
        .form-group input:focus { border-color: var(--primary); box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1); }

        .btn-submit {
            width: 100%; padding: 16px; background: var(--dark-navy); color: white; border: none;
            border-radius: 14px; font-size: 1rem; font-weight: 700; cursor: pointer;
            display: flex; align-items: center; justify-content: center; gap: 10px;
            transition: transform 0.2s;
        }
        .btn-submit:hover { background: #1e293b; transform: translateY(-2px); }
        
        .footer-link { text-align: center; margin-top: 20px; }
        .footer-link a { color: var(--text-muted); text-decoration: none; font-size: 0.85rem; font-weight: 600; }
        .footer-link a:hover { color: var(--primary); }
    </style>
</head>
<body>
    <div class="container">
        <div class="schedule-card">
            <div class="header">
                <div class="mode-badge"><?php echo $mode; ?> session</div>
                <h1>Confirm Details</h1>
                <p>Assign a location to finalize this session</p>
            </div>

            <div class="summary-box">
                <div class="summary-item">
                    <span class="label">Subject</span>
                    <span class="value"><?php echo $subject ? htmlspecialchars($subject) : 'General Session'; ?></span>
                </div>
                <div class="summary-item">
                    <span class="label">Date</span>
                    <span class="value"><?php echo $is_flexible ? 'To be set below' : date('l, d M Y', strtotime($date)); ?></span>
                </div>
                <div class="summary-item">
                    <span class="label">Time Slot</span>
                    <span class="value"><?php echo $is_flexible ? 'To be set below' : date('h:i A', strtotime($start)) . ' - ' . date('h:i A', strtotime($end)); ?></span>
                </div>
                <div class="summary-item" style="flex-direction: column; align-items: flex-start; gap: 4px;">
                    <span class="label">Student(s)</span>
                    <span class="value" style="text-align: left;">
                        <?php 
                        $names = array();
                        foreach($tutee_info as $t) { $names[] = htmlspecialchars($t['name']); }
                        echo implode(", ", $names);
                        ?>
                    </span>
                </div>
            </div>

            <form method="POST">
                <?php if($is_flexible): ?>
                    <div class="form-group">
                        <label for="manual_date">Session Date <span style="color: #ef4444;">*</span></label>
                        <input type="date" id="manual_date" name="manual_date" required min="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div style="display: flex; gap: 15px;">
                        <div class="form-group" style="flex: 1;">
                            <label for="manual_start">Start Time <span style="color: #ef4444;">*</span></label>
                            <input type="time" id="manual_start" name="manual_start" required>
                        </div>
                        <div class="form-group" style="flex: 1;">
                            <label for="manual_end">End Time <span style="color: #ef4444;">*</span></label>
                            <input type="time" id="manual_end" name="manual_end" required>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <label for="venue">Session venue</label>
                    <input type="text" id="venue" name="venue" placeholder="e.g. Library L3 · Room 402, or https://zoom.us/j/…" required autofocus>
                    <small class="tb-hint" style="display:block;margin-top:6px;color:#64748b;">Use a clear campus room or a full meeting link so both dashboards show the same place.</small>
                </div>

                <button type="submit" name="schedule" class="btn-submit">
                    Finalize Schedule <i class="fa-solid fa-arrow-right"></i>
                </button>
            </form>

            <div class="footer-link">
                <a href="<?php echo ($from === 'connect') ? 'connect.php' : 'tutor_requests.php'; ?>">
                    <i class="fa-solid fa-xmark"></i> Cancel and go back
                </a>
            </div>
        </div>
    </div>
</body>
</html>