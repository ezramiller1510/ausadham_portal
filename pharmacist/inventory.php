<?php
include "../layout/header.php";
include BASE_PATH . "/Connection.php";

$conn = new Connection();
$c = $conn->make_connection();

$displayModal = false;
$displayUpdateModal = false;
$displayUseModal = false;

$pharmacist_id = $_SESSION['user_id'] ?? 1;
$default_low_stock = 300;
$default_expiry = 30;

// Fetch thresholds
$sql_fetch_thresholds = $c->prepare("
    SELECT low_stock_amount, expiry_amount 
    FROM pharmacist_thresholds 
    WHERE pharmacist_id = ?
");
$sql_fetch_thresholds->bind_param("i", $pharmacist_id);
$sql_fetch_thresholds->execute();
$result = $sql_fetch_thresholds->get_result();

if ($row = $result->fetch_assoc()) {
    $low_stock_threshold = (int) $row['low_stock_amount'];
    $expiry_threshold = (int) $row['expiry_amount'];
} else {
    $low_stock_threshold = $default_low_stock;
    $expiry_threshold = $default_expiry;
}

// Set Thresholds
if (isset($_POST['setThresholds'])) {
    $new_low_stock = (int) ($_POST['lowStockThresholdInput'] ?? $default_low_stock);
    $new_expiry = (int) ($_POST['expiryThresholdDays'] ?? $default_expiry);

    $sql_insert_update = $c->prepare("
        INSERT INTO pharmacist_thresholds (pharmacist_id, low_stock_amount, expiry_amount)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE
            low_stock_amount = VALUES(low_stock_amount),
            expiry_amount = VALUES(expiry_amount)
    ");
    $sql_insert_update->bind_param("iii", $pharmacist_id, $new_low_stock, $new_expiry);
    $sql_insert_update->execute();

    $low_stock_threshold = $new_low_stock;
    $expiry_threshold = $new_expiry;
}

// ==================== ADD PURCHASE ====================
if (isset($_POST['addPurchaseEntry'])) {
    $resourceName = trim($_POST['resourceName'] ?? "");
    $quantity     = trim($_POST['quantity'] ?? "");
    $buyPoint     = trim($_POST['buyPoint'] ?? "");
    $sellPoint    = trim($_POST['sellPoint'] ?? "");
    $supplier     = trim($_POST['supplier'] ?? "");
    $form         = (int)trim($_POST['resourceType'] ?? "");
    $expiryDate   = trim($_POST['expiryDate'] ?? "");

    $is_valid = true;

    if (empty($resourceName)) {
        $err_resourceName = true;
        $err_resourceName_msg = "Resource name is required.";
        $is_valid = false;
    }
    if (empty($quantity)) {
        $err_quantity = true;
        $err_quantity_msg = "Quantity is required.";
        $is_valid = false;
    }
    if (empty($buyPoint)) {
        $err_buyPoint = true;
        $err_buyPoint_msg = "Buy point is required.";
        $is_valid = false;
    }
    if (empty($sellPoint)) {
        $err_sellPoint = true;
        $err_sellPoint_msg = "Sell point is required.";
        $is_valid = false;
    }
    if (empty($supplier)) {
        $err_supplier = true;
        $err_supplier_msg = "Supplier is required.";
        $is_valid = false;
    }
    if (empty($form) || $form === 0) {
        $err_form = true;
        $err_form_msg = "Medicine Form is required.";
        $is_valid = false;
    }
    if (empty($expiryDate)) {
        $err_expiryDate = true;
        $err_expiryDate_msg = "Expiry date is required.";
        $is_valid = false;
    }

    if ($is_valid) {
        $sql_select_resource_id = $c->prepare("SELECT resource_id FROM resources WHERE resource_name = ?");
        $sql_select_resource_id->bind_param("s", $resourceName);
        $sql_select_resource_id->execute();
        $result = $sql_select_resource_id->get_result();
        $resourceId = $result->fetch_assoc()['resource_id'] ?? null;

        if ($resourceId) {
            // Fixed: Remove purchase_date and pharmacist_id columns if they don't exist
            $sql_insert_purchase = $c->prepare("
                INSERT INTO resources_purchased 
                (resource_id, quantity, buy_point, sell_point, supplier_id, resource_type_id, expiry_date)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $sql_insert_purchase->bind_param(
                "iiddsis",
                $resourceId,
                $quantity,
                $buyPoint,
                $sellPoint,
                $supplier,
                $form,
                $expiryDate
            );
            
            if ($sql_insert_purchase->execute()) {
                $successMessage = "Purchase entry added successfully!";
            } else {
                $errorMessage = "Error adding purchase: " . $sql_insert_purchase->error;
                $displayModal = true;
                $_SESSION['selectedResourceName'] = $resourceName;
                $_SESSION['selectedSupplier'] = $supplier;
                $_SESSION['selectedForm'] = $form;
            }
        }
    } else {
        $displayModal = true;
        // Preserve all POST values for the form
        $resourceName = $_POST['resourceName'] ?? '';
        $quantity = $_POST['quantity'] ?? '';
        $buyPoint = $_POST['buyPoint'] ?? '';
        $sellPoint = $_POST['sellPoint'] ?? '';
        $supplier = $_POST['supplier'] ?? '';
        $form = $_POST['resourceType'] ?? '';
        $expiryDate = $_POST['expiryDate'] ?? '';
    }
}

// ==================== UPDATE PURCHASE ====================
if (isset($_POST['updatePurchaseEntry'])) {
    $purchaseId   = trim($_POST['purchaseId'] ?? "");
    $resourceName = trim($_POST['resourceName'] ?? "");
    $quantity     = trim($_POST['quantity'] ?? "");
    $buyPoint     = trim($_POST['buyPoint'] ?? "");
    $sellPoint    = trim($_POST['sellPoint'] ?? "");
    $supplier     = trim($_POST['supplier'] ?? "");
    $form         = trim($_POST['resourceType'] ?? "");
    $expiryDate   = trim($_POST['expiryDate'] ?? "");

    $is_valid = true;

    if (empty($purchaseId)) {
        $err_update_purchaseId = true;
        $err_update_purchaseId_msg = "Purchase ID is required.";
        $is_valid = false;
    }
    if (empty($resourceName)) {
        $err_update_resourceName = true;
        $err_update_resourceName_msg = "Resource name is required.";
        $is_valid = false;
    }
    if (empty($quantity)) {
        $err_update_quantity = true;
        $err_update_quantity_msg = "Quantity is required.";
        $is_valid = false;
    }
    if (empty($buyPoint)) {
        $err_update_buyPoint = true;
        $err_update_buyPoint_msg = "Buy point is required.";
        $is_valid = false;
    }
    if (empty($sellPoint)) {
        $err_update_sellPoint = true;
        $err_update_sellPoint_msg = "Sell point is required.";
        $is_valid = false;
    }
    if (empty($supplier)) {
        $err_update_supplier = true;
        $err_update_supplier_msg = "Supplier is required.";
        $is_valid = false;
    }
    if (empty($form)) {
        $err_update_form = true;
        $err_update_form_msg = "Medicine Form is required.";
        $is_valid = false;
    }
    if (empty($expiryDate)) {
        $err_update_expiryDate = true;
        $err_update_expiryDate_msg = "Expiry date is required.";
        $is_valid = false;
    }

    if ($is_valid) {
        $stmt_resource = $c->prepare("SELECT resource_id FROM resources WHERE resource_name = ?");
        $stmt_resource->bind_param("s", $resourceName);
        $stmt_resource->execute();
        $res = $stmt_resource->get_result()->fetch_assoc();
        $resourceId = $res['resource_id'] ?? null;

        if ($resourceId) {
            $stmt_update = $c->prepare("
                UPDATE resources_purchased
                SET resource_id = ?, quantity = ?, buy_point = ?, sell_point = ?, 
                    supplier_id = ?, resource_type_id = ?, expiry_date = ?
                WHERE inventory_entry_id = ?
            ");
            $stmt_update->bind_param(
                "iiddiisi",
                $resourceId,
                $quantity,
                $buyPoint,
                $sellPoint,
                $supplier,
                $form,
                $expiryDate,
                $purchaseId
            );
            
            if ($stmt_update->execute()) {
                $successMessage = "Purchase entry updated successfully!";
                // ONLY reset values on success
                $resourceName = "";
                $quantity     = "";
                $buyPoint     = "";
                $sellPoint    = "";
                $supplier     = "";
                $form         = "";
                $expiryDate   = "";
            } else {
                $errorMessage = "Error updating purchase: " . $stmt_update->error;
                $displayUpdateModal = true;
            }
        }
    } else {
        $displayUpdateModal = true;
        // DON'T reset values - keep them for error display
    }
}

// ==================== RECORD USAGE ====================
if (isset($_POST['recordUsage'])) {
    $purchaseId = (int) $_POST['purchaseId'];
    $quantityUsed = (int) $_POST['quantityUsed'];
    $usageReason = trim($_POST['usageReason'] ?? 'dispensed');

    if ($purchaseId && $quantityUsed > 0) {
        // Fixed: Use inventory_entry_id and quantity columns
        $stmt_check = $c->prepare("
            SELECT 
                rp.quantity,
                COALESCE(SUM(ru.quantity), 0) as total_used
            FROM resources_purchased rp
            LEFT JOIN resources_used ru ON rp.inventory_entry_id = ru.inventory_entry_id
            WHERE rp.inventory_entry_id = ?
            GROUP BY rp.inventory_entry_id, rp.quantity
        ");
        $stmt_check->bind_param("i", $purchaseId);
        $stmt_check->execute();
        $check_result = $stmt_check->get_result()->fetch_assoc();
        
        if ($check_result) {
            $available = $check_result['quantity'] - $check_result['total_used'];
            
            if ($quantityUsed <= $available) {
                // Fixed: Use inventory_entry_id and quantity columns, remove pharmacist_id and usage_date
                $stmt_insert_usage = $c->prepare("
                    INSERT INTO resources_used 
                    (inventory_entry_id, quantity, usage_type)
                    VALUES (?, ?, ?)
                ");
                $stmt_insert_usage->bind_param("iis", $purchaseId, $quantityUsed, $usageReason);
                
                if ($stmt_insert_usage->execute()) {
                    $successMessage = "Usage recorded successfully! ($quantityUsed units used)";
                } else {
                    $errorMessage = "Error recording usage: " . $stmt_insert_usage->error;
                }
            } else {
                $errorMessage = "Cannot use $quantityUsed units. Only $available units available from this purchase.";
            }
        } else {
            $errorMessage = "Purchase entry not found.";
        }
    } else {
        $errorMessage = "Invalid purchase ID or quantity.";
    }
}

// ==================== MARK AS EXPIRED ====================
if (isset($_POST['markAsExpired'])) {
    $purchaseId = (int) $_POST['purchaseId'];

    if ($purchaseId) {
        // Get available quantity for this purchase entry
        $stmt_check = $c->prepare("
            SELECT 
                rp.quantity,
                rp.resource_id,
                r.resource_name,
                COALESCE(SUM(ru.quantity), 0) as total_used
            FROM resources_purchased rp
            JOIN resources r ON rp.resource_id = r.resource_id
            LEFT JOIN resources_used ru ON rp.inventory_entry_id = ru.inventory_entry_id
            WHERE rp.inventory_entry_id = ?
            GROUP BY rp.inventory_entry_id, rp.quantity, rp.resource_id, r.resource_name
        ");
        $stmt_check->bind_param("i", $purchaseId);
        $stmt_check->execute();
        $check_result = $stmt_check->get_result()->fetch_assoc();
        
        if ($check_result) {
            $available = $check_result['quantity'] - $check_result['total_used'];
            
            if ($available > 0) {
                // Insert canceling entry in resources_used for the entire available quantity
                // with is_expired set to 'Y'
                $stmt_insert_expired = $c->prepare("
                    INSERT INTO resources_used 
                    (inventory_entry_id, quantity, usage_type, is_expired)
                    VALUES (?, ?, 'expired', 'Y')
                ");
                $stmt_insert_expired->bind_param("ii", $purchaseId, $available);
                
                if ($stmt_insert_expired->execute()) {
                    $successMessage = "{$check_result['resource_name']} marked as expired successfully! ($available units removed from inventory)";
                } else {
                    $errorMessage = "Error marking as expired: " . $stmt_insert_expired->error;
                }
            } else {
                $errorMessage = "This entry has no available quantity to mark as expired.";
            }
        } else {
            $errorMessage = "Purchase entry not found.";
        }
    } else {
        $errorMessage = "Invalid purchase ID.";
    }
}

// ==================== DELETE PURCHASE (Smart Delete) ====================
if (isset($_POST['deletePurchase'])) {
    $purchaseId = (int) $_POST['deletePurchase'];

    if ($purchaseId) {
        // Get current quantity and total used
        $stmt_check = $c->prepare("
            SELECT 
                rp.quantity,
                COALESCE(SUM(ru.quantity), 0) as total_used
            FROM resources_purchased rp
            LEFT JOIN resources_used ru ON rp.inventory_entry_id = ru.inventory_entry_id
            WHERE rp.inventory_entry_id = ?
            GROUP BY rp.inventory_entry_id, rp.quantity
        ");
        $stmt_check->bind_param("i", $purchaseId);
        $stmt_check->execute();
        $result = $stmt_check->get_result()->fetch_assoc();
        
        if ($result) {
            $totalUsed = $result['total_used'];
            
            if ($totalUsed > 0) {
                // Smart delete: Set quantity to match what's been used
                // This effectively removes the available stock while preserving the audit trail
                $stmt_smart_delete = $c->prepare("
                    UPDATE resources_purchased 
                    SET quantity = ? 
                    WHERE inventory_entry_id = ?
                ");
                $stmt_smart_delete->bind_param("ii", $totalUsed, $purchaseId);
                
                if ($stmt_smart_delete->execute()) {
                    $successMessage = "Available inventory removed successfully! (Usage records preserved)";
                } else {
                    $errorMessage = "Error removing inventory: " . $stmt_smart_delete->error;
                }
            } else {
                // No usage recorded, safe to fully delete
                $sql_delete_purchase = $c->prepare("DELETE FROM resources_purchased WHERE inventory_entry_id = ?");
                $sql_delete_purchase->bind_param("i", $purchaseId);
                
                if ($sql_delete_purchase->execute()) {
                    $successMessage = "Purchase entry deleted successfully!";
                } else {
                    $errorMessage = "Error deleting purchase: " . $sql_delete_purchase->error;
                }
            }
        } else {
            $errorMessage = "Purchase entry not found.";
        }
    }
}

// ==================== DELETE USAGE ====================
if (isset($_POST['deleteUsage'])) {
    $usageId = (int) $_POST['deleteUsage'];

    if ($usageId) {
        $sql_delete_usage = $c->prepare("DELETE FROM resources_used WHERE usage_id = ?");
        $sql_delete_usage->bind_param("i", $usageId);
        
        if ($sql_delete_usage->execute()) {
            $successMessage = "Usage entry deleted successfully!";
        } else {
            $errorMessage = "Error deleting usage: " . $sql_delete_usage->error;
        }
    }
}

// ==================== MANAGE RESOURCES, FORMS, SUPPLIERS ====================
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

if (isset($_POST['saveForm'])) {
    $formName = trim($_POST["formName"]);
    if (!empty($formName)) {
        // Check if form already exists
        $stmt_check = $c->prepare("SELECT resource_type_id, status FROM resource_forms WHERE resource_type = ?");
        $stmt_check->bind_param("s", $formName);
        $stmt_check->execute();
        $result = $stmt_check->get_result();
        
        if ($existing = $result->fetch_assoc()) {
            if ($existing['status'] === 'active') {
                $errorMessage = "Medicine form '$formName' already exists and is active.";
            } else {
                // Reactivate inactive form
                $stmt_reactivate = $c->prepare("UPDATE resource_forms SET status = 'active' WHERE resource_type_id = ?");
                $stmt_reactivate->bind_param("i", $existing['resource_type_id']);
                $stmt_reactivate->execute();
                $successMessage = "Medicine form '$formName' has been created!";
            }
        } else {
            // Create new form
            $sql_insert_form = $c->prepare("INSERT INTO resource_forms (resource_type, status) VALUES (?, 'active')");
            $sql_insert_form->bind_param("s", $formName);
            $sql_insert_form->execute();
            $successMessage = "Medicine form '$formName' added successfully!";
        }
    }
}

if (isset($_POST['saveSupplier'])) {
    $supplierName = trim($_POST["supplierName"]);
    if (!empty($supplierName)) {
        // Check if supplier already exists
        $stmt_check = $c->prepare("SELECT id, status FROM suppliers WHERE supplier_name = ?");
        $stmt_check->bind_param("s", $supplierName);
        $stmt_check->execute();
        $result = $stmt_check->get_result();
        
        if ($existing = $result->fetch_assoc()) {
            if ($existing['status'] === 'active') {
                $errorMessage = "Supplier '$supplierName' already exists and is active.";
            } else {
                // Reactivate inactive supplier
                $stmt_reactivate = $c->prepare("UPDATE suppliers SET status = 'active' WHERE id = ?");
                $stmt_reactivate->bind_param("i", $existing['id']);
                $stmt_reactivate->execute();
                $successMessage = "Supplier '$supplierName' has been created!";
            }
        } else {
            // Create new supplier
            $sql_insert_supplier = $c->prepare("INSERT INTO suppliers (supplier_name, status) VALUES (?, 'active')");
            $sql_insert_supplier->bind_param("s", $supplierName);
            $sql_insert_supplier->execute();
            $successMessage = "Supplier '$supplierName' added successfully!";
        }
    }
}

// Soft Delete Resource (set to inactive)
if (isset($_POST['deleteResource'])) {
    $resourceId = (int) $_POST['deleteResource'];
    
    if ($resourceId) {
        $sql_deactivate_resource = $c->prepare("UPDATE resources SET status = 'inactive' WHERE resource_id = ?");
        $sql_deactivate_resource->bind_param("i", $resourceId);
        
        if ($sql_deactivate_resource->execute()) {
            $successMessage = "Medication deactivated successfully.";
        } else {
            $errorMessage = "Error deactivating medication: " . $sql_deactivate_resource->error;
        }
    }
}

// Soft Delete Form (set to inactive)
if (isset($_POST['deleteForm'])) {
    $formId = (int) $_POST['deleteForm'];
    
    if ($formId) {
        $sql_deactivate_form = $c->prepare("UPDATE resource_forms SET status = 'inactive' WHERE resource_type_id = ?");
        $sql_deactivate_form->bind_param("i", $formId);
        
        if ($sql_deactivate_form->execute()) {
            $successMessage = "Medicine form deactivated successfully.";
        } else {
            $errorMessage = "Error deactivating medicine form: " . $sql_deactivate_form->error;
        }
    }
}

// Soft Delete Supplier (set to inactive) - SIMPLIFIED
if (isset($_POST['deleteSupplier'])) {
    $supplierId = (int) $_POST['deleteSupplier'];
    
    if ($supplierId) {
        $sql_deactivate_supplier = $c->prepare("UPDATE suppliers SET status = 'inactive' WHERE id = ?");
        $sql_deactivate_supplier->bind_param("i", $supplierId);
        
        if ($sql_deactivate_supplier->execute()) {
            $successMessage = "Supplier deactivated successfully.";
        } else {
            $errorMessage = "Error deactivating supplier: " . $sql_deactivate_supplier->error;
        }
    }
}

// Fetch ALL resources/forms/suppliers for management modals (including inactive)
$sql_resources_all = "SELECT resource_id, resource_name, status, tracked FROM resources ORDER BY status DESC, resource_name ASC";
$result_resources_all = $c->query($sql_resources_all);
$resources_all = [];
while ($row = $result_resources_all->fetch_assoc()) {
    $resources_all[] = $row;
}

$sql_forms_all = "SELECT resource_type_id, resource_type, status FROM resource_forms ORDER BY status DESC, resource_type ASC";
$result_forms_all = $c->query($sql_forms_all);
$forms_all = [];
while ($row = $result_forms_all->fetch_assoc()) {
    $forms_all[] = $row;
}

// Fetch resources with tracking status for active/inactive suppliers
$sql_suppliers_all = "SELECT id, supplier_name, `status` FROM suppliers ORDER BY status DESC, supplier_name ASC";
$result_suppliers_all = $c->query($sql_suppliers_all);
$suppliers_all = [];
while ($row = $result_suppliers_all->fetch_assoc()) {
    $suppliers_all[] = $row;
}

// Fetch resources, forms, suppliers (ONLY ACTIVE)
$sql_resources = "SELECT resource_id, resource_name, tracked FROM resources WHERE status = 'active' ORDER BY resource_name ASC";
$result_resources = $c->query($sql_resources);
$resources = [];
while ($row = $result_resources->fetch_assoc()) {
    $resources[] = $row;
}

$sql_forms = "SELECT resource_type_id, resource_type FROM resource_forms WHERE status = 'active' ORDER BY resource_type ASC";
$result_forms = $c->query($sql_forms);
$forms = [];
while ($row = $result_forms->fetch_assoc()) {
    $forms[] = $row;
}

$sql_suppliers = "SELECT id, supplier_name FROM suppliers WHERE status = 'active' ORDER BY supplier_name ASC";
$result_suppliers = $c->query($sql_suppliers);
$suppliers = [];
while ($row = $result_suppliers->fetch_assoc()) {
    $suppliers[] = $row;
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

// ==================== CALCULATE ACTIVE INVENTORY (PURCHASED - USED) ====================
$sql_inventory_grouped = "
    SELECT 
        r.resource_id,
        r.resource_name,
        SUM(rp.quantity - COALESCE(usage_summary.total_used, 0)) AS total_quantity,
        AVG(rp.buy_point) AS avg_buy,
        AVG(rp.sell_point) AS avg_sell,
        SUM((rp.quantity - COALESCE(usage_summary.total_used, 0)) * rp.sell_point) AS total_value,
        (
            SELECT rt.resource_type
            FROM resources_purchased rp2
            JOIN resource_forms rt ON rp2.resource_type_id = rt.resource_type_id
            WHERE rp2.resource_id = r.resource_id
                AND (rp2.quantity - COALESCE((SELECT SUM(quantity) FROM resources_used WHERE inventory_entry_id = rp2.inventory_entry_id), 0)) > 0
            ORDER BY rp2.expiry_date ASC
            LIMIT 1
        ) AS resource_type,
        (
            SELECT MIN(rp2.expiry_date)
            FROM resources_purchased rp2
            WHERE rp2.resource_id = r.resource_id
                AND (rp2.quantity - COALESCE((SELECT SUM(quantity) FROM resources_used WHERE inventory_entry_id = rp2.inventory_entry_id), 0)) > 0
        ) AS nearest_expiry,
        (
            SELECT s.supplier_name
            FROM resources_purchased rp2
            JOIN suppliers s ON rp2.supplier_id = s.id
            WHERE rp2.resource_id = r.resource_id
                AND (rp2.quantity - COALESCE((SELECT SUM(quantity) FROM resources_used WHERE inventory_entry_id = rp2.inventory_entry_id), 0)) > 0
            ORDER BY rp2.expiry_date ASC
            LIMIT 1
        ) AS nearest_supplier
    FROM resources_purchased rp
    JOIN resources r ON rp.resource_id = r.resource_id
    LEFT JOIN (
        SELECT inventory_entry_id, SUM(quantity) as total_used
        FROM resources_used
        GROUP BY inventory_entry_id
    ) usage_summary ON rp.inventory_entry_id = usage_summary.inventory_entry_id
    GROUP BY r.resource_id, r.resource_name
    HAVING total_quantity > 0
    ORDER BY r.resource_name ASC
";

$result_inventory_grouped = $c->query($sql_inventory_grouped);

// Fetch all purchase entries with available quantity
$sql_inventory_all = "
    SELECT 
        rp.inventory_entry_id,
        rp.resource_id,
        rp.quantity,
        rp.buy_point,
        rp.sell_point,
        rp.supplier_id,
        rp.resource_type_id,
        rp.expiry_date,
        r.resource_name,
        rt.resource_type,
        s.supplier_name,
        (rp.quantity - COALESCE(SUM(ru.quantity), 0)) as available_quantity
    FROM resources_purchased rp
    JOIN resources r ON rp.resource_id = r.resource_id
    LEFT JOIN resource_forms rt ON rp.resource_type_id = rt.resource_type_id
    LEFT JOIN suppliers s ON rp.supplier_id = s.id
    LEFT JOIN resources_used ru ON rp.inventory_entry_id = ru.inventory_entry_id
    GROUP BY rp.inventory_entry_id
    HAVING available_quantity > 0
    ORDER BY r.resource_id, rp.expiry_date ASC
";
$result_inventory_all = $c->query($sql_inventory_all);

$allInventory = [];
while ($row = $result_inventory_all->fetch_assoc()) {
    $allInventory[$row['resource_id']][] = $row;
}

// Calculate dashboard counts
$lowStockCount = 0;
$outOfStockCount = 0;
$expiringSoonCount = 0;
$expiredCount = 0;

$now = time();
$expiringThreshold = date("Y-m-d", strtotime("+{$expiry_threshold} days"));
$expiringThresholdTimestamp = strtotime($expiringThreshold);

// Calculate dashboard counts
$lowStockCount = 0;
$outOfStockCount = 0;
$expiringSoonCount = 0;
$expiredCount = 0;

$now = time();
$expiringThreshold = date("Y-m-d", strtotime("+{$expiry_threshold} days"));
$expiringThresholdTimestamp = strtotime($expiringThreshold);

// Count out-of-stock items (resources with purchases but zero available quantity)
$sql_out_of_stock = "
    SELECT 
        r.resource_id,
        SUM(rp.quantity - COALESCE(usage_summary.total_used, 0)) AS total_quantity
    FROM resources r
    INNER JOIN resources_purchased rp ON r.resource_id = rp.resource_id
    LEFT JOIN (
        SELECT inventory_entry_id, SUM(quantity) as total_used
        FROM resources_used
        GROUP BY inventory_entry_id
    ) usage_summary ON rp.inventory_entry_id = usage_summary.inventory_entry_id
    WHERE r.status = 'active' 
        AND r.tracked = 1
    GROUP BY r.resource_id
    HAVING total_quantity = 0
";
$result_out_of_stock = $c->query($sql_out_of_stock);
$outOfStockCount = $result_out_of_stock->num_rows;

if ($result_inventory_grouped->num_rows > 0) {
    $result_inventory_grouped->data_seek(0);
    while ($row = $result_inventory_grouped->fetch_assoc()) {
        if ($row['total_quantity'] < $low_stock_threshold) {
            $lowStockCount++;
        }
        
        if (!empty($row['nearest_expiry'])) {
            $nearestExpiryTimestamp = strtotime($row['nearest_expiry']);
            if ($nearestExpiryTimestamp < $now) {
                $expiredCount++;
            } elseif ($nearestExpiryTimestamp <= $expiringThresholdTimestamp) {
                $expiringSoonCount++;
            }
        }
    }
    $result_inventory_grouped->data_seek(0);
}
?>
<style>
/* Remove input styling from readonly fields in Use Stock modal */
    #useStockModal .form-control[readonly] {
        background-color: #f8f9fa;
        border: none;
        box-shadow: none;
        padding-left: 0;
        font-weight: 500;
        color: #212529;
    }
    
    /* Lighter warning button for better visibility */
    #useStockModal .btn-warning {
        background-color: #ffc107;
        border-color: #ffc107;
        color: #000;
    }
    
    #useStockModal .btn-warning:hover {
        background-color: #ffca2c;
        border-color: #ffc720;
    }
    
    #useStockModal .btn-warning:disabled {
        background-color: #ffc107;
        border-color: #ffc107;
        opacity: 0.5;
        cursor: not-allowed;
    }
    /* Medication modal — badge + button polish */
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

    .med-btn {
        width: 30px; height: 30px;
        border-radius: 7px;
        display: inline-flex; align-items: center; justify-content: center;
        padding: 0; cursor: pointer;
        transition: background 0.15s, border-color 0.15s;
        font-size: 15px;
    }
    .med-btn-toggle {
        background: #fff; border: 1px solid #d0d5dd; color: #444;
    }
    .med-btn-toggle:hover { background: #f2f5f9; border-color: #aab4c4; }

    .med-btn-delete {
        background: #fff5f5; border: 1px solid #fcc; color: #b03030;
    }
    .med-btn-delete:hover { background: #ffe8e8; border-color: #f5a0a0; }
</style>
<body>
    <?php if (isset($successMessage)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= $successMessage ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($errorMessage)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?= $errorMessage ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($deleteSuccess) && $deleteSuccess): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= $deleteMessage ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($deleteError) && $deleteError): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?= $deleteMessage ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="container-xxl" style="padding: 0 1.4rem;">
        <main>
            <!-- Dashboard Cards -->
            <div class="dashboard mb-0 pb-0" style="padding-top: 3%;">
                <div class="status-card low-stock card-expiring">
                    <div class="card-info">
                        <h3>Expiring Soon</h3>
                        <p class="count"><?= $expiringSoonCount ?></p>
                    </div>
                    <div class="card-icon">
                        <span class="material-icons-sharp" style="color:#fbbf24;">medication</span>
                    </div>
                    <div class="card-settings" onclick="toggleSettings(this)">
                        <span class="material-icons-sharp">settings</span>
                    </div>
                    <div class="container mt-4">
                    <form method="POST" class="threshold-settings">
                        <label for="expiryThresholdInput">Expiring Soon Threshold (days)</label>
                        <input type="number" id="expiryThresholdInput" name="expiryThresholdDays" min="1" value="<?= $expiry_threshold ?>">
                        <input type="hidden" name="lowStockThresholdInput" value="<?= $low_stock_threshold ?>">
                        <button type="submit" name="setThresholds">Set</button>
                    </form>
                    </div>
                </div>

                <div class="status-card low-stock card-expired">
                    <div class="card-info">
                        <h3>Expired</h3>
                        <p class="count"><?= $expiredCount ?></p>
                    </div>
                    <div class="card-icon">
                        <span class="material-icons-sharp" style="color:#ef4444;">block</span>
                    </div>
                </div>

                <div class="status-card low-stock card-low-stock">
                    <div class="card-info">
                        <h3>Low Stock</h3>
                        <p class="count"><?= $lowStockCount ?></p>
                    </div>
                    <div class="card-icon">
                        <span class="material-icons-sharp" style="color: #ff9f43;">warning</span>
                    </div>
                    <div class="card-settings" onclick="toggleSettings(this)">
                        <span class="material-icons-sharp">settings</span>
                    </div>
                    <div class="container mt-4">
                    <form method="POST" class="threshold-settings">
                        <label for="lowStockThresholdInput">Low Stock Threshold (units)</label>
                        <input type="number" id="lowStockThresholdInput" name="lowStockThresholdInput" min="1" value="<?= $low_stock_threshold ?>">
                        <input type="hidden" name="expiryThresholdDays" value="<?= $expiry_threshold ?>">
                        <button type="submit" name="setThresholds">Set</button>
                    </form>
                    </div>
                </div>

                <div class="status-card low-stock card-out-stock">
                    <div class="card-info">
                        <h3>Out of Stock</h3>
                        <p class="count"><?= $outOfStockCount ?></p>
                    </div>
                    <div class="card-icon">
                        <span class="material-icons-sharp" style="color:#dc2626;">inventory_2</span>
                    </div>
                </div>
            </div>

            <!-- Inventory Section -->
            <div class="inventory-section-card card p-4 pt-0">
                <div class="inventory-section mt-3">
                    <h2 style="color: black;">Active Inventory</h2>
                    <div class="mb-3" style="max-width: 600px;">
                        <div class="card card-body p-2 bg-warning bg-opacity-10" style="border-radius: 2px;">
                            <button class="btn btn-sm w-100 text-start d-flex justify-content-between align-items-center p-1" 
                                type="button" 
                                data-bs-toggle="collapse" 
                                data-bs-target="#tableLegend">
                                Inventory Legend
                                <span class="material-icons-sharp" style="font-size: 1rem;">expand_more</span>
                            </button>
                            <div class="collapse mt-2" id="tableLegend">
                                <ul class="mb-0 ps-3" style="padding-left: 1rem; font-size: 0.8rem;">
                                    <li style="list-style-type:none; font-weight:bold; margin-top:10px;">FIELDS:</li>
                                    <li><strong>Quantity / Total Value:</strong> sum of all sub entries.</li>
                                    <li><strong>Buy Price / Sell Price:</strong> average of all sub entries.</li>
                                    <li><strong>Supplier / Medicine Form / Expiry Date:</strong> pulled from the nearest-to-expire sub entry.</li>
                                    <li style="list-style-type:none; font-weight:bold; margin-top:10px;">ACTIONS:</li>
                                    <li><strong>Use Stock:</strong> Select this option for decrimenting a resource that was purchased by the clinic at some point. ("Buy Price" is recorded as a deficit in analytics page).</li>
                                    <li><strong>Undo Purchase:</strong> Select this option for removing a resource that was never purchased by the clinic - for accidental entries. ("Buy Price" is NOT recorded as a deficit in analytics page).</li>
                                    <li><strong>Mark as Expired:</strong> Select this option for a medicine that was disposed due to being expired.</li>
                                    <li><strong>Edit:</strong> Select this to modify the details of the existing inventory entry.</li>       
                                </ul>
                            </div>
                        </div>
                    </div>

                    <!-- Controls -->
                    <div class="inventory-controls d-flex align-items-center justify-content-between mb-3">
                        <div class="d-flex align-items-center gap-2">
                            <div class="search-bar d-flex align-items-center gap-1">
                                <span class="material-icons-sharp">search</span>
                                <input type="text" id="medicationSearch" onkeyup="applyFilters()" 
                                    placeholder="Search by medication..." class="form-control">
                            </div>
                            <div class="filter-group d-flex align-items-center gap-1">
                                <span class="material-icons-sharp">inventory_2</span>
                                <select id="statusFilter" onchange="applyFilters()" class="form-select">
                                    <option value="all">All Statuses</option>
                                    <option value="In Stock">In Stock</option>
                                    <option value="Low Stock">Low Stock</option>
                                    <option value="Expiring Soon">Expiring Soon</option>
                                    <option value="Expired">Expired</option>
                                </select>
                            </div>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-primary inv-btn" data-bs-toggle="modal" data-bs-target="#addSupplierModal">
                                Edit Suppliers
                            </button>
                            <button type="button" class="btn btn-primary inv-btn" data-bs-toggle="modal" data-bs-target="#addFormModal">
                                Edit Medicine Forms
                            </button>
                            <button type="button" class="btn btn-primary inv-btn" data-bs-toggle="modal" data-bs-target="#addResourceModal">
                                Edit Medications
                            </button>
                            <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addPurchaseModal">
                                Add Inventory Entry +
                            </button>
                        </div>
                    </div>

                    <!-- Inventory Table -->
                    <div class="table-responsive">
                        <table class="table table-hover table-bordered align-middle mb-4 inventory">
                            <thead class="table-light">
                                <tr>
                                    <th>Name</th>
                                    <th>Quantity</th>
                                    <th>Buy Price</th>
                                    <th>Sell Price</th>
                                    <th>Total Value</th>
                                    <th>Supplier</th>
                                    <th>Medicine Form</th>
                                    <th>Status</th>
                                    <th>Expiry Date</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php while ($group = $result_inventory_grouped->fetch_assoc()): ?>
                                <tr class="main-row">
                                    <td><?= htmlspecialchars($group['resource_name']) ?></td>
                                    <td><?= $group['total_quantity'] ?></td>
                                    <td>₹<?= number_format($group['avg_buy'], 2) ?></td>
                                    <td>₹<?= number_format($group['avg_sell'], 2) ?></td>
                                    <td>₹<?= number_format($group['total_value'], 2) ?></td>
                                    <td><?= htmlspecialchars($group['nearest_supplier']) ?></td>
                                    <td><?= htmlspecialchars($group['resource_type'] ?? 'N/A') ?></td>
                                    <!-- Status Tags -->
                                    <?php
                                        $tags = [];
                                        if ($group['total_quantity'] == 0) {
                                            $tags[] = ['text' => 'Out of Stock', 'class' => 'bg-danger', 'tooltip' => 'Quantity = 0'];
                                        } elseif ($group['total_quantity'] < $low_stock_threshold) {
                                            $tags[] = ['text' => 'Low Stock', 'class' => 'bg-warning', 'tooltip' => "Quantity = {$group['total_quantity']}"];
                                        } else {
                                            $tags[] = ['text' => 'In Stock', 'class' => 'bg-success', 'tooltip' => "Quantity = {$group['total_quantity']}"];
                                        }

                                        $nearestExpiryTimestamp = strtotime($group['nearest_expiry'] ?? '');
                                        if (!empty($group['nearest_expiry'])) {
                                            if ($nearestExpiryTimestamp < $now) {
                                                $tags[] = ['text' => 'Expired', 'class' => 'bg-danger', 'tooltip' => "Expired on " . date("m/d/Y", $nearestExpiryTimestamp)];
                                            } elseif ($nearestExpiryTimestamp <= $expiringThresholdTimestamp) {
                                                $tags[] = ['text' => 'Expiring Soon', 'class' => 'bg-warning', 'tooltip' => "Expires on " . date("m/d/Y", $nearestExpiryTimestamp)];
                                            }
                                        }
                                    ?>
                                    <td>
                                        <?php foreach ($tags as $tag): ?>
                                            <span class="badge <?= $tag['class'] ?>" title="<?= $tag['tooltip'] ?>" style="margin-right: 4px;">
                                                <?= $tag['text'] ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </td>
                                    <td><?= !empty($group['nearest_expiry']) ? date("m/d/Y", strtotime($group['nearest_expiry'])) : 'N/A' ?></td>
                                    <td colspan="2">&nbsp;</td>
                                </tr>

                                <?php if (!empty($allInventory[$group['resource_id']])): ?>
                                    <?php foreach ($allInventory[$group['resource_id']] as $entry): ?>
                                        <tr class="sub-row table-secondary" style="display:none;">
                                            <td><?= htmlspecialchars($entry['resource_name']) ?></td>
                                            <td>
                                                <?= $entry['available_quantity'] ?>
                                            </td>
                                            <td>₹<?= number_format($entry['buy_point'], 2) ?></td>
                                            <td>₹<?= number_format($entry['sell_point'], 2) ?></td>
                                            <td>₹<?= number_format($entry['available_quantity'] * $entry['sell_point'], 2) ?></td>
                                            <td><?= htmlspecialchars($entry['supplier_name']) ?></td>
                                            <td><?= htmlspecialchars($entry['resource_type'] ?? 'N/A') ?></td>
                                            <td>-</td>
                                            <td><?= date("m/d/Y", strtotime($entry['expiry_date'])) ?></td>
                                            <td colspan="2" class="text-center">
                                                <div class="dropdown">
                                                    <button class="btn btn-sm btn-secondary dropdown-toggle" 
                                                            style="background-color: #0c3c8f; border: none;"
                                                            type="button" 
                                                            data-bs-toggle="dropdown">
                                                        Actions
                                                    </button>
                                                    <ul class="dropdown-menu">
                                                        <!-- Use Stock -->
                                                        <li>
                                                            <button 
                                                                class="dropdown-item action-warning"
                                                                type="button"
                                                                data-bs-toggle="modal" 
                                                                data-bs-target="#useStockModal"
                                                                data-purchase-id="<?= $entry['inventory_entry_id'] ?>"
                                                                data-name="<?= htmlspecialchars($entry['resource_name']) ?>"
                                                                data-available="<?= $entry['available_quantity'] ?>"
                                                                onclick="event.stopPropagation();">
                                                                Use Stock
                                                            </button>
                                                        </li>
                                                        <!-- Edit -->
                                                        <li>
                                                            <button 
                                                                class="dropdown-item action-primary"
                                                                type="button"
                                                                data-bs-toggle="modal" 
                                                                data-bs-target="#updatePurchaseModal"
                                                                data-id="<?= $entry['inventory_entry_id'] ?>"
                                                                data-name="<?= htmlspecialchars($entry['resource_name']) ?>"
                                                                data-quantity="<?= $entry['quantity'] ?>"
                                                                data-buy="<?= $entry['buy_point'] ?>"
                                                                data-sell="<?= $entry['sell_point'] ?>"
                                                                data-supplier="<?= $entry['supplier_id'] ?>"
                                                                data-form-id="<?= $entry['resource_type_id'] ?>"
                                                                data-expiry="<?= $entry['expiry_date'] ?>"
                                                                onclick="event.stopPropagation();">
                                                                Edit
                                                            </button>
                                                        </li>
                                                        <!-- Mark as Expired -->
                                                        <li>
                                                            <button 
                                                                class="dropdown-item action-danger"
                                                                type="button"
                                                                data-bs-toggle="modal" 
                                                                data-bs-target="#markExpiredModal"
                                                                data-purchase-id="<?= $entry['inventory_entry_id'] ?>"
                                                                data-name="<?= htmlspecialchars($entry['resource_name']) ?>"
                                                                data-available="<?= $entry['available_quantity'] ?>"
                                                                onclick="event.stopPropagation();">
                                                                Mark as Expired
                                                            </button>
                                                        </li>
                                                        <!-- Delete -->
                                                        <li>
                                                            <form method="post" 
                                                                onsubmit="return confirm('Are you sure you want to delete this inventory entry? Only do this if the entry should be treated as never being purchased.');"
                                                                onclick="event.stopPropagation();">
                                                                <input type="hidden" name="deletePurchase" value="<?= $entry['inventory_entry_id']; ?>">
                                                                <button type="submit" class="dropdown-item action-danger">
                                                                    Undo Purchase
                                                                </button>
                                                            </form>
                                                        </li>
                                                    </ul>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Add Purchase Modal -->
            <div class="modal" id="addPurchaseModal" tabindex="-1" aria-labelledby="addPurchaseModalLabel" aria-hidden="true">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="addPurchaseModalLabel">Add Inventory Entry</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <form id="addPurchaseForm" method="post">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="resourceName" class="form-label">Medication Name</label>
                                        <select name="resourceName" id="resourceName" class="form-control">
                                            <option value="" disabled selected>Select Medication...</option>
                                            <?php foreach ($resources as $res): ?>
                                                <option <?= (isset($resourceName) && $resourceName == $res['resource_name']) ? 'selected' : '' ?>><?= htmlspecialchars($res['resource_name']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="error-message text-danger">
                                            <?php if (!empty($err_resourceName)) echo $err_resourceName_msg; ?>
                                        </div>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="quantity" class="form-label">Units Purchased</label>
                                        <input type="number" class="form-control" id="quantity" name="quantity"
                                                placeholder="100" min="1" step="1"
                                                value="<?php echo htmlspecialchars($quantity ?? ''); ?>"
                                                onkeydown="if(event.key === 'e' || event.key === 'E' || event.key === '+' || event.key === '-' || event.key === '.') event.preventDefault();">
                                        <div class="error-message text-danger">
                                            <?php if (!empty($err_quantity)) echo $err_quantity_msg; ?>
                                        </div>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="supplier" class="form-label">Supplier</label>
                                        <select name="supplier" id="supplier" class="form-control">
                                            <option value="" disabled selected>Select Supplier...</option>
                                            <?php foreach ($suppliers as $sup): ?>
                                                <option <?= (isset($supplier) && $supplier == $sup['id']) ? 'selected' : '' ?> value="<?= $sup['id'] ?>"><?= htmlspecialchars($sup['supplier_name']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="error-message text-danger">
                                            <?php if (!empty($err_supplier)) echo $err_supplier_msg; ?>
                                        </div>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="resourceType" class="form-label">Medicine Form</label>
                                        <select name="resourceType" id="resourceType" class="form-control">
                                            <option value="" disabled selected>Select Medicine Form...</option>
                                            <?php
                                            foreach ($forms as $f): 
                                                echo "fprm : " . $f['resource_type'];
                                                echo "Resource type id: " . $f['resource_type_id'];
                                            
                                            ?>
                                                <option <?= (isset($form) && $form == $f['resource_type_id']) ? 'selected' : '' ?> value="<?= $f['resource_type_id'] ?>"><?= htmlspecialchars($f['resource_type']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="error-message text-danger">
                                            <?php if (!empty($err_form)) echo $err_form_msg; ?>
                                        </div>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="buyPoint" class="form-label">Buy Price <strong>Per Unit (₹)</strong></label>
                                        <input type="number" class="form-control" id="buyPoint" name="buyPoint"
                                                placeholder="1.50" min="0" step=".01"
                                                value="<?php echo htmlspecialchars($buyPoint ?? ''); ?>"
                                                onkeydown="if(event.key === 'e' || event.key === 'E' || event.key === '+' || event.key === '-') event.preventDefault();">
                                        <div class="error-message text-danger">
                                            <?php if (!empty($err_buyPoint)) echo $err_buyPoint_msg; ?>
                                        </div>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="sellPoint" class="form-label">Sell Price <strong>Per Unit (₹)</strong></label>
                                        <input type="number" class="form-control" id="sellPoint" name="sellPoint"
                                                placeholder="2.00" min="0" step=".01"
                                                value="<?php echo htmlspecialchars($sellPoint ?? ''); ?>"
                                                onkeydown="if(event.key === 'e' || event.key === 'E' || event.key === '+' || event.key === '-') event.preventDefault();">
                                        <div class="error-message text-danger">
                                            <?php if (!empty($err_sellPoint)) echo $err_sellPoint_msg; ?>
                                        </div>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label for="expiryDate" class="form-label">Expiry Date</label>
                                    <input type="date" class="form-control" id="expiryDate" name="expiryDate"
                                        value="<?php echo htmlspecialchars($expiryDate ?? ''); ?>">
                                    <div class="error-message text-danger">
                                        <?php if (!empty($err_expiryDate)) echo $err_expiryDate_msg; ?>
                                    </div>
                                </div>

                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" form="addPurchaseForm" name="addPurchaseEntry" class="btn btn-success">Add Entry</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Update Purchase Modal -->
            <div class="modal" id="updatePurchaseModal" tabindex="-1" aria-labelledby="updatePurchaseModalLabel" aria-hidden="true">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <form method="post">
                            <div class="modal-header">
                                <h5 class="modal-title">Update Inventory Entry</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            
                            <div class="modal-body">
                                <input type="hidden" name="purchaseId" id="updatePurchaseId" value="<?= htmlspecialchars($_POST['purchaseId'] ?? '') ?>">

                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Medication Name</label>
                                        <select class="form-control" name="resourceName" id="updateResourceName">
                                            <?php foreach ($resources_all as $res): ?>
                                                <option value="<?= htmlspecialchars($res['resource_name']); ?>"
                                                    <?= (isset($_POST['resourceName']) && $_POST['resourceName'] == $res['resource_name']) ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($res['resource_name']); ?><?= ($res['status'] === 'inactive') ? ' (inactive)' : '' ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="error-message text-danger">
                                            <?php if (!empty($err_update_resourceName)) echo $err_update_resourceName_msg; ?>
                                        </div>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Units Purchased</label>
                                        <input type="number" class="form-control" name="quantity" id="updateQuantity" min="1"
                                            value="<?= htmlspecialchars($_POST['quantity'] ?? '') ?>">
                                        <div class="error-message text-danger">
                                            <?php if (!empty($err_update_quantity)) echo $err_update_quantity_msg; ?>
                                        </div>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Supplier</label>
                                        <select name="supplier" id="updateSupplier" class="form-control">
                                            <?php foreach ($suppliers_all as $sup): ?>
                                                <option value="<?= $sup['id'] ?>"
                                                    <?= (isset($_POST['supplier']) && $_POST['supplier'] == $sup['id']) ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($sup['supplier_name']); ?><?= ($sup['status'] === 'inactive') ? ' (inactive)' : '' ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="error-message text-danger">
                                            <?php if (!empty($err_update_supplier)) echo $err_update_supplier_msg; ?>
                                        </div>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Medicine Form</label>
                                        <select name="resourceType" id="updateResourceType" class="form-control">
                                            <?php foreach ($forms_all as $f): ?>
                                                <option value="<?= $f['resource_type_id'] ?>"
                                                    <?= (isset($_POST['resourceType']) && $_POST['resourceType'] == $f['resource_type_id']) ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($f['resource_type']); ?><?= ($f['status'] === 'inactive') ? ' (inactive)' : '' ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="error-message text-danger">
                                            <?php if (!empty($err_update_form)) echo $err_update_form_msg; ?>
                                        </div>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Buy Price <strong>Per Unit (₹)</strong></label>
                                        <input type="number" class="form-control" name="buyPoint" id="updateBuy" step=".01" min="0"
                                            value="<?= htmlspecialchars($_POST['buyPoint'] ?? '') ?>">
                                        <div class="error-message text-danger">
                                            <?php if (!empty($err_update_buyPoint)) echo $err_update_buyPoint_msg; ?>
                                        </div>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Sell Price <strong>Per Unit (₹)</strong></label>
                                        <input type="number" class="form-control" name="sellPoint" id="updateSell" step=".01" min="0"
                                            value="<?= htmlspecialchars($_POST['sellPoint'] ?? '') ?>">
                                        <div class="error-message text-danger">
                                            <?php if (!empty($err_update_sellPoint)) echo $err_update_sellPoint_msg; ?>
                                        </div>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Expiry Date</label>
                                    <input type="date" class="form-control" name="expiryDate" id="updateExpiry"
                                        value="<?= htmlspecialchars($_POST['expiryDate'] ?? '') ?>">
                                    <div class="error-message text-danger">
                                        <?php if (!empty($err_update_expiryDate)) echo $err_update_expiryDate_msg; ?>
                                    </div>
                                </div>
                            </div>

                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" name="updatePurchaseEntry" class="btn btn-primary">Save Changes</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Use Stock Modal -->
            <div class="modal" id="useStockModal" tabindex="-1" aria-labelledby="useStockModalLabel" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="post" id="useStockForm">
                            <div class="modal-header">
                                <h5 class="modal-title">Record Stock Usage</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            
                            <div class="modal-body">
                                <input type="hidden" name="purchaseId" id="usePurchaseId">
                                
                                <div class="mb-3">
                                    <label class="form-label">Medication</label>
                                    <input type="text" class="form-control" id="useMedicationName" readonly>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Available Quantity</label>
                                    <input type="text" class="form-control" id="useAvailableQty" readonly>
                                </div>

                                <div class="mb-3">
                                    <label for="quantityUsed" class="form-label">Quantity to Use <span class="text-danger">*</span></label>
                                    <input type="number" class="form-control" name="quantityUsed" id="quantityUsed" min="1" required>
                                </div>

                                <input type="hidden" name="usageReason" value="dispensed">
                            </div>

                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" name="recordUsage" id="recordUsageBtn" class="btn btn-warning" disabled>Record Usage</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Mark as Expired Modal -->
            <div class="modal" id="markExpiredModal" tabindex="-1" aria-labelledby="markExpiredModalLabel" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="post" id="markExpiredForm">
                            <div class="modal-header bg-danger text-white">
                                <h5 class="modal-title">Mark as Expired</h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                            </div>
                            
                            <div class="modal-body">
                                <input type="hidden" name="purchaseId" id="expiredPurchaseId">
                                
                                <p class="mb-2"><strong>Medication:</strong><br><span id="expiredMedicationName"></span></p>
                                <p class="mb-3"><strong>Quantity to expire:</strong><br><span id="expiredAvailableQty"></span> units</p>
                                
                            </div>

                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" name="markAsExpired" class="btn btn-danger">Confirm Expire</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Add Resource Modal -->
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

            <!-- Add Medicine Form Modal -->
            <div class="modal fade saveModal" id="addFormModal" tabindex="-1">
                <div class="modal-dialog modal-md">
                    <div class="modal-content">
                        <form method="post">
                            <div class="modal-header">
                                <h5 class="modal-title">Manage Medicine Forms</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <div class="mb-3">
                                    <label for="formName" class="form-label">
                                        <span class="material-icons-sharp" style="color: #28a745; font-size: 1.2rem; vertical-align: middle;">add_circle</span>
                                        <strong>Add New Medicine Form</strong>
                                        <small class="text-muted d-block">Enter form type to add (e.g., Tablet, Syrup)</small>
                                    </label>
                                    <input type="text" class="form-control" id="formName" name="formName">
                                </div>
                                <h6 class="mt-3">Existing Forms</h6>
                                <table class="table table-sm">
                                    <tbody>
                                        <?php foreach ($forms as $form): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($form['resource_type']); ?></td>
                                                <td class="text-end">
                                                    <button type="button" 
                                                            class="btn btn-sm btn-danger" 
                                                            onclick="confirmDeleteForm(<?= $form['resource_type_id']; ?>, '<?= htmlspecialchars($form['resource_type'], ENT_QUOTES); ?>')">
                                                        Deactivate
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" name="saveForm" class="btn btn-success">Add Form</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Add Supplier Modal -->
            <div class="modal fade saveModal" id="addSupplierModal" tabindex="-1">
                <div class="modal-dialog modal-md">
                    <div class="modal-content">
                        <form method="post">
                            <div class="modal-header">
                                <h5 class="modal-title">Manage Suppliers</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <div class="mb-3">
                                    <label for="supplierName" class="form-label">
                                        <span class="material-icons-sharp" style="color: #28a745; font-size: 1.2rem; vertical-align: middle;">add_circle</span>
                                        <strong>Add New Supplier</strong>
                                        <small class="text-muted d-block">Enter supplier name to add</small>
                                    </label>
                                    <input type="text" class="form-control" id="supplierName" name="supplierName">
                                </div>
                                <h6 class="mt-3">Existing Suppliers</h6>
                                <table class="table table-sm align-middle">
                                    <tbody>
                                        <?php foreach ($suppliers as $sup): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($sup['supplier_name']); ?></td>
                                                <td class="text-end">
                                                    <button type="button" 
                                                            class="btn btn-sm btn-danger" 
                                                            onclick="confirmDeleteSupplier(<?= $sup['id']; ?>, '<?= htmlspecialchars($sup['supplier_name'], ENT_QUOTES); ?>')">
                                                        Deactivate
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" name="saveSupplier" class="btn btn-success">Add Supplier</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </main>
    </div>

<script>
    function toggleSettings(icon) {
        const card = icon.closest('.status-card');
        const settings = card.querySelector('.threshold-settings');
        if (!settings) return;

        document.querySelectorAll('.status-card.expanded').forEach(el => {
            if (el !== card) {
                el.classList.remove('expanded');
                const otherSettings = el.querySelector('.threshold-settings');
                if (otherSettings) otherSettings.classList.remove('open');
            }
        });

        card.classList.toggle('expanded');
        settings.classList.toggle('open');
    }
</script>


<!-- Keep Add Purchase modal open on validation errors -->
<?php if ($displayModal) : ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const addModalElement = document.getElementById('addPurchaseModal');
        const addModal = new bootstrap.Modal(addModalElement, {
            backdrop: 'static',
            keyboard: true
        });
        
        addModal.show();
        
        // Restore form values from PHP
        <?php if (isset($resourceName)): ?>
            document.getElementById('resourceName').value = <?= json_encode($resourceName) ?>;
        <?php endif; ?>
        
        <?php if (isset($quantity)): ?>
            document.getElementById('quantity').value = <?= json_encode($quantity) ?>;
        <?php endif; ?>
        
        <?php if (isset($buyPoint)): ?>
            document.getElementById('buyPoint').value = <?= json_encode($buyPoint) ?>;
        <?php endif; ?>
        
        <?php if (isset($sellPoint)): ?>
            document.getElementById('sellPoint').value = <?= json_encode($sellPoint) ?>;
        <?php endif; ?>
        
        <?php if (isset($supplier)): ?>
            document.getElementById('supplier').value = <?= json_encode($supplier) ?>;
        <?php endif; ?>
              
        <?php if (isset($expiryDate)): ?>
            document.getElementById('expiryDate').value = <?= json_encode($expiryDate) ?>;
        <?php endif; ?>
    });
</script>
<?php endif; ?>

<!-- Keep Update Purchase modal open on validation errors -->
<!-- Keep Update Purchase modal open on validation errors -->
<?php if ($displayUpdateModal) : ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const updateModalElement = document.getElementById('updatePurchaseModal');
        const updateModal = new bootstrap.Modal(updateModalElement, {
            backdrop: 'static',
            keyboard: true
        });
        
        updateModal.show();
    });
</script>
<?php endif; ?>

<!-- Load data into update modal -->
<script>
    const updateModal = document.getElementById('updatePurchaseModal');
    updateModal.addEventListener('show.bs.modal', function (event) {
        <?php if (!$displayUpdateModal): ?>
        // Only populate fields if NOT showing validation errors
        const button = event.relatedTarget;
        
        // Set all field values from button data attributes
        document.getElementById('updatePurchaseId').value = button.getAttribute('data-id');
        document.getElementById('updateResourceName').value = button.getAttribute('data-name');
        document.getElementById('updateQuantity').value = button.getAttribute('data-quantity');
        document.getElementById('updateBuy').value = button.getAttribute('data-buy');
        document.getElementById('updateSell').value = button.getAttribute('data-sell');
        document.getElementById('updateSupplier').value = button.getAttribute('data-supplier');
        document.getElementById('updateResourceType').value = button.getAttribute('data-form-id');
        document.getElementById('updateExpiry').value = button.getAttribute('data-expiry');
        <?php endif; ?>
    });
</script>

<!-- Load data into use stock modal -->
<script>
    const useStockModal = document.getElementById('useStockModal');
    useStockModal.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        document.getElementById('usePurchaseId').value = button.getAttribute('data-purchase-id');
        document.getElementById('useMedicationName').value = button.getAttribute('data-name');
        document.getElementById('useAvailableQty').value = button.getAttribute('data-available');
        document.getElementById('quantityUsed').max = button.getAttribute('data-available');
    });
</script>

<!-- Load data into Mark as Expired modal -->
<script>
    const markExpiredModal = document.getElementById('markExpiredModal');
    if (markExpiredModal) {
        markExpiredModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            document.getElementById('expiredPurchaseId').value = button.getAttribute('data-purchase-id');
            document.getElementById('expiredMedicationName').textContent = button.getAttribute('data-name');
            document.getElementById('expiredAvailableQty').textContent = button.getAttribute('data-available');
        });
    }
</script>

<!-- Enable/disable Mark as Expired button based on quantity input -->
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const quantityExpiredInput = document.getElementById('quantityExpired');
        const markExpiredBtn = document.getElementById('markExpiredBtn');
        
        if (quantityExpiredInput && markExpiredBtn) {
            // Validate quantity input
            function validateQuantityExpired() {
                const quantity = parseInt(quantityExpiredInput.value);
                const maxQuantity = parseInt(quantityExpiredInput.max);
                
                if (quantity > 0 && quantity <= maxQuantity) {
                    markExpiredBtn.disabled = false;
                    markExpiredBtn.style.opacity = '1';
                    markExpiredBtn.style.cursor = 'pointer';
                } else {
                    markExpiredBtn.disabled = true;
                    markExpiredBtn.style.opacity = '0.5';
                    markExpiredBtn.style.cursor = 'not-allowed';
                }
            }
            
            // Listen for input changes
            quantityExpiredInput.addEventListener('input', validateQuantityExpired);
            quantityExpiredInput.addEventListener('change', validateQuantityExpired);
        }
        
        // Reset button when modal closes
        document.getElementById('markExpiredModal')?.addEventListener('hidden.bs.modal', function() {
            if (markExpiredBtn) {
                markExpiredBtn.disabled = true;
                markExpiredBtn.style.opacity = '0.5';
                markExpiredBtn.style.cursor = 'not-allowed';
            }
            if (quantityExpiredInput) {
                quantityExpiredInput.value = '';
            }
        });
    });
</script>

<!-- Collapsible row logic -->
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const mainRows = document.querySelectorAll('.main-row');
        mainRows.forEach(row => {
            row.addEventListener('click', () => {
                let next = row.nextElementSibling;
                while (next && next.classList.contains('sub-row')) {
                    next.style.display = (next.style.display === 'table-row') ? 'none' : 'table-row';
                    next = next.nextElementSibling;
                }
            });
        });
    });
