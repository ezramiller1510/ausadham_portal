




// ----------------helper functions -----------------------

function formatDate(dateStr) {
    return new Date(dateStr).toLocaleDateString("en-US", {
        year: "numeric",
        month: "long",
        day: "numeric"
    });
}

function capitalize(str) {
    return str.charAt(0).toUpperCase() + str.slice(1);
}
// -------------------^^^^^^^^helper functions^^^^^^^^----------------------


// these are all the tp history functions---------------------

function renderTimeline(plans) {

    const $container = $("#planTimeline");
    $container.empty();



    plans.forEach((plan, index) => {

        const $card = createPlanCard(plan, index, plans.length);
        $container.append($card);

        if (index !== plans.length - 1) {
            $container.append("<hr>");
        }
    });

    if (Object.keys(plans).length <= 0){
        console.log("nolength")
        $container.append("<p class='text-center'>No history of plan being applied </p>")
    }else{
        console.log('length')
    }
}

function createPlanCard(plan, index, totalPlans) {

    const percent = Math.round((plan.prescribed_appointments_amt / plan.prescribed_appointments_amt) * 100);
    const collapseId = "snapshot-" + index;

    const $card = $("<div>", {
        class: "card border-start shadow-sm w-75 mb-3"
    });

    $card.append(createHeader(plan, index, totalPlans));
    $card.append(treatmentPlanHistoryBody(plan, percent, collapseId));

    return $card;
}

function createHeader(plan, index, totalPlans) {

    const $header = $("<div>", {
        class: "card-header bg-light d-flex justify-content-between align-items-center"
    });

    $("<span>", {
        class: "fw-semibold",
        text: formatDate(plan.date)
    }).appendTo($header);

    let badgeText = "Previous";
    let badgeClass = "text-bg-secondary";

    if (plan.is_latest) {
        badgeText = "Latest";
        badgeClass = "text-bg-primary";
    } else if (index === totalPlans - 1) {
        badgeText = "Initial Plan";
        badgeClass = "text-bg-dark";
    }

    if (badgeText !== "Previous") {
        $("<span>", {
            class: "badge " + badgeClass,
            text: badgeText
        }).appendTo($header);
    }

    return $header;
}

function treatmentPlanHistoryBody(plan, percent, collapseId) {

    const $body = $("<div>", { class: "card-body" });

    // Plan name
    $body.append(`
        <p class="text-muted small mb-2">
            <span class="fw-semibold text-body">Plan Name:</span> ${plan.treatment_plan_name}
        </p>
    `);

    // Treatment
    $body.append(`
        <p class="text-muted small mb-2">
            <span class="fw-semibold text-body">Treatment:</span> ${plan.treatment_name}
        </p>
    `);


    const $row = $("<div>", { class: "row g-2" });

    // Days Column
    const $daysCol = $("<div>", { class: "col-md-5" }).append(`
        <p class="text-uppercase text-muted fw-semibold small mb-1">Total Appointments</p>
        <p class="fw-semibold mb-1">
            <span class="text-muted fw-normal">${plan.prescribed_appointments_amt}</span>
        </p>
        <div class="progress">
            <div class="progress-bar bg-primary"
                 role="progressbar"
                 style="width: ${percent}%">
            </div>
        </div>
    `);

    // Medications Column
    const $medCol = $("<div>", { class: "col-md-7" });
    $medCol.append(`
        <p class="text-uppercase text-muted fw-semibold small mb-2">Medications</p>
    `);
    $medCol.append(createMedications(plan.medications));

    $row.append($daysCol, $medCol);
    $body.append($row);

    if (plan.changes && plan.changes.length) {
        $body.append(createChanges(plan.changes, collapseId));
    }

    return $body;
}

function createMedications(meds) {
    
    if (!meds || Object.keys(meds).length === 0) {
        return $("<p>", {
            class: "small text-muted",
            text: "None"
        });
    }

    const $ul = $("<ul>", {
        class: "list-group list-group-flush"
    });


    Object.keys(meds).forEach((key) =>{
        med = meds[key]
        const $li = $("<li>", {
            class: "list-group-item d-flex justify-content-between align-items-center px-0 py-1"
        });
        $("<span>", {
            class: "small",
            text: med.name
        }).appendTo($li);

        $("<span>", {
            class: "badge text-bg-secondary rounded-pill",
            text: med.dose
        }).appendTo($li);

        $ul.append($li);

    })


    return $ul;
}

function createChanges(changes, collapseId) {

    const $wrapper = $("<div>");

    const $toggle = $("<a>", {
        class: "small text-muted text-decoration-none",
        "data-bs-toggle": "collapse",
        href: "#" + collapseId,
        text: "View plan changes ▾"
    });

    const $collapse = $("<div>", {
        class: "collapse mt-2",
        id: collapseId
    });

    $collapse.append(`
        <p class="text-uppercase text-muted fw-semibold small mb-2">Changes Applied</p>
    `);

    const $ul = $("<ul>", {
        class: "list-group list-group-flush mb-3"
    });

    changes.forEach(change => {
        $ul.append(createChangeItem(change));
    });

    $collapse.append($ul);
    $wrapper.append($toggle, $collapse);

    return $wrapper;
}

