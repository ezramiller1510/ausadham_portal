<?php
    $conn = new Connection();
    $c = $conn->make_connection();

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
    function selectQuery($c,$sql, $parameter,$typeString){
        $stmt = $c->prepare($sql);
        bindParamsFromArray($stmt, $typeString, $parameter);
        $stmt->execute();

        $result = $stmt->get_result();   // <-- fetchable result set

        $data = $result->fetch_all(MYSQLI_ASSOC); 
        return $data;
    }

    function restructureTP($data){
        $structured = [];

        foreach ($data as $row) {

            $planId = $row['treatment_plan_id'];

            // If plan not seen yet, create base structure
            if (!isset($structured[$planId])) {

                $structured[$planId] = [
                    "treatment_plan_id" => $planId,
                    "treatment_plan_name" => $row['treatment_plan_name'],
                    "treatment_name" => $row['treatment_name'],
                    "remaining_appointments" => $row['remaining_appointments'],
                    "prescribed_appointments_amt" => $row['prescribed_appointments_amt'],
                    "medications" => []
                ];
            }

            // If medication exists, push into medications array
            if (!empty($row['resource_name'])) {

                $structured[$planId]["medications"][] = [
                    "name" => $row['resource_name'],
                    "dose" => $row['quantity']
                ];
            }
        }

        // Re-index numerically
        $structured = array_values($structured);
        return $structured;
    }




    // edit the sql so it will filter by active or inactive
    $treatment_plan_sql =   
        "SELECT 
            COALESCE(tp.prescribed_appointments_amt - st.subtractedAmt, tp.prescribed_appointments_amt) AS remaining_appointments, 
            tp.prescribed_appointments_amt,
            st.subtractedAmt, 
            t.treatment_name, 
            tp.treatment_id, 
            tp.treatment_plan_id, 
            tp.treatment_price, 
            tp.user_id, 
            tp.treatment_plan_name,
            r.resource_name,
            tar.quantity
        FROM treatment_plan tp 
        JOIN treatments t 
            ON t.treatment_id = tp.treatment_id
        LEFT JOIN (SELECT COUNT(th.treatment_plan_id) AS subtractedAmt, th.treatment_plan_id  
            FROM treatment_history th
            JOIN appointments a
            ON a.appointment_id = th.appointment_id
            WHERE a.appointment_state = 2
            GROUP BY th.treatment_plan_id) st
            ON st.treatment_plan_id = tp.treatment_plan_id
        LEFT JOIN tp_associated_resources tar
            ON tp.treatment_plan_id = tar.treatment_plan_id
        LEFT JOIN resources r
            ON tar.resource_id = r.resource_id
        WHERE user_id = ?";

    $testSql = "SELECT * FROM treatment_plan tp
                WHERE user_id = ?";


    if (isset($_GET['patient_id']) && $_SESSION['role_id'] != 1){ //)
        $patient_id = $_GET['patient_id'];
        $active_status = null;

        if (empty($_GET['active_status'])){
            $active_status = "all";
        }else{
            $active_status = $_GET['active_status'];
        }
        $all_plans = selectQuery($c,$treatment_plan_sql,[$patient_id],"i");

        // filter in PHP
        $treatment_name_filter = trim($_GET['treatment_name'] ?? '');
        if ($active_status === 'active') {
            $plans = array_filter($all_plans, fn($p) => $p['remaining_appointments'] > 0);
        } elseif ($active_status === 'inactive') {
            $plans = array_filter($all_plans, fn($p) => $p['remaining_appointments'] <= 0);
        } else {
            $plans = $all_plans;
        }

        // Apply treatment name filter on top of status filter
        if (!empty($treatment_name_filter)) {
            $plans = array_filter($plans, fn($p) => stripos($p['treatment_name'], $treatment_name_filter) !== false
                || stripos($p['treatment_plan_name'], $treatment_name_filter) !== false);
        }
        $plans = restructureTP($plans);

        // populate the values of the patients treatment_plans
    }

    if ($_SESSION['role_id'] == 1){
        $active_status = null;

        if (empty($_GET['active_status'])){
            $active_status = "all";
        }else{
            $active_status = $_GET['active_status'];
        }
        $all_plans = selectQuery($c,$treatment_plan_sql,[$_SESSION['user_id']],"i");
        
        // filter in PHP
        $treatment_name_filter = trim($_GET['treatment_name'] ?? '');
        if ($active_status === 'active') {
            $plans = array_filter($all_plans, fn($p) => $p['remaining_appointments'] > 0);
        } elseif ($active_status === 'inactive') {
            $plans = array_filter($all_plans, fn($p) => $p['remaining_appointments'] <= 0);
        } else {
            $plans = $all_plans;
        }

        // Apply treatment name filter on top of status filter
        if (!empty($treatment_name_filter)) {
            $plans = array_filter($plans, fn($p) => stripos($p['treatment_name'], $treatment_name_filter) !== false
                || stripos($p['treatment_plan_name'], $treatment_name_filter) !== false);
        }
        $plans = restructureTP($plans);
    }

