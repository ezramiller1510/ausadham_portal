<?php
    error_reporting(E_ALL);
    ini_set('display_errors', 1);

    include 'layout/header.php';
    include BASE_PATH . '/Connection.php';

    $conn = new Connection();
    $c = $conn->make_connection();

// -------------------------------------------------------
// STEP 1: Disable FK checks
// -------------------------------------------------------
$c->query("SET FOREIGN_KEY_CHECKS = 0");

// -------------------------------------------------------
// STEP 2: Truncate transactional tables (removes ALL rows)
// -------------------------------------------------------
$truncateTables = [
    'appointment_pricing_adjustments',
    'prescription_history',
    'resources_used',
    'treatment_history',
    'tp_associated_resources_history',
    'tp_associated_resources',
    'treatment_plan',
    'appointments',
    'resources_purchased',
    'patient_files',
    'password_reset_requests',
    'pending_employee_invites',
];

foreach ($truncateTables as $table) {
    if (!$c->query("TRUNCATE TABLE `$table`")) {
        die("Failed to truncate $table: " . $c->error);
    }
    echo "Cleared: $table <br>";
}

// -------------------------------------------------------
// STEP 3: Delete inactive records from lookup/staff tables
// -------------------------------------------------------
$inactiveDeletes = [
    // [ table,          where clause                     ]
    ['users',           "active = 0"],       // staff      — tinyint(1)
    ['resources',       "status = 'inactive'"],  // medications
    ['suppliers',       "status = 'inactive'"],
    ['resource_forms',  "status = 'inactive'"],  // medication forms
    ['treatments',      "status = 'inactive'"],
    ['therapists',      "active = 0"],       // tinyint(1)
];

foreach ($inactiveDeletes as [$table, $where]) {
    $result = $c->query("DELETE FROM `$table` WHERE $where");
    if ($result === false) {
        die("Failed to delete inactive records from $table: " . $c->error);
    }
    $affected = $c->affected_rows;
    echo "Deleted $affected inactive record(s) from: $table <br>";
}

// -------------------------------------------------------
// STEP 4: Re-enable FK checks
// -------------------------------------------------------
$c->query("SET FOREIGN_KEY_CHECKS = 1");

// -------------------------------------------------------
// STEP 5: Reset AUTO_INCREMENT counters
// -------------------------------------------------------
$resetTables = [
    'appointments',
    'prescription_history',
    'resources_purchased',
    'resources_used',
    'patient_files',
    'treatment_history',
    'treatment_plan',
    'pending_employee_invites',
];

foreach ($resetTables as $table) {
    if (!$c->query("ALTER TABLE `$table` AUTO_INCREMENT = 1")) {
        die("Failed to reset AUTO_INCREMENT for $table: " . $c->error);
    }
    echo "Reset AUTO_INCREMENT: $table <br>";
}

echo "<br><strong>Done! Database cleared successfully.</strong>";
?>