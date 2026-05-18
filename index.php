<?php
include("Connection.php");
include_once __DIR__ . "/config.php";

session_start();

// automatically populate fields if user just registered
$prefill_identifier = '';
$prefill_password = '';

if (isset($_SESSION['prefill_login'])) {
    $prefill_identifier = $_SESSION['prefill_login']['identifier'];
    $prefill_password = $_SESSION['prefill_login']['password'];
    unset($_SESSION['prefill_login']); // Clear after use
}

// establish connection
$conn = new Connection();
$c = $conn->make_connection();

$invalid_login = false;

// login logic
if (isset($_POST['Login'])) {
  // get phone / email and escape it
  $username = $c->real_escape_string(trim($_POST['username'] ?? ''));

  // query for password
  $sql_select_login = "SELECT password, role_id, first_name, user_id, reminder FROM users WHERE (phone = '$username' OR email = '$username' OR username = '$username') AND active = 1";
  $result = $c->query($sql_select_login);

  // password verification logic
  $fetch_login = $result->fetch_assoc();

  if ($fetch_login && password_verify($_POST['password'], $fetch_login['password'])) { // if password is correct       
    // if it's an email
    if (str_contains($username, "@")) {
      $check_invite_sql = "SELECT invite_id FROM pending_employee_invites WHERE email = '$username' AND status = 'pending'";
        $invite_result = $c->query($check_invite_sql);

        if ($invite_result && $invite_result->num_rows > 0) {
            $update_invite_sql = "DELETE FROM pending_employee_invites 
                                  WHERE email = '$username' AND status = 'pending'";
            $c->query($update_invite_sql);

            $update_reminder_sql = "UPDATE users SET reminder = 'password_reset' 
                                    WHERE email = '$username'"; 
            $c->query($update_reminder_sql);
        }
    }
    
    session_regenerate_id(true);

    // if user should reset their password, set a session variable for a popup
    if ($fetch_login['reminder'] === 'newly_registered' || $fetch_login['reminder'] === 'password_reset') {
        $_SESSION['show_password_change_popup'] = true;
    }

    // !!! ROUTING LOGIC HERE !!!
    $_SESSION['role_id'] = $fetch_login['role_id'];
    $_SESSION['first_name'] = $fetch_login['first_name'];
    $_SESSION['user_id'] = $fetch_login['user_id'];

    switch($fetch_login['role_id']) {
        case 1:
          header("Location: patient/myAppointments.php"); // PATIENT LP
          exit();
        case 2:
          header("Location: doctor/appointmentPage.php"); // DOCTOR LP
          exit();
        case 3:
          header("Location: doctor/appointmentPage.php"); // FRONT OFFICE LP
          exit();
        case 4:
          header("Location: pharmacist/inventory.php"); // PHARMACIST LP
          exit();
        case 5:
          header("Location: admin/staff.php"); // ADMIN LP
          exit();
        default:
          "No role found for individual";
          header("Location: logout.php");
          exit();
    }
  } else {
    // Password incorrect
    $invalid_login = true;  
    $_SESSION['login_prefill'] = $username;
    // !!! END ROUTING LOGIC !!!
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
    <link href="style.css" rel="stylesheet">
    <link rel="icon" href="<?= htmlspecialchars($base_url . $clinicLogo) ?>"> <!-- Tab Icon -->
    <title><?= $clinicName ?></title>
</head>

<div class="container-fluid login-page"> <!-- container that stretches content to fit screen -->
  <div class="row min-vh-100">
      <div class="col-12 col-md-5 d-flex justify-content-center align-items-center"> <!-- container for left side -->
      <div>
        <form method="post" class="w-100" style="max-width: 23rem;">

          <h3 class="fw-normal mb-3 pb-3" style="letter-spacing: 1px;">Log in</h3>

          <div data-mdb-input-init class="form-outline mb-4">
            <label class="form-label" for="username">Email or Phone</label>
            <input type="text" name="username" id="username" 
                  value="<?= htmlspecialchars($prefill_identifier) ?>" 
                  class="form-control form-control-lg">
          </div>

          <div data-mdb-input-init class="form-outline mb-4">
            <label class="form-label" for="password">Password</label>
            <input type="password" name="password" id="password" 
                  value="<?= htmlspecialchars($prefill_password) ?>" 
                  class="form-control form-control-lg">
          </div>

          <div class="pt-1 mb-4">
            <button data-mdb-button-init data-mdb-ripple-init 
                    class="btn btn-lg btn-primary login-btn" 
                    type="submit" name="Login" id="Login">Login</button>
          </div>

          <!-- invalid login message with fixed height to prevent layout shift -->
          <div class="mb-3 validation-space">
              <?php if ($invalid_login): ?>
                <p class="text-danger m-0">Invalid phone number / email or password.</p>
              <?php endif; ?>
          </div>

          <p class="small mb-5 pb-lg-2"><a class="text-muted" href="forgotpassword.php">Forgot password?</a></p>
          <p>Don't have an account? <a href="register.php" class="link-info">Register here</a></p>

        </form>
      </div>
    </div>
    <div class="col-12 col-md-7 p-0"> <!-- container for right side -->
      <div class="h-100 w-100"
        style="background-image: url('assets/imgs/ausadham_login.jpg'); background-size: cover; background-position: center;">
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js" 
    integrity="sha384-FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI" 
    crossorigin="anonymous">
</script>
</body>
</html>