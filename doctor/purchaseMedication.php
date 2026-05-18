<!-- i need to link to this page -->
<?php

    include "../layout/header.php";
    include BASE_PATH . "/Connection.php";



function render($file, $vars = []) {
    extract($vars); // turn array keys into variables
    include $file;
}

// helpful query functions 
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

function insertQuery($c,$sql, $parameter,$typeString){
    $stmt = $c->prepare($sql);
    bindParamsFromArray($stmt, $typeString, $parameter);
    $stmt->execute();

    $primary_key = $c->insert_id;

    
    return $primary_key;
}

function selectQuery($c,$sql, $parameter,$typeString){
    $stmt = $c->prepare($sql);
    if(!empty($parameter)){
        bindParamsFromArray($stmt, $typeString, $parameter);
    }
    $stmt->execute();

    $result = $stmt->get_result();   // <-- fetchable result set

    $data = $result->fetch_all(MYSQLI_ASSOC); 
    return $data;
}

function updateQuery($c,$sql,$parameter,$typeString){
    $stmt = $c->prepare($sql);
    bindParamsFromArray($stmt, $typeString, $parameter);
    $stmt->execute();
}

function deleteQuery($c,$sql,$parameter,$typeString){
    $stmt = $c->prepare($sql);
    bindParamsFromArray($stmt, $typeString, $parameter);
    $stmt->execute();
}


function medicationRow($medData) {
    $hasAppointment = !empty($medData['appointment_id']) ? "Yes" : "No";

    return "<tr>
        <td>{$medData['usage_date']}</td>
        <td>{$medData['resource_name']}</td>
        <td>{$medData['resource_type']}</td>
        <td>{$medData['quantity']}</td>
        <td>{$medData['amount_paid']}</td>
        <td>{$medData['payment_type']}</td>
        <td>{$hasAppointment}</td>
    </tr>";
}

function purchasedMedicationsSql() {

    $name = $_GET['medicationName'] ?? null;
    $form = $_GET['medicationForm'] ?? null;
    $date = $_GET['date'] ?? null;

    $sql = "SELECT ru.*, r.resource_name, rf.resource_type
            FROM resources_used ru
            JOIN resources_purchased rp
                ON rp.inventory_entry_id = ru.inventory_entry_id
            JOIN resources r
                ON r.resource_id = rp.resource_id
            JOIN resource_forms rf
                ON rf.resource_type_id = rp.resource_type_id";

    $conditions = [];

    if (empty($date)) {
        $conditions[] = "DATE(ru.usage_date) = CURDATE()";
    } else {
        $conditions[] = "DATE(ru.usage_date) = '" . addslashes($date) . "'";
    }

    if (!empty($name)) {
        $conditions[] = "r.resource_name LIKE '%" . addslashes($name) . "%'";
    }

    if (!empty($form)) {
        $conditions[] = "rf.resource_type LIKE '%" . addslashes($form) . "%'";

    }

    $conditions[] = "ru.payment_type IS NOT NULL"; // only show purchased medications

    if (!empty($conditions)) {
        $sql .= " WHERE " . implode(" AND ", $conditions);
    }

    // $conditions[] = "ru.amount_paid > 0";

    $sql .= " ORDER BY ru.usage_date";

    return $sql;
}



                            

    $conn = new Connection();
    $c = $conn->make_connection();
    $purchasedMedicationsSql = purchasedMedicationsSql();
    $resultados = selectQuery($c,$purchasedMedicationsSql,[],"");

