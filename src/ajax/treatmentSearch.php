<?php

function makeTheQuery($c, $sql, $parameter) {
    $stmt = $c->prepare($sql);
    if (!$stmt) {
        echo json_encode(['prepare_error' => $c->error, 'sql' => $sql]);
        exit;
    }
    if ($parameter != "") {
        $stmt->bind_param("s", $parameter);
    }
    if (!$stmt->execute()) {
        echo json_encode(['execute_error' => $stmt->error]);
        exit;
    }
    $result = $stmt->get_result();
    if (!$result) {
        echo json_encode(['get_result_error' => $stmt->error]);
        exit;
    }
    $values = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $values;
}
// this will get all the info of an appointment from appointment id, it could also find the user info,
// from the appointment id.
include "../../Connection.php";


header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
$total = [];

$conn = new Connection();
$c = $conn->make_connection();
$otherValue = "";

if ($_POST['action']=="medicine" ) {

    $sql = "SELECT
            p.resource_id,
            p.resource_type_id,
            p.purchased_quantity,
            p.resource_name,
            p.resource_type,
            COALESCE(u.used_quantity, 0) AS used_quantity,
            p.purchased_quantity - COALESCE(u.used_quantity, 0) AS available_quantity
        FROM (
            SELECT
                rp.resource_id,
                rp.resource_type_id,
                r.resource_name,
                rf.resource_type,
                SUM(rp.quantity) AS purchased_quantity
            FROM resources_purchased rp
            JOIN resources r ON rp.resource_id = r.resource_id
            JOIN resource_forms rf ON rp.resource_type_id = rf.resource_type_id
            GROUP BY 
                rp.resource_id,
                rp.resource_type_id,
                r.resource_name,
                rf.resource_type
        ) p
        LEFT JOIN (
            SELECT
                rp.resource_id,
                rp.resource_type_id,
                SUM(ru.quantity) AS used_quantity
            FROM resources_used ru
            JOIN resources_purchased rp
            ON ru.inventory_entry_id = rp.inventory_entry_id
            GROUP BY rp.resource_id, rp.resource_type_id
        ) u
        ON p.resource_id = u.resource_id
        AND p.resource_type_id = u.resource_type_id
        HAVING available_quantity > 0;";

    $total = makeTheQuery($c,$sql,"");



} elseif ($_POST['action']=="treatment") {
    $sql = "SELECT * FROM treatments";
    $total = makeTheQuery($c,$sql,"");
} else {
    
    $sql = "SELECT * FROM treatments WHERE treatment_name LIKE ?";
    $sqlResource = "SELECT * FROM resources WHERE resource_name LIKE ?";
    // Combine if forms are the same
    $sql_inventory_grouped= "SELECT
            p.resource_id,
            p.resource_type_id,
            p.purchased_quantity,
            COALESCE(u.used_quantity, 0) AS used_quantity,
            p.resource_name,
            p.resource_type,
            p.purchased_quantity - COALESCE(u.used_quantity, 0) AS available_quantity
        FROM (
            SELECT
                rp.resource_id,
                rp.resource_type_id,
                r.resource_name,
                rf.resource_type,
                SUM(rp.quantity) AS purchased_quantity
            FROM resources_purchased rp
            JOIN resources r ON rp.resource_id = r.resource_id
            JOIN resource_forms rf ON rp.resource_type_id = rf.resource_type_id
            GROUP BY 
                rp.resource_id,
                rp.resource_type_id,
                r.resource_name,
                rf.resource_type
        ) p
        LEFT JOIN (
            SELECT
                rp.resource_id,
                rp.resource_type_id,
                SUM(ru.quantity) AS used_quantity
            FROM resources_used ru
            JOIN resources_purchased rp
            ON ru.inventory_entry_id = rp.inventory_entry_id
            GROUP BY rp.resource_id, rp.resource_type_id
        ) u
        ON p.resource_id = u.resource_id
        AND p.resource_type_id = u.resource_type_id
        WHERE p.resource_name LIKE ?
        HAVING available_quantity > 0;";

    $search = $_POST["treatment"] . '%';
    

    $values = makeTheQuery($c,$sql,$search);
    $otherValue = makeTheQuery($c,$sql_inventory_grouped,$search);

    $total = array_merge($values, $otherValue);
}
echo json_encode($total);


}


?>