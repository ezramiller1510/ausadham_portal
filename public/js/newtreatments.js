// // these are what get sent to the server
// let medications = {};

// medName = {quantity="",}
let treatmentAssociatedMedications = {}

// medName+form = {quantity,form,medicineName,takehome_quantity,amountperday,amountofdays}
let prescribedMedications = {}
let treatmentId;
let lastAction;

// html blocks
function associationRow(name,object){
    html = `<tr>
                <td>${name}</td>
                <td><input type="number" data-name="${name}" value=${object.treatment_quantity} class="form-control w-50 association" value="5"></td>
                <td>
                    <div class="d-flex gap-2">
                        <button onclick="removeAssociation('${name}')"class="btn btn-outline-danger btn-sm">Remove</button>
                    </div>
                </td>
            </tr>`
    return html;
}

function premedicationRow(key,object){
    
    html = `<tr value = ${object.resource_id}>
                    <td>${object.resource_name}</td>
                    <td>${object.resource_type}</td>
                    <td><input data-name="${key}" type="number" oninput="this.value = Math.abs(this.value)" min="0" name="amountperday" value="${object.amountperday ?? ''}" class="form-control medication"></td>
                    <td><input data-name="${key}" type="number" oninput="this.value = Math.abs(this.value)" min="0" name="amountofdays" value="${object.amountofdays ?? ''}" class="form-control medication"></td>
                    <td><input data-name="${key}" id="${"takehome"+key}" type="number" oninput="this.value = Math.abs(this.value)" min="0" name="takehome_quantity" value="${object.takehome_quantity ?? ''}" class="form-control medication" ></td>
                    <td>
                        <div class="d-flex gap-2">
                            <button onclick="removePrescription('${key}')" class="btn btn-outline-danger btn-sm ">Remove</button>
                        </div>
                    </td>
                </tr>`
    return html
}



function onTreatmentClick(button){
    $("#addTreatment").toggle();

}

// this will populate the proper data sets and then run update on everything
// also will need to update that specific column in the database, so change my prescription ajax
function pullCurrentPrescriptionData(appointment_id){
// pull from prescription_history
// pull from treatment_plan

    $.ajax({
        type: "POST",

        url: `${BASE_URL}/src/ajax/pullTreatmentPlanInfo.php`,
        
        data: {appointment_id: appointment_id}, // turns form fields into query string
        dataType: 'json',
        success: function(response) {
            // console.log('Server says:', response);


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
            }

            // fills in the prescribed medication part
            response["prescription_history"].forEach((value,key) => {
                // prescribedMedications
                let medkey = addMedication(null,value["resource_name"],value["resource_type"],36,value["resource_id"],value["resource_type_id"])
                prescribedMedications[medkey].takehome_quantity = value.quantity
                prescribedMedications[medkey].amountperday = value.amount_per_day
                prescribedMedications[medkey].amountofdays = value.day_amount

            });
            updatePrescribedMedications()


            // disable all medication add stuff and disable the text input fields 
            // associated with

            // i should just disable everthing with shouldDisable class

            // enable this if you don't want the doctor to edit the appointment info after prescription
            // $(".shouldDisable").find("input, select, textarea, button").prop("disabled", true);
            // $("#verifyPrescriptionBtn").prop("disabled",true)

        },
        error: function(xhr, status, error) {
            console.log($(this));
            console.error('AJAX error:', error);
            console.error(xhr)
            console.error(status)
        }
    })

    // i should disable the prescription medicines forms, but still show the data
    
}



//grab all associated resources from treatments along with med valeus, store med values in medicine table
//store associations inside treatmentAssociation along with quantity values
//

function updateTreatmentName(treatmentName){
    $("#treatmentName").val(treatmentName);
    if($("#treatmentName") != ""){
        $("#treatmentInfoCollapse").collapse('show');
    }
}

