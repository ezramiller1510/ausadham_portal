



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

function addPatient(userId, first_name,last_name,btn){
    // let addPatientButtonId = componentId;
    let parentForm = $(btn).closest('form');

    let patientSearchComponent = parentForm.find(".patientSearchComponent");
    let patientSearch = parentForm.find(".patientSearch");
    let patientList = parentForm.find(".patientList");
    let patientTable = parentForm.find(".patientTable");
    let patientBtn = parentForm.find(".patientBtn");
    let patientIdHolder = parentForm.find(".patientIdHolder");

    // only certian cases patientName
    let patientName = parentForm.find("#patientName")



    const filterArr = $(".patientFilter");
    
    // console.log(valChange)
    // btn.innerHTML = first_name + " " + last_name;
    // btn.text(first_name + " " + last_name);
    patientIdHolder.val(userId);
    patientBtn.text(first_name + " " + last_name);

    if (patientName){
        console.log(patientName)
        console.log("patient name set", first_name,last_name)
        patientName.val(first_name + " " + last_name)
        console.log(patientName.val())
    }else{
        console.log("no patient name")
    }

    // back out of block
    patientSearch.show();
    patientList.hide();
    patientTable.find("tbody").empty();

    // get the filter component that matches the button id 
    patientIdHolder.hide();

    if (!document.getElementById('patientSearchFlag')) {
        patientSearchComponent.hide()
    }


}


$(".patientBtn").on("click",function(event){
    event.preventDefault();
    
})




$(".patientSearchComponent").each(function() {

    const parentForm = $(this).closest('form');

    // Elements inside this form/component
    const patientSearchComponent = $(this);
    const patientSearch = parentForm.find(".patientSearch");
    const patientList = parentForm.find(".patientList");
    const patientTable = parentForm.find(".patientTable");
    const patientBtn = parentForm.find(".patientBtn");
    const submitBtn = parentForm.find(".submitBtn");
    const exitBtn = parentForm.find(".returnPatientSearch");
    const loadMoreBtn = parentForm.find(".loadMoreBtn")
    
    // Load more button click
    patientSearchComponent.off("click").on("click", ".loadMoreBtn", function() {
        fetchPatients(false);
    });
    //pagination pulling
    let offset = 0;       // starting point
    const limit = 10;     // rows per request

    function fetchPatients(reset = false) {
        if (reset) offset = 0; // reset for new search

        const formData = parentForm.serialize() + `&limit=${limit}&offset=${offset}`;
        console.log(offset)
        $.ajax({
            type: "POST",
            url: `${BASE_URL}/src/ajax/patientSearch.php`,
            data: {formData:formData,amountToPull:(offset+limit)},
            dataType: "json",
            success: function(response) {


                if (reset) patientTable.find("tbody").empty(); // clear old rows on new search
                patientTable.find("tbody").empty();
                response.forEach(row => {
                    patientTable.find("tbody").append(`
                        <tr>
                            <td>${row['first_name']}</td>
                            <td>${row['last_name']}</td>
                            <td>${row['dob']}</td>
                            <td>${row['email']}</td>
                            <td>${row['phone']}</td>
                            <td>${row['gender']}</td>
                            <td>
                                <button value="${row['user_id']}" 
                                    onclick="addPatient('${row['user_id']}','${row['first_name']}','${row['last_name']}',this)" 
                                    class="btn btn-sm btn-primary addPatient">Select</button>
                            </td>
                        </tr>
                    `);
                });

                // Show “Load more” if we got as many rows as the limit
                if (response.length === limit) {
                    loadMoreBtn.show();
                } else {
                    loadMoreBtn.hide(); // no more rows
                }

                offset += limit//response.length; // increase offset for next fetch
            },
            error: function(xhr, status, error) {
                console.error("AJAX error:", error);
            }
        });
    } 




    // // Exit button
    exitBtn.off("click").on("click", function() {
        patientSearch.show();
        patientList.hide();
        patientTable.find("tbody").empty();
        offset = 0;
    });

    // Open patient component
    patientBtn.off("click").on("click", function(event) {
        console.log("please click once")
        patientSearchComponent.show();
        patientTable.find("tbody").empty();
    });

    // // Hide filter
    parentForm.find(".undisplayPatientFilter").on("click", function() {
        patientSearchComponent.hide();
    });

    // Find patient
    patientSearchComponent.find(".findPatient").off("click").on("click", function(event) {
        console.log("patient component")

        event.preventDefault();

        patientSearch.hide();
        patientList.show();

        fetchPatients()
    });


});