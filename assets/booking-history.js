document.addEventListener('DOMContentLoaded', () => {
    const status = document.querySelector(
        'select[name="booking_status"]'
    );

    if (status && status.form) {
        status.addEventListener('change', () => {
            status.form.requestSubmit();
        });
    }
});