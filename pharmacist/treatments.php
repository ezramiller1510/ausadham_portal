<?php
// configuration settings
include "../layout/header.php";
include BASE_PATH . "/Connection.php";

// establish connection
$conn = new Connection();
$c = $conn->make_connection();

// SOFT DELETE treatment - Set status to 'inactive'
if (isset($_POST['delete'])) {
    $treatmentId = intval($_POST['delete']);

    // Get treatment name before deactivating
    $stmt = $c->prepare("SELECT treatment_name FROM treatments WHERE treatment_id = ?");
    $stmt->bind_param("i", $treatmentId);
    $stmt->execute();
    $result = $stmt->get_result();
    $treatmentName = '';
    if ($row = $result->fetch_assoc()) {
        $treatmentName = $row['treatment_name'];
    }
    $stmt->close();

    // Soft delete: Set status to 'inactive'
    $stmt_deactivate = $c->prepare("UPDATE treatments SET status = 'inactive' WHERE treatment_id = ?");
    $stmt_deactivate->bind_param("i", $treatmentId);
    
    if ($stmt_deactivate->execute()) {
        $successMessage = "Treatment" . ($treatmentName ? " '$treatmentName'" : "") . " deactivated successfully!";
    } else {
        $errorMessage = "Error deactivating treatment: " . $stmt_deactivate->error;
    }
}

// ADD treatment
if (isset($_POST['saveTreatment'])) {
    $treatmentName = trim($_POST['treatment_name']);
    $treatmentDescription = trim($_POST['description']);

    if (!empty($treatmentName)) {
        // Validate length
        if (strlen($treatmentName) > 45) {
            $errorMessage = "Treatment name cannot exceed 45 characters.";
        } else {
            // Check if treatment already exists (active or inactive)
            $stmt_check = $c->prepare("SELECT treatment_id, status FROM treatments WHERE treatment_name = ?");
            $stmt_check->bind_param("s", $treatmentName);
            $stmt_check->execute();
            $result = $stmt_check->get_result();
            
            if ($existing = $result->fetch_assoc()) {
                if ($existing['status'] === 'active') {
                    $errorMessage = "Treatment '$treatmentName' already exists and is active.";
                } else {
                    // Reactivate inactive treatment and update description
                    $stmt_reactivate = $c->prepare("UPDATE treatments SET status = 'active', treatment_description = ? WHERE treatment_id = ?");
                    $stmt_reactivate->bind_param("si", $treatmentDescription, $existing['treatment_id']);
                    $stmt_reactivate->execute();
                    
                    $newTreatmentId = $existing['treatment_id'];
                    
                    // Clear old resources and insert new ones
                    $c->query("DELETE FROM treatment_resources WHERE treatment_id = $newTreatmentId");
                    
                    if (!empty($_POST['resources'])) {
                        $insertResourceStmt = $c->prepare(
                            "INSERT INTO treatment_resources (treatment_id, resource_id, default_dosage) VALUES (?, ?, ?)"
                        );
                        foreach ($_POST['resources'] as $i => $resId) {
                            if (empty($resId)) continue;
                            $dosage = isset($_POST['dosages'][$i]) ? intval($_POST['dosages'][$i]) : 0;
                            $insertResourceStmt->bind_param("iii", $newTreatmentId, $resId, $dosage);
                            $insertResourceStmt->execute();
                        }
                        $insertResourceStmt->close();
                    }
                    
                    $successMessage = "Treatment '$treatmentName' has been reactivated!";
                }
            } else {
                // Insert new treatment with status 'active'
                $stmt = $c->prepare("INSERT INTO treatments (treatment_name, treatment_description, status) VALUES (?, ?, 'active')");
                $stmt->bind_param("ss", $treatmentName, $treatmentDescription);
                
                if ($stmt->execute()) {
                    $newTreatmentId = $stmt->insert_id;
                    $stmt->close();

                    // Insert linked resources with dosage
                    if (!empty($_POST['resources'])) {
                        $insertResourceStmt = $c->prepare(
                            "INSERT INTO treatment_resources (treatment_id, resource_id, default_dosage) VALUES (?, ?, ?)"
                        );
                        if (!$insertResourceStmt) {
                            $errorMessage = "Error linking resources: " . $c->error;
                        } else {
                            foreach ($_POST['resources'] as $i => $resId) {
                                if (empty($resId)) continue;
                                $dosage = isset($_POST['dosages'][$i]) ? intval($_POST['dosages'][$i]) : 0;
                                $insertResourceStmt->bind_param("iii", $newTreatmentId, $resId, $dosage);
                                $insertResourceStmt->execute();
                            }
                            $insertResourceStmt->close();
                        }
                    }
                    
                    $successMessage = "Treatment '$treatmentName' added successfully!";
                } else {
                    $errorMessage = "Error adding treatment: " . $stmt->error;
                }
            }
        }
    } else {
        $errorMessage = "Treatment name is required.";
    }
}

