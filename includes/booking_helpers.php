<?php
/**
 * Shared booking helpers: time math, overlap slots, conflict detection,
 * status sync, and dashboard-consistent session counting.
 */

function tb_normalize_time($t) {
    $t = trim((string)$t);
    if ($t === '') return '';
    $t = str_replace('.', ':', $t);
    if (strpos($t, ':') !== false) {
        $parts = explode(':', $t);
        $h = (int)$parts[0];
        $m = isset($parts[1]) ? (int)$parts[1] : 0;
        return sprintf('%02d:%02d', $h, $m);
    }
    if (strlen($t) === 3) return '0' . substr($t, 0, 1) . ':' . substr($t, 1, 2);
    if (strlen($t) === 4) return substr($t, 0, 2) . ':' . substr($t, 2, 2);
    return $t;
}

function tb_time_to_minutes($time) {
    $time = tb_normalize_time($time);
    if ($time === '' || strpos($time, ':') === false) return 0;
    list($h, $m) = explode(':', $time);
    return ((int)$h * 60) + (int)$m;
}

function tb_minutes_to_time($mins) {
    $mins = ((int)$mins) % (24 * 60);
    if ($mins < 0) $mins += 24 * 60;
    return sprintf('%02d:%02d', floor($mins / 60), $mins % 60);
}

function tb_parse_slot($slot) {
    $slot = str_replace('–', '-', $slot);
    $parts = array_map('trim', explode('-', $slot));
    if (count($parts) !== 2) return null;
    $start = tb_normalize_time($parts[0]);
    $end = tb_normalize_time($parts[1]);
    $s = tb_time_to_minutes($start);
    $e = tb_time_to_minutes($end);
    if ($e <= $s) return null;
    return array($s, $e, $start, $end);
}

/** Merge contiguous 30-min slots into readable ranges like "08:30-10:00". */
function tb_merge_slot_ranges($slots) {
    $intervals = array();
    foreach ((array)$slots as $s) {
        $parsed = tb_parse_slot($s);
        if (!$parsed) continue;
        $intervals[] = array($parsed[0], $parsed[1]);
    }
    if (empty($intervals)) return array();

    usort($intervals, function ($a, $b) { return $a[0] - $b[0]; });
    $merged = array();
    $cur = $intervals[0];
    for ($i = 1; $i < count($intervals); $i++) {
        $it = $intervals[$i];
        if ($it[0] <= $cur[1]) {
            if ($it[1] > $cur[1]) $cur[1] = $it[1];
        } else {
            $merged[] = $cur;
            $cur = $it;
        }
    }
    $merged[] = $cur;

    $ranges = array();
    foreach ($merged as $m) {
        $ranges[] = tb_minutes_to_time($m[0]) . '-' . tb_minutes_to_time($m[1]);
    }
    return $ranges;
}

function tb_format_week_label($week_start, $week_end = null) {
    try {
        $start = new DateTime($week_start);
        if ($week_end) {
            $end = new DateTime($week_end);
        } else {
            $end = clone $start;
            $end->modify('+6 days');
        }
        return $start->format('d M Y') . ' - ' . $end->format('d M Y');
    } catch (Exception $e) {
        return (string)$week_start;
    }
}

/** Merge raw 30-min availability slots into continuous intervals, then emit 60-min bookable windows. */
function tb_generate_one_hour_slots($slots) {
    $intervals = array();
    foreach ((array)$slots as $s) {
        $parsed = tb_parse_slot($s);
        if (!$parsed) continue;
        $intervals[] = array($parsed[0], $parsed[1]);
    }
    if (empty($intervals)) return array();

    usort($intervals, function ($a, $b) { return $a[0] - $b[0]; });
    $merged = array();
    $cur = $intervals[0];
    for ($i = 1; $i < count($intervals); $i++) {
        $it = $intervals[$i];
        if ($it[0] <= $cur[1]) {
            if ($it[1] > $cur[1]) $cur[1] = $it[1];
        } else {
            $merged[] = $cur;
            $cur = $it;
        }
    }
    $merged[] = $cur;

    $result = array();
    foreach ($merged as $m) {
        $slotStart = $m[0];
        while ($slotStart + 60 <= $m[1]) {
            $result[] = tb_minutes_to_time($slotStart) . '-' . tb_minutes_to_time($slotStart + 60);
            $slotStart += 30;
        }
    }
    return $result;
}

