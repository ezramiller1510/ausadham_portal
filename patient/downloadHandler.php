<?php

// Secure file download handler
ob_start();
session_start();

include "../layout/header.php";
include BASE_PATH . "/Connection.php";

// Establish connection
$conn = new Connection();
$c = $conn->make_connection();

// Get file ID from URL
$file_id = isset($_GET['file_id']) ? intval($_GET['file_id']) : 0;
$user_id = $_SESSION['user_id'] ?? 0;

// Verify user is logged in
if (!$user_id) {
    http_response_code(403);
    die("Access denied. Please log in.");
}

// Verify file belongs to this patient
$role_id = $_SESSION['role_id'] ?? 0;

// Staff (roles 2-5) can pass a patient_id param; patients can only access their own files
if ($role_id >= 2 && isset($_GET['patient_id'])) {
    $target_patient_id = intval($_GET['patient_id']);
} else {
    $target_patient_id = $user_id; // patients can only download their own files
}

$stmt = $c->prepare("SELECT file_path, original_filename, mime_type, file_size 
                     FROM patient_files 
                     WHERE file_id = ? AND patient_id = ?");
$stmt->bind_param("ii", $file_id, $target_patient_id);
$stmt->execute();
$result = $stmt->get_result();

if ($file = $result->fetch_assoc()) {
    $filepath = BASE_PATH . "/" . $file['file_path'];
    
    // Check if file exists
    if (file_exists($filepath)) {
        // Clear any previous output
        if (ob_get_level()) {
            ob_end_clean();
        }
        
        ob_end_clean(); // Discard the buffered HTML from header.php
        // Set headers for file download
        header('Content-Type: ' . $file['mime_type']);
        header('Content-Disposition: attachment; filename="' . $file['original_filename'] . '"');
        header('Content-Length: ' . $file['file_size']);
        header('Cache-Control: private');
        header('Pragma: private');
        header('Expires: 0');
        
        // Output file
        readfile($filepath);
        exit;
    } else {
        http_response_code(404);
        die("File not found on server.");
    }
} else {
    http_response_code(404);
    die("File not found or access denied.");
}

$stmt->close();
?>