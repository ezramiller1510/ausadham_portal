<?php
    $conn = new Connection();
    $c = $conn->make_connection();
    $sqlDoctor = "select *,CONCAT(first_name, ' ', last_name) AS full_name from users where role_id = 2";
    $sqlTherapist = "select *, CONCAT(first_name, ' ', last_name) AS full_name from therapists where active = 1";

?>



<div class="container">
    <div class='w-75 mx-auto'>
        <h2 class="mb-4 text-center">Checkout</h2>

        <div id="checkoutMessage" class="d-none d-flex justify-content-center" style=" color: red;">
            <h5>Treatment has been used up.</h5>
        </div>

                <!-- appointment type -->
        <div id='appointmentType' class="card mb-4 shadow-sm">
            <div class="card-header fw-bold">Appointment Type</div>
            <div class="card-body" >
                <div class="row g-3" >
                    <div class="col-md-6">
                        <input type="text" id="appointmentTypeView" class="form-control" placeholder="" disabled/>
                    </div>

                </div>
            </div>
        </div>

        <!-- Medication Table -->
        <div id="medtableinfo" class="canDisable card mb-4 shadow-sm">
            <div class="card-header fw-bold">Medications</div>

            <div class="card-body p-0">
                <div class="table-responsive">
                    <table id="prescribedMedsTable" class="table table-bordered m-0 align-middle text-center">
                        <thead class="table-light">
                            <tr>
                                <th>Name</th>
                                <th>Form</th>
                                <th>Amt/day</th>
                                <th>Days/month</th>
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


        <!-- Treatment Section -->
        <div id='treatmentinfo' class="card mb-4 shadow-sm">
            <div class="card-header fw-bold" id="appointmentTypeTP"></div>
            <div class="card-body" id='treatmentRecipt'>

            </div>
        </div>


        <div id='therapistVisited' class="canDisable card mb-4 shadow-sm">
            <div class="card-header fw-bold">Select Therapist Visited</div>
            <div class="card-body row">
                <div class='col-5'>
                    <select id='therapistName' class="form-select">
                        <option selected disabled>Choose a therapist</option>
                        <?php 
                        
                            $stmt = $c->query($sqlTherapist);
                            $therapists = $stmt->fetch_all(MYSQLI_ASSOC);
                        foreach ($therapists as $t) {
                            echo "<option value='{$t['therapist_id']}'>{$t['full_name']}</option>";
                        }
                        ?>
                    </select>
                </div>
                

            </div>
        </div>

        <!-- Pricing Adjustments -->
        <div class="canDisable card mb-4 shadow-sm">
            <div class="card-header fw-bold">Pricing Adjustments</div>
            
            <div class=" card-body row align-items-end"> 
                
                <div class='col-md-4'>
                    <label class="form-label fw-semibold">Price Amount</label>
                    <input id='priceAdjustment' class="form-control" placeholder="0.00"/>
                </div>
                
                <div class='col-md-5'>
                    <label class="form-label fw-semibold">Adjustment Type</label>
                    <select id="adjustmentType" class="form-select">
                        <option selected disabled>Select Adjustment Type</option>
                        <option>Consultation</option>
                        <option>Discount</option>
                    </select>
                </div>
                
                <div class='col-md-3'>
                    <button id="addAdjustment" class="btn btn-success btn-sm w-100">Add</button>
                </div>

            </div>

            <div class='w-75 mx-auto mb-4'>
                <table id="priceAdjustmentTab" class="table table-bordered table-sm align-middle mb-0">
                    <thead class="table-light text-center">
                    <tr>
                        <th>Type</th>
                        <th>Price</th>
                        <th>Action</th>
                    </tr>
                    </thead>
                    <tbody>


                    </tbody>
                </table>
            </div>
            <div class="card-footer">
                <div class="d-flex align-items-center gap-2">
                    <span class="fw-semibold fs-5">Total Price:</span>
                    <span id="totalAdjust" class="fw-semibold fs-5"></span>
                </div>
            </div>
        </div>

        <!-- Payment Type -->
        <div class="card mb-4 shadow-sm">
            <div class="card-header fw-bold">Purchase</div>

            <div class="card-body row align-items-end">
                <div class="col-6 mb-2 mt-0">                    
                    <ul class="list-group list-group-flush">
                        <li class="list-group-item d-flex justify-content-between">
                            <span class="fw-normal">Medication</span>
                            <span id="medication-price">₹0.00</span>
                        </li>
                        
                        <li class="list-group-item d-flex justify-content-between">
                            <span class="fw-normal">Treatments</span>
                            <span id="treatment-price">₹0.00</span>
                        </li>
                        
                        <li class="list-group-item d-flex justify-content-between">
                            <span class="fw-normal">Adjustments</span>
                            <span id="adjustment-price">₹0.00</span>
                        </li>
                        
                        <li class="list-group-item d-flex justify-content-between bg-light fw-bold">
                            <span class="text-uppercase">Total Price</span>
                            <span id="final-total">₹0.00</span>
                        </li>
                        
                    </ul>
                </div>
                <div class='canDisable col-3 mb-2'>
                    <select id="paymentType" class="form-select">
                        <option selected disabled>Select Payment Method</option>
                        <option value="cash">Cash</option>
                        <option value="gpay">G-Pay</option>
                    </select>
                </div>
                <div class='col-3 mb-2 d-flex gap-2 align-items-center'>
                    <div class='canDisable'>
                        <button type="button" id="confirmPurchase" class="btn btn-primary btn-m px-5">Purchase</button>
                    </div>
                    <div>
                        <button type="button" id="printReceiptBtn" class="btn btn-outline-secondary">
                            <i class="bi bi-printer fs-5"></i>
                        </button>
                    </div>
                </div>

            </div>
        </div>

        <div class="d-flex justify-content-center">
            <button type="button" class="btn btn-secondary" onclick="location.reload(true);">Return to Appointments</button>
        </div>


    </div>
