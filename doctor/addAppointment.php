<?php
// REGISTRATION LOGIC
$conn = new Connection();
$c = $conn->make_connection();

// Error variables for modal
$modal_err_username_msg = $modal_err_first_name_msg = $modal_err_last_name_msg = $modal_err_email_msg = "";
$modal_err_country_code_msg = $modal_err_phone_msg = $modal_err_gender_msg = $modal_err_dob_msg = "";
$modal_err_password_msg = $modal_err_confirm_password_msg = "";
$modal_err_username = $modal_err_first_name = $modal_err_last_name = $modal_err_email = false;
$modal_err_country_code = $modal_err_phone = $modal_err_gender = $modal_err_dob = false;
$modal_err_password = $modal_err_confirm_password = false;

// Pre-fill variables for modal
$modal_username = $modal_first_name = $modal_last_name = $modal_email = $modal_country_code = $modal_phone = $modal_gender = $modal_dob = "";
$modal_contact_type = "email"; // default to email
$show_modal = false;

if (isset($_POST['register_patient_btn'])) {
    $show_modal = true;
    $err = false;
    
    // Get contact type toggle
    $modal_contact_type = $_POST["modal_contact_type"] ?? "email";
    
    // Username validation
    $modal_username = trim($_POST["modal_username"] ?? "");
    if (empty($modal_username)) {
        $err = true;
        $modal_err_username = true;
        $modal_err_username_msg = "Username is required.";
    } elseif (strlen($modal_username) < 3) {
        $err = true;
        $modal_err_username = true;
        $modal_err_username_msg = "Username must be at least 3 characters long.";
    } elseif (strlen($modal_username) > 30) {
        $err = true;
        $modal_err_username = true;
        $modal_err_username_msg = "Username cannot exceed 30 characters.";
    }
    
    // First name validation
    $modal_first_name = trim($_POST["modal_first_name"] ?? "");
    if (empty($modal_first_name)) {
        $err = true;
        $modal_err_first_name = true;
        $modal_err_first_name_msg = "Please enter first name.";
    } elseif (strlen($modal_first_name) > 44) {
        $err = true;
        $modal_err_first_name = true;
        $modal_err_first_name_msg = "First name must be less than 45 characters.";
    }
    
    // Last name validation
    $modal_last_name = trim($_POST["modal_last_name"] ?? "");
    if (empty($modal_last_name)) {
        $err = true;
        $modal_err_last_name = true;
        $modal_err_last_name_msg = "Please enter last name.";
    } elseif (strlen($modal_last_name) > 44) {
        $err = true;
        $modal_err_last_name = true;
        $modal_err_last_name_msg = "Last name must be less than 45 characters.";
    }
    
    // Email / Phone validation based on toggle
    if ($modal_contact_type === "email") {
        $modal_email = trim($_POST["modal_email"] ?? "");
        if (empty($modal_email)) {
            $err = true;
            $modal_err_email = true;
            $modal_err_email_msg = "Please enter email address.";
        } elseif (!filter_var($modal_email, FILTER_VALIDATE_EMAIL)) {
            $err = true;
            $modal_err_email = true;
            $modal_err_email_msg = "Invalid email format.";
        }
    } else {
        // Country code validation
        $modal_country_code = trim($_POST["modal_country_code"] ?? "");
        if (empty($modal_country_code)) {
            $err = true;
            $modal_err_country_code = true;
            $modal_err_country_code_msg = "Please select a country code.";
        }
        
        // Phone validation
        $modal_phone = trim($_POST["modal_phone"] ?? "");
        if (empty($modal_phone)) {
            $err = true;
            $modal_err_phone = true;
            $modal_err_phone_msg = "Please enter phone number.";
        } elseif (!ctype_digit($modal_phone)) {
            $err = true;
            $modal_err_phone = true;
            $modal_err_phone_msg = "Phone number must contain only digits.";
        } elseif (strlen($modal_phone) < 7) {
            $err = true;
            $modal_err_phone = true;
            $modal_err_phone_msg = "Phone number must be at least 7 digits.";
        } elseif (strlen($modal_phone) > 20) {
            $err = true;
            $modal_err_phone = true;
            $modal_err_phone_msg = "Phone number cannot exceed 20 digits.";
        }
    }
    
    // Gender validation
    $modal_gender = trim($_POST["modal_gender"] ?? "");
    if ($modal_gender === "Select..." || empty($modal_gender)) {
        $err = true;
        $modal_err_gender = true;
        $modal_err_gender_msg = "Please select a gender.";
    }
    
    // Date of birth validation
    $modal_dob = trim($_POST["modal_dob"] ?? "");
    if (empty($modal_dob)) {
        $err = true;
        $modal_err_dob = true;
        $modal_err_dob_msg = "Please enter date of birth.";
    } else {
        $dob_date = DateTime::createFromFormat('Y-m-d', $modal_dob);
        if (!$dob_date || $dob_date->format('Y-m-d') !== $modal_dob) {
            $err = true;
            $modal_err_dob = true;
            $modal_err_dob_msg = "Invalid date format.";
        }
    }
    
    // Password validation
    $modal_password = trim($_POST["modal_password"] ?? "");
    if (empty($modal_password)) {
        $err = true;
        $modal_err_password = true;
        $modal_err_password_msg = "Please enter a password.";
    } elseif (strlen($modal_password) < 10) {
        $err = true;
        $modal_err_password = true;
        $modal_err_password_msg = "Password must be at least 10 characters.";
    } elseif (strlen($modal_password) > 30) {
        $err = true;
        $modal_err_password = true;
        $modal_err_password_msg = "Password cannot exceed 30 characters.";
    } elseif (!preg_match('/[A-Za-z]/', $modal_password)) {
        $err = true;
        $modal_err_password = true;
        $modal_err_password_msg = "Password must contain at least one letter.";
    } elseif (!preg_match('/\d/', $modal_password)) {
        $err = true;
        $modal_err_password = true;
        $modal_err_password_msg = "Password must contain at least one number.";
    } elseif (!preg_match('/[^A-Za-z0-9]/', $modal_password)) {
        $err = true;
        $modal_err_password = true;
        $modal_err_password_msg = "Password must contain at least one special character.";
    }
    
    // Confirm password validation (if you add confirm_password field)
    $modal_confirm_password = trim($_POST["modal_confirm_password"] ?? "");
    if (!empty($modal_password) && $modal_confirm_password != $modal_password) {
        $err = true;
        $modal_err_confirm_password = true;
        $modal_err_confirm_password_msg = "Passwords do not match.";
    }
    
    // Database checks and insertion
    if ($err == false) {
        // Check if username, email, or phone already exists
        $checkQuery = "SELECT * FROM users WHERE username = ? OR email = ? OR phone = ?";
        $stmt = $c->prepare($checkQuery);
        $stmt->bind_param("sss", $modal_username, $modal_email, $modal_phone);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $existing_user = $result->fetch_assoc();
            if ($existing_user['username'] === $modal_username) {
                $modal_err_username = true;
                $modal_err_username_msg = "Username already taken.";
                $err = true;
            }
            if ($existing_user['email'] === $modal_email && !empty($modal_email)) {
                $modal_err_email = true;
                $modal_err_email_msg = "Email already registered.";
                $err = true;
            }
            if ($existing_user['phone'] === $modal_phone && !empty($modal_phone)) {
                $modal_err_phone = true;
                $modal_err_phone_msg = "Phone number already registered.";
                $err = true;
            }
        } else {
            // Insert new user
            $passwordHash = password_hash($modal_password, PASSWORD_BCRYPT);
            $gender_db = ($modal_gender === "Male") ? "M" : "F";
            $role_id = 1;
            
            $stmt = $c->prepare("
                INSERT INTO users (user_id, username, first_name, last_name, country_code, phone, email, gender, dob, password, role_id, reminder)
                VALUES (DEFAULT, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL)
            ");
            $stmt->bind_param("sssssssssi", $modal_username, $modal_first_name, $modal_last_name, $modal_country_code, $modal_phone, $modal_email, $gender_db, $modal_dob, $passwordHash, $role_id);
            
            if ($stmt->execute()) {
                // Success - return JSON response
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => true,
                    'message' => 'Patient registered successfully!'
                ]);
                exit();
            } else {
                // Database error
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'message' => 'Database error: ' . $stmt->error
                ]);
                exit();
            }
        }
        $stmt->close();
    }
    
    // If we reach here, there are validation errors - return them as JSON
    if ($err == true) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'validation_errors' => true,
            'errors' => [
                'username' => ['error' => $modal_err_username, 'message' => $modal_err_username_msg],
                'first_name' => ['error' => $modal_err_first_name, 'message' => $modal_err_first_name_msg],
                'last_name' => ['error' => $modal_err_last_name, 'message' => $modal_err_last_name_msg],
                'email' => ['error' => $modal_err_email, 'message' => $modal_err_email_msg],
                'country_code' => ['error' => $modal_err_country_code, 'message' => $modal_err_country_code_msg],
                'phone' => ['error' => $modal_err_phone, 'message' => $modal_err_phone_msg],
                'gender' => ['error' => $modal_err_gender, 'message' => $modal_err_gender_msg],
                'dob' => ['error' => $modal_err_dob, 'message' => $modal_err_dob_msg],
                'password' => ['error' => $modal_err_password, 'message' => $modal_err_password_msg],
                'confirm_password' => ['error' => $modal_err_confirm_password, 'message' => $modal_err_confirm_password_msg]
            ],
            'form_values' => [
                'username' => $modal_username,
                'first_name' => $modal_first_name,
                'last_name' => $modal_last_name,
                'email' => $modal_email,
                'country_code' => $modal_country_code,
                'phone' => $modal_phone,
                'gender' => $modal_gender,
                'dob' => $modal_dob,
                'contact_type' => $modal_contact_type
            ]
        ]);
        exit();
    }
}
?>

