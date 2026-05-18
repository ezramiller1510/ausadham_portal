<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

ob_start();

include "../layout/header.php";
include BASE_PATH . "/Connection.php";

$conn = new Connection();
$c = $conn->make_connection();


$filter = $_GET['filter'] ?? 'all';
// ==================== HANDLE GO-LIVE FORM ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['saveGoLive'])) {
    $goLiveDate = $_POST['golive_date'] ?? '';
    $openingBal = floatval($_POST['opening_balance'] ?? 0);
    $stmt = $c->prepare("INSERT INTO launch_settings (id, go_live_date, opening_balance, modified_at) 
                         VALUES (1, ?, ?, NOW()) 
                         ON DUPLICATE KEY UPDATE go_live_date = VALUES(go_live_date), opening_balance = VALUES(opening_balance), modified_at = NOW()");
    $stmt->bind_param("sd", $goLiveDate, $openingBal);
    $stmt->execute();
    $stmt->close();

    $filter = $_GET['filter'] ?? 'all';
    ob_end_clean();
    header('Location: ' . $_SERVER['PHP_SELF'] . '?filter=' . $filter . '&tab=' . ($_GET['tab'] ?? 'breakdown'));
    exit;
}

// ==================== FETCH GO-LIVE SETTINGS ====================
$goLiveDate     = null;
$openingBalance = 0.0;
$goLiveResult = $c->query("SELECT go_live_date, opening_balance FROM launch_settings WHERE id = 1 LIMIT 1");
if ($goLiveResult && $goLiveRow = $goLiveResult->fetch_assoc()) {
    $goLiveDate     = $goLiveRow['go_live_date'];
    $openingBalance = (float)$goLiveRow['opening_balance'];
}

// ==================== TIME FILTER ====================
// Build go-live guard — appended to every query
$goLiveGuard            = $goLiveDate ? "AND a.date >= '$goLiveDate'"                   : '';
$goLiveGuardSimple      = $goLiveDate ? "AND usage_date >= '$goLiveDate'"               : '';
$goLiveGuardPurchase    = $goLiveDate ? "AND purchase_date >= '$goLiveDate'"            : '';

$dateCondition          = $goLiveGuard;
$dateConditionSimple    = $goLiveGuardSimple;
$dateConditionPurchase  = $goLiveGuardPurchase;
$dateConditionTreatment = $goLiveGuard;

switch ($filter) {
    case '1m':
        $dateCondition          .= " AND a.date >= DATE_SUB(NOW(), INTERVAL 1 MONTH)";
        $dateConditionSimple    .= " AND usage_date >= DATE_SUB(NOW(), INTERVAL 1 MONTH)";
        $dateConditionPurchase  .= " AND purchase_date >= DATE_SUB(NOW(), INTERVAL 1 MONTH)";
        $dateConditionTreatment .= " AND a.date >= DATE_SUB(NOW(), INTERVAL 1 MONTH)";
        break;
    case '3m':
        $dateCondition          .= " AND a.date >= DATE_SUB(NOW(), INTERVAL 3 MONTH)";
        $dateConditionSimple    .= " AND usage_date >= DATE_SUB(NOW(), INTERVAL 3 MONTH)";
        $dateConditionPurchase  .= " AND purchase_date >= DATE_SUB(NOW(), INTERVAL 3 MONTH)";
        $dateConditionTreatment .= " AND a.date >= DATE_SUB(NOW(), INTERVAL 3 MONTH)";
        break;
    case '6m':
        $dateCondition          .= " AND a.date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)";
        $dateConditionSimple    .= " AND usage_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)";
        $dateConditionPurchase  .= " AND purchase_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)";
        $dateConditionTreatment .= " AND a.date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)";
        break;
    case '1y':
        $dateCondition          .= " AND a.date >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
        $dateConditionSimple    .= " AND usage_date >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
        $dateConditionPurchase  .= " AND purchase_date >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
        $dateConditionTreatment .= " AND a.date >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
        break;
    case '2y':
        $dateCondition          .= " AND a.date >= DATE_SUB(NOW(), INTERVAL 2 YEAR)";
        $dateConditionSimple    .= " AND usage_date >= DATE_SUB(NOW(), INTERVAL 2 YEAR)";
        $dateConditionPurchase  .= " AND purchase_date >= DATE_SUB(NOW(), INTERVAL 2 YEAR)";
        $dateConditionTreatment .= " AND a.date >= DATE_SUB(NOW(), INTERVAL 2 YEAR)";
        break;
}

// ==================== REVENUE: CONSULTATION FEES ====================
$consultQuery = "SELECT COALESCE(SUM(apa.amount), 0) as total
                 FROM appointment_pricing_adjustments apa
                 JOIN appointments a ON apa.appointment_id = a.appointment_id
                 WHERE apa.adjustment_type = 'consultation' AND a.appointment_state = 2 $dateCondition";
$consultResult = $c->query($consultQuery);
$consultRevenue = (float)$consultResult->fetch_assoc()['total'];

// ==================== REVENUE: MEDICATIONS SOLD (prescription appointments only) ====================
$medRevenueQuery = "SELECT COALESCE(SUM(ru.amount_paid), 0) as total
                    FROM resources_used ru
                    JOIN appointments a ON ru.appointment_id = a.appointment_id
                    WHERE ru.usage_type = 'dispensed' AND ru.is_expired = 'N'
                    AND a.appointment_type = 'prescription' AND a.appointment_state = 2 $dateCondition";
$medRevenueResult = $c->query($medRevenueQuery);
$medRevenue = (float)$medRevenueResult->fetch_assoc()['total'];

// ==================== REVENUE: PHARMACY (medications sold without appointment) ====================
$pharmacyRevenueQuery = "SELECT COALESCE(SUM(ru.amount_paid), 0) as total
                         FROM resources_used ru
                         WHERE ru.usage_type = 'dispensed' AND ru.is_expired = 'N'
                         AND ru.appointment_id IS NULL $dateConditionSimple";
$pharmacyRevenueResult = $c->query($pharmacyRevenueQuery);
$pharmacyRevenue = (float)$pharmacyRevenueResult->fetch_assoc()['total'];

// ==================== REVENUE: TREATMENTS ====================
$treatRevenueQuery = "SELECT COALESCE(SUM(th.treatment_price), 0) as total
                      FROM treatment_history th
                      JOIN appointments a ON th.appointment_id = a.appointment_id
                      WHERE a.appointment_state = 2 $dateCondition";
$treatRevenueResult = $c->query($treatRevenueQuery);
$treatRevenue = (float)$treatRevenueResult->fetch_assoc()['total'];

// Total revenue
$grossRevenue = $consultRevenue + $medRevenue + $pharmacyRevenue + $treatRevenue;
$netRevenue = $grossRevenue;

// ==================== DEFICITS: MEDICATION PURCHASES ====================
$medCostQuery = "SELECT COALESCE(SUM(rp.buy_point * rp.quantity), 0) as total
                 FROM resources_purchased rp
                 WHERE 1=1 $dateConditionPurchase";
$medCostResult = $c->query($medCostQuery);
$medCost = (float)$medCostResult->fetch_assoc()['total'];

// ==================== DEFICITS: DISCOUNTS ====================
$discountQuery = "SELECT COALESCE(SUM(apa.amount), 0) as total
                  FROM appointment_pricing_adjustments apa
                  JOIN appointments a ON apa.appointment_id = a.appointment_id
                  WHERE apa.adjustment_type = 'discount' AND a.appointment_state = 2 $dateCondition";
$discountTotal = (float)$c->query($discountQuery)->fetch_assoc()['total'];

// ==================== DEFICITS: EXPIRED STOCK VALUE LOST ====================
$expiredLossQuery = "SELECT COALESCE(SUM(ru.quantity * rp.buy_point), 0) as total
                     FROM resources_used ru
                     JOIN resources_purchased rp ON ru.inventory_entry_id = rp.inventory_entry_id
                     WHERE ru.is_expired = 'Y' $dateConditionSimple";
$expiredLossResult = $c->query($expiredLossQuery);
$expiredLoss = (float)$expiredLossResult->fetch_assoc()['total'];

