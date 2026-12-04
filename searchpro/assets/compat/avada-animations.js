// Avada keeps animated elements hidden and sets lazy backgrounds with its theme script.
// BerqWP holds that script back, so the first screen is shown here.
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-bg]').forEach(function (element) {
        if (berqwpInView(element)) {
            element.style.backgroundImage = 'url(' + element.getAttribute('data-bg') + ')';
        }
    });

    document.querySelectorAll('.fusion-animated').forEach(function (element) {
        if (berqwpInView(element)) {
            element.style.visibility = 'visible';
            element.style.animationName = element.getAttribute('data-animationtype');
            element.style.animationDuration = element.getAttribute('data-animationduration') + 's';
            element.style.animationDelay = element.getAttribute('data-animationdelay') + 's';
        }
    });
});