function updateAssociations(){
    $("#associatedMedicines tbody").empty();
    //get all the values from treatmentAssociation
    Object.entries(treatmentAssociatedMedications).forEach(([key, value]) => {

        if (value.treatment_quantity != null){
            $("#associatedMedicines tbody").append(associationRow(key, value));
        }

    });

    
}

function updatePrescribedMedications(){
    $("#takehomeMedications tbody").empty();

    //go through all the medications, and the ones tih take
    Object.entries(prescribedMedications).forEach(([key, value]) => {
        if ("takehome_quantity" in value){
            $("#takehomeMedications tbody").append(premedicationRow(key, value));
        }

    });
    // toggle it open if 
        // close if no prescribedmedications
    if (Object.entries(prescribedMedications).length == 0){
        $("#prescriptionCollapse").collapse('hide');
    }else{
        $("#prescriptionCollapse").collapse('show');
    }
}


function removeAssociation(medName){
    delete treatmentAssociatedMedications[medName]
    updateAssociations()
}
function removePrescription(medKey){
    delete prescribedMedications[medKey]
    updatePrescribedMedications()
    // reloads the add medication buttons
    $("#addTreatmentForm").submit();



}


// why is the treatment add buttons auto triggering the submit, while the
// med buttons are not triggering submit?

$("#addTreatmentForm").on("submit", function(event){
    event.preventDefault();
    const button = event.originalEvent?.submitter;
    let formData;

    // if action is a number, than use last action,
    // if not then make that the last action
    if (button){
        const action = button.value;
        let saveSubmit = parseInt(action)
        if(!saveSubmit){
            formData = $(this).serialize() + "&action=" + encodeURIComponent(action);
            lastAction = formData
        }else{
            formData = lastAction
        }

    } else{
        formData = lastAction
    }
    //i only want to save the action of old, if it is treatment or medication button, or user searched for

    $.ajax({
        type: "POST",
        url: `${BASE_URL}/src/ajax/treatmentSearch.php`,

        data: formData, // turns form fields into query string
        dataType: 'json',
        success: function(response) {

            // console.log('Server says:', response);
            let resourceTreatmentContainer = $("#resourceTreatmentTables")
            if (!resourceTreatmentContainer){
                return;
            }
            
            treatmentTabhtml = `<table id="treatmentAddTable" class=" table table-hover align-middle">
                                    <thead class="table-primary">
                                    <tr>
                                        <th scope="col">Treatment</th>
                                        <th scope="col" class="text-center">Action</th>
                                    </tr>
                                    </thead>
                                    <tbody>

                                    </tbody>
                                </table>`
            resourceTabhtml = `<table id="resourceAddTable" class=" table table-hover align-middle">
                                    <thead class="table-primary">
                                    <tr>
                                        <th scope="col">Medicine Name</th>
                                        <th scope="col">Form</th>
                                        <th scope="col">Availible Quantity</th>
                                        <th scope="col" class="text-center">Action</th>
                                    </tr>
                                    </thead>
                                    <tbody>

                                    </tbody>
                                </table>`
            // remove contents
            resourceTreatmentContainer.empty()
            // add the tables only if appropriate
            response.forEach((value,index)=>{
                if(value.treatment_id) {
                    // check to see if table is added, if not than add table
                    if (!$("#treatmentAddTable").length){
                        resourceTreatmentContainer.append(treatmentTabhtml)
                    }
                    let treatmentTabBody = $("#treatmentAddTable").find("tbody")
                    if ($("#treatmentName").val() == value.treatment_name){
                        treatmentTabBody.append(`
                            <tr>
                                <td>${value.treatment_name}</td>
                                <td class="text-center">
                                <button onclick="addTreatment(this,'${value.treatment_name}')" name="treatment" value="${value.treatment_id}" class="treatmentAdd btn btn-sm btn-outline-primary" disabled>Added</button>
                                </td>
                            </tr>
                        `)
                    }else{
                        treatmentTabBody.append(`
                            <tr>
                                <td>${value.treatment_name}</td>
                                <td class="text-center">
                                <button onclick="addTreatment(this,'${value.treatment_name}')" name="treatment" value="${value.treatment_id}" class="treatmentAdd btn btn-sm btn-outline-primary">Add</button>
                                </td>
                            </tr>
                        `)
                    }


                } else{
                    // check to see if table is added, if not than add table
                    if (!$("#resourceAddTable").length) {
                        resourceTreatmentContainer.append(resourceTabhtml)
                    }
                    let resourceTabBody = $("#resourceAddTable").find("tbody")
                    let stockKey = createMedKey(value.resource_name,value.resource_type)
                    let alreadyAdded = prescribedMedications[stockKey]
                    let existingTP_id = $("#treatmentPlanId").val()
                    let AddMedButton = `
                            <button 
                            onclick="addMedication(this,'${value.resource_name}','${value.resource_type}','${value.available_quantity}','${value.resource_id}','${value.resource_type_id}')" 
                            value="${value.resource_id}" 
                            name="resource" 
                            class="treatmentAdd btn btn-sm btn-outline-primary">Add</button>`


                    // if (!existingTP_id){

                    // }

                    if (alreadyAdded){
                        AddMedButton = `
                            <button 
                            onclick="addMedication(this,'${value.resource_name}','${value.resource_type}','${value.available_quantity}','${value.resource_id}','${value.resource_type_id}')" 
                            value="${value.resource_id}" 
                            name="resource" 
                            class="treatmentAdd btn btn-sm btn-outline-primary" disabled>Added</button>`
                    
                    }else if(existingTP_id){
                        AddMedButton = `
                            <button 
                            onclick="addMedication(this,'${value.resource_name}','${value.resource_type}','${value.available_quantity}','${value.resource_id}','${value.resource_type_id}')" 
                            value="${value.resource_id}" 
                            name="resource" 
                            class="treatmentAdd btn btn-sm btn-outline-primary" disabled>Add</button>`
                    }

                    resourceTabBody.append(`
                        <tr>
                            <td>${value.resource_name}</td>
                            <td>${value.resource_type}</td>
                            <td>${value.available_quantity}</td>
                            <td class="text-center">
                            ${AddMedButton}
                            </td>
                        </tr>
                    `)


                }
            })        
        },
        error: function(xhr, status, error) {
            console.log($(this));
            console.error('AJAX error:', error);
            console.error(xhr)
            console.error(status)
        }
    })
});

