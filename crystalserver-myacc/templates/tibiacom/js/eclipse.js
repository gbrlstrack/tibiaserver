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
    document.querySelectorAll('[data-eclipse-sidebar-sprite]').forEach(image => {
        const hide = () => { image.hidden = true; };
        image.addEventListener('error', hide, { once: true });
        if (image.complete && image.naturalWidth === 0) hide();
    });
    document.querySelectorAll('.eclipse-opentibialist-frame').forEach(frame => {
        // Keep the external widget's fixed viewport and scale the whole card to fit.
        const fit = () => frame.style.setProperty('--embed-scale', Math.min(1, frame.clientWidth / 300));
        fit();
        if ('ResizeObserver' in window) {
            new ResizeObserver(fit).observe(frame);
        } else {
            window.addEventListener('resize', fit);
        }
    });
})();
