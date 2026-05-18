<?php
include "../layout/header.php";
include BASE_PATH . "/Connection.php";

$conn = new Connection();
$c = $conn->make_connection();

$patient_id = $_SESSION['user_id'] ?? 0;
if (!$patient_id) {
    header('Location: ../login.php');
    exit;
}

$appointments      = [];
$appointmentsJson  = '[]';
$totalPages        = 0;
$currentPage       = 1;
$totalAppointments = 0;

// ==================== DATE FILTER PARAMS ====================
$dateFrom = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$dateTo   = isset($_GET['date_to'])   ? $_GET['date_to']   : '';
$filterQs = ($dateFrom ? '&date_from=' . urlencode($dateFrom) : '') .
            ($dateTo   ? '&date_to='   . urlencode($dateTo)   : '');

// ==================== APPOINTMENTS ====================
$appointmentsPerPage = 10;
$currentPage  = isset($_GET['page']) ? intval($_GET['page']) : 1;
$offset       = ($currentPage - 1) * $appointmentsPerPage;

$aptWhere  = "WHERE a.user_id = ?";
$aptTypes  = "i";
$aptParams = [$patient_id];
if ($dateFrom) { $aptWhere .= " AND DATE(a.date) >= ?"; $aptTypes .= "s"; $aptParams[] = $dateFrom; }
if ($dateTo)   { $aptWhere .= " AND a.date <= ?";       $aptTypes .= "s"; $aptParams[] = $dateTo . ' 23:59:59'; }

$countStmt = $c->prepare("SELECT COUNT(*) as total FROM appointments a $aptWhere");
$countStmt->bind_param($aptTypes, ...$aptParams);
$countStmt->execute();
$totalAppointments = $countStmt->get_result()->fetch_assoc()['total'];
$totalPages = ceil($totalAppointments / $appointmentsPerPage);
$countStmt->close();

$aptFinalTypes  = $aptTypes . "ii";
$aptFinalParams = array_merge($aptParams, [$appointmentsPerPage, $offset]);

$appointmentsQuery = "SELECT
    a.appointment_id, a.user_id, a.date, a.appointment_state, a.appointment_type,
    COALESCE(a.blood_pressure, 'N/A') as blood_pressure,
    COALESCE(a.weight, 'N/A') as weight,
    COALESCE(a.height, 'N/A') as height,
    COALESCE(a.reason, 'N/A') as reason,
    COALESCE(a.symptoms, 'N/A') as symptoms,
    COALESCE(a.notes, 'N/A') as notes,
    COALESCE(CONCAT(d.first_name, ' ', d.last_name), 'Not assigned') as doctor_name,
    COALESCE(CONCAT(t.first_name, ' ', t.last_name), 'Not assigned') as therapist_name,
    COALESCE(ast.status_name, 'Scheduled') as status
FROM appointments a
LEFT JOIN users d ON a.doctor_id = d.user_id
LEFT JOIN therapists t ON a.therapist_id = t.therapist_id
LEFT JOIN appointment_statuses ast ON a.appointment_state = ast.status_id
$aptWhere
ORDER BY a.date DESC
LIMIT ? OFFSET ?";

$stmt = $c->prepare($appointmentsQuery);
$stmt->bind_param($aptFinalTypes, ...$aptFinalParams);
$stmt->execute();
$appointmentsResult = $stmt->get_result();

