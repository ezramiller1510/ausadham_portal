<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

ob_start();

include "../layout/header.php";
include BASE_PATH . "/Connection.php";

$conn = new Connection();
$c = $conn->make_connection();

// ==================== HANDLE DELETE APPOINTMENT ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['deleteAppointment'])) {
    $conn = new Connection();
    $c    = $conn->make_connection();

    $del_apt_id = intval($_POST['appointment_id']);
    $deleteSuccess = false;
    $deleteError   = '';

    if ($del_apt_id > 0) {
        $chk = $c->prepare("
            SELECT COUNT(*) AS cnt
            FROM treatment_plan tp
            JOIN treatment_history th ON tp.treatment_plan_id = th.treatment_plan_id
            WHERE tp.prescribed_appointment_id = ?
        ");
        $chk->bind_param("i", $del_apt_id);
        $chk->execute();
        $hasTreatmentHistory = (int) $chk->get_result()->fetch_assoc()['cnt'];
        $chk->close();

        if ($hasTreatmentHistory > 0) {
            $deleteError = 'This appointment cannot be deleted because it contains a treatment plan that has applied treatment sessions. Delete those treatment appointments first.';
        } else {
            $c->begin_transaction();
            try {
                $stmt = $c->prepare("DELETE tprh FROM tp_associated_resources_history tprh JOIN treatment_history th ON tprh.history_id = th.history_id WHERE th.appointment_id = ?");
                $stmt->bind_param("i", $del_apt_id); $stmt->execute(); $stmt->close();

                $stmt = $c->prepare("DELETE FROM treatment_history WHERE appointment_id = ?");
                $stmt->bind_param("i", $del_apt_id); $stmt->execute(); $stmt->close();

                $stmt = $c->prepare("UPDATE treatment_plan SET prescribed_appointment_id = NULL WHERE prescribed_appointment_id = ?");
                $stmt->bind_param("i", $del_apt_id); $stmt->execute(); $stmt->close();

                $stmt = $c->prepare("DELETE FROM prescription_history WHERE appointment_id = ?");
                $stmt->bind_param("i", $del_apt_id); $stmt->execute(); $stmt->close();

                $stmt = $c->prepare("DELETE FROM resources_used WHERE appointment_id = ?");
                $stmt->bind_param("i", $del_apt_id); $stmt->execute(); $stmt->close();

                $stmt = $c->prepare("DELETE FROM appointment_pricing_adjustments WHERE appointment_id = ?");
                $stmt->bind_param("i", $del_apt_id); $stmt->execute(); $stmt->close();

                $stmt = $c->prepare("DELETE FROM appointments WHERE appointment_id = ?");
                $stmt->bind_param("i", $del_apt_id); $stmt->execute(); $stmt->close();

                $c->commit();
                $deleteSuccess = true;
            } catch (Exception $e) {
                $c->rollback();
                $deleteError = 'A database error occurred. No records were deleted.';
            }
        }
    }

    if ($deleteSuccess) {
        $_SESSION['deleteSuccess'] = true;
    } else {
        $_SESSION['deleteError'] = $deleteError;
    }
    ob_end_clean();
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

$query = "SELECT 
    a.appointment_id,
    a.user_id,
    a.date as date,
    a.appointment_state,
    a.appointment_type,
    COALESCE(a.blood_pressure, 'N/A') as blood_pressure,
    COALESCE(a.weight, 'N/A') as weight,
    COALESCE(a.height, 'N/A') as height,
    COALESCE(a.reason, 'N/A') as reason,
    COALESCE(a.symptoms, 'N/A') as symptoms,
    COALESCE(a.notes, 'N/A') as notes,
    CONCAT(p.first_name, ' ', p.last_name) as patient_name,
    COALESCE(CONCAT(d.first_name, ' ', d.last_name), 'Not assigned') as doctor_name,
    COALESCE(CONCAT(t.first_name, ' ', t.last_name), 'Not assigned') as therapist_name,
    COALESCE(ast.status_name, 'Scheduled') as status
FROM appointments a
LEFT JOIN users p ON a.user_id = p.user_id
LEFT JOIN users d ON a.doctor_id = d.user_id
LEFT JOIN therapists t ON a.therapist_id = t.therapist_id
LEFT JOIN appointment_statuses ast ON a.appointment_state = ast.status_id
ORDER BY a.date, a.appointment_id";

try {
    $result = $c->query($query);
    $appointments = [];
    while ($row = $result->fetch_assoc()) {
        $apt_id = (int) $row['appointment_id'];
        $apt_type = $row['appointment_type'];
        
        $row['prescribed_medications'] = [];
        $row['purchased_medications'] = [];
        $row['prescribed_treatments'] = [];
        $row['treatment_applied'] = null;
        $row['treatment_payment_type'] = null;
        $row['treatment_total'] = 0;
        
        if ($apt_type === 'prescription') {
            $prescQuery = "SELECT r.resource_name, ph.quantity, ph.amount_per_day, ph.day_amount
                          FROM prescription_history ph
                          JOIN resources r ON ph.resource_id = r.resource_id
                          WHERE ph.appointment_id = ?";
            $stmt = $c->prepare($prescQuery);
            $stmt->bind_param("i", $apt_id);
            $stmt->execute();
            $prescResult = $stmt->get_result();
            while ($presc = $prescResult->fetch_assoc()) {
                $row['prescribed_medications'][] = $presc;
            }
            $stmt->close();
            
            $purchQuery = "SELECT r.resource_name, ru.quantity, ru.amount_paid, ru.payment_type
                          FROM resources_used ru
                          JOIN resources_purchased rp ON ru.inventory_entry_id = rp.inventory_entry_id
                          JOIN resources r ON rp.resource_id = r.resource_id
                          WHERE ru.appointment_id = ? AND ru.usage_type = 'dispensed'";
            $stmt = $c->prepare($purchQuery);
            $stmt->bind_param("i", $apt_id);
            $stmt->execute();
            $purchResult = $stmt->get_result();
            while ($purch = $purchResult->fetch_assoc()) {
                $row['purchased_medications'][] = $purch;
            }
            $stmt->close();
            
            $treatQuery = "SELECT 
                tp.treatment_plan_name,
                tr.treatment_name,
                tp.treatment_price,
                tp.treatment_plan_id,
                r.resource_name,
                tpar.quantity
            FROM treatment_plan tp
            JOIN treatments tr ON tp.treatment_id = tr.treatment_id
            LEFT JOIN tp_associated_resources tpar ON tp.treatment_plan_id = tpar.treatment_plan_id
            LEFT JOIN resources r ON tpar.resource_id = r.resource_id
            WHERE tp.prescribed_appointment_id = ?";
            $stmt = $c->prepare($treatQuery);
            $stmt->bind_param("i", $apt_id);
            $stmt->execute();
            $treatResult = $stmt->get_result();
            $treatments = [];
            while ($treat = $treatResult->fetch_assoc()) {
                $planId = $treat['treatment_plan_id'];
                if (!isset($treatments[$planId])) {
                    $treatments[$planId] = [
                        'name'      => $treat['treatment_plan_name'] ?: $treat['treatment_name'],
                        'price'     => $treat['treatment_price'],
                        'resources' => []
                    ];
                }
                if ($treat['resource_name']) {
                    $treatments[$planId]['resources'][] = ['name' => $treat['resource_name'], 'quantity' => $treat['quantity']];
                }
            }
            $row['prescribed_treatments'] = array_values($treatments);
            $stmt->close();
            
        } else if ($apt_type === 'treatment') {
            $stmt = $c->prepare("SELECT tp.treatment_plan_name, tr.treatment_name, th.treatment_price, th.payment_type
                    FROM treatment_history th
                    JOIN treatment_plan tp ON th.treatment_plan_id = tp.treatment_plan_id
                    JOIN treatments tr ON tp.treatment_id = tr.treatment_id
                    WHERE th.appointment_id = ?");
            $stmt->bind_param("i", $apt_id);
            $stmt->execute();
            $treatAppResult = $stmt->get_result();
            if ($treatApp = $treatAppResult->fetch_assoc()) {
                $row['treatment_applied'] = $treatApp['treatment_plan_name'] ?: $treatApp['treatment_name'];
                $row['treatment_total'] = $treatApp['treatment_price'];
                $row['treatment_payment_type'] = $treatApp['payment_type'];
            }
            $stmt->close();

            $treatResourceQuery = "SELECT r.resource_name, tprh.quantity
                       FROM treatment_history th
                       JOIN tp_associated_resources_history tprh ON th.history_id = tprh.history_id
                       JOIN resources r ON tprh.resource_id = r.resource_id
                       WHERE th.appointment_id = ?";
            $stmt = $c->prepare($treatResourceQuery);
            $stmt->bind_param("i", $apt_id);
            $stmt->execute();
            $treatResourceResult = $stmt->get_result();
            $row['treatment_resources'] = [];
            while ($tr = $treatResourceResult->fetch_assoc()) {
                $row['treatment_resources'][] = ['name' => $tr['resource_name'], 'quantity' => $tr['quantity']];
            }
            $stmt->close();
        }

        $row['pricing_adjustments'] = [];
        $adjustQuery = "SELECT adjustment_type, amount, payment_type FROM appointment_pricing_adjustments WHERE appointment_id = ?";
        $stmt = $c->prepare($adjustQuery);
        $stmt->bind_param("i", $apt_id);
        $stmt->execute();
        $adjustResult = $stmt->get_result();
        while ($adj = $adjustResult->fetch_assoc()) {
            $row['pricing_adjustments'][] = $adj;
        }
        $stmt->close();

        $appointments[] = $row;
    }
} catch (Exception $e) {
    $appointments = [];
}

$events = [];
foreach ($appointments as $apt) {
    $dateObj = new DateTime($apt['date']);
    $formattedDate = $dateObj->format('Y-m-d');
    $events[] = [
        'id' => $apt['appointment_id'],
        'title' => $apt['patient_name'],
        'start' => $formattedDate,
        'allDay' => true,
        'extendedProps' => [
            'appointmentType'     => $apt['appointment_type'],
            'therapist'           => $apt['therapist_name'],
            'doctor'              => $apt['doctor_name'],
            'status'              => $apt['status'],
            'patientName'         => $apt['patient_name'],
            'appointmentId'       => $apt['appointment_id'],
            'userId'              => $apt['user_id'],
            'bloodPressure'       => $apt['blood_pressure'],
            'weight'              => $apt['weight'],
            'height'              => $apt['height'],
            'reason'              => $apt['reason'],
            'symptoms'            => $apt['symptoms'],
            'notes'               => $apt['notes'],
            'prescribedMedications'  => $apt['prescribed_medications'],
            'purchasedMedications'   => $apt['purchased_medications'],
            'prescribedTreatments'   => $apt['prescribed_treatments'],
            'treatmentApplied'       => $apt['treatment_applied'],
            'treatmentTotal'         => $apt['treatment_total'],
            'treatmentPaymentType'   => $apt['treatment_payment_type'],
            'treatmentResources'     => $apt['treatment_resources'] ?? [],
            'pricingAdjustments'     => $apt['pricing_adjustments'] ?? [],
        ]
    ];
}

$eventsJson = json_encode($events);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Sharp" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.19/index.global.min.js"></script>
    <title>Appointments Calendar</title>
    <style>
        /* ── Brand tokens ── */
        :root {
            --brand:   #0c3c8f;
            --accent:  #ff9f43;
        }

        /* ── FullCalendar overrides ── */
        .fc-daygrid-event { display: none; }

        .fc .fc-toolbar-title {
            font-size: 1.4rem;
            font-weight: 700;
        }

        .fc .fc-button-primary {
            background-color: var(--brand) !important;
            border-color: var(--brand) !important;
        }
        .fc .fc-button-primary:hover {
            background-color: #0a3278 !important;
            border-color: #0a3278 !important;
        }
        .fc .fc-button-primary:disabled {
            background-color: var(--brand) !important;
            opacity: .65;
        }

        .fc-col-header-cell-cushion {
            color: var(--brand) !important;
            font-weight: 600;
            text-decoration: none;
        }

        .fc-daygrid-day-number {
            color: #212529 !important;
            text-decoration: none;
        }

        .fc-theme-standard td,
        .fc-theme-standard th {
            border-color: #dee2e6 !important;
        }

        .fc-daygrid-day:hover {
            background-color: #f0f4ff;
            cursor: pointer;
        }

        .fc-day-today {
            background-color: #f3f685 !important;
        }

        /* ── Appointment count badge on day cells ── */
        .appointment-count {
            position: absolute;
            bottom: 4px;
            right: 4px;
            background: var(--accent);
            color: #fff;
            border-radius: 50%;
            width: 22px;
            height: 22px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: 700;
            line-height: 1;
        }

        /* ── Calendar / queue visibility ── */
        .calendar-container.hidden { display: none; }
        .queue-container { display: none; }
        .queue-container.active { display: block; }

        /* ── Queue items ── */
        .appointment-card {
            background: white;
            border: 1px solid #e0e0e0;
            border-radius: 6px;
            padding: 20px;
            margin-bottom: 15px;
            transition: all 0.2s;
            cursor: default;
        }
        .appointment-card:hover {
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            transform: translateX(4px);
        }
        .appointment-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 15px;
            border-bottom: 2px solid #f0f0f0;
        }
        .appointment-date {
            font-size: 18px;
            font-weight: 600;
            color: #333;
        }
        .appointment-badges { display: flex; gap: 8px; }
        .apt-type-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
        }
        .apt-type-prescription { background: #e3f2fd; color: #1976d2; }
        .apt-type-treatment     { background: #f3e5f5; color: #7b1fa2; }
        .status-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 500;
        }
        .status-scheduled   { background: #e3f2fd; color: #1976d2; }
        .status-checked-in  { background: #fff3e0; color: #f57c00; }
        .status-prescribed  { background: #f3e5f5; color: #7b1fa2; }
        .status-checked-out   { background: #e8f5e9; color: #388e3c; }
        .status-canceled    { background: #ffebee; color: #c62828; }
        .appointment-details { color: #666; font-size: 14px; line-height: 1.8; }
        .detail-row { display: flex; gap: 30px; margin-bottom: 8px; flex-wrap: wrap; }
        .detail-label { font-weight: 600; color: #555; }
        .detail-section { margin-top: 15px; padding-top: 15px; border-top: 1px solid #eee; }
        .section-title {
            font-weight: 700;
            color: #333;
            font-size: 14px;
            margin-bottom: 10px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .medication-item, .treatment-item {
            background: #f8f9fa;
            padding: 10px 15px;
            margin: 6px 0;
            border-radius: 4px;
            border-left: 3px solid var(--brand);
        }
        .resource-subitem {
            margin-top: 8px;
            margin-left: 15px;
            font-size: 13px;
        }
        .price-section {
            margin-top: 15px;
            padding: 15px;
            background: #f0f7ff;
            border-radius: 4px;
            border: 1px solid #b3d9ff;
        }
        .price-row { display: flex; justify-content: space-between; margin: 6px 0; }
        .price-total {
            font-weight: 700;
            font-size: 16px;
            padding-top: 10px;
            margin-top: 10px;
            border-top: 2px solid var(--brand);
        }
        .empty-queue { text-align: center; padding: 3rem; color: #adb5bd; }
        .empty-queue .material-icons-sharp { font-size: 3rem; display: block; margin-bottom: .5rem; }
    </style>
</head>
<body class="bg-light">
<div class="container-md py-4 px-4">

    <!-- Delete Feedback -->
    <?php if (!empty($_SESSION['deleteError'])): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($_SESSION['deleteError']); unset($_SESSION['deleteError']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php elseif (!empty($_SESSION['deleteSuccess'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            Appointment deleted successfully.
            <?php unset($_SESSION['deleteSuccess']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- ── CALENDAR VIEW ── -->
    <div id="calendarContainer" class="calendar-container">

        <!-- Header row -->
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
            <h4 class="mb-0 fw-semibold">
                <span class="material-icons-sharp align-middle me-1" style="font-size:1.4rem;">calendar_month</span>
                Appointments Calendar
            </h4>

            <!-- Jump-to selector -->
            <div class="d-flex align-items-center gap-2">
                <label class="text-muted small mb-0">Jump to:</label>
                <select id="monthSelect" class="form-select form-select-sm" style="width:auto;"></select>
                <select id="yearSelect"  class="form-select form-select-sm" style="width:auto;"></select>
                <button onclick="goToDate()" class="btn btn-sm btn-primary">Go</button>
            </div>
        </div>

        <!-- Calendar card -->
        <div class="card border">
            <div class="card-body p-3">
                <div id="calendar"></div>
            </div>
        </div>

    </div><!-- /calendarContainer -->

    <!-- ── QUEUE VIEW ── -->
    <div id="queueContainer" class="queue-container"></div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var calendarEl       = document.getElementById('calendar');
    var queueContainer   = document.getElementById('queueContainer');
    var calendarContainer = document.getElementById('calendarContainer');
    var events = <?php echo $eventsJson; ?>;
    var events  = <?php echo $eventsJson; ?>;
    var isAdmin = <?php echo json_encode(isset($_SESSION['role_id']) && $_SESSION['role_id'] == 5); ?>;

    var calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: 'dayGridMonth',
        headerToolbar: { left: 'title', center: '', right: 'prev,next today' },
        buttonText: { today: 'Current Month' },
        events: events,
        height: 'auto',

        datesSet: function () {
            var d = calendar.getDate();
            document.getElementById('monthSelect').value = d.getMonth();
            document.getElementById('yearSelect').value  = d.getFullYear();
        },

        dayCellDidMount: function (info) {
            if (calendar.view.type !== 'dayGridMonth') return;
            var cellDate  = info.date.toISOString().split('T')[0];
            var dayEvents = events.filter(function (e) { return e.start === cellDate; });
            if (dayEvents.length > 0) {
                var badge = document.createElement('div');
                badge.className   = 'appointment-count';
                badge.textContent = dayEvents.length;
                info.el.querySelector('.fc-daygrid-day-top').appendChild(badge);
            }
        },

        dateClick: function (info) {
            if (calendar.view.type === 'dayGridMonth') showQueueView(info.dateStr);
        }
    });

    calendar.render();
    initMonthYear(calendar);

    window.handleDeleteAppointment = function (appointmentId, btn) {
        if (!confirm('Are you sure you want to delete Appointment #' + appointmentId + '?\n\nThis will permanently remove all associated prescriptions, medications, and pricing records.')) {
            return;
        }

        var form = document.createElement('form');
        form.method = 'POST';
        form.action = window.location.pathname;

        var inputAction = document.createElement('input');
        inputAction.type  = 'hidden';
        inputAction.name  = 'deleteAppointment';
        inputAction.value = '1';

        var inputId = document.createElement('input');
        inputId.type  = 'hidden';
        inputId.name  = 'appointment_id';
        inputId.value = appointmentId;

        form.appendChild(inputAction);
        form.appendChild(inputId);
        document.body.appendChild(form);
        form.submit();
    };

    /* ── Month / year selector ── */
    function initMonthYear(cal) {
        var months = ['January','February','March','April','May','June',
                      'July','August','September','October','November','December'];
        var ms = document.getElementById('monthSelect');
        var ys = document.getElementById('yearSelect');

        months.forEach(function (m, i) {
            var o = document.createElement('option');
            o.value = i; o.textContent = m; ms.appendChild(o);
        });

        var now = new Date();
        for (var y = now.getFullYear() - 5; y <= now.getFullYear() + 2; y++) {
            var o = document.createElement('option');
            o.value = y; o.textContent = y; ys.appendChild(o);
        }

        ms.value = cal.getDate().getMonth();
        ys.value = cal.getDate().getFullYear();
    }

    window.goToDate = function () {
        var m = parseInt(document.getElementById('monthSelect').value);
        var y = parseInt(document.getElementById('yearSelect').value);
        calendar.gotoDate(new Date(y, m, 1));
    };

    /* ── Queue view ── */
    function showQueueView(dateStr) {
        history.pushState({ view: 'queue', date: dateStr }, '', '#queue-' + dateStr);

        var dayEvents = events.filter(function (e) { return e.start === dateStr; });
        var dateLabel = new Date(dateStr + 'T00:00:00')
            .toLocaleDateString('en-US', { weekday:'long', year:'numeric', month:'long', day:'numeric' });

        var html = '';

        html += '<div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">';
        html +=   '<div>';
        html +=     '<h5 class="mb-0 fw-semibold">' + dateLabel + '</h5>';
        html +=     '<small class="text-muted">' + dayEvents.length + ' appointment' + (dayEvents.length !== 1 ? 's' : '') + '</small>';
        html +=   '</div>';
        html +=   '<button class="btn btn-outline-secondary btn-sm" onclick="backToMonth()">';
        html +=     '<span class="material-icons-sharp align-middle" style="font-size:1rem;">arrow_back</span> Back to Calendar';
        html +=   '</button>';
        html += '</div>';

        if (dayEvents.length === 0) {
            html += '<div class="empty-queue">';
            html +=   '<span class="material-icons-sharp">event_busy</span>';
            html +=   '<p class="mb-0">No appointments scheduled for this day.</p>';
            html += '</div>';
        } else {
            dayEvents.forEach(function (event, index) {
                var p         = event.extendedProps;
                var aptType   = p.appointmentType || 'prescription';
                var statusKey = (p.status || 'Scheduled').toLowerCase().replace(/ /g, '-');

                html += '<div class="appointment-card">';

                html +=   '<div class="appointment-header">';
                // html +=     '<div class="appointment-date">' + new Date(dateStr + 'T00:00:00').toLocaleDateString('en-US', { year:'numeric', month:'long', day:'numeric' }) + '</div>';
                html +=    '<div class="appointment-date">Appointment #' + p.appointmentId + '</div>';
                html +=     '<div class="appointment-badges">';
                html +=       '<span class="apt-type-badge apt-type-' + aptType + '">' + aptType.charAt(0).toUpperCase() + aptType.slice(1) + '</span>';
                html +=       '<span class="status-badge status-' + statusKey + '">' + (p.status || 'Scheduled') + '</span>';
                html +=     '</div>';
                html +=   '</div>';

                html +=   '<div class="appointment-details">';
                html +=     (aptType === 'prescription') ? buildPrescription(p) : buildTreatment(p);
                html +=   '</div>';

                if (isAdmin) { // delete button
                    html += '<div style="display:flex; justify-content:flex-end; margin-top:12px; padding-top:10px; border-top:1px solid #f0f0f0;">';
                    html +=   '<button onclick="handleDeleteAppointment(' + p.appointmentId + ', this)" '
                            +   'style="display:inline-flex; align-items:center; gap:6px; padding:7px 16px; '
                            +          'background:#fff; color:#c62828; border:1px solid #e57373; border-radius:6px; '
                            +          'font-size:13px; font-weight:600; cursor:pointer; transition:background 0.2s;" '
                            +   'onmouseover="this.style.background=\'#ffebee\'" '
                            +   'onmouseout="this.style.background=\'#fff\'">'
                            +   '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>'
                            +   'Delete Appointment'
                            + '</button>';
                    html += '</div>';
                }

                html += '</div>';
            });
        }

        queueContainer.innerHTML = html;
        calendarContainer.classList.add('hidden');
        queueContainer.classList.add('active');
    }

    function buildPrescription(p) {
        var h = '';
        h += '<div class="detail-row">';
        h += '<span><span class="detail-label">Patient:</span> ' + p.patientName + '</span>';
        h += '<span><span class="detail-label">Patient ID:</span> ' + p.userId + '</span>';
        h += '</div>';

        h += '<div class="detail-row"><span><span class="detail-label">Doctor:</span> ' + p.doctor + '</span></div>';

        if (p.bloodPressure !== 'N/A' || p.weight !== 'N/A' || p.height !== 'N/A') {
            h += '<div class="detail-section"><div class="section-title">Check-in Data</div>';
            h += '<div class="detail-row">';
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
            p.prescribedTreatments.forEach(function (t) {
                h += '<div class="treatment-item"><strong>' + t.name + '</strong>';
                if (t.resources && t.resources.length > 0) {
                    h += '<div class="resource-subitem"><em>Resources:</em>';
                    t.resources.forEach(function (r) {
                        h += '<div>• ' + r.name + ' (Qty: ' + r.quantity + ')</div>';
                    });
                    h += '</div>';
                }
                h += '</div>';
            });
            h += '</div>';
        }

        if (p.prescribedMedications && p.prescribedMedications.length > 0) {
            h += '<div class="detail-section"><div class="section-title">Medications Prescribed</div>';
            p.prescribedMedications.forEach(function (m) {
                h += '<div class="medication-item"><strong>' + m.resource_name + '</strong><br>Quantity: ' + m.quantity;
                if (m.amount_per_day) h += ' | ' + m.amount_per_day + ' per day';
                if (m.day_amount)     h += ' for ' + m.day_amount + ' days';
                h += '</div>';
            });
            h += '</div>';
        }

        if (p.purchasedMedications && p.purchasedMedications.length > 0) {
            var medTotal = 0;
            h += '<div class="detail-section"><div class="section-title">Medications Purchased</div>';
            p.purchasedMedications.forEach(function (m) {
                h += '<div class="medication-item" style="display:flex;justify-content:space-between;">';
                h += '<span><strong>' + m.resource_name + '</strong> (Qty: ' + m.quantity + ')</span>';
                h += '<span><strong>₹' + parseFloat(m.amount_paid).toFixed(2) + '</strong></span>';
                h += '</div>';
                medTotal += parseFloat(m.amount_paid);
            });
            h += '<div class="price-section">';
            h += '<div class="price-row"><span>Medications Subtotal:</span><span>₹' + medTotal.toFixed(2) + '</span></div>';

            if (p.pricingAdjustments && p.pricingAdjustments.length > 0) {
                var consultationTotal = 0;
                var discountTotal = 0;
                p.pricingAdjustments.forEach(function (adj) {
                    var amt = parseFloat(adj.amount);
                    if (adj.adjustment_type === 'consultation') {
                        consultationTotal += amt;
                        h += '<div class="price-row"><span>Consultation Fee:</span><span>₹' + amt.toFixed(2) + '</span></div>';
                    } else if (adj.adjustment_type === 'discount') {
                        discountTotal += amt;
                        h += '<div class="price-row"><span style="color:#388e3c;">Discount:</span><span style="color:#388e3c;">-₹' + amt.toFixed(2) + '</span></div>';
                    }
                });
                medTotal = medTotal + consultationTotal - discountTotal;
            }

            h += '<div class="price-row price-total"><span>Total:</span><span>₹' + medTotal.toFixed(2) + '</span></div>';
            if (p.purchasedMedications[0] && p.purchasedMedications[0].payment_type) {
                h += '<div style="margin-top:10px;"><span class="detail-label">Payment Type:</span> ' + p.purchasedMedications[0].payment_type[0].toUpperCase() + p.purchasedMedications[0].payment_type.slice(1) + '</div>';
            }
            h += '</div></div>';
        } else if (p.pricingAdjustments && p.pricingAdjustments.length > 0) {
            // No medications purchased but there are adjustments (e.g. consultation only)
            var consultationTotal = 0;
            var discountTotal = 0;
            h += '<div class="detail-section"><div class="section-title">Pricing</div>';
            h += '<div class="price-section">';
            p.pricingAdjustments.forEach(function (adj) {
                var amt = parseFloat(adj.amount);
                if (adj.adjustment_type === 'consultation') {
                    consultationTotal += amt;
                    h += '<div class="price-row"><span>Consultation Fee:</span><span>₹' + amt.toFixed(2) + '</span></div>';
                } else if (adj.adjustment_type === 'discount') {
                    discountTotal += amt;
                    h += '<div class="price-row"><span style="color:#388e3c;">Discount:</span><span style="color:#388e3c;">-₹' + amt.toFixed(2) + '</span></div>';
                }
            });
            var adjTotal = consultationTotal - discountTotal;
            h += '<div class="price-row price-total"><span>Total:</span><span>₹' + adjTotal.toFixed(2) + '</span></div>';
            var consultPayment = p.pricingAdjustments.find(function(a) { return a.payment_type; });
            if (consultPayment && consultPayment.payment_type) {
                h += '<div style="margin-top:10px;"><span class="detail-label">Payment Type:</span> ' + consultPayment.payment_type[0].toUpperCase() + consultPayment.payment_type.slice(1) + '</div>';
            }
            h += '</div></div>';
        }

        return h;
    }

    function buildTreatment(p) {
        var h = '';
        h += '<div class="detail-row">';
        h += '<span><span class="detail-label">Patient:</span> ' + p.patientName + '</span>';
        h += '<span><span class="detail-label">Patient ID:</span> ' + p.userId + '</span>';
        h += '</div>';
        
        h += '<div class="detail-row">';
        h += '<span><span class="detail-label">Prescribing Doctor:</span> ' + p.doctor + '</span>';
        h += '<span><span class="detail-label">Therapist:</span> ' + p.therapist + '</span>';
        h += '</div>';

        if (p.treatmentApplied) {
            h += '<div class="detail-section"><div class="section-title">Treatment Applied</div>';
            h += '<div class="treatment-item"><strong>' + p.treatmentApplied + '</strong>';
            
            if (p.treatmentResources && p.treatmentResources.length > 0) {
                h += '<div class="resource-subitem"><em>Resources used:</em>';
                p.treatmentResources.forEach(function (r) {
                    h += '<div>• ' + r.name + ' (Qty: ' + r.quantity + ')</div>';
                });
                h += '</div>';
            }
            
            h += '</div></div>';
        }

        var treatmentTotal = parseFloat(p.treatmentTotal || 0);
        var consultationTotal = 0;
        var discountTotal = 0;
        var hasAdjustments = p.pricingAdjustments && p.pricingAdjustments.length > 0;

        if (treatmentTotal > 0 || hasAdjustments) {
            h += '<div class="detail-section"><div class="price-section">';

            // Treatment cost line item
            if (treatmentTotal > 0) {
                h += '<div class="price-row"><span>Treatment Subtotal:</span><span>₹' + treatmentTotal.toFixed(2) + '</span></div>';
            }

            // Consultation and discount line items
            if (hasAdjustments) {
                p.pricingAdjustments.forEach(function (adj) {
                    var amt = parseFloat(adj.amount);
                    if (adj.adjustment_type === 'consultation') {
                        consultationTotal += amt;
                        h += '<div class="price-row"><span>Consultation Fee:</span><span>₹' + amt.toFixed(2) + '</span></div>';
                    } else if (adj.adjustment_type === 'discount') {
                        discountTotal += amt;
                        h += '<div class="price-row"><span style="color:#388e3c;">Discount:</span><span style="color:#388e3c;">-₹' + amt.toFixed(2) + '</span></div>';
                    }
                });
            }

            var grandTotal = treatmentTotal + consultationTotal - discountTotal;
            h += '<div class="price-row price-total"><span>Total:</span><span>₹' + grandTotal.toFixed(2) + '</span></div>';

            if (p.treatmentPaymentType) {
                h += '<div style="margin-top:10px;"><span class="detail-label">Payment Type:</span> ' + p.treatmentPaymentType[0].toUpperCase() + p.treatmentPaymentType.slice(1) + '</div>';
            }

            h += '</div></div>';
        }

        return h;
    }

    /* ── Back to calendar ── */
    window.backToMonth = function () {
        history.pushState({ view: 'calendar' }, '', '#calendar');
        queueContainer.classList.remove('active');
        calendarContainer.classList.remove('hidden');
    };

    window.addEventListener('popstate', function (e) {
        if (e.state && e.state.view === 'queue') {
            showQueueView(e.state.date);
        } else {
            queueContainer.classList.remove('active');
            calendarContainer.classList.remove('hidden');
        }
    });

    history.replaceState({ view: 'calendar' }, '', '#calendar');

    window.viewAppointment = function (id) {
        window.location.href = 'view_appointment.php?appointment_id=' + id;
    };
});
</script>
<?php include '../layout/footer.php'; ?>