<?php 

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
    bindParamsFromArray($stmt, $typeString, $parameter);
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




// something is wrong in comaring medication keys

function comparePlans($old, $new, &$changes, $path = ''){

    if (!isset($changes)) {
        $changes = [];
    }
    // Check old keys (detect removed or changed)
    foreach ($old as $key => $oldValue) {
        if ($key == "changes" || $key == "date" || $key == "history_id"){
            continue;
        }

        $currentPath = $path === '' ? $key : $path . '.' . $key;
        // Removed
        if (!array_key_exists($key, $new)) {
            $changes[] = [
                'type' => 'removed',
                'field' => $currentPath,
                'old_value' => $oldValue,
                'new_value' => null
            ];
            continue;
        }

        $newValue = $new[$key];

        // If both are arrays → recurse
        if (is_array($oldValue) && is_array($newValue)) {
            // $oldNew[] = [$oldValue,$newValue];
            comparePlans($oldValue, $newValue, $changes, $currentPath);
            
        }
        else {
            // Changed
            if ($oldValue != $newValue) {
                $changes[] = [
                    'type' => 'changed',
                    'field' => $currentPath,
                    'old_value' => $oldValue,
                    'new_value' => $newValue
                ];
            }
        }
    }

    // Check new keys (detect added)
    foreach ($new as $key => $newValue) {
        if ($key == "changes" || $key == "date" || $key == "history_id"){
            continue;
        }
        if (!array_key_exists($key, $old)) {

            $currentPath = $path === '' ? $key : $path . '.' . $key;

            $changes[] = [
                'type' => 'added',
                'field' => $currentPath,
                'old_value' => null,
                'new_value' => $newValue
            ];
        }
    }

    return $changes;
}

function restructureData($data){
    // go through all of the entries, and put the medications together as well as add the changes,
    // store the last arrayinformation

       $structured = [];

        foreach ($data as $row) {


            $planId = $row['history_id'];

            // If plan not seen yet, create base structure
            if (!isset($structured[$planId])) {

                $structured[$planId] = [
                    "history_id" => $row["history_id"],
                    "treatment_plan_id" => $row["treatment_plan_id"],
                    "treatment_plan_name" => $row['treatment_plan_name'],
                    "treatment_name" => $row['treatment_name'],
                    "prescribed_appointments_amt" => $row['prescribed_appointments_amt'],
                    "medications" => [],
                    "date" => $row["date"]
                ];
            }

            // If medication exists, push into medications array
            if (!empty($row['resource_name'])) {
                $structured[$planId]["medications"][$row['resource_name']] = [
                    "name" => $row['resource_name'],
                    "dose" => $row['quantity']
                ];
            }

            // if any of the medications,prices, prescribed_appointmentsAmounts, quantities are different, included this in arr
            // if none of the objects are different the continue.
            


        }

        // Re-index numerically
        // $structured = array_values($structured);
        return $structured;


}

function filterPlanChanges($planData){
    $filteredPlans = [];
    $prevRow = null;

    // $comparisons = [];
    foreach ($planData as $key => $row) {        // always save inital
        if ($prevRow === null){
            $filteredPlans[] = $row;
            $prevRow = $row;
            continue;
        }

        $changes = [];
        $differences = comparePlans($prevRow,$row,$changes);

        $row["changes"] = $differences;
        $filteredPlans[] = $row;


        // $comparisons[] = [$prevRow["history_id"], $row["history_id"]];
        $prevRow = $row;

    }



    return $filteredPlans;

}


function findMaxDate($plans){
    $minPlan = null;
    $count = 0;
    $savedIndex = null;
    foreach($plans as $plan){
        if (!$minPlan){
            $minPlan = $plan;
            $savedIndex = $count;
            $count += 1;
            continue;
        }
        // $oldDate = strtotime($minPlan["date"]);
        // $newDate = strtotime($plan["date"]);
        if ($minPlan["history_id"] < $plan["history_id"]){
            $minPlan = $plan;
            $savedIndex = $count;
        }
        $count += 1;
    }
    return [$minPlan, $savedIndex];
}

// function organizeDates($planData){
//     $newPlanStructure = [];
//     $planRef = $planData;

//     while (count($planRef) > 0){
//         $arr = findMaxDate($planRef);
//         $newPlanStructure[] = $arr[0];
//         // pop the new value at that index
//         unset($planRef[$arr[1]]);
        
//         $planRef = array_values($planRef);
//     }
//     return $newPlanStructure;

// }

function organizeDates($planData, $isDescend){
    usort($planData, function($a, $b) use ($isDescend) {
        $result = $isDescend
            ? $b["history_id"] <=> $a["history_id"]
            : $a["history_id"] <=> $b["history_id"];

        // Tie-breaker
        if ($result === 0) {
            return strtotime($a["date"]) <=> strtotime($b["date"]);
        }

        return $result;
    });

    return $planData;
}

// only one treatment_plan_id, so i have to sort by history_id

// this will get all the info of an appointment from appointment id, it could also find the user info,
// from the appointment id.
include "../../Connection.php";


header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $conn = new Connection();
    $c = $conn->make_connection();

// trying to see if it is unique from last appointment

    $sql = "SELECT
            t.treatment_name,
            th.history_id,
            th.treatment_plan_id,
            th.appointment_id,
            a.date,
            a.appointment_state,
            th.treatment_plan_name,
            th.prescribed_appointments_amt,
            tarh.resource_id,
            tarh.quantity,
            r.resource_name
        FROM treatment_history th 
        JOIN treatment_plan tp
            ON tp.treatment_plan_id = th.treatment_plan_id
        LEFT JOIN treatments t
            ON t.treatment_id = tp.treatment_id
        JOIN appointments a
            ON a.appointment_id = th.appointment_id
        LEFT JOIN tp_associated_resources_history tarh
            ON tarh.history_id = th.history_id
        LEFT JOIN resources r
            ON tarh.resource_id = r.resource_id
        WHERE th.treatment_plan_id = ? and a.appointment_state = 2
        ORDER BY a.date ASC";

    $results = selectQuery($c,$sql,[$_POST["treatment_plan_id"]],"i");


    $restructuredData = restructureData($results);

    $organizeDates = organizeDates($restructuredData,false);


    $filteredData = filterPlanChanges($organizeDates);

    $newOrg = organizeDates($filteredData,true);

    // sets the top one to latest
    if (!empty($newOrg[0])){
        $newOrg[0]["is_latest"] = true;
    }

    echo json_encode($newOrg);


}
?>

