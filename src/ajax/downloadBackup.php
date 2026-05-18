<?php
require_once __DIR__ . '/../../config.php';
session_start();

// Admin only
if (empty($_SESSION['role_id']) || $_SESSION['role_id'] != 5) {
    http_response_code(403);
    exit('Unauthorized');
}

include BASE_PATH . "/Connection.php";
$conn = new Connection();
$c = $conn->make_connection();

$filename = 'ausadham_backup_' . date('Y-m-d_H-i-s') . '.sql';

header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');

// ── Header comment ────────────────────────────────────────────────
echo "-- Ausadham Database Backup\n";
echo "-- Generated: " . date('Y-m-d H:i:s') . "\n";
echo "-- -----------------------------------------------\n\n";
echo "SET FOREIGN_KEY_CHECKS = 0;\n";
echo "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n";
echo "SET NAMES utf8mb4;\n\n";

// ── Get all tables ────────────────────────────────────────────────
$tablesResult = $c->query("SHOW TABLES");
$tables = [];
while ($row = $tablesResult->fetch_row()) {
    $tables[] = $row[0];
}

foreach ($tables as $table) {

    echo "-- -----------------------------------------------\n";
    echo "-- Table: `$table`\n";
    echo "-- -----------------------------------------------\n\n";

    // DROP + CREATE
    echo "DROP TABLE IF EXISTS `$table`;\n";
    $createResult = $c->query("SHOW CREATE TABLE `$table`");
    $createRow = $createResult->fetch_assoc();
    echo $createRow['Create Table'] . ";\n\n";

    // Data
    $rowsResult = $c->query("SELECT * FROM `$table`");
    if ($rowsResult->num_rows === 0) {
        echo "\n";
        continue;
    }

    // Batch inserts in groups of 100
    $batchSize = 100;
    $batch = [];

    while ($row = $rowsResult->fetch_row()) {
        $escapedValues = array_map(function($val) use ($c) {
            if ($val === null) return 'NULL';
            return "'" . $c->real_escape_string($val) . "'";
        }, $row);

        $batch[] = '(' . implode(', ', $escapedValues) . ')';

        if (count($batch) >= $batchSize) {
            echo "INSERT INTO `$table` VALUES\n" . implode(",\n", $batch) . ";\n";
            $batch = [];
        }
    }

    if (!empty($batch)) {
        echo "INSERT INTO `$table` VALUES\n" . implode(",\n", $batch) . ";\n";
    }

    echo "\n";
}

echo "SET FOREIGN_KEY_CHECKS = 1;\n";
echo "\n-- Backup complete\n";
exit;