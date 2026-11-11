const bazaarDeadlines = Array.from(document.querySelectorAll('[data-ec-bazaar-deadline]'));
if (bazaarDeadlines.length > 0) {
    function updateBazaarDeadlines() {
        const now = Math.floor(Date.now() / 1000);
        for (const element of bazaarDeadlines) {
            const remaining = Number(element.dataset.ecBazaarDeadline) - now;
            if (remaining <= 0) {
                element.textContent = 'Encerrado';
                continue;
            }
            const days = Math.floor(remaining / 86400);
            const hours = Math.floor((remaining % 86400) / 3600);
            const minutes = Math.floor((remaining % 3600) / 60);
            const seconds = remaining % 60;
            element.textContent = `${days}d ${hours}h ${minutes}m ${seconds}s`;
        }
    }
    updateBazaarDeadlines();
    window.setInterval(updateBazaarDeadlines, 1000);
}
