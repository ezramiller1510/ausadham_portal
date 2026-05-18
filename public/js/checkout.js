let stockDic = {}
let adjustments = {}

const CLINIC_NAME = "Ausadham";
const CLINIC_LOGO = "../../assets/imgs/ausadham_logo.png";

$("#confirmPurchase").on("click",function(){
    let errorLog = []
    let appointmentType = $("#treatmentType").val()

    let appointmentId = $("#appointmentId").val();
    let text =  $("#paymentType").find("option:selected").text();
    let therapistId = $("#therapistName").find("option:selected").val();

    if(appointmentType == "prescription"){
        errorLog = validationMedications(errorLog)
    }

    if(therapistId == "Choose a therapist" && appointmentType == "treatment"){
        errorLog.push(" No therapist assigned")
    }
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

    // this sets the therapist id to null if it doesn't exists
    therapistId = parseInt(therapistId)
    if (Number.isNaN(therapistId)) {
        therapistId = null;
    }

    // console.log(" may have diabled for testing")
    // console.log({"stockDic":stockDic,"adjustments":adjustments, "appointmentId": appointmentId, "paymentType":text, "therapistId": therapistId})

        $.ajax({
            type: "POST",
            url: `${BASE_URL}/src/ajax/insertCheckout.php`,
            data: {"stockDic":stockDic,"adjustments":adjustments, "appointmentId": appointmentId, "paymentType":text,"therapistId": therapistId}, // turns form fields into query string
            dataType: 'json',
            success: function(response) {
                console.log(response)
                alert("Checked Out")
                location.reload();
                // 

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

function createMedKey(name,type){
    // console.log(name,type)
    // console.log(typeof name); // "string"
    // console.log(typeof type);
    let medicineKey = name+type
    medicineKey = medicineKey.replace(/ /g, '_');
    return medicineKey
}

function checkoutRow(object){
        const safeId = createMedKey(object.resource_name,object.resource_type)
        let html = `<tr id='${safeId}'>
        <td>${object.resource_name}</td>
        <td>${object.resource_type}</td>
        <td ><input type="number" id="${"takehomAMTPERDAY"+safeId}" data-value='${safeId}' value='${object.amount_per_day}' name="amount_per_day" class="changeInputClass form-control  mx-auto" placeholder="0" /></td>
        <td><input type="number" id="${"takehomDAYAMT"+safeId}" data-value='${safeId}' value='${object.day_amount}' name="day_amount" class="changeInputClass form-control  mx-auto" placeholder="0" /></td>
        <td><input type="number" id="${"takehomTOTAL"+safeId}" data-value='${safeId}'  value='${object.quantity}' name="total_quantity" class="changeInputClass form-control  mx-auto" placeholder="0" /></td>
        <td>N/A</td>
        <td>
            <button onclick="populateStockTable('${object.resource_id}','${object.resource_name}','${object.resource_type_id}', '${safeId}')" class="btn btn-sm btn-outline-primary w-100" data-bs-toggle="modal" data-bs-target="#editMedPrescription">Assign Stock</button>
            <button onclick="disabledMedication('${safeId}')" id='${safeId + "disableMedication"}' class="btn btn-sm btn-outline-primary w-100">Disable</button>
        </td>
    </tr>`;
    return html;
}


function disabledMedication(safeId){
    console.log($("#"+ safeId + "disableMedication").html())
    if(stockDic[safeId]){
        if($("#"+ safeId + "disableMedication").html() == "Disable"){
            stockDic[safeId].disabled = true
            $("#"+ safeId + "disableMedication").html("Enable")
        }else{
            stockDic[safeId].disabled = false
            $("#"+ safeId + "disableMedication").html("Disable")
        }
    }
}


function usedCheckoutRow(object){
    // addStockId(object.resource_name,3,object.amount_paid/parseFloat(object.resources_used),parseInt(object.resources_used),parseInt(object.resources_used),object.resource_type)
    let html = `<tr>
        <td>${object.resource_name}</td>
        <td>${object.resource_type}</td>
        <td>N/A</td>
        <td>N/A</td>
        <td>${object.resources_used ?? 'N/A'}</td>
        <td>${object.amount_paid ?? 'N/A'}</td>
        <td>Already Checked Out</td>
    </tr>`;
    return html;
}


function treatmentRow(object){

    let html = `
        <div class="row g-3" >
            <div class="col-md-4">
                <label for="medName"  class="form-label fw-semibold">Plan Name</label>
                <input type="text" value='${object.treatment_plan_name}' class="form-control" placeholder="" disabled/>
            </div>
            <div class="col-md-4">
                <label for="medName"  class="form-label fw-semibold">Treatment Name</label>
                <input type="text" value='${object.treatment_name}' class="form-control" placeholder="" disabled/>
            </div>
            <div class="col-md-4">
                <label for="medName"  class="form-label fw-semibold">Price</label>
                <input type="number" id="treatmentPrice" value='${object.treatment_price}' class="form-control" placeholder="" disabled />
            </div>
        </div>`
        
    return html;
}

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
                        <button type="button" onclick="deleteStockValue('${stockKey}','${object.inventory_id}')" class="btn btn-outline-danger btn-sm">Remove</button>
                    </td>
                </tr>`;

    return html;
}

function priceAdjustmentRow(adjustmentType, quantity){
    let html = `<tr>
                    <td class="text-center">${adjustmentType}</td>
                    <td class="text-center">${quantity}</td>
                    <td class="text-center">
                        <button type="button" onclick="deleteAdjustment('${adjustmentType}')" class="btn btn-outline-danger btn-sm">Remove</button>
                    </td>
                </tr>`;
    return html
}

function addAdjustment(adjustmentType,adjustmentAmt){
    if (!adjustmentType || (adjustmentType?.toLowerCase() != "discount" && adjustmentType?.toLowerCase() != "consultation")){
        alert("Select an appropriate Adjustment!")
        return
    }

    if(!adjustmentAmt || adjustmentAmt<=0){
        alert("Enter an appropriate Adjustment Amount!")
        return
    }

    adjustments[adjustmentType] = adjustmentAmt


    updateAdjustment();
}

function deleteAdjustment(adjustment_type){
    delete adjustments[adjustment_type];
    updateAdjustment();

}

function updateAdjustment(){
    $("#priceAdjustmentTab tbody").empty()
    Object.entries(adjustments).forEach(function([key, value], index){

        $("#priceAdjustmentTab tbody").append(priceAdjustmentRow(key,value))


    })
    $("#totalAdjust").text("₹"+calculateTotalAdjust())
    calculateRecieptVals()
}
$("#addAdjustment").on("click", function(){
    let adjustmentType = $("#adjustmentType option:selected").text();
    let adjustmentAmt = $("#priceAdjustment").val();
    addAdjustment(adjustmentType,adjustmentAmt);
});


function validationMedications(){
    errorLog = []
    //go through all the medications and then see if they have enough associated ids to match
    //the ids
    console.log(stockDic)
    Object.entries(stockDic).forEach(function([key, value], index) { 

        let resourceTotal = parseInt(value.total_quantity);
        let countTotal = 0
        if (stockDic[key]?.disabled){
            return;
        }
        Object.entries(value).forEach(function([key, value], index) { 
            const numericKey = Number(key);
            // key, value 
            //look through all the keys that are ints and count their 
            if (!Number.isInteger(numericKey)) {
                return;
            }
            countTotal += parseInt(value.quantity)

            //check to see if adecuate amout of resources are allocated to the resource
        });
        if(countTotal !== resourceTotal){
            errorLog.push(" Missing "+Math.abs(countTotal - resourceTotal)+ " stock for "+key );
        }
        // console.log(countTotal,resourceTotal);

    });

    return errorLog
}





function calculateTotalAdjust(){
    let totalVal =0
    Object.entries(adjustments).forEach(function([key, value], index) {  
        if(key?.toLowerCase()=="discount"){
            totalVal -= parseFloat(value);

        }else{
            totalVal += parseFloat(value);

        }
    })
    return totalVal
}

function calculateResourcePrice(stockKey){
    let total = 0
    
    let stockObject = stockDic[stockKey];

    if (!stockObject){return 0}
    //go through all treatment_ids and their prices and add them
    Object.entries(stockObject).forEach(function([key, value], index) {
        const numericKey = Number(key);

        // key, value 
        //look through all the keys that are ints and count their 
        if (!Number.isInteger(numericKey)) {
            return;
        }
        //multiply price and quantity and get total
        total += parseFloat(value.quantity) * parseFloat(value.sellPoint)
    });
    return total;
}

function calculateTotalPrice(){
    let total = 0
    Object.keys(stockDic).forEach((key) => {
        total += calculateResourcePrice(key)
    });
    return total
}

function updatePrices(stockKey){
    let calculatedValue = calculateResourcePrice(stockKey)
    //update the price on the modal and the table
    //modal resourcePrice
    $("#resourcePrice").text("₹"+calculatedValue)
    //updates associated row
    const targetCell = $(`#${stockKey}`).find('td:nth-child(6)');
    if(calculatedValue == 0){
        targetCell.text("N/A")
    }else{
        targetCell.text("₹"+calculatedValue)
    }
    //updates total prices of medicines
    $("#totalPriceLabel").text("₹"+calculateTotalPrice());

    calculateRecieptVals()
    return calculateTotalPrice()
}

function parseNumber(str) {
    if (!str) return 0;
    // console.log("before",str)
    str = str
        .replace(/,/g, "")           // remove commas
        .replace(/[^\d.-]/g, "");    // keep digits, dot, and minus
    // console.log("after",str)
    let num = parseFloat(str);
    
    return isNaN(num) ? 0 : num.toFixed(2);
}

function calculateRecieptVals(){
    //get the values accrossed the page and add them to appropraite values
    let treatmentVal = parseNumber($("#treatmentPrice").val());
    let medicineTotal = parseNumber($("#totalPriceLabel").text());
    let totalAdjust = parseNumber($("#totalAdjust").text());
    let appointmentType = $("#treatmentType").val()
    if(appointmentType == "prescription"){
        treatmentVal = 0
    }


    let grandTotal = Number(treatmentVal) + Number(medicineTotal) + Number(totalAdjust);


    $("#medication-price").text("₹"+medicineTotal);
    $("#treatment-price").text("₹"+treatmentVal);
    $("#adjustment-price").text("₹"+totalAdjust);
    //
    $("#final-total").text("₹"+grandTotal);
    //final-total
}

function calculateCurrentQuantity(stockKey){
    let stockObject = stockDic[stockKey];
    let total = 0;
    Object.entries(stockObject).forEach(function([key, value], index) {  
        const numericKey = Number(key);

        if (!Number.isInteger(numericKey)) {
            return;
        }
        total += parseInt(value.quantity)
    });
    return total;
}


function addStockId(resource_name, inventory_id, sellPoint, totalStockQuantity,specificQuantity,resourceType){
    // either automatically calculate total, or add custom amount, within bounds
    // then add to table, 
    // then update total table value
    let stockKey = createMedKey(resource_name,resourceType)

    let currentQuantity = calculateCurrentQuantity(stockKey)

    let resourceObj = stockDic[stockKey];



    //i don't want to add it if new amount will exceed total_quantity 
    //if it passes the conditions, add remaing amount
    //
    //need to figure out if i just add the total_quantity, or
    //need to caluclate the currently select quantities inorder to factor the correct response
    if (!specificQuantity) {
        if (parseInt(totalStockQuantity) > 0 &&  currentQuantity < resourceObj.total_quantity) {
            let differance = parseInt(resourceObj.total_quantity) - currentQuantity
            let additional = 0
            if (differance <= totalStockQuantity) {
                if (resourceObj[inventory_id]?.quantity) {
                    additional = parseInt(resourceObj[inventory_id].quantity)
                }
                resourceObj[inventory_id] = {"quantity":differance + additional,"inventory_id":inventory_id, "sellPoint":sellPoint};
            } else {
                resourceObj[inventory_id] = {"quantity":parseInt(totalStockQuantity),"inventory_id":inventory_id, "sellPoint":sellPoint};
            }
        }
        else if (!Number.isNaN(totalStockQuantity)) {
            console.log(totalStockQuantity);
            alert("not an adequate amount of supply ");
        }

    } else {
        // console.log(totalStockQuantity,specificQuantity,resourceObj.total_quantity,currentQuantity)
        let additional = 0
        if(resourceObj[inventory_id]?.quantity) {
            additional = parseInt(resourceObj[inventory_id].quantity)
        }

        if (parseInt(totalStockQuantity) >= parseInt(specificQuantity) && (parseInt(currentQuantity) + parseInt(specificQuantity))-additional <= parseInt(resourceObj.total_quantity)){
            //add the quantity
            resourceObj[inventory_id] = {"quantity":specificQuantity, "inventory_id":inventory_id, "sellPoint":sellPoint};
        }else{
            alert("not an adequate amount of supply or more than required amount");
        }

    }
    updateAddedStockValues(stockKey)
    updatePrices(stockKey)
}



function updateAddedStockValues(stockKey){
    //on the modal update the table value using the 
    //loop through all the stock_ids, and add the values to the table
    // stockDic[treatment_name]
    const stockObject = stockDic[stockKey];
    $("#medicineQuantities tbody").empty()

    if (stockObject){
        Object.entries(stockObject).forEach(function([key, value], index) {            
            const numericKey = Number(key);

            if (!Number.isInteger(numericKey)) {
                return; 
            }

            $("#medicineQuantities tbody").append(medicineQuantitiesRow(value,stockKey));
            // console.log(`Key ${key}, Value:`, value);
        });
    }

    calculateRecieptVals()
}
function deleteStockValue(stockKey,treatment_id){
    const stockObject = stockDic[stockKey];
    if (!treatment_id){
        delete stockDic[stockKey]
    }else{
        delete stockObject[treatment_id]

    }
    updateAddedStockValues(stockKey)
    updatePrices(stockKey)

}

function populateMedications(object){
    $("#prescribedMedsTable tbody").empty();
    Object.entries(object).forEach(([key, value]) => {
        let newKey = createMedKey(value.resource_name,value.resource_type)

        //    //ex: {resource_name:{"stock_id_#":{quantity:"",price:""}, amount_per_day:"", day_amount:"", amount_per_day:""}}
        stockDic[newKey] = {"total_quantity":value.quantity, "day_amount":value.day_amount, "amount_per_day":value.amount_per_day}
        $("#prescribedMedsTable tbody").append(checkoutRow(value))
    });
}

function populateBoughtMedications(object){
    console.log(object)
    $("#prescribedMedsTable tbody").empty();
    Object.entries(object).forEach(([key, value]) => {
        let newKey = createMedKey(value.resource_name,value.resource_type)
        //    //ex: {resource_name:{"stock_id_#":{quantity:"",sellPoint:""}, amount_per_day:"", day_amount:"", amount_per_day:""}}
        if (newKey in stockDic) {
            stockDic[newKey][value.inventory_entry_id] = {quantity:value.quantity, sellPoint: value.sell_point}
        }else{
            stockDic[newKey] = {resource_name: value.resource_name,resource_type: value.resource_type,[value.inventory_entry_id]:{quantity:value.quantity, sellPoint: value.sell_point},"day_amount":value.day_amount,"amount_per_day":value.amount_per_day}
        }
    });

    updateBoughtMedcations()
}


function updateBoughtMedcations(){
    $("#prescribedMedsTable tbody").empty();

    Object.entries(stockDic).forEach(function([key, value], index) { 

        let quantity = 0
        let price = 0
        Object.entries(value).forEach(function([ikey, ivalue], index) { 
            const numericKey = Number(ikey);
            // key, value 
            //look through all the keys that are ints and count their 
            if (!Number.isInteger(numericKey)) {
                return;
            }  
            quantity += ivalue.quantity
            price += parseFloat(ivalue.sellPoint) * parseFloat(ivalue.quantity)
        });
        value.amount_paid = price
        value.resources_used = quantity
        $("#prescribedMedsTable tbody").append(usedCheckoutRow(value))
    })
    updatePrices()

}




function populateAdjustments(object){
    Object.entries(object).forEach(([key, value]) => {
        let adjustmentType = value.adjustment_type
        let adjustmentAmount = value.amount
        addAdjustment(adjustmentType,adjustmentAmount)
    })

}


function populateStockTable(resource_id, resource_name, resource_type_id, stockKey){
    // console.log({resource_id: resource_id, resource_type_id: resource_type_id, stockKey:stockKey})
    $.ajax({
        type: "POST",
        url: `${BASE_URL}/src/ajax/inventoryRequest.php`,

        data: {resource_id: resource_id, resource_type_id: resource_type_id}, // turns form fields into query string
        dataType: 'json',
        success: function(response) {
            // this gets associated resources, i should convert the resources from arrays to resourcename = {}
            // clean and then populate the tables inside of the model
            //medicineQuantities
            //availibleStock

            $("#availibleStock tbody").empty()
            for(const [key, value] of Object.entries(response)){
                $("#availibleStock tbody").append(inventoryRow(value,resource_name))
            }
            let obj = stockDic[stockKey]
            //populate the name and the values total values in the top part
            $("#amountPerDay").val(obj.amount_per_day);
            $("#amountOfDays").val(obj.day_amount);
            $("#totalQuantity").val(obj.total_quantity);
            $("#medName").text(resource_name);
            // $("#resource_id").val();
            updateAddedStockValues(stockKey)

            //reset the

            //set up an event system that will change the array to switch the values
            //also upon select


            //"total_quantity":value.quantity,"day_amount":value.day_amount,"amount_per_day":value.amount_per_day}

        },
        error: function(xhr, status, error) {
            console.log($(this));
            console.error('AJAX error:', error);
            console.error(xhr)
            console.error(status)
        }
    });
}

function populateTherapist(therapistData){
    $("#therapistName").val(therapistData.therapist_id).trigger("change");

}

function populatePaymentType(payment_type){
    $("#paymentType").val(payment_type).trigger("change");
}


//upon any change i want to remove any associated stock ids
function removeStockIds(resourceName){
    let resourceObj = stockDic[resourceName]
    Object.entries(resourceObj).forEach(function([key, value], index) {  
        const numericKey = Number(key);

        if (!Number.isInteger(numericKey)) {
            return;
        }
        delete resourceObj[key];
    });
}


$(document).on("input", ".changeInputClass", function (e) { 
    // Get the value of the input field that triggered the event
    const inputValue = $(this).val(); 
    let inputIdentifier = $(this).attr('name')
//day_amount, total_quantity, amount_per_day
    let stockKey
    if($(this).data("value")){
        stockKey = $(this).data("value")
    }else{
        stockKey = $("#medName").text();

    } 
    removeStockIds(stockKey)

    let med = stockDic[stockKey]
    let resourceNameForm = stockKey
    let safeIdTotal = "takehomTOTAL"+resourceNameForm;
    let safeIdDayAmt = "takehomDAYAMT"+resourceNameForm;
    let safeIdAmtPerDay = "takehomAMTPERDAY"+resourceNameForm;

    stockDic[stockKey][inputIdentifier] = parseInt(inputValue)

    if(inputIdentifier == "day_amount"||inputIdentifier == "amount_per_day"){
        let amtPerDay = parseInt(med.amount_per_day ?? 0);
        let dayAmt   = parseInt(med.day_amount ?? 0);
        let total = amtPerDay*dayAmt
        if(total != 0){
            med["total_quantity"] = total;
            $("#"+safeIdTotal).val(total);
        }

    }else{
        let amtPerDay = parseInt(med.amount_per_day ?? 0);
        let dayAmt   = parseInt(med.day_amount ?? 0);
        let presumedTotal = amtPerDay*dayAmt

        if (med.total_quantity != presumedTotal) {
            med["amount_per_day"] = null
            med["day_amount"] = null
            $("#" + safeIdDayAmt).val("")
            $("#" + safeIdAmtPerDay).val("")
        }

    }

    //if it is the modal use this, otherwise don't use it   

    //update all the values
    updateAddedStockValues(stockKey)
    updatePrices(stockKey)


});

function printReceipt() {
    let appointmentId = $("#appointmentId").val();
    let appointmentType = $("#treatmentType").val();

    $.ajax({
        type: "POST",
        url: `${BASE_URL}/src/ajax/checkoutInfo.php`,
        data: { appointmentId: appointmentId },
        dataType: 'json',
        success: function(response) {
            // Header
            $("#receipt-clinic-name").text(CLINIC_NAME);
            $("#receipt-logo").attr("src", CLINIC_LOGO);
            $("#receipt-appt-id").text(appointmentId);
            $("#receipt-date").text(new Date().toLocaleDateString('en-IN', {year:'numeric',month:'long',day:'numeric'}));
            $("#receipt-patient").text(response.patient_name ?? 'N/A');
            $("#receipt-doctor").text(response.doctor_name ?? 'N/A');

            // Medications
            $("#receipt-med-rows").empty();
            if (appointmentType === "prescription") {
                $("#receipt-meds-section").show();
                $("#prescribedMedsTable tbody tr").each(function () {
                    let cells = $(this).find('td');
                    let name  = $(cells[0]).text();
                    let form  = $(cells[1]).text();
                    let qty   = $(cells[4]).find('input').val() || $(cells[4]).text();
                    let price = $(cells[5]).text();
                    $("#receipt-med-rows").append(
                        `<tr><td>${name}</td><td>${form}</td><td>${qty}</td><td>${price}</td></tr>`
                    );
                });
            } else {
                $("#receipt-meds-section").hide();
            }

            // Treatment
            $("#receipt-treatment-rows").empty();
            if (appointmentType === "treatment") {
                $("#receipt-treatment-section").show();
                let planName      = $("#treatmentRecipt input").eq(0).val() || 'N/A';
                let treatmentName = $("#treatmentRecipt input").eq(1).val() || 'N/A';
                let treatmentPrice = $("#treatmentPrice").val() || '0';
                $("#receipt-treatment-rows").append(
                    `<tr><td>${planName}</td><td>${treatmentName}</td><td>₹${treatmentPrice}</td></tr>`
                );
            } else {
                $("#receipt-treatment-section").hide();
            }

            // Adjustments
            $("#receipt-adj-rows").empty();
            if (Object.keys(adjustments).length > 0) {
                $("#receipt-adj-section").show();
                Object.entries(adjustments).forEach(function([key, value]) {
                    let sign = key.toLowerCase() === 'discount' ? '-' : '';
                    $("#receipt-adj-rows").append(
                        `<tr><td>${key}</td><td>${sign}₹${value}</td></tr>`
                    );
                });
            } else {
                $("#receipt-adj-section").hide();
            }

            // Totals
            $("#receipt-med-total").text($("#medication-price").text());
            $("#receipt-treatment-total").text($("#treatment-price").text());
            $("#receipt-adj-total").text($("#adjustment-price").text());
            $("#receipt-grand-total").text($("#final-total").text());
            $("#receipt-payment").text($("#paymentType option:selected").text());

            let receiptContent = document.getElementById('receipt').innerHTML;
            let printWindow = window.open('', '_blank');
            printWindow.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <meta charset="UTF-8">
                    <title>${CLINIC_NAME} - Receipt</title>
                    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
                    <style>
                        @page { 
                            size: A4; 
                            margin: 0;
                        }
                        body { 
                            padding: 1.5cm;
                            font-family: sans-serif;
                            counter-reset: none;
                        }
                        li {
                            list-style: none !important;
                            border-left: none !important;
                        }
                        ol, ul {
                            list-style: none !important;
                            padding-left: 0 !important;
                            counter-reset: none !important;
                        }
                        *::before, *::after {
                            content: none !important;
                        }
                    </style>
                </head>
                <body>
                    ${receiptContent}
                </body>
                </html>
            `);
            printWindow.document.close();
            printWindow.focus();
            printWindow.onload = function() {
                printWindow.print();
                printWindow.close();
            };
        },
        error: function(xhr, status, error) {
            console.error('Print receipt AJAX error:', error);
            alert('Could not load receipt data. Please try again.');
        }
    });
}

$("#printReceiptBtn").on("click", printReceipt);