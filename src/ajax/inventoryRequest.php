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

include "../../Connection.php";


header('Content-Type: application/json');

// Check if the request method is GET
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $conn = new Connection();
    $c = $conn->make_connection();

    // this gets all the availible resources of the form and resource_id
    $sql_inventory_grouped = "SELECT 
        rp.inventory_entry_id,
        rp.resource_id,
        rp.quantity,
        rp.buy_point,
        rp.sell_point,
        rp.supplier_id,
        rp.resource_type_id,
        rp.expiry_date,
        r.resource_name,
        rt.resource_type,
        s.supplier_name,
        (rp.quantity - COALESCE(SUM(ru.quantity), 0)) as available_quantity
    FROM resources_purchased rp
    JOIN resources r ON rp.resource_id = r.resource_id
    LEFT JOIN resource_forms rt ON rp.resource_type_id = rt.resource_type_id
    LEFT JOIN suppliers s ON rp.supplier_id = s.id
    LEFT JOIN resources_used ru ON rp.inventory_entry_id = ru.inventory_entry_id
    WHERE r.resource_id = ? AND rt.resource_type_id = ?

    GROUP BY rp.inventory_entry_id
    HAVING available_quantity > 0
    ORDER BY r.resource_id, rp.expiry_date ASC";

    $data = selectQuery($c,$sql_inventory_grouped,[$_POST["resource_id"],$_POST["resource_type_id"]],"ii");

    echo json_encode($data);

}
?>