<div class="container">
    <?php 
        // generate doctor options from connection
        $sql_counts = "
            SELECT user_id, first_name, last_name
            FROM users 
            WHERE role_id = 2
            
        ";

        $fetch_counts = $c->query($sql_counts);
    ?>



    <div class="container">
        <!-- <div class="d-flex w-100 align-items-center">
            <h2 style='border:none' class="modal-title mx-auto" id="exampleModalLabel">*patientName* Appointment Info</h2>
        </div> -->
        
        <div class="container d-flex justify-content-center">
            <ul class="d-flex nav nav-tabs mt-2 w-75">
                <li class="nav-item">
                    <a id='appointmentnav-tab' class="nav-link active" data-bs-toggle="tab" data-bs-target="#appointment-content">Today's Appointment</a>
                </li>
                <li class="nav-item">
                    <a id='appointmentnav-tab1' class="nav-link" data-bs-toggle="tab" data-bs-target="#patient-content">Patient Info</a>
                </li>
                <li class="nav-item">
                    <a id='appointmentnav-tab2' class="nav-link" data-bs-toggle="tab" data-bs-target="#treatment-content">Treatments</a>
                </li>
                <li class="nav-item">
                    <a id='appointmentnav-tab3' class="nav-link" data-bs-toggle="tab" data-bs-target="#history-content">History</a>
                </li>
                <li class="nav-item">
                    <a id='appointmentnav-tab4' class="nav-link" data-bs-toggle="tab" data-bs-target="#analytics-content">Informatics</a>
                </li>
           
            </ul>
        </div>
        
    </div>
    <!-- form info -->
    <div class="container mt-2">
        <div class="modal-body tab-content">
            <!-- popup design -->
            <div id="appointment-content" class="tab-pane fade show active">
                <div class="container d-flex justify-content-center w-75 flex-column">

                    <div>
                        <h4 class="mb-0">Appointment Info</h4>
                    </div>
                    <hr>

                    <!-- top form part -->
                    <div class="container mb-3">
                        <form id="submitAppointment" data-value="2" action="" type="post" method="post">  
                            <div class="row g-4">

                                <input type="hidden" name="checkState" value="Schedule">

                                <!-- Patient -->
                                <div class="col-md-6">
                                    <label for="patient" class="form-label fw-semibold">Patient</label>
                                    <button type="button" name="patientName" class="form-control form-control text-start patientBtn d-flex justify-content-between align-items-center" data-id="2">
                                        Patient Search
                                        <i class="bi bi-search"></i>
                                    </button>                                    

                                    
                                    <input class="patientIdHolder" type="hidden" name="patientId" data-id="2" id="actionType" value="" required>

                                </div>

                                <!-- Date -->
                                <div class="col-md-6">
                                    <label for="date" class="form-label fw-semibold">
                                        <i class="bi bi-calendar"></i> Date
                                    </label>
                                    <input type="date" id="date" name="date" class="form-control" value="<?php echo date('Y-m-d');?>">
                                </div>
                                <?php  
                                    render("../Components/patientFilterComponent.php",["groupid" => 2, "BASE_URL" => $BASE_URL])
                                ?>
                            </div>
                        </form>

                        <div class="row g-4">
                            <div data-id="2" class=' container patientFilter' style="display:none">
                                <!-- only display this when patient select is selected -->

                            </div>

                            <form id="addPatient">
                                <div class="col-md-6">
                                    <label class="addpatientclass">OR</label>
                                    <button 
                                            id="registerPatientButton"
                                            type="button"
                                            class="addpatientclass form-control btn btn-primary mt-2"
                                            data-bs-toggle="modal"
                                            data-bs-target="#registerPatientModal">
                                    New Patient +
                                    </button>

                                </div>

                            </form>
                        </div>
                            

                    </div>
                </div>


 
                    
            </div>
            <div id="patient-content" class="tab-pane fade">
                <div class="container w-75">

                    <div>
                        <h4 class="mb-0">Check-in Form</h4>
                    </div>
                    <!-- Nav Pills -->


                    <hr>

                    <form id="generalPatientInfo" class="small">
                        <div class="row gy-1 mb-1">
                            <div class="col">
                            <label class="form-label fw-semibold mb-0">Patient Name</label>
                            <input type="text" name="patientName" class="form-control form-control-sm" disabled>
                            </div>
                            <div class="col">
                            <label class="form-label fw-semibold mb-0">Date of Birth</label>
                            <input type="date" name="age" class="form-control form-control-sm" disabled>
                            </div>
                        </div>

                        <div class="row gy-1">
                            <div class="col">
                            <label class="form-label fw-semibold mb-0">Phone Number</label>
                            <input type="text" name="phonenumber" class="form-control form-control-sm" disabled>
                            </div>
                            <div class="col">
                            <label class="form-label fw-semibold mb-0">Email</label>
                            <input type="text" name="email" class="form-control form-control-sm" disabled>
                            </div>
                        </div>
                    </form>
                    <hr>

                    <h5 class="form-label d-block text-center">Choose Appointment Type</h5>
                    <form id="treatmentPrescriptionButtons">
                        <ul class="nav nav-pills mb-4 justify-content-center" id="treatment_prescription_toggle" role="tablist"> 
                            <li class="nav-item" role="presentation"> 
                                <button class="nav-link" id="therapist-tab" data-bs-toggle="pill" data-bs-target="#therapist" name='treatment' type="button" role="tab"> Treatment </button> 
                            </li> 
                            <li class="nav-item" role="presentation"> 
                                <button class="nav-link" id="prescription-tab" data-bs-toggle="pill" data-bs-target="#prescription" name='prescription' type="button" role="tab"> Prescription </button> 
                            </li> 
                        </ul>
                    </form>
                    <div class="tab-content">
                        <!-- Therapist TAB -->
                        <div class="tab-pane fade" id="therapist" role="tabpanel">
                            <div class="container">
                                <div class="">
                                    <table id="patientTreatmentPlanData" class="w-100 table table-bordered border border-2 align-middle">

                                        <thead class="table-light text-center">
                                        <tr>
                                            <th>Plan Name</th>
                                            <th>Treatment</th>
                                            <th>Remaining Appointments</th>
                                            <th>Treatment Price</th>
                                            <th>Apply</th>
                                        </tr>
                                        </thead>
                                        <tbody>

                                        </tbody>
                                    </table>
                                    <form id="tp_id"  action="" method="post" type="post">
                                        <input id="hidden_tp_id" type="hidden" name="treatment_plan_id" required>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- Prescription TAB -->
                        <div class="tab-pane fade" id="prescription" role="tabpanel">
                            <div class="container d-flex justify-content-center  flex-column">
                                <form id="patientAppointmentInfo" action="" method="post" type="post" >
                                    <!--bottom form part -------------- -->
                                    <div>
                                        <div class="row ">
                                            <!-- Blood Pressure -->
                                            <div class="col-md-6">
                                            <label for="bloodPressure" class="form-label fw-semibold">Blood Pressure</label>
                                            <!-- <input name="bloodpressure" type="text" id="bloodPressure" class="form-control" placeholder="120/80 mmHg" > -->
                                            <input type="text" 
                                                name="bloodpressure" 
                                                id="bloodPressure"
                                                class="form-control"
                                                placeholder="120/80"
                                                pattern="^\d{2,3}/\d{2,3}$"
                                                title="Enter blood pressure in format Systolic/Diastolic (e.g., 120/80)" 
                                                >
                                        </div>

                                            <!-- Weight -->
                                            <div class="col-md-6">
                                            <label for="weight" class="form-label fw-semibold">Weight</label>
                                            <input name="weight" type="number" id="weight" class="form-control" placeholder="70 kg" >
                                            </div>
                                            <br>

                                            <!-- Height -->
                                            <div class="col-md-6">
                                            <label for="height" class="form-label fw-semibold">Height</label>
                                            <input name="height" type="number" id="height" class="form-control" placeholder="170 cm" >
                                            </div>

                                            <!-- Reason for Visit -->
                                            <div class="col-md-6">
                                                <label for="reason" class="form-label fw-semibold">Reason for Visit</label>
                                                <input name="reasonForVisit" type="text" id="reason" class="form-control" placeholder="Routine check-up" >
                                            </div>
                                            <br>

                                                <!-- Symptoms -->
                                            <div class="col-md-6">
                                                <label for="symptoms" class="form-label fw-semibold">Symptoms</label>
                                                <input name="symptoms" type="text" id="symptoms" class="form-control" placeholder="Headache, fatigue">
                                            </div>
                                            <div class="col-12">
                                                <label for="notes" class="form-label fw-semibold">Allergies</label>
                                                <textarea name="allergies" id="allergies" class="form-control" rows="2" placeholder="Enter any applicable allergies"></textarea>
                                            </div>
                                                <!-- Notes / More Details -->
                                            <div class="col-12">
                                                <label for="notes" class="form-label fw-semibold">Additional Notes</label>
                                                <textarea name="notes" id="notes" class="form-control" rows="4" placeholder="Enter any extra details about the appointment..."></textarea>
                                            </div>

                                        </div>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

            </div>

            <div id="treatment-content" class= "tab-pane fade">
                <!--  -->

                <?php
                //only display for doctor, otherwise display checkout page
                if($_SESSION['role_id'] == 2){
                    render("./treatmentAssignmentPage.php",[]);
                }else{
                    render("./checkoutPage.php",[]);
                }
                ?>
            </div>
            <div id="history-content" class="tab-pane fade">
                <div class="container d-flex justify-content-center w-75 flex-column">
                    <h1>stuff</h1>
                </div>
            </div>
            <div id="analytics-content" class="tab-pane fade">
                <div class="container d-flex justify-content-center w-75 flex-column">
                    <h1>stuff</h1>
                </div>
            </div>

           <form id="impermableForm" action="" method="post">
                <input type="hidden" name="appointmentId" id="appointmentId"></input>
                <input type="hidden" name="formState" id="formState"></input>
                <input type="hidden" id="userId"></input>
                <input type="hidden" id="treatmentType"></input>
           </form>

            <div class="modal-footer d-flex justify-content-center gap-3">

                <form>
                    <button class="btn btn-outline-secondary px-4 py-2 rounded-3"
                            id="cancelFormBtn" onclick="location.reload(true);">
                        Cancel
                    </button>
                </form>

                <form id="hiddenForm" action="" method="post">
                    <button type="submit" id="addFormBtn" class="btn btn-success px-4 py-2 rounded-3">
                        Add
                    </button>
                </form>

            </div>
        </div>
    </div>

  <!-- <script src="../../public/treatment.js"></script> -->


