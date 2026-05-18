<!--search for patients by  firstname, lastname, dob, email, phone# filters patient  data  -->
<!-- can recpetionist create an account for patient with their email -->
 <!-- create new patient -->


 <!-- upon search patient click, display patientFilterComponenet -->
  <!-- javascript stuff -->
  <!-- when you press search, it will display a table of patients to add -->
    <!-- text field -->
    <!-- Patient Data Filter Form -->

<!-- displays a table of all the data that was pulled from the server after pushing save -->

<div id="searchContainer" class="container mt-1 patientSearchComponent <?php echo !empty($compact) ? 'patientSearchComponent--compact' : ''; ?>" style="display:none">
    <div class="card shadow-sm">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Filter Patient Data</h5>
            <?php if (!empty($showCloseBtn)): ?>
                <button type="button"
                        onclick="document.getElementById('searchContainer').style.display='none';
                                var changeBtn = document.getElementById('changePatientBtn');
                                if (changeBtn) changeBtn.style.display='inline-block';"
                        class="btn btn-sm btn-outline-light fw-semibold">
                    ✕ Close Search
                </button>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <div class="patientSearch" data-id="<?= $groupid?>">
                <div class="row g-3">
                    <!-- First Name -->
                    <div class="col-md-6">
                        <label for="firstname" class="form-label">First Name</label>
                        <input type="text" class="form-control" id="<?= "firstname".$groupid?>" name="firstname" placeholder="Enter first name"  data-id="<?= $groupid?>">
                    </div>

                    <!-- Last Name -->
                    <div class="col-md-6">
                        <label for="lastname" class="form-label">Last Name</label>
                        <input type="text" class="form-control"id="<?= "lastname".$groupid?>" name="lastname" placeholder="Enter last name"  data-id="<?= $groupid?>">
                    </div>

                    <!-- Date of Birth -->
                    <div class="col-md-6">
                        <label for="dob" class="form-label">Date of Birth</label>
                        <input type="date" class="form-control" id="dob" name="dob"  data-id="<?= $groupid?>">
                    </div>

                    <!-- Email -->
                    <div class="col-md-6">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" class="form-control" id="email" name="email" placeholder="name@example.com"  data-id="<?= $groupid?>">
                    </div>

                    <!-- Phone Number -->
                    <div class="col-md-6">
                        <label for="phone" class="form-label">Phone Number</label>
                        <input type="tel" class="form-control" id="phone" name="phone" placeholder="(555) 123-4567"  data-id="<?= $groupid?>">
                    </div>
                    <!-- Country Code -->
                    <div class="col-md-6">
                        <label for="phone" class="form-label"> Gender</label>
                        <input type="number" class="form-control" id="countrycode" name="countrycode"  data-id="<?= $groupid?>">
                    </div>

                        <input type="hidden" id="patientSearchFlag" value="1">
                        <div class="mt-4 d-flex justify-content-end">
                            <?php if (!(isset($patientSearch) && $patientSearch === 1)): ?>
                            <button type="button" class="btn btn-outline-secondary me-2 undisplayPatientFilter" data-id="<?= $groupid?>">Clear</button>
                            <?php endif; ?>
                            <button type="button" class="btn btn-primary findPatient">Search</button>
                        </div>
                </div>
            </div>
            <!-- style="display:none" -->
            <div  class="patientList" style="display:none" data-id="<?= $groupid?>">
                <div class="tab-content">
                    <div id="today-content" class="tab-pane fade show active">
                        <div class="table-responsive">
                            <table class="table table-striped table-bordered patientTable">
                                <thead>
                                    <tr>
                                        <th>First Name</th>
                                        <th>Last Name</th>
                                        <th>Date</th>
                                        <th>Email</th>
                                        <th>Phone</th>
                                        <th>Gender</th>
                                        
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <!-- Your rows here -->
                                </tbody>
                            </table>
                        </div>

                        <div class="text-center my-3">
                            <button type="button" class="btn btn-outline-primary btn-lg loadMoreBtn">
                                Load More
                            </button>
                        </div>
                    </div>
                    <div id="upcoming-content" class="tab-pane fade">

                    </div>
                    <div id="calandar-content" class="tab-pane fade">

                    </div>
                </div>
                <div>
                    <button type="button" class="btn btn-primary returnPatientSearch" data-id="<?= $groupid?>">Go back</button>
                </div>
            </div>
        </div>
    </div>

</div>



<script src="<?= BASE_URL ?>/public/js/patientFilterComponentScript.js"></script>