?>
    <body>


    <div id="medicationCarousel" class="carousel slide mt-3" data-bs-interval="false">
        <div class="carousel-inner">

            <!-- First view: Treatment table -->
            <div class="carousel-item active">
                <div class="container w-75 py-4 mt-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <h3 class="fw-bold"><i class="bi bi-receipt me-2"></i> Purchased Medications</h3>
                        <button class="btn btn-primary"
                                data-bs-target="#medicationCarousel" 
                                data-bs-slide-to="1"> Purchase Medication </button>
                    </div>

                    <div class="border rounded border-1 m-2">
                        <div class="card-header py-2 px-3 d-flex align-items-center gap-2" 
                            data-bs-toggle="collapse" data-bs-target="#filterCollapse" 
                            style="cursor: pointer;">
                            <i class="bi bi-funnel-fill"></i>
                            <span class="fw-semibold">Filter Results</span>
                            <i class="bi bi-chevron-down ms-auto"></i>
                        </div>
                        <div class="collapse" id="filterCollapse">
                            <div class="bg-light px-3 py-3 border-top">
                                <form action="" method="get" class="row g-2 align-items-center">

                                    <div class="col-auto flex-fill">
                                        <label class="form-label text-muted small mb-1">Date</label>
                                        <input type="date" id="date" name="date" class="form-control form-control-sm">
                                    </div>

                                    <div class="col-auto flex-fill">
                                        <label class="form-label text-muted small mb-1">Medication Name</label>
                                        <input type="text" name="medicationName" class="form-control form-control-sm" placeholder="e.g. Amoxicillin...">
                                    </div>

                                    <div class="col-auto flex-fill">
                                        <label class="form-label text-muted small mb-1">Medication Form</label>
                                        <input type="text" name="medicationForm" class="form-control form-control-sm" placeholder="e.g. Tablet, Capsule...">
                                    </div>

                                    <div class="col-auto align-self-end">
                                        <button type="submit" class="btn btn-primary btn-sm w-100">
                                            <i class="bi bi-search me-1"></i> Search
                                        </button>
                                    </div>

                                </form>
                            </div>
                        </div>
                    </div>


            <?php if (!empty($resultados)) { ?>

                <table id="appointmentsDisplayTable" class="table align-middle table-borderless bg-white shadow-sm">
                    <thead class="table-light">
                        <tr>
                            <th>Date & Time</th>
                            <th>Medication Name</th>
                            <th>Form</th>
                            <th>Quantity</th>
                            <th>Price</th>
                            <th>Payment Type </th>
                            <th>Appointment</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                            foreach ($resultados as $row) {
                                echo medicationRow($row);
                            }
                        ?>
                    </tbody>
                </table>

            <?php } else { ?>

                <div class="text-center mt-4">
                    <h5>No medications found for</h5>
                    <p class="text-muted">
                        <?= !empty($_GET['date']) ? $_GET['date'] : date('Y-m-d') ?>
                    </p>                
                </div>

            <?php } ?>



                </div>
            </div>
            <div class="carousel-item">
                <div class="container w-75 py-4 mt-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <h3 class="fw-bold"><i class="bi bi-capsule me-2"></i> Medication Purchase </h3>
                        <button onclick="onTreatmentClick(this)" class="btn btn-primary"> + Select Medication</button>
                    </div>

                    <div id="addTreatment" class="container shadow card p-4 mb-4 w-75"  style="display:none">
                        <form action="" type="post" method="post" id="addTreatmentForm" class="shouldDisable">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                            <h4 class="text-center fw-bold">Add Medicine</h4>
                                <button type="button" onclick="onTreatmentClick(this)" class="btn btn-danger btn-m  d-flex align-items-center justify-content-center" style="width:32px; height:32px;">
                                &times;
                                </button>                
                            </div>


                            <!-- Search Bar -->
                            <div class="input-group mb-3">
                                <input id="searchTreatments" name="treatment" type="text" class="form-control" placeholder="Search...">
                                <button  type="submit" value="search"  class="btn btn-primary treatmentSearchBtn">Search</button>
                            </div>

                            <!-- Filters -->
                            <div class="d-flex justify-content-center mb-3 gap-2">
                                <button  type="submit" name="treatmentSearchAct" value="medicine" class="btn btn-outline-secondary btn-sm treatmentSearchBtn">All Medicines</button>
                            </div>

                            <!-- Table -->
                            <div class="table-responsive" id="resourceTreatmentTables" style="max-height: 250px; overflow-y: auto;">

                            </div>
                        </form>
                    </div>

                    <div class='text-center mt-5' id="purchaseMessage">
                        <br>
                        <h5>Select a Medication to Purchase</h5>

                    </div>

                    <!-- Medication Table -->
                    <div id="medtableinfo" class="canDisable card mb-4 shadow-sm" style="display:none">
                        <div class="card-header fw-bold">Medications</div>

                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table id="prescribedMedsTable" class="table table-bordered m-0 align-middle text-center">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Name</th>
                                            <th>Form</th>
                                            <th>Units Per Days</th>
                                            <th>Amount of Days</th>
                                            <th>Total Units</th>
                                            <th>Price</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="medicationRows"></tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Footer with Total Price -->
                        <div class="card-footer">
                            <div class="d-flex align-items-center gap-2">
                                <span class="fw-semibold fs-5">Total Price:</span>
                                <span id="totalPriceLabel" class="fw-semibold fs-5"></span>
                            </div>
                        </div>
                    </div>


                    <!-- Payment Type -->
                    <div class="canDisable card mb-4 shadow-sm" style="display:none" id="reciptInfo">
                        <div class="card-header fw-bold">Purchase</div>

                        <div class="card-body row align-items-end">
                            <div class="col-6 mb-2 mt-0">                    
                                <ul class="list-group list-group-flush">
                                    <li class="list-group-item d-flex justify-content-between">
                                        <span class="fw-normal">Medication</span>
                                        <span id="medication-price">$0.00</span>
                                    </li>
                                    
                                    
                                    <li class="list-group-item d-flex justify-content-between bg-light fw-bold">
                                        <span class="text-uppercase">Total Price</span>
                                        <span id="final-total">$0.00</span>
                                    </li>
                                    
                                </ul>
                            </div>
                            <div class='col-3 mb-2'>
                                <select id="paymentType" class="form-select">
                                    <option selected disabled>Select Payment Method</option>
                                    <option value="cash">Cash</option>
                                    <option value="gpay">G-Pay</option>
                                </select>
                            </div>
                            <div class='col-3 mb-2'>
                                <button type="button" id="confirmMedicationPurchase" class="btn btn-primary btn-m px-5">Purchase</button>
                            </div>

                        </div>
                    </div>

                    <div class="d-flex justify-content-center mt-4">
                        <button type="button" class="btn btn-secondary" onclick="location.reload(true);">Return to Medications Purchased</button>
                    </div>
                </div>

            </div>
        </div>
    </div>
    


    <!-- modal popup -->
    <div class="modal fade" id="editMedPrescription" tabindex="-1" aria-labelledby="editMedicationModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content shadow">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold" id="editMedicationModalLabel">Prescribe Medication</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="medName"  class="form-label fw-semibold">Medication Name</label>
                        <label  id="medName"></label>
                        <input type='hidden' id="resource_name"></input>
                    <!-- <input type="text" class="form-control"  disabled> -->
                    </div>
                    <div class='d-flex justify-content-center'>
                        <div class='row justify-content-center'>
                            <!-- <div class='col-3'>
                                <label for="medName"  class="form-label fw-semibold">Amount Per Day</label>
                                <input type="number" id='amountPerDay' name="amount_per_day" class="changeInputClass form-control w-50 mx-auto" class='w-50' placeholder="0" disabled/>
                            </div>
                            <div class='col-3'>
                                <label for="medName"  class="form-label fw-semibold">Amount Of Days</label>
                                <input type="number" id="amountOfDays" name="day_amount" class="changeInputClass form-control w-50 mx-auto" placeholder="0" disabled/>
                            </div> -->
                            <div class=''>
                                <label for="medName"   class="form-label fw-semibold">Total Quantity</label>
                                <input type="number" id="totalQuantity" name="total_quantity" class="changeInputClass form-control w-50 mx-auto" placeholder="0" disabled/>
                            </div>
                        
                        </div>
                    </div>

                    <form>
                        <!-- Sub-entry section -->
                        <!-- Add stock entry -->
                        <div class="mb-4">
                            <div class="card-header fw-semibold">Add Stock Entry</div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                <table id="availibleStock" class="table table-bordered table-sm align-middle mb-0">
                                    <thead class="table-light text-center">
                                    <tr>
                                        <th>Quantity</th>
                                        <th>Sell Price</th>
                                        <th>Form</th>
                                        <th>Expiry Date</th>
                                        <th>Auto Select</th>
                                        <th>Custom</th>
                                    </tr>
                                    </thead>
                                    <tbody>


                                    </tbody>
                                </table>
                                </div>
                            </div>
                        </div>

                        <!-- Existing stock table -->
                        <div class="mb-4">
                        <h6 class="fw-semibold">Total prescribed medications</h6>
                        <div class="table-responsive">
                            <table id="medicineQuantities" class="table table-bordered  table-sm align-middle">
                                <thead class="table-light">
                                    <tr class="text-center">
                                    <th scope="col">Stocked_id</th>
                                    <th scope="col">Prescribed Amount</th>
                                    <th scope="col">calculated_price</th>
                                    <th scope="col">Form</th>
                                    <th scope="col">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                    <td class="text-center">nothing selected yet</td>
                                    
                                    </tr>
                                    <!-- More rows can be added dynamically -->
                                </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="border-1">
                            <div class="card-body py-2">
                                <div class="row align-items-center">
                                    <div class="col-auto">
                                        <label class="fw-semibold mb-0">Total Price:</label>
                                    </div>
                                    <div class="col">
                                        <label id="resourcePrice" class="fw-semibold mb-0"></label>
                                    </div>
                                </div>
                            </div>
                        </div>


                    </form>
                    <div class="text-center">
                        <button type="button" class="btn btn-outline-danger" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>
    </div>



    <script src="..\public\js\purchaseMedication.js"></script> 
    <script src="..\public\js\checkout.js"></script>

<?php include '../layout/footer.php'; ?>