</div>




<!-- popup container -->
<!-- Modal -->

<!--  -->
<div class="modal fade" id="editMedPrescription" tabindex="-1" aria-labelledby="editMedicationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content shadow">
            <div class="modal-header bg-primary text-white">
            <h5 class="modal-title fw-bold" id="editMedicationModalLabel">Prescribe Medication</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
            <form>
                <div class="mb-3">
                    <label for="medName"  class="form-label fw-semibold">Medication Name</label>
                    <label  id="medName"></label>
                <!-- <input type="text" class="form-control"  disabled> -->
                </div>

                <!-- <div class="mb-4">
                <label for="medDescription" class="form-label fw-semibold">Description</label>
                <textarea class="form-control" id="medDescription" rows="2" placeholder="Short description or notes"></textarea>
                </div> -->

                <!-- Sub-entry section -->
                <!-- Add stock entry -->
                <div class="mb-4">
                    <div class="card-header fw-semibold">Add Stock Entry</div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                        <table id="availibleStock" class="table table-bordered table-sm align-middle mb-0">
                            <thead class="table-light text-center">
                            <tr>
                                <th>Quantity</th>
                                <th>Sell Price</th>
                                <th>Form</th>
                                <th>Expiry Date</th>
                                <th>Quantity</th>
                                <th>Action</th>
                            </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="text-center">50</td>
                                    <td class="text-center">10</td>
                                    <td class="text-center">Tablet</td>
                                    <td class="text-center">20/4/2020</td>
                                    <td><input type="text"></td>
                                    <td class="text-center">
                                        <button class="btn btn-outline-success btn-sm">Add</button>
                                    </td>
                                </tr>

                            </tbody>
                        </table>
                        </div>
                    </div>
                </div>

                <!-- Existing stock table -->
                <div class="mb-4">
                <h6 class="fw-semibold">Total prescribed medications</h6>
                <div class="table-responsive">
                    <table id="medicineQuantities" class="table table-bordered  table-sm align-middle">
                        <thead class="table-light">
                            <tr class="text-center">
                            <th scope="col">Prescribed Amount</th>
                            <th scope="col">Stocked_id</th>
                            <th scope="col">Form</th>
                            <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                            <td class="text-center">50</td>
                            <td class="text-center">Yes</td>
                            <td class="text-center">Tablet</td>
                            <td class="text-center">
                                <button class="btn btn-outline-warning btn-sm">Edit</button>
                                <button class="btn btn-outline-danger btn-sm">Remove</button>
                            </td>
                            </tr>
                            <!-- More rows can be added dynamically -->
                        </tbody>
                        </table>
                </div>
                </div>

                <div class="text-end">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
            </div>
        </div>
    </div>
