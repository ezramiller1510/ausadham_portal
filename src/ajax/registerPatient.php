<?php
// This file handles ONLY the AJAX registration request

// Start output buffering to catch any accidental output
ob_start();

// Set JSON header immediately
header('Content-Type: application/json');

// Include your database connection
try {
    include "../../Connection.php";
} catch (Exception $e) {
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Configuration error', 'debug' => $e->getMessage()]);
    exit;
}

$response = ['success' => false];

try {
    $conn = new Connection();
    $c = $conn->make_connection();
} catch (Exception $e) {
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Database connection failed', 'debug' => $e->getMessage()]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    $err = false;
    $errors = [];
    
    // Get contact type toggle
    $modal_contact_type = $_POST["modal_contact_type"] ?? "email";
    
    // Username validation
    $modal_username = trim($_POST["modal_username"] ?? "");
    if (empty($modal_username)) {
        $err = true;
        $errors['username'] = ['error' => true, 'message' => 'Username is required.'];
    } elseif (strlen($modal_username) < 3) {
        $err = true;
        $errors['username'] = ['error' => true, 'message' => 'Username must be at least 3 characters long.'];
    } elseif (strlen($modal_username) > 30) {
        $err = true;
        $errors['username'] = ['error' => true, 'message' => 'Username cannot exceed 30 characters.'];
    }
    
    // First name validation
    $modal_first_name = trim($_POST["modal_first_name"] ?? "");
    if (empty($modal_first_name)) {
        $err = true;
        $errors['first_name'] = ['error' => true, 'message' => 'Please enter first name.'];
    } elseif (strlen($modal_first_name) > 44) {
        $err = true;
        $errors['first_name'] = ['error' => true, 'message' => 'First name must be less than 45 characters.'];
    }
    
    // Last name validation
    $modal_last_name = trim($_POST["modal_last_name"] ?? "");
    if (empty($modal_last_name)) {
        $err = true;
        $errors['last_name'] = ['error' => true, 'message' => 'Please enter last name.'];
    } elseif (strlen($modal_last_name) > 44) {
        $err = true;
        $errors['last_name'] = ['error' => true, 'message' => 'Last name must be less than 45 characters.'];
    }
    
    // Email / Phone validation based on toggle
    $modal_email = "";
    $modal_phone = "";
    $modal_country_code = "";
    
    if ($modal_contact_type === "email") {
        $modal_email = trim($_POST["modal_email"] ?? "");
        if (empty($modal_email)) {
            $err = true;
            $errors['email'] = ['error' => true, 'message' => 'Please enter email address.'];
        } elseif (!filter_var($modal_email, FILTER_VALIDATE_EMAIL)) {
            $err = true;
            $errors['email'] = ['error' => true, 'message' => 'Invalid email format.'];
        }
    } else {
        // Country code validation
        $modal_country_code = trim($_POST["modal_country_code"] ?? "");
        if (empty($modal_country_code)) {
            $err = true;
            $errors['country_code'] = ['error' => true, 'message' => 'Please select a country code.'];
        }
        
        // Phone validation
        $modal_phone = trim($_POST["modal_phone"] ?? "");
        if (empty($modal_phone)) {
            $err = true;
            $errors['phone'] = ['error' => true, 'message' => 'Please enter phone number.'];
        } elseif (!ctype_digit($modal_phone)) {
            $err = true;
            $errors['phone'] = ['error' => true, 'message' => 'Phone number must contain only digits.'];
        } elseif (strlen($modal_phone) < 7) {
            $err = true;
            $errors['phone'] = ['error' => true, 'message' => 'Phone number must be at least 7 digits.'];
        } elseif (strlen($modal_phone) > 20) {
            $err = true;
            $errors['phone'] = ['error' => true, 'message' => 'Phone number cannot exceed 20 digits.'];
        }
    }
    
    // Gender validation
    $modal_gender = trim($_POST["modal_gender"] ?? "");
    if ($modal_gender === "Select..." || empty($modal_gender)) {
        $err = true;
        $errors['gender'] = ['error' => true, 'message' => 'Please select a gender.'];
    }
    
    // Date of birth validation
    $modal_dob = trim($_POST["modal_dob"] ?? "");
    if (empty($modal_dob)) {
        $err = true;
        $errors['dob'] = ['error' => true, 'message' => 'Please enter date of birth.'];
    } else {
        $dob_date = DateTime::createFromFormat('Y-m-d', $modal_dob);
        if (!$dob_date || $dob_date->format('Y-m-d') !== $modal_dob) {
            $err = true;
            $errors['dob'] = ['error' => true, 'message' => 'Invalid date format.'];
        }
    }
    
    $modal_password = trim($_POST["modal_password"] ?? "");
    if (empty($modal_password)) {
        $err = true;
        $errors['password'] = ['error' => true, 'message' => 'Password generation failed.'];
    }
    
    
    // If validation passed, check database
    if (!$err) {        
        // Build dynamic query to only check fields that have values
        $conditions = ["username = ?"];
        $params = [$modal_username];
        $types = "s";
        
        if (!empty($modal_email)) {
            $conditions[] = "email = ?";
            $params[] = $modal_email;
            $types .= "s";
        }
        
        if (!empty($modal_phone)) {
            $conditions[] = "phone = ?";
            $params[] = $modal_phone;
            $types .= "s";
        }
        
        $checkQuery = "SELECT username, email, phone FROM users WHERE " . implode(" OR ", $conditions);       
        $stmt = $c->prepare($checkQuery);
        
        if (!$stmt) {
            $response = ['success' => false, 'message' => 'Database preparation error', 'debug' => $c->error];
        } else {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
                        
            if ($result->num_rows > 0) {
                while ($existing_user = $result->fetch_assoc()) {                    
                    if ($existing_user['username'] === $modal_username) {
                        $err = true;
                        $errors['username'] = ['error' => true, 'message' => 'Username already taken.'];
                    }
                    if (!empty($modal_email) && $existing_user['email'] === $modal_email) {
                        $err = true;
                        $errors['email'] = ['error' => true, 'message' => 'Email already registered.'];
                    }
                    if (!empty($modal_phone) && $existing_user['phone'] === $modal_phone) {
                        $err = true;
                        $errors['phone'] = ['error' => true, 'message' => 'Phone number already registered.'];
                    }
                }
                $stmt->close();
            } else {
                $stmt->close();
                                
                // Insert new user
                $passwordHash = password_hash($modal_password, PASSWORD_BCRYPT);
                $gender_db = ($modal_gender === "Male") ? "M" : "F";
                $role_id = 1;
                
                // Convert empty strings to NULL for database
                $db_email = empty($modal_email) ? null : $modal_email;
                $db_phone = empty($modal_phone) ? null : $modal_phone;
                $db_country_code = empty($modal_country_code) ? null : $modal_country_code;
                                
                $stmt = $c->prepare("
                    INSERT INTO users (user_id, username, first_name, last_name, country_code, phone, email, gender, dob, password, role_id, reminder)
                    VALUES (DEFAULT, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL)
                ");
                
                if (!$stmt) {
                    $response = ['success' => false, 'message' => 'Database preparation error', 'debug' => $c->error];
                } else {
                    $stmt->bind_param("sssssssssi", $modal_username, $modal_first_name, $modal_last_name, $db_country_code, $db_phone, $db_email, $gender_db, $modal_dob, $passwordHash, $role_id);
                    
                    $debug_sql = sprintf(
                        "INSERT INTO users (user_id, username, first_name, last_name, country_code, phone, email, gender, dob, password, role_id, reminder)
                        VALUES (DEFAULT, '%s', '%s', '%s', %s, %s, %s, '%s', '%s', '%s', %d, NULL)",
                        $modal_username,
                        $modal_first_name,
                        $modal_last_name,
                        $db_country_code === null ? 'NULL' : "'" . $db_country_code . "'",
                        $db_phone === null ? 'NULL' : "'" . $db_phone . "'",
                        $db_email === null ? 'NULL' : "'" . $db_email . "'",
                        $gender_db,
                        $modal_dob,
                        $passwordHash,
                        $role_id
                    );
                    
                    
                    if ($stmt->execute()) {
                        $response = [
                            'success' => true,
                            'message' => 'Patient registered successfully!',
                            'user_id' => $stmt->insert_id
                        ];
                    } else {
                        $response = [
                            'success' => false,
                            'message' => 'Database error: ' . $stmt->error,
                            'debug' => $stmt->error
                        ];
                    }
                    $stmt->close();
                }
            }
        }
    }
    
    // If there are validation errors, return them
    if ($err) {
        $response = [
            'success' => false,
            'validation_errors' => true,
            'errors' => array_merge([
                'username' => ['error' => false, 'message' => ''],
                'first_name' => ['error' => false, 'message' => ''],
                'last_name' => ['error' => false, 'message' => ''],
                'email' => ['error' => false, 'message' => ''],
                'country_code' => ['error' => false, 'message' => ''],
                'phone' => ['error' => false, 'message' => ''],
                'gender' => ['error' => false, 'message' => ''],
                'dob' => ['error' => false, 'message' => ''],
                'password' => ['error' => false, 'message' => ''],
                'confirm_password' => ['error' => false, 'message' => '']
            ], $errors),
            'form_values' => [
                'username' => $modal_username,
                'first_name' => $modal_first_name,
                'last_name' => $modal_last_name,
                'email' => $modal_email,
                'country_code' => $modal_country_code,
                'phone' => $modal_phone,
                'gender' => $modal_gender,
                'dob' => $modal_dob,
                'contact_type' => $modal_contact_type,
                'password' => $modal_password
            ]
        ];
    }
} else {
    $response = [
        'success' => false,
        'message' => 'Invalid request method',
        'debug' => 'Expected POST, got ' . $_SERVER['REQUEST_METHOD']
    ];
}

// Clear any accidental output
ob_end_clean();

// Output JSON
echo json_encode($response);
exit;
?>