?>

<div class="container">

    <div id="treatmentPlanCarousel" class="carousel slide" data-bs-interval="false">
        <div class="carousel-inner">

            <!-- First view: Treatment table -->
            <div class="carousel-item active">
                <div class="container py-4 ">
                    <!-- Filters + Search (NO BIG GAP) -->
                    <div class="card mb-3">
                        
                        <div class="card-header bg-light fw-semibold">
                            Filter Treatment Plans
                        </div>
                        <div class="card-body">
                            <form action="" method="get" class="row g-2 align-items-center">

                                <!-- Search by treatment name -->
                                <div class="col-md-6">
                                    <div class="input-group">
                                        <span class="input-group-text bg-white">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" class="text-muted" viewBox="0 0 16 16">
                                                <path d="M11.742 10.344a6.5 6.5 0 1 0-1.397 1.398l3.85 3.85a1 1 0 0 0 1.415-1.415l-3.868-3.833zm-5.242 1.156a5.5 5.5 0 1 1 0-11 5.5 5.5 0 0 1 0 11z"/>
                                            </svg>
                                        </span>
                                        <input type="text" id="treatmentSearch" class="form-control form-control-sm"
                                            placeholder="Search by treatment name..." name="treatment_name"
                                            value="<?= htmlspecialchars($_GET['treatment_name'] ?? '', ENT_QUOTES) ?>">
                                    </div>
                                </div>

                                <!-- Status filter -->
                                <div class="col-md-3">
                                    <select id="statusFilter" name="active_status" class="form-select form-select-sm">
                                        <option value="all"     <?= ($active_status ?? 'all') === 'all'     ? 'selected' : '' ?>>All Statuses</option>
                                        <option value="active"  <?= ($active_status ?? '')    === 'active'  ? 'selected' : '' ?>>Active</option>
                                        <option value="inactive"<?= ($active_status ?? '')    === 'inactive'? 'selected' : '' ?>>Inactive</option>
                                    </select>
                                    <input type="hidden" name="patient_id" value="<?= $_GET['patient_id'] ?? '' ?>">

                                </div>

                                <!-- Apply button -->
                                <div class="col-md-3">
                                    <button class="btn btn-primary btn-sm w-100">
                                        Apply Filters
                                    </button>
                                </div>

                            </form>
                        </div>
                    </div>

                    <div id="tpCardContainer">
                        <?php foreach ($plans as $plan): 

                            $remaining = $plan['remaining_appointments'];
                            $total = $plan['prescribed_appointments_amt'];
                            $percent = $total > 0 ? round(($remaining / $total) * 100) : 0;

                            $isActive = $remaining > 0;

                                $badgeClass = $isActive ? "text-bg-success" : "text-bg-secondary";
                                $badgeText  = $isActive ? "Active" : "Inactive";

                                $progressClass = $isActive ? "bg-success" : "bg-secondary";
                            ?>

                            <div class="card mb-3 border-start border-1">
                                <div class="card-body p-4">
                                    <div class="row g-3">

                                        <!-- LEFT -->
                                        <div class="col-md-8">

                                            <!-- Title + Badge -->
                                            <div class="d-flex align-items-center gap-2 mb-2">
                                                <h5 class="fw-semibold mb-0">
                                                    <?= htmlspecialchars($plan['treatment_plan_name'] ?: 'Untitled') ?>
                                                </h5>
                                                <span class="badge <?= $badgeClass ?>">
                                                    <?= $badgeText ?>
                                                </span>
                                            </div>

                                            <!-- Treatment Type -->
                                            <p class="text-muted small mb-1">
                                                <span class="fw-semibold text-body">Treatment:</span>
                                                <?= htmlspecialchars($plan['treatment_name']) ?>
                                            </p>

                                            <!-- Remaining -->
                                            <p class="small mb-1">
                                                <span class="fw-semibold">Days Remaining:</span>
                                                <?= $remaining ?>
                                                <span class="text-muted">/ <?= $total ?></span>
                                            </p>

                                            <div class="progress mb-3">
                                                <div class="progress-bar <?= $progressClass ?>"
                                                    role="progressbar"
                                                    style="width: <?= $percent ?>%">
                                                </div>
                                            </div>

                                            <!-- Medications -->
                                            <p class="text-uppercase text-muted fw-semibold small mb-2">
                                                Medications
                                            </p>

                                            <ul class="list-group list-group-flush">

                                                <?php if (!empty($plan['medications'])): ?>
                                                    <?php foreach ($plan['medications'] as $med): ?>
                                                        <li class="list-group-item d-flex justify-content-between align-items-center px-0 py-1">
                                                            <span class="small">
                                                                <?= htmlspecialchars($med['name']) ?>
                                                            </span>
                                                            <span class="badge text-bg-secondary rounded-pill">
                                                                <?= htmlspecialchars($med['dose']) ?>
                                                            </span>
                                                        </li>
                                                    <?php endforeach; ?>
                                                <?php else: ?>
                                                    <li class="list-group-item px-0 py-1 text-muted small">
                                                        None
                                                    </li>
                                                <?php endif; ?>

                                            </ul>

                                        </div>

                                        <!-- RIGHT -->
                                        <div class="col-md-4 d-flex flex-column justify-content-end gap-2">

                                            <button 
                                                onclick="fetchPlanHistory(<?= $plan['treatment_plan_id'] ?>)" 
                                                class="btn btn-primary btn-sm"
                                                data-bs-toggle="modal" 
                                                data-bs-target="#treatmentHistoryModal">
                                                Treatment Plan Appointments
                                            </button>

                                            <?php if (!isset($_SESSION['role_id']) || $_SESSION['role_id'] != 1): ?>
                                                <button 
                                                    onclick="pullTreatmentPlanData(<?= $plan['treatment_plan_id'] ?>)"
                                                    class="btn btn-outline-secondary btn-sm"
                                                    data-bs-target="#treatmentPlanCarousel" 
                                                    data-bs-slide-to="1"
                                                >
                                                    Edit Plan
                                                </button>
                                            <?php endif; ?>

                                        </div>

                                    </div>
                                </div>
                            </div>

                            <?php endforeach; ?>
                        </div>
                    </div>

                </div>

                <!-- Second view: Add treatment form -->
                <div class="carousel-item">
                    <?php
                        render("../doctor/treatmentAssignmentPage.php",[]);
                    ?>
                </div>

            </div>
        </div>



        <!-- Modal -->
        <div class="modal fade" id="treatmentHistoryModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">

                    <!-- Modal Header -->
                    <div class="modal-header">
                        <h5 class="modal-title fw-semibold">Appointments tied to this Treatment Plan</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>

                    <!-- Modal Body -->
                    <div class="modal-body">
                        <div class="d-flex flex-column"  id="planTimeline">
                        </div>
                    </div>

                    <!-- Modal Footer -->
                    <div class="modal-footer">
                        <button class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    </div>

                </div>
            </div>
        </div>


    </div>

</div>
<script src="<?= BASE_URL . '/public/js/treatmentPlanComponentScript.js' ?>"></script>