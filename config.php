<?php
// config.php

// Root URL of your project (adjust if it’s in a subfolder or domain root)
$base_url = "http://localhost/wellnest_production/public"; 

// For PHP includes
$base_path = __DIR__; // gives the absolute path to config.php’s folder
// You can also add other global settings here later

// config.php
define('BASE_PATH', __DIR__); // absolute path to project root
define('BASE_URL', 'http://localhost/wellnest_production/public'); // for links

// RBA Constraints
define('ROLE_PATIENT', 1);
define('ROLE_DOCTOR', 2);
define('ROLE_FRONT_OFFICE', 3);
define('ROLE_PHARMACIST', 4);
define('ROLE_ADMIN', 5);

function check_page_access($allowed_roles) {
    // Start session if not already started
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    // Check if user is logged in
    if (!isset($_SESSION['role_id'])) {
        header('Location: ' . BASE_URL . '/index.php');
        exit();
    }
    
    // Check if user's role is allowed
    if (!in_array($_SESSION['role_id'], $allowed_roles)) {
        header('Location: ' . BASE_URL . '/index.php');
        exit();
    }
}
?>