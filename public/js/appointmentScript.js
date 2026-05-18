
// what this script handles
// * Handle filling in all  the form data for the patient upon recep, or doctor clicking checkin buttons
// * Should handle page context, disabling certain forms, enabling certain forms, and submit button
// * At the end handles patient search form logic too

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

    function contains(dictionary, val){
        for (let ikey in dictionary) {
            if (dictionary.hasOwnProperty(ikey)) {
                if (ikey == val){
                    return {[ikey]:dictionary[ikey]}
                }
            }
        }
        return null
    }

    const contextDic = {
        "Schedule":{"appointmentnav-tab":"edit"},
        "Checkin":{"appointmentnav-tab":"view","appointmentnav-tab1":"edit"},
        "Checkout":{"appointmentnav-tab":"view","appointmentnav-tab1":"view","appointmentnav-tab2":"edit"},
        "FullyCheckedout":{"appointmentnav-tab":"view","appointmentnav-tab1":"view","appointmentnav-tab2":"view"},
        "Addtreatment":{"appointmentnav-tab":"view","appointmentnav-tab1":"edit","appointmentnav-tab2":"edit"},

    }

    const idDic = {
        // appointment-content,patient-content,treatment-content,history-content,analytics-content
        "appointmentnav-tab" : "appointment-content",
        "appointmentnav-tab1": "patient-content",
        "appointmentnav-tab2": "treatment-content",
        "appointmentnav-tab3": "history-content",
        "appointmentnav-tab4": "analytics-content"
    }

    const windowDic = {
        "Schedule": "appointmentnav-tab",
        "Checkin" : "appointmentnav-tab1",
        "Addtreatment": "appointmentnav-tab2",
        "Checkout":"appointmentnav-tab2",
        "treatment":"therapist-tab",
        "prescription":"prescription-tab"

    }

    //generalPatientInfo
    // belongs here
    const popInputsDic = {
    "bloodpressure": "blood_pressure",
    "weight": "weight",
    "height": "height",
    "age": "dob",
    "phonenumber": "phone",
    "reasonForVisit": "reason",
    "symptoms": "symptoms",
    "notes": "notes",
    "patientName": "first_name",
    "actiontype": "user_id",
    "doctor": "doctor_id",
    "date": "date",
    "time": "time",
    "email": "email",
    "allergies": "allergies"
    }


    // belongs here
    function changePermissions(pageString){
        // console.log( $(".nav-link[id*='appointmentnav-tab']"));
        $(".nav-link[id*='appointmentnav-tab']").each((key,value) => {
            let ele = contains(contextDic[pageString],value.id)



            if (ele){
                value.style.display = "block";
                const [key, viewOrNot] = Object.entries(ele)[0];
                //this gets associated form and disables it if it is view only

                let formId = idDic[key]
                if (viewOrNot == "view"){
                    $("#" + formId).find("form").each(function() {
                        if ($(this).attr("id") === "hiddenForm"||$(this).attr("id") == "tp_id") {
                            return; //this ignores specific forms
                        }
                        $(this).find(":input").prop("disabled", true);
                        // $(this).find("button").prop("disabled", true);


                    });
                } else{
                    $("#" + formId).find("form").each(function() {
                        if($(this).attr("id")){
                            return; //this ignores forms with ids
                        }
                        $(this).find(":input").prop("disabled", false);
                        // $(this).find("button").prop("disabled", false);
                    });
                }
            } else{
                value.style.display = "none";
            }
        });

        // edge cases

    }


    function updateTP_id(id,treatment_name,prescribed_appointments_amt,treatment_price,treatment_plan_name, appointmentId,patientId){
        console.log("calling updatetp");
        $("#hidden_tp_id").val(id)
        // remove all the values from the table, except for that one specific instance
        let tbody = $("#patientTreatmentPlanData").find("tbody")
        tbody.empty()
        let html = `                
                <tr>
                    <td class="text-center">${treatment_plan_name}</td>
                    <td class="text-center">${treatment_name}</td>
                    <td class="text-center">${prescribed_appointments_amt}</td>
                    <td class="text-center">${treatment_price}</td>
                    <td class="text-center">
                        <button onclick="removeTP_id('${appointmentId}','${patientId}')" class="btn btn-outline-danger btn-sm">Remove</button>
                    </td>
                </tr>`
        tbody.append(html)
    }
    function removeTP_id(appointmentId,patientId){
        $("#hidden_tp_id").val("")

        let tbody = $("#patientTreatmentPlanData").find("tbody")
        tbody.empty()

        // this should just repull the ajax data
       $.ajax({
                type: "POST",
                url: `${BASE_URL}/src/ajax/treatmentPlanRequest.php`,

                data: {"patient_id":patientId,"appointment_id":appointmentId}, // turns form fields into query string
                dataType: 'json',
                success: function(response) {

                    response["treatment_plans"].forEach(plan =>{
                        tbody.append(treatmentTableRow(plan,false,appointmentId,patientId));
                    })
                

                },
                error: function(xhr, status, error) {
                    console.log($(this));
                    console.error('AJAX error:', error);
                    console.error(xhr)
                    console.error(status)
                }
            });

    }


    function escapeAttr(str) {
        return String(str).replace(/'/g, "\\'");
    }

    function treatmentTableRow(plan,shouldDelete,appointmentId,patientId){
            let actionButton;
            if (shouldDelete){
                actionButton = `<button onclick="removeTP_id('${appointmentId}','${patientId}')" class="btn btn-outline-danger btn-sm">Remove</button>`
            }else{
                actionButton = `<button onclick="updateTP_id('${escapeAttr(plan.treatment_plan_id)}','${escapeAttr(plan.treatment_name)}','${escapeAttr(plan.remaining_appointments)}','${escapeAttr(plan.treatment_price)}','${escapeAttr(plan.treatment_plan_name)}','${escapeAttr(appointmentId)}','${escapeAttr(patientId)}')" class="btn btn-outline-success btn-sm">Add</button>`
            }
            let html = `                
                <tr>
                    <td class="text-center">${plan.treatment_plan_name}</td>
                    <td class="text-center">${plan.treatment_name}</td>
                    <td class="text-center">${plan.remaining_appointments}</td>
                    <td class="text-center">${plan.treatment_price}</td>
                    <td class="text-center">
                    ${actionButton}
                   </td>
                </tr>`
                // on button select, fill in a hidden input field, the appropriate treatmentPlanId
        return html


    }

    function getCorrectTreatmentPlan(selectedObj, tableOfObjs){
        let selectedPlanId = selectedObj[0].treatment_plan_id
        let valu;
        tableOfObjs.forEach(value => {
            if (selectedPlanId != value.treatment_plan_id) {
                return
            }else{
                valu = value
            }
        });
        return valu
    }

// belongs here
    function populateTreatmentsFromPatient(patientId,appointmentId, pageString){
        $.ajax({
                type: "POST",
                url: `${BASE_URL}/src/ajax/treatmentPlanRequest.php`,
                data: {"patient_id":patientId,"appointment_id":appointmentId}, // turns form fields into query string
                dataType: 'json',
                success: function(response) {
                    let tbody = $("#patientTreatmentPlanData").find("tbody")
                    tbody.empty()

                    // if one is already selected from treatment_history, than only display that one.
                    if (!response["select_plan"]){
                        // don't let the receptionist edit the appointment
                        response["treatment_plans"].forEach(plan =>{
                            tbody.append(treatmentTableRow(plan,false,appointmentId,patientId));
                        })

                    }else{
                        // only get the treatment plan info from the correct treatment plan
                        let plan = response["select_plan"][0]
                        // use this only for the appoinmtnet number, if the appointment number, if there is none,
                        // than use 0 for remaining_appointments
                        let val = getCorrectTreatmentPlan(response["select_plan"],response["treatment_plans"])
                        if(!val){
                            plan.remaining_appointments = 0
                        } else{
                            plan.remaining_appointments = val.remaining_appointments
                        }
                        if (pageString == "Checkout"){
                            let html = `<tr>
                                            <td class="text-center">${plan.treatment_plan_name}</td>
                                            <td class="text-center">${plan.treatment_name}</td>
                                            <td class="text-center">${plan.remaining_appointments}</td>
                                            <td class="text-center">${plan.treatment_price}</td>
                                            <td class="text-center">
                                            
                                            </td>
                                        </tr>`
                            tbody.append(html)
                        }else{
                            tbody.append(treatmentTableRow(plan,true,appointmentId,patientId))

                        }
                        // update the treatment_plan_id
                        if(val?.treatment_plan_id){
                            $("#hidden_tp_id").val(val.treatment_plan_id)

                        }
                    }

                },
                error: function(xhr, status, error) {
                    console.log($(this));
                    console.error('AJAX error:', error);
                    console.error(xhr)
                    console.error(status)
                }
            });

    }


    function populateTreatments(object){
        $("#treatmentRecipt").empty()
        $("#treatmentRecipt").append(treatmentRow(object));
    }


    



    //trying to figure out the flow
    //user clicks a button.
    //appropriate data flows to page.

    //if a patient has a treatmentplan, that value should automatically be selected.
    //however if one has not been selected for treatment, pull up all of

    //this function runs whenever one of the buttons is clicked
    // belongs here
    function pageContext(pageString,appointmentId,userId){

        // gets the appropriate tab to show
        let myTab = new bootstrap.Tab($('#' + windowDic[pageString])[0]);
        myTab.show();
        // put the id into the post to be sent to the server
        if(pageString == "Schedule"){

            // hides the tabs that don't need to be seen when prescribing an appointment
            changePermissions(pageString)
            return;
        }





        if (pageString =='Checkout'){
            // this fills in the info necesary upon checkout
            
            $.ajax({
                type: "POST",
                url: `${BASE_URL}/src/ajax/checkoutInfo.php`,
                data: {"appointmentId":appointmentId}, // turns form fields into query string
                dataType: 'json',
                success: function(response) {
                    // prescription appointment
                    if(response.resources){

                        // how stockDic is structured ish inside checkout.js, names might be wrong
                        //ex: {resource_name:{"stock_id_#":{quantity:"",sellPoint:""}, amount_per_day:"", day_amount:"", amount_per_day:""}}
                        
                        if (response?.already_submitted){
                            // i need to populate all the values for each medication using resourcse
                            // used table
                            
                            
                            // i need to combine the used resources tables by forms, and combine their, quantity and price
                            populateBoughtMedications(response['resources'])
                            populateAdjustments(response["adjustment_info"])

                            let payment_type_obj =
                                response?.resources?.[0]?.payment_type ??
                                response?.adjustment_info?.[0]?.payment_type ??
                                null;                            // populate the payment_type
                                
                            populatePaymentType(payment_type_obj)
                            // disables the checkout page
                            $(".canDisable").find("input, select, textarea, button").prop("disabled", true);

                        }else{
                            populateMedications(response['resources'])

                            // enables the buttons to be clicked
                            $(".canDisable").find("input, select, textarea, button").prop("disabled", false);

                        }
                        
                        //enable med table to be visible
                        //disable treatment table
                        $("#appointmentTypeTP").html("Treatment Plan Prescribed");
                        if (response['resources'] && Object.entries(response['resources']).length > 0) {
                            $("#medtableinfo").show();
                        }else{
                            $("#medtableinfo").hide();
                        }
                        
                        $("#treatmentinfo").hide();

                        $("#therapistVisited").hide();


                        $("#treatmentType").val("prescription")
                        $("#appointmentTypeView").val("Prescription")


                        if (Array.isArray(response.treatment_info) && response.treatment_info.length > 0) {
                            $("#treatmentinfo").show();
                            populateTreatments(response.treatment_info[0]);
                        }



                    
                    }else{

                        // Hide
                        $("#checkoutMessage").addClass("d-none");
                        // also need to populate the appointment adjustments and disable the
                        // confirmPurchase button
                        // treatment information
                        if (response?.already_submitted){

                            populateAdjustments(response["adjustment_info"])
                            populateTherapist(response["therapistInfo"][0])
                            populateTreatments(response["treatment_info"][0])

                            // populate the payment_type
                          let payment_type_obj =
                                response?.treatment_info?.[0]?.payment_type ??
                                response?.adjustment_info?.[0]?.payment_type ??
                                null;                              // populate the payment_type
                            populatePaymentType(payment_type_obj)

                            // disables the checkout page
                            $(".canDisable").find("input, select, textarea, button").prop("disabled", true);

                            $("#medtableinfo").hide();
                            $("#treatmentinfo").show();
                            $("#therapistVisited").show();
                            calculateRecieptVals()

                            // populate the discount table aswell
                        } else if(response?.treatment_plan_full){
                            // this is if the treatment_plan has been all used up. It won't allow user to check this plan out.
                            $(".canDisable").find("input, select, textarea, button").prop("disabled", true); 
                            $("#medtableinfo").hide();
                            $("#treatmentinfo").hide();
                            $("#therapistVisited").hide();
                            $("#checkoutMessage").removeClass("d-none");

                        }else{
                            $(".canDisable").find("input, select, textarea, button").prop("disabled", false);
                            $("#medtableinfo").hide();
                            $("#treatmentinfo").show();
                            $("#therapistVisited").show();

                            populateTreatments(response["treatment_info"][0])

                            calculateRecieptVals()                            
                        }
                        $("#treatmentType").val("treatment")
                        $("#appointmentTypeView").val("Treatment")
                        $("#appointmentTypeTP").html("Treatment Plan Used");
                    }
                },
                error: function(xhr, status, error) {
                    console.log($(this));
                    console.error('AJAX error:', error);
                    console.error(xhr)
                    console.error(status)
                }
            });



        }




        //automatically have the treatment or prescription button selected
        


        //treatment page will either be the doctor is presribing a new treatment plan
        // or the receptionist is viewing it.

        //this ajax request pulls all of the appointment data and fills in the appropriate fields.
        $.ajax({
                type: "POST",
                url: `${BASE_URL}/src/ajax/appointmentDataRequest.php`,

                data: {"appointmentId":appointmentId}, // turns form fields into query string
                dataType: 'json',
                success: function(response) {
                    response = response[0]


                    //i want the buttons to be disabled during checkout, but everything else 
                    //is accessable
                    //kicks receptionist out from seeing null info
                    if (pageString =='Checkout'){
                        if (response.doctor_id != null || response.appointment_type === "treatment") {
                            let carousel = bootstrap.Carousel.getInstance('#appointmentCarousel')
                                || new bootstrap.Carousel('#appointmentCarousel');
                            carousel.next();
                            
                        }else{
                            alert("No assigned prescription yet")
                            return;
                        }
                    }

                    if (pageString =='Checkin'){
                        if (response.doctor_id == null || response.appointment_type === "treatment") {
                            let carousel = bootstrap.Carousel.getInstance('#appointmentCarousel')
                                || new bootstrap.Carousel('#appointmentCarousel');
                            carousel.next();
                            
                        }else{
                            alert("can't edit after doctor assigned prescription. View patient info upon Checkout")
                            return;
                        }
                    } 


                    
                    if (pageString == 'Addtreatment' && response.doctor_id != null){
                        // console.log("appointment already prescribed, should pull up old appointment data to populate")
                        // console.log(response)
                        pullCurrentPrescriptionData(response.appointment_id)
                    }else{
                        $("#treatmentPlanId").val("")
                    }

   




   // After checking in a patient, make the tab go to the appropriate tab for appointment type
                    // Upon pulling up appointment data and making it editable by the doctor.
                    // console.log(response.appointment_type)
                    if(response.appointment_type != null){
                        //i always want to select the buttona nd then disable it
                        let myTab = new bootstrap.Tab($('#' + windowDic[response.appointment_type]));
                        myTab.show();
                        $('#' + windowDic["treatment"]).prop("disabled",true);
                        $('#' + windowDic["prescription"]).prop("disabled",true);


                        $("#patient_treatment_plans").prop("disabled", true);

                    }
                    
                    // console.log(response);
                    //should get the user info, and all the appointment info
                    // console.log('Server says:', response);
                    changePermissions(pageString)

                    // this populates the patient data of the forms
                    for (const key in idDic) {
                        let formId = idDic[key]
                        // console.log(formId)
                        $("#" + formId).find("form").each(function() {
                            // console.log($(this))
                            const formId = $(this).attr("id") || "";
     
                            //this ignores these forms to fill in the data
                            if (formId.includes("myForm") || formId.includes("addTreatmentForm") || formId.includes("addAssociatedMedForm")|| formId.includes("addPatient")){
                                return;
                            } 
                            $(this).find(":input").each(function() {
                                const name = $(this).attr("name");
                                // let fillin;
                                if (name == 'patientName'){
                                    fillIn = response['first_name'] + " " + response['last_name'];

                                }else if(name=='date'){
                                    fillIn = response['date'].split(" ")[0];
                                }else{
                                    fillIn = response[popInputsDic[name]];
                                }
                                if ($(this).is("input") || $(this).is("textarea")) {
                                    $(this).val(fillIn ?? "");      // set input’s value
                                } else if ($(this).is("button") && $(this).attr("name") != "treatment" && $(this).attr("name") != "prescription") {
                                    $(this).text(fillIn ?? "");     // set button’s inner text
                                }

                            });
                        })
                    } 
                    $("#appointmentId").val(appointmentId);
                    $("#formState").val(pageString);
                    // console.log('pageString',pageString);
                    $("#userId").val(response['user_id']);
                    // console.log($("#userId").val())
                    //treatment_plan info
                    // actual associated treatment information will be populated here

                },
                error: function(xhr, status, error) {
                    console.log($(this));
                    console.error('AJAX error:', error);
                    console.error(xhr)
                    console.error(status)
                }
        });
                        //important for checkin
        populateTreatmentsFromPatient(userId,appointmentId,pageString)


    }

    function settreatmentPrescription(){
        let activeName = null;

        //find which button
        $('#treatment_prescription_toggle button').each(function () {
            if ($(this).hasClass('active')) {
                activeName = $(this).attr('name');
                return
            }
        });
        return activeName;
    }
    function hiddenInput(key,value){
        const input = document.createElement("input");
        input.type = "hidden";
        input.name = key;
        input.value = value;
        return input;
    }



    function prescriptionValidation(inputs){

        const data = inputs.serializeArray();
        let errorString = []
        data.forEach((value, key) => {
            if(value.name == "date" || !popInputsDic[value.name] || value.name == "email" || value.name == "patientName" || value.name == "allergies" || value.name == "notes"
            ){
                return
            }
            if(value.name == "bloodpressure"){
                const regex = /^\d{2,3}\/\d{2,3}$/;
                if (!regex.test(value.value)) {
                    console.log("incorrect")
                    errorString.push("Incorrect / empty blood pressure format, should be ##/##")
                } 
                return
            }

            if(value.name == "reasonForVisit"){
                if (value.value == "") {
                    errorString.push("Reason for visit")
                }
                return
            }

            if (value.value== ""){
                errorString.push(value.name)
            }
        });

        return errorString
    }

    function treatmentValidation(inputs){
        const data = inputs.serializeArray();
        let finalSay = true
        data.forEach(value => {
            if (value.name == "treatment_plan_id" && value.value ==""){
                finalSay = false
            }
        });

        return finalSay
    }

 

    // toggle the patientFilter by making it display upon button click.
    document.addEventListener("DOMContentLoaded", function () {
        const filterArr = $(".patientFilter");
        const buttonArr = $(".patientBtn");
        const undisplayBtn = $(".undisplayPatientFilter");

    
        //depending on appointent state, add buttons. if schedule :checkin and cancel, if checkedin: checkout
    // upon hidden form submission, collect all of the form data that exists in the other forms and 
    // add it to

        $("#hiddenForm").on("submit", function(event){
            // do i need to get the context value
            //collect all of the values that can be collected on the page, and submit them as a post request

            // handle validation

            event.preventDefault();
            const hiddenForm = $(this);
            //clear form before
            hiddenForm.find("input[type=hidden]").remove();

            hiddenForm[0].appendChild(hiddenInput('appointmentType',settreatmentPrescription()));

            $("form").each((index, form) =>{
                //filter out self as form
                if (form.id =="hiddenForm" || form.id == "1myForm" || form.id == "2myForm" || form.id == "addTreatmentForm"){
                    return;
                }
                const formData = new FormData(form);
                formData.forEach((value,key)=>{
                    input = hiddenInput(key,value)
                    hiddenForm[0].appendChild(input);
                })
            })
            
            // what validations needed
            // when submitting prescription, need to make sure those values are filled in
            // let isPrescription;
            if ($('#prescription-tab').is('.active')) {
                let shouldSubmit = prescriptionValidation(hiddenForm)
                if (shouldSubmit.length > 0){
                    let errorString = ""
                    shouldSubmit.forEach((val) =>{
                        errorString += val + "\n"
                    })
                    alert("Not all information is entered. Please enter the following: \n\n" + errorString)
                    return
                }
            } else if($('#therapist-tab').is('.active')) {
                let shouldSubmit = treatmentValidation(hiddenForm)
                if (!shouldSubmit){
                    alert("Missing selected treatment")
                    return
                }
            } else if (!$('#therapist-tab').is('.active') && !$('#prescription-tab').is('.active') && $("#formState").val() == "Checkin"){
                alert("select an appointment type")
                return
            }

            hiddenForm[0].submit();        

        });





    // do an ajax request to the server for patient information upon patient checkout
    // reload the page to filter information



        // buttonArr.each(function(){
        //     $(this).on("click", function(){
        //         const id = $(this).data("id");  // gets value of data-id
        //         // get the filter component that matches the button id 
        //         let correctDisplay = returnAppropriateIdElement(filterArr,id)

        //         // let display = correctDisplay[0].style.display
        //         if (correctDisplay[0].style.display === "none" || correctDisplay[0].style.display === "") {
        //             correctDisplay[0].style.display = "block";
        //         } else {
        //             correctDisplay[0].style.display = "none";
        //         }
        //     });
        // });

        // undisplayBtn.each(function(){
        //     $(this).on("click", function(){
        //         filterArr.each(function(){
        //             $(this)[0].style.display = "none";
        //         }); 
        //     });

        // })

        if (roleId == 2){
            // set up polling data
        fetchUpdates();
        setInterval(fetchUpdates, 10000);
        }
    });

    // });

// i think this belongs to the doctors add treatment page, but not sure
// handles the search filter stuff
$("#medSearch").on("input", function () { 
    let value = $(this).val().toLowerCase(); 
    
    $("#medList .dropdown-item").each(function () { 
        $(this).toggle($(this).text().toLowerCase().includes(value)); 
    }); 
}); 

// i think this belongs to the doctors add treatment page, but not sure
$("#medList").on("click", ".dropdown-item", function () { 
    let text = $(this).text().trim(); $("#medSearch").val(text);  
    $(".dropdown-toggle").dropdown("hide"); 
});




//  this displays the buttons to submit or to not submit that particular form data
$('#appointmentnav-tab, #appointmentnav-tab1,#appointmentnav-tab2').on('shown.bs.tab', function (e) {
    let pageString = $("#formState").val();
    if ((windowDic[pageString] == null || windowDic[pageString]==$(e.target).attr('id')) && $(e.target).attr('id') != "appointmentnav-tab2" ){
        $("#cancelFormBtn").show()
        $("#addFormBtn").show()
 
    }else{
        $("#cancelFormBtn").hide()
        $("#addFormBtn").hide()
    }
});

// polling data information

let polling = false;

function UpdateAppointmentInformation(){

    let appointmentContainer = $("#appointmentsDisplayTable").find("tbody")

    // get the data from the server with ajax 
    $.ajax({
            type: "POST",
            url: `${BASE_URL}/src/ajax/fetchDoctorAppointments.php`,
            data: {}, // turns form fields into query string
            dataType: 'json',
            success: function(doctorAppointmentInformation) {
                appointmentContainer.empty()
                Object.entries(doctorAppointmentInformation).forEach(function([key, value], index){
                    appointmentContainer.append(appointmentsElement(value, roleId))
                })
            },
            error: function(xhr, status, error) {
                console.log($(this));
                console.error('AJAX error:', error);
                console.error(xhr)
                console.error(status)
            }
        }).done(function (res) {
        }).always(function () {
            polling = false;
        });;
    
}

function fetchUpdates() {
    if (polling) return;
    polling = true;
    UpdateAppointmentInformation()
}


function appointmentsElement(record, roleId) {
    // Status labels and colors
    const statusLabels = ["Scheduled", "Checked-In", "Checked-Out", "Cancelled"];
    const statusColors = ["secondary", "primary", "success", "danger"];

    const state = parseInt(record.appointment_state) || 0;
    const statusLabel = statusLabels[state] || "Unknown";
    const statusColor = statusColors[state] || "secondary";

    // Format date (YYYY-MM-DD)
    const date = new Date(record.date).toISOString().split('T')[0];

    const appointmentId = record.appointment_id;
    const userId = record.user_id;

    // Build action buttons based on role and state
    let buttons = "";

    if (roleId === 3) { // doctor/admin
        if (state === 0) { // Scheduled
            buttons += `
            <div class="d-flex align-items-center">
                <button title="Check In" value="${appointmentId}" data-bs-target="#appointmentCarousel" data-bs-slide="next" onclick="pageContext('Checkin', ${appointmentId}, ${userId})" class="btn btn-sm btn-outline-primary me-1">
                    <i class="bi bi-pencil-square"></i>
                </button>
                <form method="post" class="mb-0">
                    <input type="hidden" name="appointment_id" value="${appointmentId}">
                    <button title="Cancel" class="btn btn-sm btn-outline-danger me-1" type="submit" name="cancel_appointment">
                        <i class="bi bi-trash"></i>
                    </button>
                </form>
            </div>`;
        } else if (state === 1) { // Checked-In
            buttons += `
                <button title="Edit Check In" value="${appointmentId}" data-bs-slide="next" onclick="pageContext('Checkin', ${appointmentId}, ${userId})" class="btn btn-sm btn-outline-primary me-1">
                    <i class="bi bi-pencil-square"></i>
                </button>
                <button title="Check Out" value="${appointmentId}" onclick="pageContext('Checkout', ${appointmentId}, ${userId})" class="btn btn-sm btn-outline-success">
                    <i class="bi bi-check"></i>
                </button>`;
        } else if (state === 2) { // Checked-Out
            buttons += `
                <button title="Edit/View Check Out" value="${appointmentId}" data-bs-target="#appointmentCarousel" data-bs-slide="next" onclick="pageContext('Checkout', ${appointmentId}, ${userId})" class="btn btn-sm btn-outline-success">
                    <i class="bi bi-check"></i>
                </button>`;
        }
        // Cancelled (3) → no buttons
    } else { // receptionist/other role
        buttons += `
            <button title="Prescribe" value="${appointmentId}" data-bs-target="#appointmentCarousel" data-bs-slide="next" onclick="pageContext('Addtreatment', ${appointmentId}, ${userId})" class="btn btn-sm btn-outline-primary me-1">
                <i class="bi bi-pencil-square"></i>
            </button>`;
    }

    // Build table row
    const tr = document.createElement("tr");
    tr.innerHTML = `
        <td><strong>${date}</strong><br></td>
        <td>${record.user_name}</td>
        <td>${record.appointment_type}</td>
        <td>${
            record.doctor_name 
                ? `Dr. ${record.doctor_name}` 
                : (record.therapist_name 
                    ? record.therapist_name 
                    : "N/A")
        }</td>        
        <td><span class="badge bg-${statusColor}">${statusLabel}</span></td>
        <td>${buttons}</td>
    `;
    return tr;
}


// const bpInput = document.querySelector('input[name="bloodpressure"]');



