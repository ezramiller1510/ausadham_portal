



 <?php
// this will need to check the server to see if the plan has reached its maxs checkouts, if it has,
// then it will disable the checkout button and notify user.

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


function selectQuery($c,$sql, $parameter,$typeString){
    $stmt = $c->prepare($sql);
    bindParamsFromArray($stmt, $typeString, $parameter);
    $stmt->execute();

    $result = $stmt->get_result();   // <-- fetchable result set

    $data = $result->fetch_all(MYSQLI_ASSOC); 
    return $data;
}

function exhuastedTreatmentPlan($treatmentPlanData){
    if($treatmentPlanData["remaining_appointments"] <= 0){
        return true;
    } else{
        return false;
    }
}



function isCheckedOut($appointmentInfo) {
    return isset($appointmentInfo['appointment_state']) 
        && $appointmentInfo['appointment_state'] == 2;
}

function treatmentPlanUsedUp($treatmentPlanData){
    if ($treatmentPlanData["remaining_appointments"]<= 0){
        return true;
    }
    return false;
}


function handlePrescriptionAppointment($c,$discount_sql){

    $appointmentSql = "SELECT * FROM appointments a WHERE a.appointment_id = ?";

    $prescriptionHistorySql = 'SELECT * FROM prescription_history ph 
        JOIN resources r ON r.resource_id = ph.resource_id 
        JOIN resource_forms rf ON rf.resource_type_id = ph.resource_type_id 
        WHERE appointment_id = ?';


    // i need to combine the used resources tables by forms, and combine their, quantity and price
    $checkForUsedResources = 'SELECT 
                                ru.amount_paid AS amount_paid, 
                                ru.quantity, 
                                ru.inventory_entry_id,
                                rf.resource_type, 
                                r.resource_name, 
                                ru.payment_type,
                                rp.sell_point

                            FROM resources_used ru 
                            JOIN resources_purchased rp 
                                ON rp.inventory_entry_id = ru.inventory_entry_id 
                            JOIN resources r
                                ON rp.resource_id = r.resource_id
                            JOIN resource_forms rf
                                ON rp.resource_type_id = rf.resource_type_id
                            WHERE ru.appointment_id = ?';

    $prescribedTreatmentPlanSql = 'SELECT 
                                        tp.*, 
                                        t.treatment_name 
                                    FROM treatment_plan tp 
                                    JOIN treatments t 
                                        ON tp.treatment_id = t.treatment_id 
                                    WHERE tp.prescribed_appointment_id = ?';
    $prescribedTreatmentPlan = selectQuery($c,$prescribedTreatmentPlanSql,[$_POST['appointmentId']], "i");
    // this is to see if it has aleady been checked out
    $appointmentInfo = selectQuery($c,$appointmentSql,[$_POST['appointmentId']],"i");
    $adjustment_info = selectQuery($c,$discount_sql,[$_POST['appointmentId']],"i");

    $appointmentInfo = $appointmentInfo[0];
    $isCheckedOut = isCheckedOut($appointmentInfo);


    $checkedoutResources = selectQuery($c,$checkForUsedResources,[$_POST['appointmentId']],'i');
    // $checkedoutResources = [true,true];
    if (empty($checkedoutResources)) {
        $prescriptionHistory = selectQuery($c, $prescriptionHistorySql, [$_POST['appointmentId']], 'i');
        $response = [
            "resources" => $prescriptionHistory,
            "already_submitted" => $isCheckedOut,
            "adjustment_info" => $adjustment_info,
            "treatment_info" => $prescribedTreatmentPlan
        ];
    }else{

        $response = [
            "resources" => $checkedoutResources,
            "already_submitted" => $isCheckedOut,
            "adjustment_info" => $adjustment_info,
            "treatment_info" => $prescribedTreatmentPlan
        ];
    }
    return $response;
}

