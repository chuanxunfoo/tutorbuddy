<?php
/**
 * Shared booking helpers: time math, overlap slots, conflict detection, subjects.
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
    // Treat midnight end as invalid unless start was late evening — force next-day wrap guard
    if ($e <= $s) return null;
    return array($s, $e, $start, $end);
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
 * $tutorSlots / $tuteeSlots: ['Monday' => ['14:00 - 14:30', ...], ...]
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
        return true; // invalid range = treat as conflict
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

    // Fallback: comma list in tutor_details if tutor_subjects empty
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