function addTreatment(btn, treatmentName){
    const identifier = btn.name
    
    let ident = identifier+"ID"
    // something to distinguish treatment and id
    formData = {[ident]:btn.value}
    treatmentId = btn.value;
    updateTreatmentName(treatmentName)

    $.ajax({
        type: "POST",
        url: `${BASE_URL}/src/ajax/treatmentAdd.php`,
        data: formData, // turns form fields into query string
        dataType: 'json',
        success: function(response) {
            console.log(response)
            // this gets associated resources, i should convert the resources from arrays to resourcename = {}
            //if response is greater than 0 and treatment id exists then treatment selected
                // remove existing treatment_quantities values from medication
            for (const key in treatmentAssociatedMedications) {
                delete treatmentAssociatedMedications[key]
            }

            for (const [key, value] of Object.entries(response)) {
                //fills in info on medication, if there is a takehome medicine, a quantity value will be assigned here too  
                treatmentAssociatedMedications[value.resource_name] = {"treatment_quantity":value.default_dosage,"resource_id":value.resource_id}
            }
            updateAssociations()

        
        },
        error: function(xhr, status, error) {
            console.log($(this));
            console.error('AJAX error:', error);
            console.error(xhr)
            console.error(status)
        }
    });
}

function createMedKey(name,type){
    let medicineKey = name+type
    medicineKey = medicineKey.replace(/ /g, '_');
    return medicineKey


}



