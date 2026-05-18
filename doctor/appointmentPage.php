<?php
ob_start(); // <-- ADD THIS AS THE VERY FIRST LINE

ini_set('display_errors', 1);
error_reporting(E_ALL);
    include(__DIR__ . '/../layout/header.php');
    include BASE_PATH . "/Connection.php";

    
    
    // if ($_SESSION['role_id'] != 2 OR $_SESSION['role_id'] != 3 OR $_SESSION['role_id'] != 5) {
    //     header("Location: ../index.php");
    // }

    // check_page_access([ROLE_DOCTOR, ROLE_ADMIN, ROLE_FRONT_OFFICE]);

    // helpful query functions 
    function bindParamsFromArray(mysqli_stmt $stmt, string $types, array $params) {
        // 1. Prepare an array that starts with $types
        $bind_names[] = $types;

        // 2. Convert the params to references
        foreach ($params as $key => $value) {
            $bind_names[] = &$params[$key];
        }

        // 3. Call bind_param using call_user_func_array
        return call_user_func_array([$stmt, 'bind_param'], $bind_names);
    }
    
    function insertQuery($c,$sql, $parameter,$typeString){
        $stmt = $c->prepare($sql);
        bindParamsFromArray($stmt, $typeString, $parameter);
        $stmt->execute();

        $primary_key = $c->insert_id;

        
        return $primary_key;
    }

    function selectQuery($c,$sql, $parameter,$typeString){

        $stmt = $c->prepare($sql);
        if(!empty($parameter)){
            bindParamsFromArray($stmt, $typeString, $parameter);
        }
        $stmt->execute();

        $result = $stmt->get_result();   // <-- fetchable result set

        $data = $result->fetch_all(MYSQLI_ASSOC); 
        return $data;
    }

    function updateQuery($c,$sql,$parameter,$typeString){
        $stmt = $c->prepare($sql);
        bindParamsFromArray($stmt, $typeString, $parameter);
        $stmt->execute();
    }

    function deleteQuery($c,$sql,$parameter,$typeString){
        $stmt = $c->prepare($sql);
        bindParamsFromArray($stmt, $typeString, $parameter);
        $stmt->execute();
    }

    function cleanInput($data) {
        if (is_array($data)) {
            return array_map('cleanInput', $data); // recursively clean arrays
        }
        $data = trim($data);                        // remove whitespace
        $data = stripslashes($data);                // remove slashes
        $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8'); // escape HTML
        return $data;
    }


    function insertTreatmentHistory($c, $treatmentPlan, $treatmentPlanId){
        // ----------------------
        // 2. Insert treatment_history
        // ----------------------
        $sqlInsertT_H = "INSERT INTO treatment_history
                (prescribed_appointments_amt, treatment_plan_id, appointment_id, treatment_price, treatment_plan_name)
                VALUES (?, ?, ?, ?, ?)";

        $historyId = insertQuery($c,$sqlInsertT_H,[
            $treatmentPlan['prescribed_appointments_amt'],
            $treatmentPlanId,
            $_POST['appointmentId'],
            $treatmentPlan['treatment_price'],
            $treatmentPlan['treatment_plan_name']],"iiiis");

        // ----------------------
        // 3. Get associated resources
        // ----------------------
        $sqlTpResources = 'SELECT * FROM tp_associated_resources WHERE treatment_plan_id = ?';
        $resources =  selectQuery($c,$sqlTpResources,[$treatmentPlanId],"i");
        
        // ----------------------
        // 4. Insert each resource into *history*
        // ----------------------
        $sqlInsertResource = "INSERT INTO tp_associated_resources_history
                            (resource_id, history_id, quantity)
                            VALUES (?, ?, ?)";

        foreach ($resources as $resource){
            insertQuery($c,$sqlInsertResource,[$resource['resource_id'], $historyId, $resource['quantity']],"iii");
        }

    }

    function updateTreatmentHistory($c,$treatmentPlan,$treatmentPlanId){
        // it saves the state of the old treatment_plan_id
        // 
        $sqlUpdateT_H = "UPDATE treatment_history
                        SET prescribed_appointments_amt = ?, treatment_plan_id = ?, treatment_price = ?, treatment_plan_name = ?
                        WHERE appointment_id = ?";


        updateQuery($c,$sqlUpdateT_H,[
            intval($treatmentPlan['prescribed_appointments_amt']),
            $treatmentPlanId,
            intval($treatmentPlan['treatment_price']),
            $_POST['appointmentId'],
            $treatmentPlan['treatment_plan_name']],"iiiis");

        $selectHistoryId = "SELECT *  FROM treatment_history WHERE appointment_id = ?";
        $queriedHistoryId = selectQuery($c,$selectHistoryId, [$_POST['appointmentId']],"i");
        if (!empty($queriedHistoryId)) {
            $historyId = $queriedHistoryId[0]['history_id'];
            
        } else {
            $historyId = null;
        }
        print_r($historyId);


        

        // then delete all the associated resources for that treatment and add the new ones
        $deleteOldHistoryResources = "DELETE FROM tp_associated_resources_history WHERE history_id = ?";
        deleteQuery($c,$deleteOldHistoryResources,[$historyId],"i");


        // ----------------------
        // 3. Get associated resources
        // ----------------------
        $sqlTpResources = 'SELECT * FROM tp_associated_resources WHERE treatment_plan_id = ?';
        $resources =  selectQuery($c,$sqlTpResources,[$_POST['treatment_plan_id']],"i");
        
        // ----------------------
        // 4. Insert each resource into *history*
        // ----------------------
        $sqlInsertResource = "INSERT INTO tp_associated_resources_history
                            (resource_id, history_id, quantity)
                            VALUES (?, ?, ?)";

        foreach ($resources as $resource){
            insertQuery($c,$sqlInsertResource,[$resource['resource_id'], $historyId, $resource['quantity']],"iii");
        }
    }

    $conn = new Connection();
    $c = $conn->make_connection();


    $data_array = [];
    $result;

    if (isset($_POST['cancel_appointment'])) {
        $sqlCancelAppointment = "UPDATE appointments SET appointment_state = 3 WHERE appointment_id = ?";
        updateQuery($c,$sqlCancelAppointment,[$_POST['appointment_id']],'i');
        // Refresh page (PRG pattern)
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }


    //if doctor, filter appointments accordingly
    if($_SESSION['role_id'] == 2){
        $currentDate = date('Y-m-d'); // just date
        $doctorAppointments =  "
            SELECT 
                a.*, 
                CONCAT(u.first_name, ' ', u.last_name) AS user_name,
                CONCAT(d.first_name, ' ', d.last_name) AS doctor_name
            FROM appointments a
            JOIN users u ON a.user_id = u.user_id
            LEFT JOIN users d ON a.doctor_id = d.user_id WHERE a.appointment_type = 'prescription' and a.date = ?";
        
        $result = selectQuery($c,$doctorAppointments,[$currentDate],"s");

    } else{

        $result = appointmentSql($c);

    }

    $_SESSION['all_appointmentData'] = $result;



    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if(isset($_POST['formState'])){
            if(isset($_POST['checkState']) && $_POST['checkState'] === 'Schedule'){
                // schedules the appointment
                $insertSql = "INSERT INTO appointments (user_id, date, appointment_state)
                        VALUES (?, ?, ?)";

                $appointmentState = "Scheduled";
                if (isset($_POST['patientId']) && $_POST['patientId'] !=""){
                    insertQuery($c,$insertSql,[$_POST['patientId'],$_POST['date'],$appointmentState],"iss");
                }
            }elseif($_POST['formState']=="Checkin"){
                
                // add the patient metrics if these conditions are met
                if ($_POST['appointmentType'] == "prescription" || $_POST['formState']=="Addtreatment" ){
                    // adds patients data to appointment
                    $sqlAppointments = "
                        UPDATE appointments
                        SET 
                            blood_pressure = ?,
                            weight = ?,
                            height = ?,
                            reason = ?,
                            symptoms = ?,
                            notes = ?,
                            allergies = ?,
                            appointment_state = 1,
                            appointment_type = 'prescription'

                        WHERE appointment_id = ?;
                    ";
                    updateQuery(
                        $c,
                        $sqlAppointments,
                        [
                            $_POST['bloodpressure'],
                            $_POST['weight'],
                            $_POST['height'],
                            $_POST['reasonForVisit'],
                            $_POST['symptoms'],
                            $_POST['notes'],
                            $_POST['allergies'],
                            $_POST['appointmentId']
                        ],
                        "sdsssssi"
                    );

                } 

                
                //submit history if it is a treatment appointment and checkin
                if(isset($_POST['appointmentType']) && $_POST['appointmentType'] == "treatment" && isset($_POST["treatment_plan_id"])){
                    $treatmentPlanId = $_POST["treatment_plan_id"];

                    // adds history to the treatment_history table along with associate_treatment_history

                    $treatmentPlanSql = "SELECT * FROM treatment_plan WHERE treatment_plan_id = ?";
                    $treatment_plan = selectQuery($c,$treatmentPlanSql,[$_POST["treatment_plan_id"]],"i");

                    $treatmentPlan = $treatment_plan[0];
                    
                

                    // this will determine if it needs to update the history or
                    $treatmentHistorySql = "SELECT * FROM treatment_history WHERE appointment_id = ?";
                    $treatment_history = selectQuery($c,$treatmentHistorySql,[$_POST["appointmentId"]],'i');

                    // if not treatment history then creates treatment history, 
                    if (empty($treatment_history)) {
                        insertTreatmentHistory($c,$treatmentPlan,$treatmentPlanId);
                    } 
                    else{
                        
                        updateTreatmentHistory($c,$treatmentPlan,$treatmentPlanId);
                    }
                }


                // update appointment state
                $sqlAppointments = "
                    UPDATE appointments
                    SET 
                        appointment_state = 1,
                        appointment_type = ?
                    WHERE appointment_id = ?;
                ";
                updateQuery($c, $sqlAppointments, [$_POST['appointmentType'], $_POST['appointmentId']], "si");
  


            }
        }

    header("Location: " . $_SERVER['PHP_SELF']);
    // print_r($_POST);

    exit;
    }
