// Elementor hides elements with an entrance animation (elementor-invisible) until its own
// script runs. BerqWP holds that script back, so the animations on the first screen start here.
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.elementor-element[data-settings]').forEach(function (element) {
        if (!berqwpInView(element)) {
            return;
        }

        var settings;
        try {
            settings = JSON.parse(element.getAttribute('data-settings'));
        } catch (e) {
            return;
        }

        element.classList.remove('elementor-invisible');

        var animation = settings._animation || settings.animation;
        if (animation) {
            element.classList.add('animated');
            setTimeout(function () {
                element.classList.add(animation);
            }, settings._animation_delay || 0);

            // So Elementor doesn't run the same animation again once it loads
            delete settings._animation;
            delete settings.animation;
        }

        // Background slideshows show their first slide right away
        if (settings.background_background === 'slideshow' && settings.background_slideshow_gallery && settings.background_slideshow_gallery[0]) {
            element.style.backgroundImage = 'url(' + settings.background_slideshow_gallery[0].url + ')';
            element.style.backgroundSize = 'cover';
            element.style.backgroundPosition = 'center';
        }

        element.setAttribute('data-settings', JSON.stringify(settings));
    });
});
