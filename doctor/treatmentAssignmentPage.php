<?php
    // include_once __DIR__ . "/../../config.php"; 
    // include_once __DIR__ . '/../header.php
    
    $conn = new Connection();
    $c = $conn->make_connection();

    $sql = "SELECT * FROM resources WHERE status = 'active'";
    $result = $c->query($sql);


?>


<div class="container w-75 py-4">

    <div class="shouldDisable d-flex justify-content-between align-items-center mb-4">
        <h4 class="mb-0"> Treatement Plan</h4>
        <button onclick="onTreatmentClick(this)" class="btn btn-primary mt-2"> + Prescribe Treatment or Medication</button>
    </div>
    <div id="addTreatment" class="container shadow card p-4 mb-4 w-75"  style="display:none">
        <form action="" type="post" method="post" id="addTreatmentForm" class="shouldDisable">
            <div class="d-flex justify-content-between align-items-center mb-2">
            <h4 class="text-center fw-bold">Prescribe Treatment / Medicine</h4>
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
                <button  type="submit" name="treatmentSearchAct" value="treatment" class="btn btn-outline-secondary btn-sm treatmentSearchBtn">All Treatments</button>
                <button  type="submit" name="treatmentSearchAct" value="medicine" class="btn btn-outline-secondary btn-sm treatmentSearchBtn">All Medicines</button>
            </div>

            <!-- Table -->
            <div class="table-responsive" id="resourceTreatmentTables" style="max-height: 250px; overflow-y: auto;">

            </div>
        </form>
    </div>

    <div class=" card shadow-sm mb-4 ">
        <button
            class="card-header fw-semibold w-100 text-start 
                bg-white border border-1 rounded
                d-flex justify-content-between align-items-center
                py-3"
            data-bs-toggle="collapse"
            style="cursor: pointer;"
            id="treatmentInfoToggle"
        >
            <h5 class="mb-0 fw-semibold">Treatment Information</h5>
            <!-- <i class="bi bi-chevron-down"></i> -->
        </button>

        <div id="treatmentInfoCollapse" class="shouldDisable collapse card-body">
            <!-- Treatment Plan Name -->




            <!-- Plan Information -->
            <div class="mb-2">
                <div class="p-1">
                    <!-- 
                    <div class="d-flex align-items-center gap-2 mb-4">
                        <h5 class="fw-semibold mb-0">Plan Information</h5>
                    </div> 
                    -->

                    <div class="row g-3">

                        <!-- Plan Name -->
                        <div class="col-md-6">
                            <label class="form-label text-muted small fw-semibold text-uppercase ls-1" for="treatmentPlanName">Plan Name</label>
                            <input id="treatmentPlanName" type="text" class="form-control form-control-m border-0 bg-light" placeholder="-enter plan name-">
                        </div>

                        <!-- Treatment Name -->
                        <div class="col-md-6">
                            <label class="form-label text-muted small fw-semibold text-uppercase" for="treatmentName">Treatment Name</label>
                            <input id="treatmentName" type="text" class="form-control form-control-m border-0 bg-secondary-subtle" disabled>
                        </div>
                        <hr class="mt-4 mb-0 text-muted opacity-25">

                        <!-- <div class="d-flex justify-content-center gap-2"> -->
                            <!-- Prescribed Days -->
                        <div class="col-md-6">
                            <label class="form-label text-muted small fw-semibold text-uppercase" for="prescribedDays">Prescribed Days</label>
                            <div class="input-group input-group-m">
                                <span class="input-group-text border-0 bg-light text-muted">
                                    <i class="bi bi-calendar3"></i>
                                </span>
                                <input type="number" id="prescribedDays" class="form-control border-0 bg-light" min="0" placeholder="0">
                            </div>
                        </div>

                        <!-- Price Per Appointment -->
                        <div class="col-md-6">
                            <label class="form-label text-muted small fw-semibold text-uppercase" for="ppAppointment">Price Per Appointment</label>
                            <div class="input-group input-group-m">
                                <span class="input-group-text border-0 bg-light text-muted">₹</span>
                                <input type="number" id="ppAppointment" class="form-control border-0 bg-light" min="0" placeholder="0.00">
                            </div>
                        </div>
                        <!-- </div> -->

                    </div>


                </div>
            </div>

            <div class='mb-4'>
                <div class="p-4">
                    <div class="row">
                        <div class="col-md-6 d-flex align-items-center gap-2">
                            <!-- <span class=" d-inline-block" style="width:4px; height:20px;"></span> -->
                            <h5 class="fw-semibold mb-0">Associated Medications</h5>
                        </div>

                        
                        <div class='col-md-6 d-flex justify-content-center'>
                            <!-- Add Associated Medication Toggle Button -->
                            <button class="btn btn-outline-success" type="button"
                                    data-bs-toggle="collapse" data-bs-target="#addMedsCollapse">
                                + Add Associated Medication
                            </button>
                        </div>
                    </div>




                    <div class="collapse" id="addMedsCollapse">
                        <div class="container">
                            <div class="card card-body border-success p-3">
                                <h6 class="fw-semibold mb-3">Add Associated Medication</h6>
                                <form id="addAssociatedMedForm" class= "row g-3 align-items-end">
                                    <div class="col-md-6 dropdown">
                                        <label class="form-label">Search</label>
                                        <input
                                            type="text"
                                            class="form-control dropdown-toggle"
                                            id="medSearch"
                                            data-bs-toggle="dropdown"
                                            placeholder="Search medications"
                                            autocomplete="one-time-code">

                                        <ul class="dropdown-menu w-100" id="medList" style="max-height: 200px; overflow-y: auto;">
                                            <?php 
                                            while ($row = $result->fetch_assoc()) {
                                                echo "<li data-value='{$row['resource_id']}'><a class='dropdown-item'>{$row['resource_name']}</a></li>";
                                            }
                                            $c->close();
                                            ?>
                                        </ul>
                                    </div>

                                    <div class="col-md-3">
                                        <label class="form-label">Quantity</label>
                                        <input type="number" id="customAssocAmt" min="0" class="form-control">
                                    </div>

                                    <div class="col-md-3">
                                        <button type="submit" class="btn btn-success w-100">Add</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Associated Meds -->
                    <h5 class="fw-semibold mb-3"></h5>
                    <div class= "d-flex justify-content-center">
                        <table id="associatedMedicines" class="w-75 table table-bordered align-middle">
                            <thead class="table-primary">
                            <tr>
                                <th>Name</th>
                                <th >Quantity</th>
                                <th >Actions</th>
                            </tr>
                            </thead>
                            <tbody>

                            </tbody>
                        </table>
                    </div>

                </div>
            </div>

            

            <div class="mt-4 d-flex justify-content-center">
                <button onclick="removeTreatment()" class="btn btn-outline-danger btn-sm">Remove Treatment</button>
            </div>

        </div>
    </div>

    <!-- Prescription Medications -->
    <div id="prescriptionMedsDisplay" class=" card shadow-sm mb-4 ">

        <button
            class="card-header fw-semibold w-100 text-start 
                bg-white border border-1 rounded
                d-flex justify-content-between align-items-center
                py-3"
            data-bs-toggle="collapse"
            style="cursor: pointer;"