function addMedication(btn,name,type,quantity,id,resource_type_id){

    let medicineKey = createMedKey(name,type)
    prescribedMedications[medicineKey] = {"takehome_quantity":null,"resource_name":name, "resource_type":type, "available_quantity":quantity, "resource_id":id, "resource_type_id":resource_type_id}
    updatePrescribedMedications()
    // $("#addTreatmentForm").submit();

    return medicineKey
}



// handles the search filter stuff
$("#medSearch").on("input", function () { 
    let value = $(this).val().toLowerCase(); 
    
    $("#medList .dropdown-item").each(function () { 
        $(this).toggle($(this).text().toLowerCase().includes(value)); 
    }); 
}); 

$("#medList").on("click", ".dropdown-item", function () { 
    let text = $(this).text().trim(); $("#medSearch").val(text);  
    $(".dropdown-toggle").dropdown("hide"); 
});


function isValidSearch(arr, userSearchValue){
    let isValid = null
    arr.each(function(index, liElement) {
        // 1. Get the Text
        const text = $(liElement).text(); 
        const value = $(liElement).data('value'); 
        if (text == userSearchValue){
            isValid = value//add data to medications and associatiions, else warn user that they entered infomration wrong
        }

        // console.log(`Index: ${index}, Text: ${text}, Value: ${value}, userSearchValue ${userSearchValue}`);
    });
    return isValid
}

//verification on adding an associated medication
$("#addAssociatedMedForm").on("submit", function(event){
    console.log("submit")
    event.preventDefault()
    //check to see if medicine name matches one of the option values
    let userSearchValue = $("#medSearch").val()
    let medId = isValidSearch($("#medList li"),userSearchValue)
    let customAssocAmt = $("#customAssocAmt").val()
    if(medId && customAssocAmt > 0){
                                                                                    //and other values
        //fills in info on medication, if there is a takehome medicine, a quantity value will be assigned here too  
        treatmentAssociatedMedications[userSearchValue] = {"treatment_quantity":customAssocAmt,"resource_id":medId}
        updateAssociations()

        $("#medSearch").val(""); 
        $("#customAssocAmt").val("");

    } else{
        alert("Enter the information correctly");
    }
    // 3. Get the selected TEXT content
    // We find the currently selected option *within* the select element, then grab its text.
})


//handle text changes
$(document).on("input", ".association", function () {
    let medicationName = $(this).data("name")
    treatmentAssociatedMedications[medicationName].treatment_quantity = $(this).val()
});

$(document).on("input", ".medication", function () {
    let prescribedMedKey = $(this).data("name")
    let key = $(this).attr("name")
    let med = prescribedMedications[prescribedMedKey] ?? {};
    med[key] = $(this).val()
    // amountperday, amountofdays,takehome_quantity
    if(key == "amountperday" || key =="amountofdays"){
        let amtPerDay = parseInt(med.amountperday ?? 0);
        let amtDays   = parseInt(med.amountofdays ?? 0);
        let totalAmt = amtPerDay * amtDays;
        prescribedMedications[prescribedMedKey]

        if (totalAmt > med.available_quantity){
            med['takehome_quantity'] = med.available_quantity;
            $("#takehome"+prescribedMedKey).val(med.available_quantity);
            alert("not enough supply, total is set to max supply")
        
        } else{
            med['takehome_quantity'] = totalAmt;
            $("#takehome"+prescribedMedKey).val(totalAmt); 
        }
    
    }else{
        let setAmt = $("#takehome"+prescribedMedKey).val()
        
        if (setAmt && parseInt(setAmt) > parseInt(med.available_quantity)) {
            med['takehome_quantity'] = med.available_quantity;
            $("#takehome"+prescribedMedKey).val(med.available_quantity);
            alert("not enough supply, total is set to max supply")
        }
    }
    //make calculate the total input
});

$("#treatmentInfoToggle").on("click", function(){
    //dont open unless treatment exists
    if ($("#treatmentName").val() == ""){
        alert("add a treatment")
    }else{
        $("#treatmentInfoCollapse").collapse('toggle');
    }
})

