
function inventoryRow(object,resource_name){
    // console.log("inventory row",object)
    let html = `<tr>
            <td class="text-center">${object["available_quantity"]}</td>
            <td class="text-center">${object["sell_point"]}</td>
            <td class="text-center">${object["resource_type"]}</td>
            <td class="text-center">${object["expiry_date"]}</td>
            <td class="text-center">
                <button type="button" value=${object["inventory_entry_id"]} onclick="addStockId('${resource_name}','${object.inventory_entry_id}','${object.sell_point}','${object.available_quantity}',null,'${object.resource_type}')" class="btn btn-outline-success btn-sm">Select</button>
            </td>
            <td class="text-nowrap">
                <input type="text" class="form-control form-sm d-inline-block w-auto" style="max-width:120px;">
                <button type="button" value="${object["inventory_entry_id"]}" onclick="addStockId('${resource_name}','${object.inventory_entry_id}','${object.sell_point}','${object.available_quantity}',this.previousElementSibling.value,'${object.resource_type}')" class="btn btn-outline-success btn-sm">Select</button>
            </td>

        </tr>`
    return html
}

function medicineQuantitiesRow(object,stockKey){

    let html = `
                <tr>
                    <td class="text-center">${object.inventory_id}</td>
                    <td class="text-center">${object.quantity}</td>
                    <td class="text-center">${object.sellPoint*object.quantity}</td>

                    <td class="text-center">Tablet</td>
                    <td class="text-center">
                        <button type="button" onclick="DeleteStock('${stockKey}')" class="btn btn-outline-danger btn-sm">Remove</button>
                    </td>
                </tr>`;

    return html;
}

function medicinePurchaseRow(object){
    console.log("running")
        const safeId = createMedKey(object.resource_name,object.resource_type)
        let html = `<tr id='${safeId}'>
        <td>${object.resource_name}</td>
        <td>${object.resource_type}</td>
        <td ><input type="number" id="${"takehomAMTPERDAY"+safeId}" data-value='${safeId}' value='${safeNumber(object.amount_per_day)}' name="amount_per_day" class="changeInputClass form-control  mx-auto" placeholder="0" min="0" /></td>
        <td><input type="number" id="${"takehomDAYAMT"+safeId}" data-value='${safeId}' value='${safeNumber(object.day_amount)}' name="day_amount" class="changeInputClass form-control  mx-auto" placeholder="0"   min="0"/></td>
        <td><input type="number" id="${"takehomTOTAL"+safeId}" data-value='${safeId}'  value='${safeNumber(object.quantity)}' name="total_quantity" class="changeInputClass form-control  mx-auto" placeholder="0" min="0" /></td>
        <td>N/A</td>
        <td>
            <button onclick="populateStockTable('${object.resource_id}','${object.resource_name}','${object.resource_type_id}', '${safeId}')" class="btn btn-sm btn-outline-primary w-100" data-bs-toggle="modal" data-bs-target="#editMedPrescription">Assign Stock</button>
            <button onclick="DeleteStock('${safeId}')" class="btn btn-sm btn-outline-danger w-100" >Delete</button>
        </td>
    </tr>`;
    return html;
}


function addPatient(userId, componentId,first_name,last_name){
    let addPatientButtonId = componentId;
    const buttonArr = $(".patientBtn");

    let buttonChange = returnAppropriateIdElement(buttonArr,addPatientButtonId)
    // console.log($(".patientIdHolder"))
    let valChange = returnAppropriateIdElement($(".patientIdHolder"),addPatientButtonId);
    let patientSearch = returnAppropriateIdElement($(".patientSearch"),componentId);
    let patientList = returnAppropriateIdElement($(".patientList"),componentId);
    let tableId = returnAppropriateIdElement($(".patientTable"),componentId);  
    const filterArr = $(".patientFilter");
    
    // console.log(valChange)
    buttonChange[0].innerHTML = first_name + " " + last_name
    valChange.val(userId);
    console.log(userId,first_name,last_name)

    // back out of block
    patientSearch.show();
    patientList.hide();
    tableId.find("tbody").empty();

    // get the filter component that matches the button id 
    let correctDisplay = returnAppropriateIdElement(filterArr,addPatientButtonId)
    correctDisplay[0].style.display = "none";

    // hides the add patient button
    if (componentId == 2){
        $(".addpatientclass").hide();

    }
}
function returnAppropriateIdElement(filterArr,rightId){
    let found = null;
    filterArr.each(function(){
        if ($(this).data("id") == rightId){
            found = $(this)
            return false
        }
    })
    return found
}