$totalDeficits = $medCost + $discountTotal;

// ==================== OPENING BALANCE VISIBILITY ====================
$showOpeningBalance = false;
if ($goLiveDate && $openingBalance > 0) {
    $goLiveDateObj = new DateTime($goLiveDate);
    $now = new DateTime();
    
    switch ($filter) {
        case '1m': $cutoff = (new DateTime())->modify('-1 month');  break;
        case '3m': $cutoff = (new DateTime())->modify('-3 months'); break;
        case '6m': $cutoff = (new DateTime())->modify('-6 months'); break;
        case '1y': $cutoff = (new DateTime())->modify('-1 year');   break;
        case '2y': $cutoff = (new DateTime())->modify('-2 years');  break;
        default:   $cutoff = null; // 'all' — always show
    }
    
    $showOpeningBalance = ($cutoff === null || $goLiveDateObj >= $cutoff);
}

$netProfit = ($showOpeningBalance ? $openingBalance : 0) + $netRevenue - $totalDeficits;

// ==================== GENDER BREAKDOWN ====================
$genderQuery = "SELECT 
    u.gender,
    COALESCE(SUM(ru.med_revenue), 0) as med_revenue,
    COALESCE(SUM(th.treat_revenue), 0) as treat_revenue,
    COALESCE(SUM(apa.amount), 0) as consult_revenue
FROM appointments a
JOIN users u ON a.user_id = u.user_id
LEFT JOIN (
    SELECT appointment_id, SUM(amount_paid) as med_revenue
    FROM resources_used
    WHERE usage_type = 'dispensed' AND is_expired = 'N'
    GROUP BY appointment_id
) ru ON ru.appointment_id = a.appointment_id
LEFT JOIN (
    SELECT appointment_id, SUM(treatment_price) as treat_revenue
    FROM treatment_history
    GROUP BY appointment_id
) th ON th.appointment_id = a.appointment_id
LEFT JOIN appointment_pricing_adjustments apa
    ON apa.appointment_id = a.appointment_id AND apa.adjustment_type = 'consultation'
WHERE u.gender IS NOT NULL AND a.appointment_state = 2 $dateCondition
GROUP BY u.gender";

$genderResult = $c->query($genderQuery);
$genderData = ['M' => 0, 'F' => 0];
while ($row = $genderResult->fetch_assoc()) {
    $genderData[$row['gender']] = (float)$row['med_revenue'] + (float)$row['treat_revenue'] + (float)$row['consult_revenue'];
}

// ==================== AGE RANGE BREAKDOWN ====================
$ageQuery = "SELECT 
        CASE 
            WHEN TIMESTAMPDIFF(YEAR, u.dob, CURDATE()) < 18 THEN '0-17'
            WHEN TIMESTAMPDIFF(YEAR, u.dob, CURDATE()) BETWEEN 18 AND 35 THEN '18-35'
            WHEN TIMESTAMPDIFF(YEAR, u.dob, CURDATE()) BETWEEN 36 AND 50 THEN '36-50'
            WHEN TIMESTAMPDIFF(YEAR, u.dob, CURDATE()) BETWEEN 51 AND 65 THEN '51-65'
            ELSE '65+'
        END as age_range,
        COALESCE(SUM(ru.med_revenue), 0) as med_revenue,
        COALESCE(SUM(th.treat_revenue), 0) as treat_revenue,
        COALESCE(SUM(apa.amount), 0) as consult_revenue
    FROM appointments a
    JOIN users u ON a.user_id = u.user_id
    LEFT JOIN (
        SELECT appointment_id, SUM(amount_paid) as med_revenue
        FROM resources_used
        WHERE usage_type = 'dispensed' AND is_expired = 'N'
        GROUP BY appointment_id
    ) ru ON ru.appointment_id = a.appointment_id
    LEFT JOIN (
        SELECT appointment_id, SUM(treatment_price) as treat_revenue
        FROM treatment_history
        GROUP BY appointment_id
    ) th ON th.appointment_id = a.appointment_id
    LEFT JOIN appointment_pricing_adjustments apa
        ON apa.appointment_id = a.appointment_id AND apa.adjustment_type = 'consultation'
    WHERE u.dob IS NOT NULL AND a.appointment_state = 2 $dateCondition
    GROUP BY age_range
    ORDER BY FIELD(age_range, '0-17', '18-35', '36-50', '51-65', '65+')";
$ageResult = $c->query($ageQuery);
$ageData = ['0-17' => 0, '18-35' => 0, '36-50' => 0, '51-65' => 0, '65+' => 0];
while ($row = $ageResult->fetch_assoc()) {
    $ageData[$row['age_range']] = (float)$row['med_revenue'] + (float)$row['treat_revenue'] + (float)$row['consult_revenue'];
}

// ==================== TOP 3 GROSSING MEDICATIONS ====================
$topMedsQuery = "SELECT r.resource_name, COALESCE(SUM(ru.amount_paid), 0) as total_revenue, COUNT(*) as times_sold
                 FROM resources_used ru
                 JOIN resources_purchased rp ON ru.inventory_entry_id = rp.inventory_entry_id
                 JOIN resources r ON rp.resource_id = r.resource_id
                 JOIN appointments a ON ru.appointment_id = a.appointment_id
                 WHERE ru.usage_type = 'dispensed' AND ru.is_expired = 'N' AND a.appointment_state = 2 $dateCondition
                 GROUP BY r.resource_id, r.resource_name
                 ORDER BY total_revenue DESC
                 LIMIT 3";
$topMedsResult = $c->query($topMedsQuery);
$topMeds = [];
while ($row = $topMedsResult->fetch_assoc()) { $topMeds[] = $row; }

// ==================== TOP 3 GROSSING TREATMENTS ====================
$topTreatsQuery = "SELECT t.treatment_name, COALESCE(SUM(th.treatment_price), 0) as total_revenue, COUNT(*) as times_applied
                   FROM treatment_history th
                   JOIN treatment_plan tp ON th.treatment_plan_id = tp.treatment_plan_id
                   JOIN treatments t ON tp.treatment_id = t.treatment_id
                   JOIN appointments a ON th.appointment_id = a.appointment_id
                   WHERE a.appointment_state = 2 $dateCondition
                   GROUP BY t.treatment_id, t.treatment_name
                   ORDER BY total_revenue DESC
                   LIMIT 3";
$topTreatsResult = $c->query($topTreatsQuery);
$topTreats = [];
while ($row = $topTreatsResult->fetch_assoc()) { $topTreats[] = $row; }

// ==================== BOTTOM 3 GROSSING MEDICATIONS ====================
$bottomMedsQuery = "SELECT r.resource_name, COALESCE(SUM(ru.amount_paid), 0) as total_revenue, COUNT(*) as times_sold
                    FROM resources_used ru
                    JOIN resources_purchased rp ON ru.inventory_entry_id = rp.inventory_entry_id
                    JOIN resources r ON rp.resource_id = r.resource_id
                    JOIN appointments a ON ru.appointment_id = a.appointment_id
                    WHERE ru.usage_type = 'dispensed' AND ru.is_expired = 'N' AND a.appointment_state = 2 $dateCondition
                    GROUP BY r.resource_id, r.resource_name
                    ORDER BY total_revenue ASC
                    LIMIT 3";
$bottomMedsResult = $c->query($bottomMedsQuery);
$bottomMeds = [];
while ($row = $bottomMedsResult->fetch_assoc()) { $bottomMeds[] = $row; }

// ==================== BOTTOM 3 GROSSING TREATMENTS ====================
$bottomTreatsQuery = "SELECT t.treatment_name, COALESCE(SUM(th.treatment_price), 0) as total_revenue, COUNT(*) as times_applied
                      FROM treatment_history th
                      JOIN treatment_plan tp ON th.treatment_plan_id = tp.treatment_plan_id
                      JOIN treatments t ON tp.treatment_id = t.treatment_id
                      JOIN appointments a ON th.appointment_id = a.appointment_id
                      WHERE a.appointment_state = 2 $dateCondition
                      GROUP BY t.treatment_id, t.treatment_name
                      ORDER BY total_revenue ASC
                      LIMIT 3";
