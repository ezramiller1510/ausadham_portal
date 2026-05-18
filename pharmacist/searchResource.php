<?php
// Minimal endpoint for resource autocomplete.
// DON'T include admin_header or other HTML output here.

include_once __DIR__ . "/../config.php";
include BASE_PATH . "/Connection.php";

$conn = new Connection();
$c = $conn->make_connection();

$q = $_GET['q'] ?? '';
$q = "%" . $q . "%";

$sql = "SELECT resource_id, resource_name 
        FROM resources 
        WHERE resource_name LIKE ? 
        AND `status` = 'active'
        ORDER BY resource_name 
        LIMIT 10";

$stmt = $c->prepare($sql);
if (!$stmt) {
    header('Content-Type: application/json; charset=utf-8', true, 500);
    echo json_encode(['error' => $c->error]);
    exit;
}

$stmt->bind_param("s", $q);
$stmt->execute();
$result = $stmt->get_result();

$data = [];
while ($row = $result->fetch_assoc()) {
    $data[] = $row;
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode($data);
exit;
