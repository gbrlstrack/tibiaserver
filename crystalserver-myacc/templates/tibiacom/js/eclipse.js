(() => {
    'use strict';
    const toggle = document.querySelector('.eclipse-mobile-toggle');
    const navigation = document.getElementById('eclipse-navigation');
    const mobile = window.matchMedia('(max-width: 767px)');
    if (toggle && navigation) {
        // Keep navigation visible when JavaScript is unavailable.
        const sync = () => {
            navigation.hidden = mobile.matches && toggle.getAttribute('aria-expanded') !== 'true';
        };
        toggle.addEventListener('click', () => {
            toggle.setAttribute('aria-expanded', String(toggle.getAttribute('aria-expanded') !== 'true'));
            sync();
        });
        navigation.addEventListener('keydown', event => {
            if (event.key === 'Escape' && mobile.matches) {
                toggle.setAttribute('aria-expanded', 'false');
                toggle.focus();
                sync();
            }
        });
        mobile.addEventListener('change', sync);
        sync();
    }
    document.querySelectorAll('.eclipse-boosted img').forEach(image => {
        image.addEventListener('error', () => { image.hidden = true; });
    });
})();
