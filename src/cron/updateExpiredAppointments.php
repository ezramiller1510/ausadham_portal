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
    function updateQuery($c,$sql,$parameter,$typeString){
        $stmt = $c->prepare($sql);
        bindParamsFromArray($stmt, $typeString, $parameter);
        $stmt->execute();
    }

    $conn = new Connection();
    $c = $conn->make_connection();

    $updateAppointmentsSql = "
        UPDATE appointments
        SET appointment_state = 4
        WHERE appointment_state IN (0,1)
        AND appointment_date < CURDATE();
        ";
    updateQuery($c,$updateAppointmentsSql,[],"")


?>