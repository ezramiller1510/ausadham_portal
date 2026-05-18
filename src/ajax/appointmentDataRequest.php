<?php
// this will get all the info of an appointment from appointment id, it could also find the user info,
// from the appointment id.
include "../../Connection.php";


header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $sql = "SELECT * FROM users JOIN appointments ON users.user_id = appointments.user_id WHERE appointment_id = ?";

    $conn = new Connection();
    $c = $conn->make_connection();


    $stmt = $c->prepare($sql);
    $stmt->bind_param("i",$_POST["appointmentId"]);
    $stmt->execute();
    $result = $stmt->get_result();
    $values = $result->fetch_all(MYSQLI_ASSOC);
    
    echo json_encode($values);

}


?>