/**
 * Intersection of two users' day=>[slots] maps into 1-hour bookable overlaps.
 */
function tb_generate_overlapping_one_hour_slots($tutorSlots, $tuteeSlots) {
    $result = array();
    foreach ((array)$tutorSlots as $day => $tutorDaySlots) {
        if (!isset($tuteeSlots[$day])) continue;
        $tutorHours = tb_generate_one_hour_slots($tutorDaySlots);
        $tuteeHours = tb_generate_one_hour_slots($tuteeSlots[$day]);
        $tuteeSet = array_flip($tuteeHours);
        foreach ($tutorHours as $slot) {
            if (isset($tuteeSet[$slot])) {
                $result[$day][] = $slot;
            }
        }
    }
    return $result;
}

function tb_fetch_availability_map($conn, $user_id, $week_start) {
    $data = array();
    $q = $conn->prepare("SELECT day_of_week, time_slot FROM availability WHERE user_id=? AND week_start=?");
    if (!$q) return $data;
    $q->bind_param("is", $user_id, $week_start);
    $q->execute();
    $q->bind_result($day, $slot);
    while ($q->fetch()) {
        $data[$day][] = $slot;
    }
    $q->close();
    return $data;
}

function tb_has_session_conflict($conn, $user_id, $date, $start, $end, $as_role = 'tutor', $exclude_session_id = 0) {
    $start = date('H:i:s', strtotime($start));
    $end = date('H:i:s', strtotime($end));
    if (strtotime($end) <= strtotime($start)) {
        return true;
    }

    $col = ($as_role === 'tutee') ? 'tutee_id' : 'tutor_id';
    $sql = "SELECT COUNT(*) FROM tutor_sessions
            WHERE $col = ? AND session_date = ? AND status != 'cancelled'
              AND (start_time < ? AND end_time > ?)";
    if ($exclude_session_id > 0) {
        $sql .= " AND session_id <> " . (int)$exclude_session_id;
    }
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("isss", $user_id, $date, $end, $start);
    $stmt->execute();
    $stmt->bind_result($count);
    $stmt->fetch();
    $stmt->close();
    return ((int)$count > 0);
}

/** Pending/accepted requests that overlap the same window for this user. */
function tb_has_request_conflict($conn, $user_id, $date, $start, $end, $as_role = 'tutor', $exclude_request_id = 0) {
    $start = date('H:i:s', strtotime($start));
    $end = date('H:i:s', strtotime($end));
    if (strtotime($end) <= strtotime($start)) {
        return true;
    }

    $col = ($as_role === 'tutee') ? 'tutee_id' : 'tutor_id';
    $sql = "SELECT COUNT(*) FROM tutor_requests
            WHERE $col = ? AND preferred_date = ?
              AND status IN ('pending','accepted')
              AND preferred_start IS NOT NULL AND preferred_end IS NOT NULL
              AND preferred_start <> '' AND preferred_end <> ''
              AND (preferred_start < ? AND preferred_end > ?)";
    if ($exclude_request_id > 0) {
        $sql .= " AND request_id <> " . (int)$exclude_request_id;
    }
    $stmt = $conn->prepare($sql);
    if (!$stmt) return false;
    $stmt->bind_param("isss", $user_id, $date, $end, $start);
    $stmt->execute();
    $stmt->bind_result($count);
    $stmt->fetch();
    $stmt->close();
    return ((int)$count > 0);
}

