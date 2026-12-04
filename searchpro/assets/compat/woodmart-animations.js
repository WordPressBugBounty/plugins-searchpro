// Woodmart starts its animations on page load, which has passed by the time BerqWP loads
// the theme scripts. So they're started once the scripts have loaded.
window.addEventListener('berqwp_after_delay_js_loaded', function () {
    if (window.woodmartThemeModule && typeof woodmartThemeModule.animations === 'function') {
        woodmartThemeModule.animations();
    }
});
