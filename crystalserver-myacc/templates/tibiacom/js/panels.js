/* Keep panel text and actions usable when an external image is unavailable. */
document.addEventListener('error', function (event) {
    var image = event.target;
    if (image instanceof HTMLImageElement && image.closest('#Themeboxes .side-panel')) {
        image.hidden = true;
    }
}, true);