const filterArr = $(".patientFilter");
const buttonArr = $(".patientBtn");
const undisplayBtn = $(".undisplayPatientFilter");

prescribedMedications = {}


$(".patientSearchForm").on("submit",function(event) {
    console.log("searching")
    event.preventDefault();
    let id = $(this).data("id")
    
    let patientSearch = returnAppropriateIdElement($(".patientSearch"),id);
    let patientList = returnAppropriateIdElement($(".patientList"),id);
    let tableId = returnAppropriateIdElement($(".patientTable"),id);        
    let returnPatientSearchBtn = returnAppropriateIdElement($(".returnPatientSearch"),id)
    patientSearch[0].style.display = "none";
    patientList[0].style.display = "block";


    returnPatientSearchBtn.on("click", function() {
        patientSearch.show();
        patientList.hide();
        tableId.find("tbody").empty();
    });


    // const formData = new FormData(patientSearchForm[0]);

    // refrenced inside appointmentPage
    $.ajax({
        type: "POST",
        url: "../src/ajax/patientSearch.php",
        data: $(this).serialize(), // turns form fields into query string
        dataType: 'json',
        success: function(response) {
            // console.log('Server says:', response);
            console.log(response)
            let tbody = tableId.find("tbody");
            // populate table values
            response.forEach(row => {
                const tr = document.createElement("tr");
                // console.log(row)
                tr.innerHTML = `
                    <td>${row['first_name']}</td>
                    <td>${row['last_name']}</td>
                    <td>${row['dob']}</td>
                    <td>${row['email']}</td>
                    <td>${row['phone']}</td>
                    <td>${row['gender']}</td>
                    <td><button data-value=${id} value="${row['user_id']}" onclick="addPatient('${row['user_id']}','${id}','${row['first_name']}','${row['last_name']}')" class="btn btn-sm btn-primary addPatient">Add</button></td>
                `;
                $(tbody).append(tr); 

                // button event


            });
        // upon button click add user id, and name to the button add patient element
        
        },
        error: function(xhr, status, error) {
            console.log($(this));
            console.error('AJAX error:', error);
            console.error(xhr)
            console.error(status)
        }
    });
})



    // do an ajax request to the server for patient information upon patient checkout
    // reload the page to filter information



buttonArr.each(function(){
    $(this).on("click", function(){
        const id = $(this).data("id");  // gets value of data-id
        // get the filter component that matches the button id 
        let correctDisplay = returnAppropriateIdElement(filterArr,id)

        // let display = correctDisplay[0].style.display
        if (correctDisplay[0].style.display === "none" || correctDisplay[0].style.display === "") {
            correctDisplay[0].style.display = "block";
        } else {
            correctDisplay[0].style.display = "none";
        }
    });
});

undisplayBtn.each(function(){
    $(this).on("click", function(){
        filterArr.each(function(){
            $(this)[0].style.display = "none";
        }); 
    });

})

function onTreatmentClick(button){
    $("#addTreatment").toggle();

}



function createMedKey(name,type){
    let medicineKey = name+type
    medicineKey = medicineKey.replace(/ /g, '_');
    return medicineKey


}

