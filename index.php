<?php
// index.php - Main entry point
require_once 'includes/auth.php';
require_once 'includes/db.php';

if (isLoggedIn()) {
    redirectByRole();
} else {
    header('Location: login.php');
    exit();
}
?>