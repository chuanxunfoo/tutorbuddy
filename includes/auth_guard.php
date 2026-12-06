<?php
/**
 * Access control helpers — students never see admin/data tooling.
 */

function tb_require_login() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: ../auth/login.php');
        exit();
    }
}

function tb_require_role($roles) {
    tb_require_login();
    $roles = (array)$roles;
    $role = isset($_SESSION['role']) ? $_SESSION['role'] : '';
    if (!in_array($role, $roles, true)) {
        http_response_code(403);
        die('Access denied. You do not have permission to view this page.');
    }
}

function tb_require_admin() {
    tb_require_role('admin');
}

function tb_current_user_id() {
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
}

/** Students may only read/write their own rows. Admins bypass. */
function tb_assert_owns_or_admin($owner_id) {
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') return;
    if ((int)$owner_id !== tb_current_user_id()) {
        http_response_code(403);
        die('Access denied.');
    }
}