</script>

<!-- Filtering -->
<script>
    function applyFilters() {
        const searchValue = document.getElementById('medicationSearch').value.toUpperCase();
        const statusValue = document.getElementById('statusFilter').value;
        const mainRows = document.querySelectorAll('table tbody tr.main-row');

        mainRows.forEach(mainRow => {
            const nameText = mainRow.cells[0].textContent.toUpperCase();
            const statusText = mainRow.cells[7].textContent.trim();
            const nameMatch = nameText.includes(searchValue);
            const statusMatch = (statusValue === 'all') || statusText.includes(statusValue);

            if (nameMatch && statusMatch) {
                mainRow.style.display = '';
                let next = mainRow.nextElementSibling;
                while (next && next.classList.contains('sub-row')) {
                    next.style.display = 'none';
                    next = next.nextElementSibling;
                }
            } else {
                mainRow.style.display = 'none';
                let next = mainRow.nextElementSibling;
                while (next && next.classList.contains('sub-row')) {
                    next.style.display = 'none';
                    next = next.nextElementSibling;
                }
            }
        });
    }
</script>

<!-- Delete confirmation -->
<script>
    function confirmDeleteResource(resourceId, resourceName) {
        if (confirm(`Are you sure you want to deactivate "${resourceName}"?\n\nThis medication can no longer be linked to new entries but historical data will be preserved.`)) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `<input type="hidden" name="deleteResource" value="${resourceId}">`;
            document.body.appendChild(form);
            form.submit();
        }
    }

    // For Forms (Medicine Forms)
    function confirmDeleteForm(formId, formName) {
        if (confirm(`Are you sure you want to deactivate "${formName}"?\n\nThis medicine form can no longer be linked to new entries but historical data will be preserved.`)) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `<input type="hidden" name="deleteForm" value="${formId}">`;
            document.body.appendChild(form);
            form.submit();
        }
    }

    // For Suppliers
    function confirmDeleteSupplier(supplierId, supplierName) {
        if (confirm(`Are you sure you want to deactivate "${supplierName}"?\n\nThis supplier can no longer be linked to new entries but historical data will be preserved.`)) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `<input type="hidden" name="deleteSupplier" value="${supplierId}">`;
            document.body.appendChild(form);
            form.submit();
        }
    }
