<?php
require_once __DIR__ . '/env.php';
tb_load_env();

// Only configure/start the session if nothing has started it yet
// (many pages call session_start() before including this file)
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', 3600);
    session_set_cookie_params(3600);
    session_start();
}

$timezone = tb_env('APP_TIMEZONE', 'Asia/Kuala_Lumpur');
date_default_timezone_set($timezone);

$db_host = tb_env('DB_HOST', 'localhost');
$db_port = tb_env('DB_PORT', '3306');
$db_name = tb_env('DB_NAME', 'tutorbuddy');
$db_user = tb_env('DB_USER', 'root');
$db_pass = tb_env('DB_PASS', '');

$conn = @new mysqli($db_host, $db_user, $db_pass, $db_name, (int)$db_port);

if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

$conn->set_charset('utf8mb4');

require_once __DIR__ . '/../includes/booking_helpers.php';
require_once __DIR__ . '/../includes/security_helpers.php';
tb_bootstrap_schema_if_needed($conn);
tb_ensure_booking_schema($conn);
tb_sync_booking_statuses($conn);
