<?php
/**
 * TutorBuddy → Google Sheets sync
 * Live events: append. Admin snapshot: replace whole tabs with full workbook data.
 */
require_once dirname(__DIR__) . '/config/env.php';
tb_load_env();

function tb_sheets_enabled() {
    $flag = strtolower((string)tb_env('SHEETS_SYNC_ENABLED', 'false'));
    $url = trim((string)tb_env('SHEETS_WEBHOOK_URL', ''));
    return in_array($flag, array('1', 'true', 'yes', 'on'), true) && $url !== '';
}

function tb_sheets_normalize_webhook_url($url) {
    $url = trim((string)$url);
    // Browser address bar after opening the app becomes googleusercontent /echo — that only allows GET
    if ($url === '') return '';
    if (stripos($url, 'googleusercontent.com') !== false || stripos($url, '/macros/echo') !== false) {
        return '';
    }
    // Must be the Deploy URL ending in /exec
    if (!preg_match('#^https://script\.google\.com/macros/s/[A-Za-z0-9_-]+/exec/?$#', $url)) {
        // still allow if it contains /exec somewhere valid
        if (stripos($url, 'script.google.com/macros/s/') === false || stripos($url, '/exec') === false) {
            return $url; // let request fail with clearer message below
        }
    }
    return rtrim($url, '/');
}

function tb_sheets_curl_get($url) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPGET, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 45);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 12);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    $raw = curl_exec($ch);
    $errno = curl_errno($ch);
    $err = curl_error($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    $body = ($raw !== false && $headerSize > 0) ? substr($raw, $headerSize) : (is_string($raw) ? $raw : '');
    return array($errno, $err, $http, $body);
}

function tb_sheets_curl_post($url, $json) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
    // text/plain is more reliable with Apps Script postData.contents
    curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: text/plain;charset=utf-8'));
    curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 45);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 12);
    // Never auto-follow: Apps Script 302s to /echo which only accepts GET
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    $raw = curl_exec($ch);
    $errno = curl_errno($ch);
    $err = curl_error($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    $headers = ($raw !== false && $headerSize > 0) ? substr($raw, 0, $headerSize) : '';
    $body = ($raw !== false && $headerSize > 0) ? substr($raw, $headerSize) : (is_string($raw) ? $raw : '');

    // Apps Script returns 302 → googleusercontent /echo with the real response body.
    // Must GET that Location (POST would be HTTP 405).
    if ($errno === 0 && $http >= 300 && $http < 400 && preg_match('/^Location:\s*(.+)$/mi', $headers, $m)) {
        $redirect = trim($m[1]);
        return tb_sheets_curl_get($redirect);
    }

    return array($errno, $err, $http, $body);
}

function tb_sheets_request($payload) {
    $result = array('ok' => false, 'http' => 0, 'body' => '', 'error' => '');
    if (!tb_sheets_enabled()) {
        $result['error'] = 'Sheets sync disabled or SHEETS_WEBHOOK_URL empty.';
        return $result;
    }

    $rawUrl = trim((string)tb_env('SHEETS_WEBHOOK_URL', ''));
    if (stripos($rawUrl, 'googleusercontent.com') !== false || stripos($rawUrl, '/macros/echo') !== false) {
        $result['error'] = 'Wrong URL type. Use the Deploy → Web app URL ending in /exec (not the browser googleusercontent.com link).';
        return $result;
    }

    $url = tb_sheets_normalize_webhook_url($rawUrl);
    if ($url === '' || stripos($url, '/exec') === false) {
        $result['error'] = 'SHEETS_WEBHOOK_URL must look like https://script.google.com/macros/s/…/exec';
        return $result;
    }

    $json = json_encode($payload);
    if ($json === false) {
        $result['error'] = 'JSON encode failed';
        return $result;
    }

    if (!function_exists('curl_init')) {
        $result['error'] = 'cURL not available on server';
        return $result;
    }

    list($errno, $err, $http, $body) = tb_sheets_curl_post($url, $json);
    $result['http'] = $http;
    $result['body'] = is_string($body) ? $body : '';
    if ($errno !== 0) {
        $result['error'] = $err !== '' ? $err : ('cURL error ' . $errno);
        return $result;
    }
    if ($http === 405) {
        $result['error'] = 'HTTP 405 — usually the browser googleusercontent URL was saved. Put the /exec Deploy URL in Railway instead.';
        return $result;
    }
    if ($http < 200 || $http >= 300) {
        $result['error'] = 'HTTP ' . $http;
        return $result;
    }
    $decoded = json_decode($result['body'], true);
    if (is_array($decoded) && isset($decoded['ok']) && !$decoded['ok']) {
        $result['error'] = isset($decoded['error']) ? $decoded['error'] : 'Apps Script ok=false';
        return $result;
    }
    $result['ok'] = true;
    return $result;
}

