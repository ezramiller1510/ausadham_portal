<?php
// function bindParamsFromArray(mysqli_stmt $stmt, string $types, array $params) {
//     // 1. Prepare an array that starts with $types
//     $bind_names[] = $types;

//     // 2. Convert the params to references
//     foreach ($params as $key => $value) {
//         $bind_names[] = &$params[$key];
//     }

//     // 3. Call bind_param using call_user_func_array
//     return call_user_func_array([$stmt, 'bind_param'], $bind_names);
// }

function bindParamsFromArray(mysqli_stmt $stmt, string $types, array $params) {
    return $stmt->bind_param($types, ...$params);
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

include "../../Connection.php";

$currentDir = __DIR__;          // current folder
$rootDir = dirname($currentDir, 2); // two levels up


header('Content-Type: application/json');

// don't select doctors
// so WHERE role_id != 2


// Check if the request method is GET
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $allowed_fields = [
        'firstname' => 'first_name',
        'lastname'  => 'last_name',
        'dob'       => 'dob',
        'email'     => 'email',
        'phone'     => 'phone',
        'countrycode'=> 'country_code'
    ];
    $assosiated_types = [
        'firstname' => 's',
        'lastname'  => 's',
        'dob'       => 's',
        'email'     => 's',
        'phone'     => 's',
        'countrycode'=> 's',
    ];

    $amountToPull = $_POST['amountToPull'];

    $formDataString = $_POST['formData'] ?? '';
    parse_str($formDataString, $filters);


    // $sql = "SELECT user_id, first_name, last_name, phone, country_code FROM users 
    // WHERE first_name = $firstname AND last_name = $lastname 
    // AND phone = $phone AND country_code = $countryCode";
    
    $sql = "SELECT * FROM users WHERE";

    // Loop through the POST data submitted by the form
    $anarry = [];
    $types = "";
    $count = 0;
    foreach ($filters as $key => $value) {
        
        if (isset($allowed_fields[$key]) && $value !== "" ) {
            $anarry[] = $value . "%";
            $sql .= " " . $allowed_fields[$key] . " LIKE ? AND";
            $types .= $assosiated_types[$key];
        }  
   }

    $lastAndPos = strrpos($sql, "AND");

    // this deletes the and if there is no need for it
    if ($lastAndPos !== false) {
        $sql = substr_replace($sql, "", $lastAndPos, strlen(" AND "));
    }

    // this makes sure that it is a patient
    $sql .= "AND role_id = 1";

    // adds a limit to the patients pulled
    $sql .= " LIMIT $amountToPull";



    $conn = new Connection();
    $c = $conn->make_connection();

    // try {
    //     $selectedRows = selectQuery($c, $sql, $anarry, $types);
    // } catch (Throwable $e) {
    //     echo json_encode([
    //         "error" => true,
    //         "message" => $e->getMessage()
    //     ]);
    // }
    error_reporting(E_ALL);
    $val = ini_set("display_errors",1);

    // $sql = "SELECT * from users where first_name LIKE 'e%'";
    $rs = selectQuery($c,$sql,$anarry,$types);
    // $rs = selectQuery($c,$sql,[],"");

    // $object =[
    //     "selectedRows"=> $rs,
    //     "sql" => $sql,
    //     "parameters" => $anarry,
    //     "types" => $types,
    //     "error" => $val
    // ];




    echo json_encode($rs);


// Execute with your array of values



}



?>