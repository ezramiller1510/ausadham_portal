<?php
ob_start();
include "../layout/header.php";
include BASE_PATH . "/Connection.php";

$conn = new Connection();
$c = $conn->make_connection();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Sharp" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.19/index.global.min.js"></script>
    <title>Revenue Calendar</title>
<style>
.fc-daygrid-event { display: none; }
.fc .fc-toolbar-title { font-size: 1.4rem; font-weight: 700; }
.fc .fc-button-primary { background-color: #0c3c8f !important; border-color: #0c3c8f !important; }
.fc .fc-button-primary:hover { background-color: #0a3278 !important; border-color: #0a3278 !important; }
.fc .fc-button-primary:disabled { background-color: #0c3c8f !important; opacity: .65; }
.fc-col-header-cell-cushion { color: #0c3c8f !important; font-weight: 600; text-decoration: none; }
.fc-daygrid-day-number { color: #212529 !important; text-decoration: none; }
.fc-theme-standard td, .fc-theme-standard th { border-color: #dee2e6 !important; }
.fc-day-today { background-color: #f3f685 !important; }
.fc-daygrid-day { cursor: pointer; }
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
.btn { border-radius: 0.375rem !important; }
.btn:focus, .btn:active, .btn:focus-visible { box-shadow: none !important; }
</style>
</head>
<body class="bg-light">

<div class="container-xl py-4 px-4">

    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
        <h4 class="mb-0 fw-semibold">
            <span class="material-icons-sharp align-middle me-1" style="font-size:1.4rem;">calendar_month</span>
            Revenue Calendar
        </h4>
        <small class="text-muted"><?= date('F j, Y') ?></small>
    </div>

    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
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

</div>

<!-- DAILY BREAKDOWN MODAL -->
<div class="modal fade" id="breakdownModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold d-flex align-items-center gap-2">
                    <span class="material-icons-sharp" style="font-size:1.1rem;color:#0c3c8f;">receipt_long</span>
                    <span id="bdModalLabel">Daily Breakdown</span>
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
document.addEventListener('DOMContentLoaded', function () {

    const calEl = document.getElementById('finCalendar');
    const ms    = document.getElementById('calMonthSelect');
    const ys    = document.getElementById('calYearSelect');

    const months = ['January','February','March','April','May','June','July','August','September','October','November','December'];
    months.forEach((m, i) => {
        const o = document.createElement('option');
        o.value = i; o.textContent = m; ms.appendChild(o);
    });
    const now = new Date();
    for (let y = now.getFullYear() - 5; y <= now.getFullYear() + 2; y++) {
        const o = document.createElement('option');
        o.value = y; o.textContent = y; ys.appendChild(o);
    }

    function fmt2(n) {
        return '₹' + Math.abs(n).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }

    function payBadges(obj) {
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

            <div style="font-size:0.65rem;text-transform:uppercase;letter-spacing:.08em;color:#adb5bd;font-weight:700;margin-bottom:8px;padding-bottom:6px;border-bottom:1px solid #f0f0f0;">Revenue</div>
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

            <div style="font-size:0.65rem;text-transform:uppercase;letter-spacing:.08em;color:#adb5bd;font-weight:700;margin-bottom:8px;padding-bottom:6px;border-bottom:1px solid #f0f0f0;">Deficits</div>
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

    async function openDayBreakdown(date) {
        const bdModal      = new bootstrap.Modal(document.getElementById('breakdownModal'));
        const bdModalBody  = document.getElementById('bdModalBody');
        const bdModalLabel = document.getElementById('bdModalLabel');

        bdModalLabel.textContent = 'Daily Breakdown — ' + date;
        bdModalBody.innerHTML = `<div class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm me-2"></div> Loading...</div>`;
        bdModal.show();
        const res  = await fetch(`../admin/getFinancialBreakdown.php?type=day&date=${date}`);
        const data = await res.json();
        renderBreakdown(data, bdModalBody);
    }

    async function loadMonthData(year, month) {
        document.querySelectorAll('.day-profit-badge').forEach(el => el.remove());
        document.querySelectorAll('.fc-daygrid-day').forEach(el => {
            const frame = el.querySelector('.fc-daygrid-day-frame');
            if (frame) frame.style.background = '';
        });

        const response = await fetch(`../admin/getMonthlyProfit.php?year=${year}&month=${month}`);
        const data = await response.json();

        const profitEl = document.getElementById('calMonthProfit');
        const val = parseFloat(data.month_total);
        profitEl.textContent = (val < 0 ? '-' : '') + '₹' + Math.abs(val).toFixed(2);
        profitEl.className = 'fw-bold' + (val > 0 ? ' text-success' : val < 0 ? ' text-danger' : ' text-dark');
        profitEl.style.fontSize = '2rem';
        profitEl.style.lineHeight = '1';

        const maxProfit = Math.max(...Object.values(data.daily).filter(v => v > 0), 1);
        const maxLoss   = Math.abs(Math.min(...Object.values(data.daily).filter(v => v < 0), 0));

        for (const [date, profit] of Object.entries(data.daily)) {
            if (profit === 0) continue;
            const cellMonth = parseInt(date.split('-')[1]);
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

    const finCalendar = new FullCalendar.Calendar(calEl, {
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