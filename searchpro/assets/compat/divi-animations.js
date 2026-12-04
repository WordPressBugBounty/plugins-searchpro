// Divi keeps animated modules hidden until its theme script runs. BerqWP holds that
// script back, so the animations start here, when each module comes into view.
document.addEventListener('DOMContentLoaded', function () {
    if (typeof et_animation_data === 'undefined' || !Array.isArray(et_animation_data)) {
        return;
    }

    var classes = ['et_animated', 'et-waypoint', 'animated', 'animating', 'infinite', 'fade', 'fadeTop', 'fadeRight',
        'fadeBottom', 'fadeLeft', 'slide', 'slideTop', 'slideRight', 'slideBottom', 'slideLeft', 'bounce', 'bounceTop',
        'bounceRight', 'bounceBottom', 'bounceLeft', 'zoom', 'zoomTop', 'zoomRight', 'zoomBottom', 'zoomLeft', 'flip',
        'flipTop', 'flipRight', 'flipBottom', 'flipLeft', 'fold', 'foldTop', 'foldRight', 'foldBottom', 'foldLeft',
        'roll', 'rollTop', 'rollRight', 'rollBottom', 'rollLeft'];

    // The starting position, Divi's animation moves the module from here to its place
    function startTransform(type, direction, intensity) {
        if (type === 'slide') {
            var distance = intensity * 2;
            if (direction === 'top') return 'translate3d(0, -' + distance + '%, 0)';
            if (direction === 'right') return 'translate3d(' + distance + '%, 0, 0)';
            if (direction === 'bottom') return 'translate3d(0, ' + distance + '%, 0)';
            if (direction === 'left') return 'translate3d(-' + distance + '%, 0, 0)';
        }
        if (type === 'zoom') {
            return 'scale(' + (1 - intensity / 100) + ')';
        }
        if (type === 'flip') {
            var angle = Math.ceil(0.9 * intensity);
            if (direction === 'right') return 'perspective(2000px) rotateY(' + angle + 'deg)';
            if (direction === 'left') return 'perspective(2000px) rotateY(' + angle + 'deg)';
            if (direction === 'top') return 'perspective(2000px) rotateX(' + angle + 'deg)';
            if (direction === 'bottom') return 'perspective(2000px) rotateX(' + angle + 'deg)';
        }
        return '';
    }

    function animate(element, data) {
        if (element.classList.contains('et_had_animation')) {
            return;
        }

        var name = classes.find(function (c) { return data.style.indexOf(c) !== -1; });
        if (name) {
            var direction = (data.style.match(/(Top|Right|Bottom|Left)$/) || ['', ''])[1].toLowerCase();
            element.style.animationDuration = data.duration;
            element.style.animationDelay = data.delay;
            element.style.animationTimingFunction = data.speed_curve;
            element.style.opacity = data.starting_opacity;
            element.style.transform = startTransform(data.style.replace(/(Top|Right|Bottom|Left)$/, ''), direction, parseInt(data.intensity, 10));
            element.classList.add('et_animated', 'et_is_animating', name, 'et_had_animation');

            // Clean up once it's done, like Divi does
            setTimeout(function () {
                if (!element.classList.contains('infinite')) {
                    element.classList.remove.apply(element.classList, classes);
                    element.style.animationDelay = '';
                    element.style.animationDuration = '';
                    element.style.animationTimingFunction = '';
                    element.style.opacity = '';
                    element.style.transform = '';
                    element.classList.add('had_animation');
                }
            }, parseInt(data.duration, 10) + parseInt(data.delay, 10));
        }

        element.classList.add('et-animated');
    }

    var observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (!entry.isIntersecting) {
                return;
            }
            var data = et_animation_data.find(function (d) { return entry.target.classList.contains(d.class); });
            if (data) {
                animate(entry.target, data);
            }
            observer.unobserve(entry.target);
        });
    }, { threshold: 0.1 });

    et_animation_data.forEach(function (data) {
        Array.prototype.forEach.call(document.getElementsByClassName(data.class), function (element) {
            observer.observe(element);
        });
    });
});
