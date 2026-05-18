<?php
ob_start();

include "../layout/header.php";
include BASE_PATH . "/Connection.php";

$conn = new Connection();
$c = $conn->make_connection();

$patient_id = isset($_GET['patient_id']) ? intval($_GET['patient_id']) : 0;
$patient = null;
$treatmentPlans = [];
$appointments = [];
$patientFiles = [];
$appointmentsJson = '[]';
$totalPages = 0;
$currentPage = 1;
$editError = '';
$editSuccess = false;

// ==================== DATE FILTER PARAMS ====================
$dateFrom = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$dateTo   = isset($_GET['date_to'])   ? $_GET['date_to']   : '';
$filterQs = ($dateFrom ? '&date_from=' . urlencode($dateFrom) : '') .
            ($dateTo   ? '&date_to='   . urlencode($dateTo)   : '');

// ==================== HANDLE EDIT PATIENT POST ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['editPatient']) && $patient_id > 0) {
    $fields = []; $values = []; $types = "";
    $postErr = '';

    if (!empty(trim($_POST['first_name'] ?? ''))) {
        $v = trim($_POST['first_name']);
        if (strlen($v) > 44) { $postErr = 'First name too long.'; }
        else { $fields[] = "first_name = ?"; $values[] = $v; $types .= "s"; }
    }
    if (!$postErr && !empty(trim($_POST['last_name'] ?? ''))) {
        $v = trim($_POST['last_name']);
        if (strlen($v) > 44) { $postErr = 'Last name too long.'; }
        else { $fields[] = "last_name = ?"; $values[] = $v; $types .= "s"; }
    }
    if (!$postErr && !empty(trim($_POST['email'] ?? ''))) {
        $v = trim($_POST['email']);
        if (!filter_var($v, FILTER_VALIDATE_EMAIL)) { $postErr = 'Invalid email format.'; }
        else {
            $chk = $c->prepare("SELECT user_id FROM users WHERE email = ? AND user_id != ?");
            $chk->bind_param("si", $v, $patient_id); $chk->execute();
            if ($chk->get_result()->num_rows > 0) { $postErr = 'Email already registered.'; }
            else { $fields[] = "email = ?"; $values[] = $v; $types .= "s"; }
            $chk->close();
        }
    }
    if (!$postErr && !empty(trim($_POST['phone'] ?? ''))) {
        $v = trim($_POST['phone']);
        if (!ctype_digit($v) || strlen($v) < 7 || strlen($v) > 20) { $postErr = 'Phone must be 7–20 digits only.'; }
        else {
            $chk = $c->prepare("SELECT user_id FROM users WHERE phone = ? AND user_id != ?");
            $chk->bind_param("si", $v, $patient_id); $chk->execute();
            if ($chk->get_result()->num_rows > 0) { $postErr = 'Phone already registered.'; }
            else { $fields[] = "phone = ?"; $values[] = $v; $types .= "s"; }
            $chk->close();
        }
    }
    if (!$postErr && !empty($_POST['gender'] ?? '') && in_array($_POST['gender'], ['M','F'])) {
        $fields[] = "gender = ?"; $values[] = $_POST['gender']; $types .= "s";
    }
    if (!$postErr && !empty(trim($_POST['dob'] ?? ''))) {
        $v  = trim($_POST['dob']);
        $dt = DateTime::createFromFormat('Y-m-d', $v);
        if (!$dt || $dt->format('Y-m-d') !== $v || $dt > new DateTime()) { $postErr = 'Invalid date of birth.'; }
        else { $fields[] = "dob = ?"; $values[] = $v; $types .= "s"; }
    }
    $password = trim($_POST['password'] ?? '');
    $confirm  = trim($_POST['confirm_password'] ?? '');
    if (!$postErr && (!empty($password) || !empty($confirm))) {
        if (strlen($password) < 10)                   { $postErr = 'Password must be at least 10 characters.'; }
        elseif ($password !== $confirm)               { $postErr = 'Passwords do not match.'; }
        elseif (!preg_match('/[A-Za-z]/', $password)) { $postErr = 'Password must contain a letter.'; }
        elseif (!preg_match('/\d/', $password))       { $postErr = 'Password must contain a number.'; }
        elseif (!preg_match('/[^A-Za-z0-9]/', $password)) { $postErr = 'Password must contain a special character.'; }
        else { $fields[] = "password = ?"; $values[] = password_hash($password, PASSWORD_BCRYPT); $types .= "s"; }
    }

    if (!$postErr && empty($fields)) { $postErr = 'No fields were changed.'; }

    if (!$postErr) {
        $values[] = $patient_id; $types .= "i";
        $stmt = $c->prepare("UPDATE users SET " . implode(", ", $fields) . " WHERE user_id = ?");
        $stmt->bind_param($types, ...$values);
        if ($stmt->execute()) {
            $editSuccess = true;
        } else {
            $postErr = 'Database error: ' . $stmt->error;
        }
        $stmt->close();
    }

    $editError = $postErr;
}