while ($apt = $appointmentsResult->fetch_assoc()) {
    $apt_id   = (int) $apt['appointment_id'];
    $apt_type = $apt['appointment_type'];
    $apt['prescribed_medications'] = [];
    $apt['prescribed_treatments']  = [];
    $apt['treatment_applied']      = null;
    $apt['treatment_resources']    = [];

    if ($apt_type === 'prescription') {
        $prescStmt = $c->prepare("SELECT r.resource_name, ph.quantity, ph.amount_per_day, ph.day_amount
                      FROM prescription_history ph
                      JOIN resources r ON ph.resource_id = r.resource_id
                      WHERE ph.appointment_id = ?");
        $prescStmt->bind_param("i", $apt_id);
        $prescStmt->execute();
        $prescResult = $prescStmt->get_result();
        while ($presc = $prescResult->fetch_assoc()) {
            $apt['prescribed_medications'][] = $presc;
        }
        $prescStmt->close();

        $treatStmt = $c->prepare("SELECT tp.treatment_plan_name, tp.treatment_plan_id, tr.treatment_name, r.resource_name, tprh.quantity
                  FROM treatment_history th
                  JOIN treatment_plan tp ON th.treatment_plan_id = tp.treatment_plan_id
                  JOIN treatments tr ON tp.treatment_id = tr.treatment_id
                  LEFT JOIN tp_associated_resources_history tprh ON th.history_id = tprh.history_id
                  LEFT JOIN resources r ON tprh.resource_id = r.resource_id
                  WHERE th.appointment_id = ?");
        $treatStmt->bind_param("i", $apt_id);
        $treatStmt->execute();
        $treatResult = $treatStmt->get_result();
        $treatments = [];
        while ($treat = $treatResult->fetch_assoc()) {
            $planId = $treat['treatment_plan_id'];
            if (!isset($treatments[$planId])) {
                $treatments[$planId] = [
                    'name'      => $treat['treatment_plan_name'] ?: $treat['treatment_name'],
                    'resources' => []
                ];
            }
            if ($treat['resource_name']) {
                $treatments[$planId]['resources'][] = ['name' => $treat['resource_name'], 'quantity' => $treat['quantity']];
            }
        }
        $apt['prescribed_treatments'] = array_values($treatments);
        $treatStmt->close();

    } else if ($apt_type === 'treatment') {
        $treatAppStmt = $c->prepare("SELECT tp.treatment_plan_name, tr.treatment_name
                    FROM treatment_history th
                    JOIN treatment_plan tp ON th.treatment_plan_id = tp.treatment_plan_id
                    JOIN treatments tr ON tp.treatment_id = tr.treatment_id
                    WHERE th.appointment_id = ?");
        $treatAppStmt->bind_param("i", $apt_id);
        $treatAppStmt->execute();
        if ($treatApp = $treatAppStmt->get_result()->fetch_assoc()) {
            $apt['treatment_applied'] = $treatApp['treatment_plan_name'] ?: $treatApp['treatment_name'];
        }
        $treatAppStmt->close();

        $treatResStmt = $c->prepare("SELECT r.resource_name, tprh.quantity
                       FROM treatment_history th
                       JOIN tp_associated_resources_history tprh ON th.history_id = tprh.history_id
                       JOIN resources r ON tprh.resource_id = r.resource_id
                       WHERE th.appointment_id = ?");
        $treatResStmt->bind_param("i", $apt_id);
        $treatResStmt->execute();
        $treatResResult = $treatResStmt->get_result();
        while ($tr = $treatResResult->fetch_assoc()) {
            $apt['treatment_resources'][] = ['name' => $tr['resource_name'], 'quantity' => $tr['quantity']];
        }
        $treatResStmt->close();
    }

    $appointments[] = $apt;
}
$stmt->close();

$appointmentsJson = json_encode(array_map(function($apt) {
    return [
        'appointmentId'         => $apt['appointment_id'],
        'date'                  => $apt['date'],
        'appointmentType'       => $apt['appointment_type'],
        'status'                => $apt['status'],
        'doctor'                => $apt['doctor_name'],
        'therapist'             => $apt['therapist_name'],
        'bloodPressure'         => $apt['blood_pressure'],
        'weight'                => $apt['weight'],
        'height'                => $apt['height'],
        'reason'                => $apt['reason'],
        'symptoms'              => $apt['symptoms'],
        'notes'                 => $apt['notes'],
        'prescribedMedications' => $apt['prescribed_medications'],
        'prescribedTreatments'  => $apt['prescribed_treatments'],
        'treatmentApplied'      => $apt['treatment_applied'],
        'treatmentResources'    => $apt['treatment_resources'],
    ];
}, $appointments));
?>

<style>
    .appointment-card {
        background: white;
        border: 1px solid #e0e0e0;
        border-radius: 6px;
        padding: 20px;
        margin-bottom: 15px;
        transition: all 0.2s;
    }
    .appointment-card:hover { box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
    .appointment-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 15px;
        padding-bottom: 15px;
        border-bottom: 2px solid #f0f0f0;
    }
    .appointment-date { font-size: 18px; font-weight: 600; color: #333; }
    .appointment-badges { display: flex; gap: 8px; }
    .apt-type-badge { display: inline-block; padding: 6px 12px; border-radius: 4px; font-size: 12px; font-weight: 600; }
    .apt-type-prescription { background: #e3f2fd; color: #1976d2; }
    .apt-type-treatment    { background: #f3e5f5; color: #7b1fa2; }
    .status-badge { display: inline-block; padding: 6px 12px; border-radius: 4px; font-size: 12px; font-weight: 500; }
    .status-scheduled   { background: #e3f2fd; color: #1976d2; }
    .status-checked-in  { background: #fff3e0; color: #f57c00; }
    .status-prescribed  { background: #f3e5f5; color: #7b1fa2; }
    .status-checked-out { background: #e8f5e9; color: #388e3c; }
    .status-canceled    { background: #ffebee; color: #c62828; }
    .appointment-details { color: #666; font-size: 14px; line-height: 1.8; }
    .detail-row { display: flex; gap: 30px; margin-bottom: 8px; flex-wrap: wrap; }
    .detail-label { font-weight: 600; color: #555; }
    .detail-section { margin-top: 15px; padding-top: 15px; border-top: 1px solid #eee; }
    .section-title { font-weight: 700; color: #333; font-size: 14px; margin-bottom: 10px; text-transform: uppercase; letter-spacing: 0.5px; }
    .medication-item, .treatment-item { background: #f8f9fa; padding: 10px 15px; margin: 6px 0; border-radius: 4px; border-left: 3px solid #667eea; }
    .empty-state { text-align: center; padding: 60px 20px; color: #999; }
    .empty-state-text { font-size: 18px; margin-bottom: 10px; }
    .empty-state-subtext { font-size: 14px; }
    .apt-date-input { max-width: 160px; }
    .pagination-container { display: flex; justify-content: center; margin-top: 30px; }
    .pagination {
        --bs-pagination-color:               #667eea;
        --bs-pagination-hover-color:         #fff;
        --bs-pagination-hover-bg:            #667eea;
        --bs-pagination-hover-border-color:  #667eea;
        --bs-pagination-active-color:        #fff;
        --bs-pagination-active-bg:           #667eea;
        --bs-pagination-active-border-color: #667eea;
        --bs-pagination-focus-color:         #667eea;
        --bs-pagination-focus-box-shadow:    0 0 0 .25rem rgba(102,126,234,.25);
        --bs-pagination-disabled-color:      #ccc;
    }
    .page-item.page-arrow .page-link          { background-color: #6c757d; border-color: #7b8287; color: #fff; }
    .page-item.page-arrow .page-link:hover    { background-color: #5c636a; border-color: #7b8287; color: #fff; }
    .page-item.page-arrow.disabled .page-link { background-color: #adb5bd; border-color: #adb5bd; color: #fff; pointer-events: none; }
</style>

<body>
    <div class="container mt-4 mb-5">
        <h1 class="mb-4">Appointments</h1>

        <!-- Date Filter Bar -->
        <div class="d-flex align-items-center gap-2 flex-wrap mb-3">
            <label class="form-label mb-0 text-muted small fw-semibold">Filter by date:</label>
            <input type="date" id="aptDateFrom" class="form-control form-control-sm apt-date-input"
                   value="<?php echo htmlspecialchars($dateFrom, ENT_QUOTES); ?>">
            <span class="text-muted small">to</span>
            <input type="date" id="aptDateTo" class="form-control form-control-sm apt-date-input"
                   value="<?php echo htmlspecialchars($dateTo, ENT_QUOTES); ?>">
            <button id="aptClearFilter" class="btn btn-sm btn-outline-secondary">Clear</button>
            <span class="text-muted small ms-1">
                <?php if ($dateFrom || $dateTo): ?>
                    <?php echo $totalAppointments; ?> appointment<?php echo $totalAppointments !== 1 ? 's' : ''; ?> found
                <?php endif; ?>
            </span>
        </div>

        <div id="appointmentsContainer"></div>

        <?php if ($totalPages > 1): ?>
            <div class="pagination-container">
                <ul class="pagination">
                    <?php
                        $windowSize = 3;
                        $half  = floor($windowSize / 2);
                        $start = max(1, min($currentPage - $half, $totalPages - $windowSize + 1));
                        $end   = min($totalPages, $start + $windowSize - 1);
                        if ($start == 2) $start = 1;
                        if ($end == $totalPages - 1) $end = $totalPages;
                    ?>
                    <li class="page-item page-arrow <?php echo $currentPage <= 2 ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?page=1<?php echo $filterQs; ?>">«</a>
                    </li>
                    <li class="page-item page-arrow <?php echo $currentPage <= 1 ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $currentPage - 1; ?><?php echo $filterQs; ?>">‹</a>
                    </li>
                    <?php if ($start > 1): ?>
                        <li class="page-item page-num">
                            <a class="page-link" href="?page=1<?php echo $filterQs; ?>">1</a>
                        </li>
                    <?php endif; ?>
                    <?php if ($start > 2): ?>
                        <li class="page-item page-num disabled"><span class="page-link">…</span></li>
                    <?php endif; ?>
                    <?php for ($i = $start; $i <= $end; $i++): ?>
                        <li class="page-item page-num <?php echo (int)$i === (int)$currentPage ? 'active' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $i; ?><?php echo $filterQs; ?>"><?php echo $i; ?></a>
                        </li>
                    <?php endfor; ?>
                    <?php if ($end < $totalPages - 1): ?>
                        <li class="page-item page-num disabled"><span class="page-link">…</span></li>
                    <?php endif; ?>
                    <?php if ($end < $totalPages): ?>
                        <li class="page-item page-num">
                            <a class="page-link" href="?page=<?php echo $totalPages; ?><?php echo $filterQs; ?>"><?php echo $totalPages; ?></a>
                        </li>
                    <?php endif; ?>
                    <li class="page-item page-arrow <?php echo $currentPage >= $totalPages ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $currentPage + 1; ?><?php echo $filterQs; ?>">›</a>
                    </li>
                    <li class="page-item page-arrow <?php echo $currentPage >= $totalPages - 1 ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $totalPages; ?><?php echo $filterQs; ?>">»</a>
                    </li>
                </ul>
            </div>
        <?php endif; ?>

    </div>
</body>

<script>
(function () {
    const fromInput = document.getElementById('aptDateFrom');
    const toInput   = document.getElementById('aptDateTo');

    function syncUrlAndFilter() {
        const from   = fromInput ? fromInput.value : '';
        const to     = toInput   ? toInput.value   : '';
        const params = new URLSearchParams(window.location.search);
        from ? params.set('date_from', from) : params.delete('date_from');
        to   ? params.set('date_to',   to)   : params.delete('date_to');
        params.set('page', '1');
        window.location.href = '?' + params.toString();
    }

    ['aptDateFrom', 'aptDateTo'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.addEventListener('change', syncUrlAndFilter);
    });

    const clearBtn = document.getElementById('aptClearFilter');
    if (clearBtn) {
        clearBtn.addEventListener('click', () => {
            if (fromInput) fromInput.value = '';
            if (toInput)   toInput.value   = '';
            syncUrlAndFilter();
        });
    }
})();

(function () {
    const appointments = <?php echo $appointmentsJson; ?>;
    const container    = document.getElementById('appointmentsContainer');
    if (!container) return;

    if (!appointments || appointments.length === 0) {
        container.innerHTML = '<div class="empty-state"><div class="empty-state-text">No Appointments Found</div><div class="empty-state-subtext">You have no appointments in this date range.</div></div>';
        return;
    }

    let html = '';
    appointments.forEach(p => {
        const aptType   = p.appointmentType || 'prescription';
        const statusKey = (p.status || 'Scheduled').toLowerCase().replace(/ /g, '-');
        const dateLabel = new Date(p.date.split(' ')[0] + 'T00:00:00').toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });

        html += '<div class="appointment-card">';
        html +=   '<div class="appointment-header">';
        html +=     '<div class="appointment-date">Appointment #' + p.appointmentId + ' &nbsp;<small style="font-size:14px;font-weight:400;color:#888;">' + dateLabel + '</small></div>';
        html +=     '<div class="appointment-badges">';
        html +=       '<span class="apt-type-badge apt-type-' + aptType + '">' + aptType.charAt(0).toUpperCase() + aptType.slice(1) + '</span>';
        html +=       '<span class="status-badge status-' + statusKey + '">' + (p.status || 'Scheduled') + '</span>';
        html +=     '</div>';
        html +=   '</div>';
        html +=   '<div class="appointment-details">';
        html +=     (aptType === 'prescription') ? buildPrescription(p) : buildTreatment(p);
        html +=   '</div>';
        html += '</div>';
    });
    container.innerHTML = html;

    function buildPrescription(p) {
        let h = '';
        h += '<div class="detail-row"><span><span class="detail-label">Doctor:</span> ' + p.doctor + '</span></div>';

        if (p.bloodPressure !== 'N/A' || p.weight !== 'N/A' || p.height !== 'N/A') {
            h += '<div class="detail-section"><div class="section-title">Check-in Data</div><div class="detail-row">';
            if (p.bloodPressure !== 'N/A') h += '<span><span class="detail-label">BP:</span> ' + p.bloodPressure + '</span>';
            if (p.weight !== 'N/A')        h += '<span><span class="detail-label">Weight:</span> ' + p.weight + ' kg</span>';
            if (p.height !== 'N/A')        h += '<span><span class="detail-label">Height:</span> ' + p.height + ' cm</span>';
            h += '</div>';
            if (p.reason   !== 'N/A') h += '<div><span class="detail-label">Reason:</span> ' + p.reason + '</div>';
            if (p.symptoms !== 'N/A') h += '<div><span class="detail-label">Symptoms:</span> ' + p.symptoms + '</div>';
            h += '</div>';
        }

        if (p.notes && p.notes !== 'N/A') {
            h += '<div class="detail-section"><div class="section-title">Appointment Notes</div><div>' + p.notes + '</div></div>';
        }

        if (p.prescribedTreatments && p.prescribedTreatments.length > 0) {
            h += '<div class="detail-section"><div class="section-title">Treatments Prescribed</div>';
            p.prescribedTreatments.forEach(t => {
                h += '<div class="treatment-item"><strong>' + t.name + '</strong>';
                if (t.resources && t.resources.length > 0) {
                    h += '<div style="margin-top:6px;"><em>Resources:</em>';
                    t.resources.forEach(r => { h += '<div>• ' + r.name + ' (Qty: ' + r.quantity + ')</div>'; });
                    h += '</div>';
                }
                h += '</div>';
            });
            h += '</div>';
        }

        if (p.prescribedMedications && p.prescribedMedications.length > 0) {
            h += '<div class="detail-section"><div class="section-title">Medications Prescribed</div>';
            p.prescribedMedications.forEach(m => {
                h += '<div class="medication-item"><strong>' + m.resource_name + '</strong><br>Quantity: ' + m.quantity;
                if (m.amount_per_day) h += ' | ' + m.amount_per_day + ' per day';
                if (m.day_amount)     h += ' for ' + m.day_amount + ' days';
                h += '</div>';
            });
            h += '</div>';
        }

        return h;
    }

    function buildTreatment(p) {
        let h = '';
        h += '<div class="detail-row"><span><span class="detail-label">Therapist:</span> ' + p.therapist + '</span></div>';

        if (p.treatmentApplied) {
            h += '<div class="detail-section"><div class="section-title">Treatment Applied</div><div class="treatment-item"><strong>' + p.treatmentApplied + '</strong>';
            if (p.treatmentResources && p.treatmentResources.length > 0) {
                h += '<div style="margin-top:6px;"><em>Resources used:</em>';
                p.treatmentResources.forEach(r => { h += '<div>• ' + r.name + ' (Qty: ' + r.quantity + ')</div>'; });
                h += '</div>';
            }
            h += '</div></div>';
        }

        return h;
    }
})();
</script>

<?php include __DIR__ . "/../password_popup.php"; ?>
<?php include '../layout/footer.php'; ?>