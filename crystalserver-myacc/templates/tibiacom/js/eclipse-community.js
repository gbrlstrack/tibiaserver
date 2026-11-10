document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-community-copy]');
    if (!button) return;

    const input = document.getElementById(button.dataset.communityCopy);
    const status = button.closest('.ec-community-signature').querySelector('[data-community-copy-status]');
    if (!input || !status) return;

    try {
        await navigator.clipboard.writeText(input.value);
        status.textContent = 'Código copiado.';
    } catch {
        input.focus();
        input.select();
        status.textContent = 'Código selecionado. Copie com o atalho do teclado ou pelo menu do dispositivo.';
    }
});