$bottomTreatsResult = $c->query($bottomTreatsQuery);
$bottomTreats = [];
while ($row = $bottomTreatsResult->fetch_assoc()) { $bottomTreats[] = $row; }

// ==================== TOP 3 GROSSING SUPPLIERS ====================
$topSuppliersQuery = "SELECT s.supplier_name, COALESCE(SUM(ru.amount_paid), 0) as total_revenue
                      FROM resources_used ru
                      JOIN resources_purchased rp ON ru.inventory_entry_id = rp.inventory_entry_id
                      JOIN suppliers s ON rp.supplier_id = s.id
                      JOIN appointments a ON ru.appointment_id = a.appointment_id
                      WHERE ru.usage_type = 'dispensed' AND ru.is_expired = 'N' AND a.appointment_state = 2 $dateCondition
                      GROUP BY s.id, s.supplier_name
                      ORDER BY total_revenue DESC
                      LIMIT 3";
$topSuppliersResult = $c->query($topSuppliersQuery);
$topSuppliers = [];
while ($row = $topSuppliersResult->fetch_assoc()) { $topSuppliers[] = $row; }

// ==================== BOTTOM 3 GROSSING SUPPLIERS ====================
$bottomSuppliersQuery = "SELECT s.supplier_name, COALESCE(SUM(ru.amount_paid), 0) as total_revenue
                         FROM resources_used ru
                         JOIN resources_purchased rp ON ru.inventory_entry_id = rp.inventory_entry_id
                         JOIN suppliers s ON rp.supplier_id = s.id
                         JOIN appointments a ON ru.appointment_id = a.appointment_id
                         WHERE ru.usage_type = 'dispensed' AND ru.is_expired = 'N' AND a.appointment_state = 2 $dateCondition
                         GROUP BY s.id, s.supplier_name
                         ORDER BY total_revenue ASC
                         LIMIT 3";
$bottomSuppliersResult = $c->query($bottomSuppliersQuery);
$bottomSuppliers = [];
while ($row = $bottomSuppliersResult->fetch_assoc()) { $bottomSuppliers[] = $row; }

// ==================== PRESCRIPTION / TREATMENT / PHARMACY SPLIT ====================
$prescSplit   = $medRevenue;
$treatSplit   = $treatRevenue;
$pharmacySplit = $pharmacyRevenue;

// ==================== CASH / GPAY SPLIT ====================
$medPayQuery = "SELECT payment_type, COALESCE(SUM(amount_paid), 0) as total
                FROM resources_used ru
                WHERE ru.usage_type = 'dispensed' AND ru.is_expired = 'N'
                AND ru.payment_type IS NOT NULL
                $dateConditionSimple
                GROUP BY payment_type";
$medPayResult = $c->query($medPayQuery);
$cashTotal = 0;
$gpayTotal = 0;
while ($row = $medPayResult->fetch_assoc()) {
    if ($row['payment_type'] === 'cash') $cashTotal += (float)$row['total'];
    else if ($row['payment_type'] === 'gpay') $gpayTotal += (float)$row['total'];
}

$treatPayQuery = "SELECT th.payment_type, COALESCE(SUM(th.treatment_price), 0) as total
                  FROM treatment_history th
                  JOIN appointments a ON th.appointment_id = a.appointment_id
                  WHERE a.appointment_state = 2 $dateCondition
                  GROUP BY th.payment_type";
$treatPayResult = $c->query($treatPayQuery);
while ($row = $treatPayResult->fetch_assoc()) {
    if ($row['payment_type'] === 'cash') $cashTotal += (float)$row['total'];
    else if ($row['payment_type'] === 'gpay') $gpayTotal += (float)$row['total'];
}

$consultPayQuery = "SELECT apa.payment_type, COALESCE(SUM(apa.amount), 0) as total
                    FROM appointment_pricing_adjustments apa
                    JOIN appointments a ON apa.appointment_id = a.appointment_id
                    WHERE apa.adjustment_type = 'consultation' AND a.appointment_state = 2 $dateCondition
                    GROUP BY apa.payment_type";
$consultPayResult = $c->query($consultPayQuery);
while ($row = $consultPayResult->fetch_assoc()) {
    if ($row['payment_type'] === 'cash') $cashTotal += (float)$row['total'];
    else if ($row['payment_type'] === 'gpay') $gpayTotal += (float)$row['total'];
}
$paymentTypeTotal = $cashTotal + $gpayTotal;
$cashPct    = $paymentTypeTotal > 0 ? round(($cashTotal   / $paymentTypeTotal) * 100, 1) : 0;
$gpayPct    = $paymentTypeTotal > 0 ? round(($gpayTotal   / $paymentTypeTotal) * 100, 1) : 0;

// ==================== MONTHLY RECAPS ====================
$currentYear = date('Y');
$goLiveGuardMonthly       = $goLiveDate ? "AND a.date >= '$goLiveDate'"     : '';
$goLiveGuardMonthlySimple = $goLiveDate ? "AND usage_date >= '$goLiveDate'" : '';

$monthlyQuery = "SELECT
        combined.month,
        SUM(combined.med_revenue)      as med_revenue,
        SUM(combined.pharmacy_revenue) as pharmacy_revenue,
        SUM(combined.treat_revenue)    as treat_revenue,
        SUM(combined.consult_revenue)  as consult_revenue
    FROM (
        SELECT
            MONTH(a.date) as month,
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
        WHERE YEAR(a.date) = ? AND a.appointment_state = 2
          $goLiveGuardMonthly
        GROUP BY MONTH(a.date)

        UNION ALL

        SELECT
            MONTH(usage_date) as month,
            0, SUM(amount_paid), 0, 0
        FROM resources_used
        WHERE usage_type = 'dispensed' AND is_expired = 'N'
          AND appointment_id IS NULL
          AND YEAR(usage_date) = ?
          $goLiveGuardMonthlySimple
        GROUP BY MONTH(usage_date)
    ) combined
    GROUP BY combined.month
    ORDER BY combined.month ASC";
$monthlyStmt = $c->prepare($monthlyQuery);
$monthlyStmt->bind_param("ii", $currentYear, $currentYear);
$monthlyStmt->execute();
$monthlyResult = $monthlyStmt->get_result();

$monthlyData = array_fill(1, 12, 0);
$yearlyTotal = 0;
while ($row = $monthlyResult->fetch_assoc()) {
    $monthNet = (float)$row['med_revenue'] + (float)$row['pharmacy_revenue'] + (float)$row['treat_revenue'] + (float)$row['consult_revenue'];
    $monthlyData[(int)$row['month']] = $monthNet;
    $yearlyTotal += $monthNet;
}
$monthlyStmt->close();

// ==================== MONTHLY DEFICITS PER MONTH ====================
$monthlyMedCostQuery = "SELECT MONTH(purchase_date) as month, 
                                COALESCE(SUM(buy_point * quantity), 0) as total
                         FROM resources_purchased
                         WHERE YEAR(purchase_date) = {$currentYear}
                         " . ($goLiveDate ? "AND purchase_date >= '$goLiveDate'" : "") . "
                         GROUP BY MONTH(purchase_date)";
$monthlyMedCostResult = $c->query($monthlyMedCostQuery);
while ($row = $monthlyMedCostResult->fetch_assoc()) {
    $m = (int)$row['month'];
    $monthlyData[$m] -= (float)$row['total'];
}

$monthlyDiscountQuery = "SELECT MONTH(a.date) as month,
                                 COALESCE(SUM(apa.amount), 0) as total
                          FROM appointment_pricing_adjustments apa
                          JOIN appointments a ON apa.appointment_id = a.appointment_id
                          WHERE apa.adjustment_type = 'discount'
                            AND a.appointment_state = 2
                            AND YEAR(a.date) = {$currentYear}
                          " . ($goLiveDate ? "AND a.date >= '$goLiveDate'" : "") . "
                          GROUP BY MONTH(a.date)";
$monthlyDiscountResult = $c->query($monthlyDiscountQuery);
while ($row = $monthlyDiscountResult->fetch_assoc()) {
    $m = (int)$row['month'];
    $monthlyData[$m] -= (float)$row['total'];
}