</script>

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

        clickedButton.disabled = true;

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
                    <span class="med-badge tracked">
                        <i class="bi bi-exclamation-triangle-fill" style="font-size: 11px;"></i> Tracked
                    </span>`;
                clickedButton.textContent = 'Disable tracking';
                clickedButton.setAttribute('onclick', `toggleTracking(${resourceId}, 1)`);
            } else {
                badgeCell.innerHTML = `
                    <span class="med-badge untracked">
                        <i class="bi bi-dash-circle" style="font-size: 11px;"></i> Not tracked
                    </span>`;
                clickedButton.textContent = 'Enable tracking';
                clickedButton.setAttribute('onclick', `toggleTracking(${resourceId}, 0)`);
            }
            clickedButton.disabled = false;
        })
        .catch(error => {
            console.error('Error:', error);
            clickedButton.disabled = false;
            alert('An error occurred while updating tracking status. Please try again.');
        });
    }
</script>

<!-- Prevent Enter key from submitting forms in modals -->
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const modalForms = document.querySelectorAll('.modal form');
        modalForms.forEach(form => {
            form.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA') {
                    e.preventDefault();
                    return false;
                }
            });
        });
    });
</script>

<!-- Suppliers/Med Forms/Medications Button Disabling -->
<script>
    document.addEventListener('DOMContentLoaded', function() {
    // ==================== SUPPLIER INPUT VALIDATION ====================
    const supplierInput = document.getElementById('supplierName');
    const saveSupplierBtn = document.querySelector('button[name="saveSupplier"]');
    
    if (supplierInput && saveSupplierBtn) {
        // Disable button initially
        saveSupplierBtn.disabled = true;
        saveSupplierBtn.style.opacity = '0.5';
        saveSupplierBtn.style.cursor = 'not-allowed';
        
        // Enable/disable based on input
        supplierInput.addEventListener('input', function() {
            if (this.value.trim().length > 0) {
                saveSupplierBtn.disabled = false;
                saveSupplierBtn.style.opacity = '1';
                saveSupplierBtn.style.cursor = 'pointer';
            } else {
                saveSupplierBtn.disabled = true;
                saveSupplierBtn.style.opacity = '0.5';
                saveSupplierBtn.style.cursor = 'not-allowed';
            }
        });
    }
    
    // Reset validation on modal close
    document.getElementById('addSupplierModal')?.addEventListener('hidden.bs.modal', function() {
        if (supplierInput) supplierInput.value = '';
        if (saveSupplierBtn) {
            saveSupplierBtn.disabled = true;
            saveSupplierBtn.style.opacity = '0.5';
            saveSupplierBtn.style.cursor = 'not-allowed';
        }
    });
    
    // ==================== MEDICINE FORM INPUT VALIDATION ====================
    const formInput = document.getElementById('formName');
    const saveFormBtn = document.querySelector('button[name="saveForm"]');
    
    if (formInput && saveFormBtn) {
        // Disable button initially
        saveFormBtn.disabled = true;
        saveFormBtn.style.opacity = '0.5';
        saveFormBtn.style.cursor = 'not-allowed';
        
        // Enable/disable based on input
        formInput.addEventListener('input', function() {
            if (this.value.trim().length > 0) {
                saveFormBtn.disabled = false;
                saveFormBtn.style.opacity = '1';
                saveFormBtn.style.cursor = 'pointer';
            } else {
                saveFormBtn.disabled = true;
                saveFormBtn.style.opacity = '0.5';
                saveFormBtn.style.cursor = 'not-allowed';
            }
        });
    }
    
    // Reset validation on modal close
    document.getElementById('addFormModal')?.addEventListener('hidden.bs.modal', function() {
        if (formInput) formInput.value = '';
        if (saveFormBtn) {
            saveFormBtn.disabled = true;
            saveFormBtn.style.opacity = '0.5';
            saveFormBtn.style.cursor = 'not-allowed';
        }
    });
    
    // ==================== MEDICATION INPUT VALIDATION ====================
    const medicationInput = document.getElementById('medication');
    const saveMedicationBtn = document.querySelector('button[name="saveResources"]');
    
    if (medicationInput && saveMedicationBtn) {
        // Disable button initially
        saveMedicationBtn.disabled = true;
        saveMedicationBtn.style.opacity = '0.5';
        saveMedicationBtn.style.cursor = 'not-allowed';
        
        // Enable/disable based on input
        medicationInput.addEventListener('input', function() {
            if (this.value.trim().length > 0) {
                saveMedicationBtn.disabled = false;
                saveMedicationBtn.style.opacity = '1';
                saveMedicationBtn.style.cursor = 'pointer';
            } else {
                saveMedicationBtn.disabled = true;
                saveMedicationBtn.style.opacity = '0.5';
                saveMedicationBtn.style.cursor = 'not-allowed';
            }
        });
    }
    
    // Reset validation on modal close
    document.getElementById('addResourceModal')?.addEventListener('hidden.bs.modal', function() {
        if (medicationInput) medicationInput.value = '';
        if (saveMedicationBtn) {
            saveMedicationBtn.disabled = true;
            saveMedicationBtn.style.opacity = '0.5';
            saveMedicationBtn.style.cursor = 'not-allowed';
        }
    });

    // Reset Add Purchase Modal after successful submission -->
    <?php if (isset($successMessage) && !$displayModal && !$displayUpdateModal && strpos($successMessage, 'added successfully') !== false): ?>
        document.addEventListener('DOMContentLoaded', function() {
            // Reset the add purchase form
            const addPurchaseForm = document.getElementById('addPurchaseForm');
            if (addPurchaseForm) {
                addPurchaseForm.reset();
            }
        });
    <?php endif; ?>
    
    // ==================== ADD INVENTORY ENTRY VALIDATION ====================
    const addForm = document.getElementById('addPurchaseForm');
    const addBtn = document.querySelector('button[name="addPurchaseEntry"]');
    
    // Get all required fields for update form
    const updateFields = {
        purchaseId: document.getElementById('updatePurchaseId'),
        resourceName: document.getElementById('updateResourceName'),
        quantity: document.getElementById('updateQuantity'),
        buyPoint: document.getElementById('updateBuy'),
        sellPoint: document.getElementById('updateSell'),
        supplier: document.getElementById('updateSupplier'),
        resourceType: document.getElementById('updateResourceType'),
        expiryDate: document.getElementById('updateExpiry')
    };
    
    function validateUpdateForm() {
        if (!updateBtn) return;
        
        // Check if all fields have values
        const allFilled = 
            updateFields.purchaseId?.value.trim() !== '' &&
            updateFields.resourceName?.value.trim() !== '' &&
            updateFields.quantity?.value.trim() !== '' &&
            updateFields.buyPoint?.value.trim() !== '' &&
            updateFields.sellPoint?.value.trim() !== '' &&
            updateFields.supplier?.value.trim() !== '' &&
            updateFields.resourceType?.value.trim() !== '' &&
            updateFields.expiryDate?.value.trim() !== '';
        
        if (allFilled) {
            updateBtn.disabled = false;
            updateBtn.style.opacity = '1';
            updateBtn.style.cursor = 'pointer';
        } else {
            updateBtn.disabled = true;
            updateBtn.style.opacity = '0.5';
            updateBtn.style.cursor = 'not-allowed';
        }
    }
    
    // Add event listeners to all update form fields
    Object.values(updateFields).forEach(field => {
        if (field) {
            field.addEventListener('input', validateUpdateForm);
            field.addEventListener('change', validateUpdateForm);
        }
    });
    
    // Initial validation on modal open
    document.getElementById('updatePurchaseModal')?.addEventListener('shown.bs.modal', function() {
        validateUpdateForm();
    });
    
    // Reset on modal close
    document.getElementById('updatePurchaseModal')?.addEventListener('hidden.bs.modal', function() {
        if (updateBtn) {
            updateBtn.disabled = true;
            updateBtn.style.opacity = '0.5';
            updateBtn.style.cursor = 'not-allowed';
        }
    });
});
</script>


<!-- Enable/disable Record Usage button based on quantity input -->
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const quantityUsedInput = document.getElementById('quantityUsed');
        const recordUsageBtn = document.getElementById('recordUsageBtn');
        const useStockForm = document.getElementById('useStockForm');
        
        if (quantityUsedInput && recordUsageBtn) {
            // Validate quantity input
            function validateQuantityUsed() {
                const quantity = parseInt(quantityUsedInput.value);
                const maxQuantity = parseInt(quantityUsedInput.max);
                
                if (quantity > 0 && quantity <= maxQuantity) {
                    recordUsageBtn.disabled = false;
                    recordUsageBtn.style.opacity = '1';
                    recordUsageBtn.style.cursor = 'pointer';
                } else {
                    recordUsageBtn.disabled = true;
                    recordUsageBtn.style.opacity = '0.5';
                    recordUsageBtn.style.cursor = 'not-allowed';
                }
            }
            
            // Listen for input changes
            quantityUsedInput.addEventListener('input', validateQuantityUsed);
            quantityUsedInput.addEventListener('change', validateQuantityUsed);
        }
        
        // Reset button when modal closes
        document.getElementById('useStockModal')?.addEventListener('hidden.bs.modal', function() {
            if (recordUsageBtn) {
                recordUsageBtn.disabled = true;
                recordUsageBtn.style.opacity = '0.5';
                recordUsageBtn.style.cursor = 'not-allowed';
            }
            if (quantityUsedInput) {
                quantityUsedInput.value = '';
            }
        });
    });
</script>
<?php include __DIR__ . "/../password_popup.php"; ?>
<?php include '../layout/footer.php'; ?>