/** True if either sessions or pending requests clash for tutor and/or tutee. */
function tb_has_booking_conflict($conn, $tutor_id, $tutee_id, $date, $start, $end, $exclude_session_id = 0, $exclude_request_id = 0) {
    if (tb_has_session_conflict($conn, $tutor_id, $date, $start, $end, 'tutor', $exclude_session_id)) return true;
    if ($tutee_id && tb_has_session_conflict($conn, $tutee_id, $date, $start, $end, 'tutee', $exclude_session_id)) return true;
    if (tb_has_request_conflict($conn, $tutor_id, $date, $start, $end, 'tutor', $exclude_request_id)) return true;
    if ($tutee_id && tb_has_request_conflict($conn, $tutee_id, $date, $start, $end, 'tutee', $exclude_request_id)) return true;
    return false;
}

/** Remove hour slots that already conflict with sessions or pending requests. */
function tb_filter_open_slots($conn, $tutor_id, $tutee_id, $date, $hourSlots) {
    $open = array();
    foreach ((array)$hourSlots as $hs) {
        $parsed = tb_parse_slot($hs);
        if (!$parsed) continue;
        $start = $parsed[2] . ':00';
        $end = $parsed[3] . ':00';
        if (!tb_has_booking_conflict($conn, $tutor_id, $tutee_id, $date, $start, $end)) {
            $open[] = $hs;
        }
    }
    return $open;
}

function tb_tutor_subjects($conn, $tutor_user_id) {
    $subjects = array();
    $stmt = $conn->prepare("SELECT subject FROM tutor_subjects WHERE tutor_id=? ORDER BY subject");
    $stmt->bind_param("i", $tutor_user_id);
    $stmt->execute();
    $stmt->bind_result($sub);
    while ($stmt->fetch()) {
        $subjects[] = $sub;
    }
    $stmt->close();

    if (empty($subjects)) {
        $d = $conn->prepare("SELECT subjects FROM tutor_details WHERE user_id=? LIMIT 1");
        $d->bind_param("i", $tutor_user_id);
        $d->execute();
        $d->bind_result($raw);
        if ($d->fetch() && $raw) {
            foreach (explode(',', $raw) as $s) {
                $s = trim($s);
                if ($s !== '') $subjects[] = $s;
            }
        }
        $d->close();
    }
    return $subjects;
}

function tb_tutee_subjects($conn, $tutee_user_id) {
    $subjects = array();
    $d = $conn->prepare("SELECT subjects FROM tutee_details WHERE user_id=? LIMIT 1");
    if (!$d) return $subjects;
    $d->bind_param("i", $tutee_user_id);
    $d->execute();
    $d->bind_result($raw);
    if ($d->fetch() && $raw) {
        foreach (explode(',', $raw) as $s) {
            $s = trim($s);
            if ($s !== '') $subjects[] = $s;
        }
    }
    $d->close();
    return $subjects;
}

function tb_intersect_subjects($a, $b) {
    $norm = function ($list) {
        $out = array();
        foreach ((array)$list as $s) {
            $k = strtolower(trim($s));
            if ($k !== '') $out[$k] = trim($s);
        }
        return $out;
    };
    $aa = $norm($a);
    $bb = $norm($b);
    $keys = array_intersect(array_keys($aa), array_keys($bb));
    $result = array();
    foreach ($keys as $k) $result[] = $aa[$k];
    sort($result);
    return $result;
}

function tb_sync_tutor_subjects($conn, $tutor_user_id, $subjectsCsv) {
    $del = $conn->prepare("DELETE FROM tutor_subjects WHERE tutor_id=?");
    $del->bind_param("i", $tutor_user_id);
    $del->execute();
    $del->close();

    $ins = $conn->prepare("INSERT IGNORE INTO tutor_subjects (tutor_id, subject) VALUES (?, ?)");
    foreach (explode(',', (string)$subjectsCsv) as $sub) {
        $sub = trim($sub);
        if ($sub === '') continue;
        $ins->bind_param("is", $tutor_user_id, $sub);
        $ins->execute();
    }
    $ins->close();

    $upd = $conn->prepare("UPDATE tutor_details SET subjects=? WHERE user_id=?");
    $upd->bind_param("si", $subjectsCsv, $tutor_user_id);
    $upd->execute();
    $upd->close();
}

