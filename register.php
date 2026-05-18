<?php
session_start();

include 'Connection.php';
include_once __DIR__ . "/config.php";

// establish connection
$conn = new Connection();
$c = $conn->make_connection();

// Error variables
$err_username_msg = $err_first_name_msg = $err_last_name_msg = $err_email_msg = "";
$err_country_code_msg = $err_phone_msg = $err_gender_msg = $err_dob_msg = "";
$err_password_msg = $err_confirm_password_msg = "";
$err_username = $err_first_name = $err_last_name = $err_email = false;
$err_country_code = $err_phone = $err_gender = $err_dob = false;
$err_password = $err_confirm_password = false;

// Pre-fill variables
$username = $first_name = $last_name = $email = $country_code = $phone = $gender = $dob = "";
$contact_type = "email"; // default to email

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $err = false;
    // Get contact type toggle
    $contact_type = $_POST["contact_type"] ?? "email";
    
    // Username validation
    $username = trim($_POST["username"] ?? "");
    if (!empty($username)) {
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
    }
    
    // First name validation
    $first_name = trim($_POST["first_name"] ?? "");
    if (empty($first_name)) {
        $err = true;
        $err_first_name = true;
        $err_first_name_msg = "Please enter your first name.";
    } elseif (strlen($first_name) > 44) {
        $err = true;
        $err_first_name = true;
        $err_first_name_msg = "First name must be less than 45 characters.";
    }
    
    // Last name validation
    $last_name = trim($_POST["last_name"] ?? "");
    if (empty($last_name)) {
        $err = true;
        $err_last_name = true;
        $err_last_name_msg = "Please enter your last name.";
    } elseif (strlen($last_name) > 44) {
        $err = true;
        $err_last_name = true;
        $err_last_name_msg = "Last name must be less than 45 characters.";
    }
    
    // Email / Phone validation based on toggle
    if ($contact_type === "email") {
        $email = trim($_POST["email"] ?? "");
        if (empty($email)) {
            $err = true;
            $err_email = true;
            $err_email_msg = "Please enter your email address.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $err = true;
            $err_email = true;
            $err_email_msg = "Invalid email format.";
        }
    } else {
        // Country code validation
        $country_code = trim($_POST["country_code"] ?? "");
        if (empty($country_code)) {
            $err = true;
            $err_country_code = true;
            $err_country_code_msg = "Please select a country code.";
        }
        
        // Phone validation
        $phone = trim($_POST["phone"] ?? "");
        if (empty($phone)) {
            $err = true;
            $err_phone = true;
            $err_phone_msg = "Please enter your phone number.";
        } elseif (!ctype_digit($phone)) {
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
    }
    
    // Gender validation
    $gender = trim($_POST["gender"] ?? "");
    if ($gender === "Select..." || empty($gender)) {
        $err = true;
        $err_gender = true;
        $err_gender_msg = "Please select a gender.";
    }
    
    // Date of birth validation
    $dob = trim($_POST["dob"] ?? "");
    if (empty($dob)) {
        $err = true;
        $err_dob = true;
        $err_dob_msg = "Please enter your date of birth.";
    } else {
        $dob_date = DateTime::createFromFormat('Y-m-d', $dob);
        if (!$dob_date || $dob_date->format('Y-m-d') !== $dob) {
            $err = true;
            $err_dob = true;
            $err_dob_msg = "Invalid date format.";
        }
    }
    
    // Password validation
    $password = trim($_POST["password"] ?? "");
    if (empty($password)) {
        $err = true;
        $err_password = true;
        $err_password_msg = "Please enter a password.";
    } elseif (strlen($password) < 10) {
        $err = true;
        $err_password = true;
        $err_password_msg = "Password must be at least 10 characters.";
    } elseif (strlen($password) > 30) {
        $err = true;
        $err_password = true;
        $err_password_msg = "Password cannot exceed 30 characters.";
    } elseif (!preg_match('/[A-Za-z]/', $password)) {
        $err = true;
        $err_password = true;
        $err_password_msg = "Password must contain at least one letter.";
    } elseif (!preg_match('/\d/', $password)) {
        $err = true;
        $err_password = true;
        $err_password_msg = "Password must contain at least one number.";
    } elseif (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $err = true;
        $err_password = true;
        $err_password_msg = "Password must contain at least one special character.";
    }
    
    // Confirm password validation
    $confirm_password = trim($_POST["confirm_password"] ?? "");
    if ($confirm_password != $password) {
        $err = true;
        $err_confirm_password = true;
        $err_confirm_password_msg = "Passwords do not match.";
    }
    
    // Database checks and insertion
    if ($err == false) {
        // Check if username, email, or phone already exists
        $conditions = ["email = ?", "phone = ?"];
        $params = [$email, $phone];
        $types = "ss";
        if (!empty($username)) {
            $conditions[] = "username = ?";
            $params[] = $username;
            $types .= "s";
        }
        $checkQuery = "SELECT * FROM users WHERE " . implode(" OR ", $conditions);
        $stmt = $c->prepare($checkQuery);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $existing_user = $result->fetch_assoc();
            if ($existing_user['username'] === $username) {
                $err_username = true;
                $err_username_msg = "Username already taken.";
            }
            if ($existing_user['email'] === $email && !empty($email)) {
                $err_email = true;
                $err_email_msg = "Email already registered.";
            }
            if ($existing_user['phone'] === $phone && !empty($phone)) {
                $err_phone = true;
                $err_phone_msg = "Phone number already registered.";
            }
        } else {
            // Insert new user
            $passwordHash = password_hash($password, PASSWORD_BCRYPT);
            $gender_db = ($gender === "Male") ? "M" : "F";
            $role_id = 1; // Default to patient role
            
            // Convert empty strings to NULL for database
            $db_email = empty($email) ? null : $email;
            $db_phone = empty($phone) ? null : $phone;
            $db_country_code = empty($country_code) ? null : $country_code;
            $reminder = NULL;

            $db_username = empty($username) ? null : $username;
            $stmt = $c->prepare("
                INSERT INTO users (user_id, username, first_name, last_name, country_code, phone, email, gender, dob, password, role_id, reminder)
                VALUES (DEFAULT, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("sssssssssis", $db_username, $first_name, $last_name, $db_country_code, $db_phone, $db_email, $gender_db, $dob, $passwordHash, $role_id, $reminder);            
            if ($stmt->execute()) {
                // Store data in session for autofill on login
                $_SESSION["prefill_login"] = [
                    "identifier" => $email ?: $phone,
                    "password" => $password
                ];
                
                // Redirect to login
                header("Location: index.php");
                exit();
            } else {
                echo "Error: " . $stmt->error;
            }
        }
        $stmt->close();
    }
}

// icon logo and title logic
$defaultLogo = '/images/default-logo.png';
$defaultName = 'Ausadham';

$settingsFile = __DIR__ . '/settings.json';
$clinicLogo = $defaultLogo;
$clinicName = $defaultName;

if (file_exists($settingsFile)) {
    $settings = json_decode(file_get_contents($settingsFile), true);
    if (json_last_error() === JSON_ERROR_NONE) {
        $uploadsFolder = '/';
        $clinicLogo = !empty($settings['logo_path']) ? $uploadsFolder . ltrim($settings['logo_path'], '/') : $defaultLogo;
        $clinicName = !empty($settings['clinic_name']) ? htmlspecialchars($settings['clinic_name']) : $defaultName;
    } else {
        error_log('Settings JSON decode error: ' . json_last_error_msg());
    }
} else {
    error_log('Settings file not found: ' . $settingsFile);
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" 
        rel="stylesheet" integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" 
        crossorigin="anonymous">
    <link rel="icon" href="<?= htmlspecialchars($base_url . $clinicLogo) ?>"> <!-- Tab Icon -->
    <title><?= $clinicName ?></title>
    <style>
        body { 
            padding: 0; 
            margin: 0;
            min-height: 100vh;
            background-image: url('assets/imgs/registration_background.png');
            background-size: cover;
            background-position: center;
            background-attachment: fixed;
        }
        .card { 
            margin: 0 auto; 
            margin-top: 1.5%; 
            margin-bottom: 1.5%;
            max-width: 600px;
            background-color: rgba(255, 255, 255, 0.95);
            padding: 15px;
        }
        .error-message {
            min-height: 1rem; 
            font-size: 0.85rem;
        }
        .gap {
            margin: 6px 0;
        }
        #button_div {
            text-align: center;
            margin-bottom: 8px;
            margin-top: 8px;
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
            padding-top: 8px !important;
            margin-bottom: 10px !important;
        }
        .form-control {
            padding: 0.4rem 0.75rem;
            font-size: 0.95rem;
        }
        label {
            margin-bottom: 0.3rem;
            font-size: 0.95rem;
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="container col-md-12">
            <h4 class="text-center" style="padding-top: 10px; color: black;">Create Your Account</h4>            
            <form method="POST" class="mt-3">
                <!-- Username -->
                <div class="gap">
                    <div class="form-group">
                        <label for="username">Username</label>
                        <input type="text" class="form-control" id="username" name="username" 
                            value="<?php echo htmlspecialchars($username, ENT_QUOTES); ?>">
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
                            value="<?php echo htmlspecialchars($first_name, ENT_QUOTES); ?>">
                        <div class="error-message text-danger">
                            <?php if ($err_first_name) echo $err_first_name_msg; ?>
                        </div>
                    </div>
                    <div class="form-group col-md-6">
                        <label for="last_name">Last Name</label>
                        <input type="text" class="form-control" id="last_name" name="last_name" 
                            value="<?php echo htmlspecialchars($last_name, ENT_QUOTES); ?>">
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
                            value="<?php echo htmlspecialchars($email, ENT_QUOTES); ?>">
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
                                <option data-countryCode="IN" value="91">India (+91)</option>
                                <option data-countryCode="US" value="1">USA (+1)</option>
                                <option data-countryCode="DZ" value="213">Algeria (+213)</option>
                                <option data-countryCode="AD" value="376">Andorra (+376)</option>
                                <option data-countryCode="AO" value="244">Angola (+244)</option>
                                <option data-countryCode="AI" value="1264">Anguilla (+1264)</option>
                                <option data-countryCode="AG" value="1268">Antigua &amp; Barbuda (+1268)</option>
                                <option data-countryCode="AR" value="54">Argentina (+54)</option>
                                <option data-countryCode="AM" value="374">Armenia (+374)</option>
                                <option data-countryCode="AW" value="297">Aruba (+297)</option>
                                <option data-countryCode="AU" value="61">Australia (+61)</option>
                                <option data-countryCode="AT" value="43">Austria (+43)</option>
                                <option data-countryCode="AZ" value="994">Azerbaijan (+994)</option>
                                <option data-countryCode="BS" value="1242">Bahamas (+1242)</option>
                                <option data-countryCode="BH" value="973">Bahrain (+973)</option>
                                <option data-countryCode="BD" value="880">Bangladesh (+880)</option>
                                <option data-countryCode="BB" value="1246">Barbados (+1246)</option>
                                <option data-countryCode="BY" value="375">Belarus (+375)</option>
                                <option data-countryCode="BE" value="32">Belgium (+32)</option>
                                <option data-countryCode="BZ" value="501">Belize (+501)</option>
                                <option data-countryCode="BJ" value="229">Benin (+229)</option>
                                <option data-countryCode="BM" value="1441">Bermuda (+1441)</option>
                                <option data-countryCode="BT" value="975">Bhutan (+975)</option>
                                <option data-countryCode="BO" value="591">Bolivia (+591)</option>
                                <option data-countryCode="BA" value="387">Bosnia Herzegovina (+387)</option>
                                <option data-countryCode="BW" value="267">Botswana (+267)</option>
                                <option data-countryCode="BR" value="55">Brazil (+55)</option>
                                <option data-countryCode="BN" value="673">Brunei (+673)</option>
                                <option data-countryCode="BG" value="359">Bulgaria (+359)</option>
                                <option data-countryCode="BF" value="226">Burkina Faso (+226)</option>
                                <option data-countryCode="BI" value="257">Burundi (+257)</option>
                                <option data-countryCode="KH" value="855">Cambodia (+855)</option>
                                <option data-countryCode="CM" value="237">Cameroon (+237)</option>
                                <option data-countryCode="CA" value="1">Canada (+1)</option>
                                <option data-countryCode="CV" value="238">Cape Verde Islands (+238)</option>
                                <option data-countryCode="KY" value="1345">Cayman Islands (+1345)</option>
                                <option data-countryCode="CF" value="236">Central African Republic (+236)</option>
                                <option data-countryCode="CL" value="56">Chile (+56)</option>
                                <option data-countryCode="CN" value="86">China (+86)</option>
                                <option data-countryCode="CO" value="57">Colombia (+57)</option>
                                <option data-countryCode="KM" value="269">Comoros (+269)</option>
                                <option data-countryCode="CG" value="242">Congo (+242)</option>
                                <option data-countryCode="CK" value="682">Cook Islands (+682)</option>
                                <option data-countryCode="CR" value="506">Costa Rica (+506)</option>
                                <option data-countryCode="HR" value="385">Croatia (+385)</option>
                                <option data-countryCode="CU" value="53">Cuba (+53)</option>
                                <option data-countryCode="CY" value="90392">Cyprus North (+90392)</option>
                                <option data-countryCode="CY" value="357">Cyprus South (+357)</option>
                                <option data-countryCode="CZ" value="42">Czech Republic (+42)</option>
                                <option data-countryCode="DK" value="45">Denmark (+45)</option>
                                <option data-countryCode="DJ" value="253">Djibouti (+253)</option>
                                <option data-countryCode="DM" value="1809">Dominica (+1809)</option>
                                <option data-countryCode="DO" value="1809">Dominican Republic (+1809)</option>
                                <option data-countryCode="EC" value="593">Ecuador (+593)</option>
                                <option data-countryCode="EG" value="20">Egypt (+20)</option>
                                <option data-countryCode="SV" value="503">El Salvador (+503)</option>
                                <option data-countryCode="GQ" value="240">Equatorial Guinea (+240)</option>
                                <option data-countryCode="ER" value="291">Eritrea (+291)</option>
                                <option data-countryCode="EE" value="372">Estonia (+372)</option>
                                <option data-countryCode="ET" value="251">Ethiopia (+251)</option>
                                <option data-countryCode="FK" value="500">Falkland Islands (+500)</option>
                                <option data-countryCode="FO" value="298">Faroe Islands (+298)</option>
                                <option data-countryCode="FJ" value="679">Fiji (+679)</option>
                                <option data-countryCode="FI" value="358">Finland (+358)</option>
                                <option data-countryCode="FR" value="33">France (+33)</option>
                                <option data-countryCode="GF" value="594">French Guiana (+594)</option>
                                <option data-countryCode="PF" value="689">French Polynesia (+689)</option>
                                <option data-countryCode="GA" value="241">Gabon (+241)</option>
                                <option data-countryCode="GM" value="220">Gambia (+220)</option>
                                <option data-countryCode="GE" value="7880">Georgia (+7880)</option>
                                <option data-countryCode="DE" value="49">Germany (+49)</option>
                                <option data-countryCode="GH" value="233">Ghana (+233)</option>
                                <option data-countryCode="GI" value="350">Gibraltar (+350)</option>
                                <option data-countryCode="GR" value="30">Greece (+30)</option>
                                <option data-countryCode="GL" value="299">Greenland (+299)</option>
                                <option data-countryCode="GD" value="1473">Grenada (+1473)</option>
                                <option data-countryCode="GP" value="590">Guadeloupe (+590)</option>
                                <option data-countryCode="GU" value="671">Guam (+671)</option>
                                <option data-countryCode="GT" value="502">Guatemala (+502)</option>
                                <option data-countryCode="GN" value="224">Guinea (+224)</option>
                                <option data-countryCode="GW" value="245">Guinea - Bissau (+245)</option>
                                <option data-countryCode="GY" value="592">Guyana (+592)</option>
                                <option data-countryCode="HT" value="509">Haiti (+509)</option>
                                <option data-countryCode="HN" value="504">Honduras (+504)</option>
                                <option data-countryCode="HK" value="852">Hong Kong (+852)</option>
                                <option data-countryCode="HU" value="36">Hungary (+36)</option>
                                <option data-countryCode="IS" value="354">Iceland (+354)</option>
                                <!-- <option data-countryCode="IN" value="91">India (+91)</option> -->
                                <option data-countryCode="ID" value="62">Indonesia (+62)</option>
                                <option data-countryCode="IR" value="98">Iran (+98)</option>
                                <option data-countryCode="IQ" value="964">Iraq (+964)</option>
                                <option data-countryCode="IE" value="353">Ireland (+353)</option>
                                <option data-countryCode="IL" value="972">Israel (+972)</option>
                                <option data-countryCode="IT" value="39">Italy (+39)</option>
                                <option data-countryCode="JM" value="1876">Jamaica (+1876)</option>
                                <option data-countryCode="JP" value="81">Japan (+81)</option>
                                <option data-countryCode="JO" value="962">Jordan (+962)</option>
                                <option data-countryCode="KZ" value="7">Kazakhstan (+7)</option>
                                <option data-countryCode="KE" value="254">Kenya (+254)</option>
                                <option data-countryCode="KI" value="686">Kiribati (+686)</option>
                                <option data-countryCode="KP" value="850">Korea North (+850)</option>
                                <option data-countryCode="KR" value="82">Korea South (+82)</option>
                                <option data-countryCode="KW" value="965">Kuwait (+965)</option>
                                <option data-countryCode="KG" value="996">Kyrgyzstan (+996)</option>
                                <option data-countryCode="LA" value="856">Laos (+856)</option>
                                <option data-countryCode="LV" value="371">Latvia (+371)</option>
                                <option data-countryCode="LB" value="961">Lebanon (+961)</option>
                                <option data-countryCode="LS" value="266">Lesotho (+266)</option>
                                <option data-countryCode="LR" value="231">Liberia (+231)</option>
                                <option data-countryCode="LY" value="218">Libya (+218)</option>
                                <option data-countryCode="LI" value="417">Liechtenstein (+417)</option>
                                <option data-countryCode="LT" value="370">Lithuania (+370)</option>
                                <option data-countryCode="LU" value="352">Luxembourg (+352)</option>
                                <option data-countryCode="MO" value="853">Macao (+853)</option>
                                <option data-countryCode="MK" value="389">Macedonia (+389)</option>
                                <option data-countryCode="MG" value="261">Madagascar (+261)</option>
                                <option data-countryCode="MW" value="265">Malawi (+265)</option>
                                <option data-countryCode="MY" value="60">Malaysia (+60)</option>
                                <option data-countryCode="MV" value="960">Maldives (+960)</option>
                                <option data-countryCode="ML" value="223">Mali (+223)</option>
                                <option data-countryCode="MT" value="356">Malta (+356)</option>
                                <option data-countryCode="MH" value="692">Marshall Islands (+692)</option>
                                <option data-countryCode="MQ" value="596">Martinique (+596)</option>
                                <option data-countryCode="MR" value="222">Mauritania (+222)</option>
                                <option data-countryCode="YT" value="269">Mayotte (+269)</option>
                                <option data-countryCode="MX" value="52">Mexico (+52)</option>
                                <option data-countryCode="FM" value="691">Micronesia (+691)</option>
                                <option data-countryCode="MD" value="373">Moldova (+373)</option>
                                <option data-countryCode="MC" value="377">Monaco (+377)</option>
                                <option data-countryCode="MN" value="976">Mongolia (+976)</option>
                                <option data-countryCode="MS" value="1664">Montserrat (+1664)</option>
                                <option data-countryCode="MA" value="212">Morocco (+212)</option>
                                <option data-countryCode="MZ" value="258">Mozambique (+258)</option>
                                <option data-countryCode="MN" value="95">Myanmar (+95)</option>
                                <option data-countryCode="NA" value="264">Namibia (+264)</option>
                                <option data-countryCode="NR" value="674">Nauru (+674)</option>
                                <option data-countryCode="NP" value="977">Nepal (+977)</option>
                                <option data-countryCode="NL" value="31">Netherlands (+31)</option>
                                <option data-countryCode="NC" value="687">New Caledonia (+687)</option>
                                <option data-countryCode="NZ" value="64">New Zealand (+64)</option>
                                <option data-countryCode="NI" value="505">Nicaragua (+505)</option>
                                <option data-countryCode="NE" value="227">Niger (+227)</option>
                                <option data-countryCode="NG" value="234">Nigeria (+234)</option>
                                <option data-countryCode="NU" value="683">Niue (+683)</option>
                                <option data-countryCode="NF" value="672">Norfolk Islands (+672)</option>
                                <option data-countryCode="NP" value="670">Northern Marianas (+670)</option>
                                <option data-countryCode="NO" value="47">Norway (+47)</option>
                                <option data-countryCode="OM" value="968">Oman (+968)</option>
                                <option data-countryCode="PW" value="680">Palau (+680)</option>
                                <option data-countryCode="PA" value="507">Panama (+507)</option>
                                <option data-countryCode="PG" value="675">Papua New Guinea (+675)</option>
                                <option data-countryCode="PY" value="595">Paraguay (+595)</option>
                                <option data-countryCode="PE" value="51">Peru (+51)</option>
                                <option data-countryCode="PH" value="63">Philippines (+63)</option>
                                <option data-countryCode="PL" value="48">Poland (+48)</option>
                                <option data-countryCode="PT" value="351">Portugal (+351)</option>
                                <option data-countryCode="PR" value="1787">Puerto Rico (+1787)</option>
                                <option data-countryCode="QA" value="974">Qatar (+974)</option>
                                <option data-countryCode="RE" value="262">Reunion (+262)</option>
                                <option data-countryCode="RO" value="40">Romania (+40)</option>
                                <option data-countryCode="RU" value="7">Russia (+7)</option>
                                <option data-countryCode="RW" value="250">Rwanda (+250)</option>
                                <option data-countryCode="SM" value="378">San Marino (+378)</option>
                                <option data-countryCode="ST" value="239">Sao Tome &amp; Principe (+239)</option>
                                <option data-countryCode="SA" value="966">Saudi Arabia (+966)</option>
                                <option data-countryCode="SN" value="221">Senegal (+221)</option>
                                <option data-countryCode="CS" value="381">Serbia (+381)</option>
                                <option data-countryCode="SC" value="248">Seychelles (+248)</option>
                                <option data-countryCode="SL" value="232">Sierra Leone (+232)</option>
                                <option data-countryCode="SG" value="65">Singapore (+65)</option>
                                <option data-countryCode="SK" value="421">Slovak Republic (+421)</option>
                                <option data-countryCode="SI" value="386">Slovenia (+386)</option>
                                <option data-countryCode="SB" value="677">Solomon Islands (+677)</option>
                                <option data-countryCode="SO" value="252">Somalia (+252)</option>
                                <option data-countryCode="ZA" value="27">South Africa (+27)</option>
                                <option data-countryCode="ES" value="34">Spain (+34)</option>
                                <option data-countryCode="LK" value="94">Sri Lanka (+94)</option>
                                <option data-countryCode="SH" value="290">St. Helena (+290)</option>
                                <option data-countryCode="KN" value="1869">St. Kitts (+1869)</option>
                                <option data-countryCode="SC" value="1758">St. Lucia (+1758)</option>
                                <option data-countryCode="SD" value="249">Sudan (+249)</option>
                                <option data-countryCode="SR" value="597">Suriname (+597)</option>
                                <option data-countryCode="SZ" value="268">Swaziland (+268)</option>
                                <option data-countryCode="SE" value="46">Sweden (+46)</option>
                                <option data-countryCode="CH" value="41">Switzerland (+41)</option>
                                <option data-countryCode="SI" value="963">Syria (+963)</option>
                                <option data-countryCode="TW" value="886">Taiwan (+886)</option>
                                <option data-countryCode="TJ" value="7">Tajikstan (+7)</option>
                                <option data-countryCode="TH" value="66">Thailand (+66)</option>
                                <option data-countryCode="TG" value="228">Togo (+228)</option>
                                <option data-countryCode="TO" value="676">Tonga (+676)</option>
                                <option data-countryCode="TT" value="1868">Trinidad &amp; Tobago (+1868)</option>
                                <option data-countryCode="TN" value="216">Tunisia (+216)</option>
                                <option data-countryCode="TR" value="90">Turkey (+90)</option>
                                <option data-countryCode="TM" value="7">Turkmenistan (+7)</option>
                                <option data-countryCode="TM" value="993">Turkmenistan (+993)</option>
                                <option data-countryCode="TC" value="1649">Turks &amp; Caicos Islands (+1649)</option>
                                <option data-countryCode="TV" value="688">Tuvalu (+688)</option>
                                <option data-countryCode="UG" value="256">Uganda (+256)</option>
                                <option data-countryCode="GB" value="44">UK (+44)</option>
                                <option data-countryCode="UA" value="380">Ukraine (+380)</option>
                                <option data-countryCode="AE" value="971">United Arab Emirates (+971)</option>
                                <option data-countryCode="UY" value="598">Uruguay (+598)</option>
                                <!-- <option data-countryCode="US" value="1">USA (+1)</option> -->
                                <option data-countryCode="UZ" value="7">Uzbekistan (+7)</option>
                                <option data-countryCode="VU" value="678">Vanuatu (+678)</option>
                                <option data-countryCode="VA" value="379">Vatican City (+379)</option>
                                <option data-countryCode="VE" value="58">Venezuela (+58)</option>
                                <option data-countryCode="VN" value="84">Vietnam (+84)</option>
                                <option data-countryCode="VG" value="84">Virgin Islands - British (+1284)</option>
                                <option data-countryCode="VI" value="84">Virgin Islands - US (+1340)</option>
                                <option data-countryCode="WF" value="681">Wallis &amp; Futuna (+681)</option>
                                <option data-countryCode="YE" value="969">Yemen (North)(+969)</option>
                                <option data-countryCode="YE" value="967">Yemen (South)(+967)</option>
                                <option data-countryCode="ZM" value="260">Zambia (+260)</option>
                                <option data-countryCode="ZW" value="263">Zimbabwe (+263)</option>
                            </select>
                            <div class="error-message text-danger">
                                <?php if ($err_country_code) echo $err_country_code_msg; ?>
                            </div>
                        </div>
                        <div class="form-group col-md-8">
                            <label for="phone">Phone Number</label>
                            <input type="tel" class="form-control" id="phone" name="phone" 
                                value="<?php echo htmlspecialchars($phone, ENT_QUOTES); ?>">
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
                            <option>Select...</option>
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
                            value="<?php echo htmlspecialchars($dob, ENT_QUOTES); ?>">
                        <div class="error-message text-danger">
                            <?php if ($err_dob) echo $err_dob_msg; ?>
                        </div>
                    </div>
                </div>

                <!-- Password -->
                <div class="row gap">
                    <div class="form-group col-md-6">
                        <label for="password">Password</label>
                        <input type="password" class="form-control" id="password" name="password">
                        <div class="error-message text-danger">
                            <?php if ($err_password) echo $err_password_msg; ?>
                        </div>
                    </div>
                    <div class="form-group col-md-6">
                        <label for="confirm_password">Confirm Password</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password">
                        <div class="error-message text-danger">
                            <?php if ($err_confirm_password) echo $err_confirm_password_msg; ?>
                        </div>
                    </div>
                </div>

                <div class="container" id="button_div">
                    <button type="submit" class="btn btn-primary">Register</button>
                </div>

                <p class="text-center">
                    Already have an account? <a href="index.php">Log in here</a>
                </p>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js" 
        integrity="sha384-FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI" 
        crossorigin="anonymous">
    </script>
</body>
</html>