<?php
include "../layout/header.php";
include BASE_PATH . "/Connection.php";

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/../vendor/autoload.php'; // PHPMailer autoload

$conn = new Connection();
$c = $conn->make_connection();

$successMessage = '';
$errorMessage = '';

// ==================== REACTIVATION HANDLERS ====================

if (isset($_POST['reactivate_treatment'])) {
    $treatmentId = (int) $_POST['reactivate_treatment'];
    $stmt = $c->prepare("UPDATE treatments SET status = 'active' WHERE treatment_id = ?");
    $stmt->bind_param("i", $treatmentId);
    if ($stmt->execute()) { $successMessage = "Treatment reactivated successfully!"; }
    else { $errorMessage = "Error reactivating treatment: " . $stmt->error; }
    $stmt->close();
}

if (isset($_POST['reactivate_resource'])) {
    $resourceId = (int) $_POST['reactivate_resource'];
    $stmt = $c->prepare("UPDATE resources SET status = 'active', tracked = 1 WHERE resource_id = ?");
    $stmt->bind_param("i", $resourceId);
    if ($stmt->execute()) { $successMessage = "Resource reactivated successfully!"; }
    else { $errorMessage = "Error reactivating resource: " . $stmt->error; }
    $stmt->close();
}

if (isset($_POST['reactivate_form'])) {
    $formId = (int) $_POST['reactivate_form'];
    $stmt = $c->prepare("UPDATE resource_forms SET status = 'active' WHERE resource_type_id = ?");
    $stmt->bind_param("i", $formId);
    if ($stmt->execute()) { $successMessage = "Medicine form reactivated successfully!"; }
    else { $errorMessage = "Error reactivating medicine form: " . $stmt->error; }
    $stmt->close();
}

if (isset($_POST['reactivate_supplier'])) {
    $supplierId = (int) $_POST['reactivate_supplier'];
    $stmt = $c->prepare("UPDATE suppliers SET status = 'active' WHERE id = ?");
    $stmt->bind_param("i", $supplierId);
    if ($stmt->execute()) { $successMessage = "Supplier reactivated successfully!"; }
    else { $errorMessage = "Error reactivating supplier: " . $stmt->error; }
    $stmt->close();
}

if (isset($_POST['reactivate_therapist'])) {
    $therapistId = (int) $_POST['reactivate_therapist'];
    $stmt = $c->prepare("UPDATE therapists SET active = 1 WHERE therapist_id = ?");
    $stmt->bind_param("i", $therapistId);
    if ($stmt->execute()) { $successMessage = "Therapist reactivated successfully!"; }
    else { $errorMessage = "Error reactivating therapist: " . $stmt->error; }
    $stmt->close();
}

