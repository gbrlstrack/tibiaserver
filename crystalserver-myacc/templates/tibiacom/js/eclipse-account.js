document.querySelectorAll('form[data-account-password-confirm]').forEach((form) => {
    const password = form.querySelector('#passor');
    const confirmation = form.querySelector('#passor2');

    function validateConfirmation() {
        const mismatch = confirmation.value !== '' && confirmation.value !== password.value;
        confirmation.setCustomValidity(mismatch ? 'As senhas precisam ser iguais.' : '');
    }

    password.addEventListener('input', validateConfirmation);
    confirmation.addEventListener('input', validateConfirmation);
    form.addEventListener('submit', (event) => {
        validateConfirmation();
        if (!confirmation.reportValidity()) {
            event.preventDefault();
        }
    });
});