// ADD resource
if (isset($_POST['saveResources'])) {
    $medication = trim($_POST["medication"]);
    if (!empty($medication)) {
        // Check if medication already exists
        $stmt_check = $c->prepare("SELECT resource_id, status FROM resources WHERE resource_name = ?");
        $stmt_check->bind_param("s", $medication);
        $stmt_check->execute();
        $result = $stmt_check->get_result();
        
        if ($existing = $result->fetch_assoc()) {
            if ($existing['status'] === 'active') {
                $errorMessage = "Medication '$medication' already exists and is active.";
            } else {
                // Reactivate inactive medication
                $stmt_reactivate = $c->prepare("UPDATE resources SET status = 'active' WHERE resource_id = ?");
                $stmt_reactivate->bind_param("i", $existing['resource_id']);
                $stmt_reactivate->execute();
                $successMessage = "Medication '$medication' has been created!";
            }
        } else {
            // Create new medication
            $sql_insert_medication = $c->prepare("INSERT INTO resources (resource_name, status, tracked) VALUES (?, 'active', 1)");
            $sql_insert_medication->bind_param("s", $medication);
            $sql_insert_medication->execute();
            $successMessage = "Medication '$medication' added successfully!";
        }
    }
}

// DELETE resource - Soft delete (set to inactive)
if (isset($_POST['deleteResource'])) {
    $resourceId = (int) $_POST['deleteResource'];
    
    if ($resourceId) {
        $sql_deactivate_resource = $c->prepare("UPDATE resources SET status = 'inactive' WHERE resource_id = ?");
        $sql_deactivate_resource->bind_param("i", $resourceId);
        
        if ($sql_deactivate_resource->execute()) {
            $deleteSuccess = true;
            $deleteMessage = "Medication deactivated successfully.";
        } else {
            $deleteError = true;
            $deleteMessage = "Error deactivating medication: " . $sql_deactivate_resource->error;
        }
    }
}