$("#prescriptionMedInfoToggle").on("click", function(){
    //dont open unless treatment exists
    if (Object.entries(prescribedMedications).length == 0){
        alert("add a prescription medication")
    }else{
        $("#prescriptionCollapse").collapse('toggle');
    }
})



function medicationValidationReceipt(data, quantityField, label) {
    const medsReceipt = [];
    const errors = [];

    for (const [key, value] of Object.entries(data)) {

        const quantity = value[quantityField];

        const name = value.resource_name && value.resource_type
            ? `${value.resource_name} ${value.resource_type}`
            : key;

        if (quantity === null || quantity == 0) {
            errors.push(`${name} ${label} quantity unset`);
            continue;
        }

        medsReceipt.push(`${name} ${label} quantity: ${quantity}`);
    }

    return {
        valid: errors.length === 0,
        errors,
        receipt: medsReceipt
    };
}


// always go to model upon pressing prescribe.
// either show reciept or error messages.
// user confirms if they want to prescribe or not.

$("#verifyPrescriptionBtn").on("click", function(){

    let appointmentId = $("#appointmentId").val();
    let price = $("#ppAppointment").val();
    let prescribedDays = $("#prescribedDays").val();
    let userId = $("#userId").val();
    let treatmentPlanName = $("#treatmentPlanName").val();
    let treatmentPlanId= null
    if($("#treatmentPlanId").val() != ""){
        treatmentPlanId = $("#treatmentPlanId").val()
    }




    let prescribedMedVerification = medicationValidationReceipt(prescribedMedications,"takehome_quantity","prescription")
    let treatmentMedVerification = medicationValidationReceipt(treatmentAssociatedMedications,"treatment_quantity","treatment")

    let warningRecipt = []
    let doctorRecipt = []
    
    // if treatment plan exists
    if (treatmentId) {
        const fields = [
            [appointmentId, "Missing appointment id", `Appointment id: ${appointmentId}`],
            [price, "Missing treatment price", `Treatment plan price: ${price}`],
            [prescribedDays, "Missing treatment day amount", `Prescribed days: ${prescribedDays}`],
            [treatmentPlanName, "Missing treatment plan name", `Treatment plan name: ${treatmentPlanName}`]
        ];

        fields.forEach(([value, warning, receipt]) => {
            if (value === "") {
                warningRecipt.push(warning);
            } else {
                doctorRecipt.push(receipt);
            }
        });
    }

    // if prescribed medications exist
    if (prescribedMedVerification.length != 0){
        // warn doctor about prescription
        if (!prescribedMedVerification.valid){
            prescribedMedVerification.errors.forEach(element => {
                warningRecipt.push(element)
            });

        } else{
            prescribedMedVerification.receipt
            prescribedMedVerification.receipt.forEach(element => {
                doctorRecipt.push(element)
            });
        }
    }

    // if associated medications exist
    if (treatmentMedVerification.length != 0){
        // warn doctor about prescription
        if (!treatmentMedVerification.valid){
            treatmentMedVerification.errors.forEach(element => {
                warningRecipt.push(element)
            });

        } else{
            treatmentMedVerification.receipt
            treatmentMedVerification.receipt.forEach(element => {
                doctorRecipt.push(element)
            });
        }
    }

    if(warningRecipt.length != 0){
        // console.log(warningRecipt)
        // alert(warningRecipt.join("\n"))
        // populate modal
       $("#treatmentReciptValues").empty()
        warningRecipt.forEach(element => {
             $("#treatmentReciptValues").append(`<div class="text-danger list-group-item">${element}</div>`)
        });
        $("#prescribeBtn").prop("disabled",true)
        $("#prescribeBtn")
        .removeClass("btn-success")
        .addClass("btn-danger");
        return
    }else{
        $("#treatmentReciptValues").empty()
        doctorRecipt.forEach(element => {
             $("#treatmentReciptValues").append(`<div class="list-group-item">${element}</div>`)
        });
        $("#prescribeBtn").prop("disabled",false)
        $("#prescribeBtn")
        .removeClass("btn-danger")
        .addClass("btn-success");

    }

    if(!treatmentId && prescribedMedVerification.length == 0){
        console.log("added")
        $("#treatmentReciptValues").empty()
        $("#treatmentReciptValues").append("<div>No treatment/medication selected, are you sure you want to submit?</div>")

    }


})

