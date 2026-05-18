<?php
// configuration settings
include "layout/header.php";
include BASE_PATH . "/Connection.php";

// establish connection
$conn = new Connection();
$c = $conn->make_connection();

// Get current user info
$user_id = $_SESSION['user_id'];
$sql_get_user = "SELECT username, first_name, last_name, email, phone, gender, country_code, dob FROM users WHERE user_id = ?";
$stmt = $c->prepare($sql_get_user);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

// Pre-fill variables
$username = $user['username'] ?? '';
$first_name = $user['first_name'] ?? '';
$last_name = $user['last_name'] ?? '';
$email = $user['email'] ?? '';
$country_code = $user['country_code'] ?? '';
$phone = $user['phone'] ?? '';
$dob = $user['dob'] ?? '';
if ($user['gender'] == 'M') {
    $gender = 'Male';
} elseif ($user['gender'] == 'F') {
    $gender = 'Female';
} else {
    $gender = '';
}

// Determine contact type based on what exists
$contact_type = !empty($email) ? "email" : "phone";

// Error variables
$err_username_msg = $err_first_name_msg = $err_last_name_msg = $err_email_msg = "";
$err_country_code_msg = $err_phone_msg = $err_gender_msg = $err_dob_msg = "";
$err_password_msg = $err_confirm_password_msg = "";
$err_username = $err_first_name = $err_last_name = $err_email = false;
$err_country_code = $err_phone = $err_gender = $err_dob = false;
$err_password = $err_confirm_password = false;

$successful_update = false;

