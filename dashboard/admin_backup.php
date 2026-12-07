<?php
session_start();
include("../config/db.php");
require_once __DIR__ . '/../includes/auth_guard.php';

tb_require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: admin_data.php');
    exit();
}

@set_time_limit(300);
tb_stream_database_backup($conn, tb_env('DB_NAME', 'tutorbuddy'));
exit();
