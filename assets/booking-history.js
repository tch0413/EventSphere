document.addEventListener('change',event=>{if(event.target.matches('select[name="booking_status"]'))event.target.form?.requestSubmit();});