// EDIT treatment
if (isset($_POST['editTreatment'])) {
    $treatmentId = intval($_POST['treatment_id']);
    $treatmentName = trim($_POST['treatment_name']);
    $treatmentDescription = trim($_POST['description']);

    if (!empty($treatmentName)) {
        // Validate length
        if (strlen($treatmentName) > 45) {
            $errorMessage = "Treatment name cannot exceed 45 characters.";
        } else {
            // Update the treatment name and description
            $stmt = $c->prepare("UPDATE treatments SET treatment_name = ?, treatment_description = ? WHERE treatment_id = ?");
            $stmt->bind_param("ssi", $treatmentName, $treatmentDescription, $treatmentId);
            
            if ($stmt->execute()) {
                $stmt->close();

                // Remove existing resources
                $c->query("DELETE FROM treatment_resources WHERE treatment_id = $treatmentId");

                // Insert new resources with dosage
                if (!empty($_POST['resources'])) {
                    $insertStmt = $c->prepare("
                        INSERT INTO treatment_resources (treatment_id, resource_id, default_dosage)
                        VALUES (?, ?, ?)
                    ");
                    foreach ($_POST['resources'] as $i => $resId) {
                        if (empty($resId)) continue;
                        $dosage = isset($_POST['dosages'][$i]) ? intval($_POST['dosages'][$i]) : 0;
                        $insertStmt->bind_param("iii", $treatmentId, $resId, $dosage);
                        $insertStmt->execute();
                    }
                    $insertStmt->close();
                }

                $successMessage = "Treatment '$treatmentName' updated successfully!";
            } else {
                $errorMessage = "Error updating treatment: " . $stmt->error;
            }
        }
    } else {
        $errorMessage = "Treatment name is required.";
    }
}

// FETCH ALL RESOURCES for modals
$resources = [];
$resResult = $c->query("SELECT resource_id, resource_name, tracked FROM resources WHERE status = 'active' ORDER BY resource_name");
if ($resResult) {
    while ($r = $resResult->fetch_assoc()) {
        $resources[] = $r;
    }
}

// Toggle Stock Tracking
if (isset($_POST['toggleTracking'])) {
    $resourceId = (int) $_POST['toggleTracking'];
    $currentStatus = (int) $_POST['currentTrackingStatus'] ?? 1;
    $newStatus = ($currentStatus === 1) ? 0 : 1;
    
    if ($resourceId) {
        $sql_toggle_tracking = $c->prepare("UPDATE resources SET tracked = ? WHERE resource_id = ?");
        $sql_toggle_tracking->bind_param("si", $newStatus, $resourceId);
        
        if ($sql_toggle_tracking->execute()) {
            $trackingAction = ($newStatus === 0) ? 'disabled' : 'enabled';
            $successMessage = "Stock tracking {$trackingAction} successfully.";
        } else {
            $errorMessage = "Error updating tracking status: " . $sql_toggle_tracking->error;
        }
    }
}


// Fetch treatments with linked resources (main list) - ONLY ACTIVE
$sql_treatments = "
    SELECT 
        t.treatment_id, 
        t.treatment_name, 
        t.treatment_description,
        GROUP_CONCAT(CONCAT(r.resource_name, ' (', tr.default_dosage, ')') SEPARATOR ', ') AS resources
    FROM treatments t
    LEFT JOIN treatment_resources tr ON t.treatment_id = tr.treatment_id
    LEFT JOIN resources r ON tr.resource_id = r.resource_id
    WHERE t.status = 'active'
    GROUP BY t.treatment_id, t.treatment_name, t.treatment_description
    ORDER BY t.treatment_name;
";
$fetch_treatments = $c->query($sql_treatments);

// --- PREPARE statement to fetch linked resources per-treatment (used to embed JSON in data-attribute) ---
$stmt_get_linked = $c->prepare("
    SELECT r.resource_id, r.resource_name, tr.default_dosage
    FROM treatment_resources tr
    JOIN resources r ON tr.resource_id = r.resource_id
    WHERE tr.treatment_id = ?
    ORDER BY r.resource_name
");
?>

<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Sharp" rel="stylesheet">
    <link rel="stylesheet" href="../style.css">
    <title>Treatments - WellNest</title>
    <style>
        body { padding: 0; }
        .card { margin: 0 auto; margin-top: 3%; }
        #delete { background-color: #E8787A !important; }

        .med-badge {
            font-size: 0.72rem;
            font-weight: 600;
            padding: 3px 10px;
            border-radius: 999px;
            letter-spacing: 0.01em;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .med-badge.tracked   { background: #fff8ec; color: #92550a; border: 1px solid #fcd59a; }
        .med-badge.untracked { background: #f3f4f6; color: #6b7280; border: 1px solid #e0e0e0; }
    </style>
</head>

<body>
    <?php if (isset($successMessage)): ?>
        <div class="alert alert-success alert-dismissible fade show m-3" role="alert">
            <?= $successMessage ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($errorMessage)): ?>
        <div class="alert alert-danger alert-dismissible fade show m-3" role="alert">
            <?= $errorMessage ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

      <?php if (isset($deleteSuccess) && $deleteSuccess): ?>
      <div class="alert alert-success alert-dismissible fade show m-3" role="alert">
          <?= $deleteMessage ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
  <?php endif; ?>

  <?php if (isset($deleteError) && $deleteError): ?>
      <div class="alert alert-danger alert-dismissible fade show m-3" role="alert">
          <?= $deleteMessage ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
  <?php endif; ?>

    <!-- TREATMENTS ACCORDION -->
    <div class="card col-md-10 mb-4"> 
        <div class="container col-md-12">
            <div class="sticky-header d-flex justify-content-between align-items-center flex-wrap gap-2 bg-white p-2 border-bottom" style="padding-left: 0px !important;">
              <h4 style="padding-left: 10px; color: black;">View Treatments</h4>
              
              <div class="d-flex gap-2">
                  <input type="text" id="treatmentSearch" class="form-control form-control-sm" placeholder="Search treatments...">
                  <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addResourceModal">
                      Edit Medications
                  </button>
                  <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#addTreatmentModal">
                      Add Treatment
                  </button>
              </div>
          </div>

            <div class="accordion mt-3" id="treatmentAccordion">
                <?php while ($row = $fetch_treatments->fetch_assoc()): ?>
                    <?php
                        // GET linked resources for this treatment and generate JSON to embed cleanly
                        $linked_resources = [];
                        if ($stmt_get_linked) {
                            $stmt_get_linked->bind_param("i", $row['treatment_id']);
                            $stmt_get_linked->execute();
                            $res = $stmt_get_linked->get_result();
                            while ($lr = $res->fetch_assoc()) {
                                $linked_resources[] = $lr; // contains resource_id, resource_name, default_dosage
                            }
                        }
                        $linked_json = json_encode($linked_resources);
                    ?>
                    <div class="accordion-item">
                        <h2 class="accordion-header" id="heading<?= $row['treatment_id'] ?>">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse<?= $row['treatment_id'] ?>" aria-expanded="false" aria-controls="collapse<?= $row['treatment_id'] ?>">
                                <?= htmlspecialchars($row['treatment_name']) ?>
                            </button>
                        </h2>
                        <div id="collapse<?= $row['treatment_id'] ?>" class="accordion-collapse collapse" aria-labelledby="heading<?= $row['treatment_id'] ?>" data-bs-parent="#treatmentAccordion">
                            <div class="accordion-body">
                                <p><strong>Description:</strong><br><?= nl2br(htmlspecialchars($row['treatment_description'])) ?></p>
                                <p><strong>Resources:</strong><br><?= htmlspecialchars($row['resources'] ?? 'None') ?></p>
                                
                                <!-- ACTION BUTTONS -->
                                <!-- NOTE: changed data-resources to contain JSON (structured) instead of the formatted string -->
                                <button type="button" 
                                        class="btn btn-primary btn-sm edit-btn" 
                                        data-bs-toggle="modal" 
                                        data-bs-target="#editTreatmentModal"
                                        data-id="<?= $row['treatment_id'] ?>"
                                        data-name="<?= htmlspecialchars($row['treatment_name'], ENT_QUOTES) ?>"
                                        data-description="<?= htmlspecialchars($row['treatment_description'], ENT_QUOTES) ?>"
                                        data-resources='<?= htmlspecialchars($linked_json, ENT_QUOTES) ?>'>
                                    Edit
                                </button>
                                <form action="treatments.php" method="post" style="display:inline;" 
                                    onsubmit="return confirm('Are you sure you want to deactivate this treatment?\n\nThis treatment will be hidden from new entries but historical data will be preserved.');">
                                  <input type="hidden" name="delete" value="<?= htmlspecialchars($row['treatment_id']) ?>">
                                  <button type="submit" class="btn btn-danger btn-sm" name="delete_btn">Deactivate</button>
                              </form>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>
        </div>
    </div>

    <!-- ADD TREATMENT MODAL -->
    <div class="modal fade" id="addTreatmentModal" tabindex="-1" aria-labelledby="addTreatmentModalLabel" aria-hidden="true">
      <div class="modal-dialog modal-lg">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="addTreatmentModalLabel">Add New Treatment</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body pb-0">
            <form method="post">
              <div class="mb-3">
                <label for="treatmentName" class="form-label">Treatment Name</label>
                <input type="text" class="form-control" id="treatmentName" name="treatment_name" required maxlength="45">
                <small id="charCount" class="form-text text-muted">0 / 45 characters</small>

                <script>
                const nameInput = document.getElementById('treatmentName');
                const charCount = document.getElementById('charCount');
                nameInput.addEventListener('input', () => {
                    charCount.textContent = `${nameInput.value.length} / 45 characters`;
                });
                </script>
              </div>
              <div class="mb-3">
                  <label for="description" class="form-label">Description</label>
                  <textarea class="form-control" id="description" name="description" rows="3" maxlength="500"></textarea>
                  <small id="descriptionCharCount" class="form-text text-muted">0 / 500 characters</small>
              </div>

              <script>
              const descriptionInput = document.getElementById('description');
              const descriptionCharCount = document.getElementById('descriptionCharCount');

              descriptionInput.addEventListener('input', () => {
                  descriptionCharCount.textContent = `${descriptionInput.value.length} / 500 characters`;
              });
              </script>
              <div class="mb-3">
                <label class="form-label">Linked Medications & Default Dosage</label>
                <div id="resourceContainer"></div>

                <button type="button" class="btn btn-outline-primary btn-sm mt-2" id="addResourceBtn"
                    style="--bs-btn-border-color: #0c3c8f; --bs-btn-hover-bg: #0c3c8f; --bs-btn-hover-border-color: #0c3c8f; --bs-btn-color: #0c3c8f;">
                    Link Another Resource
                </button>
              </div>
              <script>
                document.querySelector('#addTreatmentModal form').addEventListener('submit', function(e) {
                    let invalid = false;
                    document.querySelectorAll('#resourceContainer .resource-row').forEach(row => {
                        const resIdInput = row.querySelector('input[type="hidden"][name^="resources"]');
                        const resNameInput = row.querySelector('input.resource-search');
                        if (resNameInput.value.trim() && !resIdInput.value) {
                            invalid = true;
                            resNameInput.classList.add('is-invalid');
                        } else {
                            resNameInput.classList.remove('is-invalid');
                        }
                    });

                    if (invalid) {
                        e.preventDefault();
                        alert('Please select a resource from the suggestions for each resource row.');
                    }
                });
              </script>
              <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success" name="saveTreatment" id="saveTreatmentBtn" disabled style="opacity: 0.5; cursor: not-allowed;">Save Treatment</button>
              </div>
            </form>
          </div>
        </div>
      </div>
    </div>

    <!-- ADD RESOURCE MODAL -->
    <div class="modal fade saveModal" id="addResourceModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="post">
                    <div class="modal-header">
                        <h5 class="modal-title">Manage Medications</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-4">
                            <label for="medication" class="form-label">
                                <span class="material-icons-sharp" style="color: #28a745; font-size: 1.2rem; vertical-align: middle;">add_circle</span>
                                <strong>Add New Medication</strong>
                                <small class="text-muted d-block">Enter medication name to add</small>
                            </label>
                            <input type="text" class="form-control" id="medication" name="medication">
                        </div>
                        
                        <h6 class="mb-3">Existing Medications</h6>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Medication Name</th>
                                        <th style="width: 200px;">
                                            Stock tracking
                                            <span class="material-icons-sharp"
                                                style="font-size: 22px; vertical-align: middle; color: #888; cursor: default; margin-left: 3px;"
                                                title="If enabled, this medication will appear in the 'Out of Stock' dashboard count when its available quantity reaches zero.">
                                                info
                                            </span>
                                        </th>
                                        <th style="width: 120px;" class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($resources as $res): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($res['resource_name']); ?></td>
                                        <td>
                                            <?php if ($res['tracked'] == 1): ?>
                                                <span class="med-badge tracked">
                                                    <i class="bi bi-exclamation-triangle-fill" style="font-size: 11px;"></i> Tracked
                                                </span>
                                            <?php else: ?>
                                                <span class="med-badge untracked">
                                                    <i class="bi bi-dash-circle" style="font-size: 11px;"></i> Not tracked
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <div class="dropdown">
                                                <button class="btn btn-sm btn-secondary dropdown-toggle"
                                                        style="background-color: #0c3c8f; border: none;"
                                                        type="button"
                                                        data-bs-toggle="dropdown">
                                                    Actions
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end">
                                                    <li>
                                                        <button type="button"
                                                            class="dropdown-item action-warning"
                                                            onclick="toggleTracking(<?= $res['resource_id']; ?>, <?= $res['tracked']; ?>)">
                                                            <?= ($res['tracked'] == 1) ? 'Disable tracking' : 'Enable tracking' ?>
                                                        </button>
                                                    </li>
                                                    <li>
                                                        <button type="button"
                                                            class="dropdown-item action-danger"
                                                            onclick="confirmDeleteResource(<?= $res['resource_id']; ?>, '<?= htmlspecialchars($res['resource_name'], ENT_QUOTES); ?>')">
                                                            Deactivate
                                                        </button>
                                                    </li>
                                                </ul>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="submit" name="saveResources" class="btn btn-success">Add Medication</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- EDIT TREATMENT MODAL -->
    <div class="modal fade" id="editTreatmentModal" tabindex="-1" aria-labelledby="editTreatmentModalLabel" aria-hidden="true">
      <div class="modal-dialog modal-lg">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="editTreatmentModalLabel">Edit Treatment</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body pb-0">
            <form method="post">
              <input type="hidden" name="treatment_id" id="edit_treatment_id">

              <div class="mb-3">
                <label for="edit_treatment_name" class="form-label">Treatment Name</label>
                <input type="text" class="form-control" id="edit_treatment_name" name="treatment_name" required maxlength="45">
                <small id="editCharCount" class="form-text text-muted">0 / 45 characters</small>
              </div>

              <div class="mb-3">
                <label for="edit_description" class="form-label">Description</label>
                <textarea class="form-control" id="edit_description" name="description" rows="3" maxlength="500"></textarea>
                <small id="editDescriptionCharCount" class="form-text text-muted">0 / 500 characters</small>
              </div>

              <div class="mb-3">
                <label class="form-label">Linked Medications & Default Dosage</label>
                <div id="editResourceContainer"></div>
                <button type="button" class="btn btn-outline-primary btn-sm mt-2" id="addEditResourceBtn"
                    style="--bs-btn-border-color: #0c3c8f; --bs-btn-hover-bg: #0c3c8f; --bs-btn-hover-border-color: #0c3c8f; --bs-btn-color: #0c3c8f;">
                    Link Another Resource
                </button>
              </div>

              <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success" name="editTreatment" id="editTreatmentBtn" disabled style="opacity: 0.5; cursor: not-allowed;">Save Changes</button>
              </div>
            </form>
          </div>
        </div>
      </div>
    </div>

<script>
    // toggles whether or not a medication is tracked with AJAX
    function toggleTracking(resourceId, currentStatus) {
        const newStatus = (currentStatus === 1) ? 0 : 1;
        
        const formData = new FormData();
        formData.append('toggleTracking', resourceId);
        formData.append('currentTrackingStatus', currentStatus);
        
        const clickedButton = event.target.closest('button');
        const row = clickedButton.closest('tr');
        const badgeCell = row.querySelector('td:nth-child(2)');
        const toggleBtn = row.querySelector('.btn-group .btn:first-child');
        
        toggleBtn.disabled = true;
        
        fetch(window.location.href, {
            method: 'POST',
            body: formData
        })
        .then(response => {
            if (!response.ok) throw new Error('Network response was not ok');
            return response.text();
        })
        .then(() => {
            if (newStatus === 1) {
                badgeCell.innerHTML = `
                    <span class="badge bg-warning text-dark d-inline-flex align-items-center gap-1" style="font-size: 0.85rem; padding: 0.4rem 0.7rem;">
                        <i class="bi bi-exclamation-triangle-fill" style="font-size: 1rem;"></i>
                        Tracked
                    </span>
                `;
                toggleBtn.className = 'btn btn-sm btn-outline-secondary';
                toggleBtn.title = 'Disable tracking';
                toggleBtn.innerHTML = '<i class="bi bi-arrow-left-right" style="font-size: 1rem;"></i>';
                toggleBtn.setAttribute('onclick', `toggleTracking(${resourceId}, 1)`);
            } else {
                badgeCell.innerHTML = `
                    <span class="badge bg-secondary d-inline-flex align-items-center gap-1" style="font-size: 0.85rem; padding: 0.4rem 0.7rem;">
                        <i class="bi bi-slash-circle" style="font-size: 1rem;"></i>
                        Not Tracked
                    </span>
                `;
                toggleBtn.className = 'btn btn-sm btn-outline-warning';
                toggleBtn.title = 'Enable tracking';
                toggleBtn.innerHTML = '<i class="bi bi-arrow-left-right" style="font-size: 1rem;"></i>';
                toggleBtn.setAttribute('onclick', `toggleTracking(${resourceId}, 0)`);
            }
            toggleBtn.disabled = false;
        })
        .catch(error => {
            console.error('Error:', error);
            toggleBtn.disabled = false;
            alert('An error occurred while updating tracking status. Please try again.');
        });
    }
</script>

<script>
    // Character counters for edit modal
    const editNameInput = document.getElementById('edit_treatment_name');
    const editCharCount = document.getElementById('editCharCount');
    editNameInput.addEventListener('input', () => {
        editCharCount.textContent = `${editNameInput.value.length} / 45 characters`;
    });

    const editDescriptionInput = document.getElementById('edit_description');
    const editDescriptionCharCount = document.getElementById('editDescriptionCharCount');
    editDescriptionInput.addEventListener('input', () => {
        editDescriptionCharCount.textContent = `${editDescriptionInput.value.length} / 500 characters`;
    });

    // ==================== EDIT MODAL RESOURCE ROWS ====================
    let editResourceIndex = 0;

    function addEditResourceRow(index, resourceName = '', resourceId = '', dosage = '') {
        const container = document.getElementById('editResourceContainer');
        const row = document.createElement('div');
        row.classList.add('mb-2', 'resource-row');
        row.dataset.index = index;
        row.innerHTML = `
            <div class="d-flex align-items-center gap-2">
                <div style="position:relative; flex:1;">
                    <input type="text" class="form-control form-control-sm resource-search"
                           id="edit_resource_search_${index}" value="${resourceName}" autocomplete="off"
                           placeholder="Search resource...">
                    <input type="hidden" name="resources[${index}]" value="${resourceId}" id="edit_resource_id_${index}">
                    <div class="list-group position-absolute w-100 shadow-sm suggestions"
                         id="edit_suggestions_${index}" style="z-index:1000; display:none; max-height:150px; overflow-y:auto;"></div>
                </div>
                <input type="number" class="form-control form-control-sm"
                       name="dosages[${index}]" value="${dosage}" placeholder="Dosage" style="max-width:120px;">
                <button type="button" class="btn btn-sm btn-danger remove-resource">&times;</button>
            </div>
        `;
        container.appendChild(row);
        editResourceIndex++;

        const editForm = document.querySelector('#editTreatmentModal form');
        if (!editForm._hasSubmitValidation) {
            editForm.addEventListener('submit', function (e) {
                let invalid = false;
                document.querySelectorAll('#editResourceContainer .resource-row').forEach(row => {
                    const resIdInput = row.querySelector('input[type="hidden"][name^="resources"]');
                    const resNameInput = row.querySelector('input.resource-search');
                    if (resNameInput.value.trim() && !resIdInput.value) {
                        invalid = true;
                        resNameInput.classList.add('is-invalid');
                    } else {
                        resNameInput.classList.remove('is-invalid');
                    }
                });
                if (invalid) {
                    e.preventDefault();
                    alert('Please select an existing medication.');
                }
            });
            editForm._hasSubmitValidation = true;
        }
    }

    document.getElementById('addEditResourceBtn').addEventListener('click', () => {
        addEditResourceRow(editResourceIndex);
    });

    document.getElementById('editResourceContainer').addEventListener('click', e => {
        if (e.target.classList.contains('remove-resource')) {
            e.target.closest('.resource-row').remove();
        }
    });

    // Prefill edit modal on button click
    document.addEventListener('click', function (e) {
        if (!e.target.classList.contains('edit-btn')) return;

        const id = e.target.dataset.id;
        const name = e.target.dataset.name;
        const description = e.target.dataset.description;
        const resourcesJson = e.target.dataset.resources || '[]';

        document.getElementById('edit_treatment_id').value = id;
        editNameInput.value = name;
        editDescriptionInput.value = description;

        editCharCount.textContent = `${editNameInput.value.length} / 45 characters`;
        editDescriptionCharCount.textContent = `${editDescriptionInput.value.length} / 500 characters`;

        editResourceIndex = 0;
        const container = document.getElementById('editResourceContainer');
        container.innerHTML = '';

        try {
            const data = JSON.parse(resourcesJson);
            if (Array.isArray(data) && data.length) {
                data.forEach((r, i) => {
                    const resource_name = r.resource_name ?? r.resourceName ?? '';
                    const resource_id = r.resource_id ?? r.resourceId ?? r.id ?? '';
                    const default_dosage = r.default_dosage ?? r.defaultDosage ?? r.default ?? '';
                    addEditResourceRow(i, resource_name, resource_id, default_dosage);
                });
                editResourceIndex = data.length;
            } else {
                addEditResourceRow(0);
            }
        } catch (err) {
            console.error('Error parsing resources data attribute:', err);
            addEditResourceRow(0);
        }

        // Validate after fields are populated
        if (typeof window.validateEditTreatmentForm === 'function') {
            window.validateEditTreatmentForm();
        }
    });

    // Autocomplete for edit modal
    document.getElementById('editResourceContainer').addEventListener('input', async function (e) {
        if (!e.target.classList.contains('resource-search')) return;
        const query = e.target.value.trim();
        const row = e.target.closest('.resource-row');
        const index = row.dataset.index;
        const suggestionBox = document.getElementById("edit_suggestions_" + index);
        const idInput = document.getElementById("edit_resource_id_" + index);
        idInput.value = "";

        if (query.length < 2) {
            suggestionBox.style.display = "none";
            suggestionBox.innerHTML = "";
            return;
        }

        try {
            const response = await fetch("./searchResource.php?q=" + encodeURIComponent(query));
            const results = await response.json();
            suggestionBox.innerHTML = "";
            if (results.length) {
                results.forEach(r => {
                    const div = document.createElement("div");
                    div.classList.add("list-group-item", "list-group-item-action");
                    div.textContent = r.resource_name;
                    div.dataset.id = r.resource_id;
                    suggestionBox.appendChild(div);
                });
                suggestionBox.style.display = "block";
            } else {
                suggestionBox.style.display = "none";
            }
        } catch (err) {
            console.error("Autocomplete error:", err);
        }
    });

    document.getElementById('editResourceContainer').addEventListener("click", function (e) {
        if (!e.target.classList.contains("list-group-item")) return;
        const row = e.target.closest(".resource-row");
        const index = row.dataset.index;
        document.getElementById("edit_resource_search_" + index).value = e.target.textContent;
        document.getElementById("edit_resource_id_" + index).value = e.target.dataset.id;
        document.getElementById("edit_suggestions_" + index).style.display = "none";
    });

    // ==================== ADD MODAL RESOURCE ROWS ====================
    let resourceIndex = 0;

    function addResourceRow(index, resourceName = '', resourceId = '', dosage = '') {
        const container = document.getElementById('resourceContainer');
        const row = document.createElement('div');
        row.classList.add('mb-2', 'resource-row');
        row.dataset.index = index;
        row.innerHTML = `
            <div class="d-flex align-items-center gap-2">
                <div style="position:relative; flex:1;">
                    <input type="text" class="form-control form-control-sm resource-search"
                           id="resource_search_${index}" value="${resourceName}" autocomplete="off"
                           placeholder="Search resource...">
                    <input type="hidden" name="resources[${index}]" value="${resourceId}" id="resource_id_${index}">
                    <div class="list-group position-absolute w-100 shadow-sm suggestions"
                         id="suggestions_${index}" style="z-index:1000; display:none; max-height:150px; overflow-y:auto;"></div>
                </div>
                <input type="number" class="form-control form-control-sm"
                       name="dosages[${index}]" value="${dosage}" placeholder="Dosage" style="max-width:120px;">
                <button type="button" class="btn btn-sm btn-danger remove-resource">&times;</button>
            </div>
        `;
        container.appendChild(row);
        resourceIndex++;
    }

    document.querySelector('#addTreatmentModal form').addEventListener('submit', function (e) {
        let invalid = false;
        document.querySelectorAll('#resourceContainer .resource-row').forEach(row => {
            const resIdInput = row.querySelector('input[type="hidden"][name^="resources"]');
            const resNameInput = row.querySelector('input.resource-search');
            if (resNameInput.value.trim() && !resIdInput.value) {
                invalid = true;
                resNameInput.classList.add('is-invalid');
            } else {
                resNameInput.classList.remove('is-invalid');
            }
        });
        if (invalid) {
            e.preventDefault();
            alert('Please select a resource from the suggestions for each resource row.');
        }
    });

    document.getElementById('addResourceBtn').addEventListener('click', () => {
        addResourceRow(resourceIndex);
    });

    document.getElementById('resourceContainer').addEventListener('click', e => {
        if (e.target.classList.contains('remove-resource')) {
            e.target.closest('.resource-row').remove();
        }
    });

    // Autocomplete for add modal
    document.getElementById('resourceContainer').addEventListener('input', async function (e) {
        if (!e.target.classList.contains('resource-search')) return;
        const query = e.target.value.trim();
        const row = e.target.closest('.resource-row');
        const index = row.dataset.index;
        const suggestionBox = document.getElementById("suggestions_" + index);
        const idInput = document.getElementById("resource_id_" + index);
        idInput.value = "";

        if (query.length < 2) {
            suggestionBox.style.display = "none";
            suggestionBox.innerHTML = "";
            return;
        }

        try {
            const response = await fetch("./searchResource.php?q=" + encodeURIComponent(query));
            const results = await response.json();
            suggestionBox.innerHTML = "";
            if (results.length) {
                results.forEach(r => {
                    const div = document.createElement("div");
                    div.classList.add("list-group-item", "list-group-item-action");
                    div.textContent = r.resource_name;
                    div.dataset.id = r.resource_id;
                    suggestionBox.appendChild(div);
                });
                suggestionBox.style.display = "block";
            } else {
                suggestionBox.style.display = "none";
            }
        } catch (err) {
            console.error("Autocomplete error:", err);
        }
    });

    document.getElementById('resourceContainer').addEventListener("click", function (e) {
        if (!e.target.classList.contains("list-group-item")) return;
        const row = e.target.closest(".resource-row");
        const index = row.dataset.index;
        document.getElementById("resource_search_" + index).value = e.target.textContent;
        document.getElementById("resource_id_" + index).value = e.target.dataset.id;
        document.getElementById("suggestions_" + index).style.display = "none";
    });
</script>

<script>
    // Treatment search filter
    const treatmentSearch = document.getElementById('treatmentSearch');
    treatmentSearch.addEventListener('input', () => {
        const filter = treatmentSearch.value.toLowerCase();
        document.querySelectorAll('#treatmentAccordion .accordion-item').forEach(item => {
            const name = item.querySelector('.accordion-button').textContent.toLowerCase();
            item.style.display = name.includes(filter) ? '' : 'none';
        });
    });
</script>

<script>
    // Delete confirmation for medications
    function confirmDeleteResource(resourceId, resourceName) {
        if (confirm(`Are you sure you want to deactivate "${resourceName}"?\n\nThis medication will be hidden from new entries but historical data will be preserved.`)) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `<input type="hidden" name="deleteResource" value="${resourceId}">`;
            document.body.appendChild(form);
            form.submit();
        }
    }

    document.addEventListener('DOMContentLoaded', function () {

        // ==================== ADD MEDICATION ====================
        const medicationInput = document.getElementById('medication');
        const saveMedicationBtn = document.querySelector('button[name="saveResources"]');

        function setMedBtnState(enabled) {
            if (!saveMedicationBtn) return;
            saveMedicationBtn.disabled = !enabled;
            saveMedicationBtn.style.opacity = enabled ? '1' : '0.5';
            saveMedicationBtn.style.cursor = enabled ? 'pointer' : 'not-allowed';
        }

        setMedBtnState(false);

        medicationInput?.addEventListener('input', function () {
            setMedBtnState(this.value.trim().length > 0);
        });

        document.getElementById('addResourceModal')?.addEventListener('hidden.bs.modal', function () {
            if (medicationInput) medicationInput.value = '';
            setMedBtnState(false);
        });

        // ==================== ADD TREATMENT ====================
        const addNameInput = document.getElementById('treatmentName');
        const saveTreatmentBtn = document.getElementById('saveTreatmentBtn');

        function setAddTreatmentBtnState(enabled) {
            if (!saveTreatmentBtn) return;
            saveTreatmentBtn.disabled = !enabled;
            saveTreatmentBtn.style.opacity = enabled ? '1' : '0.5';
            saveTreatmentBtn.style.cursor = enabled ? 'pointer' : 'not-allowed';
        }

        setAddTreatmentBtnState(false);

        addNameInput?.addEventListener('input', function () {
            setAddTreatmentBtnState(this.value.trim().length > 0);
        });

        document.getElementById('addTreatmentModal')?.addEventListener('hidden.bs.modal', function () {
            if (addNameInput) addNameInput.value = '';
            document.getElementById('description').value = '';
            document.getElementById('resourceContainer').innerHTML = '';
            setAddTreatmentBtnState(false);
        });

        // ==================== EDIT TREATMENT ====================
        const editTreatmentBtn = document.getElementById('editTreatmentBtn');

        window.validateEditTreatmentForm = function () {
            if (!editTreatmentBtn) return;
            const enabled = document.getElementById('edit_treatment_name')?.value.trim().length > 0;
            editTreatmentBtn.disabled = !enabled;
            editTreatmentBtn.style.opacity = enabled ? '1' : '0.5';
            editTreatmentBtn.style.cursor = enabled ? 'pointer' : 'not-allowed';
        };

        document.getElementById('edit_treatment_name')?.addEventListener('input', window.validateEditTreatmentForm);
        document.getElementById('edit_treatment_name')?.addEventListener('change', window.validateEditTreatmentForm);

        document.getElementById('editTreatmentModal')?.addEventListener('hidden.bs.modal', function () {
            if (editTreatmentBtn) {
                editTreatmentBtn.disabled = true;
                editTreatmentBtn.style.opacity = '0.5';
                editTreatmentBtn.style.cursor = 'not-allowed';
            }
        });
    });
</script>

<?php include '../layout/footer.php'; ?>