<?php
// 1. Always start the session first
session_start();

// 2. Unset all of the session variables (tutor_id, tutee_id, full_name, etc.)
$_SESSION = array();

// 3. Destroy the session completely
session_destroy();

// 4. Redirect back to the login page (adjust the path if your logout.php is inside the 'auth' folder)
header("Location: login.php");
exit();
?>