function handleTreatmentAppointment($c, $treatmentPlanInfoSql){

        // check for treatment_plan_id associated with appointmentId
        // then check if that appointment has been used up if it exists
        $appointmentInfoSql = 'SELECT th.treatment_plan_id, 
                                        a.appointment_state 
                                FROM treatment_history th 
                                JOIN appointments a 
                                    ON a.appointment_id = th.appointment_id 
                                WHERE th.appointment_id = ?';
        $appointmentId = $_POST['appointmentId'];

        // treatment_plan associated with this appointment
        $appointmentInfo = selectQuery($c,$appointmentInfoSql,[$appointmentId],"i");
        $appointmentInfo = $appointmentInfo[0];


        // echo json_encode($appointmentInfo[0]);
        // data of treatment_plan associated with this appointment
        if (isset($appointmentInfo["treatment_plan_id"])){
            $treatmentPlanInfo = selectQuery($c,$treatmentPlanInfoSql,[$appointmentInfo["treatment_plan_id"]],"i");
        }

        // what happens if checked out and used up?, display the checked out
        if (isCheckedOut($appointmentInfo)){
            // $checkedOutTreatments = selectQuery($c, $checkSql, [$appointmentId], 'i');
            $discountSql = "SELECT * FROM appointment_pricing_adjustments WHERE appointment_id = ?";
            $adjustmentInfo = selectQuery($c, $discountSql, [$appointmentId], 'i');

            $therapistSql = "
                SELECT 
                    a.therapist_id,
                    CONCAT(t.first_name, ' ', t.last_name) AS therapist_name
                FROM appointments a
                JOIN therapists t ON t.therapist_id = a.therapist_id
                WHERE a.appointment_id = ?
            ";

            $therapistInfo = selectQuery($c, $therapistSql, [$appointmentId], 'i');
                
            // "treatment_info"    => $checkedOutTreatments,
            $result = [
                "treatment_info" => $treatmentPlanInfo,
                "already_submitted" => true,
                "adjustment_info"   => $adjustmentInfo,
                "therapistInfo"     => $therapistInfo,
                "treatment_plan_full" => false];

        } elseif (isset($treatmentPlanInfo) && treatmentPlanUsedUp($treatmentPlanInfo[0])){


            $result = [
                "already_submitted" => false,
                "treatment_plan_full" => true
            ];

        } else{

            $treatmentPlanSql = 'SELECT * FROM treatment_plan tp JOIN treatments t ON tp.treatment_id = t.treatment_id WHERE treatment_plan_id = ?';
            $treatmentHistorySql = 'SELECT treatment_plan_id FROM treatment_history WHERE appointment_id = ?';

            // not used up or checked out already
            // Get treatment_plan_id
            $tpRow = selectQuery($c, $treatmentHistorySql, [$appointmentId], 'i');

            if (empty($tpRow)) {
                echo json_encode(["error" => "No treatment info found"]);
            }

            $treatmentPlanId = $tpRow[0]['treatment_plan_id'];

            // Get treatment info
            $treatmentInfo = selectQuery($c, $treatmentPlanSql, [$treatmentPlanId], 'i');

            $result = [
                "treatment_info" => $treatmentInfo,
                "treatment_plan_full" => false

            ]; 
        }

    return $result;
}
// this will get all the info of an appointment from appointment id, it could also find the user info,
// from the appointment id.
include "../../Connection.php";


header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

   if (!isset($_POST['appointmentId'])) {
        echo null;
        exit;   // you MUST exit here or the rest still runs
    }

    $conn = new Connection();
    $c = $conn->make_connection();

    // this will determine whether the appointment id is a treatment 

    // Queries
    $appointmentDataSql = 'SELECT * FROM appointments WHERE appointment_id = ?';


    // get the treatmentPlan for this appointment from treatment_history
    $treatmentPlanInfoSql =   
                    "SELECT 
                        COALESCE(tp.prescribed_appointments_amt - st.subtractedAmt, tp.prescribed_appointments_amt) AS remaining_appointments, 
                        tp.*, t.treatment_name, st.payment_type
                    FROM treatment_plan tp 
                    JOIN treatments t 
                        ON t.treatment_id = tp.treatment_id
                    LEFT JOIN (SELECT COUNT(th.treatment_plan_id) AS subtractedAmt,
                            th.treatment_plan_id,
                            MAX(th.payment_type) AS payment_type  
                        FROM treatment_history th
                        JOIN appointments a
                        ON a.appointment_id = th.appointment_id
                        WHERE a.appointment_state = 2
                        GROUP BY th.treatment_plan_id) st
                        ON st.treatment_plan_id = tp.treatment_plan_id
                    WHERE tp.treatment_plan_id = ?
                    HAVING remaining_appointments >= 0";


    $discount_sql = "SELECT * FROM appointment_pricing_adjustments WHERE appointment_id = ?";

    

    // this gets the info from

    // First: get appointment row


    $data = selectQuery($c, $appointmentDataSql, [$_POST['appointmentId']], 'i');

    $patientDoctorSql = 'SELECT 
        CONCAT(p.first_name, " ", p.last_name) AS patient_name,
        CONCAT(d.first_name, " ", d.last_name) AS doctor_name
    FROM appointments a
        JOIN users p 
    ON p.user_id = a.user_id
        JOIN users d ON d.user_id = a.doctor_id
    WHERE a.appointment_id = ?';
    $patientDoctorData = selectQuery($c, $patientDoctorSql, [$_POST['appointmentId']], 'i');
    $row = $patientDoctorData[0] ?? [];
    $patientName = $row['patient_name'] ?? 'N/A';
    $doctorName  = $row['doctor_name'] ?? 'N/A';
  




    // If prescription appointment
    if (isset($data) && $data[0]['appointment_type'] == 'prescription') {

        $response = handlePrescriptionAppointment($c, $discount_sql);
        $response['patient_name'] = $patientName;
        $response['doctor_name']  = $doctorName;
        echo json_encode($response);

    } else {
        $response = handleTreatmentAppointment($c,$treatmentPlanInfoSql);
        $response['patient_name'] = $patientName;
        $response['doctor_name']  = $doctorName;
        echo json_encode($response);
    }
}



?>