/** Copy last week's slots into $week_start if that week is empty. */
function tb_carry_forward_availability($conn, $user_id, $role, $week_start, $week_end) {
    $check = $conn->prepare("SELECT COUNT(*) FROM availability WHERE user_id=? AND role=? AND week_start=?");
    $check->bind_param("iss", $user_id, $role, $week_start);
    $check->execute();
    $check->bind_result($count);
    $check->fetch();
    $check->close();
    if ((int)$count > 0) return 0;

    $prev = date('Y-m-d', strtotime($week_start . ' -7 days'));
    $src = $conn->prepare("SELECT day_of_week, time_slot FROM availability WHERE user_id=? AND role=? AND week_start=?");
    $src->bind_param("iss", $user_id, $role, $prev);
    $src->execute();
    $src->bind_result($day, $slot);
    $rows = array();
    while ($src->fetch()) {
        $rows[] = array($day, $slot);
    }
    $src->close();
    if (empty($rows)) return 0;

    $ins = $conn->prepare("INSERT IGNORE INTO availability (user_id, role, week_start, week_end, day_of_week, time_slot) VALUES (?,?,?,?,?,?)");
    $copied = 0;
    foreach ($rows as $r) {
        $ins->bind_param("isssss", $user_id, $role, $week_start, $week_end, $r[0], $r[1]);
        if ($ins->execute()) $copied++;
    }
    $ins->close();
    return $copied;
}

function tb_normalize_request_status($status) {
    $status = trim((string)$status);
    if ($status === '' || $status === null) return 'pending';
    $allowed = array('pending', 'scheduled', 'rejected', 'accepted', 'cancelled', 'completed', 'expired');
    return in_array($status, $allowed, true) ? $status : 'pending';
}

