<?php
/**
 * The first run after installing: choose Premium or Basic, then finish.
 * admin/js/onboarding.js moves between the steps.
 */

if (!defined('ABSPATH')) exit;

$logo = berqwp_logo();
$state = \BerqWP\Admin\Onboarding::state();
$premium_installed = defined('BERQWP_PREMIUM_VERSION');
$connected = \BerqWP\License::is_valid();
// Back from berqwp.com without a license, so the Premium step again with the reason
$connect_error = $state === 'done' ? '' : \BerqWP\Admin\Onboarding::connect_error();
$start = $state === 'done' ? 'done' : ($connect_error !== '' ? 'premium' : 'choose');
$user = wp_get_current_user();
?>
<div class="bwp-onb" data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce(\BerqWP\Admin\App::NONCE)); ?>" data-start="<?php echo esc_attr($start); ?>" data-i18n="<?php echo esc_attr(wp_json_encode([
    /* translators: %s: step number */
    'step' => __('Step %s of 2', 'searchpro'),
    'failed' => __('Something went wrong. Please try again.', 'searchpro'),
])); ?>">
    <div class="bwp-onb-bar" aria-hidden="true"><span data-onb-bar></span></div>
    <header class="bwp-onb-header">
        <img src="<?php echo esc_url($logo); ?>" width="111" height="30" alt="<?php echo esc_attr(berqwp_plugin_name()); ?>">
        <span data-onb-step-label></span>
    </header>

    <!-- Step 1: Premium or Basic -->
    <main class="bwp-onb-step bwp-onb-choose" data-onb-step="choose" hidden>
        <h1><?php esc_html_e('Make your site load instantly', 'searchpro'); ?></h1>
        <p><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Choose how you\'d like to use %s.', 'searchpro'), berqwp_plugin_name())); ?></p>
        <div class="bwp-onb-choices">
            <div class="bwp-onb-choice is-premium">
                <span class="bwp-onb-badge"><?php esc_html_e('Recommended', 'searchpro'); ?></span>
                <strong><?php echo esc_html(berqwp_premium_name()); ?></strong>
                <span class="bwp-onb-fine"><?php esc_html_e('14-day money-back guarantee', 'searchpro'); ?></span>
                <button type="button" class="bwp-onb-btn" data-onb-go="premium"><?php esc_html_e('Get Premium', 'searchpro'); ?></button>
            </div>
            <div class="bwp-onb-choice">
                <?php // Same rows as Premium, so both titles and buttons line up ?>
                <span class="bwp-onb-badge is-spacer" aria-hidden="true"><?php esc_html_e('Recommended', 'searchpro'); ?></span>
                <strong><?php esc_html_e('Continue with basic features', 'searchpro'); ?></strong>
                <span class="bwp-onb-fine"><?php esc_html_e('Free, upgrade any time', 'searchpro'); ?></span>
                <button type="button" class="bwp-onb-plan" data-onb-go="free"><?php esc_html_e('Continue', 'searchpro'); ?></button>
            </div>
        </div>
    </main>

    <!-- Step 2a: Basic. The email is optional, ticked it goes to berqwp.com, which comes back here. -->
    <main class="bwp-onb-step bwp-onb-narrow" data-onb-step="free" hidden>
        <h1><?php esc_html_e('Almost done', 'searchpro'); ?></h1>
        <p><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('%s starts speeding up your site as soon as you continue.', 'searchpro'), berqwp_plugin_name())); ?></p>
        <form class="bwp-onb-form" method="post" action="<?php echo esc_url(\BerqWP\Admin\Onboarding::subscribe_url()); ?>" data-onb-subscribe>
            <input type="hidden" name="site_url" value="<?php echo esc_url(home_url('/')); ?>">
            <input type="hidden" name="return" value="<?php echo esc_url(\BerqWP\Admin\Onboarding::subscribe_return_url()); ?>">
            <input type="hidden" name="name" value="<?php echo esc_attr($user->display_name); ?>">
            <label class="bwp-onb-optin"><input type="checkbox" data-onb-optin> <?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Email me %s updates, speed tips and member discounts', 'searchpro'), berqwp_plugin_name())); ?></label>
            <label data-onb-email hidden><?php esc_html_e('Email', 'searchpro'); ?><input type="email" name="email" autocomplete="email" value="<?php echo esc_attr($user->user_email); ?>"></label>
            <button type="submit" class="bwp-onb-btn is-big"><?php esc_html_e('Start optimizing', 'searchpro'); ?></button>
        </form>
        <span class="bwp-onb-fine" data-onb-email hidden><?php echo wp_kses(sprintf(__('Unsubscribe anytime. <a href="%s" target="_blank" rel="noopener">Privacy policy</a>', 'searchpro'), \BerqWP\License::site('privacy-policy/')), ['a' => ['href' => [], 'target' => [], 'rel' => []]]); ?></span>
        <button type="button" class="bwp-onb-link" data-onb-go="choose"><?php esc_html_e('Back', 'searchpro'); ?></button>
    </main>

    <!-- Step 2b: Premium -->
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
        <button type="button" class="bwp-onb-link" data-onb-go="choose"><?php esc_html_e('Back', 'searchpro'); ?></button>
    </main>

    <!-- Step 3: done -->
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