?>

<?php 
    function render($file, $vars = []) {
        extract($vars); // turn array keys into variables
        include $file;
    }

        
    function tableElement($record) {
        // Status labels and colors
        $statusLabels = [0 => "Scheduled", 1 => "Checked-In", 2 => "Checked-Out", 3 => "Cancelled", 4 => "No-Show"];
        $statusColors = [0 => "secondary", 1 => "primary", 2 => "success", 3 => "danger",4 => "info"];

        $state = $record['appointment_state'] ?? 0;
        $statusLabel = $statusLabels[$state];
        $statusColor = $statusColors[$state];

        // Format date
        $date = (new DateTime($record['date']))->format('Y-m-d');

        // Start table row

        echo "<td><strong>{$date}</strong><br><small class='text-muted'></small></td>";
        echo "<td>{$record['user_name']}</td>";
        echo "<td>{$record['appointment_type']}</td>";
        echo "<td>" . (
            !empty($record['doctor_name']) 
                ? "Dr. " . $record['doctor_name'] 
                : (!empty($record['therapist_name']) 
                    ? $record['therapist_name'] 
                    : "N/A")
        ) . "</td>";
        echo "<td><span class='badge bg-{$statusColor}'>{$statusLabel}</span></td>";
        echo "<td>";

        $roleId = $_SESSION['role_id'] ?? 0;
        $appointmentId = $record['appointment_id'];
        $userId = $record['user_id'];

        if ($roleId == 3) {
            if ($state == 0) { // Scheduled
                echo "<div class='d-flex align-items-center'>";
                echo "<button title='Check In' value='{$appointmentId}' data-bs-target='#appointmentCarousel' data-bs-slide='next' onclick=\"pageContext('Checkin', {$appointmentId}, {$userId})\" class='btn btn-sm btn-outline-primary me-1'><i class='bi bi-pencil-square'></i></button>";
                echo "<form method='post' class='mb-0'>
                        <input type='hidden' name='appointment_id' value='{$appointmentId}'>
                        <button title='Cancel' class='btn btn-sm btn-outline-danger me-1' type='submit' name='cancel_appointment'>
                            <i class='bi bi-trash'></i>
                        </button>
                    </form>";
                echo "</div>";

            } elseif ($state == 1) { // Checked-In
                echo "<button title='Edit Check In' value='{$appointmentId}' data-bs-slide='next' onclick=\"pageContext('Checkin', {$appointmentId}, {$userId})\" class='btn btn-sm btn-outline-primary me-1'><i class='bi bi-pencil-square'></i></button>";
                echo "<button title='Check Out' value='{$appointmentId}' onclick=\"pageContext('Checkout', {$appointmentId}, {$userId})\" class='btn btn-sm btn-outline-success'><i class='bi bi-check'></i></button>";
            } elseif ($state == 2) { // Checked-Out
                echo "<button title='Edit/View Check Out' value='{$appointmentId}' data-bs-target='#appointmentCarousel' data-bs-slide='next' onclick=\"pageContext('Checkout', {$appointmentId}, {$userId})\" class='btn btn-sm btn-outline-success'><i class='bi bi-check'></i></button>";
            } // Cancelled (3) → no buttons
        } else { // receptionist role
            echo "<button title='Prescribe' value='{$appointmentId}' data-bs-target='#appointmentCarousel' data-bs-slide='next' onclick=\"pageContext('Addtreatment', {$appointmentId}, {$userId})\" class='btn btn-sm btn-outline-primary me-1'><i class='bi bi-pencil-square'></i></button>";
        }

        echo "</td>";
    }


    function isToday($date){
        // echoHandler(date("Y-m-d"));
        // echoHandler($date->format('Y-m-d'));
        if (date("Y-m-d") == $date->format('Y-m-d')){
            return True;
        }
        return False;
    }


    //if you have the doctor id, i want use to only select the appointments that are scheduled for today
    //and have appointment_type = treatment prescription




    // this should be dynamic depending on who is logged in and , and effected by the filter, 
    //filter should automatically include today if left blank
    // this gets the appointments and orders them by scheduled, checkedin, checkedOut, and cancelled.
    // whatever is selected depends on if the user is a (doctor/therapist) or a receptionist
    // 

    function appointmentSql($c){
        $currentDate = date('Y-m-d'); // just date

        // 1. Define the fields we accept for searching
        // [POST Key] => [SQL Column, Data Type (i, s, d), Optional SQL Clause modification]
        $search_fields = [
            "patientId" => ["a.user_id", "i"],   // a.user_id = ?
            "doctorId"  => ["a.doctor_id", "i"], // a.doctor_id = ?
        ];

        $where_clauses = [];
        $params = [];
        $types = '';

        // 2. Loop through the defined fields to build the query components
        foreach ($search_fields as $post_key => $field_data) {
            list($sql_column, $type_char) = $field_data;

            // Check if the POST variable is set and not empty
            if (isset($_GET[$post_key]) && !empty($_GET[$post_key])) {

                $value = $_GET[$post_key];

                //if there is no value for the date, then
                // Skip invalid numeric IDs (like a doctorId of 0 or non-numeric)
                if ($type_char === 'i' && (!is_numeric($value) || $value <= 0)) {
                    continue; 
                }



                // Add the WHERE condition
                $where_clauses[] = "$sql_column = ?";
                
                // Add the value to the parameters array
                $params[] = $value;
                
                // Append the type character
                $types .= $type_char;
            }
        }

        // insert date
        $where_clauses[] = "DATE(a.date) = ?";
        $types .= "s";
        if (!empty($_GET["date"])) {
            $params[] = $_GET["date"];
        } else {
            $params[] = $currentDate;
        }


        // echo $todayDate;
        // echo "stuff";
        // 3. Define the base query
        $sql = "
            SELECT 
                a.*, 
                CONCAT(u.first_name, ' ', u.last_name) AS user_name,
                CONCAT(d.first_name, ' ', d.last_name) AS doctor_name,
                CONCAT(t.first_name, ' ', t.last_name) AS therapist_name
            FROM appointments a
            JOIN users u 
                ON a.user_id = u.user_id
            LEFT JOIN users d 
                ON a.doctor_id = d.user_id
            LEFT JOIN therapists t
                ON a.therapist_id = t.therapist_id
        ";


        // 4. Assemble the final SQL query
        if (count($where_clauses) > 0) {
            $sql .= " WHERE " . implode(" AND ", $where_clauses);

        }


        // Append the ORDER BY clause
        $sql .= " ORDER BY FIELD(a.appointment_state, 0, 1, 2, 3)";

        // echo $sql;
        // print_r($params);

        $result = selectQuery($c,$sql,$params,$types);
        return $result;
        
    }
    $currentDate = date('Y-m-d'); // just date

    // this gets the number of scheduled, checked-in, checked-out, cancelled in one row.
    $appointmentNumbers = "SELECT 
            SUM(CASE WHEN appointment_state = 0  THEN 1 ELSE 0 END) AS scheduled_count,
            SUM(CASE WHEN appointment_state = 1  THEN 1 ELSE 0 END) AS checkedin_count,
            SUM(CASE WHEN appointment_state = 2 THEN 1 ELSE 0 END) AS checkedout_count,
            SUM(CASE WHEN appointment_state = 3  THEN 1 ELSE 0 END) AS cancelled_count
        FROM appointments
        WHERE date >= ? 
        AND date < DATE_ADD(?, INTERVAL 1 DAY)";
    $aptNum = selectQuery($c,$appointmentNumbers,[$currentDate,$currentDate],"ss");

    $_SESSION['appointmentNumArr'] = $aptNum;