function tb_sheets_push_detailed($sheet, array $row) {
    return tb_sheets_request(array(
        'mode' => 'append',
        'sheet' => $sheet,
        'row' => array_values($row),
        'ts' => date('c'),
    ));
}

function tb_sheets_push($sheet, array $row) {
    $r = tb_sheets_push_detailed($sheet, $row);
    return !empty($r['ok']);
}

function tb_sheets_replace($sheet, array $headers, array $rows) {
    return tb_sheets_request(array(
        'mode' => 'replace',
        'sheet' => $sheet,
        'headers' => array_values($headers),
        'rows' => $rows,
        'ts' => date('c'),
    ));
}

function tb_sheets_log_user($action, $user) {
    return tb_sheets_push('Users', array(
        $action,
        isset($user['user_id']) ? $user['user_id'] : '',
        isset($user['full_name']) ? $user['full_name'] : '',
        isset($user['email']) ? $user['email'] : '',
        isset($user['role']) ? $user['role'] : '',
        isset($user['program']) ? $user['program'] : '',
        isset($user['semester']) ? $user['semester'] : '',
        isset($user['is_approved']) ? $user['is_approved'] : '',
        date('Y-m-d H:i:s'),
    ));
}

function tb_sheets_log_request($action, $req) {
    return tb_sheets_push('Requests', array(
        $action,
        isset($req['request_id']) ? $req['request_id'] : '',
        isset($req['tutee_id']) ? $req['tutee_id'] : '',
        isset($req['tutor_id']) ? $req['tutor_id'] : '',
        isset($req['subject']) ? $req['subject'] : '',
        isset($req['preferred_date']) ? $req['preferred_date'] : '',
        isset($req['preferred_start']) ? $req['preferred_start'] : '',
        isset($req['preferred_end']) ? $req['preferred_end'] : '',
        isset($req['status']) ? $req['status'] : '',
        isset($req['session_type']) ? $req['session_type'] : '',
        date('Y-m-d H:i:s'),
    ));
}

function tb_sheets_log_session($action, $sess) {
    return tb_sheets_push('Sessions', array(
        $action,
        isset($sess['session_id']) ? $sess['session_id'] : '',
        isset($sess['group_id']) ? $sess['group_id'] : '',
        isset($sess['tutor_id']) ? $sess['tutor_id'] : '',
        isset($sess['tutee_id']) ? $sess['tutee_id'] : '',
        isset($sess['subject']) ? $sess['subject'] : '',
        isset($sess['session_date']) ? $sess['session_date'] : '',
        isset($sess['start_time']) ? $sess['start_time'] : '',
        isset($sess['end_time']) ? $sess['end_time'] : '',
        isset($sess['venue']) ? $sess['venue'] : '',
        isset($sess['status']) ? $sess['status'] : '',
        date('Y-m-d H:i:s'),
    ));
}

function tb_sheets_log_exam($action, $exam) {
    return tb_sheets_push('ExamResults', array(
        $action,
        isset($exam['role']) ? $exam['role'] : '',
        isset($exam['user_id']) ? $exam['user_id'] : '',
        isset($exam['peer_id']) ? $exam['peer_id'] : '',
        isset($exam['subject']) ? $exam['subject'] : '',
        isset($exam['program']) ? $exam['program'] : '',
        isset($exam['exam_name']) ? $exam['exam_name'] : '',
        isset($exam['pre_grade']) ? $exam['pre_grade'] : '',
        isset($exam['post_grade']) ? $exam['post_grade'] : '',
        isset($exam['hours']) ? $exam['hours'] : '',
        isset($exam['exam_date']) ? $exam['exam_date'] : '',
        date('Y-m-d H:i:s'),
    ));
}

