<?php
    require_once __DIR__ . '/../config.php';

    date_default_timezone_set('America/New_York');
    session_start();

    // ─── Access Control ───────────────────────────────────────────────

    $public_pages = ['index.php', 'registration.php', 'forgotpassword.php'];

    $common_pages = ['editAccount.php', 'logout.php', 'cleartables.php'];

    $role_pages = [
        1 => ['patient/myAppointments.php', 'patient/myTreatmentPlans.php', 'patient/uploadFiles.php'], // patient
        2 => ['doctor/appointmentPage.php', 'doctor/calendar.php', 'doctor/patientSearch.php', 'doctor/doctorFinancials.php'], // doctor
        3 => ['doctor/appointmentPage.php', 'doctor/purchaseMedication.php', 'doctor/calendar.php', 'doctor/patientSearch.php'], // front office
        4 => ['pharmacist/inventory.php', 'doctor/calendar.php'], // pharmacist
        5 => ['admin/staff.php', 'doctor/patientSearch.php', 'pharmacist/treatments.php', 'doctor/purchaseMedication.php', 
            'pharmacist/inventory.php', 'doctor/calendar.php', 'admin/deactivation.php', 'admin/financials.php'], // admin
    ];

    $current_page = ltrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');

    $is_public = in_array($current_page, $public_pages);
    $is_logged_in = !empty($_SESSION['role_id']);

    if (!$is_logged_in) {
        if (!$is_public) {
            header('Location: ' . $base_url . '/index.php');
            exit;
        }
    } else {
        // Logged in — don't let them access public pages (optional, remove if you want)
        if ($is_public) {
            UNSET($_SESSION['role_id']); // log them out if they try to access public page while logged in
            UNSET($_SESSION['first_name']);
            UNSET($_SESSION['role_id']);
            header('Location: ' . $base_url . '/index.php');
            exit;
        }

        // Check if page is allowed for their role
        $allowed = array_merge(
            $common_pages,
            $role_pages[$_SESSION['role_id']] ?? []
        );

        $has_access = false;
        foreach ($allowed as $page) {
            if (str_ends_with($current_page, $page)) {
                $has_access = true;
                break;
            }
        }

        if (!$has_access) {
            header('Location: ' . $base_url . '/index.php');
            exit;
        }
    }

    // ─── End Access Control ───────────────────────────────────────────

    $defaultLogo = '/../assets/images/default_logo.png';
    $defaultName = 'Ausadham';

    $settingsFile = __DIR__ . '/../settings.json';
    $clinicLogo = $defaultLogo;
    $clinicName = $defaultName;

    if (file_exists($settingsFile)) {
        $settings = json_decode(file_get_contents($settingsFile), true);
        if (json_last_error() === JSON_ERROR_NONE) {
            $clinicLogo = '/' . ltrim($settings['logo_path'], '/');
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
    <link rel="stylesheet" href="<?= $base_url ?>/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Material+Icons+Sharp" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="icon" href="<?= htmlspecialchars($base_url . $clinicLogo) ?>"> <!-- Tab Icon -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://kit.fontawesome.com/56b1460d31.js" crossorigin="anonymous"></script>
    <script>
        // catches double form submissions and prevents them
        if (window.history.replaceState) {
            window.history.replaceState(null, null, window.location.href);
        }
    </script>
    <script>
        const roleId = <?= json_encode($_SESSION['role_id']) ?>;
        const BASE_URL = "<?= BASE_URL ?>";
    </script>
    <title><?= $clinicName ?></title>

<?php
    $links = array(
        "Staff" => ["Name" =>"Staff","Link"=>"admin/staff.php"],
        "Treatments" => ["Name" =>"Treatments","Link"=>"pharmacist/treatments.php"],
        "Inventory"=>["Name" =>"Inventory","Link"=>"pharmacist/inventory.php"],
        "Appointments" => ["Name" =>"Appointments","Link"=>"doctor/appointmentPage.php"],
        "Calendar" => ["Name" => "Calendar", "Link" => "doctor/calendar.php"],
        "Data Vault" => ["Name" => "Data Vault", "Link" => "admin/deactivation.php"],
        "My Appointments" => ["Name" => "My Appointments", "Link" => "patient/myAppointments.php"],
        "My Treatment Plans" => ["Name" => "My Treatment Plans", "Link" => "patient/myTreatmentPlans.php"],
        "Upload Files" => ["Name" => "Upload Files", "Link" => "patient/uploadFiles.php"],
        "PurchaseMedication" => ["Name" => "Medication Purchase", "Link" => "doctor/purchaseMedication.php"],
        "Patient Search" => ["Name" => "Patient Search", "Link" => "doctor/patientSearch.php"],
        "Financials" => ["Name" => "Financials", "Link" => "admin/financials.php"],
        "doctorFinancials" => ["Name" => "Financials", "Link" => "doctor/doctorFinancials.php"],
    );

    
    $header_permissions = array(
        1 => [$links["My Appointments"], $links["My Treatment Plans"], $links["Upload Files"]], // patient
        2 => [$links["Appointments"], $links["Calendar"], $links["Patient Search"], $links["doctorFinancials"]], // doctor
        3 => [$links["Appointments"], $links["PurchaseMedication"], $links["Calendar"], $links["Patient Search"]], // front office
        4 => [$links["Inventory"], $links["Calendar"]], // pharmacist
        5 => [$links["Staff"], $links["Patient Search"], $links["Treatments"], $links["PurchaseMedication"], $links["Inventory"], $links["Calendar"], $links["Data Vault"], $links["Financials"]],  // admin
    );

    //session variable
//look to see what role user is
//if admin: Appointment Page, View Patients, Financal Page, Pharmacy Page, Analytics Page, Staff
//if doctor: Appointment Page, View Patients, Financial Page,
//if receptionist: Appointment Page, View Patients, Financial Page
//if Pharmasist: Appointment Page, View Patients, Financial Page, Pharmacy Page
//--------if Patient, this header, Patient Dashboard,-----------


    ?>
</head>

<!-- NAV BAR -->
<nav class="navbar sticky-top navbar-expand-lg" data-bs-theme="dark">
    <div class="container-fluid">
        <!-- Left: Logo and Clinic Name -->
        <div class="navbar-brand d-flex align-items-center">
            <img src="<?= $base_url ?><?= $clinicLogo ?>" alt="Clinic Logo" style="height: 40px; width: auto; margin-right: 8px; margin-left: 0.6rem; border-radius: 5px;">
            <span id="header-name" class="clinic-name"><?= $clinicName ?></span>
        </div>

        <!-- Navbar Toggler -->
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarToggler"
            aria-controls="navbarToggler" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <!-- Collapsible Menu -->
        <div class="collapse navbar-collapse" id="navbarToggler">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 d-flex align-items-center">
                <?php
                //for testing roles
                if (!empty($_SESSION["role_id"])) {
                    $linksArray = $header_permissions[$_SESSION['role_id']];
                    $total = count($linksArray);
                    foreach ($linksArray as $index => $link) {
                        // Single span wrapping link and optional pipe
                        echo "<span class='nav-item d-flex align-items-center'>";
                        $isActive = strpos($_SERVER['REQUEST_URI'], $link['Link']) !== false ? 'active' : '';
                        echo "<a class='nav-link no-hover $isActive' aria-current='page'
                            href='{$base_url}/{$link['Link']}'>{$link['Name']}</a>";
                        if ($index < $total - 1) {
                            echo "<span class='nav-separator'></span>";
                        }
                        echo "</span>";
                    }
                }
                ?>
            </ul>
            <!-- Right Side Menu -->
            <ul class="navbar-nav ms-auto mb-2 mb-lg-0">
                <?php
                
                // Check if current page is edit account
                $is_account_page = (strpos($_SERVER['REQUEST_URI'], 'editAccount.php') !== false) ? 'active' : '';
                ?>
                
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?= $is_account_page ?>" href="#" id="accountDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        Account
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end account-menu" aria-labelledby="accountDropdown">
                        <li><a class="dropdown-item" href="<?= $base_url ?>/editAccount.php">Edit Account</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?= $base_url ?>/logout.php">Logout</a></li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>