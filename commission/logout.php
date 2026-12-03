
<?php

session_start();

// Clear all session data
$_SESSION = [];

// Destroy the current session
session_destroy();

// Redirect to the main login page
header("Location: ../auth/login.php");
exit();
