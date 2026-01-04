<?php
// logout.php - Logout script

// Start session
session_start();

// Destroy all session data
session_unset();
session_destroy();

// Clear any existing cookies
setcookie(session_name(), '', time() - 3600, '/');
setcookie('remember_token', '', time() - 3600, '/');

// Redirect to login page
header('Location: login.php');
exit();
?>