if (isset($_POST['UpdateAccount'])) {
    $err = false;
    
    // Arrays to track which fields to update
    $fields_to_update = [];
    $values_to_update = [];
    $types = "";
    
    // Get contact type toggle (if provided)
    $contact_type = $_POST["contact_type"] ?? $contact_type;
    
    // Username validation (if provided)
    if (isset($_POST["username"]) && trim($_POST["username"]) !== "") {
        $username = trim($_POST["username"]);
        if (strlen($username) < 3) {
            $err = true;
            $err_username = true;
            $err_username_msg = "Username must be at least 3 characters long.";
        } elseif (strlen($username) > 30) {
            $err = true;
            $err_username = true;
            $err_username_msg = "Username cannot exceed 30 characters.";
        } elseif (str_contains($username, '@')) {
            $err = true;
            $err_username = true;
            $err_username_msg = "Username cannot contain an '@' symbol.";
        } elseif (preg_match('/^[0-9]/', $username)) {
            $err = true;
            $err_username = true;
            $err_username_msg = "Username cannot start with a number.";
        }
        
        if (!$err_username) {
            $fields_to_update[] = "username = ?";
            $values_to_update[] = $username;
            $types .= "s";
        }
    } else {
        $username = $user['username']; // Keep current value for display
    }
    
    // First name validation (if provided)
    if (isset($_POST['first_name']) && trim($_POST['first_name']) !== "") {
        $first_name = trim($_POST['first_name']);
        if (strlen($first_name) > 44) {
            $err = true;
            $err_first_name = true;
            $err_first_name_msg = "First name must be less than 45 characters.";
        }
        
        if (!$err_first_name) {
            $fields_to_update[] = "first_name = ?";
            $values_to_update[] = $first_name;
            $types .= "s";
        }
    } else {
        $first_name = $user['first_name']; // Keep current value for display
    }

    // Last name validation (if provided)
    if (isset($_POST['last_name']) && trim($_POST['last_name']) !== "") {
        $last_name = trim($_POST['last_name']);
        if (strlen($last_name) > 44) {
            $err = true;
            $err_last_name = true;
            $err_last_name_msg = "Last name must be less than 45 characters.";
        }
        
        if (!$err_last_name) {
            $fields_to_update[] = "last_name = ?";
            $values_to_update[] = $last_name;
            $types .= "s";
        }
    } else {
        $last_name = $user['last_name']; // Keep current value for display
    }

    // Email / Phone validation based on toggle
    if ($contact_type === "email") {
        if (isset($_POST["email"]) && trim($_POST["email"]) !== "") {
            $email = trim($_POST["email"]);
            
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $err = true;
                $err_email = true;
                $err_email_msg = "Invalid email format.";
            }
            
            if (!$err_email) {
                $fields_to_update[] = "email = ?";
                $values_to_update[] = $email;
                $types .= "s";
            }
        } else {
            $email = $user['email']; // Keep current value for display
        }
    } else {
        // Phone contact type
        $update_phone = false;
        
        // Country code validation (if provided)
        if (isset($_POST["country_code"]) && trim($_POST["country_code"]) !== "") {
            $country_code = trim($_POST["country_code"]);
            $update_phone = true;
        } else {
            $country_code = $user['country_code'];
        }
        
        // Phone validation (if provided)
        if (isset($_POST["phone"]) && trim($_POST["phone"]) !== "") {
            $phone = trim($_POST["phone"]);
            
            if (!ctype_digit($phone)) {
                $err = true;
                $err_phone = true;
                $err_phone_msg = "Phone number must contain only digits.";
            } elseif (strlen($phone) < 7) {
                $err = true;
                $err_phone = true;
                $err_phone_msg = "Phone number must be at least 7 digits.";
            } elseif (strlen($phone) > 20) {
                $err = true;
                $err_phone = true;
                $err_phone_msg = "Phone number cannot exceed 20 digits.";
            }
            
            $update_phone = true;
        } else {
            $phone = $user['phone'];
        }
        
        // Update phone fields only if at least one was provided
        if ($update_phone && !$err_phone && !$err_country_code) {
            if (!empty($country_code)) {
                $fields_to_update[] = "country_code = ?";
                $values_to_update[] = $country_code;
                $types .= "s";
            }
            if (!empty($phone)) {
                $fields_to_update[] = "phone = ?";
                $values_to_update[] = $phone;
                $types .= "s";
            }
        }
    }

    // Gender validation (if provided)
    if (isset($_POST['gender']) && trim($_POST['gender']) !== "" && $_POST['gender'] !== "Select...") {
        $gender = trim($_POST['gender']);
        $gender_db = ($gender == "Male" ? "M" : "F");
        $fields_to_update[] = "gender = ?";
        $values_to_update[] = $gender_db;
        $types .= "s";
    } else {
        $gender = ($user['gender'] == 'M' ? 'Male' : ($user['gender'] == 'F' ? 'Female' : ''));
    }
    
    // Date of birth validation (if provided)
    if (isset($_POST["dob"]) && trim($_POST["dob"]) !== "") {
        $dob = trim($_POST["dob"]);
        $dob_date = DateTime::createFromFormat('Y-m-d', $dob);
        $today = new DateTime();
        
        if (!$dob_date || $dob_date->format('Y-m-d') !== $dob) {
            $err = true;
            $err_dob = true;
            $err_dob_msg = "Invalid date format.";
        } elseif ($dob_date > $today) {
            $err = true;
            $err_dob = true;
            $err_dob_msg = "Date of birth cannot be in the future.";
        }
        
        if (!$err_dob) {
            $fields_to_update[] = "dob = ?";
            $values_to_update[] = $dob;
            $types .= "s";
        }
    } else {
        $dob = $user['dob']; // Keep current value for display
    }

    // Password validation (only if provided)
    $password = trim($_POST['password'] ?? "");
    $confirm_password = trim($_POST['confirm_password'] ?? "");
    
    if (!empty($password) || !empty($confirm_password)) {
        if (empty($password)) {
            $err = true;
            $err_password = true;
            $err_password_msg = "Please enter a password.";
        } else if (strlen($password) < 10) {
            $err = true;
            $err_password = true;
            $err_password_msg = "Password must be at least 10 characters.";
        } else if (strlen($password) > 30) {
            $err = true;
            $err_password = true;
            $err_password_msg = "Password cannot exceed 30 characters.";
        } else if (!preg_match('/[A-Za-z]/', $password)) {
            $err = true;
            $err_password = true;
            $err_password_msg = "Password must contain at least one letter.";
        } else if (!preg_match('/\d/', $password)) {
            $err = true;
            $err_password = true;
            $err_password_msg = "Password must contain at least one number.";
        } else if (!preg_match('/[^A-Za-z0-9]/', $password)) {
            $err = true;
            $err_password = true;
            $err_password_msg = "Password must contain at least one special character.";
        }

        if ($confirm_password != $password) { 
            $err = true;
            $err_confirm_password = true;
            $err_confirm_password_msg = "Passwords do not match.";
        }
        
        if (!$err_password && !$err_confirm_password) {
            $hashed_password = password_hash($password, PASSWORD_BCRYPT);
            $fields_to_update[] = "password = ?";
            $values_to_update[] = $hashed_password;
            $types .= "s";
        }
    }

    if ($err == false && count($fields_to_update) > 0) {
        // Check for duplicate username (if username is being updated)
        if (in_array("username = ?", $fields_to_update)) {
            $checkUsername = "SELECT user_id FROM users WHERE username = ? AND user_id != ?";
            $stmt = $c->prepare($checkUsername);
            $stmt->bind_param("si", $username, $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $err = true;
                $err_username = true;
                $err_username_msg = "Username already taken.";
            }
            $stmt->close();
        }
        
        // Check for duplicate email (if email is being updated)
        if (in_array("email = ?", $fields_to_update) && !empty($email) && $email !== $user['email']) {
            $checkEmail = "SELECT user_id FROM users WHERE email = ? AND user_id != ?";
            $stmt = $c->prepare($checkEmail);
            $stmt->bind_param("si", $email, $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $err = true;
                $err_email = true;
                $err_email_msg = "Email already registered.";
            }
            $stmt->close();
        }
        
        // Check for duplicate phone (if phone is being updated)
        if (in_array("phone = ?", $fields_to_update) && !empty($phone) && $phone !== $user['phone']) {
            $checkPhone = "SELECT user_id FROM users WHERE phone = ? AND user_id != ?";
            $stmt = $c->prepare($checkPhone);
            $stmt->bind_param("si", $phone, $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $err = true;
                $err_phone = true;
                $err_phone_msg = "Phone number already registered.";
            }
            $stmt->close();
        }
        
        if ($err == false) {
            // Build and execute the UPDATE query
            $sql_update = "UPDATE users SET " . implode(", ", $fields_to_update) . " WHERE user_id = ?";
            $values_to_update[] = $user_id;
            $types .= "i";
            
            $stmt = $c->prepare($sql_update);
            $stmt->bind_param($types, ...$values_to_update);
            
            if ($stmt->execute()) {
                $successful_update = true;
                
                // Refresh user data after update
                $sql_get_user = "SELECT username, first_name, last_name, email, phone, gender, country_code, dob FROM users WHERE user_id = ?";
                $stmt_refresh = $c->prepare($sql_get_user);
                $stmt_refresh->bind_param("i", $user_id);
                $stmt_refresh->execute();
                $result = $stmt_refresh->get_result();
                $user = $result->fetch_assoc();
                $stmt_refresh->close();
                
                // Update display variables
                $username = $user['username'] ?? '';
                $first_name = $user['first_name'] ?? '';
                $last_name = $user['last_name'] ?? '';
                $email = $user['email'] ?? '';
                $country_code = $user['country_code'] ?? '';
                $phone = $user['phone'] ?? '';
                $dob = $user['dob'] ?? '';
                $gender = ($user['gender'] == 'M' ? 'Male' : ($user['gender'] == 'F' ? 'Female' : ''));
            } else {
                echo "Error: " . $stmt->error;
            }
            $stmt->close();
        }
    } elseif ($err == false && count($fields_to_update) == 0) {
        // No fields were provided for update
        $err = true;
        echo "<div class='alert alert-warning' style='max-width: 700px; margin: 20px auto;'>No fields were changed.</div>";
    }
}
?>

    <style>
        body { 
            padding: 0; 
            background-color: #f8f9fa;
        }
        .card { 
            margin: 0 auto; 
            margin-top: 2%; 
            max-width: 700px;
            padding: 20px;
        }
        .error-message {
            min-height: 1rem; 
            font-size: 0.85rem;
        }
        .gap {
            margin: 8px 0;
        }
        #button_div {
            text-align: center;
            margin-top: 15px;
            margin-bottom: 10px;
        }
        .contact-toggle {
            display: flex;
            gap: 10px;
            margin-bottom: 10px;
        }
        .contact-toggle input[type="radio"] {
            cursor: pointer;
        }
        .contact-toggle label {
            cursor: pointer;
        }
        h4 {
            padding-top: 0;
            margin-bottom: 15px;
        }
        .form-control {
            font-size: 0.95rem;
        }
        label {
            margin-bottom: 0.3rem;
            font-size: 0.95rem;
        }

    </style>
