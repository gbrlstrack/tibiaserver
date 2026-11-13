const bazaarDeadlines = Array.from(document.querySelectorAll('[data-ec-bazaar-deadline]'));
// Move tooltips outside the panel so its overflow cannot clip them.
let activeItemTooltip = null;
function hideItemTooltip() {
    if (activeItemTooltip) activeItemTooltip.hidden = true;
    activeItemTooltip = null;
}
document.querySelectorAll('.ec-bazaar-item[aria-describedby]').forEach(item => {
    const tooltip = document.getElementById(item.getAttribute('aria-describedby'));
    if (!tooltip) return;
    document.body.appendChild(tooltip);
    function show() {
        hideItemTooltip();
        tooltip.hidden = false;
        activeItemTooltip = tooltip;
        const rect = item.getBoundingClientRect();
        const left = Math.max(8, Math.min(rect.left, window.innerWidth - tooltip.offsetWidth - 8));
        const top = rect.bottom + 8 + tooltip.offsetHeight <= window.innerHeight - 8
            ? rect.bottom + 8 : Math.max(8, rect.top - tooltip.offsetHeight - 8);
        tooltip.style.left = `${left}px`;
        tooltip.style.top = `${top}px`;
    }
    item.addEventListener('mouseenter', show);
    item.addEventListener('mouseleave', hideItemTooltip);
    item.addEventListener('focus', show);
    item.addEventListener('blur', hideItemTooltip);
});
document.addEventListener('keydown', event => { if (event.key === 'Escape') hideItemTooltip(); });
window.addEventListener('scroll', hideItemTooltip, true);
window.addEventListener('resize', hideItemTooltip);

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