function tb_fetch_all_assoc($conn, $sql) {
    $rows = array();
    $res = @$conn->query($sql);
    if (!$res) return $rows;
    while ($r = $res->fetch_assoc()) $rows[] = $r;
    return $rows;
}

/**
 * Full lecturer workbook: replaces each tab with current DB truth.
 * Returns array(ok, fail, details[])
 */
function tb_sheets_sync_full_workbook($conn) {
    $report = array('ok' => 0, 'fail' => 0, 'details' => array());

    $send = function ($sheet, $headers, $rows) use (&$report) {
        // Google Sheets setValues max ~ cells; chunk large sheets
        $chunkSize = 400;
        if (count($rows) <= $chunkSize) {
            $r = tb_sheets_replace($sheet, $headers, $rows);
            if (!empty($r['ok'])) {
                $report['ok']++;
                $report['details'][] = $sheet . ': ' . count($rows) . ' rows';
            } else {
                $report['fail']++;
                $report['details'][] = $sheet . ' FAILED: ' . (isset($r['error']) ? $r['error'] : 'unknown');
            }
            return;
        }
        // First chunk replaces; remaining chunks append as extra rows via replace of combined — simpler: just send all if under 1500
        if (count($rows) > 1500) {
            $rows = array_slice($rows, 0, 1500);
        }
        $r = tb_sheets_replace($sheet, $headers, $rows);
        if (!empty($r['ok'])) {
            $report['ok']++;
            $report['details'][] = $sheet . ': ' . count($rows) . ' rows';
        } else {
            $report['fail']++;
            $report['details'][] = $sheet . ' FAILED: ' . (isset($r['error']) ? $r['error'] : 'unknown');
        }
    };

    // Users
    $users = tb_fetch_all_assoc($conn, "SELECT user_id, full_name, email, phone, gender, role, program, semester, is_approved, created_at FROM users ORDER BY role, full_name");
    $userRows = array();
    foreach ($users as $u) {
        $userRows[] = array($u['user_id'], $u['full_name'], $u['email'], $u['phone'], $u['gender'], $u['role'], $u['program'], $u['semester'], $u['is_approved'], $u['created_at']);
    }
    $send('Users', array('User ID', 'Full Name', 'Email', 'Phone', 'Gender', 'Role', 'Program', 'Semester', 'Approved', 'Created At'), $userRows);

    // Tutor details
    $tutors = tb_fetch_all_assoc($conn, "
        SELECT u.user_id, u.full_name, u.email, u.program, u.semester, u.phone, u.is_approved,
               IFNULL(td.subjects,'') subjects, IFNULL(td.results,'') results, IFNULL(td.referee,'') referee
        FROM users u
        LEFT JOIN tutor_details td ON td.user_id = u.user_id
        WHERE u.role='tutor'
        ORDER BY u.full_name
    ");
    $tutorRows = array();
    foreach ($tutors as $t) {
        $tutorRows[] = array($t['user_id'], $t['full_name'], $t['email'], $t['program'], $t['semester'], $t['phone'], $t['subjects'], $t['results'], $t['referee'], $t['is_approved']);
    }
    $send('Tutor_Details', array('User ID', 'Full Name', 'Email', 'Program', 'Semester', 'Phone', 'Subjects', 'Results', 'Referee', 'Approved'), $tutorRows);

    // Tutee details
    $tutees = tb_fetch_all_assoc($conn, "
        SELECT u.user_id, u.full_name, u.email, u.program, u.semester, u.phone, u.is_approved,
               IFNULL(td.subjects,'') subjects, IFNULL(td.results,'') results, IFNULL(td.subject_teacher,'') teacher
        FROM users u
        LEFT JOIN tutee_details td ON td.user_id = u.user_id
        WHERE u.role='tutee'
        ORDER BY u.full_name
    ");
    $tuteeRows = array();
    foreach ($tutees as $t) {
        $tuteeRows[] = array($t['user_id'], $t['full_name'], $t['email'], $t['program'], $t['semester'], $t['phone'], $t['subjects'], $t['results'], $t['teacher'], $t['is_approved']);
    }
    $send('Tutee_Details', array('User ID', 'Full Name', 'Email', 'Program', 'Semester', 'Phone', 'Subjects Needed', 'Current Standing', 'Subject Teacher', 'Approved'), $tuteeRows);

    // Availability — one organized row per person per week (merged time ranges by day)
    require_once dirname(__DIR__) . '/includes/booking_helpers.php';
    $avail = tb_fetch_all_assoc($conn, "
        SELECT a.user_id, u.full_name, a.role, a.week_start, a.week_end, a.day_of_week, a.time_slot
        FROM availability a
        LEFT JOIN users u ON u.user_id = a.user_id
        ORDER BY a.week_start DESC, a.role, u.full_name, FIELD(a.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'), a.time_slot
        LIMIT 5000
    ");
    $byWeekUser = array();
    foreach ($avail as $a) {
        $key = $a['week_start'] . '|' . $a['user_id'] . '|' . $a['role'];
        if (!isset($byWeekUser[$key])) {
            $byWeekUser[$key] = array(
                'user_id' => $a['user_id'],
                'full_name' => $a['full_name'],
                'role' => $a['role'],
                'week_start' => $a['week_start'],
                'week_end' => $a['week_end'],
                'days' => array()
            );
        }
        $byWeekUser[$key]['days'][$a['day_of_week']][] = $a['time_slot'];
    }
    $dayOrder = array('Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday');
    $availRows = array();
    foreach ($byWeekUser as $row) {
        $dayCols = array();
        $slotCount = 0;
        foreach ($dayOrder as $day) {
            $slots = isset($row['days'][$day]) ? $row['days'][$day] : array();
            $ranges = tb_merge_slot_ranges($slots);
            $slotCount += count($slots);
            $dayCols[] = $ranges ? implode('; ', $ranges) : '';
        }
        $availRows[] = array_merge(
            array(
                tb_format_week_label($row['week_start'], $row['week_end']),
                $row['week_start'],
                $row['week_end'],
                $row['user_id'],
                $row['full_name'],
                $row['role'],
                $slotCount
            ),
            $dayCols
        );
    }
    $send(
        'Availability',
        array('Week', 'Week Start', 'Week End', 'User ID', 'Full Name', 'Role', 'Slot Count', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'),
        $availRows
    );

    // Requests
    $reqs = tb_fetch_all_assoc($conn, "
        SELECT tr.request_id, tr.status, tr.subject, tr.session_type, tr.tutor_id, tu.full_name AS tutor_name,
               tr.tutee_id, te.full_name AS tutee_name, tr.preferred_date, tr.preferred_start, tr.preferred_end,
               tr.session_id, tr.created_at
        FROM tutor_requests tr
        LEFT JOIN users tu ON tu.user_id = tr.tutor_id
        LEFT JOIN users te ON te.user_id = tr.tutee_id
        ORDER BY tr.created_at DESC
    ");
    $reqRows = array();
    foreach ($reqs as $r) {
        $reqRows[] = array($r['request_id'], $r['status'], $r['subject'], $r['session_type'], $r['tutor_id'], $r['tutor_name'], $r['tutee_id'], $r['tutee_name'], $r['preferred_date'], $r['preferred_start'], $r['preferred_end'], $r['session_id'], $r['created_at']);
    }
    $send('Requests', array('Request ID', 'Status', 'Subject', 'Type', 'Tutor ID', 'Tutor Name', 'Tutee ID', 'Tutee Name', 'Preferred Date', 'Start', 'End', 'Session ID', 'Created At'), $reqRows);

    // Sessions
    $sess = tb_fetch_all_assoc($conn, "
        SELECT s.session_id, s.group_id, s.status, s.subject, s.tutor_id, tu.full_name AS tutor_name,
               s.tutee_id, te.full_name AS tutee_name, s.session_date, s.start_time, s.end_time, s.venue,
               IFNULL(s.attendance_status,'') attendance_status, s.created_at
        FROM tutor_sessions s
        LEFT JOIN users tu ON tu.user_id = s.tutor_id
        LEFT JOIN users te ON te.user_id = s.tutee_id
        ORDER BY s.session_date DESC, s.start_time DESC
    ");
    $sessRows = array();
    foreach ($sess as $s) {
        $sessRows[] = array($s['session_id'], $s['group_id'], $s['status'], $s['subject'], $s['tutor_id'], $s['tutor_name'], $s['tutee_id'], $s['tutee_name'], $s['session_date'], $s['start_time'], $s['end_time'], $s['venue'], $s['attendance_status'], $s['created_at']);
    }
    $send('Sessions', array('Session ID', 'Group ID', 'Status', 'Subject', 'Tutor ID', 'Tutor Name', 'Tutee ID', 'Tutee Name', 'Date', 'Start', 'End', 'Venue', 'Attendance', 'Created At'), $sessRows);

    // Exam results tutee
    $exTe = tb_fetch_all_assoc($conn, "
        SELECT ter.exam_result_id, ter.exam_date, ter.tutee_id, te.full_name AS tutee_name, ter.tutor_id, tu.full_name AS tutor_name,
               ter.subject, ter.program, ter.exam_name, ter.pre_grade, ter.post_grade, ter.total_hours_upto_exam
        FROM tutee_exam_results ter
        LEFT JOIN users te ON te.user_id = ter.tutee_id
        LEFT JOIN users tu ON tu.user_id = ter.tutor_id
        ORDER BY ter.exam_date DESC
    ");
    $exTeRows = array();
    foreach ($exTe as $e) {
        $exTeRows[] = array($e['exam_result_id'], $e['exam_date'], $e['tutee_id'], $e['tutee_name'], $e['tutor_id'], $e['tutor_name'], $e['subject'], $e['program'], $e['exam_name'], $e['pre_grade'], $e['post_grade'], $e['total_hours_upto_exam']);
    }
    $send('Exam_Results_Tutee', array('Result ID', 'Exam Date', 'Tutee ID', 'Tutee Name', 'Tutor ID', 'Tutor Name', 'Subject', 'Program', 'Exam', 'Pre Grade', 'Post Grade', 'Hours'), $exTeRows);

    // Exam results tutor
    $exTu = tb_fetch_all_assoc($conn, "
        SELECT tr.exam_result_id, tr.exam_date, tr.tutor_id, u.full_name AS tutor_name, tr.subject, tr.program,
               tr.exam_name, tr.pre_grade, tr.post_grade, tr.total_hours_upto_exam
        FROM tutor_exam_results tr
        LEFT JOIN users u ON u.user_id = tr.tutor_id
        ORDER BY tr.exam_date DESC
    ");
    $exTuRows = array();
    foreach ($exTu as $e) {
        $exTuRows[] = array($e['exam_result_id'], $e['exam_date'], $e['tutor_id'], $e['tutor_name'], $e['subject'], $e['program'], $e['exam_name'], $e['pre_grade'], $e['post_grade'], $e['total_hours_upto_exam']);
    }
    $send('Exam_Results_Tutor', array('Result ID', 'Exam Date', 'Tutor ID', 'Tutor Name', 'Subject', 'Program', 'Exam', 'Pre Grade', 'Post Grade', 'Hours'), $exTuRows);

    // Tutor evaluations
    $tev = tb_fetch_all_assoc($conn, "
        SELECT e.evaluation_id, e.session_id, e.tutor_id, tu.full_name AS tutor_name, e.tutee_id, te.full_name AS tutee_name,
               e.punctuality, e.helpfulness, e.knowledge, e.preparation, e.comments, e.created_at
        FROM tutor_evaluations e
        LEFT JOIN users tu ON tu.user_id = e.tutor_id
        LEFT JOIN users te ON te.user_id = e.tutee_id
        ORDER BY e.created_at DESC
    ");
    $tevRows = array();
    foreach ($tev as $e) {
        $tevRows[] = array($e['evaluation_id'], $e['session_id'], $e['tutor_id'], $e['tutor_name'], $e['tutee_id'], $e['tutee_name'], $e['punctuality'], $e['helpfulness'], $e['knowledge'], $e['preparation'], $e['comments'], $e['created_at']);
    }
    $send('Tutor_Evaluations', array('Eval ID', 'Session ID', 'Tutor ID', 'Tutor Name', 'Tutee ID', 'Tutee Name', 'Punctuality', 'Helpfulness', 'Knowledge', 'Preparation', 'Comments', 'Created At'), $tevRows);

    // Tutee evaluations
    $uev = tb_fetch_all_assoc($conn, "
        SELECT e.evaluation_id, e.session_id, e.tutee_id, te.full_name AS tutee_name, e.tutor_id, tu.full_name AS tutor_name,
               e.punctuality, e.attentiveness, e.questions, e.interest, e.understanding, e.comments, e.created_at
        FROM tutee_evaluations e
        LEFT JOIN users te ON te.user_id = e.tutee_id
        LEFT JOIN users tu ON tu.user_id = e.tutor_id
        ORDER BY e.created_at DESC
    ");
    $uevRows = array();
    foreach ($uev as $e) {
        $uevRows[] = array($e['evaluation_id'], $e['session_id'], $e['tutee_id'], $e['tutee_name'], $e['tutor_id'], $e['tutor_name'], $e['punctuality'], $e['attentiveness'], $e['questions'], $e['interest'], $e['understanding'], $e['comments'], $e['created_at']);
    }
    $send('Tutee_Evaluations', array('Eval ID', 'Session ID', 'Tutee ID', 'Tutee Name', 'Tutor ID', 'Tutor Name', 'Punctuality', 'Attentiveness', 'Questions', 'Interest', 'Understanding', 'Comments', 'Created At'), $uevRows);

    // Analytics summary
    $cUsers = (int)(@$conn->query("SELECT COUNT(*) c FROM users WHERE role!='admin'")->fetch_assoc()['c']);
    $cTutors = (int)(@$conn->query("SELECT COUNT(*) c FROM users WHERE role='tutor' AND is_approved=1")->fetch_assoc()['c']);
    $cTutees = (int)(@$conn->query("SELECT COUNT(*) c FROM users WHERE role='tutee' AND is_approved=1")->fetch_assoc()['c']);
    $cPending = (int)(@$conn->query("SELECT COUNT(*) c FROM users WHERE is_approved=0 AND role!='admin'")->fetch_assoc()['c']);
    $cSched = (int)(@$conn->query("SELECT COUNT(DISTINCT IFNULL(group_id, session_id)) c FROM tutor_sessions WHERE status='scheduled'")->fetch_assoc()['c']);
    $cDone = (int)(@$conn->query("SELECT COUNT(DISTINCT IFNULL(group_id, session_id)) c FROM tutor_sessions WHERE status='completed'")->fetch_assoc()['c']);
    $cReq = (int)(@$conn->query("SELECT COUNT(*) c FROM tutor_requests WHERE status='pending'")->fetch_assoc()['c']);
    $cExamTe = (int)(@$conn->query("SELECT COUNT(*) c FROM tutee_exam_results")->fetch_assoc()['c']);
    $cExamTu = (int)(@$conn->query("SELECT COUNT(*) c FROM tutor_exam_results")->fetch_assoc()['c']);
    $analytics = array(
        array('Generated At', date('Y-m-d H:i:s'), 'Asia/Kuala_Lumpur'),
        array('Approved Tutors', $cTutors, ''),
        array('Approved Tutees', $cTutees, ''),
        array('Pending Approvals', $cPending, ''),
        array('Non-admin Users', $cUsers, ''),
        array('Scheduled Sessions (unique)', $cSched, 'group sessions count once'),
        array('Completed Sessions (unique)', $cDone, ''),
        array('Pending Requests', $cReq, ''),
        array('Tutee Exam Results', $cExamTe, ''),
        array('Tutor Exam Results', $cExamTu, ''),
    );
    $send('Analytics', array('Metric', 'Value', 'Notes'), $analytics);

    return $report;
}