/** Run a query without letting mysqli exceptions crash the page (PHP 8+). */
function tb_safe_query($conn, $sql) {
    try {
        return $conn->query($sql);
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * If Railway volume was reset / tables missing, recreate core schema from sql/schema_bootstrap.sql
 * and seed the admin account. Safe to call on every request (no-ops when users exists).
 */
function tb_bootstrap_schema_if_needed($conn) {
    static $done = false;
    if ($done) return;
    $done = true;

    $probe = tb_safe_query($conn, "SHOW TABLES LIKE 'users'");
    if ($probe && $probe->num_rows > 0) {
        return;
    }

    $schemaFile = dirname(__DIR__) . '/sql/schema_bootstrap.sql';
    if (!is_readable($schemaFile)) {
        return;
    }

    $sql = file_get_contents($schemaFile);
    if ($sql === false || trim($sql) === '') {
        return;
    }

    // Prefer multi_query for full bootstrap; fall back to statement split
    try {
        if ($conn->multi_query($sql)) {
            do {
                if ($result = $conn->store_result()) {
                    $result->free();
                }
            } while ($conn->more_results() && $conn->next_result());
        }
    } catch (Throwable $e) {
        // Fallback: run statement-by-statement
        $parts = preg_split('/;\s*\n/', $sql);
        foreach ($parts as $stmt) {
            $stmt = trim($stmt);
            if ($stmt === '' || strpos($stmt, '--') === 0) continue;
            tb_safe_query($conn, $stmt);
        }
    }
}

/** Ensure schema columns needed for sync exist (safe to call often). */
function tb_ensure_booking_schema($conn) {
    static $done = false;
    if ($done) return;
    $done = true;

    $probe = tb_safe_query($conn, "SHOW TABLES LIKE 'tutor_requests'");
    if (!$probe || $probe->num_rows === 0) {
        return;
    }

    $col = tb_safe_query($conn, "SHOW COLUMNS FROM tutor_requests LIKE 'session_id'");
    if ($col && $col->num_rows === 0) {
        tb_safe_query($conn, "ALTER TABLE tutor_requests ADD COLUMN session_id INT NULL DEFAULT NULL AFTER status");
        tb_safe_query($conn, "ALTER TABLE tutor_requests ADD INDEX idx_tr_session (session_id)");
    }

    // Expand status enum so completed/expired/accepted don't fail inserts/updates
    tb_safe_query($conn, "ALTER TABLE tutor_requests MODIFY status VARCHAR(32) NOT NULL DEFAULT 'pending'");
    tb_safe_query($conn, "UPDATE tutor_requests SET status='pending' WHERE status='' OR status IS NULL");
}

/**
 * Central status sync so every dashboard sees the same truth.
 * - scheduled sessions past end+30min → completed (and linked requests)
 * - pending requests past preferred end → expired
 */
function tb_sync_booking_statuses($conn) {
    static $ran = false;
    if ($ran) return;
    $ran = true;

    tb_ensure_booking_schema($conn);

    $probe = tb_safe_query($conn, "SHOW TABLES LIKE 'tutor_sessions'");
    if (!$probe || $probe->num_rows === 0) {
        return;
    }

    $now = date('Y-m-d H:i:s');
    $cutoff = date('Y-m-d H:i:s', strtotime($now . ' -30 minutes'));
    $nowEsc = $conn->real_escape_string($now);
    $cutEsc = $conn->real_escape_string($cutoff);

    // Complete past scheduled sessions
    tb_safe_query($conn, "UPDATE tutor_sessions
        SET status='completed'
        WHERE status='scheduled'
          AND TIMESTAMP(session_date, end_time) <= '{$cutEsc}'");

    // Mirror completed onto linked requests
    tb_safe_query($conn, "UPDATE tutor_requests tr
        INNER JOIN tutor_sessions ts ON tr.session_id = ts.session_id
        SET tr.status='completed'
        WHERE ts.status='completed' AND tr.status IN ('scheduled','accepted')");

    // Fallback link by exact preferred window when session_id missing
    tb_safe_query($conn, "UPDATE tutor_requests tr
        INNER JOIN tutor_sessions ts
          ON ts.tutor_id = tr.tutor_id
         AND ts.tutee_id = tr.tutee_id
         AND ts.subject = tr.subject
         AND ts.session_date = tr.preferred_date
         AND ts.start_time = tr.preferred_start
         AND ts.end_time = tr.preferred_end
        SET tr.session_id = ts.session_id, tr.status = IF(ts.status='completed','completed','scheduled')
        WHERE tr.session_id IS NULL
          AND tr.status IN ('scheduled','accepted','pending')
          AND ts.status IN ('scheduled','completed')");

    // Expire overdue pending requests that never got scheduled
    tb_safe_query($conn, "UPDATE tutor_requests
        SET status='expired'
        WHERE status='pending'
          AND preferred_date IS NOT NULL AND preferred_date <> ''
          AND preferred_end IS NOT NULL AND preferred_end <> ''
          AND TIMESTAMP(preferred_date, preferred_end) < '{$nowEsc}'");
}

/**
 * Consistent session counting for dashboards.
 * Tutor: group sessions count once (DISTINCT IFNULL(group_id, session_id))
 * Tutee: each of their session rows (they only have one row per group)
 * Admin: same as tutor-style unique events when $mode='events', else raw rows
 */
function tb_count_sessions($conn, $role, $user_id, $conditionSql) {
    $user_id = (int)$user_id;
    if ($role === 'tutor') {
        $sql = "SELECT COUNT(DISTINCT IFNULL(group_id, session_id)) AS total
                FROM tutor_sessions WHERE tutor_id = $user_id $conditionSql";
    } elseif ($role === 'tutee') {
        $sql = "SELECT COUNT(*) AS total FROM tutor_sessions WHERE tutee_id = $user_id $conditionSql";
    } else {
        $sql = "SELECT COUNT(DISTINCT IFNULL(group_id, session_id)) AS total
                FROM tutor_sessions WHERE 1=1 $conditionSql";
    }
    $res = $conn->query($sql);
    if ($res && $row = $res->fetch_assoc()) return (int)$row['total'];
    return 0;
}

function tb_app_url($path = '') {
    $base = rtrim((string)(function_exists('tb_env') ? tb_env('APP_URL', '') : ''), '/');
    if ($base === '') return $path;
    if ($path === '' || $path === '/') return $base;
    return $base . '/' . ltrim($path, '/');
}