// ==================== YEARLY DEFICITS ====================
$yearlyMedCostQuery = "SELECT COALESCE(SUM(rp.buy_point * rp.quantity), 0) as total
                       FROM resources_purchased rp
                       WHERE YEAR(purchase_date) = {$currentYear}
                       " . ($goLiveDate ? "AND purchase_date >= '$goLiveDate'" : "");
$yearlyMedCost = (float)$c->query($yearlyMedCostQuery)->fetch_assoc()['total'];

$yearlyDiscountQuery = "SELECT COALESCE(SUM(apa.amount), 0) as total
                        FROM appointment_pricing_adjustments apa
                        JOIN appointments a ON apa.appointment_id = a.appointment_id
                        WHERE apa.adjustment_type = 'discount'
                          AND a.appointment_state = 2
                          AND YEAR(a.date) = {$currentYear}
                        " . ($goLiveDate ? "AND a.date >= '$goLiveDate'" : "");
$yearlyDiscount = (float)$c->query($yearlyDiscountQuery)->fetch_assoc()['total'];

$yearlyTotal = array_sum($monthlyData);

function fmt($n) { return '₹' . number_format(abs($n), 2); }

$monthNames = ['January','February','March','April','May','June','July','August','September','October','November','December'];

// Medication split percentages
$medTotal = $prescSplit + $pharmacySplit;
$rxPct    = $medTotal > 0 ? round(($prescSplit   / $medTotal) * 100, 1) : 0;
$phPct    = $medTotal > 0 ? round(($pharmacySplit / $medTotal) * 100, 1) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Sharp" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.19/index.global.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <title>Financial Overview</title>
<style>
/* ── Tab panels ── */
.tab-panel { display: none; }
.tab-panel.active { display: block; }

.fin-grid {
    display: grid;
    grid-template-columns: 1fr 360px;
    grid-template-rows: auto auto auto auto;
    gap: 20px;
    align-items: stretch;
}

.fin-cell {
    display: flex;
    flex-direction: column;
}
.fin-card {
    flex: 1;
    background: #fff;
    border: 1px solid #dee2e6;
    border-radius: 8px;
    padding: 20px;
    display: flex;
    flex-direction: column;
}