function formatChange(change, type) {
    let realField = change.field.split('.').pop();
    let fullPathChange = change.field.split('.').join(" ");
    let cleanedField = fullPathChange.split("_").join(" ");
 

    // rather than check for medication see if new_value is an object or not
    
    if (type == "added"){

        if (typeof change.new_value === 'string' || Number.isInteger(change.new_value)) {
            return `<strong>${cleanedField}</strong>: ${change.new_value}`

        }else{
            return `<strong>${change.new_value.name}</strong>: ${change.new_value.dose}`;
        }


    } else if(type == "removed"){
        if (typeof change.new_value === 'string' || Number.isInteger(change.new_value)) {
            return `<strong>${cleanedField}:</strong>`

        }else{
            return `<strong>${change.old_value.name}</strong>`;
        }


    } else if (type == "changed"){

        if (typeof change.new_value === 'string' || Number.isInteger(change.new_value)) {
            console.log(realField,change.old_value,change.new_value)
            return `<strong>${cleanedField}:</strong> ${change.old_value} → ${change.new_value}`;

        }else{
            // this is for the medications
            return `<strong>${change.old_value.name}:</strong> ${change.old_value.name + " " + change.old_value.dosage} → ${change.new_value.name + " " + change.new_value.dosage}`;
        }
    }
}

function createChangeItem(change) {

    let badgeClass = "";
    let text = "";

    if (change.type === "changed") {
        badgeClass = "text-bg-warning";
        text = formatChange(change,change.type)
    }

    if (change.type === "added") {
        badgeClass = "text-bg-success";
        text = formatChange(change,change.type)
    }

    if (change.type === "removed") {
        badgeClass = "text-bg-danger";
        text = formatChange(change, change.type)
    }

    const $li = $("<li>", {
        class: "list-group-item px-0 py-1 d-flex align-items-center gap-2"
    });

    $("<span>", {
        class: "badge " + badgeClass,
        text: capitalize(change.type)
    }).appendTo($li);

    $("<span>", {
        class: "small",
        html: text
    }).appendTo($li);

    return $li;
}


function fetchPlanHistory(treatment_plan_id){

    
    // testing treatment_plan_id = 41
    $.ajax({
        type: "POST",
        url: `${BASE_URL}/src/ajax/fetchTPHistories.php`,
        data: {treatment_plan_id: treatment_plan_id}, // turns form fields into query string
        dataType: 'json',
        success: function(response) {
            console.log(response);
            renderTimeline(response);

            // get data
        },
        error: function(xhr, status, error) {
            console.log($(this));
            console.error('AJAX error:', error);
            console.error(xhr)
            console.error(status)
        }
    });

}

// -----------------------------------------------

// --------------------this is all editing the treatment_plan----------------------------
function pullTreatmentPlanData(treatmentPlanId){
    console.log("pull treatment plan data")
    $.ajax({
        type: "POST",
        url: `${BASE_URL}/src/ajax/pullTreatmentPlanInfo.php`,
        data: {treatment_plan_id: treatmentPlanId}, // turns form fields into query string
        dataType: 'json',
        success: function(response) {
            console.log(response)


            // fills in the treatment part with associated medications

            // treatment_plan has the amount of appointmetns, and the pricing
            let tpInfo = response["treatment_plan"][0]

            if (tpInfo && Object.keys(tpInfo).length > 0){
                // let appointmentId = $("#appointmentId").val();
                $("#ppAppointment").val(tpInfo.treatment_price);
                $("#prescribedDays").val(tpInfo.prescribed_appointments_amt);
                $("#treatmentPlanId").val(tpInfo.treatment_plan_id);
                $("#treatmentPlanName").val(tpInfo.treatment_plan_name);
                treatmentId = tpInfo.treatment_id
                
                // let userId = $("#userId").val();
                updateTreatmentName(tpInfo.treatment_name)

                response["tp_associated_resources"].forEach((value,key) => {
                        //fills in info on medication, if there is a takehome medicine, a quantity value will be assigned here too  
                    treatmentAssociatedMedications[value.resource_name] = {"treatment_quantity":value.quantity,"resource_id":value.resource_id}
                    updateAssociations()

                });

                // hide the medication table
                $("#prescriptionMedsDisplay").hide()


                // set up event that doesn't let the doctor set the treatment_plan day 
                // amount less than the amount the plan has been used
                $("#prescribedDays").on("change", function () {
                    let prescribeVal = $(this).val();

                    // Convert to number safely
                    prescribeVal = prescribeVal ? parseInt(prescribeVal, 10) : 0;

                    let minVal = tpInfo.subtractedAmt ?? 0; // handles null/undefined

                    if (isNaN(prescribeVal) || prescribeVal < minVal) {
                        $(this).val(minVal);
                        alert("Can't be set to less than " + minVal + " Days")
                    }
                });

            }

        },
        error: function(xhr, status, error) {
            console.log($(this));
            console.error('AJAX error:', error);
            console.error(xhr)
            console.error(status)
        }
    })
}




// -------------------- these are all the treatment plans the patient normally sees
// i may just want to populate with normal php cause active filter will pull plans normally, however
// it might be weird to split it up like that.


//  i need to make it create a card similar to treatment plan component