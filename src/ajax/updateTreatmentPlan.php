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


     $addAsocResourcesSql = "INSERT INTO tp_associated_resources 
         (resource_id, treatment_plan_id, quantity)
         VALUES (?, ?, ?)";


// update treatment plan id
if (isset($_POST["treatmentPlanId"])){
    $treatment_plan_id = $_POST["treatmentPlanId"];
// t_pland and tp_associated_resources

    // do i want to update the treatment plan after i already set it?
    // update current treatment plan information
    $sqlUpdateTP = "UPDATE treatment_plan SET 
                            prescribed_appointments_amt = ?, 
                            treatment_price = ?, 
                            treatment_id = ?, 
                            treatment_plan_name = ? 
                        WHERE treatment_plan_id = ?";
    updateQuery($c,$sqlUpdateTP,[$_POST['prescribedDays'],$_POST['price'],$_POST['treatmentId'],$_POST['treatmentPlanName'],$treatment_plan_id],"iiisi");
    
    // delete existing associate medications
    $sqlGetAssocMeds = "DELETE FROM tp_associated_resources WHERE treatment_plan_id = ?;";
    deleteQuery($c,$sqlGetAssocMeds,[$treatment_plan_id],"i");

    // insert the newly associated medications
    if(!empty($_POST['associateMeds'])){
        foreach ($_POST['associateMeds'] as $key => $value) {
            if($treatment_plan_id != null && isset($value['treatment_quantity']) && $value['treatment_quantity']){
                insertQuery($c,$addAsocResourcesSql,[$value['resource_id'], $treatment_plan_id, $value['treatment_quantity']],"iii");
            }
        }
    }
}
    

    echo json_encode($_POST);
}






?>