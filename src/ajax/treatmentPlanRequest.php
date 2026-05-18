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
    //i will need to get patient treatment plans 

    $conn = new Connection();
    $c = $conn->make_connection();
    
    // need to change the statement to count the number of appointments already associated with that treatment plan
    // $sql = 'SELECT * FROM treatment_plan tp JOIN treatments t ON t.treatment_id = tp.treatment_id WHERE user_id = ? AND prescribed_appointments_amt > 0';
    

    // --only count the appointments that are checked out


    // to create subtactedAmt, don't count own appointment

    // edit the sql so it will filter by active or inactive
    $treatment_plan_sql =   
                        "SELECT 
                            COALESCE(tp.prescribed_appointments_amt - st.subtractedAmt, tp.prescribed_appointments_amt) AS remaining_appointments, 
                            tp.prescribed_appointments_amt,
                            st.subtractedAmt, 
                            t.treatment_name, 
                            tp.treatment_id, 
                            tp.treatment_plan_id, 
                            tp.treatment_price, 
                            tp.user_id, 
                            tp.treatment_plan_name 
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
                        WHERE user_id = ? 
                        HAVING remaining_appointments > 0";
    $data = selectQuery($c,$treatment_plan_sql,[$_POST['patient_id']],"i");


    // i need to get all the users treatment plans,
    // then i need to go through treatment_history and join on their
// 
    // i need to add the appointmentplans that are associated with those treatment_plan_ids
    // treatment_history has all the treatment_plan_id's

    $sql2 = 'SELECT th.*, tp.treatment_plan_name, t.treatment_name FROM treatment_history th
            JOIN treatment_plan tp 
                ON th.treatment_plan_id = tp.treatment_plan_id 
            JOIN treatments t
                ON tp.treatment_id = t.treatment_id
            WHERE th.appointment_id = ?';
    $data2 = selectQuery($c,$sql2,[$_POST['appointment_id']],"i");
    if (empty($data2)) {
        $data2 = null;
    } 

    $return_data = [
        "treatment_plans" => $data,
        "select_plan" =>  $data2
    ];

    echo json_encode($return_data);

}


?>