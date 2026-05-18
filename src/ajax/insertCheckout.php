<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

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
    bindParamsFromArray($stmt, $typeString, $parameter);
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

// this will get all the info of an appointment from appointment id, it could also find the user info,
// from the appointment id.
include "../../Connection.php";


header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {


    $conn = new Connection();
    $c = $conn->make_connection();


    $sql1 = "INSERT INTO appointment_pricing_adjustments 
        (appointment_id, adjustment_type, amount, payment_type) 
        VALUES (?, ?, ?, ?);";
    $sql2 = "INSERT INTO resources_used 
        (inventory_entry_id, quantity, usage_date, appointment_id, payment_type, amount_paid)
        VALUES (?, ?, ?, ?, ?, ?);";


// this uploads the appointment adjustments, like consultation fee
    if(isset($_POST['adjustments'])){
        foreach ($_POST['adjustments'] as $key => $value) {
            insertQuery($c,$sql1,[$_POST["appointmentId"],$key,$value,$_POST['paymentType']],"isds");
        }
    }


    //iterate through stockDic, add all the stock ids of each resource, and select the payment_type
    if (isset($_POST['stockDic'])) {

        foreach ($_POST['stockDic'] as $resourceName => $value) {

            if (!is_array($value)) {
                continue;
            }
            if (isset($value["disabled"]) && $value["disabled"] === true) {
                continue;
            }

            foreach ($value as $ke => $info) {

                if (!ctype_digit((string)$ke)) {
                    continue;
                }

                $quantity = (int)($info['quantity'] ?? 0);
                $sellPoint = (float)($info['sellPoint'] ?? 0);
                $total = $quantity * $sellPoint;

                insertQuery(
                    $c,
                    $sql2,
                    [
                        (int)$ke,
                        $quantity,
                        date("Y-m-d H:i:s"),
                        $_POST['appointmentId'] ?? null,
                        $_POST['paymentType'] ?? null,
                        $total
                    ],
                    "iisisd"
                );
            }
        }
    }

    if(!empty($_POST['therapistId'])){
        // this assumes that their is a therapist needed so, it will purchase all the treatment
        // stuff necesarry
        $sql3 = "UPDATE treatment_history
                SET payment_type = ? 
                WHERE appointment_id = ?";
        $sql4 = "UPDATE appointments
                SET therapist_id = ?
                WHERE appointment_id = ?";

        insertQuery($c,$sql3,[$_POST['paymentType'],$_POST["appointmentId"]],"si");
        insertQuery($c, $sql4,[$_POST['therapistId'],$_POST["appointmentId"]],"ii");


    }

    if(isset($_POST["appointmentId"])){
        $updateAppointmentStatusSql = "UPDATE appointments SET appointment_state = 2 WHERE appointment_id = ?";
        insertQuery($c,$updateAppointmentStatusSql,[$_POST["appointmentId"]],"i");
    }

    // only create history on treatment appointments, mostlikely can only do it upon checkout.
    // because 

    echo json_encode($_POST);

}






?>