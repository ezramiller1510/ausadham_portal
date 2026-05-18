<?php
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

include "../../Connection.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


// this will get all the info of an appointment from appointment id, it could also find the user info,
// from the appointment id.



header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $conn = new Connection();
    $c = $conn->make_connection();

    $sql1 = 'INSERT INTO treatment_plan 
        (prescribed_appointments_amt, user_id, treatment_price, prescribed_appointment_id, treatment_id, treatment_plan_name)
        VALUES (?, ?, ?, ?, ?, ?)';

    $sql2 = "INSERT INTO tp_associated_resources 
        (resource_id, treatment_plan_id, quantity)
        VALUES (?, ?, ?)";

    $sql3 = "INSERT INTO prescription_history
        (resource_id, appointment_id, quantity, amount_per_day, day_amount, resource_type_id)
        VALUES (?, ?, ?, ?, ?, ?)";//this is the medicines prescrbed

    $sql4 = "UPDATE appointments 
                SET doctor_id = ? 
                WHERE appointment_id = ?";

    

    // $_POST = cleanInput($_POST);
    // if there is a treatmentPlan in the post, use it, 
    $treatment_plan_id = $_POST['treatmentPlanId'];

    // this is where the plan is created only create if there is a treatmentid,
    if(isset($_POST['treatmentId']) && $_POST['treatmentId'] !== '' && !$treatment_plan_id){
        $treatment_plan_id = insertQuery($c,$sql1,[$_POST['prescribedDays'],$_POST['userId'],$_POST['price'],$_POST['appointmentId'],$_POST['treatmentId'],$_POST['treatmentPlanName']],"iiiiis");
    }

        
    // insert the newly associated medications
    if($treatment_plan_id && !empty($_POST['associateMeds'])){
        foreach ($_POST['associateMeds'] as $key => $value) {
            if($treatment_plan_id != null && isset($value['treatment_quantity']) && $value['treatment_quantity']){
                insertQuery($c,$sql2,[$value['resource_id'], $treatment_plan_id, $value['treatment_quantity']],"iii");
            }
        }
    }

    
    // prescribe medicine only if it is set and isn't empty
    if (!empty($_POST['prescribedMedications'])) {
        foreach ($_POST['prescribedMedications'] as $key => $value) {
            $amount_per_day = isset($value['amountperday']) ? $value['amountperday'] : 0;
            $amount_of_days = isset($value['amountofdays']) ? $value['amountofdays'] : 0;

            insertQuery($c,$sql3,[$value['resource_id'],$_POST['appointmentId'],$value['takehome_quantity'], $amount_per_day,$amount_of_days,$value['resource_type_id']],"iiiiii");
        }
    }

        // // this associates the doctor to that appointment.
    if(isset($_SESSION['user_id']) && isset($_SESSION['role_id']) && $_SESSION['role_id'] == 2){
        insertQuery($c,$sql4,[$_SESSION['user_id'],$_POST['appointmentId']],'ii');
    }
    

    echo json_encode($_POST);
}






?>