if (isset($_POST['reactivate_staff'])) {
    $userId = (int) $_POST['reactivate_staff'];

    // Fetch the staff member's details needed for the invite flow
    $stmt_fetch = $c->prepare("
        SELECT u.first_name, u.last_name, u.email, u.role_id, r.role_name
        FROM users u
        JOIN roles r ON u.role_id = r.role_id
        WHERE u.user_id = ?
    ");
    $stmt_fetch->bind_param("i", $userId);
    $stmt_fetch->execute();
    $staff_row = $stmt_fetch->get_result()->fetch_assoc();
    $stmt_fetch->close();

    if (!$staff_row) {
        $errorMessage = "Staff member not found.";
    } else {
        $first_name = $staff_row['first_name'];
        $last_name  = $staff_row['last_name'];
        $email      = $staff_row['email'];
        $role_id    = $staff_row['role_id'];
        $role_name  = $staff_row['role_name'];
        $created_at = date('Y-m-d H:i:s');

        // Generate a new temporary password
        $tempPassword  = bin2hex(random_bytes(4)); // 8 chars
        $hashedPassword = password_hash($tempPassword, PASSWORD_BCRYPT);

        // Reactivate user and assign new temp password
        $stmt_update = $c->prepare("
            UPDATE users SET active = 1, password = ? WHERE user_id = ?
        ");
        $stmt_update->bind_param("si", $hashedPassword, $userId);

        if (!$stmt_update->execute()) {
            $errorMessage = "Error reactivating staff member: " . $stmt_update->error;
        } else {
            // Insert into pending_employee_invites
            $stmt_pending = $c->prepare("
                INSERT INTO pending_employee_invites (email, first_name, last_name, role_id, status, created_at)
                VALUES (?, ?, ?, ?, 'pending', ?)
            ");
            $stmt_pending->bind_param("sssis", $email, $first_name, $last_name, $role_id, $created_at);
            $stmt_pending->execute();
            $stmt_pending->close();

            // Send invitation email via PHPMailer
            $mail = new PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host       = 'smtp.gmail.com';
                $mail->SMTPAuth   = true;
                $mail->Username   = 'ausadhamnoreply@gmail.com';
                $mail->Password   = 'jfdr oyxw nxzx ptrv';
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = 587;

                $mail->setFrom('ausadhamnoreply@gmail.com', 'Ausadham HR');
                $mail->addAddress($email, "$first_name $last_name");
                $mail->isHTML(true);
                $mail->Subject = 'Ausadham Account Reactivated';
                $mail->Body    = "
                    <p>Hello $first_name,</p>
                    <p>Your <strong>Ausadham</strong> account has been reactivated as a <strong>$role_name</strong>.</p>
                    <p>Your new temporary password is: <strong>$tempPassword</strong></p>
                    <p>Please log in and change it immediately.</p>
                    <p><a href='https://yourdomain.com/accept_invite.php?email=$email'>Log In</a></p>
                    <p>Sincerely,<br>The Ausadham Team</p>
                ";

                $mail->send();
                $successMessage = "Staff member reactivated and invitation email sent to $email!";
            } catch (Exception $e) {
                // User is reactivated even if email fails — just warn
                $successMessage = "Staff member reactivated, but email failed: " . $mail->ErrorInfo;
            }
        }
        $stmt_update->close();
    }
}

// ==================== FETCH INACTIVE ITEMS ====================

$result_treatments = $c->query("SELECT treatment_id, treatment_name FROM treatments WHERE status = 'inactive' ORDER BY treatment_name ASC");
$inactive_treatments = [];
while ($row = $result_treatments->fetch_assoc()) { $inactive_treatments[] = $row; }

$result_resources = $c->query("SELECT resource_id, resource_name FROM resources WHERE status = 'inactive' ORDER BY resource_name ASC");
$inactive_resources = [];
while ($row = $result_resources->fetch_assoc()) { $inactive_resources[] = $row; }

$result_forms = $c->query("SELECT resource_type_id, resource_type FROM resource_forms WHERE status = 'inactive' ORDER BY resource_type ASC");
$inactive_forms = [];
while ($row = $result_forms->fetch_assoc()) { $inactive_forms[] = $row; }

$result_suppliers = $c->query("SELECT id, supplier_name FROM suppliers WHERE status = 'inactive' ORDER BY supplier_name ASC");
$inactive_suppliers = [];
while ($row = $result_suppliers->fetch_assoc()) { $inactive_suppliers[] = $row; }

$result_therapists = $c->query("SELECT therapist_id, first_name, last_name FROM therapists WHERE active = 0 ORDER BY last_name ASC, first_name ASC");
$inactive_therapists = [];
while ($row = $result_therapists->fetch_assoc()) { $inactive_therapists[] = $row; }

$result_staff = $c->query("SELECT u.user_id, u.first_name, u.last_name, r.role_name FROM users u JOIN roles r ON u.role_id = r.role_id WHERE u.active = 0 AND u.role_id != 1 ORDER BY u.last_name ASC, u.first_name ASC");
$inactive_staff = [];
while ($row = $result_staff->fetch_assoc()) { $inactive_staff[] = $row; }

$total_inactive = count($inactive_treatments) + count($inactive_resources) + count($inactive_forms) + count($inactive_suppliers) + count($inactive_therapists) + count($inactive_staff);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Sharp" rel="stylesheet">
    <title>Inactive Items Dashboard</title>
    <style>
        /* Only what Bootstrap can't do on its own */
        .card-list { height: 260px; overflow-y: auto; overflow-x: hidden; }
        .card-list::-webkit-scrollbar { width: 4px; }
        .card-list::-webkit-scrollbar-thumb { background: #ced4da; border-radius: 2px; }
        .list-item { border-bottom: 1px solid #f0f0f0; }
        .list-item:last-child { border-bottom: none; }
        .icon-sm { font-size: 1rem !important; vertical-align: middle; }
        .role-badge {
            display: inline-block;
            padding: .2em .55em;
            font-size: .65rem;
            font-weight: 600;
            line-height: 1;
            border-radius: .35rem;
            letter-spacing: .02em;
        }
        .role-badge-doctor       { background: #d4f5e4; color: #1a5c36; }
        .role-badge-pharmacist   { background: #fdefc8; color: #6b4300; }
        .role-badge-front-office { background: #dce7f8; color: #1e3a6e; }
        .role-badge-default      { background: #e9ecef; color: #495057; }
    </style>
</head>
<body class="bg-light">

<?php if ($successMessage): ?>
    <div class="alert alert-success alert-dismissible fade show m-3" role="alert">
        <?= htmlspecialchars($successMessage) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>
<?php if ($errorMessage): ?>
    <div class="alert alert-danger alert-dismissible fade show m-3" role="alert">
        <?= htmlspecialchars($errorMessage) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="container py-4 px-4">

    <!-- Database Backup -->
    <div class="card mb-5">
        <div class="card-header bg-white d-flex align-items-center gap-1 py-2">
            <span class="material-icons-sharp icon-sm text-primary">storage</span>
            <span class="fw-semibold">Database Backup</span>
        </div>
        <div class="card-body d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div>
                <div class="small fw-medium">Download Full Backup</div>
                <small class="text-muted">Generates a complete <code>.sql</code> restore script of the entire database. As of now, must be downloaded manually.</small>
            </div>
            <a href="<?= $base_url ?>/src/ajax/downloadBackup.php"
            class="btn btn-outline-secondary d-flex align-items-center gap-1 flex-shrink-0">
                <span class="material-icons-sharp icon-sm">download</span>
                Backup Database
            </a>
        </div>
    </div>

    <!-- Inactive Items Header -->
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3 mt-2">
        <h4 class="mb-0 fw-semibold">Inactive Items</h4>
        <div class="input-group" style="max-width:300px;">
            <span class="input-group-text bg-white"><span class="material-icons-sharp icon-sm text-secondary">search</span></span>
            <input type="text" id="globalSearch" class="form-control" placeholder="Search all categories…">
        </div>
    </div>

    <!-- 2 × 3 card grid -->
    <div class="row g-3 align-items-start">

        <?php
        function render_card(string $icon, string $title, array $items, string $id_key, string $name_key, string $post_name, ?string $sub_key = null, bool $sub_is_badge = false): void {
            $count = count($items);
        ?>
        <div class="col-12 col-md-6 col-xl-4">
            <div class="card h-100">
                <!-- Card header -->
                <div class="card-header bg-white d-flex align-items-center justify-content-between py-2">
                    <span class="fw-semibold d-flex align-items-center gap-1">
                        <span class="material-icons-sharp icon-sm text-primary"><?= $icon ?></span>
                        <?= $title ?>
                    </span>
                    <span class="badge text-bg-secondary">
                        <?= $count ?>
                    </span>
                </div>
                <!-- Scrollable list -->
                <div class="card-list">
                    <?php if (empty($items)): ?>
                        <div class="d-flex flex-column align-items-center justify-content-center h-100 text-secondary py-4">
                            <span class="material-icons-sharp" style="font-size:2rem;color:#ced4da;">check_circle</span>
                            <small class="mt-1">All active</small>
                        </div>
                    <?php else: ?>
                        <div class="searchable-content">
                        <?php foreach ($items as $item): ?>
                            <div class="list-item d-flex align-items-center justify-content-between px-3 py-2">
                                <div class="me-2 overflow-hidden">
                                    <div class="text-truncate small fw-medium"><?= htmlspecialchars($item[$name_key]) ?></div>
                                    <?php if ($sub_key && !empty($item[$sub_key])): ?>
                                        <?php if ($sub_is_badge):
                                            $role_map  = ['doctor' => 'doctor', 'pharmacist' => 'pharmacist', 'front office' => 'front-office'];
                                            $badge_cls = $role_map[strtolower($item[$sub_key])] ?? 'default';
                                        ?>
                                            <span class="role-badge role-badge-<?= $badge_cls ?>"><?= htmlspecialchars($item[$sub_key]) ?></span>
                                        <?php else: ?>
                                            <small class="text-muted"><?= htmlspecialchars($item[$sub_key]) ?></small>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                                <form method="post" class="flex-shrink-0">
                                    <button type="submit"
                                            name="<?= $post_name ?>"
                                            value="<?= $item[$id_key] ?>"
                                            class="btn btn-success btn-sm"
                                            onclick="return confirm('Reactivate <?= htmlspecialchars(addslashes($item[$name_key])) ?>?');">
                                        Reactivate
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php } ?>

        <?php render_card('medical_services', 'Treatments',    $inactive_treatments, 'treatment_id',    'treatment_name', 'reactivate_treatment'); ?>
        <?php render_card('medication',       'Medications',   $inactive_resources,  'resource_id',     'resource_name',  'reactivate_resource'); ?>
        <?php render_card('category',         'Medicine Forms',$inactive_forms,      'resource_type_id','resource_type',  'reactivate_form'); ?>
        <?php render_card('local_shipping',   'Suppliers',     $inactive_suppliers,  'id',              'supplier_name',  'reactivate_supplier'); ?>

        <?php
        $therapist_items = array_map(fn($t) => array_merge($t, ['display_name' => $t['first_name'].' '.$t['last_name']]), $inactive_therapists);
        render_card('spa', 'Therapists', $therapist_items, 'therapist_id', 'display_name', 'reactivate_therapist');

        $staff_items = array_map(fn($s) => array_merge($s, ['display_name' => $s['first_name'].' '.$s['last_name']]), $inactive_staff);
        render_card('badge', 'Staff Members', $staff_items, 'user_id', 'display_name', 'reactivate_staff', 'role_name', true);
        ?>

    </div>
</div>

<script>
document.getElementById('globalSearch').addEventListener('input', function () {
    const query = this.value.trim().toLowerCase();

    document.querySelectorAll('.col-12.col-md-6.col-xl-4').forEach(col => {
        const cardList = col.querySelector('.card-list');
        if (!cardList) return;

        const allItems = Array.from(cardList.querySelectorAll('.list-item'));
        const totalCount = allItems.length;

        if (totalCount === 0) return;

        let visibleCount = 0;

        allItems.forEach(item => {
            const nameEl = item.querySelector('.text-truncate');
            const nameText = nameEl ? nameEl.textContent.trim().toLowerCase() : '';
            const subEl = item.querySelector('.badge.text-bg-info, small.text-muted');
            const subText = subEl ? subEl.textContent.trim().toLowerCase() : '';

            const matches = !query || nameText.includes(query) || subText.includes(query);

            if (matches) {
                item.removeAttribute('style');
                visibleCount++;
            } else {
                item.setAttribute('style', 'display: none !important;');
            }
        });

        // Update the count badge in the card header
        const badge = col.querySelector('.card-header .badge');
        if (badge) badge.textContent = query ? visibleCount : totalCount;

        // Show/hide no-results message — always remove old one first
        const existingNoResults = cardList.querySelector('.no-results');
        if (existingNoResults) existingNoResults.remove();

        if (query && visibleCount === 0) {
            const noResults = document.createElement('div');
            noResults.className = 'no-results d-flex flex-column align-items-center justify-content-center text-secondary py-4';
            noResults.innerHTML = '<span class="material-icons-sharp" style="font-size:2rem;color:#ced4da;">search_off</span><small class="mt-1">No results</small>';
            cardList.appendChild(noResults);
        }
    });
});
</script>
<?php include BASE_PATH . "/layout/footer.php"; ?>