?>
<!-- instead of model popup, slideshow over to new appointment form -->
<body class="bg-light">

    <div id="appointmentCarousel" class="carousel slide mt-3" data-bs-interval="false">
        <div class="carousel-inner">

            <!-- First view: Treatment table -->
            <div class="carousel-item active">
                <div class="container py-4 w-75">

                    <!-- Header -->
                    <div class="d-flex justify-content-between align-items-center">
                        <h3 class="fw-bold"><i class="bi bi-calendar3 me-2"></i> Appointment Scheduler</h3>
                        <?php 
                        if($_SESSION['role_id'] == 3){
                            echo'<div class="d-flex flex-column align-items-center">
                                    <button onclick="pageContext(\'Schedule\')" class="btn btn-primary"
                                            data-bs-target="#appointmentCarousel" data-bs-slide="next">
                                        + Schedule Appointment
                                    </button>
                                </div>';
                        }
                        
                        ?>
                        
                    </div>
                    <p class="text-muted">Manage patient appointments and schedules</p>

                <!-- Stats Cards -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-3">
                            <div class="card shadow-sm border-0">
                                <div class="card-body text-center">
                                    <p class="fw-semibold">Scheduled Today</p>
                                    <h4 class="fw-bold"><?=$_SESSION['appointmentNumArr'][0]["scheduled_count"] ?? 0?></h4>
                                    <i class="bi bi-clock fs-3 text-primary"></i>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card shadow-sm border-0">
                                <div class="card-body text-center">
                                    <p class="fw-semibold">Checked-In</p>
                                    <h4 class="fw-bold"><?=$_SESSION['appointmentNumArr'][0]["checkedin_count"] ?? 0?></h4>
                                    <i class="bi bi-check-circle fs-3 text-primary"></i>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card shadow-sm border-0">
                                <div class="card-body text-center">
                                <p class="fw-semibold">Checked-Out</p>
                                <h4 class="fw-bold"><?=$_SESSION['appointmentNumArr'][0]["checkedout_count"] ?? 0 ?></h4>
                                <i class="bi bi-calendar3 fs-3 text-primary"></i>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card shadow-sm border-0">
                                <div class="card-body text-center">
                                <p class="fw-semibold">Cancelled</p>
                                <h4 class="fw-bold"><?= $_SESSION['appointmentNumArr'][0]['cancelled_count'] ?? 0 ?></h4>
                                <i class="bi bi-calendar-x fs-3 text-primary"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- filter info -->

                    <?php if (isset($_SESSION['role_id']) && $_SESSION['role_id'] == 3): ?>
                    <div class="bg-light p-2 border rounded mb-3">
                        <form action="" method="get" class="row g-2 align-items-center">


                            <div class="col-auto flex-fill patientFilter mt-2" data-id="1">
                                <div class="col-auto flex-fill d-flex gap-1">       
                                    <button type="button" class="form-control form-control-sm text-start patientBtn d-flex justify-content-between align-items-center" data-id="1">
                                        <?= !empty($_GET['patientName']) ? $_GET['patientName'] : '--Select Patient--' ?>
                                        <i class="bi bi-search"></i>
                                    </button>
                                    <?php if (!empty($_GET['patientId'])): ?>
                                        <a href="?<?= http_build_query(array_diff_key($_GET, ['patientId' => '', 'patientName' => ''])) ?>" 
                                        class="btn btn-sm btn-outline-secondary" title="Clear patient filter">✕</a>
                                    <?php endif; ?>
                                    <input class="patientIdHolder" style="display:none" type="text" name="patientId" data-id="1" id="actionType" value="<?= htmlspecialchars($_GET['patientId'] ?? '') ?>">
                                    <input class="patientNameHolder" type="hidden" name="patientName" data-id="1" value="" id="patientName">
                                </div>
                            </div>

                            <div class="col-auto flex-fill">
                                <select name="doctorId" class="form-select form-select-sm">
                                    <option value="">--select doctor--</option>
                                    <?php
                                        $sql = "SELECT user_id, CONCAT(first_name, ' ', last_name) AS username FROM users WHERE role_id = 2";
                                        $results = $c->query($sql);

                                        if ($results->num_rows > 0) {
                                            while($row = $results->fetch_assoc()) {

                                                if (isset($_GET["doctorId"]) && $_GET['doctorId'] == $row['user_id']){
                                                    echo "<option value='" . $row['user_id'] . "' selected>" . htmlspecialchars($row['username']) . "</option>\n";

                                                } else{
                                                    echo "<option value='" . $row['user_id'] . "'>" . htmlspecialchars($row['username']) . "</option>\n";

                                                }
                                            }
                                        }

                                        $results->close();
                                    ?>
                                </select>
                            </div>

                            <div class="col-auto flex-fill">
                                <input type="date" id="date" value="<?= htmlspecialchars($_GET['date'] ?? '') ?>" name="date" class="form-control form-select-sm">
                            </div>

                            <div class="col-auto">
                                <button type="submit" class="submitBtn btn btn-primary btn-sm">Search</button>
                            </div>
                            <?php  
                                render("../Components/patientFilterComponent.php", ["patientSearch" => 1, "groupid" => 1, "BASE_URL" => BASE_URL, "showCloseBtn" => true]);
                            ?>
                        </form>


                    </div>
                    <?php endif; ?>


                    <!-- from mocktable get data and write it to mock json file -->
                    <!-- Table -->
                    <table id="appointmentsDisplayTable" class="table align-middle table-borderless bg-white shadow-sm">
                        <thead class="table-light">
                            <tr>
                            <th>Date & Time</th>
                            <th>Patient</th>
                            <th>Type</th>
                            <th>Doctor or Therapist</th>
                            <th>Status</th>
                            <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                                if (isset($_SESSION['all_appointmentData']) && is_array($_SESSION['all_appointmentData'])) {
                                    // 2. Loop through the array using foreach
                                    // The variable $row will hold one appointment array on each iteration.

                                    foreach ($_SESSION['all_appointmentData'] as $row) {      
                                        echo "<tr>";      
                                        // tableElement($row) will execute for each appointment item
                                        tableElement($row); 
                                        echo "</tr>";
                                    }
                                }else{
                                    echo "Dummy";
                                }
                                ?>
                        </tbody>
                    </table>

                </div>

            </div>

            <!-- Second view: Add treatment form -->
            <div class="carousel-item">
                <?php 
                    render("./addAppointment.php", ["BASE_URL"=>BASE_URL]);
                ?>
            </div>

        </div>
    </div>


    <?php include __DIR__ . "/../password_popup.php"; ?>
    

    
    <script src="..\public\js\appointmentScript.js"></script> 
<?php     
include(__DIR__ . '/../layout/footer.php');
 ?>