//submit data to database

// how will it determin
$("#prescribeBtn").on("click", function(){
    // how will it know if it is editing or inserting
    // let prescribedMedVerification = medicationValidationReceipt(prescribedMedications,"takehome_quantity","prescription")
    // let treatmentMedVerification = medicationValidationReceipt(treatmentAssociatedMedications,"treatment_quantity","treatment")

    let appointmentId = $("#appointmentId").val();
    let price = $("#ppAppointment").val();
    let prescribedDays = $("#prescribedDays").val();
    let userId = $("#userId").val();
    let treatmentPlanName = $("#treatmentPlanName").val();
    let treatmentPlanId= null
    let isUpdate = false
    if($("#treatmentPlanId").val() != ""){
        treatmentPlanId = $("#treatmentPlanId").val()
        isUpdate = true
    }

    // // just in case the button gets unactivated
    // if (!prescribedMedVerification.valid){
    //     return
    // } 
    // if (!treatmentMedVerification.valid){
    //     return
    // }
    // if (treatmentId) {
    //     if(appointmentId == ""){
    //         return
    //     }
    //     if(price == "" ){
    //         return
    //     }
    //     if(prescribedDays == ""){
    //         return
    //     }
    //     if(treatmentPlanName == ""){
    //         return
    //     }
    // }


    

        // console.log({ prescribedMedications: prescribedMedications, 
        //     associateMeds:treatmentAssociatedMedications, 
        //     appointmentId:  appointmentId, price:price, 
        //     prescribedDays: prescribedDays, userId:userId, 
        //     treatmentId: treatmentId,
        //     treatmentPlanId:treatmentPlanId})

    let urlString = ""
    // if it is an update to the treatmentPlan than update it, else add a new one

    //             url: `${BASE_URL}/src/ajax/fetchDoctorAppointments.php`,
    //BASE_URL
    if (isUpdate){
        urlString = `${BASE_URL}/src/ajax/updateTreatmentPlan.php`;
        console.log("update")
    } else{
        urlString = `${BASE_URL}/src/ajax/insertTreatmentPlan.php`
        console.log("insert")
    }
    $.ajax({
            type: "POST",
            url: urlString,
            data: { prescribedMedications: prescribedMedications, 
                associateMeds: treatmentAssociatedMedications, 
                appointmentId: appointmentId, price: price, 
                prescribedDays: prescribedDays, userId: userId, 
                treatmentId: treatmentId,
                treatmentPlanId: treatmentPlanId,
                treatmentPlanName: treatmentPlanName},
            dataType: 'json',
            success: function(response) {
                // this gets associated resources, i should convert the resources from arrays to resourcename = {}
                console.log('say response:', response);
                // alert("treatment submitted")
                //perform a page reload

                //upon prescription click, i want to submit the hiddenForm form using javascript
                //
                // $("#hiddenForm").submit();
                // refresh the page
                location.reload(true);

            },
            error: function(xhr, status, error) {
                console.log($(this));
                console.error('AJAX error:', error);
                console.error(xhr)
                console.error(status)
            }
        });


})

function removeTreatment(){
    console.log("remove treatment")
    $("#treatmentInfoCollapse").collapse("hide");    
    $("#resourceTreatmentTables").empty()
    $("#treatmentName").val("")
    $("#treatmentPlanId").val("")
    // sets this global to null
    treatmentId = null

    for (const key in treatmentAssociatedMedications) {
        delete treatmentAssociatedMedications[key]
    }


    updateAssociations()




}

// add a button on the treatment block that says remov