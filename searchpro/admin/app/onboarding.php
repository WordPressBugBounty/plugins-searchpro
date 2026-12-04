<?php
/**
 * The first run after installing, from the design's onboarding: test, choose, finish.
 * admin/js/onboarding.js moves between the steps.
 */

if (!defined('ABSPATH')) exit;

$logo = berqwp_logo();
$state = \BerqWP\Admin\Onboarding::state();
$premium_installed = defined('BERQWP_PREMIUM_VERSION');
$connected = \BerqWP\License::is_valid();
// Back from berqwp.com without a license, so the Premium step again with the reason
$connect_error = $state === 'done' ? '' : \BerqWP\Admin\Onboarding::connect_error();
$start = $state === 'done' ? 'done' : ($connect_error !== '' ? 'premium' : 'test');

$meters = [
    'none' => [__('No optimization', 'searchpro'), __('Your site today', 'searchpro')],
    'basic' => [sprintf(/* translators: %s: plugin name */ __('%s Basic', 'searchpro'), berqwp_plugin_name()), __('Free version', 'searchpro')],
    'premium' => [berqwp_premium_name(), __('Fastest version', 'searchpro')],
];
$metrics = [
    'lcp' => __('Largest Contentful Paint', 'searchpro'),
    'tbt' => __('Total Blocking Time', 'searchpro'),
    'si' => __('Speed Index', 'searchpro'),
    'cls' => __('Cumulative Layout Shift', 'searchpro'),
];
$features = [
    [__('Page cache and preload', 'searchpro'), true],
    [__('Lazy load images, videos and iframes', 'searchpro'), true],
    [__('Self-host external assets', 'searchpro'), true],
    [__('Remove unused CSS', 'searchpro'), false],
    [__('Delay JavaScript until interaction', 'searchpro'), false],
    [sprintf(/* translators: %s: plugin name */ __('%s CDN and WebP or AVIF images', 'searchpro'), berqwp_plugin_name()), false],
];
?>
<div class="bwp-onb" data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce(\BerqWP\Admin\App::NONCE)); ?>" data-api="<?php echo esc_url(\BerqWP\License::api()); ?>" data-pagespeed-key="<?php echo esc_attr(\BerqWP\Admin\Onboarding::PAGESPEED_KEY); ?>" data-start="<?php echo esc_attr($start); ?>" data-dashboard="<?php echo esc_url(admin_url('admin.php?page=berqwp')); ?>" data-i18n="<?php echo esc_attr(wp_json_encode([
    /* translators: %s: step number */
    'step' => __('Step %s of 3', 'searchpro'),
    'testingNow' => __('testing now', 'searchpro'),
    'testsDone' => __('All tests complete. Opening your results…', 'searchpro'),
    'failed' => __('Something went wrong. Please try again.', 'searchpro'),
    'notCached' => sprintf(/* translators: %s: plugin name */ __('%s couldn’t cache your homepage yet, so the test can’t run. You can skip it and check the Dashboard later.', 'searchpro'), berqwp_plugin_name()),
])); ?>">
    <div class="bwp-onb-bar" aria-hidden="true"><span data-onb-bar></span></div>
    <header class="bwp-onb-header">
        <img src="<?php echo esc_url($logo); ?>" width="111" height="30" alt="<?php echo esc_attr(berqwp_plugin_name()); ?>">
        <span data-onb-step-label></span>
    </header>

    <!-- Step 1: the test -->
    <main class="bwp-onb-step bwp-onb-test" data-onb-step="test" hidden>
        <span class="bwp-onb-kicker"><?php esc_html_e('Mobile PageSpeed test · berqwp.com', 'searchpro'); ?></span>
        <h1><?php esc_html_e('How fast can your site get?', 'searchpro'); ?></h1>
        <p><?php echo esc_html(sprintf(/* translators: 1: plugin name, 2: plugin name with Premium */ __('We\'re testing your site with no optimization, with %1$s Basic and with %2$s. You\'ll see all three scores side by side.', 'searchpro'), berqwp_plugin_name(), berqwp_premium_name())); ?></p>
        <div class="bwp-onb-meters">
            <?php foreach ($meters as $key => [$name, $sub]) { ?>
                <div class="bwp-onb-meter is-wait" data-meter="<?php echo esc_attr($key); ?>">
                    <div class="bwp-onb-ring"><svg viewBox="0 0 100 100" aria-hidden="true"><circle class="bwp-onb-track" cx="50" cy="50" r="44"></circle><circle class="bwp-onb-fill" cx="50" cy="50" r="44"></circle></svg><span data-score>?</span></div>
                    <span class="bwp-onb-meter-name<?php echo $key === 'premium' ? ' is-premium' : ''; ?>"><?php echo esc_html($name); ?></span>
                    <span class="bwp-onb-meter-sub" data-sub="<?php echo esc_attr($sub); ?>"><?php echo esc_html($sub); ?></span>
                </div>
            <?php } ?>
        </div>
        <div class="bwp-onb-pill" data-onb-pill><span aria-hidden="true"></span><span data-onb-pill-text><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Takes about a minute. Your homepage address goes to Google PageSpeed and %s to run the test.', 'searchpro'), berqwp_plugin_name())); ?></span></div>
        <div class="bwp-onb-error" data-onb-error hidden>
            <p data-onb-error-text></p>
        </div>
        <?php // Always there, the customer never has to wait for the test ?>
        <button type="button" class="bwp-onb-link" data-onb-go="results"><?php esc_html_e('Skip the test', 'searchpro'); ?></button>
    </main>

    <!-- Step 2: the results -->
    <main class="bwp-onb-step bwp-onb-results" data-onb-step="results" hidden>
        <span class="bwp-onb-kicker"><?php esc_html_e('Your results are in', 'searchpro'); ?></span>
        <h1 data-onb-headline data-text="<?php echo esc_attr(sprintf(/* translators: 1: score today, 2: score with Premium, 3: plugin name */ __('Your site scores %1$s today. %3$s takes it to %2$s.', 'searchpro'), '%1$s', '%2$s', berqwp_premium_name())); ?>"><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Pick how %s speeds up your site', 'searchpro'), berqwp_plugin_name())); ?></h1>
        <p><?php esc_html_e('Mobile PageSpeed, tested on your homepage just now.', 'searchpro'); ?></p>
        <div class="bwp-onb-table-wrap">
            <table class="bwp-onb-table">
                <thead>
                    <tr>
                        <td></td>
                        <?php foreach ($meters as $key => [$name]) { ?>
                            <th scope="col" class="<?php echo $key === 'premium' ? 'is-premium' : ''; ?>">
                                <?php if ($key === 'premium') { ?><span class="bwp-onb-badge"><?php esc_html_e('Recommended', 'searchpro'); ?></span><?php } ?>
                                <span><?php echo esc_html($name); ?></span>
                                <span class="bwp-onb-ring is-small"><svg viewBox="0 0 100 100" aria-hidden="true"><circle class="bwp-onb-track" cx="50" cy="50" r="44"></circle><circle class="bwp-onb-fill" cx="50" cy="50" r="44" data-ring="<?php echo esc_attr($key); ?>"></circle></svg><span data-result-score="<?php echo esc_attr($key); ?>">–</span></span>
                                <span class="bwp-onb-price"><?php echo esc_html(['none' => __('Your site today', 'searchpro'), 'basic' => __('Free version', 'searchpro'), 'premium' => __('From $32 a year', 'searchpro')][$key]); ?></span>
                            </th>
                        <?php } ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($metrics as $metric => $label) { ?>
                        <tr>
                            <th scope="row"><?php echo esc_html($label); ?></th>
                            <?php foreach (array_keys($meters) as $key) { ?>
                                <td class="<?php echo $key === 'premium' ? 'is-premium' : ''; ?>" data-metric="<?php echo esc_attr($key . '-' . $metric); ?>">–</td>
                            <?php } ?>
                        </tr>
                    <?php } ?>
                    <?php foreach ($features as $i => [$label, $basic]) { ?>
                        <tr class="<?php echo $i === 0 ? 'is-first-feature' : ''; ?>">
                            <th scope="row"><?php echo esc_html($label); ?></th>
                            <td class="is-no">—</td>
                            <td class="<?php echo $basic ? 'is-yes' : 'is-no'; ?>"><?php echo $basic ? '✓' : '—'; ?></td>
                            <td class="is-premium is-yes">✓</td>
                        </tr>
                    <?php } ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td></td><td></td>
                        <td><button type="button" class="bwp-onb-plan" data-onb-go="free"><?php esc_html_e('Use Basic', 'searchpro'); ?></button></td>
                        <td class="is-premium"><button type="button" class="bwp-onb-btn" data-onb-go="premium"><?php esc_html_e('Get Premium', 'searchpro'); ?></button></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <span class="bwp-onb-fine"><?php esc_html_e('14-day money-back guarantee on Premium', 'searchpro'); ?></span>
    </main>

    <!-- Step 3a: Basic -->
    <main class="bwp-onb-step bwp-onb-narrow" data-onb-step="free" hidden>
        <h1><?php esc_html_e('One last thing', 'searchpro'); ?></h1>
        <p><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Tell us who you are. We\'ll email you %s updates, speed tips and member discounts.', 'searchpro'), berqwp_plugin_name())); ?></p>
        <form class="bwp-onb-form" method="post" action="<?php echo esc_url(\BerqWP\Admin\Onboarding::subscribe_url()); ?>">
            <input type="hidden" name="site_url" value="<?php echo esc_url(home_url('/')); ?>">
            <input type="hidden" name="return" value="<?php echo esc_url(\BerqWP\Admin\Onboarding::subscribe_return_url()); ?>">
            <label><?php esc_html_e('Name', 'searchpro'); ?><input type="text" name="name" autocomplete="name" required></label>
            <label><?php esc_html_e('Email', 'searchpro'); ?><input type="email" name="email" autocomplete="email" required></label>
            <button type="submit" class="bwp-onb-btn is-big"><?php esc_html_e('Start optimizing', 'searchpro'); ?></button>
        </form>
        <span class="bwp-onb-fine"><?php echo wp_kses(sprintf(__('Unsubscribe anytime. <a href="%s" target="_blank" rel="noopener">Privacy policy</a>', 'searchpro'), \BerqWP\License::site('privacy-policy/')), ['a' => ['href' => [], 'target' => [], 'rel' => []]]); ?></span>
        <button type="button" class="bwp-onb-link" data-onb-go="results"><?php esc_html_e('Back', 'searchpro'); ?></button>
    </main>

    <!-- Step 3b: Premium -->
    <main class="bwp-onb-step bwp-onb-narrow" data-onb-step="premium" hidden>
        <h1><?php esc_html_e('Finish on berqwp.com', 'searchpro'); ?></h1>
        <p><?php esc_html_e('Three quick steps, then you land back here with Premium on.', 'searchpro'); ?></p>
        <?php if ($connect_error !== '') { ?>
            <p class="bwp-onb-form-error"><?php echo esc_html($connect_error); ?></p>
        <?php } ?>
        <ol class="bwp-onb-steps">
            <li><span>1</span><span><strong><?php esc_html_e('Sign in and choose a plan', 'searchpro'); ?></strong><?php esc_html_e('Create your account or log in.', 'searchpro'); ?></span></li>
            <li><span>2</span><span><strong><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Install %s', 'searchpro'), berqwp_premium_name())); ?></strong><?php esc_html_e('Download the zip, then upload it in Plugins › Add New › Upload Plugin.', 'searchpro'); ?></span></li>
            <li><span>3</span><span><strong><?php esc_html_e('Come back connected', 'searchpro'); ?></strong><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('You return to %s settings with Premium active.', 'searchpro'), berqwp_plugin_name())); ?></span></li>
        </ol>
        <button type="button" class="bwp-onb-btn is-big" data-onb-connect><?php esc_html_e('Continue to berqwp.com', 'searchpro'); ?></button>
        <p class="bwp-onb-fine" data-onb-waiting hidden><?php esc_html_e('Finish in the new tab. This page moves on by itself once your site is connected.', 'searchpro'); ?></p>
        <button type="button" class="bwp-onb-link" data-onb-go="results"><?php esc_html_e('Back', 'searchpro'); ?></button>
    </main>

    <!-- Step 4: done -->
    <main class="bwp-onb-step bwp-onb-done" data-onb-step="done" hidden>
        <div class="bwp-onb-check" aria-hidden="true"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#0CA75A" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5 9-10"></path></svg></div>
        <h1><?php esc_html_e('Everything\'s ready', 'searchpro'); ?></h1>
        <?php if ($connected && !$premium_installed) { ?>
            <p><?php echo esc_html(sprintf(/* translators: 1: plugin name with Premium, 2: plugin name */ __('Your license is connected. Upload the %1$s zip you downloaded to turn on the Premium features. Until then %2$s Basic is speeding up your site.', 'searchpro'), berqwp_premium_name(), berqwp_plugin_name())); ?></p>
            <a class="bwp-onb-btn is-pill" href="<?php echo esc_url(admin_url('plugin-install.php?tab=upload')); ?>" data-onb-finish><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Upload %s', 'searchpro'), berqwp_premium_name())); ?> <span aria-hidden="true">→</span></a>
        <?php } else { ?>
            <p><?php echo esc_html($connected
                ? sprintf(/* translators: %s: plugin name */ __('%s is now speeding up your site in the background. There’s nothing else you need to do.', 'searchpro'), berqwp_premium_name())
                : sprintf(/* translators: %s: plugin name */ __('%s is now speeding up your site in the background. There’s nothing else you need to do.', 'searchpro'), berqwp_plugin_name())); ?></p>
            <a class="bwp-onb-btn is-pill" href="<?php echo esc_url(admin_url('admin.php?page=berqwp')); ?>" data-onb-finish><?php esc_html_e('Open dashboard', 'searchpro'); ?> <span aria-hidden="true">→</span></a>
        <?php } ?>
    </main>
</div>