\            id="prescriptionMedInfoToggle"
        >
            <h5 class="mb-0 fw-semibold">Prescription Medication</h5>
            <!-- <i class="bi bi-chevron-down"></i> -->
        </button>

        <div id="prescriptionCollapse" class="shouldDisable card-body collapse ">
            <div class="d-flex justify-content-center">
                <table id='takehomeMedications' class="w-100 table table-bordered align-middle ">
                    <thead class="table-primary">
                    <tr>
                        <th>Name</th>
                        <th>Form</th>
                        <th> Amount Per Day</th>
                        <th> Amount of Days</th>
                        <th> Total</th>
                        <th> Actions</th>
                    </tr>
                    </thead>
                    <tbody>

                    </tbody>
                </table>
            </div>
        </div>
    </div>



    <!-- Buttons -->
    <div class="d-flex justify-content-between mt-4">
        <button onclick="location.reload();" class="btn btn-secondary px-4">Cancel</button>
        <button id="verifyPrescriptionBtn" data-bs-toggle="modal" data-bs-target="#prescribeModal" class="btn btn-primary px-4">Prescribe</button>
    </div>
    
    <input id="treatmentPlanId" type="hidden" name="treatment_plan_id"></input>
</div>

<div class="modal fade" id="prescribeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">

        <div class="modal-header">
            <h5 class="modal-title">Confirm Action</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>

        <div class="modal-body list-group" id="treatmentReciptValues">
            
        </div>

        <div class="modal-footer">
            <button class="btn btn-secondary" data-bs-dismiss="modal">
                Cancel
            </button>

            <button id="prescribeBtn" class="btn btn-danger">
                Yes, Prescribe
            </button>
        </div>

        </div>
    </div>
</div>





<script>
    // const roleId = <?= json_encode($_SESSION['role_id']) ?>;
</script>
<script src="../public/js/newtreatments.js"></script>