</div>

<!-- Registration Modal -->
<div class="modal fade" id="registerPatientModal" tabindex="-1" aria-labelledby="registerPatientModalLabel" aria-hidden="true" <?php echo $show_modal ? 'data-bs-show="true"' : ''; ?>>
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">

                <h5 class="modal-title" id="registerPatientModalLabel">Register New Patient</h5>
                
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form method="POST" id="registerPatientForm">
                    
                    <!-- Username and Generated Password -->
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label for="modal_username" class="form-label">Username</label>
                            <input type="text" class="form-control" id="modal_username" name="modal_username" 
                                value="<?php echo htmlspecialchars($modal_username, ENT_QUOTES); ?>">
                            <div class="text-danger small">
                                <?php if ($modal_err_username) echo $modal_err_username_msg; ?>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="modal_password" class="form-label">Generated Password</label>
                            <input type="text" class="form-control" id="modal_password" name="modal_password" readonly>
                            <small class="form-text text-muted">Password is auto-generated</small>
                        </div>
                    </div>

                    <!-- First Name and Last Name -->
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label for="modal_first_name" class="form-label">First Name</label>
                            <input type="text" class="form-control" id="modal_first_name" name="modal_first_name" 
                                value="<?php echo htmlspecialchars($modal_first_name, ENT_QUOTES); ?>">
                            <div class="text-danger small">
                                <?php if ($modal_err_first_name) echo $modal_err_first_name_msg; ?>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="modal_last_name" class="form-label">Last Name</label>
                            <input type="text" class="form-control" id="modal_last_name" name="modal_last_name" 
                                value="<?php echo htmlspecialchars($modal_last_name, ENT_QUOTES); ?>">
                            <div class="text-danger small">
                                <?php if ($modal_err_last_name) echo $modal_err_last_name_msg; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Contact Type Toggle -->
                    <div class="mb-3">
                        <label class="form-label">Contact Method</label>
                        <div class="d-flex gap-3">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" id="modal_contact_email" name="modal_contact_type" value="email" 
                                    <?php echo ($modal_contact_type === "email") ? "checked" : ""; ?> 
                                    onchange="toggleModalContactFields()">
                                <label class="form-check-label" for="modal_contact_email">Email</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" id="modal_contact_phone" name="modal_contact_type" value="phone" 
                                    <?php echo ($modal_contact_type === "phone") ? "checked" : ""; ?> 
                                    onchange="toggleModalContactFields()">
                                <label class="form-check-label" for="modal_contact_phone">Phone Number</label>
                            </div>
                        </div>
                    </div>

                    <!-- Email Field -->
                    <div class="mb-3" id="modal_email_field" style="display: <?php echo ($modal_contact_type === 'email') ? 'block' : 'none'; ?>;">
                        <label for="modal_email" class="form-label">Email Address</label>
                        <input type="email" class="form-control" id="modal_email" name="modal_email" 
                            value="<?php echo htmlspecialchars($modal_email, ENT_QUOTES); ?>">
                        <div class="text-danger small">
                            <?php if ($modal_err_email) echo $modal_err_email_msg; ?>
                        </div>
                    </div>

                    <!-- Phone Fields -->
                    <div id="modal_phone_fields" style="display: <?php echo ($modal_contact_type === 'phone') ? 'block' : 'none'; ?>;">
                        <div class="row mb-3">
                            <div class="col-md-4">
                                <label for="modal_country_code" class="form-label">Country Code</label>
                                <select class="form-control" id="modal_country_code" name="modal_country_code">
                                    <option value="">Select...</option>
                                    <option value="91" <?php if($modal_country_code=="91") echo "selected"; ?>>India (+91)</option>
                                    <option value="1" <?php if($modal_country_code=="1") echo "selected"; ?>>USA (+1)</option>
                                    <option value="213" <?php if($modal_country_code=="213") echo "selected"; ?>>Algeria (+213)</option>
                                    <option value="376" <?php if($modal_country_code=="376") echo "selected"; ?>>Andorra (+376)</option>
                                    <option value="244" <?php if($modal_country_code=="244") echo "selected"; ?>>Angola (+244)</option>
                                    <option value="1264" <?php if($modal_country_code=="1264") echo "selected"; ?>>Anguilla (+1264)</option>
                                    <option value="1268" <?php if($modal_country_code=="1268") echo "selected"; ?>>Antigua &amp; Barbuda (+1268)</option>
                                    <option value="54" <?php if($modal_country_code=="54") echo "selected"; ?>>Argentina (+54)</option>
                                    <option value="374" <?php if($modal_country_code=="374") echo "selected"; ?>>Armenia (+374)</option>
                                    <option value="297" <?php if($modal_country_code=="297") echo "selected"; ?>>Aruba (+297)</option>
                                    <option value="61" <?php if($modal_country_code=="61") echo "selected"; ?>>Australia (+61)</option>
                                    <option value="43" <?php if($modal_country_code=="43") echo "selected"; ?>>Austria (+43)</option>
                                    <option value="994" <?php if($modal_country_code=="994") echo "selected"; ?>>Azerbaijan (+994)</option>
                                    <option value="1242" <?php if($modal_country_code=="1242") echo "selected"; ?>>Bahamas (+1242)</option>
                                    <option value="973" <?php if($modal_country_code=="973") echo "selected"; ?>>Bahrain (+973)</option>
                                    <option value="880" <?php if($modal_country_code=="880") echo "selected"; ?>>Bangladesh (+880)</option>
                                    <option value="1246" <?php if($modal_country_code=="1246") echo "selected"; ?>>Barbados (+1246)</option>
                                    <option value="375" <?php if($modal_country_code=="375") echo "selected"; ?>>Belarus (+375)</option>
                                    <option value="32" <?php if($modal_country_code=="32") echo "selected"; ?>>Belgium (+32)</option>
                                    <option value="501" <?php if($modal_country_code=="501") echo "selected"; ?>>Belize (+501)</option>
                                    <option value="229" <?php if($modal_country_code=="229") echo "selected"; ?>>Benin (+229)</option>
                                    <option value="1441" <?php if($modal_country_code=="1441") echo "selected"; ?>>Bermuda (+1441)</option>
                                    <option value="975" <?php if($modal_country_code=="975") echo "selected"; ?>>Bhutan (+975)</option>
                                    <option value="591" <?php if($modal_country_code=="591") echo "selected"; ?>>Bolivia (+591)</option>
                                    <option value="387" <?php if($modal_country_code=="387") echo "selected"; ?>>Bosnia Herzegovina (+387)</option>
                                    <option value="267" <?php if($modal_country_code=="267") echo "selected"; ?>>Botswana (+267)</option>
                                    <option value="55" <?php if($modal_country_code=="55") echo "selected"; ?>>Brazil (+55)</option>
                                    <option value="673" <?php if($modal_country_code=="673") echo "selected"; ?>>Brunei (+673)</option>
                                    <option value="359" <?php if($modal_country_code=="359") echo "selected"; ?>>Bulgaria (+359)</option>
                                    <option value="226" <?php if($modal_country_code=="226") echo "selected"; ?>>Burkina Faso (+226)</option>
                                    <option value="257" <?php if($modal_country_code=="257") echo "selected"; ?>>Burundi (+257)</option>
                                    <option value="855" <?php if($modal_country_code=="855") echo "selected"; ?>>Cambodia (+855)</option>
                                    <option value="237" <?php if($modal_country_code=="237") echo "selected"; ?>>Cameroon (+237)</option>
                                    <option value="1" <?php if($modal_country_code=="1") echo "selected"; ?>>Canada (+1)</option>
                                    <option value="238" <?php if($modal_country_code=="238") echo "selected"; ?>>Cape Verde Islands (+238)</option>
                                    <option value="1345" <?php if($modal_country_code=="1345") echo "selected"; ?>>Cayman Islands (+1345)</option>
                                    <option value="236" <?php if($modal_country_code=="236") echo "selected"; ?>>Central African Republic (+236)</option>
                                    <option value="56" <?php if($modal_country_code=="56") echo "selected"; ?>>Chile (+56)</option>
                                    <option value="86" <?php if($modal_country_code=="86") echo "selected"; ?>>China (+86)</option>
                                    <option value="57" <?php if($modal_country_code=="57") echo "selected"; ?>>Colombia (+57)</option>
                                    <option value="269" <?php if($modal_country_code=="269") echo "selected"; ?>>Comoros (+269)</option>
                                    <option value="242" <?php if($modal_country_code=="242") echo "selected"; ?>>Congo (+242)</option>
                                    <option value="682" <?php if($modal_country_code=="682") echo "selected"; ?>>Cook Islands (+682)</option>
                                    <option value="506" <?php if($modal_country_code=="506") echo "selected"; ?>>Costa Rica (+506)</option>
                                    <option value="385" <?php if($modal_country_code=="385") echo "selected"; ?>>Croatia (+385)</option>
                                    <option value="53" <?php if($modal_country_code=="53") echo "selected"; ?>>Cuba (+53)</option>
                                    <option value="90392" <?php if($modal_country_code=="90392") echo "selected"; ?>>Cyprus North (+90392)</option>
                                    <option value="357" <?php if($modal_country_code=="357") echo "selected"; ?>>Cyprus South (+357)</option>
                                    <option value="42" <?php if($modal_country_code=="42") echo "selected"; ?>>Czech Republic (+42)</option>
                                    <option value="45" <?php if($modal_country_code=="45") echo "selected"; ?>>Denmark (+45)</option>
                                    <option value="253" <?php if($modal_country_code=="253") echo "selected"; ?>>Djibouti (+253)</option>
                                    <option value="1809" <?php if($modal_country_code=="1809") echo "selected"; ?>>Dominica (+1809)</option>
                                    <option value="1809" <?php if($modal_country_code=="1809") echo "selected"; ?>>Dominican Republic (+1809)</option>
                                    <option value="593" <?php if($modal_country_code=="593") echo "selected"; ?>>Ecuador (+593)</option>
                                    <option value="20" <?php if($modal_country_code=="20") echo "selected"; ?>>Egypt (+20)</option>
                                    <option value="503" <?php if($modal_country_code=="503") echo "selected"; ?>>El Salvador (+503)</option>
                                    <option value="240" <?php if($modal_country_code=="240") echo "selected"; ?>>Equatorial Guinea (+240)</option>
                                    <option value="291" <?php if($modal_country_code=="291") echo "selected"; ?>>Eritrea (+291)</option>
                                    <option value="372" <?php if($modal_country_code=="372") echo "selected"; ?>>Estonia (+372)</option>
                                    <option value="251" <?php if($modal_country_code=="251") echo "selected"; ?>>Ethiopia (+251)</option>
                                    <option value="500" <?php if($modal_country_code=="500") echo "selected"; ?>>Falkland Islands (+500)</option>
                                    <option value="298" <?php if($modal_country_code=="298") echo "selected"; ?>>Faroe Islands (+298)</option>
                                    <option value="679" <?php if($modal_country_code=="679") echo "selected"; ?>>Fiji (+679)</option>
                                    <option value="358" <?php if($modal_country_code=="358") echo "selected"; ?>>Finland (+358)</option>
                                    <option value="33" <?php if($modal_country_code=="33") echo "selected"; ?>>France (+33)</option>
                                    <option value="594" <?php if($modal_country_code=="594") echo "selected"; ?>>French Guiana (+594)</option>
                                    <option value="689" <?php if($modal_country_code=="689") echo "selected"; ?>>French Polynesia (+689)</option>
                                    <option value="241" <?php if($modal_country_code=="241") echo "selected"; ?>>Gabon (+241)</option>
                                    <option value="220" <?php if($modal_country_code=="220") echo "selected"; ?>>Gambia (+220)</option>
                                    <option value="7880" <?php if($modal_country_code=="7880") echo "selected"; ?>>Georgia (+7880)</option>
                                    <option value="49" <?php if($modal_country_code=="49") echo "selected"; ?>>Germany (+49)</option>
                                    <option value="233" <?php if($modal_country_code=="233") echo "selected"; ?>>Ghana (+233)</option>
                                    <option value="350" <?php if($modal_country_code=="350") echo "selected"; ?>>Gibraltar (+350)</option>
                                    <option value="30" <?php if($modal_country_code=="30") echo "selected"; ?>>Greece (+30)</option>
                                    <option value="299" <?php if($modal_country_code=="299") echo "selected"; ?>>Greenland (+299)</option>
                                    <option value="1473" <?php if($modal_country_code=="1473") echo "selected"; ?>>Grenada (+1473)</option>
                                    <option value="590" <?php if($modal_country_code=="590") echo "selected"; ?>>Guadeloupe (+590)</option>
                                    <option value="671" <?php if($modal_country_code=="671") echo "selected"; ?>>Guam (+671)</option>
                                    <option value="502" <?php if($modal_country_code=="502") echo "selected"; ?>>Guatemala (+502)</option>
                                    <option value="224" <?php if($modal_country_code=="224") echo "selected"; ?>>Guinea (+224)</option>
                                    <option value="245" <?php if($modal_country_code=="245") echo "selected"; ?>>Guinea - Bissau (+245)</option>
                                    <option value="592" <?php if($modal_country_code=="592") echo "selected"; ?>>Guyana (+592)</option>
                                    <option value="509" <?php if($modal_country_code=="509") echo "selected"; ?>>Haiti (+509)</option>
                                    <option value="504" <?php if($modal_country_code=="504") echo "selected"; ?>>Honduras (+504)</option>
                                    <option value="852" <?php if($modal_country_code=="852") echo "selected"; ?>>Hong Kong (+852)</option>
                                    <option value="36" <?php if($modal_country_code=="36") echo "selected"; ?>>Hungary (+36)</option>
                                    <option value="354" <?php if($modal_country_code=="354") echo "selected"; ?>>Iceland (+354)</option>
                                    <option value="62" <?php if($modal_country_code=="62") echo "selected"; ?>>Indonesia (+62)</option>
                                    <option value="98" <?php if($modal_country_code=="98") echo "selected"; ?>>Iran (+98)</option>
                                    <option value="964" <?php if($modal_country_code=="964") echo "selected"; ?>>Iraq (+964)</option>
                                    <option value="353" <?php if($modal_country_code=="353") echo "selected"; ?>>Ireland (+353)</option>
                                    <option value="972" <?php if($modal_country_code=="972") echo "selected"; ?>>Israel (+972)</option>
                                    <option value="39" <?php if($modal_country_code=="39") echo "selected"; ?>>Italy (+39)</option>
                                    <option value="1876" <?php if($modal_country_code=="1876") echo "selected"; ?>>Jamaica (+1876)</option>
                                    <option value="81" <?php if($modal_country_code=="81") echo "selected"; ?>>Japan (+81)</option>
                                    <option value="962" <?php if($modal_country_code=="962") echo "selected"; ?>>Jordan (+962)</option>
                                    <option value="7" <?php if($modal_country_code=="7") echo "selected"; ?>>Kazakhstan (+7)</option>
                                    <option value="254" <?php if($modal_country_code=="254") echo "selected"; ?>>Kenya (+254)</option>
                                    <option value="686" <?php if($modal_country_code=="686") echo "selected"; ?>>Kiribati (+686)</option>
                                    <option value="850" <?php if($modal_country_code=="850") echo "selected"; ?>>Korea North (+850)</option>
                                    <option value="82" <?php if($modal_country_code=="82") echo "selected"; ?>>Korea South (+82)</option>
                                    <option value="965" <?php if($modal_country_code=="965") echo "selected"; ?>>Kuwait (+965)</option>
                                    <option value="996" <?php if($modal_country_code=="996") echo "selected"; ?>>Kyrgyzstan (+996)</option>
                                    <option value="856" <?php if($modal_country_code=="856") echo "selected"; ?>>Laos (+856)</option>
                                    <option value="371" <?php if($modal_country_code=="371") echo "selected"; ?>>Latvia (+371)</option>
                                    <option value="961" <?php if($modal_country_code=="961") echo "selected"; ?>>Lebanon (+961)</option>
                                    <option value="266" <?php if($modal_country_code=="266") echo "selected"; ?>>Lesotho (+266)</option>
                                    <option value="231" <?php if($modal_country_code=="231") echo "selected"; ?>>Liberia (+231)</option>
                                    <option value="218" <?php if($modal_country_code=="218") echo "selected"; ?>>Libya (+218)</option>
                                    <option value="417" <?php if($modal_country_code=="417") echo "selected"; ?>>Liechtenstein (+417)</option>
                                    <option value="370" <?php if($modal_country_code=="370") echo "selected"; ?>>Lithuania (+370)</option>
                                    <option value="352" <?php if($modal_country_code=="352") echo "selected"; ?>>Luxembourg (+352)</option>
                                    <option value="853" <?php if($modal_country_code=="853") echo "selected"; ?>>Macao (+853)</option>
                                    <option value="389" <?php if($modal_country_code=="389") echo "selected"; ?>>Macedonia (+389)</option>
                                    <option value="261" <?php if($modal_country_code=="261") echo "selected"; ?>>Madagascar (+261)</option>
                                    <option value="265" <?php if($modal_country_code=="265") echo "selected"; ?>>Malawi (+265)</option>
                                    <option value="60" <?php if($modal_country_code=="60") echo "selected"; ?>>Malaysia (+60)</option>
                                    <option value="960" <?php if($modal_country_code=="960") echo "selected"; ?>>Maldives (+960)</option>
                                    <option value="223" <?php if($modal_country_code=="223") echo "selected"; ?>>Mali (+223)</option>
                                    <option value="356" <?php if($modal_country_code=="356") echo "selected"; ?>>Malta (+356)</option>
                                    <option value="692" <?php if($modal_country_code=="692") echo "selected"; ?>>Marshall Islands (+692)</option>
                                    <option value="596" <?php if($modal_country_code=="596") echo "selected"; ?>>Martinique (+596)</option>
                                    <option value="222" <?php if($modal_country_code=="222") echo "selected"; ?>>Mauritania (+222)</option>
                                    <option value="269" <?php if($modal_country_code=="269") echo "selected"; ?>>Mayotte (+269)</option>
                                    <option value="52" <?php if($modal_country_code=="52") echo "selected"; ?>>Mexico (+52)</option>
                                    <option value="691" <?php if($modal_country_code=="691") echo "selected"; ?>>Micronesia (+691)</option>
                                    <option value="373" <?php if($modal_country_code=="373") echo "selected"; ?>>Moldova (+373)</option>
                                    <option value="377" <?php if($modal_country_code=="377") echo "selected"; ?>>Monaco (+377)</option>
                                    <option value="976" <?php if($modal_country_code=="976") echo "selected"; ?>>Mongolia (+976)</option>
                                    <option value="1664" <?php if($modal_country_code=="1664") echo "selected"; ?>>Montserrat (+1664)</option>
                                    <option value="212" <?php if($modal_country_code=="212") echo "selected"; ?>>Morocco (+212)</option>
                                    <option value="258" <?php if($modal_country_code=="258") echo "selected"; ?>>Mozambique (+258)</option>
                                    <option value="95" <?php if($modal_country_code=="95") echo "selected"; ?>>Myanmar (+95)</option>
                                    <option value="264" <?php if($modal_country_code=="264") echo "selected"; ?>>Namibia (+264)</option>
                                    <option value="674" <?php if($modal_country_code=="674") echo "selected"; ?>>Nauru (+674)</option>
                                    <option value="977" <?php if($modal_country_code=="977") echo "selected"; ?>>Nepal (+977)</option>
                                    <option value="31" <?php if($modal_country_code=="31") echo "selected"; ?>>Netherlands (+31)</option>
                                    <option value="687" <?php if($modal_country_code=="687") echo "selected"; ?>>New Caledonia (+687)</option>
                                    <option value="64" <?php if($modal_country_code=="64") echo "selected"; ?>>New Zealand (+64)</option>
                                    <option value="505" <?php if($modal_country_code=="505") echo "selected"; ?>>Nicaragua (+505)</option>
                                    <option value="227" <?php if($modal_country_code=="227") echo "selected"; ?>>Niger (+227)</option>
                                    <option value="234" <?php if($modal_country_code=="234") echo "selected"; ?>>Nigeria (+234)</option>
                                    <option value="683" <?php if($modal_country_code=="683") echo "selected"; ?>>Niue (+683)</option>
                                    <option value="672" <?php if($modal_country_code=="672") echo "selected"; ?>>Norfolk Islands (+672)</option>
                                    <option value="670" <?php if($modal_country_code=="670") echo "selected"; ?>>Northern Marianas (+670)</option>
                                    <option value="47" <?php if($modal_country_code=="47") echo "selected"; ?>>Norway (+47)</option>
                                    <option value="968" <?php if($modal_country_code=="968") echo "selected"; ?>>Oman (+968)</option>
                                    <option value="680" <?php if($modal_country_code=="680") echo "selected"; ?>>Palau (+680)</option>
                                    <option value="507" <?php if($modal_country_code=="507") echo "selected"; ?>>Panama (+507)</option>
                                    <option value="675" <?php if($modal_country_code=="675") echo "selected"; ?>>Papua New Guinea (+675)</option>
                                    <option value="595" <?php if($modal_country_code=="595") echo "selected"; ?>>Paraguay (+595)</option>
                                    <option value="51" <?php if($modal_country_code=="51") echo "selected"; ?>>Peru (+51)</option>
                                    <option value="63" <?php if($modal_country_code=="63") echo "selected"; ?>>Philippines (+63)</option>
                                    <option value="48" <?php if($modal_country_code=="48") echo "selected"; ?>>Poland (+48)</option>
                                    <option value="351" <?php if($modal_country_code=="351") echo "selected"; ?>>Portugal (+351)</option>
                                    <option value="1787" <?php if($modal_country_code=="1787") echo "selected"; ?>>Puerto Rico (+1787)</option>
                                    <option value="974" <?php if($modal_country_code=="974") echo "selected"; ?>>Qatar (+974)</option>
                                    <option value="262" <?php if($modal_country_code=="262") echo "selected"; ?>>Reunion (+262)</option>
                                    <option value="40" <?php if($modal_country_code=="40") echo "selected"; ?>>Romania (+40)</option>
                                    <option value="7" <?php if($modal_country_code=="7") echo "selected"; ?>>Russia (+7)</option>
                                    <option value="250" <?php if($modal_country_code=="250") echo "selected"; ?>>Rwanda (+250)</option>
                                    <option value="378" <?php if($modal_country_code=="378") echo "selected"; ?>>San Marino (+378)</option>
                                    <option value="239" <?php if($modal_country_code=="239") echo "selected"; ?>>Sao Tome &amp; Principe (+239)</option>
                                    <option value="966" <?php if($modal_country_code=="966") echo "selected"; ?>>Saudi Arabia (+966)</option>
                                    <option value="221" <?php if($modal_country_code=="221") echo "selected"; ?>>Senegal (+221)</option>
                                    <option value="381" <?php if($modal_country_code=="381") echo "selected"; ?>>Serbia (+381)</option>
                                    <option value="248" <?php if($modal_country_code=="248") echo "selected"; ?>>Seychelles (+248)</option>
                                    <option value="232" <?php if($modal_country_code=="232") echo "selected"; ?>>Sierra Leone (+232)</option>
                                    <option value="65" <?php if($modal_country_code=="65") echo "selected"; ?>>Singapore (+65)</option>
                                    <option value="421" <?php if($modal_country_code=="421") echo "selected"; ?>>Slovak Republic (+421)</option>
                                    <option value="386" <?php if($modal_country_code=="386") echo "selected"; ?>>Slovenia (+386)</option>
                                    <option value="677" <?php if($modal_country_code=="677") echo "selected"; ?>>Solomon Islands (+677)</option>
                                    <option value="252" <?php if($modal_country_code=="252") echo "selected"; ?>>Somalia (+252)</option>
                                    <option value="27" <?php if($modal_country_code=="27") echo "selected"; ?>>South Africa (+27)</option>
                                    <option value="34" <?php if($modal_country_code=="34") echo "selected"; ?>>Spain (+34)</option>
                                    <option value="94" <?php if($modal_country_code=="94") echo "selected"; ?>>Sri Lanka (+94)</option>
                                    <option value="290" <?php if($modal_country_code=="290") echo "selected"; ?>>St. Helena (+290)</option>
                                    <option value="1869" <?php if($modal_country_code=="1869") echo "selected"; ?>>St. Kitts (+1869)</option>
                                    <option value="1758" <?php if($modal_country_code=="1758") echo "selected"; ?>>St. Lucia (+1758)</option>
                                    <option value="249" <?php if($modal_country_code=="249") echo "selected"; ?>>Sudan (+249)</option>
                                    <option value="597" <?php if($modal_country_code=="597") echo "selected"; ?>>Suriname (+597)</option>
                                    <option value="268" <?php if($modal_country_code=="268") echo "selected"; ?>>Swaziland (+268)</option>
                                    <option value="46" <?php if($modal_country_code=="46") echo "selected"; ?>>Sweden (+46)</option>
                                    <option value="41" <?php if($modal_country_code=="41") echo "selected"; ?>>Switzerland (+41)</option>
                                    <option value="963" <?php if($modal_country_code=="963") echo "selected"; ?>>Syria (+963)</option>
                                    <option value="886" <?php if($modal_country_code=="886") echo "selected"; ?>>Taiwan (+886)</option>
                                    <option value="7" <?php if($modal_country_code=="7") echo "selected"; ?>>Tajikstan (+7)</option>
                                    <option value="66" <?php if($modal_country_code=="66") echo "selected"; ?>>Thailand (+66)</option>
                                    <option value="228" <?php if($modal_country_code=="228") echo "selected"; ?>>Togo (+228)</option>
                                    <option value="676" <?php if($modal_country_code=="676") echo "selected"; ?>>Tonga (+676)</option>
                                    <option value="1868" <?php if($modal_country_code=="1868") echo "selected"; ?>>Trinidad &amp; Tobago (+1868)</option>
                                    <option value="216" <?php if($modal_country_code=="216") echo "selected"; ?>>Tunisia (+216)</option>
                                    <option value="90" <?php if($modal_country_code=="90") echo "selected"; ?>>Turkey (+90)</option>
                                    <option value="7" <?php if($modal_country_code=="7") echo "selected"; ?>>Turkmenistan (+7)</option>
                                    <option value="993" <?php if($modal_country_code=="993") echo "selected"; ?>>Turkmenistan (+993)</option>
                                    <option value="1649" <?php if($modal_country_code=="1649") echo "selected"; ?>>Turks &amp; Caicos Islands (+1649)</option>
                                    <option value="688" <?php if($modal_country_code=="688") echo "selected"; ?>>Tuvalu (+688)</option>
                                    <option value="256" <?php if($modal_country_code=="256") echo "selected"; ?>>Uganda (+256)</option>
                                    <option value="44" <?php if($modal_country_code=="44") echo "selected"; ?>>UK (+44)</option>
                                    <option value="380" <?php if($modal_country_code=="380") echo "selected"; ?>>Ukraine (+380)</option>
                                    <option value="971" <?php if($modal_country_code=="971") echo "selected"; ?>>United Arab Emirates (+971)</option>
                                    <option value="598" <?php if($modal_country_code=="598") echo "selected"; ?>>Uruguay (+598)</option>
                                    <option value="7" <?php if($modal_country_code=="7") echo "selected"; ?>>Uzbekistan (+7)</option>
                                    <option value="678" <?php if($modal_country_code=="678") echo "selected"; ?>>Vanuatu (+678)</option>
                                    <option value="379" <?php if($modal_country_code=="379") echo "selected"; ?>>Vatican City (+379)</option>
                                    <option value="58" <?php if($modal_country_code=="58") echo "selected"; ?>>Venezuela (+58)</option>
                                    <option value="84" <?php if($modal_country_code=="84") echo "selected"; ?>>Vietnam (+84)</option>
                                    <option value="1284" <?php if($modal_country_code=="1284") echo "selected"; ?>>Virgin Islands - British (+1284)</option>
                                    <option value="1340" <?php if($modal_country_code=="1340") echo "selected"; ?>>Virgin Islands - US (+1340)</option>
                                    <option value="681" <?php if($modal_country_code=="681") echo "selected"; ?>>Wallis &amp; Futuna (+681)</option>
                                    <option value="969" <?php if($modal_country_code=="969") echo "selected"; ?>>Yemen (North)(+969)</option>
                                    <option value="967" <?php if($modal_country_code=="967") echo "selected"; ?>>Yemen (South)(+967)</option>
                                    <option value="260" <?php if($modal_country_code=="260") echo "selected"; ?>>Zambia (+260)</option>
                                    <option value="263" <?php if($modal_country_code=="263") echo "selected"; ?>>Zimbabwe (+263)</option>
                                </select>
                                <div class="text-danger small">
                                    <?php if ($modal_err_country_code) echo $modal_err_country_code_msg; ?>
                                </div>
                            </div>
                            <div class="col-md-8">
                                <label for="modal_phone" class="form-label">Phone Number</label>
                                <input type="tel" class="form-control" id="modal_phone" name="modal_phone" 
                                    value="<?php echo htmlspecialchars($modal_phone, ENT_QUOTES); ?>">
                                <div class="text-danger small">
                                    <?php if ($modal_err_phone) echo $modal_err_phone_msg; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Gender and Date of Birth -->
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label for="modal_gender" class="form-label">Gender</label>
                            <select class="form-control" id="modal_gender" name="modal_gender">
                                <option>Select...</option>
                                <option <?php if($modal_gender=="Male") echo "selected"; ?>>Male</option>
                                <option <?php if($modal_gender=="Female") echo "selected"; ?>>Female</option>
                            </select>
                            <div class="text-danger small">
                                <?php if ($modal_err_gender) echo $modal_err_gender_msg; ?>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="modal_dob" class="form-label">Date of Birth</label>
                            <input type="date" class="form-control" id="modal_dob" name="modal_dob" 
                                value="<?php echo htmlspecialchars($modal_dob, ENT_QUOTES); ?>">
                            <div class="text-danger small">
                                <?php if ($modal_err_dob) echo $modal_err_dob_msg; ?>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" name="register_patient_btn" form="registerPatientForm" class="btn btn-primary">Register Patient</button>            </div>
        </div>
    </div>