function addMed(btn,name,type,quantity,id,resource_type_id){

    let medicineKey = createMedKey(name,type)
    prescribedMedications[medicineKey] = {"takehome_quantity":null,"resource_name":name, "resource_type":type, "available_quantity":quantity, "resource_id":id, "resource_type_id":resource_type_id}
    // updatePrescribedMedications()
    
    stockDic[medicineKey] = {"total_quantity":quantity,"day_amount":"","amount_per_day":"","takehome_quantity":"","resource_name":name, "resource_type":type, "available_quantity":quantity, "resource_id":id, "resource_type_id":resource_type_id}

    populateMeds()
    return medicineKey
}


function safeNumber(value) {
    return Number.isFinite(value) ? value : '';
}


function DeleteStock(key){
    delete stockDic[key]
    delete prescribedMedications[key]
    populateMeds()
    updatePrices(key)




}

function populateMeds(){
    console.log("populate Meds")
    $("#prescribedMedsTable tbody").empty();


    if (Object.keys(stockDic).length === 0){
        $("#medtableinfo").hide();
        $("#reciptInfo").hide();
        $("#purchaseMessage").show();

    }else{
        $("#medtableinfo").show();
        $("#reciptInfo").show();
        $("#purchaseMessage").hide();
    }

    Object.entries(stockDic).forEach(([key, value]) => {

        //ex: {resource_name:{"stock_id_#":{quantity:"",price:""}, amount_per_day:"", day_amount:"", amount_per_day:""}}
        $("#prescribedMedsTable tbody").append(medicinePurchaseRow(value))
    });
}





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
        url: "../src/ajax/treatmentSearch.php",
        data: formData, // turns form fields into query string
        dataType: 'json',
        success: function(response) {

            // console.log('Server says:', response);
            let resourceTreatmentContainer = $("#resourceTreatmentTables")
            if (!resourceTreatmentContainer){
                return;
            }
            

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
                    return
                }


            
                // check to see if table is added, if not than add table
                if (!$("#resourceAddTable").length) {
                    resourceTreatmentContainer.append(resourceTabhtml)
                }
                let resourceTabBody = $("#resourceAddTable").find("tbody")
                let stockKey = createMedKey(value.resource_name,value.resource_type)
                let alreadyAdded = prescribedMedications[stockKey]
                let AddMedButton = `
                        <button 
                        onclick="addMed(this,'${value.resource_name}','${value.resource_type}','${value.available_quantity}','${value.resource_id}','${value.resource_type_id}')" 
                        value="${value.resource_id}" 
                        name="resource" 
                        class="treatmentAdd btn btn-sm btn-outline-primary">Add</button>`




                if (alreadyAdded){
                    AddMedButton = `
                        <button 
                        onclick="addMed(this,'${value.resource_name}','${value.resource_type}','${value.available_quantity}','${value.resource_id}','${value.resource_type_id}')" 
                        value="${value.resource_id}" 
                        name="resource" 
                        class="treatmentAdd btn btn-sm btn-outline-primary" disabled>Added</button>`
                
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


$("#confirmMedicationPurchase").on("click",function(){
    let errorLog = []

    let text =  $("#paymentType").find("option:selected").text();

    errorLog = validationMedications(errorLog)



    if(text == "Select Payment Method"){
        errorLog.push(" Payment type not selected")
    }


    if (errorLog.length != 0) {
        let totalString = "";
        for (let value of errorLog) {
            totalString += value +"."
        }
        alert(totalString)
        return
    }


    if (text =="G-Pay"){
        text = "gpay";
    }



    // console.log(" may have diabled for testing")
    console.log({"stockDic":stockDic, "paymentType":text})
    // confirm all fields that are required are filled in, and then insert





        $.ajax({
            type: "POST",
            url: "../src/ajax/insertCheckout.php",
            data: {"stockDic":stockDic, "paymentType":text}, // turns form fields into query string
            dataType: 'json',
            success: function(response) {
                console.log(response)
                alert("purchase medication Out")
                location.reload();


            },
            error: function(xhr, status, error) {
                // for (let key in stockDic) {
                //     delete stockDic[key];
                // }
                console.log($(this));
                console.error('AJAX error:', error);
                console.error(xhr)
                console.error(status)
            }
        });

});