// Divi shows a different image per device (phone, tablet, desktop) and picks it with
// its theme script. BerqWP holds that script back, so images on the first screen are picked here.
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('img.et_multi_view_hidden_image').forEach(function (img) {
        // A hidden image has no size, so the first ancestor that has one is checked instead
        var box = img.parentElement;
        while (box && box !== document.body && !(box.offsetWidth && box.offsetHeight)) {
            box = box.parentElement;
        }
        if (!box || !berqwpInView(box)) {
            return;
        }

        try {
            var attrs = (JSON.parse(img.dataset.etMultiView).schema || {}).attrs || {};
            var width = window.innerWidth;
            var view = (width <= 767 && attrs.phone && attrs.phone.src) ? attrs.phone
                : (width <= 980 && attrs.tablet && attrs.tablet.src) ? attrs.tablet
                : attrs.desktop;

            if (!view || !view.src) {
                return;
            }

            img.src = view.src;
            if (view.alt !== undefined) {
                img.alt = view.alt;
            }
            img.classList.add('et_multi_view_swapped', 'et_multi_view__hover_selector', 'et_multi_view_image__loaded');
            img.classList.remove('et_multi_view_hidden_image');
        } catch (e) {}
    });
});
