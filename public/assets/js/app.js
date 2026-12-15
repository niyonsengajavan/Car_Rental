document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
});

const bookingForm = document.querySelector('#booking-form');
if (bookingForm) {
    const pickup = bookingForm.querySelector('[name="pickup_date"]');
    const returned = bookingForm.querySelector('[name="return_date"]');
    const estimate = document.querySelector('#price-estimate');
    const dailyPrice = Number(estimate.dataset.dailyPrice);
    const updateEstimate = () => {
        if (!pickup.value || !returned.value || returned.value <= pickup.value) {
            estimate.textContent = 'Select valid dates to calculate';
            return;
        }
        const days = Math.round((Date.parse(`${returned.value}T00:00:00`) - Date.parse(`${pickup.value}T00:00:00`)) / 86400000);
        estimate.textContent = `${days} day${days === 1 ? '' : 's'} · $${(days * dailyPrice).toFixed(2)}`;
    };
    pickup.addEventListener('change', () => {
        if (pickup.value) {
            const nextDay = new Date(`${pickup.value}T00:00:00`);
            nextDay.setDate(nextDay.getDate() + 1);
            returned.min = nextDay.toISOString().slice(0, 10);
            if (returned.value && returned.value <= pickup.value) returned.value = '';
        }
        updateEstimate();
    });
    returned.addEventListener('change', updateEstimate);
}
