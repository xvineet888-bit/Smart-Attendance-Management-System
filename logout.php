<?php
require_once __DIR__.'/bootstrap.php';
// 1. Unset all session variables
session_unset();

// 2. Destroy the session completely
session_destroy();

// 3. Redirect back to the login page
header("Location: login.php");
exit();
?>