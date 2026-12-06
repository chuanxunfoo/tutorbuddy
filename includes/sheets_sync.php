<?php
/**
 * Auto-push booking events to a Google Sheet via Apps Script Web App.
 * Set SHEETS_WEBHOOK_URL + SHEETS_SYNC_ENABLED=true after deploying google_sheets_sync.gs
 */
require_once dirname(__DIR__) . '/config/env.php';
tb_load_env();

function tb_sheets_enabled() {
    $flag = strtolower((string)tb_env('SHEETS_SYNC_ENABLED', 'false'));
    $url = trim((string)tb_env('SHEETS_WEBHOOK_URL', ''));
    return in_array($flag, array('1', 'true', 'yes', 'on'), true) && $url !== '';
}

/**
 * Push one row. Returns array: ok (bool), http (int), body (string), error (string)
 */
function tb_sheets_push_detailed($sheet, array $row) {
    $result = array('ok' => false, 'http' => 0, 'body' => '', 'error' => '');

    if (!tb_sheets_enabled()) {
        $result['error'] = 'Sheets sync is disabled or SHEETS_WEBHOOK_URL is empty.';
        return $result;
    }

    $url = trim((string)tb_env('SHEETS_WEBHOOK_URL', ''));
    $payload = json_encode(array(
        'sheet' => $sheet,
        'row' => array_values($row),
        'ts' => date('c'),
    ));

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        // Keep POST body across Google's 301/302 redirects
        if (defined('CURL_REDIR_POST_ALL')) {
            curl_setopt($ch, CURLOPT_POSTREDIR, CURL_REDIR_POST_ALL);
        } else {
            curl_setopt($ch, CURLOPT_POSTREDIR, 7);
        }
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $result['http'] = $http;
        $result['body'] = is_string($body) ? $body : '';
        if ($errno !== 0) {
            $result['error'] = $err !== '' ? $err : ('cURL error ' . $errno);
            return $result;
        }
        // Apps Script often returns 200 with {"ok":true}
        if ($http >= 200 && $http < 300) {
            $decoded = json_decode($result['body'], true);
            if (is_array($decoded) && isset($decoded['ok']) && !$decoded['ok']) {
                $result['error'] = isset($decoded['error']) ? $decoded['error'] : 'Apps Script returned ok=false';
                return $result;
            }
            $result['ok'] = true;
            return $result;
        }
        $result['error'] = 'HTTP ' . $http . ' from Google webhook';
        return $result;
    }

    $ctx = stream_context_create(array(
        'http' => array(
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\n",
            'content' => $payload,
            'timeout' => 20,
            'ignore_errors' => true,
        ),
    ));
    $body = @file_get_contents($url, false, $ctx);
    $result['body'] = is_string($body) ? $body : '';
    $result['ok'] = ($body !== false);
    if (!$result['ok']) {
        $result['error'] = 'file_get_contents failed talking to webhook';
    }
    return $result;
}

function tb_sheets_push($sheet, array $row) {
    $r = tb_sheets_push_detailed($sheet, $row);
    return !empty($r['ok']);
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
