<?php
ob_start();

require_once __DIR__ . '/../config.php';
session_start();

if (empty($_SESSION['role_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

include BASE_PATH . "/Connection.php";
$conn = new Connection();
$c = $conn->make_connection();

ob_clean();

$year  = isset($_GET['year'])  ? (int)$_GET['year']  : (int)date('Y');
$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');

// ── Fetch go-live date ────────────────────────────────────────────
$goLiveDate = null;
$goLiveResult = $c->query("SELECT go_live_date FROM launch_settings WHERE id = 1 LIMIT 1");
if ($goLiveResult && $goLiveRow = $goLiveResult->fetch_assoc()) {
    $goLiveDate = $goLiveRow['go_live_date'];
}

$goLiveGuard       = $goLiveDate ? "AND a.date >= '$goLiveDate'"       : '';
$goLiveGuardSimple = $goLiveDate ? "AND usage_date >= '$goLiveDate'"   : '';

$dailyQuery = "SELECT
        combined.day,
        SUM(combined.med_revenue)      as med_revenue,
        SUM(combined.pharmacy_revenue) as pharmacy_revenue,
        SUM(combined.treat_revenue)    as treat_revenue,
        SUM(combined.consult_revenue)  as consult_revenue
    FROM (
        SELECT
            DATE(a.date) as day,
            COALESCE(SUM(ru.med_revenue), 0)  as med_revenue,
            0                                  as pharmacy_revenue,
            COALESCE(SUM(th.treat_revenue), 0) as treat_revenue,
            COALESCE(SUM(apa.amount), 0)       as consult_revenue
        FROM appointments a
        LEFT JOIN (
            SELECT appointment_id, SUM(amount_paid) as med_revenue
            FROM resources_used
            WHERE usage_type = 'dispensed' AND is_expired = 'N' AND appointment_id IS NOT NULL
            GROUP BY appointment_id
        ) ru ON ru.appointment_id = a.appointment_id
        LEFT JOIN (
            SELECT appointment_id, SUM(treatment_price) as treat_revenue
            FROM treatment_history
            GROUP BY appointment_id
        ) th ON th.appointment_id = a.appointment_id
        LEFT JOIN appointment_pricing_adjustments apa
            ON apa.appointment_id = a.appointment_id AND apa.adjustment_type = 'consultation'
        WHERE YEAR(a.date) = ? AND MONTH(a.date) = ?
          AND a.appointment_state = 2
          $goLiveGuard
        GROUP BY DATE(a.date)

        UNION ALL

        SELECT
            DATE(usage_date) as day,
            0, SUM(amount_paid), 0, 0
        FROM resources_used
        WHERE usage_type = 'dispensed' AND is_expired = 'N'
          AND appointment_id IS NULL
          AND YEAR(usage_date) = ? AND MONTH(usage_date) = ?
          $goLiveGuardSimple
        GROUP BY DATE(usage_date)
    ) combined
    GROUP BY combined.day";

$stmt = $c->prepare($dailyQuery);
$stmt->bind_param("iiii", $year, $month, $year, $month);
$stmt->execute();
$result = $stmt->get_result();

$dailyProfitData = [];
$monthProfit = 0;
while ($row = $result->fetch_assoc()) {
    $dayNet = (float)$row['med_revenue'] + (float)$row['pharmacy_revenue'] + (float)$row['treat_revenue'] + (float)$row['consult_revenue'];
    $dailyProfitData[$row['day']] = $dayNet;
    $monthProfit += $dayNet;
}
$stmt->close();

header('Content-Type: application/json');
echo json_encode([
    'daily'       => $dailyProfitData,
    'month_total' => $monthProfit
]);
exit;