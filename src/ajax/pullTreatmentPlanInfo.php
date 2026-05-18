<?php

// right now this only fetch treatment plan id's if you have an appointment id, however extend it
// so that if you have a patient id, then it will pull all treatment_plan_info based off of that.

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

// this will get all the info of an appointment from appointment id, it could also find the user info,
// from the appointment id.
include "../../Connection.php";


header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {



    $conn = new Connection();
    $c = $conn->make_connection();
    $treatment_plan_id = "";

    $selectionDictionary = [
        'treatment_plan' => null,
        'tp_associated_resources' => null,
        'prescription_history' => null,
    ];
    $tp_sql = 'SELECT * FROM treatment_plan tp 
                JOIN treatments t 
                    ON tp.treatment_id = t.treatment_id  
                WHERE prescribed_appointment_id = ?';

    

    $ph_sql = 'SELECT * FROM prescription_history ph 
                JOIN resources r 
                    ON ph.resource_id = r.resource_id 
                JOIN resource_forms rf 
                    ON rf.resource_type_id = ph.resource_type_id 
                WHERE appointment_id = ?';

    // get treatment_plan_id from appointment
    $ar_sql = "SELECT * FROM tp_associated_resources tar JOIN resources r on r.resource_id = tar.resource_id WHERE treatment_plan_id = ?";

    if(isset($_POST['appointment_id'])){
        $selectionDictionary["treatment_plan"] = selectQuery($c,$tp_sql,[$_POST['appointment_id']],'i');
        $selectionDictionary["prescription_history"] = selectQuery($c,$ph_sql,[$_POST['appointment_id']],'i');
        if (isset($selectionDictionary['treatment_plan'][0]['treatment_plan_id'])) {
            // adds the treatment_plan if there is one
            $treatment_plan_id = $selectionDictionary['treatment_plan'][0]['treatment_plan_id'];
        } else {
            $treatment_plan_id = null; // or some default value
            // optionally log or throw a custom message
            error_log("Treatment plan ID not found in selectionDictionary.");
        }
        
    }

    if(isset($_POST['treatment_plan_id'])){
        $treatment_plan_id = $_POST['treatment_plan_id'];


        $treatment_plan_sql =   
        "SELECT 
            COALESCE(tp.prescribed_appointments_amt - st.subtractedAmt, tp.prescribed_appointments_amt) AS remaining_appointments, 
            tp.*,
            st.subtractedAmt, 
            t.treatment_name 
        FROM treatment_plan tp 
        JOIN treatments t 
            ON t.treatment_id = tp.treatment_id
        LEFT JOIN (SELECT COUNT(th.treatment_plan_id) AS subtractedAmt, th.treatment_plan_id  
            FROM treatment_history th
            JOIN appointments a
                ON a.appointment_id = th.appointment_id
            WHERE a.appointment_state = 2
            GROUP BY th.treatment_plan_id) st
            ON st.treatment_plan_id = tp.treatment_plan_id
        WHERE tp.treatment_plan_id = ?";

        $selectionDictionary["treatment_plan"] = selectQuery($c,$treatment_plan_sql,[$treatment_plan_id],"i");

    }
    
    if(!empty($treatment_plan_id)) {
        $selectionDictionary["tp_associated_resources"]  = selectQuery($c,$ar_sql,[$treatment_plan_id],"i");
    }


    echo json_encode($selectionDictionary);
}


?>