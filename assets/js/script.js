document.addEventListener('DOMContentLoaded', function() {
    const productSelect = document.getElementById('bs_yookassa_product');
    const amountInput = document.getElementById('bs_yookassa_amount');
    const purposeInput = document.getElementById('bs_yookassa_purpose');

    if (productSelect && amountInput) {
        productSelect.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            
            if (selectedOption.hasAttribute('data-price')) {
                amountInput.value = selectedOption.getAttribute('data-price');
            }

            const prodName = selectedOption.getAttribute('data-name');
            if (prodName && purposeInput && !purposeInput.value) {
                purposeInput.value = 'Оплата за ' + prodName;
            }
        });
    }
});