.card-head {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.875rem;
    font-weight: 600;
    color: #212529;
    margin-bottom: 16px;
    padding-bottom: 12px;
    border-bottom: 1px solid #f0f0f0;
    flex-shrink: 0;
}
.card-head .material-icons-sharp { font-size: 1rem; color: #0c3c8f; }

.stat-box {
    background: #f8f9fa;
    border-radius: 6px;
    padding: 14px 16px;
    border-left: 3px solid #dee2e6;
    flex: 1;
}
.stat-box.profit  { border-left-color: #198754; }
.stat-box.deficit { border-left-color: #dc3545; }
.stat-box.net     { border-left-color: #ff9f43; }
.stat-label { font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.06em; color: #6c757d; margin-bottom: 4px; font-weight: 600; }
.stat-value { font-size: 1.2rem; font-weight: 700; line-height: 1.1; }
.stat-value.positive { color: #198754; }
.stat-value.negative { color: #dc3545; }
.stat-sub   { font-size: 0.68rem; color: #6c757d; margin-top: 3px; }

.rev-list { list-style: none; padding: 0; margin: 0; }
.rev-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px 0;
    border-bottom: 1px solid #f0f0f0;
    font-size: 0.85rem;
}
.rev-item:last-child { border-bottom: none; }
.rev-label { display: flex; align-items: center; gap: 8px; color: #495057; }
.rev-dot   { width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; }
.rev-amount { font-weight: 600; }
.rev-item.total-row { margin-top: 4px; padding-top: 12px; border-top: 1px solid #dee2e6; border-bottom: none; }
.rev-item.total-row .rev-label { font-weight: 700; color: #212529; font-size: 0.875rem; }
.rev-item.total-row .rev-amount { font-size: 0.95rem; }

.sec-div {
    font-size: 0.65rem;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: #adb5bd;
    font-weight: 700;
    margin: 14px 0 8px;
    padding-bottom: 6px;
    border-bottom: 1px solid #f0f0f0;
}
.sec-div:first-child { margin-top: 0; }

.chart-wrap { flex: 1; min-height: 0; }

.sidebar-title {
    font-size: 0.65rem;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: #adb5bd;
    font-weight: 700;
    margin-bottom: 8px;
}

.yearly-amount { font-size: 1.5rem; font-weight: 700; line-height: 1; }

.month-list { list-style: none; padding: 0; margin: 0; flex: 1; overflow: hidden; }
.month-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 5px 0;
    border-bottom: 1px solid #f5f5f5;
    font-size: 0.82rem;
}
.month-item:last-child { border-bottom: none; }
.month-item.current-month .month-name { color: #0c3c8f; font-weight: 700; }
.month-amount { font-weight: 600; }
.month-amount.pos  { color: #198754; }
.month-amount.neg  { color: #dc3545; }
.month-amount.zero { color: #adb5bd; }

.split-item {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 6px 0;
    border-bottom: 1px solid #f5f5f5;
    font-size: 0.83rem;
}
.split-item:last-child { border-bottom: none; }
.split-dot   { width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0; }
.split-label { flex: 1; color: #495057; }
.split-amount { font-weight: 600; }

.info-stat { font-size: 1.15rem; font-weight: 700; }

@media (max-width: 1100px) {
    .fin-grid { grid-template-columns: 1fr; }
    .fin-cell.sidebar { order: -1; }
}

.btn { border-radius: 0.375rem !important; }
.btn:focus, .btn:active, .btn:focus-active, .btn:focus-visible {
    box-shadow: none !important;
}
.btn-outline-secondary { border-width: 1px !important; }
.btn-primary { border-width: 1px !important; }
.btn:focus, .btn:active, .btn:focus-visible { box-shadow: none !important; }

/* ════ Calendar styles ════ */
.fc-daygrid-event { display: none; }
.fc .fc-toolbar-title { font-size: 1.4rem; font-weight: 700; }
.fc .fc-button-primary { background-color: #0c3c8f !important; border-color: #0c3c8f !important; }
.fc .fc-button-primary:hover { background-color: #0a3278 !important; border-color: #0a3278 !important; }
.fc .fc-button-primary:disabled { background-color: #0c3c8f !important; opacity: .65; }
.fc-col-header-cell-cushion { color: #0c3c8f !important; font-weight: 600; text-decoration: none; }
.fc-daygrid-day-number { color: #212529 !important; text-decoration: none; }
.fc-theme-standard td, .fc-theme-standard th { border-color: #dee2e6 !important; }
.fc-day-today { background-color: #f3f685 !important; }
.day-profit-badge {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    font-size: 13px;
    font-weight: 700;
    line-height: 1;
    pointer-events: none;
}
.fc-daygrid-day:hover .fc-daygrid-day-frame {
    outline: 2px solid #0c3c8f;
    outline-offset: -2px;
    filter: brightness(0.92);
}
</style>
</head>
<body class="bg-light">

<div class="container-xl py-4 px-4">

    <!-- Page title -->
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <h4 class="mb-0 fw-semibold">
            <span class="material-icons-sharp align-middle me-1" style="font-size:1.4rem;">bar_chart</span>
            Financial Overview
        </h4>
        <small class="text-muted"><?php echo date('F j, Y'); ?></small>
    </div>

    <!-- Tabs -->
    <ul class="nav nav-tabs mb-0" id="finTabs">
        <li class="nav-item">
            <a class="nav-link active" data-tab="breakdown" href="#" onclick="switchTab('breakdown'); return false;">Breakdown</a>
        </li>
        <li class="nav-item">
            <a class="nav-link" data-tab="calendar" href="#" onclick="switchTab('calendar'); return false;">Calendar</a>
        </li>
    </ul>

    <!-- Filter bar -->
    <div class="bg-white border border-top-0 rounded-bottom mb-4 px-3 py-2" id="filterBar">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <small class="text-muted me-1">Period:</small>
            <?php
            $filters = ['1m'=>'Last Month','3m'=>'Last 3 Months','6m'=>'Last 6 Months','1y'=>'Last Year','2y'=>'Last 2 Years','all'=>'All Time'];
            foreach ($filters as $key => $label):
                $active = ($filter === $key || ($key === 'all' && ($filter === '' || $filter === 'all'))) ? 'btn-primary' : 'btn-outline-secondary';
            ?>
            <button class="btn btn-sm <?= $active ?>" onclick="applyFilter('<?= $key ?>')"><?= $label ?></button>
            <?php endforeach; ?>

            <div class="ms-auto">
                <button class="btn btn-sm btn-outline-secondary d-flex align-items-center gap-1"
                        data-bs-toggle="modal" data-bs-target="#goLiveModal">
                    <span class="material-icons-sharp" style="font-size:0.9rem;">rocket_launch</span>
                    <?= $goLiveDate ? 'Go-Live: ' . date('M j, Y', strtotime($goLiveDate)) : 'Set Go-Live' ?>
                </button>
            </div>
        </div>
    </div>


    <!-- ════════════════════════════════════════════
         BREAKDOWN TAB
    ════════════════════════════════════════════ -->
    <div class="tab-panel active" id="tab-breakdown">

        <div class="fin-grid">

            <!-- LEFT: summary card -->
            <div class="fin-cell">
                <div class="fin-card">
                    <div class="card-head">
                        <span class="material-icons-sharp">account_balance_wallet</span>
                        Revenue &amp; Deficit Summary
                    </div>

                    <div class="d-flex gap-3 mb-4">
                        <?php if ($showOpeningBalance): ?>
                            <div class="stat-box" style="border-left-color:#0c3c8f;">
                                <div class="stat-label">Opening Balance</div>
                                <div class="stat-value" style="color:#0c3c8f;"><?= fmt($openingBalance) ?></div>
                                <div class="stat-sub">As of <?= date('M j, Y', strtotime($goLiveDate)) ?></div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="d-flex gap-3 mb-4">
                        <div class="stat-box profit">
                            <div class="stat-label">Gross Revenue</div>
                            <div class="stat-value positive"><?= fmt($grossRevenue) ?></div>
                            <div class="stat-sub">All revenue sources</div>
                        </div>
                        <div class="stat-box deficit">
                            <div class="stat-label">Total Deficits</div>
                            <div class="stat-value negative"><?= fmt($totalDeficits) ?></div>
                            <div class="stat-sub">Medication purchases</div>
                        </div>
                        <div class="stat-box net">
                            <div class="stat-label">Current Position</div>
                            <div class="stat-value <?= $netProfit >= 0 ? 'positive' : 'negative' ?>"><?= ($netProfit < 0 ? '-' : '') . fmt($netProfit) ?></div>
                            <div class="stat-sub"><?= $showOpeningBalance ? 'Opening balance + revenue − costs' : 'Revenue − costs' ?></div>
                        </div>
                    </div>

                    <div class="sec-div">Revenue Breakdown</div>
                    <ul class="rev-list">
                        <?php if ($showOpeningBalance): ?>
                        <li class="rev-item">
                            <span class="rev-label"><span class="rev-dot" style="background:#0c3c8f;"></span>Opening Balance <small class="text-muted ms-1">(<?= date('M j, Y', strtotime($goLiveDate)) ?>)</small></span>
                            <span class="rev-amount" style="color:#0c3c8f;"><?= fmt($openingBalance) ?></span>
                        </li>
                        <?php endif; ?>
                        <li class="rev-item">
                            <span class="rev-label"><span class="rev-dot" style="background:#8b5cf6;"></span>Consultation Fees</span>
                            <span class="rev-amount" style="color:#8b5cf6;"><?= fmt($consultRevenue) ?></span>
                        </li>
                        <li class="rev-item">
                            <span class="rev-label"><span class="rev-dot" style="background:#0d6efd;"></span>Medications (Prescribed)</span>
                            <span class="rev-amount" style="color:#0d6efd;"><?= fmt($medRevenue) ?></span>
                        </li>
                        <li class="rev-item">
                            <span class="rev-label"><span class="rev-dot" style="background:#fd7e14;"></span>Medications (Pharmacy)</span>
                            <span class="rev-amount" style="color:#fd7e14;"><?= fmt($pharmacyRevenue) ?></span>
                        </li>
                        <li class="rev-item">
                            <span class="rev-label"><span class="rev-dot" style="background:#198754;"></span>Treatments</span>
                            <span class="rev-amount" style="color:#198754;"><?= fmt($treatRevenue) ?></span>
                        </li>
                        <li class="rev-item total-row">
                            <span class="rev-label">Total Revenue</span>
                            <span class="rev-amount positive"><?= fmt($grossRevenue + ($showOpeningBalance ? $openingBalance : 0)) ?></span>
                        </li>
                    </ul>

                    <div class="sec-div" style="margin-top:16px;">Deficit Breakdown</div>
                   <ul class="rev-list">
                        <li class="rev-item">
                            <span class="rev-label"><span class="rev-dot" style="background:#dc3545;"></span>Medication Purchases</span>
                            <span class="rev-amount" style="color:#dc3545;">− <?= fmt($medCost) ?></span>
                        </li>
                        <li class="rev-item">
                            <span class="rev-label"><span class="rev-dot" style="background:#fd7e14;"></span>Discounts Given</span>
                            <span class="rev-amount" style="color:#fd7e14;">− <?= fmt($discountTotal) ?></span>
                        </li>
                        <li class="rev-item total-row">
                            <span class="rev-label">Total Deficits</span>
                            <span class="rev-amount negative">− <?= fmt($totalDeficits) ?></span>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- RIGHT: Running Total + Monthly Recap -->
            <div class="fin-cell sidebar">
                <div class="fin-card">
                    <div class="sidebar-title"><?= date('Y') ?> Running Profit</div>
                    <div class="yearly-amount <?= $yearlyTotal >= 0 ? 'text-success' : 'text-danger' ?> mb-1">
                        <?= ($yearlyTotal < 0 ? '-' : '') . fmt($yearlyTotal) ?>
                    </div>
                    <small class="text-muted mb-3 d-block" style="font-size:0.75rem;">Through <?= $monthNames[date('n')-1] ?> <?= date('Y') ?></small>

                    <hr class="my-2">

                    <div class="sidebar-title mt-2">Monthly Recap — <?= date('Y') ?></div>
                    <ul class="month-list">
                        <?php
                        $currentMonth = (int)date('n');
                        foreach ($monthNames as $i => $mName):
                            $mNum = $i + 1;
                            $mVal = $monthlyData[$mNum] ?? 0;
                            $isCurrent = ($mNum === $currentMonth);
                            $isFuture  = ($mNum > $currentMonth);
                        ?>
                        <li class="month-item <?= $isCurrent ? 'current-month' : '' ?>">
                            <span class="month-name"><?= $mName ?></span>
                            <?php if ($isFuture): ?>
                                <span class="month-amount zero">—</span>
                            <?php elseif ($mVal > 0): ?>
                                <span class="month-amount pos"><?= fmt($mVal) ?></span>
                            <?php elseif ($mVal < 0): ?>
                                <span class="month-amount neg">-<?= fmt($mVal) ?></span>
                            <?php else: ?>
                                <span class="month-amount zero">₹0.00</span>
                            <?php endif; ?>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>


            <!-- ROW 2: Revenue by Source | Medication Split -->
            <div class="fin-cell">
                <div class="fin-card">
                    <div class="card-head">
                        <span class="material-icons-sharp">bar_chart</span>
                        Revenue by Source
                    </div>
                    <div class="chart-wrap">
                        <canvas id="revenueSourceChart"></canvas>
                    </div>
                </div>
            </div>

            <div class="fin-cell sidebar">
                <div class="fin-card">
                    <div class="card-head">
                        <span class="material-icons-sharp">pie_chart</span>
                        Medication Revenue Split
                    </div>
                    <div class="chart-wrap mb-3">
                        <canvas id="splitChart"></canvas>
                    </div>
                    <div class="split-item">
                        <span class="split-dot" style="background:#0d6efd;"></span>
                        <span class="split-label">Prescribed Medications</span>
                        <span class="split-amount"><?= fmt($prescSplit) ?> <small class="text-muted fw-normal"><?= $rxPct ?>%</small></span>
                    </div>
                    <div class="split-item">
                        <span class="split-dot" style="background:#fd7e14;"></span>
                        <span class="split-label">Pharmacy (walk-in)</span>
                        <span class="split-amount"><?= fmt($pharmacySplit) ?> <small class="text-muted fw-normal"><?= $phPct ?>%</small></span>
                    </div>
                </div>
            </div>


            <!-- ROW 3: Gender | Payment Methods -->
            <div class="fin-cell">
                <div class="fin-card">
                    <div class="card-head">
                        <span class="material-icons-sharp">people</span>
                        Revenue by Gender
                    </div>
                    <div class="chart-wrap">
                        <canvas id="genderChart"></canvas>
                    </div>
                </div>
            </div>

            <div class="fin-cell sidebar">
                <div class="fin-card">
                    <div class="card-head">
                        <span class="material-icons-sharp">payments</span>
                        Payment Methods
                    </div>
                    <div class="chart-wrap">
                        <canvas id="payChart"></canvas>
                    </div>
                    <div class="split-item">
                        <span class="split-dot" style="background:#0d6efd;"></span>
                        <span class="split-label">Cash</span>
                        <span class="split-amount"><?= fmt($cashTotal) ?> <small class="text-muted fw-normal"><?= $cashPct ?>%</small></span>
                    </div>
                    <div class="split-item">
                        <span class="split-dot" style="background:#fd7e14;"></span>
                        <span class="split-label">Gpay</span>
                        <span class="split-amount"><?= fmt($gpayTotal) ?> <small class="text-muted fw-normal"><?= $gpayPct ?>%</small></span>
                    </div>
                </div>
            </div>


            <!-- ROW 4: Age Range | Discounts & Expiry -->
            <div class="fin-cell">
                <div class="fin-card">
                    <div class="card-head">
                        <span class="material-icons-sharp">elderly</span>
                        Revenue by Age Range
                    </div>
                    <div class="chart-wrap">
                        <canvas id="ageChart"></canvas>
                    </div>
                </div>
            </div>

            <div class="fin-cell sidebar">
                <div class="fin-card">
                    <div class="card-head">
                        <span class="material-icons-sharp">warning_amber</span>
                        Discounts and Expiry
                    </div>
                    <div class="d-flex flex-column gap-3 flex-fill justify-content-center">
                        <div class="text-center">
                            <div class="sidebar-title mb-1">Discounts Given</div>
                            <div class="info-stat" style="color:#fd7e14;">−<?= fmt($discountTotal) ?></div>
                            <small class="text-muted" style="font-size:0.7rem;">Applied to appointments</small>
                        </div>
                        <hr class="my-0">
                        <div class="text-center">
                            <div class="sidebar-title mb-1">Expiry Losses</div>
                            <div class="info-stat text-danger">−<?= fmt($expiredLoss) ?></div>
                            <small class="text-muted" style="font-size:0.7rem;">Stock Lost due to Expiry</small>
                        </div>
                    </div>
                </div>
            </div>

        </div><!-- /fin-grid -->

        <div class="alert alert-warning py-2 px-3 d-flex align-items-center gap-2 mt-4" style="font-size:0.8rem;">
            <span class="material-icons-sharp" style="font-size:1rem;">info</span>
            Figures reflect revenue from consultations, medications, and treatments. Operational costs such as payroll and utilities are not included.
        </div>

    </div><!-- /tab-breakdown -->


    <!-- ════════════════════════════════════════════
         CALENDAR TAB
    ════════════════════════════════════════════ -->
    <div class="tab-panel" id="tab-calendar">

        <div class="d-flex mt-3 align-items-center justify-content-between flex-wrap gap-2 mb-3">
            <div>
                <div class="text-muted small mb-1">Monthly Revenue</div>
                <span id="calMonthProfit" class="fw-bold" style="font-size:2rem;line-height:1;">₹0.00</span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="text-muted small">Jump to:</span>
                <select id="calMonthSelect" class="form-select form-select-sm" style="width:auto;"></select>
                <select id="calYearSelect"  class="form-select form-select-sm" style="width:auto;"></select>
                <button onclick="goToCalDate()" class="btn btn-sm btn-primary">Go</button>
            </div>
        </div>

        <div class="bg-white border rounded p-3">
            <div id="finCalendar"></div>
        </div>

    </div><!-- /tab-calendar -->

</div><!-- /container -->

<!-- GO-LIVE MODAL -->
<div class="modal fade" id="goLiveModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold d-flex align-items-center gap-2">
                        <span class="material-icons-sharp" style="font-size:1.1rem;color:#0c3c8f;">rocket_launch</span>
                        Go-Live Settings
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body pt-2">
                    <div class="alert alert-warning px-3" style="font-size:0.8rem;">
                        Set the date your clinic went live and your opening cash balance. 
                        Financial tracking will only include data from this date onwards. 
                        <strong>Opening balance should reflect cash on hand only — not inventory value.</strong>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Go-Live Date</label>
                        <input type="date" class="form-control" name="golive_date" 
                               max="<?= date('Y-m-d') ?>"
                               value="<?= htmlspecialchars($goLiveDate ?? '', ENT_QUOTES) ?>" required>
                        <small class="text-muted">All data before this date will be excluded from financial tracking.</small>
                    </div>
                    <div class="mb-1">
                        <label class="form-label fw-semibold small">Opening Cash Balance (₹)</label>
                        <input type="number" class="form-control" name="opening_balance" 
                               min="0" step="0.01"
                               value="<?= htmlspecialchars($openingBalance ?? '0', ENT_QUOTES) ?>" required>
                        <small class="text-muted">Your cash on hand at the time of go-live.</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="saveGoLive" class="btn btn-primary">Save Go-Live Settings</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- DAILY BREAKDOWN MODAL -->
<div class="modal fade" id="breakdownModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold d-flex align-items-center gap-2">
                    <span class="material-icons-sharp" style="font-size:1.1rem;color:#0c3c8f;">receipt_long</span>
                    <span id="bdModalLabel">Breakdown</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body pt-2" id="bdModalBody">
                <div class="text-center py-4 text-muted">
                    <div class="spinner-border spinner-border-sm me-2"></div> Loading...
                </div>
            </div>
        </div>
    </div>
</div>
 
 

<script>
// ── Daily Breakdown Handling ───────────────────────────────────────────────
 
window.fmt2 = function (n) {
    return '₹' + Math.abs(n).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
}
 
window.payBadges = function payBadges(obj) {
    const parts = [];
    if (obj.cash > 0) parts.push(`<span class="badge rounded-pill" style="background:#198754;font-size:0.72rem;">Cash ${fmt2(obj.cash)}</span>`);
    if (obj.gpay > 0) parts.push(`<span class="badge rounded-pill" style="background:#6610f2;font-size:0.72rem;">GPay ${fmt2(obj.gpay)}</span>`);
    return parts.length ? parts.join(' ') : '<span class="text-muted" style="font-size:0.8rem;">—</span>';
}
 
function renderBreakdown(data, bdModalBody) {
    if (data.error) {
        bdModalBody.innerHTML = `<div class="alert alert-danger">${data.error}</div>`;
        return;
    }
 
    const noRevenue = data.total_revenue === 0;
    const noDef     = data.total_deficits === 0;
    const net       = data.net_position;
    const netColor  = net > 0 ? '#198754' : net < 0 ? '#dc3545' : '#6c757d';
    const netSign   = net < 0 ? '−' : '';
 
    bdModalBody.innerHTML = `
        <!-- Net position banner -->
        <div class="rounded p-3 mb-3 d-flex justify-content-between align-items-center"
             style="background:#f8f9fa;border-left:4px solid ${netColor};">
            <div>
                <div style="font-size:0.68rem;text-transform:uppercase;letter-spacing:.06em;color:#6c757d;font-weight:600;">Net Position</div>
                <div style="font-size:1.4rem;font-weight:700;color:${netColor};">${netSign}${fmt2(net)}</div>
            </div>
            <div class="text-end">
                <div class="d-flex gap-3">
                    <div>
                        <div style="font-size:0.68rem;text-transform:uppercase;letter-spacing:.06em;color:#6c757d;font-weight:600;">Revenue</div>
                        <div style="font-weight:700;color:#198754;">${fmt2(data.total_revenue)}</div>
                    </div>
                    <div>
                        <div style="font-size:0.68rem;text-transform:uppercase;letter-spacing:.06em;color:#6c757d;font-weight:600;">Deficits</div>
                        <div style="font-weight:700;color:#dc3545;">−${fmt2(data.total_deficits)}</div>
                    </div>
                </div>
            </div>
        </div>
 
        <!-- Payment method summary -->
        <div class="d-flex gap-2 mb-3">
            <div class="flex-fill rounded p-2 text-center" style="background:#f0fdf4;border:1px solid #bbf7d0;">
                <div style="font-size:0.68rem;text-transform:uppercase;letter-spacing:.06em;color:#6c757d;font-weight:600;">Cash</div>
                <div style="font-weight:700;color:#198754;">${fmt2(data.total_cash)}</div>
            </div>
            <div class="flex-fill rounded p-2 text-center" style="background:#f5f3ff;border:1px solid #ddd6fe;">
                <div style="font-size:0.68rem;text-transform:uppercase;letter-spacing:.06em;color:#6c757d;font-weight:600;">GPay</div>
                <div style="font-weight:700;color:#6610f2;">${fmt2(data.total_gpay)}</div>
            </div>
        </div>
 
        <!-- Revenue rows -->
        <div style="font-size:0.65rem;text-transform:uppercase;letter-spacing:.08em;color:#adb5bd;font-weight:700;margin-bottom:8px;padding-bottom:6px;border-bottom:1px solid #f0f0f0;">
            Revenue
        </div>
        ${noRevenue ? `<p class="text-muted small">No revenue recorded.</p>` : `
        <table class="table table-sm mb-3" style="font-size:0.85rem;">
            <thead>
                <tr style="font-size:0.75rem;color:#6c757d;">
                    <th class="border-0 ps-0">Source</th>
                    <th class="border-0 text-end">Total</th>
                    <th class="border-0 text-end">Payment</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="ps-0"><span class="me-1" style="color:#8b5cf6;">●</span>Consultation Fees</td>
                    <td class="text-end fw-semibold" style="color:#8b5cf6;">${fmt2(data.consult.total)}</td>
                    <td class="text-end">${payBadges(data.consult)}</td>
                </tr>
                <tr>
                    <td class="ps-0"><span class="me-1" style="color:#0d6efd;">●</span>Medications (Prescribed)</td>
                    <td class="text-end fw-semibold" style="color:#0d6efd;">${fmt2(data.presc_meds.total)}</td>
                    <td class="text-end">${payBadges(data.presc_meds)}</td>
                </tr>
                <tr>
                    <td class="ps-0"><span class="me-1" style="color:#fd7e14;">●</span>Medications (Pharmacy)</td>
                    <td class="text-end fw-semibold" style="color:#fd7e14;">${fmt2(data.pharm_meds.total)}</td>
                    <td class="text-end">${payBadges(data.pharm_meds)}</td>
                </tr>
                <tr>
                    <td class="ps-0"><span class="me-1" style="color:#198754;">●</span>Treatments</td>
                    <td class="text-end fw-semibold" style="color:#198754;">${fmt2(data.treatments.total)}</td>
                    <td class="text-end">${payBadges(data.treatments)}</td>
                </tr>
                <tr style="border-top:2px solid #dee2e6;">
                    <td class="ps-0 fw-bold">Total Revenue</td>
                    <td class="text-end fw-bold text-success">${fmt2(data.total_revenue)}</td>
                    <td></td>
                </tr>
            </tbody>
        </table>`}
 
        <!-- Deficit rows -->
        <div style="font-size:0.65rem;text-transform:uppercase;letter-spacing:.08em;color:#adb5bd;font-weight:700;margin-bottom:8px;padding-bottom:6px;border-bottom:1px solid #f0f0f0;">
            Deficits
        </div>
        ${noDef && data.discounts === 0 ? `<p class="text-muted small">No deficits recorded.</p>` : `
        <table class="table table-sm mb-0" style="font-size:0.85rem;">
            <tbody>
                ${data.purchases > 0 ? `
                <tr>
                    <td class="ps-0"><span class="me-1" style="color:#dc3545;">●</span>Medication Purchases</td>
                    <td class="text-end fw-semibold text-danger">−${fmt2(data.purchases)}</td>
                </tr>` : ''}
                ${data.expired_loss > 0 ? `
                <tr>
                    <td class="ps-0"><span class="me-1" style="color:#fd7e14;">●</span>Expired Stock Loss</td>
                    <td class="text-end fw-semibold" style="color:#fd7e14;">−${fmt2(data.expired_loss)}</td>
                </tr>` : ''}
                ${data.discounts > 0 ? `
                <tr>
                    <td class="ps-0"><span class="me-1" style="color:#6c757d;">●</span>Discounts Given</td>
                    <td class="text-end fw-semibold text-secondary">−${fmt2(data.discounts)}</td>
                </tr>` : ''}
                <tr style="border-top:2px solid #dee2e6;">
                    <td class="ps-0 fw-bold">Total Deficits</td>
                    <td class="text-end fw-bold text-danger">−${fmt2(data.total_deficits)}</td>
                </tr>
            </tbody>
        </table>`}
    `;
}
 
window.openDayBreakdown = async function(date) {
    const bdModal      = new bootstrap.Modal(document.getElementById('breakdownModal'));
    const bdModalBody  = document.getElementById('bdModalBody');
    const bdModalLabel = document.getElementById('bdModalLabel');

    bdModalLabel.textContent = 'Daily Breakdown — ' + date;
    bdModalBody.innerHTML = `<div class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm me-2"></div> Loading...</div>`;
    bdModal.show();
    const res  = await fetch(`getFinancialBreakdown.php?type=day&date=${date}`);
    const data = await res.json();
    renderBreakdown(data, bdModalBody);
}
 
window.openMonthBreakdown = async function openMonthBreakdown(year, month) {
    const monthNames = ['January','February','March','April','May','June','July','August','September','October','November','December'];
    bdModalLabel.textContent = 'Monthly Breakdown — ' + monthNames[month - 1] + ' ' + year;
    bdModalBody.innerHTML = `<div class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm me-2"></div> Loading...</div>`;
    bdModal.show();
    const res  = await fetch(`getFinancialBreakdown.php?type=month&year=${year}&month=${month}`);
    const data = await res.json();
    renderBreakdown(data, bdModalBody);
}
</script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    function switchTab(tabName) {
        document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
        document.querySelectorAll('#finTabs .nav-link').forEach(t => t.classList.remove('active'));
        document.getElementById('tab-' + tabName).classList.add('active');
        document.querySelector('[data-tab="' + tabName + '"]').classList.add('active');
        document.getElementById('filterBar').style.display = tabName === 'breakdown' ? '' : 'none';
        if (tabName === 'calendar' && !calendarRendered) {
            initCalendar();
            calendarRendered = true;
        }
    }
    window.switchTab = switchTab;

    window.applyFilter = function(f) {
        const url = new URL(window.location.href);
        url.searchParams.set('filter', f);
        url.searchParams.set('tab', 'breakdown');
        window.location.href = url.toString();
    };

    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('tab') === 'calendar') switchTab('calendar');

    const brandColors = ['#8b5cf6','#0d6efd','#fd7e14','#198754','#dc3545','#6610f2'];

    new Chart(document.getElementById('revenueSourceChart'), {
        type: 'bar',
        data: {
            labels: ['Consultation Fees', 'Medications (Prescribed)', 'Medications (Pharmacy)', 'Treatments'],
            datasets: [{
                data: [<?= $consultRevenue ?>, <?= $medRevenue ?>, <?= $pharmacyRevenue ?>, <?= $treatRevenue ?>],
                backgroundColor: ['#8b5cf6', '#0d6efd', '#fd7e14', '#198754'],
                borderRadius: 4, borderSkipped: false,
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => ' ₹' + c.raw.toFixed(2) } } },
            scales: {
                x: { grid: { display: false } },
                y: {
                    grid: { color: '#f0f0f0' },
                    ticks: { callback: v => '₹' + v.toLocaleString() },
                    suggestedMax: Math.max(...<?= json_encode([$consultRevenue, $medRevenue, $pharmacyRevenue, $treatRevenue]) ?>) * 1.1
                }
            },
            aspectRatio: 10
        }
    });

    new Chart(document.getElementById('genderChart'), {
        type: 'bar',
        data: {
            labels: ['Male', 'Female'],
            datasets: [{
                data: [<?= $genderData['M'] ?? 0 ?>, <?= $genderData['F'] ?? 0 ?>],
                backgroundColor: ['#0d6efd','#d63384'],
                borderRadius: 4, borderSkipped: false,
            }]
        },
        options: {
            indexAxis: 'y', responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => ' ₹' + c.raw.toFixed(2) } } },
            scales: {
                x: {
                    grid: { color: '#f0f0f0' },
                    ticks: { callback: v => '₹' + v.toLocaleString() },
                    suggestedMax: Math.max(...<?= json_encode([$genderData['M'], $genderData['F']]) ?>) * 1.2
                },
                y: { grid: { display: false } }
            },
            aspectRatio: 5
        }
    });

    new Chart(document.getElementById('ageChart'), {
        type: 'bar',
        data: {
            labels: ['0-17', '18-35', '36-50', '51-65', '65+'],
            datasets: [{
                data: <?= json_encode(array_values($ageData)) ?>,
                backgroundColor: brandColors,
                borderRadius: 4, borderSkipped: false,
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => ' ₹' + c.raw.toFixed(2) } } },
            scales: {
                x: { grid: { display: false } },
                y: {
                    grid: { color: '#f0f0f0' },
                    ticks: { callback: v => '₹' + v.toLocaleString() },
                    suggestedMax: Math.max(...<?= json_encode(array_values($ageData)) ?>) * 1.1
                }
            },
        }
    });

    new Chart(document.getElementById('splitChart'), {
        type: 'doughnut',
        data: {
            labels: [' Prescribed Medications', 'Pharmacy'],
            datasets: [{
                data: [<?= $prescSplit ?>, <?= $pharmacySplit ?>],
                backgroundColor: ['#0d6efd', '#fd7e14'],
                borderWidth: 2, borderColor: '#fff', hoverOffset: 4
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false, cutout: '65%',
            plugins: {
                legend: { position: 'bottom', labels: { boxWidth: 10, padding: 10, font: { size: 11 } } },
                tooltip: { callbacks: {
                    label: function(c) {
                        const total = c.dataset.data.reduce((a, b) => a + b, 0);
                        const pct = total > 0 ? ((c.raw / total) * 100).toFixed(1) : 0;
                        return ' ₹' + c.raw.toFixed(2) + ' (' + pct + '%)';
                    }
                }}
            },
            aspectRatio: 5
        }
    });

    new Chart(document.getElementById('payChart'), {
        type: 'doughnut',
        data: {
            labels: ['Cash', 'GPay'],
            datasets: [{
                data: [<?= $cashTotal ?>, <?= $gpayTotal ?>],
                backgroundColor: ['#198754','#6610f2'],
                borderWidth: 2, borderColor: '#fff', hoverOffset: 4
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false, cutout: '60%',
            plugins: {
                legend: {
                    display: true,
                    position: 'bottom',
                    labels: { boxWidth: 10, padding: 8, font: { size: 11 } }
                },
                tooltip: { callbacks: {
                    label: function(c) {
                        const total = c.dataset.data.reduce((a, b) => a + b, 0);
                        const pct = total > 0 ? ((c.raw / total) * 100).toFixed(1) : 0;
                        return ' ₹' + c.raw.toFixed(2) + ' (' + pct + '%)';
                    }
                }}
            },
            aspectRatio: 5
        }
    });

    // ── Calendar ──
    let calendarRendered = false;
    let finCalendar = null;

    function initCalendar() {
        const calEl = document.getElementById('finCalendar');
        const months = ['January','February','March','April','May','June','July','August','September','October','November','December'];
        const ms = document.getElementById('calMonthSelect');
        const ys = document.getElementById('calYearSelect');

        months.forEach((m, i) => {
            const o = document.createElement('option');
            o.value = i; o.textContent = m; ms.appendChild(o);
        });
        const now = new Date();
        for (let y = now.getFullYear() - 5; y <= now.getFullYear() + 2; y++) {
            const o = document.createElement('option');
            o.value = y; o.textContent = y; ys.appendChild(o);
        }

        async function loadMonthData(year, month) {
            document.querySelectorAll('.day-profit-badge').forEach(el => el.remove());
            document.querySelectorAll('.fc-daygrid-day').forEach(el => {
                el.classList.remove('profit-high', 'profit-mid', 'profit-low', 'profit-neg');
                const frame = el.querySelector('.fc-daygrid-day-frame');
                if (frame) frame.style.background = '';
            });

            const response = await fetch(`getMonthlyProfit.php?year=${year}&month=${month}`);
            const data = await response.json();

            const profitEl = document.getElementById('calMonthProfit');
            const val = parseFloat(data.month_total);
            profitEl.textContent = (val < 0 ? '-' : '') + '₹' + Math.abs(val).toFixed(2);
            profitEl.className = 'fw-bold' + (val > 0 ? ' text-success' : val < 0 ? ' text-danger' : ' text-dark');
            profitEl.style.fontSize = '2rem';
            profitEl.style.lineHeight = '1';

            document.querySelectorAll('.day-profit-badge').forEach(el => el.remove());
            document.querySelectorAll('.fc-daygrid-day').forEach(el => {
                el.classList.remove('profit-high', 'profit-mid', 'profit-low', 'profit-neg');
            });

            const maxProfit = Math.max(...Object.values(data.daily).filter(v => v > 0), 1);
            const maxLoss = Math.abs(Math.min(...Object.values(data.daily).filter(v => v < 0), 0));

            for (const [date, profit] of Object.entries(data.daily)) {
                if (profit === 0) continue;
                const cellMonth = new Date(date).getMonth() + 1;
                if (cellMonth !== month) continue;
                const cell = calEl.querySelector(`[data-date="${date}"]`);
                if (!cell) continue;

                const badge = document.createElement('div');
                badge.className = 'day-profit-badge';
                badge.textContent = (profit < 0 ? '-' : '') + '₹' + Math.abs(profit).toFixed(0);
                cell.style.position = 'relative';
                cell.appendChild(badge);

                if (profit > 0) {
                    const intensity = profit / maxProfit;
                    const alpha = 0.08 + (intensity * 0.65);
                    cell.querySelector('.fc-daygrid-day-frame').style.background = `rgba(25,135,84,${alpha.toFixed(3)})`;
                } else {
                    const intensity = Math.abs(profit) / (maxLoss || 1);
                    const alpha = 0.08 + (intensity * 0.5);
                    cell.querySelector('.fc-daygrid-day-frame').style.background = `rgba(220,53,69,${alpha.toFixed(3)})`;
                }
            }
        }

        finCalendar = new FullCalendar.Calendar(calEl, {
            initialView: 'dayGridMonth',
            initialDate: new Date(),
            headerToolbar: { left: 'title', center: '', right: 'prev,next today' },
            buttonText: { today: 'Current Month' },
            height: 'auto',

            datesSet: function() {
                const d = finCalendar.getDate();
                ms.value = d.getMonth();
                ys.value = d.getFullYear();
                setTimeout(() => loadMonthData(d.getFullYear(), d.getMonth() + 1), 50);
            },
            dateClick: function(info) {
                openDayBreakdown(info.dateStr);
            },
        });

        finCalendar.render();
        ms.value = finCalendar.getDate().getMonth();
        ys.value = finCalendar.getDate().getFullYear();
    }

    window.goToCalDate = function() {
        const m = parseInt(document.getElementById('calMonthSelect').value) + 1;
        const y = parseInt(document.getElementById('calYearSelect').value);
        finCalendar.gotoDate(new Date(y, m - 1, 1));
    };
});
</script>

</body>
</html>
<?php include '../layout/footer.php'; ?>