</div>

<script>
// toggles email / phone field
function toggleModalContactFields() {
    const emailField = document.getElementById('modal_email_field');
    const phoneFields = document.getElementById('modal_phone_fields');
    const contactType = document.querySelector('input[name="modal_contact_type"]:checked').value;
    
    if (contactType === 'email') {
        emailField.style.display = 'block';
        phoneFields.style.display = 'none';
    } else {
        emailField.style.display = 'none';
        phoneFields.style.display = 'block';
    }
}

// Generate random 8-character password
function generatePassword() {
    const randomBytes = new Uint8Array(4);
    crypto.getRandomValues(randomBytes);
    
    // Convert to hexadecimal string
    return Array.from(randomBytes)
        .map(byte => byte.toString(16).padStart(2, '0'))
        .join('');
}

// Auto-generate password when modal opens
document.addEventListener('DOMContentLoaded', function() {
    const modal = document.getElementById('registerPatientModal');
    if (modal) {
        modal.addEventListener('show.bs.modal', function() {
            const passwordField = document.getElementById('modal_password');
            if (passwordField) {
                const newPassword = generatePassword();
                passwordField.value = newPassword;
            }
        });
    }
});

document.addEventListener('DOMContentLoaded', function() {
    const registerForm = document.getElementById('registerPatientForm');
    
    if (registerForm) {
        registerForm.addEventListener('submit', function(e) {
            e.preventDefault(); // Prevent default form submission and page reload
            
            // Clear all previous error messages
            clearErrorMessages();
            
            // Get form data
            const formData = new FormData(this);
            formData.append('register_patient_btn', '1');
            
            // Show loading state
            const submitButton = document.querySelector('button[name="register_patient_btn"]');
            const originalButtonText = submitButton.innerHTML;
            submitButton.disabled = true;
            submitButton.innerHTML = 'Registering...';
            
            // Send AJAX request to dedicated endpoint
            fetch('../src/ajax/registerPatient.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.text())
            .then(text => {
                console.log("RAW RESPONSE:", text);
                
                // Parse JSON
                try {
                    const data = JSON.parse(text);
                    console.log("PARSED DATA:", data);
                    
                    if (data.success) {
                        // Success! Close modal
                        const modal = bootstrap.Modal.getInstance(document.getElementById('registerPatientModal'));
                        if (modal) {
                            modal.hide();
                        }
                        
                        // Show success message
                        alert(data.message);
                        
                        // Switch to "Today's Appointment" tab
                        document.getElementById('appointmentnav-tab').click();
                        
                        // Reload page after a short delay to show the new patient
                        setTimeout(() => {
                            window.location.reload();
                        }, 500);
                        
                    } else if (data.validation_errors) {
                        // Validation errors exist - display them
                        console.log('Displaying validation errors:', data.errors);
                        displayValidationErrors(data.errors, data.form_values);
                        
                        // Re-enable submit button
                        submitButton.disabled = false;
                        submitButton.innerHTML = originalButtonText;
                        
                        // Keep modal open - do NOT close it
                    } else {
                        // Other error (like database error)
                        alert(data.message || 'An error occurred. Please try again.');
                        
                        // Re-enable submit button
                        submitButton.disabled = false;
                        submitButton.innerHTML = originalButtonText;
                    }
                    
                } catch (e) {
                    console.error('JSON Parse Error:', e);
                    console.error('Response text:', text);
                    alert('Invalid response from server. Check console for details.');
                    
                    // Re-enable submit button
                    submitButton.disabled = false;
                    submitButton.innerHTML = originalButtonText;
                }
            })
            .catch(error => {
                console.error('Fetch Error:', error);
                alert('An error occurred: ' + error.message);
                
                // Re-enable submit button
                submitButton.disabled = false;
                submitButton.innerHTML = originalButtonText;
            });
        });
    }
});

// Function to clear all error messages
function clearErrorMessages() {
    // Remove all error message divs
    const errorDivs = document.querySelectorAll('#registerPatientModal .text-danger.small');
    errorDivs.forEach(div => {
        div.textContent = '';
    });
    
    // Remove error styling from inputs
    const inputs = document.querySelectorAll('#registerPatientModal .form-control');
    inputs.forEach(input => {
        input.classList.remove('is-invalid');
    });
}

// Function to display validation errors
function displayValidationErrors(errors, formValues) {
    console.log('displayValidationErrors called with:', errors, formValues);
    
    // Restore form values
    if (formValues) {
        document.getElementById('modal_username').value = formValues.username || '';
        document.getElementById('modal_first_name').value = formValues.first_name || '';
        document.getElementById('modal_last_name').value = formValues.last_name || '';
        document.getElementById('modal_email').value = formValues.email || '';
        document.getElementById('modal_country_code').value = formValues.country_code || '';
        document.getElementById('modal_phone').value = formValues.phone || '';
        document.getElementById('modal_gender').value = formValues.gender || '';
        document.getElementById('modal_dob').value = formValues.dob || '';
        
        // Set contact type radio buttons
        if (formValues.contact_type === 'email') {
            document.getElementById('modal_contact_email').checked = true;
        } else {
            document.getElementById('modal_contact_phone').checked = true;
        }
        toggleModalContactFields();
    }
    
    // Display each error
    if (errors.username && errors.username.error) {
        showError('modal_username', errors.username.message);
    }
    if (errors.first_name && errors.first_name.error) {
        showError('modal_first_name', errors.first_name.message);
    }
    if (errors.last_name && errors.last_name.error) {
        showError('modal_last_name', errors.last_name.message);
    }
    if (errors.email && errors.email.error) {
        showError('modal_email', errors.email.message);
    }
    if (errors.country_code && errors.country_code.error) {
        showError('modal_country_code', errors.country_code.message);
    }
    if (errors.phone && errors.phone.error) {
        showError('modal_phone', errors.phone.message);
    }
    if (errors.gender && errors.gender.error) {
        showError('modal_gender', errors.gender.message);
    }
    if (errors.dob && errors.dob.error) {
        showError('modal_dob', errors.dob.message);
    }
    // Password errors removed - no validation needed for auto-generated password
}

// Helper function to show error for a specific field
function showError(fieldId, message) {
    console.log('showError called for:', fieldId, 'with message:', message);
    
    const field = document.getElementById(fieldId);
    if (field) {
        // Add error styling to input
        field.classList.add('is-invalid');
        
        // Find the error message div (next sibling with class text-danger)
        const errorDiv = field.parentElement.querySelector('.text-danger.small');
        if (errorDiv) {
            errorDiv.textContent = message;
            console.log('Error displayed for', fieldId);
        } else {
            console.error('Could not find error div for', fieldId);
        }
    } else {
        console.error('Could not find field with id:', fieldId);
    }
}
</script>