<body>
    <div class="card">
        <div class="container">
            <h4 style="color: black;">Edit Account Information</h4>
            <p class="text-muted" style="font-size: 0.9rem;">Update only the fields you want to change. Leave fields blank to keep current values.</p>
            
            <?php if ($successful_update): ?>
                <div class="alert alert-success">Account updated successfully!</div>
            <?php endif; ?>

            <form method="POST">
                <!-- Username -->
                <div class="gap">
                    <div class="form-group">
                        <label for="username">Username</label>
                        <input type="text" class="form-control" id="username" name="username" 
                            placeholder="<?php echo htmlspecialchars($username, ENT_QUOTES); ?>">
                        <div class="error-message text-danger">
                            <?php if ($err_username) echo $err_username_msg; ?>
                        </div>
                    </div>
                </div>

                <!-- First Name and Last Name -->
                <div class="row gap">
                    <div class="form-group col-md-6">
                        <label for="first_name">First Name</label>
                        <input type="text" class="form-control" id="first_name" name="first_name" 
                            placeholder="<?php echo htmlspecialchars($first_name, ENT_QUOTES); ?>">
                        <div class="error-message text-danger">
                            <?php if ($err_first_name) echo $err_first_name_msg; ?>
                        </div>
                    </div>
                    <div class="form-group col-md-6">
                        <label for="last_name">Last Name</label>
                        <input type="text" class="form-control" id="last_name" name="last_name" 
                            placeholder="<?php echo htmlspecialchars($last_name, ENT_QUOTES); ?>">
                        <div class="error-message text-danger">
                            <?php if ($err_last_name) echo $err_last_name_msg; ?>
                        </div>
                    </div>
                </div>

                <!-- Contact Type Toggle -->
                <div class="gap">
                    <label>Contact Method</label>
                    <div class="contact-toggle">
                        <div>
                            <input type="radio" id="contact_email" name="contact_type" value="email" 
                                <?php echo ($contact_type === "email") ? "checked" : ""; ?> 
                                onchange="toggleContactFields()">
                            <label for="contact_email">Email</label>
                        </div>
                        <div>
                            <input type="radio" id="contact_phone" name="contact_type" value="phone" 
                                <?php echo ($contact_type === "phone") ? "checked" : ""; ?> 
                                onchange="toggleContactFields()">
                            <label for="contact_phone">Phone Number</label>
                        </div>
                    </div>
                </div>

                <!-- Email Field -->
                <div class="gap" id="email_field" style="display: <?php echo ($contact_type === 'email') ? 'block' : 'none'; ?>;">
                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input type="email" class="form-control" id="email" name="email" 
                            placeholder="<?php echo htmlspecialchars($email, ENT_QUOTES); ?>">
                        <div class="error-message text-danger">
                            <?php if ($err_email) echo $err_email_msg; ?>
                        </div>
                    </div>
                </div>

                <!-- Phone Fields -->
                <div id="phone_fields" style="display: <?php echo ($contact_type === 'phone') ? 'block' : 'none'; ?>;">
                    <div class="row gap">
                        <div class="form-group col-md-4">
                            <label for="country_code">Country Code</label>
                            <select class="form-control" id="country_code" name="country_code">
                                <option value="">Select...</option>
                                <option data-countryCode="IN" value="91" <?php if($country_code=="91") echo "selected"; ?>>India (+91)</option>
                                <option data-countryCode="US" value="1" <?php if($country_code=="1") echo "selected"; ?>>USA (+1)</option>
                                <option data-countryCode="DZ" value="213" <?php if($country_code=="213") echo "selected"; ?>>Algeria (+213)</option>
                                <option data-countryCode="AD" value="376" <?php if($country_code=="376") echo "selected"; ?>>Andorra (+376)</option>
                                <option data-countryCode="AO" value="244" <?php if($country_code=="244") echo "selected"; ?>>Angola (+244)</option>
                                <option data-countryCode="AI" value="1264" <?php if($country_code=="1264") echo "selected"; ?>>Anguilla (+1264)</option>
                                <option data-countryCode="AG" value="1268" <?php if($country_code=="1268") echo "selected"; ?>>Antigua &amp; Barbuda (+1268)</option>
                                <option data-countryCode="AR" value="54" <?php if($country_code=="54") echo "selected"; ?>>Argentina (+54)</option>
                                <option data-countryCode="AM" value="374" <?php if($country_code=="374") echo "selected"; ?>>Armenia (+374)</option>
                                <option data-countryCode="AW" value="297" <?php if($country_code=="297") echo "selected"; ?>>Aruba (+297)</option>
                                <option data-countryCode="AU" value="61" <?php if($country_code=="61") echo "selected"; ?>>Australia (+61)</option>
                                <option data-countryCode="AT" value="43" <?php if($country_code=="43") echo "selected"; ?>>Austria (+43)</option>
                                <option data-countryCode="AZ" value="994" <?php if($country_code=="994") echo "selected"; ?>>Azerbaijan (+994)</option>
                                <option data-countryCode="BS" value="1242" <?php if($country_code=="1242") echo "selected"; ?>>Bahamas (+1242)</option>
                                <option data-countryCode="BH" value="973" <?php if($country_code=="973") echo "selected"; ?>>Bahrain (+973)</option>
                                <option data-countryCode="BD" value="880" <?php if($country_code=="880") echo "selected"; ?>>Bangladesh (+880)</option>
                                <option data-countryCode="BB" value="1246" <?php if($country_code=="1246") echo "selected"; ?>>Barbados (+1246)</option>
                                <option data-countryCode="BY" value="375" <?php if($country_code=="375") echo "selected"; ?>>Belarus (+375)</option>
                                <option data-countryCode="BE" value="32" <?php if($country_code=="32") echo "selected"; ?>>Belgium (+32)</option>
                                <option data-countryCode="BZ" value="501" <?php if($country_code=="501") echo "selected"; ?>>Belize (+501)</option>
                                <option data-countryCode="BJ" value="229" <?php if($country_code=="229") echo "selected"; ?>>Benin (+229)</option>
                                <option data-countryCode="BM" value="1441" <?php if($country_code=="1441") echo "selected"; ?>>Bermuda (+1441)</option>
                                <option data-countryCode="BT" value="975" <?php if($country_code=="975") echo "selected"; ?>>Bhutan (+975)</option>
                                <option data-countryCode="BO" value="591" <?php if($country_code=="591") echo "selected"; ?>>Bolivia (+591)</option>
                                <option data-countryCode="BA" value="387" <?php if($country_code=="387") echo "selected"; ?>>Bosnia Herzegovina (+387)</option>
                                <option data-countryCode="BW" value="267" <?php if($country_code=="267") echo "selected"; ?>>Botswana (+267)</option>
                                <option data-countryCode="BR" value="55" <?php if($country_code=="55") echo "selected"; ?>>Brazil (+55)</option>
                                <option data-countryCode="BN" value="673" <?php if($country_code=="673") echo "selected"; ?>>Brunei (+673)</option>
                                <option data-countryCode="BG" value="359" <?php if($country_code=="359") echo "selected"; ?>>Bulgaria (+359)</option>
                                <option data-countryCode="BF" value="226" <?php if($country_code=="226") echo "selected"; ?>>Burkina Faso (+226)</option>
                                <option data-countryCode="BI" value="257" <?php if($country_code=="257") echo "selected"; ?>>Burundi (+257)</option>
                                <option data-countryCode="KH" value="855" <?php if($country_code=="855") echo "selected"; ?>>Cambodia (+855)</option>
                                <option data-countryCode="CM" value="237" <?php if($country_code=="237") echo "selected"; ?>>Cameroon (+237)</option>
                                <option data-countryCode="CA" value="1" <?php if($country_code=="1") echo "selected"; ?>>Canada (+1)</option>
                                <option data-countryCode="CV" value="238" <?php if($country_code=="238") echo "selected"; ?>>Cape Verde Islands (+238)</option>
                                <option data-countryCode="KY" value="1345" <?php if($country_code=="1345") echo "selected"; ?>>Cayman Islands (+1345)</option>
                                <option data-countryCode="CF" value="236" <?php if($country_code=="236") echo "selected"; ?>>Central African Republic (+236)</option>
                                <option data-countryCode="CL" value="56" <?php if($country_code=="56") echo "selected"; ?>>Chile (+56)</option>
                                <option data-countryCode="CN" value="86" <?php if($country_code=="86") echo "selected"; ?>>China (+86)</option>
                                <option data-countryCode="CO" value="57" <?php if($country_code=="57") echo "selected"; ?>>Colombia (+57)</option>
                                <option data-countryCode="KM" value="269" <?php if($country_code=="269") echo "selected"; ?>>Comoros (+269)</option>
                                <option data-countryCode="CG" value="242" <?php if($country_code=="242") echo "selected"; ?>>Congo (+242)</option>
                                <option data-countryCode="CK" value="682" <?php if($country_code=="682") echo "selected"; ?>>Cook Islands (+682)</option>
                                <option data-countryCode="CR" value="506" <?php if($country_code=="506") echo "selected"; ?>>Costa Rica (+506)</option>
                                <option data-countryCode="HR" value="385" <?php if($country_code=="385") echo "selected"; ?>>Croatia (+385)</option>
                                <option data-countryCode="CU" value="53" <?php if($country_code=="53") echo "selected"; ?>>Cuba (+53)</option>
                                <option data-countryCode="CY" value="90392" <?php if($country_code=="90392") echo "selected"; ?>>Cyprus North (+90392)</option>
                                <option data-countryCode="CY" value="357" <?php if($country_code=="357") echo "selected"; ?>>Cyprus South (+357)</option>
                                <option data-countryCode="CZ" value="42" <?php if($country_code=="42") echo "selected"; ?>>Czech Republic (+42)</option>
                                <option data-countryCode="DK" value="45" <?php if($country_code=="45") echo "selected"; ?>>Denmark (+45)</option>
                                <option data-countryCode="DJ" value="253" <?php if($country_code=="253") echo "selected"; ?>>Djibouti (+253)</option>
                                <option data-countryCode="DM" value="1809" <?php if($country_code=="1809") echo "selected"; ?>>Dominica (+1809)</option>
                                <option data-countryCode="DO" value="1809" <?php if($country_code=="1809") echo "selected"; ?>>Dominican Republic (+1809)</option>
                                <option data-countryCode="EC" value="593" <?php if($country_code=="593") echo "selected"; ?>>Ecuador (+593)</option>
                                <option data-countryCode="EG" value="20" <?php if($country_code=="20") echo "selected"; ?>>Egypt (+20)</option>
                                <option data-countryCode="SV" value="503" <?php if($country_code=="503") echo "selected"; ?>>El Salvador (+503)</option>
                                <option data-countryCode="GQ" value="240" <?php if($country_code=="240") echo "selected"; ?>>Equatorial Guinea (+240)</option>
                                <option data-countryCode="ER" value="291" <?php if($country_code=="291") echo "selected"; ?>>Eritrea (+291)</option>
                                <option data-countryCode="EE" value="372" <?php if($country_code=="372") echo "selected"; ?>>Estonia (+372)</option>
                                <option data-countryCode="ET" value="251" <?php if($country_code=="251") echo "selected"; ?>>Ethiopia (+251)</option>
                                <option data-countryCode="FK" value="500" <?php if($country_code=="500") echo "selected"; ?>>Falkland Islands (+500)</option>
                                <option data-countryCode="FO" value="298" <?php if($country_code=="298") echo "selected"; ?>>Faroe Islands (+298)</option>
                                <option data-countryCode="FJ" value="679" <?php if($country_code=="679") echo "selected"; ?>>Fiji (+679)</option>
                                <option data-countryCode="FI" value="358" <?php if($country_code=="358") echo "selected"; ?>>Finland (+358)</option>
                                <option data-countryCode="FR" value="33" <?php if($country_code=="33") echo "selected"; ?>>France (+33)</option>
                                <option data-countryCode="GF" value="594" <?php if($country_code=="594") echo "selected"; ?>>French Guiana (+594)</option>
                                <option data-countryCode="PF" value="689" <?php if($country_code=="689") echo "selected"; ?>>French Polynesia (+689)</option>
                                <option data-countryCode="GA" value="241" <?php if($country_code=="241") echo "selected"; ?>>Gabon (+241)</option>
                                <option data-countryCode="GM" value="220" <?php if($country_code=="220") echo "selected"; ?>>Gambia (+220)</option>
                                <option data-countryCode="GE" value="7880" <?php if($country_code=="7880") echo "selected"; ?>>Georgia (+7880)</option>
                                <option data-countryCode="DE" value="49" <?php if($country_code=="49") echo "selected"; ?>>Germany (+49)</option>
                                <option data-countryCode="GH" value="233" <?php if($country_code=="233") echo "selected"; ?>>Ghana (+233)</option>
                                <option data-countryCode="GI" value="350" <?php if($country_code=="350") echo "selected"; ?>>Gibraltar (+350)</option>
                                <option data-countryCode="GR" value="30" <?php if($country_code=="30") echo "selected"; ?>>Greece (+30)</option>
                                <option data-countryCode="GL" value="299" <?php if($country_code=="299") echo "selected"; ?>>Greenland (+299)</option>
                                <option data-countryCode="GD" value="1473" <?php if($country_code=="1473") echo "selected"; ?>>Grenada (+1473)</option>
                                <option data-countryCode="GP" value="590" <?php if($country_code=="590") echo "selected"; ?>>Guadeloupe (+590)</option>
                                <option data-countryCode="GU" value="671" <?php if($country_code=="671") echo "selected"; ?>>Guam (+671)</option>
                                <option data-countryCode="GT" value="502" <?php if($country_code=="502") echo "selected"; ?>>Guatemala (+502)</option>
                                <option data-countryCode="GN" value="224" <?php if($country_code=="224") echo "selected"; ?>>Guinea (+224)</option>
                                <option data-countryCode="GW" value="245" <?php if($country_code=="245") echo "selected"; ?>>Guinea - Bissau (+245)</option>
                                <option data-countryCode="GY" value="592" <?php if($country_code=="592") echo "selected"; ?>>Guyana (+592)</option>
                                <option data-countryCode="HT" value="509" <?php if($country_code=="509") echo "selected"; ?>>Haiti (+509)</option>
                                <option data-countryCode="HN" value="504" <?php if($country_code=="504") echo "selected"; ?>>Honduras (+504)</option>
                                <option data-countryCode="HK" value="852" <?php if($country_code=="852") echo "selected"; ?>>Hong Kong (+852)</option>
                                <option data-countryCode="HU" value="36" <?php if($country_code=="36") echo "selected"; ?>>Hungary (+36)</option>
                                <option data-countryCode="IS" value="354" <?php if($country_code=="354") echo "selected"; ?>>Iceland (+354)</option>
                                <option data-countryCode="ID" value="62" <?php if($country_code=="62") echo "selected"; ?>>Indonesia (+62)</option>
                                <option data-countryCode="IR" value="98" <?php if($country_code=="98") echo "selected"; ?>>Iran (+98)</option>
                                <option data-countryCode="IQ" value="964" <?php if($country_code=="964") echo "selected"; ?>>Iraq (+964)</option>
                                <option data-countryCode="IE" value="353" <?php if($country_code=="353") echo "selected"; ?>>Ireland (+353)</option>
                                <option data-countryCode="IL" value="972" <?php if($country_code=="972") echo "selected"; ?>>Israel (+972)</option>
                                <option data-countryCode="IT" value="39" <?php if($country_code=="39") echo "selected"; ?>>Italy (+39)</option>
                                <option data-countryCode="JM" value="1876" <?php if($country_code=="1876") echo "selected"; ?>>Jamaica (+1876)</option>
                                <option data-countryCode="JP" value="81" <?php if($country_code=="81") echo "selected"; ?>>Japan (+81)</option>
                                <option data-countryCode="JO" value="962" <?php if($country_code=="962") echo "selected"; ?>>Jordan (+962)</option>
                                <option data-countryCode="KZ" value="7" <?php if($country_code=="7") echo "selected"; ?>>Kazakhstan (+7)</option>
                                <option data-countryCode="KE" value="254" <?php if($country_code=="254") echo "selected"; ?>>Kenya (+254)</option>
                                <option data-countryCode="KI" value="686" <?php if($country_code=="686") echo "selected"; ?>>Kiribati (+686)</option>
                                <option data-countryCode="KP" value="850" <?php if($country_code=="850") echo "selected"; ?>>Korea North (+850)</option>
                                <option data-countryCode="KR" value="82" <?php if($country_code=="82") echo "selected"; ?>>Korea South (+82)</option>
                                <option data-countryCode="KW" value="965" <?php if($country_code=="965") echo "selected"; ?>>Kuwait (+965)</option>
                                <option data-countryCode="KG" value="996" <?php if($country_code=="996") echo "selected"; ?>>Kyrgyzstan (+996)</option>
                                <option data-countryCode="LA" value="856" <?php if($country_code=="856") echo "selected"; ?>>Laos (+856)</option>
                                <option data-countryCode="LV" value="371" <?php if($country_code=="371") echo "selected"; ?>>Latvia (+371)</option>
                                <option data-countryCode="LB" value="961" <?php if($country_code=="961") echo "selected"; ?>>Lebanon (+961)</option>
                                <option data-countryCode="LS" value="266" <?php if($country_code=="266") echo "selected"; ?>>Lesotho (+266)</option>
                                <option data-countryCode="LR" value="231" <?php if($country_code=="231") echo "selected"; ?>>Liberia (+231)</option>
                                <option data-countryCode="LY" value="218" <?php if($country_code=="218") echo "selected"; ?>>Libya (+218)</option>
                                <option data-countryCode="LI" value="417" <?php if($country_code=="417") echo "selected"; ?>>Liechtenstein (+417)</option>
                                <option data-countryCode="LT" value="370" <?php if($country_code=="370") echo "selected"; ?>>Lithuania (+370)</option>
                                <option data-countryCode="LU" value="352" <?php if($country_code=="352") echo "selected"; ?>>Luxembourg (+352)</option>
                                <option data-countryCode="MO" value="853" <?php if($country_code=="853") echo "selected"; ?>>Macao (+853)</option>
                                <option data-countryCode="MK" value="389" <?php if($country_code=="389") echo "selected"; ?>>Macedonia (+389)</option>
                                <option data-countryCode="MG" value="261" <?php if($country_code=="261") echo "selected"; ?>>Madagascar (+261)</option>
                                <option data-countryCode="MW" value="265" <?php if($country_code=="265") echo "selected"; ?>>Malawi (+265)</option>
                                <option data-countryCode="MY" value="60" <?php if($country_code=="60") echo "selected"; ?>>Malaysia (+60)</option>
                                <option data-countryCode="MV" value="960" <?php if($country_code=="960") echo "selected"; ?>>Maldives (+960)</option>
                                <option data-countryCode="ML" value="223" <?php if($country_code=="223") echo "selected"; ?>>Mali (+223)</option>
                                <option data-countryCode="MT" value="356" <?php if($country_code=="356") echo "selected"; ?>>Malta (+356)</option>
                                <option data-countryCode="MH" value="692" <?php if($country_code=="692") echo "selected"; ?>>Marshall Islands (+692)</option>
                                <option data-countryCode="MQ" value="596" <?php if($country_code=="596") echo "selected"; ?>>Martinique (+596)</option>
                                <option data-countryCode="MR" value="222" <?php if($country_code=="222") echo "selected"; ?>>Mauritania (+222)</option>
                                <option data-countryCode="YT" value="269" <?php if($country_code=="269") echo "selected"; ?>>Mayotte (+269)</option>
                                <option data-countryCode="MX" value="52" <?php if($country_code=="52") echo "selected"; ?>>Mexico (+52)</option>
                                <option data-countryCode="FM" value="691" <?php if($country_code=="691") echo "selected"; ?>>Micronesia (+691)</option>
                                <option data-countryCode="MD" value="373" <?php if($country_code=="373") echo "selected"; ?>>Moldova (+373)</option>
                                <option data-countryCode="MC" value="377" <?php if($country_code=="377") echo "selected"; ?>>Monaco (+377)</option>
                                <option data-countryCode="MN" value="976" <?php if($country_code=="976") echo "selected"; ?>>Mongolia (+976)</option>
                                <option data-countryCode="MS" value="1664" <?php if($country_code=="1664") echo "selected"; ?>>Montserrat (+1664)</option>
                                <option data-countryCode="MA" value="212" <?php if($country_code=="212") echo "selected"; ?>>Morocco (+212)</option>
                                <option data-countryCode="MZ" value="258" <?php if($country_code=="258") echo "selected"; ?>>Mozambique (+258)</option>
                                <option data-countryCode="MN" value="95" <?php if($country_code=="95") echo "selected"; ?>>Myanmar (+95)</option>
                                <option data-countryCode="NA" value="264" <?php if($country_code=="264") echo "selected"; ?>>Namibia (+264)</option>
                                <option data-countryCode="NR" value="674" <?php if($country_code=="674") echo "selected"; ?>>Nauru (+674)</option>
                                <option data-countryCode="NP" value="977" <?php if($country_code=="977") echo "selected"; ?>>Nepal (+977)</option>
                                <option data-countryCode="NL" value="31" <?php if($country_code=="31") echo "selected"; ?>>Netherlands (+31)</option>
                                <option data-countryCode="NC" value="687" <?php if($country_code=="687") echo "selected"; ?>>New Caledonia (+687)</option>
                                <option data-countryCode="NZ" value="64" <?php if($country_code=="64") echo "selected"; ?>>New Zealand (+64)</option>
                                <option data-countryCode="NI" value="505" <?php if($country_code=="505") echo "selected"; ?>>Nicaragua (+505)</option>
                                <option data-countryCode="NE" value="227" <?php if($country_code=="227") echo "selected"; ?>>Niger (+227)</option>
                                <option data-countryCode="NG" value="234" <?php if($country_code=="234") echo "selected"; ?>>Nigeria (+234)</option>
                                <option data-countryCode="NU" value="683" <?php if($country_code=="683") echo "selected"; ?>>Niue (+683)</option>
                                <option data-countryCode="NF" value="672" <?php if($country_code=="672") echo "selected"; ?>>Norfolk Islands (+672)</option>
                                <option data-countryCode="NP" value="670" <?php if($country_code=="670") echo "selected"; ?>>Northern Marianas (+670)</option>
                                <option data-countryCode="NO" value="47" <?php if($country_code=="47") echo "selected"; ?>>Norway (+47)</option>
                                <option data-countryCode="OM" value="968" <?php if($country_code=="968") echo "selected"; ?>>Oman (+968)</option>
                                <option data-countryCode="PW" value="680" <?php if($country_code=="680") echo "selected"; ?>>Palau (+680)</option>
                                <option data-countryCode="PA" value="507" <?php if($country_code=="507") echo "selected"; ?>>Panama (+507)</option>
                                <option data-countryCode="PG" value="675" <?php if($country_code=="675") echo "selected"; ?>>Papua New Guinea (+675)</option>
                                <option data-countryCode="PY" value="595" <?php if($country_code=="595") echo "selected"; ?>>Paraguay (+595)</option>
                                <option data-countryCode="PE" value="51" <?php if($country_code=="51") echo "selected"; ?>>Peru (+51)</option>
                                <option data-countryCode="PH" value="63" <?php if($country_code=="63") echo "selected"; ?>>Philippines (+63)</option>
                                <option data-countryCode="PL" value="48" <?php if($country_code=="48") echo "selected"; ?>>Poland (+48)</option>
                                <option data-countryCode="PT" value="351" <?php if($country_code=="351") echo "selected"; ?>>Portugal (+351)</option>
                                <option data-countryCode="PR" value="1787" <?php if($country_code=="1787") echo "selected"; ?>>Puerto Rico (+1787)</option>
                                <option data-countryCode="QA" value="974" <?php if($country_code=="974") echo "selected"; ?>>Qatar (+974)</option>
                                <option data-countryCode="RE" value="262" <?php if($country_code=="262") echo "selected"; ?>>Reunion (+262)</option>
                                <option data-countryCode="RO" value="40" <?php if($country_code=="40") echo "selected"; ?>>Romania (+40)</option>
                                <option data-countryCode="RU" value="7" <?php if($country_code=="7") echo "selected"; ?>>Russia (+7)</option>
                                <option data-countryCode="RW" value="250" <?php if($country_code=="250") echo "selected"; ?>>Rwanda (+250)</option>
                                <option data-countryCode="SM" value="378" <?php if($country_code=="378") echo "selected"; ?>>San Marino (+378)</option>
                                <option data-countryCode="ST" value="239" <?php if($country_code=="239") echo "selected"; ?>>Sao Tome &amp; Principe (+239)</option>
                                <option data-countryCode="SA" value="966" <?php if($country_code=="966") echo "selected"; ?>>Saudi Arabia (+966)</option>
                                <option data-countryCode="SN" value="221" <?php if($country_code=="221") echo "selected"; ?>>Senegal (+221)</option>
                                <option data-countryCode="CS" value="381" <?php if($country_code=="381") echo "selected"; ?>>Serbia (+381)</option>
                                <option data-countryCode="SC" value="248" <?php if($country_code=="248") echo "selected"; ?>>Seychelles (+248)</option>
                                <option data-countryCode="SL" value="232" <?php if($country_code=="232") echo "selected"; ?>>Sierra Leone (+232)</option>
                                <option data-countryCode="SG" value="65" <?php if($country_code=="65") echo "selected"; ?>>Singapore (+65)</option>
                                <option data-countryCode="SK" value="421" <?php if($country_code=="421") echo "selected"; ?>>Slovak Republic (+421)</option>
                                <option data-countryCode="SI" value="386" <?php if($country_code=="386") echo "selected"; ?>>Slovenia (+386)</option>
                                <option data-countryCode="SB" value="677" <?php if($country_code=="677") echo "selected"; ?>>Solomon Islands (+677)</option>
                                <option data-countryCode="SO" value="252" <?php if($country_code=="252") echo "selected"; ?>>Somalia (+252)</option>
                                <option data-countryCode="ZA" value="27" <?php if($country_code=="27") echo "selected"; ?>>South Africa (+27)</option>
                                <option data-countryCode="ES" value="34" <?php if($country_code=="34") echo "selected"; ?>>Spain (+34)</option>
                                <option data-countryCode="LK" value="94" <?php if($country_code=="94") echo "selected"; ?>>Sri Lanka (+94)</option>
                                <option data-countryCode="SH" value="290" <?php if($country_code=="290") echo "selected"; ?>>St. Helena (+290)</option>
                                <option data-countryCode="KN" value="1869" <?php if($country_code=="1869") echo "selected"; ?>>St. Kitts (+1869)</option>
                                <option data-countryCode="SC" value="1758" <?php if($country_code=="1758") echo "selected"; ?>>St. Lucia (+1758)</option>
                                <option data-countryCode="SD" value="249" <?php if($country_code=="249") echo "selected"; ?>>Sudan (+249)</option>
                                <option data-countryCode="SR" value="597" <?php if($country_code=="597") echo "selected"; ?>>Suriname (+597)</option>
                                <option data-countryCode="SZ" value="268" <?php if($country_code=="268") echo "selected"; ?>>Swaziland (+268)</option>
                                <option data-countryCode="SE" value="46" <?php if($country_code=="46") echo "selected"; ?>>Sweden (+46)</option>
                                <option data-countryCode="CH" value="41" <?php if($country_code=="41") echo "selected"; ?>>Switzerland (+41)</option>
                                <option data-countryCode="SI" value="963" <?php if($country_code=="963") echo "selected"; ?>>Syria (+963)</option>
                                <option data-countryCode="TW" value="886" <?php if($country_code=="886") echo "selected"; ?>>Taiwan (+886)</option>
                                <option data-countryCode="TJ" value="7" <?php if($country_code=="7") echo "selected"; ?>>Tajikstan (+7)</option>
                                <option data-countryCode="TH" value="66" <?php if($country_code=="66") echo "selected"; ?>>Thailand (+66)</option>
                                <option data-countryCode="TG" value="228" <?php if($country_code=="228") echo "selected"; ?>>Togo (+228)</option>
                                <option data-countryCode="TO" value="676" <?php if($country_code=="676") echo "selected"; ?>>Tonga (+676)</option>
                                <option data-countryCode="TT" value="1868" <?php if($country_code=="1868") echo "selected"; ?>>Trinidad &amp; Tobago (+1868)</option>
                                <option data-countryCode="TN" value="216" <?php if($country_code=="216") echo "selected"; ?>>Tunisia (+216)</option>
                                <option data-countryCode="TR" value="90" <?php if($country_code=="90") echo "selected"; ?>>Turkey (+90)</option>
                                <option data-countryCode="TM" value="7" <?php if($country_code=="7") echo "selected"; ?>>Turkmenistan (+7)</option>
                                <option data-countryCode="TM" value="993" <?php if($country_code=="993") echo "selected"; ?>>Turkmenistan (+993)</option>
                                <option data-countryCode="TC" value="1649" <?php if($country_code=="1649") echo "selected"; ?>>Turks &amp; Caicos Islands (+1649)</option>
                                <option data-countryCode="TV" value="688" <?php if($country_code=="688") echo "selected"; ?>>Tuvalu (+688)</option>
                                <option data-countryCode="UG" value="256" <?php if($country_code=="256") echo "selected"; ?>>Uganda (+256)</option>
                                <option data-countryCode="GB" value="44" <?php if($country_code=="44") echo "selected"; ?>>UK (+44)</option>
                                <option data-countryCode="UA" value="380" <?php if($country_code=="380") echo "selected"; ?>>Ukraine (+380)</option>
                                <option data-countryCode="AE" value="971" <?php if($country_code=="971") echo "selected"; ?>>United Arab Emirates (+971)</option>
                                <option data-countryCode="UY" value="598" <?php if($country_code=="598") echo "selected"; ?>>Uruguay (+598)</option>
                                <option data-countryCode="UZ" value="7" <?php if($country_code=="7") echo "selected"; ?>>Uzbekistan (+7)</option>
                                <option data-countryCode="VU" value="678" <?php if($country_code=="678") echo "selected"; ?>>Vanuatu (+678)</option>
                                <option data-countryCode="VA" value="379" <?php if($country_code=="379") echo "selected"; ?>>Vatican City (+379)</option>
                                <option data-countryCode="VE" value="58" <?php if($country_code=="58") echo "selected"; ?>>Venezuela (+58)</option>
                                <option data-countryCode="VN" value="84" <?php if($country_code=="84") echo "selected"; ?>>Vietnam (+84)</option>
                                <option data-countryCode="VG" value="84" <?php if($country_code=="84") echo "selected"; ?>>Virgin Islands - British (+1284)</option>
                                <option data-countryCode="VI" value="84" <?php if($country_code=="84") echo "selected"; ?>>Virgin Islands - US (+1340)</option>
                                <option data-countryCode="WF" value="681" <?php if($country_code=="681") echo "selected"; ?>>Wallis &amp; Futuna (+681)</option>
                                <option data-countryCode="YE" value="969" <?php if($country_code=="969") echo "selected"; ?>>Yemen (North)(+969)</option>
                                <option data-countryCode="YE" value="967" <?php if($country_code=="967") echo "selected"; ?>>Yemen (South)(+967)</option>
                                <option data-countryCode="ZM" value="260" <?php if($country_code=="260") echo "selected"; ?>>Zambia (+260)</option>
                                <option data-countryCode="ZW" value="263" <?php if($country_code=="263") echo "selected"; ?>>Zimbabwe (+263)</option>
                            </select>
                            <div class="error-message text-danger">
                                <?php if ($err_country_code) echo $err_country_code_msg; ?>
                            </div>
                        </div>
                        <div class="form-group col-md-8">
                            <label for="phone">Phone Number</label>
                            <input type="tel" class="form-control" id="phone" name="phone" 
                                placeholder="<?php echo htmlspecialchars($phone, ENT_QUOTES); ?>">
                            <div class="error-message text-danger">
                                <?php if ($err_phone) echo $err_phone_msg; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Gender and Date of Birth -->
                <div class="row gap">
                    <div class="form-group col-md-6">
                        <label for="gender">Gender</label>
                        <select class="form-control" id="gender" name="gender">
                            <option value="">Select...</option>
                            <option <?php if($gender=="Male") echo "selected"; ?>>Male</option>
                            <option <?php if($gender=="Female") echo "selected"; ?>>Female</option>
                        </select>
                        <div class="error-message text-danger">
                            <?php if ($err_gender) echo $err_gender_msg; ?>
                        </div>
                    </div>
                    <div class="form-group col-md-6">
                        <label for="dob">Date of Birth</label>
                        <input type="date" class="form-control" id="dob" name="dob" 
                            max="<?php echo date('Y-m-d'); ?>"
                            value="<?php echo htmlspecialchars($dob, ENT_QUOTES); ?>">
                        <div class="error-message text-danger">
                            <?php if ($err_dob) echo $err_dob_msg; ?>
                        </div>
                    </div>
                </div>

                <!-- Password -->
                <div class="row gap">
                    <div class="form-group col-md-6">
                        <label for="password">New Password</label>
                        <input type="password" class="form-control" id="password" name="password" 
                            placeholder="Leave blank to keep current">
                        <div class="error-message text-danger">
                            <?php if ($err_password) echo $err_password_msg; ?>
                        </div>
                    </div>
                    <div class="form-group col-md-6">
                        <label for="confirm_password">Confirm Password</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                            placeholder="Confirm new password">
                        <div class="error-message text-danger">
                            <?php if ($err_confirm_password) echo $err_confirm_password_msg; ?>
                        </div>
                    </div>
                </div>

                <div id="button_div">
                    <button name="UpdateAccount" type="submit" class="btn btn-primary">Update Account</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function toggleContactFields() {
            const emailField = document.getElementById('email_field');
            const phoneFields = document.getElementById('phone_fields');
            const contactType = document.querySelector('input[name="contact_type"]:checked').value;
            
            if (contactType === 'email') {
                emailField.style.display = 'block';
                phoneFields.style.display = 'none';
            } else {
                emailField.style.display = 'none';
                phoneFields.style.display = 'block';
            }
        }
    </script>
<?php include 'layout/footer.php'; ?>