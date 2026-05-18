<?php
// --- Configuration & includes ---
include "../layout/header.php";
include BASE_PATH . "/Connection.php";

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/../vendor/autoload.php'; // PHPMailer autoload

$conn = new Connection();
$c = $conn->make_connection();
$is_error = false;

// --- MAIL INVITE FUNCTIONALITY ---
if (isset($_POST['invite'])) {
    $email = trim($_POST['email'] ?? '');
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $role = trim($_POST['role'] ?? '');

    // Normalize role value (handles options like "front_office" -> "front office")
    $role_lookup = str_replace('_', ' ', $role);

    // Use a prepared statement to fetch role_id reliably (case-insensitive)
    $stmt_role = $c->prepare("SELECT role_id FROM roles WHERE LOWER(role_name) = LOWER(?) LIMIT 1");
    $stmt_role->bind_param("s", $role_lookup);
    $stmt_role->execute();
    $res_role = $stmt_role->get_result();

    if (!$res_role || $res_role->num_rows === 0) {
        $errorMessage = 'Invalid role selected.';
    } elseif (empty($email) || empty($first_name) || empty($last_name) || empty($role)) {
        $errorMessage = 'Please fill in all fields.';
    } else {
        $role_row = $res_role->fetch_assoc();
        $role_id = (int)$role_row['role_id'];

        // Generate a temporary password
        $tempPassword = bin2hex(random_bytes(4)); // 8 chars
        $hashedPassword = password_hash($tempPassword, PASSWORD_BCRYPT);

        $created_at = date('Y-m-d H:i:s');
        $active_field = 1;

        // --- Check if user already exists ---
        $stmt_check = $c->prepare("SELECT user_id, active FROM users WHERE email = ? LIMIT 1");
        $stmt_check->bind_param("s", $email);
        $stmt_check->execute();
        $result_check = $stmt_check->get_result();

        $user_id_to_invite = null;

        if ($result_check->num_rows > 0) {
            $user = $result_check->fetch_assoc();
            $user_id_to_invite = $user['user_id'];

            if ($user['active'] == 0) {
                // Reactivate the existing user
                $update_stmt = $c->prepare("
                    UPDATE users
                    SET first_name = ?, last_name = ?, role_id = ?, password = ?, active = 1
                    WHERE user_id = ?
                ");
                $update_stmt->bind_param("ssisi", $first_name, $last_name, $role_id, $hashedPassword, $user_id_to_invite);

                if (!$update_stmt->execute()) {
                    $errorMessage = 'Failed to reactivate user: ' . $update_stmt->error;
                    $update_stmt->close();
                    $stmt_check->close();
                    $is_error = true;
                }
                $update_stmt->close();
            } else {
                // Active user already exists
                $errorMessage = 'This email is already registered as an active user.';
                $stmt_check->close();
                $is_error = true;
            }
        } else {
            // Insert new user
            $stmt_users = $c->prepare("
                INSERT INTO users (username, first_name, last_name, phone, gender, role_id, password, country_code, dob, email, reminder, active)
                VALUES (NULL, ?, ?, NULL, NULL, ?, ?, NULL, NULL, ?, 'newly_registered', 1)
            ");
            $stmt_users->bind_param("ssiss", $first_name, $last_name, $role_id, $hashedPassword, $email);

            if (!$stmt_users->execute()) {
                $errorMessage = 'Failed to create user account: ' . $stmt_users->error;
                $stmt_users->close();
                $stmt_check->close();
                $is_error = true;
            }

            $user_id_to_invite = $stmt_users->insert_id; // save the new user ID
            $stmt_users->close();
        }

        // --- Insert into pending_employee_invites table (runs for both new and reactivated users) ---
        $stmt_pending = $c->prepare("
            INSERT INTO pending_employee_invites (email, first_name, last_name, role_id, status, created_at)
            VALUES (?, ?, ?, ?, 'pending', ?)
        ");
        $stmt_pending->bind_param("sssis", $email, $first_name, $last_name, $role_id, $created_at);

        if (!$stmt_pending->execute()) {
            $errorMessage = 'Database insert failed: ' . $stmt_pending->error;
            $is_error = true;
        }
        $stmt_pending->close();

        // --- Send email using PHPMailer ---
        if (!$is_error) {
            $mail = new PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host = 'smtp.gmail.com';
                $mail->SMTPAuth = true;
                $mail->Username = 'ausadhamnoreply@gmail.com';
                $mail->Password = 'jfdr oyxw nxzx ptrv';
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port = 587;

                $mail->setFrom('ausadhamnoreply@gmail.com', 'Ausadham HR');
                $mail->addAddress($email, "$first_name $last_name");
                $mail->isHTML(true);
                $mail->Subject = 'Ausadham Staff Invitation';
                $mail->Body = "
                    <p>Hello $first_name,</p>
                    <p>You've been invited to join <strong>Ausadham</strong> as a <strong>$role</strong>.</p>
                    <p>Your temporary password is: <strong>$tempPassword</strong></p>
                    <p>Please log in and change it immediately.</p>
                    <p><a href='https://yourdomain.com/accept_invite.php?email=$email'>Accept Invitation</a></p>
                    <p>Sincerely,<br>The Ausadham Team</p>
                ";

                $mail->send();
                $successMessage = 'Invitation email sent successfully!';
            } catch (Exception $e) {
                $errorMessage = 'Failed to send email. Error: ' . $mail->ErrorInfo;
            }
        }
    }
}

// CANCEL INVITE LOGIC
if (isset($_POST['cancel_invite'])) {
    $invite_email = trim($_POST['cancel_invite']); // this is the email

    // Delete from pending_employee_invites first
    $stmt1 = $c->prepare("DELETE FROM pending_employee_invites WHERE email = ?");
    $stmt1->bind_param("s", $invite_email);

    // Delete from users table
    $stmt2 = $c->prepare("DELETE FROM users WHERE email = ?");
    $stmt2->bind_param("s", $invite_email);

    $success = false;
    if ($stmt1->execute()) {
        if ($stmt2->execute()) {
            $success = true;
        }
    }

    if ($success) {
        $successMessage = "Invite cancelled successfully!";
    } else {
        $errorMessage = "Failed to cancel invite.";
    }

    $stmt1->close();
    $stmt2->close();
}

// --- ADD THERAPIST FUNCTIONALITY ---
if (isset($_POST['add_therapist'])) {
    $therapist_first_name = trim($_POST['therapist_first_name'] ?? '');
    $therapist_last_name  = trim($_POST['therapist_last_name'] ?? '');
    $therapist_gender     = trim($_POST['therapist_gender'] ?? '');

    if (empty($therapist_first_name) || empty($therapist_last_name) || empty($therapist_gender)) {
        $errorMessage = 'Please fill in all therapist fields.';
    } else {
        $gender_db = ($therapist_gender === "Male") ? "M" : "F";

        $stmt_therapist = $c->prepare("
            INSERT INTO therapists (first_name, last_name, gender, active)
            VALUES (?, ?, ?, 1)
        ");
        $stmt_therapist->bind_param("sss", $therapist_first_name, $therapist_last_name, $gender_db);

        if ($stmt_therapist->execute()) {
            $successMessage = 'Therapist added successfully!';
        } else {
            $errorMessage = 'Failed to add therapist.';
        }

        $stmt_therapist->close();
    }
}

// --- DELETE THERAPIST FUNCTIONALITY (SOFT DELETE) ---
if (isset($_POST['delete_therapist'])) {
    $therapist_id = intval($_POST['delete_therapist']);

    $stmt_delete = $c->prepare("
        UPDATE therapists
        SET active = 0
        WHERE therapist_id = ?
    ");
    $stmt_delete->bind_param("i", $therapist_id);

    if ($stmt_delete->execute()) {
        $successMessage = "Therapist deactivated successfully.";
    } else {
        $errorMessage = "Failed to deactivate therapist.";
    }

    $stmt_delete->close();
}

// --- EDIT THERAPIST FUNCTIONALITY ---
if (isset($_POST['edit_therapist'])) {
    $therapist_id         = intval($_POST['therapist_id']);
    $therapist_first_name = trim($_POST['edit_therapist_first_name'] ?? '');
    $therapist_last_name  = trim($_POST['edit_therapist_last_name'] ?? '');
    $therapist_gender     = trim($_POST['edit_therapist_gender'] ?? '');

    if (empty($therapist_first_name) || empty($therapist_last_name) || empty($therapist_gender)) {
        $errorMessage = 'Please fill in all fields.';
    } else {
        $gender_db = ($therapist_gender === "Male") ? "M" : "F";

        $stmt_update = $c->prepare("
            UPDATE therapists
            SET first_name = ?, last_name = ?, gender = ?
            WHERE therapist_id = ?
        ");
        $stmt_update->bind_param("sssi", $therapist_first_name, $therapist_last_name, $gender_db, $therapist_id);

        if ($stmt_update->execute()) {
            $successMessage = 'Therapist updated successfully!';
        } else {
            $errorMessage = 'Failed to update therapist.';
        }

        $stmt_update->close();
    }
}

// --- Fetch roles for edit staff modal ---
$roles_result = $c->query("SELECT role_id, role_name FROM roles WHERE role_id NOT IN (1, 5) ORDER BY role_id");
$roles_list = [];
while ($r = $roles_result->fetch_assoc()) {
    $roles_list[] = $r;
}

// --- EDIT STAFF FUNCTIONALITY ---
if (isset($_POST['edit_staff_member'])) {
    $edit_user_id = intval($_POST['edit_user_id']);
    $err = false;
    $noUsername = false;

    // --- VALIDATIONS ---
    $username   = trim($_POST["edit_username"] ?? "");
    $first_name = trim($_POST['edit_first_name'] ?? "");
    $last_name  = trim($_POST['edit_last_name'] ?? "");
    $email      = trim($_POST["edit_email"] ?? "");
    $gender     = trim($_POST['edit_gender'] ?? "");
    $dob        = trim($_POST["edit_dob"] ?? "");
    $password   = trim($_POST['edit_password'] ?? "");
    $confirm_password = trim($_POST['edit_confirm_password'] ?? "");

    // Validation logic    

    if (empty($username)) {
        $noUsername = true;
    } else {
        if (strlen($username) < 3)  { $err = true; $errorMessage = 'Username must be at least 3 characters long.'; }
        elseif (strlen($username) > 30) { $err = true; $errorMessage = 'Username cannot exceed 30 characters.'; }
    }

    if (!$err && empty($first_name)) { $err = true; $errorMessage = 'Please enter first name.'; }
    if (!$err && strlen($first_name) > 44) { $err = true; $errorMessage = 'First name must be less than 45 characters.'; }

    if (!$err && empty($last_name)) { $err = true; $errorMessage = 'Please enter last name.'; }
    if (!$err && strlen($last_name) > 44) { $err = true; $errorMessage = 'Last name must be less than 45 characters.'; }

    if (!$err && empty($email)) { $err = true; $errorMessage = 'Please enter email address.'; }
    if (!$err && !filter_var($email, FILTER_VALIDATE_EMAIL)) { $err = true; $errorMessage = 'Invalid email format.'; }

    if (!$err && ($gender === "Select..." || empty($gender))) { $err = true; $errorMessage = 'Please select a gender.'; }

    if (!$err && !empty($dob)) {
        $dob_date = DateTime::createFromFormat('Y-m-d', $dob);
        $today = new DateTime();
        if (!$dob_date || $dob_date->format('Y-m-d') !== $dob) { $err = true; $errorMessage = 'Invalid date format.'; }
        elseif ($dob_date > $today) { $err = true; $errorMessage = 'Date of birth cannot be in the future.'; }
    }

    // Password validation
    if (!$err && (!empty($password) || !empty($confirm_password))) {
        if (empty($password)) { $err = true; $errorMessage = 'Please enter a password.'; }
        elseif (strlen($password) < 10) { $err = true; $errorMessage = 'Password must be at least 10 characters.'; }
        elseif (strlen($password) > 30) { $err = true; $errorMessage = 'Password cannot exceed 30 characters.'; }
        elseif (!preg_match('/[A-Za-z]/', $password)) { $err = true; $errorMessage = 'Password must contain at least one letter.'; }
        elseif (!preg_match('/\d/', $password)) { $err = true; $errorMessage = 'Password must contain at least one number.'; }
        elseif (!preg_match('/[^A-Za-z0-9]/', $password)) { $err = true; $errorMessage = 'Password must contain at least one special character.'; }
        elseif ($password !== $confirm_password) { $err = true; $errorMessage = 'Passwords do not match.'; }
    }

    
    // --- CHECK USERNAME AND EMAIL DUPLICATES ---
    if (!$err && !$noUsername) {
        $stmt = $c->prepare("SELECT user_id FROM users WHERE username = ? AND user_id != ?");
        $stmt->bind_param("si", $username, $edit_user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) { $err = true; $errorMessage = 'Username already taken.'; }
        $stmt->close();
    }
    
    if (!$err) {
        $stmt = $c->prepare("SELECT user_id FROM users WHERE email = ? AND user_id != ?");
        $stmt->bind_param("si", $email, $edit_user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) { $err = true; $errorMessage = 'Email already registered.'; }
        $stmt->close();
    }

    // --- UPDATE STAFF IF NO ERRORS ---
    if (!$err) {
        $gender_db = ($gender === "Male" ? "M" : "F");
        $edit_role_id = intval($_POST['edit_role_id'] ?? 0);

        if (!empty($password)) {
            $sql_update = "UPDATE users SET username=?, first_name=?, last_name=?, email=?, gender=?, dob=?, password=?, role_id=? WHERE user_id=?";
            $stmt = $c->prepare($sql_update);
            $hashed_password = password_hash($password, PASSWORD_BCRYPT);
            $stmt->bind_param("sssssssii", $username, $first_name, $last_name, $email, $gender_db, $dob, $hashed_password, $edit_role_id, $edit_user_id);
        } else {
            $sql_update = "UPDATE users SET username=?, first_name=?, last_name=?, email=?, gender=?, dob=?, role_id=? WHERE user_id=?";
            $stmt = $c->prepare($sql_update);
            $stmt->bind_param("ssssssii", $username, $first_name, $last_name, $email, $gender_db, $dob, $edit_role_id, $edit_user_id);
        }

        if ($stmt->execute()) {
            $successMessage = 'Staff member updated successfully!';
        } else {
            $errorMessage = 'Error updating staff member.';
        }

        $stmt->close();
    }
}

// --- DELETE STAFF FUNCTIONALITY ---
if (isset($_POST['delete'])) {
    $uid = intval($_POST['delete']);
    $stmt = $c->prepare("UPDATE users SET active = 0 WHERE user_id = ?");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
}

// --- Staff chart data ---
$sql_counts = "
    SELECT roles.role_name, COUNT(*) as total
    FROM users
    JOIN roles ON users.role_id = roles.role_id
    WHERE users.role_id NOT IN (1, 5)
    GROUP BY roles.role_name
";
$fetch_counts = $c->query($sql_counts);
$roles = [];
$totals = [];
while ($row = $fetch_counts->fetch_assoc()) {
    $roles[] = $row['role_name'];
    $totals[] = $row['total'];
}
?>

<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" 
        rel="stylesheet" integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" 
        crossorigin="anonymous">
    <link rel="stylesheet" href="../style.css">
    <!-- font imports -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&family=Tinos:wght@400;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Sharp" rel="stylesheet">
    <title>WellNest</title>
    <style>
        body {
            padding: 0;
        }
        
        .card {
            margin: 0 auto;
            margin-top: 3%;
        }

        #delete {
            background-color: #E8787A !important;
        }

        .role-icon {
            height: 80%;
            vertical-align: middle;
            margin: 0 2% 2% 0;
        }

        #therapist_tbody td:last-child,
        #staff_tbody td:last-child {
            width: 120px;
            text-align: right;
            white-space: nowrap;
        }
    </style>
</head>

<body>
    <!-- Alert messages -->
    <?php if (!empty($successMessage)): ?>
        <div class="alert alert-success alert-dismissible fade show mt-3" role="alert">
            <?= htmlspecialchars($successMessage) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($errorMessage)): ?>
        <div class="alert alert-danger alert-dismissible fade show mt-3" role="alert">
            <?= htmlspecialchars($errorMessage) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- STAFF BREAKDOWN -->
    <div class="card col-md-10 mb-4"> 
        <div class="container col-md-12">
            <h4 style="padding-top: 10px; color: black;">Staff Breakdown</h3>
            <div class="container col-md-10">
                <canvas id="staffChart" height="75%"></canvas>
            </div>
        </div>
    </div>


    <!-- THERAPISTS TABLE -->
    <div class="card col-md-10 mt-4">
        <div class="container col-md-12">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h4 style="padding-top: 10px; color: black;">Therapists</h4>

                <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#addTherapistModal">
                    Add Therapist
                </button>
            </div>

            <div class="container col-md-12">
                <table class="table mt-3">
                    <thead>
                        <tr>
                            <th scope="col">Name</th>
                            <th scope="col">Gender</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="therapist_tbody">
                        <?php
                        $sql_therapists = "SELECT therapist_id, first_name, last_name, gender FROM therapists WHERE active = 1 ORDER BY last_name, first_name";
                        $fetch_therapists = $c->query($sql_therapists);

                        if ($fetch_therapists && $fetch_therapists->num_rows > 0) {
                            while ($therapist = $fetch_therapists->fetch_assoc()) {
                                $therapist_id = $therapist['therapist_id'];
                                $full_name = $therapist['first_name'] . " " . $therapist['last_name'];
                                $gender_text = ($therapist['gender'] == 'M') ? "Male" : "Female";
                        ?>
                                <tr>
                                    <td><?= $full_name ?></td>
                                    <td><?= $gender_text ?></td>
                                    <td>
                                        <!-- Edit Button -->
                                        <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#editTherapistModal<?= $therapist_id ?>">
                                            Edit
                                        </button>

                                        <!-- Delete Form -->
                                        <form method="POST" style="display:inline; margin-bottom:0;">
                                            <input type="hidden" name="delete_therapist" value="<?= $therapist_id ?>">
                                            <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure you want to deactivate this therapist?')">
                                                Deactivate
                                            </button>
                                        </form>
                                    </td>
                                </tr>

                                <!-- Edit Modal for this therapist -->
                                <div class="modal fade" id="editTherapistModal<?= $therapist_id ?>" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog">
                                        <div class="modal-content">
                                            <form method="POST">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Edit Therapist</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <input type="hidden" name="therapist_id" value="<?= $therapist_id ?>">

                                                    <div class="mb-3">
                                                        <label class="form-label">First Name</label>
                                                        <input type="text" class="form-control" name="edit_therapist_first_name" value="<?= $therapist['first_name'] ?>" required>
                                                    </div>

                                                    <div class="mb-3">
                                                        <label class="form-label">Last Name</label>
                                                        <input type="text" class="form-control" name="edit_therapist_last_name" value="<?= $therapist['last_name'] ?>" required>
                                                    </div>

                                                    <div class="mb-3">
                                                        <label class="form-label">Gender</label>
                                                        <select class="form-select" name="edit_therapist_gender" required>
                                                            <option value="Male" <?= ($therapist['gender'] == 'M') ? "selected" : "" ?>>Male</option>
                                                            <option value="Female" <?= ($therapist['gender'] == 'F') ? "selected" : "" ?>>Female</option>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                    <button type="submit" name="edit_therapist" class="btn btn-primary">Save Changes</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                        <?php
                            }
                        } else {
                            echo "<tr><td colspan='3' class='text-center'>No therapists found</td></tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>


    <!-- PENDING INVITES -->
    <div class="card col-md-10 mt-4"> 
        <div class="container col-md-12 staff-invites">
            <h4 style="padding-top: 10px; color: black;">Pending Staff Invites</h4>
            <div class="container col-md-12">
                <table class="table mt-3">
                    <thead>
                        <tr>
                            <th scope="col">Name</th>
                            <th scope="col">Role</th>
                            <th scope="col">Email</th>
                            <th scope="col">Date Invited</th>
                            <th scope="col">Status</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                            $pending_sql = "
                                SELECT invite_id, first_name, last_name, role_id, email, created_at
                                FROM pending_employee_invites
                                WHERE status = 'pending'
                                ORDER BY created_at DESC
                            ";
                            $pending_result = $c->query($pending_sql);

                            while ($invite = $pending_result->fetch_assoc()) {
                                // Get role name from roles table
                                $role_name_sql = "SELECT role_name FROM roles WHERE role_id = ".$invite['role_id'];
                                $role_name_res = $c->query($role_name_sql);
                                $role_name = ($role_name_res->num_rows > 0) ? $role_name_res->fetch_assoc()['role_name'] : 'N/A';

                                echo "<tr>";
                                echo "<td>".$invite['first_name']." ".$invite['last_name']."</td>";
                                echo "<td>".$role_name."</td>";
                                echo "<td>".$invite['email']."</td>";
                                echo "<td>".date('M d, Y', strtotime($invite['created_at']))."</td>";
                                echo "<td><span class='badge bg-warning text-dark'>Pending</span></td>";
                                echo "<td>
                                        <form method='POST' style='margin-bottom:0;'>
                                            <input type='hidden' name='cancel_invite' value='".$invite['email']."'>
                                            <button type='submit' class='btn btn-sm btn-danger'>Cancel</button>
                                        </form>
                                    </td>";
                                echo "</tr>";
                            }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>


    <!-- VIEW STAFF TABLE -->
    <div class="card col-md-10 mb-4"> 
        <div class="container col-md-12">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h4 style="padding-top: 10px; color: black;">Staff</h4>
                
                <!-- SEARCH + FILTERS + ADD BUTTON -->
                <div class="d-flex gap-2">
                    <!-- SEARCH BAR -->
                    <input type="text" id="staffSearch" class="form-control form-control-sm" placeholder="Search staff...">

                    <!-- Filter button - nonfunctional at the moment -->
                    <!-- FILTER BUTTON
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#filterModal">
                        <span class="material-icons-sharp" style="font-size: 18px;">filter_list</span> Filters
                    </button> -->

                    <!-- ADD EMPLOYEE BUTTON -->
                    <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#addEmployeeModal">
                        Add Employee
                    </button>
                </div>
            </div>
            <div class="container col-md-12">
                <!-- TABLE  STARTS HERE -->
                <table class="table mt-3">
                    <thead>
                        <tr>
                            <th scope="col">Name</th>
                            <th scope="col">Email</th>
                            <th scope="col">Role</th>
                            <th scope="col">Gender</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="staff_tbody">
                        <?php
                            $sql_sel_staff = "
                                SELECT user_id, username, first_name, last_name, gender, email, dob, users.role_id, roles.role_name 
                                FROM users 
                                JOIN roles ON users.role_id = roles.role_id 
                                WHERE (reminder IS NULL OR reminder != 'newly_registered') AND active = 1
                                AND users.role_id NOT IN (1, 5)
                                ORDER BY users.role_id;
                            ";
                            $fetch_sel_staff = $c->query($sql_sel_staff);
                            while ($row = $fetch_sel_staff->fetch_assoc()) {
                                echo "<tr>";

                                    # assigns icon depending on role
                                    $icon = "";
                                    switch (strtolower($row['role_name'])) {
                                        case "doctor":
                                            $icon = "<span class='material-icons-sharp role-icon' style='color: #78db9bff;'>medical_services</span>";
                                            break;
                                        case "pharmacist":
                                            $icon = "<span class='material-icons-sharp role-icon' style='color: #e9b350ff;'>vaccines</span>";
                                            break;
                                        case "front office":
                                            $icon = "<span class='material-icons-sharp role-icon' style='color: #6e8cccff;'>support_agent</span>";
                                            break;
                                        default:
                                            $icon = "<span class='material-icons-sharp role-icon' style='color: green;'>person</span>";
                                    }

                                    # STAFF INFO (name with icon)
                                    echo "<td>$icon ".$row['first_name']." ".$row['last_name']."</td>";
                                    echo "<td>".$row['email']."</td>";
                                    echo "<td>".$row['role_name']."</td>";
                                    echo "<td>".($row['gender']=='M'?"Male":"Female")."</td>";

                                    # ACTIONS COLUMN WITH BOTH BUTTONS
                                    echo "<td>
                                        <button type='button' class='btn btn-sm btn-primary' data-bs-toggle='modal' data-bs-target='#editStaffModal".$row['user_id']."'>Edit</button>
                                        <form action='staff.php' method='post' style='display:inline; margin-bottom:0;'>
                                            <input type='hidden' name='delete' value='".urlencode($row['user_id'])."'>
                                            <button type='submit' class='btn btn-sm btn-danger' onclick=\"return confirm('Are you sure you want to deactivate this staff member?')\">Deactivate</button>
                                        </form>
                                    </td>";

                                echo "</tr>";

                                # EDIT MODAL FOR THIS STAFF MEMBER
                                $gender_full = ($row['gender'] == 'M') ? "Male" : "Female";
                                ?>
                                
                                <!-- Edit Staff Modal for user_id: <?= $row['user_id'] ?> -->
                                <div class="modal fade" id="editStaffModal<?= $row['user_id'] ?>" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog modal-lg">
                                        <div class="modal-content">
                                            <form method="POST">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Edit Staff Member</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <input type="hidden" name="edit_user_id" value="<?= $row['user_id'] ?>">

                                                    <!-- Username -->
                                                    <div class="mb-3">
                                                        <label class="form-label">Username</label>
                                                        <input type="text" class="form-control" name="edit_username" 
                                                            value="<?= htmlspecialchars($row['username'] ?? '', ENT_QUOTES) ?>">
                                                    </div>

                                                    <!-- First Name and Last Name -->
                                                    <div class="row mb-3">
                                                        <div class="col-md-6">
                                                            <label class="form-label">First Name</label>
                                                            <input type="text" class="form-control" name="edit_first_name" 
                                                                value="<?= htmlspecialchars($row['first_name'], ENT_QUOTES) ?>" required>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <label class="form-label">Last Name</label>
                                                            <input type="text" class="form-control" name="edit_last_name" 
                                                                value="<?= htmlspecialchars($row['last_name'], ENT_QUOTES) ?>" required>
                                                        </div>
                                                    </div>

                                                    <!-- Email and Role Fields -->
                                                    <div class="row mb-3">
                                                        <div class="col-md-6">
                                                            <label class="form-label">Email Address</label>
                                                            <input type="email" class="form-control" name="edit_email" 
                                                                value="<?= htmlspecialchars($row['email'], ENT_QUOTES) ?>" required>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <label class="form-label">Role</label>
                                                            <select class="form-select" name="edit_role_id" required>
                                                                <?php foreach ($roles_list as $role): ?>
                                                                    <option value="<?= $role['role_id'] ?>" <?= ($row['role_id'] == $role['role_id']) ? 'selected' : '' ?>>
                                                                        <?= htmlspecialchars($role['role_name']) ?>
                                                                    </option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                    </div>

                                                    <!-- Gender and Date of Birth -->
                                                    <div class="row mb-3">
                                                        <div class="col-md-6">
                                                            <label class="form-label">Gender</label>
                                                            <select class="form-control" name="edit_gender" required>
                                                                <option value="">Select...</option>
                                                                <option value="Male" <?= ($gender_full == "Male") ? "selected" : "" ?>>Male</option>
                                                                <option value="Female" <?= ($gender_full == "Female") ? "selected" : "" ?>>Female</option>
                                                            </select>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <label class="form-label">Date of Birth</label>
                                                            <input type="date" class="form-control" name="edit_dob" 
                                                                max="<?= date('Y-m-d') ?>" 
                                                                value="<?= htmlspecialchars($row['dob'] ?? '', ENT_QUOTES) ?>">
                                                        </div>
                                                    </div>

                                                    <!-- Password (Optional) -->
                                                    <div class="row mb-3">
                                                        <div class="col-md-6">
                                                            <label class="form-label">New Password</label>
                                                            <input type="password" class="form-control" name="edit_password">
                                                            <small class="text-muted">*leave blank to keep current</small>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <label class="form-label">Confirm Password</label>
                                                            <input type="password" class="form-control" name="edit_confirm_password">
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                    <button type="submit" name="edit_staff_member" class="btn btn-primary">Save Changes</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                <?php
                            }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

     <!-- ADD THERAPIST MODAL -->
    <div class="modal fade" id="addTherapistModal" tabindex="-1" aria-labelledby="addTherapistModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="staff.php">
                    <div class="modal-header">
                        <h5 class="modal-title" id="addTherapistModalLabel">Add Therapist</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">First Name</label>
                            <input type="text" class="form-control" name="therapist_first_name" placeholder="Enter first name" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Last Name</label>
                            <input type="text" class="form-control" name="therapist_last_name" placeholder="Enter last name" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Gender</label>
                            <select class="form-select" name="therapist_gender" required>
                                <option value="">Select gender</option>
                                <option value="Male">Male</option>
                                <option value="Female">Female</option>
                            </select>
                        </div>
                        <p style="font-size: 84%;">*Please ensure all fields are filled correctly.</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="add_therapist" class="btn btn-success">Add Therapist</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ADD EMPLOYEE MODAL -->
    <div class="modal fade" id="addEmployeeModal" tabindex="-1" aria-labelledby="addEmployeeModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
            <form method="POST" action="staff.php"> <!-- Move form tag here to wrap inputs AND submit button -->
                <div class="modal-header">
                <h5 class="modal-title" id="addEmployeeModalLabel">Add New Employee</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="email">Email</label>
                        <input type="email" class="form-control" id="email" name="email" placeholder="email@organization.com" required>
                    </div>
                    <div class="mb-3">
                        <label for="firstName" class="form-label">First Name</label>
                        <input type="text" class="form-control" id="firstName" name="first_name" placeholder="Enter first name" required>
                    </div>
                    <div class="mb-3">
                        <label for="lastName" class="form-label">Last Name</label>
                        <input type="text" class="form-control" id="lastName" name="last_name" placeholder="Enter last name" required>
                    </div>
                    <div class="mb-3">
                        <label for="role" class="form-label">Role</label>
                        <select class="form-select" id="role" name="role" required>
                        <option value="">Select role</option>
                        <option value="doctor">Doctor</option>
                        <option value="pharmacist">Pharmacist</option>
                        <option value="front_office">Front Office</option>
                        </select>
                    </div>
                    <p style="font-size: 84%">*An invitation will be sent to the employee via email.</p>
                </div>
                <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" name="invite" class="btn btn-success" style="background-color: #4a5aef !important;">Invite Employee</button>
                </div>
            </form>
            </div>
        </div>
    </div>

<!-- STAFF BREAKDOWN GRAPH SCRIPT -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const ctx = document.getElementById('staffChart').getContext('2d');
new Chart(ctx, {
    type: 'bar',
    data: {
        labels: <?php echo json_encode($roles); ?>,
        datasets: [{
            label: 'Number of Staff',
            data: <?php echo json_encode($totals); ?>,
            backgroundColor: [
                'rgba(54, 162, 235, 0.7)',
                'rgba(255, 99, 132, 0.7)',
                'rgba(75, 192, 192, 0.7)'
            ],
            borderColor: [
                'rgba(54, 162, 235, 1)',
                'rgba(255, 99, 132, 1)',
                'rgba(75, 192, 192, 1)'
            ],
            borderWidth: 1,
            barThickness: 10,
        }]
    },
    options: {
        responsive: true,
        plugins: { legend: { display: false } },
        scales: {
            y: {
                beginAtZero: true,
                ticks: { precision: 0 },
                suggestedMax: Math.max(...<?php echo json_encode($totals); ?>) * 1.2
            }
        }
    }
});
</script>


<script>
document.getElementById('staffSearch').addEventListener('keyup', function() {
    const query = this.value.toLowerCase();
    const rows = document.querySelectorAll('table tbody tr');

    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(query) ? '' : 'none';
    });
});
</script>

<!-- Submit Button Disabling/Enabling -->
<script>// Add Employee Modal Validation
document.addEventListener('DOMContentLoaded', function() {
    // Get Add Employee form elements
    const addEmployeeModal = document.getElementById('addEmployeeModal');
    const emailInput = document.getElementById('email');
    const firstNameInput = document.getElementById('firstName');
    const lastNameInput = document.getElementById('lastName');
    const roleSelect = document.getElementById('role');
    const inviteButton = addEmployeeModal.querySelector('button[name="invite"]');

    // Get Add Therapist form elements
    const addTherapistModal = document.getElementById('addTherapistModal');
    const therapistFirstName = addTherapistModal.querySelector('input[name="therapist_first_name"]');
    const therapistLastName = addTherapistModal.querySelector('input[name="therapist_last_name"]');
    const therapistGender = addTherapistModal.querySelector('select[name="therapist_gender"]');
    const addTherapistButton = addTherapistModal.querySelector('button[name="add_therapist"]');

    // Function to check if Add Employee form is valid
    function checkAddEmployeeForm() {
        const isValid = emailInput.value.trim() !== '' &&
                       firstNameInput.value.trim() !== '' &&
                       lastNameInput.value.trim() !== '' &&
                       roleSelect.value !== '';
        
        inviteButton.disabled = !isValid;
        
        if (!isValid) {
            inviteButton.style.opacity = '0.5';
            inviteButton.style.cursor = 'not-allowed';
        } else {
            inviteButton.style.opacity = '1';
            inviteButton.style.cursor = 'pointer';
        }
    }

    // Function to check if Add Therapist form is valid
    function checkAddTherapistForm() {
        const isValid = therapistFirstName.value.trim() !== '' &&
                       therapistLastName.value.trim() !== '' &&
                       therapistGender.value !== '';
        
        addTherapistButton.disabled = !isValid;
        
        if (!isValid) {
            addTherapistButton.style.opacity = '0.5';
            addTherapistButton.style.cursor = 'not-allowed';
        } else {
            addTherapistButton.style.opacity = '1';
            addTherapistButton.style.cursor = 'pointer';
        }
    }

    // Add event listeners for Add Employee form
    emailInput.addEventListener('input', checkAddEmployeeForm);
    firstNameInput.addEventListener('input', checkAddEmployeeForm);
    lastNameInput.addEventListener('input', checkAddEmployeeForm);
    roleSelect.addEventListener('change', checkAddEmployeeForm);

    // Add event listeners for Add Therapist form
    therapistFirstName.addEventListener('input', checkAddTherapistForm);
    therapistLastName.addEventListener('input', checkAddTherapistForm);
    therapistGender.addEventListener('change', checkAddTherapistForm);

    // Initialize button states when modals are opened
    addEmployeeModal.addEventListener('shown.bs.modal', function() {
        checkAddEmployeeForm();
    });

    addTherapistModal.addEventListener('shown.bs.modal', function() {
        checkAddTherapistForm();
    });

    // Reset forms when modals are closed
    addEmployeeModal.addEventListener('hidden.bs.modal', function() {
        emailInput.value = '';
        firstNameInput.value = '';
        lastNameInput.value = '';
        roleSelect.value = '';
        checkAddEmployeeForm();
    });

    addTherapistModal.addEventListener('hidden.bs.modal', function() {
        therapistFirstName.value = '';
        therapistLastName.value = '';
        therapistGender.value = '';
        checkAddTherapistForm();
    });

    // Initial check on page load
    checkAddEmployeeForm();
    checkAddTherapistForm();
});
</script>

<?php include __DIR__ . "/../password_popup.php"; ?>
<?php include '../layout/footer.php'; ?>