</div>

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
                    <div class='col-3'>
                        <label for="amountPerDay" class="form-label fw-semibold text-nowrap small">Amount Per Day</label>
                        <input type="number" id='amountPerDay' name="amount_per_day" class="changeInputClass form-control w-50 mx-auto" placeholder="0" disabled/>
                    </div>
                    <div class='col-3'>
                        <label for="amountOfDays" class="form-label fw-semibold text-nowrap small">Amount Of Days</label>
                        <input type="number" id="amountOfDays" name="day_amount" class="changeInputClass form-control w-50 mx-auto" placeholder="0" disabled/>
                    </div>
                    <div class='col-3'>
                        <label for="totalQuantity" class="form-label fw-semibold text-nowrap small">Prescribed Quantity</label>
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
                                    <th>Quantity In Stock</th>
                                    <th>Sell Price</th>
                                    <th>Form</th>
                                    <th>Expiry Date</th>
                                    <th>Auto Fill</th>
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
                                <th scope="col">Stock Id</th>
                                <th scope="col">Prescribed Amount</th>
                                <th scope="col">Calculated Price</th>
                                <th scope="col">Form</th>
                                <th scope="col">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                <td class="text-center">Nothing selected yet</td>
                                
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

<!-- Receipt HTML --> 
 <div id="receipt" style="display:none;">
    <div id="receipt-header" class="d-flex justify-content-between align-items-center mb-3">
        <h4 id="receipt-clinic-name"></h4>
        <img id="receipt-logo" src="" alt="Clinic Logo" style="height:50px; width:auto;">
    </div>
    <hr>
    <div class="d-flex justify-content-between mb-2">
        <span><strong>Appointment #</strong><span id="receipt-appt-id"></span></span>
        <span><strong>Date:</strong> <span id="receipt-date"></span></span>
    </div>
    <div class="d-flex justify-content-between mb-3">
        <span><strong>Patient:</strong> <span id="receipt-patient"></span></span>
        <span><strong>Doctor:</strong> <span id="receipt-doctor"></span></span>
    </div>
    <hr>

    <div id="receipt-meds-section">
        <h6 class="text-uppercase fw-bold">Medications</h6>
        <table class="table table-bordered table-sm">
            <thead><tr><th>Name</th><th>Form</th><th>Qty</th><th>Price</th></tr></thead>
            <tbody id="receipt-med-rows"></tbody>
        </table>
    </div>

    <div id="receipt-treatment-section">
        <h6 class="text-uppercase fw-bold">Treatment</h6>
        <table class="table table-bordered table-sm">
            <thead><tr><th>Plan</th><th>Treatment</th><th>Price</th></tr></thead>
            <tbody id="receipt-treatment-rows"></tbody>
        </table>
    </div>

    <div id="receipt-adj-section">
        <h6 class="text-uppercase fw-bold">Adjustments</h6>
        <table class="table table-bordered table-sm">
            <thead><tr><th>Type</th><th>Amount</th></tr></thead>
            <tbody id="receipt-adj-rows"></tbody>
        </table>
    </div>

    <hr>
    <div id="receipt-totals-section">
        <h6 class="text-uppercase fw-bold">Price Summary</h6>
        <table class="table table-bordered table-sm">
            <tbody>
                <tr><td>Medications</td><td id="receipt-med-total" class="text-end"></td></tr>
                <tr><td>Treatments</td><td id="receipt-treatment-total" class="text-end"></td></tr>
                <tr><td>Adjustments</td><td id="receipt-adj-total" class="text-end"></td></tr>
                <tr class="fw-bold table-light"><td>Total</td><td id="receipt-grand-total" class="text-end"></td></tr>
                <tr><td>Payment Method</td><td id="receipt-payment" class="text-end"></td></tr>
            </tbody>
        </table>
    </div>
</div>

<script src="../public/js/checkout.js"></script>


