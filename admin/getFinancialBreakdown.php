<?php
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

header('Content-Type: application/json');

$type  = $_GET['type']  ?? 'day';   // 'day' or 'month'
$date  = $_GET['date']  ?? '';       // YYYY-MM-DD  (day mode)
$year  = intval($_GET['year']  ?? date('Y'));
$month = intval($_GET['month'] ?? date('n'));

// Build the WHERE clause depending on mode
if ($type === 'day') {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        echo json_encode(['error' => 'Invalid date']);
        exit;
    }
    $apptDate    = "DATE(a.date) = '$date'";
    $simpleDate  = "DATE(usage_date) = '$date'";
    $purchDate   = "DATE(purchase_date) = '$date'";
    $label       = $date;
} else {
    $apptDate    = "YEAR(a.date) = $year AND MONTH(a.date) = $month";
    $simpleDate  = "YEAR(usage_date) = $year AND MONTH(usage_date) = $month";
    $purchDate   = "YEAR(purchase_date) = $year AND MONTH(purchase_date) = $month";
    $label       = date('F Y', mktime(0, 0, 0, $month, 1, $year));
}

// ── Helper: fetch payment_type breakdown ──────────────────────────
function payRows($result) {
    $out = ['cash' => 0, 'gpay' => 0, 'total' => 0];
    while ($row = $result->fetch_assoc()) {
        $pt  = strtolower($row['payment_type'] ?? '');
        $amt = (float)$row['total'];
        if ($pt === 'cash')      $out['cash'] += $amt;
        elseif ($pt === 'gpay') $out['gpay'] += $amt;
        $out['total'] += $amt;
    }
    return $out;
}

// ── 1. Consultation fees ──────────────────────────────────────────
$r = $c->query("SELECT apa.payment_type, COALESCE(SUM(apa.amount),0) as total
                FROM appointment_pricing_adjustments apa
                JOIN appointments a ON apa.appointment_id = a.appointment_id
                WHERE apa.adjustment_type = 'consultation'
                  AND a.appointment_state = 2
                  AND $apptDate
                GROUP BY apa.payment_type");
$consult = payRows($r);

// ── 2. Prescribed medications ─────────────────────────────────────
$r = $c->query("SELECT ru.payment_type, COALESCE(SUM(ru.amount_paid),0) as total
                FROM resources_used ru
                JOIN appointments a ON ru.appointment_id = a.appointment_id
                WHERE ru.usage_type = 'dispensed' AND ru.is_expired = 'N'
                  AND a.appointment_type = 'prescription'
                  AND a.appointment_state = 2
                  AND $apptDate
                GROUP BY ru.payment_type");
$prescMeds = payRows($r);

// ── 3. Pharmacy (walk-in) medications ────────────────────────────
$r = $c->query("SELECT payment_type, COALESCE(SUM(amount_paid),0) as total
                FROM resources_used
                WHERE usage_type = 'dispensed' AND is_expired = 'N'
                  AND appointment_id IS NULL
                  AND $simpleDate
                GROUP BY payment_type");
$pharmMeds = payRows($r);

// ── 4. Treatments ────────────────────────────────────────────────
$r = $c->query("SELECT th.payment_type, COALESCE(SUM(th.treatment_price),0) as total
                FROM treatment_history th
                JOIN appointments a ON th.appointment_id = a.appointment_id
                WHERE a.appointment_state = 2
                  AND $apptDate
                GROUP BY th.payment_type");
$treatments = payRows($r);

// ── 5. Medication purchases (deficit) ────────────────────────────
$r = $c->query("SELECT COALESCE(SUM(buy_point * quantity),0) as total
                FROM resources_purchased
                WHERE $purchDate");
$purchases = (float)$r->fetch_assoc()['total'];

// ── 6. Expired stock losses ───────────────────────────────────────
$r = $c->query("SELECT COALESCE(SUM(ru.quantity * rp.buy_point),0) as total
                FROM resources_used ru
                JOIN resources_purchased rp ON ru.inventory_entry_id = rp.inventory_entry_id
                WHERE ru.is_expired = 'Y'
                  AND $simpleDate");
$expiredLoss = (float)$r->fetch_assoc()['total'];

// ── 7. Discounts ─────────────────────────────────────────────────
$r = $c->query("SELECT COALESCE(SUM(apa.amount),0) as total
                FROM appointment_pricing_adjustments apa
                JOIN appointments a ON apa.appointment_id = a.appointment_id
                WHERE apa.adjustment_type = 'discount'
                  AND a.appointment_state = 2
                  AND $apptDate");
$discounts = (float)$r->fetch_assoc()['total'];

// ── Totals ────────────────────────────────────────────────────────
$totalRevenue  = $consult['total'] + $prescMeds['total'] + $pharmMeds['total'] + $treatments['total'];
$totalDeficits = $purchases + $expiredLoss + $discounts;
$netPosition   = $totalRevenue - $totalDeficits;

$totalCash = $consult['cash'] + $prescMeds['cash'] + $pharmMeds['cash'] + $treatments['cash'];
$totalGpay = $consult['gpay'] + $prescMeds['gpay'] + $pharmMeds['gpay'] + $treatments['gpay'];

echo json_encode([
    'label'        => $label,
    'consult'      => $consult,
    'presc_meds'   => $prescMeds,
    'pharm_meds'   => $pharmMeds,
    'treatments'   => $treatments,
    'purchases'    => $purchases,
    'expired_loss' => $expiredLoss,
    'discounts'    => $discounts,
    'total_revenue'  => $totalRevenue,
    'total_deficits' => $totalDeficits,
    'net_position'   => $netPosition,
    'total_cash'     => $totalCash,
    'total_gpay'     => $totalGpay,
]);