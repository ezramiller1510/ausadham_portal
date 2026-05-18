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
    if( $typeString != ""){
        bindParamsFromArray($stmt, $typeString, $parameter);
    }
    $stmt->execute();

    $result = $stmt->get_result();   // <-- fetchable result set

    $data = $result->fetch_all(MYSQLI_ASSOC); 
    return $data;
}

function updateQuery($c,$sql,$parameter,$typeString){
    $stmt = $c->prepare($sql);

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

    $doctorAppointments = "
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
        WHERE a.date = CURDATE() 
        AND (a.appointment_state = 1 OR a.appointment_state = 2)
        AND a.appointment_type = 'prescription'
    ";
    
    $results = selectQuery($c,$doctorAppointments,[],"");
    echo json_encode($results);

}

?>