// UiCore Animate waits for DOMContentLoaded, which has passed by the time Elementor
// starts. So it's sent again once Elementor is ready.
window.addEventListener('elementor/frontend/init', function () {
    window.dispatchEvent(new Event('DOMContentLoaded', { bubbles: true, cancelable: true }));
});