if ($patient_id > 0) {

    // Fetch patient information
    $patientQuery = "SELECT 
                        user_id,
                        CONCAT(first_name, ' ', last_name) as full_name,
                        email, phone, gender, dob,
                        TIMESTAMPDIFF(YEAR, dob, CURDATE()) as age
                     FROM users 
                     WHERE user_id = ?";
    $stmt = $c->prepare($patientQuery);
    $stmt->bind_param("i", $patient_id);
    $stmt->execute();
    $patientResult = $stmt->get_result();
    $patient = $patientResult->fetch_assoc();
    $stmt->close();

    // Fetch latest vitals from most recent appointment
    if ($patient) {
        $vitalsQuery = "SELECT weight, height, blood_pressure
                        FROM appointments
                        WHERE user_id = ? AND (weight IS NOT NULL OR height IS NOT NULL OR blood_pressure IS NOT NULL)
                        ORDER BY date DESC
                        LIMIT 1";
        $vStmt = $c->prepare($vitalsQuery);
        $vStmt->bind_param("i", $patient_id);
        $vStmt->execute();
        $vitals = $vStmt->get_result()->fetch_assoc();
        $vStmt->close();
        if ($vitals) {
            $patient['weight']         = $vitals['weight'];
            $patient['height']         = $vitals['height'];
            $patient['blood_pressure'] = $vitals['blood_pressure'];
        }
    }

    if ($patient) {

        // ==================== TREATMENT PLANS ====================
        $planQuery = "SELECT 
                        tp.treatment_plan_id,
                        tp.treatment_plan_name,
                        tp.prescribed_appointments_amt,
                        tp.treatment_price,
                        tp.treatment_id,
                        tp.prescribed_appointment_id,
                        t.treatment_name,
                        t.treatment_description
                      FROM treatment_plan tp
                      LEFT JOIN treatments t ON tp.treatment_id = t.treatment_id
                      WHERE tp.user_id = ?
                      ORDER BY tp.treatment_plan_id DESC";

        $stmt = $c->prepare($planQuery);
        $stmt->bind_param("i", $patient_id);
        $stmt->execute();
        $planResult = $stmt->get_result();

        while ($plan = $planResult->fetch_assoc()) {
            $plan_id = $plan['treatment_plan_id'];
            $resourceQuery = "SELECT r.resource_id, r.resource_name, tpar.quantity
                              FROM tp_associated_resources tpar
                              JOIN resources r ON tpar.resource_id = r.resource_id
                              WHERE tpar.treatment_plan_id = ?";
            $resourceStmt = $c->prepare($resourceQuery);
            $resourceStmt->bind_param("i", $plan_id);
            $resourceStmt->execute();
            $resourceResult = $resourceStmt->get_result();
            $plan['resources'] = [];
            while ($resource = $resourceResult->fetch_assoc()) {
                $plan['resources'][] = $resource;
            }
            $resourceStmt->close();
            $treatmentPlans[] = $plan;
        }
        $stmt->close();

        // ==================== APPOINTMENTS ====================
        $appointmentsPerPage = 10;
        $currentPage = isset($_GET['page']) ? intval($_GET['page']) : 1;
        $offset = ($currentPage - 1) * $appointmentsPerPage;

        $aptWhere  = "WHERE a.user_id = ?";
        $aptTypes  = "i";
        $aptParams = [$patient_id];
        if ($dateFrom) { $aptWhere .= " AND DATE(a.date) >= ?"; $aptTypes .= "s"; $aptParams[] = $dateFrom; }
        if ($dateTo) { $aptWhere .= " AND a.date <= ?"; $aptTypes .= "s"; $aptParams[] = $dateTo . ' 23:59:59'; }

        $countStmt = $c->prepare("SELECT COUNT(*) as total FROM appointments a $aptWhere");
        $countStmt->bind_param($aptTypes, ...$aptParams);
        $countStmt->execute();
        $totalAppointments = $countStmt->get_result()->fetch_assoc()['total'];
        $totalPages = ceil($totalAppointments / $appointmentsPerPage);
        $countStmt->close();

        $aptFinalTypes  = $aptTypes . "ii";
        $aptFinalParams = array_merge($aptParams, [$appointmentsPerPage, $offset]);

        $appointmentsQuery = "SELECT 
            a.appointment_id, a.user_id, a.date, a.appointment_state, a.appointment_type,
            COALESCE(a.blood_pressure, 'N/A') as blood_pressure,
            COALESCE(a.weight, 'N/A') as weight,
            COALESCE(a.height, 'N/A') as height,
            COALESCE(a.reason, 'N/A') as reason,
            COALESCE(a.symptoms, 'N/A') as symptoms,
            COALESCE(a.notes, 'N/A') as notes,
            COALESCE(CONCAT(d.first_name, ' ', d.last_name), 'Not assigned') as doctor_name,
            COALESCE(CONCAT(t.first_name, ' ', t.last_name), 'Not assigned') as therapist_name,
            COALESCE(ast.status_name, 'Scheduled') as status
        FROM appointments a
        LEFT JOIN users d ON a.doctor_id = d.user_id
        LEFT JOIN therapists t ON a.therapist_id = t.therapist_id
        LEFT JOIN appointment_statuses ast ON a.appointment_state = ast.status_id
        $aptWhere
        ORDER BY a.date DESC
        LIMIT ? OFFSET ?";

        $stmt = $c->prepare($appointmentsQuery);
        $stmt->bind_param($aptFinalTypes, ...$aptFinalParams);
        $stmt->execute();
        $appointmentsResult = $stmt->get_result();

        while ($apt = $appointmentsResult->fetch_assoc()) {
            $apt_id = (int) $apt['appointment_id'];
            $apt_type = $apt['appointment_type'];
            $apt['prescribed_medications'] = [];
            $apt['purchased_medications'] = [];
            $apt['prescribed_treatments'] = [];
            $apt['treatment_applied'] = null;
            $apt['treatment_payment_type'] = null;
            $apt['treatment_total'] = 0;
            $apt['treatment_resources'] = [];

            if ($apt_type === 'prescription') {
                $prescStmt = $c->prepare("SELECT r.resource_name, ph.quantity, ph.amount_per_day, ph.day_amount
                              FROM prescription_history ph
                              JOIN resources r ON ph.resource_id = r.resource_id
                              WHERE ph.appointment_id = ?");
                $prescStmt->bind_param("i", $apt_id);
                $prescStmt->execute();
                $prescResult = $prescStmt->get_result();
                while ($presc = $prescResult->fetch_assoc()) {
                    $apt['prescribed_medications'][] = $presc;
                }
                $prescStmt->close();

                $purchStmt = $c->prepare("SELECT r.resource_name, ru.quantity, ru.amount_paid, ru.payment_type
                              FROM resources_used ru
                              JOIN resources_purchased rp ON ru.inventory_entry_id = rp.inventory_entry_id
                              JOIN resources r ON rp.resource_id = r.resource_id
                              WHERE ru.appointment_id = ? AND ru.usage_type = 'dispensed'");
                $purchStmt->bind_param("i", $apt_id);
                $purchStmt->execute();
                $purchResult = $purchStmt->get_result();
                while ($purch = $purchResult->fetch_assoc()) {
                    $apt['purchased_medications'][] = $purch;
                }
                $purchStmt->close();

                $treatStmt = $c->prepare("SELECT tp.treatment_plan_name, tp.treatment_price, tp.treatment_plan_id,
                    t.treatment_name, t.treatment_description,
                    r.resource_name, tpar.quantity
                    FROM treatment_plan tp
                    JOIN treatments t ON tp.treatment_id = t.treatment_id
                    LEFT JOIN tp_associated_resources tpar ON tp.treatment_plan_id = tpar.treatment_plan_id
                    LEFT JOIN resources r ON tpar.resource_id = r.resource_id
                    WHERE tp.prescribed_appointment_id = ?");
                $treatStmt->bind_param("i", $apt_id);
                $treatStmt->execute();
                $treatResult = $treatStmt->get_result();
                $treatments = [];
                while ($treat = $treatResult->fetch_assoc()) {
                    $planId = $treat['treatment_plan_id'];
                    if (!isset($treatments[$planId])) {
                        $treatments[$planId] = [
                            'name'        => $treat['treatment_plan_name'] ?: $treat['treatment_name'],
                            'price'       => $treat['treatment_price'],
                            'resources'   => []
                        ];
                    }
                    if ($treat['resource_name']) {
                        $treatments[$planId]['resources'][] = [
                            'name'     => $treat['resource_name'],
                            'quantity' => $treat['quantity']
                        ];
                    }
                }
                $apt['prescribed_treatments'] = array_values($treatments);
                $treatStmt->close();

            } else if ($apt_type === 'treatment') {
                $treatAppStmt = $c->prepare("SELECT tp.treatment_plan_name, tr.treatment_name, th.treatment_price, th.payment_type
                    FROM treatment_history th
                    JOIN treatment_plan tp ON th.treatment_plan_id = tp.treatment_plan_id
                    JOIN treatments tr ON tp.treatment_id = tr.treatment_id
                    WHERE th.appointment_id = ?");
                $treatAppStmt->bind_param("i", $apt_id);
                $treatAppStmt->execute();
                $treatAppResult = $treatAppStmt->get_result();
                if ($treatApp = $treatAppResult->fetch_assoc()) {
                    $apt['treatment_applied'] = $treatApp['treatment_plan_name'] ?: $treatApp['treatment_name'];
                    $apt['treatment_total'] = $treatApp['treatment_price'];
                    $apt['treatment_payment_type'] = $treatApp['payment_type'];
                }
                $treatAppStmt->close();

                $treatResStmt = $c->prepare("SELECT r.resource_name, tprh.quantity
                               FROM treatment_history th
                               JOIN tp_associated_resources_history tprh ON th.history_id = tprh.history_id
                               JOIN resources r ON tprh.resource_id = r.resource_id
                               WHERE th.appointment_id = ?");
                $treatResStmt->bind_param("i", $apt_id);
                $treatResStmt->execute();
                $treatResResult = $treatResStmt->get_result();
                while ($tr = $treatResResult->fetch_assoc()) {
                    $apt['treatment_resources'][] = ['name' => $tr['resource_name'], 'quantity' => $tr['quantity']];
                }
                $treatResStmt->close();
            }

            $apt['pricing_adjustments'] = [];
            $adjStmt = $c->prepare("SELECT adjustment_type, amount, payment_type FROM appointment_pricing_adjustments WHERE appointment_id = ?");
            $adjStmt->bind_param("i", $apt_id);
            $adjStmt->execute();
            $adjResult = $adjStmt->get_result();
            while ($adj = $adjResult->fetch_assoc()) {
                $apt['pricing_adjustments'][] = $adj;
            }
            $adjStmt->close();

            $appointments[] = $apt;
        }
        $stmt->close();

        $appointmentsJson = json_encode(array_map(function($apt) {
            return [
                'appointmentId'         => $apt['appointment_id'],
                'userId'                => $apt['user_id'],
                'date'                  => $apt['date'],
                'appointmentType'       => $apt['appointment_type'],
                'status'                => $apt['status'],
                'doctor'                => $apt['doctor_name'],
                'therapist'             => $apt['therapist_name'],
                'patientName'           => $apt['patient_name'] ?? '',
                'bloodPressure'         => $apt['blood_pressure'],
                'weight'                => $apt['weight'],
                'height'                => $apt['height'],
                'reason'                => $apt['reason'],
                'symptoms'              => $apt['symptoms'],
                'notes'                 => $apt['notes'],
                'prescribedMedications' => $apt['prescribed_medications'],
                'purchasedMedications'  => $apt['purchased_medications'],
                'prescribedTreatments'  => $apt['prescribed_treatments'],
                'treatmentApplied'      => $apt['treatment_applied'],
                'treatmentTotal'        => $apt['treatment_total'],
                'treatmentPaymentType'  => $apt['treatment_payment_type'],
                'treatmentResources'    => $apt['treatment_resources'],
                'pricingAdjustments'    => $apt['pricing_adjustments'],
            ];
        }, $appointments));

        // ==================== UPLOADED FILES ====================
        $filesQuery = "SELECT file_id, file_title, original_filename, file_path, file_size, mime_type, upload_date
                       FROM patient_files
                       WHERE patient_id = ?
                       ORDER BY upload_date DESC";
        $stmt = $c->prepare($filesQuery);
        $stmt->bind_param("i", $patient_id);
        $stmt->execute();
        $filesResult = $stmt->get_result();
        while ($file = $filesResult->fetch_assoc()) {
            $patientFiles[] = $file;
        }
        $stmt->close();
    }
}

// ==================== HANDLE DELETE APPOINTMENT ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['deleteAppointment']) && $patient_id > 0) {
    $del_apt_id  = intval($_POST['appointment_id']);
    $currentPage = isset($_GET['page']) ? intval($_GET['page']) : 1;
    $redirectQs  = '?patient_id=' . $patient_id
                 . ($dateFrom ? '&date_from=' . urlencode($dateFrom) : '')
                 . ($dateTo   ? '&date_to='   . urlencode($dateTo)   : '')
                 . '&page=' . $currentPage;
    $deleteError   = '';
    $deleteSuccess = false;

    if ($del_apt_id > 0) {
        $chk = $c->prepare("
            SELECT COUNT(*) AS cnt
            FROM treatment_plan tp
            JOIN treatment_history th ON tp.treatment_plan_id = th.treatment_plan_id
            WHERE tp.prescribed_appointment_id = ?
        ");
        $chk->bind_param("i", $del_apt_id);
        $chk->execute();
        $hasTreatmentHistory = (int) $chk->get_result()->fetch_assoc()['cnt'];
        $chk->close();

        if ($hasTreatmentHistory > 0) {
            $deleteError = 'This appointment cannot be deleted because it contains a treatment plan that has applied treatment sessions. Delete those treatment appointments first before attempting to delete this appointment.';
        } else {
            $c->begin_transaction();
            try {
                $stmt = $c->prepare("DELETE tprh FROM tp_associated_resources_history tprh JOIN treatment_history th ON tprh.history_id = th.history_id WHERE th.appointment_id = ?");
                $stmt->bind_param("i", $del_apt_id); $stmt->execute(); $stmt->close();

                $stmt = $c->prepare("DELETE FROM treatment_history WHERE appointment_id = ?");
                $stmt->bind_param("i", $del_apt_id); $stmt->execute(); $stmt->close();

                $stmt = $c->prepare("UPDATE treatment_plan SET prescribed_appointment_id = NULL WHERE prescribed_appointment_id = ?");
                $stmt->bind_param("i", $del_apt_id); $stmt->execute(); $stmt->close();

                $stmt = $c->prepare("DELETE FROM prescription_history WHERE appointment_id = ?");
                $stmt->bind_param("i", $del_apt_id); $stmt->execute(); $stmt->close();

                $stmt = $c->prepare("DELETE FROM resources_used WHERE appointment_id = ?");
                $stmt->bind_param("i", $del_apt_id); $stmt->execute(); $stmt->close();

                $stmt = $c->prepare("DELETE FROM appointment_pricing_adjustments WHERE appointment_id = ?");
                $stmt->bind_param("i", $del_apt_id); $stmt->execute(); $stmt->close();

                $stmt = $c->prepare("DELETE FROM appointments WHERE appointment_id = ?");
                $stmt->bind_param("i", $del_apt_id); $stmt->execute(); $stmt->close();

                $c->commit();
                $deleteSuccess = true;
            } catch (Exception $e) {
                $c->rollback();
                $deleteError = 'A database error occurred. No records were deleted.';
            }
        }
    }

    if ($deleteSuccess) {
        $_SESSION['deleteSuccess'] = true;
    } else {
        $_SESSION['deleteError'] = $deleteError;
    }
    ob_end_clean();
    header('Location: ' . $redirectQs . '#appointments');
    exit;
}

function render($file, $vars = []) {
    extract($vars);
    include $file;
}
?>

<style>
    .patient-header {
        padding: 30px;
        border-radius: 8px;
        margin-bottom: 30px;
    }
    
    .patient-name {
        font-size: 32px;
        font-weight: 700;
        margin-bottom: 10px;
    }
    
    .patient-info {
        font-size: 14px;
        opacity: 0.9;
    }
    
    .patient-info span {
        margin-right: 20px;
    }
    
    .nav-tabs .nav-link {
        color: #666;
        font-weight: 500;
        padding: 12px 24px;
        border: none;
        border-bottom: 3px solid transparent;
        transition: all 0.3s;
    }
    
    .nav-tabs .nav-link:hover {
        border-color: #667eea;
        color: #667eea;
    }
    
    .nav-tabs .nav-link.active {
        color: #667eea;
        background: transparent;
        border-color: #667eea;
        font-weight: 600;
    }
    
    .tab-content {
        padding: 15px 0;  /* was 30px 0 */
    }


    
    .treatment-plan-card {
        background: white;
        border: 1px solid #e0e0e0;
        border-left: 4px solid #667eea;
        border-radius: 6px;
        padding: 20px;
        margin-bottom: 20px;
        transition: all 0.3s;
    }
    
    .treatment-plan-card:hover {
        box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        transform: translateX(5px);
    }
    
    .treatment-header {
        display: flex;
        justify-content: space-between;
        align-items: start;
        margin-bottom: 15px;
        padding-bottom: 15px;
        border-bottom: 2px solid #f0f0f0;
    }
    
    .treatment-title {
        font-size: 20px;
        font-weight: 600;
        color: #333;
        margin-bottom: 5px;
    }
    
    .treatment-price {
        background: #667eea;
        color: white;
        padding: 8px 16px;
        border-radius: 20px;
        font-weight: 600;
        font-size: 16px;
    }
    
    .treatment-description {
        color: #666;
        line-height: 1.6;
        margin-bottom: 15px;
    }
    
    .resources-section {
        background: #f8f9fa;
        padding: 15px;
        border-radius: 4px;
        margin-top: 15px;
    }
    
    .resources-title {
        font-weight: 600;
        color: #333;
        margin-bottom: 10px;
        font-size: 14px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    
    .resource-item {
        background: white;
        padding: 10px 15px;
        border-radius: 4px;
        margin-bottom: 8px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        border-left: 3px solid #764ba2;
    }
    
    .resource-name { font-weight: 500; color: #333; }
    
    .resource-quantity {
        background: #e3f2fd;
        color: #1976d2;
        padding: 4px 12px;
        border-radius: 12px;
        font-size: 13px;
        font-weight: 600;
    }
    
    .no-resources {
        color: #999;
        font-style: italic;
        text-align: center;
        padding: 20px;
    }
    
    .appointment-card {
        background: white;
        border: 1px solid #e0e0e0;
        border-radius: 6px;
        padding: 20px;
        margin-bottom: 15px;
        transition: all 0.2s;
    }
    
    .appointment-card:hover {
        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        cursor: pointer;
    }
    
    .appointment-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 15px;
        padding-bottom: 15px;
        border-bottom: 2px solid #f0f0f0;
    }
    
    .appointment-date {
        font-size: 18px;
        font-weight: 600;
        color: #333;
    }
    
    .appointment-badges { display: flex; gap: 8px; }
    
    .apt-type-badge {
        display: inline-block;
        padding: 6px 12px;
        border-radius: 4px;
        font-size: 12px;
        font-weight: 600;
    }
    
    .apt-type-prescription { background: #e3f2fd; color: #1976d2; }
    .apt-type-treatment    { background: #f3e5f5; color: #7b1fa2; }
    
    .status-badge {
        display: inline-block;
        padding: 6px 12px;
        border-radius: 4px;
        font-size: 12px;
        font-weight: 500;
    }
    
    .status-scheduled    { background: #e3f2fd; color: #1976d2; }
    .status-checked-in   { background: #fff3e0; color: #f57c00; }
    .status-prescribed   { background: #f3e5f5; color: #7b1fa2; }
    .status-checked-out  { background: #e8f5e9; color: #388e3c; }
    .status-canceled     { background: #ffebee; color: #c62828; }
    
    .appointment-details { color: #666; font-size: 14px; line-height: 1.8; }
    
    .detail-row {
        display: flex;
        gap: 30px;
        margin-bottom: 8px;
        flex-wrap: wrap;
    }
    
    .detail-label { font-weight: 600; color: #555; }
    
    .detail-section {
        margin-top: 15px;
        padding-top: 15px;
        border-top: 1px solid #eee;
    }
    
    .section-title {
        font-weight: 700;
        color: #333;
        font-size: 14px;
        margin-bottom: 10px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    
    .medication-item, .treatment-item {
        background: #f8f9fa;
        padding: 10px 15px;
        margin: 6px 0;
        border-radius: 4px;
        border-left: 3px solid #667eea;
    }
    
    .price-section {
        margin-top: 15px;
        padding: 15px;
        background: #f0f7ff;
        border-radius: 4px;
        border: 1px solid #b3d9ff;
    }
    
    .price-row { display: flex; justify-content: space-between; margin: 6px 0; }
    
    .price-total {
        font-weight: 700;
        font-size: 16px;
        padding-top: 10px;
        margin-top: 10px;
        border-top: 2px solid #667eea;
    }
    
    .pagination-container { display: flex; justify-content: center; margin-top: 30px; }

    .pagination {
        --bs-pagination-color:                #667eea;
        --bs-pagination-hover-color:          #fff;
        --bs-pagination-hover-bg:             #667eea;
        --bs-pagination-hover-border-color:   #667eea;
        --bs-pagination-active-color:         #fff;
        --bs-pagination-active-bg:            #667eea;
        --bs-pagination-active-border-color:  #667eea;
        --bs-pagination-focus-color:          #667eea;
        --bs-pagination-focus-box-shadow:     0 0 0 .25rem rgba(102,126,234,.25);
        --bs-pagination-disabled-color:       #ccc;
    }

    .page-item.page-arrow .page-link          { background-color: #6c757d; border-color: #7b8287; color: #fff; }
    .page-item.page-arrow .page-link:hover    { background-color: #5c636a; border-color: #7b8287; color: #fff; }
    .page-item.page-arrow.disabled .page-link { background-color: #adb5bd; border-color: #adb5bd; color: #fff; pointer-events: none; }
    
    .empty-state { text-align: center; padding: 60px 20px; color: #999; }
    .empty-state-text { font-size: 18px; margin-bottom: 10px; }
    .empty-state-subtext { font-size: 14px; }
    
    .files-toolbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 12px;
        gap: 15px;
        flex-wrap: wrap;
    }

    .files-search {
        flex: 1;
        min-width: 200px;
        max-width: 400px;
        padding: 9px 14px;
        border: 1px solid #ddd;
        border-radius: 6px;
        font-size: 14px;
        outline: none;
        transition: border-color 0.2s;
    }

    .files-search:focus {
        border-color: #667eea;
        box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.15);
    }

    .files-count { font-size: 14px; color: #888; white-space: nowrap; }

    .file-row {
        padding: 10px 14px;   
        margin-bottom: 6px;  
        background: white;
        border: 1px solid #e8e8e8;
        border-radius: 8px;
        display: flex;
        align-items: center;
        gap: 10px;
        transition: box-shadow 0.2s, border-color 0.2s;
    }

    .file-row:hover { box-shadow: 0 3px 10px rgba(0,0,0,0.08); border-color: #c0c8f5; }
    .file-row.hidden { display: none !important; }
    .tab-pane:not(.active) {
        display: none !important;
    }
    .file-type-icon {
        width: 44px;
        height: 44px;
        border-radius: 6px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 0.5px;
        flex-shrink: 0;
    }

    .file-type-pdf   { background: #ffeaea; color: #d32f2f; }
    .file-type-image { background: #e8f5e9; color: #388e3c; }
    .file-type-word  { background: #e3f2fd; color: #1565c0; }
    .file-type-excel { background: #e8f5e9; color: #2e7d32; }
    .file-type-text  { background: #fff8e1; color: #f57f17; }
    .file-type-other { background: #f3e5f5; color: #6a1b9a; }

    .file-meta-col { flex: 1; min-width: 0; }

    .file-row-title {
        font-weight: 600;
        color: #222;
        font-size: 15px;
        margin-bottom: 3px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .file-row-meta {
        font-size: 12px;
        color: #999;
        display: flex;
        gap: 6px;
        flex-wrap: wrap;
        align-items: center;
    }

    .file-row-meta span { display: flex; align-items: center; }
    .file-row-meta span + span::before { content: '·'; margin-right: 6px; color: #ccc; }

    .files-download-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 8px 18px;
        background: #198754;
        color: white;
        text-decoration: none;
        border-radius: 6px;
        font-size: 13px;
        font-weight: 600;
        white-space: nowrap;
        transition: background 0.2s, transform 0.1s;
        flex-shrink: 0;
    }

    .files-empty { text-align: center; padding: 70px 20px; color: #aaa; }

    .files-no-results {
        display: none;
        text-align: center;
        padding: 40px;
        color: #aaa;
    }

    .patientSearchComponent .card-header.bg-primary { background-color: #667eea !important; }
    .patientSearchComponent .btn-primary,
    .patientSearchComponent .btn-primary:hover { background-color: #667eea !important; border-color: #667eea !important; }
    .patientSearchComponent .btn-outline-secondary { border-color: #667eea !important; color: #667eea !important; }

    .search-close-bar {
        display: none;
        justify-content: flex-end;
        margin-bottom: 8px;
    }

    .search-close-bar.visible { display: flex; }

    .patient-meta-grid {
        display: flex;
        flex-wrap: wrap;
        gap: 10px 24px;
        margin-top: 16px;
        padding-top: 16px;
        border-top: 1px solid rgba(255,255,255,0.2);
    }

    .patient-meta-item {
        display: flex;
        flex-direction: column;
        min-width: 80px;
    }

    .patient-meta-label {
        font-size: 11px;
        text-transform: uppercase;
        letter-spacing: 0.6px;
        opacity: 0.65;
        margin-bottom: 2px;
    }

    .patient-meta-value {
        font-size: 14px;
        font-weight: 600;
    }

    .apt-date-input {
        max-width: 160px;
    }
    
    #changePatientBtn:hover {
        background-color: #253ab2 !important;
        border-color: #253ab2 !important;
    }
</style>

<div class="container mt-4 mb-5">
    <!-- Appointment Deletion Feedback -->
    <?php if (!empty($_SESSION['deleteError'])): ?>
        <div class="alert alert-danger d-flex justify-content-between align-items-start mt-2" role="alert">
            <span><?php echo htmlspecialchars($_SESSION['deleteError']); ?></span>
            <button type="button" class="btn-close ms-3 mt-1" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['deleteError']); ?>
    <?php elseif (!empty($_SESSION['deleteSuccess'])): ?>
        <div class="alert alert-success d-flex justify-content-between align-items-start mt-2" role="alert">
            <span>Appointment deleted successfully.</span>
            <button type="button" class="btn-close ms-3 mt-1" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['deleteSuccess']); ?>
    <?php endif; ?>

    <!-- Patient Search Component -->
    <input type="hidden" id="patientSearchFlag">
    <form onsubmit="return false;">
        <?php render('../Components/patientFilterComponent.php', 
        ['patientSearch' => 1,
        'showCloseBtn'  => $patient_id > 0,
        'compact' => true,
        'groupid' => 9,
        ]); ?>
        <script>
            document.getElementById('searchContainer').style.display = '<?php echo $patient_id > 0 ? "none" : "block"; ?>';
        </script>
    </form>

    <?php if ($patient): ?>

    <!-- Patient Header -->
    <div class="patient-header">
        <div class="d-flex justify-content-between align-items-start">
            <div class="patient-name mb-1"><?php echo htmlspecialchars($patient['full_name']); ?></div>
            <button onclick="document.getElementById('searchContainer').style.display='block';
                             document.getElementById('searchCloseBar').classList.add('visible');
                             this.style.display='none';"
                    id="changePatientBtn"
                    class="btn btn-sm btn-primary fw-semibold flex-shrink-0 mt-3"
                    style="border-radius: 4px !important;">
                Change Patient
            </button>
        </div>

        <!-- Contact row -->
        <div class="patient-info">
            <span>ID: #<?php echo $patient['user_id']; ?></span>
            <span>Email: <?php echo htmlspecialchars($patient['email']); ?></span>
            <?php if ($patient['phone']): ?>
                <span>Phone: <?php echo htmlspecialchars($patient['phone']); ?></span>
            <?php endif; ?>
        </div>

        <!-- Metadata grid -->
        <div class="patient-meta-grid">
            <?php if (!empty($patient['dob'])): ?>
            <div class="patient-meta-item">
                <span class="patient-meta-label">Date of Birth</span>
                <span class="patient-meta-value"><?php echo date('M j, Y', strtotime($patient['dob'])); ?></span>
            </div>
            <div class="patient-meta-item">
                <span class="patient-meta-label">Age</span>
                <span class="patient-meta-value"><?php echo $patient['age']; ?> yrs</span>
            </div>
            <?php endif; ?>
            <?php if (!empty($patient['gender'])): ?>
            <div class="patient-meta-item">
                <span class="patient-meta-label">Gender</span>
                <span class="patient-meta-value"><?php echo htmlspecialchars(ucfirst($patient['gender'])); ?></span>
            </div>
            <?php endif; ?>
            <?php if (!empty($patient['blood_type'])): ?>
            <div class="patient-meta-item">
                <span class="patient-meta-label">Blood Type</span>
                <span class="patient-meta-value"><?php echo htmlspecialchars($patient['blood_type']); ?></span>
            </div>
            <?php endif; ?>
            <?php if (!empty($patient['height'])): ?>
            <div class="patient-meta-item">
                <span class="patient-meta-label">Height</span>
                <span class="patient-meta-value"><?php echo htmlspecialchars($patient['height']); ?> cm</span>
            </div>
            <?php endif; ?>
            <?php if (!empty($patient['weight'])): ?>
            <div class="patient-meta-item">
                <span class="patient-meta-label">Last Weight</span>
                <span class="patient-meta-value"><?php echo htmlspecialchars($patient['weight']); ?> kg</span>
            </div>
            <?php endif; ?>
            <?php if (!empty($patient['blood_pressure'])): ?>
            <div class="patient-meta-item">
                <span class="patient-meta-label">Last BP</span>
                <span class="patient-meta-value"><?php echo htmlspecialchars($patient['blood_pressure']); ?></span>
            </div>
            <?php endif; ?>
            <div class="ms-auto align-self-end">
                <button class="btn btn-sm btn-outline-secondary fw-semibold"
                        data-bs-toggle="modal" data-bs-target="#editPatientModal">
                    Edit Patient Account Info
                </button>
            </div>
        </div>
    </div>

    <!-- Edit Patient Modal -->
    <div id="editPatientModal" class="modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">

            <!-- Modal Header -->
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Edit Patient Information</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <!-- Modal Body -->
            <form method="POST" action="?patient_id=<?php echo $patient_id; ?>">
                <div class="modal-body" style="overflow-y: auto; max-height: 65vh;">
                <?php if ($editSuccess): ?>
                    <div class="alert alert-success">Patient updated successfully!</div>
                <?php elseif ($editError): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($editError); ?></div>
                <?php endif; ?>
                <input type="hidden" name="editPatient" value="1">
                <p class="text-muted small mb-3">Leave fields blank to keep current values.</p>

                <!-- Name -->
                <div class="row mb-3">
                    <div class="col-md-6">
                        <label class="form-label small">First Name</label>
                        <input type="text" class="form-control form-control-sm" name="first_name"
                               placeholder="<?php echo htmlspecialchars($patient['full_name'] ? explode(' ', $patient['full_name'])[0] : '', ENT_QUOTES); ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Last Name</label>
                        <input type="text" class="form-control form-control-sm" name="last_name"
                               placeholder="<?php $parts = explode(' ', $patient['full_name'], 2); echo htmlspecialchars($parts[1] ?? '', ENT_QUOTES); ?>">
                    </div>
                </div>

                <!-- Email & Phone -->
                <div class="mb-3">
                    <label class="form-label small">Email</label>
                    <input type="email" class="form-control form-control-sm" name="email"
                           placeholder="<?php echo htmlspecialchars($patient['email'] ?? '', ENT_QUOTES); ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label small">Phone</label>
                    <input type="tel" class="form-control form-control-sm" name="phone"
                           placeholder="<?php echo htmlspecialchars($patient['phone'] ?? '', ENT_QUOTES); ?>">
                </div>

                <!-- Gender & DOB -->
                <div class="row mb-3">
                    <div class="col-md-6">
                        <label class="form-label small">Gender</label>
                        <select class="form-select form-select-sm" name="gender">
                            <option value="">— keep current —</option>
                            <option value="M" <?php echo ($patient['gender'] === 'M') ? 'selected' : ''; ?>>Male</option>
                            <option value="F" <?php echo ($patient['gender'] === 'F') ? 'selected' : ''; ?>>Female</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Date of Birth</label>
                        <input type="date" class="form-control form-control-sm" name="dob"
                               max="<?php echo date('Y-m-d'); ?>"
                               value="<?php echo htmlspecialchars($patient['dob'] ?? '', ENT_QUOTES); ?>">
                    </div>
                </div>

                <!-- Password -->
                <div class="row mb-1">
                    <div class="col-md-6">
                        <label class="form-label small">New Password</label>
                        <input type="password" class="form-control form-control-sm" name="password" placeholder="Leave blank to keep current">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Confirm Password</label>
                        <input type="password" class="form-control form-control-sm" name="confirm_password" placeholder="Confirm new password">
                    </div>
                </div>
                </div>

                <!-- Modal Footer -->
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary fw-semibold">Save Changes</button>
                </div>
            </form>
            </div>
        </div>
    </div>

    <script>
    <?php if ($editError || $editSuccess): ?>
    document.addEventListener('DOMContentLoaded', function() {
        new bootstrap.Modal(document.getElementById('editPatientModal')).show();
    });
    <?php endif; ?>
    </script>
    
    <!-- Navigation Tabs -->
    <ul class="nav nav-tabs" id="patientTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="treatment-plans-tab" data-bs-toggle="tab" 
                    data-bs-target="#treatment-plans" type="button" role="tab">
                Treatment Plans
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="appointments-tab" data-bs-toggle="tab" 
                    data-bs-target="#appointments" type="button" role="tab">
                Appointments
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="files-tab" data-bs-toggle="tab" 
                    data-bs-target="#files" type="button" role="tab">
                Uploaded Files
            </button>
        </li>
    </ul>
    
    <div class="tab-content" id="patientTabsContent">
        
        <!-- Treatment Plans Tab -->
        <div class="tab-pane fade show active" id="treatment-plans" role="tabpanel">
            <?php 
                render("../Components/treatment_plan_component.php",[]);
            ?>
        </div>
        
        <!-- Appointments Tab -->
        <div class="tab-pane fade" id="appointments" role="tabpanel">

            <!-- Date Filter Bar -->
            <div class="d-flex align-items-center gap-2 flex-wrap mb-3 mt-1">
                <label class="form-label mb-0 text-muted small fw-semibold">Filter by date:</label>
                <input type="date" id="aptDateFrom" class="form-control form-control-sm apt-date-input"
                       value="<?php echo htmlspecialchars($dateFrom, ENT_QUOTES); ?>">
                <span class="text-muted small">to</span>
                <input type="date" id="aptDateTo" class="form-control form-control-sm apt-date-input"
                       value="<?php echo htmlspecialchars($dateTo, ENT_QUOTES); ?>">
                <button id="aptClearFilter" class="btn btn-sm btn-outline-secondary">Clear</button>
                <span id="aptFilterCount" class="text-muted small ms-1">
                    <?php if ($dateFrom || $dateTo): ?>
                        <?php echo $totalAppointments; ?> appointment<?php echo $totalAppointments !== 1 ? 's' : ''; ?> found
                    <?php endif; ?>
                </span>
            </div>

            <div id="appointmentsContainer"></div>

           <?php if ($totalPages > 1): ?>
                <div class="pagination-container">
                    <ul class="pagination">

                        <?php
                            $windowSize = 3;
                            $half  = floor($windowSize / 2);
                            $start = max(1, min($currentPage - $half, $totalPages - $windowSize + 1));
                            $end   = min($totalPages, $start + $windowSize - 1);
                            if ($start == 2) $start = 1;
                            if ($end == $totalPages - 1) $end = $totalPages;
                        ?>

                        <!-- First -->
                        <li class="page-item page-arrow <?php echo $currentPage <= 2 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?patient_id=<?php echo $patient_id; ?>&page=1<?php echo $filterQs; ?>#appointments">«</a>
                        </li>

                        <!-- Previous -->
                        <li class="page-item page-arrow <?php echo $currentPage <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?patient_id=<?php echo $patient_id; ?>&page=<?php echo $currentPage - 1; ?><?php echo $filterQs; ?>#appointments">‹</a>
                        </li>

                        <!-- Page 1 if outside window -->
                        <?php if ($start > 1): ?>
                            <li class="page-item page-num">
                                <a class="page-link" href="?patient_id=<?php echo $patient_id; ?>&page=1<?php echo $filterQs; ?>#appointments">1</a>
                            </li>
                        <?php endif; ?>

                        <!-- Left ellipsis -->
                        <?php if ($start > 2): ?>
                            <li class="page-item page-num disabled"><span class="page-link">…</span></li>
                        <?php endif; ?>

                        <!-- Page window -->
                        <?php for ($i = $start; $i <= $end; $i++): ?>
                            <li class="page-item page-num <?php echo (int)$i === (int)$currentPage ? 'active' : ''; ?>">
                                <a class="page-link" href="?patient_id=<?php echo $patient_id; ?>&page=<?php echo $i; ?><?php echo $filterQs; ?>#appointments"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>

                        <!-- Right ellipsis -->
                        <?php if ($end < $totalPages - 1): ?>
                            <li class="page-item page-num disabled"><span class="page-link">…</span></li>
                        <?php endif; ?>

                        <!-- Last page if outside window -->
                        <?php if ($end < $totalPages): ?>
                            <li class="page-item page-num">
                                <a class="page-link" href="?patient_id=<?php echo $patient_id; ?>&page=<?php echo $totalPages; ?><?php echo $filterQs; ?>#appointments"><?php echo $totalPages; ?></a>
                            </li>
                        <?php endif; ?>

                        <!-- Next -->
                        <li class="page-item page-arrow <?php echo $currentPage >= $totalPages ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?patient_id=<?php echo $patient_id; ?>&page=<?php echo $currentPage + 1; ?><?php echo $filterQs; ?>#appointments">›</a>
                        </li>

                        <!-- Last -->
                        <li class="page-item page-arrow <?php echo $currentPage >= $totalPages - 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?patient_id=<?php echo $patient_id; ?>&page=<?php echo $totalPages; ?><?php echo $filterQs; ?>#appointments">»</a>
                        </li>

                    </ul>
                </div>
            <?php endif; ?>

        </div>
        
        <!-- Uploaded Files Tab -->
        <div class="tab-pane fade" id="files" role="tabpanel">

            <?php if (count($patientFiles) > 0): ?>

                <div class="files-toolbar">
                    <input type="text" id="fileSearch" class="files-search" placeholder="Search by title or filename…">
                    <span class="files-count" id="filesCount">
                        <?php echo count($patientFiles); ?> file<?php echo count($patientFiles) !== 1 ? 's' : ''; ?>
                    </span>
                </div>

                <div id="filesContainer">
                    <?php foreach ($patientFiles as $file):
                        $mime = $file['mime_type'];
                        if ($mime === 'application/pdf')                                             { $iconClass = 'file-type-pdf';   $iconLabel = 'PDF';  }
                        elseif (strpos($mime, 'image') !== false)                                    { $iconClass = 'file-type-image'; $iconLabel = 'IMG';  }
                        elseif (strpos($mime, 'word') !== false)                                     { $iconClass = 'file-type-word';  $iconLabel = 'DOC';  }
                        elseif (strpos($mime, 'excel') !== false || strpos($mime, 'spreadsheet') !== false) { $iconClass = 'file-type-excel'; $iconLabel = 'XLS'; }
                        elseif (strpos($mime, 'text') !== false)                                     { $iconClass = 'file-type-text';  $iconLabel = 'TXT';  }
                        else                                                                         { $iconClass = 'file-type-other'; $iconLabel = 'FILE'; }
                        $sizeKb      = round($file['file_size'] / 1024, 1);
                        $sizeDisplay = $sizeKb < 1024 ? $sizeKb . ' KB' : round($sizeKb / 1024, 2) . ' MB';
                        $uploadDate  = date('M j, Y g:i A', strtotime($file['upload_date']));
                        $ext         = strtoupper(pathinfo($file['original_filename'], PATHINFO_EXTENSION));
                    ?>
                        <div class="file-row"
                             data-title="<?php echo htmlspecialchars(strtolower($file['file_title']), ENT_QUOTES); ?>"
                             data-filename="<?php echo htmlspecialchars(strtolower($file['original_filename']), ENT_QUOTES); ?>">
                            <div class="file-type-icon <?php echo $iconClass; ?>"><?php echo $iconLabel; ?></div>
                            <div class="file-meta-col">
                                <div class="file-row-title"><?php echo htmlspecialchars($file['file_title']); ?></div>
                                <div class="file-row-meta">
                                    <span><?php echo htmlspecialchars($file['original_filename']); ?></span>
                                    <span><?php echo $ext; ?></span>
                                    <span><?php echo $sizeDisplay; ?></span>
                                    <span>Uploaded <?php echo $uploadDate; ?></span>
                                </div>
                            </div>
                            <a href="../patient/downloadHandler.php?file_id=<?php echo $file['file_id']; ?>&patient_id=<?php echo $patient_id; ?>" class="files-download-btn">Download</a>
                        </div>
                    <?php endforeach; ?>
                    <div class="files-no-results" id="filesNoResults"><p>No files match your search.</p></div>
                </div>

            <?php else: ?>
                <div class="files-empty">
                    <p style="font-size:17px; font-weight:600; margin-bottom:6px;">No Files Uploaded</p>
                    <p style="font-size:14px;">This patient has not uploaded any files yet.</p>
                </div>
            <?php endif; ?>

        </div>
        
    </div>

    <?php endif; ?>

</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const hash = window.location.hash;
        if (hash === '#appointments') {
            new bootstrap.Tab(document.getElementById('appointments-tab')).show();
        } else if (hash === '#files') {
            new bootstrap.Tab(document.getElementById('files-tab')).show();
        }

        const fileSearch    = document.getElementById('fileSearch');
        const filesCount    = document.getElementById('filesCount');
        const filesNoResult = document.getElementById('filesNoResults');

        if (fileSearch) {
            fileSearch.addEventListener('input', function () {
                const filter = this.value.toLowerCase().trim();
                const rows   = document.querySelectorAll('#filesContainer .file-row');
                let visible  = 0;
                rows.forEach(function (row) {
                    const matches = !filter || (row.dataset.title || '').includes(filter) || (row.dataset.filename || '').includes(filter);
                    row.classList.toggle('hidden', !matches);
                    if (matches) visible++;
                });
                if (filesCount) filesCount.textContent = visible + ' file' + (visible !== 1 ? 's' : '');
                if (filesNoResult) filesNoResult.style.display = (visible === 0 && rows.length > 0 && filter) ? 'block' : 'none';
            });
        }
    });
</script>

<script>
// Date filter — always runs regardless of results
    (function () {
        var fromInput = document.getElementById('aptDateFrom');
        var toInput   = document.getElementById('aptDateTo');

        function syncUrlAndFilter() {
            var from   = fromInput ? fromInput.value : '';
            var to     = toInput   ? toInput.value   : '';
            var params = new URLSearchParams(window.location.search);
            from ? params.set('date_from', from) : params.delete('date_from');
            to   ? params.set('date_to',   to)   : params.delete('date_to');
            params.set('page', '1');
            window.location.href = '?' + params.toString() + '#appointments';
        }

        ['aptDateFrom', 'aptDateTo'].forEach(function (id) {
            var el = document.getElementById(id);
            if (el) el.addEventListener('change', syncUrlAndFilter);
        });

        var clearBtn = document.getElementById('aptClearFilter');
        if (clearBtn) {
            clearBtn.addEventListener('click', function () {
                if (fromInput) fromInput.value = '';
                if (toInput)   toInput.value   = '';
                syncUrlAndFilter();
            });
        }
    })();

    // Appointments rendering — can return early safely
    (function () {
        var appointments = <?php echo $appointmentsJson; ?>;
        var isAdmin      = <?php echo json_encode(isset($_SESSION['role_id']) && $_SESSION['role_id'] == 5); ?>;
        var container    = document.getElementById('appointmentsContainer');
        if (!container) return;

        if (!appointments || appointments.length === 0) {
            container.innerHTML = '<div class="empty-state"><div class="empty-state-text">No Appointments Found</div><div class="empty-state-subtext">This patient has no appointments on this page.</div></div>';
            return;
        }

        var html = '';
        appointments.forEach(function (p) {
            var aptType   = p.appointmentType || 'prescription';
            var statusKey = (p.status || 'Scheduled').toLowerCase().replace(/ /g, '-');
            var dateLabel = new Date(p.date.split(' ')[0] + 'T00:00:00').toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });

            html += '<div class="appointment-card">';
            html +=   '<div class="appointment-header">';
            html +=     '<div class="appointment-date">Appointment #' + p.appointmentId + ' &nbsp;<small style="font-size:14px;font-weight:400;color:#888;">' + dateLabel + '</small></div>';
            html +=     '<div class="appointment-badges">';
            html +=       '<span class="apt-type-badge apt-type-' + aptType + '">' + aptType.charAt(0).toUpperCase() + aptType.slice(1) + '</span>';
            html +=       '<span class="status-badge status-' + statusKey + '">' + (p.status || 'Scheduled') + '</span>';
            html +=     '</div>';
            html +=   '</div>';
            html +=   '<div class="appointment-details">';
            html +=     (aptType === 'prescription') ? buildPrescription(p) : buildTreatment(p);
            html +=   '</div>';
            if (isAdmin) {
                html += '<div style="display:flex; justify-content:flex-end; margin-top:12px; padding-top:10px; border-top:1px solid #f0f0f0;">';
                html +=   '<button onclick="handleDeleteAppointment(' + p.appointmentId + ', this)" '
                        +   'style="display:inline-flex; align-items:center; gap:6px; padding:7px 16px; '
                        +          'background:#fff; color:#c62828; border:1px solid #e57373; border-radius:6px; '
                        +          'font-size:13px; font-weight:600; cursor:pointer; transition:background 0.2s;" '
                        +   'onmouseover="this.style.background=\'#ffebee\'" '
                        +   'onmouseout="this.style.background=\'#fff\'">'
                        +   '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>'
                        +   'Delete Appointment'
                        + '</button>';
                html += '</div>';
            }
            html += '</div>';
        });
        container.innerHTML = html;

        function buildPrescription(p) {
            var h = '';
            h += '<div class="detail-row"><span><span class="detail-label">Doctor:</span> ' + p.doctor + '</span></div>';

            if (p.bloodPressure !== 'N/A' || p.weight !== 'N/A' || p.height !== 'N/A') {
                h += '<div class="detail-section"><div class="section-title">Check-in Data</div><div class="detail-row">';
                if (p.bloodPressure !== 'N/A') h += '<span><span class="detail-label">BP:</span> ' + p.bloodPressure + '</span>';
                if (p.weight !== 'N/A')        h += '<span><span class="detail-label">Weight:</span> ' + p.weight + ' kg</span>';
                if (p.height !== 'N/A')        h += '<span><span class="detail-label">Height:</span> ' + p.height + ' cm</span>';
                h += '</div>';
                if (p.reason   !== 'N/A') h += '<div><span class="detail-label">Reason:</span> ' + p.reason + '</div>';
                if (p.symptoms !== 'N/A') h += '<div><span class="detail-label">Symptoms:</span> ' + p.symptoms + '</div>';
                h += '</div>';
            }

            if (p.notes && p.notes !== 'N/A') {
                h += '<div class="detail-section"><div class="section-title">Appointment Notes</div><div>' + p.notes + '</div></div>';
            }

            if (p.prescribedTreatments && p.prescribedTreatments.length > 0) {
                h += '<div class="detail-section"><div class="section-title">Treatments Prescribed</div>';
                p.prescribedTreatments.forEach(function (t) {
                    h += '<div class="treatment-item"><strong>' + t.name + '</strong>';
                    if (t.resources && t.resources.length > 0) {
                        h += '<div class="resource-subitem"><em>Resources:</em>';
                        t.resources.forEach(function (r) { h += '<div>• ' + r.name + ' (Qty: ' + r.quantity + ')</div>'; });
                        h += '</div>';
                    }
                    h += '</div>';
                });
                h += '</div>';
            }

            if (p.prescribedMedications && p.prescribedMedications.length > 0) {
                h += '<div class="detail-section"><div class="section-title">Medications Prescribed</div>';
                p.prescribedMedications.forEach(function (m) {
                    h += '<div class="medication-item"><strong>' + m.resource_name + '</strong><br>Quantity: ' + m.quantity;
                    if (m.amount_per_day) h += ' | ' + m.amount_per_day + ' per day';
                    if (m.day_amount)     h += ' for ' + m.day_amount + ' days';
                    h += '</div>';
                });
                h += '</div>';
            }

            if (p.purchasedMedications && p.purchasedMedications.length > 0) {
                var medTotal = 0;
                h += '<div class="detail-section"><div class="section-title">Medications Purchased</div>';
                p.purchasedMedications.forEach(function (m) {
                    h += '<div class="medication-item" style="display:flex;justify-content:space-between;"><span><strong>' + m.resource_name + '</strong> (Qty: ' + m.quantity + ')</span><span><strong>₹' + parseFloat(m.amount_paid).toFixed(2) + '</strong></span></div>';
                    medTotal += parseFloat(m.amount_paid);
                });
                h += '<div class="price-section"><div class="price-row"><span>Medications Subtotal:</span><span>₹' + medTotal.toFixed(2) + '</span></div>';
                if (p.pricingAdjustments && p.pricingAdjustments.length > 0) {
                    var cT = 0, dT = 0;
                    p.pricingAdjustments.forEach(function (adj) {
                        var amt = parseFloat(adj.amount);
                        if (adj.adjustment_type === 'consultation') { cT += amt; h += '<div class="price-row"><span>Consultation Fee:</span><span>₹' + amt.toFixed(2) + '</span></div>'; }
                        else if (adj.adjustment_type === 'discount') { dT += amt; h += '<div class="price-row"><span style="color:#388e3c;">Discount:</span><span style="color:#388e3c;">-₹' + amt.toFixed(2) + '</span></div>'; }
                    });
                    medTotal = medTotal + cT - dT;
                }
                h += '<div class="price-row price-total"><span>Total:</span><span>₹' + medTotal.toFixed(2) + '</span></div>';
                if (p.purchasedMedications[0] && p.purchasedMedications[0].payment_type) {
                    h += '<div style="margin-top:10px;"><span class="detail-label">Payment Type:</span> ' + p.purchasedMedications[0].payment_type[0].toUpperCase() + p.purchasedMedications[0].payment_type.slice(1) + '</div>';
                }
                h += '</div></div>';
            } else if (p.pricingAdjustments && p.pricingAdjustments.length > 0) {
                var cT = 0, dT = 0;
                h += '<div class="detail-section"><div class="section-title">Pricing</div><div class="price-section">';
                p.pricingAdjustments.forEach(function (adj) {
                    var amt = parseFloat(adj.amount);
                    if (adj.adjustment_type === 'consultation') { cT += amt; h += '<div class="price-row"><span>Consultation Fee:</span><span>₹' + amt.toFixed(2) + '</span></div>'; }
                    else if (adj.adjustment_type === 'discount') { dT += amt; h += '<div class="price-row"><span style="color:#388e3c;">Discount:</span><span style="color:#388e3c;">-₹' + amt.toFixed(2) + '</span></div>'; }
                });
                h += '<div class="price-row price-total"><span>Total:</span><span>₹' + (cT - dT).toFixed(2) + '</span></div></div></div>';

                var consultPayment = p.pricingAdjustments.find(function(a) { return a.payment_type; });
                if (consultPayment && consultPayment.payment_type) {
                    h += '<div style="margin-top:10px;"><span class="detail-label">Payment Type:</span> ' + consultPayment.payment_type[0].toUpperCase() + consultPayment.payment_type.slice(1) + '</div>';
                }
            }

            return h;
        }

        function buildTreatment(p) {
            var h = '';
            h += '<div class="detail-row"><span><span class="detail-label">Therapist:</span> ' + p.therapist + '</span></div>';

            if (p.treatmentApplied) {
                h += '<div class="detail-section"><div class="section-title">Treatment Applied</div><div class="treatment-item"><strong>' + p.treatmentApplied + '</strong>';
                if (p.treatmentResources && p.treatmentResources.length > 0) {
                    h += '<div class="resource-subitem"><em>Resources used:</em>';
                    p.treatmentResources.forEach(function (r) { h += '<div>• ' + r.name + ' (Qty: ' + r.quantity + ')</div>'; });
                    h += '</div>';
                }
                h += '</div></div>';
            }

            var treatmentTotal = parseFloat(p.treatmentTotal || 0);
            var cT = 0, dT = 0;
            var hasAdjustments = p.pricingAdjustments && p.pricingAdjustments.length > 0;

            if (treatmentTotal > 0 || hasAdjustments) {
                h += '<div class="detail-section"><div class="price-section">';
                if (treatmentTotal > 0) h += '<div class="price-row"><span>Treatment Subtotal:</span><span>₹' + treatmentTotal.toFixed(2) + '</span></div>';
                if (hasAdjustments) {
                    p.pricingAdjustments.forEach(function (adj) {
                        var amt = parseFloat(adj.amount);
                        if (adj.adjustment_type === 'consultation') { cT += amt; h += '<div class="price-row"><span>Consultation Fee:</span><span>₹' + amt.toFixed(2) + '</span></div>'; }
                        else if (adj.adjustment_type === 'discount') { dT += amt; h += '<div class="price-row"><span style="color:#388e3c;">Discount:</span><span style="color:#388e3c;">-₹' + amt.toFixed(2) + '</span></div>'; }
                    });
                }
                h += '<div class="price-row price-total"><span>Total:</span><span>₹' + (treatmentTotal + cT - dT).toFixed(2) + '</span></div>';
                if (p.treatmentPaymentType) h += '<div style="margin-top:10px;"><span class="detail-label">Payment Type:</span> ' + p.treatmentPaymentType[0].toUpperCase() + p.treatmentPaymentType.slice(1) + '</div>';
                h += '</div></div>';
            }

            return h;
        }
    })();

    function handleDeleteAppointment(appointmentId, btn) {
        if (!confirm('Are you sure you want to delete Appointment #' + appointmentId + '?\n\nThis will permanently remove all associated prescriptions, medications, and pricing records.')) {
            return;
        }

        var form = document.createElement('form');
        form.method = 'POST';
        form.action = window.location.pathname + window.location.search;

        var inputAction = document.createElement('input');
        inputAction.type  = 'hidden';
        inputAction.name  = 'deleteAppointment';
        inputAction.value = '1';

        var inputId = document.createElement('input');
        inputId.type  = 'hidden';
        inputId.name  = 'appointment_id';
        inputId.value = appointmentId;

        form.appendChild(inputAction);
        form.appendChild(inputId);
        document.body.appendChild(form);
        form.submit();
    }
</script>

<?php include '../layout/footer.php'; ?>

<script>
    window.addPatient = function(userId, first_name, last_name, btn) {
        window.location.href = '?patient_id=' + userId;
    };
</script>