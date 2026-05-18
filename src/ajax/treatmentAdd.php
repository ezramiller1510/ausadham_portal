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


// error_reporting(E_ALL);
// ini_set("display_errors", 1);

// echo "START";
// exit;
// this will get all the info of an appointment from appointment id, it could also find the user info,
// from the appointment id.


include "../../Connection.php";


header('Content-Type: application/json');

    $conn = new Connection();
    $c = $conn->make_connection();

// hopefully will handle add, edit, and delete operations
if ($_SERVER['REQUEST_METHOD'] === 'POST'){



    if (isset($_POST["treatmentID"])) {
        // i need to get all of the unique forms and treatments
        $sql = "SELECT 
                    t.treatment_id,
                    rt.resource_id,
                    r.resource_name,
                    rt.default_dosage
                FROM treatments t 
                JOIN treatment_resources rt 
                ON t.treatment_id = rt.treatment_id JOIN resources r 
                ON rt.resource_id = r.resource_id WHERE t.treatment_id = ?";//also need to get the
                // different forms
        $result = selectQuery($c,$sql,[$_POST["treatmentID"]],"i");
        
    }else{
        //"resourceID"
        $sql = "SELECT * FROM resources where resource_id = ?";
        $result = selectQuery($c,$sql,[$_POST["resourceID"]],"i");

    }
    echo json_encode($result);

}
?>