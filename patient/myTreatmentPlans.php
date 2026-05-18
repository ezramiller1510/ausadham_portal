<?php
include "../layout/header.php";
include BASE_PATH . "/Connection.php";

$conn = new Connection();
$c = $conn->make_connection();

function render($file, $vars = []) {
    extract($vars); // turn array keys into variables
    include $file;
}
?>



<body>


    <?php 
        render("../Components/treatment_plan_component.php",[]);
    ?>



<?php include '../layout/footer.php'; ?>