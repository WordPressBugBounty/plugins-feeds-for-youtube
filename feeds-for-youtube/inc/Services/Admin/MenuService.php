<?php

namespace SmashBalloon\YouTubeFeed\Services\Admin;

use Smashballoon\Customizer\Container;
use Smashballoon\Customizer\EmbedModal;
use Smashballoon\Customizer\Feed_Builder;
use SmashBalloon\YouTubeFeed\Helpers\Util;
use SmashBalloon\YouTubeFeed\Builder\SBY_Db;
use Smashballoon\Stubs\Services\ServiceProvider;
use SmashBalloon\YouTubeFeed\Admin\SBY_Notifications;

class MenuService extends ServiceProvider {

	/**
	 * @var mixed|Feed_Builder
	 */
	private $builder;

	/**
	 * @var SBY_Notifications
	 */
  private $notifications;

	public function __construct(SBY_Notifications $notifications) {
		$this->builder = Container::getInstance()->get(Feed_Builder::class);
    	$this->notifications = $notifications;
	}

	public function register() {
		add_action('admin_menu', [$this, 'register_menus']);
		add_action('admin_init', [$this, 'redirectMissingFeed']);
		add_action('customizer_enqueue_scripts', [$this, 'enqueueEmbedModal']);
		add_action('customizer_enqueue_scripts', function () {
			// sb-customizer enqueues more builder assets after this action.
			add_action('admin_enqueue_scripts', [$this, 'versionBuilderAssets'], PHP_INT_MAX);
			add_action('admin_enqueue_scripts', [$this, 'dropAboutUsHeaderLink'], PHP_INT_MAX);
			add_action('admin_enqueue_scripts', [$this, 'fixAllAccessLink'], PHP_INT_MAX);
		});
	}

	/**
	 * A builder URL for a feed that does not exist goes to All Feeds before
	 * sb-customizer reads it (it would pass false on as settings: PHP 8.1
	 * deprecation and a phantom feed screen).
	 */
	public function redirectMissingFeed()
	{
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only routing on a GET screen.
		if (! isset($_GET['page'], $_GET['feed_id']) || SBY_MENU_SLUG !== sanitize_key(wp_unslash($_GET['page']))) {
			return;
		}
		$feed_id = absint($_GET['feed_id']);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ($feed_id > 0 && empty(SBY_Db::feeds_query(array('id' => $feed_id)))) {
			wp_safe_redirect(admin_url('admin.php?page=' . SBY_MENU_SLUG));
			exit;
		}
	}

	/**
	 * The About Us page is retired (it redirects to Support, which the header
	 * already links), so drop its entry from the sb-customizer builder header
	 * links in the localized sbc_builder data.
	 */
	public function dropAboutUsHeaderLink()
	{
		$data = wp_scripts()->get_data('sbc-builder-init', 'data');
		if (is_string($data) && strpos($data, 'page=youtube-feed-about') !== false) {
			$data = preg_replace('/,"(?:[^"\\\\]|\\\\.)*page=youtube-feed-about(?:[^"\\\\]|\\\\.)*"/', '', $data);
			wp_scripts()->add_data('sbc-builder-init', 'data', $data);
		}
	}

	/**
	 * The sb-customizer data gives the All Feeds "Buy the All Access Bundle" link
	 * with &amp; separators, which Vue binds to the href as is, so the store
	 * reads amp;upgrade and the UTMs are lost. Swap in the same link with
	 * plain separators.
	 */
	public function fixAllAccessLink()
	{
		$data = wp_scripts()->get_data('sbc-builder-init', 'data');
		if (! is_string($data) || strpos($data, '"aABUpSellCTALink"') === false) {
			return;
		}
		$url = add_query_arg(
			array(
				'upgrade'      => 'true',
				'utm_campaign' => sby_utm_campaign(),
				'utm_source'   => 'all-feeds',
				'utm_medium'   => 'footer-banner',
				'utm_content'  => 'learn-more',
			),
			'https://smashballoon.com/all-access/'
		);
		$data = preg_replace_callback(
			'/"aABUpSellCTALink":"(?:[^"\\\\]|\\\\.)*"/',
			function () use ($url) {
				return '"aABUpSellCTALink":' . wp_json_encode($url);
			},
			$data
		);
		wp_scripts()->add_data('sbc-builder-init', 'data', $data);
	}

	/**
	 * The bundled sb-customizer enqueues its builder assets with the fixed
	 * SBCVER, so a cached builder.min.js from an older release would load
	 * with the new Embed modal and freeze the tab. Version every builder
	 * asset this plugin ships by its file instead.
	 */
	public function versionBuilderAssets()
	{
		foreach (array(wp_scripts(), wp_styles()) as $deps) {
			foreach ($deps->queue as $handle) {
				$asset = isset($deps->registered[$handle]) ? $deps->registered[$handle] : null;
				if ($asset && is_string($asset->src) && strpos($asset->src, SBY_PLUGIN_URL) === 0) {
					$asset->ver = Util::assetVersion($asset->src);
				}
			}
		}
	}

