<?php
include "config.php";
include("Connection.php");

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require $base_path . '/vendor/autoload.php'; // PHPMailer autoload

// establish connection
$conn = new Connection();
$c = $conn->make_connection();

// set variables to empty
$identifier = "";
$err_identifier_msg = "";
$reset_sent = false;
$reset_method = "email"; // default to email

if (isset($_POST['ResetPassword'])) {
    $err = false;
    $err_identifier = false;
    
    $reset_method = $_POST['reset_method'] ?? 'email';
    $identifier = trim($_POST['identifier'] ?? "");
    
    // Validate identifier
    if (empty($identifier)) {
        $err = true;
        $err_identifier = true;
        $err_identifier_msg = "Please enter your " . ($reset_method == 'email' ? 'email address' : 'phone number');
    }
    
    if ($err == false) {
        // Check if user exists
        if ($reset_method == 'email') {
            // !!! IF EMAIL IS METHOD !!!
            $stmt = $c->prepare("SELECT user_id, first_name, email FROM users WHERE email = ?");
            $stmt->bind_param("s", $identifier);
        }
        // else {
        //     // !!! IF PHONE IS METHOD !!
        //     $stmt = $c->prepare("SELECT user_id, first_name, phone, country_code FROM users WHERE phone = ?");
        //     $stmt->bind_param("s", $identifier);
        // }
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            
            if ($reset_method == 'email') {
                // Generate temporary password
                $tempPassword = bin2hex(random_bytes(4)); // 8 chars
                $hashedPassword = password_hash($tempPassword, PASSWORD_BCRYPT);
                
                // Update user's password and set reminder field
                $updateStmt = $c->prepare("UPDATE users SET password = ?, reminder = 'password_reset' WHERE user_id = ?");
                $updateStmt->bind_param("si", $hashedPassword, $user['user_id']);
                $updateStmt->execute();
                
                // Send email
                $mail = new PHPMailer(true);
                try {
                    $mail->isSMTP();
                    $mail->Host = 'smtp.gmail.com';
                    $mail->SMTPAuth = true;
                    $mail->Username = 'ausadhamnoreply@gmail.com';
                    $mail->Password = 'jfdr oyxw nxzx ptrv';
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port = 587;
                    
                    $mail->setFrom('ausadhamnoreply@gmail.com', 'Ausadham');
                    $mail->addAddress($user['email'], $user['first_name']);
                    $mail->isHTML(true);
                    $mail->Subject = 'Ausadham Password Reset';
                    $mail->Body = "
                        <p>Hello {$user['first_name']},</p>
                        <p>You requested a password reset for your <strong>Ausadham</strong> account.</p>
                        <p>Your temporary password is: <strong>$tempPassword</strong></p>
                        <p>Please log in and change your password immediately for security.</p>
                        <p>If you did not request this reset, please contact support immediately.</p>
                        <p>Sincerely,<br>The Ausadham Team</p>
                    ";
                    
                    $mail->send();
                    $reset_sent = true;
                } catch (Exception $e) {
                    $err_identifier = true;
                    $err_identifier_msg = "Failed to send email. Please try again later.";
                }
            }
            // else {
            //     // Phone number reset - placeholder for future SMS functionality
            //     $err_identifier = true;
            //     $err_identifier_msg = "SMS password reset is not yet available. Please use email.";
            // }
        } else {
            // User not found - generic message for security
            $err_identifier = true;
            $err_identifier_msg = "Sorry, we could not find an account for the provided ".($reset_method == 'email' ? 'email' : 'phone number').".";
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
        .btn {
            width: 30%;
        }

        .error-message {
            min-height: 1.25rem; 
            font-size: 0.9rem;
        }

        body {
            align-items: center;
            background-image: url('assets/imgs/registration_background.png');
            background-size: cover;
        }

        #holder {
            margin-top: 5%;
            border-radius: 10px;
            border: 1px solid;
            box-shadow: 0 0 10px 10px #dddddd;
            background-color: white;
            min-height: 420px;
        }

        h1 {
            text-align: center;
            padding-top: 15px;
        }

        .gap {
            margin: 10px 0;
        }

        #phoneNotice {
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 9.3% 0 9.3% 0;
        }

        #button_div {
            text-align: center;
            margin-bottom: 10px;
        }

        #bottom {
            text-align: center;
            margin-bottom: 17px;
        }

        /* Toggle Switch Styles */
        .toggle-container {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 15px;
            margin: 20px 0;
        }

        .toggle-switch {
            position: relative;
            width: 60px;
            height: 30px;
        }

        .toggle-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #0d6efd;
            transition: .4s;
            border-radius: 30px;
        }

        .slider:before {
            position: absolute;
            content: "";
            height: 22px;
            width: 22px;
            left: 4px;
            bottom: 4px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }

        input:checked + .slider {
            background-color: #0d6efd;
        }

        input:checked + .slider:before {
            transform: translateX(30px);
        }

        .toggle-label {
            font-weight: 500;
            font-size: 1rem;
            color: #6c757d;
            transition: color 0.3s;
        }

        .toggle-label.active {
            color: #0d6efd;
            font-weight: 600;
        }

        .info-text {
            text-align: center;
            color: #6c757d;
            font-size: 0.9rem;
            margin-bottom: 20px;
        }

    </style>
