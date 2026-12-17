<?php

namespace SmashBalloon\YouTubeFeed\Services\Admin\Settings;

use SmashBalloon\YouTubeFeed\Helpers\Util;

/**
 * Settings submenu. The page body is the shared sb-common Settings page
 * (Packages/Settings/Takeover.php, map id `youtube`), which saves through
 * the plugin's own option keys and AJAX actions.
 */
class SettingsPage extends BaseSettingPage {
	protected $has_menu = true;

	public function __construct() {
		$this->page_title                 = __( 'Settings', 'feeds-for-youtube' );
		$this->menu_title                 = __( 'Settings', 'feeds-for-youtube' );
		$this->menu_slug                  = 'settings';
		$this->menu_position              = 1;
		$this->menu_position_free_version = 1;
	}

	public function register() {
		parent::register();
		add_action('wp_ajax_sby_install_wpconsent', [$this, 'ajaxInstallWpconsent']);
		add_action('wp_ajax_sby_activate_wpconsent', [$this, 'ajaxActivateWpconsent']);

		// Runs on init when is_admin() (admin-ajax included), before admin_init.
		if ( class_exists( '\SmashBalloon\YoutubeFeed\Vendor\Smashballoon\Framework\Packages\Settings\Takeover' ) ) {
			\SmashBalloon\YoutubeFeed\Vendor\Smashballoon\Framework\Packages\Settings\Takeover::claim( 'youtube' );
		}
	}

	/** Install and activate WPConsent from the Privacy tab. */
	public function ajaxInstallWpconsent()
	{
		Util::ajaxPreflightChecks();

		if (!current_user_can('install_plugins') || !current_user_can('activate_plugins')) {
			wp_send_json_error(__('You do not have permission to install plugins.', 'feeds-for-youtube'));
		}

		SetupPage::install_single_plugin(
			'https://downloads.wordpress.org/plugin/wpconsent-cookies-banner-privacy-suite.zip'
		);

		$plugin_file = 'wpconsent-cookies-banner-privacy-suite/wpconsent.php';
		if (!file_exists(WP_PLUGIN_DIR . '/' . $plugin_file)) {
			wp_send_json_error(__('Could not install WPConsent.', 'feeds-for-youtube'));
		}

		if (!is_plugin_active($plugin_file)) {
			wp_send_json_error(__('WPConsent was installed but could not be activated.', 'feeds-for-youtube'));
		}

		self::keepSettingsOpenAfterWpconsent();
		wp_send_json_success([
			'msg'       => __('WPConsent installed and activated.', 'feeds-for-youtube'),
			'installed' => true,
			'activated' => true,
		]);
	}

	/** Activate the installed WPConsent Free plugin from the Privacy tab. */
	public function ajaxActivateWpconsent()
	{
		Util::ajaxPreflightChecks();

		if (!current_user_can('activate_plugins')) {
			wp_send_json_error(__('You do not have permission to activate plugins.', 'feeds-for-youtube'));
		}

		if (is_wp_error(activate_plugin('wpconsent-cookies-banner-privacy-suite/wpconsent.php'))) {
			wp_send_json_error(__('Could not activate WPConsent.', 'feeds-for-youtube'));
		}

		self::keepSettingsOpenAfterWpconsent();
		wp_send_json_success([
			'msg'       => __('WPConsent activated.', 'feeds-for-youtube'),
			'activated' => true,
		]);
	}

	/** Keep the released Settings flow on the current page after activation. */
	private static function keepSettingsOpenAfterWpconsent()
	{
		delete_transient('wpconsent_activation_redirect');
		delete_transient('wpconsent_onboarding_redirect');
		update_option('wpconsent_activated', ['wpconsent' => time(), 'version' => '0']);
	}

	public function register_menu_page() {
		add_submenu_page(
			SBY_MENU_SLUG,
			$this->page_title,
			$this->menu_title,
			'manage_options',
			SBY_SLUG . '-' . $this->menu_slug,
			array( $this, 'render_fallback' ),
			$this->menu_position
		);
	}

	/**
	 * Only runs when the sb-common Takeover did not claim the page (it removes
	 * this callback when it does), so the admin gets a reason instead of a blank screen.
	 */
	public function render_fallback() {
		echo '<div class="wrap"><div class="notice notice-error"><p>' . esc_html__( 'The Settings page could not load. Please reinstall or update the plugin.', 'feeds-for-youtube' ) . ' <a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Go to Plugins', 'feeds-for-youtube' ) . '</a></p></div></div>';
	}
}