	/**
	 * Enqueue the sb-customizer Embed Feed modal on the feed builder screen.
	 */
	public function enqueueEmbedModal()
	{
		$capability = current_user_can('manage_youtube_feed_options') ? 'manage_youtube_feed_options' : 'manage_options';
		EmbedModal::enqueue(
			array(
				'capability'  => $capability,
				'block_title' => __('YouTube Feed', 'feeds-for-youtube'),
				'wizard_arg'  => 'sby_wizard',
				'shortcode'   => '[youtube-feed feed=%s]',
			)
		);
	}

	public function register_menus() {
		$cap = current_user_can( 'manage_options' ) ? 'manage_options' : 'manage_youtube_feed_options';

		add_menu_page(
			__('YouTube Feed', 'feeds-for-youtube'),
			__('YouTube Feed', 'feeds-for-youtube') . $this->alert_html(),
			$cap,
			SBY_MENU_SLUG,
			null,
			'dashicons-video-alt3',
			99
		);

		add_submenu_page(
			SBY_MENU_SLUG,
			__( 'All Feeds', 'feeds-for-youtube' ),
			__( 'All Feeds', 'feeds-for-youtube' ),
			$cap,
			SBY_MENU_SLUG,
			array( $this->builder, 'feed_builder' ),
			0
		);

		if ( (sby_is_pro() && empty( Util::get_license_key() )) || Util::is_license_expired() || !sby_is_pro() ) {
			add_submenu_page(
				SBY_MENU_SLUG,
				__( 'Upgrade to Pro', 'feeds-for-youtube' ),
				__( '<span class="sby_get_pro">Upgrade to Pro</span>', 'feeds-for-youtube' ),
				$cap,
				'https://smashballoon.com/youtube-feed/youtube-lite-upgrade/?utm_campaign=youtube-free&utm_source=menu-link&utm_medium=upgrade-link&utm_content=UpgradeToPro',
				''
			);
		}

		if ( sby_should_add_free_plugin_submenu( 'facebook' ) ) {
			add_submenu_page(
                SBY_MENU_SLUG,
                __( 'Facebook Feed', 'feeds-for-youtube' ),
                '<span class="sby_get_cff">' . __( 'Facebook Feed', 'feeds-for-youtube' ) . '</span>',
                'manage_options',
                'admin.php?page=sby-feed-builder&tab=more',
                '',
                5
            );
		}

		if ( sby_should_add_free_plugin_submenu( 'instagram' ) ) {
			add_submenu_page(
                SBY_MENU_SLUG,
                __( 'Instagram Feed', 'feeds-for-youtube' ),
                '<span class="sby_get_sbi">' . __( 'Instagram Feed', 'feeds-for-youtube' ) . '</span>',
                'manage_options',
                'admin.php?page=sby-feed-builder&tab=more',
                '',
                6
            );
		}

		if ( sby_should_add_free_plugin_submenu( 'twitter' ) ) {
			add_submenu_page(
                SBY_MENU_SLUG,
                __( 'Twitter Feed', 'feeds-for-youtube' ),
                '<span class="sby_get_ctf">' . __( 'Twitter Feed', 'feeds-for-youtube' ) . '</span>',
                'manage_options',
                'admin.php?page=sby-feed-builder&tab=more',
                '',
                7
            );
		}

		if ( sby_should_add_free_plugin_submenu( 'tiktok' ) ) {
			add_submenu_page(
                SBY_MENU_SLUG,
                __( 'Tiktok Feed', 'feeds-for-youtube' ),
                '<span class="sby_get_sbtt">' . __( 'Tiktok Feed', 'feeds-for-youtube' ) . '</span>',
                'manage_options',
                'admin.php?page=sby-feed-builder&tab=more',
                '',
                8
            );
		}

		if ( sby_should_add_free_plugin_submenu( 'reviews' ) ) {
			add_submenu_page(
                SBY_MENU_SLUG,
                __( 'Reviews Feed', 'feeds-for-youtube' ),
                '<span class="sby_get_sbr">' . __( 'Reviews Feed', 'feeds-for-youtube' ) . '</span>',
                'manage_options',
                'admin.php?page=sby-feed-builder&tab=more',
                '',
                9
            );
		}
	}

	private function alert_html() {
		$notice = '';
		$notice_bubble = '';

		$notifications = $this->notifications->get();

		if ( empty( $notice ) && ! empty( $notifications ) && is_array( $notifications ) ) {
			$notice_bubble = ' <span class="sby-notice-alert"><span>' . count( $notifications ) . '</span></span>';
		}

		if ( sby_is_pro() && empty( Util::get_license_key() ) || Util::is_license_expired() ) {
			$notice_bubble = ' <span class="sby-notice-alert"><span>1</span></span>';
		}

		return $notice_bubble . $notice;
	}
}