</head>
<body>
    
    <div id="holder" class="container col-md-5">
        <h1>Reset Password</h1>
        <p class="info-text">Enter your email or phone number to reset your password</p>
        
        <form method="POST">
            <!-- Toggle Switch -->
            <div class="toggle-container">
                <span class="toggle-label" id="emailLabel">Email</span>
                <label class="toggle-switch">
                    <input type="checkbox" id="methodToggle" name="reset_method_toggle">
                    <span class="slider"></span>
                </label>
                <span class="toggle-label" id="phoneLabel">Phone</span>
            </div>

            <input type="hidden" name="reset_method" id="reset_method" value="email">

            <!-- Phone not supported message (hidden by default, OUTSIDE emailFields) -->
            <div id="phoneNotice" style="display:none;">
                <p class="text-center text-muted" style="font-size:0.9rem; padding: 0 10px;">
                    Automated SMS messages are not currently supported. 
                    If you have an email address linked to your account, please use that address to reset your password.
                    Otherwise, please contact our office for assistance with resetting your password.
                </p>
            </div>

            <div id="emailFields">
                <div class="row gap">
                    <div class="form-group col-md-12">
                        <label for="identifier" id="identifierLabel">Email Address</label>
                        <input type="text" class="form-control" id="identifier" name="identifier" 
                            placeholder="Enter your email address"
                            value="<?php echo htmlspecialchars($identifier, ENT_QUOTES); ?>">
                        <div class="error-message text-danger">
                            <?php if (!empty($err_identifier)) echo $err_identifier_msg; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="container" id="button_div">
                <button name="ResetPassword" type="submit" class="btn btn-primary">Reset Password</button>
            </div>
        </form>
        
        <div class="container" id="bottom">
            <?php if ($reset_sent) { ?>
                <div class="alert alert-success">
                    A temporary password has been sent to your email. Please check your inbox.
                </div>
                <a href='<?= $base_url ?>/index.php'><small>Return to login</small></a>
            <?php } else { ?>
                <a href='<?= $base_url ?>/index.php'><small>Remember your password? Login here.</small></a>
            <?php } ?>
        </div>
    </div>

<script>
    const toggle = document.getElementById('methodToggle');
    const resetMethodInput = document.getElementById('reset_method');
    const identifierLabel = document.getElementById('identifierLabel');
    const identifierInput = document.getElementById('identifier');
    const emailLabel = document.getElementById('emailLabel');
    const phoneLabel = document.getElementById('phoneLabel');

    // Initialize labels
    emailLabel.classList.add('active');

    toggle.addEventListener('change', function() {
        if (this.checked) {
            resetMethodInput.value = 'phone';
            emailLabel.classList.remove('active');
            phoneLabel.classList.add('active');
            document.getElementById('emailFields').style.display = 'none';
            document.getElementById('button_div').style.display = 'none';
            document.getElementById('phoneNotice').style.display = 'block';
        } else {
            resetMethodInput.value = 'email';
            phoneLabel.classList.remove('active');
            emailLabel.classList.add('active');
            document.getElementById('emailFields').style.display = 'block';
            document.getElementById('button_div').style.display = 'block';
            document.getElementById('phoneNotice').style.display = 'none';
            identifierInput.value = '';
        }
    });
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js" 
    integrity="sha384-FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI" 
    crossorigin="anonymous">
</script>
</body>
</html>